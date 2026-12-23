<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sending-domain health card (includes/fn/mail_domain_health.php):
 * how SPF, DKIM and DMARC answers are judged on record samples, what text is
 * offered to publish, that a failed lookup is never red, and the bounce and
 * complaint rates against their limits. No DNS, no database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');

const MAIL_HEALTH_KEY = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAx1y2';

// dns_get_record() gives a long record's strings apart in entries.
function test_mail_dns_text_joins_entries()
{
	pg_assert_same('v=DKIM1; p=abcdef', pg_mail_dns_text(array('txt' => 'v=DKIM1; p=abcdef', 'entries' => array('v=DKIM1; p=abc', 'def'))));
	pg_assert_same('v=spf1 -all', pg_mail_dns_text(array('txt' => ' v=spf1 -all ')));
	pg_assert_same('', pg_mail_dns_text(null));
}

function test_mail_spf_expected_by_transport()
{
	pg_assert_same(array('includes' => array('spf.mtasv.net'), 'host' => ''), pg_mail_spf_expected('postmark', 'smtp.example.com'));
	pg_assert_same(array('includes' => array(), 'host' => 'smtp.example.com'), pg_mail_spf_expected('smtp', ' SMTP.Example.com '));
	pg_assert_same(array('includes' => array(), 'host' => ''), pg_mail_spf_expected('smtp', 'localhost'));
	pg_assert_same(array('includes' => array(), 'host' => ''), pg_mail_spf_expected('smtp', '192.0.2.1'));
}

// A failed lookup says "could not check", never red.
function test_mail_dns_lookup_failure_is_unknown()
{
	pg_assert_same('unknown', pg_mail_spf_check(null, pg_mail_spf_expected('smtp', ''))['state']);
	pg_assert_same('unknown', pg_mail_dkim_check(null, 'p=' . MAIL_HEALTH_KEY, 'smtp')['state']);
	pg_assert_same('unknown', pg_mail_dmarc_check(null, 'example.com', 'a@example.com')['state']);
}

function test_mail_spf_missing_offers_a_record()
{
	$line = pg_mail_spf_check(array('google-site-verification=abc'), pg_mail_spf_expected('mailgun', ''));

	pg_assert_same('error', $line['state']);
	pg_assert_same('v=spf1 include:mailgun.org ~all', $line['copy']);

	$line = pg_mail_spf_check(array(), pg_mail_spf_expected('smtp', 'mail.example.com'));
	pg_assert_same('v=spf1 a:mail.example.com ~all', $line['copy']);

	pg_assert_same('v=spf1 mx ~all', pg_mail_spf_check(array(), pg_mail_spf_expected('smtp', ''))['copy']);
}

function test_mail_spf_covered_by_include_or_host()
{
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:_spf.google.com include:spf.mtasv.net ~all'), pg_mail_spf_expected('postmark', ''))['state']);
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:eu.mailgun.org -all'), pg_mail_spf_expected('mailgun', ''))['state'], 'a regional include');
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 a:mail.example.com -all'), pg_mail_spf_expected('smtp', 'mail.example.com'))['state']);
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:example.net -all'), pg_mail_spf_expected('smtp', 'smtp.example.net'))['state'], 'a domain above the host');
	pg_assert_same('present', pg_mail_spf_check(array('v=spf1 mx -all'), pg_mail_spf_expected('smtp', ''))['reason']);
}

function test_mail_spf_not_named_offers_the_include()
{
	$line = pg_mail_spf_check(array('v=spf1 include:_spf.google.com ~all'), pg_mail_spf_expected('brevo', ''));

	pg_assert_same('warning', $line['state']);
	pg_assert_same('not_named', $line['reason']);
	pg_assert_same('v=spf1 include:_spf.google.com include:spf.brevo.com ~all', $line['copy']);
	pg_assert_same('v=spf1 mx a:mail.example.com redirect=_spf.example.net', pg_mail_spf_add('v=spf1 mx redirect=_spf.example.net', 'a:mail.example.com'));
	pg_assert_same('v=spf1 mx include:spf.mtasv.net', pg_mail_spf_add('v=spf1 mx', 'include:spf.mtasv.net'));
}

