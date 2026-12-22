<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the pure parts of the list_table_export action ("Export this view
 * to Excel" on a server list, includes/panel/lists.php): the request read
 * from the hidden form, the selection joined to the list's own condition,
 * the row limit, the walk of the batches, the button and the action's row;
 * and the ticket of a list printed whole (list_table_export_ticket), the
 * rows its screen keeps, and the browser's part of it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

// A server list on the driver: pages with a name and a status.
function list_view_export_action_test_source(array $spec = array())
{
	return pg_list_table_source($spec + array(
		'list' => 'view_pages',
		'columns' => array(
			'name' => array('heading' => 'Name', 'sort' => 'page_name'),
			'status' => array('heading' => 'Status', 'sort' => 'page_status'),
		),
		'from' => 'page',
		'where' => 'page_folder IN (?)',
		'params' => array(4),
		'id' => 'page_id',
		'created' => 'page_timestamp',
	));
}

function test_list_view_export_request_from_the_form()
{
	$asked = pg_list_view_export_request(array(
		'list' => 'view_pages',
		'params' => '{"folder":"7"}',
		'sort' => 'name:asc',
		'search' => 'blue',
		'columns' => '["status","name"]',
		'selection' => '',
		'title' => "  All   Pages\n",
	), 1000);

	pg_assert_same('view_pages', $asked['list']);
	pg_assert_same(array('folder' => '7'), $asked['params'], 'the parameters decoded from the form');
	pg_assert_same(array('status', 'name'), $asked['columns'], 'the shown columns decoded');
	pg_assert_same('blue', $asked['search']);
	pg_assert_same('name:asc', $asked['sort']);
	pg_assert_same(null, $asked['selection'], 'no selection: the whole view');
	pg_assert_same('All Pages', $asked['title'], 'the title as plain text');

	$body = pg_list_view_export_request(array('list' => 'view_pages', 'params' => array('folder' => '7'), 'columns' => array('name')), 1000);

	pg_assert_same(array('folder' => '7'), $body['params'], 'a JSON body sends the values themselves');
	pg_assert_same(array('name'), $body['columns']);
	pg_assert_same('name,status', pg_list_view_export_request(array('list' => 'view_pages', 'columns' => 'name,status'), 1000)['columns'], 'a comma list kept for the columns');
}

function test_list_view_export_request_refused()
{
	pg_assert_same(null, pg_list_view_export_request(array(), 1000), 'no list');
	pg_assert_same(null, pg_list_view_export_request(array('list' => array('x')), 1000), 'a list that is no name');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'params' => '"x"'), 1000), 'parameters that are no object');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'selection' => '{"nothing":1}'), 1000), 'a selection that cannot be read is no whole view');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'selection' => 'not json'), 1000), 'a selection that is no JSON');
}

function test_list_view_export_request_selection()
{
	$ids = pg_list_view_export_request(array('list' => 'view_pages', 'params' => '{"folder":"7"}', 'search' => 'blue', 'selection' => '{"ids":["3","9"]}'), 1000);

	pg_assert_same(array('mode' => 'ids', 'ids' => array(3, 9)), $ids['selection'], 'rows picked one by one');
	pg_assert_same(array('folder' => '7'), $ids['params'], 'the list parameters kept');

	$all = pg_list_view_export_request(array(
		'list' => 'view_pages',
		'params' => '{"folder":"7"}',
		'search' => 'red',
		'selection' => '{"condition":{"search":"blue","params":{"folder":"2"}},"except":[5],"as_of":2000}',
	), 1000);

	pg_assert_same('condition', $all['selection']['mode']);
	pg_assert_same(array('folder' => '2'), $all['params'], 'a whole-list selection brings its parameters');
	pg_assert_same('blue', $all['search'], 'and its search');
	pg_assert_same(1000, $all['selection']['as_of'], 'its moment held to now');
}

