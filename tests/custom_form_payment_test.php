<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fee of a designed form (includes/fn/form_payments.php): the
 * amount comes from the fee product's price or from a numeric field held
 * between a minimum and a maximum; a form without a fee product has no fee.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/wide_address_lines.php');

require_once(__DIR__ . '/helpers/source_reader.php');

function _test_form_fee_settings($extra = array())
{
	return array_merge(array(
		'product_id'    => 7,
		'product_price' => 15000,
		'amount_source' => 'product',
		'amount_field'  => '',
		'amount_min'    => 0,
		'amount_max'    => 0,
		'offline'       => 0,
	), $extra);
}

function test_form_fee_none_without_product()
{
	pg_assert_same(null, pg_form_fee(array(), array()), 'no settings: no fee');
	pg_assert_same(null, pg_form_fee(_test_form_fee_settings(array('product_id' => 0)), array()), 'no product: no fee');
	pg_assert_same(null, pg_form_fee('junk', array('a' => '1')), 'settings that are not an array: no fee');
}

function test_form_fee_product_price()
{
	$fee = pg_form_fee(_test_form_fee_settings(), array('amount' => '999'));
	pg_assert_same(true, $fee['ok'], 'the product price is the fee');
	pg_assert_same(15000, $fee['amount'], 'in minor units, the posted values ignored');
	pg_assert_same(7, $fee['product_id'], 'the fee product');
	pg_assert_same(0, $fee['offline'], 'offline payment off');

	$free = pg_form_fee(_test_form_fee_settings(array('product_price' => 0)), array());
	pg_assert_same(null, $free, 'a product priced 0 asks for no payment');
}

function test_form_fee_from_field()
{
	$settings = _test_form_fee_settings(array(
		'amount_source' => 'field', 'amount_field' => 'donation',
		'amount_min' => 1000, 'amount_max' => 500000, 'offline' => 1,
	));

	$fee = pg_form_fee($settings, array('donation' => '25'));
	pg_assert_same(true, $fee['ok'], 'a whole figure');
	pg_assert_same(2500, $fee['amount'], '25 is 2500 minor units');
	pg_assert_same(1, $fee['offline'], 'offline payment allowed');

	$fee = pg_form_fee($settings, array('donation' => '1.234,560'));
	pg_assert_same(123456, $fee['amount'], 'grouping read');

	$fee = pg_form_fee($settings, array('donation' => '1.234,567'));
	pg_assert_same(array(false, 'fraction', '1.234,567'), array($fee['ok'], $fee['error'], $fee['typed']), 'a third decimal is refused, with the text for the sentence');

	$fee = pg_form_fee($settings, array('donation' => array('30')));
	pg_assert_same(3000, $fee['amount'], 'a one-value list is read as its value');
}

function test_form_fee_field_bounds()
{
	$settings = _test_form_fee_settings(array(
		'amount_source' => 'field', 'amount_field' => 'donation',
		'amount_min' => 1000, 'amount_max' => 500000,
	));

	$low = pg_form_fee($settings, array('donation' => '5'));
	pg_assert_same(false, $low['ok'], 'under the minimum refused, never raised');
	pg_assert_same('below_min', $low['error'], 'with its reason');

	$high = pg_form_fee($settings, array('donation' => '6000'));
	pg_assert_same(false, $high['ok'], 'over the maximum refused, never lowered');
	pg_assert_same('above_max', $high['error'], 'with its reason');

	foreach (array('', 'abc', '-20', '0') as $value) {
		$bad = pg_form_fee($settings, array('donation' => $value));
		pg_assert_same('no_amount', $bad['error'], 'no positive amount in "' . $value . '"');
	}

	$missing = pg_form_fee($settings, array());
	pg_assert_same('no_amount', $missing['error'], 'the field not posted');

	$open = pg_form_fee(array_merge($settings, array('amount_min' => 0, 'amount_max' => 0)), array('donation' => '0,01'));
	pg_assert_same(1, $open['amount'], 'no bounds: any positive amount');

	$nofield = pg_form_fee(array_merge($settings, array('amount_field' => '')), array('donation' => '50'));
	pg_assert_same('no_amount', $nofield['error'], 'a field source without a field asks for nothing it can read');
}

