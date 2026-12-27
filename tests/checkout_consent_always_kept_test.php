<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the marketing boxes of a signed-in buyer's checkout that does not
 * update the contact: every answer is on the contact and in the consent log,
 * an earlier refusal is lifted only by a box that was drawn empty, and a box
 * the page did not draw writes nothing.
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
require_once(__DIR__ . '/helpers/checkout_source.php');

// Contact 3 is the buyer's (ada@example.com), user 5. Null without SQLite.
function _checkout_kept_run(array $contacts, array $calls, $proven = false)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_answers_unproven_run.php') . ' '
		. escapeshellarg((string) json_encode(array('contacts' => (object) $contacts, 'calls' => $calls, 'proven' => $proven, 'signed_in' => true))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		pg_assert_same('JSON', $output, 'the helper answers');
	}

	return !empty($seen['skipped']) ? null : $seen;
}

function _checkout_kept_no_sqlite()
{
	if (_checkout_kept_run(array(3 => 1), array()) !== null) {
		return false;
	}

	pg_assert_true(true, 'no pdo_sqlite on this runner');

	return true;
}

// The contact, its log and the boxes as they were drawn (e-mail/SMS).
function _checkout_kept_is($contacts, $log, $drawn, array $seen, $label)
{
	pg_assert_same($contacts, $seen['contacts'], $label . ': the contacts');
	pg_assert_same($log, $seen['log'], $label . ': the consent log');
	pg_assert_same($drawn, end($seen['answers']), $label . ': how the boxes were drawn');
}

function test_checkout_kept_answers_without_the_contact_updated()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$unasked = array('db', "UPDATE contacts SET opt_in = 0, opt_in_unasked = 1 WHERE id = 3");

	_checkout_kept_is(array(3 => '1'), array('marketing granted checkout', 'sms marketing granted checkout'), '1/1',
		_checkout_kept_run(array(3 => 0), array($unasked, array('checkout_alone', '1', '1'))), 'a yes');
	_checkout_kept_is(array(3 => '0'), array('marketing refused checkout', 'sms marketing refused checkout'), '1/1',
		_checkout_kept_run(array(3 => 0), array($unasked, array('checkout_alone', '0', '0'))), 'a no');
	_checkout_kept_is(array(3 => '0'), array('marketing refused checkout', 'sms marketing granted checkout'), '1/1',
		_checkout_kept_run(array(3 => 1), array(array('checkout_alone', '0', '1'))), 'a no over a stored yes');
	_checkout_kept_is(array(3 => '0 unasked'), array(), '1/1',
		_checkout_kept_run(array(3 => 0), array($unasked, array('checkout_alone', null, null))), 'no box drawn');
	_checkout_kept_is(array(3 => '1'), array('sms marketing refused checkout'), '1/1',
		_checkout_kept_run(array(3 => 1), array(array('checkout_alone', null, '0'))), 'only the SMS box drawn');
	_checkout_kept_is(array(3 => '0'), array('marketing refused checkout'), '1/1',
		_checkout_kept_run(array(3 => 1), array(array('checkout_alone', '0', null))), 'only the e-mail box drawn');
}

function test_checkout_kept_box_left_alone()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$refused = array(array('logged', 'refused', 'account', 5, 3), array('logged_sms', 'refused', 'account', 5, 3));
	$before = array('marketing refused account', 'sms marketing refused account');

	foreach (array(true, false) as $proven) {
		_checkout_kept_is(array(1 => '0', 3 => '0'), $before, '/',
			_checkout_kept_run(array(1 => 0, 3 => 0), array_merge($refused, array(array('checkout_alone', 'leave', 'leave'))), $proven), 'drawn empty');
	}

	$yes = array(array('logged', 'granted', 'account', 5, 3), array('logged_sms', 'granted', 'account', 5, 3));
	$seen = _checkout_kept_run(array(3 => 1), array_merge($yes, array(array('checkout_alone', 'leave', 'leave'))));
	_checkout_kept_is(array(3 => '1'), array('marketing granted account', 'sms marketing granted account'), '1/1', $seen, 'drawn ticked over a yes');
	pg_assert_same(array(), $seen['audit'], 'the contact is not written');
}

