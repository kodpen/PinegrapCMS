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

// "Fix" on a step done in Site Settings opened the settings over the go-live
// check, which stayed open behind them: once the step was fixed and Site
// Settings closed, the check still listed it. The check closes first, then
// the settings open, and "Ready to go live?" reads the check anew.
function test_launch_journey_screen_golive_fix_closes_check()
{
	$js = launch_journey_screen_test_js();

	pg_assert_contains('function golivegroup(title, rows, labels, leave)', $js, 'a group knows how to leave the dialog');
	pg_assert_contains('golivegroup(labels.must, golive.must, labels, leave)', $js, 'must be fixed');
	pg_assert_contains('golivegroup(labels.worth, golive.worth, labels, leave)', $js, 'worth a look');
	pg_assert_true((bool) preg_match('/if \(step\.url\.charAt\(0\) === "#"\) \{\s*fix\.addEventListener\("click", function \(event\) \{\s*event\.preventDefault\(\);\s*leave\(step\.url\);/', $js), 'a settings address leaves the dialog first');
	pg_assert_contains('pgUI.dialog.hide(parts.root).then(function () {', $js, 'the settings open once the dialog has closed');
}

// The First week and Start here rows drew their name in the one-line list
// head, so on a phone "First order or form entry" ended in an ellipsis
// beside its pill. Their heads wrap, as the set-up card's do.
function test_launch_journey_screen_row_names_wrap()
{
	$js = launch_journey_screen_test_js();
	$week = substr($js, strpos($js, 'pgDash.renderers.firstweek'));
	$start = substr($js, strpos($js, 'pgDash.renderers.starthere'));

	pg_assert_contains('el("div", "pg-list-row-head pg-list-row-head-wrap")', substr($week, 0, strpos($week, 'pgDash.renderers.starthere')), 'First week');
	pg_assert_contains('el("div", "pg-list-row-head pg-list-row-head-wrap")', $start, 'Start here');
	pg_assert_true(strpos($js, 'el("div", "pg-list-row-head")') === false, 'no row head left that cuts its name');
}

// "Go live" pressed with blockers left and "I know, go live anyway" not
// ticked only moved the focus to the box, which a phone shows as nothing:
// the note under the check now says why it did not go live.
function test_launch_journey_screen_golive_anyway_says_why()
{
	if (!defined('PG_DASHBOARD_V2')) {
		define('PG_DASHBOARD_V2', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/launch.php');
	$js = launch_journey_screen_test_js();

	pg_assert_same(lang('Some things must still be fixed. Confirm to go live anyway.'), pg_dashboard_v2_launch_labels()['confirm'], 'the server\'s own refusal, translated');
	pg_assert_true((bool) preg_match('/if \(anyway && !anyway\.checked\) \{\s*note\.textContent = labels\.confirm;\s*note\.hidden = false;\s*anyway\.focus\(\);/', $js), 'the note says it');
}

// "Don't show again" on a hint line that could not be saved gave its button
// back and said nothing, so the press looked lost. A note says it failed.
function test_launch_journey_screen_hint_off_failure_said()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_path.php');
	$html = pg_launch_journey_hint_markup('view_pages');

	pg_assert_contains('<span class="fg-emphasis-danger" role="status" data-pg-hint-failed hidden>' . h(lang('The change could not be saved.')) . '</span>', $html, 'the note, hidden');
	pg_assert_contains('var failed = line.querySelector("[data-pg-hint-failed]");', $html, 'found by the script');
	pg_assert_same(2, substr_count($html, 'off.disabled = false; failed.hidden = false;'), 'shown on a refusal and on a lost request');
	pg_assert_contains('off.disabled = true; failed.hidden = true;', $html, 'hidden again on the next press');
}

// On a phone the hint line's text went under its bulb, which stood alone
// on the first line: the bulb and the text are one part of the line.
function test_launch_journey_screen_hint_bulb_beside_text()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_path.php');
	$html = pg_launch_journey_hint_markup('view_pages');

	pg_assert_contains('<span class="d-flex align-items-baseline gap-2 flex-grow-1"><i class="bi bi-lightbulb" aria-hidden="true"></i><span>', $html, 'bulb and text together');
}
