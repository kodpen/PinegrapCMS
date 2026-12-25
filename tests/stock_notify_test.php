<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/stock_notify.php and stock_notify.php: when a product
 * can be asked for and when it is back, the address a request keeps, the
 * answer a request gets, which announcements wake the sender, the notice's
 * link and words, the trim, and the places outside the module that know the
 * requests (the announcers, the general job, account and product deletion,
 * the personal data export, the endpoint's order of checks).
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

// A product row as the module reads it.
function stock_notify_test_row($enabled, $inventory, $quantity, $backorder = 0)
{
	return array(
		'enabled'            => (string) $enabled,
		'inventory'          => (string) $inventory,
		'inventory_quantity' => (string) $quantity,
		'backorder'          => (string) $backorder,
	);
}

// Only a product the visitor cannot buy for want of stock can be asked for.
function test_stock_notify_product_out()
{
	pg_assert_true(pg_stock_notify_product_out(stock_notify_test_row(1, 1, 0)), 'tracked, none left');
	pg_assert_true(pg_stock_notify_product_out(stock_notify_test_row(1, 1, -2)), 'tracked, below zero');
	pg_assert_false(pg_stock_notify_product_out(stock_notify_test_row(1, 1, 0, 1)), 'back order: it can be bought');
	pg_assert_false(pg_stock_notify_product_out(stock_notify_test_row(1, 1, 3)), 'in stock');
	pg_assert_false(pg_stock_notify_product_out(stock_notify_test_row(1, 0, 0)), 'not tracked: never out');
	pg_assert_false(pg_stock_notify_product_out(stock_notify_test_row(0, 1, 0)), 'switched off');
	pg_assert_false(pg_stock_notify_product_out(null), 'no product');
	pg_assert_false(pg_stock_notify_product_out(array()), 'an empty row');
}

// A product is back when the catalog shows it and it can be bought from stock.
function test_stock_notify_product_back()
{
	pg_assert_true(pg_stock_notify_product_back(stock_notify_test_row(1, 1, 2)), 'tracked, in stock');
	pg_assert_true(pg_stock_notify_product_back(stock_notify_test_row(1, 0, 0)), 'tracking switched off');
	pg_assert_false(pg_stock_notify_product_back(stock_notify_test_row(1, 1, 0)), 'still none left');
	pg_assert_false(pg_stock_notify_product_back(stock_notify_test_row(1, 1, 0, 1)), 'back order is not stock');
	pg_assert_false(pg_stock_notify_product_back(stock_notify_test_row(0, 1, 5)), 'switched off');
	pg_assert_false(pg_stock_notify_product_back(null), 'no product');
}

// The address a request keeps: trimmed, valid, within the column.
function test_stock_notify_email()
{
	pg_assert_same('ayse@example.com', pg_stock_notify_email('  ayse@example.com '), 'trimmed');
	pg_assert_same('', pg_stock_notify_email('ayse@'), 'not an address');
	pg_assert_same('', pg_stock_notify_email(''), 'empty');
	pg_assert_same('', pg_stock_notify_email(array('ayse@example.com')), 'an array');
	pg_assert_same('', pg_stock_notify_email(null), 'null');
	pg_assert_same('', pg_stock_notify_email(str_repeat('a', 89) . '@example.com'), '101 characters: over VARCHAR(100)');
	pg_assert_same(str_repeat('a', 88) . '@example.com', pg_stock_notify_email(str_repeat('a', 88) . '@example.com'), '100 characters');
	pg_assert_same('', pg_stock_notify_email("ayse@example.com\nBcc: x@example.com"), 'a header line');
}

// What a request comes to, checked in this order.
function test_stock_notify_request_status()
{
	$out = stock_notify_test_row(1, 1, 0);

	pg_assert_same('unavailable', pg_stock_notify_request_status(false, 'a@example.com', $out, false, 0), 'no table yet');
	pg_assert_same('email', pg_stock_notify_request_status(true, '', $out, false, 0), 'no address');
	pg_assert_same('product', pg_stock_notify_request_status(true, 'a@example.com', null, false, 0), 'no product');
	pg_assert_same('product', pg_stock_notify_request_status(true, 'a@example.com', stock_notify_test_row(0, 1, 0), false, 0), 'switched off');
	pg_assert_same('in_stock', pg_stock_notify_request_status(true, 'a@example.com', stock_notify_test_row(1, 1, 4), false, 0), 'it can be bought now');
	pg_assert_same('in_stock', pg_stock_notify_request_status(true, 'a@example.com', stock_notify_test_row(1, 1, 0, 1), false, 0), 'back order');
	pg_assert_same('already', pg_stock_notify_request_status(true, 'a@example.com', $out, true, 0), 'asked before');
	pg_assert_same('already', pg_stock_notify_request_status(true, 'a@example.com', $out, true, PG_STOCK_NOTIFY_PENDING_LIMIT), 'asked before, at the limit');
	pg_assert_same('limit', pg_stock_notify_request_status(true, 'a@example.com', $out, false, PG_STOCK_NOTIFY_PENDING_LIMIT), 'too many waiting');
	pg_assert_same('added', pg_stock_notify_request_status(true, 'a@example.com', $out, false, PG_STOCK_NOTIFY_PENDING_LIMIT - 1), 'one below the limit');
	pg_assert_same('added', pg_stock_notify_request_status(true, 'a@example.com', $out, false, 0), 'first request');

	// A mobile number typed is held like the address: one waiting request per
	// product and PG_STOCK_NOTIFY_PENDING_LIMIT products, whatever address it
	// comes with, since each one kept is a paid text message later.
	$number = array('reachable' => true, 'already' => false, 'waiting' => 0);

	pg_assert_same('phone', pg_stock_notify_request_status(true, 'a@example.com', $out, false, 0, array('reachable' => false) + $number), 'a number no text reaches');
	pg_assert_same('email', pg_stock_notify_request_status(true, '', $out, false, 0, array('reachable' => false) + $number), 'the address first');
	pg_assert_same('added', pg_stock_notify_request_status(true, 'a@example.com', $out, false, 0, $number), 'a good number');
	pg_assert_same('added', pg_stock_notify_request_status(true, 'a@example.com', $out, false, 0, null), 'no number');
	pg_assert_same('already', pg_stock_notify_request_status(true, 'b@example.com', $out, false, 0, array('already' => true) + $number), 'the number waits for this product under another address');
	pg_assert_same('limit', pg_stock_notify_request_status(true, 'b@example.com', $out, false, 0, array('waiting' => PG_STOCK_NOTIFY_PENDING_LIMIT) + $number), 'the number waits for too many products');
	pg_assert_same('added', pg_stock_notify_request_status(true, 'b@example.com', $out, false, 0, array('waiting' => PG_STOCK_NOTIFY_PENDING_LIMIT - 1) + $number), 'the number one below the limit');
	pg_assert_same('in_stock', pg_stock_notify_request_status(true, 'b@example.com', stock_notify_test_row(1, 1, 4), false, 0, array('already' => true) + $number), 'a product in stock first');
}

// Every answer has a sentence for the visitor; a refusal is not a notice.
function test_stock_notify_status_message()
{
	foreach (array('added', 'already', 'in_stock', 'product', 'email', 'phone', 'limit', 'unavailable', 'nonsense') as $status) {
		$message = pg_stock_notify_status_message($status);
		pg_assert_true(is_string($message) && ($message !== ''), 'a sentence for ' . $status);
	}

	// The visitor is told that one message comes, and how.
	pg_assert_same(lang('We will send you one e-mail when this product is back in stock.'), pg_stock_notify_status_message('added'));
	pg_assert_same(lang('We will send you one text message when this product is back in stock.'), pg_stock_notify_status_message('added', true));

	pg_assert_true(pg_stock_notify_status_ok('added'), 'added is good news');
	pg_assert_true(pg_stock_notify_status_ok('already'), 'already is good news');
	pg_assert_false(pg_stock_notify_status_ok('in_stock'), 'in stock is not a request kept');
	pg_assert_false(pg_stock_notify_status_ok('limit'), 'limit');
	pg_assert_false(pg_stock_notify_status_ok(''), 'empty');
}

// Only an inventory.changed that leaves the product buyable wakes the sender.
function test_stock_notify_heard_product()
{
	pg_assert_same(12, pg_stock_notify_heard_product('inventory.changed', array('product_id' => 12, 'quantity' => 3, 'out_of_stock' => false)), 'back in stock');
	pg_assert_same(12, pg_stock_notify_heard_product('inventory.changed', array('product_id' => '12', 'quantity' => 0, 'out_of_stock' => false)), 'not tracked any more');
	pg_assert_same(0, pg_stock_notify_heard_product('inventory.changed', array('product_id' => 12, 'quantity' => 0, 'out_of_stock' => true)), 'still out');
	pg_assert_same(0, pg_stock_notify_heard_product('stock.low', array('product_id' => 12, 'quantity' => 1)), 'another event');
	pg_assert_same(0, pg_stock_notify_heard_product('inventory.changed', array('quantity' => 3, 'out_of_stock' => false)), 'no product');
	pg_assert_same(0, pg_stock_notify_heard_product('inventory.changed', array('product_id' => array(12), 'out_of_stock' => false)), 'not an id');
	pg_assert_same(0, pg_stock_notify_heard_product('inventory.changed', 'nope'), 'not a payload');
	pg_assert_same(12, pg_stock_notify_heard_product('inventory.changed', array('product_id' => 12, 'quantity' => 4, 'out_of_stock' => false, 'source' => 'checkout')), 'a sale may send the leftovers, by the queue');
	pg_assert_same(12, pg_stock_notify_heard_product('inventory.changed', array('product_id' => 12, 'quantity' => 4, 'out_of_stock' => false, 'source' => 'local_sale')), 'a local sale too');
	pg_assert_same(12, pg_stock_notify_heard_product('inventory.changed', array('product_id' => 12, 'quantity' => 4, 'out_of_stock' => false, 'source' => 'panel')), 'a product screen save');
}

// A sale (checkout, local sale) is told apart from a stock change.
function test_stock_notify_heard_sale()
{
	pg_assert_true(pg_stock_notify_heard_sale(array('source' => 'checkout')), 'checkout');
	pg_assert_true(pg_stock_notify_heard_sale(array('source' => 'local_sale')), 'local sale');
	pg_assert_false(pg_stock_notify_heard_sale(array('source' => 'panel')), 'a product screen save');
	pg_assert_false(pg_stock_notify_heard_sale(array()), 'no source');
	pg_assert_false(pg_stock_notify_heard_sale('nope'), 'not a payload');
}

// How the notices of one pass go out: a sale only writes to the queue and
// sends nothing in the request, so a checkout never waits on mail; a stock
// change sends PG_STOCK_NOTIFY_SEND_INLINE in the request when the job is
// not running; the general job's pass always queues.
function test_stock_notify_send_plan()
{
	pg_assert_same(array('queue' => true, 'limit' => PG_STOCK_NOTIFY_SEND_QUEUED), pg_stock_notify_send_plan('change', true), 'a change, the job runs');
	pg_assert_same(array('queue' => false, 'limit' => PG_STOCK_NOTIFY_SEND_INLINE), pg_stock_notify_send_plan('change', false), 'a change, no job: inline');
	pg_assert_same(array('queue' => true, 'limit' => PG_STOCK_NOTIFY_SEND_QUEUED), pg_stock_notify_send_plan('sale', true), 'a sale, the job runs: queued');
	pg_assert_same(array('queue' => true, 'limit' => 0), pg_stock_notify_send_plan('sale', false), 'a sale, no job: nothing, never inline');
	pg_assert_same(array('queue' => true, 'limit' => PG_STOCK_NOTIFY_SEND_QUEUED), pg_stock_notify_send_plan('job', false), 'the job pass queues');
	pg_assert_same(array('queue' => true, 'limit' => PG_STOCK_NOTIFY_SEND_QUEUED), pg_stock_notify_send_plan('job', true), 'the job pass queues');
	pg_assert_same(10, PG_STOCK_NOTIFY_SEND_INLINE, 'the inline cap stays 10');

	// The listener asks the plan before it reads anything: a sale on a site
	// whose job does not run costs no query.
	$heard = pg_test_function_source('pg_stock_notify_heard');
	$plan = strpos($heard, 'pg_stock_notify_send_plan(');
	$read = strpos($heard, 'db_value(');
	pg_assert_true(($plan !== false) && ($read !== false) && ($plan < $read), 'the plan comes before the read');
	pg_assert_contains('pg_stock_notify_heard_sale(', $heard, 'a sale is told apart');

	// The mail of a pass follows the plan's queue flag.
	pg_assert_contains("'queue'              => \$queued", pg_test_function_source('pg_stock_notify_send_rows'), 'the mail follows the plan');
}

// The general job's pass picks the waiting rows of products that are in
// stock now, oldest request first.
function test_stock_notify_pass_products_sql()
{
	$sql = pg_stock_notify_pass_products_sql(500);

	pg_assert_contains('(stock_notify.sent_at = 0)', $sql, 'waiting rows only');
	pg_assert_contains('(stock_notify.product_id > 0)', $sql, 'never an event\'s waiting list');
	pg_assert_contains('INNER JOIN products ON products.id = stock_notify.product_id', $sql, 'a product that still exists');
	pg_assert_contains("(products.enabled = '1')", $sql, 'shown in the catalog');
	pg_assert_contains("((products.inventory <> '1') OR (products.inventory_quantity > 0))", $sql, 'in stock, or untracked');
	pg_assert_contains('GROUP BY stock_notify.product_id', $sql, 'each product once');
	pg_assert_contains('ORDER BY MIN(stock_notify.id)', $sql, 'the oldest request first');
	pg_assert_contains('LIMIT 500', $sql, 'capped');
	pg_assert_contains('LIMIT 1', pg_stock_notify_pass_products_sql(0), 'never unlimited');
}

// The pass: at most its budget of rows a run, a product sold out again
// since the list was read is skipped.
function test_stock_notify_pass_run()
{
	$products = array(
		1 => stock_notify_test_row(1, 1, 5),
		2 => stock_notify_test_row(1, 1, 0),
		3 => stock_notify_test_row(1, 0, 0),
		4 => stock_notify_test_row(1, 1, 2),
	);
	$waiting = array(1 => 300, 2 => 50, 3 => 150, 4 => 400);
	$calls = array();

	$read = function ($id) use ($products) {
		return isset($products[$id]) ? $products[$id] : null;
	};
	$send = function ($id, $product, $limit) use ($waiting, &$calls) {
		$calls[] = array($id, $limit);
		$rows = min($limit, $waiting[$id]);

		return array('rows' => $rows, 'sent' => $rows);
	};

	$result = pg_stock_notify_pass_run(array(1, 2, 3, 4, 9), 500, $read, $send);

	pg_assert_same(array(array(1, 500), array(3, 200), array(4, 50)), $calls, 'product 2 sold out again, the cap spread over the rest');
	pg_assert_same(array('rows' => 500, 'sent' => 500), $result, 'the run took its cap');

	$calls = array();
	$result = pg_stock_notify_pass_run(array(1), 0, $read, $send);
	pg_assert_same(array(), $calls, 'no budget, no send');
	pg_assert_same(array('rows' => 0, 'sent' => 0), $result, 'nothing taken');

	$calls = array();
	pg_stock_notify_pass_run(array(9, 2), 500, $read, $send);
	pg_assert_same(array(), $calls, 'a deleted product and a sold-out one are skipped');
}

// The product's address on the site, as a mail carries it.
function test_stock_notify_url()
{
	pg_assert_same('https://shop.test/urun/blue-shirt', pg_stock_notify_url('https://shop.test/', 'urun', 'blue-shirt'), 'detail page and product');
	pg_assert_same('https://shop.test/sub/urun/blue%20shirt', pg_stock_notify_url('https://shop.test/sub', 'urun', 'blue shirt'), 'encoded');
	pg_assert_same('', pg_stock_notify_url('https://shop.test/', '', 'blue-shirt'), 'no detail page');
	pg_assert_same('', pg_stock_notify_url('https://shop.test/', 'urun', ' '), 'no address name');
}

// The notice: the product's name, a link when there is one, escaped.
function test_stock_notify_mail()
{
	$mail = pg_stock_notify_mail('Shirt <b>blue</b> & "red"', 'https://shop.test/urun/shirt?a=1&b=2');

	pg_assert_contains('Shirt <b>blue</b> & "red"', $mail['subject'], 'subject names the product as text');
	pg_assert_contains('Shirt &lt;b&gt;blue&lt;/b&gt; &amp; &quot;red&quot;', $mail['body'], 'body escapes the name');
	pg_assert_false(strpos($mail['body'], '<b>blue</b>') !== false, 'no markup from the name');
	pg_assert_contains('href="https://shop.test/urun/shirt?a=1&amp;b=2"', $mail['body'], 'the link, escaped');

	$plain = pg_stock_notify_mail('Shirt', '');

	pg_assert_false(strpos($plain['body'], '<a ') !== false, 'no link without an address');
	pg_assert_contains('Shirt', $plain['body'], 'still names the product');
	$broken = pg_stock_notify_mail("A\r\nBcc: x@example.com", '');

	pg_assert_false(strpbrk($broken['subject'], "\r\n") !== false, 'a line break in the name stays out of the subject');
}

// The trim removes notices sent a while ago and requests nobody answered in a
// year, in batches.
function test_stock_notify_trim_queries()
{
	$now = 1800000000;
	$queries = pg_stock_notify_trim_queries($now, 500);

	pg_assert_same(2, count($queries), 'two statements');
	pg_assert_contains("(sent_at > 0) AND (sent_at < '" . ($now - PG_STOCK_NOTIFY_KEEP_SENT) . "')", $queries[0], 'sent ones after their keep');
	pg_assert_contains("(sent_at = 0) AND (created_at < '" . ($now - PG_STOCK_NOTIFY_KEEP_WAITING) . "')", $queries[1], 'waiting ones after a year');

	foreach ($queries as $query) {
		pg_assert_contains('DELETE FROM stock_notify', $query, 'deletes');
		pg_assert_contains('LIMIT 500', $query, 'in batches');
	}

	pg_assert_true(PG_STOCK_NOTIFY_KEEP_WAITING >= 365 * 86400, 'a request waits at least a year');
}

// Deleting an account or a product takes its requests with it.
function test_stock_notify_forget_sql()
{
	pg_assert_same("DELETE FROM stock_notify WHERE user_id = '7'", pg_stock_notify_forget_sql('user_id', 7), 'an account');
	pg_assert_same("DELETE FROM stock_notify WHERE product_id = '9'", pg_stock_notify_forget_sql('product_id', '9'), 'a product');
	pg_assert_same('', pg_stock_notify_forget_sql('user_id', 0), 'a guest request is never taken by id 0');
	pg_assert_same('', pg_stock_notify_forget_sql('user_id', array(7)), 'not an id');
	pg_assert_same('', pg_stock_notify_forget_sql('email_address', 7), 'only the two columns');
}

// The sender claims a row before its mail, so two restocks at once mail once,
// and hands the mail to the queue.
function test_stock_notify_send_claims_before_mailing()
{
	$source = pg_test_function_source('pg_stock_notify_send_rows');

	$claim = strpos($source, 'AND (sent_at = 0)');
	$mail = strpos($source, 'email(');

	pg_assert_true($claim !== false, 'claims only an unsent row');
	pg_assert_true(($mail !== false) && ($claim < $mail), 'claims before mailing');
	pg_assert_contains('mysqli_affected_rows', $source, 'mails only the row it claimed');
	pg_assert_contains("'queue'", $source, 'queued when the job runs');
	pg_assert_contains('pg_stock_notify_product_back(', pg_test_function_source('pg_stock_notify_send'), 'reads the stock again first');
}

// A failure while listening must not break the write that announced.
function test_stock_notify_heard_never_breaks_the_writer()
{
	$source = pg_test_function_source('pg_stock_notify_heard');

	pg_assert_contains('pg_error_throws(true)', $source, 'a failed query throws');
	pg_assert_contains('catch (Throwable', $source, 'and is caught');
	pg_assert_contains('finally', $source, 'the old setting comes back');
}

// Every announcer of inventory.changed reaches the listener.
function test_stock_notify_heard_from_every_announcer()
{
	pg_assert_contains('pg_stock_notify_heard(', pg_test_function_source('pg_announce_listeners'), 'pg_announce: the site writers, the Workspace, ERP documents');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');
	$enqueue = strpos($api, "pg_announce('inventory.changed'");
	$heard = strpos($api, 'pg_stock_notify_heard(');

	pg_assert_true(($enqueue !== false) && ($heard !== false) && ($heard > $enqueue), 'the stock API, after its announcement');
}

// The places outside the module that know the requests.
function test_stock_notify_outside_the_module()
{
	pg_assert_contains('pg_stock_notify_trim_daily();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'the general job trims daily');
	pg_assert_contains('pg_stock_notify_send_waiting();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'the general job sends the leftovers');
	pg_assert_contains('pg_stock_notify_forget_user(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php'), 'deleting accounts (pg_user_delete())');
	pg_assert_contains('pg_stock_notify_forget_product(', pg_test_function_source('pg_pb_delete_product'), 'deleting a product for good');

	pg_assert_true(array_key_exists('stock_notify', pg_privacy_export_sections()), 'an export section');

	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains("\$sections['stock_notify']", $collect, 'filled by the export');
	pg_assert_contains("pg_privacy_address_where('stock_notify', 'email_address', \$emails, \$meant, 'stock_notify.')", $collect, 'by the address typed');
	pg_assert_contains("_pg_privacy_export_in('stock_notify.user_id', \$user_ids)", $collect, 'by the account');
}

// The endpoint refuses before it writes: the size of the body, the method,
// the form token, the rate.
function test_stock_notify_endpoint_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php');

	$discarded = strpos($source, 'pg_post_body_discarded()');
	$method = strpos($source, "!== 'POST'");
	$token = strpos($source, 'hash_equals(');
	$rate = strpos($source, 'pg_stock_notify_throttled()');
	$write = strpos($source, 'pg_stock_notify_request(');

	pg_assert_true($discarded !== false, 'an over-size body is no missing token');
	pg_assert_true(($method !== false) && ($method < $token), 'POST only, before anything else');
	pg_assert_true(($token !== false) && ($token < $write), 'the token before the write');
	pg_assert_true(($rate !== false) && ($rate < $write), 'the rate before the write');
	pg_assert_contains('pg_safe_redirect_path(', $source, 'back to a path on the site');
	pg_assert_contains("new liveform('catalog_detail')", $source, "the notice shows where the product page's messages are");
}

// The number a request keeps for the text message: a mobile one in the
// international form that the SMS provider can text, nothing else. Netgsm
// texts Turkish mobile numbers only: a foreign number used to be kept, its
// text replaced the mail and Netgsm refused it when sent, so nothing came.
function test_stock_notify_phone()
{
	pg_assert_same('905321234567', pg_stock_notify_phone('0532 123 45 67', 'netgsm'), 'a Turkish mobile');
	pg_assert_same('905321234567', pg_stock_notify_phone(' +90 (532) 123-45-67 ', 'netgsm'), 'with its country code');
	pg_assert_same('', pg_stock_notify_phone('+49 151 23456789', 'netgsm'), 'a German mobile: Netgsm does not text it');
	pg_assert_same('', pg_stock_notify_phone('0049 151 23456789', 'netgsm'), 'the same with 00');
	pg_assert_same('', pg_stock_notify_phone('+53 5123 4567', 'netgsm'), 'Cuba: ten digits from 5, still not Turkish');
	pg_assert_same('', pg_stock_notify_phone('0532 123 45 67', ''), 'no provider texts anything');
	pg_assert_same('', pg_stock_notify_phone('0212 123 45 67', 'netgsm'), 'a landline takes no text');
	pg_assert_same('', pg_stock_notify_phone('', 'netgsm'), 'none typed');
	pg_assert_same('', pg_stock_notify_phone(array('0532 123 45 67'), 'netgsm'), 'not a string');

	// So a foreign number is no number kept: the visitor is asked to correct
	// it or leave it empty, and the notice goes by e-mail.
	foreach (array('+49 151 23456789', '0049 151 23456789') as $typed) {
		$kept = pg_stock_notify_phone($typed, 'netgsm');
		$status = pg_stock_notify_request_status(true, 'a@example.com', stock_notify_test_row(1, 1, 0), false, 0, array('reachable' => ($kept !== ''), 'already' => false, 'waiting' => 0));

		pg_assert_same('phone', $status, $typed);
	}
}

// The text message is a transactional one: its own non-commercial kind, off
// until switched on, naming the product and its address and nothing else.
function test_stock_notify_sms_event()
{
	$kinds = pg_sms_kinds();
	pg_assert_true(isset($kinds['stock']) && ($kinds['stock'] === false), 'not commercial: no İYS consent needed');

	$events = pg_sms_message_events();
	pg_assert_same('stock', $events['stock_back']['kind']);
	pg_assert_same(array('store', 'product', 'url'), $events['stock_back']['fields']);
	pg_assert_false(pg_sms_message_normalize(null)['stock_back']['on'], 'off until switched on');

	$fields = pg_stock_notify_sms_fields("Blue\r\nmug", 'https://example.com/shop/blue-mug');
	pg_assert_same('Blue mug', $fields['product'], 'one line');
	pg_assert_same(
		'Shop: Blue mug, which you asked us about, is back in stock. https://example.com/shop/blue-mug',
		pg_sms_message_render('^^store^^: ^^product^^, which you asked us about, is back in stock. ^^url^^', $fields + array('store' => 'Shop')));
	pg_assert_same('Shop: Blue mug, which you asked us about, is back in stock.',
		pg_sms_message_render('^^store^^: ^^product^^, which you asked us about, is back in stock. ^^url^^', pg_stock_notify_sms_fields('Blue mug', '') + array('store' => 'Shop')),
		'no address, no gap');
}

// The sender texts a row with a number instead of mailing it, once per row
// (the reference), reads the kept digits back with the plus, and mails when
// the text cannot be queued or the general job does not send the queue; the
// request keeps a number only while texts go, held like the address.
function test_stock_notify_sms_wiring()
{
	$send = pg_test_function_source('pg_stock_notify_send_rows');

	pg_assert_contains('stock_notify.phone', $send, 'the number is read');
	pg_assert_contains('pg_stock_notify_phone(pg_sms_dial(', $send, 'read back with the plus');
	pg_assert_contains("pg_sms_message_queue('stock_back', pg_sms_dial(\$phone)", $send, 'queued, never sent in the request');
	pg_assert_contains("'stock:' . (int) \$row['id']", $send, 'one text per request');
	pg_assert_true(strpos($send, 'pg_sms_message_queue(') < strpos($send, 'email(array('), 'the text first, the mail when it is not queued');
	pg_assert_contains('pg_stock_notify_sms_sends()', $send, 'a text only while the general job sends the queue, else the mail');
	pg_assert_contains('pg_sms_job_alive()', pg_test_function_source('pg_stock_notify_sms_sends'), 'the job is asked');

	$request = pg_test_function_source('pg_stock_notify_request');
	pg_assert_contains('pg_stock_notify_phone_kept(', $request, 'the number goes through the rule a withdraw shares');
	pg_assert_contains('pg_stock_notify_sms_on()', pg_test_function_source('pg_stock_notify_phone_kept'), 'a number is kept only while texts go');
	pg_assert_contains("e(\$phone)", $request, 'and written');
	pg_assert_contains("(phone = '\" . e(\$phone) . \"')", $request, 'and held like the address');

	$endpoint = (string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php');
	pg_assert_contains("'phone'", $endpoint, 'the endpoint reads the number');
}

// The answer promises a text message only when the sender would send one:
// without the general job the notice goes out as the mail.
function test_stock_notify_endpoint_promises_what_is_sent()
{
	$endpoint = (string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php');

	pg_assert_contains("(pg_stock_notify_phone(\$phone) !== '') && pg_stock_notify_sms_sends()", $endpoint, 'the same rule as the sender');
	pg_assert_false(strpos($endpoint, '&& pg_stock_notify_sms_on())') !== false, 'not the SMS event alone');
}

// The push for a device that asked: the name as the title (60 at most, one
// line), a fixed sentence, and the product's path; the home page without one.
function test_stock_notify_push_input()
{
	$input = pg_stock_notify_push_input("Shirt\r\nblue", '/urun/shirt', '');
	pg_assert_same('Shirt blue', $input['title'], 'one line');
	pg_assert_same('/urun/shirt', $input['url'], 'the path');
	pg_assert_true($input['body'] !== '', 'a sentence');
	pg_assert_true(mb_strlen($input['body'], 'UTF-8') <= 200, 'within the text column');

	$long = pg_stock_notify_push_input(str_repeat('é', 80), '', 'tr');
	pg_assert_same(60, mb_strlen($long['title'], 'UTF-8'), 'cut to the title limit, never refused');
	pg_assert_same('/', $long['url'], 'the site when the product has no address');
}

// A deleted account's or product's requests take their device waits with
// them, before the rows are gone; anything else touches nothing.
function test_stock_notify_forget_watch_sql()
{
	pg_assert_same(
		"DELETE w FROM site_push_watch AS w INNER JOIN stock_notify AS n ON (w.kind = '2') AND (n.id = w.record_id) WHERE n.product_id = '9'",
		pg_stock_notify_forget_watch_sql('product_id', '9'),
		'a product'
	);
	pg_assert_contains("n.user_id = '7'", pg_stock_notify_forget_watch_sql('user_id', 7), 'an account');
	pg_assert_same('', pg_stock_notify_forget_watch_sql('user_id', 0), 'never id 0');
	pg_assert_same('', pg_stock_notify_forget_watch_sql('email_address', 7), 'only the two columns');
}

// The device waits for the row it asked with; the sender tells it beside the
// mail or text, once, through the shared wait table.
function test_stock_notify_push_wiring()
{
	pg_assert_same(2, PG_SITE_PUSH_KIND_STOCK, 'kind 2');

	$request = pg_test_function_source('pg_stock_notify_request');
	pg_assert_contains('pg_stock_notify_push_watch(', $request, 'a request names the device');

	$watch = pg_test_function_source('pg_stock_notify_push_watch');
	pg_assert_contains('pg_site_push_subscription_by_secret(', $watch, 'by its secret');
	pg_assert_contains('pg_site_push_watch_add(PG_SITE_PUSH_KIND_STOCK', $watch, 'in the shared table');

	$push = pg_test_function_source('pg_stock_notify_push_send');
	pg_assert_contains('pg_site_push_watchers(PG_SITE_PUSH_KIND_STOCK', $push, 'only devices still subscribed');
	pg_assert_contains('pg_site_push_watch_take(PG_SITE_PUSH_KIND_STOCK, $row_id, (int) $watcher[\'subscription_id\'], 0, true)', $push, 'the one moment, taken once');
	pg_assert_contains('pg_site_push_message_to_one(', $push, 'one message for that device');

	$send = pg_test_function_source('pg_stock_notify_send_rows');
	pg_assert_true(strpos($send, 'pg_stock_notify_push_send(') < strpos($send, 'pg_sms_message_queue('), 'beside the text and the mail, after the claim');

	pg_assert_contains('pg_stock_notify_forget_watch_sql(', pg_test_function_source('pg_stock_notify_forget_user'), 'an account');
	pg_assert_contains('pg_stock_notify_forget_watch_sql(', pg_test_function_source('pg_stock_notify_forget_product'), 'a product');

	$endpoint = (string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php');
	pg_assert_contains("'push_secret'", $endpoint, 'the endpoint reads the secret');
}

// A mail that could not go out in the request is no notice: its row goes
// back to waiting for the next announcement, unless the failure is for good
// or the visitor was told another way.
function test_stock_notify_unsent_mail_waits_again()
{
	pg_assert_false(pg_stock_notify_mail_unsent(true, false), 'sent');
	pg_assert_true(pg_stock_notify_mail_unsent(false, false), 'failed for now');
	pg_assert_false(pg_stock_notify_mail_unsent(false, true), 'failed for good');

	pg_assert_contains('AND (sent_at > 0)', pg_test_function_source('pg_stock_notify_unclaim'), 'only a claimed row');

	foreach (array('pg_stock_notify_send_rows', 'pg_stock_notify_event_send') as $function) {
		$source = pg_test_function_source($function);
		$mail = strpos($source, 'email(');
		$unclaim = strpos($source, 'pg_stock_notify_unclaim(');

		pg_assert_true(($mail !== false) && ($unclaim !== false) && ($mail < $unclaim), $function . ': a failed mail waits again');
		pg_assert_contains('pg_stock_notify_mail_unsent(', $source, $function . ': asks whether it went');
	}

	// A row put back told nobody: its number no longer counts as texted in
	// this pass, or a later row with the same number and another address was
	// closed with no message at all.
	$send = pg_test_function_source('pg_stock_notify_send_rows');
	$unclaim = strpos($send, 'pg_stock_notify_unclaim(');
	$forget = strpos($send, 'unset($mailed[$phone])');
	pg_assert_true(($forget !== false) && ($unclaim !== false) && ($unclaim < $forget), 'a row put back frees its number in the pass');
}

// A stock_notify row as the withdraw reads it.
function stock_notify_test_wait($id, $product_id, $email, $user_id, $sent_at = 0, $event_id = 0, $date = 0)
{
	return array(
		'id'                => (string) $id,
		'product_id'        => (string) $product_id,
		'calendar_event_id' => (string) $event_id,
		'recurrence_number' => (string) $date,
		'email_address'     => (string) $email,
		'user_id'           => (string) $user_id,
		'sent_at'           => (string) $sent_at,
	);
}

// Withdrawing: the signed-in account's waiting row, else the typed address's;
// a sent row, another product's, another address's and another date's stay.
function test_stock_notify_withdraw_status()
{
	$rows = array(
		stock_notify_test_wait(1, 40, 'a@example.com', 0),
		stock_notify_test_wait(2, 40, 'b@example.com', 0),
		stock_notify_test_wait(3, 40, 'c@example.com', 7),
		stock_notify_test_wait(4, 40, 'a@example.com', 0, 1700000000),
		stock_notify_test_wait(5, 41, 'a@example.com', 0),
		stock_notify_test_wait(6, 0, 'a@example.com', 0, 0, 9, 3),
		stock_notify_test_wait(7, 0, 'a@example.com', 0, 0, 9, 4),
		stock_notify_test_wait(8, 0, 'a@example.com', 0, 1700000000, 9, 3),
	);

	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(3)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, '', 7, $rows), 'by account, whatever address it typed');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1, 3)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'a@example.com', 7, $rows), 'signed in: the account and the address, the rows that answered already');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'a@example.com', 8, $rows), 'signed in: a request made as a guest with the address');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'a@example.com', 0, $rows), 'by address; the sent row stays');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'A@Example.com', 0, $rows), 'an address in other letters');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(2)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'b@example.com', 0, $rows), "someone else's address: only that address's row");
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'z@example.com', 0, $rows), 'no row: the same answer');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'product', 42, 0, 'a@example.com', 0, $rows), 'no row for the product');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(6)), pg_stock_notify_withdraw_status(true, 'event', 9, 3, 'a@example.com', 0, $rows), "an event's date: its waiting row only");
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(7)), pg_stock_notify_withdraw_status(true, 'event', 9, 4, 'a@example.com', 0, $rows), 'another date of the event');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'event', 40, 0, 'a@example.com', 0, $rows), "a product's rows are no event's");
	pg_assert_same(array('status' => 'email', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'product', 40, 0, '', 0, $rows), 'a guest with no address');
	pg_assert_same(array('status' => 'unavailable', 'ids' => array()), pg_stock_notify_withdraw_status(false, 'product', 40, 0, 'a@example.com', 0, $rows), 'no table');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'other', 40, 0, 'a@example.com', 0, $rows), 'an unknown kind touches nothing');
}

