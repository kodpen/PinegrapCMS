<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * With the e-mail campaign job off a campaign goes out only when "Send
 * Campaign" is pressed on Edit Campaign (#19383): what the screens, the Site
 * API and the assistant say in both states of email_campaign_job_enabled().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_words.php';
require_once PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_calendar.php';

function campaign_words_test_lacks($needle, $haystack, $label = '')
{
	pg_assert_false(strpos($haystack, $needle) !== false, $label . ' lacks ' . $needle);
}

function test_campaign_words_after_create()
{
	$on = pg_email_campaign_created_text(true);
	$off = pg_email_campaign_created_text(false);

	pg_assert_contains(lang('Scheduled'), $on, 'the status is named as the form names it');
	campaign_words_test_lacks('Send Campaign', $on, 'nothing is left to press');
	pg_assert_contains(lang('Ready to Send'), $off);
	pg_assert_contains('"' . lang('Send Campaign') . '"', $off, 'the button still to press');
}

function test_campaign_words_beside_status()
{
	pg_assert_contains('by itself', pg_email_campaign_status_help(true, 0, 1700000000));
	campaign_words_test_lacks('Send Campaign', pg_email_campaign_status_help(true, 0, 1700000000));

	$off = pg_email_campaign_status_help(false, 0, 1700000000);
	pg_assert_contains('Send Campaign', $off);
	campaign_words_test_lacks('send time', $off, 'no send time, no word about one');

	pg_assert_contains('send time', pg_email_campaign_status_help(false, 1700003600, 1700000000), 'a date to come is not kept while the job is off');
	pg_assert_same($off, pg_email_campaign_status_help(false, 1699990000, 1700000000), 'a date gone by is not mentioned');
}

function test_campaign_words_after_save()
{
	$now = 1700000000;
	$plain = lang('The campaign has been saved.');

	foreach (array('paused', 'cancelled') as $status) {
		pg_assert_same($plain, pg_email_campaign_saved_html($status, 7, 0, $now, true), $status . ' promises nothing');
		pg_assert_same($plain, pg_email_campaign_saved_html($status, 7, 0, $now, false), $status . ' asks for nothing');
	}

	$off = pg_email_campaign_saved_html('ready', 7, $now + 3600, $now, false);
	pg_assert_contains('Send Campaign', $off, 'says what still has to be pressed');
	pg_assert_contains('href="edit_email_campaign.php?id=7"', $off, 'and links back to the campaign');

	$now_on = pg_email_campaign_saved_html('ready', 7, 0, $now, true);
	$later_on = pg_email_campaign_saved_html('ready', 7, $now + 3600, $now, true);
	pg_assert_contains('next run', $now_on);
	pg_assert_contains('send time', $later_on);
	campaign_words_test_lacks('Send Campaign', $now_on . $later_on);
}

function test_campaign_words_screens_use_them()
{
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_contains('pg_email_campaign_status_help(email_campaign_job_enabled(),', $edit);
	pg_assert_contains('pg_email_campaign_saved_html($new_status, $id,', $edit);
	pg_assert_contains("(!\$waits || (strpos(\$_POST['send_to'], '/view_email_campaigns.php') !== false))", $edit, 'a waiting campaign returns to the list that shows the notice');
	pg_assert_contains("get_email_campaign_status_name('ready')", $edit, 'the option reads the one name of the status');
	campaign_words_test_lacks("\$ready_label = lang('Scheduled')", $edit, 'no second copy of the rule');

	pg_assert_contains('pg_email_campaign_created_text(email_campaign_job_enabled())', pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php'));

	foreach (array('view_email_campaign_profiles.php', 'add_email_campaign_profile.php', 'edit_email_campaign_profile.php') as $file) {
		pg_assert_contains('pg_email_campaign_profiles_wait_note(email_campaign_job_enabled(), $user)', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_campaign_words_waits_text()
{
	pg_assert_same('', pg_email_campaign_waits_text('ready', true));
	pg_assert_same('', pg_email_campaign_waits_text('paused', false));
	pg_assert_contains('Send Campaign', pg_email_campaign_waits_text('ready', false));
}

function test_campaign_words_profiles_note()
{
	pg_assert_same('', pg_email_campaign_profiles_wait_note(true, array('role' => 0)));
	pg_assert_contains('Send Campaign', pg_email_campaign_profiles_wait_note(false, array('role' => 3)));
	campaign_words_test_lacks('<a ', pg_email_campaign_profiles_wait_note(false, array('role' => 3)), 'the setting is not theirs');
	pg_assert_contains('<a ', pg_email_campaign_profiles_wait_note(false, array('role' => 2)));
}

// Sends named a ready campaign "Scheduled" or "Sending" whatever the job.
function test_campaign_words_sends_states()
{
	$filters = pg_messages_sends_filters(array());
	$manager = array('id' => 4, 'role' => 2);

	foreach (array('email_campaign', 'automatic') as $branch) {
		$off = pg_messages_sends_branch_sql($branch, $filters, $manager, 1700000000, array(), false);
		$on = pg_messages_sends_branch_sql($branch, $filters, $manager, 1700000000, array(), true);

		pg_assert_contains("WHEN c.status = 'ready' THEN 'ready'", $off['sql'], $branch);
		campaign_words_test_lacks("THEN 'sending'", $off['sql'], $branch);
		campaign_words_test_lacks("THEN 'ready'", $on['sql'], $branch);
		pg_assert_same(substr_count($off['sql'], '?'), count($off['params']), $branch . ' binds every value');
		pg_assert_same(substr_count($on['sql'], '?'), count($on['params']), $branch . ' binds every value');
	}

	$sms = pg_messages_sends_branch_sql('sms_campaign', $filters, $manager, 1700000000, array(), false);
	pg_assert_contains("THEN 'scheduled'", $sms['sql'], 'an SMS campaign is queued by the general job');

	pg_assert_true(isset(pg_messages_sends_states(false)['ready']));
	pg_assert_false(isset(pg_messages_sends_states(true)['ready']));
}

function test_campaign_words_calendar_mark()
{
	$entry = array('kind' => 'campaign', 'at' => 1700000000, 'title' => 'Sale', 'url' => 'edit_email_campaign.php?id=7', 'groups' => array());

	campaign_words_test_lacks('Send Campaign', pg_messages_calendar_chip_html($entry, true));
	pg_assert_contains('Send Campaign', pg_messages_calendar_chip_html($entry + array('waits' => true), true));
	pg_assert_contains("'waits' => !email_campaign_job_enabled()", pg_test_function_source('pg_messages_calendar_email_campaigns'));
}

function test_campaign_words_api_and_assistant()
{
	require_once PG_FUNCTIONS_DIR . '/includes/api/resources/campaigns.php';
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php';

	pg_assert_same('boolean', api_campaign_schema()['sends_by_itself']);
	pg_assert_contains("'sends_by_itself' => email_campaign_job_enabled()", pg_test_function_source('api_campaign_present'));

	foreach (array(true, false) as $short) {
		$line = ws_record_site_campaign_line(array('id' => 5, 'type' => 'manual', 'sends_by_itself' => false), $short);
		pg_assert_same(false, $line['sends_by_itself'], 'the assistant reads it');
	}
}
