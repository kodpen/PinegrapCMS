<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a long list in a side read
 * (includes/workspace/ai_side_read_list.php): every row is handed out once
 * with the fields asked for, the notes outlive the rows, the site counts and
 * says which part was looked at, and the same records are not read twice.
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

if (!class_exists('db')) {
	eval('class db { public static $con; }');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_list.php');

// A site of so many products: its list in pages, its record with a text.
function side_read_site($count, &$calls, $slid = false)
{
	return function ($name, $args) use ($count, &$calls, $slid) {
		$calls[] = $name . ' ' . ($args['cursor'] ?? ($args['id'] ?? ''));

		if ($name === 'read_record') {
			return array('tag' => '<#product:' . $args['id'] . '>', 'fields' => array('name' => 'P' . $args['id'], 'full_description' => '<p>Text of <b>' . $args['id'] . '</b></p>' . str_repeat('long ', 200)), 'note' => 'fields holds the fields a change card can set.');
		}

		if (isset($args['id'])) {
			return array('read' => array('id' => $args['id'], 'name' => 'P' . $args['id'], 'empty' => null, 'parts' => array()));
		}

		$from = (int) ($args['cursor'] ?? 0);
		$rows = array();

		// A row that was added meanwhile pushes the last one to the next page.
		for ($i = $from - (($slid && $from) ? 1 : 0); $i < min($count, $from + $args['limit']); $i++) {
			$rows[] = array('id' => $i + 1, 'name' => 'P' . ($i + 1), 'price' => '$1.50', 'price_minor' => 150, 'stock' => array('quantity' => $i, 'note' => ''), 'empty' => null);
		}

		$next = $from + $args['limit'];

		return array('read' => array('data' => $rows, 'next_cursor' => ($next < $count) ? (string) $next : '')) + ($from ? array() : array('total' => $count));
	};
}

function test_a_list_first_tells_its_fields()
{
	$aside = array('messages' => array());
	$calls = array();
	$told = ws_side_read_list_open(side_read_site(123, $calls), $aside, array(), 'read_site', array('kind' => 'products'), time() + 60);
	pg_assert_same(array('id', 'name', 'price', 'stock.quantity'), array_keys($told['fields']), 'an amount once, in words');
	pg_assert_same(array('stock.note', 'empty'), $told['never_filled']);
	pg_assert_same('full_description', $told['more_fields'], 'what comes when it is named, and not the words about the record');
	pg_assert_same('parts: read_site with its id', $told['only_in_the_single_record']);
	pg_assert_contains('from more_fields too', $told['now']);
	pg_assert_same('123', $told['in_all']);
	pg_assert_true(!isset($aside['list']), 'nothing is on the way yet');

	$told = ws_side_read_list_open(side_read_site(123, $calls), $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('name', 'colour')), time() + 60);
	pg_assert_same('colour', $told['no_such_field']);

	// A list that fits is given at once and counted.
	$told = ws_side_read_list_open(side_read_site(9, $calls), $aside, array(), 'read_site', array('kind' => 'products'), time() + 60);
	pg_assert_same(9, count($told['rows']));
	pg_assert_same('full_description: call this list again with these in fields', $told['more_fields']);
	pg_assert_true(!isset($told['rows'][0]['price_minor']), 'an amount once');
	pg_assert_same(9, count($aside['read']['products']));
}

function test_every_row_is_handed_out_once_and_counted()
{
	foreach (array(false, true) as $slid) {
		$aside = array('messages' => array('system', 'question'));
		$calls = array();
		$seen = array();
		$read = side_read_site(123, $calls, $slid);
		$told = ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('quantity')), time() + 60);
		pg_assert_same(array('id' => '1', 'is' => 'P1', 'stock.quantity' => 0), $told['rows'][0], 'the id, the name and the field, by its last name');

		for ($turn = 0; isset($told['rows']) && ($turn < 9); $turn++) {
			pg_assert_true(count($told['rows']) <= WS_SIDE_READ_ROWS);
			$seen = array_merge($seen, array_column($told['rows'], 'id'));
			$told = ws_side_read_noted($read, $aside, array('found' => array(array('id' => $told['rows'][1]['id'], 'note' => 'odd'))), 5, time() + 60);
		}

		pg_assert_same(range(1, 123), array_map('intval', $seen));
		pg_assert_same('All 123 products were looked at. Read of each: stock.quantity, nothing else.', $told['done']);
		pg_assert_same(2, count($aside['found']));
		pg_assert_same(123, count($aside['read']['products']));
	}
}

function test_a_list_ends_at_its_limit_its_time_or_when_enough_is_known()
{
	$calls = array();
	$read = side_read_site(500, $calls);
	$open = function ($args) use ($read, &$aside) {
		$aside = array('messages' => array());

		return ws_side_read_list_open($read, $aside, array(), 'read_site', $args + array('kind' => 'products', 'fields' => 'name'), time() + 60);
	};

	pg_assert_same(50, count($open(array('limit' => 50))['rows']));
	pg_assert_same('The 50 products asked for were looked at. Read of each: name, nothing else.', ws_side_read_noted($read, $aside, array('found' => array()), 5, time() + 60)['done']);

	$told = $open(array('skip' => 60));
	pg_assert_same('61', $told['rows'][0]['id'], 'the rows passed over');
	pg_assert_same('Only a part was looked at: numbers 61 to 135 of 500 products. Read of each: name, nothing else.', ws_side_read_noted($read, $aside, array('found' => array()), 1, time() + 60)['done'], 'one call is kept for the summary');

	$open(array());
	pg_assert_contains('75 of 500 products, as the rest could not change the answer', ws_side_read_noted($read, $aside, array('found' => array(), 'enough' => true), 5, time() + 60)['done']);

	// Rows handed out and never noted do not count as looked at.
	$open(array());
	$list = $aside['list'];
	ws_side_read_list_close($aside, $list);
	pg_assert_true(empty($aside['read']));
	pg_assert_same(0, $aside['lists'][0]['looked']);

	// So neither does the end of the list, where the last rows were on the table.
	$aside = array('messages' => array());
	$short = side_read_site(123, $calls);
	ws_side_read_list_open($short, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('name')), time() + 60);
	ws_side_read_noted($short, $aside, array('found' => array()), 5, time() + 60);
	pg_assert_same('all', $aside['list']['end']);
	ws_side_read_list_close($aside, $aside['list']);
	pg_assert_same('Only a part was looked at: 75 of 123 products. Read of each: name, nothing else.', ws_side_read_looked($aside['lists'][0]));
	pg_assert_same(false, $aside['lists'][0]['whole']);

	// A page that fails ends the list with what was read.
	$aside = array('messages' => array());
	$fails = function ($name, $args) use ($read) {
		return isset($args['cursor']) ? array('error' => 'It failed.') : $read($name, $args);
	};
	pg_assert_same(50, count(ws_side_read_list_open($fails, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('name')), time() + 60)['rows']));
	pg_assert_same('Only a part was looked at: 50 of 500 products, as the next could not be read (It failed.). Read of each: name, nothing else.', ws_side_read_noted($fails, $aside, array('found' => array()), 5, time() + 60)['done']);

	pg_assert_same(array('error' => 'No.'), ws_side_read_list_open(function () {
		return array('error' => 'No.');
	}, $aside, array(), 'read_module', array('kind' => 'invoices'), time() + 60));
	pg_assert_same(array('read' => array('link' => 'x')), ws_side_read_list_open(function () {
		return array('read' => array('link' => 'x'));
	}, $aside, array(), 'read_module', array('kind' => 'meeting_link'), time() + 60), 'a kind that is no list');
}

function test_a_long_text_is_cut_and_said_to_be()
{
	$calls = array();
	$aside = array('messages' => array());
	$told = ws_side_read_list_open(side_read_site(60, $calls), $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('full_description')), time() + 60);
	pg_assert_contains('Text of 1 long', $told['rows'][0]['full_description'], 'no markup');
	pg_assert_contains('…[cut, 1009 characters in all]', $told['rows'][0]['full_description']);
	pg_assert_same('[pictures: 1]', ws_side_read_cell('<p><img src="a.png"></p>'));
	pg_assert_same('5 < 6 & 7', ws_side_read_cell('<i>5 &lt; 6 &amp; 7</i>'));
	pg_assert_same('[{"name":"A"}]', ws_side_read_cell(array(array('name' => 'A', 'code' => ''))));
	pg_assert_same(false, ws_side_read_cell(false));
}

function test_a_note_counts_only_for_a_record_that_was_shown()
{
	$calls = array();
	$read = side_read_site(60, $calls);
	$aside = array('messages' => array());
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('name')), time() + 60);

	// Written in the same turn as the read, before a row was seen.
	pg_assert_same(0, ws_side_read_noted($read, $aside, array('found' => array(array('id' => 1, 'note' => 'x'))), 5, time() + 60, true)['kept']);
	pg_assert_true(isset($aside['list']), 'the rows stay');

	$told = ws_side_read_noted($read, $aside, array('found' => array(array('id' => 1, 'note' => 'one'), array('id' => '<#product:2>', 'note' => 'two'), array('id' => 'P3', 'note' => 'three'), array('id' => 999, 'note' => 'made up'), 'x')), 5, time() + 60);
	pg_assert_same(3, $told['kept']);
	pg_assert_same('999, ?', $told['not_among_the_rows_shown']);
	pg_assert_same(array('products:1', 'products:2', 'products:3'), array_keys($aside['found']));

	// Records read one by one, before the conversation is folded.
	$aside = array('messages' => array(array('content' => 's'), array('content' => 'q'), array('content' => 'rows')), 'read' => array('pages' => array('7')));
	pg_assert_same(1, ws_side_read_noted($read, $aside, array('found' => array(array('id' => '7', 'note' => 'no title')), 'remarks' => 'All are in English.'), 5, time() + 60)['kept']);
	$folded = ws_side_read_begun($aside);
	pg_assert_same(3, count($folded['messages']));
	pg_assert_contains('- 7: no title', $folded['messages'][2]['content']);
	pg_assert_contains('All are in English.', $folded['messages'][2]['content']);
}

function test_the_same_records_are_not_read_twice()
{
	$calls = array();
	$read = side_read_site(500, $calls);
	$done = function ($list) {
		return array(array('question' => 'q', 'told' => 'The first result.', 'lists' => array($list + array('key' => 'read_site{"kind":"products"}', 'from' => 0))));
	};
	$args = array('kind' => 'products', 'fields' => array('name'));
	$aside = array('messages' => array());
	pg_assert_same(array('same' => 'The first result.'), ws_side_read_list_open($read, $aside, $done(array('looked' => 500, 'whole' => true)), 'read_site', $args, time() + 60));
	pg_assert_same(array('same' => 'The first result.'), ws_side_read_list_open($read, $aside, $done(array('looked' => 100, 'whole' => false)), 'read_site', $args + array('limit' => 50), time() + 60));

	$told = ws_side_read_list_open($read, $aside, $done(array('looked' => 100, 'whole' => false)), 'read_site', $args, time() + 60);
	pg_assert_same('101', $told['rows'][0]['id'], 'it goes on behind the ones looked at');

	$aside = array('messages' => array());
	pg_assert_true(isset(ws_side_read_list_open($read, $aside, $done(array('looked' => 500, 'whole' => true)), 'read_site', $args + array('state' => 'draft'), time() + 60)['rows']), 'another list is another list');

	$state = array('asides_done' => $done(array('looked' => 500, 'whole' => true)));
	pg_assert_same(array('read_already' => 'The first result.'), ws_side_read_open(array(), $state, array('question' => 'q')));
}