// The answer to a withdraw says nothing about whether a row was there.
function test_stock_notify_withdraw_message()
{
	pg_assert_same('You will get no message about this product.', pg_stock_notify_withdraw_message('product'), 'product');
	pg_assert_same('You will get no message about this date.', pg_stock_notify_withdraw_message('event'), 'event date');
}

// The hidden form the "Stop waiting" button of the notice posts.
function test_stock_notify_withdraw_form_html()
{
	$product = pg_stock_notify_withdraw_form_html('/stock_notify.php', '<input type="hidden" name="token" value="t">', '/shop?x=1&y=2', array('kind' => 'product', 'id' => 40, 'recurrence' => 0, 'email' => 'a"b@example.com'));
	pg_assert_contains('id="' . PG_STOCK_NOTIFY_STOP_FORM . '"', $product, 'the id the button names');
	pg_assert_contains('name="withdraw" value="1"', $product, 'a withdraw');
	pg_assert_contains('name="product_id" value="40"', $product, 'the product');
	pg_assert_contains('value="a&quot;b@example.com"', $product, 'the address escaped');
	pg_assert_contains('value="/shop?x=1&amp;y=2"', $product, 'the page to come back to, escaped');
	pg_assert_contains('name="token" value="t"', $product, 'the token');
	pg_assert_false(strpos($product, 'calendar_event_id') !== false, 'no event field for a product');

	$event = pg_stock_notify_withdraw_form_html('/stock_notify.php', '', '/', array('kind' => 'event', 'id' => 9, 'recurrence' => 3, 'email' => ''));
	pg_assert_contains('name="calendar_event_id" value="9"', $event, 'the event');
	pg_assert_contains('name="recurrence_number" value="3"', $event, 'its date');
	pg_assert_contains('name="product_id" value="0"', $event, 'no product');

	pg_assert_same('', pg_stock_notify_withdraw_form_html('/stock_notify.php', '', '/', array('kind' => 'product', 'id' => 0)), 'no id: no form');
	pg_assert_same('', pg_stock_notify_withdraw_form_html('/stock_notify.php', '', '/', null), 'no offer: no form');

	$button = pg_stock_notify_withdraw_button_html();
	pg_assert_contains('form="' . PG_STOCK_NOTIFY_STOP_FORM . '"', $button, 'posts the hidden form, wherever the notice sits');
	pg_assert_contains('type="submit"', $button, 'a submit button');
	pg_assert_contains('Stop waiting', $button, 'its words');
}

