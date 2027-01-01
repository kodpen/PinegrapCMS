<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One request that announces events and sends one waiting row, for
 * tests/webhook_permissions_in_force_test.php: the real queueing and delivery
 * over the subscription, application, account and bell rows the test gives.
 * Prints what was queued, told and asked as JSON. A process of its own, as
 * the owner's row is kept for a whole request. The receiver's address is one
 * the address guard refuses, so a row that is tried stays with an attempt.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$ask = json_decode(base64_decode($argv[1]), true);

$out = array('queued' => array(), 'bell' => array(), 'owner_reads' => 0, 'waiting' => '');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', $ask['shop']);

function pg_schema_has($table, $column = '')
{
	return $column !== 'channel_group_id';
}

function pg_schema_columns($table)
{
	return array('user_id', 'user_manage_ecommerce', 'user_manage_contacts', 'user_manage_forms', 'user_manage_erp');
}

function pg_user_has_disabled_at()
{
	return true;
}

function pg_user_enabled_sql($alias = '')
{
	return ' AND user_disabled_at = 0';
}

function pg_json_encode_answer($value)
{
	return json_encode($value);
}

function lang($text)
{
	return is_array($text) ? $text['string'] : $text;
}

function escape($text)
{
	return addslashes((string) $text);
}

function log_activity($text, $user = '')
{
}

// A subscription with its application, as the two queries read it.
function webhook_owner_run_hook()
{
	global $ask;

	return array(
		'id' => 7, 'app_id' => 3, 'url' => 'http://127.0.0.1/', 'secret' => 's', 'status' => 'active',
		'events' => json_encode($ask['events']), 'app_scopes' => json_encode($ask['scopes']), 'app_owner_user_id' => 5,
		'app_status' => 'active', 'app_expires_at' => 0, 'app_kind' => $ask['kind'],
		'app_owner_username' => 'ayse', 'app_owner_disabled_at' => 0
	);
}

function db_items($sql)
{
	return (strpos($sql, 'FROM api_webhooks') !== false) ? array(webhook_owner_run_hook()) : array();
}

function db_item($sql)
{
	global $ask, $out;

	if (strpos($sql, 'FROM api_webhooks') !== false) {
		return webhook_owner_run_hook();
	}

	if (strpos($sql, 'FROM user') !== false) {
		$out['owner_reads']++;

		return array(
			'user_id' => 5, 'user_username' => 'ayse', 'user_role' => $ask['role'],
			'user_manage_ecommerce' => $ask['manages_shop'] ? 'yes' : 'no', 'user_manage_contacts' => 'no', 'user_manage_forms' => 'no',
			'user_manage_erp' => null
		);
	}

	return null;
}

function db_value($sql)
{
	global $ask;

	return ((strpos($sql, 'FROM notifications') !== false) && $ask['told']) ? 1 : '';
}

function db($sql)
{
	global $out;

	if (preg_match("/INSERT INTO api_webhook_queue.*?VALUES \\(\\s*'\\d+',\\s*'([a-z._]+)',\\s*'(.*?)',\\s*'0'/s", $sql, $found)) {
		$out['queued'][] = $found[1];
		$out['bodies'][] = json_decode(stripslashes($found[2]), true);
	} elseif (strpos($sql, 'DELETE FROM api_webhook_queue') !== false) {
		$out['waiting'] = 'dropped';
	} elseif (strpos($sql, 'UPDATE api_webhook_queue') !== false) {
		$out['waiting'] = 'tried';
	} elseif (strpos($sql, 'DELETE') !== false) {
		$out['deleted'] = true;
	}

	return true;
}

function create_notification($row)
{
	global $out;

	$out['bell'][] = array($row['action'], $row['title'], $row['form_id'], $row['order_id']);
}

// A shop that is off and holds nothing.
function pg_shop_part_open($part, $on = null) { return ECOMMERCE; }

require PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php';

foreach ($ask['announce'] as $event) {
	api_webhook_enqueue($event, isset($ask['data']) ? $ask['data'] : array('id' => 1), true);
}

// Whether queueing alone asked the modules for their events: on a site that
// means the Workspace's and the ERP's files.
$out['modules'] = in_array('modules.php', array_map('basename', get_included_files()), true);

if ($ask['waiting'] !== '') {
	api_webhook_deliver(array('id' => 9, 'webhook_id' => 7, 'event' => $ask['waiting'], 'payload' => '{}', 'attempts' => 0));
}

echo json_encode($out);
