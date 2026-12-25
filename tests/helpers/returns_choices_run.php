<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs migration step 11.0.381 over a config_text kept in an array and prints
 * what the shop's two switches read, as JSON. The first argument, JSON, holds
 * the constants of data/config.php (returns, cancel: true, false or null for
 * a line that is not there), the rows the shop has already, and how often the
 * step runs. A process of its own, because a site is made of constants.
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
$columns = 0;

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('INSTALL_OR_UPDATE', true);

foreach (array('returns' => 'ECOMMERCE_ORDER_RETURNS_ALLOWED', 'cancel' => 'ECOMMERCE_ORDER_CANCEL_ALLOWED') as $key => $constant) {
	if ($site[$key] !== null) {
		define($constant, $site[$key]);
	}
}

function lang($text) { return $text; }
function install_note($text) {}
function install_table_exists($table) { return true; }
function install_add_column($table, $column, $definition) { global $columns; $columns++; }
function pg_config_text($name) { global $rows; return (string) ($rows[$name] ?? ''); }

// INSERT IGNORE: a row already there stays.
function db_q($sql, $params)
{
	global $rows;

	if (strpos($sql, "INSERT IGNORE INTO config_text (name, value) VALUES (?, '1')") !== 0) {
		exit('unexpected: ' . $sql);
	}

	$rows += array($params[0] => '1');
}

require PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php';
require PG_FUNCTIONS_DIR . '/includes/fn/customer_order_switches.php';

for ($run = 0; $run < $site['runs']; $run++) {
	upgrade_2026_11_0_returns_choices();
}

echo json_encode(array('returns' => pg_customer_returns_on(), 'cancel' => pg_customer_cancel_on(), 'rows' => $rows, 'columns' => $columns));
