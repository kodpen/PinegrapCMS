<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_order_access_held_lines() in a process of its own for
 * order_access_account_test.php: a cart with one product that grants folder 7,
 * which lies in 5, which lies in 1. Folder 8 lies in 5 too. The argument is
 * the folder the account holds without an end, 0 for none.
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

$GLOBALS['held'] = (int) ($argv[1] ?? 0);

function pg_order_item_active_sql()
{
	return '';
}

function pg_order_rights_contact_id($user_id, $contact_id)
{
	return 3;
}

function pg_order_membership_lifetime($member_id, $expiration_date)
{
	return false;
}

function db_item($query)
{
	return array('member_id' => '', 'expiration_date' => '0000-00-00');
}

function db_items($query)
{
	return array(array('product_id' => '2', 'quantity' => '1', 'short_description' => 'Issue 12', 'grant_private_access' => '1', 'private_folder' => '7', 'membership_renewal' => '0'));
}

function db_value($query)
{
	$parents = array(7 => 5, 8 => 5, 5 => 1, 1 => 0);

	return preg_match("/folder_id = '(\\d+)'/", $query, $match) ? $parents[(int) $match[1]] : '';
}

function db_values($query)
{
	preg_match('/aclfolder_folder IN \\(([\\d, ]+)\\)/', $query, $match);

	return in_array($GLOBALS['held'], array_map('intval', explode(',', $match[1])), true) ? array((string) $GLOBALS['held']) : array();
}

function pg_schema_has($table, $column = null)
{
	return false;
}

require PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php';

echo json_encode(pg_order_access_held_lines(4, 17));
