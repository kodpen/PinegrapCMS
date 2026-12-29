<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product forms of a set's parts in the two carts: which posted
 * fields a save takes, what the Checkout press and the page that places the
 * order refuse, how many sets a line may hold, and that a cart without such a
 * set is drawn and saved as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

foreach (array('bundle_part_forms', 'product_form_uploads', 'product_form_pieces', 'cart_quotes', 'widgets_lists_cart') as $cart_bundle_forms_module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $cart_bundle_forms_module . '.php');
}

/** The answers of helpers/cart_bundle_forms_run.php, asked once. */
function cart_bundle_forms_test_run($name)
{
	static $out = null;

	if ($out === null) {
		$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/cart_bundle_forms_run.php')), true);
	}

	pg_assert_true(is_array($out), 'the helper answers');

	return $out[$name];
}

function cart_bundle_forms_test_source($file)
{
	return pg_test_checkout_source($file);
}

function cart_bundle_forms_test_part($line, $part, $quantity, $kind = 'One Form per Quantity')
{
	return array('order_item_id' => (string) $line, 'product_id' => (string) $part, 'quantity' => (string) $quantity,
		'name' => 'CODE' . $part, 'short_description' => 'Part ' . $part, 'form_name' => '', 'form_quantity_type' => $kind, 'form_label_column_width' => '');
}

/** Whether the designed cart takes a posted field: the product it is of, the piece it names. */
function cart_bundle_forms_test_taken(array $line, array $parts, $product_id, $piece)
{
	$form = pg_bundle_posted_part_form($line, $parts, $product_id);

	return $form && ($piece >= 1) && ($piece <= 100) && pg_pfu_unit_in_line($piece, (int) $line['quantity'], $form['form_quantity_type'], $form['each']);
}

// Line 7 is two sets of two cups (3) and a tray (4) asked once; line 8 another set, holding part 9.
function test_cart_bundle_part_forms_a_posted_field_must_be_the_lines()
{
	$parts = pg_bundle_part_forms_grouped(array(
		cart_bundle_forms_test_part(7, 3, 2), cart_bundle_forms_test_part(7, 4, 1, 'One Form per Product'), cart_bundle_forms_test_part(8, 9, 1),
	));
	$line = array('id' => '7', 'quantity' => '2');

	foreach (array(1, 2, 3, 4) as $piece) {
		pg_assert_true(cart_bundle_forms_test_taken($line, $parts[7], 3, $piece), 'cup ' . $piece);
	}

	pg_assert_true(cart_bundle_forms_test_taken($line, $parts[7], 4, 1), 'the tray');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 5, 1), 'a field of any other product');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 0, 1), 'a field of no product');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 9, 1), 'a part of another line');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 3, 5), 'a piece the line does not hold');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 3, 0), 'no piece');
	pg_assert_false(cart_bundle_forms_test_taken($line, $parts[7], 4, 2), 'a second form of one asked once');
	pg_assert_false(cart_bundle_forms_test_taken(array('id' => '7', 'quantity' => '60'), $parts[7], 3, 101), 'a piece past the hundred drawn');
	pg_assert_true(cart_bundle_forms_test_taken(array('id' => '7', 'quantity' => '60'), $parts[7], 3, 100), 'the hundredth');
}

// cart_action.php asks exactly that, with the line read through its order.
function test_cart_bundle_part_forms_the_designed_cart_asks_it()
{
	$code = cart_bundle_forms_test_source('cart_action.php');
	$from = (int) strpos($code, '$_pg_part_forms = pg_bundle_order_part_forms($oid);');
	$block = substr($code, $from, (int) strpos($code, 'pg_product_form_clear_unposted($_pg_seen, $_pg_part_id);') - $from);

	pg_assert_contains("oi.order_id = '\" . (int)\$oid . \"'", $block, 'a line of this order');
	pg_assert_contains('if (!$owns && !empty($_pg_part_forms[$iid]))', $block, 'the own form first, as before');
	pg_assert_contains('$f_part ? (int)$f_part[\'each\'] : 1)) continue;', $block);
	pg_assert_contains('if ($qn > ($f_part ? 100 : 127)) continue;', $block);
	pg_assert_contains("'part_product_id' => \$f_part_id", $block, 'written as the part\'s');
	pg_assert_true(strpos($block, 'if ($qn > ($f_part') < strpos($block, "pg_list_rows_insert('form_data'"), 'refused before anything is written');
}

