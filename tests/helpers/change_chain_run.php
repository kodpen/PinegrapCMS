<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a chain of proposed changes over a database in memory and prints what
 * the script it is given returns as JSON, for
 * tests/workspace_change_chain_apply_test.php and
 * tests/workspace_change_chain_doors_test.php: the real proposing, storing,
 * checking and applying (change_chain*.php and what they call in changes.php
 * and change_new.php) over a catalogue of a few kinds. A process of its own,
 * as the test runner has the real readers and writers.
 *
 * The script is PHP with $me, the person who asks, and the functions
 * propose(), press(), steps() and alter() below; it returns a value.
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
define('DB_DATABASE', 'test');
define('DB_HOST', 'here');
require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

class db { public static $con = null; }

$locks = array();
$did = array();      // what was written, in order
$told = array();     // the lines posted
$log = array();
$rights = array();   // kind => false: a right taken away
$holds = array();    // the rights to modules of whoever asks and presses
$fails = array();    // kind.action => the writer's refusal
$kinds = array();    // kinds a scene adds, each with check(record, values) and write(record, values) where it has its own
$die_in = '';        // kind.action whose write ends the request half way
$affected = 0;
$cards = null;       // what ws_changes_map() answers, a function of its ids
$work = array();     // request => its work file

// A folder two processes of a test share: the database and the named locks
// are files in it. The one that finds no database makes it.
$shared = (string) ($argv[2] ?? '');
$made = ($shared !== '') && is_file($shared . '/site.db');
$pdo = pg_test_sqlite(array(
	'IF' => function ($if, $then, $else) { return $if ? $then : $else; },
	'GET_LOCK'     => function ($name) use ($shared) {
		if ($shared !== '') {
			$held = fopen($shared . '/' . md5($name) . '.lock', 'c');

			if (!flock($held, LOCK_EX | LOCK_NB)) { return 0; }

			$GLOBALS['locks'][$name] = $held;

			return 1;
		}

		if (isset($GLOBALS['locks'][$name])) { return 0; } $GLOBALS['locks'][$name] = 1; return 1; },
	'RELEASE_LOCK' => function ($name) { unset($GLOBALS['locks'][$name]); return 1; },
), ($shared !== '') ? $shared . '/site.db' : '');
$pdo->setAttribute(PDO::ATTR_TIMEOUT, 10);

if (!$made) {
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INT DEFAULT 0, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, task_id INT DEFAULT 0, requested_by INT DEFAULT 0,
	record_type TEXT DEFAULT '', action TEXT DEFAULT 'update', record_id INT DEFAULT 0, fields TEXT, reason TEXT DEFAULT '', snapshot TEXT, status TEXT DEFAULT 'pending', error TEXT DEFAULT '', decided_by INT DEFAULT 0,
	decided_at INT DEFAULT 0, decision_message_id INT DEFAULT 0, created_at INT DEFAULT 0, assist_job_id INT DEFAULT 0, applied_by_kind TEXT DEFAULT '', chain_id INT DEFAULT 0, chain_position INT DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, requested_by INT DEFAULT 0, status TEXT DEFAULT 'answered', reply_message_id INT DEFAULT 0)");
$pdo->exec("INSERT INTO ws_ai_requests (id, requested_by, reply_message_id) VALUES (1, 1, 9)");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, locked INT DEFAULT 0)");
$pdo->exec("CREATE TABLE records (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT, title TEXT DEFAULT '', status TEXT DEFAULT 'complete', place TEXT DEFAULT '', order_id INT DEFAULT 0)");
$pdo->exec("INSERT INTO records (id, kind, title, status) VALUES (7, 'order', 'A', 'complete'), (8, 'order', 'Other', 'complete'), (9, 'order', 'Gone', 'cancelled')");
$pdo->exec("CREATE VIEW orders AS SELECT id, status, 'local' AS type FROM records WHERE kind = 'order'");
}

$stock = array('here' => 0, 'sent' => 0); // what a cancelled order offers to put back
function pg_order_cancel_stock_offer($id) { return $GLOBALS['stock']; }

// The shop has no content rules (content_rules.php): nothing waits for them.
function ws_content_rules_stamp($request, $row) { return $row['snapshot']; }
function ws_content_rules_marked($change) { return false; }
function ws_flow_unread_turned_on($row) { return ''; }

// A step of a chain is no twin of a card (change_twins.php): nothing to close.
function ws_change_twins_stored($request) {}
function ws_change_twins_done($row, $record_id = 0) {}

function e($text) { return str_replace("'", "''", (string) $text); }

