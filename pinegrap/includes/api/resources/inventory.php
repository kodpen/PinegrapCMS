<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Stock, written the only way it is safe to write it.
//
// The endpoint this replaces read the current quantity into PHP, added or
// subtracted there, and wrote the result back. Two channels selling the last
// item at the same moment both read the same number and both wrote the same
// answer, so one sale disappeared and the shop oversold. That is not a rare
// race - it is precisely the moment stock matters.
//
// Here the arithmetic is in the statement, so the database applies both changes
// in turn and neither can be lost. The cast to SIGNED is not decoration:
// inventory_quantity is an unsigned column, and subtracting past zero from an
// unsigned value is an out-of-range error rather than a negative number, which
// is why the floor is applied with GREATEST inside the same expression.
//
// Stock is also where a retried call does real harm, so this endpoint is the
// main reason the Idempotency-Key header exists.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/outbound/webhooks.php');

// The stock history's filters and the transfer's check and writer.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');

// The largest stock level or change one call may name, either way. The route
// table declares the same bound for the single-product endpoint
// (inventory.write in includes/api/schema.php), where the router enforces it;
// a batch item is not a route parameter and is read by
// api_inventory_quantity() instead. Well inside the unsigned INT column, which
// the session's non-strict mode would otherwise clamp in silence.
if (!defined('API_INVENTORY_QUANTITY_LIMIT')) {
	define('API_INVENTORY_QUANTITY_LIMIT', 1000000);
}

// A batch item's quantity read the way the router reads the single endpoint's
// int parameter (api_validate_value()): a whole number, from JSON or from a
// numeric string, nothing after a decimal point. Returns the int, null when it
// is not a whole number, false when it is one outside the bound above.
function api_inventory_quantity($raw) {

	if (is_bool($raw) || !is_scalar($raw) || !is_numeric($raw) || ((string)(int)$raw !== trim((string)$raw))) {

		return null;

	}

	$quantity = (int)$raw;

	if (($quantity < -API_INVENTORY_QUANTITY_LIMIT) || ($quantity > API_INVENTORY_QUANTITY_LIMIT)) {

		return false;

	}

	return $quantity;

}

// Which product a batch item names: id, else sku (the product id under another
// name), else barcode. error is '' when one of them is there, 'missing' when
// none is, 'sku' when the only one sent is an sku that is no product id, and
// 'id' for an id that is no whole number but starts like one: (int) cast
// "500-BLK" to 500, so the stock of another product was written. Pure.
function api_inventory_item_target($item) {

	$text = function ($name) use ($item) {

		return (isset($item[$name]) && is_scalar($item[$name]) && !is_bool($item[$name])) ? trim((string)$item[$name]) : '';

	};

	$id = isset($item['id']) ? (int)$item['id'] : 0;

	if (($id > 0) && ($text('id') !== (string)$id)) {

		return array('id' => 0, 'barcode' => $text('barcode'), 'error' => 'id');

	}

	if (($id <= 0) && ctype_digit($text('sku')) && ((string)(int)$text('sku') === $text('sku'))) {

		$id = (int)$text('sku');

	}

	$error = '';

	if (($id <= 0) && ($text('barcode') === '')) {

		$error = (!isset($item['sku']) || (is_scalar($item['sku']) && ($text('sku') === ''))) ? 'missing' : 'sku';

	}

	return array('id' => max(0, $id), 'barcode' => $text('barcode'), 'error' => $error);

}

// The codes an item of the answer carries: the product's id, sku (the id as
// GET /products writes it) and the barcode sent. An item sent by its barcode
// keeps it in sku too, where it stood alone before barcode was answered, so a
// client that finds its row by that still does. Pure.
function api_inventory_item_codes($id, $barcode) {

	return array(
		'id'      => (int)$id,
		'sku'     => ($barcode !== '') ? (string)$barcode : (((int)$id > 0) ? (string)(int)$id : ''),
		'barcode' => (string)$barcode
	);

}

// The sentence for each of those errors.
function api_inventory_item_target_message($error) {

	if ($error === 'id') {

		return lang('id must be a whole number.');

	}

	if ($error === 'sku') {

		return lang('sku is the product\'s id here, a whole number, and not its name or code.');

	}

	return lang('Each item needs an id, an sku or a barcode.');

}

// The location a stock call names: 0 for none (the default location, or the
// total on a site without locations), the id when it is one of the site's
// locations, null when it is not.
function api_inventory_location($raw) {

	return pg_stock_requested_location($raw);

}

