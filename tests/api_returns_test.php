<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's return routes across orders (GET /returns,
 * GET /returns/{id}, POST /returns/{id}; includes/api/resources/returns.php):
 * the route rows, the action check every move and its rehearsal go through,
 * and that the handler writes only through the screen's own functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

function api_returns_test_row($status)
{
	return array('id' => '31', 'order_id' => '9007', 'ship_to_id' => '9008', 'status' => $status);
}

function api_returns_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function api_returns_test_param($route, $name)
{
	foreach ($route['params'] as $param) {
		if ($param['name'] === $name) {
			return $param;
		}
	}

	return null;
}

// The source of one top-level function, up to the next one.
function api_returns_test_body($relative, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

function test_api_returns_routes_and_scopes()
{
	$expected = array(
		'returns.list'   => array('GET', '/returns', 'orders:read'),
		'returns.get'    => array('GET', '/returns/{id}', 'orders:read'),
		'returns.update' => array('POST', '/returns/{id}', 'orders:write'),
	);

	foreach ($expected as $id => $row) {
		$route = api_returns_test_route($id);

		pg_assert_true($route !== null, $id . ' is declared');
		pg_assert_same($row[0], $route['method'], $id . ' method');
		pg_assert_same($row[1], $route['path'], $id . ' path');
		pg_assert_same($row[2], $route['scope'], $id . ' scope');
		pg_assert_true(function_exists($route['handler']), $id . ': ' . $route['handler'] . '() exists');
	}

	$update = api_returns_test_route('returns.update');

	pg_assert_true(!empty($update['dry_run']), 'the move takes X-Dry-Run');
	pg_assert_same('OrderReturn', $update['returns']);
	pg_assert_same(array_keys(api_return_actions()), api_returns_test_param($update, 'action')['values'], 'the action enum is the action list');
	pg_assert_same(pg_return_statuses(), api_returns_test_param($update, 'status_was')['values']);

	$list = api_returns_test_route('returns.list');

	pg_assert_same(array_merge(array('open'), pg_return_statuses()), api_returns_test_param($list, 'status')['values']);
}

// Each action's fields are declared on the route, and a text field fits its
// column (order_returns: note TEXT, carrier 32, carrier_code 64,
// tracking_number 100, refund_reference 255).
function test_api_returns_action_fields_are_declared_within_their_columns()
{
	$update = api_returns_test_route('returns.update');
	$limits = array('note' => PG_RETURN_NOTE_MAX, 'carrier' => 32, 'carrier_code' => 64, 'tracking_number' => 100, 'reference' => 255);

	foreach (api_return_action_fields() as $action => $fields) {
		foreach ($fields as $field) {
			pg_assert_true(api_returns_test_param($update, $field) !== null, $action . ': ' . $field . ' is declared');
		}
	}

	foreach ($limits as $field => $max) {
		pg_assert_true(api_returns_test_param($update, $field)['max_length'] <= $max, $field . ' fits its column');
	}
}

function test_api_returns_action_check_moves_from_the_screens_statuses()
{
	$cases = array(
		array('requested', 'approve', true),
		array('requested', 'receive', false),
		array('approved', 'ship', true),
		array('approved', 'receive', true),
		array('shipped', 'receive', true),
		array('received', 'close', true),
		array('requested', 'refund', false),
		array('closed', 'close', false),
		array('rejected', 'approve', false),
	);

	foreach ($cases as $case) {
		$checked = api_return_action_check(api_returns_test_row($case[0]), array('action' => $case[1]), array());

		pg_assert_same($case[2], $checked['ok'], $case[0] . ' -> ' . $case[1]);

		if (!$case[2]) {
			pg_assert_same(409, $checked['http']);
			pg_assert_same('return_not_movable', $checked['code']);
		}
	}

	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'receive'), array());

	pg_assert_same('received', $checked['to']);
	pg_assert_same('approved', $checked['options']['status_was'], 'the status read is compared again under the lock');
}