function db_q($sql, $params = array())
{
	global $pdo, $affected;
	$sql = str_replace('START TRANSACTION', 'BEGIN', $sql);

	try {
		$done = $pdo->prepare($sql);
		$done->execute($params);
	} catch (PDOException $error) {
		$GLOBALS['log'][] = 'SQL ' . $error->getMessage();

		return false;
	}

	$affected = $done->rowCount();

	return $done;
}

function db($sql) { return db_q($sql) !== false; }
function db_items($sql) { $done = db_q($sql); return $done ? $done->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function insert_id() { return (int) $GLOBALS['pdo']->lastInsertId(); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) $text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function h($text) { return htmlspecialchars((string) $text); }

function ws_change_enum_label($type, $value) { return $value; }

function ws_change_types()
{
	return $GLOBALS['kinds'] + array(
		// An order that is cancelled takes no change until it is open again.
		'order'   => array('label' => 'Order', 'tag' => 'order', 'actions' => array_merge(array('update'), ws_order_document_actions()), 'names' => array('title'), 'fields' => array(
			'title'  => array('text', 50, 'Title', 'title'),
			'status' => array('text', 50, 'Status', 'status'),
			'place'  => array('text', 50, 'Place', 'place'),
			'address_id' => array('int', 10, 'Shipping address', ''),
		) + ws_order_money_fields(), 'lifts' => array('update' => array('order_cancelled' => array('status', array('complete')), 'order_open' => array('status', array('cancelled'))), 'invoice' => array('no_invoice' => true)), 'choices' => array(
			'tell' => array('form' => 'switch', 'actions' => array('update'), 'label' => 'Tell them'),
			'sure' => array('form' => 'tick', 'actions' => array('update'), 'label' => 'I counted it'),
		)),
		'visit'   => array('label' => 'Visit', 'tag' => 'visit', 'actions' => array('create', 'update', 'delete'), 'names' => array('title'), 'fields' => array(
			'title' => array('text', 50, 'Title', 'title'),
			'order' => array('ids', 'order', 'Order', 'order_id'),
			'place' => array('text', 50, 'Place', 'place'),
		)),
		'note'    => array('label' => 'Note', 'tag' => '', 'actions' => array('create'), 'names' => array('title'), 'fields' => array(
			'title' => array('text', 200, 'Title', 'title'),
			'visit' => array('ids', 'visit', 'Visit', 'order_id'),
		)),
		// Its short_description is the box "Product Name" (change_fields.php).
		'product' => array('label' => 'Product', 'tag' => 'product', 'actions' => array('create', 'update', 'delete'), 'names' => array('title'), 'fields' => array(
			'short_description' => array('text', 100, 'Product Name', 'title'),
			'full_description'  => array('text', 500, 'Full Description', 'place'),
			'order'             => array('ids', 'order', 'Order', 'order_id'),
		)),
		'task'    => array('label' => 'Task', 'tag' => 'task', 'actions' => array('create', 'update'), 'names' => array('title'), 'fields' => array(
			'title'       => array('text', 200, 'Title', 'title'),
			'description' => array('long', 5000, 'Description', 'place'),
		)),
		'secret'  => array('label' => 'Secret', 'tag' => '', 'actions' => array('update', 'create'), 'person_only' => true, 'names' => array('title'), 'fields' => array('title' => array('text', 50, 'Title', 'title'))),
		'receipt' => array('label' => 'Receipt', 'tag' => '', 'actions' => array('create'), 'names' => array('title'), 'fields' => array('direction' => array('text', 50, 'Direction', 'place'), 'order' => array('ids', 'order', 'Order', 'order_id'))),
	);
}

function ws_change_record($type, $id)
{
	// A scene's kind may read its record itself.
	if (isset($GLOBALS['kinds'][$type]['record'])) {
		return $GLOBALS['kinds'][$type]['record']((int) $id);
	}

	return db_item("SELECT * FROM records WHERE kind = '" . e($type) . "' AND id = " . (int) $id);
}

function ws_change_allowed($viewer, $type, $id = 0) { return $GLOBALS['rights'][$type] ?? true; }
function ws_change_viewer_for_id($id) { return array('id' => (int) $id, 'role' => 0, 'member' => true) + $GLOBALS['holds']; }
function ws_change_person_only($type, $types = null) { return !empty(ws_change_types()[$type]['person_only']); }
function ws_change_binned($type) { return $type !== 'visit'; }
function ws_change_fields_for($kind, $action) { return $kind['fields'] + (($action === 'create') ? ($kind['create'] ?? array()) : array()); }
function ws_change_fields_off_card($kind, $action) { return $kind['fields']; }
function ws_change_field($kind, $name) { return $kind['fields'][$name] ?? $kind['create'][$name] ?? null; }
function ws_change_value_refusal($field, $value, $label) { return $label . ' refused'; }
function ws_change_record_name($type, $record) { return (string) ($record['title'] ?? ''); }
function ws_change_show($type, $name, $value, $most) { return is_array($value) ? implode(' ', $value) : (string) $value; }
function ws_change_create_check($type, $list) { return ''; }
function ws_change_delete_blocked($type, $record) { return ''; }
function ws_change_erp_readonly_refusal($asker, $type) { return empty($asker['reads']) ? '' : 'Read only.'; }
function ws_change_row_tier($row, $types = null) { return ($row['record_type'] === 'visit') ? 3 : 2; }
function ws_change_erased($row) { return false; }
define('WS_TIER_REVERSIBLE', 2);
define('WS_TIER_IRREVERSIBLE', 3);

function ws_change_value($field, $value)
{
	// The records a task is linked to, where a scene takes their reader.
	if ($field[0] === 'task_refs') {
		return ws_task_whole_refs($value);
	}

	// An object, kept as its text where a scene has such a field.
	if ($field[0] === 'object') {
		return (is_array($value) && $value) ? (string) json_encode($value) : null;
	}

	if ($field[0] !== 'ids') {
		return is_scalar($value) ? trim((string) $value) : null;
	}

	$ids = array_values(array_filter(array_map('intval', is_array($value) ? $value : explode(',', (string) $value))));

	foreach ($ids as $id) {
		// A scene may keep the rows of a kind in the product's own table.
		$table = $GLOBALS['tables'][$field[1]] ?? '';

		if (($table !== '') ? !db_item("SELECT id FROM " . $table . " WHERE id = " . $id) : !ws_change_record($field[1], $id)) {
			return null;
		}
	}

	return $ids;
}

function ws_change_current_value($field, $record)
{
	$value = $record[$field[3]] ?? '';

	if (is_array($value)) {
		return $value;
	}

	return ($field[0] === 'ids') ? array_values(array_filter(array((int) $value))) : (string) $value;
}

function ws_change_check($viewer, $type, $action, $record, $values)
{
	if (!ws_change_allowed($viewer, $type, (int) ($record['id'] ?? 0))) {
		return 'No right to ' . $type . '.';
	}

	if (isset($GLOBALS['kinds'][$type]['check'])) {
		return $GLOBALS['kinds'][$type]['check']($record, $values, $action);
	}

	if (ws_order_document_is($type, $action)) {
		return ws_order_documents_check($viewer, $action, $record, $values);
	}

	if (($type === 'order') && ($record['status'] === 'cancelled') && !isset($values['status'])) {
		return 'The order is cancelled.';
	}

	return (($values['title'] ?? '') === 'never') ? 'Never that title.' : '';
}

function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false, $set = array())
{
	$at = $type . '.' . $action;

	if ($GLOBALS['die_in'] === $at) {
		throw new Exception('the request died');
	}

	if (isset($GLOBALS['fails'][$at])) {
		return array('ok' => false, 'error' => $GLOBALS['fails'][$at]);
	}

	if (isset($GLOBALS['kinds'][$type]['write'])) {
		return $GLOBALS['kinds'][$type]['write']($record, $values, $action);
	}

	if (ws_order_document_is($type, $action)) {
		return ws_order_documents_write($viewer, $action, $record + array('order_number' => $record['id']), $values);
	}

	$GLOBALS['did'][] = $at . ' ' . ($record['id'] ?? 'new') . ' ' . json_encode($values) . ($set ? ' +' . implode(',', $set) : '');
	$id = (int) ($record['id'] ?? 0);

	if ($action === 'create') {
		db("INSERT INTO records (kind) VALUES ('" . e($type) . "')");
		$id = insert_id();
	}

	foreach ($values as $name => $value) {
		$column = ws_change_types()[$type]['fields'][$name][3];
		db_q("UPDATE records SET " . $column . " = ? WHERE id = ?", array(is_array($value) ? (int) reset($value) : $value, $id));
	}

	return array('ok' => true, 'error' => '', 'id' => $id);
}

