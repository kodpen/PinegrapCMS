<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the panel search box (includes/panel/search.php) on a person's name
 * kept in two columns: a first and last name typed together find the contact
 * and the contact's orders, with doubled spaces and with the Turkish I
 * letters, and one word is asked of the columns it was always asked of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

function test_panel_search_person_one_word_asks_each_column()
{
	pg_assert_same(
		'(' . pg_panel_search_match_sql(array_merge(pg_name_search_columns(array('contacts.company', 'contacts.first_name', 'contacts.last_name')), array('contacts.email_address')), 'yildiz', 'utf8mb4') . ' OR (0 = 1))',
		pg_panel_search_record_sql('contact', 'yildiz', 'utf8mb4'),
		'a word is no phone number: that part finds none'
	);
}

function test_panel_search_person_two_words_ask_the_full_name()
{
	$name = ws_record_name_sql('contacts.first_name', 'contacts.last_name');
	$sql = pg_panel_search_record_sql('contact', 'Ada Mohn', '');
	pg_assert_same('((' . pg_name_search_sql('contacts.company', 'Ada Mohn') . " OR contacts.email_address LIKE '%Ada Mohn%') OR (0 = 1) OR (" . pg_name_search_sql($name, 'Ada Mohn') . '))', $sql);
}

function test_panel_search_person_doubled_spaces_are_one_in_the_name_only()
{
	$name = ws_record_name_sql('contacts.first_name', 'contacts.last_name');
	$sql = pg_panel_search_record_sql('contact', "Ada  Mohn", '');
	pg_assert_contains(pg_name_search_sql($name, 'Ada Mohn'), $sql, 'the name with one space');
	pg_assert_contains(pg_name_search_sql('contacts.company', 'Ada  Mohn'), $sql, 'the other columns as typed');
}

function test_panel_search_person_full_name_folds_turkish_i()
{
	$name = ws_record_name_sql('contacts.first_name', 'contacts.last_name');
	$sql = pg_panel_search_record_sql('contact', 'isik yildiz', 'utf8mb4');
	pg_assert_contains('REPLACE(CONVERT(' . $name . " USING utf8mb4), 'ı', 'i') COLLATE utf8mb4_unicode_520_ci LIKE '%isik yildiz%'", $sql);
}

function test_panel_search_name_sql_survives_an_empty_half()
{
	pg_assert_same(
		"REPLACE(CONCAT_WS(' ', c.first_name, c.last_name), '  ', ' ')",
		ws_record_name_sql('c.first_name', 'c.last_name'),
		'CONCAT_WS leaves a NULL half out, CONCAT would lose the whole name'
	);
}

function test_panel_search_one_spaced()
{
	pg_assert_same('Ada Moss', ws_record_search_spaced("Ada \t Moss"));
	pg_assert_same('Ada Moss', ws_record_search_spaced("Ada\xC2\xA0Moss"), 'a no-break space');
	pg_assert_same("a\xFF", ws_record_search_spaced("a\xFF"), 'text that is not UTF-8 stays');
}
