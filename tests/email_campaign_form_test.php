<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail campaign form parts shared by the create and the edit
 * screens (includes/forms/email_campaign_form.php): editable and read-only
 * output, the schedule card gate, and that both screens use the helpers
 * while keeping their own queries.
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

function test_email_campaign_form_editable_fields()
{
	$html = pg_email_campaign_subject_row('Sale & "News"');
	pg_assert_contains('<input value="Sale &amp; &quot;News&quot;" type="text" name="subject"', $html, 'subject input escaped');

	$html = pg_email_campaign_from_card(array(
		'from_name' => 'Shop <A>',
		'from_email_address' => 'a@example.com',
		'reply_email_address' => 'b@example.com',
	));
	pg_assert_contains(lang('Sender'), $html, 'from card title');
	pg_assert_contains('value="Shop &lt;A&gt;" type="text" class="pg-input" id="from_name" name="from_name"', $html, 'from name input');
	pg_assert_contains('value="a@example.com" type="text" class="pg-input" id="from_email_address" name="from_email_address"', $html, 'from address input');
	pg_assert_contains('id="reply_email_address" name="reply_email_address"', $html, 'reply-to input');

	$html = pg_email_campaign_purpose_card('commercial');
	pg_assert_contains('value="commercial" checked="checked"', $html, 'commercial checked');
	pg_assert_false(strpos($html, 'value="transactional" checked') !== false, 'transactional not checked');

	$html = pg_email_campaign_purpose_card('transactional');
	pg_assert_contains('value="transactional" checked="checked"', $html, 'transactional checked');
}

function test_email_campaign_form_readonly_prints_text()
{
	$html = pg_email_campaign_subject_row('Sale & more', true);
	pg_assert_contains('<p>Sale &amp; more</p>', $html, 'subject as text');
	pg_assert_false(strpos($html, '<input') !== false, 'no subject input');

	$html = pg_email_campaign_from_card(array('from_name' => 'Shop', 'from_email_address' => 'a@example.com', 'reply_email_address' => 'b@example.com'), true);
	pg_assert_contains('<p>Shop</p>', $html, 'from name as text');
	pg_assert_contains('<p>a@example.com</p>', $html, 'from address as text');
	pg_assert_contains('<p>b@example.com</p>', $html, 'reply-to as text');
	pg_assert_false(strpos($html, '<input') !== false, 'no sender inputs');

	$html = pg_email_campaign_purpose_card('commercial', true);
	pg_assert_contains('<p>' . h(lang('Offers and news')) . ' <span class="pg-text-meta">(' . h(lang('Commercial')) . ')</span></p>', $html, 'purpose as text, in plain words with the law\'s word');
	pg_assert_false(strpos($html, 'type="radio"') !== false, 'no purpose radios');

	$html = pg_email_campaign_schedule_card('', true, true);
	pg_assert_contains('<p>' . lang('Immediately') . '</p>', $html, 'blank start time reads Immediately');
	pg_assert_false(strpos($html, 'data-pg-datetime') !== false, 'no date field');

	$html = pg_email_campaign_format_row(lang('HTML'), true);
	pg_assert_contains('<p>' . lang('HTML') . '</p>', $html, 'fixed format as text');
}

function test_email_campaign_form_schedule_card_gate()
{
	pg_assert_same('', pg_email_campaign_schedule_card('', false, false), 'no card without the campaign job');
	pg_assert_same('', pg_email_campaign_schedule_card('', true, false), 'no read-only card without the campaign job');

	$html = pg_email_campaign_schedule_card('0000-00-00 00:00:00', false, true);
	pg_assert_contains(lang('When to send'), $html, 'card title');
	pg_assert_contains('<input value="" type="text" maxlength="19" class="pg-input" id="start_time" name="start_time" data-pg-datetime aria-describedby="start_time_help" />', $html, 'zero start time is blank');
	pg_assert_contains('datetimepicker_options', $html, 'picker options printed');

	// The column's default and the API's and flows' "no time" marker.
	$html = pg_email_campaign_schedule_card('1000-01-01 00:00:00', false, true);
	pg_assert_contains('<input value="" type="text" maxlength="19" class="pg-input" id="start_time"', $html, 'the no-time marker is blank');
	pg_assert_contains('<p>' . lang('Immediately') . '</p>', pg_email_campaign_schedule_card('1000-01-01 00:00:00', true, true), 'read-only, the no-time marker reads Immediately');
}

