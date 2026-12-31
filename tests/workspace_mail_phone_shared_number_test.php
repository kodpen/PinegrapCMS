<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose the first WhatsApp or SMS message from a phone number is
 * when the number stands on several contact cards
 * (includes/fn/contact_phone_held.php): the conversation, the row kept of a
 * WhatsApp message, what is announced and the customer's channels name the
 * same contact, or none. No database.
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
require_once(__DIR__ . '/helpers/workspace_mail_phone_holder_steps.php');

define('PG_TEST_SHARED_NUMBER_CARDS', "INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (1, 'Selin', 'Aras', '0171 2345678'), (2, 'Nermin', 'Aras', '+491712345678')");

function test_workspace_mail_phone_shared_number_sms_has_no_contact()
{
	$got = _workspace_mail_phone_holder_run(array(PG_TEST_SHARED_NUMBER_CARDS, array('arrives', '491712345678', ''), array('arrives', '491712345678', '')), 'sms');

	if ($got !== null) {
		pg_assert_same(array(array(1, 0, 0), array(1, 0, 0)), $got['arrived'], 'one conversation, without a contact');
		pg_assert_same(array(), $got['lines'], 'no customer\'s channel hears of it');
	}
}

function test_workspace_mail_phone_shared_number_whatsapp_goes_by_the_profile_name()
{
	foreach (array(
		'the whole name'          => array('Selin Aras', 1),
		'the other one'           => array('nermin aras', 2),
		'the first name'          => array('Selin', 1),
		'no name'                 => array('', 0),
		'nobody\'s name'          => array('Deniz Kaya', 0),
		'the family\'s name only' => array('Aras', 0),
	) as $how => $case) {
		$got = _workspace_mail_phone_holder_run(array(PG_TEST_SHARED_NUMBER_CARDS, array('arrives', '491712345678', $case[0])), 'whatsapp');

		if ($got !== null) {
			pg_assert_same(array(array(1, $case[1], $case[1])), $got['arrived'], $how . ': the conversation and the kept row');
			pg_assert_same(array($case[1]), $got['announced'], $how . ': what is announced');
			pg_assert_same($case[1] ? array($case[1]) : array(), $got['lines'], $how . ': the customer\'s channels');
		}
	}
}

function test_workspace_mail_phone_shared_number_name_fits_both()
{
	foreach (array(
		'one first name'     => "INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (1, 'Selin', 'Aras', '0171 2345678'), (2, 'Selin', 'Kaya', '0171 2345678')",
		'one person\'s two'  => "INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (1, 'Selin', '', '0171 2345678'), (2, 'Selin', '', '0171 2345678')",
		'one fits better'    => "INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (1, 'Selin', '', '0171 2345678'), (2, 'Selin Naz', '', '0171 2345678')",
	) as $how => $cards) {
		$got = _workspace_mail_phone_holder_run(array($cards, array('arrives', '491712345678', 'Selin')), 'whatsapp');

		if ($got !== null) {
			pg_assert_same(array(array(1, 0, 0)), $got['arrived'], $how);
		}
	}
}

function test_workspace_mail_phone_shared_number_one_card_as_before()
{
	foreach (array('sms', 'whatsapp') as $transport) {
		$row = ($transport === 'sms') ? 0 : 1;
		$got = _workspace_mail_phone_holder_run(array(
			"INSERT INTO contacts (id, first_name, last_name, mobile_phone, home_country) VALUES (1, 'Selin', 'Aras', '0171 2345678', 'DE'), (2, 'Nermin', 'Aras', '0171 2345678', 'AT')",
			array('arrives', '491712345678', 'Deniz Kaya'),
		), $transport);

		if ($got !== null) {
			pg_assert_same(array(array(1, 1, $row)), $got['arrived'], $transport . ': the only card, whatever the profile name');
			pg_assert_same(array(1), $got['lines'], $transport . ': the customer\'s channels');
		}

		$got = _workspace_mail_phone_holder_run(array(array('arrives', '491712345678', 'Selin')), $transport);

		if ($got !== null) {
			pg_assert_same(array(array(1, 0, 0)), $got['arrived'], $transport . ': a number on no card');
		}
	}
}

function test_workspace_mail_phone_shared_number_the_contact_lost_it()
{
	$steps = array(
		"INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (3, 'Berk', 'Kaya', '0171 2345678')",
		array('arrives', '491712345678', 'Berk Kaya', 'u1'),
		"UPDATE contacts SET mobile_phone = ''",
	);

	foreach (array(
		'the name fits one'  => array('Selin Aras', 'u2', PG_TEST_SHARED_NUMBER_CARDS, 1),
		'the name fits none' => array('Deniz', 'u2', PG_TEST_SHARED_NUMBER_CARDS, 0),
		'nobody has it'      => array('Berk Kaya', 'u1', "UPDATE contacts SET home_phone = ''", 0),
	) as $how => $case) {
		$got = _workspace_mail_phone_holder_run(array_merge($steps, array($case[2], array('arrives', '491712345678', $case[0], $case[1]))), 'whatsapp');

		if ($got !== null) {
			pg_assert_same(array(array(1, 3, 3), array(2, $case[3], $case[3])), $got['arrived'], $how . ': the new conversation and the kept row');
		}
	}
}

function test_workspace_mail_phone_shared_number_an_earlier_message_ties_nobody()
{
	// The same WhatsApp user wrote while the number was on one card.
	$got = _workspace_mail_phone_holder_run(array(
		'no box',
		"INSERT INTO contacts (id, first_name, mobile_phone) VALUES (1, 'Selin', '0171 2345678')",
		array('arrives', '491712345678', '', 'u1'),
		"INSERT INTO contacts (id, first_name, mobile_phone) VALUES (2, 'Nermin', '0171 2345678')",
		array('arrives', '491712345678', '', 'u1'),
		array('arrives', '', '', 'u1'),
	), 'whatsapp');

	if ($got !== null) {
		pg_assert_same(array(1, 0, 1), array_column($got['arrived'], 2), 'only a message without a number goes by the user\'s earlier one');
		pg_assert_same(3, $got['told'], 'the bell without a conversation');
	}
}

// An open conversation belongs to the number: whoever writes next from it
// joins it, and the kept row names whom the conversation names; nobody when
// the profile name is that of another card with the number.
function test_workspace_mail_phone_shared_number_open_conversation_is_joined()
{
	$got = _workspace_mail_phone_holder_run(array(
		"INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (1, 'Selin', 'Aras', '0171 2345678')",
		array('arrives', '491712345678', 'Selin Aras'),
		"INSERT INTO contacts (id, first_name, last_name, mobile_phone) VALUES (2, 'Nermin', 'Aras', '0171 2345678')",
		array('arrives', '491712345678', 'Nermin Aras'),
		array('arrives', '491712345678', ''),
	), 'whatsapp');

	if ($got !== null) {
		pg_assert_same(array(array(1, 1, 1), array(1, 1, 0), array(1, 1, 1)), $got['arrived'], 'a conversation with a contact');
		pg_assert_same(array(1, 0, 1), $got['announced'], 'what is announced');
	}

	$got = _workspace_mail_phone_holder_run(array(PG_TEST_SHARED_NUMBER_CARDS, array('arrives', '491712345678', ''), array('arrives', '491712345678', 'Selin Aras')), 'whatsapp');

	if ($got !== null) {
		pg_assert_same(array(array(1, 0, 0), array(1, 0, 0)), $got['arrived'], 'a conversation without a contact');
		pg_assert_same(array(0, 0), $got['announced'], 'nobody is announced');
	}
}
