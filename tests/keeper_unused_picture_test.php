<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a run of the Site keeper whose article was refused: it changed
 * nothing, and the picture it drew for it goes (keeper_unused_picture.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_assist_record_new_test.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/keeper_unused_picture.php');

function keeper_unused_picture_test_config($more = array())
{
	return $more + array('made' => array(
		array('id' => 'm1', 'kind' => 'picture', 'token' => '', 'file_id' => 5, 'name' => 'a.png', 'time' => 100),
		array('id' => 'm2', 'kind' => 'picture', 'token' => '', 'file_id' => 6, 'name' => 'b.png', 'time' => 100),
	));
}

function test_keeper_unused_picture_run_that_made_no_record()
{
	$none = array('proposed' => 0, 'applied' => 0);
	$refused = keeper_unused_picture_test_config(array('record_refused' => 'record_new'));

	pg_assert_true(ws_keeper_run_unused($refused, array(), $none));
	pg_assert_false(ws_keeper_run_unused(keeper_unused_picture_test_config(), array(), $none), 'a duty that was asked for a picture alone');
	pg_assert_false(ws_keeper_run_unused($refused, array(), array('proposed' => 1, 'applied' => 0)));
	pg_assert_false(ws_keeper_run_unused($refused, array(), array('proposed' => 1, 'applied' => 1)));
	pg_assert_false(ws_keeper_run_unused(array('record_refused' => 'record_new'), array(), $none), 'it made nothing');

	foreach (array('twin' => array(), 'factless' => array(), 'unread' => array('record_type' => 'record_new'), 'unsaid' => array('record_type' => 'product_new')) as $why => $values) {
		pg_assert_true(ws_keeper_run_unused(keeper_unused_picture_test_config(), array(array('kind' => 'refused', 'values' => array('why' => $why) + $values)), $none), $why);
	}

	pg_assert_false(ws_keeper_run_unused(keeper_unused_picture_test_config(), array(array('kind' => 'refused', 'values' => array('why' => 'unread', 'record_type' => 'page_text'))), $none), 'another change was refused');

	foreach (array('full' => true, 'waits' => true, 'site' => false) as $why => $is) {
		pg_assert_same($is, ws_keeper_run_unused(keeper_unused_picture_test_config(), array(array('kind' => 'not_done', 'values' => array('why' => $why))), $none), $why);
	}

	// Other things it made are a change of their own.
	pg_assert_false(ws_keeper_run_unused($refused + array('posts' => array(array('token' => '', 'record_id' => 4))), array(), $none));
	pg_assert_false(ws_keeper_run_unused($refused + array('live_pages' => array(array('token' => '', 'file_id' => 4))), array(), $none));
	pg_assert_false(ws_keeper_run_unused($refused + array('live_edits' => array(1)), array(), $none));
	$document = $refused;
	$document['made'][] = array('id' => 'm3', 'kind' => 'document', 'token' => '', 'file_id' => 7, 'name' => 'c.md');
	pg_assert_false(ws_keeper_run_unused($document, array(), $none), 'a document is read by people');
}

function test_keeper_unused_picture_which_go()
{
	$config = keeper_unused_picture_test_config(array('record_refused' => 'record_new'));
	// Once applied, the field names the public file and keeps the job's own id in put.
	$offer = function ($id, $status) {
		$field = ($status === 'applied') ? array('to' => array('cover' => array('id' => 7030)), 'put' => array(array('id' => $id))) : array('to' => array('cover' => array('id' => $id)));

		return array('status' => $status, 'fields' => json_encode(array(array('name' => 'files') + $field)));
	};

	pg_assert_same(array('m1', 'm2'), array_column(ws_keeper_pictures_unused($config, array(), 'nothing'), 'id'));
	pg_assert_same(array('m2'), array_column(ws_keeper_pictures_unused($config, array($offer('m2', 'dismissed')), 'rejected'), 'id'), 'what the dismissed card offered, no more');
	pg_assert_same(array(), ws_keeper_pictures_unused($config, array($offer('m2', 'dismissed'), $offer('m2', 'pending')), 'rejected'), 'a card still offers it');
	pg_assert_same(array(), ws_keeper_pictures_unused($config, array($offer('m2', 'dismissed'), $offer('m2', 'applied')), 'rejected'));

	// A run of two articles: each picture goes by its own article.
	$two = array($offer('m1', 'applied'), $offer('m2', 'dismissed'));

	foreach (array('changed', 'question') as $outcome) {
		pg_assert_same(array('m2'), array_column(ws_keeper_pictures_unused($config, $two, $outcome), 'id'), $outcome);
		pg_assert_same(array(), ws_keeper_pictures_unused($config, array($offer('m2', 'applied'), $offer('m2', 'dismissed')), $outcome), 'both articles have it');
		pg_assert_same(array(), ws_keeper_pictures_unused($config, array(), $outcome), 'no article was offered with one');
	}

	foreach (array('partial', 'failed') as $outcome) {
		pg_assert_same(array(), ws_keeper_pictures_unused($config, $two, $outcome), 'its next try takes them along: ' . $outcome);
	}
}

function test_keeper_unused_picture_one_a_person_touched_stays()
{
	$one = array('name' => 'a.png', 'time' => 100);
	$file = array('name' => 'a.png', 'user' => PG_SITE_KEEPER_ID, 'timestamp' => 100, 'folder' => 9);

	pg_assert_true(ws_keeper_picture_own($one, $file, 9));
	pg_assert_false(ws_keeper_picture_own($one, array('user' => 74) + $file, 9));
	pg_assert_false(ws_keeper_picture_own($one, array('name' => 'cover.png') + $file, 9), 'renamed');
	pg_assert_false(ws_keeper_picture_own($one, array('folder' => 12) + $file, 9), 'moved');
	pg_assert_false(ws_keeper_picture_own($one, array('timestamp' => 400) + $file, 9), 'drawn over');
	pg_assert_false(ws_keeper_picture_own($one, null, 9));
	pg_assert_false(ws_keeper_picture_own($one, $file, 0));
}

function test_keeper_unused_picture_source()
{
	$settle = pg_test_function_source('ws_assist_job_settle') . pg_test_function_source('ws_assist_job_ended');
	pg_assert_contains('ws_keeper_run_unused(', $settle);
	pg_assert_contains('ws_keeper_pictures_clear(', $settle);
	pg_assert_true(strpos($settle, 'ws_keeper_pictures_clear(') > strpos($settle, 'mysqli_affected_rows'), 'once, by the worker that ended the job');

	$clear = pg_test_function_source('ws_keeper_pictures_clear');
	pg_assert_contains('pg_user_id_is_keeper(', $clear, 'a person\'s flow keeps what it made');
	pg_assert_contains('ws_assist_picture_on_site(', $clear);
	pg_assert_contains('ws_keeper_picture_held(', $clear);
	pg_assert_contains("'delete'", $clear, 'the Recycle Bin');

	$held = pg_test_function_source('ws_keeper_picture_held');

	foreach (array('ws_notes', 'ws_tasks', 'ws_wtable_rows', 'ws_messages', 'ws_refs', 'order_item_proofs') as $table) {
		pg_assert_contains($table, $held, 'what names it');
	}

	pg_assert_contains("'pending'", $held, 'a card that waits');
}
