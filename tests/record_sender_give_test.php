<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form's record without an account is given to one by staff
 * (includes/fn/record_sender_give.php): who may, to which account, what goes
 * with it, and that a record is never taken from an account here.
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
function _record_give_run(array $steps, array $more = array())
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/record_sender_give_run.php') . ' ' . escapeshellarg((string) json_encode(array('steps' => $steps) + $more)));
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out, 0, 400));

	return empty($answer['skipped']) ? $answer : null;
}

function test_record_give_the_account_gets_what_its_own_record_has()
{
	$run = _record_give_run(array(array(1, 9, 0), array(2, '9', 2)));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('given Ana Lima (ana)', 'given Ana Lima (ana)'), $run['out']);
	pg_assert_same(array('9/90', '9/44', '7/70', '99/0', '0/91', '0/70'), $run['forms'], 'under its contact; one that names another person stays under theirs');
	pg_assert_same(array('9/90', '0/0', '0/0', '9/90'), $run['requests'], 'a request made with its proven address goes along, another does not');
	pg_assert_same(array('follows 1 page 3', 'audit given 1 0>9 AA11', 'log clerk: the submitted form (form name: Workshop, reference code: AA11) that belonged to no account was given to the account ana'),
		array_slice($run['done'], 0, 3), 'who gave it and to whom; no message is among them');
	pg_assert_same(6, count($run['done']));
}

function test_record_give_a_request_of_an_unproven_address_stays()
{
	$run = _record_give_run(array(array(1, 8, 0)));

	if ($run !== null) {
		pg_assert_same(array('given nora'), $run['out']);
		pg_assert_same(array('0/0', '0/0', '0/0', '0/0'), $run['requests']);
	}
}

// A guest's order joins the account of its address and makes its record under
// a contact of the order's own.
function test_record_give_a_guest_orders_record()
{
	$run = _record_give_run(array(array(5, 9, 0), array(6, 9, 0)));

	if ($run !== null) {
		pg_assert_same('9/90', $run['forms'][4], 'the same person\'s contact: the account\'s own');
		pg_assert_same('9/70', $run['forms'][5], 'another account\'s contact stays');
		$run = _record_give_run(array(array(5, 8, 0)));
		pg_assert_same('8/91', $run['forms'][4], 'the address is not this account\'s');
	}
}

function test_record_give_refusals_write_nothing()
{
	foreach (array(
		'a person who may open no account'       => array(array(1, 9, 3), 'account'),
		'an account of the giver\'s own role'    => array(array(1, 2, 2), 'account'),
		'an account above the giver'             => array(array(1, 1, 2), 'account'),
		'a disabled account'                     => array(array(1, 10, 0), 'account'),
		'no such account'                        => array(array(1, 500, 0), 'account'),
		'nothing chosen'                         => array(array(1, '', 0), 'account'),
		'a list for an id'                       => array(array(1, array(9), 0), 'account'),
		'a record that has an account'           => array(array(3, 9, 0), 'taken'),
		'no such record'                         => array(array(77, 9, 0), 'gone'),
		'a gift that waits for the payer\'s link' => array(array(1, 9, 0), 'waits', array('waits' => true)),
	) as $why => $case) {
		$run = _record_give_run(array($case[0]), $case[2] ?? array());

		if ($run === null) {
			return;
		}

		pg_assert_same(array($case[1]), $run['out'], $why);
		pg_assert_same(array('0/0', '0/44', '7/70', '99/0', '0/91', '0/70'), $run['forms'], $why);
		pg_assert_same(array(), $run['done'], $why);
	}
}

function test_record_give_a_deleted_accounts_record_can_be_given()
{
	$run = _record_give_run(array(array(4, 9, 0)));

	if ($run !== null) {
		pg_assert_same(array('given Ana Lima (ana)'), $run['out']);
		pg_assert_same('9/90', $run['forms'][3]);
	}
}

function test_record_give_two_people_at_once()
{
	$run = _record_give_run(array(array(1, 9, 0), array(1, 8, 0)));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('given Ana Lima (ana)', 'taken'), $run['out'], 'one after the other');

	$run = _record_give_run(array(array(1, 9, 0)), array('between' => 'UPDATE forms SET user_id = 8 WHERE id = 1'));
	pg_assert_same(array('taken'), $run['out'], 'both past the checks');
	pg_assert_same('8/0', $run['forms'][0], 'nothing overwritten');
	pg_assert_same(array('0/0', '0/0', '0/0', '0/0'), $run['requests']);
	pg_assert_same(array(), $run['done']);
}

function test_record_give_an_account_that_changed_since_the_choice()
{
	foreach (array('DELETE FROM user WHERE user_id = 9' => 'deleted', 'UPDATE user SET user_disabled_at = 5 WHERE user_id = 9' => 'disabled', 'UPDATE user SET user_role = 1 WHERE user_id = 9' => 'raised above the giver') as $sql => $why) {
		$run = _record_give_run(array(array(1, 9, 2)), array('between' => $sql));

		if ($run === null) {
			return;
		}

		pg_assert_same(array('account'), $run['out'], $why);
		pg_assert_same('0/0', $run['forms'][0], $why);
	}
}

function test_record_give_a_part_that_fails_gives_nothing()
{
	$run = _record_give_run(array(array(1, 9, 0)), array('fails' => 'UPDATE ws_mail_conversations'));

	if ($run !== null) {
		pg_assert_same(array('failed'), $run['out']);
		pg_assert_same('0/0', $run['forms'][0]);
		pg_assert_same(array(), $run['done']);
	}
}

function test_record_give_a_gift_given_by_hand_waits_no_longer()
{
	$run = _record_give_run(array(array(1, 9, 0)), array('had' => true));

	if ($run === null) {
		return;
	}

	pg_assert_true(in_array('gift emptied 1', $run['done'], true));
	pg_assert_false(in_array('gift emptied 1', _record_give_run(array(array(1, 8, 0)), array('had' => true))['done'], true), 'it was kept for another account');
}

function test_record_give_doors()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$post = substr($screen, (int) strpos($screen, "if (!empty(\$_POST['give_record'])) {"), 700);

	pg_assert_true(strpos($post, 'if (!$submitted_forms_manager) {') < strpos($post, 'pg_record_give($id,'), 'only who manages the form\'s records');
	pg_assert_true(strpos($screen, 'validate_token_field();') < strpos($screen, "\$_POST['give_record']"));
	pg_assert_contains("if (\$submitted_forms_manager) {\n        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php');\n        \$output_give = ", $screen);

	$update = pg_test_function_source('api_form_submission_update');
	$checked = strpos($update, 'api_form_give_fail(pg_record_give_refused(');
	$given = strpos($update, 'api_form_give_fail(pg_record_give($id');
	pg_assert_true(($checked !== false) && ($checked < strpos($update, 'api_dry_run_stop(')), 'a rehearsal is refused as the call is');
	pg_assert_true((strpos($update, 'api_dry_run_stop(') < $given) && ($given < strpos($update, 'pg_form_answer_replace($id')), 'refused before anything is written');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php');

	foreach (array('gone', 'taken', 'account', 'waits', 'failed') as $state) {
		pg_assert_true(pg_record_give_refusal($state) !== '');
	}
}
