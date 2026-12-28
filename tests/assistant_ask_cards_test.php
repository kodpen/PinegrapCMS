<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every card on which an assistant asks for a yes is drawn in one frame
 * (assets/js/pg_assistant_ask.js): the register of its kinds is walked, each
 * drawn through the script that owns it, waiting and decided; and the server
 * answers no decided card a second time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/chain_card.php');

function assistant_ask_cards_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

/** The kinds of the register, read from the script. */
function assistant_ask_cards_kinds()
{
	preg_match('/var KINDS = (\[[^\]]+\]);/', assistant_ask_cards_source('assets/js/pg_assistant_ask.js'), $found);

	return (array) json_decode($found[1] ?? '[]', true);
}

/**
 * The cards of the register, waiting ("ask") and decided ("done"), as the
 * server hands them on: a kind without a sample fails the walk.
 */
function assistant_ask_cards_samples()
{
	$change = function ($over) {
		return ws_talk_change_card(array_merge(array(
			'id' => 4, 'type' => 'product', 'type_label' => 'Product', 'action' => 'update', 'action_label' => '',
			'record_html' => '', 'record_label' => 'Mug', 'hidden' => false, 'warning' => '', 'status' => 'pending',
			'error' => '', 'decided' => '', 'decided_by' => '', 'undone' => '', 'can_apply' => true, 'can_dismiss' => true, 'can_undo' => false, 'no_right' => false,
			'fields' => array(array('label' => 'Price', 'from' => '10.00', 'to' => '12.00', 'html' => '')),
		), $over), '');
	};
	$done = array('status' => 'applied', 'decided' => '15:24', 'decided_by' => 'Ada', 'can_apply' => false, 'can_dismiss' => false, 'can_undo' => true);
	$page = array('id' => 3, 'status' => 'pending', 'page_name' => 'Home', 'summary' => 'A calmer top', 'ops_count' => 2, 'details' => array());
	$task = array('id' => 6, 'title' => 'Call the supplier', 'description' => '', 'priority' => 'normal', 'people' => array('Ada'), 'due' => '', 'status' => 'pending', 'can_decide' => true, 'decided_by' => '', 'task_id' => 0, 'task_number' => '');
	$words = array('app' => 'Application', 'permission' => 'Permission', 'give' => 'Give the permission', 'question' => 'q', 'failed' => 'f', 'open' => 'Show the card');
	$permission = array('id' => 'permission:5', 'state' => 'ask', 'title' => 'Permission needed', 'app' => 'Pinegrap AI', 'permission' => 'Products', 'want' => 'It reads the products.', 'line' => '', 'words' => $words);
	$feedback = array('id' => 'feedback:5', 'assistant' => 'ai', 'state' => 'draft', 'title' => 'Feedback to Kodpen', 'text' => 'Slow.', 'line' => '', 'max' => 2000,
		'words' => array('field' => 'f', 'site' => 's', 'meta' => 'm', 'send' => 'Send feedback', 'dismiss' => 'Dismiss', 'email' => 'e', 'empty' => 'n', 'failed' => 'x', 'sent' => 'Sent', 'does' => 'Sends this text.', 'open' => 'Show the card'));

	return array(
		'change'     => array('ask' => $change(array()), 'done' => $change($done)),
		'setting'    => array('ask' => $change(array('id' => 5, 'type' => 'setting')), 'done' => $change(array('id' => 5, 'type' => 'setting') + $done)),
		'flow'       => array('ask' => $change(array('id' => 7, 'type' => 'flow', 'action' => 'draft', 'draft' => array('can_dismiss' => true), 'can_apply' => false)), 'done' => $change(array('id' => 7, 'type' => 'flow', 'action' => 'draft', 'draft' => null, 'flow_id' => 12, 'can_undo' => false) + $done)),
		'design'     => array('ask' => pg_design_ai_talk_card($page, false, '', '/studio'), 'done' => pg_design_ai_talk_card(array('status' => 'applied', 'applied_to' => 'page') + $page, true, '15:24', '/studio', true, 'Ada')),
		'task'       => array('ask' => ws_talk_task_card($task), 'done' => ws_talk_task_card(array('status' => 'accepted', 'task_id' => 12, 'task_number' => 'T-12', 'decided_by' => 'Ada', 'can_decide' => false) + $task)),
		'leave'      => array('ask' => array('request' => 9, 'state' => 'ask', 'once' => true), 'done' => array('request' => 9, 'state' => 'given', 'once' => false)),
		'permission' => array('ask' => $permission, 'done' => array('id' => 'permission:6', 'state' => 'given', 'line' => 'Given by Ada · 15:24') + $permission),
		'feedback'   => array('ask' => $feedback, 'done' => array('id' => 'feedback:6', 'state' => 'sent', 'text' => '', 'line' => 'Sent · 15:24') + $feedback),
		// Its row goes away with the last waiting card: never decided itself.
		'bulk'       => array('ask' => array('apply' => 2, 'dismiss' => 3), 'done' => null),
		// Written or dismissed, its card goes away.
		'fill'       => array('ask' => null, 'done' => null),
		'chain'      => array('ask' => pg_test_chain_card(), 'done' => pg_test_chain_card(array('state' => 'done', 'applied' => 2, 'next' => 0, 'can_apply' => false, 'can_leave' => false, 'decided' => '15:24'), 'done')),
		// Set up, its card goes away.
		'setup'      => array('ask' => array('label' => 'ChatGPT', 'note' => '', 'item' => array('key' => 'provider-openai', 'icon' => 'bi-stars', 'provider' => 'OpenAI', 'does' => 'With the site\'s key.', 'missing' => 'the key', 'href' => '#x')), 'done' => null),
		// Decided in place: its node is painted again (test_assistant_ask_cards_field()).
		'door'       => array('ask' => array('agent' => 1, 'mark' => 'm', 'title' => 'Scout asks for a push door', 'picture' => '', 'host' => 'api.anthropic.com', 'path' => '/v1/fire', 'reason' => '<b>No</b> https://x.example', 'words' => array('does' => 'd', 'address' => 'Address', 'reason' => 'Reason', 'token' => 'Token', 'help' => 'Wakes it once.', 'save' => 'Save', 'dismiss' => 'Dismiss', 'empty' => 'Enter it.', 'failed' => 'f', 'open' => 'Show the card')), 'done' => null),
	);
}

