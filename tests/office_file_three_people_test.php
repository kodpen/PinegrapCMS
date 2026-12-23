<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One Word or Excel file several people work on: what a colleague did to the
 * file while its window was open (a rename, a move, a new upload) stays, and
 * what is typed while a save is on its way is not lost
 * (includes/explorer/handle_file_window.php, includes/fn/office_edit.php,
 * view_folders.php, assets/js/pg_office_view.js, assets/js/workspace.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The text of a script from one marker up to the next.
function office_three_people_part($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start + strlen($from));

	pg_assert_true($end !== false, $file . ' has no part from ' . $from);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// Runs a script under Node and answers its JSON; null without Node.
function office_three_people_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgo3p');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_office_three_people_save_keeps_a_rename_and_a_move()
{
	$file = array('name' => 'fiyatlar-2027.xlsx', 'folder' => 288, 'description' => 'Onaylandı', 'design' => 0);
	$opened = array('name' => 'fiyat.xlsx', 'folder_id' => 286, 'description' => '', 'design' => '0',
		'name_was' => 'fiyat.xlsx', 'folder_id_was' => 286, 'description_was' => '', 'design_was' => '0');

	$kept = pg_explorer_file_save_unmoved($opened, $file);
	pg_assert_same('fiyatlar-2027.xlsx', $kept['name'], 'the new name stays');
	pg_assert_same(288, $kept['folder_id'], 'the new folder stays');
	pg_assert_same('Onaylandı', $kept['description'], 'the new description stays');

	$own = pg_explorer_file_save_unmoved(array_merge($opened, array('name' => 'benim.xlsx')), $file);
	pg_assert_same('benim.xlsx', $own['name'], 'a name typed in this window is saved');
	pg_assert_same(288, $own['folder_id'], 'beside it the folder still stays');

	$old = pg_explorer_file_save_unmoved(array('name' => 'fiyat.xlsx', 'folder_id' => 286), $file);
	pg_assert_same('fiyat.xlsx', $old['name'], 'a request without the opened fields is saved as sent');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	foreach (array('name', 'folder_id', 'description', 'design') as $field) {
		pg_assert_contains('payload.' . $field . '_was = ', $js, 'the window sends the opened ' . $field);
	}
}

// The file window after a save: a field nobody touched shows what the file
// has now, one typed into meanwhile keeps the words and stays unsaved.
function test_office_three_people_window_after_a_save()
{
	$run = office_three_people_node(
		'function input(v) { return { value: v, checked: false, querySelector: function () { return null; }, add: function () {} }; }' . "\n"
		. 'var fields = { file_edit_name: input("a.xlsx"), file_edit_folder: input("286"), file_edit_description: input("typed since"), file_edit_design: input("") };' . "\n"
		. 'var document = { getElementById: function (id) { return fields[id]; } }, fileEditHead = null, fileEdit = {}, Option = function () {};' . "\n"
		. 'function renderFileEditFacts() {} function loadOfficePreview() {}' . "\n"
		. office_three_people_part('/view_folders.php', 'function keepFileEditorOpen(', "\n    // An SVG drawn onto a canvas") . "\n"
		. 'keepFileEditorOpen({}, { name: "b.xlsx", folder_id: 288, description: "", design: false }, { name: "a.xlsx", folder: "286", description: "", design: false, office: [1] }, null);' . "\n"
		. 'console.log(JSON.stringify({ name: fields.file_edit_name.value, folder: fields.file_edit_folder.value, description: fields.file_edit_description.value, baseline: JSON.parse(fileEdit.baseline) }));'
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('b.xlsx', $run['name'] ?? $run);
	pg_assert_same('288', $run['folder'] ?? null);
	pg_assert_same('typed since', $run['description'] ?? null);
	pg_assert_same('', $run['baseline']['description'] ?? null, 'the words typed since are not in the file');
	pg_assert_same(array(), $run['baseline']['office'] ?? null, 'the cells sent are');
}

function test_office_three_people_view_is_held_while_saving()
{
	$run = office_three_people_node(
		'var window = {}, attributes = {}, focused = [], cell = { isConnected: true, focus: function () { focused.push("cell"); } };' . "\n"
		. 'var document = { activeElement: cell };' . "\n"
		. 'var box = { children: [{}, {}], addEventListener: function () {}, contains: function (n) { return n === cell; }, focus: function () { focused.push("box"); },' . "\n"
		. ' setAttribute: function (n, v) { attributes[n] = v; }, removeAttribute: function (n) { delete attributes[n]; }, hasAttribute: function (n) { return n in attributes; } };' . "\n"
		. office_three_people_part('/assets/js/pg_office_view.js', 'function holder(', "\n    function renderBook(") . "\n"
		. 'var still = holder(box); still.hold(true); var during = [still.held(), box.children[0].inert, box.children[1].inert, attributes["aria-busy"]];' . "\n"
		. 'still.hold(false); console.log(JSON.stringify({ during: during, after: [still.held(), box.children[0].inert, "aria-busy" in attributes], focused: focused }));'
	);

	if ($run !== null) {
		pg_assert_same(array(true, true, true, 'true'), $run['during'] ?? $run);
		pg_assert_same(array(false, false, false), $run['after'] ?? null);
		pg_assert_same(array('box', 'cell'), $run['focused'] ?? null, 'after a refusal the cell has the focus again');
	}

	$preview = office_three_people_part('/assets/js/workspace.js', 'function previewFile(', "\n    // ── Context menus");
	pg_assert_true(strpos($preview, 'state.view.hold(true);') < strpos($preview, "api('ws_file_office_save'"), 'held before the save goes out');
	pg_assert_contains('state.view.hold(false);', $preview, 'let go after a refusal');

	$window = office_three_people_part('/view_folders.php', 'function saveFileEditor(', "\n    // The window after a save");
	pg_assert_contains('fileEdit.office.hold(true);', $window);
	pg_assert_contains('fileEdit.office.hold(false);', $window);
}

function test_office_three_people_close_waits_for_the_save()
{
	$preview = office_three_people_part('/assets/js/workspace.js', 'function previewFile(', "\n    // ── Context menus");
	pg_assert_contains("if (state.saving) {\n                    event.preventDefault();\n                    state.closing = true;", str_replace("\r\n", "\n", $preview), 'Close during a save waits for its answer');
	pg_assert_contains('if (!fresh || state.closing) {', $preview, 'and closes once it is stored');
}

function test_office_three_people_leaving_the_page_asks()
{
	$preview = office_three_people_part('/assets/js/workspace.js', 'function previewFile(', "\n    // ── Context menus");
	pg_assert_contains("window.addEventListener('beforeunload'", $preview, 'the channel preview');
	pg_assert_contains('!(fileEdit && (fileEdit.saving || fileEditDirty()))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'), 'the file window');
}

function test_office_three_people_deleted_version_says_so()
{
	$versions = office_three_people_part('/assets/js/workspace.js', 'fileVersions: function (', "\n        // Every picture in the conversation");
	pg_assert_contains("t('file_versions_gone')", $versions);
	pg_assert_contains('disabled: !version.url', $versions);
	pg_assert_contains("'file_versions_gone'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php'));
}

// A file renamed or written over while a save was being built.
function test_office_three_people_save_meets_a_file_moved_meanwhile()
{
	if (!pg_office_ready()) {
		return;
	}

	$directory = sys_get_temp_dir() . '/pgo3p_' . bin2hex(random_bytes(6));
	mkdir($directory);
	$path = $directory . '/fiyat.xlsx';
	$fail = function ($code) { return array('ok' => false, 'code' => $code); };
	$write = function ($meanwhile) use ($path) {
		return function ($zip, $spool) use ($meanwhile) {
			$meanwhile();
			return array('ok' => true, 'parts' => array('docProps/extra.xml' => $spool('<a/>')), 'changed' => 1);
		};
	};

	file_put_contents($path, pg_office_new_bytes('xlsx'));
	$saved = pg_office_save_package($path, pg_office_version($path), $directory, $fail, $write(function () {}));
	pg_assert_true($saved['ok'], 'an untouched file is saved');

	$other = 'written by somebody else';
	$saved = pg_office_save_package($path, pg_office_version($path), $directory, $fail, $write(function () use ($path, $other) { file_put_contents($path, $other); }));
	pg_assert_same('changed', $saved['code'], 'written over meanwhile');
	pg_assert_same($other, file_get_contents($path), 'the other file stays');

	file_put_contents($path, pg_office_new_bytes('xlsx'));
	$moved = $directory . '/yeni.xlsx';
	$saved = pg_office_save_package($path, pg_office_version($path), $directory, $fail, $write(function () use ($path, $moved) { rename($path, $moved); }));
	pg_assert_same('changed', $saved['code'], 'renamed meanwhile');
	pg_assert_true(!file_exists($path), 'no second file under the old name');

	foreach (glob($directory . '/*') as $left) {
		pg_assert_same($moved, $left, 'nothing else is left behind');
		unlink($left);
	}

	rmdir($directory);
}

// A save whose answer was lost is sent again as the same save: neither a
// second copy in the channel nor "changed after you opened it" for one's own.
function test_office_three_people_lost_answer_is_not_a_second_save()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js');

	foreach (array('ws_file_office_save', 'ws_file_office_copy', 'ws_file_office_new', 'ws_file_text_save') as $action) {
		pg_assert_true(in_array($action, pg_panel_sent_once_actions(), true), $action . ' is kept on the server');
		pg_assert_contains("'" . $action . "'", $script, $action . ' carries a key');
	}
}
