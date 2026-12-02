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
 * create_listings() puts an offer on a product Amazon's catalogue already
 * has, found by the product's barcode (searchCatalogItems), validated first
 * in VALIDATION_PREVIEW and then sent (putListingsItem, LISTING_OFFER_ONLY).
 * listing_status() reads each listing back (getListingsItem): its ASIN once
 * Amazon has it, or the issues it was refused for.
 *
 * push_stock_price() sends stock and price from the queue, one listing a
 * call (patchListingsItem): the quantity the seller ships and the price in
 * the marketplace's currency, spaced by the rate limit each answer carries.
 *
 * pull_orders() reads the orders the seller ships itself, updated since the
 * last read (searchOrders), into packages in the order's currency, at most
 * every ten minutes once caught up, as the Orders API refills a call every
 * three minutes. An order without an address, as an application without
 * Amazon's roles for buyer data gets them, is imported with a notice saying
 * so. ship_package() confirms a parcel the shop recorded with its carrier
 * and tracking number (confirmShipment).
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

// Seconds one push_stock_price() call may spend on Amazon before the rest of
// its batch waits for the next pass.
if (!defined('PG_AMAZON_PUSH_BUDGET')) {
	define('PG_AMAZON_PUSH_BUDGET', 20);
}

function mp_amazon_connector() {

	return array(
		'test_credentials'    => 'mp_amazon_test_credentials',
		'category_key'        => 'mp_amazon_category_key',
		'category_tree'       => 'mp_amazon_category_tree',
		'category_attributes' => 'mp_amazon_category_attributes',
		'create_listings'     => 'mp_amazon_create_listings',
		'listing_status'      => 'mp_amazon_listing_status',
		'push_stock_price'    => 'mp_amazon_push_stock_price',
		'pull_orders'         => 'mp_amazon_pull_orders',
		'order_stage'         => 'mp_amazon_order_stage',
		'ship_package'        => 'mp_amazon_ship_package'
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

// A call to SP-API: function ($region, $path, $max_body = 1048576,
// $method = 'GET', $body = null) answering array(ok, status, data, error),
// data always an array; $body goes as JSON. The access token goes in
// x-amz-access-token; SP-API refuses an expired one with 403, so a renewed
// token is tried once. A region with no connection answers an error.
function mp_amazon_api_call() {

	$connections = mp_amazon_connections();

	return function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use ($connections) {

		if (!isset($connections[$region])) {

			return array('ok' => false, 'status' => -1, 'data' => array(), 'error' => lang('Connect an Amazon account on Connections first.'));

		}

		$result = array('ok' => false, 'status' => 0, 'data' => array(), 'error' => '');

		for ($attempt = 0; $attempt < 2; $attempt++) {

			$token = pg_connect_access_token($connections[$region], array(), $attempt > 0);

			if (!$token['ok']) {

				return array('ok' => false, 'status' => -1, 'data' => array(), 'error' => $token['error']);

			}

			$result = pg_amazon_request($token['token'], $method, pg_amazon_endpoint($region) . $path, $body, null, $max_body);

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

// One product type's JSON Schema in a marketplace (getDefinitionsProductType,
// requirements LISTING, then the schema at its link) and the marketplace's
// language tag the definition names: data schema, locale. A schema that
// could not be downloaded is worth trying again.
function mp_amazon_type_schema($marketplace, $type, $call, $fetch) {

	$answer = call_user_func($call, pg_amazon_marketplace_region($marketplace),
		'/definitions/2020-09-01/productTypes/' . $type . '?marketplaceIds=' . rawurlencode($marketplace)
		. '&requirements=LISTING&requirementsEnforced=ENFORCED&locale=DEFAULT');

	if (!$answer['ok']) {

		return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer));

	}

	$url = pg_amazon_schema_url($answer['data']);

	if ($url === '') {

		return mp_error(lang('Amazon gave no schema for this product type.'));

	}

	$schema = call_user_func($fetch, $url);

	if (!$schema['ok'] || !$schema['data']) {

		return mp_error(lang('The product type\'s schema could not be read from Amazon. Try again later.'), true);

	}

	$locale = (isset($answer['data']['locale']) && is_string($answer['data']['locale'])
		&& (preg_match('/^[a-z]{2}_[A-Z]{2}$/D', $answer['data']['locale']) === 1)) ? $answer['data']['locale'] : '';

	return mp_ok(array('schema' => $schema['data'], 'locale' => $locale));

}

// The required attributes of one product type in the account's marketplace
// (mp_amazon_type_schema()), as attribute rows (pg_amazon_attribute_rows()).
// A name that is not a product type's is never sent. $call and $fetch
// replace the calls in tests.
function mp_amazon_category_attributes($account, $category_id, $call = null, $fetch = null) {

	$category_id = trim((string) $category_id);

	if (!pg_amazon_product_type_valid($category_id)) {

		return mp_error(lang('No category to ask about.'));

	}

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$schema = mp_amazon_type_schema($marketplace['data']['marketplace'], $category_id,
		($call === null) ? mp_amazon_api_call() : $call, ($fetch === null) ? mp_amazon_schema_fetch() : $fetch);

	if (!$schema['ok']) {

		return $schema;

	}

	return mp_ok(array('attributes' => pg_amazon_attribute_rows($schema['data']['schema'])));

}

/* --------------------------------------------------------------- offers */

// The rate from the shop's currency to $currency today (1 for the same
// currency), or null when none is recorded (Settings › Currencies).
function mp_amazon_rate($currency) {

	$base = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : '';

	if ($base === strtoupper($currency)) {

		return 1.0;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php');

	$rate = pg_currency_rate($currency, date('Y-m-d'));

	// The table holds base units per unit of $currency; the offer needs the
	// other way round.
	return is_array($rate) ? pg_amazon_market_rate($rate['rate']) : null;

}

// The account's marketplace, its seller id and the listing path of a SKU's
// listing there, or an error answer.
function mp_amazon_listing_target($account) {

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$seller_id = mp_amazon_credential($account, 'seller_id');

	if (!pg_amazon_seller_id_valid($seller_id)) {

		return mp_error(lang('Enter the seller id: the Merchant Token in Seller Central under Settings › Account Info › Your Merchant Token.'));

	}

	return mp_ok(array('marketplace' => $marketplace['data']['marketplace'], 'seller_id' => $seller_id));

}

// The path of one SKU's listing of the seller on the marketplace.
function mp_amazon_listing_path($seller_id, $sku, $marketplace, $query = '') {

	return '/listings/2021-08-01/items/' . rawurlencode($seller_id) . '/' . rawurlencode($sku)
		. '?marketplaceIds=' . rawurlencode($marketplace) . $query;

}

// The catalogue products of the marketplace carrying each identifier of
// $identifiers (type => list of values), twenty to a call
// (searchCatalogItems), as pg_amazon_catalog_matches() gives them; or the
// error answer of the first call that failed.
function mp_amazon_catalog_search($call, $marketplace, $identifiers) {

	$region = pg_amazon_marketplace_region($marketplace);

	$matches = array();

	foreach ($identifiers as $type => $values) {

		foreach (array_chunk(array_values(array_unique($values)), 20) as $chunk) {

			// A barcode can belong to several products, so twenty barcodes
			// can match more than the twenty a page holds: the pages are
			// walked by their token, or a product on the next one would be
			// missed and an offer guessed, or a new product made, for a
			// barcode Amazon has twice.
			$token = '';

			for ($page = 0; $page < 10; $page++) {

				$answer = call_user_func($call, $region, '/catalog/2022-04-01/items?identifiers=' . rawurlencode(implode(',', $chunk))
					. '&identifiersType=' . rawurlencode($type) . '&marketplaceIds=' . rawurlencode($marketplace)
					. '&includedData=identifiers,productTypes,summaries&pageSize=20'
					. (($token !== '') ? '&pageToken=' . rawurlencode($token) : ''));

				if (!$answer['ok']) {

					return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer));

				}

				foreach (pg_amazon_catalog_matches($answer['data'], $marketplace) as $key => $found) {

					$matches[$key] = isset($matches[$key]) ? $matches[$key] : array();

					foreach ($found as $one) {

						if (!in_array($one['asin'], array_column($matches[$key], 'asin'), true)) {

							$matches[$key][] = $one;

						}

					}

				}

				$token = isset($answer['data']['pagination']) ? pg_amazon_text($answer['data']['pagination'], 'nextToken') : '';

				if ($token === '') {

					break;

				}

			}

		}

	}

	return mp_ok(array('matches' => $matches));

}

// One SKU's listing, an offer or a new product, validated in preview and
// then sent: array(ok, error,
// retry). A preview Amazon refuses is the verdict, and nothing is sent.
function mp_amazon_listing_put($call, $target, $sku, $body) {

	$region = pg_amazon_marketplace_region($target['marketplace']);

	foreach (array('&mode=VALIDATION_PREVIEW&includedData=issues', '&includedData=issues') as $query) {

		$answer = call_user_func($call, $region, mp_amazon_listing_path($target['seller_id'], $sku, $target['marketplace'], $query), 1048576, 'PUT', $body);

		// Amazon answers 400 with the submission's issues as well as a plain
		// error; the issues are its verdict.
		if (!$answer['ok'] && (pg_amazon_retry($answer) || !isset($answer['data']['issues']))) {

			return array('ok' => false, 'error' => pg_amazon_error_text($answer), 'retry' => pg_amazon_retry($answer));

		}

		$verdict = pg_amazon_submission_verdict($answer['data']);

		if (!$verdict['ok']) {

			return array('ok' => false, 'error' => $verdict['error'], 'retry' => false);

		}

	}

	return array('ok' => true, 'error' => '', 'retry' => false);

}

// A new product's body for one item the catalogue lacks
// (pg_amazon_product_body()), its paired type's schema read once a call
// into $schemas; or the item's refusal: no paired type, or required
// attributes of a shape the pairing screen does not hold, named. A schema
// download that failed comes back with retry.
function mp_amazon_new_product_body($call, $fetch, &$schemas, $target, $item, $identifier, $currency, $price) {

	$type = trim((string)(isset($item['category_id']) ? $item['category_id'] : ''));

	$sku = (string)$item['code'];

	if (!pg_amazon_product_type_valid($type)) {

		return mp_error(lang(array(
			'string' => 'Amazon\'s catalogue has no product with the barcode of {var:1}, and the article has no Amazon product type to create it under.',
			'vars'   => array($sku)
		)));

	}

	if (!isset($schemas[$type])) {

		$schemas[$type] = mp_amazon_type_schema($target['marketplace'], $type, $call, $fetch);

	}

	if (!$schemas[$type]['ok']) {

		return $schemas[$type];

	}

	$unheld = pg_amazon_unheld_required($schemas[$type]['data']['schema']);

	if ($unheld) {

		return mp_error(lang(array(
			'string' => 'Amazon\'s catalogue has no product with the barcode of {var:1}, and its product type {var:2} requires {var:3}, which the Listings view cannot fill in. Create the product in Seller Central.',
			'vars'   => array($sku, $type, implode(', ', $unheld))
		)));

	}

	return mp_ok(array('body' => pg_amazon_product_body($item, $identifier, $schemas[$type]['data']['schema'],
		$schemas[$type]['data']['locale'], $target['marketplace'], $currency, $price)));

}

// List one article's items on the account's Amazon marketplace: an offer on
// the product when Amazon's catalogue has the item's barcode, else a new
// product under the article's paired product type.
//
// Refused before any call, as an article (mp_sync_send_listings() writes it
// on the article's row): no marketplace or seller id, no rate to the
// marketplace's currency, an item with no price, or no item with a barcode
// Amazon can be searched by. An item without such a barcode, too long a
// SKU, a barcode the catalogue has under several products, a new product
// whose type requires an attribute of a shape the pairing screen does not
// hold (named), or a listing Amazon's preview refuses is that item's
// verdict in data['results'] (SKU => ok, error); the others are sent.
//
// No answer, 429 or 5xx gives the whole article back to the queue: every
// call reads or replaces. $call, $rate and $fetch replace Amazon, the rate
// table and the schema download in tests.
function mp_amazon_create_listings($account, $items, $call = null, $rate = null, $fetch = null) {

	$items = array_values((array)$items);

	$target = mp_amazon_listing_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$target = $target['data'];

	if (!$items) {

		return mp_ok(array('task_id' => '', 'results' => array()));

	}

	$marketplaces = pg_amazon_marketplaces();

	$currency = $marketplaces[$target['marketplace']]['currency'];

	$rate = ($rate === null) ? mp_amazon_rate($currency) : $rate;

	if (!is_numeric($rate) || ((float)$rate <= 0)) {

		return mp_error(lang(array(
			'string' => 'There is no exchange rate from {var:1} to {var:2} yet, so the price on Amazon cannot be worked out.',
			'vars'   => array(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $currency)
		)));

	}

	$results = array();

	$prices = array();

	$identifiers = array();

	$wanted = array();

	$own = array();

	foreach ($items as $item) {

		$sku = (string)$item['code'];

		$prices[$sku] = pg_amazon_offer_price(isset($item['price_major']) ? $item['price_major'] : 0, $rate, $currency);

		if ($prices[$sku] === null) {

			return mp_error(lang(array('string' => '{var:1} has no price.', 'vars' => array($sku))));

		}

		$barcode = isset($item['barcode']) ? trim((string)$item['barcode']) : '';

		$identifier = pg_amazon_identifier($barcode, $target['marketplace']);

		if (($sku === '') || (mb_strlen($sku) > 40)) {

			$results[$sku] = array('ok' => false, 'error' => lang(array(
				'string' => 'The product code {var:1} is not a SKU Amazon takes: at most 40 characters.',
				'vars'   => array($sku)
			)));

		} elseif ($barcode === '') {

			$results[$sku] = array('ok' => false, 'error' => lang(array(
				'string' => '{var:1} has no barcode. Amazon finds the product in its catalogue by the barcode; give it one first.',
				'vars'   => array($sku)
			)));

		} elseif ($identifier === null) {

			$results[$sku] = array('ok' => false, 'error' => lang(array(
				'string' => 'The barcode {var:1} of {var:2} is not an EAN, UPC or GTIN with a correct check digit, so Amazon\'s catalogue cannot be searched by it.',
				'vars'   => array($barcode, $sku)
			)));

		} else {

			$identifiers[$identifier['type']][] = $identifier['value'];

			$wanted[$sku] = pg_amazon_gtin14($identifier['value']);

			$own[$sku] = $identifier;

		}

	}

	if (!$wanted) {

		$first = reset($results);

		return mp_error($first['error']);

	}

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$search = mp_amazon_catalog_search($call, $target['marketplace'], $identifiers);

	if (!$search['ok']) {

		return $search;

	}

	$matches = $search['data']['matches'];

	$domain = $marketplaces[$target['marketplace']]['domain'];

	$fetch = ($fetch === null) ? mp_amazon_schema_fetch() : $fetch;

	$schemas = array();

	foreach ($items as $item) {

		$sku = (string)$item['code'];

		if (!isset($wanted[$sku])) {

			continue;

		}

		$found = isset($matches[$wanted[$sku]]) ? $matches[$wanted[$sku]] : array();

		if (!$found) {

			$body = mp_amazon_new_product_body($call, $fetch, $schemas, $target, $item, $own[$sku], $currency, $prices[$sku]);

			if (!$body['ok'] && !empty($body['retry'])) {

				return mp_error($body['error'], true);

			}

			if (!$body['ok']) {

				$results[$sku] = array('ok' => false, 'error' => $body['error']);

				continue;

			}

			$sent = mp_amazon_listing_put($call, $target, $sku, $body['data']['body']);

			if (!$sent['ok'] && $sent['retry']) {

				return mp_error($sent['error'], true);

			}

			$results[$sku] = array('ok' => $sent['ok'], 'error' => $sent['error']);

			continue;

		}

		if (count($found) > 1) {

			$results[$sku] = array('ok' => false, 'error' => lang(array(
				'string' => 'The barcode {var:1} belongs to several products in Amazon\'s catalogue on {var:2} ({var:3}), so the offer is not guessed.',
				'vars'   => array((string)$item['barcode'], $domain, implode(', ', array_column($found, 'asin')))
			)));

			continue;

		}

		$offer = mp_amazon_listing_put($call, $target, $sku,
			pg_amazon_offer_body($item, $found[0], $target['marketplace'], $currency, $prices[$sku]));

		if (!$offer['ok'] && $offer['retry']) {

			return mp_error($offer['error'], true);

		}

		$results[$sku] = array('ok' => $offer['ok'], 'error' => $offer['error']);

	}

	return mp_ok(array('task_id' => '', 'results' => $results));

}

// Where each SKU's listing stands on the account's marketplace
// (pg_amazon_listing_state()): data['listings'], SKU => state. One
// getListingsItem call a SKU; a SKU with no listing there (404) is unknown.
// $call replaces Amazon in tests.
function mp_amazon_listing_status($account, $codes, $call = null) {

	$target = mp_amazon_listing_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$target = $target['data'];

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$region = pg_amazon_marketplace_region($target['marketplace']);

	$listings = array();

	foreach (array_unique(array_map('strval', (array)$codes)) as $sku) {

		if ($sku === '') {

			continue;

		}

		$answer = call_user_func($call, $region, mp_amazon_listing_path($target['seller_id'], $sku, $target['marketplace'], '&includedData=summaries,issues'));

		if (!$answer['ok'] && ((int)$answer['status'] !== 404)) {

			return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer));

		}

		$listings[$sku] = $answer['ok'] ? pg_amazon_listing_state($answer['data'], $target['marketplace']) : array('state' => 'unknown');

	}

	return mp_ok(array('listings' => $listings));

}