function test_mail_spf_several_or_open_records()
{
	pg_assert_same('several', pg_mail_spf_check(array('v=spf1 mx -all', 'v=spf1 include:mailgun.org -all'), pg_mail_spf_expected('mailgun', ''))['reason']);
	pg_assert_same('error', pg_mail_spf_check(array('v=spf1 mx -all', 'v=spf1 -all'), pg_mail_spf_expected('smtp', ''))['state']);
	pg_assert_same('all_pass', pg_mail_spf_check(array('v=spf1 +all'), pg_mail_spf_expected('smtp', ''))['reason']);
	pg_assert_same('warning', pg_mail_spf_check(array('v=spf1 include:mailgun.org all'), pg_mail_spf_expected('mailgun', ''))['state']);
	pg_assert_same('error', pg_mail_spf_check(array('v=spf10 mx'), pg_mail_spf_expected('smtp', ''))['state'], 'not an SPF record');
}

function test_mail_dkim_key_from_zone_line_and_record()
{
	$zone = 'mail._domainkey.example.com IN TXT "v=DKIM1; k=rsa; p=' . MAIL_HEALTH_KEY . '"';

	pg_assert_same(MAIL_HEALTH_KEY, pg_mail_dkim_key($zone));
	pg_assert_same(MAIL_HEALTH_KEY, pg_mail_dkim_key('v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOC AQ8AMIIBCgKCAQEAx1y2'));
	pg_assert_same('', pg_mail_dkim_key('v=DKIM1; k=rsa'));
}

function test_mail_dkim_check_states()
{
	$zone = 'mail._domainkey.example.com IN TXT "v=DKIM1; k=rsa; p=' . MAIL_HEALTH_KEY . '"';

	pg_assert_same('match', pg_mail_dkim_check(array('v=DKIM1; k=rsa; p=' . MAIL_HEALTH_KEY), $zone, 'smtp')['reason']);
	pg_assert_same('ok', pg_mail_dkim_check(array('v=DKIM1; p=OTHER', 'v=DKIM1; p=' . MAIL_HEALTH_KEY), $zone, 'smtp')['state']);

	$line = pg_mail_dkim_check(array('v=DKIM1; k=rsa; p=OLDKEY'), $zone, 'smtp');
	pg_assert_same('error', $line['state']);
	pg_assert_same('other_key', $line['reason']);
	pg_assert_same($zone, $line['copy']);

	pg_assert_same('none', pg_mail_dkim_check(array(), $zone, 'smtp')['reason']);
	pg_assert_same('error', pg_mail_dkim_check(array(), $zone, 'smtp')['state']);
	pg_assert_same('warning', pg_mail_dkim_check(array(), '', 'smtp')['state'], 'no key made');
	pg_assert_same('service', pg_mail_dkim_check(array(), $zone, 'postmark')['reason'], 'the service signs');
}

function test_mail_dmarc_check_states()
{
	$line = pg_mail_dmarc_check(array('v=spf1 -all'), 'example.com', 'postmaster@example.com');
	pg_assert_same('error', $line['state']);
	pg_assert_same('_dmarc.example.com IN TXT "v=DMARC1; p=none; rua=mailto:postmaster@example.com"', $line['copy']);
	pg_assert_same('_dmarc.example.com IN TXT "v=DMARC1; p=none"', pg_mail_dmarc_check(array(), 'example.com', '')['copy']);

	$line = pg_mail_dmarc_check(array('v=DMARC1; p=none; rua=mailto:d@example.com'), 'example.com', '');
	pg_assert_same('warning', $line['state']);
	pg_assert_same('none', $line['policy']);

	$line = pg_mail_dmarc_check(array('v=DMARC1;p=Reject;pct=100'), 'example.com', '');
	pg_assert_same('ok', $line['state']);
	pg_assert_same('reject', $line['policy']);

	pg_assert_same('invalid', pg_mail_dmarc_check(array('v=DMARC1; rua=mailto:d@example.com'), 'example.com', '')['reason']);
	pg_assert_same('several', pg_mail_dmarc_check(array('v=DMARC1; p=none', 'v=DMARC1; p=reject'), 'example.com', '')['reason']);
}

function test_mail_reputation_rates_limits()
{
	$rates = pg_mail_reputation_rates(1000, 50, 3);
	pg_assert_same('ok', $rates['state'], 'exactly at the limits is not over');
	pg_assert_same(array(), $rates['over']);

	$rates = pg_mail_reputation_rates(1000, 51, 4);
	pg_assert_same('error', $rates['state']);
	pg_assert_same(array('bounces', 'complaints'), $rates['over']);

	pg_assert_same(array('complaints'), pg_mail_reputation_rates(1000, 0, 4)['over']);
}

