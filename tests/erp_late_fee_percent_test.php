<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the percents typed on the Late payment fee card:
 * erp_late_fee_percent_in() (includes/erp/late_fee.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

// Plain figures, with either decimal mark.
function test_erp_late_fee_percent_plain()
{
	pg_assert_same(2.0, erp_late_fee_percent_in('2'));
	pg_assert_same(1.5, erp_late_fee_percent_in('1,5'));
	pg_assert_same(1.5, erp_late_fee_percent_in('1.5'));
}

// The boxes are labelled in percent: a percent sign before or after the
// figure, or a space inside it, is the same rate, not a refusal saying the
// rate is out of range.
function test_erp_late_fee_percent_sign_and_spaces()
{
	pg_assert_same(2.0, erp_late_fee_percent_in('2%'));
	pg_assert_same(2.0, erp_late_fee_percent_in('2 %'));
	pg_assert_same(2.0, erp_late_fee_percent_in('%2'));
	pg_assert_same(1.5, erp_late_fee_percent_in('% 1,5'));
	pg_assert_same(20.0, erp_late_fee_percent_in("20\xC2\xA0%"));
}

// A minus sign, a letter or a bare percent sign is no rate.
function test_erp_late_fee_percent_refused()
{
	pg_assert_same(-1.0, erp_late_fee_percent_in('-2'));
	pg_assert_same(-1.0, erp_late_fee_percent_in('2O'));
	pg_assert_same(-1.0, erp_late_fee_percent_in('%'));
	pg_assert_same(-1.0, erp_late_fee_percent_in('2%%'));
	pg_assert_same(-1.0, erp_late_fee_percent_in('%2%'));
}
