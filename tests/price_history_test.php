<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/price_history.php: which products
 * get a history row after a write, the product list a writer hands over, the
 * source label, the statements the recorder runs, the query that lists a
 * product's rows back, the offer pass's timing and the retention trim's
 * statements.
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

// A product with no history yet gets its first row, whatever the price.
function test_price_history_changes_first_row()
{
	pg_assert_same(array(7 => 1999), pg_price_history_changes(array(7 => 1999), array(), 'TRY'));
	pg_assert_same(array(7 => 0), pg_price_history_changes(array(7 => 0), array(), 'TRY'), 'a free product is a price too');
}

// The same price again writes nothing: a save that left the price alone, or a
// writer that cannot tell whether it changed it.
function test_price_history_changes_same_price_writes_nothing()
{
	$newest = array(7 => array('price' => 1999, 'currency' => 'TRY'));

	pg_assert_same(array(), pg_price_history_changes(array(7 => 1999), $newest, 'TRY'));

	// Values read from the database arrive as strings.
	$stored = array(7 => array('price' => '1999', 'currency' => 'TRY'));

	pg_assert_same(array(), pg_price_history_changes(array(7 => '1999'), $stored, 'TRY'), 'strings from the database');
}

// A different price is a row, in either direction.
function test_price_history_changes_new_price()
{
	$newest = array(7 => array('price' => 1999, 'currency' => 'TRY'));

	pg_assert_same(array(7 => 1499), pg_price_history_changes(array(7 => 1499), $newest, 'TRY'), 'lower');
	pg_assert_same(array(7 => 2499), pg_price_history_changes(array(7 => 2499), $newest, 'TRY'), 'higher');
	pg_assert_same(array(7 => 1999), pg_price_history_changes(array(7 => 1999), array(7 => array('price' => 2499, 'currency' => 'TRY')), 'TRY'), 'set back to an earlier price');
}

// The base currency changing is a new price even when the number is the same:
// 100 lira and 100 dollars are not one price.
function test_price_history_changes_currency_change()
{
	$newest = array(7 => array('price' => 1999, 'currency' => 'USD'));

	pg_assert_same(array(7 => 1999), pg_price_history_changes(array(7 => 1999), $newest, 'TRY'));
}

// Only the products that changed are returned, in the order they were read,
// and a product the writer named but that is not in the table (deleted under
// it) is left out.
function test_price_history_changes_mixed_list()
{
	$current = array(3 => 500, 5 => 700, 9 => 900);
	$newest = array(
		3 => array('price' => 500, 'currency' => 'TRY'),
		5 => array('price' => 650, 'currency' => 'TRY'),
		11 => array('price' => 100, 'currency' => 'TRY'),
	);

	pg_assert_same(array(5 => 700, 9 => 900), pg_price_history_changes($current, $newest, 'TRY'));
}

// A writer hands over one id or a list, as integers or as the strings a form
// posted; zero, negatives, repeats and anything that is not a whole number
// are dropped.
function test_price_history_ids()
{
	pg_assert_same(array(7), pg_price_history_ids(7));
	pg_assert_same(array(7), pg_price_history_ids('7'));
	pg_assert_same(array(3, 5, 9), pg_price_history_ids(array(3, '5', 3, 9, '5')));
	pg_assert_same(array(4), pg_price_history_ids(array(0, -2, '', null, '1.5', 'x', ' 4 ', array(8))));
	pg_assert_same(array(), pg_price_history_ids(null));
	pg_assert_same(array(), pg_price_history_ids(array()));
}

// The labels the history keeps; anything else is kept as a panel change
// rather than lost, since a missing row is worse than a vague label.
function test_price_history_source()
{
	foreach (array('initial', 'panel', 'import', 'api', 'offer', 'erp', 'rule', 'repricer', 'supplier') as $source) {
		pg_assert_same($source, pg_price_history_source($source), $source);
	}

	pg_assert_same('api', pg_price_history_source(' API '), 'case and spaces');
	pg_assert_same('panel', pg_price_history_source('workspace'), 'unknown');
	pg_assert_same('panel', pg_price_history_source(''), 'empty');
	pg_assert_same('panel', pg_price_history_source(array('api')), 'a list');
}

// Channel names go into a statement as they are, so only the known shapes
// pass.
function test_price_history_channel()
{
	pg_assert_same('web', pg_price_history_channel('web'));
	pg_assert_same('pos', pg_price_history_channel('pos'));
	pg_assert_same('marketplace:n11', pg_price_history_channel('marketplace:n11'));
	pg_assert_same('marketplace:trendyol_tr', pg_price_history_channel('marketplace:trendyol_tr'));

	pg_assert_same(null, pg_price_history_channel('Web'), 'capitals');
	pg_assert_same(null, pg_price_history_channel('marketplace:'), 'no code');
	pg_assert_same(null, pg_price_history_channel("web' OR '1"), 'a quote');
	pg_assert_same(null, pg_price_history_channel('marketplace:' . str_repeat('a', 41)), 'too long for the column');
	pg_assert_same(null, pg_price_history_channel(array('web')), 'a list');
}

// A currency code keeps up to three capital letters and nothing else.
function test_price_history_currency_code()
{
	pg_assert_same('TRY', pg_price_history_currency_code('TRY'));
	pg_assert_same('EUR', pg_price_history_currency_code(' eur '));
	pg_assert_same('USD', pg_price_history_currency_code("US'D"));
	pg_assert_same('TL', pg_price_history_currency_code('TL'));
	pg_assert_same('', pg_price_history_currency_code(null));
}

