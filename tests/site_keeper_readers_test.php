<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who gets the Site keeper's mails (includes/workspace/
 * site_keeper_readers.php): an address of an account only while that account
 * is open and may see the keeper's screen, one of nobody's always, one whose
 * account is gone after a person's yes alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_readers.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_readers_test_run($script)
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($line) { $GLOBALS['log'][] = $line; }
function pg_email_address_sql($column, $address) { return $address; }
$users = array(7 => array('ada@shop', 0, false), 8 => array('bo@shop', 0, false), 9 => array('mia@shop', 1, false));
function db_values($sql) { $ids = array(); foreach ($GLOBALS['users'] as $id => $user) { if (strpos($sql, ' ' . $user[0] . ' ') !== false) { $ids[] = $id; } } return $ids; }
function ws_team_members() { $list = array(); foreach ($GLOBALS['users'] as $id => $user) { $list[] = array('id' => $id, 'role' => $user[1]); } return $list; }
function pg_user_id_is_disabled($id) { return $GLOBALS['users'][$id][2]; }
function ws_scheduled_draft_addresses($list) { return array_values(array_filter((array) $list, 'is_string')); }
function ws_scheduled_draft_line($value, $max) { return (string) $value; }
function ws_scheduled_draft_int($value) { return (int) $value; }
class db { public static $con; }
foreach (array('fn/site_keeper_number', 'workspace/site_keeper', 'workspace/site_keeper_actor', 'workspace/site_keeper_emergency', 'workspace/site_keeper_plan', 'workspace/site_keeper_permission', 'workspace/site_keeper_readers', 'workspace/site_keeper_report') as $file) {
	eval('?>' . str_replace(array('mysqli_affected_rows(db::$con)', 'function ws_site_keeper()'), array('$GLOBALS["changed"]', 'function not_asked()'), preg_replace('/^\s*require_once\([^;]*\);$/m', '', (string) file_get_contents($pg_dir . '/includes/' . $file . '.php'))));
}
$to = array('ada@shop', 'bo@shop', 'mia@shop', 'out@else'); $report = array('to' => $to, 'every' => 'daily'); $report['whose'] = ws_keeper_readers_whose($to, array());
function ws_site_keeper() { return array('id' => 3, 'living' => true, 'allowed_at' => 1, 'report' => $GLOBALS['report'], 'permission' => array('v' => 1, 'allowed' => array('v' => 1, 'report_to' => $GLOBALS['report']['to'], 'duties' => array()))); }
function db_value($sql) { return json_encode($GLOBALS['report']); }
function db_q($sql, $values) { $GLOBALS['changed'] = ($values[4] === json_encode($GLOBALS['report'])) ? 1 : 0; if ($GLOBALS['changed']) { $GLOBALS['report'] = json_decode($values[0], true); } }
$gets = function () { return ws_keeper_report_to(ws_site_keeper()); };
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

function test_site_keeper_readers_state()
{
	$state = 'ws_keeper_reader_state';

	pg_assert_same(array('member', 'closed', 'member'), array($state(array(7), array(7), 7), $state(array('9'), array(7), 0), $state(array(9, 7), array(7), null)));
	pg_assert_same(array('outside', 'gone', 'gone'), array($state(array(), array(7), 0), $state(array(), array(7), 7), $state(array(), array(7), null)));
}

