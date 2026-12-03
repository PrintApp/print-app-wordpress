<?php
// Harness for personalise after checkout: WordPress / WooCommerce stubs plus a fake
// api.print.app. Runs the real functions/general/personalise.php.
// Not shipped (the WordPress.org release skips dot-folders). From the plugin folder:
//   php .dev/tests/test-personalise.php

namespace {
	define('ABSPATH', __DIR__);
	define('PRINT_APP_CUSTOMIZATION_KEY', 'print_app_customization');
	define('PRINT_APP_CUSTOMIZATION_PREVIEWS_KEY', 'preview');
	define('PRINT_APP_VERSION', '2.5.0');

	$GLOBALS['options'] = array();
	$GLOBALS['orders'] = array();
	$GLOBALS['http'] = array();			// every request sent
	$GLOBALS['responder'] = null;		// callable(args) => response
	$GLOBALS['scheduled'] = array();

	class WP_Error {
		function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
	}
	function is_wp_error($x) { return $x instanceof WP_Error; }
	function get_option($k, $d = false) { return isset($GLOBALS['options'][$k]) ? $GLOBALS['options'][$k] : $d; }
	function wc_get_order($id) { return isset($GLOBALS['orders'][$id]) ? $GLOBALS['orders'][$id]->copy() : false; }
	function wp_json_encode($d) { return json_encode($d); }
	function wp_remote_post($url, $args) {
		$GLOBALS['http'][] = array('url' => $url, 'args' => $args, 'body' => json_decode($args['body'], true));
		return call_user_func($GLOBALS['responder'], $args);
	}
	function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
	function wp_remote_retrieve_body($r) { return $r['body']; }
	function as_schedule_single_action($ts, $hook, $args, $group) { $GLOBALS['scheduled'][] = array('hook' => $hook, 'args' => $args); }
	function wp_schedule_single_event($ts, $hook, $args) { $GLOBALS['scheduled'][] = array('hook' => $hook, 'args' => $args); }
	function __($t, $d = '') { return $t; }
	function esc_html__($t, $d = '') { return htmlspecialchars($t); }
	function _n($one, $many, $n, $d = '') { return $n == 1 ? $one : $many; }
	function esc_url($u) { return $u; }
	function esc_url_raw($u) { return $u; }
	function esc_html($t) { return htmlspecialchars($t); }

	class Meta { function __construct($k, $v) { $this->key = $k; $this->value = $v; } }

	class Product {
		function __construct($sku, $summary) { $this->sku = $sku; $this->summary = $summary; }
		function get_sku() { return $this->sku; }
		function get_attribute_summary() { return $this->summary; }
	}

	class Item {
		function __construct($o) { foreach ($o as $k => $v) $this->$k = $v; }
		function get_product_id() { return $this->product_id; }
		function get_variation_id() { return isset($this->variation_id) ? $this->variation_id : 0; }
		function get_product() { return isset($this->product) ? $this->product : null; }
		function get_name() { return $this->name; }
		function get_quantity() { return isset($this->qty) ? $this->qty : 1; }
		function get_meta($k, $single = true) { return isset($this->meta[$k]) ? $this->meta[$k] : ''; }
		function get_meta_data() { $out = array(); foreach (isset($this->meta) ? $this->meta : array() as $k => $v) $out[] = new Meta($k, $v); return $out; }
	}

	// An order: get_meta reads what this copy loaded; save_meta_data writes to the store
	class Order {
		public $id, $items, $meta = array(), $notes = array(), $dirty = array();
		function __construct($id, $items) { $this->id = $id; $this->items = $items; }
		function copy() { $c = clone $this; $c->dirty = array(); return $c; }
		function get_id() { return $this->id; }
		function get_order_number() { return 'N' . $this->id; }
		function get_billing_email() { return 'pat@example.com'; }
		function get_billing_first_name() { return 'Pat'; }
		function get_billing_last_name() { return 'Doe'; }
		function get_items() { return $this->items; }
		function get_meta($k) { return isset($this->meta[$k]) ? $this->meta[$k] : ''; }
		function update_meta_data($k, $v) { $this->meta[$k] = $v; $this->dirty[$k] = $v; }
		function save_meta_data() { $store = $GLOBALS['orders'][$this->id]; foreach ($this->dirty as $k => $v) $store->meta[$k] = $v; $this->dirty = array(); }
		function add_order_note($n) { $GLOBALS['orders'][$this->id]->notes[] = $n; $this->notes[] = $n; }
	}

