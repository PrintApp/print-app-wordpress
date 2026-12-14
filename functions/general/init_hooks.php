<?php

    namespace printapp\functions\general;

    function init_hooks() {

        if (\printapp\functions\general\request_type('admin')) {
            
            // creates the PrintApp link and page in admin
            add_action('admin_menu', 'printapp\\functions\\admin\\actions');

            // creates the settings fields in the PrintApp page
            add_action('admin_init', 'printapp\\functions\\admin\\settings_api_init');

            // adds the link to the plugin listing page
            add_filter('plugin_action_links_printapp/printapp.php',  'printapp\\functions\\admin\\add_settings_link');

            // add a tab to the product data metabox
            add_filter('woocommerce_product_data_tabs', 'printapp\\functions\\admin\\add_design_selection_tab', 10, 1);
            
            // add the design selection form to the product data metabox
			add_action('woocommerce_product_data_panels', 'printapp\\functions\\admin\\assign_design_form', 10, 1);

            // rename the customization key to PrintApp Customization
			add_filter('woocommerce_order_item_display_meta_key', 'printapp\\functions\\admin\\format_print_app_order_key', 20, 3);
			
            // extract and inject the customization data into the order item
            add_filter('woocommerce_order_item_get_formatted_meta_data', 'printapp\\functions\\admin\\format_print_app_order_value', 20, 2);

            // for backward compatibility
			add_filter('woocommerce_order_item_display_meta_value', 'printapp\\functions\\admin\\print_app_filter_wc_order_item_display_meta_value', 20, 2);

            // Send to Lulu: settings, the product's Lulu tab and the order actions
            add_action('admin_init', 'printapp\\functions\\admin\\lulu_settings_init');
            add_filter('woocommerce_product_data_tabs', 'printapp\\functions\\admin\\add_lulu_product_tab', 10, 1);
            add_action('woocommerce_product_data_panels', 'printapp\\functions\\admin\\lulu_product_panel');
            add_action('woocommerce_process_product_meta', 'printapp\\functions\\admin\\save_lulu_product_fields');
            add_action('woocommerce_product_after_variable_attributes', 'printapp\\functions\\admin\\lulu_variation_fields', 10, 3);
            add_action('woocommerce_save_product_variation', 'printapp\\functions\\admin\\save_lulu_variation_fields', 10, 2);
            add_filter('woocommerce_order_actions', 'printapp\\functions\\admin\\lulu_order_actions', 10, 2);
            add_action('woocommerce_order_action_print_app_lulu_send', 'printapp\\functions\\admin\\lulu_order_action_send');
            add_action('woocommerce_order_action_print_app_lulu_refresh', 'printapp\\functions\\admin\\lulu_order_action_refresh');

        }

        // Not an else: admin-ajax.php is is_admin(), and themes like WoodMart
        // add to cart through it. Under the old else-if the cart hooks never
        // registered there, so the line went in without the design.
        if (\printapp\functions\general\request_type('frontend')) {

            add_action('woocommerce_before_add_to_cart_button', 'printapp\\functions\\front\\customize_button');

            // add the product customization data to the cart item
            add_filter('woocommerce_add_cart_item_data', 'printapp\\functions\\front\\add_cart_item_data', 10, 4);

            // change the cart thumbnail to the customized image
            add_filter('woocommerce_cart_item_thumbnail', 'printapp\\functions\\front\\cart_item_thumbnail', 10, 3);
            add_filter('woocommerce_store_api_cart_item_images', 'printapp\\functions\\front\\store_api_cart_item_images', 10, 3);

            // add the customization data to the order item
            add_filter('woocommerce_checkout_create_order_line_item', 'printapp\\functions\\front\\add_order_item_meta', 70, 4);

            // my recent order page..
            add_action('woocommerce_before_my_account', 'printapp\\functions\\front\\my_recent_order');

            // Products that need a design first (functions/general/requires_design.php): listing
            // buttons go to the product page, and nothing adds one to the cart without a design
            add_filter('woocommerce_product_add_to_cart_url', 'printapp\\functions\\requires_design\\add_to_cart_url', 20, 2);
            add_filter('woocommerce_product_add_to_cart_text', 'printapp\\functions\\requires_design\\add_to_cart_text', 20, 2);
            add_filter('woocommerce_product_add_to_cart_description', 'printapp\\functions\\requires_design\\add_to_cart_description', 20, 2);
            add_filter('woocommerce_product_supports', 'printapp\\functions\\requires_design\\supports', 20, 3);
            add_filter('woocommerce_loop_add_to_cart_args', 'printapp\\functions\\requires_design\\loop_args', 20, 2);
            add_filter('woocommerce_add_to_cart_validation', 'printapp\\functions\\requires_design\\validate_add', 20, 6);
            add_filter('woocommerce_order_again_cart_item_data', 'printapp\\functions\\requires_design\\order_again_data', 10, 3);
            add_action('woocommerce_check_cart_items', 'printapp\\functions\\requires_design\\check_cart_items', 20);
            
        }

        // save project for both authenticated and guest users
        add_action('wp_ajax_nopriv_print_app_save_project', 'printapp\\functions\\front\\save_project_sess');
        add_action('wp_ajax_print_app_save_project', 'printapp\\functions\\front\\save_project_sess');
        add_action('wp_ajax_nopriv_print_app_reset_project', 'printapp\\functions\\front\\reset_project_sess');
        add_action('wp_ajax_print_app_reset_project', 'printapp\\functions\\front\\reset_project_sess');

        // Link each order to its designs in Print.App, with retries, and flag a line that needs a
        // design but has none (functions/general/order_link.php). Some checkouts create the order
        // before its items, so it runs again when the checkout is processed and when it is paid.
        add_action('woocommerce_new_order', 'printapp\\functions\\order_link\\process', 10, 2);
        add_action('woocommerce_checkout_order_processed', 'printapp\\functions\\order_link\\on_checkout_processed', 20, 3);
        add_action('woocommerce_store_api_checkout_order_processed', 'printapp\\functions\\order_link\\process', 20, 1);
        add_action('woocommerce_payment_complete', 'printapp\\functions\\order_link\\process', 20, 1);
        add_action(\printapp\functions\order_link\RETRY_HOOK, 'printapp\\functions\\order_link\\retry');

        // Personalise after checkout: send each paid order to Print.App (before the status
        // emails go, so they carry the link), then show the link (functions/general/personalise.php)
        add_action('woocommerce_order_status_processing', 'printapp\\functions\\personalise\\record_paid_order', 5, 2);
        add_action('woocommerce_order_status_completed', 'printapp\\functions\\personalise\\record_paid_order', 5, 2);
        add_action('woocommerce_payment_complete', 'printapp\\functions\\personalise\\record_paid_order', 10, 1);
        add_action(\printapp\functions\personalise\RETRY_HOOK, 'printapp\\functions\\personalise\\retry');
        add_action('woocommerce_email_order_details', 'printapp\\functions\\personalise\\email_block', 15, 4);
        add_action('woocommerce_order_details_after_order_table', 'printapp\\functions\\personalise\\order_page_block', 10, 1);
        add_action('woocommerce_thankyou', 'printapp\\functions\\personalise\\order_page_block', 10, 1);

        // Send to Lulu: queue paid orders; the queued send runs from cron / Action Scheduler
        add_action('woocommerce_order_status_processing', 'printapp\\functions\\lulu\\queue_order');
        add_action(\printapp\functions\lulu\SEND_HOOK, 'printapp\\functions\\lulu\\send_order');
        add_action(\printapp\functions\lulu\STATUS_HOOK, 'printapp\\functions\\lulu\\check_status');
        add_action('woocommerce_shipping_init', 'printapp\\functions\\lulu\\shipping_init');
        add_filter('woocommerce_shipping_methods', 'printapp\\functions\\lulu\\add_shipping_method');
        add_action('woocommerce_email_order_details', 'printapp\\functions\\lulu\\email_tracking', 5, 4);

        // add the customization info to the order email
        add_action('woocommerce_email_order_details', 'printapp\\functions\\general\\order_email', 10, 4);
    }
    
        