function test_the_result_says_the_counts_the_part_and_the_rest()
{
	$found = array();

	for ($i = 1; $i <= 400; $i++) {
		$found[] = array('id' => (string) $i, 'is' => 'P' . $i, 'note' => 'no description');
	}

	$list = array('kind' => 'products', 'from' => 0, 'looked' => 450, 'total' => 500, 'want' => 0, 'end' => 'turns', 'whole' => false);
	$told = ws_side_read_told('Many lack a text.', '', array('products' => 450), false, array('lists' => array($list), 'found' => $found));
	pg_assert_contains('450 products read. 400 noted. Only a part was looked at: 450 of 500 products.', $told);
	pg_assert_contains('Say in the first words of your answer which part that is, and offer the rest: a new side read that passes over the first 450.', $told);
	pg_assert_contains('- 1 (P1): no description', $told);
	pg_assert_true((bool) preg_match('/(\d+) of the 400 noted did not fit here/', $told, $part));
	pg_assert_same(400 - substr_count($told, '): no description'), (int) $part[1]);
	pg_assert_true(mb_strlen($told) < WS_SIDE_READ_SUMMARY + 1200);

	$told = ws_side_read_told('', 'the model did not answer', array('products' => 450), false, array('lists' => array($list), 'found' => array_slice($found, 0, 2)));
	pg_assert_contains('did not finish: the model did not answer', $told);
	pg_assert_contains('- 2 (P2): no description', $told, 'what was noted is not lost');
}

function test_the_reader_has_no_cursor_and_its_own_note_tool()
{
	$tools = ws_side_read_reader_tools(array(array('type' => 'function', 'function' => array('name' => 'read_site', 'parameters' => array('type' => 'object', 'properties' => array('kind' => array(), 'cursor' => array(), 'limit' => array()))))));
	pg_assert_same(array('kind', 'limit', 'fields', 'skip'), array_keys($tools[0]['function']['parameters']['properties']));
	pg_assert_same('note_found', $tools[1]['function']['name']);
	pg_assert_true(!in_array('note_found', ws_ai_tool_names(), true), 'the request has no such tool');

	// Only the reader's row asks for whole pages, and only a counting route is asked to count.
	$query = array();
	$run = function ($asked) use (&$query) {
		$query = $asked;

		return array('status' => 200, 'body' => array('page' => array('total' => 7)));
	};
	pg_assert_same(7, ws_side_read_whole($run, array('limit' => 50), array(array('name' => 'include_count')))['total']);
	pg_assert_same(array('limit' => 50, 'include_count' => '1'), $query);
	ws_side_read_whole($run, array('limit' => 50, 'cursor' => 'x'), array(array('name' => 'include_count')));
	pg_assert_same(array('limit' => 50, 'cursor' => 'x'), $query);
}

/**
 * A side read from its opening to its summary, the model's turns scripted
 * (helpers/side_read_run.php).
 *
 * @return array|null null when PHP cannot be started again
 */
function side_read_scripted($question, $turns, $asides = 1, $count = 121, $no_total = false, $guest = false, $long = 0, $judged_by = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	$run = base64_encode((string) json_encode(array('question' => $question, 'turns' => $turns, 'asides' => $asides, 'count' => $count, 'no_total' => $no_total, 'guest' => $guest, 'long' => $long, 'judged_by' => $judged_by)));
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/side_read_run.php') . ' ' . $run . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the script ran: ' . (is_array($got) ? '' : implode("\n", array_slice($lines, 0, 8))));

	return is_array($got) ? $got : null;
}

// The reader took the short description first; the warranty stands in the
// full one and in the details.
function test_a_list_is_gone_through_again_for_fields_not_read_yet()
{
	$products = function ($more = array()) {
		return array(array('read_site', $more + array('kind' => 'products')));
	};
	$note = function ($found = array(), $remarks = '') {
		return array(array('note_found', array('found' => $found, 'remarks' => $remarks)));
	};
	$long = $products(array('fields' => '["full_description","details","meta_description","meta_keywords"]'));

	$got = side_read_scripted('Which products speak of a warranty in full_description, details, short_description, meta_description or meta_keywords?', array(
		$products(),
		$products(array('fields' => array('short_description'))),
		$note(array(array('id' => '41', 'note' => 'short text says nothing'))),
		$long,
		$note(array(), 'The other fields were not read yet.'),
		$long,
		$note(array(array('id' => 41, 'note' => 'warranty, two years'), array('id' => 42, 'note' => 'warranty, two years'), array('id' => 43, 'note' => 'warranty, 1 year'))),
		$note(),
		$products(array('limit' => 3, 'fields' => array('name'))),
		$products(array('fields' => 'details, short_description')),
		'Three products speak of a warranty.',
	));

	if (!$got) { return; }

	pg_assert_same('full_description, details, meta_description, meta_keywords, short_description', $got['told'][0]['the_question_names'] ?? '', 'the sheet points to them');
	pg_assert_contains('First call note_found for what you have.', $got['told'][3]['error']);
	pg_assert_contains('call the list again with the fields you still need', $got['told'][3]['error'], 'and what comes then');
	pg_assert_contains('for other fields call the list again', $got['told'][2]['now'], 'the last rows');
	pg_assert_same('All 121 products were looked at. Read of each: short_description, nothing else.', $got['told'][4]['done']);

	// The second pass, its fields written as JSON text.
	pg_assert_same(75, count($got['told'][5]['rows'] ?? array()));
	pg_assert_contains('two years of warranty', $got['told'][5]['rows'][40]['full_description'] ?? '');
	pg_assert_same('Warranty: 1 year', $got['told'][5]['rows'][42]['details'] ?? '');
	pg_assert_same(46, count($got['told'][6]['rows'] ?? array()));
	pg_assert_contains('All 121 products were looked at. Read of each: full_description, details, meta_description, meta_keywords, nothing else.', $got['told'][7]['done'] ?? '');

	// A pass with nothing new is refused: a row's name came with it, and each field was read once.
	pg_assert_contains('You went through this list already', $got['told'][8]['error'] ?? '');
	pg_assert_contains('You went through this list already', $got['told'][9]['error'] ?? '');
	pg_assert_same(0, $got['left']);
	pg_assert_same(11, $got['turns']);

	$end = $got['messages'][0];
	pg_assert_contains('121 products read. 3 noted.', $end);
	pg_assert_contains('Read of each: short_description, nothing else.', $end);
	pg_assert_contains('- 41 (CGB-76): short text says nothing; warranty, two years', $end, 'the first note is not lost');
	pg_assert_contains('- 43 (CGB-78): warranty, 1 year', $end);
}

// Every pass must bring a new field, and all share the request's calls.
function test_passes_of_a_list_end_with_the_calls_of_the_request()
{
	$turns = array();

	foreach (array('short_description', 'price', 'details', 'full_description', 'meta_description', 'meta_keywords') as $field) {
		$turns[] = array(array('read_site', array('kind' => 'products', 'fields' => array($field))));
		$turns[] = array(array('note_found', array('found' => array())));
		$turns[] = array(array('note_found', array('found' => array())));
	}

	$got = side_read_scripted('Read all.', array_merge(array_slice($turns, 0, WS_SIDE_READ_TURNS - 1), array('Nothing found.')));

	if (!$got) { return; }

	pg_assert_same(WS_SIDE_READ_TURNS, $got['turns']);
	pg_assert_same(0, $got['left']);
	pg_assert_contains('Only a part was looked at: 75 of 121 products. Read of each: full_description, nothing else.', $got['messages'][0]);
}

function test_a_second_side_read_reads_other_fields_and_not_the_same()
{
	$pass = function ($field) {
		return array(array(array('read_site', array('kind' => 'products', 'fields' => array($field)))), array(array('note_found', array('found' => array()))), 'Nothing.');
	};

	$got = side_read_scripted('Which speak of a warranty?', array_merge($pass('short_description'), $pass('details'), array_slice($pass('short_description'), 0, 1)), 3, 60);

	if (!$got) { return; }

	pg_assert_contains('Read of each: details, nothing else.', $got['messages'][1]);
	pg_assert_contains('gone through in this request already', $got['messages'][2]);
	pg_assert_contains('Read of each: short_description, nothing else.', $got['messages'][2]);
	pg_assert_same(0, $got['left']);
}

function test_fields_and_passes_are_told_apart()
{
	foreach (array('["a","b.c"]', 'a, b.c', array('a', ' b.c', 'a'), array('["a"', '"b.c"]')) as $given) {
		pg_assert_same(array('a', 'b.c'), ws_side_read_fields_asked($given));
	}

	pg_assert_same(array(), ws_side_read_fields_asked(null));

	$pass = array('key' => 'k', 'from' => 0, 'looked' => 100, 'whole' => false, 'fields' => array('a'));
	pg_assert_same(array($pass), ws_side_read_passes(array($pass), 'k', 99));
	pg_assert_same(array(), ws_side_read_passes(array($pass), 'k', 100), 'the rows behind it');
	pg_assert_same(array(), ws_side_read_passes(array($pass), 'other', 0));
	pg_assert_same(array(), ws_side_read_passes(array($pass), 'k', 0, true), 'it did not reach the end');
	pg_assert_same(array('b'), ws_side_read_unread(array('a', 'b'), array($pass)));
	pg_assert_same(array(), ws_side_read_unread(array('a', 'b'), array($pass, array('fields' => array('b')) + $pass)));
	pg_assert_same(array(), ws_side_read_unread(array('b'), array(array_diff_key($pass, array('fields' => 1)))), 'kept before its fields were');

	pg_assert_same('details, price', ws_side_read_named('Give id, name, price and details.', array('id', 'name', 'price', 'stock.quantity'), array('details', 'tail')));
	pg_assert_same('', ws_side_read_named('Give the price.', array('price'), array('details')), 'nothing that would be overlooked');
}

