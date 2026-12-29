<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an erasure in the Workspace (includes/fn/privacy_workspace_names.php):
 * a name the software wrote is replaced, one that was typed stays and is
 * listed, a conversation stays whole; and for the guest sessions the job
 * deletes (ws_guest_sessions_past_sql()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_workspace_names.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');

// The product's functions over a database made of these rows.
function privacy_workspace_names_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_wsnames_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_workspace_names_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

function privacy_workspace_names_test_channel($id, $name, $kind = 'private', $contact = 7, $type = 'contact', $customer = 7)
{
	return array('id' => $id, 'name' => $name, 'kind' => $kind, 'topic' => '', 'contact_id' => $contact, 'customer_type' => $type, 'customer_id' => $customer);
}

function test_privacy_workspace_channel_name_the_software_made()
{
	$name = function ($old, $kind = 'private', $guests = array()) {
		return pg_privacy_ws_channel_name(array('name' => $old, 'kind' => $kind), array('Ada Deniz', 'ada@example.com'), $guests, 'X');
	};

	pg_assert_same('X', $name('Ada Deniz'));
	pg_assert_same('X', $name('ADA deniz (2)'), 'numbered');
	pg_assert_same('X', $name('ada@example.com'), 'a contact without a name');
	pg_assert_same('', $name('Ada Deniz - VIP'), 'typed by staff');
	pg_assert_same('', $name('Ada Deniz shop'), 'typed by staff');
	pg_assert_same('', $name('Orders'));
	pg_assert_same('Guest · X · Order', $name('Guest · Ada Deniz · Order', 'guest', array('Ada Deniz')));
	pg_assert_same('Guest · X', $name('Guest · Ada', 'guest', array('Ada')), 'the guest\'s own name');
	pg_assert_same('', $name('Guest · Mert Kaya · Order', 'guest', array()), 'somebody else\'s room');
}

function test_privacy_workspace_is_name_only_whole()
{
	pg_assert_true(pg_privacy_ws_is_name(' ada  DENİZ ', array('Ada Deniz')));
	pg_assert_false(pg_privacy_ws_is_name('Ada Deniz Ltd', array('Ada Deniz')));
	pg_assert_false(pg_privacy_ws_is_name('Ada', array()));
}

function test_privacy_workspace_names_replaced_and_kept()
{
	$out = privacy_workspace_names_test_run(array(
		'scope' => array('names' => array('Ada Deniz'), 'contact_ids' => array(7), 'user_ids' => array(9), 'account_ids' => array(5)),
		'tables' => array(
			'contacts' => array(array('id' => 7, 'first_name' => 'Ada', 'last_name' => 'Deniz', 'company' => '', 'email_address' => '', 'business_country' => '')),
			'ws_channels' => array(
				privacy_workspace_names_test_channel(1, 'Ada Deniz'),
				privacy_workspace_names_test_channel(2, 'Ada Deniz (2)', 'private', 0, 'user_account', 9),
				privacy_workspace_names_test_channel(3, 'Ada Deniz - VIP', 'private', 0, 'erp_account', 5),
				privacy_workspace_names_test_channel(4, 'Guest · Ada Deniz · Order', 'guest'),
				privacy_workspace_names_test_channel(5, 'Ada Deniz', 'private', 8, 'contact', 8),
				privacy_workspace_names_test_channel(6, 'Orders', 'private', 7, 'contact', 8),
			),
			'ws_guests' => array(array('id' => 1, 'channel_id' => 4, 'name' => 'Ada Deniz'), array('id' => 2, 'channel_id' => 4, 'name' => 'Mert Kaya'), array('id' => 3, 'channel_id' => 5, 'name' => 'Ada Deniz')),
			'ws_messages' => array(
				array('id' => 1, 'channel_id' => 4, 'sender_kind' => 'system', 'body' => 'Ada Deniz joined'),
				array('id' => 2, 'channel_id' => 4, 'sender_kind' => 'user', 'body' => 'Ada Deniz called'),
				array('id' => 3, 'channel_id' => 5, 'sender_kind' => 'system', 'body' => 'Ada Deniz joined'),
			),
		),
	));

	pg_assert_same(array('Deleted customer', 'Deleted customer (2)', 'Ada Deniz - VIP', 'Guest · Deleted customer · Order', 'Ada Deniz', 'Orders'), array_column($out['channels'], 'name'));
	pg_assert_same(array(0, 0, 0, 0, 8, 0), array_map('intval', array_column($out['channels'], 'contact_id')), 'a namesake\'s channel keeps its tie');
	pg_assert_same(array('', '', 'erp_account', '', 'contact', 'contact'), array_column($out['channels'], 'customer_type'), 'the current account stays, another customer too');
	pg_assert_same(array('Deleted customer joined', 'Ada Deniz called', 'Ada Deniz joined'), $out['lines']);
	pg_assert_same(array(1), $out['scope']['ws_guest_ids']);
	pg_assert_same(array(1, 2), $out['scope']['ws_room_guest_ids'], 'the sessions of the whole room go');
	pg_assert_same(array(1, 2, 4), $out['scope']['ws_named_channel_ids'], 'the typed name is listed');
}

// A line another section emptied after the names were read is not filled again.
function test_privacy_workspace_line_is_replaced_as_it_stands()
{
	$out = privacy_workspace_names_test_run(array(
		'scope' => array('names' => array('Ada Deniz'), 'contact_ids' => array(7)),
		'tables' => array(
			'ws_channels' => array(privacy_workspace_names_test_channel(1, 'Orders')),
			'ws_messages' => array(
				array('id' => 1, 'channel_id' => 1, 'sender_kind' => 'system', 'body' => 'Phone of Ada Deniz: 123'),
				array('id' => 2, 'channel_id' => 1, 'sender_kind' => 'system', 'body' => 'Ada Deniz joined'),
			),
		),
		'later' => array(1 => 'A contact was changed'),
	));

	pg_assert_same(array('A contact was changed', 'Deleted customer joined'), $out['lines']);
}

// The first run cleared the room's tie and stopped before the guest.
function test_privacy_workspace_names_of_an_erasure_finished_later()
{
	$out = privacy_workspace_names_test_run(array(
		'scope' => array('names' => array('Ada Deniz'), 'contact_ids' => array(7), 'ws_guest_ids' => array(1), 'ws_room_guest_ids' => array(1), 'ws_channel_ids' => array(4), 'ws_room_ids' => array(4)),
		'tables' => array(
			'ws_channels' => array(privacy_workspace_names_test_channel(4, 'Guest · Deleted customer · Order', 'guest', 0, '', 0), privacy_workspace_names_test_channel(1, 'Ada Deniz')),
			'ws_guests' => array(array('id' => 1, 'channel_id' => 4, 'name' => 'Ada Deniz')),
		),
	));

	pg_assert_same(array(1), $out['scope']['ws_guest_ids'], 'the guest is still found');
	pg_assert_same(array(4, 1), $out['scope']['ws_channel_ids']);
	pg_assert_same(array(4, 1), $out['scope']['ws_room_ids'], 'the room is still listed as theirs');
	pg_assert_same(array('Deleted customer', 'Guest · Deleted customer · Order'), array_column($out['channels'], 'name'));
}

// One rule for the three: the conversation stays with name, address or
// number and text; of WhatsApp only the raw row goes.
function test_privacy_workspace_conversations_stay()
{
	$rows = array(
		array('id' => 1, 'contact_id' => 7, 'user_id' => 0, 'customer_email' => 'ada@example.com', 'customer_phone' => '', 'customer_name' => 'Ada Deniz'),
		array('id' => 2, 'contact_id' => 7, 'user_id' => 0, 'customer_email' => '', 'customer_phone' => '+905550001122', 'customer_name' => 'Ada Deniz'),
		array('id' => 3, 'contact_id' => 8, 'user_id' => 0, 'customer_email' => 'mert@example.com', 'customer_phone' => '', 'customer_name' => 'Mert Kaya'),
	);
	$out = privacy_workspace_names_test_run(array('scope' => array('names' => array('Ada Deniz'), 'contact_ids' => array(7)), 'tables' => array('ws_mail_conversations' => $rows)));

	pg_assert_same(2, $out['scope']['ws_conversations'], 'the screen says so');
	pg_assert_same(array('Ada Deniz', 'Ada Deniz', 'Mert Kaya'), array_column($out['conversations'], 'customer_name'));
	pg_assert_same('+905550001122', $out['conversations'][1]['customer_phone']);

	$tables = array();

	foreach (pg_privacy_erase_tables() as $key => $entry) {
		$tables[isset($entry['table']) ? $entry['table'] : $key] = $entry['action'];
	}

	pg_assert_same('delete', $tables['whatsapp_inbox']);
	pg_assert_false(isset($tables['ws_mail_items']), 'a mail alone is no entry');
	pg_assert_same(array('id' => 'mail_conversation_ids'), pg_privacy_erase_tables()['ws_mail_conversations']['find'], 'a conversation goes by the retention rule only');
	pg_assert_false(strpos(pg_test_function_source('pg_privacy_erase_scope'), 'mail_conversation_ids') !== false, 'an erasure names none');
}

function test_privacy_workspace_kinds_are_tables_with_a_label()
{
	foreach (pg_privacy_ws_names_left_kinds(array()) as $kind => $spec) {
		foreach (array('label', 'table', 'texts', 'tied', 'url', 'area') as $key) {
			pg_assert_true(isset($spec[$key]), $kind . ' has ' . $key);
		}
	}
}

// A register kept as a Data table holds the name, the address and the number
// as typed cells: no id ties them to the person, so they are listed.
function test_privacy_workspace_lists_the_typed_rows_of_data_tables()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');

	$kinds = pg_privacy_ws_names_left_kinds(array('plain_emails' => array('ayla@example.test'), 'phones' => array('905321112233')));

	foreach (array('ws_table_rows' => 'ws_wtable_rows', 'ws_table_bin' => 'ws_wtable_row_bin') as $kind => $table) {
		pg_assert_true(isset($kinds[$kind]), $kind);
		pg_assert_same(array($table, array('cells'), 'table_id', 'workspace_wtables.php?id='), array($kinds[$kind]['table'], $kinds[$kind]['texts'], $kinds[$kind]['ref'], $kinds[$kind]['url']));

		$also = pg_privacy_names_left_also($kinds[$kind]['also'], $kinds[$kind]['texts']);
		pg_assert_true($also['stands'](array('id' => 7, 'cells' => '{"1":"00012","7":"ayla@example.test"}')), 'the address in a cell');
		pg_assert_true($also['stands'](array('id' => 7, 'cells' => '{"1":"00012","8":"05321112233"}')), 'the number in a cell');
		pg_assert_true(!$also['stands'](array('id' => 8, 'cells' => '{"1":"00013","7":"kayla@example.test"}')), 'somebody else\'s row');
	}
}

