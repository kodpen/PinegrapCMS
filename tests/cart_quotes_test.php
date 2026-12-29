<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure rules of cart quotes (includes/fn/cart_quotes.php):
 * the shape and the kept parts of a link's token, where a quote stands, the
 * lines a form or the API may keep, and what the link puts into the cart
 * against the catalogue as it is now (gone, disabled, donation, stock,
 * minimum and maximum).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function cart_quotes_test_product(array $over = array())
{
	return array_merge(array(
		'enabled' => '1', 'selection_type' => 'quantity', 'inventory' => '0', 'inventory_quantity' => '0',
		'backorder' => '0', 'minimum_quantity' => '0', 'maximum_quantity' => '0',
	), $over);
}

function test_cart_quote_token_shape_is_a_new_short_link_token()
{
	pg_assert_true(pg_cart_quote_token_shape(pg_short_link_new_token()), 'a new token');
	pg_assert_true(!pg_cart_quote_token_shape(substr(pg_short_link_new_token(), 0, 42)), 'one character short');
	pg_assert_true(!pg_cart_quote_token_shape(str_repeat('a', 42) . '='), 'a padding character');
	pg_assert_true(!pg_cart_quote_token_shape(array(str_repeat('a', 43))), 'a list');
	pg_assert_true(!pg_cart_quote_token_shape(''), 'nothing');
}

function test_cart_quote_token_parts_keep_a_hash_and_a_short_hint()
{
	$token = str_repeat('Ab-_', 10) . 'xyz';
	$parts = pg_cart_quote_token_parts($token);

	pg_assert_same(hash('sha256', $token), $parts['hash']);
	pg_assert_same(64, strlen($parts['hash']));
	pg_assert_same('Ab-_Ab', $parts['hint']);
	pg_assert_true(strlen($parts['hint']) <= 8, 'fits token_hint VARCHAR(8)');
}

function test_cart_quote_state_label_has_its_own_status_words()
{
	// "Ordered" is a quantity column heading elsewhere; a quote's status says
	// an order was placed from it.
	pg_assert_same('Open', pg_cart_quote_state_label('open'));
	pg_assert_same('Order placed', pg_cart_quote_state_label('ordered'));
	pg_assert_same('Expired', pg_cart_quote_state_label('expired'));
	pg_assert_same('Cancelled', pg_cart_quote_state_label('cancelled'));
	pg_assert_same('odd', pg_cart_quote_state_label('odd'), 'an unknown state is shown as it is');
}

function test_cart_quote_state_expires_an_open_quote_only()
{
	$now = 1760000000;

	pg_assert_same('open', pg_cart_quote_state(array('status' => 'open', 'valid_until' => 0), $now), 'no end');
	pg_assert_same('open', pg_cart_quote_state(array('status' => 'open', 'valid_until' => $now), $now), 'the last second');
	pg_assert_same('expired', pg_cart_quote_state(array('status' => 'open', 'valid_until' => $now - 1), $now), 'past its end');
	pg_assert_same('ordered', pg_cart_quote_state(array('status' => 'ordered', 'valid_until' => $now - 1), $now), 'ordered stays ordered');
	pg_assert_same('cancelled', pg_cart_quote_state(array('status' => 'cancelled', 'valid_until' => 0), $now), 'cancelled');
	pg_assert_same('expired', pg_cart_quote_state(array('status' => 'expired', 'valid_until' => 0), $now), 'stored expired');
	pg_assert_same('cancelled', pg_cart_quote_state(array('status' => 'odd', 'valid_until' => 0), $now), 'an unknown status opens nothing');
}

function test_cart_quote_lines_clean_adds_up_a_repeated_product()
{
	$result = pg_cart_quote_lines_clean(array(
		array('product_id' => '7', 'quantity' => '2'),
		array('product_id' => 9, 'quantity' => 1),
		array('product_id' => 7, 'quantity' => 3),
	));

	pg_assert_same('', $result['problem']);
	pg_assert_same(array(array('product_id' => 7, 'quantity' => 5), array('product_id' => 9, 'quantity' => 1)), $result['lines']);
}

