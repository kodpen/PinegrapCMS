<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that an address or a phone number once shared stays
 * shared when one of its people leaves (includes/fn/privacy_left_behind.php),
 * and for the records that carry only a shared number
 * (includes/fn/privacy_numbers.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_left_behind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

/**
 * What tests/helpers/privacy_left_behind_run.php answers, null without
 * pdo_sqlite.
 */
function _privacy_left_behind_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_left_behind_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

function test_privacy_left_behind_an_address()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	$home = array(array('home@example.com'));
	pg_assert_same($home, $got['deleted'], 'a contact deleted while another has the address');
	pg_assert_same(array(true, array('Bora Kaya'), 'leave'), array($got['deleted_asks']['choose'], $got['deleted_asks']['names'], $got['deleted_asks']['by']), 'the next request asks');
	pg_assert_same(array('leave', 'person', 0), array($got['deleted_line']['action'], $got['deleted_line']['entity_type'], (int) $got['deleted_line']['entity_id']), 'a line of its own');
	pg_assert_same(array('marks'), array_keys(json_decode($got['deleted_line']['after_json'], true)), 'that holds the marks alone');
	pg_assert_same(false, strpos($got['deleted_line']['after_json'], '@'), 'never the address');
	pg_assert_same($home, $got['changed_address'], 'a contact given another address');
	pg_assert_same($home, $got['record_of_the_gone'], 'a record of the contact that is gone names nobody any more');
	pg_assert_same($home, $got['account_holds'], 'an account that has it counts as another');

	foreach (array('named_record' => 'every record has a name', 'alone' => 'nobody else has it', 'own_account' => 'only the contact\'s own account has it', 'same_address' => 'the same address in capitals') as $case => $why) {
		pg_assert_same(array(), $got[$case], $why . ': nothing is written');
	}
}

function test_privacy_left_behind_a_merge()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got['merged_same_address'], 'the kept contact has the address: nobody stopped carrying it');
	pg_assert_same(array(), $got['merged_same_number'], 'nor the number, written another way');
	pg_assert_same(array(array('491711234567')), $got['merged_other_number'], 'a number the kept contact does not have');

	$write = pg_test_function_source('pg_contact_merge_write');
	pg_assert_true(strpos($write, 'pg_contact_merge_audit(') < strpos($write, 'pg_contact_left_behind('), 'once the merge is written');
	pg_assert_contains('pg_contact_left_behind_batch(true)', pg_test_function_source('pg_contact_merge_lock'));
	pg_assert_contains('pg_contact_left_behind_batch(false)', pg_test_function_source('pg_contact_merge_unlock'), 'asked once for every group merged');
}

function test_privacy_left_behind_a_number()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('491711234567')), $got['changed_number'], 'a number changed, written with and without its country code');
	pg_assert_same(array(array('491711234567')), $got['deleted_number'], 'a contact deleted');
	pg_assert_same(1, $got['retyped_number'], 'the same number typed another way adds no line');
	pg_assert_same(array(), $got['number_without_records'], 'no record carries only it');
	pg_assert_same(array(3, 'leave', array(), array(32)), array($got['changed_number_asks']['asked'], $got['changed_number_asks']['by'], $got['changed_number_asks']['sms'], $got['changed_number_asks']['chats']), 'the next request leaves them out');
	pg_assert_same(array(array(21, 22), array(32, 33)), array($got['changed_number_ticked']['sms'], $got['changed_number_ticked']['chats']), 'and takes them with the tick');
}

// A Workspace conversation without a living owner carries the number alone; one
// of a contact that is there does not make the number shared.
function test_privacy_left_behind_a_conversation()
{
	if (($got = _privacy_left_behind_run()) === null) {
		return;
	}

	pg_assert_same(array(array(array('491711234567')), array()), array($got['talk_of_nobody'], $got['talk_of_a_contact']));
	pg_assert_same($got['talk_of_nobody'], $got['talk_of_the_gone'], 'one whose contact is gone is one of nobody');
}

