<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Google Merchant Center as a marketplace connector: price and stock pushed
 * one product at a time into the supplemental data source the Product Feeds
 * card registered (productInputs.insert), and each product's status read
 * back (products.get). The account row is managed by the card
 * (includes/fn/merchant_center_push.php); the credentials point at the
 * connected Google account, whose token pg_connect_api() renews.
 *
 * The Merchant API answers each product at once, so a batch has no task to
 * ask about later: what went through is answered as data['pushed'], what
 * Google refused as data['refused'], and what was not sent before a rate
 * limit or the time budget as data['deferred'] (sync.php puts those back).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	exit;
}

// Seconds one batch or one status read may spend on calls, so the job's own
// 25 seconds still leave room for the other accounts.
if (!defined('PG_MERCHANT_PUSH_BUDGET')) {
	define('PG_MERCHANT_PUSH_BUDGET', 15);
}

function mp_merchant_center_connector() {

	return array(
		'test_credentials' => 'mp_merchant_center_test',
		'push_stock_price' => 'mp_merchant_center_push',
		'listing_status'   => 'mp_merchant_center_listing_status'
	);

}

// The connected account and Merchant Center account the row points at, or
// an error answer.
function mp_merchant_center_target($account) {

	$credentials = isset($account['credentials']) && is_array($account['credentials']) ? $account['credentials'] : array();

	$connection_id = isset($credentials['connection_id']) ? (int)$credentials['connection_id'] : 0;

	$merchant = isset($credentials['account']) ? (string)$credentials['account'] : '';

	if ($connection_id <= 0 || !preg_match('/^\d{1,20}$/', $merchant)) {

		return mp_error(lang('Choose the Merchant Center account again on its page of Connections.'));

	}

	return mp_ok(array(
		'connection_id' => $connection_id,
		'account'       => $merchant,
		'country'       => isset($credentials['country']) ? (string)$credentials['country'] : ''
	));

}

function mp_merchant_center_test($account) {

	$target = mp_merchant_center_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$call = pg_merchant_call($target['data']['connection_id'], 'GET', '/accounts/v1/accounts/' . $target['data']['account']);

	return $call['ok'] ? mp_ok() : mp_error($call['error'], pg_merchant_push_verdict($call['status']) === 'later');

}

