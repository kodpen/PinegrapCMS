<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends states to the storefront API's address book and profile, with
 * stand-ins for the shop's functions, and prints for each what was saved or
 * refused. A process of its own. Usage: php storefront_state_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class Answered extends Exception {}

class S
{
	public static $stored = array();
}

class liveform
{
	public $values = array();
	public function __construct($name) {}
	public function assign_field_value($name, $value) { $this->values[$name] = $value; }
	public function field_error_texts() { return array(); }
	public function remove() {}
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($value) { return addslashes((string) $value); }
function api_field_error($field, $code, $message) { return array('field' => $field, 'code' => $code, 'message' => $message); }
function api_fail_field_errors($errors) { throw new Answered('422 ' . implode(',', array_column($errors, 'field'))); }
function api_fail_validation($message, $field = null) { throw new Answered('422 ' . $field); }
function api_dry_run_stop($would, $resource, $detail = array()) {}
function api_storefront_customer() { return array('kind' => 'customer', 'user_id' => 2, 'contact_id' => 1); }

// The shop sells to the United States, whose states it lists, and to Germany.
function api_value($sql) { return preg_match("/code = '(us|de)'/i", $sql, $found) ? strtoupper($found[1]) : null; }
function api_rows($sql)
{
	if (strpos($sql, 'FROM address_book') !== false) {
		return array(S::$stored);
	}

	return preg_match("/countries\.code = 'US'/", $sql) ? array(array('code' => 'AL', 'name' => 'Alabama'), array('code' => 'TX', 'name' => 'Texas')) : array();
}

function api_row($sql) { return S::$stored; }
function pg_subscription_address_book_uses($rows, $user_id) { return $rows; }
function pg_address_book_check($form, $controls, $user_id, $id, $type) { return true; }
function pg_member_profile_check($form, $controls) { return true; }
function _saved($form, $controls)
{
	$values = array_intersect_key($form->values, array_flip($controls));
	ksort($values);

	throw new Answered(json_encode($values));
}
function pg_address_book_save($form, $controls, $user_id, $id, $type) { _saved($form, $controls); }
function pg_member_profile_save($form, $user_id, $controls) { _saved($form, $controls); }

require_once PG_FUNCTIONS_DIR . '/includes/fn/country_states.php';
require_once __DIR__ . '/file_alone.php';

pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_addresses_returns.php', array('liveform.class.php'));
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php', array('liveform.class.php'));

// Both doors with one body; the profile's columns are read by their address names.
function sent($params, $country = '', $state = '')
{
	$out = array();

	foreach (array('address' => '', 'profile' => 'business_') as $door => $prefix) {
		S::$stored = array($prefix . 'country' => $country, $prefix . 'state' => $state);

		try {
			($door === 'address') ? api_storefront_customer_address_save(array('id' => 3) + $params) : api_storefront_customer_update($params);
			$out[$door] = 'nothing';
		} catch (Answered $e) {
			$out[$door] = str_replace('business_', '', $e->getMessage());
		}
	}

	return $out;
}

echo json_encode(array(
	'code'            => sent(array('country' => 'us', 'state' => 'al')),
	'name'            => sent(array('country' => 'US', 'state' => ' alabama ')),
	'unknown'         => sent(array('country' => 'US', 'state' => 'Narnia')),
	'alone'           => sent(array('state' => 'Texas'), 'US', 'AL'),
	'alone_unknown'   => sent(array('state' => 'Narnia'), 'US', 'AL'),
	'no_list'         => sent(array('country' => 'DE', 'state' => 'Bayern')),
	'no_country'      => sent(array('state' => 'Bayern')),
	'emptied'         => sent(array('state' => ''), 'US', 'AL'),
	'moved'           => sent(array('country' => 'US'), 'DE', 'Bayern'),
	'moved_named'     => sent(array('country' => 'US'), 'DE', 'Texas'),
	'old_other_field' => sent(array('city' => 'Mobile'), 'US', 'Narnia'),
	'old_sent_back'   => sent(array('country' => 'US', 'state' => 'Narnia', 'city' => 'Mobile'), 'US', 'Narnia'),
	'bad_country'     => sent(array('country' => 'XX', 'state' => 'Narnia')),
));
