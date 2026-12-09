<?php

    namespace printapp\functions\requires_design;

    use printapp\functions\general as General;

    /**
     * Products that need a design before they can be bought.
     *
     * The product page has always hidden Add to cart until the customer has a design
     * (Print.App's Customization Required). Every other way into the cart skipped that:
     * the Add to cart buttons on category and related-product listings, cart plugins,
     * the Store API, a second browser. The line went in without the design, so the order
     * had nothing to link to its project (Pomelo Création, order #72778, 2026-12-09).
     *
     * So, for exactly the products whose page holds Add to cart (Print.App lists them:
     * GET /v1/products/requires-design):
     *   - listing buttons link to the product page, labelled like its Personalise button;
     *   - adding one to the cart without a design is refused, wherever it comes from;
     *   - the cart and checkout stop on a line that has no design.
     * Every other product is left exactly as it was.
     *
     * Fails open: when Print.App can't be reached, nothing is held, so an outage never
     * stops a store selling. The list is kept for a few minutes.
     */

    const TRANSIENT = 'print_app_requires_design_';
    const RETRY_SECONDS = 60;

    function endpoint() {
        return apply_filters('print_app_requires_design_endpoint', 'https://api.print.app/v1/products/requires-design');
    }

    function lang_code() {
        $code = strtolower(substr((string) get_bloginfo('language'), 0, 2));
        return preg_match('/^[a-z]{2}$/', $code) ? $code : 'en';
    }

    /**
     * ['products' => ['12440' => true, ...], 'labels' => [...]], or null when it isn't
     * known (no key yet, Print.App unreachable): then nothing is held.
     */
    function product_list() {
        static $memo = false;
        if ($memo !== false) return $memo;

        $secret = get_option('print_app_secret_key');
        if (empty($secret)) return $memo = null;

        $lang = lang_code();
        $cached = get_transient(TRANSIENT . $lang);
        if (is_array($cached)) return $memo = (empty($cached['failed']) ? $cached : null);

        $response = wp_remote_get(add_query_arg('lang', $lang, endpoint()), [
            'headers' => ['Authorization' => 'Bearer ' . $secret, 'Accept' => 'application/json'],
            'timeout' => 5,
        ]);
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200
                || !is_array($body) || !isset($body['products']) || !is_array($body['products'])) {
            // ask again in a minute, not on every page in between
            set_transient(TRANSIENT . $lang, ['failed' => true], RETRY_SECONDS);
            return $memo = null;
        }

        $list = [
            'products' => array_fill_keys(array_map('strval', array_filter($body['products'], 'is_scalar')), true),
            'labels'   => isset($body['labels']) && is_array($body['labels']) ? $body['labels'] : [],
        ];
        $ttl = isset($body['ttl']) ? (int) $body['ttl'] : 300;
        set_transient(TRANSIENT . $lang, $list, max(60, min(3600, $ttl)));
        return $memo = $list;
    }

    /** Whether this product (a variation counts as its parent) needs a design first. */
    function requires($product) {
        $list = product_list();
        if (!$list || empty($list['products'])) return false;

        if (!is_object($product)) $product = function_exists('wc_get_product') ? wc_get_product($product) : null;
        if (!$product) return false;
        $id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
        return isset($list['products'][(string) $id]);
    }

    function product_name($product_id) {
        $product = wc_get_product($product_id);
        return $product ? $product->get_name() : '';
    }

    /**
     * Customer-facing words. A translation from translate.wordpress.org wins; until one
     * exists, these built-in ones (the plugin's stores are mostly in these languages).
     */
    function text($key) {
        $english = [
            'personalise'    => 'Personalise',
            /* translators: %1$s: product name, %2$s: product page URL */
            'add_refused'    => 'Personalise <a href="%2$s">%1$s</a> before adding it to your cart.',
            /* translators: %1$s: product name, %2$s: product page URL */
            'missing_design' => '“%1$s” is in your cart without its design. Remove it, then <a href="%2$s">personalise it</a>.',
        ];
        $own = [
            'fr' => [
                'personalise'    => 'Personnaliser',
                'add_refused'    => 'Personnalisez <a href="%2$s">%1$s</a> avant de l\'ajouter à votre panier.',
                'missing_design' => '« %1$s » est dans votre panier sans personnalisation. Retirez-le, puis <a href="%2$s">personnalisez-le</a>.',
            ],
            'de' => [
                'personalise'    => 'Personalisieren',
                'add_refused'    => 'Bitte gestalten Sie <a href="%2$s">%1$s</a>, bevor Sie es in den Warenkorb legen.',
                'missing_design' => '„%1$s“ liegt ohne Gestaltung im Warenkorb. Entfernen Sie es und <a href="%2$s">gestalten Sie es</a> neu.',
            ],
            'es' => [
                'personalise'    => 'Personalizar',
                'add_refused'    => 'Personaliza <a href="%2$s">%1$s</a> antes de añadirlo al carrito.',
                'missing_design' => '«%1$s» está en tu carrito sin personalizar. Elimínalo y <a href="%2$s">personalízalo</a>.',
            ],
            'it' => [
                'personalise'    => 'Personalizza',
                'add_refused'    => 'Personalizza <a href="%2$s">%1$s</a> prima di aggiungerlo al carrello.',
                'missing_design' => '«%1$s» è nel carrello senza personalizzazione. Rimuovilo, poi <a href="%2$s">personalizzalo</a>.',
            ],
            'nl' => [
                'personalise'    => 'Personaliseren',
                'add_refused'    => 'Personaliseer <a href="%2$s">%1$s</a> voordat je het aan je winkelwagen toevoegt.',
                'missing_design' => '„%1$s” staat zonder ontwerp in je winkelwagen. Verwijder het en <a href="%2$s">personaliseer het</a>.',
            ],
            'pt' => [
                'personalise'    => 'Personalizar',
                'add_refused'    => 'Personalize <a href="%2$s">%1$s</a> antes de o adicionar ao carrinho.',
                'missing_design' => '«%1$s» está no carrinho sem personalização. Remova-o e <a href="%2$s">personalize-o</a>.',
            ],
        ];
        if (!isset($english[$key])) return '';
        $translated = __($english[$key], 'printapp');
        if ($translated !== $english[$key]) return $translated;
        $lang = strtolower(substr((string) determine_locale(), 0, 2));
        return $own[$lang][$key] ?? $english[$key];
    }

    function message($key, $product_id) {
        return sprintf(text($key), esc_html(product_name($product_id)), esc_url(get_permalink($product_id)));
    }

    /* Listings ---------------------------------------------------------------------- */

    /** The product page's own button text (Print.App's, in the store language), else ours. */
    function button_label() {
        $label = product_list()['labels']['customize'] ?? '';
        return is_string($label) && trim($label) !== '' ? trim($label) : text('personalise');
    }

    function add_to_cart_url($url, $product) {
        return requires($product) ? $product->get_permalink() : $url;
    }

    function add_to_cart_text($text, $product) {
        return requires($product) ? button_label() : $text;
    }

    function add_to_cart_description($text, $product) {
        return requires($product) ? sprintf('%s “%s”', button_label(), $product->get_name()) : $text;
    }

    /** No AJAX add from a listing: the button is a plain link to the product page. */
    function supports($supports, $feature, $product) {
        return ($feature === 'ajax_add_to_cart' && $supports && requires($product)) ? false : $supports;
    }

    /**
     * Themes and cart drawers hook every .add_to_cart_button (and read data-product_id)
     * to add over AJAX themselves, so the link loses those as well.
     */
    function loop_args($args, $product) {
        if (!requires($product)) return $args;
        $classes = preg_split('/\s+/', (string) ($args['class'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $classes = array_diff($classes, ['add_to_cart_button', 'ajax_add_to_cart']);
        $classes[] = 'print-app-personalise';
        $args['class'] = implode(' ', array_unique($classes));
        if (isset($args['attributes']) && is_array($args['attributes'])) {
            unset($args['attributes']['data-product_id'], $args['attributes']['data-product_sku'], $args['attributes']['data-quantity']);
        }
        return $args;
    }

    /* The cart ---------------------------------------------------------------------- */

    /**
     * Whatever adds the line (the product form, a listing, a cart plugin, the Store API,
     * Order again), a product that needs a design gets in only with one.
     * $cart_item_data: WooCommerce passes it from Order again and the Store API.
     */
    function validate_add($passed, $product_id, $quantity = 1, $variation_id = 0, $variations = [], $cart_item_data = []) {
        if (!$passed || !requires($product_id)) return $passed;
        if (is_array($cart_item_data) && !empty($cart_item_data[PRINT_APP_CUSTOMIZATION_KEY])) return $passed;
        if (General\get_customization_data($product_id) !== false) return $passed;

        wc_add_notice(message('add_refused', $product_id), 'error');
        return false;
    }

    /** Order again brings each line's design with it (same project, so the same artwork). */
    function order_again_data($cart_item_data, $item, $order) {
        $design = $item->get_meta(PRINT_APP_CUSTOMIZATION_KEY, true);
        if (!empty($design) && is_array($design)) $cart_item_data[PRINT_APP_CUSTOMIZATION_KEY] = $design;
        return $cart_item_data;
    }

    /**
     * The cart and checkout stop on a line that needs a design and has none: one added
     * before this update, or by a plugin that builds lines its own way. WooCommerce runs
     * this on the cart page, the checkout page and when the order is placed.
     */
    function check_cart_items() {
        if (!function_exists('WC') || !WC()->cart) return;
        $seen = [];
        foreach (WC()->cart->get_cart() as $item) {
            if (!empty($item[PRINT_APP_CUSTOMIZATION_KEY])) continue;
            $product_id = (int) ($item['product_id'] ?? 0);
            if (!$product_id || isset($seen[$product_id]) || !requires($product_id)) continue;
            $seen[$product_id] = true;
            wc_add_notice(message('missing_design', $product_id), 'error');
        }
    }