// The list is asked anew at each sending: nothing has to be saved as an
// account is closed, loses the role or is deleted.
function test_site_keeper_readers_follow_their_accounts()
{
	$out = site_keeper_readers_test_run(<<<'PHP'
$out['whose'] = $report['whose']; $out['first'] = $gets();
$users[7][2] = true; $out['closed'] = $gets(); $users[7][2] = false;
$users[7][1] = 1; $out['role'] = $gets(); $users[7][1] = 0; $out['again'] = $gets();
unset($users[7]); $out['deleted'] = $gets();
$users[8][0] = 'bo@home'; $out['moved'] = $gets();
$out['problem'] = ws_keeper_report_problem(ws_site_keeper());
$report['to'] = array('ada@shop'); $out['nobody'] = array($gets(), ws_keeper_report_problem(ws_site_keeper()));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ada@shop' => 7, 'bo@shop' => 8, 'mia@shop' => 9, 'out@else' => 0), $out['whose']);
	pg_assert_same(array('ada@shop', 'bo@shop', 'out@else'), $out['first'], 'a manager does not see the keeper\'s screen');
	pg_assert_same(array(array('bo@shop', 'out@else'), array('bo@shop', 'out@else')), array($out['closed'], $out['role']));
	pg_assert_same(array('ada@shop', 'bo@shop', 'out@else'), $out['again']);
	pg_assert_same(array(array('bo@shop', 'out@else'), array('out@else')), array($out['deleted'], $out['moved']));
	pg_assert_same('', $out['problem']);
	pg_assert_same(array(array(), 'None of these addresses may get the Site keeper\'s mails, so nobody gets them.'), $out['nobody']);
}

// A permission written again is no yes; the yes is an administrator's own act
// and holds for an address whose account is gone alone.
function test_site_keeper_readers_wait_for_a_yes()
{
	$out = site_keeper_readers_test_run(<<<'PHP'
$admin = array('id' => 8, 'role' => 0, 'member' => true); $manager = array('id' => 9, 'role' => 1, 'member' => true);
unset($users[7]); $out['kept'] = ws_keeper_readers_whose($to, $report);
$out['unknown'] = ws_keeper_readers_whose(array('ada@shop', 'new@else'), array('to' => array('ada@shop')));
$yes = function ($viewer, $address) { return ws_keeper_reader_yes($viewer, $address, 5000)['ok']; };
$out['refused'] = array($yes($manager, 'ada@shop'), $yes(null, 'ada@shop'), $yes($admin, 'mia@shop'), $yes($admin, 'out@else'), $yes($admin, 'x@else'), $yes($admin, array('ada@shop')), count($log ?? array()));
$out['before'] = $gets(); $out['yes'] = array($yes($admin, 'ada@shop'), $yes($admin, 'ada@shop')); $out['after'] = $gets(); $out['every'] = $report['every'];
$out['typed anew'] = ws_keeper_readers_whose(array('ada@shop'), array('to' => array('bo@shop'), 'whose' => array('bo@shop' => 8)));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(7, $out['kept']['ada@shop']);
	pg_assert_same(array('new@else' => 0), $out['unknown']);
	pg_assert_same(array(false, false, false, false, false, false, 0), $out['refused']);
	pg_assert_same(array('bo@shop', 'out@else'), $out['before']);
	pg_assert_same(array(true, false), $out['yes']);
	pg_assert_same(array('ada@shop', 'bo@shop', 'out@else'), $out['after']);
	pg_assert_same('daily', $out['every'], 'the rest of the report stays');
	pg_assert_same(array('ada@shop' => 0), $out['typed anew']);
}

function test_site_keeper_readers_card_says_who_is_left_out()
{
	$html = ws_keeper_readers_html(array('ada@shop' => 'member', 'out@else' => 'outside', 'mia@shop' => 'closed', '<b>@gone' => 'gone'));

	pg_assert_contains(h(lang('Outside the site')), $html);
	pg_assert_contains(h(lang('Gets no mail: its account is closed or may not open the Site keeper.')), $html);
	pg_assert_contains('data-key="&lt;b&gt;@gone"', $html);
	pg_assert_same(array(1, false), array(substr_count($html, 'ws_site_keeper_report'), strpos($html, '<b>@')));
	pg_assert_same(h(lang('None')), ws_keeper_readers_html(array()));
}

// Every mail to the report addresses and the licence service's list ask the
// one function; the permission's write keeps whose they are.
function test_site_keeper_readers_are_asked_at_the_one_place()
{
	pg_assert_contains('ws_keeper_readers_open(', pg_test_function_source('ws_keeper_report_to'));
	pg_assert_contains('$to = ws_keeper_report_to($keeper)', pg_test_function_source('ws_keeper_report_send'));
	pg_assert_contains('($key !== \'\') ? ws_keeper_reader_yes($viewer, $key, $now)', pg_test_function_source('ws_keeper_running_action'));
	pg_assert_contains('ws_keeper_readers_whose($report[\'to\'], $kept)', pg_test_function_source('ws_keeper_permission_write'));
}
