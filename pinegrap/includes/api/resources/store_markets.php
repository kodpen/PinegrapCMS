<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Markets: the countries that share a currency and prices of their own, as
// the Markets screen lists them. Read only: a market decides what a whole
// country is charged, so it is made and changed in the panel. An integration
// reads the ids here that market_prices on the product routes takes.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// One market of pg_market_list(), its countries as {id, code, name}.
function api_store_market_present($market, $countries = array()) {

	return array(
		'id'        => (int)$market['id'],
		'name'      => (string)$market['name'],
		'currency'  => (string)$market['currency_code'],
		// How a converted price ends: none, whole or end99.
		'rounding'  => pg_market_rounding_code($market['rounding']),
		// Off, its countries buy at the shop's own prices; prices may still be
		// kept for it.
		'enabled'   => ((int)$market['enabled'] === 1),
		'countries' => $countries
	);

}

function api_store_market_schema() {

	return array(
		'id'        => 'integer',
		'name'      => 'string',
		'currency'  => 'string',
		'rounding'  => 'string',
		'enabled'   => 'boolean',
		'countries' => array(array('id' => 'integer', 'code' => 'string', 'name' => 'string'))
	);

}

// The markets as the route tells them: in the order given, each with its
// countries in the order of $countries; a country that is gone is left out.
// Pure.
function api_store_markets_rows($markets, $countries) {

	$out = array();

	foreach ($markets as $market) {

		$own = array();

		foreach ($countries as $country) {

			if (in_array((int)$country['id'], $market['countries'], true)) {

				$own[] = array('id' => (int)$country['id'], 'code' => (string)$country['code'], 'name' => (string)$country['name']);

			}

		}

		$out[] = api_store_market_present($market, $own);

	}

	return $out;

}

// GET /store/markets
function api_store_markets_list($params) {

	$markets = pg_market_list();

	$countries = empty($markets) ? array() : api_rows("SELECT id, code, name FROM countries ORDER BY name ASC, id ASC");

	$out = api_store_markets_rows($markets, $countries);

	api_ok_list($out, max(1, count($out)), null);

}
