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

function test_address_service_session_is_let_go_before_the_call()
{
	foreach (array(
		'address_suggest.php'   => array('$held = pg_session_release();', "\$result = pg_addr_suggest("),
		'places.php'            => array('pg_session_release();', 'places_answer(pg_place_list_find('),
		'place_coordinates.php' => array('$held = pg_session_release();', '$summary = pg_place_map_bulk('),
	) as $file => $order) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$release = strpos($source, $order[0]);
		$call = strpos($source, $order[1]);

		pg_assert_true(($release !== false) && ($call !== false) && ($release < $call), $file);
	}

	$bulk = pg_test_read_source(PG_FUNCTIONS_DIR . '/place_coordinates.php');
	pg_assert_true(strpos($bulk, 'pg_session_settle($held);') > strpos($bulk, 'add_notice('), 'the bulk report is written back');
}
