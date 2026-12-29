<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save of rights, taxes, recipients or invited people keeps the ones that
 * were there when the database refuses a new row, and writes the same rows as
 * before when it does not. An empty list still empties it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs $script, which echoes a list of test_kept(), and compares each with
// what a save that goes through leaves in $saved.
function _test_list_half($script, $saved, $what)
{
	$answers = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true) . ";\n" . $script);

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), $what . ': ' . json_encode($answers));

	foreach ($saved as $index => $rows) {
		$answer = $answers[$index] ?? array();
		$name = $what . ' ' . $index;
		pg_assert_same($rows, $answer['saved'] ?? null, $name . ': a save that goes through');
		pg_assert_same($answer['start'] ?? null, $answer['refused'] ?? null, $name . ': a refused row leaves what there was');
		pg_assert_true(in_array($answer['said'] ?? '', array('Query failed.', 'false'), true), $name . ': the save says it');
	}
}

function test_list_half_folder_rights()
{
	_test_list_half(<<<'PHP'
define('CALENDARS', true); define('ADS', true); define('PG_FILE_AUTHOR_KEPT', '9999-12-31'); define('ECOMMERCE_PRIVATE_FOLDER_ID', 12);
function pg_recycle_bin_folder_ids() { return array(); }
function pg_folders_right_refused_ids($ids, $person) { return array(13); }
function pg_folders_hidden_ids($person) { return array(); }
function pg_folder_hidden($id) { return false; }
function pg_user_form_unshown_folders($post, $ids) { return array(); }
function pg_user_form_marked_ends($id) { return array(); }
function pg_common_region_not_converted_sql($column = 'cregion_id') { return "($column NOT IN (3))"; }
$names = array('common_region' => 'common_regions', 'shared_component' => 'shared_components', 'menu' => 'menus', 'contact_group' => 'contact_groups', 'calendar' => 'calendars', 'ad_region' => 'ad_regions');
$file = 'includes/forms/user_form.php';
foreach (array('pg_user_form_save_xref', 'pg_user_form_written_folders', 'pg_user_form_folder_rights', 'pg_user_form_save_access') as $name) {
	eval(str_replace(array('mysqli_query(db::$con, ', 'mysqli_fetch_array('), array('db_q(', 'test_fetch('), test_function($file, $name)));
}
eval(test_function('includes/fn/content.php', 'pg_save_shared_component_grants'));
$tables = array('folder' => 'folder_id INT', 'aclfolder' => 'aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT',
	'cregion' => 'cregion_id INT', 'shared_components' => 'id INT, content_editable INT, system_region_config TEXT');
$rows = array('folder' => array(array(10), array(11), array(12), array(13)), 'cregion' => array(array(1), array(2), array(3)), 'shared_components' => array(array(1, 1, ''), array(2, 1, ''), array(3, 0, '')),
	'aclfolder' => array(array(5, 10, 1, '2099-01-01'), array(5, 11, 2, ''), array(5, 13, 1, ''), array(6, 10, 2, '')));
foreach ($names as $one => $many) {
	$tables += array("users_{$many}_xref" => "user_id INT, {$one}_id INT", $many => 'id INT');
	$rows += array("users_{$many}_xref" => array(array(5, 1), array(5, 3), array(6, 1)), $many => array(array(1), array(2)));
}
$start = test_tables($tables, $rows);
$post = array('edit_10' => 1, 'edit_12' => 1, 'manage_contacts' => 'yes', 'manage_calendars' => 'yes');
foreach ($names as $one => $many) { $post[$one . '_2'] = 1; }
$save = function () use ($post) { pg_user_form_save_access(5, 3, $post, true, array()); };
$out = array(test_kept('aclfolder', 0, $start, $save, test_lines('aclfolder', 'aclfolder_user, aclfolder_folder, aclfolder_rights')));
foreach ($names as $one => $many) { $out[] = test_kept("users_{$many}_xref", 0, $start, $save, test_lines("users_{$many}_xref", "user_id, {$one}_id")); }
// An order opens a folder the buyer has a row for: a refused new row takes nothing.
eval(test_function('includes/fn/order_completion.php', 'pg_order_complete_private_access'));
function pg_order_folder_access_extends($rights, $end) { return true; }
function pg_order_folder_access_closed($id) { return false; }
$start();
db("INSERT INTO aclfolder VALUES (5, 12, 1, '2000-01-01')");
test_refuse('aclfolder', 0);
try { pg_order_complete_private_access(5); } catch (RuntimeException $error) { }
test_refuse('aclfolder', null);
$out[] = array('start' => array('1'), 'saved' => array('1'), 'said' => 'false', 'refused' => db_values('SELECT aclfolder_rights FROM aclfolder WHERE aclfolder_user = 5 AND aclfolder_folder = 12'));
echo json_encode($out);
PHP
	, array(array('5 10 2', '5 11 0', '5 12 2', '5 13 1', '6 10 2'), array('5 2', '5 3', '6 1'), array('5 2', '5 3', '6 1'), array('5 2', '6 1'), array('5 2', '6 1'), array('5 2', '6 1'), array('5 2', '6 1'), array('1')), 'the rights of a user');
}

