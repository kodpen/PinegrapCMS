<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for add_or_remove_watcher.php: the thread a watcher is added to, the
 * watcher lookups by e-mail address, and the manager's add box.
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

function pg_test_watcher_handler_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_or_remove_watcher.php');
}

// The watchers.item_type enum stores "Submitted_Form" as submitted_form, but
// the handler compared it in PHP as another type, so on a designed record
// page a hand-made post skipped the record's access check. A watcher may only
// be added to a thread the page shows this visitor, as a comment may.
function test_watcher_add_asks_the_comment_thread()
{
	$decision = pg_comment_thread_decision('standard', true, 'Submitted_Form', 5, 5, false);
	pg_assert_false($decision['accept'], 'another spelling of the type is refused on a record view page');
	pg_assert_same('item_type', $decision['refusal'], 'refused for its type');

	$decision = pg_comment_thread_decision('standard', true, 'submitted_form', 5, 5, false);
	pg_assert_same('record', $decision['refusal'], 'a record the visitor may not see is refused');

	$source = pg_test_watcher_handler_source();
	pg_assert_contains('$watcher_thread = pg_comment_thread_verify($page_id, $page_type, $item_type, $item_id);', $source, 'the handler asks the comment thread check');
	pg_assert_same(false, strpos($source, "function_exists('pg_sw_record_comment_context')"), 'no own widget lookup for a posted submitted_form only');
	pg_assert_contains("\$item_type = \$watcher_thread['item_type'];", $source, 'the accepted type is stored, not the posted spelling');
	pg_assert_contains("\$item_id = \$watcher_thread['item_id'];", $source, 'the accepted id is stored');

	// The check comes after the page gates and before either add.
	$verify = strpos($source, '$watcher_thread = pg_comment_thread_verify(');
	pg_assert_true($verify > strpos($source, 'pg_page_view_access($page_id, $folder_id) == false'), 'after the page gates');
	pg_assert_true($verify < strpos($source, 'if ($management == TRUE)'), 'before the manager and self branches');
}

// A watcher added by user id has email_address = ''. A lookup by the member's
// address without "email_address != ''" let a member with no stored address
// pass a record's submitter security on any record somebody follows by user
// id, and told them they were already watching (or that they stopped) a
// thread they never watched.
function test_watcher_lookups_by_address_skip_blank_addresses()
{
	$source = pg_test_watcher_handler_source();

	pg_assert_same(0, preg_match('/OR \(email_address = \'" \. escape\(USER_EMAIL_ADDRESS\)/', $source), 'the view access lookup no longer matches a blank address');
	pg_assert_contains("OR ((\" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . \") AND (email_address != ''))", $source, 'the view access lookup skips blank addresses');
	pg_assert_same(3, substr_count($source, "|| ((\" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . \") && (email_address != ''))\n                )\n                AND (page_id IN (\" . \$sql_watch_pages . \"))"), 'both self lookups and the self delete skip blank addresses');
}

// A manager's add with the box left empty looked up "user_username = ''
// OR user_email = ''" and made the first account without a stored address a
// watcher of the thread, so its comment mail (and on a record page with
// submitter security, the record) reached an account nobody named.
function test_watcher_manager_add_refuses_an_empty_box()
{
	$source = pg_test_watcher_handler_source();
	$blank = strpos($source, "if (trim((string) \$username_or_email_address) === '') {");
	pg_assert_true($blank !== false, 'an empty box is refused');
	pg_assert_true($blank < strpos($source, "OR (\" . pg_email_address_sql('user_email', \$username_or_email_address)"), 'before the account lookup');
}

// A manager adding a member by username or address who already follows the
// thread by that address (a row with the address, no user id) got a second
// row: the watcher list showed the person twice.
function test_watcher_manager_add_counts_the_address_row()
{
	$source = pg_test_watcher_handler_source();
	pg_assert_contains('"SELECT user_id, user_email', $source, 'the account address is read');
	pg_assert_contains("(user_id = ?)\n                        \" . (\$address_quiet ? '' : \"OR ((\" . pg_email_address_sql('email_address', \$row['user_email']) . \") AND (email_address != ''))\") . \"", $source, 'an address row of the account counts as already added, but on a site that does not say whether an address has an account');
}
