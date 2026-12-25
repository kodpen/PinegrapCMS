<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shipping label bought here records its parcel at the purchase. The first
 * report of the carrier that it moved gives the day it left the shop
 * (pg_shipment_status_set_sql()), which the invoice, the timeline and the
 * delivery scorecard read from shipped_at.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_label_parcel_leaves_when_the_carrier_reports_it()
{
	$sql = pg_shipment_status_set_sql('in_transit', 1792836000);

	pg_assert_contains("GREATEST(created_at, '1792836000')", $sql, 'the time of the report, never before the label was made');
	pg_assert_contains("(source = 'carrier')", $sql, 'only a parcel a label recorded: a typed number left when it was typed');
	pg_assert_contains("(status IN ('', 'created'))", $sql, 'only the first report');
	pg_assert_contains('(shipped_at = created_at)', $sql, 'a time somebody stated stays');
	pg_assert_contains("status = 'in_transit', status_at = '1792836000'", $sql, 'the status as before');
	pg_assert_true(strpos($sql, 'shipped_at = IF(') < strpos($sql, "status = 'in_transit'"), 'read before the status is written: MySQL assigns from left to right');
}

function test_label_parcel_not_moved_keeps_its_time()
{
	pg_assert_same("status = 'created', status_at = '5'", pg_shipment_status_set_sql('created', 5), 'a report that it is still in the shop');
	pg_assert_contains("status = 'it\\'s'", pg_shipment_status_set_sql("it's", 5), 'the status is escaped');
}

function test_shipment_record_writes_the_report_through_it()
{
	$record = pg_test_function_source('pg_shipment_record');

	pg_assert_contains('pg_shipment_status_set_sql($status, $status_at)', $record, 'pg_shipment_record() asks for the columns');
}
