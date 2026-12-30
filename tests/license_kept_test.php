<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a licence confirmed before while the licence server does not
 * answer (includes/fn/output.php): pg_license_state_kept() keeps it until its
 * last day and nothing else, pg_license_check_due() asks again after 15
 * minutes, and license_check() draws the card from the kept state.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A licence the Kodpen API confirmed, as the session holds it.
function license_kept_test_state($change = array())
{
	return array_merge(array(
		'status' => 'success', 'error_code' => '', 'countdown' => 200, 'expiration_date_formatted' => new DateTime('2027-03-10'),
		'type' => 'enterprise', 'sites_used' => 3, 'sites_total' => 5, 'source' => 'v1', 'last_check' => 1000000,
	), $change);
}

// license_check() on a state, in a process of its own; null when PHP cannot
// be started again.
function license_kept_test_run($change = array(), $key = 'ABCD2345EFGH6789')
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$state = array_merge(license_kept_test_state(), array('ends' => 200, 'age' => 43201), $change);
	unset($state['expiration_date_formatted'], $state['last_check']);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/license_check_run.php') . ' ' . escapeshellarg($key)
		. ' ' . escapeshellarg((string) json_encode($state)) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_same('', trim($parts[0]), 'no PHP message');
	pg_assert_true(is_array($result), 'the run gave a result');

	return is_array($result) ? $result : null;
}

function test_license_kept_until_the_last_day()
{
	$kept = pg_license_state_kept(license_kept_test_state(), '', new DateTime('2027-03-01'));

	pg_assert_same('success', $kept['status'], 'still confirmed');
	pg_assert_same('2027-03-10', $kept['expiration_date_formatted']->format('Y-m-d'), 'its end date');
	pg_assert_same(9, $kept['countdown'], 'the days left are counted from today');
	pg_assert_same(array('enterprise', 3, 5), array($kept['type'], $kept['sites_used'], $kept['sites_total']), 'type and site rights');
	pg_assert_true($kept['kept'], 'marked as kept');
	pg_assert_false(isset($kept['last_check']), 'the time of the attempt is not put back');

	$last_day = pg_license_state_kept(license_kept_test_state(), '', new DateTime('2027-03-10'));
	pg_assert_same(0, $last_day['countdown'], 'the last day itself');
	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(), '', new DateTime('2027-03-11')), 'the day after');
}

function test_license_kept_only_without_an_answer()
{
	$today = new DateTime('2027-03-01');

	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(), 'error', $today), 'a refusal replaces it');
	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(), 'success', $today), 'a new answer replaces it');
}

function test_license_kept_only_from_a_confirmed_state()
{
	$today = new DateTime('2027-03-01');

	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(array('status' => 'error', 'error_code' => 'suspended')), '', $today), 'a refusal');
	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(array('status' => '')), '', $today), 'no answer before either');
	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(array('source' => null)), '', $today), 'the old server');
	pg_assert_same(null, pg_license_state_kept(license_kept_test_state(array('expiration_date_formatted' => '')), '', $today), 'no end date');
	pg_assert_same(null, pg_license_state_kept(array(), '', $today), 'an empty state');
	pg_assert_same(null, pg_license_state_kept(null, '', $today), 'no state');
}

function test_license_kept_state_is_asked_again_after_fifteen_minutes()
{
	pg_assert_false(pg_license_check_due(false, 'success', 1000000, 1000000 + 899, true), 'just before the wait ends');
	pg_assert_true(pg_license_check_due(false, 'success', 1000000, 1000000 + 900, true), 'the wait is over');
	pg_assert_false(pg_license_check_due(false, 'success', 1000000, 1000000 + 900, false), 'an answered check is trusted longer');
}

function test_license_kept_card_stays_active()
{
	$run = license_kept_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_true($run['asked'], 'the server was asked');
	pg_assert_contains('Pinegrap ' . lang('Enterprise') . ' · ' . lang('Active'), $run['bar'], 'type and state on the row');
	pg_assert_contains('3 / 5', $run['bar'], 'the site rights');
	pg_assert_same(false, strpos($run['bar'], lang('Unavailable')), 'no technical failure');
	pg_assert_same('success', $run['badge'], 'the avatar dot');
	pg_assert_true($run['state']['kept'], 'marked for the short wait');
}

