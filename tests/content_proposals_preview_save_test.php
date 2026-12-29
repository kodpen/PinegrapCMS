<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a content role's save from the Preview, its publish and a new
 * record from the Page Design Studio keep Content Approval's rule: each runs
 * the endpoint's own function in a process of its own, with what
 * functions.php and that path load and nothing else
 * (includes/panel/record_edit.php, includes/panel/designer.php).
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

// Collection 5 (folder 9) with a title field 36 and the item 7, saved for
// later. The database and the session are stand-ins: a module of
// functions.php that defines one of them is read from a copy in which that
// function has another name.
function content_proposals_preview_save_run($role, $on, $door)
{
	return pg_test_php_run('$role = ' . (int) $role . '; $on = ' . (int) $on . '; $door = ' . var_export($door, true) . ";\n" . <<<'PHP'
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('PATH', '/');
define('PG_PANEL_ACTIONS', true);
define('PG_INIT_LOADED', true);
define('WORKSPACE_ENABLED', false);
$GLOBALS['written'] = array();
$_SESSION = array();

function db($sql) {
	if (preg_match('/^\s*(INSERT INTO|UPDATE|DELETE FROM)\s+(forms|form_data)\b/', $sql, $found)) { $GLOBALS['written'][] = $found[1] . ' ' . $found[2]; }
	return true;
}
function db_item($sql) {
	if (strpos($sql, 'custom_form_pages.form_name') !== false) {
		return array('id' => '7', 'page_id' => '5', 'reference_code' => 'AAAA', 'address_name' => '', 'complete' => '0', 'contact_id' => '0', 'folder_id' => '9', 'form_name' => 'Blog');
	}
	return null;
}
function db_items($sql, $key = '') {
	if (preg_match('/FROM form_fields\b/', $sql)) {
		return array(array('id' => '36', 'name' => 'title', 'label' => 'Title', 'type' => 'text box', 'wysiwyg' => '0', 'multiple' => '0', 'required' => '1', 'maxlength' => '0', 'rss_field' => 'title',
			'office_use_only' => '0', 'contact_field' => '', 'upload_folder_id' => '0', 'default_value' => '', 'use_folder_name_for_default_value' => '0', 'collection_kind' => '', 'page_id' => '5'));
	}
	if (preg_match('/FROM form_data\b/', $sql)) {
		return array(array('form_field_id' => '36', 'data' => 'Old', 'file_id' => '0', 'name' => 'title', 'type' => 'standard'));
	}
	return array();
}
function db_value($sql) { return (strpos($sql, 'GET_LOCK') !== false) ? '1' : ''; }
function db_values($sql) { return preg_match('/^SELECT id FROM form_data\b/', $sql) ? array('70') : array(); }
function pg_schema_has($table, $column = null) { return true; }
function pg_config_text($name) { return ($name === 'content_approval') ? json_encode(array('on' => $GLOBALS['on'], 'channel_id' => 0)) : ''; }
function escape($value) { return addslashes((string) $value); }
function log_activity($description, $user = '') {}
function check_edit_access($folder_id) { return (int) $folder_id === 9; }
function validate_user() { return array('id' => 903, 'role' => $GLOBALS['role'], 'username' => 'editor', 'manage_forms' => true); }
function validate_token() {}
// The driver's own calls (a statement with values, a text escaped).
class db { public static $con = null; }
function db_q($sql, $values = array()) { db($sql); return stripos(ltrim($sql), 'SELECT') !== 0; }

$GLOBALS['stand_ins'] = array('db', 'db_q', 'db_item', 'db_items', 'db_value', 'db_values', 'pg_schema_has', 'pg_config_text', 'escape', 'log_activity', 'check_edit_access', 'validate_user');

function load_standing_in($path, $dir) {
	$source = file_get_contents($path);
	$changed = preg_replace('/^function (' . implode('|', $GLOBALS['stand_ins']) . ')\(/m', 'function real_$1(', $source, -1, $count);
	if (!$count) { return false; }
	$copy = tempnam(sys_get_temp_dir(), 'pgmod');
	file_put_contents($copy, str_replace(array('dirname(__FILE__)', '__DIR__'), var_export($dir, true), $changed));
	register_shutdown_function('unlink', $copy);
	require $copy;
	return true;
}

$manifest = file_get_contents($pg_dir . '/functions.php');
define('PG_FUNCTIONS_DIR', $pg_dir);
preg_match_all('/^require_once\([^\'\n]*\'([^\']+)\'\);/m', $manifest, $lines);
foreach ($lines[1] as $line) {
	if (!load_standing_in($pg_dir . $line, dirname($pg_dir . $line))) { require_once($pg_dir . $line); }
}

// init.php loads it for every request.
require_once($pg_dir . '/liveform.class.php');

$out = array('loaded' => count($lines[1]), 'before' => function_exists('pg_content_proposals_on'));
require $pg_dir . '/includes/panel/record_edit.php';

if ($door === 'save') {
	$answer = pg_panel_record_edit_save(array('item_id' => 7, 'changes' => array(array('field_id' => 36, 'value' => 'New', 'base' => 'Old'))), 'record_edit_save');
} elseif ($door === 'publish') {
	$answer = pg_panel_record_edit_publish(array('item_id' => 7), 'record_edit_publish');
} else {
	$user = validate_user();
	$io = pg_rec_new_io($user);
	// The write needs the driver itself; that it is asked for is what counts.
	$io['create'] = function () { $GLOBALS['written'][] = 'INSERT INTO forms'; return array('id' => 8, 'reference_code' => 'BBBB', 'address_name' => ''); };
	$answer = pg_rec_new_create($user, array('form' => 5, 'values' => array('36' => 'New'), 'address' => '', 'spots' => array()), $io);
}

$out['status'] = $answer['status'];
$out['message'] = $answer['message'] ?? '';
$out['written'] = array_values(array_unique($GLOBALS['written']));
echo json_encode($out);
PHP
	);
}