// The withdraw goes through the endpoint's checks and offers itself only
// after added or already.
function test_stock_notify_withdraw_endpoint()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php');
	$token = strpos($source, 'hash_equals(');
	$rate = strpos($source, 'pg_stock_notify_throttled()');
	$withdraw = strpos($source, 'pg_stock_notify_withdraw(');

	pg_assert_true(($withdraw !== false) && ($token < $withdraw) && ($rate < $withdraw), 'the token and the rate before the withdraw');
	pg_assert_contains("'withdraw'", $source, 'the JSON offers the withdraw');
	pg_assert_contains('pg_stock_notify_withdraw_offer(', $source, 'the form path offers it');
	pg_assert_contains('pg_stock_notify_withdraw_offer(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php'), 'the waiting list offers it');

	$delete = pg_test_function_source('pg_stock_notify_withdraw');
	pg_assert_contains('(sent_at = 0)', $delete, 'a row sent meanwhile stays');
	pg_assert_contains('site_push_watch', $delete, "the row's device waits go with it");
	pg_assert_contains('pg_stock_notify_withdraw_status(', $delete, 'the pure decision');

	pg_assert_contains('pg_stock_notify_withdraw_form_once(', pg_test_function_source('pg_stock_notify_event_line'), 'the event line prints the stop form');
	pg_assert_contains('pg_stock_notify_withdraw_form_once(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php'), 'the item view prints the stop form');
	pg_assert_contains('pg_stock_notify_withdraw_form_html(', pg_test_function_source('pg_stock_notify_withdraw_form_once'), 'once, from the pure builder');
}

