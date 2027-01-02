<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a consent push to İYS that is cut in the middle: the place it
 * reached is saved after each answered row, so the next run goes on from the
 * row it was at, and no row is passed over without an answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_iys_push_cut {

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

// The place saved, who İYS was told of, and the call the process ends in.
class run
{
	public static $place = 0;
	public static $told = array();
	public static $stop_at = 0;
	public static $outcome = 'cut';
}

function pg_iys_push_rows($after_id, $limit, $sms = false)
{
	$rows = array();

	for ($id = $after_id + 1; $id <= 4; $id++) {
		$rows[] = array('id' => (string) $id, 'channel' => 'email', 'source' => 'form', 'status' => 'granted', 'created_at' => 1800000000,
			'contact_id' => 0, 'email' => ($id === 3) ? '' : 'a' . $id . '@example.com', 'phone' => '', 'order_phone' => '');
	}

	return $rows;
}

function pg_iys_token($app) { return array('token' => 't', 'error' => ''); }
function pg_iys_consent_request($app, $token, $consent) { return $consent['recipient']; }
function pg_iys_state_save($state) { run::$place = $state['push_id']; }
function pg_db_guard_wait_back($seconds) { }
function pg_command_line() { return true; }
function pg_audit_fetch_by($table, $column, $value) { return array(); }
function pg_audit_record_many($action, $table, $before) { }
function db($sql) { return true; }

function pg_iys_call($recipient)
{
	run::$told[] = $recipient;

	if (count(run::$told) === run::$stop_at) {
		if (run::$outcome === 'cut') {
			throw new \DomainException('cut');
		}

		return array('outcome' => run::$outcome, 'error' => 'x');
	}

	return array('outcome' => 'ok', 'error' => '');
}

eval('namespace ' . __NAMESPACE__ . '; ' . \pg_test_function_source('pg_iys_push'));

function push($stop_at = 0, $outcome = 'cut')
{
	run::$told = array();
	run::$stop_at = $stop_at;
	run::$outcome = $outcome;

	try {
		return pg_iys_push(array('push_id' => run::$place, 'live' => true));
	} catch (\DomainException $cut) {
		return null;
	}
}

}

namespace {

function test_iys_push_cut_goes_on_from_the_row_it_was_at()
{
	pg_iys_push_cut\run::$place = 0;
	pg_iys_push_cut\push(2);
	pg_assert_same(1, pg_iys_push_cut\run::$place, 'the answered row is behind it');

	pg_iys_push_cut\push(1);
	pg_assert_same(array('a2@example.com'), pg_iys_push_cut\run::$told, 'the first is not told again, the cut one is');

	$result = pg_iys_push_cut\push();
	pg_assert_same(array('a2@example.com', 'a4@example.com'), pg_iys_push_cut\run::$told);
	pg_assert_same(array(4, 4, 1), array(pg_iys_push_cut\run::$place, $result['last_id'], $result['skipped']), 'a row without an address is passed over');
}

function test_iys_push_cut_refused_and_stopped_rows_as_before()
{
	pg_iys_push_cut\run::$place = 0;
	pg_assert_same(1, pg_iys_push_cut\push(2, 'refused')['rejected'], 'a refusal is passed over');
	pg_assert_same(4, pg_iys_push_cut\run::$place);

	pg_iys_push_cut\run::$place = 0;
	$result = pg_iys_push_cut\push(2, 'stop');
	pg_assert_same(array(1, 1), array(pg_iys_push_cut\run::$place, $result['last_id']), 'a stop keeps the place before its row');
}

}
