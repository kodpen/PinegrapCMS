<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the size of a step of Pinegrap AI's channel request: only the
 * tools the request's words call for are offered (ws_ai_tool_groups()), the
 * rest are named by load_tools, which loads them for the next step; how a
 * change is proposed is told in propose_change's description, not in the
 * system text. The built first step (system text, offered tools, a first
 * message) is measured against the same request with every tool offered.
 *
 * Measuring: characters of the JSON the request sends. Tokens are estimated
 * as characters x 35,000 / the characters of the request with every tool
 * offered, the 35,000 tokens a step read on the test site (2026-12-20); so
 * "at most 17,500 tokens" is "at most half of those characters".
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!class_exists('db')) {
	eval('class db { public static $con; }');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/designer_ai.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
}

// A function's source, renamed, with the given replacements.
function workspace_ai_step_size_source($function, $renamed, $replace)
{
	$reflection = new ReflectionFunction($function);
	$lines = pg_test_read_source_lines($reflection->getFileName());
	$source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	$source = preg_replace('/function ' . $function . '\(/', 'function ' . $renamed . '(', $source, 1);

	foreach ($replace as $from => $to) {
		$source = preg_replace($from, $to, $source);
	}

	return $source;
}

// A call of $function, whatever its arguments, as a pattern.
function workspace_ai_step_size_call($function)
{
	return '/' . $function . '\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/';
}

// ws_ai_tools() and ws_ai_system_prompt() as they run for a member who may
// do everything, on a site with every module: each gate open, the kinds of
// record and the changes a full site offers. Defined once.
function workspace_ai_step_size_load()
{
	if (function_exists('workspace_ai_step_size_tools')) {
		return;
	}

	$kinds = "array_fill_keys(array('order', 'product', 'product_group', 'offer', 'cart_quote', 'contact', 'erp_account', 'invoice', 'waybill', 'receipt', 'edoc', 'erp_quote', 'form', 'calendar_event', 'booking', 'file', 'page', 'task', 'note', 'table_row'), 'x')";
	$open = array();

	foreach (array('ws_mail_ai_offered', 'ws_search_ai_offered', 'ws_runs_ai_flows_offered', 'ws_runs_ai_waiting_offered', 'ws_scheduled_draft_ai_offered', 'ws_flow_ai_offered', 'ws_bulk_ready', 'ws_voice_speech_ready', 'ws_design_ai', 'pg_design_ai_tools_allowed', 'ws_canvas_ai_offered', 'ws_page_ai_offered', 'ws_ai_request_channel') as $gate) {
		$open[workspace_ai_step_size_call($gate)] = 'true';
	}

	foreach (array('ws_approval_agent_request_of', 'ws_ai_answer_takes_emoji', 'ws_talk_canvas_asked', 'ws_digest_ai_is_request', 'ws_channel_is_assistant_talk') as $gate) {
		$open[workspace_ai_step_size_call($gate)] = 'false';
	}

	eval(workspace_ai_step_size_source('ws_ai_changes_guide', 'workspace_ai_step_size_changes', array(
		workspace_ai_step_size_call('ws_change_allowed') => 'true',
		workspace_ai_step_size_call('ws_ai_variant_attributes_guide') => "'The shop\\'s attributes: Colour (attribute_id 1; option_id: Red 1, Blue 2, Green 3, Black 4); Size (attribute_id 2; option_id: S 5, M 6, L 7, XL 8)'",
	)));
	eval(workspace_ai_step_size_source('ws_bulk_guide', 'workspace_ai_step_size_bulk', array(
		workspace_ai_step_size_call('ws_bulk_ready') => 'true',
		workspace_ai_step_size_call('ws_bulk_delete_allowed') => 'true',
		workspace_ai_step_size_call('ws_change_allowed') => 'true',
	)));
	eval(workspace_ai_step_size_source('ws_ai_change_kinds_allowed', 'workspace_ai_step_size_allowed', array(
		workspace_ai_step_size_call('ws_change_allowed') => 'true',
	)));
	eval(workspace_ai_step_size_source('ws_ai_change_kinds_rules', 'workspace_ai_step_size_rules', array(
		'/ws_ai_changes_guide\(/' => 'workspace_ai_step_size_changes(',
		'/ws_bulk_guide\(/' => 'workspace_ai_step_size_bulk(',
	)));
	eval(workspace_ai_step_size_source('ws_ai_change_kinds_start', 'workspace_ai_step_size_start', array(
		'/ws_ai_change_kinds_allowed\(/' => 'workspace_ai_step_size_allowed(',
		'/ws_ai_change_kinds_rules\(/' => 'workspace_ai_step_size_rules(',
	)));
	eval(workspace_ai_step_size_source('ws_ai_change_tool_guide', 'workspace_ai_step_size_change_tool', array(
		'/ws_ai_changes_guide\(/' => 'workspace_ai_step_size_changes(',
	)));
	eval(workspace_ai_step_size_source('ws_ai_tools', 'workspace_ai_step_size_tools', $open + array(
		'/ws_ai_viewer\(\(int\) \$row\[\'requested_by\'\]\)/' => "array('id' => 3, 'member' => 1)",
		'/ws_ai_readable_types\(\$asker\)/' => $kinds,
		'/ws_record_ai_kinds\(\$row, \$asker\)/' => 'array()',
		workspace_ai_step_size_call('ws_report_ai_offered') => 'array_keys(ws_report_ai_catalogue())',
		"/ws_talk_channel_read\(\\\$row\)\[1\] === ''/" => 'false',
		'/ws_ai_change_tool_guide\(/' => 'workspace_ai_step_size_change_tool(',
		// The word "drafts" is there in the asker's own talk, the larger first step.
		'/ws_ai_draft_reads_told\(\$tools, \$row\)/' => 'ws_ai_draft_reads_added($tools)',
		'/ws_bulk_guide\(/' => 'workspace_ai_step_size_bulk(',
		// 3D drawings for a canvas ask the site's licence and its kept state.
		workspace_ai_step_size_call('pg_drawing_3d_offered') => 'false',
		// The channel tools come only when the request's words ask for them.
		workspace_ai_step_size_call('ws_ai_channel_tools') => 'array()',
		// The look at the screen is offered while the asker's switch is on.
		workspace_ai_step_size_call('ws_ai_screen_tools') => 'array()',
		// Feedback is drafted in the asker's own talk, never in a channel.
		workspace_ai_step_size_call('ws_ai_feedback_tools') => 'array()',
	)));
	eval(workspace_ai_step_size_source('ws_ai_system_prompt', 'workspace_ai_step_size_system', $open + array(
		'/ws_person_name\(\$asker\[\'id\'\]\)/' => "'Ayşe Yılmaz'",
		'/ws_ai_briefing_head\([^;]*?\), array\(/' => "array('You are Pinegrap AI, the assistant of the Workspace of Example Shop (shop.example.com).', 'The request comes from Ayşe Yılmaz <@user:3>, a manager of the site.'), array(",
		'/ws_ai_language_name\(\)/' => "'Turkish'",
	)));
}