function test_api_returns_action_check_refuses_a_stale_status_and_a_foreign_field()
{
	$checked = api_return_action_check(api_returns_test_row('received'), array('action' => 'close', 'status_was' => 'refunded'), array());

	pg_assert_false($checked['ok']);
	pg_assert_same('return_changed', $checked['code']);
	pg_assert_same('status_was', $checked['field']);

	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'receive', 'tracking_number' => 'YK1'), array());

	pg_assert_false($checked['ok'], 'a field the action does not read is refused, not dropped');
	pg_assert_same(422, $checked['http']);
	pg_assert_same('tracking_number', $checked['field']);
}

function test_api_returns_reject_needs_a_note()
{
	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'reject', 'note' => '  '), array());

	pg_assert_false($checked['ok']);
	pg_assert_same('note', $checked['field']);

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'reject', 'note' => 'Kullanılmış ürün.'), array());

	pg_assert_true($checked['ok']);
	pg_assert_same('rejected', $checked['to']);
	pg_assert_same('Kullanılmış ürün.', $checked['options']['note']);
}

function test_api_returns_approve_takes_the_screens_suggestion()
{
	$context = array(
		'suggested' => array('carrier' => 'yurtici', 'carrier_code' => 'Y-100'),
		'codes'     => array('yurtici' => 'Y-100', 'Aras Ekspres' => 'A-200'),
	);

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve'), $context);

	pg_assert_same('yurtici', $checked['options']['carrier']);
	pg_assert_same('Y-100', $checked['options']['carrier_code']);
	pg_assert_same('', $checked['options']['note']);

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => 'Aras Ekspres'), $context);

	pg_assert_same('A-200', $checked['options']['carrier_code'], 'a carrier sent alone takes its own latest code');

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => 'Sürat', 'carrier_code' => ''), $context);

	pg_assert_same('', $checked['options']['carrier_code'], 'an empty code is kept empty');

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier_code' => 'X-9'), $context);

	pg_assert_same('yurtici', $checked['options']['carrier']);
	pg_assert_same('X-9', $checked['options']['carrier_code']);
}

// The route takes a carrier by its key or its name: the name is kept as the
// key, so the customer's mail carries that carrier's return code.
function test_api_returns_carrier_name_is_kept_as_its_key()
{
	$context = array(
		'suggested' => array('carrier' => '', 'carrier_code' => ''),
		'codes'     => array('yurtici' => 'Y-100'),
	);

	foreach (array('Yurtiçi Kargo', 'YURTİÇİ KARGO', 'yurtici', 'Yurtici') as $sent) {
		$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => $sent), $context);

		pg_assert_same('yurtici', $checked['options']['carrier'], $sent);
		pg_assert_same('Y-100', $checked['options']['carrier_code'], $sent . ': its latest code');
	}

	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'ship', 'carrier' => 'MNG Kargo'), array());

	pg_assert_same('mng', $checked['options']['carrier'], 'ship reads the name too');

	foreach (pg_shipping_carriers() as $key => $entry) {
		foreach (array_merge(array($key, strtoupper($key), $entry['name'], mb_strtoupper($entry['name'], 'UTF-8')), $entry['aliases']) as $sent) {
			$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'ship', 'carrier' => $sent), array());

			pg_assert_same($key, $checked['options']['carrier'], $sent);
		}
	}

	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'ship', 'carrier' => 'Aras Ekspres'), array());

	pg_assert_same('Aras Ekspres', $checked['options']['carrier'], 'a carrier the site does not know stays as typed');
}

