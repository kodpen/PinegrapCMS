<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's Assistant tab: the list's pure rules in
 * assets/js/designer_ai.js (window.PgDesignerAIList) that keep the reader's
 * place when the list is drawn again. Runs in Node; skipped where Node
 * cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PgDesignerAIList loaded as L; its `out`
// comes back decoded. Null when Node cannot run.
function designer_ai_tab_list_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js';
	pg_assert_true(is_file($file), 'designer_ai.js exists');

	if (!is_file($file)) {
		return null;
	}

	// No editor: the file stops at its guard, after the list's rules.
	$script = "var window = {}, document = {};\n"
		. file_get_contents($file) . "\n"
		. "var L = window.PgDesignerAIList, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgai');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Drawn again (a status call, an Apply): a reader at the end stays at the
// new end; one reading an older card stays where they were; a new request
// or a fresh list goes to the end.
function test_designer_ai_tab_list_keeps_the_reader()
{
	$res = designer_ai_tab_list_test_node('out = ['
		. ' L.scrollAfter({ top: 1073, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 1060, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 100, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 100, height: 1662, client: 589 }, 1700, true),'
		. ' L.scrollAfter(null, 1700, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(1700, 1700, 100, 1700, 1700), $res);
}

// Several requests wait: each is looked in on at its own pace, the one due
// first goes first, so an older Claude request never holds up a Pinegrap AI
// one, which moves only by these calls.
function test_designer_ai_tab_list_polls_every_waiting_request()
{
	$res = designer_ai_tab_list_test_node('var both = [{ id: 19, agent: "ai" }, { id: 18, agent: "claude" }];'
		. ' function pick(list, last, now, soon) { var n = L.pollNext(list, last, now, soon); return [n.req.id, n.delay]; }'
		. ' out = ['
		. '  pick(both, {}, 1000, false),'
		. '  pick(both, { 18: 1000, 19: 1000 }, 2000, false),'
		. '  pick(both, { 18: 1000, 19: 14000 }, 14000, false),'
		. '  pick(both, { 18: 900 }, 1000, true),'
		. '  pick([{ id: 18, agent: "claude" }], { 18: 1000 }, 2000, false),'
		. '  L.pollNext([], {}, 0, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(19, 1500), $res[0], 'Pinegrap AI first: its pace is the shorter');
	pg_assert_same(array(19, 500), $res[1], 'Pinegrap AI again before Claude is due');
	pg_assert_same(array(18, 0), $res[2], 'Claude once it is due, though Pinegrap AI keeps waiting');
	pg_assert_same(array(19, 400), $res[3], 'soon: the one not looked in on yet');
	pg_assert_same(array(18, 11000), $res[4], 'Claude alone at its own pace');
	pg_assert_same(null, $res[5], 'nothing waits');
}

// The writing box's assistant: the one chosen now if it is ready, else the
// one this browser saved, else the first ready, else none.
function test_designer_ai_tab_list_agent_kept()
{
	$res = designer_ai_tab_list_test_node('var both = [{ agent: "claude", ready: true }, { agent: "ai", ready: true }];'
		. ' out = ['
		. '  L.agent(both, "", "ai"),'
		. '  L.agent(both, "claude", "ai"),'
		. '  L.agent([{ agent: "claude", ready: true }, { agent: "ai", ready: false }], "", "ai"),'
		. '  L.agent([{ agent: "claude", ready: false }, { agent: "ai", ready: true }], "", ""),'
		. '  L.agent([{ agent: "claude", ready: false }], "", "claude")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('ai', 'claude', 'claude', 'ai', ''), $res);
}

// A status answer replaces its card in place; one whose card is no longer
// listed (the Studio went to another page meanwhile) adds nothing.
function test_designer_ai_tab_list_replace_in_place()
{
	$res = designer_ai_tab_list_test_node('var list = [{ id: 30, s: "a" }, { id: 20, s: "a" }];'
		. ' var one = L.replace(list, { id: 20, s: "b" });'
		. ' var other = L.replace(list, { id: 99, s: "b" });'
		. ' out = [one.map(function (r) { return r.id + r.s; }), other.map(function (r) { return r.id + r.s; }), list[1].s];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('30a', '20b'), $res[0], 'replaced in place');
	pg_assert_same(array('30a', '20a'), $res[1], 'another page\'s request is not added');
	pg_assert_same('a', $res[2], 'the list given is not changed');
}

// Apply all: every pending proposal of the set for the page on this canvas
// goes on the canvas, in the order they were made; the others are left to
// the site.
function test_designer_ai_tab_list_apply_all_here()
{
	$res = designer_ai_tab_list_test_node('var pages = [{ id: 52, page_id: 7, status: "pending" }, { id: 50, page_id: 7, status: "pending" },'
		. ' { id: 51, page_id: 8, status: "pending" }, { id: 53, page_id: 7, status: "applied" }];'
		. ' out = [L.here(pages, 7).map(function (p) { return p.id; }), L.here(pages, 9), L.here(null, 7)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(50, 52), $res[0], 'both pending of the open page, oldest first');
	pg_assert_same(array(), $res[1], 'none for another page');
	pg_assert_same(array(), $res[2], 'no answer');
}

// A card's buttons (Open the page, Apply, Dismiss; the set's head) wrap to
// a second line in a narrow column instead of running past the card.
function test_designer_ai_tab_list_card_buttons_wrap()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css');

	pg_assert_true((bool) preg_match('/^\.sd-ai-prop-btns\s*\{[^}]*flex-wrap:\s*wrap/m', $css), '.sd-ai-prop-btns wraps');
}

function test_designer_ai_tab_list_marks_of_lines_written_while_it_works()
{
	$got = designer_ai_tab_list_test_node('var lines = [{ id: 1, added: "waiting" }, { id: 2, added: "waiting" }, { id: 3 }];'
		. 'var first = L.marks(lines, [{ id: 1, mark: "taken" }, { id: 9, mark: "waiting" }]);'
		. 'var kept = lines.map(function (l) { return l.added || ""; });'
		. 'out = [first, kept, L.marks(lines, [{ id: 2, mark: "" }]), lines[1].added, L.marks(lines, undefined), L.marks(lines, [{ id: 3, mark: "" }])];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(false, array('taken', 'waiting', ''), true, '', false, false), $got, 'a mark follows the site; one that is lost says the line was asked on its own');
}

// A line taken into a request this tab does not carry on: one that closed as
// the line came, one asked in another window. The talk is read again, else
// the mark would wait for ever.
function test_designer_ai_tab_list_a_line_joined_to_a_request_not_carried_here()
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js'));
	$from = strpos($source, "\n    function ask(fields, fromBox) {");
	$to = strpos($source, "\n    }\n", (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'ask() stands in the file');

	$got = designer_ai_tab_list_test_node('var state, did; function bridge() { return { treeJSON: function () { return ""; } }; }'
		. ' var watch = null, el = {}; function drawSending() {} function draw() { did.push("draw"); } function poll() { did.push("poll"); } function load() { did.push("load"); }'
		. ' function componentAlone() { return 0; } function askShorts() { did.push("short"); } function problem() { return "?"; } function drawList() {} function t(k) { return k; }'
		. ' function post(name) { return { then: function (done) { done(answer); return { catch: function () {} }; } }; } function askOnce(fields, body) { return post("ask"); } var answer;'
		. ' function replace(req) { state.requests = L.replace(state.requests, req); } var listLines = L.lines;'
		. ' function waiting() { return state.requests.filter(function (r) { return r && r.waiting; }); }'
		. substr($source, (int) $from, (int) $to - (int) $from + 7)
		. ' function run(list, req) { did = []; state = { talk: { agent: "ai", floor: 0 }, requests: list, lines: [] }; answer = { request: req, floor: 0, added: 9 };'
		. ' ask({ prompt: "No, leave it" }, false); return [did, state.lines.map(function (l) { return l.added; })]; }'
		. ' out = [run([{ id: 5, waiting: true }], { id: 5, agent: "ai", waiting: true }), run([{ id: 5, waiting: true }], { id: 5, agent: "ai", waiting: false }),'
		. ' run([{ id: 4, waiting: false }], { id: 5, agent: "ai", waiting: true })];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('short', 'draw', 'poll'), array('waiting')), $got[0], 'carried here: the line has its mark');
	pg_assert_same(array(array('load'), array()), $got[1], 'closed as the line came: read again');
	pg_assert_same(array(array('load'), array()), $got[2], 'asked in another window: read again');
}

function test_designer_ai_tab_list_stop_stands_beside_send()
{
	$tab = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_contains("el.halt.hidden = !joins;", $tab, 'Stop has its own button while a line may still go');
	pg_assert_contains("return state.scope !== 'site';", $tab, 'words for the whole design go into no work');
	pg_assert_contains("if (req && !takesLines()) {", $tab, 'Send stays Send for the others');
	pg_assert_contains('if (resp.added) {', $tab, 'a line taken in draws no second request');
}

// The Studio's look at a running request says how it stands and carries
// nothing on; a call without it carries it on.
function test_designer_ai_tab_list_look_carries_nothing()
{
	$source = pg_test_function_source('pg_design_ai_status', 'includes/designer_ai.php');
	$run = function ($look) use ($source) {
		$names = array('pg_design_ai_request' => 'return array("id" => $a, "status" => "running", "agent" => "ai");',
			'pg_design_ai_is_design_request' => 'return true;', 'pg_design_ai_workspace' => 'return true;', 'pg_design_ai_in_steps' => 'return true;',
			'pg_design_ai_request_present' => 'return $a;', 'ws_ai_kick' => '$GLOBALS["tab_look_kicks"]++;', 'pg_design_ai_site_fault' => '', 'ws_claude_dispatch' => '');
		$space = 'tab_look_' . (int) $look;
		$code = 'namespace ' . $space . '; use Throwable; const WS_AI_BUDGET = 20; ';

		foreach ($names as $name => $body) {
			$code .= 'function ' . $name . '($a = null, $b = null) { ' . $body . ' } ';
		}

		$GLOBALS['tab_look_kicks'] = 0;
		eval($code . $source);
		$state = call_user_func($space . '\pg_design_ai_status', array('id' => 3), 7, $look);

		return array($GLOBALS['tab_look_kicks'], $state['request']['status']);
	};

	pg_assert_same(array(0, 'running'), $run(true));
	pg_assert_same(array(1, 'running'), $run(false));
}

function test_designer_ai_scope_buttons_take_the_width_of_their_words()
{
	$css = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/style_designer.css');

	// Equal shares cut the longest name, "Ganzes Design", while the others
	// have room to spare.
	pg_assert_same(1, preg_match('/\.sd-ai-scope-opt \{\s*flex: 1 1 auto;/', $css), 'a scope button starts from its own words');
}
