<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Edit Campaign saved from a screen opened earlier does not start
 * again a campaign a colleague stopped meanwhile
 * (pg_email_campaign_kept_status(), edit_email_campaign.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

function test_email_campaign_kept_status()
{
	pg_assert_same('cancelled', pg_email_campaign_kept_status('ready', 'ready', 'cancelled'), 'stopped meanwhile, the status not touched');
	pg_assert_same('paused', pg_email_campaign_kept_status('ready', 'ready', 'paused'));
	pg_assert_same('ready', pg_email_campaign_kept_status('paused', 'paused', 'ready'), 'released meanwhile');
	pg_assert_same('paused', pg_email_campaign_kept_status('paused', 'ready', 'cancelled'), 'a status chosen on the screen is written');
	pg_assert_same('ready', pg_email_campaign_kept_status('ready', 'cancelled', 'cancelled'), 'started again on purpose');
	pg_assert_same('ready', pg_email_campaign_kept_status('ready', null, 'cancelled'), 'a form opened before the update writes what it posts');
	pg_assert_same('ready', pg_email_campaign_kept_status('ready', array('ready'), 'cancelled'), 'a list is no status');
	pg_assert_same(null, pg_email_campaign_kept_status(null, 'ready', 'cancelled'), 'a posted status the form does not offer stays refused');
}

function test_email_campaign_kept_status_is_wired()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_contains('<input type="hidden" name="status_was" value="', $source, 'the form posts the status it was drawn with');

	$kept = strpos($source, 'pg_email_campaign_kept_status(');
	pg_assert_true(($kept !== false) && ($kept < strpos($source, 'pg_email_campaign_released_start(')), 'read before the save uses the status');
	pg_assert_contains('$status_was = $status;', $source, 'a refused save draws the stored status as the one it was opened with');
}
