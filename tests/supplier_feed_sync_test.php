<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/supplier_feed_sync.php: a record's values, the
 * missing-field and mass-drop brakes, a buy price held under half or over ten
 * times its last value, and what one record does to its product (only what
 * moved is written, closing and reopening, a person's off stays off), and the
 * run's failed lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');

function supplier_feed_sync_test_fields()
{
	return array(
		'supplier_key' => 'code',
		'barcode'      => 'ean',
		'buy_price'    => 'cost',
		'stock'        => 'qty',
		'vat'          => 'kdv',
		'category'     => 'cat',
		'brand'        => '',
	);
}

function supplier_feed_sync_test_item($values = array())
{
	return array_merge(array(
		'buy_price'      => 1000,
		'held_price'     => 0,
		'stock'          => 5,
		'follow_price'   => 1,
		'closed_by_feed' => 0,
	), $values);
}

function supplier_feed_sync_test_product($values = array())
{
	return array_merge(array(
		'price'              => 1500,
		'inventory'          => 1,
		'inventory_quantity' => 5,
		'enabled'            => 1,
		'tax_rate'           => null,
	), $values);
}

// Margin 50 %: a buy price of 10,00 sells at 15,00.
function supplier_feed_sync_test_context($values = array())
{
	return array_merge(array(
		'rule'          => array('margin' => 50, 'fixed' => 0, 'rounding' => 'none', 'floor_margin' => 0),
		'rate'          => 1.0,
		'vat_included'  => false,
		'step'          => 1,
	), $values);
}

function supplier_feed_sync_test_plan($item, $product, $buy, $stock, $context = array(), $vat = null)
{
	return pg_supplier_feed_plan_item(
		supplier_feed_sync_test_item($item),
		supplier_feed_sync_test_product($product),
		array('buy' => $buy, 'stock' => $stock, 'vat' => $vat),
		supplier_feed_sync_test_context($context)
	);
}

function test_supplier_feed_sync_record_values()
{
	$values = pg_supplier_feed_record_values(
		array('code' => ' A-100 ', 'ean' => '8690000000001', 'cost' => '1.234,50 TL', 'qty' => '10+', 'kdv' => '20', 'cat' => 'Mutfak'),
		supplier_feed_sync_test_fields()
	);

	pg_assert_same('A-100', $values['key'], 'the code, trimmed');
	pg_assert_same('8690000000001', $values['barcode'], 'barcode');
	pg_assert_same(123450, $values['buy'], 'a Turkish amount in minor units');
	pg_assert_same(10, $values['stock'], 'stock text');
	pg_assert_same(20.0, $values['vat'], 'VAT percent');
	pg_assert_same('Mutfak', $values['category'], 'category');
	pg_assert_same('', $values['brand'], 'an unmapped field is empty');

	$empty = pg_supplier_feed_record_values(array('code' => 'B', 'cost' => '', 'qty' => ''), supplier_feed_sync_test_fields());

	pg_assert_same(null, $empty['buy'], 'no buy price');
	pg_assert_same(0, $empty['stock'], 'no stock is 0');
	pg_assert_same(null, $empty['vat'], 'no VAT');
}

// A price of 0 is no price: it never becomes the item's buy price.
function test_supplier_feed_sync_zero_buy_price()
{
	foreach (array('0', '0,00', '0.00 TL') as $text) {
		$values = pg_supplier_feed_record_values(array('code' => 'A', 'cost' => $text, 'qty' => '3'), supplier_feed_sync_test_fields());

		pg_assert_same(null, $values['buy'], $text . ' is no buy price');
	}
}

// The buy price an item keeps, followed or not: net of VAT, held when out of
// range, so a product carried by several feeds compares like with like.
function test_supplier_feed_sync_item_buy()
{
	$vat = supplier_feed_sync_test_context(array('vat_included' => true));
	$net = pg_supplier_feed_item_buy(supplier_feed_sync_test_item(), null, array('buy' => 1200, 'vat' => 20.0), $vat);

	pg_assert_same(1000, $net['buy'], 'net of the record\'s VAT');
	pg_assert_same(array('buy_price' => 1000, 'held_price' => 0), $net['item'], 'kept net');
	pg_assert_false($net['held'], 'in range');

	$by_product = pg_supplier_feed_item_buy(supplier_feed_sync_test_item(), supplier_feed_sync_test_product(array('tax_rate' => '10')), array('buy' => 1100, 'vat' => null), $vat);

	pg_assert_same(1000, $by_product['buy'], 'net of the product\'s own rate');

	$low = pg_supplier_feed_item_buy(supplier_feed_sync_test_item(), null, array('buy' => 300, 'vat' => null), supplier_feed_sync_test_context());

	pg_assert_true($low['held'], 'under half is held on an item that is not followed too');
	pg_assert_same(array('held_price' => 300), $low['item'], 'the last buy price stays');

	$none = pg_supplier_feed_item_buy(supplier_feed_sync_test_item(), null, array('buy' => null), supplier_feed_sync_test_context());

	pg_assert_same(array(), $none['item'], 'no buy price writes nothing');
}

