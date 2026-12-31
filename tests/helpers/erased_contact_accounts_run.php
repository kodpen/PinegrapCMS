<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the contacts step of an erasure over an in-memory SQLite database and
 * prints as JSON which contact each ERP account carries after it and which
 * contacts are left. A process of its own, because the test runner has the
 * real db() family.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(__DIR__ . '/sqlite.php');

$pdo = null;

function db($sql) { return $GLOBALS['pdo']->query($sql); }
function pg_schema_has($table, $column = null) { return true; }

require(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

/** What the step leaves: account => contact number, and the contacts. */
function run($where, array $scope)
{
	global $pdo;

	$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE contacts (id INT)');
	$pdo->exec('CREATE TABLE erp_accounts (id INT, contact_id INT)');
	$pdo->exec('INSERT INTO contacts VALUES (7), (8)');
	$pdo->exec('INSERT INTO erp_accounts VALUES (1, 7), (2, 7), (3, 8), (4, 0)');
	_pg_privacy_erase_apply_contacts($where, array(), $scope, 'Deleted customer');

	return array(
		array_map('intval', $pdo->query('SELECT id, contact_id FROM erp_accounts ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR)),
		array_map('intval', $pdo->query('SELECT id FROM contacts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
	);
}

$person = array('contact_ids' => array(7));
$held = $person + array('held_contact_ids' => array(7), 'old_erp_accounts_ids' => array(2));

echo json_encode(array(
	'dry'   => run('(id IN (7)) AND (1 = 0)', pg_privacy_erase_empty_scope($held)),
	'plain' => run('id IN (7)', $person),
	'held'  => run('id IN (7)', $held),
));
