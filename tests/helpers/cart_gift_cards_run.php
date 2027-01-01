<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends posts of a cart form to cart_action.php's save of the gift cards'
 * fields, over one gift card line of two units in memory, and prints for each
 * post the rows the line has then and what the form refused. A process of its
 * own. Usage: php cart_gift_cards_run.php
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
define('DATE_FORMAT', 'day_month');
date_default_timezone_set('UTC');

require_once(__DIR__ . '/function_text.php');

class liveform
{
	public $values = array();
	public $errors = array();
	public function assign_field_value($field, $value) { $this->values[$field] = $value; }
	public function mark_error($field, $text) { $this->errors[$field] = $text; }
}

class S
{
	public static $rows = array();
}

function lang($text) { return $text; }
function pg_order_gift_card_count($quantity) { return min(100, max(0, (int) $quantity)); }
function output_error($text) { exit($text); }
function db_item($sql) { return (strpos($sql, "oi.id = '7'") !== false) ? array('quantity' => 2) : array(); }
function db_items($sql) { return S::$rows; }
function db_q($sql, $values = array()) { return true; }
function pg_list_rows_insert($table, $rows)
{
	foreach ($rows as $row) {
		S::$rows[] = array('id' => 1 + max(array_merge(array(0), array_column(S::$rows, 'id')))) + $row;
	}

	return count($rows);
}
function pg_list_rows_delete($table, $ids)
{
	S::$rows = array_values(array_filter(S::$rows, function ($row) use ($ids) { return !in_array($row['id'], $ids, true); }));

	return true;
}

// The two date readers of forms.php, the recipient helpers and the save.
$helpers = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');
$action = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');
$from = strpos($action, '    $_pg_gc_re ');
$to = strpos($action, '    // ── Recurring schedule ', (int) $from);

if (($from === false) || ($to === false)) {
	exit("the save of the gift cards was not found\n");
}

eval(pg_test_function_text('includes/fn/forms.php', 'validate_date') . "\n" . pg_test_function_text('includes/fn/forms.php', 'prepare_form_data_for_input') . "\n"
	. str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');", '', substr($helpers, strlen('<?php')))
	. "\nfunction save(\$lf, \$oid) {\n" . substr($action, $from, $to - $from) . "\n}\n");

$day = function ($days) { return date('Y-m-d', strtotime($days . ' days')); };
$dates = array(
	'yesterday' => $day(-1),
	'yesterday, day first' => date('d/m/Y', strtotime('-1 days')),
	'today' => $day(0),
	'tomorrow' => $day(1),
	'no date' => '2027-02-31',
	'words' => 'next week',
	'blank' => '',
	'empty column' => '0000-00-00',
	'not on the form' => null,
);
$words = array($day(-1) => 'YESTERDAY', $day(1) => 'TOMORROW', $day(9) => 'STORED');
$prefix = 'order_item_7_quantity_number_';

foreach ($dates as $name => $date) {
	$row = array('order_id' => '5', 'order_item_id' => '7', 'from_name' => 'Old', 'recipient_email_address' => 'old@example.com', 'message' => 'Old', 'delivery_date' => $day(9));
	S::$rows = array(array('id' => 1, 'quantity_number' => '1') + $row, array('id' => 2, 'quantity_number' => '2') + $row);
	$_POST = array($prefix . '1_gift_card_recipient_email_address' => 'new@example.com', $prefix . '1_gift_card_from_name' => 'New',
		$prefix . '1_gift_card_message' => 'Hi', $prefix . '1_gift_card_delivery_date' => $date,
		$prefix . '2_gift_card_recipient_email_address' => 'two@example.com', $prefix . '2_gift_card_delivery_date' => $day(1));

	if ($date === null) {
		unset($_POST[$prefix . '1_gift_card_delivery_date']);
	}

	$lf = new liveform();
	save($lf, 5);

	$said = array();

	foreach (S::$rows as $saved) {
		$said[] = $saved['quantity_number'] . ' ' . $saved['recipient_email_address'] . ' ' . $saved['from_name'] . ' ' . $saved['message'] . ' [' . $saved['delivery_date'] . ']';
	}

	sort($said);

	foreach ($lf->errors as $field => $text) {
		$said[] = str_replace($prefix, '', $field) . ': ' . $text . ' <' . ($lf->values[$field] ?? '') . '>';
	}

	echo $name . ' = ' . strtr(implode(' | ', $said), $words) . "\n";
}
