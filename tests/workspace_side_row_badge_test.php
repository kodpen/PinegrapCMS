<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace row's count in the main menu as the Workspace list
 * (assets/js/workspace_side.js) repaints it: the hover sentence follows the
 * number, so a count that changed while the page stood open does not keep
 * the old one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The list gets the row's hover sentence among its words, with the number's
// hole as the script fills it.
function test_workspace_side_row_badge_words()
{
	pg_assert_true(in_array('side_row_new', ws_side_js_keys(), true), 'the key is sent to the list');

	$strings = ws_side_js_strings();
	pg_assert_true(isset($strings['side_row_new']), 'the sentence is in the words');
	pg_assert_contains('{1}', (string) ($strings['side_row_new'] ?? ''), 'with the hole the script fills');
}

// paintRowBadge() writes the sentence with the number it shows, on a pill it
// adds and on the pill the server drew.
function test_workspace_side_row_badge_title()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$start = strpos($source, "\n    function paintRowBadge(");
	pg_assert_true($start !== false, 'paintRowBadge() is found');

	$end = strpos($source, "\n    }\n", (int) $start);
	$body = (string) substr($source, (int) $start, (int) $end - (int) $start);

	pg_assert_contains("badge.title = t('side_row_new', shown);", $body, 'the hover sentence follows the number');
}
