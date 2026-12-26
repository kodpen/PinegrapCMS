<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An address or map service that is slow holds only the request that asks it:
 * the session is let go before the call, so the visitor's Continue and the
 * operator's other tabs do not wait for it.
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

function address_service_session_test_store($asked, $id)
{
	return array('token' => 't', 'provider' => 'photon', 'items' => array($id => null), 'asked' => $asked);
}

function test_address_service_session_keeps_the_newest_list()
{
	$before = address_service_session_test_store(10.0, 'first');
	$older = address_service_session_test_store(11.0, 'older');
	$newer = address_service_session_test_store(12.0, 'newer');

	pg_assert_same($newer, pg_addr_store_settle($before, $before, $newer), 'a new list');
	pg_assert_same($newer, pg_addr_store_settle($newer, $before, $older), 'an earlier question answered later does not replace it');
	pg_assert_same($newer, pg_addr_store_settle($older, $before, $newer), 'a later one does');
	pg_assert_same($newer, pg_addr_store_settle($newer, $before, $before), 'no answer changes nothing');
	pg_assert_same($newer, pg_addr_store_settle(array(), array(), $newer), 'the first list');
}

function test_address_service_session_pick_drops_its_own_list()
{
	$before = address_service_session_test_store(10.0, 'first');
	$newer = address_service_session_test_store(12.0, 'newer');

	pg_assert_same(array(), pg_addr_store_settle($before, $before, array()), 'picked');
	pg_assert_same($newer, pg_addr_store_settle($newer, $before, array()), 'a list asked for since stays');
}

/**
 * One request to the page itself (tests/helpers/address_pages_run.php).
 *
 * @param string $case     suggest, fill, find, lookup or bulk
 * @param string $provider answers or silent
 * @return array|null status, error, answer, lock_free, written, log, session;
 *                    null when PHP cannot be started again
 */
function address_service_session_test_run($case, $provider = 'answers')
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/address_pages_run.php') . ' ' . escapeshellarg($case) . ' ' . escapeshellarg($provider) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_true(is_array($result), $case . ' ran: ' . $parts[0]);

	if (!is_array($result)) {
		return null;
	}

	pg_assert_same('', $result['error'], $case . ': no fatal error');
	pg_assert_same('', trim($parts[0]), $case . ': no warning');
	pg_assert_same(200, $result['status'], $case . ': status');
	pg_assert_same('untouched', $result['session']['software']['cart'] ?? null, $case . ': the rest of the session stays');

	return $result;
}

/**
 * The session was free each time the provider was asked, and what another
 * request wrote into it meanwhile is still there.
 */
function address_service_session_test_let_go($result, $calls, $case)
{
	pg_assert_same(array_fill(0, $calls, true), $result['lock_free'], $case . ': the lock is free while the provider is asked');
	pg_assert_same('kept', $result['session']['other_request'] ?? null, $case . ': the write of another request stays');
}

function test_address_service_session_suggestions_answer()
{
	if (($result = address_service_session_test_run('suggest')) === null) {
		return;
	}

	address_service_session_test_let_go($result, 1, 'suggest');
	pg_assert_same(true, $result['answer']['ok'] ?? null, 'ok');
	pg_assert_same(1, count($result['answer']['suggestions'] ?? array()), 'one suggestion');
	pg_assert_contains('Known Street', $result['answer']['suggestions'][0]['label'] ?? '', 'its label');

	// The list the next request picks from.
	$store = $result['session']['software']['address_suggest'];
	pg_assert_same(array($result['answer']['suggestions'][0]['id'] ?? ''), array_keys($store['items']), 'the new list is stored');
	pg_assert_same('provider-token', $store['token'], 'under the same provider session');
	pg_assert_true($store['asked'] > 1, 'with the time it was asked');
}

