<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's delete windows name the live flows that send a page as
 * an e-mail: one page, several, a folder with such a page in it, all that the
 * Recycle Bin holds. The server's
 * answer runs in a process of its own with a stand-in for the database; the
 * screen's functions run under node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The answer of explorer_delete_check for a request, with the queries it
// asked. Folders: 1 root, 2 below it, 3 below 2, 4 beside them. $pages: page
// id => folder id. $closed: folders the person may not edit. $bin: the rows
// of the Recycle Bin, whose folder is 2.
function explorer_delete_mail_flows_answer($request, $pages, $closed = array(), $bin = array())
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$request = ' . var_export($request, true) . ';
$pages = ' . var_export($pages, true) . ';
$closed = ' . var_export($closed, true) . ';
$bin = ' . var_export($bin, true) . ';
' . <<<'PHP'
$queries = array();
$asked = array();

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function respond($answer) { echo json_encode($answer + array('queries' => $GLOBALS['queries'], 'asked' => $GLOBALS['asked'])); exit; }
function check_edit_access($folder) { return !in_array((int) $folder, $GLOBALS['closed'], true); }
function pg_page_edit_access($page, $folder) { return check_edit_access($folder); }
function pg_explorer_own_name($name, $id) { return $name; }
function pg_recycle_live_themes_in($ids) { return array(); }
function pg_recycle_live_theme_folder_refusal($name, $themes) { return ''; }
function pg_recycle_workspace_refusal($id) { return ''; }
function pg_recycle_ready() { return true; }
function pg_recycle_folder_id($create) { return 2; }
function db_value($sql) { return 0; }
function db_values($sql) { return array(); }

function pg_explorer_folder_map() {
	$map = array();

	foreach (array(1 => 0, 2 => 1, 3 => 2, 4 => 1) as $id => $parent) {
		$map[$id] = array('folder_id' => $id, 'folder_parent' => $parent, 'folder_name' => 'Folder ' . $id);
	}

	return $map;
}

function db_items($sql) {
	$GLOBALS['queries'][] = $sql;

	if (strpos($sql, 'FROM recycle_bin') !== false) {
		return $GLOBALS['bin'];
	}

	if (strpos($sql, 'FROM page') === false) {
		return array();
	}

	$ids = function ($column) use ($sql) {
		return preg_match('/' . $column . ' IN \(([\d,]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : array();
	};
	$rows = array();

	foreach ($GLOBALS['pages'] as $id => $folder) {
		if (in_array($id, $ids('page_id'), true) || in_array($folder, $ids('page_folder'), true)) {
			$rows[] = array('page_id' => (string) $id, 'page_folder' => (string) $folder, 'page_name' => 'p' . $id, 'page_type' => 'standard');
		}
	}

	return $rows;
}

// Page 9 is sent by the flow "Shipped".
function pg_explorer_page_mail_flows($user, $page_ids) {
	sort($page_ids);
	$GLOBALS['asked'][] = $page_ids;

	return in_array(9, $page_ids, true) ? array('Shipped') : array();
}

function pg_explorer_page_mail_flows_text($names, $many) {
	return $names ? (($many === 'bin') ? 'bin: ' : ($many ? 'many: ' : 'one: ')) . implode(', ', $names) : '';
}

require PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php';

pg_explorer_handle_delete_check('explorer_delete_check', $request, array('id' => 5, 'role' => 1, 'delete_pages' => true));
PHP
	);
}

// The window for a selection: one page, several, folders with what is below.
function test_explorer_delete_check_names_flows_of_a_selection()
{
	$pages = array(9 => 3, 10 => 1, 11 => 4);
	$ask = function ($items, $closed = array()) use ($pages) {
		return explorer_delete_mail_flows_answer(array('items' => $items), $pages, $closed);
	};
	$page = function ($id) { return array('kind' => 'page', 'id' => $id); };
	$folder = function ($id) { return array('kind' => 'folder', 'id' => $id); };

	$one = $ask(array($page(9)));

	if ($one === null) {
		return;
	}

	pg_assert_same('success', $one['status'] ?? $one);
	pg_assert_same('one: Shipped', $one['mail_flows'], 'one page');
	pg_assert_same('', $ask(array($page(10)))['mail_flows'], 'a page no flow sends');
	pg_assert_same('many: Shipped', $ask(array($page(9), $page(10)))['mail_flows'], 'several pages');
	pg_assert_same('many: Shipped', $ask(array($folder(2)))['mail_flows'], 'a folder with the page in a folder below it');
	pg_assert_same('', $ask(array($folder(4)))['mail_flows'], 'the folder beside it');

	$mixed = $ask(array($folder(4), $page('9'), array('kind' => 'file', 'id' => 9)));
	pg_assert_same('many: Shipped', $mixed['mail_flows'], 'a folder and the page');
	pg_assert_same(array(array(9, 11)), $mixed['asked'], 'every page asked about at once');

	pg_assert_same('', $ask(array($page(9)), array(3))['mail_flows'], 'a page in a folder the person may not edit');
	pg_assert_same('', $ask(array(array('kind' => 'file', 'id' => 9)))['mail_flows'], 'a file with the number of the page');

	foreach (array('x', array('x'), array(array('kind' => array('page'), 'id' => 9)), array(array('kind' => 'page', 'id' => array(9)))) as $broken) {
		$answer = $ask($broken);
		pg_assert_same('', $answer['mail_flows'] ?? $answer, 'an item that is none');
		pg_assert_same(array(), $answer['queries'], 'and nothing is read for it');
	}
}

