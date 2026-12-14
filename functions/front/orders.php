<?php

    namespace printapp\functions\front;

    /**
     * The design goes onto the order line from the cart line WooCommerce hands this hook
     * ($values). Until 2.5.3 it was looked up again in WC()->cart by key, which a
     * checkout or payment plugin building the order from its own cart could miss: the
     * order line then went in without the design that was in the cart.
     */
    function add_order_item_meta($order_item, $cart_item_key, $values = null, $order = null) {
		$cart_item = (is_array($values) && !empty($values[PRINT_APP_CUSTOMIZATION_KEY])) ? $values : null;
		if (!$cart_item && function_exists('WC') && WC()->cart) $cart_item = WC()->cart->get_cart_item($cart_item_key);

        if (empty($cart_item) || empty($cart_item[PRINT_APP_CUSTOMIZATION_KEY])) return;

        $order_item->add_meta_data(PRINT_APP_CUSTOMIZATION_KEY, $cart_item[PRINT_APP_CUSTOMIZATION_KEY], true);
        add_order_details($order_item, $cart_item[PRINT_APP_CUSTOMIZATION_KEY]);

        $url = $cart_item[PRINT_APP_CUSTOMIZATION_KEY]['previews'][0]['url'];
        if (empty($url)) return;
        
        $preview = '<img class="pa-preview-image" style="width:120px; margin-left: 5px; margin-right:5px" src="' . $url . '">';
        $order_item->add_meta_data(PRINT_APP_CUSTOMIZATION_PREVIEWS_KEY, $preview, true);

	}

    /**
     * The design objects the merchant switched "Include in order details" on for
     * (the editor's orderData, [{name, value}]) become fields of their own on the
     * order line, e.g. "Name: Jane Smith". WooCommerce shows them in the order
     * admin and emails and returns them in the REST API and webhooks.
     * A name the line already uses (a variation attribute, another plugin's
     * field) is left alone.
     */
    function add_order_details($order_item, $customization) {
        if (!is_array($customization) || empty($customization['orderData']) || !is_array($customization['orderData'])) return;

        foreach ($customization['orderData'] as $pair) {
            if (!is_array($pair) || !isset($pair['name'], $pair['value'])) continue;
            if (!is_scalar($pair['name']) || !is_scalar($pair['value'])) continue;

            // Underscore keys are hidden by WooCommerce; the editor never sends one.
            $name = ltrim(trim(sanitize_text_field((string) $pair['name'])), '_');
            $value = trim(sanitize_textarea_field((string) $pair['value']));
            if ($name === '' || $value === '') continue;

            $name = mb_substr($name, 0, 190);
            if ($order_item->meta_exists($name)) continue;

            $order_item->add_meta_data($name, $value, true);
        }
    }