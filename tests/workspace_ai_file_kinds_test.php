<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the files of a channel an assistant proposes
 * (includes/workspace/ai_file_kinds.php): the permission Pinegrap AI's
 * application needs, cells and paragraphs named as read_file shows them
 * turned into the edit's changes, the one source of a new file and the one
 * move of a change, both kinds asked one by one, and the hooks that join
 * them to the catalogue, propose_change and read_file.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// Both kinds ask the scopes the Site API's file routes and read_file ask.
function test_ws_ai_wf_scope_refusal_names_the_permission()
{
	$workspace = array('workspace:read', 'workspace:write');

	pg_assert_same('', ws_ai_wf_scope_refusal('channel_file', $workspace), 'a new file with the workspace permissions');
	pg_assert_same('', ws_ai_wf_scope_refusal('message_file', $workspace), 'an edit with the workspace permissions');
	pg_assert_same('', ws_ai_wf_scope_refusal('task', array()), 'a kind of another file is not asked here');

	$refused = ws_ai_wf_scope_refusal('message_file', array('workspace:read'));
	pg_assert_contains('workspace:write', $refused, 'the missing permission is named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
	pg_assert_true(strpos($refused, 'workspace:read and') === false, 'a permission held is not named');

	pg_assert_contains('workspace:read and workspace:write', ws_ai_wf_scope_refusal('channel_file', array()), 'both named when both lack');
}

// Cells as read_file shows a sheet: a bare cell, a sheet named before it,
// a quoted sheet name, a dollar sign; anything else refused.
function test_ws_ai_wf_cell_list()
{
	$listed = ws_ai_wf_cell_list(array('b2' => '42', 'Sheet2!C5' => '=SUM(C1:C4)', "'My ''own'' sheet'!\$A\$1" => 'x'));

	pg_assert_true($listed['ok'], 'the cells are read');
	pg_assert_same(array(
		array('cell' => 'B2', 'value' => '42'),
		array('cell' => 'C5', 'value' => '=SUM(C1:C4)', 'sheet' => 'Sheet2'),
		array('cell' => 'A1', 'value' => 'x', 'sheet' => "My 'own' sheet"),
	), $listed['changes'], 'each as the edit\'s {sheet, cell, value}');

	foreach (array('B', '2', 'B0', 'Total', 'AAAA1') as $name) {
		pg_assert_true(!ws_ai_wf_cell_list(array($name => '1'))['ok'], $name . ' is no cell');
	}
}

// Paragraphs by the guide's names: p, after, delete, any case and spacing.
function test_ws_ai_wf_paragraph_list()
{
	$listed = ws_ai_wf_paragraph_list(array('p3' => 'New text', 'After 5' => 'Added', 'delete 7' => ''));

	pg_assert_true($listed['ok'], 'the paragraphs are read');
	pg_assert_same(array(
		array('p' => 3, 'text' => 'New text'),
		array('after' => 5, 'text' => 'Added'),
		array('p' => 7, 'delete' => true),
	), $listed['changes'], 'each as the edit\'s change');

	foreach (array('3', 'p', 'para 3', 'p-1', 'before 2') as $name) {
		pg_assert_true(!ws_ai_wf_paragraph_list(array($name => 'x'))['ok'], $name . ' names no paragraph');
	}
}

// A change of a message's file does one thing; a copy is never saved over.
function test_ws_ai_wf_message_move()
{
	pg_assert_same('cells', ws_ai_wf_message_move(array('cells' => array('B2' => '1'), 'version' => 'v'))['what']);
	pg_assert_same('paragraphs', ws_ai_wf_message_move(array('paragraphs' => array('p1' => 'x'), 'replace' => true))['what']);
	pg_assert_same('content', ws_ai_wf_message_move(array('content' => 'Hello', 'copy' => false))['what'], 'copy false is no move');
	pg_assert_same('copy', ws_ai_wf_message_move(array('copy' => true))['what']);

	pg_assert_same('', ws_ai_wf_message_move(array())['what'], 'nothing to do');
	pg_assert_same('', ws_ai_wf_message_move(array('cells' => array('B2' => '1'), 'content' => 'x'))['what'], 'two moves at once');
	pg_assert_same('', ws_ai_wf_message_move(array('copy' => true, 'replace' => true))['what'], 'a copy saved over the file');
}

// A new file comes from one place; a text file is named as one.
function test_ws_ai_wf_channel_source()
{
	pg_assert_same('file_id', ws_ai_wf_channel_source(array('channel_id' => 4, 'file_id' => 12))['from']);
	pg_assert_same('new', ws_ai_wf_channel_source(array('channel_id' => 4, 'new' => 'xlsx'))['from']);
	pg_assert_same('content', ws_ai_wf_channel_source(array('channel_id' => 4, 'name' => 'notes.md', 'content' => '# Notes'))['from']);

	pg_assert_same('', ws_ai_wf_channel_source(array('channel_id' => 4))['from'], 'no file');
	pg_assert_same('', ws_ai_wf_channel_source(array('channel_id' => 4, 'file_id' => 12, 'new' => 'docx'))['from'], 'two files');
	pg_assert_same('', ws_ai_wf_channel_source(array('channel_id' => 4, 'name' => 'tool.exe', 'content' => 'MZ'))['from'], 'a text written as a program');
	pg_assert_same('', ws_ai_wf_channel_source(array('channel_id' => 4, 'content' => 'x'))['from'], 'a text without a name');
}

// The name on the card is the name the message carries: the one given, for a
// file of the file manager and a new workbook too, or a refusal.
function test_ws_ai_wf_channel_name()
{
	pg_assert_same(array('name' => 'price-list.pdf', 'error' => ''), ws_ai_wf_channel_name('price-list.pdf', ''), 'its own name when none is given');
	pg_assert_same(array('name' => 'spring-prices.pdf', 'error' => ''), ws_ai_wf_channel_name('price-list.pdf', 'spring-prices.pdf'), 'the name given');
	pg_assert_same('Spring.PDF', ws_ai_wf_channel_name('price-list.pdf', 'Spring.PDF')['name'], 'the extension in any case');
	pg_assert_same('Budget 2027.xlsx', ws_ai_wf_channel_name(pg_office_new_name('xlsx'), 'Budget 2027.xlsx')['name'], 'a new workbook');

	foreach (array('spring-prices', 'spring-prices.docx', 'notes.pdf.txt') as $name) {
		$refused = ws_ai_wf_channel_name('price-list.pdf', $name);
		pg_assert_same('', $refused['name'], $name);
		pg_assert_contains('.pdf', $refused['error'], $name . ': the extension it needs');
	}

	foreach (array('2027/prices.pdf', '2027\\prices.pdf') as $name) {
		pg_assert_contains('/', ws_ai_wf_channel_name('price-list.pdf', $name)['error'], $name . ' would be posted as another name');
	}

	pg_assert_same('README', ws_ai_wf_channel_name('LICENSE', 'README')['name'], 'a file without an extension');

	$plan = pg_test_function_source('ws_ai_wf_channel_plan');
	pg_assert_contains('ws_ai_wf_channel_name(', $plan, 'asked when it is proposed and when it is applied');
	pg_assert_true(strpos($plan, 'ws_ai_wf_channel_name(') < strpos($plan, 'ws_ai_wf_post_check('), 'the name used is the one the upload check reads');
	pg_assert_contains('name is optional', ws_ai_wf_kinds()['channel_file']['guide'], 'the assistant is told');
}

// Both kinds post or change what the channel reads: asked one by one.
function test_ws_ai_wf_kinds_always_ask()
{
	$kinds = ws_talk_leave_kinds();

	pg_assert_same('asks', $kinds['channel_file'] ?? '', 'a file posted is asked');
	pg_assert_same('asks', $kinds['message_file'] ?? '', 'a file edited is asked');
	pg_assert_true(!ws_talk_leave_may('channel_file', 'create', array('content')), 'no leave posts a file');
	pg_assert_true(!ws_talk_leave_may('message_file', 'update', array('cells')), 'no leave edits a file');
}

// The kinds are defined as ws_change_types() takes them, and each field the
// guide names is one of them.
function test_ws_ai_wf_kinds_shape()
{
	$kinds = ws_ai_wf_kinds();

	pg_assert_same(array('channel_file', 'message_file'), array_keys($kinds));
	pg_assert_same(array('create'), $kinds['channel_file']['actions']);
	pg_assert_same(array('update'), $kinds['message_file']['actions']);
	pg_assert_same('ws_messages', $kinds['message_file']['table']);

	foreach (array('channel_id', 'file_id', 'new', 'name', 'content', 'text', 'parent_id') as $field) {
		pg_assert_true(isset($kinds['channel_file']['fields'][$field]), 'channel_file takes ' . $field);
	}

	foreach (array('version', 'cells', 'paragraphs', 'content', 'replace', 'copy') as $field) {
		pg_assert_true(isset($kinds['message_file']['fields'][$field]), 'message_file takes ' . $field);
	}

	pg_assert_same(array('cells' => array('B2' => '42')), array('cells' => ws_change_value($kinds['message_file']['fields']['cells'], array('B2' => '42'))), 'cells take an object');
	pg_assert_same(null, ws_change_value($kinds['channel_file']['fields']['new'], 'pptx'), 'only a workbook or a document is made');
}

// The hooks: the catalogue, the check, propose_change's permission, read_file.
function test_ws_ai_wf_wired()
{
	pg_assert_contains('ws_ai_wf_kinds()', pg_test_function_source('ws_ai_wk_kinds'), 'the kinds join the Workspace writes');
	pg_assert_contains('ws_ai_wf_check(', pg_test_function_source('ws_ai_wk_check'), 'their check is the module\'s');
	pg_assert_contains('ws_ai_wf_scope_refusal(', pg_test_function_source('ws_ai_propose_refusal'), 'propose_change asks the permission');
	pg_assert_contains('ws_ai_wf_read_extra(', pg_test_function_source('ws_ai_file_tool_run'), 'read_file gives the version and paragraph numbers');
	pg_assert_contains("'message_file'", pg_test_function_source('ws_ai_file_tool_run'), 'a file read whole may be changed');

	foreach (array('ws_change_write_channel_file', 'ws_change_write_message_file') as $writer) {
		pg_assert_contains('ws_ai_wf_', pg_test_function_source($writer), $writer . ' checks as the proposal did');
	}

	pg_assert_contains('ws_message_file_replace(', pg_test_function_source('ws_change_write_message_file'), 'a replace keeps the old file as its earlier version');
	pg_assert_contains('ws_file_office_edited(', pg_test_function_source('ws_ai_wf_office_bytes'), 'the edit is the preview window\'s saver on a copy');
	pg_assert_contains('ws_library_send_check(', pg_test_function_source('ws_ai_wf_channel_plan'), 'a file of the file manager is checked as From the file manager');
}

// A document read for an edit numbers its paragraphs; a workbook gives its
// version only; another file nothing.
function test_ws_ai_wf_read_extra()
{
	pg_assert_same(array(), ws_ai_wf_read_extra('', 'notes.txt', array()), 'a text file adds nothing');

	$path = tempnam(sys_get_temp_dir(), 'pg_wf_');
	file_put_contents($path, 'bytes');
	$extra = ws_ai_wf_read_extra($path, 'offer.docx', array('html' => '<h1 data-p="0">Offer</h1><p data-p="1">Dear customer,</p><ul><li data-p="2">One</li></ul>'));
	$sheet = ws_ai_wf_read_extra($path, 'sums.xlsx', array('sheets' => array()));
	@unlink($path);

	pg_assert_same("[p 0] # Offer\n[p 1] Dear customer,\n[p 2] - One", $extra['text'], 'the paragraphs by number');
	pg_assert_true($extra['version'] !== '', 'the version is given');
	pg_assert_same(null, $sheet['text'], 'a workbook keeps the reader\'s text');
	pg_assert_same($extra['version'], $sheet['version'], 'the version is the bytes\'');
}

// The lists the names give are the ones the Site API's mappers take: cells
// against a new workbook's sheets, paragraphs as the document save takes them.
function test_ws_ai_wf_lists_meet_the_mappers()
{
	pg_assert_true(ws_ai_wf_office_api(), 'the mappers load');

	$path = tempnam(sys_get_temp_dir(), 'pg_wf_') . '.xlsx';
	file_put_contents($path, pg_office_new_bytes('xlsx'));
	$zip = pg_office_open($path, $error);
	$sheets = $zip ? pg_office_xlsx_sheets($zip) : array();

	if ($zip) {
		$zip->close();
	}

	@unlink($path);

	$mapped = ws_api_office_cell_changes(ws_ai_wf_cell_list(array('B2' => '4'))['changes'], $sheets);
	pg_assert_true($mapped['ok'], 'a cell of the first sheet');
	pg_assert_same(0, $mapped['changes'][0]['sheet'], 'by its place in the workbook');
	pg_assert_true(!ws_api_office_cell_changes(ws_ai_wf_cell_list(array('Nowhere!B2' => '4'))['changes'], $sheets)['ok'], 'a sheet the workbook lacks');

	$paragraphs = ws_api_office_paragraph_changes(ws_ai_wf_paragraph_list(array('p0' => 'Hello', 'after 0' => 'World', 'delete 1' => ''))['changes']);
	pg_assert_true($paragraphs['ok'], 'the paragraph changes are the save\'s');
}

// A text file is written as the preview window writes it: in the encoding
// it came in, never emptied, its limit counted in the bytes written.
function test_ws_ai_wf_text_bytes()
{
	pg_assert_same("a;\xFE", ws_ai_wf_text_bytes("a;\u{015F}", 'windows-1254')['bytes'], 'a Turkish CSV keeps its encoding');
	pg_assert_same("\xEF\xBB\xBFa", ws_ai_wf_text_bytes('a', 'utf-8-bom')['bytes'], 'and its mark');
	pg_assert_same("a\nb", ws_ai_wf_text_bytes("a\r\nb", 'utf-8')['bytes'], 'one kind of line end');
	pg_assert_true(!ws_ai_wf_text_bytes(" \n", 'utf-8')['ok'], 'an empty text empties no file');
	pg_assert_true(!ws_ai_wf_text_bytes("\u{4E2D}", 'windows-1254')['ok'], 'a letter the encoding lacks is not lost unsaid');
	pg_assert_true(!ws_ai_wf_text_bytes(str_repeat('a', 300 * 1024), 'utf-16le')['ok'], 'two bytes a letter');
}

// A text saved over the file names the version it was read as; a copy
// posted beside it loses nothing.
function test_ws_ai_wf_text_version()
{
	pg_assert_same('', ws_ai_wf_text_version_refusal(true, 'abc', 'abc'), 'the version read');
	pg_assert_true(ws_ai_wf_text_version_refusal(true, 'abc', 'def') !== '', 'changed since');
	pg_assert_true(ws_ai_wf_text_version_refusal(true, '', 'def') !== '', 'no version named');
	pg_assert_true(ws_ai_wf_text_version_refusal(true, '', '') !== '', 'a file that cannot be read');
	pg_assert_same('', ws_ai_wf_text_version_refusal(false, '', 'def'), 'a copy');

	$plan = pg_test_function_source('ws_ai_wf_message_plan');
	pg_assert_contains('ws_ai_wf_text_bytes(', $plan, 'the plan writes it so');
	pg_assert_contains('ws_ai_wf_text_version_refusal(', $plan, 'and asks the version');
	pg_assert_contains('pg_office_version(', pg_test_function_source('ws_ai_file_tool_run'), 'read_file gives a text file\'s version');
}
