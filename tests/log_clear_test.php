<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for clearing a whole log (includes/fn/log_clear.php): the menu row,
 * the toolbar's overflow menu, and that the Performance, Firewall and 404
 * logs draw the row and take the post by one rule. The rule itself,
 * pg_log_clear_allowed(), is in tests/site_log_language_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/log_clear.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_clear.php');
}

function test_log_clear_item_asks_and_posts()
{
	$item = pg_log_clear_item('view_x_log.php?range=30&search="a"', 'Clear "it"? For good.');

	pg_assert_contains('<form method="post" action="view_x_log.php?range=30&amp;search=&quot;a&quot;" class="disable_shortcut">', $item, 'posts to the address given, Ctrl+S off');
	pg_assert_contains('name="submit_clear"', $item);
	pg_assert_contains('data-confirm-content="Clear &quot;it&quot;? For good."', $item, 'the question is asked by the shared handler');
	pg_assert_false(strpos($item, 'onsubmit') !== false, 'no browser box');
	pg_assert_contains('value="delete"', $item, 'the dialog reads the act as a delete');
	pg_assert_contains(lang('Clear Log'), $item);
}

function test_log_clear_menu_is_drawn_only_with_a_row()
{
	pg_assert_same('', pg_log_clear_menu(''), 'no row, no menu button');

	$menu = pg_log_clear_menu('<li>x</li>');
	pg_assert_contains('data-bs-toggle="menu"', $menu);
	pg_assert_contains('<ul class="menu pg-menu-end"><li>x</li></ul>', $menu);
}

// The button hides and the server refuses by the same answer, before
// anything is emptied.
function test_log_screens_clear_by_one_rule()
{
	$screens = array(
		'view_performance_log.php' => 'TRUNCATE perf_stats',
		'view_waf_log.php'         => 'TRUNCATE waf_log',
		'view_not_found_log.php'   => 'db("DELETE FROM not_found_log")',
	);

	foreach ($screens as $file => $emptied) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$rule = strpos($source, "\$can_clear = pg_log_clear_allowed(MASS_DELETION, defined('USER_ROLE') ? USER_ROLE : null);");
		$refused = strpos($source, 'pg_log_clear_require($can_clear);');
		$done = strpos($source, $emptied);

		pg_assert_true($rule !== false, $file . ': the shared rule');
		pg_assert_true($refused !== false && $refused > $rule && $refused < $done, $file . ': refused before the log is emptied');
		pg_assert_contains('$can_clear ? pg_log_clear_item(', $source, $file . ': the row hides by the same answer');
		pg_assert_contains('pg_log_clear_menu(', $source, $file . ': in the overflow menu');
		pg_assert_false(strpos($source, 'return confirm(') !== false, $file . ': no browser box');
	}
}