function test_checkout_kept_yes_over_a_refusal()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$refused = array(array('logged', 'refused', 'account', 5, 3), array('logged_sms', 'refused', 'account', 5, 3));
	$before = array('marketing refused account', 'sms marketing refused account');

	$seen = _checkout_kept_run(array(1 => 0, 3 => 0), array_merge($refused, array(array('checkout_alone', '1', '1'))), true);
	_checkout_kept_is(array(1 => '1', 3 => '1'), array_merge($before, array('marketing granted checkout', 'sms marketing granted checkout')), '/', $seen, 'ticked by the buyer');
	pg_assert_same(array(), $seen['lifted'], 'a checkout lifts no bounce block');

	$waits = array_merge($refused, array(array('checkout_alone', '1', null)));
	_checkout_kept_is(array(1 => '0', 3 => '0'), array_merge($before, array('marketing pending account_unproven')), '/',
		_checkout_kept_run(array(1 => 0, 3 => 0), $waits), 'an address that is not proven');
	pg_assert_same(array(1 => '1', 3 => '1'), _checkout_kept_run(array(1 => 0, 3 => 0), array_merge($waits, array(array('prove'))))['contacts'], 'written at the proof');

	// Drawn ticked: the page knew no refusal, as the buyer had no contact.
	$seen = _checkout_kept_run(array(1 => 0), array(array('logged', 'refused', 'account'), array('logged_sms', 'refused', 'account'), array('checkout_alone', 'leave', 'leave', array(), true)), true);
	_checkout_kept_is(array(1 => '0', 3 => '0 unasked'), $before, '1/1', $seen, 'a new contact');
}

// The contact keeps its own address and number: a no beside others is theirs,
// a yes beside others is nobody's.
function test_checkout_kept_another_address_or_number_typed()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$bob = array('db', "INSERT INTO contacts (id, email_address, opt_in) VALUES (7, 'bob@example.com', 0)");
	$own = array('db', "UPDATE contacts SET opt_in_unasked = 1, mobile_phone = '+90 532 123 45 67' WHERE id = 3");
	$other = array('bob@example.com', '0533 000 00 00');

	foreach (array(true, false) as $proven) {
		$seen = _checkout_kept_run(array(3 => 0), array($bob, $own, array('checkout_alone', 'leave', 'leave', $other)), $proven);
		_checkout_kept_is(array(3 => '0 unasked', 7 => '0'), array(), '1/1', $seen, 'a yes beside others');
		pg_assert_same(array(), $seen['audit'], 'nobody is written');
	}

	// A number that cannot be read is another one, not none.
	pg_assert_same(array(), _checkout_kept_run(array(3 => 1), array(array('db', "UPDATE contacts SET mobile_phone = '12 34' WHERE id = 3"), array('checkout_alone', null, '1')))['log'], 'an unreadable number');

	_checkout_kept_is(array(3 => '0', 7 => '0'), array('marketing refused checkout', 'sms marketing refused checkout'), '1/1',
		_checkout_kept_run(array(3 => 1), array($bob, $own, array('checkout_alone', '0', '0', $other)), true), 'a no beside others');
	_checkout_kept_is(array(3 => '1'), array('sms marketing refused checkout'), '1/1',
		_checkout_kept_run(array(3 => 1), array(array('db', "UPDATE contacts SET mobile_phone = '05321234567' WHERE id = 3"), array('checkout_alone', null, '0', array('ada@example.com', '0212 000 00 00')))), 'a no beside a landline');

	// The refuser's empty box, ticked beside another address: nothing waits.
	$refused = array(array('logged', 'refused', 'account', 5, 3), array('logged_sms', 'refused', 'account', 5, 3));
	_checkout_kept_is(array(3 => '0', 7 => '0'), array('marketing refused account', 'sms marketing refused account'), '/',
		_checkout_kept_run(array(3 => 0), array_merge($refused, array($bob, array('db', "UPDATE contacts SET mobile_phone = '05321234567' WHERE id = 3"), array('checkout_alone', '1', '1', $other)))), 'a refusal');
}