function test_form_fee_field_refuses_more_than_an_order_holds()
{
	$settings = _test_form_fee_settings(array(
		'amount_source' => 'field', 'amount_field' => 'donation',
		'amount_min' => 0, 'amount_max' => 0,
	));

	$edge = pg_form_fee($settings, array('donation' => '21474836.47'));
	pg_assert_same(true, $edge['ok'], 'the widest total an order holds is taken (its columns not read here)');
	pg_assert_same(2147483647, $edge['amount'], 'as typed');

	foreach (array('21474836.48', '99999999999', '10000000000000000000') as $value) {
		$fee = pg_form_fee($settings, array('donation' => $value));
		pg_assert_same(false, $fee['ok'], 'a figure past an order\'s most is refused: "' . $value . '"');
		pg_assert_same('above_max', $fee['error'], 'as over the maximum: "' . $value . '"');
	}

	$wide = pg_form_fee(array_merge($settings, array('amount_max' => 9999999999)), array('donation' => '30000000'));
	pg_assert_same('above_max', $wide['error'], 'a maximum set past it does not let it through');
}

function test_form_fee_settings_clean()
{
	$clean = pg_form_fee_settings_clean(array(
		'product_id' => '12', 'amount_source' => 'weird', 'amount_field' => '  donation ',
		'amount_min' => '-5', 'amount_max' => '100', 'offline' => 'yes', 'extra' => 'dropped',
	));
	pg_assert_same(12, $clean['product_id'], 'product id as a number');
	pg_assert_same('product', $clean['amount_source'], 'an unknown source is the product price');
	pg_assert_same('donation', $clean['amount_field'], 'field name trimmed');
	pg_assert_same(0, $clean['amount_min'], 'a negative bound is none');
	pg_assert_same(100, $clean['amount_max'], 'bound kept');
	pg_assert_same(1, $clean['offline'], 'offline as 0 or 1');
	pg_assert_true(!isset($clean['extra']), 'unknown keys dropped');

	$swap = pg_form_fee_settings_clean(array('amount_source' => 'field', 'amount_min' => 900, 'amount_max' => 100));
	pg_assert_same(100, $swap['amount_min'], 'a minimum over the maximum swapped');
	pg_assert_same(900, $swap['amount_max'], 'and the maximum');

	pg_assert_same(0, pg_form_fee_settings_clean(null)['product_id'], 'nothing in: no product');
}

function test_form_fee_settings_stored_shape()
{
	pg_assert_same('', pg_form_fee_settings_encode(array('product_id' => 0, 'amount_min' => 500)), 'no product: nothing stored');
	pg_assert_same('', pg_form_fee_settings_encode('junk'), 'junk: nothing stored');

	$stored = pg_form_fee_settings_encode(array('product_id' => '9', 'amount_source' => 'field', 'amount_field' => 'gift', 'amount_max' => 5000, 'extra' => 1));
	$back = pg_form_fee_settings_decode($stored);
	pg_assert_same(9, $back['product_id'], 'product kept through JSON');
	pg_assert_same('field', $back['amount_source'], 'source kept');
	pg_assert_same('gift', $back['amount_field'], 'field kept');
	pg_assert_same(5000, $back['amount_max'], 'bound kept');
	pg_assert_true(strpos($stored, 'extra') === false, 'unknown keys never stored');

	pg_assert_same(0, pg_form_fee_settings_decode(null)['product_id'], 'NULL column: no fee');
	pg_assert_same(0, pg_form_fee_settings_decode('')['product_id'], 'empty column: no fee');
	pg_assert_same(0, pg_form_fee_settings_decode('{broken')['product_id'], 'unreadable JSON: no fee');
}

