<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace writing box in the rounder look: from 576 px the
 * field on top with the card's corners and one row of round 30 px icon
 * buttons with the round filled Send at its end; under 576 px one row of
 * "+", the pill field and Send or the microphone, the other tools as worded
 * lines of the bottom sheet "+" opens. Pins assets/js/workspace.js and
 * assets/css/backend.src.css.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_composer_round_test_css()
{
	return (string) pg_css_bundle_text('assets/css/backend.min.css');
}

// The body of composer() in workspace.js.
function workspace_composer_round_test_composer()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = strpos($js, '        composer: function () {');
	pg_assert_true($from !== false, 'composer() is in workspace.js');

	return substr($js, (int) $from, (int) strpos($js, "\n        },\n", (int) $from) - (int) $from);
}

// The rules of every block of the sheet opened by $media, joined.
function workspace_composer_round_test_blocks($media)
{
	$css = workspace_composer_round_test_css();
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

// The declarations of the first rule whose selector is exactly $selector.
function workspace_composer_round_test_rule($css, $selector)
{
	if (!preg_match('/(?:^|[\n}])\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m)) {
		return null;
	}

	return $m[1];
}

function test_workspace_composer_round_box_takes_the_rounder_look()
{
	$composer = workspace_composer_round_test_composer();
	$css = workspace_composer_round_test_css();

	pg_assert_contains("var box = el('div', 'ws-composer pg-round');", $composer, 'the box is in the rounder look');

	$box = workspace_composer_round_test_rule($css, '.ws-composer.pg-round');
	pg_assert_true($box !== null && strpos($box, 'border-radius: var(--pg-radius-card)') !== false, 'the field on top has the card\'s 16 px corners');

	$wide = workspace_composer_round_test_blocks('(min-width: 576px)');
	$size = workspace_composer_round_test_rule($wide, '.ws-composer.pg-round');
	pg_assert_true($size !== null && strpos($size, '--pg-icon-button-size-sm: var(--pg-icon-button-round)') !== false, 'the row\'s icon buttons are 30 px circles from 576 px');
}

function test_workspace_composer_round_send_is_the_round_filled_button()
{
	$composer = workspace_composer_round_test_composer();
	$css = workspace_composer_round_test_css();

	pg_assert_contains("button('pg-button pg-button-fill pg-button-sm ws-send', '', 'bi-send', t('send'))", $composer, 'Send is an icon with its word as its name');

	$send = workspace_composer_round_test_rule($css, '.ws-composer-tools .pg-button.ws-send');
	pg_assert_true($send !== null && strpos($send, 'width: var(--pg-icon-button-size-sm)') !== false, 'Send is as wide as it is high');
	pg_assert_true(strpos($css, ".ws-composer-tools .pg-button.ws-send,\n.ws-composer-tools .ws-send-group > .pg-button {") !== false, 'Send and Send later share the round height');
}

// R0 line 4: a touch-sized icon button in the box stays a circle; the 44 px
// height of the phone's worded buttons no longer stretches it.
function test_workspace_composer_round_icon_buttons_stay_circles()
{
	$phone = workspace_composer_round_test_blocks('(max-width: 767.98px)');

	pg_assert_true(strpos($phone, '.ws-composer-tools .pg-icon-button {') === false && strpos($phone, ".ws-composer-tools .pg-icon-button,\n") === false
		&& strpos($phone, ".ws-composer-tools .pg-button,\n  .ws-composer-tools .pg-icon-button") === false, 'no phone rule pads or stretches the round icon buttons');
}

function test_workspace_composer_round_phone_is_one_row()
{
	$composer = workspace_composer_round_test_composer();
	$phone = workspace_composer_round_test_blocks('(max-width: 575.98px)');

	$plus = strpos($composer, "var plus = button('pg-icon-button ws-composer-plus', '', 'bi-plus-lg', t('box_tools'));");
	pg_assert_true($plus !== false, 'the box has a round "+"');
	pg_assert_true($plus < strpos($composer, 'box.appendChild(input);'), '"+" stands before the field');
	pg_assert_contains("plus.setAttribute('aria-expanded', 'false');", $composer, '"+" says whether its sheet is open');

	$row = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round:not(.is-expanded)');
	pg_assert_true($row !== null && strpos($row, 'grid-template-columns: auto minmax(0, 1fr) auto') !== false, 'under 576 px "+", the field and Send share one row');

	$field = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round:not(.is-expanded) > :is(.ws-rich, textarea)');
	pg_assert_true($field !== null && strpos($field, 'border-radius: calc(var(--pg-icon-button-touch) / 2)') !== false, 'the field is a pill as high as the round buttons');

	$hint = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round:not(.is-expanded) > .ws-rich.is-empty::before');
	pg_assert_true($hint !== null && strpos($hint, 'max-width: calc(100% - 1.8rem)') !== false, 'the placeholder stops inside the pill\'s padding, so a long channel name draws no horizontal scrollbar');
	$field_padding = strpos((string) $field, 'padding: .5rem .9rem') !== false;
	pg_assert_true($field_padding, 'the pill\'s side padding is .9rem, which the placeholder\'s width takes off twice');

	$hide = workspace_composer_round_test_rule($phone,'.ws-composer.pg-round:not(.is-expanded) > .ws-composer-tools > :not(.ws-send, .ws-send-group, .ws-voice-mic, .ws-composer-meter, .visually-hidden)');
	pg_assert_true($hide !== null && strpos($hide, 'display: none') !== false, 'the other tools wait in the sheet; Send, the microphone and the count stay');

	$expanded = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round:not(.is-expanded) > .ws-composer-plus');
	pg_assert_true($expanded !== null, '"+" shows only in the one-row box, the expanded one keeps its row');
	pg_assert_contains("box.classList.toggle('is-expanded', !!editor.expanded);", $composer, 'the box follows Aa');
}

function test_workspace_composer_round_plus_opens_a_bottom_sheet_of_worded_lines()
{
	$composer = workspace_composer_round_test_composer();
	$css = workspace_composer_round_test_css();

	pg_assert_contains("el('dialog', 'drawer drawer-bottom ws-tools-sheet pg-round')", $composer, 'the tools open in a bottom sheet');

	foreach (array("t('attach')", "t('mention')", "t('tag_record')", "t('insert_emoji')", "t('box_insert')", "t('canvas_new')", "t('commands')", "t('box_format')", "t('tool_ai_rewrite')") as $line) {
		pg_assert_contains($line, $composer, 'the sheet has the line ' . $line);
	}

	pg_assert_contains('hideOffcanvas(sheet, function () {', $composer, 'a line runs its tool once the sheet has closed');
	pg_assert_contains('shownTool(attach)', $composer, 'the paperclip\'s menu stands by "+" while the paperclip waits in the sheet');

	$sheet = workspace_composer_round_test_rule($css, '.ws-tools-sheet.drawer-bottom');
	pg_assert_true($sheet !== null && strpos($sheet, 'border-radius') === false, 'the sheet floats with the drawer default\'s four corners, no radius of its own');
}

// Send later is a worded line of the "+" sheet, after "Slash commands",
// shown only where the clock is drawn; it clicks the clock, whose one
// handler builds the times menu and stands it by "+" while the clock is
// hidden.
function test_workspace_composer_round_sheet_has_send_later()
{
	$composer = workspace_composer_round_test_composer();

	$line = strpos($composer, "{ node: later || null, icon: 'bi-clock', label: t('sm_send_later') }");
	pg_assert_true($line !== false, 'the sheet has a Send later line, with no node where no clock is drawn');
	pg_assert_true(strpos($composer, "label: t('commands') }") < $line && $line < strpos($composer, "label: t('box_format') }"), 'the line stands after "Slash commands"');

	pg_assert_contains('var at = shownTool(later);', $composer, 'the times menu stands by "+" while the clock waits in the sheet');
	pg_assert_contains('ctxFollow(at);', $composer, 'the menu follows the place it stands by');
	pg_assert_true(substr_count($composer, 'smPresets().forEach') === 1, 'the times menu is written once');
	pg_assert_true(strpos($composer, "if (CFG.scheduled_messages && !self.era && !direct) {") !== false, 'the clock, so the line, shows only where messages can wait and not in a direct message or an era box');
	pg_assert_contains('self.sendNode = sendGroup || send;', $composer, 'the microphone still trades places with Send\'s cell');
}

// Under 576 px Send stands alone, the round filled button the size of "+":
// the Send later clock beside it took the thumb aiming at Send. With "Aa" on
// the clock is a round tool of its own, the row's gap between the two. From
// 576 px the pair stays one pill (workflow/decisions-made-workspace-71.md).
function test_workspace_composer_round_phone_send_stands_alone()
{
	$css = workspace_composer_round_test_css();
	$phone = workspace_composer_round_test_blocks('(max-width: 575.98px)');

	$later = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round:not(.is-expanded) > .ws-composer-tools > .ws-send-group > .ws-send-later');
	pg_assert_true($later !== null && strpos($later, 'display: none') !== false, 'under 576 px no clock stands beside Send in the one-row box');

	$send = workspace_composer_round_test_rule($phone, ".ws-composer.pg-round > .ws-composer-tools > .ws-send-group > .pg-button");
	pg_assert_true($send !== null && strpos($send, 'border-radius: var(--pg-radius-pill)') !== false, 'Send (and the expanded box\'s clock) keep every corner round, joined to nothing');

	$group = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round.is-expanded > .ws-composer-tools > .ws-send-group');
	pg_assert_true($group !== null && strpos($group, 'gap: inherit') !== false, 'with Aa on, the row\'s gap stands between the clock and Send');

	$clock = workspace_composer_round_test_rule($phone, '.ws-composer.pg-round.is-expanded > .ws-composer-tools > .ws-send-group > .ws-send-later');
	pg_assert_true($clock !== null && strpos($clock, 'width: var(--pg-icon-button-size-sm)') !== false && strpos($clock, 'box-shadow: none') !== false, 'with Aa on, the clock is a round tool as wide as it is high, without the split\'s hairline');

	$mid = workspace_composer_round_test_blocks('(max-width: 767.98px)');
	pg_assert_true(strpos($mid, 'ws-send-later') === false, 'the 576-768 px layout and the narrow discussion panel keep the pill');
	pg_assert_true(workspace_composer_round_test_rule($css, '.ws-composer-tools .ws-send-group > .ws-send-later') !== null, 'from 576 px the clock is the pill\'s second half');
}
