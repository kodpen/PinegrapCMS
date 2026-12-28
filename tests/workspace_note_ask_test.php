<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line of a note that asks an assistant by a name typed by hand
 * (@ai, /ai, @claude, /claude, a model assistant's @handle): one table of
 * lines read by the server (ws_note_asking_text(), notes.php) and by the
 * screen (assets/js/workspace_note_ask.js, run in Node, skipped where Node
 * cannot run), and which lines the screen sends when Enter ends one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');

function workspace_note_ask_test_rows()
{
	return array(
		'model:3' => array('app_id' => 13, 'handle' => 'zed'),
		'model:4' => array('app_id' => 14, 'handle' => 'mia.k'),
	);
}

// A line, whom it asks ('' for nobody) and, where it matters, the note
// around it.
function workspace_note_ask_test_lines()
{
	return array(
		array('@ai 2 artı 3 kaç eder?', 'ai'),
		array('@AI, what is left?', 'ai'),
		array('Please (@ai) add these', 'ai'),
		array("\u{00a0}@ai add these", 'ai'),
		array('/ai add these', 'ai'),
		array('- @ai add these', 'ai'),
		array('@Claude add these', 'claude'),
		array('/claude add these', 'claude'),
		array('@ai and @claude, add these', 'claude'),
		array('@zed add these', 'model:3'),
		array('Ask @ZED.', 'model:3'),
		array('@mia.k. add these', 'model:4'),
		array('> <@app:13> add these', 'model:3'),

		array('', ''),
		array('nothing to ask', ''),
		array('write to info@ai.example', ''),
		array('write to me@claude.example or me@zed', ''),
		array('@aile and @claudette and @zeda', ''),
		array('@ailəm', ''),
		array('and/ai or see /ai later', ''),
		array('/aile', ''),
		array('> @ai add these', ''),
		array('  > @zed add these', ''),
		array('type `@ai` to ask', ''),
		array('type ` @claude ` or `@zed` to ask', ''),
		array('`x`@ai', ''),
		array('```@ai', ''),
		array('see https://example.com/(@ai) and [him](https://example.com/@zed)', ''),
		array('@unknown add these', ''),
		array('@ai in code', '', "```\n@ai in code\n```"),
		array('@zed in code', '', "~~~~ php\n~~~\n@zed in code"),
		array('@ai twice', 'ai', "```\n@ai twice\n```\n@ai twice"),
		array('@ai after', 'ai', "```\ncode\n```\n@ai after"),
	);
}

function workspace_note_ask_test_node($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgask') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_ask.js') . "\n"
		. "var tokens = ['<@app:5>', '<@app:6>', '<@app:13>'];\n"
		. "var names = { ai: true, claude: true, handles: ['@zed', '@mia.k'], fold: function (word) { return word.toLowerCase(); } };\n"
		. 'console.log(JSON.stringify((function (A) {' . $body . '}(window.PGWsNoteAsk))));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_note_ask_server_reads_a_typed_name()
{
	$rows = workspace_note_ask_test_rows();

	foreach (workspace_note_ask_test_lines() as $case) {
		$asking = ws_note_asking_text($case[0], $rows, $case[2] ?? '');
		$who = ws_claude_asked($asking) ? 'claude' : (ws_ai_asked($asking) ? 'ai' : ws_note_model_asked($asking, $rows));

		pg_assert_same($case[1], $who, $case[0]);
	}
}

function test_workspace_note_ask_screen_reads_the_same()
{
	$lines = workspace_note_ask_test_lines();
	$result = workspace_note_ask_test_node('return ' . json_encode($lines) . '.map(function (item) { return A.asks(item[0], item[2] || "", tokens, names); });');

	if ($result === null) {
		return;
	}

	foreach ($lines as $index => $case) {
		pg_assert_same($case[1] !== '', $result[$index], $case[0]);
	}
}

// A name nobody answers to on this site asks nobody.
function test_workspace_note_ask_screen_knows_the_sites_assistants()
{
	$result = workspace_note_ask_test_node('
		var none = { ai: false, claude: true, handles: [], fold: names.fold };
		return [A.asks("@ai hello", "", [], none), A.asks("@claude hello", "", [], none), A.asks("@zed hello", "", [], none)];
	');

	if ($result !== null) {
		pg_assert_same(array(false, true, false), $result);
	}
}

function test_workspace_note_ask_sends_the_ended_line_alone()
{
	$result = workspace_note_ask_test_node('
		var old = "@ai asked long ago\n";
		return [
			A.ended(old + "@ai new one", old + "@ai new one\n", tokens, names),
			A.ended(old + "plain words", old + "plain words\n", tokens, names),
			A.ended(old, old, tokens, names),
			A.ended("", "\n" + old, tokens, names),
			A.ended("<@app:5> picked", "<@app:5> picked\n<@app:6> other", tokens, names),
			A.ended("plain", "plain\n<@app:5> left with the mouse\n@ai typed", tokens, names),
			A.ended("@ai half", "another text", tokens, names),
			A.ended("```\n@ai in code", "```\n@ai in code\n\n```", tokens, names)
		];
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('@ai new one'), $result[0], 'a line asked long ago is not sent again');
	pg_assert_same(array(), $result[1], 'nor when another line is ended');
	pg_assert_same(array(), $result[2], 'nor on the empty line under it');
	pg_assert_same(array(), $result[3], 'nor when Enter is pressed before it');
	pg_assert_same(array('<@app:5> picked'), $result[4]);
	pg_assert_same(array('<@app:5> left with the mouse'), $result[5], 'a picked tag is still found');
	pg_assert_same(array(), $result[6], 'a line the note does not hold');
	pg_assert_same(array(), $result[7]);
}

function test_workspace_note_ask_wiring()
{
	$ask = pg_test_function_source('ws_note_claude_ask');

	pg_assert_contains('ws_note_asking_text($text, $rows, (string) ($note[\'body\'] ?? \'\'))', $ask);
	pg_assert_contains("note_text = '\" . e(\$text) . \"' AND status NOT IN ('failed', 'cancelled')", $ask, 'the line as written finds its earlier request');

	$main = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('window.PGWsNoteAsk.ended(before, field.value(), assistantTokens(), assistantNames())', $main);
	pg_assert_contains('var before = field.rich.markupBefore();', $main);
	pg_assert_contains("assets/js/workspace_note_ask.js\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace.txt'));
}
