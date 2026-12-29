<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the face of an agent (includes/workspace/agent_faces.php) and
 * its two builders, pg_avatar_markup() and avatar() of workspace.js: which
 * picture an agent is given, that a person is never drawn in a hexagon and
 * an agent never in a circle, that an agent's tag names its face without
 * drawing it, and that nothing asks for the two assistant pictures the
 * marks took the place of.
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

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

function workspace_agent_faces_test_mark($name, $plain = true)
{
	return array(
		'avatar'      => PATH . SOFTWARE_DIRECTORY . '/assets/images/agent-marks/' . $name . ($plain ? '-plain' : '') . '.svg',
		'avatar_kind' => 'mark',
	);
}

function test_workspace_agent_faces_what_each_agent_shows()
{
	$own = array('avatar' => '/uploads/a.png', 'avatar_kind' => 'agent');
	$none = ws_agent_face(array());

	pg_assert_same('mark', $none['avatar_kind']);
	pg_assert_contains('/assets/images/agent-marks/', $none['avatar'], 'an agent that is gone has a hexagon too');
	pg_assert_same($none, ws_agent_face(array('kind' => 'app', 'provider' => 'claude', 'avatar' => '')), 'an application agent is of no provider');
	pg_assert_same(workspace_agent_faces_test_mark('claude'), ws_agent_face(array('kind' => 'claude')));
	pg_assert_same(workspace_agent_faces_test_mark('gemini'), ws_agent_face(array('kind' => 'model', 'provider' => 'gemini', 'avatar' => '')));
	pg_assert_same(workspace_agent_faces_test_mark('gemini', false), ws_agent_face(array('kind' => 'model', 'provider' => 'gemini'), WS_AGENT_FACE_CARD), 'the card has the mark with its facet');
	pg_assert_same($own, ws_agent_face(array('kind' => 'model', 'provider' => 'gemini', 'avatar' => '/uploads/a.png')), 'its own picture comes first');
	pg_assert_same($own, ws_agent_face(array('kind' => 'app', 'avatar' => ' /uploads/a.png ')));
	pg_assert_same($none, ws_agent_face(array('kind' => 'app', 'avatar' => 'javascript:alert(1)')), 'an address that is no picture is not drawn');

	$ai = ws_agent_face(array('kind' => 'ai', 'avatar' => '/uploads/a.png'));

	pg_assert_contains('pinegrap-ai-static.svg', $ai['avatar'], 'Pinegrap AI keeps its own picture');
	pg_assert_true($ai['ai']);

	foreach (array($none, $ai, ws_agent_face(array('kind' => 'claude')), ws_agent_face(array(), WS_AGENT_FACE_CARD)) as $face) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . substr($face['avatar'], strlen(PATH . SOFTWARE_DIRECTORY))), $face['avatar'] . ' is there');
	}
}

function test_workspace_agent_faces_of_an_application()
{
	$gemini = array('kind' => 'model', 'provider' => 'gemini', 'avatar' => '');
	$claude = array('kind' => 'model', 'provider' => 'claude', 'avatar' => '');
	$app = array('kind' => 'app', 'avatar' => '/uploads/a.png');

	pg_assert_same(null, ws_agent_face_of_app(array()));
	pg_assert_same(ws_agent_face($gemini), ws_agent_face_of_app(array($gemini, $gemini)));
	pg_assert_same(ws_agent_face($app), ws_agent_face_of_app(array($gemini, $app)), 'the agent the key is for comes first');
	pg_assert_same(ws_agent_face(array()), ws_agent_face_of_app(array($gemini, $claude)), 'two providers on one application cannot be told apart');
}

function test_workspace_agent_faces_by_key()
{
	pg_assert_same(ws_agent_face(array('kind' => 'ai')), ws_agent_face_of_key('ai'));
	pg_assert_same(ws_agent_face(array('kind' => 'claude')), ws_agent_face_of_key('claude'));
	pg_assert_same(ws_agent_face(array()), ws_agent_face_of_key('agent:0'));
	pg_assert_same(ws_agent_face(array()), ws_agent_face_of_key(''));
}

// The people and agents both face builders are read with: what is given,
// and the agent class its face carries, '' for a person.
function workspace_agent_faces_test_cases()
{
	return array(
		array(array('name' => 'Ada', 'avatar' => '/a.jpg'), ''),
		array(array('name' => 'Ada', 'avatar' => '/a.jpg', 'avatar_kind' => 'photo'), ''),
		array(array('name' => 'Ada', 'avatar' => 'data:image/svg+xml,x', 'avatar_kind' => 'contact', 'initials' => 'A'), ''),
		array(array('name' => 'ada', 'avatar' => '', 'avatar_kind' => 'user', 'initials' => 'a'), ''),
		array(array('name' => 'Mimar') + ws_agent_face(array('kind' => 'app', 'avatar' => '/uploads/a.png')), 'ws-agent-face-picture'),
		array(array('name' => 'Gemini') + ws_agent_face(array('kind' => 'model', 'provider' => 'gemini')), 'ws-agent-face-mark'),
		array(array('name' => 'Mimar') + ws_agent_face(array()), 'ws-agent-face-mark'),
		array(array('name' => 'Pinegrap AI') + ws_agent_face(array('kind' => 'ai')), 'ws-agent-face-ai'),
	);
}

