<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the writer of the assistant's fill (assets/js/pg_assistant_fill.js)
 * beside a person who works on the same form: on the small page of
 * helpers/assistant_fill_page.js, the assistant's answer made up.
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

// Runs $script with P the page, in an async function; answers what it
// returns, null without Node.
function assistant_screen_fill_hand_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not available');

		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pghand');
	file_put_contents($file, 'const P = require(' . json_encode(__DIR__ . '/helpers/assistant_fill_page.js') . ');'
		. '(async () => {' . $script . '})().then((got) => { console.log(JSON.stringify(got)); process.exit(0); }, (error) => { console.log(error.stack); process.exit(1); });');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets') . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode((string) end($out), true);
}

// What the person types while the values are written stays, is no part of
// the fill and is not taken back by its Undo; so does the place they are in.
function test_assistant_screen_fill_hand_typed_meanwhile()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old"), b = P.field("b", "b0"), c = P.field("c", "c0"), chat = P.cards.appendChild(P.node("textarea", {id: "chat"}));
		chat.focus();
		const item = P.fill(P.look(), [["a", "AI"], ["b", "B"]]);
		await P.wait(150);
		const wrote = a.value;
		P.type(a, "mine");
		P.type(c, "typed");
		const card = await P.done(item), now = [a.value, b.value, c.value], place = document.activeElement.name;
		await P.undo(item);
		return {wrote: wrote, card: card, now: now, place: place, back: [a.value, b.value, c.value]};');

	if ($got === null) {
		return;
	}

	pg_assert_same('AI', $got['wrote']);
	pg_assert_same(array('mine', 'B', 'typed'), $got['now']);
	pg_assert_same('FILLED 1b: b0 → BLEFT 1a: touchedUNSAVED · Undo', $got['card']);
	pg_assert_same('c', $got['place'], 'the field the person went to');
	pg_assert_same(array('mine', 'b0', 'typed'), $got['back']);
}

// Typed while Undo puts the values back.
function test_assistant_screen_fill_hand_typed_in_undo()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old"), b = P.field("b", "b0");
		const item = P.fill(P.look(), [["a", "AI"], ["b", "B"]]);
		await P.done(item);
		const undone = P.undo(item);
		await P.wait(150);
		const back = a.value;
		P.type(a, "mine");
		return {back: back, card: await undone, now: [a.value, b.value]};');

	if ($got === null) {
		return;
	}

	pg_assert_same('old', $got['back']);
	pg_assert_same(array('mine', 'b0'), $got['now']);
	pg_assert_true(strpos($got['card'], 'KEPT a') !== false, $got['card']);
}

// A box the fill itself presses is not the person's, though a browser calls
// its change trusted.
function test_assistant_screen_fill_hand_box_pressed_by_the_fill()
{
	$got = assistant_screen_fill_hand_test_node('
		const box = P.field("box", "1", {type: "checkbox"});
		let times = 0;
		box.addEventListener("change", () => { if (++times === 1) { P.wait(100).then(() => { box.checked = false; }); } });
		const item = P.fill(P.look(), [["box", "on"]]);
		const card = await P.done(item);
		return {card: card, on: box.checked};');

	if ($got === null) {
		return;
	}

	pg_assert_true($got['on'], 'written once more: ' . $got['card']);
}

// A contact put into a mailing group: the group's own switch for its e-mails
// goes off with it and stands on again after Undo. Who was in the group keeps
// their answer, and a person's own tick brings the switch as it was drawn.
function test_assistant_screen_fill_hand_mailing_group()
{
	$got = assistant_screen_fill_hand_test_node('
		const group = (id, inside) => {
			const box = P.node("input", {type: "checkbox", name: "contact_group_" + id, value: "1", checked: inside});
			const mail = P.node("input", {type: "checkbox", name: "contact_group_opt_in_" + id, value: "1", checked: true});
			const row = P.node("div", Object.assign({"data-pg-contact-group-opt-in": ""}, inside ? {} : {"data-gone": ""}), [mail]);
			const cell = P.form.appendChild(P.node("div", {"data-pg-contact-group": ""}, [box, row]));
			box.defaultChecked = inside;
			cell.addEventListener("change", () => { if (box.checked) { delete row.attributes["data-gone"]; } else { row.attributes["data-gone"] = ""; } });
			return {box: box, mail: mail, say: () => [box.checked, mail.checked]};
		};
		const added = group(7, false), own = group(8, true), byHand = group(9, false);
		const item = P.fill(P.look(), [["contact_group_7", "on"], ["contact_group_8", "on"]]);
		await P.done(item);
		const out = {filled: [added.say(), own.say()]};
		byHand.box.click();
		out.hand = byHand.say();
		await P.undo(item);
		out.undone = [added.say(), own.say(), byHand.say()];
		added.box.click();
		out.later = added.say();
		const again = P.fill(P.look(), [["contact_group_8", "off"]]);
		await P.done(again);
		await P.done(P.fill(P.look(), [["contact_group_8", "on"]]));
		out.back = own.say();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(true, false), array(true, true)), $got['filled'], 'off with the group, and kept for who was in it');
	pg_assert_same(array(true, true), $got['hand'], 'the person\'s own tick');
	pg_assert_same(array(array(false, true), array(true, true), array(true, true)), $got['undone']);
	pg_assert_same(array(true, true), $got['later'], 'added by hand after the Undo');
	pg_assert_same(array(true, true), $got['back'], 'taken out and put back by fills');
}

