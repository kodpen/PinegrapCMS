<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page panel's theme and style preview (preview_theme.php,
 * preview_style.php, includes/fn/theme_preview.php): an id that names no
 * theme is previewed as the activated theme, a style or theme deleted since
 * it was picked is not written, and a previewed theme deleted under the
 * preview links no stylesheet (get_page_content.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/theme_preview.php');

function theme_preview_requests_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_theme_preview_requested_id_reads_none_a_number_or_nothing()
{
	pg_assert_same('', pg_theme_preview_requested_id(''), 'an empty id is the None option');
	pg_assert_same('', pg_theme_preview_requested_id('  '), 'blanks are the None option');
	pg_assert_same('12', pg_theme_preview_requested_id('12'), 'a number is a theme id');
	pg_assert_same('12', pg_theme_preview_requested_id('012'), 'a leading zero names the same theme');
	pg_assert_same('7', pg_theme_preview_requested_id(7), 'an integer is a theme id');
	pg_assert_same(null, pg_theme_preview_requested_id(null), 'not given: the activated theme');
	pg_assert_same(null, pg_theme_preview_requested_id('0'), '0 names no theme');
	pg_assert_same(null, pg_theme_preview_requested_id('abc'), 'a word names no theme');
	pg_assert_same(null, pg_theme_preview_requested_id('5x'), 'a number with a tail names no theme');
	pg_assert_same(null, pg_theme_preview_requested_id('-3'), 'a negative number names no theme');
	pg_assert_same(null, pg_theme_preview_requested_id(array('5')), 'an array names no theme');
}

function test_preview_theme_keeps_only_a_theme_that_exists()
{
	$source = theme_preview_requests_test_source('preview_theme.php');

	pg_assert_contains("pg_theme_preview_requested_id(\$_GET['id'] ?? null)", $source, 'the id is read through the shared rule');
	pg_assert_contains('!pg_theme_preview_theme_exists($requested_theme_id)', $source, 'a missing theme falls back to the activated one');
	pg_assert_same(false, strpos($source, "preview_theme_id'] = \$_GET['id']"), 'the raw id never reaches the session');
}

function test_preview_style_writes_no_deleted_style_or_theme()
{
	$source = theme_preview_requests_test_source('preview_style.php');

	pg_assert_contains('pg_theme_preview_style_exists($picked_style_id)', $source, 'a missing style is not kept as the pick');
	pg_assert_contains("pg_theme_preview_style_exists(\$_SESSION['software']['preview_style'][\$preview_style_key])", $source, 'Set writes no deleted style');
	pg_assert_contains("pg_theme_preview_theme_exists(\$_SESSION['software']['preview_theme_id'])", $source, 'Set keeps no row for a deleted theme');
}

function test_deleted_preview_theme_links_no_stylesheet()
{
	$source = theme_preview_requests_test_source('get_page_content.php');
	$start = strpos($source, "\$query = \"SELECT id, name FROM files WHERE id = ?\";");

	pg_assert_true($start !== false, 'the preview theme query is found');

	$block = substr($source, $start, 900);

	pg_assert_contains('if ($row) {', $block, 'the stylesheet is linked only for a theme found');
}
