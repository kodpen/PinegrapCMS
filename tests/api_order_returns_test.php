<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's order returns (GET and POST
 * /orders/{id}/returns, includes/api/resources/orders.php): the shape of a
 * return against its declaration, a request nobody answered yet, the lines a
 * POST names, the two route rows (scopes, rehearsal, 201 or 200, the body
 * and its limits against the return model), the delivery each line of GET
 * /orders/{id} names, the refund and the withdrawal timing a return carries,
 * customer_rules and its refusals, and the objects in the OpenAPI registry.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

// orders.php pulls in the outbound webhook module, whose gate asks for
// init.php. Behind the gate both files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

// The presenter's helpers live in includes/api/response.php, which loads only
// behind the API's own entry. Stand-ins of the same shape.
if (!function_exists('api_time')) {
	function api_time($unix)
	{
		return ((int) $unix > 0) ? gmdate('Y-m-d\\TH:i:s\\Z', (int) $unix) : null;
	}
}

// A return as pg_return_load() and pg_returns_of_order() give it.
function api_order_returns_test_row($changes = array())
{
	return array_merge(array(
		'id' => '12', 'order_id' => '9007', 'ship_to_id' => '9008', 'status' => 'refunded', 'reason' => 'damaged',
		'customer_note' => 'Kutu ezik geldi', 'decision_note' => 'Kargo kodu ile gönderin.', 'carrier' => 'yurtici',
		'carrier_code' => '123456', 'tracking_number' => 'YK9876', 'source' => 'api', 'requested_by' => '118',
		'decided_by' => '118', 'requested_at' => '1792731600', 'decided_at' => '1792735200', 'shipped_at' => '1792821600',
		'received_at' => '1792908000', 'refunded_at' => '1792911600', 'closed_at' => '0',
		'refund_due_notified_at' => '0', 'refund_overdue_notified_at' => '0',
		'refund_amount' => '25000', 'refund_method' => 'driver', 'refund_reference' => 'R-77', 'refund_unclear' => '0',
		'items' => array(
			array('order_item_id' => 9009, 'quantity' => 2, 'fit_quantity' => 1, 'fit_location_id' => 4, 'product_id' => 71, 'name' => 'Yeşil Ofis Sandalyesi'),
			array('order_item_id' => 9010, 'quantity' => 1, 'product_id' => 70, 'name' => 'Mocha Ofis Sandalyesi'),
		),
	), $changes);
}

function api_order_returns_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function api_order_returns_test_param($route, $name)
{
	foreach ($route['params'] as $param) {
		if ($param['name'] === $name) {
			return $param;
		}
	}

	return null;
}

// The top-level arguments of the call whose opening parenthesis is at
// $open in $source, trimmed, in order; $offset is set past the closing
// parenthesis. Commas inside nested parentheses, brackets or quotes do
// not split.
function api_order_returns_test_arguments($source, $open, &$offset)
{
	$arguments = array();
	$current = '';
	$depth = 0;
	$quote = '';
	$length = strlen($source);

	for ($i = $open; $i < $length; $i++) {
		$char = $source[$i];

		if ($quote !== '') {
			$current .= $char;

			if ($char === '\\') {
				$current .= ($i + 1 < $length) ? $source[++$i] : '';
			} elseif ($char === $quote) {
				$quote = '';
			}

			continue;
		}

		if (($char === "'") || ($char === '"')) {
			$quote = $char;
		} elseif (($char === '(') || ($char === '[')) {
			if (++$depth === 1) {
				continue;
			}
		} elseif (($char === ')') || ($char === ']')) {
			if (--$depth === 0) {
				break;
			}
		} elseif (($char === ',') && ($depth === 1)) {
			$arguments[] = trim($current);
			$current = '';

			continue;
		}

		$current .= $char;
	}

	if (trim($current) !== '') {
		$arguments[] = trim($current);
	}

	$offset = min($i + 1, $length);

	return $arguments;
}

