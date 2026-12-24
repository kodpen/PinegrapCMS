<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Board's filter by a task field: which fields and values it
 * takes (ws_task_field_filter_check()), which stored values its condition
 * finds (ws_tasks_field_sql(), includes/workspace/task_fields.php), the
 * control "Field" of the toolbar (PGWsTaskFields.filter(),
 * assets/js/workspace_task_fields.js) and the reads that take it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_board_field_filter_test_fields()
{
	$field = function ($id, $type, $options = array()) {
		return array('id' => $id, 'channel_id' => 4, 'name' => 'Field ' . $id, 'type' => $type, 'options' => $options, 'position' => $id);
	};

	return array(
		$field(1, 'text'),
		$field(2, 'status', array('card' => true, 'choices' => array(
			array('key' => 's1', 'label' => 'One', 'color' => '#123456'),
			array('key' => 's10', 'label' => 'Ten'),
		))),
		$field(3, 'checkbox'),
		$field(12, 'person'),
		$field(13, 'money'),
	);
}

function test_workspace_board_field_filter_offers_three_types()
{
	$offered = ws_task_fields_filterable(workspace_board_field_filter_test_fields());

	pg_assert_same(array(2, 3, 12), array_column($offered, 'id'));
	pg_assert_same(array('key' => 's10', 'label' => 'Ten', 'color' => ''), $offered[0]['choices'][1]);
	pg_assert_same(array(), $offered[2]['choices'], 'the people are the screen\'s own list');
	pg_assert_same(array(), ws_task_fields_filterable(array()));
}

function test_workspace_board_field_filter_checks_field_and_value()
{
	$check = function ($field, $value) {
		$answer = ws_task_field_filter_check(workspace_board_field_filter_test_fields(), $field, $value);

		return ($answer['error'] !== '') ? $answer['error'] : $answer['filter']['value'];
	};

	pg_assert_same('s1', $check(2, 's1'));
	pg_assert_same('field_value', $check(2, 's2'), 'a choice that was deleted');
	pg_assert_same('field_value', $check(2, ''));
	pg_assert_same('field_value', $check(2, array('s1')));
	pg_assert_same(true, $check(3, '1'));
	pg_assert_same(true, $check(3, 'True'));
	pg_assert_same(false, $check(3, '0'));
	pg_assert_same(false, $check(3, 'false'));
	pg_assert_same('field_value', $check(3, ''), 'no value is no "Not ticked"');
	pg_assert_same(7, $check(12, '7'));
	pg_assert_same(-1, $check(12, -1));

	foreach (array('0', '-2', '7 or 1', '1.5', '') as $value) {
		pg_assert_same('field_value', $check(12, $value), 'person ' . $value);
	}

	pg_assert_same('field_type', $check(1, 'x'));
	pg_assert_same('field_type', $check(13, '5'));
	pg_assert_same('field_unknown', $check(99, 's1'), 'a field that was deleted');
	pg_assert_same('field_unknown', $check(0, ''));
}

