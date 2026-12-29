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
require_once(__DIR__ . '/helpers/php_run.php');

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
	$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 2, 'member' => true);
	pg_assert_same(true, ws_mp_keeper_decides($keeper, $mine), 'the step passes the question who decides');
	pg_assert_same(false, ws_mp_keeper_decides($keeper, array('id' => 13) + $mine), 'on its own card alone');
	pg_assert_same(false, ws_mp_keeper_decides(array('id' => 7) + $keeper, $mine), 'and for nobody else');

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
	pg_assert_same(false, ws_mp_keeper_decides($keeper, $mine), 'the keeper decides nothing afterwards');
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
	pg_assert_same(2, substr_count($apply, '!$emergency'), 'the two refusals of this kind, and no other');
}

/**
 * Runs $script with pg_ops_integrity_sure() and pg_ops_alert_emergency()
 * beside facts it sets: $written, $off (the check finds files), $older,
 * $replacing. $step is what the step answers, $calls what it was asked.
 */
function _site_keeper_emergency_wait($script)
{
	return pg_test_php_run(<<<'PHP'
$folder = sys_get_temp_dir() . '/pg_keeper_wait_' . bin2hex(random_bytes(6));
foreach (array('data/temp', 'includes/fn', 'includes/workspace') as $path) { mkdir($folder . '/' . $path, 0777, true); }
foreach (array('fn/site_keeper_number', 'workspace/bootstrap', 'workspace/site_keeper_emergency') as $path) { file_put_contents($folder . '/includes/' . $path . '.php', "<?php\n"); }
define('PG_FUNCTIONS_DIR', $folder);
$written = 0; $off = true; $older = false; $replacing = false; $works = true; $calls = array(); $looks = 0; $kept = array('sent' => array(), 'pass' => 5);
function pg_schema_upgrade_pending() { return false; }
function pg_update_replacing_active() { return $GLOBALS['replacing']; }
function pg_integrity_last_written($now) { return $GLOBALS['written']; }
function pg_integrity_look_again() { $GLOBALS['looks']++; file_put_contents(PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json', json_encode(array('older_list' => $GLOBALS['older']))); }
function pg_ops_integrity_differs() { return $GLOBALS['off']; }
function pg_site_keeper_works() { return $GLOBALS['works']; }
function pg_ops_alert_state($change = null) { return $change ? ($GLOBALS['kept'] = $change($GLOBALS['kept'])) : $GLOBALS['kept']; }
function ws_keeper_emergency($code, $still, $now) { $sure = $still(); $GLOBALS['calls'][] = $sure; return array('why' => ($sure === 'wait') ? 'wait' : ''); }
$code = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/ops_alerts.php'));
preg_match_all('/^define\(\'PG_OPS_EMERGENCY_\w+\', \d+\);$/m', $code, $found); eval(implode("\n", $found[0]));
preg_match_all('/^function (pg_ops_integrity_sure|pg_ops_alert_emergency)\(.*?^\}/ms', $code, $found); eval(implode("\n", $found[0]));
$out = array();
PHP
	. "\n" . $script . "\n" . <<<'PHP'
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) { $path->isDir() ? rmdir((string) $path) : unlink((string) $path); }
rmdir($folder); echo json_encode($out);
PHP
	);
}

// Half a copy matches no build: nothing closes while files are written, nor
// against a list that may be of an older build; a person is asked in the end.
function test_site_keeper_emergency_waits_for_the_files()
{
	$out = _site_keeper_emergency_wait(<<<'PHP'
$written = 9900; $out['copying'] = array(pg_ops_integrity_sure(10000, 10000), $looks);
$out['at rest'] = pg_ops_integrity_sure(10500, 10000);
$older = true; $out['older list'] = pg_ops_integrity_sure(10600, 10000); $out['older list, late'] = pg_ops_integrity_sure(17200, 10000);
$older = false; $written = 17100; $out['copying, late'] = pg_ops_integrity_sure(17200, 10000);
$replacing = true; $written = 0; $out['an update'] = pg_ops_integrity_sure(10600, 10000);
$replacing = false; $off = false; $out['the build is known'] = pg_ops_integrity_sure(10600, 10000);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('copying' => array('wait', 0), 'at rest' => 'so', 'older list' => 'wait', 'older list, late' => 'unsure', 'copying, late' => 'unsure', 'an update' => 'wait', 'the build is known' => ''), $out);
	}
}

