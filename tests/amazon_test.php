<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Amazon (includes/fn/amazon.php and the marketplace connector
 * includes/api/outbound/connectors/amazon.php): the provider of connected
 * accounts connected from a pasted refresh token, the region a token
 * belongs to, the marketplaces and the seller id read by the connector's
 * test.
 *
 * Amazon is never called. The answers in tests/fixtures/amazon/ follow the
 * response shapes of the Selling Partner API's documentation (November
 * 2026) and have not been recorded from a live seller account.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/amazon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/amazon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect.php');

function amazon_test_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/amazon/' . $name), true);
}

// A connector call answering each "region path" from $routes (=> array(status,
// fixture)) and writing each one it was given into $calls; an unknown one is
// 404.
function amazon_test_call($routes, &$calls)
{
	return function ($region, $path) use ($routes, &$calls) {
		$key = $region . ' ' . $path;
		$calls[] = $key;

		if (!isset($routes[$key])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '');
		}

		$status = $routes[$key][0];

		return array('ok' => ($status >= 200 && $status < 300), 'status' => $status, 'data' => amazon_test_fixture($routes[$key][1]), 'error' => '');
	};
}

function amazon_test_account($credentials)
{
	return array('provider' => 'amazon', 'credentials' => $credentials);
}

/* --------------------------------------------------------------- provider */

function test_amazon_provider_is_connected_from_a_pasted_refresh_token()
{
	$provider = pg_amazon_provider();
	$provider['key'] = 'amazon';

	pg_assert_true(pg_connect_pasted($provider), 'no consent page: the seller pastes the token');
	pg_assert_same('https://api.amazon.com/auth/o2/token', $provider['token_url']);
	pg_assert_same('pg_amazon_paste_identity', $provider['paste_identity']);
	pg_assert_false($provider['identity'], 'no OpenID sign-in names the account');
	pg_assert_same('amazon', $provider['connect_purpose']);
	pg_assert_same(3600, $provider['default_ttl']);
	pg_assert_false(isset($provider['client_auth']), 'LWA takes the client id and secret in the body');
	pg_assert_same(7, count($provider['setup']));
	pg_assert_contains('Privacy centre', $provider['setup'][6], 'the help names the retention rule');
	pg_assert_contains('Amazon orders', $provider['setup'][6]);
}

function test_amazon_other_providers_are_not_pasted()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/etsy.php');

	pg_assert_false(pg_connect_pasted(pg_etsy_provider()));
	pg_assert_false(pg_connect_pasted(null));
	pg_assert_false(pg_connect_pasted(array('connect_by' => 'code')));
}

function test_amazon_pasted_token_is_trimmed_and_checked()
{
	pg_assert_same('Atzr|IwEBIExample-token_1', pg_connect_pasted_token("  Atzr|IwEBIExample-token_1\n"));
	pg_assert_same('', pg_connect_pasted_token(''));
	pg_assert_same('', pg_connect_pasted_token('Atzr|two parts'), 'a space inside is a broken paste');
	pg_assert_same('', pg_connect_pasted_token("Atzr|\xC3\xA7"), 'printable ASCII only');
	pg_assert_same('', pg_connect_pasted_token(str_repeat('a', 2049)));
	pg_assert_same(2048, strlen(pg_connect_pasted_token(str_repeat('a', 2048))));
	pg_assert_same('', pg_connect_pasted_token(array('Atzr|x')));
}

/* ---------------------------------------------------- regions, marketplaces */

function test_amazon_marketplace_names_its_region_and_endpoint()
{
	pg_assert_same('eu', pg_amazon_marketplace_region('A33AVAJ2PDY3EV'), 'Turkey is in Europe');
	pg_assert_same('na', pg_amazon_marketplace_region('ATVPDKIKX0DER'));
	pg_assert_same('fe', pg_amazon_marketplace_region('A1VC38T7YXB528'));
	pg_assert_same('', pg_amazon_marketplace_region('NOPE'));
	pg_assert_same('https://sellingpartnerapi-eu.amazon.com', pg_amazon_endpoint('eu'));
	pg_assert_same('', pg_amazon_endpoint('xx'));

	foreach (pg_amazon_marketplaces() as $id => $marketplace) {
		pg_assert_true(pg_amazon_endpoint($marketplace['region']) !== '', $id . ' has an endpoint');
		pg_assert_true((bool) preg_match('/^[A-Z]{3}$/', $marketplace['currency']), $id . ' has a currency');
	}
}

