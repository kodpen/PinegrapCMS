<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product that opens its access when the order is paid
 * (includes/fn/order_access_paid.php): what waits, what opens it once, and
 * the readers that leave a waiting line out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function _order_access_paid_run()
{
	static $result = null;

	if ($result === null) {
		// The helper and the code it runs each read today's date.
		$output = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_access_paid_run.php') . ' 2>&1');
		});
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function _order_access_paid_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// Nothing of the order was opened: no folder, no start page, no membership.
function _order_access_paid_assert_closed(array $left, $message)
{
	pg_assert_same(array(array(), 0, '', '0000-00-00'), array($left['folders'], $left['home'], $left['member'], $left['until']), $message);
}

function test_order_access_paid_transfer_waits()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$transfer = _order_access_paid_run()['transfer'];

	pg_assert_same(0, $transfer['asked early'], 'an unpaid order opens nothing, whoever asks');
	_order_access_paid_assert_closed($transfer['waiting'], 'until the payment');
	pg_assert_same(array(PG_ACCESS_WAITS_PAYMENT, PG_ACCESS_WAITS_PAYMENT), $transfer['waiting']['from'], 'both lines carry the mark');
	pg_assert_same('<p>Course: Opens when your payment arrives</p>', $transfer['receipt'][1], 'in place of the product\'s own message');
	pg_assert_same(array('Club', 'Course'), array_column($transfer['rows'], 'name'), 'My Account lists what waits');
}

function test_order_access_paid_ended_subscription_opens_no_folder()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	foreach (array('subscription ended', 'subscription ended before the day') as $story) {
		pg_assert_same(1, $run[$story][0], $story . ': the line is done with');
		pg_assert_same(array(), $run[$story][1]['folders'], $story);
	}
}

function test_order_access_paid_opens_once_from_the_payment()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();
	$transfer = $run['transfer'];

	pg_assert_same(2, $transfer['paid']);
	// The order is nine days older than its payment.
	pg_assert_same($run['plus30'], $transfer['open']['folders'][3], 'the folder\'s days count from the payment');
	pg_assert_same($run['plus365'], $transfer['open']['until'], 'so do the membership\'s');
	pg_assert_same(array(44, 'REF1042'), array($transfer['open']['home'], $transfer['open']['member']));
	pg_assert_same(array(array(70, 5)), $transfer['groups'], 'and joined the members\' group');
	pg_assert_same(array($run['today'], $run['today']), $transfer['open']['from']);
	pg_assert_same(array('begin', 'commit'), $transfer['transactions'], 'as one piece');

	pg_assert_same(0, $transfer['again'], 'a second payment');
	pg_assert_same($transfer['open'], $transfer['still'], 'changes nothing');
	pg_assert_same(array(array(), array()), array($transfer['receipt after'], $transfer['rows after']), 'and nothing says it waits');
	pg_assert_same(array(0, 0), array($transfer['taken back'], $transfer['paid again']), 'a payment taken back and made again');
	pg_assert_same($transfer['open'], $transfer['after both']);
}

function test_order_access_paid_cancelled_never_opens()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	list($opened, $left, $receipt) = _order_access_paid_run()['cancelled'];

	pg_assert_same(array(0, array()), array($opened, $receipt));
	_order_access_paid_assert_closed($left, 'a payment that arrives after the cancellation');
}

function test_order_access_paid_gift_card_short_waits()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	pg_assert_same(0, $run['gift card short'][0]);
	_order_access_paid_assert_closed($run['gift card short'][1], 'the rest is still owed');
	pg_assert_same(array(1, $run['plus30']), array($run['gift card made up'][0], $run['gift card made up'][1]['folders'][3]));
}

function test_order_access_paid_with_a_pre_order()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();
	list($opened, $left) = $run['pre-order paid first'];

	pg_assert_same(1, $opened);
	pg_assert_false(isset($left['folders'][4]), 'the file waits for its own day');
	pg_assert_same(array(null), $left['from'], 'as any line sold on pre-order does');
	pg_assert_same($run['plus365'], $left['until'], 'the membership does not');

	list($before, $opened, $left) = $run['pre-order day first'];

	_order_access_paid_assert_closed($before, 'the day came, the payment did not');
	pg_assert_same(array(1, $run['plus30']), array($opened, $left['folders'][3]), 'opens at the later');
}