/** The cards drawn by Node on a stand-in page, null without Node. */
function assistant_ask_cards_drawn()
{
	static $drawn = false;

	if ($drawn !== false) {
		return $drawn;
	}

	$drawn = null;
	$version = array();
	$status = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $version, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgassask') : false;

	if ($file === false) {
		return null;
	}

	$scripts = '';

	foreach (array('workspace_dates', 'pg_assistant_ask', 'pg_assistant_feedback', 'pg_assistant_permission', 'pg_assistant_setup', 'pg_assistant_chain', 'pg_assistant_cards', 'workspace_agent_door') as $name) {
		$scripts .= assistant_ask_cards_source('assets/js/' . $name . '.js') . "\n";
	}

	file_put_contents($file, <<<'JS'
function Node(tag) {
	this.tagName = tag;
	this.className = "";
	this.children = [];
	this.on = {};
	this.attrs = {};
	this.isConnected = true;
	this.text = "";
}
Node.prototype = {
	setAttribute: function (name, value) { this.attrs[name] = value; },
	getAttribute: function (name) { return this.attrs[name]; },
	focus: function () {},
	setSelectionRange: function () {},
	addEventListener: function (name, run) { this.on[name] = run; },
	fire: function (name) { if (!this.disabled && this.on[name]) { this.on[name]({}); } },
	appendChild: function (node) { this.children.push(node); return node; },
	all: function () { return this.children.reduce(function (list, child) { return list.concat([child], child.all()); }, []); },
	list: function (name) { return this.all().filter(function (one) { return (" " + one.className + " ").indexOf(" " + name + " ") >= 0; }); },
	find: function (name) { return this.list(name)[0] || null; }
};
Object.defineProperty(Node.prototype, "textContent", {
	get: function () { return this.text + this.children.map(function (one) { return one.textContent; }).join(""); },
	set: function (text) { this.text = text; this.children = []; }
});
var document = {body: null, activeElement: null, getElementById: function () { return null; }, addEventListener: function () {},
	createElement: function (tag) { return new Node(tag); }, createDocumentFragment: function () { return new Node(""); }, createTextNode: function (text) { var node = new Node(""); node.text = text; return node; }};
var window = {location: {pathname: "/pinegrap/index.php"}, setTimeout: setTimeout, addEventListener: function () {}};

JS
	. $scripts . 'var samples = ' . json_encode(assistant_ask_cards_samples()) . ";\n" . <<<'JS'
var words = {apply: "Apply", dismiss: "Dismiss", undo: "Undo", compare: "Compare", card_open: "Show the card", more: "{n} more",
	apply_all: "Apply all ({n})", dismiss_all: "Dismiss all", bulk_title: "{n} changes are waiting", bulk_does: "At once.", bulk_dismiss: "Dismisses.",
	leave_ask: "May it?", leave_line: "Without asking.", leave_job: "For this job", leave_once: "This time", leave_no: "No", leave_given: "Given.", leave_back: "Take it back", leave_taken: "Taken."};
var none = function () { return new Promise(function () {}); };
var door = {sent: []};
var draw = {
	leave: function (data) { return window.pgAssistantCards.leave(data, words, none); },
	permission: function (data) { return window.pgAssistantPermission.card(data, none); },
	chain: function (data) { return window.pgAssistantChain.card(data, {}); },
	setup: function (data) { return window.pgAssistantSetup.card(data, {title: "{name} is not set up", provider: "Provider", missing: "Missing", set_up: "Set it up", close: "Close", admin: "a"}, function () {}); },
	feedback: function (data) { return window.pgAssistantFeedback.card(data, none); },
	door: function (data) {
		door.view = {doorAsks: {items: [data]}, tab: "messages", composerWrap: new Node("div")};
		door.view.composerWrap.querySelector = function () { return this.children[0] || null; };
		door.view.composerWrap.insertBefore = function (node) { this.children.unshift(node); };
		window.PGWsAgentDoor.hold(door.view, function (action, body) { door.sent.push([action, body]); return {then: function (yes, no) { door.yes = yes; door.no = no; }}; });
		return door.view.composerWrap.children[0].children[0];
	},
	bulk: function (data) {
		return window.pgAssistantCards.under({id: 8, cards: [samples.change.ask, samples.setting.ask], bulk: data}, words, none, none).list("pg-assistant-card").filter(function (one) { return one.attrs["data-ask"] === "bulk"; })[0];
	}
};
var has = function (node, name) { return (" " + node.className + " ").indexOf(" " + name + " ") >= 0; };
var tell = function (node) {
	var foot = node.find("pg-assistant-card-foot");
	var first = node.children[0];
	return {
		ask: node.attrs["data-ask"],
		top: node.children.slice(0, 2).map(function (one) { return one.className; }),
		icon: first.children[0].tagName,
		last: foot ? node.children[node.children.length - 1] === foot : null,
		ranks: foot ? foot.children.map(function (one) { return has(one, "pg-button-fill") ? "yes" : (has(one, "pg-assistant-card-dismiss") ? "no" : (has(one, "pg-button-quiet") ? "other" : "?")); }) : [],
		words: foot ? foot.children.map(function (one) { return one.textContent; }) : [],
		line: ((node.find("pg-assistant-card-done") || {}).textContent || "").replace(/\u00A0/g, " ")
	};
};
var out = {kinds: window.pgAssistantAsk.kinds, ask: {}, done: {}};
out.kinds.forEach(function (kind) {
	var one = samples[kind];
	var card = draw[kind] || function (data) { return window.pgAssistantCards.card(data, words, none); };
	if (!one || !one.ask) { return; }
	out.ask[kind] = tell(card(one.ask));
	if (!one.done) { return; }
	var node = card(one.done);
	var told = tell(node);
	var arrow = node.find("pg-assistant-card-arrow");
	var body = node.find("pg-assistant-card-body");
	told.shut = [body.hidden, arrow.attrs["aria-expanded"], arrow.attrs["aria-controls"] === body.id, arrow.attrs["aria-label"]];
	arrow.fire("click");
	told.open = [body.hidden, arrow.attrs["aria-expanded"]];
	told.kept = card(one.done).find("pg-assistant-card-body").hidden;
	told.body = body.children.slice(0, 2).map(function (one) { return one.className; });
	told.press = body.all().filter(function (one) { return one.tagName === "button" || one.tagName === "textarea"; }).length;
	out.done[kind] = told;
});
// The card's field, through an empty press, a refusal, Enter and the answer.
(function () {
	var node = draw.door(samples.door.ask);
	var input = node.all().filter(function (one) { return one.tagName === "input"; })[0];
	var label = node.list("pg-field-label")[0];
	var error = node.list("pg-field-error")[0];
	var field = {type: input.type, label: label.htmlFor === input.id, tied: false, marks: input.attrs, before: input.value || ""};
	var enter = function () { input.on.keydown({key: "Enter", preventDefault: function () {}}); };
	input.value = "";
	enter();
	field.empty = [error.textContent, door.sent.length];
	input.value = "tok-1";
	window.PGWsAgentDoor.hold(door.view, null);
	field.same = node.all().indexOf(input) >= 0 && input.value === "tok-1" && door.view.composerWrap.children[0].children[0] === node;
	enter();
	field.sent = door.sent[0];
	field.after = [input.value, input.disabled];
	enter();
	field.twice = door.sent.length;
	door.no(new Error("HTTP 401"));
	field.refused = [error.textContent, error.hidden, input.value, input.disabled, input.attrs["aria-invalid"]];
	field.help = node.list("pg-field-help").map(function (one) { return [one.textContent, input.attrs["aria-describedby"].split(" ").indexOf(one.id) >= 0]; })[0];
	field.tied = input.attrs["aria-describedby"].split(" ").indexOf(error.id) >= 0;
	input.value = "tok-2";
	enter();
	door.yes({state: "saved", line: "Saved by Zehra"});
	field.decided = [node.className, node.all().filter(function (one) { return one.tagName === "input"; }).length, node.find("pg-assistant-card-done").textContent];
	field.kept = JSON.stringify(node.askField || null);
	field.reason = samples.door.ask.reason;
	field.shown = node.textContent.indexOf(field.reason) >= 0;
	out.field = field;
}());
console.log(JSON.stringify(out));
JS
	);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($lines, 0, 8)));
	$drawn = json_decode((string) end($lines), true);

	return $drawn;
}

