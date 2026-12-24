<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift card and key code lists read a batch at a time
 * (includes/fn/gift_card_list.php, includes/fn/key_code_list.php): who gets
 * a source, their place among the server lists, their sorts, and that the
 * search finds what the cells show.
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

foreach (array('gift_card_list', 'key_code_list') as $gift_card_key_code_paged_file) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $gift_card_key_code_paged_file . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $gift_card_key_code_paged_file . '.php');
	}
}

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $gift_card_key_code_paged_name => $gift_card_key_code_paged_value) {
	if (!defined($gift_card_key_code_paged_name)) {
		define($gift_card_key_code_paged_name, $gift_card_key_code_paged_value);
	}
}

/** The condition of a word, its values written in. */
function gift_card_key_code_paged_where(array $search, $word)
{
	$where = pg_list_search_where(array($word), $search['columns'], $search['labels'], '');

	return pg_db_bind($where['sql'], $where['params'], 'addslashes');
}

function test_gift_card_key_code_lists_are_server_lists()
{
	foreach (array('view_gift_cards' => 'pg_gift_card_list_source', 'view_key_codes' => 'pg_key_code_list_source') as $list => $source) {
		pg_assert_same($source, pg_list_table_definition($list)['source'] ?? null, $list . ' reads its rows from the server');
		pg_assert_false(in_array($list, pg_list_table_printed_lists(), true), $list . ' is no longer printed whole');
	}
}

function test_gift_card_key_code_lists_give_no_source_without_the_right()
{
	$refused = array(
		'no user' => false,
		'a user without the commerce right' => array('id' => 5, 'role' => 3, 'manage_ecommerce' => false),
		'a user without a role' => array('id' => 5),
	);

	foreach ($refused as $who => $user) {
		pg_assert_same(null, pg_gift_card_list_source($user, array()), $who . ' gets no gift cards');
		pg_assert_same(null, pg_key_code_list_source($user, array()), $who . ' gets no key codes');
	}

	foreach (array(array('role' => 0), array('role' => 2), array('role' => 3, 'manage_ecommerce' => true)) as $user) {
		pg_assert_true(pg_commerce_list_allowed($user), 'the screens\' own gate lets them in');
	}
}

function test_gift_card_key_code_sorts_are_columns()
{
	$lists = array(
		'gift cards' => array(pg_gift_card_list_columns(), pg_gift_card_list_sort_sql(), pg_gift_card_list_sort_columns()),
		'key codes' => array(pg_key_code_list_columns(), pg_key_code_list_sort_sql('2026-05-01'), pg_key_code_list_sort_columns()),
	);

	foreach ($lists as $name => $list) {
		pg_assert_same(array(), array_diff_key($list[1], $list[0]), $name . ': every sort is a column');
		pg_assert_same(count($list[1]), count($list[2]), $name . ': every sort is in the sort menu');
	}

	pg_assert_contains('CAST(', pg_key_code_list_sort_sql('2026-05-01')['report'], 'an enum sorts as the word it is compared as');
}

function test_gift_card_search_finds_a_code_with_or_without_its_dashes()
{
	$search = pg_gift_card_list_search('2026-05-01', false);

	pg_assert_contains("gift_cards.code LIKE '%ABCD1234EF%'", gift_card_key_code_paged_where($search, 'ABCD-1234-EF'), 'typed as shown');
	pg_assert_contains("gift_cards.code LIKE '%ABCD1234EF%'", gift_card_key_code_paged_where($search, 'ABCD1234EF'), 'typed as stored');
	pg_assert_same('', pg_gift_card_list_code_term('$12.50'), 'an amount is no code');
}

function test_gift_card_search_finds_the_words_and_amounts_of_the_cells()
{
	$search = pg_gift_card_list_search('2026-05-01', true);

	pg_assert_contains("FORMAT(gift_cards.balance / 100, 2) LIKE '%1,250.00%'", gift_card_key_code_paged_where($search, '$1,250.00'), 'an amount as printed');
	pg_assert_contains("IN ('expired')", gift_card_key_code_paged_where($search, 'Expired'), 'the status word');
	pg_assert_contains("IN ('empty')", gift_card_key_code_paged_where($search, 'balance'), 'a part of a status');
	pg_assert_contains('gift_cards.user_id > 0', gift_card_key_code_paged_where($search, 'credit'), 'store credit');
	pg_assert_false(strpos(gift_card_key_code_paged_where(pg_gift_card_list_search('2026-05-01', false), 'credit'), 'user_id > 0') !== false, 'no store credit before its columns exist');
	pg_assert_contains('gift_cards.expiration_date', gift_card_key_code_paged_where($search, 'Jun'), 'a month name');
	pg_assert_contains("LIKE '%yilmaz%'", gift_card_key_code_paged_where($search, 'YILMAZ'), 'a Turkish name on an English panel');
}

function test_key_code_search_finds_the_words_of_the_cells()
{
	$search = pg_key_code_list_search('2026-05-01');

	pg_assert_contains("IN ('waits')", gift_card_key_code_paged_where($search, 'running'), 'an offer that is not running');
	pg_assert_contains("IN ('none')", gift_card_key_code_paged_where($search, 'has'), 'a code without an offer');
	pg_assert_contains('single_use <> 0', gift_card_key_code_paged_where($search, 'Yes'), 'a mark\'s word');
	pg_assert_contains("IN ('key_code')", gift_card_key_code_paged_where($search, 'Key'), 'the report');
	pg_assert_contains('pg_o.description', gift_card_key_code_paged_where($search, 'spring'), 'the offer message');
}

function test_commerce_list_dates_are_searched_as_shown()
{
	$part = function ($format) {
		return '[' . $format . ']';
	};

	pg_assert_same("CONCAT([%e], '. ', [%Y])", pg_commerce_list_date_sql($part, 'j. Y'), 'the pattern\'s own punctuation');
	pg_assert_contains('ELT([%w] + 1,', pg_commerce_list_date_sql($part, 'D j'), 'the day name, Sunday first');

	foreach (array('2026', '14', 'Jun', 'Mon,', 'Jun 14') as $term) {
		pg_assert_same($term, pg_commerce_list_date_term($term), $term . ' can be in a date');
	}

	foreach (array('receipt', '20261', 'ABCD', '') as $term) {
		pg_assert_same('', pg_commerce_list_date_term($term), $term . ' cannot');
	}
}
