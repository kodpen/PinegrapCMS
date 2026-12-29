<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the parts of submit_order.php and shipping.php that write an amount
 * into the Site Log, cut from their source, with the base currency sign given
 * as the first argument (as the currencies table stores it) and its code as
 * the second, and prints the lines and the packages text as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/site_log_money_sign_test.php runs it as a process of
 * its own, for the sign is a constant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_SYMBOL', $argv[1]);
define('BASE_CURRENCY_CODE', $argv[2]);

$lines = array();

function log_activity($text)
{
	$GLOBALS['lines'][] = $text;
}

function pg_log_lang($properties)
{
	foreach ($properties['vars'] as $number => $value) {
		$properties['string'] = str_replace('{var:' . ($number + 1) . '}', (string) $value, $properties['string']);
	}

	return $properties['string'];
}

function pg_staff_lang(callable $build)
{
	return $build();
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

// The source from the first $from to the end of the first $to after it.
function site_log_money_sign_part($file, $from, $to)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	if ($end === false) {
		echo $file . ': the part was not found';
		exit(1);
	}

	return substr($source, $start, $end + strlen($to) - $start);
}

$_SESSION = array('ecommerce' => array('order_id' => 7));

// The total rose while the page was open: minor units now, the form's figure before.
$reference_code = 'REF';
$total = 123456;
$old_total = '1,200.50';
eval(site_log_money_sign_part('submit_order.php', "log_activity(pg_log_lang(array(\n            'string' => 'Order (id: {var:1}, reference code: {var:2}) was not accepted because the new total", ')));'));

$minimum_order = array('minimum' => 5000);
$order_id = 7;
eval(site_log_money_sign_part('includes/fn/order_checks.php', "log_activity(pg_log_lang(array(\n            'string' => 'Order (id: {var:1}) was not accepted because it is below the minimum", ')));'));

// Two packages with a live rate: a container (with a cost of its own) and an item.
$ship_to_id = 3;
$service = 'UPS Ground';
$state = 'TX';
$zip_code = '78701';
$rates = array('a' => 1000, 'b' => 750);
$packages = array(
	array('rate_key' => 'a', 'container' => array('name' => 'Box', 'cost' => 250), 'items' => array(array('name' => 'Cup'), array('name' => 'Tea'))),
	array('rate_key' => 'b', 'items' => array(array('name' => 'Lamp'))),
);
eval(site_log_money_sign_part('shipping.php', "\$rate = 0;\n    \$error = false;\n    \$description = '';", 'print_r($packages, true)))));'));

echo '@@RESULT@@' . json_encode(array('lines' => $lines, 'packages' => $description));
