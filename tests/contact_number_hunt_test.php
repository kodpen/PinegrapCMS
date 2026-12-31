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
