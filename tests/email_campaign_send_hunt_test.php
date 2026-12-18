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