function test_api_order_returns_present_a_refunded_return()
{
	$return = api_order_return_present(api_order_returns_test_row());

	pg_assert_same(array(array(), array()), array_column($return['items'], 'parts'), 'no parts while nobody has said');

	foreach (array_keys($return['items']) as $index) {
		unset($return['items'][$index]['parts']);
	}

	pg_assert_same(12, $return['id']);
	pg_assert_same(9007, $return['order_id']);
	pg_assert_same(9008, $return['ship_to_id']);
	pg_assert_same('refunded', $return['status']);
	pg_assert_same(pg_return_status_label('refunded'), $return['status_label']);
	pg_assert_same('damaged', $return['reason']);
	pg_assert_same(pg_return_reasons()['damaged'], $return['reason_label']);
	pg_assert_same('Kutu ezik geldi', $return['customer_note']);
	pg_assert_same('Kargo kodu ile gönderin.', $return['decision_note']);
	pg_assert_same('api', $return['source']);
	pg_assert_same('yurtici', $return['carrier']);
	pg_assert_same('123456', $return['carrier_code']);
	pg_assert_same('YK9876', $return['tracking_number']);
	pg_assert_same(array(
		array('order_item_id' => 9009, 'quantity' => 2, 'fit_quantity' => 1, 'fit_location_id' => 4, 'unsent_quantity' => null, 'pieces' => null, 'exchange_product_id' => null),
		array('order_item_id' => 9010, 'quantity' => 1, 'fit_quantity' => null, 'fit_location_id' => null, 'unsent_quantity' => null, 'pieces' => null, 'exchange_product_id' => null),
	), $return['items'], 'ids and quantities, and where nobody said what is fit for sale, null');

	$cup = array('product_id' => 72, 'quantity' => 4, 'kept_quantity' => 1, 'fit_quantity' => 2);
	$card = array('product_id' => 74, 'quantity' => 2, 'kept_quantity' => 0, 'fit_quantity' => null);
	$set = api_order_return_present(api_order_returns_test_row(array('part_rows' => array(9010 => array(72 => $cup, 74 => $card)))));
	pg_assert_same(array(), $set['items'][0]['parts'], 'a line that is no set');
	pg_assert_same(array($cup, $card), $set['items'][1]['parts'], 'a set by its parts');
	pg_assert_same(array(), $return['stock_moves'], 'a read moves nothing');
	pg_assert_same('2026-10-23T05:00:00Z', $return['requested_at']);
	pg_assert_same('2026-10-25T07:00:00Z', $return['refunded_at']);
	pg_assert_same(null, $return['closed_at'], 'a status not reached');

	pg_assert_same(null, $return['return_shipping_paid_by'], 'nothing is told before the settings are saved');
	pg_assert_same('string?', api_order_return_schema()['return_shipping_paid_by']);

	pg_assert_same(array_keys(api_order_return_schema()), array_keys($return), 'every field declared, in order');
}

// A request nobody answered yet: no carrier, no decision, the stamps of the
// statuses it has not reached are null.
function test_api_order_returns_present_a_new_request()
{
	$return = api_order_return_present(api_order_returns_test_row(array(
		'status' => 'requested', 'decision_note' => null, 'carrier' => '', 'carrier_code' => '', 'tracking_number' => '',
		'decided_at' => '0', 'shipped_at' => '0', 'received_at' => '0', 'refunded_at' => '0', 'reason' => 'gone', 'items' => array(),
	)));

	pg_assert_same(null, $return['carrier'], 'no carrier chosen yet');
	pg_assert_same('', $return['decision_note'], 'never null: declared as a string');
	pg_assert_same(null, $return['reason_label'], 'a code the product has no name for');
	pg_assert_same(null, $return['decided_at']);
	pg_assert_same('2026-10-23T05:00:00Z', $return['requested_at'], 'written by every create path');
	pg_assert_same(array(), $return['items']);

	$schema = api_order_return_schema();

	foreach (array('carrier' => 'string?', 'reason_label' => 'string?', 'decided_at' => 'datetime?', 'shipped_at' => 'datetime?', 'received_at' => 'datetime?', 'refunded_at' => 'datetime?', 'closed_at' => 'datetime?') as $field => $word) {
		pg_assert_same($word, $schema[$field], $field . ' may be null');
	}

	foreach (array('status_label', 'customer_note', 'decision_note', 'carrier_code', 'tracking_number') as $field) {
		pg_assert_same('string', $schema[$field], $field . ' is never null');
	}

	pg_assert_same('datetime', $schema['requested_at'], 'requested_at is a moment, never null');
}

