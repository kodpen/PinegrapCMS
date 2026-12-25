<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Workspace says about an account's other ways in when a
 * change gives it another e-mail address (includes/workspace/
 * user_ways_in_line.php): the card, the answer, the decision, the scheduled
 * run.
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

// Runs $body in a PHP process of its own, on account 9 (ada, whose address is
// $stored now) that signs in with $ways beside its password. Answers what
// $body returns, null when PHP cannot be started.
function ws_ways_in_test_run(array $ways, $stored, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsways');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("OUTPUT_PATH", "/"); define("OUTPUT_SOFTWARE_DIRECTORY", "panel");' . "\n"
		. '$GLOBALS["ways"] = ' . var_export($ways, true) . '; $GLOBALS["stored"] = ' . var_export($stored, true) . ';' . "\n"
		. <<<'PHP'
function lang($text) {
	if (!is_array($text)) { return $text; }
	$out = str_replace('{suffix:1}', $text['suffix'] ?? '', $text['string']);
	foreach ((array) $text['vars'] as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', $value, $out); }
	return $out;
}
function pg_password_select_columns() { return 'user_password'; }
function pg_signin_provider_label($key) { return ucfirst($key); }
function pg_signin_other_identities($user_id, $but) { return $GLOBALS['ways']['providers'] ?? array(); }
function pg_passkey_count($user_id) { return $GLOBALS['ways']['passkeys'] ?? 0; }
function pg_mfa_table_exists() { return true; }
function pg_mfa_enabled($user_id) { return !empty($GLOBALS['ways']['two_step']); }
function db_item($sql) { return array('user_username' => 'ada', 'user_role' => 3); }
function db_value($sql) { return $GLOBALS['stored']; }
function ws_change_allowed($viewer, $type, $id) { return $viewer['role'] === 0; }
function ws_channel_is_assistant_talk($channel) { return !empty($channel['talk']); }
function ws_ai_pk_own_talk($channel, $user_id) { return ws_channel_is_assistant_talk($channel) && ($channel['created_by'] === $user_id); }
require PG_FUNCTIONS_DIR . '/includes/workspace/user_ways_in_line.php';
$boss = array('id' => 1, 'role' => 0);
$record = array('id' => 9, 'user_email' => 'old@example.test');
$fields = array(array('name' => 'email', 'from' => 'old@example.test', 'to' => 'new@example.test'));
$row = array('record_type' => 'user', 'record_id' => '9', 'status' => 'pending', 'decided_by' => '0');
$done = array('status' => 'applied', 'decided_by' => '1') + $row;

PHP
		. 'echo json_encode(array((function () use ($boss, $record, $fields, $row, $done) { ' . $body . ' })()));');

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	return is_array($answer) ? $answer : array('error: ' . implode("\n", $out));
}

function ws_ways_in_test_body($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $name . '(');
	$next = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);

	return ($start === false) ? '' : (($next === false) ? substr($source, $start) : substr($source, $start, $next - $start));
}

function test_ws_ways_in_after_says_the_panels_sentence()
{
	$ways = array('providers' => array('google'), 'passkeys' => 2, 'two_step' => true);
	$answer = ws_ways_in_test_run($ways, 'new@example.test', '
		return array(
			ws_ways_in_after($boss, "user", "update", $record, array("email" => "new@example.test")),
			pg_user_ways_in_text(9, 1, "old@example.test", "new@example.test"),
			ws_ways_in_after(array("id" => 9, "role" => 0), "user", "update", $record, array("email" => "new@example.test")),
			ws_ways_in_after($boss, "user", "update", $record, array("email" => " Old@Example.test")),
			ws_ways_in_after($boss, "user", "update", $record, array("role" => 3)),
			ws_ways_in_after($boss, "contact", "update", $record, array("email" => "new@example.test")),
		);');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('The e-mail address of ada was changed, and the account keeps its other ways in: Google, 2 passkeys, two-step sign-in.',
		'The e-mail address of ada was changed, and the account keeps its other ways in: Google, 2 passkeys, two-step sign-in.', '', '', '', ''), $answer[0],
		'the sentence; silent on one\'s own account, letter case and spaces, a role, another kind');

	$alone = ws_ways_in_test_run(array(), 'new@example.test', 'return ws_ways_in_after($boss, "user", "update", $record, array("email" => "new@example.test"));');
	pg_assert_same('', $alone[0], 'a password alone');
}