function test_email_campaign_form_used_by_both_screens()
{
	foreach (array('add_email_campaign.php', 'edit_email_campaign.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("require_once(dirname(__FILE__) . '/includes/forms/email_campaign_form.php');", $source, $file . ' loads the shared form');
		foreach (array('pg_campaign_content_card(', 'pg_email_campaign_from_card(', 'pg_email_campaign_schedule_card(', 'pg_email_campaign_purpose_card(') as $call) {
			pg_assert_contains($call, $source, $file . ' calls ' . $call);
		}
		pg_assert_false(strpos($source, 'id="purpose_commercial"') !== false, $file . ' prints no own purpose radios');
		pg_assert_false(strpos($source, "lang('When to send')") !== false, $file . ' prints no own schedule card');
	}

	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_contains(", \$readonly)", $edit, 'edit passes the read-only flag');
}

function test_email_campaign_form_layout_columns()
{
	$html = pg_email_campaign_layout('<p>FORM</p>', '<p>SIDE</p>', '<button>Save</button>');
	pg_assert_contains('<div class="col-12 lg:col-8 2xl:col-9 order-1">', $html, 'form column');
	pg_assert_contains('<div class="col-12 lg:col-4 2xl:col-3 order-2">', $html, 'status column');
	pg_assert_contains('<div class="position-sticky" style="top:3.3rem;">', $html, 'the box inside the status column sticks');
	pg_assert_contains('<div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">', $html, 'sticky save bar');
	pg_assert_true(strpos($html, 'FORM') < strpos($html, 'SIDE'), 'the status column comes after the form column');
	pg_assert_contains('<button>Save</button>', $html, 'buttons in the bar');

	pg_assert_false(strpos(pg_email_campaign_layout('F', 'S', ''), 'buttons navigation') !== false, 'no bar without buttons (completed campaign)');
	pg_assert_false(strpos(pg_email_campaign_layout('F', '', 'B'), 'lg:col-4') !== false, 'no status column without cards');
}

function test_email_campaign_form_side_cards_fit_the_column()
{
	$html = pg_email_campaign_schedule_card('', false, true);
	pg_assert_contains('<div class="col-12 my-3">', $html, 'the start time takes the narrow column');
	pg_assert_false(strpos($html, 'lg:col-4') !== false, 'no wide-screen width in the status column');

	$html = pg_email_campaign_purpose_card('commercial');
	pg_assert_contains('<strong>' . h(lang('Offers and news')) . '</strong>', $html, 'the commercial card is named in plain words');
	pg_assert_contains('<div class="form-text" id="purpose_commercial_help">' . h(lang('Only contacts who agreed to receive e-mail get it.')), $html, 'who gets it, under the card');
	pg_assert_contains('aria-describedby="purpose_commercial_help"', $html, 'the radio is described by its line');
	pg_assert_contains('pg-start pg-start-choice pg-campaign-purpose', $html, 'the choice cards stand one under the other in the narrow column');
}

function test_email_campaign_form_screens_use_the_layout()
{
	foreach (array('add_email_campaign.php', 'edit_email_campaign.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_email_campaign_layout(', $source, $file . ' draws the two columns');
		pg_assert_false(strpos($source, 'nav class="buttons navigation') !== false, $file . ' prints no own save bar');
	}

	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_contains('<label class="form-label pg-field-label" for="status">', $edit, 'the status select has a visible label');
}

// New campaign refuses on its own form (#10086): the refusals are listed
// above the form, escaped, and nothing is drawn without one.
function test_email_campaign_refusals_alert()
{
	pg_assert_same('', pg_email_campaign_refusals_alert(array()), 'no refusal, no alert');

	$html = pg_email_campaign_refusals_alert(array(
		'subject' => 'Enter a subject.',
		'recipients' => 'A <b> & C',
	));
	pg_assert_contains('<div class="alert theme-danger" role="alert">', $html, 'an alert the screen reader announces');
	pg_assert_contains('<li>Enter a subject.</li>', $html, 'each refusal listed');
	pg_assert_contains('<li>A &lt;b&gt; &amp; C</li>', $html, 'escaped');
	pg_assert_false(strpos($html, 'history.go(-1)') !== false, 'no Go back link: the form is still on the screen');
}

function test_email_campaign_create_refuses_on_the_form()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');

	foreach (array(
		'pg_email_campaign_field_errors_html(',
		"output_error(lang('Paste the HTML",
		"output_error(lang('Please select a page",
		"output_error(lang('You are not authorized to send that page",
		"output_error(lang('The address you entered",
		"output_error(lang('Please select at least one recipient.')",
		'javascript:history.go(-1)',
	) as $gone) {
		pg_assert_false(strpos($add, $gone) !== false, 'no bare error page: ' . $gone);
	}

	pg_assert_contains('pg_email_campaign_refusals_alert($errors)', $add, 'the refusals are shown on the form');
	pg_assert_contains("\$errors['recipients'] = pg_email_campaign_no_recipients_text(\$picked, \$got_campaign_id);", $add, 'the recipient check says why nobody was found');
	pg_assert_contains('validate_token_field();', $add, 'the token check stays');
}

