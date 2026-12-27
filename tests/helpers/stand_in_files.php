<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * For a test's own PHP process that stands in for a whole module: the files
 * named here are loaded once as empty, so a product file that loads one of
 * them at its call (require_once) does not declare the stood-in functions
 * again. Never in the test runner's process: the files are gone for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// Every file opened while this is in place is empty.
class PgTestEmptyFile
{
	public $context;

	public function stream_open($path, $mode)
	{
		return true;
	}

	public function stream_read($count)
	{
		return '';
	}

	public function stream_eof()
	{
		return true;
	}

	public function stream_stat()
	{
		return array('size' => 0);
	}

	public function stream_set_option($option, $first, $second)
	{
		return false;
	}

	public function stream_close()
	{
	}

	public function url_stat($path, $flags)
	{
		return array('size' => 0, 'mode' => 0100644);
	}
}

/**
 * @param string[] $files paths from the product's folder: '/includes/erp/bootstrap.php'
 */
function pg_test_stand_in_files(array $files)
{
	stream_wrapper_unregister('file');
	stream_wrapper_register('file', 'PgTestEmptyFile');

	foreach ($files as $file) {
		require_once(PG_FUNCTIONS_DIR . $file);
	}

	stream_wrapper_restore('file');
}
