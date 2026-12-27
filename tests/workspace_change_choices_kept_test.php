<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A choice set on a change card (change_choices.php) stays set when the card
 * is drawn again: keepChoices() of pg_assistant_cards.js, run in Node over
 * stand-ins of the page, and the places that draw the server's choices.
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

function workspace_change_choices_kept_source($file)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file));
}

// What each case's switches and sentences are. Null without node.
function workspace_change_choices_kept_run()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$cards = workspace_change_choices_kept_source('pg_assistant_cards.js');
	$from = strpos($cards, "    var keptChoices = {};\n");
	$to = strpos($cards, "    // End of the kept choices.");

	$js = ((($from === false) || ($to === false)) ? "function keepChoices() {}\n" : substr($cards, $from, $to - $from)) . <<<'JS'

var page = [];
global.document = {querySelectorAll: function () { return page; }};
// One choice as the server draws it: off, its own handler wording the line.
function draw(id, words, tick) {
    var about = {"data-off": words + " off", "data-on": words + " on"};
    var said = {textContent: about["data-off"], getAttribute: function (name) { return about[name]; }};
    var heard = [];
    var box = {
        checked: false,
        required: !!tick,
        said: said,
        getAttribute: function (name) { return (name === "aria-describedby") ? "ws_choice_" + id + "_said" : "tell"; },
        closest: function () { return {firstElementChild: said}; },
        addEventListener: function (name, call) { heard.push(call); },
        onchange: function () { said.textContent = said.getAttribute(box.checked ? "data-on" : "data-off"); },
        press: function (on) { box.checked = on; box.onchange(); heard.forEach(function (call) { call(); }); }
    };
    page.push(box);
    keepChoices({querySelectorAll: function () { return [box]; }});
    return box;
}
function is(box) { return (box.checked ? "set" : "not") + ", " + box.said.textContent; }
function gone() { page = []; }
var out = {}, box, other;

box = draw("1_tell", "two");
out.fresh = is(box);
box.press(true);
gone();
out.again = is(draw("1_tell", "two"));
out.another = is(draw("2_tell", "two"));
gone();
out.reworded = is(draw("1_tell", "three"));
page[0].press(false);
gone();
out.taken = is(draw("1_tell", "three"));

gone();
box = draw("3_sure", "two go", true);
box.press(true);
gone();
out.tick = is(draw("3_sure", "two go", true));
gone();
out.tick_reworded = is(draw("3_sure", "three go", true));

gone();
box = draw("4_tell", "two");
other = draw("4_tell", "two");
other.press(true);
out.beside = is(box);
box.press(false);
out.beside_off = is(other);
console.log(JSON.stringify(out));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgcho');
	file_put_contents($file, $js);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	@unlink($file);

	return $out;
}

function test_workspace_change_choices_kept_over_a_redraw()
{
	$out = workspace_change_choices_kept_run();

	if ($out === null) {
		return;
	}

	$is = json_decode($out, true);
	pg_assert_true(is_array($is), 'the script runs: ' . $out);
	pg_assert_same('not, two off', $is['fresh'], 'a card drawn for the first time starts off');
	pg_assert_same('set, two on', $is['again'], 'drawn again, what was set stays, and its sentence says so');
	pg_assert_same('not, two off', $is['another'], 'the card of another change is not set');
	pg_assert_same('set, three on', $is['reworded'], 'a switch stays set beside a sentence with a new count');
	pg_assert_same('not, three off', $is['taken'], 'switched off again, it stays off');
	pg_assert_same('set, two go on', $is['tick'], 'a tick a step needs stays beside the same sentence');
	pg_assert_same('not, three go off', $is['tick_reworded'], 'beside other words the tick is asked again');
	pg_assert_same('set, two on', $is['beside'], 'the same change on a second card follows');
	pg_assert_same('not, two off', $is['beside_off'], 'both ways');
}

// Every place that puts the server's choices into the page hands them over.
function test_workspace_change_choices_kept_in_every_place()
{
	$cards = workspace_change_choices_kept_source('pg_assistant_cards.js');
	pg_assert_contains("choices.innerHTML = data.choices_html;\n            keepChoices(choices);", $cards, 'the talk');
	pg_assert_contains('choices: keepChoices', $cards, 'offered to the Workspace');
	pg_assert_contains("setHtml(choices, change.choices_html);\n\n                    // Set before this drawing, it is set again.\n                    if (window.pgAssistantCards) {\n                        window.pgAssistantCards.choices(choices);", workspace_change_choices_kept_source('workspace.js'), 'a channel and a task');

	$job = workspace_change_choices_kept_source('workspace_assist.js');
	pg_assert_contains("wrap.innerHTML = card.html || '';\n        keepChoices(wrap);", $job, 'the card of a job');
	pg_assert_contains("body.innerHTML = answer.body || '';\n        keepChoices(body);", $job, 'its Compare drawer');
}
