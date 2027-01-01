<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Calls the handlers it is given for owners with different rights and prints
 * as JSON how far each call came: "refused <permission>", or "read" once it
 * asks for a row. Arguments: the shop's switch (on or off), the parts a shop
 * that is switched off still holds, separated by commas, and the handlers as
 * JSON in base64 (route id => function of includes/api/resources/customers.php
 * or subscriptions.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_PANEL', true);
define('PG_INIT_LOADED', true);
define('ECOMMERCE', ($argv[1] ?? 'on') === 'on');

class ApiSubscriptionMoveStop extends Exception
{
}

$held = explode(',', $argv[2] ?? '');
$app = null;
$dry = false;

function pg_shop_off($on = null) { return !(($on === null) ? ECOMMERCE : $on); }
function pg_shop_part_open($part, $on = null) { global $held; return !pg_shop_off($on) || in_array($part, $held, true); }
function pg_schema_has($table, $column = '') { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($value) { return addslashes((string) $value); }
function api_current_app() { global $app; return $app; }
function api_current_scopes() { return array('customers:write'); }
function api_dry_run_requested() { global $dry; return $dry; }
function pg_contact_owner_sql() { throw new ApiSubscriptionMoveStop('read'); }
function pg_subscriptions_ready() { throw new ApiSubscriptionMoveStop('read'); }
function api_row($sql) { throw new ApiSubscriptionMoveStop('read'); }
function api_rows($sql) { throw new ApiSubscriptionMoveStop('read'); }
function db_values($sql) { throw new ApiSubscriptionMoveStop('read'); }
function api_fail_scope($needed) { throw new ApiSubscriptionMoveStop('refused ' . $needed); }

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/subscriptions.php');

$owner = function ($role, $store, $contacts) {
	return array('id' => 5, 'username' => 'x', 'role' => $role, 'manage_ecommerce' => $store, 'manage_contacts' => $contacts, 'manage_forms' => false);
};

$owners = array(
	'administrator'      => $owner(0, false, false),
	'manager'            => $owner(2, false, false),
	'store and contacts' => $owner(3, true, true),
	'contacts'           => $owner(3, false, true),
);

$out = array();

foreach ((array) json_decode((string) base64_decode($argv[3] ?? ''), true) as $id => $handler) {
	foreach ($owners as $name => $person) {
		foreach (array(false, true) as $dry) {
			$app = array('id' => 1, 'name' => 'x', 'owner' => $person);

			try {
				$handler(array('id' => 12, 'subscription_id' => 7, 'address_book_id' => 3, 'quantity' => 2, 'limit' => 50));
				$answer = 'went on';
			} catch (ApiSubscriptionMoveStop $stop) {
				$answer = $stop->getMessage();
			}

			$out[$id][$name][] = $answer;
		}
	}
}

echo json_encode($out);
