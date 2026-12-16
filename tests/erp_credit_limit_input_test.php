<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for reading the credit limit typed on the ERP account form
 * (includes/erp/credit.php, erp_credit_limit_text_valid()). The form fills
 * the box with the limit in the site's number format
 * (erp_credit_input_value()); where that format groups thousands with a
 * space, the group mark is a no-break space, and the form's check refused
 * the figure it had written itself: an account with a limit of 12 500,00
 * could not be saved again without retyping the limit.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit.php');

// A limit grouped with a no-break space, as the form writes it on a site
// whose figures read 1 234,56, passes the check and reads as written.
function test_erp_credit_limit_text_valid_no_break_space_group()
{
	$typed = number_format(12500, 2, ',', "\u{00A0}");

	pg_assert_true(erp_credit_limit_text_valid($typed));
	pg_assert_same(1250000, erp_kurus($typed));
}

// The other site formats and a plain space still pass.
function test_erp_credit_limit_text_valid_other_formats()
{
	pg_assert_true(erp_credit_limit_text_valid('12.500,00'));
	pg_assert_true(erp_credit_limit_text_valid('12,500.00'));
	pg_assert_true(erp_credit_limit_text_valid('12 500,00'));
	pg_assert_true(erp_credit_limit_text_valid('12500'));
}

// Letters, a minus and a currency sign are still refused.
function test_erp_credit_limit_text_valid_refusals()
{
	pg_assert_false(erp_credit_limit_text_valid('12abc'));
	pg_assert_false(erp_credit_limit_text_valid('-500'));
	pg_assert_false(erp_credit_limit_text_valid('€500'));
	pg_assert_false(erp_credit_limit_text_valid(''));
}
