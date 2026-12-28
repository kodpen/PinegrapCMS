<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Communication › Incoming e-mail and Site Settings › Mailboxes at
 * phone width (390 and 320 px): the list's views wrap instead of running
 * off the screen, the mailbox row's buttons wrap inside the card, the box
 * form's sent-copy check box stands beside its label, the open
 * conversation's status and holder keep a touch-sized height.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

function test_mail_phone_views_wrap()
{
	// Sent, Not sent, Blocked and Drafts: on a 390 px screen the group was
	// 619 px wide in 358 and Blocked and Drafts lay out of sight.
	$toolbar = ws_mail_list_filters_html(ws_mail_list_filters(array()), array(), true, true, array(), true, true, true);

	pg_assert_contains('<span class="pg-seg pg-seg-wrap" role="group" aria-label="' . h(lang('View')) . '">', $toolbar, 'the views wrap onto a second line');
	pg_assert_contains('data-ws-mail-new', $toolbar, 'the toolbar is the sending one');
}

function test_mail_phone_views_and_filters_in_sight()
{
	// The tools row scrolls sideways with no scrollbar: at 390 px Status
	// began at 609 px and the views at 1,728 px.
	$toolbar = ws_mail_list_filters_html(ws_mail_list_filters(array()), array(1 => 'Sales', 2 => 'Support'), true, true, array(), true, true, true, false);
	$start = (int) strpos($toolbar, '<div class="pg-toolbar-tools">');
	$views = (int) strpos($toolbar, '<div class="ws-mail-views">');
	$tools = substr($toolbar, $start, $views - $start);

	pg_assert_true(($start > 0) && ($views > $start), 'the views follow the tools row');
	pg_assert_same(substr_count($tools, '<div'), substr_count($tools, '</div>'), 'and stand outside it, in the bar itself');
	pg_assert_same(false, strpos($tools, 'pg-seg-item'), 'no view on the scrolling row');
	pg_assert_true((bool) preg_match('#</span></div></nav>$#', $toolbar), 'the bar ends with them');

	$at = function ($part) use ($tools) {
		$found = strpos($tools, $part);
		pg_assert_true($found !== false, $part . ' is a tool');

		return (int) $found;
	};

	pg_assert_true($at('data-ws-mail-check=') < $at('name="status"'), 'Check e-mail, then the filters');
	pg_assert_true($at('First answer overdue') < $at('data-ws-mail-read-all'), 'the other buttons follow the filters');
	pg_assert_true($at('data-ws-mail-read-all') < $at('data-ws-my-calendar'), 'in their own order');

	$css = str_replace("\r\n", "\n", (string) pg_css_bundle_text('assets/css/backend.min.css'));

	pg_assert_contains(".ws-mail-views {\n  flex: 0 0 100%;", $css, 'the views take a line of their own at every width');
	pg_assert_contains("  .ws-mail-screen > .pg-toolbar-rows .pg-toolbar-at-6 > * {\n    order: 2;", $css, 'from 768 px up those buttons stand beside Check e-mail');
	pg_assert_contains("  .ws-mail-screen > .pg-toolbar-rows > .ws-mail-views {\n    order: 6;", $css, 'and the views under the filters');
}

function test_mail_phone_box_row_buttons_wrap()
{
	// Test connection and Edit side by side are about 240 px: on a 320 px
	// screen Edit ran past the card's right edge, half cut.
	$box = array('id' => 4, 'name' => 'Support', 'address' => 'support@example.com', 'enabled' => 1, 'settings' => json_encode(array('host' => 'imap.example.com')), 'checked_at' => 0, 'last_error' => '');
	$html = ws_mail_settings_box_row($box, '#support', 'f');

	pg_assert_contains('<div class="ws-agset-edit d-flex flex-wrap align-items-center gap-1"><button type="submit" name="ws_mail_test"', $html, 'the box row\'s buttons wrap inside the card');
}

function test_mail_phone_sent_copy_beside_its_label()
{
	// The check box stood alone on a line and its label under it at the
	// size of a heading, as `form-field` draws a label; the box form's other
	// check boxes sit in a flex row beside theirs.
	$html = ws_mail_box_form('workspace_settings.php', null, array());
	$row = '<div class="d-flex align-items-center gap-3 mt-2">' . "\n"
		. '                        <input class="pg-checkbox" type="checkbox" name="sent_copy"';

	pg_assert_contains($row, $html, 'the sent copy check box beside its label');
	pg_assert_contains('<div class="d-flex align-items-center gap-3">' . "\n" . '                        <input class="pg-checkbox" type="checkbox" name="read_sent"', $html, 'as Read the Sent folder is');
}

function test_mail_phone_pane_status_and_holder_height()
{
	// py-0 drew the open conversation's status and holder 23 px high, the
	// smallest controls of the screen and half a finger on a phone; the
	// pane's buttons beside them are 31 px. A channel's card keeps it.
	$script = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js'));

	pg_assert_contains('function state(row, message, view, h, roomy) {', $script, 'the pane asks for the full height');
	pg_assert_contains("var tight = roomy ? ['d-inline-block', 'w-auto', 'ms-2'] : ['d-inline-block', 'w-auto', 'ms-2', 'py-0'];", $script, 'py-0 only on a card');
	pg_assert_contains("status.classList.add.apply(status.classList, tight);", $script, 'the status');
	pg_assert_contains("hold.classList.add.apply(hold.classList, tight);", $script, 'the holder');
	pg_assert_contains("                state(place, message, view, h, true);", $script, 'the pane\'s call');
}
