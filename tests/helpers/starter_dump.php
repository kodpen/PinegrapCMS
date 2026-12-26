<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a test reads a starter site's dump. english_default ships under
 * data/backups; turkish_default is no longer in the package, and the tests
 * that still compare both setups read its dump, layouts, scripts.js and
 * bootstrap.css from tests/fixtures/turkish_default.
 *
 * Not a test file (tools/test.php runs tests/*_test.php only): a test
 * requires it with require_once(__DIR__ . '/helpers/starter_dump.php').
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The absolute path of $path (such as 'sql.sql' or 'layouts/126.php')
 * inside the starter site $site; with no $path, its folder.
 */
function pg_test_starter_path($site, $path = '')
{
	$dir = ($site === 'turkish_default')
		? dirname(__DIR__) . '/fixtures/turkish_default'
		: PG_FUNCTIONS_DIR . '/data/backups/' . $site;
	return ($path === '') ? $dir : $dir . '/' . ltrim($path, '/');
}

/**
 * The rows a dump holds for a table, by column name, values as written in
 * the dump (escapes kept).
 */
function pg_test_starter_rows($sql, $table)
{
	$create = strpos($sql, 'CREATE TABLE `' . $table . '` (');
	pg_assert_true($create !== false, 'the dump makes ' . $table);
	preg_match_all('/^  `(\w+)`/m', substr($sql, $create, strpos($sql, "\n)", $create) - $create), $columns);

	$start = 'INSERT INTO `' . $table . '` VALUES ';
	$rows = array();
	$at = 0;

	while (($at = strpos($sql, $start, $at)) !== false) {
		$at += strlen($start);

		do {
			$at++;
			$values = array();

			do {
				if ($sql[$at] === "'") {
					$from = $at + 1;
					$at = $from;
					while ($sql[$at] !== "'") {
						$at += strcspn($sql, "'\\", $at);
						if ($sql[$at] === '\\') {
							$at += 2;
						}
					}
					$values[] = substr($sql, $from, $at - $from);
					$at++;
				} else {
					$length = strcspn($sql, ',)', $at);
					$values[] = substr($sql, $at, $length);
					$at += $length;
				}
				$end = $sql[$at];
				$at++;
			} while ($end === ',');

			$rows[] = array_combine($columns[1], $values);
			$next = $sql[$at];
			$at++;
		} while ($next === ',');
	}

	return $rows;
}
