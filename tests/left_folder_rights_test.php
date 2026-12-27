<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rights on a folder a deleted note or conversation left
 * behind: they are given, changed and taken only by who may open its files
 * (pg_folders_right_refused_ids(), includes/fn/file_open.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function left_folder_rights_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function left_folder_rights_test_run()
{
	static $result = null;

	if ($result === null) {
		// The code the helper runs counts the days it gives from its own today.
		list($lines, $until) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/left_folder_rights_run.php') . ' 2>&1', $lines);

			return array($lines, date('Y-m-d', strtotime('+30 day')));
		});
		$parts = explode('@@RESULT@@', implode("\n", $lines));
		pg_assert_same(2, count($parts), substr($parts[0], 0, 1500));
		pg_assert_same('', trim($parts[0]), 'no notice');
		$result = json_decode($parts[1] ?? '', true);

		if (is_array($result)) {
			$result['until'] = $until;
		}
	}

	return is_array($result) ? $result : array();
}

function test_left_folder_rights_who_is_refused()
{
	pg_assert_same(array('administrator' => array(), 'manager' => array(62, 70, 71, 74), 'author' => array(62)), left_folder_rights_test_run()['refused'],
		'a note\'s author passes on it, emptied or in the bin too; an ordinary and a live folder are never held');
}

function test_left_folder_rights_move_asks_the_same()
{
	$run = left_folder_rights_test_run();

	pg_assert_same($run['refused'], $run['move'], 'a folder with no file in it any more, and one in the bin, too');
}

// 9999-12-31 tells a deleted note's author, so nobody gives it by typing it.
function test_left_folder_rights_typed_end()
{
	$typed = left_folder_rights_test_run()['typed'];
	$refused = 'The access to Folder 6 cannot end on the last day of the year 9999 or later. For an access without end, leave the end date empty.';

	foreach (array('9999-12-31', '9999-012-31', '10000-01-01') as $end) {
		pg_assert_same(array('error', '', 0), $typed['dialog']['new'][$end], 'dialog, nothing written: ' . $end);
		pg_assert_contains($refused, $typed['form']['new'][$end][0], 'form: ' . $end);
		pg_assert_same('', $typed['form']['new'][$end][1], 'nor does the save itself store it: ' . $end);
	}

	pg_assert_same(array('success', '1 9999-12-30', 1), $typed['dialog']['new']['9999-12-30']);
	pg_assert_same(array('passed', '1 9999-12-30'), $typed['form']['new']['9999-12-30']);
	pg_assert_same(array('success', '1 9999-12-31', 1), $typed['dialog']['held']['9999-12-31'], 'a row that has it is saved unchanged');
	pg_assert_same(array('passed', '1 9999-12-31'), $typed['form']['held']['9999-12-31']);
	pg_assert_same('error', $typed['dialog']['held']['10000-01-01'][0]);
}

// The access dialog checks the whole request before its first write.
function test_left_folder_rights_a_refused_request_writes_nothing()
{
	$order = left_folder_rights_test_run()['order'];
	$refused = array('error: Access denied', 0, '1 2099-01-01');

	foreach (array('', 'public', 'guest', 'registration', 'membership', 'private') as $access) {
		pg_assert_same($refused, $order['both'][$access], 'the type beside the rights: ' . $access);
		pg_assert_same(array('success', 1, '1 2099-01-01'), $order['type'][$access], 'the type alone: ' . $access);
		pg_assert_same(array('success', 1, '2 '), $order['manager'][$access], 'a manager, both: ' . $access);
	}

	pg_assert_same($refused, $order['rights'], 'the rights alone');
	pg_assert_same($refused, $order['none'], 'an empty list of rights');
	pg_assert_same(array('error: Invalid request.', 0, '1 2099-01-01'), $order['unknown'], 'a type that does not exist');
}

// A new writer of folder rights is added here with where its end date comes
// from: typed (pg_folder_right_end()), counted (9999-12-30 at the latest) or
// none.
function test_left_folder_rights_every_writer_is_known()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && (strpos($path, 'data/') !== 0) && (strpos($path, 'includes/migrations/') !== 0)
			&& preg_match('/(INSERT\s+(IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE)\s+`?aclfolder\b/i', (string) file_get_contents($file->getPathname()))) {
			$found[] = $path;
		}
	}

	sort($found);

	pg_assert_same(array('import_users.php', 'includes/explorer/handle_folder_access.php', 'includes/fn/form_gives.php', 'includes/fn/order_completion.php',
		'includes/forms/user_form.php', 'includes/workspace/files.php', 'includes/workspace/notes.php'), $found);
	pg_assert_contains('pg_user_form_check_expiry_dates($_POST)', left_folder_rights_test_source('import_users.php'), 'the import stops on such a date');
	pg_assert_contains('pg_user_form_check_expiry_dates($_POST, $audit_user_id)', left_folder_rights_test_source('edit_user.php'), 'Edit User knows the rows there');
}