	function reply($code, $body = null) { return function () use ($code, $body) { return array('response' => array('code' => $code), 'body' => $body === null ? '' : json_encode($body)); }; }

	$passed = 0; $failed = 0;
	function check($cond, $label) {
		global $passed, $failed;
		if ($cond) { $passed++; return; }
		$failed++;
		echo "FAIL: $label\n";
	}
	function reset_world() {
		$GLOBALS['options'] = array('print_app_secret_key' => 'authkey_test');
		$GLOBALS['orders'] = array();
		$GLOBALS['http'] = array();
		$GLOBALS['scheduled'] = array();
		$GLOBALS['responder'] = reply(204);
	}
	function make_order($id, $items) { $GLOBALS['orders'][$id] = new Order($id, $items); return wc_get_order($id); }
	function capture($fn) { ob_start(); $fn(); return ob_get_clean(); }
	class Email { function __construct($id) { $this->id = $id; } }
}

namespace printapp\functions\personalise {
	require __DIR__ . '/../../functions/general/personalise.php';
}

namespace {
	use printapp\functions\personalise as P;

	$designed = function ($id) { return new Item(array('product_id' => 10, 'name' => 'Mug', 'meta' => array('print_app_customization' => array('projectId' => 'project_' . $id, 'previews' => array())))); };
	$plain = new Item(array('product_id' => 101, 'name' => 'Business cards', 'qty' => 2, 'meta' => array('Paper' => 'Matt', '_hidden' => 'x', 'preview' => '<img>')));
	$variation = new Item(array('product_id' => 200, 'variation_id' => 555, 'product' => new Product('TEE-XL', 'Size: XL'), 'name' => 'T-shirt - XL', 'meta' => array('pa_size' => 'xl')));
	$waiting_reply = array('orderId' => '7', 'link' => 'https://order.print.app/o/TOKEN', 'emailLink' => 'https://order.print.app/acme?order=N7',
		'items' => array(array('itemId' => '2', 'state' => 'needs_personalising'), array('itemId' => '3', 'state' => 'needs_personalising')));

	// 1. a paid order with lines to personalise
	reset_world();
	$order = make_order(7, array(1 => $designed(1), 2 => $plain, 3 => $variation));
	$GLOBALS['responder'] = reply(200, $waiting_reply);
	P\record_paid_order(7, $order);
	check(count($GLOBALS['http']) === 1, 'one call');
	$sent = $GLOBALS['http'][0];
	check($sent['url'] === 'https://api.print.app/v1/orders', 'endpoint');
	check($sent['args']['headers']['Authorization'] === 'Bearer authkey_test', 'the store key');
	check($sent['args']['timeout'] === 8, 'a short timeout');
	check($sent['body']['orderId'] === 7 && $sent['body']['orderNumber'] === 'N7', 'order id and number');
	check($sent['body']['email'] === 'pat@example.com' && $sent['body']['name'] === 'Pat Doe', 'customer');
	check($sent['body']['pluginVersion'] === '2.5.0', 'plugin version');
	check(count($sent['body']['items']) === 3, 'every line, designed too');
	check($sent['body']['items'][0]['projectId'] === 'project_1', 'designed line carries its project');
	$line = $sent['body']['items'][1];
	check($line['itemId'] === '2' && $line['productId'] === '101' && $line['variationId'] === null && $line['variationSku'] === null, 'simple product line');
	check($line['quantity'] === 2 && $line['projectId'] === null, 'quantity, no project');
	check($line['values'] === array('Paper' => 'Matt'), 'visible fields only, not _ or preview');
	$line = $sent['body']['items'][2];
	check($line['variationId'] === '555' && $line['variationSku'] === 'TEE-XL' && $line['variant'] === 'Size: XL', 'variation id, sku, summary');
	// the links land on the very order object the emails get
	check($order->get_meta(P\META_LINK) === 'https://order.print.app/o/TOKEN', 'signed link on the passed order');
	check($order->get_meta(P\META_EMAIL_LINK) === 'https://order.print.app/acme?order=N7', 'email link on the passed order');
	check($order->get_meta(P\META_WAITING) === 2, 'waiting count');
	check(ctype_digit((string) $GLOBALS['orders'][7]->meta[P\META_RECORDED]), 'recorded time saved');
	check(count($GLOBALS['orders'][7]->notes) === 1 && strpos($GLOBALS['orders'][7]->notes[0], '2 items') !== false && strpos($GLOBALS['orders'][7]->notes[0], 'o/TOKEN') !== false, 'order note with count and link');

