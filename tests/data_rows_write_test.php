<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for data_rows.php's write side (includes/fn/data_site.php): which
 * columns a site page writes, the values the server sets, the rules' checks
 * and limits, the row an update or a delete reaches, the token an elapsed
 * value spends, and the events a row written from the site starts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function data_rows_write_test_columns()
{
	return array(
		'1' => array('id' => 1, 'name' => 'Name', 'type' => 'text', 'options' => array()),
		'2' => array('id' => 2, 'name' => 'Score', 'type' => 'number', 'options' => array()),
		'3' => array('id' => 3, 'name' => 'Played on', 'type' => 'date', 'options' => array()),
		'4' => array('id' => 4, 'name' => 'Owner', 'type' => 'person', 'options' => array()),
		'5' => array('id' => 5, 'name' => 'Seconds', 'type' => 'number', 'options' => array()),
		'6' => array('id' => 6, 'name' => 'Total', 'type' => 'formula', 'options' => array()),
		'7' => array('id' => 7, 'name' => 'Source', 'type' => 'text', 'options' => array()),
	);
}

function data_rows_write_test_rules()
{
	return pg_data_site_rules_read(json_encode(array(
		'columns' => array(1, 2),
		'write' => array(1, 2, 4, 6, 99),
		'fixed' => array('3' => 'now', '5' => 'elapsed', '7' => 'site'),
		'checks' => array('1' => array('max_length' => 5, 'pattern' => '^[A-Za-z ]+$'), '2' => array('min' => 0, 'max' => 100, 'one_of' => array(10, 20, 50))),
		'limits' => array('rows' => 40, 'rows_per_member' => 3, 'adds_per_day' => 2),
	)));
}

function test_data_rows_writes_count_on_the_write_limit()
{
	pg_assert_same('write', pg_data_rows_kind('add'));
	pg_assert_same('write', pg_data_rows_kind('update'));
	pg_assert_same('write', pg_data_rows_kind('delete'));
	pg_assert_same('', pg_data_rows_kind('remove'));
}

function test_data_rows_only_the_rules_plain_write_columns_are_written()
{
	$writable = pg_data_rows_write_columns(data_rows_write_test_columns(), data_rows_write_test_rules());

	pg_assert_same(array('1', '2'), array_map('strval', array_keys($writable)), 'a person, a formula and a column the table lacks stay closed');
	pg_assert_same(array(), pg_data_rows_write_columns(data_rows_write_test_columns(), pg_data_site_rules_read(null)), 'closed until opened');
}

function test_data_rows_a_cell_of_a_closed_column_is_refused_naming_it()
{
	$writable = pg_data_rows_write_columns(data_rows_write_test_columns(), data_rows_write_test_rules());

	pg_assert_same(array('1' => 'Ann', '2' => 20), pg_data_rows_cells_given(array('cells' => array('1' => 'Ann', '2' => 20)), $writable)['cells']);

	foreach (array('a person' => 4, 'a read-only column' => 3, 'a fixed column' => 5, 'a missing column' => 99) as $what => $id) {
		$given = pg_data_rows_cells_given(array('cells' => array('1' => 'Ann', (string) $id => 'x')), $writable);
		pg_assert_same('invalid', $given['error'] ?? '', $what);
		pg_assert_same($id, $given['column'] ?? 0, $what);
	}

	foreach (array('no cells' => array(), 'a list' => array('cells' => 'Ann'), 'an id that is not whole' => array('cells' => array('1.0' => 'Ann'))) as $what => $request) {
		pg_assert_same('invalid', pg_data_rows_cells_given($request, $writable)['error'] ?? '', $what);
	}
}

function test_data_rows_the_server_sets_the_fixed_values()
{
	$now = mktime(14, 30, 0, 3, 9, 2027);
	$fixed = pg_data_rows_fixed_cells(data_rows_write_test_rules(), data_rows_write_test_columns(), $now - 95, $now);

	pg_assert_same(date('Y-m-d', $now), $fixed['3'], 'now on a date');
	pg_assert_same(95, $fixed['5'], 'elapsed since the token was issued');
	pg_assert_same('site', $fixed['7'], 'a constant');
	pg_assert_true(pg_data_rows_fixed_elapsed(data_rows_write_test_rules(), data_rows_write_test_columns()));
	pg_assert_false(pg_data_rows_fixed_elapsed(pg_data_site_rules_read('{"fixed":{"7":"site"}}'), data_rows_write_test_columns()));

	$timed = data_rows_write_test_columns();
	$timed['3']['options'] = array('time' => true);
	pg_assert_same(date('Y-m-d H:i', $now), pg_data_rows_fixed_cells(data_rows_write_test_rules(), $timed, $now, $now)['3'], 'a date that keeps a time');
}