function test_order_access_paid_leaves_out_what_was_returned()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	pg_assert_same($run['plus60'], $run['one returned'][1]['folders'][3], 'two of three are left');
	pg_assert_same(array(1 => ''), $run['all returned'][0], 'the receipt says nothing');
	pg_assert_false(isset($run['all returned'][2]['folders'][3]), 'and nothing opens');
}

// A counter sale keeps no payment date; its invoice tells.
function test_order_access_paid_counter_sale()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	pg_assert_same(0, $run['counter sale owed'][0]);
	_order_access_paid_assert_closed($run['counter sale owed'][1], 'left to collect');
	pg_assert_same(array(1, $run['plus30']), array($run['counter sale collected'][0], $run['counter sale collected'][1]['folders'][3]), 'for the buyer, not the operator');
	pg_assert_same(array(), $run['counter sale collected'][2], 'inside the receipt\'s own transaction');
}

function test_order_access_paid_without_an_account_or_a_price()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	pg_assert_same(array(1, array(), array(1)), array($run['guest'][0], $run['guest'][1]['folders'], $run['guest'][2]), 'staff are told, as after any order');
	pg_assert_same(array(1, $run['plus30']), array($run['nothing to pay'][0], $run['nothing to pay'][1]['folders'][3]));
}

function test_order_access_paid_which_lines_wait()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();

	pg_assert_same(array(
		'unpaid'    => array(true, PG_ACCESS_WAITS_PAYMENT),
		'paid'      => array(false, null),
		'off'       => array(false, null),
		'no access' => array(false, null),
	), $run['held']);
	pg_assert_same(array(false, 0, ''), $run['before the upgrade'], 'every line opens with its order');
}

function test_order_access_paid_sells()
{
	foreach (array(
		'membership'      => array(true, array('membership_renewal' => '30')),
		'folder'          => array(true, array('grant_private_access' => '1', 'private_folder' => '3')),
		'start page'      => array(true, array('grant_private_access' => '1', 'send_to_page' => '9')),
		'switched off'    => array(false, array('grant_private_access' => '0', 'private_folder' => '3', 'send_to_page' => '9')),
		'names no folder' => array(false, array('grant_private_access' => '1', 'private_folder' => '0')),
		'contact group'   => array(true, array('contact_group_id' => '12')),
		'no group'        => array(false, array('contact_group_id' => '0')),
		'nothing'         => array(false, array()),
	) as $name => list($expected, $product)) {
		pg_assert_same($expected, pg_order_paid_access_sells($product), $name);
	}
}

// A product's contact group is joined when the order is paid, where the
// product opens when the order is paid.
function test_order_access_paid_contact_group()
{
	pg_assert_same(array(true, false, false), array(
		pg_order_paid_access_group_waits(array('access_when_paid' => '1', 'contact_group_id' => '12')),
		pg_order_paid_access_group_waits(array('access_when_paid' => '0', 'contact_group_id' => '12')),
		pg_order_paid_access_group_waits(array('access_when_paid' => '1', 'contact_group_id' => '0')),
	));

	$lines = _order_access_paid_source('includes/fn/order_completion.php');

	pg_assert_contains("if (!(\$waits_payment && pg_order_paid_access_group_waits(\$product)) && !in_array(\$contact_group_id, \$contact_groups)) {", $lines, 'the completion leaves a waiting group out');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run()['group'];
	$in = array(array(70, 12));

	pg_assert_same(array(), $run['placed'], 'a transfer not paid: no group');
	pg_assert_same(0, $run['asked early'], 'whoever asks');
	pg_assert_same(array(array(), array(), array()), $run['unsaid'], 'the buyer is told nothing about a group alone');
	pg_assert_same(array(2, $in), $run['paid'], 'two lines, one of two units, join once');
	pg_assert_same(array(0, $in), $run['twice'], 'a payment recorded twice');
	pg_assert_same(array($in, 0, $in), $run['paid at once'], 'with the order');
	pg_assert_same(array($in, 0, $in), $run['nothing to pay'], 'with the order');
	pg_assert_same(array($in, array(null), 0, $in), $run['off'], 'the setting off: with the order, and no line waits');
	pg_assert_same(array(array(), 1, array(array(70, 5), array(70, 12))), $run['with membership'], 'beside the members\' group');
	pg_assert_same(array($in, array(PG_ACCESS_WAITS_PAYMENT)), $run['card, off'], 'a gift card waits, the group of a product with the setting off does not');
	pg_assert_same(array(array(), 1, $in), $run['turned off meanwhile'], 'a sale keeps the rule it was made with');
	pg_assert_same(array(array(), 0, array(), 1, $in), $run['counter sale'], 'sold to be paid later');
	pg_assert_same(array(array(), 1, array()), $run['walk-in'], 'nobody to join');
	pg_assert_same(array(array(), 0, array(), 1, $in), $run['gift card short'], 'the rest is still owed');
	pg_assert_same(array(array(), 0, array(), 1, $in, 0, $in), $run['restored'], 'a cancelled order joins once it is restored and paid');
	pg_assert_same(array(array(), 1, array()), $run['returned'], 'given back before the payment');
	pg_assert_same(array(array(), 1, array(), 1, $in), $run['cards sent first'], 'the cards go early, the group waits');
}

