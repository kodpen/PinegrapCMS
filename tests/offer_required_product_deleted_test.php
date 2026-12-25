<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an offer whose required products, gift product or product group
 * were deleted (edit_offer_f.php: _pg_offer_rule_row_conditions(),
 * _pg_offer_load(), _pg_offer_sentences(), _pg_offer_is_incomplete()). The
 * products condition comes back with an empty list, All Offers marks the offer
 * Incomplete and an unchanged save is refused; a rule that never asked for a
 * product stays as it is. The checks run in a PHP process of their own on a
 * fake database layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a PHP process of its own: offer 1 uses rule 5, which asks
// $subtotal and $quantity of the products $product_ids; its result is $action
// (columns laid over a 10% discount on the order). Product 11 and product
// group 3 exist, nothing else does. Answers the JSON $body prints, null when
// PHP cannot be started.
function offer_required_product_deleted_run($subtotal, $quantity, $product_ids, $body, $action = array(), $conditions = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgoffgone');

	if ($file === false) {
		return null;
	}

	$rule = array('id' => 5, 'required_subtotal' => $subtotal, 'required_quantity' => $quantity);
	$action = array_merge(array(
		'id' => 9, 'offer_id' => 1, 'type' => 'discount order',
		'discount_order_amount' => 0, 'discount_order_percentage' => 10,
		'discount_product_product_id' => 0, 'discount_product_group_id' => 0, 'discount_product_target' => '',
		'discount_product_amount' => 0, 'discount_product_percentage' => 0,
		'add_product_product_id' => 0, 'add_product_quantity' => 0,
		'add_product_discount_amount' => 0, 'add_product_discount_percentage' => 0,
		'discount_shipping_percentage' => 0), $action);

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["rule"] = ' . var_export($rule, true) . ';' . "\n"
		. '$GLOBALS["rule_products"] = ' . var_export($product_ids, true) . ';' . "\n"
		. '$GLOBALS["action"] = ' . var_export($action, true) . ';' . "\n"
		. '$GLOBALS["conds"] = ' . var_export($conditions, true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['offer'] = array('id' => 1, 'code' => 'BOX', 'description' => '', 'status' => 'enabled', 'require_code' => 0,
	'start_date' => '2020-01-01', 'end_date' => '2099-12-31', 'only_apply_best_offer' => 0, 'scope' => 'order',
	'multiple_recipients' => 0, 'upsell' => 0, 'upsell_message' => '', 'upsell_trigger_subtotal' => 0,
	'upsell_trigger_quantity' => 0, 'upsell_action_button_label' => '', 'upsell_action_page_id' => 0,
	'offer_rule_id' => 5, 'user' => 1, 'timestamp' => 1);

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}
	$out = $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $var) {
		$out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out);
	}
	return $out;
}

function pg_schema_has($table, $column = null) { return true; }
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }

function db_value($sql)
{
	return preg_match("/SELECT COUNT\(\*\) FROM products WHERE id = '11'/", $sql)
		|| preg_match("/SELECT COUNT\(\*\) FROM product_groups WHERE id = '3'/", $sql) ? 1 : 0;
}

function db_values($sql)
{
	return (strpos($sql, 'FROM offer_rules_products_xref') !== false) ? $GLOBALS['rule_products'] : array();
}

function db_items($sql)
{
	if (strpos($sql, 'FROM offers_offer_actions_xref') !== false) {
		return array($GLOBALS['action']);
	}
	if (strpos($sql, 'FROM offer_rules_products_xref') !== false) {
		return array_map(function ($id) { return array('offer_rule_id' => 5, 'product_id' => $id); }, $GLOBALS['rule_products']);
	}
	if (strpos($sql, 'FROM offer_rules') !== false) {
		return array($GLOBALS['rule']);
	}
	if (strpos($sql, 'FROM offer_conditions') !== false) {
		return $GLOBALS['conds'];
	}
	if (strpos($sql, 'FROM product_groups') !== false) {
		return array(array('id' => 3, 'name' => 'Boxes', 'parent_id' => 0));
	}
	if (strpos($sql, 'FROM products') !== false) {
		return array(array('id' => 11, 'name' => 'BOX', 'short_description' => 'Box', 'enabled' => 1, 'recycled' => 0, 'price' => 100));
	}
	if (strpos($sql, 'FROM offers') !== false) {
		return array($GLOBALS['offer']);
	}
	return array();
}

