<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A CSV file read in the character set a person picks (pg_csv_open(),
 * pg_csv_utf8_handle(), ws_wtable_import_file_table()): a byte order mark,
 * the pick, valid UTF-8 and the guess in that order, a pick the file cannot
 * be in refused with the first line that fails, and what the reader says it
 * read. Without a pick a file reads as it did before there was one.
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

// What pg_csv_open() makes of $bytes: text (false when refused), error, read.
function csv_picked_set_test_open($bytes, $encoding = '')
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsvset');
	file_put_contents($path, $bytes);
	$handle = pg_csv_open($path, $error, $encoding, $read);
	$text = $handle ? stream_get_contents($handle) : false;
	$handle && fclose($handle);
	unlink($path);

	return array('text' => $text, 'error' => $error, 'read' => $read);
}

// The error and the line of a refused pick.
function csv_picked_set_test_refusal($bytes, $encoding)
{
	$open = csv_picked_set_test_open($bytes, $encoding);

	return ($open['text'] === false) ? array($open['error'], $open['read']['error'], $open['read']['line']) : $open['text'];
}

function test_csv_picked_set_a_mark_wins_over_the_pick()
{
	$text = "Şehir,Not\nŁódź,1\n";
	$utf8 = csv_picked_set_test_open("\xEF\xBB\xBF" . $text, 'windows-1252');

	pg_assert_same($text, $utf8['text'], 'UTF-8 with its mark');
	pg_assert_same(array('encoding' => 'utf-8', 'source' => 'mark', 'error' => '', 'line' => 0), $utf8['read']);

	foreach (array('UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF") as $charset => $mark) {
		$open = csv_picked_set_test_open($mark . mb_convert_encoding($text, $charset, 'UTF-8'), 'sjis-win');

		pg_assert_same($text, $open['text'], $charset);
		pg_assert_same(array('encoding' => strtolower($charset), 'source' => 'mark', 'error' => '', 'line' => 0), $open['read'], $charset);
		pg_assert_same('', pg_csv_read_text($open['read']), 'a mark leaves nothing to tell');
	}
}

function test_csv_picked_set_the_pick_wins_over_utf8_and_the_guess()
{
	$french = "Pr\xE9nom,Pri\x80\nZo\xEB,5\n";
	$open = csv_picked_set_test_open($french, 'windows-1252');

	pg_assert_same("Prénom,Pri€\nZoë,5\n", $open['text']);
	pg_assert_same(array('encoding' => 'windows-1252', 'source' => 'pick', 'error' => '', 'line' => 0), $open['read']);
	pg_assert_same(lang(array('string' => 'Read as {var:1}', 'vars' => 'Windows-1252')), pg_csv_read_text($open['read']));

	// D0, DD and DE are other letters in the two pages.
	pg_assert_same("Þór,Ð\n", csv_picked_set_test_open("\xDE\xF3r,\xD0\n", 'windows-1252')['text'], 'Icelandic');
	pg_assert_same("Şór,Ğ\n", csv_picked_set_test_open("\xDE\xF3r,\xD0\n", 'windows-1254')['text'], 'the same bytes as Turkish');
	pg_assert_same("Şór,Ğ\n", csv_picked_set_test_open("\xDE\xF3r,\xD0\n", 'Windows-1254')['text'], 'a name in capitals');

	// UTF-8 bytes picked as a one-byte page are read as its letters, in every line.
	$mixed = csv_picked_set_test_open("\xC3\xA9,1\n\xE9,2\n", 'windows-1252');
	pg_assert_same("Ã©,1\né,2\n", $mixed['text'], 'no line keeps a set of its own');
}

function test_csv_picked_set_utf8_picked()
{
	$open = csv_picked_set_test_open("Łódź,1\n", 'utf-8');
	pg_assert_same("Łódź,1\n", $open['text']);
	pg_assert_same('pick', $open['read']['source']);
	pg_assert_same('', pg_csv_read_text($open['read']));

	pg_assert_same(array('letters', 'letters', 3), csv_picked_set_test_refusal("Łódź,1\nb,2\nG\xFCral,3\n\xFC,4\n", 'utf-8'), 'the first line that fails');
	pg_assert_same(array('letters', 'letters', 2), csv_picked_set_test_refusal("a\n\xC5", 'utf-8'), 'a letter cut in half at the end');
}

function test_csv_picked_set_every_set_of_the_list_reads()
{
	$words = array('windows-1250' => 'Łódź', 'windows-1251' => 'Чайник', 'windows-1252' => 'Þór', 'windows-1253' => 'καφές', 'windows-1254' => 'Şeker',
		'windows-1255' => 'שלום', 'windows-1256' => 'قهوة', 'windows-1257' => 'šķiņķis', 'windows-1258' => 'Đường', 'sjis-win' => '能力表示ﾔﾏﾀﾞ',
		'uhc' => '서울 여행', 'gb18030' => '北京茶㐀', 'cp950' => '臺灣茶', 'cp874' => 'กาแฟ');
	$sets = array_column(pg_office_csv_sets(), 'encoding');

	foreach ($sets as $set) {
		$text = 'a,' . $words[$set] . "\r\n1," . $words[$set] . "\r\n";
		$one_byte = ($set === 'cp874') || (strpos($set, 'windows-') === 0);
		$bytes = $one_byte ? pg_text_file_bytes($text, $set) : mb_convert_encoding($text, $set, 'UTF-8');

		// Vietnamese is written with its tone as a byte of its own.
		if ($set === 'windows-1258') {
			$text = "a,\xC4\x90\xC3\xA1\r\n";
			$bytes = "a,\xD0a\xEC\r\n";
		}

		$open = csv_picked_set_test_open($bytes, $set);
		pg_assert_same($text, $open['text'], $set);
		pg_assert_same($set, $open['read']['encoding'], $set);
	}

	pg_assert_same(array('sjis-win', 'uhc', 'gb18030', 'cp950'), array_values(array_intersect(array('sjis-win', 'uhc', 'gb18030', 'cp950'), $sets)), 'the two-byte sets are on the list');
}

function test_csv_picked_set_a_byte_with_no_letter_is_refused()
{
	pg_assert_same(array('letters', 'letters', 2), csv_picked_set_test_refusal("a,b\n\x81,2\n", 'windows-1252'), 'windows-1252 has no 81');
	pg_assert_same(array('letters', 'letters', 1), csv_picked_set_test_refusal("\xAA,b\n", 'windows-1253'), 'windows-1253 has no AA');

	foreach (array('sjis-win' => "\x83", 'uhc' => "\xB0", 'gb18030' => "\xB1", 'cp950' => "\xA4") as $set => $half) {
		pg_assert_same(array('letters', 'letters', 3), csv_picked_set_test_refusal("a\nb\nc" . $half . "\nd\n", $set), $set . ': half a letter before the line ends');
		pg_assert_same(array('letters', 'letters', 2), csv_picked_set_test_refusal("a\nb," . $half, $set), $set . ': half a letter at the end of the file');
		pg_assert_same(array('letters', 'letters', 1), csv_picked_set_test_refusal($half . ",b\n", $set), $set . ': half a letter before a separator');
		pg_assert_same(array('letters', 'letters', 1), csv_picked_set_test_refusal("a\xFF\n", $set), $set . ': FF');
	}

	pg_assert_same(array('letters', 'letters', 1), csv_picked_set_test_refusal("\x81\x30\x81,b\n", 'gb18030'), 'half of a four-byte letter');
}

// The line is one of the file, whichever way its lines end and wherever a
// block of the reading stops.
function test_csv_picked_set_the_line_that_fails()
{
	foreach (array("\n", "\r\n", "\r") as $break) {
		$bytes = str_repeat('Zo' . "\xEB" . ',1' . $break, 40000);
		pg_assert_same(array('letters', 'letters', 40001), csv_picked_set_test_refusal($bytes . "\x81" . $break . "\x81" . $break, 'windows-1252'), bin2hex($break));
		pg_assert_same(str_repeat('Zoë,1' . (($break === "\r") ? "\n" : $break), 40000), csv_picked_set_test_open($bytes, 'windows-1252')['text'], bin2hex($break) . ' reads');
	}

	// A letter of two bytes is never cut by the end of a block.
	$line = str_repeat('あ', 1000) . "\n";
	$text = 'a' . "\n" . str_repeat($line, 100);
	pg_assert_same($text, csv_picked_set_test_open(mb_convert_encoding($text, 'SJIS-win', 'UTF-8'), 'sjis-win')['text']);
	$one = str_repeat('あ', 100000);
	pg_assert_same('a' . $one, csv_picked_set_test_open('a' . mb_convert_encoding($one, 'SJIS-win', 'UTF-8'), 'sjis-win')['text'], 'a file of one line');
}

function test_csv_picked_set_ascii_reads_the_same_in_every_set()
{
	foreach (array_merge(array('', 'utf-8'), array_column(pg_office_csv_sets(), 'encoding')) as $set) {
		pg_assert_same("a,b\n1,\\2~\n", csv_picked_set_test_open("a,b\n1,\\2~\n", $set)['text'], $set);
	}

	pg_assert_same('', csv_picked_set_test_open('', 'windows-1252')['text'], 'an empty file');
}

function test_csv_picked_set_an_unknown_name_is_refused()
{
	foreach (array('klingon', 'windows-1259', 'utf-16le', 'iso-8859-1', ' ') as $name) {
		pg_assert_same(array('set', 'set', 0), csv_picked_set_test_refusal("a,b\n", $name), $name);
		pg_assert_same(array('set', 'set', 0), csv_picked_set_test_refusal("\xEF\xBB\xBFa,b\n", $name), $name . ' with a mark');
		pg_assert_same(array('set', 'set', 0), csv_picked_set_test_refusal("\xFF\xFEa\0", $name), $name . ' with a UTF-16 mark');
	}

	pg_assert_contains(lang('That character set is not one a file can be read in here. Choose one from the list.'), pg_csv_open_message('set'));
	$refused = csv_picked_set_test_open("a\n\x81\n", 'windows-1252');
	pg_assert_same(lang(array('string' => 'The file cannot be read as {var:1}: line {var:2} has a character that is not in it. Nothing was imported; choose another character set.', 'vars' => array('Windows-1252', 2))),
		pg_csv_open_message($refused['error'], $refused['read']));
	pg_assert_same('', pg_csv_read_text($refused['read']), 'a refused file was not read');
}

function test_csv_picked_set_no_pick_reads_as_before()
{
	$page = strtolower(pg_text_code_page_fitting("\xFC", pg_text_site_language()));
	// FC is "ü" in Western Europe and another letter on a Greek or Russian site.
	$name = 'G' . pg_text_page_utf8("\xFC", $page) . 'ral';
	$cases = array(
		array("Łódź,1\n", "Łódź,1\n", 'utf-8', 'utf-8', ''),
		array("a,1\n", "a,1\n", 'utf-8', 'utf-8', ''),
		array("\xEF\xBB\xBFŁ,1\n", "Ł,1\n", 'utf-8', 'mark', ''),
		array("G\xFCral,1\n", $name . ",1\n", $page, 'guess', $page),
		// A line that is UTF-8 by itself keeps its letters.
		array("Łódź,1\nG\xFCral,2\n", "Łódź,1\n" . $name . ",2\n", $page, 'guess', $page),
		array("\xEF\xBB\xBFŁ,1\nG\xFCral,2\n", "Ł,1\n" . $name . ",2\n", $page, 'guess', $page),
	);

	foreach ($cases as $index => $case) {
		$open = csv_picked_set_test_open($case[0]);
		pg_assert_same($case[1], $open['text'], (string) $index);
		pg_assert_same(array('encoding' => $case[2], 'source' => $case[3], 'error' => '', 'line' => 0), $open['read'], (string) $index);
		pg_assert_same(($case[4] === '') ? '' : lang(array('string' => 'Read as {var:1}', 'vars' => pg_text_encoding_label($case[4]))), pg_csv_read_text($open['read']), (string) $index);
	}
}

function test_csv_picked_set_the_table_import_takes_the_pick()
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsvset');
	file_put_contents($path, "Name;City\nZo\xEB;Orl\xE9ans \xDE\n");
	$read = ws_wtable_import_file_table($path, 'people.csv', 10, 0, 'windows-1252');
	pg_assert_same(array(array('Name', 'City'), array('Zoë', 'Orléans Þ')), $read['table']);
	pg_assert_same('windows-1252', $read['set']['encoding']);
	pg_assert_same('pick', $read['set']['source']);

	$read = ws_wtable_import_file_table($path, 'people.csv', 10, 0, 'utf-8');
	pg_assert_false($read['ok'], 'refused');
	pg_assert_same(array(), $read['table'], 'with no row read');
	pg_assert_contains('UTF-8', $read['error']);
	pg_assert_same(lang('That character set is not one a file can be read in here. Choose one from the list.'), ws_wtable_import_file_table($path, 'people.csv', 10, 0, 'klingon')['error']);

	file_put_contents($path, "\xFF\xFE" . mb_convert_encoding("Name\tCity\nZoë\tŁódź\n", 'UTF-16LE', 'UTF-8'));
	$read = ws_wtable_import_file_table($path, 'people.csv', 10, 0, 'windows-1252');
	pg_assert_same(array('Zoë', 'Łódź'), $read['table'][1], 'a UTF-16 mark wins');
	pg_assert_same('mark', $read['set']['source']);
	pg_assert_false(ws_wtable_import_file_table($path, 'people.csv', 10, 0, 'klingon')['ok'], 'an unknown name is refused there too');
	unlink($path);
}