function test_privacy_number_two_living_people()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(array(false, array(), 3, null), array($got['living']['choose'], $got['living']['names'], $got['living']['asked'], $got['living']['by']), 'one tick, nobody else is listed');
	pg_assert_same(array(array(), array(32)), array($got['living']['sms'], $got['living']['chats']), 'without it only what names them');
	pg_assert_same(array(array(21, 22), array(32, 33)), array($got['living_ticked']['sms'], $got['living_ticked']['chats']), 'with it also what carries the number alone');
	pg_assert_same(array(0, array(21, 22)), array($got['number_of_one']['asked'], $got['number_of_one']['sms']), 'a number of one person: no tick, all taken');
	pg_assert_same(array(null, 0, array(107)), array($got['switchboard']['names'], $got['switchboard']['asked'], $got['switchboard']['chats']), 'a switchboard whose records all name their contact: no tick');
	pg_assert_same(null, $got['living_without_records']['names'], 'no record, no tick');
}

function test_privacy_left_behind_a_batch_asks_once()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(0, $got['batch_open'], 'nothing is asked while sixty contacts go');
	pg_assert_same(array(array('home@example.com', '491711234567')), $got['batch'], 'one line');
	pg_assert_same(3, $got['batch_reads'], 'what they are now, who has the address, who has the number');
	pg_assert_true($got['batch_all'] <= 14, 'one read a table, and one of the mailboxes');
}

function test_privacy_left_behind_a_failure_is_said()
{
	$got = _privacy_left_behind_run();

	if ($got === null) {
		return;
	}

	foreach (array('fail_write', 'fail_read') as $how) {
		pg_assert_true($got[$how]['went_on'], $how . ': the caller goes on');
		pg_assert_same(2, count($got[$how]['said']), $how . ': the server\'s log and the Site Log');
		pg_assert_same(false, strpos(implode(' ', $got[$how]['said']), 'home@'), $how . ': without the address');
	}
}

function test_privacy_number_token_and_query()
{
	pg_assert_true(pg_privacy_is_person_token(pg_privacy_number_token('491711234567', 'k')), 'the shape the lookup takes');
	pg_assert_same('', pg_privacy_number_token('491711234567', ''), 'no key, no mark');
	pg_assert_same('', pg_privacy_number_token('home@example.com', 'k'), 'no number');

	$one = pg_privacy_number_holders_query(array('491711234567'));
	pg_assert_contains("mobile_phone LIKE '%3%4%5%6%7%'", $one, 'one number: its last digits first');
	pg_assert_same(false, strpos(pg_privacy_number_holders_query(array_map('strval', range(491711234501, 491711234506))), ' LIKE '), 'many: the fold alone');
	pg_assert_same('', pg_privacy_number_holders_query(array('12')), 'nothing that is no number');
}

// A number's records are looked for where the erasure looks for them.
function test_privacy_number_places_are_the_erasures()
{
	$places = array();

	foreach (pg_privacy_erase_tables() as $name => $spec) {
		foreach (array_intersect($spec['find'], array('phones')) as $column => $key) {
			$places[] = ($spec['table'] ?? $name) . '.' . $column;
		}
	}

	sort($places);
	pg_assert_same(array('sms_outbox.recipient', 'waiting_tickets.phone', 'whatsapp_inbox.from_number', 'whatsapp_outbox.recipient'), $places);
	$collect = pg_test_function_source('pg_privacy_export_collect');
	pg_assert_same(4, preg_match_all('/pg_privacy_address_where\([^;]*?\$phones, \$number_meant/', $collect), 'the export asks the same of each');
	pg_assert_contains('pg_privacy_feedback_where($emails, $phones, $meant, $number_meant', $collect);
	pg_assert_contains("'phones', 'feedback_hashes'", pg_test_function_source('pg_privacy_erase_where'));
}

