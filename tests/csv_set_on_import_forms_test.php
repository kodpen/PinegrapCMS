<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Character set" choice of the import forms (pg_csv_set_field()): every
 * importer that opens an uploaded file with pg_csv_open() passes the pick on
 * and says what it read, a refused pick is told before a row is read, and a
 * workbook takes no pick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_dates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_file.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_html.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

// Which file opens an upload, the screen with its form and the file that
// shows what was read.
function csv_set_on_import_forms_doors()
{
	return array(
		'import_contacts.php'                 => array('import_contacts.php', 'includes/fn/list_import_run_screen.php'),
		'import_users.php'                    => array('import_users.php', 'includes/fn/list_import_run_screen.php'),
		'import_products.php'                 => array('import_products.php', 'includes/fn/list_import_run_screen.php'),
		'import_submitted_forms.php'          => array('import_submitted_forms.php', 'includes/fn/list_import_run_screen.php'),
		'import_key_codes.php'                => array('import_key_codes.php', 'includes/fn/list_import_run_screen.php'),
		'import_email_campaign_profiles.php'  => array('import_email_campaign_profiles.php', 'import_email_campaign_profiles.php'),
		'includes/fn/shipping_import.php'     => array('import_shipments.php', 'includes/fn/shipping_import.php'),
		'includes/fn/order_payments_file.php' => array('import_payments.php', 'import_payments.php'),
		'includes/fn/record_import.php'       => array('import_submitted_forms.php', 'includes/fn/record_import_screen.php'),
		// The questions a form asks about the chosen file before the import.
		'includes/fn/import_dates.php'        => array('import_key_codes.php', 'includes/fn/import_dates.php'),
		'includes/fn/contact_import.php'      => array('import_products.php', 'import_products_f.php'),
		'includes/fn/supplier_feed.php'       => array('edit_supplier_feed.php', 'edit_supplier_feed.php'),
	);
}

// The files that open a CSV and have no form, with the reason.
function csv_set_on_import_forms_left_out()
{
	return array(
		'includes/workspace/api_office_files.php' => 'an API route with an encoding parameter (csv_set_of_feeds_and_api_test.php)',
	);
}

// The importers that hold a file's bytes: which file turns them into UTF-8,
// the screen with its form and the file that shows what was read.
function csv_set_on_import_forms_byte_doors()
{
	return array(
		'includes/erp/import.php'              => array('erp_accounts_import.php', 'erp_accounts_import.php'),
		'includes/erp/bank_import.php'         => array('erp_bank_statements.php', 'erp_bank_statements.php'),
		'includes/fn/short_link_redirects.php' => array('import_short_links.php', 'import_short_links.php'),
		'includes/translate/jobs.php'          => array('translations.php', 'translations_action.php'),
		'includes/workspace/notes_io.php'      => array('includes/workspace/screen.php', 'includes/workspace/notes_import.php'),
	);
}

// The files that read bytes in a found set and are no import form.
function csv_set_on_import_forms_byte_left_out()
{
	return array(
		'includes/fn/core.php'                 => 'the shared readers themselves',
		'includes/fn/unspaced_text.php'        => 'the character sets themselves',
		'includes/fn/office.php'               => 'the preview, with a Character set choice of its own',
		'includes/fn/mail_parse.php'           => 'a received message',
		'includes/workspace/wtable_import.php' => 'a data table, whose form has the choice (..._a_data_table_passes_it_too())',
		'includes/workspace/file_edits.php'    => 'the text window saves a file in the set it was read in',
	);
}

// The product's own PHP files that call $function, each with the number of
// arguments of its calls.
function csv_set_on_import_forms_calls($function)
{
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);
	$calls = array();
	$folders = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), function ($file) {
		return !$file->isDir() || !in_array($file->getFilename(), array('assets', 'data', 'local', 'dompdf', 'node_modules'), true);
	});

	foreach (new RecursiveIteratorIterator($folders) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (strpos($source, $function . '(') === false) {
			continue;
		}

		$tokens = array_values(array_filter(token_get_all($source), function ($token) {
			return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
		}));

		foreach ($tokens as $i => $token) {
			if (!is_array($token) || ($token[1] !== $function) || (($tokens[$i + 1] ?? '') !== '(') || (is_array($tokens[$i - 1]) && ($tokens[$i - 1][0] === T_FUNCTION))) {
				continue;
			}

			$arguments = 1;

			for ($at = $i + 2, $depth = 1; $depth > 0; $at++) {
				$sign = is_array($tokens[$at]) ? '' : $tokens[$at];
				$depth += in_array($sign, array('(', '['), true) ? 1 : (in_array($sign, array(')', ']'), true) ? -1 : 0);
				$arguments += (($sign === ',') && ($depth === 1)) ? 1 : 0;
			}

			$calls[substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1)][] = $arguments;
		}
	}

	return $calls;
}