function mp_merchant_center_push($account, $rows) {

	$target = mp_merchant_center_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$target = $target['data'];

	$state = pg_merchant_state();

	if ($state['supplement'] === '' || $state['account'] !== $target['account']) {

		return mp_error(lang('The price and stock update source is not registered in Merchant Center; register the feed again on its page of Connections.'));

	}

	$with_price = !empty($account['push_price']);

	$with_stock = !empty($account['push_stock']);

	if (!$with_price && !$with_stock) {

		return mp_ok(array('task_id' => ''));

	}

	$ids = array_values(array_unique(array_map('intval', array_column($rows, 'product_id'))));

	$products = array();

	if ($ids) {

		foreach ((array) db_items("SELECT id, price, enabled, out_of_stock, inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity, backorder" . pg_preorder_select_sql('products', pg_product_preorder_ready())
			. (pg_product_content_ready() ? ', selection_type, gift_card, content_amount, content_unit' : '') . "
			FROM products WHERE id IN (" . implode(',', $ids) . ")") as $product) {

			$products[(int)$product['id']] = $product;

		}

	}

	$sale_ends = array();

	$sale_prices = function_exists('get_discounted_product_prices') ? get_discounted_product_prices(false, $sale_ends) : array();

	$sale_prices = is_array($sale_prices) ? $sale_prices : array();

	$currency = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';

	// The market the feeds are priced in: Google holds the feed's price in
	// the feed's currency, so the push moves it the same way.
	$settings = pg_product_feed_settings();

	$market = pg_product_feed_market($settings['market_id']);

	if ($market === false) {

		return mp_error(lang('The market the feeds are priced in is switched off or its currency has no exchange rate.'));

	}

	$offers = ($market !== null) ? pg_market_visitor_offers(false) : array();

	$fixed = array();

	if ($market !== null && $ids && function_exists('pg_market_prices_ready') && pg_market_prices_ready()) {

		foreach ((array) db_items("SELECT product_id, price FROM market_prices
			WHERE (market_id = " . (int)$market['id'] . ") AND (product_id IN (" . implode(',', $ids) . "))") as $row) {

			$fixed[(int)$row['product_id']] = (int)$row['price'];

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');

	$meanings = pg_products_meanings_google($ids);

	$language = defined('TRANSLATION_SOURCE_LANGUAGE') ? TRANSLATION_SOURCE_LANGUAGE : 'en';

	$path = '/products/v1/accounts/' . $target['account'] . '/productInputs:insert?dataSource=' . rawurlencode($state['supplement']);

	$deadline = microtime(true) + PG_MERCHANT_PUSH_BUDGET;

	$pushed = array();

	$refused = array();

	$deferred = array();

	$failed = array();

	$failed_in_a_row = 0;

	$failure = null;

	foreach ($ids as $product_id) {

		if ($failure !== null || microtime(true) >= $deadline) {

			$deferred[] = $product_id;

			continue;

		}

		if (!isset($products[$product_id])) {

			$refused[$product_id] = lang('The product no longer exists.');

			continue;

		}

		$item = pg_merchant_push_item($products[$product_id],
			isset($sale_prices[$product_id]) ? $sale_prices[$product_id] : null, $currency,
			isset($fixed[$product_id]) ? $fixed[$product_id] : null, $market,
			isset($sale_ends[$product_id]) ? $sale_ends[$product_id] : '',
			$offers[$product_id] ?? array());

		$item['preorder_date'] = pg_product_feed_preorder_date($products[$product_id], pg_preorder_today());

		$item['meanings'] = $meanings[$product_id] ?? array();

		$input = pg_merchant_push_input($item, $language, $target['country'], $with_price, $with_stock);

		// Nothing left to say of a pre-order when only stock is sent: an
		// empty set clears an "in stock" sent before, as an object in JSON.
		if (!$input['productAttributes']) {

			$input['productAttributes'] = new stdClass();

		}

		$call = pg_merchant_call($target['connection_id'], 'POST', $path, $input);

		$verdict = pg_merchant_push_verdict($call['status']);

		if ($verdict === 'ok') {

			$pushed[] = $product_id;

			$failed_in_a_row = 0;

		} elseif ($verdict === 'refused') {

			$refused[$product_id] = $call['error'];

			$failed_in_a_row = 0;

		} elseif ($verdict === 'later' && !in_array((int)$call['status'], array(401, 429), true)) {

			// No answer or their error may be about this product alone, so
			// the ones after it are still sent; three in a row are not.
			$failed[$product_id] = $call['error'];

			$failed_in_a_row++;

			if ($failed_in_a_row >= 3) {

				$failure = $call;

			}

		} else {

			// A rate limit, an expired token or an account without access
			// meets every product alike: the ones not sent yet wait.
			$failure = $call;

			$deferred[] = $product_id;

		}

	}

	// A rate limit waits a minute, any other failure half of one; products
	// left for the time budget go on the next pass.
	$retry_after = ($failure === null) ? 0 : (((int)$failure['status'] === 429) ? 60 : 30);

	// Every product failed, or the first ones did: a batch error too. Where the
	// time budget ended first, the products not tried are not told to have.
	if ($failure === null && $failed && !$pushed && !$refused && !$deferred) {

		$failure = $call;

	}

	// Nothing went through: a batch error, so the rows count an
	// attempt and back off, and stop after six. No access to the account or
	// no update source (403, 404) is refused alike for every product, so the
	// rows are closed with the reason instead of each written off as the
	// product's own fault; the rows of a later pass stop at their first call.
	if ($failure !== null && !$pushed && !$refused) {

		if (pg_merchant_push_verdict($failure['status']) === 'account') {

			return mp_error(lang('Merchant Center refused the price and stock update source; register the feed again on its page of Connections.') . ' ' . $failure['error']);

		}

		return mp_error($failure['error'], true, ((int)$failure['status'] === 429) ? array('retry_after' => $retry_after) : array());

	}

	return mp_ok(array(
		'task_id'     => '',
		'sent'        => count($pushed),
		'pushed'      => $pushed,
		'refused'     => $refused,
		'failed'      => $failed,
		'deferred'    => $deferred,
		'retry_after' => $retry_after
	));

}

// The status of the products named by their offer ids, as the layer reads
// listings: approved, rejected with the disapproving issues, or unknown.
function mp_merchant_center_listing_status($account, $codes) {

	$target = mp_merchant_center_target($account);

	if (!$target['ok']) {

		return $target;

	}

	$target = $target['data'];

	$language = defined('TRANSLATION_SOURCE_LANGUAGE') ? TRANSLATION_SOURCE_LANGUAGE : 'en';

	$deadline = microtime(true) + PG_MERCHANT_PUSH_BUDGET;

	$listings = array();

	foreach ((array)$codes as $code) {

		if (microtime(true) >= $deadline) {

			break;

		}

		$key = pg_merchant_product_key($language, $target['country'], $code);

		if ($key === '') {

			continue;

		}

		$call = pg_merchant_call($target['connection_id'], 'GET', '/products/v1/accounts/' . $target['account'] . '/products/' . rawurlencode($key));

		if ($call['ok']) {

			$listings[(string)$code] = pg_merchant_listing_state($call['data'], $key);

			continue;

		}

		if ((int)$call['status'] === 404) {

			$listings[(string)$code] = array('state' => 'unknown');

			continue;

		}

		// Nothing read yet: the account's trouble, reported once. Otherwise
		// what was read is kept and the rest waits for the next pass.
		if (!$listings) {

			return mp_error($call['error'], true);

		}

		break;

	}

	return mp_ok(array('listings' => $listings));

}
