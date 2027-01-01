<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A channel's e-mail, poll, approval request and task cards share one shell
 * (.ws-card), head (.ws-card-head with its tile, title and quiet line) and
 * foot (.ws-card-foot): which foot buttons a card gets by its state, the
 * e-mail status pill's label, the warning line inside the e-mail card, and
 * the stylesheet's shared rules in place of the cards' old frames.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_channel_cards_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_workspace_channel_cards_task_foot_follows_the_status()
{
	pg_assert_same(array('start', 'done', 'open'), ws_task_card_foot_buttons('todo', true, true), 'a task to do starts or ends');
	pg_assert_same(array('done', 'open'), ws_task_card_foot_buttons('doing', true, true), 'a started task only ends');
	pg_assert_same(array('open'), ws_task_card_foot_buttons('done', true, false), 'a done task only opens');
	pg_assert_same(array('open'), ws_task_card_foot_buttons('todo', false, true), 'a reader who may not change it only opens it');
}

function test_workspace_channel_cards_task_card_markup()
{
	$tasks = workspace_channel_cards_test_source('includes/workspace/tasks.php');

	pg_assert_contains('<div class="ws-task-card ws-card ws-task-', $tasks, 'the shared shell');
	pg_assert_contains('<span class="ws-card-tile"><i class="bi bi-check2-square" aria-hidden="true"></i></span>', $tasks, 'the task tile');
	pg_assert_contains('<span class="ws-card-num ws-task-number">', $tasks, 'the number before the title');
	pg_assert_contains('<div class="ws-card-pills">', $tasks, 'status and priority as pills');
	pg_assert_contains("'<span class=\"pg-pill ' . ((\$task['priority'] === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber') . ' ws-task-priority\">'", $tasks, 'urgent rose, high amber');
	pg_assert_contains('<div class="ws-card-foot">', $tasks, 'the shared foot');
	pg_assert_false(strpos($tasks, 'ws-task-card-actions') !== false, 'the old action row is gone');
}

function test_workspace_channel_cards_mail_card_head_and_warning()
{
	$item = array('id' => 7, 'from_email' => 'ayse@example.com', 'from_name' => 'Ayşe', 'subject' => 'Order 42', 'body_text' => 'Hello',
		'auth' => 'none', 'refused_files' => '', 'conversation' => array('id' => 3, 'message_id' => 100));
	$html = ws_mail_card_html(array('id' => 100, 'file_id' => 0, 'body' => 'Hello'), $item);

	pg_assert_contains('<div class="ws-mail-card ws-card ws-mail-card-conversation">', $html, 'the shared shell');
	pg_assert_contains('<span class="ws-card-tile"><i class="bi bi-envelope" aria-hidden="true"></i></span>', $html, 'the e-mail tile');
	pg_assert_contains('<div class="ws-card-title ws-mail-card-subject">Order 42</div>', $html, 'the subject as the title');
	pg_assert_contains('<div class="ws-card-warn"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>' . h(lang('Sender not verified')) . '</div>', $html, 'the warning inside the card');
	pg_assert_false(strpos($html, 'ws-mail-card-kind') !== false, 'no badge for the message\'s head');

	$verified = ws_mail_card_html(array('id' => 100, 'file_id' => 0, 'body' => 'Hello'), array_merge($item, array('auth' => 'pass')));

	pg_assert_false(strpos($verified, 'ws-card-warn') !== false, 'a verified sender has no warning');
	pg_assert_false(strpos(workspace_channel_cards_test_source('assets/js/workspace.js'), '.ws-mail-card > .ws-mail-card-head > .ws-mail-card-kind') !== false, 'the channel moves no badge');
}