function test_cart_quote_lines_clean_refuses_what_is_no_line()
{
	pg_assert_same('empty', pg_cart_quote_lines_clean(array())['problem'], 'no lines');
	pg_assert_same('empty', pg_cart_quote_lines_clean('7')['problem'], 'not a list');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 7, 'quantity' => 0)))['problem'], 'zero');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 7, 'quantity' => '-2')))['problem'], 'negative');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 7, 'quantity' => '1.5')))['problem'], 'a fraction');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 0, 'quantity' => 1)))['problem'], 'no product');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => array(7), 'quantity' => 1)))['problem'], 'a product list');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array('7'))['problem'], 'a row that is not a row');
}

function test_cart_quote_lines_clean_caps_lines_and_quantities()
{
	$many = array();

	for ($i = 1; $i <= PG_CART_QUOTE_MAX_LINES + 1; $i++) {
		$many[] = array('product_id' => $i, 'quantity' => 1);
	}

	pg_assert_same('many', pg_cart_quote_lines_clean($many)['problem'], 'one line too many');
	pg_assert_same('', pg_cart_quote_lines_clean(array_slice($many, 0, PG_CART_QUOTE_MAX_LINES))['problem'], 'the most lines');

	$top = pg_cart_quote_lines_clean(array(array('product_id' => 3, 'quantity' => PG_CART_QUOTE_MAX_QUANTITY)));

	pg_assert_same(PG_CART_QUOTE_MAX_QUANTITY, $top['lines'][0]['quantity'], 'the largest quantity is kept');

	// A quantity past the top is refused, never cut down to it without a word.
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 3, 'quantity' => PG_CART_QUOTE_MAX_QUANTITY + 1)))['problem'], 'one line past the top');
	pg_assert_same('quantity', pg_cart_quote_lines_clean(array(array('product_id' => 3, 'quantity' => PG_CART_QUOTE_MAX_QUANTITY), array('product_id' => 3, 'quantity' => 5)))['problem'], 'a sum past the top');
}

function test_cart_quote_quantity_valid_takes_whole_numbers_up_to_the_top()
{
	pg_assert_same(true, pg_cart_quote_quantity_valid('1'), 'one');
	pg_assert_same(true, pg_cart_quote_quantity_valid(PG_CART_QUOTE_MAX_QUANTITY), 'the top');
	pg_assert_same(false, pg_cart_quote_quantity_valid(''), 'empty');
	pg_assert_same(false, pg_cart_quote_quantity_valid('0'), 'zero');
	pg_assert_same(false, pg_cart_quote_quantity_valid('2.5'), 'a fraction');
	pg_assert_same(false, pg_cart_quote_quantity_valid('-3'), 'negative');
	pg_assert_same(false, pg_cart_quote_quantity_valid((string) (PG_CART_QUOTE_MAX_QUANTITY + 1)), 'past the top');
	pg_assert_same(false, pg_cart_quote_quantity_valid(null), 'nothing');
}

// The list shows the first products and how many more, so one long quote
// does not push the state and date columns off the screen.
function test_cart_quote_lines_summary_names_the_first_products()
{
	$lines = array();

	for ($i = 1; $i <= 10; $i++) {
		$lines[] = array('name' => 'P' . $i, 'quantity' => $i);
	}

	pg_assert_same('', pg_cart_quote_lines_summary(array()), 'no lines');
	pg_assert_same('P1 × 1, P2 × 2', pg_cart_quote_lines_summary(array_slice($lines, 0, 2)), 'two lines');
	pg_assert_same('P1 × 1, P2 × 2, P3 × 3', pg_cart_quote_lines_summary(array_slice($lines, 0, 3)), 'three lines, all named');
	pg_assert_same('P1 × 1, P2 × 2, P3 × 3 and 7 more', pg_cart_quote_lines_summary($lines), 'ten lines');
}

function test_cart_quote_plan_leaves_out_what_cannot_be_ordered()
{
	$plan = pg_cart_quote_plan(
		array(
			array('product_id' => 1, 'quantity' => 2),
			array('product_id' => 2, 'quantity' => 1),
			array('product_id' => 3, 'quantity' => 1),
			array('product_id' => 4, 'quantity' => 1),
			array('product_id' => 5, 'quantity' => 1),
		),
		array(
			1 => cart_quotes_test_product(),
			2 => cart_quotes_test_product(array('enabled' => '0')),
			3 => cart_quotes_test_product(array('selection_type' => 'donation')),
			4 => cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '0')),
		)
	);

	pg_assert_same(array(array('product_id' => 1, 'quantity' => 2)), $plan['add']);
	pg_assert_same(array(
		array('product_id' => 2, 'reason' => 'unavailable'),
		array('product_id' => 3, 'reason' => 'unavailable'),
		array('product_id' => 4, 'reason' => 'stock'),
		array('product_id' => 5, 'reason' => 'missing'),
	), $plan['skipped']);
}