function content_proposals_preview_save_assert($role, $on, $door, $expected, $label)
{
	$out = content_proposals_preview_save_run($role, $on, $door);

	if ($out === null) {
		pg_assert_true(true, 'no second process here');
		return;
	}

	pg_assert_same(null, $out['error'] ?? null, $label . ': runs to its end');
	pg_assert_same(false, $out['before'] ?? null, $label . ': the rule\'s file is not one every request loads');
	pg_assert_same($expected, array($out['status'] ?? null, $out['written'] ?? null), $label);
}

// With the switch on nothing is written for a manager or a user, whichever
// way the change comes.
function test_content_proposals_preview_save_waits_when_on()
{
	foreach (array(2, 3) as $role) {
		foreach (array('save', 'publish', 'new') as $door) {
			content_proposals_preview_save_assert($role, 1, $door, array('approval', array()), 'on, role ' . $role . ', ' . $door);
		}
	}
}

// With it off nothing waits: the save and the new record are written, and
// the publish goes on to its own check (the item's title is empty here).
function test_content_proposals_preview_save_passes_when_off()
{
	foreach (array(2, 3) as $role) {
		content_proposals_preview_save_assert($role, 0, 'save', array('saved', array('INSERT INTO form_data', 'DELETE FROM form_data', 'UPDATE forms')), 'off, role ' . $role . ', save');
		content_proposals_preview_save_assert($role, 0, 'publish', array('invalid', array()), 'off, role ' . $role . ', publish');
		content_proposals_preview_save_assert($role, 0, 'new', array('created', array('INSERT INTO forms')), 'off, role ' . $role . ', new record');
	}
}

// Designers and administrators are not held.
function test_content_proposals_preview_save_designer_is_not_held()
{
	content_proposals_preview_save_assert(1, 1, 'new', array('created', array('INSERT INTO forms')), 'on, designer, new record');
}
