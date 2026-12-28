<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An applied card says which document it made (includes/workspace/
 * change_made.php), by its name to who may open it and by its kind's word to
 * the others, and its quiet line says what was done where the record alone
 * does not tell it. The line's sentence and its links wrap beside the icon.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function assistant_card_made_card($over = array())
{
	return ws_talk_change_card($over + array(
		'id' => 4, 'type' => 'order', 'type_label' => 'Order', 'action' => 'invoice', 'action_label' => 'Issue the Invoice',
		'record_html' => '<span class="ws-tag">Order #1707</span>', 'record_label' => '', 'fields' => array(),
		'status' => 'applied', 'decided' => '15:24', 'decided_by' => 'Ada',
		'made' => array('text' => 'Invoice SAT-12', 'url' => '/edit_erp_invoice.php?id=7'),
	), '');
}

/** The decided line of cards, drawn by Node; null without Node. */
function assistant_card_made_lines($cards)
{
	$version = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $status);
	}

	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgmade') : false;

	if ($file === false) {
		return null;
	}

	$scripts = '';

	foreach (array('pg_assistant_ask', 'pg_assistant_cards') as $name) {
		$scripts .= file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js') . "\n";
	}

	file_put_contents($file, <<<'JS'
function Node(tag) { this.tagName = tag; this.className = ""; this.children = []; this.attrs = {}; this.text = ""; this.isConnected = true; }
Node.prototype = {
	setAttribute: function (name, value) { this.attrs[name] = value; },
	getAttribute: function (name) { return this.attrs[name]; },
	addEventListener: function () {},
	querySelectorAll: function () { return []; },
	appendChild: function (node) { this.children.push(node); return node; },
	all: function () { return this.children.reduce(function (list, one) { return list.concat([one], one.all()); }, []); }
};
Object.defineProperty(Node.prototype, "textContent", {
	get: function () { return this.text + this.children.map(function (one) { return one.textContent; }).join(""); },
	set: function (text) { this.text = text; this.children = []; }
});
Object.defineProperty(Node.prototype, "innerHTML", { set: function (html) { this.text = html.replace(/<[^>]*>/g, ""); } });
var document = {body: null, activeElement: null, addEventListener: function () {}, getElementById: function () { return null; }, querySelectorAll: function () { return []; },
	createElement: function (tag) { return new Node(tag); }, createTextNode: function (text) { var node = new Node(""); node.text = text; return node; }};
var window = {location: {pathname: "/"}, setTimeout: function () {}, addEventListener: function () {}};

JS
	. $scripts . 'var cards = ' . json_encode($cards) . ";\n" . <<<'JS'
console.log(JSON.stringify(cards.map(function (card) {
	var line = window.pgAssistantCards.card(card, {undo: "Undo", card_open: "Show"}, function () {}).all().filter(function (one) {
		return (" " + one.className + " ").indexOf(" pg-assistant-card-done ") >= 0;
	})[0];
	return {
		text: line.textContent,
		parts: line.children.filter(function (one) { return one.tagName; }).map(function (one) { return one.tagName; }),
		links: line.all().filter(function (one) { return one.tagName === "a"; }).map(function (one) { return [one.textContent, one.href]; })
	};
})));
JS
	);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);
	pg_assert_same(0, $status, implode("\n", array_slice($lines, 0, 8)));

	return json_decode((string) end($lines), true);
}

// What a write answered with, whichever way its writer names it.
function test_assistant_card_made_by_a_write()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php';

	pg_assert_same(array('type' => 'waybill', 'id' => 5), ws_change_made_by('order', 'waybill', array('ok' => true, 'made' => array('type' => 'waybill', 'id' => '5'))));
	pg_assert_same(array('type' => 'invoice', 'id' => 9), ws_change_made_by('erp_quote', 'invoice', array('ok' => true, 'id' => 3, 'invoice_id' => 9)));
	pg_assert_same(array('type' => 'erp_invoice', 'id' => 6, 'seen' => 'x'), ws_change_made_by('erp_invoice', 'create', array('ok' => true, 'made' => array('type' => 'erp_invoice', 'id' => 6, 'seen' => 'x'))), 'what the writer adds stays for a later step');
	pg_assert_same(null, ws_change_made_by('order', 'update', array('ok' => true, 'id' => 3)));
	pg_assert_same(null, ws_change_made_by('order', 'invoice', array('ok' => true, 'made' => null)));
}

