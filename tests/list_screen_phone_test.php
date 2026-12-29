<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's list screens on a phone: the toolbar's and the
 * list's fields are 16px on a touch screen so iOS does not zoom in on them,
 * a touch outside a title popover's control hides it, the bulk buttons
 * of a selection keep one line, the selection bar's tools never wrap, a
 * block value in a card takes its full width, and All Orders' status
 * select is not cut to the same few letters. Pins
 * assets/css/backend.src.css, assets/js/backend.src.js and
 * assets/js/pg_list_table.js.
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

function list_screen_phone_test_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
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
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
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

function test_list_screen_phone_touch_keeps_a_folding_callout()
{
	// The settings a switch folds out (`.collapse.popover`: an event's
	// reservations, a page type's options) carry .show and an id but no
	// control describes them: a touch anywhere else removed them from the
	// page, and the save lost their fields.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = (int) strpos($source, 'function pgTouchHidesTitlePopovers(');
	$body = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, "'.popover.show[id]:not(.collapse), .tooltip.show[id]'") !== false, 'a folding callout is not taken for a hover popover');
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
	// Below 768 px the group is a run of the scrolling tools row, so it
	// never wraps and the select keeps the width of its longest word.
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');
	$bar = (string) list_screen_phone_test_rule($phone, '.pg-toolbar-tools .pg-orders-bar-end');
	pg_assert_true(strpos($bar, 'flex-wrap: nowrap') !== false, 'the controls stay on the scrolling row');

	$status = (string) list_screen_phone_test_rule($phone, '.pg-toolbar-tools .pg-orders-bar-end #status');
	pg_assert_true(preg_match('/min-width:\s*(\d+(?:\.\d+)?)rem/', $status, $m) === 1 && (float) $m[1] >= 10, 'the status select keeps room for its longest word');
}

function test_list_screen_phone_selection_bar_tools_never_wrap()
{
	// The Audit trail on a phone: one selected line drew "1 selected", then
	// Select all alone on a row, then Columns and Details on a third.
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');

	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, '.pg-list-table-bar'), 'flex-wrap: nowrap') !== false, 'the bar is one row');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, '.pg-list-table-bar > .pg-list-table-tools'), 'flex-wrap: nowrap') !== false, 'the tools never wrap');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, '.pg-list-table-actions:empty'), 'display: none') !== false, 'a list with no bulk action has no empty strip pushing the tools down');

	// "Tout sélectionner" was cut to "T…" on the Audit trail at 390 px: a
	// label with no room goes to a line outside the button, icon alone.
	$button = '.pg-list-table-bar > .pg-list-table-all';
	$all = (string) list_screen_phone_test_rule($phone, $button);
	pg_assert_true(strpos($all, 'flex-wrap: wrap') !== false && strpos($all, 'align-content: flex-start') !== false && strpos($all, 'overflow: hidden') !== false, 'a label with no room leaves the button whole');
	pg_assert_true(preg_match('/min-width:\s*36px/', $all) === 1, 'the icon always keeps its room');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, $button . ' > .bi'), 'height: 100%') !== false, 'the icon fills the height, so the second line is outside');
	$label = (string) list_screen_phone_test_rule($phone, $button . ' > .pg-btn-label');
	pg_assert_true(strpos($label, 'flex: 0 0 auto') !== false && strpos($label, 'white-space: nowrap') !== false && strpos($label, 'ellipsis') === false, 'the label is whole or not there');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, '.pg-list-table-bar > .pg-list-table-count'), 'text-overflow: ellipsis') !== false, 'the count gives way before the tools leave the bar');

	$details = (string) list_screen_phone_test_rule($phone, '.pg-list-table-details-switch .pg-btn-label');
	pg_assert_true(strpos($details, 'clip: rect(0, 0, 0, 0)') !== false && strpos($details, 'display: none') === false, 'Details is an icon and keeps its name for a screen reader');

	// With bulk actions the bar keeps two rows: a line-wide break after the
	// actions, Select all and the tools after it.
	$bulk = '.pg-list-table-bar:not(.is-empty):has(> .pg-list-table-actions:not(:empty))';
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, $bulk), 'flex-wrap: wrap') !== false, 'a selection with bulk actions takes two rows');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, $bulk . '::after'), 'flex: 0 0 100%') !== false, 'the second row starts after the actions');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');
	pg_assert_true(strpos($js, "allLabel.className = 'pg-btn-label'") !== false, 'Select all carries its label in a span');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php'), '<span class="pg-btn-label">\' . h(lang(\'Details\'))') !== false, 'Details carries its label in a span');
}

function test_list_screen_phone_block_value_takes_the_card_width()
{
	// The Audit trail's Changes table had 158 px in the card's value column
	// at 360 px: the field ran over Before and After.
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');
	$cell = '.pg-list-table-grid > tbody > tr > td:not([data-pg-col="actions"], .pg-list-table-card-more):has(table, pre, ul:not(.menu), ol, details[open])';

	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, $cell), 'padding-inline: 14px') !== false, 'a block value starts at the card edge');
	$label = (string) list_screen_phone_test_rule($phone, $cell . '::before');
	pg_assert_true(strpos($label, 'float: none') !== false && strpos($label, 'display: block') !== false, 'its label stands above it');
}

function test_list_screen_phone_row_buttons_keep_the_label_column_on_every_list()
{
	// All Offers was left out of the rule: at 390 px its buttons were drawn
	// over their "Action" label.
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');
	$cell = '.pg-list-table .pg-list-table-grid > tbody > tr > td[data-pg-col="actions"]';

	pg_assert_true(strpos((string) list_screen_phone_test_rule($phone, $cell), 'padding-inline: calc(14px + var(--pg-list-table-label) + 0.75rem) 14px') !== false, 'the buttons start beside their label');
	pg_assert_true(strpos($phone, 'data-pg-list-table="view_offers"') === false, 'All Offers has no phone rule of its own');
}

function test_list_screen_audit_changes_text_stays_in_its_cell_at_every_width()
{
	// The rules stood in the phone block: from 768 px short_description ran
	// 55 px over the Before value.
	$css = list_screen_phone_test_css();
	$phone = list_screen_phone_test_blocks('(max-width: 767.98px)');

	pg_assert_true(strpos($phone, '.pg-audit-changes-body') === false, 'the Changes table has no rule of its own on a phone');

	// The list's cell keeps one line from 768 px and the table inherits it.
	$table = (string) list_screen_phone_test_rule($css, '.pg-audit-changes-body > table');
	pg_assert_true(strpos($table, 'white-space: normal') !== false, 'the Changes table wraps inside a one-line list cell');

	$field = (string) list_screen_phone_test_rule($css, '.pg-audit-changes-body > table td.text-nowrap');
	pg_assert_true(strpos($field, 'white-space: normal !important') !== false && strpos($field, 'overflow-wrap: anywhere') !== false, 'the Changes field wraps in its cell');
	pg_assert_true(strpos((string) list_screen_phone_test_rule($css, '.pg-audit-changes-body > table :is(td, th)'), 'overflow-wrap: break-word') !== false, 'a value breaks at a word end where it has one');
}
