<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store's settings proposed in the Workspace
 * (includes/workspace/ai_store_setting_kinds.php): every write of the
 * store.* routes has a kind, a kind takes its route's fields and limits,
 * its lines become the route's objects, a refusal of the route's check is
 * the change's, the routes and the Workspace write with the same functions,
 * and a payment or tax setting and a delete are asked every time.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store_currencies.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Kind => its routes' prefix, the setting's pg_* save and its delete.
function workspace_ai_store_setting_test_routes()
{
	return array(
		'shipping_method'      => array('store.shipping_methods', 'pg_shipping_method_save(', 'pg_shipping_method_delete('),
		'shipping_zone'        => array('store.zones', 'pg_store_zone_save(', 'pg_store_zone_delete('),
		'tax_zone'             => array('store.tax_zones', 'pg_store_tax_zone_save(', 'pg_store_tax_zone_delete('),
		'country'              => array('store.countries', 'pg_store_country_save(', 'pg_store_country_delete('),
		'state'                => array('store.states', 'pg_store_state_save(', 'pg_store_state_delete('),
		'arrival_date'         => array('store.arrival_dates', 'pg_store_arrival_date_save(', 'pg_store_arrival_date_delete('),
		'ship_date_adjustment' => array('store.ship_date_adjustments', 'pg_store_ship_date_adjustment_save(', 'pg_store_ship_date_adjustment_delete('),
		'verified_address'     => array('store.verified_addresses', 'pg_store_verified_address_save(', 'pg_store_verified_address_delete('),
		'referral_source'      => array('store.referral_sources', 'pg_store_referral_source_save(', 'pg_store_referral_source_delete('),
		'currency'             => array('store.currencies', 'pg_base_move_save(', 'pg_store_currency_delete('),
	);
}

// The store.* routes by id.
function workspace_ai_store_setting_test_schema()
{
	$out = array();

	foreach (api_all_routes() as $route) {
		if (strpos($route['id'], 'store.') === 0) {
			$out[$route['id']] = $route;
		}
	}

	return $out;
}

// Every write route of store.* is a kind's create, update or delete, but the
// ready list of a country's states, which no card offers yet (owed in
// ws_ai_parity_writes()).
function test_ws_ai_setting_every_write_route_has_a_kind()
{
	$kinds = ws_ai_setting_kinds();
	$covered = array('store.currencies.rates', 'store.countries.add_states');

	foreach (workspace_ai_store_setting_test_routes() as $kind => $route) {
		pg_assert_same(array('create', 'update', 'delete'), $kinds[$kind]['actions'], $kind);
		array_push($covered, $route[0] . '.create', $route[0] . '.update', $route[0] . '.delete', $route[0] . '.delete_post');
	}

	pg_assert_same(array('create'), $kinds['exchange_rates']['actions'], 'the refresh is one run');

	foreach (workspace_ai_store_setting_test_schema() as $id => $route) {
		if ($route['method'] !== 'GET') {
			pg_assert_true(in_array($id, $covered, true), $id . ' has its kind');
			pg_assert_same(ws_ai_setting_scopes()['write'], $route['scope'], $id . ' asks the scope the kinds ask');
		}
	}
}

// A kind takes every field of its create route, with the route's limits.
function test_ws_ai_setting_fields_are_the_routes()
{
	$schema = workspace_ai_store_setting_test_schema();
	$kinds = ws_ai_setting_kinds();

	foreach (workspace_ai_store_setting_test_routes() as $kind => $route) {
		$params = array();

		foreach ($schema[$route[0] . '.create']['params'] as $param) {
			$params[$param['name']] = $param;
		}

		// A state's country is named by its id only.
		unset($params['country_code']);

		// The answer to a changed base currency is a person's, given on Edit
		// Currency: a card does not offer it.
		if ($kind === 'currency') {
			pg_assert_false(isset($kinds[$kind]['fields']['base_change']), 'a card starts no move');
			unset($params['base_change']);
		}

		pg_assert_same(array(), array_values(array_diff(array_keys($params), array_keys($kinds[$kind]['fields']))), $kind . ' takes every field of the route');
		pg_assert_same(array(), array_values(array_diff(array_keys($kinds[$kind]['fields']), array_keys($params))), $kind . ' takes no other');

		foreach ($kinds[$kind]['fields'] as $name => $field) {
			$param = $params[$name] ?? array();

			// The route documents the wide column; the card asks the one the site has.
			if (($kind === 'verified_address') && in_array($name, array('address_1', 'address_2'), true)) {
				pg_assert_same(255, (int) $param['max_length'], $kind . '.' . $name . ' has the wide column in the route');
				pg_assert_same(pg_verified_address_line_length(), $field[1], $kind . '.' . $name . ' asks its column');
			} elseif (($field[0] === 'text') && ($param['type'] === 'string')) {
				pg_assert_same((int) $param['max_length'], $field[1], $kind . '.' . $name . ' has the route\'s length');
			} elseif ($field[0] === 'money') {
				pg_assert_same((int) $param['max'], $field[1], $kind . '.' . $name . ' has the route\'s most');
			} elseif ($field[0] === 'int') {
				pg_assert_same(array((int) $param['min'], (int) ($param['max'] ?? 2147483647)), $field[1], $kind . '.' . $name . ' has the route\'s range');
			} elseif ($field[0] === 'lines') {
				pg_assert_same((int) ($param['max_items'] ?? 3), $field[1][0], $kind . '.' . $name . ' takes as many as the route');
			}
		}
	}
}

