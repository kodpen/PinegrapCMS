<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A proposed change names a contact by its number, which another person may
 * have by the time the card is read or its Apply pressed: the number it
 * writes is asked with the proposal's day, the one it writes over with the
 * record's own (ws_change_contacts_meant(), ws_change_contact_of_day()).
 * Contact 30 has a number given again at 500, contact 32 one given once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** What a script over the invented site returns; null without SQLite. */
function _test_contact_since_change($script)
{
	$scene = '
		$GLOBALS["has"] = array_merge($GLOBALS["has"], array("audit_log", "audit_log.after_json", "ws_events", "ws_events.contact_id"));
		foreach (array("label TEXT DEFAULT \'\'", "before_json TEXT", "created_at INTEGER DEFAULT 0") as $column) { t_db("ALTER TABLE audit_log ADD COLUMN " . $column); }
		t_db("INSERT INTO audit_log (id, entity_type, entity_id, action, label, before_json, created_at) VALUES (1, \'contact\', 30, \'delete\', \'before@example.com\', \'{}\', 500)");
		$contact = function ($from, $to) { return array(array("name" => "contact_id", "from" => $from, "to" => $to)); };
		$put = function ($type, $action, $record, $fields, $day, $status = "pending", $decided = 0, $chain = 0, $position = 0, $snapshot = "") {
			t_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, status, created_at, decided_at, chain_id, chain_position, snapshot) VALUES (1, 3, 9, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
				array($type, $action, $record, json_encode($fields), $status, $day, $decided, $chain, $position, $snapshot));
			return (int) t_value("SELECT MAX(id) FROM ws_ai_changes");
		};
		$named = function ($id) {
			$viewer = array("member" => true, "role" => 0) + ws_change_viewer_for_id(1);
			foreach (ws_changes_map($viewer, array(9)) as $under) {
				foreach ($under as $card) { if ((int) $card["id"] === $id) { return array_column($card["fields"], null, "name"); } }
			}
			return array();
		};
	';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($scene . $script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got;
}

function test_contact_since_change_card_asks_with_the_day_of_the_proposal()
{
	$got = _test_contact_since_change('
		$out = array();
		foreach (array("before" => array(30, 400, "pending", 0), "after" => array(30, 600, "pending", 0), "once" => array(32, 400, "pending", 0), "applied after" => array(30, 400, "applied", 600), "applied before" => array(30, 400, "applied", 450)) as $what => $one) {
			$row = $named($put("form", "create", 0, $contact(0, $one[0]), $one[1], $one[2], $one[3]))["contact_id"];
			$tie = $named($put("form", "contact", 70, array(array("name" => "contact", "from" => array(), "to" => array($one[0]))), $one[1], $one[2], $one[3]))["contact"];
			$out[$what] = array(strpos(json_encode($row), "Ada") !== false || strpos(json_encode($row), "Cem") !== false, strpos(json_encode($tie), "Ada") !== false || strpos(json_encode($tie), "Cem") !== false);
		}
		return $out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'before' => array(false, false), 'after' => array(true, true), 'once' => array(true, true),
		'applied after' => array(true, true), 'applied before' => array(false, false),
	), $got['out'], 'a new record\'s contact, a tie\'s contact');
}

