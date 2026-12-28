<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the device notice of a customer who writes: a WhatsApp message
 * (includes/fn/whatsapp_webhook.php) and a guest's message in a Workspace
 * room (includes/workspace/notify.php): once for a burst, again after an
 * hour while the line is unread, never beside the conversation's own line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');

// The clock of a sender whose every message has a bell row of its own.
function test_customer_message_wakes_device_clock()
{
	$now = 1780000000;

	pg_assert_true(pg_notice_wakes(array(), $now), 'nothing unread');
	pg_assert_false(pg_notice_wakes(array($now), $now), 'two in the same second');
	pg_assert_false(pg_notice_wakes(array($now - 3599), $now), 'inside the hour');
	pg_assert_true(pg_notice_wakes(array($now - 3600), $now), 'an hour later');

	// A message every 40 minutes: the first wakes, the next does not, the
	// third comes 80 minutes after the first and wakes.
	pg_assert_false(pg_notice_wakes(array($now - 2400), $now), 'the second');
	pg_assert_true(pg_notice_wakes(array($now - 2400, $now - 4800), $now), 'the third');
	pg_assert_false(pg_notice_wakes(array($now - 2400, $now - 4800, $now - 7200), $now), 'the fourth');
}

function test_customer_message_wakes_device_kinds()
{
	foreach (array('text', 'image', 'audio', 'document', 'location', 'button', 'interactive', 'unsupported') as $kind) {
		pg_assert_true(pg_whatsapp_inbox_wakes($kind), $kind);
	}

	foreach (array('reaction', 'edit', 'revoke', 'system') as $kind) {
		pg_assert_false(pg_whatsapp_inbox_wakes($kind), $kind);
	}

	// What the shop writes from its own phone comes in another field.
	$echo = array('object' => 'whatsapp_business_account', 'entry' => array(array('changes' => array(array('field' => 'smb_message_echoes', 'value' => array(
		'metadata' => array('phone_number_id' => '106540352242922'),
		'message_echoes' => array(array('from' => '15550783881', 'to' => '16505551234', 'id' => 'wamid.A', 'timestamp' => '1780000000', 'type' => 'text', 'text' => array('body' => 'Hi'))),
	))))));
	pg_assert_same(array(), pg_whatsapp_webhook_events($echo, '106540352242922'), 'the shop\'s own message');
}

// No other wake-up draws a row that woke nobody.
function test_customer_message_wakes_device_not_drawn_twice()
{
	$row = array('action' => 'whatsapp_message', 'send_to' => '');

	pg_assert_false(pg_panel_push_switched_off($row, true, true), 'a row that woke');
	pg_assert_true(pg_panel_push_switched_off(array('send_to' => PG_NOTICE_BELL_ONLY) + $row, true, true), 'a row for the bell alone');
}

// pg_whatsapp_inbox_wake() on a fake database: three people with a device,
// an administrator (1), a manager (2) and a user without the contacts right
// (3). $earlier are the sender's earlier rows, $read who has read which.
function customer_message_wakes_device_test_whatsapp($earlier, $read, $kind = 'text')
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$earlier = ' . var_export($earlier, true) . ';
$read = ' . var_export($read, true) . ';
$kind = ' . var_export($kind, true) . ';
' . <<<'PHP'
class db { public static $con = null; }
$queued = array();
$marked = array();
$asked = array();
function escape($text) { return addslashes((string) $text); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has() { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_value($sql) { return (strpos($sql, 'information_schema') !== false) ? 1 : 0; }
function db_q($sql, $values) { $GLOBALS['marked'][] = $values; return true; }
function db($sql) {
	if (preg_match("/INSERT INTO push_queue.*?VALUES \(\s*'(\d+)',\s*'(\w+)',\s*'(\d+)'/s", $sql, $m)) { $GLOBALS['queued'][] = $m[1] . ' ' . $m[2] . ' ' . $m[3]; }
	return true;
}
function db_item($sql) {
	return array('contact_id' => 0, 'from_number' => '', 'profile_name' => '');
}
function db_values($sql) {
	if (strpos($sql, 'push_subscriptions') !== false) { return array(1, 2, 3); }
	if (preg_match("/FROM notification_reads\s+WHERE user_id = '(\d+)'/", $sql, $m)) { return $GLOBALS['read'][(int) $m[1]] ?? array(); }
	if (strpos($sql, 'FROM whatsapp_inbox') !== false) { return $GLOBALS['earlier'] ? array(5, 6) : array(); }
	return array();
}
function db_items($sql) {
	if (preg_match("/user\.user_id IN \((\d+)\)/", $sql, $m)) { return array(array('id' => (int) $m[1], 'role' => array(1 => 0, 2 => 2, 3 => 3)[(int) $m[1]], 'manage_ecommerce' => 'yes', 'manage_forms' => 'yes', 'manage_contacts' => '')); }
	if (strpos($sql, 'FROM notifications') === false) { return array(); } $GLOBALS['asked'][] = $sql; return $GLOBALS['earlier'];
}
require PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php';
require PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php';
foreach ($earlier as $i => $row) { $earlier[$i] = array('id' => $row[0], 'timestamp' => time() - $row[1], 'readed' => 0); }
pg_whatsapp_inbox_wake(90, 7, array('kind' => $kind, 'from' => '905321234567', 'from_user_id' => ''));
echo json_encode(array('queued' => $queued, 'marked' => $marked, 'asked' => $asked));
PHP
	);
}