// Beside the tick stand the count and the reason, never a name, and it is
// never set by itself.
function test_privacy_number_tick()
{
	$number = array('shared' => array('491711234567'), 'only' => array('491711234567'), 'left' => 2, 'ticked' => false, 'kept' => null);
	$people = array('people' => array(), 'nameless_ids' => array(), 'kept' => null, 'number' => $number);
	$html = pg_privacy_people_fields($people, null, false);

	pg_assert_contains('name="number_only"', $html);
	pg_assert_contains(h(pg_privacy_number_text($number)), $html);
	pg_assert_same(false, strpos($html, 'address_only'), 'the person is clear: nobody is asked about');
	pg_assert_same(false, strpos($html, ' checked'), 'never ticked by itself');
	pg_assert_same(false, strpos($html, '1234567'), 'the number is not printed');

	$family = array('people' => array('n1' => array('name' => 'Bora', 'contact_ids' => array(2), 'user_ids' => array()))) + $people;
	$html = pg_privacy_people_fields($family, null, false);
	pg_assert_true((strpos($html, 'name="address_only"') !== false) && (strpos($html, 'name="number_only"') !== false), 'with a shared address, both');

	$texts = array(pg_privacy_number_text($number));

	foreach (array('leave', 'erase') as $by) {
		$texts[] = pg_privacy_number_text(array('kept' => array('at' => 1000000000, 'by' => $by)) + $number);
		pg_assert_contains('2001', end($texts), $by . ': the day');
	}

	$texts[] = pg_privacy_number_text(array('profiles' => 1, 'nobody_else' => true) + $number);
	$texts[] = pg_privacy_number_text(array('profiles' => 2) + $number);
	pg_assert_same(5, count(array_unique($texts)), 'each reason has its sentence');
	pg_assert_contains('name="number_only"', pg_privacy_people_hidden(array('number_only' => true)), 'the tick goes on with the forms');
	pg_assert_contains("'number_only' => !empty(\$choice['number_only'])", pg_test_function_source('pg_privacy_request_input'), 'and with a request');
}

// How many stand under another name is said beside the tick, and by itself
// where there is nothing to tick.
function test_privacy_number_under_another_name_is_said()
{
	$number = array('shared' => array('491711234567'), 'only' => array('491711234567'), 'left' => 2, 'named' => 3, 'ticked' => false, 'kept' => null);
	$said = h(pg_privacy_number_named_text(3));
	$people = array('people' => array(), 'nameless_ids' => array(), 'kept' => null, 'number' => $number);

	pg_assert_same('', pg_privacy_number_named_text(0));
	pg_assert_contains($said, pg_privacy_people_fields($people, null, false));
	pg_assert_same(1, substr_count(pg_privacy_people_card('x.php', array('people' => $people, 'number' => $number), array(), false, 0), $said), 'once');
	$alone = pg_privacy_people_card('x.php', array('number' => array('left' => 0) + $number), array(), false, 0);
	pg_assert_true((strpos($alone, $said) !== false) && (strpos($alone, '<form') === false), 'nothing to tick: a line alone');
	pg_assert_same('', pg_privacy_people_card('x.php', array(), array(), false, 0));
	pg_assert_true(pg_privacy_request_unsure(array('number_named' => 1)), 'an answer never says that nothing was found');
}

// An erasure without the tick leaves the records and marks the number.
function test_privacy_number_left_by_an_erasure()
{
	$erase = pg_test_function_source('pg_privacy_erase');
	pg_assert_contains("\$of_number = pg_privacy_number_left(\$found);", $erase);
	pg_assert_contains("\$result['left'] + \$of_number['left']", $erase, 'the line counts them');
	pg_assert_contains("array_map('pg_privacy_number_token', \$of_number['numbers'])", $erase);

	// So does a rule, which nobody can answer.
	$rule = pg_test_function_source('pg_privacy_rule_one');
	pg_assert_contains("pg_privacy_address_left() + \$of_number['left']", $rule);
	pg_assert_contains("array_map('pg_privacy_number_token', \$of_number['numbers'])", $rule, 'marked, whoever else has it');
	pg_assert_contains("pg_privacy_address_marks(\$person['emails'], \$person['meant']['own'] ?? array(), pg_privacy_address_left_by())", $rule, 'an address too');
	pg_assert_true(strpos($rule, 'pg_privacy_shared_mark(') < strpos($rule, 'pg_contact_left_behind('), 'before the next contact is judged');

	if (($got = _privacy_left_behind_run()) !== null) {
		pg_assert_same(array(array(array('491719999999')), 1), array($got['marked_by_a_rule'], $got['marked_none']));
	}

	$found = array('person' => array('contact_ids' => array(2), 'user_ids' => array()), 'contacts' => array(2 => array('first_name' => 'Bora', 'last_name' => 'Kaya')));
	$one = pg_privacy_number_meant($found, array('1'));
	pg_assert_same(array(true, array('1'), true), array($one['one'], $one['own'], $one['address_only']), 'nothing shared: one person\'s, no tick');
	$found['number'] = array('shared' => array('1'), 'ticked' => false, 'names' => array('bora kaya'), 'profile_names' => array('bora kaya'));
	$meant = pg_privacy_number_meant($found, array('1', '2'));
	pg_assert_same(array(array('2'), false, array(2), array('bora kaya')), array($meant['own'], $meant['address_only'], $meant['contact_ids'], $meant['names']), 'their own number needs no tick');
}