function test_cart_quote_plan_brings_quantities_within_the_rules()
{
	$plan = pg_cart_quote_plan(
		array(
			array('product_id' => 1, 'quantity' => 1),
			array('product_id' => 2, 'quantity' => 9),
			array('product_id' => 3, 'quantity' => 9),
			array('product_id' => 4, 'quantity' => 9),
			array('product_id' => 5, 'quantity' => 1),
		),
		array(
			1 => cart_quotes_test_product(array('minimum_quantity' => '3')),
			2 => cart_quotes_test_product(array('maximum_quantity' => '4')),
			3 => cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '5')),
			4 => cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '1')),
			5 => cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '2', 'minimum_quantity' => '3')),
		)
	);

	pg_assert_same(array(
		array('product_id' => 1, 'quantity' => 3),
		array('product_id' => 2, 'quantity' => 4),
		array('product_id' => 3, 'quantity' => 5),
		array('product_id' => 4, 'quantity' => 9),
	), $plan['add'], 'minimum, maximum, stock, backorder');
	pg_assert_same(array(array('product_id' => 5, 'reason' => 'stock')), $plan['skipped'], 'less stock than the minimum');
}

// add_order_item() takes a limited pre-order whole and the cart cuts it to
// what may still be pre-ordered: the link says so before.
function test_cart_quote_plan_brings_a_preorder_within_what_is_left_of_it()
{
	$preorder = array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '1', 'short_description' => 'Harvest');
	$lines = array(
		array('product_id' => 1, 'quantity' => 5),
		array('product_id' => 2, 'quantity' => 5),
		array('product_id' => 3, 'quantity' => 1),
		array('product_id' => 4, 'quantity' => 3),
	);
	$products = array(
		1 => cart_quotes_test_product($preorder + array('preorder_most' => 3)),
		2 => cart_quotes_test_product($preorder),
		3 => cart_quotes_test_product($preorder + array('preorder_most' => 0)),
		4 => cart_quotes_test_product(array('minimum_quantity' => '3') + $preorder + array('preorder_most' => 2)),
	);
	$plan = pg_cart_quote_plan($lines, $products);

	pg_assert_same(array(array('product_id' => 1, 'quantity' => 3), array('product_id' => 2, 'quantity' => 5)), $plan['add'], 'as many as are left');
	pg_assert_same(array(1 => 5), $plan['cut'], 'and what was asked for');
	pg_assert_same(array(array('product_id' => 3, 'reason' => 'stock'), array('product_id' => 4, 'reason' => 'stock')), $plan['skipped'], 'a full one, and fewer than the minimum');
	pg_assert_same('Harvest: only 3 of 5 pieces can be ordered now.', pg_cart_quote_unorderable_text(array($lines[0]), $products), 'the list says it');
}

function test_cart_quote_until_is_the_end_of_the_day_named()
{
	pg_assert_same(0, pg_cart_quote_until(''), 'no end');
	pg_assert_same(mktime(23, 59, 59, 11, 30, 2026), pg_cart_quote_until('2026-11-30'), 'the whole day');
	pg_assert_same(null, pg_cart_quote_until('2026-02-30'), 'no such day');
	pg_assert_same(null, pg_cart_quote_until('30/11/2026'), 'not Y-m-d');
	pg_assert_same(null, pg_cart_quote_until('0000-00-00'), 'the empty date');
}

// The clean lines of two products and the catalogue rows of both, as
// pg_cart_quote_create_check() hands them over.
function cart_quotes_test_create_refusal(array $changes = array())
{
	$given = array_merge(array(
		'contact_id'    => 0,
		'contact_found' => false,
		'lines'         => array(array('product_id' => 7, 'quantity' => 2), array('product_id' => 8, 'quantity' => 1)),
		'products'      => array(7 => array('enabled' => '1', 'selection_type' => 'quantity'), 8 => array('enabled' => '1', 'selection_type' => 'checkbox')),
		'valid_until'   => 0,
		'now'           => 1760000000,
	), $changes);

	return pg_cart_quote_create_refusal($given['contact_id'], $given['contact_found'], pg_cart_quote_lines_clean($given['lines']),
		$given['products'], $given['valid_until'], $given['now']);
}

