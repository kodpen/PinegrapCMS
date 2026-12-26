<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what becomes of a flow's web address after a take-over
 * (includes/workspace/flow_web_known.php with flow_web_start.php), and who
 * reads a run (flow_runs.php), over a config_text kept in an array, in a
 * process of its own. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');
require_once(__DIR__ . '/source_reader.php');

/**
 * @param string $steps PHP that fills $out. $store holds the rows of
 *                      config_text, $log the Site Log lines; $flow is a flow
 *                      with an address, $web and $hand two graphs.
 * @return array|null $out
 */
function pg_test_flow_web_known_run($steps)
{
	$functions = '';

	foreach (array('ws_flow_run_access', 'ws_flow_run_access_from', 'ws_flow_run_before_owner', 'ws_flow_run_cancel_allowed', 'ws_flow_refusal', 'ws_flow_trigger_node') as $function) {
		$functions .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run('eval(' . var_export('namespace flow_web_known_test;' . "\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ENCRYPTION_KEY', 'test');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'x.test');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
$GLOBALS['store'] = array();
$GLOBALS['read'] = array();
$GLOBALS['log'] = array();
$GLOBALS['fails'] = '';
$store = &$GLOBALS['store'];
$log = &$GLOBALS['log'];
function pg_schema_has() { return true; }
function &pg_config_texts_kept() { return $GLOBALS['read']; }
function pg_config_text($name) { if (!isset($GLOBALS['read'][$name])) { $GLOBALS['read'][$name] = (string) ($GLOBALS['store'][$name] ?? ''); } return $GLOBALS['read'][$name]; }
function pg_config_text_save($name, $value) { if ($name === $GLOBALS['fails']) { return false; } if ($value === '') { unset($GLOBALS['store'][$name]); } else { $GLOBALS['store'][$name] = $value; } return true; }
function pg_config_text_claim($name, $expected, $value) { if ((string) ($GLOBALS['store'][$name] ?? '') !== $expected) { return false; } $GLOBALS['store'][$name] = $value; return true; }
function encrypt_string_with_iv($text) { return array(strrev($text), 'iv'); }
function decode_ssl_keys($cipher, $iv) { return strrev($cipher); }
function lang($text) { if (is_array($text)) { return str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']); } return $text; }
function log_activity($text, $name) { $GLOBALS['log'][] = $text; }
function ws_flow_kinds() { return array('web' => array('type' => 'start', 'group' => 'start', 'start' => true, 'trigger' => true), 'manual' => array('type' => 'start', 'group' => 'start', 'start' => true, 'trigger' => true)); }
// Who reaches the flow and reads the run's channel, as the viewer says it.
function ws_flow_access($viewer, $flow) { return $viewer['access']; }
function ws_flow_run_channel_readable($viewer, $run) { return $viewer['reads']; }
function ws_flow_run_own_reach($viewer, $flow, $run) { return false; }
PHP
	. "\n" . $functions . <<<'PHP'

foreach (array('flow_web_start', 'flow_web_known') as $file) {
	$source = (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php');
	eval('namespace flow_web_known_test; ' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_known.php');", '', substr($source, 5)));
}
$flow = array('id' => 7, 'name' => 'Orders', 'owner_id' => 2);
$web = array('nodes' => array(array('id' => 'n1', 'kind' => 'web', 'config' => array())));
$hand = array('nodes' => array(array('id' => 'n1', 'kind' => 'manual', 'config' => array())));
$out = array();
PHP
	. "\n" . $steps . "\necho json_encode(\$out);", true) . ');');
}
