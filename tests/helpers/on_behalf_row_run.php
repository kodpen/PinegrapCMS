<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Prints, as JSON, the switch "Paid on the customer's behalf" of a document
 * line as the editor draws it (includes/erp/invoice_form.php) on a site whose
 * update has run or, with "0", has not.
 *
 * Usage: php on_behalf_row_run.php 1|0
 *
 * Not a test file: tests/erp_on_behalf_screens_test.php runs it as a process
 * of its own, because it stands in for the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);

function lang($text = '') { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function waf_table_has_column($table, $column) { return $GLOBALS['argv'][1] === '1'; }
function pg_schema_has($table, $column = null) { return $GLOBALS['argv'][1] === '1'; }

require(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');
require(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require(PG_FUNCTIONS_DIR . '/includes/erp/products.php');

echo json_encode(array(
	'marked' => erp_invoice_form_line_on_behalf(2, array('on_behalf' => '1')),
	'plain' => erp_invoice_form_line_on_behalf(3, array('on_behalf' => '0')),
	'columns' => erp_product_columns(),
));
