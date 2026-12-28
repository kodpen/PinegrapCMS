<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the return period of a shop given as JSON in the first argument and
 * prints what each reader says, as JSON: country, days and fees (the old
 * columns), rows (config_text), save (fields posted, or null), delivered,
 * today (the day asked too), reason, ship_to_id, carrier and carrier_code. A process of its own, because a site is made of
 * constants.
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
$rows = (array) $site['rows'];
$queries = array();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ORGANIZATION_COUNTRY', $site['country']);
define('MERCHANT_COUNTRY', '');
define('MERCHANT_RETURN_DAYS', $site['days']);
define('MERCHANT_RETURN_FEES', $site['fees']);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { global $rows; return (string) ($rows[$name] ?? ''); }
function pg_config_text_save($name, $value) { global $rows; $rows[$name] = $value; }
function pg_schema_has($table, $column = '') { return true; }
function pg_address_country_code($country) { return $country; }
function pg_shop_country_code($country) { return trim((string) $country); }
function db($sql) { global $queries; $queries[] = $sql; }

require PG_FUNCTIONS_DIR . '/includes/fn/returns.php';
require PG_FUNCTIONS_DIR . '/includes/fn/return_period.php';

$errors = array();

if ($site['save'] !== null) {
	$checked = pg_return_period_check($site['save']);
	$errors = array_keys($checked['errors']);

	if (!$errors) {
		pg_return_period_save($checked['rows']);
	}
}

$period = pg_return_period();
$window = pg_return_window(array('delivered' => $site['delivered']), $site['today']);

echo json_encode(array(
	'window'  => $window,
	'timing'  => pg_return_timing($window, $site['today']),
	'told'    => pg_return_period_told(),
	'fees'    => basename(pg_return_fees_told()),
	'payer'   => pg_return_shipping_payer($period, pg_return_shipping_payers($period), $window, $site['today'], $site['reason']),
	'of'      => pg_return_shipping_of(array('ship_to_id' => $site['ship_to_id'] ?? 5, 'requested_at' => strtotime($site['today'] . ' 12:00'),
		'reason' => $site['reason'], 'carrier' => $site['carrier'] ?? '', 'carrier_code' => $site['carrier_code'] ?? ''), $window),
	'form_text' => pg_return_shipping_form_text($window, $site['today']),
	'terms'   => pg_return_shipping_terms(),
	'form'    => pg_return_period_form_values(),
	'unsaved' => pg_return_period_unsaved(),
	'rows'    => $rows,
	'queries' => $queries,
	'errors'  => $errors,
));
