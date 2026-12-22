<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Data table's site access (includes/fn/data_site.php): who may
 * view, add, update and delete at each level, the rows an update or a delete
 * reaches, the check of the stored rules and levels, and the 2026.11.0 step
 * that adds the five columns and the named people's table.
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

function data_site_test_table($levels = array())
{
	return array_merge(array(
		'id' => '4',
		'site_view' => '0',
		'site_add' => '0',
		'site_update' => '0',
		'site_delete' => '0',
		'site_rules' => null,
	), $levels);
}

function data_site_test_columns()
{
	return array(
		1 => 'text', 2 => 'number', 3 => 'money', 4 => 'date', 5 => 'status', 6 => 'checkbox', 7 => 'list',
		8 => 'formula', 9 => 'person', 10 => 'row', 11 => 'link', 12 => 'lookup', 13 => 'rollup',
	);
}

function test_data_site_a_table_starts_closed_for_every_action()
{
	$table = data_site_test_table();

	foreach (array('view', 'add', 'update', 'delete') as $action) {
		pg_assert_same(false, pg_data_site_may($table, $action, 7, array(7)), $action . ': nobody, even a named person');
		pg_assert_same(false, pg_data_site_may($table, $action, 0, array()), $action . ': nobody, signed out');
	}

	pg_assert_same(false, pg_data_site_may(array('id' => 4), 'view', 7, array()), 'a row read before the step has no columns');
}

function test_data_site_named_people_are_the_only_ones_at_level_1()
{
	foreach (array('view', 'add', 'update', 'delete') as $action) {
		$table = data_site_test_table(array('site_' . $action => '1'));

		pg_assert_same(true, pg_data_site_may($table, $action, 7, array(3, 7)), $action . ': named');
		pg_assert_same(true, pg_data_site_may($table, $action, 7, array('7')), $action . ': named, ids as read from the database');
		pg_assert_same(false, pg_data_site_may($table, $action, 8, array(3, 7)), $action . ': a member not named');
		pg_assert_same(false, pg_data_site_may($table, $action, 0, array(0)), $action . ': signed out is never named');
	}
}

function test_data_site_every_signed_in_member_at_level_2()
{
	foreach (array('view', 'add', 'update', 'delete') as $action) {
		$table = data_site_test_table(array('site_' . $action => 2));

		pg_assert_same(true, pg_data_site_may($table, $action, 8, array()), $action . ': any member');
		pg_assert_same(false, pg_data_site_may($table, $action, 0, array()), $action . ': signed out');
		pg_assert_same(false, pg_data_site_may($table, $action, -3, array()), $action . ': not an account');
	}
}

function test_data_site_everyone_at_level_3_only_for_view_and_add()
{
	foreach (array('view', 'add') as $action) {
		$table = data_site_test_table(array('site_' . $action => 3));

		pg_assert_same(true, pg_data_site_may($table, $action, 0, array()), $action . ': signed out');
		pg_assert_same(true, pg_data_site_may($table, $action, 8, array()), $action . ': a member');
	}

	foreach (array('update', 'delete') as $action) {
		$table = data_site_test_table(array('site_' . $action => 3));

		pg_assert_same(false, pg_data_site_may($table, $action, 0, array()), $action . ': level 3 is refused, signed out');
		pg_assert_same(false, pg_data_site_may($table, $action, 8, array(8)), $action . ': level 3 is refused, even named');
	}
}

function test_data_site_an_unknown_action_or_level_is_no()
{
	pg_assert_same(false, pg_data_site_may(data_site_test_table(array('site_view' => 3)), 'export', 8, array(8)), 'an action not among the four');
	pg_assert_same(false, pg_data_site_may(data_site_test_table(array('site_view' => 4)), 'view', 8, array(8)), 'a level above 3');
	pg_assert_same(false, pg_data_site_may('table', 'view', 8, array(8)), 'not a row');
	pg_assert_same(0, pg_data_site_level(data_site_test_table(array('site_delete' => 3)), 'delete'), 'level 3 reads as nobody on delete');
	pg_assert_same(2, pg_data_site_level(data_site_test_table(array('site_update' => '2')), 'update'), 'a member on update');
}

