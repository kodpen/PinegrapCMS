<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › General, Communication and E-mail: a Hostname pasted with
 * a path, a Support E-mail Address typed with blanks, Send a test and the
 * Sending domain with no address, and the visitor image limit of Chat on
 * the site refused instead of clamped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

function settings_general_email_hunt_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// A Hostname copied from the browser's address bar keeps only the host and
// its port: a trailing slash or a path in the column doubles the slash of
// every link built from HOSTNAME_SETTING.
function test_settings_general_hostname_posted()
{
	pg_assert_same('example.com', pg_general_hostname_posted('https://example.com/'), 'a scheme and a trailing slash');
	pg_assert_same('example.com', pg_general_hostname_posted('  HTTP://example.com/shop/?a=1#top '), 'a path, a query and a fragment');
	pg_assert_same('127.0.0.1:8000', pg_general_hostname_posted('127.0.0.1:8000/pinegrap/'), 'the port stays');
	pg_assert_same('www.örnek.com.tr', pg_general_hostname_posted('www.örnek.com.tr'), 'a plain name as it is');
	pg_assert_same('example.com', pg_general_hostname_posted('example.com?x'), 'a query alone');
	pg_assert_same('', pg_general_hostname_posted(''), 'blank stays blank');
	pg_assert_same('', pg_general_hostname_posted(null), 'a missing field is blank');

	$save = settings_general_email_hunt_test_source('includes/settings/general.save.php');
	pg_assert_true(strpos($save, "pg_general_hostname_posted(post_value('hostname'))") !== false, 'the save writes the cleaned Hostname');
}

// The Support E-mail Address is checked trimmed; the save writes it trimmed,
// or a pasted blank is stored and every From header carries it.
function test_settings_general_email_address_saved_trimmed()
{
	$save = settings_general_email_hunt_test_source('includes/settings/general.save.php');

	pg_assert_true(strpos($save, "email_address = '\" . escape(trim((string) post_value('email_address'))) . \"'") !== false, 'the address is written trimmed');
	pg_assert_true(strpos($save, "email_address = '\" . escape(post_value('email_address')) . \"'") === false, 'never as typed');
}

// With no Support E-mail Address the Send a test card said "The test goes
// to ." and its button tried to send to nobody: the card names General,
// where the address is set, and the test is refused with the same reason.
function test_settings_mail_test_without_an_address()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php');

	$none = pg_mail_test_recipient('  ');
	pg_assert_same(false, $none['ready'], 'a blank address cannot take a test');
	pg_assert_contains('Support E-mail Address', $none['line'], 'the card names the field to fill');
	pg_assert_true(strpos($none['line'], '{var:1}') === false, 'no placeholder left');

	$set = pg_mail_test_recipient(' admin@example.test ');
	pg_assert_same(true, $set['ready']);
	pg_assert_contains('admin@example.test.', $set['line'], 'the address it goes to');

	$pane = settings_general_email_hunt_test_source('includes/settings/mail_sending.php');
	pg_assert_contains('pg_mail_test_recipient(EMAIL_ADDRESS)', $pane, 'the card reads the line');
	pg_assert_contains('#settings/general/pgset-organization', $none['html'], 'and leads to the field');

	$send = settings_general_email_hunt_test_source('includes/fn/mail_settings.php');
	pg_assert_contains("pg_mail_test_recipient(EMAIL_ADDRESS)['ready']", $send, 'the test is refused before email() runs');
}

// With no sending domain the Sending domain card's first line read
// "The DNS records of - that tell mailbox providers ...".
function test_settings_mail_domain_card_intro_without_a_domain()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');

	$line = pg_mail_dns_line('unknown', 'no_domain');
	$health = array(
		'domain' => '', 'selector' => 'pinegrap', 'transport' => 'smtp',
		'spf' => $line, 'dkim' => $line, 'dmarc' => $line,
		'rates' => pg_mail_reputation_rates(0, 0, 0),
	);
	$card = pg_mail_domain_health_card($health, false);

	pg_assert_true(strpos($card, 'The DNS records of - ') === false, 'no dash for a domain');
	pg_assert_contains('The DNS records of the sending domain', $card, 'the line names no domain');

	$health['domain'] = 'example.com';
	pg_assert_contains('The DNS records of example.com that tell', pg_mail_domain_health_card($health, false), 'a domain is named');
}

// Chat on the site's "Images per conversation" was clamped to 1-20: an
// emptied box saved 1 and 50 saved 20 while the pane said saved. It is
// refused as the other whole-number boxes of Site Settings are.
function test_settings_chat_image_limit_refused_not_clamped()
{
	$save = settings_general_email_hunt_test_source('includes/settings/contact.save.php');

	pg_assert_contains("pg_whole_number_in_range(post_value('chat_visitor_image_limit'), 1, 20)", $save, 'the box is read as a whole number in range');
	pg_assert_contains("\$liveform->mark_error('chat_visitor_image_limit'", $save, 'a figure outside it marks the box');
	pg_assert_true(strpos($save, "max(1, min(20, (int) post_value('chat_visitor_image_limit')))") === false, 'no silent clamp');
	pg_assert_true(strpos($save, "mark_error('chat_visitor_image_limit'") < strpos($save, 'check_form_errors()'), 'refused before anything is written');

	pg_assert_same(null, pg_whole_number_in_range('', 1, 20), 'blank');
	pg_assert_same(null, pg_whole_number_in_range('50', 1, 20), 'too many');
	pg_assert_same(5, pg_whole_number_in_range('5', 1, 20));
}
