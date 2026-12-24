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
		require PG_FUNCTIONS_DIR . "/includes/fn/record_old_file.php";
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
