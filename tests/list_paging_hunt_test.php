<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the list helpers (includes/fn/list_paging.php):
 * the search box's words read as the browser reads them, the shown labels
 * matched without their marks, and a time that is not known.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_list_search_terms_typographic_quotes()
{
	// A phone keyboard's smart punctuation types “ and ”: the phrase is one
	// word, as pgListTurkishMatch() reads it in a list printed whole.
	pg_assert_same(array('red shoe', 'x'), pg_list_search_terms('“red shoe” x'));
	pg_assert_same(array('red shoe'), pg_list_search_terms('"red shoe”'));
	pg_assert_same(array('red shoe'), pg_list_search_terms('“red shoe"'));
}

function test_list_search_terms_stray_quotes_dropped()
{
	// A quote left open, or one inside a word, is no letter of the word: the
	// browser drops it, and LIKE '%"open%' found nothing.
	pg_assert_same(array('open'), pg_list_search_terms('"open'));
	pg_assert_same(array('red', 'shoe'), pg_list_search_terms('“red shoe'));
	pg_assert_same(array('abc'), pg_list_search_terms('a"b"c'));
	pg_assert_same(array(), pg_list_search_terms('" ” "'));
	pg_assert_same(array('Ali Veli', 'admin'), pg_list_search_terms('"Ali Veli" admin'), 'a closed phrase stays');
}
