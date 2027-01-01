<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_bulk_reach_test.php: bulk changes proposed
 * and run over records in memory (includes/workspace/bulk.php,
 * bulk_reach.php). Prints what each came to.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
define('WS_SEARCH_AI_RECORDS_MAX', 20);
define('WS_CHANGE_APPLYING_TIMEOUT', 600);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT DEFAULT '', company TEXT DEFAULT '', email_address TEXT, office_location TEXT DEFAULT '');
	CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, brand TEXT, price INT, keywords TEXT);
	CREATE TABLE offers (id INTEGER PRIMARY KEY, code TEXT, description TEXT, start_date TEXT, end_date TEXT);
	CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, fields TEXT, snapshot TEXT, status TEXT, action TEXT DEFAULT 'bulk', message_id INT DEFAULT 1, channel_id INT DEFAULT 1, request_id INT DEFAULT 1,
		requested_by INT DEFAULT 7, decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, decision_message_id INT DEFAULT 0, error TEXT DEFAULT '')");

function db_rows($sql)
{
	// The lock is always had, and MySQL's escaped percent is not needed.
	return (strpos($sql, 'GET_LOCK') || strpos($sql, 'RELEASE_LOCK')) ? array(array(1)) : $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_BOTH);
}

function db($sql) { return $GLOBALS['pdo']->exec($sql); }
function db_items($sql) { return db_rows($sql); }
function db_item($sql) { return $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC) ?: ''; }
function db_values($sql) { return array_column(db_rows($sql), 0); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape_like($text) { return $text; }
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($at) use ($text) { return (string) (((array) $text['vars'])[$at[1] - 1] ?? ''); }, preg_replace('/\{suffix:\d\}/', 's', $text['string'])) : $text; }
function waf_table_has_column($table, $column) { return ($column !== 'recycled'); }
function pg_time_limit() {}
function ws_run_slot_take() { return true; }
function ws_run_slot_leave() {}
function pg_contact_identity_message() { return 'A contact needs a name, a company or an e-mail address.'; }
function pg_email_address_pasted($text) { return $text; }
function pg_shop_money_step() { return 1; }
function log_activity() {}
function ws_change_delete_blocked() { return ''; }
function ws_bulk_delete_allowed() { return true; }
function ws_person_name() { return 'Ada'; }
function ws_changes_ready() { return true; }
function ws_message_touch() {}
function ws_channel() { return null; }
function ws_ai_mk_is() { return false; }
function ws_ai_mk_moved_text() { return ''; }
function ws_off_sale_bulk_before() { return array(); }
function ws_change_open_load() {}
function ws_change_site_bulk_before() { return array(); }
function ws_change_site_bulk_after() { return array(); }
function ws_change_decision_named() { return true; }
function ws_change_bulk_values_said() { return true; }
function ws_change_told_job($change) {}
function ws_change_notice_lines() { return array(); }
function ws_task_taken_hold() { return array(); }
function ws_task_taken_merge() { return array(); }
function ws_task_taken_tell() {}
function ws_change_viewer_for_id($id) { return array('id' => $id, 'role' => 0); }
function ws_change_allowed($viewer, $type, $id) { return true; }
function ws_change_bulk_keyed($bulk) { return $bulk; }
function ws_change_field_called($type, $name) { return $name; }
function ws_change_fields_off_card($type) { return $type['fields']; }
function ws_change_measure() { return ''; }
function ws_change_measure_rows($type, $field, $rows) { return $rows; }
function ws_change_card_name($type, $record) { return '#' . $record['id']; }
function ws_change_show($type, $name, $value) { return (($value === '') || ($value === array())) ? '(empty)' : (string) $value; }
function ws_change_is_item() { return false; }
function ws_change_name_value() { return null; }
function ws_change_name_text($text) { return (string) $text; }
function ws_change_plain_text($text) { return (string) $text; }
function ws_change_item_show($type, $item) { return ws_change_show($type, $item['name'], $item['to']); }
function ws_change_record($type, $id) { return db_item('SELECT * FROM ' . ws_change_types()[$type]['table'] . ' WHERE id = ' . (int) $id) ?: null; }
function ws_change_twins_done() {}
function ws_change_offer_checked($values) { return (($values['start_date'] ?? null) === '') ? 'An offer needs a start date.' : ''; }
function ws_change_check($viewer, $type, $action, $record, $values) 
{
	// The real rule of the required fields, then the offer's own.
	$refusal = ws_change_required_refusal($type, $record, $values);

	return (($refusal === '') && ($type === 'offer')) ? ws_change_offer_checked($values) : $refusal;
}