// A row claimed and then broken off by a failure (the mail queue, the text
// queue or a device message could not be written) told nobody: it goes back
// to waiting before the failure goes on, unless the visitor was already told
// another way. Without it the row stayed claimed and was never sent.
function test_stock_notify_guarded_puts_back_a_failed_row()
{
	$back = 0;
	$put_back = function () use (&$back) {
		$back++;
	};

	pg_assert_same(1, pg_stock_notify_guarded(function (&$told) {
		$told = true;
		return 1;
	}, $put_back), 'what the telling answers');
	pg_assert_same(0, $back, 'a row told stays claimed');

	$thrown = '';

	try {
		pg_stock_notify_guarded(function (&$told) {
			throw new RuntimeException('queue');
		}, $put_back);
	} catch (RuntimeException $error) {
		$thrown = $error->getMessage();
	}

	pg_assert_same('queue', $thrown, 'the failure goes on to the caller');
	pg_assert_same(1, $back, 'a row that told nobody waits again');

	try {
		pg_stock_notify_guarded(function (&$told) {
			$told = true;
			throw new RuntimeException('mail');
		}, $put_back);
	} catch (RuntimeException $error) {
	}

	pg_assert_same(1, $back, 'a row a device or a message already told is not sent again');

	$thrown = '';

	try {
		pg_stock_notify_guarded(function (&$told) {
			throw new RuntimeException('mail');
		}, function () {
			throw new RuntimeException('put back');
		});
	} catch (RuntimeException $error) {
		$thrown = $error->getMessage();
	}

	pg_assert_same('mail', $thrown, 'a put-back that fails too hides nothing of the first failure');

	foreach (array('pg_stock_notify_send_rows', 'pg_stock_notify_event_send') as $function) {
		$source = pg_test_function_source($function);
		$claim = strpos($source, ($function === 'pg_stock_notify_event_send') ? 'pg_stock_notify_claim(' : 'AND (sent_at = 0)');
		$guard = strpos($source, 'pg_stock_notify_guarded(');

		pg_assert_true(($guard !== false) && ($claim !== false) && ($claim < $guard), $function . ': each claimed row is guarded');
	}

	// The general job's pass runs with failed queries thrown, so the guard
	// sees them instead of the process ending with the row claimed.
	$pass = pg_test_function_source('pg_stock_notify_send_waiting');
	pg_assert_contains('pg_error_throws(true)', $pass, 'the pass: a failed query throws');
	pg_assert_contains('catch (Throwable', $pass, 'and is caught');
	pg_assert_contains('finally', $pass, 'the old setting comes back');
}

