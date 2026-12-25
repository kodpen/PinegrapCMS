<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A phone number typed with spaces in the search box of a list that searches
 * a phone column (Contacts) is one word, and the table, its export and a
 * whole-list selection cut the box the same way: "Select all" acts on the
 * rows shown, no others. No database is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

function list_phone_words_source($columns)
{
	return pg_list_table_source(array('list' => 'x', 'id' => 'contacts.id', 'from' => 'contacts', 'columns' => array(), 'search' => array('columns' => $columns)));
}

function test_list_phone_words_follow_the_columns_of_the_list()
{
	$contacts = list_phone_words_source(pg_contact_list_search_columns('default', false, array()));

	pg_assert_same(array('Ali', '+90 532 000 00 01'), pg_list_table_search_terms($contacts, 'Ali +90 532 000 00 01'));
	pg_assert_same(array('Ali', '+90', '532', '000', '00', '01'), pg_list_table_search_terms(list_phone_words_source(array('contacts.mobile_phone')), 'Ali +90 532 000 00 01'));

	$where = pg_list_table_search_where($contacts, pg_list_table_search_terms($contacts, '+90 532 000 00 01'));
	pg_assert_true(in_array('%5320000001%', $where['params'], true), 'looked for by its digits');
}

function test_list_phone_words_are_the_same_for_table_export_and_selection()
{
	$source = list_phone_words_source(pg_contact_list_search_columns('default', false, array()));

	foreach (array('+90 532 000 00 01', 'Ali 0532 000 00 01', '0532 000', '!"0532 000 00 01"', 'ali veli') as $typed) {
		$shown = pg_list_table_search_where($source, pg_list_table_search_terms($source, $typed));
		$selection = pg_list_table_selection_parse(array('condition' => array('search' => $typed), 'as_of' => 1000), 2000);

		pg_assert_same($shown, pg_list_table_selection_where($source, $selection), $typed . ': Select all');

		$whole = pg_list_view_export_scope($source, null, $typed);
		pg_assert_same($shown, pg_list_table_search_where($whole['source'], $whole['terms']), $typed . ': the export');

		$picked = pg_list_view_export_scope($source, $selection, $typed);
		pg_assert_contains($shown['sql'], $picked['source']['where'], $typed . ': the export of Select all');
		pg_assert_same($shown['params'], $picked['source']['params']);

		// A list that reads its own batches gets the words themselves.
		$own = array('page' => 'strlen') + $source;
		$own['page'] = 'strlen';
		$scope = pg_list_view_export_scope($own, $selection, $typed);
		pg_assert_same(pg_list_table_search_terms($source, $typed), $scope['terms'], $typed . ': a list with its own reader');
	}

	pg_assert_contains("pg_list_table_page(\$source, pg_list_table_search_terms(\$source, \$request['search'] ?? '')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/lists.php'), 'the rows shown');
}
