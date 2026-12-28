<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP accounts list (includes/fn/erp_account_list.php): who
 * may read a batch, that the screen no longer reads every account, the sort
 * and search columns written for the server, the export's selection, and the
 * cells of a row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

function erp_account_list_test_context($values = array())
{
	return array_merge(array(
		'credit_ready' => true,
		'separators' => array('decimal' => ',', 'thousands' => '.'),
		'base' => array('symbol' => '₺', 'suffix' => ''),
		'foreign' => array(),
	), $values);
}

function erp_account_list_test_account($values = array())
{
	return array_merge(array(
		'id' => '7', 'kind' => 'customer', 'title' => 'Acme <Ltd>', 'is_person' => '0', 'tax_number' => '1234567890', 'tax_office' => '', 'email' => '', 'phone' => '',
		'address' => '', 'district' => '', 'city' => 'Bursa', 'country_code' => 'TR', 'postcode' => '', 'status' => 'passive', 'currency' => 'TRY',
		'balance' => '125050', 'balance_fc' => '0', 'live_contact_id' => null,
	), $values);
}

function erp_account_list_test_row($values = array(), $user = array('role' => 0), $url = '/pinegrap/erp_accounts.php')
{
	return pg_erp_account_list_rows(array(erp_account_list_test_account($values)), $user, true, $url)[0];
}

function test_erp_account_list_screen_reads_a_batch()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_accounts.php');

	pg_assert_same(false, strpos($source, 'erp_accounts(array())'), 'the screen does not read every account');
	pg_assert_same(false, strpos($source, 'pg_list_table_printed('), 'the screen does not print every account');
	pg_assert_contains('pg_erp_account_list_source($user,', $source);
	pg_assert_contains('pg_list_table_page($list_source, array())', $source, 'the first batch alone is printed');
}

function test_erp_account_list_gate()
{
	// The gate stands before anything is read, on every batch.
	$allowed = defined('ERP_ENABLED') && ERP_ENABLED;

	pg_assert_same($allowed, pg_erp_account_list_allowed(array('role' => 0)));
	pg_assert_same($allowed, pg_erp_account_list_allowed(array('role' => 3, 'manage_erp' => 1)));
	pg_assert_false(pg_erp_account_list_allowed(array('role' => 3, 'manage_erp' => 0)), 'a user without the ERP right');
	pg_assert_false(pg_erp_account_list_allowed(null), 'no user');
	pg_assert_same(null, pg_erp_account_list_source(array('role' => 3), array()), 'the source refuses the batch');
}

function test_erp_account_list_filter()
{
	pg_assert_same('edoc', pg_erp_account_list_filter('edoc'));
	pg_assert_same('over_limit', pg_erp_account_list_filter('over_limit'));
	pg_assert_same('', pg_erp_account_list_filter('1 OR 1'));
	pg_assert_same('', pg_erp_account_list_filter(array('edoc')));
}

function test_erp_account_list_sort()
{
	$columns = pg_list_table_columns(pg_erp_account_list_columns(true, 'Tax number'));

	pg_assert_same(array('name', 'kind', 'contact', 'tax_number', 'city', 'balance', 'direction', 'actions'), array_keys($columns));
	pg_assert_same('erp_accounts.balance', $columns['balance']['sort'], 'the balance sorts signed');
	pg_assert_contains('FIELD(', $columns['kind']['sort'], 'the type sorts by its shown words');
	pg_assert_contains('erp_accounts.credit_limit', $columns['direction']['sort'], 'accounts over their limit stand together');
	pg_assert_false($columns['actions']['sortable']);

	$columns = pg_list_table_columns(pg_erp_account_list_columns(false, 'Tax number'));
	pg_assert_same(false, strpos($columns['direction']['sort'], 'credit_limit'), 'the credit columns are not there before their migration');
}

