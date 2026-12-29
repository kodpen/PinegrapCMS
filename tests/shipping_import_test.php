<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/shipping_import.php: reading the tracking-number CSV
 * (delimiter, header, byte order mark, blank lines, the row limit), the row
 * check, the list an address is sent (its own numbers plus the new ones,
 * since update_order() replaces the list), and the bulk "mark shipped"
 * request and its skip rule. The writes themselves go through update_order()
 * and are checked on a sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');

// A CSV string as an open stream, the way the screen hands over the upload.
function shipping_import_test_stream($text)
{
	$handle = fopen('php://memory', 'w+');
	fwrite($handle, $text);
	rewind($handle);

	return $handle;
}

// A comma, a semicolon (Excel in a Turkish locale) or a tab separates columns.
function test_shipping_import_delimiter()
{
	pg_assert_same(',', pg_shipping_import_delimiter('order_number,number,carrier'));
	pg_assert_same(';', pg_shipping_import_delimiter('order_number;number;carrier'));
	pg_assert_same("\t", pg_shipping_import_delimiter("1001\t123456789\taras"));
	pg_assert_same(',', pg_shipping_import_delimiter('1001'));
}

// The header row is skipped, the byte order mark removed, blank lines ignored
// and every cell trimmed; line numbers count the file's own lines.
function test_shipping_import_read_rows()
{
	$handle = shipping_import_test_stream("\xEF\xBB\xBFOrder_Number,number,carrier\n 1001 , 123456789 ,Aras Kargo\n\n1002,1Z999AA10123456784\n");

	$read = pg_shipping_import_read($handle, 100);

	pg_assert_false($read['more']);
	pg_assert_same(2, count($read['rows']));
	pg_assert_same(array('line' => 2, 'order_number' => '1001', 'number' => '123456789', 'carrier' => 'Aras Kargo'), $read['rows'][0]);
	pg_assert_same(array('line' => 4, 'order_number' => '1002', 'number' => '1Z999AA10123456784', 'carrier' => ''), $read['rows'][1]);
}

// A file without a header starts on its first line; semicolons work too.
function test_shipping_import_read_without_header()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("1001;555666777;mng\r\n"), 100);

	pg_assert_same(1, count($read['rows']));
	pg_assert_same(1, $read['rows'][0]['line']);
	pg_assert_same('mng', $read['rows'][0]['carrier']);
}

// Past the limit reading stops and says there was more.
function test_shipping_import_read_limit()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("1,111111\n2,222222\n3,333333\n"), 2);

	pg_assert_true($read['more']);
	pg_assert_same(2, count($read['rows']));
}

// A row needs an order number and a tracking number; a named carrier must be
// one the store knows. A number of the wrong shape is not refused here.
function test_shipping_import_row_error()
{
	$row = array('line' => 1, 'order_number' => '1001', 'number' => '123456789', 'carrier' => '');

	pg_assert_same('', pg_shipping_import_row_error($row));
	pg_assert_same('', pg_shipping_import_row_error(array('carrier' => 'Yurtiçi Kargo') + $row));
	pg_assert_same('', pg_shipping_import_row_error(array('number' => 'x') + $row));
	pg_assert_true(pg_shipping_import_row_error(array('order_number' => '') + $row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('number' => '') + $row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('number' => str_repeat('9', 101)) + $row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('carrier' => 'No Such Courier') + $row) !== '');
}

// The address keeps the numbers it has (plain, so each row keeps its own
// carrier) and gains the new ones; one it already has, or one an earlier row
// of the file added, is not added twice.
function test_shipping_import_entries()
{
	$rows = array(
		array('line' => 2, 'order_number' => '1001', 'number' => '222', 'carrier' => 'aras'),
		array('line' => 3, 'order_number' => '1001', 'number' => 'ab-1', 'carrier' => ''),
		array('line' => 4, 'order_number' => '1001', 'number' => '333', 'carrier' => ''),
		array('line' => 5, 'order_number' => '1001', 'number' => '333', 'carrier' => 'mng'),
	);

	$out = pg_shipping_import_entries(array('111', 'AB-1'), $rows);

	pg_assert_same(array('111', 'AB-1', array('number' => '222', 'carrier' => 'aras'), '333'), $out['entries']);
	pg_assert_same(array(2 => 'add', 3 => 'present', 4 => 'add', 5 => 'present'), $out['status']);
}