// A carrier the site does not know has the code of its earlier approvals in
// any letter case, as the screen's suggestion does.
function test_api_returns_typed_carrier_finds_its_code_in_any_case()
{
	$context = array(
		'suggested' => array('carrier' => '', 'carrier_code' => ''),
		'codes'     => array('City Couriers' => 'C-7', 'Other' => 'O-1'),
	);

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => 'CITY couriers'), $context);

	pg_assert_same('CITY couriers', $checked['options']['carrier'], 'the carrier as sent');
	pg_assert_same('C-7', $checked['options']['carrier_code']);

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => 'Nobody'), $context);
	pg_assert_same('', $checked['options']['carrier_code'], 'a carrier without a code has none');

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => ''), $context);
	pg_assert_same('', $checked['options']['carrier_code'], 'no carrier, no code');

	$context['codes'] = array('Oz Kargo' => 'OZ-NEW', 'Öz Kargo' => 'OZ-OWN');

	foreach (array('Öz Kargo' => 'OZ-OWN', 'Öz KARGO' => 'OZ-OWN', 'OZ kargo' => 'OZ-NEW', 'ÖZ KARGO' => 'OZ-OWN', 'öz kargo' => 'OZ-NEW') as $sent => $code) {
		$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'carrier' => $sent), $context);

		pg_assert_same($code, $checked['options']['carrier_code'], $sent . ': its own spelling first, then the newest that reads the same');
	}
}

// The API reads a carrier through the functions the screens use.
function test_api_returns_has_no_carrier_reading_of_its_own()
{
	pg_assert_false(function_exists('api_return_carrier'));
	pg_assert_false(function_exists('api_return_carrier_code'));
}

function test_api_returns_ship_keeps_the_approvals_carrier_when_none_is_sent()
{
	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'ship', 'tracking_number' => 'YK55', 'carrier' => ''), array());

	pg_assert_true($checked['ok']);
	pg_assert_same('YK55', $checked['options']['tracking_number']);
	pg_assert_false(array_key_exists('carrier', $checked['options']));
}

// Whether the buyer got the money of a refund by hand: passed on as said, left
// to the write function when it is not, and nothing a driver refund reads.
function test_api_returns_money_to_buyer()
{
	$context = array('plan' => array('driver' => 'iyzico', 'remaining' => 5000));
	$options = function ($sent) use ($context) {
		$checked = api_return_action_check(api_returns_test_row('received'), array('action' => 'refund', 'amount' => 100) + $sent, $context);
		pg_assert_true($checked['ok'], $checked['message']);

		return $checked['options'];
	};

	pg_assert_same(false, $options(array('method' => 'manual', 'money_to_buyer' => false))['money_to_buyer']);
	pg_assert_same(true, $options(array('method' => 'manual', 'money_to_buyer' => true))['money_to_buyer']);
	pg_assert_false(array_key_exists('money_to_buyer', $options(array('method' => 'manual'))));
	pg_assert_false(array_key_exists('money_to_buyer', $options(array('method' => 'driver', 'money_to_buyer' => false))));

	$checked = api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'money_to_buyer' => false), array());
	pg_assert_same(array(false, 'money_to_buyer'), array($checked['ok'], $checked['field']));
}

// notify is optional on the actions that mail, and read by no other.
function test_api_returns_notify_is_the_callers_choice()
{
	$context = array('suggested' => array('carrier' => 'yurtici', 'carrier_code' => 'Y-100'), 'codes' => array(),
		'plan' => array('driver' => 'iyzico', 'remaining' => 5000));

	foreach (array('approve' => 'requested', 'reject' => 'requested', 'without_goods' => 'requested', 'refund' => 'received') as $action => $status) {
		$call = array('action' => $action) + (($action === 'refund') ? array('amount' => 100, 'method' => 'manual') : array('note' => 'x'));

		$checked = api_return_action_check(api_returns_test_row($status), $call, $context);
		pg_assert_true($checked['ok'], $action . ' ' . $checked['message']);
		pg_assert_false(array_key_exists('notify', $checked['options']), $action . ': left out, it mails');

		foreach (array(true, false) as $notify) {
			$checked = api_return_action_check(api_returns_test_row($status), $call + array('notify' => $notify), $context);
			pg_assert_same($notify, $checked['options']['notify'], $action);
		}
	}

	$checked = api_return_action_check(api_returns_test_row('approved'), array('action' => 'ship', 'notify' => false), array());
	pg_assert_same(array(false, 'notify'), array($checked['ok'], $checked['field']));
}