// The checks the new cart quote screen and POST /cart-quotes share: the
// contact named is there, the last day is not over, the lines are lines, and
// every product is one the screen's product box offers.
function test_cart_quote_create_refusal_names_the_field()
{
	$now = 1760000000;

	pg_assert_same(null, cart_quotes_test_create_refusal(), 'nobody named, no end, two products');
	pg_assert_same(null, cart_quotes_test_create_refusal(array('contact_id' => 5, 'contact_found' => true, 'valid_until' => $now)), 'a contact that is there, the link\'s last second');

	$refused = function (array $changes) {
		$refusal = cart_quotes_test_create_refusal($changes);

		return is_array($refusal) ? array($refusal['code'], $refusal['field']) : null;
	};

	pg_assert_same(array('contact_missing', 'contact_id'), $refused(array('contact_id' => 5)), 'a contact that is gone');
	pg_assert_same(array('valid_until_past', 'valid_until'), $refused(array('valid_until' => $now - 1)), 'a last day already over');
	pg_assert_same(array('lines_invalid', 'lines'), $refused(array('lines' => array())), 'no line');
	pg_assert_same(array('lines_invalid', 'lines'), $refused(array('lines' => array(array('product_id' => 7, 'quantity' => 0)))), 'no quantity');
	pg_assert_same(array('lines_invalid', 'lines'), $refused(array('lines' => array(array('product_id' => 7, 'quantity' => 1.5)))), 'not a whole number');

	// The text says what is wrong: no product, or a quantity.
	pg_assert_same('Add at least one product.', cart_quotes_test_create_refusal(array('lines' => array()))['error'], 'no line, its text');
	pg_assert_same('Each product needs a whole quantity from 1 to 100000.', cart_quotes_test_create_refusal(array('lines' => array(array('product_id' => 7, 'quantity' => 0))))['error'], 'a quantity, its text');

	$many = array();

	for ($id = 1; $id <= PG_CART_QUOTE_MAX_LINES + 1; $id++) {
		$many[] = array('product_id' => $id, 'quantity' => 1);
	}

	pg_assert_same(array('lines_too_many', 'lines'), $refused(array('lines' => $many)), 'more products than a quote holds');
	pg_assert_same(array('contact_missing', 'contact_id'), $refused(array('contact_id' => 5, 'valid_until' => $now - 1, 'lines' => array())), 'the contact first');
}

// A product the screen's box would not offer is refused before anything is
// kept: one not in the catalogue (gone or in the Recycle Bin), switched off,
// or a donation, whose amount is the visitor's to give.
function test_cart_quote_create_refusal_holds_the_products_to_the_catalogue()
{
	$unavailable = function (array $products) {
		$refusal = cart_quotes_test_create_refusal(array('products' => $products));

		return is_array($refusal) ? array($refusal['code'], $refusal['field']) : null;
	};

	$on = array('enabled' => '1', 'selection_type' => 'quantity');

	pg_assert_same(array('product_unavailable', 'lines'), $unavailable(array(7 => $on)), 'not in the catalogue');
	pg_assert_same(array('product_unavailable', 'lines'), $unavailable(array(7 => $on, 8 => array('enabled' => '0', 'selection_type' => 'quantity'))), 'switched off');
	pg_assert_same(array('product_unavailable', 'lines'), $unavailable(array(7 => $on, 8 => array('enabled' => '1', 'selection_type' => 'donation'))), 'a donation');
	pg_assert_contains('8', cart_quotes_test_create_refusal(array('products' => array(7 => $on)))['error'], 'the product is named');
}

// Cancel and a new link need a quote that is there and open now: one past
// its last day is no longer open, though nothing wrote expired.
function test_cart_quote_open_refusal()
{
	$now = 1760000000;
	$code = function ($quote, $action = 'cancel') use ($now) {
		$refusal = pg_cart_quote_open_refusal($quote, $now, $action);

		return is_array($refusal) ? $refusal['code'] : null;
	};

	pg_assert_same(null, $code(array('status' => 'open', 'valid_until' => 0)), 'open, no end');
	pg_assert_same(null, $code(array('status' => 'open', 'valid_until' => $now)), 'open, its last second');
	pg_assert_same('not_found', $code(null), 'not there');
	pg_assert_same('not_open', $code(array('status' => 'open', 'valid_until' => $now - 1)), 'past its last day');
	pg_assert_same('not_open', $code(array('status' => 'ordered', 'valid_until' => 0)), 'ordered');
	pg_assert_same('not_open', $code(array('status' => 'cancelled', 'valid_until' => 0)), 'cancelled');
	pg_assert_same('not_open', $code(array('status' => 'expired', 'valid_until' => 0), 'link'), 'stored expired');

	pg_assert_same(lang('Only an open cart quote can be cancelled.'), pg_cart_quote_open_refusal(array('status' => 'ordered', 'valid_until' => 0), $now, 'cancel')['error'], 'the list\'s sentence for cancel');
	pg_assert_same(lang('Only an open cart quote can be given a new link.'), pg_cart_quote_open_refusal(array('status' => 'ordered', 'valid_until' => 0), $now, 'link')['error'], 'and for a new link');
}

