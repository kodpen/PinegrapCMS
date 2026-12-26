<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads a product file without the files it loads at its top, for a script
 * that puts stand-ins in place of the functions those files hold. A file
 * loaded inside a function is still loaded, unless $but names it. Not a test
 * file: a script a test runs requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

function pg_test_file_alone($path, array $but = array())
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents($path));
	$code = preg_replace('/^require_once\([^;]*\);$/m', '', $code);

	foreach ($but as $name) {
		$code = preg_replace('/^\s+require_once\([^;]*' . preg_quote('/' . $name, '/') . "'\);$/m", '', $code);
	}

	$code = str_replace('__FILE__', var_export($path, true), $code);

	eval('?>' . $code);
}