function test_ws_ways_in_card_says_it_before_and_after()
{
	$ways = array('providers' => array('google'));
	$before = ws_ways_in_test_run($ways, 'old@example.test', 'return ws_ways_in_line_change($boss, $row, "update", $fields);');

	if ($before === null) {
		return;
	}

	pg_assert_same('The account ada keeps its other ways in when its e-mail address changes: Google.', $before[0]['pieces'][0]['text']);
	pg_assert_same(array('text' => 'Sign-in and Sessions', 'url' => '/panel/edit_user.php?id=9', 'list' => true), $before[0]['pieces'][1], 'the way to the buttons');
	pg_assert_same(false, strpos(json_encode($before), '@'), 'no address in it');

	$after = ws_ways_in_test_run($ways, 'new@example.test', 'return ws_ways_in_line_change($boss, $done, "update", $fields);');
	pg_assert_contains('of ada was changed, and the account keeps', $after[0]['pieces'][0]['text']);

	$silent = ws_ways_in_test_run($ways, 'third@example.test', '
		return array(
			ws_ways_in_line_change($boss, $done, "update", $fields),
			ws_ways_in_line_change(array("id" => 2, "role" => 2), $row, "update", $fields),
			ws_ways_in_line_change(array("id" => 9, "role" => 0), $row, "update", $fields),
			ws_ways_in_line_change($boss, array("status" => "dismissed") + $row, "update", $fields),
			ws_ways_in_line_change($boss, $row, "update", array(array("name" => "role", "from" => 3, "to" => 2))),
		);');
	pg_assert_same(array(null, null, null, null, null), $silent[0], 'another address since, a reader who may not change it, one\'s own account, a change set aside, a role');
}

function test_ws_ways_in_decision_only_in_the_persons_own_talk()
{
	pg_assert_same(false, ws_ways_in_decision(array('id' => 1), null));
	pg_assert_same(false, ws_ways_in_decision(array('id' => 1), array('id' => 4, 'kind' => 'channel', 'created_by' => 1)), 'a channel has other readers');
	pg_assert_contains('ws_ways_in_decision($viewer, $channel)) {', ws_ways_in_test_body('/includes/workspace/changes.php', 'ws_change_apply'));
}

function test_ws_ways_in_every_door_says_it_after_the_write()
{
	foreach (array('changes.php' => 'ws_change_apply', 'scheduled.php' => 'ws_scheduled_change') as $file => $name) {
		$body = ws_ways_in_test_body('/includes/workspace/' . $file, $name);
		$write = strpos($body, '$done = ws_change_write(');
		$said = strpos($body, 'ws_ways_in_after(');
		pg_assert_true(($write !== false) && ($said !== false) && ($write < $said), $name);
	}

	pg_assert_contains('$warnings[] = $ways_in;', ws_ways_in_test_body('/includes/workspace/changes.php', 'ws_change_apply'), 'told to who applied it');
	pg_assert_contains("\$log .= '. ' . \$ways_in;", ws_ways_in_test_body('/includes/workspace/scheduled.php', 'ws_scheduled_change'), 'the Site Log');

	foreach (array('workspace.js', 'workspace_task_delegate.js', 'pg_assistant_cards.js') as $script) {
		pg_assert_contains('.ways_in', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $script), $script);
	}
}

// The other doors take no account: when one does, it has to say it too.
function test_ws_ways_in_no_other_door_changes_an_account()
{
	pg_assert_same(false, in_array('user', ws_quick_edit_types(), true), 'the record drawer');
	pg_assert_same(false, in_array('user', ws_bulk_types(), true), 'a bulk change');
	pg_assert_same(false, in_array('user', ws_bulk_work_types(), true), 'a card of work');
	pg_assert_same(null, ws_agent_undo_reverse(array('record_type' => 'user', 'record_id' => 9, 'action' => 'update',
		'fields' => '[{"name":"email","from":"old@example.test","to":"new@example.test"}]')), 'an Undo');
}
