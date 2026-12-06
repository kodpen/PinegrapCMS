<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the saves of mass_edit.php: Find & Replace on a page whose
 * title or description was never set, the notice of a grid save that
 * changed nothing, the screen both saves come back to, and the grid save's
 * reading of a hand-made post.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_mass_edit_save_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/mass_edit.php');
}

// page_title and page_meta_description default to NULL: str_replace() and
// preg_replace() turn NULL into '', which is not === NULL, so every such
// page was written, touched and counted as replaced while nothing matched.
function test_mass_edit_find_replace_reads_null_as_empty_text()
{
	$source = _test_mass_edit_save_source();

	pg_assert_contains('$current = (string) $row[$field];', $source, 'a NULL column is compared as empty text');
	pg_assert_false(strpos($source, '$current = $row[$field];') !== false, 'the raw NULL is not compared');
	pg_assert_same('', str_replace('x', 'y', (string) null), 'no match leaves empty text empty');
}

// A grid save whose only changes were refused (a name in use, blank, or too
// long) said "No change detected." under the list of the refused pages.
function test_mass_edit_grid_save_with_only_refusals_says_nothing_applied()
{
	$source = _test_mass_edit_save_source();

	pg_assert_contains("\$refused_count = count(\$page_name_refused) + count(\$page_name_conflicts) + count(\$page_too_long);", $source, 'the refusals are counted');
	pg_assert_true((bool) preg_match("/if \\(\\(\\\$count_change == 0\\) && \\(\\\$refused_count > 0\\)\\) \\{\\s*\\\$liveform->add_notice\\(lang\\('No change was applied\\.'\\)\\);/", $source), 'nothing saved but something refused: no change was applied');
}

// Find & Replace is applied from the side of the grid: it came back to the
// first screen, wherever the grid was.
function test_mass_edit_find_replace_comes_back_to_the_grid_screen()
{
	$source = _test_mass_edit_save_source();

	pg_assert_contains('<input type="hidden" name="screen" value="\' . $fr_screen . \'">', $source, 'the card posts the screen');
	pg_assert_same(2, substr_count($source, "\$screen = pg_list_page_number(\$_POST['screen'] ?? 1);"), 'both saves read it');
	pg_assert_same(2, substr_count($source, "'/mass_edit.php' . ((\$screen > 1) ? '?screen=' . \$screen : '')"), 'both saves go back to it');
}

// The grid save read every posted value as given: an array (page_title_1[]=x)
// reached escape() and ended the request with a TypeError halfway through
// the pages, and the site search switch stored any text in its 0/1 column.
function test_mass_edit_grid_save_reads_only_text()
{
	$source = _test_mass_edit_save_source();

	pg_assert_contains("\$posted_text = function (\$prefix) use (\$page_id) {", $source, 'one reader of the posted text');
	pg_assert_contains("return is_string(\$value) ? \$value : null;", $source, 'only text is read');
	foreach (array('page_title_', 'meta_description_', 'page_search_keywords_') as $prefix) {
		pg_assert_contains("\$posted_text('" . $prefix . "')", $source, $prefix . ' goes through it');
	}
	pg_assert_false((bool) preg_match("/escape\\(\\\$_POST\\['(page_title|meta_description|page_search|page_search_keywords)_'/", $source), 'no raw post is written');
	pg_assert_contains("in_array(\$posted_page_search, array('0', '1'), true)", $source, 'the switch stores 0 or 1 only');
	pg_assert_contains("((int) \$posted_page_search !== (int) \$current_page_search)", $source, 'a NULL switch read as off is no change');
}
