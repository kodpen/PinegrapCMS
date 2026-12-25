<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The addresses the site sends from that are at a domain outside the one
 * Sending domain checks (includes/fn/mail_sender_addresses.php): which they
 * are, how their domain's records are judged, the card's rows and the fold's
 * line and the tab's pill.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_sender_addresses.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/email_settings_tabs.php';

function mail_sender_addresses_test_sender($address, $kind = 'system', $place = 'Form: Contact', $site = false)
{
	return array('address' => $address, 'kind' => $kind, 'place' => $place, 'site' => $site);
}

// The site's address moved to the new domain, the DKIM domain stayed.
function test_mail_sender_addresses_outside_the_checked_domain()
{
	$senders = array(
		mail_sender_addresses_test_sender('info@new.example', 'system', 'Support E-mail Address', true),
		mail_sender_addresses_test_sender('Orders@OLD.example', 'system', 'Commerce e-mail address'),
		mail_sender_addresses_test_sender('news@mail.old.example', 'campaign', 'Campaign profile: News'),
		mail_sender_addresses_test_sender('forms@new.example'),
		mail_sender_addresses_test_sender('forms@new.example'),
		mail_sender_addresses_test_sender('shop@notold.example', 'campaign', 'Campaign: Sale'),
		mail_sender_addresses_test_sender('not an address'),
		mail_sender_addresses_test_sender(''),
	);

	$outside = pg_mail_sender_domains($senders, 'old.example', array('system' => true, 'campaign' => true));

	pg_assert_same(array('new.example', 'notold.example'), array_keys($outside), 'the checked domain and one under it are not outside');
	pg_assert_same(array('Support E-mail Address', 'Form: Contact'), $outside['new.example']['places'], 'a place is named once');
	pg_assert_true($outside['new.example']['site'], 'the site\'s own address is among them');
	pg_assert_false($outside['notold.example']['site']);

	// A connected account sends as itself, whatever address was asked for.
	pg_assert_same(array('notold.example'), array_keys(pg_mail_sender_domains($senders, 'old.example', array('system' => false, 'campaign' => true))));
	pg_assert_same(array(), pg_mail_sender_domains($senders, '', array('system' => true, 'campaign' => true)), 'no sending domain: the card says that itself');
}

function test_mail_sender_domain_is_judged_by_its_own_records()
{
	$expected = array(pg_mail_spf_expected('smtp', 'smtp.mailer.example'));
	$dns = array(
		'new.example'        => array('v=spf1 a:smtp.mailer.example ~all'),
		'_dmarc.new.example' => array('v=DMARC1; p=quarantine'),
		'bad.example'        => array('v=spf1 mx -all'),
	);
	$lookup = function ($name) use ($dns) {
		return isset($dns[$name]) ? $dns[$name] : array();
	};
	$group = array('domain' => 'new.example', 'kinds' => array('system'), 'places' => array('Form: Contact'), 'site' => false);

	$good = pg_mail_sender_domain_judge($group, $expected, '', $lookup, 'mail_sender_addresses_test_answers');
	pg_assert_same('ok', $good['state']);

	// Signed with the old domain's key: the site's own mail does not match.
	$signed = pg_mail_sender_domain_judge(array('site' => true) + $group, $expected, 'old.example', $lookup, 'mail_sender_addresses_test_answers');
	pg_assert_same('warning', $signed['state'], 'the records are good, the signature is another domain\'s');
	pg_assert_contains('old.example', $signed['text']);

	$bad = pg_mail_sender_domain_judge(array('domain' => 'bad.example') + $group, $expected, '', $lookup, 'mail_sender_addresses_test_answers');
	pg_assert_same('error', $bad['state'], 'no DMARC record');
	pg_assert_contains('The record does not name the server the site sends through.', $bad['text']);
	pg_assert_same('v=spf1 mx a:smtp.mailer.example -all', $bad['copy'], 'the SPF record to publish');

	// Campaigns leave through another server: one record names both.
	$both = array_merge($expected, array(pg_mail_spf_expected('smtp', 'smtp.bulk.example')));
	pg_assert_same('v=spf1 mx a:smtp.mailer.example a:smtp.bulk.example -all', pg_mail_sender_domain_judge(array('domain' => 'bad.example') + $group, $both, '', $lookup, 'mail_sender_addresses_test_answers')['copy']);
	pg_assert_same(array('warning', 'v=spf1 a:smtp.mailer.example a:smtp.bulk.example ~all'), array_values(array_intersect_key(pg_mail_sender_domain_spf($dns['new.example'], $both, 'new.example'), array('state' => 1, 'copy' => 1))), 'the first server is named, the second is not');
	pg_assert_same('v=spf1 a:smtp.mailer.example a:smtp.bulk.example ~all', pg_mail_sender_domain_spf(array(), $both, 'none.example')['copy'], 'no record yet');

	$down = pg_mail_sender_domain_judge(array('site' => true) + $group, $expected, '', $lookup, function () { return false; });
	pg_assert_same('unknown', $down['state'], 'a failed lookup is never red');
}

function mail_sender_addresses_test_answers()
{
	return true;
}

// The records of old.example are good while mail leaves from new.example:
// the card, the row and the tab's pill read Good.
function test_mail_sender_domains_are_said_on_the_card_the_row_and_the_tab()
{
	$ok = pg_mail_dns_line('ok', 'covered');
	$other = array('domain' => 'new.example', 'kinds' => array('system'), 'places' => array('Form: <Contact>'), 'site' => false,
		'state' => 'error', 'text' => 'SPF: No record found.', 'copy' => 'v=spf1 mx ~all');
	$health = array('domain' => 'old.example', 'selector' => 'pinegrap', 'transport' => 'smtp', 'spf' => $ok, 'dkim' => $ok, 'dmarc' => $ok,
		'rates' => pg_mail_reputation_rates(0, 0, 0), 'others' => array($other), 'others_left' => 2);

	$card = pg_mail_domain_health_card($health, false);
	pg_assert_contains('new.example', $card);
	pg_assert_contains('Form: &lt;Contact&gt;', $card, 'the places are escaped');
	pg_assert_contains('value="v=spf1 mx ~all"', $card);

	$fold = pg_mail_sender_domains_fold(pg_mail_sending_fold_domain($health), $health);
	pg_assert_same('pg-tone-amber', $fold['pill'][1], 'not Good');
	pg_assert_contains('new.example', $fold['line']);
	pg_assert_false($fold['attention']);

	pg_assert_same(lang('Check the domain'), pg_email_tab_sending_state(true, $health)['words']);

	$health['others'][0]['state'] = 'ok';
	pg_assert_same(pg_mail_sending_fold_domain($health), pg_mail_sender_domains_fold(pg_mail_sending_fold_domain($health), $health), 'a second domain with good records is no alarm');
	pg_assert_same(lang('Ready'), pg_email_tab_sending_state(true, $health)['words']);
}
