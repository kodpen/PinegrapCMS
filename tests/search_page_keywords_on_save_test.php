<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tag cloud rows a search results page that also searches the
 * shop keeps (includes/fn/seo.php): which keyword and membership rows a
 * build writes and in which order, what taking a page down leaves for the
 * other pages, that a member is listed once however often a page is built
 * and older repeats change nothing, and that the number of statements does not follow the number
 * of products. Every save of a product group runs both.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function search_page_keywords_on_save_test_run()
{
	static $out = null;

	if ($out === null) {
		$out = pg_test_php_run("require \$pg_dir . '/../tests/helpers/search_page_keywords_run.php';");
	}

	if (isset($out['error'])) {
		pg_assert_same('', $out['error'], 'the shop runs');
	}

	return (($out === null) || isset($out['skipped']) || isset($out['error'])) ? null : $out;
}

function test_search_page_keywords_build_writes_each_item_once_in_order()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	// Letter case counts, "10.0" and "010" are "10" again, a product off sale
	// keeps its membership without keywords, and a product in two groups is
	// written once.
	pg_assert_same(array(
		'page 11 page word',
		'product_group 4 set',
		'product_group 4 hat',
		'product 11 Ayakkabı',
		'product 11 ayakkabı',
		'product 11 İstanbul',
		'product 12 10',
		'product 12 ten',
		'product 15 hat',
		"product 15 it's",
	), $out['built']['keywords'], 'keywords');
	pg_assert_same(array(
		'100 product_group 4',
		'100 product 11',
		'100 product 12',
		'100 product 13',
		'100 product 14',
		'100 product 15',
		'100 product 0',
	), $out['built']['members'], 'membership');
}

function test_search_page_keywords_second_page_shares_the_keywords()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	pg_assert_same($out['built']['keywords'], $out['second_page']['keywords'], 'no keyword is written twice');
	pg_assert_same(
		array('200 product_group 4', '200 product 12', '200 product 14', '200 product 15', '200 product 0'),
		array_slice($out['second_page']['members'], 7),
		'the second page has its own membership');
}

function test_search_page_keywords_a_second_build_repeats_nothing()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	pg_assert_same($out['second_page'], $out['built_again'], 'a page built twice in one save has each member once');
}

function test_search_page_keywords_repeats_of_earlier_saves_read_the_same()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	pg_assert_same('hat', (string) $out['cloud'][0]['keyword'], 'the word used most comes first');
	pg_assert_same(2, (int) $out['cloud'][0]['count'], 'and is counted once for each item');
	pg_assert_same($out['cloud'], $out['cloud_of_repeats'], 'repeated membership rows change no count');
}

function test_search_page_keywords_taking_down_leaves_what_another_page_lists()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	pg_assert_same(array(
		'page 11 page word',
		'product_group 4 set',
		'product_group 4 hat',
		'product 12 10',
		'product 12 ten',
		'product 15 hat',
		"product 15 it's",
	), $out['first_down']['keywords'], 'only what the first page listed alone goes');
	pg_assert_same(array_slice($out['second_page']['members'], 7), $out['first_down']['members'], 'the other page stays');
	pg_assert_same(array('page 11 page word'), $out['both_down']['keywords'], 'the pages\' own keywords stay');
	pg_assert_same(array(), $out['both_down']['members'], 'no membership is left');
	pg_assert_same(array('statements' => 1, 'same' => true), $out['no_search_page'], 'a page without rows is one read');
}

function test_search_page_keywords_statements_do_not_follow_the_products()
{
	if (!($out = search_page_keywords_on_save_test_run())) {
		return;
	}

	// 3,603 keyword rows and 1,204 membership rows.
	pg_assert_same(true, $out['large']['in_order'], 'rows stay in order over the statements');
	pg_assert_same(1204, (int) $out['large']['members'], 'each product is a member once');
	pg_assert_true($out['large']['statements'] <= 16, 'a build of 1,204 products takes ' . $out['large']['statements'] . ' statements');
	pg_assert_true($out['large_down']['statements'] <= 7, 'taking it down takes ' . $out['large_down']['statements'] . ' statements');
	pg_assert_same(array('page 11 page word'), $out['large_down']['keywords'], 'all its keywords went');
	pg_assert_same(0, (int) $out['large_down']['members'], 'all its members went');
}

function test_search_page_settings_save_builds_and_takes_down_the_rows()
{
	$out = pg_test_php_run("require \$pg_dir . '/../tests/helpers/search_page_settings_run.php';");

	if (($out === null) || isset($out['skipped'])) {
		return;
	}

	pg_assert_same('', $out['error'] ?? '', 'the shop runs');

	$none = array('keywords' => array(), 'members' => array(), 'warnings' => array());
	$shoes = array('keywords' => array('product 11 shoe'), 'members' => array('100 product 11'), 'warnings' => array());
	$hats = array('keywords' => array('product 12 hat'), 'members' => array('100 product 12'), 'warnings' => array());
	$whole = array('keywords' => array('product 11 shoe', 'product 12 hat'), 'members' => array('100 product 11', '100 product 12'), 'warnings' => array());

	// A page that is only now added has no row of settings yet.
	pg_assert_same($shoes, $out['new_on'], 'a new page over a group');
	pg_assert_same($whole, $out['new_on_whole'], 'a new page over the whole shop');
	pg_assert_same($none, $out['new_off'], 'a new page without the shop');
	pg_assert_same($none, $out['new_off_text'], 'a new page without the shop, a group chosen');

	pg_assert_same($shoes, $out['switched_on'], 'the shop search switched on');
	pg_assert_same($none, $out['switched_off'], 'and off');
	pg_assert_same($hats, $out['group_moved'], 'another group');
	pg_assert_same($shoes, $out['unchanged'], 'nothing changed');
	pg_assert_same($none, $out['stays_off'], 'another group while it is off');
}
