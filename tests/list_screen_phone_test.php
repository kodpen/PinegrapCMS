<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's list screens on a phone: the toolbar's and the
 * list's fields are 16px on a touch screen so iOS does not zoom in on them,
 * a touch outside a title popover's control hides it and the bulk buttons
 * of a selection keep one line, and All Orders' status select is not cut to
 * the same few letters. Pins assets/css/backend.src.css and
 * assets/js/backend.src.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function list_screen_phone_test_css()
{
	return (string) pg_css_bundle_text('assets/css/backend.min.css');
}

// The rules of every block of the sheet opened by $media, joined.
function list_screen_phone_test_blocks($media)
{
	$css = list_screen_phone_test_css();
	$head = '@media ' . $media . ' {';
	$out = '';
	$from = 0;
	$len = strlen($css);

	while (($at = strpos($css, $head, $from)) !== false) {
		$depth = 0;

		for ($i = $at + strlen($head) - 1; $i < $len; $i++) {
			if ($css[$i] === '{') {
				$depth++;
			} elseif ($css[$i] === '}') {
				$depth--;

				if ($depth === 0) {
					break;
				}
			}
		}

		$out .= substr($css, $at, $i - $at + 1) . "\n";
		$from = $i;
	}

	return $out;
}

// The declarations of the first rule whose selector list holds $selector.
function list_screen_phone_test_rule($css, $selector)
{
	$quoted = preg_quote($selector, '/');

	if (!preg_match('/(?:^|[\n,{])\s*' . $quoted . '\s*(?:,[^{}]*)?\{([^}]*)\}/', $css, $m)) {
		return null;
	}

	return $m[1];
}

function test_list_screen_phone_toolbar_fields_take_16px_on_touch()
{
	// The toolbar search and the filter selects were 14px (form-control-sm):
	// iOS zoomed the page in on a tap and left it zoomed.
	$touch = list_screen_phone_test_blocks('(pointer: coarse)');
	$field = ':is(input:not([type="checkbox"], [type="radio"], [type="range"], [type="color"]), select, textarea)';

	foreach (array('.pg-toolbar ', '#button_bar ', '.pg-list-table ') as $scope) {
		$rule = list_screen_phone_test_rule($touch, $scope . $field);
		pg_assert_true($rule !== null, $scope . 'fields have a touch rule');
		pg_assert_true(strpos((string) $rule, 'font-size: var(--pg-text-field-touch)') !== false, $scope . 'fields are 16px on touch');
	}
}

function test_list_screen_phone_touch_outside_hides_a_title_popover()
{
	// A hover popover opened by a tap (a list row's SEO score, a row
	// button's name) has no mouse to leave on a touch screen: it stayed over
	// the list until another one opened.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($source, 'function pgTouchHidesTitlePopovers(');
	pg_assert_true($start !== false, 'pgTouchHidesTitlePopovers() is in backend.src.js');
	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);

	pg_assert_true(strpos($body, "aria-describedby~=") !== false, 'it finds the control by the id the popover gave it');
	pg_assert_true(strpos($body, 'control.contains(target)') !== false, 'a touch on the control itself keeps it');
	pg_assert_true(strpos($body, 'tip.remove()') !== false, 'a popover whose control was redrawn is removed');
	pg_assert_true(strpos($body, 'tip.contains(target)') !== false, 'a touch inside the popover keeps it');
	pg_assert_true(strpos($body, "pgUI.popover.hide(control)") !== false && strpos($body, "pgUI.tooltip.hide(control)") !== false, 'it hides popovers and tooltips through pgUI');
	pg_assert_true(preg_match("/document\.addEventListener\('touchstart', pgTouchHidesTitlePopovers, \{ capture: true, passive: true \}\)/", $source) === 1, 'it listens to every touch, before the page does');
}

function test_list_screen_phone_bulk_buttons_keep_one_line()
{
	// A selected row on Contacts grew the bar from one line to five and
	// pushed the row 210 px down the screen.
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');
	$rule = (string) list_screen_phone_test_rule($phone, '.pg-list-table-actions');

	pg_assert_true(strpos($rule, 'flex-wrap: nowrap') !== false, 'the bulk buttons stay on one line');
	pg_assert_true(strpos($rule, 'overflow-x: auto') !== false, 'wider ones scroll sideways');
	pg_assert_true(strpos($rule, 'min-width: 0') !== false, 'the strip shrinks to the bar');
	pg_assert_true(preg_match('/flex:\s*1 1 \d/', $rule) === 1, 'the strip takes the rest of the first line');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, '.pg-list-table-actions > *'), 'flex: 0 0 auto') !== false, 'a button keeps its width in the strip');
}

function test_list_screen_phone_orders_status_select_is_readable()
{
	// All Orders on a 390 px phone: Sort, the status select, the type select
	// and the filters button shared one row, which left the status select
	// 66 px and cut Incomplete and Complete to the same "Tamaml…".
	$phone = list_screen_phone_test_blocks('(max-width: 575.98px)');
	$bar = (string) list_screen_phone_test_rule($phone, '.pg-orders-bar-end');
	pg_assert_true(strpos($bar, 'flex-wrap: nowrap') === false, 'the controls may take a second row');

	$status = (string) list_screen_phone_test_rule($phone, '.pg-orders-bar-end > .pg-toolbar-filter:has(#status)');
	pg_assert_true(preg_match('/flex:\s*1 1 (\d+(?:\.\d+)?)rem/', $status, $m) === 1 && (float) $m[1] >= 10, 'the status select keeps room for its longest word');
}
