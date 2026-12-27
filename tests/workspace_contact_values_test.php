<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact values an assistant is not told where others read its
 * answer (includes/workspace/contact_values.php): the one list of their
 * fields, a proposal's reply, and a reading with a guest among the readers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

/** What a script returns over the records of change_form_reply_run.php; null where SQLite is missing. */
function _test_contact_values($script)
{
	$script = '
		$say = function ($channel, $change, $place = array()) {
			$state = array("messages" => array(), "seen" => array("form:70", "contact:30", "contact:32"));
			$told = ws_ai_propose_change($place + array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0), $state, $change);
			return $told + array("kept" => $state["messages"]);
		};
		$contact = array("type" => "contact", "action" => "update", "id" => 30, "fields" => array("email" => "new@example.com", "first_name" => "Eda"));
		' . $script;
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

function test_contact_values_of_a_contact_stay_on_the_card()
{
	$out = _test_contact_values('
		return array("own" => $say(4, $contact), "channel" => $say(3, $contact), "talk of another" => $say(5, $contact),
			"task" => $say(4, $contact, array("task_id" => 9)), "job" => $say(4, $contact, array("assist_job_id" => 6)));');

	if ($out === null) {
		return;
	}

	$own = array_column($out['own']['card'], null, 'field');
	pg_assert_same(array('c@example.com', 'new@example.com'), array($own['email']['from'], $own['email']['to']), 'the person alone reads both');
	pg_assert_same(false, strpos($out['own']['words'], 'Others read'));
	unset($out['own']);

	foreach ($out as $place => $told) {
		pg_assert_same(true, $told['ok'] ?? null, $place . ': ' . json_encode($told));
		pg_assert_same(array(array('field' => 'email', 'label' => 'Email'), array('field' => 'first_name', 'label' => 'First Name', 'from' => 'Ada', 'to' => 'Eda')), $told['card'], $place);
		pg_assert_same(false, strpos(json_encode($told), 'example.com'), $place . ': neither the old value nor the new one');
		pg_assert_contains('the card shows the value', $told['words'], $place);
	}
}

function test_contact_values_of_a_submission_stay_on_the_card()
{
	$out = _test_contact_values('
		t_db("INSERT INTO form_fields (id, page_id, name, label, type, contact_field) VALUES (3, 7, \'reach\', \'Where we find you\', \'text box\', \'mobile_phone\'), (4, 7, \'more\', \'Anything else\', \'text area\', \'\'), (5, 7, \'colour\', \'Colour\', \'text box\', \'\')");
		t_db("INSERT INTO form_data (form_id, form_field_id, data) VALUES (70, 3, \'5550001\'), (70, 4, \'call +90 532 000 00 01\')");
		$change = array("type" => "form", "action" => "update", "id" => 70, "fields" => array("answers" => array("email" => "new@example.com", "reach" => "5550002", "more" => "nothing", "colour" => "Red")));
		return array("own" => $say(4, $change), "channel" => $say(3, $change));');

	if ($out === null) {
		return;
	}

	$own = json_encode($out['own']);
	$told = json_encode($out['channel']);

	foreach (array('c@example.com', 'new@example.com', '5550001', '5550002', '532 000') as $value) {
		pg_assert_contains($value, $own);
		pg_assert_same(false, strpos($told, $value), $value);
	}

	pg_assert_same(array('E-mail', 'Where we find you', 'Anything else', 'Colour'), array_column($out['channel']['card'], 'label'), 'every field that changes is named');
	pg_assert_same(array('field' => 'answers', 'label' => 'Colour', 'from' => '(empty)', 'to' => 'Red'), $out['channel']['card'][3]);
}

function test_contact_values_of_a_chain_stay_on_the_card()
{
	$out = _test_contact_values('
		$chain = array("chain" => array($contact, array("type" => "contact", "action" => "update", "id" => 30, "fields" => array("phone" => "5550009"))));
		return array("own" => $say(4, $chain), "channel" => $say(3, $chain));');

	if ($out === null) {
		return;
	}

	pg_assert_contains('5550009', json_encode($out['own']));
	pg_assert_same(true, $out['channel']['ok'] ?? null, json_encode($out['channel']));
	pg_assert_same(false, strpos(json_encode($out['channel']), '@'));
	pg_assert_same(false, strpos(json_encode($out['channel']), '5550009'));
	pg_assert_contains('"field":"email","label":"Email"}', json_encode($out['channel']['card']));
}

function test_contact_values_of_a_bulk_change_stay_on_the_card()
{
	$sample = array(array('id' => 30, 'label' => 'Ada', 'from' => 'c@example.com', 'to' => 'c@example.org'), array('id' => 32, 'label' => '+90 532 000 00 01', 'from' => '', 'to' => 'x@example.org'));
	$bulk = array('type' => 'contact', 'action' => 'update');
	$own = ws_change_bulk_told($bulk, array('field' => 'email'), $sample);
	$told = ws_change_bulk_told($bulk, array('field' => 'email'), $sample, true);
	pg_assert_same(array('name' => 'Ada', 'from' => 'c@example.com', 'to' => 'c@example.org'), $own['card']['first'][0]);
	pg_assert_same(array('fields' => array(array('field' => 'email', 'label' => 'Email')), 'first' => array(array('name' => 'Ada'), array('name' => '#32'))), $told['card']);
	pg_assert_contains('the card shows the value', $told['words']);

	$told = ws_change_bulk_told($bulk, array('field' => 'company'), array(array('id' => 30, 'label' => 'c@example.com', 'from' => 'A', 'to' => 'B')), true);
	pg_assert_same(array(array('name' => '#30', 'from' => 'A', 'to' => 'B')), $told['card']['first'], 'another field keeps its values');
	pg_assert_contains('ws_change_told_to_others($row)', pg_test_function_source('ws_ai_propose_bulk'));
}

/* ---- A guest among the readers ---- */

function test_contact_values_are_read_by_the_team_and_not_by_a_guest()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		$read = array("tag" => "<#contact:30>", "name" => "Ada", "about" => "c@example.com", "status" => "", "fields" => array("first_name" => "Ada", "email" => "c@example.com", "phone" => "5550001", "home_city" => "Izmir", "description" => "Call 0532 000 00 01 after 2026-12-27"));
		$form = array("tag" => "<#form:70>", "name" => "Repair request", "about" => "", "fields" => array("complete" => true, "answers" => array("topic" => "Broken", "email" => "c@example.com")));
		$found = array("results" => array(array("tag" => "<#contact:30>", "name" => "c@example.com", "about" => "", "details" => array("email" => "c@example.com", "company" => "X"))), "count" => 1, "note" => "Read it.");
		foreach (array("team" => 3, "own" => 4, "guest" => 6) as $who => $channel) {
			$row = array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0);
			$out[$who] = array("read" => ws_contact_values_read($row, "read_record", $read), "form" => ws_contact_values_read($row, "read_record", $form), "found" => ws_contact_values_read($row, "search_records", $found));
		}
		$out["same"] = array("read" => $read, "form" => $form, "found" => $found);
		$out["unstored"] = ws_contact_values_read(array("id" => 0) + $row, "read_record", $read) === $read;
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same($out['same'], $out['team'], 'the team is read as before');
	pg_assert_same($out['same'], $out['own']);
	pg_assert_true($out['unstored']);
	$guest = $out['guest'];
	pg_assert_same(false, strpos(json_encode($guest), '@'));
	pg_assert_same(array('first_name' => 'Ada', 'description' => 'Call … after 2026-12-27'), $guest['read']['fields']);
	pg_assert_same(array('topic' => 'Broken'), $guest['form']['fields']['answers']);
	pg_assert_same(array('company' => 'X'), $guest['found']['results'][0]['details']);
	pg_assert_contains('Read it. Somebody outside the team', $guest['found']['note']);
}

function test_contact_values_are_left_out_on_every_road_of_a_reading()
{
	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_permission_tool_run'), 'ws_contact_values_read($row, $name, ws_ai_tool_run('));

	foreach (array('ws_api_claude_record', 'ws_assist_start', 'ws_assist_followup_brief') as $function) {
		pg_assert_contains("ws_contact_values_read(\$row, 'read_record'", pg_test_function_source($function), $function);
	}

	pg_assert_contains('End the answer with this sentence', pg_test_function_source('ws_contact_values_read'));
	pg_assert_same(4, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'), "\$changes['rows'], false, ws_change_told_to_others(\$row))"));
}

function test_contact_values_out_of_other_kinds()
{
	$row = ws_contact_values_out(array('type' => 'table_row', 'id' => 4, 'number' => '#4', 'cells' => array('Name' => 'Ada', 'Telefon' => '5550001', 'Notes' => 'mail c@example.com', 'Total' => '125000')));
	pg_assert_same(array('Name' => 'Ada', 'Notes' => 'mail …', 'Total' => '125000'), $row['cells']);
	$subscription = ws_contact_values_out(array('results' => array(array('type' => 'subscription', 'id' => 5, 'customer' => 'Ada', 'customer_email' => 'c@example.com', 'delivery_address' => 'X'))));
	pg_assert_same(array('type' => 'subscription', 'id' => 5, 'customer' => 'Ada'), $subscription['results'][0]);
	$page = array('tag' => '<#page:7>', 'name' => 'Contact us', 'about' => '', 'fields' => array('content' => 'Write to info@example.com', 'address' => 'contact-us'));
	pg_assert_same($page, ws_contact_values_out($page), 'a page is what every visitor reads');
	$order = ws_contact_values_out(array('tag' => '<#order:5>', 'name' => 'Order 1000000001', 'fields' => array('notes' => 'c@example.com', 'tracking_numbers' => '1234567890123')));
	pg_assert_same(array('notes' => '…', 'tracking_numbers' => '1234567890123'), $order['fields']);
}

/* ---- What a contact value looks like, and the list ---- */

function test_contact_value_in_a_text()
{
	foreach (array('a@b.co', 'x a.b+c@example.com.tr.', '+90 532 000 00 01', '0532 000 00 01', '(0212) 000-0000', '5320000001', 'TR33 0006 1005 1978 6457 8413 26', '10000000146') as $text) {
		pg_assert_true(ws_contact_value_in($text), $text);
	}

	foreach (array('', 'Ada', '2026-12-27 10:33', '27.12.2026', '27/12/2026 14', '1234567', '125.000,50', 'A-1000', '#120', '@ada', '10:33') as $text) {
		pg_assert_same(false, ws_contact_value_in($text), $text);
	}

	foreach (array('E-posta adresiniz', 'E-MAİL', 'mobile_phone', 'Cep Telefonu', 'TC Kimlik No', 'Vergi No', 'IBAN', 'Teslimat adresi', 'Zip Code', 'business_city') as $name) {
		pg_assert_true(ws_contact_value_called($name), $name);
	}

	foreach (array('Topic', 'Message', 'First Name', 'company', 'Colour', 'Quantity', 'hotel', 'capacity') as $name) {
		pg_assert_same(false, ws_contact_value_called($name), $name);
	}
}

// A field named like a contact value is on the list, or here with why not.
function test_contact_value_fields_hold_every_such_field_of_the_catalogue()
{
	$not = array(
		// The name of a page or a catalogue entry in its URL.
		'product.address', 'product_new.address', 'product_group.address', 'page.address',
		// The words of a mail the shop sends, the same for every buyer.
		'product.gift_card_email_subject', 'product.gift_card_email_body',
		// A rule over an area of the map, and a code of the tax law.
		'ship_date_adjustment.zip_code_prefix', 'tax.vat_exemption_code',
	);
	$words = array_map(function ($name) { return substr($name, strpos($name, '.') + 1); }, $not);
	$listed = array_unique(array_merge(...array_values(ws_contact_value_fields())));
	$missing = array();

	foreach (ws_change_types() as $type => $kind) {
		foreach (array('fields', 'create', 'update', 'reply', 'contact') as $part) {
			foreach ((array) ($kind[$part] ?? array()) as $name => $field) {
				if (is_array($field) && _test_contact_value_field($name, $field[0], $field[3] ?? '') && !ws_contact_value_listed($type, $name) && !in_array($type . '.' . $name, $not, true)) {
					$missing[] = $type . '.' . $name . ' (' . $field[0] . ')';
				}
			}
		}
	}

	pg_assert_same('', implode(', ', array_unique($missing)));

	// The kinds of a module that is off here, by the lines that write them.
	$found = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		preg_match_all("/^\s*'(\w+)'\s*=> array\('([a-z_]+)', .*?lang\(.*?\), '(\w*)'/m", (string) file_get_contents($file), $lines, PREG_SET_ORDER);

		foreach ($lines as $line) {
			if (_test_contact_value_field($line[1], $line[2], $line[3])) {
				$found++;

				if (!in_array($line[1], $listed, true) && !in_array($line[1], $words, true)) {
					$missing[] = basename($file) . ' ' . $line[1];
				}
			}
		}
	}

	pg_assert_true($found > 40, 'the lines are found: ' . $found);
	pg_assert_same('', implode(', ', array_unique($missing)));
}

/** Whether a field of the catalogue holds a contact value by its type, key or column. */
function _test_contact_value_field($name, $type, $column)
{
	if ($type === 'email') {
		return true;
	}

	return in_array($type, array('text', 'long', 'code', 'address'), true) && (ws_contact_value_called($name) || ws_contact_value_called(trim((string) $column, '_')));
}
