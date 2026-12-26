<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a reading tool's answer that is longer than a step holds
 * (ai_answer_shapes.php): a list keeps whole rows and says how many there
 * are, a record its short fields, a page its outline or the asked element
 * whole, a channel its newest messages; what is left out is said with the
 * "rest" that gives it, and following it reaches every row once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_answer_shapes.php');

function workspace_ai_answer_shapes_rows($count, $long = 60)
{
	$rows = array();

	for ($i = 1; $i <= $count; $i++) {
		$rows[] = array('id' => $i, 'name' => 'Row "' . $i . '" ' . str_repeat('ü', $long));
	}

	return $rows;
}

function test_workspace_ai_answer_shapes_fitting_answer_unchanged()
{
	$fits = array('results' => workspace_ai_answer_shapes_rows(100), 'count' => 100, 'none' => array(), 'map' => (object) array());

	pg_assert_true(ws_ai_answer_length($fits) <= 12000, 'the answer fits');

	foreach (array('search_records', 'read_record', 'read_page', 'read_channel', 'read_canvas') as $tool) {
		pg_assert_same(json_encode($fits), json_encode(ws_ai_answer_shaped($tool, array(), $fits)), $tool . ' is sent as it was');
	}

	// Exactly at the limit, and one character over it.
	$edge = array('text' => str_repeat('a', 12000 - 11));
	pg_assert_same(12000, ws_ai_answer_length($edge), 'at the limit');
	pg_assert_same($edge, ws_ai_answer_shaped('read_record', array(), $edge), 'an answer of the limit is whole');
	$edge['text'] .= 'a';
	pg_assert_true(isset(ws_ai_answer_shaped('read_record', array(), $edge)['left_out']), 'one over it is cut and says so');
}

function test_workspace_ai_answer_shapes_only_reads()
{
	$long = array('results' => workspace_ai_answer_shapes_rows(400));

	// "The same call again" is never said of a tool that writes.
	foreach (array('propose_change', 'draw_canvas', 'edit_live_page', 'page_set', 'answer') as $tool) {
		pg_assert_same($long, ws_ai_answer_shaped($tool, array('rest' => 'results:5'), $long), $tool . ' is left alone');
	}

	$error = array('error' => str_repeat('e', 13000));
	pg_assert_same($error, ws_ai_answer_shaped('read_record', array(), $error), 'an error is left alone');
	pg_assert_same('words', ws_ai_answer_shaped('read_record', array(), 'words'), 'a text is left alone');
}

// Following "rest" gives every row once, each whole.
function test_workspace_ai_answer_shapes_list_reaches_every_row()
{
	$data = array('results' => workspace_ai_answer_shapes_rows(312), 'note' => 'A note.');
	$first = ws_ai_answer_shaped('search_records', array(), $data);

	pg_assert_true(ws_ai_answer_length($first) <= 12000, 'it fits');
	pg_assert_same('A note.', $first['note'], 'the rest of the answer stays');
	$shown = count($first['results']);
	pg_assert_same(array_slice($data['results'], 0, $shown), $first['results'], 'the head, whole rows');
	pg_assert_contains('results: 1 to ' . $shown . ' of 312', implode(' ', $first['left_out']), 'the count is said');
	pg_assert_contains('rest "results:' . ($shown + 1) . '"', implode(' ', $first['left_out']), 'and the way to the next ones');
	pg_assert_same('left_out', array_keys($first)[0], 'before the rows');
	pg_assert_true($shown > 90, 'the room is used (' . $shown . ')');

	$had = $first['results'];
	$rest = 'results:' . ($shown + 1);

	for ($i = 0; ($i < 10) && ($rest !== ''); $i++) {
		$next = ws_ai_answer_shaped('search_records', array('rest' => $rest), $data);
		pg_assert_true(ws_ai_answer_length($next) <= 12000, 'each part fits');
		pg_assert_same(312, $next['part']['of'], 'each says the count');
		$had = array_merge($had, $next['part']['rows']);
		$rest = (string) ($next['part']['next_rest'] ?? '');
	}

	pg_assert_same($data['results'], $had, 'every row once, in order');
}