function test_data_site_named_people_reach_every_row_and_members_their_own()
{
	$named = data_site_test_table(array('site_update' => 1, 'site_delete' => 1));
	$members = data_site_test_table(array('site_update' => 2, 'site_delete' => 2));

	foreach (array('update', 'delete') as $action) {
		pg_assert_same('all', pg_data_site_row_scope($named, $action, 7, array(7)), $action . ': named people change every row');
		pg_assert_same('own', pg_data_site_row_scope($members, $action, 7, array()), $action . ': a member changes their own');
		pg_assert_same('', pg_data_site_row_scope($members, $action, 0, array()), $action . ': signed out reaches none');
		pg_assert_same('', pg_data_site_row_scope($named, $action, 8, array(7)), $action . ': not named reaches none');
	}

	pg_assert_same('all', pg_data_site_row_scope(data_site_test_table(array('site_view' => 3)), 'view', 0, array()), 'view reads every row');
	pg_assert_same('all', pg_data_site_row_scope(data_site_test_table(array('site_view' => 2)), 'view', 8, array()), 'a member reads every row');
}

function test_data_site_own_rows_are_those_the_member_added()
{
	pg_assert_same(true, pg_data_site_row_reached('all', array('created_by' => '3'), 7), 'every row');
	pg_assert_same(true, pg_data_site_row_reached('own', array('created_by' => '7'), 7), 'the member added it');
	pg_assert_same(false, pg_data_site_row_reached('own', array('created_by' => '3'), 7), 'another added it');
	pg_assert_same(false, pg_data_site_row_reached('own', array('created_by' => '0'), 0), 'a visitor\'s row is nobody\'s own');
	pg_assert_same(false, pg_data_site_row_reached('own', array(), 7), 'no owner');
	pg_assert_same(false, pg_data_site_row_reached('', array('created_by' => '7'), 7), 'no scope');
}

function test_data_site_levels_check_refuses_everyone_on_update_and_delete()
{
	pg_assert_same(array(), pg_data_site_levels_check(array('view' => 3, 'add' => 3, 'update' => 2, 'delete' => 1)), 'allowed');
	pg_assert_same(array('update'), pg_data_site_levels_check(array('view' => 0, 'add' => 0, 'update' => 3, 'delete' => 0)), 'update everyone');
	pg_assert_same(array('delete'), pg_data_site_levels_check(array('view' => 0, 'add' => 0, 'update' => 0, 'delete' => 3)), 'delete everyone');
	pg_assert_same(array('view', 'add'), pg_data_site_levels_check(array('view' => 5, 'add' => -1, 'update' => 0, 'delete' => 0)), 'out of range');
	pg_assert_same(array('view', 'add', 'update', 'delete'), pg_data_site_levels_check(array()), 'missing levels');
}

function test_data_site_people_are_at_most_200_an_action()
{
	pg_assert_same(200, PG_DATA_SITE_PEOPLE_MAX);
	pg_assert_same(array(), pg_data_site_people_check(array('view' => range(1, 200), 'delete' => array(4))), '200 is allowed');
	pg_assert_same(array('view'), pg_data_site_people_check(array('view' => range(1, 201))), '201 is refused');
	pg_assert_same(array('add'), pg_data_site_people_check(array('add' => array(3, 0))), 'not an account');
	pg_assert_same(array('export'), pg_data_site_people_check(array('export' => array(3))), 'an unknown action');
}

function test_data_site_people_action_numbers()
{
	pg_assert_same(array('view' => 1, 'add' => 2, 'update' => 3, 'delete' => 4), pg_data_site_actions());
}

function test_data_site_empty_rules_are_valid_and_open_nothing()
{
	pg_assert_same(array(), pg_data_site_rules_check(array(), data_site_test_columns()), 'nothing set');

	$rules = pg_data_site_rules_read(null);

	pg_assert_same(array(), $rules['columns'], 'no column read');
	pg_assert_same(array(), $rules['write'], 'no column written');
	pg_assert_same(array(), $rules['events'], 'no flow, webhook or notice');
	pg_assert_same(false, $rules['captcha']);
	pg_assert_same($rules, pg_data_site_rules_read('{broken'), 'unreadable text reads as nothing set');
	pg_assert_same(array(2, 4), pg_data_site_rules_read('{"columns":[2,"4"],"write":[1]}')['columns'], 'ids as ints');
}

