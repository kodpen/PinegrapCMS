<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the cart's pages say when a product or a quantity is refused: a
 * product is named as the store names it, without the "An error occurred:"
 * heading, and a designed cart marks a quantity it cannot read instead of
 * going on to the checkout with the old one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The handlers need a database, so their refusals are read in the source.
function test_cart_refusals_name_the_product_as_the_store_does()
{
	$places = array('cart_action.php' => 2, 'shopping_cart.php' => 1, 'order_form.php' => 5);

	foreach ($places as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		preg_match_all('/^.*Sorry, \{var:1\} is not currently available\..*$/m', $source, $found);
		pg_assert_same($count, count($found[0]), $file . ': refusals found');

		foreach ($found[0] as $line) {
			pg_assert_same(1, preg_match('/, false\);\s*$/', $line), $file . ': no heading: ' . trim($line));
			// A saved line's name comes from pg_cart_restore_unavailable(),
			// which gives the store name.
			pg_assert_true(strpos($line, 'pg_product_store_name(') !== false || strpos($line, '$_save_unavailable') !== false, $file . ': ' . trim($line));
		}

		pg_assert_false(strpos($source, '$product_description') !== false, $file . ': no SKU in front of the name');
	}
}

function test_add_to_cart_names_the_product_as_the_store_does()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_to_cart.php');

	pg_assert_contains("'Sorry, {var:1} is not currently available.', 'vars' => array(h(pg_tr_data_text(pg_product_store_name(\$product['short_description'], \$product['name']))))", $source);
	pg_assert_false(strpos($source, '$product_description') !== false, 'no SKU in front of the name');
}

function test_designed_cart_marks_a_quantity_it_cannot_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php');

	$gift = strpos($source, "pg_cart_line_takes_posted_quantity(\$q, \$line['added_by_offer'])) continue;");
	$mark = strpos($source, "\$lf->mark_error(\$box . '[' . \$iid . ']', lang('Please enter a valid quantity.'));");
	$remove = strpos($source, 'if ($q <= 0) {');

	pg_assert_true($mark !== false, 'the box is marked');
	pg_assert_true($gift !== false && $gift < $mark, 'a line of this order, and no gift, whose box is read-only');
	pg_assert_true($remove !== false && $mark < $remove, 'before the quantity is used');
	pg_assert_false(strpos($source, 'if ($q === null) continue;') !== false, 'nothing is skipped in silence');
}

function test_designed_cart_quantity_box_is_a_text_box()
{
	$node = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'input',
		'_bindings' => array('value' => 'cart_qty'),
		'_attrs' => array(array('name' => 'type', 'value' => 'number'), array('name' => 'inputmode', 'value' => 'decimal'), array('name' => 'max', 'value' => '5'))));
	_apply_shopping_cart_bindings($node, array('cart_form_id' => 'f'));

	$names = array_column($node['props']['_attrs'], 'name');
	$attrs = array_column($node['props']['_attrs'], 'value', 'name');
	pg_assert_same(count($names), count(array_unique($names)), 'no attribute twice');
	pg_assert_same('text', $attrs['type']);
	pg_assert_same('numeric', $attrs['inputmode']);
	pg_assert_same('off', $attrs['autocomplete']);
	pg_assert_same('5', $attrs['max'], 'what the designer gave is kept');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains('<input type="text" inputmode="numeric" autocomplete="off" name="quantities[', $source, 'the ready-made box');
}

// A donation's row turns the same box into its amount box.
function test_donation_box_has_one_keyboard()
{
	$html = _pg_cart_retarget_qty_box('<input type="text" inputmode="numeric" autocomplete="off" name="quantities[9]" value="1">', 'quantities[9]', 9, '10,00');

	pg_assert_same(1, substr_count($html, 'inputmode='));
	pg_assert_contains('inputmode="decimal"', $html);
	pg_assert_contains('name="donations[9]"', $html);
}

function test_refused_quantity_box_shows_what_was_typed()
{
	$form = new pg_liveform_snapshot(array(
		'quantities[7]' => array('value' => '1,5"', 'error' => true, 'error_message' => 'x'),
		'quantities[8]' => array('error' => true, 'error_message' => 'x'),
	));
	$box = '<b>a</b><input class="form-control" type="text" name="quantities[%d]" value="3"><i></i>';

	$html = pg_cart_refused_qty_box(sprintf($box, 7), 'quantities[7]', $form);
	pg_assert_same('<b>a</b><input class="form-control is-invalid" type="text" name="quantities[7]" value="1,5&quot;" aria-invalid="true"><i></i>', $html);
	pg_assert_same($html, pg_cart_refused_qty_box($html, 'quantities[7]', $form), 'marked once');

	pg_assert_contains('value="3" aria-invalid="true"', pg_cart_refused_qty_box(sprintf($box, 8), 'quantities[8]', $form), 'without a typed text the line\'s own');
	pg_assert_same(sprintf($box, 9), pg_cart_refused_qty_box(sprintf($box, 9), 'quantities[9]', $form), 'the other rows are left');

	// The recurring table draws the row a second time; a box without a class.
	$twice = str_repeat('<input name="quantities[7]" value="$1">', 2);
	pg_assert_same(2, substr_count(pg_cart_refused_qty_box($twice, 'quantities[7]', $form), 'class="is-invalid"'), 'every box of the line');
}

// The quantity a stepper button or an arrow key starts from.
function test_stepper_reads_what_the_box_holds()
{
	$js = _pg_qty_stepper_inline_js();

	if ($js === '' || !function_exists('exec')) {
		return;
	}

	exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgstep');
	file_put_contents($file, 'var on = {}; var window = {}; function Event(t) { this.type = t; }'
		. 'var document = { addEventListener: function (t, f) { on[t] = f; } };'
		. str_replace(array('<script>', '</script>'), '', $js)
		. 'function press(value, key, more) { var stopped = false; var box = Object.assign({ type: "text", name: "quantities[7]", value: value, step: "", min: "", max: "", inputMode: "numeric",'
		. ' dispatchEvent: function () {}, matches: function () { return this.type === "text" && this.name.indexOf("quantities[") === 0; } }, more || {});'
		. ' box.closest = function () { return null; }; on.keydown({ key: key, target: box, preventDefault: function () { stopped = true; } }); return [box.value, stopped]; }'
		. 'console.log(JSON.stringify([press("2", "ArrowUp"), press("2", "ArrowDown"), press("0", "ArrowDown"), press("", "ArrowDown"), press("1.250", "ArrowUp"),'
		. ' press("1,250", "ArrowUp"), press("1,5", "ArrowUp"), press("5", "ArrowUp", {max: "5"}), press("2", "a"), press("2", "ArrowUp", {type: "number"}), press("2", "ArrowUp", {readOnly: true}),'
		. ' press("2", "ArrowUp", {name: "quantity"}), press("2", "ArrowUp", {name: "quantity[7]"}), press("2", "ArrowUp", {name: "product_7"}), press("2", "ArrowUp", {name: "phone"}), press("2", "ArrowDown", {name: "quantity", min: "2"})]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_same(array('3', '1', '0', '0', '1251', '1251', '2', '5', '2', '2', '2', '3', '3', '3', '2', '2'), array_column($answer, 0));
	pg_assert_same(false, $answer[8][1], 'typing goes on');
}