function api_inventory_write($params) {

	$location = api_inventory_location(isset($params['location']) ? $params['location'] : null);

	if ($location === null) {

		api_fail(422, 'location', lang('location is not a stock location of this site.'));

	}

	// The shelf address (includes/fn/product_bins.php), when one was sent,
	// checked before the stock moves: the router held it to the column's
	// length; what is left is text that is not UTF-8.
	$shelf = array_key_exists('shelf', $params) ? pg_bin_clean($params['shelf']) : null;

	if ($shelf === false) {

		api_fail(422, 'shelf', lang('shelf is not a shelf address this site can keep.'));

	}

	$result = api_inventory_apply((int)$params['id'], '', $params['op'], (int)$params['quantity'], true, api_dry_run_requested(), $location);

	if ($result['status'] === 'not_tracked') {

		api_fail(409, 'not_tracked', lang('This product does not track stock. Send op=set with a quantity to start tracking it.'));

	}

	if ($result['status'] === 'bundle') {

		api_fail(409, 'bundle', lang('This product is a bundle: its stock follows the products in it. Change their stock instead.'));

	}

	if ($result['status'] === 'closed') {

		api_fail(409, 'location_closed', pg_stock_closed_take_text(pg_stock_location_name($location)), 'location');

	}

	if ($result['status'] === 'refused') {

		api_fail(409, 'refused', lang('The stock could not be changed at this location: the change would pass the largest quantity it can hold.'));

	}

	if ($result['status'] !== 'ok') {

		api_fail_not_found(lang('Product'));

	}

	// The product was found and it tracks stock, which is everything this
	// endpoint can check without writing. The levels are not quoted back: they
	// would be the levels before the change, and a caller reading them as the
	// result is exactly the mistake worth not inviting.
	api_dry_run_stop('updated', 'inventory', array(
		'id'       => (int)$params['id'],
		'op'       => $params['op'],
		'quantity' => (int)$params['quantity'],
		'location' => $location
	) + (is_string($shelf) ? array('shelf' => $shelf) : array()));

	if (is_string($shelf) && pg_bins_ready()) {

		pg_bins_write((int)$params['id'], array(pg_bin_location_key($location) => $shelf));

		$result['inventory']['shelf'] = $shelf;

	}

	api_ok($result['inventory']);

}

