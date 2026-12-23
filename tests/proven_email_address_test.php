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

	pg_assert_true(($value !== '') && (strpos('a@example.com', $value) === false), 'not proven: neither empty nor part of an address');
	pg_assert_same("IFNULL(x, '') LIKE '%" . $value . "%'", prepare_sql_operation('contains', 'x', $value), 'contains compares with that text');
}