// Too few sends: no judgement and so no alert.
function test_mail_reputation_rates_too_few_sends()
{
	$rates = pg_mail_reputation_rates(10, 5, 1);

	pg_assert_same(false, $rates['judged']);
	pg_assert_same('unknown', $rates['state']);
	pg_assert_same(array(), $rates['over']);
	pg_assert_same(0.0, pg_mail_reputation_rates(0, 0, 0)['bounce_rate']);
}

function test_mail_reputation_percent()
{
	pg_assert_same('5 %', pg_mail_reputation_percent(0.05));
	pg_assert_same('0.3 %', pg_mail_reputation_percent(0.003));
	pg_assert_same('2.35 %', pg_mail_reputation_percent(0.0235));
	pg_assert_same('0 %', pg_mail_reputation_percent(0));
}

function test_mail_sending_domain()
{
	pg_assert_same('mail.example.org', pg_mail_sending_domain(' Mail.Example.org ', 'info@example.com'));
	pg_assert_same('shop.example.net', pg_mail_sending_domain('example.com', 'info@shop.example.net'), 'the config sample');
	pg_assert_same('shop.example.net', pg_mail_sending_domain('', 'info@Shop.Example.net'));
	pg_assert_same('', pg_mail_sending_domain('', ''));
}

// The alert code is in the catalogue and its check runs with the others.
function test_mail_reputation_alert_is_registered()
{
	$codes = pg_ops_alert_codes();

	pg_assert_true(isset($codes['mail_reputation']));
	pg_assert_same('pg_ops_alerts_check_mail_reputation', pg_ops_alert_sources()['mail_reputation']);
	pg_assert_same(array('Bounces 6 % (limit 5 %)'), pg_mail_reputation_alert_parts(pg_mail_reputation_rates(1000, 60, 0)));
}

// email_campaigns.start_time is a DATETIME: the window is compared as
// one, never as a bare Unix timestamp, which MySQL 8 refuses and which made
// the SMTP Settings screen stop at "Query failed".
function test_mail_reputation_counts_compare_campaign_start_as_datetime()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');
	$start = strpos($source, 'function pg_mail_reputation_counts(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('pg_mail_reputation_campaign_since_sql($since)', $body);
	pg_assert_contains('email_campaigns.start_time >= FROM_UNIXTIME(1000)', pg_mail_reputation_campaign_since_sql(1000));
	pg_assert_same(false, strpos($body, "start_time >= '\" . \$since"), 'no timestamp string against the DATETIME column');
}

// A sending subdomain without a DMARC record of its own is covered by the
// record of the domain above it (RFC 7489, 6.6.3), with that record's
// subdomain policy (sp=) when it has one.
function test_mail_dmarc_found_at_the_domain_above()
{
	pg_assert_same(array('_dmarc.mail.example.com', '_dmarc.example.com'), pg_mail_dmarc_names('mail.example.com'));
	pg_assert_same(array('_dmarc.example.com'), pg_mail_dmarc_names('example.com'));

	$dns = array(
		'_dmarc.mail.example.com' => array(),
		'_dmarc.example.com'      => array('v=DMARC1; p=reject; sp=quarantine'),
	);
	$lookup = function ($name) use ($dns) {
		return isset($dns[$name]) ? $dns[$name] : array();
	};

	$line = pg_mail_dmarc_find('mail.example.com', '', $lookup);
	pg_assert_same('ok', $line['state']);
	pg_assert_same('quarantine', $line['policy'], 'the subdomain policy applies');
	pg_assert_same('_dmarc.example.com', $line['name']);

	$dns['_dmarc.example.com'] = array('v=DMARC1; p=reject');
	$line = pg_mail_dmarc_find('mail.example.com', '', function ($name) use ($dns) {
		return isset($dns[$name]) ? $dns[$name] : array();
	});
	pg_assert_same('reject', $line['policy'], 'no sp: the policy of the domain above');

	// The subdomain's own record wins.
	$line = pg_mail_dmarc_find('mail.example.com', '', function ($name) {
		return ($name === '_dmarc.mail.example.com') ? array('v=DMARC1; p=none') : array('v=DMARC1; p=reject');
	});
	pg_assert_same('none_policy', $line['reason']);
	pg_assert_same('_dmarc.mail.example.com', $line['name']);

	// None anywhere: red, offered under the sending domain.
	$line = pg_mail_dmarc_find('mail.example.com', '', function ($name) {
		return array();
	});
	pg_assert_same('none', $line['reason']);
	pg_assert_same('_dmarc.mail.example.com', $line['name']);
	pg_assert_same('_dmarc.mail.example.com IN TXT "v=DMARC1; p=none"', $line['copy']);

	// A failed lookup is never red.
	pg_assert_same('unknown', pg_mail_dmarc_find('mail.example.com', '', function ($name) {
		return ($name === '_dmarc.mail.example.com') ? array() : null;
	})['state']);
}

