<?php
// Harness for the plugin's Send to Lulu code: WordPress / WooCommerce stubs plus a fake Lulu and
// pdf.print.app. Runs the real functions/general/lulu.php and functions/admin/lulu.php.
// Not shipped (the WordPress.org release skips dot-folders). From the plugin folder:
//   php .dev/tests/test-lulu.php

namespace {
	define('ABSPATH', __DIR__);
	define('MINUTE_IN_SECONDS', 60);
	define('HOUR_IN_SECONDS', 3600);
	define('DAY_IN_SECONDS', 86400);
	define('PRINT_APP_CUSTOMIZATION_KEY', 'print_app_customization');

	$GLOBALS['options'] = [];
	$GLOBALS['transients'] = [];
	$GLOBALS['post_meta'] = [];
	$GLOBALS['http'] = [];          // every outgoing request
	$GLOBALS['responders'] = [];    // url-substring => callable(args, url) => response
	$GLOBALS['scheduled'] = [];     // queued actions
	$GLOBALS['schedule_log'] = [];  // every action ever queued
	$GLOBALS['orders'] = [];
	$GLOBALS['uploads_dir'] = sys_get_temp_dir() . '/printapp-lulu-test-' . getmypid();

	class WP_Error {
		private $code, $message, $data;
		function __construct($code = '', $message = '', $data = null) { $this->code = $code; $this->message = $message; $this->data = $data; }
		function get_error_message() { return $this->message; }
		function get_error_data() { return $this->data; }
		function get_error_code() { return $this->code; }
	}
	function is_wp_error($x) { return $x instanceof WP_Error; }
	function __($text, $domain = '') { return $text; }
	function _x($text, $context, $domain = '') { return $text; }
	function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
	function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
	function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; return true; }
	function delete_transient($k) { unset($GLOBALS['transients'][$k]); return true; }
	function get_post_meta($id, $k, $single) { return $GLOBALS['post_meta'][$id][$k] ?? ''; }
	function update_post_meta($id, $k, $v) { $GLOBALS['post_meta'][$id][$k] = $v; }
	function delete_post_meta($id, $k) { unset($GLOBALS['post_meta'][$id][$k]); }
	function wp_json_encode($d) { return json_encode($d); }
	function sanitize_file_name($n) { return preg_replace('/[^A-Za-z0-9._-]/', '', $n); }
	function wp_generate_password($n, $special) { static $i = 0; return str_pad((string) ++$i, $n, 'x'); }
	function wp_upload_dir() { return ['path' => $GLOBALS['uploads_dir'], 'url' => 'https://shop.example/wp-content/uploads', 'error' => false]; }
	function wp_unique_filename($dir, $name) { $base = $name; $i = 1; while (file_exists("$dir/$name")) $name = preg_replace('/\.pdf$/', '-' . $i++ . '.pdf', $base); return $name; }
	function trailingslashit($s) { return rtrim($s, '/\\') . '/'; }
	function wc_get_order($id) { return $GLOBALS['orders'][$id] ?? false; }
	function as_schedule_single_action($ts, $hook, $args, $group) {
		$entry = ['delay' => $ts - ($GLOBALS['now'] ?? time()), 'hook' => $hook, 'args' => $args];
		$GLOBALS['scheduled'][] = $entry;
		$GLOBALS['schedule_log'][] = $entry;
	}
	function as_unschedule_all_actions($hook, $args, $group) { $GLOBALS['scheduled'] = array_values(array_filter($GLOBALS['scheduled'], function ($s) use ($hook, $args) { return !($s['hook'] === $hook && $s['args'] === $args); })); }
	function scheduled($hook) { return array_values(array_filter($GLOBALS['scheduled'], function ($s) use ($hook) { return $s['hook'] === $hook; })); }
	// Action Scheduler runs a queued check: it leaves the queue, then the hook runs
	function run_check($order_id) { as_unschedule_all_actions(\printapp\functions\lulu\STATUS_HOOK, [$order_id], 'printapp'); \printapp\functions\lulu\check_status($order_id); }
	function wp_strip_all_tags($t) { return strip_tags($t); }
	function esc_url($u) { return $u; }
	function esc_url_raw($u) { return $u; }
	function esc_html($t) { return htmlspecialchars($t); }
	function esc_html__($t, $d = '') { return htmlspecialchars($t); }
	function wp_unslash($v) { return $v; }
	function absint($v) { return abs((int) $v); }
	function get_children($args) { return $GLOBALS['children'][$args['post_parent']] ?? []; }
	function wp_get_post_parent_id($id) { return $GLOBALS['parents'][$id] ?? 0; }
	function woocommerce_wp_text_input($field) { $GLOBALS['fields'][] = $field; }
	function get_woocommerce_currency() { return $GLOBALS['currency'] ?? 'USD'; }
	function date_i18n($format, $ts) { return date($format, $ts); }
	class FakeLogger { function warning($m, $c) { $GLOBALS['logged'][] = $m; } }
	function wc_get_logger() { return new FakeLogger(); }

	function respond($url, $args) {
		$GLOBALS['http'][] = ['url' => $url, 'args' => $args];
		foreach ($GLOBALS['responders'] as $needle => $fn) {
			if (strpos($url, $needle) === false) continue;
			$response = $fn($args, $url);
			// WordPress writes a streamed body to the file instead of returning it
			if (!is_wp_error($response) && !empty($args['stream']) && !empty($args['filename'])) file_put_contents($args['filename'], $response['body']);
			return $response;
		}
		return new WP_Error('http', "no responder for $url");
	}
	function wp_remote_post($url, $args) { return respond($url, $args + ['method' => 'POST']); }
	function wp_remote_get($url, $args) { return respond($url, $args + ['method' => 'GET']); }
	function wp_remote_request($url, $args) { return respond($url, $args); }
	function wp_remote_retrieve_response_code($r) { return $r['code']; }
	function wp_remote_retrieve_body($r) { return $r['body']; }

	class FakeItem {
		public $variation_id = 0;
		function __construct(public $name, public $qty, public $product_id, public $meta) {}
		function get_meta($k, $single) { return $this->meta[$k] ?? ''; }
		function get_name() { return $this->name; }
		function get_quantity() { return $this->qty; }
		function get_product_id() { return $this->product_id; }
		function get_variation_id() { return $this->variation_id; }
	}
	class FakeOrder {
		public $meta = [], $notes = [], $saved = 0, $status = 'processing', $shipping = [];
		function __construct(public $id, public $items, public $addr) {}
		function get_id() { return $this->id; }
		function get_order_number() { return (string) $this->id; }
		function get_items() { return $this->items; }
		function get_meta($k) { return $this->meta[$k] ?? ''; }
		function update_meta_data($k, $v) { $this->meta[$k] = $v; }
		function delete_meta_data($k) { unset($this->meta[$k]); }
		function add_order_note($n) { $this->notes[] = $n; }
		function save() { $this->saved++; }
		function get_status() { return $this->status; }
		function update_status($status, $note = '') { $this->status = $status; if ($note) $this->notes[] = $note; }
		function get_shipping_methods() { return $this->shipping; }
		function has_shipping_address() { return !empty($this->addr['shipping_address_1']); }
		function __call($m, $a) { return $this->addr[substr($m, 4)] ?? ''; }   // get_billing_city -> billing_city
	}
	class FakeShippingLine {
		function __construct(public $method_id, public $meta) {}
		function get_method_id() { return $this->method_id; }
		function get_meta($k) { return $this->meta[$k] ?? ''; }
	}
}

