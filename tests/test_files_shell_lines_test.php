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
 * And no test gives substr() a null length: before PHP 8.0 that is a length of
 * 0, so the cut comes back empty on PHP 7.1.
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

// The lines of the substr() calls whose length argument holds a null. mb_substr()
// reads a null length as "to the end" on every PHP version and is not looked for.
function pg_test_null_substr_lines($source)
{
	$lines = array();

	if ((stripos($source, 'substr') === false) || (stripos($source, 'null') === false)) {
		return $lines;
	}

	$tokens = array();

	foreach (token_get_all($source) as $token) {
		if (!is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
			$tokens[] = $token;
		}
	}

	foreach ($tokens as $i => $token) {
		if (!is_array($token) || (strtolower(ltrim($token[1], '\\')) !== 'substr') || !isset($tokens[$i + 1]) || ($tokens[$i + 1] !== '(')) {
			continue;
		}

		$depth = 0;
		$argument = 0;

		for ($j = $i + 1; isset($tokens[$j]); $j++) {
			$text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];

			if (in_array($text, array('(', '[', '{'), true)) {
				$depth++;
			} elseif (in_array($text, array(')', ']', '}'), true)) {
				$depth--;

				if ($depth === 0) {
					break;
				}
			} elseif (($text === ',') && ($depth === 1)) {
				$argument++;
			} elseif (($argument === 2) && (strtolower($text) === 'null')) {
				$lines[] = $token[2];
				break;
			}
		}
	}

	return $lines;
}

function test_test_files_give_substr_no_null_length()
{
	$root = dirname(PG_FUNCTIONS_DIR) . '/tests';
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
	$checked = 0;
	$found = array();

	foreach ($files as $file) {
		if (!$file->isFile() || ($file->getExtension() !== 'php')) {
			continue;
		}

		$checked++;

		foreach (pg_test_null_substr_lines((string) file_get_contents($file->getPathname())) as $line) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)) . ':' . $line;
		}
	}

	sort($found);
	pg_assert_true($checked > 100, 'the folder was read');
	pg_assert_same('', implode(', ', $found), 'substr() with a null length is empty before PHP 8.0: give it strlen($source)');
}

function test_test_files_null_length_is_seen()
{
	pg_assert_same(array(2), pg_test_null_substr_lines("<?php\nsubstr(\$s, \$a, (\$e === false) ? null : \$e - \$a);"));
	pg_assert_same(array(2), pg_test_null_substr_lines("<?php\n\\substr(\n\$s,\n\$a,\nNULL\n);"));
	pg_assert_same(array(), pg_test_null_substr_lines("<?php\nsubstr(\$s, \$a, (\$e === false) ? strlen(\$s) : \$e - \$a);"));
	pg_assert_same(array(), pg_test_null_substr_lines("<?php\nmb_substr(\$s, -3, null, 'UTF-8');"));
	pg_assert_same(array(), pg_test_null_substr_lines("<?php\nstrpos(substr(\$s, 0, 9), 'x') === null;"));
}