// The choices of an order whose place changes, and those of a scene's kind
// that says itself when it has one.
function ws_change_choices_load($type) { return $type['choices'] ?? array(); }
function ws_change_choices_of_change($declared, $change)
{
	$values = array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');
	$names = array_keys($values);

	if (isset(reset($declared)['shows'])) {
		return array_filter(array_map(function ($choice) use ($change, $values) {
			$shown = in_array($change['action'], $choice['actions'], true) ? $choice['shows']($change['action'], (int) $change['record_id'], $values) : null;

			return $shown ? $choice + $shown : null;
		}, $declared));
	}

	return in_array('place', $names, true) ? array_map(function ($choice) { return $choice + array('off' => '3 hold it', 'on' => 'They are told'); }, $declared) : array();
}
function ws_change_choices_start($shown, $set, $viewer, $action, $id) { return array(); }
function ws_change_choices_finish($shown, $set, $begun) { return array_fill_keys($set, array('set' => true)); }
function ws_change_choices_said($declared, $kept) { return array(); }

function ws_ai_pk_own_talk($channel, $id) { return false; }
function ws_changes_ready() { return true; }
function pg_schema_has($table, $column = '') { return true; }
function erp_invoice_one_order($invoice) { return (int) ($invoice['order_id'] ?? 0); }
function pg_order_shared_invoice_refusal($id, $numbered) { return ''; }
function pg_is_whole_number($value) { return is_int($value) || ctype_digit((string) $value); }
function ws_ai_pk_own_kinds() { return array(); }
function ws_order_booking_fill($asker, $id, $list) { return $list; }
function ws_change_new_replaces($value) { return false; }
function ws_change_new_decided($key, $message) { }
function ws_change_notice_lines($done) { return array(); }
function ws_change_item_kept($type, $item, $record) { return $item; }
function ws_change_item_moved($type, $item, $record) { return false; }
function ws_change_card_only($type, $names) { return false; }
function ws_change_open_load() { }
function ws_change_site_before($type, $action, $id) { return array(); }
function ws_change_site_after($type, $action, $id, $site) { return array(); }
function ws_change_site_keep($id, $site) { }
function ws_change_told_job($change) { }
function ws_assist_trial_refusal($change) { return ''; }
function ws_change_decision_named($viewer, $type, $record, $channel, $about = array()) { return true; }
function ws_ways_in_after($viewer, $type, $action, $record, $values) { return ''; }
function ws_ai_tw_undone() { return array(); }
function ws_ai_voice($text, $row) { return $text; }
function ws_assist_tr_kinds() { return array(); }
function ws_pf_now($field, $now, $was)
{
	// A row's cells at those a change names (product_reach_fields.php).
	return ($field[3] === '__cells') ? array_merge(array_fill_keys(array_keys((array) $was), null), array_intersect_key((array) $now, (array) $was)) : $now;
}