function test_data_site_rules_open_only_plain_columns()
{
	$columns = data_site_test_columns();

	pg_assert_same(array(), pg_data_site_rules_check(array('columns' => array(1, 2, 3, 4, 5, 6, 7, 8), 'write' => array(1, 2, 3, 4, 5, 6, 7)), $columns), 'the plain kinds, a formula to read');
	pg_assert_same(array('columns:9', 'columns:10', 'columns:11', 'columns:12', 'columns:13'), pg_data_site_rules_check(array('columns' => array(9, 10, 11, 12, 13)), $columns), 'closed kinds');
	pg_assert_same(array('write:8'), pg_data_site_rules_check(array('write' => array(8)), $columns), 'a formula is not written');
	pg_assert_same(array('columns:99'), pg_data_site_rules_check(array('columns' => array(99)), $columns), 'a column the table lacks');
	pg_assert_same(array('columns'), pg_data_site_rules_check(array('columns' => 'all'), $columns), 'not a list');
}

function test_data_site_rules_fixed_values()
{
	$columns = data_site_test_columns();

	pg_assert_same(array(), pg_data_site_rules_check(array('fixed' => array(1 => 'web', 4 => 'now', 2 => 'elapsed', 6 => true)), $columns), 'a constant, now, elapsed');
	pg_assert_same(array('fixed:1'), pg_data_site_rules_check(array('fixed' => array(1 => 'web'), 'write' => array(1)), $columns), 'a fixed column is not also written');
	pg_assert_same(array('fixed:9'), pg_data_site_rules_check(array('fixed' => array(9 => 3)), $columns), 'a closed kind');
	pg_assert_same(array('fixed:1'), pg_data_site_rules_check(array('fixed' => array(1 => array('a'))), $columns), 'not a constant');
	pg_assert_same(array('fixed:4'), pg_data_site_rules_check(array('fixed' => array(4 => 'elapsed')), $columns), 'elapsed is a number');
	pg_assert_same(array('fixed:2'), pg_data_site_rules_check(array('fixed' => array(2 => 'now')), $columns), 'now is a date');
}

function test_data_site_rules_checks_on_written_columns()
{
	$columns = data_site_test_columns();
	$ok = array('write' => array(1, 2), 'checks' => array(
		1 => array('max_length' => 40, 'pattern' => '^[a-z]+$', 'one_of' => array('a', 'b')),
		2 => array('min' => 0, 'max' => 99.5),
	));

	pg_assert_same(array(), pg_data_site_rules_check($ok, $columns), 'valid checks');
	pg_assert_same(array('checks:3'), pg_data_site_rules_check(array('write' => array(1), 'checks' => array(3 => array('min' => 1))), $columns), 'a column the site does not write');
	pg_assert_same(array('checks:1'), pg_data_site_rules_check(array('write' => array(1), 'checks' => array(1 => array('pattern' => '(['))), $columns), 'a pattern that does not compile');
	pg_assert_same(array('checks:1'), pg_data_site_rules_check(array('write' => array(1), 'checks' => array(1 => array('size' => 3))), $columns), 'an unknown check');
	pg_assert_same(array('checks:2'), pg_data_site_rules_check(array('write' => array(2), 'checks' => array(2 => array('min' => 5, 'max' => 1))), $columns), 'min above max');
	pg_assert_same(array('checks:1'), pg_data_site_rules_check(array('write' => array(1), 'checks' => array(1 => array('max_length' => -1))), $columns), 'a negative length');
	pg_assert_same(array('checks:1'), pg_data_site_rules_check(array('write' => array(1), 'checks' => array(1 => array('one_of' => 'a'))), $columns), 'one_of is a list');
}

function test_data_site_rules_limits_captcha_and_events()
{
	$columns = data_site_test_columns();

	pg_assert_same(array(), pg_data_site_rules_check(array('limits' => array('rows_per_member' => 1, 'adds_per_day' => 50, 'rows' => 5000), 'captcha' => true, 'events' => array('flows', 'webhooks', 'notifications')), $columns), 'allowed');
	pg_assert_same(array('limits'), pg_data_site_rules_check(array('limits' => array('rows' => 5001)), $columns), 'above the table\'s ceiling');
	pg_assert_same(array('limits'), pg_data_site_rules_check(array('limits' => array('adds_per_day' => -1)), $columns), 'negative');
	pg_assert_same(array('limits'), pg_data_site_rules_check(array('limits' => array('per_hour' => 3)), $columns), 'an unknown limit');
	pg_assert_same(array('captcha'), pg_data_site_rules_check(array('captcha' => 'yes'), $columns), 'a switch');
	pg_assert_same(array('events'), pg_data_site_rules_check(array('events' => array('mail')), $columns), 'an unknown event');
	pg_assert_same(array('rules'), pg_data_site_rules_check(array('owner' => 3), $columns), 'an unknown key');
	pg_assert_same(array('rules'), pg_data_site_rules_check('{}', $columns), 'not decoded');
}