/* --------------------------------------------------------- stock, price */

// Stock and price of the queue's rows, one patchListingsItem a SKU: the
// quantity of the seller's own fulfilment (DEFAULT) when the account sends
// stock and the product tracks it, the row's channel price converted to the
// marketplace's currency when it sends prices. Each call waits as long as
// the previous answer's rate limit asks; a 429, no answer or a fault on
// Amazon's side, or the time budget defers the rest of the batch.
//
// $call, $rate (a number), $sleep and $budget (seconds) replace Amazon, the
// rate table, usleep() and PG_AMAZON_PUSH_BUDGET in tests.
function mp_amazon_push_stock_price($account, $rows, $call = null, $rate = null, $sleep = null, $budget = null) {

	$rows = array_values((array)$rows);

	$with_price = !empty($account['push_price']);

	$with_stock = !empty($account['push_stock']);

	if (!$rows || (!$with_price && !$with_stock)) {

		return mp_ok(array('task_id' => ''));

	}

	$target = mp_amazon_listing_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$target = $target['data'];

	$marketplaces = pg_amazon_marketplaces();

	$currency = $marketplaces[$target['marketplace']]['currency'];

	$refused = array();

	$bodies = array();

	if ($with_price) {

		$rate = ($rate === null) ? mp_amazon_rate($currency) : $rate;

		if (!is_numeric($rate) || ((float)$rate <= 0)) {

			return mp_error(lang(array(
				'string' => 'There is no exchange rate from {var:1} to {var:2} yet, so the price on Amazon cannot be worked out.',
				'vars'   => array(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $currency)
			)));

		}

	}

	foreach ($rows as $row) {

		$product_id = (int)$row['product_id'];

		$sku = trim((string)$row['remote_code']);

		$quantity = ($with_stock && !empty($row['tracked'])) ? max(0, (int)$row['quantity']) : null;

		$price = null;

		// Untracked stock on an account sending no prices: nothing to say.
		if (!$with_price && ($quantity === null)) {

			continue;

		}

		if (($sku === '') || (mb_strlen($sku) > 40)) {

			$refused[$product_id] = lang(array('string' => '{var:1} is not listed on Amazon yet.', 'vars' => array(($sku !== '') ? $sku : (string)$product_id)));

			continue;

		}

		if ($with_price) {

			$price = pg_amazon_offer_price(isset($row['price_major']) ? $row['price_major'] : 0, $rate, $currency);

			if ($price === null) {

				$refused[$product_id] = lang(array('string' => '{var:1} has no price.', 'vars' => array($sku)));

				continue;

			}

		}

		$bodies[] = array('product_id' => $product_id, 'sku' => $sku,
			'body' => pg_amazon_stock_price_patch($target['marketplace'], $currency, $price, $quantity));

	}

	if (!$bodies) {

		return mp_ok(array('task_id' => '', 'sent' => 0, 'pushed' => array(), 'refused' => $refused, 'deferred' => array()));

	}

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$sleep = ($sleep === null) ? 'usleep' : $sleep;

	$deadline = microtime(true) + (($budget === null) ? PG_AMAZON_PUSH_BUDGET : (float)$budget);

	$region = pg_amazon_marketplace_region($target['marketplace']);

	$pushed = array();

	$deferred = array();

	$failure = null;

	$stop = 0;

	$wait = 0;

	foreach ($bodies as $one) {

		if (($stop > 0) || ($failure !== null) || (microtime(true) >= $deadline)) {

			$deferred[] = $one['product_id'];

			continue;

		}

		if ($wait > 0) {

			call_user_func($sleep, $wait);

		}

		$answer = call_user_func($call, $region,
			mp_amazon_listing_path($target['seller_id'], $one['sku'], $target['marketplace'], '&includedData=issues'),
			1048576, 'PATCH', $one['body']);

		$pace = pg_amazon_pace($answer);

		$wait = (int)$pace['wait'];

		$stop = max($stop, (int)$pace['stop']);

		if (!$answer['ok'] && pg_amazon_retry($answer)) {

			$failure = $answer;

			$deferred[] = $one['product_id'];

			continue;

		}

		if (!$answer['ok'] && ((int)$answer['status'] === 404)) {

			$refused[$one['product_id']] = lang(array('string' => '{var:1} is not listed on Amazon yet.', 'vars' => array($one['sku'])));

			continue;

		}

		// Amazon answers 400 with the submission's issues as well as a plain
		// error; the issues are its verdict.
		if (!$answer['ok'] && !isset($answer['data']['issues'])) {

			$refused[$one['product_id']] = pg_amazon_error_text($answer);

			continue;

		}

		$verdict = pg_amazon_submission_verdict($answer['data']);

		if ($verdict['ok']) {

			$pushed[] = $one['product_id'];

		} else {

			$refused[$one['product_id']] = $verdict['error'];

		}

	}

	// A limit Amazon named waits as long as it said; another fault on its
	// side half a minute; the time budget the next pass.
	$retry_after = ($stop > 0) ? $stop : (($failure !== null) ? 30 : 0);

	// Nothing went through and nothing was refused: the batch failed as a
	// whole, so its rows count an attempt and back off.
	if (($failure !== null) && !$pushed && !$refused) {

		return mp_error(pg_amazon_error_text($failure), true, array('retry_after' => $retry_after));

	}

	return mp_ok(array(
		'task_id'     => '',
		'sent'        => count($pushed),
		'pushed'      => $pushed,
		'refused'     => $refused,
		'deferred'    => $deferred,
		'retry_after' => $retry_after
	));

}

