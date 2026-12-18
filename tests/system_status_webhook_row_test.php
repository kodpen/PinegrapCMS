<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a subscription reads in the System Status Webhooks tile
 * (pg_system_status_webhook_row() in includes/fn/system_status.php): a row
 * counts as active only when the dispatcher would send to it, so an
 * application that is switched off, gone or past its expiry date takes the
 * row out of the active count.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

function test_system_status_webhook_row_active_app_without_expiry()
{
	pg_assert_same('active', pg_system_status_webhook_row('active', 'active', 0, 1000));
}

function test_system_status_webhook_row_active_app_expiring_later()
{
	pg_assert_same('active', pg_system_status_webhook_row('active', 'active', 2000, 1000));
}

function test_system_status_webhook_row_expiry_this_second_still_works()
{
	pg_assert_same('active', pg_system_status_webhook_row('active', 'active', 1000, 1000));
}

function test_system_status_webhook_row_expired_app_is_not_active()
{
	pg_assert_same('expired', pg_system_status_webhook_row('active', 'active', 999, 1000));
}

function test_system_status_webhook_row_expiry_read_as_string()
{
	// mysqli hands the column over as a string.
	pg_assert_same('expired', pg_system_status_webhook_row('active', 'active', '999', 1000));
	pg_assert_same('active', pg_system_status_webhook_row('active', 'active', '0', 1000));
}

function test_system_status_webhook_row_switched_off_app()
{
	pg_assert_same('no_application', pg_system_status_webhook_row('active', 'disabled', 0, 1000));
}

function test_system_status_webhook_row_deleted_app()
{
	// LEFT JOIN with no application row: both columns null.
	pg_assert_same('no_application', pg_system_status_webhook_row('active', null, null, 1000));
}

function test_system_status_webhook_row_failing_and_stopped_come_first()
{
	pg_assert_same('failing', pg_system_status_webhook_row('failing', 'active', 999, 1000));
	pg_assert_same('stopped', pg_system_status_webhook_row('disabled', 'active', 999, 1000));
	pg_assert_same('stopped', pg_system_status_webhook_row('disabled', null, null, 1000));
}
