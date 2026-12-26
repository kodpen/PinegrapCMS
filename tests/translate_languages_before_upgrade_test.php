<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_tr_languages() in includes/fn/translate.php between the new
 * files and the finished upgrade steps: a site_languages table that is not
 * made yet means a site without languages, any other failed read is a fault.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs pg_tr_languages(false) twice in a process of its own, in a namespace
// where stand-ins answer for the database. $errno is the error every read
// fails with, 0 for a read that gives one language. The helpers that end a
// request on a failed query print "fault" here; "error" is what the
// connection still says at the end.
function _tr_languages_gap_run($pending, $errno)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
	preg_match('/^function pg_tr_languages\(.*?^\}/ms', $source, $match);

	return pg_test_php_run('function pg_schema_upgrade_pending() { return ' . var_export((bool) $pending, true) . '; } eval(' . var_export('namespace PgGap;'
		. 'class db { public static $con = true; }'
		. 'class Rows { public $rows = array(array("code" => "de", "prefix" => "", "enabled" => 1)); }'
		. '$reads = 0; $errno = 0; $answers = array();'
		. 'function say($fault) { echo json_encode(array("fault" => $fault, "reads" => $GLOBALS["reads"], "answers" => $GLOBALS["answers"], "error" => $GLOBALS["errno"])); exit; }'
		. 'function read() { $GLOBALS["reads"]++; $GLOBALS["errno"] = ' . (int) $errno . '; return $GLOBALS["errno"] ? false : new Rows(); }'
		. 'function pg_tr_ready() { return true; }'
		. 'function mysqli_errno($con) { return $GLOBALS["errno"]; }'
		. 'function mysqli_fetch_assoc($result) { return array_shift($result->rows); }'
		. 'function pg_db_failed($reason = null) { say(true); }'
		. 'function db_q($sql, array $params = array()) { if (strpos($sql, "site_languages") !== false) { return read(); } $GLOBALS["errno"] = 0; return true; }'
		. 'function db_items($sql) { $result = read(); if ($result === false) { pg_db_failed(); } return $result->rows; }'
		. ($match[0] ?? '')
		. '$answers[] = array_keys(pg_tr_languages(false)); $answers[] = array_keys(pg_tr_languages(false)); say(false);', true) . ');');
}

function test_a_site_whose_languages_table_is_not_made_yet_has_no_languages()
{
	pg_assert_same(array('fault' => false, 'reads' => 1, 'answers' => array(array(), array()), 'error' => 0), _tr_languages_gap_run(true, 1146));
}

function test_a_missing_languages_table_is_a_fault_once_the_steps_have_run()
{
	pg_assert_same(array('fault' => true, 'reads' => 1, 'answers' => array(), 'error' => 1146), _tr_languages_gap_run(false, 1146));
}

// 1142 no right to read, 2006 connection lost, 1194 table damaged.
function test_another_failure_before_the_steps_is_a_fault_as_well()
{
	foreach (array(1142, 1194, 2006) as $errno) {
		pg_assert_same(array('fault' => true, 'reads' => 1, 'answers' => array(), 'error' => $errno), _tr_languages_gap_run(true, $errno), 'error ' . $errno);
	}
}

function test_the_languages_are_read_in_the_gap_when_the_table_is_there()
{
	$languages = array('fault' => false, 'reads' => 1, 'answers' => array(array('de'), array('de')), 'error' => 0);

	pg_assert_same($languages, _tr_languages_gap_run(true, 0));
	pg_assert_same($languages, _tr_languages_gap_run(false, 0));
}
