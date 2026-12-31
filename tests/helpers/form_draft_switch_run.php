<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes a draft's form onto its live page over an SQLite store, once for
 * each road a draft goes live by, and prints as JSON what each left: the
 * live rows (name => stored switch, who wrote them), the lines of the activity log
 * and how often the stored texts were looked through. The writer of the
 * form itself (pg_cf_sync_page_form()) is a stand-in that adds the new
 * fields and leaves the switch of a stored one, as the real one does.
 * Page 20 is the draft, page 10 the live page.
 * Usage: php form_draft_switch_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_draft_db = null;
$pg_draft_log = array();
$pg_draft_asked = 0;
$pg_draft_drawn = array();

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ($text['vars'] as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}
function log_activity($message, $user = '') { $GLOBALS['pg_draft_log'][] = $message; }
function db($sql) { return $GLOBALS['pg_draft_db']->exec(str_replace('UNIX_TIMESTAMP()', '1000', $sql)) !== false; }
function db_items($sql) { return $GLOBALS['pg_draft_db']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS['pg_draft_db']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function pg_audit_copied($type, $to, $from) { }
function pg_multi_page_design_ready() { return false; }
function pg_page_tree_json($page_id) { return '{}'; }
function pg_schema_has($table, $column = '')
{
	// The store holds no text, so pg_tr_form_fields_saved() stops at asking it.
	if ($table === 'translation_uses') {
		$GLOBALS['pg_draft_asked']++;
		return false;
	}

	return in_array($column, array('translate_values', 'collection'), true);
}
function pg_cf_page_form_ready() { return true; }
function pg_cf_form_fields_has_column($column) { return false; }
function pg_cf_option_notes() { return array(); }
function pg_cf_option_list($options) { return (array) $options; }
function pg_cf_visitor_rules($rules, $type = '') { return (array) $rules; }
function pg_cf_rules_clean($rules, $type = '') { return (array) $rules; }
function pg_cf_field_kind($field) { return (string) $field['type']; }
function _pg_cf_page_form_widgets($page_id, $tree = null) { return array(array('id' => 1, 'tree' => array())); }
function _pg_cf_controls($tree, $page_id) { return $GLOBALS['pg_draft_drawn']; }
function _pg_cf_stamp_ids($widget, $page_id, $ids) { }
function pg_cf_load_page_fields($page_id)
{
	return array_map(function ($row) {
		return array('id' => (int) $row['id'], 'translate' => (int) $row['translate_values'], 'required' => false,
			'translate_on' => pg_tr_field_on($row['translate_values'], $row['office_use_only'], pg_tr_form_collects($row['page_id']))) + $row;
	}, db_items("SELECT id, page_id, name, label, type, office_use_only, translate_values FROM form_fields WHERE page_id = '" . (int) $page_id . "' ORDER BY id"));
}
function pg_cf_sync_page_form($page_id, $fields, $name, $user_id)
{
	foreach ($fields as $field) {
		if (!$field['id']) {
			db("INSERT INTO form_fields (page_id, form_type, name, label, type, office_use_only, translate_values, user) VALUES ('" . (int) $page_id . "', 'custom', '" . e($field['name']) . "', '" . e($field['label']) . "', '" . e($field['type']) . "', '" . (empty($field['office_use_only']) ? 0 : 1) . "', '" . (int) ($field['translate'] ?? 1) . "', '" . (int) $user_id . "')");
		}
	}
}

require PG_FUNCTIONS_DIR . '/includes/fn/translate.php';
require PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php';

/**
 * @param array[]  $draft name => array(switch of the row, switch the control says[, type[, staff only]])
 * @param array    $live  name => switch of the row, or array(it, staff only)
 * @param callable $write the road
 * @param int      $collection the page that is a collection, 0 for none
 */
function pg_draft_run($draft, $live, $write, $collection = 0)
{
	global $pg_draft_db, $pg_draft_log, $pg_draft_asked, $pg_draft_drawn;

	$pg_draft_db = new PDO('sqlite::memory:');
	$pg_draft_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pg_draft_db->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, label TEXT, type TEXT, office_use_only INT DEFAULT 0, translate_values INT, user INT DEFAULT 0, timestamp INT DEFAULT 0)');
	$pg_draft_db->exec('CREATE TABLE custom_form_pages (page_id INT, form_name TEXT, collection INT)');
	$pg_draft_db->exec("INSERT INTO custom_form_pages VALUES (10, 'Contact', " . (($collection === 10) ? 1 : 0) . "), (20, 'Contact[1]', " . (($collection === 20) ? 1 : 0) . ')');
	$pg_draft_db->exec('CREATE TABLE page (page_id INT, page_name TEXT)');
	$pg_draft_db->exec("INSERT INTO page VALUES (10, 'contact'), (20, 'contact-draft')");
	$pg_draft_log = array();
	$pg_draft_asked = 0;
	$pg_draft_drawn = array();

	foreach ($live as $name => $on) {
		list($on, $staff) = is_array($on) ? $on : array($on, 0);
		db("INSERT INTO form_fields (page_id, form_type, name, label, type, office_use_only, translate_values) VALUES (10, 'custom', '" . e($name) . "', '" . e(ucfirst($name)) . "', 'text box', '$staff', '$on')");
	}

	foreach ($draft as $name => $field) {
		$type = $field[2] ?? 'text box';
		$staff = $field[3] ?? 0;
		db("INSERT INTO form_fields (page_id, form_type, name, label, type, office_use_only, translate_values) VALUES (20, 'custom', '" . e($name) . "', '" . e(ucfirst($name)) . "', '$type', '$staff', '$field[0]')");
		$pg_draft_drawn[] = array('id' => 0, 'name' => $name, 'label' => ucfirst($name), 'type' => $type, 'required' => false, 'translate' => $field[1], 'office_use_only' => $staff);
	}

	$write();

	$rows = array();

	foreach (db_items("SELECT name, translate_values, user FROM form_fields WHERE page_id = 10 ORDER BY id") as $row) {
		$rows[$row['name']] = array((int) $row['translate_values'], (int) $row['user']);
	}

	return array('rows' => $rows, 'log' => $pg_draft_log, 'asked' => $pg_draft_asked,
		'draft' => array_map('intval', db_values('SELECT translate_values FROM form_fields WHERE page_id = 20 ORDER BY id')));
}

