<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An ERP account and the contact it is linked to name each other
 * (includes/erp/accounts.php): both sides are written, or neither is, with
 * the contact's row held meanwhile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/account_card_write_run.php');

/** What every case starts from. */
function _account_card_untouched()
{
	return array('cards' => array(0, 0, 9), 'accounts' => array(0, 3), 'open' => 0);
}

function _account_card_check($expected, $code, $message = '')
{
	$got = pg_test_account_card_write_run($code);

	if ($got !== null) {
		pg_assert_same($expected, $got, $message);
	}
}

function test_account_opened_for_a_contact_is_on_its_card()
{
	_account_card_check(array(10, 10, array('cards' => array(10, 0, 9), 'accounts' => array(0, 3, 1), 'open' => 0), array('contacts 1')),
		'echo json_encode(array(erp_account_for_contact(1), erp_account_for_contact(1), state(), $locked));');
}

function test_account_is_not_opened_when_the_card_is_not_written()
{
	foreach (array('UPDATE contacts', 'INSERT INTO', 'LOCK', 'COMMIT') as $fails) {
		_account_card_check(array(0, _account_card_untouched()), '$fails = "' . $fails . '"; $id = erp_account_for_contact(1); $fails = ""; echo json_encode(array($id, state()));', $fails);
	}

	_account_card_check(array(0, _account_card_untouched()), '$begins = false; echo json_encode(array(erp_account_for_contact(1), state()));', 'no transaction');
}

function test_account_opened_a_moment_ago_by_another_request_is_taken()
{
	_account_card_check(array(20, array('cards' => array(20, 0, 9), 'accounts' => array(0, 3, 1), 'open' => 0)),
		'$before_lock = "INSERT INTO erp_accounts (id, title, contact_id, updated_at) VALUES (20, \'First\', 1, 0); UPDATE contacts SET erp_account_id = 20 WHERE id = 1"; echo json_encode(array(erp_account_for_contact(1), state()));');
}

function test_account_is_not_opened_for_a_contact_deleted_meanwhile()
{
	// The deletion is made in the same connection here, so the rollback undoes
	// it as well.
	_account_card_check(array(0, _account_card_untouched()),
		'$before_lock = "DELETE FROM contacts WHERE id = 1"; echo json_encode(array(erp_account_for_contact(1), state()));');
}

function test_account_link_writes_both_sides()
{
	_account_card_check(array(true, array('cards' => array(8, 0, 9), 'accounts' => array(1, 3), 'open' => 0), array(array(8, 0, 1))),
		'echo json_encode(array(erp_account_link_contact(8, 1)["success"], state(), $logged));');
	_account_card_check(array(true, array('cards' => array(0, 9, 0), 'accounts' => array(0, 2), 'open' => 0)),
		'echo json_encode(array(erp_account_link_contact(9, 2)["success"], state()));', 'the contact linked before lets go');
	_account_card_check(array(true, array('cards' => array(0, 0, 0), 'accounts' => array(0, 0), 'open' => 0)),
		'echo json_encode(array(erp_account_link_contact(9, 0)["success"], state()));', 'unlinked');
}

function test_account_link_writes_neither_side_when_one_fails()
{
	foreach (array('UPDATE erp_accounts', 'erp_account_id = 0', "erp_account_id = '9'", 'LOCK', 'COMMIT') as $fails) {
		_account_card_check(array(false, true, _account_card_untouched(), array()),
			'$fails = "' . $fails . '"; $done = erp_account_link_contact(9, 2); $fails = ""; echo json_encode(array($done["success"], $done["error"] !== "", state(), $logged));', $fails);
	}
}

function test_account_link_still_refuses_what_it_refused()
{
	_account_card_check(array('This contact is already linked to the account "Third". Unlink it there first.', 'The contact could not be found.', 'The account could not be found.', _account_card_untouched()),
		'echo json_encode(array(erp_account_link_contact(8, 3)["error"], erp_account_link_contact(8, 77)["error"], erp_account_link_contact(77, 1)["error"], state()));');
}

