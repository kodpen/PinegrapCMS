<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/return_exchange.php: a buyer asks for another size
 * or colour on a return. What is offered and what is refused, the choice on
 * the return form, and a form without variants drawn as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
require_once(__DIR__ . '/helpers/php_run.php');

function return_exchange_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/return_exchange_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($out), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

// A shirt with two sizes to offer, or a mug with none.
function return_exchange_test_line($exchanges = true)
{
	$line = array('id' => 7, 'name' => 'Shirt "A"', 'quantity' => 2, 'returnable' => 2);

	return $exchanges ? $line + array('exchanges' => array(
		array('product_id' => 31, 'label' => 'Size: M', 'difference' => 0, 'difference_text' => ''),
		array('product_id' => 32, 'label' => 'Size: <L>', 'difference' => 500, 'difference_text' => '+ $5.00'),
	)) : $line;
}

function return_exchange_test_form(array $line, array $sent = array())
{
	return pg_return_form_html(array(array('ship_to_id' => 3, 'label' => '', 'deadline' => '', 'shipping' => '', 'lines' => array($line))),
		array('action' => '/order_return.php', 'send_to' => '/order', 'token' => '', 'order_id' => 1, 'sent' => $sent));
}

function test_return_exchange_offers_what_can_be_bought_now()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = return_exchange_test_run();

	pg_assert_same(array(2, 3, 7, 9), array_column($out['offers'][0], 'product_id'), 'not itself, not sold out, off sale, in the bin or fully pre-ordered');
	pg_assert_same(array('Medium (M)', 'Large', 'Four', 'Medium (M-B)'), array_column($out['offers'][0], 'label'), 'two of one name carry their codes');
	pg_assert_same(array('', '+ $5.00', '− $5.00', ''), array_column($out['offers'][0], 'difference_text'), 'the difference only where there is one');
	pg_assert_same(array(31), array_column($out['offers'][1], 'product_id'));
	pg_assert_same(array(true, true, true, true), $out['untouched'], 'no variants, alone, nothing left, a gift card: the line as it was');
	pg_assert_same(200, $out['with_offer'], 'the offers everybody gets');
	pg_assert_same(array(''), $out['not_priceable'], 'a currency that cannot be worked out says nothing');
	pg_assert_same(true, $out['marketplace'], 'a marketplace runs its own exchanges');
	pg_assert_same(true, $out['counter_sale'], 'no exchange order is made for a counter sale');
	pg_assert_same(array('web' => true, 'marketplace' => false, 'marketplace, no map' => false, 'counter sale' => false, 'no order' => false), $out['open'], 'one rule for who may be asked');
	pg_assert_same($out['queries_many'], $out['queries'] - 1, 'as many queries for thirty lines; whether the order can be exchanged is asked once');
	pg_assert_same(array(true, 1), $out['plain'], 'a line without variants costs one query');
}

function test_return_exchange_a_wish_is_checked_again()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = return_exchange_test_run();

	pg_assert_same(array(true, array(11 => 3), array(11 => 2, 12 => 1), 0), array($out['taken']['ok'], $out['taken']['exchange'], $out['taken']['lines'], $out['taken']['writes']), 'a line that is not the order\'s own is passed over');
	pg_assert_same(array(true, array(), 0), array($out['money_back']['ok'], $out['money_back']['exchange'], $out['money_back']['queries']), 'money back reads nothing');
	pg_assert_same(array(11 => 7), $out['back_order']['exchange'], 'on back order can be bought');

	$cannot = 'Line 11: the size or colour you chose cannot be bought now. Choose another one or "Money back".';
	$expected = array(
		'not named'          => 'Line 11: choose which size or colour you want instead.',
		'nothing comes back' => 'Line 12: enter how many you return, or choose "Money back".',
		'no variants'        => str_replace('11', '13', $cannot),
		'alone in its set'   => str_replace('11', '14', $cannot),
		'more than are left' => 'Line 11: only 3 of the size or colour you chose are left. Choose another one or "Money back".',
		'two lines, one left' => 'Line 12: only 1 of the size or colour you chose are left. Choose another one or "Money back".',
		'marketplace order'  => 'The lines of this order cannot be exchanged here: choose "Money back".',
		'counter sale'       => 'The lines of this order cannot be exchanged here: choose "Money back".',
		'counter sale, not named' => 'The lines of this order cannot be exchanged here: choose "Money back".',
	);

	foreach ($out['refused'] as $name => $answer) {
		pg_assert_same(array(false, array(), array(), 0), array($answer['ok'], $answer['exchange'], $answer['lines'], $answer['writes']), $name);
		pg_assert_same($expected[$name] ?? $cannot, $answer['error'], $name);
	}
}