// The newest row of each product is found by its id, within one channel.
function test_price_history_newest_sql()
{
	$sql = pg_price_history_newest_sql(array(3, '5', 3), 'web');

	pg_assert_contains('product_id IN (3,5)', $sql);
	pg_assert_contains("channel = 'web'", $sql);
	pg_assert_contains('MAX(id)', $sql);

	pg_assert_same('', pg_price_history_newest_sql(array(), 'web'), 'no product');
	pg_assert_same('', pg_price_history_newest_sql(array(3), "web'"), 'not a channel');

	pg_assert_false(strpos($sql, 'source') !== false, 'every source when none is left out');
}

// The writers compare the stored price with the newest row they could have
// written themselves: an offer row is what visitors paid, not products.price,
// and comparing with it would write a row after every save during an offer.
function test_price_history_newest_sql_leaves_a_source_out()
{
	$sql = pg_price_history_newest_sql(array(3), 'web', 'offer');

	pg_assert_contains("source <> 'offer'", $sql);
	pg_assert_contains("channel = 'web'", $sql);

	$sql = pg_price_history_newest_sql(array(3), 'web', "offer' OR '1");

	pg_assert_same('', $sql, 'not a label the history keeps');
}

// One INSERT for the products that changed, every value quoted.
function test_price_history_insert_sql()
{
	$sql = pg_price_history_insert_sql(array(5 => 700, 9 => -100), 'web', 'TRY', 'import', 1760000000);

	pg_assert_contains('INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source) VALUES', $sql);
	pg_assert_contains("('5', 'web', '700', 'TRY', '1760000000', 'import')", $sql);
	pg_assert_contains("('9', 'web', '-100', 'TRY', '1760000000', 'import')", $sql);

	pg_assert_same('', pg_price_history_insert_sql(array(), 'web', 'TRY', 'panel', 1760000000), 'nothing to write');
	pg_assert_same('', pg_price_history_insert_sql(array(5 => 700), 'shop', 'TRY', 'panel', 1760000000), 'not a channel');
	pg_assert_same('', pg_price_history_insert_sql(array(5 => 700), 'web', 'TRY', 'workspace', 1760000000), 'not a label the history keeps');
	pg_assert_contains("'5', 'web', '700', 'TRY'", pg_price_history_insert_sql(array(5 => 700), 'web', "t'ry", 'panel', 1760000000), 'currency cleaned');
}

// One product's rows, oldest first, with the pair the cursor compares.
function test_price_history_list_sql()
{
	$sql = pg_price_history_list_sql('7', null, 0, null, 51);

	pg_assert_contains('SELECT id, channel, price, currency, changed_at, source', $sql);
	pg_assert_contains("WHERE product_id = '7'", $sql);
	pg_assert_contains('ORDER BY changed_at ASC, id ASC', $sql);
	pg_assert_contains('LIMIT 51', $sql);
	pg_assert_false(strpos($sql, 'channel =') !== false, 'every channel when none is named');
	pg_assert_false(strpos($sql, 'changed_at >=') !== false, 'no lower bound');

	$sql = pg_price_history_list_sql(7, 'marketplace:n11', 1760000000, array('v' => '1760003600', 'i' => '42'), 50);

	pg_assert_contains("channel = 'marketplace:n11'", $sql);
	pg_assert_contains("changed_at >= '1760000000'", $sql);
	pg_assert_contains("(changed_at > '1760003600'", $sql, 'the rows after the last one read');
	pg_assert_contains("(changed_at = '1760003600' AND id > '42')", $sql, 'the same second, by id');
	pg_assert_contains('LIMIT 50', $sql);

	$sql = pg_price_history_list_sql(7, null, 0, array('v' => '1760003600', 'i' => '42'), 50, true);

	pg_assert_contains('ORDER BY changed_at DESC, id DESC', $sql, 'the latest change first');
	pg_assert_contains("(changed_at < '1760003600'", $sql, 'newest first: the rows before the last one read');
	pg_assert_contains("(changed_at = '1760003600' AND id < '42')", $sql, 'newest first: the same second, by the lower id');

	pg_assert_contains("LIMIT 1", pg_price_history_list_sql(7, '', 0, null, 0), 'at least one row');
	pg_assert_same('', pg_price_history_list_sql(0, null, 0, null, 50), 'not a product id');
	pg_assert_same('', pg_price_history_list_sql(array(7, 9), null, 0, null, 50), 'one product, not a list');
	pg_assert_same('', pg_price_history_list_sql(7, "web' OR 1", 0, null, 50), 'not a channel');
}

// A bulk writer's queue keeps each product once per source label, and a flush
// empties it.
function test_price_history_queue_and_flush()
{
	pg_price_history_flush();

	pg_price_history_queue(array(3, '5'), 'import');
	pg_price_history_queue(5, 'IMPORT');
	pg_price_history_queue(array(7, 0, 'x'), 'api');

	$state = pg_price_history_queue_state();

	pg_assert_same(array(3, 5), array_keys($state['ids']['import']), 'one entry per product');
	pg_assert_same(array(7), array_keys($state['ids']['api']), 'per source');
	pg_assert_true($state['shutdown'], 'flushed when the request ends');

	pg_price_history_flush();

	$state = pg_price_history_queue_state();

	pg_assert_same(array(), $state['ids'], 'empty after a flush');
}

// A full chunk is written at once rather than held until the end.
function test_price_history_queue_flushes_a_full_chunk()
{
	pg_price_history_flush();

	pg_price_history_queue(range(1, PG_PRICE_HISTORY_CHUNK - 1), 'import');

	$state = pg_price_history_queue_state();

	pg_assert_same(PG_PRICE_HISTORY_CHUNK - 1, count($state['ids']['import']), 'one short of a chunk is held');

	pg_price_history_queue(PG_PRICE_HISTORY_CHUNK, 'import');

	$state = pg_price_history_queue_state();

	pg_assert_same(array(), $state['ids'], 'a full chunk is written');
}

