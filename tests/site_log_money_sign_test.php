<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amounts of the Site Log's lines: the log escapes its text, so
 * an amount in it carries the currency's sign, never the HTML code the
 * currencies table stores (&#8378;).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the checkout and the live shipping rate write with this base currency.
function site_log_money_sign_run($stored, $code)
{
	$lines = array();
	$exit = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/site_log_money_sign_run.php')
		. ' ' . escapeshellarg($stored) . ' ' . escapeshellarg($code) . ' 2>&1', $lines, $exit);
	$parts = explode('@@RESULT@@', implode("\n", $lines));
	$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_same('', trim($parts[0]), $code . ': no warning');
	pg_assert_true(is_array($result), $code . ': the run ends with its result');

	return (array) $result;
}

function test_site_log_money_sign_of_the_checkout_and_the_live_rate()
{
	if (!function_exists('exec')) {
		return;
	}

	foreach (array(array('&#8378;', 'TRY', '₺'), array('&euro;', 'EUR', '€'), array('$', 'USD', '$')) as $currency) {
		list($stored, $code, $sign) = $currency;
		$run = site_log_money_sign_run($stored, $code);
		$money = function ($major) use ($sign) {
			return pg_format_money($major, $sign);
		};

		pg_assert_same(3, count($run['lines']), $code . ': three lines');
		pg_assert_contains('the new total (' . $money(1234.56) . ') was greater than the old total (' . $money(1200.5) . ')', $run['lines'][0], $code);
		pg_assert_contains('contact group (' . $money(50) . ')', $run['lines'][1], $code);
		pg_assert_contains('total rate ' . $money(20) . ', order ID 7', $run['lines'][2], $code);
		pg_assert_same('Box (' . $money(12.5) . ', Cup, Tea), Lamp (' . $money(7.5) . ')', $run['packages'], $code . ': the packages of the address');
		pg_assert_same(0, preg_match('/&(#\d+|\w+);/', implode('', $run['lines']) . $run['packages']), $code . ': no HTML code');
	}
}

// The yen is written without decimals.
function test_site_log_money_sign_of_a_currency_without_decimals()
{
	if (!function_exists('exec')) {
		return;
	}

	$run = site_log_money_sign_run('&yen;', 'JPY');
	pg_assert_contains('contact group (¥50)', $run['lines'][1]);
}

// No log_activity() or pg_log_lang() call names a printer whose answer is HTML.
function test_site_log_money_sign_no_line_takes_html_money()
{
	$html = array('prepare_amount', 'pg_format_money', 'pg_visitor_money', 'prepare_price_for_output', 'local_sale_money', 'base_currency_symbol', 'visitor_currency_symbol');
	$root = PG_FUNCTIONS_DIR;
	$found = array();
	$calls = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		$relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

		if (($file->getExtension() !== 'php') || (strpos($relative, 'data/') === 0) || (strpos($relative, 'includes/local/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		// Only a file that names both is read token by token.
		if (!preg_match('/\b(?:log_activity|pg_log_lang)\s*\(/', $source) || !preg_match('/\b(?:' . implode('|', $html) . ')\b/i', $source)) {
			continue;
		}

		$depth = 0;
		$name = '';

		foreach (token_get_all($source) as $token) {
			$text = is_array($token) ? $token[1] : $token;

			if (is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
				continue;
			}

			if ($depth > 0) {
				$depth += ($text === '(') ? 1 : (($text === ')') ? -1 : 0);

				if (is_array($token) && ($token[0] === T_STRING) && in_array(strtolower($text), $html, true)) {
					$found[] = $relative . ':' . $token[2] . ' ' . $text;
				}
			} elseif (($text === '(') && (($name === 'log_activity') || ($name === 'pg_log_lang'))) {
				$depth = 1;
				$calls++;
			}

			$name = (is_array($token) && ($token[0] === T_STRING)) ? $text : '';
		}
	}

	pg_assert_true($calls > 20, 'the calls are read');
	pg_assert_same(array(), $found);
}
