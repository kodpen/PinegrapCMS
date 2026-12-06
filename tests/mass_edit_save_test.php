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