// The pure parts of the scripts, under Node.
function test_workspace_channel_cards_scripts()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$texts = json_encode(array('mail_status' => 'Status', 'mail_holder' => 'Held by', 'mail_nobody' => 'Nobody', 'mail_me' => 'Me', 'mail_other' => 'Somebody else',
		'mail_status_open' => 'Open', 'mail_status_waiting' => 'Waiting', 'mail_status_closed' => 'Closed'));
	$script = "'use strict';\nvar window = {};\nvar document = {};\n"
		. workspace_channel_cards_test_source('assets/js/workspace_mail.js') . "\n"
		. workspace_channel_cards_test_source('assets/js/workspace_approvals.js') . "\n"
		. "var M = window.PGWsMail, A = window.PGWsApprovals, texts = " . $texts . ";\n"
		. "var t = function (key) { return texts[key] || key; };\n"
		. "var members = [{ id: 4, name: 'Deniz' }];\n"
		. "console.log(JSON.stringify(["
		. "M.footKeys({ mail_reply: 3, mail_forward: 9, mail_state: { status: 'open' } }, true, true),"
		. "M.footKeys({ mail_reply: 3, mail_forward: 9 }, true, false),"
		. "M.footKeys({ whatsapp_reply: 3, mail_state: { status: 'open' } }, true, false),"
		. "M.footKeys({ sms_reply: 3, sms_window: 0, mail_resend: 5 }, false, false),"
		. "M.pillLabel({ status: 'open', assignee: 0, me: 1 }, members, t),"
		. "M.pillLabel({ status: 'waiting', assignee: 1, me: 1 }, members, t),"
		. "M.pillLabel({ status: 'closed', assignee: 4, me: 1 }, members, t),"
		. "M.pillLabel({ status: 'odd', assignee: 8, me: 1 }, members, t),"
		. "A.footKeys({ can_decide: true, can_withdraw: true }),"
		. "A.footKeys({ can_decide: false, can_close: true }),"
		. "A.footKeys({ result_id: 12 }),"
		. "A.footKeys({})"
		. "]));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgwscards');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));
	pg_assert_same(array('reply', 'open', 'state', 'more'), $answer[0], 'the e-mail foot of the drawing');
	pg_assert_same(array('reply', 'open'), $answer[1], 'no pill without a status to change, no menu without forwarding');
	pg_assert_same(array('whatsapp', 'open', 'state'), $answer[2], 'a WhatsApp conversation');
	pg_assert_same(array('resend'), $answer[3], 'an SMS window closed: only Send again');
	pg_assert_same(array('text' => 'Open', 'aria' => 'Status: Open · Held by: Nobody'), $answer[4], 'nobody holds it');
	pg_assert_same(array('text' => 'Waiting', 'aria' => 'Status: Waiting · Held by: Me'), $answer[5], 'the reader holds it');
	pg_assert_same(array('text' => 'Closed', 'aria' => 'Status: Closed · Held by: Deniz'), $answer[6], 'a member holds it');
	pg_assert_same(array('text' => 'Open', 'aria' => 'Status: Open · Held by: Somebody else'), $answer[7], 'an unknown status reads open; a holder outside the channel');
	pg_assert_same(array('approve', 'reject', 'more'), $answer[8], 'an approver who asked it too');
	pg_assert_same(array('more'), $answer[9], 'staff may close it');
	pg_assert_same(array('result'), $answer[10], 'decided: its result');
	pg_assert_same(array(), $answer[11], 'nothing to do: no foot');
}

function test_workspace_channel_cards_shared_stylesheet_rules()
{
	$css = workspace_channel_cards_test_source('assets/css/backend.src.css');

	foreach (array('.ws-card {', '.ws-card-head {', '.ws-card-tile {', '.ws-card-title {', '.ws-card-sub {', '.ws-card-warn {', '.ws-card-foot {', '.ws-card-pills {') as $rule) {
		pg_assert_contains($rule, $css, $rule . ' is a shared rule');
	}

	pg_assert_contains('box-shadow: inset 0 0 0 1px var(--pg-border-color-translucent), var(--pg-shadow-card);', $css, 'the shell of the drawing');
	foreach (array('.ws-task-card', '.ws-approval', '.ws-poll', '.ws-mail-card') as $card) {
		pg_assert_true((bool) preg_match('/\n' . preg_quote($card, '/') . ' \{([^}]*)\}/', $css, $rule), $card . ' has its rule');
		pg_assert_false(strpos($rule[1], 'border') !== false, $card . ' draws no frame or side bar of its own');
		pg_assert_contains('--ws-card-tone:', $rule[1], $card . ' sets its tone');
	}
	pg_assert_false(strpos($css, '.ws-mail-foot-select') !== false, 'the e-mail card\'s select boxes are gone');
}

// A phone's card: no button of the e-mail foot is drawn over the next one.
function test_workspace_channel_cards_mail_foot_on_a_narrow_card()
{
	$css = workspace_channel_cards_test_source('assets/css/backend.src.css');
	$js = workspace_channel_cards_test_source('assets/js/workspace_mail.js');

	pg_assert_contains("container: wsmailfoot / inline-size;", $css, 'measured by its own width, not the window\'s');
	pg_assert_true((bool) preg_match('/\n\.ws-mail-foot > \.pg-button \{\s*flex: none;/', $css), 'a button never gets narrower than what it shows');
	pg_assert_true((bool) preg_match('/@container wsmailfoot \(max-width: 33rem\) \{\s*\.ws-mail-foot > \.pg-button > \.ws-card-word-long \{\s*display: none;/', $css), 'the long words go first');
	pg_assert_true((bool) preg_match('/@container wsmailfoot \(max-width: 25rem\) \{\s*\.ws-mail-foot > \.pg-button > \.ws-card-word \{\s*display: none;/', $css), 'then every word');

	pg_assert_contains("button.setAttribute('aria-label', label.nodeValue);\n        button.title = label.nodeValue;\n        word.className = 'ws-card-word';", $js, 'the icon alone keeps the full name');
	foreach (array('resend', 'whatsappButton', 'smsButton') as $button) {
		pg_assert_contains('longWords(' . $button . '(message, view, h))', $js, $button . ' gives up its words');
	}
}