// The lines of a change are the objects the routes take.
function test_ws_ai_setting_params()
{
	$params = ws_ai_setting_params(array(
		'states'              => array('TR:34', 'US : CA', 'TR'),
		'shipping_cutoffs'    => array('12: 2026-12-20T14:00'),
		'offered_on'          => array('Mon 14:00', 'tue'),
		'base_rates'          => array('0: 1500', '50000:0', '10: 9.5'),
		'zone_ids'            => array('3', '#4', 'x'),
		'handling_on'         => array('MON'),
		'first_item_excluded' => array('item'),
		'available_from'      => '2026-12-20 09:30',
		'available_until'     => '',
		'name'                => 'Courier',
	));

	pg_assert_same(array(array('country_code' => 'TR', 'code' => '34'), array('country_code' => 'US', 'code' => 'CA'), array('country_code' => 'TR', 'code' => '')), $params['states']);
	pg_assert_same(array(array('shipping_method_id' => '12', 'date_and_time' => '2026-12-20T14:00')), $params['shipping_cutoffs']);
	pg_assert_same(array(array('day' => 'mon', 'until' => '14:00'), array('day' => 'tue', 'until' => null)), $params['offered_on']);
	pg_assert_same(array(array('from_subtotal' => 0, 'rate' => 1500), array('from_subtotal' => 50000, 'rate' => 0), array('from_subtotal' => 10, 'rate' => null)), $params['base_rates'], 'minor units; a part that is no whole number is left for the route to refuse');
	pg_assert_same(array(3, 4, null), $params['zone_ids']);
	pg_assert_same(array('mon'), $params['handling_on']);
	pg_assert_same(array('primary_weight' => false, 'secondary_weight' => false, 'item' => true), $params['first_item_excluded'], 'the list says all three');
	pg_assert_same(strtotime('2026-12-20 09:30'), $params['available_from'], 'unix seconds, as the route reads a datetime');
	pg_assert_same('', $params['available_until'], 'empty is always');
	pg_assert_same('Courier', $params['name']);
}

// What ws_ai_setting_prepare() and ws_ai_setting_check() give for some
// changes, in a process with the real API files.
function workspace_ai_store_setting_test_run($cases)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/workspace_ai_setting_run.php') . ' ' . escapeshellarg(json_encode($cases)) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr($output, 0, 800));

	return is_array($result) ? $result : array('cases' => array_fill(0, count($cases), array('value' => null, 'error' => '')), 'capturing' => true);
}

