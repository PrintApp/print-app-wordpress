<?php
	// Personalise after checkout (2.5.0).
	//
	// A store can let customers pay first and personalise later, on its own order page at
	// order.print.app. Which products work that way is chosen in the Print.App dashboard;
	// their product pages then let the customer add to cart without a design (the timing
	// reaches the page from run.print.app, only for this plugin version or later: see
	// customize_button.php, ?pv=).
	//
	// Once an order is paid, it goes to Print.App (POST /v1/orders, with the store's key):
	// every line, designed or not. Print.App decides which lines wait, records them, and
	// answers with the customer's links. They are kept on the order and shown:
	//   - in the customer's order emails (processing, completed, invoice);
	//   - on the thank-you page and in My Account's order view;
	//   - to the store, as an order note.
	// An order with nothing to personalise is answered 204 and shows nothing.

	namespace printapp\functions\personalise;

	if (!defined('ABSPATH')) exit;

	const ENDPOINT = 'https://api.print.app/v1/orders';
	const TIMEOUT = 8;	// seconds: the call runs while the order is being paid

	// Order meta
	const META_RECORDED = '_printapp_personalise_recorded';	// when sent (unix time), or 'none' / 'designed' / 'failed:<why>'
	const META_LINK = '_printapp_order_link';				// signed page link (no sign-in needed)
	const META_EMAIL_LINK = '_printapp_order_email_link';	// order.print.app/<store>?order=<number> (sign in with number + email)
	const META_WAITING = '_printapp_personalise_waiting';	// how many items wait, when sent
	const META_ATTEMPTS = '_printapp_personalise_attempts';

	// A call that couldn't reach Print.App is tried again later
	const RETRY_HOOK = 'print_app_personalise_retry';
	const RETRY_SECONDS = 300;
	const MAX_ATTEMPTS = 5;

	// The emails that carry the link (the customer's own, never the store's copies)
	const EMAILS = array('customer_processing_order', 'customer_completed_order', 'customer_invoice');

	// The one email that shows how many items wait: it goes when the order is paid, just after
	// the count is recorded. The others (completed, an invoice the store sends) go later, when
	// the customer may have finished, so they get words that stay true.
	const COUNT_EMAIL = 'customer_processing_order';

	// Even that email shows the count only this soon after recording (it can be re-sent)
	const FRESH_SECONDS = 3600;

	// ── recording the paid order ──────────────────────────────────────────────

	/**
	 * woocommerce_order_status_processing / _completed ($order_id, $order). These run
	 * before the status emails go, so the email can carry the link. The order passed in is
	 * the one the emails are given, so the links are written onto it, not onto a copy.
	 * woocommerce_payment_complete passes only the id: a backstop for orders whose status
	 * hooks don't fire.
	 */
	function record_paid_order($order_id, $order = null) {
		if (!is_object($order) || !method_exists($order, 'get_meta')) $order = wc_get_order($order_id);
		if (!$order) return;
		record($order);
	}

	/** The retry Action Scheduler (or WP-Cron) runs. */
	function retry($order_id) {
		$order = wc_get_order($order_id);
		if (!$order) return;
		record($order);
	}

	/** Sends the order once. Never throws; never stops the order from being paid. */
	function record($order) {
		if ($order->get_meta(META_RECORDED)) return;

		$key = get_option('print_app_secret_key');
		if (empty($key)) return;

		$lines = order_lines($order);
		if (!$lines) return;

		// every line designed on the product page: nothing can wait, no call needed
		$open = array_filter($lines, function ($line) { return empty($line['projectId']); });
		if (!$open) {
			mark($order, 'designed');
			return;
		}

		$response = wp_remote_post(ENDPOINT, array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type' => 'application/json',
			),
			'body' => wp_json_encode(array(
				'orderId' => $order->get_id(),
				'orderNumber' => (string) $order->get_order_number(),
				'email' => $order->get_billing_email(),
				'name' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
				'pluginVersion' => defined('PRINT_APP_VERSION') ? PRINT_APP_VERSION : null,
				'items' => array_values($lines),
			)),
			'timeout' => TIMEOUT,
		));
		$code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);

		if ($code === 204) {
			mark($order, 'none');
			return;
		}

		if ($code === 200) {
			$data = json_decode(wp_remote_retrieve_body($response), true);
			$waiting = waiting_count(is_array($data) ? $data : array());
			$order->update_meta_data(META_LINK, isset($data['link']) ? esc_url_raw($data['link']) : '');
			$order->update_meta_data(META_EMAIL_LINK, isset($data['emailLink']) ? esc_url_raw($data['emailLink']) : '');
			$order->update_meta_data(META_WAITING, $waiting);
			mark($order, (string) time());
			if ($waiting > 0) {
				$order->add_order_note(sprintf(
					/* translators: 1: number of items, 2: the customer's link */
					_n('Print.App: %1$d item is personalised by the customer after checkout. Their link: %2$s', 'Print.App: %1$d items are personalised by the customer after checkout. Their link: %2$s', $waiting, 'printapp'),
					$waiting,
					customer_link($order)
				));
			}
			return;
		}

		// a refusal that trying again won't change (a wrong key, a bad order): say so once
		if ($code >= 400 && $code < 500 && $code !== 408 && $code !== 429) {
			mark($order, 'failed:' . $code);
			$order->add_order_note(sprintf(
				/* translators: %d: HTTP status code */
				__('Print.App could not record this order for personalising after checkout (HTTP %d). Check the Print.App settings, then contact Print.App support.', 'printapp'),
				$code
			));
			return;
		}

		// Print.App unreachable or busy: try again in a few minutes
		$attempts = (int) $order->get_meta(META_ATTEMPTS) + 1;
		$order->update_meta_data(META_ATTEMPTS, $attempts);
		if ($attempts >= MAX_ATTEMPTS) {
			mark($order, 'failed:unreachable');
			$order->add_order_note(__('Print.App could not be reached to record this order for personalising after checkout. The customer has no link yet: contact Print.App support.', 'printapp'));
			return;
		}
		$order->save_meta_data();
		schedule_retry($order->get_id());
	}

	function mark($order, $value) {
		$order->update_meta_data(META_RECORDED, $value);
		$order->save_meta_data();
	}

	function schedule_retry($order_id) {
		if (function_exists('as_schedule_single_action')) {
			as_schedule_single_action(time() + RETRY_SECONDS, RETRY_HOOK, array($order_id), 'printapp');
		} else {
			wp_schedule_single_event(time() + RETRY_SECONDS, RETRY_HOOK, array($order_id));
		}
	}

	/** How many lines Print.App said wait (not yet finished or locked). */
	function waiting_count($data) {
		$count = 0;
		foreach ((isset($data['items']) && is_array($data['items'])) ? $data['items'] : array() as $item) {
			$state = is_array($item) && isset($item['state']) ? $item['state'] : '';
			if ($state === 'needs_personalising' || $state === 'in_progress') $count++;
		}
		return $count;
	}

	/**
	 * Every product line of the order, as Print.App reads it. A variable product's
	 * variation goes as its SKU (WooCommerce gives a variation without one its parent's)
	 * and its ID: Print.App files variations under the SKU, else the ID (js/variation.js).
	 */
	function order_lines($order) {
		$lines = array();
		foreach ($order->get_items() as $item_id => $item) {
			if (!is_object($item) || !method_exists($item, 'get_product_id')) continue;

			$customization = $item->get_meta(PRINT_APP_CUSTOMIZATION_KEY, true);
			$project_id = (is_array($customization) && !empty($customization['projectId'])) ? (string) $customization['projectId'] : null;

			$variation_id = (int) $item->get_variation_id();
			$product = $item->get_product();
			$sku = ($variation_id && $product && method_exists($product, 'get_sku')) ? (string) $product->get_sku() : '';
			$variant = ($variation_id && $product && method_exists($product, 'get_attribute_summary')) ? (string) $product->get_attribute_summary() : '';

			$lines[] = array(
				'itemId' => (string) $item_id,
				'productId' => (string) $item->get_product_id(),
				'variationId' => $variation_id ? (string) $variation_id : null,
				'variationSku' => $sku !== '' ? $sku : null,
				'name' => $item->get_name(),
				'variant' => $variant !== '' ? $variant : null,
				'quantity' => (int) $item->get_quantity(),
				'projectId' => $project_id,
				'values' => line_values($item),
			);
		}
		return $lines;
	}

	/** The line's visible fields (another plugin's options, the variation's attributes):
	 *  they can fill the design's fields. Hidden (_) and Print.App's own keys are left out. */
	function line_values($item) {
		$values = array();
		foreach ($item->get_meta_data() as $meta) {
			$key = isset($meta->key) ? (string) $meta->key : '';
			if ($key === '' || $key[0] === '_' || $key === PRINT_APP_CUSTOMIZATION_KEY || $key === PRINT_APP_CUSTOMIZATION_PREVIEWS_KEY) continue;
			if (!is_scalar($meta->value)) continue;
			$values[$key] = (string) $meta->value;
			if (count($values) >= 50) break;
		}
		return $values ? $values : null;
	}

	// ── showing the link ──────────────────────────────────────────────────────

	/** The order's meta as saved, even when $order is an older copy. */
	function order_meta($order, $key) {
		$value = $order->get_meta($key);
		if ($value === '' || $value === null) {
			$fresh = wc_get_order($order->get_id());
			if ($fresh) $value = $fresh->get_meta($key);
		}
		return $value;
	}

	/** Items waiting on this order, as recorded (0 when nothing waits or it isn't recorded). */
	function waiting($order) {
		$recorded = (string) order_meta($order, META_RECORDED);
		if (!ctype_digit($recorded)) return 0;
		return (int) order_meta($order, META_WAITING);
	}

	/** For emails: the order-number link (it asks for the email too, so a forwarded email
	 *  opens nothing on its own), else the signed link when the store has no page address. */
	function email_link($order) {
		$link = (string) order_meta($order, META_EMAIL_LINK);
		return $link !== '' ? $link : (string) order_meta($order, META_LINK);
	}

	/** For the thank-you page, My Account and the order note: the signed link, which opens
	 *  the order without signing in. */
	function customer_link($order) {
		$link = (string) order_meta($order, META_LINK);
		return $link !== '' ? $link : (string) order_meta($order, META_EMAIL_LINK);
	}

	function message($count) {
		return sprintf(
			/* translators: %d: number of items */
			_n('%d item on this order still needs personalising before we can print it.', '%d items on this order still need personalising before we can print them.', $count, 'printapp'),
			$count
		);
	}

	/** Words that stay true whatever the customer has done since: the count is only what
	 *  waited when the order was paid (the order page itself shows where each item stands). */
	function neutral_message() {
		return __("Personalise them on your order page, or check the ones you've already done.", 'printapp');
	}

	/** Whether this email may say how many items wait: only the Processing email, sent when
	 *  the order is paid, and only soon after the count was recorded. Every other email (the
	 *  completed one, an invoice the store sends, even minutes later) gets the neutral words:
	 *  the customer may already have finished. */
	function count_is_current($order, $email = null) {
		if (!is_object($email) || !isset($email->id) || $email->id !== COUNT_EMAIL) return false;
		$recorded = (string) order_meta($order, META_RECORDED);
		return ctype_digit($recorded) && (time() - (int) $recorded) < FRESH_SECONDS;
	}

	/** woocommerce_email_order_details: a button in the customer's order emails. */
	function email_block($order, $sent_to_admin, $plain_text, $email = null) {
		if ($sent_to_admin || !is_object($order)) return;
		if (is_object($email) && isset($email->id) && !in_array($email->id, EMAILS, true)) return;
		$count = waiting($order);
		$url = email_link($order);
		if ($count < 1 || $url === '') return;

		$title = __('Personalise your items', 'printapp');
		$current = count_is_current($order, $email);
		$text = $current ? message($count) : neutral_message();
		$button = $current ? __('Personalise now', 'printapp') : __('Open your order page', 'printapp');
		if ($plain_text) {
			echo "\n" . $title . "\n" . $text . "\n" . esc_url($url) . "\n\n";
			return;
		}
		echo '<table cellspacing="0" cellpadding="0" border="0" style="width:100%; border-collapse:collapse; margin:0 0 24px 0;"><tr><td style="padding:16px; border:1px solid #e5e5e5;">'
			. '<h2 style="margin:0 0 8px 0;">' . esc_html($title) . '</h2>'
			. '<p style="margin:0 0 16px 0;">' . esc_html($text) . '</p>'
			. '<a href="' . esc_url($url) . '" style="display:inline-block; padding:12px 20px; background:#1f1f1f; color:#ffffff; text-decoration:none; border-radius:4px; font-weight:bold;">' . esc_html($button) . '</a>'
			. '</td></tr></table>';
	}

	/**
	 * The thank-you page and My Account → order: a button to the order page, once per page.
	 * No count: these pages are seen again after the customer has finished (back from the
	 * order page, or days later), when the count from payment time would be wrong.
	 * woocommerce_order_details_after_order_table ($order) and woocommerce_thankyou
	 * ($order_id) both fire on the classic thank-you page; block themes may fire only one.
	 */
	function order_page_block($order) {
		static $shown = array();
		if (!is_object($order)) $order = wc_get_order($order);
		if (!$order || isset($shown[$order->get_id()])) return;
		$count = waiting($order);
		$url = customer_link($order);
		if ($count < 1 || $url === '') return;
		$shown[$order->get_id()] = true;

		echo '<section class="printapp-personalise" style="margin:24px 0; padding:16px; border:1px solid rgba(0,0,0,.15);">'
			. '<h2>' . esc_html__('Personalise your items', 'printapp') . '</h2>'
			. '<p>' . esc_html(neutral_message()) . '</p>'
			. '<p><a class="button" href="' . esc_url($url) . '">' . esc_html__('Open your order page', 'printapp') . '</a></p>'
			. '</section>';
	}
