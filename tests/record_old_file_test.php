<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The old address of a file a record's upload field had: where it sends the
 * visitor, and that a visitor who may not open the file learns nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_GET_FILE')) {
	define('PG_GET_FILE', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_old_file.php');

// Asks an address in a process of its own with the database and the access
// rules stubbed: 'photo.jpg' is a kept name, the file it leads to opens for
// $opens. Answers what the request did: the queries (a name replaced by X),
// the headers sent and whether it went on to the site's own 404 page.
function pg_test_old_file_request($name, $opens, $signed_in = false, $kept = true)
{
	$code = '
		define("PG_FUNCTIONS_DIR", "' . addslashes(PG_FUNCTIONS_DIR) . '"); define("PATH", "/site/"); define("URL_SCHEME", "https://"); define("HOSTNAME", "example.test");
		define("USER_LOGGED_IN", ' . ($signed_in ? 'true' : 'false') . '); define("USER_ID", 5);
		$log = array("queries" => array(), "asked" => array(), "headers" => array(), "went_on" => false);
		function e($v) { return addslashes($v); }
		function pg_schema_has($t, $c = null) { return true; }
		function db_item($sql) { global $log; $name = ' . var_export($name, true) . '; $log["queries"][] = preg_replace("/\s+/", " ", str_replace($name, "X", $sql));
			$hit = (strpos($sql, "file_name =") === false) || (' . var_export($kept, true) . ' && strpos($sql, "\'photo.jpg\'") !== false);
			return $hit ? array("id" => "9", "name" => "new one.jpg", "folder" => "3", "attachment" => "1", "form_id" => "1", "form_page_id" => "2", "field_name" => "cover") : null; }
		function pg_file_open_to_everyone($id) { global $log; $log["asked"][] = "everyone"; return ' . var_export($opens === 'everyone', true) . '; }
		function check_view_access($f) { global $log; $log["asked"][] = "view"; return ' . var_export($opens !== 'nobody', true) . '; }
		function check_edit_access($f) { global $log; $log["asked"][] = "edit"; return false; }
		function pg_record_file_designed_access() { global $log; $log["asked"][] = "designed"; return ' . var_export($opens === 'visitor', true) . '; }
		function pg_record_file_own_access() { global $log; $log["asked"][] = "own"; return ' . var_export($opens === 'sender', true) . '; }
		eval(preg_replace(array("/^<\?php/", "/^\s*require_once\(.*$/m"), "", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/record_old_file.php")));
		register_shutdown_function(function () { global $log; $log["status"] = http_response_code(); echo json_encode($log); });
		$_GET = array("page" => ' . var_export($name, true) . ', "w" => "400");
		ob_start(); pg_record_old_file_send(' . var_export($name, true) . '); ob_end_clean();
		$log["went_on"] = true;';

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1'), true);
}

function test_record_old_file_location()
{
	pg_assert_same('/site/bus%20stop.jpg', pg_record_old_file_location('/site/', 'bus stop.jpg', array('page' => 'old.jpg')), 'the name of today');
	pg_assert_same('/new.jpg?w=400&f=webp', pg_record_old_file_location('/', 'new.jpg', array('page' => 'old.jpg', 'w' => '400', 'f' => 'webp')), 'the width asked for stays');
	pg_assert_same('/%2F%2Fevil.test%0D%0A', pg_record_old_file_location('/', "//evil.test\r\n", array()), 'a name is no address');
}

function test_record_old_file_sends_on_who_may_open_it()
{
	foreach (array(array('everyone', false), array('everyone', true), array('visitor', true), array('sender', true)) as $case) {
		$answer = pg_test_old_file_request('photo.jpg', $case[0], $case[1]);
		pg_assert_false($answer['went_on'], $case[0] . ' is sent on');
	}
}

function test_record_old_file_refused_answers_as_an_unknown_name()
{
	foreach (array(array('nobody', false), array('nobody', true), array('visitor', false)) as $case) {
		$refused = pg_test_old_file_request('photo.jpg', $case[0], $case[1]);
		$unknown = pg_test_old_file_request('other.jpg', $case[0], $case[1]);

		pg_assert_true($refused['went_on'], 'goes on to the site\'s own 404 page');
		pg_assert_same($unknown, $refused, 'the same queries, the same access questions, the same answer');
	}

	// A file open to everyone: an unknown name asks as much, and gets nothing.
	$unknown = pg_test_old_file_request('other.jpg', 'everyone');
	pg_assert_true($unknown['went_on'], 'an unknown name is never sent to another record\'s file');
	pg_assert_same(pg_test_old_file_request('photo.jpg', 'everyone', false, false), $unknown, 'a kept name whose file is gone');
}

function test_record_old_file_page_addresses_ask_nothing()
{
	$answer = pg_test_old_file_request('about-us', 'everyone');
	pg_assert_same(array(), $answer['queries'], 'a name without an extension');
}

// What a replacement in the History's reach keeps, on a stubbed database.
function pg_test_old_file_replaced($old_id, $new_id, $attachment = true)
{
	$code = '
		define("PG_FUNCTIONS_DIR", "' . addslashes(PG_FUNCTIONS_DIR) . '");
		$written = array();
		function e($v) { return addslashes($v); }
		function pg_schema_has($t, $c = null) { return true; }
		function db($sql) { global $written; $written[] = preg_replace("/\s+/", " ", trim($sql)); return true; }
		function db_values($sql) { return array(); }
		function db_value($sql) { return (strpos($sql, "attachment = \'1\'") !== false) && ' . var_export($attachment, true) . ' ? "old.jpg" : null; }
		require PG_FUNCTIONS_DIR . "/includes/fn/record_old_address.php";
		eval(preg_replace(array("/^<\?php/", "/^\s*require_once\(.*$/m"), "", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/record_old_file.php")));
		pg_record_old_file_replaced(1, 7, ' . (int) $old_id . ', ' . (int) $new_id . ');
		echo json_encode($written);';

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1'), true);
}

function test_record_old_file_replaced_in_the_preview()
{
	$written = pg_test_old_file_replaced(31, 32);
	pg_assert_same(2, count($written), 'one row a name');
	pg_assert_contains("VALUES ('1', '7', 'old.jpg'", $written[1], 'the record and the field that had it');

	pg_assert_same(array(), pg_test_old_file_replaced(31, 0), 'taken away without a new one');
	pg_assert_same(array(), pg_test_old_file_replaced(0, 32), 'the first picture replaces none');
	pg_assert_same(array(), pg_test_old_file_replaced(31, 31), 'the same one again');
	pg_assert_same(array(), pg_test_old_file_replaced(31, 32, false), 'a library picture keeps its address for itself');
}

function test_record_old_file_the_history_still_holds()
{
	$lookup = pg_test_function_source('pg_record_file_replaced_by');

	foreach (array(
		'forms.complete = 1' => 'an incomplete record sends nobody on',
		'form_data.form_id = form_old_file.form_id AND form_data.form_field_id = form_old_file.form_field_id' => 'the same field of the same record, emptied: no row',
		"files.id != '\" . (int) \$file_id" => 'a picture restored to the old one: no loop',
		"pg_record_file_anonymous_access(\$rows[0]['id'])" => 'everyone may open the new one, by the check get_file.php is held to',
	) as $part => $label) {
		pg_assert_contains($part, $lookup, $label);
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');
	$refusal = strpos($source, "switch (\$file_open['reason']) {");
	$asked = strpos($source, "\$replaced_by = pg_record_file_replaced_by(\$file['id'], \$file['name']);");
	$sent = strpos($source, "pg_record_old_file_location(PATH, \$replaced_by, \$_GET), true, 302);");
	$answer = strpos($source, "get_file_sign_in_redirect('registration_entrance.php');", (int) $asked);

	pg_assert_true(($refusal !== false) && ($refusal < $asked) && ($asked < $sent) && ($sent < $answer), 'asked only where the file is refused, before the refusal');
	pg_assert_contains("header('Cache-Control: private, no-store');", substr($source, (int) $asked, (int) $sent - (int) $asked), 'kept by no cache');
}

function test_record_old_file_history_let_go_keeps_no_name()
{
	// A picture taken away is held by the History too; a name kept when the
	// History goes would lead to one put there later.
	pg_assert_false(strpos(pg_test_function_source('pg_record_revisions_delete_where'), 'pg_record_old_file') !== false, 'names are kept when a file is replaced, never later');
}
