<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that what is sent about a record of an earlier holder of its contact
 * number goes to the record's own address or to nobody
 * (includes/fn/contact_number_since.php).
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
 * Three records of contact 7 each time: an earlier holder's with an address
 * of its own (cem), an earlier holder's without one, today's holder's (ada).
 */
function test_contact_since_sends()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_since_sends_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	if (is_array($got) && !empty($got['skipped'])) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	$cem = 'cem@example.test';
	$ada = 'ada@example.test';

	pg_assert_same(array(array($cem . '/0'), array(), array($ada . '/7')), $got['automatic'], 'an automatic e-mail: address and contact it is made with');
	pg_assert_same(array(1, 0), array($got['automatic_log'], $got['no_profile_log']), 'the log says why, where an e-mail was set up');
	pg_assert_same(array($cem, '', $ada), $got['ship_line'], 'an order that is shipped');
	pg_assert_same(array($cem, '', $ada), $got['form'], 'a submission');
	pg_assert_same(array(true, true, false), $got['confirm'], 'a subscription to confirm is not asked of today\'s holder');
	pg_assert_same(array('2' => '', '3' => 'Ada ' . $ada . ' +905550000007'), $got['volunteer'], 'a volunteer');
	pg_assert_same(array('1' => $cem, '2' => '', '3' => $ada), $got['event'], 'a ticket');
	pg_assert_same(array(array($cem . '/0'), array($ada . '/7')), $got['follow_up'], 'a follow-up of a sent campaign');
	pg_assert_same(array($cem . '/0', '/0', $ada . '/7'), $got['flow_form'], 'a flow about a submission');
	pg_assert_same(array($cem . '/0', '/0', $ada . '/7'), $got['flow_mail'], 'a flow about a conversation');
	pg_assert_same(array($cem . '/0', '/0', 'typed@example.test/7'), $got['flow_order'], 'a flow about an order');
	pg_assert_same(array('', '', '+905550000007TR'), $got['sms_form'], 'an SMS about a submission');
	pg_assert_same(array('', '', '+905550000007TR'), $got['sms_mail'], 'an SMS about a conversation');
	foreach (array('order', 'form', 'mail') as $kind) {
		pg_assert_same(array(0, 0, 7), $got['group_' . $kind], 'the contact a flow puts in a group: ' . $kind);
	}

	pg_assert_same(array(301, 304, 311), $got['cancelled'], 'a due message is held against the orders of the holder it was made for');
	pg_assert_same(array(9), $got['no_order'], 'an earlier holder\'s last order starts nothing');
	pg_assert_same(array('5550000001/0', '5550000001/0', '5550000001TR/7'), $got['whatsapp'], 'a WhatsApp message of a form: the number typed, read without today\'s holder\'s country');
	pg_assert_same(array('+905550000001/', '/', '/+905550000007'), $got['overdue'], 'an overdue notice: the account\'s number, else nobody\'s');
	pg_assert_same(array('+905550000001/', '/+905550000007', '/+905550000007'), $got['overdue_named'], 'an older account the card names: its contact\'s');
	pg_assert_same(array(
		'(email_campaigns.id IN (0, 201, 204))',
		'(email_campaigns.id IN (0))',
		'(email_campaigns.id IN (0, 203))',
	), $got['moved'], 'the waiting messages that move with a ticket');
}

/**
 * Whoever names a contact to an automatic e-mail names the record too. The
 * calls below need not: they are made while the record is being made, for the
 * contact making it, or name the contact of an account or of an address.
 */
function test_contact_since_sends_name_their_record()
{
	$listed = array(
		'custom_form.php'                      => 1,
		'includes/fn/access_ending_mails.php'  => 1,
		'includes/fn/booking_link_again.php'   => 1,
		'includes/fn/booking_messages.php'     => 1,
		'includes/fn/order_completion.php'     => 4,
		'includes/fn/store_credit_mails.php'   => 1,
		// Ask before the call.
		'includes/fn/form_submitted_mail.php'  => 1,
		'job.php'                              => 1,
	);
	$without = array();
	$with = 0;
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);

	foreach (array_merge(glob($root . '/*.php'), glob($root . '/includes/*.php'), glob($root . '/includes/fn/*.php'), glob($root . '/includes/workspace/*.php'), glob($root . '/includes/erp/*.php')) as $path) {
		$source = (string) file_get_contents($path);
		$at = 0;

		while (($at = strpos($source, 'create_auto_email_campaigns(array(', $at)) !== false) {
			$end = strpos($source, '));', $at);
			$call = substr($source, $at, $end - $at);
			$at = $end;

			if (strpos($call, "'contact_id'") === false) {
				continue;
			}

			if (strpos($call, "'record'") !== false) {
				$with++;
			} else {
				$file = substr(str_replace('\\', '/', $path), strlen($root) + 1);
				$without[$file] = ($without[$file] ?? 0) + 1;
			}
		}
	}

	pg_assert_true($with > 5, 'the calls are found');
	ksort($listed);
	ksort($without);
	pg_assert_same($listed, $without, 'names a contact and no record');
}