function test_workspace_ai_answer_shapes_record_keeps_short_fields()
{
	$fields = array('name' => 'Mug', 'price' => 1250);

	foreach (array('details', 'notes', 'description', 'receipt') as $field) {
		$fields[$field] = trim(str_repeat($field . ' words ', 700));
	}

	$fields['brand'] = 'Northfield';
	$data = array('tag' => '<#product:3>', 'fields' => $fields, 'lines' => workspace_ai_answer_shapes_rows(20));
	$out = ws_ai_answer_shaped('read_record', array('type' => 'product', 'id' => 3), $data);

	pg_assert_true(ws_ai_answer_length($out) <= 12000, 'it fits');
	pg_assert_same(array('Mug', 1250, 'Northfield'), array($out['fields']['name'], $out['fields']['price'], $out['fields']['brand']), 'the short fields are whole');
	pg_assert_same($data['lines'], $out['lines'], 'a list shorter than the long texts is whole');
	pg_assert_same(4, count($out['left_out']), 'each cut text is named');
	pg_assert_true(strpos($fields['details'], $out['fields']['details']) === 0, 'the start of the text');

	// The asked field, whole.
	preg_match('/rest "(fields\.details:\d+)"/', implode(' ', $out['left_out']), $rest);
	$more = ws_ai_answer_shaped('read_record', array('rest' => $rest[1]), $data);
	pg_assert_same($fields['details'], $out['fields']['details'] . $more['part']['text'], 'the rest of the text follows its start');
	$whole = ws_ai_answer_shaped('read_record', array('rest' => 'fields.details'), $data);
	pg_assert_same($fields['details'], $whole['part']['text'], 'a field named without a place is read from its start');
	pg_assert_same('Mug', $whole['fields']['name'], 'with the record it belongs to');
}

// Rows of long texts: every row is there, a text is read by its row.
function test_workspace_ai_answer_shapes_rows_of_long_texts()
{
	$layers = array();

	for ($i = 0; $i < 30; $i++) {
		$layers[] = array('id' => 'l' . $i, 'x' => $i, 'markup' => '<g>' . str_repeat('<path d="M' . $i . '"/>', 150) . '</g>');
	}

	$data = array('message_id' => 9, 'version' => 4, 'layers' => $layers);
	$out = ws_ai_answer_shaped('read_canvas', array(), $data);

	pg_assert_true(ws_ai_answer_length($out) <= 12000, 'it fits');
	pg_assert_same(array_column($layers, 'id'), array_column($out['layers'], 'id'), 'every layer is named');
	pg_assert_false(strpos((string) json_encode($out['layers']), '<path') !== false, 'no half markup');
	pg_assert_contains('rest "layers.0.markup"', implode(' ', $out['left_out']), 'the way to one');
	$one = ws_ai_answer_shaped('read_canvas', array('rest' => 'layers.12.markup'), $data);
	pg_assert_same($layers[12]['markup'], $one['part']['text'], 'one is read whole');
	pg_assert_same(4, $one['version'], 'beside the version an edit needs');
	$row = ws_ai_answer_shaped('read_canvas', array('rest' => 'layers.12'), $data);
	pg_assert_same($layers[12], $row['part']['value'], 'and a row by its number');
}

function test_workspace_ai_answer_shapes_wrong_rest_is_said()
{
	$data = array('results' => workspace_ai_answer_shapes_rows(10));

	pg_assert_contains('results', ws_ai_answer_shaped('search_records', array('rest' => 'nothing:4'), $data)['error'], 'the parts there are');
	pg_assert_contains('10 rows', ws_ai_answer_shaped('search_records', array('rest' => 'results:19'), $data)['error'], 'how many there are');
	pg_assert_same(array(), ws_ai_answer_shaped('search_records', array('rest' => ''), array('results' => array()))['results'], 'an empty one asks nothing');

	// A key of its own with a dot in it.
	$dotted = array('cells' => array('E.mail' => str_repeat('m ', 7000)));
	pg_assert_same(8000, ws_ai_answer_shaped('read_record', array('rest' => 'cells.E.mail:6001'), $dotted)['part']['from'] + 1999, 'is found');
}