// A new kind has a sample here and is drawn by the builder, or this fails.
function test_assistant_ask_cards_walk_the_register()
{
	$kinds = assistant_ask_cards_kinds();
	$samples = array_keys(assistant_ask_cards_samples());
	sort($samples);
	$sorted = $kinds;
	sort($sorted);
	pg_assert_same($sorted, $samples, 'a sample for every kind of the register');

	$drawn = assistant_ask_cards_drawn();

	if ($drawn === null) {
		return;
	}

	// Drawn in the open form's own column, not through a card of the talk.
	pg_assert_contains('kind: "fill"', assistant_ask_cards_source('assets/js/pg_assistant_fill.js'));

	foreach (array_diff($kinds, array('fill')) as $kind) {
		$card = $drawn['ask'][$kind];
		pg_assert_same($kind, $card['ask'], $kind . ' is drawn by the builder');
		pg_assert_same(array('pg-assistant-card-title', 'pg-assistant-card-does'), $card['top'], $kind . ': the title, then what a yes does');
		pg_assert_same('i', $card['icon'], $kind . ': an icon before the title');
		pg_assert_true($card['last'], $kind . ': the buttons last');
		pg_assert_same('yes', $card['ranks'][0], $kind . ': the yes first and filled');
		pg_assert_same(1, count(array_keys($card['ranks'], 'yes')), $kind . ': one yes');
		$no = array_search('no', $card['ranks'], true);
		pg_assert_true(($no === false) || ($no === count($card['ranks']) - 1), $kind . ': the no last');
		pg_assert_false(in_array('?', $card['ranks'], true), $kind . ': every button has a rank');
	}

	pg_assert_same(array('Apply', 'Compare', 'Dismiss'), $drawn['ask']['change']['words']);
	pg_assert_same(array('Apply', 'Open in the Studio', 'Dismiss'), $drawn['ask']['design']['words']);
	pg_assert_same(array('For this job', 'This time', 'No'), $drawn['ask']['leave']['words']);
	pg_assert_same(array('Give the permission'), $drawn['ask']['permission']['words']);
	pg_assert_same(array('Set it up', 'Close'), $drawn['ask']['setup']['words']);
	pg_assert_same(array('Apply all (2)', 'Dismiss all'), $drawn['ask']['bulk']['words']);
}

