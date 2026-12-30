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

// The service keeps 20 addresses, each plain ASCII, and refuses a body over 4 KB.
function test_site_keeper_heartbeat_sends_only_what_the_service_keeps()
{
	$told = pg_keeper_beat_addresses(array('b@shop.example', 'yıldız@shop.example', 'a@例え.jp', 'b@shop.example', 'c@shop.example'), false);
	pg_assert_same(array('sent' => array('b@shop.example', 'c@shop.example'), 'letters' => array('yıldız@shop.example', 'a@例え.jp'), 'more' => array()), $told, 'without intl');

	if (pg_email_idn_ready()) {
		$told = pg_keeper_beat_addresses(array('yıldız@shop.example', 'a@例え.jp', 'a@xn--r8jz45g.jp'));
		pg_assert_same(array('sent' => array('a@xn--r8jz45g.jp'), 'letters' => array('yıldız@shop.example'), 'more' => array()), $told, 'the domain in its ASCII form, once');
	}

	$many = array();
	$long = array();

	for ($i = 10; $i < 35; $i++) {
		$many[] = 'person' . $i . '@shop.example';
		$long[] = str_repeat('/', 62) . $i . '@' . str_repeat(str_repeat('a', 61) . '.', 3) . 'com';
	}

	$told = pg_keeper_beat_addresses($many);
	pg_assert_same(array(array_slice($many, 0, 20), array_slice($many, 20)), array($told['sent'], $told['more']), 'the first 20 in their order');

	$state = array('on' => true, 'told' => false, 'last' => 0);
	$part = pg_keeper_beat_part($state, true, 4, array_merge(array('yıldız@shop.example'), $many));
	pg_assert_same(array_slice($many, 0, 20), $part['notify'], 'what goes out');
	pg_assert_false(isset(pg_keeper_beat_part($state, true, 4, array('yıldız@shop.example'))['notify']), 'none that the service keeps');

	$part = pg_keeper_beat_part($state, true, 1000000, array_slice($long, 0, 20));
	$body = pg_license_v1_options('K', '2026.11.0', 'stable', $part)['body'];
	pg_assert_true((strlen($body) < 3500) && (count($part['notify']) > 5), strlen($body) . ' bytes with ' . count($part['notify']) . ' of 20 long addresses');
	pg_assert_same(array_slice($long, 0, count($part['notify'])), $part['notify'], 'cut at the end');
	$more = pg_keeper_beat_addresses(array_merge($long, array('a@b.example')))['more'];
	pg_assert_same(array_merge(array_slice($long, count($part['notify'])), array('a@b.example')), $more, 'a short one further down does not overtake');
}

function test_site_keeper_heartbeat_sentence_says_what_is_sent()
{
	$many = array();

	for ($i = 10; $i < 32; $i++) {
		$many[] = 'person' . $i . '@shop.example';
	}

	$plain = pg_keeper_beat_text(array('a@shop.example'));
	pg_assert_contains(lang('A mail once sent stays in the service\'s mail log for 30 days, with its address.'), $plain, 'the mail log');
	pg_assert_contains(': a@shop.example.', $plain);
	$letters = function ($to) { return lang(array('string' => 'Left out, as the service takes only addresses in plain Latin letters: {var:1}.', 'vars' => $to)); };
	$more = function ($to) { return lang(array('string' => 'Left out, as the list is longer than the service takes: {var:1}.', 'vars' => $to)); };
	pg_assert_false(strpos($plain, substr($letters('#'), 0, 30)), 'nothing left out, nothing said');
	pg_assert_false(strpos($plain, substr($more('#'), 0, 30)), 'nothing left out, nothing said');

	$text = pg_keeper_beat_text(array_merge(array('yıldız@shop.example'), $many));
	pg_assert_contains(implode(', ', array_slice($many, 0, 20)) . '.', $text, 'those that are sent');
	pg_assert_contains($letters('yıldız@shop.example'), $text);
	pg_assert_contains($more('person30@shop.example, person31@shop.example'), $text);
	pg_assert_contains(lang('none yet'), pg_keeper_beat_text(array('yıldız@shop.example')), 'none is sent');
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
function pg_email_one_spelling($address) { return $address; }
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
$out['a manager'] = $on(true, 1); $_SESSION['software']['settings']['license'] = array('status' => 'success', 'last_check' => 5);
$out['on'] = array($on(true), $_SESSION['software']['settings']['license'], $beat(7200));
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
		'on' => array(true, array('status' => 'success', 'last_check' => 0), array(array('active' => true, 'runs' => 0, 'notify' => array('a@shop')))),
		'no answer' => array(array(array('active' => true, 'runs' => 0, 'notify' => array('a@shop'))), array(), 1),
		'off again' => array(array(array('active' => true, 'runs' => 0, 'notify' => array())), array(array('active' => true, 'runs' => 0))),
		'removed, at the licence check' => $forget, 'said again until it is taken' => $forget, 'then nothing' => null,
	), $out);
}