// What a visitor without a code, an account or a cart is shown: the lowest
// price the open offers give a product, in whole minor units as the cart
// charges it, and the stored price for a product no offer touches.
function test_price_history_offer_prices()
{
	$prices = array(3 => '1999', 5 => 1000, 9 => '500', 11 => 0);

	// get_discounted_product_prices() works in floats: 10% off 1999.
	$discounted = array(3 => 1799.1, 9 => 250, 42 => 100);

	pg_assert_same(array(3 => 1799, 5 => 1000, 9 => 250, 11 => 0), pg_price_history_offer_prices($prices, $discounted));

	pg_assert_same(array(3 => 1800), pg_price_history_offer_prices(array(3 => 2000), array(3 => 1799.5)), 'rounded, not cut');
	pg_assert_same(array(3 => 0), pg_price_history_offer_prices(array(3 => 2000), array(3 => -10)), 'never below nothing');
	pg_assert_same(array(3 => 2000), pg_price_history_offer_prices(array(3 => 2000), array(3 => 2500)), 'an offer never raises a price');
	pg_assert_same(array(3 => 2000), pg_price_history_offer_prices(array(3 => 2000), array(3 => 'x')), 'not a figure');
	pg_assert_same(array(), pg_price_history_offer_prices(array(), $discounted), 'only the products read');
}

// The marker the pass keeps between ticks, read whatever is in the file.
function test_price_history_offer_state()
{
	$empty = array('after_id' => 0, 'done_at' => 0, 'offers' => true, 'seen' => false);

	pg_assert_same($empty, pg_price_history_offer_state(null), 'no file: a full pass, as if offers had run');
	pg_assert_same($empty, pg_price_history_offer_state('not json'));
	pg_assert_same(
		array('after_id' => 120, 'done_at' => 1760000000, 'offers' => false, 'seen' => true),
		pg_price_history_offer_state(array('after_id' => '120', 'done_at' => '1760000000', 'offers' => false, 'seen' => 1)));
	pg_assert_same(0, pg_price_history_offer_state(array('after_id' => -5))['after_id'], 'no negative cursor');
}

// Hourly, every tick while a pass is under way, and not at all when nothing
// can have changed: no offer now and none at the end of the last pass.
function test_price_history_offer_pass_timing()
{
	$now = 1760003600;
	$state = pg_price_history_offer_state(array('after_id' => 0, 'done_at' => $now - 600, 'offers' => true));

	pg_assert_false(pg_price_history_offer_pass_due_at($state, $now), 'ran ten minutes ago');
	pg_assert_true(pg_price_history_offer_pass_due_at(array('done_at' => $now - PG_PRICE_HISTORY_OFFER_EVERY) + $state, $now), 'an hour ago');
	pg_assert_true(pg_price_history_offer_pass_due_at(array('after_id' => 500) + $state, $now), 'under way');
	pg_assert_true(pg_price_history_offer_pass_due_at(pg_price_history_offer_state(null), $now), 'never ran');

	$quiet = pg_price_history_offer_state(array('after_id' => 0, 'done_at' => $now - 7200, 'offers' => false));

	pg_assert_true(pg_price_history_offer_pass_idle($quiet, array()), 'no offer then, none now');
	pg_assert_false(pg_price_history_offer_pass_idle($quiet, array(3 => 900.0)), 'an offer started');
	pg_assert_false(pg_price_history_offer_pass_idle(array('offers' => true) + $quiet, array()), 'an offer ended since');
	pg_assert_false(pg_price_history_offer_pass_idle(array('after_id' => 40) + $quiet, array()), 'a pass under way is finished');
}

// Rows are kept thirteen months by their age alone.
function test_price_history_trim_before()
{
	pg_assert_same(396, PG_PRICE_HISTORY_KEEP_DAYS, 'thirteen months, rounded up to whole days');
	pg_assert_same(1760000000 - (396 * 86400), pg_price_history_trim_before(1760000000));
	pg_assert_same(1760000000 - (396 * 86400), pg_price_history_trim_before('1760000000'), 'a string from a file');
}

// The marker the trim keeps between ticks, read whatever is in the file.
function test_price_history_trim_state()
{
	pg_assert_same(array('after_id' => 0, 'done_at' => 0), pg_price_history_trim_state(null), 'no file: a pass that never ran');
	pg_assert_same(array('after_id' => 0, 'done_at' => 0), pg_price_history_trim_state('not json'));
	pg_assert_same(
		array('after_id' => 120, 'done_at' => 1760000000),
		pg_price_history_trim_state(array('after_id' => '120', 'done_at' => '1760000000', 'other' => 1)));
	pg_assert_same(0, pg_price_history_trim_state(array('after_id' => -5))['after_id'], 'no negative cursor');
}

// Daily, and every tick while a pass is under way.
function test_price_history_trim_timing()
{
	$now = 1760086400;
	$state = pg_price_history_trim_state(array('after_id' => 0, 'done_at' => $now - 3600));

	pg_assert_false(pg_price_history_trim_due_at($state, $now), 'ran an hour ago');
	pg_assert_true(pg_price_history_trim_due_at(array('done_at' => $now - PG_PRICE_HISTORY_TRIM_EVERY) + $state, $now), 'a day ago');
	pg_assert_true(pg_price_history_trim_due_at(array('after_id' => 500) + $state, $now), 'under way');
	pg_assert_true(pg_price_history_trim_due_at(pg_price_history_trim_state(null), $now), 'never ran');
}

