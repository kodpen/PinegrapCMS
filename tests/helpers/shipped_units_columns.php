<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns pg_order_line_shipped_units_sql() reads the time of a refund
 * and of a parcel from, for a test's own SQLite tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * Adds the columns the tables do not have yet. A refund given no time is
 * later than every parcel.
 *
 * @param PDO $db with order_refunds, order_returns, shipping_tracking_numbers
 */
function pg_test_shipped_units_columns(PDO $db)
{
	foreach (array(
		'order_refunds'             => array('created_at' => "TEXT DEFAULT '2037-01-01 10:00:00'"),
		'order_returns'             => array('refund_amount' => 'INT DEFAULT 1'),
		'shipping_tracking_numbers' => array('created_at' => 'INT DEFAULT 0', 'shipped_at' => 'INT DEFAULT 0'),
	) as $table => $columns) {
		$has = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');

		foreach ($columns as $column => $definition) {
			if (!in_array($column, $has, true)) {
				$db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
			}
		}
	}
}