function test_license_kept_card_asks_again_and_keeps_again()
{
	$early = license_kept_test_run(array('kept' => true, 'age' => 600));
	$late = license_kept_test_run(array('kept' => true, 'age' => 901));

	if (($early === null) || ($late === null)) {
		return;
	}

	pg_assert_false($early['asked'], 'inside the 15 minutes');
	pg_assert_true($late['asked'], 'after the 15 minutes');
	pg_assert_same('success', $late['state']['status'], 'kept a second time');
	pg_assert_true($late['state']['kept'], 'still marked');
}

function test_license_kept_card_drops_what_is_not_confirmed()
{
	$ended = license_kept_test_run(array('ends' => -1));
	$old = license_kept_test_run(array('source' => null));
	$refused = license_kept_test_run(array(), 'not a key');

	if (($ended === null) || ($old === null) || ($refused === null)) {
		return;
	}

	pg_assert_contains(lang('Unavailable'), $ended['bar'], 'an ended licence');
	pg_assert_contains(lang('Unavailable'), $old['bar'], 'the old server\'s state');
	pg_assert_same('no_match', $refused['state']['error_code'], 'a refusal replaces the licence');
	pg_assert_contains(lang('Invalid'), $refused['bar'], 'the refusal is shown');
	pg_assert_true(empty($refused['state']['kept']), 'and is not marked as kept');
}

// The licence check with the Site keeper's field: a body the server cannot
// take is asked again without the field and is never a refused licence.
function test_license_kept_field_the_server_cannot_take()
{
	$problem = function ($status, $code) {
		return array('status' => $status, 'errno' => 0, 'content_type' => 'application/problem+json', 'body' => json_encode(array('code' => $code)));
	};
	$good = array('status' => 200, 'errno' => 0, 'content_type' => 'application/json', 'body' => json_encode(array('license' => array('status' => 'active',
		'valid_until' => '2027-03-10', 'type' => 'premium', 'sites' => array('used' => 1, 'total' => 5)))));
	$run = function ($answers, $keeper) {
		$sent = array();
		$asked = pg_license_verify_ask(function ($field) use (&$sent, &$answers) {
			$sent[] = $field;

			return array_shift($answers);
		}, $keeper);
		$map = pg_license_map_v1($asked['answer']);

		return array($sent, $asked['taken'], $map['status'], $map['error_code']);
	};
	$field = array('active' => true, 'runs' => 1, 'notify' => array('a@shop.example'));

	pg_assert_same(array(array($field), true, 'success', ''), $run(array($good), $field), 'taken');

	foreach (array(400 => 'invalid_request', 413 => 'invalid_license', 422 => 'access_blocked') as $status => $code) {
		pg_assert_same(array(array($field, null), false, 'success', ''), $run(array($problem($status, $code), $good), $field), $status . ': asked without the field');
		pg_assert_same(array(array($field, null), false, '', ''), $run(array($problem($status, $code), $problem($status, $code)), $field), $status . ' twice: no answer, no refusal');
		pg_assert_same(array(array(null), false, '', ''), $run(array($problem($status, $code)), null), $status . ' without the field: asked once');
	}

	foreach (array(429, 500, 503) as $status) {
		pg_assert_same(array(array($field), false, '', ''), $run(array($problem($status, 'invalid_license')), $field), $status . ': asked later');
	}

	// A real refusal stays one, and is not asked twice.
	pg_assert_same(array(array($field), false, 'error', 'no_match'), $run(array($problem(401, 'invalid_license')), $field));
	pg_assert_same(array(array($field), false, 'error', 'seats_full'), $run(array($problem(403, 'seats_full')), $field));
	pg_assert_same(array(array($field), false, 'error', 'access_blocked'), $run(array($problem(403, 'access_blocked')), $field));
}

// What a turned switch, a pause and a removal of the Site keeper leave: the
// licence is asked again at once, and stays when no answer comes.
function test_license_kept_when_the_keeper_asks_for_a_check()
{
	$run = license_kept_test_run(array('last_check' => 0, 'age' => time()));

	if ($run === null) {
		return;
	}

	pg_assert_true($run['asked'], 'asked at once');
	pg_assert_same(array('success', true), array($run['state']['status'], $run['state']['kept']), 'the licence stays');

	foreach (array('/includes/fn/site_keeper_heartbeat.php', '/includes/workspace/site_keeper.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains("\$_SESSION['software']['settings']['license']['last_check'] = 0;", $source, $file);
		pg_assert_false(strpos($source, "unset(\$_SESSION['software']['settings']['license'])"), $file . ' keeps the licence');
	}
}
