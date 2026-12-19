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

function test_list_search_where_labels_without_marks()
{
	// The columns are searched under an accent-insensitive collation
	// ("sube" finds "Şube"), and a list printed whole strips the marks; a
	// shown label must be found the same way.
	$labels = array(array('expr' => 'user.user_role', 'labels' => array(2 => 'Yönetici', 1 => 'Tasarımcı', 3 => 'Kullanıcı')));

	$where = pg_list_search_where(array('yonetici'), array(), $labels, '');
	pg_assert_same('(user.user_role IN (?))', $where['sql']);
	pg_assert_same(array('2'), $where['params']);

	$where = pg_list_search_where(array('YONETİCİ'), array(), $labels, 'utf8mb4');
	pg_assert_same(array('2'), $where['params'], 'Turkish capitals without marks');

	$where = pg_list_search_where(array('tasarimci'), array(), $labels, 'utf8mb4');
	pg_assert_same(array('1'), $where['params']);

	$labels = array(array('expr' => 'page.page_type', 'labels' => array('cart' => 'Alışveriş Sepeti', 'café' => 'Café')));
	$where = pg_list_search_where(array('alisveris'), array(), $labels, 'utf8mb4');
	pg_assert_same(array('cart'), $where['params']);

	$where = pg_list_search_where(array('cafe'), array(), $labels, '');
	pg_assert_same(array('café'), $where['params'], 'any mark, any language');

	$where = pg_list_search_where(array('Şube'), array(), array(array('expr' => 'x', 'labels' => array('a' => 'Sube'))), '');
	pg_assert_same(array('a'), $where['params'], 'a word with marks finds a label without');
}

function test_list_when_unknown_time_is_empty()
{
	// A record without a stored time (0, NULL from a join, empty) showed
	// "56 years ago": the Unix epoch read as a time.
	pg_assert_same('', pg_list_when(0, 'ali'));
	pg_assert_same('', pg_list_when('0', ''));
	pg_assert_same('', pg_list_when(null, 'ali'));
	pg_assert_same('', pg_list_when('', ''));
	pg_assert_same('', pg_list_when(-5, ''));

	$time = time() - 3600;
	pg_assert_same(get_relative_time(array('timestamp' => $time)), pg_list_when($time, ''), 'a known time as before');
	pg_assert_same(get_relative_time(array('timestamp' => (string) $time)), pg_list_when((string) $time, ''), 'a time read as text');
}

function test_list_search_terms_negative_phrase()
{
	// A !"quoted phrase" leaves out the rows holding the phrase, as
	// pgListTurkishMatch() reads it in a list printed whole. It was split
	// into !"draft and page", so the server left out "draft" and looked for
	// the text page".
	pg_assert_same(array('!draft page', 'bag'), pg_list_search_terms('!"draft page" bag'));
	pg_assert_same(array('!draft page'), pg_list_search_terms('!“draft page”'));
	pg_assert_same(array('!draft'), pg_list_search_terms('!"draft'), 'an open quote is dropped as before');
	pg_assert_same(array('red shoe'), pg_list_search_terms('"red shoe"'), 'a plain phrase as before');
	pg_assert_same(array('!'), pg_list_search_terms('!""'), 'an empty negative phrase is a lone !, which the list skips');

	$source = array('search' => array('columns' => array('page.page_name'), 'labels' => array()));
	$where = pg_list_table_search_where($source, pg_list_search_terms('!"draft page" bag'));
	pg_assert_same('(page.page_name LIKE ?) AND NOT COALESCE((page.page_name LIKE ?), 0)', $where['sql']);
	pg_assert_same(array('%bag%', '%draft page%'), $where['params']);
}
