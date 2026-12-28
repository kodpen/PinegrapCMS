<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an import of a list that is cut off and goes on
 * (includes/fn/list_import_run*.php): what the log says after a cut, which
 * row comes next, what is kept of the file, who finds a run again, the
 * sweep and the erasure. A cut is a run whose request ended at that point:
 * its files as they stand, read by a run of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');

define('LIST_IMPORT_RUN_TEST_TOTALS', array('created' => 0, 'contacts' => array(), 'problems' => array(), 'restarted' => array(), 'audit' => array()));

// A token no real file has.
function list_import_run_test_token($name)
{
	return substr(hash('sha256', 'list_import_run_test ' . getmypid() . $name), 0, 32);
}

// A run as a request holds it, new or going on.
function list_import_run_test_begin($token, $answer, $rows = null, array $keys = array(0, 1))
{
	pg_list_run_directory();
	$head = pg_list_run_head($token) ?: array('kind' => 'contacts', 'user_id' => 74, 'name' => 'list.csv', 'columns' => array('Name', 'Email'), 'total' => 0, 'date_format' => 'day_month', 'marks' => array('contacts' => 10, 'users' => 0), 'post' => array('import_mode' => 'import_all_contacts'));
	$run = array('answer' => $answer, 'refusal' => '', 'token' => $token, 'lock' => pg_list_run_lock($token), 'head' => $head);
	pg_assert_true((bool) $run['lock'], 'the run is free');
	pg_assert_same('', pg_list_run_begin($run, $rows, $keys, LIST_IMPORT_RUN_TEST_TOTALS), 'it begins');

	return $run;
}

// The request ends where it is, as a killed process does.
function list_import_run_test_cut(array $run)
{
	fclose($run['log']);
	fclose($run['rows']);
	fclose($run['lock']);
}

function list_import_run_test_clean($token)
{
	pg_list_run_delete($token);
}

function list_import_run_test_rows()
{
	return array(2 => array('Ann', 'ann@example.com', 'secret'), 3 => array('Bob', 'bob@example.com', 'secret'), 5 => array('Cem', '', 'secret'), 6 => array('Dan', 'dan@example.com', 'secret'));
}

function test_list_import_run_goes_on_from_the_row_it_was_cut_in()
{
	$token = list_import_run_test_token('goes on');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_assert_same(4, $run['head']['total'], 'the rows of the whole file');
	pg_assert_same(array(pg_audit_request_id() => 1), $run['totals']['requests'], 'the request is known by its audit lines');
	pg_assert_same(null, pg_list_run_unfinished($token), 'nothing done yet: no run to offer');

	pg_assert_same(array('line' => 2, 'cells' => array('Ann', 'ann@example.com')), pg_list_run_next($run), 'the first row');
	pg_list_run_note($run, array('=', 'contacts', 11, 1));
	pg_list_run_note($run, array('+', 'created'));
	pg_list_run_note($run, array('>', 'problems', array(2, 'cut short')));
	pg_list_run_next($run);
	pg_list_run_note($run, array('=', 'contacts', 12, 1));
	list_import_run_test_cut($run);

	$left = pg_list_run_unfinished($token);
	pg_assert_same(array(1, 4, 'list.csv'), array($left['done'], $left['total'], $left['name']), 'offered with where it stands');

	$run = list_import_run_test_begin($token, 'go');
	pg_assert_same(1, $run['totals']['created'], 'what was counted before the cut');
	pg_assert_same(array(array(2, 'cut short')), $run['totals']['problems'], 'a reason stays with its line');

	pg_assert_same(3, pg_list_run_next($run)['line'], 'the row it was cut in comes again');
	pg_assert_same(array('=', 'contacts', 12, 1), pg_list_run_was($run, array('=', 'contacts')), 'and knows the contact it wrote');
	pg_list_run_note($run, array('=', 'contacts', 12, 1));
	pg_list_run_note($run, array('+', 'created'));
	pg_assert_same(5, pg_list_run_next($run)['line'], 'then the rest');
	pg_assert_same(null, pg_list_run_was($run, array('=', 'contacts')), 'the next row wrote nothing before');
	pg_assert_same(6, pg_list_run_next($run)['line']);
	pg_assert_same(null, pg_list_run_next($run), 'the end');
	pg_assert_same(array(2, array(11, 12), 4), array($run['totals']['created'], array_keys($run['totals']['contacts']), $run['done']), 'the totals of the whole file');

	pg_list_run_finish($run);
	pg_assert_same(array(), glob(PG_FUNCTIONS_DIR . '/data/list_imports/' . $token . '.*'), 'nothing is kept of a run that is done');
}