function test_list_half_taxes()
{
	_test_list_half(<<<'PHP'
foreach (array('pg_tax_parts_put', 'pg_zone_taxes_delete', 'pg_zone_taxes_save', 'pg_order_tax_parts_save', 'pg_order_line_tax_parts_save') as $name) {
	if (strpos(test_list_rows_source('includes/fn/tax_parts.php'), 'function ' . $name . '(')) { eval(test_function('includes/fn/tax_parts.php', $name)); }
}
function pg_zone_taxes($id) { return array(); }
function pg_tax_parts_units($rate) { return (int) round($rate * 1000); }
function pg_tax_parts_rate_text($units) { return number_format($units / 1000, 3, '.', ''); }
function pg_tax_parts_of_lines($lines, $taxes, $step) { return array(5 => array(array('name' => 'A', 'rate' => '1.000', 'amount' => 1, 'position' => 0), array('name' => 'B', 'rate' => '2.000', 'amount' => 2, 'position' => 1))); }
function pg_order_tax_parts($id) { return db_items('SELECT * FROM order_tax_parts WHERE order_id = ' . (int) $id); }
$start = test_tables(array('tax_zone_taxes' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, tax_zone_id INT, name TEXT, rate TEXT, position INT', 'order_tax_parts' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, order_item_id INT, name TEXT, rate TEXT, amount INT, position INT'),
	array('tax_zone_taxes' => array(array(1, 7, 'GST', '5.000', 0), array(2, 7, 'PST', '7.000', 1), array(3, 8, 'VAT', '20.000', 0)),
		'order_tax_parts' => array(array(1, 9, 5, 'GST', '5.000', 50, 0), array(2, 9, null, 'GST', '5.000', 10, 0), array(3, 9, 6, 'GST', '5.000', 60, 0))));
$zone = test_lines('tax_zone_taxes', 'tax_zone_id, position, name, rate');
$order = test_lines('order_tax_parts', 'order_item_id, position, name, amount');
$parts = array(array('name' => 'A', 'rate' => '1.000', 'amount' => 1), array('name' => 'B', 'rate' => '2.000', 'amount' => 2));
echo json_encode(array(
	test_kept('tax_zone_taxes', 1, $start, function () { return pg_zone_taxes_save(7, array(array('name' => 'GST', 'rate' => '5'), array('name' => "Q'ST", 'rate' => '9.975'))); }, $zone),
	test_kept('order_tax_parts', 1, $start, function () use ($parts) { return pg_order_tax_parts_save(9, 5, $parts); }, $order),
	test_kept('order_tax_parts', 1, $start, function () use ($parts) { return pg_order_tax_parts_save(9, null, $parts); }, $order),
	test_kept('order_tax_parts', 1, $start, function () { return pg_order_line_tax_parts_save(9, array(5 => array()), array(5 => 3)); }, $order)));
PHP
	, array(array('7 0 GST 5.000', "7 1 Q'ST 9.975", '8 0 VAT 20.000'), array('NULL 0 GST 10', '5 0 A 1', '5 1 B 2', '6 0 GST 60'),
		array('NULL 0 A 1', 'NULL 1 B 2', '5 0 GST 50', '6 0 GST 60'), array('NULL 0 GST 10', '5 0 A 1', '5 1 B 2')), 'the named taxes');
}

