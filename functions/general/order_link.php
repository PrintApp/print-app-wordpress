<?php
	// Every order with a design is linked to its Print.App project, and none goes
	// unnoticed without one (2.5.3).
	//
	// Linking: each design on the order is sent to Print.App (POST /v1/customers) with the
	// customer and "Order Id: <id>", which shows the order on the project in the dashboard
	// and stops Print.App deleting the project as an unfinished draft (after 30 days).
	// Until 2.5.3 this was tried once, when the order was created; a failed call only went
	// to the PHP error log, so the project stayed unlinked and was later deleted. Now a
	// failed call is tried again (5 times, a few minutes apart), and if it still fails the
	// store gets an order note and an email.
	//
	// The check: a line whose product needs a design (Print.App's list, see
	// requires_design.php) but carries none gets an order note and an email to the store,
	// so it is caught before production. The cart and checkout already refuse such a line
	// (2.5.2); this is the last net, for a line that got in some other way.
	//
	// Both run when the order is created, when the checkout is processed (classic and
	// blocks) and when it is paid: some checkouts create the order before its items. Each
	// part runs once per order (order meta).
	namespace printapp\functions\order_link;

	use printapp\functions\requires_design as Requires;

	if (!defined('ABSPATH')) exit;

	const META_LINKED = '_printapp_linked_projects';	// project ids Print.App has for this order
	const META_ATTEMPTS = '_printapp_link_attempts';
	const META_LINK_ALERT = '_printapp_link_alerted';
	const META_MISSING_ALERT = '_printapp_missing_design_alerted';

	const RETRY_HOOK = 'print_app_link_order_retry';
	const RETRY_SECONDS = 300;
	const MAX_ATTEMPTS = 5;
	const TIMEOUT = 8;

	function endpoint() {
		return defined('PRINT_APP_UPDATE_USER_ENDPOINT') ? PRINT_APP_UPDATE_USER_ENDPOINT : 'https://api.print.app/v1/customers';
	}

	/** The order, from an id or an order. */
	function order_of($order) {
		if (is_object($order) && method_exists($order, 'get_items')) return $order;
		return function_exists('wc_get_order') ? wc_get_order($order) : null;
	}

	/** projectId => true for every line with a design. */
	function project_ids($order) {
		$ids = array();
		foreach ($order->get_items() as $item) {
			if (!is_object($item) || !method_exists($item, 'get_meta')) continue;
			$design = $item->get_meta(PRINT_APP_CUSTOMIZATION_KEY, true);
			if (is_array($design) && !empty($design['projectId']) && is_scalar($design['projectId']))
				$ids[(string) $design['projectId']] = true;
		}
		return $ids;
	}

	/**
	 * Every hook lands here: link what isn't linked yet, then check for lines without a
	 * design. woocommerce_new_order passes ($order_id, $order): the object is used, because
	 * reading the order again while it is being created can miss items not saved yet.
	 */
	function process($order, $order_object = null) {
		$order = order_of(is_object($order_object) && method_exists($order_object, 'get_items') ? $order_object : $order);
		if (!$order) return;
		link_order($order);
		check_designs($order);
	}

	/** woocommerce_checkout_order_processed passes ($order_id, $posted, $order). */
	function on_checkout_processed($order_id, $posted = null, $order = null) {
		process($order ? $order : $order_id);
	}

	function retry($order_id) {
		$order = order_of($order_id);
		if ($order) link_order($order, true);
	}

	/**
	 * Sends the designs Print.App doesn't have for this order yet. A failed call is
	 * scheduled again; past MAX_ATTEMPTS the store is told once.
	 */
	function link_order($order, $is_retry = false) {
		$ids = project_ids($order);
		if (!$ids) return;

		$linked = $order->get_meta(META_LINKED, true);
		$linked = is_array($linked) ? $linked : array();
		$todo = array_values(array_diff(array_keys($ids), $linked));
		if (!$todo) return;

		$key = get_option('print_app_secret_key');
		if (empty($key)) return;

		// a retry is already waiting: let it run instead of calling twice
		$attempts = (int) $order->get_meta(META_ATTEMPTS, true);
		if (!$is_retry && $attempts > 0) return;

		$response = wp_remote_post(endpoint(), array(
			'headers' => array('Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'),
			'body'    => wp_json_encode(array(
				'projectIds' => $todo,
				'user'       => array(
					'id'         => $order->get_user_id(),
					'first_name' => $order->get_billing_first_name(),
					'last_name'  => $order->get_billing_last_name(),
					'email'      => $order->get_billing_email(),
					'info'       => 'Order Id: ' . $order->get_id(),
				),
			)),
			'timeout' => TIMEOUT,
		));
		$code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);

		if ($code === 200) {
			$order->update_meta_data(META_LINKED, array_values(array_unique(array_merge($linked, $todo))));
			$order->delete_meta_data(META_ATTEMPTS);
			$order->save_meta_data();
			return;
		}

		error_log('[PRINTAPP] Could not link order ' . $order->get_id() . ' to its designs (attempt ' . ($attempts + 1) . '): '
			. (is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . $code));
		$attempts++;
		$order->update_meta_data(META_ATTEMPTS, $attempts);
		$order->save_meta_data();

		if ($attempts < MAX_ATTEMPTS) {
			schedule_retry($order->get_id());
			return;
		}
		if ($order->get_meta(META_LINK_ALERT, true)) return;
		$order->update_meta_data(META_LINK_ALERT, time());
		$order->save_meta_data();
		$order->add_order_note(Requires\text('note_link_failed'));
		alert_store($order, Requires\text('mail_link_failed_subject'), Requires\text('note_link_failed'));
	}

	function schedule_retry($order_id) {
		if (function_exists('as_schedule_single_action')) {
			as_schedule_single_action(time() + RETRY_SECONDS, RETRY_HOOK, array($order_id), 'printapp');
		} else {
			wp_schedule_single_event(time() + RETRY_SECONDS, RETRY_HOOK, array($order_id));
		}
	}

	/** Lines whose product needs a design but carry none: an order note and an email, once. */
	function check_designs($order) {
		if ($order->get_meta(META_MISSING_ALERT, true)) return;
		$names = array();
		foreach ($order->get_items() as $item) {
			if (!is_object($item) || !method_exists($item, 'get_product_id')) continue;
			$design = $item->get_meta(PRINT_APP_CUSTOMIZATION_KEY, true);
			if (is_array($design) && !empty($design['projectId'])) continue;
			if (!Requires\requires($item->get_product_id())) continue;
			$names[] = $item->get_name();
		}
		if (!$names) return;

		$order->update_meta_data(META_MISSING_ALERT, time());
		$order->save_meta_data();
		$note = sprintf(Requires\text('note_missing_design'), implode(', ', $names));
		$order->add_order_note($note);
		alert_store($order, sprintf(Requires\text('mail_missing_subject'), $order->get_order_number()), $note);
	}

	/** An email to the store's admin address, with a link to the order. */
	function alert_store($order, $subject, $text) {
		$to = get_option('admin_email');
		if (empty($to)) return;
		$url = method_exists($order, 'get_edit_order_url') ? $order->get_edit_order_url() : admin_url('post.php?post=' . $order->get_id() . '&action=edit');
		wp_mail($to, $subject, $text . "\n\n" . sprintf(Requires\text('mail_order_line'), $order->get_order_number(), $url));
	}
