<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order of the classic tag cloud's keywords
 * (get_page_content.php): the alphabet of the page's language, numbers by
 * their size, whatever case a keyword is written in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The keywords in the order the region's own ordering step leaves them.
function tag_cloud_order_test_run(array $keywords)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php'));
	$found = preg_match('~// put the tag cloud keywords in alphabetical order\n(.*?)// loop through the keywords~s', $source, $step);
	pg_assert_same(1, $found, 'the ordering step');

	$tag_cloud_keywords = array();

	foreach ($keywords as $index => $keyword) {
		$tag_cloud_keywords[] = array('keyword' => $keyword, 'count' => (string) (50 - $index));
	}

	eval($step[1]);

	return array_column($tag_cloud_keywords, 'keyword');
}

function test_tag_cloud_order_follows_the_alphabet()
{
	if (!class_exists('Collator')) {
		return;
	}

	pg_assert_same(array('bardak', 'çanta', 'iğne', 'şapka', 'zarf'), tag_cloud_order_test_run(array('çanta', 'bardak', 'zarf', 'şapka', 'iğne')));
	pg_assert_same(array('äpfel', 'Birnen', 'école', 'Zitrone'), tag_cloud_order_test_run(array('Zitrone', 'école', 'Birnen', 'äpfel')));
}

function test_tag_cloud_order_ignores_case()
{
	pg_assert_same(array('apple', 'Banana', 'cherry', 'Zebra'), tag_cloud_order_test_run(array('Zebra', 'cherry', 'apple', 'Banana')));
}

function test_tag_cloud_order_counts_numbers_by_size()
{
	pg_assert_same(array('9', '10', '100'), tag_cloud_order_test_run(array('100', '9', '10')));
}
