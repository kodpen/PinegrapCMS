<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_change_twins_test.php: the waiting cards of a
 * conversation over rows in memory (includes/workspace/change_twins.php), as a
 * new proposal is stored and as one is applied. Prints what each card is left
 * as.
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

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('WS_BULK_ROWS', 50);

class db
{
	public static $con = true;
	public static $pdo;
	public static $changed = 0;
}

db::$pdo = new PDO('sqlite::memory:');
db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
db::$pdo->exec("CREATE TABLE ws_ai_requests (id INT, agent TEXT, requested_by INT);
	CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, request_id INT, channel_id INT, message_id INT, task_id INT DEFAULT 0, requested_by INT, record_type TEXT, action TEXT, record_id INT DEFAULT 0,
		fields TEXT, snapshot TEXT, status TEXT DEFAULT 'pending', error TEXT DEFAULT '', decided_at INT DEFAULT 0, assist_job_id INT DEFAULT 0, chain_id INT DEFAULT 0);
	CREATE TABLE ws_ai_drafts (id INTEGER PRIMARY KEY, request_id INT, channel_id INT, message_id INT, title TEXT, description TEXT DEFAULT '', assignees TEXT DEFAULT '', due_date TEXT, priority TEXT DEFAULT 'normal',
		status TEXT DEFAULT 'pending', task_id INT DEFAULT 0, decided_at INT DEFAULT 0)");

function db($sql)
{
	$done = db::$pdo->query(str_replace("ESCAPE '\\\\'", "ESCAPE '\\'", $sql));
	db::$changed = $done->rowCount();

	return $done;
}

function db_q($sql, $values)
{
	$done = db::$pdo->prepare($sql);
	$done->execute($values);
	db::$changed = $done->rowCount();

	return $done;
}

function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape_like($text) { return $text; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) (is_array($text['vars']) ? $text['vars'][0] : $text['vars']), $text['string']) : $text; }
function pg_schema_has() { return true; }
function ws_changes_ready() { return true; }
function ws_channel_floor() { return 100; }
function ws_message_touch($id) { $GLOBALS['redrawn'][(int) $id] = (int) $id; }
function ws_talk_work_file($id) { return $GLOBALS['files'][(int) $id] ?? array(); }
function ws_talk_work_file_change($id, $change) { $GLOBALS['files'][(int) $id] = $change($GLOBALS['files'][(int) $id] ?? array()); }
function ws_bulk_sample($asker, $spec, $ids) { return array_map(function ($row) { return array('label' => $row['name']); }, $spec['rows']); }
function ws_bulk_pictures_is($spec) { return ($spec['operation'] ?? '') === 'pictures'; }
function ws_ai_request_channel_id($row) { return empty($row['note_id']) ? (int) $row['channel_id'] : 5; }
function ws_channel($id) { return array('id' => (int) $id); }
function ws_channel_is_assistant_talk($channel) { return true; }

function ws_change_types()
{
	$text = function ($column) { return array('text', 200, $column, $column); };

	return array(
		'product' => array('names' => array('short_description', 'name'), 'actions' => array('update', 'create', 'delete'), 'required' => array('name'),
			'fields' => array('name' => $text('name'), 'short_description' => array('long', 0, '', 'short_description'), 'price' => array('money', 0, '', 'price'), 'add_comment' => array('long', 0, '', '')), 'create' => array()),
		'task' => array('names' => array('title'), 'actions' => array('update', 'create', 'delete'), 'required' => array('title'),
			'fields' => array('title' => $text('title'), 'description' => array('long', 0, '', 'description'), 'assignees' => array('ids', 'user', '', '__assignees'), 'due_date' => array('date', 0, '', 'due_date'), 'priority' => array('enum', array(), '', 'priority')),
			'create' => array('channel_id' => array('ids', 'channel', '', '__channel'))),
		'erp_account' => array('names' => array('title'), 'actions' => array('update', 'create', 'remind'), 'required' => array('title'), 'fields' => array('title' => $text('title')), 'create' => array()),
		'task_note' => array('names' => array('body'), 'actions' => array('create'), 'required' => array('text'), 'fields' => array(), 'create' => array('text' => $text('body'), 'task_id' => array('ids', 'task', '', ''))),
	);
}

