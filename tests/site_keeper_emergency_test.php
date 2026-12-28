<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's emergency step (includes/workspace/
 * site_keeper_emergency.php): only a person turns it on, it acts for one
 * alert, once, and rests after somebody took it back; and the one exception
 * to "only a person applies this change" passes nobody else.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _site_keeper_emergency_plan($more = array())
{
	return ws_keeper_plan($more + array('v' => 1, 'assistant' => 'ai', 'report_to' => array('o@example.com'), 'report_channel' => 5, 'tokens_day' => 0,
		'duties' => array(array('key' => 'a', 'text' => 'Look', 'name' => 'Look', 'can' => true, 'areas' => array('products' => 'read'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00')), 'report' => 'at_once'))));
}

function _site_keeper_emergency_keeper($allowed)
{
	return array('id' => 3, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'allowed_by' => 1, 'allowed_at' => 100, 'report' => array(),
		'permission' => array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1, 'allowed' => $allowed, 'proposed' => null, 'given' => array(), 'history' => array()));
}

// One alert, and none that a visitor or a quiet day can bring about.
function test_site_keeper_emergency_one_step()
{
	pg_assert_same(array('integrity'), array_keys(ws_keeper_emergency_steps()));
	pg_assert_true(isset(pg_ops_alert_codes()['integrity']));
	pg_assert_same(false, array_key_exists('emergency', _site_keeper_emergency_plan()), 'off, a plan holds no entry of it');
	pg_assert_same(array('integrity'), _site_keeper_emergency_plan(array('emergency' => array('integrity', 'web_down', 7)))['emergency']);
}

// No plan of an assistant brings it; the person's switch does, where the
// plan says where to report, and it stands through later plans.
function test_site_keeper_emergency_only_a_person_turns_it_on()
{
	$holder = array('areas' => array('products' => 'read'));
	$allow = function ($keeper, $plan, $off, $on) use ($holder) {
		$keeper['permission'] = array('v' => WS_KEEPER_PERMISSION_VERSION) + ws_keeper_permission_propose($keeper, $plan, 1, 1000);

		return ws_keeper_permission_allow($keeper, $keeper['permission']['proposed']['mark'], $off, $holder, 1, 1001, $on);
	};

	$asked = $allow(_site_keeper_emergency_keeper(null), _site_keeper_emergency_plan(array('emergency' => array('integrity'))), array(), array('a'));
	pg_assert_same(array(), ws_keeper_emergency_of($asked['allowed']), 'the plan asks in vain');

	$on = $allow(_site_keeper_emergency_keeper(null), _site_keeper_emergency_plan(), array(), array('emergency:integrity'));
	pg_assert_same(array('integrity'), ws_keeper_emergency_of($on['allowed']));
	pg_assert_same(1, $on['given']['|emergency|integrity'], 'who allowed it is kept');
	pg_assert_true(in_array('emergency', array_column($on['history'][0]['lines'], 'code'), true), 'and the history says it');

	foreach (array(array('report_to' => array()), array('report_channel' => 0)) as $lacks) {
		$none = $allow(_site_keeper_emergency_keeper(null), _site_keeper_emergency_plan($lacks), array(), array('emergency:integrity'));
		pg_assert_same(array(), ws_keeper_emergency_of($none['allowed']), 'nowhere to report: not turned on');
	}

	$keeper = _site_keeper_emergency_keeper($on['allowed']);
	pg_assert_same(array('integrity'), ws_keeper_emergency_of($allow($keeper, _site_keeper_emergency_plan(), array(), array())['allowed']), 'a later plan leaves it');
	$off = $allow($keeper, _site_keeper_emergency_plan(), array('emergency' => array('integrity')), array());
	pg_assert_same(array(), ws_keeper_emergency_of($off['allowed']), 'switched off at the step');
	pg_assert_true(in_array(array('went', 'emergency'), array_map(function ($line) {
		return array($line['side'], $line['code']);
	}, $off['history'][0]['lines']), true));

	$less = ws_keeper_permission_narrow($keeper, array('emergency' => array('integrity')), 1, 1002);
	pg_assert_same(array(), ws_keeper_emergency_of($less['allowed']), 'taken away on the screen');
	pg_assert_same(null, ws_keeper_permission_narrow($keeper, array('emergency' => array('other')), 1, 1002));
	pg_assert_contains(ws_keeper_emergency_steps()['integrity']['label'], ws_keeper_difference_text(array(), array('code' => 'emergency', 'about' => 'integrity', 'to' => '')));
}

function test_site_keeper_emergency_rests_after_a_person()
{
	$last = array('id' => 9, 'status' => 'applied', 'mark' => 'm');

	pg_assert_same('', ws_keeper_emergency_rests(null, 0, false, ''), 'it never closed anything');
	pg_assert_same('', ws_keeper_emergency_rests($last, 0, true, 'm'), 'closed by it still');
	pg_assert_same('undone', ws_keeper_emergency_rests(array('status' => 'undone') + $last, 0, false, ''));
	pg_assert_same('changed', ws_keeper_emergency_rests($last, 0, false, ''), 'opened by hand');
	pg_assert_same('changed', ws_keeper_emergency_rests($last, 0, true, 'other'), 'closed anew by somebody');
	pg_assert_same('changed', ws_keeper_emergency_rests(array('mark' => '') + $last, 0, true, ''), 'a closing that kept nothing proves nothing');
	pg_assert_same('', ws_keeper_emergency_rests(array('status' => 'undone') + $last, 9, false, ''), 'turned on again after it');
	pg_assert_same('undone', ws_keeper_emergency_rests(array('status' => 'undone') + $last, 8, false, ''));
}

function test_site_keeper_emergency_what_holds_it()
{
	$ready = array('acts' => true, 'allowed' => true, 'report' => true, 'closed' => false, 'rests' => '', 'waits' => 0);

	pg_assert_same('', ws_keeper_emergency_held($ready));

	foreach (array('stopped' => array('acts' => false), 'off' => array('allowed' => false), 'report' => array('report' => false), 'closed' => array('closed' => true), 'rests' => array('rests' => 'undone')) as $why => $facts) {
		pg_assert_same($why, ws_keeper_emergency_held($facts + $ready), $why);
	}

	pg_assert_same('', ws_keeper_emergency_said($ready, true));
	pg_assert_true(ws_keeper_emergency_said($ready, false) !== '', 'with the alerts off nothing starts it, and the screen says so');
	pg_assert_true(ws_keeper_emergency_said(array('report' => false) + $ready, true) !== '');
	pg_assert_true(ws_keeper_emergency_said(array('rests' => 'undone') + $ready, true) !== ws_keeper_emergency_said(array('rests' => 'changed') + $ready, true), 'it says why it rests');
}

// "Only a person applies this change" has one exception: this kind, the
// keeper's own card, and only while the step applies that very one.
function test_site_keeper_emergency_nobody_else_passes()
{
	$mine = array('id' => 12, 'record_type' => 'maintenance_page', 'requested_by' => PG_SITE_KEEPER_ID, 'assist_job_id' => 0);

	pg_assert_same(false, ws_mp_emergency_writes($mine, 'assist'), 'no step at work');
	ws_mp_emergency_at_work(12);
	pg_assert_same(true, ws_mp_emergency_writes($mine, 'assist'));

	foreach (array(
		'an application'        => array($mine, 'app'),
		'a person'              => array($mine, ''),
		'another card'          => array(array('id' => 13) + $mine, 'assist'),
		'a job of the keeper'   => array(array('assist_job_id' => 4) + $mine, 'assist'),
		'somebody\'s assistant' => array(array('requested_by' => 7) + $mine, 'assist'),
		'another kind'          => array(array('record_type' => 'setting') + $mine, 'assist'),
	) as $who => $case) {
		pg_assert_same(false, ws_mp_emergency_writes($case[0], $case[1]), $who);
	}

	ws_mp_emergency_at_work(0);
	pg_assert_same(false, ws_mp_emergency_writes(array('id' => 0) + $mine, 'assist'));

	$sets = array();
	$asks = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr((string) $file, -4) !== '.php') {
			continue;
		}

		foreach (preg_split('/^(?=function )/m', (string) file_get_contents((string) $file)) as $part) {
			$name = preg_match('/^function (\w+)/', $part, $match) ? $match[1] : '';

			if (preg_match('/ws_mp_emergency_at_work\([^)=]+\)/', $part) && ($name !== 'ws_mp_emergency_at_work')) {
				$sets[] = $name;
			}

			if ((strpos($part, 'ws_mp_emergency_writes(') !== false) && (strpos($name, 'ws_mp_') !== 0) && ($name !== '')) {
				$asks[] = $name;
			}
		}
	}

	pg_assert_same(array('ws_keeper_emergency'), $sets, 'one caller says it is at work');
	pg_assert_same(array('ws_change_apply'), $asks, 'one place lets it through');
}

// It closes and never opens: nothing of it writes the mode or a permission.
function test_site_keeper_emergency_only_closes()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

	foreach (array('pg_maintenance_write(', 'ws_mp_undo(', 'ws_agent_change_undo(', 'ws_keeper_permission_write(', "'on' => false") as $never) {
		pg_assert_same(false, strpos($code, $never), $never);
	}

	// The general job has loaded none of the change kinds when it asks.
	pg_assert_contains("/includes/workspace/change_maintenance.php'", pg_test_function_source('ws_keeper_emergency_facts'));

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_same(2, substr_count($apply, '!$emergency &&'), 'the two refusals of this kind, and no other');
}