// The same reason twice in one row counts twice, and not four times when the
// row is done over.
function test_list_import_run_counts_a_row_done_over_once()
{
	$token = list_import_run_test_token('once');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);

	foreach (array(1, 2) as $time) {
		pg_list_run_note($run, array('>', 'problems', array(2, 'twice')));
		pg_list_run_note($run, array('+', 'restarted', 'Members'));
	}

	list_import_run_test_cut($run);
	$run = list_import_run_test_begin($token, 'go');
	pg_list_run_next($run);

	foreach (array(1, 2, 3) as $time) {
		pg_list_run_note($run, array('>', 'problems', array(2, 'twice')));
		pg_list_run_note($run, array('+', 'restarted', 'Members'));
	}

	pg_assert_same(3, count($run['totals']['problems']), 'the two of the first try and the one that is new');
	pg_assert_same(array('Members' => 3), $run['totals']['restarted']);
	list_import_run_test_cut($run);
	list_import_run_test_clean($token);
}

function test_list_import_run_leaves_a_row_that_cuts_it_off_twice()
{
	$token = list_import_run_test_token('twice');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);
	pg_list_run_next($run);
	list_import_run_test_cut($run);

	$run = list_import_run_test_begin($token, 'go');
	pg_assert_same(3, pg_list_run_next($run)['line'], 'tried once more');
	list_import_run_test_cut($run);

	$run = list_import_run_test_begin($token, 'go');
	pg_assert_same(5, pg_list_run_next($run)['line'], 'then the import goes past it');
	pg_assert_same(array(3, true), array($run['totals']['problems'][0][0], $run['totals']['problems'][0][2]), 'and names its line first');
	pg_assert_contains('more than once', $run['totals']['problems'][0][1]);
	list_import_run_test_cut($run);
	list_import_run_test_clean($token);
}

// The process may die in the middle of a line of the log.
function test_list_import_run_drops_a_line_cut_short()
{
	$token = list_import_run_test_token('short');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);
	pg_list_run_note($run, array('+', 'created'));
	fwrite($run['log'], '["=","contacts",1');
	list_import_run_test_cut($run);

	$run = list_import_run_test_begin($token, 'go');
	pg_list_run_next($run);
	pg_list_run_note($run, array('=', 'contacts', 11, 1));
	list_import_run_test_cut($run);

	$read = pg_list_run_read(pg_list_run_path($token, 'log'), LIST_IMPORT_RUN_TEST_TOTALS);
	pg_assert_same(array(1, array(11 => 1), 2), array($read['totals']['created'], $read['totals']['contacts'], $read['tries']), 'what follows it is read');
	list_import_run_test_clean($token);
}

// A server that fixes max_execution_time ends the request with its own bare
// error page: the import stops itself before that, between two rows.
function test_list_import_run_stops_before_the_servers_time_is_over()
{
	pg_assert_false(pg_list_run_time_over(20.0, 30), 'time left');
	pg_assert_true(pg_list_run_time_over(21.0, 30), 'three tenths are kept for the end of the file and the answer');
	pg_assert_false(pg_list_run_time_over(500.0, 0), 'no limit');
	pg_assert_false(pg_list_run_time_over(500.0, 9999), 'a limit the import could raise');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
	$next = substr($source, (int) strpos($source, 'function pg_list_run_next('), 2600);

	pg_assert_contains("\$run['token'] !== ''", $next, 'only a run that can be continued stops');
	pg_assert_true(strpos($next, 'pg_list_run_time_over(') > strpos($next, 'fgets('), 'and not once the last row is done');
}

