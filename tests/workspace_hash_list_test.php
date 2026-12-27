<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the # list of the Workspace writing boxes. The server's part
 * (includes/workspace/refs.php): the tone of a record's status pill
 * (ws_ref_status_tone()), what a found record's row draws
 * (ws_ref_search_row()), and the grouped answer to words typed with no
 * kind. The client's part (assets/js/workspace.js), run under Node: the
 * results grouped by kind (hashGroups()), the recent list's order and cap
 * (hashRecentAdd()), the kind word typed with a space (hashTypedKind()),
 * and the order and tone of the kinds' cells (hashKinds()).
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
require_once(__DIR__ . '/helpers/source_reader.php');

// Each kind's stored codes take the look's tones; a code with no pill, or a
// kind with none, answers ''.
function test_workspace_hash_list_status_tone()
{
	pg_assert_same('teal', ws_ref_status_tone('order', 'complete'), 'a complete order');
	pg_assert_same('rose', ws_ref_status_tone('order', 'cancelled'), 'a cancelled order');
	pg_assert_same('amber', ws_ref_status_tone('invoice', 'partially_paid'), 'a part-paid invoice');
	pg_assert_same('teal', ws_ref_status_tone('invoice', 'paid'), 'a paid invoice');
	pg_assert_same('violet', ws_ref_status_tone('erp_quote', 'invoiced'), 'an invoiced quote');
	pg_assert_same('gray', ws_ref_status_tone('product', 'disabled'), 'a switched-off product');
	pg_assert_same('', ws_ref_status_tone('product', ''), 'a product that is on');
	pg_assert_same('blue', ws_ref_status_tone('task', 'doing'), 'a task under way');
	pg_assert_same('', ws_ref_status_tone('user_account', 'Manager'), 'a user has no status pill');
	pg_assert_same('', ws_ref_status_tone('order', 'unknown'), 'a code no map knows');
}

// The end text leaves the detail; a status with a tone becomes the pill, one
// without stays in the detail.
function test_workspace_hash_list_search_row()
{
	$order = ws_ref_search_row(array('meta' => 'Kodpen · ₺767,69', 'status' => 'Complete', 'end' => '₺767,69', 'tone' => 'teal'));

	pg_assert_same('Kodpen', $order['detail'], 'the total leaves the detail');
	pg_assert_same('₺767,69', $order['end'], 'the total is the end');
	pg_assert_same(array('label' => 'Complete', 'tone' => 'teal'), $order['status'], 'the status is a pill');

	$user = ws_ref_search_row(array('meta' => 'ayse@example.com', 'status' => 'Manager'));

	pg_assert_same('ayse@example.com · Manager', $user['detail'], 'a status with no tone stays in the detail');
	pg_assert_same('', $user['end'], 'no end');
	pg_assert_same(null, $user['status'], 'no pill');

	$task = ws_ref_search_row(array('meta' => '12.12.2026', 'status' => 'To do', 'end' => '12.12.2026', 'tone' => 'gray'));

	pg_assert_same('', $task['detail'], 'the due date is the end, not the detail too');
	pg_assert_same('12.12.2026', $task['end'], 'the due date');

	$page = ws_ref_search_row(array('meta' => '', 'status' => ''));

	pg_assert_same(array('detail' => '', 'end' => '', 'status' => null), $page, 'a page has nothing beside its name');
}

// ws_ref_search() hands each row the list's parts; the resolver gives the
// ends and tones of the kinds that have them; the action answers the
// grouped search only for the # list's words with no kind.
function test_workspace_hash_list_wiring()
{
	pg_assert_true(strpos(pg_test_function_source('ws_ref_search'), '+ ws_ref_search_row($ref)') !== false, 'each found row carries detail, end and status');

	$resolve = pg_test_function_source('ws_refs_resolve');

	foreach (array('order', 'product', 'invoice', 'erp_account', 'receipt', 'edoc', 'erp_quote', 'cart_quote', 'waybill', 'label', 'booking', 'task') as $kind) {
		pg_assert_true(strpos($resolve, "\$finish('" . $kind . "'") !== false, $kind . ' gives its end and tone');
	}

	$grouped = pg_test_function_source('ws_ref_search_grouped');

	pg_assert_true(strpos($grouped, 'ws_ref_types($viewer)') !== false, 'only the kinds the reader may tag');
	pg_assert_true(strpos($grouped, '< 2') !== false, 'two characters at least');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true(strpos($actions, 'ws_ref_search_grouped($viewer') !== false, 'ws_ref_search answers the grouped search');
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent.
function workspace_hash_list_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", (int) $start);

	return (string) substr($source, (int) $start, (int) $end - (int) $start) . "\n    }\n";
}

