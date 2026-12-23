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

// A record filter on the viewer's e-mail address compares with the proven
// one. An address that is not proven matches no record, whichever way the
// filter asks for a match.
function test_proven_email_viewer_filter()
{
	pg_assert_same('a@example.com', pg_filter_viewer_email('a@example.com', 'a@example.com'), 'proven');
	pg_assert_same('', pg_filter_viewer_email('', ''), 'nobody signed in, as before');

	$value = pg_filter_viewer_email('a@example.com', '');

	pg_assert_same(pg_filter_unproven_value(), $value, 'not proven: the value of this request');
	pg_assert_same(1, preg_match('/^unproven-[0-9a-f]{32}$/', $value), 'made at random, not a fixed text');

	foreach (array('contains', 'is equal to', 'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to') as $operator) {
		pg_assert_same('(TRUE = FALSE)', prepare_sql_operation($operator, 'x', $value), $operator . ' matches no record');
	}

	foreach (array('is not equal to', 'does not contain') as $operator) {
		pg_assert_same('(TRUE = TRUE)', prepare_sql_operation($operator, 'x', $value), $operator . ' is true for every record');
	}

	pg_assert_same("IFNULL(x, '') = 'a@example.com'", prepare_sql_operation('is equal to', 'x', 'a@example.com'), 'any other value compares as before');
}

// The filter's address comes from the one measure; the panel's reports keep
// the stored address.
function test_proven_email_viewer_filter_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');

	pg_assert_contains("return pg_filter_viewer_email(\$viewer['email_address'], pg_proven_email_address(\$viewer['id'], \$viewer['email_address']));", $source, 'record filters');
	pg_assert_contains("return pg_filter_viewer_account()['email_address'];", $source, 'reports');
}
