<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Give this account its own contact" on Edit User and
 * POST /users/{id}/own-contact (includes/fn/user_own_contact.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php');

// The helper's answers, run once; null when PHP cannot be started again.
function user_own_contact_run()
{
	static $answers = false;

	if ($answers === false) {
		$answers = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/user_own_contact_run.php') . ' 2>&1', $lines);
			$answers = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
		}
	}

	return is_array($answers) ? $answers : null;
}

function test_user_own_contact_only_a_shared_one()
{
	if (($a = user_own_contact_run()) === null) {
		return;
	}

	pg_assert_same(array(
		array('username' => 'ada', 'email' => 'ada@example.com', 'contact_id' => 1, 'others' => array('cem'), 'erp' => false),
		array('username' => 'cem', 'email' => 'cem@example.com', 'contact_id' => 1, 'others' => array('ada'), 'erp' => false),
		null, null, null,
	), $a['shared'], 'both of the pair; not an account with its own contact, without one, or that is not there');
	pg_assert_same(true, $a['erp'], 'the contact has an ERP account');

	$nothing = array('left' => 0, 'moved' => false, 'contact' => null, 'on_file' => array(1, 1), 'contacts' => 2, 'steps' => '');
	pg_assert_same(array($nothing, $nothing, $nothing), $a['alone'], 'nothing is written');
	pg_assert_same($nothing, $a['busy'], 'another request is at it');
}

function test_user_own_contact_moves_the_account_alone()
{
	if (($a = user_own_contact_run()) === null) {
		return;
	}

	$steps = 'create contacts, update user, announced';
	pg_assert_same(array('left' => 1, 'moved' => true, 'contact' => array('ada@example.com', 0, 1, 9), 'on_file' => array(1, 1), 'contacts' => 3, 'steps' => $steps), $a['lower'], 'nobody was asked: no yes is made up, the subscriber on file stays one');
	pg_assert_same(array('left' => 1, 'moved' => true, 'contact' => array('cem@example.com', 0, 1, 9), 'on_file' => array(1, 1), 'contacts' => 3, 'steps' => $steps), $a['higher'], 'the other account');

	foreach (array('again', 'the other one') as $case) {
		pg_assert_same(array(0, false, 3), array($a[$case]['left'], $a[$case]['moved'], $a[$case]['contacts']), $case . ': nothing is shared any more');
	}
}

function test_user_own_contact_keeps_a_refusal()
{
	if (($a = user_own_contact_run()) === null) {
		return;
	}

	pg_assert_same(array('ada@example.com', 0, 0, 9), $a['refused on file']['contact'], 'a contact of the address refused');
	pg_assert_same(array('cem@example.com', 0, 0, 9), $a['refused in the log']['contact'], 'the consent log holds the refusal');
	pg_assert_same(array(1, 1), $a['refused in the log']['on_file'], 'another address is not touched');
	pg_assert_same(array(array('ada@example.com', 0, 0, 9), array(0, 1)), array($a['refused and agreed']['contact'], $a['refused and agreed']['on_file']), 'a refusal reaches every contact of the address, no other address');
	pg_assert_contains('announced, consent refused', $a['refused and agreed']['steps'], 'and is kept in the consent log');
}

// Create Contact and the new action make the contact in one place.
function test_user_own_contact_create_contact_is_the_same_write()
{
	$screen = pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'));

	pg_assert_contains("pg_user_contact_make(\$audit_user_id, (string) (\$saved_user['user_email'] ?? ''), (int) \$user['id'])", $screen);
	pg_assert_same(false, strpos($screen, 'INSERT INTO contacts'), 'no insert of its own');
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php'), 'INSERT INTO contacts'));

	if (($a = user_own_contact_run()) === null) {
		return;
	}

	$steps = 'create contacts, update user, announced';
	pg_assert_same(array(array('opt_in' => 0, 'opt_in_unasked' => 1), $steps), $a['created'], 'nobody was asked');
	pg_assert_same(array(array('opt_in' => 0, 'opt_in_unasked' => 0), $steps . ', consent refused', 0), $a['created, refused'], 'a refusal outlives the contact it was given for');
}

function test_user_own_contact_question_and_button()
{
	$shared = array('username' => 'ada', 'email' => 'ada@example.com', 'contact_id' => 1, 'others' => array('c"<em>', 'eve'), 'erp' => false);
	$question = pg_user_own_contact_question($shared);

	pg_assert_contains('Give ada a contact of its own?', $question);
	pg_assert_contains('stays with c"<em>, eve, with its membership (member ID and end date) and every counter sale', $question);
	pg_assert_same(false, strpos($question, 'ERP'), 'no ERP account: not named');
	pg_assert_contains('The new contact starts without an ERP account.', pg_user_own_contact_question(array('erp' => true) + $shared));

	$html = pg_user_own_contact_html($shared);
	pg_assert_contains('type="submit" id="submit_own_contact" name="submit_own_contact"', $html);
	pg_assert_contains('c&quot;&lt;em&gt;, eve', $html, 'escaped');
	pg_assert_same(false, strpos($html, '<em>'));
	pg_assert_same('', pg_user_own_contact_html(null), 'a contact of its own: nothing');
}

function test_user_own_contact_screen_and_route_ask_first()
{
	$screen = pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'));
	$check = strpos($screen, "isset(\$_POST['submit_own_contact']) && !validate_contacts_access(\$user)");

	pg_assert_true(($check !== false) && ($check < strpos($screen, "if ((\$_POST['submit_delete'] ?? '') == 'Delete')")), 'the right to make a contact, before anything is written');
	pg_assert_contains('validate_contacts_access($user, true) ? pg_user_own_contact_html(pg_user_shared_contact($id))', $screen, 'and before the button is drawn');

	$handler = pg_test_function_source('api_users_own_contact');
	$last = -1;

	foreach (array('api_user_writer_or_fail()', "api_require_scope('customers:write')", 'api_user_writable_row_or_fail(', 'api_dry_run_stop(', 'pg_user_own_contact_give(', 'log_activity(') as $step) {
		$at = strpos($handler, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step . ' in its place');
		$last = (int) $at;
	}
}
