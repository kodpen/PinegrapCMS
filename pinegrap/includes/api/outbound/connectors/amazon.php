<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Amazon as a marketplace connector, through the Selling Partner API. The
 * seller connects its private application's refresh token on Connections
 * (the amazon provider of connected accounts, purpose amazon), one
 * connection a region; a marketplace account holds no key of its own, only
 * the seller id (Seller Central's Merchant Token) and one marketplace, a
 * country. The region's endpoint and its connection follow from the
 * marketplace.
 *
 * test_credentials() reads the marketplaces the seller takes part in from
 * every region connected (getMarketplaceParticipations) and answers them as
 * data['choices'] for the account's marketplace select
 * (mp_account_choices_merge()). With a marketplace chosen it reads one of
 * the seller's listings there, which says whether the seller id is the
 * token's.
 *
 * Amazon has no category tree: its product types stand in for categories,
 * read by category_tree() from the account's marketplace as a flat list of
 * leaves and cached under one key a marketplace (category_key()). A type's
 * required attributes come from its JSON Schema (category_attributes()),
 * which Amazon answers as a link to download.
 *
 * The Amazon functions of their own (regions, marketplaces, the provider,
 * the parsers of these answers) are in includes/fn/amazon.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/amazon.php');

function mp_amazon_connector() {

	return array(
		'test_credentials'    => 'mp_amazon_test_credentials',
		'category_key'        => 'mp_amazon_category_key',
		'category_tree'       => 'mp_amazon_category_tree',
		'category_attributes' => 'mp_amazon_category_attributes'
	);

}

// The account's stored value of $field, trimmed.
function mp_amazon_credential($account, $field) {

	$credentials = (isset($account['credentials']) && is_array($account['credentials'])) ? $account['credentials'] : array();

	return (isset($credentials[$field]) && is_scalar($credentials[$field])) ? trim((string)$credentials[$field]) : '';

}

// The site's Amazon connections by region: region => connection id, the
// newest of a region first found.
function mp_amazon_connections() {

	$connections = array();

	foreach (pg_connect_accounts(array('provider' => 'amazon', 'user_id' => 0, 'purpose' => 'amazon')) as $row) {

		$region = pg_amazon_connection_region(isset($row['external_id']) ? $row['external_id'] : '');

		if (($region !== '') && !isset($connections[$region])) {

			$connections[$region] = (int)$row['id'];

		}

	}

	return $connections;

}

// A call to SP-API: function ($region, $path, $max_body = 1048576)
// answering array(ok, status, data, error), data always an array. The access token goes in
// x-amz-access-token; SP-API refuses an expired one with 403, so a renewed
// token is tried once. A region with no connection answers an error.
function mp_amazon_api_call() {

	$connections = mp_amazon_connections();

	return function ($region, $path, $max_body = 1048576) use ($connections) {

		if (!isset($connections[$region])) {

			return array('ok' => false, 'status' => -1, 'data' => array(), 'error' => lang('Connect an Amazon account on Connections first.'));

		}

		$result = array('ok' => false, 'status' => 0, 'data' => array(), 'error' => '');

		for ($attempt = 0; $attempt < 2; $attempt++) {

			$token = pg_connect_access_token($connections[$region], array(), $attempt > 0);

			if (!$token['ok']) {

				return array('ok' => false, 'status' => -1, 'data' => array(), 'error' => $token['error']);

			}

			$result = pg_amazon_get($token['token'], pg_amazon_endpoint($region) . $path, null, $max_body);

			if (!pg_amazon_token_expired($result)) {

				break;

			}

		}

		return $result;

	};

}

// The marketplaces the seller takes part in, read from each region in
// $regions, and with a marketplace chosen, one listing of the seller there.
// $call is mp_amazon_api_call()'s shape; tests pass recorded answers.
function mp_amazon_read_choices($regions, $seller_id, $marketplace, $call) {

	if (!pg_amazon_seller_id_valid($seller_id)) {

		return mp_error(lang('Enter the seller id: the Merchant Token in Seller Central under Settings › Account Info › Your Merchant Token.'));

	}

	$choices = array();
	$failed = null;

	foreach ($regions as $region) {

		$answer = call_user_func($call, $region, '/sellers/v1/marketplaceParticipations');

		if (!$answer['ok']) {

			$failed = ($failed === null) ? $answer : $failed;

			continue;

		}

		$choices += pg_amazon_marketplace_choices($answer['data']);

	}

	if (!$choices) {

		if ($failed !== null) {

			return mp_error(pg_amazon_error_text($failed), pg_amazon_retry($failed));

		}

		return mp_error(lang('Amazon names no marketplace the seller sells in for the regions connected.'));

	}

	if (($marketplace !== '') && isset($choices[$marketplace])) {

		$listing = call_user_func($call, pg_amazon_marketplace_region($marketplace),
			'/listings/2021-08-01/items/' . rawurlencode($seller_id) . '?marketplaceIds=' . rawurlencode($marketplace) . '&pageSize=1');

		if (!$listing['ok']) {

			return mp_error(pg_amazon_error_text($listing), pg_amazon_retry($listing));

		}

	}

	return mp_ok(array('choices' => array('marketplace' => $choices)));

}

// The connection to Amazon works, the seller's marketplaces are read and the
// seller id answers. $call replaces the calls to Amazon in tests; $regions
// then names the regions connected.
function mp_amazon_test_credentials($account, $call = null, $regions = null) {

	if ($call === null) {

		$regions = array_keys(mp_amazon_connections());

		if (!$regions) {

			return mp_error(lang('Connect an Amazon account on Connections first.'));

		}

		$call = mp_amazon_api_call();

	}

	return mp_amazon_read_choices((array)$regions, mp_amazon_credential($account, 'seller_id'), mp_amazon_credential($account, 'marketplace'), $call);

}

/* --------------------------------------------------------- product types */

// The key the account's product types are cached under: one a marketplace
// (pg_amazon_category_key()); '' without a marketplace, the provider's then.
function mp_amazon_category_key($account) {

	return pg_amazon_category_key(mp_amazon_credential($account, 'marketplace'));

}

// The account's marketplace id, or an error answer when none is chosen.
function mp_amazon_account_marketplace($account) {

	$marketplace = mp_amazon_credential($account, 'marketplace');

	if (pg_amazon_marketplace_region($marketplace) === '') {

		return mp_error(lang('Choose the account\'s marketplace and save it first.'));

	}

	return mp_ok(array('marketplace' => $marketplace));

}

// Every product type of the account's marketplace
// (searchDefinitionsProductTypes with no keywords), as the leaves of the
// category cache (pg_amazon_product_type_rows()). The display names are in
// the marketplace's language. $call replaces the calls to Amazon in tests.
function mp_amazon_category_tree($account, $call = null) {

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$marketplace = $marketplace['data']['marketplace'];

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$answer = call_user_func($call, pg_amazon_marketplace_region($marketplace),
		'/definitions/2020-09-01/productTypes?marketplaceIds=' . rawurlencode($marketplace), 16777216);

	if (!$answer['ok']) {

		return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer));

	}

	$rows = pg_amazon_product_type_rows($answer['data']);

	if (!$rows) {

		return mp_error(lang('Amazon returned no product types for this marketplace.'));

	}

	return mp_ok(array('categories' => $rows));

}

