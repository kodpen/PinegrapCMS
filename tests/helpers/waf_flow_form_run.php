<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the firewall's scan (waf_scan_request()) over forms sent to a flow's
 * web address, the flow and its sealed key answered by stand-ins instead of
 * the database, and prints each one's score and targets as JSON after
 * @@RESULT@@. The function that checks the key is loaded by waf.php itself,
 * as on a site.
 *
 * Not a test file: tests/waf_flow_form_test.php runs it as a process of its
 * own, one per script name, because waf_script_name() is read once a request.
 *
 * Usage: php waf_flow_form_run.php <script name>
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ENCRYPTION_KEY', 'made-up');

$key = str_repeat('a1', 32);
$live = array('id' => 7, 'status' => 'live', 'version_id' => 3);
$world = array();

// What a site would have stored: one flow, its version's graph, its key.
function pg_flows_enabled() { return $GLOBALS['world']['enabled']; }
function ws_flows_ready() { return true; }
function pg_schema_has($table) { return true; }
function ws_flow($id) { return ((int) $id === 7) ? $GLOBALS['world']['flow'] : null; }
function ws_flow_version($id) { return array('id' => (int) $id); }
function ws_flow_graph_of($version) { return array('nodes' => array()); }
function ws_flow_trigger_node($graph) { return array('id' => 'a', 'kind' => $GLOBALS['world']['kind']); }
function pg_config_text($name) { return ($name === 'ws_flow_web_7') ? $GLOBALS['world']['kept'] : ''; }
function decode_ssl_keys($cipher, $iv) { return $cipher; }

$_SERVER['SCRIPT_NAME'] = '/pinegrap/' . $argv[1];
$_SERVER['REQUEST_URI'] = '/pinegrap/' . $argv[1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_USER_AGENT'] = 'FormService/1.0';
$_SERVER['CONTENT_LENGTH'] = '200';

require_once(PG_FUNCTIONS_DIR . '/waf.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_start.php');

$form = array('name' => 'Jane', 'text' => 'The page shows <script>alert(1)</script>; rm -rf / why?');
$address = array('flow' => '7', 'key' => $key);
$standing = array('enabled' => true, 'flow' => $live, 'kind' => 'web', 'kept' => $key . ':iv');

// name => form, query, more $_SERVER, what differs on the site
$cases = array(
	'key'                => array($form, $address, array(), array()),
	'key in the header'  => array($form, array('flow' => '7'), array('HTTP_X_FLOW_KEY' => $key), array()),
	'no key'             => array($form, array('flow' => '7'), array(), array()),
	'empty key'          => array($form, array('key' => '') + $address, array(), array()),
	'wrong key'          => array($form, array('key' => str_repeat('b2', 32)) + $address, array(), array()),
	'short key'          => array($form, array('key' => 'a1') + $address, array(), array()),
	'key as a list'      => array($form, array('key' => array($key)) + $address, array(), array()),
	'another flow'       => array($form, array('flow' => '8') + $address, array(), array()),
	'flow as a list'     => array($form, array('flow' => array('7')) + $address, array(), array()),
	'no key kept'        => array($form, $address, array(), array('kept' => '')),
	'paused'             => array($form, $address, array(), array('flow' => array('status' => 'paused') + $live)),
	'binned'             => array($form, $address, array(), array('flow' => array('status' => 'binned') + $live)),
	'never published'    => array($form, $address, array(), array('flow' => array('version_id' => 0) + $live)),
	'another start'      => array($form, $address, array(), array('kind' => 'schedule')),
	'flows off'          => array($form, $address, array(), array('enabled' => false)),
	'too large'          => array($form, $address, array('CONTENT_LENGTH' => '65537'), array()),
	'no length'          => array($form, $address, array('CONTENT_LENGTH' => ''), array()),
	'a list'             => array(array('text' => array($form['text'])) + $form, $address, array(), array()),
	'key, query'         => array($form, $address + array('x' => '<script>'), array(), array()),
	'key, cookie'        => array($form, $address, array(), array('cookie' => '<script>')),
	'key, referrer'      => array($form, $address, array('HTTP_REFERER' => 'https://x.example/<script>'), array()),
);
$results = array();
$server = $_SERVER;

foreach ($cases as $name => $case) {
	list($_POST, $_GET, $more, $differs) = $case;
	$_SERVER = $more + $server;
	$_COOKIE = isset($differs['cookie']) ? array('c' => $differs['cookie']) : array();
	$world = $differs + $standing;

	$scan = waf_scan_request();
	$results[$name] = array($scan['score'], array_values(array_unique(array_column($scan['hits'], 'target'))));
}

echo '@@RESULT@@' . json_encode($results);