// The one field a card may ask with: named, tied to its error, the same node
// while the card waits, emptied as it is sent, gone once it is decided.
function test_assistant_ask_cards_field()
{
	$drawn = assistant_ask_cards_drawn();

	if ($drawn === null) {
		return;
	}

	$field = $drawn['field'];
	pg_assert_same('password', $field['type']);
	pg_assert_true($field['label'], 'a label bound to it');
	pg_assert_true($field['tied'], 'the error is tied to it');
	pg_assert_same(array('new-password', ''), array($field['marks']['autocomplete'], $field['marks']['data-pg-secret']));
	pg_assert_same(array('Wakes it once.', true), $field['help'], 'said before the press');
	pg_assert_same('', $field['before'], 'never filled');
	pg_assert_same(array('Enter it.', 0), $field['empty']);
	pg_assert_true($field['same'], 'held again, the node and what is typed stay');
	pg_assert_same(array('ws_agent_door_ask_token', array('agent_id' => 1, 'mark' => 'm', 'routine_token' => 'tok-1')), $field['sent'], 'Enter presses Save');
	pg_assert_same(array('', true), $field['after'], 'emptied as it is sent');
	pg_assert_same(1, $field['twice'], 'one press on its way');
	pg_assert_same(array('HTTP 401', false, '', false, 'true'), $field['refused']);
	pg_assert_same(0, $field['decided'][1], 'decided: no field');
	pg_assert_contains('Saved by Zehra', $field['decided'][2]);
	pg_assert_same('null', $field['kept']);
	pg_assert_true($field['shown'], 'the reason is plain text');

	// api() keeps the body of an action that ends in _save.
	pg_assert_same(0, preg_match('/_save[\'"]/', assistant_ask_cards_source('assets/js/workspace_agent_door.js')));
}