// Runs a body of JavaScript under Node beside the list's pure functions and
// answers what it printed as JSON; null when Node is not installed.
function workspace_hash_list_test_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n";

	// The Message kind's helpers read BOOT and t(): stand-ins for them.
	$script .= "var BOOT = { ref_types: " . workspace_hash_list_test_types() . ", people: [{ id: 3, name: 'Ayşe Demir', initials: 'AD' }] };\n"
		. "function t(key, value) { return ({ mr_kind: 'Message', mr_poll: 'Poll: ' + value, mr_label: 'Message #' + value, mr_yesterday: 'Yesterday' })[key] || key; }\n";

	foreach (array('foldText', 'hashKinds', 'hashTypes', 'hashMessageRow', 'hashTypedKind', 'hashGroups', 'hashRecentAdd', 'hashRecentKept', 'hashMessageWhen') as $name) {
		$text = workspace_hash_list_test_function($name);
		pg_assert_true($text !== '', $name . ' is found');
		$script .= $text;
	}

	$script .= "\nconsole.log(JSON.stringify((function () {\n" . $body . "\n})()));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwshash');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . $printed);

	return is_array($answer) ? $answer : array();
}

// The kinds a reader may tag, as ws_ref_types() gives them to the client.
function workspace_hash_list_test_types()
{
	return json_encode(array(
		'order'   => array('label' => 'Order', 'icon' => 'bi-bag-check', 'prefixes' => array('sip', 'siparis', 'sipariş', 'order', 'o')),
		'product' => array('label' => 'Product', 'icon' => 'bi-box-seam', 'prefixes' => array('urun', 'ürün', 'product', 'p')),
		'contact' => array('label' => 'Contact', 'icon' => 'bi-person-vcard', 'prefixes' => array('kisi', 'kişi', 'contact', 'k')),
		'new_one' => array('label' => 'New one', 'icon' => 'bi-star', 'prefixes' => array('yeni')),
		'task'    => array('label' => 'Task', 'icon' => 'bi-check2-square', 'prefixes' => array('gorev', 'görev', 'task', 'g')),
	));
}

// Words with no kind: each kind's records under it in the kinds' order,
// three at most, with how many came; a kind the order does not name comes
// last; a kind with nothing found is left out.
function test_workspace_hash_list_groups_by_kind()
{
	$answer = workspace_hash_list_test_node('
		var items = [
			{ type: "product", id: 1 }, { type: "order", id: 9 }, { type: "product", id: 2 },
			{ type: "other", id: 5 }, { type: "product", id: 3 }, { type: "product", id: 4 }, { type: "order", id: 8 }
		];
		return hashGroups(items, ["order", "contact", "product"], 3).map(function (group) {
			return [group.kind, group.count, group.items.map(function (item) { return item.id; }), group.more];
		});');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('order', 2, array(9, 8), false),
		array('product', 4, array(1, 2, 3), true),
		array('other', 1, array(5), false),
	), $answer);
}

// The recent picks: the newest first, a tag never twice, three at most;
// a stored list that is no list is read as none.
function test_workspace_hash_list_recent_order_and_cap()
{
	$answer = workspace_hash_list_test_node('
		var list = [];
		["<#order:1>", "<#product:2>", "<#order:1>", "<#task:3>", "<#contact:4>"].forEach(function (token) {
			list = hashRecentAdd(list, { token: token }, 3);
		});
		return {
			list: list.map(function (item) { return item.token; }),
			broken: hashRecentAdd("x", { token: "<#page:5>" }, 3).map(function (item) { return item.token; }),
			holes: hashRecentAdd([null, { label: "no token" }, { token: "<#file:6>" }], { token: "<#page:5>" }, 3).map(function (item) { return item.token; })
		};');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#contact:4>', '<#task:3>', '<#order:1>'), $answer['list'], 'newest first, no twice, three at most');
	pg_assert_same(array('<#page:5>'), $answer['broken'], 'a stored value that is no list');
	pg_assert_same(array('<#page:5>', '<#file:6>'), $answer['holes'], 'entries without a tag are dropped');
}