function ws_change_write($viewer, $type, $action, $record, $values)
{
	$kind = ws_change_types()[$type];

	foreach ($values as $name => $value) {
		db('UPDATE ' . $kind['table'] . ' SET ' . $kind['fields'][$name][3] . " = '" . e($value) . "' WHERE id = " . (int) $record['id']);
	}

	return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

function ws_change_types()
{
	$text = function ($column) { return array('text', 100, $column, $column); };
	$kind = function ($table, $names, $required, $fields) { return array('label' => $table, 'tag' => $table, 'table' => $table, 'actions' => array('update', 'delete'), 'names' => $names, 'required' => $required, 'fields' => $fields); };

	return array(
		'contact' => $kind('contacts', array('first_name', 'company', 'email_address'), array('first_name', 'company', 'email'),
			array('first_name' => $text('first_name'), 'company' => $text('company'), 'email' => $text('email_address'), 'office_location' => $text('office_location'))),
		'product' => $kind('products', array('name'), array('name'),
			array('name' => $text('name'), 'brand' => $text('brand'), 'price' => array('money', 0, 'price', 'price'), 'keywords' => array('keywords', 200, 'keywords', 'keywords'))),
		'offer' => $kind('offers', array('code'), array('code'),
			array('code' => $text('code'), 'description' => $text('description'), 'start_date' => array('date', 0, 'start_date', 'start_date'), 'end_date' => array('date', 0, 'end_date', 'end_date'))),
	);
}

// The real code of the modules' heavy files, a function at a time.
function bulk_reach_load($file, $functions)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($functions as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $code, $found)) {
			fwrite(STDERR, $name . ' is not in ' . $file . "\n");
			exit(1);
		}

		eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/", "bulk_reach_part('", $found[0]));
	}
}

// What the loaded functions would load beside them.
function bulk_reach_part($file)
{
	if (in_array($file, array('bulk_reach.php', 'bulk_compare.php', 'change_difference.php', 'change_way_back.php', 'change_plain_fields.php'), true)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	}
}

// The task list, page by page (ws_tasks_list()).
function ws_tasks_list($viewer, $filters, &$more = null)
{
	$where = array_merge(array('t.id > ' . (int) ($filters['after'] ?? 0)), (array) ($filters['seen_sql'] ?? array()));
	$rows = db_rows('SELECT t.id FROM ws_tasks t WHERE ' . implode(' AND ', $where) . ' ORDER BY t.id LIMIT ' . ((int) $filters['limit'] + 1));
	$more = (count($rows) > $filters['limit']) ? $rows[$filters['limit'] - 1]['id'] : null;

	return array_slice($rows, 0, $filters['limit']);
}
function ws_task($id) { return db_item('SELECT * FROM ws_tasks WHERE id = ' . (int) $id); }
function ws_task_statuses() { return array('open' => 'Open'); }

foreach (array('MAX' => 1000, 'STEP' => 40, 'AI_STEP' => 6, 'SAMPLE' => 5, 'ROWS' => 50, 'VALUES_MAX' => 500, 'CREATE_MAX' => 200, 'CREATE_STEP' => 10) as $name => $value) {
	define('WS_BULK_' . $name, $value);
}

function ws_bulk_sets_is() { return false; }
function ws_bulk_pictures_is() { return false; }
function ws_bulk_generate_ready() { return true; }
function ws_bulk_generate($viewer, $spec, $ids) { return array_fill_keys($ids, array($spec['field'] => '')); }

require PG_FUNCTIONS_DIR . '/includes/workspace/change_list_refusal.php';
bulk_reach_load('changes.php', array('ws_change_field', 'ws_change_value_empty', 'ws_change_required_refusal', 'ws_change_money_decimal', 'ws_change_value', 'ws_change_current_value', 'ws_change_value_refusal'));
bulk_reach_load('bulk_work.php', array('ws_bulk_work_types', 'ws_bulk_orders_is', 'ws_bulk_reminders_is', 'ws_bulk_pressed_is', 'ws_bulk_work_is', 'ws_bulk_work_changes', 'ws_bulk_work_find'));
bulk_reach_load('bulk.php', array('ws_bulk_ready', 'ws_bulk_types', 'ws_bulk_create_types', 'ws_bulk_operations', 'ws_bulk_match', 'ws_bulk_texts', 'ws_bulk_input', 'ws_bulk_reach_refusal', 'ws_bulk_new_value',
	'ws_bulk_sample', 'ws_bulk_summary', 'ws_bulk_present', 'ws_bulk_start', 'ws_bulk_step', 'ws_bulk_step_verdict', 'ws_bulk_cut_off_told', 'ws_bulk_save_state', 'ws_bulk_record_ids', 'ws_bulk_finish', 'ws_bulk_ended_as'));
