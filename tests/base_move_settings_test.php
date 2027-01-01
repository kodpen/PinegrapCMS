<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the settings' and the sums' parts of the move to another base
 * currency (includes/fn/base_move_settings.php, base_move_sums.php): what a
 * setting gets, how one saved meanwhile is told, what a total added to
 * meanwhile gets; the list of what a move converts and what is looked at by
 * hand (base_move_told.php); a rate read from the old base's history.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sums.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

// A shop that moved from TRY to EUR at 0.024 on second 1000.
function base_move_settings_test_move(array $more = array())
{
	return $more + pg_base_move_record('TRY', 'EUR', '0.02400000', 1000, array());
}

function base_move_settings_test_values($table, $column, $now, $copy)
{
	return pg_base_move_settings_values($table, array($column => $now), array($column => $copy), base_move_settings_test_move());
}

// The parts of the order: a price floor reads the cost rates after 'erp'.
function test_base_move_settings_order()
{
	$parts = pg_base_move_parts();

	pg_assert_same(array('balances', 'catalogue', 'settings'), array_slice($parts, 0, 3));
	pg_assert_true(array_search('settings', $parts, true) < array_search('erp', $parts, true));
	pg_assert_same('sums', end($parts));
}

function test_base_move_settings_amounts()
{
	$values = base_move_settings_test_values('erp_accounts', 'credit_limit', '5000000', '5000000');
	pg_assert_same(array('credit_limit' => 120000), $values['set']);

	pg_assert_same(array(), base_move_settings_test_values('erp_accounts', 'credit_limit', '0', '0')['set'], '0 is none');
	pg_assert_same(array('fixed' => 1), base_move_settings_test_values('erp_cost_rates', 'fixed', '25', '25')['set'], 'a fee never becomes free');

	$kept = base_move_settings_test_values('erp_accounts', 'credit_limit', '7000', '5000000');
	pg_assert_same(array(), $kept['set'], 'typed since: in the new base');
	pg_assert_same(true, $kept['kept']);
}

// What is typed whole stays whole; 0 and -1 mean none.
function test_base_move_settings_whole()
{
	pg_assert_same(24, pg_base_move_settings_whole(1000, '0.024'));
	pg_assert_same(1, pg_base_move_settings_whole(10, '0.024'));
	pg_assert_same(0, pg_base_move_settings_whole(0, '0.024'));
	pg_assert_same(-1, pg_base_move_settings_whole(-1, '0.024'));
	pg_assert_same(12, pg_base_move_settings_whole(500, '0.0249'));
}

// Points to one unit are divided by the rate.
function test_base_move_settings_points()
{
	pg_assert_same('416.6667', pg_base_move_settings_points('10', '0.024'));
	pg_assert_same('0.25', pg_base_move_settings_points('10', '40'));
	pg_assert_same('0.0001', pg_base_move_settings_points('0.001', '41'), 'never off');
	pg_assert_same('1000000', pg_base_move_settings_points('900000', '0.024'), 'the most the setting keeps');
	pg_assert_same('', pg_base_move_settings_points('', '0.024'));
}

function test_base_move_settings_fee()
{
	$text = '{"product_id":7,"amount_source":"field","amount_field":"fee","amount_min":10000,"amount_max":0,"offline":0}';
	pg_assert_same(array(10000), pg_base_move_settings_amounts('fee', $text));

	$values = base_move_settings_test_values('custom_form_pages', 'payment', $text, array(10000));
	pg_assert_same('{"product_id":7,"amount_source":"field","amount_field":"fee","amount_min":240,"amount_max":0,"offline":0}', $values['set']['payment']);
	pg_assert_same(array('payment' => $text), $values['was']);
}

