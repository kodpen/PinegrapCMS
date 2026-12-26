<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filters a link brings to a list that has no field for them
 * (includes/fn/list_link_search.php) and their place on Submitted Forms: the
 * chip that shows a search and takes it off, what the empty list says, and
 * that every request value the list narrows by is shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_link_search.php');

function test_list_link_search_chip_shows_the_words_and_takes_them_off()
{
	$chip = pg_list_link_search_chip('ayse.yilmaz', 'view_submitted_forms.php?query=&view=summary&list_tab=ab12');

	pg_assert_true(strpos($chip, 'ayse.yilmaz') !== false, 'the words are on the chip');
	pg_assert_true(strpos($chip, 'aria-pressed="true"') !== false, 'the chip reads as a filter in force');
	pg_assert_true(strpos($chip, 'href="view_submitted_forms.php?query=&amp;view=summary&amp;list_tab=ab12"') !== false, 'its press empties the search alone, on the same tab');
	pg_assert_same('', pg_list_link_search_chip('', 'x'), 'no search, no chip');
	pg_assert_true(pg_list_link_search_chip('0', 'x') !== '', 'a search for 0 is a search');
}

function test_list_link_search_escapes_and_isolates_the_words()
{
	$words = '<b>"O\'Neil"</b> & نور';

	foreach (array(pg_list_link_search_chip($words, 'x'), pg_list_link_search_empty($words, 'x')) as $markup) {
		pg_assert_true(strpos($markup, '<b>') === false, 'the words are text, not markup');
		pg_assert_true(strpos($markup, "\u{2068}" . h($words) . "\u{2069}") !== false, 'they stand whole, in an isolate of their own direction');
	}
}

function test_list_link_search_cuts_long_words_at_their_end()
{
	$words = 'عائشة الأنصاري bint Abdulrahman al-Mansouri of the north';
	$chip = pg_list_link_search_chip($words, 'x');

	pg_assert_true(strpos($chip, 'title="' . h(lang(array('string' => 'Clear the search “{var:1}”', 'vars' => array("\u{2068}" . $words . "\u{2069}")))) . '"') !== false, 'the title holds them whole');
	pg_assert_true(strpos($chip, "\u{2068}عائشة الأنصاري bint") !== false, 'the chip shows their beginning');
	pg_assert_same(1, substr_count($chip, 'of the north'), 'and leaves out their end');
	pg_assert_true(strpos($chip, "…\u{2069}") !== false, 'marked with an ellipsis inside the isolate');
}

function test_list_link_search_empty_names_the_search()
{
	$empty = pg_list_link_search_empty('ayse', 'view_submitted_forms.php?query=&list_tab=ab12');

	pg_assert_true(strpos($empty, h(lang('No records found.'))) === 0, 'the list\'s own words first');
	pg_assert_true(strpos($empty, 'ayse') !== false, 'the search is named');
	pg_assert_true(strpos($empty, 'href="view_submitted_forms.php?query=&amp;list_tab=ab12"') !== false, 'with the way to take it off');
	pg_assert_same('', pg_list_link_search_empty('', 'x'), 'no search, the list\'s usual words');
}

function test_submitted_forms_shows_the_filters_only_a_link_sets()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');

	pg_assert_true(strpos($screen, "pg_list_link_search_chip(\$link_search, \$link_search_off)") !== false, 'the search is a chip');
	pg_assert_true(strpos($screen, "'view_submitted_forms.php?query=' . \$summary_query") !== false, 'taken off with the tab\'s other filters kept');
	pg_assert_true(strpos($screen, "'view_submitted_forms.php?date_type=last+modified' . \$summary_query") !== false, 'so are the dates read by submission');
	pg_assert_true(strpos($screen, "pg_list_link_search_empty(\$link_search, \$link_search_off)") !== false, 'the empty list names the search');
	pg_assert_true(strpos($screen, "gap-2 mb-4\">' . \$output_link_filters") !== false, 'the chips stand on a line of their own, seen on a phone too');
}