// The JSON Schema at a definition's link, a plain GET with no token: the
// link is a signed address of its own. function ($url) answering array(ok,
// status, data, error); a large type's schema runs to megabytes.
function mp_amazon_schema_fetch() {

	return function ($url) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

		$result = api_http_request('GET', $url, array(
			'headers'  => array('Accept: application/json'),
			'decode'   => true,
			'timeout'  => 60,
			'max_body' => 33554432,
			'agent'    => 'marketplace'
		));

		$data = json_decode((string) (isset($result['body']) ? $result['body'] : ''), true);

		return array(
			'ok'     => !empty($result['ok']),
			'status' => (int) (isset($result['status']) ? $result['status'] : 0),
			'data'   => is_array($data) ? $data : array(),
			'error'  => isset($result['error']) ? (string) $result['error'] : ''
		);

	};

}

// The required attributes of one product type in the account's marketplace
// (getDefinitionsProductType, requirements LISTING, then its schema), as
// attribute rows (pg_amazon_attribute_rows()). A name that is not a product
// type's is never sent. $call and $fetch replace the calls in tests.
function mp_amazon_category_attributes($account, $category_id, $call = null, $fetch = null) {

	$category_id = trim((string) $category_id);

	if (!pg_amazon_product_type_valid($category_id)) {

		return mp_error(lang('No category to ask about.'));

	}

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$marketplace = $marketplace['data']['marketplace'];

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$answer = call_user_func($call, pg_amazon_marketplace_region($marketplace),
		'/definitions/2020-09-01/productTypes/' . $category_id . '?marketplaceIds=' . rawurlencode($marketplace)
		. '&requirements=LISTING&requirementsEnforced=ENFORCED&locale=DEFAULT');

	if (!$answer['ok']) {

		return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer));

	}

	$url = pg_amazon_schema_url($answer['data']);

	if ($url === '') {

		return mp_error(lang('Amazon gave no schema for this product type.'));

	}

	$fetch = ($fetch === null) ? mp_amazon_schema_fetch() : $fetch;

	$schema = call_user_func($fetch, $url);

	if (!$schema['ok'] || !$schema['data']) {

		return mp_error(lang('The product type\'s schema could not be read from Amazon. Try again later.'), true);

	}

	return mp_ok(array('attributes' => pg_amazon_attribute_rows($schema['data'])));

}