// "Watch my screen", the page reader and the fill all ask one function what
// they never read: the field is one of those.
function test_assistant_ask_cards_field_is_never_read()
{
	$watch = assistant_ask_cards_source('assets/js/pg_assistant_watch.js');
	pg_assert_same(1, preg_match('/    var SECRET_NAME = .*;/', $watch, $name));
	pg_assert_same(1, preg_match('/    function secretPart\(.*?\n    }\n/s', $watch, $part));
	pg_assert_same(1, preg_match('/    function secretField\(.*?\n    }\n/s', $watch, $secret));
	pg_assert_contains('told.secret(', assistant_ask_cards_source('assets/js/pg_assistant_fill.js'));
	$file = tempnam(sys_get_temp_dir(), 'pgsecret');
	file_put_contents($file, $name[0] . $part[0] . $secret[0] . 'function f(type, marked) { return {type: type, name: "", id: "pg_assistant_ask_field_1", getAttribute: function () { return "new-password"; }, closest: function () { return marked ? {} : null; }}; }'
		. 'console.log(JSON.stringify([secretField(f("password", false)), secretField(f("text", true))]));');
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);

	if ($status === 0) {
		pg_assert_same('[true,true]', end($lines));
	}
}

// Decided: one line, no yes and no no, an arrow that opens it to read.
function test_assistant_ask_cards_decided_fold()
{
	$drawn = assistant_ask_cards_drawn();

	if ($drawn === null) {
		return;
	}

	foreach (array_diff(assistant_ask_cards_kinds(), array('bulk', 'fill', 'setup', 'door')) as $kind) {
		$card = $drawn['done'][$kind];
		pg_assert_same($kind, $card['ask']);
		pg_assert_same(array(), $card['ranks'], $kind . ': no button that decides');
		pg_assert_same(array(true, 'false', true, 'Show the card'), $card['shut'], $kind . ': folded');
		pg_assert_same(array(false, 'true'), $card['open'], $kind . ': the arrow opens it');
		pg_assert_false($card['kept'], $kind . ': drawn anew it stays open');
		pg_assert_same('pg-assistant-card-title', $card['body'][0], $kind . ': it says again what was asked');
		pg_assert_same(0, $card['press'], $kind . ': nothing to press in it');
	}

	pg_assert_contains('Mug · Applied by Ada · 15:24 · Undo', $drawn['done']['change']['line']);
	pg_assert_contains('Home · Applied by Ada · 15:24 · Undo', $drawn['done']['design']['line']);
	pg_assert_contains('Opened as T-12 by Ada', $drawn['done']['task']['line']);
	pg_assert_contains('Opened as a flow by Ada · 15:24', $drawn['done']['flow']['line']);
	pg_assert_contains('Take it back', $drawn['done']['leave']['line']);
}