// A reader that saw its own calls without the rows took its right notes back:
// the conversation begins again after each part, with what the site keeps.
function test_the_conversation_begins_again_after_each_part()
{
	$notes = array();

	for ($id = 1; $id <= 22; $id++) {
		$notes[] = array('id' => (string) $id, 'note' => '$1.50, NL', 'yes' => ($id > 4));
	}

	$list = array(array('read_site', array('kind' => 'products', 'fields' => array('price', 'details'))));
	$note = function ($found, $more = array()) {
		return array(array('note_found', array('found' => $found) + $more));
	};
	$got = side_read_scripted('Which are over 500 dollars?', array(
		$list,
		$note($notes),
		$note(array(array('id' => 80, 'note' => 'odd', 'yes' => true)), array('remarks' => 'The first 75 rows were not visible to me; disregard those notes.')),
		$list,
		'Eighteen are, and one more. Please do not rely on the notes.',
	), 1, 100);

	if (!$got) { return; }

	// The conversation of the last rows: the question, what is kept, the rows.
	pg_assert_same(3, count($got['turns_seen'][2]));
	pg_assert_same(array('system', 'user', 'user'), array_column($got['turns_seen'][2], 0), 'no call stands there');
	pg_assert_contains('- 22 (CGB-57) yes: $1.50, NL', $got['turns_seen'][2][2][1]);
	pg_assert_contains('"looked_at_before_these":75', $got['turns_seen'][2][2][1]);
	pg_assert_same(false, strpos($got['turns_seen'][2][2][1], '"id":"75"'), 'the rows before are gone');

	// The end of the list the same way, and a refused second read after it.
	pg_assert_same(3, count($got['turns_seen'][3]));
	pg_assert_contains('All 100 products were looked at.', $got['turns_seen'][3][2][1]);
	pg_assert_contains('19 are among those the question asks for (yes) and 4 are not (no)', $got['turns_seen'][3][2][1]);
	pg_assert_contains('You went through this list already', $got['told'][3]['error']);

	foreach ($got['turns_seen'] as $turn) {
		foreach ($turn as $message) {
			pg_assert_same(0, preg_match('/take them back|no longer see|They stand/', $message[1]), 'no word that asks for trust');
		}
	}

	// The request: the site's count and list, and not the reader's doubt in a remark.
	$end = $got['messages'][0];
	pg_assert_contains('Of the records noted 19 are among those the question asks for (yes) and 4 are not (no).', $end);
	pg_assert_same(false, strpos($end, 'disregard'), 'a remark on its own reading stays behind');
	pg_assert_true(strpos($end, '- 80 (CGB-115) yes: odd') < strpos($end, "The reader's words:"));
	pg_assert_true(strpos($end, '- 80 (CGB-115) yes: odd') < strpos($end, '- 1 (CGB-36) no: $1.50, NL'), 'those asked for first');
	pg_assert_contains('not from what the reader says of its own reading', $end);
}

// "Which never mention it": the exceptions are noted, the site counts the rest.
function test_the_site_counts_the_rows_that_were_not_noted()
{
	$calls = array();
	$read = side_read_site(123, $calls);
	$aside = array('messages' => array());
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('name')), time() + 60);
	ws_side_read_noted($read, $aside, array('found' => array(array('id' => 41, 'note' => 'speaks of it', 'yes' => false)), 'rest' => 'in_the_answer'), 5, time() + 60);
	ws_side_read_noted($read, $aside, array('found' => array(array('id' => 90, 'note' => 'speaks of it', 'yes' => false)), 'rest' => 'in_the_answer'), 5, time() + 60);
	pg_assert_same(' Of the records noted 121 are among those the question asks for (yes) and 2 are not (no).', ws_side_read_counted($aside['found']));
	list($lines, $more) = ws_side_read_notes_told($aside['found'], 6000);
	pg_assert_same(0, $more, 'all fit without a note');
	pg_assert_contains("- 1 (P1) yes\n", $lines);
	pg_assert_contains('- 41 (P41) no: speaks of it', $lines);

	// A later pass that finds it in another field changes the word.
	$aside['lists'][] = $aside['lists'][0];
	ws_side_read_noted($read, $aside, array('found' => array(array('id' => 7, 'note' => 'in the details', 'yes' => false))), 5, time() + 60);
	pg_assert_same(false, $aside['found']['products:7']['yes']);
	pg_assert_same('in the details', $aside['found']['products:7']['note']);

	// Without rows on the table, or for rows not seen yet, rest says nothing.
	$before = count($aside['found']);
	ws_side_read_noted($read, $aside, array('found' => array(), 'rest' => 'in_the_answer'), 5, time() + 60);
	pg_assert_same($before, count($aside['found']));
	pg_assert_same('', ws_side_read_counted(array(array('id' => '1', 'note' => 'x'))));
	pg_assert_contains('; of 1 it was not said', ws_side_read_counted(array(array('yes' => true), array('note' => 'x'))));
}

// Products of which a few speak of a guarantee; the details are filled in three.
function side_read_guarantee_site($count, &$calls)
{
	return function ($name, $args) use ($count, &$calls) {
		$calls[] = $name;
		$text = function ($id) {
			return 'A wall calendar for the year, printed on thick paper, number ' . $id . '.';
		};

		if ($name === 'read_record') {
			return array('fields' => array('full_description' => $text($args['id']), 'details' => in_array((int) $args['id'], array(5, 90, 91), true) ? '<p>A gift basket packed by hand,</p> <p>with a guarantee on everything that is in it.</p>' : '',
				'image' => '/files/' . str_repeat('a-long-name-of-a-picture-', 4) . '.jpg', 'code' => 'C' . $args['id']));
		}

		if (isset($args['id'])) {
			return array('error' => 'not by id');
		}

		$from = (int) ($args['cursor'] ?? 0);
		$rows = array();

		for ($id = $from + 1; $id <= min($count, $from + $args['limit']); $id++) {
			$rows[] = array('id' => $id, 'name' => 'P' . $id, 'short_description' => 'Our calendar with room for notes beside every day of the month.', 'price' => '$1.50');
		}

		return array('read' => array('data' => $rows, 'next_cursor' => ($from + $args['limit'] < $count) ? (string) ($from + $args['limit']) : ''), 'total' => $count);
	};
}

function side_read_guarantee_open($count, &$aside, &$calls, $fields = array('full_description'))
{
	$aside = array('messages' => array());
	$read = side_read_guarantee_site($count, $calls);
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => $fields), time() + 60);

	return $read;
}

function test_a_rest_that_marks_most_rows_as_the_answer_is_asked_about_before_it_is_written()
{
	$calls = array();
	$aside = array();
	$rest = function ($is, $found = array()) {
		return array('found' => $found, 'rest' => $is);
	};
	$read = side_read_guarantee_open(200, $aside, $calls);
	$told = ws_side_read_noted($read, $aside, array('remarks' => 'None of them speaks of it.') + $rest('in_the_answer', array(array('id' => '5', 'note' => 'guarantee', 'yes' => true))), 9, time() + 60);
	pg_assert_contains('each of the 74 rows', $told['now']);
	pg_assert_same(1, $told['kept'], 'the notes themselves are kept');
	pg_assert_same(true, count($told['rows']) >= 1 && count($told['rows']) <= 3);
	pg_assert_same(false, in_array('5', array_column($told['rows'], 'id'), true));
	pg_assert_contains('A wall calendar', $told['rows'][0]['full_description']);
	pg_assert_same(true, mb_strlen((string) json_encode($told)) < 4500, 'not the rows of the whole table');
	pg_assert_same(array('products:5'), array_keys($aside['found']), 'nothing marked yet');
	pg_assert_same(0, $aside['list']['looked']);

	// Taken back: marked the other way, and the next part comes.
	$told = ws_side_read_noted($read, $aside, $rest('not_in_the_answer'), 8, time() + 60);
	pg_assert_same('76', $told['rows'][0]['id']);
	pg_assert_same(' Of the records noted 1 are among those the question asks for (yes) and 74 are not (no).', ws_side_read_counted($aside['found']));

	// Wrong once more in the next part: asked there too; confirmed, never again.
	$told = ws_side_read_noted($read, $aside, $rest('in_the_answer'), 7, time() + 60);
	pg_assert_contains('each of the 75 rows', $told['now']);
	$told = ws_side_read_noted($read, $aside, $rest('in_the_answer'), 6, time() + 60);
	pg_assert_same('151', $told['rows'][0]['id']);
	$told = ws_side_read_noted($read, $aside, $rest('in_the_answer'), 5, time() + 60);
	pg_assert_contains('All 200 products were looked at', $told['done']);
	pg_assert_same(' Of the records noted 1 are among those the question asks for (yes) and 74 are not (no).', ws_side_read_counted($aside['found']), 'beside a yes of its own, noted in an earlier part, the others are not counted');

	// Without one a confirmed rest is written, and not asked about again.
	$read = side_read_guarantee_open(200, $aside, $calls);
	pg_assert_contains('each of the 75 rows', ws_side_read_noted($read, $aside, $rest('in_the_answer'), 9, time() + 60)['now']);

	foreach (array('76', '151', '') as $index => $next) {
		$told = ws_side_read_noted($read, $aside, $rest('in_the_answer'), 8 - $index, time() + 60);
		pg_assert_same($next, $told['rows'][0]['id'] ?? '');
	}

	pg_assert_contains(' 200 are among those', ws_side_read_counted($aside['found']));
}

// A question that asks two things at once ("look at all of them, name those
// that...") makes every row "one of those the question asks for".
function test_a_rest_beside_a_yes_of_its_own_is_never_told_as_the_answer()
{
	$calls = array();
	$aside = array();
	$in = array('rest' => 'in_the_answer');
	$note = function ($id, $yes) {
		return array('id' => (string) $id, 'note' => '"with a guarantee"', 'yes' => $yes);
	};

	// Confirmed when asked, or with no call left to ask: the rows stay unmarked.
	foreach (array(9, 2) as $left) {
		$read = side_read_guarantee_open(75, $aside, $calls);
		$told = ws_side_read_noted($read, $aside, $in + array('found' => array($note(5, true), $note(9, true))), $left, time() + 60);

		if ($left > 3) {
			pg_assert_contains('You noted 2 with yes yourself', $told['now']);
			$told = ws_side_read_noted($read, $aside, $in + array('found' => array()), $left - 1, time() + 60);
		}

		pg_assert_contains('All 75 products', $told['done']);
		pg_assert_same(2, count($aside['found']), 'left ' . $left);
		$aside['unnoted'] = ws_side_read_unnoted($aside);
		$told = ws_side_read_told('Two do.', '', array('products' => 75), false, $aside);
		pg_assert_contains(' 2 are among those the question asks for (yes) and 0 are not (no).', $told);
		pg_assert_contains('73 have no note', $told);
		pg_assert_contains('the answer is the records with a yes of their own', $told);
	}

	// An exception noted as a no shows what the rest means; a part mostly noted too.
	$read = side_read_guarantee_open(75, $aside, $calls);
	ws_side_read_noted($read, $aside, $in + array('found' => array($note(5, true), $note(9, false))), 2, time() + 60);
	pg_assert_contains(' 74 are among those', ws_side_read_counted($aside['found']));
	pg_assert_same(false, strpos(ws_side_read_told('x', '', array('products' => 75), false, $aside), 'yes of their own'));
	$read = side_read_guarantee_open(75, $aside, $calls);
	ws_side_read_noted($read, $aside, $in + array('found' => array_map(function ($id) use ($note) { return $note($id, true); }, range(1, 40))), 9, time() + 60);
	pg_assert_contains(' 75 are among those', ws_side_read_counted($aside['found']));
}

