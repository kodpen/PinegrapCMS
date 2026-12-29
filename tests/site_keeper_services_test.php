<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The connected services of a Site keeper's duty
 * (includes/workspace/site_keeper_services.php): a person ticks each one, and
 * without its tick the duty does not use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_services_test_duty($more = array())
{
	return $more + array('key' => 'a', 'name' => 'Weather', 'text' => 'Write', 'can' => true, 'areas' => array('files' => 'read'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '09:00')),
		'mcp' => array(array('id' => 2, 'name' => 'Sky <b>', 'tools' => array('today' => 'aaa')), array('id' => 3, 'name' => 'Sea', 'tools' => array('tide' => 'bbb'))));
}

function site_keeper_services_test_plan($more = array())
{
	return ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(site_keeper_services_test_duty($more))));
}

function site_keeper_services_test_holder($servers)
{
	return array('areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3' => array(), 'reads' => array(), 'events' => array(),
		'scope' => array('forms' => null, 'folder' => null, 'languages' => null), 'publish' => true, 'web' => true, 'search' => true, 'mcp' => $servers);
}

// The permission after a plan is asked about and allowed with these ticks.
function site_keeper_services_test_allow($permission, $plan, $on, $servers = array(2, 3), $off = array())
{
	$keeper = array('id' => 1, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'report' => array(),
		'permission' => $permission ? array('v' => WS_KEEPER_PERMISSION_VERSION) + $permission : array());
	$asked = ws_keeper_permission_propose($keeper, $plan, 1, 1000);
	$keeper['permission'] = array('v' => WS_KEEPER_PERMISSION_VERSION) + $asked;

	return array($asked['proposed']['plan']['duties'][0]['services'],
		ws_keeper_permission_allow($keeper, $asked['proposed']['mark'], array('duties' => array('a' => array('services' => $off))), site_keeper_services_test_holder($servers), 1, 1001, array('services' => array('a' => $on))));
}

// Neither the assistant's plan nor a permission of before gives a tick.
function test_site_keeper_services_only_a_person_ticks()
{
	pg_assert_same(array(), ws_keeper_duty(site_keeper_services_test_duty())['services'], 'a permission given before had none');

	list($shown, $told) = site_keeper_services_test_allow(null, site_keeper_services_test_plan(array('services' => array(2, 3))), array());
	pg_assert_same(array(), $shown, 'a tick in the plan is not taken');
	$duty = $told['allowed']['duties'][0];
	pg_assert_same(array(array(), array(2, 3)), array($duty['services'], array_column($duty['mcp'], 'id')), 'not ticked, it stays as a wish');
	pg_assert_same(array(), ws_keeper_duty_box($duty)['mcp'], 'and its job has no server');
	pg_assert_same(array('Sky <b>', 'Sea'), ws_keeper_services_wait($duty));

	list(, $told) = site_keeper_services_test_allow(null, site_keeper_services_test_plan(), array('2', '9'));
	$duty = $told['allowed']['duties'][0];
	pg_assert_same(array(2), $duty['services'], 'the one ticked, and none the duty does not name');
	pg_assert_same(array(array(2), array('Sea')), array(ws_keeper_duty_box($duty)['mcp'], ws_keeper_services_wait($duty)));
}

function test_site_keeper_services_a_tick_covers_what_was_shown()
{
	list(, $told) = site_keeper_services_test_allow(null, site_keeper_services_test_plan(), array('2'));
	$was = $told['allowed']['duties'][0];

	pg_assert_same(array(2), site_keeper_services_test_allow($told, site_keeper_services_test_plan(), array())[0], 'the same words and tools');
	pg_assert_same(array(), site_keeper_services_test_allow($told, site_keeper_services_test_plan(array('text' => 'Write more')), array())[0], 'other words');

	foreach (array('a new tool' => array('today' => 'aaa', 'send' => 'ccc'), 'a changed tool' => array('today' => 'zzz')) as $why => $tools) {
		pg_assert_same(array(), ws_keeper_services_stay($was, ws_keeper_duty(site_keeper_services_test_duty(array('mcp' => array(array('id' => 2, 'name' => 'Sky', 'tools' => $tools)))))), $why);
	}

	pg_assert_same(array(), site_keeper_services_test_allow($told, site_keeper_services_test_plan(), array(), array(2, 3), array('2'))[1]['allowed']['duties'][0]['services'], 'taken away again');
}

