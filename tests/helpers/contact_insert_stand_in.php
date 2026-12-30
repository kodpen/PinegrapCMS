<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pg_contact_insert() for a test that runs a contact's writer over SQLite:
 * the row goes in with the table's own number, through the test's db() and
 * db_q(). The product's function needs MySQL's named lock and the kept
 * number; tests/contact_number_test.php is about that one. The writer's own
 * loading of it is taken out of its text by the test.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/** The line a contact's writer loads the product's function with. */
const PG_TEST_CONTACT_NUMBER_LOAD = "require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');";

function pg_contact_insert($set, array $parameters = array())
{
	// SQLite has no INSERT ... SET. A comma inside quotes or a call's brackets
	// parts nothing.
	preg_match_all("/(?:'(?:[^'\\\\]|\\\\.|'')*'|\([^()]*\)|[^,])+/s", $set, $pairs);
	$columns = array();

	foreach ($pairs[0] as $pair) {
		list($column, $value) = explode('=', $pair, 2);
		$columns[trim($column)] = trim($value);
	}

	$sql = 'INSERT INTO contacts (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', $columns) . ')';

	if (($parameters ? db_q($sql, $parameters) : db($sql)) === false) {
		return 0;
	}

	return (int) db_value('SELECT last_insert_rowid()');
}

// The writer's block of numbers: the stand-in's table counts by itself.
function pg_contact_numbers_ahead() {}
