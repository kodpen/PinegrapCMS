<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a shop in the United States prints and ships: the paper its pages are
 * laid out on, the word for a state, the ZIP code of a delivery note, and the
 * territories that are countries of their own in the country list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/install_region.php';

function united_states_shop_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_united_states_shop_paper_follows_the_country()
{
	pg_assert_same(array('letter', 'letter', 'letter', 'letter'), array_map('pg_paper_size', array('US', 'us', 'CA', 'PR')));
	pg_assert_same(array('A4', 'A4', 'A4'), array_map('pg_paper_size', array('TR', 'DE', '')));
}

// A page named A4 in its own code is cut or scaled on Letter paper.
function test_united_states_shop_printed_pages_name_the_shops_paper()
{
	foreach (array('print_order.php', 'queue_poster.php', 'certificate.php', 'volunteer_certificate.php') as $path) {
		$source = united_states_shop_source($path);
		pg_assert_false((bool) preg_match('/@page[^}]*size:\s*A4/', $source), $path . ' names no paper of its own');
		pg_assert_true((bool) preg_match('/@page[^}]*size:[^}]*pg_paper_size\(\)/', $source), $path . ' takes the paper of the shop');
	}

	pg_assert_same(false, strpos(united_states_shop_source('assets/css/certificate.css'), 'size: A4'), 'the shared stylesheet names no paper');
	pg_assert_same(false, strpos(united_states_shop_source('includes/erp/document.php'), "'VE', 'CR'"), 'one list of the Letter countries');
}

function test_united_states_shop_carrier_scorecard_says_state()
{
	foreach (array('view_carrier_scorecard.php', 'includes/workspace/flow_anchors.php') as $path) {
		pg_assert_same(0, preg_match("/lang\\('Province'\\)/", united_states_shop_source($path)), $path . ' asks the word of the country');
	}

	pg_assert_same(array('State / Province', 'States / Provinces'), pg_address_state_words('US'));
	pg_assert_same(array('Province', 'Provinces'), pg_address_state_words('TR'));
}

// The country list holds Puerto Rico and the others beside the states of the
// United States with the same codes; both ways lead to the same zone.
function test_united_states_shop_territories_ship_as_countries_too()
{
	$data = pg_install_region_data('default');
	$zones = $data['zones'];
	$territories = array('AS', 'FM', 'GU', 'MH', 'MP', 'PR', 'PW', 'UM', 'VI');

	pg_assert_same(array(), array_values(array_diff($territories, $zones['us_territories']['countries'])), 'each in the zone of the territories');
	pg_assert_same(array(), array_values(array_intersect($territories, $zones['international']['countries'], $zones['us_domestic']['countries'])), 'and in no other');
	pg_assert_same(array('US'), array_keys($zones['us_territories']['states']), 'a territory chosen as a country has no states to match');
	pg_assert_same(array(), pg_install_region_problems($data));
}
