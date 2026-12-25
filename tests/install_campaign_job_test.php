<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/install_campaign_job.php: a new site sends its
 * campaigns and automatic e-mails by itself from the first day. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_campaign_job.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_audits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');

function test_install_campaign_job_is_on_for_a_new_site()
{
	pg_assert_same('true', pg_install_campaign_job_value('en', null), 'the screen has no field for it');
	pg_assert_same('true', pg_install_campaign_job_value('tr', ''), 'an empty field');
	pg_assert_same('true', pg_install_campaign_job_value('en', 'true'), 'asked for');
}

function test_install_campaign_job_stays_off_when_the_installation_says_so()
{
	pg_assert_same('false', pg_install_campaign_job_value('en', 'false'), 'switched off on purpose');
	pg_assert_same('false', pg_install_campaign_job_value('en', '0'), 'any other word for off');
}

// A restored backup may hold campaigns that wait since long.
function test_install_campaign_job_of_a_restored_site_is_what_the_form_says()
{
	pg_assert_same('', pg_install_campaign_job_value('', null), 'nothing said');
	pg_assert_same('true', pg_install_campaign_job_value('', 'true'), 'asked for');
	pg_assert_same('false', pg_install_campaign_job_value('', 'false'), 'refused');
}

function test_install_campaign_job_reaches_the_configuration_and_the_general_job()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("pg_install_campaign_job_value(\$install_new_site_language, \$liveform->get_field_value(\$field))", $source, 'the installer asks it');

	pg_assert_contains('use ($liveform, $install_new_site_language)', $source, 'and hands it the language');

	$content = pg_config_install_content(function ($field) {
		return ($field === 'email_campaign_job') ? pg_install_campaign_job_value('en', null) : '';
	}, 'key');
	pg_assert_contains("define('EMAIL_CAMPAIGN_JOB', true);", $content, 'config.php of a new site');

	pg_assert_true(in_array('email_campaign_job', pg_search_audits_dispatchable(), true), 'the general job may run it');
	pg_assert_contains('email_campaign_job', pg_search_audits_new_site_list('', pg_search_audits_dispatchable()), 'the general job of a new site runs it');
}
