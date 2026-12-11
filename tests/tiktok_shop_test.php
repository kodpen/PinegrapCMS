<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for TikTok Shop (includes/fn/tiktok_shop.php and the marketplace
 * connector includes/api/outbound/connectors/tiktok_shop.php): the provider
 * of connected accounts with its own authorize page and token address, the
 * signature of a call, and the shops and warehouses read for the account.
 *
 * TikTok is never called. The answers in tests/fixtures/tiktok_shop/ follow
 * the examples of TikTok Shop's Partner API documentation (December 2026)
 * and have not been recorded from a live shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect.php');

function tiktok_shop_test_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/' . $name), true);
}

// A call answering each "METHOD path?query" from $routes (=> array(status,
// fixture)) and writing each one it was given into $calls; an unknown one
// is 404.
function tiktok_shop_test_call($routes, &$calls)
{
	return function ($method, $path, $query = array(), $body = null) use ($routes, &$calls) {
		$key = $method . ' ' . $path . ($query ? '?' . http_build_query($query) : '');
		$calls[] = $key;

		if (!isset($routes[$key])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '');
		}

		$status = $routes[$key][0];
		$data = tiktok_shop_test_fixture($routes[$key][1]);

		return array('ok' => ($status === 200) && ((int) $data['code'] === 0), 'status' => $status, 'data' => $data, 'error' => '');
	};
}

function tiktok_shop_test_routes()
{
	return array(
		'GET /authorization/202309/shops'                                                => array(200, 'shops.json'),
		'GET /logistics/202309/warehouses?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3' => array(200, 'warehouses.json'),
	);
}

/* --------------------------------------------------------------- provider */

function test_tiktok_shop_authorize_page_takes_the_service_id_and_state()
{
	$provider = pg_tiktok_shop_provider();
	$app = array('client_id' => '29a39d', 'client_secret' => 'e59af819cc', 'options' => array('service_id' => '7123456789012345678'));

	pg_assert_false($provider['identity'], 'the shops are read by the connector, not by a sign-in');
	pg_assert_same('tiktok_shop', $provider['connect_purpose']);
	pg_assert_same(604800, $provider['default_ttl'], 'an access token lives 7 days');

	$url = pg_connect_authorize_url($provider, $app, array('redirect_uri' => 'https://shop.example/connect.php', 'scopes' => array(), 'state' => 'st1', 'challenge' => 'ch'));

	pg_assert_same('https://services.tiktokshop.com/open/authorize?service_id=7123456789012345678&state=st1', $url, 'no OAuth parameter of the standard');

	$app['options']['market'] = 'us';
	pg_assert_same('https://services.us.tiktokshop.com/open/authorize?service_id=7123456789012345678&state=st1', pg_connect_authorize_url($provider, $app, array('state' => 'st1')));

	$app['options']['service_id'] = '';
	pg_assert_same('', pg_connect_authorize_url($provider, $app, array('state' => 'st1')), 'no service ID, no page');

	pg_assert_true((bool) preg_match($provider['options']['service_id']['pattern'], '7123456789012345678'));
	pg_assert_false((bool) preg_match($provider['options']['market']['pattern'], 'GB'), 'only the US Partner Center has a host of its own');
}