// A code that is the name of two products matches none, unless the record's
// barcode belongs to exactly one product and that one holds the code.
function test_supplier_feed_sync_match_pick()
{
	pg_assert_same(array('id' => 5, 'ambiguous' => false), pg_supplier_feed_match_pick(array(5), array()), 'one product');
	pg_assert_same(array('id' => 0, 'ambiguous' => true), pg_supplier_feed_match_pick(array(5, 6), array()), 'two products: none');
	pg_assert_same(array('id' => 6, 'ambiguous' => false), pg_supplier_feed_match_pick(array(5, 6), array(6)), 'the barcode of one of them settles it');
	pg_assert_same(array('id' => 0, 'ambiguous' => true), pg_supplier_feed_match_pick(array(5, 6), array(9)), 'a barcode of a third settles nothing');
	pg_assert_same(array('id' => 0, 'ambiguous' => true), pg_supplier_feed_match_pick(array(5, 6), array(5, 6)), 'a barcode on two products settles nothing');
	pg_assert_same(array('id' => 9, 'ambiguous' => false), pg_supplier_feed_match_pick(array(), array(9)), 'no code: the barcode, as before');
	pg_assert_same(array('id' => 0, 'ambiguous' => false), pg_supplier_feed_match_pick(array(), array()), 'nothing');
	pg_assert_same(array(5, 6), pg_supplier_feed_match_group(array(
		array('id' => 5, 'name' => 'ABC-1'),
		array('id' => 6, 'name' => 'abc-1'),
		array('id' => 7, 'name' => 'XYZ'),
	))['abc-1'], 'two that differ only in case hold one code');
}

function test_supplier_feed_sync_missing_fields()
{
	$records = array(
		array('code' => 'A', 'cost' => '1', 'qty' => '2', 'cat' => 'X'),
		array('code' => 'B', 'cost' => '1', 'qty' => '2', 'ean' => '1'),
	);

	pg_assert_same(array('vat'), pg_supplier_feed_missing_fields($records, supplier_feed_sync_test_fields()), 'only a field no record has; an unmapped one is never missing');
	pg_assert_same(array('supplier_key', 'buy_price', 'stock'), pg_supplier_feed_missing_fields(array(array('Kod' => 'A')), array(
		'supplier_key' => 'code', 'buy_price' => 'cost', 'stock' => 'qty',
	)), 'a renamed feed loses its fields');
	pg_assert_same(array(), pg_supplier_feed_missing_fields(array(), supplier_feed_sync_test_fields()), 'no records: the empty-feed brake answers instead');
}

function test_supplier_feed_sync_drop_brake()
{
	pg_assert_true(pg_supplier_feed_drop_brake(10, 6), 'six of ten dropped');
	pg_assert_false(pg_supplier_feed_drop_brake(10, 5), 'half is not more than half');
	pg_assert_true(pg_supplier_feed_drop_brake(1, 1), 'the one product dropped');
	pg_assert_false(pg_supplier_feed_drop_brake(0, 0), 'nothing matched yet');
}

function test_supplier_feed_sync_price_held()
{
	pg_assert_true(pg_supplier_feed_price_held(1000, 499), 'under half');
	pg_assert_false(pg_supplier_feed_price_held(1000, 500), 'exactly half');
	pg_assert_true(pg_supplier_feed_price_held(1000, 10001), 'over ten times');
	pg_assert_false(pg_supplier_feed_price_held(1000, 10000), 'exactly ten times');
	pg_assert_false(pg_supplier_feed_price_held(0, 1), 'no last price: nothing to compare');
	pg_assert_false(pg_supplier_feed_price_held(1000, null), 'no buy price');
}

