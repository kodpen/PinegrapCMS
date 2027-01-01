<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_currency_rate() over some days with the database answered by a
 * stand-in, in a PHP of its own, and prints for each day the answer and how
 * many queries named it. For tests/currency_rate_day_test.php.
 *
 * Arguments: the days.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_CODE', 'USD');

$GLOBALS['asked'] = 0;

function db_item($sql)
{
	$GLOBALS['asked']++;

	return array('rate' => '1.10000000', 'rate_date' => '2026-02-20', 'source' => 'frankfurter');
}
function escape($value) { return addslashes((string) $value); }
function pg_config_text($name) { return ''; }

require PG_FUNCTIONS_DIR . '/includes/fn/base_move.php';
require PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php';

$answers = array();

foreach (array_slice($argv, 1) as $day) {
	$GLOBALS['asked'] = 0;
	$rate = pg_currency_rate('EUR', $day);
	$answers[$day] = array(is_array($rate) ? $rate['rate_date'] : $rate, $GLOBALS['asked']);
}

echo json_encode($answers);