// Every kind the server names stands in the register, and only the builder
// lays out the frame's title and decided line.
function test_assistant_ask_cards_no_kind_skips_the_builder()
{
	$kinds = assistant_ask_cards_kinds();
	$named = array();

	foreach (array('includes/workspace/assistant_talk_cards.php', 'includes/workspace/ai_posts.php', 'includes/fn/designer_ai_reach.php') as $file) {
		preg_match_all("/'ask'\s*=>([^\n]+)/", assistant_ask_cards_source($file), $lines);

		foreach ($lines[1] as $line) {
			preg_match_all("/(?:\? |: |^ )'(\w*)'/", $line, $words);
			$named = array_merge($named, array_filter($words[1]));
		}
	}

	pg_assert_true(count(array_unique($named)) >= 5, 'the server names its kinds');
	pg_assert_same(array(), array_values(array_diff($named, $kinds)), 'each is in the register');

	// The buttons that say no are the builder's: no other script draws one.
	foreach ((array) glob(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_*.js') as $path) {
		$name = basename($path);

		if (substr($name, -7) !== '.min.js') {
			pg_assert_same(0, preg_match('/pg-button[^\n]*words\.(dismiss|dismiss_all|leave_no|apply|give|send)\b/', (string) file_get_contents($path)), $name . ' draws no asking button of its own');
		}
	}
}

// What a yes does is said before it, and what cannot be undone says so.
function test_assistant_ask_cards_say_what_a_yes_does()
{
	pg_assert_same('Writes the new values to this record.', ws_talk_change_does(array('type' => 'product', 'action' => 'update')));
	pg_assert_same('Writes the new values to this record. This cannot be undone.', ws_talk_change_does(array('type' => 'user', 'action' => 'update', 'lasting' => true)));
	pg_assert_same('Adds this new record.', ws_talk_change_does(array('type' => 'product', 'action' => 'create')));
	pg_assert_same('Gone for good.', ws_talk_change_does(array('type' => 'product', 'action' => 'delete', 'warning' => 'Gone for good.')));
	pg_assert_same('Changes the whole site.', ws_talk_change_does(array('type' => 'setting', 'action' => 'update')));
	pg_assert_contains('cannot be undone', ws_talk_change_does(array('type' => 'mcp_call', 'action' => 'call')));
	pg_assert_same('Deletes these 4 records for good.', ws_talk_change_does(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('total' => 4, 'delete' => true))));

	// One record is spoken of as one.
	foreach (array('Deletes this record for good.' => array('delete' => true), 'Adds this new record.' => array('create' => true), 'Writes the new values to this record.' => array(), 'Does this to the record.' => array('work' => true, 'open' => 1, 'total' => 3)) as $words => $bulk) {
		pg_assert_same($words, ws_talk_change_does(array('type' => 'product', 'action' => 'bulk', 'bulk' => $bulk + array('total' => 1))));
	}

	$source = pg_test_function_source('ws_changes_map');
	pg_assert_contains("'lasting'      => \$pending && ws_change_no_way_back(\$row, \$types)", $source);
}