// A request answers "already" when its mobile number waits for the product,
// whatever address came with it, so "Stop waiting" takes the number's row
// too; before, it said no message would come and the text still went.
function test_stock_notify_withdraw_takes_the_number()
{
	$rows = array(
		stock_notify_test_wait(1, 40, 'a@example.com', 0) + array('phone' => '905321112233'),
		stock_notify_test_wait(2, 40, 'b@example.com', 0) + array('phone' => ''),
		stock_notify_test_wait(3, 41, 'c@example.com', 0) + array('phone' => '905321112233'),
		stock_notify_test_wait(4, 40, 'd@example.com', 0, 1700000000) + array('phone' => '905321112233'),
	);

	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'new@example.com', 0, $rows, '905321112233'), "the number's waiting row of the product, whatever its address");
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array(1, 2)), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'b@example.com', 0, $rows, '905321112233'), 'the address and the number');
	pg_assert_same(array('status' => 'withdrawn', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'product', 40, 0, 'new@example.com', 0, $rows, ''), 'no number typed: no row of a number');
	pg_assert_same(array('status' => 'email', 'ids' => array()), pg_stock_notify_withdraw_status(true, 'product', 40, 0, '', 0, $rows, '905321112233'), 'a guest still types the address, as a request does');

	$form = pg_stock_notify_withdraw_form_html('/stock_notify.php', '', '/', array('kind' => 'product', 'id' => 40, 'recurrence' => 0, 'email' => 'a@example.com', 'phone' => '905321112233'));
	pg_assert_contains('name="phone" value="+905321112233"', $form, 'the stop form posts the number back');

	pg_assert_contains("\$_POST['phone']", substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php'), 0, (int) strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/stock_notify.php'), 'pg_stock_notify_withdraw_message(')), 'the endpoint hands the number to the withdraw');
	pg_assert_contains('phone', pg_test_function_source('pg_stock_notify_withdraw'), 'the withdraw reads the rows of the number');
}

