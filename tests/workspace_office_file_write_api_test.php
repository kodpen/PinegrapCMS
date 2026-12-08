<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Office files written in the external API and MCP
 * (includes/workspace/api_office_files.php): the routes' declarations, the
 * cell and paragraph changes laid into the shapes the preview window's save
 * takes, and both written into files the product's own writer makes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_new.php');

function test_ws_office_file_write_api_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	$expected = array(
		'workspace.messages.file.office.edit'    => array('/workspace/messages/{id}/file/office', 201, true),
		'workspace.messages.file.office.replace' => array('/workspace/messages/{id}/file/office/replace', 200, false),
		'workspace.messages.file.office.copy'    => array('/workspace/messages/{id}/file/office/copy', 201, true),
		'workspace.channels.office_files.create' => array('/workspace/channels/{id}/office-files', 201, true),
	);

	foreach ($expected as $id => $shape) {
		pg_assert_true(isset($routes[$id]), $id . ' is among the Workspace routes');

		if (!isset($routes[$id])) {
			continue;
		}

		pg_assert_same('POST', $routes[$id]['method'], $id . ': a write');
		pg_assert_same($shape[0], $routes[$id]['path'], $id . ': its path');
		pg_assert_same('workspace:write', $routes[$id]['scope'], $id . ': the write scope');
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ': rehearses');
		pg_assert_same($shape[1], (int) ($routes[$id]['status'] ?? 200), $id . ': its status');
		pg_assert_same($shape[2], pg_mcp_route_is_offered($routes[$id]), $id . ': offered as a tool or not');
		pg_assert_same('WorkspaceMessage', $routes[$id]['returns'], $id . ': answers with the message');
	}

	pg_assert_same(array('id', 'version', 'cells', 'paragraphs'), array_column(ws_api_office_edit_params(), 'name'), 'an edit\'s parameters');
	pg_assert_true(strpos(ws_office_write_test_source('ws_api_office_file_replace'), 'ws_api_own_words_only(') !== false, 'saving over the file is the person\'s own');
}

function test_ws_office_file_write_api_cell_changes()
{
	$sheets = array(array('name' => 'Gizli', 'hidden' => true), array('name' => 'Liste', 'hidden' => false));
	$mapped = ws_api_office_cell_changes(array(
		array('cell' => '$b$2', 'value' => 'Ürün'),
		array('sheet' => 'Gizli', 'cell' => 'C3', 'value' => 12.5),
		array('sheet' => 'Liste', 'cell' => 'A1'),
		array('sheet' => 'Liste', 'cell' => 'A2', 'value' => true),
	), $sheets);

	pg_assert_true($mapped['ok'], 'taken');
	pg_assert_same(array('sheet' => 1, 'name' => 'Liste', 'cell' => 'B2', 'value' => 'Ürün'), $mapped['changes'][0], 'no sheet: the first shown one, the reference cleaned');
	pg_assert_same(array('sheet' => 0, 'name' => 'Gizli', 'cell' => 'C3', 'value' => 12.5), $mapped['changes'][1], 'a hidden sheet by its name, a number as given');
	pg_assert_same('', $mapped['changes'][2]['value'], 'no value empties the cell');
	pg_assert_same('TRUE', $mapped['changes'][3]['value'], 'a boolean as the sheet writes it');

	$refused = ws_api_office_cell_changes(array(array('cell' => 'A1'), array('sheet' => 'Yok', 'cell' => 'A1')), $sheets);
	pg_assert_same(array(false, 1), array($refused['ok'], $refused['at']), 'a sheet of no such name, named by its place');

	foreach (array('A1', array('value' => 'x'), array('cell' => 3), array('cell' => 'A1', 'value' => array('x')), array('cell' => 'A1', 'sheet' => 1)) as $bad) {
		pg_assert_false(ws_api_office_cell_changes(array($bad), $sheets)['ok'], 'refused: ' . json_encode($bad));
	}
}

// A cell no editor writes (not A1 notation, past its columns) is refused
// by its place in the list: the saver's own refusal of it reads as a
// server error.
function test_ws_office_file_write_api_cell_out_of_reach()
{
	$sheets = array(array('name' => 'Liste', 'hidden' => false));

	foreach (array('ZZZZ1', 'A0', '', 'A1:B2', 'B', '7', 'HA1', 'XFD1') as $bad) {
		$refused = ws_api_office_cell_changes(array(array('cell' => 'A1', 'value' => 'ok'), array('cell' => $bad, 'value' => 'x')), $sheets);
		pg_assert_same(array(false, 1), array($refused['ok'], $refused['at']), 'refused at its place: ' . $bad);
	}

	$last = ws_api_office_column(PG_OFFICE_MAX_COLUMNS - 1) . '1048576';
	pg_assert_true(ws_api_office_cell_changes(array(array('cell' => $last, 'value' => 'x')), $sheets)['ok'], 'the last column and row the editor writes: ' . $last);
}

