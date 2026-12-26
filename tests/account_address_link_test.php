<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The other doors that follow "Do not say whether an address has an account":
 * a member's change of address (includes/fn/account_address_link.php), the
 * affiliate form, the followers list and a provider's refusal.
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
function _account_address_link_run(array $in)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/account_link_doors_run.php') . ' ' . escapeshellarg((string) json_encode($in + array('door' => 'address'))));
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out, 0, 400));

	return empty($answer['skipped']) ? $answer : null;
}

function test_account_address_link_answers_both_kinds_alike()
{
	$new = _account_address_link_run(array('typed' => array('new@example.org')));
	$known = _account_address_link_run(array('typed' => array('Known@example.org')));

	if ($new === null) {
		return;
	}

	foreach (array('waits', 'told', 'before', 'account', 'contacts', 'session') as $part) {
		pg_assert_same($new[$part], $known[$part], $part);
	}

	pg_assert_same(array('We sent a link to the new address.'), $new['told']);
	pg_assert_same(array(), $new['before'], 'nothing is looked up or mailed before the answer');
	pg_assert_same('ana@example.org', $new['account']['user_email'], 'the address stays until the link');
	pg_assert_same(array('mail new@example.org Confirm your new e-mail address'), $new['done']);
	pg_assert_same(2, $new['links']);
	pg_assert_same(array('mail Known@example.org Your account at My Shop'), $known['done'], 'an address with an account hears that somebody tried');
	pg_assert_same(0, $known['links']);
	pg_assert_same(false, strpos($new['bodies'][0], 'ana@example.org'), 'the mail names nobody');
}

function test_account_address_link_who_waits()
{
	$waits = function (array $in) {
		return _account_address_link_run($in + array('typed' => array('new@example.org')))['waits'] ?? array(null);
	};

	if ($waits(array()) === array(null)) {
		return;
	}

	pg_assert_same(array(true), $waits(array()));
	pg_assert_same(array(false), $waits(array('hidden' => false)), 'the setting is off');
	pg_assert_same(array(false), $waits(array('staff' => true)), 'staff');
	pg_assert_same(array(false, false), $waits(array('typed' => array('ANA@example.org', ''))), 'the account\'s own address');
}

function test_account_address_link_one_mail_an_hour_and_the_newest_request()
{
	$twice = _account_address_link_run(array('typed' => array('new@example.org', 'new@example.org')));

	if ($twice === null) {
		return;
	}

	pg_assert_same(1, count($twice['done']), 'one mail an hour an address');
	pg_assert_same(2, count($twice['told']), 'the answer does not say so');

	$many = _account_address_link_run(array('typed' => array_map(function ($i) {
		return 'n' . $i . '@example.org';
	}, range(1, 12))));
	pg_assert_same(10, count($many['done']), 'ten new addresses a day an account');
}

function test_account_address_link_confirmed()
{
	$own = _account_address_link_run(array('typed' => array('New@example.org'), 'press' => array('confirm', 'confirm'), 'session' => 1));

	if ($own === null) {
		return;
	}

	pg_assert_same(array('confirm 1', 'invalid '), $own['pressed'], 'once');
	pg_assert_same(array('New@example.org', 'New@example.org', 1), array($own['account']['user_email'], $own['account']['user_username'], (int) $own['account']['proven']), 'a username that was the address follows it');
	pg_assert_same(array('New@example.org', 'New@example.org', 'known@example.org'), $own['contacts']);
	pg_assert_same('New@example.org', $own['session']);
	pg_assert_true(in_array('changed ana@example.org > New@example.org proven', $own['done'], true), 'the old address is told at this moment');

	$elsewhere = _account_address_link_run(array('typed' => array('new@example.org'), 'press' => array('confirm')));
	pg_assert_same(array('new@example.org', 0), array($elsewhere['account']['user_email'], (int) $elsewhere['account']['proven']), 'a browser that is not the member\'s changes it and proves nothing');

	$first = _account_address_link_run(array('typed' => array('new@example.org'), 'press' => array('confirm'), 'stored' => ''));
	pg_assert_same(array('new@example.org', 'ana@example.org'), array($first['account']['user_email'], $first['account']['user_username']), 'an account that had no address gets its first one');

	$unproven = _account_address_link_run(array('typed' => array('new@example.org'), 'press' => array('confirm'), 'session' => 1, 'proven' => 0));
	pg_assert_same(array('new@example.org', 'ana@example.org', 'known@example.org'), $unproven['contacts'], 'an address nobody proved moves the member\'s own contact alone');
}

function test_account_address_link_that_changes_nothing()
{
	$taken = _account_address_link_run(array('typed' => array('new@example.org'), 'press' => array('confirm'), 'taken' => 'new@example.org'));

	if ($taken === null) {
		return;
	}

	pg_assert_same('ana@example.org', $taken['account']['user_email'], 'somebody took it meanwhile');

	$refused = _account_address_link_run(array('typed' => array('new@example.org'), 'press' => array('refuse', 'confirm')));
	pg_assert_same(array('refuse ', 'invalid '), $refused['pressed']);
	pg_assert_same('ana@example.org', $refused['account']['user_email']);

	require_once PG_FUNCTIONS_DIR . '/waf.php';
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/confirm_account_address.php');
	pg_assert_true(preg_match('/if \(\$pg_aa_post && \(\$pg_aa_state === \'confirm\'\)\) \{\s+\$pg_aa_state = pg_account_address_confirm/', $page) === 1, 'opening the link changes nothing');
	pg_assert_contains('t', waf_credential_params('confirm_account_address.php'), 'the firewall log masks the token');
}

function test_account_address_link_the_forms_that_ask()
{
	$preferences = pg_test_read_source(PG_FUNCTIONS_DIR . '/email_preferences.php');
	$asks = strpos($preferences, 'pg_account_address_ask(');
	pg_assert_true(($asks !== false) && ($asks < strpos($preferences, 'check to see if e-mail address is already in use')), 'asked before the address is looked up');

	$affiliate = pg_test_read_source(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_contains('if (!$address_waits && (mysqli_num_rows($result) > 0)) {', $affiliate, 'the form does not say that it is taken');
	pg_assert_true(preg_match('/pg_account_address_ask\(.*?assign_field_value\(\'email_address\', \$current_user_email\)/s', $affiliate) === 1, 'the application keeps the account\'s address');
}

function test_account_address_link_followers_keep_what_was_typed()
{
	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_or_remove_watcher.php');
	pg_assert_true(preg_match('/if \(\$address_quiet && validate_email_address\(\$username_or_email_address\)\) \{\s+\$row = null;/', $form) === 1);
	pg_assert_contains("(\$address_quiet ? '' : \"OR ((\"", $form, 'a username is not compared with the typed addresses');
	pg_assert_contains("validate_email_address(\$line['add_watcher']) && pg_account_existence_hidden()", pg_test_function_source('pg_order_line_watcher'));
}

// Every refusal that knows whether an account is there goes through the one
// sentence.
function test_account_address_link_provider_refusals()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/signin.php');
	preg_match_all('/pg_signin_fail\((?!pg_account_existence_refusal\().*?\$identity\);/s', substr($source, (int) strpos($source, '$reached = ')), $others);
	$words = implode("\n", $others[0]);
	pg_assert_same(4, substr_count($source, 'pg_account_existence_refusal($label, '));
	pg_assert_same(false, strpos($words, 'account on this site'), 'no other one names an account of the site');
	pg_assert_contains('pg_account_opening_quiet()', pg_test_function_source('pg_signin_connect_finish'));
}
