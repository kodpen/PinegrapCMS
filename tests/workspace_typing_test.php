<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace typing line (includes/workspace/typing.php): how a
 * stamp's text is read, how marks age and are swept, who the line names and
 * in which order, and which conversations keep a line at all.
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

// A stamp's text: well-formed marks are kept, anything else is left out.
function test_workspace_typing_reads_only_well_formed_marks()
{
	pg_assert_same(array(), ws_typing_marks_read(''), 'an empty stamp');
	pg_assert_same(array(), ws_typing_marks_read('not json'), 'broken text');
	pg_assert_same(array(), ws_typing_marks_read('"a string"'), 'not a list');
	pg_assert_same(array(5 => array(100, 'Ada')), ws_typing_marks_read('{"5":[100,"Ada"]}'), 'one mark');
	pg_assert_same(array(5 => array(100, 'Ada')), ws_typing_marks_read('{"5":[100,"Ada"],"0":[100,"Nobody"],"-3":[100,"Minus"]}'), 'no id under one');
	pg_assert_same(array(), ws_typing_marks_read('{"5":[100]}'), 'a mark without a name');
	pg_assert_same(array(), ws_typing_marks_read('{"5":[100,"  "]}'), 'a blank name');
	pg_assert_same(array(), ws_typing_marks_read('{"5":["soon","Ada"]}'), 'a time that is not a number');
	pg_assert_same(array(), ws_typing_marks_read('{"5":[100,["Ada"]]}'), 'a name that is not text');
	pg_assert_same(array(), ws_typing_marks_read('{"5":"Ada"}'), 'a mark that is not a pair');
}

// A stamp holds at most WS_TYPING_MAX_MARKS marks, whatever its text says.
function test_workspace_typing_reads_a_bounded_number_of_marks()
{
	$many = array();

	for ($i = 1; $i <= WS_TYPING_MAX_MARKS + 5; $i++) {
		$many[$i] = array(100, 'P' . $i);
	}

	pg_assert_same(WS_TYPING_MAX_MARKS, count(ws_typing_marks_read(json_encode($many))));
}

// A mark is shown for WS_TYPING_LIFE seconds and swept after.
function test_workspace_typing_marks_age()
{
	$marks = array(5 => array(1000, 'Ada'), 7 => array(1006, 'Linus'));

	pg_assert_same($marks, ws_typing_marks_live($marks, 1000 + WS_TYPING_LIFE - 1), 'both still live');
	pg_assert_same(array(7 => array(1006, 'Linus')), ws_typing_marks_live($marks, 1000 + WS_TYPING_LIFE), 'the older one aged out');
	pg_assert_same(array(), ws_typing_marks_live($marks, 1006 + WS_TYPING_LIFE), 'both aged out');
	pg_assert_same(array(5 => array(2000, 'Ada')), ws_typing_marks_live(array(5 => array(2000, 'Ada')), 1000), 'a mark from the future counts as now');
}

// Writing renews one's own mark, stopping takes it away, old marks go.
function test_workspace_typing_put()
{
	$marks = ws_typing_marks_put(array(), 5, 'Ada', true, 1000);
	pg_assert_same(array(5 => array(1000, 'Ada')), $marks, 'the first mark');

	$marks = ws_typing_marks_put($marks, 7, 'Linus', true, 1003);
	pg_assert_same(array(7 => array(1003, 'Linus'), 5 => array(1000, 'Ada')), $marks, 'the newest first');

	$marks = ws_typing_marks_put($marks, 5, 'Ada', true, 1004);
	pg_assert_same(array(5 => array(1004, 'Ada'), 7 => array(1003, 'Linus')), $marks, 'a renewed mark');

	pg_assert_same(array(7 => array(1003, 'Linus')), ws_typing_marks_put($marks, 5, '', false, 1005), 'stopped');
	pg_assert_same(array(5 => array(1004, 'Ada')), ws_typing_marks_put($marks, 9, '', false, 1003 + WS_TYPING_LIFE), 'an old mark swept on the way');
	pg_assert_same(array(), ws_typing_marks_put(array(), 5, '', true, 1000), 'no mark without a name');
	pg_assert_same(array(), ws_typing_marks_put(array(), 0, 'Ada', true, 1000), 'no mark without a person');
}

// A full stamp drops its oldest writer for a new one.
function test_workspace_typing_put_keeps_a_bounded_stamp()
{
	$marks = array();

	for ($i = 1; $i <= WS_TYPING_MAX_MARKS; $i++) {
		$marks = ws_typing_marks_put($marks, $i, 'P' . $i, true, 1000);
	}

	$marks = ws_typing_marks_put($marks, 99, 'Newest', true, 1001);

	pg_assert_same(WS_TYPING_MAX_MARKS, count($marks));
	pg_assert_true(isset($marks[99]), 'the new writer is kept');
	pg_assert_true(!isset($marks[1]), 'the first writer is dropped');
}

// The reader never sees their own mark; the others come longest-writing first.
function test_workspace_typing_names()
{
	$marks = array(9 => array(1005, 'Grace'), 5 => array(1000, 'Ada'), 7 => array(1003, 'Linus'));

	pg_assert_same(array('Ada', 'Linus', 'Grace'), ws_typing_names($marks, 1, 1006), 'everyone, the first writer first');
	pg_assert_same(array('Ada', 'Grace'), ws_typing_names($marks, 7, 1006), 'not the reader');
	pg_assert_same(array('Grace'), ws_typing_names($marks, 1, 1000 + WS_TYPING_LIFE + 3), 'not the aged');
	pg_assert_same(array(), ws_typing_names(array(5 => array(1000, 'Ada')), 5, 1001), 'alone');
}

// A channel, a discussion, a direct message and a guest's room keep a line;
// a talk with an assistant and a mailbox's room do not.
function test_workspace_typing_channels_with_a_line()
{
	pg_assert_true(ws_typing_channel_has_line(array('id' => 4, 'kind' => 'public')), 'a channel');
	pg_assert_true(ws_typing_channel_has_line(array('id' => 4, 'kind' => 'thread')), 'a discussion');
	pg_assert_true(ws_typing_channel_has_line(array('id' => 4, 'kind' => 'direct')), 'a direct message');
	pg_assert_true(!ws_typing_channel_has_line(array('id' => 4, 'kind' => 'assistant')), 'a talk with an assistant');
	pg_assert_true(!ws_typing_channel_has_line(array('id' => 4, 'kind' => 'mailbox')), 'a mailbox room');
	pg_assert_true(!ws_typing_channel_has_line(array('id' => 0, 'kind' => 'public')), 'no channel');
	pg_assert_true(!ws_typing_channel_has_line(null), 'nothing');
}

// The stamp sits under data/temp, one per channel.
function test_workspace_typing_stamp_path()
{
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/ws_typing_12', ws_typing_stamp_path('12'));
}
