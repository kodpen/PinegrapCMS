<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Searches subscriptions and reads one as the Workspace's assistant does, for
 * people with different rights, and prints as JSON how far each came: "read"
 * once a row is asked for, else "refused".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_PANEL', true);
define('PG_INIT_LOADED', true);

class WorkspaceSubscriptionReadStop extends Exception
{
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function escape_like($value) { return (string) $value; }
function pg_schema_has($table, $column = '') { return true; }
function api_load_owner($id) { return array('id' => $id, 'role' => 3); }
function ws_report_ai_api_load() { }
function ws_report_ai_scopes($owner) { return array('customers:read', 'orders:read'); }
function pg_subscription_statuses() { return array('active'); }
function pg_contact_owner_sql() { throw new WorkspaceSubscriptionReadStop('read'); }
function api_rows($sql) { throw new WorkspaceSubscriptionReadStop('read'); }

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');

$out = array();

foreach (array('both' => array(true, true), 'contacts' => array(true, false), 'store' => array(false, true), 'neither' => array(false, false)) as $name => $rights) {
	$asker = array('id' => 5, 'role' => 3, 'contacts' => $rights[0], 'ecommerce' => $rights[1]);

	foreach (array('search', 'read') as $road) {
		$state = array();

		try {
			$answer = ($road === 'search')
				? ws_record_site_search(array(), $asker, $state, 'subscription', array('Box'))
				: ws_record_site_read(array(), $asker, $state, 'subscription', 7);
			$out[$name][$road] = (array_keys($answer) === array('error')) ? 'refused' : 'went on';
		} catch (WorkspaceSubscriptionReadStop $stop) {
			$out[$name][$road] = $stop->getMessage();
		}
	}
}

echo json_encode($out);