namespace printapp\functions\lulu {
	// a clock the tests can move: time() in lulu.php resolves here before the global one
	function time() { return $GLOBALS['now'] ?? \time(); }
}

namespace {
	$plugin = dirname(__DIR__, 2);
	require "$plugin/functions/general/lulu.php";
	require "$plugin/functions/admin/lulu.php";

	use printapp\functions\lulu;

	$failed = 0;
	function check($name, $ok, $detail = '') { global $failed; if (!$ok) $failed++; echo ($ok ? 'PASS' : 'FAIL') . "  $name" . ($detail !== '' ? "  ($detail)" : '') . "\n"; }

	function uploaded() { return glob($GLOBALS['uploads_dir'] . '/*.pdf') ?: []; }

	function reset_world() {
		$GLOBALS['options'] = [
			'print_app_lulu_enabled' => 'on', 'print_app_lulu_environment' => 'sandbox',
			'print_app_lulu_client_key' => 'key123', 'print_app_lulu_client_secret' => 'secret456',
			'print_app_lulu_shipping_level' => 'GROUND', 'admin_email' => 'owner@shop.example',
		];
		$GLOBALS['transients'] = []; $GLOBALS['http'] = []; $GLOBALS['scheduled'] = []; $GLOBALS['schedule_log'] = [];
		$GLOBALS['children'] = []; $GLOBALS['parents'] = []; $GLOBALS['fields'] = []; $_POST = [];
		unset($GLOBALS['now'], $GLOBALS['currency']);
		if (!is_dir($GLOBALS['uploads_dir'])) mkdir($GLOBALS['uploads_dir'], 0777, true);
		foreach (uploaded() as $file) unlink($file);
		$GLOBALS['post_meta'] = [
			10 => ['_print_app_lulu_pod_package_id' => '0600X0900.FC.STD.CO.080CW444.MXX', '_print_app_lulu_interior_url' => 'https://shop.example/interior.pdf'],
			20 => [],   // not a Lulu product
		];
		$GLOBALS['responders'] = [
			'/openid-connect/token' => function () { return ['code' => 200, 'body' => json_encode(['access_token' => 'tok-1', 'expires_in' => 3600])]; },
			'pdf.print.app/' => function () { return ['code' => 200, 'body' => "%PDF-1.7\n..."]; },
			'/print-jobs/' => function () { return ['code' => 201, 'body' => json_encode(['id' => 98765, 'status' => ['name' => 'CREATED']])]; },
		];
	}
	function make_order($id, $shipping = true) {
		$design = ['projectId' => 'project_abc', 'previews' => []];
		$addr = [
			'billing_first_name' => 'Ann', 'billing_last_name' => 'Billing', 'billing_address_1' => '1 Bill St', 'billing_city' => 'Billtown',
			'billing_country' => 'US', 'billing_state' => 'NY', 'billing_postcode' => '10001', 'billing_phone' => '+1 212 555 0100', 'billing_email' => 'ann@example.com',
		];
		if ($shipping) $addr += [
			'shipping_first_name' => 'Sam', 'shipping_last_name' => 'Ship', 'shipping_company' => '', 'shipping_address_1' => '9 Ship Rd', 'shipping_address_2' => 'Apt 2',
			'shipping_city' => 'Shiptown', 'shipping_country' => 'GB', 'shipping_state' => '', 'shipping_postcode' => 'PO1 3AX', 'shipping_phone' => '',
		];
		$order = new FakeOrder($id, [
			501 => new FakeItem('Personalised Notebook', 2, 10, [PRINT_APP_CUSTOMIZATION_KEY => $design]),
			502 => new FakeItem('Gift Card', 1, 20, [PRINT_APP_CUSTOMIZATION_KEY => ['projectId' => 'project_zzz']]),
			503 => new FakeItem('Plain Notebook', 1, 10, []),   // Lulu product, but no design
		], $addr);
		$GLOBALS['orders'][$id] = $order;
		return $order;
	}
	// an order of $n personalised notebooks, each with its own design
	function make_big_order($id, $n) {
		$items = [];
		for ($i = 1; $i <= $n; $i++) $items[600 + $i] = new FakeItem("Planner $i", 1, 10, [PRINT_APP_CUSTOMIZATION_KEY => ['projectId' => "project_$i"]]);
		$order = new FakeOrder($id, $items, ['billing_first_name' => 'Ann', 'billing_last_name' => 'B', 'billing_address_1' => '1 St', 'billing_city' => 'Town', 'billing_country' => 'US', 'billing_state' => 'NY', 'billing_postcode' => '10001', 'billing_email' => 'ann@example.com']);
		$GLOBALS['orders'][$id] = $order;
		return $order;
	}
	function last_request($needle) { foreach (array_reverse($GLOBALS['http']) as $r) if (strpos($r['url'], $needle) !== false) return $r; return null; }
	function requests($needle) { return array_values(array_filter($GLOBALS['http'], function ($r) use ($needle) { return strpos($r['url'], $needle) !== false; })); }

