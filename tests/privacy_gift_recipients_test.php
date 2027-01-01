<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the recipients of other people's orders in a personal data
 * erasure and export (includes/fn/privacy_gift_recipients.php): the name
 * counts only together with the phone number or the full address, only what
 * is ticked changes, and only where the goods have arrived or the order is
 * cancelled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');

// The product's functions over a database made of these rows.
function privacy_gift_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_gift_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_gift_recipients_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

// A recipient, by default the person of these tests at their own address.
function privacy_gift_test_recipient(array $row = array())
{
	return $row + array(
		'first_name' => 'Defne', 'last_name' => 'Örnek', 'address_1' => 'Çınar Sok. No: 5 D: 3', 'address_2' => '', 'district' => '',
		'city' => 'Kadıköy', 'state' => 'İstanbul', 'zip_code' => '34710', 'country' => 'TR', 'phone_number' => '',
	);
}

function privacy_gift_test_contact()
{
	return array('id' => 7, 'first_name' => 'Defne', 'last_name' => 'Örnek', 'mobile_phone' => '0532 123 45 67', 'home_address_1' => 'Çınar Sok. No: 5', 'home_address_2' => 'D: 3',
		'home_city' => 'Kadıköy', 'home_state' => 'İstanbul', 'home_zip_code' => '34710', 'home_country' => 'TR');
}

// Which of these recipients are taken for the person.
function privacy_gift_test_matches(array $recipient, array $names = array('Defne Örnek'))
{
	$rows = array(1 => array('id' => 1) + privacy_gift_test_recipient($recipient));

	return (bool) pg_privacy_gift_matches($rows, $names, pg_privacy_gift_values(pg_privacy_gift_contact_values(privacy_gift_test_contact()), 'TR'), 'TR');
}

function test_privacy_gift_name_needs_the_phone_or_the_address()
{
	$elsewhere = array('address_1' => 'Başka Cad. 9', 'city' => 'İzmir', 'state' => 'İzmir', 'zip_code' => '35000');

	pg_assert_false(privacy_gift_test_matches($elsewhere), 'the name alone');
	pg_assert_false(privacy_gift_test_matches($elsewhere + array('phone_number' => '0555 555 55 55')), 'the name and another number');

	foreach (array('05321234567', '+90 532 123 45 67', '532 123 4567', '0090 (532) 123-45-67', '90 532 1234567') as $phone) {
		pg_assert_true(privacy_gift_test_matches($elsewhere + array('phone_number' => $phone)), 'the name and the number as ' . $phone);
	}

	pg_assert_true(privacy_gift_test_matches(array()), 'the name and the full address');
	pg_assert_true(privacy_gift_test_matches(array('first_name' => 'DEFNE', 'last_name' => 'ORNEK', 'address_1' => 'ÇINAR SOK NO 5', 'address_2' => 'D.3', 'city' => 'KADIKOY')), 'in capitals, over two lines');
	pg_assert_false(privacy_gift_test_matches(array('first_name' => 'Deniz', 'phone_number' => '0532 123 45 67')), 'the number and the address of somebody else');
	pg_assert_false(privacy_gift_test_matches(array('first_name' => 'Defne Su')), 'a longer name');
}

function test_privacy_gift_address_is_whole()
{
	pg_assert_false(privacy_gift_test_matches(array('address_1' => 'Çınar Sok. No: 5 D: 4')), 'another flat');
	pg_assert_false(privacy_gift_test_matches(array('address_1' => 'Çınar Sok. No: 5')), 'no flat');
	pg_assert_false(privacy_gift_test_matches(array('city' => 'Beşiktaş')), 'the same street of another town');
	pg_assert_false(privacy_gift_test_matches(array('zip_code' => '34000')), 'another postcode');
	pg_assert_false(privacy_gift_test_matches(array('city' => '')), 'no town');
	pg_assert_false(privacy_gift_test_matches(array('address_1' => '')), 'no street');
	pg_assert_true(privacy_gift_test_matches(array('zip_code' => '')), 'a postcode left out');
}