function test_amazon_connection_region_is_read_from_its_account_id()
{
	pg_assert_same('eu', pg_amazon_connection_region('region:eu'));
	pg_assert_same('', pg_amazon_connection_region('region:xx'));
	pg_assert_same('', pg_amazon_connection_region('account'));
}

function test_amazon_seller_id_shape()
{
	pg_assert_true(pg_amazon_seller_id_valid('A2EXAMPLE1SELLER'));
	pg_assert_false(pg_amazon_seller_id_valid('a2example1seller'), 'the Merchant Token is in capitals');
	pg_assert_false(pg_amazon_seller_id_valid('SHORT'));
	pg_assert_false(pg_amazon_seller_id_valid(''));
}

function test_amazon_marketplace_choices_keep_those_taken_part_in()
{
	$choices = pg_amazon_marketplace_choices(amazon_test_fixture('marketplace-participations.json'));

	pg_assert_same(array(
		'A1PA6795UKMFR9' => 'amazon.de · EUR',
		'A33AVAJ2PDY3EV' => 'amazon.com.tr · TRY',
	), $choices, 'not taking part (UK) and unknown marketplaces are left out');

	pg_assert_same(array(), pg_amazon_marketplace_choices(null));
}

function test_amazon_error_text_and_retry()
{
	pg_assert_same('Amazon: Access to requested resource is denied.', pg_amazon_error_text(array('status' => 403, 'data' => amazon_test_fixture('unauthorized.json'))));
	pg_assert_same('Amazon: The request has an invalid grant parameter : refresh_token', pg_amazon_error_text(array('status' => 400,
		'data' => array('error' => 'invalid_grant', 'error_description' => 'The request has an invalid grant parameter : refresh_token'))));
	pg_assert_same('Amazon: HTTP 500', pg_amazon_error_text(array('status' => 500, 'data' => array())));

	pg_assert_true(pg_amazon_retry(array('status' => 429)));
	pg_assert_true(pg_amazon_retry(array('status' => 0)));
	pg_assert_false(pg_amazon_retry(array('status' => 403)));

	pg_assert_true(pg_amazon_token_expired(array('status' => 403, 'data' => amazon_test_fixture('token-expired.json'))));
	pg_assert_false(pg_amazon_token_expired(array('status' => 403, 'data' => amazon_test_fixture('unauthorized.json'))));

	// SP-API's usual shape: the general refusal as the message, the reason
	// in details.
	pg_assert_true(pg_amazon_token_expired(array('status' => 403, 'data' => array('errors' => array(array(
		'code' => 'Unauthorized', 'message' => 'Access to requested resource is denied.',
		'details' => 'The access token you provided has expired.'))))), 'expired named in details');
	pg_assert_false(pg_amazon_token_expired(array('status' => 400, 'data' => array('errors' => array(array(
		'code' => 'InvalidInput', 'message' => 'Bad', 'details' => 'The access token you provided has expired.'))))));
}

/* ------------------------------------------------------- the pasted token */

function test_amazon_paste_identity_is_the_region_that_accepts_the_token()
{
	$seen = array();

	$http = function ($method, $url, $options) use (&$seen) {
		$seen[] = $url;
		pg_assert_contains('x-amz-access-token: Atza|access', implode("\n", $options['headers']));

		return (strpos($url, 'sellingpartnerapi-eu') !== false)
			? array('ok' => true, 'status' => 200, 'body' => file_get_contents(dirname(__FILE__) . '/fixtures/amazon/marketplace-participations.json'), 'error' => '')
			: array('ok' => false, 'status' => 403, 'body' => file_get_contents(dirname(__FILE__) . '/fixtures/amazon/unauthorized.json'), 'error' => '');
	};

	$identity = pg_amazon_paste_identity('Atza|access', $http);

	pg_assert_true($identity['ok']);
	pg_assert_same('region:eu', $identity['id']);
	pg_assert_same('Amazon · Europe', $identity['label']);
	pg_assert_same(array(
		'https://sellingpartnerapi-na.amazon.com/sellers/v1/marketplaceParticipations',
		'https://sellingpartnerapi-eu.amazon.com/sellers/v1/marketplaceParticipations',
	), $seen, 'the regions are asked in order until one answers');
}