bulk_reach_part('bulk_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_diff.php');

for ($i = 1; $i <= 30; $i++) {
	// Two have nothing but their address.
	db("INSERT INTO contacts (first_name, email_address, office_location) VALUES ('" . (($i > 2) ? 'Ada' . $i : '') . "', 'ada" . $i . "@example.com', 'West')");
}

for ($i = 1; $i <= 3; $i++) {
	db("INSERT INTO products (name, brand, price, keywords) VALUES ('mug-$i', 'Acme', 1000, 'a,b')");
	db("INSERT INTO offers (code, description, start_date, end_date) VALUES ('spring-$i', 'Hello', '2026-01-01', '2026-12-31')");
}

$asker = array('id' => 7, 'role' => 0);

// Proposes, applies and says how it went.
$run = function ($bulk) use ($asker) {
	$checked = ws_bulk_input($asker, $bulk + array('action' => 'update', 'scope' => 'all', 'operation' => 'set'));

	if (!$checked['ok']) {
		return array('refused' => $checked['error']);
	}

	db("INSERT INTO ws_ai_changes (fields, snapshot, status, decided_at) VALUES ('" . e(json_encode($checked['spec'])) . "', '" . e(json_encode(array('matched' => $checked['matched'], 'sample' => $checked['sample']))) . "', 'applying', 1)");
	$id = (int) db_value('SELECT MAX(id) FROM ws_ai_changes');
	ws_bulk_start($asker, db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $id));

	for ($i = 0; ($i < 20) && ((string) db_value('SELECT status FROM ws_ai_changes WHERE id = ' . $id) === 'applying'); $i++) {
		ws_bulk_step($id);
	}

	$row = db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $id);
	$shown = ws_bulk_present($row);

	return array('matched' => $checked['matched'], 'to' => $checked['sample'][0]['to'] ?? null, 'summary' => $shown['summary'], 'empties' => $shown['empties'], 'status' => $row['status']) + $shown['progress'];
};

