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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');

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

	foreach (array('read', 'form', 'found') as $read) {
		pg_assert_contains(WS_CONTACT_VALUES_LEFT_OUT, $guest[$read]['note'], $read);
	}
}

function test_contact_values_are_left_out_on_every_road_of_a_reading()
{
	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_permission_tool_asked'), 'ws_contact_values_read($row, $name, ws_ai_tool_run('));

	foreach (array('ws_api_claude_record', 'ws_assist_start', 'ws_assist_followup_brief') as $function) {
		pg_assert_contains("ws_contact_values_read(\$row, 'read_record'", pg_test_function_source($function), $function);
	}

	pg_assert_contains('End the answer with this sentence', pg_test_function_source('ws_contact_values_read'));
	pg_assert_contains('ws_change_cards_fields_told($rows, false, ws_change_told_to_others($row))', pg_test_function_source('ws_api_claude_cards_told'));
	pg_assert_same(4, substr_count(pg_test_function_source('ws_api_claude_answer'), "ws_api_claude_cards_told(\$row, \$changes['rows'])"), 'every reply to an answer');
	pg_assert_same(false, strpos(pg_test_function_source('ws_api_claude_answer'), 'ws_change_cards_fields_told('));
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

/* ---- A waiting card on a road others read ---- */

function test_contact_values_of_a_stored_card_are_told_by_the_kind_of_change()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');
	$rows = array(
		array('name' => 'email', 'from' => 'c@example.com', 'to' => 'new@example.com'),
		array('name' => 'phone', 'from' => '5550001', 'to' => ''),
		array('name' => 'home_city', 'from' => '', 'to' => 'Izmir'),
		array('name' => 'first_name', 'from' => 'Ada', 'to' => 'Eda'),
	);
	pg_assert_same(array(
		array('name' => 'email', 'change' => 'changed'),
		array('name' => 'phone', 'change' => 'emptied'),
		array('name' => 'home_city', 'change' => 'filled'),
		$rows[3],
	), ws_contact_values_card('contact', $rows));

	pg_assert_same(array('first_name' => 'Eda', 'email' => '(filled)', 'phone' => '(emptied)'),
		ws_contact_values_card('contact', array('first_name' => 'Eda', 'email' => 'new@example.com', 'phone' => '')), 'a new record');
	pg_assert_same(array('field' => 'email', 'operation' => 'values', 'values' => array(30 => '(filled)', 32 => '(emptied)')),
		ws_contact_values_card('contact', array('field' => 'email', 'operation' => 'values', 'values' => array(30 => 'x@example.org', 32 => ''))), 'many records');
	$city = array('field' => 'company', 'operation' => 'set', 'value' => 'The shop', 'search' => 'c@example.com');
	pg_assert_same(array_replace($city, array('search' => '…')), ws_contact_values_card('contact', $city), 'the rule names nobody');
	$price = array(array('name' => 'price', 'from' => 100, 'to' => 200));
	pg_assert_same($price, ws_contact_values_card('product', $price), 'any other field stays');

	$told = ws_contact_values_card('form', array(array('name' => 'comment', 'from' => '', 'to' => 'Done', 'seen' => array('to' => 'c@example.com'))));
	pg_assert_same(false, strpos(json_encode($told), '@'), 'where the mail goes');
}

function test_contact_values_never_reach_a_jobs_briefs()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/assist_second.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/assist_answers.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/assist_notes.php");
		$fields = json_encode(array(array("name" => "email", "from" => "c@example.com", "to" => "new@example.com"), array("name" => "first_name", "from" => "Ada", "to" => "Eda")));
		$answers = json_encode(array(array("name" => "answers", "from" => array("topic" => "Old", "email" => "c@example.com"), "to" => array("topic" => "New", "email" => "new@example.com"))));
		foreach (array(array("contact", 30, $fields, "pending"), array("form", 70, $answers, "pending"), array("contact", 30, $fields, "dismissed")) as $one) {
			t_db("INSERT INTO ws_ai_changes (record_type, record_id, fields, reason, status, assist_job_id, decided_by) VALUES (\'" . $one[0] . "\', " . $one[1] . ", \'" . $one[2] . "\', \'wrote to c@example.com\', \'" . $one[3] . "\', 6, 1)");
		}
		$job = array("id" => 6, "config" => json_encode(array("instruction" => "Put the addresses right.")));
		$row = array("id" => 1, "requested_by" => 1, "channel_id" => 3, "task_id" => 0, "assist_job_id" => 6, "agent" => "ai", "message_id" => 9, "note_text" => "Look again");
		$second = ws_assist_second_brief_text(array("note_text" => WS_ASSIST_SECOND_MARK . " #1 #2") + $row, $job, ws_change_viewer_for_id(1), "Give the lines.");
		return array("second" => $second["text"], "waiting" => ws_assist_followup_waiting($row, 6), "dismissed" => ws_assist_notes_dismissed(6));');

	if ($out === null) {
		return;
	}

	foreach ($out as $road => $told) {
		$told = json_encode($told, JSON_UNESCAPED_UNICODE);
		pg_assert_same(false, strpos($told, 'example.com'), $road . ': ' . $told);
		pg_assert_contains('Eda', $told, $road . ': another field is told whole');
		pg_assert_contains('changed', $told, $road);
		pg_assert_contains('email', $told, $road . ': the field is named');
	}

	pg_assert_contains('Put the addresses right.', $out['second']);
	pg_assert_contains('judge it by', $out['second']);
	pg_assert_contains('New', $out['second'], 'a submission\'s other answer');
}

// A card of the person's own talk, and the talk's lines, read from a channel.
function test_contact_values_of_a_talks_card_stay_on_it()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/ai_cards.php");
		$fields = array(array("name" => "email", "from" => "c@example.com", "to" => "new@example.com"), array("name" => "first_name", "from" => "Ada", "to" => "Eda"));
		$change = array("id" => 12, "record_type" => "contact", "action" => "update", "record_id" => 30, "status" => "pending", "reason" => "wrote to c@example.com", "fields" => json_encode($fields));
		$lines = array("lines" => array(array("id" => 4, "at" => "2026-12-27 10:00", "from" => "Ada", "text" => "Call 0532 000 00 01")), "more" => false, "before" => 0);
		foreach (array("team" => 3, "guest" => 6) as $who => $channel) {
			$row = array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0);
			$out[$who] = array(ws_contact_values_read($row, "read_talk", $lines), ws_contact_values_read($row, "read_card", array("card" => array("kind" => "document", "title" => "Letter", "text" => "To c@example.com"))));
		}
		return $out + array("own" => ws_ai_card_change_whole($change), "others" => ws_ai_card_change_whole(ws_ai_card_told($change, true)));');

	if ($out === null) {
		return;
	}

	pg_assert_contains('new@example.com', json_encode($out['own']), 'in the talk itself');
	pg_assert_same(false, strpos(json_encode($out['others']), 'example.com'));
	pg_assert_contains('changed', json_encode($out['others']['rows']));
	pg_assert_contains('Eda', json_encode($out['others']['rows']));
	pg_assert_same('Call 0532 000 00 01', $out['team'][0]['lines'][0]['text']);
	pg_assert_same('Call …', $out['guest'][0]['lines'][0]['text']);
	pg_assert_same('2026-12-27 10:00', $out['guest'][0]['lines'][0]['at']);
	pg_assert_same('To …', $out['guest'][1]['card']['text']);

	pg_assert_contains('ws_change_told_to_others($row)', pg_test_function_source('ws_ai_card_read_for'));

	foreach (array('ws_ai_card_tool_run', 'ws_api_claude_talk_card') as $function) {
		pg_assert_contains('ws_ai_card_read_for($row, ', pg_test_function_source($function), $function);
	}
}

