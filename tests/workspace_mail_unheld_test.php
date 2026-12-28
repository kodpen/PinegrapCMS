<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who hears that a customer wrote (includes/workspace/mail_notice.php):
 * the holder alone, or the people of the box while nobody holds the
 * conversation; what tells nobody; one line a conversation, one wake an hour
 * while it is unread; the line read once the conversation is taken or closed.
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

// Runs $script on a conversation in memory. Its channel has the members 1
// and 2 (every message), 3 (only when mentioned), 4 (never), 5 (every
// message, may not answer there) and 6 (every message, no longer in the
// team); 7 is in the team and not in the channel. Person 2 is in their quiet
// hours. tell() is a message of the customer.
function workspace_mail_unheld_test_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . <<<'PHP'

class db { public static $con = null; }
$conversation = array('id' => 40, 'message_id' => 100, 'assignee_id' => 0, 'status' => 'open');
$channel = array('id' => 3, 'kind' => 'private', 'archived_at' => 0, 'name' => 'support');
$inbox = array();
$queue = array();
$touched = 0;
$next = 1;
function escape($text) { return addslashes((string) $text); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column = '') { return $column === 'quiet_hours'; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_team_ids() { return array(1, 2, 3, 4, 5, 7); }
function ws_rights_for_id($id) { return array('id' => (int) $id, 'member' => true); }
function ws_can_read_channel($rights, $channel) { return in_array($rights['id'], array(1, 2, 3, 4, 5, 6), true); }
function ws_mail_later_may_answer($rights, $channel) { return ws_can_read_channel($rights, $channel) && ($rights['id'] !== 5); }
function ws_capacity() { return array('workdays' => 127); }
function pg_timezone_person() { return 'UTC'; }
function pg_quiet_hours_decode() { return array('off_days' => 0); }
function pg_quiet_hours_left() { return 5000; }
function fake_affected() { return $GLOBALS['touched']; }
function fake_id() { return $GLOBALS['next'] - 1; }
function db_value($sql) {
	global $inbox;
	if (strpos($sql, 'information_schema') !== false) { return (strpos($sql, "'push_") !== false) ? 1 : 0; }
	if (preg_match("/SELECT quiet_hours FROM ws_profiles WHERE user_id = '(\d+)'/", $sql, $m)) { return ($m[1] === '2') ? '{}' : ''; }
	if (preg_match("/SELECT id FROM ws_inbox\s+WHERE user_id = '(\d+)' AND kind = '(\w+)' AND read_at = 0\s+AND channel_id = '\d+' AND message_id = '(\d+)'/", $sql, $m)) {
		foreach ($inbox as $row) { if (($row['user_id'] == $m[1]) && ($row['kind'] === $m[2]) && ($row['message_id'] == $m[3]) && !$row['read_at']) { return $row['id']; } }
		return 0;
	}
	if (preg_match("/SELECT read_at FROM ws_inbox WHERE id = '(\d+)'/", $sql, $m)) { return $inbox[$m[1]]['read_at']; }
	if (preg_match("/SELECT COUNT\(\*\) FROM ws_inbox WHERE user_id = '(\d+)'/", $sql, $m)) { return count(array_filter($inbox, function ($row) use ($m) { return ($row['user_id'] == $m[1]) && !$row['read_at']; })); }
	return 0;
}
function db_values($sql) {
	if (strpos($sql, 'FROM ws_channel_members') !== false) { return (strpos($sql, "notify = 'all'") !== false) ? array('1', '2', '5', '6') : array('1', '2', '3', '4', '5', '6'); }
	if (strpos($sql, 'SELECT DISTINCT user_id FROM ws_inbox') !== false) { return array_values(array_unique(array_map(function ($row) { return $row['user_id']; }, array_filter($GLOBALS['inbox'], function ($row) { return !$row['read_at']; })))); }
	if (strpos($sql, 'SELECT message_id FROM ws_mail_conversations') !== false) { return array($GLOBALS['conversation']['message_id']); }
	return array();
}
function db_item($sql) { return (strpos($sql, 'FROM ws_mail_conversations') !== false) ? $GLOBALS['conversation'] : null; }
function db_items($sql) { return array(); }
function db($sql) {
	global $inbox, $queue, $touched, $next;
	if (preg_match("/UPDATE ws_inbox SET created_at = '\d+' WHERE id = '(\d+)'.*created_at <= '(\d+)'/s", $sql, $m)) {
		$touched = (($inbox[$m[1]]['created_at'] <= (int) $m[2]) && !$inbox[$m[1]]['read_at']) ? 1 : 0;
		if ($touched) { $inbox[$m[1]]['created_at'] = time(); }
	} elseif (preg_match("/UPDATE ws_inbox SET read_at = '\d+' WHERE user_id (?:IN \(([\d,]+)\)|= '(\d+)').*message_id (?:= '|IN \()(\d+)/s", $sql, $m)) {
		$touched = 0;
		foreach ($inbox as $id => $row) { if (in_array((string) $row['user_id'], explode(',', $m[1] . $m[2]), true) && ((preg_match("/kind (?:= |IN \()([^)]*?)\)? AND message_id (?:= '|IN \(\d)/", $sql, $of) && (strpos($of[1], "'" . $row['kind'] . "'") !== false)) ? ($row['message_id'] == $m[3]) : (($row['kind'] === 'mail_customer') && (strpos($sql, "kind = 'mail_customer' AND message_id IN (SELECT message_id FROM ws_mail_items WHERE conversation_id IN (40))") !== false)))) { $inbox[$id]['read_at'] = time(); $touched++; } }
	} elseif (preg_match("/INSERT INTO ws_inbox .*VALUES \('(\d+)', '(\w+)', '\d+', '(\d+)'/s", $sql, $m)) {
		$inbox[$next] = array('id' => $next, 'user_id' => (int) $m[1], 'kind' => $m[2], 'message_id' => (int) $m[3], 'read_at' => 0, 'created_at' => time());
		$next++;
	} elseif (preg_match("/INSERT INTO push_queue.*?VALUES \(\s*'(\d+)',\s*'ws',\s*'(\d+)',\s*'(\d+)',\s*'(\d+)'/s", $sql, $m)) {
		$queue[] = $m[1] . ' +' . ($m[3] - $m[4]);
	}
	return true;
}
$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php') . "\n?>" . file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_notice.php');
$source = str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');"), array('fake_affected()', 'fake_id()', ''), $source);
eval('?>' . $source);
function tell($facts = array(), $opened = false, $message = 101) { return ws_mail_notice_tell(40, $GLOBALS['channel'], $message, $opened, $facts); }
function lines() { return array_values(array_map(function ($row) { return $row['user_id'] . ' ' . $row['kind'] . ' ' . $row['message_id'] . ($row['read_at'] ? ' read' : ''); }, $GLOBALS['inbox'])); }
function older($seconds) { foreach ($GLOBALS['inbox'] as $id => $row) { $GLOBALS['inbox'][$id]['created_at'] -= $seconds; } $GLOBALS['queue'] = array(); }
$out = array();
PHP
	. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_workspace_mail_unheld_tells_the_box()
{
	$run = workspace_mail_unheld_test_run(<<<'PHP'
$out['told'] = tell(array(), true, 100);
$out['lines'] = lines();
$out['queue'] = $queue;
older(600);
tell(); tell();
$out['burst'] = array(lines(), $queue);
older(3700);
tell(); tell();
$out['hour'] = array(lines(), $queue);
ws_mail_notice_read(1, 40);
older(60);
tell();
$out['read'] = array(lines(), $queue);
PHP
	);

	if ($run === null) {
		return;
	}

	$lines = array('1 mail_unheld 100', '2 mail_unheld 100');

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array(1, 2), $run['told'] ?? null, 'who may answer there and hears of every message; not muted, mentions only, without the right, out of the team or outside');
	pg_assert_same($lines, $run['lines'] ?? null, 'a line each, about the card');
	pg_assert_same(array('1 +0', '2 +5000'), $run['queue'] ?? null, 'a wake each, held through quiet hours');
	pg_assert_same(array($lines, array()), $run['burst'] ?? null, 'more messages inside the hour: the same line, nobody woken');
	pg_assert_same(array($lines, array('1 +0', '2 +5000')), $run['hour'] ?? null, 'an hour later: woken once more');
	pg_assert_same(array(array('1 mail_unheld 100 read', '2 mail_unheld 100', '1 mail_unheld 100'), array('1 +0')), $run['read'] ?? null, 'read meanwhile: a new line for that person alone');
}