function test_site_keeper_services_who_connects_none_ticks_none()
{
	list(, $told) = site_keeper_services_test_allow(null, site_keeper_services_test_plan(), array('2'));
	list(, $later) = site_keeper_services_test_allow($told, site_keeper_services_test_plan(), array('2', '3'), array(9));
	pg_assert_same(array(2), $later['allowed']['duties'][0]['services'], 'the tick that stood stays, theirs is not taken');
}

function test_site_keeper_services_are_asked_and_kept_in_the_history()
{
	$old = site_keeper_services_test_plan();
	$new = site_keeper_services_test_plan(array('services' => array(3)));
	$said = ws_keeper_plan_difference($old, $new);

	pg_assert_same(array(array('service', 'Sea')), array(array($said[0]['code'], $said[0]['about'])));
	pg_assert_same(1, count($said));
	pg_assert_same(lang(array('string' => 'It may send what it knows to: {var:1}', 'vars' => 'Sea')), ws_keeper_difference_text(null, $said[0]));
	pg_assert_same(array(), ws_keeper_plan_difference($new, $old), 'less is not asked');
	pg_assert_true(in_array('service', array_column(ws_keeper_plan_difference(null, $new), 'code'), true), 'said of a new duty too');
}

function test_site_keeper_services_each_has_its_own_switch()
{
	$html = ws_keeper_services_html(ws_keeper_duty(site_keeper_services_test_duty(array('services' => array(3)))));

	pg_assert_same(2, substr_count($html, 'data-service="'));
	pg_assert_same(1, preg_match('/ checked data-service="3"/', $html));
	pg_assert_same(1, substr_count($html, ' checked'), 'the other is off');
	pg_assert_contains('Sky &lt;b&gt;', $html);
	pg_assert_contains(h(lang('This service receives what the run knows, the records it read included. Not ticked: this duty does not use the service.')), $html);
	pg_assert_same('', ws_keeper_services_html(ws_keeper_duty(array('key' => 'a'))));

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js');
	pg_assert_contains("card.querySelectorAll('[data-service]:checked')", $script);
	pg_assert_contains("card.querySelectorAll('[data-service]:not(:checked)')", $script);
}

// A run is told at its start, once in the log, and the name is data.
function test_site_keeper_services_a_run_is_told_at_its_start()
{
	eval('namespace PgKeeperServicesTest; class S { public static $log = array(); }
		' . pg_test_function_source('ws_keeper_services_wait') . pg_test_function_source('ws_keeper_services_brief') . '
		function db_value($sql) { return ""; }
		function ws_assist_log_lines($log) { return S::$log; }
		function ws_assist_log($job, $kind, $values) { S::$log[] = array("kind" => $kind, "values" => $values); }
		function pg_ai_data_block($name, $text) { return "[" . $text . "]"; }');

	$duty = ws_keeper_duty(site_keeper_services_test_duty(array('services' => array(3))));
	$told = \PgKeeperServicesTest\ws_keeper_services_brief(array('id' => 7), $duty);
	\PgKeeperServicesTest\ws_keeper_services_brief(array('id' => 7), $duty);

	pg_assert_contains('[Sky <b>]', $told);
	pg_assert_same(array(array('kind' => 'not_done', 'values' => array('why' => 'service', 'names' => array('Sky <b>')))), \PgKeeperServicesTest\S::$log);
	pg_assert_same('', \PgKeeperServicesTest\ws_keeper_services_brief(array('id' => 7), array('services' => array(2, 3)) + $duty));
	pg_assert_same('', \PgKeeperServicesTest\ws_keeper_services_brief(array('id' => 7), null));
	pg_assert_contains('ws_keeper_services_brief($job, $duty)', pg_test_function_source('ws_keeper_wake_brief'));
}
