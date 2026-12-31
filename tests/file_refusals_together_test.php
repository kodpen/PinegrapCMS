<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Many files asked about together (pg_files_open(), pg_files_open_by() and
 * pg_files_refusals(), includes/fn/file_open.php) get the answer each gets on
 * its own, in a number of queries that does not grow with the files, and a
 * query that fails opens nothing. The rule runs over a copy of its tables
 * (tests/helpers/file_refusals_run.php): files of folders, forms, messages on
 * records, channels, notes, chats, orders, volunteers, the ERP and the
 * Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function file_refusals_run($road, $who, $fail = '')
{
	static $runs = array();

	$key = $road . ' ' . $who . ' ' . $fail;

	if (!isset($runs[$key])) {
		$out = array();
		exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/file_refusals_run.php', $road, $who, $fail))) . ' 2>&1', $out);
		$parts = explode('@@RESULT@@', implode("\n", $out));
		$answer = json_decode((string) end($parts), true);
		pg_assert_same('', trim($parts[0]), $key . ': the run prints nothing else');
		$runs[$key] = is_array($answer) ? $answer : array('answers' => array(), 'queries' => 0, 'failed' => 0, 'longest' => 0, 'refused' => 0);
	}

	return $runs[$key];
}

// file => "open", "designed" (a page of the visual editor opened it) or why
// it is refused.
function file_refusals_told($run)
{
	return array_map(function ($answer) {
		return $answer['open'] ? ($answer['designed'] ? 'designed' : 'open') : $answer['reason'];
	}, $run['answers']);
}

function file_refusals_people()
{
	return array('nobody', 'administrator', 'manager', 'folder_right', 'form_editor', 'sender', 'stranger', 'watcher', 'erp_right', 'orders_right', 'channel_member', 'proven', 'contact_side');
}

function test_file_refusals_together_answer_as_one_by_one()
{
	foreach (file_refusals_people() as $person) {
		foreach (array($person, 'session:' . $person) as $who) {
			$one = file_refusals_run('one', $who)['answers'];

			pg_assert_same(true, count($one) > 100, $who . ': files of every kind');
			pg_assert_same($one, file_refusals_run('many', $who)['answers'], $who);
		}
	}
}

function test_file_refusals_for_several_people_answer_as_one_by_one()
{
	$by = file_refusals_run('by', 'nobody')['answers'];

	foreach (file_refusals_people() as $person) {
		pg_assert_same(file_refusals_run('one', $person)['answers'], $by[$person] ?? null, $person);
	}
}

// What each kind of file answers, so the two roads cannot agree on a wrong
// one.
function test_file_refusals_of_every_kind()
{
	$kinds = array(
		'public' => array('nobody' => 'open', 'stranger' => 'open'),
		'private' => array('nobody' => 'private', 'stranger' => 'private_ended', 'folder_right' => 'open', 'manager' => 'open'),
		'registration_folder' => array('nobody' => 'registration', 'stranger' => 'open'),
		'membership' => array('nobody' => 'membership', 'stranger' => 'membership_none', 'contact_side' => 'open'),
		'guest' => array('nobody' => 'guest', 'stranger' => 'open'),
		'DKIM.key' => array('nobody' => 'withheld', 'administrator' => 'withheld'),
		'erp-1.pdf' => array('nobody' => 'erp', 'folder_right' => 'erp', 'erp_right' => 'open', 'manager' => 'open'),
		'channel_public' => array('nobody' => 'private', 'channel_member' => 'open'),
		'channel_private' => array('nobody' => 'private', 'manager' => 'workspace', 'channel_member' => 'open'),
		'channel_below' => array('manager' => 'workspace', 'channel_member' => 'open'),
		'ws-62-1764900000-0a1b.pdf' => array('stranger' => 'workspace', 'manager' => 'workspace', 'channel_member' => 'open'),
		'ws-63-1764900000-0a1b.pdf' => array('channel_member' => 'workspace', 'administrator' => 'workspace'),
		'note' => array('nobody' => 'private', 'manager' => 'note', 'channel_member' => 'private'),
		'note_shared' => array('manager' => 'note', 'channel_member' => 'open'),
		'note_left' => array('manager' => 'left', 'channel_member' => 'open', 'administrator' => 'open'),
		'chat' => array('nobody' => 'chat', 'manager' => 'chat', 'sender' => 'open', 'orders_right' => 'open', 'administrator' => 'open'),
		'product_form' => array('nobody' => 'product_form', 'stranger' => 'product_form', 'sender' => 'open', 'orders_right' => 'open'),
		'order_proof' => array('nobody' => 'order_proof', 'stranger' => 'order_proof', 'sender' => 'open', 'orders_right' => 'open'),
		'volunteer-doc-1.pdf' => array('nobody' => 'volunteer', 'stranger' => 'volunteer', 'watcher' => 'open', 'contact_side' => 'open'),
		'bin_public' => array('nobody' => 'private', 'stranger' => 'private', 'administrator' => 'open'),
		'bin_folder' => array('stranger' => 'private', 'folder_right' => 'open'),
		'bin_place_gone' => array('manager' => 'bin', 'administrator' => 'open'),
		'copy_of_private' => array('nobody' => 'private', 'folder_right' => 'open'),
		'copy_of_form_plain' => array('stranger' => 'attachment', 'folder_right' => 'open'),
		'copy_of_gone' => array('administrator' => 'source'),
		// Uploads: seen by nobody but the form's staff, in a classic list, in
		// an item view of the records' own people, on a designed page.
		'form_plain' => array('nobody' => 'attachment', 'sender' => 'attachment', 'folder_right' => 'open', 'form_editor' => 'attachment'),
		'classic_plain' => array('nobody' => 'open', 'stranger' => 'open'),
		'classic_draft' => array('nobody' => 'attachment', 'stranger' => 'attachment', 'folder_right' => 'open'),
		'classic_mine_draft' => array('stranger' => 'attachment', 'sender' => 'open'),
		'classic_watched' => array('stranger' => 'attachment', 'watcher' => 'open'),
		'classic_address' => array('stranger' => 'attachment', 'proven' => 'open'),
		'classic_secret' => array('nobody' => 'attachment', 'stranger' => 'attachment'),
		'classic_secret_mine' => array('stranger' => 'attachment', 'sender' => 'open'),
		'designed_plain' => array('session:nobody' => 'designed', 'nobody' => 'attachment'),
		'designed_closed' => array('session:nobody' => 'attachment', 'session:stranger' => 'attachment'),
		'designed_secret' => array('session:nobody' => 'attachment'),
		'designed_private_mine' => array('session:stranger' => 'private_ended'),
		// Messages on records.
		'message_312_plain' => array('nobody' => 'open'),
		'message_312_closed' => array('nobody' => 'attachment', 'stranger' => 'attachment', 'folder_right' => 'open'),
		'message_313_plain' => array('nobody' => 'attachment', 'stranger' => 'open'),
		'message_302_mine' => array('nobody' => 'attachment', 'stranger' => 'attachment', 'sender' => 'open'),
		'message_302_watched' => array('stranger' => 'attachment', 'watcher' => 'open'),
		'message_302_address' => array('stranger' => 'attachment', 'proven' => 'open'),
		'message_311_mine' => array('stranger' => 'attachment', 'sender' => 'open'),
		'message_hidden' => array('nobody' => 'attachment', 'stranger' => 'attachment'),
		'message_post' => array('nobody' => 'open'),
		'message_twice' => array('nobody' => 'open'),
	);

	foreach ($kinds as $file => $answers) {
		foreach ($answers as $who => $answer) {
			pg_assert_same($answer, file_refusals_told(file_refusals_run('many', $who))[$file] ?? null, $file . ' for ' . $who);
		}
	}
}

