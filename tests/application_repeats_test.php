<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the entries of one person in an application programme
 * (includes/fn/application_repeats.php): whose entries count as one
 * person's, what the mark says, and the addresses that would get both an
 * acceptance and a refusal.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');

/** One row as pg_application_repeat_rows() gives it. */
function _application_repeats_row($id, array $values = array())
{
	return $values + array(
		'id' => $id,
		'form_id' => 1000 + $id,
		'reference_code' => 'REF' . $id,
		'decision' => 0,
		'mailed_at' => 0,
		'email' => '',
		'address' => pg_application_repeat_address($values['email'] ?? ''),
		'user_id' => 0,
		'contact_id' => 0,
	);
}

function test_application_repeats_address_ignores_case_and_spaces()
{
	pg_assert_same('maeve.oneill@example.ie', pg_application_repeat_address("  Maeve.ONeill@Example.IE \n"));
	pg_assert_same('maeve@example.ie', pg_application_repeat_address("maeve @\xC2\xA0example.ie"));
	pg_assert_same('info@example.com', pg_application_repeat_address('INFO@EXAMPLE.COM'));
	pg_assert_same('', pg_application_repeat_address(''));
	pg_assert_same('', pg_application_repeat_address(null));
	pg_assert_same('', pg_application_repeat_address('none'), 'a word that is no address joins nobody');
	pg_assert_same('', pg_application_repeat_address("\xFF\xFE"), 'a broken text joins nobody');
}

function test_application_repeats_submitter_address_keeps_the_mail_order()
{
	pg_assert_same('a@example.com', pg_application_submitter_address(array('a@example.com', 'b@example.com'), 'u@example.com', array('c@example.com')));
	pg_assert_same('u@example.com', pg_application_submitter_address(array('', 'b@example.com'), 'u@example.com', array('c@example.com')), 'only the first contact field answer is read');
	pg_assert_same('c@example.com', pg_application_submitter_address(array(), '', array('c@example.com')));
	pg_assert_same('', pg_application_submitter_address(array(), '', array('c@example.com', 'd@example.com')), 'two address fields: neither is guessed');
	pg_assert_same('', pg_application_submitter_address(array(), null, array()));
}

function test_application_repeats_a_staff_account_joins_nobody()
{
	$row = array('id' => '4', 'form_id' => '9', 'reference_code' => 'R', 'decision' => '0', 'mailed_at' => '0', 'user_id' => '1', 'contact_id' => '6', 'user_email' => 'desk@example.org', 'user_role' => '0', 'user_manage_forms' => 'no', 'user_contact' => '6');
	$typed = pg_application_repeat_row($row, array(), array());

	pg_assert_same(array('desk@example.org', '', 0, 0), array($typed['email'], $typed['address'], $typed['user_id'], $typed['contact_id']));
	pg_assert_same('ana@example.pt', pg_application_repeat_row($row, array('Ana@example.pt'), array())['address']);

	$editor = pg_application_repeat_row(array('user_role' => '3', 'user_manage_forms' => 'yes') + $row, array(), array());
	pg_assert_same(0, $editor['user_id']);

	$member = pg_application_repeat_row(array('user_role' => '3') + $row, array(), array());
	pg_assert_same(array('desk@example.org', 1, 6), array($member['address'], $member['user_id'], $member['contact_id']));
}

function test_application_repeats_an_earlier_holder_takes_nothing_from_the_contact()
{
	$row = array('id' => '4', 'form_id' => '9', 'reference_code' => 'R', 'decision' => '0', 'mailed_at' => '0', 'user_id' => '1', 'contact_id' => '7', 'user_email' => 'desk@example.test', 'user_role' => '0', 'user_manage_forms' => 'no', 'user_contact' => '6', 'contact_email' => 'ada@example.test');
	$read = function (array $row, array $answers = array()) {
		$entry = pg_application_repeat_row($row, $answers, array());

		return array($entry['email'], $entry['address'], $entry['contact_id']);
	};

	pg_assert_same(array('ada@example.test', 'ada@example.test', 7), $read($row + array('contact_earlier' => '0')), 'today\'s holder');
	pg_assert_same(array('', '', 0), $read($row + array('contact_earlier' => '1')), 'no address of its own: nobody\'s');
	pg_assert_same('cem@example.test', $read($row + array('contact_earlier' => '1'), array('cem@example.test'))[1], 'its own address');
}

