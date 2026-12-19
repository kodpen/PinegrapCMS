<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of the bounce record and the send gate
 * fixed (includes/fn/mail_bounces.php): the key of an address with
 * non-ASCII capitals, what a soft bounce writes over a stronger record, and
 * two first reports of one address at once. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// MySQL's unicode_ci finds the stored "ş" row for "Ş"; the split looks the
// row up by key, so both spellings must give one key, or the message is sent.
function test_mail_bounce_hunt_address_key_lowers_non_ascii()
{
	if (!function_exists('mb_strtolower')) {
		return;
	}

	// The domain is keyed in punycode where intl is there
	// (mail_bounces_spelling_test.php); without it, in Unicode.
	pg_assert_same(pg_mail_bounce_address('ali@şirket.com.tr'), pg_mail_bounce_address(' Ali@ŞIRKET.com.tr '));
	pg_assert_same('ali@' . pg_mail_bounce_domain_ascii('şirket.com.tr'), pg_mail_bounce_address(' Ali@ŞIRKET.com.tr '));
	pg_assert_same(pg_mail_bounce_address('özgür@example.com'), pg_mail_bounce_address('ÖZGÜR@Example.com'));
	pg_assert_same('ann@example.com', pg_mail_bounce_address('Ann@Example.COM'));

	$split = pg_mail_bounce_split(array('ÖZGÜR@example.com', 'ann@example.com'), array(pg_mail_bounce_address('özgür@example.com') => true));
	pg_assert_same(array('ÖZGÜR@example.com'), $split['blocked']);
	pg_assert_same(array('ann@example.com'), $split['keep']);
}

// An address that is not valid UTF-8 is still keyed byte by byte.
function test_mail_bounce_hunt_address_key_invalid_utf8()
{
	pg_assert_same("a\xff@example.com", pg_mail_bounce_address("A\xff@Example.com"));
}

// mb_strtolower('İ') gives "i" + U+0307 (combining dot above), which
// unicode_ci ignores: SQL found the stored "şirket" row, the gate keyed it
// back to "şirket", the split looked up "şi̇rket" and the mail was sent.
function test_mail_bounce_hunt_address_key_dotted_capital_i()
{
	if (!function_exists('mb_strtolower')) {
		return;
	}

	$key = 'ali@' . pg_mail_bounce_domain_ascii('şirket.com.tr');

	pg_assert_same($key, pg_mail_bounce_address('ali@ŞİRKET.com.tr'));
	pg_assert_same($key, pg_mail_bounce_address(' ALİ@ŞİRKET.COM.TR '));
	pg_assert_same(pg_mail_bounce_address('ali@şirket.com.tr'), pg_mail_bounce_address('ali@ŞIRKET.com.tr'));

	$split = pg_mail_bounce_split(array('ali@ŞİRKET.com.tr', 'ann@example.com'), array(pg_mail_bounce_address('ali@şirket.com.tr') => true));
	pg_assert_same(array('ali@ŞİRKET.com.tr'), $split['blocked']);
	pg_assert_same(array('ann@example.com'), $split['keep']);
}

// The dotless ı is its own letter under unicode_ci, so its key keeps it; a
// combining dot typed after another letter is not touched.
function test_mail_bounce_hunt_address_key_dotless_i_and_others()
{
	if (!function_exists('mb_strtolower')) {
		return;
	}

	pg_assert_same('ıdil@example.com', pg_mail_bounce_address('ıdil@example.com'));
	pg_assert_same('idil@example.com', pg_mail_bounce_address('IDIL@example.com'));
	pg_assert_same("e\u{0307}@example.com", pg_mail_bounce_address("E\u{0307}@example.com"));
	pg_assert_same('mixed.case+tag@example.com', pg_mail_bounce_address(' Mixed.Case+TAG@Example.COM '));
	// Final sigma: PHP 8.3 lower-cases a word-final Σ to ς, older PHP to σ;
	// unicode_ci holds them equal, so the key uses σ on every version.
	pg_assert_same('σοφιασ@example.gr', pg_mail_bounce_address('ΣΟΦΙΑΣ@example.gr'));
	pg_assert_same('σοφιασ@example.gr', pg_mail_bounce_address('σοφιας@example.gr'));
}