function test_supplier_feed_sync_only_what_moved()
{
	$same = supplier_feed_sync_test_plan(array(), array(), 1000, 5);

	pg_assert_same(null, $same['price'], 'same buy price: no price write');
	pg_assert_same(null, $same['stock'], 'same stock: no stock write');
	pg_assert_same(null, $same['enable'], 'nothing switched');
	pg_assert_same('', $same['outcome'], 'nothing counted');
	pg_assert_false($same['held'], 'not held');

	$stock = supplier_feed_sync_test_plan(array(), array(), 1000, 8);

	pg_assert_same(null, $stock['price'], 'stock moved: the price stays');
	pg_assert_same(8, $stock['stock'], 'stock set');
	pg_assert_same('changed', $stock['outcome'], 'counted as changed');
	pg_assert_same(8, $stock['item']['stock'], 'the item keeps the stock');

	$price = supplier_feed_sync_test_plan(array(), array(), 1100, 5);

	pg_assert_same(1650, $price['price'], 'buy price moved: the rule gives the new price');
	pg_assert_same(null, $price['stock'], 'the stock stays');
	pg_assert_same(1100, $price['item']['buy_price'], 'the item keeps the buy price');
	pg_assert_same('changed', $price['outcome'], 'changed');

	$untracked = supplier_feed_sync_test_plan(array(), array('inventory' => 0, 'inventory_quantity' => 0), 1000, 9);

	pg_assert_same(null, $untracked['stock'], 'an untracked product gets no stock');
	pg_assert_same('', $untracked['outcome'], 'nothing moved on it');
}

function test_supplier_feed_sync_price_switches()
{
	$no_rule = supplier_feed_sync_test_plan(array(), array(), 1100, 5, array('rule' => null));

	pg_assert_same(null, $no_rule['price'], 'no saved rule: no price');
	pg_assert_same(1100, $no_rule['item']['buy_price'], 'the buy price is still kept');

	$own = supplier_feed_sync_test_plan(array('follow_price' => 0), array(), 1100, 5);

	pg_assert_same(null, $own['price'], 'Price from the feed off: no price');

	$no_rate = supplier_feed_sync_test_plan(array(), array(), 1100, 5, array('rate' => 0.0));

	pg_assert_same(null, $no_rate['price'], 'no rate: no price');

	$vat = supplier_feed_sync_test_plan(array(), array('price' => 0), 1200, 5, array('vat_included' => true), 20.0);

	pg_assert_same(1000, $vat['item']['buy_price'], 'a price with VAT is kept net');
	pg_assert_same(1500, $vat['price'], 'and the rule works on the net price');

	$product_vat = supplier_feed_sync_test_plan(array(), array('price' => 0, 'tax_rate' => '10.000'), 1100, 5, array('vat_included' => true));

	pg_assert_same(1000, $product_vat['item']['buy_price'], 'no VAT in the feed: the product\'s rate');
}

function test_supplier_feed_sync_price_held_on_item()
{
	$low = supplier_feed_sync_test_plan(array(), array(), 400, 5);

	pg_assert_true($low['held'], 'under half is held');
	pg_assert_same(null, $low['price'], 'the old price stays');
	pg_assert_same(400, $low['item']['held_price'], 'the item holds it');
	pg_assert_false(isset($low['item']['buy_price']), 'the last buy price is kept');
	pg_assert_same('', $low['outcome'], 'held is not changed');

	$high = supplier_feed_sync_test_plan(array(), array(), 10001, 6);

	pg_assert_true($high['held'], 'over ten times is held');
	pg_assert_same(null, $high['price'], 'no price');
	pg_assert_same(6, $high['stock'], 'stock still follows');

	$back = supplier_feed_sync_test_plan(array('held_price' => 400), array(), 1050, 5);

	pg_assert_false($back['held'], 'back in range');
	pg_assert_same(0, $back['item']['held_price'], 'the held price is let go');
	pg_assert_same(1050, $back['item']['buy_price'], 'the new buy price is kept');
}