// In a later pass a row the rest marked keeps its earlier note, which is no
// word of the reader's about this pass.
function test_a_row_the_rest_marked_is_no_note_of_the_readers_own()
{
	$calls = array();
	$aside = array();
	$read = side_read_guarantee_open(150, $aside, $calls);
	$yes = function ($id) { return array(array('id' => (string) $id, 'note' => 'guarantee', 'yes' => true)); };
	ws_side_read_noted($read, $aside, array('found' => $yes(5), 'rest' => 'not_in_the_answer'), 9, time() + 60);
	ws_side_read_noted($read, $aside, array('found' => $yes(90), 'rest' => 'not_in_the_answer'), 8, time() + 60);
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('details')), time() + 60);
	ws_side_read_noted($read, $aside, array('found' => $yes(9), 'rest' => 'not_in_the_answer'), 7, time() + 60);
	pg_assert_same(false, $aside['found']['products:5']['yes']);
	ws_side_read_noted($read, $aside, array('found' => array(), 'rest' => 'in_the_answer'), 2, time() + 60);
	pg_assert_same(true, !empty($aside['rest_left']));
	pg_assert_contains(' 2 are among those', ws_side_read_counted($aside['found']), 'what the first pass found stands');
}

function test_a_question_that_asks_two_things_goes_through_the_loop()
{
	$note = function ($found, $rest) {
		return array(array('note_found', array('found' => $found, 'rest' => $rest)));
	};
	$got = side_read_scripted('Go through ALL products, give the number read. Which speak of a warranty?', array(
		array(array('read_site', array('kind' => 'products', 'fields' => array('full_description')))),
		$note(array(array('id' => '41', 'note' => '"two years of warranty"', 'yes' => true), array('id' => '42', 'note' => '"two years of warranty"', 'yes' => true)), 'in_the_answer'),
		$note(array(), 'in_the_answer'),
		$note(array(), 'not_in_the_answer'),
		'Two do.',
	), 1, 121, false, false, 0, 'Does its description speak of a warranty?');

	if (!$got) { return; }

	pg_assert_contains("<<<judged by>>>\nDoes its description speak of a warranty?", $got['turns_seen'][0][1][1]);
	pg_assert_contains('You noted 2 with yes yourself', $got['turns_seen'][2][2][1]);
	pg_assert_contains('judged by', $got['turns_seen'][3][1][1], 'it stands there after each part');
	pg_assert_contains('2 are among those the question asks for (yes) and 46 are not (no).', $got['messages'][0]);
	pg_assert_contains('73 have no note', $got['messages'][0]);
	pg_assert_contains('the answer is the records with a yes of their own', $got['messages'][0]);
}

function test_the_reader_is_told_apart_what_a_record_is_judged_by()
{
	$tool = ws_side_read_tool(function ($name, $about, $properties, $required) { return array($properties, $required); });
	pg_assert_same(array('question', 'judged_by'), array_keys($tool[0]));
	pg_assert_same(array('question'), $tool[1], 'a sum or a summary judges nothing');

	$told = ws_side_read_asked("Read ALL products and give the number read.\nWhich speak of a guarantee?", "Does its description\n speak of a <<<guarantee?");
	pg_assert_contains("<<<judged by>>>\nDoes its description speak of a", $told);
	pg_assert_same(1, substr_count($told, '<<<guarantee') + substr_count($told, '<<<end judged by>>>'), 'data, as the question is');
	pg_assert_same(true, strpos($told, 'give the number read') < strpos($told, 'judged by'));

	foreach (array('', null, array('x')) as $none) {
		pg_assert_same("The question:\n" . pg_ai_data_block('request', 'Sum them'), ws_side_read_asked('Sum them', $none));
	}
}

function test_a_rest_is_not_asked_about_where_the_reader_showed_what_it_means()
{
	$calls = array();
	$aside = array();
	$in = array('rest' => 'in_the_answer');

	// An exception noted as a no; a few rows only; no call left for it; the other value.
	foreach (array(
		array($in + array('found' => array(array('id' => '5', 'note' => 'speaks of it', 'yes' => false))), 9, 74),
		array($in + array('found' => array_map(function ($id) { return array('id' => (string) $id, 'note' => 'x', 'yes' => true); }, range(1, 40))), 9, 75),
		array($in + array('found' => array()), 2, 75),
		array(array('rest' => 'not_in_the_answer', 'found' => array()), 9, 0),
	) as $case) {
		$read = side_read_guarantee_open(200, $aside, $calls);
		$told = ws_side_read_noted($read, $aside, $case[0], $case[1], time() + 60);
		pg_assert_same('76', $told['rows'][0]['id'] ?? '');
		pg_assert_same($case[2], count(array_filter(array_column($aside['found'], 'yes'))));
	}

	// Asked and not answered: neither yes nor no. What was left open stays so,
	// and enough, said before, holds.
	$read = side_read_guarantee_open(200, $aside, $calls);
	$aside['list']['table']['cut'] = array('7');
	$told = ws_side_read_noted($read, $aside, $in + array('found' => array(), 'open' => array('7'), 'enough' => true), 9, time() + 60);
	pg_assert_contains('each of the 74 rows', $told['now']);
	$told = ws_side_read_noted($read, $aside, $in + array('found' => array()), 1, time() + 60);
	pg_assert_same(false, isset($aside['found']['products:7']));
	pg_assert_same(74, count($aside['found']));
	pg_assert_contains('as the rest could not change the answer', $told['done']);

	$read = side_read_guarantee_open(75, $aside, $calls);
	ws_side_read_noted($read, $aside, $in + array('found' => array()), 9, time() + 60);
	$told = ws_side_read_noted($read, $aside, array('found' => array()), 8, time() + 60);
	pg_assert_contains('All 75 products', $told['done']);
	pg_assert_same(75, count(ws_side_read_unnoted($aside)));
}

function test_the_question_about_the_rest_goes_through_the_loop()
{
	$rest = function ($is) {
		return array(array('note_found', array('found' => array(), 'rest' => $is)));
	};
	$got = side_read_scripted('Which have a price?', array(
		array(array('read_site', array('kind' => 'products', 'fields' => array('price')))),
		$rest('in_the_answer'),
		$rest('not_in_the_answer'),
		'None.',
	), 1, 60);

	if (!$got) { return; }

	pg_assert_same(3, count($got['turns_seen'][2]), 'the conversation begins again with the question alone');
	pg_assert_contains('each of the 60 rows', $got['turns_seen'][2][2][1]);
	pg_assert_contains('0 are among those the question asks for (yes) and 60 are not (no).', $got['messages'][0]);
}

function test_the_request_is_told_which_filled_texts_were_not_read()
{
	$calls = array();
	$aside = array();
	$none = array('found' => array(), 'rest' => 'not_in_the_answer');
	$read = side_read_guarantee_open(100, $aside, $calls);
	ws_side_read_noted($read, $aside, $none, 9, time() + 60);
	$done = ws_side_read_noted($read, $aside, $none, 8, time() + 60);
	pg_assert_same(101, count(array_keys($calls, 'read_record', true)), 'one for the names of the fields and one a row: none is read for the texts alone');
	pg_assert_same(false, strpos((string) json_encode($done), 'details'), 'the reader is not sent through the list again');
	$told = ws_side_read_told('None.', '', array('products' => 100), false, $aside);
	pg_assert_contains('short_description (100 of 100), details (3 of 100)', $told);
	pg_assert_same(false, strpos($told, 'image ('), 'an address of a file is no text');

	// Read in a later pass, it is not told; nor where no text was read at all.
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('details', 'short_description')), time() + 60);
	ws_side_read_noted($read, $aside, $none, 7, time() + 60);
	ws_side_read_noted($read, $aside, $none, 6, time() + 60);
	pg_assert_same('', ws_side_read_texts_left($aside['lists']));

	$read = side_read_guarantee_open(20, $aside, $calls, array('price', 'code'));
	ws_side_read_noted($read, $aside, $none, 9, time() + 60);
	pg_assert_same('', ws_side_read_texts_left($aside['lists']));
}

// Two calls of one turn: the second was written before the next rows came.
function test_a_second_note_of_a_turn_does_not_pass_over_the_next_rows()
{
	$note = array('note_found', array('found' => array(), 'rest' => 'not_in_the_answer'));
	$got = side_read_scripted('Which have a price?', array(
		array(array('read_site', array('kind' => 'products', 'fields' => array('price')))),
		array($note, $note),
		array($note),
		'All.',
	), 1, 100);

	if (!$got) { return; }

	pg_assert_contains('"id":"76"', $got['turns_seen'][2][2][1], 'the next rows are on the table');
	pg_assert_contains('100 are not (no)', $got['messages'][0]);
}

// Findings written as plain words are no remark: they reach the request.
function test_findings_in_plain_words_are_kept()
{
	$got = side_read_scripted('Which have a price?', array(array(array('read_site', array('kind' => 'products', 'fields' => array('price')))), 'Number 4 has the lowest.', 'Number 4.'), 1, 20);

	if (!$got) { return; }

	pg_assert_contains('Number 4 has the lowest.', $got['turns_seen'][2][2][1]);
	pg_assert_contains('Number 4 has the lowest.', $got['messages'][0]);
}

// Twelve at once: the others are named with the rows, and stand first in the next pass.
function test_fields_after_the_twelfth_are_told_and_read_in_a_second_pass()
{
	$first = array('name', 'price', 'short_description', 'a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9', 'a10', 'refund_status', 'notes');
	$read = function ($name, $args) use ($first) {
		return array('read' => array('data' => array(array('id' => 1) + array_fill_keys($first, 'x')), 'next_cursor' => ''));
	};
	$aside = array('messages' => array());
	$open = function () use ($read, &$aside, $first) {
		return ws_side_read_list_open($read, $aside, array(), 'read_module', array('kind' => 'things', 'fields' => $first), time() + 60);
	};

	// A list that tells no total writes no warning.
	$warned = array();
	set_error_handler(function ($level, $text) use (&$warned) {
		$warned[] = $text;

		return true;
	});
	$told = $open();
	restore_error_handler();
	pg_assert_same(array(), $warned);
	pg_assert_true(!array_key_exists('in_all', $told));

	pg_assert_same('a10', array_slice(array_keys($told['rows'][0]), -1)[0]);
	pg_assert_contains('refund_status, notes', $told['left_out_fields'], 'the name is not counted: each row brings it');
	pg_assert_contains('12 fields at a time', $told['left_out_fields']);

	// The rows are put away, so the end of the pass says it again.
	$done = ws_side_read_noted($read, $aside, array('found' => array()), 5, time() + 60);
	pg_assert_same('refund_status, notes', $done['not_read_yet']);

	// The same call again reads what was left out, first.
	$told = $open();
	pg_assert_same(array('id', 'is', 'refund_status', 'notes'), array_keys($told['rows'][0]), 'and not the twelve again');
	pg_assert_true(!isset($told['left_out_fields']));
	$done = ws_side_read_noted($read, $aside, array('found' => array()), 5, time() + 60);
	pg_assert_true(!isset($done['not_read_yet']));
	pg_assert_contains('You went through this list already', $open()['error']);
}