function test_list_half_gift_card_recipients()
{
	_test_list_half(<<<'PHP'
class liveform {
	function get_field_value($name) { return $_POST[$name] ?? ''; }
	function check_field_error($name) { return false; }
	function mark_error($name, $text) { }
}
function pg_liveform_single_values($form, $names) { }
function validate_email_address($text) { return true; }
function validate_date($text) { return true; }
function prepare_form_data_for_input($text, $type) { return $text; }
function escape($text) { return e($text); }
function pg_order_gift_card_count($quantity) { return (int) $quantity; }
eval('?>' . test_list_rows_source('includes/fn/gift_card_recipients.php'));
$start = test_tables(array('order_item_gift_cards' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, order_item_id INT, quantity_number INT, from_name TEXT, recipient_email_address TEXT, message TEXT, delivery_date TEXT',
	'order_items' => 'id INT, order_id INT, product_id INT, quantity INT', 'products' => 'id INT, gift_card INT'),
	array('order_items' => array(array(5, 9, 1, 2)), 'products' => array(array(1, 1)), 'order_item_gift_cards' => array(array(1, 9, 5, 1, 'Ann', 'ann@example.test', 'Hi', ''), array(2, 9, 5, 2, 'Bob', 'bob@example.test', 'Yo', ''), array(3, 9, 6, 1, 'Cy', 'cy@example.test', '', ''))));
$_SESSION = array('ecommerce' => array('order_id' => 9));
// The message of the first card is not on the form.
foreach (array(1 => array('from_name' => "O'Neil", 'recipient_email_address' => 'n@example.test', 'delivery_date' => ''), 2 => array('from_name' => '', 'recipient_email_address' => 'm@example.test', 'message' => '', 'delivery_date' => '2099-05-06')) as $unit => $card) {
	foreach ($card as $column => $value) { $_POST["order_item_5_quantity_number_{$unit}_gift_card_$column"] = $value; }
}
$read = test_lines('order_item_gift_cards', 'order_id, order_item_id, quantity_number, from_name, recipient_email_address, message, delivery_date');
$form = function ($file) { return function () use ($file) {
	$order_item = array('id' => 5, 'gift_card' => 1, 'quantity' => 2);
	$new_quantity = 2;
	$order_submitted = false;
	$liveform = new liveform;
	eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');", '', test_block($file, 'if ($order_item[\'gift_card\'] == 1) {', '// Save the form data of the order item')));
}; };
$cart = function () { $oid = 9; eval(test_block('cart_action.php', '$_pg_gc_re ', "\n    }\n\n") . "\n    }\n"); };
echo json_encode(array(test_kept('order_item_gift_cards', 1, $start, $form('shopping_cart.php'), $read), test_kept('order_item_gift_cards', 1, $start, $form('express_order.php'), $read),
	test_kept('order_item_gift_cards', 0, $start, $cart, $read)));
PHP
	, array_fill(0, 3, array("9 5 1 O'Neil n@example.test Hi ", '9 5 2  m@example.test  2099-05-06', '9 6 1 Cy cy@example.test  ')), 'the recipients of a gift card');
}