function test_contact_since_change_card_asks_the_old_value_with_the_records_day()
{
	$got = _test_contact_since_change('
		t_db("CREATE TABLE ws_event_people (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER)");
		t_db("CREATE TABLE ws_events (id INTEGER PRIMARY KEY, kind TEXT DEFAULT \'visit\', scope TEXT DEFAULT \'people\', title TEXT DEFAULT \'Visit\', body TEXT DEFAULT \'\', location TEXT DEFAULT \'\', department_id INTEGER DEFAULT 0, contact_id INTEGER, all_day INTEGER DEFAULT 1, starts_at INTEGER DEFAULT 1000, ends_at INTEGER DEFAULT 1000, created_by INTEGER DEFAULT 1, created_at INTEGER, updated_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0)");
		t_db("INSERT INTO ws_events (id, contact_id, created_at) VALUES (1, 30, 400), (2, 30, 600), (3, 32, 400)");
		$out = array();
		$types = ws_change_types();
		foreach (array(1 => "before", 2 => "after", 3 => "once") as $id => $what) {
			$record = ws_change_record("plan_item", $id);
			$held = (int) $record["contact_id"];
			$row = $named($put("plan_item", "update", $id, $contact($held, 0), 700))["contact_id"];
			$said = ws_change_decision_text($types, "plan_item", "delete", $contact($held, 0), array(), $record, $id, array())["lines"];
			$out[$what] = array((string) $row["from"], strpos(implode($said), "<#contact:" . $held . ">") !== false);
		}
		$gone = $named($put("plan_item", "delete", 99, $contact(30, 0), 700))["contact_id"];
		return $out + array("gone" => (string) $gone["from"]);');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_same(false, strpos($out['before'][0], 'Ada'), 'the card names nobody of today');
	pg_assert_same(false, $out['before'][1], 'nor does the message of a deletion');
	pg_assert_same(array(0, true), array(strpos($out['after'][0], 'Ada'), $out['after'][1]));
	pg_assert_same(array(0, true), array(strpos($out['once'][0], 'Cem'), $out['once'][1]));
	pg_assert_same(false, strpos($out['gone'], 'Ada'), 'a record that is gone tells no day');
}

function test_contact_since_change_an_old_proposal_ties_nobody_of_today()
{
	$got = _test_contact_since_change('
		$new = array(array("name" => "form_id", "from" => 0, "to" => 7), array("name" => "answers", "from" => array(), "to" => array("topic" => "x", "email" => "c@example.com")), array("name" => "contact_id", "from" => 0, "to" => 30));
		$tie = array(array("name" => "contact", "from" => null, "to" => array(30)));
		$viewer = ws_change_viewer_for_id(1);
		$check = function ($type, $action, $record, $fields, $day) use ($put, $viewer) {
			$row = t_item("SELECT * FROM ws_ai_changes WHERE id = " . $put($type, $action, $record, $fields, $day));
			$done = ws_change_apply_record_check($viewer, $row);
			return array($done["stale"] ?? false, $done["error"]);
		};
		$who = array(array("name" => "first_name", "from" => "Ada", "to" => "Eda"));
		$out = array();
		foreach (array("before" => 400, "after" => 600) as $what => $day) {
			$out[$what] = array("new" => $check("form", "create", 0, $new, $day)[0], "tie" => $check("form", "contact", 70, $tie, $day)[0], "contact" => $check("contact", "update", 30, $who, $day)[1]);
			$id = $put("contact", "update", 30, $who, $day);
			$card = cards()[$id];
			$out[$what]["card"] = array(!empty($card["record_gone"]), strpos((string) $card["record_html"], "Ada") !== false);
		}
		$old = $put("form", "contact", 70, $tie, 400);
		return $out + array("pressed" => press($old) === "ok", "status" => status($old), "stored" => (int) t_value("SELECT contact_id FROM forms WHERE id = 70"));');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_same(array(true, true), array($out['before']['new'], $out['before']['tie']), 'refused as a record that changed');
	pg_assert_same(array(false, false), array($out['after']['new'], $out['after']['tie']));
	pg_assert_same(lang('The record is gone.'), $out['before']['contact'], 'the contact it was proposed on is gone');
	pg_assert_same('', $out['after']['contact']);
	pg_assert_same(array(array(true, false), array(false, true)), array($out['before']['card'], $out['after']['card']), 'and its card says so, under no name');
	pg_assert_same(array(false, 'stale', 0), array($out['pressed'], $out['status'], $out['stored']));
}

function test_contact_since_change_every_contact_field_asks()
{
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $path) {
		preg_match_all('/\'(\w+)\'(?:\]\s*=|\s*=>)\s*array\((?:\'ids\', \'contact\'|\'int\', array\([01], 2147483647\), lang\(\'(?:Contact|Customer|For the customer)\'\))/', (string) file_get_contents($path), $parts);

		foreach ($parts[1] as $name) {
			$found[] = basename($path) . ' ' . $name;
		}
	}

	sort($found);
	pg_assert_same(array(
		'ai_content_more_kinds.php add', 'ai_content_more_kinds.php remove', 'ai_plan_kinds.php contact_id', 'ai_store_kinds.php contact_id',
		// The first of these is an ERP account's.
		'changes.php contact', 'changes.php contact_id', 'changes.php contact_id',
	), $found, 'a new field that names a contact stands in ws_change_contact_fields()');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_names.php');
	pg_assert_same(array(array('contact_id'), array('contact_id', 'contact'), array('contact_id'), array('add', 'remove'), array()),
		array_map('ws_change_contact_fields', array('plan_item', 'form', 'cart_quote', 'group_members', 'erp_account')));
}

function test_contact_since_change_chain_is_headed_by_nobody_of_today()
{
	$got = _test_contact_since_change('
		$GLOBALS["has"][] = "orders";
		t_db("CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INTEGER, order_date INTEGER)");
		t_db("INSERT INTO orders VALUES (1, 30, 400), (2, 30, 600), (3, 32, 400)");
		$types = ws_change_types() + array("order" => array("table" => "orders", "hangs" => array("contact" => "contact_id")));
		$types["order"] = array("table" => "orders", "hangs" => array("contact" => "contact_id"));
		$row = function ($type, $id, $day) { return array("record_type" => $type, "record_id" => $id, "status" => "pending", "created_at" => $day, "decided_at" => 0); };
		return array(
			ws_change_chain_about_moved(array($row("order", 2, 600), $row("order", 1, 600)), "contact:30", $types),
			ws_change_chain_about_moved(array($row("order", 2, 600), $row("order", 2, 600)), "contact:30", $types),
			ws_change_chain_about_moved(array($row("order", 2, 400)), "contact:30", $types),
			ws_change_chain_about_moved(array($row("contact", 30, 600), $row("order", 1, 600)), "contact:30", $types),
			ws_change_chain_about_moved(array($row("order", 3, 400)), "contact:32", $types),
			ws_change_chain_about_moved(array($row("order", 1, 400)), "order:1", $types),
		);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, false, false), $got['out'],
		'an older order, newer ones, an old proposal, a step on the contact itself, a number given once, another record');
}