// An order number is digits only: orders.order_number is a number column, so
// MySQL would match '10045-1' or '10045abc' to order 10045 by its prefix, and
// a UTF-16 file's cells would read as one-digit numbers.
function test_shipping_import_row_error_order_number_digits_only()
{
	$row = array('line' => 1, 'order_number' => '10045', 'number' => '123456789', 'carrier' => '');

	pg_assert_same('', pg_shipping_import_row_error($row));

	foreach (array('10045-1', '10045abc', "1\0", '1 0045', '+10045', '1.5', '#10045', str_repeat('9', 19)) as $order_number) {
		pg_assert_true(pg_shipping_import_row_error(array('order_number' => $order_number) + $row) !== '', $order_number);
	}
}

// A UTF-16 export's cells carry NUL bytes; no row of it passes the check.
function test_shipping_import_utf16_rows_refused()
{
	$text = mb_convert_encoding("1001,123456789,aras\n1002,987654321,mng\n", 'UTF-16LE', 'UTF-8');

	$read = pg_shipping_import_read(shipping_import_test_stream("\xFF\xFE" . $text), 100);

	pg_assert_true(count($read['rows']) > 0);

	foreach ($read['rows'] as $row) {
		pg_assert_true(pg_shipping_import_row_error($row) !== '', 'line ' . $row['line']);
	}
}

// The bulk mark tells the customer, dates the address today, sends its
// delivery date back unchanged (update_order() writes the two together) and
// ships every line in full, with no tracking numbers, so the list on the
// address is not touched.
function test_shipping_bulk_mark_recipient()
{
	$request = pg_shipping_bulk_mark_recipient(
		array('id' => '7', 'ship_date' => '2026-01-01', 'delivery_date' => '2026-01-05'),
		array(array('id' => '31', 'quantity' => '3', 'shipped_quantity' => '1'), array('id' => '32', 'quantity' => '1', 'shipped_quantity' => '0')),
		'2026-10-26');

	pg_assert_same(array(
		'id'            => 7,
		'shipped'       => true,
		'ship_date'     => '2026-10-26',
		'delivery_date' => '2026-01-05',
		'items'         => array(
			array('id' => 31, 'shipped_quantity' => 3),
			array('id' => 32, 'shipped_quantity' => 1),
		),
	), $request);
	pg_assert_false(array_key_exists('tracking_numbers', $request));
}

// Whether any line still has something to ship.
function test_shipping_bulk_mark_left()
{
	pg_assert_true(pg_shipping_bulk_mark_left(array(array('quantity' => '2', 'shipped_quantity' => '1'))));
	pg_assert_false(pg_shipping_bulk_mark_left(array(array('quantity' => '2', 'shipped_quantity' => '2'))));
	pg_assert_false(pg_shipping_bulk_mark_left(array()));
}

// Which orders the bulk mark leaves alone, and why: a marked order has its
// lines shipped in full, so a second click skips it instead of mailing again.
function test_shipping_bulk_mark_skip()
{
	pg_assert_same('', pg_shipping_bulk_mark_skip('complete', 1, false, true));
	pg_assert_same('', pg_shipping_bulk_mark_skip('exported', 2, false, true));
	pg_assert_same('cancelled', pg_shipping_bulk_mark_skip('cancelled', 1, false, true));
	pg_assert_same('incomplete', pg_shipping_bulk_mark_skip('incomplete', 1, false, true));
	pg_assert_same('no_address', pg_shipping_bulk_mark_skip('complete', 0, false, true));
	pg_assert_same('shipped', pg_shipping_bulk_mark_skip('complete', 1, true, true));
	pg_assert_same('shipped_in_full', pg_shipping_bulk_mark_skip('complete', 1, false, false));
}

// update_order() keeps the shop's shipped and delivered mails, text message
// and review request from a marketplace order's buyer whatever the caller
// asks: the bulk paths send 'shipped' true. Pinned in the source, since the function needs a database.
function test_update_order_does_not_mail_marketplace_buyer()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("'type'", $source);
	pg_assert_contains('$mails_customer = pg_order_cancellation_mails_customer($order);', $source);
	pg_assert_contains("if (!empty(\$order['shipped']) && \$mails_customer) {", $source);
	pg_assert_contains("if (\$mails_customer && !empty(\$shipped_recipient['shipped'])", $source);
	pg_assert_contains("'notify' => \$mails_customer && ", $source);
	pg_assert_false(pg_order_cancellation_mails_customer(array('type' => 'marketplace')));
	pg_assert_true(pg_order_cancellation_mails_customer(array('type' => 'online')));
}