/* ---------------------------------------------------------------- orders */

// The orders the seller ships itself, updated since $since, as packages
// (pg_amazon_order_package()).
//
// One window a pass (pg_amazon_order_pass()): none while the account is
// not due, so a caught-up account is read every ten minutes. The pages are
// walked by their token, twenty at most, the Orders API's burst. A pass
// that stops before the last page (429, the page cap, another fault) keeps
// the window and the token it would ask next in the account's credentials
// (pg_amazon_order_resume_key()), and the next pass goes on from that
// token. The cursor moves to the window's end only once the last page was
// read: data['read_to'] is that end, data['complete'] says the window was
// read through, and the kept state is removed. A refused token drops the
// state and keeps half the window's reach for the next cut. Amazon's rate
// limit answers what was read with no error, as it is the pace and not a
// fault; another fault on a page answers the packages read so far with its
// error.
//
// $call, $now and $store (mp_amazon_resume_store()) replace Amazon, the
// clock and the account row in tests.
function mp_amazon_pull_orders($account, $since, $call = null, $now = null, $store = null) {

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$marketplace = $marketplace['data']['marketplace'];

	$now = ($now === null) ? time() : (int)$now;

	$since = (int)$since;

	$store = ($store === null) ? mp_amazon_resume_store() : $store;

	$stored = call_user_func($store['read'], isset($account['id']) ? (int)$account['id'] : 0);

	$key = pg_amazon_order_resume_key();

	$kept = isset($stored['credentials'][$key]) ? $stored['credentials'][$key] : null;

	$pass = pg_amazon_order_pass($kept, $since, $now);

	if ($pass === null) {

		return mp_ok(array('packages' => array(), 'complete' => false));

	}

	$start = $pass['start'];

	$end = $pass['end'];

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$region = pg_amazon_marketplace_region($marketplace);

	$marketplaces = pg_amazon_marketplaces();

	$currency = $marketplaces[$marketplace]['currency'];

	$notice = lang('Amazon gives this application no buyer address. Ship this order and confirm it in Seller Central.');

	$packages = array();

	$token = $pass['token'];

	// What the pass ends with: the token to ask next ('' once the last page
	// was read), and a fault to answer.
	$result = null;

	for ($page = 0; $page < 20; $page++) {

		$answer = call_user_func($call, $region, pg_amazon_orders_path($marketplace, $start, $end, $token), 4194304);

		if (!$answer['ok']) {

			if (pg_amazon_order_token_refused($answer, $token)) {

				mp_amazon_resume_save($store, $account, $stored, $kept,
					pg_amazon_order_resume_state($since, $start, $end, '', pg_amazon_order_span_halved($pass['resumed'] ? $kept : array(
						'after' => $start, 'before' => $end, 'span' => $pass['span']), $since), $now));

				return mp_ok(array('packages' => $packages, 'complete' => false));

			}

			if ((int)$answer['status'] !== 429) {

				$result = mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer),
					array('packages' => $packages, 'complete' => false));

			}

			break;

		}

		$orders = (isset($answer['data']['orders']) && is_array($answer['data']['orders'])) ? $answer['data']['orders'] : array();

		foreach ($orders as $order) {

			$package = is_array($order) ? pg_amazon_order_package($order, $currency, $notice) : null;

			if ($package !== null) {

				$packages[] = $package;

			}

		}

		$token = isset($answer['data']['pagination']) ? pg_amazon_text($answer['data']['pagination'], 'nextToken') : '';

		if ($token === '') {

			mp_amazon_resume_save($store, $account, $stored, $kept, null);

			return mp_ok(array('packages' => $packages, 'complete' => true, 'read_to' => $end));

		}

	}

	// Cut before the last page: keep the token. A pass that read nothing
	// keeps a resumed state as it was, so its time still counts from the
	// token's.
	if (($page > 0) || !$pass['resumed']) {

		mp_amazon_resume_save($store, $account, $stored, $kept,
			pg_amazon_order_resume_state($since, $start, $end, $token, $pass['span'], $now));

	}

	return ($result !== null) ? $result : mp_ok(array('packages' => $packages, 'complete' => false));

}