// The route's check refuses in its own words, without ending the request;
// what it lets through is what the save takes.
function test_ws_ai_setting_prepare_is_the_routes_check()
{
	$cases = array(
		array('shipping_method', 'create', null, array('name' => 'Courier', 'base_rates' => array('0: 1500', '50000: 0'), 'offered_on' => array('mon 14:00')), ''),
		array('shipping_method', 'create', null, array('name' => 'Courier', 'base_rates' => array('100: 5')), 'from_subtotal 0'),
		array('shipping_method', 'create', null, array('name' => 'Courier', 'available_from' => 'soon'), 'available_from'),
		array('shipping_method', 'create', null, array('name' => 'Courier', 'first_item_excluded' => array('weight')), 'first_item_excluded'),
		array('tax_zone', 'create', null, array('name' => 'Turkey'), lang('Enter a tax rate between 0 and 100.')),
		array('arrival_date', 'create', null, array('name' => 'Feast', 'description' => '<b>x</b>'), '<'),
		array('ship_date_adjustment', 'create', null, array('zip_code_prefix' => '34', 'shipping_method_id' => 2, 'days' => 1), '3'),
		array('verified_address', 'create', null, array('address_1' => 'Main St 1'), lang('City is required.')),
		array('currency', 'create', null, array('name' => 'Euro', 'code' => 'EUR', 'exchange_rate' => '0'), lang('Enter an exchange rate greater than zero.')),
		array('exchange_rates', 'create', null, array('refresh' => false), 'refresh'),
		array('country', 'delete', null, array(), lang('That record could not be found.')),
		array('country', 'delete', array('id' => 3), array(), ''),
		array('currency', 'delete', array('id' => 3, 'base' => '1'), array(), pg_currency_form_delete_error(1)),
	);
	$result = workspace_ai_store_setting_test_run($cases);

	foreach ($cases as $index => $case) {
		$done = $result['cases'][$index];
		$label = $case[0] . ' ' . $case[1] . ' (' . $index . ')';

		if ($case[4] === '') {
			pg_assert_same('', $done['error'], $label . ' goes on');
		} else {
			pg_assert_same(null, $done['value'], $label . ': nothing to save');
			pg_assert_contains($case[4], $done['error'], $label . ' says why');
		}
	}

	$columns = $result['cases'][0]['value']['columns'] ?? array();
	pg_assert_same('1500', $columns['base_rate'] ?? null);
	pg_assert_same('50000', $columns['base_rate_2_subtotal'] ?? null);
	pg_assert_same('14:00:00', $columns['available_on_monday_cutoff_time'] ?? null);
	pg_assert_same('0', $columns['available_on_tuesday'] ?? null);
	pg_assert_false($result['capturing'], 'answers are sent again afterwards');
}

// A tax zone's named taxes: the route and the assistant's change take them
// alike, and a rate that is not their sum is refused.
function test_ws_ai_setting_tax_zone_named_taxes()
{
	$names = array(array('name' => 'GST', 'rate' => '5.000'), array('name' => 'QST', 'rate' => '9.975'));
	$sent = array(array('name' => 'GST', 'rate' => 5), array('name' => 'QST', 'rate' => 9.975));
	$cases = array(
		array('tax_zone', 'create', null, array('name' => 'Q', 'taxes' => array('GST: 5', 'QST: 9,975')), array('14.975', $names)),
		array('tax_zone', 'create', null, array('name' => 'Q', 'taxes' => array('18')), array('18.000', array())),
		array('tax_zone', 'create', null, array('name' => 'Q', 'taxes' => array('GST: 5', '9.975')), 'taxes[1].name: '),
		array('tax_zone', 'create', null, array('name' => 'Q', 'taxes' => array('Levy: city: x')), 'taxes[0].rate: '),
		array('tax_zone', 'create', null, array('name' => 'Q', 'taxes' => array()), lang('Enter a tax rate between 0 and 100.')),
		// A zone without names is changed as before.
		array('tax_zone_taxes', '', array(18, array()), array('rate' => 20), array('20.000', null)),
		array('tax_zone_taxes', '', array(18, array()), array(), array(18, null)),
		// One with names: by its names, never by a rate that is not their sum.
		array('tax_zone_taxes', '', array(14.975, $names), array(), array(14.975, null)),
		array('tax_zone_taxes', '', array(14.975, $names), array('rate' => 14.975), array('14.975', null)),
		array('tax_zone_taxes', '', array(14.975, $names), array('rate' => 15), lang('This tax zone has named taxes and its rate is their sum. Send taxes with each name and its rate, or [] with the rate to have one tax without a name.')),
		array('tax_zone_taxes', '', array(14.975, $names), array('rate' => 13, 'taxes' => array()), array('13.000', array())),
		array('tax_zone_taxes', '', array(14.975, $names), array('taxes' => array()), array(14.975, array())),
		array('tax_zone_taxes', '', array(18, array()), array('rate' => 14.975, 'taxes' => $sent), array('14.975', $names)),
		array('tax_zone_taxes', '', array(18, array()), array('rate' => 15, 'taxes' => $sent), 'rate must be the sum of the rates in taxes, 14.975.'),
	);
	$result = workspace_ai_store_setting_test_run($cases);

	foreach ($cases as $index => $case) {
		$done = $result['cases'][$index];
		$label = 'case ' . $index . ' ' . json_encode($case[3]);

		if (is_string($case[4])) {
			pg_assert_same(null, $done['value'], $label . ': nothing to save');
			pg_assert_contains($case[4], $done['error'], $label . ' says why');
			continue;
		}

		$value = $done['value']['data'] ?? $done['value'];
		pg_assert_same('', $done['error'], $label . ' goes on');
		pg_assert_same($case[4], array($value['tax_rate'] ?? null, $value['taxes'] ?? null), $label);
	}
}

