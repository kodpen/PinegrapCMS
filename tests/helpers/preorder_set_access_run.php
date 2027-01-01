<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks what the buyer of a set reads of its file while a product inside the
 * set is on pre-order (pg_preorder_receipt_messages(),
 * pg_preorder_bought_rows()), and which lines the hourly pass closes
 * (pg_preorder_access_none_close()), over one order line that answers only
 * the columns a query names. Prints JSON after @@RESULT@@.
 *
 * Not a test file: tests/small_publisher_hunt_test.php runs it as a process
 * of its own, because it declares its own database helpers.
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
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$GLOBALS['set_run'] = array('audience' => 'screen', 'line_day' => '', 'line' => array(), 'writes' => array());

function e($value)
{
	return addslashes((string) $value);
}

function h($value)
{
	return htmlspecialchars((string) $value, ENT_QUOTES);
}

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text;
}

function pg_schema_has($table, $column = '')
{
	return true;
}

function pg_bundles_ready()
{
	return true;
}

function pg_stock_web_sql($table, $audience = '')
{
	return $table . '.inventory_quantity';
}

function pg_order_item_active_sql($table = 'order_items')
{
	return '';
}

function pg_order_receipt_audience()
{
	return $GLOBALS['set_run']['audience'];
}

function pg_order_rights_orders_sql($user_id)
{
	return '(orders.user_id = 7)';
}

function pg_credit_points_order_refunded($order_id)
{
	return array('returned' => array());
}

function pg_order_folder_access_held($lines, $returned)
{
	return $lines;
}

function pg_order_line_has_rest_sql()
{
	return '';
}

function pg_tr_data_text($text)
{
	return $text;
}

// The set's parts, for the closing.
function db_values($sql)
{
	return (strpos($sql, 'product_bundle_items') !== false) ? array('81') : array();
}

// The day the line waits for by the products it was sold with.
function db_value($sql)
{
	return (strpos($sql, "WHERE (order_items.id = '5')") !== false) ? $GLOBALS['set_run']['line_day'] : '';
}

// The one line, with the columns the query names and no other.
function db_items($sql)
{
	$row = $GLOBALS['set_run']['line'];

	foreach (array('preorder_parts_date', 'preorder_set', 'preorder_limit', 'preorder_product_id') as $column) {
		if (strpos($sql, $column) === false) {
			unset($row[$column]);
		}
	}

	return array($row);
}

function db($sql)
{
	$GLOBALS['set_run']['writes'][] = preg_replace('/\s+/', ' ', $sql);
}

require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';

$day = date('Y-m-d', strtotime('+20 day'));
$GLOBALS['set_run']['line'] = array('order_id' => '3', 'order_item_id' => '5', 'quantity' => '1', 'product_id' => '81', 'id' => '81', 'private_folder' => '5', 'name' => 'Print and e-book',
	'sold_date' => $day, 'access_from' => null, 'preorder' => '0', 'preorder_date' => null, 'inventory' => '1', 'inventory_quantity' => '0',
	'preorder_limit' => null, 'preorder_product_id' => '81', 'preorder_parts_date' => $day, 'preorder_set' => '1');

$result = array('day' => $day, 'page' => pg_preorder_receipt_messages(3), 'bought' => pg_preorder_bought_rows(7, pg_preorder_today()));

// The set cannot be bought any more, so it names no day; the order sold before waits on.
$GLOBALS['set_run']['line']['preorder_parts_date'] = null;
$GLOBALS['set_run']['line_day'] = $day;
$result['page sold out'] = pg_preorder_receipt_messages(3);
$result['bought sold out'] = pg_preorder_bought_rows(7, pg_preorder_today());
$GLOBALS['set_run']['line_day'] = '';
$result['page out'] = pg_preorder_receipt_messages(3);
$GLOBALS['set_run']['line']['preorder_parts_date'] = $day;

// The receipt e-mail is drawn before the line keeps its day.
$GLOBALS['set_run']['audience'] = 'customer';
$GLOBALS['set_run']['line']['sold_date'] = null;
$result['mail'] = pg_preorder_receipt_messages(3);

$GLOBALS['set_run']['line']['preorder_parts_date'] = null;
$result['mail out'] = pg_preorder_receipt_messages(3);

$GLOBALS['set_run']['writes'] = array();
pg_preorder_access_none_close(0, pg_preorder_today());
$result['closed hourly'] = $GLOBALS['set_run']['writes'];

$GLOBALS['set_run']['writes'] = array();
pg_preorder_access_none_close(12, pg_preorder_today());
$result['closed by a save'] = $GLOBALS['set_run']['writes'];

echo '@@RESULT@@' . json_encode($result);