function test_customer_message_wakes_device_whatsapp()
{
	$first = customer_message_wakes_device_test_whatsapp(array(), array());

	if ($first === null) {
		return;
	}

	pg_assert_same('', (string) ($first['error'] ?? ''), 'runs');
	pg_assert_same(array('1 notification 90', '2 notification 90'), $first['queued'] ?? null, 'whoever sees the bell row');
	pg_assert_same(array(), $first['marked'] ?? null, 'not marked');

	$burst = customer_message_wakes_device_test_whatsapp(array(array(80, 50), array(81, 20)), array());
	pg_assert_same(array(), $burst['queued'] ?? null, 'a burst');
	pg_assert_contains("send_to <> 'bell-only'", (string) ($burst['asked'][0] ?? ''), 'a row that woke nobody does not count');

	$later = customer_message_wakes_device_test_whatsapp(array(array(80, 3700), array(81, 3650)), array());
	pg_assert_same(array('1 notification 90', '2 notification 90'), $later['queued'] ?? null, 'after an hour');

	$read = customer_message_wakes_device_test_whatsapp(array(array(80, 300)), array(2 => array(80)));
	pg_assert_same(array('2 notification 90'), $read['queued'] ?? null, 'only the one who read the earlier message');

	$quiet = customer_message_wakes_device_test_whatsapp(array(), array(), 'reaction');
	pg_assert_same(array(), $quiet['queued'] ?? null, 'a reaction wakes nobody');
	pg_assert_same(array(array('bell-only', 90)), $quiet['marked'] ?? null, 'and is marked');
}

// ws_notify() for a guest's message on a fake inbox of one line, written
// $age seconds ago, then called $times times. $seen: the person has the
// Workspace open. $taken: another message sent the line a moment before;
// $read_between: the person read it between the two looks.
function customer_message_wakes_device_test_guest($age, $times = 1, $more = array())
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$run = ' . var_export($more + array('age' => $age, 'times' => $times, 'seen' => false, 'read' => false, 'read_between' => false, 'kind' => 'guest_message'), true) . ';
' . <<<'PHP'
class db { public static $con = null; }
$line = array('id' => 40, 'user_id' => 7, 'kind' => $run['kind'], 'channel_id' => 3, 'read_at' => $run['read'] ? 5 : 0, 'created_at' => time() - $run['age']);
$written = 0;
$queued = array();
$touched = 0;
function escape($text) { return addslashes((string) $text); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has() { return false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function fake_affected() { return $GLOBALS['touched']; }
function fake_id() { return 40 + $GLOBALS['written']; }
function db_value($sql) {
	global $line, $run;
	if (strpos($sql, 'information_schema') !== false) { return (strpos($sql, "'push_") !== false) ? 1 : 0; }
	if (strpos($sql, 'user_online_timestamp') !== false) { return $run['seen'] ? time() : 0; }
	if (strpos($sql, 'SELECT id FROM ws_inbox') !== false) {
		$found = $line['read_at'] ? 0 : $line['id'];
		if ($run['read_between']) { $line['read_at'] = time(); }
		return $found;
	}
	if (strpos($sql, 'SELECT read_at FROM ws_inbox') !== false) { return $line['read_at']; }
	return 0;
}
function db_item($sql) { return (strpos($sql, 'FROM ws_inbox') !== false) ? $GLOBALS['line'] : null; }
function db_items($sql) { return array(); }
function db_values($sql) { return array(); }
function db($sql) {
	global $line, $written, $queued, $touched;
	if (strpos($sql, 'UPDATE ws_inbox SET created_at') !== false) {
		$due = !preg_match("/created_at <= '(\d+)'/", $sql, $m) || ($line['created_at'] <= (int) $m[1]);
		$touched = ($due && !$line['read_at']) ? 1 : 0;
		if ($touched) { $line['created_at'] = time(); }
	} elseif (strpos($sql, 'INSERT INTO ws_inbox') !== false) {
		$written++;
		$line = array('id' => 40 + $written, 'read_at' => 0, 'created_at' => time()) + $line;
	} elseif (preg_match("/INSERT INTO push_queue.*?VALUES \(\s*'(\d+)',\s*'(\w+)',\s*'(\d+)',\s*'(\d+)',\s*'(\d+)'/s", $sql, $m)) {
		$queued[] = $m[3] . ' +' . ($m[4] - $m[5]);
	}
	return true;
}
$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');
eval('?>' . str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)'), array('fake_affected()', 'fake_id()'), $source));
$ids = array();
for ($i = 0; $i < $run['times']; $i++) { $ids[] = ws_notify(7, $run['kind'], array('channel_id' => 3)); }
echo json_encode(array('ids' => $ids, 'written' => $written, 'queued' => $queued, 'moved' => (time() - $line['created_at']) < 60));
PHP
	);
}

