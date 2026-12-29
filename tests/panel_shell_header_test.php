<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins, by source, the panel header details: the search buttons and the bell
 * have an accessible name, the Ctrl+K hint follows the platform's modifier,
 * the licence diagnostic is
 * translated and shown for technical failures only, and the legacy layers
 * (json2, the Ctrl+Y outline toggle, the feedback popup) are gone.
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

function test_panel_shell_search_and_bell_are_named()
{
	$header = pg_test_function_source('output_header');

	pg_assert_same(2, substr_count($header, 'data-pg-search-open aria-haspopup="dialog"'), 'the field and the button open the search box');
	pg_assert_same(1, substr_count($header, 'data-pg-search-open aria-haspopup="dialog" aria-label="\' . lang(\'Search\') . \'"'), 'the button, an icon alone, is named');
	pg_assert_contains('<span class="pg-searchbar-text">\' . lang(\'Search...\') . \'</span>', $header, 'the field is named by the text it shows');
	pg_assert_false(strpos($header, 'SearchBox') !== false, 'the box is drawn by its script, no markup of its own');
	pg_assert_contains('<span class="visually-hidden">\' . h(lang(\'Notifications\')) . \'</span>', $header, 'the bell is named beside its count');
	pg_assert_false(strpos($header, '⌘+Q') !== false, 'Command+Q quits the browser: not offered');
	pg_assert_same(1, substr_count($header, '<span data-pg-mod>Ctrl</span>+K'), 'the Ctrl+K hint follows the platform');
}

function test_panel_shell_script_leftovers()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("document.querySelectorAll('[data-pg-mod]')", $js, 'the modifier rewrite reaches the header hint');
	pg_assert_same(0, preg_match('/SearchBox|#search_results|srch-/', $js), 'nothing of the old search box is left');
	pg_assert_false(strpos($js, 'show_draw_lines') !== false, 'the Ctrl+Y outline toggle is gone');
}

function test_panel_shell_licence_diagnostic()
{
	$check = pg_test_function_source('license_check');

	pg_assert_contains("(pg_license_error_notice(\$error_code) === '')", $check, 'no diagnostic for a key the server answered for');
	pg_assert_contains("h(lang('Diagnostic'))", $check, 'the summary is translated');
	pg_assert_contains("h(lang('Response')) . ': '", $check, 'the response label is translated');
	pg_assert_false(strpos($check, 'style="font-size:.65rem"') !== false, 'its look is in the stylesheet');
}

function test_panel_shell_legacy_layers_gone()
{
	pg_assert_false(strpos(pg_test_function_source('output_control_panel_header_includes'), 'json2') !== false, 'no JSON polyfill');

	$menu = pg_test_function_source('pg_account_menu');

	pg_assert_false(strpos($menu, 'window.open(') !== false, 'the feedback row opens no popup window');
	pg_assert_contains('<a id="feedback_link" class="menu-item" href="#" role="button" aria-haspopup="dialog" aria-controls="pg_feedback">', $menu, 'it opens the Send feedback window of the panel');
	pg_assert_false(strpos($menu, 'forms.office.com') !== false, 'no outside form');
}