function test_supplier_feed_sync_closing_and_reopening()
{
	$tracked = supplier_feed_sync_test_plan(array(), array(), 1000, 0);

	pg_assert_same(0, $tracked['stock'], 'tracked: stock 0');
	pg_assert_same(null, $tracked['enable'], 'tracked: the page stays');
	pg_assert_same('closed', $tracked['outcome'], 'closed');
	pg_assert_same(1, $tracked['item']['closed_by_feed'], 'the feed closed it');

	$reopen = supplier_feed_sync_test_plan(array('closed_by_feed' => 1, 'stock' => 0), array('inventory_quantity' => 0), 1000, 4);

	pg_assert_same(4, $reopen['stock'], 'stock back');
	pg_assert_same('reopened', $reopen['outcome'], 'reopened');
	pg_assert_same(0, $reopen['item']['closed_by_feed'], 'no longer closed by the feed');

	$untracked = supplier_feed_sync_test_plan(array(), array('inventory' => 0), 1000, 0);

	pg_assert_same(0, $untracked['enable'], 'untracked: turned off');
	pg_assert_same('closed', $untracked['outcome'], 'closed');
	pg_assert_same(1, $untracked['item']['closed_by_feed'], 'the feed closed it');

	$untracked_back = supplier_feed_sync_test_plan(array('closed_by_feed' => 1), array('inventory' => 0, 'enabled' => 0), 1000, 3);

	pg_assert_same(1, $untracked_back['enable'], 'untracked: on again, the feed closed it');
	pg_assert_same('reopened', $untracked_back['outcome'], 'reopened');

	$missing = pg_supplier_feed_plan_item(supplier_feed_sync_test_item(), supplier_feed_sync_test_product(), array('buy' => null, 'stock' => 0, 'vat' => null), supplier_feed_sync_test_context());

	pg_assert_same(0, $missing['stock'], 'missing from the pull: stock 0');
	pg_assert_same('closed', $missing['outcome'], 'closed');
	pg_assert_false(isset($missing['item']['buy_price']), 'no buy price read: the last one stays');

	$closed_again = supplier_feed_sync_test_plan(array('closed_by_feed' => 1, 'stock' => 0), array('inventory_quantity' => 0), 1000, 0);

	pg_assert_same('', $closed_again['outcome'], 'already closed: nothing counted');
	pg_assert_same(null, $closed_again['stock'], 'nothing written');
}

// 5 at the default location and 3 at another one: what the feed says, a sale
// at the other location, and the same figure again.
function test_supplier_feed_sync_stock_is_the_default_locations()
{
	$main = 5;
	$store = 3;
	$closed = 0;
	$pull = function ($says) use (&$main, &$store, &$closed) {
		$plan = supplier_feed_sync_test_plan(array('closed_by_feed' => $closed), array('inventory_quantity' => $main + $store, 'default_stock' => $main), 1000, $says);
		$main = ($plan['stock'] === null) ? $main : $plan['stock'];
		$closed = isset($plan['item']['closed_by_feed']) ? $plan['item']['closed_by_feed'] : $closed;

		return array($plan['outcome'], $main, $store, $closed);
	};

	pg_assert_same(array('changed', 8, 3, 0), $pull(8), 'the figure is the default location\'s');
	$store = 2;
	pg_assert_same(array('', 8, 2, 0), $pull(8), 'a sale elsewhere: the same figure changes nothing');
	pg_assert_same(array('changed', 0, 2, 0), $pull(0), 'goods elsewhere: on sale, not closed');
	pg_assert_same(array('', 0, 2, 0), $pull(0), 'said again: nothing counted');
	pg_assert_same(array('changed', 4, 2, 0), $pull(4), 'never closed, so not reopened');

	$store = 0;
	pg_assert_same(array('closed', 0, 0, 1), $pull(0), 'nothing left anywhere: closed');
	pg_assert_same(array('', 0, 0, 1), $pull(0), 'said again: nothing counted');
	pg_assert_same(array('reopened', 6, 0, 0), $pull(6), 'the feed closed it, so it reopens');

	$main = 0;
	$store = 2;
	$closed = 1;
	pg_assert_same(array('', 0, 2, 1), $pull(0), 'closed before the goods elsewhere came');
	pg_assert_same(array('changed', 7, 2, 0), $pull(7), 'on sale meanwhile: changed, no longer the feed\'s closed one');
}

function test_supplier_feed_sync_default_stock_of_the_products()
{
	$products = array(
		1 => array('inventory' => 1, 'inventory_quantity' => 8),
		2 => array('inventory' => 1, 'inventory_quantity' => 3),
		3 => array('inventory' => 1, 'inventory_quantity' => 6),
		4 => array('inventory' => 0, 'inventory_quantity' => 9),
	);
	$rows = array(
		array('product_id' => '1', 'location_id' => '10', 'quantity' => '5'),
		array('product_id' => '1', 'location_id' => '11', 'quantity' => '3'),
		array('product_id' => '2', 'location_id' => '11', 'quantity' => '3'),
	);

	$with = pg_supplier_feed_default_stock_add($products, $rows, 10);

	pg_assert_same(5, $with[1]['default_stock'], 'its row at the default location');
	pg_assert_same(0, $with[2]['default_stock'], 'rows, none at the default location');
	pg_assert_same(6, $with[3]['default_stock'], 'no row yet: the writer puts the total there first');
	pg_assert_same(8, $with[1]['inventory_quantity'], 'the total stays');
}