// The refund the return keeps: null until it was refunded, then what the
// order.return.refunded event carried.
function test_api_order_returns_present_the_refund()
{
	pg_assert_same(array('amount' => 25000, 'method' => 'driver', 'reference' => 'R-77', 'unclear' => false),
		api_order_return_present(api_order_returns_test_row())['refund'], 'a refund through the payment service');

	pg_assert_same(array('amount' => 0, 'method' => 'manual', 'reference' => null, 'unclear' => false),
		api_order_return_present(api_order_returns_test_row(array('refund_amount' => '0', 'refund_method' => 'manual', 'refund_reference' => '')))['refund'],
		'0 recorded, no reference');

	pg_assert_same(array('amount' => 25000, 'method' => 'driver', 'reference' => null, 'unclear' => true),
		api_order_return_present(api_order_returns_test_row(array('refund_reference' => '', 'refund_unclear' => '1')))['refund'],
		'no clear answer from the service');

	pg_assert_same(array('amount' => null, 'method' => null, 'reference' => null, 'unclear' => false),
		api_order_return_present(api_order_returns_test_row(array('refund_amount' => '0', 'refund_method' => '', 'refund_reference' => '')))['refund'],
		'refunded before the columns, nothing found to fill them: the amount is not known either');

	pg_assert_same(array('amount' => 25000, 'method' => 'driver', 'reference' => null, 'unclear' => true),
		api_order_return_present(api_order_returns_test_row(array('refund_reference' => '', 'refund_unclear' => '1', 'status' => 'refunded')))['refund'],
		'while the payment service is being asked');

	pg_assert_same(array('amount' => 25000, 'method' => 'driver', 'reference' => 'R-77', 'unclear' => false),
		api_order_return_present(api_order_returns_test_row(array('status' => 'closed', 'closed_at' => '1792998000')))['refund'],
		'closed after the refund');

	pg_assert_same(null, api_order_return_present(api_order_returns_test_row(array('status' => 'received', 'refunded_at' => '0', 'refund_method' => '', 'refund_amount' => '0', 'refund_reference' => '')))['refund'], 'not refunded');

	$before = api_order_returns_test_row();
	unset($before['refund_amount'], $before['refund_method'], $before['refund_reference'], $before['refund_unclear']);

	pg_assert_same(null, api_order_return_present($before)['refund'], 'the columns are not there yet');

	pg_assert_same('OrderReturnRefund?', api_order_return_schema()['refund'], 'a nested object that may be null');
	pg_assert_same(array('amount' => 'integer?', 'method' => 'string?', 'reference' => 'string?', 'unclear' => 'boolean'), api_order_return_refund_schema());
	pg_assert_same(array_keys(api_order_return_refund_schema()), array_keys(api_order_return_present(api_order_returns_test_row())['refund']), 'every refund field declared, in order');
}

