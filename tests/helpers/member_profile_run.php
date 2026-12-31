<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/member_profile.php in a namespace of its own, whose
 * database functions only take notes, and prints what it wrote as JSON.
 * Usage: php member_profile_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Member;

if (PHP_SAPI !== 'cli') {
	exit;
}

$pg_dir = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $pg_dir);
define('REGISTRATION_CONTACT_GROUP_ID', 9);
$widgets = file_get_contents($pg_dir . '/includes/fn/widgets_account.php');
$code = '';
foreach (array('pg_sw_posted_control', 'pg_my_account_profile_tax_columns', 'pg_my_account_profile_columns', 'pg_my_account_profile_new_contact_opt_in') as $name) {
	$start = strpos($widgets, "\nfunction " . $name . '(');
	$code .= substr($widgets, $start, strpos($widgets, "\n}\n", $start) - $start + 3);
}
eval('namespace Member; ' . $code);
eval('namespace Member; ' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');", '', substr(file_get_contents($pg_dir . '/includes/fn/member_profile.php'), 5)));

class db { public static $con = null; }
class Shop { public static $account; public static $contact; public static $log; public static $fail; }
class Form {
	private $values;
	public function __construct($values) { $this->values = $values; }
	public function get_field_value($name) { return isset($this->values[$name]) ? $this->values[$name] : ''; }
	public function field_in_session($name) { return isset($this->values[$name]); }
}
// The account widgets' file is stood in for by the functions cut from it above.
function pg_widget_load($family) {}
function db_q($sql, array $params = array()) {
	if (strpos($sql, 'FROM user') !== false) { return new \ArrayObject(array(Shop::$account)); }
	if (strpos($sql, 'FROM contacts') !== false) { return new \ArrayObject(Shop::$contact ? array(array('id' => 1)) : array()); }
	Shop::$log[] = array(trim(strtok($sql, ' ') . ' ' . strtok(' ') . ' ' . strtok(' ')), substr_count($sql, '?') === count($params), $sql, $params);
	return !(Shop::$fail && (strpos($sql, Shop::$fail) === 0));
}
function mysqli_fetch_assoc($result) { return $result[0]; }
function mysqli_num_rows($result) { return count($result); }
function pg_contact_insert($set, array $params) { return db_q('INSERT INTO contacts SET ' . $set, $params) ? 77 : 0; }
function db_item($sql) { return array('refused' => '1', 'opted_in' => '1'); }
function pg_contact_refused_sql() { return "opt_in = '0'"; }
function pg_email_address_sql($column, $address) { return $column . " = '" . $address . "'"; }
function pg_contact_opt_in_columns($answered, $asked, $value) { return array('opt_in' => (string) $value); }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_site_record($action, $table, $id) { Shop::$log[] = array('audit ' . $action . ' ' . $id); }
function pg_contact_details_moved($id, array $before) {}
function pg_announce_contact_created($id, $email) { Shop::$log[] = array('announce ' . $id . ' ' . $email); }
function pg_audience_door_join($id, $group) { Shop::$log[] = array('join ' . $id . ' ' . $group); }

function run($account, $contact, $values, $controls, $posted = array(), $fail = '') {
	Shop::$account = $account; Shop::$contact = $contact; Shop::$log = array(); Shop::$fail = $fail;
	$id = pg_member_profile_save(new Form($values), 5, $controls, $posted);
	return array('id' => $id, 'log' => Shop::$log);
}
$member = array('user_contact' => '12', 'user_email' => 'a@example.com');
$new = array('user_contact' => '0', 'user_email' => 'a@example.com');
print json_encode(array(
	'some'   => run($member, true, array('company' => 'Öz', 'business_city' => 'Not named', 'tax_number' => ' 1 '), array('company', 'tax_number')),
	'posted' => run($member, true, array('first_name' => 'A', 'timezone' => 'Europe/Berlin'), null, array('token', 'first_name', 'timezone')),
	'new'    => run($new, false, array('first_name' => 'A'), array('first_name')),
	'gone'   => run(null, false, array('first_name' => 'A'), array('first_name')),
	'failed' => run($member, true, array('first_name' => 'A'), array('first_name'), array(), 'UPDATE contacts')));
