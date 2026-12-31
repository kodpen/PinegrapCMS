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
	pg_assert_contains(h(lang('This service receives what the run knows: the records it read and what it read from outside. Ticked: this duty publishes no page, no article and no comment by itself, each waits for a person\'s approval; everything else it may do goes on. Not ticked: this duty does not use the service.')), $html);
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

/**
 * What stands between a publication and the site (ws_keeper_held_more()), the
 * rest of the guard answering "go on" unless $world says otherwise.
 */
function site_keeper_services_test_held($change, $duty, $world = array(), $last = false, $config = array())
{
	if (!function_exists('PgKeeperServicesHeld\ws_keeper_held_more')) {
		eval('namespace PgKeeperServicesHeld; class S { public static $w; } ' . pg_test_function_source('ws_keeper_held_more') . '
			function ws_keeper_did_before() { return false; }
			function ws_keeper_event_held() { return ""; }
			function ws_keeper_restore_waits() { return false; }
			function ws_keeper_own_held() { return S::$w["own"]; }
			function ws_keeper_before_held() { return S::$w["before"]; }
			function ws_keeper_publish_held() { return S::$w["publish"]; }
			function ws_change_types() { return array(); }
			function ws_keeper_held_why() { return S::$w["held"]; }');
	}

	\PgKeeperServicesHeld\S::$w = $world + array('own' => '', 'before' => '', 'publish' => '', 'held' => '');

	return \PgKeeperServicesHeld\ws_keeper_held_more(array('id' => 7, 'node_id' => 'n', 'config' => json_encode((object) $config)), $change, $duty, 1000, $last);
}

function site_keeper_services_test_change($type, $action, $values)
{
	$fields = array();

	foreach ($values as $name => $value) {
		$fields[] = array('name' => $name, 'from' => '', 'to' => $value);
	}

	return array('id' => 9, 'record_type' => $type, 'action' => $action, 'record_id' => 5, 'fields' => json_encode($fields));
}

// A duty with a ticked service puts nothing on the site by itself: its
// publication waits as a card.
function test_site_keeper_services_what_such_a_duty_publishes_waits()
{
	$ticked = ws_keeper_duty(site_keeper_services_test_duty(array('services' => array(3))));
	$wished = ws_keeper_duty(site_keeper_services_test_duty());
	$none = ws_keeper_duty(site_keeper_services_test_duty(array('mcp' => array())));

	foreach (array(
		'a page'               => site_keeper_services_test_change('page_publish', 'update', array('published' => true)),
		'a draft of a post'    => site_keeper_services_test_change('form', 'update', array('complete' => 1)),
		'a post made complete' => site_keeper_services_test_change('record_new', 'create', array('title' => 'New', 'complete' => true)),
		'an answer to a comment' => site_keeper_services_test_change('comment', 'update', array('reply' => 'Thank you.')),
		'a comment let through'  => site_keeper_services_test_change('comment', 'update', array('published' => true)),
	) as $what => $change) {
		foreach (array(false, true) as $last) {
			pg_assert_same('service', site_keeper_services_test_held($change, $ticked, array(), $last), $what . ', a clean check');
			pg_assert_same('service', site_keeper_services_test_held($change, array('outside_texts' => true, 'after_web' => true) + $ticked, array(), $last), $what . ', whatever else the duty may');
			pg_assert_same('', site_keeper_services_test_held($change, $wished, array(), $last), $what . ', a service without its tick');
			pg_assert_same('', site_keeper_services_test_held($change, $none, array(), $last), $what . ', a duty with no service');
		}

		foreach (array('day' => array('publish' => 'day'), 'quiet' => array('held' => 'quiet'), 'second' => array('held' => 'second'), 'second_waits' => array('held' => 'second_waits')) as $why => $world) {
			pg_assert_same('service', site_keeper_services_test_held($change, $ticked, $world), $what . ': no hour and no check lets it out, ' . $why);
			// The day's number counts pages and articles alone.
			$before = (($change['record_type'] === 'comment') && ($why === 'day')) ? '' : $why;
			pg_assert_same($before, site_keeper_services_test_held($change, $none, $world), $what . ' as before, ' . $why);
		}

		pg_assert_same('links', site_keeper_services_test_held($change, $ticked, array('before' => 'links')), 'a fault of the article is said first');
	}

	pg_assert_same('', site_keeper_services_test_held(site_keeper_services_test_change('record_new', 'create', array('title' => 'New')), $ticked), 'a draft is written as before');
	pg_assert_same('', site_keeper_services_test_held(site_keeper_services_test_change('comment', 'update', array('published' => false)), $ticked), 'a comment hidden as before');
	pg_assert_same('', site_keeper_services_test_held(site_keeper_services_test_change('comment', 'delete', array()), $ticked), 'a comment deleted as before');
	pg_assert_same('', site_keeper_services_test_held(site_keeper_services_test_change('page_text', 'update', array('words' => 'New')), $ticked), 'a text that is on the site already');
	pg_assert_true(ws_keeper_why_said('service') !== '', 'the card says why');
}

// Every road that publishes without a person asks the same guard, which reads
// the permission anew: a tick given or taken meanwhile counts.
function test_site_keeper_services_the_tick_counts_as_it_is_now()
{
	$why = pg_test_function_source('ws_keeper_apply_why');
	pg_assert_contains('$duty = ws_keeper_duty_of($keeper, $job);', $why);
	pg_assert_same(2, substr_count($why, 'ws_keeper_held_more($kept, $change, $duty, $now, $last)'), 'a new record and one that is there');

	foreach (array('ws_keeper_apply', 'ws_keeper_write_refused', 'ws_keeper_second_ask_of', 'ws_keeper_rows_kept') as $road) {
		pg_assert_contains('ws_keeper_apply_why($job, $change, time()', pg_test_function_source($road), $road);
	}

	pg_assert_contains('ws_keeper_write_refused($change)', pg_test_function_source('ws_change_apply'), 'the last look, on every road');
}

// A run that had a service keeps to that until it ends, whatever becomes of
// the tick; the next one goes by the tick.
function test_site_keeper_services_a_run_that_had_one_waits()
{
	$none = array('outside_texts' => true, 'after_web' => true, 'services' => array()) + ws_keeper_duty(site_keeper_services_test_duty());

	foreach (array(
		'a page'               => site_keeper_services_test_change('page_publish', 'update', array('published' => true)),
		'a draft of a post'    => site_keeper_services_test_change('form', 'update', array('complete' => 1)),
		'a post made complete' => site_keeper_services_test_change('record_new', 'create', array('title' => 'New', 'complete' => true)),
		'an answer to a comment' => site_keeper_services_test_change('comment', 'update', array('reply' => 'Thank you.')),
		'a comment let through'  => site_keeper_services_test_change('comment', 'update', array('published' => true)),
	) as $what => $change) {
		foreach (array(false, true) as $last) {
			pg_assert_same('service', site_keeper_services_test_held($change, $none, array(), $last, array('mcp' => array(3))), $what . ', given as the run began');
			pg_assert_same('service', site_keeper_services_test_held($change, $none, array(), $last, array('mcp' => array(), 'service_asked' => 1)), $what . ', asked since');
			pg_assert_same('', site_keeper_services_test_held($change, $none, array(), $last, array('mcp' => array())), $what . ', a run without one');
		}
	}

	pg_assert_true(ws_keeper_services_had(array('config' => '')), 'a run that cannot be read');

	$asks = pg_test_function_source('ws_assist_outside_mcp_run');
	pg_assert_true(strpos($asks, 'ws_keeper_services_asks($job)') < strpos($asks, 'ws_mcp_connection('), 'noted before the service is asked');
	pg_assert_contains("array_intersect_key(\$tried, array('service_asked' => true))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php'), 'the try after it');
}

function test_site_keeper_services_the_run_knows_that_it_waits()
{
	$duty = array('services' => array(2, 3), 'publish' => true) + ws_keeper_duty(site_keeper_services_test_duty());
	pg_assert_contains('waits for a person', ws_keeper_services_brief(array('id' => 0), $duty));
	pg_assert_same('', ws_keeper_services_brief(array('id' => 0), array('publish' => false) + $duty), 'a duty that publishes nothing');
	pg_assert_contains('waits for a person', ws_keeper_services_brief(array('id' => 0), array('publish' => false, 'areas' => array('comments' => 'apply')) + $duty), 'a duty that answers comments');
}
