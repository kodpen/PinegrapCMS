<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of the one that proposed what stands under a message:
 * proposerText() of workspace.js, run under node, for the headings of
 * changes, flow drafts, tasks and page changes, and ws_change_model_name()
 * (includes/workspace/proposals.php) for the sentences written on the server.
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

// Runs proposerText() over the cases, each array(message, channel); false
// when node is missing, null when a function is not found.
function ws_proposer_name_test_run($cases)
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$js = '';

	foreach (array('messageAgentMarks', 'proposerName', 'proposerText') as $name) {
		if (!preg_match('/^    function ' . $name . '\([^)]*\) \{.*?^    \}$/ms', $source, $match)) {
			return null;
		}

		$js .= $match[0] . "\n";
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwspn') : false;

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $js
		. "function t(key, name) { return (name === undefined) ? key : key + ':' + name; }\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. "console.log(JSON.stringify(cases.map(function (c) { return proposerText(c[0], c[1], { ai: 'ai', claude: 'claude', named: 'named' }); })));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_ws_proposer_name_of_a_message()
{
	$message = function ($sender) {
		return array('sender_kind' => 'app', 'sender' => $sender + array('app' => true));
	};
	$trial = array('app_id' => 9, 'name' => 'Trial (application)', 'agent' => true);
	$here = array('agents' => array(array('app_id' => 9, 'name' => 'Trial <b>')));

	$cases = array(
		'a model assistant, by the name its message shows'  => array($message($trial), $here, 'named:Trial <b>'),
		'one that left the channel'                         => array($message($trial), array('agents' => array()), 'named:Trial (application)'),
		'one deleted since: its application is no agent'    => array($message(array('agent' => false) + $trial), null, 'named:Trial (application)'),
		'an MCP server\'s agent'                            => array($message(array('app_id' => 0, 'name' => '@stock', 'mcp' => 'stock')), $here, 'named:@stock'),
		'Pinegrap AI'                                       => array($message(array('app_id' => 3, 'name' => 'Pinegrap AI', 'ai' => true)), $here, 'ai'),
		'Claude'                                            => array($message(array('app_id' => 4, 'name' => 'Claude', 'claude' => true)), $here, 'claude'),
		'a task\'s cards, outside a channel'                => array(array('sender' => array('ai' => false, 'app' => true, 'name' => 'Trial')), null, 'named:Trial'),
		'a task\'s cards of Pinegrap AI'                    => array(array('sender' => array('ai' => true, 'app' => true, 'name' => '@stock')), null, 'ai'),
		'a person\'s message'                               => array(array('sender_kind' => 'user', 'sender' => array('name' => 'Ayşe')), $here, 'claude'),
		'no sender'                                         => array(array('sender' => null), $here, 'claude'),
	);

	$results = ws_proposer_name_test_run(array_values($cases));

	if ($results === false) {
		return;
	}

	pg_assert_true(is_array($results), 'the functions are there and run');

	foreach (array_keys($cases) as $i => $what) {
		pg_assert_same($cases[$what][2], $results[$i], $what);
	}
}

// Every heading, and the line of a change the record moved away from, asks
// the one function; none chooses between Claude and Pinegrap AI on its own.
function test_ws_proposer_name_one_function_for_every_text()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	foreach (array('claude_changes', 'fd_drafts_claude', 'claude_drafts', 'design_title_claude', 'change_stale') as $key) {
		pg_assert_same(1, preg_match_all("/'" . $key . "'/", $js), $key . ' is named once');
		pg_assert_contains("claude: '" . $key . "', named: '", $js, $key . ' stands beside its text with a name');
	}

	$strings = ws_claude_js_strings() + ws_flow_draft_js_strings();

	foreach (array('proposal_changes', 'proposal_drafts', 'proposal_change_stale', 'fd_drafts_named') as $key) {
		pg_assert_contains('{1}', (string) ($strings[$key] ?? ''), $key . ' takes the name');
	}
}

// ws_change_model_name() with stand-ins for what it asks the database.
function test_ws_proposer_name_on_the_server()
{
	$code = str_replace(
		array('function ws_change_model_name(', 'ws_assistant(', 'ws_assistant_name(', 'db_item(', 'ws_app_sender('),
		array('function ws_proposer_name_test_name(', 'ws_proposer_name_test_known(', 'ws_proposer_name_test_gone(', 'ws_proposer_name_test_row(', 'ws_proposer_name_test_sender('),
		pg_test_function_source('ws_change_model_name')
	);

	eval($code . '
		function ws_proposer_name_test_known($key) { return ($key === "model:5") ? array("name" => "Trial <@user:1>") : null; }
		function ws_proposer_name_test_gone($key) { return "AI assistant"; }
		function ws_proposer_name_test_row($sql) { return (strpos($sql, "id = \'7\'") !== false) ? array("sender_id" => 9, "created_at" => 50) : array(); }
		function ws_proposer_name_test_sender($id, $at) { return array("name" => ($at === 50) ? "Trial" : "Bridge (application)"); }');

	pg_assert_same('Trial @user:1', ws_proposer_name_test_name('model:5', 7), 'its own name, with no tag in it');
	pg_assert_same('Trial', ws_proposer_name_test_name('model:6', 7), 'deleted: the name its message shows');
	pg_assert_same('AI assistant', ws_proposer_name_test_name('model:6', 0), 'deleted, on a task');

	foreach (array('', 'claude', 'ai', 'mcp', 'app:5', 'oauth:5') as $agent) {
		pg_assert_same('', ws_proposer_name_test_name($agent, 7), 'not a model assistant: ' . $agent);
	}
}

// An Undo's sentence names whoever made the change, never nobody.
function test_ws_proposer_name_of_a_changes_maker()
{
	eval(str_replace(
		array('function ws_change_maker(', 'ws_change_proposer(', 'db_value('),
		array('function ws_proposer_name_test_maker(', 'ws_proposer_name_test_proposer(', 'ws_proposer_name_test_agent('),
		pg_test_function_source('ws_change_maker')
	) . '
		function ws_proposer_name_test_proposer($change) { return ($change["request_id"] === 9) ? "Trial" : ""; }
		function ws_proposer_name_test_agent($sql) { return array("1" => "ai", "2" => "claude", "3" => "mcp")[preg_replace("/^.*id = .([0-9]+).$/", "$1", $sql)] ?? ""; }');

	$name = function ($request_id, $by = 4) {
		return ws_proposer_name_test_maker(array('request_id' => $request_id, 'requested_by' => $by));
	};

	pg_assert_same(array('Pinegrap AI', 'Claude', lang('MCP server'), 'Trial', 'Claude'), array($name(1), $name(2), $name(3), $name(9), $name(0)));
	pg_assert_same(array(lang('Site keeper'), lang('Site keeper')), array($name(1, PG_SITE_KEEPER_ID), $name(9, PG_SITE_KEEPER_ID)), 'the keeper, whichever assistant it works with');
	pg_assert_contains('ws_change_maker($change)', pg_test_function_source('ws_change_unnamed_text'));
}