// A value given on an earlier look is not written over what the person
// changed before the later one.
function test_assistant_screen_fill_hand_changed_between_two_looks()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old"), b = P.field("b", "b0");
		const first = P.look();
		a.value = "mine";
		const card = await P.done(P.fill(P.look(), [["a", "AI", first.look], ["b", "B"]]));
		return {card: card, now: [a.value, b.value]};');

	$look = array('look' => 'abcdef12-1', 'screen' => 'edit_contact.php', 'title' => 'T', 'fields' => array('a' => array('label' => 'a', 'type' => 'text'), 'b' => array('label' => 'b', 'type' => 'text')));
	$fill = ws_ai_fill_merge(null, $look, array('a' => 'AI'));
	$fill = ws_ai_fill_merge($fill, array('look' => 'abcdef12-2') + $look, array('b' => 'B'));
	pg_assert_same('abcdef12-2', $fill['look']);
	pg_assert_same(array('abcdef12-1', 'abcdef12-2'), array_column($fill['fields'], 'look'), 'each value with the look it was given on');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('mine', 'B'), $got['now']);
	pg_assert_same('FILLED 1b: b0 → BLEFT 1a: touchedUNSAVED · Undo', $got['card']);
}

// Rows of one field name: a value reaches the row it was meant for when a
// row before it was taken away or added, also by Undo; a row that is gone
// takes no other one's place.
function test_assistant_screen_fill_hand_rows_moved()
{
	$got = assistant_screen_fill_hand_test_node('
		const rows = [1, 2, 3].map((n) => P.field("qty[]", String(n)));
		const held = () => rows.map((row) => row.value).join(" ");
		const look = P.look();
		rows[0].remove();
		const item = P.fill(look, [["qty[]", "10"], ["qty[]~2", "20"]]);
		const out = {keys: look.fields.map((one) => one.key), card: await P.done(item), now: held()};
		P.form.insertBefore(P.node("input", {name: "qty[]", value: "0"}), rows[1]);
		await P.undo(item);
		out.back = held();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('qty[]', 'qty[]~2', 'qty[]~3'), $got['keys']);
	pg_assert_same('1 20 3', $got['now']);
	pg_assert_same('FILLED 1qty[] (Row 2): 2 → 20LEFT 1qty[] (Row 1): goneUNSAVED · Undo', $got['card']);
	pg_assert_same('1 2 3', $got['back']);
}

