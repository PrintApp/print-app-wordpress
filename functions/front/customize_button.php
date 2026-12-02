<?php

	namespace printapp\functions\front;

	use printapp\functions\general as General;

	function customize_button() {
		//	The container is echoed on EVERY call; only the enqueue/localize
		//	below is one-shot. Page builders (Divi's Woo Add To Cart module)
		//	fire woocommerce_before_add_to_cart_button inside a render they
		//	discard before the one they keep. A whole-function guard let the
		//	discarded pass consume the echo, so the kept page had the script
		//	and params but no #pa-buttons, and the Customize button vanished
		//	(s-druk.com.ua, 2026-09-21). A repeated empty div is harmless:
		//	the client mounts into the first #pa-buttons only.
		echo '<div id="pa-buttons"></div>';

		static $already_run = false;
		if ($already_run) return;
		$already_run = true;

		global $post;
		$printapp_domain_key = get_option('print_app_domain_key');

		// load the client-class script...
		$lang_code = substr(get_bloginfo('language'), 0, 2);
		if (!$lang_code) $lang_code = 'en';
		//	pv: this plugin's version. run.print.app sends a product's personalise-after-checkout
		//	timing only to 2.5.0 or later, which sends the paid order to Print.App.
		$run_url = PRINT_APP_RUN_BASE_URL . $printapp_domain_key . '/' . $post->ID . '/wp?lang=' . $lang_code . '&pv=' . PRINT_APP_VERSION;
		wp_enqueue_script('print_app_class', $run_url, '', '', true);

		//	Variable products: hand the runtime the selected variation's
		//	SKU, the key of the designs assigned per variation. See js/variation.js.
		wp_enqueue_script('print_app_variation', PRINT_APP_VARIATION_JS, array('jquery'), '2.4.3', true);
		
		// get user data
		$user_data = get_user_data();

		// get project data
		$project_data = General\get_customization_data($post->ID);

		// initialize the data to pass to print_app_class
		$pa_project_id 	= '';
		$pa_previews	= '';
		$pa_mode		= 'new-project';
		$pa_user_id		= (get_current_user_id() === 0) ? 'guest' : get_current_user_id();

		if (isset($project_data) && $project_data !== FALSE) {
			$pa_project_id = $project_data['projectId'];
			$pa_mode		= isset($project_data['mode']) ? $project_data['mode'] : 'edit-project';
			$pa_previews	= isset($project_data['previews']) ? json_encode($project_data['previews']) : '';
		}
		
		wp_localize_script('print_app_class', 'printAppParams', array(
			'mode' 			=> $pa_mode,
			'langCode' 		=> $lang_code,
			'previews' 		=> $pa_previews,
			'projectId' 	=> $pa_project_id,
			'pluginRoot' 	=> site_url() . '/print_app',
			'product' 		=> array(
								'id' 	=> $post->ID,
								'name' 	=> $post->post_name
							),
			'userId' 		=> $pa_user_id,
			'launchData' 	=> $user_data,
			'cookieKey' 	=> PRINT_APP_CUSTOMIZATION_KEY,
			'wp_ajax_url' 	=> admin_url('admin-ajax.php'),
			//	Where 'Save for later' sends the customer: the store's My Account
			//	page, whatever it is called. The slug follows the site language
			//	('mon-compte' on a French store, pomelo-creation.com 2026-11-29)
			//	and can be renamed, so the client must not assume /my-account/.
			'accountUrl' 	=> function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '',
		));
	}

	function get_user_data() {
		if (!is_user_logged_in()) return '';

		$customer = WC()->customer;
		$current_user = wp_get_current_user();
		
		$fname = esc_js($customer->get_billing_first_name());
		$lname = esc_js($customer->get_billing_last_name());
		
		$address = $customer->get_billing_address_1() . "<br>";
		if ( !empty($customer->get_billing_address_2()) ) {
			$address .= $customer->get_billing_address_2() . "<br>";
		}
		$address .= $customer->get_billing_city() . " " . $customer->get_billing_postcode() . "<br>";
		if ( !empty($customer->get_billing_state()) ) {
			$address .= $customer->get_billing_state() . "<br>";
		}
		$address .= $customer->get_billing_country();
		$address = esc_js($address);
		
		return "{
			email: '" . esc_js($current_user->user_email) . "',
			name: '{$fname} {$lname}',
			firstname: '{$fname}',
			lastname: '{$lname}',
			phone: '" . esc_js($customer->get_billing_phone()) . "',
			address: '{$address}'.split('<br>').join('\\n')
		}";
	}