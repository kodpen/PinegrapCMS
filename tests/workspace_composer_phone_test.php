<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace writing box between 576 and 768 px: the field
 * takes the full width on top and the row of tools with Send sits under it,
 * as on a wide screen; the row wraps and Send keeps a narrow pad, so it is
 * never cut in the narrow discussion panel. Under 576 px the box is one row
 * (tests/workspace_composer_round_test.php). Pins assets/js/workspace.js
 * and assets/css/backend.src.css.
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

function workspace_composer_phone_test_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

function workspace_composer_phone_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The rules of every phone block (@media (max-width: 767.98px)) of the sheet.
function workspace_composer_phone_test_phone_css()
{
	$css = workspace_composer_phone_test_css();
	$out = '';
	$from = 0;

	while (($at = strpos($css, '@media (max-width: 767.98px) {', $from)) !== false) {
		$depth = 0;
		$len = strlen($css);

		for ($i = strpos($css, '{', $at); $i < $len; $i++) {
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

// The declarations of the first rule whose selector is exactly $selector.
function workspace_composer_phone_test_rule($css, $selector)
{
	if (!preg_match('/(?:^|\n)\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m)) {
		return null;
	}

	return $m[1];
}

function test_workspace_composer_phone_has_no_tools_switch()
{
	$js = workspace_composer_phone_test_js();
	$css = workspace_composer_phone_test_css();

	foreach (array('ws-composer-more', 'is-tools-open', 'composer_tools') as $name) {
		pg_assert_true(strpos($js, $name) === false, $name . ' is gone from workspace.js');
		pg_assert_true(strpos($css, $name) === false, $name . ' is gone from backend.src.css');
	}
}

function test_workspace_composer_phone_field_on_top_tools_under_it()
{
	$phone = workspace_composer_phone_test_phone_css();
	pg_assert_true($phone !== '', 'the sheet has a phone block');

	$box = workspace_composer_phone_test_rule($phone, '.ws-composer');
	pg_assert_true($box !== null, 'the phone block styles the box');
	pg_assert_true(strpos($box, 'display') === false, 'the box is not made one row on a phone');
	pg_assert_true(strpos($phone, '.ws-composer > :is(.ws-rich, textarea)') === false, 'the field is not squeezed into a row');
	pg_assert_true(strpos($phone, '.ws-composer-tools > :not(') === false, 'no tool is hidden on a phone');

	$js = workspace_composer_phone_test_js();
	$input = strpos($js, '            box.appendChild(input);');
	$tools = strpos($js, "el('div', 'ws-composer-tools", $input === false ? 0 : $input);
	pg_assert_true($input !== false, 'composer() puts the field in the box');
	pg_assert_true($tools !== false, 'the row of tools is built after the field');
}

function test_workspace_composer_phone_send_never_cut()
{
	$css = workspace_composer_phone_test_css();
	$row = workspace_composer_phone_test_rule($css, '.ws-composer-tools');
	pg_assert_true($row !== null && strpos($row, 'flex-wrap: wrap') !== false, 'the row of tools wraps where it has no room');

	$send = workspace_composer_phone_test_rule(workspace_composer_phone_test_phone_css(), '.ws-composer-tools .pg-button-fill');
	pg_assert_true($send !== null && strpos($send, 'padding-inline: .5rem') !== false, 'Send keeps a narrow pad on a phone');
}

function test_workspace_composer_phone_keyboard_rules_stay()
{
	$js = workspace_composer_phone_test_js();
	pg_assert_contains("body.classList.toggle('ws-keyboard'", $js, 'the box still rides on the keyboard');
	pg_assert_contains('ctxFollow(at);', $js, 'the menus of the box still follow their button');
}

// #11320: the channel view's full window height (100dvh, which the
// on-screen keyboard does not shorten) is a more specific selector than the
// phone's .ws-app rule, so the phone block sizes that selector by the visual
// viewport too; otherwise the box stayed under the keyboard.
function test_workspace_composer_phone_channel_view_fits_the_visual_viewport()
{
	$phone = workspace_composer_phone_test_phone_css();
	$fit = 'height: var(--ws-fit-h, calc(100vh - 3.125rem));';

	$app = workspace_composer_phone_test_rule($phone, '.ws-app');
	pg_assert_true($app !== null && strpos($app, $fit) !== false, 'the phone channel screen takes the visual viewport height');

	$channel = workspace_composer_phone_test_rule($phone, '.ws-app:not(:has(.ws-home))');
	pg_assert_true($channel !== null && strpos($channel, $fit) !== false, 'the channel view on a phone takes the visual viewport height, not 100dvh');

	$css = workspace_composer_phone_test_css();
	pg_assert_true(strpos($css, '.ws-app:not(:has(.ws-home))') < strpos($css, '@media (max-width: 767.98px) {', strpos($css, '.ws-app:not(:has(.ws-home))')), 'the phone rule comes after the wide one');
}

// #13263: with "Aa" on, the inserts, "Aa" and Send keep their row and the
// marks take one line of their own under it, with no divider at its start;
// the expanded field starts lower on a phone.
function test_workspace_composer_phone_expanded_box_keeps_its_row()
{
	$phone = workspace_composer_phone_test_phone_css();

	$field = workspace_composer_phone_test_rule($phone, '.ws-composer .ws-rich.is-expanded');
	pg_assert_true($field !== null && strpos($field, 'min-height: 4.5rem') !== false, 'the expanded field starts lower on a phone');

	$break = workspace_composer_phone_test_rule($phone, '.ws-composer-tools.is-expanded::after');
	pg_assert_true($break !== null && strpos($break, 'flex-basis: 100%') !== false && strpos($break, 'order: 1') !== false, 'the row breaks before the marks');

	$marks = workspace_composer_phone_test_rule($phone, '.ws-composer-tools.is-expanded .ws-composer-format');
	pg_assert_true($marks !== null && strpos($marks, 'order: 2') !== false, 'the marks come after Send');
	pg_assert_true($marks !== null && strpos($marks, 'border-left: 0') !== false, 'no divider at the marks line\'s start');

	$between = workspace_composer_phone_test_rule($phone, '.ws-composer-tools.is-expanded .ws-composer-format + .ws-composer-format');
	pg_assert_true($between !== null && strpos($between, 'border-left: 1px') !== false, 'a divider between two groups');
}