function test_customer_message_wakes_device_guest()
{
	$burst = customer_message_wakes_device_test_guest(3000, 3);

	if ($burst === null) {
		return;
	}

	pg_assert_same('', (string) ($burst['error'] ?? ''), 'runs');
	pg_assert_same(array('ids' => array(40, 40, 40), 'written' => 0, 'queued' => array(), 'moved' => false), $burst, 'inside the hour: one line, nobody woken');

	pg_assert_same(array('ids' => array(40, 40, 40), 'written' => 0, 'queued' => array('40 +0'), 'moved' => true),
		customer_message_wakes_device_test_guest(3700, 3), 'an hour later: the same line sent again once, however many messages come');

	pg_assert_same(array('40 +60'), customer_message_wakes_device_test_guest(3700, 1, array('seen' => true))['queued'] ?? null, 'the Workspace open: the chat\'s minute');

	pg_assert_same(array('ids' => array(41), 'written' => 1, 'queued' => array('41 +0'), 'moved' => true),
		customer_message_wakes_device_test_guest(300, 1, array('read' => true)), 'read meanwhile: a new line');
	pg_assert_same(array('ids' => array(41), 'written' => 1, 'queued' => array('41 +0'), 'moved' => true),
		customer_message_wakes_device_test_guest(3700, 1, array('read_between' => true)), 'read at that moment: a new line');

	pg_assert_same(array(), customer_message_wakes_device_test_guest(90000, 1, array('kind' => 'mention'))['queued'] ?? null, 'another kind stays one line');
}

function test_customer_message_wakes_device_guest_line_counts()
{
	pg_assert_same('Is it ready?', ws_inbox_guest_body("Is it\n ready?", 1), 'one message');
	pg_assert_same('Is it ready?', ws_inbox_guest_body('Is it ready?', 0), 'a line already read');
	pg_assert_same('3 new messages: Is it ready?', ws_inbox_guest_body('Is it ready?', 3), 'three wait');
	pg_assert_same('99+ new messages: Is it ready?', ws_inbox_guest_body('Is it ready?', 100), 'counted to a hundred');
}

// A message of a conversation has no bell row of its own: the conversation
// tells its people (mail_notice.php).
function test_customer_message_wakes_device_not_beside_a_conversation()
{
	foreach (array('stored', 'held', 'duplicate') as $status) {
		pg_assert_true(pg_whatsapp_inbox_in_conversation(array('status' => $status)), $status);
	}

	pg_assert_false(pg_whatsapp_inbox_in_conversation(null), 'the Workspace off, or no channel chosen');
	pg_assert_false(pg_whatsapp_inbox_in_conversation(array('status' => 'refused')), 'no number, or the channel is archived');

	$receive = pg_test_function_source('pg_whatsapp_inbox_receive');
	$asked = strpos($receive, 'if (!pg_whatsapp_inbox_in_conversation(pg_whatsapp_inbox_to_channel(');
	pg_assert_true(($asked !== false) && ($asked < strpos($receive, 'create_notification(')), 'the conversation first, then the row it did not make needless');
}
