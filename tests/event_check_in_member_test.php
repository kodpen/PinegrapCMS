<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in finds a member by their number: the whole number only, the
 * name, the membership's state and its end and nothing else of the contact,
 * several holders of one number, and the card the door's script draws.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_member.php');

// Contacts as the statement reads them, from an SQLite table.
function check_in_member_test_read(array $contacts)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, company TEXT, business_country TEXT,
		email_address TEXT, mobile_phone TEXT, member_id TEXT COLLATE NOCASE, expiration_date TEXT)');
	$insert = $db->prepare('INSERT INTO contacts (first_name, last_name, company, business_country, email_address, mobile_phone, member_id, expiration_date)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

	foreach ($contacts as $contact) {
		$contact += array('first' => '', 'last' => '', 'company' => '', 'country' => '', 'email' => 'someone@secret.test', 'phone' => '+905551112233', 'number' => '', 'end' => '0000-00-00');
		$insert->execute(array($contact['first'], $contact['last'], $contact['company'], $contact['country'], $contact['email'], $contact['phone'], $contact['number'], $contact['end']));
	}

	return function ($sql, array $params) use ($db) {
		$statement = $db->prepare($sql);
		$statement->execute($params);

		return $statement->fetchAll(PDO::FETCH_ASSOC);
	};
}

function check_in_member_test_ready()
{
	return extension_loaded('pdo_sqlite');
}

function test_check_in_member_state_and_end()
{
	if (!check_in_member_test_ready()) {
		return;
	}

	$read = check_in_member_test_read(array(
		array('first' => 'Ada', 'last' => 'Lovelace', 'number' => 'M100', 'end' => '2027-03-04'),
		array('first' => 'Ece', 'last' => 'Işık', 'number' => 'M101', 'end' => '2026-12-24'),
		array('first' => 'Zoe', 'last' => 'Müller', 'number' => 'M102'),
	));
	$row = function ($number, $today) use ($read) {
		$answer = pg_check_in_member_answer($number, $today, $read);

		return array($answer['title'], $answer['note'], count($answer['rows']), $answer['rows'][0]);
	};
	$date = function ($iso) {
		return prepare_form_data_for_output($iso, 'date', false);
	};

	pg_assert_same(array(lang('Member'), '', 1, array('name' => 'Ada Lovelace', 'pill' => lang('Active'), 'tone' => 'teal',
		'end' => lang(array('string' => 'Valid until {var:1}', 'vars' => array($date('2027-03-04')))), 'ended' => false)), $row('M100', '2026-12-25'), 'a good membership');
	pg_assert_same(array('name' => 'Ece Işık', 'pill' => lang('Ended'), 'tone' => 'rose',
		'end' => lang(array('string' => 'Ended on {var:1}', 'vars' => array($date('2026-12-24')))), 'ended' => true), $row('M101', '2026-12-25')[3], 'the day after its last day');
	pg_assert_same(false, $row('M101', '2026-12-24')[3]['ended'], 'the last day still counts');
	pg_assert_same(array('name' => 'Zoe Müller', 'pill' => lang('Active'), 'tone' => 'teal', 'end' => lang('No end date'), 'ended' => false), $row('M102', '2026-12-25')[3], 'a membership without an end');
	pg_assert_same('Ada Lovelace', $row("  m100 \n", '2026-12-25')[3]['name'], 'spaces around it and the letter case do not count');
}

function test_check_in_member_whole_number_only()
{
	if (!check_in_member_test_ready()) {
		return;
	}

	$read = check_in_member_test_read(array(
		array('first' => 'Ada', 'last' => 'Lovelace', 'number' => 'M100'),
		array('first' => 'No', 'last' => 'Membership', 'number' => '', 'end' => '2027-01-01'),
	));

	foreach (array('M10', '100', 'M1000', 'M%', 'M___', '%', '', '   ', 'Ada', 'Lovelace', "' OR '1' = '1", str_repeat('M', 51), "M100\xff") as $text) {
		pg_assert_same(null, pg_check_in_member_answer($text, '2026-12-25', $read), json_encode($text, JSON_PARTIAL_OUTPUT_ON_ERROR));
	}

	$statement = pg_check_in_member_sql('M100');

	pg_assert_same(array('M100'), $statement['params'], 'the text is a value, never part of the statement');
	// The column's collation reads a zero-width space as the empty text, and
	// so as the number of everybody who has none.
	pg_assert_contains("(member_id = ?) AND (member_id <> '')", $statement['sql'], 'no number is nobody\'s number');
	pg_assert_same(null, pg_check_in_member_answer('M100', '2026-12-25', function () { return array(); }), 'a failed read names nobody');
}

