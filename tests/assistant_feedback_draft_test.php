<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the message to Kodpen an assistant drafts in a person's talk
 * (includes/workspace/ai_feedback.php, assets/js/pg_assistant_feedback.js):
 * nothing sent without the press, the scan before the card, the limit, one
 * card an answer, a dismissed fault not offered again, and none of it under
 * a private label, in demo mode or outside the own talk.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function assistant_feedback_draft_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The scan with nothing of this machine in it.
function assistant_feedback_draft_test_leaks($text)
{
	return pg_problem_report_leaks($text, array('/srv/site'), array('mugshop.example'));
}

// A request number no other test uses, its work file away before and after.
function assistant_feedback_draft_test_request($run)
{
	$id = 987654321;
	$path = ws_talk_work_path($id);

	@unlink($path);

	try {
		$run($id);
	} finally {
		@unlink($path);
	}
}

// Kodpen sees who wrote it, once, whatever the assistant put first.
function test_assistant_feedback_draft_first_line()
{
	pg_assert_same("Pinegrap AI:\nThe list is slow.\nIt took a minute.", ws_ai_feedback_text(" The list is slow.\r\nIt took a minute. ", 'ai'));
	pg_assert_same("Pinegrap AI:\nThe list is slow.", ws_ai_feedback_text("Pinegrap AI: The list is slow.", 'ai'));
	pg_assert_same("Claude:\nThe list is slow.", ws_ai_feedback_text("Pinegrap AI:\nThe list is slow.", 'claude'));
	pg_assert_same('', ws_ai_feedback_text("Pinegrap AI: \n ", 'ai'), 'the line alone is no message');
	pg_assert_same('', ws_ai_feedback_text(array('x'), 'ai'));
}

// Empty, over the limit, and at it.
function test_assistant_feedback_draft_limit()
{
	$first = pg_vendor_feedback_length(ws_ai_feedback_text('x', 'ai')) - 1;
	$at = ws_ai_feedback_text(str_repeat('ş', PG_VENDOR_FEEDBACK_MAX_TEXT - $first), 'ai');

	pg_assert_same('', ws_ai_feedback_refused($at, array(), array(), false), 'the limit itself is kept');
	pg_assert_contains('longer than 2000', ws_ai_feedback_refused($at . 'ş', array(), array(), false));
	pg_assert_contains('empty', ws_ai_feedback_refused('', array(), array(), false));
}

// What could name a person or the server stops the draft, and the same scan
// stands before the card: a text that got into the file is not drawn.
function test_assistant_feedback_draft_scanned_before_the_card()
{
	$scan = 'assistant_feedback_draft_test_leaks';

	foreach (array('Ayşe wrote from ayse@example.com', 'It failed on mugshop.example', 'The server 10.0.0.12 did not answer', 'In /srv/site/data/x.log', 'On view_orders.php?id=12&token=abc') as $bad) {
		$text = ws_ai_feedback_text($bad, 'ai');
		$leaks = $scan($text);

		pg_assert_true(count($leaks) > 0, $bad);
		pg_assert_contains('Nothing was kept', ws_ai_feedback_refused($text, $leaks, array(), true), $bad);
		pg_assert_same(null, ws_ai_feedback_card(5, array('text' => $text, 'by' => 'ai', 'state' => 'draft', 'at' => 1), true, $scan), $bad);
	}

	$good = ws_ai_feedback_text('Saving the product failed twice on the Products screen: "An error occurred."', 'ai');
	$card = ws_ai_feedback_card(5, array('text' => $good, 'by' => 'ai', 'state' => 'draft', 'at' => 1), true, $scan);

	pg_assert_same(array(), $scan($good));
	pg_assert_same($good, $card['text']);
	pg_assert_same('feedback:5', $card['id']);
	pg_assert_same('ai', $card['assistant']);
	pg_assert_same(PG_VENDOR_FEEDBACK_MAX_TEXT, $card['max']);

	// Both assistants scan before they keep.
	foreach (array('ws_ai_feedback_tool_run', 'ws_api_claude_feedback') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, 'ws_ai_feedback_leaks($text)') !== false) && (strpos($source, 'ws_ai_feedback_leaks($text)') < strpos($source, 'ws_ai_feedback_keep(')), $function);
	}
}

