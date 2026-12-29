<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No statement joins one information_schema view to another: MariaDB then
 * opens the tables of every database the account can see, which takes
 * seconds on a server with many sites and outlasted the web server's time
 * limit in the upgrade. The views are read one after the other instead.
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

function test_information_schema_views_are_not_joined()
{
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));
	$joined = array();

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0)) {
			continue;
		}

		if (preg_match('/\bJOIN\s+`?information_schema\b/i', (string) pg_test_read_source($file->getPathname()))) {
			$joined[] = $path;
		}
	}

	pg_assert_same(array(), $joined, 'read the two views one after the other and match the rows in PHP');
}