function test_amazon_paste_identity_refused_everywhere_or_unreachable()
{
	$refused = function ($method, $url, $options) {
		return array('ok' => false, 'status' => 403, 'body' => file_get_contents(dirname(__FILE__) . '/fixtures/amazon/unauthorized.json'), 'error' => '');
	};

	$identity = pg_amazon_paste_identity('Atza|access', $refused);

	pg_assert_false($identity['ok']);
	pg_assert_contains('Access to requested resource is denied.', $identity['error']);

	$calls = 0;
	$down = function ($method, $url, $options) use (&$calls) {
		$calls++;

		return array('ok' => false, 'status' => 503, 'body' => '', 'error' => '');
	};

	$identity = pg_amazon_paste_identity('Atza|access', $down);

	pg_assert_false($identity['ok']);
	pg_assert_same(1, $calls, 'a fault on Amazon\'s side says nothing about the region: no further region is tried');
}

/* ------------------------------------------------------ the connector test */

function test_amazon_test_reads_marketplaces_and_checks_the_seller()
{
	$calls = array();
	$call = amazon_test_call(array(
		'eu /sellers/v1/marketplaceParticipations' => array(200, 'marketplace-participations.json'),
		'eu /listings/2021-08-01/items/A2EXAMPLE1SELLER?marketplaceIds=A33AVAJ2PDY3EV&pageSize=1' => array(200, 'listings-search.json'),
	), $calls);

	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => '')), $call, array('eu'));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(array('marketplace' => array(
		'A1PA6795UKMFR9' => 'amazon.de · EUR',
		'A33AVAJ2PDY3EV' => 'amazon.com.tr · TRY',
	)), $result['data']['choices']);
	pg_assert_same(1, count($calls), 'no marketplace chosen yet: no listing is read');

	$calls = array();
	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => 'A33AVAJ2PDY3EV')), $call, array('eu'));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(2, count($calls), 'the chosen marketplace reads one listing of the seller');
}

function test_amazon_test_refuses_a_wrong_seller_id()
{
	$calls = array();
	$call = amazon_test_call(array(
		'eu /sellers/v1/marketplaceParticipations' => array(200, 'marketplace-participations.json'),
		'eu /listings/2021-08-01/items/A2WRONG1SELLER?marketplaceIds=A1PA6795UKMFR9&pageSize=1' => array(403, 'unauthorized.json'),
	), $calls);

	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'A2WRONG1SELLER', 'marketplace' => 'A1PA6795UKMFR9')), $call, array('eu'));

	pg_assert_false($result['ok']);
	pg_assert_same('Amazon: Access to requested resource is denied.', $result['error']);

	$calls = array();
	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'bad id')), $call, array('eu'));

	pg_assert_false($result['ok']);
	pg_assert_contains('Merchant Token', $result['error']);
	pg_assert_same(array(), $calls, 'a seller id of the wrong shape asks Amazon nothing');
}