function test_tiktok_shop_token_requests_use_tiktoks_grant_names()
{
	$app = array('client_id' => '123abc', 'client_secret' => 'sec ret');

	pg_assert_same(
		'https://auth.tiktok-shops.com/api/v2/token/get?app_key=123abc&app_secret=sec%20ret&auth_code=TTP_FeBoANmHP3yqdoUI9fZOCw&grant_type=authorized_code',
		pg_tiktok_shop_token_url($app, array('grant_type' => 'authorization_code', 'code' => 'TTP_FeBoANmHP3yqdoUI9fZOCw', 'code_verifier' => 'v', 'redirect_uri' => 'x')));

	pg_assert_same(
		'https://auth.tiktok-shops.com/api/v2/token/refresh?app_key=123abc&app_secret=sec%20ret&refresh_token=TTP_C2XWDN63ON-FOHJSMR0WSG&grant_type=refresh_token',
		pg_tiktok_shop_token_url($app, array('grant_type' => 'refresh_token', 'refresh_token' => 'TTP_C2XWDN63ON-FOHJSMR0WSG', 'scope' => 'a b')));

	pg_assert_same('', pg_tiktok_shop_token_url($app, array('grant_type' => 'client_credentials')));
	pg_assert_same('', pg_tiktok_shop_token_url($app, array('grant_type' => 'authorization_code', 'code' => '')));
}

function test_tiktok_shop_token_answer_reads_into_the_standard_names()
{
	$answer = pg_tiktok_shop_token_answer(tiktok_shop_test_fixture('token.json'), 1660556783 - 604800);

	pg_assert_true($answer['ok']);
	pg_assert_same(604800, $answer['data']['expires_in'], 'the absolute expiry becomes seconds left');
	pg_assert_same('seller.affiliate_collaboration.read seller.affiliate_collaboration.write', $answer['data']['scope']);

	$tokens = pg_connect_token_response($answer['data'], 1000, 604800);

	pg_assert_same('TTP_Fw8rBwAAAAAkW03FYd09DG-9INtpw361hWthei8S3fHX8iPJ5AUv99fLSCYD9-UucaqxTgNRzKZxi5', $tokens['access_token']);
	pg_assert_same('TTP_NTUxZTNhYTQ2ZDk2YmRmZWNmYWY2YWY2YzkxNGYwNjQ3YjkzYTllYjA0YmNlMw', $tokens['refresh_token']);
	pg_assert_same(1000 + 604800, $tokens['expires_at']);

	// An expiry already passed falls back to the provider's 7 days.
	$late = pg_tiktok_shop_token_answer(tiktok_shop_test_fixture('token.json'), 1660556783 + 10);
	pg_assert_same(0, $late['data']['expires_in']);

	$refused = pg_tiktok_shop_token_answer(array('code' => 36004004, 'message' => 'auth code expired', 'data' => array()), 1000);

	pg_assert_false($refused['ok']);
	pg_assert_same('36004004', $refused['error_code']);
	pg_assert_same('TikTok Shop: 36004004 auth code expired', $refused['error']);
	pg_assert_false(pg_connect_grant_lost($refused), 'only invalid_grant marks the account to connect again');

	pg_assert_false(pg_tiktok_shop_token_answer(null, 1000)['ok']);
}

function test_tiktok_shop_provider_hooks_are_called_by_the_connect_layer()
{
	$provider = pg_tiktok_shop_provider();

	pg_assert_same('pg_tiktok_shop_token_request', $provider['token_request']);
	pg_assert_true(function_exists($provider['token_request']));

	// A grant TikTok has no address for is refused before any request.
	$result = pg_connect_token_request($provider, array('client_id' => 'k', 'client_secret' => 's', 'options' => array()), array('grant_type' => 'password'));

	pg_assert_false($result['ok']);
	pg_assert_same('TikTok Shop: unsupported grant', $result['error']);
}

function test_tiktok_shop_setup_names_the_product_scope()
{
	// Categories, pictures, products, stock and prices are Product Basic
	// calls: an app without that scope gets 105005 on each of them.
	$setup = implode(' ', pg_tiktok_shop_provider()['setup']);

	pg_assert_true(strpos($setup, 'Product Basic') !== false, 'the steps name the scope the listing calls need');
	pg_assert_true(strpos($setup, 'Shop Authorized Information') !== false);
	pg_assert_true(strpos($setup, 'Logistics Basic') !== false);
}

