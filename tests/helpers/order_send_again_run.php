<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the pressed "Send again" (includes/fn/order_send_again_make.php) with
 * stand-ins for the database, the writer of the new order and the mail.
 * Prints what each story answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_send_again_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgSendAgain;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('EMAIL_ADDRESS', 'shop@example.com');
define('ORGANIZATION_NAME', 'Shop');

class shop
{
	public static $newest = 0;
	public static $lock = '1';
	public static $marketplace = false;
	public static $completes = true;
	public static $writes = true;
	public static $mail_breaks = false;
	public static $did = array();
}

function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function e($value) { return addslashes((string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values($text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		shop::$did[] = 'lock';
		return shop::$lock;
	}

	if (strpos($sql, 'RELEASE_LOCK') !== false) {
		shop::$did[] = 'unlock';
		return '1';
	}

	return (strpos($sql, 'MAX(id)') !== false) ? (string) shop::$newest : '';
}

function db_item($sql)
{
	if (strpos($sql, 'FROM countries') !== false) {
		return (strpos($sql, "'US'") !== false) ? array('id' => '1', 'zip_code_required' => '1') : ((strpos($sql, "'TR'") !== false) ? array('id' => '2', 'zip_code_required' => '0') : null);
	}

	return array('id' => (string) shop::$newest, 'order_number' => '1050', 'billing_first_name' => 'Ada', 'billing_last_name' => 'B');
}

function db_items($sql)
{
	if (strpos($sql, 'FROM states') !== false) {
		return (strpos($sql, "'1'") !== false) ? array(array('code' => 'TX', 'name' => 'Texas'), array('code' => 'CA', 'name' => 'California')) : array();
	}

	return array(array('name' => 'Cup <b>', 'quantity' => '1'));
}

function pg_schema_has($table, $column = '') { return true; }
function pg_privacy_order_erased($order) { return !empty($order['erased']); }
function pg_address_postcode_tidy($postcode, $country) { return ($country === 'GB') ? strtoupper($postcode) : $postcode; }
function pg_address_labels($country) { return ($country === 'TR') ? array('city' => 'District', 'state' => 'Province') : array('city' => 'City', 'state' => 'State / Province'); }
function pg_address_required_error($slot, $country) { return ($slot === 'zip') ? 'Zip/Postal Code is required.' : pg_address_labels($country)[$slot] . ' is required.'; }
function pg_address_labels_html($current, $slot, $country_field, $country) { return array('text' => pg_address_labels($country)[$slot], 'attrs' => ' data-pg-addr-label="' . $country_field . '"'); }
function pg_address_text_fields($country = '')
{
	return array('first_name' => array(50, 'First Name'), 'last_name' => array(50, 'Last Name'), 'company' => array(50, 'Company'), 'address_1' => array(255, 'Address 1'),
		'address_2' => array(255, 'Address 2'), 'city' => array(50, 'City'), 'state' => array(50, 'State'), 'zip_code' => array(50, 'Zip'), 'phone_number' => array(50, 'Phone'));
}
function pg_state_is($state, $text) { return in_array(strtolower($text), array(strtolower($state['code']), strtolower($state['name'])), true); }
function pg_phone_number_can_exist($text) { return (bool) preg_match('/^[\d ()+-]{4,}$/', $text); }
function pg_ship_to_district_ready() { return true; }
function pg_ship_to_district_value() { return ''; }
function pg_subscription_address_method($product_id, $address, $first) { return array('shipping_method_id' => ($product_id === 9) ? 5 : 4, 'shipping_method_code' => 'M' . $product_id); }
function pg_site_lang($build) { return $build(); }
function pg_order_mail_lang($order, $build) { shop::$did[] = 'language of ' . $order['id']; return $build(); }
function pg_audit_record($action, $table, $id) { shop::$did[] = 'audit ' . $id; }
function pg_log_lang($text) { return lang($text); }
function pg_order_staff_note_add($order_id, $words) { shop::$did[] = 'staff note ' . $order_id . ' ' . $words; return true; }
function log_activity($text) { shop::$did[] = 'log ' . $text; }
function pg_order_log_number($order) { return (string) $order['order_number']; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }
function pg_order_line_name_sql() { return 'name'; }
function pg_tr_data_text($text) { return $text; }
function pg_order_paid_mail_to($order) { return 'ada@example.com'; }
function pg_order_paid_mail_url($order) { return 'https://shop.example/order?id=' . $order['id']; }
function pg_order_mail_to_contact_log() {}
function email($mail)
{
	if (shop::$mail_breaks) {
		throw new \RuntimeException('no mail');
	}

	shop::$did[] = 'mail ' . $mail['to'] . ' ' . $mail['subject'];
	return true;
}

// The writer of an order that follows another.
function pg_order_follow_first($order_id)
{
	return array('order' => array('id' => $order_id), 'lines' => array(
		7 => array('id' => 7, 'product_id' => 8, 'product_name' => 'CUP', 'tax_rate' => '20.000'),
		8 => array('id' => 8, 'product_id' => 9, 'product_name' => 'PLATE', 'tax_rate' => null)));
}
function pg_order_follow_write($first, $kind, $lines, $now, $addresses = array())
{
	shop::$did[] = array('write', $kind, $lines, $addresses);
	shop::$newest = shop::$writes ? 50 : 0;
	return shop::$newest;
}
function pg_order_follow_complete($order_id, $first, $amounts, $now)
{
	shop::$did[] = 'complete ' . $order_id . ' ' . json_encode($amounts);
	return shop::$completes ? '1050' : null;
}
function pg_order_follow_remove($order_id) { shop::$did[] = 'remove ' . $order_id; }

foreach (array('return_pieces', 'order_follow_names', 'order_send_again', 'order_send_again_make') as $file) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
	$source = preg_replace('/^<\?php/', '', str_replace("\r\n", "\n", $source));
	$source = preg_replace('/^\s*require_once\(.*\);$/m', '', $source);

	$source = str_replace('catch (Throwable', 'catch (\\Throwable', $source);

	if ($file === 'order_send_again') {
		$source = str_replace('function pg_order_send_again_deliveries(', 'function real_deliveries(', $source);
		$source = str_replace('function pg_order_send_again_marketplace(', 'function real_marketplace(', $source);
	}

	eval('namespace PgSendAgain; ' . $source);
}

function pg_order_send_again_marketplace($order_id) { return shop::$marketplace; }
function pg_order_send_again_deliveries($order_id)
{
	$line = array('ship_to_id' => 3, 'quantity' => 2, 'most' => 2, 'why' => '', 'forms' => 0);

	return array(3 => array('address' => array('id' => 3, 'first_name' => 'Ada', 'last_name' => 'B', 'company' => '', 'address_1' => 'Street 1', 'address_2' => '', 'city' => 'Austin',
		'state' => 'TX', 'zip_code' => '78701', 'country' => 'US', 'phone_number' => ''), 'goods_left' => true, 'most' => 4, 'lines' => array(
		7 => array('id' => 7, 'name' => 'Cup', 'product_id' => 8, 'stock_parts' => array(array('product_id' => 8, 'name' => 'CUP', 'each' => 1, 'stock' => 0))) + $line, 8 => array('id' => 8, 'name' => 'Plate', 'product_id' => 9) + $line)));
}

function press(array $sent, array $order = array(), $only_check = false)
{
	shop::$did = array();

	return pg_order_send_again_make($order + array('id' => 5, 'order_number' => '1001', 'status' => 'complete', 'type' => 'ecommerce'),
		$sent + array('send_again_ship_to' => '3', 'send_again_qty' => array('7' => '1'), 'send_again_kind' => 'resend_broken', 'send_again_seen' => '0'), $only_check) + array('did' => shop::$did);
}

function typed(array $change)
{
	return array('send_again_address' => $change + pg_order_send_again_deliveries(5)[3]['address']);
}

$out = array();
$out['checked'] = press(array(), array(), true);
$out['made'] = press(array());
$out['twice'] = press(array());

shop::$newest = 0;
$out['same_address'] = press(typed(array()));
shop::$newest = 0;
$out['moved'] = press(typed(array('address_1' => 'New Road 2', 'state' => 'california')));
shop::$newest = 0;
$out['two_methods'] = press(typed(array('city' => 'Dallas')) + array('send_again_qty' => array('7' => '1', '8' => '1')));

shop::$newest = 0;
$out['no_state'] = press(typed(array('state' => 'Nowhere')));
$out['no_zip'] = press(typed(array('zip_code' => '')));
$out['no_country'] = press(typed(array('country' => 'XX')));
$out['stateless'] = press(typed(array('country' => 'TR', 'state' => '', 'zip_code' => '')));

shop::$newest = 0;
shop::$lock = '0';
$out['busy'] = press(array());
shop::$lock = '';
$out['no_locks'] = press(array());
shop::$lock = '1';

shop::$newest = 0;
shop::$marketplace = true;
$out['marketplace'] = press(array());
shop::$marketplace = false;
$out['cancelled'] = press(array(), array('status' => 'cancelled'));

shop::$newest = 0;
shop::$completes = false;
$out['not_completed'] = press(array());
shop::$completes = true;
shop::$newest = 0;
shop::$writes = false;
$out['not_written'] = press(array());
shop::$writes = true;

shop::$newest = 0;
shop::$mail_breaks = true;
$out['no_mail'] = press(array('send_again_kind' => 'resend_other', 'send_again_note' => "Crushed\n by the van"));

$out['body'] = pg_order_send_again_mail_body(array('customer' => '<Ada>', 'order_number' => '1001', 'lines' => array(array('name' => 'Cup <b>', 'quantity' => 2)), 'order_url' => '', 'from_name' => 'Shop'));

echo '@@RESULT@@' . json_encode($out);