// Decided by whom and when, as far as it is known.
function test_assistant_ask_cards_decided_line()
{
	pg_assert_same('Applied', ws_talk_decided_line('Applied', '', ''));
	pg_assert_same('Applied · 15:24', ws_talk_decided_line('Applied', '', '15:24'));
	pg_assert_same('Dismissed by Ada', ws_talk_decided_line('Dismissed', 'Ada', ''));
	pg_assert_same('Undone by Ada · 15:24', ws_talk_decided_line('Undone', 'Ada', '15:24'));
}

// The server answers no decided card again: each road refuses it, and the
// write itself names the waiting state, so two presses at once decide once.
function test_assistant_ask_cards_decided_once_at_the_server()
{
	pg_assert_contains("if (\$change['status'] !== 'pending') {", pg_test_function_source('ws_change_dismiss_check'));

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_contains("status = 'pending'", $apply, 'the write takes a waiting proposal only');
	pg_assert_contains('Somebody has already decided about this proposal.', $apply);
	pg_assert_contains("AND status = 'pending'", pg_test_function_source('ws_change_dismiss'));

	foreach (array('ws_claude_draft_accept', 'ws_claude_draft_dismiss') as $road) {
		pg_assert_contains('ws_claude_draft_open(', pg_test_function_source($road), $road . ' asks whether it is open');
		pg_assert_contains('mysqli_affected_rows', pg_test_function_source($road), $road . ' decides once');
	}

	$dismiss = pg_test_function_source('pg_design_ai_dismiss');
	pg_assert_contains("AND status IN ('pending', 'stale')", $dismiss, 'a design applied meanwhile stays applied');
	pg_assert_contains('mysqli_affected_rows', $dismiss);
	pg_assert_contains('A choice was made for this job already.', pg_test_function_source('ws_talk_leave_decide'));
}

// The Studio's tab hands the cards a part of the panel's words: every word
// the builder's frame needs there is in it, or a title would stay empty.
function test_assistant_ask_cards_have_their_words_in_the_studio()
{
	$source = pg_test_function_source('pg_design_ai_tab_card_words');

	foreach (array('apply', 'dismiss', 'apply_all', 'dismiss_all', 'bulk_title', 'bulk_does', 'bulk_dismiss', 'card_open') as $word) {
		pg_assert_contains("words." . $word, assistant_ask_cards_source('assets/js/pg_assistant_cards.js'), $word . ' is a word of the cards');
		pg_assert_contains("'" . $word . "'", $source, $word . ' reaches the Studio');
	}
}