function test_tiktok_shop_purpose_and_registry_name_it()
{
	$purposes = pg_connect_purposes();

	pg_assert_true(isset($purposes['tiktok_shop']), 'the purpose is listed');
	pg_assert_same('site', $purposes['tiktok_shop']['owner']);
	pg_assert_true(pg_connect_purpose_allows($purposes['tiktok_shop'], 'tiktok_shop', 'site'), 'no scope is asked for, the provider is still allowed');

	$registry = pg_connections_registry();

	pg_assert_true(isset($registry['tiktok_shop']), 'named on Connections');
	pg_assert_same('marketplaces', $registry['tiktok_shop']['group']);
	pg_assert_same(array('tiktok_shop'), $registry['tiktok_shop']['covers']['connect']);
}

/* -------------------------------------------------------------- signature */

function test_tiktok_shop_signature_matches_tiktoks_worked_example()
{
	// "Sign your API request": Get Authorized Shops, app secret e59af819cc.
	pg_assert_same('b596b73e0cc6de07ac26f036364178ab16b0a907af13d43f0a0cd2345f582dc8',
		pg_tiktok_shop_sign('e59af819cc', '/authorization/202309/shops', array('timestamp' => '1623812664', 'app_key' => '29a39d', 'sign' => 'old', 'access_token' => 'x')));

	$url = pg_tiktok_shop_signed_url('29a39d', 'e59af819cc', '/authorization/202309/shops', array(), '', 1623812664);

	pg_assert_same('https://open-api.tiktokglobalshop.com/authorization/202309/shops?app_key=29a39d&timestamp=1623812664&sign=b596b73e0cc6de07ac26f036364178ab16b0a907af13d43f0a0cd2345f582dc8', $url);

	// The body and a shop cipher are signed too.
	$body = '{"address":"https://partner.tiktokshop.com","event_type":"PACKAGE_UPDATE"}';
	$expected = hash_hmac('sha256', 's/event/202309/webhooksapp_key68xu9ks5p4i8shop_cipherROW_xkMbgAAAeVAQra0eZWebFQq5aIKtimestamp1696909648' . $body . 's', 's');

	pg_assert_same($expected, pg_tiktok_shop_sign('s', '/event/202309/webhooks', array('timestamp' => 1696909648, 'shop_cipher' => 'ROW_xkMbgAAAeVAQra0eZWebFQq5aIK', 'app_key' => '68xu9ks5p4i8'), $body));
}

/* ------------------------------------------------------- the account form */

function test_tiktok_shop_marketplace_fields_are_two_remote_selects()
{
	$providers = mp_providers();
	$fields = $providers['tiktok_shop']['fields'];

	pg_assert_same(array('shop', 'warehouse'), array_keys($fields));

	foreach ($fields as $field => $meta) {
		pg_assert_true(mp_provider_field_is_remote($meta), $field . ' is read from TikTok');
	}

	pg_assert_true(mp_can('tiktok_shop', 'test_credentials'));
}

/* ------------------------------------------------- shops and warehouses */

