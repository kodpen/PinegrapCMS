<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a test as a site whose Address 1 and Address 2 columns have the width
 * given: the schema cache answers, no database is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('db', false)) {
	class db
	{
		public static $con;
	}
}

/**
 * @param int      $width characters of the ten address line columns
 * @param callable $test
 * @return mixed what $test returns
 */
function pg_test_with_address_lines($width, $test)
{
	$cache = array();

	foreach (pg_address_line_columns() as $table => $columns) {
		$cache = pg_schema_cache_store($cache, $table, $columns);

		foreach ($columns as $column) {
			$cache = pg_schema_cache_type_store($cache, $table, $column, 'varchar(' . (int) $width . ')');
		}
	}

	$state = &pg_schema_cache_state();
	$saved_state = $state;
	$saved_con = db::$con;
	$state = array('loaded' => true, 'file' => '', 'cache' => $cache, 'forgotten' => array());
	db::$con = new stdClass();

	try {
		return $test();
	} finally {
		db::$con = $saved_con;
		$state = $saved_state;
	}
}