// An answer of one form of a line is cleared by a save of that form alone.
function test_cart_bundle_part_forms_the_own_answers_and_the_parts_stay_apart()
{
	$own = pg_pfu_reset_where(7, array(), 0, false, true);
	$part = pg_pfu_reset_where(7, array(), 0, false, true, 3);
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach (array(array($part, array('0', '4')), array($own, null)) as $case) {
		$pdo->exec('DROP TABLE IF EXISTS form_data');
		$pdo->exec('CREATE TABLE form_data (order_item_id INTEGER, form_field_id INTEGER, quantity_number INTEGER, part_product_id INTEGER)');
		$pdo->exec('INSERT INTO form_data VALUES (7, 1, 1, 0), (7, 30, 1, 3), (7, 40, 1, 4)');

		if ($case[1] !== null) {
			$pdo->exec('DELETE FROM form_data WHERE ' . $case[0]);
			pg_assert_same($case[1], array_map('strval', $pdo->query('SELECT part_product_id FROM form_data ORDER BY part_product_id')->fetchAll(PDO::FETCH_COLUMN)));
		}
	}

	pg_assert_contains('$number_of_forms) > 0, $pg_part);', cart_bundle_forms_test_source('shopping_cart.php'), 'the classic cart names the part');
}

function test_cart_bundle_part_forms_what_is_missing_names_part_and_field()
{
	$missing = cart_bundle_forms_test_run('missing');
	pg_assert_same(array(
		array('name' => 'order_item_8_quantity_number_1_form_field_31', 'label' => 'Cup: Logo'),
		array('name' => 'order_item_8_quantity_number_2_form_field_30', 'label' => 'Cup: Name'),
		array('name' => 'order_item_8_quantity_number_1_form_field_40', 'label' => 'Tray: Stain'),
	), $missing['is'], 'a file without its file, a blank text, an answer that is the line\'s own; no filled line, none saved for later');
	pg_assert_same(4, $missing['queries']);
	pg_assert_same(array('is' => array(), 'queries' => 1), cart_bundle_forms_test_run('missing_none'), 'a set whose parts ask nothing');
	pg_assert_same(array('is' => array(), 'queries' => 1), cart_bundle_forms_test_run('missing_no_set'), 'no set');

	$told = cart_bundle_forms_test_run('told')['is'];
	pg_assert_same('Cup: Logo is required.', reset($told));
	pg_assert_same('Tray: Stain is required. <a href="/cart-12">Fill it in in the cart</a>', end($told), 'one way back, on the last');
	pg_assert_same(array(), cart_bundle_forms_test_run('told_none')['is']);
}

function test_cart_bundle_part_forms_the_order_is_not_placed_without_a_lines_own_field()
{
	pg_assert_same(array(
		'order_item_20_quantity_number_2_form_field_30' => 'Big cup: Name is required.',
		'order_item_22_quantity_number_1_form_field_40' => 'Tray: Stain is required.',
		'order_item_24_quantity_number_1_form_field_60' => 'SHELF: width is required. <a href="/cart-12">Fill it in in the cart</a>',
	), cart_bundle_forms_test_run('told_own')['is'], 'not the filled line, not the one saved for later, not a text without a control');
	pg_assert_same(1, count(cart_bundle_forms_test_run('told_changed_form')['is']), 'an answer to a field that is gone is no answer for the cart');
}

function test_cart_bundle_part_forms_view_order_names_a_sold_lines_empty_fields()
{
	pg_assert_same(array(
		array(20 => array('Big cup (CUP): Name'), 22 => array('Tray (TRAY): Stain'), 24 => array('SHELF: width')),
		array(),
		array(),
	), cart_bundle_forms_test_run('sold')['is'], 'by the name it was sold under; a form made again since is not asked');

	pg_assert_same('', cart_bundle_forms_test_run('view_order')['is'], 'a cart is still asked, a cancelled order is not prepared');
}

// Nothing is charged before the page that places the order has asked it.
function test_cart_bundle_part_forms_no_order_is_placed_without_them()
{
	$code = cart_bundle_forms_test_source('submit_order.php');
	$at = strpos($code, 'pg_product_form_missing_told(');
	pg_assert_true($at !== false);
	pg_assert_true(strpos($code, 'pg_product_form_lines_over_limit(') < $at, 'beside the limit of the pieces');
	pg_assert_true(strpos($code, 'pg_bundle_part_answers_gone_drop(') < $at, 'a part taken out of the set is not asked');
	pg_assert_true(strpos($code, 'check_form_errors() == FALSE', $at) !== false, 'an error stops the order');
	$block = substr($code, 0, $at);
	pg_assert_true(strrpos($block, 'if (!$payment_returned) {') > strpos($block, 'check_reservations($liveform);'), 'a payment that comes back is placed');
}