// Rows a script drew again whole are the same rows by their place.
function test_assistant_screen_fill_hand_rows_drawn_again()
{
	$got = assistant_screen_fill_hand_test_node('
		let rows = [1, 2].map((n) => P.field("qty[]", String(n)));
		const look = P.look();
		rows.forEach((row) => row.remove());
		rows = [1, 2].map((n) => P.field("qty[]", String(n)));
		await P.done(P.fill(look, [["qty[]~2", "20"]]));
		return rows.map((row) => row.value).join(" ");');

	if ($got !== null) {
		pg_assert_same('1 20', $got);
	}
}

// Undo puts back a field that is on a part of the screen the person has
// left since, a tab for one.
function test_assistant_screen_fill_hand_undo_off_the_screen()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old"), b = P.field("b", "b0"), gone = P.field("gone", "g0");
		const item = P.fill(P.look(), [["a", "AI"], ["b", "B"], ["gone", "G"]]);
		await P.done(item);
		a.setAttribute("data-gone", "");
		gone.remove();
		return {card: await P.undo(item), now: [a.value, b.value]};');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('old', 'b0'), $got['now']);
	pg_assert_true(substr($got['card'], -strlen('STUCK gone')) === 'STUCK gone', 'only what is no longer on the page: ' . $got['card']);
}

// Undo works however many lines were sent since; one that can put nothing
// back (another record is in the form) says so and still names what was
// filled.
function test_assistant_screen_fill_hand_undo_later()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old");
		let item = P.fill(P.look(), [["a", "AI"]]);
		await P.done(item);
		for (let n = 0; n < 15; n++) { P.look(); }
		const out = {card: await P.undo(item), now: a.value};
		item = P.fill(P.look(), [["a", "AI"]]);
		await P.done(item);
		P.form.childNodes[0].value = "6";
		out.other = await P.undo(item);
		out.still = a.value;
		out.said = item.said.map((one) => one.state);
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same('old', $got['now']);
	pg_assert_same('FILLED 1a: old → AIUNDONE', $got['card']);
	pg_assert_same('AI', $got['still']);
	pg_assert_same('FILLED 1a: old → AIUNSAVED · UndoSTUCK a', $got['other']);
	pg_assert_same(array('done', 'done'), $got['said']);
}

// Two lines sent one after another: the second answer changes what the first
// one wrote, which is no change of the person's; theirs still is, and Undo
// is followed too.
function test_assistant_screen_fill_hand_two_answers()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "1"), b = P.field("b", "b0"), c = P.field("c", "c0");
		const one = P.look(), two = P.look(), three = P.look();
		const first = P.fill(one, [["a", "10"], ["b", "B"], ["c", "C"]]);
		await P.done(first);
		b.value = "mine";
		const second = P.fill(two, [["a", "12"], ["b", "BB"]]);
		const out = {second: await P.done(second), now: [a.value, b.value]};
		await P.undo(second);
		await P.undo(first);
		out.back = [a.value, c.value];
		out.third = await P.done(P.fill(three, [["c", "CC"]]));
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('12', 'mine'), $got['now']);
	pg_assert_same('FILLED 1a: 10 → 12LEFT 1b: touchedUNSAVED · Undo', $got['second']);
	pg_assert_same(array('1', 'c0'), $got['back']);
	pg_assert_same('FILLED 1c: c0 → CCUNSAVED · Undo', $got['third']);
}

