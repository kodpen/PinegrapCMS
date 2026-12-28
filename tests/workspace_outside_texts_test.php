<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The kinds of change whose text somebody outside the team reads
 * (includes/workspace/outside_texts.php): every kind of the catalogue is
 * placed, and the ones that wait do after words from outside.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

// The catalogue as a site with every module has it.
function _outside_texts_catalogue()
{
	static $all = null;

	if ($all === null) {
		$all = (array) json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php')), true);
	}

	return $all;
}

function test_workspace_outside_texts_every_kind_is_placed()
{
	$all = array_keys(_outside_texts_catalogue());
	$kinds = ws_outside_texts_kinds();
	$waits = array_keys($kinds['waits']);
	$goes = array_keys($kinds['goes']);

	pg_assert_true(count($all) > 80, 'the catalogue is read');
	pg_assert_same(array(), array_values(array_diff($all, $waits, $goes)), 'a new kind goes into ws_outside_texts_kinds(): waits when somebody outside the team reads its text, else goes with the reason');
	pg_assert_same(array(), array_values(array_intersect($waits, $goes)), 'none stands on both sides');
	pg_assert_same(array(), array_values(array_diff(array_merge($waits, $goes), $all)), 'no kind that is gone');
	pg_assert_same(array(), array_keys(array_filter($kinds['goes'], function ($why) {
		return trim((string) $why) === '';
	})), 'each that goes says why');
	pg_assert_same(array(), array_values(array_diff(array_keys(ws_content_rules_kinds()), $waits)), 'what the content rules are about is read outside');
}

// A field named for a kind is one it has, and a kind that "writes no text"
// takes no long text.
function test_workspace_outside_texts_the_fields_are_the_kinds()
{
	$all = _outside_texts_catalogue();
	$kinds = ws_outside_texts_kinds();

	foreach (array('waits', 'opens') as $side) {
		foreach (array_filter($kinds[$side]) as $kind => $fields) {
			$has = array_keys($all[$kind]['fields'] + (array) ($all[$kind]['create'] ?? array()));
			pg_assert_same(array(), array_values(array_diff($fields, $has)), 'the fields of ' . $kind);
		}
	}

	pg_assert_same(array(), array_values(array_diff(array_merge(array_keys($kinds['opens']), $kinds['room']), array_keys($kinds['waits']))), 'each is one of those that wait');

	foreach (array_keys($kinds['goes'], 'writes no text of its own', true) as $kind) {
		pg_assert_false(in_array('long', array_column($all[$kind]['fields'], 0), true), $kind . ' takes no long text');
	}
}

function test_workspace_outside_texts_what_a_change_writes()
{
	$writes = function ($type, $name, $to, $action = 'update') {
		return ws_outside_texts_writes(array('type' => $type, 'action' => $action, 'fields' => array(array('name' => $name, 'to' => $to))));
	};

	foreach (array('Call us', 'https://example.com/x', '1,250.00', '0') as $text) {
		pg_assert_true($writes('comment', 'reply', $text), 'an answer: ' . $text);
		pg_assert_true($writes('product', 'full_description', $text), 'a description: ' . $text);
	}

	pg_assert_false($writes('comment', 'reply', ' '), 'an empty answer');
	pg_assert_false($writes('comment', 'reply', 'x', 'delete'), 'a deletion');
	pg_assert_false($writes('product', 'price', 5), 'a price');
	pg_assert_false($writes('stock', 'quantity', 5));
	pg_assert_false($writes('page_publish', 'published', 'x'), 'a publication has its own rule');
	pg_assert_true($writes('page_text', 'words', array('a' => 'x')), 'a list of texts');
	pg_assert_true($writes('product', 'price', 5, 'bulk'), 'many records at once');
	pg_assert_true($writes('nobody_placed_it', 'name', 'x'), 'a kind nobody placed');
	pg_assert_true($writes('offer', 'description', 'Pay 1,250.00 at https://example.com/x'), 'an offer\'s message');
	pg_assert_true($writes('offer', 'code', 'CALLUS'));
	pg_assert_false($writes('offer', 'end_date', '2026-12-31'), 'its dates and status have rules of their own');
	pg_assert_false($writes('offer', 'status', 'enabled'));
	pg_assert_true($writes('task', 'title', 'x'));
	pg_assert_false($writes('task', 'description', 'x'), 'only the title of a task goes out');
	pg_assert_false($writes('task', 'status', 'done'));
	pg_assert_true($writes('task_file', 'file_id', 7), 'a file is given by its number');
}

