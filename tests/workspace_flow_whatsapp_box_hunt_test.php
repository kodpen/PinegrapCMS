<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the flow Send a WhatsApp message box
 * (includes/workspace/flow_whatsapp_box.php): the reason a run gives when
 * the record's person has no number names WhatsApp, not SMS, and the
 * e-mail in the message's place says why it could not go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_flow_whatsapp_box_hunt_person_reason_names_whatsapp()
{
	$unread = ws_step_whatsapp_person_error(lang('The flow\'s owner may not read the record the run is about, so no SMS was sent.'));
	$none = ws_step_whatsapp_person_error(lang('The person of the record the run is about has no mobile number an SMS can be sent to.'));

	pg_assert_true(strpos($unread, 'SMS') === false, 'a record the owner may not read: ' . $unread);
	pg_assert_true(strpos($unread, 'WhatsApp') !== false, 'names the WhatsApp message');
	pg_assert_true(strpos($none, 'SMS') === false, 'a person without a mobile: ' . $none);
	pg_assert_true(strpos($none, 'WhatsApp') !== false, 'names the WhatsApp message');

	$no_record = lang('The run is about no order, form, booking, contact, sales quote or e-mail with a person to write to.');

	pg_assert_same($no_record, ws_step_whatsapp_person_error($no_record), 'a reason that names no channel stays');
	pg_assert_same('', ws_step_whatsapp_person_error(''), 'no reason');
}

function test_workspace_flow_whatsapp_box_hunt_fallback_reason()
{
	$always = function ($address) {
		return '';
	};
	$person = array('recipient' => 'record_person', 'category' => 'UTILITY');
	$either = lang('The person of the record the run is about has no e-mail address either.');

	pg_assert_same($either, ws_step_whatsapp_fallback_to($person, '', $always)['error'], 'no address');
	pg_assert_same($either, ws_step_whatsapp_fallback_to($person, '', $always, lang('The person of the record the run is about has no e-mail address.'))['error'], 'a person without an address');

	// The number's reason already says the owner may not read the record,
	// or that there is no record: the e-mail is not blamed on an address.
	foreach (array(lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.'),
		lang('The run is about no order, form, booking, contact, sales quote or e-mail with a person to write to.')) as $why) {
		$error = ws_step_whatsapp_fallback_to($person, '', $always, $why)['error'];

		pg_assert_true(($error !== '') && ($error !== $either), 'not "no e-mail address" for: ' . $why);
	}
}