// The form of a counter sale's return has no question, money back is taken
// as ever, and a wish that was stored is still told.
function test_return_exchange_a_counter_sale_is_not_asked()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = return_exchange_test_run();

	pg_assert_same(array(true, array(), array(11 => 1)), array($out['counter_money_back']['ok'], $out['counter_money_back']['exchange'], $out['counter_money_back']['lines']));
	pg_assert_same(array(2, 'Medium', array('Wants instead: Medium')), $out['kept_wish']);

	// The Exchange card asks the rule and has no condition of its own.
	$read = pg_test_function_source('pg_return_exchange_order_read');
	pg_assert_contains('!pg_return_exchange_open($order_id)', $read);
	pg_assert_same(false, strpos($read, "\$plan['counter']"));
	pg_assert_same(false, strpos($read, "'marketplace'"));
}

// A firm that pays one price for every size owes nothing for another size;
// the shop's own prices ask for the dearer one's difference.
function test_return_exchange_a_members_agreed_price_sets_the_difference()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$public = array(2 => 0, 3 => 500, 7 => -500, 9 => 0);
	$agreed = array(2 => 0, 3 => 0, 7 => -100, 9 => 0);

	pg_assert_same(
		array('off' => $public, 'member' => $agreed, 'guest' => $public, 'closed' => $public, 'named' => $agreed, 'supplier' => $public),
		return_exchange_test_run()['agreed']
	);
}

// A contact group with a price of its own pays the difference of its prices.
function test_return_exchange_a_contact_groups_offer_sets_the_difference()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array(
		'in the group' => 100, 'its offer is over' => 500, 'in none' => 500, 'guest' => 500,
		'asked as' => array(array(11, false)),
		'left' => array(false, array('order_id' => 900), array('at the screen')),
	), return_exchange_test_run()['group'], 'and whoever is at the screen keeps their own cart and prices');
}

// The price of a subscription is for goods that come again: a piece bought
// once is not exchanged for it, a shade of the subscription for another is.
function test_return_exchange_offers_no_subscription_for_a_piece_bought_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = return_exchange_test_run();

	pg_assert_same(array(51), $out['refills'][50], 'bought once: the other shade sold once');
	pg_assert_same(array(50, 51, 53), $out['refills'][52], 'of a subscription: every other one');
	pg_assert_same(array(false, 'Line 11: the size or colour you chose cannot be bought now. Choose another one or "Money back".'), array($out['refill_wish'][0]['ok'], $out['refill_wish'][0]['error']));
	pg_assert_same(array(11 => 53), $out['refill_wish'][1]['exchange']);
}

function test_return_exchange_before_the_update_there_is_no_choice()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = return_exchange_test_run();

	pg_assert_same(true, $out['before_update'][0]);
	pg_assert_same(false, $out['before_update'][1]['ok'], 'a wish that could not be kept is refused');
	pg_assert_same(true, $out['before_update'][2]['ok']);
	pg_assert_same(array(array(2 => 'Medium (M)', 9 => 'Medium (M-B)', 777 => 'a product that was deleted'), array()), $out['names']);
}

function test_return_exchange_reads_what_was_sent()
{
	pg_assert_same(array(7 => 31, 8 => 0, 9 => -1), pg_return_exchange_list(array(7 => '1', 8 => '0', 9 => '1'), array(7 => '31', 8 => '31', 9 => '')), 'a select left behind is not a wish');
	pg_assert_same(array(7 => -1, 8 => 0), pg_return_exchange_list(array(7 => '1', 8 => array('1'), 'x' => '1'), array(7 => array('31'), 'x' => '5')));
	pg_assert_same(array(7 => 31, 8 => 0), pg_return_exchange_list(null, array(7 => 31, 8 => 0)), 'a call names products alone');
	pg_assert_same(array(), pg_return_exchange_list('1', '2'));
	pg_assert_same(array(7 => 32), pg_return_exchange_posted(array(array('id' => 7)), array('exchange_7' => '1', 'exchange_to_7' => '32', 'exchange_8' => '1')));
	pg_assert_same(array(7 => 0), pg_return_exchange_posted(array(array('id' => 7)), array('qty_7' => '1')));
}