// Whether a return came in time, from its delivery as it is read today
// (prepared once per delivery and handed to the presenter, as the panel
// shows it); null without a delivery date.
function test_api_order_returns_present_the_withdrawal_timing()
{
	$known = array(9008 => pg_return_window(array('delivered' => '2026-10-20'), '2026-10-24'));
	$requested = mktime(12, 0, 0, 10, 23, 2026);
	$row = api_order_returns_test_row(array('requested_at' => (string) $requested));

	pg_assert_same(array('delivered_on' => '2026-10-20', 'delivered_estimated' => false, 'deadline' => '2026-11-03', 'requested_in_time' => true),
		api_order_return_present($row, null, $known)['withdrawal'], 'a known delivery, asked in time');

	$late = array(9008 => pg_return_window(array('delivered' => '2026-09-20'), '2026-10-24'));

	pg_assert_same(array('delivered_on' => '2026-09-20', 'delivered_estimated' => false, 'deadline' => '2026-10-04', 'requested_in_time' => false),
		api_order_return_present($row, null, $late)['withdrawal'], 'asked after the period');

	$estimated = array(9008 => pg_return_window(array('ship_date' => '2026-10-18'), '2026-10-24'));

	pg_assert_same(true, api_order_return_present($row, null, $estimated)['withdrawal']['delivered_estimated'], 'an estimated delivery');

	$stated = function ($windows, $late) use ($row) {
		return api_order_return_present(array('withdrawal_id' => '4', 'stated_at' => 0) + $row, null, $windows + array('statements' => array(4 => array('until' => '', 'estimated' => false, 'late' => $late))))['withdrawal']['requested_in_time'];
	};
	pg_assert_same(array(true, false), array($stated($late, false), $stated($known, true)), 'opened from a statement of withdrawal: in time when the statement was');

	pg_assert_same(null, api_order_return_present($row, null, array(9008 => null))['withdrawal'], 'no delivery date known, or the delivery is gone: the map holds null for it');
	pg_assert_same(null, api_order_return_present($row)['withdrawal'], 'nothing prepared');

	pg_assert_same('OrderReturnWithdrawal?', api_order_return_schema()['withdrawal'], 'a nested object that may be null');
	pg_assert_same(array('delivered_on' => 'string', 'delivered_estimated' => 'boolean', 'deadline' => 'string', 'requested_in_time' => 'boolean'), api_order_return_withdrawal_schema());
	pg_assert_same(array_keys(api_order_return_withdrawal_schema()), array_keys(api_order_return_present($row, null, $known)['withdrawal']), 'every timing field declared, in order');
	pg_assert_same(array_keys(api_order_return_schema()), array_keys(api_order_return_present($row, null, $known)), 'every field declared, in order');
}

// Both answers of the routes prepare the deliveries once, so a page of
// returns reads each delivery once.
function test_api_order_returns_routes_prepare_the_deliveries()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	foreach (array('api_orders_returns', 'api_orders_returns_create') as $handler) {
		$start = strpos($source, "\nfunction " . $handler . "(");
		$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

		pg_assert_contains('api_order_return_windows(', $body, $handler . ' prepares the deliveries');

		// Every presenter call passes the map as its third argument ($windows,
		// after $row and $reasons): $windows itself or one built on the spot.
		// The map in the $reasons slot would be taken as the reason labels.
		// Comment lines (the next function's heading) are not calls.
		$body = (string) preg_replace('~^\s*//.*$~m', '', $body);
		$calls = 0;
		$with_map = 0;
		$offset = 0;

		while (($at = strpos($body, 'api_order_return_present(', $offset)) !== false) {
			$arguments = api_order_returns_test_arguments($body, $at + strlen('api_order_return_present'), $offset);
			$third = isset($arguments[2]) ? $arguments[2] : '';
			$calls++;
			$with_map += (($third === '$windows') || (strpos($third, 'api_order_return_windows(') === 0)) ? 1 : 0;
		}

		pg_assert_true($calls > 0, $handler . ' presents returns');
		pg_assert_same($calls, $with_map, $handler . ': every return is presented with the deliveries\' windows');
	}
}