// The pass walks the history's own product ids in order, a chunk at a time.
function test_price_history_trim_walk_sql()
{
	$sql = pg_price_history_trim_walk_sql('120', 500);

	pg_assert_contains('SELECT DISTINCT product_id', $sql);
	pg_assert_contains('FROM product_price_history', $sql);
	pg_assert_contains("WHERE product_id > '120'", $sql);
	pg_assert_contains('ORDER BY product_id', $sql);
	pg_assert_contains('LIMIT 500', $sql);

	pg_assert_contains("product_id > '0'", pg_price_history_trim_walk_sql(-3, 500), 'no negative cursor');
	pg_assert_contains('LIMIT 1', pg_price_history_trim_walk_sql(0, 0), 'at least one row');
}

// Only a channel with two old rows or more can lose one: a single old row is
// the price at the cutoff and stays.
function test_price_history_trim_candidates_sql()
{
	$sql = pg_price_history_trim_candidates_sql(array(3, '5', 3, 'x'), 1726000000);

	pg_assert_contains('product_id IN (3,5)', $sql);
	pg_assert_contains("changed_at < '1726000000'", $sql);
	pg_assert_contains('GROUP BY product_id, channel', $sql);
	pg_assert_contains('HAVING COUNT(*) > 1', $sql);

	pg_assert_same('', pg_price_history_trim_candidates_sql(array(), 1726000000), 'no product');
	pg_assert_same('', pg_price_history_trim_candidates_sql(array(0, 'x'), 1726000000), 'no product id');
}

// In each product and channel the newest old row stays, found in the order
// the rows are read back, and so does the newest row a writer wrote, which
// the recorder compares the stored price with.
function test_price_history_trim_keep_sql()
{
	$sql = pg_price_history_trim_keep_sql(array(3, 5), 1726000000);

	pg_assert_contains('SELECT product_id, channel, MAX(changed_at) AS changed_at', $sql, 'the newest moment before the cutoff');
	pg_assert_contains("(product_id IN (3,5))\n                AND (changed_at < '1726000000')", $sql);
	pg_assert_contains('(latest.changed_at = history.changed_at)', $sql);
	pg_assert_contains('SELECT MAX(history.id) AS id', $sql, 'the last row written in that second');
	pg_assert_contains('GROUP BY history.product_id, history.channel', $sql, 'per product and channel');
	pg_assert_contains('UNION', $sql);
	pg_assert_contains("(product_id IN (3,5))\n            AND (source <> 'offer')", $sql, 'the newest writer row, of any age');

	pg_assert_same('', pg_price_history_trim_keep_sql(array(), 1726000000), 'no product');
}

// The delete stays inside the products, before the cutoff and away from the
// kept rows, and is never written without rows to keep.
function test_price_history_trim_delete_sql()
{
	$sql = pg_price_history_trim_delete_sql(array(3, '5'), 1726000000, array('41', 57, '41'), 5000);

	pg_assert_contains('DELETE FROM product_price_history', $sql);
	pg_assert_contains('(product_id IN (3,5))', $sql);
	pg_assert_contains("(changed_at < '1726000000')", $sql);
	pg_assert_contains('(id NOT IN (41,57))', $sql);
	pg_assert_contains('LIMIT 5000', $sql);

	pg_assert_same('', pg_price_history_trim_delete_sql(array(3), 1726000000, array(), 5000), 'nothing to keep: nothing removed');
	pg_assert_same('', pg_price_history_trim_delete_sql(array(3), 1726000000, array('x', 0), 5000), 'no id to keep');
	pg_assert_same('', pg_price_history_trim_delete_sql(array(), 1726000000, array(41), 5000), 'no product');
	pg_assert_contains('LIMIT 1', pg_price_history_trim_delete_sql(array(3), 1726000000, array(41), 0), 'at least one row');
}

// A row as the window query reads it, values as strings like the database
// gives them.
function price_history_test_row($id, $changed_at, $price, $source = 'panel')
{
	return array('id' => (string) $id, 'changed_at' => (string) $changed_at, 'price' => (string) $price, 'source' => $source);
}

// The lowest price of a covered window: the price that applied when the
// window began (the newest row before it) and every row inside it.
function test_price_history_reference_lowest()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $end - 40 * $day, 1000, 'initial'),
		price_history_test_row(2, $end - 20 * $day, 800),
		price_history_test_row(3, $end - 5 * $day, 1200, 'offer'),
	);

	pg_assert_same(array('price' => 800, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 1200, 'lowest_30d', $end), '30 days');
	pg_assert_same(array('price' => 800, 'kind' => 'lowest', 'days' => 10), pg_price_history_reference($rows, 1200, 'lowest_10d', $end), 'the price at the window start is the row before it');
	pg_assert_same(array('price' => 800, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference(array_reverse($rows), 1200, 'lowest_30d', $end), 'rows in any order');
}

// A row stamped at the window's end is the price the window is the reference
// for, not part of it; a row at its start is the price it began with.
function test_price_history_reference_window_edges()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $end - 40 * $day, 1000, 'initial'),
		price_history_test_row(2, $end - 30 * $day, 900),
		price_history_test_row(3, $end, 600, 'offer'),
		price_history_test_row(4, $end + $day, 500, 'offer'),
	);

	pg_assert_same(array('price' => 900, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 600, 'lowest_30d', $end));
}

