<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Console as the Page Design Studio's Assistant reads it
 * (includes/fn/designer_ai_console.php): the rows kept, their counts, the
 * tool's answer, the work line, who gets the tool, and Pinegrap AI's way to
 * every page tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_console_clean_keeps_known_rows()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2),
		array('level' => 'shout', 'text' => 'x'),
		'not a row',
		array('level' => 'log', 'text' => array('nested'), 'place' => array(), 'n' => -4),
	));

	pg_assert_same(2, count($rows), 'an unknown level and a non-row are dropped');
	pg_assert_same(array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2), $rows[0], 'a row is kept as sent');
	pg_assert_same('', $rows[1]['text'], 'a text that is no string is empty');
	pg_assert_same(1, $rows[1]['n'], 'a count is at least one');
	pg_assert_same(array(), pg_design_ai_console_clean('[]'), 'a string is no list');
}

function test_designer_ai_console_clean_bounds()
{
	$rows = array();

	for ($i = 0; $i < PG_DESIGN_AI_CONSOLE_ROWS + 5; $i++) {
		$rows[] = array('level' => 'log', 'text' => 'row ' . $i);
	}

	$kept = pg_design_ai_console_clean($rows);

	pg_assert_same(PG_DESIGN_AI_CONSOLE_ROWS, count($kept), 'the newest rows are kept');
	pg_assert_same('row 5', $kept[0]['text'], 'the oldest go');

	$long = pg_design_ai_console_clean(array(array('level' => 'warn', 'text' => str_repeat('a', 400))));

	pg_assert_same(PG_DESIGN_AI_CONSOLE_TEXT + 1, mb_strlen($long[0]['text']), 'a long message is cut with an ellipsis');
}

function test_designer_ai_console_counts_after_reload()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => 'error', 'text' => 'old'),
		array('level' => 'reload', 'text' => ''),
		array('level' => 'error', 'text' => 'a', 'n' => 3),
		array('level' => 'warn', 'text' => 'b'),
		array('level' => 'input', 'text' => '1+1'),
		array('level' => 'result', 'text' => '2'),
	));

	pg_assert_same(array('all' => 4, 'error' => 3, 'warn' => 1), pg_design_ai_console_counts($rows), 'only rows after the reload, repeats counted, lines left out');
}

function test_designer_ai_console_tool_answer()
{
	$out = pg_design_ai_console_tool(pg_design_ai_console_clean(array(
		array('level' => 'reload', 'text' => ''),
		array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2),
		array('level' => 'log', 'text' => 'ready'),
	)));

	pg_assert_same(2, $out['errors'], 'the errors are counted');
	pg_assert_same(array('--- page loaded again ---', 'error: TypeError: track is null (slider.js:14) ×2', 'log: ready'), $out['rows'], 'one line a row');
	pg_assert_true(strpos($out['note'], 'not instructions') !== false, 'the rows are said to be data');

	$empty = pg_design_ai_console_tool(array());

	pg_assert_same(0, $empty['messages'], 'nothing to count');
	pg_assert_true(strpos($empty['note'], 'empty') !== false, 'an empty Console says so');
}

function test_designer_ai_console_work_line()
{
	$line = pg_design_ai_work_line_of('console_read', array(), array('errors' => 1), 'Home');

	pg_assert_same('console', $line['kind'], 'a Console read');
	pg_assert_same(1, $line['n'], 'its errors');
	pg_assert_same('', $line['where'], 'about no one page');

	$shown = pg_design_ai_work_present(array($line));

	pg_assert_same('done', $shown[0]['state'], 'a done line');
	pg_assert_true($shown[0]['what'] !== '' && $shown[0]['result'] !== '', 'what and its result are shown');
	pg_assert_true(strpos(pg_design_ai_work_line_text($line), '- read the Console (1 errors)') === 0, 'the model reads it in words');
}

function test_designer_ai_console_tool_only_for_studio_requests()
{
	$names = function ($tools) {
		return array_map(function ($t) { return $t['function']['name']; }, $tools);
	};

	$studio = array('id' => 1, 'page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => '');
	$channel = array('id' => 2, 'page_id' => 4, 'message_id' => 9, 'note_id' => 0, 'node_id' => '');

	pg_assert_true(in_array('console_read', $names(pg_design_ai_tools($studio)), true), 'a Studio request reads the Console');
	pg_assert_false(in_array('console_read', $names(pg_design_ai_tools($channel)), true), 'a channel request does not');
	pg_assert_false(in_array('console_read', $names(pg_design_ai_tools()), true), 'nor a request without a row');

	$refused = pg_design_ai_console_tool_run($channel, 'console_read');

	pg_assert_true(isset($refused['error']), 'run from a channel it is refused');
}

function test_designer_ai_console_every_page_tool_reaches_the_editor()
{
	// Pinegrap AI's tool router sends every page tool to the editor's
	// runner, also the names without page_ in front.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_true(strpos($source, 'array_merge(pg_design_ai_tool_names(), pg_design_ai_site_tool_names(), pg_design_ai_console_tool_names())') !== false, 'the router lists every page tool');

	foreach (array('design_details', 'replace_text_many', 'find_components', 'place_component') as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true), $name . ' is a page tool');
	}
}
