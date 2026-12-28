<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the look at what stands once a card is applied
 * (includes/workspace/change_after_look.php): which changes are looked at,
 * what a post and a product are told of, the lines the card opens to, how
 * many rounds a job mends by itself, and the cards an assistant reads before
 * it answers. What reads the requests and changes needs the database and is
 * held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function change_after_look_test_field($name, $more = array())
{
	return $more + array('id' => crc32($name) % 1000, 'name' => $name, 'label' => ucfirst($name) . ':', 'type' => 'text box', 'wysiwyg' => 0, 'required' => 0);
}

function change_after_look_test_answer($data, $file_id = 0, $file_name = '')
{
	return array('data' => $data, 'file_id' => $file_id, 'file_name' => $file_name);
}

function test_change_after_look_kinds()
{
	pg_assert_same('page', ws_after_look_kind('page_new', 'create', array()), 'a new page');
	pg_assert_same('words', ws_after_look_kind('page_text', 'update', array()), 'the words of a page');
	pg_assert_same('post', ws_after_look_kind('record_new', 'create', array()), 'a new post');
	pg_assert_same('post', ws_after_look_kind('form', 'update', array()), 'a post changed');
	pg_assert_same('product', ws_after_look_kind('product', 'update', array()), 'a product changed');
	pg_assert_same('canvas', ws_after_look_kind('file', 'create', array('canvas' => 4)), 'a canvas saved as a file');
	pg_assert_same('', ws_after_look_kind('file', 'create', array()), 'any other file is not looked at');
	pg_assert_same('', ws_after_look_kind('product', 'delete', array()), 'a removal is not looked at');
	pg_assert_same('', ws_after_look_kind('order', 'update', array()), 'a kind nothing checks');
}

function test_change_after_look_every_kind_has_its_check()
{
	foreach (array('page', 'words', 'post', 'product', 'canvas') as $kind) {
		pg_assert_true(is_callable('ws_after_look_' . $kind), 'the check of ' . $kind);
	}
}

function test_change_after_look_post_fields()
{
	$title = change_after_look_test_field('title', array('required' => 1));
	$note = change_after_look_test_field('note');
	$photo = change_after_look_test_field('photo', array('required' => 1));

	$read = ws_after_look_post_read(array($title, $note, $photo), array(
		$title['id'] => array(change_after_look_test_answer('  ')),
		$photo['id'] => array(change_after_look_test_answer('', 7, '')),
	));

	pg_assert_same(array('field_empty', 'field_file'), array_column($read['faults'], 'kind'), 'the required field left empty and the file that is gone');
	pg_assert_same('Title', $read['faults'][0]['words'], 'the field by its label, without the colon');

	$read = ws_after_look_post_read(array($title, $photo), array(
		$title['id'] => array(change_after_look_test_answer('0')),
		$photo['id'] => array(change_after_look_test_answer('', 7, 'a.jpg')),
	));

	pg_assert_same(array(), $read['faults'], 'a 0 is an answer, a file that is there is one');
}

function test_change_after_look_post_text()
{
	$body = change_after_look_test_field('body', array('wysiwyg' => 1, 'required' => 1));
	$read = ws_after_look_post_read(array($body), array($body['id'] => array(change_after_look_test_answer(
		'<p>Hello <a href="#">more</a><img alt="x" src="/files/a%20b.jpg?x=1&amp;y=2"><img src="data:image/png;base64,AA"></p>'
	))));

	pg_assert_same(array(), $read['faults'], 'a text with a picture is not empty');
	pg_assert_same(array('text', 'image'), array_map(function ($node) {
		return $node['props']['contentType'];
	}, $read['tree']['children']), 'the text and its one picture of a file');
	pg_assert_same('/files/a%20b.jpg?x=1&y=2', $read['tree']['children'][1]['props']['src'], 'the address as it is read');

	$read = ws_after_look_post_read(array($body), array($body['id'] => array(change_after_look_test_answer('<p>&nbsp;<br></p>'))));
	pg_assert_same(array('field_empty'), array_column($read['faults'], 'kind'), 'an editor left empty');
}