// While the upgrade's initial row is younger than the window, the price before
// it is unknown: the current price is given with its own label, never a lowest
// read from part of the window.
function test_price_history_reference_not_covered()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $end - 12 * $day, 1000, 'initial'),
		price_history_test_row(2, $end - 6 * $day, 950),
		price_history_test_row(3, $end, 700, 'offer'),
	);

	pg_assert_same(array('price' => 700, 'kind' => 'current', 'days' => 30), pg_price_history_reference($rows, 700, 'lowest_30d', $end), 'younger than 30 days');
	pg_assert_same(array('price' => 950, 'kind' => 'lowest', 'days' => 10), pg_price_history_reference($rows, 700, 'lowest_10d', $end), 'older than 10 days');
	pg_assert_same(array('price' => 700, 'kind' => 'current', 'days' => 30), pg_price_history_reference(array(), '700', 'lowest_30d', $end), 'no history');
	pg_assert_same(array('price' => 700, 'kind' => 'current', 'days' => 30), pg_price_history_reference(array(price_history_test_row(3, $end, 700, 'offer')), 700, 'lowest_30d', $end), 'no row before the window end');
}

// A product added after the upgrade has its whole life in the history: the
// lowest is read from the rows it has.
function test_price_history_reference_new_product()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(8, $end - 7 * $day, 1500),
		price_history_test_row(9, $end - 3 * $day, 1300, 'api'),
	);

	pg_assert_same(array('price' => 1300, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 1000, 'lowest_30d', $end));
}

// Two rows in the same second before the window: the later id is the price
// that applied, the earlier one never counts.
function test_price_history_reference_same_second()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(6, $end - 31 * $day, 900),
		price_history_test_row(5, $end - 31 * $day, 700),
	);

	pg_assert_same(array('price' => 900, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 900, 'lowest_30d', $end));
}

// A price is rounded to whole minor units, never cut; a row without a price
// is passed over.
function test_price_history_reference_row_values()
{
	$end = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $end - 40 * $day, '799.6', 'initial'),
		array('id' => '2', 'changed_at' => (string) ($end - 3 * $day), 'price' => 'x', 'source' => 'panel'),
		array('id' => '3', 'changed_at' => (string) ($end - 2 * $day), 'source' => 'panel'),
	);

	pg_assert_same(array('price' => 800, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 900, 'lowest_30d', $end));
	pg_assert_same(array('price' => 900, 'kind' => 'current', 'days' => 30), pg_price_history_reference(array(), '899.5', 'lowest_30d', $end), 'current price rounded');
}

// The manual rule shows the merchant's compare-at price only above the current
// price; the history is not read.
function test_price_history_reference_manual()
{
	$end = 1760000000;
	$rows = array(price_history_test_row(1, $end - 40 * 86400, 500, 'initial'));

	pg_assert_same(array('price' => 1500, 'kind' => 'manual', 'days' => 0), pg_price_history_reference($rows, 1000, 'manual', $end, '1500'));
	pg_assert_same(array('price' => null, 'kind' => 'none', 'days' => 0), pg_price_history_reference($rows, 1000, 'manual', $end, 1000), 'not above the current price');
	pg_assert_same(array('price' => null, 'kind' => 'none', 'days' => 0), pg_price_history_reference($rows, 1000, 'manual', $end, null), 'none set');
	pg_assert_same(array('price' => null, 'kind' => 'none', 'days' => 0), pg_price_history_reference($rows, 1000, 'manual', $end, '0'), 'zero is none');
	pg_assert_same(array('price' => null, 'kind' => 'none', 'days' => 0), pg_price_history_reference($rows, 1000, 'manual', $end, -5), 'not a compare-at price');
	pg_assert_same(array('price' => null, 'kind' => 'none', 'days' => 0), pg_price_history_reference($rows, 1000, 'lowest_7d', $end), 'not a rule');
}

// One query for a page of products: the rows inside the window and, per
// product, the rows of the newest second at or before its start.
function test_price_history_window_sql()
{
	$sql = pg_price_history_window_sql(array(3, '5', 'x', 3), 'web', 1757408000, 1760000000);

	pg_assert_contains('(product_id IN (3,5))', $sql);
	pg_assert_contains("(channel = 'web')", $sql);
	pg_assert_contains("(changed_at > '1757408000')", $sql);
	pg_assert_contains("(changed_at < '1760000000')", $sql);
	pg_assert_contains("(changed_at <= '1757408000')", $sql);
	pg_assert_contains('MAX(changed_at)', $sql);
	pg_assert_contains('UNION ALL', $sql);
	pg_assert_contains('ORDER BY product_id, changed_at, id', $sql);

	pg_assert_same('', pg_price_history_window_sql(array(), 'web', 1757408000, 1760000000), 'no product');
	pg_assert_same('', pg_price_history_window_sql(array(3), "web' OR 1", 1757408000, 1760000000), 'not a channel');
	pg_assert_same('', pg_price_history_window_sql(array(3), 'web', 1760000000, 1760000000), 'an empty window');
}

// The window's start for a rule, and none for a rule that reads no history.
function test_price_history_reference_rules()
{
	pg_assert_same(array('lowest_30d' => 30, 'lowest_10d' => 10, 'manual' => 0), pg_price_history_reference_rules());
	pg_assert_same(1760000000 - 30 * 86400, pg_price_history_window_start('lowest_30d', 1760000000));
	pg_assert_same(1760000000 - 10 * 86400, pg_price_history_window_start('lowest_10d', 1760000000));
	pg_assert_same(null, pg_price_history_window_start('manual', 1760000000));
	pg_assert_same(null, pg_price_history_window_start('lowest_7d', 1760000000));
}

