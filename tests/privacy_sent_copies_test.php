<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure does with the number in key code notes and the
 * address of reconciliation letters (includes/fn/privacy_sent_copies.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_sent_copies.php');

function privacy_sent_copies_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_sent_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_sent_copies_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

// Exactly the person's number goes; the note, the code and its use stay.
function test_privacy_sent_key_code_notes()
{
	$notes = array(
		1 => 'WhatsApp template welcome to +905321234567',
		2 => 'WhatsApp template welcome to +9053212345678',
		3 => 'WhatsApp template welcome to +1905321234567',
		4 => "Çağrı aldı, 905321234567'yi aradım; +905321234567 (tekrar)",
		5 => 'WhatsApp template welcome to +905321234568',
		6 => 'Spring 2026',
		7 => '',
	);
	$out = privacy_sent_copies_test_run(array('scope' => array('phones' => array('905321234567')), 'notes' => $notes));

	pg_assert_same(array(1, 4), array_map('intval', $out['first']['notes']), 'the two notes with the number');
	pg_assert_same(array(), $out['second']['notes'], 'a second run finds none');
	$expected = array(1 => 'WhatsApp template welcome to ', 4 => "Çağrı aldı, 'yi aradım;  (tekrar)") + $notes;
	ksort($expected);
	pg_assert_same($expected, $out['notes'], 'only the number is taken out');
	pg_assert_same(7, intval($out['codes']), 'every code stays and can be used');
}

// A number the erasure asks about goes with its tick alone.
function test_privacy_sent_shared_number()
{
	$scope = array('phones' => array('905321234567', '905550001122'), 'number_meant' => array('own' => array('905550001122'), 'address_only' => false));
	pg_assert_same(array('905550001122'), pg_privacy_note_numbers($scope), 'not ticked');
	$scope['number_meant']['address_only'] = true;
	pg_assert_same($scope['phones'], pg_privacy_note_numbers($scope), 'ticked');
	$scope['number_meant'] = null;
	pg_assert_same($scope['phones'], pg_privacy_note_numbers($scope), 'nothing to ask');
	pg_assert_same('', pg_privacy_note_pattern(array('', '123', 'x')), 'no number, nothing to look for');
}

// The notes come in batches, whatever the table holds.
function test_privacy_sent_notes_in_batches()
{
	$notes = array();

	for ($id = 1; $id <= 3000; $id++) {
		$notes[$id] = ($id % 5 === 0) ? 'to +905321234567' : 'to +90532' . str_pad((string) $id, 7, '0', STR_PAD_LEFT);
	}

	$out = privacy_sent_copies_test_run(array('scope' => array('phones' => array('905321234567')), 'notes' => $notes));

	pg_assert_same(600, count($out['first']['notes']), 'every note with the number');
	pg_assert_same(array(), $out['second']['notes'], 'all are done');
	pg_assert_true(intval($out['most']) <= 200, 'no read brings more than a batch');
}

function test_privacy_sent_letters()
{
	$letters = array(1 => array(7, 'ayse@example.com'), 2 => array(7, 'muhasebe@example.com'), 3 => array(8, 'Ayse@example.com'), 4 => array(8, 'bob@example.com'), 5 => array(7, ''), 6 => array(7, str_repeat('a', 64)));
	$out = privacy_sent_copies_test_run(array('scope' => array('account_ids' => array(7), 'plain_emails' => array('ayse@example.com')), 'letters' => $letters));

	pg_assert_same(array(1, 2, 3), array_map('intval', $out['first']['letters']), 'the account\'s letters, and one to the person of another account');
	pg_assert_same(array(), $out['second']['letters'], 'a second run finds none');
	pg_assert_same($out['token'], $out['letters'][1], 'the person token');
	pg_assert_same($out['token'], $out['letters'][3], 'the same one');
	pg_assert_true(pg_privacy_is_person_token($out['letters'][2]) && ($out['letters'][2] !== $out['token']), 'each address has its own');
	pg_assert_same(array('bob@example.com', '', str_repeat('a', 64)), array($out['letters'][4], $out['letters'][5], $out['letters'][6]), 'the others are as they were');
}

// The screen that lists the letters says the address was erased.
function test_privacy_sent_letters_reader()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/files.php');
	pg_assert_contains("'sent_to' => pg_privacy_shown_address(\$row['sent_to'], 'words')", $source, 'the file manager reads it through the one reader');
}

// A copy that was cleaned is no record kept of the person, and no retention
// rule reaches it.
function test_privacy_sent_copies_and_imports_are_named()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');

	foreach (array('import_items', 'import_files', 'key_code_notes', 'erp_reconciliation_log') as $key) {
		$spec = pg_privacy_erase_tables()[$key];
		pg_assert_true(isset(pg_privacy_erase_labels()[$key]), $key . ' has its name');
		pg_assert_true(in_array($key, pg_privacy_rules_never_entries(), true), $key . ': no retention rule reaches it');
		pg_assert_same(array(), pg_privacy_request_gather_lists('erase', array('tables' => array($key => array('action' => $spec['action'], 'rows' => 1))))[($spec['action'] === 'delete') ? 'deleted' : 'kept'], $key . ' is not in the answer');
	}

	pg_assert_true(function_exists('_pg_privacy_erase_apply_key_code_notes') && function_exists('_pg_privacy_erase_apply_import_items'), 'written row by row');
	pg_assert_true(function_exists(pg_privacy_erase_tables()['import_files']['files']), 'the files have their function');
}