function db_item($sql)
{
	if (strpos($sql, 'FROM offers') !== false) {
		return $GLOBALS['offer'];
	}
	return (strpos($sql, 'FROM offer_rules') !== false) ? $GLOBALS['rule'] : null;
}

function db($sql) { return true; }

define("BASE_CURRENCY_SYMBOL", "$");
require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php';
require PG_FUNCTIONS_DIR . '/edit_offer_f.php';

PHP
		. $body;

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// What the editor, the list and an unchanged save make of the offer.
function offer_required_product_deleted_body()
{
	return <<<'PHP'
$state = _pg_offer_load(1);
$products = _pg_offer_products();
$checked = _pg_offer_validate($state);
echo json_encode(array(
	'conditions' => $state['conditions'],
	'incomplete' => _pg_offer_is_incomplete($state),
	'errors'     => $checked['errors'],
	'condition_chips' => array_map(function ($c) use ($products) { return _pg_offer_condition_chip($c, $products); }, $state['conditions']),
	'action_chips'    => array_map(function ($a) use ($products) { return _pg_offer_action_chip($a, $products); }, $state['actions'])));
PHP;
}

function test_offer_with_deleted_required_product_asks_for_one()
{
	$r = offer_required_product_deleted_run(0, 2, array(), offer_required_product_deleted_body());

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('type' => 'products', 'product_ids' => array(), 'quantity' => 2)), $r['conditions'], 'the condition comes back with an empty list');
	pg_assert_true($r['incomplete'], 'All Offers marks it Incomplete');
	pg_assert_same(array('conditions.0.product_ids' => 'Please select at least one product.'), $r['errors'], 'an unchanged save is refused');
	pg_assert_same(array('? × 2'), $r['condition_chips'], 'the chip says a product is missing');
}

// A subtotal beside the products condition does not hide the missing product.
function test_offer_with_deleted_required_product_and_subtotal()
{
	$r = offer_required_product_deleted_run(5000, 1, array(), offer_required_product_deleted_body());

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('subtotal', 'products'), array_column($r['conditions'], 'type'), 'both conditions are there');
	pg_assert_true($r['incomplete'], 'Incomplete');
	pg_assert_same(array('conditions.1.product_ids' => 'Please select at least one product.'), $r['errors'], 'refused');
}

// A rule that never asked for a product holds quantity 0: no condition is
// added, and it saves as before. So does a rule whose product is still there.
function test_offer_rule_without_deleted_products_as_before()
{
	$body = offer_required_product_deleted_body();
	$cases = array(
		'no condition' => array(0, 0, array(), array()),
		'subtotal only' => array(5000, 0, array(), array('subtotal')),
		'a live product' => array(0, 2, array(11), array('products')));

	foreach ($cases as $label => $case) {
		$r = offer_required_product_deleted_run($case[0], $case[1], $case[2], $body);

		if ($r === null) {
			return;
		}

		pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
		pg_assert_same($case[3], array_column($r['conditions'], 'type'), $label);
		pg_assert_false($r['incomplete'], $label . ': complete');
		pg_assert_same(array(), $r['errors'], $label . ': saves');
	}
}

// The dashboard's sentences read the same tables in one go.
function test_offer_sentence_names_the_missing_product()
{
	$body = 'echo json_encode(_pg_offer_sentences(array(1)));';
	$r = offer_required_product_deleted_run(0, 2, array(), $body);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_contains('cart has at least 2 of ?', $r[1], 'the condition is in the sentence');

	$r = offer_required_product_deleted_run(5000, 0, array(), $body);
	pg_assert_same(false, strpos($r[1], 'cart has at least'), 'a rule without products names none');

	$r = offer_required_product_deleted_run(0, 0, array(), $body, array('type' => 'add product', 'add_product_product_id' => 77, 'add_product_quantity' => 1, 'add_product_discount_percentage' => 100));
	pg_assert_contains('1 × ? added as a gift', $r[1], 'a deleted gift is a question mark');
}