// A site of so many orders, each sent to an address without a postal code, the
// second one nowhere; $guest: somebody outside the team reads the answer.
function side_read_orders($count, &$asked, $guest = false)
{
	return function ($name, $args) use ($count, &$asked, $guest) {
		$asked[] = array($name) + $args;

		if ($name === 'read_record') {
			return array('tag' => '<#order:' . $args['id'] . '>', 'fields' => array('po_number' => ''), 'total' => '$1.50');
		}

		if (isset($args['id'])) {
			return array('read' => array('id' => $args['id'], 'order_number' => '9', 'items' => array(), 'shipments' => array()));
		}

		$rows = array();
		$from = (int) ($args['cursor'] ?? 0);
		$to = min($count, $from + $args['limit']);

		for ($i = $from; $i < $to; $i++) {
			$row = array('id' => 900 - $i, 'order_number' => (string) (5000 - $i), 'status' => 'complete', 'totals' => array('total' => '$1.50'), 'placed_at' => '2026-12-01', 'placed_at_unix' => 1790000000);

			if (!$guest) {
				$row['billing_address'] = array('city' => 'Izmir', 'zip' => '35000');
				$row += in_array('delivery_addresses', explode(',', (string) ($args['fields'] ?? '')), true)
					? array('delivery_addresses' => ($i === 1) ? array() : array(array('id' => 7, 'line_1' => 'Secret Lane 5', 'line_2' => '', 'district' => 'Konak', 'city' => 'Izmir', 'state' => '', 'zip' => '', 'country' => 'TR'))) : array();
			}

			$rows[] = $row;
		}

		return array('read' => array('data' => $rows, 'next_cursor' => ($to < $count) ? (string) $to : ''), 'total' => $count) + ($guest ? array('note' => WS_SIDE_READ_OUTSIDE) : array());
	};
}

function test_a_list_of_orders_brings_the_delivery_address_when_it_is_named()
{
	$asked = array();
	$read = side_read_orders(60, $asked);
	$aside = array('messages' => array());
	$open = function ($args) use ($read, &$aside) {
		return ws_side_read_list_open($read, $aside, array(), 'read_site', $args + array('kind' => 'orders'), time() + 60);
	};

	$told = $open(array());
	pg_assert_same('filled in 49 of 50, each with line_1, district, city, state, zip, country', $told['fields']['delivery_addresses'], 'its parts by name');
	pg_assert_same(false, strpos(json_encode($told), 'Secret Lane'), 'no address in the sheet');
	pg_assert_same('items, shipments: read_site with its id', $told['only_in_the_single_record']);
	pg_assert_same('po_number', $told['more_fields'], 'not a total the list has');
	pg_assert_true(!isset($told['fields']['placed_at_unix']));

	// Named by a part of it too; every page is asked for it, no record is opened.
	$asked = array();
	$told = $open(array('limit' => 55, 'fields' => 'delivery_addresses.zip'));
	pg_assert_same(array('line_1' => 'Secret Lane 5', 'district' => 'Konak', 'city' => 'Izmir', 'state' => '', 'zip' => '', 'country' => 'TR'), $told['rows'][0]['delivery_addresses'], 'the missing part is there and empty');
	pg_assert_same('(no delivery address is kept, a billing address alone)', $told['rows'][1]['delivery_addresses']);
	pg_assert_same('(no delivery address is kept, nor a billing address)', ws_side_read_addresses(array(), array('city' => ' ', 'zip' => null)));
	pg_assert_same(55, count($told['rows']));
	pg_assert_contains('never the address itself', $told['now']);
	pg_assert_same(array('delivery_addresses'), array_values(array_unique(array_column($asked, 'fields'))));
	pg_assert_same(array('read_site'), array_values(array_unique(array_column($asked, 0))));

	// The rows are put away; the ids stay, the addresses do not.
	$done = ws_side_read_noted($read, $aside, array('found' => array(array('id' => '900', 'note' => 'postal code missing'))), 5, time() + 60);
	pg_assert_same('900 (5000) to 846 (4946)', $done['ids_to_open_one'], 'an order by its number too, as the notes name it');
	pg_assert_same(false, strpos(json_encode($aside), 'Secret Lane'));
	$end = ws_side_read_told('One order has no postal code.', '', array('orders' => 55), false, $aside);
	pg_assert_contains('- <#order:900> number 5000: postal code missing', $end);
	pg_assert_contains('Read of each: delivery_addresses, nothing else.', $end);
	pg_assert_contains('Their ids: 900 (5000) to 846 (4946)', ws_side_read_begun(array('messages' => array(array(), array())) + $aside)['messages'][2]['content']);

	// Other fields: the list is not asked for the addresses, nor told how to note them.
	$asked = array();
	$aside = array('messages' => array());
	$told = $open(array('fields' => array('totals.total')));
	pg_assert_same(false, strpos($told['now'], 'address'));
	pg_assert_same(1, count(array_column($asked, 'fields')), 'the first page alone, for the sheet');

	// A few orders come at once, without the addresses but with their name.
	$asked = array();
	$few = side_read_orders(3, $asked);
	$aside = array('messages' => array());
	$told = ws_side_read_list_open($few, $aside, array(), 'read_site', array('kind' => 'orders', 'status' => 'complete'), time() + 60);
	pg_assert_same(3, count($told['rows'] ?? array()));
	pg_assert_true(!isset($told['rows'][0]['delivery_addresses']));
	pg_assert_contains('delivery_addresses, po_number: call this list again', $told['more_fields']);
}

function test_a_guests_side_read_says_that_an_address_is_kept_and_not_given()
{
	$asked = array();
	$aside = array('messages' => array());
	$told = ws_side_read_list_open(side_read_orders(60, $asked, true), $aside, array(), 'read_site', array('kind' => 'orders', 'fields' => array('delivery_addresses', 'billing_address.zip', 'colour')), time() + 60);
	pg_assert_same('colour', $told['no_such_field']);
	pg_assert_same('delivery_addresses, billing_address.zip', $told['not_given_here']);
	pg_assert_contains('kept by the site but not given here', $told['note']);
	pg_assert_true(!isset($told['fields']['delivery_addresses']));
	pg_assert_same('(not given here)', ws_side_read_addresses(null));

	// The words for who writes the answer reach the request, not the reader.
	$got = side_read_scripted('Which have no price?', array(array(array('read_site', array('kind' => 'products', 'fields' => array('price')))), array(array('note_found', array('found' => array()))), 'None.'), 1, 20, false, true);

	if (!$got) { return; }

	pg_assert_contains('kept by the site but not given here', $got['told'][0]['note']);
	pg_assert_same(false, strpos(json_encode($got['told']), 'End the answer'));
	pg_assert_contains('Somebody outside the team reads this answer', $got['messages'][0]);
	pg_assert_contains('End the answer with this sentence: "In our own talk."', $got['messages'][0]);
}

function test_the_ids_of_a_list_are_told_in_runs()
{
	$ids = function ($ids, $looked = null) {
		return ws_side_read_ids_told(array('ids' => array_fill_keys($ids, ''), 'looked' => $looked ?? count($ids)));
	};
	pg_assert_same('9 to 7, 5, 3 to 4', $ids(array(9, 8, 7, 5, 3, 4)));
	pg_assert_same('5, 3 to 4', $ids(array(9, 8, 7, 5, 3, 4), 3), 'only those looked at');
	pg_assert_same('', $ids(array('row 1', 'row 2')));
	pg_assert_same('', $ids(array(1, 2), 0));
	$long = $ids(range(1000, 3000, 2));
	pg_assert_true((bool) preg_match('/ and (\d+) more$/', $long, $more) && (mb_strlen($long) < WS_SIDE_READ_IDS + 20));
	pg_assert_same(1001, (int) $more[1] + substr_count($long, ',') + 1);
}

function test_an_order_sent_to_many_addresses_shows_them_whole()
{
	$one = array('id' => 1, 'line_1' => 'A', 'line_2' => 'B', 'district' => '', 'city' => 'C', 'state' => '', 'zip' => '1', 'country' => 'TR');
	$told = ws_side_read_addresses(array($one, $one));
	pg_assert_same(array_diff_key($one, array('id' => 1)), $told[1]);
	$told = ws_side_read_addresses(array_fill(0, 23, $one));
	pg_assert_same('and 3 more addresses, not shown', $told[20]);
}

// What is written for who speaks to the person is not told to the reader.
function test_a_side_read_is_not_given_the_words_for_an_ordinary_caller()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
	pg_assert_contains('Read them with read_record', ws_ai_reads_texts_left_out('products', false));
	pg_assert_same('', ws_ai_reads_texts_left_out('products', false, true), 'the list brings them');
	pg_assert_same('', ws_ai_reads_texts_left_out('product_groups', false, true));
	pg_assert_contains('read_record', ws_ai_reads_texts_left_out('products', true, true), 'one product read by its id');

	$left = array('cancelled' => array('page' => array('total' => 2)));
	pg_assert_contains('Tell the person', ws_ai_reads_left_out_note($left, array()));
	$told = ws_ai_reads_left_out_note($left, array(), true);
	pg_assert_contains('2 cancelled orders are not listed', $told);
	pg_assert_contains('Say so in the summary', $told);
	pg_assert_same(false, strpos($told, 'the person'));

	$tool = function ($name, $about, $properties, $required = array()) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $about, 'parameters' => array('properties' => $properties)));
	};
	$tools = ws_side_read_reader_tools(ws_ai_reads_tools($tool, array('orders')));
	pg_assert_same(false, strpos($tools[0]['function']['description'], '_minor'));
	pg_assert_contains('tell it as it is written. Nothing is changed.', $tools[0]['function']['description']);
	pg_assert_same(array('price' => '$1.50', 'at' => '2026', 'left_unix' => 5), ws_side_read_lean(array('price' => '$1.50', 'price_minor' => 150, 'at' => '2026', 'at_unix' => 1, 'left_unix' => 5)));

	$query = array();
	$run = function ($asked) use (&$query) {
		$query = $asked;

		return array('status' => 200, 'body' => array());
	};
	ws_side_read_whole($run, array('limit' => 5), array(), 'delivery_addresses');
	pg_assert_same('delivery_addresses', $query['fields']);
	ws_side_read_whole($run, array('limit' => 5), array(), array('status'));
	pg_assert_true(!isset($query['fields']), 'only what the list gives by name');
}

// A text cut in a list: how many, and which when not all, until each is read whole.
function test_a_side_read_says_how_many_texts_it_saw_cut()
{
	$read = function ($name, $args) {
		$rows = array();

		for ($id = 1; $id <= 5; $id++) {
			$rows[] = array('id' => $id, 'text' => str_repeat('word ', ($id < 3) ? 100 : 10));
		}

		return array('read' => array('order' => 'last added first', 'data' => $rows, 'next_cursor' => ''));
	};
	$aside = array('messages' => array());
	$open = function ($fields) use ($read, &$aside) {
		return ws_side_read_list_open($read, $aside, array(), 'read_module', array('kind' => 'things', 'fields' => $fields), time() + 60);
	};

	pg_assert_same('last added first', $open('nothing')['order'], 'the sheet says the order');
	pg_assert_same('last added first', $open('text')['order']);
	$done = ws_side_read_noted($read, $aside, array('found' => array()), 5, time() + 60);
	pg_assert_contains('In 2 of them a text goes on after the 400 characters that were read', $done['done']);
	pg_assert_same('1 to 2', $done['ids_with_a_cut_text']);

	ws_side_read_uncut($aside, 'read_module', array('kind' => 'things', 'id' => 1));
	pg_assert_contains('In 1 of them', ws_side_read_looked($aside['lists'][0]));
	ws_side_read_uncut($aside, 'read_module', array('kind' => 'others', 'id' => 2));
	ws_side_read_uncut($aside, 'read_module', array('kind' => 'things', 'id' => '2'));
	pg_assert_same(false, strpos(ws_side_read_looked($aside['lists'][0]), 'goes on'), 'read whole one by one');
	pg_assert_same(false, ws_side_read_is_cut(array('a' => 'x', 'b' => array('y'), 'c' => 3)));
}

