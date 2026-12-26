<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Read my plans" in the Page Design Studio's Assistant tab: the
 * plans of the person who asked and nobody else's, a proposal that may hold
 * their words read by its asker alone, the tool given only while the switch
 * is on, a stopped request's knowledge carried by "Go on", and the switch
 * and its sign in the tab (assets/js/pg_assistant_plans.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The design routes' two readers of proposals and the marking of a request,
// copied as asop_ over a page with three proposals: request 21 knows what
// Ayşe's (3) plans say, request 22 does not, and one has no request.
function assistant_studio_own_plans_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$answers = array(
		'api_design_ready'          => '',
		'api_design_page_or_fail'   => 'return array("page_id" => 40);',
		'api_rows'                  => 'return array_values($GLOBALS["asop"]["proposals"]);',
		'pg_design_ai_proposal'     => 'return $GLOBALS["asop"]["proposals"][(int) func_get_arg(0)] ?? null;',
		'api_design_proposal_out'   => 'return func_get_arg(0)["summary"];',
		'api_ok_list'               => '$GLOBALS["asop"]["out"] = func_get_arg(0);',
		'api_ok'                    => '$GLOBALS["asop"]["out"] = func_get_arg(0);',
		'api_fail_not_found'        => 'throw new Exception("not found");',
		'api_current_app'           => 'return array("id" => 5, "owner" => array("id" => $GLOBALS["asop"]["reader"], "role" => 1));',
		'ws_talk_work_file'         => 'return $GLOBALS["asop"]["files"][(int) func_get_arg(0)] ?? array("lines" => array());',
		'ws_talk_work_file_change'  => '$id = (int) func_get_arg(0); $change = func_get_arg(1); $GLOBALS["asop"]["files"][$id] = $change($GLOBALS["asop"]["files"][$id] ?? array("lines" => array()));',
		'ws_ai_own_plans_since'     => 'return $GLOBALS["asop"]["since"];',
		'ws_ai_own_plans_on'        => 'return $GLOBALS["asop"]["on"];',
		'db_items'                  => 'return array(array("id" => 30, "channel_id" => 6, "status" => "queued"));',
		'lang'                      => 'return func_get_arg(0);',
	);
	$copied = array('api_design_proposals_list', 'api_design_proposals_get', 'pg_design_ai_plans_kept', 'ws_ai_own_plans_told', 'ws_ai_own_plans_mark_read', 'ws_ai_own_plans_keep');
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function asop_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_])(' . implode('|', array_merge(array_keys($answers), $copied)) . ')\(/', 'asop_$1(', $code));
}

function assistant_studio_own_plans_site($reader)
{
	assistant_studio_own_plans_load();
	$GLOBALS['asop'] = array('reader' => $reader, 'out' => null, 'on' => false, 'since' => 0,
		'files' => array(21 => array('own_plans_read' => 1), 22 => array('own_plans' => 1)),
		'proposals' => array(
			1 => array('id' => 1, 'request_id' => 21, 'requested_by' => 3, 'summary' => 'You see the dentist at ten.'),
			2 => array('id' => 2, 'request_id' => 22, 'requested_by' => 3, 'summary' => 'The heading is larger.'),
			3 => array('id' => 3, 'request_id' => 0, 'requested_by' => 3, 'summary' => 'An application\'s own.'),
		));
}

// A second designer of the same page, through an application or a connection
// of their own, is given no proposal that may hold the words of a plan.
function test_assistant_studio_own_plans_second_person()
{
	foreach (array(3 => array('You see the dentist at ten.', 'The heading is larger.', 'An application\'s own.'), 4 => array('The heading is larger.', 'An application\'s own.')) as $reader => $seen) {
		assistant_studio_own_plans_site($reader);
		asop_api_design_proposals_list(array('id' => 40));
		pg_assert_same($seen, $GLOBALS['asop']['out'], 'the page\'s proposals for ' . $reader);

		$answer = '';

		try {
			asop_api_design_proposals_get(array('id' => 1));
			$answer = $GLOBALS['asop']['out'] === $seen ? '' : (string) $GLOBALS['asop']['out'];
		} catch (Exception $refused) {
			$answer = $refused->getMessage();
		}

		pg_assert_same(($reader === 3) ? 'You see the dentist at ten.' : 'not found', $answer, 'by its id for ' . $reader);
	}

	// The tab: neither the request nor its proposal (designer_ai_calls_test.php
	// tries every call); the plans tool refuses another person's talk.
	$row = array('id' => 21, 'requested_by' => 4, 'channel_id' => 6, 'status' => 'running', 'page_id' => 40);
	$talk = array('id' => 6, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 3);
	pg_assert_false(ws_ai_own_plans_allowed(ws_ai_studio_as_talk($row), $talk, array('id' => 4), array('own_plans' => 1), array(3, 4)), 'a talk that is not theirs');
	pg_assert_false(ws_ai_own_plans_allowed(ws_ai_studio_as_talk(array('requested_by' => 3) + $row), $talk, array('id' => 4), array('own_plans' => 1), array(3, 4)), 'a request that is not theirs');
	pg_assert_true(ws_ai_own_plans_allowed(ws_ai_studio_as_talk(array('requested_by' => 3) + $row), $talk, array('id' => 3), array('own_plans' => 1), array(3, 4)), 'the person who asked');
	pg_assert_false(ws_ai_own_plans_allowed(ws_ai_studio_as_talk(array('requested_by' => 3) + $row), $talk, array('id' => 3), array(), array(3, 4)), 'the switch off');
}

// "Go on" carries what was read before the stop, from before New conversation
// too: the new request is kept in as the one that read it.
function test_assistant_studio_own_plans_go_on()
{
	assistant_studio_own_plans_site(3);
	asop_ws_ai_own_plans_keep(90, 3);
	pg_assert_false(isset($GLOBALS['asop']['files'][30]), 'nothing read, the switch off');

	asop_ws_ai_own_plans_keep(90, 3, 22);
	pg_assert_false(isset($GLOBALS['asop']['files'][30]), 'the stopped request read none');

	asop_ws_ai_own_plans_keep(90, 3, 21);
	pg_assert_same(1, $GLOBALS['asop']['files'][30]['own_plans_read'] ?? null, 'the stopped request read one');
	pg_assert_false(isset($GLOBALS['asop']['files'][30]['own_plans']), 'the switch is the person\'s, never carried');

	pg_assert_contains("(\$mode === 'go_on') ? \$continues : 0", pg_test_function_source('pg_design_ai_ask'), '"Start again" carries nothing');
}

// The tool stands in the Studio's list, given at once while it is offered;
// another window whose answer others read still lacks it.
function test_assistant_studio_own_plans_tool()
{
	pg_assert_false(ws_assistant_window_refuses('read_my_plans', 'studio'));

	foreach (array('channel', 'task', 'note', 'job') as $kind) {
		pg_assert_true(ws_assistant_window_refuses('read_my_plans', $kind), $kind);
	}

	$tool = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => ''));
	};
	$names = array_map(function ($one) {
		return $one['function']['name'];
	}, ws_ai_studio_tools_pick(array_merge(array($tool('answer'), $tool('page_set')), ws_ai_studio_brought(array($tool('read_my_plans'), $tool('propose_change')))), array()));

	pg_assert_same(array('answer', 'page_set', 'read_my_plans', 'load_tools'), $names, 'no page request without it is longer');
	pg_assert_contains('Read my plans', ws_ai_studio_rule(), 'told where the switch is');
	pg_assert_contains('under Context', ws_ai_studio_rule());
}