// The lines of a POST, as pg_return_create() takes them.
function test_api_order_returns_lines_of_a_request()
{
	$lines = api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => 2), array('order_item_id' => '9010', 'quantity' => 1)));

	pg_assert_true($lines['ok']);
	pg_assert_same(array(9009 => 2, 9010 => 1), $lines['quantities'], 'order item id => quantity, the quantity as sent');

	$kept = api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => 2.5)));

	pg_assert_true($kept['ok'], 'the quantity is judged by the return model');
	pg_assert_same(array(9009 => 2.5), $kept['quantities']);

	$parts = api_order_returns_lines(array(array('order_item_id' => 9009, 'parts' => array(array('product_id' => 90, 'quantity' => 2)))));

	pg_assert_same(array(true, array(9009 => 0), array(9009 => array(90 => 2))), array($parts['ok'], $parts['quantities'], $parts['parts']), 'kept parts of a set need no quantity of the line');

	foreach (array(
		'parts not a list'   => array(array('order_item_id' => 9009, 'parts' => 90)),
		'a part twice'       => array(array('order_item_id' => 9009, 'parts' => array(array('product_id' => 90, 'quantity' => 1), array('product_id' => 90, 'quantity' => 1)))),
		'a part unnamed'     => array(array('order_item_id' => 9009, 'parts' => array(array('quantity' => 1)))),
		'not an object'      => array(9009),
		'no quantity'        => array(array('order_item_id' => 9009)),
		'no line'            => array(array('quantity' => 1)),
		'line not a number'  => array(array('order_item_id' => 'abc', 'quantity' => 1)),
		'line below one'     => array(array('order_item_id' => 0, 'quantity' => 1)),
		'line as a list'     => array(array('order_item_id' => array(9009), 'quantity' => 1)),
		'quantity as a list' => array(array('order_item_id' => 9009, 'quantity' => array(1))),
	) as $label => $items) {
		$refused = api_order_returns_lines($items);

		pg_assert_false($refused['ok'], $label);
		pg_assert_same(array(), $refused['quantities'], $label);
		pg_assert_true($refused['error'] !== '', $label . ' says why');
	}

	$twice = api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => 1), array('order_item_id' => 9009, 'quantity' => 1)));

	pg_assert_false($twice['ok'], 'a line named twice');

	$null_first = api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => null), array('order_item_id' => 9009, 'quantity' => 1)));

	pg_assert_false($null_first['ok'], 'a line named twice, the first time with no quantity');
	pg_assert_same(array(9009 => null), api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => null)))['quantities'], 'a lone null goes on to the return model, which refuses it');
	pg_assert_same(true, api_order_returns_lines(array())['ok'], 'an empty list is the return model\'s to refuse');
}

function test_api_order_returns_list_route()
{
	$route = api_order_returns_test_route('orders.returns');

	pg_assert_true($route !== null, 'the route exists');
	pg_assert_same('GET', $route['method']);
	pg_assert_same('/orders/{id}/returns', $route['path']);
	pg_assert_same('orders:read', $route['scope']);
	pg_assert_same('api_orders_returns', $route['handler']);
	pg_assert_true(function_exists($route['handler']), 'the handler is declared');
	pg_assert_same(array('list' => 'OrderReturn'), $route['returns']);
	pg_assert_same(1, count($route['params']), 'the order id and nothing else: one page, no cursor');

	// The reference text is split between description and details; both are published.
	$documented = $route['description'] . ' ' . (isset($route['details']) ? $route['details'] : '');

	pg_assert_contains('but no reference', $documented, 'says what the event carries of the refund the return keeps');
	pg_assert_contains('a closed return keeps it', $documented);
	pg_assert_contains('while it is being asked', $documented, 'names the unconfirmed state of a refund in flight');
	pg_assert_false(strpos($documented, 'come only with') !== false, 'the refund is no longer only in the event');
	pg_assert_contains('requested_in_time', $documented, 'names the withdrawal timing');
	pg_assert_contains('return_shipping_paid_by', $documented, 'names who pays for sending the goods back');
}

