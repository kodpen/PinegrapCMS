<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout's container packing (includes/fn/container_packing.php,
 * used by get_shipping_realtime_rate() in shipping.php): which items are
 * handed to BoxPacker, and the box it is given for each container.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/container_packing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/boxpacker/init.php');

// Packs the items as shipping.php does; the error message when BoxPacker
// fails, else the number of boxes.
function pg_test_container_pack(array $containers, array $items)
{
	$packer = new \DVDoug\BoxPacker\Packer();

	foreach ($containers as $key => $container) {
		$packer->addBox(pg_container_packer_box($key, $container, $items));
	}

	foreach ($items as $key => $item) {
		$packer->addItem(pg_container_packer_item($key, $item));
	}

	try {
		return $packer->pack()->count();
	} catch (Exception $e) {
		return $e->getMessage();
	}
}

function test_container_item_fits_only_kept_flat()
{
	$box = array('length' => '40.0000', 'width' => '40.0000', 'height' => '20.0000', 'weight' => '1.0000');

	// A tall item fits the box only on its side. BoxPacker keeps every
	// item flat, so the item was handed over and BoxPacker threw: checkout
	// got no real-time rate at all for the cart.
	$tall = array('length' => '10.0000', 'width' => '10.0000', 'height' => '40.0000', 'weight' => '2.0000');
	pg_assert_same(false, pg_container_item_fits($tall, $box), 'a tall item does not fit flat');
	pg_assert_same('Item 0 is too large to fit into any box', pg_test_container_pack(array($box), array($tall)), 'BoxPacker refuses it');

	// Length and width turn: 35 x 15 fits a 40 x 20 footprint either way round.
	$long = array('length' => '15', 'width' => '35', 'height' => '20', 'weight' => '0');
	pg_assert_same(true, pg_container_item_fits($long, array('length' => '40', 'width' => '20', 'height' => '20')), 'length and width turn');
	pg_assert_same(true, pg_container_item_fits($long, array('length' => '20', 'width' => '40', 'height' => '25')), 'either way round');
	pg_assert_same(false, pg_container_item_fits($long, array('length' => '40', 'width' => '14.9999', 'height' => '20')), 'too wide');
	pg_assert_same(false, pg_container_item_fits($long, array('length' => '40', 'width' => '20', 'height' => '19.9999')), 'too high');

	// An item without sizes fits every box.
	pg_assert_same(true, pg_container_item_fits(array('length' => '0', 'width' => '0', 'height' => '0'), $box), 'an item without sizes');

	// Every item the check lets through is packed.
	$items = array($long, $long, array('length' => '5', 'width' => '5', 'height' => '5', 'weight' => '1'));
	pg_assert_same(true, is_int(pg_test_container_pack(array($box), $items)), 'items that fit flat are packed');
}

function test_shipping_packs_with_the_container_packing_helpers()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/shipping.php');

	pg_assert_contains('pg_container_carrier_max_weight($service)', $source, 'the weight limit');
	pg_assert_contains('pg_container_item_fits($item, $container, $max_weight)', $source, 'the fit check');
	pg_assert_contains('pg_container_packer_box($key, $container, $container_items, $max_weight)', $source, 'the box');
	pg_assert_contains('pg_container_packer_item($key, $item)', $source, 'the item');
	pg_assert_same(false, strpos($source, 'new \\DVDoug\\BoxPacker\\Test'), 'no box or item of its own');
}

function test_container_weight_never_stops_packing()
{
	// The form takes a container weight up to 99999999.9999 lb; the box's
	// maximum weight was a fixed 9999999 lb, below such a container's own
	// weight, so nothing fitted and checkout got no real-time rate.
	$heavy = array('length' => '40', 'width' => '40', 'height' => '20', 'weight' => '99999999.9999');
	$items = array(
		array('length' => '5', 'width' => '5', 'height' => '5', 'weight' => '9999999'),
		array('length' => '5', 'width' => '5', 'height' => '5', 'weight' => '9999999'),
	);
	pg_assert_same(1, pg_test_container_pack(array($heavy), $items), 'a heavy container takes the items');

	$box = pg_container_packer_box(0, $heavy, $items);
	pg_assert_true($box->getMaxWeight() - $box->getEmptyWeight() >= 2 * 9999999, 'room for every item');
}

function test_container_load_stays_within_the_carriers_weight_limit()
{
	// USPS takes a parcel up to 70 lb, UPS up to 150 lb. Ten 20 lb items
	// fitted one large container: a 201 lb parcel the carrier refused, so
	// the cart got no real-time rate although every item alone had one.
	pg_assert_same(70.0, pg_container_carrier_max_weight('usps_priority'), 'USPS');
	pg_assert_same(150.0, pg_container_carrier_max_weight('ups_ground'), 'UPS');
	pg_assert_same(0.0, pg_container_carrier_max_weight('fedex_ground'), 'no limit known');
	pg_assert_same(0.0, pg_container_carrier_max_weight(''), 'no service');

	$box = array('length' => '40', 'width' => '40', 'height' => '40', 'weight' => '1');
	$item = array('length' => '5', 'width' => '5', 'height' => '5', 'weight' => '20');
	$items = array_fill(0, 10, $item);

	$packer = new \DVDoug\BoxPacker\Packer();
	$packer->addBox(pg_container_packer_box(0, $box, $items, 70));
	foreach ($items as $key => $one) {
		$packer->addItem(pg_container_packer_item($key, $one));
	}
	$heaviest = 0;
	foreach ($packer->pack() as $packed) {
		$heaviest = max($heaviest, $packed->getWeight());
	}
	pg_assert_true($heaviest > 0 && $heaviest <= 70, 'no packed container above 70 lb');

	// Without a limit the weight still never stops packing.
	pg_assert_same(1, pg_test_container_pack(array($box), $items), 'one container without a limit');

	// An item the container cannot carry within the limit is no container
	// item: handed over, BoxPacker would find no box and throw.
	pg_assert_same(true, pg_container_item_fits($item, $box, 70), 'a 20 lb item in a 1 lb container');
	pg_assert_same(true, pg_container_item_fits(array('weight' => '69') + $item, $box, 70), 'up to the limit');
	pg_assert_same(false, pg_container_item_fits(array('weight' => '69.5') + $item, $box, 70), 'container and item above the limit');
	pg_assert_same(true, pg_container_item_fits(array('weight' => '69.5') + $item, $box), 'no limit');
}