// The alert goes out once a day, so the step that waits is kept and tried at
// each pass until it was taken.
function test_site_keeper_emergency_is_tried_again()
{
	$out = _site_keeper_emergency_wait(<<<'PHP'
pg_ops_alert_emergency('integrity', 10000); $out['no alert'] = $calls;
$written = 9900; pg_ops_alert_emergency('integrity', 10000, true); $out['raised'] = $kept;
pg_ops_alert_emergency('integrity', 10400); $out['since'] = $kept['emergency']['integrity'];
pg_ops_alert_emergency('integrity', 10600); pg_ops_alert_emergency('integrity', 11200); $out['asked'] = $calls; $out['left'] = $kept['emergency'];
$works = false; $kept['emergency'] = array('integrity' => 1); pg_ops_alert_emergency('integrity', 12000); $out['keeper gone'] = array(count($calls), $kept['emergency']);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(), $out['no alert']);
		pg_assert_same(array('emergency' => array('integrity' => 10000), 'sent' => array(), 'pass' => 5), $out['raised']);
		pg_assert_same(10000, $out['since']);
		pg_assert_same(array('wait', 'wait', 'so'), $out['asked']);
		pg_assert_same(array(array(), array(3, array())), array($out['left'], $out['keeper gone']));
	}
}

/**
 * Runs $script with the step itself beside stand-ins of what it reads and
 * writes: $facts, $trial, $does (the keeper acts alone); $applied and $mails
 * hold what it did.
 */
function _site_keeper_emergency_taken($script)
{
	return pg_test_php_run(<<<'PHP'
$folder = sys_get_temp_dir() . '/pg_keeper_step_' . bin2hex(random_bytes(6));
foreach (array('fn', 'workspace') as $path) { mkdir($folder . '/includes/' . $path, 0777, true); }
foreach (array('fn/audit', 'workspace/site_keeper_gate', 'workspace/site_keeper_permission', 'workspace/site_keeper_allow') as $path) { file_put_contents($folder . '/includes/' . $path . '.php', "<?php\n"); }
define('PG_FUNCTIONS_DIR', $folder);
$ready = array('acts' => true, 'allowed' => true, 'report' => true, 'closed' => false, 'rests' => '', 'waits' => 0);
$facts = $ready; $trial = 0; $does = true; $applied = array(); $mails = array(); $work = 0; $narrowed = 0; $woken = 0;
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return $text; }
function log_activity($text, $by = '') {}
function pg_ops_alerts_enabled() { return true; }
function ws_site_keeper() { return array('id' => 3); }
function ws_keeper_permission($keeper) { return array('trial_until' => $GLOBALS['trial']); }
function ws_keeper_acts_alone($keeper) { return $GLOBALS['does']; }
function ws_keeper_permission_open($viewer) { return array('keeper' => array('id' => 3), 'error' => ''); }
function ws_keeper_emergency_facts($keeper, $code) { return $GLOBALS['facts']; }
function ws_keeper_emergency_wake() { return (bool) ++$GLOBALS['woken']; }
function ws_site_keeper_viewer() { return array('id' => 9); }
function pg_audit_as_job($on) { return false; }
function pg_audit_job_name($name) { return ''; }
function ws_keeper_emergency_card($viewer, $code, $alone, $now) { $GLOBALS['facts']['waits'] = $alone ? 0 : 41; return 41; }
function ws_mp_emergency_at_work($id) { $GLOBALS['work'] = $id; }
function ws_change_apply($viewer, $id, $by) { $GLOBALS['applied'][] = array($viewer['id'], $id, $by, $GLOBALS['work']); $GLOBALS['facts']['closed'] = true; return array('ok' => true, 'error' => ''); }
function ws_keeper_emergency_mail($keeper, $code, $out, $now) { $GLOBALS['mails'][] = $out['done']; }
$code = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/workspace/site_keeper_emergency.php') . file_get_contents($pg_dir . '/includes/workspace/site_keeper_allow.php'));
preg_match_all('/^function (ws_keeper_emergency|ws_keeper_emergency_(?:steps|of|held|said|switch|kept_html)|ws_keeper_allow_switch_html)\(.*?^\}/ms', $code, $found); eval(implode("\n", $found[0]));
function take($alert = 'integrity', $sure = 'so') { $done = ws_keeper_emergency($alert, function () use ($sure) { return $sure; }, 1000); return array($done['done'], count($GLOBALS['applied'])); }
$out = array();
PHP
	. "\n" . $script . "\n" . <<<'PHP'
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) { $path->isDir() ? rmdir((string) $path) : unlink((string) $path); }
rmdir($folder); echo json_encode($out);
PHP
	);
}