function test_left_folder_rights_restore_asks_of_an_emptied_folder()
{
	pg_assert_contains('foreach (pg_folders_right_refused_ids($chosen, $user) as $folder_id)', left_folder_rights_test_source('includes/explorer/handle_recycle.php'));
}

function test_left_folder_rights_access_dialog()
{
	$dialog = left_folder_rights_test_run()['dialog'];

	foreach ($dialog as $who => $folders) {
		foreach ($folders as $folder => $was) {
			$refused = in_array($folder, array('administrator' => array(), 'manager' => array(62, 70, 71, 74), 'author' => array(62))[$who], true);
			$sentence = 'error: Folder ' . $folder . ' holds files you may not open, so its access was not changed.';

			pg_assert_same($refused ? array($sentence, $sentence, array(), 0) : array('success', 'success', array($folder => '1 2099-01-01'), 1), $was, $who . ' ' . $folder);
		}
	}
}

function test_left_folder_rights_user_form()
{
	$run = left_folder_rights_test_run();
	$kept = array(74 => '1 2099-01-01');

	pg_assert_same(array(6 => '1 ', 60 => '1 ', 62 => '1 2099-12-31', 70 => '1 ') + $kept, $run['form']['administrator'], 'an administrator saves every one');
	pg_assert_same(array(6 => '1 ', 60 => '1 ', 70 => '2 ') + $kept, $run['form']['manager'], 'left as it was, neither given nor lost');
	pg_assert_same(array(6 => '1 ', 60 => '1 ', 70 => '1 ') + $kept, $run['form']['author'], 'the author changes the note\'s folder alone');

	pg_assert_same(array(60 => '2 ', 70 => '1 '), $run['form']['hidden'], 'a folder the File Manager keeps from who saves stays as it was');

	pg_assert_same(array(6 => '1 ', 60 => '1 '), $run['form_new']['manager'], 'a new account is given none');
	pg_assert_same(array(6 => '1 ', 60 => '1 ', 62 => '1 2099-12-31', 70 => '1 '), $run['form_new']['administrator']);

	pg_assert_same(array(74 => '1 9999-12-31'), $run['form_author']['administrator'], 'an administrator takes the author\'s right away');
	pg_assert_same(array(70 => '1 9999-12-31', 71 => '1 9999-12-31', 74 => '1 9999-12-31'), $run['form_author']['manager'], 'a manager\'s save does not');
}

function test_left_folder_rights_user_form_tells()
{
	pg_assert_same(array('administrator' => array(false, false, false), 'manager' => array(true, false, false), 'author' => array(true, false, false), 'hidden' => false), left_folder_rights_test_run()['form_told'],
		'told only when another right was asked for than the one kept, never for a staff account');

	pg_assert_true(preg_match('/use \([^)]*\$rights_left_out/', left_folder_rights_test_source('edit_user.php')) === 1, 'the notice of Edit User is given it');

	foreach (array('add_user.php', 'edit_user.php', 'import_users.php') as $screen) {
		pg_assert_contains('add_warning(pg_user_form_rights_left_out_warning())', left_folder_rights_test_source($screen), $screen);
	}
}

function test_left_folder_rights_form_and_order_leave_them()
{
	$run = left_folder_rights_test_run();
	$until = $run['until'];

	foreach (array('form', 'order') as $door) {
		pg_assert_same(array(6 => '1 ' . $until, 60 => '1 ' . $until, 62 => '', 70 => '', 71 => '', 74 => ''), $run['gives'][$door][7], $door);
		pg_assert_same(array(62 => '', 70 => '1 9999-12-31', 71 => '1 9999-12-31', 74 => '1 9999-12-31'), array_diff_key($run['gives'][$door][4], array(6 => 1, 60 => 1)), $door . ', the author');
	}

	pg_assert_same(array(7 => '', 4 => '1 9999-12-31'), $run['gives']['store'], 'the store\'s private folder');
	pg_assert_same(array(0, false, '1 9999-12-31'), $run['taken'], 'a refund and an ended profile take nothing there');
}

function test_left_folder_rights_other_doors_ask()
{
	$import = left_folder_rights_test_source('import_users.php');
	$loop = substr($import, (int) strpos($import, '$refused_folder_ids = '));

	pg_assert_contains('pg_folders_right_refused_ids(db_values("SELECT folder_id FROM folder"), $user)', $import, 'the import');
	pg_assert_true(strpos($loop, 'in_array((int) $folder_id, $refused_folder_ids, true)') < strpos($loop, 'INSERT INTO aclfolder'), 'before it writes');
	pg_assert_contains("(\$new_own !== \$own) && pg_folders_right_refused_ids(array(\$id), array('id' => (int)\$app['owner']['id']))", left_folder_rights_test_source('includes/api/resources/folders.php'), 'the external API');
	pg_assert_same(2, substr_count(left_folder_rights_test_source('includes/fn/user_write.php'), "array('id' => (int) \$editor"), 'who saves an account is asked, not the session');
}