// The product screen, the offer editor and the API say when the group is joined.
function test_order_access_paid_contact_group_is_said()
{
	$builder = _order_access_paid_source('product_builder.php');
	$script = _order_access_paid_source('assets/js/product_builder.js');

	pg_assert_contains("|| ((int) \$v('contact_group_id') > 0)) ? '' : 'd-none')", $builder, 'the setting is shown for a group alone');
	pg_assert_contains("id=\"pg_pb_group_before_payment\">' . lang('This group is joined before the payment')", $builder);
	pg_assert_contains("$('#membership_renewal, #grant_private_access, #contact_group_id, #access_when_paid').on('input change'", $script, 'and follows the group picked');

	$offers = _order_access_paid_source('edit_offer_f.php');

	pg_assert_contains("(contact_group_id > 0) AND (access_when_paid = 0) AND (enabled = 1)", $offers, 'a product on sale with the setting off');
	pg_assert_contains("'groupBeforePayment'     => lang('This group is joined before the payment'),", _order_access_paid_source('edit_offer.php'));
	pg_assert_contains('groupPaymentNote(c.group_id)', _order_access_paid_source('assets/js/offer_editor.js'));
	pg_assert_contains("'The group a buyer joins: when the order is paid with access_when_paid on, with the order when it is off.'", _order_access_paid_source('includes/api/schema.php'));
}

// Every way an order becomes paid ends in the one opening function.
function test_order_access_paid_every_way_opens()
{
	$ecommerce = _order_access_paid_source('includes/fn/ecommerce.php');
	$steps = substr($ecommerce, (int) strpos($ecommerce, 'function pg_order_paid_steps('), 3000);

	pg_assert_contains('pg_order_paid_access_open($order_id);', $steps, 'marked paid, and the part a gift card left recorded');
	pg_assert_contains("pg_order_membership_give_again(\$order_id);\n    }\n\n    // What still waits for the payment opens if the order is paid.\n    pg_order_paid_access_open(\$order_id);", $ecommerce, 'a cancelled order restored after its payment');
	pg_assert_contains("pg_order_paid_access_open(\$order_id);\n            pg_order_paid_mail(\$order_id);", _order_access_paid_source('includes/erp/settlement.php'), 'a counter sale\'s invoice closed');

	$completion = _order_access_paid_source('includes/fn/order_completion.php');

	pg_assert_contains("'access_waits_payment' => !pg_order_nothing_owed(\$values, \$gift_card_short),", $completion, 'the checkout holds only what is owed');
	pg_assert_contains("if (\$collected['access_waits'] !== array()) {\n        pg_order_paid_access_open(\$order_id);\n    }", $completion, 'a payment that arrived meanwhile');
}

// The store's own folder comes with any order, but not when it would open
// what still waits.
function test_order_access_paid_store_folder()
{
	foreach (array('order_completion' => array("\$context['lines']", '$user_id'), 'local_order' => array('$site_lines', '$buyer_id')) as $module => $names) {
		pg_assert_contains("!pg_order_paid_access_store_folder_waits(pg_order_paid_access_held_lines(" . $names[0] . ", \$collected['access_waits']))) {\n        pg_order_complete_private_access(" . $names[1] . ");",
			_order_access_paid_source('includes/fn/' . $module . '.php'), $module);
	}

	$lines = array(array('order_item_id' => '4'), array('order_item_id' => '5'));

	pg_assert_same(array(array('order_item_id' => '5')), pg_order_paid_access_held_lines($lines, array(5)));
	pg_assert_same(array(), pg_order_paid_access_held_lines($lines, array()));

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array(
		'holds the folder sold' => true,
		'stands beside it'      => false,
		'days only'             => false,
		'nothing waits'         => false,
		'itself sold'           => true,
		'given at the payment'  => array(1, array(4, 90)),
	), _order_access_paid_run()['store folder']);
}