// What a cart_quote.* event carries: the quote as it stands now, its lines
// as ids and quantities, never the link.
function test_cart_quote_event_payload()
{
	$quote = array(
		'id' => '12', 'token_hash' => str_repeat('a', 64), 'token_hint' => 'Ab3dE9', 'contact_id' => '41', 'valid_until' => '1759999999',
		'status' => 'open', 'order_id' => '9001', 'created_by' => '3', 'created_at' => '1750000000', 'updated_at' => '1750000000',
	);
	$lines = array(array('product_id' => '7', 'quantity' => '2'), array('product_id' => '8', 'quantity' => '1'));
	$payload = pg_cart_quote_event_payload($quote, $lines, 1760000000);

	pg_assert_same(array(
		'id'          => 12,
		'status'      => 'open',
		'state'       => 'expired',
		'contact_id'  => 41,
		'order_id'    => 9001,
		'order_number' => null,
		'valid_until' => gmdate('Y-m-d\TH:i:s\Z', 1759999999),
		'items'       => array(array('product_id' => 7, 'quantity' => 2), array('product_id' => 8, 'quantity' => 1)),
	), $payload, 'the quote, its state now and its lines');

	$open = pg_cart_quote_event_payload(array_merge($quote, array('valid_until' => '0', 'contact_id' => '0', 'order_id' => '0')), array(), 1760000000);

	pg_assert_same(null, $open['valid_until'], 'no end');
	pg_assert_same('1729', pg_cart_quote_event_payload($quote + array('order_number' => '1729'), $lines, 1760000000)['order_number'], 'the order the cart became');
	pg_assert_same('open', $open['state']);
	pg_assert_same(0, $open['contact_id'], 'made for nobody named');
	pg_assert_same(array(), $open['items']);
	pg_assert_false(strpos(json_encode($payload), 'Ab3dE9') !== false || strpos(json_encode($payload), str_repeat('a', 64)) !== false, 'neither the token\'s hint nor its hash');
}

// A gift card line issues at most pg_order_gift_card_count() cards and
// add_order_item() refuses a line over that: the link brings the quantity
// down to it, as it does a maximum, instead of losing the line in the cart.
function test_cart_quote_plan_brings_a_gift_card_within_its_unit_limit()
{
	$plan = pg_cart_quote_plan(
		array(
			array('product_id' => 1, 'quantity' => 250),
			array('product_id' => 2, 'quantity' => 250),
			array('product_id' => 3, 'quantity' => 250),
		),
		array(
			1 => cart_quotes_test_product(array('gift_card' => '1')),
			2 => cart_quotes_test_product(array('gift_card' => '0')),
			3 => cart_quotes_test_product(array('gift_card' => '1', 'maximum_quantity' => '40')),
		)
	);

	pg_assert_same(array(
		array('product_id' => 1, 'quantity' => 100),
		array('product_id' => 2, 'quantity' => 250),
		array('product_id' => 3, 'quantity' => 40),
	), $plan['add'], 'a gift card cut to the cards one line issues');
	pg_assert_true(pg_gift_card_line_quantity_allowed($plan['add'][0]['quantity']), 'the cart takes the line');
}

