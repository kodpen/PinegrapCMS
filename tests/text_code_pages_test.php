<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Text and CSV files that are not UTF-8: each reader takes the Windows code
 * page of the site's own language (pg_text_file_encoding(),
 * includes/fn/unspaced_text.php), and the text window writes back in it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * A text in one of iconv's code pages; '' where iconv does not know it.
 */
function text_code_pages_test_bytes($text, $page)
{
	$bytes = function_exists('iconv') ? @iconv('UTF-8', $page, $text) : false;

	return is_string($bytes) ? $bytes : '';
}

/**
 * language, code page, a text of that country.
 */
function text_code_pages_test_files()
{
	return array(
		array('pl', 'Windows-1250', "Nazwa;Cena\nŻółta łódź;12,50\nŚwieży miód – „lipowy”;9,99\n"),
		array('cs', 'Windows-1250', "Název;Cena\nPříliš žluťoučký kůň;1\nTěšín;2\n"),
		array('hu', 'Windows-1250', "Név;Ár\nŐrült tűzfű;1\n"),
		array('sr-Latn', 'Windows-1250', "Naziv\nĐak Čačak žš\n"),
		array('ru', 'Windows-1251', "Название;Цена\nЧайник «Ёлка»;500\n"),
		array('uk', 'Windows-1251', "Назва;Ціна\nЇжак і ґудзик;7\n"),
		array('bg', 'Windows-1251', "Име;Цена\nЩъркел;5\n"),
		array('sr', 'Windows-1251', "Назив\nЂак Љубљана\n"),
		array('el', 'Windows-1253', "Σημείωση\nΚαλημέρα, Άννα! 5 €\n"),
		array('he', 'Windows-1255', "שם;מחיר\nקומקום;50\n"),
		array('ar', 'Windows-1256', "الاسم;السعر\nقهوة عربية؛ جيدة;20\n"),
		array('fa', 'Windows-1256', "نام\nچای گرم پژو\n"),
		array('lt', 'Windows-1257', "Pavadinimas\nŽąsų ėdalas šį ūkį\n"),
		array('lv', 'Windows-1257', "Nosaukums\nĶīmija ģērbs ļoti\n"),
		array('vi', 'Windows-1258', "Tên\nCà phê sữa đá\nTiếng Việt\n"),
		array('de', 'Windows-1254', "Artikel;Preis\nGrößenträger „Spaß“;5 €\n"),
		array('tr', 'Windows-1254', "Ürün;Fiyat\nIşıklı şişe ĞİŞ;5 €\n"),
		array('en', 'Windows-1254', "name\nşeker, O’Brien\n"),
		array('is', 'Windows-1252', "Nafn\nÞórður Ýmir ð\n"),
	);
}

function test_text_code_pages_by_the_language_of_the_site()
{
	foreach (text_code_pages_test_files() as list($language, $page, $text)) {
		$bytes = text_code_pages_test_bytes($text, $page);

		if ($bytes === '') {
			continue;
		}

		pg_assert_same($page, pg_text_file_encoding($bytes, $language), $language);
		pg_assert_same($text, pg_text_file_utf8($bytes, $page), $language . ' reads');
		pg_assert_same($bytes, pg_text_file_bytes($text, $page), $language . ' is written back');
	}

	$japanese = mb_convert_encoding("名前,住所\n山田花子,東京都\n", 'SJIS-win', 'UTF-8');

	foreach (array('ja', 'pl', 'ru', 'tr') as $language) {
		pg_assert_same('SJIS-win', pg_text_file_encoding($japanese, $language), 'a Japanese file, ' . $language);
	}

	pg_assert_same('UTF-8', pg_text_file_encoding("Żółta łódź\n", 'pl'));
	pg_assert_same('UTF-8', pg_text_file_encoding('', 'pl'));
}

