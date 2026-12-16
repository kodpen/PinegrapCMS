<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily re-seal (pg_reseal_daily() in includes/fn/reseal.php):
 * with the key unchanged a value in an older sealed form is sealed again in
 * the authenticated form, one already in it is left alone, the run picks
 * only older forms, keeps its place between runs and stops once a whole
 * pass sealed nothing again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * An "iv" value in the older AES-256-CBC shape: "<cipher>:<iv>".
 *
 * @param string $plain
 * @param string $key
 * @return string
 */
function reseal_daily_test_old_iv($plain, $key)
{
	$iv = random_bytes(16);

	return base64_encode(openssl_encrypt($plain, 'aes-256-cbc', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv)) . ':' . base64_encode($iv);
}

// With the key unchanged, an older value of every kind is sealed again in
// the authenticated form and still opens with the same key.
function test_reseal_daily_same_key_moves_older_forms()
{
	$iv_result = pg_reseal_value(array('kind' => 'iv'), reseal_daily_test_old_iv('token-1', 'k'), '', 'k', 'k');

	pg_assert_same('done', $iv_result['status'], 'iv');
	pg_assert_same('token-1', pg_sealed_value_open($iv_result['value'], 'k'));

	$json_result = pg_reseal_value(array('kind' => 'iv', 'json' => true), reseal_daily_test_old_iv('{"a":1}', 'k'), '', 'k', 'k');

	pg_assert_same('done', $json_result['status'], 'iv json');

	$iv = random_bytes(16);
	$card = 'pgc1:' . base64_encode($iv . openssl_encrypt('4111111111111111', 'aes-256-cbc', hash('sha256', 'k', true), OPENSSL_RAW_DATA, $iv));
	$card_result = pg_reseal_value(array('kind' => 'card'), $card, '', 'k', 'k');

	pg_assert_same('done', $card_result['status'], 'card');
	pg_assert_same('4111111111111111', decrypt_credit_card_number($card_result['value'], 'k'));

	$connect_result = pg_reseal_value(array('kind' => 'connect'), reseal_daily_test_old_iv('{"token":"t"}', 'k'), '', 'k', 'k');

	pg_assert_same('done', $connect_result['status'], 'connect');
	pg_assert_same(array('token' => 't'), pg_connect_unseal($connect_result['value'], 'k'));

	$wrong = pg_reseal_value(array('kind' => 'connect'), reseal_daily_test_old_iv('{"token":"t"}', 'other'), '', 'k', 'k');

	pg_assert_same('skipped', $wrong['status'], 'a value that does not open is left as it is');
}

// With the key unchanged, a value already in the authenticated form is left
// alone, so a pass that finds only those seals nothing again.
function test_reseal_daily_same_key_leaves_the_new_form()
{
	$parts = encrypt_string_with_iv('token-1', 'k');

	pg_assert_same('skipped', pg_reseal_value(array('kind' => 'iv'), $parts[0] . ':' . $parts[1], '', 'k', 'k')['status'], 'iv');
	pg_assert_same('skipped', pg_reseal_value(array('kind' => 'card'), encrypt_credit_card_number('4111111111111111', 'k'), '', 'k', 'k')['status'], 'card');
	pg_assert_same('skipped', pg_reseal_value(array('kind' => 'connect'), pg_connect_seal(array('t' => 1), 'k'), '', 'k', 'k')['status'], 'connect');
	pg_assert_same('skipped', pg_reseal_value(array('kind' => 'gateway', 'width' => 100), pg_gateway_secret_seal('s', 'k'), '', 'k', 'k')['status'], 'gateway');

	$json = json_encode(array('secret' => pg_connect_seal(array('t' => 1), 'k')));

	pg_assert_same('skipped', pg_reseal_value(array('kind' => 'connect', 'fields' => array('secret')), $json, '', 'k', 'k')['status'], 'a JSON field');
}

// The daily run picks only values not yet in the authenticated form; a JSON
// column with sealed values inside is read whole.
function test_reseal_daily_entry_picks_older_forms()
{
	$entry = pg_reseal_daily_entry(array('table' => 'orders', 'column' => 'card_number', 'key' => 'id', 'where' => "(card_number != '')"));

	pg_assert_same("((card_number != '')) AND (card_number NOT LIKE 'pgenc2:%')", $entry['where']);

	$fields = array('table' => 'config_text', 'column' => 'value', 'key' => 'name', 'where' => "name = 'ap_keys'", 'fields' => array('private'));

	pg_assert_same($fields, pg_reseal_daily_entry($fields));
}

function test_reseal_daily_state_and_due()
{
	$empty = pg_reseal_daily_state('');

	pg_assert_same(array('entry' => 0, 'after' => '', 'resealed' => 0, 'failed' => 0, 'day' => '', 'finished' => false), $empty);
	pg_assert_same($empty, pg_reseal_daily_state('not json'));
	pg_assert_true(pg_reseal_daily_due($empty, '2026-12-16'));
	pg_assert_false(pg_reseal_daily_due(array('day' => '2026-12-16') + $empty, '2026-12-16'), 'once a day');
	pg_assert_false(pg_reseal_daily_due(array('finished' => true) + $empty, '2026-12-17'), 'finished');

	$state = pg_reseal_daily_state(json_encode(array('entry' => 3, 'after' => '17', 'resealed' => 2, 'failed' => 0, 'day' => '2026-12-15', 'finished' => false)));

	pg_assert_same(3, $state['entry']);
	pg_assert_same('17', $state['after']);
}

// A full page stays on its entry after the last key read; anything else
// moves on. Past the last entry a pass that sealed nothing again and failed
// nowhere is the end; otherwise a new pass starts on the next run.
function test_reseal_daily_advance()
{
	$state = pg_reseal_daily_state('');

	$next = pg_reseal_daily_advance($state, 5, true, '42', array('done' => 3, 'skipped' => 1, 'failed' => 0));

	pg_assert_same(0, $next['entry'], 'a full page stays');
	pg_assert_same('42', $next['after']);
	pg_assert_same(3, $next['resealed']);

	$next = pg_reseal_daily_advance($next, 5, false, '50', array('done' => 1));

	pg_assert_same(1, $next['entry'], 'moves on');
	pg_assert_same('', $next['after']);
	pg_assert_same(4, $next['resealed']);

	$last = array('entry' => 4, 'resealed' => 4) + $next;
	$wrapped = pg_reseal_daily_advance($last, 5, false, '', array());

	pg_assert_same(0, $wrapped['entry'], 'a new pass');
	pg_assert_same(0, $wrapped['resealed']);
	pg_assert_false($wrapped['finished']);

	$clean = pg_reseal_daily_advance(array('entry' => 4, 'resealed' => 0, 'failed' => 0) + $next, 5, false, '', array('skipped' => 2));

	pg_assert_true($clean['finished'], 'a pass that sealed nothing again ends it');

	$failed = pg_reseal_daily_advance(array('entry' => 4, 'resealed' => 0, 'failed' => 1) + $next, 5, false, '', array());

	pg_assert_false($failed['finished'], 'a failed write is tried again in the next pass');
}

// The general job runs the pass in a part of its own.
function test_reseal_daily_in_the_general_job()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_contains("pg_job_part('reseal_daily');", $job);
	pg_assert_contains('pg_reseal_daily()', $job);
}
