<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/outside_text.php: texts from outside that are not
 * UTF-8. A text wholly in the country's code page is read in it, a broken
 * letter in a UTF-8 text becomes the replacement mark, and nothing around it
 * is lost; the same for posted fields, file names, JSON and a feed's file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';
}

function test_outside_text_in_the_country_page()
{
	pg_assert_same('Ayşe Kaya', pg_outside_text("Ay\xFEe Kaya", 'tr'), 'one letter in the middle');
	pg_assert_same('Ümit', pg_outside_text("\xDCmit", 'tr'), 'at the start');
	pg_assert_same('Kaya Mahalleç', pg_outside_text("Kaya Mahalle\xE7", 'tr'), 'at the end');
	pg_assert_same('Gül Şahin, çığ öğle', pg_outside_text("G\xFCl \xDEahin, \xE7\xFD\xF0 \xF6\xF0le", 'tr'), 'every letter');
	pg_assert_same('TÜBİTAK’ın İ’si', pg_outside_text("T\xDCB\xDDTAK\x92\xFDn \xDD\x92si", 'tr'), 'two bytes that look like a UTF-8 letter by chance');
	pg_assert_same("Bir ş\nGül Şahin çığ\nUç", pg_outside_text("Bir ş\nG\xFCl \xDEahin \xE7\xFD\xF0\nU\xE7", 'tr'), 'a line that is UTF-8 keeps its letters');
	pg_assert_same('Привет', pg_outside_text("\xCF\xF0\xE8\xE2\xE5\xF2", 'ru'), 'a Russian site');
}

function test_outside_text_cut_in_a_letter()
{
	$mark = "\xEF\xBF\xBD";

	pg_assert_same('Gül ' . $mark . 'ahin', pg_outside_text("Gül \xFEahin", 'tr'), 'UTF-8 with one broken letter keeps its other letters');
	pg_assert_same('Ay' . $mark, pg_outside_text("Ay\xC5", 'tr'), 'the first half of a letter at the end');
	pg_assert_same('5 ' . $mark, pg_outside_text("5 \xE2\x82", 'tr'), 'two bytes of a euro sign');
	pg_assert_same('Şık ' . $mark, pg_outside_text("Şık \xF0\x9F\x98", 'tr'), 'three bytes of an emoji');

	foreach (array('', 'plain', 'Gül Şahin 😀') as $text) {
		pg_assert_same($text, pg_outside_text($text, 'tr'), 'UTF-8 stays');
	}
}

function test_outside_text_fields()
{
	$post = array(
		'name' => "G\xFCl", 'n' => 5, 'rows' => array(3 => array('city' => "Mu\xF0la")),
		'password' => "p\xFC", 'new_token' => "\xFE", 'ok' => 'Gül',
	);

	pg_assert_same(array(
		'name' => 'Gül', 'n' => 5, 'rows' => array(3 => array('city' => 'Muğla')),
		'password' => "p\xFC", 'new_token' => "\xFE", 'ok' => 'Gül',
	), pg_outside_fields($post, 'tr'), 'a password and a token keep their bytes');
}

function test_outside_text_json()
{
	$mark = "\xEF\xBF\xBD";

	pg_assert_same(array('a' => 'Gül', 'b' => 'Ay' . $mark . 'e'), pg_outside_json("{\"a\":\"Gül\",\"b\":\"Ay\xFEe\"}", 0, 'tr'));
	pg_assert_same(array('a' => 'Ayşe'), pg_outside_json("{\"a\":\"Ay\xFEe\"}", 0, 'tr'));
	pg_assert_same(array('a' => 'x' . $mark, 'b' => 1), pg_outside_json('{"a":"x\\ud83d","b":1}', 0, 'tr'), 'half an emoji written as an escape');
	pg_assert_same(array('a' => $mark . 'y😀', 'b' => '\\ud83d'), pg_outside_json('{"a":"\\uDE00y\\ud83d\\ude00","b":"\\\\ud83d"}', 0, 'tr'), 'a whole pair and a written backslash stay');
	pg_assert_same(null, pg_outside_json('{"a":', 0, 'tr'), 'what is no JSON stays none');
	pg_assert_same('{"a":1}', pg_outside_json_text('{"a":1}', 'tr'));
}

