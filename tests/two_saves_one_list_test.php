<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two requests at the same moment (includes/fn/turn.php): two saves
 * of one record's list leave the list of one of them, whole, never none and
 * never a row twice; a request kept once for an address is one row; a channel
 * cleared twice has one version; and no vote stands on an option that was
 * taken out while it was given.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/poll_votes_world.php');

// Runs $script over the small database of helpers/list_half_world.php, with
// helpers/two_at_once.php; null without SQLite or a second process.
function two_saves_one_list_test_run($script)
{
	$answers = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true)
		. '; require ' . var_export(__DIR__ . '/helpers/two_at_once.php', true) . ";\n" . $script);

	pg_assert_true(!isset($answers['error']), 'the script ran: ' . json_encode($answers));

	return $answers;
}

function test_two_saves_turn_name_belongs_to_the_database_and_the_record()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');

	$name = pg_turn_lock_name('site_a', 'product_bundle_items:7');

	pg_assert_true(strlen($name) <= 64, 'as long as a lock name may be');
	pg_assert_same($name, pg_turn_lock_name('site_a', 'product_bundle_items:7'));
	pg_assert_true($name !== pg_turn_lock_name('site_b', 'product_bundle_items:7'), 'another site on the server has its own');
	pg_assert_true($name !== pg_turn_lock_name('site_a', 'product_bundle_items:8'), 'so has another record');
}

function test_two_saves_of_a_records_links()
{
	$answers = two_saves_one_list_test_run(<<<'PHP'
eval(test_function('includes/fn/store_zones.php', 'pg_store_links_write'));
eval(test_function('includes/fn/bundles.php', 'pg_bundle_items_save'));
function pg_bundles_ready() { return true; }
function pg_bundle_items_normalize($items) { return $items; }
function pg_bundle_items_problem() { return ''; }
$start = test_tables(array('zones_countries_xref' => 'zone_id INT, country_id INT', 'product_bundle_items' => 'bundle_id INT, product_id INT, quantity INT, sort_order INT, PRIMARY KEY (bundle_id, product_id)'),
	array('zones_countries_xref' => array(array(7, 1), array(8, 1)), 'product_bundle_items' => array(array(7, 1, 1, 1), array(8, 1, 1, 1))));
$links = function ($values) { return function () use ($values) { pg_store_links_write('zones_countries_xref', 'zone_id', 7, 'country_id', $values); }; };
$bundle = function ($products) { return function () use ($products) { pg_bundle_items_save(7, array_map(function ($id) { return array('product_id' => $id, 'quantity' => 1); }, $products)); }; };
$zones = test_lines('zones_countries_xref', 'zone_id, country_id');
$items = test_lines('product_bundle_items', 'bundle_id, product_id');
$out = array();
$start(); $out['links'] = array(test_at_once('/^DELETE/', $links(array(2, 3)), $links(array(4, 5))), $zones());
$start(); $out['same'] = array(test_at_once('/^INSERT/', $links(array(2, 3)), $links(array(2, 3))), $zones());
$start(); $out['bundle'] = array(test_at_once('/^DELETE/', $bundle(array(2, 3)), $bundle(array(4, 5))), $items());
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array('waited', array('7 4', '7 5', '8 1')), $answers['links'] ?? null, 'two lists: the later one, whole');
	pg_assert_same(array('waited', array('7 2', '7 3', '8 1')), $answers['same'] ?? null, 'the same list twice: each link once');
	pg_assert_same(array('waited', array('7 4', '7 5', '8 1')), $answers['bundle'] ?? null, 'the contents of a bundle');
}