function test_check_in_member_tells_nothing_else_of_the_contact()
{
	if (!check_in_member_test_ready()) {
		return;
	}

	$read = check_in_member_test_read(array(
		array('first' => 'Ada', 'last' => 'Lovelace', 'company' => 'Engines Ltd', 'number' => 'M100'),
		array('company' => 'Engines Ltd', 'number' => 'C1'),
		array('number' => 'N1'),
	));
	$said = json_encode(array_map(function ($number) use ($read) { return pg_check_in_member_answer($number, '2026-12-25', $read); }, array('M100', 'C1', 'N1')));

	pg_assert_false(strpos($said, 'secret') !== false, 'no e-mail address');
	pg_assert_false(strpos($said, '555') !== false, 'no phone');
	pg_assert_same(1, substr_count($said, 'Engines Ltd'), 'the company names a member without a name of their own, and nobody else');
	pg_assert_same(lang('No name'), pg_check_in_member_answer('N1', '2026-12-25', $read)['rows'][0]['name'], 'a contact with an e-mail address alone');
	pg_assert_same(array('name', 'pill', 'tone', 'end', 'ended'), array_keys(pg_check_in_member_answer('M100', '2026-12-25', $read)['rows'][0]));
	pg_assert_same(1, preg_match('/SELECT first_name, last_name, company, business_country, expiration_date\s+FROM contacts/', pg_check_in_member_sql('M100')['sql']), 'nothing else is read');
}

function test_check_in_member_number_of_several_contacts()
{
	if (!check_in_member_test_ready()) {
		return;
	}

	$family = array(
		array('first' => 'Ali', 'last' => 'Kaya', 'number' => 'F200', 'end' => '2027-03-04'),
		array('first' => 'Ayşe', 'last' => 'Kaya', 'number' => 'F200', 'end' => '2026-11-30'),
	);
	$answer = pg_check_in_member_answer('F200', '2026-12-25', check_in_member_test_read($family));

	pg_assert_same(lang('Several contacts hold this member number.'), $answer['note']);
	pg_assert_same(array(array('Ali Kaya', false), array('Ayşe Kaya', true)), array_map(function ($row) { return array($row['name'], $row['ended']); }, $answer['rows']), 'each with their own end');

	$group = array();

	for ($i = 1; $i <= PG_CHECK_IN_MEMBERS_NAMED + 3; $i++) {
		$group[] = array('first' => 'Person', 'last' => 'No' . $i, 'number' => 'G500');
	}

	$five = pg_check_in_member_answer('G500', '2026-12-25', check_in_member_test_read(array_slice($group, 0, PG_CHECK_IN_MEMBERS_NAMED)));
	$many = pg_check_in_member_answer('G500', '2026-12-25', check_in_member_test_read($group));

	pg_assert_same(PG_CHECK_IN_MEMBERS_NAMED, count($five['rows']));
	pg_assert_same(array(), $many['rows'], 'a number a whole group shares lists nobody');
	pg_assert_false(strpos(json_encode($many), 'Person') !== false, 'no name of the group');
	pg_assert_contains((string) PG_CHECK_IN_MEMBERS_NAMED, $many['note']);
}

function test_check_in_member_asked_behind_the_doors_gate()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');
	$asked = strpos($screen, 'pg_check_in_member_asked($q');

	pg_assert_same(1, substr_count($screen, 'pg_check_in_member_asked('), 'one place asks');

	foreach (array('!$may_enter', 'hash_equals($session_token, $post_token)', '!pg_check_in_pick_allowed($pick, $user, $event_access)') as $gate) {
		pg_assert_true(strpos($screen, $gate) < $asked, 'after ' . $gate);
	}

	pg_assert_contains("pg_check_in_member_asked(\$q, date('Y-m-d'), (int) \$user['id'], time())", $screen, 'the site\'s date');
	pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'event_check_in_member') !== false, 'loaded by the door alone');
}

