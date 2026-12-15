<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for erp_balance_fc_text() (includes/erp/money.php): the position of an
 * account kept in another currency, written beside its base-currency balance.
 * The figure was written without its sign, so a position running the other way
 * from the base balance read as if it ran the same way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The currency code is left empty throughout: a named foreign currency reads
// its symbol from the currencies table, and the side is what is under test.

// Both figures run the same way: the side beside the base balance covers the
// own-currency figure too, so it carries none of its own.
function test_erp_balance_fc_text_same_side_carries_no_side()
{
	$text = erp_balance_fc_text(10000, 400000, '');

	pg_assert_same(erp_money_out_currency(10000, ''), $text);
}

// The own-currency position runs the other way from the base balance: it says
// its own side rather than borrowing the base one.
function test_erp_balance_fc_text_other_side_names_its_side()
{
	$owes_you = erp_balance_fc_text(10000, -50000, '');
	$you_owe = erp_balance_fc_text(-10000, 50000, '');

	pg_assert_same(erp_money_out_currency(10000, '') . ' ' . lang('owes you'), $owes_you);
	pg_assert_same(erp_money_out_currency(10000, '') . ' ' . lang('you owe'), $you_owe);
}

// A zero base balance shows no side, so a non-zero own-currency figure names
// its own.
function test_erp_balance_fc_text_zero_base_names_its_side()
{
	pg_assert_same(erp_money_out_currency(2500, '') . ' ' . lang('you owe'), erp_balance_fc_text(-2500, 0, ''));
}

// A zero own-currency position has no side to name.
function test_erp_balance_fc_text_zero_position_names_no_side()
{
	pg_assert_same(erp_money_out_currency(0, ''), erp_balance_fc_text(0, -50000, ''));
}
