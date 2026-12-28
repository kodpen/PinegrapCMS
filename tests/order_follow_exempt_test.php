<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An exchange of an order sold partly without tax (includes/fn/order_follow.php):
 * the line that was taxed stays in its member state for the EU VAT report.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_follow_exempt_test_run()
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_follow_exempt_run.php') . ' 2>&1');
	pg_assert_same(0, strpos($text, '@@RESULT@@'), 'the helper ran without a warning: ' . substr($text, 0, 800));

	return json_decode(substr($text, 10), true);
}

function test_order_follow_keeps_the_member_state_of_a_line_taxed_beside_exempt_ones()
{
	$out = order_follow_exempt_test_run();

	pg_assert_same(array('', 'buyer_exempt'), $out['both']['lines'][0], 'the line without tax belongs to no member state');
	pg_assert_same(array('FR', ''), $out['both']['lines'][1], 'the taxed one to France');
	pg_assert_same(1, $out['both']['order']);
	pg_assert_same(0, $out['taxed']['order'], 'an exchange of the taxed line alone is not tax-exempt');
	pg_assert_same(array('FR', ''), $out['taxed']['lines'][0]);
	pg_assert_same(1, $out['exempt']['order']);
	pg_assert_same(array('', 'buyer_exempt'), $out['exempt']['lines'][0]);
}

// A mother pays for her daughter's gown: the order that follows is billed to
// the account the first one named, not to the buyer's own.
function test_order_follow_is_billed_to_the_account_the_first_order_named()
{
	pg_assert_same(array('named' => 31, 'unnamed' => null, 'no column' => null), order_follow_exempt_test_run()['account']);
}
