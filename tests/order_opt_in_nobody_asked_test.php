<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an order on which nobody was asked does not say yes to marketing
 * mail (includes/fn/order_opt_in.php): every place that writes an orders row
 * names orders.opt_in, whose default is 1, and the update step 11.0.466 puts
 * earlier rows right by the same rule.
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
 * Every place that writes an orders row, by a statement or through the insert
 * helper of the orders that follow another, as path:function.
 *
 * @return string[]
 */
function order_opt_in_test_writers()
{
	$places = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|vendor|includes/(local|vendor|lib|migrations))/~', $path)) {
			continue;
		}

		$source = str_replace("\r\n", "\n", (string) file_get_contents($file->getPathname()));

		if (!preg_match_all('/\b(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?orders`?(?![\w`])|\w+_insert\(\'orders\'/i', $source, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found[0] as $match) {
			$line = ltrim(substr($source, (int) strrpos(substr($source, 0, $match[1]), "\n"), 200));

			if (preg_match('~^(\*|//|#|/\*)~', $line) !== 1) {
				$function = preg_match_all('/^function\s+(\w+)\s*\(/m', substr($source, 0, $match[1]), $names) ? end($names[1]) : '';
				$places[] = $path . ':' . $function;
			}
		}
	}

	$places = array_values(array_unique($places));
	sort($places);

	return $places;
}

/** A function's code without its comments, or the whole file's for ''. */
function order_opt_in_test_code($path, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

	if ($function !== '') {
		$source = preg_match('/^function ' . $function . '\(.*?^\}/ms', $source, $found) ? '<?php ' . $found[0] : '';
	}

	$code = '';

	foreach (token_get_all($source) as $token) {
		if (!is_array($token)) {
			$code .= $token;
		} elseif (($token[0] !== T_COMMENT) && ($token[0] !== T_DOC_COMMENT)) {
			$code .= $token[1];
		}
	}

	return $code;
}

function test_order_opt_in_is_named_by_every_writer_of_an_order()
{
	// writer => where its columns are made, and how the column is written there.
	$writers = array(
		'includes/api/outbound/orders.php:mp_order_write' => array('includes/api/outbound/orders.php:mp_order_write', '/^\s*opt_in\s*=\s*0,/m'),
		'includes/fn/ecommerce.php:initialize_order' => array('includes/fn/ecommerce.php:initialize_order', '/INSERT INTO orders \([^)]*\bopt_in\b[^)]*\)/'),
		'includes/fn/form_payments.php:pg_form_payment_order_insert' => array('includes/fn/form_payments.php:pg_form_payment_order_columns', "/'opt_in'\s*=>\s*0,/"),
		'includes/fn/local_order.php:pg_local_order_open' => array('includes/fn/local_order.php:pg_local_order_open', '/^\s*opt_in = 0,/m'),
		'includes/fn/order_follow.php:pg_order_follow_write' => array('includes/fn/order_follow.php:pg_order_follow_columns', "/'opt_in'\s*=>\s*pg_order_opt_in_carried\(/"),
		'includes/fn/subscription_renewal.php:pg_subscription_renewal_order_write' => array('includes/fn/subscription_renewal.php:pg_subscription_renewal_order_write', "/'opt_in'\s*=>\s*pg_order_opt_in_carried\(/"),
		'order_history_reorder.php:' => array('order_history_reorder.php:', '/INSERT INTO orders \([^)]*\bopt_in\b[^)]*\)/'),
	);
	$known = array_keys($writers);
	sort($known);

	pg_assert_same($known, order_opt_in_test_writers(), 'a place that writes an order says here how it writes opt_in');

	foreach ($writers as $writer => $where) {
		list($path, $function) = explode(':', $where[0]);
		pg_assert_same(1, preg_match($where[1], order_opt_in_test_code($path, $function)), $writer . ' names opt_in');
	}
}

function test_order_opt_in_a_cart_that_becomes_a_counter_sale_says_no()
{
	pg_assert_contains("SET type = 'local', opt_in = 0 WHERE", order_opt_in_test_code('includes/local_sale.php', 'local_sale_with_cart'), 'the site\'s cart writer opened it with a yes');
	pg_assert_contains("SET status = 'complete', type = 'local', opt_in = 0,", order_opt_in_test_code('includes/fn/local_order.php', 'pg_local_order_complete'), 'and one opened before the update');
}

/** The step's run, null when PHP cannot be started again or has no SQLite. */
function order_opt_in_test_step()
{
	static $out = false;

	if ($out === false) {
		$out = null;

		if (function_exists('shell_exec') && extension_loaded('pdo_sqlite')) {
			$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_opt_in_step_run.php') . ' 2>&1');
			pg_assert_same(0, strpos($text, '@@RESULT@@'), 'the helper ran without a warning: ' . substr($text, 0, 800));
			$out = json_decode(substr($text, 10), true);
		}
	}

	return $out;
}

function test_order_opt_in_carried_is_the_first_answer_unless_the_address_refused()
{
	if (($out = order_opt_in_test_step()) !== null) {
		pg_assert_same(array(1, 0, 0, 0), $out['carried'], 'a yes; a yes refused since; a no; no first answer');
	}
}

function test_order_opt_in_step_puts_earlier_orders_right()
{
	if (($out = order_opt_in_test_step()) === null) {
		return;
	}

	// 2, 3, 5: placed at a checkout, also where the address refused later.
	// 12, 22: made from a yes. 15: its first order is gone.
	pg_assert_same(array(2, 3, 5, 12, 15, 22), $out['once']['yes'], 'and every other one says no, an exchange of a renewal and what follows it too');
	pg_assert_same('done', $out['once']['place']);
	pg_assert_same(1, count($out['once']['said']));
	pg_assert_contains(' 12', $out['once']['said'][0], 'it says how many it changed');
}

function test_order_opt_in_step_runs_twice_with_the_same_result()
{
	if (($out = order_opt_in_test_step()) === null) {
		return;
	}

	pg_assert_same(array('yes' => $out['once']['yes'], 'asked' => 0, 'said' => array('skipped')), $out['done'], 'a rerun reads nothing');
	pg_assert_same(array('yes' => $out['once']['yes'], 'said' => array('skipped')), $out['again'], 'nor changes anything with its place lost');
	pg_assert_same($out['once']['yes'], $out['slow']['yes'], 'a batch a pass comes to the same');
	pg_assert_same($out['once']['said'], $out['slow']['said'], 'and to the same count');
	pg_assert_true(($out['slow']['passes'] > 5) && ($out['slow']['passes'] < 50), 'over several passes: ' . $out['slow']['passes']);
}