function test_change_after_look_post_code()
{
	$body = change_after_look_test_field('body');
	$kinds = function ($data, $type = 'standard') use ($body) {
		$read = ws_after_look_post_read(array($body), array($body['id'] => array(array('type' => $type) + change_after_look_test_answer($data))));

		return array_column($read['faults'], 'kind');
	};

	pg_assert_same(array('field_code'), $kinds('Text <a href="/x">First</a>'), 'tags in a plain field are read as code');
	pg_assert_same(array(), $kinds('a < b &lt;'), 'a sign is text');
	pg_assert_same(array(), $kinds('Text <a href="/x">First</a>', 'html'), 'an answer stored as HTML is printed as it');
	pg_assert_contains('Body', implode(' ', ws_after_look_lines(array('n' => 1, 'found' => array(array('kind' => 'field_code', 'scene' => 0, 'layer' => 'body', 'words' => 'Body'))))), 'the line names the field');
}

function test_change_after_look_post_wrote()
{
	$change = array('fields' => json_encode(array(array('name' => 'answers', 'from' => array('title' => 'A', 'media' => 'm'), 'to' => array('title' => 'B', 'media' => 'm', 'note' => 'n')))));

	pg_assert_same(array('title' => 'B', 'note' => 'n'), ws_after_look_wrote($change, array('answers' => array('title' => 'B', 'media' => 'm', 'note' => 'n'))), 'an answer left as it was is not looked at');
	pg_assert_same(array('title' => 'B'), ws_after_look_wrote(array('fields' => ''), array('answers' => array('title' => 'B'))));
	pg_assert_same(array(), ws_after_look_wrote($change, array()));

	$body = change_after_look_test_field('body', array('wysiwyg' => 1));
	$read = ws_after_look_post_read(array($body), array($body['id'] => array(change_after_look_test_answer('<img src="{path}a.jpg">'))));
	pg_assert_same('/a.jpg', $read['tree']['children'][1]['props']['src'] ?? '', 'the site\'s own address');
}

function test_change_after_look_product()
{
	$row = array('price' => 0, 'enabled' => 1, 'selection_type' => 'checkbox', 'gift_card' => 0);
	$kinds = function ($row, $picture = '', $values = array()) {
		return array_column(ws_after_look_product_read($row, $picture, $values), 'kind');
	};

	pg_assert_same(array('price_empty'), $kinds($row), 'on sale with no price');
	pg_assert_same(array(), $kinds($row, '', array('price' => 0)), 'a price of 0 that was written is meant');
	pg_assert_same(array(), $kinds(array('enabled' => 0) + $row), 'off sale');
	pg_assert_same(array(), $kinds(array('selection_type' => 'donation') + $row), 'a donation is given its amount');
	pg_assert_same(array(), $kinds(array('gift_card' => 1) + $row), 'a gift card too');
	pg_assert_same(array('picture_gone'), $kinds(array('price' => 100) + $row, 'gone'), 'a picture whose file is gone');
	pg_assert_same(array(), $kinds(array('price' => 100) + $row, 'none'), 'no picture yet is no fault');
}

function test_change_after_look_words_only()
{
	$tree = array('_id' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'a', 'props' => array('text' => 'A', 'src' => 'a.jpg'), 'children' => array()),
		array('_id' => 'b', 'props' => array('html' => 'B'), 'children' => array()),
	));
	$without = ws_after_look_without($tree, array('a' => true));

	pg_assert_same(array('src' => 'a.jpg'), $without['children'][0]['props'], 'the changed element without its words');
	pg_assert_same(array('html' => 'B'), $without['children'][1]['props'], 'any other as it was');
}

function test_change_after_look_lines()
{
	$lines = ws_after_look_lines(array('n' => 5, 'found' => array(
		array('kind' => 'field_empty', 'scene' => 0, 'layer' => 'title', 'words' => 'Title'),
		array('kind' => 'price_empty', 'scene' => 0, 'layer' => '', 'words' => ''),
	)));

	pg_assert_same(3, count($lines), 'a line each, and one for the rest');
	pg_assert_contains('Title', $lines[0], 'the field is named');
	pg_assert_contains('3', $lines[2], 'how many more there are');
}