function test_list_import_run_is_one_requests_at_a_time()
{
	$token = list_import_run_test_token('lock');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_assert_false(pg_list_run_lock($token), 'the second is told');
	list_import_run_test_cut($run);

	$lock = pg_list_run_lock($token);
	pg_assert_true((bool) $lock, 'free once the first has ended, however it did');
	fclose($lock);
	list_import_run_test_clean($token);
}

function test_list_import_run_is_found_by_its_content()
{
	$path = tempnam(sys_get_temp_dir(), 'lir');
	file_put_contents($path, "Name,Email\nAnn,ann@example.com\n");
	$token = pg_list_run_token('contacts', 74, $path);

	pg_assert_same($token, pg_list_run_token('contacts', '74', $path), 'the same file again');
	pg_assert_false($token === pg_list_run_token('contacts', 75, $path), 'not another person\'s');
	pg_assert_false($token === pg_list_run_token('users', 74, $path), 'nor the other screen\'s');
	file_put_contents($path, "Name,Email\nAnn,anne@example.com\n");
	pg_assert_false($token === pg_list_run_token('contacts', 74, $path), 'a changed file is another');
	unlink($path);

	pg_assert_same('', pg_list_run_path('../../config', 'json'), 'no other shape reaches a path');
	pg_assert_same('', pg_list_run_path(array('x'), 'json'));
	pg_assert_same(null, pg_list_run_head(str_repeat('0', 32)));
}

// The file's other columns, a password among them, are kept nowhere.
function test_list_import_run_keeps_only_what_it_reads()
{
	$token = list_import_run_test_token('columns');
	$run = list_import_run_test_begin($token, 'new', array(2 => array('Ann', 'ann@example.com', 'secret'), 3 => array("G\xFCral"), 4 => array("two\nlines", 'x"y\\')));
	pg_list_run_next($run);

	foreach (glob(PG_FUNCTIONS_DIR . '/data/list_imports/' . $token . '.*') as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'secret'), basename($file));
	}

	pg_assert_same(array(0 => 'G?ral'), pg_list_run_next($run)['cells'], 'bytes that are no UTF-8 do not stop it');
	pg_assert_same(array("two\nlines", 'x"y\\'), pg_list_run_next($run)['cells'], 'line breaks, quotes and backslashes come back');
	pg_assert_contains('Require all denied', (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/list_imports/.htaccess'));
	list_import_run_test_cut($run);
	list_import_run_test_clean($token);

	$choices = pg_list_run_choices(array('token' => 't', 'import_mode' => 'x', 'contact_group_3' => '1', 'pg_sheet' => '0', 'pg_sheet_token' => 's', 'list_run' => 'r', 'list_run_answer' => 'again', 'submit_import' => 'Import'));
	pg_assert_same(array('import_mode' => 'x', 'contact_group_3' => '1'), $choices, 'nor the form\'s token');
	pg_assert_true(pg_list_run_same_choices(array('a' => '1', 'send_to' => '/x'), array('send_to' => '', 'a' => '1')));
	pg_assert_false(pg_list_run_same_choices(array('a' => '1'), array('a' => '1', 'opt_in_agreed' => '1')));
}

function test_list_import_run_begins_again_from_the_first_row()
{
	$token = list_import_run_test_token('again');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);
	pg_list_run_note($run, array('+', 'created'));
	pg_list_run_next($run);
	list_import_run_test_cut($run);

	$run = list_import_run_test_begin($token, 'again');
	pg_assert_same(array(0, 2), array($run['totals']['created'], pg_list_run_next($run)['line']));
	pg_assert_same(null, pg_list_run_was($run, array('+')), 'what the first time did is no part of it');
	list_import_run_test_cut($run);
	list_import_run_test_clean($token);
}