// The preview above whose sheet the pick is made follows a mark as the
// reader does, so the two never show two texts of one file.
function test_csv_picked_set_the_preview_agrees_with_the_reader()
{
	$files = array("\xEF\xBB\xBFa;Łódź\n", "a;Zo\xEB \xDE\n", "a;Łódź\n");

	foreach ($files as $index => $bytes) {
		$path = tempnam(sys_get_temp_dir(), 'pgcsvset');
		file_put_contents($path, $bytes);

		foreach (array('', 'windows-1252', 'windows-1250') as $set) {
			$sheet = pg_office_read($path, 'a.csv', false, array('encoding' => $set, 'delimiter' => 'semicolon'));
			$open = csv_picked_set_test_open($bytes, $set);

			if ($open['text'] !== false) {
				pg_assert_same(trim($open['text']), implode(';', $sheet['sheets'][0]['rows'][0]['cells']), $index . ' ' . $set);
				pg_assert_same($open['read']['encoding'], $sheet['csv']['encoding'], $index . ' ' . $set);
			}
		}

		pg_assert_same($index === 0, $sheet['csv_sets'] === array(), $index . ': no list where the mark says the set');
		unlink($path);
	}
}

function test_csv_picked_set_save_as_data_sends_the_set_shown()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains("if (opened && shown && (shown !== opened)) {", $js, 'only a set that is not the one the file opened in');
	pg_assert_contains("fields.push(['encoding', shown]);", $js);

	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js');
	pg_assert_contains("container.setAttribute('data-csv-read', used.encoding || '');", $view, 'the view says what its sheet is read in');

	pg_assert_contains("var marked = !(office.csv_sets || []).length;", $view, 'and offers no other set where a mark says it');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	pg_assert_contains("ws_wtable_import_message_read(\$viewer, \$message_id, (int) \$field('sheet'), ws_wtable_limits()['rows'] + 1, \$field('encoding'))", $screen);
	pg_assert_contains("pg_csv_read_text(\$kept['set'])", $screen, 'the confirmation says what the file was read as');
}