function csv_set_on_import_forms_file($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsvform');
	file_put_contents($path, $bytes);

	return $path;
}

function test_csv_set_on_import_forms_every_door_passes_the_pick_and_says_what_it_read()
{
	$doors = csv_set_on_import_forms_doors();
	$left_out = csv_set_on_import_forms_left_out();
	$calls = csv_set_on_import_forms_calls('pg_csv_open');

	pg_assert_same(array(), array_values(array_diff(array_keys($calls), array_keys($doors), array_keys($left_out))), 'a file that opens an upload has a "Character set" choice, or stands among the left out with its reason');
	pg_assert_same(array(), array_values(array_diff(array_merge(array_keys($doors), array_keys($left_out)), array_keys($calls))), 'a file named here opens no upload any more');

	foreach ($doors as $file => $where) {
		pg_assert_same(array_fill(0, count($calls[$file]), 4), $calls[$file], $file . ': the pick and what was read go through pg_csv_open()');
		pg_assert_contains('pg_csv_set_field(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $where[0]), $where[0] . ': the form has the choice');
		pg_assert_same(1, preg_match('/pg_csv_(read_text|set_told)\(/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $where[1])), $where[1] . ': says what the file was read as');
	}
}

function test_csv_set_on_import_forms_every_reader_of_bytes_has_the_choice()
{
	$doors = csv_set_on_import_forms_byte_doors();
	$left_out = csv_set_on_import_forms_byte_left_out();
	$files = array();

	foreach (array('pg_csv_bytes_utf8', 'pg_csv_utf8_handle', 'pg_text_file_encoding', 'pg_text_handle_encoding') as $function) {
		$files += csv_set_on_import_forms_calls($function);
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($files), array_keys($doors), array_keys($left_out))), 'an importer that finds the set of a file has the choice, or stands among the left out with its reason');

	$readers = csv_set_on_import_forms_calls('pg_csv_bytes_utf8') + csv_set_on_import_forms_calls('pg_csv_utf8_handle');

	foreach ($doors as $file => $where) {
		pg_assert_same(array(3), $readers[$file] ?? null, $file . ': the pick and what was read go through the shared reader');
		pg_assert_contains('pg_csv_set_field(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $where[0]), $where[0] . ': the form has the choice');
		pg_assert_contains('pg_csv_read_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $where[1]), $where[1] . ': says what the file was read as');
	}
}

function test_csv_set_on_import_forms_bytes_are_read_in_the_order_of_the_reader()
{
	$text = "ad;şehir\nIşık;Muğla\n";
	$bytes = iconv('UTF-8', 'windows-1254', $text);
	$greek = iconv('UTF-8', 'windows-1253', "Ελλάδα\n");
	$kana = mb_convert_encoding("ヤマト運輸ソ\n", 'SJIS-win', 'UTF-8');

	pg_assert_same($text, pg_csv_bytes_utf8("\xEF\xBB\xBF" . $text, 'windows-1253', $read));
	pg_assert_same(pg_csv_read_state('utf-8', 'mark'), $read);
	pg_assert_same($text, pg_csv_bytes_utf8("\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), 'windows-1253', $read));
	pg_assert_same(pg_csv_read_state('utf-16le', 'mark'), $read);
	pg_assert_same($text, pg_csv_bytes_utf8($bytes, 'Windows-1254', $read));
	pg_assert_same(pg_csv_read_state('windows-1254', 'pick'), $read);
	pg_assert_same("Ελλάδα\n", pg_csv_bytes_utf8($greek, 'windows-1253'));
	pg_assert_same("ヤマト運輸ソ\n", pg_csv_bytes_utf8($kana, 'sjis-win'));
	pg_assert_same("Ã©", pg_csv_bytes_utf8('é', 'windows-1252'), 'the pick wins over valid UTF-8');
	pg_assert_same($text, pg_csv_bytes_utf8($text, '', $read));
	pg_assert_same(pg_csv_read_state('utf-8', 'utf-8'), $read);
	pg_csv_bytes_utf8($bytes, '', $read);
	pg_assert_same('guess', $read['source']);

	pg_assert_same(null, pg_csv_bytes_utf8("a\r\nb\r\n" . $bytes, 'utf-8', $read));
	pg_assert_same(pg_csv_read_state('utf-8', 'pick', 'letters', 3), $read);
	pg_assert_same(null, pg_csv_bytes_utf8('a', 'latin-9', $read));
	pg_assert_same('set', $read['error']);
}

function test_csv_set_on_import_forms_the_importers_of_bytes_take_the_pick()
{
	$rows = "from;to\n/ışık;/şehir\n";
	$bytes = iconv('UTF-8', 'windows-1254', $rows);
	$told = lang(array('string' => 'Read as {var:1}', 'vars' => 'Windows-1254'));
	$read = null;

	pg_assert_same($rows, erp_import_to_utf8($bytes, $encoding, 'windows-1254', $read));
	pg_assert_same($told, pg_csv_read_text($read));
	pg_assert_same(null, erp_import_to_utf8($bytes, $encoding, 'utf-8', $read));
	pg_assert_same(2, $read['line']);

	$links = pg_short_link_csv_rows($bytes, $heading, 'windows-1254', $read);
	pg_assert_same(array('/ışık', '/şehir'), array($links[0]['from'], $links[0]['to']));
	pg_assert_same($told, pg_csv_read_text($read));
	pg_assert_same(array(), pg_short_link_csv_rows($bytes, $heading, 'utf-8', $read));
	pg_assert_same('letters', $read['error']);
	$links = pg_short_link_csv_rows(mb_convert_encoding($rows, 'UTF-16LE', 'UTF-8'), $heading, 'windows-1254', $read);
	pg_assert_same('/ışık', $links[0]['from'], 'UTF-16 without a mark is told by its NUL bytes');

	$path = csv_set_on_import_forms_file(iconv('UTF-8', 'windows-1254', "Tarih;Açıklama;Tutar\n01.02.2026;Işık;10,00\n"));
	$bank = erp_bank_read_file($path, 'a.csv', 0, 'windows-1254', $read);
	pg_assert_same('Işık', $bank['rows'][1][1]);
	pg_assert_same($told, pg_csv_read_text($read));
	$bank = erp_bank_read_file($path, 'a.csv', 0, 'utf-8', $read);
	pg_assert_same(pg_csv_open_message('letters', $read), $bank['error']);
	unlink($path);

	$handle = pg_tr_csv_import_open($bytes, $delimiter, 'windows-1254', $read);
	pg_assert_same($rows, stream_get_contents($handle));
	pg_assert_same($told, pg_csv_read_text($read));
	pg_assert_same(false, pg_tr_csv_import_open($bytes, $delimiter, 'utf-8', $read));
	pg_assert_same(array('letters', 2), array($read['error'], $read['line']));
	pg_assert_same($rows, stream_get_contents(pg_tr_csv_import_open("\xEF\xBB\xBF" . $rows, $delimiter, 'windows-1254', $read)), 'a mark wins over the pick');
}

function test_csv_set_on_import_forms_notes_keep_their_utf8_files()
{
	$bytes = iconv('UTF-8', 'windows-1254', "Işık\n");

	pg_assert_same("Işık\n", ws_note_import_text($bytes, 'windows-1254', $read));
	pg_assert_same('pick', $read['source']);
	pg_assert_same("Işık\n", ws_note_import_text("Işık\n", 'windows-1254', $read), 'one pick for an upload of many files');
	pg_assert_same(null, ws_note_import_text("a\n" . $bytes, 'utf-8', $read));
	pg_assert_same(2, $read['line']);

	$page = '<html><head><meta charset="windows-1252"></head><body>' . iconv('UTF-8', 'windows-1254', 'Işık') . '</body></html>';
	pg_assert_contains('Işık', ws_note_html_decode($page, 'windows-1254', $read), 'the pick wins over what the page says of itself');
	pg_assert_false(strpos(ws_note_html_decode($page), 'Işık') !== false);
	pg_assert_same(null, ws_note_html_decode($page, 'utf-8', $read));
}

function test_csv_set_on_import_forms_a_run_that_goes_on()
{
	$pick = pg_csv_read_state('windows-1254', 'pick');
	$guess = pg_csv_read_state('windows-1254', 'guess');
	$utf8 = pg_csv_read_state('utf-8', 'utf-8');

	pg_assert_true(pg_list_run_same_set($pick, $pick));
	pg_assert_true(pg_list_run_same_set($utf8, pg_csv_read_state('utf-8', 'pick')));
	pg_assert_false(pg_list_run_same_set($guess, $pick), 'a guess keeps the lines that are UTF-8');
	pg_assert_false(pg_list_run_same_set($guess, pg_csv_read_state('windows-1253', 'pick')));
	pg_assert_true(pg_list_run_same_set(null, $guess), 'a run kept before it was noted');
	pg_assert_false(pg_list_run_same_set(null, $pick));
	pg_assert_same(array('import_mode' => 'x'), pg_list_run_choices(array('import_mode' => 'x', 'encoding' => 'windows-1254')), 'the rows are kept as they were read');

	// The set travels in the run's own description, so its last part says it too.
	$result = pg_list_run_result(array('head' => array('read' => $pick), 'resumed' => true), array());
	pg_assert_same(lang(array('string' => 'Read as {var:1}', 'vars' => 'Windows-1254')), $result['notices'][0]);
	pg_assert_same(array(), pg_list_run_result(array('head' => array(), 'resumed' => false), array())['notices']);
}

function test_csv_set_on_import_forms_a_data_table_passes_it_too()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains("ws_wtable_limits()['rows'] + 1, 0, pg_csv_set_posted())", $screen);
	pg_assert_contains('pg_csv_set_field($liveform->get_field_value(\'encoding\'), false, true)', $screen);
}

function test_csv_set_on_import_forms_a_refusal_names_the_line()
{
	foreach (array_keys(csv_set_on_import_forms_doors()) as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(0, preg_match('/pg_csv_open_message\(\$\w+\)/', $source), $file . ': the message is given what was read');
	}
}

function test_csv_set_on_import_forms_the_select()
{
	$html = pg_csv_set_field('Windows-1254');
	preg_match_all('/<option value="([^"]*)"/', $html, $values);

	pg_assert_same(array_merge(array('', 'utf-8'), array_column(pg_office_csv_sets(), 'encoding')), $values[1], 'no pick first, then the one list');
	pg_assert_same(1, substr_count($html, ' selected'));
	pg_assert_contains('<option value="windows-1254" selected>', $html);
	pg_assert_same(0, substr_count(pg_csv_set_field(''), ' selected'));
	pg_assert_same(0, substr_count(pg_csv_set_field(array('utf-8')), ' selected'), 'a list posted in its place');
	pg_assert_same(false, strpos($html, 'csv_set_told'));
	pg_assert_contains('id="csv_set_told" role="status"', pg_csv_set_field('', true));
}

function test_csv_set_on_import_forms_a_workbook_takes_no_pick()
{
	$post = $_POST;
	$files = $_FILES;
	$_POST = array('encoding' => 'windows-1254');
	$_FILES = array('file' => array('name' => 'a.csv'));
	$csv = pg_csv_set_posted();
	$_FILES['file']['from_workbook'] = true;
	$workbook = pg_csv_set_posted();
	$_POST = array('encoding' => array('windows-1254'));
	$_FILES = array();
	$list = pg_csv_set_posted();
	$_POST = $post;
	$_FILES = $files;

	pg_assert_same(array('windows-1254', '', ''), array($csv, $workbook, $list));
	pg_assert_contains("'from_workbook' => true,", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php'));

	$book = __DIR__ . '/fixtures/sheet_import/rows.xlsx';
	$plain = pg_order_payments_file_read($book, 'rows.xlsx');
	pg_assert_same($plain, pg_order_payments_file_read($book, 'rows.xlsx', 0, 'sjis-win', $set));
	pg_assert_same('', pg_csv_set_told($set));
}

function test_csv_set_on_import_forms_helpers_read_in_the_pick()
{
	$rows = array(
		'windows-1254' => "order_number,number,carrier\n10045,1234567890,Yurtiçi Işık\n",
		'sjis-win'     => "order_number,number,carrier\n10045,1234567890,ヤマト運輸ソ\n",
		'windows-1253' => "order_number,number,carrier\n10045,1234567890,ΕΛΤΑ Ταχυμεταφορές\n",
	);

	foreach ($rows as $encoding => $text) {
		$path = csv_set_on_import_forms_file(($encoding === 'sjis-win') ? mb_convert_encoding($text, 'SJIS-win', 'UTF-8') : iconv('UTF-8', $encoding, $text));
		$carrier = trim(substr($text, strrpos($text, ',') + 1));
		$told = lang(array('string' => 'Read as {var:1}', 'vars' => pg_text_encoding_label($encoding)));

		$shipments = pg_shipping_import_read_file($path, 100, $error, $encoding, $set);
		pg_assert_same($carrier, $shipments['rows'][0]['carrier'], $encoding);
		pg_assert_same($told, pg_csv_set_told($set), $encoding);

		$payments = pg_order_payments_file_read($path, 'list.csv', 0, $encoding, $set);
		pg_assert_same($carrier, $payments['table'][1][1][2], $encoding);
		pg_assert_same($told, pg_csv_set_told($set), $encoding);

		foreach (pg_import_dates_tables($path, 'list.csv', null, $encoding, $set) as $table) {
			$last = null;

			foreach ($table as $row) {
				$last = $row;
			}

			pg_assert_same($carrier, $last[2], $encoding);
		}

		pg_assert_same($told, pg_csv_set_told($set), $encoding);

		$table = ws_wtable_import_file_table($path, 'list.csv', 100, 0, $encoding);
		pg_assert_same($carrier, $table['table'][1][2], $encoding);
		pg_assert_same($told, pg_csv_set_told($table['set']), $encoding);
		unlink($path);
	}
}

function test_csv_set_on_import_forms_a_wrong_pick_reads_no_row()
{
	$path = csv_set_on_import_forms_file("order_number,number,carrier\n1,2,x\n10045,1234567890," . iconv('UTF-8', 'windows-1254', 'Işık') . "\n");
	$message = lang(array('string' => 'The file cannot be read as {var:1}: line {var:2} has a character that is not in it. Nothing was imported; choose another character set.', 'vars' => array('UTF-8', 3)));

	pg_assert_same(null, pg_shipping_import_read_file($path, 100, $error, 'utf-8', $set));
	pg_assert_same($message, pg_csv_set_told($set));
	pg_assert_contains(h($message), pg_shipping_import_run($path, false, 100, 'utf-8'));
	pg_assert_same(array('table' => array(), 'error' => $message), pg_order_payments_file_read($path, 'list.csv', 0, 'utf-8'));
	pg_assert_same(array(), pg_contact_import_headings($path, 'list.csv', 'utf-8', $set));
	pg_assert_same($message, pg_csv_set_told($set));

	$tables = 0;

	foreach (pg_import_dates_tables($path, 'list.csv', null, 'utf-8', $set) as $table) {
		$tables++;
	}

	pg_assert_same(0, $tables);
	pg_assert_same($message, pg_csv_set_told($set));
	unlink($path);
}

function test_csv_set_on_import_forms_the_first_part_of_a_long_file_ends_at_a_line()
{
	// 表 is 95 5C in Shift_JIS: cut after its first byte, no set has it.
	$whole = "name\n" . mb_convert_encoding("表\n", 'SJIS-win', 'UTF-8');
	$path = csv_set_on_import_forms_file($whole . "\x95");
	pg_products_import_whole_lines($path);
	pg_assert_same($whole, file_get_contents($path));

	foreach (array("name\x95", "\xFF\xFEn\x00\n\x00a") as $kept) {
		file_put_contents($path, $kept);
		pg_products_import_whole_lines($path);
		pg_assert_same($kept, file_get_contents($path));
	}

	unlink($path);
}

function test_csv_set_on_import_forms_a_refused_data_table_file_opens_its_window_again()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains("\$liveform->assign_field_value('encoding', pg_csv_set_posted());", $screen);
	pg_assert_contains("\$liveform->assign_field_value('import_refused', \$read['error']);", $screen);
	pg_assert_contains('id="ws_wt_import_refused">\' . h($refused_text)', $screen);
}
