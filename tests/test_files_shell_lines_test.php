<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No file under tests/ or tools/ holds a line the Security Scan's shell marks
 * (pg_security_shell_marks()) find. An antivirus reads the bytes, not the
 * PHP: a whole web shell line in a test's quoted sample gets the file taken
 * out of a checkout or refused by a synced folder. A test joins such a sample
 * from its parts when it runs (pg_test_join() in tools/test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_test_files_hold_no_shell_line()
{
	$root = dirname(PG_FUNCTIONS_DIR);
	$checked = 0;

	foreach (array('tests', 'tools') as $folder) {
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));

		foreach ($files as $file) {
			if (!$file->isFile()) {
				continue;
			}

			$checked++;
			$mark = pg_security_text_shell_mark((string) file_get_contents($file->getPathname()));
			$place = $folder . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/' . $folder . '/')));
			pg_assert_same('', $mark, $place);
		}
	}

	pg_assert_true($checked > 100, 'the folders were read');
}

// The joined samples reach the detector as one text.
function test_test_files_join_gives_the_whole_text()
{
	pg_assert_same('ab$_c', pg_test_join('a', 'b$_', 'c'));
	pg_assert_same('', pg_test_join());
	pg_assert_same(pg_test_join('assert', '($_'), pg_security_text_shell_mark(pg_test_join('assert', '($_', 'GET[1]);')));
}
