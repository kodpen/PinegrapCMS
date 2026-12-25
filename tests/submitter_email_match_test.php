<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the form item view (its rule in includes/forms/submitted_form_form.php),
 * get_file.php and add_comment.php grant
 * a member the submitter's or a watcher's rights by e-mail address only when
 * the member has an address: a submission with no connect-to-contact e-mail field gives
 * no row (null), which the old mb_strtolower() comparison turned into '' and
 * matched against an account with no stored address; a watcher row added by
 * user id carries a blank address, which matched the same account.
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

// get_file.php never loads includes/fn/, so the helper must sit in the
// shared authentication file both sides include.
function test_submitter_email_match_helper_is_shared()
{
	$shared = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/authentication.php');
	$auth   = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');

	pg_assert_same(1, preg_match_all('/function\s+pg_email_address_matches\s*\(/', $shared), 'defined in includes/authentication.php');
	pg_assert_same(0, preg_match_all('/function\s+pg_email_address_matches\s*\(/', $auth), 'not defined twice');
}

// Every submitter check asks the helper instead of comparing lowercased
// strings, and every watcher lookup by address skips a blank address.
function test_submitter_email_match_endpoints_use_helper()
{
	$files = array('includes/forms/submitted_form_form.php' => 1, 'add_comment.php' => 1);

	foreach ($files as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match_all('/mb_strtolower\(\s*USER_EMAIL_ADDRESS\s*\)/', $source), $file . ': no lowercased comparison');
		pg_assert_same($count, preg_match_all('/pg_email_address_matches\(\s*pg_proven_email_address\(\s*USER_ID\s*,\s*USER_EMAIL_ADDRESS\s*\)\s*,\s*\$submitter_email_address\s*\)/', $source), $file . ': submitter checks use the helper');
		pg_assert_same(0, preg_match_all('/OR \(email_address = /', $source), $file . ': no watcher lookup on a bare address');
		pg_assert_same($count, preg_match_all("/OR \\(\\(\" \\. pg_email_address_sql\\('email_address', [^\\n]*\\) AND \\(email_address != ''\\)\\)/", $source), $file . ': watcher lookups by address skip a blank address');
	}
}

// The two lookups get_file.php's answer makes by address, and the visitor a
// classic list's filters compare with (includes/fn/file_open.php).
function test_submitter_email_match_file_open()
{
	$proven = "pg_proven_email_address(\$viewer['id'], \$viewer['row']['email_address'])";

	pg_assert_contains('pg_email_address_matches(' . $proven, pg_test_function_source('pg_file_open_record_address'), 'the submitter');
	pg_assert_contains("OR ((\" . pg_email_address_sql('email_address', " . $proven . ") . \") AND (email_address != ''))", pg_test_function_source('pg_file_open_record_watched'), 'a watcher, never by a blank address');
	pg_assert_contains("'email_address' => " . $proven, pg_test_function_source('pg_file_open_list_shows'), 'a list\'s filters');
}

// Every reader that ties a record to the member by address asks whether the
// account has proven it: the count is the submitter check plus the watcher
// lookups of the file, and none reads the stored address on its own.
function test_submitter_email_match_readers_ask_proven_address()
{
	$proven = '/pg_proven_email_address\(\s*USER_ID\s*,\s*USER_EMAIL_ADDRESS\s*\)/';
	$files = array(
		'includes/forms/submitted_form_form.php' => 2,
		'add_comment.php' => 2,
		'add_or_remove_watcher.php' => 6,
		'get_form_list_view.php' => 2,
		'get_page.php' => 2,
		'get_form_view_directory_screen_content.php' => 2,
		'get_page_content.php' => 2,
		'includes/fn/application_decisions.php' => 1,
	);

	foreach ($files as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, preg_match_all($proven, $source), $file . ': every address reader asks the proven address');
		pg_assert_same(0, preg_match_all('/pg_email_address_matches\(\s*USER_EMAIL_ADDRESS/', $source), $file . ': no submitter check on the stored address');
		pg_assert_same(0, preg_match_all('/email_address = \'"\s*\.\s*(?:escape|e)\(\s*USER_EMAIL_ADDRESS/', $source), $file . ': no watcher lookup on the stored address');
	}
}

// The designed record view and comments widget, which take the viewer from
// pg_preview_as_viewer(). A watcher by user id is asked for even when the
// account has no proven address.
function test_submitter_email_match_designed_readers()
{
	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = strpos($widgets, 'function pg_sw_submitted_form_visible(');
	$body = substr($widgets, $start, strpos($widgets, "\n}\n", $start) - $start);

	pg_assert_contains("\$email = pg_proven_email_address(\$user_id, \$viewer['email']);", $body, 'the record view asks the proven address');
	pg_assert_contains('pg_email_address_matches($email, $submitter_email)', $body, 'the submitter by that address');
	pg_assert_contains("pg_viewer_email_match_sql('email_address', \$email)", $body, 'the watcher by that address');
	pg_assert_same(0, substr_count($body, "if (\$email === '') return false;"), 'a watcher by user id needs no address');

	$comments = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_comments.php');

	pg_assert_contains('$proven_email = pg_proven_email_address($user_id, $email);', $comments, 'the comments widget asks the proven address');
	pg_assert_contains('pg_email_address_matches($proven_email, $submitter_email)', $comments, 'who manages the watchers');
	pg_assert_contains("pg_email_address_sql('email_address', \$proven_email)", $comments, 'who is a watcher');
}
