<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products an offer on a product group reaches
 * (includes/fn/ecommerce.php: pg_offer_group_tree_ids(),
 * pg_offer_products_by_group(), pg_offer_group_products()): the group's own
 * and those of every group under it, for the discount, for the condition
 * "Cart contains a product from these groups", for the up-sell and for the
 * offer editor's count (edit_offer_f.php). The readers run in a PHP process of
 * their own on a fake database layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body on a catalogue of
//   1 Shop > 2 Spring > 3 Shirt (a variant set) and 4 Dresses > 5 Long
//   2 Spring > 6 Old (in the Recycle Bin) > 7 Restored (live)
//   8 and 9, each the other's parent; 10 empty
// and the cart $cart (product id => quantity). Products: 20 in 2, 30 and 31
// in 3, 50 in 5, 60 in 6, 70 in 7, 80 in 8, 90 in 9; 31 is in the Recycle
// Bin, 50 is off sale. Answers the JSON $body prints, null when PHP cannot
// be started.
function offer_group_tree_run($body, $cart = array(), $condition_groups = '2', $needed = 1)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgofftree');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["cart"] = ' . var_export($cart, true) . ';' . "\n"
		. '$GLOBALS["conds"] = ' . var_export(array(array('type' => 'product group', 'int_value' => $needed, 'text_value' => $condition_groups)), true) . ';' . "\n"
		. <<<'PHP'
$_SESSION = array('ecommerce' => array('order_id' => 1));
$GLOBALS['parents'] = array(1 => 0, 2 => 1, 3 => 2, 4 => 2, 5 => 4, 6 => 2, 7 => 6, 8 => 9, 9 => 8, 10 => 1);
$GLOBALS['links'] = array(array(2, 20), array(3, 30), array(3, 31), array(2, 30), array(5, 50), array(6, 60), array(7, 70), array(8, 80), array(9, 90));
$GLOBALS['tree_reads'] = 0;
$GLOBALS['link_reads'] = 0;

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_catalog_recycle_ready() { return true; }
function pg_catalog_live_filter($table) { return " AND (" . $table . ".recycled = '0')"; }
function array_finder($rows, $key, $value)
{
	foreach ($rows as $row) {
		if ($row[$key] == $value) {
			return $row;
		}
	}
	return false;
}
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }
function db_value($sql) { return 0; }

function db_values($sql)
{
	// The products on sale: all but 50, and 31 in the bin.
	if (strpos($sql, "FROM products WHERE enabled = '1'") !== false) {
		return array('20', '30', '60', '70', '80', '90');
	}
	return array();
}

function db_items($sql)
{
	if (strpos($sql, 'FROM offer_conditions') !== false) {
		return $GLOBALS['conds'];
	}
	if (strpos($sql, 'FROM product_groups') !== false) {
		if (strpos($sql, 'recycled') !== false) {
			$GLOBALS['tree_reads']++;
		}
		$rows = array();
		foreach ($GLOBALS['parents'] as $id => $parent_id) {
			$rows[] = array('id' => (string) $id, 'name' => 'G' . $id, 'parent_id' => (string) $parent_id, 'recycled' => ($id === 6) ? '1' : '0');
		}
		return $rows;
	}
	if (preg_match('/FROM products_groups_xref.*product_group IN \(([\d,]+)\)/s', $sql, $m)) {
		$GLOBALS['link_reads']++;
		$binned_out = (strpos($sql, "products.recycled = '0'") !== false);
		$rows = array();
		foreach ($GLOBALS['links'] as $link) {
			if (in_array($link[0], explode(',', $m[1])) && !($binned_out && ($link[1] === 31))) {
				$rows[] = array('product_group' => (string) $link[0], 'product' => (string) $link[1]);
			}
		}
		return $rows;
	}
	if (strpos($sql, 'FROM order_items') !== false) {
		$rows = array();
		foreach ($GLOBALS['cart'] as $product_id => $quantity) {
			$rows[] = array('product_id' => (string) $product_id, 'quantity' => (string) $quantity);
		}
		return $rows;
	}
	return array();
}

function db_item($sql) { return null; }
function db($sql) { return true; }

require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require PG_FUNCTIONS_DIR . '/edit_offer_f.php';

function sorted($ids) { sort($ids); return $ids; }

PHP
		. $body;

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);

	return (($code === 0) && ($answer !== null)) ? $answer : array('error' => implode("\n", $out));
}