function test_data_rows_a_fixed_value_its_column_can_no_longer_hold_is_not_set()
{
	$now = mktime(14, 30, 0, 3, 9, 2027);
	$columns = data_rows_write_test_columns();
	// Fixed while the columns were of another kind: a word on what is now
	// a number, the moment on what is now text, the seconds on text.
	$rules = pg_data_site_rules_read(json_encode(array('fixed' => array('2' => 'abc', '1' => 'now', '7' => 'elapsed', '3' => 'now'))));
	$fixed = pg_data_rows_fixed_cells($rules, $columns, $now - 5, $now);

	pg_assert_same(array('3'), array_map('strval', array_keys($fixed)), 'only the rule the tab still shows is set');
	pg_assert_false(pg_data_rows_fixed_elapsed($rules, $columns), 'the seconds on a text column spend no token');
	pg_assert_same(array(2, 1, 7), pg_data_site_fixed_kept($rules['fixed'], $columns)['stale'], 'the dropped rules of columns the table has');
	pg_assert_same(array(), pg_data_site_fixed_kept(array('99' => 'x'), $columns)['stale'], 'a deleted column is not named');
}

function test_data_rows_the_rules_checks_refuse_a_value_naming_its_column()
{
	$rules = data_rows_write_test_rules();
	$columns = data_rows_write_test_columns();

	pg_assert_same(null, pg_data_rows_checks_refusal($rules, $columns, array('1' => 'Ann', '2' => 50)));
	pg_assert_same(null, pg_data_rows_checks_refusal($rules, $columns, array('1' => null)), 'an emptied cell passes');

	$cases = array(
		'too long' => array(array('1' => 'Annabel'), 1),
		'not the pattern' => array(array('1' => 'A<b>'), 1),
		'below min' => array(array('2' => -10), 2),
		'above max' => array(array('2' => 101), 2),
		'not one of' => array(array('2' => 30), 2),
	);

	foreach ($cases as $what => $case) {
		$refusal = pg_data_rows_checks_refusal($rules, $columns, $case[0]);
		pg_assert_same($case[1], $refusal['column'] ?? 0, $what);
		pg_assert_true(($refusal['message'] ?? '') !== '', $what);
	}

	pg_assert_same(null, pg_data_rows_checks_refusal(pg_data_site_rules_read('{"checks":{"1":{"max_length":3}}}'), $columns, array('1' => 'Ağç')), 'a length in characters');
}

function test_data_rows_the_limits_by_member_and_table()
{
	$limits = data_rows_write_test_rules()['limits'];

	pg_assert_same('', pg_data_rows_limits_refusal($limits, 7, array('rows' => 39, 'member_rows' => 2, 'member_day' => 1)));
	pg_assert_true(pg_data_rows_limits_refusal($limits, 7, array('rows' => 40, 'member_rows' => 0, 'member_day' => 0)) !== '', 'the rules lower the table ceiling');
	pg_assert_true(pg_data_rows_limits_refusal($limits, 7, array('rows' => 1, 'member_rows' => 3, 'member_day' => 0)) !== '', 'rows per member');
	pg_assert_true(pg_data_rows_limits_refusal($limits, 7, array('rows' => 1, 'member_rows' => 0, 'member_day' => 2)) !== '', 'adds per day');
	pg_assert_same('', pg_data_rows_limits_refusal($limits, 0, array('rows' => 1, 'member_rows' => 9, 'member_day' => 9)), 'a visitor not signed in is limited by address and the table');
	pg_assert_same('', pg_data_rows_limits_refusal(array(), 7, array('rows' => 4999, 'member_rows' => 900, 'member_day' => 900)), '0 or missing: no limit');
	pg_assert_true(pg_data_rows_limits_refusal(array(), 0, array('rows' => 5000, 'member_rows' => 0, 'member_day' => 0)) !== '', 'never past the 5,000 rows');
}

function test_data_rows_an_elapsed_value_needs_a_token_of_the_day()
{
	$day = 86400 * 20000;

	pg_assert_true(pg_data_rows_elapsed_fits($day + 10, $day + 600));
	pg_assert_false(pg_data_rows_elapsed_fits($day - 10, $day + 600), 'issued before the bucket it would be spent in');
	pg_assert_same(86400, waf_rate_long_scopes()[PG_DATA_ROWS_SPENT_SCOPE] ?? 0, 'the spent token is kept as long as its bucket');
}