function test_two_saves_of_a_records_people()
{
	$answers = two_saves_one_list_test_run(<<<'PHP'
define('PG_DATA_SITE_NAMED', 1);
function pg_data_site_rules_text($rules) { return null; }
function pg_data_site_actions() { return array('view' => 1); }
function ws_event_contacts_ready() { return false; }
eval(test_function('includes/workspace/team_settings.php', 'ws_settings_department_replaced_where'));
function ws_settings_own_departments_settle($ids) {}
$start = test_tables(array('ws_wtables' => 'id INT, site_rules TEXT', 'ws_wtable_site_people' => 'table_id INT, action INT, user_id INT, PRIMARY KEY (table_id, action, user_id)', 'user' => 'user_id INT',
	'ws_personal_plan_people' => 'plan_id INT, user_id INT, PRIMARY KEY (plan_id, user_id)', 'ws_event_people' => 'event_id INT, user_id INT, PRIMARY KEY (event_id, user_id)',
	'ws_events' => 'id INT, kind, scope, department_id, title, note, starts_at, ends_at, all_day',
	'ws_department_members' => 'department_id INT, user_id INT, is_lead INT, is_primary INT, PRIMARY KEY (department_id, user_id)'),
	array('ws_wtables' => array(array(7, '')), 'user' => array(array(1), array(2), array(3), array(4), array(5)), 'ws_events' => array(array_fill(0, 9, 7)),
	'ws_wtable_site_people' => array(array(7, 1, 1)), 'ws_personal_plan_people' => array(array(7, 1)), 'ws_event_people' => array(array(7, 1)), 'ws_department_members' => array(array(7, 1, 0, 1))));
$site = function ($people) { return function () use ($people) { $table_id = 7; $sets = array(); $input = array('rules' => array(), 'levels' => array('view' => 1), 'people' => array('view' => $people));
	eval(test_block('includes/fn/data_site.php', '$text = pg_data_site_rules_text(', 'log_activity(lang(array(\'string\' => \'site access of workspace')); }; };
$plan = function ($people) { return function () use ($people) { $plan_id = 7; $clean = array('visibility' => 'people');
	$text = test_block('includes/workspace/personal_plans.php', '$values .= $mail ? ', 'return array(\'ok\' => true, \'plan\' => ws_personal_plan_for_reader(');
	eval(substr($text, strpos($text, "\n    }\n") + 7)); }; };
$event = function ($people) { return function () use ($people) { $event_id = 7; $current = array('id' => 7); $kind = $scope = $title = $contact_set = ''; $department_id = $starts_at = $ends_at = $all_day = 0; $data = array();
	eval(test_block('includes/workspace/schedule.php', "if (\$current !== null) {\n        db(\"UPDATE ws_events SET", 'if (ws_meetings_ready() && ($event_id > 0))')); }; };
$department = function ($people) { return function () use ($people) { $department_id = 7; $team_ids = array(1, 2, 3, 4, 5); $input = array('members' => $people);
	eval(test_block('includes/workspace/team_settings.php', '$leads = array_map(', '// Nobody is taken out of the channel here')); }; };
$out = array();
foreach (array('ws_wtable_site_people' => $site, 'ws_personal_plan_people' => $plan, 'ws_event_people' => $event, 'ws_department_members' => $department) as $table => $save) {
	$start();
	$out[$table] = array(test_at_once('/^DELETE/', $save(array(2, 3)), $save(array(4, 5))), array_map('intval', db_values("SELECT user_id FROM $table ORDER BY user_id")));
}
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	foreach (array('ws_wtable_site_people', 'ws_personal_plan_people', 'ws_event_people', 'ws_department_members') as $table) {
		pg_assert_same(array('waited', array(4, 5)), $answers[$table] ?? null, $table . ': the people of the later save');
	}
}

function test_two_saves_of_a_form_list_view()
{
	$answers = two_saves_one_list_test_run(<<<'PHP'
$block = test_block('edit_form_list_view.php', "        'search_advanced_layout' => \$_POST['search_advanced_layout']));", '    // update last modified for page');
$block = substr($block, strpos($block, "\n"));
function pg_form_list_view_fields() { return array(array('value' => 'complete', 'type' => 'complete')); }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, type TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE form_list_view_filters (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, standard_field, form_field_id, operator, value, dynamic_value, dynamic_value_attribute)');
$pdo->exec('CREATE TABLE form_list_view_browse_fields (page_id INT, form_field_id INT, number_of_columns INT, sort_order TEXT, shortcut TEXT, date_format TEXT, PRIMARY KEY (page_id, form_field_id))');
$pdo->exec("INSERT INTO form_fields VALUES (11, 3, 'text box', 1), (12, 3, 'text box', 2), (13, 3, 'text box', 3)");
$pdo->exec("INSERT INTO form_list_view_browse_fields VALUES (9, 11, 3, 'ascending', '', '')");
$save = function ($field) use ($block) { return function () use ($block, $field) {
	$page = array('id' => 9); $custom_form_page_id = 3; $last_filter_number = 0;
	$_POST = array('browse_field_' . $field => '1', 'browse_field_' . $field . '_number_of_columns' => '2', 'browse_field_' . $field . '_sort_order' => 'ascending');
	eval($block); }; };
echo json_encode(array(test_at_once('/^DELETE FROM form_list_view_browse_fields/', $save(12), $save(13)), db_values('SELECT form_field_id FROM form_list_view_browse_fields')));
PHP
	);

	if ($answers !== null) {
		pg_assert_same(array('waited', array('13')), $answers, 'the browse fields of the later save');
	}
}