// A result or a condition that names a product or a group deleted since gives
// nothing at checkout: the list marks it, and says "?" where the name was.
function test_offer_naming_a_deleted_record_is_incomplete()
{
	$body = offer_required_product_deleted_body();
	$gift = array('type' => 'add product', 'add_product_quantity' => 1, 'add_product_discount_percentage' => 100);
	$discount = array('type' => 'discount product', 'discount_product_percentage' => 10);
	$group = function ($id) {
		return array(array('offer_id' => 1, 'type' => 'product group', 'int_value' => 2, 'text_value' => $id));
	};
	$cases = array(
		'gift, live' => array(array('add_product_product_id' => 11) + $gift, array(), false, '1 × Box gift'),
		'gift, deleted' => array(array('add_product_product_id' => 77) + $gift, array(), true, '1 × ? gift'),
		'discounted product, live' => array(array('discount_product_product_id' => 11) + $discount, array(), false, 'Box 10%'),
		'discounted product, deleted' => array(array('discount_product_product_id' => 77) + $discount, array(), true, '? 10%'),
		'discounted group, live' => array(array('discount_product_group_id' => 3, 'discount_product_target' => 'group') + $discount, array(), false, 'Boxes 10%'),
		'discounted group, deleted' => array(array('discount_product_group_id' => 77, 'discount_product_target' => 'group') + $discount, array(), true, '? 10%'),
		'group condition, one of two live' => array(array(), $group('77,3'), false, 'Order 10%'),
		'group condition, deleted' => array(array(), $group('77'), true, 'Order 10%'));

	foreach ($cases as $label => $case) {
		$r = offer_required_product_deleted_run(0, 0, array(), $body, $case[0], $case[1]);

		if ($r === null) {
			return;
		}

		pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
		pg_assert_same($case[2], $r['incomplete'], $label . ': incomplete');
		pg_assert_same(array($case[3]), $r['action_chips'], $label . ': result chip');

		if ($label === 'group condition, deleted') {
			pg_assert_same(array('? × 2'), $r['condition_chips'], $label . ': condition chip');
		}
	}
}