/* ---- The site's records, where somebody outside the team reads the answer ---- */

function test_contact_values_of_a_module_are_not_read_to_a_guest()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
	$told = ws_contact_values_row(array('has_more' => false, 'data' => array(array('id' => 4, 'name' => 'Ada Ltd', 'phone' => '5550001', 'tax_number' => '1234567890',
		'address' => array('line' => 'High St 1', 'city' => 'Izmir'), 'notes' => 'Call 0532 000 00 01', 'balance' => 1200, 'updated_at' => '2026-12-27T10:00:00Z'))));
	pg_assert_same(array('has_more' => false, 'data' => array(array('id' => 4, 'name' => 'Ada Ltd', 'notes' => 'Call …', 'balance' => 1200, 'updated_at' => '2026-12-27T10:00:00Z'))), $told);

	$told = ws_contact_values_row(array('id' => 9, 'order_number' => '1000023', 'customer' => array('first_name' => 'Ada', 'email' => 'c@example.com', 'phone' => '5550001'), 'billing_address' => array('city' => 'Izmir'),
		'delivery_addresses' => array(array('id' => 7, 'line_1' => 'High St 1', 'city' => 'Izmir', 'zip' => '')), 'tax_lines' => array(array('name' => 'VAT', 'amount' => 20)), 'items' => array(array('name' => 'Mug', 'tracking_number' => '123456789012', 'answers' => array(array('name' => 'gift_phone', 'label' => 'Phone', 'value' => '5550002'), array('name' => 'text', 'label' => 'Text', 'value' => 'Hello'))))));
	pg_assert_same(array('id' => 9, 'order_number' => '1000023', 'customer' => array('first_name' => 'Ada'), 'tax_lines' => array(array('name' => 'VAT', 'amount' => 20)),
		'items' => array(array('name' => 'Mug', 'tracking_number' => '123456789012', 'answers' => array(array('name' => 'gift_phone', 'label' => 'Phone'), array('name' => 'text', 'label' => 'Text', 'value' => 'Hello'))))), $told);

	pg_assert_same(array('notes' => '…', 'number' => '05320000001'), ws_contact_values_row(array('notes' => '05320000001', 'number' => '05320000001')), 'one word');
}

