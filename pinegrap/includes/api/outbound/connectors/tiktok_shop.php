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
 * create_listings() uploads an article's pictures and creates its product
 * with one SKU a product, or edits the product an earlier send made, found
 * by its seller SKUs; TikTok audits it, and listing_status() reads the
 * audit's outcome back by seller SKU.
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
		'category_attributes' => 'mp_tiktok_shop_category_attributes',
		'create_listings'     => 'mp_tiktok_shop_create_listings',
		'listing_status'      => 'mp_tiktok_shop_listing_status'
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
// max_body for a large answer, or carry a form as 'multipart' (body,
// content_type: pg_tiktok_shop_image_multipart()), which is sent as it is
// and, as TikTok signs it, left out of the signature. Null when there is no
// connection or no application.
function mp_tiktok_shop_api_call() {

	$connection_id = mp_tiktok_shop_connection_id();
	$app = pg_connect_app('tiktok_shop');

	if (($connection_id <= 0) || !pg_connect_app_ready($app)) {

		return null;

	}

	return function ($method, $path, $query = array(), $body = null, $options = array()) use ($connection_id, $app) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

		$json = ($body === null) ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$multipart = (isset($options['multipart']) && is_array($options['multipart'])) ? $options['multipart'] : null;
		$result = array('ok' => false, 'status' => 0, 'data' => array(), 'error' => '');

		for ($attempt = 0; $attempt < 2; $attempt++) {

			$token = pg_connect_access_token($connection_id, array(), $attempt > 0);

			if (!$token['ok']) {

				$result['error'] = $token['error'];

				return $result;

			}

			$request = array(
				'headers'  => array('Content-Type: ' . (($multipart !== null) ? $multipart['content_type'] : 'application/json'), 'Accept: application/json', 'x-tts-access-token: ' . $token['token']),
				'timeout'  => isset($options['timeout']) ? (int)$options['timeout'] : 30,
				'max_body' => isset($options['max_body']) ? (int)$options['max_body'] : 4194304,
				'agent'    => 'marketplace'
			);

			if ($multipart !== null) {

				$request['body'] = (string)$multipart['body'];

			} elseif ($json !== '') {

				$request['body'] = $json;

			}

			$answer = api_http_request($method, pg_tiktok_shop_signed_url($app['client_id'], $app['client_secret'], $path, $query, ($multipart !== null) ? '' : $json, time()), $request);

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

/* -------------------------------------------------------------- listings */

// The rate from the base currency to $currency today (1 for the same
// currency), or null when none is recorded (Settings › Currencies).
function mp_tiktok_shop_rate($currency) {

	$base = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : '';

	if ($base === strtoupper($currency)) {

		return 1.0;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php');

	$rate = pg_currency_rate($currency, date('Y-m-d'));

	// The table holds base units per unit of $currency; the price needs the
	// other way round.
	return is_array($rate) ? pg_tiktok_shop_market_rate($rate['rate']) : null;

}

// The content of one of this site's pictures from its address, or null for
// an address that is not one of its files or a file that cannot be read or
// is over the 10 MB TikTok takes.
function mp_tiktok_shop_image_bytes($url) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/etsy.php');

	$base = (defined('URL_SCHEME') ? URL_SCHEME : 'https://')
		. (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
		. (defined('PATH') ? PATH : '/');

	$name = pg_etsy_image_file_name($url, $base);

	if (($name === '') || !defined('FILE_DIRECTORY_PATH')) {

		return null;

	}

	$file = FILE_DIRECTORY_PATH . '/' . $name;

	if (!is_file($file) || (filesize($file) > 10485760)) {

		return null;

	}

	$bytes = file_get_contents($file);

	return ($bytes === false) ? null : $bytes;

}

// The ids of the category's sales attributes (colour, size …), as the
// pairing read them (the cache mp_category_attributes() keeps).
function mp_tiktok_shop_sales_attributes($account, $category_id) {

	$sales = array();

	$loaded = mp_category_attributes($account, $category_id);

	foreach ((!empty($loaded['ok']) && isset($loaded['data']['attributes'])) ? (array)$loaded['data']['attributes'] : array() as $definition) {

		if (!empty($definition['is_variant'])) {

			$sales[(string)$definition['attribute_id']] = true;

		}

	}

	return $sales;

}

// The same verdict for every item: SKU => ok, error.
function mp_tiktok_shop_verdicts($items, $ok, $error) {

	$results = array();

	foreach ($items as $item) {

		$results[(string)$item['code']] = array('ok' => $ok, 'error' => $ok ? '' : (string)$error);

	}

	return $results;

}

// List one article's items on the account's TikTok shop as one product with
// a SKU a product.
//
// Refused before any call, as an article (mp_sync_send_listings() writes it
// on the article's row): no shop or warehouse chosen, no paired category, a
// product without a picture or a weight, a code or title TikTok would
// refuse in the shop's market, products the category's sales attributes
// cannot tell apart (pg_tiktok_shop_variants_problem()), a picture that is
// not JPEG, PNG or WebP, no rate to the shop's currency, no price.
//
// Then the shop's products are searched by the article's codes: a product an
// earlier send made is edited (Edit Product, its SKUs kept by their ids),
// otherwise one is created. The pictures are uploaded first as files, up to
// 9. TikTok answers at once but audits the product afterwards, so an
// accepted call is every SKU's ok and the audit's outcome is read later by
// listing_status. A failure TikTok may get over (no answer, a limit, a
// fault on its side) gives the article back to the queue; a refusal is
// every SKU's verdict.
//
// $call, $rate and $read replace TikTok, the rate table and the files in
// tests; $sales the category's sales attribute ids (null reads the cache).
function mp_tiktok_shop_create_listings($account, $items, $call = null, $rate = null, $read = null, $sales = null) {

	$items = array_values((array)$items);

	$shop = mp_tiktok_shop_shop($account);

	$warehouse = (isset($account['credentials']['warehouse']) && is_scalar($account['credentials']['warehouse'])) ? trim((string)$account['credentials']['warehouse']) : '';

	$markets = pg_tiktok_shop_markets();

	if (($shop['cipher'] === '') || !isset($markets[$shop['region']]) || ($warehouse === '')) {

		return mp_error(lang('Choose the TikTok Shop account\'s shop and warehouse first: test the connection, then pick them.'));

	}

	if (!$items) {

		return mp_ok(array('task_id' => '', 'results' => array()));

	}

	$category_id = (string)$items[0]['category_id'];

	if (preg_match('/^[0-9]{1,20}$/', $category_id) !== 1) {

		return mp_error(lang('Pair the article with a TikTok Shop category on Listings first.'));

	}

	foreach ($items as $item) {

		if (empty($item['images'])) {

			return mp_error(lang(array('string' => '{var:1} has no picture. TikTok Shop lists a product only with one.', 'vars' => array((string)$item['code']))));

		}

		if (pg_tiktok_shop_weight_kg(isset($item['weight']) ? $item['weight'] : 0) === '') {

			return mp_error(lang(array('string' => '{var:1} has no weight. TikTok Shop needs the package weight; type it on the product first.', 'vars' => array((string)$item['code']))));

		}

		$problem = pg_tiktok_shop_sku_problem((string)$item['code'], $shop['region']);

		if ($problem !== '') {

			return mp_error($problem);

		}

	}

	$problem = pg_tiktok_shop_title_problem(pg_tiktok_shop_listing_title($items), $shop['region']);

	if ($problem !== '') {

		return mp_error($problem);

	}

	if (mb_strlen(pg_tiktok_shop_description($items)) > 10000) {

		return mp_error(lang('TikTok Shop takes a description of up to 10,000 characters; shorten the product\'s description first.'));

	}

	$sales = ($sales === null) ? mp_tiktok_shop_sales_attributes($account, $category_id) : (array)$sales;

	$problem = pg_tiktok_shop_variants_problem($items, $sales);

	if ($problem !== '') {

		return mp_error($problem);

	}

	$read = ($read === null) ? 'mp_tiktok_shop_image_bytes' : $read;

	$files = array();

	foreach (pg_tiktok_shop_listing_images($items) as $url) {

		$name = basename((string)parse_url($url, PHP_URL_PATH));

		$bytes = call_user_func($read, $url);

		$type = ($bytes === null) ? '' : pg_tiktok_shop_image_type($bytes);

		if ($type === '') {

			return mp_error(lang(array('string' => 'The picture {var:1} cannot be read as a JPEG, PNG or WebP file of up to 10 MB, so it cannot be uploaded to TikTok Shop.', 'vars' => array($name))));

		}

		$files[] = array('name' => $name, 'bytes' => $bytes, 'type' => $type);

	}

	$currency = $markets[$shop['region']];

	$rate = ($rate === null) ? mp_tiktok_shop_rate($currency) : $rate;

	if (!is_numeric($rate) || ((float)$rate <= 0)) {

		return mp_error(lang(array(
			'string' => 'There is no exchange rate from {var:1} to {var:2} yet, so the price on TikTok Shop cannot be worked out.',
			'vars'   => array(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $currency)
		)));

	}

	$prices = array();

	$codes = array();

	foreach ($items as $item) {

		$code = (string)$item['code'];

		$codes[] = $code;

		$prices[$code] = pg_tiktok_shop_price(isset($item['price_major']) ? $item['price_major'] : 0, $rate, $currency);

		if ($prices[$code] === '') {

			return mp_error(lang(array('string' => '{var:1} has no price.', 'vars' => array($code))));

		}

	}

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	// The product an earlier send made, found by its seller SKUs: TikTok
	// keeps no listing by SKU, and a second create would list it twice.
	$search = call_user_func($call, 'POST', '/product/202502/products/search',
		array('shop_cipher' => $shop['cipher'], 'page_size' => '100'), array('seller_skus' => $codes));

	if (!$search['ok']) {

		return mp_error(pg_tiktok_shop_error_text($search), pg_tiktok_shop_retry($search));

	}

	$found = pg_tiktok_shop_found_product(isset($search['data']['data']) ? $search['data']['data'] : array(), $codes);

	$uris = array();

	foreach ($files as $file) {

		$upload = call_user_func($call, 'POST', '/product/202309/images/upload', array(), null, array(
			'multipart' => pg_tiktok_shop_image_multipart($file['name'], $file['bytes'], $file['type'], 'pg' . bin2hex(random_bytes(12))),
			'timeout'   => 120
		));

		$uri = (isset($upload['data']['data']['uri']) && is_string($upload['data']['data']['uri'])) ? trim($upload['data']['data']['uri']) : '';

		if (!$upload['ok'] || ($uri === '')) {

			if (pg_tiktok_shop_retry($upload)) {

				return mp_error(pg_tiktok_shop_error_text($upload), true);

			}

			return mp_ok(array('task_id' => '', 'results' => mp_tiktok_shop_verdicts($items, false, $upload['ok']
				? lang('TikTok Shop named no address for an uploaded picture.')
				: pg_tiktok_shop_error_text($upload))));

		}

		$uris[] = $uri;

	}

	$body = pg_tiktok_shop_product_body($items, array(
		'category_id'      => $category_id,
		'category_version' => pg_tiktok_shop_category_version($shop['region']),
		'warehouse_id'     => $warehouse,
		'currency'         => $currency,
		'weight'           => pg_tiktok_shop_weight_kg($items[0]['weight'])
	), $prices, $uris, $sales, ($found !== null) ? $found['sku_ids'] : array());

	$answer = ($found !== null)
		? call_user_func($call, 'PUT', '/product/202309/products/' . $found['product_id'], array('shop_cipher' => $shop['cipher']), $body)
		: call_user_func($call, 'POST', '/product/202309/products', array('shop_cipher' => $shop['cipher']), $body);

	if (!$answer['ok']) {

		if (pg_tiktok_shop_retry($answer)) {

			return mp_error(pg_tiktok_shop_error_text($answer), true);

		}

		return mp_ok(array('task_id' => '', 'results' => mp_tiktok_shop_verdicts($items, false, pg_tiktok_shop_error_text($answer))));

	}

	return mp_ok(array('task_id' => '', 'results' => mp_tiktok_shop_verdicts($items, true, '')));

}

// Where each SKU's product stands on the account's shop after TikTok's
// audit (pg_tiktok_shop_listing_state()): data['listings'], SKU => state.
// One Search Products call a hundred codes, and one Get Product call for
// each refused or deactivated product, whose answer carries the reasons. A
// SKU the shop has no product with is unknown. $call replaces TikTok in
// tests.
function mp_tiktok_shop_listing_status($account, $codes, $call = null) {

	$shop = mp_tiktok_shop_shop($account);

	if ($shop['cipher'] === '') {

		return mp_error(lang('Choose the account\'s TikTok shop and save it first.'));

	}

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	$codes = array_values(array_filter(array_unique(array_map('strval', (array)$codes)), 'strlen'));

	$listings = array();

	$reasons = array();

	foreach (array_chunk($codes, 100) as $chunk) {

		$search = call_user_func($call, 'POST', '/product/202502/products/search',
			array('shop_cipher' => $shop['cipher'], 'page_size' => '100'), array('seller_skus' => $chunk));

		if (!$search['ok']) {

			return mp_error(pg_tiktok_shop_error_text($search), pg_tiktok_shop_retry($search));

		}

		$products = (isset($search['data']['data']['products']) && is_array($search['data']['data']['products'])) ? $search['data']['data']['products'] : array();

		foreach ($products as $product) {

			$id = (is_array($product) && isset($product['id']) && is_scalar($product['id'])) ? trim((string)$product['id']) : '';

			$status = (isset($product['status']) && is_string($product['status'])) ? strtoupper($product['status']) : '';

			if (($id === '') || ($status === 'DELETED')) {

				continue;

			}

			if (in_array($status, array('FAILED', 'PLATFORM_DEACTIVATED', 'FREEZE'), true) && !isset($reasons[$id])) {

				$detail = call_user_func($call, 'GET', '/product/202309/products/' . $id, array('shop_cipher' => $shop['cipher']));

				if (!$detail['ok'] && pg_tiktok_shop_retry($detail)) {

					return mp_error(pg_tiktok_shop_error_text($detail), true);

				}

				$reasons[$id] = $detail['ok'] ? pg_tiktok_shop_audit_reasons(isset($detail['data']['data']) ? $detail['data']['data'] : array()) : array();

			}

			$state = pg_tiktok_shop_listing_state($status, $id, isset($reasons[$id]) ? $reasons[$id] : array());

			foreach ((isset($product['skus']) && is_array($product['skus'])) ? $product['skus'] : array() as $sku) {

				$code = (is_array($sku) && isset($sku['seller_sku']) && is_scalar($sku['seller_sku'])) ? (string)$sku['seller_sku'] : '';

				if (in_array($code, $chunk, true) && !isset($listings[$code])) {

					$listings[$code] = $state;

				}

			}

		}

	}

	foreach ($codes as $code) {

		if (!isset($listings[$code])) {

			$listings[$code] = array('state' => 'unknown');

		}

	}

	return mp_ok(array('listings' => $listings));

}
