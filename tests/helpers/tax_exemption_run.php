<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_contact_tax_exempt() (includes/fn/tax_exemption.php) in a process
 * of its own over rows of contact_tax_exemptions held here in place of a
 * database, and prints the answers and the statements asked as JSON.
 *
 * Usage: php tests/helpers/tax_exemption_run.php '<json>' with
 *   table  whether the site has the table
 *   rows   the rows, each with contact_id, country, state and valid_until
 *   ask    a list of argument lists for pg_contact_tax_exempt()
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
$asked = array();

function pg_schema_has($table, $column = null)
{
	return ($table === 'contact_tax_exemptions') && $GLOBALS['input']['table'];
}

function db_items($sql)
{
	$GLOBALS['asked'][] = trim(preg_replace('/\s+/', ' ', $sql));

	if (!$GLOBALS['input']['table'] || !preg_match("/contact_id = '(\d+)'/", $sql, $match)) {
		return false;
	}

	return array_values(array_filter($GLOBALS['input']['rows'], function ($row) use ($match) {
		return (int) $row['contact_id'] === (int) $match[1];
	}));
}

function pg_config_text($name)
{
	return (($name === 'ecommerce_tax_exempt_needs_certificate') && !empty($GLOBALS['input']['needs'])) ? '1' : '';
}

function pg_tax_exempt_box($posted, $tax_on, $exempt_on)
{
	return ($tax_on && $exempt_on && !empty($posted)) ? 1 : 0;
}

require PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption.php';

$answers = array();

foreach ($input['ask'] as $arguments) {
	$answers[] = pg_contact_tax_exempt(...$arguments);
}

echo json_encode(array('answers' => $answers, 'asked' => $asked));
