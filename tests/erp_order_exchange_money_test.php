<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the refund step of an order whose return paid an exchange order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

defined('PG_ERP_ENTRY') || define('PG_ERP_ENTRY', true);
require_once PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php';

// Two lines of 120.00, both sent back: one refunded, one exchanged.
function test_the_exchanged_part_of_a_first_order_is_not_owed_back()
{
    $owed = 24000 - 0 - 12000 - erp_order_exchange_shift(12000, 0, 0, 0, 24000, 12000, false);
    pg_assert_same(0, $owed, 'the refunded line went back, the exchanged line paid the new order');
}

function test_a_refund_still_owed_is_not_hidden_while_the_exchange_has_no_return_invoice()
{
    // The invoice gave back the refunded line alone, 120.00 is still its worth.
    $owed = 24000 - 12000 - 0 - erp_order_exchange_shift(12000, 0, 0, 0, 12000, 12000, false);
    pg_assert_same(12000, $owed);
}

function test_a_receipt_moved_to_the_new_invoice_is_not_taken_off_twice()
{
    pg_assert_same(0, erp_order_exchange_shift(12000, 12000, 0, 0, 12000, 0, false), 'the first order');
    pg_assert_same(0, erp_order_exchange_shift(0, 0, 12000, 12000, 0, 0, false), 'the exchange order');
}

function test_the_exchange_order_counts_what_the_return_paid()
{
    // 12.00 came in for a total of 132.00, all of it returned.
    pg_assert_same(13200, 1200 - 0 - erp_order_exchange_shift(0, 0, 12000, 0, 13200, 0, false));
}

function test_a_cancelled_exchange_order_gives_the_money_back_to_the_first_order()
{
    // The receipt still stands on the exchange order's returned invoice.
    pg_assert_same(12000, 0 - erp_order_exchange_shift(0, 12000, 0, 0, 12000, 0, false), 'the first order owes it');
    pg_assert_same(1200, 13200 - erp_order_exchange_shift(0, 0, 0, 12000, 13200, 0, false), 'the exchange order owes the difference alone');
}

function test_a_cancelled_invoice_is_worth_nothing_so_the_whole_part_counts()
{
    pg_assert_same(12000, erp_order_exchange_shift(12000, 0, 0, 0, 0, 0, true));
}