function test_text_code_pages_the_country_of_an_english_site()
{
	$pages = array(
		'Windows-1250' => array('PL', 'CZ', 'SK', 'HU', 'SI', 'HR', 'BA', 'AL', 'RO', 'ME'),
		'Windows-1251' => array('RU', 'UA', 'BY', 'BG', 'MK', 'RS', 'KZ'),
		'Windows-1252' => array('IS'),
		'Windows-1253' => array('GR', 'CY'),
		'Windows-1254' => array('US', 'GB', 'DE', 'TR', 'XX', ''),
		'Windows-1255' => array('IL'),
		'Windows-1256' => array('SA', 'EG', 'AE', 'MA', 'IR', 'PK'),
		'Windows-1257' => array('EE', 'LV', 'LT'),
		'Windows-1258' => array('VN'),
	);

	foreach ($pages as $page => $countries) {
		foreach ($countries as $country) {
			pg_assert_same($page, pg_text_code_page(pg_text_files_language('en', $country)), 'English site, ' . $country);
		}
	}

	foreach (array('JP' => 'ja', 'CN' => 'zh-CN', 'TW' => 'zh-TW', 'HK' => 'zh-TW', 'KR' => 'ko', 'TH' => 'th', 'pl' => 'pl', 'US' => 'en') as $country => $language) {
		pg_assert_same($language, pg_text_files_language('en', $country));
	}

	pg_assert_same('pl', pg_text_files_language('en-GB', 'PL'));
	pg_assert_same('pl', pg_text_files_language('', 'PL'));
	pg_assert_same('pl', pg_text_files_language('pl', 'US'), 'a language that was set wins');
	pg_assert_same('de', pg_text_files_language('de', function () {
		pg_assert_true(false, 'the country is not read for it');
	}));

	// What the shop sees.
	foreach (array('PL' => array('Windows-1250', "Żółta łódź;1\n"), 'GR' => array('Windows-1253', "Καλημέρα Άννα;1\n")) as $country => list($page, $text)) {
		$bytes = text_code_pages_test_bytes($text, $page);

		if ($bytes !== '') {
			$encoding = pg_text_file_encoding($bytes, pg_text_files_language('en', $country));
			pg_assert_same($text, pg_text_file_utf8($bytes, $encoding), $country);
		}
	}

	$korean = mb_convert_encoding("이름,주소\n홍길동,서울특별시\n", 'UHC', 'UTF-8');
	pg_assert_same('UHC', pg_text_file_encoding($korean, pg_text_files_language('en', 'KR')));
	$japanese = mb_convert_encoding("名前,住所\n山田花子,東京都\n", 'SJIS-win', 'UTF-8');
	pg_assert_same('SJIS-win', pg_text_file_encoding($japanese, pg_text_files_language('en', 'JP')));
}

function test_text_code_pages_a_byte_the_page_has_no_letter_for()
{
	// 0x8E is Ž in Windows-1252 and nothing in Windows-1254.
	pg_assert_same('Windows-1252', pg_text_file_encoding("M\xFCller\n\x8Eeljko\n", 'de'));
	pg_assert_same("Müller\nŽeljko\n", pg_text_file_utf8("M\xFCller\n\x8Eeljko\n", 'Windows-1252'));
	// 0x98 is no letter of Windows-1251, 0xFF none of Windows-1253.
	pg_assert_same('Windows-1254', pg_text_file_encoding("caf\xE9 \x98\n", 'ru'));
	pg_assert_same('Windows-1254', pg_text_file_encoding("L'Ha\xFF\n", 'el'));
	// In none of them: the site's own, the byte as a replacement mark.
	pg_assert_same('Windows-1251', pg_text_file_encoding("\xC8\xCF\x98 \x81\x8D\n", 'ru'));
	pg_assert_same("ИП\xEF\xBF\xBD\n", pg_text_file_utf8("\xC8\xCF\x98\n", 'Windows-1251'));
}

function test_text_code_pages_keep_a_utf8_line()
{
	$bytes = "Łódź;1\n" . "\xA3\xF3d\x9F;2\n";
	pg_assert_same('Windows-1250', pg_text_file_encoding($bytes, 'pl'));
	pg_assert_same("Łódź;1\nŁódź;2\n", pg_text_file_utf8($bytes, 'Windows-1250'));
}

function test_text_code_pages_writing_refuses_what_the_page_lacks()
{
	pg_assert_same(null, pg_text_file_bytes('Łódź ğ', 'Windows-1250'), 'a Turkish letter in a Polish file');
	pg_assert_same(null, pg_text_file_bytes('Привет 😀', 'windows-1251'));
	pg_assert_same(null, pg_text_file_bytes('山田 😀', 'SJIS-win'));
	pg_assert_same(null, pg_text_file_bytes("a\xEF\xBF\xBDb", 'Windows-1250'), 'the replacement mark is no letter');
	pg_assert_same('What?', pg_text_file_bytes('What?', 'Windows-1250'), 'a question mark is one');
}

function test_text_code_pages_a_file_that_says_its_own()
{
	$xml = '<?xml version="1.0" encoding="windows-1250"?><a>' . text_code_pages_test_bytes('Łódź', 'Windows-1250') . '</a>';
	pg_assert_same('Windows-1250', pg_text_file_encoding($xml, 'tr'), 'an XML declaration');
	$html = '<html><head><meta charset="windows-1251"></head>' . text_code_pages_test_bytes('Привет', 'Windows-1251');
	pg_assert_same('Windows-1251', pg_text_file_encoding($html, 'en'), 'a meta tag');
	$html = '<html><head><meta charset="Shift_JIS"></head>' . mb_convert_encoding('山田', 'SJIS-win', 'UTF-8');
	pg_assert_same('SJIS-win', pg_text_file_encoding($html, 'tr'), 'a Japanese page');
	$html = '<html><head><meta charset="utf-8"></head>' . text_code_pages_test_bytes('şeker', 'Windows-1254');
	pg_assert_same('Windows-1254', pg_text_file_encoding($html, 'tr'), 'one that says UTF-8 and is not');
	pg_assert_same('Windows-1254', pg_text_file_encoding("Write <meta charset=\"windows-1251\"> \xFE\n", 'tr'), 'words about a tag say nothing');
}

