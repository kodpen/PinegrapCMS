<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * TikTok Shop as a marketplace connector. The seller authorizes the site's
 * custom application once on Connections (the tiktok_shop provider of
 * connected accounts, purpose tiktok_shop), whose 7-day access token the
 * connect layer renews; one authorization serves every shop of the seller.
 * A marketplace account holds no key of its own, only its shop and the
 * warehouse its stock is kept at. One account is one shop: a market with
 * one currency, whose region and cipher are the shop choice's value
 * (pg_tiktok_shop_shop_value()).
 *
 * test_credentials() reads the authorized shops (Get Authorized Shops) and,
 * for the shop the account chose or its only one, the enabled sales
 * warehouses (Get Warehouse List), and answers them as data['choices'] for
 * the account's selects (mp_account_choices_merge()).
 *
 * category_tree() reads the shop's categories (Get Categories) in the
 * tree its market must use, and category_attributes() a leaf's product and
 * sales attributes; both are cached under the shop's market
 * (category_key(): "tiktok:GB"), as categories change by market.
 *
 * Every call is signed (pg_tiktok_shop_signed_url()) and carries the access
 * token in the x-tts-access-token header; a token TikTok calls expired is
 * renewed and the call made once more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');

function mp_tiktok_shop_connector() {

	return array(
		'test_credentials'    => 'mp_tiktok_shop_test_credentials',
		'category_key'        => 'mp_tiktok_shop_category_key',
		'category_tree'       => 'mp_tiktok_shop_category_tree',
		'category_attributes' => 'mp_tiktok_shop_category_attributes'
	);

}

// The id of the connected account the seller authorized through, or 0.
function mp_tiktok_shop_connection_id() {

	foreach (pg_connect_accounts(array('provider' => 'tiktok_shop', 'user_id' => 0, 'purpose' => 'tiktok_shop')) as $row) {

		return (int)$row['id'];

	}

	return 0;

}

// A signed call to the API with the seller's token: function ($method,
// $path, $query = array(), $body = null, $options = array()) answering
// array(ok, status, data, error), data always an array and ok only for
// TikTok's code 0. $body is sent as JSON; $options may raise timeout and
// max_body for a large answer. Null when there is no connection or no
// application.
function mp_tiktok_shop_api_call() {

	$connection_id = mp_tiktok_shop_connection_id();
	$app = pg_connect_app('tiktok_shop');

	if (($connection_id <= 0) || !pg_connect_app_ready($app)) {

		return null;

	}

	return function ($method, $path, $query = array(), $body = null, $options = array()) use ($connection_id, $app) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

		$json = ($body === null) ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$result = array('ok' => false, 'status' => 0, 'data' => array(), 'error' => '');

		for ($attempt = 0; $attempt < 2; $attempt++) {

			$token = pg_connect_access_token($connection_id, array(), $attempt > 0);

			if (!$token['ok']) {

				$result['error'] = $token['error'];

				return $result;

			}

			$request = array(
				'headers'  => array('Content-Type: application/json', 'Accept: application/json', 'x-tts-access-token: ' . $token['token']),
				'timeout'  => isset($options['timeout']) ? (int)$options['timeout'] : 30,
				'max_body' => isset($options['max_body']) ? (int)$options['max_body'] : 4194304,
				'agent'    => 'marketplace'
			);

			if ($json !== '') {

				$request['body'] = $json;

			}

			$answer = api_http_request($method, pg_tiktok_shop_signed_url($app['client_id'], $app['client_secret'], $path, $query, $json, time()), $request);

			$data = json_decode((string)$answer['body'], true);

			$result = array(
				'ok'     => $answer['ok'] && is_array($data) && isset($data['code']) && ((int)$data['code'] === 0),
				'status' => (int)$answer['status'],
				'data'   => is_array($data) ? $data : array(),
				'error'  => (string)$answer['error']
			);

			if ($result['ok'] || !pg_tiktok_shop_token_expired($result)) {

				break;

			}

		}

		return $result;

	};

}