// Invalid UTF-8 keeps the byte-wise fallback: no dot is dropped from it.
function test_mail_bounce_hunt_address_key_invalid_utf8_with_dotted_i_bytes()
{
	pg_assert_same("i\xcc\x87\xff@example.com", pg_mail_bounce_address("I\xcc\x87\xff@Example.com"));
}

// The gate keys the stored rows again, as the split keys the recipients.
function test_mail_bounce_hunt_blocked_among_rekeys_rows()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail_bounces.php');

	pg_assert_true(strpos($source, "\$blocked[pg_mail_bounce_address((string) \$row['address'])] = true;") !== false);
}

// A soft bounce on a hard-bounced address moves last_at only: before, it
// wrote its own message, source and campaign over the hard bounce's, and the
// campaign the hard bounce came from lost it from its bounced count.
function test_mail_bounce_hunt_soft_over_hard_keeps_the_campaign()
{
	foreach (array('hard', 'complaint', 'manual') as $stronger) {
		$row = array('kind' => $stronger, 'soft_count' => 0, 'first_at' => 1000, 'last_at' => 1000, 'suppressed' => 1);
		$columns = pg_mail_bounce_columns($row, 'soft', 'ses', array('message_id' => '<later@x>', 'campaign_id' => 9), 2000);

		pg_assert_same($stronger, $columns['kind'], $stronger);
		pg_assert_same(1, $columns['suppressed'], $stronger);
		pg_assert_same(2000, $columns['last_at'], $stronger);
		pg_assert_false(array_key_exists('campaign_id', $columns), $stronger);
		pg_assert_false(array_key_exists('message_id', $columns), $stronger);
		pg_assert_false(array_key_exists('source', $columns), $stronger);
	}
}

// Every other bounce names its message, source and campaign.
function test_mail_bounce_hunt_columns_carry_the_reference()
{
	$columns = pg_mail_bounce_columns(null, 'hard', 'dsn', array('message_id' => '<m@x>', 'campaign_id' => 7), 1000);
	pg_assert_same('hard', $columns['kind']);
	pg_assert_same('dsn', $columns['source']);
	pg_assert_same('<m@x>', $columns['message_id']);
	pg_assert_same(7, $columns['campaign_id']);

	// A complaint after a hard bounce is the address's record now.
	$row = array('kind' => 'hard', 'soft_count' => 0, 'first_at' => 1000, 'last_at' => 1000, 'suppressed' => 1, 'campaign_id' => 3);
	$columns = pg_mail_bounce_columns($row, 'complaint', 'mailgun', array('campaign_id' => 8), 2000);
	pg_assert_same('complaint', $columns['kind']);
	pg_assert_same(8, $columns['campaign_id']);

	// A soft bounce on a cleared hard record starts its own count.
	$row = array('kind' => 'hard', 'soft_count' => 0, 'first_at' => 0, 'last_at' => 1000, 'suppressed' => 0);
	$columns = pg_mail_bounce_columns($row, 'soft', 'dsn', array('campaign_id' => 4), 2000);
	pg_assert_same('soft', $columns['kind']);
	pg_assert_same(0, $columns['suppressed']);
	pg_assert_same(4, $columns['campaign_id']);

	pg_assert_same(null, pg_mail_bounce_columns(null, 'later', 'dsn', array(), 1000));
	pg_assert_same("kind = 'hard', soft_count = '0'", pg_mail_bounce_set_sql(array('kind' => 'hard', 'soft_count' => 0)));
}

// Two first reports of one address: the second is added to the row the first
// made, never written over it (a soft bounce read before the hard one was
// stored lifted the hard block).
function test_mail_bounce_hunt_first_insert_race()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail_bounces.php');
	$start = strpos($source, 'function pg_mail_bounce_record(');
	$body = substr($source, $start, strpos($source, 'function pg_mail_bounce_columns(') - $start);

	pg_assert_true(strpos($body, 'INSERT IGNORE INTO mail_bounces') !== false);
	pg_assert_false(strpos($body, 'ON DUPLICATE KEY UPDATE') !== false);
	pg_assert_true(strpos($body, 'mysqli_affected_rows(db::$con) < 1') !== false);
}
