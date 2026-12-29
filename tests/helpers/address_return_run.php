<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/address_book.php and includes/fn/return_customer.php in a
 * namespace of their own, whose database, mail and bell functions only take
 * notes, and prints what they did as JSON.
 * Usage: php address_return_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Shopper;

if (PHP_SAPI !== 'cli') {
	exit;
}

$pg_dir = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $pg_dir);
$widgets = file_get_contents($pg_dir . '/includes/fn/widgets_account.php');
$start = strpos($widgets, "\nfunction pg_sw_posted_control(");
eval('namespace Shopper; ' . substr($widgets, $start, strpos($widgets, "\n}\n", $start) - $start + 3));
eval('namespace Shopper; ' . substr(file_get_contents($pg_dir . '/includes/fn/address_book.php'), 5));
eval('namespace Shopper; ' . substr(file_get_contents($pg_dir . '/includes/fn/return_customer.php'), 5));

class db { public static $con = null; }
class Shop { public static $log = array(); public static $taken = false; public static $fail = false; public static $hits = 0; public static $created; public static $status = 'requested'; }
class Form {
	public $values;
	public $errors = array();
	public function __construct($values) { $this->values = $values; }
	public function get_field_value($name) { return isset($this->values[$name]) ? $this->values[$name] : ''; }
	public function assign_field_value($name, $value) { $this->values[$name] = $value; }
	public function validate_required_field($name, $message) { if ($this->get_field_value($name) === '') { $this->errors[$name] = $message; } }
	public function mark_error($name, $message) { $this->errors[$name] = $message; }
	public function check_form_errors() { return !empty($this->errors); }
}
// The account widgets' file is stood in for by the function cut from it above.
function pg_widget_load($family) {}
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return vsprintf(preg_replace('/\{var:\d\}/', '%s', $text['string']), $text['vars']); }
function e($value) { return $value; }
function db_value($sql) {
	return (strpos($sql, "'US'") !== false) ? 1 : 0;
}
function db_q($sql, array $params = array()) {
	if (strpos($sql, 'SELECT id FROM address_book') === 0) { return new \ArrayObject(Shop::$taken ? array(1) : array()); }
	Shop::$log[] = array(preg_replace('/\s+/', ' ', $sql), $params);
	return !Shop::$fail;
}
function mysqli_num_rows($result) { return count($result); }
function mysqli_insert_id($con) { return 77; }
function pg_liveform_salutation_values($form, $names) {}
function pg_address_liveform_lengths($form) {}
function pg_address_required_error($slot, $country) { return ($slot === 'zip') ? 'Zip/Postal Code is required.' : (($country === 'TR') ? array('city' => 'District', 'state' => 'Province') : array('city' => 'City', 'state' => 'State / Province'))[$slot] . ' is required.'; }

function pg_return_create($order, $ship_to, $quantities, $reason, $note, $options) { Shop::$log[] = array('create', $order, $ship_to, $quantities, $reason, $note, $options); return Shop::$created; }
function pg_return_send_request_mail($id) { Shop::$log[] = array('mail', $id); }
function pg_return_notify_staff($id, $what) { Shop::$log[] = array('bell', $id, $what); }
function log_activity($text, $user = '') { Shop::$log[] = array('log', $text, $user); }
function db_item($sql) { return (strpos($sql, "'9'") !== false) ? array('order_id' => '1', 'status' => Shop::$status) : null; }
function pg_return_can_move($from, $to, $by) { return ($by === 'customer') && (($from === 'requested' && $to === 'closed') || ($from === 'approved' && $to === 'shipped')); }
function pg_return_move($id, $to, $options) { Shop::$log[] = array('move', $id, $to, $options); return array('ok' => true, 'error' => ''); }

// Global: the module asks function_exists() for these two.
eval('namespace {
	function waf_rate_exceeded($subject, $scope, $limit, $seconds) { return ($subject === "return|5") && ($scope === "order_return") && ($seconds === 3600) && (++\Shopper\Shop::$hits > $limit); }
	function waf_rate_hits($subject, $scope, $seconds) { return (($subject === "return|5") && ($scope === "order_return") && ($seconds === 3600)) ? \Shopper\Shop::$hits : 0; }
}');

function save($values, $controls, $id, $type, $taken = false, $fail = false) {
	Shop::$log = array(); Shop::$taken = $taken; Shop::$fail = $fail;
	$form = new Form($values);
	$ok = pg_address_book_check($form, $controls, 5, $id, $type);
	return array('ok' => $ok, 'errors' => array_keys($form->errors), 'id' => $ok ? pg_address_book_save($form, $controls, 5, $id, $type) : 0, 'log' => Shop::$log);
}
function did($call) { Shop::$log = array(); return array('got' => $call(), 'log' => Shop::$log); }

$full = array('ship_to_name' => 'Home', 'first_name' => 'Ayla', 'last_name' => 'T', 'address_1' => 'Hauptstr. 1', 'city' => 'Berlin', 'country' => 'DE');
$order = array('id' => 1, 'order_number' => '5001');
$again = array('ok' => true, 'error' => '', 'id' => 9, 'repeat' => true);
Shop::$created = array('ok' => true, 'error' => '', 'id' => 9, 'repeat' => false);
$request = function () use ($order) { return pg_return_customer_request($order, 5, 21, array(11 => 1), 'other', 'Why', array(), 'ayla'); };
$out = array(
	'new'      => save($full + array('phone_number' => '1'), null, 0, 0),
	'change'   => save($full + array('company' => 'Not drawn'), array('first_name', 'city'), 7, 0),
	'type'     => save($full + array('address_type' => 'business'), array('city'), 7, 1),
	'empty'    => save(array(), null, 0, 1),
	'drawn'    => save(array('ship_to_name' => 'Home'), array('company'), 7, 0),
	'states'   => save(array('country' => 'US') + $full, null, 0, 0),
	'taken'    => save($full, null, 0, 0, true),
	'failed'   => save($full, null, 0, 0, false, true),
	'delete'   => did(function () { return pg_address_book_delete(7, 5); }),
	'request'  => did($request));
Shop::$created = $again;
$out['repeat'] = did($request);
Shop::$created = array('ok' => false, 'error' => 'No.', 'id' => 0, 'code' => 'window_closed');
$out['refused'] = did($request);
$move = function ($id, $target, $order) { return function () use ($id, $target, $order) { return pg_return_customer_move($order, 5, $id, $target, 'T1'); }; };
$out['withdraw'] = did($move(9, 'closed', $order));
$out['too_early'] = did($move(9, 'shipped', $order));
$out['staff_move'] = did($move(9, 'refunded', $order));
$out['other_order'] = did($move(9, 'closed', array('id' => 2, 'order_number' => '')));
$out['no_return'] = did($move(10, 'closed', $order));
Shop::$status = 'approved';
$out['shipped'] = did($move(9, 'shipped', array('id' => 1, 'order_number' => '')));
Shop::$hits = 9;
$out['tenth'] = array(pg_return_customer_used_up(5), pg_return_customer_limited(5));
$out['eleventh'] = array(pg_return_customer_used_up(5), pg_return_customer_limited(5));
print json_encode($out);
