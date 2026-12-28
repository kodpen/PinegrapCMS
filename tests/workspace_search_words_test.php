<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Workspace's searches read what is typed
 * (includes/workspace/search_words.php): every word in any order, a quoted
 * phrase, the name of somebody mentioned, a number however it is written,
 * the rows with the whole phrase first, and what the found line shows.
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
require_once(__DIR__ . '/helpers/search_window_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_over_limit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');

function workspace_search_words_test_terms($query)
{
	return array_map(function ($term) { return $term['text'] . ($term['phrase'] ? '|' : ''); }, ws_search_terms($query));
}

function workspace_search_words_test_people()
{
	return array(5 => ws_search_fold('Ayşe Demir'), 6 => ws_search_fold('José Núñez'), 7 => ws_search_fold('田中太郎'), 8 => ws_search_fold('Demir Can'));
}

function test_workspace_search_words_reads_words_and_phrases()
{
	foreach (array(
		'price North'               => array('price', 'North'),
		"  price \t\n North "       => array('price', 'North'),
		'Agreed with North: the price, 12.500 TL.' => array('Agreed', 'with', 'North', 'the', 'price', '12.500', 'TL'),
		'"price North" fair'        => array('price North|', 'fair'),
		'“price North” «the fair» 「北 価格」' => array('price North|', 'the fair|', '北 価格|'),
		'„price North“'             => array('price North|'),
		'"price No'                 => array('price No|'),
		'"price"'                   => array('price'),
		'5" pipe'                   => array('5', 'pipe'),
		'price - North'             => array('price', 'North'),
		'Price price PRICE'         => array('Price'),
		'50% C++ .htaccess'         => array('50%', 'C++', '.htaccess'),
		'価格　北'                    => array('価格', '北'),
		'->'                        => array('->'),
		''                          => array(),
	) as $typed => $words) {
		pg_assert_same($words, workspace_search_words_test_terms((string) $typed), json_encode($typed, JSON_UNESCAPED_UNICODE));
	}

	pg_assert_same('price North', ws_search_whole(' price   North '));
	pg_assert_same('price North fair', ws_search_whole('"price North" fair'));
	pg_assert_same('', ws_search_whole('price'), 'one word has no phrase to stand first');
	pg_assert_same('', ws_search_whole('"price North"'), 'nor has a phrase alone');
}

function test_workspace_search_words_reads_a_number_in_every_writing()
{
	foreach (array('12500', '12.500', '12,500', "12'500", '12’500') as $typed) {
		$number = ws_search_number($typed);

		foreach (array('12500', '12.500', '12,500', '12 500', "12\xC2\xA0500", "12\xE2\x80\xAF500", "12'500", '12’500') as $form) {
			pg_assert_contains($form, (array) $number['forms'], $typed . ' finds ' . $form);
		}

		pg_assert_same('%12%500%', $number['like'], 'one pattern reads them all');
	}

	pg_assert_contains('$12,500', ws_search_number('$12500')['forms'], 'with its currency sign');
	pg_assert_contains('12.500TL', ws_search_number('12500TL')['forms']);
	pg_assert_contains('1,25,000', ws_search_number('125000')['forms'], 'thousands set apart by two');
	pg_assert_contains('125.000', ws_search_number('1,25,000')['forms']);
	pg_assert_contains('12.500,50', ws_search_number('12500.50')['forms'], 'the fraction with the other sign');
	pg_assert_contains('12,500.50', ws_search_number('12.500,50')['forms']);
	pg_assert_false(in_array('12.500.50', ws_search_number('12500.50')['forms'], true), 'never one sign for both');
	pg_assert_same(array('12.50', '12,50'), array_values(array_intersect(array('12.50', '12,50'), ws_search_number('12,50')['forms'])));

	foreach (array('500', '24.12.2026', '1.2.3', '05321234567', 'AB-1200', '12:500', 'price', '', str_repeat('9', 40)) as $typed) {
		pg_assert_same(null, ws_search_number($typed), json_encode($typed) . ' has one writing');
	}
}

function test_workspace_search_words_reads_a_name()
{
	$people = workspace_search_words_test_people();

	foreach (array(
		'Ayşe' => array(5), 'ayse' => array(5), 'AYŞE' => array(5), '@Ayşe' => array(5), 'Demir' => array(5, 8), 'dem' => array(5, 8),
		'Ayşe Demir' => array(5), 'nunez' => array(6), "Jose\u{301}" => array(6), '太郎' => array(7), '田' => array(7),
		'mir' => array(), 'a' => array(), '12' => array(), '' => array(),
	) as $typed => $ids) {
		pg_assert_same($ids, ws_search_named((string) $typed, $people), json_encode($typed, JSON_UNESCAPED_UNICODE));
	}
}

