<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail that tells a buyer their payment arrived names the membership
 * that payment opened: the order's receipt went out before it, without the
 * member number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');

function test_craft_brewery_paid_mail_names_the_membership()
{
    $data = array('customer' => 'Ada', 'order_number' => '1009', 'amount' => '$107.17', 'order_url' => '', 'from_name' => 'Brewery');
    $line = 'Member ID: <strong>W7M5</strong> · <a href="https://shop.test/entrance">Open your membership</a>';

    pg_assert_contains($line, pg_order_paid_mail_body($data + array('member_line' => $line)));
    pg_assert_same(pg_order_paid_mail_body($data), pg_order_paid_mail_body($data + array('member_line' => '')), 'an order without a membership reads as before');
}

// Drawn for the buyer's mailbox, as the receipt e-mail is, and in its
// language; the page drawn after it by the same request is a screen again.
function test_craft_brewery_paid_mail_reads_the_receipts_own_line()
{
    $send = pg_test_function_source('pg_order_paid_mail_send');
    pg_assert_true(strpos($send, 'pg_order_paid_mail_member_line(') > strpos($send, 'pg_order_mail_lang($order,'), 'in the language of the order');

    $line = pg_test_function_source('pg_order_paid_mail_member_line');
    pg_assert_contains("pg_order_receipt_audience('customer')", $line);
    pg_assert_contains('pg_order_receipt_audience($audience)', $line);
    pg_assert_contains('pg_order_receipt_notes(', $line);
    pg_assert_contains('pg_order_receipt_member_words(', $line);
}
