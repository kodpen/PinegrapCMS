<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No statement takes a stored time off the database's clock: the time columns
 * are INT UNSIGNED, and an unsigned difference below zero fails the query
 * (error 1690), inside GREATEST(0, …) too. See
 * docs/memory/data/sql-unsigned-subtraction.md for what is written instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// UNIX_TIMESTAMP(…) less a bare column. Less a number, a placeholder, a PHP
// value or a CAST is no match.
function sql_unsigned_subtraction_test_found($source)
{
	preg_match_all('/UNIX_TIMESTAMP\([^()]*\)\s*-\s*`?[a-z_]+[a-z0-9_`.]*/', $source, $found);

	return $found[0];
}

function test_sql_unsigned_subtraction_pattern()
{
	pg_assert_same(1, count(sql_unsigned_subtraction_test_found('(UNIX_TIMESTAMP() - user_online_timestamp) > 5')));
	pg_assert_same(1, count(sql_unsigned_subtraction_test_found('GREATEST(0, UNIX_TIMESTAMP(c.start_time) - c.created_timestamp)')));
	pg_assert_same(0, count(sql_unsigned_subtraction_test_found('seen < UNIX_TIMESTAMP() - 900 OR seen < UNIX_TIMESTAMP() - ? OR UNIX_TIMESTAMP() - CAST(seen AS SIGNED) > 5')));
}

function test_sql_unsigned_subtraction_none_in_the_product()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || (strpos($path, 'includes/local/') === 0)) {
			continue;
		}

		foreach (sql_unsigned_subtraction_test_found((string) file_get_contents($file->getPathname())) as $match) {
			$found[] = $path . ': ' . $match;
		}
	}

	pg_assert_same(array(), $found);
}
