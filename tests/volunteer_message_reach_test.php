<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which channels reach a volunteer
 * (pg_volunteer_person_channels() and neighbours,
 * includes/fn/volunteer_messages.php): a number the SMS provider does not
 * text and a site without SMS fall to the e-mail, whom the shift's call
 * counts, and what the volunteer's page and Set-up offer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_page_view.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * The calls of helpers/volunteer_message_run.php.
 *
 * @return array|null null where they cannot be sent
 */
function volunteer_message_reach_test_run()
{
	static $run = false;

	if ($run === false) {
		$run = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/volunteer_message_run.php') . ' 2>&1', $lines);
			$run = json_decode(implode("\n", $lines), true);

			if (!is_array($run)) {
				$run = array('error' => implode("\n", $lines));
			}
		}
	}

	return $run;
}

/**
 * Checks one call of the run: the one road it went by, and that the shift's
 * call counts the volunteer exactly when a road takes the message.
 *
 * @param string $name a key of the run
 * @param string $road '' for none
 * @param string $why
 * @return void
 */
function volunteer_message_reach_test_went($name, $road, $why)
{
	$run = volunteer_message_reach_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run[$name]), $name . ' ' . ($run['error'] ?? ''));
	pg_assert_same(array('by' => $road, 'sent' => ($road === '') ? array() : array($road), 'asked' => ($road !== '')), $run[$name], $why);
}

function test_volunteer_message_goes_by_email_when_the_provider_does_not_text_the_number()
{
	volunteer_message_reach_test_went('texted', 'sms', 'a number the provider texts');
	volunteer_message_reach_test_went('refused', 'email', 'a number the provider refuses');
	volunteer_message_reach_test_went('refused_no_email', '', 'the same with no address');
	volunteer_message_reach_test_went('refused_sms_only', '', 'the programme does not allow e-mail');
	volunteer_message_reach_test_went('abroad_other_provider', 'sms', 'a provider that texts abroad');
}

function test_volunteer_message_goes_by_email_when_the_site_sends_no_sms()
{
	volunteer_message_reach_test_went('no_provider', 'email', 'no provider set up');
	volunteer_message_reach_test_went('switched_off', 'email', 'SMS switched off');
	volunteer_message_reach_test_went('no_provider_no_email', '', 'no provider and no address');
}

function test_volunteer_message_by_whatsapp_falls_on_as_before()
{
	volunteer_message_reach_test_went('whatsapp', 'whatsapp', 'WhatsApp takes a number SMS does not');
	volunteer_message_reach_test_went('whatsapp_refused', 'sms', 'WhatsApp refuses it');
	volunteer_message_reach_test_went('refused_to_whatsapp', 'whatsapp', 'SMS chosen, the number refused, no address');
	volunteer_message_reach_test_went('whatsapp_alone', '', 'only WhatsApp allowed and it is not set up');
}

function test_volunteer_person_channels_reads_the_number_by_the_contact()
{
	$both = array('email', 'sms');
	$person = array('call_channel' => 'sms', 'mobile_phone' => '0532 123 45 67', 'home_country' => 'TR', 'business_country' => '', 'email_address' => 'ann@example.test');

	pg_assert_same(array('sms', 'email'), pg_volunteer_person_channels($person, $both, 'netgsm'));
	pg_assert_same(array('email'), pg_volunteer_person_channels(array('mobile_phone' => '+447700900123') + $person, $both, 'netgsm'));
	pg_assert_same(array('email'), pg_volunteer_person_channels($person, $both, ''));
	pg_assert_same(array('email', 'whatsapp'), pg_volunteer_person_channels($person, array('email', 'sms', 'whatsapp'), ''), 'WhatsApp needs a number, not the SMS provider');
	pg_assert_same(array(), pg_volunteer_person_channels(array('email_address' => null) + $person, $both, ''));
}

function test_volunteer_channel_refusals_ask_only_for_the_channels_given()
{
	pg_assert_same(array(), pg_volunteer_channel_refusals(array('email')), 'e-mail is never refused, and nothing is asked');
	pg_assert_same(array('email'), pg_volunteer_calls_sendable(array('email')));
	pg_assert_same('', pg_volunteer_sms_provider(array('email', 'whatsapp')));
}

function test_volunteer_page_offers_the_channels_that_reach_them()
{
	$view = array(
		'programme' => array('id' => 1, 'name' => 'Food bank', 'state' => 'paused', 'roles' => array('r1' => array('name' => 'Driver')), 'call_channels' => array('email', 'sms', 'whatsapp')),
		'volunteer' => array('id' => 4, 'state' => 'applied', 'calls' => '1', 'call_channel' => 'sms'),
		'mine' => array(), 'open' => array(), 'documents' => array(), 'approved_minutes' => 0,
	);
	$form = array('action' => '/volunteer.php', 'hidden' => '');
	$c = pg_volunteer_page_secure_classes();
	$calls = function (array $channels) use ($view, $form, $c) {
		return pg_volunteer_programme_values($view + array('call_channels' => $channels), $form, $c)['calls_form_html'];
	};

	pg_assert_same('', $calls(array()), 'no channel reaches them: no switch promises a call');
	pg_assert_contains('<option value="whatsapp">', $calls(array('email', 'whatsapp')));
	pg_assert_false(strpos($calls(array('email', 'whatsapp')), 'value="sms"') !== false, 'SMS cannot reach them');
	pg_assert_false(strpos($calls(array('email')), 'name="channel"') !== false, 'one channel: nothing posted, so the SMS chosen before stays stored');
	pg_assert_contains("'call_channels' => \$reach", pg_test_function_source('pg_volunteer_self_view'));
}
