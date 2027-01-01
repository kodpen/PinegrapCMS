<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Send a test to me" (includes/fn/campaign_test_send.php): the
 * addresses a test goes to, its subject, the sample photos pointed out, and
 * the panel on the campaign's content card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A person with the campaigns right alone opens no settings: the line says who
// checks the mail server instead of sending them there.
function test_campaign_test_failed_names_who_checks_the_mail_server()
{
	pg_assert_contains('Site Settings', pg_campaign_test_failed_text(array('a@example.com'), array('role' => 2)));

	$text = pg_campaign_test_failed_text(array('a@example.com', 'b@example.com'), array('role' => 3));
	pg_assert_contains('(a@example.com, b@example.com)', $text, 'the addresses');
	pg_assert_contains('A manager can check', $text);
	pg_assert_false(strpos($text, 'Site Settings'));
	pg_assert_contains('pg_campaign_test_failed_text($test_result[\'failed\'], $user)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php'));
}

function test_campaign_test_addresses()
{
	$out = pg_campaign_test_addresses("a@example.com, b@example.com;\nme@example.com A@EXAMPLE.COM", 'me@example.com');
	pg_assert_same(array('me@example.com', 'a@example.com', 'b@example.com'), $out['addresses'], 'one\'s own first, each once');
	pg_assert_same('', $out['error'], 'may be sent');

	pg_assert_same(array('me@example.com'), pg_campaign_test_addresses('', 'me@example.com')['addresses'], 'to oneself only');
	pg_assert_same(6, count(pg_campaign_test_addresses('1@x.com 2@x.com 3@x.com 4@x.com 5@x.com', 'me@example.com')['addresses']), 'oneself and five more');

	$six = pg_campaign_test_addresses('1@x.com 2@x.com 3@x.com 4@x.com 5@x.com 6@x.com', 'me@example.com');
	pg_assert_same(array(), $six['addresses'], 'six more: none');
	pg_assert_contains('5', $six['error'], 'the limit named');

	$bad = pg_campaign_test_addresses('a@example.com, nope', 'me@example.com');
	pg_assert_same(array(), $bad['addresses'], 'a wrong address stops it');
	pg_assert_contains('nope', $bad['error'], 'the wrong address named');

	pg_assert_same(array('a@example.com'), pg_campaign_test_addresses('a@example.com', '')['addresses'], 'no own address: the typed ones');
	pg_assert_true(pg_campaign_test_addresses('', '')['error'] !== '', 'nowhere to send');
	pg_assert_same(5, pg_campaign_test_max_addresses(), 'five more addresses');
	pg_assert_same(10, pg_campaign_test_hourly_limit(), 'ten tests an hour per user');
}

function test_campaign_test_subject_and_sample_photos()
{
	pg_assert_same(lang(array('string' => '[Test] {var:1}', 'vars' => array('Spring sale'))), pg_campaign_test_subject('Spring sale'), 'the subject marked');
	pg_assert_contains('Spring sale', pg_campaign_test_subject('Spring sale'), 'the subject kept');

	$html = '<img src="https://picsum.photos/seed/a/600/300" alt=""><img alt="" src=\'https://placehold.co/320x96\'>'
		. '<img src="https://shop.example/a.jpg"><a href="https://picsum.photos/">x</a>';
	pg_assert_same(2, pg_campaign_test_sample_photos($html), 'the stand-in pictures only, not a link');
	pg_assert_same(0, pg_campaign_test_sample_photos('<img src="https://cdn.example/picsum.photos.jpg">'), 'a name that only looks like one');
}

function test_campaign_test_panel_on_the_card()
{
	$card = pg_campaign_content_card(array('mode' => 'edit', 'kind' => 'design', 'test' => array('own' => 'me@example.com', 'samples' => 2)));
	pg_assert_contains('name="send_test"', $card, 'the button posts the form');
	pg_assert_contains('name="test_addresses"', $card, 'the other addresses');
	pg_assert_contains('me@example.com', $card, 'one\'s own address shown');
	pg_assert_contains(h(lang('Send a test')), $card, 'its words');
	pg_assert_contains(h(lang('Test e-mail')), $card, 'its label');
	pg_assert_true(strpos($card, 'pg-campaign-samples') < strpos($card, 'pg-campaign-test'), 'the warning with the design, above the test');
	pg_assert_contains('pg-campaign-samples', $card, 'the sample photo warning');

	$clean = pg_campaign_content_card(array('mode' => 'edit', 'kind' => 'html', 'test' => array('own' => 'me@example.com', 'samples' => 0)));
	pg_assert_false(strpos($clean, 'pg-campaign-samples') !== false, 'no warning without sample photos');
	pg_assert_contains('name="send_test"', $clean, 'pasted HTML is tested too');

	pg_assert_false(strpos(pg_campaign_content_card(array('mode' => 'add')), 'send_test') !== false, 'nothing stored yet on create: no test');
	pg_assert_false(strpos(pg_campaign_content_card(array('mode' => 'read', 'test' => array('own' => 'a@b.co', 'samples' => 0))), 'send_test') !== false, 'a sent campaign: no test');
}