// One function decides what may change.
function test_privacy_gift_states()
{
	$line = array('quantity' => 1, 'show_shipped_quantity' => 0, 'shipped_quantity' => 0);
	$sent = array('quantity' => 1, 'show_shipped_quantity' => 1, 'shipped_quantity' => 1);
	$state = function ($status, array $lines, array $parcels, $type = '') {
		return pg_privacy_gift_state(array('status' => $status, 'type' => $type), array('lines' => $lines, 'parcels' => $parcels));
	};

	pg_assert_same('cancelled', $state('cancelled', array($line), array()), 'cancelled');
	pg_assert_same('arrived', $state('complete', array($line), array('delivered')), 'delivered');
	pg_assert_same('arrived', $state('complete', array($line), array(), 'local'), 'handed over at the till');
	pg_assert_same('on_way', $state('complete', array($line), array('in_transit')), 'on its way');
	pg_assert_same('on_way', $state('complete', array($line), array('delivered', 'in_transit')), 'one parcel of two');
	pg_assert_same('on_way', $state('complete', array($line), array('returned')), 'coming back');
	pg_assert_same('waiting', $state('complete', array($line), array()), 'not sent');
	pg_assert_same('waiting', $state('complete', array($sent, array('quantity' => 1, 'show_shipped_quantity' => 1, 'shipped_quantity' => 0)), array('delivered')), 'a part not sent');
	pg_assert_same('waiting', $state('incomplete', array($line), array()), 'a cart');
	pg_assert_same('untracked', $state('complete', array($sent), array()), 'sent without a tracked parcel');

	pg_assert_same('renews', pg_privacy_gift_state(array('status' => 'complete'), array('lines' => array($line), 'parcels' => array('delivered')), true), 'delivered, and the next one goes there too');
	pg_assert_same('renews', pg_privacy_gift_state(array('status' => 'cancelled'), array('lines' => array($line), 'parcels' => array()), true), 'cancelled, its subscription not');

	foreach (array('cancelled' => true, 'arrived' => true, 'untracked' => true, 'on_way' => false, 'waiting' => false, 'renews' => false) as $of => $clears) {
		pg_assert_same($clears, pg_privacy_gift_clears($of), $of);
	}
}

// Checkout writes its estimate into the ship date: a day to come is no day
// the goods left.
function test_privacy_gift_the_row_says_where_the_goods_are()
{
	$row = array('state' => 'untracked', 'ship_date' => '2026-12-01');

	pg_assert_same('2026-12-01', pg_privacy_gift_ship_day($row, '2026-12-25'), 'the day it was sent');
	pg_assert_same('', pg_privacy_gift_ship_day(array('ship_date' => '2026-12-28') + $row, '2026-12-25'), 'an estimate');
	pg_assert_same('', pg_privacy_gift_ship_day(array('ship_date' => '0000-00-00') + $row, '2026-12-25'), 'no day');

	$gifts = array('rows' => array(), 'ticked' => array(), 'chosen' => array(), 'refused' => array(), 'papers' => array('contracts' => array(), 'waybills' => array()));

	foreach (array(1 => 'untracked', 2 => 'on_way', 3 => 'waiting') as $id => $state) {
		$gifts['rows'][$id] = array('state' => $state, 'ship_date' => '2026-12-01', 'by' => array('phone' => true, 'address' => false), 'order_id' => 50 + $id, 'order_number' => '', 'ship_to_name' => '') + privacy_gift_test_recipient();
	}

	$html = pg_privacy_gift_html($gifts, 'tick');
	pg_assert_same(1, substr_count($html, 'name="gift_recipients[]"'), 'one box');
	pg_assert_true(strpos($html, 'value="1"') !== false, 'for the one sent without a tracked parcel');
	pg_assert_same(0, substr_count($html, ' checked'), 'not ticked');
	pg_assert_same(1, substr_count($html, h(lang('Has it arrived? Type its Delivery Date on the order; it can be ticked then.'))), 'the way out of a parcel nobody closes');
	$mails = lang('Has it arrived? Type its Delivery Date on the order, which sends the buyer the delivery e-mail; it can be ticked then.');
	pg_assert_same(0, substr_count($html, h($mails)), 'no e-mail is spoken of where none goes');
	pg_assert_same(1, substr_count(pg_privacy_gift_html(array('buyer_mail' => true) + $gifts, 'tick'), h($mails)), 'where that e-mail is on, the same sentence says so');
	pg_assert_same(0, substr_count(pg_privacy_gift_html($gifts, 'export'), 'gift_recipients'), 'the export has no boxes');
}