// Excel in a Turkish locale saves its CSV in Windows-1254: the cells are read
// as UTF-8, so 'Yurtiçi Kargo' is a carrier the store knows and is shown.
function test_shipping_import_read_windows_1254()
{
	$text = "order_number;number;carrier\n1203;PGTEST3;Yurti\xE7i Kargo\n1204;PGTEST4;S\xFCrat Kargo\n";

	$read = pg_shipping_import_read(shipping_import_test_stream($text), 100);

	pg_assert_same('Yurtiçi Kargo', $read['rows'][0]['carrier']);
	pg_assert_same('Sürat Kargo', $read['rows'][1]['carrier']);
	pg_assert_same('', pg_shipping_import_row_error($read['rows'][0]));
	pg_assert_same('', pg_shipping_import_row_error($read['rows'][1]));

	// A UTF-8 file is left as it is.
	$read = pg_shipping_import_read(shipping_import_test_stream("1203,PGTEST3,Yurtiçi Kargo\n"), 100);
	pg_assert_same('Yurtiçi Kargo', $read['rows'][0]['carrier']);
}

// The order screen keeps an address's numbers in one comma-separated field,
// so a number with a comma in it would be split into two parcels there.
function test_shipping_import_row_error_comma()
{
	$row = array('line' => 1, 'order_number' => '1203', 'number' => 'pg-test, virgüllü', 'carrier' => '');

	pg_assert_same(pg_tracking_number_refusal('1234,5678'), pg_shipping_import_row_error($row));
	pg_assert_true(pg_tracking_number_refusal('1234,5678') !== '');
	pg_assert_same('', pg_tracking_number_refusal('1Z999AA10123456784'));
}

// The result keeps the switch as it was posted: off stays off, so the next
// part of a long list does not mail its customers by surprise.
function test_shipping_import_notify_switch_kept()
{
	$src = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/import_shipments.php');

	pg_assert_true(strpos($src, 'id="notify" value="1" class="" checked>') === false, 'switch is not always on');
	pg_assert_contains('$notify_checked', $src);
}

// The rows pg_shipping_import_read_file() reads from $bytes saved as a file,
// the way the screen hands over the upload.
function shipping_import_test_file_rows($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgship');
	file_put_contents($path, $bytes);
	$read = pg_shipping_import_read_file($path, 100);
	unlink($path);

	return $read;
}

// Excel's "CSV UTF-8" with every cell quoted: the byte order mark is stepped
// over before the first cell is read, so the quoted heading is the header and
// not a refused row (#9137).
function test_shipping_import_read_bom_and_quoted_headings()
{
	$bytes = "\xEF\xBB\xBF\"order_number\",\"number\",\"carrier\"\r\n\"1217\",\"PGTESTORD0010\",\"\"\r\n";

	foreach (array('file' => shipping_import_test_file_rows($bytes), 'stream' => pg_shipping_import_read(shipping_import_test_stream($bytes), 100)) as $how => $read) {
		pg_assert_same(1, count($read['rows']), $how . ': the header is not a row');
		pg_assert_same(array('line' => 2, 'order_number' => '1217', 'number' => 'PGTESTORD0010', 'carrier' => ''), $read['rows'][0], $how);
	}
}

// A file whose line breaks are a lone CR (classic Mac, some carrier and till
// exports) reads one row per line instead of one row in all (#9137).
function test_shipping_import_read_cr_only_file()
{
	$read = shipping_import_test_file_rows("order_number,number,carrier\r1217,PGTESTORD0011,\r1218,PGTESTORD0012,aras\r");

	pg_assert_false($read['more']);
	pg_assert_same(2, count($read['rows']));
	pg_assert_same(array('line' => 2, 'order_number' => '1217', 'number' => 'PGTESTORD0011', 'carrier' => ''), $read['rows'][0]);
	pg_assert_same(array('line' => 3, 'order_number' => '1218', 'number' => 'PGTESTORD0012', 'carrier' => 'aras'), $read['rows'][1]);
}

// A file that cannot be opened reads as no file at all.
function test_shipping_import_read_file_missing()
{
	pg_assert_same(null, @pg_shipping_import_read_file(sys_get_temp_dir() . '/pg-no-such-file-' . mt_rand() . '.csv', 100));
}

// Separators inside quoted headings are not counted: a semicolon file whose
// headings hold commas is still a semicolon file.
function test_shipping_import_delimiter_leaves_quoted_headings_out()
{
	pg_assert_same(';', pg_shipping_import_delimiter('"Sipariş, no";"Takip, no";"Kargo, firma"'));

	$read = pg_shipping_import_read(shipping_import_test_stream("\"Sipariş, no\";\"Takip, no\";\"Kargo, firma\"\n1203;PGTEST3;aras\n"), 100);

	pg_assert_same('1203', $read['rows'][1]['order_number'], 'read with the semicolon');
}

