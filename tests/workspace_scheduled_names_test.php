<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bare name of a scheduled action (ws_scheduled_unquote() in
 * includes/workspace/scheduled.php): the card, its history and a started
 * run show the name of another action without the quotes
 * ws_scheduled_name() puts around it. trim() with the quote characters as
 * its list cuts bytes, not characters, so a name ending in an emoji or a
 * capital Ü lost its last byte and the answer could not be sent as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_scheduled_unquote_keeps_whole_characters()
{
	pg_assert_true(function_exists('ws_scheduled_unquote'), 'the unquote helper exists');

	foreach (array('Launch 🚀', 'RAPOR ÖZÜ', '€ sales', 'Plain', '“Inner” quotes', 'À') as $name) {
		$bare = ws_scheduled_unquote('“' . $name . '”');

		pg_assert_same($name, $bare, 'the name comes back whole: ' . $name);
		pg_assert_true(json_encode(array('name' => $bare)) !== false, 'it can be sent as JSON: ' . $name);
	}
}

function test_workspace_scheduled_unquote_leaves_other_text()
{
	pg_assert_same('a scheduled action that is gone', ws_scheduled_unquote('a scheduled action that is gone'), 'a text without quotes stays');
	pg_assert_same('', ws_scheduled_unquote(''), 'an empty text stays empty');
	pg_assert_same('“', ws_scheduled_unquote('“'), 'a lone quote is no quoted name');
}

function test_workspace_scheduled_names_not_trimmed_by_bytes()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');

	pg_assert_true(strpos($source, "'“”')") === false, 'no name is cut with trim() and the quote characters');
}
