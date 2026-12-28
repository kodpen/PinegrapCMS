<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the money in what an assistant reads (includes/workspace/
 * ai_money.php): every route read_site, read_module and read_report run is
 * answered with fixed rows, and an amount left as a bare number fails; an
 * amount carries the currency it is kept in; where a change takes it, its
 * hundredths stand beside it under a name of their own and are taken as
 * they were read; a card tells its amounts written; the Site API's own
 * answer keeps hundredths.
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');

// The accounting's declared answers.
foreach (glob(PG_FUNCTIONS_DIR . '/includes/erp/api*.php') as $workspace_ai_money_file) {
	require_once($workspace_ai_money_file);
}

// The amount and the code it is told in, without a store behind it.
function workspace_ai_money_say($minor, $currency)
{
	return number_format($minor / 100, 2, '.', '') . ' ' . (($currency === '') ? 'BASE' : $currency);
}

function workspace_ai_money_told($body, $kind)
{
	return ws_ai_money_tell($body, $kind, '', 'workspace_ai_money_say', function ($order_id) {
		return ((int) $order_id === 577) ? 'EUR' : '';
	});
}

/**
 * A row of a declared answer: 6490 in every whole number and number, EUR in
 * every currency, one row in every list.
 */
function workspace_ai_money_sample($shape, $name = '', $depth = 0)
{
	static $objects = null;

	$objects = ($objects === null) ? erp_openapi_objects() + api_openapi_objects() : $objects;

	if (is_array($shape)) {
		if (isset($shape['list']) && (count($shape) === 1)) {
			return array('data' => array(workspace_ai_money_sample($shape['list'], '', $depth + 1)));
		}

		$out = array();

		foreach ($shape as $key => $part) {
			$out[$key] = workspace_ai_money_sample($part, (string) $key, $depth + 1);
		}

		return $out;
	}

	$type = rtrim((string) $shape, '?');

	if (substr($type, -2) === '[]') {
		return array(workspace_ai_money_sample(substr($type, 0, -2), $name, $depth + 1));
	}

	if (isset($objects[$type]) && ($depth < 12)) {
		pg_assert_true(function_exists($objects[$type]), $objects[$type] . ' is loaded');

		if (!function_exists($objects[$type])) {
			return 'x';
		}

		return workspace_ai_money_sample(call_user_func($objects[$type]), $name, $depth + 1);
	}

	if (in_array($type, array('integer', 'number'), true)) {
		return 6490;
	}

	return (strpos($name, 'currency') === 0) ? 'EUR' : 'x';
}

// The numbers left bare under a name of money, as "kind path".
function workspace_ai_money_bare($node, $kind, $path = '')
{
	// A count, a percentage or an id by its name.
	$not = '/(_id|_ids|_count|(?<!base|weight|item)_rate|_bp|_minor|_unix|_margin|_lines|_limit|_mode|_number|_policy)$/';
	$money = '/(price|amount|balance|cost|tax|total|revenue|discount|shipping|surcharge|value|profit|sales|paid|refund|credit|fee|deposit|expense|base_rate|weight_rate|item_rate|gross|net|cash|invoiced|withh)/';

	// Whole numbers that are no money although their name reads like it.
	$known = array(
		'product_attributes data.options.amount', 'product_attributes options.amount', // the measure an option stands for: 250 g
		'products data.content_amount', 'products content_amount', // what a product holds: 250 g, told with content_unit
		'products_picture_no_text data.content_amount', 'products_picture_no_text content_amount',
		'languages data.counts.total', 'translation_progress languages.total', 'translation_updates data.total', 'translation_updates total', // strings
		'campaigns data.recipients.total', 'campaigns recipients.total', // people
		'application_entries data.reviews.total', // a review's points
		'report:page total', // rows
		'report:customer_value progress.total', // customers worked through
		'report:cash_forecast unpriced', // documents left out, without a rate
	);
	$out = array();

	foreach ($node as $name => $value) {
		$at = is_int($name) ? $path : ltrim($path . '.' . $name, '.');

		if (is_array($value)) {
			$out = array_merge($out, workspace_ai_money_bare($value, $kind, $at));
		} elseif ((is_int($value) || is_float($value)) && preg_match($money, (string) $name) && !preg_match($not, (string) $name)
			&& !in_array($kind . ' ' . $at, $known, true)) {
			$out[] = $kind . ' ' . $at;
		}
	}

	return $out;
}