function test_list_import_run_is_swept_after_its_days()
{
	$token = list_import_run_test_token('sweep');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);
	list_import_run_test_cut($run);

	foreach (glob(PG_FUNCTIONS_DIR . '/data/list_imports/' . $token . '.*') as $file) {
		touch($file, time() - PG_LIST_RUN_KEEP + 60);
	}

	pg_list_run_sweep();
	pg_assert_true(pg_list_run_unfinished($token) !== null, 'kept for a week after its last row');
	pg_list_run_sweep(time() + 120);
	pg_assert_same(array(), glob(PG_FUNCTIONS_DIR . '/data/list_imports/' . $token . '.*'), 'then gone');
	pg_assert_contains('pg_list_run_sweep();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'the general job sweeps');
}

function test_list_import_run_erasure_takes_the_persons_rows()
{
	$token = list_import_run_test_token('erase');
	$rows = array(2 => array('Ann', 'ann@example.com'), 3 => array('Nameless', ''), 4 => array('Bob', 'bob@example.com'), 5 => array('Ann B', 'ANN@example.com'), 6 => array('Joann', 'joann@example.com'), 7 => array('Phone', ''));
	$run = list_import_run_test_begin($token, 'new', $rows);
	pg_list_run_next($run);
	pg_list_run_note($run, array('+', 'created'));
	pg_list_run_note($run, array('>', 'problems', array(2, 'The address ann@example.com is long.')));
	pg_list_run_next($run);
	pg_list_run_note($run, array('>', 'problems', array(3, 'No address.')));
	pg_list_run_next($run);
	list_import_run_test_cut($run);

	pg_assert_true(pg_list_run_erase(array('ann@example.com'), false) >= 1, 'the preview counts it');
	pg_assert_contains('ann@example.com', (string) file_get_contents(pg_list_run_path($token, 'rows')), 'and changes nothing');

	pg_list_run_erase_run($token, array('ann@example.com'));
	$text = file_get_contents(pg_list_run_path($token, 'rows')) . file_get_contents(pg_list_run_path($token, 'log'));
	pg_assert_same(0, preg_match('/(?<!jo)ann@example/i', $text), 'the address is in no file');

	$run = list_import_run_test_begin($token, 'go');
	pg_assert_same(array(1, array(array(3, 'No address.'))), array($run['totals']['created'], $run['totals']['problems']), 'the figures stay');
	pg_assert_same(4, pg_list_run_next($run)['line'], 'it goes on where it was');
	pg_assert_same(6, pg_list_run_next($run)['line'], 'past the person, not past a longer address');
	pg_assert_same(null, pg_list_run_next($run), 'a row without an address is not imported after an erasure');
	pg_assert_same(array(3, 5, 7), array_column($run['totals']['problems'], 0), 'and both are named');
	list_import_run_test_cut($run);
	list_import_run_test_clean($token);
}

// The connection was lost after the last row: the file sent again shows the
// result that waits, until it was seen.
function test_list_import_run_shows_a_result_nobody_saw()
{
	$kept = $_SESSION ?? null;
	$_SESSION = array('software' => array('list_run_done' => array('contacts' => 'abc')));
	pg_assert_false(pg_list_run_unseen('contacts', 'abc'), 'seen, so the file is imported again');
	$_SESSION['software']['liveforms']['view_contacts'][0]['notices'] = array('2 contacts were imported');
	pg_assert_true(pg_list_run_unseen('contacts', 'abc'), 'still waiting');
	pg_assert_false(pg_list_run_unseen('contacts', 'abd'), 'another file');
	pg_assert_false(pg_list_run_unseen('users', 'abc'), 'another screen');
	$_SESSION = $kept;
}

