<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel Assistant's Context (includes/fn/assistant_panel_context.php,
 * assets/js/pg_assistant_context.js): each command typed with "/" parsed,
 * a command never stored as a line, the limit cut to the ceiling, the
 * Context reading 0 % after New conversation, the action's gate, and the
 * script's parser and list filter, which read a line as the server does.
 * Running a command needs the database and is held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_assistant_panel_context_commands_parsed()
{
	pg_assert_same(array('name' => 'compact', 'value' => ''), pg_assistant_panel_command('/compact'));
	pg_assert_same(array('name' => 'clear', 'value' => ''), pg_assistant_panel_command('  /clear  '));
	pg_assert_same(array('name' => 'autocompact', 'value' => '300000'), pg_assistant_panel_command('/autocompact 300000'));
	pg_assert_same(array('name' => 'autocompact', 'value' => 'off'), pg_assistant_panel_command('/AutoCompact   off '));
	pg_assert_same(array('name' => 'autocompact', 'value' => ''), pg_assistant_panel_command('/autocompact'), 'alone it says the value');
	pg_assert_same(array('name' => 'context', 'value' => ''), pg_assistant_panel_command('/context'));
	pg_assert_same(array('name' => 'usage', 'value' => ''), pg_assistant_panel_command('/usage'));

	// Another word after "/" is a command too, one that does not exist.
	pg_assert_same(array('name' => 'unknown', 'value' => ''), pg_assistant_panel_command('/hello'));
	pg_assert_same(array('name' => 'unknown', 'value' => 'there'), pg_assistant_panel_command('/hello there'));
	pg_assert_same(array('name' => 'unknown', 'value' => ''), pg_assistant_panel_command('/'));

	// Not commands: the words of a line, a path, a slash later on.
	pg_assert_same(null, pg_assistant_panel_command('How many orders came today?'));
	pg_assert_same(null, pg_assistant_panel_command('/products/12 is broken'));
	pg_assert_same(null, pg_assistant_panel_command('and/or'));
	pg_assert_same(null, pg_assistant_panel_command(''));
	pg_assert_same(null, pg_assistant_panel_command(array('/clear')));

	$names = array_map(function ($one) {
		return $one['name'];
	}, pg_assistant_panel_commands());
	pg_assert_same(array('compact', 'clear', 'history', 'resume', 'delete', 'autocompact', 'context', 'usage'), $names, 'the list\'s order');
}

function test_assistant_panel_context_command_never_stored()
{
	// Refused before anything is read or written: no talk is made and no
	// line kept, and nothing asks the assistant.
	foreach (array('/compact', '/clear', '/usage', '/nope') as $line) {
		$answer = pg_assistant_talk_send(array('id' => 1), array('assistant' => 'ai', 'body' => $line));
		pg_assert_same('error', $answer['status'], $line . ' is not sent');
		$answer = pg_assistant_talk_attach(array('id' => 1), array('assistant' => 'ai', 'body' => $line));
		pg_assert_same('error', $answer['status'], $line . ' is not sent with a file');
	}

	$send = pg_test_function_source('pg_assistant_talk_send');
	pg_assert_true(strpos($send, 'pg_assistant_panel_command(') < strpos($send, 'ws_talk_open('), 'the command is refused before the talk is opened');

	// The command action writes only through the talk's own actions.
	$command = pg_test_function_source('pg_assistant_talk_command');
	pg_assert_contains("'compact' => 'ws_talk_compress', 'clear' => 'ws_talk_new', 'autocompact' => 'ws_talk_limit'", $command);
	pg_assert_contains('ws_talk_action(', $command);
	pg_assert_false(strpos($command, 'ws_send') !== false, 'never sent as a line');
	pg_assert_false(strpos($command, 'db(') !== false, 'no query of its own');

	$unknown = pg_assistant_talk_command(array('id' => 1), array('assistant' => 'ai', 'line' => '/nope'));
	pg_assert_same('error', $unknown['status']);
	pg_assert_same('No such command.', $unknown['message']);
}

function test_assistant_panel_context_limit_cut_to_the_ceiling()
{
	$view = ws_talk_limit_view(500000, 'ai');
	pg_assert_true($view['cut'], 'above the ceiling');
	pg_assert_same($view['ceiling'], $view['limit'], 'set to the ceiling');

	$capped = ws_talk_limit_view(80000, 'claude', 50000);
	pg_assert_same(50000, $capped['limit'], 'the site\'s cap is the ceiling');
	pg_assert_true($capped['cut']);

	$kept = ws_talk_limit_view(30000, 'ai');
	pg_assert_same(30000, $kept['limit']);
	pg_assert_false($kept['cut']);

	pg_assert_same('set', ws_talk_limit_parse(pg_assistant_panel_command('/autocompact 300,000')['value'])['do']);
	pg_assert_same('off', ws_talk_limit_parse(pg_assistant_panel_command('/autocompact off')['value'])['do']);
	pg_assert_same('show', ws_talk_limit_parse(pg_assistant_panel_command('/autocompact')['value'])['do']);
}