// A quoted cell may hold a line break: the next row is named by the file line
// it starts on.
function test_shipping_import_read_counts_lines_inside_quotes()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("1203,PGTEST3,\"aras\nkargo\"\n1204,PGTEST4,\n"), 100);

	pg_assert_same(1, $read['rows'][0]['line']);
	pg_assert_same(3, $read['rows'][1]['line']);
}

// The orders export guards a tracking number that starts like a formula; read
// back, the cell is the number as it was.
function test_shipping_import_read_takes_the_export_guard_off()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("1203,'-PG12345,\n1204,'quoted,\n"), 100);

	pg_assert_same('-PG12345', $read['rows'][0]['number']);
	pg_assert_same("'quoted", $read['rows'][1]['number'], 'an apostrophe before plain text stays');
}

// Rows are grouped by the order they name, not by how the number is
// written: '010045' and '10045' are the same order (the column is a number),
// so both go into one update_order() call and the customer gets one e-mail.
function test_shipping_import_orders_group_leading_zeros()
{
	$rows = array(
		array('line' => 2, 'order_number' => '10045', 'number' => '111', 'carrier' => ''),
		array('line' => 3, 'order_number' => '010045', 'number' => '222', 'carrier' => ''),
		array('line' => 4, 'order_number' => '0', 'number' => '333', 'carrier' => ''),
		array('line' => 5, 'order_number' => '000', 'number' => '444', 'carrier' => ''),
		array('line' => 6, 'order_number' => '10046', 'number' => '555', 'carrier' => ''),
	);

	$orders = pg_shipping_import_orders($rows);

	pg_assert_same(array('10045', '0', '10046'), array_map('strval', array_keys($orders)));
	pg_assert_same(array(2, 3), array_column($orders['10045'], 'line'));
	pg_assert_same(array(4, 5), array_column($orders['0'], 'line'));
	pg_assert_same(array(6), array_column($orders['10046'], 'line'));
}

// The bulk mark sends only the addresses that still have a line to ship: an
// address shipped in full before keeps its ship date and is not named in the
// shipping e-mail again, the same rule "Mark as shipped" on the order screen
// keeps for each card.
function test_shipping_bulk_mark_request_leaves_shipped_address()
{
	$recipients = array(
		array('id' => '7', 'ship_date' => '2026-11-20', 'delivery_date' => '0000-00-00'),
		array('id' => '8', 'ship_date' => '0000-00-00', 'delivery_date' => '0000-00-00'),
	);
	$items = array(
		7 => array(array('id' => '31', 'quantity' => '2', 'shipped_quantity' => '2')),
		8 => array(array('id' => '32', 'quantity' => '1', 'shipped_quantity' => '0')),
	);

	$request = pg_shipping_bulk_mark_request($recipients, $items, '2026-12-04');

	pg_assert_same(1, count($request));
	pg_assert_same(8, $request[0]['id']);
	pg_assert_same('2026-12-04', $request[0]['ship_date']);
	pg_assert_same(array(array('id' => 32, 'shipped_quantity' => 1)), $request[0]['items']);

	// Both still to ship: both are sent.
	$items[7][0]['shipped_quantity'] = '1';
	pg_assert_same(array(7, 8), array_column(pg_shipping_bulk_mark_request($recipients, $items, '2026-12-04'), 'id'));
}

// A row that adds a number carries the lines the parcel counts as sent
// (pg_shipping_sent_items()), so the order leaves the Unshipped filter. An
// address without a ship date gets today's, with its
// delivery date sent back unchanged; one with a ship date keeps it.
function test_shipping_import_request()
{
	$items = array(
		array('id' => 41, 'shipped_quantity' => 2),
		array('id' => 42, 'shipped_quantity' => 5),
	);

	pg_assert_same(array(
		'id'               => 9,
		'shipped'          => true,
		'tracking_numbers' => array('A1', array('number' => 'B2', 'carrier' => 'aras')),
		'items'            => array(
			array('id' => 41, 'shipped_quantity' => 2),
			array('id' => 42, 'shipped_quantity' => 5),
		),
		'ship_date'        => '2026-12-05',
		'delivery_date'    => '2026-12-09',
	), pg_shipping_import_request(
		array('id' => '9', 'ship_date' => '0000-00-00', 'delivery_date' => '2026-12-09'),
		array('A1', array('number' => 'B2', 'carrier' => 'aras')),
		$items, true, '2026-12-05'));

	$kept = pg_shipping_import_request(
		array('id' => '9', 'ship_date' => '2026-12-01', 'delivery_date' => ''),
		array('A1'), $items, false, '2026-12-05');

	pg_assert_false($kept['shipped']);
	pg_assert_false(array_key_exists('ship_date', $kept));
	pg_assert_false(array_key_exists('delivery_date', $kept));
	pg_assert_same(array(
		array('id' => 41, 'shipped_quantity' => 2),
		array('id' => 42, 'shipped_quantity' => 5),
	), $kept['items']);
}