function test_workspace_board_field_filter_finds_the_stored_values()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	// PDO's own method for this is deprecated from PHP 8.5.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$pdo = new $class('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->$define('SUBSTRING_INDEX', function ($text, $mark, $count) {
		return ($text === null) ? null : implode($mark, array_slice(explode($mark, $text), min(0, $count), abs($count)));
	}, 3);
	$pdo->exec('CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER, fields TEXT)');
	$pdo->exec('CREATE TABLE user (user_id INTEGER)');
	$pdo->exec('INSERT INTO user VALUES (1), (7), (77)');
	$add = $pdo->prepare('INSERT INTO ws_tasks VALUES (?, ?, ?)');
	$stored = array(
		1 => array('2' => 's1', '3' => true, '12' => 7),
		2 => array('12' => 77, '2' => 's10'),
		3 => null,
		// A text that reads like the values of the other fields.
		4 => array('1' => '"2":"s1","3":true,"12":7}', '13' => 7),
		5 => array('1' => 'a \\', '3' => true, '12' => 7, '13' => 100),
		6 => array('3' => false, '12' => null),
		// 99 has no account any more; s9 was a choice once.
		7 => array('12' => 99, '2' => 's9'),
		8 => array('112' => 7, '22' => 's1', '33' => true),
	);

	foreach ($stored as $id => $values) {
		$add->execute(array($id, 4, ($values === null) ? null : json_encode((object) $values, JSON_UNESCAPED_UNICODE)));
	}

	$add->execute(array(9, 4, ''));
	$add->execute(array(20, 5, json_encode((object) $stored[1])));
	$add->execute(array(21, 5, null));

	$found = function ($field, $value) use ($pdo) {
		$filter = ws_task_field_filter_check(workspace_board_field_filter_test_fields(), $field, $value)['filter'];

		return array_map('intval', $pdo->query('SELECT t.id FROM ws_tasks t WHERE ' . ws_tasks_field_sql($filter) . ' ORDER BY t.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1), $found(2, 's1'), 'not s10, not a text, not another channel\'s');
	pg_assert_same(array(2), $found(2, 's10'));
	pg_assert_same(array(1, 5), $found(3, '1'));
	pg_assert_same(array(2, 3, 4, 6, 7, 8, 9), $found(3, '0'), 'never held, emptied or false');
	pg_assert_same(array(1, 5), $found(12, '7'), 'not 77');
	pg_assert_same(array(3, 4, 6, 7, 8, 9), $found(12, '-1'), 'never held, emptied, or a person whose account is gone');
}

function test_workspace_board_field_filter_is_in_the_reads()
{
	$sql = ws_tasks_filters_sql(array('status' => 'all', 'field' => array('channel_id' => 4, 'id' => 3, 'type' => 'checkbox', 'value' => false)))['where'];
	pg_assert_same(1, count($sql));
	pg_assert_contains("t.channel_id = '4'", $sql[0]);
	pg_assert_same(array(), ws_tasks_filters_sql(array('status' => 'all', 'field' => null))['where']);

	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_same(2, substr_count($actions, "(string) (\$request['field_value'] ?? '')"), 'the board and the list');

	// The shared board shows no field's value, nor lets one be found out.
	$shared = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/share_links_board.php');
	pg_assert_contains("ws_channel_board(\$reader, \$channel, array('group_by' => 'status'))", $shared);
	pg_assert_true(strpos($shared, 'field_value') === false);
}

function test_workspace_board_field_filter_routes_take_it()
{
	foreach (ws_api_routes() as $route) {
		if (!in_array($route['id'], array('workspace.tasks.list', 'workspace.channels.board.get'), true)) {
			continue;
		}

		$params = array_column($route['params'], null, 'name');
		pg_assert_same('int', $params['field']['type'], $route['id']);
		pg_assert_same('string', $params['field_value']['type'], $route['id']);
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_channel_reads.php');
	pg_assert_contains('ws_api_task_field_filter(ws_task_fields(', $source, 'the board refuses what it cannot filter by');
	pg_assert_contains('ws_api_task_field_filter(ws_api_task_fields_of(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php'));
}

// The control, pressed through in Node: what each step shows and says.
function test_workspace_board_field_filter_control()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'no Node here');
		return;
	}

	$script = <<<'JS'
var document = { activeElement: null, addEventListener: function () {} };
function el(tag, className, text) {
	var node = { tag: tag, className: className || '', own: text === undefined ? '' : String(text), attrs: {}, on: {}, children: [], style: { setProperty: function () {} },
		appendChild: function (kid) { node.children.push(kid); return kid; },
		removeChild: function (kid) { node.children.splice(node.children.indexOf(kid), 1); },
		setAttribute: function (name, value) { node.attrs[name] = String(value); },
		addEventListener: function (name, run) { node.on[name] = run; },
		focus: function () { document.activeElement = node; },
		contains: function (other) { return node === other || node.children.some(function (kid) { return kid.contains(other); }); },
		closest: function () { return null; },
		querySelector: function (query) { return node.children.filter(function (kid) {
			return (query === '.is-on') ? / is-on/.test(kid.className) : (query === '[data-ws-tf-field="' + kid.attrs['data-ws-tf-field'] + '"]');
		})[0] || null; } };
	Object.defineProperty(node, 'firstChild', { get: function () { return node.children[0] || null; } });
	Object.defineProperty(node, 'textContent', { get: function () { return node.own + node.children.map(function (kid) { return kid.textContent; }).join(''); }, set: function (text) { node.own = text; } });
	return node;
}
var window = { addEventListener: function () {}, PGWsKit: { el: el, icon: function (name, more) { return el('i', name + ' ' + (more || '')); },
	avatar: function () { return el('span', 'avatar'); },
	t: function (key, one, two) { return (key === 'tf_named') ? one + ': ' + two : key; } } };