// The mark is a day far ahead: no reader of the day takes it for one.
function test_order_access_paid_mark_is_never_a_day()
{
	$at = pg_preorder_access_at_sql();

	if ($at !== 'orders.order_date') {
		pg_assert_true(strpos($at, PG_ACCESS_WAITS_PAYMENT . "') THEN NULL") < strpos($at, 'UNIX_TIMESTAMP('), 'the mark never reaches UNIX_TIMESTAMP()');
	}

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_access_paid_run();
	$readers = $run['readers'];

	pg_assert_same(array('3'), array_map('strval', $readers['open']), 'a line with the mark is not open');
	pg_assert_same(array(array(1, null), array(1, null), array(0, $run['today'])), $readers['fields'], 'no day for it in the API');
	pg_assert_contains("IN ('9999-12-31', '9999-12-29', '9999-12-30')) THEN NULL", $readers['day']);
	pg_assert_same(array(PG_ACCESS_WAITS_PAYMENT, PG_ACCESS_WAITS_PAYMENT, null), $readers['visit'][1], 'the pre-order steps pass over it');
}

// Paid at once or nothing to pay: the access opens with the order.
function test_order_access_paid_what_an_order_owes()
{
	pg_assert_same(true, pg_order_nothing_owed(array('paid_at' => 1700000000, 'total' => 4900), 0), 'paid by card');
	pg_assert_same(true, pg_order_nothing_owed(array('paid_at' => 0, 'total' => 0), 0), 'a free order');
	pg_assert_same(false, pg_order_nothing_owed(array('paid_at' => 0, 'total' => 4900), 0), 'a transfer');
	pg_assert_same(false, pg_order_nothing_owed(array('paid_at' => 0, 'total' => 0), 1500), 'a gift card left short');
	pg_assert_same(false, pg_order_nothing_owed(array('paid_at' => 1700000000, 'total' => 4900), 1500), 'the rest paid, the card short');
}

// The setting is on for a product made new, whoever makes it, and off for
// the ones there were: the code writes it, not the column's default.
function test_order_access_paid_new_product_has_it_on()
{
	$builder = _order_access_paid_source('product_builder.php');
	$create = substr($builder, (int) strpos($builder, 'function pg_pb_create_product('), 6000);

	pg_assert_contains("if (!isset(\$product['access_when_paid']) && pg_schema_has('products', 'access_when_paid')) {\n        \$product['access_when_paid'] = 1;", $create, 'a maker that says nothing');
	pg_assert_contains("\$common['access_when_paid'] = \$switch('access_when_paid');", $builder, 'read from the screen');
	pg_assert_contains("'access_when_paid' => TRUE,", $builder, 'Add Product starts with it on');

	$import = _order_access_paid_source('import_products.php');

	pg_assert_contains("\$insert_columns .= ', access_when_paid';\n                    \$insert_values .= \", '1'\";", $import, 'a file without the column');
}

function test_order_access_paid_copy_keeps_the_choice()
{
	$extra = pg_product_copy_extra_sql(array('access_when_paid' => '1'), false);

	pg_assert_same(array('access_when_paid,', "'1',"), array($extra['columns'], $extra['values']), 'on');
	pg_assert_same("'0',", pg_product_copy_extra_sql(array('access_when_paid' => '0'), false)['values'], 'off stays off');
	pg_assert_same("'0',", pg_product_copy_extra_sql(array('access_when_paid' => "1' OR '1"), false)['values'], 'only 1 is on');
	pg_assert_same('', pg_product_copy_extra_sql(array('name' => 'Course'), false)['columns'], 'not before the update');
}

function test_order_access_paid_in_the_product_file()
{
	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

	pg_assert_true(in_array('access_when_paid', pg_products_import_flag_columns(), true), 'read as a switch');
	pg_assert_contains("'heading' => 'access_when_paid'", _order_access_paid_source('export_products_f.php'), 'and written by the export');
}
