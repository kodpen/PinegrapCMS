<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the editor's bell line of a waiting content change whose page
 * was deleted (includes/fn/content_proposals.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

// Apply of a change whose page was deleted marks it stale and tells the
// editor. The line said the page was changed after the change and to open
// the page and save it again, which nobody can do with a deleted page.
function test_content_proposals_bell_stale_of_a_deleted_page()
{
	$gone = pg_content_proposals_bell_words('content_stale', 'Prices', '', true);

	pg_assert_contains('was deleted', $gone['title'], 'says the page was deleted');
	pg_assert_false(strpos($gone['title'], 'save it again') !== false, 'no step that cannot be taken');
	pg_assert_same('Prices', $gone['brief'], 'the page only under the title');
	pg_assert_same('Change can no longer be applied', $gone['short']);

	// A page changed since keeps its words.
	$changed = pg_content_proposals_bell_words('content_stale', 'Prices', '');
	pg_assert_contains('save it again', $changed['title']);

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
	pg_assert_contains("(string) (\$row['error'] ?? '') === 'page gone'", $module, 'the bell reads why the change went stale');
}
