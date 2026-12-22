<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Starter site: the links of its regions that show an icon only, the
 * header's search box and the footer's e-mail box have a name a screen
 * reader says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The lines of the dump that fill $table, with the quoting undone.
function starter_focus_rows($table)
{
	$rows = '';

	foreach (explode("\n", (string) pg_test_read_source(pg_test_starter_path('english_default', 'sql.sql'))) as $line) {
		if (strpos($line, 'INSERT INTO `' . $table . '`') === 0) {
			$rows .= strtr($line, array('\\\\' => '\\', '\\"' => '"', "\\'" => "'", '\\r' => "\r", '\\n' => "\n")) . "\n";
		}
	}

	return $rows;
}

function test_starter_focus_icon_links_have_a_name()
{
	$rows = starter_focus_rows('cregion') . starter_focus_rows('style');
	$found = preg_match_all('~<a\b([^>]*)>(?:\s|&nbsp;)*<i\b[^>]*class="ti-([a-z-]+)[^>]*>(?:\s|&nbsp;)*</i>(?:\s|&nbsp;)*</a>~', $rows, $links, PREG_SET_ORDER);

	pg_assert_true($found > 40, 'the icon links are found');

	foreach ($links as $link) {
		pg_assert_true(preg_match('/\saria-label="[^"]+"/', $link[1]) === 1, $link[0] . ' has a name');
	}

	foreach (array('Search' => 'search', 'My conversations' => 'comments', 'Facebook' => 'facebook', 'YouTube' => 'youtube') as $name => $icon) {
		pg_assert_true(preg_match('~aria-label="' . $name . '">\s*<i class="ti-' . $icon . '~', $rows) === 1, $name . ': on its own icon');
	}
}

function test_starter_focus_header_and_footer_boxes_have_a_label()
{
	preg_match_all('~<input\b[^>]*name="query"[^>]*>~', starter_focus_rows('cregion'), $boxes);
	pg_assert_true(count($boxes[0]) >= 2, 'the header search boxes are found');

	foreach ($boxes[0] as $box) {
		pg_assert_contains('aria-label="Search Site"', $box, 'the header search box');
	}

	// Page 472 (mailing-list-widget) is what the footer shows.
	pg_assert_contains('placeholder="Your Email" aria-label="Your Email"', (string) pg_test_read_source(pg_test_starter_path('english_default', 'layouts/472.php')), 'the mailing list e-mail box');
}