// "Total spent", also inside a set of its own; another number stays.
function test_base_move_settings_group_rules()
{
	$rules = '{"match":"all","conditions":[{"key":"order_total","op":"gte","value":500000},{"key":"order_count","op":"gte","value":500000},{"match":"any","conditions":[{"key":"order_total","op":"lte","value":100}]},{"key":"city","op":"eq","value":"İzmir"}]}';
	pg_assert_same(array(500000, 100), pg_base_move_settings_amounts('group', $rules));
	pg_assert_same('{"match":"all","conditions":[{"key":"order_total","op":"gte","value":12000},{"key":"order_count","op":"gte","value":500000},{"match":"any","conditions":[{"key":"order_total","op":"lte","value":2}]},{"key":"city","op":"eq","value":"İzmir"}]}',
		base_move_settings_test_values('contact_groups', 'rules', $rules, array(500000, 100))['set']['rules']);

	// A condition added since is of the new base, the others still old.
	$since = base_move_settings_test_values('contact_groups', 'rules', str_replace('"value":100}', '"value":900}', $rules), array(500000, 100));
	pg_assert_contains('"value":12000}', $since['set']['rules']);
	pg_assert_contains('"op":"lte","value":900}', $since['set']['rules']);
	pg_assert_same(true, $since['kept']);
}

function test_base_move_settings_scheduled_rules()
{
	$rules = '[{"type":"at","time":"09:00"},{"type":"metric","metric":"sales_today","op":"gte","value":100000},{"type":"metric","metric":"orders_today","op":"gte","value":50},'
		. '{"type":"record","record":"product","id":3,"field":"price","op":"lt","value":"25000"},{"type":"record","record":"product","id":3,"field":"inventory_quantity","op":"lt","value":"5"}]';
	$set = base_move_settings_test_values('ws_scheduled_actions', 'rules', $rules, array(100000, 25000))['set']['rules'];

	pg_assert_same(array(100000, 25000), pg_base_move_settings_amounts('action', $rules));
	pg_assert_contains('"metric":"sales_today","op":"gte","value":2400}', $set);
	pg_assert_contains('"metric":"orders_today","op":"gte","value":50}', $set);
	pg_assert_contains('"field":"price","op":"lt","value":"600"}', $set, 'kept as text');
	pg_assert_contains('"field":"inventory_quantity","op":"lt","value":"5"}', $set);
}

// Goals are whole units; an empty object of the layout stays an object.
function test_base_move_settings_goals()
{
	$layout = '{"cards":{},"goals":[{"name":"Ciro","metric":"revenue","target":100000,"span":"month"},{"name":"Orders","metric":"orders","target":100000,"span":"month"},{"name":"Avg","metric":"aov","target":10,"span":"day"}],"zoom":1.0}';
	pg_assert_same('{"cards":{},"goals":[{"name":"Ciro","metric":"revenue","target":2400,"span":"month"},{"name":"Orders","metric":"orders","target":100000,"span":"month"},{"name":"Avg","metric":"aov","target":1,"span":"day"}],"zoom":1.0}',
		base_move_settings_test_values('dashboard_layout', 'layout', $layout, array(100000, 10))['set']['layout']);
	pg_assert_same(PG_BASE_MOVE_GOAL_MAX, pg_base_move_settings_amount('goals', 900000000000, array('rate' => '41', 'new' => 'TRY')), 'a higher one would be dropped by the card');
}

// A template without a currency is marked with the old one, its prices stay.
function test_base_move_settings_quote_template()
{
	$text = '{"lines":[{"price":"100.00"}]}';
	pg_assert_same('{"lines":[{"price":"100.00"}],"currency":"TRY"}', base_move_settings_test_values('erp_quote_templates', 'form_data', $text, md5($text))['set']['form_data']);
	pg_assert_same(array(), base_move_settings_test_values('erp_quote_templates', 'form_data', $text, md5('another'))['set'], 'saved since');
	pg_assert_same(null, pg_base_move_settings_quote('{"lines":[],"currency":"USD"}', 'TRY'));
	pg_assert_same(null, pg_base_move_settings_quote('broken', 'TRY'));

	$keep = pg_base_move_settings_tables()['erp_quote_templates']['keep'];
	pg_assert_same(array('form_data' => md5($text)), $keep(array('form_data' => $text)));
	pg_assert_same(null, $keep(array('form_data' => '{"currency":"USD"}')), 'not in the copy');
}