/**
 * Every reader on a site of one language, in a process of its own: the
 * language is a constant.
 */
function text_code_pages_test_readers($language, $bytes)
{
	$script = '<?php define("PG_TEST_RUNNER", 1); define("TRANSLATION_SOURCE_LANGUAGE", ' . var_export($language, true) . ');'
		. ' error_reporting(E_ALL); set_error_handler(function ($no, $text, $file, $line) { if (error_reporting() & $no) { echo $text, " ", $file, ":", $line; exit(1); } return true; });'
		. ' require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; define("PG_ERP_ENTRY", true);'
		. ' foreach (array("erp/money.php", "erp/import.php", "erp/bank_import.php", "fn/document_start.php", "workspace/bootstrap.php", "workspace/wtable_import.php") as $module) { require_once PG_FUNCTIONS_DIR . "/includes/" . $module; }'
		. ' $bytes = base64_decode("' . base64_encode($bytes) . '");'
		. ' $path = tempnam(sys_get_temp_dir(), "pgcp"); file_put_contents($path, $bytes);'
		. ' $out = array();'
		. ' $handle = pg_csv_open($path); $out["csv"] = stream_get_contents($handle);'
		. ' $out["erp"] = erp_import_to_utf8($bytes);'
		. ' $out["bank"] = implode("\n", erp_bank_csv_lines($path)["lines"]) . "\n";'
		. ' $out["links"] = pg_short_link_csv_text($bytes);'
		. ' $out["note"] = ws_note_import_text($bytes);'
		. ' $out["window"] = ws_file_text_decode($bytes);'
		. ' $out["same"] = (ws_file_text_encode(ws_file_text_decode($bytes), ws_file_text_encoding($bytes)) === $bytes);'
		. ' $out["mail"] = pg_mail_charset_to_utf8($bytes, "");'
		. ' $out["table"] = ws_wtable_import_file_table($path, "a.csv", 50)["table"];'
		. ' $out["feed"] = pg_supplier_feed_read($path, "csv", "", null, 50)["records"];'
		. ' $out["document"] = pg_document_text($path, array("ok" => false, "cut" => "", "read" => array(), "text" => "", "error" => ""))["text"];'
		. ' $out["sheet"] = pg_office_csv_read($path, "a.csv")["sheets"][0]["rows"][1]["cells"][0];'
		. ' unlink($path); echo json_encode($out);';
	$file = tempnam(sys_get_temp_dir(), 'pgcpt');
	file_put_contents($file, $script);
	$answer = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$out = json_decode($answer, true);
	pg_assert_true(is_array($out), $language . ': ' . substr($answer, 0, 400));

	return $out;
}

function test_text_code_pages_every_reader_asks()
{
	$files = array(
		array('pl', 'Windows-1250', "Nazwa;Cena\nŻółta łódź;12,50\nŚwieży miód – „lipowy”;9,99\n"),
		array('el', 'Windows-1253', "Σημείωση;Τιμή\nΚαλημέρα Άννα;5 €\n"),
		array('ru', 'Windows-1251', "Название;Цена\nЧайник «Ёлка»;500\n"),
		array('ja', 'SJIS-win', "名前;住所\n山田花子;東京都千代田区\n"),
		array('tr', 'Windows-1254', "Ürün;Fiyat\nIşıklı şişe;5 €\n"),
		array('de', 'Windows-1254', "Artikel;Preis\nGrößenträger „Spaß“;5 €\n"),
	);

	foreach ($files as list($language, $page, $text)) {
		$bytes = ($page === 'SJIS-win') ? mb_convert_encoding($text, $page, 'UTF-8') : text_code_pages_test_bytes($text, $page);

		if ($bytes === '') {
			continue;
		}

		$out = text_code_pages_test_readers($language, $bytes);
		$table = array_map(function ($line) { return explode(';', $line); }, explode("\n", trim($text)));

		foreach (array('csv', 'erp', 'bank', 'links', 'note', 'window', 'mail', 'document') as $reader) {
			pg_assert_same($text, $out[$reader], $language . ' ' . $reader);
		}

		pg_assert_same(true, $out['same'], $language . ' is saved as it was');
		pg_assert_same($table, $out['table'], $language . ' table');
		pg_assert_same($table[1][0], $out['feed'][0][$table[0][0]], $language . ' supplier feed');
		pg_assert_same($table[1][0], $out['sheet'], $language . ' preview');
	}
}
