<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An erasure of a person's data and the files an import of corrected records
 * keeps (includes/fn/record_import_erase.php): the person's records leave
 * the plan, the skipped list and the restore file, everybody else in them
 * can still be put back, and a preview made before it cannot be confirmed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_erase.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_waiting_imports.php');

/**
 * Writes a run of three changes (records 11, 12, 13), a line left out and
 * two new lines; the write has reached the first $reached lines.
 */
function record_import_erase_test_run($reached, $status)
{
	$token = bin2hex(random_bytes(16));
	$change = function ($line, $id) {
		return array('kind' => 'change', 'line' => $line, 'key' => 'a "id":99 ' . $id, 'id' => $id, 'code' => 'CODE' . $id, 'hash' => 'h', 'fields' => array(5 => array('was' => array(array('old' . $id, 'standard', 0)), 'now' => array('new' . $id))));
	};
	$lines = array($change(2, 11), array('kind' => 'left', 'line' => 3, 'key' => 'ada@example.com', 'reason' => 'x'), array('kind' => 'new', 'line' => 4, 'key' => 'first new', 'values' => array(5 => array('v')), 'complete' => 1), $change(5, 12), array('kind' => 'new', 'line' => 6, 'key' => 'second new', 'values' => array(5 => array('v')), 'complete' => 1), $change(7, 13));
	$plan = '';
	$offset = 0;

	foreach ($lines as $index => $line) {
		$plan .= json_encode($line) . "\n";
		$offset = ($index < $reached) ? strlen($plan) : $offset;
	}

	$csv = "restore of " . $token;
	$state = array('status' => $status, 'page_id' => 7, 'user_id' => 1, 'created' => 100, 'confirmed' => 100, 'add_new' => true, 'restore' => '', 'counts' => array('change' => 3, 'new' => 2, 'same' => 0, 'left' => 1), 'fields' => array(5 => 1), 'offset' => $offset, 'hashes' => array(hash('sha256', $csv)), 'done' => array('changed' => ($reached >= 4) ? 2 : 1, 'added' => 1, 'skipped' => ($reached >= 6) ? 1 : 0), 'headings' => array());

	pg_record_import_directory();
	file_put_contents(pg_record_import_path($token, 'plan'), $plan);
	file_put_contents(pg_record_import_path($token, 'csv'), $csv);
	file_put_contents(pg_record_import_path($token, 'skipped'), ($reached >= 6) ? json_encode(array('kind' => 'skipped', 'line' => 7, 'key' => 'k', 'id' => 13, 'code' => 'CODE13', 'reason' => 'x')) . "\n" : '');
	pg_record_import_state_write($token, $state);

	return array($token, $state);
}

function record_import_erase_test_plan($token)
{
	return array_map(function ($text) {
		return json_decode($text, true);
	}, file(pg_record_import_path($token, 'plan')));
}

function test_record_import_erase_takes_the_record_out_and_leaves_the_others()
{
	list($token, $state) = record_import_erase_test_run(6, 'done');

	try {
		pg_assert_same(array(11, 12, 13), array_keys(pg_record_import_plan_ids($token)), 'the ids, not what a key looks like');
		pg_assert_same(true, pg_record_import_erase_files($token, $state, array(12 => true)));

		$plan = record_import_erase_test_plan($token);
		pg_assert_same(array(11, 13), array_column($plan, 'id'), 'only the erased record is gone, and every line without an id');
		pg_assert_same(array(array('old11', 'standard', 0)), $plan[0]['fields'][5]['was'], 'the others hold what they were');
		pg_assert_same(array(11, 13), array_keys(pg_record_import_plan_ids($token)), 'read again after the change');

		$after = pg_record_import_state_read($token);
		pg_assert_same($state['hashes'], $after['hashes'], 'a file downloaded before is still known');
		pg_assert_same(array('changed' => 1, 'added' => 1, 'skipped' => 1), $after['done']);
		pg_assert_same(filesize(pg_record_import_path($token, 'plan')), $after['offset'], 'the run stays at its end');
		pg_assert_same(false, is_file(pg_record_import_path($token, 'csv')), 'the restore file is made again without the record');
		pg_assert_same(array(13), array_keys(pg_record_import_skipped_ids($token)));
	} finally {
		pg_record_import_delete($token);
	}
}

