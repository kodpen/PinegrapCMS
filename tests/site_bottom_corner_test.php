<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The round button of the site chat (chat.php) beside the open cookie notice
 * (assets/js/pg_consent.js): the button stands above the notice while the
 * two would meet, is hidden where there is no room, and comes back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/consent_js_focus_test.php');
require_once(__DIR__ . '/chat_site_text_size_test.php');

// A page 390 by 800: the notice from $top to 788 over the width, the chat's
// button 56 high at 724, moved by the lift the script sets. As in a browser,
// taking off a class that is not there calls the observer too.
function site_bottom_corner_test_run($code, $top = 600)
{
	$before = <<<'JS'
var noticeTop = NOTICE_TOP, exit = '', lift = 0, seen = [], calls = 0;
root.getBoundingClientRect = function () { return card.hidden ? rect(0, 0, 0, 0) : root.classList.contains('pg-cc-top') ? rect(12, 12 + 788 - noticeTop, 12, 378) : rect(noticeTop, 788, 12, 378); };
card.getBoundingClientRect = root.getBoundingClientRect;
var bubble = el('bubble'), text = el('text');
bubble.getBoundingClientRect = function () { var open = chat.classList.contains('pinegrap-chat-open'), up = open ? 0 : lift; return rect(724 - up, 780 - up, 314, 370); };
chat = el('chat');
chat.kids = [bubble, text];
chat.querySelector = function () { return bubble; };
chat.style = { setProperty: function (n, v) { if (n === '--pinegrap-chat-lift') { lift = parseFloat(v); } } };
['add', 'remove'].forEach(function (n) {
    var own = chat.classList[n];
    chat.classList[n] = function (c) { own(c); if (++calls > 50) { throw new Error('the observer calls itself without an end'); } seen.forEach(function (fn) { fn(); }); };
});
window.MutationObserver = function (fn) { this.observe = function (node) { if (node === chat) { seen.push(fn); } }; };
var MutationObserver = window.MutationObserver;
window.getComputedStyle = function () { return { getPropertyValue: function () { return exit; } }; };
function now() { return [lift, chat.classList.contains('pinegrap-chat-no-room')]; }
JS;

	return consent_js_focus_test_run($code, str_replace('NOTICE_TOP', (int) $top, $before));
}

function test_site_bottom_corner_button_stands_above_the_open_notice()
{
	$result = site_bottom_corner_test_run('out = [now()]; fire("resize"); out.push(now()); noticeTop = 300; fire("resize"); out.push(now()); press(accept); out.push(now());');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(192, false), $result[0], '12 px above the notice');
	pg_assert_same(array(192, false), $result[1], 'looked at again, it stays');
	pg_assert_same(array(492, false), $result[2], 'a notice that grew takes it higher');
	pg_assert_same(array(0, false), $result[3], 'back in its corner once the notice closes');
}

function test_site_bottom_corner_button_hides_without_room()
{
	$result = site_bottom_corner_test_run('out = [now()]; noticeTop = 600; fire("resize"); out.push(now());', 40);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(0, true), array(192, false)), $result, 'hidden under a notice of the window\'s height, back when it shrinks');
}

function test_site_bottom_corner_kiosk_exit_goes_between()
{
	$result = site_bottom_corner_test_run('exit = "64px"; fire("resize"); out = now();');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(256, false), $result);
}

// On a wide window the two stand side by side.
function test_site_bottom_corner_button_stays_where_nothing_meets()
{
	$result = site_bottom_corner_test_run('bubble.getBoundingClientRect = function () { return rect(724, 780, 1364, 1420); }; fire("resize"); out = now();');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(0, false), $result);
}

function test_site_bottom_corner_last_touched_window_lies_on_top()
{
	$result = site_bottom_corner_test_run('function up() { return root.classList.contains("pg-cc-front"); } chat.classList.add("pinegrap-chat-open"); out = [now()[0], up()];'
		. ' fire("pointerdown", {target: card}); out.push(up()); fire("focusin", {target: text}); out.push(up());'
		. ' chat.classList.remove("pinegrap-chat-open"); out.push(now()[0]);');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(0, false, true, false, 192), $result, 'the open chat keeps its corner; the notice comes forward when pressed, the chat when it takes the focus');
}

// The style block and the script name the same marks.
function test_site_bottom_corner_marks_are_read_by_the_chat()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js');
	$css = chat_site_text_size_block();

	foreach (array('--pinegrap-chat-lift', '--pinegrap-chat-exit', 'pinegrap-chat-no-room') as $mark) {
		pg_assert_contains("'" . $mark . "'", $script);
		pg_assert_contains($mark, $css);
	}

	pg_assert_same(1, preg_match('/#pg-chat-site:not\(\.pinegrap-chat-open\) \{ z-index: (\d+)/', $css, $closed));
	pg_assert_same(1, preg_match('/\.pg-cc \{[^}]*z-index: (\d+)/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css'), $notice));
	pg_assert_true($closed && $notice && (float) $closed[1] < (float) $notice[1], 'the closed chat lies under the notice');
}
