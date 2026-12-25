<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a form list's viewer filter matches a record to the viewer by
 * e-mail address only when the address is not blank: a member without a
 * stored address must not see every record whose contact e-mail is empty or
 * that someone follows by user id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/email_sql.php');

// A blank or missing viewer address gives a condition that is always false.
function test_form_list_viewer_email_blank_address()
{
	pg_assert_same('(TRUE = FALSE)', pg_viewer_email_match_sql('watchers.email_address', ''), 'blank address');
	pg_assert_same('(TRUE = FALSE)', pg_viewer_email_match_sql('watchers.email_address', '   '), 'whitespace only');
	pg_assert_same('(TRUE = FALSE)', pg_viewer_email_match_sql('watchers.email_address', null), 'no address');
}

// A stored address matches the column, never a blank column value, and is escaped.
function test_form_list_viewer_email_stored_address()
{
	pg_assert_same(
		"((watchers.email_address = 'a@example.com') AND (watchers.email_address != ''))",
		pg_test_email_sql_plain(pg_viewer_email_match_sql('watchers.email_address', 'a@example.com')),
		'stored address'
	);
	pg_assert_same(true, strpos(pg_viewer_email_match_sql('x', "o'neil@example.com"), "o\\'neil@example.com") !== false, 'quote escaped');
}

// Every reader of the viewer filter builds its e-mail clauses with the helper:
// no direct comparison with the viewer's address is left.
function test_form_list_viewer_email_readers_use_helper()
{
	$readers = array(
		'get_form_list_view.php' => 'USER_EMAIL_ADDRESS',
		'get_page.php' => 'USER_EMAIL_ADDRESS',
		'get_form_view_directory_screen_content.php' => 'USER_EMAIL_ADDRESS',
		'includes/fn/widgets.php' => '$umail',
	);

	foreach ($readers as $file => $address) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$quoted = preg_quote($address, '/');

		pg_assert_same(0, preg_match_all("/=\\s*'\"\\s*\\.\\s*(escape|e)\\(\\s*$quoted\\s*\\)/", $source), "$file: no direct comparison with the viewer address");
		if ($file === 'includes/fn/widgets.php') {
			continue;
		}

		pg_assert_same(2, preg_match_all("/pg_viewer_email_match_sql\\(/", $source), "$file: submitter and watcher clauses use the helper");
		pg_assert_same(2, preg_match_all("/, pg_proven_email_address\\(USER_ID, USER_EMAIL_ADDRESS\\)\\)/", $source), "$file: both clauses take the proven address");
	}
}

// The designed list widget takes the viewer's proven address once for both clauses.
function test_form_list_viewer_email_widget_proven_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = strpos($source, '$umail   =');

	pg_assert_same(1, substr_count($source, '$umail   ='), 'one viewer address');
	pg_assert_contains("\$umail   = pg_proven_email_address(\$uid, \$viewer['email']);", substr($source, $start, 100), 'the proven address');
	pg_assert_same(2, preg_match_all("/pg_viewer_email_match_sql\\([^;]*?\\\$umail\\)/s", $source), 'submitter and watcher clauses use it');
}
