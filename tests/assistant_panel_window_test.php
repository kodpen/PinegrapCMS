<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Assistant column while a modal window is open
 * (assets/js/pg_assistant_panel.js place(), pg_assistant_watch.js and
 * assets/css/backend.src.css, #17366): the column moves into the top open
 * dialog so it stays above the backdrop and reachable, comes back as the
 * window starts closing, leaves Escape to the window, gives the focus back
 * inside it; the reader reads the window it lives in; docked, the window
 * keeps to the screen left of the column.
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

function assistant_panel_window_test_js($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

function test_assistant_panel_window_hosts_the_column()
{
	$js = assistant_panel_window_test_js('pg_assistant_panel.js');

	pg_assert_contains('document.querySelectorAll("dialog.dialog[open]")', $js, 'dialogs only: a drawer lies over the column\'s own edge');
	pg_assert_contains('!open[i].classList.contains("hiding") && !column.contains(open[i]) && modal(open[i])', $js, 'the top open modal one, not one opened from the column');
	pg_assert_contains('wanted.appendChild(column);', $js, 'the column moves into the window');
	pg_assert_contains('return covered(open[i]) ? null : open[i];', $js, 'not into a window its own card opened, where it is not docked and would cover it');
	pg_assert_contains('event.target.toggleAttribute("data-pg-assistant-own", pressedHere);', $js, 'known by where the press that opened it was');
	pg_assert_contains('home.insertBefore(column, ', $js, 'and back to its place');
	pg_assert_contains('document.addEventListener("shown.bs.dialog", place);', $js, 'placed once a window is shown');
	pg_assert_contains('document.addEventListener("hide.bs.dialog", function () {' . "\n" . '            window.setTimeout(place, 0);', $js, 'out as it starts closing');
	pg_assert_contains('document.addEventListener("close", function (event) {', $js, 'a window closed without Bootstrap');
}

function test_assistant_panel_window_keys_and_focus()
{
	$js = assistant_panel_window_test_js('pg_assistant_panel.js');

	pg_assert_contains('!isOpen() || (host() && (host().tagName === "DIALOG")) || !over()', $js, 'Escape inside a window closes the window, not the column');
	pg_assert_contains('back = (lastOutside && host().contains(lastOutside)) ? lastOutside : host();', $js, 'shutting the column gives the focus back inside the window');
	pg_assert_contains('if (!host() && isOpen() && phone && phone.matches && talk && !column.contains(document.activeElement)) {', $js, 'a phone column takes the focus its window\'s inert opener could not');
}

function test_assistant_panel_window_is_read()
{
	$js = assistant_panel_window_test_js('pg_assistant_watch.js');

	pg_assert_contains('return !column.contains(node) && shown(node);', $js, 'the window the column lives in is read');
	pg_assert_false(strpos($js, '!node.contains(column)') !== false, 'not left out for holding the column');
	pg_assert_contains('(node === column)', $js, 'the column itself is never read');
}

function test_assistant_panel_window_docked_css()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/@media \(min-width: 1200px\) \{\s*\.dialog\.pg-assistant-host:has\(> \.pg-assistant:not\(\[hidden\]\)\):not\(\.dialog-fullscreen\) \{\s*right: clamp\(18rem, 24vw, 22\.5rem\);/', $css), 'docked, the window keeps to the left of the open column');
}