function test_api_order_returns_create_route()
{
	$route = api_order_returns_test_route('orders.returns.create');

	pg_assert_true($route !== null, 'the route exists');
	pg_assert_same('POST', $route['method']);
	pg_assert_same('/orders/{id}/returns', $route['path']);
	pg_assert_same('orders:write', $route['scope']);
	pg_assert_same('api_orders_returns_create', $route['handler']);
	pg_assert_true(function_exists($route['handler']), 'the handler is declared');
	pg_assert_same(true, $route['dry_run'], 'rehearsable');
	pg_assert_same('OrderReturn', $route['returns']);
	pg_assert_same(array(201, 200), api_openapi_success_codes($route), '201 for a new return, 200 for the same request sent again');
	pg_assert_false(isset($route['mcp']), 'an MCP tool like any other write');

	pg_assert_same(array('id', 'ship_to_id', 'items', 'reason', 'note', 'notify', 'customer_rules', 'never_left'), array_map(function ($param) { return $param['name']; }, $route['params']));
	pg_assert_same('bool', api_order_returns_test_param($route, 'customer_rules')['type']);
	pg_assert_same('bool', api_order_returns_test_param($route, 'never_left')['type']);
	pg_assert_true(empty(api_order_returns_test_param($route, 'never_left')['required']), 'left out, the units are counted as before');
	pg_assert_true(empty(api_order_returns_test_param($route, 'customer_rules')['required']), 'staff-like unless asked');

	$items = api_order_returns_test_param($route, 'items');

	pg_assert_same('list', $items['type']);
	pg_assert_same(array('order_item_id' => 'integer', 'quantity' => 'integer', 'pieces' => 'integer[]?', 'exchange_product_id' => 'integer?', 'parts' => 'object[]?'), $items['of']);
	pg_assert_same(PG_RETURN_MAX_LINES, $items['max_items'], 'as many lines as one return may list');
	pg_assert_true(!empty($items['required']));

	$reason = api_order_returns_test_param($route, 'reason');

	pg_assert_same('enum', $reason['type']);
	pg_assert_same(array_keys(pg_return_reasons()), $reason['values'], 'the return model\'s reason codes');
	pg_assert_true(!empty($reason['required']));

	$note = api_order_returns_test_param($route, 'note');

	pg_assert_same(PG_RETURN_NOTE_MAX, $note['max_length'], 'the longest note the model keeps');
	pg_assert_true(empty($note['required']), 'needed only with reason other');

	pg_assert_same('int', api_order_returns_test_param($route, 'ship_to_id')['type']);
	pg_assert_true(empty(api_order_returns_test_param($route, 'ship_to_id')['required']), 'optional while the goods went to one address');
	pg_assert_same('bool', api_order_returns_test_param($route, 'notify')['type']);

	$documented = $route['description'] . ' ' . (isset($route['details']) ? $route['details'] : '');

	foreach (array('order_not_returnable', 'no_shipping_address', 'return_in_progress', 'order.return.requested') as $named) {
		pg_assert_contains($named, $documented, 'the description names ' . $named);
	}

	foreach (array('return period', 'goods have left', 'delivery date is known', 'customer_rules') as $named) {
		pg_assert_contains($named, $documented, 'the description names the customer\'s timing rules and the switch: ' . $named);
	}

	foreach (array('409 not_sent', '409 delivery_date_unknown', '409 return_period_ended') as $named) {
		pg_assert_contains($named, $documented, 'the description names ' . $named);
	}

	pg_assert_contains('ship_to_id', $items['description'], 'lines are matched to the delivery by their ship_to_id');
}