// Two hundred pages are read as one is.
function test_explorer_delete_check_queries_do_not_grow()
{
	$items = array();

	for ($id = 1; $id <= 200; $id++) {
		$items[] = array('kind' => 'page', 'id' => $id);
	}

	$many = explorer_delete_mail_flows_answer(array('items' => $items), array_fill(1, 200, 3));

	if ($many === null) {
		return;
	}

	pg_assert_same(1, count($many['queries'] ?? array()), 'one query for the pages');
	pg_assert_same(1, count($many['asked'] ?? array()), 'and one question about the flows');
	pg_assert_same('many: Shipped', $many['mail_flows'] ?? $many);
}

// The window for one folder has the sentence beside its counts.
function test_explorer_delete_check_names_flows_of_a_folder()
{
	$answer = explorer_delete_mail_flows_answer(array('item_folder_id' => 2), array(9 => 3, 10 => 1));

	if ($answer === null) {
		return;
	}

	pg_assert_same('many: Shipped', $answer['mail_flows'] ?? $answer);
	pg_assert_same(1, $answer['counts']['pages'] ?? null);

	$other = explorer_delete_mail_flows_answer(array('item_folder_id' => 4), array(9 => 3, 10 => 1));
	pg_assert_same('', $other['mail_flows'] ?? $other, 'a folder without such a page');
}

// "Empty Recycle Bin": the pages it would delete, in the bin itself and in a
// folder of the bin. Folder 2 is the bin, folder 3 lies in it.
function test_explorer_empty_bin_names_flows()
{
	$ask = function ($pages, $bin, $closed = array()) {
		return explorer_delete_mail_flows_answer(array('all' => true), $pages, $closed, $bin);
	};
	$row = function ($type, $id) { return array('item_type' => $type, 'item_id' => (string) $id); };
	$answer = $ask(array(9 => 2, 10 => 2, 11 => 4), array($row('page', 9), $row('page', 10)));

	if ($answer === null) {
		return;
	}

	pg_assert_same('bin: Shipped', $answer['mail_flows'] ?? $answer);
	pg_assert_same(array(array(9, 10)), $answer['asked'], 'the pages of the bin, at once');
	pg_assert_same(2, count($answer['queries']), 'one query for the bin and one for its pages');
	pg_assert_same('bin: Shipped', $ask(array(9 => 3), array($row('folder', 3)))['mail_flows'], 'a page in a binned folder');
	pg_assert_same('', $ask(array(9 => 4), array($row('page', 9)))['mail_flows'], 'a page that left the bin another way stays');
	pg_assert_same('', $ask(array(9 => 4), array($row('folder', 4)))['mail_flows'], 'and so does a folder');
	pg_assert_same('', $ask(array(9 => 2), array())['mail_flows'], 'a page without a record is not emptied');
	pg_assert_same('', $ask(array(9 => 2), array($row('page', 9)), array(2))['mail_flows'], 'a person who may not edit the bin');
}

