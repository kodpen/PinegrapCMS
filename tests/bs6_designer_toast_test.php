<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the visual editor's notice (sdToast() in
 * style_designer.js): drawn by the panel's pgToast() in the editor's own
 * stack, an accessible close button, the live region roles, removal on
 * hidden, and the stack's rules in style_designer.css on --pg-* tokens.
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

// The sdToast() and _dismissToast() source, from the function to the next
// section banner.
function bs6_designer_toast_source()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
	$start = strpos($source, 'function sdToast(msg, type, duration, apart)');
	pg_assert_true($start !== false, 'sdToast() keeps its signature');
	$end = strpos($source, '// =========================', (int) $start);
	return (string) substr($source, (int) $start, $end === false ? 4000 : $end - $start);
}

function bs6_designer_toast_css()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$start = strpos($css, 'TOAST NOTIFICATIONS');
	pg_assert_true($start !== false, 'toast section in style_designer.css');
	$end = strpos($css, '/* =========================', (int) $start + 30);
	return (string) substr($css, (int) $start, $end === false ? 3000 : $end - $start);
}

// The editor's notice is the panel's: pgToast() draws it in the editor's own
// stack, with the sd-toast class the stack's width rules read.
function test_bs6_designer_toast_markup()
{
	$js = bs6_designer_toast_source();

	pg_assert_contains('return window.pgToast.make({', $js);
	pg_assert_contains("className: 'sd-toast'", $js);
	pg_assert_contains('container: container,', $js);
	pg_assert_true(strpos($js, "'toast-body") === false, 'own toast markup left');
	pg_assert_true(strpos($js, 'sd-toast-visible') === false, 'own show class left');
	pg_assert_true(strpos($js, 'sd-toast-dismiss') === false, 'own close glyph left');
}

function test_bs6_designer_toast_uses_pgui()
{
	$js = bs6_designer_toast_source();

	pg_assert_contains('sticky: !(dur > 0),', $js, 'a duration of 0 keeps the toast until it is closed');
	pg_assert_contains("variant: tones[type] || 'info',", $js);
	pg_assert_contains('toast.parentNode.removeChild(toast)', $js);
	pg_assert_contains('pgUI.toast.find(toast)', $js);
}

// Close, the roles and the removal are pgToast()'s (backend.src.js).
function test_bs6_designer_toast_accessible()
{
	$js = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/backend.src.js');
	$start = strpos($js, 'function pgToastMake(');
	pg_assert_true($start !== false, 'pgToastMake() is there');
	$js = substr($js, (int) $start, 9000);

	pg_assert_contains("close.setAttribute('aria-label', lang('Close'));", $js);
	pg_assert_contains("event.stopPropagation();\n            hide();", $js, 'Close is not a click on a toast that is a route');
	pg_assert_contains("el.setAttribute('role', variant === 'danger' ? 'alert' : 'status');", $js);
	pg_assert_contains("el.setAttribute('aria-live', variant === 'danger' ? 'assertive' : 'polite');", $js);
	pg_assert_contains("el.setAttribute('aria-atomic', 'true');", $js);
	pg_assert_contains("pgUI.toast.on(el, 'hidden', function () { el.remove(); });", $js);
}

function test_bs6_designer_toast_css_tokens()
{
	$css = bs6_designer_toast_css();

	pg_assert_true(!preg_match('/#[0-9a-f]{3,6}\b/i', $css), 'fixed colours in the toast rules');
	pg_assert_true(!preg_match('/var\(\s*--bs-(?!toast-)/', $css), 'toast rules read a --bs-* variable');
	pg_assert_true(strpos($css, 'sd-toast-visible') === false, 'own show class rule left');
	pg_assert_true(strpos($css, '.sd-toast.theme-') === false, 'no look of its own: the panel toast\'s');
}

// Below the small breakpoint the stack spans the screen with 12 px at each
// side and a toast is no wider than the stack, so a long message wraps
// inside a phone-width editor instead of running off its left edge.
function test_bs6_designer_toast_phone_width()
{
	$css = bs6_designer_toast_css();

	// Anchored on the toast container inside the block, so another
	// 575.98px block elsewhere in the file cannot stand in for it.
	pg_assert_true((bool) preg_match('/@media \(max-width: 575\.98px\) \{\s*(\.sd-toast-container \{.*?)\n\}/s', $css, $m), 'narrow-screen toast rule');
	$rule = preg_replace('/\s+/', ' ', isset($m[1]) ? $m[1] : '');
	pg_assert_true((bool) preg_match('/^\.sd-toast-container \{[^}]*left: 12px;[^}]*right: 12px;[^}]*max-width: none;/', $rule), 'stack spans the screen');
	pg_assert_true((bool) preg_match('/\.sd-toast \{[^}]*--bs-toast-max-width: 100%;/', $rule), 'toast no wider than the stack');
	// Wider screens keep the bottom-right stack, 400 px at most.
	pg_assert_contains('position: fixed; bottom: 24px; right: 24px;', $css);
	pg_assert_contains('--bs-toast-max-width: 400px;', $css);
}