function test_supplier_feed_sync_person_off_stays_off()
{
	$untracked = supplier_feed_sync_test_plan(array('closed_by_feed' => 0), array('inventory' => 0, 'enabled' => 0), 1000, 7);

	pg_assert_same(null, $untracked['enable'], 'a person\'s off is never turned on');
	pg_assert_same('', $untracked['outcome'], 'nothing counted');

	$tracked = supplier_feed_sync_test_plan(array('closed_by_feed' => 0, 'stock' => 0), array('enabled' => 0, 'inventory_quantity' => 0), 1000, 7);

	pg_assert_same(null, $tracked['enable'], 'tracked: only the stock follows');
	pg_assert_same(7, $tracked['stock'], 'stock set');
	pg_assert_same('changed', $tracked['outcome'], 'changed, not reopened');

	$restocked = supplier_feed_sync_test_plan(array('closed_by_feed' => 1, 'stock' => 0), array('inventory_quantity' => 3), 1000, 3);

	pg_assert_same(0, $restocked['item']['closed_by_feed'], 'a product with stock is no longer the feed\'s closed one');
	pg_assert_same('', $restocked['outcome'], 'nothing else moved');
}

function test_supplier_feed_sync_failed_lines()
{
	$detail = pg_supplier_feed_detail_add('', array(array('line' => 'A', 'reason' => 'x')), 3);
	$detail = pg_supplier_feed_detail_add($detail, array(array('line' => 'B', 'reason' => 'y'), array('line' => 'C', 'reason' => 'z'), array('line' => 'D', 'reason' => 'w')), 3);
	$decoded = json_decode($detail, true);

	pg_assert_same(3, count($decoded['failed']), 'never more than the limit');
	pg_assert_same('C', $decoded['failed'][2]['line'], 'the first ones are kept');
	pg_assert_same('', $decoded['reason'], 'no brake reason');

	$braked = json_decode(pg_supplier_feed_detail_add($detail, array(), 3, 'The feed is empty.'), true);

	pg_assert_same('The feed is empty.', $braked['reason'], 'a brake\'s reason');
	pg_assert_same(3, count($braked['failed']), 'the lines stay');
}

// A pull downloads into its own file: the screen's first read and Test pull
// use the feed's other file, so a person testing while the job pulls neither
// cuts the pull's download nor pauses the feed.
function test_supplier_feed_sync_pull_downloads_into_its_own_file()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');

	pg_assert_contains("!empty(\$feed['allow_http']), \$state['file'])", $source, 'the pull names its own file');
	pg_assert_true(pg_supplier_feed_pull_file(3) !== pg_supplier_feed_temp_file(3), 'two files');
}

// The mass-drop brake counts a product missing from the pull only while its
// item still had stock: a product the feed closed in an earlier pull (its
// item's stock written 0) is no new drop. Counted again on every pull, the
// supplier's old delistings added up past half and paused the feed for good.
function test_supplier_feed_sync_drop_counts_only_new_drops()
{
	$sql = pg_supplier_feed_drop_sql(7, 1700000000);

	pg_assert_contains("feed_id = '7'", $sql['matched'], 'the feed\'s items');
	pg_assert_contains("created_at < '1700000000'", $sql['matched'], 'matched before the pull');
	pg_assert_true(strpos($sql['matched'], 'stock > 0') === false, 'every matched product counts');
	pg_assert_contains("seen_at < '1700000000'", $sql['missing'], 'missing from the pull');
	pg_assert_contains('stock > 0', $sql['missing'], 'a product closed before is no new drop');
}

// An item's buy price is in its own currency column. After the feed's
// currency is changed, the next buy price is kept with the new currency, and
// the last one (in the old currency) neither holds it nor is compared with it.
function test_supplier_feed_sync_item_buy_follows_the_feed_currency()
{
	$usd = supplier_feed_sync_test_context(array('currency' => 'USD'));
	$item = supplier_feed_sync_test_item(array('buy_price' => 30000, 'currency' => 'TRY'));
	$kept = pg_supplier_feed_item_buy($item, null, array('buy' => 1000, 'vat' => null), $usd);

	pg_assert_false($kept['held'], 'a price in another currency is not held against the old one');
	pg_assert_same(array('buy_price' => 1000, 'held_price' => 0, 'currency' => 'USD'), $kept['item'], 'kept with the feed\'s currency');

	$same = pg_supplier_feed_item_buy(supplier_feed_sync_test_item(array('currency' => 'usd')), null, array('buy' => 300, 'vat' => null), $usd);

	pg_assert_true($same['held'], 'the same currency still holds under half');
	pg_assert_same(array('held_price' => 300), $same['item'], 'a held price leaves the currency alone');
}
