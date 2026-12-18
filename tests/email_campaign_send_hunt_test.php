<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in e-mail campaign sending and scheduling: the
 * commercial footer of an automatic campaign's page, and the recipient a
 * finished automatic campaign hands to the profiles that follow it. No
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

// A commercial automatic campaign made for an address with no contact (a
// guest's order) carries the preferences and unsubscribe links too: the send
// fills the placeholder for every address.
function test_email_campaign_send_hunt_auto_footer_has_unsubscribe()
{
	$html = pg_auto_campaign_commercial_footer_html(array('name' => 'Acme'), 'https://example.com/pinegrap');

	pg_assert_true(strpos($html, 'Acme') !== false, 'the organization is named');
	pg_assert_true(strpos($html, 'href="https://example.com/pinegrap/email_preferences.php?id=<email_address_id></email_address_id>"') !== false, 'the preferences link with the placeholder');
	pg_assert_same(2, substr_count($html, 'email_preferences.php'), 'update preferences and unsubscribe');
}

// The profiles that follow a finished automatic campaign get its recipient's
// address beside the contact: a campaign stored for a guest's address
// (contact 0) gave create_auto_email_campaigns() neither and no follow-up
// was ever made.
function test_email_campaign_send_hunt_follow_up_takes_the_address()
{
	pg_assert_same(
		array('action' => 'email_campaign_sent', 'action_item_id' => 7, 'contact_id' => 0, 'email_address' => 'guest@example.com'),
		pg_email_campaign_follow_up_action(7, array('contact_id' => '0', 'email_address' => 'guest@example.com')),
		'a guest address is passed on');
	pg_assert_same(
		array('action' => 'email_campaign_sent', 'action_item_id' => 7, 'contact_id' => 12, 'email_address' => 'ann@example.com'),
		pg_email_campaign_follow_up_action('7', array('contact_id' => '12', 'email_address' => 'ann@example.com')),
		'a contact and its address');
	pg_assert_same(null, pg_email_campaign_follow_up_action(7, null), 'no recipient left (dropped for an opt-out)');
	pg_assert_same(null, pg_email_campaign_follow_up_action(7, array('contact_id' => '0', 'email_address' => '')), 'nobody to follow up');
	pg_assert_same(null, pg_email_campaign_follow_up_action(0, array('contact_id' => '12', 'email_address' => 'ann@example.com')), 'no profile');
}

// A commercial "joined a contact group" mail scheduled for later is checked
// against that group at the send too: a contact who unticked the group on
// the preferences screen before the send time was still mailed.
function test_email_campaign_send_hunt_joined_group_read_at_send()
{
	pg_assert_same(5, pg_email_campaign_joined_group_id('contact_group_joined', '5'), 'the group the contact joined');
	pg_assert_same(0, pg_email_campaign_joined_group_id('order_completed', '5'), 'another action names no group');
	pg_assert_same(0, pg_email_campaign_joined_group_id('contact_group_joined', '0'), 'no group');
	pg_assert_same(0, pg_email_campaign_joined_group_id(null, null), 'a manual campaign');

	$send = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
	pg_assert_contains('pg_auto_campaign_group_opted_out(', $send, 'the group read as at creation');
	pg_assert_contains('pg_email_campaign_recipient_opted_out($id, $type, $email_recipient[\'contact_id\'], $email_recipient[\'email_address\'], $action, $action_item_id)', file_get_contents(PG_FUNCTIONS_DIR . '/send_email_campaign.php'), 'Send now passes the action');
	pg_assert_contains("\$email_recipient['action'], \$email_recipient['action_item_id'])", file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php'), 'the job passes the action');
}
