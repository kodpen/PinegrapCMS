<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests when an account's e-mail address counts for a submitted form's
 * record: only when it is proven (user.user_email_verified_at above 0), and
 * always while the column is not there yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function test_proven_email_verified_at_values()
{
	pg_assert_same(false, pg_email_verified_at_counts(0), 'not proven');
	pg_assert_same(false, pg_email_verified_at_counts('0'), 'not proven, as the database gives it');
	pg_assert_same(false, pg_email_verified_at_counts(''), 'no value');
	pg_assert_same(true, pg_email_verified_at_counts(1), 'the account existed before the column');
	pg_assert_same(true, pg_email_verified_at_counts('1'), 'the same, as the database gives it');
	pg_assert_same(true, pg_email_verified_at_counts(1766448000), 'proven at a time');
	pg_assert_same(true, pg_email_verified_at_counts(null), 'no column yet');
}

// No account or no address gives nothing, without asking the database.
function test_proven_email_address_needs_account_and_address()
{
	pg_assert_same('', pg_proven_email_address(0, 'a@example.com'), 'no account');
	pg_assert_same('', pg_proven_email_address('', 'a@example.com'), 'signed out');
	pg_assert_same('', pg_proven_email_address(5, ''), 'no address');
	pg_assert_same('', pg_proven_email_address(5, '   '), 'whitespace only');
	pg_assert_same('', pg_proven_email_address(5, null), 'null address');
}

// A record filter on the viewer matches only when the viewer is known: with
// nobody signed in, an account without an address or an address that is not
// proven it matches no record, whichever way the filter asks for a match.
function test_viewer_filter_needs_viewer()
{
	pg_assert_same('a@example.com', pg_filter_viewer_value('a@example.com'), 'a proven address');
	pg_assert_same('jane', pg_filter_viewer_value('jane'), 'a signed-in username');
	pg_assert_same('0', pg_filter_viewer_value('0'), 'a value that only looks empty');

	foreach (array('', '   ', null) as $blank) {
		$value = pg_filter_viewer_value($blank);

		pg_assert_same(pg_filter_unknown_viewer(), $value, 'not known: the value of this request');
		pg_assert_same(1, preg_match('/^unknown-viewer-[0-9a-f]{32}$/', $value), 'made at random, not a fixed text');

		foreach (array('contains', 'is equal to', 'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to') as $operator) {
			pg_assert_same('(TRUE = FALSE)', prepare_sql_operation($operator, 'x', $value), $operator . ' matches no record');
		}

		foreach (array('is not equal to', 'does not contain') as $operator) {
			pg_assert_same('(TRUE = TRUE)', prepare_sql_operation($operator, 'x', $value), $operator . ' is true for every record');
		}
	}

	pg_assert_same("IFNULL(x, '') = 'a@example.com'", prepare_sql_operation('is equal to', 'x', 'a@example.com'), 'any other value compares as before');
	pg_assert_same("IFNULL(x, '') = ''", prepare_sql_operation('is equal to', 'x', ''), 'a filter on an empty field compares as before');
}

// Both dynamic values with nobody signed in, and signed in. The panel's
// reports keep what they read.
function test_viewer_filter_dynamic_values()
{
	$had = array_key_exists('sessionusername', $_SESSION ?? array());
	$old = $had ? $_SESSION['sessionusername'] : null;

	unset($_SESSION['sessionusername']);
	pg_assert_same(pg_filter_unknown_viewer(), get_dynamic_value('viewer'), 'signed out');
	pg_assert_same(pg_filter_unknown_viewer(), get_dynamic_value('viewers email address'), 'signed out, address');
	pg_assert_same('', pg_report_dynamic_value('viewer', '', 'username'), 'a report, signed out');
	pg_assert_same('', pg_report_dynamic_value('viewers email address', '', 'email address'), 'a report, signed out, address');
	list($today, $given) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array(date('Y-m-d'), get_dynamic_value('current date'));
	});
	pg_assert_same($today, $given, 'a date value');

	$_SESSION['sessionusername'] = 'jane';
	pg_assert_same('jane', get_dynamic_value('viewer'), 'signed in');
	pg_assert_same('jane', pg_report_dynamic_value('viewer', '', 'username'), 'a report, signed in');

	if ($had) {
		$_SESSION['sessionusername'] = $old;
	} else {
		unset($_SESSION['sessionusername']);
	}
}

// The filter's address comes from the one measure; the panel's reports keep
// the stored address.
function test_proven_email_viewer_filter_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');

	pg_assert_contains("return pg_filter_viewer_value(pg_proven_email_address(\$viewer['id'], \$viewer['email_address']));", $source, 'record filters');
	pg_assert_contains("return pg_filter_viewer_account()['email_address'];", $source, 'reports');
}

// The search index is drawn with no visitor: a classic list that compares a
// field with the viewer gives it no record, as in the sitemap.
function test_viewer_filter_left_out_of_index_and_sitemap()
{
	foreach (array('update_search_index.php', 'get_sitemap_info.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('if (pg_sitemap_legacy_filters_compare_viewer($filters)) {', $source, $file);
	}
}