function test_check_in_member_card_on_the_door()
{
	if (!function_exists('event_door_test_run')) {
		require_once(__DIR__ . '/event_check_in_door_test.php');
	}

	$run = event_door_test_run(<<<'JS'
const member = { title: 'Member', note: '', rows: [{ name: 'Ada', pill: 'Ended', tone: 'rose', end: 'Ended on 1/2', ended: true }] };
door.server(function (v) {
    if (v.request !== 'list') { return { ok: true }; }
    if (v.q === 'M100') { return { ok: true, rows: [door.row(5, 'Ali', 'valid')], more: true, next: 5, empty: 'none', member: (v.after === '0') ? member : null }; }
    if (v.q === 'M101') { return { ok: true, rows: [], more: false, next: 0, empty: 'none', member: member }; }
    return { ok: true, rows: [], more: false, next: 0, empty: 'none', member: null };
});
const says = function () { return door.el('member').textContent.replace(/\s+/g, ' ').trim(); };
const tags = function (el) { return [el.tag].concat(...el.children.map(tags)); };
const red = function (el) { return el.classList.contains('fg-danger') ? [el.textContent] : [].concat(...el.children.map(red)); };
const type = async function (text) { door.el('search').value = text; door.el('search').fire('input'); await door.wait(400); };
const out = [];
await type('M100');
out.push([door.rows().length, says(), tags(door.el('member')).indexOf('button'), red(door.el('member'))]);
door.el('more').fire('click');
await door.wait(100);
out.push(says());
await type('M101');
out.push([says(), door.el('list_note').textContent]);
await type('Zoe');
out.push(says());
await type('M100');
door.el('pick').value = 'e-12-5';
door.el('pick').fire('change');
await door.wait(100);
out.push([says(), door.sent.length]);
return out;
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1, 'Member Ada Ended on 1/2 Ended', -1, array('Ended on 1/2')), $run[0], 'beside the guest, without a button, the end in the danger colour');
	pg_assert_same('Member Ada Ended on 1/2 Ended', $run[1], 'kept when the next page of guests is read');
	pg_assert_same(array('Member Ada Ended on 1/2 Ended', 'none'), $run[2], 'also when no guest is found');
	pg_assert_same('', $run[3], 'gone with the next search');
	pg_assert_same(array('', 0), $run[4], 'gone with the pick; nobody was checked in');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');

	pg_assert_true(strpos($screen, 'id="check_in_results"') < strpos($screen, 'id="check_in_member"'), 'the guests stand first');
	pg_assert_contains('id="check_in_member" class="pg-print-none" role="status"', $screen, 'read out when it changes');
}

// A counter kept in memory, as waf_rate_record() counts an hour.
function check_in_member_test_counter(&$hits)
{
	return function ($subject) use (&$hits) {
		$hits[$subject] = ($hits[$subject] ?? 0) + 1;

		return $hits[$subject];
	};
}

// Only a member number counts, a hit and a miss alike; a name, an empty
// search and the next account do not take from it.
function test_check_in_member_limit_counts_numbers_only()
{
	$hits = array();
	$read = array();
	$ask = function ($text, $user_id = 7) use (&$hits, &$read) {
		return pg_check_in_member_asked($text, '2026-12-25', $user_id, 1766670000, check_in_member_test_counter($hits), function () {
		}, function ($sql, array $params) use (&$read) {
			$read[] = $params[0];

			return ($params[0] === 'M100') ? array(array('first_name' => 'Ada', 'last_name' => 'Lovelace', 'company' => '', 'business_country' => '', 'expiration_date' => '0000-00-00')) : array();
		});
	};

	pg_assert_same('Ada Lovelace', $ask('M100')['rows'][0]['name'], 'a number somebody holds');
	pg_assert_same(null, $ask('M999'), 'a number nobody holds');
	pg_assert_same(null, $ask('  1044 '), 'an order number is read as a member number too');
	pg_assert_same(3, array_sum($hits), 'each of them counts');

	foreach (array('', '   ', 'Lovelace', 'Işık Ece', "\xff1", str_repeat('1', 51)) as $text) {
		pg_assert_same(null, $ask($text), 'no member number: ' . bin2hex($text));
	}

	pg_assert_same(3, array_sum($hits), 'and none of these counts');
	pg_assert_same(array('M100', 'M999', '1044'), $read, 'nor is read');
	$ask('M100', 8);
	pg_assert_same(array(3, 1), array_values($hits), 'each account has its own');
}

// Past the limit no contact is read; the sentence says when it ends, and
// the log has one line for the hour, without the number.
function test_check_in_member_limit_reached()
{
	$now = 1766670000 + 754;
	$reads = 0;
	$log = array();
	$hits = array();
	$ask = function ($count) use (&$reads, &$log, $now) {
		return pg_check_in_member_asked('M100', '2026-12-25', 7, $now, function () use ($count) {
			return $count;
		}, function ($line) use (&$log) {
			$log[] = $line;
		}, function () use (&$reads) {
			$reads++;

			return array();
		});
	};

	pg_assert_same(600, PG_CHECK_IN_MEMBER_HOUR, 'the numbers of one hour');
	pg_assert_same(null, $ask(600), 'the last one of the hour is looked up');
	pg_assert_same(1, $reads);
	$over = $ask(601);
	$again = get_absolute_time(array('timestamp' => 1766670000 - (1766670000 % 3600) + 3600, 'type' => 'time', 'format' => 'plain_text', 'timezone_type' => 'site'));
	pg_assert_same(array('title', 'note', 'rows'), array_keys($over), 'the card the script draws');
	pg_assert_same(array(), $over['rows']);
	pg_assert_same(lang(array('string' => 'Your account has looked up too many members for now. It may again at {var:1}.', 'vars' => array($again))), $over['note']);
	$ask(602);
	$ask(900);
	pg_assert_same(1, $reads, 'nothing is read past the limit');
	pg_assert_same(1, count($log), 'one line an hour');
	pg_assert_same(false, strpos($log[0], 'M100'), 'the number is not in it');
	pg_assert_same(null, $ask(0), 'a counter that cannot count does not close the door');
	pg_assert_same(2, $reads);
}
