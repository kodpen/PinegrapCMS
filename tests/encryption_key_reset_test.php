<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Encryption Key card's list of sealed values a key reset
 * leaves unreadable: each area counts only non-empty sealed values, empty
 * areas drop out and the order is fixed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_encryption_key_reset_counts_every_area_in_order()
{
	$counts = pg_encryption_key_reset_counts(array(
		'connect_accounts'     => 2,
		'connect_apps'         => 3,
		'marketplace_accounts' => 1,
		'edoc_providers'       => 1,
		'mfa_keys'             => 4,
		'config'               => array(
			'parasut_credentials_enc'    => 'abc:def',
			'backup_remote_settings'     => 'abc:def',
			'oauth_google_client_secret' => 'abc',
			'product_feeds'              => json_encode(array('formats' => array(
				'google' => array('token_secret' => 'a:b'),
				'meta'   => array('token_secret' => 'c:d'),
				'tiktok' => array('token_secret' => ''),
			))),
		),
	));

	pg_assert_same(array(
		'connect'       => 5,
		'marketplace'   => 1,
		'edoc'          => 1,
		'parasut'       => 1,
		'backup'        => 1,
		'product_feeds' => 2,
		'google'        => 1,
		'mfa'           => 4,
	), $counts);
}

function test_encryption_key_reset_counts_drop_empty_areas()
{
	pg_assert_same(array(), pg_encryption_key_reset_counts(array()));

	pg_assert_same(array('mfa' => 1), pg_encryption_key_reset_counts(array(
		'connect_accounts' => 0,
		'mfa_keys'         => '1',
		'config'           => array(
			'parasut_credentials_enc'    => '',
			'backup_remote_settings'     => '  ',
			'oauth_google_client_secret' => null,
			'product_feeds'              => 'not json',
		),
	)));
}

function test_encryption_key_reset_product_feed_tokens_ignore_bad_shapes()
{
	pg_assert_same(0, pg_encryption_key_reset_feed_tokens(''));
	pg_assert_same(0, pg_encryption_key_reset_feed_tokens('{"formats":"x"}'));
	pg_assert_same(1, pg_encryption_key_reset_feed_tokens('{"formats":{"a":{"token_secret":"x:y"},"b":"bad","c":{"token_secret":["x"]}}}'));
}

function test_encryption_key_reset_counts_signed_in_devices_last()
{
	pg_assert_same(array('mfa' => 1, 'devices' => 3), pg_encryption_key_reset_counts(array(
		'devices'  => 3,
		'mfa_keys' => 1,
	)));
}

function test_encryption_key_reset_carried_areas_from_registry()
{
	pg_assert_same(array('cards', 'gateway', 'mfa'), pg_encryption_key_reset_carried_areas(array(
		array('area' => 'cards'),
		array('area' => 'gateway'),
		array('area' => 'gateway'),
		array('area' => 'mfa'),
		array('table' => 'no_area'),
		'not an entry',
	)));
}

function test_encryption_key_reset_split_by_registry()
{
	$counts = array('connect' => 2, 'parasut' => 1, 'mfa' => 4, 'devices' => 3);

	// Before the module entries: everything but the cards is lost.
	pg_assert_same(array(
		'resealed' => array(),
		'lost'     => $counts,
	), pg_encryption_key_reset_split($counts, array('cards', 'gateway')));

	// With the entries: only the devices stay in the confirmed list, even
	// when an entry were to name their area.
	pg_assert_same(array(
		'resealed' => array('connect' => 2, 'parasut' => 1, 'mfa' => 4),
		'lost'     => array('devices' => 3),
	), pg_encryption_key_reset_split($counts, array('cards', 'gateway', 'connect', 'parasut', 'mfa', 'devices')));

	pg_assert_same(array('resealed' => array(), 'lost' => array()), pg_encryption_key_reset_split(array(), array('cards')));
}