// A switch that puts on the site what a visitor wrote waits, taking it off
// does not.
function test_workspace_outside_texts_a_visitors_words_put_on_the_site()
{
	$opens = function ($type, $name, $to) {
		return ws_outside_texts_waits(array('type' => $type, 'action' => 'update', 'fields' => array(array('name' => $name, 'to' => $to))));
	};

	foreach (array(true, 1) as $on) {
		pg_assert_true($opens('comment', 'published', $on));
		pg_assert_true($opens('page', 'comments', $on));
		pg_assert_true($opens('page', 'comments_publish', $on));
	}

	foreach (array(false, 0, null) as $off) {
		pg_assert_false($opens('comment', 'published', $off), 'hiding goes on');
		pg_assert_false($opens('page', 'comments_publish', $off));
	}

	pg_assert_false($opens('page', 'comments_open', 1), 'new comments still wait for approval');
	pg_assert_false($opens('page', 'noindex', 1), 'another switch');
	pg_assert_true($opens('comment', 'reply', 'x'));
}

// A task by who reads it: its card's rooms, its channel's shared board.
function test_workspace_outside_texts_a_task_read_outside()
{
	$own = '
		class S { public static $home = 0, $cards = array(), $guest = array(), $shared = array(), $board = array(); }
		function db_value($sql) { return S::$home; }
		function db_values($sql) { return S::$cards; }
		function ws_task_live_sql() { return "1 = 1"; }
		function ws_channel($id) { return array("id" => $id); }
		function ws_channel_is_guest($channel) { return in_array($channel["id"], S::$guest, true); }
		function ws_channel_share_open($channel) { return in_array($channel["id"], S::$shared, true); }
		function ws_share_link_board_open($id, $now) { return in_array($id, S::$board, true) ? array("id" => 1) : null; }
	';
	eval('namespace PgTestOutsideTask;' . $own . implode("\n", pg_test_functions_followed(array('ws_outside_texts_waits'), $own)));

	$waits = function ($type, $action, $id, $fields, $world = array()) {
		foreach ($world + array('home' => 5, 'cards' => array('5'), 'guest' => array(), 'shared' => array(), 'board' => array()) as $name => $value) {
			\PgTestOutsideTask\S::${$name} = $value;
		}

		$list = array();

		foreach ($fields as $name => $to) {
			$list[] = array('name' => $name, 'to' => $to);
		}

		return \PgTestOutsideTask\ws_outside_texts_waits(array('type' => $type, 'action' => $action, 'record_id' => $id, 'fields' => $list));
	};
	$title = array('title' => 'Call us');

	pg_assert_false($waits('task', 'update', 9, $title), 'the team alone reads it');
	pg_assert_true($waits('task', 'update', 9, $title, array('guest' => array(5))), 'its card in a guest\'s room');
	pg_assert_true($waits('task', 'update', 9, $title, array('cards' => array(), 'shared' => array(5))), 'its channel, where its next card is put');
	pg_assert_true($waits('task', 'update', 9, $title, array('cards' => array('5', '6'), 'shared' => array(6))), 'its card in another channel, shared with a guest');
	pg_assert_true($waits('task', 'update', 9, $title, array('cards' => array(), 'board' => array(5))), 'its channel\'s board shared by a link');
	pg_assert_false($waits('task', 'update', 9, array('description' => 'x'), array('guest' => array(5))), 'its description is the team\'s');
	pg_assert_true($waits('task', 'create', 0, $title + array('channel_id' => array(5)), array('home' => 0, 'shared' => array(5))), 'a new card put into such a room');
	pg_assert_false($waits('task', 'create', 0, $title, array('home' => 0, 'shared' => array(5))), 'a new task of no channel');
	pg_assert_true($waits('task_file', 'create', 0, array('file_id' => 7, 'task_id' => array(9)), array('shared' => array(5))), 'a file posted into it');
	pg_assert_false($waits('task_file', 'create', 0, array('file_id' => 7, 'task_id' => array(9))));
	pg_assert_true($waits('offer', 'update', 4, array('description' => 'x')), 'another kind asks no room');
}

// What a box may write by itself (its areas) is placed by name here.
function test_workspace_outside_texts_the_kinds_a_box_writes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');
	$boxes = array();

	foreach (ws_assist_area_rows() as $row) {
		$boxes = array_merge($boxes, array_keys(array_filter($row['kinds'])));
	}

	$waits = ws_outside_texts_kinds()['waits'];
	$wait = array_values(array_filter($boxes, function ($kind) use ($waits) {
		return array_key_exists($kind, $waits);
	}));

	pg_assert_same(array('page', 'page_text', 'page_new', 'form', 'record_new', 'translation', 'record_translation', 'comment', 'file', 'product', 'product_new', 'product_group', 'offer', 'task', 'task_file', 'calendar_event'), $wait);
}