// The notices (the mail, the text's link, an event's waiting list mail) are
// written in the site's source language, whatever language the request that
// brought the stock back speaks, and the request gets its language back.
function test_stock_notify_written_in_the_source_language()
{
	$source = pg_tr_source_language();
	$other = ($source === 'tr') ? 'en' : 'tr';

	$in_source = pg_tr_hold_language($source, function () {
		return pg_stock_notify_mail('Lamp', 'https://example.com/shop/lamp');
	});
	$in_other = pg_tr_hold_language($other, function () {
		return pg_stock_notify_mail('Lamp', 'https://example.com/shop/lamp');
	});
	pg_assert_true($in_source !== $in_other, 'the mail has words in both languages');

	$sent = pg_tr_hold_language($other, function () {
		return pg_stock_notify_in_source_language(function () {
			return pg_stock_notify_mail('Lamp', 'https://example.com/shop/lamp');
		});
	});
	pg_assert_same($in_source, $sent, 'a sender in another language writes the source language');

	$after = pg_tr_hold_language($other, function () {
		pg_stock_notify_in_source_language(function () {
			return '';
		});

		return pg_tr_held_language();
	});
	pg_assert_same($other, $after, 'the request gets its language back');

	$rows = pg_test_function_source('pg_stock_notify_send_rows');
	pg_assert_true(strpos($rows, 'pg_stock_notify_in_source_language(') < strpos($rows, 'pg_stock_notify_mail('), 'the product notice and its link are built in the source language');

	$event = pg_test_function_source('pg_stock_notify_event_send');
	pg_assert_true(strpos($event, 'pg_stock_notify_in_source_language(') < strpos($event, 'pg_stock_notify_event_mail('), "the waiting list mail is built in the source language");
}