// Form records' answers stand in the translation store as well.
function test_contact_values_of_the_translation_store_are_not_read_to_a_guest()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		$text = array("id" => 3, "hash" => str_repeat("4", 40), "format" => "plain", "source_text" => "0532 000 00 01", "text" => "Mail c@example.com", "status" => "machine",
			"where" => array("owner" => "Form A", "owner_type" => "form_records", "field" => "r1:2", "before" => "05320000001", "after" => "c@example.com"), "previous" => array("text" => "05320000001", "translation" => "05320000002"));
		$strings = array("kind" => "translation_strings", "read" => array("data" => array($text)));
		$update = array("kind" => "translation_updates", "read" => array("id" => 8, "total" => 2, "failed_texts" => array(array("hash" => str_repeat("4", 40), "source" => "05320000001", "error" => "no"))));
		foreach (array("team" => 3, "guest" => 6) as $who => $channel) {
			$row = array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0);
			$out[$who] = array(ws_contact_values_read($row, "read_module", $strings), ws_contact_values_read($row, "read_module", $update));
		}
		$out["same"] = array($strings, $update);
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same($out['same'], $out['team'], 'the team is read as before');
	$text = $out['same'][0]['read']['data'][0];
	pg_assert_same(array_replace($text, array('source_text' => '…', 'text' => 'Mail …', 'where' => array_replace($text['where'], array('before' => '…', 'after' => '…')), 'previous' => array('text' => '…', 'translation' => '…'))),
		$out['guest'][0]['read']['data'][0]);
	pg_assert_same(array('id' => 8, 'total' => 2, 'failed_texts' => array(array('hash' => str_repeat('4', 40), 'source' => '…', 'error' => 'no'))), $out['guest'][1]['read']);
}

function test_contact_values_of_a_page_stay_where_a_visitor_opens_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
	$page = array('id' => 7, 'folder_id' => 1, 'draft' => false, 'recycled' => false, 'title' => 'Write to shop@example.com', 'meta_description' => 'Call 0232 000 00 01');
	$closed = array('title' => 'Write to …', 'meta_description' => 'Call …');
	$read = array('data' => array($page, array_replace($page, array('draft' => true)), array_replace($page, array('folder_id' => 2)), array_replace($page, array('recycled' => true))));
	$told = ws_contact_values_open($read, array(1))['data'];
	pg_assert_same($page, $told[0], 'one a visitor opens');

	foreach (array(1, 2, 3) as $i) {
		pg_assert_same(array_replace($read['data'][$i], $closed), $told[$i]);
	}

	pg_assert_same($page, ws_contact_values_open($page, array(1)), 'one page');
	$shop = array('id' => 1, 'enabled' => true, 'short_description' => 'Ask shop@example.com');
	pg_assert_same($shop, ws_contact_values_open($shop, array()), 'a product');
	pg_assert_same('Ask …', ws_contact_values_open(array('enabled' => false) + $shop, array())['short_description']);
}