// Edit Campaign draws a refused save again with what was posted, as New
// campaign does: the bare error page lost every typed change.
function test_email_campaign_edit_refuses_on_the_form()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_false(strpos($edit, 'output_error(pg_email_campaign_field_errors_html(') !== false, 'no bare error page for a refused field');
	pg_assert_false(strpos($edit, 'output_error(h($test_check[\'error\'])') !== false, 'no bare error page for a refused test address');
	pg_assert_contains('pg_email_campaign_refusals_alert($refusals)', $edit, 'the refusals are shown above the form');
	pg_assert_contains('if (!$_POST || $drawn_again) {', $edit, 'a refused save draws the form');
	pg_assert_contains('$drawn_again = $refusals || ', $edit, 'a refusal is one reason to draw it');
	pg_assert_true(strpos($edit, '$refusals = $field_errors;') < strpos($edit, 'if (!$_POST || $drawn_again) {'), 'the checks run before the form is drawn');

	// What was posted is what the form shows again.
	foreach (array(
		"\$subject = pg_email_campaign_posted_text(\$_POST, 'subject');",
		"\$body = \$_POST['body'];",
		"\$from_name = \$_POST['from_name'];",
		"\$from_email_address = pg_email_campaign_posted_text(\$_POST, 'from_email_address');",
		"\$reply_email_address = pg_email_campaign_posted_text(\$_POST, 'reply_email_address');",
		"\$bcc_email_address = pg_email_campaign_posted_text(\$_POST, 'bcc_email_address');",
		"\$content['html'] = pg_email_campaign_posted_text(\$_POST, 'html_body');",
	) as $kept) {
		pg_assert_contains($kept, $edit, 'kept on a refusal: ' . $kept);
	}

	pg_assert_contains("'addresses' => \$drawn_again ? pg_email_campaign_posted_text(\$_POST, 'test_addresses') : '',", $edit, 'a refused test address is shown again');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');
	$card = pg_campaign_content_card(array('mode' => 'edit', 'kind' => 'text', 'test' => array('own' => 'me@example.test', 'addresses' => 'a@x, "b')));
	pg_assert_contains('id="test_addresses" value="a@x, &quot;b"', $card, 'the test field holds the typed addresses, escaped');

	pg_assert_contains('validate_token_field();', $edit, 'the token check stays');
}

// New campaign stores the campaign paused and opens Edit Campaign (#10085,
// owner poll 116): nothing goes out before the sender sets Ready to Send.
function test_email_campaign_create_stores_it_paused()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');

	pg_assert_contains("'status'              => 'paused',", $add, 'Create stores the campaign paused');
	pg_assert_false(strpos($add, "'status'              => 'ready',") !== false, 'never queued at once');
	pg_assert_contains("new liveform('edit_email_campaign')", $add, 'the notice is shown on Edit Campaign');
	pg_assert_contains("'/edit_email_campaign.php?id=' . (int) \$email_campaign_id", $add, 'Create opens Edit Campaign for it');
	pg_assert_contains('pg_email_campaign_created_text(', $add, 'the notice says how it goes out');
}