// A phrase that runs over a mention: the text holds the tag where the screen
// shows the name.
function test_workspace_search_words_phrase_over_a_mention()
{
	$people = workspace_search_words_test_people();

	foreach (array(
		'Ayşe Demir approved'     => '<@user:5> approved',
		'demir approved the'      => '<@user:5> approved the',
		'ask Ayşe'                => 'ask <@user:5>',
		'ask @Ayşe De'            => 'ask <@user:5>',
		'ask Ayşe Demir, then'    => 'ask <@user:5>, then',
		'Ayşe Demir'              => '<@user:5>',
	) as $phrase => $form) {
		pg_assert_contains($form, ws_search_phrase_forms((string) $phrase, $people), $phrase);
	}

	pg_assert_false(in_array('ask <@user:5> then', ws_search_phrase_forms('ask Demir then', $people), true), 'a surname after a word is not where the tag stands');
	pg_assert_same(array('ask Ayşe then'), ws_search_phrase_forms('ask Ayşe then', $people), 'nor half a name between two words');
	pg_assert_contains('price is 12.500', ws_search_phrase_forms('price is 12500', array()), 'a number inside a phrase');
}

function test_workspace_search_words_condition()
{
	$text = array(array('sql' => 'body', 'text' => true, 'tags' => 'message'));

	pg_assert_same("(((body LIKE '%pallet%')) AND ((body LIKE '%North%')))", ws_search_words_sql('North pallet', $text, '', array()), 'each word, the longest first');
	pg_assert_same("(((t.title LIKE '%50\\\\%%')))", ws_search_words_sql('50%', array(array('sql' => 't.title')), '', array()), 'a % stands for itself');
	pg_assert_same('', ws_search_words_sql('  ', $text, '', array()));

	$name = ws_search_words_sql('Ayşe', $text, '', workspace_search_words_test_people());

	pg_assert_contains("ref_type = 'user' AND ref_id IN (5)", $name, 'the mentions kept in ws_refs');
	pg_assert_contains("body LIKE '%<@user:5>%'", $name, 'and still in the text');
	pg_assert_false(strpos(ws_search_words_sql('Ayşe', array(array('sql' => 'n.body', 'tags' => 'inline')), '', workspace_search_words_test_people()), 'ws_refs'), 'another text is read itself');

	$both = ws_search_words_sql('pallet', array(array('sql' => 'file_name'), array('sql' => 'body')), '', array());

	pg_assert_same("(((file_name LIKE '%pallet%') OR (body LIKE '%pallet%')))", $both, 'a word in either place');

	$phrase = ws_search_words_sql('"agreed price"', $text, '', array());

	pg_assert_contains("(body LIKE '%agreed%')", $phrase, 'its words first');
	pg_assert_contains("LIKE '%agreed price%'", $phrase);
	pg_assert_contains("CHAR(10), ' '", $phrase, 'over a line end');

	$when = ws_search_words_sql('pallet', array(array('sql' => 'x', 'when' => 'file_id > 0')), '', array());

	pg_assert_contains("(file_id > 0 AND (x LIKE '%pallet%'))", $when);
	pg_assert_contains("REPLACE(REPLACE(CONVERT(body USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE '%yanit%'", ws_search_words_sql('YANIT', $text, 'utf8mb4', array()), 'the dotted and the dotless i are one');
}

// The rows with the whole phrase stand first; the others are read only for
// the places left.
function test_workspace_search_words_phrase_first()
{
	$asked = array();
	$read = function ($rows) use (&$asked) {
		return function ($where, $limit) use (&$asked, $rows) {
			$asked[] = array($where, $limit);

			return array_slice($rows[count($asked) - 1], 0, $limit);
		};
	};
	$title = array(array('sql' => 'title'));

	pg_assert_same(array(9, 3, 12, 11), ws_search_phrase_first('north price', $title, 4, $read(array(array(9, 3), array(12, 11, 10)))));
	pg_assert_same(array(4, 2), array_column($asked, 1));
	pg_assert_contains("title LIKE '%north price%'", $asked[0][0]);
	pg_assert_contains('IS NOT TRUE', $asked[1][0]);

	$asked = array();
	pg_assert_same(array(1, 2), ws_search_phrase_first('north price', $title, 2, $read(array(array(1, 2, 3)))));
	pg_assert_same(1, count($asked), 'enough of them: nothing more is read');

	$asked = array();
	pg_assert_same(array(5), ws_search_phrase_first('north', $title, 2, $read(array(array(5)))));
	pg_assert_same(1, count($asked), 'one word is read once');
}

function test_workspace_search_words_in_a_text_read()
{
	pg_assert_true(ws_search_holds('The price North asked for', 'north PRICE'));
	pg_assert_true(ws_search_holds('Un café à Málaga', 'malaga cafe'));
	pg_assert_true(ws_search_holds("Un cafe\u{301}", 'café'));
	pg_assert_true(ws_search_holds('YILDIZ 12.500', '12500 yildiz'));
	pg_assert_false(ws_search_holds('The price', 'north price'));
	pg_assert_false(ws_search_holds('The price of North', '"price North"'));
	pg_assert_false(ws_search_holds('The price', ''));

	pg_assert_same('Ship the pallet', ws_voice_found_in_transcript('For North', 'Ship the pallet', 'pallet north'), 'a word heard and not written');
	pg_assert_same('', ws_voice_found_in_transcript('The pallet for North', 'Ship the pallet', 'pallet north'));
}

