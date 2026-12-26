<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the roads a walk-in queue number's notice is tried on
 * (pg_waiting_notify() and neighbours, includes/fn/walk_in_queue_tickets.php):
 * the phone first, the e-mail address when no message can go to the phone,
 * one message for one claim, and what the number page and Set-up say.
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

/**
 * The notices of helpers/walk_in_queue_notice_run.php.
 *
 * @return array|null null where they cannot be sent
 */
function walk_in_queue_notice_roads_test_run()
{
	static $run = false;

	if ($run === false) {
		$run = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/walk_in_queue_notice_run.php') . ' 2>&1', $lines);
			$run = json_decode(implode("\n", $lines), true);

			if (!is_array($run)) {
				$run = array('error' => implode("\n", $lines));
			}
		}
	}

	return $run;
}

/**
 * Checks where the notices of one run went.
 *
 * @param string $name  a key of the run
 * @param array  $roads the roads they went by, in order
 * @param string $why
 * @return void
 */
function walk_in_queue_notice_roads_test_sent($name, $roads, $why)
{
	$run = walk_in_queue_notice_roads_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run[$name]), $name . ' ' . ($run['error'] ?? ''));
	pg_assert_same($roads, array_column($run[$name]['sent'], 'road'), $why);
	pg_assert_same(count($roads), count(array_filter($run[$name]['answers'])), $why . ': the answer says whether it went');
}

function test_walk_in_queue_notice_goes_by_email_when_the_site_cannot_text()
{
	walk_in_queue_notice_roads_test_sent('no_provider', array('email'), 'no SMS provider, phone and e-mail given');
	walk_in_queue_notice_roads_test_sent('no_provider_phone', array(), 'a phone alone');
	walk_in_queue_notice_roads_test_sent('no_provider_no_email', array(), 'the place\'s e-mail notice is off');
	walk_in_queue_notice_roads_test_sent('provider', array('sms'), 'the phone first, no e-mail beside it');
}

function test_walk_in_queue_notice_goes_by_email_when_the_provider_does_not_take_the_number()
{
	walk_in_queue_notice_roads_test_sent('number_refused', array('email'), 'a number the provider does not text');
	walk_in_queue_notice_roads_test_sent('number_refused_alone', array(), 'the same with no address');
	walk_in_queue_notice_roads_test_sent('number_refused_no_email', array(), 'the same with the e-mail notice off');
}

function test_walk_in_queue_notice_tries_whatsapp_before_sms_and_email()
{
	walk_in_queue_notice_roads_test_sent('whatsapp', array('whatsapp'), 'WhatsApp takes it');
	walk_in_queue_notice_roads_test_sent('whatsapp_refused', array('sms'), 'WhatsApp refuses it');
	walk_in_queue_notice_roads_test_sent('whatsapp_and_sms_refused', array('email'), 'neither takes it');
	walk_in_queue_notice_roads_test_sent('whatsapp_switch_off', array('email'), 'the place does not send by WhatsApp');
	walk_in_queue_notice_roads_test_sent('phone_switches_off', array('email'), 'the place sends nothing to a phone');
	walk_in_queue_notice_roads_test_sent('email_alone', array('email'), 'only an address given');
}

function test_walk_in_queue_notice_on_another_road_is_claimed_once()
{
	walk_in_queue_notice_roads_test_sent('asked_twice', array('email', 'email'), 'taken and called, each asked for twice');

	$run = walk_in_queue_notice_roads_test_run();

	if ($run !== null) {
		pg_assert_same(array(true, false, true, false), $run['asked_twice']['answers']);
		pg_assert_same(5, $run['asked_twice']['notices'], 'the bits of taken and called');
		pg_assert_same(1, $run['no_provider_phone']['notices'], 'claimed though no road took it');
	}
}

function test_walk_in_queue_notice_roads_in_their_order()
{
	$notices = array('sms' => 1, 'whatsapp' => 1, 'email' => 1);

	pg_assert_same(array('whatsapp', 'sms', 'email'), pg_waiting_notice_roads($notices, '905321234567', 'a@example.com'));
	pg_assert_same(array('whatsapp', 'sms'), pg_waiting_notice_roads($notices, '905321234567', ''));
	pg_assert_same(array('email'), pg_waiting_notice_roads($notices, '', 'a@example.com'));
	pg_assert_same(array(), pg_waiting_notice_roads($notices, '', ''));
	pg_assert_same(array('sms'), pg_waiting_notice_roads(array('sms' => 1, 'whatsapp' => 0, 'email' => 0), '905321234567', 'a@example.com'));
	pg_assert_same(array(), pg_waiting_notice_roads(array(), '905321234567', 'a@example.com'));
}

function test_walk_in_queue_notice_page_asks_for_what_the_site_can_use()
{
	$notices = array('sms' => 1, 'whatsapp' => 1, 'email' => 1);

	pg_assert_same('phone', pg_waiting_notice_asks($notices, array()));
	pg_assert_same('phone', pg_waiting_notice_asks($notices, array('sms' => 'why')), 'WhatsApp still goes to a phone');
	pg_assert_same('email', pg_waiting_notice_asks($notices, array('sms' => 'why', 'whatsapp' => 'why')));
	pg_assert_same('', pg_waiting_notice_asks(array('email' => 0) + $notices, array('sms' => 'why', 'whatsapp' => 'why')), 'nothing is promised');
	pg_assert_same('email', pg_waiting_notice_asks(array('sms' => 0, 'whatsapp' => 0, 'email' => 1), array()));

	// Both screens a person takes a number on print this line and no other.
	foreach (array('queue.php', 'queue_kiosk.php') as $page) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page);
		pg_assert_contains('pg_waiting_notice_promise(', $source, $page);
		pg_assert_false(strpos($source, 'Give a phone number to get a message') !== false, $page . ': no promise of its own');
	}
}

function test_walk_in_queue_notice_why_whatsapp_cannot_send()
{
	if (!function_exists('exec')) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/walk_in_queue_whatsapp_refusal_run.php') . ' 2>&1', $lines);

	$no_template = 'No WhatsApp template is ready for the queue\'s messages.';

	pg_assert_same(array(
		'demo'         => 'No WhatsApp message is sent from a demonstration site.',
		'not_set_up'   => 'WhatsApp is not set up.',
		'no_template'  => $no_template,
		'other_event'  => $no_template,
		'marketing'    => $no_template,
		'paused'       => $no_template,
		'gone'         => $no_template,
		'one_can_go'   => '',
		'not_that_one' => $no_template,
	), json_decode(implode("\n", $lines), true), implode("\n", $lines));
}