function test_address_service_session_silent_provider_gives_an_empty_list()
{
	if (($result = address_service_session_test_run('suggest', 'silent')) === null) {
		return;
	}

	address_service_session_test_let_go($result, 1, 'silent');
	pg_assert_same(array('ok' => false, 'suggestions' => array()), $result['answer'], 'no suggestions, not an error');
	pg_assert_same(array('a1'), array_keys($result['session']['software']['address_suggest']['items']), 'the list before stays');
}

function test_address_service_session_pick_fills_and_drops_the_list()
{
	if (($result = address_service_session_test_run('fill')) === null) {
		return;
	}

	pg_assert_same(true, $result['answer']['ok'] ?? null, 'ok');
	pg_assert_same('Picked Street 3', $result['answer']['boxes']['address_1'] ?? null, 'the street');
	pg_assert_false(isset($result['session']['software']['address_suggest']), 'the list is dropped from the stored session');
}

function test_address_service_session_map_search_answers()
{
	if (($result = address_service_session_test_run('find')) === null) {
		return;
	}

	address_service_session_test_let_go($result, 1, 'find');
	pg_assert_same(array('ok' => true, 'state' => 'found', 'lat' => 41.03, 'lng' => 28.98), $result['answer'], 'the point');

	$silent = address_service_session_test_run('find', 'silent');
	pg_assert_same(array('ok' => true, 'state' => 'error', 'lat' => null, 'lng' => null), $silent['answer'], 'a silent provider');
}

function test_address_service_session_record_coordinates_answer()
{
	if (($result = address_service_session_test_run('lookup')) === null) {
		return;
	}

	address_service_session_test_let_go($result, 1, 'lookup');
	pg_assert_same(array('found', '41.03', '28.98'), array($result['answer']['state'] ?? '', $result['answer']['lat'] ?? '', $result['answer']['lng'] ?? ''), 'the point');

	$silent = address_service_session_test_run('lookup', 'silent');
	pg_assert_same('error', $silent['answer']['state'] ?? null, 'a silent provider');
}

function test_address_service_session_bulk_report_is_written_back()
{
	if (($result = address_service_session_test_run('bulk')) === null) {
		return;
	}

	address_service_session_test_let_go($result, 2, 'bulk');
	pg_assert_same(array(1, 1, 0), array($result['answer']['found'] ?? null, count($result['answer']['not_found'] ?? array()), $result['answer']['left'] ?? null), 'found, not found, left');
	pg_assert_same(array(array('31', '2', '41.03'), array('31', '3', '28.98')), $result['written'], 'the coordinates of the record found');

	$software = $result['session']['software'];
	pg_assert_same(array(32), $software['place_map_skip'][5] ?? null, 'the record not found is not asked again');
	pg_assert_same(1, count($software['liveforms']['view_submitted_forms'][0]['notices'] ?? array()), 'the report waits above the list');
}

/**
 * The stand-in for init.php declares only what a page is given on a site, so
 * a function whose file the page has to load itself is missing in the runs
 * above too.
 */
function test_address_service_session_stand_in_gives_nothing_more()
{
	$stand_in = pg_test_read_source(__DIR__ . '/helpers/address_pages/init.php');
	$given = pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php') . pg_test_read_source(PG_FUNCTIONS_DIR . '/init.php');

	preg_match_all('/^function (\w+)\(/m', $stand_in, $declared);
	preg_match_all("~PG_FUNCTIONS_DIR \. '/(includes/fn/\w+\.php)'~", $stand_in, $loaded);

	$sources = '';

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'), array(PG_FUNCTIONS_DIR . '/includes/authentication.php')) as $file) {
		if (strpos($given, '/' . basename($file) . "'") !== false) {
			$sources .= pg_test_read_source($file);
		}
	}

	pg_assert_true((count($declared[1]) > 20) && (count($loaded[1]) === 4), 'the names are read');

	foreach ($declared[1] as $name) {
		pg_assert_true(preg_match('/^\s*function ' . $name . '\(/m', $sources) === 1, $name . ' is given on a site');
	}

	foreach ($loaded[1] as $file) {
		pg_assert_true(strpos($given, $file . "'") !== false, $file . ' is loaded on a site');
	}
}
