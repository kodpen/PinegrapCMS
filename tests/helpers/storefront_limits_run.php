<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/api/storefront_limits.php with the firewall's counters kept
 * in an array and prints what it answered as JSON. The address functions are
 * waf.php's own, read from the file.
 * Usage: php storefront_limits_run.php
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

class Refused extends Exception {}

class S
{
	public static $hits = array();
	public static $holds = array();
	public static $header = '';
	public static $app = 7;
	public static $on = true;
	public static $retry = '';
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
$waf = str_replace("\r\n", "\n", (string) file_get_contents($root . '/waf.php'));

foreach (array('waf_is_ip', 'waf_ip_is_private_or_reserved', 'waf_ip_subject', 'waf_ip_normalize', 'waf_ip_packed', 'waf_ip_unmap') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $waf, $match)) {
		eval($match[0]);
	}
}

function waf_rate_hits($subject, $scope, $window) { return S::$hits[$scope . ' ' . $subject] ?? 0; }
function waf_rate_record($subject, $scope, $window) { $k = $scope . ' ' . $subject; return S::$hits[$k] = (S::$hits[$k] ?? 0) + 1; }
function waf_rate_hold($subject, $scope) { S::$holds[$scope . ' ' . $subject] = 1; }
function waf_rate_hold_state($subject, $scope, $seconds) { return array('hits' => S::$holds[$scope . ' ' . $subject] ?? 0); }
function waf_rate_sweep() {}
function pg_login_throttle_enabled() { return S::$on; }
function pg_login_throttle_limits() { return array('attempts' => 10, 'attempts_address' => 50, 'window' => 900, 'lockout' => 3600); }
function pg_login_throttle_account_subject($name) { return 'w:' . strtolower($name); }
function api_header($name) { return ($name === 'Pinegrap-Shopper-Address') ? S::$header : ''; }
function api_client_ip() { return '192.0.2.9'; }
function api_current_app() { return array('id' => S::$app); }
function api_extra_headers($name, $value) { S::$retry = $value; }
function api_fail($status, $code, $message) { throw new Refused($status . ' ' . S::$retry); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $who = '') {}

require_once($root . '/includes/api/storefront_limits.php');

function fresh() { S::$hits = S::$holds = array(); S::$header = ''; S::$app = 7; S::$on = true; }
function answer($call) { try { $call(); return ''; } catch (Refused $e) { return $e->getMessage(); } }

$out = array('stated' => array());

foreach (array('8.8.8.8', '::ffff:8.8.8.8', '2A00:1450:0:0::1', '', 'x', '10.0.0.1', '127.0.0.1', '192.168.1.4', '::1', 'fc00::1', '::ffff:10.1.1.1', '8.8.8.8, 9.9.9.9', '8.8.8.8 9.9.9.9', '8.8.8.8:80') as $value) {
	$out['stated'][$value] = api_storefront_stated_address($value);
}

fresh();
$out['address_without'] = api_storefront_shopper_address();
S::$header = '8.8.8.8';
$out['address_with'] = api_storefront_shopper_address();

fresh();
api_storefront_sign_in_failed('ann');
$out['scopes_after_failure'] = array_map(function ($key) { return strtok($key, ' '); }, array_keys(S::$hits));
sort($out['scopes_after_failure']);

for ($i = 0; $i < 9; $i++) {
	api_storefront_sign_in_failed('ann');
}

answer(function () { api_storefront_sign_in_failed('ann'); });
$out['account_locked'] = answer(function () { api_storefront_sign_in_guard('ann'); });
S::$app = 8;
$out['account_locked_other_app'] = answer(function () { api_storefront_sign_in_guard('ann'); });
$out['account_lock_is_the_websites'] = (array_keys(S::$holds) === array('locku w:ann'));

fresh();

for ($i = 0; $i < 50; $i++) {
	api_storefront_sign_in_failed('person' . $i);
}

$guard = function () { api_storefront_sign_in_guard('bob'); };
$out['address_used_up'] = answer($guard);
S::$header = '8.8.8.8';
$out['address_stated'] = answer($guard);
S::$header = '';
S::$app = 8;
$out['address_other_app'] = answer($guard);
S::$app = 7;
S::$on = false;
$out['throttle_off'] = answer($guard);

fresh();
$out['sign_ups'] = array();

for ($i = 0; $i < 6; $i++) {
	$out['sign_ups'][] = answer(function () { api_storefront_sign_up_guard(); });
	api_storefront_sign_up_counted();
}

S::$header = '8.8.8.8';
$out['sign_up_stated'] = answer(function () { api_storefront_sign_up_guard(); });

echo json_encode($out);