function test_api_returns_refund_checks()
{
	$plan = array('driver' => 'iyzico', 'remaining' => 5000);
	$row = api_returns_test_row('received');

	$checked = api_return_action_check($row, array('action' => 'refund', 'method' => 'driver'), array('plan' => $plan));
	pg_assert_same('amount', $checked['field'], 'amount is required');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 100), array('plan' => $plan));
	pg_assert_same('method', $checked['field'], 'method is required');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 0, 'method' => 'driver'), array('plan' => $plan));
	pg_assert_same('amount', $checked['field'], 'a driver refund moves money');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 5001, 'method' => 'manual'), array('plan' => $plan));
	pg_assert_same('amount', $checked['field'], 'never more than is left');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 100, 'method' => 'driver'), array('plan' => array('driver' => '', 'remaining' => 5000)));
	pg_assert_same(409, $checked['http']);
	pg_assert_same('refund_driver_unavailable', $checked['code']);

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 0, 'method' => 'manual', 'reference' => 'EFT-1'), array('plan' => $plan));
	pg_assert_true($checked['ok'], 'a manual 0 marks it refunded');
	pg_assert_same(array('amount' => 0, 'method' => 'manual', 'reference' => 'EFT-1', 'money_elsewhere' => false), $checked['options']);

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 5000, 'method' => 'driver', 'reference' => 'X'), array('plan' => $plan));
	pg_assert_same('', $checked['options']['reference'], 'a driver refund keeps the service\'s own id');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 5000, 'method' => 'driver', 'confirm_money_elsewhere' => true), array('plan' => $plan));
	pg_assert_same(true, $checked['options']['money_elsewhere'], 'the yes to money that pays another invoice');
	$refused = api_return_action_check($row, array('action' => 'close', 'confirm_money_elsewhere' => true), array());
	pg_assert_same('confirm_money_elsewhere', $refused['field'], 'only a refund reads it');
	pg_assert_false(array_key_exists('status_was', $checked['options']), 'the refund re-reads under its lock itself');
}

// The units that had not left the shop go back in stock with the refund,
// unless the call says no; a rehearsal and the answer give their number.
function test_api_returns_refund_puts_unsent_units_back_in_stock()
{
	$row = api_returns_test_row('received');
	$plan = array('plan' => array('driver' => 'iyzico', 'remaining' => 5000));
	$refund = array('action' => 'refund', 'amount' => 100, 'method' => 'manual');

	pg_assert_false(isset(api_return_action_check($row, $refund, $plan)['options']['put_stock_back']), 'left out: the default');
	pg_assert_same(false, api_return_action_check($row, $refund + array('put_stock_back' => false), $plan)['options']['put_stock_back']);
	pg_assert_same('put_stock_back', api_return_action_check($row, array('action' => 'close', 'put_stock_back' => true), array())['field'], 'only a refund reads it');

	$body = api_returns_test_body('includes/api/resources/returns.php', 'api_returns_update');
	pg_assert_true(strpos($body, 'pg_return_unsent_stock_offer(') < strpos($body, 'api_dry_run_stop('), 'a rehearsal counts and writes nothing');
	pg_assert_contains("\$after['stock_put_back']", $body);
	pg_assert_contains("'stock_put_back'", api_returns_test_body('includes/api/resources/orders.php', 'api_order_return_present'));
}