// The list names the company beside the person, as View Order's address does,
// so two people of one name are told apart; one of them alone stands alone.
function test_cart_quote_contact_text_names_the_company_beside_the_person()
{
	if (!pg_assert_true(function_exists('pg_cart_quote_contact_text'), 'pg_cart_quote_contact_text() exists')) {
		return;
	}

	$text = function ($first, $last, $company) {
		return pg_cart_quote_contact_text(array('first_name' => $first, 'last_name' => $last, 'company' => $company));
	};

	pg_assert_same('Mehmet Kaya · Örnek Ofis', $text('Mehmet', 'Kaya', ' Örnek Ofis '), 'both');
	pg_assert_same('Mehmet · Örnek Ofis', $text('Mehmet', null, 'Örnek Ofis'), 'a first name alone');
	pg_assert_same('Mehmet Kaya', $text('Mehmet', 'Kaya', ''), 'no company');
	pg_assert_same('Örnek Ofis', $text('', null, 'Örnek Ofis'), 'a company is not named twice');
	pg_assert_same('', $text(null, null, null), 'neither');
	pg_assert_same('Örnek Ofis', pg_cart_quote_contact_text(array('first_name' => '', 'last_name' => '', 'company' => 'Örnek Ofis', 'email_address' => 'a@example.com')), 'never the address');
	pg_assert_same('', pg_cart_quote_contact_text(array('email_address' => 'a@example.com')), 'an address alone is not shown');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_quotes.php');
	pg_assert_contains("['contact_name'] = pg_cart_quote_contact_text(", $source, 'the list reads it');
}

// The list's Items column counts the quote's products, as the new cart quote
// screen's Summary, the Workspace tag and the customer card do: one product
// of 100 units read "100 product(s)".
function test_cart_quote_list_counts_products_not_units()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_cart_quotes.php');

	pg_assert_contains("\$products = count(\$row['lines']);", $source, 'the products are the lines');
	pg_assert_contains("'{var:1} product(s)', 'vars' => array(\$products)", $source, 'the cell names them');
	pg_assert_false(strpos($source, "\$quantity += \$line['quantity'];") !== false, 'units are not added up as products');
}

// A list table cell holds one line per row and ends a long text in an
// ellipsis; a block inside it escaped that and was cut off mid-word under the
// next column. The names run inline after a line break, so the cell's own
// ellipsis ends them and the phone card shows them whole.
function test_cart_quote_list_ends_long_names_in_the_cells_ellipsis()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_cart_quotes.php');

	pg_assert_contains("'<br><span class=\"small fg-secondary\">' . h(\$names) . '</span>'", $source, 'inline names');
	pg_assert_false(strpos($source, '<div class="small fg-secondary text-wrap">') !== false, 'no block in the cell');
}

// A refused press on the link's page is said once. A quote cancelled, ordered
// or expired between opening and pressing, a link no longer valid and a quote
// of which nothing can be ordered already say why in the card; the warning
// above the title repeated the same sentence. Only a refusal the card does
// not show (a cart that took no line of an open quote) is a warning.
function test_cart_quote_error_shown_only_when_the_card_does_not_say_it()
{
	$lines = array(array('name' => 'Chair', 'quantity' => 2));

	pg_assert_false(pg_cart_quote_error_shown('', array('state' => 'open', 'lines' => $lines)), 'no error');
	pg_assert_true(pg_cart_quote_error_shown('A gift card line holds at most 100 cards.', array('state' => 'open', 'lines' => $lines)), 'open quote, cart took nothing');

	foreach (array('cancelled', 'ordered', 'expired', 'invalid') as $state) {
		pg_assert_false(pg_cart_quote_error_shown('This cart quote can no longer be used.', array('state' => $state, 'lines' => array())), $state . ' says it in the card');
	}

	pg_assert_false(pg_cart_quote_error_shown('None of the products of this cart quote can be ordered now.', array('state' => 'open', 'lines' => array())), 'nothing to order says it in the card');
}

// The link's page warns only where pg_cart_quote_error_shown() lets it.
function test_cart_quote_page_asks_before_warning()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_quote.php');

	pg_assert_contains('if (pg_cart_quote_error_shown($error, $view)) {', $source, 'the page asks');
}

// The new cart quote form names its two columns where they are seen: a
// quantity box had only its aria-label, and on a phone ten bare "1" boxes
// stood each on its own line under a product box. The captions head the
// rows, and each product keeps its quantity beside it at every width.
function test_cart_quote_form_names_product_and_quantity_columns()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_cart_quote.php');

	pg_assert_contains('<div class="col-8 md:col-6 form-label mb-0">\' . h(lang(\'Product\')) . \'</div>', $source, 'product caption');
	pg_assert_contains('<div class="col-4 md:col-3 form-label mb-0">\' . h(lang(\'Quantity\')) . \'</div>', $source, 'quantity caption');
	pg_assert_contains('<div class="col-8 md:col-6">', $source, 'product box beside its quantity');
	pg_assert_contains('<div class="col-4 md:col-3">', $source, 'quantity box beside its product');
	pg_assert_false(strpos($source, '<div class="col-12 md:col-3">') !== false, 'no quantity on a line of its own');
}

