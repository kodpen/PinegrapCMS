<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the key given for a backup (includes/fn/site_key_check.php): the
 * check value a backup carries, what a key is to a backup with and without
 * it, and that the key given is written nowhere but in config.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

function pg_test_site_key_sources()
{
	return array_merge(...array_map(function ($pattern) {
		return (array) glob(PG_FUNCTIONS_DIR . $pattern);
	}, array('/*.php', '/install/*.php', '/includes/*.php', '/includes/*/*.php')));
}

function test_site_key_check_knows_its_key_alone()
{
	$check = pg_site_key_check_make('the key', 10);

	pg_assert_same(true, pg_site_key_check_matches($check, 'the key'));
	pg_assert_same(false, pg_site_key_check_matches($check, 'the key '));
	pg_assert_same(false, pg_site_key_check_matches($check, ''));
	pg_assert_true($check !== pg_site_key_check_make('the key', 10), 'each value has its own salt');
	pg_assert_same('', pg_site_key_check_make(''), 'no key, no value');
}

function test_site_key_check_is_slow_and_a_token_of_nothing()
{
	$check = pg_site_key_check_make('short', PG_SITE_KEY_CHECK_ROUNDS, str_repeat('ab', 16));

	pg_assert_true(PG_SITE_KEY_CHECK_ROUNDS >= 300000, 'a short key costs a guess this much');
	pg_assert_same('v1:' . PG_SITE_KEY_CHECK_ROUNDS . ':' . str_repeat('ab', 16) . ':' . hash_pbkdf2('sha256', 'short', 'pinegrap-site-key-check-v1|' . str_repeat('ab', 16), PG_SITE_KEY_CHECK_ROUNDS, 64), $check);
	pg_assert_true(strpos($check, 'short') === false);

	// The label is written in no other file.
	$found = array();

	foreach (pg_test_site_key_sources() as $file) {
		if (strpos((string) file_get_contents($file), 'pinegrap-site-key-check') !== false) {
			$found[] = basename($file);
		}
	}

	pg_assert_same(array('site_key_check.php'), $found);
}

function test_site_key_check_a_value_it_cannot_read_says_nothing()
{
	foreach (array('', 'v2:10:x:y', 'v1:0:' . str_repeat('a', 32) . ':' . str_repeat('b', 64), 'v1:9999999:' . str_repeat('a', 32) . ':' . str_repeat('b', 64), "v1:10:" . str_repeat('a', 32) . ':' . str_repeat('b', 64) . "\n") as $check) {
		pg_assert_same(null, pg_site_key_check_matches($check, 'key'));
	}
}

function test_site_key_verdict()
{
	$check = pg_site_key_check_make('right', 10);

	pg_assert_same('same', pg_site_key_verdict($check, array(), 'right'));
	pg_assert_same('other', pg_site_key_verdict($check, array(pg_sealed_value_seal('x', 'wrong')), 'wrong'), 'the check value decides');

	// A backup from before the value: what it sealed answers.
	$sealed = array(pg_sealed_value_seal('x', 'stale'), pg_sealed_value_seal('y', 'right'));
	pg_assert_same('same', pg_site_key_verdict('', $sealed, 'right'));
	pg_assert_same('other', pg_site_key_verdict('', $sealed, 'wrong'));
	pg_assert_same('unknown', pg_site_key_verdict('', array(), 'right'));
	pg_assert_same('unknown', pg_site_key_verdict('', array('an older form'), 'right'), 'the older form has nothing to check with');
}

function test_site_key_posted_only_where_the_server_has_none()
{
	pg_assert_same('abc', pg_site_key_posted(array('backup_site_key' => " abc\n"), ''));
	pg_assert_same('', pg_site_key_posted(array('backup_site_key' => 'abc'), 'its own'), 'the server\'s key stays');
	pg_assert_same('', pg_site_key_posted(array('backup_site_key' => array('abc')), ''));
	pg_assert_same('', pg_site_key_posted(array(), ''));
}