// An order partly paid with a gift card: the payment service gives back the
// payment money alone, and the refusal says so and how much that is, as the
// screen's does.
function test_api_returns_first_refund_asks_what_is_left_beside_a_payment_by_hand()
{
	$row = api_returns_test_row('received');
	$plan = array('order' => array('status' => 'complete', 'charged_currency' => ''), 'driver' => 'stripe', 'remaining' => 9330, 'gift_card_owed' => 0, 'service_left' => 2830, 'paid_by_hand' => 6500, 'rest' => 4330);
	$ask = function ($amount, $method) use ($row, $plan) { return api_return_action_check($row, array('action' => 'refund', 'amount' => $amount, 'method' => $method), array('plan' => $plan)); };

	pg_assert_true($ask(2830, 'driver')['ok']);
	$more = $ask(2831, 'driver');
	pg_assert_same(array(422, 'validation_failed', 'amount'), array($more['http'], $more['code'], $more['field']));
	pg_assert_contains('was paid back by hand, so the payment service can give back at most', $more['message'], 'the sentence of the screen');
	pg_assert_true($ask(4330, 'manual')['ok'], 'a refund only recorded sends nothing');
	pg_assert_contains("'paid_back_by_hand' => ", api_returns_test_body('includes/api/resources/returns.php', 'api_return_with_suggestion'));
	pg_assert_contains("'paid_back_by_hand' => ", api_returns_test_body('includes/api/resources/returns.php', 'api_returns_update'));
}

function test_api_returns_driver_refund_names_what_the_service_can_give_back()
{
	$plan = array('driver' => 'iyzico', 'remaining' => 5000, 'gift_card_owed' => 3000);
	$row = api_returns_test_row('received');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 8000, 'method' => 'driver'), array('plan' => $plan));
	pg_assert_same(422, $checked['http']);
	pg_assert_same('amount', $checked['field']);
	pg_assert_contains(pg_return_money_text(5000), $checked['message']);

	$over = api_return_action_check($row, array('action' => 'refund', 'amount' => 8001, 'method' => 'driver'), array('plan' => $plan));
	pg_assert_same(lang('The refund amount exceeds the remaining refundable amount.'), $over['message'], 'more than everything left');

	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 8000, 'method' => 'manual'), array('plan' => $plan));
	pg_assert_true($checked['ok'], 'a recorded refund gives both parts back');
}

// The handler writes only through the screen's functions, after the check
// and the rehearsal stop, and names the application owner in the log.
function test_api_returns_update_writes_through_the_screens_functions()
{
	$body = api_returns_test_body('includes/api/resources/returns.php', 'api_returns_update');

	$check = strpos($body, 'api_return_action_check(');
	$stop = strpos($body, 'api_dry_run_stop(');
	$refund = strpos($body, 'pg_return_refund(');
	$move = strpos($body, 'pg_return_staff_move(');

	pg_assert_true(($check !== false) && ($stop > $check) && ($refund > $stop) && ($move > $stop), 'check, then the rehearsal stop, then the write');
	pg_assert_false(strpos($body, 'UPDATE order_returns'), 'no SQL of its own');
	pg_assert_contains("'log_user'", $body);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_contains('pg_return_staff_move(', $screen);
	pg_assert_contains('pg_return_refund(', $screen);
}

// The write functions say why they refused, so the API answers by the code
// and never by the sentence, and carry the caller's name into the log.
function test_api_returns_write_functions_answer_a_code()
{
	$move = api_returns_test_body('includes/fn/returns.php', 'pg_return_staff_move');

	foreach (array("'note_required'", "'busy'", "'changed'") as $code) {
		pg_assert_contains($code, $move);
	}

	pg_assert_contains('$log_user', $move);
	pg_assert_contains("unset(\$options['log_user'])", $move);

	$refund = api_returns_test_body('includes/fn/returns.php', 'pg_return_refund');

	foreach (array("'busy'", "'not_received'", "'no_driver'", "'amount_exceeds'", "'refused'", "'unclear'", "'no_customer'", "'credit'") as $code) {
		pg_assert_contains($code, $refund);
	}

	pg_assert_same(7, substr_count($move, ', $log_user);'), 'each log line of a move, its stock\'s among them');
	pg_assert_same(4, substr_count($refund, ', $log_user);'), 'each log line of asking for a refund');
	pg_assert_same(8, substr_count(api_returns_test_body('includes/fn/returns.php', 'pg_return_refund_book'), ', $log_user);'), 'and of booking it, those of a return that paid an exchange order, of a sum below the one asked for, the stock of what never left and the units sent after all among them');
}