function test_privacy_gift_ticks_that_are_no_match_are_refused()
{
	$rows = array(11 => array('id' => 11, 'state' => 'arrived'), 12 => array('id' => 12, 'state' => 'on_way'), 13 => array('id' => 13, 'state' => 'arrived'));

	pg_assert_same(array('chosen' => array(), 'refused' => array()), pg_privacy_gift_choose($rows, array()), 'nothing is ticked by itself');
	pg_assert_same(array('chosen' => array(11), 'refused' => array()), pg_privacy_gift_choose($rows, array(11, 12)), 'one on its way stays');
	pg_assert_same(array('chosen' => array(), 'refused' => array(99)), pg_privacy_gift_choose($rows, array(11, 99)), 'an id that is no match stops all');
	pg_assert_same(array(11, 12), pg_privacy_gift_ticked(array('gift_recipients' => array('11', '12', '11', 'x', '-3', '1 OR 1', array('5')))), 'ids only');
	pg_assert_same(array(), pg_privacy_gift_ticked(array('gift_recipients' => '11')), 'a list');
}

// Orders of other people: one with two recipients, one on its way, one
// cancelled, and the person's own.
function privacy_gift_test_orders()
{
	$buyer = array('billing_first_name' => 'Bora', 'billing_last_name' => 'Alıcı', 'billing_address_1' => 'Alıcı Cad. 1', 'billing_city' => 'Ankara', 'billing_country' => 'TR', 'billing_phone_number' => '0533 000 00 01');

	return array(
		'scope' => array('names' => array('Defne Örnek'), 'order_ids' => array(50)),
		'contacts' => array(privacy_gift_test_contact()),
		'tables' => array(
			'orders' => array(
				array('id' => 50, 'order_number' => 1050, 'status' => 'complete'),
				array('id' => 51, 'order_number' => 1051, 'status' => 'complete', 'special_instructions' => 'Kapıya bırakın') + $buyer,
				array('id' => 52, 'order_number' => 1052, 'status' => 'complete') + $buyer,
				array('id' => 53, 'order_number' => 1053, 'status' => 'cancelled') + $buyer,
			),
			'ship_tos' => array(
				privacy_gift_test_recipient(array('id' => 500, 'order_id' => 50)),
				privacy_gift_test_recipient(array('id' => 511, 'order_id' => 51, 'ship_to_name' => 'Defne')),
				privacy_gift_test_recipient(array('id' => 512, 'order_id' => 51, 'first_name' => 'Ada', 'last_name' => 'Deniz')),
				privacy_gift_test_recipient(array('id' => 521, 'order_id' => 52, 'address_1' => 'İş Merkezi 4', 'phone_number' => '+905321234567')),
				privacy_gift_test_recipient(array('id' => 531, 'order_id' => 53)),
				privacy_gift_test_recipient(array('id' => 532, 'order_id' => 53, 'address_1' => 'Başka Cad. 9')),
			),
			'order_items' => array(
				array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'quantity' => 1),
				array('id' => 2, 'order_id' => 51, 'ship_to_id' => 512, 'quantity' => 1),
				array('id' => 3, 'order_id' => 52, 'ship_to_id' => 521, 'quantity' => 1),
				array('id' => 4, 'order_id' => 53, 'ship_to_id' => 531, 'quantity' => 1),
			),
			'shipping_tracking_numbers' => array(
				array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'number' => 'A1', 'status' => 'delivered', 'shipped_at' => 10, 'delivered_at' => 20, 'status_at' => 20),
				array('id' => 2, 'order_id' => 51, 'ship_to_id' => 512, 'number' => 'A2', 'status' => 'delivered', 'shipped_at' => 10, 'delivered_at' => 20, 'status_at' => 20),
				array('id' => 3, 'order_id' => 52, 'ship_to_id' => 521, 'number' => 'A3', 'status' => 'in_transit', 'shipped_at' => 10, 'status_at' => 10),
			),
			'shipment_labels' => array(
				array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'label_file' => 'a.pdf'),
				array('id' => 2, 'order_id' => 51, 'ship_to_id' => 512, 'label_file' => 'b.pdf'),
			),
			'erp_waybills' => array(
				array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'account_title' => 'Bora Alıcı', 'account_address' => 'Alıcı Cad. 1', 'ship_to_title' => 'Defne Örnek', 'ship_to_address' => 'Çınar Sok. No: 5 D: 3', 'ship_to_city' => 'Kadıköy'),
				array('id' => 2, 'order_id' => 51, 'ship_to_id' => 512, 'account_title' => 'Bora Alıcı', 'ship_to_title' => 'Ada Deniz', 'ship_to_address' => 'Çınar Sok. No: 5 D: 3'),
				array('id' => 3, 'order_id' => 53, 'ship_to_id' => 0, 'account_title' => 'Bora Alıcı', 'ship_to_title' => 'DEFNE ÖRNEK', 'ship_to_address' => 'Çınar Sok. No: 5 D: 3', 'notes' => 'Zil: Defne Örnek'),
			),
			'form_data' => array(
				array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'data' => 'Zil: Örnek'),
				array('id' => 2, 'order_id' => 51, 'ship_to_id' => 512, 'data' => 'Zil: Deniz'),
				array('id' => 3, 'order_id' => 51, 'ship_to_id' => 0, 'data' => 'Bora'),
			),
			'order_documents' => array(array('id' => 1, 'order_id' => 51), array('id' => 2, 'order_id' => 90)),
			'files' => array(array('id' => 1, 'erp_doc_type' => 'waybill', 'erp_doc_id' => 1), array('id' => 2, 'erp_doc_type' => 'invoice', 'erp_doc_id' => 1)),
		),
	);
}