function test_application_repeats_three_entries_of_one_address()
{
	$repeats = pg_application_repeats(array(
		_application_repeats_row(1, array('email' => 'maeve@example.ie', 'decision' => 1)),
		_application_repeats_row(2, array('email' => 'Maeve@Example.ie ', 'decision' => 2)),
		_application_repeats_row(3, array('email' => 'maeve@example.ie')),
		_application_repeats_row(4, array('email' => 'liam@example.ie')),
	));

	pg_assert_same(array(1, 2, 3), array_keys($repeats), 'an entry with no other has no mark');
	pg_assert_same(2, $repeats[3]['count']);
	pg_assert_same('address', $repeats[3]['by']);
	pg_assert_same(array(1 => 1, 2 => 1), $repeats[3]['states']);
	pg_assert_same(array(1, 2), array_column($repeats[3]['others'], 'id'));
	pg_assert_same(array(0 => 1, 2 => 1), $repeats[1]['states']);
}

function test_application_repeats_account_and_contact_join_and_nothing_counts_twice()
{
	$repeats = pg_application_repeats(array(
		_application_repeats_row(1, array('email' => 'a@example.com', 'user_id' => 7, 'contact_id' => 9)),
		_application_repeats_row(2, array('email' => 'a@example.com', 'user_id' => 7, 'contact_id' => 9)),
		_application_repeats_row(3, array('email' => 'b@example.com', 'user_id' => 7)),
		_application_repeats_row(4, array('email' => 'c@example.com', 'contact_id' => 9)),
		_application_repeats_row(5),
		_application_repeats_row(6),
	));

	pg_assert_same(3, $repeats[1]['count']);
	pg_assert_same('mixed', $repeats[1]['by']);
	pg_assert_same(2, $repeats[3]['count'], 'entry 4 shares nothing with entry 3 itself');
	pg_assert_same('account', $repeats[3]['by']);
	pg_assert_same('contact', $repeats[4]['by']);
	pg_assert_false(isset($repeats[5]), 'two entries with nothing known are not one person');
}

function test_application_repeats_counts_match_a_plain_comparison()
{
	mt_srand(19081);
	$rows = array();

	for ($i = 1; $i <= 160; $i++) {
		$rows[] = _application_repeats_row($i, array(
			'email' => mt_rand(0, 3) ? 'p' . mt_rand(1, 40) . '@example.com' : '',
			'user_id' => mt_rand(0, 1) ? mt_rand(1, 30) : 0,
			'contact_id' => mt_rand(0, 1) ? mt_rand(1, 30) : 0,
			'decision' => mt_rand(0, 4),
		));
	}

	$repeats = pg_application_repeats($rows);

	foreach ($rows as $row) {
		$expected = array();
		$ids = array();

		foreach ($rows as $other) {
			$same = false;

			foreach (array('address', 'user_id', 'contact_id') as $key) {
				$same = $same || ($row[$key] && ($row[$key] === $other[$key]));
			}

			if ($same && ($other['id'] !== $row['id'])) {
				$expected[$other['decision']] = ($expected[$other['decision']] ?? 0) + 1;
				$ids[] = $other['id'];
			}
		}

		ksort($expected);
		pg_assert_same($expected, $repeats[$row['id']]['states'] ?? array(), 'entry ' . $row['id']);
		pg_assert_same(array_slice($ids, 0, PG_APPLICATION_REPEATS_SHOWN), array_column($repeats[$row['id']]['others'] ?? array(), 'id'));
	}
}

function test_application_repeats_hold_twenty_thousand_entries_of_one_address()
{
	$rows = array();

	for ($i = 1; $i <= 20000; $i++) {
		$rows[] = _application_repeats_row($i, array('email' => 'office@example.org', 'address' => 'office@example.org', 'contact_id' => 5, 'decision' => $i % 3));
	}

	$started = microtime(true);
	$repeats = pg_application_repeats($rows);

	pg_assert_true(microtime(true) - $started < 5, 'the work grows with the entries, not with their square');
	pg_assert_same(19999, $repeats[1]['count']);
	pg_assert_same(PG_APPLICATION_REPEATS_SHOWN, count($repeats[1]['others']));
	pg_assert_contains('19989', pg_application_repeat_html($repeats[1]), 'the list says how many it leaves out');
}