// Neither assistant's half, nor the decision, reaches the send.
function test_assistant_feedback_draft_sends_nothing()
{
	$code = php_strip_whitespace(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php') . pg_test_function_source('ws_api_claude_feedback');

	foreach (array('pg_vendor_feedback_send(', 'pg_panel_feedback_send', 'pg_http', 'curl_', 'feedback_send') as $road) {
		pg_assert_false(strpos($code, $road), $road);
	}
}

// One card an answer: the second is refused and the first stays.
function test_assistant_feedback_draft_one_an_answer()
{
	assistant_feedback_draft_test_request(function ($id) {
		$first = ws_ai_feedback_keep($id, "Pinegrap AI:\nFirst.", 'ai');
		pg_assert_true(!empty($first['ok']));
		pg_assert_contains('not sent', $first['note']);

		$second = ws_ai_feedback_keep($id, "Pinegrap AI:\nSecond.", 'ai');

		pg_assert_true(!empty($second['second']) && isset($second['error']));
		pg_assert_same("Pinegrap AI:\nFirst.", ws_talk_work_file($id)['feedback']['text']);
	});
}

// Set aside, the same fault is not drafted again unless the person asks;
// another fault is.
function test_assistant_feedback_draft_dismissed_not_offered_again()
{
	$files = array(
		array('lines' => array()),
		array('feedback' => array('text' => "Pinegrap AI:\nSaving the product failed twice on the Products screen.", 'state' => 'dismissed')),
		array('feedback' => array('text' => "Pinegrap AI:\nThe calendar shows the wrong month.", 'state' => 'sent')),
	);
	$dismissed = ws_ai_feedback_dismissed($files);
	$same = ws_ai_feedback_text('Saving a product failed twice on the Products screen today.', 'ai');

	pg_assert_same(1, count($dismissed), 'only a dismissed one');
	pg_assert_contains('dismissed', ws_ai_feedback_refused($same, array(), $dismissed, false));
	pg_assert_same('', ws_ai_feedback_refused($same, array(), $dismissed, true), 'asked for again');
	pg_assert_same('', ws_ai_feedback_refused(ws_ai_feedback_text('The visitor report stays empty after midnight.', 'ai'), array(), $dismissed, false), 'another fault');

	// The next turns are told what became of it.
	pg_assert_contains('do not offer it again', ws_ai_feedback_told($files[1])[0]['state']);
	pg_assert_same(array(), ws_ai_feedback_told($files[0]));
	pg_assert_same('Feedback to Kodpen', ws_ai_card_work_told(5, $files[1])[0]['title']);
}

// Only in the asker's own talk, and nowhere under a private label or in demo.
function test_assistant_feedback_draft_where_it_is_offered()
{
	$row = array('id' => 5, 'requested_by' => 7, 'channel_id' => 40, 'message_id' => 90, 'status' => 'running', 'agent' => 'ai');
	$talk = array('id' => 40, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 7);

	pg_assert_true(ws_ai_feedback_allowed($row, $talk, true));
	pg_assert_false(ws_ai_feedback_allowed($row, $talk, false), 'no feedback on this site');
	pg_assert_false(ws_ai_feedback_allowed($row, array('kind' => 'channel', 'assistant' => '') + $talk, true), 'a channel');
	pg_assert_false(ws_ai_feedback_allowed(array('requested_by' => 8) + $row, $talk, true), 'another person\'s talk');
	pg_assert_false(ws_ai_feedback_allowed(array('task_id' => 3) + $row, $talk, true), 'a task');

	pg_assert_false(pg_vendor_feedback_shown(true, false));
	pg_assert_false(pg_vendor_feedback_shown(false, true));
	pg_assert_contains('pg_vendor_feedback_shown(', pg_test_function_source('ws_ai_feedback_shown'));

	// Nothing is told, and an earlier draft is not drawn.
	pg_assert_same(array(), ws_ai_feedback_rules(false));
	pg_assert_same('', ws_claude_feedback_told(5, false));
	pg_assert_same(null, ws_ai_feedback_card(5, array('text' => "Pinegrap AI:\nSlow.", 'by' => 'ai', 'state' => 'draft', 'at' => 1), false, 'assistant_feedback_draft_test_leaks'));
	pg_assert_contains('Help & Support > Feedback', ws_ai_feedback_rules(true)[0], 'a channel\'s answer says where it is');
	pg_assert_contains('POST /workspace/claude/requests/5/feedback', ws_claude_feedback_told(5, true));
}

// Decided once: sent or dismissed, then it stays.
function test_assistant_feedback_draft_decided()
{
	$draft = array('text' => "Pinegrap AI:\nSlow.", 'by' => 'claude', 'state' => 'draft', 'at' => 10);
	$sent = ws_ai_feedback_after($draft, 'sent', 1000);

	pg_assert_same('sent', $sent['state']);
	pg_assert_same(1000, $sent['at']);
	pg_assert_same($sent, ws_ai_feedback_after($sent, 'dismiss', 2000));
	pg_assert_same('dismissed', ws_ai_feedback_after($draft, 'dismiss', 1000)['state']);
	pg_assert_same(null, ws_ai_feedback_after($draft, 'apply', 1000));

	$card = ws_ai_feedback_card(5, $sent, false, 'assistant_feedback_draft_test_leaks');
	pg_assert_contains(ws_time_label(1000), $card['line']);
	pg_assert_same('', $card['text'], 'the text leaves the card');
	pg_assert_same('claude', $card['assistant']);

	pg_assert_same(12, ws_ai_feedback_of('feedback:12'));
	foreach (array('feedback:0', 'task:12', '12', 12, null, array('feedback:12')) as $other) {
		pg_assert_same(0, ws_ai_feedback_of($other));
	}
}

// The tool is one of Pinegrap AI's, offered and run by the rule.
function test_assistant_feedback_draft_tool_wired()
{
	pg_assert_true(in_array('draft_feedback', ws_ai_tool_names(), true));
	pg_assert_contains('ws_ai_feedback_tools($tool, $row)', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains('ws_ai_feedback_tool_run($row', pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains('ws_ai_feedback_rules(', pg_test_function_source('ws_ai_system_prompt'));
	pg_assert_contains('ws_ai_feedback_decide(', assistant_feedback_draft_test_source('includes/fn/assistant_panel.php'));
	pg_assert_same('Drafted feedback to Kodpen', ws_talk_work_label('draft_feedback'));
}

// The card run on a stand-in page: drawn, typed in and drawn anew it posts
// nothing; the press posts feedback_send with the text as it stands and no
// site while the switch is off; a refusal keeps the text; Dismiss sends none.
function test_assistant_feedback_draft_card_script()
{
	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	$file = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgassfeedback') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, <<<'JS'
function Node(tag) {
	this.tagName = tag;
	this.className = "";
	this.children = [];
	this.on = {};
	this.isConnected = true;
	this.text = "";
}
Node.prototype = {
	setAttribute: function () {},
	focus: function () {},
	setSelectionRange: function () {},
	addEventListener: function (name, run) { this.on[name] = run; },
	fire: function (name) { if (!this.disabled && this.on[name]) { this.on[name]({}); } },
	appendChild: function (node) { this.children.push(node); return node; },
	all: function () {
		return this.children.reduce(function (list, child) { return list.concat([child], child.all()); }, []);
	},
	find: function (name) {
		return this.all().filter(function (one) { return (" " + one.className + " ").indexOf(" " + name + " ") >= 0; })[0] || null;
	}
};
Object.defineProperty(Node.prototype, "textContent", {
	get: function () { return this.text + this.children.map(function (one) { return one.textContent; }).join(""); },
	set: function (text) { this.text = text; this.children = []; }
});
var document = {body: null, activeElement: null, getElementById: function () { return null; }, createElement: function (tag) { return new Node(tag); }, createTextNode: function (text) { var node = new Node(""); node.text = text; return node; }};
var window = {location: {pathname: "/pinegrap/view_products.php"}, setTimeout: setTimeout};

JS
	. assistant_feedback_draft_test_source('assets/js/workspace_dates.js') . assistant_feedback_draft_test_source('assets/js/pg_assistant_ask.js') . assistant_feedback_draft_test_source('assets/js/pg_assistant_feedback.js') . <<<'JS'

var words = {field: "f", site: "s", meta: "m", send: "Send", dismiss: "Dismiss", email: "e", empty: "empty", failed: "failed", sent: "Sent"};
var data = function (id) { return {id: id, assistant: "ai", state: "draft", title: "t", text: "Pinegrap AI:\nSlow.", line: "", max: 2000, words: words}; };
var posts = [];
var refuse = "";
var post = function (request) {
	posts.push(request);
	if (request.action === "feedback_send") {
		return refuse ? Promise.reject(refuse) : Promise.resolve({});
	}
	return Promise.resolve({card: Object.assign(data(request.change_id), {state: (request.decision === "sent") ? "sent" : "dismissed", text: "", line: request.decision})});
};
var wait = function () { return new Promise(function (done) { setTimeout(done, 5); }); };
var out = {};

(async function () {
	var card = window.pgAssistantFeedback.card(data("feedback:1"), post);
	var area = card.find("pg-input");
	area.value = "Changed";
	area.fire("input");
	card = window.pgAssistantFeedback.card(data("feedback:1"), post);
	await wait();
	out.quiet = posts.length;
	out.kept = card.find("pg-input").value;
	out.count = card.find("pg-assistant-feedback-count").textContent;
	out.noWindow = card.find("pg-button-quiet") === null;

	refuse = "wait";
	card.find("pg-button-fill").fire("click");
	card.find("pg-button-fill").fire("click");
	await wait();
	out.first = posts.slice();
	out.error = card.find("pg-assistant-card-error").textContent;
	out.after = card.find("pg-input").value;

	refuse = "";
	posts = [];
	card.find("pg-switch").checked = true;
	card.find("pg-switch").fire("change");
	card.find("pg-button-fill").fire("click");
	await wait();
	out.second = posts.slice();
	out.sent = card.find("pg-assistant-card-done").textContent;
	out.closed = card.find("pg-input") === null;

	posts = [];
	var other = window.pgAssistantFeedback.card(data("feedback:2"), post);
	other.find("pg-input").value = "  ";
	other.find("pg-input").fire("input");
	other.find("pg-button-fill").fire("click");
	await wait();
	out.empty = [posts.length, other.find("pg-assistant-card-error").textContent];
	other.find("pg-assistant-card-dismiss").fire("click");
	await wait();
	out.dismissed = posts.slice();
	console.log(JSON.stringify(out));
}());
JS
	);
	$lines = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($lines, 0, 8)));
	$out = json_decode((string) end($lines), true);
	$send = array('action' => 'feedback_send', 'text' => 'Changed', 'reply_email' => '', 'include_site' => 0, 'screen' => 'view_products.php');

	pg_assert_same(0, $out['quiet'], 'drawing and typing send nothing');
	pg_assert_same('Changed', $out['kept'], 'a redraw keeps what was typed');
	pg_assert_same('7 / 2000', $out['count']);
	pg_assert_true($out['noWindow'], 'no window on the page, no link to it');
	pg_assert_same(array($send), $out['first'], 'one press, one send, no site');
	pg_assert_same('wait', $out['error']);
	pg_assert_same('Changed', $out['after'], 'a refusal keeps the text');
	pg_assert_same(array('include_site' => 1) + $send, array('include_site' => $out['second'][0]['include_site']) + $out['second'][0]);
	pg_assert_same(array('action' => 'assistant_talk_decide', 'assistant' => 'ai', 'change_id' => 'feedback:1', 'decision' => 'sent'), $out['second'][1]);
	pg_assert_same(" t\u{00A0}· sent", $out['sent']);
	pg_assert_true($out['closed']);
	pg_assert_same(array(0, 'empty'), $out['empty']);
	pg_assert_same(array('dismiss'), array_column($out['dismissed'], 'decision'), 'Dismiss sends nothing');
}
