<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's Bulk Rename plan (view_folders.php), run in
 * Node with the drawer's own functions: which name each row ends up with,
 * which rows cannot be applied, the order the renames are sent in, and what
 * the toast says about a refused one.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Runs $code after the screen's bulkRename functions with a stubbed drawer:
// F holds the fields, bulkRenameItems the selection; $code sets out. Null
// when Node cannot run.
function explorer_bulk_rename_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, "\n    function bulkRenameSplit(");
	$end = strpos($source, "\n    function bulkRenameRefresh(");
	pg_assert_true(($start !== false) && ($end !== false) && ($end > $start), 'the plan functions are found');

	$script = "var F = { rename_mode: 'replace', rename_keep_extension: true, rename_start: '1' }, catalog = false, asked = [], out = null;\n"
		. "var bulkRenameItems = [], bulkRenameStored = {}, bulkRenameAsking = {}, L = { request_failed: 'failed' };\n"
		. "function insideCatalog() { return catalog; }\n"
		. "function foldText(text) { return String(text).toLowerCase(); }\n"
		. "function toast() {}\n"
		. "function bulkRenameRefresh() {}\n"
		. "function api(payload, done) { asked.push(payload); done({ status: 'success', names: payload.names.map(function (name) { return name.replace(/ /g, '_'); }) }); }\n"
		. substr($source, $start, $end - $start) . "\n"
		. "bulkRenameField = function (id) { return (F[id] === undefined) ? '' : F[id]; };\n"
		. "bulkRenameChecked = function (id) { return !!F[id]; };\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgbr');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A page name is its address: the server cleans it as the page screens do,
// so the preview asks for it as it does for a file name.
function test_bulk_rename_preview_cleans_page_names()
{
	pg_assert_same(
		array('About_us', 'a/__/b', 'Hakkımızda', '', ''),
		pg_explorer_rename_preview_names(array(' About us', '/a/../b', 'Hakkımızda', '///', array('x')), 'page')
	);
	pg_assert_same(array('Urun_photo.jpg'), pg_explorer_rename_preview_names(array('Ürün photo.jpg'), 'file'), 'a file keeps its own rule');
}

