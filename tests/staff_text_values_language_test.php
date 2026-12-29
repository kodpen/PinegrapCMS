<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amounts, dates and numbers in a text staff read later (Site Log, bell)
 * are written as the panel writes them, also when the request that writes the
 * text draws a page in another language.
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

/**
 * What an order's texts say on a shop's German page with an English panel, in
 * another process: a request's language constants cannot be taken back.
 *
 * @return array|null null where a process cannot be started
 */
function staff_text_values_language_run()
{
	if (!function_exists('exec')) {
		return null;
	}

	$code = '
		error_reporting(E_ALL);
		set_error_handler(function ($no, $message) { throw new ErrorException($message); });
		$dir = $argv[1];
		$_SERVER["SCRIPT_NAME"] = "/pinegrap/submit_order.php";
		$_SERVER["SCRIPT_FILENAME"] = "";
		define("PG_FUNCTIONS_DIR", $dir);
		define("SOFTWARE_LANGUAGE", "en");
		define("TRANSLATION_SOURCE_LANGUAGE", "de");
		define("TRANSLATION_SOURCE_CHOSEN", true);
		define("BASE_CURRENCY_SYMBOL", "$");
		define("BASE_CURRENCY_CODE", "USD");
		function waf_script_name() { return "submit_order.php"; }
		require $dir . "/functions.php";
		require_once $dir . "/includes/fn/order_completion.php";
		require_once $dir . "/includes/fn/order_currency.php";
		pg_visitor_request(true);

		// The function as it is, its two writers kept in memory.
		$source = file_get_contents($dir . "/includes/fn/order_completion.php");
		$source = str_replace("\r\n", "\n", $source);
		$start = strpos($source, "function pg_order_complete_announce(");
		$body = substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
		$seen = array();
		function seen_log($text) { $GLOBALS["seen"]["log"] = $text; }
		function seen_bell($row) { $GLOBALS["seen"]["bell"] = $row["order_total"]; }
		eval(str_replace(array("pg_order_complete_announce(", "log_activity(", "create_notification("), array("seen_announce(", "seen_log(", "seen_bell("), $body));
		seen_announce(7, "1042", 123456, array("first_name" => "Ada", "last_name" => "Byron", "email_address" => "ada@example.com"));

		$seen["page"] = pg_format_money(1234.56, "$");
		$seen["cards"] = pg_order_gift_card_refund_line("1042", array(array("code" => "1234567812345678", "amount" => 123456, "givex" => 0, "gift_card_id" => 3)));
		$seen["line"] = pg_order_log_money(123456);
		$seen["mail"] = pg_order_base_money_text(123456);
		echo json_encode($seen);';
	$lines = array();
	$status = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $lines, $status);

	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(($status === 0) && is_array($out), 'the request ran: ' . implode(' ', $lines));

	return is_array($out) ? $out : null;
}

function test_staff_text_values_language_of_a_new_order()
{
	$out = staff_text_values_language_run();

	if ($out === null) {
		return;
	}

	pg_assert_contains('1.234,56', $out['page'], 'the page writes German figures');
	pg_assert_same('$1,234.56', $out['bell'], 'the bell row');
	pg_assert_same('Order was completed (1042, $1,234.56, Ada Byron, ada@example.com).', $out['log'], 'the site log');
	pg_assert_same('$1,234.56', $out['line'], 'every line that prints base money');
	pg_assert_contains('Gift cards paid $1,234.56 of it', $out['cards'], 'the total of the cards');
	pg_assert_contains('(#3) $1,234.56.', $out['cards'], 'and each card');
	pg_assert_same($out['page'], $out['mail'], 'a customer\'s mail keeps their figures');
}

/**
 * The pg_log_lang() calls that word a figure or a date before the panel's
 * language is held: [line, printer].
 *
 * @param string $source
 * @return array
 */
function staff_text_values_language_wrong($source)
{
	$printers = array('pg_order_money', 'pg_money_text', 'pg_format_money', 'pg_format_number', 'pg_order_base_money_text', 'pg_refund_elsewhere_money',
		'pg_refund_elsewhere_names', 'erp_money_out', 'erp_money_out_currency', 'ws_order_money_out', 'ws_money_out', 'prepare_form_data_for_output',
		'convert_bytes_to_string', 'get_absolute_time', 'pg_stock_waiting_sentence', 'pg_stock_put_back_note_text');
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$wrong = array();
	$depth = 0;
	$call = null;
	$held = null;

	foreach ($tokens as $i => $token) {
		if ($token === '(') {
			$depth++;
		} elseif ($token === ')') {
			$depth--;
			$held = ($held === $depth) ? null : $held;
			$call = ($call === $depth) ? null : $call;
		} elseif (is_array($token) && ($token[0] === T_STRING) && (($tokens[$i + 1] ?? '') === '(')
			&& !(is_array($tokens[$i - 1] ?? '') && ($tokens[$i - 1][0] === T_FUNCTION))) {
			if (($token[1] === 'pg_staff_lang') && ($held === null)) {
				$held = $depth;
			} elseif (($token[1] === 'pg_log_lang') && ($call === null) && ($held === null)) {
				$call = $depth;
			} elseif (($call !== null) && ($held === null) && in_array($token[1], $printers, true)) {
				$wrong[] = array($token[2], $token[1]);
			}
		}
	}

	return $wrong;
}

function test_staff_text_values_language_reader()
{
	$source = "<?php\nlog_activity(pg_log_lang(array('string' => 'a', 'vars' => array(pg_order_money(\$o, 1)))));\n"
		. "log_activity(pg_log_lang(array('string' => 'a', 'vars' => array(pg_staff_lang(function () { return pg_order_money(\$o, 1); }), pg_format_number(2)))));\n"
		. "log_activity(pg_staff_lang(function () { return pg_log_lang(array('vars' => pg_format_number(2))); }));\n\$x = pg_format_number(3);\n"
		. "log_activity(pg_log_lang(array('string' => 'a', 'vars' => array(pg_order_log_money(1)))));\n";

	pg_assert_same(array(array(2, 'pg_order_money'), array(3, 'pg_format_number')), staff_text_values_language_wrong($source));
}

function test_staff_text_values_language_lines()
{
	$found = array();
	$calls = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$relative = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if (($file->getExtension() !== 'php') || (strpos($relative, 'data/') === 0) || (strpos($relative, 'includes/local/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		// Closing a remainder is pressed on a panel screen, which has no other language.
		if (($relative === 'includes/erp/remainder.php') || (strpos($source, 'pg_log_lang(') === false)) {
			continue;
		}

		$calls++;

		foreach (staff_text_values_language_wrong($source) as $wrong) {
			$found[] = $relative . ':' . $wrong[0] . ' ' . $wrong[1];
		}
	}

	pg_assert_true($calls > 20, 'the calls are read');
	pg_assert_same(array(), $found, 'a figure or a date in pg_log_lang() stands in pg_staff_lang()');
}