function test_assistant_panel_context_fresh_reads_zero()
{
	$view = ws_talk_context_view(array('conversation' => 0, 'screen' => 20, 'tools' => 9000), 32768, 0);
	$view['usage'] = null;

	$fresh = pg_assistant_panel_context_view($view, true);
	pg_assert_same(0, $fresh['percent'], 'New conversation reads 0 % until the next line');
	pg_assert_same(array('conversation' => 0, 'screen' => 0, 'tools' => 0, 'rules' => 0), $fresh['kinds']);
	pg_assert_same($view['limit'], $fresh['limit']);

	pg_assert_same($view, pg_assistant_panel_context_view($view, false), 'with a line it is the server\'s figure');

	pg_assert_same(0, pg_assistant_panel_screen_tokens(null, ''));
	// The screen block the brief tells (ws_talk_screen_text()).
	pg_assert_same(ws_talk_tokens("Screen: order\nRecord: <#order:1042> (order) \"Order 1042\""), pg_assistant_panel_screen_tokens(array('kind' => 'order', 'id' => 1042, 'label' => 'Order 1042'), ''));
	pg_assert_same(ws_talk_tokens("Screen: product\nShows: product records"), pg_assistant_panel_screen_tokens(array('view' => true), 'product'));
	pg_assert_true(pg_assistant_panel_screen_tokens(array('view' => true), 'product') > 0, 'a list counts');
}

function test_assistant_panel_context_action_and_words()
{
	$actions = pg_panel_actions();
	pg_assert_true(isset($actions['assistant_talk_command']), 'named');
	pg_assert_true($actions['assistant_talk_command']['token'], 'with the token');
	pg_assert_true($actions['assistant_talk_command']['write'], 'a write');

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php');
	$handler = pg_test_function_source('pg_panel_assistant_talk_command');
	pg_assert_contains('pg_panel_assistant_session();', $handler);
	pg_assert_contains('validate_token();', $handler);
	pg_assert_contains('pg_panel_assistant_gate()', $handler);

	// The figures come from the open, sync and command answers.
	pg_assert_contains("\$data['context'] = pg_assistant_panel_context(", pg_test_function_source('pg_assistant_talk_open'));
	pg_assert_contains("\$data['context'] = pg_assistant_panel_context(", pg_test_function_source('pg_assistant_talk_sync'));

	$words = pg_assistant_panel_context_words();
	foreach (array('context', 'conversation', 'screen', 'tools', 'compress', 'new', 'today', 'month', 'unknown', 'conversations') as $key) {
		pg_assert_true(isset($words[$key]) && ($words[$key] !== ''), $key);
	}

	pg_assert_contains('class="pg-assistant-context"', pg_assistant_panel_column(true, 'view_orders.php'));
}

function test_assistant_panel_context_script()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js';
	$script = (string) file_get_contents($file);

	pg_assert_contains('setAttribute("role", "listbox")', $script);
	pg_assert_contains('aria-activedescendant', $script);
	pg_assert_contains('event.key === "Escape"', $script);
	pg_assert_contains('ring.focus()', $script, 'the popover gives the focus back');
	pg_assert_contains('assets/js/pg_assistant_context.js', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_assistant.txt'));

	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	$tmp = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgassctx') : false;

	if ($tmp === false) {
		return;
	}

	$lines = array('/compact', '  /clear  ', '/autocompact 300000', '/AutoCompact   off ', '/hello there', '/', 'How many?', '/products/12 is broken', 'and/or', '');
	$commands = pg_assistant_panel_commands();

	file_put_contents($tmp, 'var window = {};' . "\n" . $script . "\n"
		. 'console.log(JSON.stringify(' . json_encode($lines) . '.map(window.pgAssistantContext.parse)));' . "\n"
		. 'console.log(JSON.stringify([window.pgAssistantContext.filter(' . json_encode($commands) . ', "/c").map(function (c) { return c.name; }), window.pgAssistantContext.filter(' . json_encode($commands) . ', "/autocompact 3").length]));');
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	// The browser reads each line as the server does.
	$server = array_map('pg_assistant_panel_command', $lines);
	pg_assert_same($server, json_decode($out[0], true), 'the script\'s parser is the server\'s');
	pg_assert_same(array(array('compact', 'clear', 'context'), 0), json_decode($out[1], true), 'the list filters by the word; a value closes it');
}