// A record opened whole after its row was noted "to be read": it is noted
// anew before the summary, and the full text does not stay in the conversation.
function test_a_record_opened_whole_is_noted_anew()
{
	$note = function ($found, $more = array()) {
		return array(array('note_found', array('found' => $found) + $more));
	};
	$got = side_read_scripted('Which never speak of a warranty?', array(
		array(array('read_site', array('kind' => 'products', 'fields' => array('short_description')))),
		$note(array(array('id' => 41, 'note' => 'cut, to be read whole', 'yes' => true), array('id' => 3, 'note' => 'nothing', 'yes' => true))),
		array(array('read_record', array('type' => 'product', 'id' => 41)), array('read_record', array('type' => 'product', 'id' => 999))),
		array(array('read_site', array('kind' => 'pages'))),
		$note(array(array('id' => 41, 'note' => 'two years', 'yes' => false))),
		'One of the two.',
	), 1, 20 + 30);

	if (!$got) { return; }

	$asked = end($got['turns_seen'][3])[1];
	pg_assert_contains('Call note_found with what each record you opened says now', $asked);
	pg_assert_contains('First call note_found', $got['told'][4]['error'], 'nothing else is read before that');
	pg_assert_contains('Call note_found with what each record', end($got['turns_seen'][4])[1], 'and it is asked for again');

	$left = $got['turns_seen'][5];
	pg_assert_same(3, count($left), 'the conversation begins again');
	pg_assert_contains('- 41 (CGB-76) no: two years', $left[2][1]);
	pg_assert_same(false, strpos(json_encode($left), 'to be read whole'));
	pg_assert_same(false, strpos(json_encode($left), 'A mug of clay'), 'without the full text');

	$end = $got['messages'][0];
	pg_assert_contains('Of the records noted 1 are among those the question asks for (yes) and 1 are not (no).', $end);
	pg_assert_contains('leave none out by a rule of your own', $end);
	pg_assert_contains('48 have no note: they were looked at, and the reader had nothing to say of them.', $end);
	pg_assert_contains('Looked at, without a note: 1 (CGB-36), 2 (CGB-37), 4 (CGB-39)', $end);
}

function test_no_record_is_opened_without_a_call_to_note_it()
{
	$calls = array();
	$read = side_read_site(60, $calls);
	$aside = array('messages' => array());
	$args = array('type' => 'product', 'id' => 5);
	pg_assert_true(!isset(ws_side_read_run($read, $aside, array(), 'read_record', $args, time() + 60, 1)['error']), 'a read of no list is not held up');
	pg_assert_true(empty($aside['opened']));

	$aside = array('messages' => array(), 'lists' => array(array('kind' => 'products', 'type' => 'product', 'looked' => 9, 'ids' => array(5 => 'P5'))));
	pg_assert_contains('no call left to note', ws_side_read_run($read, $aside, array(), 'read_record', $args, time() + 60, 1)['error']);
	pg_assert_true(!isset(ws_side_read_run($read, $aside, array(), 'read_record', $args, time() + 60, 2)['error']));
	pg_assert_same(array('products:5' => true), $aside['opened']);

	// A record of no list gone through waits for nothing.
	unset($aside['opened']);
	ws_side_read_opened($aside, 'read_record', array('type' => 'page', 'id' => 5));
	ws_side_read_opened($aside, 'read_record', array('type' => 'product', 'id' => 6));
	pg_assert_true(empty($aside['opened']));
	ws_side_read_opened($aside, 'read_site', array('kind' => 'products', 'id' => 5));
	pg_assert_same(array('products:5' => true), $aside['opened']);
}

function test_the_rows_without_a_note_are_named_as_far_as_they_fit()
{
	$list = array('kind' => 'products', 'from' => 0, 'looked' => 400, 'total' => 400, 'want' => 0, 'end' => 'all', 'whole' => true);
	$aside = array('lists' => array($list + array('ids' => array_combine(range(1, 400), array_map(function ($id) {
		return 'Product ' . $id;
	}, range(1, 400))))), 'found' => array('products:1' => array('id' => '1', 'is' => 'Product 1', 'note' => 'x', 'yes' => false)));
	$aside['unnoted'] = ws_side_read_unnoted($aside);
	pg_assert_same(399, count($aside['unnoted']));

	$told = ws_side_read_told('None.', '', array('products' => 400), false, $aside);
	pg_assert_contains('399 have no note', $told);
	pg_assert_true((bool) preg_match('/ and (\\d+) more/', $told, $more));
	pg_assert_same(399 - (int) $more[1], substr_count($told, '(Product ') - 1);
	pg_assert_true(mb_strlen($told) < WS_SIDE_READ_SUMMARY + WS_SIDE_READ_UNNOTED + 1200);
	pg_assert_same(false, strpos($told, 'by a rule of your own'), 'none has a yes');

	// Without any note there is nothing to tell them apart from.
	pg_assert_same(false, strpos(ws_side_read_told('None.', '', array('products' => 400), false, array('found' => array()) + $aside), 'have no note'));
}

// Orders as a side read keeps them: the id of one is the number of another.
function side_read_numbered_orders($rest = array())
{
	$read = function ($name, $args) {
		$rows = array();

		foreach (array(1055 => '1750', 1040 => '1749', 1018 => '1055', 1007 => '1748') as $id => $number) {
			$rows[] = array('id' => $id, 'order_number' => $number, 'total' => '$9.00');
		}

		return array('read' => array('data' => $rows, 'next_cursor' => ''), 'total' => 4);
	};
	$aside = array('messages' => array());
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'orders', 'fields' => array('total')), time() + 60);
	ws_side_read_noted($read, $aside, $rest + array('found' => array(array('id' => '1750', 'note' => 'large', 'yes' => true), array('id' => '<#order:1040>', 'note' => 'late', 'yes' => false))), 5, time() + 60);

	return $aside;
}

function test_an_order_is_named_by_its_tag_and_its_number()
{
	$aside = side_read_numbered_orders();
	list($lines) = ws_side_read_notes_told($aside['found'], 6000);
	pg_assert_same("- <#order:1055> number 1750, yes: large\n- <#order:1040> number 1749, no: late", $lines);

	$aside['unnoted'] = ws_side_read_unnoted($aside);
	pg_assert_same(array('<#order:1018> number 1055', '<#order:1007> number 1748'), $aside['unnoted']);

	$told = ws_side_read_told('Two.', '', array('orders' => 4), false, $aside);
	pg_assert_contains('Looked at, without a note: <#order:1018> number 1055, <#order:1007> number 1748', $told);
	pg_assert_contains('never put a number into a tag', $told);
}

function test_the_other_kinds_with_a_number_have_their_tag_and_a_name_costs_none()
{
	foreach (array('invoices' => 'invoice', 'quotes' => 'erp_quote', 'waybills' => 'waybill', 'receipts' => 'receipt') as $kind => $type) {
		pg_assert_same('<#' . $type . ':7> number 12', ws_side_read_row_named($kind, '7', '12'));
		pg_assert_same('<#' . $type . ':7>', ws_side_read_row_named($kind, '7', ''), 'a draft has no number');
	}

	pg_assert_same('<#invoice:7> number INV-12', ws_side_read_row_named('invoices', '7', 'INV-12'));
	pg_assert_same('41 (CGB-76)', ws_side_read_row_named('products', '41', 'CGB-76'));
	pg_assert_same('<#product:41> (1750)', ws_side_read_row_named('products', '41', '1750'), 'a name that reads as an id');
	pg_assert_same('7 (12)', ws_side_read_row_named('returns', '7', '12'), 'a kind without a tag');
	pg_assert_same('row 3', ws_side_read_row_named('orders', 'row 3', ''));
	pg_assert_same('7', ws_side_read_row_named('', '7', ''));
	pg_assert_same(false, strpos(ws_side_read_told('x', '', array(), false, array('found' => array(array('id' => '41', 'is' => 'CGB-76', 'note' => 'x')))), 'into a tag'), 'nothing is said of tags where none stands');
}

// Noted once two lists were gone through: the tag is that of the record's own list.
function test_a_note_after_two_lists_has_the_kind_of_its_own_record()
{
	$aside = side_read_numbered_orders();
	$aside['lists'][] = array('kind' => 'products', 'ids' => array('41' => '500', '1040' => 'P')) + $aside['lists'][0];
	$read = function () { return array(); };
	ws_side_read_noted($read, $aside, array('found' => array(array('id' => '1055', 'note' => 'opened', 'yes' => true), array('id' => '41', 'note' => 'y', 'yes' => true), array('id' => '1040', 'note' => 'which', 'yes' => true))), 5, time() + 60);
	list($lines) = ws_side_read_notes_told($aside['found'], 6000);
	pg_assert_contains('- <#order:1055> number 1750, yes: large; opened', $lines);
	pg_assert_contains('- <#product:41> (500), yes: y', $lines);
	pg_assert_same(false, strpos($lines, '<#product:1040>'), 'an id of both lists gets no tag');
}

// The orders looked at are kept with the side read's result, for a tag that
// holds a number in the answer all the same.
function test_the_orders_looked_at_are_kept_for_the_answer()
{
	$aside = side_read_numbered_orders();
	pg_assert_same(array(1055 => '1750', 1040 => '1749', 1018 => '1055', 1007 => '1748'), ws_side_read_order_numbers($aside));
	$aside['lists'][0]['kind'] = 'returns';
	pg_assert_same(array(), ws_side_read_order_numbers($aside));
}

// What the rest is stands in words that name the answer, so "true" cannot be
// said of the wrong thing; a value of another kind says nothing.
function test_the_rest_is_said_in_words()
{
	$rest = ws_side_read_note_tool()['function']['parameters']['properties']['rest'];
	pg_assert_same('string', $rest['type']);
	pg_assert_same(array('in_the_answer', 'not_in_the_answer'), $rest['enum']);
	pg_assert_contains('lack', $rest['description'], 'a question for what is missing is spelt out');

	foreach (array('in_the_answer' => true, ' Not_in_the_answer ' => false, 'maybe' => null, '' => null, 'true' => true, 'false' => false) as $said => $is) {
		pg_assert_same($is, ws_side_read_rest((string) $said), $said);
	}

	pg_assert_same(true, ws_side_read_rest(true), 'a model that keeps to the earlier form');
	pg_assert_same(null, ws_side_read_rest(array('in_the_answer')));

	$aside = side_read_numbered_orders(array('rest' => 'not_in_the_answer'));
	pg_assert_same(false, $aside['found']['orders:1007']['yes']);
}

