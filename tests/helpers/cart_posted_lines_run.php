<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends posts of a cart form to pg_cart_posted_lines_save() over five lines in
 * memory, with stand-ins for the shop's functions, and prints for each post
 * the lines left, the refusals and the answer. A process of its own. Usage:
 * php cart_posted_lines_run.php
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

class liveform
{
	public $marked = array();
	public function __construct($name = '') { S::$form = $name; S::$last = $this; }
	public function assign_field_value($field, $value) {}
	public function mark_error($field, $text) { $this->marked[] = $field; }
}

class S
{
	public static $lines = array();
	public static $shipped = array();
	public static $form = '';
	public static $last = null;
}

function lang($text) { return $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function db_item($sql)
{
	preg_match("/id = '(\d+)' AND (?:order_items\.)?order_id = '(\d+)'/", $sql, $m);
	$line = S::$lines[(int) $m[1]] ?? null;

	return ($line && ($line['order'] === (int) $m[2])) ? $line + array('id' => (int) $m[1], 'complete' => 1) : array();
}
function db($sql)
{
	preg_match("/SET price = '(\d+)'\s+WHERE id = '(\d+)'/", $sql, $m);
	S::$lines[(int) $m[2]]['price'] = (int) $m[1];
}
function pg_cart_posted_quantity($raw) { return (is_string($raw) && preg_match('/^\d+$/', trim($raw))) ? (int) $raw : null; }
function pg_cart_line_takes_posted_quantity($posted, $by_offer) { return !$by_offer || ($posted === 0); }
function pg_order_item_quantity_refusal($id, $quantity, $reader = '') { return ($quantity > 100) ? 'too many' : ''; }
function pg_cart_remove_line($id) { unset(S::$lines[$id]); }
function remove_order_item($id) { unset(S::$lines[$id]); }
function pg_cart_line_quantity_write($order, $id, $quantity, $before) { S::$lines[$id]['quantity'] = $quantity; }
function pg_donation_amount_unreadable($raw) { return ($raw !== '') && !preg_match('/\d/', $raw); }
function pg_parse_amount($raw) { return (float) $raw; }
function pg_market_cart_typed_minor($amount, $current = null) { return (int) round($amount * 100); }
function pg_donation_amount_refusal($raw, $cents) { return ''; }
function pg_shipping_costs_update($ids) { S::$shipped = $ids; }

// shipping.php is loaded for its one function, which is stood in for above.
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php');
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/shipping.php');", '', $source));

function start()
{
	$line = array('order' => 5, 'quantity' => 1, 'price' => 1000, 'added_by_offer' => 0, 'ship_to_id' => 0);
	S::$lines = array(1 => $line, 2 => array('ship_to_id' => 9) + $line, 3 => array('added_by_offer' => 1) + $line, 4 => $line, 8 => array('order' => 6) + $line);
	S::$shipped = array();
}

function told($changed, $lf)
{
	$lines = array();
	foreach (S::$lines as $id => $line) {
		$lines[] = $id . ':' . $line['quantity'] . (($line['price'] !== 1000) ? '@' . $line['price'] : '');
	}

	return implode(' ', $lines) . ' | ' . implode(',', $lf ? $lf->marked : array()) . ' | ' . implode(',', S::$shipped) . ' | ' . var_export($changed, true);
}

$drawn = array('quantities_drawn' => array(1 => '1', 2 => '1'), 'donations_drawn' => array(4 => '10.00'));
$posts = array(
	'typed' => array(array('quantities' => array(1 => '3', 2 => '2')) + $drawn, array()),
	'untouched' => array(array('quantities' => array(1 => '1', 2 => '1'), 'donations' => array(4 => '10.00')) + $drawn, array()),
	'refused beside typed' => array(array('quantities' => array(1 => '', 2 => '2', 4 => '101')) + $drawn, array()),
	'letter' => array(array('quantities' => array(1 => 'x')) + $drawn, array()),
	'gift line' => array(array('quantities' => array(3 => '7')) + $drawn, array()),
	'another order' => array(array('quantities' => array(8 => '7'), 'donations' => array(8 => '1')) + $drawn, array()),
	'zero' => array(array('quantities' => array(1 => '0')) + $drawn, array()),
	'leaving line' => array(array('quantity' => array(1 => '3', 2 => '4')), array('skip' => 2)),
	'donation' => array(array('donations' => array(4 => '25.50')) + $drawn, array()),
	'donation without a figure' => array(array('donations' => array(4 => 'abc')) + $drawn, array()),
	'lists' => array(array('quantities' => '5', 'donations' => array(4 => array('1'))), array()),
	'update as drawn' => array(array('quantities' => array(1 => '1')) + $drawn, array('as_drawn' => true, 'newer' => true)),
	'apply over a newer one' => array(array('quantities' => array(1 => '1')) + $drawn, array('newer' => true)),
);
$out = array();

foreach ($posts as $name => $case) {
	start();
	if (!empty($case[1]['newer'])) {
		S::$lines[1]['quantity'] = 5;
	}
	$lf = new liveform('shopping_cart');
	$out[$name] = told(pg_cart_posted_lines_save($lf, 5, $case[0], $case[1]), $lf);
}

start();
S::$last = null;
pg_cart_posted_lines_keep(5, array('quantity' => array(1 => '6', 2 => '9')), 'express_order', 2);
$out['link on the payment page'] = S::$form . ' ' . told(null, S::$last);
S::$last = null;
pg_cart_posted_lines_keep(5, array(), 'shopping_cart', 2);
$out['plain link opens no form'] = var_export(S::$last, true);

echo json_encode($out);