function test_workspace_mail_unheld_holder_alone()
{
	$run = workspace_mail_unheld_test_run(<<<'PHP'
$conversation['assignee_id'] = 2;
$out['held'] = array(tell(), lines(), $queue);
ws_mail_notice_read(2, 40);
$out['opened'] = lines();
$inbox = array(); $queue = array();
$out['automatic'] = array(tell(array('automatic' => true)), lines(), $queue);
$out['given'] = array(tell(array('ruled' => 'assign'), true), lines());
$conversation['assignee_id'] = 7;
$out['outside'] = array(tell(), lines());
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(2), array('2 mail_customer 101'), array('2 +5000')), $run['held'] ?? null, 'a holder in quiet hours: nobody else is woken');
	pg_assert_same(array('2 mail_customer 101 read'), $run['opened'] ?? null, 'opened on the Incoming e-mail screen: read there, not only in its channel');
	pg_assert_same(array(array(), array(), array()), $run['automatic'] ?? null, 'an automatic answer or a mail from an address nobody reads is no customer writing');
	pg_assert_same(array(array(), array()), $run['given'] ?? null, 'a rule gave it: told as given');
	pg_assert_same(array(array(1, 2), array('1 mail_unheld 100', '2 mail_unheld 100')), $run['outside'] ?? null, 'a holder who can no longer open the channel');
}