// Both screens write a row through the run, and nothing beside it.
function test_list_import_run_both_screens_use_it()
{
	foreach (array('import_contacts.php' => 'contacts', 'import_users.php' => 'users') as $file => $kind) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array("pg_list_run_notes('" . $kind . "', \$user)", "pg_list_run_answer('" . $kind . "', \$user)", "pg_list_run_file('" . $kind . "', \$user,", 'while ($entry = pg_list_run_next($run)) {', 'pg_list_run_gone($run, $line)', 'pg_list_run_finish($run);') as $part) {
			pg_assert_contains($part, $source, $file);
		}

		$gate = strpos($source, ($kind === 'contacts') ? 'validate_contacts_access($user);' : "validate_area_access(\$user, 'manager');");
		pg_assert_true(($gate !== false) && ($gate < strpos($source, 'pg_list_run_notes(')), $file . ': behind the screen\'s own gate');
		pg_assert_true(strpos($source, 'validate_token_field();') < strpos($source, 'pg_list_run_answer('), $file . ': the form token first');
	}

	$users = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_true(strpos($users, "\$note('=', 'mailing', \$user_id, 1);") < strpos($users, 'pg_user_new_account_mail('), 'noted before the e-mail is sent, so it is sent once');
}

function test_list_import_run_key_codes_and_submitted_forms_use_it()
{
	foreach (array('import_key_codes.php' => 'key_codes', 'import_submitted_forms.php' => 'submitted_forms') as $file => $kind) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array("pg_list_run_notes('" . $kind . "', \$user)", "pg_list_run_answer('" . $kind . "', \$user)", "pg_list_run_file('" . $kind . "', \$user,", 'while ($entry = pg_list_run_next($run)) {', 'pg_list_run_finish($run);', "array('rows' => \$rows, 'keys' => \$keys)") as $part) {
			pg_assert_contains($part, $source, $file);
		}

		pg_assert_true(strpos($source, 'validate_token_field();') < strpos($source, 'pg_list_run_answer('), $file . ': the form token first');
		pg_assert_same($file, pg_list_run_url($kind));
	}

	foreach (pg_list_run_screens() as $kind => $screen) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $screen['form']) && is_file(PG_FUNCTIONS_DIR . '/' . $screen['list']), $kind);
	}
}

// Another character set or another form reads other cells: Begin Again takes
// the rows as this time's choices read them.
function test_list_import_run_begins_again_with_the_rows_of_this_time()
{
	$token = list_import_run_test_token('other choices');
	$run = list_import_run_test_begin($token, 'new', list_import_run_test_rows());
	pg_list_run_next($run);
	pg_list_run_next($run);
	list_import_run_test_cut($run);

	$head = array('kind' => 'submitted_forms', 'post' => array('custom_form_page_id' => '5')) + $run['head'];
	pg_assert_true(pg_list_run_keep_again(array('token' => $token, 'head' => array('total' => 0) + $head), array(2 => array('Ann', 'x', 'Şule'), 3 => array('Bob', 'x', 'Işık')), array(2)));
	$again = pg_list_run_again_head($token);
	pg_assert_same(array(2, '5'), array($again['total'], $again['post']['custom_form_page_id']), 'what it was read as');
	pg_assert_same(1, pg_list_run_unfinished($token)['done'], 'the run waits as it was');

	$run = array('answer' => 'again', 'refusal' => '', 'token' => $token, 'lock' => pg_list_run_lock($token), 'head' => $again);
	pg_assert_same('', pg_list_run_begin($run, null, array(), LIST_IMPORT_RUN_TEST_TOTALS));
	pg_assert_same(array('line' => 2, 'cells' => array(2 => 'Şule')), pg_list_run_next($run));
	pg_assert_same(array(array(), 2), array($run['totals']['problems'], pg_list_run_head($token)['total']));
	pg_assert_same(null, pg_list_run_again_head($token), 'and they are the run\'s own now');
	list_import_run_test_cut($run);

	pg_list_run_keep_again(array('token' => $token, 'head' => $head), array(2 => array('Ann')), array(0));
	list_import_run_test_cut(list_import_run_test_begin($token, 'go'));
	pg_assert_same(null, pg_list_run_again_head($token), 'Continue lets them go');
	list_import_run_test_clean($token);
}