// The goods' stock: receive may carry it, stock needs it and a return whose
// goods are here.
function test_api_returns_goods_into_stock()
{
	$row = array('received_at' => '1792908000') + api_returns_test_row('received');
	$read = api_return_goods_read(array(array('order_item_id' => 50, 'fit_quantity' => 2, 'fit_location_id' => 1, 'unfit_location_id' => 3, 'unfit_reason' => 'cracked')));

	pg_assert_same(array(50 => array('fit_quantity' => 2, 'parts' => array(), 'location' => 1, 'unfit_location' => 3, 'reason' => 'cracked')), $read['said']);
	$set = function ($part) {
		return api_return_goods_read(array(array('order_item_id' => 51, 'parts' => array(array('product_id' => 72) + $part))));
	};
	pg_assert_same(array(72 => 1), $set(array('fit_quantity' => 2, 'kept_quantity' => 1))['said'][51]['kept']);
	pg_assert_same(array(array(), array(72 => 0)), array_values(array_intersect_key($set(array('kept_quantity' => '0'))['said'][51], array('parts' => 1, 'kept' => 1))), 'a part without stock');
	pg_assert_true(!isset($set(array('fit_quantity' => 2))['said'][51]['kept']), 'left out is not said');

	foreach (array(array(), array('kept_quantity' => '1.000'), array('kept_quantity' => -1), array('kept_quantity' => array(1)), array('fit_quantity' => 1, 'kept_quantity' => 0.5)) as $part) {
		pg_assert_same(false, $set($part)['ok']);
	}

	pg_assert_same(array(72 => 3), api_return_goods_read(array(array('order_item_id' => 51, 'parts' => array(array('product_id' => 72, 'fit_quantity' => 3)))))['said'][51]['parts']);

	foreach (array(array(array('fit_quantity' => 1)), array(array('order_item_id' => 50), array('order_item_id' => 50)), array(array('order_item_id' => 50, 'fit_quantity' => 1.5)), array('x'), array(array('order_item_id' => 51, 'parts' => array(array('product_id' => 72))))) as $items) {
		pg_assert_false(api_return_goods_read($items)['ok']);
	}

	$checked = api_return_action_check($row, array('action' => 'stock', 'items' => array(1)), array('goods' => $read));
	pg_assert_same(array(true, 'stock', $read['said']), array($checked['ok'], $checked['to'], $checked['options']['stock']));
	pg_assert_same('items', api_return_action_check($row, array('action' => 'stock'))['field'], 'nothing said');
	pg_assert_same('return_not_movable', api_return_action_check(api_returns_test_row('approved'), array('action' => 'stock', 'items' => array(1)), array('goods' => $read))['code']);
	pg_assert_same($read['said'], api_return_action_check(api_returns_test_row('approved'), array('action' => 'receive', 'items' => array(1)), array('goods' => $read))['options']['stock']);
	pg_assert_false(isset(api_return_action_check(api_returns_test_row('approved'), array('action' => 'receive'))['options']['stock']), 'left out: as before');
	pg_assert_same(422, api_return_action_check(api_returns_test_row('requested'), array('action' => 'approve', 'items' => array(1)))['http'], 'another action does not read it');
	pg_assert_same(array(array('order_item_id' => 50, 'product_id' => 70, 'location_id' => null, 'quantity' => -1, 'fit' => true)),
		api_return_stock_moves_present(array(array('item_id' => 50, 'product_id' => 70, 'location_id' => 0, 'delta' => -1, 'fit' => true), array('item_id' => 50, 'product_id' => 70, 'location_id' => 0, 'delta' => 0, 'fit' => true))));
}