// "#sip 11": a kind's word and a space pick the kind, in Turkish letters or
// plain; a word that names no kind, or no space yet, picks none.
function test_workspace_hash_list_typed_kind()
{
	$answer = workspace_hash_list_test_node('
		var types = ' . workspace_hash_list_test_types() . ';
		return ["sip 11", "SİPARİŞ 11", "siparis ", "ürün kupa mavi", "kisi", "kupa 12", "", "k ayşe"].map(function (query) {
			return hashTypedKind(query, types);
		});');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('type' => 'order', 'search' => '11'), $answer[0], 'the short word');
	pg_assert_same(array('type' => 'order', 'search' => '11'), $answer[1], 'Turkish capitals fold');
	pg_assert_same(array('type' => 'order', 'search' => ''), $answer[2], 'the word and a space: the kind, nothing searched yet');
	pg_assert_same(array('type' => 'product', 'search' => 'kupa mavi'), $answer[3], 'the words after it stay whole');
	pg_assert_same(null, $answer[4], 'no space yet');
	pg_assert_same(null, $answer[5], 'a word that names no kind');
	pg_assert_same(null, $answer[6], 'nothing typed');
	pg_assert_same(array('type' => 'contact', 'search' => 'ayşe'), $answer[7], 'a one-letter word');
}

// The kinds' cells: in the drawing's order (the work, the shop, people, the
// books, the site), each in its area's tone; only the kinds given, and one
// the order does not name last, in gray.
function test_workspace_hash_list_kinds_order_and_tone()
{
	$answer = workspace_hash_list_test_node('
		return hashKinds(' . workspace_hash_list_test_types() . ').map(function (kind) {
			return [kind.key, kind.tone, kind.label];
		});');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('task', 'violet', 'Task'),
		array('order', 'teal', 'Order'),
		array('product', 'amber', 'Product'),
		array('contact', 'blue', 'Contact'),
		array('new_one', 'gray', 'New one'),
	), $answer);
}

// The wiring of the list in workspace.js: no chip row, the kinds as cells
// the keys walk, Backspace and × take the kind off, a pick is remembered,
// the grouped search is asked for words with no kind.
function test_workspace_hash_list_client_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, 'ws-picker-types') === false, 'the sideways chip row is gone');
	pg_assert_true(strpos($source, "querySelectorAll('.ws-picker-item, .ws-hash-kind')") !== false, 'the arrows walk the rows, then the cells');
	pg_assert_true(strpos($source, "(event.key === 'Backspace') && (this.pickerMode === 'record')") !== false, 'Backspace in an empty query takes the kind off');
	pg_assert_true(strpos($source, 'hashRemember(item);') !== false, 'a tagged record is remembered');
	pg_assert_true(strpos($source, "{ type: 'all', q: search, per: 10 }") !== false, 'words with no kind ask for every kind\'s own matches');
	pg_assert_true(strpos($source, "el('div', 'ws-picker ws-hash')") !== false, 'every list of the box takes the frame');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true(strpos($css, '.ws-picker.ws-hash {') !== false, 'the frame');
	pg_assert_true(strpos($css, 'grid-template-columns: repeat(8, minmax(0, 1fr));') !== false, 'the kinds in a grid of eight');
}