// Every route the three reading tools run, by the kind its answer is told as.
function workspace_ai_money_routes()
{
	$routes = array();

	// The accounting's routes, which a site without it leaves out.
	foreach (array_merge(erp_api_routes(), api_all_routes()) as $route) {
		$routes[$route['id']] = $route;
	}

	$out = array();

	foreach (ws_ai_reads_catalogue() + ws_ai_module_reads_catalogue() as $kind => $read) {
		foreach (array('list', 'get') as $way) {
			if (($read[$way] !== '') && isset($routes[$read[$way]])) {
				$out[] = array($kind, $routes[$read[$way]]);
			}
		}
	}

	foreach (ws_report_ai_catalogue() as $key => $report) {
		// products_sold names the route it shares its right with and answers its
		// own shape (ws_report_ai_products_present()), told below.
		if (($key !== 'products_sold') && isset($routes[$report['route']])) {
			$out[] = array('report:' . $key, $routes[$report['route']]);
		}
	}

	return $out;
}

// The walk: no reading tool hands over a bare amount.
function test_workspace_ai_money_no_reading_tool_gives_a_bare_amount()
{
	$walked = 0;
	$bare_before = 0;

	foreach (workspace_ai_money_routes() as $pair) {
		list($kind, $route) = $pair;
		api_route_load($route);
		$body = workspace_ai_money_sample($route['returns'] ?? array());
		$body = is_array($body) ? $body : array();

		$bare_before += count(workspace_ai_money_bare($body, $kind));
		pg_assert_same(array(), workspace_ai_money_bare(workspace_ai_money_told($body, $kind), $kind), $route['id']);
		$walked++;
	}

	pg_assert_true($walked > 90, 'the catalogues are walked: ' . $walked);
	pg_assert_true($bare_before > 300, 'and the walk sees the amounts of the routes: ' . $bare_before);
}

// The products sold: revenue as text, units as a number.
function test_workspace_ai_money_products_sold()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_products.php');

	$body = ws_report_ai_products_present(array(array('id' => '7', 'name' => 'Mug', 'units' => '19', 'revenue' => '122970')), array('products' => '1', 'units' => '19', 'revenue' => '122970'), 'units', 20);
	$told = workspace_ai_money_told($body, 'report:products_sold');

	pg_assert_same(array(), workspace_ai_money_bare($told, 'report:products_sold'));
	pg_assert_true(is_string($told['revenue']) && is_string($told['products'][0]['revenue']), 'revenue is text');
	pg_assert_same(19, $told['products'][0]['units'], 'units stay a number');
}

// A name an API answer writes with api_money() is one the tools know, also
// where the name does not say money ("in", "open", "position").
function test_workspace_ai_money_knows_the_names_the_api_writes_as_money()
{
	// Answers no reading tool reads: late fees, transfers, repricing, price
	// history, a counter sale's cash, a reconciliation letter, the shipping
	// methods of a visitor's cart, what their checkout charges.
	$unread = array('cash_to_take', 'average', 'fee', 'uncharged_total', 'unallocated_off', 'own_debt_off', 'amount_received', 'amount_base_received', 'from_balance', 'to_balance',
		'previous', 'own_price', 'old_price', 'new_price', 'list_price', 'net_price', 'floor', 'buybox_price', 'held_before', 'held_after', 'payment', 'owed', 'owed_fc',
		'original_cost', 'card_surcharge', 'total_with_card', 'store_credit');
	$names = ws_ai_money_names();
	$found = 0;

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/api*.php')) as $file) {
		preg_match_all("/'([a-z0-9_]+)'\s*=>[^,\n]*api_money\(/", (string) file_get_contents($file), $match);

		foreach ($match[1] as $name) {
			pg_assert_true(isset($names[$name]) || ($name === 'rate') || in_array($name, $unread, true), basename($file) . ': ' . $name . ' is money no reading tool writes out');
			$found++;
		}
	}

	pg_assert_true($found > 150, 'the names are found: ' . $found);
}

