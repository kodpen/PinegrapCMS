<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The character set of the files that come in without an import form: a
 * supplier feed (a byte order mark, the feed's pick, valid UTF-8, the charset
 * of the answer's Content-Type, the guess), read the same in every part of a
 * pull, and the API routes that read a CSV file.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

function csv_set_feed_file($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgfeedset');
	file_put_contents($path, $bytes);

	return $path;
}

// The names of a feed's records, read $limit at a time after the file was
// turned into UTF-8; the error's code when it was refused.
function csv_set_feed_names($bytes, $format, $pick, $charset, &$read = null, $limit = 1)
{
	$path = csv_set_feed_file($bytes);
	$error = pg_supplier_feed_text_ready($path, $format, $pick, $charset, $read);
	$names = array();
	$cursor = array();

	while (($error === '') && ($cursor !== null)) {
		$part = pg_supplier_feed_read($path, $format, ($format === 'xml') ? 'list/item' : '', $cursor, $limit);
		$error = $part['error'];
		$cursor = $part['cursor'];

		foreach ($part['records'] as $record) {
			$names[] = end($record);
		}
	}

	unlink($path);

	return ($error !== '') ? $error : $names;
}

function test_csv_set_of_feeds_one_map_of_names()
{
	$names = array(
		'utf-8' => 'utf-8', 'UTF8' => 'utf-8', '"windows-1254"' => 'windows-1254', 'CP1250' => 'windows-1250', 'iso-8859-9' => 'windows-1254',
		'latin5' => 'windows-1254', 'latin1' => 'windows-1252', 'ISO-8859-1' => 'windows-1252', 'Shift_JIS' => 'sjis-win', 'windows-31j' => 'sjis-win',
		'euc-kr' => 'uhc', 'gb2312' => 'gb18030', 'big5' => 'cp950', 'tis-620' => 'cp874', 'windows-874' => 'cp874', 'x-klingon' => '', '' => '', 'iso-8859-2' => '',
	);

	foreach ($names as $name => $set) {
		pg_assert_same($set, strtolower(pg_text_set_by_name($name)), $name);
	}

	// Every set a person can pick is known by its own name too.
	foreach (array_column(pg_office_csv_sets(), 'encoding') as $set) {
		pg_assert_same($set, strtolower(pg_text_set_by_name($set)), $set);
	}

	pg_assert_same('Windows-1254', pg_text_declared_encoding('<?xml version="1.0" encoding="iso-8859-9"?><a>' . "\xFE" . '</a>'));
	pg_assert_same('', pg_text_declared_encoding('<?xml version="1.0" encoding="utf-8"?><a>' . "\xFE" . '</a>'), 'it is asked for a file that is not UTF-8');
}

function test_csv_set_of_feeds_what_a_content_type_says()
{
	$said = array(
		'text/csv; charset=windows-1254'            => 'windows-1254',
		'text/csv;header=present;CHARSET="cp1251"'  => 'windows-1251',
		"text/csv; charset='Shift_JIS' ; x=1"       => 'sjis-win',
		'text/csv'                                  => '',
		''                                          => '',
		'text/csv; charset=utf-8'                   => '',
		'text/csv; xcharset=windows-1254'           => '',
		'text/csv; charset=nothing-known'           => '',
		// What a server says when nobody told it the set.
		'text/plain; charset=ISO-8859-1'            => '',
		'text/plain; charset=latin1'                => '',
		'text/plain; charset=us-ascii'              => '',
		'text/plain; charset=windows-1252'          => 'windows-1252',
	);

	foreach ($said as $type => $set) {
		pg_assert_same($set, pg_supplier_feed_answer_set($type), $type);
	}
}

function test_csv_set_of_feeds_the_order()
{
	$text = "kod;ad\n1;Işık\n2;Şöğüç\n";
	$turkish = iconv('UTF-8', 'windows-1254', $text);
	$names = array('Işık', 'Şöğüç');

	pg_assert_same($names, csv_set_feed_names("\xEF\xBB\xBF" . $text, 'csv', 'windows-1253', 'windows-1251', $read), 'a mark first');
	pg_assert_same('mark', $read['source']);
	pg_assert_same($names, csv_set_feed_names("\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), 'csv', '', 'windows-1251', $read));
	pg_assert_same('mark', $read['source']);

	pg_assert_same($names, csv_set_feed_names($turkish, 'csv', 'windows-1254', 'windows-1251', $read), 'then the pick');
	pg_assert_same(pg_csv_read_state('windows-1254', 'pick'), $read);

	pg_assert_same($names, csv_set_feed_names($text, 'csv', '', 'windows-1251', $read), 'then valid UTF-8');
	pg_assert_same('utf-8', $read['source']);

	$russian = iconv('UTF-8', 'windows-1251', "code;name\n1;Лампа\n2;Стол\n");
	pg_assert_same(array('Лампа', 'Стол'), csv_set_feed_names($russian, 'csv', '', 'windows-1251', $read), 'then what the server says');
	pg_assert_same(pg_csv_read_state('windows-1251', 'answer'), $read);
	pg_assert_same(lang(array('string' => 'Read as {var:1}', 'vars' => 'Windows-1251')), pg_csv_read_text($read));

	pg_assert_same($names, csv_set_feed_names($turkish, 'csv', '', '', $read), 'then the guess');
	pg_assert_same('guess', $read['source']);

	$kana = mb_convert_encoding("code,name\n1,ソニー\n2,表示\n", 'SJIS-win', 'UTF-8');
	pg_assert_same(array('ソニー', '表示'), csv_set_feed_names($kana, 'csv', '', 'sjis-win', $read));
	pg_assert_same('answer', $read['source']);
}

function test_csv_set_of_feeds_a_wrong_content_type_refuses_nothing()
{
	$turkish = iconv('UTF-8', 'windows-1254', "kod;ad\n1;Işık\n2;Şöğüç\n");

	// 0x81 is no letter in Shift_JIS alone, and FE none at all.
	pg_assert_same(array('Işık', 'Şöğüç'), csv_set_feed_names($turkish, 'csv', '', 'sjis-win', $read));
	pg_assert_same('guess', $read['source']);
	pg_assert_same(array('ascii'), csv_set_feed_names("code\nascii\n", 'csv', '', 'sjis-win', $read));
	pg_assert_same('utf-8', $read['source']);
}

function test_csv_set_of_feeds_a_wrong_pick_is_refused_with_its_line()
{
	$turkish = iconv('UTF-8', 'windows-1254', "kod;ad\n1;a\n2;Işık\n");

	pg_assert_same('letters', csv_set_feed_names($turkish, 'csv', 'utf-8', 'windows-1254', $read));
	pg_assert_same(3, $read['line']);
	pg_assert_same(pg_csv_open_message('letters', $read), pg_supplier_feed_error_text('letters', $read));
	pg_assert_same('set', csv_set_feed_names($turkish, 'csv', 'klingon', '', $read));
	pg_assert_same(pg_csv_open_message('set'), pg_supplier_feed_error_text('set', $read));
}

function test_csv_set_of_feeds_the_file_stays_as_it_was_when_refused_or_utf8()
{
	foreach (array(array("kod;ad\n1;Işık\n", ''), array("kod;ad\n1;I\xFE\xFDk\n", 'utf-8')) as $case) {
		$path = csv_set_feed_file($case[0]);
		pg_supplier_feed_text_ready($path, 'csv', $case[1], '');
		pg_assert_same($case[0], file_get_contents($path));
		pg_assert_same(array(), glob($path . '.*'), 'no copy stays behind');
		unlink($path);
	}
}

function test_csv_set_of_feeds_every_part_reads_in_the_set_of_the_first()
{
	// The first parts are plain ASCII, and the bytes of the last ones alone
	// would be guessed in another page.
	$rows = "code;name\n";

	for ($i = 1; $i <= 1200; $i++) {
		$rows .= $i . ';' . (($i < 1000) ? 'Lamp ' : 'Лампа ') . $i . "\n";
	}

	$names = csv_set_feed_names(iconv('UTF-8', 'windows-1251', $rows), 'csv', '', 'windows-1251', $read, 500);
	pg_assert_same(1200, count($names));
	pg_assert_same(array('Lamp 1', 'Лампа 1200'), array($names[0], $names[1199]));
}

function test_csv_set_of_feeds_xml_and_json_that_name_no_set()
{
	$items = iconv('UTF-8', 'windows-1254', '<list><item><ad>Işık</ad></item><item><ad>Şöğüç</ad></item></list>');
	$names = array('Işık', 'Şöğüç');

	pg_assert_same($names, csv_set_feed_names($items, 'xml', '', 'windows-1254', $read), 'the server is the only one that says it');
	pg_assert_same('answer', $read['source']);
	pg_assert_same($names, csv_set_feed_names('<?xml version="1.0"?>' . $items, 'xml', '', 'windows-1254'));
	pg_assert_same($names, csv_set_feed_names('<?xml version="1.0" encoding="windows-1254"?>' . $items, 'xml', '', 'windows-1251'), 'its own word wins');
	pg_assert_same($names, csv_set_feed_names('<?xml version="1.0" encoding="windows-1254"?>' . $items, 'xml', 'utf-8', ''), 'a pick is for CSV');
	pg_assert_same('parse', csv_set_feed_names($items, 'xml', '', ''), 'nothing is guessed of an XML feed');
	pg_assert_same($names, csv_set_feed_names(iconv('UTF-8', 'windows-1254', '[{"ad":"Işık"},{"ad":"Şöğüç"}]'), 'json', '', 'windows-1254'));
}

function test_csv_set_of_feeds_the_pick_is_kept_with_the_fields()
{
	pg_assert_same('', pg_supplier_feed_mapping_decode(null)['encoding']);
	pg_assert_same('', pg_supplier_feed_mapping_decode('{"format":"csv","encoding":["x"]}')['encoding']);

	$mapping = pg_supplier_feed_mapping_decode(json_encode(array('format' => 'csv', 'encoding' => 'windows-1251', 'set' => pg_csv_read_state('windows-1251', 'pick'))));
	pg_assert_same('windows-1251', $mapping['encoding']);
	pg_assert_same($mapping, pg_supplier_feed_mapping_decode(json_encode($mapping)));
	pg_assert_same(lang(array('string' => 'Read as {var:1}', 'vars' => 'Windows-1251')), pg_csv_set_told($mapping['set']));
	pg_assert_same('', pg_csv_set_told(pg_supplier_feed_mapping_decode('{"format":"csv"}')['set']));
}

function test_csv_set_of_feeds_every_download_is_made_ready_before_it_is_read()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');
	$sync = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');

	pg_assert_same(3, preg_match_all('/= pg_supplier_feed_download\(/', $screen . $sync));
	pg_assert_same(3, preg_match_all('/= pg_supplier_feed_text_ready\(/', $screen . $sync));
	pg_assert_contains('pg_csv_set_field(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_supplier_feed.php'));
}

function test_csv_set_of_the_api_the_table_import_reads_in_the_pick()
{
	$path = csv_set_feed_file(iconv('UTF-8', 'windows-1251', "code,name\n1,Лампа\n"));
	$read = ws_wtable_import_file_table($path, 'a.csv', 10, 0, 'windows-1251');
	pg_assert_same('Лампа', $read['table'][1][1]);
	pg_assert_same('windows-1251', ws_api_file_set_read($read['set']));

	$read = ws_wtable_import_file_table($path, 'a.csv', 10, 0, 'utf-8');
	pg_assert_same(pg_csv_open_message('letters', pg_csv_read_state('utf-8', 'pick', 'letters', 2)), $read['error']);
	pg_assert_same('letters', $read['set']['error']);
	unlink($path);

	pg_assert_same(null, ws_api_file_set_read(null), 'a workbook has no set');
}

function test_csv_set_of_the_api_both_routes_take_and_tell_it()
{
	$sets = array_merge(array('utf-8'), array_column(pg_office_csv_sets(), 'encoding'));

	foreach (array('workspace.tables.import' => 'body', 'workspace.messages.file.office' => 'query') as $id => $in) {
		$routes = array_column(array_merge(ws_wtable_api_routes(), ws_office_file_api_routes()), null, 'id');
		$params = array_column($routes[$id]['params'], null, 'name');
		pg_assert_same($in, $params['encoding']['in'], $id);
		pg_assert_same('enum', $params['encoding']['type'], $id . ': another name answers 422 with the list');
		pg_assert_same($sets, $params['encoding']['values'], $id . ': the one list');
	}

	pg_assert_same('string?', ws_api_wtable_import_schema()['encoding']);
	pg_assert_same('string?', ws_api_office_file_schema()['encoding']);
}