// A stored method reads as the lines a change takes, so what is stored is
// no change and goes back through the route unaltered.
function test_ws_ai_setting_method_reads_back()
{
	list($columns) = api_store_shipping_method_columns(api_store_shipping_method_new_row(), array('name' => 'Courier',
		'base_rates' => array(array('from_subtotal' => 0, 'rate' => 1500), array('from_subtotal' => 50000, 'rate' => 0)),
		'offered_on' => array(array('day' => 'mon', 'until' => '14:00'), array('day' => 'tue', 'until' => null)),
		'first_item_excluded' => array('item' => true), 'end_of_day' => '17:00', 'available_from' => strtotime('2026-12-20 09:30')));
	$row = $columns + array('id' => 4, 'timestamp' => 0);
	$row += ws_ai_setting_method_extras($row, array(3), array('2026-12-31'));

	pg_assert_same(array('0: 1500', '50000: 0'), $row['__base_rates']);
	pg_assert_same(array('mon 14:00', 'tue'), $row['__offered_on']);
	pg_assert_same(array('item'), $row['__first_item_excluded']);
	pg_assert_same('2026-12-20 09:30', $row['__available_from']);
	pg_assert_same('', $row['__available_until'], 'the open end is empty');
	pg_assert_same('17:00', $row['__end_of_day']);

	$values = array();

	foreach (ws_ai_setting_kinds()['shipping_method']['fields'] as $name => $field) {
		$values[$name] = ws_change_current_value($field, $row);
		pg_assert_same($values[$name], ws_change_value($field, $values[$name]), $name . ' is a value of its field');
	}

	unset($values['zone_ids']);
	list($again, $error) = api_store_shipping_method_columns($row, ws_ai_setting_params($values));

	pg_assert_same(null, $error);
	pg_assert_same($columns, $again, 'nothing altered');
}

// The routes and the Workspace write with the same functions.
function test_ws_ai_setting_writes_are_shared()
{
	$save = pg_test_function_source('ws_ai_setting_save');
	$delete = pg_test_function_source('ws_ai_setting_delete');
	$source = '';

	foreach (array('store', 'store_lookups', 'store_regions', 'store_currencies') as $file) {
		$source .= (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file . '.php');
	}

	foreach (workspace_ai_store_setting_test_routes() as $kind => $route) {
		pg_assert_contains($route[1], $save, $kind . ' is saved by the shared write');
		pg_assert_contains($route[2], $delete, $kind . ' is deleted by it');
		pg_assert_contains($route[1], $source, 'and so does the route save ' . $kind);
		pg_assert_contains($route[2], $source, 'and delete');
		pg_assert_contains("ws_ai_setting_write(\$viewer, '" . $kind . "'", pg_test_function_source('ws_change_write_' . $kind), $kind . ' has its writer');
		pg_assert_contains("case '" . $kind . "':", pg_test_function_source('ws_change_check'), 'ws_change_check() checks ' . $kind);
		pg_assert_contains("case '" . $kind . "':", pg_test_function_source('ws_ai_setting_prepare'), 'with its route\'s check');
	}

	pg_assert_contains('pg_store_currency_rates_run(', $source, 'the route\'s rate refresh');
	pg_assert_contains('pg_store_currency_rates_run(', pg_test_function_source('ws_ai_setting_rates_write'), 'is the Workspace\'s');
	pg_assert_contains("case 'exchange_rates':", pg_test_function_source('ws_change_check'));
	pg_assert_contains('ws_ai_setting_record_of(', pg_test_function_source('ws_change_record'));
	pg_assert_contains('ws_ai_setting_show(', pg_test_function_source('ws_change_show'));
	pg_assert_false((bool) preg_match('/\b(INSERT INTO|UPDATE|DELETE FROM) [a-z_]+/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_setting_kinds.php')), 'no SQL write of its own');
}