// a:<name> passes only the addresses of that very name: a domain above the
// SMTP host does not cover it, as include: and mx: of it may.
function test_mail_spf_a_of_a_domain_above_does_not_cover_the_host()
{
	$line = pg_mail_spf_check(array('v=spf1 a:example.com -all'), pg_mail_spf_expected('smtp', 'smtp.example.com'));

	pg_assert_same('warning', $line['state']);
	pg_assert_same('not_named', $line['reason']);
	pg_assert_same('v=spf1 a:example.com a:smtp.example.com -all', $line['copy']);
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 a:smtp.example.com/32 -all'), pg_mail_spf_expected('smtp', 'smtp.example.com'))['state']);
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 mx:example.com -all'), pg_mail_spf_expected('smtp', 'smtp.example.com'))['state']);
}

// Bare a and mx name the sending domain itself: mx covers an SMTP host at
// or under it (its MX hosts are not known without more lookups), a only the
// domain's own name.
function test_mail_spf_bare_a_and_mx_name_the_sending_domain()
{
	$expected = pg_mail_spf_expected('smtp', 'mail.example.com');

	pg_assert_same('covered', pg_mail_spf_check(array('v=spf1 mx ~all'), $expected, 'example.com')['reason']);
	pg_assert_same('covered', pg_mail_spf_check(array('v=spf1 +mx/24 -all'), $expected, 'example.com')['reason']);
	pg_assert_same('not_named', pg_mail_spf_check(array('v=spf1 a ~all'), $expected, 'example.com')['reason']);
	pg_assert_same('covered', pg_mail_spf_check(array('v=spf1 a ~all'), pg_mail_spf_expected('smtp', 'example.com'), 'example.com')['reason']);
	pg_assert_same('not_named', pg_mail_spf_check(array('v=spf1 mx ~all'), pg_mail_spf_expected('smtp', 'smtp.example.net'), 'example.com')['reason'], 'a host of another domain');
}

// A record pasted as quoted strings on separate lines (a zone file's
// parentheses) is one key: the quotes and the white space between them go.
function test_mail_dkim_key_from_quoted_chunks_on_lines()
{
	pg_assert_same(MAIL_HEALTH_KEY, pg_mail_dkim_key("( \"v=DKIM1; k=rsa; \"\n\t\"p=MIIBIjANBgkqhkiG9w0BAQEFAAOC\"\r\n  \"AQ8AMIIBCgKCAQEAx1y2\" )"));
	pg_assert_same(MAIL_HEALTH_KEY, pg_mail_dkim_key('"v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOC" "AQ8AMIIBCgKCAQEAx1y2"'));
	pg_assert_same('match', pg_mail_dkim_check(array("\"v=DKIM1; p=MIIBIjANBgkqhkiG9w0BAQEFAAOC\"\t\"AQ8AMIIBCgKCAQEAx1y2\""), 'p=' . MAIL_HEALTH_KEY, 'smtp')['reason']);
}

// A mailbox provider's SMTP server sends from the provider's own servers: the
// SPF record covers it by the provider's include, never by a: of the host.
function test_mail_spf_provider_smtp_host_is_covered_by_its_include()
{
	$google = pg_mail_spf_expected('smtp', 'smtp.gmail.com');
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:_spf.google.com ~all'), $google, 'example.com')['state'], 'Google Workspace include covers smtp.gmail.com');

	$line = pg_mail_spf_check(array('v=spf1 mx ~all'), $google, 'example.com');
	pg_assert_same('not_named', $line['reason']);
	pg_assert_same('v=spf1 mx include:_spf.google.com ~all', $line['copy'], 'the provider include is offered, not a:smtp.gmail.com');

	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:spf.protection.outlook.com -all'), pg_mail_spf_expected('smtp', 'smtp.office365.com'), 'example.com')['state'], 'Microsoft 365');
	pg_assert_same('ok', pg_mail_spf_check(array('v=spf1 include:_spf.yandex.net ~all'), pg_mail_spf_expected('smtp', 'smtp.yandex.com.tr'), 'example.com')['state'], 'Yandex');
	pg_assert_same('v=spf1 include:_spf.google.com ~all', pg_mail_spf_check(array(), pg_mail_spf_expected('smtp', 'smtp-relay.gmail.com'), 'example.com')['copy']);
}