function test_change_after_look_rounds()
{
	pg_assert_true(ws_after_look_within(array(), true), 'the first round');
	pg_assert_true(ws_after_look_within(array('mends' => array('round' => 1)), true), 'the second');
	pg_assert_false(ws_after_look_within(array('mends' => array('round' => 2)), true), 'then the job stops by itself');
	pg_assert_true(ws_after_look_within(array('mends' => array('round' => 2)), false), 'a person may press any time');
	pg_assert_same(array('more' => true), ws_after_look_more(1, array('more' => true), true), 'a job with more to do is as it was');
	pg_assert_same(array(), ws_after_look_more(1, array(), true), 'and one with nothing found');
}

function test_change_after_look_own_cards_read_once()
{
	$state = array();

	pg_assert_same('', ws_own_cards_note($state, false), 'nothing was proposed in this turn');
	pg_assert_true(ws_own_cards_note($state, true) !== '', 'the answer waits until the card is read');
	pg_assert_same('', ws_own_cards_note($state, true), 'once a request');
}

function test_change_after_look_never_stops_a_change()
{
	foreach (array('ws_after_look_change', 'ws_after_look_design') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('catch (\Throwable', $source, $function . '() keeps its failure to itself');
	}

	pg_assert_same(2, substr_count(pg_test_function_source('ws_change_apply'), 'ws_after_look_change('), 'both ends of an applied change are looked at');
}

function test_change_after_look_fix_is_the_askers()
{
	pg_assert_false(ws_after_look_may_fix(3, null), 'no request');
	pg_assert_false(ws_after_look_may_fix(3, array('id' => 1, 'requested_by' => 4, 'status' => 'answered')), 'another person\'s');
	pg_assert_false(ws_after_look_may_fix(3, array('id' => 1, 'requested_by' => 3, 'status' => 'running')), 'one still running');
}

// The order 7 renamed, a visit made for it without a place, a second visit
// with one. The cards are the entries of ws_changes_map().
function change_after_look_test_chain($scene)
{
	return pg_test_change_chain('
$GLOBALS["cards"] = function ($ids) {
	$rows = db_items("SELECT * FROM ws_ai_changes ORDER BY id");
	$map = array($ids[0] => array_map(function ($row) {
		return array("id" => (int) $row["id"], "status" => $row["status"], "type" => $row["record_type"], "type_label" => $row["record_type"], "action" => $row["action"], "asker" => "A", "proposer" => "B", "can_apply" => false,
			"hidden" => !empty($GLOBALS["hide"])) + array_fill_keys(array("action_label", "record_html", "record_label", "reason", "warning", "error"), "") + array("fields" => array());
	}, $rows));

	return ws_change_chain_entries($rows, ws_after_look_told((int) ($GLOBALS["reader"] ?? 1), $rows, $map));
};
$found = function () { return array_column(ws_change_chain_card(array("id" => (int) ($GLOBALS["reader"] ?? 1), "role" => 0), 1)["steps"], "found", "position"); };
$fix = function () { return ws_after_look_may_fix(1, db_item("SELECT * FROM ws_ai_requests WHERE id = 1")); };
$goes_on = function () { return !empty(ws_after_look_more(1, ws_talk_work_file(1), true)["more"]); };
$chain = array(
	array("type" => "order", "id" => 7, "fields" => array("title" => "B")),
	array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7)),
	array("type" => "visit", "action" => "create", "fields" => array("title" => "W", "order" => 7, "place" => "Hall")),
);
propose($chain);
' . $scene);
}