// "Call ayla@example.test back, 0532 ..." names nobody: a task, a message or a
// note of a task that holds the address or the number is listed as well.
function test_privacy_workspace_texts_are_read_for_the_address_and_the_number()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');

	$kinds = pg_privacy_ws_names_left_kinds(array('plain_emails' => array('ayla@example.test'), 'phones' => array('905321112233')));

	foreach (array('ws_channels', 'ws_messages', 'ws_forwards', 'ws_voice', 'ws_ai', 'ws_mcp', 'ws_tasks', 'ws_task_notes', 'ws_channel_memory') as $kind) {
		$text = $kinds[$kind]['texts'][0];
		$also = pg_privacy_names_left_also($kinds[$kind]['also'] ?? array('emails' => array(), 'usernames' => array(), 'column' => 'id'), array($text));
		$row = array('id' => 7, 'title' => '');

		pg_assert_contains($text . " LIKE '%ayla@example.test%'", $also['where'], $kind);
		pg_assert_true($also['stands'](array($text => 'Call ayla@example.test back') + $row), $kind . ': the address');
		pg_assert_true($also['stands'](array($text => 'Call back 0532 111 22 33') + $row), $kind . ': the number');
		pg_assert_true(!$also['stands'](array($text => 'Call kayla@example.test back') + $row), $kind . ': another address');
	}

	pg_assert_true(!isset($kinds['ws_guests']['also']), 'a guest is listed by the whole name alone');
}

function test_workspace_guest_sessions_go_thirty_days_after_the_end()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

	$now = 1800000000;
	$day = 86400;
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('CREATE TABLE ws_guest_sessions (id INTEGER, ended_at INTEGER, expires_at INTEGER, last_seen_at INTEGER)');

	foreach (array(
		array(1, $now - 31 * $day, 0, $now),
		array(2, $now - 29 * $day, 0, $now),
		array(3, 0, $now - 31 * $day, 0),
		array(4, 0, $now + $day, 0),
		array(5, 0, 0, $now - 61 * $day),
		array(6, 0, 0, $now - 59 * $day),
	) as $row) {
		$pdo->exec('INSERT INTO ws_guest_sessions VALUES (' . implode(', ', $row) . ')');
	}

	// SQLite compares a number with text as text, MySQL as a number.
	$sql = preg_replace("/'(-?\\d+)'/", '$1', ws_guest_sessions_past_sql($now));
	pg_assert_same(array(1, 3, 5), array_map('intval', $pdo->query('SELECT id FROM ws_guest_sessions WHERE ' . $sql . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
}