function test_checkout_kept_the_same_address_and_number_typed_otherwise()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$own = array('db', "UPDATE contacts SET opt_in_unasked = 1, mobile_phone = '+90 532 123 45 67' WHERE id = 3");
	_checkout_kept_is(array(3 => '1'), array('marketing granted checkout', 'sms marketing granted checkout'), '1/1',
		_checkout_kept_run(array(3 => 0), array($own, array('checkout_alone', '1', '1', array(' ADA@Example.com ', '0532 1234567')))), 'letter case and spaces');

	// A contact without either is asked under the typed ones.
	$new = _checkout_kept_run(array(), array(array('checkout_alone', '1', '1', array(), true)));
	pg_assert_same(array(3 => '1'), $new['contacts'], 'a new contact');
	pg_assert_same(array('marketing granted checkout', 'sms marketing granted checkout'), $new['log'], 'its rows');
	pg_assert_same(array(), $new['audit'], 'the create line is the handler\'s');
	pg_assert_same(array(), _checkout_kept_run(array(3 => 1), array(array('checkout_alone', null, '1', array('ada@example.com', '0212 000 00 00'))))['log'], 'a yes for no mobile number');
}

// The same rule for the SMS box where the contact is updated, and a guest's.
function test_checkout_kept_sms_yes_lifts_only_from_an_empty_box()
{
	if (_checkout_kept_no_sqlite()) {
		return;
	}

	$refused = array('logged_sms', 'refused', 'account', 0, 1);
	$before = array('sms marketing refused account');
	$away = array('db', "UPDATE contacts SET email_address = 'other@example.com' WHERE id = 3");

	pg_assert_same($before, _checkout_kept_run(array(3 => 1), array($refused, array('checkout_sms', 'leave')))['log'], 'drawn empty, left alone');
	pg_assert_same(array_merge($before, array('sms marketing granted checkout')), _checkout_kept_run(array(3 => 1), array($refused, array('checkout_sms', '1')))['log'], 'drawn empty, ticked');
	pg_assert_same($before, _checkout_kept_run(array(3 => 1), array($away, $refused, array('checkout_sms', 'leave')))['log'], 'another address typed, drawn ticked');
	pg_assert_same($before, _checkout_kept_run(array(3 => 1), array($refused, array('checkout_sms', 'leave', false)))['log'], 'a guest at an address that refused');
	pg_assert_same(array('sms marketing granted checkout'), _checkout_kept_run(array(3 => 1), array(array('checkout_sms', 'leave', false)))['log'], 'a guest nobody asked');
	pg_assert_same(array('sms marketing refused checkout', 'sms marketing granted checkout'), _checkout_kept_run(array(3 => 1), array(array('checkout_sms', '0', false), array('checkout_sms', '1', false)))['log'], 'a guest back at the box');
}

// Every handler writes the answers in the branch that leaves the contact as
// it is, from the same posted fields as the other branch.
function test_checkout_kept_in_every_handler()
{
	$sms = "pg_consent_checkout_sms_answers(\$liveform->get_field_value('opt_in_sms_shown'), \$ghost, \$liveform->get_field_value('billing_phone_number'), \$liveform->get_field_value('opt_in_sms'), \$liveform->get_field_value('billing_country'))";

	foreach (array('billing_information.php' => "\$contact_taken['made']", 'express_order.php' => "\$contact_taken['made']", 'submit_order.php' => '$contact_made_here') as $file => $new) {
		$source = (string) preg_replace('/\s+/', ' ', pg_test_checkout_source($file));
		$else = strpos($source, "} else { if (\$liveform->field_in_session('tax_number'))");
		$call = 'pg_checkout_opt_in_alone($liveform, (int) $contact_id, ' . $new . ', (int) $user_id' . array('billing_information.php' => ", !\$contact_taken['made']);", 'express_order.php' => ", !\$contact_taken['made']);", 'submit_order.php' => ', true);')[$file];

		pg_assert_true($else !== false, $file . ': the branch');
		pg_assert_true(strpos($source, $call, (int) $else) !== false, $file . ': the answers there');
		pg_assert_same(1, substr_count($source, 'pg_checkout_opt_in_alone('), $file . ': once');
		pg_assert_contains('pg_checkout_sms_answers($opt_in_written, ' . $sms, $source, $file . ': the SMS answer of an updated contact');
	}
}