function workspace_agent_faces_test_js($name)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = strpos($source, "\n    function " . $name . '(');

	return ($from === false) ? '' : substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
}

function workspace_agent_faces_test_node($code)
{
	if (!function_exists('proc_open') || (trim((string) @shell_exec('command -v node 2>/dev/null')) === '')) {
		return null;
	}

	$helpers = 'function el(tag, cls) { var n = { tag: tag, cls: (cls || "").split(" ").filter(Boolean), children: [], attrs: {}, on: {}, style: { setProperty: function () {} },'
		. ' appendChild: function (c) { this.children.push(c); return c; }, setAttribute: function (k, v) { this.attrs[k] = v; }, getAttribute: function (k) { return this.attrs[k] || null; }, addEventListener: function (k, f) { this.on[k] = f; } };'
		. ' n.classList = { add: function () { n.cls.push.apply(n.cls, arguments); }, remove: function (c) { n.cls = n.cls.filter(function (one) { return one !== c; }); } }; return n; }'
		. 'var AVATAR_THEMES = ["theme-primary"]; function avatarInitials(name) { return name; } var BOOT = { agent_face: { avatar: "/chip.svg", avatar_kind: "mark" }, claude: { avatar: "/claude.svg", avatar_kind: "mark" }, ai: { avatar: "/ai.svg", picture: "/ai-moves.svg", app_id: 9 } };'
		. 'function agentClass(face) { return face.cls.filter(function (one) { return one.indexOf("ws-agent-face-") === 0; }).join(" "); }';
	$script = $helpers . workspace_agent_faces_test_js('avatar') . workspace_agent_faces_test_js('isPinegrapAi') . workspace_agent_faces_test_js('agentFace') . workspace_agent_faces_test_js('chipFace') . $code;
	$process = proc_open('node', array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);

	fwrite($pipes[0], $script);
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$errors = stream_get_contents($pipes[2]);
	proc_close($process);
	pg_assert_same('', $errors, 'the script ran');

	return json_decode($out, true);
}

function test_workspace_agent_faces_a_person_is_round_and_an_agent_a_hexagon()
{
	$cases = workspace_agent_faces_test_cases();
	$drawn = workspace_agent_faces_test_node('process.stdout.write(JSON.stringify(' . json_encode(array_column($cases, 0))
		. '.map(function (who) { var face = avatar(who); return [agentClass(face), face.cls.indexOf("ws-agent-face") !== -1, face.attrs["aria-hidden"], face.children[0] ? face.children[0].alt : ""]; })));');

	foreach ($cases as $i => $case) {
		$markup = pg_avatar_markup($case[0]);

		if ($case[1] === '') {
			pg_assert_false(strpos($markup, 'ws-agent-face'), 'a person is no hexagon: ' . $i);
		} else {
			pg_assert_contains(' ws-agent-face ' . $case[1], $markup, 'an agent is a hexagon: ' . $i);
		}

		if ($drawn !== null) {
			pg_assert_same(array($case[1], $case[1] !== '', 'true', ''), $drawn[$i], 'workspace.js draws it as the server does: ' . $i);
		}
	}

	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/\.avatar\.ws-agent-face-picture > \.avatar-img \{[^}]*\bmask: url\(/', $css), 'an agent\'s own picture is cut to the hexagon');
	pg_assert_same(1, preg_match('/\.avatar\.ws-agent-face-picture,\s*\.avatar\.ws-agent-face-mark \{[^}]*border-radius: 0;/', $css), 'and stands in no circle');
}

function test_workspace_agent_faces_script_draws_what_the_server_names()
{
	$result = workspace_agent_faces_test_node('function shown(agent, moving) { var face = agentFace(agent, moving); return face.children[0].src + " " + agentClass(face); }'
		. 'var broken = agentFace({ key: "agent-4", face: { avatar: "/gone.png", avatar_kind: "agent" } }); broken.children[0].on.error();'
		. 'process.stdout.write(JSON.stringify([shown({ key: "agent-4", app_id: 4, face: { avatar: "/a.png", avatar_kind: "agent" } }), shown({ key: "agent-4" }), shown({ key: "claude" }), shown({ key: "ai" }), shown({ key: "ai" }, true), broken.children[0].src + " " + agentClass(broken)]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'/a.png ws-agent-face-picture',
		'/chip.svg ws-agent-face-mark',
		'/claude.svg ws-agent-face-mark',
		'/ai.svg ws-agent-face-ai',
		'/ai-moves.svg ws-agent-face-ai',
		'/chip.svg ws-agent-face-mark',
	), $result, 'the last one\'s picture could not be loaded');
}

