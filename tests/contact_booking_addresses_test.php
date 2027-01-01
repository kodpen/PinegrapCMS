<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a booking made with the address of a contact that was merged
 * away is the contact's that stayed (includes/fn/contact_booking_addresses.php).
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
 * What tests/helpers/contact_booking_addresses_run.php answers, null without
 * pdo_sqlite.
 */
function _contact_booking_addresses_run()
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
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_booking_addresses_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . substr(implode(' ', $lines), 0, 800));

	return $got = (is_array($got) ? $got : null);
}

function test_contact_booking_addresses_cards()
{
	if (($got = _contact_booking_addresses_run()) === null) {
		return;
	}

	$whose = array(
		1  => array(1, 'its own address'),
		2  => array(1, 'the address that went in the merge'),
		3  => array(1, 'one that went two merges ago'),
		4  => array(0, 'somebody of another name who shared it'),
		5  => array(1, 'no name'),
		6  => array(3, 'an address on another card today is that contact\'s'),
		7  => array(2, 'an address two merged people shared goes by the name'),
		8  => array(5, 'the other of the two'),
		9  => array(0, 'neither of the two'),
		10 => array(4, 'nobody ever had a name'),
		11 => array(6, 'the name of the contact that stayed'),
		12 => array(0, 'not its name'),
		13 => array(6, 'a company\'s'),
		14 => array(0, 'the contact that stayed was deleted'),
		15 => array(0, 'a contact deleted, not merged'),
		16 => array(1, 'the name goes before the account'),
		17 => array(6, 'no name of the merge: the account\'s'),
		18 => array(1, 'booked with a relative\'s account'),
	);

	foreach ($whose as $id => $one) {
		pg_assert_same($one[0], $got['whose'][$id] ?? null, 'Customer card: ' . $one[1]);
		pg_assert_same($one[0], $got['list'][$id] ?? null, 'Bookings card: ' . $one[1]);
	}
}

function test_contact_booking_addresses_of_contacts()
{
	if (($got = _contact_booking_addresses_run()) === null) {
		return;
	}

	$addresses = $got['addresses'];
	sort($addresses[1]);
	pg_assert_same(array(
		1 => array('ayse@example.test', 'first@example.test', 'second@example.test'),
		2 => array('can@example.test', 'family@example.test'),
		3 => array('claimed@example.test'),
		5 => array('kaya@example.test', 'family@example.test'),
	), $addresses, 'its own and the merged ones, none that is on a card');
}

function test_contact_booking_addresses_group_rule()
{
	if (($got = _contact_booking_addresses_run()) === null) {
		return;
	}

	$cards = array_values(array_unique(array_filter($got['whose'])));
	sort($cards);
	pg_assert_same($cards, $got['rule']['yes'], 'a booking ahead: those whose card lists one');
	pg_assert_same(array(7, 8), $got['rule']['no'], 'the others; the account another person\'s booking was made with is no answer');
}

function test_contact_booking_addresses_personal_data()
{
	if (($got = _contact_booking_addresses_run()) === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3, 5, 16, 18), $got['request']['export'], 'the export');
	pg_assert_same($got['request']['export'], $got['request']['erasure'], 'the erasure finds what the export finds');
	pg_assert_same($got['request']['export'], $got['request']['active'], 'and each keeps the contact from being passive');

	foreach (array('mixed_unsaid', 'mixed') as $how) {
		pg_assert_same(array(array(2), array(2)), array($got[$how]['export'], $got[$how]['erasure']), $how . ': one in the other\'s name is neither found nor erased');
		pg_assert_same(array(1, 2), $got[$how]['active'], $how . ': it stands on the card, so the contact is not passive');
	}

	$source = pg_test_function_source('pg_privacy_erase_scope');
	pg_assert_contains('pg_contact_booking_of_found($found, $meant)', $source, 'the scope both of them read');
}

function test_contact_booking_addresses_queries()
{
	if (($got = _contact_booking_addresses_run()) === null) {
		return;
	}

	pg_assert_same(array(true, true), array_column($got['many'], 'right'));
	pg_assert_same($got['many'][0]['queries'], $got['many'][1]['queries'], 'as many queries for 200 contacts as for 20');
}