$count = function ($table, $where) { return (int) db_value('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where); };
$out = array('empty' => array(), 'pages' => array());

// Emptying, by kind of record and of field.
$out['contacts'] = $run(array('type' => 'contact', 'scope' => 'search', 'search' => 'example.com', 'field' => 'office_location', 'value' => '')) + array('left' => $count('contacts', "office_location <> ''"));
$out['again'] = $run(array('type' => 'contact', 'scope' => 'search', 'search' => 'example.com', 'field' => 'office_location', 'value' => ''));
$out['no value'] = $run(array('type' => 'contact', 'field' => 'office_location'));
$out['identity'] = $run(array('type' => 'contact', 'field' => 'email', 'value' => '')) ;
$out['bare'] = $run(array('type' => 'contact', 'scope' => 'ids', 'ids' => array(1, 2), 'field' => 'email', 'value' => ''));
$out['generate'] = $run(array('type' => 'product', 'field' => 'brand', 'operation' => 'generate', 'instruction' => 'Write')) + array('left' => $count('products', "brand = 'Acme'"));
$out['values'] = $run(array('type' => 'product', 'field' => 'brand', 'operation' => 'values', 'values' => array(1 => '', 2 => 'Bolt'))) + array('brands' => implode('|', db_values('SELECT brand FROM products ORDER BY id')));
$out['values required'] = $run(array('type' => 'product', 'field' => 'name', 'operation' => 'values', 'values' => array(1 => '', 2 => 'Bolt')));

foreach (array('product' => array('name', 'keywords', 'price'), 'offer' => array('code', 'description', 'start_date', 'end_date')) as $type => $fields) {
	foreach ($fields as $field) {
		$out['empty'][$type . '.' . $field] = $run(array('type' => $type, 'field' => $field, 'value' => ''));
	}
}

// Records named, their scope left out, given as all or not a scope: how many
// would be reached, or the refusal.
$reach = function ($bulk) use ($asker) {
	$checked = ws_bulk_input($asker, $bulk + array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'percent', 'value' => 10));

	return $checked['ok'] ? $checked['matched'] : $checked['error'];
};
$out['scope'] = array();

foreach (array('ids' => array(2), 'ids text' => '2', 'search' => 'mug-2', 'group_id' => 5, 'filter' => array('search' => 'mug-2'), 'values' => array(2 => 900), 'rows' => '[{"id":2}]') as $name => $given) {
	$selector = array(($name === 'ids text') ? 'ids' : $name => $given);
	$out['scope'][$name] = array($reach($selector), $reach($selector + array('scope' => 'all')), $reach($selector + array('scope' => '', 'action' => 'delete')));
}

$out['scope kept'] = array(
	$reach(array('scope' => 'selected', 'ids' => array(2))), $reach(array('scope' => 'ids', 'ids' => array(2), 'search' => 'mug')),
	$reach(array('scope' => 'all', 'ids' => '', 'search' => ' ', 'group_id' => 0, 'values' => '{}', 'rows' => '[]', 'filter' => null)), $reach(array()),
	$reach(array('scope' => 'all', 'operation' => 'values', 'values' => array(2 => 900))),
);

// A task's date left out of the call, and sent empty.
$out['task'] = array(
	ws_bulk_work_changes($asker, 'task', array('ids' => array(4), 'field' => 'due_date')),
	ws_bulk_work_changes($asker, 'task', array('ids' => array(4), 'field' => 'due_date', 'value' => '')),
);

// A filter by department: ten tasks of one, listed after more of another than
// one card takes.
db('CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, department_id INT)');

for ($i = 1; $i <= 620; $i++) {
	db('INSERT INTO ws_tasks (department_id) VALUES (' . (($i > 610) ? 5 : 4) . ')');
}

$found = ws_bulk_work_find($asker, array('department_id' => '5'));
$out['department'] = array('error' => $found['error'], 'ids' => $found['ids']);
$out['no department'] = ws_bulk_work_find($asker, array('department_id' => '6'));
$out['whole department'] = count(ws_bulk_work_find($asker, array('department_id' => '4'))['ids']);

// The pages of searches, and bulk changes that name their ids.
db("UPDATE contacts SET email_address = 'ada' || id || '@example.com'");
$page = function ($ids) { return array_map(function ($id) { return array('tag' => '<#contact:' . $id . '>'); }, $ids); };
$check = function ($args, $result, $bulk, $only = false) use ($asker) {
	$state = array();
	ws_bulk_page_seen($state, $args + array('type' => 'contact'), $result);

	return ws_bulk_page_check($asker, $state, $bulk + array('type' => 'contact', 'action' => 'update', 'scope' => 'ids'), $only);
};
$ten = range(30, 21);
$found = array('results' => $page($ten), 'count' => 10, 'matched' => 'example.com');
$out['pages'] = array(
	'search'     => $check(array(), $found, array('ids' => implode(',', $ten))),
	'counted'    => $check(array(), array('count' => 30, 'shown' => 10) + $found, array('ids' => array_reverse($ten))),
	'only these' => $check(array(), $found, array('ids' => $ten), true),
	'nine'       => $check(array(), $found, array('ids' => array_slice($ten, 1))),
	'other kind' => $check(array(), $found, array('ids' => $ten, 'type' => 'product')),
	'by search'  => $check(array(), $found, array('ids' => $ten, 'scope' => 'search')),
	'whole'      => $check(array(), array('results' => $page(range(1, 9)), 'matched' => 'example.com'), array('ids' => range(1, 9))),
	'just ten'   => $check(array(), array('results' => $page(array(1, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19)), 'matched' => 'ada1'), array('ids' => array(1, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19))),
	'no word'    => $check(array(), array('matched' => '') + $found, array('ids' => $ten)),
	'phone'      => $check(array(), array('matched' => '5551234') + $found, array('ids' => $ten)),
	'filter'     => $check(array(), array('results' => $page($ten), 'count' => 112, 'shown' => 10), array('ids' => $ten)),
	'task'       => $check(array('type' => 'task'), array('results' => array_map(function ($id) { return array('tag' => '<#task:' . $id . '>'); }, $ten), 'shown' => 10), array('type' => 'task', 'ids' => $ten)),
	'nothing'    => $check(array(), array('error' => 'x'), array('ids' => $ten)),
);
$listed = array('type' => 'contact', 'scope' => 'ids', 'ids' => $ten, 'of' => 30, 'field' => 'office_location', 'operation' => 'set', 'value' => 'East');
$out['card'] = ws_bulk_summary(ws_bulk_input($asker, $listed)['spec'], 10, true);
$out['app'] = ws_bulk_summary(ws_bulk_input($asker, $listed, true)['spec'], 10, true);
$out['looks in'] = ws_bulk_search_told(array('contact', 'product', 'offer', 'task'));

// Records that came to match between the proposal and Apply.
$late = function ($bulk, $between) use ($asker) {
	db('DELETE FROM contacts WHERE id > 10000');
	$checked = ws_bulk_input($asker, $bulk + array('operation' => 'set'));
	db("INSERT INTO ws_ai_changes (fields, snapshot, status, decided_at) VALUES ('" . e(json_encode($checked['spec'])) . "', '" . e(json_encode(array('matched' => $checked['matched'], 'sample' => $checked['sample']))) . "', 'applying', 1)");
	$id = (int) db_value('SELECT MAX(id) FROM ws_ai_changes');

	for ($i = 1; $i <= abs($between); $i++) {
		db(($between < 0) ? 'DELETE FROM contacts WHERE id = (SELECT MAX(id) FROM contacts)' : "INSERT INTO contacts (id, first_name, email_address) VALUES (" . (10000 + $i) . ", 'Late', 'late" . $i . "@example.com')");
	}

	return array('matched' => $checked['matched']) + ws_bulk_start($asker, db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $id));
};
$all = array('type' => 'contact', 'action' => 'update', 'scope' => 'all', 'field' => 'office_location', 'value' => 'East');
$out['late'] = array(
	'update'      => $late($all, 5),
	'update over' => $late($all, 1000),
	'delete'      => $late(array('type' => 'contact', 'action' => 'delete', 'scope' => 'all'), 2),
	'delete less' => $late(array('type' => 'contact', 'action' => 'delete', 'scope' => 'all'), -1),
);

