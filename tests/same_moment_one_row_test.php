<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows that are looked for and then written: a volunteer's
 * profile, a waiting feedback question, an account opened by a sign-up. Two
 * requests at one moment both found nothing and wrote two.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/php_run.php';

// Runs $call against a database where the other request, finished while this
// one waited for its lock, wrote the row: $row_sql finds it only inside the
// lock. Answers the call's value and what was asked of the database.
function same_moment_run($functions, $stand_ins, $row_sql, $call)
{
	$source = '';

	foreach ($functions as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
		class db { public static $con = null; }
		$GLOBALS["did"] = array();
		$GLOBALS["locked"] = false;
		function e($value) { return addslashes((string) $value); }
		function lang($text) { return $text; }
		function mysqli_insert_id_stand_in() { return 7; }
		function db_value($sql) {
			if (strpos($sql, "GET_LOCK(") !== false) { $GLOBALS["locked"] = true; $GLOBALS["did"][] = "lock"; return 1; }
			if (strpos($sql, "RELEASE_LOCK(") !== false) { $GLOBALS["locked"] = false; $GLOBALS["did"][] = "release"; return 1; }
			if (strpos($sql, ' . var_export($row_sql, true) . ') !== false) { return ($GLOBALS["locked"] && $GLOBALS["other"]) ? 1 : 0; }
			return 0;
		}
		function db($sql) { $GLOBALS["did"][] = strtok($sql, "(") . ($GLOBALS["locked"] ? "locked" : "open"); return true; }
		function db_q($sql, $values = array()) { return db($sql); }
		' . $stand_ins . str_replace('mysqli_insert_id(db::$con)', 'mysqli_insert_id_stand_in()', $source) . '
		$answers = array();
		foreach (array(true, false) as $other) {
			$GLOBALS["other"] = $other;
			$GLOBALS["did"] = array();
			$value = ' . $call . ';
			$answers[] = array($value, $GLOBALS["did"]);
		}
		echo json_encode($answers);');
}

function test_same_moment_a_volunteer_applies_once()
{
	$answers = same_moment_run(array('pg_volunteer_application_record'), '
		function pg_volunteer_ready() { return true; }
		function pg_contact_since_sql($table, $contacts, $alias = "", $keep = "") { return ""; }
		function pg_volunteer_programme_decode($row) { return $row; }
		function pg_volunteer_application_values($answers, $fields) { return array("skills" => array(), "hours" => array()); }
		function pg_application_entry_answers($rows) { return array(); }
		function pg_volunteer_announce($event, $id) { $GLOBALS["did"][] = $event . " " . $id; }
		function db_items($sql) { return (strpos($sql, "volunteer_programmes") !== false) ? array(array("id" => 4, "form_fields" => array())) : array(); }
		', 'FROM volunteers', 'pg_volunteer_application_record(3, 31, 80)');

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(0, array('lock', 'release')), $answers[0], 'the other request wrote the profile: none more, nothing announced');
	pg_assert_same(array(1, array('lock', 'INSERT INTO volunteers locked', 'release', 'volunteer.applied 7')), $answers[1], 'the first one is written inside the lock');
}

function test_same_moment_a_feedback_question_waits_once()
{
	$answers = same_moment_run(array('pg_feedback_queue'), '
		const PG_FEEDBACK_QUEUED = 0;
		function pg_feedback_key() { return "k"; }
		function pg_feedback_queue_row($survey, $record, $facts, $now, $zone) { return array("survey_id" => 2, "person_hash" => "aa", "due_at" => 900); }
		function pg_feedback_set_due($id, $due_at, $key) { $GLOBALS["did"][] = "due " . $id; }
		', 'FROM feedback_responses', 'pg_feedback_queue(array(), array(), array(), 1)');

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(0, array('lock', 'release')), $answers[0], 'the other request queued it: none more');
	pg_assert_same(array(7, array('lock', 'INSERT INTO feedback_responses locked', 'release', 'due 7')), $answers[1], 'the first one is written inside the lock');
}

function test_same_moment_an_address_signs_up_once()
{
	$answers = same_moment_run(array('pg_member_sign_up_taken', 'pg_member_register_write'), '
		class one_form { public $errors = array(); function get_field_value($name) { return ($name === "username") ? "ada" : ""; } function mark_error($name, $text = "") { $this->errors[] = $name; } }
		function pg_member_username_free($form) { return true; }
		function pg_link_request_address_known($email) { return db_value("SELECT 1 FROM user") > 0; }
		function same_moment_sign_up() {
			$form = new one_form();
			if (!$GLOBALS["other"]) { return pg_member_sign_up_taken($form, "ada@example.org", true); }
			return array(pg_member_register_write($form, array(), "ada@example.org")["taken"], $form->errors);
		}
		', 'FROM user', 'same_moment_sign_up()');

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(array('email', array('email', 'email_verify')), array('lock', 'release')), $answers[0], 'the address was taken meanwhile: said on the form, nothing written');
	pg_assert_same('', $answers[1][0], 'an address nobody took goes on');
}

function test_same_moment_an_account_is_written_inside_the_lock()
{
	$source = pg_test_function_source('pg_member_register_write');
	$lock = strpos($source, 'SELECT GET_LOCK(');
	$ask = strpos($source, 'pg_member_sign_up_taken(');
	$create = strpos($source, 'create_member_user(');

	pg_assert_true(($lock !== false) && ($lock < $ask) && ($ask < $create), 'asked again inside the lock');
	pg_assert_true(strpos($source, 'RELEASE_LOCK(', $create) !== false, 'given back after the account is written');
}