// A stored or posted reference price rule: a known rule stays, anything else
// (NULL before the first save, empty, a dropped rule) reads as the 30-day
// lowest.
function test_price_reference_rule_from_input()
{
	pg_assert_same('lowest_30d', PG_PRICE_REFERENCE_RULE_DEFAULT);
	pg_assert_same('lowest_10d', pg_price_reference_rule_from_input('lowest_10d'));
	pg_assert_same('manual', pg_price_reference_rule_from_input(' manual '));
	pg_assert_same('lowest_30d', pg_price_reference_rule_from_input('lowest_30d'));
	pg_assert_same('lowest_30d', pg_price_reference_rule_from_input(null), 'never saved');
	pg_assert_same('lowest_30d', pg_price_reference_rule_from_input(''));
	pg_assert_same('lowest_30d', pg_price_reference_rule_from_input('lowest_7d'), 'unknown rule');
	pg_assert_same('lowest_30d', pg_price_reference_rule_from_input(array('manual')), 'not a string');
}

// While a reduced price runs, the window ends where it began: the newest row
// is lower than the one before it. Otherwise it ends now.
function test_price_history_reference_window_end()
{
	$now = 1760000000;
	$day = 86400;
	$offer = array(
		price_history_test_row(1, $now - 60 * $day, 1000, 'initial'),
		price_history_test_row(2, $now - 5 * $day, 800, 'offer'),
	);

	pg_assert_same($now - 5 * $day, pg_price_history_reference_window_end($offer, $now), 'reduced price runs');
	pg_assert_same($now - 5 * $day, pg_price_history_reference_window_end(array_reverse($offer), $now), 'any order');

	$raised = array(
		price_history_test_row(1, $now - 60 * $day, 800, 'initial'),
		price_history_test_row(2, $now - 5 * $day, 1000, 'panel'),
	);

	pg_assert_same($now, pg_price_history_reference_window_end($raised, $now), 'a raise is no reduction');
	pg_assert_same($now, pg_price_history_reference_window_end(array(price_history_test_row(1, $now - $day, 800)), $now), 'one row');
	pg_assert_same($now, pg_price_history_reference_window_end(array(), $now), 'no history');

	// A row stamped after now (a clock ahead) is not the current price.
	$ahead = array_merge($offer, array(price_history_test_row(3, $now + 60, 500, 'panel')));

	pg_assert_same($now - 5 * $day, pg_price_history_reference_window_end($ahead, $now), 'row after now');

	// Same second: the higher id is the newer row.
	$tie = array(
		price_history_test_row(4, $now - $day, 900, 'panel'),
		price_history_test_row(3, $now - $day, 1000, 'panel'),
	);

	pg_assert_same($now - $day, pg_price_history_reference_window_end($tie, $now), 'same second');
}

// The offer is not its own reference: the window ending where it began reads
// the lowest of the 30 days before the reduction.
function test_price_history_reference_before_reduction()
{
	$now = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $now - 90 * $day, 1200, 'initial'),
		price_history_test_row(2, $now - 20 * $day, 1000, 'panel'),
		price_history_test_row(3, $now - 2 * $day, 700, 'offer'),
	);
	$end = pg_price_history_reference_window_end($rows, $now);

	pg_assert_same(array('price' => 1000, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 700, 'lowest_30d', $end));
	pg_assert_same(array('price' => 700, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 700, 'lowest_30d', $now), 'a window ending now holds the offer');
}

// A reduced price the history does not hold yet (an offer made deeper, or a
// new offer straight after another, before the hourly pass writes its row)
// began after the newest row: its window ends now, so the earlier offer's
// price is in it and the shop never shows a reference above it.
function test_price_history_reference_window_end_price_not_recorded_yet()
{
	$now = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $now - 60 * $day, 1000, 'initial'),
		price_history_test_row(2, $now - 10 * $day, 800, 'offer'),
	);

	pg_assert_same($now, pg_price_history_reference_window_end($rows, $now, 700), 'the shown price is not the newest row');
	pg_assert_same($now - 10 * $day, pg_price_history_reference_window_end($rows, $now, 800), 'the shown price is the newest row');
	pg_assert_same($now - 10 * $day, pg_price_history_reference_window_end($rows, $now), 'no shown price given');

	$end = pg_price_history_reference_window_end($rows, $now, 700);

	pg_assert_same(array('price' => 800, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 700, 'lowest_30d', $end));
}

// The page's oldest current price, which the one window query reads from.
function test_price_history_page_since_sql()
{
	$sql = pg_price_history_page_since_sql(array(4, '9', 'x'), 'web', 1760000000);

	pg_assert_contains('MIN(latest.changed_at)', $sql);
	pg_assert_contains('(product_id IN (4,9))', $sql);
	pg_assert_contains("(changed_at <= '1760000000')", $sql);
	pg_assert_contains('GROUP BY product_id', $sql);
	pg_assert_same('', pg_price_history_page_since_sql(array(), 'web', 1760000000), 'no product');
	pg_assert_same('', pg_price_history_page_since_sql(array(4), 'shop', 1760000000), 'not a channel');
}

// The label by kind, through lang(); nothing for none.
function test_price_reference_label()
{
	pg_assert_same(lang(array('string' => 'Lowest price of the last {var:1} days', 'vars' => array(30))), pg_price_reference_label(array('price' => 900, 'kind' => 'lowest', 'days' => 30)));
	pg_assert_same(lang('Current price'), pg_price_reference_label(array('price' => 900, 'kind' => 'current', 'days' => 30)));
	pg_assert_same(lang('Regular price'), pg_price_reference_label(array('price' => 1500, 'kind' => 'manual', 'days' => 0)));
	pg_assert_same('', pg_price_reference_label(array('price' => null, 'kind' => 'none', 'days' => 0)));
	pg_assert_same('', pg_price_reference_label(null));
	pg_assert_same(array('__reference_price' => '', '__reference_label' => ''), pg_price_reference_tokens(null, '$'));
	pg_assert_same('', pg_price_reference_html(array('price' => null, 'kind' => 'none', 'days' => 0)));
}