// A list of codes is about nobody: an erasure takes only the row that names
// the address.
function test_list_import_run_erasure_leaves_codes()
{
	$token = list_import_run_test_token('codes');
	$run = list_import_run_test_begin($token, 'new', array(2 => array('A1', ''), 3 => array('A2', "for\nann@example.com"), 4 => array('A3', '')));
	$run['head']['kind'] = 'key_codes';
	pg_file_write_whole(pg_list_run_path($token, 'json'), pg_list_run_line($run['head']));
	pg_list_run_next($run);
	pg_list_run_next($run);
	pg_list_run_note($run, array('=', 'doing', 'change', array(array('id' => 4, 'notes' => "for\nann@example.com"))));
	list_import_run_test_cut($run);
	pg_list_run_keep_again($run, array(2 => array('ann@example.com')), array(0));

	pg_list_run_erase_run($token, array('ann@example.com'));
	pg_assert_same(array('A1', null, 'A3'), array_map(function ($cells) {
		return $cells[0] ?? null;
	}, array_values(iterator_to_array(pg_list_run_kept_rows($token)))));
	pg_assert_false(strpos((string) file_get_contents(pg_list_run_path($token, 'log')), 'ann@'), 'nor what a row was about to change');
	pg_assert_same(null, pg_list_run_again_head($token), 'the rows of the question are gone');
	list_import_run_test_clean($token);
}

// A form changed while the import stood still.
function test_list_import_run_fills_the_fields_it_began_with()
{
	$columns = array('name', 'city', 'phone', 'note');
	$before = array(0 => 11, 1 => 12, 3 => 14);
	$field = function ($id, $key) {
		return array('id' => (string) $id, 'key' => $key);
	};

	$same = pg_list_run_form_fields(array('fields' => array($field(11, 0), $field(12, 1), $field(14, 3))), $before, $columns);
	pg_assert_same(array(3, array()), array(count($same['fields']), $same['lost']));

	$changed = pg_list_run_form_fields(array('fields' => array($field(11, 0), $field(15, 1), $field(13, 2))), $before, $columns);
	pg_assert_same(array('11'), array_column($changed['fields'], 'id'), 'a new field of the name is not the one that was filled, and the column left out stays out');
	pg_assert_same(array('city', 'note'), $changed['lost'], 'both are named');
}

/** What tests/helpers/list_import_records_run.php answers, null without pdo_sqlite. */
function list_import_run_test_records()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/list_import_records_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got;
}

function test_list_import_run_does_a_cut_row_over_once()
{
	$got = list_import_run_test_records();

	if (!$got) {
		return;
	}

	// Whether the row is over, codes counted as added, as changed.
	pg_assert_same(array(
		'nothing written'       => array(false, 0, 0),
		'before the insert'     => array(false, 0, 0),
		'before its note'       => array(true, 1, 0),
		'somebody else\'s'      => array(false, 0, 0),
		'before it is counted'  => array(true, 1, 0),
		'counted'               => array(true, 1, 0),
		'deleted meanwhile'     => array(true, 1, 0),
		'before the update'     => array(false, 0, 0),
		'after the update'      => array(true, 0, 1),
		'used after the update' => array(true, 0, 1),
	), $got['key_codes']);

	// The form's id, how many there are, whether an old id's history was
	// taken away, the answers stored before.
	pg_assert_same(array(
		'a new row'         => array(1, 1, 1, array()),
		'before the insert' => array(1, 1, 1, array()),
		'before its note'   => array(9, 1, 1, array(3 => 1, 4 => 2)),
		'noted'             => array(9, 1, 0, array(3 => 1, 4 => 2)),
		'deleted meanwhile' => array(0, 0, 0, array()),
	), $got['forms']);
}