function test_workspace_mail_unheld_settled()
{
	$run = workspace_mail_unheld_test_run(<<<'PHP'
tell();
ws_mail_notice_settle($conversation, array('status' => 'waiting'));
ws_mail_notice_settle($conversation, array('assignee_id' => 0));
$out['still'] = lines();
ws_mail_notice_settle($conversation, array('assignee_id' => 1));
$out['taken'] = lines();
$inbox = array();
tell();
ws_mail_notice_answered($conversation);
$out['answered'] = lines();
$inbox = array();
tell();
ws_mail_notice_settle($conversation, array('status' => 'closed'));
$out['closed'] = lines();
$inbox = array();
$conversation['status'] = 'closed';
$out['rule'] = array(tell(), lines());
PHP
	);

	if ($run === null) {
		return;
	}

	$read = array('1 mail_unheld 100 read', '2 mail_unheld 100 read');

	pg_assert_same(array('1 mail_unheld 100', '2 mail_unheld 100'), $run['still'] ?? null, 'waiting, or given back: unread');
	pg_assert_same($read, $run['taken'] ?? null, 'taken: read for everybody');
	pg_assert_same($read, $run['answered'] ?? null, 'answered without being taken');
	pg_assert_same($read, $run['closed'] ?? null, 'closed too');
	pg_assert_same(array(array(), array()), $run['rule'] ?? null, 'a closed one tells nobody');
}

