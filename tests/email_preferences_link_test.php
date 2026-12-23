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

if (!defined('ENCRYPTION_KEY')) {
	define('ENCRYPTION_KEY', 'test-key');
}

function test_preferences_signature_carries_the_contact()
{
	$plain = pg_email_preferences_signature('ann@example.com');
	$signed = pg_email_preferences_signature(' Ann@Example.com ', 12);

	pg_assert_same(substr(hash_hmac('sha256', 'ann@example.com', (string) ENCRYPTION_KEY), 0, 40), $plain, 'without a contact as before');
	pg_assert_same($plain, pg_email_preferences_signature('ann@example.com', 0), 'contact 0 is none');
	pg_assert_true(preg_match('/^12-[0-9a-f]{40}$/', $signed) === 1, 'the contact is written in front');
	pg_assert_false(strpos($signed, $plain), 'the address-only signature cannot be cut out of it');

	pg_assert_true(pg_email_preferences_signature_valid('ann@example.com', $signed), 'valid for its address');
	pg_assert_true(pg_email_preferences_signature_valid('ann@example.com', $plain), 'an older link stays valid');
	pg_assert_same(12, pg_email_preferences_signature_contact($signed), 'the contact');
	pg_assert_same(0, pg_email_preferences_signature_contact($plain), 'none');
}

function test_preferences_signature_refuses_a_changed_contact()
{
	$signed = pg_email_preferences_signature('ann@example.com', 12);
	$mac = substr($signed, 3);

	foreach (array('13-' . $mac, '012-' . $mac, '0-' . $mac, '-' . $mac, $mac, '12-' . pg_email_preferences_signature('ann@example.com'), $signed . "\n", array($signed)) as $forged) {
		pg_assert_false(pg_email_preferences_signature_valid('ann@example.com', $forged), json_encode($forged));
	}

	pg_assert_false(pg_email_preferences_signature_valid('bob@example.com', $signed), 'another address');
	pg_assert_false(pg_email_preferences_signature_valid('ann@example.com', pg_email_preferences_signature("Contact:12\nann@example.com")), 'an address spelled as the signed text');
}

function test_preferences_links_take_the_contact()
{
	$signed = pg_email_preferences_signature('ann@example.com', 12);
	$id = urlencode(pg_email_preferences_id('ann@example.com'));

	pg_assert_same('id=' . $id . '&sig=' . $signed, pg_email_preferences_query('ann@example.com', 12), 'the query');
	pg_assert_same($id . '&amp;sig=' . $signed, pg_email_preferences_placeholder_value('ann@example.com', 12), 'the placeholder of an HTML body');
}
