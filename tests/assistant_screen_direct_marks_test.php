<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Watch my screen" and the words of a direct message outside its
 * conversation: a row of the bell and a line of the search window that
 * carry them are marked data-pg-secret, so neither the text nor the picture
 * tells them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');

function assistant_screen_direct_marks_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_screen_direct_marks_which_channel()
{
	pg_assert_true(ws_unwatched_channel(array('kind' => 'direct')));
	pg_assert_false(ws_unwatched_channel(array('kind' => 'public')));
	pg_assert_false(ws_unwatched_channel(array('kind' => 'private')));
	pg_assert_false(ws_unwatched_channel(null));
}

function test_screen_direct_marks_the_bell_row()
{
	pg_assert_contains("'unwatched' => ws_unwatched_channel(", assistant_screen_direct_marks_source('includes/workspace/notify.php'));
	pg_assert_contains("\$display['unwatched']", assistant_screen_direct_marks_source('includes/notifications.php'));
	pg_assert_contains("'unwatched' => \$display['unwatched']", assistant_screen_direct_marks_source('includes/panel/notifications.php'));

	$script = assistant_screen_direct_marks_source('assets/js/backend.src.js');
	pg_assert_contains("'<p class=\"pg-list-row-text pg-bell-excerpt\"' + (row.unwatched ? ' data-pg-secret=\"\"' : '') + '>'", $script);
}

function test_screen_direct_marks_the_search_line()
{
	pg_assert_contains("'unwatched'  => ws_unwatched_channel(\$channel)", assistant_screen_direct_marks_source('includes/workspace/palette.php'));
	pg_assert_contains("if (item.unwatched) {\n                row.setAttribute('data-pg-secret', '');", assistant_screen_direct_marks_source('assets/js/pg_search_window.js'));
}
