<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order receipt whose page was deleted: the page draws an empty
 * body, so the receipt goes out as plain text instead of blank
 * (pg_order_mail_page_exists(), pg_order_complete_receipt()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_order_mail_page_exists() in a PHP process of its own on a fake
// database that has page 5 alone; null when PHP cannot be started.
function order_receipt_page_deleted_run()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgrcppg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. <<<'PHP'
$logged = array();
function db_value($sql) { return (strpos($sql, "page_id = '5'") !== false) ? 1 : 0; }
function pg_log_lang($text) { return $text['vars'][0]; }
function log_activity($text, $user = '') { $GLOBALS['logged'][] = $text; }
require PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php';
echo json_encode(array(
	pg_order_mail_page_exists(5, 'live'),
	pg_order_mail_page_exists('5', 'as stored'),
	pg_order_mail_page_exists(77, 'Order #77'),
	pg_order_mail_page_exists(0, 'none set'),
	$logged,
));
PHP
	);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_order_mail_page_exists()
{
	$answers = order_receipt_page_deleted_run();

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, array('Order #77', 'none set')), $answers, 'a deleted page is told of in the log, by the e-mail\'s name');
}

function test_order_receipt_of_a_deleted_page_is_plain_text()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$start = (int) strpos($source, "\nfunction pg_order_complete_receipt(");
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$asked = strpos($body, "pg_order_mail_page_exists(\$receipt['page_id'] ?? 0");
	$plain = strpos($body, "\$format = 'plain_text';");
	pg_assert_true(($asked !== false) && ($plain !== false) && ($asked < $plain), 'the format falls back');
	// Whatever the format: a page that throws turns the receipt to plain text later.
	pg_assert_same(1, preg_match("/\n    if \(function_exists\('pg_tr_text'\)\) \{\s*\\\$header = pg_tr_text\(\\\$header\);\s*\\\$footer = pg_tr_text\(\\\$footer\);/", $body), 'the header and footer are translated for every format');
	pg_assert_true($plain < strpos($body, 'foreach (pg_order_receipt_copies('), 'and before a copy is drawn');
}
