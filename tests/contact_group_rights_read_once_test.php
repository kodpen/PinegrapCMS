<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a user's contact group rights read once a request
 * (includes/fn/auth.php): the answers of the query that was asked for each
 * group, for every role, user and group, also after a write in the middle of
 * the request; and how often the database is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _contact_group_rights_read_once_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_group_rights_read_once_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Roles 0 to 3, a user with no group, one, several and a row held twice, groups
// with e-mail subscription on and off, ids the database reads as another one.
function test_contact_group_rights_read_once_answers_as_the_query()
{
	$compare = _contact_group_rights_read_once_run()['compare'];

	pg_assert_same(array('as they stand', 'all taken away', 'one given', 'a group made and given', 'a group deleted'), array_keys($compare));

	foreach ($compare as $name => $run) {
		pg_assert_same(array(), $run['wrong'], $name);
		pg_assert_true(($run['opened'][0] > 0) && ($run['opened'][1] > 0 || $name === 'all taken away'), $name . ': groups with and without e-mail subscription are opened');
	}

	pg_assert_same(5, count(array_unique(array_map('json_encode', array_column($compare, 'opened')))), 'each write changed an answer');
}

function test_contact_group_rights_read_once_a_group_made_and_given_in_the_request()
{
	pg_assert_same(array(false, false, true, true), _contact_group_rights_read_once_run()['new group']);
}

function test_contact_group_rights_read_once_a_list_asks_once()
{
	pg_assert_same(array('one' => 1, 'none' => 1, 'manager' => 0, 'administrator' => 0), _contact_group_rights_read_once_run()['list']);
}

// A request that waits does not go on with a right taken away meanwhile.
function test_contact_group_rights_read_once_is_not_kept_long()
{
	$run = _contact_group_rights_read_once_run();

	pg_assert_same(array(true, false), $run['wait'], 'after two seconds');
	pg_assert_same(array(true, false), $run['asks'], 'when the person is asked anew');
	pg_assert_same(100, $run['held'], 'users held at a time');
}

function test_contact_group_rights_read_once_a_failed_read_gives_no_right()
{
	$run = _contact_group_rights_read_once_run();

	pg_assert_same(array(false, false, 2), $run['failed'], 'no group, no Contacts, an error each time');
	pg_assert_same(true, $run['after a failure'], 'and it is not kept');
}

function test_contact_group_rights_read_once_which_statements_drop_it()
{
	pg_assert_same(
		array(false, false, false, false, false, true, true, true, true, true, true),
		array_values(_contact_group_rights_read_once_run()['drops'])
	);
}

// No file writes a right past the helpers that tell the reading of it.
function test_contact_group_rights_read_once_no_write_goes_past_the_helpers()
{
	$past = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (strpos($source, 'users_contact_groups_xref') === false) {
			continue;
		}

		// A write handed to mysqli itself, or kept in a variable that mysqli runs.
		$write = '["\']\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+(?:\w+\s+)?FROM|REPLACE\s+INTO|TRUNCATE(?:\s+TABLE)?)\s+`?users_contact_groups_xref\b';

		if (preg_match('/mysqli_(?:real_|multi_)?query\([^;]{0,60}' . $write . '/i', $source)
			|| preg_match('/' . $write . '(?:(?!\bdb(?:_q)?\().){0,600}mysqli_(?:real_|multi_)?query\(/is', $source)) {
			$past[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	pg_assert_same(array(), $past);
}
