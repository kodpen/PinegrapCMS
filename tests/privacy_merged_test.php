<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a personal data request made with the address of a contact that
 * was merged, and for one of the contact it was merged into
 * (includes/fn/privacy_merged.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * What tests/helpers/privacy_merged_run.php answers, null without pdo_sqlite.
 */
function _privacy_merged_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_merged_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

/** Orders, submissions, messages and queue numbers a request takes; the copy and what waits follow the orders. */
function _privacy_merged_takes(array $expected, array $got, $how)
{
	pg_assert_same($expected, array($got['orders'], $got['forms'], $got['whatsapp_inbox'], $got['waiting_tickets']), $how . ': the erasure');
	pg_assert_same($expected[0], $got['copied'], $how . ': the copy');
	// An order written under the number of a contact that is gone is no case here.
	pg_assert_same($expected[0], array_values(array_diff($got['waits'], array(18))), $how . ': what waits in a queue');
}

function test_privacy_merged_one_name_is_one_person()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	$all = array(array(11, 12, 13, 14, 15, 16), array(21, 22, 23), array(61, 62, 63), array(71, 72));

	foreach (array('same', 'same_kept', 'chain_same', 'deleted_same', 'one_address') as $how) {
		_privacy_merged_takes($all, $got[$how], $how);
		pg_assert_same(array(false, 0), array($got[$how]['asked'], $got[$how]['left']), $how . ': nothing is asked, nothing left');
		pg_assert_same(array(array(31, 32), array(41), array(51), array(2)), array($got[$how]['email_recipients'], $got[$how]['consent_log'], $got[$how]['erp_accounts'], $got[$how]['scores']), $how);
	}

	pg_assert_same(array(array(2), array(5), array('ada@example.com', 'ada.new@example.com')), array($got['same']['contacts'], $got['same']['users'], $got['same']['emails']), 'with the account and the address of the kept contact');
	pg_assert_same(array(array(), array(1, 2)), array($got['deleted_same']['contacts'], $got['deleted_same']['numbers']), 'a deleted one is no contact any more');
	pg_assert_same(array(true, true, true, false), array($got['same']['said'], $got['chain_same']['said'], $got['deleted_same']['said'], $got['same_kept']['said']), 'the screen says it where a merge led there');
}

// The address the merged contact had is the person's too: what carries only it
// is found from the kept contact as well as from that address.
function test_privacy_merged_old_address_of_the_same_person()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	foreach (array('old_address', 'old_address_typed', 'old_address_twice') as $how) {
		pg_assert_same(array(array(31, 32, 33), array(31, 32, 33), array(81)), array($got[$how]['orders'], $got[$how]['copied'], $got[$how]['waiting_tickets']), $how);
		pg_assert_same(array(false, 0), array($got[$how]['asked'], $got[$how]['left']), $how . ': nothing is asked, nothing left');
	}

	pg_assert_same(array(2, 6), $got['old_address_twice']['contacts'], 'with a second contact of theirs that has the address');
}

// Somebody else who has one of the addresses is asked about, and what names
// nobody waits for the tick.
function test_privacy_merged_old_address_somebody_else_has()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	pg_assert_same(array(true, array('ADA ak', 'Deniz Er'), array()), array($got['old_address_given']['asked'], $got['old_address_given']['names'], $got['old_address_given']['waiting_tickets']));
	pg_assert_same(array(array(32, 33), array(), 1), array($got['old_address_given_ada']['orders'], $got['old_address_given_ada']['waiting_tickets'], $got['old_address_given_ada']['left']), 'by the name alone, the other order is counted');
	pg_assert_same(array(array(32), array(), 2), array($got['old_address_shared']['orders'], $got['old_address_shared']['waiting_tickets'], $got['old_address_shared']['left']), 'also when it is the kept address that is shared');
	pg_assert_same(array(array(), array()), array($got['old_address_deniz']['orders'], $got['old_address_deniz']['waiting_tickets']), 'never by the other person');
}

function test_privacy_merged_another_name_asks()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	foreach (array('ada_unsaid', 'bora_unsaid') as $how) {
		pg_assert_same(array(true, true, array('Bora Ak', 'Ada Ak')), array($got[$how]['asked'], $got[$how]['said'], $got[$how]['names']), $how);
		_privacy_merged_takes(array(array(), array(), array(), array()), $got[$how], $how);
		pg_assert_same(array(array(), array(), array()), array($got[$how]['contacts'], $got[$how]['numbers'], $got[$how]['lines']), $how);
	}

	pg_assert_same(array(true, array('ADA ak', 'Cem Ak')), array($got['chain_three']['asked'], $got['chain_three']['names']), 'the one between counts too');
}

