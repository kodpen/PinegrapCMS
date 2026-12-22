<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose records the personal data export reads, what the erasure
 * takes with a person and what the retention rules leave alone
 * (includes/fn/privacy.php, privacy_export.php, privacy_retention.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// A counter sale keeps the cashier in user_id, and a submission entered in
// the panel the staff member: neither is theirs, so an export of the cashier
// never holds the buyer's order or somebody else's submission.
function test_privacy_export_reads_only_the_persons_orders_and_forms()
{
	$orders = pg_privacy_export_orders_where(array(7), array(12), array('ali@example.com'), true);

	pg_assert_same("((`user_id` IN (7) AND (type <> 'local')) OR `contact_id` IN (12) OR `billing_email_address` IN ('ali@example.com'))", $orders, 'counter sales by contact or address only');
	pg_assert_same('(`user_id` IN (7))', pg_privacy_export_orders_where(array(7), array(), array(), false), 'a site without the type column');
	pg_assert_same('', pg_privacy_export_orders_where(array(), array(), array(), true), 'nothing to look for');

	$forms = pg_privacy_export_forms_where(array(7), array(12), array(40), 'f.');

	pg_assert_same('((`f`.`user_id` IN (7) AND (f.contact_id = 0) AND (f.ip_address <> 0)) OR `f`.`contact_id` IN (12) OR `f`.`id` IN (40))', $forms, 'sent from the site for nobody else');
	pg_assert_same('', pg_privacy_export_forms_where(array(), array(), array(), 'f.'), 'nothing to look for');

	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains("pg_privacy_export_orders_where(\$user_ids, \$contact_ids, \$emails, pg_schema_has('orders', 'type'))", $collect, 'the orders section');
	pg_assert_contains("pg_privacy_export_forms_where(\$user_ids, \$contact_ids, \$form_ids, 'f.')", $collect, 'the submissions section');
	pg_assert_contains("(id <> '\" . \$walkin . \"')", $collect, 'never the shared walk-in account, whose documents are everybody\'s');
}
