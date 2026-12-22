<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every module under includes/fn/ starts with the gate that stops it when it
 * is requested as a URL: functions.php (or a test, tool or entry point that
 * defines PG_FUNCTIONS_DIR) is the only way in.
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

function test_fn_modules_carry_the_gate()
{
	$missing = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php') as $file) {
		$code = (string) pg_test_read_source($file);

		// The gate stops the file before it declares or defines anything.
		$gate = strpos($code, "defined('PG_FUNCTIONS_DIR')");
		$first = preg_match('~^\s*(?:function|define|const|class|if \(!defined\(\'PG_(?!FUNCTIONS_DIR)|require)~m', $code, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($code);

		if ($gate === false || $gate > $first) {
			$missing[] = basename($file);
		}
	}

	pg_assert_same(array(), $missing, 'includes/fn/ modules without the PG_FUNCTIONS_DIR gate');
}

// The explorer helper at the root is included by panel screens, api.php
// actions and the external API, never requested itself; opened by URL it
// stops at the gate instead of failing on its first require of an explorer
// file (PG_FUNCTIONS_DIR undefined).
function test_view_folder_and_files_helper_carries_the_gate()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$gate = strpos($code, "if (!defined('PG_FUNCTIONS_DIR')) {\n    exit;\n}");
	$first = preg_match('~^\s*(?:function|define|const|class|require)~m', $code, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($code);

	pg_assert_true($gate !== false, 'view_folder_and_files_f.php has the gate');
	pg_assert_true($gate < $first, 'the gate comes before any function or require');
}