function test_erp_account_list_search()
{
	$search = pg_erp_account_list_search(erp_account_list_test_context(array('foreign' => array('EUR' => array('symbol' => '€', 'suffix' => ''), 'CHF' => array('symbol' => '', 'suffix' => ' CHF?')))));
	$where = pg_list_search_where(array('1.250,50'), $search['columns'], $search['labels']);

	pg_assert_contains('CONVERT(erp_accounts.title USING utf8mb4) COLLATE utf8mb4_unicode_520_ci LIKE ?', $where['sql'], 'a name, found without its marks');
	pg_assert_contains('FORMAT(ABS(erp_accounts.balance) / 100, 2)', $where['sql'], 'an amount is found as shown');
	pg_assert_contains('FORMAT(ABS(erp_accounts.balance_fc) / 100, 2)', $where['sql'], 'the foreign figure too');
	pg_assert_same(false, strpos($where['sql'], '_utf8mb4'), 'no literal of another collation');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']), 'a ? in a symbol is not a placeholder');

	$where = pg_list_search_where(array(lang('you owe')), $search['columns'], $search['labels']);
	pg_assert_contains('SIGN(erp_accounts.balance) IN (?)', $where['sql'], 'the side as shown');
	pg_assert_true(in_array('-1', $where['params'], true));

	$search = pg_erp_account_list_search(erp_account_list_test_context(array('credit_ready' => false)));
	pg_assert_same(false, strpos(json_encode($search['columns']), 'credit_limit'));
}

function test_erp_account_list_search_finds_the_phone_and_email()
{
	$search = pg_erp_account_list_search(erp_account_list_test_context());
	$source = array('search' => $search);
	$terms = pg_list_table_search_terms($source, '+90 532 000 00 01');

	pg_assert_same(1, count($terms), 'a number typed with spaces is one word');

	$where = pg_list_table_search_where($source, $terms);

	pg_assert_contains(pg_sms_number_sql('erp_accounts.phone') . ' LIKE ?', $where['sql'], 'compared by its digits');
	pg_assert_true(in_array('%5320000001%', $where['params'], true), 'however the number was stored');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));

	$where = pg_list_table_search_where($source, pg_list_table_search_terms($source, 'ayse@example.com'));

	pg_assert_contains('erp_accounts.email LIKE ?', $where['sql']);
	pg_assert_contains('erp_accounts.phone LIKE ?', $where['sql']);
}

function test_erp_account_list_gap_search()
{
	$gap = pg_erp_account_list_gap_search(array('City' => array(3, 5), 'City, Address' => array(9)));

	pg_assert_same('CASE WHEN erp_accounts.id IN (3,5) THEN 1 WHEN erp_accounts.id IN (9) THEN 2 ELSE 0 END', $gap['expr']);
	pg_assert_contains('City, Address', $gap['labels'][2]);
	pg_assert_same(array('expr' => '0', 'labels' => array()), pg_erp_account_list_gap_search(array()));
}

function test_erp_account_list_row()
{
	$row = erp_account_list_test_row();
	$html = pg_list_row_html($row);

	pg_assert_same(array_keys(pg_erp_account_list_columns(false, 'Tax number')), array_keys($row['cells']), 'one cell per heading');
	pg_assert_contains('Acme &lt;Ltd&gt;', $html, 'the name is escaped');
	pg_assert_contains(h(lang('owes you')), $html);
	pg_assert_contains('fg-success', $row['cells']['balance']['class']);
	pg_assert_contains('text-decoration-line-through', $html, 'a passive account is struck through');
	pg_assert_contains(h(lang('No contact is linked to this account.')), $html);
	pg_assert_contains(h(lang('you owe')), pg_list_row_html(erp_account_list_test_row(array('balance' => '-1'))));

	// The way back is the list, also for a row a later batch brought.
	$html = pg_list_row_html(erp_account_list_test_row(array(), array('role' => 0), '/pinegrap/erp_accounts.php?filter=over_limit'));
	pg_assert_contains('edit_erp_account.php?id=7&amp;send_to=%2Fpinegrap%2Ferp_accounts.php%3Ffilter%3Dover_limit', $html);
	pg_assert_contains('edit_contact.php?id=31', pg_list_row_html(erp_account_list_test_row(array('live_contact_id' => '31'))));
}

function test_erp_account_list_is_a_server_list()
{
	$definition = pg_list_table_definition('erp_accounts');

	pg_assert_same('pg_erp_account_list_source', $definition['source'] ?? null);
	pg_assert_false(in_array('erp_accounts', pg_list_table_printed_lists(), true), 'the browser does not sort it');
}