function test_privacy_gift_nothing_ticked_changes_nothing()
{
	$out = privacy_gift_test_run(privacy_gift_test_orders());

	pg_assert_same(array(511 => 'arrived', 521 => 'on_way', 531 => 'cancelled'), $out['states'], 'their own order and the name alone are not among them');
	pg_assert_same(array(), $out['done'], 'nothing written');
	pg_assert_same('Defne', $out['now']['ship_tos'][511]['first_name'], 'the recipient stays');
}

function test_privacy_gift_the_ticked_one_of_two_changes()
{
	$out = privacy_gift_test_run(array('ticked' => array(511)) + privacy_gift_test_orders());
	$now = $out['now'];

	pg_assert_same(array('shipment_labels' => 1, 'erp_waybills' => 1, 'form_data' => 1, 'ship_tos' => 1), $out['done'], 'what was written');

	foreach (pg_privacy_erase_tables()['ship_tos']['fields'] as $column => $value) {
		pg_assert_same(($value === '{name}') ? 'Deleted customer' : $value, $now['ship_tos'][511][$column], 'as on the person\'s own order: ' . $column);
	}

	pg_assert_same('TR', $now['ship_tos'][511]['country'], 'the country stays for the tax reports');
	pg_assert_same('Ada', $now['ship_tos'][512]['first_name'], 'the other recipient stays');
	pg_assert_same('Çınar Sok. No: 5 D: 3', $now['ship_tos'][512]['address_1'], 'with the address');
	pg_assert_same(array('', 'b.pdf'), array($now['shipment_labels'][1]['label_file'], $now['shipment_labels'][2]['label_file']), 'the label of the one');
	pg_assert_same(1, count($out['files']), 'its file goes too');
	pg_assert_same(array(2, 3), array_keys($now['form_data']), 'the answers about the delivery to them');
	pg_assert_same('Deleted customer', $now['erp_waybills'][1]['ship_to_title'], 'the delivery note\'s recipient');
	pg_assert_same('', $now['erp_waybills'][1]['ship_to_address'], 'and address');
	pg_assert_same('Ada Deniz', $now['erp_waybills'][2]['ship_to_title'], 'the other note stays');
	pg_assert_same('Bora Alıcı', $now['erp_waybills'][1]['account_title'], 'the buyer stays on the note');
	pg_assert_same('Alıcı Cad. 1', $now['erp_waybills'][1]['account_address'], 'with the address');
	pg_assert_same(array('Bora', 'Alıcı Cad. 1', '0533 000 00 01', 'Kapıya bırakın'), array($now['orders'][51]['billing_first_name'], $now['orders'][51]['billing_address_1'], $now['orders'][51]['billing_phone_number'], $now['orders'][51]['special_instructions']), 'and on the order');
	pg_assert_same(array(521, 531), $out['again'], 'a second search finds the others alone');
}