// A box with a number mask makes another number of what it does not take
// (12,5 becomes 125, 150 the most of 100): such a value is not filled.
function test_assistant_screen_fill_hand_number_masks()
{
	$got = assistant_screen_fill_hand_test_node('
		const boxes = {};
		// As the mask library does: only what the box takes stays.
		const box = (name, alias, most) => {
			const node = boxes[name] = P.field(name, "7", {"data-inputmask-alias": alias});
			node.inputmask = {};
			node.mask = (text) => {
				let said = text.replace(/[^\d.\-]/g, "");
				if (said === "") { return ""; }
				if (alias === "integer") { said = String(Math.round(parseFloat(said))); }
				return String(Math.min(parseFloat(said), most || 1e9));
			};
			return node;
		};
		const given = {comma: "12,5", dot: "12.5", part: "12.5", most: "150", group: "1,250", words: "many", empty: ""};
		["comma", "dot"].forEach((name) => box(name, "decimal"));
		["part", "group", "words", "empty"].forEach((name) => box(name, "integer"));
		box("most", "decimal", 100);
		const mail = P.field("mail", "", {"data-inputmask-alias": "email"});
		mail.inputmask = {};
		given.mail = "a@example.com";
		const card = await P.done(P.fill(P.look(), Object.keys(given).map((key) => [key, given[key]])));
		return {card: card, now: Object.keys(boxes).map((name) => name + "=" + boxes[name].value).join(" "), mail: mail.value};');

	if ($got === null) {
		return;
	}

	pg_assert_same('comma=7 dot=12.5 part=7 group=1250 words=7 empty= most=7', $got['now']);
	pg_assert_same('a@example.com', $got['mail']);
	pg_assert_true(strpos($got['card'], 'LEFT 4comma: valuepart: valuemost: valuewords: value') !== false, $got['card']);
}

// What a field's script may not start is held back by two at once (a fill,
// and the screen that follows its record): let go in any order the page
// sends and opens again, and stays held until the last lets go.
function test_assistant_screen_fill_hand_held_by_two()
{
	$got = assistant_screen_fill_hand_test_node('
		const form = new window.HTMLFormElement(), works = () => [form.submit(), form.requestSubmit(), window.open()].join(" ");
		const still = window.pgAssistantFill.still, out = {};
		const one = still(), two = still();
		out.held = works();
		one(); one();
		out.half = works();
		two();
		out.free = works();
		const three = still(), four = still();
		four(); three();
		out.other = works();
		const five = still(), six = still();
		P.press(P.form);
		out.press = works();
		const seven = still();
		five(); six();
		out.later = works();
		seven();
		out.last = works();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same('  ', $got['held']);
	pg_assert_same('  ', $got['half']);
	pg_assert_same('sent sent opened', $got['free']);
	pg_assert_same('sent sent opened', $got['other']);
	pg_assert_same('sent sent opened', $got['press'], 'at the first press of the person');
	pg_assert_same('  ', $got['later'], 'let go by the press already');
	pg_assert_same('sent sent opened', $got['last']);
}

// A colour and a slider cannot be empty: cleared they keep what they hold and
// are named as not filled; a field that can be empty is cleared.
function test_assistant_screen_fill_hand_cleared()
{
	$got = assistant_screen_fill_hand_test_node('
		const list = [P.field("shade", "#ff0000", {type: "color"}), P.field("level", "10", {type: "range"}), P.field("count", "4", {type: "number"}), P.field("note", "old"), P.field("other", "#ff0000", {type: "color"})];
		const card = await P.done(P.fill(P.look(), [["shade", ""], ["level", ""], ["count", ""], ["note", ""], ["other", "#00ff00"]]));
		return {card: card, now: list.map((one) => one.value)};');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('#ff0000', '10', '', '', '#00ff00'), $got['now']);
	pg_assert_true(strpos($got['card'], 'LEFT 2shade: valuelevel: value') !== false, $got['card']);
}

// A radio group is one field with all its choices, also when another form of
// the page has a group of the same name.
function test_assistant_screen_fill_hand_radio_groups_of_one_name()
{
	$got = assistant_screen_fill_hand_test_node('
		const radio = (value, on) => P.node("input", Object.assign({type: "radio", name: "r", value: value, "aria-label": "Choice " + value}, on ? {checked: "checked"} : {}));
		const group = () => [radio("A", true), radio("B"), radio("C")];
		const forms = [1, 2, 3].map((n) => { const list = group(); P.form.parentNode.appendChild(P.node("form", {method: "post", id: "f" + n}, list)); return list; });
		const look = P.look(), on = () => forms.map((list) => list.filter((one) => one.checked).map((one) => one.value).join("")).join(" ");
		forms.forEach((list) => list.forEach((one) => one.addEventListener("click", () => list.forEach((each) => { each.checked = each === one; }))));
		const item = P.fill(look, [["r~2", "B"], ["r~3", "C"]]);
		const out = {fields: look.fields.map((one) => [one.key, one.choices.map((choice) => choice[0]).join("")]), card: await P.done(item), now: on()};
		await P.undo(item);
		out.back = on();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('r', 'ABC'), array('r~2', 'ABC'), array('r~3', 'ABC')), $got['fields']);
	pg_assert_same('A B C', $got['now'], $got['card']);
	pg_assert_same('A A A', $got['back']);
}

// A tab that does not hold the form says what the tab that wrote it
// reported, once it has read the line again; the writing tab keeps its own
// card with its Undo.
function test_assistant_screen_fill_hand_second_tab()
{
	$got = assistant_screen_fill_hand_test_node('
		const a = P.field("a", "old"), text = (node) => node.textContent.replace(/\u00A0/g, " ");
		const item = P.fill(P.look(), [["a", "AI"]]);
		await P.done(item);
		const reported = (item, state) => Object.assign({}, item, {fill: Object.assign({}, item.fill, {fields: [], result: Object.assign({}, item.said[0], {state: state})})});
		const draw = (item) => text(window.pgAssistantFill.under(item, P.cards, () => {}));
		const own = draw(reported(item, "done"));
		const there = {id: "there", said: item.said, fill: Object.assign({}, item.fill, {look: "abcdef12-1"})};
		return {own: own, before: draw(there), after: draw(reported(there, "done")), undone: draw(reported(there, "undone")), value: a.value};');

	if ($got === null) {
		return;
	}

	pg_assert_same('FILLED 1a: old → AIUNSAVED · Undo', $got['own']);
	pg_assert_same('AWAY', $got['before']);
	pg_assert_same('a: old → AIUNSAVED', $got['after']);
	pg_assert_same('a: old → AIUNDONE', $got['undone']);
	pg_assert_same('AI', $got['value']);
}

// The talk reads the answers of a fill again that has no report yet, or
// that another tab told of; the tab that wrote it tells the others.
function test_assistant_screen_fill_hand_talk_reads_again()
{
	$talk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$start = strpos($talk, '    function fillsToRead(');
	pg_assert_true($start !== false);
	$code = substr($talk, $start, strpos($talk, "\n    }\n", $start) - $start + 7);
	$got = assistant_screen_fill_hand_test_node($code . '
		const lines = [{id: 1}, {id: 2, fill: {result: null}}, {id: 3, fill: {result: {}}}, {id: 4, fill: {result: {}}}, {id: 5, fill: {result: null}}];
		return [fillsToRead(lines, {}, 20), fillsToRead(lines, {4: 1}, 20), fillsToRead(lines, {4: 1}, 2)];');

	if ($got !== null) {
		pg_assert_same(array(array(2, 5), array(2, 4, 5), array(4, 5)), $got);
	}

	pg_assert_contains('tabs.postMessage({filled: assistant.key, id: id});', $talk);
	pg_assert_contains('(event.data.filled === assistant.key)', $talk);
	pg_assert_contains('pgAssistantTalk.send(sent).done(told)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js'));
}

// The labels of a look made on $html, a script that puts nodes in P.form.
// box(label, more) is a field, row(cells) a table's row; a cell is text or a
// list of nodes.
function assistant_screen_fill_hand_test_labels($html)
{
	return assistant_screen_fill_hand_test_node('
		const box = (label, more) => P.node("input", Object.assign({type: "text", name: "f[]", "aria-label": label}, more));
		const cell = (tag, one) => P.node(tag, {}, Array.isArray(one) ? one : [one]);
		const row = (...cells) => P.node("tr", {}, cells.map((one) => cell("td", one)));
		const table = (...rows) => P.node("table", {}, [P.node("tbody", {}, rows)]);
		const part = (tag, ...nodes) => P.node(tag, {class: "part"}, nodes);
		const add = (...nodes) => nodes.forEach((node) => P.form.appendChild(node));
		' . $html . '
		return P.look().fields.map(P.label);');
}

// Fields of one label are called with the row or part they stand in, by
// what the screen shows; a label that stands once stays bare.
function test_assistant_screen_fill_hand_rows_called()
{
	$cases = array(
		'the first cell of plain words' => array('add(box("Note"), table(row("Blue shirt", [box("Qty")]), row("Red shirt", [box("Qty")])));', array('Note', 'Qty (Blue shirt)', 'Qty (Red shirt)')),
		'the row header' => array('add(table(...["S", "M"].map((size) => P.node("tr", {}, [cell("td", "Shirt"), cell("th", size), cell("td", [box("Qty")])]))));', array('Qty (S)', 'Qty (M)')),
		'its own number' => array('add(table(row("7", [box("Qty")]), row("9.", [box("Qty")])));', array('Qty (Row 7)', 'Qty (Row 9)')),
		'no words: its place, a typed name is none' => array('add(table(row([box("Item", {value: "Tea"})], [box("Qty")]), row([box("Item", {value: "Coffee"})], [box("Qty")])));', array('Item (Row 1)', 'Qty (Row 1)', 'Item (Row 2)', 'Qty (Row 2)')),
		'a price is no name' => array('add(table(row("12,50 TL", [box("Qty")]), row("$9", [box("Qty")])));', array('Qty (Row 1)', 'Qty (Row 2)')),
		'one name twice' => array('add(table(row("Shirt", [box("Qty")]), row("Shirt", [box("Qty")])));', array('Qty (Row 1)', 'Qty (Row 2)')),
		'one name twice beside another' => array('add(table(row("Hat", [box("Qty")]), row("Shirt", [box("Qty")]), row("Shirt", [box("Qty")])));', array('Qty (Hat)', 'Qty (Row 2)', 'Qty (Row 3)')),
		'a shut row keeps its number' => array('add(table(row([box("Qty")]), row([box("Qty", {readonly: "1"})]), row([box("Qty")])).childNodes[0]); P.form.querySelectorAll("[readonly]")[0].readOnly = true;', array('Qty (Row 1)', 'Qty (Row 3)')),
		'the row label is the field\'s own' => array('add(table(row("Name", [box("Name")]), row("Name", [box("Name")])));', array('Name (Row 1)', 'Name (Row 2)')),
		'a legend and a heading' => array('add(part("fieldset", P.node("legend", {}, ["Billing"]), box("City")), part("fieldset", P.node("legend", {}, ["Shipping"]), box("City")));', array('City (Billing)', 'City (Shipping)')),
		'a heading before the part' => array('add(P.node("h2", {}, ["Billing"]), part("div", box("City")), P.node("h2", {}, ["Shipping"]), part("div", box("City")));', array('City (Billing)', 'City (Shipping)')),
		'parts in parts' => array('add(part("fieldset", P.node("legend", {}, ["Summer"]), table(row([box("Qty")]), row([box("Qty")]))), part("fieldset", P.node("legend", {}, ["Winter"]), table(row([box("Qty")]), row([box("Qty")]))));', array('Qty (Summer, Row 1)', 'Qty (Summer, Row 2)', 'Qty (Winter, Row 1)', 'Qty (Winter, Row 2)')),
		'one of its own beside a table' => array('add(P.node("p", {}, [box("Name")]), table(row([box("Name")]), row([box("Name")])));', array('Name', 'Name (Row 1)', 'Name (Row 2)')),
		'a secret is not told' => array('add(table(...["Ada", "Eda"].map((name) => P.node("tr", {}, [P.node("td", {"data-pg-secret": "1"}, [name]), cell("td", [box("Qty")])]))));', array('Qty (Row 1)', 'Qty (Row 2)')),
	);

	foreach ($cases as $why => $case) {
		$got = assistant_screen_fill_hand_test_labels($case[0]);

		if ($got === null) {
			return;
		}

		pg_assert_same($case[1], $got, $why);
	}
}

// The card tells the rows apart: what was written, what was not and what
// followed.
function test_assistant_screen_fill_hand_rows_on_the_card()
{
	$got = assistant_screen_fill_hand_test_node('
		const box = (label, value, more) => P.node("input", Object.assign({type: "text", name: label + "[]", value: value, "aria-label": label}, more));
		const rows = ["1", "2", "3"].map((n) => [box("Qty", n), box("Total", n)]);
		P.form.appendChild(P.node("table", {}, rows.map((row) => P.node("tr", {}, row.map((one) => P.node("td", {}, [one]))))));
		rows[1][0].addEventListener("input", () => { rows[1][1].value = "20"; });
		const look = P.look();
		P.type(rows[2][0], "33");
		return P.done(P.fill(look, [["Qty[]~2", "5"], ["Qty[]~3", "6"]]));');

	if ($got !== null) {
		pg_assert_same('FILLED 1Qty (Row 2): 2 → 5ALSO Total (Row 2)LEFT 1Qty (Row 3): touchedUNSAVED · Undo', $got);
	}
}