function test_workspace_ai_answer_shapes_page()
{
	$outline = array('body sd_1');

	for ($i = 1; $i <= 40; $i++) {
		$outline[] = '  section s' . $i . ' "Part ' . $i . '"';

		for ($j = 1; $j <= 8; $j++) {
			$outline[] = '    p s' . $i . '_' . $j . ': ' . str_repeat('word ', 7);
		}
	}

	$page = array('page_id' => 7, 'page_name' => 'home', 'node' => 'sd_1', 'html' => '<body>' . str_repeat('<p>x</p>', 2500), 'css' => '.a{color:red}', 'outline' => implode("\n", $outline), 'note' => 'The HTML was cut. Read one element at a time with node.', 'how_to_change' => str_repeat('Guide. ', 300));
	$out = ws_ai_answer_shaped('read_page', array('page_id' => 7), $page);

	pg_assert_true(ws_ai_answer_length($out) <= 12000, 'it fits');
	pg_assert_false(isset($out['html']), 'no half HTML');
	pg_assert_same($page['how_to_change'], $out['how_to_change'], 'how a page is changed is told');
	pg_assert_same($page['css'], $out['css'], 'the short CSS stays');

	foreach (range(1, 40) as $i) {
		pg_assert_contains('  section s' . $i . ' "Part ' . $i . '"', $out['outline'], 'every section is named');
	}

	foreach (explode("\n", $out['outline']) as $line) {
		pg_assert_true(in_array($line, $outline, true), 'whole lines');
	}

	pg_assert_contains('of 361', implode(' ', $out['left_out']), 'how many elements there are');
	pg_assert_contains('node', implode(' ', $out['left_out']), 'the way to one');

	// The asked element is whole; the page's long CSS waits.
	$node = array('page_id' => 7, 'node' => 's1', 'html' => str_repeat('<p>x</p>', 1100), 'css' => str_repeat(".a{color:red}\n", 700));
	$out = ws_ai_answer_shaped('read_page', array('page_id' => 7, 'node' => 's1'), $node);
	pg_assert_same($node['html'], $out['html'], 'the element is whole');
	pg_assert_false(isset($out['css']), 'the CSS is left out');
	pg_assert_contains('rest "css"', implode(' ', $out['left_out']), 'and the way to it said');
	$css = ws_ai_answer_shaped('read_page', array('page_id' => 7, 'node' => 's1', 'rest' => 'css'), $node);
	pg_assert_same($node['css'], $css['part']['text'], 'the CSS alone');

	// An element with nothing inside it to ask for is read in parts.
	$leaf = array('page_id' => 7, 'node' => 's9', 'html' => str_repeat('word ', 4000), 'css' => '', 'outline' => 'p s9: word', 'note' => 'The HTML was cut. Read one element at a time with node.');
	$out = ws_ai_answer_shaped('read_page', array('page_id' => 7, 'node' => 's9'), $leaf);
	pg_assert_true(strpos($leaf['html'], $out['html']) === 0, 'its start');
	pg_assert_contains('rest "html:', implode(' ', $out['left_out']), 'and the way on');
}

