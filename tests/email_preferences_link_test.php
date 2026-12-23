<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the signature of an e-mail's preferences link
 * (includes/fn/mail.php): over the address, and over the contact the e-mail
 * was sent to where there is one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _email_preferences_link_run(array $calls)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_preferences_link_run.php') . ' ' . escapeshellarg((string) json_encode($calls)) . ' 2>&1');
	$answers = json_decode((string) $output, true);

	return is_array($answers) ? $answers : array_fill(0, count($calls), $output);
}

function test_preferences_signature_carries_the_contact()
{
	list($plain, $signed, $none) = _email_preferences_link_run(array(
		array('pg_email_preferences_signature', array('ann@example.com')),
		array('pg_email_preferences_signature', array(' Ann@Example.com ', 12)),
		array('pg_email_preferences_signature', array('ann@example.com', 0)),
	));

	pg_assert_same(substr(hash_hmac('sha256', 'ann@example.com', 'test-key'), 0, 40), $plain, 'without a contact as before');
	pg_assert_same($plain, $none, 'contact 0 is none');
	pg_assert_true(preg_match('/^12-[0-9a-f]{40}$/', $signed) === 1, 'the contact is written in front');
	pg_assert_false(strpos($signed, $plain), 'the address-only signature cannot be cut out of it');

	$id = urlencode(pg_email_preferences_id('ann@example.com'));

	pg_assert_same(
		array(true, true, 12, 0, 'id=' . $id . '&sig=' . $signed, $id . '&amp;sig=' . $signed),
		_email_preferences_link_run(array(
			array('pg_email_preferences_signature_valid', array('ann@example.com', $signed)),
			array('pg_email_preferences_signature_valid', array('ann@example.com', $plain)),
			array('pg_email_preferences_signature_contact', array($signed)),
			array('pg_email_preferences_signature_contact', array($plain)),
			array('pg_email_preferences_query', array('ann@example.com', 12)),
			array('pg_email_preferences_placeholder_value', array('ann@example.com', 12)),
		)),
		'both kinds are valid, the contact is read, the links carry it');
}

function test_preferences_signature_refuses_a_changed_contact()
{
	list($plain, $signed, $spelled) = _email_preferences_link_run(array(
		array('pg_email_preferences_signature', array('ann@example.com')),
		array('pg_email_preferences_signature', array('ann@example.com', 12)),
		array('pg_email_preferences_signature', array("Contact:12\nann@example.com")),
	));
	$mac = substr($signed, 3);
	$calls = array(array('pg_email_preferences_signature_valid', array('bob@example.com', $signed)));

	foreach (array('13-' . $mac, '012-' . $mac, '0-' . $mac, '-' . $mac, $mac, '12-' . $plain, '12-' . $spelled, $signed . "\n", array($signed), '') as $forged) {
		$calls[] = array('pg_email_preferences_signature_valid', array('ann@example.com', $forged));
	}

	pg_assert_same(array_fill(0, count($calls), false), _email_preferences_link_run($calls), 'another address, another contact, a cut or foreign signature');
}

// The List-Unsubscribe address opened in a browser follows the same rule, so
// it carries the contact as well; its POST accepts both signatures.
function test_list_unsubscribe_address_carries_the_contact()
{
	list($signed, $plain, $for_contact, $alone) = _email_preferences_link_run(array(
		array('pg_email_preferences_signature', array('ann@example.com', 12)),
		array('pg_email_preferences_signature', array('ann@example.com')),
		array('pg_mail_list_unsubscribe_for', array('ann@example.com', '', 12)),
		array('pg_mail_list_unsubscribe_for', array('ann@example.com', '')),
	));

	pg_assert_contains('&sig=' . $signed . '&unsubscribe=1>', $for_contact['List-Unsubscribe'] ?? '', 'a contact');
	pg_assert_same('List-Unsubscribe=One-Click', $for_contact['List-Unsubscribe-Post'] ?? '', 'the POST stays one-click');
	pg_assert_contains('&sig=' . $plain . '&unsubscribe=1>', $alone['List-Unsubscribe'] ?? '', 'no contact');

	$properties = pg_email_campaign_mail_properties(array('purpose' => 'commercial', 'contact_id' => '12'), 'ann@example.com', 'Ann', 'S', 'B');
	pg_assert_same(12, $properties['contact_id'] ?? null, 'the campaign send hands it on');
	pg_assert_false(isset(pg_email_campaign_mail_properties(array('purpose' => 'commercial', 'contact_id' => '0'), 'ann@example.com', 'Ann', 'S', 'B')['contact_id']), 'a typed recipient has none');

	foreach (array(
		'includes/fn/mail.php' => "(int) (\$properties['contact_id'] ?? 0));",
		'send_email_campaign.php' => "'contact_id' => \$email_recipient['contact_id'])",
		'includes/workspace/scheduled.php' => "\$properties['contact_id'] = pg_contact_of_address(\$address);",
	) as $file => $call) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $call) !== false, $file . ': ' . $call);
	}
}

// Every mail that goes to a contact signs the link for that contact.
function test_preferences_link_builders_give_the_contact()
{
	foreach (array(
		'send_email_campaign.php' => array("pg_email_preferences_query(\$email_recipient['email_address'], \$email_recipient['contact_id'])", "pg_email_preferences_placeholder_value(\$email_recipient['email_address'], \$email_recipient['contact_id'])"),
		'email_campaign_job.php' => array("pg_email_preferences_query(\$email_recipient['email_address'], \$email_recipient['contact_id'])", "pg_email_preferences_placeholder_value(\$email_recipient['email_address'], \$email_recipient['contact_id'])"),
		'view_email_campaign.php' => array('pg_email_preferences_placeholder_value($email_address, $contact_id)'),
		'includes/workspace/scheduled.php' => array("pg_email_preferences_placeholder_value(\$address, \$properties['contact_id'])", "pg_email_preferences_url(\$address, \$properties['contact_id'])"),
		'confirm_email_address.php' => array('pg_email_preferences_url($pg_eap_new, pg_eap_moved_contact($pg_eap_link))'),
		'includes/fn/custom_form.php' => array('pg_email_preferences_url($email_address, pg_contact_of_recipient($email_address, $contact_id))'),
		'includes/fn/campaign_test_send.php' => array("\$campaign['contact_id'] = pg_contact_of_address(\$address);", "pg_campaign_test_body(\$campaign, \$merge['fields'], \$address, null, \$campaign['contact_id'])"),
	) as $file => $calls) {
		foreach ($calls as $call) {
			pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $call) !== false, $file . ': ' . $call);
		}
	}
}
