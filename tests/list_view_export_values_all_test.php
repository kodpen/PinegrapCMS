<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Walks every server list of pg_list_table_definitions(): each column of kind
 * number, money or date gets a typed export value from a made-up record, or
 * stands in the list below of columns that stay text, with its reason. A new
 * list needs a row builder in tests/helpers/list_view_export_rows.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

// list => column => why the column is written as its shown text.
function list_view_export_values_all_stay_text()
{
	return array(
		'duplicate_products' => array(
			'weight' => 'the weight is shown with the unit of the site, kg or lb; a bare number would drop it',
		),
		'marketplace_repricing' => array(
			'change' => 'the last change holds both prices and the reason beside its moment; a date would drop them',
		),
		'view_orders_for_contact' => array(
			'total' => 'the orders of a contact may be charged in different currencies, which a number would not say',
		),
	);
}

function test_list_view_export_values_all_server_lists()
{
	$builders = list_view_export_rows_builders();
	$stay = list_view_export_values_all_stay_text();

	foreach (pg_list_table_definitions() as $list => $definition) {
		if (!isset($builders[$list])) {
			pg_assert_true(false, $list . ': no row builder in tests/helpers/list_view_export_rows.php');
			continue;
		}

		$built = call_user_func($builders[$list]);

		foreach (pg_list_table_columns($built['columns']) as $key => $column) {
			if (!in_array($column['kind'], array('number', 'money', 'date'), true) || isset($stay[$list][$key])) {
				continue;
			}

			$export = $built['cells'][$key]['export'] ?? null;
			$typed = is_array($export) && in_array($export['type'], array('number', 'money', 'date', 'datetime'), true);

			pg_assert_true($typed, $list . '.' . $key . ' (' . $column['kind'] . ') gets no typed value and is not named as text');
		}
	}
}

// A kind of the typed list must match the column's: a money column is money.
function test_list_view_export_values_all_money_is_money()
{
	foreach (list_view_export_rows_builders() as $list => $builder) {
		$built = call_user_func($builder);

		foreach (pg_list_table_columns($built['columns']) as $key => $column) {
			$export = $built['cells'][$key]['export'] ?? null;

			if (($column['kind'] === 'money') && is_array($export) && ($export['type'] !== 'text')) {
				pg_assert_same('money', $export['type'], $list . '.' . $key . ' is written as money');
			}
		}
	}
}