function data_site_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function data_site_test_step()
{
	$source = data_site_test_source('includes/migrations/2026.11.0.php');

	if (!preg_match('/^function upgrade_2026_11_0_ws_wtable_site_access\(\) \{\n(.*?)\n\}\n/ms', $source . "\n", $match)) {
		return '';
	}

	return $match[1];
}

function test_data_site_schema_step_is_called_once_under_a_label_of_its_own()
{
	$source = data_site_test_source('includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_ws_wtable_site_access(); // 11.0.331\n"), 'called once from upgrade_to_2026_11_0()');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);

	pg_assert_same(1, count(array_keys($labels[1], '11.0.331', true)), 'no other step carries 11.0.331');
}

function test_data_site_schema_step_adds_the_columns_and_the_table_through_the_helpers()
{
	$step = data_site_test_step();

	pg_assert_true($step !== '', 'the step function is found');

	foreach (array('site_view', 'site_add', 'site_update', 'site_delete') as $column) {
		pg_assert_contains("'" . $column . "'", $step, $column);
	}

	pg_assert_contains('"TINYINT UNSIGNED NOT NULL DEFAULT 0"', $step, 'closed by default');
	pg_assert_contains("'site_rules'   => \"MEDIUMTEXT NULL\",", $step, 'the rules');
	pg_assert_contains("install_add_columns_instant('ws_wtables', \$columns)", $step, 'in place first');
	pg_assert_contains("install_add_column('ws_wtables', \$column, \$definition);", $step, 'one by one where the server cannot');
	pg_assert_contains("install_create_table('ws_wtable_site_people', \"CREATE TABLE ws_wtable_site_people (", $step, 'the table, guarded');
	pg_assert_contains('table_id INT UNSIGNED NOT NULL,', $step);
	pg_assert_contains('action   TINYINT UNSIGNED NOT NULL,', $step);
	pg_assert_contains('user_id  INT UNSIGNED NOT NULL,', $step);
	pg_assert_contains('PRIMARY KEY (table_id, action, user_id),', $step, 'one line a person and action');
	pg_assert_contains('KEY idx_user (user_id)', $step, 'a removed user\'s lines');
	pg_assert_contains(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $step, 'InnoDB, the site character set');
	pg_assert_true(stripos($step, 'ALTER TABLE') === false, 'no ALTER of its own');
	pg_assert_true(strpos($step, 'db(') === false, 'no raw statement, no data moved');
	pg_assert_true(preg_match("/install_note\\('[^']+'\\);\\s*\$/", $step) === 1, 'ends with a note for the operator');
}

function test_data_site_the_table_is_one_of_the_software_tables()
{
	pg_assert_contains("\t\t'ws_wtable_site_people',\n", data_site_test_source('install/index.php'), 'get_tables() lists it');
}

function test_data_site_people_go_with_the_account_and_the_table()
{
	pg_assert_contains('pg_data_site_forget_user($user_id);', data_site_test_source('includes/fn/user_write.php'), 'a deleted account');
	pg_assert_contains("'ws_wtable_site_people'", data_site_test_source('includes/fn/privacy.php'), 'erased with the person');
	pg_assert_contains('pg_data_site_forget_table($id);', data_site_test_source('includes/workspace/wtables.php'), 'a table deleted for good');
	pg_assert_contains("'ws_wtable_site_people' => array(", data_site_test_source('includes/fn/privacy_inventory.php'), 'the inventory');
}

// A level or an id the server would store as another number is refused:
// "0.5" on view passed as nobody but a TINYINT column keeps it as 1.
function test_data_site_checks_take_whole_numbers_only()
{
	pg_assert_same(array('view'), pg_data_site_levels_check(array('view' => '0.5', 'add' => 0, 'update' => 0, 'delete' => 0)), 'a fraction');
	pg_assert_same(array('update'), pg_data_site_levels_check(array('view' => 0, 'add' => 0, 'update' => '2.5', 'delete' => 0)), 'a fraction rounded up to everyone');
	pg_assert_same(array('add'), pg_data_site_levels_check(array('view' => 0, 'add' => '1e0', 'update' => 0, 'delete' => 0)), 'an exponent');
	pg_assert_same(array('delete'), pg_data_site_levels_check(array('view' => 0, 'add' => 0, 'update' => 0, 'delete' => true)), 'a boolean');
	pg_assert_same(array(), pg_data_site_levels_check(array('view' => '3', 'add' => 1, 'update' => '2', 'delete' => 0)), 'digits and ints');
	pg_assert_same(array('view'), pg_data_site_people_check(array('view' => array('7.5'))), 'a fractional id');
	pg_assert_same(array('add'), pg_data_site_people_check(array('add' => array('1e3'))), 'an exponent id');
	pg_assert_same(array(), pg_data_site_people_check(array('add' => array('12', 13))), 'digits and ints');
}

// The visitor's id and the named ids are compared as whole numbers: a
// stored or passed "8abc" or 8.9 is no account.
function test_data_site_may_compares_whole_ids_only()
{
	$named = data_site_test_table(array('site_view' => 1));

	pg_assert_same(false, pg_data_site_may($named, 'view', 8, array('8abc')), 'a named id with trailing text');
	pg_assert_same(false, pg_data_site_may($named, 'view', '8.9', array(8)), 'a fractional visitor id');
	pg_assert_same(false, pg_data_site_may(data_site_test_table(array('site_view' => 2)), 'view', 0.5, array()), 'a fraction is not signed in');
	pg_assert_same(true, pg_data_site_may($named, 'view', '8', array('8')), 'digits match');
}

// An account the user import removes on undo goes from the named people too.
function test_data_site_people_go_with_an_import_undone()
{
	pg_assert_contains('pg_data_site_forget_user($user_id);', data_site_test_source('includes/import/write_user.php'), 'the import removes a never-used account');
}

function data_site_test_post($more = array())
{
	return array_merge(array(
		'site_level' => array('view' => '3', 'add' => '1', 'update' => '2', 'delete' => '0'),
		'site_people' => array('add' => array('7', '7', '0', 'x', '12'), 'view' => array('9')),
		'site_columns' => array('1', '2', '8'),
		'site_write' => array('1', '2'),
	), $more);
}

function test_data_site_form_read_takes_the_levels_and_the_people_of_named_actions_only()
{
	$read = pg_data_site_form_read(data_site_test_post(), pg_data_site_rules_read(null));

	pg_assert_same(array('view' => 3, 'add' => 1, 'update' => 2, 'delete' => 0), $read['levels'], 'levels as whole numbers');
	pg_assert_same(array('add' => array(7, 12)), $read['people'], 'people only where Named people is chosen, cleaned and once each');
	pg_assert_same(array(1, 2, 8), $read['rules']['columns'], 'columns the site sees');
	pg_assert_same(array(1, 2), $read['rules']['write'], 'columns the site writes');
	pg_assert_same(array(), pg_data_site_rules_check($read['rules'], data_site_test_columns()), 'the read rules pass the check');
	pg_assert_same(array(), pg_data_site_levels_check($read['levels']), 'the read levels pass the check');

	$missing = pg_data_site_form_read(array('site_level' => array('view' => '0.5')), pg_data_site_rules_read(null));
	pg_assert_same(array('view', 'add', 'update', 'delete'), pg_data_site_levels_check($missing['levels']), 'a level not posted or not whole is refused');
}

function test_data_site_form_read_keeps_more_people_than_allowed_for_the_check()
{
	$read = pg_data_site_form_read(array('site_level' => array('view' => '1'), 'site_people' => array('view' => range(1, 201))), pg_data_site_rules_read(null));

	pg_assert_same(array('view'), pg_data_site_people_check($read['people']), '201 people are refused, not cut');
}

function test_data_site_form_read_fixed_values_checks_and_limits()
{
	$read = pg_data_site_form_read(data_site_test_post(array(
		'site_fixed' => array('4' => 'now', '5' => 'value', '6' => '', '3' => 'elapsed'),
		'site_fixed_value' => array('5' => ' open ', '6' => 'ignored'),
		'site_check' => array(
			'1' => array('max_length' => '40', 'pattern' => '^[A-Z]', 'one_of' => "a\r\n\r\n b \nc"),
			'2' => array('min' => '1', 'max' => '2.5'),
			'4' => array('min' => '1'),
		),
		'site_limit' => array('rows_per_member' => '3', 'adds_per_day' => '', 'rows' => '100'),
	)), pg_data_site_rules_read(null));

	pg_assert_same(array(4 => 'now', 5 => 'open', 3 => 'elapsed'), $read['rules']['fixed'], 'fixed modes; a value trimmed; not fixed left out');
	pg_assert_same(array(1 => array('max_length' => 40, 'pattern' => '^[A-Z]', 'one_of' => array('a', 'b', 'c')), 2 => array('min' => 1, 'max' => 2.5)), $read['rules']['checks'], 'checks of written columns only');
	pg_assert_same(array('rows_per_member' => 3, 'rows' => 100), $read['rules']['limits'], 'an empty limit is no limit');
	pg_assert_same(array('fixed:3'), pg_data_site_rules_check($read['rules'], data_site_test_columns()), 'elapsed is refused on a money column');
}

function test_data_site_form_read_keeps_what_is_not_a_number_for_the_check_to_refuse()
{
	$read = pg_data_site_form_read(data_site_test_post(array(
		'site_check' => array('2' => array('min' => 'ten'), '1' => array('max_length' => '4.5')),
		'site_limit' => array('rows' => 'many'),
	)), pg_data_site_rules_read(null));

	$problems = pg_data_site_rules_check($read['rules'], data_site_test_columns());
	pg_assert_true(in_array('checks:2', $problems, true) && in_array('checks:1', $problems, true) && in_array('limits', $problems, true), 'refused: ' . implode(', ', $problems));
	pg_assert_same(lang('A check does not fit: the lowest above the highest, a length that is not a whole number, or a pattern that does not work.'), pg_data_site_problem_text(array('checks:1')), 'the sentence of the first problem');
}

function test_data_site_form_read_keeps_the_stored_events_and_reads_the_captcha()
{
	$stored = pg_data_site_rules_read('{"captcha":true,"events":["flows"]}');
	$read = pg_data_site_form_read(data_site_test_post(), $stored);

	pg_assert_same(false, $read['rules']['captcha'], 'the switch not posted: off, whatever was stored');
	pg_assert_same(array('flows'), $read['rules']['events'], 'events are not on the tab: kept');

	$on = pg_data_site_form_read(data_site_test_post(array('site_level' => array('view' => '0', 'add' => '3', 'update' => '0', 'delete' => '0'), 'site_captcha' => '1')), $stored);
	pg_assert_same(true, $on['rules']['captcha'], 'on while Add is open to Everyone');

	$hidden = pg_data_site_form_read(data_site_test_post(array('site_level' => array('view' => '0', 'add' => '2', 'update' => '0', 'delete' => '0'), 'site_captcha' => '1')), $stored);
	pg_assert_same(false, $hidden['rules']['captcha'], 'the hidden switch of Add at members counts for nothing');
}

function test_data_site_captcha_save_rule()
{
	$everyone = array('view' => 0, 'add' => 3, 'update' => 0, 'delete' => 0);

	pg_assert_same(array(), pg_data_site_captcha_check(true, $everyone, 'turnstile'), 'Add open to Everyone with a provider');
	pg_assert_same(array('captcha:provider'), pg_data_site_captcha_check(true, $everyone, ''), 'no provider: every add would be refused');
	pg_assert_same(array('captcha:add'), pg_data_site_captcha_check(true, array('add' => 2) + $everyone, 'hcaptcha'), 'Add at members asks nobody');
	pg_assert_same(array('captcha:add'), pg_data_site_captcha_check(true, array('add' => 0) + $everyone, ''), 'Add closed');
	pg_assert_same(array(), pg_data_site_captcha_check(false, array('add' => 0) + $everyone, ''), 'off is always stored');
	pg_assert_same(array(), pg_data_site_captcha_check('yes', $everyone, ''), 'a value that is no switch is the rules check\'s');

	pg_assert_same(lang('Set up a captcha provider in Site Settings before asking visitors for the captcha.'), pg_data_site_problem_text(array('captcha:provider')));
	pg_assert_same(lang('The captcha is asked only while Add is open to Everyone.'), pg_data_site_problem_text(array('captcha:add')));
	pg_assert_same('captcha', pg_data_site_api_problem_field('captcha:provider'), 'the API names the field');
	pg_assert_contains('pg_data_site_captcha_check($input[\'rules\'][\'captcha\'] ?? false, $input[\'levels\'] ?? array(), pg_data_site_captcha_provider())',
		data_site_test_source('includes/fn/data_site.php'), 'the save\'s check holds the rule');
}

function test_data_site_captcha_switch_on_the_add_row()
{
	$with = pg_data_site_captcha_field(true, 3, 'turnstile');
	pg_assert_contains('name="site_captcha"', $with, 'posted as site_captcha');
	pg_assert_contains(' checked', $with, 'on as stored');
	pg_assert_true(strpos($with, ' disabled') === false, 'can be turned on and off');
	pg_assert_true(strpos($with, 'data-ws-site-captcha hidden') === false, 'shown while Add is open to Everyone');
	pg_assert_contains(h(lang(array('string' => 'Asked with {var:1}, the captcha of the site\'s forms.', 'vars' => 'Cloudflare Turnstile'))), $with, 'names the provider');

	$none = pg_data_site_captcha_field(true, 3, '');
	pg_assert_contains(' disabled', $none, 'no provider: cannot be turned on');
	pg_assert_true(strpos($none, ' checked') === false, 'and stays off');
	pg_assert_contains(h(lang('No captcha provider is set up: set one up in Site Settings to ask for it.')), $none, 'says where one is set up');

	pg_assert_contains('data-ws-site-captcha hidden', pg_data_site_captcha_field(false, 2, 'hcaptcha'), 'hidden while Add is not open to Everyone');
	pg_assert_contains("captcha.hidden = (level.value !== '3')", data_site_test_source('assets/js/pg_data_site_tab.js'), 'the tab\'s script turns it with the level');
}

function test_data_site_rules_closed_again_are_stored_as_null()
{
	pg_assert_same(null, pg_data_site_rules_text(pg_data_site_rules_read(null)), 'nothing open: NULL, as a table never opened');
	pg_assert_same('{"columns":[1],"write":[],"fixed":{"4":"now"},"checks":[],"limits":[],"captcha":false,"events":[]}',
		pg_data_site_rules_text(array_merge(pg_data_site_rules_read(null), array('columns' => array(1), 'fixed' => array(4 => 'now')))), 'JSON with column ids as keys');
	pg_assert_same(array('columns' => array(1), 'write' => array(), 'fixed' => array(4 => 'now'), 'checks' => array(), 'limits' => array(), 'captcha' => false, 'events' => array()),
		pg_data_site_rules_read(pg_data_site_rules_text(array_merge(pg_data_site_rules_read(null), array('columns' => array(1), 'fixed' => array(4 => 'now'))))), 'read back as stored');
}

function test_data_site_levels_offered_and_their_prices()
{
	pg_assert_same(array(0, 1, 2, 3), pg_data_site_action_levels('view'), 'view offers everyone');
	pg_assert_same(array(0, 1, 2, 3), pg_data_site_action_levels('add'), 'add offers everyone');
	pg_assert_same(array(0, 1, 2), pg_data_site_action_levels('update'), 'update never offers everyone');
	pg_assert_same(array(0, 1, 2), pg_data_site_action_levels('delete'), 'delete never offers everyone');

	pg_assert_same(lang('Anyone can read these columns, also without the page that shows them.'), pg_data_site_price('view', 3), 'everyone on view');
	pg_assert_same(lang('Visitors who are not signed in add rows. A value cannot be proven true; only checks, limits and the row ceiling guard the table.'), pg_data_site_price('add', 3), 'everyone on add');
	pg_assert_same(lang('Each member changes only the rows they added.'), pg_data_site_price('update', 2), 'a member on update');
	pg_assert_same(lang('Each member changes only the rows they added.'), pg_data_site_price('delete', 2), 'a member on delete');
	pg_assert_same(lang('These people change every row.'), pg_data_site_price('delete', 1), 'named people on delete');
	pg_assert_same(lang('Closed to the site.'), pg_data_site_price('add', 0), 'nobody');
}

function test_data_site_access_tab_on_the_share_window()
{
	$screen = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php'));
	$module = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/data_site_tab.php'));

	pg_assert_true(in_array('site_save', ws_wtable_actions_without_workspace(), true), 'the save answers with the Workspace off');
	pg_assert_contains("case 'site_save':", $screen, 'the screen saves the tab');
	pg_assert_contains('ws_wtable_site_save($viewer, $table,', $screen, 'through the save that checks who manages the table');
	pg_assert_contains('if ($can_manage && pg_data_site_ready()) {', $screen, 'the tab only for whoever manages the table');
	pg_assert_contains("lang('Site access')", $screen, 'the tab');
	pg_assert_contains('pg_data_site_foot_html()', $screen, 'the window\'s foot is the tab\'s');
	pg_assert_contains('form="ws_wt_site_form"', $module, 'Save in the foot posts the tab');

	foreach (array('site_level[', 'site_people[', 'name="site_columns[]"', 'name="site_write[]"', 'site_fixed[', 'site_fixed_value[', 'site_check[', 'site_limit[', 'name="revision"', 'get_token_field()') as $name) {
		pg_assert_contains($name, $module, 'the tab posts ' . $name);
	}

	pg_assert_contains("if (!ws_wtable_may(\$access, 'manage')) {", $module, 'only who manages the table saves');
	pg_assert_contains("return ws_wtable_refusal('revision_missing', '', 409);", $module, 'against the revision the page read');
}

function test_data_site_only_people_the_viewer_may_find_are_named_anew()
{
	$posted = array('view' => array(4, 9, 12), 'update' => array(5, 7));
	$stored = array('view' => array(4), 'add' => array(5), 'update' => array(), 'delete' => array());

	pg_assert_same(
		array('view' => array(4, 12), 'update' => array(5)),
		pg_data_site_people_kept($posted, $stored, array(12)),
		'a person named on the table stays, a new one only when the viewer may find them'
	);
	pg_assert_same(
		array('view' => array(4), 'update' => array(5)),
		pg_data_site_people_kept($posted, $stored, array()),
		'a viewer who may not search the users names nobody new'
	);
	pg_assert_same(array('view' => array()), pg_data_site_people_kept(array('view' => array()), array(), array(3)), 'an empty list stays empty');
	pg_assert_contains('pg_data_site_people_kept(', data_site_test_source('includes/fn/data_site.php'), 'the save keeps only those');
}

function test_data_site_the_tab_says_closed_only_while_nothing_is_open()
{
	$closed = array('site_view' => 0, 'site_add' => 0, 'site_update' => 3, 'site_delete' => '0');

	pg_assert_false(pg_data_site_is_open($closed), 'everyone on update reads as nobody: still closed');
	pg_assert_false(pg_data_site_is_open(array()), 'a table never opened');
	pg_assert_true(pg_data_site_is_open(array('site_view' => 1) + $closed), 'named people on view');
	pg_assert_true(pg_data_site_is_open(array('site_delete' => '2') + $closed), 'members on delete');

	$module = data_site_test_source('includes/fn/data_site_tab.php');
	pg_assert_contains('pg_data_site_summary_card(', $module, 'the summary card says closed or open in place of the state line');
	pg_assert_contains('drawSummary(', data_site_test_source('assets/js/pg_data_site_tab.js'), 'the tab\'s script turns it as the levels are chosen');
}

function test_data_site_fixed_value_fits_its_column()
{
	$columns = array(
		'1' => array('id' => 1, 'type' => 'text', 'options' => array()),
		'2' => array('id' => 2, 'type' => 'number', 'options' => array()),
		'3' => array('id' => 3, 'type' => 'status', 'options' => array('choices' => array(array('key' => 'open', 'label' => 'Open')))),
		'4' => array('id' => 4, 'type' => 'date', 'options' => array()),
		'5' => array('id' => 5, 'type' => 'money', 'options' => array()),
	);

	pg_assert_same(array(), pg_data_site_fixed_cells_check(array(1 => 'web', 2 => '12', 3 => 'open', 4 => 'now', 5 => '1050'), $columns), 'values their columns hold, and the moment');
	pg_assert_same(array(), pg_data_site_fixed_cells_check(array(2 => 'elapsed', 1 => ''), $columns), 'the seconds, and an empty value');
	pg_assert_same(array('fixed:2'), pg_data_site_fixed_cells_check(array(2 => 'abc'), $columns), 'a number column does not hold a word');
	pg_assert_same(array('fixed:3'), pg_data_site_fixed_cells_check(array(3 => 'Closed'), $columns), 'a status only its choices');
	pg_assert_same(array('fixed:4'), pg_data_site_fixed_cells_check(array(4 => '18.12.2026'), $columns), 'a date as YYYY-MM-DD');
	pg_assert_same(array('fixed:5'), pg_data_site_fixed_cells_check(array(5 => '10.50'), $columns), 'money in minor units');
	pg_assert_same(lang('A fixed value does not fit its column, or the site also writes that column.'), pg_data_site_problem_text(array('fixed:2')), 'the tab says it in its alert');
}