// A payment or tax setting, a delete, an amount and a list are asked every
// time, whatever leave or tier; a kind the leave does not list asks.
function test_ws_ai_setting_leave()
{
	$types = ws_ai_setting_kinds();
	$leave = ws_talk_leave_kinds();

	foreach (array('tax_zone', 'currency', 'exchange_rates') as $kind) {
		pg_assert_true(!empty($types[$kind]['ask_always']), $kind . ' is asked every time');
		pg_assert_true(($leave[$kind] ?? 'asks') === 'asks', $kind . ' is never classed may');

		foreach (array_keys($types[$kind]['fields']) as $field) {
			foreach ($types[$kind]['actions'] as $action) {
				pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, $action, array($field), $types), $kind . '.' . $field . ' ' . $action);
				pg_assert_false(ws_talk_leave_may($kind, $action, array($field), $types), 'no leave applies ' . $kind . '.' . $field);
			}

			pg_assert_false(ws_agent_applies_at_once(array(array('record_type' => $kind, 'action' => 'create', 'fields' => json_encode(array(array('name' => $field))))), WS_TIER_IRREVERSIBLE, $types), 'no channel agent applies ' . $kind);
		}
	}

	foreach ($types as $kind => $type) {
		if (in_array('delete', $type['actions'], true)) {
			pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, 'delete', array(), $types), $kind . ': a delete is asked');
			pg_assert_false(ws_talk_leave_may($kind, 'delete', array(), $types), $kind . ': no leave deletes');
		}

		foreach ($type['fields'] as $name => $field) {
			if (in_array($field[0], array('money', 'lines'), true)) {
				pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, 'update', array($name), $types), $kind . '.' . $name . ' is asked');
			}
		}

		if (!isset($leave[$kind])) {
			pg_assert_false(ws_talk_leave_may($kind, 'update', array('name'), $types), $kind . ' not listed asks');
		}
	}

	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('country', 'update', array('default'), $types), 'the default switch comes off another country');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('state', 'update', array('country_id'), $types), 'a moved state leaves its zones');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('country', 'update', array('name'), $types), 'a name goes back');
}

// Pinegrap AI needs the routes' two permissions, and finds the ids with
// search_records.
function test_ws_ai_setting_scopes_and_reads()
{
	$reads = ws_ai_store_read_kinds();

	foreach (ws_ai_setting_kinds() as $kind => $type) {
		pg_assert_same('ecommerce', $type['right'], $kind . ' asks the store\'s right');
		pg_assert_same('orders:read', $type['scope'], $kind);
		pg_assert_same('', ws_ai_store_scope_refusal($kind, array('orders:read', 'store:write')), $kind . ' with both');
		pg_assert_contains('store:write', ws_ai_store_scope_refusal($kind, array('orders:read')), $kind . ' without the write');
		pg_assert_same($kind !== 'exchange_rates', isset($reads[$kind]), $kind . ' is read, the refresh is no record');
		pg_assert_true(ws_ai_setting_is($kind));
	}

	pg_assert_false(ws_ai_setting_is('gift_card'));
	pg_assert_contains('ws_ai_setting_rows(', pg_test_function_source('ws_ai_store_rows'), 'search_records reads them');
}

// A card shows the setting and its new value in the person's words.
function test_ws_ai_setting_show()
{
	pg_assert_same(ws_money_out(0) . ': ' . ws_money_out(1500), ws_ai_setting_show('shipping_method', 'base_rates', array('0: 1500')), 'a tier as money');
	pg_assert_same(lang('Earlier'), ws_ai_setting_show('ship_date_adjustment', 'direction', 'earlier'));
	pg_assert_same(lang('(empty)'), ws_ai_setting_show('shipping_method', 'realtime_service', ''));
	pg_assert_same(null, ws_ai_setting_show('tax_zone', 'rate', '20'), 'the rest as any value');
	pg_assert_same(null, ws_ai_setting_show('product', 'state_id', 3), 'another kind is left alone');
}

// A card shows every zone the write takes: "#4" is written as 4 and was
// drawn as nothing, and one deleted since stands by its number.
function test_ws_ai_setting_show_names_every_id()
{
	$lines = array('3', '#4', '9');
	$ids = ws_ai_setting_ids($lines);

	pg_assert_same(ws_ai_setting_params(array('zone_ids' => $lines))['zone_ids'], $ids, 'the ids shown are the ids written');
	pg_assert_same(array(7), ws_ai_setting_ids(7), 'a single id');
	pg_assert_same('Aegean, Marmara, #9', ws_ai_setting_names($ids, array(array('id' => 4, 'name' => 'Aegean'), array('id' => 3, 'name' => 'Marmara'))));
	pg_assert_same(lang('(empty)'), ws_ai_setting_names(array(), array()), 'none');
	pg_assert_contains('ws_ai_setting_ids($value)', pg_test_function_source('ws_ai_setting_show'), 'the card reads them so');
}