// The order told as 6,490.00 and as 64.90: now one text, in its currency.
function test_workspace_ai_money_an_order_in_its_currency()
{
	$order = workspace_ai_money_told(array('id' => 577, 'currency' => 'EUR', 'totals' => array('subtotal' => 6490, 'total' => 6490), 'refunded_amount' => 1000,
		'items' => array(array('quantity' => 1, 'price' => 6490))), 'orders');

	pg_assert_same('64.90 EUR', $order['totals']['total']);
	pg_assert_same(6490, $order['totals']['total_minor']);
	pg_assert_same('10.00 EUR', $order['refunded_amount']);
	pg_assert_same('64.90 EUR', $order['items'][0]['price']);
	pg_assert_same(1, $order['items'][0]['quantity'], 'a count stays a number');
	pg_assert_same(577, $order['id']);

	// A return and a deposit name their order, not the currency.
	pg_assert_same('10.00 EUR', workspace_ai_money_told(array('order_id' => 577, 'refund' => array('amount' => 1000)), 'returns')['refund']['amount']);
	pg_assert_same('10.00 BASE', workspace_ai_money_told(array('order_id' => 576, 'refund' => array('amount' => 1000)), 'returns')['refund']['amount']);
	pg_assert_same('10.00 EUR', workspace_ai_money_told(array('order_id' => 577, 'deposit_refunded' => 1000), 'bookings')['deposit_refunded']);
}

// Figures kept in the store's currency beside a foreign one.
function test_workspace_ai_money_base_figures_keep_the_base()
{
	$account = workspace_ai_money_told(array('currency' => 'EUR', 'balance' => 6490, 'balance_fc' => 5000, 'credit_limit' => 100, 'credit_owed' => 200,
		'held_deposits' => array(array('currency' => 'GBP', 'amount' => 300))), 'accounts');

	pg_assert_same(array('64.90 BASE', '50.00 EUR', '1.00 BASE', '2.00 BASE'), array($account['balance'], $account['balance_fc'], $account['credit_limit'], $account['credit_owed']));
	pg_assert_same('3.00 GBP', $account['held_deposits'][0]['amount']);

	$group = workspace_ai_money_told(array('currency' => 'EUR', 'total' => 6490, 'base_total' => 8113), 'report:sales');
	pg_assert_same(array('64.90 EUR', '81.13 BASE'), array($group['total'], $group['base_total']));

	$invoice = workspace_ai_money_told(array('currency' => 'EUR', 'totals' => array('grand_total' => 6490, 'grand_total_base' => 8113)), 'invoices');
	pg_assert_same(array('64.90 EUR', '81.13 BASE'), array($invoice['totals']['grand_total'], $invoice['totals']['grand_total_base']));

	// The cash flow's tills are added up in the base, whatever they keep.
	pg_assert_same('64.90 BASE', workspace_ai_money_told(array('tills' => array(array('currency' => 'EUR', 'in' => 6490))), 'report:cash_flow')['tills'][0]['in']);
}

// Names that are money in one answer and a count in another.
function test_workspace_ai_money_one_name_two_meanings()
{
	pg_assert_same('64.90 BASE', workspace_ai_money_told(array('position' => 6490), 'report:cash_forecast')['position']);
	pg_assert_same(7, workspace_ai_money_told(array('position' => 7), 'report:search')['position']);
	pg_assert_same(3, workspace_ai_money_told(array('quotes' => array('open' => 3)), 'report:erp_dashboard')['quotes']['open']);
	pg_assert_same(3, workspace_ai_money_told(array('items' => array(array('difference' => 3))), 'stock_counts')['items'][0]['difference']);
	pg_assert_same(20, workspace_ai_money_told(array('rate' => 20), 'tax_zones')['rate']);
	pg_assert_same('15.00 BASE', workspace_ai_money_told(array('base_rates' => array(array('from_subtotal' => 0, 'rate' => 1500))), 'shipping_methods')['base_rates'][0]['rate']);
	pg_assert_same(array('1.00 BASE', '0.00 BASE'), workspace_ai_money_told(array('amounts' => array(100, 0)), 'report:cash_forecast')['amounts']);
	pg_assert_same(null, workspace_ai_money_told(array('compare_at_price' => null), 'products')['compare_at_price']);
}