function test_list_view_export_scope_joins_the_selection()
{
	$source = list_view_export_action_test_source();

	$none = pg_list_view_export_scope($source, null, 'blue shirt');
	pg_assert_same($source, $none['source'], 'no selection: the list as it is');
	pg_assert_same(array('blue', 'shirt'), $none['terms'], 'and the search words');

	$ids = pg_list_view_export_scope($source, array('mode' => 'ids', 'ids' => array(3, 9)), 'blue');
	pg_assert_same('(page_folder IN (?)) AND page_id IN (?, ?)', $ids['source']['where'], 'the rights first, then the ids');
	pg_assert_same(array(4, 3, 9), $ids['source']['params'], 'their values in that order');
	pg_assert_same(array(), $ids['terms'], 'picked rows are those rows, whatever the search');

	$nothing = pg_list_view_export_scope($source, array('mode' => 'ids', 'ids' => array()), '');
	pg_assert_same('(page_folder IN (?)) AND (1 = 0)', $nothing['source']['where'], 'an empty pick is no row, never the whole list');

	$all = pg_list_view_export_scope($source, array('mode' => 'condition', 'search' => '', 'params' => array(), 'except' => array(5), 'as_of' => 1000), '');
	pg_assert_same('(page_folder IN (?)) AND page_id NOT IN (?) AND (page_timestamp <= ?)', $all['source']['where'], 'the whole list less its exceptions, up to its moment');
	pg_assert_same(array(4, 5, 1000), $all['source']['params']);
}

function test_list_view_export_row_limit()
{
	pg_assert_same(100000, pg_list_view_export_max_rows());
	pg_assert_same(1000, pg_list_view_export_batch(), 'the walk reads 1,000 rows a batch');
	pg_assert_same(100, pg_list_table_batch(), 'the screen keeps its batch of 100');
	pg_assert_same(null, pg_list_view_export_too_many(100000, 100000), 'the limit itself fits');
	pg_assert_same(null, pg_list_view_export_too_many(0, 100000), 'an empty view fits');

	$refusal = pg_list_view_export_too_many(100001, 100000);

	pg_assert_true(is_string($refusal) && ($refusal !== ''), 'one row more is refused');
	pg_assert_contains('100,001', $refusal, 'the refusal names the count');
	pg_assert_contains('100,000', $refusal, 'and the limit');
}

function test_list_view_export_walk_of_one_batch()
{
	$source = list_view_export_action_test_source();
	$first = array('rows' => array(array('id' => 1), array('id' => 2)), 'next' => null, 'total' => 2);
	$read = 0;
	$ids = array();

	foreach (pg_list_view_export_rows($source, array(), $first, 1000, 10, $read) as $row) {
		$ids[] = $row['id'];
	}

	pg_assert_same(array(1, 2), $ids, 'the first batch handed out in its order');
	pg_assert_same(2, $read, 'the rows read counted');

	$thrown = false;

	try {
		foreach (pg_list_view_export_rows($source, array(), $first, 1000, 1, $read) as $row) {
			// Read until the limit stops it.
		}
	} catch (RuntimeException $e) {
		$thrown = true;
	}

	pg_assert_true($thrown, 'more rows than the limit stop the walk, never a short file');
}

function test_list_view_export_button_on_named_lists()
{
	$page = array('rows' => array(), 'next' => null, 'total' => 0);
	$server = pg_list_table_html(list_view_export_action_test_source(), $page, 'Pages');
	$browser = pg_list_table_html(list_view_export_action_test_source(array('all' => true)), $page, 'Pages');
	$unknown = pg_list_table_html(list_view_export_action_test_source(array('list' => 'nowhere')), $page, 'Pages');

	pg_assert_same(class_exists('ZipArchive'), strpos($server, 'pg-list-table-export') !== false, 'a server list has the button where PHP writes workbooks');
	pg_assert_same(class_exists('ZipArchive'), strpos($browser, 'pg-list-table-export') !== false, 'a named list printed whole has it too (its screen writes the file)');
	pg_assert_false(strpos($unknown, 'pg-list-table-export') !== false, 'a list the action does not know has none');

	if (class_exists('ZipArchive')) {
		pg_assert_true(strpos($server, 'pg-list-table-export') < strpos($server, 'pg-list-table-columns'), 'before the columns menu');
		pg_assert_contains('bi-file-earmark-excel', $server);
	}
}

function test_list_view_export_action_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	$entry = pg_panel_action('list_table_export');

	pg_assert_true(is_array($entry), 'the action is listed');
	pg_assert_same('lists.php', $entry['file']);
	pg_assert_same('pg_panel_list_table_export', $entry['handler']);
	pg_assert_false($entry['exempt'], 'behind the general gate');
	pg_assert_true(!empty($entry['any_role']), 'every signed-in role; the list decides');
	pg_assert_true($entry['token'], 'the form token checked');
	pg_assert_false($entry['write'], 'it changes nothing');
}

