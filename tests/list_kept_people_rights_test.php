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