// Asked with the others and answered by no row.
function test_file_refusals_without_a_match_stay_closed()
{
	foreach (array('nobody', 'session:nobody', 'stranger', 'session:stranger', 'session:sender') as $who) {
		$told = file_refusals_told(file_refusals_run('many', $who));

		foreach (array('form_gone', 'upload_unknown', 'message_gone_302', 'message_gone_312', 'message_page_gone') as $file) {
			pg_assert_same('attachment', $told[$file] ?? null, $file . ' for ' . $who);
		}
	}
}

// Every query the uploads and the messages are asked with, made to fail:
// what it answers for is refused and no file opens that it did not open.
function test_file_refusals_a_failed_query_opens_nothing()
{
	$queries = array(
		'the comments' => array('/FROM comments/', 'nobody', array('message_312_plain', 'message_post', 'message_303_plain')),
		'the submitted forms' => array('/FROM form_data\s+LEFT JOIN forms/', 'nobody', array('classic_plain', 'classic_mine')),
		'the lists' => array('/FROM page\s+LEFT JOIN form_list_view_pages/', 'nobody', array('classic_plain')),
		'the records of a list' => array("/SELECT forms\.id FROM forms.*forms\.page_id = '101'/s", 'nobody', array('classic_plain')),
		'the item views' => array('/FROM form_item_view_pages/', 'sender', array('classic_secret_mine', 'message_302_mine', 'message_303_plain')),
		'the records of the comments' => array('/FROM forms\s+LEFT JOIN page/', 'sender', array('message_302_mine', 'message_311_mine', 'message_312_plain')),
		'the records a view shows' => array("/SELECT forms\.id FROM forms/", 'nobody', array('message_312_plain')),
		'the records\' addresses' => array("/contact_field = 'email_address'/", 'proven', array('classic_address', 'message_302_address')),
		'the watchers' => array('/FROM watchers/', 'watcher', array('classic_watched', 'message_302_watched')),
		'the records of the person' => array('/FROM form_data\s+INNER JOIN files/', 'session:sender', array()),
		'the widgets' => array('/FROM shared_components/', 'session:nobody', array('designed_plain')),
	);

	foreach ($queries as $what => $made) {
		$whole = file_refusals_told(file_refusals_run('many', $made[1]));
		$run = file_refusals_run('many', $made[1], $made[0]);
		$told = file_refusals_told($run);

		pg_assert_same(true, $run['failed'] > 0, $what . ': the query was asked');
		pg_assert_same(count($whole), count($told), $what . ': every file is answered');

		foreach ($made[2] as $file) {
			pg_assert_same(array(true, false), array(in_array($whole[$file], array('open', 'designed'), true), in_array($told[$file], array('open', 'designed'), true)), $what . ': ' . $file);
		}

		foreach ($told as $file => $answer) {
			if (in_array($answer, array('open', 'designed'), true)) {
				pg_assert_same(true, in_array($whole[$file], array('open', 'designed'), true), $what . ' failed and opened ' . $file);
			}
		}
	}
}

// 2,400 files, 500 at a time: the queries grow with the kinds, not the files,
// and none names more than 500 of them.
function test_file_refusals_ask_many_files_together()
{
	foreach (array('nobody', 'session:sender', 'session:stranger') as $who) {
		$run = file_refusals_run('bulk', $who);

		pg_assert_same(true, $run['refused'] > 1000, $who . ': most are closed');
		pg_assert_same(true, $run['queries'] < 500, $who . ': ' . $run['queries'] . ' queries');
		pg_assert_same(500, $run['longest'], $who . ': the longest list of ids');
	}
}