function test_list_view_export_ticket_request()
{
	$asked = pg_list_view_export_ticket_request(array(
		'list' => 'view_countries',
		'columns' => '["name","code","<b>","name"]',
		'ids' => '["12", 7, "12", "backup-2026.zip"]',
		'title' => " All Countries ",
	));

	pg_assert_same('view_countries', $asked['list']);
	pg_assert_same(array('name', 'code', 'name'), $asked['columns'], 'keys of a key form; the list\'s own columns are chosen when the file is written');
	pg_assert_same(array('12', '7', 'backup-2026.zip'), $asked['ids'], 'ids as text, in their order, once each');
	pg_assert_same('All Countries', $asked['title']);

	pg_assert_same(null, pg_list_view_export_ticket_request(array('list' => 'View Countries', 'ids' => array())), 'a list name of another form is refused');
	pg_assert_same(null, pg_list_view_export_ticket_request(array('list' => 'view_countries')), 'no ids: refused');
	pg_assert_same(null, pg_list_view_export_ticket_request(array('list' => 'view_countries', 'ids' => array(array(1)))), 'an id that is no text is refused');
	pg_assert_same(array(), pg_list_view_export_ticket_request(array('list' => 'view_countries', 'ids' => array()))['ids'], 'an empty list reads (the action refuses it)');
}

function test_list_view_export_ticket_limit()
{
	pg_assert_same(20000, pg_list_view_export_max_ids());
	pg_assert_same(null, pg_list_view_export_too_many(20000, pg_list_view_export_max_ids()));
	pg_assert_contains('20,001', (string) pg_list_view_export_too_many(20001, pg_list_view_export_max_ids()));
}

function test_list_view_export_ticket_valid_once_for_its_list()
{
	$asked = pg_list_view_export_ticket_request(array('list' => 'view_countries', 'ids' => array('3', '1')));
	$kept = pg_list_view_export_ticket_make($asked, 'abc123', 1000);

	pg_assert_same(1120, $kept['expires'], 'valid two minutes');
	pg_assert_true(pg_list_view_export_ticket_valid($kept, 'abc123', 'view_countries', 1120), 'the session\'s ticket for its list');
	pg_assert_false(pg_list_view_export_ticket_valid($kept, 'abc124', 'view_countries', 1000), 'another ticket is ignored');
	pg_assert_false(pg_list_view_export_ticket_valid($kept, 'abc123', 'view_states', 1000), 'another list on the page is left alone');
	pg_assert_false(pg_list_view_export_ticket_valid($kept, 'abc123', 'view_countries', 1121), 'an old ticket is ignored');
	pg_assert_false(pg_list_view_export_ticket_valid(null, 'abc123', 'view_countries', 1000), 'no ticket in the session');
	pg_assert_false(pg_list_view_export_ticket_valid($kept, array('abc123'), 'view_countries', 1000), 'an address value that is no text');
}

function test_list_view_export_rows_by_ids_keep_the_shown_order()
{
	$rows = array(
		array('id' => 1, 'cells' => array('name' => array('html' => 'Austria'))),
		array('id' => 2, 'cells' => array('name' => array('html' => 'Belgium'))),
		array('id' => 3, 'cells' => array('name' => array('html' => 'Chile'))),
	);
	$kept = pg_list_view_export_rows_by_ids($rows, array('3', '1', '9'));

	pg_assert_same(array(3, 1), array_column($kept, 'id'), 'the browser\'s order; an id no longer printed is left out');
}

function test_list_view_export_printed_list_writes_its_ticket_rows()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$list = pg_list_table_printed(array(
		'list' => 'view_countries',
		'columns' => array(
			'name' => array('heading' => 'Country'),
			'code' => array('heading' => 'Code'),
			'actions' => array('heading' => '', 'kind' => 'actions'),
		),
		'rows' => array(
			array('id' => 1, 'cells' => array('name' => array('html' => 'Austria'), 'code' => array('html' => '<code>AT</code>'))),
			array('id' => 2, 'cells' => array('name' => array('html' => 'Belgium'), 'code' => array('html' => 'BE'))),
		),
	));

	pg_assert_true(pg_list_table_exports($list['source']), 'a named list printed whole exports');

	$columns = pg_list_view_export_columns($list['source']['columns'], array('code', 'name', 'actions'));
	$rows = pg_list_view_export_rows_by_ids($list['page']['rows'], array('2', '1'));
	$path = tempnam(sys_get_temp_dir(), 'pgvx');
	$written = pg_list_view_export_write($list['source'], $columns, function () use ($rows) {
		return $rows;
	}, $path, 'Countries');
	$zip = new ZipArchive();
	$zip->open($path);
	$sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
	$zip->close();
	@unlink($path);

	pg_assert_same(2, $written);
	pg_assert_true(strpos($sheet, 'Code') < strpos($sheet, 'Country'), 'the shown column order');
	pg_assert_true(strpos($sheet, 'BE') < strpos($sheet, 'AT'), 'the shown row order');
	pg_assert_false(strpos($sheet, '<code>') !== false, 'cell text, not HTML');
}