function test_tiktok_shop_test_reads_the_shop_and_its_warehouses()
{
	$calls = array();
	$result = mp_tiktok_shop_test_credentials(array('credentials' => array()), tiktok_shop_test_call(tiktok_shop_test_routes(), $calls));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(array_keys(tiktok_shop_test_routes()), $calls, 'the shops, then the only shop\'s warehouses');

	$choices = $result['data']['choices'];

	pg_assert_same(array('GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3' => 'Maomao beauty shop · GB · GBP'), $choices['shop']);
	pg_assert_same(array(
		'7000714532876273410' => 'Guangzhou · GuanZhou',
		'7000714532876273412' => 'Guangzhou · Panyu',
	), $choices['warehouse'], 'enabled sales warehouses, the default first, a shared name with its city');

	$parts = pg_tiktok_shop_shop_parts('GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3');
	pg_assert_same('GB', $parts['region']);
	pg_assert_same('GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', $parts['cipher']);
	pg_assert_same(array('region' => '', 'cipher' => ''), pg_tiktok_shop_shop_parts('forged'));

	// The one shop is chosen by itself; a value from anywhere else is not kept.
	$clean = mp_choices_clean('tiktok_shop', $choices);
	$credentials = mp_account_choices_merge('tiktok_shop', array(), $clean);

	pg_assert_same('GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', $credentials['shop']);
	pg_assert_same('', $credentials['warehouse'], 'two warehouses: the seller chooses');

	$credentials = mp_provider_credentials('tiktok_shop', array('shop' => 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', 'warehouse' => 'forged'), $clean);
	pg_assert_same('', $credentials['warehouse']);
}

function test_tiktok_shop_several_shops_wait_for_the_choice()
{
	$calls = array();
	$routes = tiktok_shop_test_routes();
	$routes['GET /authorization/202309/shops'] = array(200, 'shops-several.json');
	$routes['GET /logistics/202309/warehouses?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt4'] = array(200, 'warehouses.json');

	$result = mp_tiktok_shop_test_credentials(array('credentials' => array()), tiktok_shop_test_call($routes, $calls));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(array('GET /authorization/202309/shops'), $calls, 'no warehouse before a shop is chosen');
	pg_assert_same(array('GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', 'DE:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt4'), array_keys($result['data']['choices']['shop']), 'a shop outside TikTok Shop\'s markets is left out');
	pg_assert_same(array(), $result['data']['choices']['warehouse']);

	$calls = array();
	$result = mp_tiktok_shop_test_credentials(array('credentials' => array('shop' => 'DE:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt4')), tiktok_shop_test_call($routes, $calls));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same('GET /logistics/202309/warehouses?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt4', $calls[1], 'the chosen shop\'s cipher');
	pg_assert_same('Maomao beauty shop · DE · EUR', $result['data']['choices']['shop']['DE:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt4']);
}

function test_tiktok_shop_test_says_what_is_missing()
{
	$calls = array();
	$routes = tiktok_shop_test_routes();
	$routes['GET /authorization/202309/shops'] = array(200, 'shops-empty.json');

	$result = mp_tiktok_shop_test_credentials(array(), tiktok_shop_test_call($routes, $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('names no shop', $result['error']);

	$routes = tiktok_shop_test_routes();
	$routes['GET /logistics/202309/warehouses?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3'] = array(200, 'warehouses-none.json');

	$result = mp_tiktok_shop_test_credentials(array(), tiktok_shop_test_call($routes, $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('sales warehouse', $result['error']);
}

function test_tiktok_shop_errors_carry_tiktoks_words_and_when_to_retry()
{
	$calls = array();
	$routes = tiktok_shop_test_routes();
	$routes['GET /authorization/202309/shops'] = array(200, 'error-scope.json');

	$result = mp_tiktok_shop_test_credentials(array(), tiktok_shop_test_call($routes, $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('TikTok Shop: 105005 Access denied.', $result['error']);
	pg_assert_false($result['retry'], 'a missing scope is not tried again');

	$routes['GET /authorization/202309/shops'] = array(429, 'error-rate-limit.json');
	$result = mp_tiktok_shop_test_credentials(array(), tiktok_shop_test_call($routes, $calls));

	pg_assert_true($result['retry'], 'a rate limit is tried again');

	pg_assert_true(pg_tiktok_shop_retry(array('status' => 200, 'data' => array('code' => 36009003))));
	pg_assert_true(pg_tiktok_shop_retry(array('status' => 0)));
	pg_assert_true(pg_tiktok_shop_retry(array('status' => 503)));
	pg_assert_false(pg_tiktok_shop_retry(array('status' => 200, 'data' => array('code' => 106001))));

	pg_assert_true(pg_tiktok_shop_token_expired(array('status' => 200, 'data' => tiktok_shop_test_fixture('error-expired.json'))));
	pg_assert_true(pg_tiktok_shop_token_expired(array('status' => 401, 'data' => array())));
	pg_assert_false(pg_tiktok_shop_token_expired(array('status' => 200, 'data' => array('code' => 105005))));

	pg_assert_same('TikTok Shop: HTTP 502', pg_tiktok_shop_error_text(array('status' => 502, 'data' => array(), 'error' => '')));
}

/* ------------------------------------------------ categories and attributes */

function tiktok_shop_test_account($shop = 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3')
{
	return array('id' => 1, 'provider' => 'tiktok_shop', 'credentials' => array('shop' => $shop));
}

function test_tiktok_shop_categories_are_cached_under_the_shops_market()
{
	pg_assert_true(mp_can('tiktok_shop', 'category_tree'), 'the Listings view appears');
	pg_assert_true(mp_can('tiktok_shop', 'category_attributes'));

	pg_assert_same('tiktok:GB', mp_category_key(tiktok_shop_test_account()));
	pg_assert_same('tiktok:DE', mp_tiktok_shop_category_key(tiktok_shop_test_account('DE:GCP_abc')));
	pg_assert_same('tiktok_shop', mp_category_key(tiktok_shop_test_account('')), 'no shop chosen: the provider\'s key');
	pg_assert_same('', pg_tiktok_shop_category_key('TR'), 'not a market');

	pg_assert_same('v2', pg_tiktok_shop_category_version('GB'));
	pg_assert_same('v2', pg_tiktok_shop_category_version('US'));
	pg_assert_same('v2', pg_tiktok_shop_category_version('TH'));
	pg_assert_same('v1', pg_tiktok_shop_category_version('JP'));
	pg_assert_same('v1', pg_tiktok_shop_category_version('BR'));
}

function test_tiktok_shop_category_tree_offers_leaves_the_shop_may_list_in()
{
	$calls = array();
	$routes = array('GET /product/202309/categories?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3&category_version=v2' => array(200, 'categories.json'));

	$result = mp_tiktok_shop_category_tree(tiktok_shop_test_account(), tiktok_shop_test_call($routes, $calls));

	pg_assert_true($result['ok'], isset($result['error']) ? $result['error'] : '');
	pg_assert_same(array_keys($routes), $calls, 'the shop\'s cipher and the v2 tree of a GB shop');

	pg_assert_same(array(
		array('remote_id' => '600001', 'parent_id' => '', 'name' => 'Home Supplies', 'path' => 'Home Supplies', 'is_leaf' => 0),
		array('remote_id' => '600002', 'parent_id' => '600001', 'name' => 'Home Organizers', 'path' => 'Home Supplies > Home Organizers', 'is_leaf' => 0),
		array('remote_id' => '600003', 'parent_id' => '600002', 'name' => 'Storage Boxes & Bins', 'path' => 'Home Supplies > Home Organizers > Storage Boxes & Bins', 'is_leaf' => 1),
	), $result['data']['categories'], 'restricted, prohibited, orphaned and forged leaves are left out');

	$result = mp_tiktok_shop_category_tree(tiktok_shop_test_account(), tiktok_shop_test_call(array('GET /product/202309/categories?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3&category_version=v2' => array(200, 'categories-none.json')), $calls));

	pg_assert_false($result['ok'], 'nothing to list in is an error, never an empty cache');
	pg_assert_contains('no categories', $result['error']);
}

function test_tiktok_shop_category_tree_needs_a_shop_and_carries_tiktoks_error()
{
	$calls = array();
	$result = mp_tiktok_shop_category_tree(tiktok_shop_test_account(''), tiktok_shop_test_call(array(), $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('TikTok shop', $result['error']);
	pg_assert_same(array(), $calls, 'nothing asked before a shop is chosen');

	$routes = array('GET /product/202309/categories?shop_cipher=GCP_jp&category_version=v1' => array(200, 'error-category-version.json'));
	$result = mp_tiktok_shop_category_tree(tiktok_shop_test_account('JP:GCP_jp'), tiktok_shop_test_call($routes, $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('12052217', $result['error'], 'a JP shop asks the v1 tree; TikTok\'s refusal is shown');
	pg_assert_false($result['retry']);
}

function test_tiktok_shop_category_attributes_become_attribute_rows()
{
	$calls = array();
	$routes = array('GET /product/202309/categories/600003/attributes?shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3&category_version=v2' => array(200, 'category-attributes.json'));

	$result = mp_tiktok_shop_category_attributes(tiktok_shop_test_account(), '600003', tiktok_shop_test_call($routes, $calls));

	pg_assert_true($result['ok'], isset($result['error']) ? $result['error'] : '');
	pg_assert_same(array_keys($routes), $calls);

	pg_assert_same(array(
		array('attribute_id' => '100392', 'name' => 'Occasion', 'mandatory' => 0, 'is_variant' => 0, 'custom_allowed' => 1, 'sort_order' => 0,
			'values' => array(array('id' => '1001533', 'value' => 'Birthday'))),
		array('attribute_id' => '100347', 'name' => 'Material', 'mandatory' => 1, 'is_variant' => 0, 'custom_allowed' => 0, 'sort_order' => 1,
			'values' => array(array('id' => '1000058', 'value' => 'Plastic'), array('id' => '1000059', 'value' => 'Wood'))),
		array('attribute_id' => '100107', 'name' => 'Width', 'mandatory' => 0, 'is_variant' => 0, 'custom_allowed' => 1, 'sort_order' => 2, 'values' => array()),
		array('attribute_id' => '100000', 'name' => 'Color', 'mandatory' => 0, 'is_variant' => 1, 'custom_allowed' => 1, 'sort_order' => 3,
			'values' => array(array('id' => '1000001', 'value' => 'Red'), array('id' => '1000002', 'value' => 'Blue'))),
	), $result['data']['attributes'], 'required only when always required; a sales attribute is a variant one; a forged id is left out');

	pg_assert_same(1, pg_tiktok_shop_attribute_rows(array('attributes' => array(array('id' => '7', 'name' => 'Brand', 'type' => 'PRODUCT_PROPERTY', 'is_required' => true))))[0]['mandatory'], 'the field\'s correct spelling is read too');

	$calls = array();
	$result = mp_tiktok_shop_category_attributes(tiktok_shop_test_account(), '../600003', tiktok_shop_test_call($routes, $calls));

	pg_assert_false($result['ok']);
	pg_assert_same(array(), $calls, 'an id that is not a number is never sent');
}

// The setup lines end with the Privacy centre rule and TikTok's 30 days
// after the authorization ends: a revoked authorization starts nothing.
function test_tiktok_shop_setup_names_the_privacy_rule()
{
	$setup = pg_tiktok_shop_provider()['setup'];
	$last = $setup[count($setup) - 1];
	pg_assert_contains('Switch on the rule TikTok Shop orders in Contacts › Privacy centre › Retention rules', $setup[count($setup) - 2], 'the rule\'s place');
	pg_assert_contains('within 30 days after the authorization ends', $last, 'TikTok\'s clause');
}


// The order pull reads Get Order List and Get Order Detail (Order
// Information) and the shipment calls Get Package Detail and Ship Package
// (Fulfillment Basic): a seller following the setup turns both on.
function test_tiktok_shop_setup_names_the_order_and_fulfillment_scopes()
{
	$scopes = '';

	foreach (pg_tiktok_shop_provider()['setup'] as $step) {
		if (strpos($step, 'Enable API') !== false) {
			$scopes = $step;
		}
	}

	pg_assert_contains('Order Information', $scopes, 'the scope of the order pull');
	pg_assert_contains('Fulfillment Basic', $scopes, 'the scope of the shipment report');
	pg_assert_contains('Logistics Basic', $scopes, 'the scope of the warehouses and shipping providers');
}
