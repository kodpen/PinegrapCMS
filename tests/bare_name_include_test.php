<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No file under includes/ loads a software file by a bare name. A bare name
 * is looked up in the request's working folder, which is the software folder
 * only for a root script: a page drawn through router.php from the site root
 * runs in the site root, and include_once('liveform.class.php') there fails.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every "file:line name" under includes/ where include/require is given a
// quoted bare name of a file in the software folder's root.
function bare_name_include_find()
{
	$found = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($it as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$lines = file($file->getPathname());

		foreach ($lines as $number => $line) {
			// A comment may show the call a root script makes.
			if (preg_match('~^\s*(?:\*|//|#|/\*)~', $line)) {
				continue;
			}

			if (!preg_match_all('/\b(?:include|require)(?:_once)?\s*\(?\s*[\'"]([A-Za-z0-9_.\-]+\.php)[\'"]/', $line, $matches)) {
				continue;
			}

			foreach ($matches[1] as $name) {
				if (is_file(PG_FUNCTIONS_DIR . '/' . $name)) {
					$found[] = substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1) . ':' . ($number + 1) . ' ' . $name;
				}
			}
		}
	}

	return $found;
}

function test_bare_name_include_none_under_includes()
{
	pg_assert_same(array(), bare_name_include_find());
}