// The line of a long text shows the words even where they stand far apart.
function test_workspace_search_words_snippet()
{
	$long = 'North wrote ' . str_repeat('about many things ', 30) . 'and the price came up ' . str_repeat('again and again ', 20);
	$line = ws_palette_snippet($long, 'price north', 120);

	pg_assert_contains('North', $line);
	pg_assert_contains('price', $line);
	pg_assert_true(mb_strlen($line) <= 124, 'as long as another line');

	$near = ws_palette_snippet(str_repeat('about many things ', 30) . 'North said the price ' . str_repeat('again ', 40), 'price north', 90);

	pg_assert_contains('North said the price', $near, 'one part where they stand together');
	pg_assert_contains('the price North', ws_palette_snippet(str_repeat('price ', 60) . 'the price North ' . str_repeat('x ', 60), 'price north', 90), 'the whole phrase before a word alone');
	pg_assert_contains('12.500', ws_palette_snippet(str_repeat('about many things ', 30) . 'it is 12.500 TL ' . str_repeat('x ', 60), '12500', 90));
}

// What was looked for is marked where it stands apart and as it is written.
function test_workspace_search_words_marks()
{
	pg_assert_same(array('north price', 'north', 'price'), ws_search_marks('north price'));
	pg_assert_same(array('a price', 'price'), ws_search_marks('a price'), 'a letter alone would be marked everywhere');
	pg_assert_same(array('a'), ws_search_marks('a'));
	pg_assert_contains('12.500', ws_search_marks('12500'));

	$got = search_window_run('
		return [["The price North asked", ' . json_encode(ws_search_marks('north price')) . '], ["Paid 12.500 TL", ' . json_encode(ws_search_marks('12500')) . '],
			["Un café à Málaga", ["malaga", "cafe"]], ["the north price list", ["north price", "north", "price"]], ["Yıldız", "yildiz"]].map(function (c) {
			return W.pure.marks(c[0], c[1]).map(function (place) { return c[0].slice(place[0], place[1]); }); });');

	if ($got !== null) {
		pg_assert_same(array(array('price', 'North'), array('12.500'), array('café', 'Málaga'), array('north price'), array('Yıldız')), $got);
	}
}

// One rule: the searches of the Workspace ask it and hold none of their own.
function test_workspace_search_words_is_the_one_rule()
{
	foreach (array(
		'ws_palette_search'    => 'ws_search_phrase_first($query, $fields, $limit,',
		'ws_notes_filter_sql'  => 'ws_search_words_sql($search, ',
		'ws_timeline_where'    => "ws_search_words_sql(\$filters['search'], ",
		'ws_palette_channels'  => 'ws_search_holds(',
		'ws_note_lock_list_filter' => 'ws_search_holds(',
		'ws_message_search'    => 'ws_search_phrase_first($query, ws_search_message_fields(), ',
		'ws_search_ai_messages' => 'ws_search_phrase_first($words, ws_search_message_fields(), ',
		'ws_tasks_filters_sql' => "ws_search_words_sql((string) \$filters['search'], array(array('sql' => 't.title')))",
	) as $function => $call) {
		$source = pg_test_function_source($function);

		pg_assert_contains($call, $source, $function);
		pg_assert_false(strpos($source, 'LIKE'), $function . ' writes no LIKE of its own');
	}
}

// My Tasks: a search of the open tasks tells how many finished ones match,
// by the view's own rights; a task is found by its number.
function test_workspace_search_words_finished_tasks_are_named()
{
	$found = pg_test_function_source('ws_my_tasks_finished_found');

	pg_assert_contains("ws_my_tasks_where(\$viewer, array('status' => 'closed') + \$filters)", $found, 'only what the reader may see');
	pg_assert_contains("ws_task_live_sql('t')", $found, 'and nothing of the bin');
	pg_assert_same(0, ws_my_tasks_finished_found(array('id' => 7), array('status' => 'open', 'search' => ' ')), 'without words nothing is asked');
	pg_assert_same(0, ws_my_tasks_finished_found(array('id' => 7), array('status' => 'closed', 'search' => 'fair')), 'nor where the view holds them');
	pg_assert_contains("'finished'       => ws_my_tasks_finished_found(\$viewer, \$filters)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));

	$where = ws_tasks_filters_sql(array('status' => 'all', 'search' => 'T-41'))['where'];

	pg_assert_same(1, count($where));
	pg_assert_contains("OR t.id = '41')", $where[0]);
	pg_assert_false(strpos(ws_tasks_filters_sql(array('status' => 'all', 'search' => '41'))['where'][0], 't.id'), 'a number alone is a word');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('tasksEmpty(data.finished)', $js, 'the empty list says it');
	pg_assert_contains('listBody.appendChild(finishedFound(data.finished));', $js, 'under the open ones too');
	pg_assert_contains('clear(finishedPane).appendChild(finishedFound(data.finished));', $js, 'and the Board');
}
