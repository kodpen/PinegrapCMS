<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the BCC copy of a campaign mail (includes/fn/mail.php,
 * pg_mail_campaign_bcc_split()): the customer's message goes without the
 * BCC and is otherwise unchanged; the BCC address gets a message of its own
 * with no personal preferences or unsubscribe link, no web version tied to
 * the customer's recipient row, no List-Unsubscribe headers (no purpose)
 * and no bounce reference. Campaign sends, Send now and a flow's e-mail box
 * all reach it through email(). No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function mail_campaign_bcc_copy_test_marks()
{
	return pg_mail_campaign_personal_marks('ann@example.com', 'REF123');
}

function mail_campaign_bcc_copy_test_properties($format, $body)
{
	return array(
		'to'                 => 'ann@example.com',
		'to_name'            => 'Ann',
		'bcc'                => 'owner@example.com',
		'from_name'          => 'Shop',
		'from_email_address' => 'shop@example.com',
		'reply_to'           => 'reply@example.com',
		'subject'            => 'News',
		'format'             => $format,
		'body'               => $body,
		'type'               => 'campaign',
		'purpose'            => 'commercial',
		'bounce_ref'         => 'campaign-7',
		'reference_code'     => 'REF123',
		'notify_sender'      => true,
	);
}

function mail_campaign_bcc_copy_test_id()
{
	return urlencode(pg_email_preferences_id('ann@example.com'));
}

function test_mail_campaign_bcc_html_copy_has_no_personal_link()
{
	$id = mail_campaign_bcc_copy_test_id();
	$body = '<p><a href="https://site.test/view_email_campaign.php?r=REF123">View this email at our site</a></p>'
		. '<p>Hello Ann</p><a href="https://site.test/shop?t=news">Shop</a>'
		. 'Shop Ltd<br><a href="https://site.test/email_preferences.php?id=' . $id . '&amp;sig=abc" style="color: #666666">Update email preferences</a> or '
		. '<a href="https://site.test/email_preferences.php?id=' . $id . '&amp;sig=abc" style="color: #666666">unsubscribe</a><br>';
	$properties = mail_campaign_bcc_copy_test_properties('html', $body);

	$split = pg_mail_campaign_bcc_split($properties, mail_campaign_bcc_copy_test_marks());
	$copy = $split['copy'];

	pg_assert_true(is_array($copy), 'a campaign mail with a BCC makes a copy');
	pg_assert_same('owner@example.com', $copy['to'], 'the copy goes to the BCC address');
	pg_assert_false(array_key_exists('bcc', $copy), 'the copy carries no BCC of its own');
	pg_assert_false(array_key_exists('purpose', $copy), 'no purpose: email() adds no List-Unsubscribe headers');
	pg_assert_false(array_key_exists('bounce_ref', $copy), 'a bounce of the copy is not recorded against the campaign');
	pg_assert_false($copy['notify_sender'], 'the sender is not told about a refused copy');
	pg_assert_same('News', $copy['subject'], 'the same subject');
	pg_assert_false(strpos($copy['body'], $id) !== false, 'no preferences link of the customer');
	pg_assert_false(strpos($copy['body'], 'REF123') !== false, 'no web version of the customer\'s recipient row');
	pg_assert_contains('Update email preferences', $copy['body'], 'the footer still reads as the customer sees it');
	pg_assert_contains('View this email at our site', $copy['body'], 'the web version line is kept as text');
	pg_assert_contains('<a href="https://site.test/shop?t=news">Shop</a>', $copy['body'], 'campaign-wide links stay');
}

function test_mail_campaign_bcc_customer_copy_unchanged()
{
	$id = mail_campaign_bcc_copy_test_id();
	$body = 'Hello' . "\n\n" . 'Update email preferences or unsubscribe:' . "\n\n" . 'https://site.test/email_preferences.php?id=' . $id . '&sig=abc';
	$properties = mail_campaign_bcc_copy_test_properties('plain_text', $body);

	$split = pg_mail_campaign_bcc_split($properties, mail_campaign_bcc_copy_test_marks());
	$expected = $properties;
	unset($expected['bcc']);

	pg_assert_same($expected, $split['customer'], 'the customer\'s message is the same, without the BCC');
}

function test_mail_campaign_bcc_plain_copy_has_no_personal_link()
{
	$id = mail_campaign_bcc_copy_test_id();
	$body = 'Hello' . "\n\n" . 'Shop Ltd' . "\n\n" . 'Update email preferences or unsubscribe:' . "\n\n" . 'https://site.test/email_preferences.php?id=' . $id . '&sig=abc';

	$copy = pg_mail_campaign_bcc_split(mail_campaign_bcc_copy_test_properties('plain_text', $body), mail_campaign_bcc_copy_test_marks())['copy'];

	pg_assert_false(strpos($copy['body'], $id) !== false, 'no preferences link of the customer');
	pg_assert_false(strpos($copy['body'], 'email_preferences.php') !== false, 'the whole link is left out');
	pg_assert_contains('Shop Ltd', $copy['body'], 'the organization line stays');
	pg_assert_contains(pg_mail_campaign_bcc_left_out(), $copy['body'], 'the copy says the link was left out');
}

function test_mail_campaign_bcc_flow_html_footer_link_text()
{
	$id = mail_campaign_bcc_copy_test_id();
	$url = 'https://site.test/email_preferences.php?id=' . $id . '&sig=abc';
	$body = '<p>Hi</p><p style="font-size:12px;color:#666">Shop Ltd<br>Update email preferences or unsubscribe: <a href="' . h($url) . '">' . h($url) . '</a></p>';

	$copy = pg_mail_campaign_bcc_split(mail_campaign_bcc_copy_test_properties('html', $body), mail_campaign_bcc_copy_test_marks())['copy'];

	pg_assert_false(strpos($copy['body'], $id) !== false, 'neither the link nor its text is left');
	pg_assert_contains(h(pg_mail_campaign_bcc_left_out()), $copy['body'], 'the link written out is replaced by the note');
}

function test_mail_campaign_bcc_none_without_bcc_or_outside_campaigns()
{
	$properties = mail_campaign_bcc_copy_test_properties('html', '<p>Hi</p>');
	$properties['bcc'] = '';
	pg_assert_same(null, pg_mail_campaign_bcc_split($properties, array()), 'no BCC: nothing to split');

	$properties = mail_campaign_bcc_copy_test_properties('html', '<p>Hi</p>');
	$properties['type'] = 'system';
	pg_assert_same(null, pg_mail_campaign_bcc_split($properties, array()), 'a system mail keeps its BCC in the same message');
}

function test_mail_campaign_bcc_split_used_by_email()
{
	$mail = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$send = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
	$now = (string) file_get_contents(PG_FUNCTIONS_DIR . '/send_email_campaign.php');

	pg_assert_contains('pg_mail_campaign_bcc_split($properties', $mail, 'email() splits a campaign mail with a BCC');
	pg_assert_contains("'reference_code'", $send, 'the campaign properties name the recipient\'s reference code');
	pg_assert_contains("'reference_code' => \$email_recipient['reference_code']", $now, 'Send now passes the reference code');
}
