<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One return from a payment service, for tests/session_payment_bridge_test.php:
 * an install in /shop/ with the rows and the clock the test gives it. Prints
 * the session it ends with as JSON. A process of its own, as a session lasts
 * for a whole request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

ob_start();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require PG_FUNCTIONS_DIR . '/includes/fn/session_install.php';
require PG_FUNCTIONS_DIR . '/includes/fn/session_payment_bridge.php';

$ask = json_decode(base64_decode($argv[1]), true);
define('PATH', '/shop/');
$_SERVER['SCRIPT_NAME'] = '/shop/pinegrap/' . $ask['script'];
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] . '?mode=' . $ask['mode'];
$_GET = array('mode' => $ask['mode'], 'page_id' => $ask['page_id']);
$_POST = $ask['post'];
$_COOKIE = $ask['cookies'];

function pg_payment_return_modes()
{
	return array('iyzico' => 'iyzipay_threedsecure_return', 'pay_with_iyzico' => 'pay_with_iyzico_return', 'stripe' => 'stripe_return');
}

function pg_payment_order_driver($method)
{
	$drivers = array('Credit/Debit Card' => 'stripe', 'Pay With Iyzico' => 'pay_with_iyzico');

	return $drivers[$method] ?? '';
}

function pg_legal_document_ticked($value)
{
	return is_scalar($value) && !in_array(trim((string) $value), array('', '0'), true);
}

function pg_config_text($name)
{
	global $ask;

	return ($name === PG_SESSION_PAYMENT_SINCE) ? $ask['since'] : '';
}

function e($text)
{
	return addslashes($text);
}

function db_item($sql)
{
	global $ask;

	return preg_match("/FROM orders WHERE id = '([0-9]+)'/", $sql, $found) ? ($ask['orders'][$found[1]] ?? null) : null;
}

function db_value($sql)
{
	global $ask;

	return preg_match("/FROM (\w+) WHERE \w+ = '(\w+)'/", $sql, $found) ? ($ask['links'][$found[1]][$found[2]] ?? '') : '';
}

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $ask['store']);
ini_set('session.name', 'PHPSESSID');
ini_set('session.cookie_path', '/');
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', '1');

$own = $_COOKIE[pg_session_install_name('PHPSESSID', PATH)] ?? '';

if ($own !== '') {
	session_id($own);
}

pg_session_install_open();
$id = session_id();
$carried = pg_session_payment_carry();
$session = $_SESSION;
unset($session[PG_SESSION_INSTALL_KEY]);
$answer = array('carried' => $carried, 'session' => $session, 'same' => ($id === session_id()), 'name' => session_name(),
	'cookies' => ini_get('session.use_cookies'), 'open' => session_status() === PHP_SESSION_ACTIVE);
session_write_close();

$noise = ob_get_clean();
echo json_encode($answer) . $noise;