function test_assistant_studio_own_plans_switch()
{
	pg_assert_same(null, pg_design_ai_tab_plans(null, 'ai'), 'nobody of the team');
	pg_assert_same(null, pg_design_ai_tab_plans(array('id' => 3), 'claude'), 'Claude\'s talk has none');
	pg_assert_contains("pg_design_ai_tab_plans(\$viewer, \$agent)", pg_test_function_source('pg_design_ai_tab_head'));

	$part = include PG_FUNCTIONS_DIR . '/includes/designer_parts/ai.php';
	pg_assert_true(array_search('assets/js/pg_assistant_plans.js', $part['sources'], true) < array_search('assets/js/designer_ai.js', $part['sources'], true), 'loaded before the tab');
}

// The script in the tab's own places: off until pressed, the sign with Stop
// while it is on, and what a failed keep shows.
function test_assistant_studio_own_plans_script()
{
	$node = 1;
	$version = array();

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $node);
	}

	$file = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgstudioplans') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, <<<'JS'
function Node(tag) {
	this.tag = tag; this.className = ""; this.kids = []; this.attrs = {}; this.on = {}; this.parentNode = null; this.isConnected = true; this.focused = false;
	this.classList = {toggle: function () {}};
}
Node.prototype = {
	setAttribute: function (name, value) { this.attrs[name] = value; },
	addEventListener: function (name, run) { this.on[name] = run; },
	appendChild: function (node) { return this.insertBefore(node, null); },
	insertBefore: function (node) { node.parentNode = this; this.kids.push(node); return node; },
	remove: function () { this.parentNode.kids.splice(this.parentNode.kids.indexOf(this), 1); this.parentNode = null; },
	focus: function () { this.focused = true; },
	querySelector: function (selector) {
		for (var i = 0; i < this.kids.length; i++) {
			var found = (this.kids[i].className.split(" ").indexOf(selector.slice(1)) >= 0) ? this.kids[i] : this.kids[i].querySelector(selector);
			if (found) { return found; }
		}
		return null;
	}
};
Object.defineProperty(Node.prototype, "firstElementChild", {get: function () { return this.kids[0] || null; }});
var document = {createElement: function (tag) { return new Node(tag); }};
var window = {};

JS
	. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_plans.js') . <<<'JS'

var panel = new Node("section"), menu = new Node("div"), row = new Node("div"), field = new Node("textarea");
var asked = [], fails = false;
panel.appendChild(menu); panel.appendChild(row);
row.hidden = true;
window.pgAssistantPlans.attach({holder: panel, plans: {on: false, label: "l", help: "h", reading: "r", stop: "s"}, menu: menu, row: row, field: field, post: function (request) {
	asked.push(request.action + " " + request.on);
	return fails ? Promise.reject("") : Promise.resolve({on: !!request.on});
}});
var item = menu.kids[0], out = [];
var now = function () { out.push([item.attrs["aria-checked"], !row.hidden, row.kids.length]); };
now();
item.on.click();
setTimeout(function () {
	now();
	row.kids[0].kids[1].on.click();
	setTimeout(function () {
		now();
		fails = true;
		item.on.click();
		setTimeout(function () {
			now();
			window.pgAssistantPlans.detach(panel);
			console.log(JSON.stringify({role: item.attrs.role, asked: asked, out: out, focused: field.focused}));
		}, 5);
	}, 5);
}, 5);
JS
	);
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(
		'role'    => 'switch',
		'asked'   => array('assistant_talk_plans 1', 'assistant_talk_plans 0', 'assistant_talk_plans 1'),
		'out'     => array(array('false', false, 0), array('true', true, 1), array('false', false, 0), array('false', false, 0)),
		'focused' => true,
	), json_decode(end($out), true));
}
