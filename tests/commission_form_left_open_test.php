<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Commission and Edit Recurring Commission Profile saved after
 * the order's cancellation moved the record (includes/fn/commission_list.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

function test_a_commission_status_nobody_chose_is_not_written()
{
	pg_assert_same('keep', pg_commission_opened_step('payable', 'payable', 'ineligible'));
	pg_assert_same('keep', pg_commission_opened_step('payable', 'payable', 'payable'));
}

function test_a_commission_status_chosen_over_a_moved_one_is_asked_again()
{
	pg_assert_same('moved', pg_commission_opened_step('paid', 'payable', 'ineligible'));
	pg_assert_same('save', pg_commission_opened_step('paid', 'payable', 'payable'));
	pg_assert_same('save', pg_commission_opened_step('payable', null, 'ineligible'));
}

function test_a_recurring_switch_left_as_drawn_is_not_written()
{
	pg_assert_same('', pg_recurring_commission_enabled_sql('1', '1', true));
	pg_assert_same('', pg_recurring_commission_enabled_sql('', '0', true));
}

function test_a_recurring_switch_moved_here_clears_the_cancellation_mark()
{
	pg_assert_same('enabled = 0, disabled_by_cancel = 0,', pg_recurring_commission_enabled_sql('', '1', true));
	pg_assert_same('enabled = 1,', pg_recurring_commission_enabled_sql('1', '0', false));
	pg_assert_same('enabled = 1, disabled_by_cancel = 0,', pg_recurring_commission_enabled_sql('1', null, true));
}