	// the customer's processing email carries the button with the order-number link
	$html = capture(function () use ($order) { P\email_block($order, false, false, new Email('customer_processing_order')); });
	check(strpos($html, 'Personalise your items') !== false && strpos($html, 'https://order.print.app/acme?order=N7') !== false, 'email button');
	check(strpos($html, '2 items on this order still need personalising') !== false, 'email message');
	$text = capture(function () use ($order) { P\email_block($order, false, true, new Email('customer_invoice')); });
	check(strpos($text, 'https://order.print.app/acme?order=N7') !== false && strpos($text, '<') === false, 'plain text email');
	check(capture(function () use ($order) { P\email_block($order, true, false, new Email('new_order')); }) === '', 'not in the store\'s copy');
	check(capture(function () use ($order) { P\email_block($order, false, false, new Email('customer_note')); }) === '', 'not in other customer emails');
	// an email given an older copy of the order still finds the links
	$old = new Order(7, array());
	check(strpos(capture(function () use ($old) { P\email_block($old, false, false, new Email('customer_completed_order')); }), 'acme?order=N7') !== false, 'older copy reads the saved meta');

	// thank-you page and My Account: the signed link, once per page though both hooks fire,
	// and no count (the page is seen again after the customer has finished)
	$page = capture(function () use ($order) { P\order_page_block($order); P\order_page_block(7); });
	check(substr_count($page, 'Open your order page') === 1 && strpos($page, 'https://order.print.app/o/TOKEN') !== false, 'page button once, signed link');
	check(strpos($page, 'still need') === false && strpos($page, "check the ones you&#039;ve already done") !== false, 'page: neutral words, no count');

	// 2.5.1: only the Processing email (sent at payment) shows the count. An invoice the store
	// sends or the completed email, even minutes later, gets the neutral words: the customer
	// may already have finished (the wp.demo test re-sent an invoice 4 minutes after paying)
	foreach (array('customer_invoice', 'customer_completed_order') as $id) {
		$soon = capture(function () use ($id) { P\email_block(wc_get_order(7), false, false, new Email($id)); });
		check(strpos($soon, 'still need') === false && strpos($soon, 'Open your order page') !== false && strpos($soon, 'acme?order=N7') !== false, "$id right away: neutral words, same link");
	}
	check(strpos(capture(function () { P\email_block(wc_get_order(7), false, false, null); }), 'still need') === false, 'unknown email: neutral words');

	// the Processing email sent (or re-sent) an hour or more after recording: neutral words too
	$GLOBALS['orders'][7]->meta[P\META_RECORDED] = (string) (time() - 3700);
	$late = capture(function () { P\email_block(wc_get_order(7), false, false, new Email('customer_processing_order')); });
	check(strpos($late, 'still need') === false && strpos($late, 'Open your order page') !== false && strpos($late, 'acme?order=N7') !== false, 'late Processing email: neutral words, same link');

	// the next paid hook does nothing
	P\record_paid_order(7);
	check(count($GLOBALS['http']) === 1, 'sent once');

	// 2. every line designed: no call
	reset_world();
	$order = make_order(8, array(1 => $designed(1), 2 => $designed(2)));
	P\record_paid_order(8, $order);
	check(count($GLOBALS['http']) === 0, 'no call for a designed order');
	check($GLOBALS['orders'][8]->meta[P\META_RECORDED] === 'designed', 'marked designed');