function test_site_keeper_emergency_closes_once()
{
	$out = _site_keeper_emergency_taken(<<<'PHP'
foreach (array('stopped' => array('acts' => false), 'not allowed' => array('allowed' => false), 'no report' => array('report' => false), 'rests' => array('rests' => 'undone')) as $why => $is) { $facts = $is + $ready; $out[$why] = take(); }
$facts = $ready; $out['another alert'] = take('web_down'); $out['no such change any more'] = take('integrity', ''); $out['still written'] = take('integrity', 'wait');
$trial = 2000; $out['trial'] = take(); $out['trial, again'] = take(); $trial = 0;
$facts = $ready; $does = false; $out['not alone'] = take(); $does = true;
$facts = $ready; $out['unsure'] = take('integrity', 'unsure');
$facts = $ready; $out['ready'] = take(); $out['by'] = array($applied, $work); $out['the next alert'] = take(); $out['mails'] = $mails;
PHP
	);

	if ($out !== null) {
		foreach (array('stopped', 'not allowed', 'no report', 'rests', 'another alert', 'no such change any more', 'still written', 'trial, again') as $why) {
			pg_assert_same(array('', 0), $out[$why] ?? $out, $why);
		}

		foreach (array('trial', 'not alone', 'unsure') as $why) {
			pg_assert_same(array('card', 0), $out[$why], $why . ': a card alone');
		}

		pg_assert_same(array('closed', 1), $out['ready']);
		pg_assert_same(array(array(array(9, 41, 'assist', 41)), 0), $out['by'], 'the keeper itself, on that card alone');
		pg_assert_same(array('', 1), $out['the next alert'], 'closed already');
		pg_assert_same(array('card', 'card', 'card', 'closed'), $out['mails']);
	}
}

function test_site_keeper_emergency_switch_says_what_is_missing()
{
	$out = _site_keeper_emergency_taken(<<<'PHP'
$row = function ($is) use ($ready) { $GLOBALS['facts'] = $is + $ready; $html = ws_keeper_emergency_kept_html(array('id' => 3), array('emergency' => array('integrity'))); return array(strpos($html, ' checked') !== false, strpos($html, '#ws-keeper-report') !== false); };
$out['ready'] = $row(array()); $out['undone'] = $row(array('rests' => 'undone')); $out['no report'] = $row(array('report' => false));
$facts = array('rests' => 'undone', 'report' => false) + $ready; $out['refused'] = array(ws_keeper_emergency_switch(array('id' => 1), 'integrity', true, 1000)['ok'], $woken);
$facts = array('rests' => 'undone') + $ready; $out['on'] = array(ws_keeper_emergency_switch(array('id' => 1), 'integrity', true, 1000)['ok'], $woken);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('ready' => array(true, false), 'undone' => array(false, false), 'no report' => array(true, true), 'refused' => array(false, 0), 'on' => array(true, 1)), $out);
	}
}