function test_amazon_test_with_one_region_refused()
{
	$calls = array();
	$call = amazon_test_call(array(
		'na /sellers/v1/marketplaceParticipations' => array(403, 'unauthorized.json'),
		'eu /sellers/v1/marketplaceParticipations' => array(200, 'marketplace-participations.json'),
	), $calls);

	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER')), $call, array('na', 'eu'));

	pg_assert_true($result['ok'], 'one region answering is enough');
	pg_assert_same(2, count($result['data']['choices']['marketplace']));

	$result = mp_amazon_test_credentials(amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER')), $call, array('na'));

	pg_assert_false($result['ok']);
	pg_assert_false($result['retry']);
	pg_assert_same('Amazon: Access to requested resource is denied.', $result['error']);
}

/* --------------------------------------------------------- where it shows */

function test_amazon_marketplace_provider_fields()
{
	$providers = mp_providers();

	pg_assert_true(isset($providers['amazon']));
	pg_assert_same('amazon.php', $providers['amazon']['file']);
	pg_assert_same(array('seller_id', 'marketplace'), array_keys($providers['amazon']['fields']));
	pg_assert_true($providers['amazon']['fields']['marketplace']['remote']);
	pg_assert_same('mp_amazon_test_credentials', mp_amazon_connector()['test_credentials']);
}

function test_amazon_registry_row_covers_its_parts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_registry.php');

	$registry = pg_connections_registry();

	pg_assert_true(isset($registry['amazon']));
	pg_assert_same('marketplaces', $registry['amazon']['group']);
	pg_assert_same(array('marketplace' => array('amazon'), 'connect' => array('amazon'), 'purpose' => array('amazon')), $registry['amazon']['covers']);
}

/* --------------------------------------------------------- product types */

// An account of the German marketplace, the seller id of the fixtures.
function amazon_test_de_account()
{
	return amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => 'A1PA6795UKMFR9'));
}

function test_amazon_category_key_is_one_a_marketplace()
{
	pg_assert_same('amazon:A33AVAJ2PDY3EV', mp_amazon_category_key(amazon_test_account(array('marketplace' => 'A33AVAJ2PDY3EV'))));
	pg_assert_same('', pg_amazon_category_key(''), 'no marketplace: the provider\'s key');
	pg_assert_same('', pg_amazon_category_key('XNOTAMARKETPLACE'));

	foreach (array_keys(pg_amazon_marketplaces()) as $id) {
		pg_assert_true(strlen(pg_amazon_category_key($id)) <= 30, 'the key fits the column: ' . $id);
	}

	pg_assert_same('mp_amazon_category_key', mp_amazon_connector()['category_key']);
	pg_assert_same('mp_amazon_category_tree', mp_amazon_connector()['category_tree']);
	pg_assert_same('mp_amazon_category_attributes', mp_amazon_connector()['category_attributes']);
}

function test_amazon_product_type_rows()
{
	$rows = pg_amazon_product_type_rows(amazon_test_fixture('product-types.json'));

	pg_assert_same(array('LUGGAGE', 'SHIRT', 'PRODUCT'), array_column($rows, 'remote_id'), 'a repeated or malformed name is left out');
	pg_assert_same(array('remote_id' => 'LUGGAGE', 'parent_id' => '', 'name' => 'Luggage', 'path' => 'Luggage (LUGGAGE)', 'is_leaf' => 1), $rows[0]);
	pg_assert_same('PRODUCT', $rows[2]['path'], 'no display name: the type\'s name');
	pg_assert_same(array(), pg_amazon_product_type_rows(null));
}

function test_amazon_category_tree_reads_the_marketplace()
{
	$calls = array();
	$call = amazon_test_call(array(
		'eu /definitions/2020-09-01/productTypes?marketplaceIds=A1PA6795UKMFR9' => array(200, 'product-types.json'),
	), $calls);

	$result = mp_amazon_category_tree(amazon_test_de_account(), $call);

	pg_assert_true($result['ok']);
	pg_assert_same(3, count($result['data']['categories']));

	$calls = array();
	$result = mp_amazon_category_tree(amazon_test_account(array('seller_id' => 'A2EXAMPLE1SELLER')), $call);

	pg_assert_false($result['ok']);
	pg_assert_contains('marketplace', $result['error']);
	pg_assert_same(array(), $calls, 'no marketplace asks Amazon nothing');

	$call = amazon_test_call(array(
		'eu /definitions/2020-09-01/productTypes?marketplaceIds=A1PA6795UKMFR9' => array(403, 'unauthorized.json'),
	), $calls);
	$result = mp_amazon_category_tree(amazon_test_de_account(), $call);

	pg_assert_false($result['ok']);
	pg_assert_same('Amazon: Access to requested resource is denied.', $result['error']);
}