function test_campaign_test_plain_text_footer()
{
	$campaign = array('subject' => 'Hi', 'body' => 'Hello ^^first_name^^', 'format' => 'plain_text', 'purpose' => 'commercial');
	$fields = pg_mail_merge_contact_fields(array('first_name' => 'Ann'));
	$body = pg_campaign_test_body($campaign, $fields, 'me@example.com', 'https://site.example');
	pg_assert_contains('Hello Ann', $body, 'merge fields filled');
	pg_assert_contains(lang('Update email preferences or unsubscribe') . ':', $body, 'a commercial plain text test ends as the campaign does');
	pg_assert_contains('https://site.example/email_preferences.php?' . pg_email_preferences_query('me@example.com'), $body, 'the preferences link of the address it goes to');
	pg_assert_contains(pg_email_preferences_query('me@example.com', 7), pg_campaign_test_body($campaign, $fields, 'me@example.com', 'https://site.example', 7), 'signed for its contact');

	$campaign['purpose'] = 'transactional';
	pg_assert_false(strpos(pg_campaign_test_body($campaign, $fields, 'me@example.com', 'https://site.example'), 'email_preferences.php') !== false, 'no footer on a transactional one');

	$html = array('subject' => 'Hi', 'body' => '<p>^^first_name^^</p><a href="x?r=<reference_code></reference_code>&id=<email_address_id></email_address_id>">v</a>', 'format' => 'html', 'purpose' => 'commercial');
	$out = pg_campaign_test_body($html, pg_mail_merge_contact_fields(array('first_name' => '<b>')), 'me@example.com');
	pg_assert_contains('&lt;b&gt;', $out, 'a name escaped in HTML');
	pg_assert_false(strpos($out, '<reference_code>') !== false || strpos($out, '<email_address_id>') !== false, 'no reference code, no address id');
}

function test_campaign_test_merge_fields_as_sent()
{
	$contact = array('first_name' => 'Ann', 'last_name' => 'Lee', 'nickname' => '', 'salutation' => 'Dr.', 'suffix' => 'PhD');
	$merge = pg_campaign_test_merge($contact);
	pg_assert_same(pg_mail_merge_contact_fields($contact), $merge['fields'], 'the fields the campaign send fills');
	pg_assert_same('Dr. Ann Lee, PhD', $merge['name'], 'the name with salutation and suffix');

	$nick = pg_campaign_test_merge(array('first_name' => '', 'last_name' => '', 'nickname' => 'Annie', 'salutation' => '', 'suffix' => ''));
	pg_assert_same('Annie', $nick['name'], 'the nickname');
	pg_assert_same(pg_mail_merge_contact_fields(array('nickname' => 'Annie')), $nick['fields'], 'no sample names beside one\'s own nickname');

	$none = pg_campaign_test_merge(null);
	pg_assert_same(lang('Jane') . ' ' . lang('Doe'), $none['name'], 'no contact: the sample name');
	pg_assert_same(lang('Jane'), $none['fields'][1]['data'], 'the sample first name');
}

function test_campaign_test_subject_marked_once()
{
	$marked = pg_campaign_test_subject('Spring sale');
	pg_assert_same($marked, pg_campaign_test_subject($marked), 'a subject already marked is not marked again');
	pg_assert_same($marked, pg_campaign_test_subject('  ' . $marked), 'nor with a space before it');
}

// Return in a text field presses the form's first submit button, and the
// content card ("Take the design again", "Send a test") comes before Save:
// the edit form starts with a hidden, nameless submit button that only
// saves, and Return in "Test e-mail" presses "Send a test".
function test_campaign_test_return_key_buttons()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	$from = strpos($source, '<form name="form" action="edit_email_campaign.php?id=');
	pg_assert_true($from !== false, 'the edit form found');
	$card = strpos($source, 'pg_campaign_content_card($content)', $from);
	pg_assert_true(preg_match('/<button\b[^>]*type="submit"[^>]*>/', $source, $match, PREG_OFFSET_CAPTURE, $from) === 1, 'the edit form has a submit button');
	pg_assert_true($match[0][1] < $card, 'the first submit button stands before the content card');
	pg_assert_false(strpos($match[0][0], 'name=') !== false, 'the first submit button has no name, so Return neither sends a test nor takes the design again');
	pg_assert_contains('visually-hidden', $match[0][0], 'the first submit button is hidden');

	$test = pg_campaign_content_card(array('mode' => 'edit', 'kind' => 'design', 'test' => array('own' => 'me@example.com', 'samples' => 0)));
	pg_assert_contains('<script>', $test, 'the test part brings its Return script');
	pg_assert_contains('test_addresses', substr($test, strpos($test, '<script>')), 'Return in Test e-mail is read');
	pg_assert_contains('button[name=\\"send_test\\"]', $test, 'and presses Send a test');
}