// The copy holds the amounts of a text, and nothing of a row without one.
function test_base_move_settings_copy_keeps_amounts()
{
	$keep = pg_base_move_settings_tables()['dashboard_layout']['keep'];

	pg_assert_same(array('layout' => array(5000)), $keep(array('layout' => '{"goals":[{"metric":"revenue","target":5000}]}')));
	pg_assert_same(null, $keep(array('layout' => '{"goals":[]}')));
	pg_assert_same(null, $keep(array('layout' => null)));
}

function test_base_move_settings_too_long_stays()
{
	$layout = '{"goals":[{"metric":"revenue","target":5000}],"note":"' . str_repeat('x', 20000) . '"}';
	$values = base_move_settings_test_values('dashboard_layout', 'layout', $layout, array(5000));

	pg_assert_same(array(), $values['set']);
	pg_assert_same(true, $values['broken']);
}

function test_base_move_settings_fits()
{
	$move = array('rate' => '41.375', 'new' => 'TRY', 'old' => 'USD');

	pg_assert_true(pg_base_move_settings_fits('custom_form_pages', array('payment' => '{"amount_max":10000}'), $move));
	pg_assert_false(pg_base_move_settings_fits('custom_form_pages', array('payment' => '{"amount_max":100000000}'), $move));
	pg_assert_same('referral_reward', pg_base_move_settings_own_too_large(array('config' => array(), 'texts' => array('referral_reward' => '200000000')), $move));
	pg_assert_same('', pg_base_move_settings_own_too_large(array('config' => array('erp_auto_invoice_min_total' => '10000'), 'texts' => array('credit_points_per_unit' => '10')), $move));
}

// The config row and config_text: one write each, none for a value saved
// since, and nothing the second time.
function test_base_move_settings_own_writes()
{
	$copy = array(
		'config' => array('erp_auto_invoice_min_total' => '100000', 'erp_notify_collection_min' => '50000', 'erp_efatura_web_threshold' => '0', 'merchant_shipping_rate' => '-1'),
		'texts' => array('contact_group_minimum_order' => '{"3":100000,"9":2500}', 'referral_reward' => '5000', 'credit_points_per_unit' => '10'),
	);
	$now = $copy;
	$now['config']['erp_notify_collection_min'] = '1500';
	$now['texts']['contact_group_minimum_order'] = '{"3":100000,"9":70}';

	$built = pg_base_move_settings_own_writes($now, $copy, base_move_settings_test_move());

	pg_assert_same(array('table' => 'config', 'key' => '', 'ids' => array(0), 'was' => array('erp_auto_invoice_min_total' => 100000), 'set' => array('erp_auto_invoice_min_total' => 2400)), $built['writes'][0]);
	pg_assert_same(array('value' => '{"3":2400,"9":70}'), $built['writes'][1]['set']);
	pg_assert_same(array('name' => 'contact_group_minimum_order'), $built['writes'][1]['where']);
	pg_assert_same(array('value' => '120'), $built['writes'][2]['set']);
	pg_assert_same(array('value' => '416.6667'), $built['writes'][3]['set']);
	pg_assert_same(2, $built['counts']['kept']);

	$after = $now;
	$after['config']['erp_auto_invoice_min_total'] = '2400';
	$after['texts'] = array('contact_group_minimum_order' => '{"3":2400,"9":70}', 'referral_reward' => '120', 'credit_points_per_unit' => '416.6667');
	pg_assert_same(array(), pg_base_move_settings_own_writes($after, $copy, base_move_settings_test_move())['writes']);
}

// A row without a numbered key: the one of config, a named one of config_text.
function test_base_move_write_without_a_key()
{
	$write = array('table' => 'config', 'key' => '', 'ids' => array(0), 'was' => array('a_min' => 5), 'set' => array('a_min' => 4));
	pg_assert_same(array("UPDATE `config` SET `a_min` = ? WHERE `a_min` = ?", array('4', '5')), pg_base_move_write_query($write));

	list($sql, $params) = pg_base_move_missed_query(array('table' => 'config_text', 'where' => array('name' => 'x')) + $write);
	pg_assert_same("SELECT 0 FROM `config_text` WHERE `name` = ? AND NOT (`a_min` = ?)", trim(preg_replace('/\s+/', ' ', $sql)));
	pg_assert_same(array('x', '4'), $params);
}

