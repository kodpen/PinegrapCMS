<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save of a product group's pictures, of a text message campaign's groups,
 * of a user's recovery codes, of a saved report's filters or of a roadmap
 * template's steps keeps what was there when the database refuses a new row,
 * and writes the same rows as before when it does not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script, which echoes one test_kept() and what an empty list leaves,
// and compares them with $saved and $emptied.
function _test_list_saved($script, $saved, $emptied, $what, $said = 'Query failed.')
{
	$answer = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true) . ";\n" . $script);

	if ($answer === null) {
		return;
	}

	pg_assert_same($saved, $answer[0]['saved'] ?? $answer, $what . ': a save that goes through');
	pg_assert_same($answer[0]['start'] ?? null, $answer[0]['refused'] ?? null, $what . ': a refused row leaves what there was');
	pg_assert_same($said, $answer[0]['said'] ?? null, $what . ': the save says it');
	pg_assert_same($emptied, $answer[1] ?? null, $what . ': the second save');
}

function test_list_saved_product_group_pictures()
{
	_test_list_saved(<<<'PHP'
function pg_catalog_query($sql, $answer, $opts = array()) { return ($answer === 'rows') ? db_items($sql) : db($sql); }
eval('?>' . test_list_rows_source('includes/fn/product_group_pictures.php'));
$start = test_tables(array('product_groups' => 'id INT, image_name TEXT', 'product_groups_images_xref' => 'product_group INT, file_name TEXT'),
	array('product_groups' => array(array(5, 'a.jpg')), 'product_groups_images_xref' => array(array(5, 'b.jpg'), array(5, 'c.jpg'), array(5, 'b.jpg'), array(5, null), array(6, 'b.jpg'))));
$read = function () { return array_merge(db_values('SELECT image_name FROM product_groups'), db_values("SELECT product_group || ' ' || COALESCE(file_name, 'NULL') FROM product_groups_images_xref ORDER BY product_group, rowid")); };
$save = function ($names) { return function () use ($names) { pg_product_group_pictures_save(5, $names); }; };
$out = test_kept('product_groups_images_xref', 0, $start, $save(array('c.jpg', "d'.jpg", 'b.jpg', 'a.jpg')), $read);
$start(); $none = $save(array()); $none();
echo json_encode(array($out, $read()));
PHP
	, array('c.jpg', "5 d'.jpg", '5 b.jpg', '5 a.jpg', '6 b.jpg'), array('', '6 b.jpg'), 'the pictures of a product group');
}

