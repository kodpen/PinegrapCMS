<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/restore_campaigns.php: the result of a restore names
 * the campaigns of the backup that may be sent again. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/restore_campaigns.php');

function test_restore_campaigns_are_told_by_every_restored_backup()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("pg_restore_campaigns_counts(time())", $source, 'the installer counts them');

	$read = strpos($source, 'pg_restore_campaigns_counts(time())');
	$gate = strrpos(substr($source, 0, $read), 'if (');

	pg_assert_contains("if (\$install_new_site_language === '')", substr($source, $gate, 60), 'for any backup, on its own server too; never for a new site');

	$drawn = strpos($source, 'pg_restore_campaigns_html($install_campaign_rows');
	pg_assert_true($drawn > $read, 'and the result draws them');
	pg_assert_true($drawn < strpos($source, '$output_install_result = pg_install_ui_result('), 'before the result is built');
}

function test_restore_campaigns_say_nothing_when_none_waits()
{
	$rows = pg_restore_campaigns_rows(array('email' => array(0, 0), 'automatic' => array(0, 0), 'sms' => array(0, 0)), true);

	pg_assert_same(array(), $rows, 'no row');
	pg_assert_same('', pg_restore_campaigns_html($rows, '/pinegrap/'), 'no warning');
	pg_assert_same('', pg_restore_campaigns_html(pg_restore_campaigns_rows(array(), true), '/pinegrap/'), 'nothing could be counted');
}

function test_restore_campaigns_name_how_many_of_each_kind_and_link_to_their_sends()
{
	$rows = pg_restore_campaigns_rows(array('email' => array(2, 1), 'automatic' => array(4, 0), 'sms' => array(1, 0)), true);

	pg_assert_same(array(3, 4, 1), array_column($rows, 'number'), 'the paused ones are counted too');
	pg_assert_same('E-mail campaigns: 3, Automatic e-mails: 4, SMS campaigns: 1', pg_restore_campaigns_line($rows), 'the line of the run');

	$html = pg_restore_campaigns_html($rows, '/shop/pinegrap/');

	pg_assert_contains('E-mail campaigns: 3', $html, 'how many');
	pg_assert_contains('href="/shop/pinegrap/messages_sends.php?channel=email&amp;source=campaign&amp;period=90"', $html, 'the e-mail campaigns');
	pg_assert_contains('href="/shop/pinegrap/messages_sends.php?channel=email&amp;source=profile&amp;period=90"', $html, 'the automatic ones');
	pg_assert_contains('href="/shop/pinegrap/messages_sends.php?channel=sms&amp;source=campaign&amp;period=90"', $html, 'the text messages');
	pg_assert_contains('Paused, waiting for a person: 1.', $html, 'the paused one');
}

function test_restore_campaigns_words_are_true_with_the_campaign_job_off()
{
	$counts = array('email' => array(2, 0), 'automatic' => array(0, 0), 'sms' => array(1, 0));

	$on = pg_restore_campaigns_rows($counts, true);
	$off = pg_restore_campaigns_rows($counts, false);

	pg_assert_contains('without anyone pressing Send', $on[0]['line'], 'the job is on');
	pg_assert_contains('only when a person sends them', $off[0]['line'], 'the job is off');
	pg_assert_same($on[1]['line'], $off[1]['line'], 'text messages do not wait for the campaign job');

	$started = pg_restore_campaigns_rows(array('sms' => array(2, 0, 1)), false);
	pg_assert_same(2, $started[0]['number'], 'a half sent one is counted once');
	pg_assert_contains('Half sent: 1.', $started[0]['line'], 'and named, as the Sends list calls it Completed');

	$paused = pg_restore_campaigns_rows(array('email' => array(0, 2)), true);
	pg_assert_same('Paused, waiting for a person: 2.', $paused[0]['line'], 'a paused one never goes by itself');
}

function test_restore_campaigns_read_the_job_from_the_written_file()
{
	pg_assert_true(pg_restore_campaigns_job_on("<?php\ndefine('EMAIL_CAMPAIGN_JOB', true);\n"), 'true');
	pg_assert_true(pg_restore_campaigns_job_on("<?php\ndefine('EMAIL_CAMPAIGN_JOB', 'TRUE');\n"), 'the word');
	pg_assert_true(pg_restore_campaigns_job_on("<?php\r\n\tdefine(\"EMAIL_CAMPAIGN_JOB\", 1);\r\n"), 'a number');

	pg_assert_false(pg_restore_campaigns_job_on("<?php\ndefine('EMAIL_CAMPAIGN_JOB', false);\n"), 'false');
	pg_assert_false(pg_restore_campaigns_job_on("<?php\ndefine('EMAIL_CAMPAIGN_JOB', 'false');\n"), 'the word false');
	pg_assert_false(pg_restore_campaigns_job_on("<?php\ndefine('EMAIL_CAMPAIGN_JOB', '');\n"), 'empty');
	pg_assert_false(pg_restore_campaigns_job_on("<?php\n// define('EMAIL_CAMPAIGN_JOB', true);\n"), 'a comment');
	pg_assert_false(pg_restore_campaigns_job_on(''), 'no line, or no file');
}