function test_cart_quote_contact_scope_keeps_a_user_role_to_their_contact_groups()
{
	pg_assert_same('', pg_cart_quote_contact_scope_sql(0, 7, 'c.id'), 'an administrator sees every contact');
	pg_assert_same('', pg_cart_quote_contact_scope_sql(2, 7, 'c.id'), 'a manager sees every contact');

	$scope = pg_cart_quote_contact_scope_sql(3, 7, 'c.id');

	pg_assert_same(' AND (' . pg_contact_owner_sql(7, 'c.id') . ')', $scope, 'the user role only their contact groups');
	pg_assert_true(strpos($scope, "user_id = '7'") !== false, 'the groups given to that person');
}

// The link pressed again in a cart it filled: only the products with no line
// there are added, so one that was sold out the first time comes in and the
// rest are not doubled.
function test_cart_quote_pressed_again_adds_only_what_the_cart_lacks()
{
	$add = array(array('product_id' => 70, 'quantity' => 2), array('product_id' => 71, 'quantity' => 1));

	pg_assert_same($add, pg_cart_quote_plan_missing($add, array()), 'an empty cart takes all');
	pg_assert_same(array($add[0]), pg_cart_quote_plan_missing($add, array('71', '12')), 'the product back in stock');
	pg_assert_same(array(), pg_cart_quote_plan_missing($add, array(71, 70)), 'nothing twice');
	pg_assert_same(array(), pg_cart_quote_plan_missing(array(), array(71)), 'nothing to order');

	foreach (array('cart_quotes.php' => 'pg_cart_quote_apply', 'customer_rhythm_link.php' => 'pg_customer_rhythm_link_apply') as $file => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		$start = strpos($source, 'function ' . $function . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		pg_assert_true(strpos($body, 'pg_cart_quote_plan_missing(') !== false, $function . ' asks what the cart lacks');
	}
}

// The list called a quote of a sold piece "Open" and nothing else, while its
// link told the customer that nothing on it can be ordered.
function test_cart_quote_list_says_what_an_open_quote_can_no_longer_sell()
{
	$lines = array(array('product_id' => 97, 'quantity' => 1), array('product_id' => 98, 'quantity' => 1));
	$one = cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '1'));
	$sold = cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '0'));

	pg_assert_same('', pg_cart_quote_unorderable_text($lines, array(97 => $one, 98 => $one)), 'both can be ordered');
	pg_assert_same('1 of 2 products cannot be ordered now.', pg_cart_quote_unorderable_text($lines, array(97 => $sold, 98 => $one)), 'one sold');
	pg_assert_same('None of the products of this cart quote can be ordered now.', pg_cart_quote_unorderable_text($lines, array(97 => $sold)), 'one sold, one deleted');
	pg_assert_same('', pg_cart_quote_unorderable_text(array(), array()), 'a quote with no line');

	pg_assert_contains("'product_id' => (int) \$line['product_id']", pg_test_function_source('pg_cart_quote_panel_rows'), 'the rows name their products');
	pg_assert_contains('pg_cart_quote_unorderable_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_cart_quotes.php'), 'the list says it');
}

function test_cart_quote_filled_cart_is_known_to_the_visit_too()
{
	$quote = array('id' => '7', 'order_id' => '31');

	pg_assert_true(pg_cart_quote_filled_cart($quote, 31, array()), 'the cart the quote remembers');
	pg_assert_true(!pg_cart_quote_filled_cart($quote, 30, array()), 'a cart it never filled');
	pg_assert_true(pg_cart_quote_filled_cart($quote, 30, array(7)), 'the first cart, after the link filled another browser\'s');
	pg_assert_true(!pg_cart_quote_filled_cart(array('id' => '7', 'order_id' => '0'), 0, array()), 'no cart yet');
}

function test_cart_quote_visit_keeps_the_quotes_of_each_cart()
{
	$before = $_SESSION ?? null;
	$_SESSION = array();

	pg_assert_same(array(), pg_cart_quote_visit_ids(30));

	pg_cart_quote_visit_keep(30, 7);
	pg_cart_quote_visit_keep(30, 7);
	pg_cart_quote_visit_keep(30, 9);
	pg_cart_quote_visit_keep(0, 5);

	pg_assert_same(array(7, 9), pg_cart_quote_visit_ids(30));
	pg_assert_same(array(), pg_cart_quote_visit_ids(31));
	pg_assert_same(array(), pg_cart_quote_visit_ids(0));

	if ($before === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $before;
	}
}

