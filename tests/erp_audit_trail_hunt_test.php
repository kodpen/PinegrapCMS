<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP audit trail screen's filters (erp_audit_filters()): a
 * followed record's id is dropped once the Record filter names another kind,
 * and every filter is one value; and for the screen's phone layout, where a
 * row's cells stand one under the other instead of pushing the action off
 * the screen.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');

function test_erp_audit_follows_the_record_it_was_opened_for()
{
	// The invoice screen's Audit trail link: no id_type, the id is kept.
	$filters = erp_audit_filters(array('type' => 'invoice', 'id' => '5'));
	pg_assert_same('invoice', $filters['type'], 'the kind');
	pg_assert_same(5, $filters['id'], 'the record');

	// The filter form sent again with the same kind keeps following it.
	$filters = erp_audit_filters(array('type' => 'invoice', 'id' => '5', 'id_type' => 'invoice', 'search' => 'x'));
	pg_assert_same(5, $filters['id'], 'a search inside the followed record');
}

function test_erp_audit_drops_the_followed_id_when_the_kind_changes()
{
	// Record set to Accounts on the form: account #5 is another record.
	$filters = erp_audit_filters(array('type' => 'account', 'id' => '5', 'id_type' => 'invoice'));
	pg_assert_same('account', $filters['type'], 'the kind picked');
	pg_assert_same(0, $filters['id'], 'the invoice id is not read as an account id');

	// Record set to All records: the id must not come back later.
	$filters = erp_audit_filters(array('type' => '', 'id' => '5', 'id_type' => 'invoice'));
	pg_assert_same(0, $filters['id'], 'all records');

	$filters = erp_audit_filters(array('type' => 'log', 'id' => '5', 'id_type' => 'invoice'));
	pg_assert_same(0, $filters['id'], 'screen log lines');
}

function test_erp_audit_filters_take_one_value_each()
{
	$filters = erp_audit_filters(array('from' => array('2026-01-01'), 'id' => array('7'), 'type' => array('invoice'), 'user' => array('a'), 'search' => array('b')));
	pg_assert_same(array('from' => '', 'to' => '', 'user' => '', 'type' => '', 'id' => 0, 'search' => ''), $filters, 'arrays count as not given');

	$filters = erp_audit_filters(array('from' => '2026-05-10', 'to' => '2026-05-01', 'type' => 'nonsense'));
	pg_assert_same('2026-05-01', $filters['from'], 'a range the wrong way round is turned');
	pg_assert_same('2026-05-10', $filters['to'], 'its end');
	pg_assert_same('', $filters['type'], 'an unknown kind');
	pg_assert_same('', erp_audit_filters(array('from' => '10.05.2026'))['from'], 'not an ISO day');
}

function test_erp_audit_screen_sends_the_followed_kind_and_stacks_on_a_phone()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_audit.php');
	pg_assert_contains('erp_audit_filters($_GET)', $screen, 'the screen reads its filters through the function');
	pg_assert_contains('name="id_type"', $screen, 'the form names the kind the id belongs to');
	pg_assert_contains('erp-audit-table', $screen, 'the table carries its phone class');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_contains('.erp-list-table.erp-audit-table > tbody > tr > td { display: block;', $css, 'a phone stacks the cells');
}