function test_bulk_rename_plan_shows_stored_page_names()
{
	$res = explorer_bulk_rename_node("
		bulkRenameItems = [
			{ kind: 'page', id: 1, name: 'about' },
			{ kind: 'file', id: 2, name: 'price.pdf' },
			{ kind: 'folder', id: 3, name: 'Images', parent_id: 1 }
		];
		F.rename_mode = 'affix'; F.rename_prefix = 'new ';
		var first = bulkRenamePlan();
		bulkRenameAskStored(first.filter(function (row) { return row.pending; }));
		out = {
			waiting: first.map(function (row) { return row.pending; }),
			asked: asked.map(function (each) { return [each.item_kind, each.names]; }),
			names: bulkRenamePlan().map(function (row) { return row.name; })
		};");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(true, true, false), $res['waiting'], 'a folder keeps what was typed');
	pg_assert_same(array(array('file', array('new price.pdf')), array('page', array('new about'))), $res['asked'], 'each kind is asked by its own rule');
	pg_assert_same(array('new_about', 'new_price.pdf', 'new Images'), $res['names']);
}

// A page and a file may be typed alike and stored apart.
function test_bulk_rename_stored_names_are_kept_by_kind()
{
	$res = explorer_bulk_rename_node("
		bulkRenameStored['page:same name'] = 'same_page';
		bulkRenameStored['file:same name'] = 'same_file';
		out = [
			bulkRenameStoredName({ kind: 'page' }, 'same name'),
			bulkRenameStoredName({ kind: 'file' }, 'same name'),
			bulkRenameStoredName({ kind: 'folder' }, 'same name')
		];");

	if ($res !== null) {
		pg_assert_same(array('same_page', 'same_file', 'same name'), $res);
	}
}

// Names are compared as their columns compare them (utf8mb4_unicode_ci), and
// only with the rows they can meet: pages and files share the web root, a
// folder meets the folders beside it.
function test_bulk_rename_clash_is_compared_as_the_server_does()
{
	$res = explorer_bulk_rename_node("
		var plan = function (items) {
			bulkRenameItems = items;
			items.forEach(function (item) { bulkRenameStored[item.kind + ':x' + item.name] = 'x' + item.name; });
			F.rename_mode = 'affix'; F.rename_prefix = 'x';
			return bulkRenamePlan().map(function (row) { return row.clash; });
		};
		out = {
			letterI: plan([{ kind: 'file', id: 1, name: 'IMG_1.jpg' }, { kind: 'file', id: 2, name: 'img_1.jpg' }]),
			accents: plan([{ kind: 'page', id: 1, name: 'İletişim' }, { kind: 'page', id: 2, name: 'iletisim' }]),
			dotless: plan([{ kind: 'page', id: 1, name: 'kırık' }, { kind: 'page', id: 2, name: 'kirik' }]),
			root: plan([{ kind: 'page', id: 1, name: 'about' }, { kind: 'file', id: 1, name: 'About' }]),
			folder: plan([{ kind: 'folder', id: 1, name: 'about', parent_id: 5 }, { kind: 'page', id: 1, name: 'about' }]),
			parents: plan([{ kind: 'folder', id: 1, name: 'A', parent_id: 5 }, { kind: 'folder', id: 2, name: 'a', parent_id: 6 }]),
			siblings: plan([{ kind: 'folder', id: 1, name: 'A', parent_id: 5 }, { kind: 'folder', id: 2, name: 'a', parent_id: 5 }])
		};
		catalog = true;
		out.catalog = plan([{ kind: 'group', id: 1, name: 'A' }, { kind: 'product', id: 1, name: 'a' }, { kind: 'product', id: 2, name: 'A' }]);");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(false, true), $res['letterI'], 'I and i are one letter to the server');
	pg_assert_same(array(false, true), $res['accents']);
	pg_assert_same(array(false, false), $res['dotless'], 'the dotless letter is its own');
	pg_assert_same(array(false, true), $res['root'], 'a page and a file cannot share an address');
	pg_assert_same(array(false, false), $res['folder'], 'a folder name is no address');
	pg_assert_same(array(false, false), $res['parents'], 'folders of two parents');
	pg_assert_same(array(false, true), $res['siblings']);
	pg_assert_same(array(false, false, true), $res['catalog'], 'a group and a product may share a name');
}

// Numbered names move up by one: each name is free only once the row that
// holds it has moved on, so the last one goes first. Two rows that would
// swap names hold each other up, and a name a row keeps is not free at all;
// both are said in the preview instead of refused by the server.
function test_bulk_rename_goes_in_the_order_the_names_come_free()
{
	$res = explorer_bulk_rename_node("
		L.rename_held = 'held';
		var run = function (names, pattern, start) {
			bulkRenameItems = names.map(function (name, index) { return { kind: 'folder', id: index, name: name, parent_id: 1 }; });
			F.rename_mode = 'number'; F.rename_pattern = pattern; F.rename_start = String(start);
			var plan = bulkRenamePlan();
			return {
				order: bulkRenameOrder(plan).map(function (row) { return row.item.name + '>' + row.name; }),
				held: plan.filter(function (row) { return row.held; }).map(function (row) { return row.item.name; }),
				clash: plan.filter(function (row) { return row.clash; }).map(function (row) { return row.item.name; })
			};
		};
		out = {
			up: run(['photo-1', 'photo-2', 'photo-3'], 'photo-#', 2),
			down: run(['photo-2', 'photo-3', 'photo-4'], 'photo-#', 1),
			swap: run(['photo-2', 'photo-1', 'other'], 'photo-#', 1),
			kept: run(['a', 'b', 'photo-3'], 'photo-3', 1),
			letterCase: run(['PHOTO-1'], 'photo-#', 1)
		};");

	if ($res === null) {
		return;
	}

	pg_assert_same(array('photo-3>photo-4', 'photo-2>photo-3', 'photo-1>photo-2'), $res['up']['order']);
	pg_assert_same(array(), $res['up']['held']);
	pg_assert_same(array('photo-2>photo-1', 'photo-3>photo-2', 'photo-4>photo-3'), $res['down']['order']);
	pg_assert_same(array('other>photo-3'), $res['swap']['order'], 'the row beside a swap still goes');
	pg_assert_same(array('photo-2', 'photo-1'), $res['swap']['held']);
	pg_assert_same(array(), $res['kept']['order'], 'photo-3 keeps its name, so nothing can take it');
	pg_assert_same(array('a'), $res['kept']['held']);
	pg_assert_same(array('PHOTO-1>photo-1'), $res['letterCase']['order'], 'a row is not held up by its own name');
}

// "That name is already in use." says nothing in a run of forty: each
// refusal carries the item it is about, and the rest are counted.
function test_bulk_rename_names_the_refused_rows()
{
	$res = explorer_bulk_rename_node("
		var taken = 'That name is already in use.';
		out = [
			bulkRenameRefusals([{ name: 'a.jpg', message: taken }]),
			bulkRenameRefusals([{ name: 'P-1', message: 'P-1 is held by another product.' }]),
			bulkRenameRefusals(['a', 'b', 'c', 'd', 'e'].map(function (name) { return { name: name + '.jpg', message: taken }; }))
		];");

	if ($res !== null) {
		pg_assert_same('a.jpg: That name is already in use.', $res[0]);
		pg_assert_same('P-1 is held by another product.', $res[1], 'a message that names the item is left as it is');
		pg_assert_same('a.jpg: That name is already in use. b.jpg: That name is already in use. c.jpg: That name is already in use. +2', $res[2]);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains('errors.push({ name: row.item.name, message: response.message || L.request_failed });', $source);
	pg_assert_contains('errors.push({ name: row.item.name, message: L.request_failed });', $source);
	pg_assert_contains('bulkRenameRefusals(errors)', $source);
}
