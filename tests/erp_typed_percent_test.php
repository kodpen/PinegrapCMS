<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A rate typed in a line of the invoice, quote and purchase order editors
 * (VAT, second tax, discount, campaign discount) with its percent sign
 * before the figure, the way Turkish writes it (%18) and the way the ERP
 * prints a rate in Turkish (erp_percent_text()). The server's check,
 * erp_typed_number_ok() (includes/erp/money.php), and the editor's twin,
 * typedOk() (assets/js/erp_invoice_editor.js, run here under Node), took
 * a sign after the figure only: %18 was refused, the save answered "the
 * VAT rate must be between 0 and 100" and the preview counted the line as
 * empty.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

// What a box may hold, and whether it is read: the same list for both twins.
function erp_typed_percent_test_cases()
{
	return array(
		array('18', true),
		array('18%', true),
		array('%18', true),
		array('% 18', true),
		array("%\u{00A0}1,5", true),
		array('%0,5', true),
		array('20 %', true),
		array('', true),
		array('%', false),
		array('%%18', false),
		array('18%%', false),
		array('%18%', false),
		array('-%18', false),
		array('%-18', false),
		array('%,', false),
		array('%1O', false),
	);
}

function erp_typed_percent_test_function()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	return preg_match('/\n    function typedOk\(.*?\n    }\n/s', $source, $match) ? $match[0] : '';
}

// Runs typedOk() under Node over each text; null without Node.
function erp_typed_percent_test_run(array $texts)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerp');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, erp_typed_percent_test_function() . "\n"
		. 'var texts = ' . json_encode($texts) . ";\n"
		. 'console.log(JSON.stringify(texts.map(function (t) { return typedOk(t); })));' . "\n");

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$json = json_decode(implode("\n", $out), true);

	return is_array($json) ? $json : array();
}

function test_erp_typed_percent_server_takes_a_sign_before_or_after()
{
	foreach (erp_typed_percent_test_cases() as $case) {
		pg_assert_same($case[1], erp_typed_number_ok($case[0]), var_export($case[0], true));
	}
}

// The reader behind the check drops the sign: %18 is a rate of 18.
function test_erp_typed_percent_reads_as_the_rate()
{
	pg_assert_same(18.0, erp_fx_rate_in_for_test('%18'));
	pg_assert_same(1.5, erp_fx_rate_in_for_test('% 1,5'));
}

// erp_fx_rate_in() lives in fx.php, which needs the database helpers; the
// editor's save reads a rate box with it. Loaded only for this check.
function erp_fx_rate_in_for_test($text)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

	return erp_fx_rate_in($text);
}

function test_erp_typed_percent_editor_function_exists()
{
	pg_assert_true(erp_typed_percent_test_function() !== '', 'the editor script has typedOk()');
}

function test_erp_typed_percent_editor_matches_the_server()
{
	$cases = erp_typed_percent_test_cases();
	$result = erp_typed_percent_test_run(array_column($cases, 0));

	if ($result === null) {
		return;
	}

	pg_assert_same(array_column($cases, 1), $result, 'the editor takes what the server takes');
}