function test_list_half_workspace_people()
{
	_test_list_half(<<<'PHP'
define('PG_DATA_SITE_NAMED', 1);
function pg_data_site_rules_text($rules) { return null; }
function pg_data_site_actions() { return array('view' => 1, 'add' => 2); }
function ws_event_contacts_ready() { return false; }
eval(test_function('includes/workspace/team_settings.php', 'ws_settings_department_replaced_where'));
$start = test_tables(array('ws_wtables' => 'id INT, site_rules TEXT', 'ws_wtable_site_people' => 'table_id INT, action INT, user_id INT, PRIMARY KEY (table_id, action, user_id)', 'user' => 'user_id INT',
	'ws_personal_plan_people' => 'plan_id INT, user_id INT, PRIMARY KEY (plan_id, user_id)', 'ws_event_people' => 'event_id INT, user_id INT, PRIMARY KEY (event_id, user_id)',
	'ws_events' => 'id INT, kind, scope, department_id, title, note, starts_at, ends_at, all_day',
	'ws_department_members' => 'department_id INT, user_id INT, is_lead INT, is_primary INT, PRIMARY KEY (department_id, user_id)'),
	array('ws_wtables' => array(array(7, '')), 'user' => array(array(1), array(2), array(3), array(4)), 'ws_events' => array(array_fill(0, 9, 7)),
	'ws_wtable_site_people' => array(array(7, 1, 1), array(7, 1, 2), array(7, 2, 2), array(8, 1, 1)),
	'ws_personal_plan_people' => array(array(7, 1), array(7, 2), array(8, 1)), 'ws_event_people' => array(array(7, 1), array(7, 2), array(8, 1)),
	'ws_department_members' => array(array(7, 1, 1, 1), array(7, 2, 0, 0), array(7, 4, 0, 1), array(8, 2, 0, 1), array(8, 3, 1, 1), array(7, 99, 0, 1))));
$site = function () { $table_id = 7; $sets = array(); $input = array('rules' => array(), 'levels' => array('view' => 1, 'add' => 1), 'people' => array('view' => array(2, 3), 'add' => array(4)));
	eval(test_block('includes/fn/data_site.php', '$text = pg_data_site_rules_text(', 'log_activity(lang(array(\'string\' => \'site access of workspace')); };
$plan = function ($visibility) { return function () use ($visibility) { $plan_id = 7; $people = array(2, 3); $clean = array('visibility' => $visibility);
	$text = test_block('includes/workspace/personal_plans.php', '$values .= $mail ? ', 'return array(\'ok\' => true, \'plan\' => ws_personal_plan_for_reader(');
	eval(substr($text, strpos($text, "\n    }\n") + 7)); }; };
$event = function () { $event_id = 7; $current = array('id' => 7); $people = array(2, 3); $kind = $scope = $title = $contact_set = ''; $department_id = $starts_at = $ends_at = $all_day = 0; $data = array();
	eval(test_block('includes/workspace/schedule.php', "if (\$current !== null) {\n        db(\"UPDATE ws_events SET", 'if (ws_meetings_ready() && ($event_id > 0))')); };
$department = function () { $department_id = 7; $team_ids = array(1, 2, 3, 4); $input = array('members' => array(1, 3), 'leads' => array(2), 'primary' => array(3));
	eval(test_block('includes/workspace/team_settings.php', '$leads = array_map(', 'ws_settings_own_departments_settle(array_merge(')); };
$out = array(test_kept('ws_wtable_site_people', 0, $start, $site, test_lines('ws_wtable_site_people', 'table_id, action, user_id')),
	test_kept('ws_personal_plan_people', 0, $start, $plan('people'), test_lines('ws_personal_plan_people', 'plan_id, user_id')),
	test_kept('ws_event_people', 0, $start, $event, test_lines('ws_event_people', 'event_id, user_id')),
	test_kept('ws_department_members', 1, $start, $department, test_lines('ws_department_members', 'department_id, user_id, is_lead, is_primary')));
$start(); $alone = $plan('nobody'); $alone();
$out[4] = db_values('SELECT plan_id FROM ws_personal_plan_people');
echo json_encode($out[4] == array(8) ? $out : array('error' => $out[4]));
PHP
	, array(array('7 1 2', '7 1 3', '7 2 4', '8 1 1'), array('7 2', '7 3', '8 1'), array('7 2', '7 3', '8 1'),
		array('7 1 0 1', '7 2 1 0', '7 3 0 1', '7 99 0 1', '8 2 0 1', '8 3 1 0')), 'the people of');
}