// The SMTP host box takes what PHPMailer takes: tls://host:port, or hosts
// apart by ";" of which the first is tried first.
function test_mail_spf_expected_reads_the_host_out_of_the_smtp_box()
{
	pg_assert_same('mail.example.com', pg_mail_spf_expected('smtp', 'tls://mail.example.com:587')['host']);
	pg_assert_same('mail.example.com', pg_mail_spf_expected('smtp', 'mail.example.com:465')['host']);
	pg_assert_same('mail.example.com', pg_mail_spf_expected('smtp', 'mail.example.com;backup.example.net')['host']);
	pg_assert_same('mail.example.com', pg_mail_spf_expected('smtp', 'mail.example.com.')['host']);
	pg_assert_same('', pg_mail_spf_expected('smtp', 'ssl://192.0.2.1:465')['host']);
	pg_assert_same('v=spf1 a:mail.example.com ~all', pg_mail_spf_check(array(), pg_mail_spf_expected('smtp', 'ssl://mail.example.com:465'), 'example.com')['copy']);
}

// navigator.clipboard exists only on HTTPS: on a plain-HTTP panel the Copy
// button selects the record and copies it the old way instead of doing nothing.
function test_mail_domain_copy_works_without_the_async_clipboard()
{
	$script = pg_mail_domain_health_script();

	pg_assert_true(strpos($script, '!button || !navigator.clipboard') === false, 'a missing clipboard API does not stop the button');
	pg_assert_true(strpos($script, 'document.execCommand("copy")') !== false, 'the old copy is the fallback');
	pg_assert_true(strpos($script, 'field.select()') !== false, 'the record is selected, so it can be copied by hand');
}

// Without a sending domain no DNS name exists to show: the card does not
// print "_dmarc." or "pinegrap._domainkey." as if they were one.
function test_mail_domain_card_without_a_domain_names_no_record()
{
	$line = pg_mail_dns_line('unknown', 'no_domain');
	$card = pg_mail_domain_health_card(array(
		'domain' => '', 'selector' => 'pinegrap', 'transport' => 'smtp',
		'spf' => $line, 'dkim' => $line, 'dmarc' => $line,
		'rates' => pg_mail_reputation_rates(0, 0, 0),
	), false);

	pg_assert_true(strpos($card, '<code>_dmarc.</code>') === false, 'no bare _dmarc.');
	pg_assert_true(strpos($card, '<code>pinegrap._domainkey.</code>') === false, 'no bare selector name');
	pg_assert_true(strpos($card, '<code></code>') === false, 'no empty name');
}

// Sends, bounces and complaints are counted over one window: the queue keeps
// its sent rows seven days, so a 30-day window counted a month of bounces
// against a week of queue sends and read up to four times the real rate.
function test_mail_reputation_window_is_the_queue_week()
{
	pg_assert_same(604800, PG_MAIL_REPUTATION_WINDOW);

	$line = pg_mail_dns_line('unknown', 'no_domain');
	$health = array(
		'domain' => '', 'selector' => 'pinegrap', 'transport' => 'smtp',
		'spf' => $line, 'dkim' => $line, 'dmarc' => $line,
		'rates' => pg_mail_reputation_rates(1000, 10, 0),
	);
	$card = pg_mail_domain_health_card($health, false);
	pg_assert_contains('Last 7 days: 1000 sent', $card);
	pg_assert_same(false, strpos($card, '30 days'), 'the card names no 30-day window');

	$health['rates'] = pg_mail_reputation_rates(10, 0, 0);
	pg_assert_contains('sent in the last 7 days: too few to judge', pg_mail_domain_health_card($health, false));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	pg_assert_contains("'Last 7 days, {var:1} e-mail(s) sent: {var:2}.", $source);
}
