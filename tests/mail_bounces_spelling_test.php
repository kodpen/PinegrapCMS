<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the key of an address in the bounce record when its domain is
 * written in Unicode or in punycode (one record for both spellings, an old
 * Unicode row still found), and for the campaign a record keeps when an
 * event without a campaign arrives (includes/fn/mail_bounces.php,
 * includes/fn/mail_bounce_report.php). No database.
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

function _mail_bounce_spelling_intl()
{
	return function_exists('idn_to_ascii') && function_exists('idn_to_utf8') && defined('INTL_IDNA_VARIANT_UTS46') && function_exists('mb_strtolower');
}

// Both spellings of an IDN domain give one key, in punycode; the local part
// is kept as written (lower-cased).
function test_mail_bounce_spelling_one_key_per_domain()
{
	if (!_mail_bounce_spelling_intl()) {
		return;
	}

	pg_assert_same('ali@xn--mnchen-3ya.de', pg_mail_bounce_address('Ali@München.de'));
	pg_assert_same('ali@xn--mnchen-3ya.de', pg_mail_bounce_address(' ali@XN--MNCHEN-3YA.DE '));
	pg_assert_same('müller@xn--mnchen-3ya.de', pg_mail_bounce_address('Müller@münchen.de'), 'the local part is untouched');
	pg_assert_same('ali@xn--irket-idb.com.tr', pg_mail_bounce_address('ali@ŞIRKET.com.tr'));
	pg_assert_same('ann@example.com', pg_mail_bounce_address('Ann@Example.com'));
}

// A block recorded under one spelling stops mail written in the other.
function test_mail_bounce_spelling_gate_holds_both()
{
	if (!_mail_bounce_spelling_intl()) {
		return;
	}

	$blocked = array(pg_mail_bounce_address('ali@münchen.de') => true);
	$split = pg_mail_bounce_split(array('ali@xn--mnchen-3ya.de', 'ALI@MÜNCHEN.DE', 'bob@münchen.de'), $blocked);

	pg_assert_same(array('ali@xn--mnchen-3ya.de', 'ALI@MÜNCHEN.DE'), $split['blocked']);
	pg_assert_same(array('bob@münchen.de'), $split['keep']);
	pg_assert_same(array('ali@xn--mnchen-3ya.de'), pg_mail_bounce_lookup_addresses(array('ali@münchen.de', 'Ali@xn--mnchen-3ya.de')));
}

// A search looks up both spellings, so a row stored in the Unicode spelling
// before the key was punycode is still found.
function test_mail_bounce_spelling_lookup_finds_old_unicode_rows()
{
	if (!_mail_bounce_spelling_intl()) {
		return;
	}

	$both = array('ali@xn--mnchen-3ya.de', 'ali@münchen.de');

	pg_assert_same($both, pg_mail_bounce_spellings('Ali@München.de'));
	pg_assert_same($both, pg_mail_bounce_spellings('ali@xn--mnchen-3ya.de'));
	pg_assert_same(array('ann@example.com'), pg_mail_bounce_spellings('Ann@example.com'));
	pg_assert_same(array(), pg_mail_bounce_spellings('not an address'));
	pg_assert_same(array('ali@xn--mnchen-3ya.de', 'ali@münchen.de', 'ann@example.com'), pg_mail_bounce_spellings_of(array('ali@münchen.de', 'ann@example.com', 'ALI@xn--mnchen-3ya.de', '')));

	// The old row is keyed again to the punycode key, as the split looks it up.
	pg_assert_same('ali@xn--mnchen-3ya.de', pg_mail_bounce_address('ali@münchen.de'));
}

// Without intl the domain stays as written, as before.
function test_mail_bounce_spelling_without_intl()
{
	pg_assert_same('münchen.de', pg_mail_bounce_domain_ascii('münchen.de', false));
	pg_assert_same('example.com', pg_mail_bounce_domain_ascii('example.com', false));
	pg_assert_same(array('münchen.de'), pg_mail_bounce_domain_spellings('münchen.de', false));

	if (_mail_bounce_spelling_intl()) {
		pg_assert_same('xn--mnchen-3ya.de', pg_mail_bounce_domain_ascii('münchen.de', true));
		pg_assert_same(array('xn--mnchen-3ya.de', 'münchen.de'), pg_mail_bounce_domain_spellings('xn--mnchen-3ya.de', true));
	}
}