function test_amazon_attribute_rows_take_the_shapes_the_screen_holds()
{
	$rows = pg_amazon_attribute_rows(amazon_test_fixture('product-type-schema.json'));
	$by_id = array_column($rows, null, 'attribute_id');

	pg_assert_same(array('brand', 'color', 'target_gender', 'number_of_wheels', 'batteries_required', 'department'), array_keys($by_id),
		'filled, repeated, unknown and many-part attributes are left out');

	pg_assert_same(array('attribute_id' => 'brand', 'name' => 'Marke', 'mandatory' => 1, 'is_variant' => 0, 'custom_allowed' => 1, 'sort_order' => 0, 'values' => array()), $by_id['brand']);
	pg_assert_same(1, $by_id['color']['custom_allowed'], 'a branch of any text keeps the suggestions open');
	pg_assert_same(array(array('id' => 'black', 'value' => 'Schwarz'), array('id' => 'blue', 'value' => 'Blau')), $by_id['color']['values']);
	pg_assert_same(0, $by_id['target_gender']['custom_allowed'], 'an enum is a closed choice');
	pg_assert_same('unisex', $by_id['target_gender']['values'][2]['value'], 'a value with no name is its own name');
	pg_assert_same(1, $by_id['number_of_wheels']['custom_allowed']);
	pg_assert_same(array('true', 'false'), array_column($by_id['batteries_required']['values'], 'id'));
	pg_assert_same(0, $by_id['batteries_required']['custom_allowed']);
	pg_assert_same('department', $by_id['department']['name'], 'no title: the attribute\'s name');
	pg_assert_same(array(), pg_amazon_attribute_rows('nonsense'));
}

function test_amazon_category_attributes_read_the_schema_link()
{
	$calls = array();
	$call = amazon_test_call(array(
		'eu /definitions/2020-09-01/productTypes/LUGGAGE?marketplaceIds=A1PA6795UKMFR9&requirements=LISTING&requirementsEnforced=ENFORCED&locale=DEFAULT' => array(200, 'product-type-definition.json'),
	), $calls);
	$fetched = array();
	$fetch = function ($url) use (&$fetched) {
		$fetched[] = $url;

		return array('ok' => true, 'status' => 200, 'data' => amazon_test_fixture('product-type-schema.json'), 'error' => '');
	};

	$result = mp_amazon_category_attributes(amazon_test_de_account(), 'LUGGAGE', $call, $fetch);

	pg_assert_true($result['ok']);
	pg_assert_same(6, count($result['data']['attributes']));
	pg_assert_same(array('https://selling-partner-definitions-prod-iad.s3.amazonaws.com/schema/amzn1.ps.4b4f5cd2-2f49-4a5c-a1bb-2c0d6d5c3c3f/LUGGAGE.json'), $fetched);

	$calls = array();
	$result = mp_amazon_category_attributes(amazon_test_de_account(), '../SHIRT', $call, $fetch);

	pg_assert_false($result['ok']);
	pg_assert_same(array(), $calls, 'a name that is not a product type\'s is never sent');

	$failing = function ($url) {
		return array('ok' => false, 'status' => 0, 'data' => array(), 'error' => 'timeout');
	};
	$result = mp_amazon_category_attributes(amazon_test_de_account(), 'LUGGAGE', $call, $failing);

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);

	pg_assert_same('', pg_amazon_schema_url(array('schema' => array('link' => array('resource' => 'http://example.com/a.json')))), 'only https is followed');
}

// A product type's name goes into the definitions path as it is: a name
// with a line break after it is no name.
function test_amazon_product_type_name_has_no_line_break()
{
	pg_assert_true(pg_amazon_product_type_valid('LUGGAGE'));
	pg_assert_false(pg_amazon_product_type_valid("LUGGAGE\n"));
	pg_assert_false(pg_amazon_product_type_valid('luggage'));
}
