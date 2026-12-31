<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a contact number that changed hands left to its new holder
 * (includes/fn/contact_number_since.php and its readers).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _contact_number_hunt_run()
{
	static $out = null;

	if ($out === null) {
		$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_number_hunt_run.php') . ' 2>&1'), true);
	}

	return $out;
}

// The last recorded answer decides whether a new one is written: a yes of
// whoever had the number before hid the yes of its new holder.
function test_contact_number_hunt_a_new_holders_yes_is_recorded()
{
	$got = _contact_number_hunt_run();
	pg_assert_true(is_array($got), 'the helper answers');

	if (!empty($got['skipped'])) {
		return;
	}

	pg_assert_same(array(array('channel' => 'sms', 'purpose' => 'marketing', 'status' => 'granted')), $got['changes'], 'the yes is new');
	pg_assert_same(array('contract:terms' => 'granted', 'email:group:3' => 'refused', 'email:marketing' => 'granted'), $got['bora'],
		'a refusal stays, and what the address or the account finds');
	pg_assert_same(array('email:group:3' => 'refused'), $got['by_id'], 'by the number alone only the refusal');
	pg_assert_same(array('email:group:3' => 'refused', 'sms:marketing' => 'granted'), $got['since'], 'their own answer counts');
	pg_assert_same(array('sms:marketing' => 'granted'), $got['cem'], 'a number never given again: as before');
}

// A channel tied to the merged contact by hand, a browser and a visit tied to
// it, are its own by the day of the tie, as on every screen before the merge.
function test_contact_number_hunt_a_merge_takes_what_was_tied_since()
{
	$got = _contact_number_hunt_run();
	pg_assert_true(is_array($got), 'the helper answers');

	if (!is_array($got) || !empty($got['skipped'])) {
		return;
	}

	pg_assert_same(array('orders' => array(1), 'ws_channels' => array(11), 'lead_browsers' => array(21), 'lead_visits' => array(31, 32)), $got['stays'], 'what stays with the earlier holder');
	pg_assert_same(array(), $got['stays_never_again'], 'a number never given again: everything moves');
}

// A contact becomes a lead and a customer once, and so does each of the two
// people who had its number.
function test_contact_number_hunt_lead_sources_count_each_holder()
{
	$got = _contact_number_hunt_run();
	pg_assert_true(is_array($got), 'the helper answers');

	if (!is_array($got) || !empty($got['skipped'])) {
		return;
	}

	pg_assert_same(array(array(3, 'direct', true), array(3, 'email', false), array(3, 'social', false), array(4, 'direct', false)), $got['sources'],
		'the new holder\'s lead counts and bought; the earlier one\'s did not');
}

// An order that waits for its invoice holds the deletion of its buyer, not of
// whoever got the buyer's number since.
function test_contact_number_hunt_an_earlier_holders_order_holds_nobody_else()
{
	$got = _contact_number_hunt_run();
	pg_assert_true(is_array($got), 'the helper answers');

	if (!is_array($got) || !empty($got['skipped'])) {
		return;
	}

	pg_assert_same(array(array(2), array(3)), $got['waiting'], 'the holder\'s own orders; a number never given again as before');
}
