<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults a campaign e-mail met between its draft and its report:
 * the blank body, the changed design, the tracking codes of a copy and of a
 * test, the figures and the end of the campaign. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_test_send.php');

// A plain text campaign is never saved without a body, wherever it is saved:
// New campaign refused it, a later save took it and mailed blank messages.
function test_email_campaign_report_blank_body_refused()
{
	pg_assert_same(lang('Type the e-mail body.'), pg_email_campaign_body_error('plain_text', " \n"), 'only spaces');
	pg_assert_same('', pg_email_campaign_body_error('plain_text', 'Hello'), 'a body');
	pg_assert_same('', pg_email_campaign_body_error('html', ''), 'an HTML body has its own checks');

	foreach (array('/edit_email_campaign.php', '/includes/api/resources/campaigns.php', '/includes/workspace/ai_campaign_kinds.php') as $file) {
		pg_assert_contains('pg_email_campaign_body_error(', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}

// The time a design was taken is kept with the body: read from the
// campaign's last save, any other save hid that the design is newer.
function test_email_campaign_report_design_taken_time_kept()
{
	$body = '<html><body>x</body></html>' . pg_campaign_content_taken_mark(500);

	pg_assert_same(500, pg_campaign_content_taken_at($body, 900), 'the mark, not the last save');
	pg_assert_same(900, pg_campaign_content_taken_at('<html><body>x</body></html>', 900), 'a body stored without a mark');
	pg_assert_true(pg_campaign_content_design_changed(700, pg_campaign_content_taken_at($body, 900)), 'still changed after another save');
}