// A first message as the channel briefing builds it: the workspace's
// people, the channel's context at its first-try budget (3,500 characters),
// who is present, the moment and the request.
function workspace_ai_step_size_message($request)
{
	$people = array();

	for ($i = 1; $i <= 12; $i++) {
		$people[] = $i . ': Person ' . $i . ' (manager), Sales';
	}

	$parts = array(
		'People in the workspace:', pg_ai_data_block('people', implode("\n", $people)), '',
		'The channel the request came from:', pg_ai_data_block('channel', str_repeat('[12034] Mehmet (2026-12-19 10:15): Kargo firmasıyla görüştüm, yarın teslim edecekler. ', 40)), '',
		'People (presence):', pg_ai_data_block('people now', 'Ayşe: available; Mehmet: in a meeting'), '',
		ws_ai_moment_line(mktime(9, 0, 0, 12, 20, 2026)), '',
		'The request (message 12040):', pg_ai_data_block('request', $request), '',
		'Answer in Turkish.',
	);

	return implode("\n", $parts);
}

// The characters a step sends: the messages and the tools as JSON.
function workspace_ai_step_size_chars($system, $message, $tools)
{
	$messages = array(array('role' => 'system', 'content' => $system), array('role' => 'user', 'content' => $message));

	return strlen((string) json_encode(array('messages' => $messages, 'tools' => $tools), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

// A channel question's first step reads at most half of what it read with
// every tool offered: 17,500 of 35,000 tokens.
function test_workspace_ai_step_size_first_step_half()
{
	workspace_ai_step_size_load();

	$row = array('id' => 1, 'requested_by' => 3, 'channel_id' => 5, 'note_id' => 0, 'task_id' => 0);
	$all = workspace_ai_step_size_tools($row);
	$system = workspace_ai_step_size_system($row, array('id' => 3), array_fill_keys(array('order', 'product', 'contact', 'task'), 'x'));

	pg_assert_true(count($all) >= 43, 'every tool of a full site is built (' . count($all) . ')');

	$questions = array(
		'Geçen hafta kaç sipariş geldi ve toplam ne kadar?',
		'Kırmızı kupanın stoğunu 50 yap.',
		'Bugün gelen e-postalarda iade isteyen var mı?',
		'What did Mehmet say about the delivery?',
	);

	foreach ($questions as $question) {
		$message = workspace_ai_step_size_message($question);
		$before = workspace_ai_step_size_chars($system, $message, $all);
		$offered = ws_ai_tools_pick($all, ws_ai_tool_groups_called($question, false, array()));
		$after = workspace_ai_step_size_chars($system, $message, $offered);
		$tokens = (int) ceil($after * 35000 / $before);

		pg_assert_true($tokens <= 17500, $question . ': about ' . $tokens . ' tokens (' . $after . ' of ' . $before . ' characters)');
	}

	// Even a request whose words call for most groups stays under the
	// every-tool request.
	$busy = 'Sayfa tasarımını değiştir, akış kur, e-posta raporu yaz ve görsel çiz.';
	$offered = ws_ai_tools_pick($all, ws_ai_tool_groups_called($busy, false, array()));
	$message = workspace_ai_step_size_message($busy);

	pg_assert_true(workspace_ai_step_size_chars($system, $message, $offered) < workspace_ai_step_size_chars($system, $message, $all), 'fewer than every tool');
}

// What propose_change says on a site with every kind there is, read in a
// process of its own (tests/helpers/change_kinds_all.php).
function workspace_ai_step_size_guides()
{
	static $guides = null;

	if ($guides === null) {
		$guides = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' guides 2>&1'), true);
	}

	return (array) $guides;
}

// A request that may change something is sent the change tools with the key of
// each kind and the rules of the kinds it names: at most 20,000 characters
// more than a step without them. On a site with every kind it is held at
// 13,000 while no rules are told; those take at most WS_AI_CHANGE_KINDS_ROOM.
function test_workspace_ai_step_size_change_step()
{
	workspace_ai_step_size_load();

	$row = array('id' => 1, 'requested_by' => 3, 'channel_id' => 5, 'note_id' => 0, 'task_id' => 0);
	$size = function ($kinds, $groups) use ($row) {
		return strlen((string) json_encode(ws_ai_tools_pick(workspace_ai_step_size_tools($row + (($kinds === null) ? array() : array('change_kinds' => $kinds))), $groups), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	};
	$bare = $size(array(), array());

	foreach (array(
		'Deneme Kask ürününün stokunu 20 yap.' => 'stock',
		'Yeni yıl için yüzde 10 indirim kuponu oluştur.' => 'offer',
		'Kırmızı kupanın fiyatını 90 yap' => 'product',
		'Move the event to Friday' => 'calendar_event',
		'Onu cumaya al' => '',
	) as $request => $kind) {
		$kinds = workspace_ai_step_size_start($row, array('id' => 3), $request, $request, '');
		pg_assert_true(($kind === '') ? !$kinds : in_array($kind, $kinds, true), $request . ': ' . implode(', ', $kinds));
		$more = $size($kinds, array('change')) - $bare;
		pg_assert_true($more <= 20000, $request . ': ' . $more . ' characters more than a bare step');
	}

	// Every kind of the site at once names each, and tells no more than fits.
	$all = array_keys(workspace_ai_step_size_allowed(array('id' => 3), 5));
	$kinds = workspace_ai_step_size_start($row, array('id' => 3), str_replace('_', ' ', implode(' ', $all)), '', '');
	pg_assert_true($size($kinds, array('change')) - $bare <= 20000, 'a request that names every kind: ' . count($kinds));

	foreach (workspace_ai_step_size_tools($row + array('change_kinds' => array())) as $tool) {
		if ($tool['function']['name'] === 'propose_change') {
			foreach ($all as $name) {
				pg_assert_same(1, preg_match('/[:,] ' . $name . '(?=[ ,\n])/', $tool['function']['description']), $name . ' is named');
			}
		}
	}

	$json = function ($text) {
		return strlen((string) json_encode($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	};
	$guides = workspace_ai_step_size_guides();
	$keys = (int) round(array_sum(array_map('strlen', array_keys($guides['kinds']))) / count($guides['kinds'])) + 2;
	$rules = (int) round(array_sum(array_map('strlen', $guides['told'])) / count($guides['told']));
	$rest = $size(array(), array('change')) - $bare - $json(workspace_ai_step_size_change_tool(array('id' => 3), 5, false, array()));
	$more = $rest + $json($guides['short']);
	$every = $rest + $json($guides['every']);
	$cost = 'one more kind costs its key, about ' . $keys . ' characters, and its rules, about ' . $rules . ', only in a request that starts with it (at most ' . WS_AI_CHANGE_KINDS_ROOM . ' together)';

	pg_assert_true(count($guides['kinds']) > count($all) + 40, 'every kind there is');
	pg_assert_true($json($guides['short']) <= 5000, 'the guide of propose_change with no kind told: ' . $json($guides['short']) . ' characters of 5,000 for ' . count($guides['kinds']) . ' kinds; ' . $cost);
	pg_assert_true($more <= 13000, 'a step with no kind told: ' . $more . ' characters of 13,000; ' . $cost);

	// Over the 20,000 above: a request made up to name each of a hundred kinds
	// fills the whole room of the rules, on top of every key. No request a
	// person writes does; the figure is held so that it does not grow unseen.
	pg_assert_true($every <= 20700, 'a request that names every kind there is: ' . $every . ' characters of 20,700; ' . $cost);
}

// The system text carries no changes guide and no tool's how-to; those are
// in the tools' descriptions, so the text is the same for every request of
// a talk whatever its words.
function test_workspace_ai_step_size_system_text()
{
	workspace_ai_step_size_load();

	$row = array('id' => 1, 'requested_by' => 3, 'channel_id' => 5, 'note_id' => 0, 'task_id' => 0);
	$system = workspace_ai_step_size_system($row, array('id' => 3), array('order' => 'x'));

	pg_assert_false(strpos($system, 'Records whose changes you may propose') !== false, 'no changes guide');
	pg_assert_false(strpos($system, 'propose_scheduled_action') !== false, 'no scheduled how-to');
	pg_assert_false(strpos($system, 'propose_flow') !== false, 'no flow how-to');
	pg_assert_contains('load_tools', $system, 'load_tools is named');
	pg_assert_true(strlen($system) < 6000, 'the system text is short (' . strlen($system) . ')');

	$tools = array();

	foreach (workspace_ai_step_size_tools($row) as $tool) {
		$tools[$tool['function']['name']] = $tool['function']['description'];
	}

	pg_assert_contains('Records whose changes you may propose', $tools['propose_change'], 'the guide comes with propose_change');
	pg_assert_contains('red mug', $tools['propose_change'], 'with its example');
	pg_assert_contains('call propose_bulk_change once instead of', $tools['propose_bulk_change'], 'the bulk guide with its tool');
	pg_assert_contains('remind the team tomorrow at 10', $tools['propose_scheduled_action']);
	pg_assert_contains('send flow_id with changes', $tools['propose_flow']);
	pg_assert_contains('<#page:ID>', $tools['read_page']);
}

// Which groups a request's words call for; a task always takes changes.
function test_workspace_ai_step_size_groups_called()
{
	pg_assert_same(array(), ws_ai_tool_groups_called('Merhaba, nasılsın?', false, array()), 'none for a greeting');
	pg_assert_true(in_array('change', ws_ai_tool_groups_called('Kırmızı kupanın STOĞUNU 50 yap', false, array()), true), 'Turkish upper case');
	pg_assert_true(in_array('mail', ws_ai_tool_groups_called('İade isteyen E-POSTA var mı?', false, array()), true));
	pg_assert_true(in_array('report', ws_ai_tool_groups_called('How many visitors came last week?', false, array()), true));
	pg_assert_true(in_array('schedule', ws_ai_tool_groups_called('Her pazartesi 9\'da ekibe hatırlat', false, array()), true));
	pg_assert_same(array('change', 'task'), ws_ai_tool_groups_called('Bu görevi bitir', true, array()), 'a task takes changes and tasks');
	pg_assert_same(array('mail'), ws_ai_tool_groups_called('Merhaba', false, array('mail', 'nope')), 'loaded groups stay, unknown ones are dropped');
}

// The picker keeps the order, every tool in no group, and names the rest in
// load_tools by group.
function test_workspace_ai_step_size_pick()
{
	$make = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $name, 'parameters' => array()));
	};
	$names = function ($tools) {
		return array_map(function ($tool) {
			return $tool['function']['name'];
		}, $tools);
	};
	$all = array_map($make, array('answer', 'read_record', 'list_mail', 'read_report', 'propose_change', 'some_new_tool'));

	$picked = ws_ai_tools_pick($all, array('report'));

	pg_assert_same(array('answer', 'read_record', 'read_report', 'some_new_tool', 'load_tools'), $names($picked));
	pg_assert_contains('list_mail (list and read e-mail conversations)', $picked[4]['function']['description']);
	pg_assert_contains('propose_change (propose a change to records)', $picked[4]['function']['description']);
	pg_assert_same(array('names'), $picked[4]['function']['parameters']['required']);

	pg_assert_same(array('answer', 'read_record', 'list_mail', 'read_report', 'propose_change', 'some_new_tool'), $names(ws_ai_tools_pick($all, array('report', 'mail', 'change'))), 'nothing left: no load_tools');
}

// load_tools adds the whole group of a name it may give, and nothing the
// gates of ws_ai_tools() did not give.
function test_workspace_ai_step_size_load_tools()
{
	$done = ws_ai_load_tools_groups(array('list_mail'), array('answer', 'list_mail', 'read_mail_conversation'), array('report'));

	pg_assert_same(array('report', 'mail'), $done['loaded']);
	pg_assert_same(array('list_mail', 'read_mail_conversation'), $done['names']);

	$text = ws_ai_load_tools_groups('propose_flow, list_mail', array('answer', 'list_mail', 'read_mail_conversation'), array());
	pg_assert_same(array('mail'), $text['loaded'], 'a flow not given is not loaded');

	pg_assert_same(array(), ws_ai_load_tools_groups(array('nope', array('x')), array('answer'), array())['names'], 'nothing for an unknown name');

	$run = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains("if (\$name === 'load_tools') {\n        return ws_ai_load_tools_run(", $run, 'handled');
	pg_assert_contains("\$tools = ws_ai_tools_offered(\$row, \$state);", $run, 'the step picks its tools');
	pg_assert_contains("'tools'       => \$tools,", $run, 'every step is sent the picked tools');
	pg_assert_contains("'max_tokens'  => ws_ai_step_room(\$state, \$tools),", $run, 'with the room they need');
	pg_assert_true(in_array('load_tools', ws_ai_tool_names(), true), 'named');
	pg_assert_same(null, ws_talk_work_line('load_tools', array(), array(), 1), 'not a line of the talk\'s work list');
}

// A request whose list is its own is never picked: a flow's job, an MCP
// server's alias.
function test_workspace_ai_step_size_own_lists_whole()
{
	pg_assert_false(ws_ai_tools_picked_for(array('assist_job_id' => 4)), 'a flow\'s job');
	pg_assert_false(ws_ai_tools_picked_for(array('mcp_server_id' => 2)), 'an MCP server\'s alias');

	$source = workspace_ai_step_size_source('ws_ai_tools_picked_for', 'workspace_ai_step_size_unused', array());

	pg_assert_contains('pg_design_ai_is_design_request($row)', $source, 'a request of the Studio');
	pg_assert_contains('ws_digest_ai_is_request($row)', $source, 'the daily digest');
}

// Every design tool is in the design group, so a channel question is not
// sent the Studio's page tools.
function test_workspace_ai_step_size_design_group()
{
	if (!function_exists('pg_design_ai_tools')) {
		return;
	}

	$groups = ws_ai_tool_groups();

	foreach (pg_design_ai_tools() as $tool) {
		pg_assert_true(in_array($tool['function']['name'], $groups['design']['tools'], true), $tool['function']['name'] . ' is in the design group');
	}
}

// A reply that may be a drawing or a page has more room than an answer.
function test_workspace_ai_step_size_room()
{
	$tool = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name));
	};

	pg_assert_same(3000, ws_ai_step_room(array(), array($tool('answer'), $tool('read_canvas'))), 'an answer');
	pg_assert_same(8000, ws_ai_step_room(array(), array($tool('answer'), $tool('draw_canvas'))), 'a drawing written as SVG');
	pg_assert_same(8000, ws_ai_step_room(array('design' => array('page' => 1)), array()), 'a page');
	pg_assert_same(3000, ws_ai_step_room(array(), array()), 'no tools');
}
