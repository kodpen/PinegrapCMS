<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the order returns and refunds
 * (includes/fn/returns.php): what the customer's mails promise, and what the
 * refund and its screens read.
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

// The approval mail says "tell us on your order page" only to a customer who
// has one: the switch is on and the order belongs to an account. A guest
// order (user_id 0) has no order page to sign in to (order_return.php
// answers only the signed-in owner).
function test_returns_hunt_mail_can_mark_sent()
{
	pg_assert_true(pg_return_mail_can_mark_sent(true, 12), 'account, switch on');
	pg_assert_false(pg_return_mail_can_mark_sent(true, 0), 'guest order');
	pg_assert_false(pg_return_mail_can_mark_sent(true, '0'), 'guest order, as the column reads');
	pg_assert_false(pg_return_mail_can_mark_sent(false, 12), 'switch off');
	pg_assert_false(pg_return_mail_can_mark_sent(true, null), 'order gone');
}

// The decision mail passes the order's owner to the rule.
function test_returns_hunt_decision_mail_reads_owner()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$start = strpos($source, 'function pg_return_send_decision_mail(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("pg_return_mail_can_mark_sent(pg_returns_customer_enabled(), \$context['user_id'])", $body, 'owner read');
}
