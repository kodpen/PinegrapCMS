<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An SQLite database for a test, with functions of the test's own, on every
 * PHP version: PHP 8.4 gives SQLite a class of its own (Pdo\Sqlite) and 8.5
 * deprecates PDO's older method for the one of that class. It needs nothing
 * loaded before it, so a script a test runs in a process of its own takes it
 * too: require $pg_dir . '/../tests/helpers/sqlite.php' in pg_test_php_run().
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
 * A database that throws on a failed query: a new one in memory, or a file
 * that several processes of a test share.
 *
 * @param array  $functions name => callable, of any number of arguments
 * @param string $file      '' for one in memory
 * @return PDO
 */
function pg_test_sqlite($functions = array(), $file = '')
{
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$pdo = new $class('sqlite:' . (($file !== '') ? $file : ':memory:'));
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	// Locks by name, had at once; a caller's own take their place.
	$functions += array('GET_LOCK' => function () { return 1; }, 'RELEASE_LOCK' => function () { return 1; });

	foreach ($functions as $name => $does) {
		pg_test_sqlite_function($pdo, $name, $does);
	}

	return $pdo;
}

/**
 * Gives a database of pg_test_sqlite() a function its queries may call.
 *
 * @param PDO      $pdo
 * @param string   $name
 * @param callable $does
 * @param int      $arguments how many it takes, -1 for any number
 * @return bool
 */
function pg_test_sqlite_function($pdo, $name, $does, $arguments = -1)
{
	$method = (get_class($pdo) === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';

	return $pdo->$method($name, $does, $arguments);
}
