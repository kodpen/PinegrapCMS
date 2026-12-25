<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the exact comparison of pg_email_address_sql() out of a query, so a
 * test of something else names a lookup of an address by its plain
 * comparison. The comparison itself: tests/email_address_spelling_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * @param mixed $sql a query, or an array of them
 * @return mixed the same with (c = 'x' AND <exactly 'x'>) as c = 'x'
 */
function pg_test_email_sql_plain($sql)
{
	if (is_array($sql)) {
		return array_map('pg_test_email_sql_plain', $sql);
	}

	return is_string($sql)
		? preg_replace('/\((\S+) = (\'(?:[^\'\\\\]|\\\\.|\'\')*\') AND CAST\(LOWER\(RTRIM\(\1\)\) AS BINARY\) = CAST\(\2 AS BINARY\)\)/', '$1 = $2', $sql)
		: $sql;
}
