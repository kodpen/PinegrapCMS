<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_test_read_source() and pg_test_read_source_lines()
 * (tests/helpers/source_reader.php): a source file of a checkout with CRLF
 * line endings reads as it does with LF, so a test that cuts a function out
 * of it by "\n}\n" finds the function on both.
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

// What a reader gives for a file holding $bytes.
function source_reader_line_endings_test_read($bytes, $reader)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_source_');
	file_put_contents($path, $bytes);

	try {
		return $reader($path);
	} finally {
		unlink($path);
	}
}

function test_source_reader_line_endings_crlf_source_is_cut()
{
	$lf = "<?php\nfunction one()\n{\n\treturn 1;\n}\n\nfunction two()\n{\n\treturn 2;\n}\n";
	$crlf = str_replace("\n", "\r\n", $lf);
	$source = source_reader_line_endings_test_read($crlf, 'pg_test_read_source');

	pg_assert_false(strpos($crlf, "\n}\n"), 'the pattern is not in the file as it is on disk');
	pg_assert_same($lf, $source, 'the source reads with LF');

	$start = (int) strpos($source, 'function one()');
	pg_assert_same("function one()\n{\n\treturn 1;", substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start), 'one function is cut out');
	pg_assert_same($lf, source_reader_line_endings_test_read($lf, 'pg_test_read_source'), 'an LF source is unchanged');
}

function test_source_reader_line_endings_lines()
{
	$lines = array("one\n", "\n", "two\n", 'three');

	pg_assert_same($lines, source_reader_line_endings_test_read("one\r\n\r\ntwo\r\nthree", 'pg_test_read_source_lines'), 'a CRLF file');
	pg_assert_same($lines, source_reader_line_endings_test_read("one\n\ntwo\nthree", 'pg_test_read_source_lines'), 'an LF file');
	pg_assert_same(array("one\n"), source_reader_line_endings_test_read("one\r\n", 'pg_test_read_source_lines'), 'no empty line after the last');
	pg_assert_same(array(), source_reader_line_endings_test_read('', 'pg_test_read_source_lines'), 'an empty file');
}
