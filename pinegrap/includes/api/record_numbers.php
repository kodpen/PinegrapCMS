<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * API: the number of an order, invoice, quote or receipt an answer names by
 * its id. People know such a record by its number, on the screens and in the
 * e-mails; the id is another order's number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by the resource files, which the panel and the ERP module load too:
// the same gate as theirs, so requiring it never ends one of those requests.
if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
	exit;
}

// A stored number as an answer gives it: null for none (0 is the number of an
// order that is not completed), and for a key without $scope, the permission
// that reads the record itself; '' where the route already asked for it.
function api_record_number($number, $scope = '') {

	$number = (string)$number;

	return (($number === '') || ($number === '0') || !api_has_scope(api_current_scopes(), $scope)) ? null : $number;

}

// The table and column of the numbers behind an id's name.
function api_record_number_sources() {

	return array(
		'order_id'              => array('orders', 'order_number'),
		'invoice_id'            => array('erp_invoices', 'full_number'),
		'parent_invoice_id'     => array('erp_invoices', 'full_number'),
		'quote_id'              => array('erp_quotes', 'full_number'),
		'purchase_order_id'     => array('erp_purchase_orders', 'full_number'),
		'gives_back_receipt_id' => array('erp_cash_transactions', 'full_number')
	);

}

// The ids of $rows under these names, by the table their numbers are in, so
// that a page needs one read a table. Pure.
function api_record_number_ids(array $rows, array $names) {

	$sources = api_record_number_sources();

	$ids = array();

	foreach ($names as $name) {

		foreach ($rows as $row) {

			if ((int)($row[$name] ?? 0) > 0) {

				$ids[$sources[$name][0]][(int)$row[$name]] = (int)$row[$name];

			}

		}

	}

	return $ids;

}

// The rows of a page with the number behind each id beside it: order_id gets
// order_number, '' for none.
function api_rows_numbered(array $rows, array $names = array('order_id')) {

	$sources = api_record_number_sources();

	$numbers = array();

	foreach (api_record_number_ids($rows, $names) as $table => $ids) {

		$column = ($table === 'orders') ? 'order_number' : 'full_number';

		// A database not updated yet may lack an accounting table or column.
		$numbers[$table] = pg_schema_has($table, $column)
			? array_column(api_rows("SELECT id, " . $column . " AS number FROM " . $table . " WHERE id IN (" . implode(',', $ids) . ")"), 'number', 'id')
			: array();

	}

	foreach ($rows as $index => $row) {

		foreach ($names as $name) {

			$rows[$index][substr($name, 0, -3) . '_number'] = (string)($numbers[$sources[$name][0]][(int)($row[$name] ?? 0)] ?? '');

		}

	}

	return $rows;

}