function test_cart_quote_visit_settles_an_order_a_payment_message_completed()
{
	$init = file_get_contents(PG_FUNCTIONS_DIR . '/init.php');
	$leaves = strpos($init, "if (!\$order or \$order['status'] != 'incomplete')");

	pg_assert_true($leaves !== false, 'init.php takes an ordered cart out of the visit');
	pg_assert_true(strpos(substr($init, $leaves, 200), 'pg_cart_quote_visit_ordered(') !== false, 'after the visit\'s quotes are marked');
}

function test_cart_quote_is_ordered_only_with_one_of_its_products()
{
	$lines = array(array('product_id' => '43', 'quantity' => '1'), array('product_id' => '45', 'quantity' => '2'));

	pg_assert_true(pg_cart_quote_bought($lines, array('45', '70')), 'one of them among others');
	pg_assert_true(!pg_cart_quote_bought($lines, array('70')), 'only something else');
	pg_assert_true(!pg_cart_quote_bought($lines, array()), 'an order with no line');
	pg_assert_contains('pg_cart_quote_bought(', pg_test_function_source('pg_cart_quote_order_completed'), 'the completion asks');
}

function test_cart_quote_says_a_quantity_it_cuts()
{
	$lines = array(array('product_id' => 42, 'quantity' => 5), array('product_id' => 45, 'quantity' => 1));
	$few = cart_quotes_test_product(array('inventory' => '1', 'inventory_quantity' => '3', 'name' => 'CGB', 'short_description' => 'Basket'));
	$any = cart_quotes_test_product(array('name' => '543', 'short_description' => 'Case'));
	$plan = pg_cart_quote_plan($lines, array(42 => $few, 45 => $any));

	pg_assert_same(array(42 => 5), $plan['cut'], 'the line and what was asked');
	pg_assert_same(array(), pg_cart_quote_plan($lines, array(42 => $any, 45 => $any))['cut'], 'none cut');
	pg_assert_same('Basket: only 3 of 5 pieces can be ordered now.', pg_cart_quote_unorderable_text($lines, array(42 => $few, 45 => $any)), 'the list');
	pg_assert_same('1 of 2 products cannot be ordered now. Basket: only 3 of 5 pieces can be ordered now.', pg_cart_quote_unorderable_text($lines, array(42 => $few)), 'beside one left out');
	pg_assert_same('Only 3 of 5 pieces can be ordered now.', pg_cart_quote_cut_text(3, 5), 'the link page, beside the name');
	pg_assert_contains('pg_cart_quote_cut_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_quote.php'), 'the page says it');
}

function test_cart_quote_says_when_its_order_no_longer_stands()
{
	pg_assert_same('This cart quote has already been ordered.', pg_cart_quote_ordered_text(array('order_cancelled' => false)));
	pg_assert_contains('was cancelled', pg_cart_quote_ordered_text(array('order_cancelled' => true)), 'the link page');
	pg_assert_same('', pg_cart_quote_order_gone_text('complete'));
	pg_assert_same('', pg_cart_quote_order_gone_text('exported'));
	pg_assert_same('The order was cancelled.', pg_cart_quote_order_gone_text('cancelled'));
	pg_assert_same('The order was deleted.', pg_cart_quote_order_gone_text(null));

	pg_assert_contains('pg_cart_quote_ordered_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_quote.php'), 'the page asks');
	pg_assert_contains('pg_cart_quote_order_gone_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_cart_quotes.php'), 'the list asks');
}

function test_cart_quote_link_is_shown_with_a_copy_button()
{
	$url = 'https://shop.example/cart_quote.php?t=' . str_repeat('a', 43);
	$html = pg_cart_quote_link_html($url);

	pg_assert_contains('data-pg-copy-source="cart_quote_link" data-pg-copy-field', $html, 'the button copies the box');
	pg_assert_same(1, substr_count($html, $url), 'the address stands in the box marked as a secret alone');

	foreach (array('add_cart_quote.php', 'view_cart_quotes.php') as $file) {
		pg_assert_contains('pg_cart_quote_link_html(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