// The real code, its connection's own calls answered by the rows above.
function change_twins_load($file, $functions = array())
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	if ($functions) {
		$parts = array();

		foreach ($functions as $name) {
			if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $code, $found)) {
				fwrite(STDERR, $name . ' is not in ' . $file . "\n");
				exit(1);
			}

			$parts[] = $found[0];
		}

		$code = implode("\n\n", $parts);
	} else {
		$code = (string) preg_replace('/^<\?php/', '', $code);
	}

	eval(str_replace('mysqli_affected_rows(db::$con)', 'db::$changed', $code));
}

change_twins_load('changes.php', array('ws_change_field'));
change_twins_load('change_new.php', array('ws_change_new_laid', 'ws_change_new_refs'));
change_twins_load('bulk.php', array('ws_bulk_create_fields'));
change_twins_load('bulk_work.php', array('ws_bulk_work_types', 'ws_bulk_work_is', 'ws_bulk_orders_is', 'ws_bulk_reminders_is', 'ws_bulk_pressed_is', 'ws_bulk_work_row_is', 'ws_bulk_work_open', 'ws_bulk_work_without'));
change_twins_load('change_twins.php');

$GLOBALS['redrawn'] = array();
$GLOBALS['files'] = array();
$next = 0;

function fields($values)
{
	$out = array();

	foreach ($values as $name => $value) {
		$out[] = array('name' => $name, 'from' => null, 'to' => $value) + ((is_array($value) && isset($value['new'])) ? array('new' => $value['new']) : array());
	}

	foreach ($out as $at => $item) {
		$out[$at]['to'] = isset($item['new']) ? array() : $item['to'];
	}

	return $out;
}