	// 1. paid order -> queued -> sent
	reset_world(); $order = make_order(1001);
	lulu\queue_order(1001);
	check('paid order is queued, not sent inline', count($GLOBALS['scheduled']) === 1 && $GLOBALS['scheduled'][0]['delay'] <= 1 && !$GLOBALS['http']);
	lulu\send_order(1001);

	$token = last_request('/openid-connect/token');
	check('token from the sandbox with Basic key:secret', $token && strpos($token['url'], 'https://api.sandbox.lulu.com/auth/realms/glasstree/protocol/openid-connect/token') === 0
		&& $token['args']['headers']['Authorization'] === 'Basic ' . base64_encode('key123:secret456') && $token['args']['body']['grant_type'] === 'client_credentials');

	$job = last_request('/print-jobs/');
	$payload = json_decode($job['args']['body'], true);
	check('print job posted to sandbox with bearer token', $job['url'] === 'https://api.sandbox.lulu.com/print-jobs/' && $job['args']['method'] === 'POST' && $job['args']['headers']['Authorization'] === 'Bearer tok-1');
	check('only the designed Lulu line is sent', count($payload['line_items']) === 1 && $payload['line_items'][0]['external_id'] === 'wc-item-501');
	$line = $payload['line_items'][0];
	check('line: title, quantity, product, cover copy, interior', $line['title'] === 'Personalised Notebook' && $line['quantity'] === 2
		&& $line['printable_normalization']['pod_package_id'] === '0600X0900.FC.STD.CO.080CW444.MXX'
		&& strpos($line['printable_normalization']['cover']['source_url'], 'https://shop.example/wp-content/uploads/printapp-cover-1001-') === 0
		&& $line['printable_normalization']['interior']['source_url'] === 'https://shop.example/interior.pdf', json_encode($line));
	$pdf = last_request('pdf.print.app/project_abc');
	check('cover PDF fetched from pdf.print.app and streamed to a file in uploads', $pdf && $pdf['args']['stream'] === true && strpos($pdf['args']['filename'], $GLOBALS['uploads_dir']) === 0
		&& count(uploaded()) === 1 && strncmp(file_get_contents(uploaded()[0]), '%PDF', 4) === 0);
	check('job fields: external id, contact email, shipping level', $payload['external_id'] === 'wc-1001' && $payload['contact_email'] === 'owner@shop.example' && $payload['shipping_level'] === 'GROUND');
	$a = $payload['shipping_address'];
	check('shipping address from the shipping fields', $a['name'] === 'Sam Ship' && $a['street1'] === '9 Ship Rd' && $a['street2'] === 'Apt 2' && $a['city'] === 'Shiptown' && $a['country_code'] === 'GB' && $a['postcode'] === 'PO1 3AX', json_encode($a));
	check('empty fields dropped; phone and email fall back to billing', !isset($a['state_code']) && !isset($a['organization']) && $a['phone_number'] === '+1 212 555 0100' && $a['email'] === 'ann@example.com');
	check('order records the job and a note', $order->meta[lulu\META_JOB] === '98765' && $order->meta[lulu\META_STATUS] === 'CREATED' && strpos(end($order->notes), 'print job #98765') !== false && strpos(end($order->notes), '(sandbox)') !== false);
	check('a sent order keeps no send queued, and no step state', !scheduled(lulu\SEND_HOOK) && empty($order->meta[lulu\META_RUNNING]) && empty($order->meta[lulu\META_COVERS]));

	// 2. never sent twice
	$before = count($GLOBALS['http']);
	lulu\send_order(1001); lulu\queue_order(1001);
	check('an order with a print job is not sent or queued again', count($GLOBALS['http']) === $before && !scheduled(lulu\SEND_HOOK));
	\printapp\functions\admin\lulu_order_action_send($order);
	check('manual send on a sent order only adds a note', !scheduled(lulu\SEND_HOOK) && strpos(end($order->notes), 'already sent') !== false);

	// 3. billing address when there is no shipping address
	reset_world(); make_order(1002, false); lulu\send_order(1002);
	$a = json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_address'];
	check('billing address used when the order has no shipping address', $a['name'] === 'Ann Billing' && $a['street1'] === '1 Bill St' && $a['state_code'] === 'NY' && $a['country_code'] === 'US', json_encode($a));