// A line's price of four decimals is told whole, and its rounded twin is not
// offered to be written again.
function test_workspace_ai_money_a_price_finer_than_a_hundredth()
{
	$line = workspace_ai_money_told(array('lines' => array(array('unit_price' => 9, 'unit_price_exact' => '0.085'))), 'quotes')['lines'][0];
	pg_assert_contains('0' . erp_number_separators()['decimal'] . '085', $line['unit_price']);
	pg_assert_false(isset($line['unit_price_minor']));
	pg_assert_same('0.085', $line['unit_price_exact']);

	$whole = workspace_ai_money_told(array('unit_price' => 6490, 'unit_price_exact' => '64.90'), 'quotes');
	pg_assert_same(array('64.90 BASE', 6490), array($whole['unit_price'], $whole['unit_price_minor']));
}

// A currency without decimals keeps hundredths too: 500000 is 5,000 yen.
function test_workspace_ai_money_yen_is_kept_in_hundredths()
{
	$text = ws_ai_money_text(500000, 'JPY', array('JPY' => '¥'));
	pg_assert_same('5000', preg_replace('/\D/', '', $text));
	pg_assert_contains('¥', $text);
	pg_assert_contains('€', ws_ai_money_text(6490, 'EUR', array('EUR' => '&#8364;')));
	pg_assert_contains('SEK', ws_ai_money_text(6490, 'SEK', array()), 'a code where the store has no sign');
}

// What was read is written again as it is: every money field of a change
// takes the _minor beside it, and refuses the told text.
function test_workspace_ai_money_what_is_read_can_be_written()
{
	$types = ws_change_types();
	$walked = 0;

	foreach ($types as $type => $info) {
		foreach ($info['fields'] as $name => $field) {
			if ($field[0] !== 'money') {
				continue;
			}

			$told = ws_ai_money_fields($type, array($name => 6490, $name . '_shown' => 'x'), $types);
			pg_assert_same(array($name, $name . '_minor'), array_keys($told), $type . '.' . $name);
			pg_assert_same(6490, ws_change_value($field, $told[$name . '_minor']), $type . '.' . $name . ' is taken as read');
			pg_assert_same(null, ws_change_value($field, '64.90'), $type . '.' . $name . ' refuses a decimal');
			$walked++;
		}
	}

	pg_assert_true($walked >= 4, 'money fields: ' . $walked);

	foreach (array('orders' => 'total', 'products' => 'price', 'gift_cards' => 'balance', 'zones' => 'item_rate', 'quotes' => 'unit_price') as $kind => $name) {
		pg_assert_same(6490, workspace_ai_money_told(array($name => 6490), $kind)[$name . '_minor'] ?? null, $kind . '.' . $name);
	}

	pg_assert_contains('_minor', pg_test_function_source('ws_ai_changes_guide'), 'the write tool names the figure it takes');
}

// A shipping price's steps, as read and as a change takes them.
function test_workspace_ai_money_shipping_steps()
{
	$told = ws_ai_money_tell(array('base_rates' => array('0: 1500', '50000: 0')), 'shipping_method');
	pg_assert_same(array('0: 1500', '50000: 0'), $told['base_rates_minor']);
	pg_assert_same('from ' . ws_ai_money_text(50000) . ': ' . ws_ai_money_text(0), $told['base_rates'][1]);
}