function test_a_rest_lost_at_the_end_of_the_remarks_counts()
{
	$lost = "None names a keyword.</remarks>\n<parameter name=\"rest\">";
	$aside = side_read_numbered_orders(array('remarks' => $lost . 'true'));
	pg_assert_same(true, $aside['found']['orders:1007']['yes']);
	pg_assert_same(array('None names a keyword.'), $aside['remarks'], 'without the markup');

	$aside = side_read_numbered_orders(array('remarks' => $lost . "not_in_the_answer</parameter>\n<parameter name=\"enough\">true</parameter>\n</invoke>"));
	pg_assert_same(false, $aside['found']['orders:1007']['yes']);
	pg_assert_same(array('None names a keyword.'), $aside['remarks']);

	// The value given in its place goes before the lost one.
	$aside = side_read_numbered_orders(array('rest' => 'not_in_the_answer', 'remarks' => $lost . 'true'));
	pg_assert_same(false, $aside['found']['orders:1007']['yes']);

	pg_assert_same(array('text' => 'All fine.', 'given' => array('rest' => 'in_the_answer', 'enough' => 'true')), ws_side_read_remark('All fine.</remarks><parameter name="rest">in_the_answer</parameter><parameter name="enough">true'));
	pg_assert_same(array('text' => 'All fine.', 'given' => array()), ws_side_read_remark('All fine.</remarks>'));

	pg_assert_same(array('text' => 'It reads </parameter> inside.', 'given' => array('rest' => 'false')), ws_side_read_remark('It reads </parameter> inside.</remarks><parameter name="rest">false'));

	// Only what ends the remarks: words of a record in the middle say nothing.
	foreach (array('Its text reads <parameter name="rest">true</parameter> and goes on.', 'The rest is true', 'A <b>bold</b> word', '') as $text) {
		pg_assert_same(array('text' => $text, 'given' => array()), ws_side_read_remark($text));
	}
}

function test_a_row_marked_by_the_rest_is_told_as_looked_at()
{
	$aside = side_read_numbered_orders(array('rest' => 'not_in_the_answer'));
	list($lines) = ws_side_read_notes_told($aside['found'], 6000);
	pg_assert_contains('- <#order:1007> number 1748, looked at, no', $lines);
	pg_assert_contains('- <#order:1040> number 1749, no: late', $lines);

	$told = ws_side_read_told('One.', '', array('orders' => 4), false, $aside + array('unnoted' => ws_side_read_unnoted($aside)));
	pg_assert_contains('2 of them stand without words of their own: each was looked at and judged with the others like it.', $told);
	pg_assert_same(false, strpos($told, 'have no note'));
	pg_assert_same(false, strpos(ws_side_read_told('One.', '', array('orders' => 4), false, side_read_numbered_orders()), 'without words of their own'));
}

// A site whose products have a long text, the warranty at its end in some;
// product 9 cannot be read by its id once its row was shown.
function side_read_long_site($count, &$calls)
{
	return function ($name, $args) use ($count, &$calls) {
		$text = function ($id) {
			return str_repeat('clay ', 100) . ((($id % 2) === 0) ? 'warranty of two years' : 'no more');
		};

		if (isset($args['id'])) {
			$calls[] = $name . ' ' . $args['id'];

			if (((int) $args['id'] === 9) && (($name !== 'read_record') || (count(array_keys($calls, 'read_record 9', true)) > 1))) {
				return array('error' => 'gone');
			}

			return ($name === 'read_record')
				? array('fields' => array('name' => 'P' . $args['id'], 'full_description' => $text($args['id'])))
				: array('read' => array('id' => $args['id'], 'name' => 'P' . $args['id'], 'text' => $text($args['id'])));
		}

		$from = (int) ($args['cursor'] ?? 0);
		$rows = array();

		for ($id = $from + 1; $id <= min($count, $from + $args['limit']); $id++) {
			$rows[] = array('id' => $id, 'name' => 'P' . $id, 'text' => $text($id), 'short' => 'mug');
		}

		return array('read' => array('data' => $rows, 'next_cursor' => ($from + $args['limit'] < $count) ? (string) ($from + $args['limit']) : ''), 'total' => $count);
	};
}

function test_a_row_left_open_is_shown_whole_after_the_last_rows()
{
	foreach (array(array('read_module', 'things', 'text', 'read_module'), array('read_site', 'products', 'full_description', 'read_record')) as $of) {
		$calls = array();
		$aside = array('messages' => array());
		$read = side_read_long_site(80, $calls);
		$told = ws_side_read_list_open($read, $aside, array(), $of[0], array('kind' => $of[1], 'fields' => array($of[2])), time() + 60);
		pg_assert_contains('put the id in open', $told['now']);

		// The second is noted from its first words and left open: the yes waits.
		$told = ws_side_read_noted($read, $aside, array('found' => array(array('id' => '3', 'note' => 'cut', 'yes' => false)), 'open' => array('2', '<#product:3>', 'P9', '500'), 'rest' => 'not_in_the_answer'), 6, time() + 60);
		pg_assert_same('76', $told['rows'][0]['id'], 'the next rows come first');
		pg_assert_same(false, isset($aside['found'][$of[1] . ':2']), 'not marked by the rest');
		pg_assert_same(false, isset($aside['found'][$of[1] . ':3']['yes']));
		pg_assert_same(false, $aside['found'][$of[1] . ':4']['yes']);

		$told = ws_side_read_noted($read, $aside, array('found' => array(), 'rest' => 'not_in_the_answer'), 5, time() + 60);
		pg_assert_same(array('2', '3'), array_column($told['rows'], 'id'));
		pg_assert_contains('warranty of two years', $told['rows'][0][$of[2]]);
		pg_assert_contains('texts whole', $told['now']);
		pg_assert_true(in_array($of[3] . ' 9', $calls, true), 'the third could not be read');

		$told = ws_side_read_noted($read, $aside, array('found' => array(array('id' => '2', 'note' => 'two years', 'yes' => true)), 'rest' => 'not_in_the_answer'), 4, time() + 60);
		pg_assert_contains('All 80 ' . $of[1] . ' were looked at', $told['done']);
		pg_assert_contains('In 78 of them a text goes on', $told['done']);
		pg_assert_contains('1 of them was not judged', $told['done']);
		pg_assert_same(true, $aside['found'][$of[1] . ':2']['yes']);
		pg_assert_same(false, $aside['found'][$of[1] . ':3']['yes'], 'the rest marks what was open too');
		pg_assert_same(79, count($aside['found']));
		pg_assert_same(array('9 (P9)'), ws_side_read_unjudged($aside));
		pg_assert_same(array(), ws_side_read_unnoted($aside), 'and is not told as one without a note');

		$end = ws_side_read_told('One.', '', array($of[1] => 80), false, $aside + array('unnoted' => array(), 'unjudged' => ws_side_read_unjudged($aside)));
		pg_assert_contains('was not read to its end (say so in your answer): 9 (P9)', $end);
	}
}

function test_rows_left_open_are_shown_within_the_calls_and_the_most()
{
	$calls = array();
	$aside = array('messages' => array());
	$read = side_read_long_site(75, $calls);
	$open = function () use ($read, &$aside) {
		$aside = array('messages' => array());
		ws_side_read_list_open($read, $aside, array(), 'read_module', array('kind' => 'things', 'fields' => 'text'), time() + 60);
	};

	// No call to note them: they are told, not counted as a no.
	$open();
	$told = ws_side_read_noted($read, $aside, array('found' => array(), 'open' => array('2', '4'), 'rest' => 'not_in_the_answer'), 1, time() + 60);
	pg_assert_contains('2 of them were not judged', $told['done']);
	pg_assert_same(73, count($aside['found']));
	pg_assert_same(array('2 (P2)', '4 (P4)'), ws_side_read_unjudged($aside));

	// One opened by its id afterwards is no longer among them.
	ws_side_read_uncut($aside, 'read_module', array('kind' => 'things', 'id' => 2));
	pg_assert_same(array('4 (P4)'), ws_side_read_unjudged($aside));

	// Everything asked for: the first thirty.
	$open();
	$told = ws_side_read_noted($read, $aside, array('found' => array(), 'open' => array_map('strval', array_merge(range(1, 8), range(10, 75)))), 9, time() + 60);
	pg_assert_same(WS_SIDE_READ_WHOLE, count($told['rows']));
	$told = ws_side_read_noted($read, $aside, array('found' => array(), 'rest' => 'in_the_answer'), 8, time() + 60);
	pg_assert_contains('44 of them were not judged', $told['done']);

	// Ended while they lay on the table: looked at, and still open.
	$open();
	ws_side_read_noted($read, $aside, array('found' => array(), 'open' => array('2')), 5, time() + 60);
	$list = $aside['list'];
	unset($aside['list']);
	ws_side_read_list_close($aside, $list);
	pg_assert_same(75, $aside['lists'][0]['looked']);
	pg_assert_same(75, count($aside['lists'][0]['ids']));
	pg_assert_same('all', $aside['lists'][0]['end']);
	pg_assert_same(array('2'), $aside['lists'][0]['unread']);
}

function test_open_is_offered_where_a_text_is_cut_alone()
{
	$has = function ($tool) {
		return isset($tool['function']['parameters']['properties']['open']);
	};
	pg_assert_same(false, $has(ws_side_read_note_tool()));
	pg_assert_same(true, $has(ws_side_read_note_tool(true)));

	// A row that shows all it has cannot be left open, nor is it marked.
	$calls = array();
	$aside = array('messages' => array());
	$read = side_read_long_site(75, $calls);
	$told = ws_side_read_list_open($read, $aside, array(), 'read_module', array('kind' => 'things', 'fields' => 'short'), time() + 60);
	pg_assert_same(false, strpos($told['now'], 'in open'));
	$told = ws_side_read_noted($read, $aside, array('found' => array(), 'open' => array('2'), 'rest' => 'not_in_the_answer'), 5, time() + 60);
	pg_assert_true(isset($told['done']));
	pg_assert_same(array('2 (P2)'), ws_side_read_unnoted($aside));
	pg_assert_same(array(), ws_side_read_unjudged($aside));
}

// The same through the side read's own loop: "open" is offered with the cut
// rows, not with the whole ones, and the summary follows their notes.
function test_rows_left_open_go_through_the_loop()
{
	$note = function ($args) {
		return array(array('note_found', $args));
	};
	$got = side_read_scripted('Which speak of a warranty?', array(
		array(array('read_site', array('kind' => 'products', 'fields' => array('full_description')))),
		$note(array('found' => array(), 'open' => array('41', '42', '43'), 'rest' => 'not_in_the_answer')),
		$note(array('found' => array(array('id' => '41', 'note' => 'two years', 'yes' => true), array('id' => '42', 'note' => 'two years', 'yes' => true)), 'rest' => 'not_in_the_answer')),
		'Two of them.',
	), 1, 60, false, false, 60);

	if (!$got) { return; }

	pg_assert_same(array(false, true, false, false), $got['open_offered']);
	pg_assert_same(3, count($got['turns_seen'][2]), 'the conversation begins again with the whole texts');
	pg_assert_contains('with two years of warranty', $got['turns_seen'][2][2][1]);
	pg_assert_contains('texts whole', $got['turns_seen'][2][2][1]);
	pg_assert_contains('Of the records noted 2 are among those the question asks for (yes) and 58 are not (no).', $got['messages'][0]);
	pg_assert_same(false, strpos($got['messages'][0], 'not judged'));
}