function ws_pf_pair($field, $from, $to) { return array('from' => $from, 'to' => $to); }
function ws_answer_tags_said($text) { return $text; }
function ws_channel($id) { return ((int) $id > 0) ? array('id' => (int) $id) + ($GLOBALS['room'] ?? array()) : null; }
function ws_can_post_channel($viewer, $channel) { return empty($GLOBALS['shut']); }
function ws_channel_is_assistant_talk($channel) { return ($channel['kind'] ?? '') === 'assistant'; }
function ws_channel_is_thread($channel) { return ($channel['kind'] ?? '') === 'thread'; }
function ws_channel_is_guest($channel) { return ($channel['kind'] ?? '') === 'guest'; }
function ws_guests_ready() { return false; }
function ws_can_read_channel($viewer, $channel) { return true; }
function ws_changes_map($viewer, $ids, $by = 'message_id') { return $GLOBALS['cards'] ? $GLOBALS['cards']($ids) : array(); }
function ws_refs_resolve($viewer, $tokens) { return ($GLOBALS['refs'] ?? array()) + array_fill_keys($GLOBALS['known'] ?? array(), array('known' => true, 'meta' => '')); }
function ws_render_inline($text, $refs) { return h($text); }
function ws_plain_text($viewer, $text, $refs) { return $text; }
function ws_time_label($at) { return 'now'; }
function ws_message_touch($id) { }
function ws_thread_copy_sync($id) { }
function ws_message_send($viewer, $channel, $body, $more) { $GLOBALS['told'][] = $body; return array('ok' => true, 'message_id' => 50 + count($GLOBALS['told'])); }
function log_activity($text) { $GLOBALS['log'][] = $text; }