// The Message kind: first among the kinds, in violet, only in a box that
// takes message tags and has a channel; its words pick it like any kind.
function test_workspace_hash_list_message_kind()
{
	$answer = workspace_hash_list_test_node('
		var box = { channel: { id: 7 }, rich: { options: { messageRefs: true } } };
		var types = hashTypes(box);
		return {
			first: hashKinds(types).slice(0, 2).map(function (kind) { return [kind.key, kind.tone, kind.label]; }),
			note: Object.keys(hashTypes({ channel: null, rich: { options: {} } })).indexOf("message"),
			noRefs: Object.keys(hashTypes({ channel: { id: 7 }, rich: { options: {} } })).indexOf("message"),
			typed: ["mesaj 120", "msg kupa", "message "].map(function (query) { return hashTypedKind(query, types); })
		};');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('message', 'violet', 'Message'), array('task', 'violet', 'Task')), $answer['first'], 'Message first, in violet');
	pg_assert_same(-1, $answer['note'], 'not in a box without a channel');
	pg_assert_same(-1, $answer['noRefs'], 'not in a box without message tags');
	pg_assert_same(array('type' => 'message', 'search' => '120'), $answer['typed'][0], 'mesaj and a space');
	pg_assert_same(array('type' => 'message', 'search' => 'kupa'), $answer['typed'][1], 'msg');
	pg_assert_same(array('type' => 'message', 'search' => ''), $answer['typed'][2], 'message');
}

// A found message as a row: the first words, "Poll: " and a poll's question,
// a file's name on its tile; the number and the sender in the detail, the
// time at the end; the tag it puts into the text, and the sender's face.
function test_workspace_hash_list_message_row()
{
	$answer = workspace_hash_list_test_node('
		var rows = [
			hashMessageRow({ id: 120, channel_id: 7, text: "New address", sender: "Ayşe Demir", time: "Yesterday 05:30" }, "12", false),
			hashMessageRow({ id: 1208, channel_id: 7, text: "Send at this price?", sender: "admin", time: "10:40", poll: true }, "", false),
			hashMessageRow({ id: 1207, channel_id: 7, text: "prices.pdf", sender: "admin", time: "10:21", timestamp: Math.floor(new Date(2026, 11, 9, 10, 21).getTime() / 1000), file_kind: "pdf" }, "", true, new Date(2026, 11, 9, 15, 0))
		];
		return rows.map(function (row) {
			return [row.label, row.detail, row.detailKind, row.end, row.token, row.shown, row.recordType, row.icon, row.face ? row.face.name : null, row.message.channel_id];
		});');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('New address', '#120 · Ayşe Demir', '', 'Yesterday 05:30', '<#message:120>', 'Message #120', 'message', '', 'Ayşe Demir', 7), $answer[0], 'a message with its sender\'s face');
	pg_assert_same(array('Poll: Send at this price?', '#1208 · admin', '', '10:40', '<#message:1208>', 'Message #1208', 'message', 'bi-bar-chart-line', null, 7), $answer[1], 'a poll on its tile');
	pg_assert_same(array('prices.pdf', '#1207 · admin', 'Message', '10:21', '<#message:1207>', 'Message #1207', 'message', 'bi-file-earmark', null, 7), $answer[2], 'a file on its tile; a recent pick names the kind');
}

// A recent pick's time is said again from its moment whenever the list is
// drawn: the label the search gave ("10:21" today) would read as today
// on any later day. A pick kept with no moment shows none.
function test_workspace_hash_list_recent_message_time()
{
	$answer = workspace_hash_list_test_node('
		var zone = "Europe/Istanbul";
		// Moments given in UTC; Istanbul is three hours ahead.
		var at = function (y, m, d, h, i) { return Math.floor(Date.UTC(y, m, d, h - 3, i) / 1000); };
		var now = new Date(at(2026, 11, 9, 15, 0) * 1000);
		var kept = { id: 9, channel_id: 7, text: "hi", sender: "admin", time: "14:05", timestamp: at(2026, 11, 9, 14, 5) };
		return {
			today: hashMessageWhen(at(2026, 11, 9, 14, 5), now, zone),
			yesterday: hashMessageWhen(at(2026, 11, 8, 9, 30), now, zone),
			year: hashMessageWhen(at(2026, 11, 1, 8, 0), now, zone),
			older: hashMessageWhen(at(2025, 2, 4, 8, 0), now, zone),
			none: hashMessageWhen(0, now, zone),
			// 01:30 in Istanbul is still the day before in UTC.
			night: hashMessageWhen(at(2026, 11, 9, 1, 30), now, zone),
			unknown: hashMessageWhen(at(2026, 11, 9, 14, 5), now, "No/Such_Zone") !== "",
			later: hashMessageWhen(kept.timestamp, new Date(at(2026, 11, 12, 9, 0) * 1000), zone),
			kept: hashMessageRow(kept, "", true, now).message.timestamp === kept.timestamp,
			old: hashMessageRow({ id: 9, text: "hi", time: "14:05" }, "", true, now).end,
			found: hashMessageRow(kept, "", false, new Date(2026, 11, 12, 9, 0)).end
		};');

	if ($answer === null) {
		return;
	}

	pg_assert_same('14:05', $answer['today'], 'today: the time');
	pg_assert_same('Yesterday 09:30', $answer['yesterday'], 'yesterday');
	pg_assert_same('01.12 08:00', $answer['year'], 'this year: the day and the time');
	pg_assert_same('04.03.2025', $answer['older'], 'an earlier year: the date');
	pg_assert_same('', $answer['none'], 'no moment, no time');
	pg_assert_same('01:30', $answer['night'], 'the day is the site zone\'s, not UTC\'s');
	pg_assert_true($answer['unknown'], 'an unknown zone falls back to the browser\'s');
	pg_assert_same('09.12 14:05', $answer['later'], 'a pick of today shown three days later says its day');
	pg_assert_true($answer['kept'], 'the row keeps the moment for Recent');
	pg_assert_same('', $answer['old'], 'a pick kept before the moment was: no time rather than a wrong one');
	pg_assert_same('14:05', $answer['found'], 'a found row keeps the time the search gave');
}

// The same times in the site's date order and clock, which the page gives its
// date picker (get_date_picker_format()), as ws_time_label() says them.
function test_workspace_hash_list_recent_message_time_site_format()
{
	$answer = workspace_hash_list_test_node('
		var zone = "Europe/Istanbul";
		var at = function (y, m, d, h, i) { return Math.floor(Date.UTC(y, m, d, h - 3, i) / 1000); };
		var now = new Date(at(2026, 11, 29, 15, 0) * 1000);
		var say = function (options) {
			globalThis.datetimepicker_options = options;

			return [at(2026, 11, 29, 14, 5), at(2026, 11, 28, 9, 30), at(2026, 11, 24, 0, 5), at(2026, 11, 24, 12, 0), at(2025, 11, 24, 8, 0)].map(function (moment) {
				return hashMessageWhen(moment, now, zone);
			});
		};
		return {
			month: say({ dateFormat: "m/d/yy", timeFormat: "h:mm TT" }),
			day: say({ dateFormat: "d/m/yy", timeFormat: "HH:mm" }),
			mixed: say({ dateFormat: "m/d/yy", timeFormat: "HH:mm" }),
			none: say(undefined)
		};');

	if ($answer === null) {
		return;
	}

	$day_first = array('14:05', 'Yesterday 09:30', '24.12 00:05', '24.12 12:00', '24.12.2025');
	pg_assert_same(array('2:05 PM', 'Yesterday 9:30 AM', '12/24 12:05 AM', '12/24 12:00 PM', '12/24/2025'), $answer['month'], 'month first, 12 hours');
	pg_assert_same($day_first, $answer['day'], 'day first, 24 hours');
	pg_assert_same(array('14:05', 'Yesterday 09:30', '12/24 00:05', '12/24 12:00', '12/24/2025'), $answer['mixed'], 'each setting on its own');
	pg_assert_same($day_first, $answer['none'], 'a page without the picker');
}

// Recent keeps a message pick while another record is tagged: the kept
// list is narrowed to the kinds a box offers only when it is drawn, so a
// pick in a box without the Message kind no longer wipes the messages.
function test_workspace_hash_list_recent_keeps_messages()
{
	$answer = workspace_hash_list_test_node('
		var list = [
			{ token: "<#order:1>", type: "order", label: "Order #1" },
			{ token: "<#message:5>", type: "message", label: "hi", message: { id: 5 } },
			{ token: "<#message:6>", type: "message", label: "no row" },
			{ token: "<#gone:2>", type: "gone", label: "A kind no longer offered" },
			null,
			{ token: "<#product:3>", type: "product" }
		];
		var tokens = function (items) { return items.map(function (item) { return item.token; }); };
		return {
			note: tokens(hashRecentKept(list, BOOT.ref_types)),
			channel: tokens(hashRecentKept(list, Object.assign({ message: {} }, BOOT.ref_types))),
			stored: tokens(hashRecentAdd(hashRecentKept(list, Object.assign({ message: {} }, BOOT.ref_types)), { token: "<#task:4>" }, 6))
		};');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#order:1>'), $answer['note'], 'a box without the Message kind draws the records only');
	pg_assert_same(array('<#order:1>', '<#message:5>'), $answer['channel'], 'a message box draws the message too');
	pg_assert_same(array('<#task:4>', '<#order:1>', '<#message:5>'), $answer['stored'], 'a new pick keeps the message');

	$remember = workspace_hash_list_test_function('hashRemember');

	pg_assert_true(strpos($remember, 'hashRecentKept(hashRecentRead(), Object.assign({ message: {} }, BOOT.ref_types || {}))') !== false, 'a pick is stored over every kept message');
}

// The wiring of the Message kind: it asks its own search with the box's
// channel, Shift+Enter and the row's arrow go to the message and write
// nothing, and the key line names Shift+Enter.
function test_workspace_hash_list_message_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "api('ws_message_ref_search', { q: search, channel_id: self.channel.id })") !== false, 'the Message kind asks its own search');
	pg_assert_true(strpos($source, "if ((event.key === 'Enter') && event.shiftKey && chosen.message) {") !== false, 'Shift+Enter goes to the message');
	pg_assert_true(strpos($source, "keys.push([['Shift', 'Enter'], t('mr_key_go')]);") !== false, 'the key line names it');
	pg_assert_true(strpos($source, "messageLinkFollow(messageLinkGo(href, CFG.urls.workspace") !== false, 'the open channel jumps, another opens');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true(strpos($css, '.ws-hash .ws-picker-item.active .ws-hash-go') !== false, 'the go button on the current row');
}