function test_form_payment_order_columns()
{
	$fee = pg_form_fee(_test_form_fee_settings(array('offline' => 1)), array());
	$contact = array(
		'contact_id' => 4, 'user_id' => 0, 'first_name' => ' Ada ', 'last_name' => 'Lovelace',
		'email_address' => 'ada@example.com', 'phone_number' => '555', 'country' => 'TR', 'junk' => 'x',
	);
	$columns = pg_form_payment_order_columns($fee, $contact, 'Registration fee', 'TRY', true);

	pg_assert_same('incomplete', $columns['order']['status'], 'written incomplete: the payment completes it');
	pg_assert_same(15000, $columns['order']['total'], 'the total is the fee');
	pg_assert_same(15000, $columns['order']['subtotal'], 'nothing added to the subtotal');
	pg_assert_same('TRY', $columns['order']['currency_code'], 'the site currency');
	pg_assert_same('Ada', $columns['order']['billing_first_name'], 'billing from the contact, trimmed');
	pg_assert_same('ada@example.com', $columns['order']['billing_email_address'], 'billing e-mail');
	pg_assert_same('', $columns['order']['billing_city'], 'a missing contact field is empty');
	pg_assert_same(4, $columns['order']['contact_id'], 'the contact');
	pg_assert_same(1, $columns['order']['offline_payment_allowed'], 'offline allowed by the form and the store');
	pg_assert_true(!isset($columns['order']['notes']), 'notes untouched');
	pg_assert_same(0, $columns['order']['opt_in'] ?? null, 'nobody was asked about mailings, so the order claims no yes (the column starts at 1)');

	pg_assert_same(7, $columns['item']['product_id'], 'one line of the fee product');
	pg_assert_same(1, $columns['item']['quantity'], 'quantity 1');
	pg_assert_same(15000, $columns['item']['price'], 'line price is the fee');
	pg_assert_same(0, $columns['item']['tax_total'], 'no tax on top');
	pg_assert_same('Registration fee', $columns['item']['product_name'], 'product name');

	$no_store = pg_form_payment_order_columns($fee, $contact, 'Fee', 'TRY', false);
	pg_assert_same(0, $no_store['order']['offline_payment_allowed'], 'store without offline payment: not allowed');

	$refused = pg_form_fee(_test_form_fee_settings(array('amount_source' => 'field', 'amount_field' => 'a', 'amount_min' => 1000)), array('a' => '5'));
	pg_assert_same(null, pg_form_payment_order_columns($refused, $contact, 'Fee', 'TRY', true), 'a refused fee writes no order');
	pg_assert_same(null, pg_form_payment_order_columns(null, $contact, 'Fee', 'TRY', true), 'no fee writes no order');
}

function test_form_payment_mark_paid_once()
{
	$query = pg_form_payment_mark_paid_query(31, 1700000000);
	pg_assert_true(strpos($query['sql'], 'paid_at = 0') !== false, 'only a record still unpaid is marked');
	pg_assert_true(strpos($query['sql'], 'order_id = ?') !== false, 'found by its order');
	pg_assert_same(array(1700000000, 31), $query['params'], 'time then order');
	pg_assert_same(null, pg_form_payment_mark_paid_query(0, 1700000000), 'no order: nothing marked');
	pg_assert_same(1, pg_form_payment_mark_paid_query(5, 0)['params'][0], 'a stamp is never 0, which reads as unpaid');
	// An offline payment completes the order with paid_at 0: the record waits
	// until the order itself is paid.
	pg_assert_true(strpos($query['sql'], 'forms.paid_at = 0 AND ' . pg_order_payment_settled_sql()) !== false, 'only once the order is paid');
}