// Two contacts with one number in one run: neither takes what carries the
// number alone, whichever is first.
function test_privacy_number_of_two_contacts_in_one_run()
{
	if (($got = _privacy_left_behind_run()) === null) {
		return;
	}

	foreach (array('first', 'last') as $order) {
		pg_assert_same(array(array(), array()), $got['run_' . $order], $order);
		pg_assert_same(array(array('491711234567')), $got['run_' . $order . '_lines'], $order . ': marked once');
	}
}

function test_privacy_address_of_two_contacts_in_one_run()
{
	if (($got = _privacy_left_behind_run()) === null) {
		return;
	}

	foreach (array('first', 'last') as $order) {
		pg_assert_same(array('', ''), $got['address_run_' . $order], $order . ': neither takes what carries the address alone');
		pg_assert_same(array(array('home@example.com')), $got['address_run_' . $order . '_lines'], $order . ': marked once');
	}
}

// An answer nobody changed is prepared again once other records are ticked.
function test_privacy_request_answer_follows_the_ticks()
{
	$made = "Hello,\n\n- Contact: 1";
	$mark = pg_privacy_request_text_mark($made);

	pg_assert_same('', pg_privacy_request_draft(7, array('answer' => str_replace("\n", "\r\n", $made), 'answer_made' => $mark))['answer'], 'as prepared');
	pg_assert_same($made . '!', pg_privacy_request_draft(7, array('answer' => $made . '!', 'answer_made' => $mark))['answer'], 'what staff wrote stays');
	pg_assert_same($made, pg_privacy_request_draft(7, array('answer' => $made))['answer']);
}

// Every write that deletes a contact or may change its address or a phone
// says so. One that cannot is named here with its reason.
function test_privacy_left_behind_every_door()
{
	$not = array(
		'includes/api/outbound/orders.php'     => 'writes a nickname',
		'includes/erp/accounts.php'            => 'writes the ERP account',
		'includes/fn/order_completion.php'     => 'writes the membership',
		'includes/iys/client.php'              => 'writes the answers to marketing',
		'includes/fn/privacy.php'              => 'the erasure marks what it leaves out on its own line',
	);
	$doors = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('#(^|/)(vendor|dompdf|migrations|install|data)/#', $path)) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);
		pg_assert_true(substr_count($source, 'pg_contact_left_behind_batch(true)') <= substr_count($source, 'pg_contact_left_behind_batch(false)'), $path . ': a batch opened is closed');

		if (preg_match('/DELETE FROM contacts\s+WHERE/', $source)) {
			$doors[$path] = true;
		}

		preg_match_all('/UPDATE contacts\b(.*?)\bWHERE\b/s', $source, $found);

		foreach ($found[1] as $set) {
			if (preg_match('/\b(email_address|mobile_phone|home_phone|business_phone) = |implode\(|\$sql_(profile_set|update_contact)|\$change\[/', $set)) {
				$doors[$path] = true;
			}
		}
	}

	pg_assert_true(count($doors) >= 18, 'the doors are found: ' . implode(', ', array_keys($doors)));

	foreach (array_keys(array_diff_key($doors, $not)) as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
		pg_assert_true((strpos($source, 'pg_contact_left_behind(') !== false) || (strpos($source, "pg_audit_site_record('update', 'contacts'") !== false) || (strpos($source, "pg_audit_site_record_many('update', 'contacts'") !== false), $path);
	}

	// A visitor's write says so as it is recorded, and as the site's.
	foreach (array('pg_audit_site_record', 'pg_audit_site_record_many') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_true((strpos($source, '_pg_audit_site_contact_left(') !== false) && (strpos($source, '_pg_audit_site_contact_left(') < strpos($source, 'pg_audit_as_site($was)')), $name);
	}

	// The passive contacts rule goes through the erase entries.
	pg_assert_contains("pg_contact_left_behind(\$found['contacts'])", pg_test_function_source('pg_privacy_rule_one'));
	pg_assert_contains('pg_contact_left_behind_batch(false)', pg_test_function_source('pg_privacy_rules_run'));
}