// Write the pass's resume state into the account's credentials when it
// changed, only while the stored credentials are still the text the pass
// read: a settings save in between wins and the state is lost, which only
// starts the window again.
function mp_amazon_resume_save($store, $account, $stored, $kept, $state) {

	if ($state === $kept) {

		return;

	}

	call_user_func($store['write'], isset($account['id']) ? (int)$account['id'] : 0, $stored['stored'],
		pg_amazon_credentials_resume($stored['credentials'], $state));

}

// The account row's credentials for the order pull: read answers the stored
// text and its decoded values, write replaces them only while the text is
// the one read and answers whether it did.
function mp_amazon_resume_store() {

	return array(

		'read' => function ($account_id) {

			$text = ($account_id > 0)
				? db_value("SELECT credentials FROM marketplace_accounts WHERE id = '" . e((int)$account_id) . "'")
				: '';

			$text = is_string($text) ? $text : '';

			return array('stored' => $text, 'credentials' => mp_credentials_decode($text));

		},

		'write' => function ($account_id, $stored, $credentials) {

			if (($account_id <= 0) || ((string)$stored === '')) {

				return false;

			}

			$written = db("UPDATE marketplace_accounts
				SET credentials = '" . e(mp_credentials_encode($credentials)) . "'
				WHERE (id = '" . e((int)$account_id) . "') AND (credentials = '" . e((string)$stored) . "')");

			return $written && (mysqli_affected_rows(db::$con) > 0);

		}

	);

}

// Where an order stands, from its fulfilment status. A partly shipped or
// unfulfillable order is still open: the rest is the shop's to send or to
// settle in Seller Central.
function mp_amazon_order_stage($remote_status) {

	switch ((string)$remote_status) {

		case 'CANCELLED':
			return 'cancelled';

		case 'SHIPPED':
			return 'shipped';

	}

	return 'open';

}

// Confirm to Amazon that the order was shipped, with the parcel's carrier
// and tracking number and every line in its quantity (confirmShipment), as
// mp_sync_ship_pending() reports a parcel the shop recorded. The parcel is
// $package['parcel'], mp_sync_shipment_link()'s answer; Amazon takes no
// tracking page. Answers data['remote_status'] SHIPPED, the word the next
// pull brings. $call and $now replace Amazon and the clock in tests.
function mp_amazon_ship_package($account, $package, $tracking_url, $call = null, $now = null) {

	$parcel = (isset($package['parcel']) && is_array($package['parcel'])) ? $package['parcel'] : array();

	$marketplace = mp_amazon_account_marketplace($account);

	if (!$marketplace['ok']) {

		return $marketplace;

	}

	$marketplace = $marketplace['data']['marketplace'];

	$body = pg_amazon_shipment_body($package, $marketplace, isset($parcel['number']) ? $parcel['number'] : '',
		pg_amazon_carrier(isset($parcel['carrier']) ? $parcel['carrier'] : '', isset($parcel['carrier_name']) ? $parcel['carrier_name'] : ''),
		($now === null) ? time() : (int)$now);

	if ($body === null) {

		return mp_error(lang('Amazon needs the parcel\'s carrier and tracking number. Choose the carrier on the order screen.'));

	}

	$call = ($call === null) ? mp_amazon_api_call() : $call;

	$answer = call_user_func($call, pg_amazon_marketplace_region($marketplace), '/orders/v0/orders/'
		. rawurlencode((string)$package['remote_package_id']) . '/shipmentConfirmation', 1048576, 'POST', $body);

	if (!$answer['ok']) {

		// No connection or no token (-1) waits as well: the shop connects
		// again and the parcel goes on the next pass.
		return mp_error(pg_amazon_error_text($answer), pg_amazon_retry($answer) || ((int)$answer['status'] === -1));

	}

	return mp_ok(array('shipped' => true, 'remote_status' => 'SHIPPED'));

}