// The look at what an applied change left: a visit without a place has one
// thing to look at.
function ws_talk_work_file($id) { return $GLOBALS['work'][$id] ?? array(); }
function ws_talk_work_file_change($id, $change) { $GLOBALS['work'][$id] = $change(ws_talk_work_file($id)); return true; }
function ws_talk_job_taken($file) { return !empty($file['continued_by']); }
function ws_ai_cards_load() { }
function ws_ai_made_window($row) { return 'talk'; }
function ws_after_look_kind($type, $action, $values) { return ($type === 'visit') ? 'visit' : ''; }
function ws_after_look_visit($id, $values, $change) { return array('faults' => (db_value("SELECT place FROM records WHERE id = " . (int) $id) === '') ? array(array('kind' => 'place', 'words' => '')) : array(), 'more' => 0); }
function ws_after_look_lines($entry) { return array_column($entry['found'], 'kind'); }
define('WS_AFTER_LOOK_KEPT', 12);
define('WS_AFTER_LOOK_ROUNDS', 2);

function ws_token_types_pattern() { return 'user|contact|form|order|task|product'; }
function ws_tokens($text)
{
	preg_match_all('/<#([a-z_]+):(\d+)>/', $text, $all, PREG_SET_ORDER);

	return array_map(function ($one) { return array('type' => $one[1], 'id' => (int) $one[2]); }, $all);
}

define('WS_CHANGE_NEW_NAME_MAX', 40);
define('WS_CHANGES_PER_ANSWER', 10);
define('WS_MESSAGE_MAX', 5000);

// Defines functions of a file of the Workspace as they are written, on this
// database, with what they call there and in any file of changes: one added
// later is found by itself. What the scene, or the script it is told of,
// declares stays; a call to a table or a file the scene does not have is
// answered above. Without names the whole file is taken.
function take($file, $names = null, $script = '')
{
	$named = array('includes/workspace/agent_tiers.php' => array(), 'includes/workspace/assist_diff.php' => array(), 'includes/workspace/kind_tags.php' => array(), 'includes/workspace/answer_inner.php' => array());

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/change*.php') as $path) {
		$named['includes/workspace/' . basename($path)] = array();
	}

	$names = $names ?? array_keys(pg_test_functions_of_file('includes/workspace/' . $file . '.php'));
	$named['includes/workspace/' . $file . '.php'] = array_filter($names, function ($name) { return !function_exists($name); });

	pg_test_functions_define($named, '', function ($code) {
		$code = str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)'), array('$GLOBALS[\'affected\']', 'insert_id()'), $code);

		return preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);
	}, $script);
}

take('changes', array('ws_changes_input', 'ws_changes_store', 'ws_change_dismiss_check', 'ws_change_stood_on'), $argv[1]);
take('answer_fields', array('ws_answers_now'), $argv[1]);
take('assist_card', array('ws_assist_decide_all_takes'), $argv[1]);
take('proposals', array('ws_proposal_changes_flat'), $argv[1]);
// The scene and the tests call these files themselves.
take('change_after_look', null, $argv[1]);
take('change_order_documents', null, $argv[1]);
take('change_order_label', null, $argv[1]);
take('change_fields', null, $argv[1]);

// The chain files whole.
foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain*.php') as $path) {
	take(basename($path, '.php'), null, $argv[1]);
}

// Proposes the steps and stores them; the ids, or the refusal.
function propose($steps, $asker = 1)
{
	$checked = ws_changes_input(array(array('chain' => $steps)), $asker, 3);

	return $checked['ok'] ? ws_changes_store(array('id' => 1, 'channel_id' => 3, 'requested_by' => $asker), 9, $checked['rows']) : $checked['error'];
}

// One press: ok or the refusal, then where the chain stands.
function press($chain, $do, $position, $choices = array(), $person = 1)
{
	$done = ws_change_chain_act(array('id' => $person, 'role' => 0) + $GLOBALS['holds'], $chain, $do, $position, $choices);

	return array($done['ok'] ? 'ok' : $done['error'], $done['chain']['state'] ?? null, $done['chain']['applied'] ?? null);
}

function steps() { return array_column(db_items("SELECT chain_position, status FROM ws_ai_changes WHERE chain_id > 0 ORDER BY chain_id, chain_position"), 'status', 'chain_position'); }

// Changes a record beside the chain.
function alter($id, $column, $value) { db_q("UPDATE records SET " . $column . " = ? WHERE id = ?", array($value, $id)); }

// No till paid a part of an order back, unless the scene says so itself.
if (strpos($argv[1], 'function pg_credit_refund_cancel_owed(') === false) {
	function pg_credit_refund_cancel_owed($order, $owed) { return $owed + array('sent' => 0); }
}

$me = array('id' => 1, 'role' => 0);
$scene = function () use ($me, $argv) {
	return eval($argv[1]);
};
$out = $scene();
echo json_encode(array('out' => $out, 'did' => $did, 'told' => $told, 'log' => $log));