// The Suppressed view and the export column find a contact written in the
// other spelling of a suppressed IDN record.
function test_mail_bounce_spelling_contact_conditions()
{
	$aliases = array('ali@münchen.de' => 'hard', "o'neil@xn--mnchen-3ya.de" => 'complaint');

	pg_assert_same(
		"(EXISTS (SELECT 1 FROM mail_bounces WHERE (mail_bounces.address = contacts.email_address) AND (mail_bounces.suppressed = 1))"
		. " OR (contacts.email_address IN ('ali@münchen.de', 'o\\'neil@xn--mnchen-3ya.de')))",
		pg_mail_bounce_suppressed_sql('contacts.email_address', $aliases)
	);
	pg_assert_same(
		"COALESCE((SELECT mail_bounces.kind FROM mail_bounces WHERE (mail_bounces.address = contacts.email_address) AND (mail_bounces.suppressed = 1) LIMIT 1),"
		. " CASE contacts.email_address WHEN 'ali@münchen.de' THEN 'hard' WHEN 'o\\'neil@xn--mnchen-3ya.de' THEN 'complaint' END)",
		pg_mail_bounce_status_sql('contacts.email_address', $aliases)
	);

	if (_mail_bounce_spelling_intl()) {
		pg_assert_same(array('ali@münchen.de' => 'hard'), pg_mail_bounce_alias_rows(array(array('address' => 'ali@xn--mnchen-3ya.de', 'kind' => 'hard'))));
		pg_assert_same(array('ali@xn--mnchen-3ya.de' => 'soft'), pg_mail_bounce_alias_rows(array(array('address' => 'ali@münchen.de', 'kind' => 'soft'))));
	}

	pg_assert_same(array(), pg_mail_bounce_alias_rows(array(array('address' => 'ann@example.com', 'kind' => 'hard'))));
}

// Every reader that looks an address up goes through the spellings.
function test_mail_bounce_spelling_readers()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail_bounces.php');

	foreach (array('pg_mail_bounce_row(', 'pg_mail_bounce_blocked_among(', 'pg_mail_bounce_withdraw_consent(', 'pg_mail_bounce_clear(') as $function) {
		$start = strpos($source, 'function ' . $function);
		$end = strpos($source, "\n}\n", $start);
		pg_assert_contains('pg_mail_bounce_spellings', substr($source, $start, $end - $start), $function);
	}

	pg_assert_contains("'mail_bounces'                 => array('find' => array('address' => 'bounce_keys')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'));
	pg_assert_contains("pg_privacy_address_where('mail_bounces', 'address', pg_mail_bounce_spellings_of(\$emails)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'));
	pg_assert_contains('pg_mail_bounce_spellings_of(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_suggest.php'));
}

// The campaign on the record moves only with an event that carries one: a
// report, complaint or manual block without a campaign keeps the earlier
// campaign, which keeps the address in its "bounced" count.
function test_mail_bounce_campaign_kept_by_campaign_less_events()
{
	$row = array('kind' => 'soft', 'soft_count' => 1, 'first_at' => 1000, 'last_at' => 1000, 'suppressed' => 0, 'campaign_id' => 3);

	foreach (array('soft', 'hard', 'complaint', 'manual') as $kind) {
		$columns = pg_mail_bounce_columns($row, $kind, 'manual', array(), 2000);
		pg_assert_same($kind, $columns['kind'], $kind);
		pg_assert_false(array_key_exists('campaign_id', $columns), $kind . ' without a campaign');

		$columns = pg_mail_bounce_columns($row, $kind, 'dsn', array('campaign_id' => 0, 'message_id' => '<m@x>'), 2000);
		pg_assert_false(array_key_exists('campaign_id', $columns), $kind . ' with campaign 0');
		pg_assert_same('<m@x>', $columns['message_id'], $kind);
	}

	// A first record without a campaign leaves the column to its default.
	pg_assert_false(array_key_exists('campaign_id', pg_mail_bounce_columns(null, 'manual', 'manual', array(), 1000)));
}

function test_mail_bounce_campaign_changed_by_a_campaign_bounce()
{
	$row = array('kind' => 'soft', 'soft_count' => 1, 'first_at' => 1000, 'last_at' => 1000, 'suppressed' => 0, 'campaign_id' => 3);

	pg_assert_same(8, pg_mail_bounce_columns($row, 'hard', 'dsn', array('campaign_id' => 8), 2000)['campaign_id']);
	pg_assert_same(9, pg_mail_bounce_columns($row, 'soft', 'dsn', array('campaign_id' => '9'), 2000)['campaign_id']);
	pg_assert_same(5, pg_mail_bounce_columns(null, 'hard', 'dsn', array('campaign_id' => 5), 1000)['campaign_id']);
}
