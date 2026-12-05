<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in waiting content changes
 * (includes/fn/content_proposals.php): the small image Compare draws only
 * for the site's own files, a placed component's values kept with the
 * change, take back after a save that tidies a setting, and Apply or
 * Dismiss pressed twice or together.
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

// A browser reads a backslash as a slash and drops tabs and line breaks from
// an address, so each of these loads a picture from another host.
function test_content_proposals_local_picture_other_host_spellings()
{
	foreach (array('/\\evil.example/a.png', '\\\\evil.example/a.png', '\\/evil.example/a.png', "/\t/evil.example/a.png",
		"/\n/evil.example/a.png", "\t//evil.example/a.png", "java\tscript:alert(1)") as $src) {
		pg_assert_false(pg_content_proposals_local_picture($src), 'refused: ' . json_encode($src));
	}

	pg_assert_true(pg_content_proposals_local_picture('/files/a\\b.png'), 'a backslash further on stays a path');
	pg_assert_true(pg_content_proposals_local_picture('/files/team.jpg'), 'a path of the site');
}
