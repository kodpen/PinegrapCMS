<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tests and the tools use invented numbers of one form: a Turkish mobile
 * number shows at a glance that it is made up, and the sample bounce mails
 * name servers of the documentation ranges only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// How many Turkish mobile numbers of a text do not read as made up. One that
// does has, after its operator's three digits, three equal digits or three
// that count up or down.
function _invented_numbers_plain($text)
{
	preg_match_all('/(?<!\d)(?:\+?90|0)[ (]*5[03-5]\d[ )-]*(\d{3})[ -]*(\d{2})[ -]*(\d{2})(?!\d)/', $text, $found, PREG_SET_ORDER);
	$plain = 0;

	foreach ($found as $number) {
		$digits = $number[1] . $number[2] . $number[3];

		if (!preg_match('/(\d)\1\1|012|123|234|345|456|567|678|789|987|876|765|654|543|432|321|210/', $digits)) {
			$plain++;
		}
	}

	return $plain;
}

// The addresses of a text that are neither private nor of a range kept for
// documentation.
function _invented_numbers_public_ips($text)
{
	preg_match_all('/(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?![\d.])/', $text, $found);

	return count(array_filter($found[0], function ($ip) {
		return (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false)
			&& !preg_match('/^(192\.0\.2|198\.51\.100|203\.0\.113)\./', $ip);
	}));
}

function test_invented_numbers_mobile_numbers_read_as_made_up()
{
	$root = dirname(__DIR__);

	foreach (array('tests', 'tools') as $folder) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
			if (!in_array(strtolower($file->getExtension()), array('php', 'js', 'json', 'csv', 'txt', 'xml', 'eml', 'html', 'sh'), true)) {
				continue;
			}

			$plain = _invented_numbers_plain((string) file_get_contents($file->getPathname()));

			if ($plain) {
				pg_assert_same(0, $plain, substr($file->getPathname(), strlen($root) + 1) . ': write a mobile number as 0555 555 55 55, counting up in the last digits');
			}
		}
	}

	pg_assert_same(0, _invented_numbers_plain("'0555 555 55 55', '+905555555556', '0532 111 22 33', '905321234567'"), 'numbers of the form');
	pg_assert_same(3, _invented_numbers_plain("'0532 1" . "02 03 04', '+90 (532) 1" . "02-03-04', '905321" . "020304'"), 'numbers that are not');
}

function test_invented_numbers_sample_mails_use_documentation_addresses()
{
	$files = (array) glob(__DIR__ . '/fixtures/mail_dsn/*.eml');
	pg_assert_true(count($files) > 0, 'the samples are read');

	foreach ($files as $path) {
		pg_assert_same(0, _invented_numbers_public_ips((string) file_get_contents($path)), basename($path) . ': use an address of 192.0.2.0/24, 198.51.100.0/24 or 203.0.113.0/24');
	}

	pg_assert_same(1, _invented_numbers_public_ips('8.8.8.8 192.0.2.1 10.0.0.1'), 'a public address is seen');
}