// One card, stored: what it is, the request (its number tells the answer and
// its line), and what else its row holds.
function card($request, $type, $action, $fields, $more = array())
{
	global $next;

	$row = $more + array('id' => ++$next, 'request_id' => $request, 'channel_id' => 5, 'message_id' => 100 + $request, 'requested_by' => 7, 'record_type' => $type, 'action' => $action,
		'record_id' => 0, 'fields' => json_encode($fields), 'snapshot' => null);
	db_q('INSERT INTO ws_ai_changes (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

	return $next;
}

function draft($request, $title, $more = array())
{
	$row = $more + array('request_id' => $request, 'channel_id' => 5, 'message_id' => 100 + $request, 'title' => $title);
	db_q('INSERT INTO ws_ai_drafts (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

	return (int) db::$pdo->lastInsertId();
}

function rows($rows)
{
	return array('type' => 'product', 'action' => 'create', 'rows' => $rows, 'values' => array());
}

function work($rows)
{
	$out = array();

	foreach ($rows as $at => $row) {
		$out[$at + 1] = array('id' => 0, 'fields' => fields($row));
	}

	return array('type' => 'task', 'action' => 'create', 'rows' => $out);
}

function store($request, $more = array())
{
	ws_change_twins_stored($more + array('id' => $request, 'channel_id' => 5, 'requested_by' => 7));
}

// A proposal of request 2 as its tool keeps it, and what the model is told.
function told(&$state, $key, $action, $record_id, $fields, $more = array(), $request = array())
{
	$state['proposals']['changes'][$key] = $more + array('type' => 'product', 'action' => $action);

	return ws_change_twins_told($request + array('id' => 2, 'channel_id' => 5, 'requested_by' => 7), array($more + array('type' => 'product', 'action' => $action, 'record_id' => $record_id, 'fields' => $fields)), $state, $key);
}

// One rule for several products, by their ids.
function rule($ids)
{
	return array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => $ids, 'field' => 'price', 'fields' => array('price'), 'operation' => 'percent', 'value' => 10, 'values' => array());
}

function row($id)
{
	return db_item('SELECT * FROM ws_ai_changes WHERE id = ' . (int) $id);
}

// A card applied, as ws_change_apply() leaves it.
function applied($id, $made = 0, $state = null)
{
	$before = row($id);
	db_q("UPDATE ws_ai_changes SET status = 'applied', record_id = ?, snapshot = ? WHERE id = ?", array($made ?: $before['record_id'], $state ? json_encode($state) : $before['snapshot'], $id));
	ws_change_twins_done($state ? row($id) : $before, $made);
}

function stands($ids)
{
	return array_map(function ($id) {
		$row = row($id);
		$spec = json_decode($row['fields'], true);

		return trim($row['status'] . ' ' . $row['error']) . (isset($spec['rows']) ? ' ' . count($spec['rows']) : (isset($spec['ids']) ? ' ' . implode(',', $spec['ids']) : ''));
	}, $ids);
}

foreach (array(array(1, 'ai', 7), array(2, 'ai', 7), array(3, 'claude', 7), array(4, 'ai', 8), array(5, 'app:3', 7), array(6, 'app:3', 7)) as $request) {
	db_q('INSERT INTO ws_ai_requests VALUES (?, ?, ?)', $request);
}

$mug = array('name' => 'MUG-1', 'short_description' => 'Mug', 'price' => 1900);
$out = array();

switch ($argv[1]) {
	// The same new product proposed in two answers, corrected in the second.
	case 'later':
		$ids = array(card(1, 'product', 'create', fields($mug)), card(1, 'product', 'create', fields(array('name' => 'MUG-2') + $mug)), card(2, 'product', 'create', fields(array('price' => 2100, 'name' => 'mug-1 ') + $mug)));
		store(2);
		$out = array('stands' => stands($ids), 'redrawn' => array_values($GLOBALS['redrawn']), 'touched' => ws_change_twins_touched(), 'again' => ws_change_twins_touched());
		break;

	// Who and what is left alone.
	case 'left':
		$ids = array(
			card(4, 'product', 'create', fields($mug), array('requested_by' => 8)),
			card(1, 'product', 'create', fields($mug), array('channel_id' => 6)),
			card(1, 'product', 'create', fields($mug), array('message_id' => 90)),
			card(1, 'product', 'create', fields($mug), array('assist_job_id' => 3)),
			card(1, 'product', 'create', fields($mug), array('chain_id' => 3)),
			card(5, 'product', 'create', fields($mug)),
			card(2, 'product', 'create', fields($mug)),
		);
		store(2);
		$out['stands'] = stands($ids);
		break;

	// An application's list takes no card's place.
	case 'app':
		$ids = array(card(1, 'product', 'create', fields($mug)), card(5, 'product', 'create', fields($mug)), card(6, 'task', 'create', fields(array('title' => 'A'))), card(5, 'task', 'create', fields(array('title' => 'A'))));
		store(5);
		$out['stored'] = stands($ids);
		applied($ids[2], 40);
		$out['applied'] = stands($ids);
		break;

	// One answer: the bulk card loses the row that has a card of its own.
	case 'answer':
		$bulk = card(1, 'product', 'bulk', rows(array($mug, array('name' => 'MUG-2') + $mug)), array('snapshot' => json_encode(array('matched' => 2))));
		$one = card(1, 'product', 'bulk', rows(array($mug)), array('snapshot' => json_encode(array('matched' => 1))));
		$ids = array(card(1, 'product', 'create', fields($mug)), $bulk, $one);
		store(1);
		$state = json_decode(row($bulk)['snapshot'], true);
		$out = array('stands' => stands($ids), 'state' => $state, 'line' => ws_change_twins_line($state), 'rows' => json_decode(row($bulk)['fields'], true)['rows']);
		break;

	// A card applied closes the one that would do the same.
	case 'applied':
		$ids = array(card(1, 'product', 'create', fields($mug)), card(3, 'product', 'bulk', rows(array($mug)), array('snapshot' => '{"matched":1}')), card(4, 'product', 'create', fields($mug), array('requested_by' => 8)),
			card(3, 'product', 'bulk', rows(array(array('name' => 'MUG-2') + $mug, $mug, array('name' => 'MUG-3') + $mug)), array('snapshot' => '{"matched":3}')));
		applied($ids[0], 70);
		$out = array('stands' => stands($ids), 'line' => ws_change_twins_line(json_decode(row($ids[3])['snapshot'], true)));
		break;

	// A bulk card applied closes the cards of the rows it wrote, not of one
	// that failed.
	case 'bulk_applied':
		$ids = array(card(1, 'product', 'bulk', rows(array($mug, array('name' => 'MUG-2') + $mug)), array('snapshot' => '{}')), card(2, 'product', 'create', fields($mug)), card(2, 'product', 'create', fields(array('name' => 'MUG-2') + $mug)));
		applied($ids[0], 0, array('made' => array(0 => 70)));
		$out['stands'] = stands($ids);
		break;

	// One row of a card of work applied alone.
	case 'work':
		$ids = array(card(1, 'task', 'bulk', work(array(array('title' => 'A', 'assignees' => array(9)), array('title' => 'B', 'assignees' => array(9)))), array('snapshot' => '{"matched":2}')),
			card(2, 'task', 'create', fields(array('title' => 'A', 'assignees' => array(9)))), card(2, 'task', 'create', fields(array('title' => 'B', 'assignees' => array(9)))));
		db_q('UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?', array(json_encode(array('rows' => array(1 => array('done', '')), 'undo' => array(1 => array('id' => 31)))), $ids[0]));
		ws_change_twins_done(row($ids[0]));
		$out['stands'] = stands($ids);
		$out['open'] = array_keys(ws_change_twin_parts(row($ids[0])));
		break;

	// One account of a card of payment reminders proposed again, with another
	// count of invoices; then sent.
	case 'reminders':
		$rows = array();

		foreach (array(5, 6, 7) as $at => $id) {
			$rows[$at + 1] = array('id' => $id, 'action' => 'remind', 'fields' => fields(array('reminder' => 2)));
		}

		$ids = array(card(1, 'erp_account', 'bulk', array('type' => 'erp_account', 'action' => 'update', 'operation' => 'run', 'rows' => $rows), array('snapshot' => '{"matched":3}')),
			card(1, 'erp_account', 'update', fields(array('title' => 'A')), array('record_id' => 5)),
			card(2, 'erp_account', 'remind', fields(array('reminder' => 3)), array('record_id' => 5)));
		store(2);
		$out = array('stands' => stands($ids), 'rows' => array_keys(json_decode(row($ids[0])['fields'], true)['rows']));
		break;

	// Fields of a record that is there.
	case 'update':
		$price = function ($to, $more = array()) { return fields(array('price' => $to) + $more); };
		$ids = array(
			card(1, 'product', 'update', $price(100), array('record_id' => 12)),
			card(1, 'product', 'update', $price(100, array('short_description' => 'New')), array('record_id' => 12)),
			card(1, 'product', 'update', $price(100), array('record_id' => 13)),
			card(1, 'product', 'delete', array(), array('record_id' => 12)),
			card(1, 'product', 'bulk', array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => array(12, 13, 14), 'field' => 'price', 'fields' => array('price'), 'operation' => 'percent', 'value' => 10, 'values' => array()), array('snapshot' => json_encode(array('matched' => 3, 'sample' => array(array('id' => 12), array('id' => 13), array('id' => 14)))))),
			card(1, 'product', 'update', fields(array('add_comment' => 'one')), array('record_id' => 12)),
			card(2, 'product', 'update', $price(120), array('record_id' => 12)),
			card(2, 'product', 'update', fields(array('add_comment' => 'two')), array('record_id' => 12)),
		);
		store(2);
		$out = array('stands' => stands($ids), 'state' => json_decode(row($ids[4])['snapshot'], true));
		break;

	// Applied: the same value elsewhere is done, another value is not.
	case 'update_applied':
		$ids = array(card(1, 'product', 'update', fields(array('price' => 100)), array('record_id' => 12)), card(4, 'product', 'update', fields(array('price' => 100)), array('record_id' => 12, 'requested_by' => 8)), card(4, 'product', 'update', fields(array('price' => 90)), array('record_id' => 12, 'requested_by' => 8)),
			card(4, 'product', 'delete', array(), array('record_id' => 12, 'requested_by' => 8)));
		applied($ids[0]);
		$out['stands'] = stands($ids);
		break;

	// One more equal record, because the request asked for it.
	case 'again':
		$ids = array(card(1, 'task', 'create', fields(array('title' => 'Count')), array('snapshot' => null)), card(2, 'task', 'create', fields(array('title' => 'Count')), array('snapshot' => '{"again":true}')));
		store(2);
		$out['stored'] = stands($ids);
		applied($ids[0], 20);
		$out['applied'] = stands($ids);
		// The same of tasks proposed as drafts.
		$first = draft(1, 'Lamp');
		$second = draft(2, 'Lamp');
		ws_change_twin_draft_again(2, $second);
		store(2);
		$out['drafts'] = db_values('SELECT status FROM ws_ai_drafts ORDER BY id');
		break;

	// A proposed task against another, and against the change that makes it.
	case 'drafts':
		$ids = array(draft(1, 'Call Ada', array('assignees' => '9', 'due_date' => '2027-01-04')), draft(1, 'Call Ada', array('assignees' => '10', 'due_date' => '2027-01-04')), draft(2, 'Call  ada', array('assignees' => '9', 'due_date' => '2027-01-04', 'description' => 'Worded anew')));
		store(2);
		$out['stored'] = db_values('SELECT status FROM ws_ai_drafts ORDER BY id');
		$change = card(3, 'task', 'create', fields(array('title' => 'Call Ada', 'assignees' => array(10), 'due_date' => '2027-01-04', 'channel_id' => array(5))));
		applied($change, 55);
		$out['applied'] = db_items('SELECT status, task_id FROM ws_ai_drafts ORDER BY id');
		break;

	// A waiting change names the older card's record.
	case 'named':
		$old = card(1, 'task', 'create', fields(array('title' => 'Order cups')));
		$note = card(1, 'task_note', 'create', fields(array('text' => 'Blue ones', 'task_id' => array('new' => array('change:' . $old)))));
		$new = card(2, 'task', 'create', fields(array('title' => 'Order cups')));
		store(2);
		$out['stored'] = stands(array($old, $note, $new));
		applied($new, 88);
		$out['applied'] = stands(array($old, $note, $new));
		$out['note'] = json_decode(row($note)['fields'], true)[1];
		break;

	// What the model is told.
	case 'told':
		card(1, 'product', 'create', fields($mug));
		$sent = function ($code, $more = array()) use ($mug) {
			return ws_change_twins_told(array('id' => 2, 'channel_id' => 5, 'requested_by' => 7), array($more + array('type' => 'product', 'action' => 'create', 'record_id' => 0, 'fields' => fields(array('name' => $code) + $mug))));
		};
		$out = array('same' => $sent('MUG-1'), 'other' => $sent('MUG-2'), 'again' => $sent('MUG-1', array('again' => true)));
		break;

	// The same record twice in one answer, then another one.
	case 'told_twice':
		$state = array();
		$price = function ($id, $minor) use (&$state) {
			return told($state, 'product:update:' . $id, 'update', $id, fields(array('price' => $minor)));
		};
		$state['proposals']['changes']['product:create:new'] = array('type' => 'product', 'action' => 'create');
		$out['half'] = ws_change_twins_told(array('id' => 2, 'channel_id' => 5, 'requested_by' => 7), array(), $state, 'product:create:new');
		$out['whole'] = told($state, 'product:create:new', 'create', 0, fields($mug));
		$out['first'] = $price(12, 400);
		$out['second'] = $price(12, 40000);
		$out['other'] = $price(13, 40000);
		$task = array('type' => 'task', 'action' => 'create', 'record_id' => 0, 'fields' => array());
		$out['task'] = ws_change_twins_told(array('id' => 2, 'channel_id' => 5, 'requested_by' => 7), array($task), $state, 'draft:');
		$out['task_two'] = ws_change_twins_told(array('id' => 2, 'channel_id' => 5, 'requested_by' => 7), array($task), $state, 'draft:');
		break;

	// Three cards of their own, then one bulk change of the three.
	case 'told_bulk':
		$ids = array();

		foreach (array(12, 13, 14) as $id) {
			$ids[] = card(1, 'product', 'update', fields(array('price' => 100)), array('record_id' => $id));
		}

		$state = array();
		$out['told'] = told($state, 'bulk:0', 'bulk', 0, rule(array(12, 13, 14)));
		$out['before'] = stands($ids);
		card(2, 'product', 'bulk', rule(array(12, 13, 14)), array('snapshot' => '{"matched":3}'));
		store(2);
		$out['after'] = stands($ids);
		break;

	// A bulk card of three: one row taken, then the other two in one answer.
	case 'told_rows':
		$ids = array(card(1, 'product', 'bulk', rule(array(12, 13, 14)), array('snapshot' => '{"matched":3}')));
		$price = fields(array('price' => 90));
		$state = array();
		$out['one'] = told($state, 'product:update:12', 'update', 12, $price);
		card(2, 'product', 'update', $price, array('record_id' => 12));
		store(2);
		$out['one_left'] = stands($ids);

		$state = array();
		$next_request = array('id' => 3);
		$out['two'] = told($state, 'product:update:13', 'update', 13, $price, array(), $next_request);
		$state = json_decode(json_encode($state), true); // kept between two turns
		$out['three'] = told($state, 'product:update:14', 'update', 14, $price, array(), $next_request);
		$out['before'] = stands($ids);

		// One of the two is not kept after all.
		$less = $state;
		unset($less['proposals']['changes']['product:update:13']);
		$out['dropped'] = ws_change_twins_left_told($less, 'product:update:13');
		$out['alone'] = told($less, 'product:update:14', 'update', 14, $price, array(), $next_request);
		unset($less['proposals']['changes']['product:update:14']);
		$out['none'] = ws_change_twins_left_told($less, 'product:update:14');

		card(3, 'product', 'update', $price, array('record_id' => 13));
		card(3, 'product', 'update', $price, array('record_id' => 14));
		store(3);
		$out['after'] = stands($ids);
		break;

	// A refused call, a job's proposal, a chain, a card others name, one
	// corrected by its handle, a note's.
	case 'told_stays':
		$ids = array(card(1, 'product', 'update', fields(array('price' => 100)), array('record_id' => 12)), card(1, 'product', 'create', fields($mug)));
		$request = array('id' => 2, 'channel_id' => 5, 'requested_by' => 7);
		$price = fields(array('price' => 90));
		$state = array();
		$call = array('type' => 'product', 'action' => 'update', 'id' => 12, 'field' => 'price', 'value' => 'dear');
		$out['refused'] = ws_change_twins_refused_told($request, $state, $call);
		$out['refused_bulk'] = ws_change_twins_refused_told($request, $state, array('type' => 'product', 'action' => 'update', 'ids' => '12, 13', 'field' => 'price'));
		$out['refused_new'] = ws_change_twins_refused_told($request, $state, array('type' => 'product', 'action' => 'create', 'field' => 'name', 'value' => 'mug-1'));
		$out['refused_other'] = ws_change_twins_refused_told($request, $state, array('id' => 15) + $call);
		$out['stands'] = stands($ids);
		$out['chain'] = ws_change_twins_chain_told($request, array('proposals' => array('changes' => array('chain' => array('chain' => array(array('type' => 'product', 'action' => 'update', 'id' => 12, 'fields' => array('price' => 90)), array('type' => 'product', 'action' => 'update', 'id' => 'step:1', 'fields' => array('price' => 90))))))));
		$out['job'] = told($state, 'product:update:12', 'update', 12, $price, array(), array('assist_job_id' => 4));
		$out['note'] = told($state, 'product:update:12', 'update', 12, $price, array(), array('note_id' => 9, 'channel_id' => 0));
		$out['refused_after'] = ws_change_twins_refused_told($request, $state, $call);

		$named = card(1, 'task', 'create', fields(array('title' => 'Order cups')));
		card(1, 'task_note', 'create', fields(array('text' => 'Blue ones', 'task_id' => array('new' => array('change:' . $named)))));
		$out['named'] = told($state, 'task:create:a', 'create', 0, fields(array('title' => 'Order cups')), array('type' => 'task'));

		$bulk = card(1, 'product', 'bulk', rule(array(21, 22, 23)), array('snapshot' => '{"matched":3}'));
		$out['corrected'] = told($state, 'product:update:21', 'update', 21, $price, array('replaces' => 'c' . $bulk));
		break;
}

echo '@@RESULT@@' . json_encode($out);