function test_cart_bundle_part_forms_a_line_holds_a_hundred_pieces_of_a_part()
{
	pg_assert_same(array(50 => 50, 53 => 0, 54 => 25), cart_bundle_forms_test_run('most')['is'], 'only sets with a part asked once a piece, one listed twice added up');
	pg_assert_same(1, cart_bundle_forms_test_run('most')['queries']);
	pg_assert_same(0, cart_bundle_forms_test_run('most_again')['queries'], 'known for the request');

	$at = cart_bundle_forms_test_run('at_limit');
	pg_assert_same(array(array(), array(), array(), array(), array()), $at['is'], '100 pieces, a form asked once a line, no form, no set');

	list($gift, $twice, $crate) = cart_bundle_forms_test_run('over')['is'];
	pg_assert_contains('Gift set: each piece of Cup', $gift[0]);
	pg_assert_contains('Lower the quantity to 50 or less', $gift[0]);
	pg_assert_contains('or write to the shop', $gift[0]);
	pg_assert_contains('to 25 or less', $twice[0]);
	pg_assert_contains('cannot be ordered here', $crate[0], 'one set alone has more');
	pg_assert_false(strpos(cart_bundle_forms_test_run('staff')['is'][0], 'write to the shop'), 'the staff is the shop');

	pg_assert_same(array(1, 0, 0), array_map('count', cart_bundle_forms_test_run('smaller')['is']), 'the maximum quantity or the stock speaks in the cart');

	$line = cart_bundle_forms_test_run('line');
	pg_assert_same('', $line['is'][0]);
	pg_assert_contains('Gift set', $line['is'][1]);
	pg_assert_same(array('', ''), array_slice($line['is'], 2));
}

function test_cart_bundle_part_forms_a_quote_brings_what_a_line_holds()
{
	$product = array('enabled' => '1', 'selection_type' => 'quantity');
	$plan = pg_cart_quote_plan(
		array(array('product_id' => 1, 'quantity' => 80), array('product_id' => 2, 'quantity' => 1), array('product_id' => 3, 'quantity' => 80)),
		array(1 => $product + array('set_most' => 50), 2 => $product + array('set_most' => 0), 3 => $product)
	);

	pg_assert_same(array(array('product_id' => 1, 'quantity' => 50), array('product_id' => 3, 'quantity' => 80)), $plan['add']);
	pg_assert_same(array(array('product_id' => 2, 'reason' => 'unavailable')), $plan['skipped']);
}

// The lists of the designed cart find a field by its block's key.
function test_cart_bundle_part_forms_each_block_has_a_key_of_its_own()
{
	$block = array('number' => 1, 'count' => 1, 'legend' => '', 'has_legend' => false, 'fields' => array());
	$rows = pg_sw_list_cart_form_rows(array(
		array('item_id' => 7, 'form' => array($block, array('number' => 2) + $block, $block + array('key' => '700001900'), $block + array('key' => '700002900'))),
	));
	pg_assert_same(array('7001', '7002', '700001900', '700002900'), array_column($rows['cart.item_forms'][7], '__form_key'), 'a line\'s own keys as before');

	$code = cart_bundle_forms_test_source('includes/fn/bundle_part_forms.php');
	pg_assert_contains("sprintf('%05d', count(\$blocks) + 1) . '900'", $code, 'no own piece ends in 900');
	pg_assert_contains("\$part_column . \")", cart_bundle_forms_test_source('includes/fn/cart_form_reads.php'), 'the classic cart writes the part');
}

// A cart with no set, and one with a set whose parts ask nothing.
function test_cart_bundle_part_forms_a_cart_without_them_is_as_before()
{
	$line = array('id' => '7', 'item_id' => '7', 'product_id' => '50', 'form' => '1', 'quantity' => '2', 'fields' => array(array('type' => 'text box')));
	$answers = array(7 => array(1 => array(5 => 'Ada')));

	pg_assert_same(array($line), pg_bundle_line_forms($line, array()));
	pg_assert_same($line, pg_bundle_line_forms_joined($line, array($line)), 'the custom layout\'s item');
	pg_assert_same($answers, pg_bundle_part_form_answers($answers, array()));
	pg_assert_same(array(), pg_bundle_part_form_products(array()));
	pg_assert_same(array(), pg_bundle_item_part_form_blocks($line), 'the designed cart\'s blocks');
	pg_assert_same(null, pg_bundle_posted_part_form($line, array(), 50));

	$widget = cart_bundle_forms_test_source('includes/fn/widgets_cart.php');
	pg_assert_contains("if (!empty(\$r['part_forms'])) {", $widget);
	pg_assert_contains("isset(\$form['heading']) ?", cart_bundle_forms_test_source('includes/fn/widgets_order_preview.php'), 'a heading over a part alone');
}
