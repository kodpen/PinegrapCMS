<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the campaign a visit names: a tracking code that arrives in an
 * open visit is written on it, a medium beside a code counts without a
 * source, and the links an e-mail gets its code on also say utm_medium=email,
 * which goes again with the code. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

function test_visitor_last_campaign_medium_beside_a_code_counts()
{
	$email = array('utm_source' => '', 'utm_medium' => 'email', 'utm_campaign' => '', 'utm_term' => '', 'utm_content' => '');

	pg_assert_same($email, pg_visitor_code_tags(array('t' => 'mail-1', 'utm_medium' => ' email '), array(), ''), 'the e-mail link');
	pg_assert_same($email, pg_visitor_code_tags(array('t' => 'mail-1', 'utm_medium' => 'email'), array('utm_source' => 'google', 'utm_medium' => 'cpc'), 'poster'), 'the last campaign replaces the tags before');
	pg_assert_same('spring', pg_visitor_code_tags(array('t' => 'c', 'utm_medium' => 'email', 'utm_campaign' => 'spring'), array(), '')['utm_campaign'], 'the other tags of the link are kept');
	pg_assert_same(null, pg_visitor_code_tags(array('utm_medium' => 'email'), array(), ''), 'no code, no source: not read, as before');
	pg_assert_same(null, pg_visitor_code_tags(array(), array('utm_source' => '', 'utm_medium' => 'email'), 'mail-1'), 'a page without a code');
	pg_assert_same(null, pg_visitor_code_tags(array('t' => 'mail-1', 'utm_medium' => array('x')), array(), ''), 'a list is no medium');
}

function test_visitor_last_campaign_next_code_drops_the_medium_of_the_one_before()
{
	$session = array('utm_source' => '', 'utm_medium' => 'email');

	pg_assert_same('', pg_visitor_code_tags(array('t' => 'poster'), $session, 'mail-1')['utm_medium'], 'a poster after an e-mail is no e-mail');
	pg_assert_same(null, pg_visitor_code_tags(array('t' => 'mail-1'), $session, 'mail-1'), 'the same campaign again');
	pg_assert_same(null, pg_visitor_code_tags(array('t' => 'poster'), array('utm_source' => 'google', 'utm_medium' => 'cpc'), 'mail-1'), 'tags with a source of their own stay');
	pg_assert_same(null, pg_visitor_code_tags(array('t' => 'poster'), array(), ''), 'nothing to drop');
}

function test_visitor_last_campaign_medium_alone_tells_two_visits_apart()
{
	$mail = pg_visitor_same_visit_query('192.0.2.7', 1000, 'mail-1', '', array('utm_source' => '', 'utm_medium' => 'email'));

	pg_assert_same(array('', 'email', ''), array_slice($mail[1], 4));
	pg_assert_same(substr_count($mail[0], '?'), count($mail[1]), 'a value for each placeholder');
}

function test_visitor_last_campaign_code_is_written_on_the_open_visit()
{
	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$body = substr($seo, (int) strpos($seo, 'function init_tracking()'));
	$body = substr($body, 0, (int) strpos($body, "\nfunction "));

	pg_assert_contains('UPDATE visitors SET tracking_code = ?', $body);
	pg_assert_contains('if ($visit_is_open && $code_arrived)', $body, 'only a code in the address, only a visit opened before');
}

function test_visitor_last_campaign_email_links_say_email()
{
	$with = function ($html) {
		return pg_mail_page_tracking_codes($html, 'C', 'example.com', true);
	};

	pg_assert_same('<a href="/a?t=C&amp;utm_medium=email">A</a>', $with('<a href="/a">A</a>'));
	pg_assert_same('<a href="/a?q=1&amp;t=C&amp;utm_medium=email#top">A</a>', $with('<a href="/a?q=1#top">A</a>'), 'before the fragment');
	pg_assert_same('<a href="/a?q=1&b=2&amp;t=C&amp;utm_medium=email">A</a>', $with('<a href="/a?q=1&b=2">A</a>'), 'a plain & in the link');
	pg_assert_same('<a href="/a?utm_source=x&amp;t=C&amp;utm_medium=email">A</a>', $with('<a href="/a?utm_source=x">A</a>'), 'only the missing medium is added');

	foreach (array('utm_medium=cpc', 'utm_source=x&utm_medium=newsletter', 'utm_source=x&amp;utm_medium=social', 'utm_medium=') as $query) {
		pg_assert_same('<a href="/a?' . $query . '&amp;t=C">A</a>', $with('<a href="/a?' . $query . '">A</a>'), $query . ' stays the only medium');
	}

	foreach (array('https://other.test/a', '/a?t=old', '#top', 'mailto:a@example.com', '^^link^^') as $url) {
		pg_assert_same('<a href="' . $url . '">A</a>', $with('<a href="' . $url . '">A</a>'), $url . ' is not touched');
	}

	pg_assert_same('<a href="/a?t=C">A</a>', pg_mail_page_tracking_codes('<a href="/a">A</a>', 'C', 'example.com'), 'only for the calls that ask');
}

function test_visitor_last_campaign_tag_goes_with_its_code()
{
	$code = pg_mail_page_tracking_code('Open day', mktime(9, 5, 0, 12, 23, 2026));
	$links = '<a href="/a">1</a><a href="/a?q=1#top">2</a><a href="/a?utm_medium=email">3</a><a href="/a?utm_source=x">4</a><a href="/a?t=poster&amp;utm_medium=email">5</a>';
	$sent = pg_mail_page_tracking_codes($links, $code, 'example.com', true);

	pg_assert_same($links, pg_email_campaign_without_tracking_codes($sent, 'example.com'), 'the added tag goes, a typed one stays');
	pg_assert_same(str_replace('&amp;', '&', $links), str_replace('&amp;', '&', pg_email_campaign_without_tracking_codes(str_replace('&amp;', '&', $sent), 'example.com')), 'a plain & reads the same');
	pg_assert_same($sent, pg_mail_page_tracking_codes(pg_email_campaign_without_tracking_codes($sent, 'example.com'), $code, 'example.com', true), 'prepared again: one tag');
	pg_assert_same($sent, pg_mail_page_tracking_codes($sent, 'other', 'example.com', true), 'a link that has its code is left');
}

function test_visitor_last_campaign_every_commercial_mail_asks_for_the_tag()
{
	foreach (array('/includes/fn/email_campaign_create.php', '/includes/fn/mail.php', '/includes/workspace/flow_mail_campaign.php') as $file) {
		pg_assert_same(1, preg_match('/\$body = pg_mail_page_tracking_codes\(.*, true\);/', (string) file_get_contents(PG_FUNCTIONS_DIR . $file)), $file);
	}
}

// Another parameter of the visitor's address is not passed on, as before.
function test_visitor_last_campaign_short_link_hands_over_the_tag_alone()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	$carried = substr($router, (int) strpos($router, '$carried = pg_short_link_carried_query('), 700);

	pg_assert_contains("(\$_GET['utm_medium'] ?? '') === 'email'", $carried, 'the value the e-mail writes');
	pg_assert_contains("\$carried !== ''", $carried, 'only beside a code, so never to another site');
	pg_assert_contains("\$carried .= '&utm_medium=email'", $carried);
}
