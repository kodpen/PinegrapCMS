<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A currency's rate saved again on purpose with the same figure is today's
 * rate in the dated history, which an e-document reads; a save of another
 * field leaves the day as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/list_table_js_test.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/list_table.php';
require_once PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php';

/**
 * A dollar shop's lira, kept by hand at 40 since 1 December, saved.
 *
 * @param array $saves each array(values, kept)
 * @param array $over  over before and history
 * @return array stored, requeued, feeds
 */
function pg_test_currency_rate_today_run(array $saves, array $over = array())
{
	$run = $over + array(
		'before'  => array('code' => 'TRY', 'exchange_rate' => '40.00000000', 'base' => '0', 'keep_rate' => '1'),
		'history' => array('rate' => 0.025, 'rate_date' => '2026-12-01', 'source' => 'store'),
	);

	foreach ($saves as $save) {
		$run['saves'][] = array('values' => $save[0], 'kept' => $save[1]);
	}

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/currency_rate_today_run.php') . ' ' . escapeshellarg(json_encode($run)) . ' 2>&1', $said);
	$result = json_decode(implode("\n", $said), true);
	pg_assert_true(is_array($result), implode("\n", $said));

	return (array) $result;
}

function test_currency_rate_today_same_figure_is_recorded_once_a_day()
{
	$today = array('rate_today' => 1);
	$row = array('today', 'USD', 'TRY', 'store');

	$result = pg_test_currency_rate_today_run(array(array($today, array('base')), array($today, array('base'))));
	pg_assert_same(array($row), $result['stored'], 'one row, the second save finds it');
	pg_assert_same(array(0, 0), array($result['requeued'], $result['feeds']), 'the rate did not move: no price is worked out again');

	$plain = array('before' => array('code' => 'TRY', 'exchange_rate' => '40.00000000', 'base' => '0', 'keep_rate' => '0'), 'history' => array('rate' => 0.025, 'rate_date' => '2026-12-01', 'source' => 'frankfurter'));
	pg_assert_same(array($row), pg_test_currency_rate_today_run(array(array($today, array())), $plain)['stored'], 'a currency without the switch too');

	$moved = pg_test_currency_rate_today_run(array(array($today + array('exchange_rate' => '41.00000000'), array())));
	pg_assert_same(array($row), $moved['stored'], 'another figure: one row as before');
	pg_assert_same(array(1, 1), array($moved['requeued'], $moved['feeds']), 'and the prices follow it');
}

function test_currency_rate_today_is_left_by_every_other_save()
{
	pg_assert_same(array(), pg_test_currency_rate_today_run(array(array(array('name' => 'Turkish lira'), array())))['stored'], 'the name from the list, every column posted');
	pg_assert_same(array(), pg_test_currency_rate_today_run(array(array(array('symbol' => 'TL', 'rate_today' => 0), array('exchange_rate', 'base'))))['stored'], 'the symbol from Edit Currency');
	pg_assert_same(array(), pg_test_currency_rate_today_run(array(array(array('keep_rate' => 1), array('exchange_rate', 'base'))))['stored'], 'the switch, already on');
	pg_assert_same(array(), pg_test_currency_rate_today_run(array(array(array('rate_today' => 1, 'base' => 1, 'exchange_rate' => '1'), array('base'))),
		array('before' => array('code' => 'USD', 'exchange_rate' => '1.00000000', 'base' => '1', 'keep_rate' => '0'), 'history' => null))['stored'], 'the base has no rate to record');
}

// The list's quick edit names the rate as today's only where the rate is the
// field, and its script sends a rate written again.
function test_currency_rate_today_from_the_list()
{
	$row = array('id' => 4, 'name' => 'Lira', 'base' => '0', 'code' => 'TRY', 'symbol' => '', 'exchange_rate' => '40.00000000', 'keep_rate' => '1');

	pg_assert_same(1, pg_currency_quick_change($row, 'exchange_rate', '40')['values']['rate_today'] ?? 0);
	pg_assert_false(isset(pg_currency_quick_change($row, 'name', 'Turkish lira')['values']['rate_today']), 'a name says nothing of the rate');

	$table = html_entity_decode(pg_list_edit_table('view_currencies.php', pg_currency_edit_columns()), ENT_QUOTES);
	pg_assert_same(1, substr_count($table, '"again":true'), 'the rate alone');

	$result = list_table_js_test_node(<<<'JS'
var sent = [];
function save(def, value, typed) {
  var attrs = { 'data-pg-edit': 'f', 'data-pg-edit-id': '4', 'data-pg-edit-value': '40' };
  var d = Object.create(T.Driver.prototype);
  d.fieldNote = d.fieldStored = function () {};
  d.post = function (field, id, posted) { sent.push(posted); return { then: function () {} }; };
  d.quickSave({
    pgQuick: { control: { value: value }, def: def }, pgQuickTyped: typed,
    getAttribute: function (n) { return attrs[n]; }, setAttribute: function () {},
    closest: function () { return { getAttribute: function () { return '4'; } }; }
  });
  var count = sent.length;
  sent = [];
  return count;
}
console.log(JSON.stringify([
  save({ type: 'decimal', again: true }, '40', true),
  save({ type: 'decimal', again: true }, '40', false),
  save({ type: 'decimal' }, '40', true),
  save({ type: 'decimal' }, '41', true)
]));
JS
	);

	if ($result !== null) {
		pg_assert_same(array(1, 0, 0, 1), $result, 'written again: sent; passed with Enter: not; another column\'s same value: not');
	}
}
