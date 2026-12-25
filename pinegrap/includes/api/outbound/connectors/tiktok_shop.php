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
 * pull_orders() reads the orders changed since the last pull (Get Order
 * List, oldest change first) and their details (Get Order Detail, 50 a
 * call) as packages, one a TikTok package; ship_package() reports a parcel
 * the shop recorded with Ship Package, its shipping provider matched from
 * the parcel's carrier among those of the package's delivery option.
 *
 * push_stock_price() sends the queue's stock and price, one product a call
 * of Update Inventory and of Update Price, the SKU ids looked up by seller
 * SKU first.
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

// Seconds one stock and price batch may spend calling TikTok; what is left
// waits for the next pass.
if (!defined('PG_TIKTOK_SHOP_PUSH_BUDGET')) {
	define('PG_TIKTOK_SHOP_PUSH_BUDGET', 20);
}

// Pages of one Search Products read at most: a hundred codes can match more
// than a hundred products, a deleted product keeping its seller SKUs.
if (!defined('PG_TIKTOK_SHOP_SEARCH_PAGES')) {
	define('PG_TIKTOK_SHOP_SEARCH_PAGES', 10);
}

function mp_tiktok_shop_connector() {

	return array(
		'test_credentials'    => 'mp_tiktok_shop_test_credentials',
		'category_key'        => 'mp_tiktok_shop_category_key',
		'category_tree'       => 'mp_tiktok_shop_category_tree',
		'category_attributes' => 'mp_tiktok_shop_category_attributes',
		'create_listings'     => 'mp_tiktok_shop_create_listings',
		'listing_status'      => 'mp_tiktok_shop_listing_status',
		'push_stock_price'    => 'mp_tiktok_shop_push_stock_price',
		'pull_orders'         => 'mp_tiktok_shop_pull_orders',
		'order_stage'         => 'mp_tiktok_shop_order_stage',
		'order_line_cancels'  => 'mp_tiktok_shop_order_line_cancels',
		'ship_package'        => 'mp_tiktok_shop_ship_package'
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
// array(ok, status, data, error, headers), data always an array, headers
// with lower-case names (Retry-After of a throttled call), and ok only for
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
				'agent'    => 'marketplace',
				'response_headers' => true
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
				'error'  => (string)$answer['error'],
				'headers' => isset($answer['headers']) ? (array)$answer['headers'] : array()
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

// The shop's products holding any of the seller SKUs $codes (Search
// Products), from every page of the answer up to
// PG_TIKTOK_SHOP_SEARCH_PAGES: array(ok, answer (the last call's), products
// (data.products of each page, in order)). $between, given the answer, runs
// before each further page (the pace of a stock and price batch).
function mp_tiktok_shop_search_products($call, $cipher, $codes, $between = null) {

	$products = array();

	$token = '';

	$answer = array('ok' => false, 'status' => 0, 'data' => array(), 'error' => '');

	for ($page = 0; $page < PG_TIKTOK_SHOP_SEARCH_PAGES; $page++) {

		$query = array('shop_cipher' => $cipher, 'page_size' => '100');

		if ($token !== '') {

			$query['page_token'] = $token;

		}

		$answer = call_user_func($call, 'POST', '/product/202502/products/search', $query, array('seller_skus' => array_values($codes)));

		if (!$answer['ok']) {

			return array('ok' => false, 'answer' => $answer, 'products' => $products);

		}

		$data = (isset($answer['data']['data']) && is_array($answer['data']['data'])) ? $answer['data']['data'] : array();

		foreach ((isset($data['products']) && is_array($data['products'])) ? $data['products'] : array() as $product) {

			$products[] = $product;

		}

		$next = pg_tiktok_shop_next_page_token($data);

		// A token TikTok hands back unchanged would read the same page again.
		if (($next === '') || ($next === $token)) {

			break;

		}

		$token = $next;

		if (($between !== null) && ($page + 1 < PG_TIKTOK_SHOP_SEARCH_PAGES)) {

			call_user_func($between, $answer);

		}

	}

	return array('ok' => true, 'answer' => $answer, 'products' => $products);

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

	$images = pg_tiktok_shop_listing_images($items, (defined('URL_SCHEME') ? URL_SCHEME : 'https://')
		. (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
		. (defined('PATH') ? PATH : '/'));

	foreach ($images as $url) {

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
	$search = mp_tiktok_shop_search_products($call, $shop['cipher'], $codes);

	if (!$search['ok']) {

		return mp_error(pg_tiktok_shop_error_text($search['answer']), pg_tiktok_shop_retry($search['answer']));

	}

	$found = pg_tiktok_shop_found_product(array('products' => $search['products']), $codes);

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

		$search = mp_tiktok_shop_search_products($call, $shop['cipher'], $chunk);

		if (!$search['ok']) {

			return mp_error(pg_tiktok_shop_error_text($search['answer']), pg_tiktok_shop_retry($search['answer']));

		}

		foreach ($search['products'] as $product) {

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

/* --------------------------------------------------------- stock, price */

// Stock and price of the queue's rows, one product a call: Update Inventory
// with the shop quantity of each SKU whose product tracks stock at the
// account's warehouse when the account sends stock, Update Price with the
// row's channel price in the shop's currency when it sends prices.
//
// The map keeps no SKU id, so the SKUs are looked up by seller SKU first
// (Search Products, a hundred codes a call). A code with no product is not
// listed yet; a product TikTok deactivated or froze takes nothing; one in
// audit, refused by it or deactivated by the seller takes stock but no price
// (pg_tiktok_shop_update_scope()), so its price waits on its row's reason.
//
// A product is the unit of a call: a throttled answer, no answer, a fault on
// TikTok's side or the time budget defers it and the rest of the batch; the
// next call waits as long as the previous answer asks (pg_tiktok_shop_pace()).
//
// $call, $rate (a number), $sleep, $budget (seconds) and $now replace
// TikTok, the rate table, usleep(), PG_TIKTOK_SHOP_PUSH_BUDGET and the clock
// in tests.
function mp_tiktok_shop_push_stock_price($account, $rows, $call = null, $rate = null, $sleep = null, $budget = null, $now = null) {

	$rows = array_values((array)$rows);

	$with_price = !empty($account['push_price']);

	$with_stock = !empty($account['push_stock']);

	if (!$rows || (!$with_price && !$with_stock)) {

		return mp_ok(array('task_id' => ''));

	}

	$shop = mp_tiktok_shop_shop($account);

	$warehouse = (isset($account['credentials']['warehouse']) && is_scalar($account['credentials']['warehouse'])) ? trim((string)$account['credentials']['warehouse']) : '';

	$markets = pg_tiktok_shop_markets();

	if (($shop['cipher'] === '') || !isset($markets[$shop['region']]) || ($warehouse === '')) {

		return mp_error(lang('Choose the TikTok Shop account\'s shop and warehouse first: test the connection, then pick them.'));

	}

	$currency = $markets[$shop['region']];

	if ($with_price) {

		$rate = ($rate === null) ? mp_tiktok_shop_rate($currency) : $rate;

		if (!is_numeric($rate) || ((float)$rate <= 0)) {

			return mp_error(lang(array(
				'string' => 'There is no exchange rate from {var:1} to {var:2} yet, so the price on TikTok Shop cannot be worked out.',
				'vars'   => array(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $currency)
			)));

		}

	}

	$refused = array();

	$wanted = array();

	foreach ($rows as $row) {

		$product_id = (int)$row['product_id'];

		$code = trim((string)$row['remote_code']);

		$quantity = ($with_stock && !empty($row['tracked'])) ? max(0, (int)$row['quantity']) : null;

		// Untracked stock on an account sending no prices: nothing to say.
		if (!$with_price && ($quantity === null)) {

			continue;

		}

		if ($code === '') {

			$refused[$product_id] = lang(array('string' => '{var:1} is not listed on TikTok Shop yet.', 'vars' => array((string)$product_id)));

			continue;

		}

		$price = null;

		if ($with_price) {

			$price = pg_tiktok_shop_price(isset($row['price_major']) ? $row['price_major'] : 0, $rate, $currency);

			if ($price === '') {

				$refused[$product_id] = lang(array('string' => '{var:1} has no price.', 'vars' => array($code)));

				continue;

			}

		}

		$wanted[$product_id] = array('code' => $code, 'quantity' => $quantity, 'price' => $price);

	}

	if (!$wanted) {

		return mp_ok(array('task_id' => '', 'sent' => 0, 'pushed' => array(), 'refused' => $refused, 'deferred' => array()));

	}

	if ($call === null) {

		$call = mp_tiktok_shop_api_call();

		if ($call === null) {

			return mp_error(lang('Connect a TikTok Shop account on Connections first.'));

		}

	}

	$sleep = ($sleep === null) ? 'usleep' : $sleep;

	$deadline = microtime(true) + (($budget === null) ? PG_TIKTOK_SHOP_PUSH_BUDGET : (float)$budget);

	$wait = 0;

	// The SKU ids, by seller SKU. A failed look-up sends nothing.
	$index = array();

	$codes = array();

	foreach ($wanted as $one) {

		$codes[] = $one['code'];

	}

	foreach (array_chunk(array_values(array_unique($codes)), 100) as $chunk) {

		if ($wait > 0) {

			call_user_func($sleep, $wait);

		}

		// Between pages the batch keeps the pace of its writes.
		$search = mp_tiktok_shop_search_products($call, $shop['cipher'], $chunk, function ($answer) use ($sleep, $now) {

			$pace = pg_tiktok_shop_pace($answer, ($now === null) ? time() : (int)$now);

			if ((int)$pace['wait'] > 0) {

				call_user_func($sleep, (int)$pace['wait']);

			}

		});

		$pace = pg_tiktok_shop_pace($search['answer'], ($now === null) ? time() : (int)$now);

		$wait = (int)$pace['wait'];

		if (!$search['ok']) {

			$retry = pg_tiktok_shop_retry($search['answer']);

			return mp_error(pg_tiktok_shop_error_text($search['answer']), $retry,
				$retry ? array('retry_after' => ($pace['stop'] > 0) ? (int)$pace['stop'] : 30) : array());

		}

		$index = $index + pg_tiktok_shop_sku_index(array('products' => $search['products']));

	}

	// The products to call, each with its SKUs' stock and prices and the
	// rows they stand for.
	$products = array();

	$price_waits = array();

	foreach ($wanted as $product_id => $one) {

		if (!isset($index[$one['code']])) {

			$refused[$product_id] = lang(array('string' => '{var:1} is not listed on TikTok Shop yet.', 'vars' => array($one['code'])));

			continue;

		}

		$found = $index[$one['code']];

		$scope = pg_tiktok_shop_update_scope($found['status']);

		if ($scope === '') {

			$refused[$product_id] = lang(array('string' => 'TikTok Shop has deactivated or frozen the product of {var:1}, so its stock and price cannot be changed.', 'vars' => array($one['code'])));

			continue;

		}

		if (($scope === 'stock') && ($one['price'] !== null)) {

			// Update Price takes a live product only.
			if ($one['quantity'] === null) {

				$refused[$product_id] = lang(array('string' => 'The price of {var:1} is sent once TikTok Shop approves its product.', 'vars' => array($one['code'])));

				continue;

			}

			$price_waits[$product_id] = true;

			$one['price'] = null;

		}

		$remote = $found['product_id'];

		if (!isset($products[$remote])) {

			$products[$remote] = array('stock' => array(), 'price' => array(), 'rows' => array());

		}

		if ($one['quantity'] !== null) {

			$products[$remote]['stock'][$found['sku_id']] = $one['quantity'];

		}

		if ($one['price'] !== null) {

			$products[$remote]['price'][$found['sku_id']] = $one['price'];

		}

		$products[$remote]['rows'][$found['sku_id']] = $product_id;

	}

	$pushed = array();

	$deferred = array();

	$failure = null;

	$stop = 0;

	foreach ($products as $remote => $product) {

		if (($stop > 0) || ($failure !== null) || (microtime(true) >= $deadline)) {

			$deferred = array_merge($deferred, array_values($product['rows']));

			continue;

		}

		$failed = array();

		$calls = array();

		if ($product['stock']) {

			$calls[] = array('/product/202309/products/' . $remote . '/inventory/update', pg_tiktok_shop_inventory_body($product['stock'], $warehouse), $product['stock']);

		}

		if ($product['price']) {

			$calls[] = array('/product/202309/products/' . $remote . '/prices/update', pg_tiktok_shop_price_body($product['price'], $currency), $product['price']);

		}

		foreach ($calls as $one) {

			if (($stop > 0) || ($failure !== null)) {

				break;

			}

			if ($wait > 0) {

				call_user_func($sleep, $wait);

			}

			$answer = call_user_func($call, 'POST', $one[0], array('shop_cipher' => $shop['cipher']), $one[1]);

			$pace = pg_tiktok_shop_pace($answer, ($now === null) ? time() : (int)$now);

			$wait = (int)$pace['wait'];

			$stop = max($stop, (int)$pace['stop']);

			if (!$answer['ok'] && pg_tiktok_shop_retry($answer)) {

				$failure = $answer;

				break;

			}

			// A refused call refuses the SKUs it carried; Update Inventory
			// answers code 0 with the SKUs it could not change.
			$errors = $answer['ok']
				? pg_tiktok_shop_inventory_errors(isset($answer['data']['data']) ? $answer['data']['data'] : array())
				: array_fill_keys(array_keys($one[2]), pg_tiktok_shop_error_text($answer));

			foreach ($errors as $sku_id => $error) {

				if (isset($product['rows'][$sku_id]) && !isset($failed[$sku_id])) {

					$failed[$sku_id] = $error;

				}

			}

		}

		// Stopped part-way: the whole product goes again, as both calls
		// set a value and can be repeated.
		if (($stop > 0) || ($failure !== null)) {

			$deferred = array_merge($deferred, array_values($product['rows']));

			continue;

		}

		foreach ($product['rows'] as $sku_id => $product_id) {

			if (isset($failed[$sku_id])) {

				$refused[$product_id] = $failed[$sku_id];

			} elseif (isset($price_waits[$product_id])) {

				$refused[$product_id] = lang(array('string' => 'The stock of {var:1} was sent; its price is sent once TikTok Shop approves its product.', 'vars' => array($wanted[$product_id]['code'])));

			} else {

				$pushed[] = $product_id;

			}

		}

	}

	// A limit TikTok named waits as long as it said; another fault on its
	// side half a minute; the time budget the next pass.
	$retry_after = ($stop > 0) ? $stop : (($failure !== null) ? 30 : 0);

	// Nothing went through and nothing was refused: the batch failed as a
	// whole, so its rows count an attempt and back off.
	if (($failure !== null) && !$pushed && !$refused) {

		return mp_error(pg_tiktok_shop_error_text($failure), true, array('retry_after' => $retry_after));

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

// The cancelled packages of one Get Order Detail answer's orders: the
// earlier packages each order's detail no longer names
// (pg_tiktok_shop_vanished_packages()). The map rows are read once for the
// answer; the packages the answer's other orders name count as theirs, so
// two orders combined into one package in the same answer keep their
// earlier packages too.
function mp_tiktok_shop_vanished($orders, $earlier) {

	$named = array();

	foreach ($orders as $order) {

		$id = is_array($order) ? pg_tiktok_shop_text($order, 'id') : '';

		if ($id !== '') {

			$named[$id] = pg_tiktok_shop_order_package_ids($order);

		}

	}

	if (!$named) {

		return array();

	}

	$package_ids = array();

	foreach ($named as $ids) {

		$package_ids = array_merge($package_ids, $ids);

	}

	$rows = call_user_func($earlier, array_map('strval', array_keys($named)), array_values(array_unique($package_ids)));

	$rows = is_array($rows) ? array_values($rows) : array();

	foreach ($named as $order_id => $ids) {

		foreach ($ids as $package_id) {

			$rows[] = array('remote_order_id' => (string) $order_id, 'remote_package_id' => $package_id, 'remote_status' => '');

		}

	}

	$packages = array();

	foreach ($orders as $order) {

		if (is_array($order)) {

			foreach (pg_tiktok_shop_vanished_packages($order, $rows) as $package) {

				$packages[] = $package;

			}

		}

	}

	return $packages;

}

// The account's map rows of these TikTok orders, and the rows of any order
// holding one of these package ids: remote_order_id, remote_package_id,
// remote_status. A failed read answers none, so nothing is cancelled.
function mp_tiktok_shop_earlier_packages($account, $order_ids, $package_ids) {

	$quote = function ($ids) {

		$list = array();

		foreach ($ids as $id) {

			$list[] = "'" . e((string) $id) . "'";

		}

		return implode(', ', $list);

	};

	$where = array();

	if ($order_ids) {

		$where[] = 'remote_order_id IN (' . $quote($order_ids) . ')';

	}

	if ($package_ids) {

		$where[] = 'remote_package_id IN (' . $quote($package_ids) . ')';

	}

	if (!$where) {

		return array();

	}

	$rows = db_items("SELECT remote_order_id, remote_package_id, remote_status FROM marketplace_order_map
		WHERE (account_id = '" . e((int) $account['id']) . "') AND (" . implode(' OR ', $where) . ")");

	return is_array($rows) ? $rows : array();

}

// The orders of the account's shop changed since $since, as packages
// (pg_tiktok_shop_order_packages()).
//
// One window a pass (pg_tiktok_shop_order_window()), read oldest change
// first by Get Order List, 100 a page and twenty pages at most; the orders
// of a page that are no longer UNPAID or ON_HOLD are read again by Get Order
// Detail, 50 a call. An order still waiting is passed by: paying or leaving
// the hold changes it, so a later window brings it.
//
// The cursor moves to the window's end once the last page was read
// (data['read_to'], data['complete']). A pass that stops before it (the
// page cap, a throttled call, another fault) moves the cursor to the latest
// change of the pages read through, so the next pass reads on from five
// minutes before it, the importer skipping what it has; asking the same
// window again would read the same pages and never reach the rest. Only a
// fault with nothing read through keeps the cursor and answers the error.
//
// An order whose detail no longer names a package imported before (items
// imported under the order's id that TikTok gave a package since, a split in
// Seller Center) also answers that package cancelled
// (pg_tiktok_shop_vanished_packages()): TikTok never names the old id again,
// and the importer cancels its order before the new package takes the stock.
//
// $call and $now replace TikTok and the clock in tests, $earlier the map rows
// (mp_tiktok_shop_earlier_packages()).
function mp_tiktok_shop_pull_orders($account, $since, $call = null, $now = null, $earlier = null) {

	$shop = mp_tiktok_shop_shop($account);

	$markets = pg_tiktok_shop_markets();

	if (($shop['cipher'] === '') || !isset($markets[$shop['region']])) {

		return mp_error(lang('Choose the TikTok Shop account\'s shop first: test the connection, then pick it.'));

	}

	$now = ($now === null) ? time() : (int)$now;

	$window = pg_tiktok_shop_order_window($since, $now);

	if ($window === null) {

		return mp_ok(array('packages' => array(), 'complete' => false));

	}

	list($start, $end) = $window;

	$call = ($call === null) ? mp_tiktok_shop_api_call() : $call;

	if ($call === null) {

		return mp_error(lang('TikTok Shop is not connected. Connect it on Connections first.'), true);

	}

	if ($earlier === null) {

		$earlier = function ($order_ids, $package_ids) use ($account) {

			return mp_tiktok_shop_earlier_packages($account, $order_ids, $package_ids);

		};

	}

	$notice = lang('TikTok Shop gave no buyer address for this order. Ship it from TikTok Shop Seller Center.');

	$packages = array();

	// The latest change of the pages read through: the list is sorted by it.
	$latest = 0;

	$token = '';

	$failure = null;

	for ($page = 0; $page < pg_tiktok_shop_order_pages(); $page++) {

		$answer = call_user_func($call, 'POST', '/order/202309/orders/search', pg_tiktok_shop_orders_query($shop['cipher'], $token),
			array('update_time_ge' => $start, 'update_time_lt' => $end), array('max_body' => 8388608));

		if (!$answer['ok']) {

			$failure = $answer;

			break;

		}

		$data = isset($answer['data']['data']) && is_array($answer['data']['data']) ? $answer['data']['data'] : array();

		$ids = array();

		$page_latest = 0;

		foreach ((isset($data['orders']) && is_array($data['orders'])) ? $data['orders'] : array() as $order) {

			if (!is_array($order)) {

				continue;

			}

			if (isset($order['update_time']) && is_numeric($order['update_time'])) {

				$page_latest = max($page_latest, (int)$order['update_time']);

			}

			$id = pg_tiktok_shop_text($order, 'id');

			if (($id !== '') && !pg_tiktok_shop_order_waits(pg_tiktok_shop_text($order, 'status'))) {

				$ids[$id] = true;

			}

		}

		$read = array();

		foreach (array_chunk(array_keys($ids), 50) as $chunk) {

			$detail = call_user_func($call, 'GET', '/order/202507/orders',
				array('shop_cipher' => $shop['cipher'], 'ids' => implode(',', $chunk)), null, array('max_body' => 8388608));

			if (!$detail['ok']) {

				$failure = $detail;

				break;

			}

			$orders = (isset($detail['data']['data']['orders']) && is_array($detail['data']['data']['orders'])) ? $detail['data']['data']['orders'] : array();

			foreach ($orders as $order) {

				if (is_array($order)) {

					foreach (pg_tiktok_shop_order_packages($order, $markets[$shop['region']], $notice) as $package) {

						$read[] = $package;

					}

				}

			}

			foreach (mp_tiktok_shop_vanished($orders, $earlier) as $package) {

				$read[] = $package;

			}

		}

		// A page whose details failed is not read through: its packages are
		// still imported, but the cursor does not pass its orders.
		$packages = array_merge($packages, $read);

		if ($failure !== null) {

			break;

		}

		$latest = max($latest, $page_latest);

		$token = pg_tiktok_shop_text($data, 'next_page_token');

		if ($token === '') {

			return mp_ok(array('packages' => $packages, 'complete' => true, 'read_to' => $end));

		}

	}

	if ($latest > $start + 300) {

		return mp_ok(array('packages' => $packages, 'complete' => true, 'read_to' => min($latest, $end)));

	}

	if (($failure !== null) && (pg_tiktok_shop_pace($failure, $now)['stop'] === 0)) {

		return mp_error(pg_tiktok_shop_error_text($failure), pg_tiktok_shop_retry($failure), array('packages' => $packages, 'complete' => false));

	}

	// Throttled, or the page cap inside five minutes of changes: the window
	// is asked again on the next pass.
	return mp_ok(array('packages' => $packages, 'complete' => false));

}

// Where an order stands, from the status its package is kept under
// (pg_tiktok_shop_order_stage()).
function mp_tiktok_shop_order_stage($remote_status) {

	return pg_tiktok_shop_order_stage($remote_status);

}

// The lines of a package TikTok marks cancelled while the package goes on
// (pg_tiktok_shop_package_cancelled_lines()): mp_import_order() takes them
// off the order it imported. A line missing from the answer is not one.
function mp_tiktok_shop_order_line_cancels($package) {

	return (is_array($package) && isset($package['cancelled_lines']) && is_array($package['cancelled_lines']))
		? $package['cancelled_lines'] : array();

}

// Report a parcel the shop recorded to TikTok with Ship Package: its
// tracking number and the shipping provider of the package's delivery
// option matched from the parcel's carrier, as mp_sync_ship_pending() sends
// it. The parcel is $package['parcel'], mp_sync_shipment_link()'s answer.
//
// Get Package Detail says who ships the package and its delivery option;
// a package TikTok's own carrier takes is refused with the reason, and so is
// a carrier no provider of the option matches, or several do. Answers
// data['remote_status'] AWAITING_COLLECTION, the status of a package whose
// shipment was arranged. $call replaces TikTok in tests.
function mp_tiktok_shop_ship_package($account, $package, $tracking_url, $call = null) {

	$parcel = (isset($package['parcel']) && is_array($package['parcel'])) ? $package['parcel'] : array();

	$number = isset($parcel['number']) ? trim((string)$parcel['number']) : '';

	$shop = mp_tiktok_shop_shop($account);

	if ($shop['cipher'] === '') {

		return mp_error(lang('Choose the TikTok Shop account\'s shop first: test the connection, then pick it.'));

	}

	if ($number === '') {

		return mp_error(lang('TikTok Shop needs the parcel\'s tracking number.'));

	}

	$package_id = isset($package['remote_package_id']) ? (string)$package['remote_package_id'] : '';

	if (($package_id === '') || ($package_id === (isset($package['remote_order_id']) ? (string)$package['remote_order_id'] : ''))) {

		return mp_error(lang('TikTok Shop had made no package for this order when it was imported. Report its shipment in TikTok Shop Seller Center.'));

	}

	$call = ($call === null) ? mp_tiktok_shop_api_call() : $call;

	if ($call === null) {

		return mp_error(lang('TikTok Shop is not connected. Connect it on Connections first.'), true);

	}

	$query = array('shop_cipher' => $shop['cipher']);

	$detail = call_user_func($call, 'GET', '/fulfillment/202309/packages/' . rawurlencode($package_id), $query);

	if (!$detail['ok']) {

		return mp_error(pg_tiktok_shop_error_text($detail), pg_tiktok_shop_retry($detail));

	}

	$data = (isset($detail['data']['data']) && is_array($detail['data']['data'])) ? $detail['data']['data'] : array();

	if (strtoupper(pg_tiktok_shop_text($data, 'shipping_type')) !== 'SELLER') {

		return mp_error(lang('TikTok Shop\'s own carrier ships this package. Arrange its shipment in TikTok Shop Seller Center.'));

	}

	// Shipped already: a Ship Package whose answer was lost got through, or
	// the seller shipped it in Seller Center. TikTok refuses a second one,
	// and that refusal would stand on a package that left.
	$shipped_as = pg_tiktok_shop_package_shipped($data);

	if ($shipped_as !== null) {

		if (strcasecmp($shipped_as, $number) === 0) {

			return mp_ok(array('shipped' => true, 'remote_status' => 'AWAITING_COLLECTION'));

		}

		return mp_error(lang(array(
			'string' => 'TikTok Shop has this package shipped already with tracking number {var:1}.',
			'vars'   => array(($shipped_as !== '') ? $shipped_as : lang('none'))
		)));

	}

	$option = pg_tiktok_shop_text($data, 'delivery_option_id');

	if ($option === '') {

		return mp_error(lang('TikTok Shop names no delivery option for this package, so its shipping provider cannot be chosen. Report its shipment in TikTok Shop Seller Center.'));

	}

	$listed = call_user_func($call, 'GET', '/logistics/202309/delivery_options/' . rawurlencode($option) . '/shipping_providers', $query);

	if (!$listed['ok']) {

		return mp_error(pg_tiktok_shop_error_text($listed), pg_tiktok_shop_retry($listed));

	}

	$providers = (isset($listed['data']['data']['shipping_providers']) && is_array($listed['data']['data']['shipping_providers']))
		? $listed['data']['data']['shipping_providers'] : array();

	$carrier = isset($parcel['carrier']) ? trim((string)$parcel['carrier']) : '';

	$carrier_name = isset($parcel['carrier_name']) ? trim((string)$parcel['carrier_name']) : '';

	$match = pg_tiktok_shop_provider_match($providers, mp_tiktok_shop_carrier_names($carrier, $carrier_name));

	if ($match['id'] === '') {

		$shown = ($carrier_name !== '') ? $carrier_name : $carrier;

		if ($match['several']) {

			return mp_error(lang(array(
				'string' => 'Several TikTok Shop shipping providers match {var:1}: {var:2}. Report this shipment in TikTok Shop Seller Center.',
				'vars'   => array($shown, implode(', ', $match['several']))
			)));

		}

		$names = pg_tiktok_shop_provider_names($providers);

		return mp_error(lang(array(
			'string' => 'No TikTok Shop shipping provider of this package\'s delivery option matches {var:1}. It offers: {var:2}. Report this shipment in TikTok Shop Seller Center.',
			'vars'   => array(($shown !== '') ? $shown : lang('no carrier'), $names ? implode(', ', $names) : lang('none'))
		)));

	}

	$shipped = call_user_func($call, 'POST', '/fulfillment/202309/packages/' . rawurlencode($package_id) . '/ship', $query,
		pg_tiktok_shop_ship_body($number, $match['id']));

	if (!$shipped['ok']) {

		return mp_error(pg_tiktok_shop_error_text($shipped), pg_tiktok_shop_retry($shipped));

	}

	return mp_ok(array('shipped' => true, 'remote_status' => 'AWAITING_COLLECTION'));

}

// The names a parcel's carrier goes by: as the order screen shows it, and
// the carrier list's name and aliases for its key.
function mp_tiktok_shop_carrier_names($carrier, $carrier_name) {

	$names = array($carrier_name, $carrier);

	$carriers = function_exists('pg_shipping_carriers') ? pg_shipping_carriers() : array();

	if (($carrier !== '') && isset($carriers[$carrier]) && is_array($carriers[$carrier])) {

		$names[] = isset($carriers[$carrier]['name']) ? (string)$carriers[$carrier]['name'] : '';

		foreach ((isset($carriers[$carrier]['aliases']) && is_array($carriers[$carrier]['aliases'])) ? $carriers[$carrier]['aliases'] : array() as $alias) {

			$names[] = (string)$alias;

		}

	}

	return array_values(array_filter($names, 'strlen'));

}
