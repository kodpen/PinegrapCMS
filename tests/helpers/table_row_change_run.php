<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a change of a data table's row (kind table_row) from what an assistant
 * sends to what is written, without a database, for
 * tests/workspace_ai_table_row_cells_test.php: the proposing, the comparing,
 * the check of the cells and the write are the real ones of changes.php,
 * product_reach_fields.php, ai_ws_kinds.php and wtables.php; the table, its
 * one row and who may do what are $world. A process of its own, as the test
 * runner has the real readers.
 *
 * The script given is PHP with the functions propose() and apply() below; it
 * returns a value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
require_once(__DIR__ . '/function_text.php');

date_default_timezone_set('Europe/Istanbul');
$world = array(
	'zone'    => 'America/New_York',
	'write'   => true,       // whether the person may change the table
	'columns' => array(
		'11' => array('name' => 'Customer', 'type' => 'text', 'options' => array()),
		'12' => array('name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'New'), array('key' => 's2', 'label' => 'Won')))),
		'13' => array('name' => 'Order', 'type' => 'link', 'options' => array()),
		'14' => array('name' => 'Weight', 'type' => 'number', 'options' => array('decimals' => 2)),
		'15' => array('name' => 'Price', 'type' => 'money', 'options' => array('currency' => 'TRY')),
		'16' => array('name' => 'Paid', 'type' => 'checkbox', 'options' => array()),
		'17' => array('name' => 'Owner', 'type' => 'person', 'options' => array()),
		'18' => array('name' => 'Total', 'type' => 'formula', 'options' => array()),
		'19' => array('name' => 'Note', 'type' => 'text', 'options' => array()),
	),
	'cells'   => array('11' => 'Acme', '12' => 's1', '13' => array('kind' => 'order', 'id' => 5), '15' => 125000, '17' => 3),
);
$sent = null;              // the cells the store was given, by column id

function lang($text)
{
	$vars = is_array($text) ? (array) ($text['vars'] ?? array()) : array();
	$text = is_array($text) ? $text['string'] : $text;

	foreach ($vars as $at => $var) {
		$text = str_replace('{var:' . ($at + 1) . '}', (string) $var, $text);
	}

	return $text;
}

function db_value($sql) { return (strpos($sql, 'SELECT timezone FROM user') === 0) ? $GLOBALS['world']['zone'] : ((strpos($sql, 'SELECT table_id FROM ws_wtable_rows') === 0) ? 4 : null); }
function db_item($sql) { return null; }
function db_items($sql) { return array(); }
function ws_changes_ready() { return true; }
function ws_wtables_ready() { return true; }
function ws_wtable($id) { return ((int) $id === 4) ? array('id' => 4, 'name' => 'Customers', 'user_id' => 9) : null; }
function ws_wtable_columns($id) { return ((int) $id === 4) ? $GLOBALS['world']['columns'] : array(); }
function ws_wtable_access($viewer, $table) { return $GLOBALS['world']['write'] ? 'edit' : 'view'; }
function ws_wtable_row_label($row) { return (string) $row['id']; }
function ws_wtable_row_create_check($viewer, $table, $input) { return ws_wtable_row_cells_check($GLOBALS['world']['columns'], $input['cells']); }
function ws_wtable_row_update_check($viewer, $table, $row, $input) { return ws_wtable_row_cells_check($GLOBALS['world']['columns'], $input['cells']); }
function ws_wtable_row($table_id, $id) { return array('id' => (int) $id, 'table_id' => (int) $table_id, 'revision' => 1); }

function ws_wtable_row_update($viewer, $table, $row, $input)
{
	$checked = ws_wtable_row_update_check($viewer, $table, $row, $input);

	if ($checked['ok']) {
		$GLOBALS['sent'] = $checked['cells'];
		$GLOBALS['world']['cells'] = ws_wtable_cells_merge($GLOBALS['world']['columns'], $GLOBALS['world']['cells'], $checked['cells']);
	}

	return $checked + array('row_id' => (int) $row['id']);
}

function ws_people($ids) { return array_intersect_key(array(3 => array('id' => 3, 'name' => 'Ada Example')), array_flip($ids)); }
function ws_person_name($id) { return ws_people(array($id))[$id]['name'] ?? ''; }
function ws_plain_text($viewer, $text) { return str_replace('<#order:5>', 'Order 5005', $text); }
function pg_number_separators() { return array('decimal' => '.', 'thousands' => ','); }
function pg_schema_has($table, $column = '') { return true; }

// The kind as ws_ai_wk_kinds() makes it.
function ws_change_types()
{
	return array('table_row' => array('label' => 'Table row', 'right' => '', 'tag' => '', 'actions' => array('create', 'update'), 'required' => array('table_id'), 'names' => array('__label'), 'create_reversible' => true,
		'fields' => array('cells' => array('answers', array(50, 4000), 'Cells', '__cells')), 'create' => array('table_id' => array('int', array(1, 2147483647), 'Table', ''))),
		'own_status' => array('label' => 'Your status', 'right' => '', 'tag' => '', 'actions' => array('create'), 'required' => array('kind'), 'names' => array(),
			'fields' => array('kind' => array('enum', array('busy', 'out', 'clear'), 'Status', ''), 'note' => array('text', 80, 'Note', ''), 'end' => array('enum', array('1h', '4h'), 'Clear after', ''), 'until' => array('datetime', 0, 'Until', ''))),
		'plan_item' => array('label' => 'Plan item', 'right' => '', 'tag' => '', 'actions' => array('create'), 'required' => array('start_date'), 'names' => array('title'),
			'fields' => array('kind' => array('enum', array('meeting', 'leave', 'holiday'), 'Kind', 'kind'), 'title' => array('text', 255, 'Title', 'title'), 'start_date' => array('date', 0, 'Start date', ''), 'all_day' => array('bool', 0, 'All day', ''),
				'start_time' => array('text', 5, 'Start time', ''), 'end_time' => array('text', 5, 'End time', ''))));
}

function ws_change_viewer_for_id($id) { return array('id' => (int) $id, 'role' => 3, 'member' => true); }
function ws_change_record($type, $id) { return ((int) $id === 7) ? ws_ai_wk_record_of($type, array('id' => 7, 'table_id' => 4, 'revision' => 1, 'cells' => json_encode($GLOBALS['world']['cells']))) : null; }
function ws_change_allowed($viewer, $type, $id = 0) { return true; }
function ws_change_check($viewer, $type, $action, $record, $values) { return ($type !== 'table_row') ? '' : ws_ai_wk_check($viewer, $type, $action, $record, $values); }
function ws_change_create_check($type, $list) { return ''; }
function ws_change_item_moved($type, $item, $record) { return false; }
function ws_change_job_pictures($change) { return false; }
function ws_change_record_name($type, $record) { return ''; }
function ws_change_choices_load($type) { return array(); }
function ws_change_binned($type) { return true; }
function ws_change_person_only($type, $types = null) { return false; }
function ws_change_erp_readonly_refusal($asker, $type) { return ''; }
function ws_plain_fields_worded($asker, $type, $record, $fields, $allowed) { return $fields; }
function ws_assist_tr_kinds() { return array(); }
function ws_ai_pk_own_kinds() { return array(); }
function ws_ai_tw_record_of($type, $row) { return $row; }
function ws_ai_bk_record_of($type, $row) { return $row; }
function ws_ai_tk_record_of($type, $row) { return $row; }

define('WS_CHANGES_PER_ANSWER', 10);
$there = array('changes' => array('ws_changes_input', 'ws_change_apply_record_check', 'ws_change_decision_text'), 'product_reach_fields' => array('ws_pf_pair', 'ws_pf_now'),
	'ai_ws_kinds' => array('ws_ai_wk_check', 'ws_ai_wk_table_words', 'ws_ai_wk_record_of', 'ws_change_write_table_row'), 'wtables' => array('ws_wtable_row_cells_check', 'ws_wtable_cells_merge'),
	'wtable_screen' => array('ws_wtable_screen_refusal_text', 'ws_wtable_screen_cell_text'), 'wtable_rows' => array('ws_wtable_cells_refusal'), 'wtable_links' => array(), 'wtable_import' => array('ws_wtable_import_number'),
	'change_difference' => array(), 'change_names' => array(), 'change_fields' => array(), 'change_moves' => array(), 'record_ai' => array('ws_record_ai_cells'),
	'ai_plan_kinds' => array('ws_ai_pk_sent'), 'change_booking_move' => array('ws_change_local_moment'), 'frame' => array('ws_person_status_zone_name'));
// What those call in other files.
$named = array(
	'includes/fn/core.php' => array('pg_is_whole_number', 'pg_timezone_person'),
	'includes/workspace/change_order_documents.php' => array('ws_order_money_actions'),
	'includes/workspace/change_new.php' => array('ws_change_new_name'),
	'includes/fn/import_cell.php' => array('pg_import_cell_number', 'pg_import_cell_minus'),
	'includes/workspace/calc.php' => array('ws_calc_decimal_comma'),
	'includes/fn/duration_field.php' => array('pg_duration_answer'),
	'includes/fn/collections.php' => array('pg_coll_field_kinds'),
	'includes/workspace/change_picture.php' => array('ws_cp_types'),
	'includes/workspace/change_plain_fields.php' => array('ws_plain_fields_refusal'),
	'includes/workspace/kind_tags.php' => array('ws_answer_tags_said'),
	'includes/workspace/answer_fields.php' => array('ws_answers_now'),
	'includes/workspace/change_binned.php' => array('ws_change_binned_refusal', 'ws_change_bin_tables'),
	'includes/workspace/answer_inner.php' => array('ws_answer_inner_said'),
	'includes/workspace/refs.php' => array('ws_token_types_pattern'),
	'includes/fn/name_search.php' => array('pg_name_search_column'),
	'includes/workspace/change_record_title.php' => array('ws_change_form_known'),
	'includes/workspace/wtable_rollup.php' => array('ws_wtable_joined_type'),
);

foreach ($there as $file => $names) {
	$at = 'includes/workspace/' . $file . '.php';
	$named[$at] = array_merge($named[$at] ?? array(), $names);
}

pg_test_functions_define($named, '', function ($code) {
	return preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);
}, $argv[1]);