// Each finds their own record; neither finds nor erases the other's.
function test_privacy_merged_each_record_goes_by_its_name()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	foreach (array('ada', 'bora_says_ada', 'ada_beside_deniz', 'deleted', 'held') as $how) {
		_privacy_merged_takes(array(array(11), array(21), array(61), array(71)), $got[$how], $how);
		pg_assert_same(array(array(), array(), array(), array()), array($got[$how]['contacts'], $got[$how]['consent_log'], $got[$how]['erp_accounts'], $got[$how]['scores']), $how . ': the kept contact is not theirs');
		pg_assert_same(array(array(1), 1, ''), array($got[$how]['numbers'], $got[$how]['marked'], $got[$how]['card']), $how . ': named by their own number; the address is marked');
		pg_assert_true($got[$how]['left'] >= 12, $how . ': the rest is counted');
	}

	foreach (array('bora', 'erased_bora', 'deleted_bora') as $how) {
		_privacy_merged_takes(array(array(12), array(22), array(62), array(72)), $got[$how], $how);
		pg_assert_same(array(array(), array()), array($got[$how]['consent_log'], $got[$how]['erp_accounts']), $how . ': what names nobody waits');
		pg_assert_same(array(array(2), 14), array($got[$how]['scores'], $got[$how]['left']), $how);
	}

	pg_assert_same(array(array(2), array(2)), array($got['bora']['contacts'], $got['bora']['lines']), 'the contact is theirs, with its lines');
	pg_assert_same(array(array(12, 16), array(2)), array($got['ada_says_bora']['orders'], $got['ada_says_bora']['contacts']), 'the other one ticked from this end');
	pg_assert_same(array(19), $got['eda']['orders'], 'somebody else is asked nothing');
	pg_assert_same(false, $got['eda']['asked']);
}

function test_privacy_merged_without_a_name_waits_for_the_tick()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	_privacy_merged_takes(array(array(11, 13, 14, 15), array(21, 23), array(61, 63), array(71)), $got['ada_all'], 'ada');
	_privacy_merged_takes(array(array(12, 13, 14, 16), array(22, 23), array(62, 63), array(72)), $got['bora_all'], 'bora');
	pg_assert_same(array(array(31), array(41), array()), array($got['ada_all']['email_recipients'], $got['ada_all']['consent_log'], $got['ada_all']['erp_accounts']), 'an address of the other is no doubt; the current account stays with the contact');
	pg_assert_same(array(array(32), array(41), array(51)), array($got['bora_all']['email_recipients'], $got['bora_all']['consent_log'], $got['bora_all']['erp_accounts']));
}

function test_privacy_merged_a_caller_that_cannot_ask()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	_privacy_merged_takes(array(array(12, 16), array(22), array(62), array(72)), $got['cannot_ask'], 'the kept contact, by its name and its own address');
	pg_assert_same(array(array(), 12), array($got['cannot_ask']['consent_log'], $got['cannot_ask']['left']), 'the rest is counted');
	_privacy_merged_takes(array(array(), array(), array(), array()), $got['deniz_cannot_ask'], 'who has the address today');
	_privacy_merged_takes(array(array(), array(), array(), array()), $got['deniz'], 'nor when ticked');
}

function test_privacy_merged_an_account_goes_by_its_address()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	pg_assert_same(array(array(6), array(11, 17)), array($got['account_ada']['users'], $got['account_ada']['orders']), 'it came with the merged contact');
	pg_assert_same(array(array(), array(12)), array($got['account_bora']['users'], $got['account_bora']['orders']));
}

function test_privacy_merged_the_tie_is_the_trail()
{
	if (($got = _privacy_merged_run()) === null) {
		return;
	}

	pg_assert_same(array(array(), false), array($got['no_line']['orders'], $got['no_line']['said']), 'without its lines nothing leads there');
	pg_assert_same(array(11, 12, 13, 14, 15, 16), $got['no_line_bora']['orders'], 'and the contact has what is under it');
	pg_assert_same(array(true, array('Bora Ak')), array($got['erased']['asked'], $got['erased']['names']), 'one erased since is not named, yet it is asked');
	pg_assert_same(false, $got['loop']['asked'], 'lines that name each other end');
}
