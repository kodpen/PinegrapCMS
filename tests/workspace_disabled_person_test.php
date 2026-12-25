<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person who can no longer act - the account disabled or taken
 * out of the team - and is not left holding an e-mail conversation that
 * opens again, nor asked to approve.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Runs a script in a PHP process of its own, on stubs of the functions that
// read the database. Null when PHP cannot be started again.
function workspace_disabled_person_run($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsgone');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', \$argv[1]);\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('output' => implode("\n", $output));
}

// 7 and 9 may be asked, 8 is disabled (and keeps the membership and the
// rights), 6 is not in the channel.
function test_workspace_disabled_person_is_not_asked_to_approve()
{
	$asked = workspace_disabled_person_run(<<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_channel_membership($channel_id, $user_id) { return ($user_id === 6) ? null : array('role' => 'member'); }
function ws_rights_for_id($user_id) { return array('id' => $user_id, 'member' => true); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_disabled_ids($ids) { return array_values(array_intersect(array(8), array_map('intval', (array) $ids))); }

require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';

echo json_encode(ws_approval_eligible(array('id' => 3), array('9', 8, 7, 6, 7, 0)));
PHP
	);

	if ($asked === null) {
		return;
	}

	pg_assert_same(array(9, 7), $asked, 'the disabled one is left out, the order kept');
}

// A box already running asks whoever is left when one approval is enough;
// when everybody has to approve it is refused, never approved without them.
function test_workspace_disabled_person_in_a_flow_approval_box()
{
	pg_assert_same(array(7), ws_step_approvers_left('any', array(7, 8), array(8)), 'the other one is still asked');
	pg_assert_same(array(7, 8), ws_step_approvers_left('all', array(7, 8), array(8)), 'everybody has to approve: refused');
	pg_assert_same(array(8), ws_step_approvers_left('any', array(8), array(8)), 'nobody left: refused by the check');
	pg_assert_same(array(7, 8), ws_step_approvers_left('any', array(7, 8), array()), 'nobody disabled');

	$run = pg_test_function_source('ws_step_run');
	$left = strpos($run, 'ws_step_approvers_left(');

	pg_assert_true(($left !== false) && ($left < strpos($run, 'ws_step_check($owner')), 'left out before the run checks the box');
	pg_assert_contains('ws_step_approvers_left(', pg_test_function_source('ws_flow_box_try'), 'and before Try does');
}

function test_workspace_disabled_person_conversation_line()
{
	pg_assert_same('Ada is no longer on the team, so nobody holds this conversation now: Late parcel', ws_gone_mail_line('<Ada>', "Late\n parcel"));
	pg_assert_same('Ada is no longer on the team, so nobody holds this conversation now: @user:5', ws_gone_mail_line('Ada', '<<@user:5>>'), 'no tag a sender typed stays live');
	pg_assert_same('Whoever held this conversation is no longer on the team, so nobody holds it now: (no subject)', ws_gone_mail_line('', ' '), 'a deleted account has no name left');
}

// The stubs hold what is asked of the database: 8 is not in the team.
function workspace_disabled_person_take_back($holder, $kind, $settings, $moved)
{
	return workspace_disabled_person_run('$holder = ' . (int) $holder . '; $kind = ' . var_export($kind, true) . '; $settings = ' . var_export($settings, true) . '; $moved = ' . (int) $moved . ';' . <<<'PHP'

$done = array('sql' => array(), 'lines' => array(), 'touched' => array());
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad(array_values((array) $text['vars']), 2, ''), $text['string']) : $text; }
function db($sql) { global $done; $done['sql'][] = $sql; return true; }
function ws_user_in_team_now($id) { return (int) $id !== 8; }
function ws_channel_gone_person_name($id) { return 'Ada'; }
function ws_channel_gone_name($name) { return trim(str_replace(array('<', '>'), '', (string) $name)); }
function ws_channel_gone_has_lines($channel) { return $channel['kind'] !== 'mailbox'; }
function ws_mail_box_is_support($box) { $s = json_decode($box['settings'], true); return !isset($s['support']) || $s['support']; }
function ws_message_touch($id) { global $done; $done['touched'][] = $id; }
function ws_message_system($id, $body) { global $done; $done['lines'][] = $id . ': ' . $body; return 1; }

// In a namespace of its own the file meets this count of changed rows
// before PHP's.
eval('namespace Gone; class db { public static $con = null; } function mysqli_affected_rows($con) { return $GLOBALS["moved"]; } ?>'
    . file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/gone_work.php'));

$row = array('id' => 40, 'message_id' => 90, 'assignee_id' => $holder, 'subject' => 'Late parcel', 'customer_name' => 'Can', 'customer_phone' => '');
$done['holder'] = (int) \Gone\ws_gone_mail_take_back($row, array('settings' => $settings), array('id' => 3, 'kind' => $kind), 1000)['assignee_id'];
echo json_encode($done);
PHP
	);
}