// The shops of the seller's authorization and the warehouses of the shop
// the account chose, or of its only shop. $call is mp_tiktok_shop_api_call()'s
// shape; tests pass recorded answers. Answers mp_ok() with data['choices'],
// or mp_error() saying what to set up on TikTok Shop.
function mp_tiktok_shop_read_choices($account, $call) {

	$shops = call_user_func($call, 'GET', '/authorization/202309/shops');

	if (!$shops['ok']) {

		return mp_error(pg_tiktok_shop_error_text($shops), pg_tiktok_shop_retry($shops));

	}

	$shop_choices = pg_tiktok_shop_shop_choices(isset($shops['data']['data']) ? $shops['data']['data'] : array());

	if (!$shop_choices) {

		return mp_error(lang('The TikTok Shop authorization names no shop in a market TikTok Shop sells in. Authorize the app as the seller of a shop, then test again.'));

	}

	$chosen = (isset($account['credentials']['shop']) && is_string($account['credentials']['shop'])) ? $account['credentials']['shop'] : '';

	if (!isset($shop_choices[$chosen])) {

		$chosen = (count($shop_choices) === 1) ? (string)key($shop_choices) : '';

	}

	$choices = array('shop' => $shop_choices, 'warehouse' => array());

	// With several shops and none chosen yet, the warehouses wait for the
	// choice: they belong to one shop.
	if ($chosen === '') {

		return mp_ok(array('choices' => $choices));

	}

	$parts = pg_tiktok_shop_shop_parts($chosen);

	$warehouses = call_user_func($call, 'GET', '/logistics/202309/warehouses', array('shop_cipher' => $parts['cipher']));

	if (!$warehouses['ok']) {

		return mp_error(pg_tiktok_shop_error_text($warehouses), pg_tiktok_shop_retry($warehouses));

	}

	$choices['warehouse'] = pg_tiktok_shop_warehouse_choices(isset($warehouses['data']['data']) ? $warehouses['data']['data'] : array());

	if (!$choices['warehouse']) {

		return mp_error(lang('The TikTok shop has no enabled sales warehouse yet. Add one in Seller Center, then test again.'));

	}

	return mp_ok(array('choices' => $choices));

}

// The connection to TikTok Shop works and the account's choices are read.
// $call replaces the calls to TikTok in tests (mp_tiktok_shop_read_choices()).
function mp_tiktok_shop_test_credentials($account, $call = null) {

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	return mp_tiktok_shop_read_choices($account, $call);

}

/* ------------------------------------------------------------ categories */

// The shop the account chose: its region and cipher, both '' before one is
// chosen and saved.
function mp_tiktok_shop_shop($account) {

	$value = (isset($account['credentials']['shop']) && is_string($account['credentials']['shop'])) ? $account['credentials']['shop'] : '';

	return pg_tiktok_shop_shop_parts($value);

}

// The key the account's categories are cached under, its shop's market
// (pg_tiktok_shop_category_key()); '' before a shop is chosen, the
// provider's then.
function mp_tiktok_shop_category_key($account) {

	$shop = mp_tiktok_shop_shop($account);

	return pg_tiktok_shop_category_key($shop['region']);

}

// The categories of the account's shop (Get Categories), in the tree its
// market must use, as cache rows (pg_tiktok_shop_category_rows()): leaves
// the shop may not list in are left out. $call replaces the call to TikTok
// in tests. An empty answer is an error, never an empty cache.
function mp_tiktok_shop_category_tree($account, $call = null) {

	$shop = mp_tiktok_shop_shop($account);

	if (($shop['cipher'] === '') || (pg_tiktok_shop_category_key($shop['region']) === '')) {

		return mp_error(lang('Choose the account\'s TikTok shop and save it first.'));

	}

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	$answer = call_user_func($call, 'GET', '/product/202309/categories', array(
		'shop_cipher'      => $shop['cipher'],
		'category_version' => pg_tiktok_shop_category_version($shop['region'])
	), null, array('timeout' => 120, 'max_body' => 67108864));

	if (!$answer['ok']) {

		return mp_error(pg_tiktok_shop_error_text($answer), pg_tiktok_shop_retry($answer));

	}

	$rows = pg_tiktok_shop_category_rows(isset($answer['data']['data']) ? $answer['data']['data'] : array());

	if (!$rows) {

		return mp_error(lang('TikTok Shop returned no categories the shop may list in.'));

	}

	return mp_ok(array('categories' => $rows));

}

// The product and sales attributes of one leaf category (Get Category
// Attributes) as attribute rows (pg_tiktok_shop_attribute_rows()), asked in
// the tree the categories were read from. An id that is not a number is
// never sent.
function mp_tiktok_shop_category_attributes($account, $category_id, $call = null) {

	$category_id = trim((string)$category_id);

	if (preg_match('/^[0-9]{1,20}$/', $category_id) !== 1) {

		return mp_error(lang('No category to ask about.'));

	}

	$shop = mp_tiktok_shop_shop($account);

	if (($shop['cipher'] === '') || (pg_tiktok_shop_category_key($shop['region']) === '')) {

		return mp_error(lang('Choose the account\'s TikTok shop and save it first.'));

	}

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	$answer = call_user_func($call, 'GET', '/product/202309/categories/' . $category_id . '/attributes', array(
		'shop_cipher'      => $shop['cipher'],
		'category_version' => pg_tiktok_shop_category_version($shop['region'])
	), null, array('timeout' => 60, 'max_body' => 16777216));

	if (!$answer['ok']) {

		return mp_error(pg_tiktok_shop_error_text($answer), pg_tiktok_shop_retry($answer));

	}

	return mp_ok(array('attributes' => pg_tiktok_shop_attribute_rows(isset($answer['data']['data']) ? $answer['data']['data'] : array())));

}
