<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rich texts of the plain-text order receipt
 * (get_order_receipt_in_plain_text.php): the products' receipt messages and
 * the customers' rich form answers are stored with {path} in their links, and
 * the e-mail printed "contact us ({path}contact-us)". Each link has the
 * site's whole address, in a subfolder too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/php_run.php';

// The receipt's own conversion ($plain_text), run for a site at $path.
function mail_rich_text_test_convert($html, $path)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_receipt_in_plain_text.php');

	if (!preg_match('/\$plain_text = function \(\$html\) \{.*?\n    \};/s', $source, $match)) {
		return 'the receipt has no conversion';
	}

	return pg_test_php_run(
		"define('PATH', " . var_export($path, true) . ");\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'shop.example');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. $match[0] . "\n"
		. 'echo json_encode($plain_text(' . var_export($html, true) . '));'
	);
}

function test_plain_text_receipt_links_have_the_whole_address()
{
	$message = '<p>To cancel, please <a href="{path}contact-us">contact us</a>.</p>';

	foreach (array('/' => 'https://shop.example/contact-us', '/store/' => 'https://shop.example/store/contact-us') as $path => $address) {
		$text = mail_rich_text_test_convert($message, $path);

		if ($text === null) {
			return;
		}

		pg_assert_same('To cancel, please contact us (' . $address . ').', preg_replace('/\s+/', ' ', trim(is_string($text) ? $text : json_encode($text))), $path);
	}
}

// Another site's address, a mail address and the site's own whole one stay.
function test_plain_text_receipt_leaves_whole_addresses()
{
	$message = '<p><a href="https://other.example/a?b=1&amp;c=2">Kılavuz</a> <a href="mailto:help@shop.example">Hilfe für Käufer</a></p>';
	$text = mail_rich_text_test_convert($message, '/store/');

	if ($text === null) {
		return;
	}

	pg_assert_same('Kılavuz (https://other.example/a?b=1&c=2) Hilfe für Käufer (mailto:help@shop.example)', preg_replace('/\s+/', ' ', trim(is_string($text) ? $text : json_encode($text))));
}

// The receipt converts no HTML past it: the message, the product, billing and
// (twice) shipping form's answers, the access sentences and the offers.
function test_plain_text_receipt_converts_every_html_through_it()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_receipt_in_plain_text.php');

	pg_assert_same(1, substr_count($source, 'convert_html_to_text('), 'only the conversion itself calls it');
	pg_assert_same(7, substr_count($source, '$plain_text('), 'texts');
	pg_assert_contains('$plain_text($row[\'order_receipt_message\'])', $source);
}
