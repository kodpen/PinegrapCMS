<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the writers of includes/fn/tax_exemption.php in a process of their
 * own over rows of contact_tax_exemptions held here in place of a database,
 * and prints the rows left, the audit lines and every statement as JSON.
 *
 * Usage: php tests/helpers/tax_exemption_writes_run.php '<json>' with
 *   rows  the rows at the start
 *   call  a list of [function, arguments]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');

$input = json_decode((string) $argv[1], true);
$rows = $input['rows'];
$asked = array();
$audit = array();

function pg_schema_has($table, $column = null)
{
	return $table === 'contact_tax_exemptions';
}

function run_ids($sql)
{
	return preg_match('/contact_id IN \(([\d, ]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : array();
}

function db_items($sql)
{
	$ids = run_ids($sql);

	return array_values(array_filter($GLOBALS['rows'], function ($row) use ($ids) {
		return in_array((int) $row['contact_id'], $ids, true);
	}));
}

function db_q($sql, array $values = array())
{
	$sql = trim(preg_replace('/\s+/', ' ', $sql));
	$GLOBALS['asked'][] = $sql;
	$rows = &$GLOBALS['rows'];

	if (strpos($sql, 'INSERT INTO contact_tax_exemptions') === 0) {
		$row = array_combine(array('contact_id', 'country', 'state', 'certificate_number', 'valid_until', 'note', 'created_at', 'created_user_id'), $values);
		$rows[] = array('id' => max(array_merge(array(0), array_column($rows, 'id'))) + 1) + $row;
	} elseif (strpos($sql, 'UPDATE contact_tax_exemptions') === 0) {
		foreach ($rows as &$row) {
			if (((int) $row['id'] === (int) $values[1]) && ((int) $row['contact_id'] === (int) $values[2]) && (($row['valid_until'] === null) || ($row['valid_until'] > $values[3]))) {
				$row['valid_until'] = $values[0];
			}
		}
	} else {
		$ids = run_ids($sql);
		$by_id = preg_match('/AND id IN \(([\d, ]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : null;
		$rows = array_values(array_filter($rows, function ($row) use ($ids, $by_id, $values) {
			if ($ids) {
				return !in_array((int) $row['contact_id'], $ids, true);
			}

			if ($by_id !== null) {
				return ((int) $row['contact_id'] !== (int) $values[0]) || !in_array((int) $row['id'], $by_id, true);
			}

			return ((int) $row['id'] !== (int) $values[0]) || ((int) $row['contact_id'] !== (int) $values[1]);
		}));
	}

	return true;
}

function pg_audit($action, $type, $id, array $before, array $after, $label = '')
{
	$GLOBALS['audit'][] = array($action, $type, $id, $before, $after, $label);
}

function pg_audit_fetch($table, $id = 0)
{
	return array('id' => $id);
}

function pg_audit_label_of($table, array $row)
{
	return 'contact ' . $row['id'];
}

require PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption.php';

foreach ($input['call'] as $call) {
	call_user_func_array($call[0], $call[1]);
}

echo json_encode(array('rows' => $rows, 'audit' => $audit, 'asked' => $asked));
