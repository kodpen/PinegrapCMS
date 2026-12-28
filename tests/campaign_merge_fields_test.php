<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail-merge fields of campaigns
 * (includes/fn/campaign_merge_fields.php): the one list of what each kind
 * fills, and the warning about the fields a campaign sends as written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php';

function campaign_merge_fields_test_email($body, $subject = '', $format = 'plain_text')
{
	return pg_campaign_unfilled_fields('email', array('type' => 'manual', 'action' => '', 'subject' => $subject, 'body' => $body, 'format' => $format));
}

// field, place, reads, suggestion, as one line each.
function campaign_merge_fields_test_lines($found)
{
	return array_map(function ($entry) {
		return implode(' | ', array($entry['field'], $entry['place'], $entry['reads'], $entry['suggestion']));
	}, $found);
}

function test_campaign_merge_fields_list_is_what_the_send_fills()
{
	pg_assert_same(array('name', 'first_name', 'last_name'), pg_campaign_merge_field_names('email'));
	pg_assert_same(array(), pg_campaign_merge_field_names('sms'));

	foreach (array('manual' => array(''), 'automatic' => array('order_abandoned', 'order_completed', 'workspace_flow')) as $type => $actions) {
		foreach ($actions as $action) {
			$fields = pg_campaign_merge_fields(array('type' => $type, 'action' => $action, 'created_timestamp' => 86400, 'order_reference_code' => 'AB12'), array('first_name' => 'Ada'));
			pg_assert_same(pg_campaign_merge_field_names('email', $type, $action), array_column($fields, 'name'), $type . ' ' . $action);
		}
	}

	$cart = array_column(pg_campaign_merge_fields(array('type' => 'automatic', 'action' => 'order_abandoned', 'created_timestamp' => 86400, 'order_reference_code' => 'AB12'), array('first_name' => 'Ada')), 'data', 'name');
	pg_assert_same(array('Ada', 'Ada', '', 'AB12'), array($cart['name'], $cart['first_name'], $cart['last_name'], $cart['order_reference_code']));

	foreach (array('email_campaign_job.php', 'send_email_campaign.php', 'view_email_campaign.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_campaign_merge_fields(', $source, $file . ' fills from the list');
		pg_assert_false(strpos($source, "'name' => 'first_name'"), $file . ' keeps no list of its own');
	}

	// The queue takes an SMS campaign's text as it is stored.
	$sent = array();
	pg_sms_campaign_queue(array('id' => 1, 'body' => 'Hi ^^first_name^^'), array('905321234567' => 7), 1000, function ($number, $body) use (&$sent) {
		$sent[] = $body;

		return array('ok' => true);
	});
	pg_assert_same(array('Hi ^^first_name^^'), $sent);
}

function test_campaign_merge_fields_present_list_covers_every_kind()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_present_text.php';

	foreach (array('calendar_event_reserved', 'order_abandoned', 'order_completed') as $action) {
		pg_assert_same(array(), array_diff(pg_campaign_merge_field_names('email', 'automatic', $action), pg_campaign_present_send_fields()), $action);
	}
}

function test_campaign_unfilled_known_fields_say_nothing()
{
	pg_assert_same(array(), campaign_merge_fields_test_email("[[Hello ^^first_name^^,||Hello,]]\n^^name^^ ^^last_name^^ https://x.test/?n=^^first_name^^", 'For ^^name^^'));
	pg_assert_same(array(), campaign_merge_fields_test_email('^^first_name^^ve^^last_name^^'), 'words between two fields');
	pg_assert_same(array(), campaign_merge_fields_test_email('No field at all'));
	pg_assert_same(array(), campaign_merge_fields_test_email('Great ^^ see you all ^^ and ^^^^'), 'smiles are no fields');
	pg_assert_same(array(), campaign_merge_fields_test_email('<style>/* ^^x^^ */</style><!-- ^^y^^ --><p>^^first_name^^</p>', '', 'html'), 'nobody reads a comment');
}