function test_encryption_key_reset_summary_lines()
{
	$summary = pg_encryption_key_reset_summary(array(
		'cards'   => array('done' => 12, 'skipped' => 1, 'failed' => 0),
		'gateway' => array('done' => 0, 'skipped' => 0, 'failed' => 0),
		'mfa'     => array('done' => 3, 'skipped' => 0, 'failed' => 2),
		'other'   => array('done' => 1, 'skipped' => 0, 'failed' => 0),
		'bad'     => 'x',
	), array('cards' => 'Cards', 'gateway' => 'Gateway', 'mfa' => 'Keys'));

	pg_assert_same(array(
		'done'   => array('Cards: 12', 'Keys: 3', 'other: 1'),
		'failed' => array('Keys: 2'),
	), $summary);
}

// The new key replaces only the ENCRYPTION_KEY define: another define that
// holds the same text keeps it, a key with a quote (written escaped) or an
// empty key is still found, and a file without the define gets one. A file
// where the define cannot be found for sure gives '' so nothing is written.
function test_encryption_key_config_content_replaces_only_the_define()
{
	$file = "<?php\r\ndefine('DB_DATABASE', 'pinegrap');\r\ndefine('DB_PASSWORD', 'xpinegrapx');\r\ndefine('ENCRYPTION_KEY', 'pinegrap'); // DO NOT MODIFY OR SHARE\r\n";
	$new = pg_encryption_key_config_content($file, 'pinegrap', 'NEWKEY123', true);

	pg_assert_contains("define('DB_DATABASE', 'pinegrap');", $new);
	pg_assert_contains("define('DB_PASSWORD', 'xpinegrapx');", $new);
	pg_assert_contains("define('ENCRYPTION_KEY', 'NEWKEY123'); // DO NOT MODIFY OR SHARE", $new);

	$quoted = "<?php\ndefine('ENCRYPTION_KEY', " . pg_config_php_string("it's\\key") . ");\n";
	pg_assert_contains("define('ENCRYPTION_KEY', 'NEWKEY123');", pg_encryption_key_config_content($quoted, "it's\\key", 'NEWKEY123', true));

	$empty = "<?php\ndefine('ENCRYPTION_KEY', '');\n";
	pg_assert_contains("define('ENCRYPTION_KEY', 'NEWKEY123');", pg_encryption_key_config_content($empty, '', 'NEWKEY123', true));

	$none = "<?php\ndefine('DB_HOST', 'localhost');\n";
	pg_assert_contains("define('ENCRYPTION_KEY', 'NEWKEY123'); // DO NOT MODIFY OR SHARE", pg_encryption_key_config_content($none, '', 'NEWKEY123', false));

	$double = "<?php\ndefine(\"ENCRYPTION_KEY\", \"oldkey77\");\n";
	pg_assert_contains('define("ENCRYPTION_KEY", "NEWKEY123");', pg_encryption_key_config_content($double, 'oldkey77', 'NEWKEY123', true));

	// Defined somewhere the file does not show, or twice: nothing is written.
	pg_assert_same('', pg_encryption_key_config_content("<?php\ndefine('DB_HOST', 'h');\n", 'oldkey77', 'NEWKEY123', true));
	pg_assert_same('', pg_encryption_key_config_content("<?php\ndefine(\"ENCRYPTION_KEY\", \"ab\");\ndefine('DB_NAME', 'ab');\n", 'ab', 'NEWKEY123', true));

	// The save builds the file with it, never with a replace over the file.
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php');
	pg_assert_contains('pg_encryption_key_config_content(', $save);
	pg_assert_false(strpos($save, 'str_replace($old_encryption_key') !== false);
}

// API application secrets and OAuth client secrets are stored as HMACs keyed
// with the key (api_secret_hash()): a reset breaks every one of them, as it
// does the signed-in devices. They were not counted, so a site with API
// applications and no live device was reset without the confirmation box and
// every integration stopped signing in.
function test_encryption_key_reset_counts_api_secrets_as_lost()
{
	$counts = pg_encryption_key_reset_counts(array(
		'devices'       => 3,
		'oauth_clients' => 1,
		'api_apps'      => 2,
		'mfa_keys'      => 1,
	));

	pg_assert_same(array('mfa' => 1, 'api_apps' => 2, 'oauth_clients' => 1, 'devices' => 3), $counts);

	$split = pg_encryption_key_reset_split($counts, pg_encryption_key_reset_carried_areas(pg_reseal_registry()));
	pg_assert_same(array('api_apps' => 2, 'oauth_clients' => 1, 'devices' => 3), $split['lost']);

	$labels = pg_encryption_key_reset_labels();
	pg_assert_true(isset($labels['api_apps']), 'api_apps label');
	pg_assert_true(isset($labels['oauth_clients']), 'oauth_clients label');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
	$reader = substr($source, (int) strpos($source, 'function pg_encryption_key_reset_source('));
	pg_assert_contains('api_apps', $reader);
	pg_assert_contains('oauth_clients', $reader);
}