function test_return_exchange_another_wish_is_another_request()
{
	$row = array('id' => 4, 'reason' => 'changed_mind', 'customer_note' => '', 'requested_at' => 1000, 'items' => array(array('order_item_id' => 7, 'quantity' => 1, 'exchange_product_id' => 31)));
	$repeat = function ($exchange) use ($row) {
		return pg_return_repeat_of(array($row), 'changed_mind', '', array(7 => 1), 1010, array(), $exchange);
	};

	pg_assert_same(4, $repeat(array(7 => 31)), 'the same form sent twice');
	pg_assert_same(0, $repeat(array(7 => 32)), 'another size');
	pg_assert_same(0, $repeat(array()), 'money back');
	$row['items'][0]['exchange_product_id'] = 0;
	pg_assert_same(false, pg_return_exchange_differ($row['items'], array()), 'a call that says nothing of it');
}

function test_return_exchange_without_variants_the_form_is_as_before()
{
	pg_assert_same('', pg_return_exchange_form_html(return_exchange_test_line(false)));
	pg_assert_same('', pg_return_exchange_form_html(array('exchanges' => array()) + return_exchange_test_line(false), 31, true));

	$plain = return_exchange_test_form(return_exchange_test_line(false));
	pg_assert_same(false, strpos($plain, 'exchange'));

	// With the choice taken out again, the two forms are the same bytes.
	$choice = pg_return_exchange_form_html(return_exchange_test_line());
	$form = return_exchange_test_form(return_exchange_test_line());
	pg_assert_same(1, substr_count($form, $choice));
	pg_assert_same($plain, str_replace($choice, '', $form));

	// The hash of the form as it was drawn before the choice existed.
	pg_assert_same('7b0ed9b734787fbf4f42a78e6cbcef72', md5($plain));

	$rows = pg_sw_list_order_return_form_rows(array(array('ship_to_id' => 3, 'lines' => array(return_exchange_test_line(false)))));
	pg_assert_same('', $rows['order.return_delivery_lines'][3][0]['__return_item_pieces_html'], 'the designed page too');
}

function test_return_exchange_the_choice_on_the_form()
{
	$html = pg_return_exchange_form_html(return_exchange_test_line());

	pg_assert_contains('name="exchange[7]" value="0" checked>', $html, 'money back is chosen');
	pg_assert_true(strpos($html, '>Money back<') < strpos($html, '>Another size or colour<'), 'and stands first');
	pg_assert_same(1, substr_count($html, ' checked'));
	pg_assert_contains('<option value="31">Size: M</option><option value="32">Size: &lt;L&gt; (+ $5.00)</option>', $html);
	pg_assert_contains('What you want for: Shirt &quot;A&quot;', $html);

	$again = pg_return_exchange_form_html(return_exchange_test_line(), 32, true, false);
	pg_assert_contains('name="exchange_7" value="1" checked>', $again, 'a refused form keeps the wish');
	pg_assert_contains('<option value="32" selected>', $again);
	pg_assert_contains('<select class="form-control form-control-sm mt-2" name="exchange_to_7"', $again);
	pg_assert_same(false, strpos($again, '<style>'), 'the rule once a form');
	pg_assert_contains('value="1" checked>', pg_return_exchange_form_html(return_exchange_test_line(), -1), 'so does one that named no size');

	$sent = pg_return_form_sent(array('order_id' => 1, 'ship_to_id' => 3, 'qty' => array(7 => '1'), 'exchange' => array(7 => '1'), 'exchange_to' => array(7 => '32')), 1);
	pg_assert_same(array(7 => 32), $sent['exchange']);
	pg_assert_contains('<option value="32" selected>', return_exchange_test_form(return_exchange_test_line(), $sent));

	$two = pg_sw_list_order_return_form_rows(array(array('ship_to_id' => 3, 'lines' => array(return_exchange_test_line(), array('id' => 8) + return_exchange_test_line()))), $sent)['order.return_delivery_lines'][3];
	pg_assert_same(array(1, 0), array(substr_count($two[0]['__return_item_pieces_html'], '<style>'), substr_count($two[1]['__return_item_pieces_html'], '<style>')));
	pg_assert_contains('<option value="32" selected>', $two[0]['__return_item_pieces_html']);
	pg_assert_same(false, strpos($two[1]['__return_item_pieces_html'], ' selected'));
}