function test_privacy_gift_on_its_way_is_not_changed()
{
	$out = privacy_gift_test_run(array('ticked' => array(521)) + privacy_gift_test_orders());

	pg_assert_same(array(), $out['chosen'], 'not taken though its id was sent');
	pg_assert_same('Defne', $out['now']['ship_tos'][521]['first_name'], 'the recipient stays');
}

function test_privacy_gift_an_unknown_id_changes_nothing()
{
	$out = privacy_gift_test_run(array('ticked' => array(511, 512)) + privacy_gift_test_orders());

	pg_assert_same(array(512), $out['refused'], 'somebody else\'s row');
	pg_assert_same('Defne', $out['now']['ship_tos'][511]['first_name'], 'nor the one that matches');
}

// A note written before notes had an address of their own.
function test_privacy_gift_a_note_of_the_whole_order()
{
	$out = privacy_gift_test_run(array('ticked' => array(531)) + privacy_gift_test_orders());

	pg_assert_same('Deleted customer', $out['now']['erp_waybills'][3]['ship_to_title'], 'named by the recipient');
	pg_assert_same('Zil: Defne Örnek', $out['now']['erp_waybills'][3]['notes'], 'what was typed stays');
	pg_assert_same(array('contracts' => array(51), 'waybills' => array(1, 3)), $out['papers'], 'what is kept is listed');
}

// The erasure's own checks come first, and the choice is read before any
// record is written.
function test_privacy_gift_stands_behind_the_erasures_checks()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php'));
	preg_match('/^function pg_privacy_erase\(.*?^\}$/ms', $source, $match);
	$allowed = strpos($match[0], 'pg_privacy_export_allowed(');
	$read = strpos($match[0], 'pg_privacy_gifts(');
	$refused = strpos($match[0], "['refused']");
	$write = strpos($match[0], 'pg_privacy_gift_write(');
	$run = strpos($match[0], 'pg_privacy_erase_run($scope, true)');

	pg_assert_true(($allowed > 0) && ($allowed < $read) && ($read < $refused) && ($refused < $write) && ($write < $run), 'the right, the matches, the refusal, the recipients, the records that name the person');

	foreach (array('privacy_erase.php', 'privacy_export.php') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_true(strpos($source, "validate_area_access(\$user, 'manager')") < strpos($source, 'pg_privacy_gift'), $screen);
		pg_assert_same(0, preg_match('/pg_privacy_gift_(write|find)\(/', $source), $screen . ' writes nothing by itself');
	}
}

// An erasure that is finished later keeps the recipients of its first run:
// one is replaced and counted once, and those that stay are named by every
// line.
function test_privacy_gift_recipients_of_an_erasure_finished_later()
{
	$row = function ($order) { return array('order_id' => $order, 'by' => array('phone' => true, 'address' => false)); };
	$kept = pg_privacy_gift_kept(array(), array('rows' => array(11 => $row(1), 12 => $row(2), 13 => $row(3)), 'chosen' => array(11)));
	pg_assert_same(array(11), pg_privacy_gift_kept_ids($kept, 'chosen'));

	// The write failed: said as staying, and still to be done.
	pg_assert_same(array('gift_recipients' => array('rows' => 3, 'ids' => '1,2,3')), pg_privacy_gift_entry($kept));

	// The next run finds one of them no more, and one is ticked now.
	$kept = pg_privacy_gift_kept(json_decode(json_encode($kept), true), array('rows' => array(11 => $row(1), 12 => $row(2)), 'chosen' => array(12)));
	pg_assert_same(array(11, 12), pg_privacy_gift_kept_ids($kept, 'chosen'), 'the tick of the first run holds');
	$kept = pg_privacy_gift_kept_mark($kept, 'chosen', 'replaced');
	pg_assert_same(array('gift_recipients_replaced' => array('rows' => 2, 'ids' => '1,2'), 'gift_recipients' => array('rows' => 1, 'ids' => '3')), pg_privacy_gift_entry($kept));

	$kept = pg_privacy_gift_kept_mark($kept, 'replaced', 'told');
	pg_assert_same(array('gift_recipients' => array('rows' => 1, 'ids' => '3')), pg_privacy_gift_entry($kept), 'counted once');
	pg_assert_same($kept, pg_privacy_gift_kept($kept, array('rows' => array(11 => $row(1)), 'chosen' => array(11))), 'a replaced one is not taken again');
}