function test_workspace_mail_unheld_silent()
{
	pg_assert_false(ws_mail_notice_silent(array()), 'a customer\'s words');
	pg_assert_false(ws_mail_notice_silent(array('ruled' => '', 'automatic' => false)), 'no rule fitted');

	foreach (array(array('ruled' => 'close'), array('ruled' => 'assign'), array('automatic' => true), array('stop' => true), array('no_text' => true)) as $facts) {
		pg_assert_true(ws_mail_notice_silent($facts), key($facts));
	}

	pg_assert_same(array('stop' => false, 'no_text' => false), ws_mail_notice_phone_facts(array('text' => 'Is it ready?', 'kind' => 'text')), 'a question');
	pg_assert_same(array('stop' => true, 'no_text' => false), ws_mail_notice_phone_facts(array('text' => 'STOP', 'kind' => 'text')), 'a stop word');
	pg_assert_same(array('stop' => true, 'no_text' => false), ws_mail_notice_phone_facts(array('text' => 'STOP', 'kind' => 'button')), 'a tapped one');
	pg_assert_same(array('stop' => true, 'no_text' => false), ws_mail_notice_phone_facts(array('text' => 'no more', 'kind' => 'text', 'stop' => true)), 'the provider took it as one');
	pg_assert_same(array('stop' => false, 'no_text' => true), ws_mail_notice_phone_facts(array('text' => '+', 'kind' => 'reaction')), 'a reaction');
	pg_assert_same(array('stop' => false, 'no_text' => false), ws_mail_notice_phone_facts(array('text' => 'STOP', 'kind' => 'image')), 'a picture\'s caption');
}

function test_workspace_mail_unheld_given_and_reminded()
{
	$run = workspace_mail_unheld_test_run(<<<'PHP'
foreach (array(array(2, 'mail_assigned', 100), array(2, 'mail_remind', 100), array(2, 'mail_no_answer', 100), array(2, 'mail_assigned', 200), array(1, 'mail_assigned', 100), array(2, 'mail_unsent', 100)) as $line) {
	ws_notify($line[0], $line[1], array('channel_id' => 3, 'message_id' => $line[2], 'actor_id' => 0));
}
ws_mail_notice_read(2, 40);
$out['opened'] = lines();
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array('2 mail_assigned 100 read', '2 mail_remind 100 read', '2 mail_no_answer 100 read', '2 mail_assigned 200', '1 mail_assigned 100', '2 mail_unsent 100'), $run['opened'] ?? null,
		'given to the person, or a reminder of it: read once they open it, not another conversation\'s and nobody else\'s; a mail that was not sent stays');
}

function test_workspace_mail_unheld_wiring()
{
	pg_assert_contains('ws_mail_notice_settle($conversation, $checked[\'fields\']);', pg_test_function_source('ws_mail_conversation_set'), 'taken or closed by hand, by a flow or over the API');

	foreach (array('mail_reply', 'mail_send', 'mail_phone', 'mail_sent_folder') as $file) {
		pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), 'ws_mail_notice_answered($conversation);'), $file . ' says it was answered');
	}

	pg_assert_true(strpos(pg_test_function_source('ws_mail_auto_reply_send'), 'ws_mail_notice_answered') === false, 'an automatic answer is none');
	pg_assert_contains('ws_mail_notice_tell($conversation_id, $channel, (int) $message_id, $opened, ws_mail_notice_phone_facts($message));', pg_test_function_source('ws_mail_phone_ingest'), 'WhatsApp and SMS');
	pg_assert_contains("ws_mail_notice_read((int) \$viewer['id'], (int) \$pane['conversation']['id']);", pg_test_function_source('ws_mail_pane_open'), 'opened on the E-mails screen');
	pg_assert_contains("ws_mail_notice_read((int) \$viewer['id'], array_keys(\$newest));", pg_test_function_source('ws_mail_read_rows'), 'shown in its channel');
	pg_assert_contains("ws_mail_notice_read((int) \$viewer['id'], (int) \$conversation['id']);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_mail.php'), 'marked read in an app');
	pg_assert_contains('ws_mail_notice_read($user_id, 0);', pg_test_function_source('ws_mail_read_all'), 'Mark all as read');
	pg_assert_true(strpos(pg_test_function_source('ws_mail_ingest'), 'ws_mail_notice_tell(') > strpos(pg_test_function_source('ws_mail_ingest'), 'ws_mail_rules_run('), 'after the rules');
	pg_assert_same(array('title' => lang(array('string' => '{var:1} wrote', 'vars' => 'Ada')), 'place' => '#support'), ws_bell_title('mail_unheld', 'Ada', array('thread' => false, 'name' => '#support')), 'the bell\'s short form keeps the box on its own line');
	pg_assert_contains('mail_unheld (', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api.php'), 'the inbox route names the kind');
}