// A return names lines of one delivery, so GET /orders/{id} says which
// delivery each line went in; a line sent to no address has none.
function test_api_order_returns_order_lines_name_their_delivery()
{
	$schema = api_order_schema();

	pg_assert_same('integer?', $schema['items'][0]['ship_to_id'] ?? null, 'declared, null for a line sent to no address');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	$start = strpos($source, "\nfunction api_order_full(");
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	pg_assert_contains('order_items.ship_to_id', $body, 'read with the line');
	pg_assert_contains("'ship_to_id'     => ((int)\$item['ship_to_id'] > 0) ? (int)\$item['ship_to_id'] : null,", $body, 'null for 0');
}

// With customer_rules the customer's timing refusals answer 409, each by its
// own code, mapped from the check's code and never from its sentence.
function test_api_order_returns_customer_rule_refusals()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	$start = strpos($source, "\nfunction api_orders_returns_refuse(");
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	foreach (array('not_sent' => 'not_sent', 'delivery_date_unknown' => 'delivery_date_unknown', 'window_closed' => 'return_period_ended') as $code => $answer) {
		pg_assert_contains("\$code === '" . $code . "'", $body, 'the check\'s code ' . $code);
		pg_assert_contains("api_fail(409, '" . $answer . "', \$result['error'])", $body, 'answers 409 ' . $answer);
	}

	$start = strpos($source, "\nfunction api_orders_returns_create(");
	$create = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	pg_assert_contains("'customer_rules' => (isset(\$params['customer_rules']) && \$params['customer_rules'])", $create, 'the switch reaches the model as an option');
	pg_assert_contains("'source'         => 'api'", $create, 'the source stays api');
}

// The customer's words fit their column: a TEXT, wider than the limit.
function test_api_order_returns_note_fits_its_column()
{
	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(preg_match('/^\s*customer_note\s+TEXT NULL,\s*$/m', $step) === 1, 'order_returns.customer_note is TEXT (65535 bytes, 2000 characters of four bytes fit)');
}

function test_api_order_returns_object_is_registered()
{
	$objects = api_openapi_objects();

	pg_assert_same('api_order_return_schema', $objects['OrderReturn'] ?? null);
	pg_assert_same('api_order_return_refund_schema', $objects['OrderReturnRefund'] ?? null, 'the refund is an object of its own, so it can be null');
	pg_assert_same('api_order_return_withdrawal_schema', $objects['OrderReturnWithdrawal'] ?? null, 'the timing is an object of its own, so it can be null');
	pg_assert_true(function_exists('api_order_return_schema'));

	$catalogue = api_error_catalogue();

	pg_assert_same(503, $catalogue['service_unavailable'][0], 'the answer before the update is a catalogued code');
}

// Which pieces of a line come back: taken as given, left out as not said.
function test_api_order_returns_pieces()
{
	$lines = api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => 2, 'pieces' => array(3, 1)), array('order_item_id' => 9010, 'quantity' => 1)));
	pg_assert_same(array(9009 => array(1, 3)), $lines['pieces'], 'only the line that names them');

	foreach (array('1', array(0), array(1, 1), array('x'), array(1.5)) as $wrong) {
		pg_assert_same(false, api_order_returns_lines(array(array('order_item_id' => 9009, 'quantity' => 1, 'pieces' => $wrong)))['ok'], json_encode($wrong));
	}
}

function test_api_order_returns_rehearsal_names_each_line_once()
{
	$items = api_order_returns_asked(array('lines' => array(11 => 2, 12 => 0), 'pieces' => array(11 => array(1, 2)), 'exchange' => array(11 => 31), 'parts' => array(12 => array(76 => 1))));

	pg_assert_same(array(11, 12), array_column($items, 'order_item_id'), 'the line of a kept part too');
	pg_assert_same(array('order_item_id' => 11, 'quantity' => 2, 'pieces' => array(1, 2), 'exchange_product_id' => 31, 'parts' => array()), $items[0]);
	pg_assert_same(array(array('product_id' => 76, 'quantity' => 1)), $items[1]['parts']);
}
