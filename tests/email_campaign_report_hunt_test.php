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

// A campaign made from the HTML of an earlier one counts its own visits: the
// earlier campaign's codes leave the links, a code somebody typed stays.
function test_email_campaign_report_copy_leaves_old_codes()
{
	$code = urlencode(pg_mail_page_tracking_code('Winter sale', mktime(9, 5, 0, 12, 23, 2026)));
	$html = '<a href="https://site.test/shop?t=' . $code . '">a</a>'
		. '<a href="https://www.site.test/blog?cat=1&amp;t=' . $code . '&amp;x=2#top">b</a>'
		. '<a href="https://site.test/c?t=poster">c</a>'
		. '<a href="https://other.test/d?t=' . $code . '">d</a>';

	pg_assert_same(
		'<a href="https://site.test/shop">a</a>'
		. '<a href="https://www.site.test/blog?cat=1&amp;x=2#top">b</a>'
		. '<a href="https://site.test/c?t=poster">c</a>'
		. '<a href="https://other.test/d?t=' . $code . '">d</a>',
		pg_email_campaign_without_tracking_codes($html, 'site.test'));
	pg_assert_same('Winter sale_', substr(pg_email_campaign_tracking_code_in($html, 'site.test'), 0, 12), 'the code the body carries');
	pg_assert_same('', pg_email_campaign_tracking_code_in('<a href="https://site.test/c?t=poster">c</a>', 'site.test'), 'a typed code is not the campaign\'s');

	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_contains('pg_email_campaign_pasted_html(', $add, 'New campaign takes the old codes and footer out');
	pg_assert_contains('pg_email_campaign_tracking_code_in(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php'), 'an edit keeps the campaign\'s one code');
}

// The visitor tables keep 100 characters of a code: a longer one lost its
// date and never matched the visitor stored with it.
function test_email_campaign_report_code_fits_the_visitor_tables()
{
	$code = pg_email_campaign_tracking_code(str_repeat('ş', 200), mktime(9, 5, 0, 12, 23, 2026));

	pg_assert_same(100, mb_strlen($code, 'UTF-8'));
	pg_assert_contains('/2026_09:05_AM', $code, 'the date and time stay');
}

// "A test is never counted in the campaign": the links of a test carry no
// tracking code, so a visit from it is not a visit of the campaign.
function test_email_campaign_report_test_links_not_counted()
{
	$body = pg_campaign_test_body(
		array('body' => '<a href="https://site.test/shop?a=1&amp;t=Sale_12%2F23%2F2026_09%3A05_AM">a</a><a href="https://site.test/b?t=poster">b</a><a href="https://other.test/?t=5">c</a>', 'format' => 'html'),
		pg_mail_merge_contact_fields(null), 'me@example.com', null, 0, 'site.test');

	pg_assert_same('<a href="https://site.test/shop?a=1">a</a><a href="https://site.test/b">b</a><a href="https://other.test/?t=5">c</a>', $body);
}

// Edit Campaign says who the recipients are: they are picked when the
// campaign is made, so a later change of the groups changes nothing.
function test_email_campaign_report_recipients_note_is_true()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_same(false, strpos($source, 'a contact in an excluded group does not get it'), 'the old sentence');
	pg_assert_contains('pg_email_campaign_pick_text(pg_email_campaign_pick_time($id))', $source);
	pg_assert_contains('The recipients were picked when the campaign was created.', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php'));
}

// The bounce rate counts a campaign sent without a send time as well: its
// start_time is no date, so its last change says when it went.
function test_email_campaign_report_reputation_counts_campaign_without_time()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');

	pg_assert_same(
		"((email_campaigns.start_time >= FROM_UNIXTIME(1000)) OR ((email_campaigns.start_time < '1970-01-02') AND (email_campaigns.last_modified_timestamp >= '1000')))",
		pg_mail_reputation_campaign_since_sql(1000));
}

// A bulk campaign nobody waits in any more is closed even when its last
// recipient was not finished by this run: it stood "Scheduled" for good.
function test_email_campaign_report_finished_campaign_is_closed()
{
	$query = pg_email_campaigns_finished_query();

	pg_assert_contains("(email_campaigns.type = 'manual')", $query);
	pg_assert_contains("(email_campaigns.status = 'ready')", $query);
	pg_assert_contains('NOT EXISTS', $query);
	pg_assert_contains('created_timestamp < (UNIX_TIMESTAMP() - 900)', $query, 'not one still being written');
	pg_assert_contains('pg_email_campaigns_finished_query()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php'));
}

// Send Campaign with nobody left (everybody opted out meanwhile) does not
// say that the campaign was sent to all recipients.
function test_email_campaign_report_nobody_left_is_said()
{
	$summary = pg_email_campaign_send_summary(0, 0, 0, 0);

	pg_assert_true($summary['complete'], 'the campaign is over');
	pg_assert_same(false, $summary['all_sent'], 'nothing was sent');
	pg_assert_same(lang('Nothing Was Sent'), $summary['heading']);
	pg_assert_same(true, pg_email_campaign_send_summary(2, 2, 0, 0)['all_sent']);
}