function test_workspace_agent_faces_a_tag_names_the_face()
{
	$html = ws_chip_html(array('type' => 'app', 'id' => 4, 'label' => 'mimar', 'icon' => 'bi-robot', 'url' => '', 'known' => true, 'meta' => '', 'status' => '', 'face' => ws_agent_face(array('kind' => 'app', 'avatar' => '/uploads/a.png'))));

	pg_assert_contains('data-ws-face="/uploads/a.png" data-ws-face-kind="agent"', $html);
	pg_assert_contains('bi-robot', $html, 'a mail, a download or a document keeps the icon');
	pg_assert_false(strpos($html, '<img'), 'and asks for no picture');
	pg_assert_false(strpos(ws_chip_html(array('type' => 'app', 'id' => 5, 'label' => 'Zapier', 'icon' => 'bi-plug', 'url' => '', 'known' => true, 'meta' => '', 'status' => '', 'face' => null)), 'data-ws-face'), 'an application that is no agent');

	$result = workspace_agent_faces_test_node('function chip(src, kind) { var c = el("span"); var i = el("i"); i.parentNode = c; c.children = [i]; c.attrs = src ? { "data-ws-face": src, "data-ws-face-kind": kind } : {};'
		. ' c.querySelector = function () { return i; }; c.replaceChild = function (a, b) { c.children = [a]; }; chipFace(c); return agentClass(c.children[0]) || c.children[0].tag; }'
		. 'process.stdout.write(JSON.stringify([chip("/a.png", "agent"), chip("/m.svg", "mark"), chip("/ai.svg", "ai"), chip("", "")]));');

	if ($result !== null) {
		pg_assert_same(array('ws-agent-face-picture', 'ws-agent-face-mark', 'ws-agent-face-ai', 'i'), $result);
	}
}

function test_workspace_agent_faces_the_mark_before_a_model()
{
	$mark = function ($name) {
		return PATH . SOFTWARE_DIRECTORY . '/assets/images/agent-marks/' . $name . '-plain.svg';
	};

	pg_assert_same($mark('claude'), ws_model_mark('claude-opus-4-1'));
	pg_assert_same($mark('chatgpt'), ws_model_mark('openai/gpt-5.4'), 'by the model, whoever serves it');
	pg_assert_same($mark('gemini'), ws_model_mark('GEMINI-3-pro'));
	pg_assert_same('', ws_model_mark('house-model-7b'), 'a name nobody knows');
	pg_assert_same('', ws_model_mark(''), 'no model reported');

	$payload = pg_test_function_source('ws_message_payload');

	pg_assert_contains("ws_model_mark(\$payload['model'])", $payload, 'named where the model is, for every list of messages');

	// The part of the message's head that draws the model, run as it stands.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = strpos($source, 'if (message.model) {');
	$to = strpos($source, "// An MCP agent's answer, under the agent's own name", (int) $from);

	pg_assert_true(($from !== false) && ($to !== false));

	$result = workspace_agent_faces_test_node('function line(message) { var meta = el("div"); var wrote; meta.appendChild = function (c) { wrote = c; };'
		. ' var make = el; el = function (tag, css, text) { var n = make(tag, css, text); n.insertBefore = function (c) { n.mark = c; }; return n; };'
		. substr($source, $from, $to - $from) . ' el = make;'
		. ' return wrote ? [wrote.title, wrote.mark ? wrote.mark.src : null, wrote.mark ? wrote.mark.alt : null, wrote.mark ? (wrote.mark.title || "") : null] : null; }'
		. 'process.stdout.write(JSON.stringify([line({ model: "claude-x", model_mark: "/m.svg" }), line({ model: "house", model_mark: "" }), line({ model: "", model_mark: "" })]));');

	if ($result !== null) {
		pg_assert_same(array(array('claude-x', '/m.svg', '', ''), array('house', null, null, null), null), $result);
	}

	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('~\.ws-msg-model-mark \{[^}]*margin-block: -5px -3px;[^}]*border-width: 0;~', $css), 'no height and no frame of its own');
	pg_assert_true((bool) preg_match('~\.ws-msg-meta > \.ws-msg-model \{\s*white-space: nowrap;~', $css), 'a long name is cut, not wrapped');
}

function test_workspace_agent_faces_nothing_asks_for_the_old_pictures()
{
	$names = '~\bws-(?:ai|assistant)\.svg~';
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (preg_match('/\.(?:php|js|css|html|json|webmanifest)$/', $file->getFilename()) && ($file->getSize() < 4000000) && preg_match($names, (string) file_get_contents($file->getPathname()))) {
			$found[] = $file->getFilename();
		}
	}

	pg_assert_same(array(), $found);
	pg_assert_false(is_file(PG_FUNCTIONS_DIR . '/assets/images/ws-ai.svg'));
	pg_assert_false(is_file(PG_FUNCTIONS_DIR . '/assets/images/ws-assistant.svg'));
}