// A site as read_record gives it: a text cut at what the call may bring,
// its markup counted, and named in shortened.
function side_read_cutting_site($texts, &$asked)
{
	return function ($name, $args, $most = 2000) use ($texts, &$asked) {
		if ($name === 'read_record') {
			$asked[] = $most;
			$text = $texts[(int) $args['id']];
			$cut = (mb_strlen($text) > $most);

			return ($cut ? array('shortened' => array('full_description' => 'the first ' . $most . ' of ' . mb_strlen($text) . ' characters')) : array())
				+ array('fields' => array('full_description' => $cut ? mb_substr($text, 0, $most) . '…' : $text));
		}

		if (isset($args['id'])) {
			return array('read' => array('id' => $args['id'], 'name' => 'P' . $args['id']));
		}

		$rows = array();

		foreach (array_keys($texts) as $id) {
			$rows[] = array('id' => $id, 'name' => 'P' . $id);
		}

		return array('read' => array('data' => $rows, 'next_cursor' => ''), 'total' => count($rows));
	};
}

function test_a_row_shown_whole_holds_what_stands_after_the_cut_of_read_record()
{
	$asked = array();
	$aside = array('messages' => array());
	$read = side_read_cutting_site(array(
		1 => '<p>' . str_repeat('clay ', 600) . 'three years of warranty</p>',
		2 => str_repeat('<span class="long-class-name-of-an-editor"></span>', 60) . str_repeat('mug ', 200) . 'warranty',
		3 => 'short',
		4 => str_repeat('clay ', 3000) . 'warranty',
		5 => str_repeat('clay ', 3000) . 'warranty',
		6 => str_repeat('clay ', 20000) . 'warranty',
	), $asked);
	$list = array('kind' => 'products', 'fields' => array('full_description'));
	$told = ws_side_read_list_open($read, $aside, array(), 'read_site', $list, time() + 60);
	pg_assert_contains('…[cut, 3023 characters in all]', $told['rows'][0]['full_description'], 'the length of the whole text');
	pg_assert_contains('…[cut, ', $told['rows'][1]['full_description'], 'markup alone in the first 2,000 characters');
	pg_assert_contains('…[cut, 100008 characters in all]', $told['rows'][5]['full_description']);

	$told = ws_side_read_noted($read, $aside, array('found' => array(), 'open' => array('1', '2', '4', '5', '6'), 'rest' => 'not_in_the_answer'), 6, time() + 60);
	pg_assert_same(array('1', '2', '4', '5', '6'), array_column($told['rows'], 'id'));
	pg_assert_contains('three years of warranty', $told['rows'][0]['full_description']);
	pg_assert_contains('mug warranty', $told['rows'][1]['full_description']);
	pg_assert_contains('…[cut, 15008 characters in all]', $told['rows'][2]['full_description']);
	pg_assert_same(true, mb_strlen($told['rows'][2]['full_description']) > WS_SIDE_READ_ONE);
	pg_assert_contains('…[cut', $told['now'], 'and the reader is told that some go on');

	// Of those that go on a yes stands; a no, said or left to the rest, does not.
	$told = ws_side_read_noted($read, $aside, array('found' => array(
		array('id' => '1', 'note' => 'three years', 'yes' => true),
		array('id' => '4', 'note' => 'named', 'yes' => true),
		array('id' => '5', 'note' => 'none', 'yes' => false),
	), 'rest' => 'not_in_the_answer'), 5, time() + 60);
	pg_assert_contains('2 of them were not judged', $told['done']);
	pg_assert_same(array('5 (P5)', '6 (P6)'), ws_side_read_unjudged($aside));
	pg_assert_same(true, $aside['found']['products:4']['yes']);
	pg_assert_same(false, isset($aside['found']['products:5']['yes']));
	pg_assert_same(false, isset($aside['found']['products:6']['yes']));
	pg_assert_same(false, $aside['found']['products:2']['yes'], 'read to its end');
	pg_assert_same(array(WS_SIDE_READ_RAW), array_values(array_unique(array_slice($asked, 1))), 'the first asks for the names of the fields alone');
}

function test_the_sheet_names_no_cut_as_a_field()
{
	$fields = ws_side_read_record_fields(array('shortened' => array('details' => 'the first 2000 of 2316 characters', 'other' => 'x'), 'fields' => array('details' => 'clay…', 'code' => 'A')));
	pg_assert_same(array('details', 'code'), array_keys($fields));
	pg_assert_same('clay …[cut, 2316 characters in all]', ws_side_read_cell($fields['details']));
	pg_assert_same('A', $fields['code']);
	// An unclosed tag at the cut does not take the mark with it.
	pg_assert_same('clay …[cut, 2316 characters in all]', ws_side_read_cell('clay <a href="x …[cut, 2316 characters in all]'));
}

function test_one_opened_and_still_cut_stays_among_those_not_read_to_the_end()
{
	$asked = array();
	$read = side_read_cutting_site(array(1 => str_repeat('clay ', 600), 2 => str_repeat('clay ', 100)), $asked);
	$list = array('kind' => 'products', 'type' => 'product', 'ids' => array('1' => 'P1', '2' => 'P2'), 'cut' => array('1', '2'), 'unread' => array('1', '2'));
	$aside = array('messages' => array(), 'lists' => array($list));

	foreach (array(1, 2) as $id) {
		ws_side_read_run($read, $aside, array(), 'read_record', array('type' => 'product', 'id' => $id), time() + 60, 6);
	}

	pg_assert_same(array(2000, 2000), $asked, 'one opened alone comes as short as before');
	pg_assert_same(array('1'), $aside['lists'][0]['cut']);
	pg_assert_same(array('1'), $aside['lists'][0]['unread']);
}

// The longer text goes through the call every reader makes, with its rights.
function test_the_whole_text_is_asked_through_the_same_tool_call()
{
	$reader = pg_test_function_source('ws_side_read_reader');
	pg_assert_contains("\$as['whole_texts'] = (int) \$most", $reader);
	pg_assert_contains('ws_ai_permission_tool_run($as, $state, $name, $args)', $reader);
	pg_assert_contains("(int) (\$row['whole_texts'] ?? 2000)", pg_test_function_source('ws_ai_tool_run'));
}

// Arguments that say nothing make no other list; drafts that is asked for does.
function test_the_same_list_is_known_whatever_empty_arguments_the_call_has()
{
	$calls = array();
	$aside = array('messages' => array());
	$read = side_read_long_site(5, $calls);
	$list = array('kind' => 'products', 'fields' => array('full_description'));
	$told = ws_side_read_list_open($read, $aside, array(), 'read_site', $list + array('drafts' => false), time() + 60);
	pg_assert_same(5, count($told['rows']));
	ws_side_read_noted($read, $aside, array('found' => array(), 'rest' => 'not_in_the_answer'), 6, time() + 60);
	$done = array('lists' => $aside['lists'], 'told' => 'The first result.');

	foreach (array(array(), array('drafts' => false), array('drafts' => 'false'), array('drafts' => null, 'q' => '')) as $more) {
		$told = ws_side_read_list_open($read, $aside, array(), 'read_site', $list + $more, time() + 60);
		pg_assert_contains('You went through this list already', $told['error'] ?? '', (string) json_encode($more));
		$other = array('messages' => array());
		pg_assert_same(array('same' => 'The first result.'), ws_side_read_list_open($read, $other, array($done), 'read_site', $list + $more, time() + 60), 'nor does a second side read');
	}

	$key = ws_side_read_list_key('read_site', array('kind' => 'products'));
	pg_assert_true($key !== ws_side_read_list_key('read_site', array('kind' => 'products', 'drafts' => true)));
	pg_assert_true($key !== ws_side_read_list_key('read_site', array('kind' => 'products', 'q' => 'mug')));
	pg_assert_true(ws_side_read_list_key('read_site', array('enabled' => false)) !== ws_side_read_list_key('read_site', array()), 'a filter of no is one');
}

// What an earlier pass judged from the whole text stands where a later one,
// for another field, shows that text cut: neither open nor the rest takes it.
function test_a_yes_from_a_whole_text_stands_where_a_later_pass_shows_it_cut()
{
	$run = function ($second, $turns, $first_open = true) {
		$calls = array();
		$aside = array('messages' => array());
		$read = side_read_long_site(8, $calls);
		$all = array('found' => array(), 'rest' => 'not_in_the_answer');
		ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('full_description')), time() + 60);

		if ($first_open) {
			ws_side_read_noted($read, $aside, array('open' => array('2', '4', '6')) + $all, 9, time() + 60);
		}

		ws_side_read_noted($read, $aside, array('found' => array(array('id' => '2', 'note' => 'two years', 'yes' => true), array('id' => '4', 'note' => 'two years', 'yes' => true))) + $all, 8, time() + 60);
		$told = ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'products', 'fields' => array('full_description', 'short')), time() + 60);
		pg_assert_contains('…[cut', $told['rows'][1]['full_description']);
		ws_side_read_noted($read, $aside, $second, $turns, time() + 60);

		if (isset($aside['list'])) {
			ws_side_read_list_close($aside, $aside['list']);
		}

		return $aside;
	};
	$yes = function ($aside, $id) {
		return $aside['found']['products:' . $id]['yes'] ?? null;
	};

	// No call is left to show the rows whole.
	$aside = $run(array('found' => array(array('id' => '4', 'note' => 'cut')), 'open' => array('2', '4', '6', '8'), 'rest' => 'not_in_the_answer'), 1);
	pg_assert_same(array(true, true, false), array($yes($aside, 2), $yes($aside, 4), $yes($aside, 6)), 'as judged from the whole text, a note without a yes or no beside it too');
	pg_assert_same('two years; cut', $aside['found']['products:4']['note']);
	pg_assert_same(null, $yes($aside, 8), 'its text was never read to its end');
	pg_assert_same(array('8 (P8)'), ws_side_read_unjudged($aside), 'one that kept its answer was judged');

	// Left to the rest.
	$aside = $run(array('found' => array(), 'rest' => 'not_in_the_answer'), 1);
	pg_assert_same(array(true, true, false, false), array($yes($aside, 2), $yes($aside, 4), $yes($aside, 6), $yes($aside, 8)));

	// A new yes or no of the reader's own takes its place.
	$aside = $run(array('found' => array(array('id' => '2', 'note' => 'for parts only', 'yes' => false)), 'rest' => 'not_in_the_answer'), 1);
	pg_assert_same(false, $yes($aside, 2));

	// A yes from a cut text is open again, as before.
	$aside = $run(array('found' => array(), 'open' => array('2'), 'rest' => 'not_in_the_answer'), 1, false);
	pg_assert_same(null, $yes($aside, 2));
}