function test_data_rows_update_and_delete_reach_only_the_scope()
{
	$table = array('id' => '4', 'site_view' => '0', 'site_add' => '0', 'site_update' => '2', 'site_delete' => '1', 'site_rules' => null);
	$row = array('id' => '101', 'table_id' => '4', 'created_by' => '7', 'revision' => '3');

	pg_assert_same('own', pg_data_site_row_scope($table, 'update', 7, array()));
	pg_assert_true(pg_data_rows_row_reached($row, 4, 'own', 7));
	pg_assert_false(pg_data_rows_row_reached($row, 4, 'own', 8), 'another member\'s row');
	pg_assert_false(pg_data_rows_row_reached($row, 5, 'all', 7), 'a row of another table');
	pg_assert_false(pg_data_rows_row_reached(null, 4, 'all', 7), 'no row');
	pg_assert_true(pg_data_rows_row_reached($row, 4, 'all', 9), 'named people reach every row');
	pg_assert_false(pg_data_rows_row_reached($row, 4, '', 7));

	pg_assert_same(101, pg_data_rows_row_id(array('id' => 101)));
	pg_assert_same(0, pg_data_rows_row_id(array('id' => '1e2')));
	pg_assert_same(0, pg_data_rows_row_id(array()));
}

function test_data_rows_write_refusals_carry_their_status()
{
	pg_assert_same(404, pg_data_rows_refused('not_found')['status']);
	pg_assert_same(409, pg_data_rows_refused('changed_meanwhile')['status']);
	pg_assert_same(409, pg_data_rows_refused('limit')['status']);
	pg_assert_same(422, pg_data_rows_refused('captcha')['status']);
	pg_assert_same(422, pg_data_rows_refused('invalid', '', 2)['status']);
}

function test_data_rows_a_store_error_names_its_column()
{
	$refusal = pg_data_rows_store_refusal(array('ok' => false, 'error' => 'cells_invalid', 'status' => 422, 'errors' => array('2' => 'not_number')));
	pg_assert_same('invalid', $refusal['body']['error']);
	pg_assert_same(2, $refusal['body']['column']);

	$refusal = pg_data_rows_store_refusal(array('ok' => false, 'error' => 'cells_invalid', 'status' => 422, 'errors' => array('1' => 'duplicate_key')));
	pg_assert_same(1, $refusal['body']['column']);

	$changed = pg_data_rows_store_refusal(array('ok' => false, 'error' => 'changed_meanwhile', 'status' => 409, 'revision' => 5));
	pg_assert_same('changed_meanwhile', $changed['body']['error']);
	pg_assert_same(5, $changed['body']['revision']);

	pg_assert_same('limit', pg_data_rows_store_refusal(array('ok' => false, 'error' => 'too_many_rows', 'status' => 409))['body']['error']);
	pg_assert_same('not_found', pg_data_rows_store_refusal(array('ok' => false, 'error' => 'not_found', 'status' => 404))['body']['error']);
	pg_assert_same('invalid', pg_data_rows_store_refusal(array('ok' => false, 'error' => 'revision_missing', 'status' => 422))['body']['error']);
}

function test_data_rows_a_site_write_starts_only_the_events_the_rules_open()
{
	pg_assert_true(ws_wtable_row_events_on(null, 'flows'), 'a team write announces as before');
	pg_assert_false(ws_wtable_row_events_on(array(), 'flows'), 'events start off');
	pg_assert_false(ws_wtable_row_events_on(array(), 'notifications'));
	pg_assert_true(ws_wtable_row_events_on(array('webhooks'), 'webhooks'));
	pg_assert_false(ws_wtable_row_events_on(array('webhooks'), 'flows'));
	pg_assert_same(array(), pg_data_site_rules_read(null)['events']);
}

function test_data_rows_the_team_checks_keep_their_access_test()
{
	$table = array('id' => 4, 'user_id' => 2, 'row_count' => 0);
	$visitor = array('id' => 7, 'member' => false);

	pg_assert_same('not_found', ws_wtable_row_create_check($visitor, $table, array('cells' => array()))['error']);
	pg_assert_same('not_found', ws_wtable_row_update_check($visitor, $table, array('id' => 1, 'revision' => 1), array('revision' => 1, 'cells' => array('1' => 'a')))['error']);
	pg_assert_same('not_found', ws_wtable_row_delete_check($visitor, $table, array('id' => 1, 'revision' => 1))['error']);

	pg_assert_same('changed_meanwhile', ws_wtable_row_delete_revision_check(array('id' => 1, 'revision' => 4), array('revision' => 3))['error']);
	pg_assert_true(ws_wtable_row_delete_revision_check(array('id' => 1, 'revision' => 4), array())['ok'], 'a revision is optional on a delete');
}

