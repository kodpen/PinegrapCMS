<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A guard over the product tree: a GET_LOCK() name that holds the database's
 * own name hashes it or is cut to 64 letters. MySQL refuses a longer name
 * (error 4163, 3057 on 5.7) and the request ends in "Query failed."; MariaDB
 * takes up to 192.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2027 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_sql_lock_names_hash_the_database()
{
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || preg_match('#/(vendor|languages)/#', $path)) {
			continue;
		}

		foreach (explode("\n", (string) file_get_contents($path)) as $number => $line) {
			if (preg_match('/(?:lock\w* = |GET_LOCK\().*CONCAT\(.*DATABASE\(\)/i', $line) && !preg_match('/MD5\(|SHA1\(|LEFT\(CONCAT\(/i', $line)) {
				$found[] = ltrim(substr($path, strlen($root)), '/') . ':' . ($number + 1);
			}
		}
	}

	pg_assert_same(array(), $found);
}