// The key config.php holds now, read from its single-quoted define; null
// when the file does not show it in that shape once.
function test_encryption_key_config_key()
{
	pg_assert_same('K1', pg_encryption_key_config_key("<?php\ndefine('ENCRYPTION_KEY', 'K1'); // DO NOT MODIFY OR SHARE\n"));
	pg_assert_same("it's\\key", pg_encryption_key_config_key("<?php\ndefine('ENCRYPTION_KEY', " . pg_config_php_string("it's\\key") . ");\n"));
	pg_assert_same('', pg_encryption_key_config_key("<?php\ndefine('ENCRYPTION_KEY', '');\n"));
	pg_assert_same(null, pg_encryption_key_config_key("<?php\ndefine(\"ENCRYPTION_KEY\", \"K1\");\n"));
	pg_assert_same(null, pg_encryption_key_config_key("<?php\ndefine('DB_HOST', 'h');\n"));
}

// Two resets at once (a save sent twice): the second request started with
// the old key, but the first had already written its new key and sealed
// values with it. Writing a third key over it left every value the first run
// had reached under a key that existed nowhere. A file that holds another
// key than the one the request runs with is not written.
function test_encryption_key_config_content_refuses_a_key_changed_meanwhile()
{
	$file = "<?php\ndefine('ENCRYPTION_KEY', 'FIRSTRUN1'); // DO NOT MODIFY OR SHARE\n";

	pg_assert_same('', pg_encryption_key_config_content($file, 'OLDKEY00', 'SECONDRUN', true));
	pg_assert_contains("define('ENCRYPTION_KEY', 'SECONDRUN');", pg_encryption_key_config_content($file, 'FIRSTRUN1', 'SECONDRUN', true));

	// The save runs one reset at a time and says why it stopped.
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php');
	pg_assert_contains('GET_LOCK', $save);
	pg_assert_contains('pg_encryption_key_config_key(', $save);
}

// eBay's account deletion verification token is an HMAC of the key
// (pg_ebay_deletion_token()), entered once in eBay's developer program. A
// reset changes it; eBay's next check of the address then fails and the
// production keyset can be held back. The card names it with the losses.
function test_encryption_key_reset_counts_the_ebay_deletion_token_as_lost()
{
	$counts = pg_encryption_key_reset_counts(array('ebay_apps' => 1, 'devices' => 2));

	pg_assert_same(array('ebay_deletion' => 1, 'devices' => 2), $counts);
	pg_assert_same($counts, pg_encryption_key_reset_split($counts, pg_encryption_key_reset_carried_areas(pg_reseal_registry()))['lost']);
	pg_assert_true(isset(pg_encryption_key_reset_labels()['ebay_deletion']), 'label');

	// One production application at most; a sandbox one is not asked for it.
	pg_assert_same(array('ebay_deletion' => 1), pg_encryption_key_reset_counts(array('ebay_apps' => 3)));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
	$reader = substr($source, (int) strpos($source, 'function pg_encryption_key_reset_source('));
	pg_assert_contains("provider = 'ebay'", $reader);
}

// A person's calendar address (ws_holiday_feeds.url with a user_id) is sealed
// with the key and left out of the re-seal on purpose: after a reset it reads
// empty and is added again. The card names it with the losses.
function test_encryption_key_reset_counts_personal_calendars_as_lost()
{
	$counts = pg_encryption_key_reset_counts(array('personal_calendars' => 4, 'mfa_keys' => 1));

	pg_assert_same(array('mfa' => 1, 'personal_calendars' => 4), $counts);
	pg_assert_same(array('personal_calendars' => 4), pg_encryption_key_reset_split($counts, pg_encryption_key_reset_carried_areas(pg_reseal_registry()))['lost']);
	pg_assert_true(isset(pg_encryption_key_reset_labels()['personal_calendars']), 'label');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
	$reader = substr($source, (int) strpos($source, 'function pg_encryption_key_reset_source('));
	pg_assert_contains('ws_holiday_feeds', $reader);
}