function test_data_rows_the_site_write_goes_through_the_shared_checks()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php');

	foreach (array('ws_wtable_row_create_cells_check(', 'ws_wtable_row_update_cells_check(', 'ws_wtable_row_delete_revision_check(',
		'ws_wtable_row_create_store(', 'ws_wtable_row_update_store(', 'ws_wtable_row_delete_store(', 'pg_data_site_row_scope(') as $call) {
		pg_assert_true(strpos($source, $call) !== false, $call);
	}

	foreach (array('ws_wtable_row_create(', 'ws_wtable_row_update(', 'ws_wtable_row_delete(', 'ws_wtable_cell_check(') as $call) {
		pg_assert_false(strpos($source, $call) !== false, 'not ' . $call);
	}
}

function test_data_rows_one_of_on_a_list_checks_each_item()
{
	$columns = array('8' => array('id' => 8, 'name' => 'Tags', 'type' => 'list', 'options' => array()));
	$rules = pg_data_site_rules_read('{"write":[8],"checks":{"8":{"one_of":["red","green",3]}}}');

	pg_assert_same(null, pg_data_rows_checks_refusal($rules, $columns, array('8' => array('red', 'green'))), 'every item one of the choices');
	pg_assert_same(null, pg_data_rows_checks_refusal($rules, $columns, array('8' => array(3))), 'a number item compared as text');
	pg_assert_same(null, pg_data_rows_checks_refusal($rules, $columns, array('8' => array())), 'an emptied list passes');
	pg_assert_same(8, pg_data_rows_checks_refusal($rules, $columns, array('8' => array('red', 'blue')))['column'] ?? 0, 'one item outside the choices');
	pg_assert_same(8, pg_data_rows_checks_refusal($rules, $columns, array('8' => array(array('red'))))['column'] ?? 0, 'an item that is not a value');
}

function test_data_rows_an_add_under_a_limit_is_counted_under_the_table_lock()
{
	pg_assert_true(pg_data_rows_write_locked('add', array('rows_per_member' => 1), false), 'rows per member');
	pg_assert_true(pg_data_rows_write_locked('add', array('adds_per_day' => 2), false), 'adds per day');
	pg_assert_true(pg_data_rows_write_locked('add', array('rows' => 40), false), 'the rules\' rows');
	pg_assert_false(pg_data_rows_write_locked('add', array('rows' => 0), false), '0 is no limit');
	pg_assert_false(pg_data_rows_write_locked('add', array(), false), 'no limit, no key');
	pg_assert_true(pg_data_rows_write_locked('update', array(), true), 'a key locks every write');
	pg_assert_false(pg_data_rows_write_locked('update', array('rows_per_member' => 1), false), 'an update adds no row');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php');
	pg_assert_true(strpos($source, "SELECT row_count FROM ws_wtables") !== false, 'the table\'s rows are read again under the lock');
}

function test_data_rows_a_delete_keeps_the_row_when_its_bin_copy_fails()
{
	pg_assert_true(ws_wtable_row_bin_copy_failed(true, array('id' => 5), 0), 'the bin is there and took no copy');
	pg_assert_false(ws_wtable_row_bin_copy_failed(true, array('id' => 5), 12), 'copied');
	pg_assert_false(ws_wtable_row_bin_copy_failed(false, array('id' => 5), 0), 'no bin before its step: a delete is final');
	pg_assert_false(ws_wtable_row_bin_copy_failed(true, null, 0), 'no row left to copy: the delete finds nothing');
}

// The endpoint with the table's captcha on: start tells a visitor not signed
// in which provider to draw, an add of theirs is checked, a member's is not.
function test_data_rows_captcha_on_start_and_add()
{
	$rules = array('captcha' => true);
	$active = array('provider' => 'turnstile', 'site_key' => '0x4AAA', 'secret' => 's');

	pg_assert_same(array('provider' => 'turnstile', 'site_key' => '0x4AAA', 'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js'),
		pg_data_rows_captcha_out($rules, true, 0, $active), 'a visitor who may add is told the provider, its site key and script');
	pg_assert_same(null, pg_data_rows_captcha_out($rules, true, 7, $active), 'a member is not asked');
	pg_assert_same(null, pg_data_rows_captcha_out($rules, false, 0, $active), 'nothing when the visitor may not add');
	pg_assert_same(null, pg_data_rows_captcha_out(array('captcha' => false), true, 0, $active), 'nothing with the switch off');
	pg_assert_same(null, pg_data_rows_captcha_out($rules, true, 0, null), 'nothing without a provider');
	pg_assert_same(null, pg_data_rows_captcha_out($rules, true, 0, array('provider' => 'other', 'site_key' => 'k')), 'nothing for an unknown provider');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php');
	pg_assert_contains("if (!empty(\$rules['captcha']) && ((int) \$user_id <= 0) && !pg_data_rows_captcha_passes(", $source, 'an add of a visitor not signed in is checked');
	pg_assert_contains("\$body['captcha'] = \$captcha;", $source, 'start carries it');
}