function test_workspace_disabled_person_conversation_goes_back_to_nobody()
{
	$gone = workspace_disabled_person_take_back(8, 'public', '{}', 1);

	if ($gone === null) {
		return;
	}

	pg_assert_same(0, $gone['holder'] ?? null, json_encode($gone));
	pg_assert_same(1, count($gone['sql']));
	pg_assert_contains("SET assignee_id = 0, updated_at = '1000'", $gone['sql'][0]);
	pg_assert_contains("id = '40' AND assignee_id = '8'", $gone['sql'][0], 'somebody who took it meanwhile keeps it');
	pg_assert_same(array(90), $gone['touched'], 'open screens draw the card again');
	pg_assert_same(array('3: Ada is no longer on the team, so nobody holds this conversation now: Late parcel'), $gone['lines']);

	$held = workspace_disabled_person_take_back(7, 'public', '{}', 1);
	pg_assert_same(array('sql' => array(), 'lines' => array(), 'touched' => array(), 'holder' => 7), $held, 'a member of the team keeps it');

	$free = workspace_disabled_person_take_back(0, 'public', '{}', 1);
	pg_assert_same(array(), $free['sql'] ?? null, 'nobody held it');

	$room = workspace_disabled_person_take_back(8, 'mailbox', '{}', 1);
	pg_assert_same(array(0, array()), array($room['holder'] ?? null, $room['lines'] ?? null), 'a mailbox\'s own room draws no lines');

	$plain = workspace_disabled_person_take_back(8, 'public', '{"support":0}', 1);
	pg_assert_same(array(0, array()), array($plain['holder'] ?? null, $plain['lines'] ?? null), 'a plain box shows no holder, so no line');

	$twice = workspace_disabled_person_take_back(8, 'public', '{}', 0);
	pg_assert_same(array(), $twice['lines'] ?? null, 'two mails read at once say it once');
}

// The holder is asked before they are told, and the away text of somebody
// who is gone is not sent.
function test_workspace_disabled_person_conversation_is_asked_at_each_mail()
{
	foreach (array('ws_mail_ingest', 'ws_mail_phone_ingest') as $name) {
		$source = pg_test_function_source($name);
		$back = strpos($source, '$conversation = ws_gone_mail_take_back($conversation, $box, $channel, $now)');

		pg_assert_true($back !== false, $name . '() asks whether the holder is gone');
		pg_assert_true($back < strpos($source, 'ws_mail_notice_tell('), $name . '() asks before it tells the holder');
	}

	pg_assert_true(strpos(pg_test_function_source('ws_mail_ingest'), 'ws_gone_mail_take_back(') < strpos(pg_test_function_source('ws_mail_ingest'), 'ws_mail_away_reply('), 'and before the away text');
}

// Opened again by hand, it is let go too.
function test_workspace_disabled_person_conversation_opened_by_hand()
{
	$closed = array('status' => 'closed', 'assignee_id' => 8);

	pg_assert_true(ws_mail_reopen_asks_holder($closed, array('status' => 'open', 'closed_at' => 0)));
	pg_assert_true(ws_mail_reopen_asks_holder($closed, array('status' => 'waiting', 'closed_at' => 0)));
	pg_assert_false(ws_mail_reopen_asks_holder($closed, array('status' => 'open', 'assignee_id' => 7)), 'given to somebody at once');
	pg_assert_false(ws_mail_reopen_asks_holder($closed, array('priority' => 2)), 'still closed');
	pg_assert_false(ws_mail_reopen_asks_holder(array('status' => 'open', 'assignee_id' => 8), array('status' => 'closed')), 'closing keeps the name');
	pg_assert_false(ws_mail_reopen_asks_holder(array('status' => 'closed', 'assignee_id' => 0), array('status' => 'open')), 'nobody held it');

	pg_assert_contains('ws_user_in_team_now((int) $conversation[\'assignee_id\'])', pg_test_function_source('ws_mail_conversation_check'));
}