// Runs pg_encryption_key_reset_write() with every step noted; a step named in
// $refused answers false.
function encryption_key_reset_test_write($own, array $refused = array())
{
	$calls = array();
	$io = array();

	foreach (array('keep', 'begin', 'remake', 'write', 'commit', 'rollback', 'kept') as $step) {
		$io[$step] = function () use (&$calls, $step, $refused) {
			$calls[] = $step;

			return !in_array($step, $refused, true);
		};
	}

	return array(pg_encryption_key_reset_write($own, $io), $calls);
}

function test_encryption_key_reset_links_and_key_are_written_together()
{
	pg_assert_same(array('written', array('keep', 'begin', 'remake', 'write', 'commit', 'kept')), encryption_key_reset_test_write(true));
	pg_assert_same(array('unwritable', array('keep', 'begin', 'remake', 'write', 'rollback')), encryption_key_reset_test_write(true, array('write')), 'no hash made with a key that is not on disk');
	pg_assert_same(array('failed', array('keep', 'begin', 'remake', 'rollback')), encryption_key_reset_test_write(true, array('remake')), 'no key where the hashes did not follow');
	pg_assert_same(array('failed', array('keep', 'begin')), encryption_key_reset_test_write(true, array('begin')));
	pg_assert_same(array('written', array('keep', 'begin', 'remake', 'write', 'commit', 'remake', 'kept')), encryption_key_reset_test_write(true, array('commit')), 'the key is on disk: the hashes are made once more');
}

function test_encryption_key_reset_without_an_own_key_makes_the_links_first()
{
	pg_assert_same(array('written', array('keep', 'remake', 'write', 'kept')), encryption_key_reset_test_write(false));
	pg_assert_same(array('unwritable', array('keep', 'remake', 'write')), encryption_key_reset_test_write(false, array('write')));
	pg_assert_same(array('failed', array('keep', 'remake')), encryption_key_reset_test_write(false, array('remake')));
}

function test_encryption_key_reset_writes_no_key_where_the_old_one_was_not_kept()
{
	foreach (array(true, false) as $own) {
		pg_assert_same(array('unkept', array('keep')), encryption_key_reset_test_write($own, array('keep')));
	}
}

function test_encryption_key_reset_counts_the_links_that_stop()
{
	$asked = array();
	$counts = pg_encryption_key_link_counts(1500, function ($table, $where) use (&$asked) {
		$asked[$table] = $where;

		return array('bookings' => '12', 'waiting_tickets' => '0', 'volunteers' => false, 'application_reviewers' => 2)[$table];
	});

	pg_assert_same(array('booking' => 12, 'juror' => 2), $counts, 'a kind with none is left out');
	pg_assert_same(array('bookings', 'waiting_tickets', 'volunteers', 'application_reviewers'), array_keys($asked));
	pg_assert_contains('end_at >= 1500', $asked['bookings']);
	pg_assert_contains("manage_token <> ''", $asked['bookings']);
	pg_assert_contains("status IN ('requested', 'confirmed')", $asked['bookings'], 'a cancelled booking has no link to lose');
	pg_assert_contains('revoked_at = 0', $asked['application_reviewers']);
	pg_assert_contains("state <> 'left'", $asked['volunteers']);
}

function test_encryption_key_reset_names_only_the_links_there_are()
{
	pg_assert_same(array_keys(pg_encryption_key_link_kinds(0)), array_keys(pg_encryption_key_link_labels()), 'every kind has its words');
	pg_assert_same('', pg_encryption_key_link_text(array()));

	$text = pg_encryption_key_link_text(array('booking' => 12, 'juror' => 2));

	pg_assert_contains(lang('upcoming bookings') . ' (12), ' . lang('jurors invited') . ' (2)', $text);
	pg_assert_same(false, strpos($text, lang('people waiting now')));
}

// The box is asked for by the same read, in the form and in the save.
function test_encryption_key_reset_box_covers_the_links()
{
	foreach (array('prep.php', 'security.save.php') as $file) {
		pg_assert_contains('pg_encryption_key_link_counts(time())', file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/' . $file), $file);
	}
}
