<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records an export and an erasure find by the old number of
 * a contact that was deleted before (includes/fn/privacy_old_numbers.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

/**
 * What tests/helpers/privacy_old_numbers_run.php answers, null without
 * pdo_sqlite.
 */
function _privacy_old_numbers_run()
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
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_old_numbers_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

/** The records a request takes: orders, submissions, mails; the export's the same. */
function _privacy_old_numbers_takes(array $expected, array $got, $how)
{
	pg_assert_same($expected, array($got['orders'], $got['forms'], $got['mails']), $how . ': the erasure');
	pg_assert_same(array($expected[0], $expected[1]), array($got['export']['orders'], $got['export']['forms']), $how . ': the export gives the same');
}

function test_privacy_old_numbers_of_a_deleted_contact()
{
	$got = _privacy_old_numbers_run();

	if ($got === null) {
		return;
	}

	foreach (array('deleted', 'spelt', 'back', 'back_by_id', 'merged') as $how) {
		_privacy_old_numbers_takes(array(array(70, 71), array(170, 171), array(270)), $got[$how], $how);
		pg_assert_same(false, $got[$how]['choose'], $how . ': one person');
		pg_assert_same(2, $got[$how]['old_left'], $how . ': what was written under the number later is counted');
		pg_assert_same(array(7), $got[$how]['numbers'], $how);
	}

	pg_assert_same(array(), $got['deleted']['contacts'], 'the old number is no contact of theirs');
	_privacy_old_numbers_takes(array(array(71), array(), array()), $got['no_line'], 'no delete line of this address');
}

function test_privacy_old_numbers_of_a_shared_address()
{
	$got = _privacy_old_numbers_run();

	if ($got === null) {
		return;
	}

	foreach (array('shared', 'shared_cannot_ask', 'both_gone') as $how) {
		pg_assert_same(true, $got[$how]['choose'], $how . ': who is meant is asked');
		pg_assert_same(array(array(), array(), array()), array(array_values(array_intersect($got[$how]['orders'], array(70, 79))), $got[$how]['forms'], $got[$how]['mails']), $how . ': nothing by the old number');
		pg_assert_same(array(array(), array()), array($got[$how]['numbers'], $got[$how]['export']['forms']), $how);
	}

	// Without the tick they are counted beside the records of the address.
	pg_assert_same(array(array(), array(), 5, 2), array($got['shared_name']['forms'], $got['shared_name']['mails'], $got['shared_name']['left'], $got['shared_name']['old_left']));
	_privacy_old_numbers_takes(array(array(70, 71), array(170, 171), array(270)), $got['shared_ticked'], 'with the tick');
	pg_assert_same(0, $got['shared_ticked']['left']);
	_privacy_old_numbers_takes(array(array(70, 71, 79), array(170, 171, 179), array(270, 279)), $got['both_gone_ticked'], 'two deleted, with the tick');
}

function test_privacy_old_numbers_given_out_again()
{
	$got = _privacy_old_numbers_run();

	if ($got === null) {
		return;
	}

	foreach (array('again', 'again_gone') as $how) {
		_privacy_old_numbers_takes(array(array(70, 71), array(170, 171), array()), $got[$how], $how);
		pg_assert_same(1, $got[$how]['old_left'], $how . ': the one without a day is counted');
		pg_assert_same(array(), $got[$how]['numbers'], $how . ': the number says nothing where there is no day');
	}

	_privacy_old_numbers_takes(array(array(90), array(190), array()), $got['again_gone_holder'], 'the later holder has their own alone');
}

function test_privacy_old_numbers_spans()
{
	$line = array('id' => 5, 'contact_id' => 7, 'at' => 1000, 'email' => 'ada@example.com');
	$row = function ($id, $action, $at) {
		return array('id' => $id, 'entity_id' => 7, 'created_at' => $at, 'action' => $action);
	};

	pg_assert_same(array('spans' => array(7 => array(array(0, 1000))), 'again' => array(), 'alone' => array(7)),
		pg_privacy_old_spans(array($line), array($row(3, 'update', 900), $row(5, 'delete', 1000)), array()), 'one holder');
	pg_assert_same(array('spans' => array(7 => array(array(400, 1000))), 'again' => array(), 'alone' => array()),
		pg_privacy_old_spans(array($line), array($row(2, 'delete', 400), $row(5, 'delete', 1000)), array()), 'somebody before');
	pg_assert_same(array(7), pg_privacy_old_spans(array($line), array($row(5, 'delete', 1000), $row(6, 'create', 1000)), array())['again'], 'somebody since');
	pg_assert_same(array(7), pg_privacy_old_spans(array($line), array($row(5, 'delete', 1000)), array(7))['again'], 'somebody has it now');

	$spans = array('spans' => array(7 => array(array(400, 1000))), 'again' => array(7), 'alone' => array());
	$rows = array_map(function ($made) {
		return array('id' => $made + 1, 'contact_id' => 7, 'made' => $made);
	}, array(0, 400, 401, 1000, 1001));
	pg_assert_same(array('ids' => array(402, 1001), 'left' => 1), pg_privacy_old_sort($rows, $spans), 'only while they held it');
}

// Every section that finds by a contact's number has its place in the list,
// and the scope carries it under the name the erasure reads.
function test_privacy_old_numbers_cover_the_sections()
{
	$tables = pg_privacy_old_tables();

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		$table = $spec['table'] ?? $key;

		if ((($spec['find']['contact_id'] ?? '') === 'contact_ids') && !in_array($table, array('contacts_contact_groups_xref', 'opt_in'), true)) {
			pg_assert_true(isset($tables[$table]), $table . ' is looked through');
		}
	}

	$scope = pg_privacy_old_scope(array('old' => array('rows' => array('orders' => array(4)), 'numbers' => array(7), 'left' => 0)));
	pg_assert_same(array(array(4), array(7), array()), array($scope['old_orders_ids'], $scope['old_contact_ids'], $scope['old_forms_ids']));
	pg_assert_same('((`contact_id` IN (3) OR `id` IN (4)))', pg_privacy_erase_where(array('contact_id' => 'contact_ids'), array('contact_ids' => array(3)) + $scope, 'orders'));
	pg_assert_same('(`contact_id` IN (3))', pg_privacy_erase_where(array('contact_id' => 'contact_ids'), array('contact_ids' => array(3)) + $scope, 'forms'));
	pg_assert_same('', pg_privacy_scope_contact_rows('forms', $scope), 'nothing to look for');
	pg_assert_same(array(3, 7), pg_privacy_scope_contact_numbers(array('contact_ids' => array(3)) + $scope));
	pg_assert_same('', pg_privacy_old_left_text(0));
	pg_assert_contains('3', pg_privacy_old_left_text(3));
}