// Records of a card changed, deleted or filled in between the proposal and Apply.
$between = function ($bulk, $sql) use ($asker) {
	db("DELETE FROM products");
	db("INSERT INTO products (id, name, brand, price, keywords) VALUES (1, 'A', '', 1000, ''), (2, 'B', '', 2000, ''), (3, 'C', '', 3000, '')");
	$checked = ws_bulk_input($asker, $bulk + array('type' => 'product', 'action' => 'update'));
	db("INSERT INTO ws_ai_changes (fields, snapshot, status, decided_at) VALUES ('" . e(json_encode($checked['spec'])) . "', '" . e(json_encode(array('matched' => $checked['matched'], 'sample' => $checked['sample']))) . "', 'applying', 1)");
	$id = (int) db_value('SELECT MAX(id) FROM ws_ai_changes');
	db($sql);
	$started = ws_bulk_start($asker, db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $id));
	$row = db_item('SELECT * FROM ws_ai_changes WHERE id = ' . $id);

	return array('ok' => $started['ok'], 'status' => $row['status'], 'brands' => implode('|', db_values('SELECT brand FROM products ORDER BY id'))) + (array) ws_bulk_present($row)['progress'];
};
$own = array('operation' => 'values', 'field' => 'brand', 'values' => array(1 => 'X', 2 => 'Y', 3 => 'Z'));
$out['between'] = array(
	'untouched'   => $between($own, "UPDATE products SET price = 5 WHERE id = 2"),
	'written'     => $between($own, "UPDATE products SET brand = 'Mine' WHERE id = 2"),
	'same'        => $between($own, "UPDATE products SET brand = 'Y' WHERE id = 2"),
	'gone'        => $between($own, 'DELETE FROM products WHERE id = 2'),
	'ids gone'    => $between(array('scope' => 'ids', 'ids' => array(1, 2, 3), 'operation' => 'set', 'field' => 'brand', 'value' => 'X'), 'DELETE FROM products WHERE id < 3'),
	'all gone'    => $between(array('scope' => 'ids', 'ids' => array(1, 2), 'operation' => 'set', 'field' => 'brand', 'value' => 'X'), 'DELETE FROM products'),
	'filled'      => $between(array('scope' => 'ids', 'ids' => array(1, 2, 3), 'operation' => 'set', 'field' => 'brand', 'value' => 'X', 'only_empty' => 'brand'), "UPDATE products SET brand = 'Mine' WHERE id = 2"),
	'every one'   => $between(array('scope' => 'all', 'operation' => 'set', 'field' => 'brand', 'value' => 'X'), 'DELETE FROM products WHERE id = 2'),
);

print json_encode($out);