// One function of the screen's script, up to the next one at the same indent.
function explorer_delete_mail_flows_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    function ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// What a press of Delete does on the screen: which window opens with which
// sentence, or that the page goes at once.
function test_explorer_delete_windows_say_the_flows()
{
	$functions = '';

	foreach (array('askMailFlows', 'askMailFlowsOf', 'deleteSelection', 'permanentDeleteSelection', 'emptyRecycleBin') as $name) {
		$functions .= explorer_delete_mail_flows_function($name);
	}

	pg_assert_contains('function askMailFlows(', $functions, 'askMailFlows() is found');

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
var log, selected, bin, inside, answer;
var L = {}, state = { recycle: {} };
var mailFlowsAsked = false;
function selectedItems() { return selected; }
function insideCatalog() { return false; }
function insideShortLinks() { return false; }
function insideErp() { return false; }
function insideBackups() { return false; }
function insideBin() { return inside; }
function itemsDeletable() { return true; }
function binKindOf(item) { return item.kind; }
function binnedItems(response, items) { return items; }
function pushUndo() {}
function binToast() {}
function binDeleteToast() {}
function refusalToast() {}
function reload() {}
function failedText() { return 'failed'; }
function toast(text) { log.push('toast ' + text); }
function openDeleteFolderModal(id, mode) { log.push('folder ' + id + ' ' + (mode || 'hard')); }
function openDeleteSelectionModal(items, mode, run, note, warning) { log.push('window ' + mode + ' ' + items.length + ' [' + (warning || '') + ']'); }
function api(payload, done, fail) {
	log.push(payload.type + ' ' + (payload.all ? 'all' : payload.items.map(function (item) { return item.kind + item.id; }).join(',')));
	if (payload.type !== 'explorer_delete_check') { return; }
	if (answer === 'wait') { return; }
	if (answer === 'fail') { fail({}); return; }
	done(answer);
}
function press(items, options) {
	log = [];
	selected = items;
	bin = !options || (options.bin !== false);
	inside = !!(options && options.inside);
	state.recycle.available = bin;
	answer = (options && options.answer) || { status: 'success', mail_flows: items.some(function (item) { return item.id === 9; }) ? 'Shipped' : '' };
	deleteSelection();
	return log;
}
function fmt(text, values) { return text + ' ' + values.join(); }
var window = { confirm: function (text) { log.push('confirm ' + text); return yes; } }, yes = true;
function empty(options) {
	log = [];
	L.bin_confirm_empty = 'items';
	state.recycle.count = (options.count === undefined) ? 3 : options.count;
	yes = options.yes !== false;
	answer = options.answer || { status: 'success', mail_flows: '' };
	emptyRecycleBin();
	return log;
}
var page = { kind: 'page', id: 9 }, other = { kind: 'page', id: 10 }, file = { kind: 'file', id: 1 };
var full = { kind: 'folder', id: 9 }, emptyFolder = { kind: 'folder', id: 4, empty: true };
var out = {
	one: press([page]),
	plain: press([other]),
	many: press([page, other]),
	folders: press([full, file]),
	folder: press([full]),
	files: press([file, { kind: 'file', id: 2 }]),
	empty: press([emptyFolder]),
	purge: press([page], { inside: true }),
	hard: press([page], { bin: false }),
	refused: press([page], { answer: { status: 'error', message: 'no' } }),
	fail: press([page], { answer: 'fail' }),
	bin: empty({ answer: { status: 'success', mail_flows: 'Shipped' } }),
	binPlain: empty({}),
	binNo: empty({ yes: false }),
	binNone: empty({ count: 0 }),
	binFail: empty({ answer: 'fail' })
};
out.wait = press([page], { answer: 'wait' });
deleteSelection();
out.twice = log.slice();
process.stdout.write(JSON.stringify(out));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgflows') . '.js';
	file_put_contents($file, $functions . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	@unlink(substr($file, 0, -3));

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	$expected = array(
		'one' => array('explorer_delete_check page9', 'window bin 1 [Shipped]'),
		'plain' => array('explorer_delete_check page10', 'explorer_recycle_delete page10'),
		'many' => array('explorer_delete_check page9,page10', 'window bin 2 [Shipped]'),
		'folders' => array('explorer_delete_check folder9', 'window bin 2 [Shipped]'),
		'folder' => array('folder 9 bin'),
		'files' => array('window bin 2 []'),
		'empty' => array('explorer_recycle_delete folder4'),
		'purge' => array('explorer_delete_check page9', 'window purge 1 [Shipped]'),
		'hard' => array('explorer_delete_check page9', 'window hard 1 [Shipped]'),
		'refused' => array('explorer_delete_check page9', 'toast no'),
		'fail' => array('explorer_delete_check page9', 'toast failed'),
		'bin' => array('explorer_delete_check all', "confirm items 3\n\nShipped", 'explorer_hard_delete all'),
		'binPlain' => array('explorer_delete_check all', 'confirm items 3', 'explorer_hard_delete all'),
		'binNo' => array('explorer_delete_check all', 'confirm items 3'),
		'binNone' => array(),
		'binFail' => array('explorer_delete_check all', 'toast failed'),
		'wait' => array('explorer_delete_check page9'),
		'twice' => array('explorer_delete_check page9'),
	);
	$result = json_decode(implode("\n", $out), true);

	foreach ($expected as $case => $steps) {
		pg_assert_same($steps, $result[$case] ?? null, $case);
	}

	pg_assert_contains('if (warning) { html += deleteWarning(warning); }', explorer_delete_mail_flows_function('openDeleteSelectionModal'));
	pg_assert_contains('if (response.mail_flows) { html += deleteWarning(response.mail_flows); }', explorer_delete_mail_flows_function('openDeleteFolderModal'));
	pg_assert_contains("' + esc(text) + '", explorer_delete_mail_flows_function('deleteWarning'), 'a flow\'s name is text');
}