function test_change_after_look_a_step_of_a_chain()
{
	$ran = change_after_look_test_chain('
$out = array(press(1, "step", 1), $found(), press(1, "step", 2), $found(), $fix(), $goes_on(), press(1, "step", 3), $found(), $fix(), $goes_on());
$GLOBALS["reader"] = 2;
$out[] = $found()[2];
$GLOBALS["hide"] = true;
$out[] = $found()[2];
return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];
	$card = array('request' => 1, 'message' => 9, 'line' => '1 thing to look at', 'lines' => array('place'), 'fix' => false);

	pg_assert_same(array('ok', 'waiting', 1), $out[0]);
	pg_assert_same(array(1 => null, 2 => null, 3 => null), $out[1], 'a step nothing checks says nothing');
	pg_assert_same(array('ok', 'waiting', 2), $out[2], 'what is found stops no chain');
	pg_assert_same(array(1 => null, 2 => $card, 3 => null), $out[3], 'the step that ran says what was found, without the button');
	pg_assert_same(array(false, false), array_slice($out, 4, 2), 'nothing is mended while a step still waits');
	pg_assert_same(array('ok', 'done', 3), $out[6]);
	pg_assert_same(array(1 => null, 2 => array_replace($card, array('fix' => true)), 3 => null), $out[7], 'at its end the step offers to mend it, and a clean step says nothing');
	pg_assert_same(array(true, true), array_slice($out, 8, 2), 'the server takes the press then, and a job goes on');
	pg_assert_same($card, $out[10], 'another reader has no button');
	pg_assert_same(null, $out[11], 'one without the right to the record is told nothing');
}

function test_change_after_look_a_chain_that_stopped()
{
	$ran = change_after_look_test_chain('
press(1, "step", 1);
press(1, "step", 2);
db("UPDATE ws_ai_changes SET status = \'failed\' WHERE chain_position = 3");
return array($fix(), press(1, "leave", 3), $fix(), $found()[2]["fix"]);');

	if ($ran !== null) {
		pg_assert_same(array(false, array('ok', 'done', 2), true, true), $ran['out'], 'the stopped step may be tried again; once the rest is left, what was found is mended');
	}
}

function test_change_after_look_own_cards_of_a_chain()
{
	$row = array('type' => 'group_members', 'action' => 'update', 'record_id' => 0, 'reason' => '', 'fields' => array(array('name' => 'add', 'from' => null, 'to' => array(), 'new' => array('step1'))));
	$told = ws_change_cards_fields_told(array($row + array('chain' => array('on' => 2)), $row));

	pg_assert_same('step:2', $told[0]['on'] ?? null, 'a step on a record still to be made');
	pg_assert_same('new:step1', $told[0]['fields'][0]['to'] ?? null);
	pg_assert_false(isset($told[1]['on']), 'no other change names a step');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
	pg_assert_contains('$cards = ws_change_cards_fields_told(', pg_test_function_source('ws_ai_propose_chain'), 'the steps are read before the answer');
}

// The look after a completion: a person's statement left empty is no fault,
// another required field left empty is.
function test_change_after_look_leaves_a_statement_to_the_person()
{
	if (!function_exists('PgAfterLookPostTest\ws_after_look_post')) {
		require_once PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php';
		eval('namespace PgAfterLookPostTest; class S { public static $options; } ' . pg_test_function_text('includes/workspace/change_after_look.php', 'ws_after_look_post') . '
			function db_value($sql) { return "6"; }
			function db_items($sql) {
				return (strpos($sql, "FROM form_fields") === false) ? array() : array(
					array("id" => "1", "name" => "title", "label" => "Title", "type" => "text box", "wysiwyg" => "0", "required" => "1"),
					array("id" => "2", "name" => "rights", "label" => "I wrote this", "type" => "check box", "wysiwyg" => "0", "required" => "1"));
			}
			function pg_submitted_form_statements($page_id) { return \pg_submitted_form_statements_of(db_items("FROM form_fields"), array(2 => S::$options)); }');
	}

	$faults = function ($options) {
		\PgAfterLookPostTest\S::$options = $options;

		return json_encode(\PgAfterLookPostTest\ws_after_look_post(4, array('complete' => true), array('action' => 'update'))['faults'], JSON_UNESCAPED_UNICODE);
	};

	pg_assert_contains('Title', $faults(1), 'another required field');
	pg_assert_same(false, strpos($faults(1), 'I wrote this'));
	pg_assert_contains('I wrote this', $faults(3), 'a required choice of several is one as before');
}