function test_list_saved_campaign_groups()
{
	_test_list_saved(<<<'PHP'
function pg_campaign_held_clear($kind, $id) { }
$text = test_list_rows_source('includes/fn/sms_campaigns.php');
$from = strpos($text, 'function pg_sms_campaign_save(');
$to = strpos($text, 'function pg_sms_campaigns_delete(', $from);
$text = str_replace(array('mysqli_affected_rows(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');"), array('1', ''), substr($text, $from, $to - $from));
eval(substr($text, 0, strrpos($text, '/**')));
$start = test_tables(array('sms_campaigns' => 'id INT, name TEXT, body TEXT, status TEXT, start_at INT, updated_at INT, updated_by INT', 'contact_groups_sms_campaigns_xref' => 'contact_group_id INT, sms_campaign_id INT, type TEXT'),
	array('sms_campaigns' => array(array(5, 'A', 'B', 'draft', 0, 0, 0)), 'contact_groups_sms_campaigns_xref' => array(array(1, 5, 'included'), array(2, 5, 'excluded'), array(1, 6, 'included'))));
$groups = test_lines('contact_groups_sms_campaigns_xref', 'sms_campaign_id, type, contact_group_id');
$status = function () { return db_values('SELECT status FROM sms_campaigns'); };
$save = function ($included, $excluded) { return function () use ($included, $excluded) { return pg_sms_campaign_save(5, array('name' => 'A', 'body' => 'B', 'status' => 'ready', 'start_at' => 9, 'included' => $included, 'excluded' => $excluded), 1); }; };
$out = test_kept('contact_groups_sms_campaigns_xref', 1, $start, $save(array(1, 3), array(4)), $groups);
$left = $status(); $start(); $second = $save(array(2), array()); $second();
echo json_encode(array($out, array_merge($left, $status(), $groups())));
PHP
	, array('5 excluded 4', '5 included 1', '5 included 3', '6 included 1'), array('draft', 'ready', '5 included 2', '6 included 1'), 'the groups of a campaign', '0');
}

function test_list_saved_recovery_codes()
{
	_test_list_saved(<<<'PHP'
function pg_mfa_recovery_codes($count) { return array('one', 'two', 'three'); }
function pg_mfa_recovery_hash($code) { return 'h-' . $code; }
eval(test_function('includes/fn/mfa.php', 'pg_mfa_recovery_regenerate'));
$start = test_tables(array('user_mfa_recovery' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, code_hash TEXT, used_at INT'),
	array('user_mfa_recovery' => array(array(1, 5, 'old', 0), array(2, 5, 'used', 7), array(3, 6, 'other', 0))));
$out = test_kept('user_mfa_recovery', 0, $start, function () { return implode(' ', pg_mfa_recovery_regenerate(5)); }, test_lines('user_mfa_recovery', 'user_id, code_hash, used_at'));
echo json_encode(array($out, pg_mfa_recovery_regenerate(6)));
PHP
	, array('5 h-one 0', '5 h-three 0', '5 h-two 0', '6 other 0'), array('one', 'two', 'three'), 'the recovery codes');
}

function _test_list_saved_report($kind, $end)
{
	_test_list_saved('$kind = ' . var_export($kind, true) . '; $end = ' . var_export($end, true) . ";\n" . <<<'PHP'
class test_form {
	public $values;
	function __construct($values) { $this->values = $values; }
	function get_field_value($name) { return $this->values[$name] ?? ''; }
	function field_in_session($name) { return isset($this->values[$name]); }
}
function pg_order_report_filter_value_kept($saved, $kept, $field, $value) { return $value; }
function pg_date_input_iso($value) { return $value; }
function prepare_form_data_for_input($value, $type) { return $value; }
$start = test_tables(array($kind . '_reports' => 'id INT, name TEXT, detail TEXT, summarize_by_1 TEXT, order_by_1 TEXT, summarize_by_2 TEXT, order_by_2 TEXT, summarize_by_3 TEXT, order_by_3 TEXT, last_modified_user_id INT, last_modified_timestamp INT',
		$kind . '_report_filters' => "id INTEGER PRIMARY KEY AUTOINCREMENT, {$kind}_report_id INT, field TEXT, operator TEXT, value TEXT, dynamic_value TEXT, dynamic_value_attribute INT"),
	array($kind . '_reports' => array(array(5, 'A', '', '', '', '', '', '', '', 0, 0)), $kind . '_report_filters' => array(array(1, 5, 'city', 'contains', 'x', '', 0), array(2, 6, 'city', 'contains', 'y', '', 0))));
$text = 'if (true) { ' . test_block('view_' . $kind . '_report.php', "\$query =\n                \"UPDATE {$kind}_reports", $end);
$save = function ($filters) use ($text) { return function () use ($filters, $text) {
	$id = 5; $user = array('id' => 1);
	$_POST = ($filters === null) ? array() : array('last_filter_number' => count($filters));
	$filters = (array) $filters;
	$values = array('id' => 5, 'name' => 'A') + $_POST;
	foreach ($filters as $index => $filter) { foreach ($filter as $name => $value) { $values['filter_' . ($index + 1) . '_' . $name] = $value; } }
	$liveform = new test_form($values);
	eval($text);
}; };
$read = test_lines($kind . '_report_filters', $kind . '_report_id, field, operator, value, dynamic_value, dynamic_value_attribute');
$out = test_kept($kind . '_report_filters', 1, $start, $save(array(
	array('field' => 'state', 'operator' => 'is equal to', 'value' => "O'x"), array('field' => 'left out', 'operator' => ''),
	array('field' => 'zip', 'operator' => 'is less than', 'dynamic_value' => 'days ago', 'dynamic_value_attribute' => '7'))), $read);
$start(); $unsent = $save(null); $unsent(); $kept = $read();
$none = $save(array()); $none();
echo json_encode(array($out, array($kept, $read())));
PHP
	, array("5 state is equal to O'x  0", '5 zip is less than  days ago 7', '6 city contains y  0'), array(array('5 city contains x  0', '6 city contains y  0'), array('6 city contains y  0')), 'the filters of a saved ' . $kind . ' report');
}

function test_list_saved_report_filters()
{
	_test_list_saved_report('order', "\$order_date_filter_message = '';");
	_test_list_saved_report('visitor', "\$date_filter_message = '';");
}

function test_list_saved_template_steps()
{
	_test_list_saved(<<<'PHP'
define('WS_ROADMAP_TEMPLATE_MAX', 9);
$steps = array(array('title' => "O'x", 'day_offset' => 1, 'has_day' => 1), array('title' => 'Two', 'day_offset' => 0, 'has_day' => 0));
function ws_roadmap_templates_ready() { return true; }
function ws_personal_plan($user_id, $plan_id) { return array('id' => 1); }
function ws_personal_plan_can_edit($user_id, $plan) { return true; }
function ws_personal_plan_step_rows($ids) { return array(); }
function ws_roadmap_template_row($id) { return array(); }
function ws_roadmap_template_replace_problem($user_id, $row) { return ''; }
function ws_roadmap_template_from_plan($plan, $rows) { global $steps; return array('template' => array('title' => 'T', 'all_day' => 1, 'start_minute' => 0, 'length_minutes' => 60), 'steps' => $steps); }
eval(str_replace('mysqli_insert_id(db::$con)', 'test_insert_id()', test_function('includes/workspace/roadmap_templates.php', 'ws_roadmap_template_save')));
$start = test_tables(array('ws_roadmap_templates' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, title TEXT, all_day INT, start_minute INT, length_minutes INT, created_at INT, updated_at INT', 'ws_roadmap_template_steps' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, template_id INT, position INT, title TEXT, day_offset INT, has_day INT'),
	array('ws_roadmap_templates' => array(array(5, 1, 'Old', 1, 0, 0, 0, 0)), 'ws_roadmap_template_steps' => array(array(1, 5, 0, 'A', 0, 1), array(2, 5, 1, 'B', 1, 1), array(3, 6, 0, 'C', 0, 1))));
$save = function ($id) { return function () use ($id) { $saved = ws_roadmap_template_save(array('id' => 1, 'member' => true), 1, $id); return $saved['error'] ?? 'ok'; }; };
$out = test_kept('ws_roadmap_template_steps', 1, $start, $save(5), test_lines('ws_roadmap_template_steps', 'template_id, position, title, day_offset, has_day'));
$start(); test_refuse('ws_roadmap_template_steps', 1);
try { $new = $save(0); $new(); } catch (RuntimeException $error) { }
echo json_encode(array($out, db_values('SELECT id FROM ws_roadmap_templates')));
PHP
	, array("5 0 O'x 1 1", '5 1 Two 0 0', '6 0 C 0 1'), array('5'), 'the steps of a template', "'The template could not be saved.'");
}
