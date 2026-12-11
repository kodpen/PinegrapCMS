<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for New Campaign's layout (add_email_campaign.php with
 * includes/forms/email_campaign_form.php): the set of field names the form
 * posts, the purpose as two choice cards in plain words, the card names.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');

/**
 * The field names New Campaign posts: those its shared parts draw and those
 * the screen writes itself, a contact group's radio as contact_group_<id>.
 *
 * @return array sorted, unique
 */
function campaign_ease_posted_names()
{
	$html = pg_campaign_content_card(array('mode' => 'add', 'kind' => 'design', 'page_field' => '<input type="hidden" name="page_id" value="" />'))
		. pg_email_campaign_from_card(array())
		. pg_email_campaign_schedule_card('', false, true)
		. pg_email_campaign_purpose_card('commercial')
		. file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');

	preg_match_all('/\bname="([a-z_]+)/', $html, $match);
	$names = array_values(array_unique($match[1]));
	sort($names);

	return $names;
}

function test_campaign_ease_posted_names_unchanged()
{
	pg_assert_same(array(
		'body',
		'body_kind',
		'contact_group_',
		'entered_email_address',
		'form',
		'from_email_address',
		'from_name',
		'html_body',
		'page_id',
		'purpose',
		'reply_email_address',
		'start_time',
		'subject',
		'submit_create',
	), campaign_ease_posted_names(), 'New Campaign posts the same fields');
	pg_assert_contains('get_token_field()', file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php'), 'the token field stays');
}

function test_campaign_ease_purpose_in_plain_words()
{
	$choices = pg_email_campaign_purpose_choices();
	pg_assert_same(array('commercial', 'transactional'), array_keys($choices), 'the two stored purposes, in order');

	$html = pg_email_campaign_purpose_card('transactional');
	pg_assert_contains(lang('What kind of message is it?'), $html, 'the card asks in plain words');
	pg_assert_false(strpos($html, lang('as defined by the CAN-SPAM Act')) !== false, 'no law name in the title');
	pg_assert_contains('id="purpose_transactional" value="transactional" checked="checked"', $html, 'the stored purpose is chosen');
	pg_assert_false(strpos($html, 'value="commercial" checked') !== false, 'one choice only');
	pg_assert_contains('<span class="d-block pg-start-note">' . h(lang('Transactional')) . '</span>', $html, 'the law\'s word stays as the card\'s note');
	pg_assert_contains('value="transactional" checked="checked"', pg_email_campaign_purpose_card('other'), 'anything but commercial still checks transactional');
}

function test_campaign_ease_recipients_without_banners()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_false(strpos($src, 'alert theme-primary') !== false, 'no banner above the groups');
	pg_assert_false(strpos($src, 'alert theme-secondary') !== false, 'no box round the extra address');
	pg_assert_contains('aria-describedby="contact_groups_help"', $src, 'the groups table is described by its help line');
}
