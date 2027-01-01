<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an add to cart the server refuses over its quantity: the product
 * page comes back with the variant, the recipient and the typed values in
 * place, and the notices about a quantity name the product as its cart line
 * does, without the shop's own code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_page_refused.php');

/** The fields of a refused form as the session holds them. */
function product_page_refused_fields($fields = array())
{
	return $fields + array(
		'__posted' => true,
		'product_id' => array('value' => '72'),
		'quantity' => array('value' => '2,5', 'error' => true),
		'ship_to' => array('value' => 'Tom'),
		'add_name' => array('value' => ''),
	);
}

/** A form that keeps what it is given, for the address of the page. */
function product_page_refused_form($values)
{
	return new class($values) {
		public $values;
		public function __construct($values) { $this->values = $values; }
		public function get_field_value($field) { return $this->values[$field] ?? ''; }
		public function assign_field_value($field, $value) { $this->values[$field] = $value; }
	};
}

function test_product_page_refused_goes_back_to_the_variant_chosen()
{
	$form = product_page_refused_form(array('current_url' => '/shop/Office_Chair?x=1', 'drawn_address' => 'Office_Chair'));
	pg_assert_same('/shop/Orange-Chair?x=1', pg_product_page_refused_path($form, 'Orange-Chair'), 'the set page');
	pg_assert_same('/shop/Orange-Chair?x=1', $form->values['current_url'], 'the form is kept for that address');

	$form = product_page_refused_form(array('current_url' => '/shop/Office_Chair'));
	pg_assert_same('/shop/Office_Chair', pg_product_page_refused_path($form, 'Orange-Chair'), 'a page that does not say where it was drawn');

	$form = product_page_refused_form(array('current_url' => '//evil.example/Office_Chair', 'drawn_address' => 'Office_Chair'));
	pg_assert_false(strpos(pg_product_page_refused_path($form, 'Orange-Chair'), 'evil') !== false, 'never another site');
}

function test_product_page_refused_typed_values()
{
	pg_assert_same(array('product_id' => 72, 'quantity' => '2,5', 'ship_to' => 'Tom', 'add_name' => '', 'quantity_error' => true),
		pg_product_page_typed(product_page_refused_fields()));

	$none = array('product_id' => 0, 'quantity' => null, 'ship_to' => null, 'add_name' => null, 'quantity_error' => false);
	pg_assert_same($none, pg_product_page_typed(null), 'no form');
	pg_assert_same($none, pg_product_page_typed(product_page_refused_fields(array('__posted' => false))), 'nothing was sent');
	pg_assert_same($none, pg_product_page_typed(product_page_refused_fields(array('product_id' => array('value' => '72', 'error' => true)))), 'a product off sale is not chosen again');
	pg_assert_same($none, pg_product_page_typed(product_page_refused_fields(array('product_id' => array('value' => "1' OR 1")))), 'an id that is none');
	pg_assert_same(null, pg_product_page_typed(product_page_refused_fields(array('quantity' => array('value' => array('1')))))['quantity'], 'a list');
}

function test_product_page_refused_boxes()
{
	$html = '<input class="form-control" type="text" name="add_name" data-pg-recipient-input="1" style="display:none; width:9em">'
		. '<input class="form-control" type="text" name="quantity" min="1" value="1" max="5">';
	$typed = array('quantity' => '9"$1', 'add_name' => 'Ayşe');

	pg_assert_same('<input class="form-control" type="text" name="add_name" value="Ayşe" data-pg-recipient-input="1" style="width:9em">'
		. '<input class="form-control" type="text" name="quantity" value="9&quot;$1" min="1" max="5">', pg_product_page_typed_boxes($html, $typed, true));
	pg_assert_contains('display:none', pg_product_page_typed_boxes($html, $typed, false), 'a recipient of the list: the name stays hidden');
	pg_assert_same($html, pg_product_page_typed_boxes($html, array('quantity' => null, 'add_name' => null), false), 'nothing typed');
}

function test_product_page_refused_recipient_stays_chosen()
{
	$new = lang('- add name below -');
	$options = array('' => '', 'myself' => 'myself', 'Tom' => 'Tom', $new => $new);

	pg_assert_contains('value="Tom" selected>', pg_civ_recipient_options_html($options, 'Tom'));
	pg_assert_contains('data-pg-recipient-add="1" selected>', pg_civ_recipient_options_html($options, $new));

	foreach (array('', 'Gone') as $picked) {
		$html = pg_civ_recipient_options_html($options, $picked);
		pg_assert_contains('value="myself" selected>', $html, 'the first one');
		pg_assert_same(1, substr_count($html, ' selected'));
	}
}

// Every refusal after the product is known goes back the same way.
function test_product_page_refused_every_refusal_keeps_the_choice()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/catalog_detail.php');
	$after = substr($source, (int) strpos($source, '$_ship_to_val   ='));

	pg_assert_same(9, substr_count($after, 'pg_product_page_refused_path($liveform, $address_name)'));
	pg_assert_same(1, substr_count($after, "get_field_value('current_url')"), 'the donation of a list alone');

	$view = pg_test_function_source('_render_system_widget_catalog_item_view');
	pg_assert_same(2, substr_count($view, 'ORDER BY {$_civ_kept_first}pgx.sort_order'), 'a set at its own address');
}

function test_cart_notice_names_the_product_as_its_line_does()
{
	pg_assert_same('Mug', pg_cart_notice_product_name('Mug', 'MUG-1'), 'no code');
	pg_assert_same('MUG-1', pg_cart_notice_product_name(' ', 'MUG-1'), 'the code where there is no other name');
	pg_assert_same(lang('an item'), pg_cart_notice_product_name(null, null));

	foreach (array('check_quantity', 'check_inventory', 'check_reservations', 'pg_order_lines_check', 'pg_bundle_check_inventory') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('pg_cart_notice_product_name(', $source, $function);
		pg_assert_false(strpos($source, "' - '") !== false, $function . ': no code in front of the name');
	}
}