	// 3. nothing waits (204): no note, no button
	reset_world();
	$order = make_order(9, array(2 => $plain));
	P\record_paid_order(9, $order);
	check($GLOBALS['orders'][9]->meta[P\META_RECORDED] === 'none', 'marked none');
	check(!$GLOBALS['orders'][9]->notes, 'no note');
	check(capture(function () use ($order) { P\email_block($order, false, false, new Email('customer_processing_order')); }) === '', 'no email button');
	check(capture(function () use ($order) { P\order_page_block($order); }) === '', 'no page button');

	// 4. Print.App unreachable: retried, then given up with a note
	reset_world();
	make_order(10, array(2 => $plain));
	$GLOBALS['responder'] = function () { return new WP_Error('http_request_failed', 'timeout'); };
	P\record_paid_order(10);
	check(count($GLOBALS['scheduled']) === 1 && $GLOBALS['scheduled'][0]['hook'] === P\RETRY_HOOK && $GLOBALS['scheduled'][0]['args'] === array(10), 'retry scheduled');
	check(!isset($GLOBALS['orders'][10]->meta[P\META_RECORDED]), 'not marked, so a later paid hook tries too');
	$GLOBALS['responder'] = reply(503);
	for ($i = 0; $i < 4; $i++) P\retry(10);
	check($GLOBALS['orders'][10]->meta[P\META_RECORDED] === 'failed:unreachable', 'gives up after 5 attempts');
	check(count($GLOBALS['scheduled']) === 4, 'four retries scheduled');
	check(count($GLOBALS['orders'][10]->notes) === 1 && strpos($GLOBALS['orders'][10]->notes[0], 'could not be reached') !== false, 'note when giving up');
	// a retry that succeeds records normally
	reset_world();
	make_order(11, array(2 => $plain));
	$GLOBALS['responder'] = reply(502);
	P\record_paid_order(11);
	$GLOBALS['responder'] = reply(200, $waiting_reply);
	P\retry(11);
	check(ctype_digit((string) $GLOBALS['orders'][11]->meta[P\META_RECORDED]), 'retry records');

	// 5. refused (wrong key): one note, no retry
	reset_world();
	make_order(12, array(2 => $plain));
	$GLOBALS['responder'] = reply(403, array('error' => 'Domain invalid'));
	P\record_paid_order(12);
	check($GLOBALS['orders'][12]->meta[P\META_RECORDED] === 'failed:403' && !$GLOBALS['scheduled'], 'refusal: marked, no retry');
	check(count($GLOBALS['orders'][12]->notes) === 1 && strpos($GLOBALS['orders'][12]->notes[0], 'HTTP 403') !== false, 'refusal note');

	// 6. no key saved: nothing
	reset_world();
	$GLOBALS['options'] = array();
	make_order(13, array(2 => $plain));
	P\record_paid_order(13);
	check(!$GLOBALS['http'] && !isset($GLOBALS['orders'][13]->meta[P\META_RECORDED]), 'no key, no call');

	// 7. no order page address: the email uses the signed link
	reset_world();
	$order = make_order(14, array(2 => $plain));
	$GLOBALS['responder'] = reply(200, array_merge($waiting_reply, array('emailLink' => null)));
	P\record_paid_order(14, $order);
	check(strpos(capture(function () use ($order) { P\email_block($order, false, false, new Email('customer_processing_order')); }), 'o/TOKEN') !== false, 'email falls back to the signed link');

	// 8. recorded with everything already finished (a repeat after the customer was done): no button
	reset_world();
	$order = make_order(15, array(2 => $plain));
	$GLOBALS['responder'] = reply(200, array_merge($waiting_reply, array('items' => array(array('itemId' => '2', 'state' => 'submitted')))));
	P\record_paid_order(15, $order);
	check($order->get_meta(P\META_WAITING) === 0 && !$GLOBALS['orders'][15]->notes, 'nothing waiting: no note');
	check(capture(function () use ($order) { P\order_page_block($order); }) === '', 'nothing waiting: no button');

	echo "\n$passed passed, $failed failed\n";
	exit($failed ? 1 : 0);
}
