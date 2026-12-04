<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the ERP dashboard, settings, audit trail,
 * export and numbering: the invoice series length every derived series fits
 * in, the receipts export behind the cash right, the warning when an export
 * reaches its record limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/export.php');

function test_erp_hunt_series_leaves_room_for_the_derived_series()
{
	pg_assert_true(erp_series_input_valid('PGF'), 'three letters');
	pg_assert_true(erp_series_input_valid('ABCD1234'), 'eight characters');
	pg_assert_true(erp_series_input_valid(''), 'empty is for the caller to judge');
	pg_assert_false(erp_series_input_valid('ABCDEFGHI'), 'nine: its purchase return series (+AI) would not fit ten');
	pg_assert_false(erp_series_input_valid('ABCDEFGHIJ'), 'ten');
	pg_assert_false(erp_series_input_valid('PGF-1'), 'no dash');
	pg_assert_false(erp_series_input_valid('ÇGF'), 'Latin letters only');
	pg_assert_true(strlen(str_repeat('A', ERP_SERIES_MAX_LENGTH) . 'AI') <= 10, 'the longest derived series fits the column');
}

function test_erp_hunt_receipts_export_needs_the_cash_right()
{
	pg_assert_false(erp_export_profile_allowed(array('id' => 'csv_receipts', 'entity' => 'receipts'), false), 'receipts without the cash right');
	pg_assert_true(erp_export_profile_allowed(array('id' => 'csv_receipts', 'entity' => 'receipts'), true), 'receipts with it');
	pg_assert_true(erp_export_profile_allowed(array('id' => 'csv_invoices', 'entity' => 'invoices'), false), 'invoices need no cash right');
	pg_assert_true(erp_export_profile_allowed(array('id' => 'csv_accounts', 'entity' => 'accounts'), false), 'accounts need no cash right');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_export.php');
	pg_assert_contains('erp_export_profile_allowed($profile, $can_cash)', $screen, 'a posted receipts profile is refused');
	pg_assert_contains('erp_export_profile_allowed($definition, $can_cash)', $screen, 'the choice is not offered');
}

function test_erp_hunt_export_says_when_it_reached_its_limit()
{
	pg_assert_same('', erp_export_limit_warning(0), 'an empty run');
	pg_assert_same('', erp_export_limit_warning(ERP_EXPORT_MAX_ROWS - 1), 'under the limit');
	pg_assert_contains('first', erp_export_limit_warning(ERP_EXPORT_MAX_ROWS), 'at the limit the rest may be missing');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/export.php');
	pg_assert_contains('erp_export_limit_warning(count($records))', $source, 'the build reports it');
}