// A card told in a later turn or read back names its field and its amount.
function test_workspace_ai_money_a_card_tells_its_amount()
{
	$change = array('id' => 12, 'record_type' => 'product', 'action' => 'update', 'record_id' => 3, 'status' => 'applied',
		'fields' => json_encode(array(array('name' => 'price', 'from' => 9800, 'to' => 6490), array('name' => 'minimum_quantity', 'from' => 0, 'to' => 6490))));

	foreach (array(ws_talk_card($change)['rows'], ws_ai_card_change_whole($change)['rows']) as $rows) {
		pg_assert_same(array('Unit Price: ' . ws_ai_money_text(6490), 'Min. Quantity: 6490'), $rows);
	}

	$stored = json_decode(ws_ai_money_card_text('product', $change['fields']), true);
	pg_assert_same(ws_ai_money_text(9800), $stored[0]['from']);
	pg_assert_same('not json', ws_ai_money_card_text('product', 'not json'));

	$rule = array('operation' => 'add', 'field' => 'price', 'value' => 500);
	pg_assert_same(ws_ai_money_text(500), ws_ai_money_card('product', $rule)['value']);
	pg_assert_same(10, ws_ai_money_card('product', array('operation' => 'percent', 'value' => 10) + $rule)['value'], 'a percentage stays one');
}

// So does every amount a card holds, not a kind's own fields alone.
function test_workspace_ai_money_a_card_tells_every_amount()
{
	$rows = function ($type, $action, $fields, $id = 0) {
		$change = array('id' => 12, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'status' => 'pending', 'fields' => json_encode($fields));
		pg_assert_same(ws_talk_card($change)['rows'], ws_ai_card_change_whole($change)['rows'], $type);

		return implode("\n", ws_talk_card($change)['rows']);
	};

	pg_assert_contains(ws_ai_money_text(11300), $rows('order', 'paid', array(array('name' => 'amount', 'from' => '', 'to' => 11300))));

	$paid = $rows('order', 'paid', array(array('name' => 'part', 'from' => '', 'to' => 'payment')));
	pg_assert_same(ws_change_field(ws_change_types()['order'], 'part')[2] . ': ' . ws_change_show('order', 'part', 'payment'), $paid, 'a choice by its word');

	$offer = $rows('offer', 'create', array(array('name' => 'actions', 'from' => '', 'to' => array(array('type' => 'discount_order', 'amount' => 15000)))));
	pg_assert_contains(ws_ai_money_text(15000), $offer);
	pg_assert_false(strpos($offer, '15000'), $offer);

	$rates = $rows('shipping_method', 'update', array(array('name' => 'base_rates', 'from' => array('0: 500'), 'to' => array('0: 990', '50000: 0'))), 3);
	pg_assert_contains('from ' . ws_ai_money_text(50000) . ': ' . ws_ai_money_text(0), $rates);
	pg_assert_false(strpos($rates, '"to"'), $rates);

	$rules = $rows('variant_set', 'create', array(array('name' => 'price_rules', 'from' => '', 'to' => array(array('attribute' => 'Size', 'mode' => 'adjust', 'options' => array(array('option' => 'L', 'amount' => 500)))))));
	pg_assert_contains(ws_ai_money_text(500), $rules);
}

// A deletion's card tells what the record held, not fifty empty fields.
function test_workspace_ai_money_a_deletion_told_later()
{
	$change = array('id' => 12, 'record_type' => 'product', 'action' => 'delete', 'record_id' => 3, 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'name', 'from' => 'WT-3', 'to' => null), array('name' => 'price', 'from' => 1000, 'to' => null), array('name' => 'details', 'from' => '', 'to' => null))));
	$name = ws_change_field(ws_change_types()['product'], 'name')[2];

	foreach (array(ws_talk_card($change)['rows'], ws_ai_card_change_whole($change)['rows']) as $rows) {
		pg_assert_same(array($name . ': WT-3', 'Unit Price: ' . ws_ai_money_text(1000)), $rows);
	}
}

// Two currencies with one sign are told apart.
function test_workspace_ai_money_a_shared_sign_names_its_currency()
{
	$signs = array('USD' => '$', 'CAD' => '$', 'EUR' => '€');
	pg_assert_same(' CAD', ws_ai_money_code('CAD', $signs, 'USD'));
	pg_assert_same('', ws_ai_money_code('EUR', $signs, 'USD'));
	pg_assert_same('', ws_ai_money_code('USD', $signs, 'USD'));
	pg_assert_same('', ws_ai_money_code('GBP', $signs, 'USD'), 'one with no sign carries its code already');
}

