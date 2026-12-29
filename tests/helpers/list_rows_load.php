<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Loads includes/fn/list_rows_replace.php into a test's second process, where
 * no mysqli connection stands: the id of a new row comes from
 * test_insert_id(), which the including script defines, as db_q().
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
 * A product file's text with its calls to the connection replaced, and without
 * the line that loads the module (loaded below), for eval().
 *
 * @param string $file relative to pinegrap/
 * @return string
 */
function test_list_rows_source($file)
{
	return str_replace(
		array('mysqli_insert_id(db::$con)', 'mysqli_error(db::$con)', 'mysqli_query(db::$con, $query)', 'mysqli_fetch_assoc(',
			"require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');"),
		array('test_insert_id()', "'refused'", 'db_q($query)', 'test_fetch(', ''),
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php')) {
	eval('?>' . test_list_rows_source('includes/fn/list_rows_replace.php'));
}