function test_form_payment_state()
{
	pg_assert_same('none', pg_form_payment_state(array()), 'no columns: no fee');
	pg_assert_same('none', pg_form_payment_state(array('order_id' => 0, 'paid_at' => 0)), 'no order: no fee');
	pg_assert_same('unpaid', pg_form_payment_state(array('order_id' => 4, 'paid_at' => 0)), 'an order not yet paid');
	pg_assert_same('paid', pg_form_payment_state(array('order_id' => '4', 'paid_at' => '1700000000')), 'paid');

	// Read with how the order ended, the end wins over what was paid.
	pg_assert_same('refunded', pg_form_payment_state(array('order_id' => 4, 'paid_at' => 1700000000, 'fee_ended' => 'refunded')), 'the money went back');
	pg_assert_same('cancelled', pg_form_payment_state(array('order_id' => 4, 'paid_at' => 0, 'fee_ended' => 'cancelled')), 'a cancelled order waits for no payment');
	pg_assert_same('paid', pg_form_payment_state(array('order_id' => 4, 'paid_at' => 1700000000, 'fee_ended' => '')), 'an order that goes on');
	pg_assert_same('unpaid', pg_form_payment_state(array('order_id' => 4, 'paid_at' => 1700000000, 'fee_ended' => 'taken_back')), 'its payment was taken back');
	pg_assert_same('none', pg_form_payment_state(array('order_id' => 0, 'fee_ended' => 'cancelled')), 'no order');
}

function test_form_payment_unpaid_condition()
{
	$where = pg_form_payment_unpaid_where('forms');
	pg_assert_contains('forms.order_id > 0 AND ' . pg_form_payment_ended_sql('forms') . " = CASE WHEN forms.paid_at = 0 THEN '' ELSE 'taken_back' END", $where, 'a fee order not yet paid, or whose payment was taken back; neither cancelled nor refunded');
	pg_assert_contains('orders.id = f.order_id', pg_form_payment_ended_sql('f'), 'the alias of the query');
}

function test_form_paid_event_payload()
{
	$payload = pg_form_paid_event_payload(array(
		'id' => '12', 'page_id' => '30', 'reference_code' => 'ABC', 'contact_id' => '0',
		'order_id' => '44', 'order_number' => '1009', 'paid_at' => '1700000000', 'secret' => 'x',
	));
	pg_assert_same(array(
		'id' => 12, 'form_id' => 30, 'reference_code' => 'ABC', 'contact_id' => null,
		'order_id' => 44, 'order_number' => '1009', 'paid_at' => gmdate('Y-m-d\\TH:i:s\\Z', 1700000000),
	), $payload, 'identifiers only, no values');
	pg_assert_same(5, pg_form_paid_event_payload(array('id' => 1, 'page_id' => 2, 'contact_id' => 5))['contact_id'], 'the contact when there is one');
}

// Whether Node can be run here; the designer's tests pass quietly without it.
function _form_fee_box_node_ok()
{
	if (!function_exists('exec')) return false;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	return $code === 0;
}

// The designer's answers for the fee's Minimum and Maximum boxes
// (_cfBoxToMinor() in style_designer.src.js) to $cases (rows of typed text
// and the site's decimal point), in order.
function _form_fee_box_js(array $cases)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$src = '';
	foreach (array('_sdCondFigureNumber', '_cfBoxToMinor') as $fn) {
		$a = strpos($js, "\n    function " . $fn . '(');
		pg_assert_true($a !== false, 'found: ' . $fn);
		$b = strpos($js, "\n    }\n", $a);
		$src .= substr($js, $a, $b + 7 - $a);
	}
	$script = $src . 'var cases = ' . json_encode($cases) . ";\n"
		. "console.log(JSON.stringify(cases.map(function (c) { software_money_format = { decimal: c[1] }; return _cfBoxToMinor(c[0]); })));\n";
	$file = @tempnam(sys_get_temp_dir(), 'pgfee');
	if ($file === false) return null;
	file_put_contents($file, 'var software_money_format = null;' . "\n" . $script);
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	return json_decode($printed, true);
}

