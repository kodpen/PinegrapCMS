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

require_once(__DIR__ . '/helpers/source_reader.php');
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
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');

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
	pg_assert_contains('get_token_field()', pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php'), 'the token field stays');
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
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_false(strpos($src, 'alert theme-primary') !== false, 'no banner above the groups');
	pg_assert_false(strpos($src, 'alert theme-secondary') !== false, 'no box round the extra address');
	pg_assert_contains('aria-describedby="contact_groups_help"', $src, 'the groups table is described by its help line');
}

/**
 * The field names Edit Campaign posts: its shared parts and its own source.
 *
 * @return array sorted, unique
 */
function campaign_ease_edit_posted_names()
{
	$html = pg_campaign_content_card(array('mode' => 'edit', 'kind' => 'text', 'test' => array('own' => 'a@example.com', 'samples' => 0)))
		. pg_email_campaign_from_card(array())
		. pg_email_campaign_schedule_card('', false, true)
		. pg_email_campaign_purpose_card('commercial')
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	preg_match_all('/\bname="([a-z_]+)/', $html, $match);
	$names = array_values(array_unique($match[1]));
	sort($names);

	return $names;
}

function test_campaign_ease_edit_posted_names_unchanged()
{
	pg_assert_same(array(
		'bcc_email_address',
		'body',
		'body_kind',
		'form',
		'from_email_address',
		'from_name',
		'id',
		'purpose',
		'reply_email_address',
		'send_test',
		'send_to',
		'start_time',
		'status',
		'status_was',
		'subject',
		'submit_save',
		'test_addresses',
	), campaign_ease_edit_posted_names(), 'Edit Campaign posts the same fields, and the status it was drawn with');
}

function test_campaign_ease_groups_table_stacks_on_a_phone()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_contains('<table class="table pg-campaign-groups"', $src, 'the groups table carries its phone class');
	foreach (array('Ignore' => 'ignored', 'Include' => 'included', 'Exclude' => 'excluded') as $label => $value) {
		pg_assert_contains('data-label="' . "' . h(lang('" . $label . "')) . '" . '"><div class="form-field d-inline-grid"><input class="radio" type="radio" name="contact_group_' . "' . \$id . '" . '" value="' . $value . '"', $src, 'the ' . $value . ' cell names its column');
	}

	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_contains('.pg-campaign-groups tbody > tr > td:first-child { grid-column: 1 / -1;', $css, 'on a phone the group name takes the whole width');
}

function test_campaign_ease_tab_goes_from_the_body_kind_to_the_body()
{
	$script = pg_campaign_content_script();
	pg_assert_contains('var firstField = {design: "page_id", html: "html_body", text: "email_body"};', $script, 'each kind names its first field');
	pg_assert_contains('to = event.shiftKey ? subject : body;', $script, 'Tab from the kind goes to the body, Shift+Tab to Subject');
	pg_assert_contains('if ((from === subject) && !event.shiftKey) {', $script, 'Tab from Subject goes to the kind');

	// The ids the script leads to are the card's.
	foreach (array('design' => 'page_id', 'html' => 'html_body', 'text' => 'email_body') as $kind => $id) {
		$card = pg_campaign_content_card(array('mode' => 'add', 'kind' => $kind, 'page_field' => '<input type="text" id="page_id">'));
		pg_assert_contains('id="' . $id . '"', $card, 'the ' . $kind . ' kind draws #' . $id);
		pg_assert_contains('id="subject"', $card, 'the card draws #subject');
	}
}

function test_campaign_ease_send_time_says_it_waits_on_new_campaign()
{
	$wait = lang('Nothing goes out before Status is set to Ready to Send on the next screen.');
	pg_assert_contains($wait, pg_email_campaign_schedule_card('', false, true, null, true), 'New Campaign says the time waits for Ready to Send');
	pg_assert_contains('aria-describedby="start_time_help"', pg_email_campaign_schedule_card('', false, true), 'the help line describes the field');
	pg_assert_false(strpos(pg_email_campaign_schedule_card('', false, true), $wait) !== false, 'Edit Campaign does not say it');
	pg_assert_same('', pg_email_campaign_schedule_card('', false, false, null, true), 'no card while the campaign job is off');

	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_contains("pg_email_campaign_posted_text(\$_POST, 'start_time') : null,\n                        // Create stores the campaign paused.\n                        true\n", $src, 'New Campaign asks for the line');
}

function test_campaign_ease_edit_recipients_take_the_look()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_false(strpos($src, 'Send message to all Subscribers in my selected Contact Groups') !== false, 'the old banner sentence is gone');
	pg_assert_false(strpos($src, 'alert theme-warning') !== false, 'no warning box round the excluded groups');
	pg_assert_false(strpos($src, 'alert theme-secondary') !== false, 'no grey box round an address');
	pg_assert_contains('<div class="alert theme-primary py-3 px-5 small mb-4"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>', $src, 'one alert in the look');
	pg_assert_contains('<label class="form-label pg-field-label" for="bcc_email_address">', $src, 'the BCC field has a visible label');

	$row = pg_email_campaign_value_row('teal', 'bi-people', 'Include & more', 'A, B');
	pg_assert_contains('<span class="pg-value-row-name">Include &amp; more</span>', $row, 'the name is escaped');
	pg_assert_contains('<span class="pg-value-row-line text-break">A, B</span>', $row, 'the value line');
	pg_assert_contains('class="pg-icon-tile pg-tone-teal"', $row, 'the tile tone');
}
