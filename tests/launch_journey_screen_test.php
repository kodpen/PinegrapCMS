<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the launch journey's dashboard cards and dialogs are drawn
 * (assets/js/pg_dash_cards_launch.js, the launch rule blocks of
 * assets/css/pg_dash.src.css) and the hint line's markup: the go-live
 * check's long lines on a phone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function launch_journey_screen_test_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_launch.js');
}

function launch_journey_screen_test_css()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css');
}

// The shared gathered line keeps its text on one line (white-space: nowrap);
// in the go-live check a step's line ("SPF record found, DKIM record missing,
// DMARC record not checked") ran past a phone's dialog and was cut off.
function test_launch_journey_screen_golive_line_wraps()
{
	$css = launch_journey_screen_test_css();

	pg_assert_true((bool) preg_match('/\.pg-dash-golive \.pg-gather-line \{[^}]*white-space: normal;/', $css), 'the line breaks');
	pg_assert_true((bool) preg_match('/\.pg-dash-golive \.pg-gather-line > span:not\(\.pg-gather-line-end\) \{[^}]*min-width: 0;[^}]*overflow-wrap: anywhere;/', $css), 'its text shrinks and breaks a long word');
}