function test_ws_office_file_write_api_paragraph_changes()
{
	$mapped = ws_api_office_paragraph_changes(array(
		array('p' => 0, 'text' => 'Başlık', 'kind' => 'heading1'),
		array('p' => 3, 'delete' => true),
		array('after' => 0, 'text' => 'Yeni', 'align' => 'center'),
	));

	pg_assert_true($mapped['ok'], 'taken');
	pg_assert_same(array('p' => 0, 'text' => 'Başlık', 'kind' => 'heading1'), $mapped['changes'][0], 'a change as given');
	pg_assert_same(3, count($mapped['changes']), 'all of them, in order');

	foreach (array(
		array('text' => 'x'),
		array('p' => '0', 'text' => 'x'),
		array('p' => -1, 'text' => 'x'),
		array('p' => 0, 'after' => 1, 'text' => 'x'),
		array('after' => 0, 'picture' => array('data' => 'AAAA')),
		array('p' => 0, 'format' => array()),
		'x',
	) as $bad) {
		$refused = ws_api_office_paragraph_changes(array(array('p' => 1, 'text' => 'ok'), $bad));
		pg_assert_same(array(false, 1), array($refused['ok'], $refused['at']), 'refused at its place: ' . json_encode($bad));
	}
}

// A paragraph change the saver would misread or refuse as a server error
// is refused by its place in the list: a change naming p with nothing to
// do (the saver empties the paragraph), a delete that is not true or false
// (a string "false" deleted it), a delete beside after (an empty paragraph
// was added), a kind or an alignment the editor does not offer, text that
// is not text.
function test_ws_office_file_write_api_paragraph_change_meaning()
{
	foreach (array(
		array('p' => 0),
		array('p' => 0, 'delete' => false),
		array('p' => 0, 'delete' => 'false'),
		array('p' => 0, 'delete' => 1),
		array('after' => 0, 'delete' => true),
		array('p' => 0, 'kind' => 'heading9'),
		array('p' => 0, 'kind' => array('bullet')),
		array('p' => 0, 'align' => 'middle'),
		array('p' => 0, 'text' => 5),
		array('p' => 0, 'text' => array('x')),
	) as $bad) {
		$refused = ws_api_office_paragraph_changes(array(array('p' => 1, 'text' => 'ok'), $bad));
		pg_assert_same(array(false, 1), array($refused['ok'], $refused['at']), 'refused at its place: ' . json_encode($bad));
	}

	foreach (array(
		array('p' => 0, 'text' => ''),
		array('p' => 0, 'delete' => true),
		array('p' => 0, 'kind' => 'bullet'),
		array('p' => 0, 'align' => 'justify'),
		array('p' => 0, 'text' => 'x', 'delete' => false),
		array('after' => 0),
		array('after' => 0, 'kind' => 'number'),
	) as $good) {
		pg_assert_true(ws_api_office_paragraph_changes(array($good))['ok'], 'taken: ' . json_encode($good));
	}
}

// A new workbook and a new document, changed through the mapped changes and
// the preview window's own savers, read back.
function test_ws_office_file_write_api_written()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the writers are not run');
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_ws_office_write_');
	file_put_contents($path, pg_office_new_bytes('xlsx'));
	$zip = pg_office_open($path, $error);
	$sheets = pg_office_xlsx_sheets($zip);
	$zip->close();
	$mapped = ws_api_office_cell_changes(array(array('cell' => 'A1', 'value' => 'Ürün'), array('cell' => 'B2', 'value' => '=1+2')), $sheets);
	$saved = pg_office_xlsx_save($path, $mapped['changes'], pg_office_version($path), sys_get_temp_dir());

	pg_assert_true($saved['ok'], 'cells saved: ' . json_encode($saved));

	$read = pg_office_xlsx_read($path);
	$cells = ws_api_office_cells($read['sheets'][0]['rows'], ws_api_office_range('A1:B2'), 10, $cut);

	pg_assert_same(array('A1', 'B2'), array_column($cells, 'ref'), 'the two cells read back');
	pg_assert_same('Ürün', $cells[0]['value'], 'the text typed');

	$stale = pg_office_xlsx_save($path, $mapped['changes'], 'eski', sys_get_temp_dir());
	pg_assert_false($stale['ok'], 'a version not the file\'s is refused');
	@unlink($path);

	$path = tempnam(sys_get_temp_dir(), 'pg_ws_office_write_');
	file_put_contents($path, pg_office_new_bytes('docx'));
	$mapped = ws_api_office_paragraph_changes(array(array('p' => 0, 'text' => 'Merhaba'), array('after' => 0, 'text' => 'İkinci')));
	$saved = pg_office_docx_save($path, $mapped['changes'], pg_office_version($path), sys_get_temp_dir());

	pg_assert_true($saved['ok'], 'paragraphs saved: ' . json_encode($saved));

	$read = pg_office_read($path, 'yeni.docx', true);
	pg_assert_same(array('Merhaba', 'İkinci'), array_column(ws_api_office_paragraphs($read['html']), 'text'), 'the paragraph changed and the one added');
	@unlink($path);
}

/**
 * A function's source, for the gate it calls.
 *
 * @param string $name
 * @return string
 */
function ws_office_write_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}
