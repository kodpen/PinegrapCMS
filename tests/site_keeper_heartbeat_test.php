<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's heartbeat
 * (includes/fn/site_keeper_heartbeat.php): what leaves the site and when, that
 * the report addresses go only where a person asked for it, and that the
 * service is told to forget them. A stand-in plays the service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_heartbeat.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_site_keeper_heartbeat_says_no_more_than_it_may()
{
	$state = function ($on, $told) {
		return array('on' => $on, 'told' => $told, 'last' => 0);
	};
	$to = array('a@shop.example', 'b@shop.example');

	pg_assert_same(null, pg_keeper_beat_part($state(true, false), false, 4, $to), 'no keeper, nothing said');
	pg_assert_same(array('active' => true, 'runs' => 4), pg_keeper_beat_part($state(false, false), true, 4, $to), 'off: the count alone');
	pg_assert_same(array('active' => true, 'runs' => 4, 'notify' => $to), pg_keeper_beat_part($state(true, false), true, 4, $to));
	pg_assert_same(array('active' => true, 'runs' => 4), pg_keeper_beat_part($state(true, false), true, 4, array()));

	foreach (array('turned off' => array(false, true, $to), 'no address left' => array(true, true, array()), 'paused or removed' => array(true, false, $to)) as $why => $case) {
		pg_assert_same(array(), pg_keeper_beat_part($state($case[0], true), $case[1], 0, $case[2])['notify'], $why . ': the service forgets them');
	}

	// A site without a keeper sends the licence check it always sent.
	pg_assert_same(pg_license_v1_options('K', '2026.11.0', 'stable'), pg_license_v1_options('K', '2026.11.0', 'stable', null));
	pg_assert_same(array('version' => '2026.11.0', 'channel' => 'stable', 'keeper' => array('active' => true, 'runs' => 0)), json_decode(pg_license_v1_options('K', '2026.11.0', 'stable', array('active' => true, 'runs' => 0))['body'], true));

	$text = pg_keeper_beat_text($to);
	pg_assert_true((strpos($text, 'a@shop.example, b@shop.example') !== false) && (strpos($text, 'Kodpen') !== false) && (strpos($text, '6') !== false), 'which addresses, to whom, when');
}

function test_site_keeper_heartbeat_beats_and_is_forgotten()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
define('WORKSPACE_ENABLED', true); define('SUBSCRIPTION_KEY', 'ABCD');
$pdo = pg_test_sqlite(); $config = array(); $sent = array(); $status = 200; $now = 1000000; $to = array('a@shop'); $_SESSION = array();
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER, living INTEGER, state TEXT, allowed_at INTEGER)"); $pdo->exec("INSERT INTO ws_site_keepers VALUES (1, 1, 'set_up', 5)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER, owner_id INTEGER)"); $pdo->exec("INSERT INTO ws_flows VALUES (8, 2147483646), (9, 5)");
$pdo->exec("CREATE TABLE ws_flow_runs (flow_id INTEGER, started_at INTEGER)"); $pdo->exec("INSERT INTO ws_flow_runs VALUES (8, 999000), (8, 999500), (9, 999600), (8, 5)");
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has() { return true; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function ws_site_keeper_may($viewer) { return $viewer['role'] === 0; }
function ws_site_keeper() { return array('id' => 1); }
function ws_keeper_report_to($keeper) { return $GLOBALS['to']; }
function pg_license_key_normalize($key) { return $key; }
function pg_license_key_valid($key) { return $key !== ''; }
function pg_vendor_api_url($path) { return $path; }
function pg_vendor_api_version() { return '1'; }
function pg_update_channel() { return 'stable'; }
function pg_license_v1_options($key, $version, $channel, $keeper = null) { return $keeper; }
// The service: it takes the field, or knows nothing of it and answers as ever.
function pg_vendor_api_request($method, $url, $part) { $GLOBALS['sent'][] = $part; return array('status' => $GLOBALS['status']); }
eval(preg_replace('/require_once\(PG_FUNCTIONS_DIR \. .\/includes\/workspace\/\w+\.php.\);/', '', str_replace('<?php', '', (string) file_get_contents($pg_dir . '/includes/fn/site_keeper_heartbeat.php'))));
$beat = function ($later) { $GLOBALS['sent'] = array(); $GLOBALS['now'] += $later; pg_keeper_beat($GLOBALS['now']); return $GLOBALS['sent']; };
$on = function ($on, $role = 0) { return pg_keeper_beat_save(array('role' => $role), $on)['ok']; };
$out['off'] = array($beat(0), $beat(7199), $beat(1));
$out['a manager'] = $on(true, 1); $_SESSION['software']['settings']['license'] = array('status' => 'success');
$out['on'] = array($on(true), isset($_SESSION['software']['settings']['license']), $beat(7200));
$status = 0; $out['no answer'] = array($beat(7200), $beat(1799), count($beat(1))); $status = 200; $beat(1800);
$on(false); $out['off again'] = array($beat(7200), $beat(7200));
$on(true); $beat(7200); $pdo->exec("UPDATE ws_site_keepers SET living = NULL, state = 'ended'");
$out['removed, at the licence check'] = pg_keeper_beat_now($now); $status = 0; pg_keeper_beat_done(pg_keeper_beat_now($now), false, $now);
$out['said again until it is taken'] = pg_keeper_beat_now($now); pg_keeper_beat_done(pg_keeper_beat_now($now), true, $now); $out['then nothing'] = pg_keeper_beat_now($now);
echo json_encode($out);
PHP
	);

	pg_assert_false(isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 900));
	$forget = array('active' => false, 'runs' => 0, 'notify' => array());
	pg_assert_same(array(
		'off' => array(array(array('active' => true, 'runs' => 2)), array(), array(array('active' => true, 'runs' => 0))),
		'a manager' => false,
		'on' => array(true, false, array(array('active' => true, 'runs' => 0, 'notify' => array('a@shop')))),
		'no answer' => array(array(array('active' => true, 'runs' => 0, 'notify' => array('a@shop'))), array(), 1),
		'off again' => array(array(array('active' => true, 'runs' => 0, 'notify' => array())), array(array('active' => true, 'runs' => 0))),
		'removed, at the licence check' => $forget, 'said again until it is taken' => $forget, 'then nothing' => null,
	), $out);
}
