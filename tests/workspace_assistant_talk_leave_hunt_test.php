<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the leave a person gives the assistant of
 * their talk for one job (includes/workspace/assistant_talk_leave.php): a
 * request that names a job which does not list it is a job of its own, a
 * job lists a request only below its most, a leave taken back stops the
 * next change of a run, the card's choice is decided under the work file's
 * lock, and "Go on" claims the request it takes up under its lock. What
 * reads the requests and changes needs the database and is held in source.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_talk_leave_hunt_job_holds()
{
	pg_assert_true(ws_talk_job_holds(7, array('job' => array(9, 12)), 12), 'a request "Go on" tied');
	pg_assert_true(ws_talk_job_holds(7, array(), 7), 'the first request itself');
	pg_assert_true(!ws_talk_job_holds(7, array('job' => array(9)), 12), 'not a request the job does not list');
	pg_assert_true(!ws_talk_job_holds(7, array('job' => array(9)), 0), 'nor no request');
}

function test_talk_leave_hunt_job_add()
{
	pg_assert_same(array(9), ws_talk_job_add(7, array(), 9), 'the first request "Go on" ties');
	pg_assert_same(array(9, 12), ws_talk_job_add(7, array('job' => array(9)), 12), 'one more');
	pg_assert_same(array(9), ws_talk_job_add(7, array('job' => array(9)), 9), 'a request listed once');
	pg_assert_same(null, ws_talk_job_add(7, array('job' => array(9)), 7), 'never the first request');
	pg_assert_same(null, ws_talk_job_add(7, array('job' => array(9)), 0), 'nor no request');

	$full = range(100, 100 + WS_TALK_JOB_MOST - 1);
	pg_assert_same(null, ws_talk_job_add(7, array('job' => $full), 999), 'a job at its most takes no other');
}

function test_talk_leave_hunt_first_of_unlisted()
{
	// A request whose file names a job that never listed it (a "Go on" the
	// job refused at its most, or a stray file) is a job of its own, so the
	// leave of that job does not reach it.
	$first = 999999911;
	$row = array('id' => 999999912, 'channel_id' => 3, 'requested_by' => 5);

	@unlink(ws_talk_work_path($first));
	@unlink(ws_talk_work_path($row['id']));

	ws_talk_work_file_change($first, function ($file) {
		$file['job'] = array(999999913);
		$file['leave'] = array('choice' => 'job', 'by' => 5, 'at' => 1, 'back_at' => 0);

		return $file;
	});
	ws_talk_work_file_change($row['id'], function ($file) use ($first) {
		$file['continues'] = $first;

		return $file;
	});

	pg_assert_same($row['id'], ws_talk_job_first_of($row), 'not followed to a job that does not list it');

	ws_talk_work_file_change($row['id'], function ($file) use ($row) {
		$file['continues'] = $row['id'];

		return $file;
	});

	pg_assert_same($row['id'], ws_talk_job_first_of($row), 'nor to itself');

	@unlink(ws_talk_work_path($first));
	@unlink(ws_talk_work_path($row['id']));
}

function test_talk_leave_hunt_change_keeps_file_on_null()
{
	// The card's choice and "Go on" decide inside the lock and answer null
	// when the file already holds another choice: the file stays as it was.
	$id = 999999914;
	@unlink(ws_talk_work_path($id));

	ws_talk_work_file_change($id, function ($file) {
		$file['leave'] = array('choice' => 'no', 'by' => 5, 'at' => 1, 'back_at' => 0);

		return $file;
	});

	pg_assert_same(false, ws_talk_work_file_change($id, function ($file) {
		return null;
	}), 'nothing written');
	pg_assert_same('no', ws_talk_work_file($id)['leave']['choice'], 'the first choice kept');

	@unlink(ws_talk_work_path($id));
}

function test_talk_leave_hunt_wired()
{
	$apply = pg_test_function_source('ws_talk_leave_apply');
	pg_assert_contains('ws_talk_work_file((int) $first_id)', $apply, 'the leave read again before each change');

	$decide = pg_test_function_source('ws_talk_leave_decide');
	pg_assert_contains('if (ws_talk_leave_clean($file[\'leave\'] ?? null) !== null) {', $decide, 'a choice decided under the lock');
	pg_assert_contains("(\$choice === 'job') ? (int) \$row['id'] : 0", $decide, '"For this job" stops when taken back meanwhile');

	$run = pg_test_function_source('ws_talk_job_leave_run');
	pg_assert_contains('false, $first)', $run, 'a later request\'s run stops when taken back meanwhile');

	$continue = pg_test_function_source('ws_talk_job_continue');
	pg_assert_contains("(int) (\$file['continued_by'] ?? 0) !== (int) \$claim", $continue, 'an answer taken up once, by the "Go on" that holds its claim');
	pg_assert_contains('ws_talk_job_add((int) $first_id, $file, $new)', $continue, 'listed only below the job\'s most');
	pg_assert_true(strpos($continue, "\$file['continues']") > strpos($continue, 'ws_talk_job_add('), 'the new request names its job last');
	pg_assert_contains('ws_talk_job_leave_run($row)', $continue, 'an answer stored before the tie is applied under the leave');

	pg_assert_contains('ws_talk_job_leave_run($row)', pg_test_function_source('ws_talk_job_answered'));
}