// The page items of a list of product rows: the price shown, rounded, and
// whether an offer lowers it; a row with no type is a product (an order
// form's), a group and a donation get none.
function test_price_reference_page_items()
{
	$items = pg_price_reference_page_items(array(
		array('id' => '4', 'price' => '2000'),
		array('id' => 5, 'price' => 3000, 'type' => 'product', 'selection_type' => 'quantity'),
		array('id' => 6, 'price' => 500, 'type' => 'product group'),
		array('id' => 7, 'price' => 0, 'selection_type' => 'donation'),
		array('id' => 8),
	), array(4 => 1799.5));
	pg_assert_same(array(
		4 => array('price' => 1800, 'reduced' => true, 'list' => 2000),
		5 => array('price' => 3000, 'reduced' => false, 'list' => 3000),
	), $items);
	pg_assert_same(array(), pg_price_reference_page_items(null, array()), 'no rows');
}

// A row in another currency than the base currency now (the base currency
// was changed; products.price keeps its numbers and the rows of the old
// currency stay) is no price of the window: 100 dollars and 100 lira are not
// the same price. With the price at the window's start in another currency,
// the price before the change is unknown, as before the initial row: the
// current price comes back.
function test_price_history_reference_other_currency()
{
	$end = 1760000000;
	$day = 86400;
	$usd = price_history_test_row(1, $end - 60 * $day, 10000, 'initial') + array('currency' => 'USD');
	$try_set = price_history_test_row(2, $end - 20 * $day, 300000, 'panel') + array('currency' => 'TRY');
	$try_offer = price_history_test_row(3, $end - 2 * $day, 270000, 'offer') + array('currency' => 'TRY');
	$rows = array($usd, $try_set, $try_offer);

	pg_assert_same(array('price' => 270000, 'kind' => 'current', 'days' => 30), pg_price_history_reference($rows, 270000, 'lowest_30d', $end - 2 * $day, null, 'TRY'), 'the dollar row is not the lowest lira price');
	pg_assert_same(array('price' => 300000, 'kind' => 'lowest', 'days' => 10), pg_price_history_reference($rows, 270000, 'lowest_10d', $end - 2 * $day, null, 'TRY'), 'a window inside the new currency');
	pg_assert_same(array('price' => 10000, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($rows, 270000, 'lowest_30d', $end - 2 * $day), 'no currency given reads every row');

	// A product added in the new currency, an old row of another product's
	// kind never seen: rows without a currency count as the base currency.
	$plain = array(price_history_test_row(8, $end - 7 * $day, 1500), price_history_test_row(9, $end - 3 * $day, 1300, 'api'));

	pg_assert_same(array('price' => 1300, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($plain, 1000, 'lowest_30d', $end, null, 'TRY'), 'rows without a currency');

	// The currency changed back: the newest row at the start is in the
	// base currency again and says the price then.
	$back = array(
		price_history_test_row(1, $end - 90 * $day, 900, 'initial') + array('currency' => 'TRY'),
		price_history_test_row(2, $end - 70 * $day, 50, 'panel') + array('currency' => 'USD'),
		price_history_test_row(3, $end - 40 * $day, 1000, 'panel') + array('currency' => 'TRY'),
		price_history_test_row(4, $end - 10 * $day, 1200, 'panel') + array('currency' => 'TRY'),
	);

	pg_assert_same(array('price' => 1000, 'kind' => 'lowest', 'days' => 30), pg_price_history_reference($back, 800, 'lowest_30d', $end, null, 'TRY'), 'changed back');
}

// A row in another currency neither starts the current price nor is the
// price before it: the window ends now.
function test_price_history_reference_window_end_other_currency()
{
	$now = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $now - 60 * $day, 10000, 'initial') + array('currency' => 'USD'),
		price_history_test_row(2, $now - 5 * $day, 9000, 'offer') + array('currency' => 'TRY'),
	);

	pg_assert_same($now, pg_price_history_reference_window_end($rows, $now, 9000, 'TRY'), 'the row before is in dollars');
	pg_assert_same($now - 5 * $day, pg_price_history_reference_window_end($rows, $now, 9000), 'no currency given');

	$rows[] = price_history_test_row(3, $now - $day, 8000, 'offer') + array('currency' => 'TRY');

	pg_assert_same($now - $day, pg_price_history_reference_window_end($rows, $now, 8000, 'TRY'), 'two rows in lira');
}

// The window query brings each row's currency, so the reader can leave the
// rows of another currency out.
function test_price_history_window_sql_reads_currency()
{
	$sql = pg_price_history_window_sql(array(3), 'web', 1757408000, 1760000000);

	pg_assert_contains('SELECT product_id, id, price, currency, changed_at, source', $sql);
	pg_assert_contains('history.price, history.currency, history.changed_at', $sql);
}

// A failed statement costs the recorder its own chunk only: the products of
// the chunks after it are still recorded, so one failure in a large import
// does not leave the price changes of every product after it out.
function test_price_history_record_goes_on_after_a_failed_chunk()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/price_history.php');
	$start = strpos($source, 'function pg_price_history_record(');
	$end = strpos($source, 'function &pg_price_history_queue_state(');

	pg_assert_true(($start !== false) && ($end !== false), 'the recorder is found');

	$body = substr($source, $start, $end - $start);

	pg_assert_same(1, substr_count($body, 'return $written;'), 'a failure goes on with the next chunk; only the end returns');
	pg_assert_same(3, substr_count($body, 'pg_price_history_log_failure('), 'each failure is still logged');
}

