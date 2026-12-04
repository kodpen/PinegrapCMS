<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the ERP dashboard, settings, audit trail,
 * export and numbering: the invoice series length every derived series fits
 * in, the receipts export behind the cash right, the warning when an export
 * reaches its record limit, the audit trail's record kinds and day range.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');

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

function test_erp_hunt_audit_names_every_announced_kind()
{
	$types = erp_audit_object_types();

	foreach (array('edoc', 'quote_template') as $kind) {
		pg_assert_true(isset($types[$kind]), $kind . ' has a label for the filter and the CSV');
	}

	pg_assert_same('erp_inbox_document.php?id=', $types['edoc'][1], 'a received e-invoice opens its inbox page');
	pg_assert_same('', $types['quote_template'][1], 'a quote template has no screen to link');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_audit.php');
	pg_assert_contains("(\$types[\$type][1] !== '')", $screen, 'no link without a screen');
}

function test_erp_hunt_audit_day_range_follows_the_site_time_zone()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	// 2026-07-01 is in summer time (+02:00), whatever the offset of today.
	$bounds = erp_audit_day_bounds('2026-07-01', '2026-07-01');
	pg_assert_same(gmmktime(22, 0, 0, 6, 30, 2026), $bounds['from'], 'the local midnight that starts the day');
	pg_assert_same(gmmktime(22, 0, 0, 7, 1, 2026), $bounds['to'], 'the local midnight that ends it');

	// The day summer time starts has 23 hours.
	$bounds = erp_audit_day_bounds('2026-03-29', '2026-03-29');
	pg_assert_same(23 * 3600, $bounds['to'] - $bounds['from'], 'a short day');

	$bounds = erp_audit_day_bounds('', 'x');
	pg_assert_same(array('from' => 0, 'to' => 0), $bounds, 'nothing given, nothing bound');
	pg_assert_same(0, erp_audit_day_bounds('2026-02-30', '')['from'], 'no such day');

	date_default_timezone_set($zone);
}
