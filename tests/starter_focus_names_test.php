<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Starter site and the keyboard: every theme stylesheet that takes the
 * browser's outline away draws its own ring for :focus-visible, and the links
 * of the site's regions that show an icon only, the header's search box and
 * the footer's e-mail box have a name a screen reader says.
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

// The theme stylesheets that take an outline away, name => contents.
function starter_focus_themes()
{
	$themes = array();

	foreach ((array) glob(pg_test_starter_path('english_default', 'files/theme-*.css')) as $path) {
		$css = str_replace("\r\n", "\n", (string) pg_test_read_source($path));

		if (preg_match('/outline:\s*(none|0)\b/', $css)) {
			$themes[basename($path)] = $css;
		}
	}

	return $themes;
}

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

function test_starter_focus_every_theme_draws_a_ring()
{
	$themes = starter_focus_themes();
	pg_assert_true(count($themes) >= 4, 'the theme stylesheets are found');

	$controls = array('a', 'button', 'input[type="submit"]', 'input[type="checkbox"]', 'input[type="radio"]', 'summary', 'label.check-box input:focus-visible + .unchecked');

	foreach ($themes as $name => $css) {
		pg_assert_true(preg_match('/\na:focus-visible,\n([^{}]+)\{([^}]*outline: 2px solid[^}]*)\}/', $css, $ring) === 1, $name . ': a ring for the keyboard');

		$selectors = array_map('trim', explode(',', "a:focus-visible,\n" . $ring[1]));

		foreach ($controls as $control) {
			$selector = (strpos($control, ':focus-visible') === false) ? $control . ':focus-visible' : $control;
			pg_assert_true(in_array($selector, $selectors, true), $name . ': ' . $selector);
		}

		// One colour alone is lost on a part of the design in that colour.
		pg_assert_contains('outline: 2px solid #222 !important', $ring[2], $name . ': the dark line');
		pg_assert_contains('box-shadow: 0 0 0 4px #fff !important', $ring[2], $name . ': the light line');

		pg_assert_true(preg_match('/\nselect:focus-visible \{[^}]*outline: 2px solid #222 !important/', $css) === 1, $name . ': a list');
		pg_assert_true(preg_match('/\n\.checkbox-option:has\(input:focus-visible\),\n\.radio-option:has\(input:focus-visible\) \{[^}]*outline: 2px solid/', $css) === 1, $name . ': the drawn check boxes');
	}
}

function test_starter_focus_ring_is_the_same_in_every_theme()
{
	$blocks = array();

	foreach (starter_focus_themes() as $name => $css) {
		$from = strpos($css, '/* The ring of the control the keyboard is on.');
		$to = strpos($css, "\n.checkbox-option,\n", (int) $from);
		pg_assert_true($from !== false && $to !== false, $name . ': the block is found');
		$blocks[] = substr($css, (int) $from, (int) $to - (int) $from);
	}

	pg_assert_same(1, count(array_unique($blocks)), 'the themes carry one block');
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

// A button takes the focus and a press of Enter or Space; a div with a click
// handler takes neither.
function test_starter_focus_menu_button_is_a_button()
{
	$rows = starter_focus_rows('cregion') . starter_focus_rows('style');
	$found = preg_match_all('~<(\w+)\b([^>]*\bmobile-toggle\b[^>]*)>~', $rows, $toggles, PREG_SET_ORDER);

	pg_assert_true($found >= 2, 'the menu buttons are found');

	foreach ($toggles as $toggle) {
		pg_assert_same('button', $toggle[1], $toggle[0]);
		pg_assert_contains('type="button"', $toggle[2], 'it sends no form');
		pg_assert_contains('aria-label="Menu"', $toggle[2], 'it has a name');
		pg_assert_contains('aria-expanded="false"', $toggle[2], 'it says that the menu is closed');
	}
}

// A link is named by its text, its label or its picture's alt text. The
// fields of a layout are filled by the records, so a link holding one counts
// as named; the blog posts' own pictures are read from form_data.
function test_starter_focus_picture_and_card_links_have_a_name()
{
	$found = 0;

	foreach (array('form_list_view_pages', 'pregion') as $table) {
		preg_match_all('~<a\s([^>]*\bhref=[^>]*)>(.*?)</a>~s', starter_focus_rows($table), $links, PREG_SET_ORDER);

		foreach ($links as $link) {
			if (!preg_match('~<(?:i|img)\s~', $link[2]) || trim(str_replace('&nbsp;', ' ', strip_tags($link[2]))) !== '') {
				continue;
			}

			$found++;
			pg_assert_true(preg_match('/\baria-label="[^"]+"/', $link[1]) === 1 || preg_match('/<img\s[^>]*\balt="[^"]+"/', $link[2]) === 1, $table . ': ' . $link[0]);
		}
	}

	pg_assert_true($found >= 6, 'the links are found: ' . $found);

	// form_id, field 293 is the post's media.
	$posts = preg_match_all('~,293,\'[^\']*<img\s[^>]*>~', starter_focus_rows('form_data'), $media);
	pg_assert_true($posts > 0, 'the posts with a picture are found');

	foreach ($media[0] as $value) {
		pg_assert_true(preg_match('/\balt="[^"]+"/', $value) === 1, 'a post\'s picture: ' . $value);
	}
}