function test_contact_values_of_a_mailbox_are_its_dates_and_their_count()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		$list = array("conversations" => array(array("id" => 3, "card" => "<#message:8>", "subject" => "Order 12 of Ada", "from" => "c@example.com", "status" => "open", "last_at" => "2026-12-27 10:00")), "count" => 1, "note" => "Read one.");
		$one = array("id" => 3, "subject" => "Order 12 of Ada", "mails" => array(array("id" => 5, "from" => "c@example.com", "to" => "shop@example.com", "at" => "2026-12-26 09:00", "text" => "Ada")), "earlier_left_out" => 2);
		$module = array("kind" => "bookings", "read" => array("data" => array(array("id" => 1, "name" => "Ada", "email" => "c@example.com"))));
		foreach (array("team" => 3, "guest" => 6) as $who => $channel) {
			$row = array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0);
			$out[$who] = array(ws_contact_values_read($row, "list_mail", $list), ws_contact_values_read($row, "read_mail_conversation", $one), ws_contact_values_read($row, "read_module", $module), ws_contact_values_read($row, "read_site", array("kind" => "orders") + $module));
		}
		$out["same"] = array($list, $one, $module, array("kind" => "orders") + $module);
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same($out['same'], $out['team'], 'the team is read as before');
	pg_assert_same(false, strpos(json_encode($out['guest']), '@'));
	list($list, $one, $module, $site) = $out['guest'];

	foreach (array($list, $one, $module, $site) as $told) {
		pg_assert_contains('Somebody outside the team', $told['note']);
		unset($told['note']);
	}

	pg_assert_same(array('mails' => array(array('status' => 'open', 'last_at' => '2026-12-27 10:00')), 'count' => 1), array_diff_key($list, array('note' => 1)));
	pg_assert_same(array('mails' => array(array('at' => '2026-12-26 09:00')), 'count' => 3), array_diff_key($one, array('note' => 1)));
	pg_assert_same(array('data' => array(array('id' => 1, 'name' => 'Ada'))), $module['read']);
	pg_assert_same($module['read'], $site['read']);
}

function test_contact_values_of_a_forms_posts_are_not_read_to_a_guest()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		$post = array("mark" => "Live", "id" => 70, "written" => "2026-12-26 09:00", "url" => "/a-post", "values" => array("topic" => "Broken", "email" => "c@example.com", "telephone" => array("5550001"),
			"body" => array("length" => 40, "opening" => "Write to c@example.com now")));
		$posts = array("home" => "Repairs", "posts" => array($post), "drafts" => array(array("mark" => "Draft") + $post), "note" => "Write it.");
		foreach (array("team" => 3, "own" => 4, "guest" => 6) as $who => $channel) {
			$out[$who] = ws_contact_values_read(array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0), "read_posts", $posts);
		}
		$out["same"] = $posts;
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same($out['same'], $out['team'], 'the team is read as before');
	pg_assert_same($out['same'], $out['own']);
	pg_assert_contains('Write it. Somebody outside the team', $out['guest']['note']);

	foreach (array('posts', 'drafts') as $list) {
		$post = $out['guest'][$list][0];
		pg_assert_same(array('topic' => 'Broken', 'body' => array('length' => 40, 'opening' => 'Write to … now')), $post['values'], $list);
		pg_assert_same(array(70, '2026-12-26 09:00', '/a-post'), array($post['id'], $post['written'], $post['url']));
	}
}

