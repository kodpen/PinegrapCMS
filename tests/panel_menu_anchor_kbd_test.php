<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two rules of the panel's frame: a section link of the Visitors menu is a
 * whole pointer target (24px), and the search field's key hint is not faded
 * below a readable contrast.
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

// The bodies of every rule whose selector ends in $selector, comments left
// out, joined.
function panel_menu_anchor_kbd_rules($selector)
{
	$css = preg_replace('~/\*.*?\*/~s', '', (string) pg_test_css_bundle_text('assets/css/backend.min.css'));
	preg_match_all('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $matches);

	return implode("\n", $matches[1]);
}

// The links stand right under each other, so WCAG 2.5.8 leaves no spacing to
// make up for a lower one.
function test_panel_menu_anchor_is_a_whole_pointer_target()
{
	$rules = panel_menu_anchor_kbd_rules('a.pg-menu-anchor');

	pg_assert_true($rules !== '', 'the section link has a rule');
	pg_assert_true(preg_match('/min-height:\s*1\.5rem/', $rules) === 1, 'a section link is at least 1.5rem high');
	pg_assert_true(preg_match('/font-size:\s*0?\.8125rem/', $rules) === 1, 'its text stays smaller than an entry\'s');
}

// The hint takes the field's ink, already the quiet one: any fading takes it
// under 4.5:1.
function test_panel_search_key_hint_is_not_faded()
{
	$rules = panel_menu_anchor_kbd_rules('.pg-searchbar-kbd');

	pg_assert_true($rules !== '', 'the key hint has a rule');
	pg_assert_false(strpos($rules, 'opacity') !== false, 'the key hint is not faded');
}

// The field is named by the words it shows; a label of its own ("Search")
// differed from the seen "Search..." (WCAG 2.5.3).
function test_panel_search_field_is_named_by_its_text()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

	pg_assert_same(1, preg_match('/<button type="button" class="pg-searchbar-field[^>]*>/', $source, $match), 'the field is a button');
	pg_assert_false(strpos($match[0], 'aria-label') !== false, 'it has no name beside its text');
	pg_assert_contains('<span class="pg-searchbar-text">\' . lang(\'Search...\') . \'</span>', $source, 'its text is translated');
}