// The fee's bounds typed in the designer are read as the server reads the
// visitor's figure (pg_parse_amount()): grouping is not a decimal point.
function test_form_fee_designer_bounds_read_grouping()
{
	if (!_form_fee_box_node_ok()) return;
	$cases = array(
		array('1.500,00', ','), array('1,500.00', '.'), array('1.500', ','), array('1,500', '.'),
		array('2.000.000', ','), array('19,99', ','), array('19.99', '.'), array('19.99', ','),
		array('1500', ','), array('', '.'), array('abc', '.'), array('-5', '.'), array('0', '.'),
	);
	pg_assert_same(array(150000, 150000, 150000, 150000, 200000000, 1999, 1999, 1999, 150000, 0, 0, 0, 0),
		_form_fee_box_js($cases), 'minor units of each typed bound');
}

// The order of a form's fee keeps the address as its columns hold it.
function test_custom_form_payment_order_keeps_a_long_address()
{
	$fee = array('ok' => true, 'amount' => 12500, 'product_id' => 7);
	$contact = array('address_1' => str_repeat('ş', 300), 'address_2' => str_repeat('b', 60));

	$order = pg_test_with_address_lines(255, function () use ($fee, $contact) {
		return pg_form_payment_order_columns($fee, $contact, 'Fee', 'TRY', false)['order'];
	});

	pg_assert_same(255, mb_strlen($order['billing_address_1'], 'UTF-8'));
	pg_assert_same(str_repeat('b', 60), $order['billing_address_2']);
	pg_assert_same(50, mb_strlen(pg_form_payment_order_columns($fee, $contact, 'Fee', 'TRY', false)['order']['billing_address_1'], 'UTF-8'), 'before the upgrade');
}

// A gift card bought through a fee: its code is mailed from the row the
// checkout's recipient form would have written.
function test_custom_form_payment_order_of_a_gift_card_names_its_recipient()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_payments.php');
	$source = str_replace('mysqli_insert_id(db::$con)', '$GLOBALS["written"]', preg_replace('/^<\?php/', '', $source));
	$run = function ($gift_card, $email) use ($source) {
		return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
			$written = 0;
			$count = 0;
			$rows = array();
			function pg_schema_has($table, $column = "") { return false; }
			function generate_order_reference_code() { return "NEW"; }
			function pg_address_line_length() { return 50; }
			function pg_order_company_length() { return 50; }
			function output_error($text) { exit($text); }
			function db_value($sql) { $GLOBALS["written"] = 0; return (strpos($sql, "gift_card") !== false) ? ' . var_export($gift_card, true) . ' : ""; }
			function db_q($sql, $params = array()) {
				preg_match("/^INSERT INTO (\\w+) \\(([^)]*)\\)/", $sql, $match);
				$GLOBALS["written"] = ++$GLOBALS["count"];
				$GLOBALS["rows"][$match[1]] = array_combine(explode(", ", $match[2]), $params);
				return true;
			}
			eval(' . var_export($source, true) . ');
			pg_form_payment_order_insert(pg_form_payment_order_columns(array("ok" => true, "amount" => 2500, "product_id" => 7),
				array("first_name" => "Ada", "last_name" => "Kaya", "email_address" => ' . var_export($email, true) . '), "Voucher", "TRY", false));
			echo json_encode($rows["order_item_gift_cards"] ?? "none");');
	};

	pg_assert_same(array('order_id' => 1, 'order_item_id' => 2, 'quantity_number' => 1, 'from_name' => 'Ada Kaya', 'recipient_email_address' => 'ada@example.test', 'message' => '', 'delivery_date' => '0000-00-00'),
		$run('1', 'ada@example.test'));
	pg_assert_same('', $run('1', '')['recipient_email_address'], 'no address was asked: the card is still made and named on the order');
	pg_assert_same('none', $run('0', 'ada@example.test'), 'any other product');
}