// Marketplaces push stock in batches rather than one product at a time, so the
// batch is a first-class endpoint rather than something the caller loops over -
// two hundred separate requests would spend the rate ceiling on plumbing.
//
// Each item is reported on individually and a bad row does not throw away the
// good ones: a sync that fails wholesale because one product was deleted last
// week is a sync that stops running.
function api_inventory_bulk($params) {

	$items = $params['items'];

	// Checked once for the whole batch: every item below runs its own checks and
	// stops short of the write.
	$dry = api_dry_run_requested();

	$results = array();

	$applied = 0;

	foreach ($items as $index => $item) {

		if (!is_array($item)) {

			$results[] = array('index' => $index, 'status' => 'invalid', 'message' => lang('Each item must be an object.'));

			continue;

		}

		$target = api_inventory_item_target($item);

		if ($target['error'] !== '') {

			$results[] = array('index' => $index, 'status' => 'invalid', 'message' => api_inventory_item_target_message($target['error']));

			continue;

		}

		$id = $target['id'];

		$sku = $target['barcode'];

		$op = (isset($item['op']) && is_scalar($item['op'])) ? strtolower(trim((string)$item['op'])) : '';

		if ($op !== 'set' && $op !== 'adjust') {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array('status' => 'invalid', 'message' => lang('op must be set or adjust.'));

			continue;

		}

		$quantity = api_inventory_quantity(isset($item['quantity']) ? $item['quantity'] : null);

		if ($quantity === null) {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array('status' => 'invalid', 'message' => lang('quantity must be a whole number.'));

			continue;

		}

		if ($quantity === false) {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array('status' => 'invalid', 'message' => lang(array(
				'string' => 'quantity must be between {var:1} and {var:2}.',
				'vars'   => array(-API_INVENTORY_QUANTITY_LIMIT, API_INVENTORY_QUANTITY_LIMIT)
			)));

			continue;

		}

		$location = api_inventory_location(isset($item['location']) ? $item['location'] : null);

		if ($location === null) {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array('status' => 'invalid', 'message' => lang('location is not a stock location of this site.'));

			continue;

		}

		// A failure in one item (a lock held too long, a deadlock) ends that item
		// alone. Ending the call would give its Idempotency-Key back, and the
		// retry would adjust the items before it a second time.
		try {

			$outcome = api_inventory_apply($id, $sku, $op, $quantity, false, $dry, $location);

		} catch (Throwable $thrown) {

			api_fault_record($thrown);

			api_fault_roll_back();

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array(
				'status'  => 'failed',
				'message' => lang('This item could not be finished. Read the product\'s stock before you send it again.')
			);

			continue;

		}

		if ($outcome['status'] === 'ok') {

			$applied++;

			$entry = array('index' => $index)
				+ api_inventory_item_codes(($outcome['inventory'] === null) ? $id : $outcome['inventory']['id'], $sku)
				+ array('status' => 'ok');

			// Absent on a dry run rather than filled with the levels as they
			// stand: a caller that read those as the outcome would be reading the
			// state its own call did not produce.
			if ($outcome['inventory'] !== null) {

				$entry['inventory'] = $outcome['inventory'];

			}

			$results[] = $entry;

		} else {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $sku) + array(
				'status'  => $outcome['status'],
				'message' => ($outcome['status'] === 'closed')
					? pg_stock_closed_take_text(pg_stock_location_name($location))
					: (($outcome['status'] === 'refused')
					? lang('The stock could not be changed at this location: the change would pass the largest quantity it can hold.')
					: (($outcome['status'] === 'not_tracked')
					? lang('This product does not track stock. Send op=set with a quantity to start tracking it.')
					: (($outcome['status'] === 'bundle')
						? lang('This product is a bundle: its stock follows the products in it. Change their stock instead.')
						: lang('Product not found.'))))
			);

		}

	}

	// Every item has been resolved and judged, and nothing has been written.
	api_dry_run_stop('updated', 'inventory', array(
		'applied' => $applied,
		'total'   => count($items),
		'items'   => $results
	));

	$app = api_current_app();

	log_activity(lang(array(
		'string' => 'Stock for {var:1} of {var:2} products was changed through the API by the application {var:3} (key {var:4}).',
		'vars'   => array($applied, count($items), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	// 200 rather than 207: the batch itself succeeded, and every item carries
	// its own outcome. A partial failure is data here, not a transport error.
	api_ok(array(
		'applied' => $applied,
		'total'   => count($items),
		'items'   => $results
	));

}

// The stamp of a stock write: moved only when the write changes the level, the
// out of stock flag or, for a set ($tracks), tracking. MySQL reads the
// columns as the assignments before it left them, so it goes first in the SET
// list. With nothing changed the UPDATE touches no row, which is how the
// caller knows, also with a sale landing between its read and its write. Pure.
function api_inventory_stamp_sql($quantity_sql, $tracks) {

	return "timestamp = IF(" . ($tracks ? "inventory <> '1' OR " : '')
		. "inventory_quantity <> (" . $quantity_sql . ")"
		. " OR out_of_stock <> IF((" . $quantity_sql . ") <= 0, '1', '0'), UNIX_TIMESTAMP(), timestamp)";

}

// The stock of one product as a stock write answers it: its products row, and
// with stock per location the location written to (id, quantity).
function api_inventory_level($row, $stock_location) {

	return array(
		'id'           => (int)$row['id'],
		'tracked'      => ((int)$row['inventory'] === 1),
		'quantity'     => (int)$row['inventory_quantity'],
		'out_of_stock' => ((int)$row['out_of_stock'] === 1),
		'updated_at'   => function_exists('api_time') ? api_time($row['timestamp']) : (int)$row['timestamp']
	) + (($stock_location === null) ? array() : array(
		'location_id'       => $stock_location['id'],
		'location_quantity' => $stock_location['quantity']
	));

}

// Answers the stock of one product as it stands ($location_id 0 without stock
// per location): the retry of a change that was made and then failed.
function api_inventory_level_answer($id, $location_id) {

	$row = api_row("SELECT id, inventory, inventory_quantity, out_of_stock, timestamp
		FROM products WHERE id = '" . (int)$id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Product'));

	}

	api_ok(api_inventory_level($row, ($location_id > 0)
		? array('id' => (int)$location_id, 'quantity' => (int)(pg_stock_rows($id)[(int)$location_id] ?? 0))
		: null));

}

// One product, one change. Answers status 'ok' with the new stock,
// 'not_found', 'bundle' for a bundle (its stock is its components'),
// 'not_tracked' when an adjust was aimed at a product that does not track
// stock, or 'closed' when the change would take units from a location closed
// to sale.
//
// With stock per location a tracked product's units change at one location
// ($location, 0 for the default) through pg_stock_change(): an adjust stops
// at 0 there, as the total's GREATEST(0, ...) does, and nothing is taken from
// another location; the total follows from the product's rows.
//
// It also runs outside a request to the API: the supplier feed's sync
// (includes/fn/supplier_feed_sync.php) sets stock from the general job with
// its own $reason and $ref for the stock history. There the queries go
// through db() (pg_catalog_query()), as no API helper is loaded, and no
// application is named.
function api_inventory_apply($id, $sku, $op, $quantity, $write_log = true, $dry = false, $location = 0, $reason = 'api', $ref = null) {

	// The call for one product answers a failed query itself; in a batch it is
	// thrown, so the items before it keep their answer.
	$db = array('api' => $write_log && defined('PG_API_ENTRY'));

	$app = function_exists('api_current_app') ? api_current_app() : null;

	if ($id <= 0 && $sku !== '') {

		$id = (int)pg_catalog_query("SELECT product_id FROM product_barcodes
			WHERE barcode = '" . escape($sku) . "' LIMIT 1", 'value', $db);

	}

	if ($id <= 0) {

		return array('status' => 'not_found');

	}

	$product = pg_catalog_query("SELECT id, name, inventory, inventory_quantity FROM products WHERE id = '" . $id . "' LIMIT 1", 'row', $db);

	if (!is_array($product)) {

		return array('status' => 'not_found');

	}

	// A bundle's stock is a cache of its components' (includes/fn/bundles.php).
	if (pg_bundle_ids_among(array($id))) {

		return array('status' => 'bundle');

	}

	// An adjustment against a product that is not tracking stock is refused.
	//
	// A set says what the stock level is, which is a decision, and turning
	// tracking on with it is what the integrator meant. An adjust says "one
	// fewer than whatever there was" - and on an untracked product there was
	// nothing, so the arithmetic lands on zero, the flag says out of stock and
	// a gift card that was deliberately sold without a stock limit disappears
	// from the shop. Refusing says what to do instead; switching tracking on
	// quietly does not.
	if ($op !== 'set' && (int)$product['inventory'] !== 1) {

		return array('status' => 'not_tracked');

	}

	if ($op === 'set') {

		$new_quantity = ($quantity < 0) ? 0 : $quantity;

		$quantity_sql = "'" . $new_quantity . "'";

	} else {

		// The whole point of this file: the read, the arithmetic and the write
		// are one statement, and the floor at zero is inside it.
		$quantity_sql = "GREATEST(0, CAST(inventory_quantity AS SIGNED) + (" . (int)$quantity . "))";

	}

	// out_of_stock is assigned before the quantity, and the order is load bearing. MySQL
	// applies the assignments in an UPDATE from left to right and a later one
	// sees the values the earlier ones wrote, so computing the flag after
	// inventory_quantity had been set would apply the adjustment a second time
	// inside the flag's own expression. Evaluated first, the expression still
	// reads the quantity as it stands.
	//
	// Tracking is switched on by a set, and only by a set: stating a stock level
	// is the integrator saying this product has countable stock, so they do not
	// have to ask for tracking separately. An adjust never switches it on - see
	// above.
	$tracking_sql = ($op === 'set') ? "inventory = '1'" : 'inventory = inventory';

	// Units may be added at a location closed to sale, never taken from it:
	// asked here too, so a dry run answers the same and tracking is not
	// switched on by a set that is refused.
	if ($location && in_array((int)$location, pg_stock_closed_ids(pg_stock_locations()), true)
		&& (pg_stock_api_delta($op, $quantity, (int)(pg_stock_rows($id)[(int)$location] ?? 0)) < 0)) {

		return array('status' => 'closed');

	}

	// A dry run stops on this line. Everything above it is a check - the product
	// exists, and it tracks stock unless this is a set - and everything below it
	// writes. The caller is told the item would have been applied and is given
	// no levels, because the only levels this function could offer are the ones
	// from before the change it did not make.
	if ($dry) {

		return array('status' => 'ok', 'inventory' => null);

	}

	$stock_location = null;

	if (pg_stock_has_locations()) {

		// A set switches tracking on first: the writer keeps rows only for a
		// product that tracks stock, and seeds its default row from the total.
		if ((int)$product['inventory'] !== 1) {

			pg_catalog_query("UPDATE products SET inventory = '1' WHERE id = '" . $id . "' LIMIT 1", 'exec', $db);

		}

		$location_id = $location ? (int)$location : pg_stock_default_location();

		$change = pg_stock_change_from_row($id, $location_id,
			function ($at_location) use ($op, $quantity) {
				return pg_stock_api_delta($op, $quantity, $at_location);
			},
			$reason, ($ref !== null) ? (string)$ref : (string)(is_array($app) && isset($app['api_key']) ? $app['api_key'] : ''));

		if (!$change['ok']) {

			return array('status' => ($change['error'] === 'closed') ? 'closed' : 'refused');

		}

		$stock_rows = pg_stock_rows($id);

		$stock_location = array(
			'id'       => $location_id,
			'name'     => pg_stock_location_name($location_id),
			'quantity' => isset($stock_rows[$location_id]) ? (int)$stock_rows[$location_id] : 0
		);

		$moved = ((int)$change['delta'] !== 0) || ((int)$product['inventory'] !== 1);

		pg_catalog_query("UPDATE products
			SET " . ($moved ? "timestamp = UNIX_TIMESTAMP()" : api_inventory_stamp_sql('inventory_quantity', false)) . ",
			    " . pg_stock_out_flag_sql('inventory_quantity') . "
			WHERE id = '" . $id . "'
			LIMIT 1", 'exec', $db);

		$changed = $moved || (mysqli_affected_rows(db::$con) > 0);

	} else {

		pg_catalog_query("UPDATE products
			SET " . api_inventory_stamp_sql($quantity_sql, $op === 'set') . ",
			    " . pg_stock_out_flag_sql($quantity_sql) . ",
			    inventory_quantity = " . $quantity_sql . ",
			    " . $tracking_sql . "
			WHERE id = '" . $id . "'
			LIMIT 1", 'exec', $db);

		$changed = (mysqli_affected_rows(db::$con) > 0);

	}

	// The change is made: a call that fails below is not run again under its
	// Idempotency-Key. Only the call for one product has a log line of its own.
	if ($write_log && function_exists('api_idempotency_written')) {

		api_idempotency_written('api_inventory_level_answer', array($id, ($stock_location === null) ? 0 : $stock_location['id']));

	}

	// Units that came in go to the orders that already wait for them first; the
	// answer and the events carry what is left. A supplier's feed says what the
	// supplier holds, so nothing came into the shop.
	if ($reason !== 'supplier_feed') {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

		if ((pg_stock_give_waiting($id, ((int)$product['inventory'] === 1) ? (int)$product['inventory_quantity'] : null) > 0) && ($stock_location !== null)) {

			$stock_location['quantity'] = (int)(pg_stock_rows($id)[$stock_location['id']] ?? 0);

		}

	}

	$row = pg_catalog_query("SELECT id, inventory, inventory_quantity, out_of_stock, timestamp
		FROM products WHERE id = '" . $id . "' LIMIT 1", 'row', $db);

	// A batch writes one summary line instead of one line per product: the
	// activity log is a per-user list with a fixed ceiling, and two hundred
	// stock rows would push everything else out of it.
	if ($write_log && is_array($app)) {

		log_activity(lang(array(
			'string' => 'Stock for product ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
			'vars'   => array($product['name'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

	}

	$answer = array('status' => 'ok', 'inventory' => api_inventory_level($row, $stock_location));

	// A level sent again as it stands is no event: a push of the whole stock
	// would tell every subscriber, and the marketplaces, of every product.
	if (!$changed) {

		return $answer;

	}

	$stock_event = array(
		'product_id' => (int)$row['id'],
		'quantity'   => (int)$row['inventory_quantity'],
		'out_of_stock' => ((int)$row['out_of_stock'] === 1)
	) + pg_stock_event_location_fields($stock_location);

	// pg_announce() keeps it for the Workspace too, so its flows may
	// start on it; a second pg_event_record() would start them twice.
	pg_announce('inventory.changed', $stock_event, array('listeners' => false));

	// The announcement above skips pg_announce(), whose listeners hear the
	// site's other stock writers; a product back in stock is told here.
	if (function_exists('pg_stock_notify_heard')) {
		pg_stock_notify_heard('inventory.changed', $stock_event);
	}

	// Crossing the low-stock line, announced once.
	//
	// On the crossing rather than on every write: a product sitting at two with
	// a threshold of five would otherwise produce an event on every sale, and a
	// reorder notice that arrives four times a day stops being read. The line is
	// the product's own minimum, else the store's threshold; with neither
	// nothing is crossed, and the product has to track stock -
	// a gift card that was deliberately sold without a stock limit has no low
	// to cross. A set that switches tracking on had no level before, so a
	// count at or under the line is a crossing, as for every other writer
	// (pg_product_stock_low_crossed()).
	$threshold = pg_product_stock_low_line_of((int)$row['id']);

	$low_before = ((int)$product['inventory'] === 1) ? (int)$product['inventory_quantity'] : null;

	if (((int)$row['inventory'] === 1)
		&& pg_product_stock_low_crossed($threshold, $low_before, (int)$row['inventory_quantity'])) {

		$low_event = array(
			'product_id' => (int)$row['id'],
			'name'       => $product['name'],
			'quantity'   => (int)$row['inventory_quantity'],
			'threshold'  => $threshold
		) + pg_stock_event_location_fields($stock_location);

		pg_announce('stock.low', $low_event, array('listeners' => false));

	}

	// The same fact, going the other way. A shop whose stock is driven by one
	// marketplace's API has to have the others told about it, and this is the
	// point where that is known.
	if (function_exists('pg_marketplace_product_changed')) {

		pg_marketplace_product_changed((int)$row['id']);

	}

	return $answer;

}

// Stock per location (includes/fn/stock_locations.php). A product's quantity
// is the sum of its locations' units; the endpoints below read the locations,
// the units at each, and move units between two of them.

// One stock location as the API shows it.
function api_inventory_location_present(array $row) {

	return array(
		'id'         => (int)$row['id'],
		'name'       => (string)$row['name'],
		'address'    => (string)$row['address'],
		'enabled'    => ((int)$row['enabled'] === 1),
		'is_default' => ((int)$row['is_default'] === 1),
		'sort_order' => (int)$row['sort_order'],
		'closed_to_sale' => pg_stock_location_is_closed($row)
	);

}

// How a location that cannot be closed to sale (or opened) answers, from
// pg_stock_location_set_closed()'s error words: status, code, field. Pure.
function api_inventory_location_refusal($error) {

	switch ($error) {

		case 'default':
			return array(409, 'location_default', 'closed_to_sale');

		case 'method':
			return array(409, 'location_in_use', 'closed_to_sale');

		case 'not_ready':
			return array(503, 'service_unavailable', null);

	}

	return array(409, 'refused', null);

}

// Closes a stock location to sale or opens it, as the Stock locations card of
// the settings does (pg_stock_location_set_closed()).
function api_inventory_location_update($params) {

	$id = (int)$params['id'];
	$closed = (bool)$params['closed_to_sale'];
	$location = null;

	foreach (pg_stock_locations() as $row) {

		if ((int)$row['id'] === $id) {

			$location = $row;

		}

	}

	if ($location === null) {

		api_fail_not_found(lang('Stock Location'));

	}

	$methods = pg_stock_location_methods()[$id] ?? array();
	$error = '';

	if (!pg_stock_closed_ready()) {

		$error = 'not_ready';

	} elseif ($closed && !pg_stock_location_is_closed($location)) {

		$error = pg_stock_close_refusal($id, pg_stock_default_location(), array($id => $methods));

	}

	if ($error === '') {

		api_dry_run_stop('updated', 'stock_location', array('id' => $id, 'closed_to_sale' => $closed));

		$done = pg_stock_location_set_closed($id, $closed, 'api');
		$error = $done['error'];

	}

	if ($error !== '') {

		list($status, $code, $field) = api_inventory_location_refusal($error);

		api_fail($status, $code, pg_stock_close_refusal_text($error, (string)$location['name'], $methods), $field);

	}

	if ($done['changed']) {

		$app = api_current_app();

		log_activity($closed
			? lang(array('string' => 'Stock location {var:1} was closed to sale through the API by the application {var:2} (key {var:3}).', 'vars' => array($location['name'], $app['name'], $app['api_key'])))
			: lang(array('string' => 'Stock location {var:1} was opened to sale through the API by the application {var:2} (key {var:3}).', 'vars' => array($location['name'], $app['name'], $app['api_key']))),
			$app['owner']['username']);

	}

	api_ok(api_inventory_location_present(array('closed_to_sale' => $closed ? 1 : 0) + $location));

}

// One product's stock level. $rows is location id => units (the product's
// product_stock rows), $location_ids the site's locations in their order,
// $only one location to show (0: all). A product without rows holds its total
// at the default location, as the checkout counts it (pg_stock_available_at()).
function api_inventory_level_present(array $product, array $rows, array $location_ids, $default_id, $only) {

	$locations = array();

	foreach (($only ? array((int)$only) : $location_ids) as $location_id) {

		$locations[] = array(
			'location_id' => (int)$location_id,
			'quantity'    => pg_stock_available_at($rows, $location_id, $default_id, $product['inventory_quantity'])
		);

	}

	return array(
		'product_id'   => (int)$product['id'],
		'name'         => (string)$product['name'],
		'quantity'     => (int)$product['inventory_quantity'],
		'out_of_stock' => ((int)$product['out_of_stock'] === 1),
		'locations'    => $locations
	);

}

// A bundle's units at each location: how many the components kept there
// allow (pg_bundle_stock()), as the checkout counts it at the order's
// location. Its own product_stock rows are never kept up. $components are
// pg_bundle_items() rows, $rows product id => (location id => units). Pure.
function api_inventory_bundle_rows(array $components, array $rows, array $location_ids, $default_id) {

	return pg_bundle_stock_by_location($components, $rows, $location_ids, $default_id);

}

function api_inventory_locations_list($params) {

	$out = array();

	foreach (pg_stock_locations() as $row) {

		if (isset($params['enabled']) && (((int)$row['enabled'] === 1) !== (bool)$params['enabled'])) {

			continue;

		}

		$out[] = api_inventory_location_present($row);

	}

	api_ok_list($out, max(1, count($out)), null);

}

// The conditions of GET /inventory without its cursor: products that track
// stock, out of the Recycle Bin when the catalogue has one ($bin), and the
// product and stock filters. With bundles on the site ($bundles) a bundle is at
// a location when the components kept there allow one
// (api_inventory_bundle_rows()). Pure.
function api_inventory_list_where($params, $location, $default_id, $bin, $bundles = false) {

	$where = array("products.inventory = '1'");

	// A product in the catalogue Recycle Bin is deleted as far as the shop is
	// concerned: GET /products leaves it out, so this list does too, or a
	// stock sync would keep offering a product the shop no longer sells.
	if ($bin) {

		$where[] = "products.recycled = '0'";

	}

	if (!empty($params['product_id'])) {

		$where[] = "products.id = '" . (int)$params['product_id'] . "'";

	}

	if (isset($params['in_stock'])) {

		if ($location) {

			// Units at the location: its row, or the whole total at the
			// default for a product that has no rows yet.
			$held = "(EXISTS (SELECT 1 FROM product_stock AS held
					WHERE held.product_id = products.id AND held.location_id = '" . (int)$location . "' AND held.quantity > 0)"
				. (((int)$location === (int)$default_id)
					? " OR (products.inventory_quantity > 0 AND NOT EXISTS (SELECT 1 FROM product_stock AS seeded WHERE seeded.product_id = products.id))"
					: '')
				. ")";

			if ($bundles) {

				$total = ((int)$location === (int)$default_id)
					? "IF(EXISTS (SELECT 1 FROM product_stock AS part_seeded WHERE part_seeded.product_id = parts.id), 0, parts.inventory_quantity)"
					: "0";

				$held = "((products.bundle <> '1' AND " . $held . ")
					OR (products.bundle = '1'
						AND EXISTS (SELECT 1 FROM product_bundle_items AS contents WHERE contents.bundle_id = products.id)
						AND NOT EXISTS (SELECT 1 FROM product_bundle_items AS contents
							INNER JOIN products AS parts ON parts.id = contents.product_id
							LEFT JOIN product_stock AS part_held ON part_held.product_id = parts.id AND part_held.location_id = '" . (int)$location . "'
							WHERE contents.bundle_id = products.id AND parts.inventory = '1'
								AND COALESCE(part_held.quantity, " . $total . ") < GREATEST(1, contents.quantity))))";

			}

			$where[] = $params['in_stock'] ? $held : "NOT " . $held;

		} else {

			$where[] = $params['in_stock'] ? "products.inventory_quantity > 0" : "products.inventory_quantity <= 0";

		}

	}

	return $where;

}

function api_inventory_list($params) {

	require_once(dirname(__FILE__) . '/products.php');

	$location = api_inventory_location(isset($params['location']) ? $params['location'] : null);

	if ($location === null) {

		api_fail(422, 'location', lang('location is not a stock location of this site.'), 'location');

	}

	$location_ids = array();

	foreach (pg_stock_locations() as $row) {

		$location_ids[] = (int)$row['id'];

	}

	$default_id = pg_stock_default_location();

	$where = api_inventory_list_where($params, $location, $default_id, api_catalog_bin_columns(), pg_bundles_ready());

	// sort=newest walks the product id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('', 'products.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$products = api_rows("SELECT products.id, products.name, products.inventory_quantity, products.out_of_stock
		FROM products
		WHERE " . implode(' AND ', $where) . "
		ORDER BY " . api_list_order_sql('', 'products.id', $descending) . "
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($products) > $limit) {

		array_pop($products);

		$last = end($products);

		$next = api_list_cursor_encode((int)$last['id'], (int)$last['id'], $descending);

	}

	// The page's rows in one read, not one per product.
	$rows = array();

	if ($products && $location_ids) {

		$ids = array();

		foreach ($products as $product) {

			$ids[] = (int)$product['id'];

		}

		foreach (api_rows("SELECT product_id, location_id, quantity FROM product_stock
			WHERE product_id IN (" . implode(',', $ids) . ")") as $row) {

			$rows[(int)$row['product_id']][(int)$row['location_id']] = (int)$row['quantity'];

		}

		$contents = pg_bundle_items_of(array_keys(pg_bundle_ids_among($ids)));

		$component_rows = pg_bundle_part_rows($contents);

		foreach ($contents as $bundle_id => $components) {

			$rows[(int)$bundle_id] = api_inventory_bundle_rows($components, $component_rows, $location_ids, $default_id);

		}

	}

	$out = array();

	foreach ($products as $product) {

		$out[] = api_inventory_level_present($product,
			isset($rows[(int)$product['id']]) ? $rows[(int)$product['id']] : array(),
			$location_ids, $default_id, $location);

	}

	api_ok_list($out, $limit, $next);

}

// One row of the stock history (stock_moves) as the API shows it. $names is
// location id => name; a location id it lacks keeps a null name.
function api_stock_move_present(array $row, array $names) {

	$location_id = (int)$row['location_id'];

	return array(
		'id'             => (int)$row['id'],
		'product_id'     => (int)$row['product_id'],
		'product_name'   => (isset($row['product_name']) && $row['product_name'] !== null) ? (string)$row['product_name'] : null,
		'location_id'    => $location_id,
		'location_name'  => isset($names[$location_id]) ? (string)$names[$location_id] : null,
		'delta'          => (int)$row['delta'],
		'quantity_after' => (int)$row['quantity_after'],
		'reason'         => (string)$row['reason'],
		'ref'            => (string)$row['ref'],
		'note'           => (string)$row['note'],
		'user_id'        => ((int)$row['user_id'] > 0) ? (int)$row['user_id'] : null,
		'created_at'     => api_time($row['created_at'])
	);

}

// The WHERE of GET /inventory/moves: the history screen's filters
// (pg_stock_move_filters(), pg_stock_move_condition()) for product, location
// and reason, the period as moments (from and to are unix stamps the router
// read; a bare day as to counts to its end), and the page's cursor ($before:
// ids below it). $escape quotes a string value (pg_db_bind()). Pure.
function api_inventory_moves_where(array $params, array $location_ids, $before, $escape = 'e') {

	$filters = pg_stock_move_filters(array(
		'product_id'  => isset($params['product_id']) ? (int)$params['product_id'] : 0,
		'location_id' => isset($params['location']) ? (int)$params['location'] : 0,
		'reason'      => isset($params['reason']) ? (string)$params['reason'] : ''
	), $location_ids);

	$condition = pg_stock_move_condition($filters);

	$sql = array($condition['sql']);
	$values = $condition['params'];

	if (isset($params['from']) && $params['from'] !== null && $params['from'] !== '') {

		$sql[] = 'stock_moves.created_at >= ?';
		$values[] = (int)$params['from'];

	}

	if (isset($params['to']) && $params['to'] !== null && $params['to'] !== '') {

		$sql[] = 'stock_moves.created_at <= ?';
		$values[] = (int)$params['to'];

	}

	if ($before) {

		$sql[] = 'stock_moves.id < ?';
		$values[] = (int)$before;

	}

	return pg_db_bind(implode(' AND ', $sql), $values, $escape);

}

function api_inventory_moves($params) {

	if (!pg_stock_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$names = array();

	foreach (pg_stock_locations() as $row) {

		$names[(int)$row['id']] = (string)$row['name'];

	}

	// An unknown location is refused, not read as "every location" the way
	// the screen's filter drops it: a client would take the whole history
	// for one location's.
	if (!empty($params['location']) && !isset($names[(int)$params['location']])) {

		api_fail(422, 'location', lang('location is not a stock location of this site.'), 'location');

	}

	$before = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

	}

	$where = api_inventory_moves_where($params, array_keys($names), $before);

	if ($where === null) {

		api_fail_server('The stock history filter could not be built.');

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT stock_moves.id, stock_moves.product_id, stock_moves.location_id, stock_moves.delta,
			stock_moves.quantity_after, stock_moves.reason, stock_moves.ref, stock_moves.note,
			stock_moves.user_id, stock_moves.created_at, products.name AS product_name
		FROM stock_moves
		LEFT JOIN products ON products.id = stock_moves.product_id
		WHERE " . $where . "
		ORDER BY stock_moves.id DESC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_stock_move_present($row, $names);

	}

	api_ok_list($out, $limit, $next);

}

// How a refused transfer answers, from pg_stock_transfer()'s and
// pg_stock_change()'s error words: status, code, field.
function api_inventory_transfer_refusal($error) {

	switch ($error) {

		case 'quantity':
			return array(422, 'validation_failed', 'quantity');

		case 'from':
			return array(422, 'location', 'from');

		case 'to':
		case 'location':
			return array(422, 'location', 'to');

		case 'same':
			return array(422, 'validation_failed', 'to');

		case 'to_disabled':
			return array(409, 'location_disabled', 'to');

		case 'not_enough':
			return array(409, 'not_enough', 'quantity');

		case 'untracked':
			return array(409, 'not_tracked', null);

		case 'no_locations':
			return array(409, 'no_locations', null);

		case 'recycled':
			return array(409, 'already_recycled', null);

	}

	return array(409, 'refused', null);

}

function api_inventory_transfer_fail($error) {

	list($status, $code, $field) = api_inventory_transfer_refusal($error);

	api_fail($status, $code, pg_stock_transfer_error_text($error), $field);

}

function api_inventory_transfer($params) {

	$product_id = (int)$params['product_id'];

	$product = api_row("SELECT id, name, inventory, inventory_quantity FROM products WHERE id = '" . $product_id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	if (pg_bundle_ids_among(array($product_id))) {

		api_fail(409, 'bundle', lang('This product is a bundle: its stock follows the products in it. Change their stock instead.'));

	}

	// A product in the Recycle Bin keeps its stock, as pg_stock_transfer()
	// refuses it; asked here too, so a dry run answers the same.
	if (pg_catalog_product_binned($product_id)) {

		api_inventory_transfer_fail('recycled');

	}

	if (!pg_stock_has_locations()) {

		api_inventory_transfer_fail('no_locations');

	}

	if ((int)$product['inventory'] !== 1) {

		api_inventory_transfer_fail('untracked');

	}

	$check = pg_stock_transfer_check($params['from'], $params['to'], $params['quantity'], pg_stock_locations());

	if (!$check['ok']) {

		api_inventory_transfer_fail($check['error']);

	}

	// What the location holds now; the writer checks it again under its lock,
	// so a sale in between is still refused there.
	$held = pg_stock_available_at(pg_stock_rows($product_id), $check['from'], pg_stock_default_location(), $product['inventory_quantity']);

	if ($held < $check['quantity']) {

		api_inventory_transfer_fail('not_enough');

	}

	api_dry_run_stop('updated', 'inventory', array(
		'product_id' => $product_id,
		'from'       => $check['from'],
		'to'         => $check['to'],
		'quantity'   => $check['quantity']
	));

	$app = api_current_app();

	$moved = pg_stock_transfer($product_id, $check['from'], $check['to'], $check['quantity'],
		isset($params['note']) ? (string)$params['note'] : '',
		array('user_id' => (int)$app['owner']['id']));

	if (!$moved['ok']) {

		api_inventory_transfer_fail($moved['error']);

	}

	$answer = array(
		'product_id' => $product_id,
		'quantity'   => $check['quantity'],
		'from'       => array('location_id' => $check['from'], 'quantity' => (int)$moved['from']['after']),
		'to'         => array('location_id' => $check['to'], 'quantity' => (int)$moved['to']['after']),
		'total'      => (int)$moved['to']['total'],
		'ref'        => $moved['ref']
	);

	api_idempotency_written('api_ok', array($answer));

	log_activity(lang(array(
		'string' => 'Stock of product ({var:1}) was moved between locations through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($product['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok($answer);

}

function api_stock_location_schema() {

	return array(
		'id'         => 'integer',
		'name'       => 'string',
		'address'    => 'string',
		'enabled'    => 'boolean',
		'is_default' => 'boolean',
		'sort_order' => 'integer',
		'closed_to_sale' => 'boolean'
	);

}

function api_stock_level_schema() {

	return array(
		'product_id'   => 'integer',
		'name'         => 'string',
		'quantity'     => 'integer',
		'out_of_stock' => 'boolean',
		'locations'    => array(array(
			'location_id' => 'integer',
			'quantity'    => 'integer'
		))
	);

}

function api_stock_move_schema() {

	return array(
		'id'             => 'integer',
		'product_id'     => 'integer',
		'product_name'   => 'string?',
		'location_id'    => 'integer',
		'location_name'  => 'string?',
		'delta'          => 'integer',
		'quantity_after' => 'integer',
		'reason'         => 'string',
		'ref'            => 'string',
		'note'           => 'string',
		'user_id'        => 'integer?',
		'created_at'     => 'datetime?'
	);

}

function api_stock_transfer_schema() {

	return array(
		'product_id' => 'integer',
		'quantity'   => 'integer',
		'from'       => array('location_id' => 'integer', 'quantity' => 'integer'),
		'to'         => array('location_id' => 'integer', 'quantity' => 'integer'),
		'total'      => 'integer',
		'ref'        => 'string'
	);

}

// What the two stock endpoints answer with, declared for the OpenAPI document.
// One product returns the block itself; the batch returns a count and one
// outcome per item, because a partial failure is data here and not an error.
function api_inventory_schema() {

	return array(
		'id'           => 'integer',
		'tracked'      => 'boolean',
		'quantity'     => 'integer',
		'out_of_stock' => 'boolean',
		'updated_at'   => 'datetime?',
		'location_id'       => 'integer?',
		'location_quantity' => 'integer?',
		'shelf'             => 'string?'
	);

}

function api_inventory_batch_schema() {

	return array(
		'applied' => 'integer',
		'total'   => 'integer',
		'items'   => array(array(
			'index'     => 'integer',
			'id'        => 'integer',
			'sku'       => 'string',
			'barcode'   => 'string',
			'status'    => 'string',
			'message'   => 'string',
			'inventory' => 'Inventory'
		))
	);

}