// What an assistant proposes for row 7: the fields kept, or the refusal.
function propose($cells, $create = false)
{
	$checked = ws_changes_input(array(array('type' => 'table_row', 'reason' => 'x') + ($create
		? array('action' => 'create', 'fields' => array('table_id' => 4, 'cells' => $cells))
		: array('action' => 'update', 'id' => 7, 'fields' => array('cells' => $cells)))), 1, 3);

	return $checked['ok'] ? json_decode(is_array($checked['rows'][0]['fields']) ? json_encode($checked['rows'][0]['fields']) : $checked['rows'][0]['fields'], true) : $checked['error'];
}

// What is kept of a new record of another kind, field => value, or the refusal.
function propose_new($type, $fields)
{
	$checked = ws_changes_input(array(array('type' => $type, 'action' => 'create', 'reason' => 'x', 'fields' => $fields)), 1, 3);
	$kept = $checked['ok'] ? $checked['rows'][0]['fields'] : $checked['error'];

	return $checked['ok'] ? array_column(is_array($kept) ? $kept : json_decode($kept, true), 'to', 'name') : $kept;
}

// The press on what propose() gave: ok or the refusal.
function apply($fields)
{
	if (!is_array($fields)) {
		return $fields;
	}

	$viewer = ws_change_viewer_for_id(1);
	$checked = ws_change_apply_record_check($viewer, array('record_type' => 'table_row', 'action' => 'update', 'record_id' => 7, 'fields' => json_encode($fields)));

	if (!$checked['ok']) {
		return $checked['error'];
	}

	$done = ws_change_write_table_row($viewer, 'update', $checked['record'], $checked['values']);

	return $done['ok'] ? 'ok' : $done['error'];
}

$scene = function () use ($argv) {
	return eval($argv[1]);
};
$out = $scene();
echo json_encode(array('out' => $out, 'sent' => $sent, 'cells' => $world['cells']));