function test_minimum_order_moved()
{
	pg_assert_same(array(3 => 2400, 9 => 70, 11 => 5), pg_minimum_order_moved(array(3 => 100000, 9 => 70, 11 => 5), array(3 => 100000, 9 => 2500), '0.024', 'EUR'));
}

// A visit whose total grew since the opening: only the old share is converted.
function test_base_move_sums_total()
{
	$move = base_move_settings_test_move();

	pg_assert_same(2400, pg_base_move_sums_total('visitors', 100000, 100000, $move));
	pg_assert_same(2400 + 5000, pg_base_move_sums_total('visitors', 105000, 100000, $move));
	pg_assert_same(2147483647, pg_base_move_sums_total('visitors', 2000000000, 2000000000, array('rate' => '41', 'new' => 'TRY')), 'a statistic does not stop the move');

	$writes = pg_base_move_sums_writes('visitors', array(array('id' => '4', 'order_total' => '100000'), array('id' => '9', 'order_total' => '100000'), array('id' => '12', 'order_total' => '0')), $move);
	pg_assert_same(array(array('table' => 'visitors', 'ids' => array(4, 9), 'was' => array('order_total' => 100000), 'set' => array('order_total' => 2400))), $writes);
}

// The list has the same names before and after, and leaves out what is not there.
function test_base_move_told()
{
	$done = array(
		'balances' => array('cards' => 2, 'credit' => 0),
		'settings' => array('erp_accounts' => 4, 'referral_reward' => 1, 'referral_smallest' => 1, 'kept' => 3),
		'sums' => array('visitors' => 8, 'flows' => 3, 'marketplaces' => 0),
	);
	$groups = pg_base_move_told_groups($done);

	pg_assert_same(array('balances', 'settings', 'sums'), array_keys($groups));
	pg_assert_same(array(lang('Credit limits') => 4, lang('Referral programme') => 2), $groups['settings']);
	pg_assert_same('A 2, B', pg_base_move_told_line(array('A' => 2, 'B' => null)));
	pg_assert_same('0', pg_base_move_told_line(array()));

	$hand = pg_base_move_by_hand($done['sums']);
	pg_assert_same(array(lang('Price endings'), lang('Flows'), lang('Texts')), array_column($hand, 'name'), 'no marketplace account');
	pg_assert_same(3, $hand[1]['count']);
}

function test_base_move_notice()
{
	$move = base_move_settings_test_move();
	$move['done'] = array('balances' => array('cards' => 2), 'sums' => array('flows' => 3));
	$move['finished'] = 2000;

	$notice = pg_base_move_notice('TRY EUR', '1000', $move);
	pg_assert_contains(h(lang('Gift cards')) . ' 2', $notice['details']);
	pg_assert_contains(h(lang('Flows')) . ' 3', $notice['brief']);
	pg_assert_contains(h(lang('Gift cards')) . ' 2', $notice['brief'], 'the bell shows the counts too');
	pg_assert_same('', pg_base_move_notice('USD TRY', '500', $move)['details'], 'an earlier move');
	pg_assert_contains('&lt;b&gt;', pg_base_move_notice('<b> EUR', '500', $move)['title']);
}

// Of two days the later one counts; the new base's own row wins its day.
function test_currency_rate_later()
{
	$own = array('rate' => 2.0, 'rate_date' => '2026-01-05', 'source' => 'a');
	$old = array('rate' => 3.0, 'rate_date' => '2026-01-05', 'source' => 'b');

	pg_assert_same($own, pg_currency_rate_later($own, $old));
	pg_assert_same($own, pg_currency_rate_later($own, false));
	pg_assert_same($old, pg_currency_rate_later(false, $old));
	pg_assert_same('b', pg_currency_rate_later($own, array('rate_date' => '2026-01-06') + $old)['source']);
	pg_assert_same(false, pg_currency_rate_later(false, false));
}