// Read from the row of a change applied alone and of a step of a chain.
function test_assistant_card_made_is_read_from_the_row()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php';
	$row = array('status' => 'applied', 'record_type' => 'order', 'action' => 'invoice', 'record_id' => 1707, 'snapshot' => '{"made":{"type":"invoice","id":7},"site":[]}');

	pg_assert_same(array('type' => 'invoice', 'id' => 7), ws_change_made($row));
	pg_assert_same(array('type' => 'waybill', 'id' => 8), ws_change_made(array('snapshot' => '{"chain":{"made":{"type":"waybill","id":8}}}') + $row));
	pg_assert_same(null, ws_change_made(array('status' => 'pending') + $row));
	pg_assert_same(null, ws_change_made(array('snapshot' => null) + $row), 'applied before it was kept');
	pg_assert_same(null, ws_change_made(array('snapshot' => '{"chain":{"made":{"type":"order","id":1707}}}') + $row), 'the order itself is no document');
	pg_assert_same(array('type' => 'invoice', 'id' => 6), ws_change_made(array('snapshot' => '{"made":{"type":"erp_invoice","id":6,"seen":"x"}}') + $row));
	pg_assert_same(array('type' => 'erp_quote', 'id' => 4), ws_change_made(array('record_type' => 'erp_quote', 'action' => 'create', 'record_id' => 4, 'snapshot' => '') + $row));
}

// The number goes to who may open the document, the kind's word to the rest.
function test_assistant_card_made_as_the_reader_may_see_it()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php';
	$made = array('type' => 'invoice', 'id' => 7);

	pg_assert_same(array('text' => 'Invoice SAT-12', 'url' => '/i?id=7'), ws_change_made_shown($made, array('invoice:7' => array('label' => 'Invoice SAT-12', 'url' => '/i?id=7', 'known' => true))));
	pg_assert_same(array('text' => 'Invoice', 'url' => ''), ws_change_made_shown($made, array('invoice:7' => array('label' => 'Invoice', 'url' => '', 'known' => false))));
	pg_assert_same(null, ws_change_made_shown($made, array()), 'a document that is gone');
}

function test_assistant_card_made_on_the_line()
{
	$cards = array(
		assistant_card_made_card(),
		assistant_card_made_card(array('action' => 'waybill', 'action_label' => 'Issue the Delivery Note', 'made' => array('text' => 'Delivery Note', 'url' => ''))),
		assistant_card_made_card(array('action' => 'update', 'action_label' => '', 'made' => null, 'can_undo' => true)),
		assistant_card_made_card(array('status' => 'failed', 'error' => 'It is not possible.')),
	);
	pg_assert_same(null, $cards[3]['made'], 'a card that was not applied made nothing');
	$lines = assistant_card_made_lines($cards);

	if ($lines === null) {
		return;
	}

	$dot = "\u{00A0}· ";
	$line = function ($text) use ($dot) {
		return str_replace(' · ', $dot, $text);
	};
	pg_assert_same($line(' Issue the Invoice · Order #1707 · ' . $cards[0]['line'] . $dot . 'Invoice SAT-12'), $lines[0]['text']);
	pg_assert_same(array(array('Invoice SAT-12', '/edit_erp_invoice.php?id=7')), $lines[0]['links']);
	pg_assert_same($line(' Issue the Delivery Note · Order #1707 · ' . $cards[1]['line'] . $dot . 'Delivery Note'), $lines[1]['text']);
	pg_assert_same(array(), $lines[1]['links'], 'no address for who may not open it');
	pg_assert_same($line(' Order #1707 · ' . $cards[2]['line'] . $dot . 'Undo'), $lines[2]['text'], 'an edit is told by its record');
	pg_assert_same($line(' Issue the Invoice · Order #1707 · It is not possible.'), $lines[3]['text']);

	// The icon, one part that wraps, the arrow: never a dot or a link of its
	// own that could begin a line.
	foreach ($lines as $one) {
		pg_assert_same(array('i', 'span', 'button'), $one['parts']);
		pg_assert_true(strpos($one['text'], ' · ') === false, 'a dot that could begin a line: ' . $one['text']);
	}
}

// The line never wraps between its icon and its sentence.
function test_assistant_card_made_line_wraps_beside_its_icon()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	preg_match_all('/\n\.pg-assistant-(?:card-done|leave-line)[^{]*\{([^}]*)\}/', $css, $rules);

	pg_assert_true(count($rules[1]) > 0);

	foreach ($rules[1] as $rule) {
		pg_assert_true(strpos($rule, 'flex-wrap: wrap') === false, $rule);
	}
}

// Kept as the change is applied, and told by the card in a channel too.
function test_assistant_card_made_is_kept_and_told()
{
	pg_assert_contains('ws_change_made_keep((int) $change[\'id\'], ws_change_made_by($type, $action, $done));', pg_test_function_source('ws_change_apply'));
	pg_assert_contains('ws_change_made_shown($documents[(int) $row[\'id\']], $refs)', pg_test_function_source('ws_changes_map'));
	pg_assert_contains('ws_change_made_by(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php'));
	pg_assert_contains('change.made.url', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