function test_outside_text_file()
{
	$file = tempnam(sys_get_temp_dir(), 'pgo');
	$long = str_repeat('Kalem şık ', 9000);

	// A letter of two bytes stands on each side of the 64 KB border.
	foreach (array(0, 1) as $shift) {
		file_put_contents($file, str_repeat('a', $shift) . $long . "Ay\xFEe" . $long);
		pg_assert_same('', pg_outside_file($file, true, 'tr'));
		pg_assert_same(str_repeat('a', $shift) . $long . "Ay\xEF\xBF\xBDe" . $long, file_get_contents($file), 'shift ' . $shift);
	}

	file_put_contents($file, "<n>G\xFCl \xDEahin</n>");
	pg_assert_same('', pg_outside_file($file, true, 'tr'));
	pg_assert_same('<n>Gül Şahin</n>', file_get_contents($file));
	pg_assert_same(array(), glob($file . '.utf8'), 'nothing is left beside it');

	foreach (array("PK\x03\x04\0\xFE", "<?xml version='1.0' encoding='iso-8859-9'?><n>\xFE</n>") as $bytes) {
		file_put_contents($file, $bytes);
		pg_outside_file($file, true, 'tr');
		pg_assert_same($bytes, file_get_contents($file), 'a workbook, and an XML file that says its set');
	}

	file_put_contents($file, "G\xFCl \xDEahin");
	pg_outside_file($file, false, 'tr');
	pg_assert_same("G\xFCl \xDEahin", file_get_contents($file), 'a file in a code page, not asked for');

	file_put_contents($file, $long);
	pg_outside_file($file, true, 'tr');
	pg_assert_same($long, file_get_contents($file), 'a good file stays');
	unlink($file);
}

function test_outside_text_request()
{
	$kept = array($_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES);

	$_GET = array('q' => "\xFCr\xFCn");
	$_POST = array('name' => "G\xFCl", 'password' => "p\xFC");
	$_REQUEST = array('q' => "\xFCr\xFCn", 'name' => "G\xFCl");
	$_COOKIE = array('c' => 'ok');
	$_FILES = array('a' => array('name' => "\xF6zge\xE7mi\xFE.pdf", 'size' => 1), 'b' => array('name' => array("G\xFCl.png", 'ok.png')));

	pg_request_fields_utf8();
	$got = array($_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES);
	list($_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES) = $kept;

	pg_assert_same(array('q' => 'ürün'), $got[0], 'the address');
	pg_assert_same(array('name' => 'Gül', 'password' => "p\xFC"), $got[1], 'the form');
	pg_assert_same(array('q' => 'ürün', 'name' => 'Gül'), $got[2], 'both');
	pg_assert_same(array('c' => 'ok'), $got[3], 'a cookie');
	pg_assert_same(array('a' => array('name' => 'özgeçmiş.pdf', 'size' => 1), 'b' => array('name' => array('Gül.png', 'ok.png'))), $got[4], 'the names of files');
}

// Before the firewall reads the fields and after a long form is completed.
function test_outside_text_request_place()
{
	$init = (string) file_get_contents(PG_FUNCTIONS_DIR . '/init.php');
	$at = strpos($init, 'pg_request_fields_utf8();');

	pg_assert_true($at > strpos($init, 'pg_post_vars_restore();'), 'after the long form');
	pg_assert_true($at < strpos($init, "waf_run('init');"), 'before the firewall');
	pg_assert_true(strpos($init, 'outside_text.php') === false, 'the reader is not part of every request');
}