function test_list_view_export_ticket_action_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	$entry = pg_panel_action('list_table_export_ticket');

	pg_assert_true(is_array($entry), 'the action is listed');
	pg_assert_same('pg_panel_list_table_export_ticket', $entry['handler']);
	pg_assert_true(!empty($entry['any_role']) && $entry['token'] && !$entry['exempt'], 'every signed-in role behind the gate, with the token; the screen decides');
}

function test_list_view_export_printed_hook_in_the_driver()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
	$start = strpos($code, 'function pg_list_table_printed(array $spec)');
	$body = substr($code, $start, strpos($code, "\n}\n", $start) - $start);

	pg_assert_contains("\$_GET['pg_list_view_export']", $body, 'the second GET is heard where the list is built');
	pg_assert_contains('pg_list_view_export_printed($source, $rows)', $body);
}

function test_list_view_export_printed_browser_part()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvx');
	file_put_contents($file, "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js') . <<<'JS'

var T = window.PGListTable, out = {};
out.address = T.exportAddress('https://example.test/panel/view_countries.php?filter=eu#top', 'ab12');
function row(id, hidden) { return { hidden: hidden, getAttribute: function () { return id; } }; }
var d = Object.create(T.Driver.prototype);
d.browser = true;
d.total = 4;
d.tbody = { rows: [row('4', false), row('2', true), row('9', false), row('1', false)] };
d.selection = new T.Selection();
out.shown = d.exportIds();
out.empty = d.exportEmpty(0);
d.selection.toggle('1'); d.selection.toggle('2');
out.picked = d.exportIds();
d.tbody = { rows: [row('4', true)] };
d.selection.clear();
out.none = d.exportEmpty(0);
console.log(JSON.stringify(out));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $out), true);

	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 8)));
	pg_assert_same('https://example.test/panel/view_countries.php?filter=eu&pg_list_view_export=ab12', $result['address'], 'the address it is on, with the ticket');
	pg_assert_same(array('4', '9', '1'), $result['shown'], 'none selected: the rows the search shows, in their order');
	pg_assert_same(array('2', '1'), $result['picked'], 'the selected rows in the shown order, one the search hid included');
	pg_assert_false($result['empty']);
	pg_assert_true($result['none'], 'no row shown or picked: nothing to export');
}

// A load of the export's frame with no download cookie: its first blank
// document waits; an answer with no body (a fatal error), an HTML page or the
// browser's own error page is a failure, so the button never stays busy.
function test_list_view_export_frame_answer()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvx');
	file_put_contents($file, "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js') . <<<'JS'

var T = window.PGListTable, out = {};
function frame(href, text) { return { contentWindow: { location: { href: href } }, contentDocument: { body: { textContent: text } } }; }
out.blank = T.exportFrameAnswer(frame('about:blank', ''));
out.empty = T.exportFrameAnswer(frame('https://example.test/panel/api.php', ''));
out.html = T.exportFrameAnswer(frame('https://example.test/panel/api.php', 'Fatal error: Allowed memory size exhausted'));
out.refused = T.exportFrameAnswer(frame('https://example.test/panel/api.php', '{"status":"error","message":"Too many rows"}'));
out.foreign = T.exportFrameAnswer({ get contentWindow() { throw new Error('Blocked a frame'); } });
console.log(JSON.stringify(out));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $out), true);

	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(null, $result['blank'], 'the frame\'s first blank document: keep waiting');
	pg_assert_same('', $result['empty'], 'an answer with no body is a failure');
	pg_assert_same('', $result['html'], 'an HTML error page is a failure without a message of its own');
	pg_assert_same('Too many rows', $result['refused'], 'a JSON refusal gives its message');
	pg_assert_same('', $result['foreign'], 'the browser\'s own error page is a failure');

	$texts = pg_list_table_texts();
	pg_assert_same('The Excel file could not be written.', $texts['exportFailed'] ?? null, 'a failed export says so, not that the list could not be loaded');
	pg_assert_contains('self.texts.exportFailed', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js'));
}