function test_new_account_with_a_contact_is_saved_and_linked_or_not_at_all()
{
	_account_card_check(array(array('success' => true, 'id' => 10, 'error' => '', 'field' => ''), array('cards' => array(10, 0, 9), 'accounts' => array(0, 3, 1), 'open' => 0)),
		'echo json_encode(array(erp_account_save_linked(array("title" => "New", "contact_id" => 1)), state()));');
	_account_card_check(array(array('success' => false, 'id' => 0, 'error' => 'the database said no', 'field' => 'contact_id'), _account_card_untouched()),
		'$fails = "UPDATE contacts"; $done = erp_account_save_linked(array("title" => "New", "contact_id" => 1)); $fails = ""; echo json_encode(array($done, state()));');
	_account_card_check(array(array('success' => false, 'id' => 0, 'error' => 'not saved', 'field' => ''), _account_card_untouched()),
		'$fails = "INSERT INTO"; $done = erp_account_save_linked(array("title" => "New", "contact_id" => 1)); $fails = ""; echo json_encode(array($done, state()));');
	_account_card_check(array(array('success' => false, 'id' => 0, 'error' => 'The contact could not be found.', 'field' => 'contact_id'), _account_card_untouched()),
		'echo json_encode(array(erp_account_save_linked(array("title" => "New", "contact_id" => 77)), state()));');
	_account_card_check(array(true, array('cards' => array(0, 0, 9), 'accounts' => array(0, 3, 0), 'open' => 0), array()),
		'echo json_encode(array(erp_account_save_linked(array("title" => "New", "contact_id" => 0))["success"], state(), $locked));', 'without a contact');
}

function test_the_doors_that_make_an_account_save_and_link_it_together()
{
	foreach (array('add_erp_account.php', 'includes/erp/api_resources.php') as $file) {
		pg_assert_contains('erp_account_save_linked(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// Account 8 carries the number of contact 1, whose card says nothing.
function test_account_under_a_number_is_told_by_its_day()
{
	$start = '$pdo->exec("UPDATE erp_accounts SET contact_id = 1 WHERE id = 8"); ';
	$answer = ' $id = erp_account_for_contact(1, 0, null, $long, $undecided); echo json_encode(array($id, $undecided, state()));';

	_account_card_check(array(8, array(), array('cards' => array(8, 0, 9), 'accounts' => array(1, 3), 'open' => 0)), $start . '$since = array(1 => 99);' . $answer, 'newer: taken, and the card repaired');
	_account_card_check(array(10, array(), array('cards' => array(10, 0, 9), 'accounts' => array(1, 3, 1), 'open' => 0)), $start . '$since = array(1 => 100);' . $answer, 'older: one of their own is opened');
	_account_card_check(array(0, array(8), array('cards' => array(0, 0, 9), 'accounts' => array(1, 3), 'open' => 0)), $start . $answer, 'no day: none is opened, nothing is written');
	_account_card_check(array(0, array(), array('cards' => array(0, 0, 9), 'accounts' => array(1, 3), 'open' => 0)), $start . '$since = array(1 => 99); $fails = "UPDATE contacts"; $id = erp_account_for_contact(1, 0, null, $long, $undecided); $fails = ""; echo json_encode(array($id, $undecided, state()));', 'the card could not be repaired');
}

function test_account_link_is_refused_by_the_contacts_own_account_alone()
{
	$start = '$pdo->exec("INSERT INTO erp_accounts (id, title, contact_id) VALUES (7, \'Before\', 1)"); ';
	$answer = ' echo json_encode(array(erp_account_link_contact(8, 1)["success"], state()["cards"]));';

	_account_card_check(array(true, array(8, 0, 9)), $start . '$since = array(1 => 100);' . $answer, 'an earlier holder\'s');
	_account_card_check(array(false, array(0, 0, 9)), $start . '$since = array(1 => 99);' . $answer, 'theirs');
	_account_card_check(array(false, array(0, 0, 9)), $start . $answer, 'nobody can tell');
	_account_card_check(array(true, array(7, 0, 9)), $start . 'echo json_encode(array(erp_account_link_contact(7, 1)["success"], state()["cards"]));', 'the one that carries it is chosen');
}

// Numbers alone, one line for a link, a change of contact and an unlink.
function test_account_link_leaves_a_line_the_day_is_read_from()
{
	$source = pg_test_function_source('erp_account_contact_log');
	pg_assert_contains("'contact_link' : 'contact_unlink', 'erp_account', (int) \$account_id", $source);
	pg_assert_false(strpos($source, 'title') !== false, 'no name');
}
