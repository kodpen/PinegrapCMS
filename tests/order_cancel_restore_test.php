<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order's cancel and its Restore (includes/fn/ecommerce.php,
 * cancel_order.php): the restore's one guarded statement, the gift card part
 * named in base money, the refund lines in the order's own currency, the
 * gift card note's languages and the customer door's audit row and log line.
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
 * Code without its comments.
 *
 * @param string $code
 * @return string
 */
function pg_test_order_cancel_code($code)
{
	return implode('', array_map('pg_test_source_text', pg_test_source_tokens($code)));
}

// The restore moves the order and clears the cancellation's bookkeeping in
// the statement that checks it is still cancelled: a cancel landing between
// two statements lost its date, reason and refund flag.
function test_order_restore_sql_one_guarded_statement()
{
	$sql = pg_order_restore_sql(42, 'complete', true, true);

	pg_assert_same(1, substr_count($sql, 'UPDATE orders'), 'one statement');
	pg_assert_contains("WHERE id = '42' AND status = 'cancelled'", $sql, 'only a cancelled order moves');
	pg_assert_contains("status = 'complete'", $sql, 'the status asked for');
	pg_assert_contains('cancelled_at = NULL', $sql, 'the date is cleared');
	pg_assert_contains("cancellation_reason = ''", $sql, 'the reason is cleared');
	pg_assert_contains("refund_status = IF(refund_status = 'refunded', refund_status, '')", $sql, 'a refund that went through stays');
	pg_assert_contains('last_modified_timestamp = UNIX_TIMESTAMP()', $sql, 'the change carries its stamp');

	pg_assert_contains("status = 'exported'", pg_order_restore_sql(42, 'exported', true, true), 'exported');
	pg_assert_contains("status = 'complete'", pg_order_restore_sql(42, 'junk', true, true), 'anything else is complete');

	$bare = pg_order_restore_sql(7, 'complete', false, false);
	pg_assert_true(strpos($bare, 'cancelled_at') === false, 'no cancel columns on an old schema');
	pg_assert_true(strpos($bare, 'refund_status') === false, 'no refund columns on an old schema');
}

function test_order_restore_uses_one_statement()
{
	$code = pg_test_order_cancel_code(pg_test_function_source('pg_order_restore_cancelled_locked'));

	pg_assert_contains('db(pg_order_restore_sql(', $code, 'the restore runs the guarded statement');
	pg_assert_same(0, substr_count($code, 'UPDATE orders'), 'no second UPDATE of the order');
}

// What gift cards paid, named in base money (what the cards hold) at the
// order's rate; an order in the base currency as it is, an unknown rate as
// it is.
function test_order_gift_card_owed_base()
{
	pg_assert_same(2500, pg_order_gift_card_owed_base(array('charged_currency' => '', 'charged_rate' => 0), 2500), 'base order');
	pg_assert_same(35500, pg_order_gift_card_owed_base(array('charged_currency' => 'EUR', 'charged_rate' => '35.5'), 1000), 'EUR order at its rate');
	pg_assert_same(1000, pg_order_gift_card_owed_base(array('charged_currency' => 'EUR', 'charged_rate' => 0), 1000), 'unknown rate');
	pg_assert_same(0, pg_order_gift_card_owed_base(array(), 0), 'nothing owed');
}

// A bulk cancel of a base order and a EUR order adds the gift card parts in
// base money, not the two figures in different units.
function test_order_bulk_cancel_gift_card_sum_in_base()
{
	$groups = pg_order_bulk_cancel_refunds(array(
		array('order' => array('id' => 1, 'order_number' => '1001', 'payment_method' => 'Credit/Debit Card', 'total' => 0, 'refunded_amount' => 0, 'paid_at' => 1, 'gift_card_owed' => 2000), 'refund_status' => 'manual_required'),
		array('order' => array('id' => 2, 'order_number' => '1002', 'payment_method' => 'Credit/Debit Card', 'total' => 0, 'refunded_amount' => 0, 'paid_at' => 1, 'gift_card_owed' => 1000, 'charged_currency' => 'EUR', 'charged_rate' => '35.5'), 'refund_status' => 'manual_required'),
	));

	pg_assert_same(array('1001', '1002'), $groups['gift_card'], 'both orders named');
	pg_assert_same(37500, $groups['gift_card_amount'], '20.00 base and 10.00 EUR at 35.5');
}

// The REFUND ACTION REQUIRED line names the payment money in the currency the
// order was charged in, not the base symbol.
function test_order_cancel_manual_refund_line_in_order_currency()
{
	$code = pg_test_order_cancel_code(pg_test_function_source('process_order_cancellation_locked'));
	$start = strpos($code, "elseif (\$payment_plan['action'] === 'manual')");
	$end = strpos($code, 'pg_order_gift_card_refund_line(', (int) $start);
	pg_assert_true(($start !== false) && ($end !== false), 'manual branch found');
	$manual = substr($code, (int) $start, (int) $end - (int) $start);

	pg_assert_contains("pg_order_money(\$order, \$payment_plan['remaining'])", $manual, 'remaining in the order\'s currency');
	pg_assert_contains("pg_order_money(\$order, \$payment_plan['refunded'])", $manual, 'refunded before in the order\'s currency');
	pg_assert_true(strpos($manual, 'pg_order_log_money(') === false, 'no base symbol');
}

// The gift card note is written in the site's software language, which the
// restore reads besides the current language and Turkish.
function test_order_cancel_gift_card_note_languages()
{
	pg_assert_same(array('tr'), pg_gift_card_cancel_note_languages('en', 'en'), 'English site: Turkish besides the source');
	pg_assert_same(array('de', 'tr'), pg_gift_card_cancel_note_languages('de', 'de'), 'German panel and site');
	pg_assert_same(array('tr', 'de'), pg_gift_card_cancel_note_languages('tr', 'de'), 'Turkish panel, German site');
	pg_assert_same(array('tr'), pg_gift_card_cancel_note_languages('', ''), 'nothing known');

	$code = pg_test_order_cancel_code(pg_test_function_source('process_order_cancellation_locked'));
	pg_assert_contains("\$cancel_note = pg_log_lang(array(\n                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. It had no expiration date.'", $code, 'no date note in the software language');
	pg_assert_contains("\$cancel_note = pg_log_lang(array(\n                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. Its expiration date was {var:2}.'", $code, 'dated note in the software language');
}

// The customer door records the cancel on the order's history, as the bulk
// cancel, the order screen and the API do, and its refusal names the order
// by its number.
function test_cancel_order_door_audit_and_log()
{
	$code = pg_test_order_cancel_code(pg_test_read_source(PG_FUNCTIONS_DIR . '/cancel_order.php'));

	pg_assert_contains("\$audit_before = pg_audit_fetch('orders', \$order_id);", $code, 'the row is read before');
	pg_assert_contains("pg_audit_record('cancel', 'orders', \$order_id, \$audit_before);", $code, 'the cancel is recorded');
	pg_assert_true(strpos($code, "'vars' => array(\$order_id))));") === false, 'the refusal line does not name the row id');
	pg_assert_contains('pg_order_gift_card_owed_base($cancelled_order, ', $code, 'the gift card notice in base money');
}