function test_record_import_erase_leaves_a_restore_file_without_the_record_as_it_is()
{
	list($token, $state) = record_import_erase_test_run(6, 'done');

	try {
		pg_assert_same(true, pg_record_import_erase_files($token, $state, array(999 => true)));
		pg_assert_same(true, is_file(pg_record_import_path($token, 'csv')));
		pg_assert_same(false, strpos(file_get_contents(pg_record_import_path($token, 'plan')), 'ada@example.com'), 'a line left out names no record, so it goes');
		pg_assert_same(false, strpos(file_get_contents(pg_record_import_path($token, 'plan')), 'first new'), 'so does a new line');
	} finally {
		pg_record_import_delete($token);
	}
}

// A run cut in between goes on at its place; what it had still to add it
// names as not added.
function test_record_import_erase_in_the_middle_of_a_write()
{
	foreach (array(11 => 0, 13 => 1) as $id => $changed) {
		list($token, $state) = record_import_erase_test_run(3, 'writing');

		try {
			pg_assert_same(true, pg_record_import_erase_files($token, $state, array($id => true)));
			$after = pg_record_import_state_read($token);
			pg_assert_same($changed, $after['done']['changed'], 'record ' . $id);

			$rest = substr(file_get_contents(pg_record_import_path($token, 'plan')), $after['offset']);
			$rest = array_map(function ($text) {
				return json_decode($text, true);
			}, explode("\n", trim($rest)));
			pg_assert_same(12, $rest[0]['id'], 'the next line is the one it stood at');
			pg_assert_same(array('kind' => 'new', 'line' => 6, 'key' => '', 'erased' => true), $rest[1]);
			pg_assert_same(($id === 11) ? 13 : null, $rest[2]['id'] ?? null);
		} finally {
			pg_record_import_delete($token);
		}
	}

	pg_assert_contains("if (!empty(\$entry['erased'])) {", pg_test_function_source('pg_record_import_write_part'), 'the write adds no such line');
}

// No record left: the files go; the state stays for its days, so a copy
// downloaded before is no ordinary file that would add the person again.
function test_record_import_erase_of_every_record_brings_nobody_back()
{
	list($token, $state) = record_import_erase_test_run(6, 'done');
	$copy = tempnam(sys_get_temp_dir(), 'pgri');
	copy(pg_record_import_path($token, 'csv'), $copy);

	try {
		pg_assert_same(true, pg_record_import_erase_files($token, $state, array(11 => true, 12 => true, 13 => true)));

		foreach (array('plan', 'csv', 'skipped') as $part) {
			pg_assert_same(false, is_file(pg_record_import_path($token, $part)), $part);
		}

		pg_assert_same($token, pg_record_import_known(7, $copy), 'the copy is still known');
		$added = 0;
		$message = pg_record_import_read_restore(array('restore' => $token, 'page_id' => 7), function () use (&$added) {
			$added++;

			return true;
		});
		pg_assert_same(0, $added);
		pg_assert_contains('nothing to put back', $message);
		pg_assert_same(true, pg_record_import_erase_files($token, pg_record_import_state_read($token), array(11 => true)), 'a second erasure');
	} finally {
		unlink($copy);
		pg_record_import_delete($token);
	}
}

function test_record_import_preview_before_an_erasure_is_outdated()
{
	$path = PG_FUNCTIONS_DIR . '/data/record_imports/erased';
	pg_record_import_directory();
	$before = is_file($path) ? file_get_contents($path) : null;

	try {
		file_put_contents($path, '200');
		pg_assert_same(true, pg_record_import_outdated(array('created' => 200)));
		pg_assert_same(false, pg_record_import_outdated(array('created' => 201)));
		pg_assert_same(false, in_array('erased', pg_record_import_tokens(), true), 'the mark is no run');
	} finally {
		($before === null) ? unlink($path) : file_put_contents($path, $before);
	}

	foreach (array('pg_record_import_preview', 'pg_record_import_write', 'pg_record_import_screen_run') as $function) {
		pg_assert_contains('pg_record_import_outdated($state)', pg_test_function_source($function), $function);
	}

	$erase = pg_test_function_source('pg_record_import_erase');
	pg_assert_true(strpos($erase, "record_imports/erased'") < strpos($erase, 'pg_record_import_erase_run('), 'marked before the first file is read');
}

