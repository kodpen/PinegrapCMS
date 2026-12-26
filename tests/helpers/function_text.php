<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One function of a file that is too large to load, or that runs when it is
 * loaded, for a script a test runs in a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/**
 * The text of a function declared at the start of a line, up to the brace
 * that closes it at the start of another.
 *
 * @param string $file below pinegrap/
 * @param string $name
 * @return string
 */
function pg_test_function_text($file, $name)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	if (!preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^\}/ms', $code, $found)) {
		throw new RuntimeException($name . '() is not in ' . $file);
	}

	return $found[0];
}