function test_return_exchange_the_wish_is_told()
{
	pg_assert_same(array('Wants instead: Size: L'), pg_return_pieces_told(array('exchange' => 'Size: L')));
	pg_assert_same(array('Name: Ada', 'Wants instead: Size: L'), pg_return_pieces_told(array('forms' => 1, 'texts' => array(1 => 'Name: Ada'), 'exchange' => 'Size: L')));
	pg_assert_same(array(), pg_return_pieces_told(array('exchange' => '')));

	$fields = pg_return_audit_create_fields(array('status' => 'requested', 'items' => array(
		array('order_item_id' => 7, 'quantity' => 1, 'exchange_product_id' => 31), array('order_item_id' => 8, 'quantity' => 1, 'exchange_product_id' => 0))));
	pg_assert_same(array(7 => '31'), $fields['exchange']);
	pg_assert_same(false, isset(pg_return_audit_create_fields(array('items' => array(array('order_item_id' => 8, 'quantity' => 1))))['exchange']));
}

function test_return_exchange_the_api_takes_a_wish()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	$got = api_order_returns_lines(array(array('order_item_id' => 7, 'quantity' => 1, 'exchange_product_id' => 31), array('order_item_id' => 8, 'quantity' => 1, 'exchange_product_id' => null), array('order_item_id' => 9, 'quantity' => 1)));
	pg_assert_same(true, $got['ok']);
	pg_assert_same(array(7 => 31), array_filter($got['exchange']));

	foreach (array('x', '3x', 0, -1, 1.5, true, array(31)) as $wrong) {
		pg_assert_same(false, api_order_returns_lines(array(array('order_item_id' => 7, 'quantity' => 1, 'exchange_product_id' => $wrong)))['ok'], json_encode($wrong));
	}
}

// The wish is a note on the return: this module writes nowhere.
function test_return_exchange_writes_nothing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');

	pg_assert_same(0, preg_match('/\b(?:UPDATE|INSERT INTO|DELETE FROM|REPLACE INTO)\s+[a-z`]/', $source));
	pg_assert_same(0, preg_match('/[^_]db\(/', $source));
}

// The wish is a title and an option joined, which no translation has: each is
// translated alone, and a mail names it in the language held while it is built.
function test_return_exchange_wish_is_named_in_the_customers_language()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$language = '';
function pg_tr_data_text($text, $format = 'text', $kind = 'content') { return ($GLOBALS['language'] === 'de') ? (array('Color:' => 'Farbe:', 'Green' => 'Gruen', 'Shirt' => 'Hemd')[$text] ?? $text) : $text; }
function db_items($sql) { return array(array('id' => 31, 'name' => 'SH-G', 'short_description' => 'Shirt')); }
function lang($text) { return $text; }
function pg_product_attribute_title($label, $name) { return ($label !== '') ? $label : $name; }
function pg_product_several_rows($ids) { return array(31 => array(array('label' => 'Color:', 'name' => 'color', 'option_label' => 'Green'))); }
function pg_product_option_texts($rows) { return array_map(function ($row) { return rtrim($row['label'], ': ') . ': ' . $row['option_label']; }, $rows); }
function pg_return_event_lines($lines) { return $lines; }
function pg_return_later_shown($line) { return $line; }
function pg_order_line_apart_name($name, $apart) { return $name; }
require $pg_dir . '/includes/fn/return_exchange.php';
preg_match('/^function pg_return_mail_lines\(.*?^}$/ms', str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/returns.php')), $code);
eval(preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code[0]));
$line = array('name' => 'Shirt', 'quantity' => 1, 'exchange_product_id' => 31, 'exchange' => pg_return_exchange_names(array(31))[31]);
$language = 'de';
$told = pg_return_mail_lines(array($line, array('name' => 'Shirt', 'quantity' => 1, 'exchange_product_id' => 0, 'exchange' => '')));
echo json_encode(array($line['exchange'], $told[0]['name'], $told[0]['exchange'], $told[1]['exchange']));
PHP
	);

	if ($out === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('Color: Green', 'Hemd', 'Farbe: Gruen', ''), $out);
}