function test_site_key_refusal_and_missing()
{
	pg_assert_same('', pg_site_key_refusal('', 'other'), 'none given: the site comes back without it');
	pg_assert_same('', pg_site_key_refusal('0123456789abcdef', 'same'));
	pg_assert_same('', pg_site_key_refusal('0123456789abcdef', 'unknown'), 'one that cannot be checked is used');

	$refusal = pg_site_key_refusal('0123456789abcdef', 'other');
	pg_assert_contains('not the encryption key of the site', $refusal);
	pg_assert_true(strpos($refusal, '0123456789abcdef') === false, 'the text does not repeat the key');

	pg_assert_same(true, pg_site_key_missing('', '', 'unknown'), 'no key at all');
	pg_assert_same(true, pg_site_key_missing('', 'another', 'other'), 'the server\'s own is not the backup\'s');
	pg_assert_same(false, pg_site_key_missing('', 'its own', 'same'));
	pg_assert_same(false, pg_site_key_missing('', 'its own', 'unknown'), 'an older backup put back over its site');
	pg_assert_same(false, pg_site_key_missing('given', '', 'same'));

	pg_assert_same(3, count(pg_site_key_missing_lines()));

	$lines = pg_site_key_missing_lines(2);
	pg_assert_same(4, count($lines), 'people with an authenticator app get a line');
	pg_assert_contains('recovery code', $lines[1], 'and the way in that still works');
}

// The installation keeps every posted field in the session.
function test_site_key_given_goes_into_no_session()
{
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$taken = strpos($installer, "unset(\$_POST['backup_site_key'], \$_REQUEST['backup_site_key']);");
	$kept = strpos($installer, 'add_fields_to_session(');
	pg_assert_true(($taken !== false) && ($kept !== false) && ($taken < $kept), 'taken out of the post first');

	pg_assert_same(2, substr_count($installer, '$install_site_key_post'), 'read in one place alone');
}

// The check comes while the site still has its own tables.
function test_site_key_is_checked_before_the_tables_change_places()
{
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$check = strpos($installer, 'pg_site_key_refusal($install_site_key, $install_site_key_verdict)');
	$swap = strpos($installer, 'pg_restore_swap($install_restore, get_tables())');
	pg_assert_true(($check !== false) && ($swap !== false) && ($check < $swap));
}

// Both roads that dump the database write the value first.
function test_site_key_check_is_renewed_by_every_dump()
{
	$roads = 0;

	foreach (pg_test_site_key_sources() as $file) {
		$source = (string) file_get_contents($file);
		$dumps = substr_count($source, 'new \Ifsnop\Mysqldump\Mysqldump(');

		if ($dumps > 0) {
			$roads += $dumps;
			pg_assert_same($dumps, substr_count($source, 'pg_site_key_check_renew();'), basename($file));
		}
	}

	pg_assert_same(2, $roads);
}

function test_site_key_lost_lines_name_only_what_there_is()
{
	pg_assert_same(3, count(pg_site_key_missing_lines()), 'a site without such things reads the three lines alone');
	pg_assert_same(array(), pg_site_key_lost_lines(array('marks' => array(), 'links' => array(), 'signatures' => 0, 'tickets' => false)));

	$lines = pg_site_key_missing_lines(0, array('marks' => array('API application secrets' => 2, 'Signed-in devices' => 1200), 'links' => array('volunteer' => 4), 'signatures' => 7, 'tickets' => true));

	pg_assert_same(7, count($lines));
	pg_assert_contains('API application secrets (2), Signed-in devices (1,200)', $lines[3]);
	pg_assert_contains('volunteers with a link (4)', $lines[4]);
	pg_assert_contains('The next message to each person carries a link that works.', $lines[4]);
	pg_assert_contains('7 signature(s)', $lines[5]);
	pg_assert_contains('still accepted at the door', $lines[6]);
}

// A seal from before the key was lost proves nothing; one made since, or on a site that never
// lost its key, still tells an edited record.
function test_site_key_seal_unknown_only_before_the_loss()
{
	pg_assert_true(pg_site_key_seal_unknown(1000, '2000'));
	pg_assert_false(pg_site_key_seal_unknown(2001, '2000'), 'sealed with the new key');
	pg_assert_false(pg_site_key_seal_unknown(1000, ''), 'the key was never lost');
	pg_assert_false(pg_site_key_seal_unknown(0, '2000'), 'a record without a time');
	pg_assert_false(pg_site_key_seal_unknown(1000, 'soon'));
}

// Without the link hashes made again, a volunteer's next message carries a link that opens
// nothing, and without a new tickets key a paid order gets no ticket.
function test_site_key_lost_is_mended_as_a_step_owed()
{
	$owed = pg_install_owed_new('', array(), 1, false, null, 1000);
	$owed['key_missing'] = true;

	pg_assert_same(array('lost_key'), pg_install_owed_pending($owed));

	$owed['key_missing'] = false;
	pg_assert_same(array(), pg_install_owed_pending($owed), 'the key is here');

	$mend = pg_test_function_source('pg_site_key_lost_mend', PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');

	pg_assert_contains("pg_encryption_key_links_remake('', \$key)", $mend);
	pg_assert_contains('pg_event_tickets_key_make(true, $key)', $mend);
	pg_assert_false(pg_site_key_lost_mend(''), 'nothing is made with no key');
}
