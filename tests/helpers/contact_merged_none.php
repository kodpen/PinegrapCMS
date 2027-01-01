<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * For a helper that runs the shop's modules in a namespace of its own, where
 * no order came with a contact merge. includes/fn/contact_merged_orders.php is
 * loaded outside the namespace, where the helper's database is not: here it
 * finds no order, so every order gave what it sold.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!function_exists('db_item')) {
	function db_item($sql) { return null; }
}

if (!function_exists('pg_schema_has')) {
	function pg_schema_has($table, $column = '') { return false; }
}

if (!function_exists('pg_audit_ready')) {
	function pg_audit_ready() { return false; }
}
