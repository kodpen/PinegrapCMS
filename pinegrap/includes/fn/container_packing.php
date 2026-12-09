<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout's container packing (get_shipping_realtime_rate() in
 * shipping.php): which items may go into a container, and the BoxPacker box
 * and item made of a container and a cart item. Sizes are inches and
 * weights pounds, as stored.
 *
 * BoxPacker is told to keep every item flat: only length and width turn,
 * the height stays the height. An item handed to it that fits no box
 * makes it throw, and the cart then gets no real-time rate, so the check
 * of which items go in follows the same rule.
 *
 * Loaded where it is needed (require_once), not by functions.php; the
 * BoxPacker classes (includes/boxpacker/init.php) are loaded by the caller.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The heaviest parcel a carrier takes, in pounds: USPS 70, UPS 150, 0 for a
 * service without a known limit. A packed container above it is refused by
 * the carrier, and the cart then gets no real-time rate. Pure.
 *
 * @param string $service  shipping_methods.service, e.g. 'usps_priority'
 * @return float
 */
function pg_container_carrier_max_weight($service)
{
    $service = (string) $service;

    if (strncmp($service, 'usps', 4) === 0) {
        return 70.0;
    }

    if (strncmp($service, 'ups', 3) === 0) {
        return 150.0;
    }

    return 0.0;
}

/**
 * Whether an item fits a container kept flat: its height within the
 * container's height, its length and width within the container's length
 * and width either way round, and with a weight limit, the container and
 * the item within it. Pure.
 *
 * @param array $item        length, width, height, weight
 * @param array $container   length, width, height, weight
 * @param float $max_weight  The carrier's parcel limit in pounds, 0 for none
 * @return bool
 */
function pg_container_item_fits(array $item, array $container, $max_weight = 0)
{
    // The same sum BoxPacker makes (the box's maximum less its empty
    // weight), so an item let through here always has a box there.
    if (($max_weight > 0)
        && ((float) ($item['weight'] ?? 0) > (float) $max_weight - (float) ($container['weight'] ?? 0))) {
        return false;
    }

    $footprint = array((float) ($item['length'] ?? 0), (float) ($item['width'] ?? 0));
    $floor = array((float) ($container['length'] ?? 0), (float) ($container['width'] ?? 0));
    rsort($footprint);
    rsort($floor);

    return ((float) ($item['height'] ?? 0) <= (float) ($container['height'] ?? 0))
        && ($footprint[0] <= $floor[0])
        && ($footprint[1] <= $floor[1]);
}

/**
 * The BoxPacker box of a container: inner and outer sizes alike (a
 * container has one set of sizes), its height as the depth.
 *
 * @param mixed $reference   The container's key in the caller's list
 * @param array $container   length, width, height, weight
 * @param array $items       The items to pack (length, width, height, weight)
 * @param float $max_weight  The carrier's parcel limit in pounds, 0 for none
 * @return \DVDoug\BoxPacker\TestBox
 */
function pg_container_packer_box($reference, array $container, array $items = array(), $max_weight = 0)
{
    $width = (float) $container['width'];
    $length = (float) $container['length'];
    $height = (float) $container['height'];

    // A container has no weight limit of its own, so the box takes its own
    // weight and every item. A fixed limit (9999999) sat below the weight
    // of a container the form takes, and then nothing was packed.
    $empty = (float) $container['weight'];
    $load = 0.0;
    foreach ($items as $item) {
        $load += max(0.0, (float) ($item['weight'] ?? 0));
    }

    $max = $empty + $load + 1;

    // The carrier refuses a heavier parcel, so BoxPacker fills the
    // container up to the carrier's limit and opens another for the rest.
    if ($max_weight > 0) {
        $max = min($max, (float) $max_weight);
    }

    return new \DVDoug\BoxPacker\TestBox($reference, $width, $length, $height, $empty, $width, $length, $height, $max);
}

/**
 * The BoxPacker item of a cart item, kept flat (BoxPacker's turning over
 * of items, "3D rotation", packed two 24 x 12 x 18 items into a
 * 28 x 18 x 24 box).
 *
 * @param mixed $reference  The item's key in the caller's list
 * @param array $item       length, width, height, weight
 * @return \DVDoug\BoxPacker\TestItem
 */
function pg_container_packer_item($reference, array $item)
{
    return new \DVDoug\BoxPacker\TestItem($reference, (float) $item['width'], (float) $item['length'], (float) $item['height'], (float) $item['weight'], true);
}