// A send time typed on New campaign that is not a date and time was stored
// as the zero date, which the campaign job reads as "as soon as possible":
// the schedule was lost without a word. It is refused on the form now, and
// the typed text is drawn back as it was.
function test_email_campaign_start_time_is_checked()
{
	pg_assert_same(array('value' => '', 'error' => ''), pg_email_campaign_start_time(''), 'blank is as soon as possible');
	pg_assert_same(array('value' => '', 'error' => ''), pg_email_campaign_start_time('   '), 'spaces are blank');
	pg_assert_same(array('value' => '2026-11-13 10:00', 'error' => ''), pg_email_campaign_start_time(' 2026-11-13 10:00 '), 'a date and time is taken, spaces trimmed');

	foreach (array('next friday', '2026-02-31 10:00', '2026-11-13 25:00', '2026-11-13') as $typed) {
		$checked = pg_email_campaign_start_time($typed);
		pg_assert_same('', $checked['value'], 'nothing stored for ' . $typed);
		pg_assert_same(lang('The send time is not a date and time. Pick it with the calendar or leave it blank.'), $checked['error'], 'refused: ' . $typed);
	}

	$html = pg_email_campaign_schedule_card('', false, true, 'next <friday>');
	pg_assert_contains('<input value="next &lt;friday&gt;" type="text"', $html, 'the refused text is drawn back as typed');

	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_contains("\$errors['start_time'] = \$start_time['error'];", $add, 'New campaign refuses a send time that is not one');
	pg_assert_contains("'start_time'          => \$start_time['value'],", $add, 'only a checked send time is stored');
}

// Edit Campaign wrote the posted send time with no check, so a text that is
// not a date and time was stored as the zero date and the campaign job sent
// the campaign at its next run (#14108). It is refused with the other fields
// now, and only the checked value is written.
function test_edit_email_campaign_start_time_is_checked()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_contains("\$start_time_check = pg_email_campaign_start_time(\$_POST['start_time']);", $edit, 'Edit Campaign checks the posted send time');
	pg_assert_contains("\$field_errors['start_time'] = \$start_time_check['error'];", $edit, 'a send time that is not one is refused with the other fields');
	pg_assert_contains("\$sql_start_time = \"start_time = '\" . escape(\$start_time_check['value']) . \"',\";", $edit, 'only the checked send time is written');
	pg_assert_true(strpos($edit, "prepare_form_data_for_input(\$_POST['start_time']") === false, 'the raw posted text is never written');

	$check = strpos($edit, "\$field_errors['start_time']");
	$refuse = strpos($edit, '$refusals = $field_errors;');
	pg_assert_true(($check !== false) && ($refuse !== false) && ($check < $refuse), 'the send time is checked before the refusal');
}

// A plain text campaign whose body was blank was stored and, once ready,
// mailed every recipient an empty message; an empty paste is refused, so is
// an empty plain text body now.
function test_email_campaign_create_refuses_an_empty_plain_text_body()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');

	pg_assert_contains("if ((\$body_kind === 'text') && (trim(\$_POST['body']) === '')) {", $add, 'a blank plain text body is checked');
	pg_assert_contains("\$errors['body'] = lang('Type the e-mail body.');", $add, 'and refused on the form');
}

// A chosen group nobody is in today, or whose people all opted out, read
// "Please select at least one recipient" although one was selected.
function test_email_campaign_create_says_why_nobody_was_found()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php';

	pg_assert_same(lang('Please select at least one recipient.'), pg_email_campaign_no_recipients_text(array('included' => array()), 0), 'nothing chosen');
	pg_assert_same(lang('The contact groups chosen hold no address this campaign may go to.'), pg_email_campaign_no_recipients_text(array('included' => array(55)), 0), 'a group nobody is in');
	pg_assert_same(lang('The contact groups chosen hold no address this campaign may go to.'), pg_email_campaign_no_recipients_text(array('included' => array(55)), 2), 'a group and a campaign');
	pg_assert_same(lang('Nobody who got the campaign chosen can be sent this one.'), pg_email_campaign_no_recipients_text(array('included' => array()), 2), 'a campaign alone');
}