// The reference of rows read as the page reads them: marked, then judged.
function price_history_test_unpriced($rows, $current, $now, $priced_before = false, $rule = 'lowest_30d')
{
	$rows = pg_price_history_mark_unpriced($rows, $priced_before);

	return pg_price_history_reference($rows, $current, $rule, pg_price_history_reference_window_end($rows, $now, $current));
}

// A 0 from before the first price above 0 is no price the product was
// offered at: a bundle priced by its parts is saved with 0 first.
function test_price_history_reference_before_the_first_price()
{
	$now = 1760000000;
	$day = 86400;
	$lowest = function ($price) {
		return array('price' => $price, 'kind' => 'lowest', 'days' => 30);
	};
	$current = function ($price) {
		return array('price' => $price, 'kind' => 'current', 'days' => 30);
	};
	$zero = price_history_test_row(1, $now - 5 * $day, 0);
	$price = price_history_test_row(2, $now - 5 * $day + 60, 6749);
	$offer = price_history_test_row(3, $now - $day, 6049, 'offer');

	pg_assert_same($lowest(6749), price_history_test_unpriced(array($zero, $price, $offer), 6049, $now), '0, price, offer');
	pg_assert_same($lowest(6749), price_history_test_unpriced(array($offer, $price, $zero), 6049, $now), 'rows in any order');
	pg_assert_same($lowest(6749), price_history_test_unpriced(array($zero, $price), 6049, $now), 'the offer is not in the history yet');
	pg_assert_same($lowest(6749), price_history_test_unpriced(array($price, $offer), 6049, $now), 'created with its price');
	pg_assert_same($lowest(6749), price_history_test_unpriced(array($zero, price_history_test_row(2, $now - 5 * $day, 6749), $offer), 6049, $now), 'priced in the same second');
	pg_assert_same($current(6049), price_history_test_unpriced(array($zero), 6049, $now), '0 only');
	pg_assert_same($current(6049), price_history_test_unpriced(array($zero, price_history_test_row(2, $now - 4 * $day, 0)), 6049, $now), 'two rows of 0');

	// 0 on day -40, its first price on day -5: the window starts at 0.
	pg_assert_same($lowest(6749), price_history_test_unpriced(array(price_history_test_row(1, $now - 40 * $day, 0), $price, $offer), 6049, $now), 'the window starts before the first price');
}

// A 0 after a real price is a price like any other, also where the real
// price lies before the rows the page reads.
function test_price_history_reference_zero_after_a_price()
{
	$now = 1760000000;
	$day = 86400;
	$rows = array(
		price_history_test_row(1, $now - 9 * $day, 0),
		price_history_test_row(2, $now - 8 * $day, 5000),
		price_history_test_row(3, $now - 7 * $day, 0),
		price_history_test_row(4, $now - 6 * $day, 5000),
		price_history_test_row(5, $now - $day, 4000, 'offer'),
	);
	$given_away = array('price' => 0, 'kind' => 'lowest', 'days' => 30);

	pg_assert_same($given_away, price_history_test_unpriced($rows, 4000, $now), '0, price, 0, price');

	$late = array(price_history_test_row(3, $now - 40 * $day, 0), $rows[3], $rows[4]);

	pg_assert_same($given_away, price_history_test_unpriced($late, 4000, $now, true), 'priced before the rows read');
	pg_assert_same(5000, price_history_test_unpriced($late, 4000, $now)['price'], 'never priced before them');
}

// An 'initial' 0 inside the window still says that the time before it is
// unknown; one at or before its start says nothing more.
function test_price_history_reference_initial_zero()
{
	$now = 1760000000;
	$day = 86400;
	$rows = function ($days) use ($now, $day) {
		return array(
			price_history_test_row(1, $now - $days * $day, 0, 'initial'),
			price_history_test_row(2, $now - 5 * $day, 6749),
			price_history_test_row(3, $now - $day, 6049, 'offer'),
		);
	};

	pg_assert_same('current', price_history_test_unpriced($rows(12), 6049, $now)['kind'], 'inside the window');
	pg_assert_same(array('price' => 6749, 'kind' => 'lowest', 'days' => 30), price_history_test_unpriced($rows(40), 6049, $now), 'before the window');
}

// Only a product whose first row read is 0 is asked about, one read a page.
function test_price_history_priced_before()
{
	$rows = array(
		4 => array(price_history_test_row(2, 200, 900), price_history_test_row(1, 100, 0)),
		5 => array(price_history_test_row(3, 100, 900), price_history_test_row(4, 200, 0)),
		6 => array(price_history_test_row(5, 100, 0)),
	);

	pg_assert_same(array(4, 6), pg_price_history_zero_first($rows));

	$sql = pg_price_history_priced_before_sql(array(4, '6', 'x'), 'market:3', 1757408000);

	pg_assert_contains('(product_id IN (4,6))', $sql);
	pg_assert_contains("(channel = 'market:3')", $sql);
	pg_assert_contains("(changed_at <= '1757408000')", $sql);
	pg_assert_contains('(price > 0)', $sql);
	pg_assert_same('', pg_price_history_priced_before_sql(array(), 'web', 1), 'no product');
	pg_assert_same('', pg_price_history_priced_before_sql(array(4), 'shop', 1), 'not a channel');
}