function test_api_returns_write_refusals_map_to_codes()
{
	$body = api_returns_test_body('includes/api/resources/returns.php', 'api_return_write_refuse');

	foreach (array("'return_in_progress'", "'refund_refused'", "'refund_driver_unavailable'", "'return_changed'", "'service_unavailable'") as $code) {
		pg_assert_contains($code, $body);
	}

	// The refusals are explained in details, which the API document publishes with the description.
	$route = api_returns_test_route('returns.update');
	$description = $route['description'] . ' ' . (isset($route['details']) ? $route['details'] : '');

	foreach (array('return_not_movable', 'return_changed', 'return_in_progress', 'refund_driver_unavailable', 'refund_refused') as $code) {
		pg_assert_contains('409 ' . $code, $description, 'every 409 is described on its route');
	}
}

// A cancelled order's money went back with the cancellation (the payment's
// void, which does not raise refunded_amount): its received return is not
// refunded again, by the screen, the API or the write function.
function test_api_returns_refund_refused_on_a_cancelled_order()
{
	foreach (array('complete' => true, 'exported' => true, 'cancelled' => false, 'incomplete' => false, '' => false) as $status => $open) {
		pg_assert_same($open, pg_return_refund_order_open($status), 'order status ' . $status);
	}

	$row = api_returns_test_row('received');
	$plan = array('order' => array('status' => 'cancelled'), 'driver' => '', 'remaining' => 5000);

	foreach (array('manual', 'driver') as $method) {
		$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 100, 'method' => $method), array('plan' => $plan));
		pg_assert_same(409, $checked['http'], $method);
		pg_assert_same('refund_order_cancelled', $checked['code'], $method);
	}

	$plan['order']['status'] = 'exported';
	$checked = api_return_action_check($row, array('action' => 'refund', 'amount' => 100, 'method' => 'manual'), array('plan' => $plan));
	pg_assert_true($checked['ok'], 'an exported order is refunded');

	$refund = api_returns_test_body('includes/fn/returns.php', 'pg_return_refund');
	$refused = strpos($refund, "'order_cancelled'");
	pg_assert_true(($refused !== false) && ($refused > strpos($refund, 'pg_return_refund_plan(')) && ($refused < strpos($refund, 'pg_return_move(')), 'refused under the lock, before the return moves');

	pg_assert_contains("'refund_order_cancelled'", api_returns_test_body('includes/api/resources/returns.php', 'api_return_write_refuse'));
	pg_assert_contains('409 refund_order_cancelled', api_returns_test_route('returns.update')['details']);
	pg_assert_contains('pg_return_refund_order_open(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));
}

// The return's screen leads to the customer's contact, for a person who may
// open it: the order alone left the way from a return to the customer out.
function test_view_return_leads_to_the_contact()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_contains('user_id, contact_id,', $screen, 'read with the order');
	pg_assert_contains("pg_can_open_contact(\$user, \$order['contact_id'])", $screen, 'the contact\'s own access');
	pg_assert_contains('href="edit_contact.php?id=', $screen);
}

// Received goods that went back to the customer with no refund free the lines.
function test_api_returns_action_check_give_back()
{
	$received = array('received_at' => 1760000000, 'refunded_at' => 0) + api_returns_test_row('received');
	$checked = api_return_action_check($received, array('action' => 'give_back'), array());

	pg_assert_true($checked['ok']);
	pg_assert_same('given_back', $checked['to']);
	pg_assert_true(api_return_action_check(array('status' => 'closed') + $received, array('action' => 'give_back'), array())['ok'], 'closed since');

	foreach (array(array('status' => 'closed', 'received_at' => 0), array('status' => 'refunded', 'refunded_at' => 1761000000), array('status' => 'shipped', 'received_at' => 0)) as $other) {
		$checked = api_return_action_check($other + $received, array('action' => 'give_back'), array());

		pg_assert_same('return_not_movable', $checked['code'], $other['status']);
	}
}
