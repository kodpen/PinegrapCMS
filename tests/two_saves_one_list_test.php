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

function test_two_requests_to_be_told_of_stock()
{
	$answers = two_saves_one_list_test_run(<<<'PHP'
function pg_email_address_sql($column, $address) { return $column . " = '" . e($address) . "'"; }
function pg_email_address_pasted($address) { return $address; }
function validate_email_address($address) { return strpos($address, '@') !== false; }
function pg_catalog_product_closed($id) { return false; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function get_calendar_event($id, $recurrence) { return array('id' => $id); }
// No row is null, as the product's own db_value() says it.
function test_value($sql) { $value = db_value($sql); return ($value === false) ? null : $value; }
foreach (array('pg_stock_notify_turn', 'pg_stock_notify_email', 'pg_stock_notify_waiting_where', 'pg_stock_notify_request_status', 'pg_stock_notify_event_request_status', 'pg_stock_notify_product_out', 'pg_stock_notify_status_ok', 'pg_stock_notify_request', 'pg_stock_notify_event_request') as $name) {
	if (strpos(test_list_rows_source('includes/fn/stock_notify.php'), 'function ' . $name . '(') !== false) {
		eval(str_replace(array('db_value(', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');"), array('test_value(', ''), test_function('includes/fn/stock_notify.php', $name)));
	}
}
define('PG_STOCK_NOTIFY_PENDING_LIMIT', 20);
function pg_stock_notify_ready() { return true; }
function pg_stock_notify_event_on() { return true; }
function pg_stock_notify_event_state($event, $now) { return 'full'; }
function pg_stock_notify_event_date($event, $recurrence) { return 5; }
function pg_stock_notify_product_only_sql() { return ''; }
function pg_stock_notify_push_watch($secret, $id) {}
$pdo->exec("CREATE TABLE products (id INT, enabled INT, inventory INT, inventory_quantity INT, backorder INT)");
$pdo->exec("INSERT INTO products VALUES (3, 1, 1, 0, 0)");
$pdo->exec("CREATE TABLE stock_notify (id INTEGER PRIMARY KEY, product_id INT DEFAULT 0, calendar_event_id INT DEFAULT 0, recurrence_number INT DEFAULT 0, email_address TEXT, user_id INT, phone TEXT, created_at INT, sent_at INT)");
$said = array();
$product = function () use (&$said) { $said[] = pg_stock_notify_request(3, 'a@example.com', 0); };
$event = function () use (&$said) { $said[] = pg_stock_notify_event_request(4, 5, 'a@example.com', 0); };
$out = array('product' => array(test_at_once('/^INSERT/', $product, $product), $said, db_value('SELECT COUNT(*) FROM stock_notify WHERE product_id = 3')));
$said = array();
$out['event'] = array(test_at_once('/^INSERT/', $event, $event), $said, db_value('SELECT COUNT(*) FROM stock_notify WHERE calendar_event_id = 4'));
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array('waited', array('added', 'already'), '1'), $answers['product'] ?? null, 'a product: one request, one mail');
	pg_assert_same(array('waited', array('added', 'already'), '1'), $answers['event'] ?? null, 'the date of an event');
}

function test_two_clears_of_a_channel()
{
	$answers = two_saves_one_list_test_run(<<<'PHP'
function ws_row_ahead($kind, $id) { return false; }
function log_activity($text, $user = '') {}
function waf_table_has_column($table, $column) { return true; }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_file_group_counted_sql() { return ''; }
function ws_can_change_channel_kind($viewer, $channel) { return true; }
function ws_message_system($channel_id, $body) { db("INSERT INTO ws_messages (channel_id, sender_kind, body) VALUES ($channel_id, 'system', 'line')"); return test_insert_id(); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, era_floor INT DEFAULT 0, pinned_message_id INT DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', body TEXT, created_at INT DEFAULT 1, deleted_at INT DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_channel_eras (id INTEGER PRIMARY KEY, channel_id INT, number INT, title TEXT, first_message_id INT, last_message_id INT, message_count INT, started_at INT, ended_at INT, cleared_by INT)");
$pdo->exec("CREATE TABLE ws_channel_members (channel_id INT, user_id INT, last_read_id INT)");
$pdo->exec("INSERT INTO ws_channels (id) VALUES (3)");
$pdo->exec("INSERT INTO ws_messages (channel_id, body) VALUES (3, 'a'), (3, 'b')");
eval(str_replace("mysqli_affected_rows(db::\$con)", '1', substr(test_list_rows_source('includes/workspace/eras.php'), 5)));
$said = array();
// What follows the numbered version asks for the rest of the Workspace.
$clear = function () use (&$said) { try { $done = ws_channel_clear(array('id' => 6), array('id' => 3, 'kind' => 'public', 'name' => 'Launch')); $said[] = $done['error'] ?? ''; } catch (Error $rest) { $said[] = $rest->getMessage(); } };
echo json_encode(array(test_at_once('/^INSERT INTO ws_channel_eras/', $clear, $clear), db_values('SELECT number FROM ws_channel_eras'), $said));
PHP
	);

	if ($answers !== null) {
		pg_assert_same(array('waited', array('1')), array_slice($answers, 0, 2), 'one version of one number: ' . json_encode($answers));
	}
}

function test_an_option_taken_out_while_it_is_voted_for()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$answers = pg_test_php_run(workspace_poll_votes_world() . 'require ' . var_export(__DIR__ . '/helpers/two_at_once.php', true) . ";\n" . <<<'PHP'
$pdo->exec('ALTER TABLE ws_messages ADD edited_at INT');
function ws_message_by_app($as_app) { return false; }
// The change of a poll with a check that asks only what was voted for.
function test_edit_check($viewer, $poll, $data, $as_app)
{
	$voted = (int) db_value('SELECT COUNT(*) FROM ws_poll_votes WHERE poll_id = ' . (int) $poll['id']);

	return array('ok' => !$voted, 'error' => 'voted', 'field' => 'options', 'message' => ws_message($poll['message_id']), 'question' => 'Q', 'options' => $data['options'], 'multiple' => 0, 'anonymous' => 0, 'closes_at' => 0);
}
$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/workspace/interact.php'));
preg_match('/^function ws_poll_edit\(.*?^\}/ms', $source, $found);
eval(preg_replace('/^\s*require_once\(.*$/m', '', str_replace(array('function ws_poll_edit(', 'ws_poll_edit_check(', 'ws_poll_part_sql($option)', 'mysqli_insert_id(db::$con)', 'ws_poll_ask_tags('), array('function test_poll_edit(', 'test_edit_check(', "''", '$GLOBALS["pdo"]->lastInsertId()', 'array('), $found[0])));
$viewer = array('id' => 4, 'role' => 1, 'member' => true);
$said = array();
$vote = function () use (&$said) { $done = ws_poll_vote_write(2, 5, 0, array(21), null, ''); $said['vote'] = $done['ok'] ? 'kept' : $done['field']; };
$edit = function () use (&$said, $viewer) { $done = test_poll_edit($viewer, db_item('SELECT * FROM ws_polls WHERE id = 2'), array('options' => array(array('id' => 22, 'label' => 'Other')))); $said['edit'] = $done['ok'] ? 'changed' : $done['error']; };
$gone = 'SELECT COUNT(*) FROM ws_poll_votes WHERE poll_id = 2 AND option_id NOT IN (SELECT id FROM ws_poll_options)';
$out = array('edit' => array(test_at_once('/^DELETE FROM ws_poll_options/', $edit, $vote), (int) db_value($gone), $said));
echo json_encode($out);
PHP
	);

	pg_assert_same(array('waited', 0, array('edit' => 'changed', 'vote' => 'option_ids')), $answers['edit'] ?? null, 'the vote is told the option is gone: ' . json_encode($answers));
}