function test_outside_text_answer()
{
	$page = "{\"content\":[{\"no\":1,\"city\":\"Muğla\"},{\"no\":2,\"city\":\"Mu\xC4\"},{\"no\":3,\"city\":\"Çankırı\"}]}";
	$read = json_decode(pg_outside_answer($page, 'tr'), true);

	pg_assert_same(array(1, 2, 3), array_column($read['content'], 'no'), 'the orders beside the broken one');
	pg_assert_same(array('Muğla', "Mu\xEF\xBF\xBD", 'Çankırı'), array_column($read['content'], 'city'));

	foreach (array('{"a":"Gül"}', "GIF89a\xFF\xFE", "{\\rtf1 \xFC}", "\xFC{}", '', "{\"a\":\"\xFC") as $body) {
		pg_assert_same($body, pg_outside_answer($body, 'tr'), 'other bodies keep their bytes: ' . bin2hex($body));
	}
}

// Every door another service's JSON comes in by reads it through the mender.
function test_outside_text_doors()
{
	foreach (array(
		'includes/api/outbound/http.php' => 2,
		'includes/fn/update.php' => 1,
		'includes/api/outbound/webhook_receiver.php' => 1,
		'includes/fn/carrier_webhook.php' => 1,
		'includes/fn/mail_webhook.php' => 1,
		'includes/fn/whatsapp.php' => 1,
		'includes/workspace/flow_web_start.php' => 1,
	) as $file => $times) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, (int) preg_match_all('/= api_http_body\(|pg_outside_(?:json|answer)\(\$(?:body|raw|result)/', str_replace('return pg_outside_answer($body);', '', $source)), $file);
	}
}

function test_outside_text_supplier_feed()
{
	$file = tempnam(sys_get_temp_dir(), 'pgo');
	$feeds = array(
		'xml'  => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><r><p><n>Kalem şık</n></p><p><n>Ay\xC5</n></p><p><n>Silgi ü</n></p></r>",
		'json' => "[{\"n\":\"Kalem şık\"},{\"n\":\"Ay\xC5\"},{\"n\":\"Silgi ü\"}]",
	);

	foreach ($feeds as $format => $feed) {
		file_put_contents($file, $feed);
		pg_assert_same('', pg_supplier_feed_text_ready($file, $format, '', ''));
		$read = pg_supplier_feed_read($file, $format, ($format === 'xml') ? 'r/p' : '', array(), 50);
		pg_assert_same('', $read['error'], $format);
		pg_assert_same(array('Kalem şık', "Ay\xEF\xBF\xBD", 'Silgi ü'), array_column($read['records'], 'n'), $format);
	}

	unlink($file);
}

function test_outside_text_calendar()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php';

	$event = function ($title) {
		return "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nSUMMARY:" . $title . "\r\nDTSTART:20270105T100000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
	};
	$title = function ($text) {
		return ws_ical_vevents($text)[0]['SUMMARY']['value'];
	};

	pg_assert_same('Doğum günü', $title($event("Do\xC4\r\n \x9Fum günü")), 'a letter folded in two is whole again');
	pg_assert_same('Gül Ay' . "\xEF\xBF\xBD", $title($event("Gül Ay\xC5")));
}

function test_outside_text_aras()
{
	require_once PG_FUNCTIONS_DIR . '/includes/shipping/aras.php';

	$answer = '<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><OpResponse><OpResult><Message>Alıcı Mu' . "\xC4" . '</Message></OpResult></OpResponse></s:Body></s:Envelope>';
	$read = pg_label_aras_parse($answer, 'Op');

	pg_assert_same(true, $read['envelope']);
	pg_assert_contains('Alıcı Mu', json_encode($read['result'], JSON_UNESCAPED_UNICODE));
}

// An export from another system is mended before its first reading.
function test_outside_text_import_place()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import.php');

	pg_assert_true(strpos($screen, 'pg_outside_file(pg_import_source_path(') < strpos($screen, 'pg_import_dry_run($new_id'), 'before the check run');
	pg_assert_contains('pg_outside_file(pg_import_source_path(', $screen);
}
