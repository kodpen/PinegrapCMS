<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the countries of a shop given as JSON in the first argument
 * (organization, merchant, language: the panel's, page: the page's, own and
 * legal: the return period rows) and prints what each reader says, as JSON.
 * A process of its own, because a site is made of constants.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$site = json_decode((string) $argv[1], true);

define('PG_TEST_RUNNER', true);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_LANGUAGE', $site['language']);
define('ORGANIZATION_COUNTRY', $site['organization']);
define('MERCHANT_COUNTRY', $site['merchant']);
define('MERCHANT_SHIPPING_RATE', 500);
define('MERCHANT_TRANSIT_DAYS_MIN', 2);
define('MERCHANT_TRANSIT_DAYS_MAX', 4);
define('MERCHANT_RETURN_DAYS', 30);
define('MERCHANT_RETURN_FEES', 0);
define('BASE_CURRENCY_CODE', 'EUR');

if ($site['page'] !== '') {
	define('FRONTEND_LANGUAGE', $site['page']);
}

require dirname(dirname(__DIR__)) . '/pinegrap/functions.php';

$parts = pg_product_merchant_jsonld_parts(1);

echo json_encode(array(
	'merchant'   => pg_merchant_country(),
	'configured' => pg_merchant_jsonld_configured(),
	'shipping'   => $parts['shippingDetails']['shippingDestination']['addressCountry'] ?? null,
	'returns'    => $parts['hasMerchantReturnPolicy']['applicableCountry'] ?? null,
	'digital'    => count(pg_product_merchant_jsonld_parts(0)),
	'legal'      => pg_return_shop_country(),
));