// The previews end before the erasure writes, and hold no record when its
// entry counts: the number is taken first and handed on.
function test_record_import_erase_counts_the_previews_that_end_first()
{
	eval('namespace PgRecordImportEraseHold;
		class runs { public static $kept = array(array("preview", 11), array("done", 11), array("done", 12)); }
		function pg_privacy_imports_mark($emails) { return array(); }
		function pg_list_run_erase($emails, $apply) { return 0; }
		function pg_record_import_tokens() { return runs::$kept; }
		function pg_record_import_erase($ids, $apply) {
			$held = count(array_filter(runs::$kept, function ($run) use ($ids) { return in_array($run[1], $ids, true); }));
			runs::$kept = $apply ? array_filter(runs::$kept, function ($run) { return $run[0] !== "preview"; }) : runs::$kept;
			return $held;
		}
		' . pg_test_function_source('pg_privacy_imports_hold'));

	$scope = array('emails' => array(), 'plain_emails' => array(), 'revision_form_ids' => array(11));
	$held = \PgRecordImportEraseHold\pg_privacy_imports_hold($scope);
	pg_assert_same(array('record_imports' => 2), $held['tables'], 'the preview and the confirmed run');
	pg_assert_same(1, \PgRecordImportEraseHold\pg_record_import_erase(array(11), false), 'the preview is over');

	$held = \PgRecordImportEraseHold\pg_privacy_imports_hold(array('revision_form_ids' => array(99)) + $scope);
	pg_assert_same(array(), $held['tables'], 'none holds the record');
}

function test_record_import_erase_is_an_entry_of_the_erasure()
{
	$entry = pg_privacy_erase_tables()['record_imports'];
	pg_assert_same('pg_record_import_erase', $entry['files']);
	pg_assert_true(in_array('record_imports', pg_privacy_rule_entries('forms'), true), 'the retention rule of form submissions too');

	$run = pg_test_function_source('pg_privacy_erase_run');
	pg_assert_true(strpos($run, "isset(\$spec['files'])") < strpos($run, 'pg_schema_has($table)'), 'it has no table to look for');
	pg_assert_same('pg_record_import_files_kept', pg_privacy_inventory()['record_imports']['files']);
}

// Every button of the screen that writes, removes or downloads asks for the
// token, and the download asks who may edit the form's records.
function test_record_import_screen_posts_are_checked()
{
	$post = pg_test_function_source('pg_record_import_screen_post');
	pg_assert_true(strpos($post, 'validate_token_field()') < strpos($post, "'download')", strpos($post, 'validate_token_field()')), 'the token first');
	pg_assert_contains('pg_record_import_restore_file($user, $token)', $post);
	pg_assert_contains('pg_record_import_open($user, $token, false)', pg_test_function_source('pg_record_import_restore_file'));

	$ajax = pg_test_function_source('pg_record_import_screen_ajax');
	pg_assert_true(strpos($ajax, 'hash_equals(') < strpos($ajax, 'pg_record_import_write('), 'a part of the write');
}

function test_record_import_screen_escapes_the_file()
{
	$row = array('line' => 2, 'key' => '<b>k</b>', 'id' => 4, 'code' => 'C', 'reason' => '<i>r</i>', 'fields' => array(array('label' => '<u>l</u>', 'old' => '', 'new' => '<script>n</script>')));

	foreach (array('change', 'left', 'skipped', 'new') as $show) {
		pg_assert_same(0, preg_match('/<(b|i|u|script)>/', pg_record_import_screen_row($show, $row)), $show);
	}

	pg_assert_contains('rowspan="1"', pg_record_import_screen_row('change', $row));
}