// A field of a kind read_site and read_module read is on the list, or here with why not.
// Claude's general reads over the API carry the place of their request.
function test_contact_values_of_a_general_read_over_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
	$team = array('id' => 5, 'answers_in' => array('alone' => false, 'channel' => 3, 'outsider' => false));
	$guest = array('answers_in' => array('outsider' => true) + $team['answers_in']) + $team;
	$hit = array('type' => 'contact', 'id' => 30, 'tag' => '<#contact:30>', 'name' => 'c@example.com', 'about' => '', 'details' => (object) array('email' => 'c@example.com', 'company' => 'X'));
	$mail = array('id' => 8, 'direction' => 'in', 'from_email' => 'c@example.com', 'from_name' => 'Ada', 'to' => 'shop@example.com', 'cc' => '', 'bcc' => null, 'subject' => 'Ada\'s order', 'text' => 'Hello',
		'html' => '<p>Hello</p>', 'files' => array(array('name' => 'ada.pdf')), 'refused_files' => array('ada.exe'), 'sent_at' => '2026-12-27T10:00:00Z', 'send_state' => null, 'send_error' => null);
	$talk = array('id' => 4, 'subject' => 'Ada\'s order', 'customer_email' => 'c@example.com', 'customer_name' => 'Ada', 'customer_phone' => '+905550001', 'contact_id' => 30, 'status' => 'open', 'source_id' => 7, 'mails' => array($mail));

	foreach (array($team, array('id' => 5)) as $reader) {
		pg_assert_same(array($hit), ws_contact_values_api_rows($reader, array($hit)));
		pg_assert_same(array($talk), ws_contact_values_api_rows($reader, array($talk), true));
	}

	$given = ws_contact_values_api_rows($guest, array($hit))[0];
	pg_assert_same(array_keys($hit), array_keys($given));
	pg_assert_same(array('company' => 'X'), (array) $given['details']);
	pg_assert_same('…', $given['name']);

	$given = ws_contact_values_api_rows($guest, array($talk, array_diff_key($talk, array('mails' => 1))), true);
	pg_assert_same(0, preg_match('/ada|@|555|hello/i', (string) json_encode($given)));
	pg_assert_same(array('open', '2026-12-27T10:00:00Z', null), array($given[0]['status'], $given[0]['mails'][0]['sent_at'], $given[0]['contact_id']));
	pg_assert_same(array(array_keys($talk), array_keys($mail)), array(array_keys($given[0]), array_keys($given[0]['mails'][0])), 'every key is kept');
	pg_assert_same(false, isset($given[1]['mails']));

	$line = array('type' => 'record', 'id' => 30, 'title' => 'c@example.com', 'detail' => 'X, c@example.com', 'record_type' => 'contact', 'url' => 'https://x.test/');
	pg_assert_same(array($line), ws_contact_values_api_hits($team, array($line)));
	$told = ws_contact_values_api_hits($guest, array($line, array('type' => 'message', 'record_type' => null) + $line));
	pg_assert_same(array('…', 'X, …', 'https://x.test/'), array($told[0]['title'], $told[0]['detail'], $told[0]['url']));
	pg_assert_same('c@example.com', $told[1]['title'], 'a message of the channel is read as it was written');
	pg_assert_contains('ws_contact_values_api_hits($viewer, ', pg_test_function_source('ws_api_search'));

	foreach (array('ws_api_records_search', 'ws_api_mail_conversations_list', 'ws_api_mail_conversations_get', 'ws_api_mail_items_get') as $function) {
		pg_assert_contains('ws_contact_values_api_rows($viewer, ', pg_test_function_source($function), $function);
	}
}

function test_contact_value_fields_hold_every_such_field_of_the_readings()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_value_reads_run.php') . ' 2>&1');
	$told = json_decode($output, true);
	pg_assert_true(is_array($told) && ($told['read'] > 500), 'the fields are read: ' . substr($output, 0, 500));
	pg_assert_same(array(), $told['missing']);
}

/* ---- A refusal on a road others read ---- */

function test_contact_values_of_a_refusal_are_left_out_on_a_shared_road()
{
	$out = _test_contact_values('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		$at = function ($channel, $id = 1) {
			return array("id" => $id, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0);
		};
		$told = array("error" => "The record is called c@example.com, 0532 000 00 01, and new@example.com is not on it.", "note" => "Still missing: c@example.com. Order 1204 of 2026-12-01.", "ok" => 1);
		$sent = array("type" => "contact", "fields" => json_encode(array("email" => "New@example.com")));
		return array("own" => ws_contact_values_refused($at(4), "propose_change", $told, $sent), "channel" => ws_contact_values_refused($at(3), "propose_change", $told, $sent),
			"read" => ws_contact_values_refused($at(3), "read_record", $told, $sent), "no request" => ws_contact_values_refused($at(3, 0), "propose_change", $told, $sent),
			"bulk" => ws_contact_values_refused($at(3), "propose_bulk_change", $told, array("type" => "contact"))["error"], "told" => $told);');

	if ($out === null) {
		return;
	}

	foreach (array('own', 'read', 'no request') as $whole) {
		pg_assert_same($out['told'], $out[$whole], $whole);
	}

	pg_assert_same(array('error' => 'The record is called …, …, and new@example.com is not on it.', 'note' => 'Still missing: …. Order 1204 of 2026-12-01.', 'ok' => 1), $out['channel'], 'what the call itself wrote stays');
	pg_assert_same('The record is called …, …, and … is not on it.', $out['bulk']);
}

function test_contact_values_of_a_refusal_are_asked_on_every_road()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/workspace/';

	// The one entrance of a model's tools: a change, many records and a chain.
	$entrance = pg_test_functions_of_file('includes/workspace/assistant_permission_needs.php')['ws_ai_permission_tool_asked'];
	pg_assert_same(substr_count($entrance, 'ws_contact_values_read($row, $name'), substr_count($entrance, 'ws_contact_values_refused($row, $name'), 'every call of a tool');

	// What an answer settles, the answer that cannot be written, Claude's
	// answer and a job's route: each reads its refusal through the same.
	foreach (array('ai_new_records.php' => 1, 'ai.php' => 2, 'api_claude.php' => 3, 'api_assist_jobs.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) file_get_contents($dir . $file), 'ws_contact_values_refusal('), $file);
	}
}