JS
		. "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js') . <<<'JS'

var said = [];
var control = window.PGWsTaskFields.filter([{ id: 7, name: 'Ayşe' }], function (chosen) { said.push(chosen); });
var button = control.node.children[0];
var list = control.node.children[1];
var fields = [{ id: 2, name: 'Stage', type: 'status', choices: [{ key: 's1', label: 'One', color: '' }] }, { id: 3, name: 'Signed', type: 'checkbox', choices: [] }, { id: 12, name: 'Owner', type: 'person', choices: [] }];
var log = [];
function press(at) { list.children[at].on.click({ stopPropagation: function () {} }); }
function rows() { return list.hidden ? null : list.children.map(function (row) { return row.textContent; }); }
control.offer(fields);
log.push([button.textContent, control.text(), rows()]);
button.on.click();
log.push([rows(), button.attrs['aria-expanded']]);
press(1);
log.push(rows());
press(1);
log.push([rows(), control.text(), button.attrs['aria-label'], document.activeElement === button]);
button.on.click(); press(2); log.push(rows()); press(2); log.push(control.text());
button.on.click(); press(3); log.push(rows()); press(0); log.push(rows()); press(3); press(1); log.push(control.text());
button.on.click(); press(3); press(1);
fields = JSON.parse(JSON.stringify(fields)); fields[2].name = 'Lead';
control.offer(fields); log.push(control.text());
control.clear(); log.push([control.text(), button.textContent]);
button.on.click(); press(0);
console.log(JSON.stringify([log, said]));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgwsfield');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$read = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($read), 'Node pressed it through: ' . implode("\n", $out));

	if (!is_array($read)) {
		return;
	}

	list($log, $said) = $read;
	pg_assert_same(array('tf_filter_every', '', null), $log[0], 'nothing chosen, the list closed');
	pg_assert_same(array(array('tf_filter_every', 'Stage', 'Signed', 'Owner'), 'true'), $log[1], 'the fields by name');
	pg_assert_same(array('Stage', 'One'), $log[2], 'the way back, then the choices');
	pg_assert_same(array(null, 'Stage: One', 'tf_filter: Stage: One', true), $log[3], 'chosen: said in the button, which has the focus');
	pg_assert_same(array('Signed', 'tf_ticked', 'tf_unticked'), $log[4]);
	pg_assert_same('Signed: tf_unticked', $log[5], 'one field at a time');
	pg_assert_same(array('Owner', 'tf_nobody', 'Ayşe'), $log[6]);
	pg_assert_same(array('tf_filter_every', 'Stage', 'Signed', 'Owner'), $log[7], 'back to the fields');
	pg_assert_same('Owner: tf_nobody', $log[8]);
	pg_assert_same('Lead: tf_nobody', $log[9], 'a renamed field');
	pg_assert_same(array('', 'tf_filter_every'), $log[10]);
	pg_assert_same(array(array('id' => 2, 'value' => 's1'), array('id' => 3, 'value' => '0'), array('id' => 12, 'value' => '-1')), $said,
		'each choice asks for a reading once; the same again, clear() and "Every field" with none chosen do not');
}

// The board drops a filter a reading did not narrow by, and draws no
// control for a channel with no such field.
function test_workspace_board_field_filter_goes_with_its_field()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_contains('if (self.field && !data.field_kept) {', $source);
	pg_assert_contains('self.fieldField.off = !(data.filter_fields || []).length;', $source);
	pg_assert_same(3, substr_count($source, 'fieldsOffered(self, data)'), 'the Board and the List read it, one function');
	pg_assert_contains('clear: function () { self.field = null; control.clear(); }', $source, '"Clear" takes it off with the others');
}