function test_workspace_ai_answer_shapes_channel()
{
	$lines = array();

	for ($i = 1; $i <= 60; $i++) {
		$lines[$i * 10] = '[' . ($i * 10) . ' · Ada] ' . str_repeat('message ', 60);
	}

	$head = array('Channel: #orders', 'Topic: Orders');
	$tail = array('Open tasks of the channel:', '- <#task:1> Pack');
	$short = array_slice($lines, 0, 5, true);

	pg_assert_same(implode("\n", array_merge($head, array('Latest messages (oldest first):'), $short, $tail)), ws_ai_answer_channel($head, $short, $tail), 'a short channel is as it was');

	$text = ws_ai_answer_channel($head, $lines, $tail);
	pg_assert_true(ws_ai_answer_length(array('channel' => $text)) <= 12000, 'it fits');
	pg_assert_contains($lines[600], $text, 'the newest message is there, whole');
	pg_assert_contains('- <#task:1> Pack', $text, 'and the open tasks');
	pg_assert_true((bool) preg_match('/\((\d+) of the 60 messages, the earlier ones, are left out: the same call with rest "before:(\d+)"/', $text, $said), 'the earlier ones are counted');
	$kept = 60 - (int) $said[1];

	$seen = $kept;

	for ($i = 0; ($i < 10) && !empty($said); $i++) {
		$text = ws_ai_answer_channel($head, $lines, $tail, 'before:' . $said[2]);
		$seen += preg_match_all('/^\[\d+ · Ada\]/m', $text);
		preg_match('/\((\d+) of the \d+ messages, the earlier ones, are left out: the same call with rest "before:(\d+)"/', $text, $said);
	}

	pg_assert_same(60, $seen, 'every message is reached once');

	// A long summary, decisions and tasks never push the messages out.
	$long = array_merge($head, array('Latest decisions and notes:'), array_fill(0, 10, '- ' . str_repeat('decided ', 90)));
	$text = ws_ai_answer_channel($long, $lines, array_merge($tail, array_fill(0, 29, '- ' . str_repeat('task ', 40))));
	pg_assert_true(ws_ai_answer_length(array('channel' => $text)) <= 12000, 'it fits');
	pg_assert_true(preg_match_all('/^\[\d+ · Ada\]/m', $text) >= 6, 'messages keep their share');
	pg_assert_contains('rest "decisions"', $text, 'the decisions left out are said');
	pg_assert_contains('rest "tasks"', $text, 'and the tasks');
	pg_assert_same(implode("\n", $long), ws_ai_answer_channel($long, $lines, $tail, 'decisions'), 'the decisions alone');
}

// An element's own outline: it and what is in it, not the rest of the page.
function test_workspace_ai_answer_shapes_outline_within()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	$outline = array();

	foreach (array(array('a', 0), array('b', 1), array('c', 2), array('d', 3), array('e', 1)) as $item) {
		$outline[] = array('id' => $item[0], 'depth' => $item[1]);
	}

	pg_assert_same(array('b', 'c', 'd'), array_column(pg_design_ai_outline_within($outline, 'b'), 'id'), 'the element and its own');
	pg_assert_same(array(0, 1, 2), array_column(pg_design_ai_outline_within($outline, 'b'), 'depth'), 'counted from it');
	pg_assert_same($outline, pg_design_ai_outline_within($outline, ''), 'the page is whole');
}

// The argument is told only where an answer can be long, and changes no
// other word of a tool.
function test_workspace_ai_answer_shapes_rest_is_offered()
{
	$tool = function ($name, $properties) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => 'D', 'parameters' => array('type' => 'object', 'properties' => $properties, 'required' => array())));
	};
	$tools = array($tool('read_record', array('id' => array('type' => 'integer'))), $tool('propose_change', array('id' => array('type' => 'integer'))), $tool('find_text', (object) array()));
	$told = ws_ai_answer_rest_told($tools);

	pg_assert_same(array('id', 'rest'), array_keys((array) $told[0]['function']['parameters']['properties']), 'a reading tool takes rest');
	pg_assert_same($tools[1], $told[1], 'a writing one is as it was');
	pg_assert_same(array('rest'), array_keys((array) $told[2]['function']['parameters']['properties']), 'one without arguments too');
}

function test_workspace_ai_answer_shapes_step_uses_them()
{
	$ai = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('ws_ai_answer_shaped($name, $call[\'args\'], $result)', $ai, 'a step cuts what a tool answered by its shape');
	pg_assert_contains('$tools = ws_ai_answer_rest_told($tools);', $ai, 'and offers the way to the rest');
}
