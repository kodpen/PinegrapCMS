<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the due date a stored invoice draft keeps when it is saved again
 * (erp_invoice_due_date_redated(), includes/erp/invoice_manual.php): one the
 * payment term worked out follows a new account as it follows a new date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');

// Stored for an account with a 30-day term on 1/11 (due 1/12); the account
// is changed to one with a 60-day term, the date kept: the box still shows
// the worked-out 1/12, which now follows the new term (31/12).
function test_erp_manual_invoice_due_follows_a_new_account()
{
	pg_assert_same('2026-12-31', erp_invoice_due_date_redated('2026-11-01', '2026-12-01', '2026-11-01', '2026-12-01', '2026-12-01', '2026-12-31'),
		'a worked-out due date follows the new account\'s term');
	pg_assert_same('2026-12-10', erp_invoice_due_date_redated('2026-11-01', '2026-12-10', '2026-11-01', '2026-12-01', '2026-12-01', '2026-12-31'),
		'a due date typed now stays');
	pg_assert_same('2026-12-05', erp_invoice_due_date_redated('2026-11-01', '2026-12-05', '2026-11-01', '2026-12-05', '2026-12-01', '2026-12-31'),
		'a due date typed before stays');
	pg_assert_same('2026-12-01', erp_invoice_due_date_redated('2026-11-01', '2026-12-01', '2026-11-01', '2026-12-01', '2026-12-01', '2026-12-01'),
		'the same account and date change nothing');
}
