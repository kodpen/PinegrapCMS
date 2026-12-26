<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs erp_audit_erase_changes() as the erasure of a person does: with
 * includes/erp/audit.php and no other file of the ERP module loaded, and
 * prints the documents' numbers it asked for. A process of its own, because
 * the test runner has the other files.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');

define('PG_TEST_RUNNER', true);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);

$GLOBALS['asked'] = array();
$GLOBALS['numbered'] = (($argv[1] ?? '') === 'numbered');

function escape($text)
{
	return addslashes((string) $text);
}

function db_value($sql)
{
	return 0;
}

function db_values($sql)
{
	$GLOBALS['asked'][] = $sql;

	return array();
}

function db_items($sql)
{
	return array();
}

function pg_schema_has($table, $column = null)
{
	return true;
}

function waf_table_has_column($table, $column)
{
	return $GLOBALS['numbered'];
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');

erp_audit_erase_changes(array(5), array(), 'Deleted customer', 'strval');

echo json_encode(array_values(preg_grep('/FROM erp_cash_transactions/', $GLOBALS['asked'])));