// validate_offer() and check_upsell() run from their source on fakes: the
// offer's rule, the products it still requires, and a cart that is empty or
// holds product 11 three times (subtotal 9000). Answers array(valid, up-sell).
function offer_required_product_deleted_cart($subtotal, $quantity, $product_ids, $cart_full)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$code = '';

	foreach (array('validate_offer', 'check_upsell', 'pg_offer_rule_products_gone') as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match)) {
			$code .= $match[0] . "\n";
		}
	}

	$code = str_replace(array("require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');", 'mysqli_num_rows($result)', 'mysqli_fetch_assoc($result)'),
		array('', 'count($result)', '$result[0]'), $code);
	$file = @tempnam(sys_get_temp_dir(), 'pgoffcart');

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || ($file === false)) {
		return null;
	}

	$rule = array('scope' => 'order', 'offer_rule_id' => 5, 'required_subtotal' => $subtotal, 'required_quantity' => $quantity);
	$offer = array('id' => 1, 'upsell' => 1, 'upsell_trigger_subtotal' => 0, 'upsell_trigger_quantity' => 0,
		'offer_rule_id' => 5, 'offer_rule_required_subtotal' => $subtotal, 'offer_rule_required_quantity' => $quantity);

	file_put_contents($file, '<?php' . "\n"
		. 'define("ECOMMERCE_SHIPPING", false); define("ECOMMERCE_RECIPIENT_MODE", "single recipient");' . "\n"
		. 'function e($v) { return (string) $v; }' . "\n"
		. 'function lang($t) { return $t; }' . "\n"
		. 'function db_q($sql, $args = array()) { return array(' . var_export($rule, true) . '); }' . "\n"
		. 'function db_q_rows($sql, $args = array()) { return db_q($sql, $args); }' . "\n"
		. 'function db_items($sql) { return ' . var_export(array_map(function ($id) { return array('id' => $id); }, $product_ids), true) . '; }' . "\n"
		. 'function pg_market_cart_offer_row($row) { return $row; }' . "\n"
		. 'function pg_offer_customer_conditions_met($id) { return true; }' . "\n"
		. 'function pg_offer_cart_conditions_met($id, $ship_to_id) { return true; }' . "\n"
		. 'function pg_offer_group_upsell_met($id, $trigger, $ship_to_id) { return true; }' . "\n"
		. 'function pg_offer_cart_added_lines_amount() { return 0; }' . "\n"
		. 'function pg_offer_frees_cheapest($id) { return false; }' . "\n"
		. 'function get_order_subtotal() { return ' . ($cart_full ? 9000 : 0) . '; }' . "\n"
		. 'function check_for_products_in_cart($r) { return ' . ($cart_full ? 'in_array(array("id" => 11), $r["products"]) && ($r["quantity"] <= 3)' : 'false') . '; }' . "\n"
		. $code
		. 'echo json_encode(array(validate_offer(1), check_upsell(' . var_export($offer, true) . ')));');

	$out = array();
	$status = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	return ($status === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_offer_with_deleted_required_product_fits_no_cart()
{
	$cases = array(
		'deleted product, empty cart' => array(0, 2, array(), false, array(false, false)),
		'deleted product, full cart' => array(0, 2, array(), true, array(false, false)),
		'deleted product and a subtotal, full cart' => array(5000, 1, array(), true, array(false, false)),
		'live product, empty cart' => array(0, 2, array(11), false, array(false, true)),
		'live product, full cart' => array(0, 2, array(11), true, array(true, true)),
		'no products condition, empty cart' => array(0, 0, array(), false, array(true, true)),
		'subtotal only, empty cart' => array(5000, 0, array(), false, array(false, true)),
		'subtotal only, full cart' => array(5000, 0, array(), true, array(true, true)));

	foreach ($cases as $label => $case) {
		$answer = offer_required_product_deleted_cart($case[0], $case[1], $case[2], $case[3]);

		if ($answer === null) {
			return;
		}

		pg_assert_same($case[4], $answer, $label . ': applies, up-sell');
	}
}

// The question before products leave the Recycle Bin for good names the
// offers that need a new product: only those whose every required product is
// among them, five by name and the rest counted.
function test_catalog_purge_names_the_offers()
{
	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'));
	pg_assert_true(preg_match('/^    function catalogPurgeOfferNote\(.*?^    \}/ms', $source, $match) === 1, 'the note is found');

	$file = @tempnam(sys_get_temp_dir(), 'pgpurge');
	file_put_contents($file, 'var L = { catalog_purge_offers: "one", catalog_purge_offers_more: "more" };'
		. 'function fmt(t, v) { return [t].concat(v).join("|"); }' . ($match[0] ?? '')
		. 'var o = [{code: "A", products: [1]}, {code: "B", products: [1, 2]}, {code: "A", products: [2]}];'
		. 'var p = function (id) { return {kind: "product", id: id}; };'
		. 'var many = ["C", "D", "E", "F", "G", "H", "I"].map(function (c) { return {code: c, products: [1]}; });'
		. 'console.log(JSON.stringify([catalogPurgeOfferNote(o, [p(1)]), catalogPurgeOfferNote(o, [p("1"), p(2)]), catalogPurgeOfferNote(o, [p(3)]),'
		. ' catalogPurgeOfferNote(o, [{kind: "group", id: 1}]), catalogPurgeOfferNote(o, [], true), catalogPurgeOfferNote(many, [p(1)]), catalogPurgeOfferNote(undefined, [p(1)])]));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	pg_assert_same(array('one|A', 'one|A, B', '', '', 'one|A, B', 'more|C, D, E, F, G|2', ''), json_decode(implode("\n", $out), true), 'the offers named');
}