// The erasure's line of the audit trail holds how many were left out, as a
// number under a key of its own: `left` counts a shared address's records.
function test_privacy_old_numbers_left_out_are_in_the_audit_line()
{
	pg_assert_same(array(), pg_privacy_old_left_entry(array('old' => array('left' => 0))), 'nothing left out');
	pg_assert_same(array(), pg_privacy_old_left_entry(array()), 'nobody deleted before');

	$found = array('old' => array('rows' => array('orders' => array(4)), 'numbers' => array(7), 'left' => 3));
	pg_assert_same(array('old_number_left' => 3), pg_privacy_old_left_entry($found), 'the number alone');

	$scope = array('tokens' => array(str_repeat('a', 64)), 'user_ids' => array(), 'contact_ids' => array());
	$entry = pg_privacy_erase_audit_entry($scope, array(), 2, array(str_repeat('b', 64)), array(), pg_privacy_old_left_entry($found));
	pg_assert_same(array(3, 2), array($entry['old_number_left'], $entry['left']), 'beside the count of a shared address');
	pg_assert_false(array_key_exists('old_number_left', pg_privacy_erase_audit_entry($scope, array())));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
	pg_assert_same(1, preg_match('/pg_audit\(\'erase\', \'person\'.*pg_privacy_old_left_entry\(\$found\)/', $source), 'the erasure writes it');
}

// The words of the API's delete send an erasure request to the panel.
function test_privacy_old_numbers_api_delete_says_what_stays()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$from = strpos($source, "'id'      => 'customers.delete',");
	$text = substr($source, (int) $from, 1800);

	pg_assert_false(strpos($text, 'received outside the panel') !== false);
	pg_assert_contains('forms they submitted', $text);
	pg_assert_contains('under Personal data erasure', $text);
}
