<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form's record tells nobody whether its address had an account
 * (includes/fn/form_record_account.php): whom it is stored with, and what the
 * link of its e-mail gives.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// null where no process or SQLite is there.
function _form_record_account_run(array $steps)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/account_link_doors_run.php') . ' ' . escapeshellarg((string) json_encode(array('door' => 'record', 'steps' => $steps))));
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out, 0, 400));

	return empty($answer['skipped']) ? $answer : null;
}

function test_form_record_account_is_given_once_by_its_own_link()
{
	$run = _form_record_account_run(array(array('keep', 9, 'a', array(1 => 0)), array('open', 9, 'a'), array('open', 9, 'a')));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 1, 0), $run['out'], 'the second use gives nothing');
	pg_assert_same(array('9', '0', '7', '0', '6', '0'), $run['owners'], 'its own record alone');
	pg_assert_same(array('follows 1 page 3'), $run['done'], 'its author follows the thread from here on');
	pg_assert_same(0, $run['left']);
}

function test_form_record_account_a_link_that_gives_nothing()
{
	$keep = array('keep', 9, 'a', array(1 => 0));

	foreach (array(
		'another link'                => array($keep, array('open', 9, 'b')),
		'another account'             => array($keep, array('open', 8, 'a')),
		'run out'                     => array($keep, array('pass', 86401), array('open', 9, 'a')),
		'the record has another one'  => array(array('keep', 9, 'a', array(3 => 0)), array('open', 9, 'a')),
		'the record is gone'          => array(array('keep', 9, 'a', array(99 => 0)), array('open', 9, 'a')),
	) as $why => $steps) {
		$run = _form_record_account_run($steps);

		if ($run === null) {
			return;
		}

		pg_assert_same(0, end($run['out']), $why);
		pg_assert_same(array('0', '0', '7', '0', '6', '0'), $run['owners'], $why);
		pg_assert_same(array(), $run['done'], $why);
	}
}

// A signed-in visitor who filled the form in for another address is the
// record's sender until then; an order's link gives every record it made.
function test_form_record_account_what_it_was_stored_with()
{
	$run = _form_record_account_run(array(array('keep', 9, 'a', array(3 => 7)), array('open', 9, 'a'), array('keep', 8, 'b', array(4 => 0, 2 => 0)), array('open', 8, 'b'), array('keep', 0, 'c', array(1 => 0)), array('keep', 9, 'd', array())));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('0', '8', '9', '8', '6', '0'), $run['owners']);
	pg_assert_same(array(true, 1, true, 2, false, false), $run['out'], 'no account or no record: nothing is kept');
	pg_assert_same(array(4), _form_record_account_run(array())['order'], 'an order\'s records without an account');
}

function test_form_record_account_doors()
{
	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	pg_assert_true(preg_match('/if \(!\$account_one_answer\) \{\s+\$record_user_id = \$user_id;\s+db\(\s+"UPDATE forms\s+SET user_id/', $form) === 1, 'the record takes the new account at the send only while the setting is off');
	pg_assert_contains('array((int) $form_id => (int) $record_user_id));', $form, 'the e-mail\'s link is tied to the record');
	pg_assert_contains("&& (\$record_user_id)\n        && (\$liveform->get_field_value('watcher') == 1)", $form, 'nobody follows for an account the record does not name');

	pg_assert_contains("'record_user_id' => empty(\$context['new_account']['one_answer']) ? \$user_id : 0,", pg_test_function_source('pg_order_complete'), 'a guest\'s order');
	pg_assert_contains("'user_id' => \$order['record_user_id'] ?? \$user_id,", pg_test_function_source('pg_order_complete_lines'));

	$link = pg_test_read_source(PG_FUNCTIONS_DIR . '/set_password.php');
	pg_assert_true(strpos($link, 'pg_form_record_link_open(') > strpos($link, 'mysqli_affected_rows(db::$con) < 1'), 'only a link that set the password gives');
}

// The fee's payment gives to the account the form opened, named or not.
function test_form_record_account_and_a_fee()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
	$form = array('membership' => 0, 'membership_days' => 0, 'private' => 1, 'private_folder_id' => 5, 'private_days' => 0, 'private_start_page_id' => 0, 'contact_group_id' => 0, 'double_opt_in' => 0, 'offer_id' => 0, 'offer_eligibility' => '');
	$sender = array('contact_groups' => array(), 'connect' => true);
	pg_assert_same(9, pg_form_gives_waiting($form, $sender + array('gives_account' => 9), array(), false, array())['account']);
	pg_assert_same(false, isset(pg_form_gives_waiting($form, $sender, array(), false, array())['account']), 'a record that names its account keeps nothing more');
	pg_assert_contains("\$wait['account']", pg_test_function_source('pg_form_gives_paid'));
}