function test_offer_group_tree_ids_is_pure()
{
	$children = array(0 => array(1), 1 => array(2, 6), 2 => array(3), 6 => array(7), 8 => array(9), 9 => array(8));

	$ids = pg_offer_group_tree_ids($children, array(6 => true), 1);
	sort($ids);
	pg_assert_same(array(1, 2, 3, 7), $ids, 'every level; a binned group is left out, the live one under it is not');
	pg_assert_same(array(3), pg_offer_group_tree_ids($children, array(), 3), 'a group with none under it');
	pg_assert_same(array(6, 7), pg_offer_group_tree_ids($children, array(6 => true), 6), 'the group the offer names is always counted');

	$ring = pg_offer_group_tree_ids($children, array(), 8);
	sort($ring);
	pg_assert_same(array(8, 9), $ring, 'a group that is its own ancestor ends the walk');
}

function test_offer_group_products_reach_the_groups_under_it()
{
	$r = offer_group_tree_run('echo json_encode(array(
		"shop" => sorted(pg_offer_group_products(1)),
		"spring" => sorted(pg_offer_group_products(2)),
		"set" => pg_offer_group_products("3"),
		"ring" => sorted(pg_offer_group_products(8)),
		"empty" => pg_offer_group_products(10),
		"none" => pg_offer_group_products(0),
		"list" => sorted(pg_offer_group_products(array(3, 4, 3, 0))),
		"again" => count(pg_offer_group_products(1)),
		"tree_reads" => $GLOBALS["tree_reads"],
		"link_reads" => $GLOBALS["link_reads"],
	));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(20, 30, 50, 70), $r['shop'], 'two and three levels down, each product once');
	pg_assert_same(array(20, 30, 50, 70), $r['spring'], 'a variant set\'s products, without the binned product and the binned group');
	pg_assert_same(array(30), $r['set']);
	pg_assert_same(array(80, 90), $r['ring']);
	pg_assert_same(array(), $r['empty']);
	pg_assert_same(array(), $r['none']);
	pg_assert_same(array(30, 50), $r['list'], 'several groups together');
	pg_assert_same(4, $r['again']);
	pg_assert_same(1, $r['tree_reads'], 'the tree is read once a request');
	pg_assert_same(6, $r['link_reads'], 'a group\'s products are read once');
}

function test_offer_group_discount_targets_a_product_under_the_group()
{
	$r = offer_group_tree_run('$action = array("discount_product_target" => "group", "discount_product_group_id" => 2, "discount_product_product_id" => 0);
	echo json_encode(array(
		"set" => pg_offer_action_targets_product($action, "30"),
		"deep" => pg_offer_action_targets_product($action, 50),
		"binned" => pg_offer_action_targets_product($action, 31),
		"outside" => pg_offer_action_targets_product($action, 80),
	));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('set' => true, 'deep' => true, 'binned' => false, 'outside' => false), $r);
}

function test_offer_group_condition_counts_a_product_under_the_group()
{
	$body = 'echo json_encode(array("met" => pg_offer_cart_conditions_met(1), "upsell" => pg_offer_group_upsell_met(1, 1)));';

	$cases = array(
		'two from the groups under it' => array(array(30 => 1, 50 => 1), '2', 2, array('met' => true, 'upsell' => true)),
		'one of the two needed'        => array(array(50 => 1), '1', 2, array('met' => false, 'upsell' => true)),
		'a product of another group'   => array(array(80 => 5), '2', 2, array('met' => false, 'upsell' => false)),
		'a product in the bin'         => array(array(31 => 5), '2', 2, array('met' => false, 'upsell' => false)),
	);

	foreach ($cases as $label => $case) {
		$r = offer_group_tree_run($body, $case[0], $case[1], $case[2]);

		if ($r === null) {
			return;
		}

		pg_assert_same($case[3], $r, $label);
	}
}

// The editor's row counts what the cart counts, products on sale only.
function test_offer_editor_counts_the_products_the_offer_reaches()
{
	$r = offer_group_tree_run('$reach = array();
	foreach (_pg_offer_product_groups_with_reach() as $group) { $reach[$group["name"]] = $group["reach"]; }
	echo json_encode(array("reach" => $reach, "link_reads" => $GLOBALS["link_reads"]));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(3, $r['reach']['G1'], '20, 30 and 70: 50 is off sale');
	pg_assert_same(3, $r['reach']['G2']);
	pg_assert_same(1, $r['reach']['G3'], 'the binned variant is not counted');
	pg_assert_same(0, $r['reach']['G4'], 'only a product off sale under it');
	pg_assert_same(0, $r['reach']['G10']);
	pg_assert_same(1, $r['link_reads'], 'one query for every group');
}
