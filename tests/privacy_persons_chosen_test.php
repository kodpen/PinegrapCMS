<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that every section of a person's data copy follows the
 * persons chosen, and that an erasure takes the same records
 * (pg_privacy_export_collect(), pg_privacy_erase_where()).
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

/**
 * What tests/helpers/privacy_persons_chosen_run.php answers, null without
 * pdo_sqlite.
 */
function _privacy_persons_chosen_run()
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
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_persons_chosen_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

function test_privacy_persons_chosen_the_copy_follows_them()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	pg_assert_same(array(31, 33, 35), $got['ayla']['copy'], 'by the name, the account and the order');
	pg_assert_same(array(32, 34, 36), $got['bora']['copy'], 'the other person in their place');
	pg_assert_same(array(31, 32, 33, 34, 35, 36), $got['both']['copy'], 'both ticked');
	pg_assert_same(array(31, 33, 35, 37), $got['address_only']['copy'], 'one without a name with its own tick');
	pg_assert_same(array(41, 42, 43), $got['solo']['copy'], 'an address of one person: all of it');
}

function test_privacy_persons_chosen_what_is_left_out_is_counted()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	foreach (array('ayla' => 1, 'bora' => 1, 'both' => 1, 'address_only' => 0, 'solo' => 0) as $case => $left) {
		pg_assert_same($left, $got[$case]['copy_left'], $case);
	}
}

function test_privacy_persons_chosen_the_erasure_agrees()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	foreach ($got as $case => $took) {
		pg_assert_same($took['erase'], $took['copy'], $case);
		pg_assert_same($took['erase_left'], $took['copy_left'], $case . ': left out');
	}
}

function test_privacy_persons_chosen_no_section_reads_an_address_alone()
{
	preg_match_all('/_pg_privacy_export_in\([^()]*\$(?:emails|phones)\b[^()]*\)/', pg_test_function_source('pg_privacy_export_collect'), $found);
	pg_assert_same(array(), $found[0], 'pg_privacy_address_where() asks whose the record is');
}