	// 3b. the phone: the customer's first, then the store's fallback; none at all gets a plain note (2.4.7)
	reset_world(); $order = make_order(1060, false); $order->addr['billing_phone'] = '';
	$GLOBALS['options']['print_app_lulu_fallback_phone'] = '+1 555 0100';
	lulu\send_order(1060);
	check('an order without a phone is sent with the store\'s fallback', json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_address']['phone_number'] === '+1 555 0100');
	reset_world(); make_order(1061, false); $GLOBALS['options']['print_app_lulu_fallback_phone'] = '+1 555 0100';
	lulu\send_order(1061);
	check('the customer\'s own phone comes before the fallback', json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_address']['phone_number'] === '+1 212 555 0100');
	reset_world(); $order = make_order(1062, false); $order->addr['billing_phone'] = '';
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 400, 'body' => json_encode(['shipping_address' => ['detail' => ['errors' => [['code' => 'REQUIRED', 'path' => 'phone_number', 'message' => 'Field phone_number is required']]]]])]; };
	lulu\send_order(1062);
	check('no phone and no fallback: a plain note says what to add, and where', !isset(json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_address']['phone_number'])
		&& strpos(end($order->notes), 'needs a phone number') !== false && strpos(end($order->notes), 'Phone for deliveries without one') !== false && strpos(end($order->notes), 'REQUIRED') === false && !scheduled(lulu\SEND_HOOK), end($order->notes));

	// 4. Lulu rejects the job (400): not retried
	reset_world(); $order = make_order(1003);
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 400, 'body' => json_encode(['shipping_address' => ['street1' => ['Ensure this field has no more than 30 characters.']]])]; };
	lulu\send_order(1003);
	check('a 400 is not retried; the note carries Lulu\'s reason', !$GLOBALS['scheduled'] && $order->meta[lulu\META_STATUS] === 'NOT_SENT' && empty($order->meta[lulu\META_JOB])
		&& strpos(end($order->notes), 'no more than 30 characters') !== false && strpos(end($order->notes), 'Send Print.App designs to Lulu') !== false);
	check('...and the cover already made is kept for the next send', count((array) $order->meta[lulu\META_COVERS]) === 1);

	// 5. cover render fails: retried after 15 min, then 1 h, then stops
	reset_world(); $order = make_order(1004);
	$GLOBALS['responders']['pdf.print.app/'] = function () { return ['code' => 502, 'body' => 'Bad gateway']; };
	lulu\send_order(1004); lulu\send_order(1004); lulu\send_order(1004);
	$retries = array_values(array_filter(array_column(array_filter($GLOBALS['schedule_log'], function ($s) { return $s['hook'] === lulu\SEND_HOOK; }), 'delay'), function ($d) { return $d !== lulu\SAFETY_NET_SECONDS; }));
	check('render failures retry at 15 min then 1 h, then stop', $retries === [900, 3600] && !scheduled(lulu\SEND_HOOK) && (int) $order->meta[lulu\META_ATTEMPTS] === 3, json_encode($retries));
	check('no print job was created, and a failed download leaves no file', !last_request('/print-jobs/') && !uploaded());

	// 6. a token that expired early: refreshed once and the call repeated
	reset_world(); $order = make_order(1005);
	$GLOBALS['transients']['print_app_lulu_token_' . md5('https://api.sandbox.lulu.com' . 'key123')] = 'stale-token';
	$calls = 0;
	$GLOBALS['responders']['/print-jobs/'] = function ($args) use (&$calls) {
		$calls++;
		return $args['headers']['Authorization'] === 'Bearer stale-token' ? ['code' => 401, 'body' => '{}'] : ['code' => 201, 'body' => json_encode(['id' => 5, 'status' => ['name' => 'UNPAID']])];
	};
	lulu\send_order(1005);
	check('401 refreshes the token and repeats the call once', $calls === 2 && $order->meta[lulu\META_JOB] === '5');

	// 7. production host
	reset_world(); $GLOBALS['options']['print_app_lulu_environment'] = 'production'; make_order(1006); lulu\send_order(1006);
	check('production uses api.lulu.com', strpos(last_request('/print-jobs/')['url'], 'https://api.lulu.com/print-jobs/') === 0);

	// 8. disabled or not configured: nothing happens
	reset_world(); $GLOBALS['options']['print_app_lulu_enabled'] = ''; make_order(1007); lulu\queue_order(1007); lulu\send_order(1007);
	check('switched off: nothing is queued or sent', !$GLOBALS['scheduled'] && !$GLOBALS['http']);

	// 9. status refresh with tracking
	reset_world(); $order = make_order(1008); $order->meta[lulu\META_JOB] = '777';
	$GLOBALS['responders']['/print-jobs/'] = function ($args, $url) {
		if (strpos($url, '/print-jobs/777/') === false || $args['method'] !== 'GET') return ['code' => 404, 'body' => '{}'];
		return ['code' => 200, 'body' => json_encode(['status' => ['name' => 'SHIPPED'], 'line_items' => [['tracking_urls' => ['https://track.example/1']]]])];
	};
	lulu\refresh_status($order);
	check('refresh records the status and tracking link', $order->meta[lulu\META_STATUS] === 'SHIPPED' && strpos(end($order->notes), 'https://track.example/1') !== false);

	// 9b. a rejected job: Lulu's reasons reach the note
	reset_world(); $order = make_order(1009); $order->meta[lulu\META_JOB] = '888';
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 200, 'body' => json_encode(['status' => ['name' => 'REJECTED'], 'line_items' => [
		['title' => 'Personalised Notebook', 'status' => ['name' => 'REJECTED', 'messages' => ['printable_normalization' => ['cover' => ['Book Size: Your PDF dimensions are 3.458" x 2.208"']]]]],
	]])]; };
	lulu\refresh_status($order);
	check('a rejection note carries Lulu\'s reason', $order->meta[lulu\META_STATUS] === 'REJECTED' && strpos(end($order->notes), 'Cover (Personalised Notebook): Book Size') !== false, end($order->notes));

	// 9c. an accepted, unpaid job says what to do next
	reset_world(); $order = make_order(1010); $order->meta[lulu\META_JOB] = '999';
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 200, 'body' => json_encode(['status' => ['name' => 'UNPAID'], 'line_items' => [['title' => 'Personalised Notebook', 'status' => ['name' => 'UNPAID', 'messages' => []]]]])]; };
	lulu\refresh_status($order);
	check('an unpaid note says the files were accepted', $order->meta[lulu\META_STATUS] === 'UNPAID' && strpos(end($order->notes), 'Lulu accepted the files') !== false, end($order->notes));
	$actions = \printapp\functions\admin\lulu_order_actions([], $order);
	check('an accepted job offers refresh, not a resend', isset($actions['print_app_lulu_refresh']) && !isset($actions['print_app_lulu_send']), json_encode($actions));
	\printapp\functions\admin\lulu_order_action_send($order);
	check('sending an accepted job again is refused', $order->meta[lulu\META_JOB] === '999' && !$GLOBALS['scheduled'] && strpos(end($order->notes), 'already sent') !== false);

	// 9d. a rejected job can be sent again, by hand only
	reset_world(); $order = make_order(1011); $order->meta[lulu\META_JOB] = '888'; $order->meta[lulu\META_COVERS] = ['501:project_abc' => 'https://shop.example/old-cover.pdf'];
	$GLOBALS['responders']['/print-jobs/'] = function ($args) {
		if ($args['method'] === 'GET') return ['code' => 200, 'body' => json_encode(['status' => ['name' => 'REJECTED'], 'line_items' => []])];
		return ['code' => 201, 'body' => json_encode(['id' => 889, 'status' => ['name' => 'CREATED']])];
	};
	check('a fresh order offers send, not resend', isset(\printapp\functions\admin\lulu_order_actions([], make_order(1012))['print_app_lulu_send']));
	lulu\refresh_status($order);
	check('a rejection note says how to send again', strpos(end($order->notes), 'Send Print.App designs to Lulu again') !== false, end($order->notes));
	$actions = \printapp\functions\admin\lulu_order_actions([], $order);
	check('a rejected job offers "send again" and refresh', ($actions['print_app_lulu_send'] ?? '') === 'Send Print.App designs to Lulu again' && isset($actions['print_app_lulu_refresh']), json_encode($actions));
	lulu\queue_order(1011);
	check('a rejected order is not re-sent automatically', !$GLOBALS['scheduled']);
	\printapp\functions\admin\lulu_order_action_send($order);
	check('send again clears the old job and its covers, and queues the order', empty($order->meta[lulu\META_JOB]) && empty($order->meta[lulu\META_STATUS]) && empty($order->meta[lulu\META_COVERS]) && count(scheduled(lulu\SEND_HOOK)) === 1
		&& strpos(end($order->notes), 'print job #888 was REJECTED') !== false, end($order->notes));
	lulu\send_order(1011);
	$cover = json_decode(last_request('/print-jobs/')['args']['body'], true)['line_items'][0]['printable_normalization']['cover']['source_url'];
	check('the resend creates a new print job with a freshly made cover', $order->meta[lulu\META_JOB] === '889' && $order->meta[lulu\META_STATUS] === 'CREATED' && strpos($cover, 'old-cover') === false && strpos(end($order->notes), 'print job #889') !== false);

	// 9e. a canceled job can be sent again too
	reset_world(); $order = make_order(1013); $order->meta[lulu\META_JOB] = '777'; $order->meta[lulu\META_STATUS] = 'CANCELED';
	check('a canceled job offers "send again"', isset(\printapp\functions\admin\lulu_order_actions([], $order)['print_app_lulu_send']) && lulu\can_resend($order));

	// 10. cover size helper
	reset_world();
	$GLOBALS['responders']['/cover-dimensions/'] = function ($args) { $b = json_decode($args['body'], true); return ['code' => 201, 'body' => json_encode(['width' => '324.866', 'height' => '234.950', 'unit' => $b['unit']])]; };
	$size = lulu\cover_size('0600X0900.FC.STD.CO.080CW444.MXX', 120);
	$req = json_decode(last_request('/cover-dimensions/')['args']['body'], true);
	check('cover size asks Lulu in mm and formats it', $size === '324.9 × 235 mm' && $req['interior_page_count'] === 120 && $req['unit'] === 'mm', $size);

	// 11. keys saved, sending still off: the tab is there, nothing is sent, a sent job can be followed
	reset_world(); $GLOBALS['options']['print_app_lulu_enabled'] = '';
	check('with keys saved but sending off, products get the Lulu tab', isset(\printapp\functions\admin\add_lulu_product_tab([])['print_app_lulu']) && lulu\connected() && !lulu\enabled());
	$order = make_order(1020); lulu\queue_order(1020); lulu\send_order(1020);
	check('...and nothing is queued or sent', !$GLOBALS['scheduled'] && !$GLOBALS['http']);
	$order->meta[lulu\META_JOB] = '1';
	$actions = \printapp\functions\admin\lulu_order_actions([], $order);
	check('...but a sent job can still be refreshed', isset($actions['print_app_lulu_refresh']) && !isset($actions['print_app_lulu_send']), json_encode($actions));
	reset_world(); $GLOBALS['options']['print_app_lulu_client_key'] = '';
	check('no keys: no Lulu tab', \printapp\functions\admin\add_lulu_product_tab([]) === []);

	// 12. variations: a variation's own Lulu product wins; otherwise the product's
	reset_world(); $order = make_order(1021);
	$order->items[501]->variation_id = 601;
	$GLOBALS['post_meta'][601] = [lulu\META_POD => '0600X0900.FC.STD.CO.080CW444.GXX'];
	lulu\send_order(1021);
	$pods = array_column(array_column(json_decode(last_request('/print-jobs/')['args']['body'], true)['line_items'], 'printable_normalization'), 'pod_package_id');
	check('a variation with its own Lulu product is sent as that product', $pods === ['0600X0900.FC.STD.CO.080CW444.GXX'], json_encode($pods));
	reset_world(); $order = make_order(1022); $order->items[501]->variation_id = 602; lulu\send_order(1022);
	$pods = array_column(array_column(json_decode(last_request('/print-jobs/')['args']['body'], true)['line_items'], 'printable_normalization'), 'pod_package_id');
	check('a variation without one uses the product\'s', $pods === ['0600X0900.FC.STD.CO.080CW444.MXX'], json_encode($pods));
	reset_world(); $GLOBALS['post_meta'][10][lulu\META_POD] = ''; $order = make_order(1023);
	$order->items[501]->variation_id = 603; $GLOBALS['post_meta'][603] = [lulu\META_POD => 'VARIATION.ONLY'];
	check('a product whose variations carry the Lulu products is still sent', count(lulu\order_lines($order)) === 1 && lulu\order_lines($order)[0]['settings']['pod_package_id'] === 'VARIATION.ONLY');

	// 13. the Lulu tab explains a missing cover size
	reset_world();
	$GLOBALS['responders']['/cover-dimensions/'] = function () { return ['code' => 403, 'body' => 'error code: 1010']; };
	$_POST = [lulu\META_POD => '0600x0900.fc.std.co.080cw444.mxx ', '_print_app_lulu_interior_url' => 'https://shop.example/i.pdf', '_print_app_lulu_page_count' => '169'];
	\printapp\functions\admin\save_lulu_product_fields(30);
	$error = $GLOBALS['post_meta'][30]['_print_app_lulu_cover_error'] ?? '';
	check('a refused cover size keeps Lulu\'s reason, even when it isn\'t JSON', strpos($error, 'HTTP 403') !== false && strpos($error, 'error code: 1010') !== false && empty($GLOBALS['post_meta'][30]['_print_app_lulu_cover_size']), $error);
	check('...and the tab shows it', strpos(\printapp\functions\admin\lulu_cover_size_text(30, 'X', 169), 'error code: 1010') !== false);
	check('the Lulu product is cleaned up and upper-cased', $GLOBALS['post_meta'][30][lulu\META_POD] === '0600X0900.FC.STD.CO.080CW444.MXX');
	$GLOBALS['responders']['/cover-dimensions/'] = function () { return ['code' => 201, 'body' => json_encode(['width' => '311.150', 'height' => '234.950'])]; };
	\printapp\functions\admin\save_lulu_product_fields(30);
	check('saving again retries and replaces the error with the size', ($GLOBALS['post_meta'][30]['_print_app_lulu_cover_size'] ?? '') === '311.2 × 235 mm' && empty($GLOBALS['post_meta'][30]['_print_app_lulu_cover_error']));
	$calls = count($GLOBALS['http']);
	\printapp\functions\admin\save_lulu_product_fields(30);
	check('...and an unchanged product doesn\'t ask Lulu again', count($GLOBALS['http']) === $calls);
	check('no page count: the tab asks for it', strpos(\printapp\functions\admin\lulu_cover_size_text(31, 'X', ''), 'interior page count') !== false);
	$GLOBALS['fields'] = []; $GLOBALS['post'] = (object) ['ID' => 30]; ob_start(); \printapp\functions\admin\lulu_product_panel(); ob_end_clean();
	check('the Lulu product field has no look-alike placeholder', empty($GLOBALS['fields'][0]['placeholder']) && empty($GLOBALS['fields'][0]['desc_tip']) && strpos($GLOBALS['fields'][0]['description'], 'such as') !== false);

	// 14. variation fields: saved, cover size from the product's page count, refreshed with it
	$GLOBALS['parents'][701] = 30; $GLOBALS['children'][30] = [701];
	$_POST = ['print_app_lulu_variation_pod' => [0 => '0600X0900.FC.STD.CO.080CW444.GXX']];
	\printapp\functions\admin\save_lulu_variation_fields(701, 0);
	check('a variation\'s Lulu product is saved with its cover size', $GLOBALS['post_meta'][701][lulu\META_POD] === '0600X0900.FC.STD.CO.080CW444.GXX' && ($GLOBALS['post_meta'][701]['_print_app_lulu_cover_size'] ?? '') === '311.2 × 235 mm');
	$GLOBALS['responders']['/cover-dimensions/'] = function ($args) { return ['code' => 201, 'body' => json_encode(['width' => '320', 'height' => '234.950'])]; };
	$_POST = [lulu\META_POD => '0600X0900.FC.STD.CO.080CW444.MXX', '_print_app_lulu_interior_url' => 'https://shop.example/i.pdf', '_print_app_lulu_page_count' => '300'];
	\printapp\functions\admin\save_lulu_product_fields(30);
	check('a new page count on the product updates its variations\' cover sizes', ($GLOBALS['post_meta'][701]['_print_app_lulu_cover_size'] ?? '') === '320 × 235 mm');

	// 15. automatic status checks
	reset_world(); $order = make_order(1030); lulu\send_order(1030);
	$checks = scheduled(lulu\STATUS_HOOK);
	check('a sent order gets its first status check after 30 minutes', count($checks) === 1 && abs($checks[0]['delay'] - 1800) <= 1 && $checks[0]['args'] === [1030]);
	$status = 'UNPAID'; $tracking = [];
	$GLOBALS['responders']['/print-jobs/'] = function ($args, $url) use (&$status, &$tracking) {
		return ['code' => 200, 'body' => json_encode(['status' => ['name' => $status], 'line_items' => [['title' => 'Personalised Notebook', 'tracking_urls' => $tracking]]])];
	};
	$notes = count($order->notes);
	run_check(1030);
	check('a check that finds a new status adds a note and schedules the next in 6 hours', count($order->notes) === $notes + 1 && count(scheduled(lulu\STATUS_HOOK)) === 1 && abs(scheduled(lulu\STATUS_HOOK)[0]['delay'] - 21600) <= 1);
	run_check(1030);
	check('a check that finds nothing new adds no note', count($order->notes) === $notes + 1 && count(scheduled(lulu\STATUS_HOOK)) === 1);
	$status = 'SHIPPED'; $tracking = ['https://track.example/9'];
	run_check(1030);
	check('shipped: a note with tracking, no more checks', strpos(end($order->notes), 'https://track.example/9') !== false && !scheduled(lulu\STATUS_HOOK) && $order->meta[lulu\META_TRACKING] === ['https://track.example/9']);
	check('...and the order is left alone with "Complete shipped orders" off', $order->status === 'processing');
	$order->meta[lulu\META_SENT_AT] = time() - 50 * 86400; $status = 'UNPAID';
	run_check(1030);
	check('checks stop after 45 days', !scheduled(lulu\STATUS_HOOK));
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 503, 'body' => 'down']; };
	$order->meta[lulu\META_SENT_AT] = time(); $notes = count($order->notes);
	run_check(1030);
	check('a check that can\'t reach Lulu adds no note and tries again later', count($order->notes) === $notes && count(scheduled(lulu\STATUS_HOOK)) === 1);

	// 16. "Complete shipped orders": only when every item went to Lulu
	reset_world(); $GLOBALS['options']['print_app_lulu_complete_on_ship'] = 'on';
	$GLOBALS['responders']['/print-jobs/'] = function () { return ['code' => 200, 'body' => json_encode(['status' => ['name' => 'SHIPPED'], 'line_items' => [['tracking_urls' => ['https://track.example/5']]]])]; };
	$order = make_order(1031); $order->meta[lulu\META_JOB] = '5';
	lulu\refresh_status($order, true);
	check('an order with other items isn\'t completed', $order->status === 'processing');
	$order = make_order(1032); $order->meta[lulu\META_JOB] = '5'; unset($order->items[502], $order->items[503]);
	lulu\refresh_status($order, true);
	check('an order whose items all went to Lulu is completed when shipped', $order->status === 'completed');
	ob_start(); lulu\email_tracking($order, false, false, (object) ['id' => 'customer_completed_order']); $html = ob_get_clean();
	ob_start(); lulu\email_tracking($order, false, false, (object) ['id' => 'customer_processing_order']); $other = ob_get_clean();
	check('the "order complete" email carries the tracking link, other emails don\'t', strpos($html, 'https://track.example/5') !== false && $other === '');

	// 17. the customer's shipping choice reaches Lulu
	reset_world(); $order = make_order(1040);
	$order->shipping = [new FakeShippingLine('flat_rate', []), new FakeShippingLine(lulu\SHIPPING_METHOD, [lulu\META_RATE_LEVEL => 'EXPRESS'])];
	lulu\send_order(1040);
	check('an order shipped with the Lulu method is sent with the customer\'s level', json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_level'] === 'EXPRESS');
	reset_world(); $order = make_order(1041); $order->shipping = [new FakeShippingLine('flat_rate', [])];
	lulu\send_order(1041);
	check('any other shipping method uses the store\'s level', json_decode(last_request('/print-jobs/')['args']['body'], true)['shipping_level'] === 'GROUND');
	reset_world(); $order = make_order(1042); $order->shipping = [new FakeShippingLine(lulu\SHIPPING_METHOD, [lulu\META_RATE_LEVEL => 'TELEPORT'])];
	check('an unknown level falls back to the store\'s', lulu\shipping_level($order) === 'GROUND');

	// 18. checkout rates from Lulu's shipping options
	reset_world(); $GLOBALS['post_meta'][10]['_print_app_lulu_page_count'] = 169; $GLOBALS['logged'] = [];
	$GLOBALS['responders']['/shipping-options/'] = function () { return ['code' => 200, 'body' => json_encode([
		['level' => 'EXPRESS', 'cost_excl_tax' => '35.74', 'currency' => 'USD', 'min_delivery_date' => '2026-11-19', 'max_delivery_date' => '2026-11-24'],
		['level' => 'MAIL', 'cost_excl_tax' => '5.69', 'currency' => 'USD', 'min_delivery_date' => '2026-11-27', 'max_delivery_date' => '2026-12-02'],
		['level' => 'GROUND_HD', 'cost_excl_tax' => '13.74', 'currency' => 'USD'],
	])]; };
	$cart = [['product_id' => 10, 'variation_id' => 0, 'quantity' => 2]];
	$to = ['country' => 'US', 'state' => 'NY', 'postcode' => '10001', 'city' => 'New York', 'address' => '1 Test St'];
	$rates = lulu\shipping_rates($cart, $to, ['levels' => ['MAIL', 'EXPRESS'], 'markup_percent' => '10', 'markup_fixed' => '1', 'show_dates' => true]);
	$req = json_decode(last_request('/shipping-options/')['args']['body'], true);
	check('Lulu is asked with the product, page count, quantity, address and currency', $req['line_items'] === [['pod_package_id' => '0600X0900.FC.STD.CO.080CW444.MXX', 'page_count' => 169, 'quantity' => 2]]
		&& $req['shipping_address'] === ['country' => 'US', 'state' => 'NY', 'postcode' => '10001', 'city' => 'New York', 'street1' => '1 Test St'] && $req['currency'] === 'USD', json_encode($req));
	check('only the shop\'s levels, cheapest first, with markup', array_column($rates, 'level') === ['MAIL', 'EXPRESS'] && $rates[0]['cost'] === round(5.69 * 1.1 + 1, 2) && $rates[1]['cost'] === round(35.74 * 1.1 + 1, 2), json_encode($rates));
	check('labels name the level and Lulu\'s delivery estimate', $rates[0]['label'] === 'Standard mail (arrives Nov 27 – Dec 2)', $rates[0]['label']);
	$calls = count($GLOBALS['http']);
	lulu\shipping_rates($cart, $to, ['levels' => [], 'show_dates' => false]);
	check('the same cart and address are answered from the cache', count($GLOBALS['http']) === $calls);
	$all = lulu\shipping_rates($cart, $to, ['levels' => [], 'show_dates' => false]);
	check('no level filter offers every level Lulu has, without dates when they\'re off', array_column($all, 'level') === ['MAIL', 'GROUND_HD', 'EXPRESS'] && $all[0]['label'] === 'Standard mail');
	check('a cart with anything that isn\'t a Lulu product gets no Lulu rates', lulu\shipping_rates([['product_id' => 10, 'quantity' => 1], ['product_id' => 20, 'quantity' => 1]], $to, []) === []);
	$GLOBALS['post_meta'][10]['_print_app_lulu_page_count'] = '';
	check('...nor one without a page count', lulu\shipping_rates($cart, $to, []) === []);
	$GLOBALS['post_meta'][10]['_print_app_lulu_page_count'] = 169; $GLOBALS['currency'] = 'NGN';
	check('...nor a store in a currency Lulu doesn\'t price in', lulu\shipping_rates($cart, $to, []) === []);
	$GLOBALS['currency'] = 'EUR'; $GLOBALS['transients'] = [];
	$GLOBALS['responders']['/shipping-options/'] = function () { return ['code' => 400, 'body' => json_encode(['shipping_address' => ['state' => ['Invalid state']]])]; };
	check('Lulu refusing the address gives no rates and is logged', lulu\shipping_rates($cart, $to, []) === [] && strpos(end($GLOBALS['logged']), 'Invalid state') !== false, end($GLOBALS['logged']));

	// 19. many covers: prepared in steps, picked up again after the server stops a run (2.4.6)
	reset_world(); $order = make_big_order(1050, 8);
	$GLOBALS['now'] = 1000000;
	$GLOBALS['responders']['pdf.print.app/'] = function () { $GLOBALS['now'] += 8; return ['code' => 200, 'body' => "%PDF-1.7\n..."]; };	// 8 s a cover
	lulu\send_order(1050);
	check('a run stops taking covers after 20 s and queues the next step at once', count((array) $order->meta[lulu\META_COVERS]) === 3 && !last_request('/print-jobs/')
		&& array_column(scheduled(lulu\SEND_HOOK), 'delay') === [0] && empty($order->meta[lulu\META_RUNNING]), json_encode(array_column(scheduled(lulu\SEND_HOOK), 'delay')));
	check('a big order gets one "preparing" note when it starts (2.4.9)', count($order->notes) === 1 && strpos($order->notes[0], 'preparing 8 covers') !== false, json_encode($order->notes));
	lulu\send_order(1050);
	check('the next step carries on where the last stopped', count((array) $order->meta[lulu\META_COVERS]) === 6 && count(requests('pdf.print.app/')) === 6);
	lulu\send_order(1050);
	$items = json_decode(last_request('/print-jobs/')['args']['body'], true)['line_items'];
	$covers = array_column(array_column(array_column($items, 'printable_normalization'), 'cover'), 'source_url');
	check('the last step sends all 8 lines, each with its own cover, each made once', count($items) === 8 && count(array_unique($covers)) === 8 && count(requests('pdf.print.app/')) === 8 && count(uploaded()) === 8
		&& $order->meta[lulu\META_JOB] === '98765' && empty($order->meta[lulu\META_COVERS]) && !scheduled(lulu\SEND_HOOK));
	check('every cover was streamed to a file, never held in memory', count(array_filter(requests('pdf.print.app/'), function ($r) { return !empty($r['args']['stream']) && !empty($r['args']['filename']); })) === 8);

	// the server stops a run part-way (an exception stands in for PHP's time or memory limit)
	reset_world(); $order = make_big_order(1051, 8);
	$made = 0;
	$GLOBALS['responders']['pdf.print.app/'] = function () use (&$made) { if (++$made === 3) throw new \RuntimeException('stopped'); return ['code' => 200, 'body' => "%PDF-1.7\n..."]; };
	try { lulu\send_order(1051); } catch (\RuntimeException $e) {}
	check('a stopped run leaves its covers saved and a safety-net run queued', count((array) $order->meta[lulu\META_COVERS]) === 2 && !empty($order->meta[lulu\META_RUNNING])
		&& array_column(scheduled(lulu\SEND_HOOK), 'delay') === [lulu\SAFETY_NET_SECONDS], json_encode(array_column(scheduled(lulu\SEND_HOOK), 'delay')));
	unset($GLOBALS['transients']['print_app_lulu_lock_1051']);	// the stopped run's lock has expired by then
	lulu\send_order(1051);
	$stopNotes = array_values(array_filter($order->notes, function ($n) { return strpos($n, 'stopped the last attempt part-way') !== false; }));
	check('the safety net notes the stop and finishes from the saved covers', $order->meta[lulu\META_JOB] === '98765' && count($stopNotes) === 1 && strpos($stopNotes[0], '(2 of 8 covers ready)') !== false
		&& count(requests('pdf.print.app/')) === 9 && empty($order->meta[lulu\META_INTERRUPTS]) && empty($order->meta[lulu\META_READY_AT_STOP]), json_encode($order->notes));
	check('...and the "preparing" note isn\'t repeated after the stop', count(array_filter($order->notes, function ($n) { return strpos($n, 'preparing') !== false; })) === 1);

	// a run while another holds the order's lock looks again later instead of being lost
	reset_world(); $order = make_big_order(1052, 2);
	$GLOBALS['transients']['print_app_lulu_lock_1052'] = 1;
	lulu\send_order(1052);
	check('a run that finds the order locked looks again once the lock expires', !$GLOBALS['http'] && array_column(scheduled(lulu\SEND_HOOK), 'delay') === [lulu\LOCK_SECONDS]);

	// a server that stops every run: give up after MAX_INTERRUPTS with a clear note
	reset_world(); $order = make_big_order(1053, 8);
	$order->meta[lulu\META_RUNNING] = 1; $order->meta[lulu\META_INTERRUPTS] = lulu\MAX_INTERRUPTS;
	lulu\send_order(1053);
	check('after 5 stops in a row with no cover further it gives up, says why and queues nothing', !$GLOBALS['http'] && !scheduled(lulu\SEND_HOOK) && $order->meta[lulu\META_STATUS] === 'NOT_SENT'
		&& strpos(end($order->notes), 'stopped the last 5 attempts before another cover was ready') !== false && strpos(end($order->notes), 'memory and time limits') !== false, end($order->notes));
	\printapp\functions\admin\lulu_order_action_send($order);
	check('a manual send then starts it afresh', empty($order->meta[lulu\META_INTERRUPTS]) && empty($order->meta[lulu\META_READY_AT_STOP]) && count(scheduled(lulu\SEND_HOOK)) === 1);

	// a host that stops every run after 7 covers (LiteSpeed): a 60-cover order still gets through (2.4.9)
	reset_world(); $order = make_big_order(1054, 60);
	$inRun = 0; $lockSeen = [];
	$GLOBALS['responders']['pdf.print.app/'] = function () use (&$inRun, &$lockSeen) {
		$lockSeen[] = !empty($GLOBALS['transients']['print_app_lulu_lock_1054']);
		if (++$inRun === 8) throw new \RuntimeException('stopped');	// the 8th download of a run never finishes
		return ['code' => 200, 'body' => "%PDF-1.7\n..."];
	};
	$posts = 0;
	$GLOBALS['responders']['/print-jobs/'] = function () use (&$posts) { $posts++; $GLOBALS['lockAtSend'] = !empty($GLOBALS['transients']['print_app_lulu_lock_1054']); return ['code' => 201, 'body' => json_encode(['id' => 4040, 'status' => ['name' => 'CREATED']])]; };
	$runs = 0; $stops = 0;
	while (empty($order->meta[lulu\META_JOB]) && $runs < 20) {
		$runs++; $inRun = 0;
		try { lulu\send_order(1054); } catch (\RuntimeException $e) { $stops++; unset($GLOBALS['transients']['print_app_lulu_lock_1054']); }	// its lock lapses before the safety net
	}
	check('every run stopped after 7 covers, and the 60-cover order still went to Lulu once', $order->meta[lulu\META_JOB] === '4040' && $posts === 1 && $stops > lulu\MAX_INTERRUPTS && count(uploaded()) >= 60, "runs $runs, stops $stops");
	check('the run held a fresh lock for every cover download and for the send', $lockSeen && !in_array(false, $lockSeen, true) && !empty($GLOBALS['lockAtSend']));
	check('the safety net comes after a stopped run\'s lock has lapsed', lulu\SAFETY_NET_SECONDS > lulu\LOCK_SECONDS && lulu\COVER_TIMEOUT < lulu\LOCK_SECONDS);

	// a small order gets no "preparing" note
	reset_world(); $order = make_big_order(1055, 3); lulu\send_order(1055);
	check('an order of 3 covers just goes, without a "preparing" note', $order->meta[lulu\META_JOB] === '98765' && count($order->notes) === 1 && strpos($order->notes[0], 'sent as print job') !== false, json_encode($order->notes));

	foreach (uploaded() as $file) unlink($file);
	@rmdir($GLOBALS['uploads_dir']);
	echo $failed ? "\n$failed check(s) failed\n" : "\nall checks passed\n";
	exit($failed ? 1 : 0);
}