function test_application_repeats_mark_opens_the_others_and_blames_nobody()
{
	$repeats = pg_application_repeats(array(
		_application_repeats_row(1, array('email' => 'maeve@example.ie', 'decision' => 1, 'reference_code' => 'A<1')),
		_application_repeats_row(2, array('email' => 'maeve@example.ie')),
	));
	$html = pg_application_repeat_html($repeats[2]);

	pg_assert_contains('edit_submitted_form.php?id=1001', $html);
	pg_assert_contains('A&lt;1', $html);
	pg_assert_contains(h(lang('Accepted')), $html);
	pg_assert_contains(h(lang(array('string' => 'Same address: {var:1} more', 'vars' => array(1)))), $html);
	pg_assert_false(strpos($html, 'A<1'), 'the code is escaped');
	pg_assert_same('', pg_application_repeat_html(null), 'an entry with no other looks as before');
}

function test_application_repeats_conflicts_need_an_email_that_goes_now()
{
	$rows = array(
		_application_repeats_row(1, array('email' => 'maeve@example.ie', 'decision' => 1)),
		_application_repeats_row(2, array('email' => 'MAEVE@example.ie', 'decision' => 2)),
		_application_repeats_row(3, array('email' => 'maeve@example.ie')),
		_application_repeats_row(4, array('email' => 'sent@example.ie', 'decision' => 1, 'mailed_at' => 1766000000)),
		_application_repeats_row(5, array('email' => 'sent@example.ie', 'decision' => 2)),
		_application_repeats_row(6, array('email' => 'done@example.ie', 'decision' => 1, 'mailed_at' => 1766000000)),
		_application_repeats_row(7, array('email' => 'done@example.ie', 'decision' => 2, 'mailed_at' => 1766000000)),
		_application_repeats_row(8, array('email' => 'twice@example.ie', 'decision' => 2)),
		_application_repeats_row(9, array('email' => 'twice@example.ie', 'decision' => 2)),
	);
	$conflicts = pg_application_mail_conflicts($rows, array(1, 2, 5, 8, 9));

	pg_assert_same(array('maeve@example.ie', 'sent@example.ie'), array_keys($conflicts));
	pg_assert_same(array(1, 2), array_column($conflicts['maeve@example.ie'], 'id'));
	pg_assert_same(array(), pg_application_mail_conflicts($rows, array(1)), 'the refusal has no text, so it does not go');
	pg_assert_same(array(), pg_application_mail_conflicts($rows, array()));
}

function test_application_repeats_conflict_notice_names_the_number()
{
	$rows = array(
		_application_repeats_row(1, array('email' => 'maeve@example.ie', 'decision' => 1)),
		_application_repeats_row(2, array('email' => 'maeve@example.ie', 'decision' => 2)),
	);
	$html = pg_application_mail_conflict_html($rows, $rows);

	pg_assert_contains(h(lang(array('string' => 'Addresses that get both an acceptance and a refusal: {var:1}', 'vars' => array(1)))), $html);
	pg_assert_contains('edit_submitted_form.php?id=1002', $html);
	pg_assert_same('', pg_application_mail_conflict_html($rows, array($rows[0])));
}

function test_application_repeats_reach_no_reviewer_page()
{
	foreach (array('/application_juror.php', '/includes/fn/application_my_reviews.php', '/includes/fn/application_jurors.php') as $file) {
		pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . $file), 'pg_application_repeat'), $file);
	}
}

function test_application_repeats_mail_queue_asks_once()
{
	$source = pg_test_function_source('pg_application_mail_queue');

	pg_assert_false(strpos($source, 'get_submitter_email_address('), 'no query per waiting e-mail');
	pg_assert_contains('pg_application_repeat_rows(', $source);
}

function test_application_repeats_are_read_once_for_each_tab()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');

	pg_assert_same(2, substr_count($source, 'pg_application_repeat_rows('), 'once on Applications, once on Decisions, outside their row loops');
	pg_assert_same(2, substr_count($source, 'pg_application_repeat_html('));
	pg_assert_same(1, substr_count($source, 'pg_application_mail_conflict_html('));
}