// An account's balance names who owes whom, and a limit of nothing is none.
function test_workspace_ai_money_an_account_says_who_owes()
{
	$told = workspace_ai_money_told(array('currency' => 'EUR', 'balance' => -250000, 'balance_fc' => 1000, 'credit_limit' => 0), 'accounts');
	pg_assert_same('-2500.00 BASE', $told['balance']);
	pg_assert_same(lang('you owe'), $told['balance_side']);
	pg_assert_same(lang('owes you'), $told['balance_fc_side']);
	pg_assert_same(lang('No limit'), $told['credit_limit']);
	pg_assert_same(0, $told['credit_limit_minor']);
	pg_assert_true(!isset(workspace_ai_money_told(array('balance' => 0), 'accounts')['balance_side']));
	pg_assert_true(!isset(workspace_ai_money_told(array('balance' => -5), 'gift_card')['balance_side']));

	pg_assert_same(lang('No limit'), ws_ai_money_limit(0));
	pg_assert_same(ws_money_out(500000), ws_ai_money_limit(500000));
	pg_assert_same(lang('No limit'), ws_change_show('erp_account', 'credit_limit', 0));
	pg_assert_same(ws_money_out(250000) . ' ' . lang('you owe'), ws_erp_balance_out(-250000));
	pg_assert_same(ws_money_out(7500) . ' ' . lang('owes you'), ws_erp_balance_out(7500));
	pg_assert_same(ws_money_out(0), ws_erp_balance_out(0));
}

// The tools say how money is written, none still says minor units; the Site
// API's answer about a record keeps its hundredths.
function test_workspace_ai_money_told_by_the_tools_not_the_api()
{
	$tool = function ($name, $description) {
		return $description;
	};

	pg_assert_contains(WS_AI_MONEY_TOLD, ws_ai_reads_tools($tool, array('orders'))[0]);
	pg_assert_contains(WS_AI_MONEY_TOLD, ws_ai_module_reads_tools($tool, array('invoices'))[0]);

	foreach (array('ai_reads.php', 'ai_module_reads.php', 'report_ai.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_false(strpos($source, 'Money is in minor units'), $file);
		pg_assert_contains('ws_ai_money_', $source, $file);
	}

	$run = pg_test_function_source('ws_ai_tool_run');

	foreach (array('ws_ai_money_record($tag[1], ', 'ws_ai_money_record($type, ', 'ws_ai_money_rows(ws_record_ai_search(', 'ws_ai_money_rows(ws_record_ai_read(') as $call) {
		pg_assert_contains($call, $run);
	}

	pg_assert_contains("'_shown'] = ws_money_out(", pg_test_function_source('ws_ai_record_present'));
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'), 'ws_ai_money'), 'the API answers as before');
}

// A later turn knows why a step did not run, and that others of the same job wait.
function test_workspace_ai_money_a_step_that_failed_says_why_later()
{
	$step = function ($position, $status, $error) {
		return array('id' => 4, 'record_type' => 'contact', 'action' => 'update', 'record_id' => 1, 'fields' => '', 'status' => $status, 'error' => $error, 'chain_position' => $position);
	};

	foreach (array('ws_talk_card', 'ws_ai_card_change_whole') as $told) {
		pg_assert_same('applied, step 1 of one job', $told($step(1, 'applied', ''))['state'], $told);
		pg_assert_same('stale, step 2 of one job, not done because: The record changed.', $told($step(2, 'stale', 'The record changed.'))['state'], $told);
		pg_assert_same('pending, step 3 of one job', $told($step(3, 'pending', ''))['state'], $told);
		pg_assert_same('failed, not done because: No stock.', $told($step(0, 'failed', 'No stock.'))['state'], 'a single card');
		pg_assert_same('pending', $told($step(0, 'pending', ''))['state'], 'a card like any other');
	}

	foreach (array('assistant_talk_told.php', 'ai_cards.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_contains('status, error, chain_position, decided_at, undone_at FROM ws_ai_changes', $source, $file);
		pg_assert_contains("'error' => ''", $source, 'no reason to one who may not open the record');
	}
}