// A cell copied from a web page or a carrier's portal can carry a no-break or
// zero-width space at its edges; it is cut like an ordinary space, so the
// number is not stored as a second parcel with a broken tracking link.
function test_shipping_import_read_trims_invisible_spaces()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("1001\xC2\xA0,\xE2\x80\x8B123456789\xC2\xA0,aras\xE2\x80\xAF\n"), 100);

	pg_assert_same(1, count($read['rows']));
	pg_assert_same('1001', $read['rows'][0]['order_number']);
	pg_assert_same('123456789', $read['rows'][0]['number']);
	pg_assert_same('aras', $read['rows'][0]['carrier']);
}

// A header row after blank lines is still the header, not a refused row.
function test_shipping_import_read_header_after_blank_lines()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("\n\norder_number,number\n1001,123456789\n"), 100);

	pg_assert_same(1, count($read['rows']));
	pg_assert_same('1001', $read['rows'][0]['order_number']);
	pg_assert_same(4, $read['rows'][0]['line']);
}

// Order number 0 is no order: carts and number-less rows hold it, so it would
// reach another customer's order.
function test_shipping_import_row_error_zero_order_number()
{
	$row = array('line' => 1, 'order_number' => '0', 'number' => '123456789', 'carrier' => '');

	pg_assert_true(pg_shipping_import_row_error($row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('order_number' => '000') + $row) !== '');
	pg_assert_same('', pg_shipping_import_row_error(array('order_number' => '010045') + $row));
}

// A long number Excel saved in scientific notation has lost its digits.
function test_shipping_import_row_error_scientific_notation()
{
	$row = array('line' => 1, 'order_number' => '1001', 'number' => '1.23457E+11', 'carrier' => '');

	pg_assert_true(pg_shipping_import_row_error($row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('number' => '1,23457E+11') + $row) !== '');
	pg_assert_true(pg_shipping_import_row_error(array('number' => '9E+15') + $row) !== '');
	pg_assert_same('', pg_shipping_import_row_error(array('number' => '1Z999E10') + $row));
	pg_assert_same('', pg_shipping_import_row_error(array('number' => 'RE123456785TR') + $row));
}

// A number the address has, written with spaces or none, is the same parcel.
function test_shipping_import_entries_ignore_spaces()
{
	$rows = array(
		array('line' => 2, 'order_number' => '1001', 'number' => '1Z 999 AA1', 'carrier' => ''),
		array('line' => 3, 'order_number' => '1001', 'number' => '7770 1234', 'carrier' => ''),
		array('line' => 4, 'order_number' => '1001', 'number' => '77701234', 'carrier' => ''),
	);

	$out = pg_shipping_import_entries(array('1z999aa1'), $rows);

	pg_assert_same(array('1z999aa1', '7770 1234'), $out['entries']);
	pg_assert_same(array(2 => 'present', 3 => 'add', 4 => 'present'), $out['status']);
}

// A backslash at the end of a cell, or before a quote in it, stays in its
// cell: the next cells and rows used to run into it.
function test_shipping_import_read_keeps_a_backslash_before_a_quote()
{
	$read = pg_shipping_import_read(shipping_import_test_stream("order_number,number,carrier\n\"1001\",\"TR\\\",\"DHL\"\n1002,\"A\\\"\"B\",UPS\n1003,X3,PTT\n"), 10);

	pg_assert_same(array(
		array('line' => 2, 'order_number' => '1001', 'number' => 'TR\\', 'carrier' => 'DHL'),
		array('line' => 3, 'order_number' => '1002', 'number' => 'A\\"B', 'carrier' => 'UPS'),
		array('line' => 4, 'order_number' => '1003', 'number' => 'X3', 'carrier' => 'PTT'),
	), $read['rows']);
}