// closed: closed in the draft; opened: opened there; fresh, late: only the
// draft has them, and their control says the opposite of their row.
$draft = array('closed' => array(0, 1), 'opened' => array(1, 0), 'same' => array(1, 1), 'fresh' => array(0, 1), 'late' => array(1, 0));
$live = array('closed' => 1, 'opened' => 0, 'same' => 1);
$known = array_intersect_key($draft, $live);

// Fields only staff see, on both pages; new: on the draft alone.
$staff = array('shut' => array(0, 1, 'text box', 1), 'opened' => array(2, 1, 'text box', 1), 'plain' => array(1, 1, 'text box', 1),
	'own' => array(1, 1, 'text box', 1), 'new' => array(1, 1, 'text box', 1), 'new_open' => array(2, 1, 'text box', 1));
$staff_live = array('shut' => array(2, 1), 'opened' => array(1, 1), 'plain' => array(1, 1), 'own' => array(2, 1));

echo json_encode(array(
	// What a release bundle and an experiment's winner call.
	'bundle'     => pg_draft_run($draft, $live, function () { pg_page_copy_onto_live(20, 10, 3); }),
	'nobody'     => pg_draft_run($draft, $live, function () { pg_page_copy_onto_live(20, 10, 0); }),
	'experiment' => pg_draft_run($draft, $live, function () { pg_page_copy_form_onto(20, 10, 0, true); }),
	// The same fields on both pages: the form itself is not written.
	'known'      => pg_draft_run($known, $live, function () { pg_page_copy_onto_live(20, 10, 3); }),
	'nothing'    => pg_draft_run(array('same' => array(1, 1)), array('same' => 1), function () { pg_page_copy_onto_live(20, 10, 3); }),
	// A pick list's row says 1 for want of a switch, not because it was opened.
	'type'       => pg_draft_run(array('opened' => array(1, 1, 'pick list')), array('opened' => 0), function () { pg_page_copy_onto_live(20, 10, 3); }),
	'staff'      => pg_draft_run($staff, $staff_live, function () { pg_page_copy_onto_live(20, 10, 3); }),
	// The live page's own setting counts, not the draft's.
	'staff_live_collection'  => pg_draft_run($staff, $staff_live, function () { pg_page_copy_onto_live(20, 10, 3); }, 10),
	'staff_draft_collection' => pg_draft_run($staff, $staff_live, function () { pg_page_copy_onto_live(20, 10, 3); }, 20),
	// A page taken back out of a bundle names itself twice.
	'taken_back' => pg_draft_run($draft, $live, function () { pg_page_copy_form_onto(10, 10, 3); }),
));