function test_campaign_unfilled_names_each_field_and_its_place()
{
	pg_assert_same(array(
		'frist_name | subject | ^^frist_name^^ | first_name',
		'key_code | text | ^^key_code^^ | ',
		'review_url | link | https://x.test/r?u=^^review_url^^ | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email("Your code: ^^key_code^^\nRate: https://x.test/r?u=^^review_url^^ thanks", '^^frist_name^^, hello')));

	pg_assert_same(array(
		'due | text | ^^due^^%%d F%% | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('Until ^^due^^%%d F%%')), 'a date format is read with it');

	pg_assert_same(array(
		'review_url | link | ^^review_url^^ | ',
		'photo | picture | https://x.test/^^photo^^.jpg | ',
		'key_code | text | ^^key_code^^ | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('<p><a class="b" href="^^review_url^^">Rate</a><img src=\'https://x.test/^^photo^^.jpg\' alt="^^key_code^^"> ^^key_code^^</p>', '', 'html')), 'once for a place and what is read');
}

function test_campaign_unfilled_part_in_brackets_stays_whole()
{
	pg_assert_same(array(
		'key_code | text | [[Code ^^key_code^^ for …||No code]] | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('[[Code ^^key_code^^ for ^^first_name^^||No code]]')));

	pg_assert_same(array(
		'key_code | text | ^^key_code^^ | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('[[^^first_name^^, your code: ^^key_code^^||Hello]]')), 'the brackets go when their own field is filled');

	pg_assert_same(array(
		'review_url | link | ^^review_url^^ | ',
		'review_url | text | [[Rate it||]] | ',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('<p>[[<a href="^^review_url^^">Rate <b>it</b></a>||]]</p>', '', 'html')));
}

// What the finder says is what the send leaves.
function test_campaign_unfilled_agrees_with_the_send()
{
	$fields = pg_campaign_merge_fields(array('type' => 'manual'), array('first_name' => 'Ada', 'last_name' => 'Byron'));

	foreach (array('^^first_name^^', '^^First_Name^^', '^^ first_name ^^', '[[Hi ^^first_name^^||Hi]]', '[[Hi ^^x^^||Hi]]', 'Hi ^^ dear ^^first_name^^', '^^first_name^^last_name^^', '^^first_name^^ve^^last_name^^', '^^x^^ ^^name^^') as $text) {
		$sent = replace_variables(array('content' => $text, 'fields' => $fields, 'format' => 'plain_text'));
		pg_assert_same(strpos($sent, '^^') !== false, campaign_merge_fields_test_email($text) !== array(), $text . ' goes out as ' . $sent);
	}
}

function test_campaign_unfilled_right_field_written_wrongly()
{
	pg_assert_same(array(
		'first_name | text | ^^first_name^^ | first_name',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('Hi ^^ my dear ^^first_name^^')), 'a ^^ before it takes its own');
	pg_assert_same(array(
		'last_name | text | last_name^^ | last_name',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('^^first_name^^last_name^^')));
	pg_assert_same(array(
		'first_name | text | ^^first_name^^ | first_name',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('<p>^^first<b>_name</b>^^</p>', '', 'html')), 'formatting inside it');
	pg_assert_same(array(
		'first_name | link | https://x.test/?n=%5E%5Efirst_name%5E%5E | first_name',
	), campaign_merge_fields_test_lines(campaign_merge_fields_test_email('<a href="https://x.test/?n=%5E%5Efirst_name%5E%5E">x</a>', '', 'html')), 'stored encoded');
}

function test_campaign_unfilled_near_misses()
{
	$known = pg_campaign_merge_field_names('email');

	foreach (array('frist_name' => 'first_name', 'FirstName' => 'first_name', 'first name' => 'first_name', 'fırst_name' => 'first_name', 'lastname' => 'last_name', 'last_nmae' => 'last_name', 'Name' => 'name', 'nmae' => 'name', 'names' => 'name',
		'key_code' => '', 'game' => '', 'note' => '', 'user_name' => '', 'company' => '', '' => '') as $typed => $meant) {
		pg_assert_same($meant, pg_campaign_field_meant($typed, $known), (string) $typed);
	}

	pg_assert_same('', pg_campaign_field_meant('frist_name', array()), 'an SMS campaign knows none');
}

// An automatic campaign is judged by its own list.
function test_campaign_unfilled_by_kind()
{
	$body = '^^action_date_and_time^^ ^^order_reference_code^^';
	pg_assert_same(array(), pg_campaign_unfilled_fields('email', array('type' => 'automatic', 'action' => 'order_abandoned', 'body' => $body)));
	pg_assert_same(array('order_reference_code'), array_column(pg_campaign_unfilled_fields('email', array('type' => 'automatic', 'action' => 'order_completed', 'body' => $body)), 'field'));
	pg_assert_same(array('action_date_and_time', 'order_reference_code'), array_column(campaign_merge_fields_test_email($body), 'field'));
	pg_assert_same(array(
		'first_name | text | [[Hi ^^first_name^^||Hi]] | ',
	), campaign_merge_fields_test_lines(pg_campaign_unfilled_fields('sms', array('body' => '[[Hi ^^first_name^^||Hi]]'))), 'an SMS campaign fills none');
}

function test_campaign_unfilled_alert()
{
	pg_assert_same('', pg_campaign_unfilled_alert(array(), 'Help'));

	$found = campaign_merge_fields_test_email('^^<script>^^ ^^frist_name^^');
	$html = pg_campaign_unfilled_alert($found, pg_campaign_fields_help('email'));
	pg_assert_contains('^^&lt;script&gt;^^', $html, 'escaped');
	pg_assert_contains('^^first_name^^?', $html, 'the field meant');
	pg_assert_contains('theme-warning', $html);
	pg_assert_contains('^^name^^, ^^first_name^^, ^^last_name^^', pg_campaign_fields_help('email'), 'the help names the list');
	pg_assert_contains('^^order_reference_code^^', pg_campaign_fields_help('email', 'automatic', 'order_abandoned'));
}

// A send waits once for the fields the screen has not shown yet.
function test_campaign_unfilled_shown_once()
{
	$one = campaign_merge_fields_test_email('^^key_code^^');
	$two = campaign_merge_fields_test_email('^^key_code^^ ^^due^^');

	pg_assert_false(pg_campaign_unfilled_unread(array(), ''), 'nothing to read');
	pg_assert_true(pg_campaign_unfilled_unread($one, ''));
	pg_assert_true(pg_campaign_unfilled_unread($one, array('x')), 'a list is no mark');
	pg_assert_false(pg_campaign_unfilled_unread($one, pg_campaign_unfilled_marks($one)));
	pg_assert_true(pg_campaign_unfilled_unread($two, pg_campaign_unfilled_marks($one)), 'a new one');
	pg_assert_false(pg_campaign_unfilled_unread($one, pg_campaign_unfilled_marks($two)), 'one put right');
}

function test_campaign_unfilled_is_said_on_every_road()
{
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_contains('pg_campaign_unfilled_unread(', $edit);
	pg_assert_contains('pg_campaign_unfilled_alert(', $edit);

	// The window sends its first batch while it is drawn: it asks before it
	// claims anybody.
	$window = pg_test_read_source(PG_FUNCTIONS_DIR . '/send_email_campaign.php');
	pg_assert_true(strpos($window, 'pg_campaign_unfilled_unread(') < strpos($window, 'pg_email_campaign_stale_claim_query('), 'asked before the first batch');
	pg_assert_true(strpos($window, 'pg_campaign_unfilled_unread(') > strpos($window, 'pg_email_campaign_sender_refusal('), 'told only to who may send it');

	$sms = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_sms_campaign.php');
	pg_assert_true(strpos($sms, 'pg_campaign_unfilled_unread(') < strpos($sms, '$saved = pg_sms_campaign_save('), 'asked before it is stored');
	pg_assert_contains("pg_campaign_fields_help('sms')", $sms);

	require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php';
	$card = pg_campaign_content_card(array('mode' => 'add', 'fields_help' => pg_campaign_fields_help('email')));
	pg_assert_contains('^^first_name^^', $card, 'the help stands by the text');
}

// "Send now" on a held campaign releases it with one press, so it asks the
// same question: were these fields shown?
function test_campaign_unfilled_held_send_now_asks_too()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php';

	foreach (array('edit_email_campaign.php' => 'pg_email_campaign_held_answer($id', 'edit_sms_campaign.php' => 'pg_sms_campaign_held_answer($id') as $file => $release) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$asked = strpos($source, "(\$held_answer === 'send') && pg_campaign_unfilled_unread(");
		pg_assert_true(($asked !== false) && ($asked < strpos($source, $release)), $file . ': asked before it is released');
	}

	$found = campaign_merge_fields_test_email('^^key_code^^');
	$card = pg_campaign_held_card('edit_email_campaign.php', 7, array('late' => 100000, 'sent' => 0, 'waiting' => 3), true, 'email', pg_campaign_unfilled_field($found));
	pg_assert_contains('name="unfilled_shown" value="' . pg_campaign_unfilled_marks($found) . '"', $card, 'the answer says what was shown');
}

function test_campaign_unfilled_in_the_api()
{
	require_once PG_FUNCTIONS_DIR . '/includes/api/resources/campaigns.php';
	$shape = array_keys(api_campaign_unfilled_field_schema());

	pg_assert_same(array('field', 'place', 'reads', 'suggestion'), $shape);
	pg_assert_same(array(array('field' => 'key_code', 'place' => 'text', 'reads' => '^^key_code^^', 'suggestion' => null)),
		api_campaign_unfilled_present(campaign_merge_fields_test_email('^^key_code^^')));
	pg_assert_same('CampaignUnfilledField[]', api_campaign_schema()['unfilled_fields']);
	pg_assert_same('CampaignUnfilledField[]', api_sms_campaign_schema()['unfilled_fields']);

	foreach (array('api_campaigns_create', 'api_campaigns_schedule', 'api_campaigns_update', 'api_campaigns_sms_create', 'api_campaigns_sms_update', 'api_campaigns_sms_schedule') as $handler) {
		pg_assert_contains("'unfilled_fields'", pg_test_function_source($handler), $handler . ' names them in its dry run');
	}
}
