<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Bringing an order in from a marketplace.
//
// Writing an order is normally the checkout's job, and the checkout is seven
// thousand lines that assume a session, a cart, a browser and a payment
// gateway. None of that exists here: this runs from cron, with no session and
// no logged-in user, and the sale already happened somewhere else and was
// already paid for. So the three rows are written directly rather than through
// initialize_order() and add_order_item(), which read the cart out of
// $_SESSION and would have to be lied to.
//
// What is deliberately NOT done, and why. The checkout fires about thirty side
// effects; almost none of them belong to a sale that was made on somebody
// else's website:
//
//   No order receipt e-mail. The marketplace has already sent one, and it is
//   the marketplace's customer. A second receipt from a shop the buyer did not
//   think they were buying from is at best confusing.
//
//   No auto-registration, no reward points, no gift card issuance, no e-mail
//   campaigns, no offers. All of them are storefront mechanics, and the buyer
//   never saw the storefront. Offers in particular would re-price the order
//   against rules the marketplace knew nothing about, and the marketplace's
//   price is the price that was actually charged.
//
//   No payment. There is nothing to charge - the money is the marketplace's to
//   collect and to settle.
//
// What IS done: the stock comes off, which is the whole point of importing the
// order at all, and that in turn queues the new quantity back out to every
// other marketplace this product is listed on. The operator is notified the
// same way a web order notifies them, because an order that arrives silently is
// an order that ships late.

if (!defined('PG_INIT_LOADED')) {

	exit;

}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(dirname(__FILE__) . '/connectors/base.php');
require_once(dirname(__FILE__) . '/webhooks.php');

// Import one package. Answers array('ok', 'order_id', 'error', 'skipped').
//
// $package is the normalised shape a connector answers with:
//
//   remote_order_id    their order number, shown to the customer
//   remote_package_id  the unit that ships, and the unit this is keyed on
//   remote_status      their word for where it is
//   placed_at          unix seconds: the feed's modification time, kept as
//                      the map row's remote_timestamp, where "Try again"
//                      moves the pull cursor back to
//   ordered_at         optional unix seconds: when the buyer placed the order;
//                      the order is dated by it (mp_order_date())
//   customer           array(first_name, last_name, email, phone, company,
//                      and optionally nickname: the buyer's marketplace name)
//   billing            array(address_1, address_2, city, state, zip, country)
//   shipping_address   the same shape, plus district (the town, written to
//                      ship_tos.district), or an empty array
//   currency           three letters
//   notice             optional: a note kept on the map row (last_error) once
//                      the order is written, e.g. that no address was given
//   lines              array of array(remote_line_id, code, name, quantity,
//                      price, tax, discount, and optionally discount_total
//                      and sku)
//
// price, tax and discount are minor units PER UNIT, because that is what
// order_items stores and converting once here is better than three connectors
// each getting it wrong differently. discount_total, when a connector gives it,
// is the whole line's discount and is used instead of discount x quantity: a
// marketplace that discounts the line rather than the unit has an amount that
// does not always divide by the quantity.
//
// code is the provider's key for the product (the seller's code on n11, the
// barcode on Trendyol); sku, when a connector gives it, is the seller's own
// code beside a barcode, which is the product's name here.
function mp_import_order($account, $package) {

	$account_id = (int) $account['id'];

	$package_id = isset($package['remote_package_id']) ? trim((string)$package['remote_package_id']) : '';

	if ($package_id === '') {

		return array('ok' => false, 'order_id' => 0, 'skipped' => false,
			'error' => lang('The marketplace sent an order with no package number.'));

	}

	// Claimed before anything is written.
	//
	// The unique key on (account_id, remote_package_id) is what makes this
	// idempotent: there are no transactions on these tables, so the only
	// protection against importing an order twice is a row that already exists
	// saying somebody is importing it. A write that stops after this point
	// leaves a row in 'importing' with no order; mp_import_settle() says what
	// became of it, at once after an error (mp_import_order_caught()) and an
	// hour later when the process itself was ended (mp_import_settle_left()).
	$existing = db_item("SELECT id, order_id, status, remote_timestamp, lines_json, last_error FROM marketplace_order_map
		WHERE (account_id = '" . e($account_id) . "') AND (remote_package_id = '" . e($package_id) . "')");

	if ($existing) {

		// A package refused before any order was written - most often a line
		// no product here matched - is taken again, so matching the product
		// and letting the feed hand the package back is enough to bring it in.
		// The UPDATE is the claim: only a row still 'failed' with no order, and
		// a pass that loses the race to it changes nothing. An 'importing' row
		// with no order is left alone; it may be a write in progress, or one
		// that stopped half-way, which mp_import_settle() looks into.
		if (($existing['status'] === 'failed') && !(int)$existing['order_id']) {

			db("UPDATE marketplace_order_map
				SET status = 'importing',
					remote_order_id = '" . e(mb_substr((string)$package['remote_order_id'], 0, 64)) . "',
					remote_status = '" . e(mb_substr((string)$package['remote_status'], 0, 40)) . "',
					lines_json = '" . e(json_encode($package['lines'])) . "',
					remote_timestamp = '" . e((int)$package['placed_at']) . "',
					last_error = '',
					updated_timestamp = UNIX_TIMESTAMP()
				WHERE (id = '" . e((int)$existing['id']) . "') AND (status = 'failed') AND (order_id = 0)");

			if (mysqli_affected_rows(db::$con) === 1) {

				return mp_import_claimed($account, $package, (int)$existing['id']);

			}

		}

		// A copy older than the state already applied changes nothing. The
		// pull reads in modification order, but a webhook delivery is retried
		// and can arrive after a newer one: the Created copy of a package
		// already cancelled or shipped would otherwise turn the map row back
		// to Created while the order stays cancelled, and the job would then
		// try to accept it on the marketplace.
		if (mp_order_delivery_is_older($package, $existing['remote_timestamp'])) {

			return array('ok' => true, 'order_id' => (int)$existing['order_id'], 'skipped' => true, 'error' => '');

		}

		// Already here, so the order is not written again - but what has
		// happened to it since is. The feed is queried on the modification
		// time, so a package that shipped, arrived or was cancelled comes back
		// through this path, and it is the only chance the shop has to hear
		// about it. remote_timestamp keeps the newest modification time
		// applied, which the check above compares against.
		db("UPDATE marketplace_order_map
			SET remote_status = '" . e(mb_substr((string)$package['remote_status'], 0, 40)) . "',
				remote_timestamp = GREATEST(remote_timestamp, '" . e(max(0, (int)$package['placed_at'])) . "'),
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE id = '" . e((int)$existing['id']) . "'");

		if ((int)$existing['order_id']) {

			// A line cancelled while the package goes on leaves the order
			// first; every line cancelled is the package cancel below.
			if (mp_order_apply_line_cancels($account, $package, $existing) === 'all') {

				mp_order_cancel($account, $package, $existing);

			}

			mp_order_apply_status($account, $package, $existing);

		}

		return array('ok' => true, 'order_id' => (int)$existing['order_id'], 'skipped' => true, 'error' => '');

	}

	// Written through db_q() rather than db(): here a duplicate key is
	// not a failure but the answer, and db() ends the process on any failed
	// statement, so the lost race could never have been reported. The unique
	// key on (account_id, remote_package_id) refuses the second writer with
	// error 1062; anything else is a real failure and is returned as one.
	$claimed = db_q("INSERT INTO marketplace_order_map
		(account_id, order_id, remote_order_id, remote_package_id, remote_status, status,
		 lines_json, remote_timestamp, imported_timestamp, updated_timestamp)
		VALUES (?, 0, ?, ?, ?, 'importing', ?, ?, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())",
		array(
			(string)$account_id,
			(string)mb_substr((string)$package['remote_order_id'], 0, 64),
			(string)$package_id,
			(string)mb_substr((string)$package['remote_status'], 0, 40),
			(string)json_encode($package['lines']),
			(string)(int)$package['placed_at'],
		));

	if ($claimed === false) {

		if ((int) mysqli_errno(db::$con) === 1062) {

			// Another pass claimed it between the read and the write. Theirs.
			return array('ok' => true, 'order_id' => 0, 'skipped' => true, 'error' => '');

		}

		return array('ok' => false, 'order_id' => 0, 'skipped' => false, 'error' => (string) mysqli_error(db::$con));

	}

	return mp_import_claimed($account, $package, (int) mysqli_insert_id(db::$con));

}

// The map row this pass claimed last, 0 for none: what an error thrown on the
// way out of mp_import_order() has to settle. Another pass's row is not ours
// to touch, so the row is remembered rather than looked up by its package.
function mp_import_claim_held($map_id = null) {

	static $held = 0;

	if ($map_id !== null) {

		$held = (int) $map_id;

	}

	return $held;

}

// mp_import_order() for a list of packages: an error in one of them is caught,
// so the packages behind it are still read. A failed query ends the process
// otherwise (db()), and the same package came first again on the next run.
//
// Answers mp_import_order()'s shape. 'thrown' is there only after such an
// error: it may pass by itself (a lock somebody held), unlike a refusal.
//
// $import is the test's stand-in.
function mp_import_order_caught($account, $package, $import = 'mp_import_order') {

	$throws = pg_error_throws();

	pg_error_throws(true);

	mp_import_claim_held(0);

	try {

		return call_user_func($import, $account, $package);

	} catch (Throwable $e) {

		// Without its database nothing can be told or written.
		pg_db_guard_stop_if_lost();

		// The order number is taken under a table lock, in which no other
		// query may run, and a refund entry may have left a transaction open.
		@mysqli_query(db::$con, "UNLOCK TABLES");

		if (function_exists('erp_tx_depth') && (erp_tx_depth() > 0)) {

			erp_tx_rollback();

		}

		$error = trim((string) $e->getMessage());

		error_log('Marketplace order ' . (isset($package['remote_order_id']) ? (string) $package['remote_order_id'] : '') . ': ' . $error);

		$order_id = 0;

		try {

			if (mp_import_claim_held() > 0) {

				$order_id = mp_import_settle(mp_import_claim_held(), $error);

			}

		} catch (Throwable $again) {

			// The row stays 'importing' and mp_import_settle_left() takes it.
			error_log('Marketplace order: ' . $again->getMessage());

		}

		return array('ok' => false, 'order_id' => $order_id, 'skipped' => false, 'error' => $error, 'thrown' => true);

	} finally {

		pg_error_throws($throws);

	}

}

// What becomes of a map row whose import stopped before it was finished.
//
// 'wait'  - the row is not one of those: finished, refused, or with an order;
// 'retry' - no order was written, so the package may be taken again;
// 'half'  - an order was written. It is never written a second time: its lines
//           and its stock may be there already.
function mp_import_left_state($map, $order_id) {

	if (!is_array($map) || ($map['status'] !== 'importing') || ((int) $map['order_id'] > 0)) {

		return 'wait';

	}

	return ((int) $order_id > 0) ? 'half' : 'retry';

}

// Settle one map row whose import stopped. The half-written order is found by
// what mp_order_write() writes first: the marketplace's order number, on an
// order no map row holds, written after the row was. Answers its id, or 0.
function mp_import_settle($map_id, $error = '') {

	$map = db_item("SELECT id, order_id, status, remote_order_id, imported_timestamp FROM marketplace_order_map
		WHERE id = '" . e((int) $map_id) . "'");

	if (mp_import_left_state($map, 0) === 'wait') {

		return 0;

	}

	$remote = mb_substr((string) $map['remote_order_id'], 0, 50);

	$order_id = ($remote === '') ? 0 : (int) db_value("SELECT orders.id FROM orders
		LEFT JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id
		WHERE (orders.type = 'marketplace')
		  AND (orders.last_modified_timestamp >= '" . e((int) $map['imported_timestamp']) . "')
		  AND (orders.transaction_id = '" . e($remote) . "')
		  AND (marketplace_order_map.id IS NULL)
		ORDER BY orders.id ASC
		LIMIT 1");

	if (mp_import_left_state($map, $order_id) === 'retry') {

		mp_order_failed($map_id, trim(lang('The import stopped before the order was written.') . ' ' . $error));

		return 0;

	}

	// The note also keeps the package from being accepted and its shipment
	// from being reported by the job: somebody has to look at it first.
	$note = lang('The import stopped halfway. Check this order\'s lines and stock against the marketplace.');

	db("UPDATE marketplace_order_map
		SET order_id = '" . e($order_id) . "', status = 'imported', last_error = '" . e(mb_substr(trim($note . ' ' . $error), 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE (id = '" . e((int) $map_id) . "') AND (status = 'importing') AND (order_id = 0)");

	if (mysqli_affected_rows(db::$con) === 1) {

		log_activity(lang(array(
			'string' => 'The import of marketplace order {var:1} stopped halfway. Check the order\'s lines and stock against the marketplace.',
			'vars'   => array($remote)
		)), 'system');

		create_notification(array(
			'action'   => 'new_order',
			'type'     => 'warning',
			'title'    => $remote . ' - ' . $note,
			'order_id' => $order_id,
			'user'     => 'system'
		));

	}

	return $order_id;

}

// The rows whose process was ended in the middle (a time limit, a restart):
// nobody could settle them then. An hour is longer than any import takes.
function mp_import_settle_left() {

	foreach ((array) db_items("SELECT id FROM marketplace_order_map
		WHERE (status = 'importing') AND (order_id = 0) AND (updated_timestamp < UNIX_TIMESTAMP() - 3600)
		ORDER BY id ASC
		LIMIT 50") as $row) {

		mp_import_settle((int) $row['id']);

	}

}

// Whether a package copy is older than what its map row already applied:
// its placed_at (the feed's modification time) is before the row's
// remote_timestamp. A copy or a row without a time is never older, so a feed
// that gives none keeps being applied, and the same moment is applied again.
function mp_order_delivery_is_older($package, $applied_timestamp) {

	$placed = isset($package['placed_at']) ? (int)$package['placed_at'] : 0;
	$applied = (int)$applied_timestamp;

	return ($placed > 0) && ($applied > 0) && ($placed < $applied);

}

// Write the order of a package whose map row this pass holds ('importing').
// Answers the same shape as mp_import_order().
function mp_import_claimed($account, $package, $map_id) {

	mp_import_claim_held($map_id);

	// Cancelled before an order was written for it - between two pulls, before
	// the first one, or while a refused package waited for its product to be
	// matched. Nothing is written: there is nothing to pick, and writing the
	// order only to cancel it would take the stock and give it back, which is
	// not a round trip when the stock was short (the take stops at zero, the
	// return adds the whole quantity). The map row stays, so the package is
	// never imported later, and says why there is no order.
	if (mp_order_stage($account, $package) === 'cancelled') {

		db("UPDATE marketplace_order_map
			SET status = 'imported',
				last_error = '" . e(lang('Cancelled on the marketplace before it was imported. No order was written.')) . "',
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE id = '" . e($map_id) . "'");

		return array('ok' => true, 'order_id' => 0, 'skipped' => true, 'error' => '');

	}

	$order_id = mp_order_write($account, $package, $map_id);

	if (!$order_id) {

		return array('ok' => false, 'order_id' => 0, 'skipped' => false,
			'error' => (string) db_value("SELECT last_error FROM marketplace_order_map WHERE id = '" . e($map_id) . "'"));

	}

	// A connector may hand a notice with the package (Etsy: no address was
	// given). It is kept where the Imported orders card shows a package's
	// note, which also keeps the package out of the shipment report: a
	// package nobody can address is shipped in the marketplace's panel.
	$notice = isset($package['notice']) ? trim((string)$package['notice']) : '';

	db("UPDATE marketplace_order_map
		SET order_id = '" . e($order_id) . "', status = 'imported', last_error = '" . e(mb_substr($notice, 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e($map_id) . "'");

	// Before the status below, so a receiver hears of the order before an
	// order.shipped or order.delivered of the same pass.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

	$tax = pg_order_tax((int)$order_id);

	mp_order_announce('marketplace.order.imported', $account, $map_id, (string)$package['remote_status'],
		array('tax_number' => $tax['tax_number'], 'tax_office' => $tax['tax_office']));

	mp_order_shop_off_tell($account, $order_id);

	// The marketplace took the money, so the order is written paid: the
	// invoice the ERP issues on its own once an order is paid, where the store
	// invoices marketplace orders too. After the response, as at checkout.
	pg_erp_auto_invoice($order_id, 'order_paid', true);

	// A package can also arrive already shipped or delivered, with its tracking
	// number. The feed is not guaranteed to hand it back, so what a known
	// package would get on its next poll it gets now.
	mp_order_apply_status($account, $package, array('id' => $map_id, 'order_id' => $order_id));

	return array('ok' => true, 'order_id' => $order_id, 'skipped' => false, 'error' => '');

}

// An order that comes in while the shop is switched off is taken like any
// other, but the bell's order rows are not shown then, so the staff is told
// by an alert, once an order: a package is written once.
function mp_order_shop_off_tell($account, $order_id) {

	if (!pg_shop_off()) {

		return;

	}

	$line = mp_order_shop_off_line(mp_provider_name($account['provider']),
		(string) db_value("SELECT order_number FROM orders WHERE id = '" . e((int)$order_id) . "'"));

	pg_ops_alert('marketplace_shop_off', $line, 'order:' . (int)$order_id, (int)$order_id);

	// With the alerts switched off the Site Log is the only place that says it.
	if (!pg_ops_alerts_enabled()) {

		log_activity($line, 'SYSTEM');

	}

}

// Its sentence. Pure but for the language.
function mp_order_shop_off_line($provider_name, $order_number) {

	return lang(array(
		'string' => 'Order {var:1} came in from {var:2} although Commerce is switched off. It has to be sent like any other. To stop its sales, close the listings there.',
		'vars'   => array((string)$order_number, (string)$provider_name),
	));

}


/* ------------------------------------------------------- what happened next */

// The marketplace moved the order on. Follow it here.
//
// Three things are worth reacting to and the rest is theirs to manage:
//
//   the tracking number, which the seller did not choose - on n11 and on
//   Trendyol the carrier is the marketplace's and so is the number, so it
//   arrives rather than being sent;
//
//   shipped and delivered, which are the two dates the order timeline reads;
//
//   cancelled, which has to reach the order itself, because a cancelled order
//   that still reads as complete is one the shop will pick, pack and post.
function mp_order_apply_status($account, $package, $map) {

	$order_id = (int) $map['order_id'];

	$stage = mp_order_stage($account, $package);

	mp_order_apply_tracking($order_id, $package, $account, $stage);

	if ($stage === 'shipped' || $stage === 'delivered') {

		mp_order_mark_dates($order_id, $stage);

		return;

	}

	if ($stage === 'cancelled') {

		mp_order_cancel($account, $package, $map);

	}

}

// Where the package is, in the shop's four words: open, shipped, delivered or
// cancelled. A provider that cannot say is taken as open.
function mp_order_stage($account, $package) {

	if (!mp_can($account['provider'], 'order_stage')) {

		return 'open';

	}

	return (string) mp_call($account['provider'], 'order_stage',
		array(isset($package['remote_status']) ? (string)$package['remote_status'] : ''));

}

// Whether the Imported orders card offers to mark a package Invoiced: an
// imported row with an order, a package still the seller's to prepare
// (mp_order_stage() 'open'), and not marked Invoiced already. The caller has
// asked mp_can(…, 'mark_invoiced').
function mp_invoiced_offer($row, $stage) {

	return isset($row['status']) && ($row['status'] === 'imported')
		&& !empty($row['order_id'])
		&& ($stage === 'open')
		&& (!isset($row['remote_status']) || ((string)$row['remote_status'] !== 'Invoiced'));

}

// What is wrong with an invoice number typed for Mark invoiced, asked before
// any call to the marketplace: an empty number, then the connector's own check
// (capability 'invoice_number_problem', which answers '' or the sentence).
// A connector without one leaves the number to its mark_invoiced call.
function mp_invoiced_number_problem($provider, $number) {

	$number = is_scalar($number) ? trim((string)$number) : '';

	if ($number === '') {

		return lang('Type the invoice number first.');

	}

	return mp_can($provider, 'invoice_number_problem')
		? (string)mp_call($provider, 'invoice_number_problem', array($number)) : '';

}

// One batch's packages (a pull's pass or a webhook delivery) with the cancelled
// ones first, the rest in the order they were read, each package once.
//
// A split or partly cancelled package comes back as the old package cancelled
// and the goods under a new package id. The cancellation has to give the old
// order's stock back before the new order takes it: the take stops at zero and
// the return adds the whole quantity, so the other way round leaves the stock
// higher than the shelf, and that number is pushed to every marketplace.
//
// A package that changed while the pages were walked is in the batch twice
// (mp_feed_first_time()). Only its newest copy is kept, where it was read last:
// moved ahead of the older one, the older copy would write its status back.
function mp_order_cancellations_first($account, $packages) {

	$latest = array();

	foreach (array_values($packages) as $index => $package) {

		$id = isset($package['remote_package_id']) ? (string) $package['remote_package_id'] : '';

		$key = ($id === '') ? '#' . $index : 'p' . $id;

		unset($latest[$key]);

		$latest[$key] = $package;

	}

	$cancelled = array();

	$others = array();

	foreach ($latest as $package) {

		if (mp_order_stage($account, $package) === 'cancelled') {

			$cancelled[] = $package;

		} else {

			$others[] = $package;

		}

	}

	return array_merge($cancelled, $others);

}

// The number and the carrier, written where the order screen looks for them.
//
// Through the shipment write path (pg_shipment_record()), with the carrier's
// name and its own tracking page as the marketplace gives them, so the row
// says which courier took the parcel and links where the marketplace does.
//
// The carrier's name also becomes the address's shipping method code, unless
// the account ships with a carrier of its own: there the marketplace's carrier
// is not the one that takes the parcel, and a parcel the shop records would
// otherwise take that carrier and its tracking page from the method code. The
// account is read again for that, not taken as the pass loaded it: an operator
// who switches to the shop's own carrier during a long pull would otherwise
// get the marketplace's carrier on packages imported after the switch.
//
// The number is recorded whatever the package's stage, but announced shipped
// only once the package is (mp_order_tracking_announced()): Trendyol hands
// its cargo number with a package still Created, for the label.
function mp_order_apply_tracking($order_id, $package, $account = null, $stage = 'shipped') {

	$tracking = isset($package['tracking']) ? (array)$package['tracking'] : array();

	$number = isset($tracking['number']) ? pg_shipment_number_clean($tracking['number']) : '';

	if ($number === '') {

		return;

	}

	$ship_to_id = (int) db_value("SELECT id FROM ship_tos WHERE order_id = '" . e((int)$order_id) . "' ORDER BY id ASC LIMIT 1");

	$carrier = isset($tracking['carrier']) ? trim((string)$tracking['carrier']) : '';

	// Written once. The feed hands the same number back on every poll for as
	// long as the package is in the window; the write path updates the row it
	// already has and says whether the number is new.
	$recorded = pg_shipment_record((int)$order_id, $ship_to_id, $number, array(
		'carrier'      => $carrier,
		'tracking_url' => isset($tracking['link']) ? (string)$tracking['link'] : '',
		'source'       => 'marketplace'
	));

	if ($recorded['created']) {

		mp_order_tracking_method($ship_to_id, $carrier, $account);

	}

	// The address's ship date before mp_order_mark_dates() fills it on this
	// poll: still empty, the package has not been announced shipped yet.
	$ship_date = $ship_to_id
		? (string) db_value("SELECT ship_date FROM ship_tos WHERE id = '" . e((int)$ship_to_id) . "'")
		: null;

	if (!mp_order_tracking_announced($stage, !empty($recorded['created']), $ship_date)) {

		return;

	}

	// The same event the order screen and the API produce. Nothing is mailed
	// from here - the marketplace tells its own buyer - but an integration
	// listening for shipments has to hear about a parcel whichever side
	// recorded it. The guard above means this runs once per number, not once
	// per poll.
	pg_announce('order.shipped', array(
		'id'               => (int)$order_id,
		'order_number'     => db_value("SELECT order_number FROM orders WHERE id = '" . e((int)$order_id) . "' LIMIT 1"),
		'ship_to_id'       => (int)$ship_to_id,
		'tracking_numbers' => array($recorded['number']),
		'ship_date'        => null,
		'parcels'          => pg_shipment_api_parcels((int)$ship_to_id, null, $recorded['number'])
	) + pg_shipment_event_values(pg_shipment_mail_fields(array((int)$ship_to_id), array($recorded['number']))), array('listeners' => false));

	// A new number is the order shipped, as on the order screen: the invoice
	// the ERP issues on its own once an order is shipped, where the store
	// invoices marketplace orders too (erp_auto_invoice_decision()). After
	// the response, so a webhook delivery or a long pull is not held up.
	pg_erp_auto_invoice((int)$order_id, 'order_shipped', true);

}

// Whether a marketplace parcel is announced shipped on this poll: the
// order.shipped event and the ERP's "when shipped" invoice. Only a package
// shipped or delivered, and then for a number new on this poll, or for one
// recorded while the package was still open whose address has no ship date
// yet ($ship_date '0000-00-00' or '': the first poll that sees it shipped,
// before mp_order_mark_dates() fills the date). $ship_date is null for an
// order without an address, which keeps no date to tell. Pure.
function mp_order_tracking_announced($stage, $created, $ship_date) {

	if (($stage !== 'shipped') && ($stage !== 'delivered')) {

		return false;

	}

	if ($created) {

		return true;

	}

	return ($ship_date !== null) && in_array((string)$ship_date, array('', '0000-00-00'), true);

}

// The marketplace's carrier as the address's shipping method code, once a new
// number is recorded, unless the account ships with a carrier of its own.
function mp_order_tracking_method($ship_to_id, $carrier, $account) {

	$ships_itself = false;

	if (($carrier !== '') && $ship_to_id && is_array($account)) {

		$current = isset($account['id']) ? mp_account((int)$account['id']) : null;

		$ships_itself = mp_account_ships_itself(is_array($current) ? $current : $account);

	}

	if (($carrier !== '') && $ship_to_id && !$ships_itself) {

		db("UPDATE ship_tos SET shipping_method_code = '" . e(mb_substr($carrier, 0, 50)) . "'
			WHERE (id = '" . e($ship_to_id) . "') AND (shipping_method_code = '')");

	}

}

// The two dates the timeline reads, and the delivery itself.
//
// Only ever filled in, never moved: the marketplace re-sends a delivered
// package for as long as it is inside the polling window, and re-stamping the
// date each time would make every order look like it shipped this morning.
//
// A delivered package is recorded through pg_shipment_delivered(), address by
// address, on every poll that reports it: the address keeps when it was
// announced (pg_delivery_told()), so order.delivered goes out once. No e-mail
// is started (the marketplace tells its own buyer). An address without a
// parcel number has no row that arrives, so there the poll whose update
// filled in its empty delivery date says that it did.
function mp_order_mark_dates($order_id, $stage) {

	db("UPDATE ship_tos SET ship_date = CURDATE()
		WHERE (order_id = '" . e((int)$order_id) . "') AND (ship_date = '0000-00-00')");

	// An invoice written before the parcel left states no ship date yet.
	if (mysqli_affected_rows(db::$con) > 0) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');
		pg_shipment_correction_invoice_follow($order_id, array('date' => '0000-00-00', 'estimate' => ''));

	}

	if ($stage !== 'delivered') {

		return;

	}

	$now = time();

	foreach (db_values("SELECT id FROM ship_tos WHERE order_id = '" . e((int)$order_id) . "' ORDER BY id ASC") as $ship_to_id) {

		db("UPDATE ship_tos SET delivery_date = CURDATE(), complete = 1
			WHERE (id = '" . e((int)$ship_to_id) . "') AND (delivery_date = '0000-00-00')");

		$first = (mysqli_affected_rows(db::$con) > 0);

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
		pg_shipment_delivered_address((int)$ship_to_id, $now, array('notify' => false, 'first' => $first));

	}

}

// The marketplace cancelled it.
//
// process_order_cancellation() is the shop's only sanctioned cancel path and it
// is used, with one argument that matters: attempt_refund false. No gateway
// here ever took this money - the marketplace did - so asking one to give it
// back would at best fail and at worst refund a different order.
//
// Its stock is put back always, the units marked as sent too: the shop's own
// cancel keeps those out, but a marketplace
// cancel means the buyer changed their mind and the goods never moved, and
// every other marketplace is still being told there is one fewer than there
// is. The put-back pushes the stock out (pg_order_stock_put_back()).
function mp_order_cancel($account, $package, $map) {

	$order_id = (int) $map['order_id'];

	$status = (string) db_value("SELECT status FROM orders WHERE id = '" . e($order_id) . "'");

	if ($status === 'cancelled') {

		return;

	}

	$reason = lang(array(
		'string' => 'Cancelled on {var:1} (order {var:2}).',
		'vars'   => array(mp_provider_name($account['provider']), (string)$package['remote_order_id'])
	));

	$outcome = function_exists('process_order_cancellation')
		? process_order_cancellation($order_id, $reason, true, 0, false, true, null, null, null, array('sent_stock_back' => true))
		: array('status' => 'error', 'message' => '');

	if ($outcome['status'] === 'shipped') {

		// It left before they cancelled it. Nothing here can undo that, and
		// pretending otherwise would take stock back that is on a van.
		mp_order_note($map, lang('The marketplace cancelled this order after it had shipped.'));

		return;

	}

	// 'success' is what it answers with, not 'ok'. Worth naming both: the
	// function has four failure words and one success word, and reading it the
	// other way round left the order cancelled and the stock still missing.
	if (($outcome['status'] !== 'success') && ($outcome['status'] !== 'already')) {

		mp_order_note($map, (string)$outcome['message']);

		return;

	}

	// Only a cancellation this call made put the stock back and is announced:
	// 'already' means somebody else cancelled the order between the status
	// read above and the call, and a shipped one returned above.
	if (!mp_order_cancel_returns_stock($outcome['status'])) {

		return;

	}

	mp_order_announce('marketplace.order.cancelled', $account, (int)$map['id'], (string)$package['remote_status']);

}

// A line of a package already imported was cancelled on the marketplace
// while the package goes on (includes/fn/marketplace_line_cancel.php).
//
// Only a connector that reports cancelled lines explicitly takes part
// (capability 'order_line_cancels', which answers the package's cancelled
// lines): a line merely missing from an answer never drops. A cancelled
// package is the package cancel's; a shipped or delivered one only warns,
// as does an open one already shipped or invoiced here. Answers 'all' when
// every line of an open package is cancelled (the caller runs the package
// cancel), 'dropped', 'warned', 'unmatched' (no row of the order held the
// cancelled units; the order is unchanged) or ''.
function mp_order_apply_line_cancels($account, $package, $map) {

	$order_id = (int) $map['order_id'];

	if (($order_id <= 0) || !mp_can($account['provider'], 'order_line_cancels')) {

		return '';

	}

	$stage = mp_order_stage($account, $package);

	if ($stage === 'cancelled') {

		return '';

	}

	$cancelled = (array) mp_call($account['provider'], 'order_line_cancels', array($package));

	if (!$cancelled) {

		return '';

	}

	$held_json = isset($map['lines_json']) ? (string)$map['lines_json'] : '';

	$held = json_decode($held_json, true);

	if (!is_array($held) || !$held) {

		return '';

	}

	$live = isset($package['lines']) ? (array)$package['lines'] : array();

	$result = mp_line_cancel_compare($held, $live, $cancelled);

	if ($result['all'] && ($stage === 'open')) {

		return 'all';

	}

	if (!$result['drops']) {

		return '';

	}

	$order = db_item("SELECT status, order_number, shipping, currency_code, subtotal, discount, tax, total
		FROM orders WHERE id = '" . e($order_id) . "'");

	if (!$order || ((string)$order['status'] === 'cancelled')) {

		return '';

	}

	$provider = mp_provider_name($account['provider']);

	$block = ($stage === 'open')
		? mp_line_cancel_block(mp_order_ship_dated($order_id), mp_order_tracked($order_id), mp_order_invoiced($order_id))
		: 'shipped';

	if ($block !== '') {

		mp_order_line_cancel_warn($map, $held_json, $provider, $held, $result['drops'], (string)$order['currency_code'], $block,
			(string)$order['order_number']);

		return 'warned';

	}

	// The claim: only the pass that turns the stored lines into the new ones
	// drops them. A webhook and the scheduled pull reading the same package
	// at once both compare with the old text; the second finds it changed,
	// writes nothing and gives no stock back.
	$claimed_json = json_encode($result['lines']);

	db(mp_line_cancel_record_sql((int)$map['id'], $claimed_json, $held_json));

	if (mysqli_affected_rows(db::$con) !== 1) {

		return '';

	}

	$audit_before = function_exists('pg_audit_fetch') ? pg_audit_fetch('orders', $order_id) : array();

	$currency = (string)$order['currency_code'];

	$record = $result['lines'];

	$taken = array();

	foreach ($result['drops'] as $drop) {

		$units = (int)$drop['quantity'];

		$took = mp_order_line_drop($account, $order_id, (string)$order['order_number'], $drop['line'], $units,
			mp_line_cancel_rank($result['lines'], (int)$drop['index']));

		if ($took > 0) {

			$taken[] = array('line' => $drop['line'], 'units' => $took);

			log_activity(lang(array(
				'string' => '{var:1} cancelled {var:2} × {var:3} ({var:4}) of order {var:5} after it was imported. The line left the order and its stock came back.',
				'vars'   => array($provider, $took, (string)$drop['line']['name'],
					mp_line_cancel_money(mp_line_cancel_amount($drop['line'], $took), $currency),
					(string)$order['order_number'])
			)), 'system');

		}

		// The units no row held: the order is left as it is, the record
		// marks them apart and the person is told to check it.
		if ($took < $units) {

			$record = mp_line_cancel_unmatched($record, $drop, $took);

			log_activity(mp_line_cancel_unmatched_log_text($provider, $units - $took, (string)$drop['line']['name'],
				mp_line_cancel_money(mp_line_cancel_amount($drop['line'], $units) - mp_line_cancel_amount($drop['line'], $took), $currency),
				(string)$order['order_number']), 'system');

		}

	}

	if ($record !== $result['lines']) {

		db(mp_line_cancel_record_sql((int)$map['id'], json_encode($record), $claimed_json));

	}

	if (!$taken) {

		// Nothing on the order changed, but its marketplace_notes did: the
		// stamp moves so GET /orders?modified_since= hands the order out again.
		db_q("UPDATE orders SET " . pg_order_touch_sql() . " WHERE id = ?", array($order_id));

		return 'unmatched';

	}

	// The order's own figures lowered by what the drops took off its rows,
	// and by nothing else: a total corrected on the order screen keeps its
	// correction, and a line no row matched leaves it as it is.
	$totals = mp_order_totals_after_taken($order, $taken);

	db("UPDATE orders SET
			subtotal = '" . e((int)$totals['subtotal']) . "',
			discount = '" . e((int)$totals['discount']) . "',
			tax      = '" . e((int)$totals['tax']) . "',
			total    = '" . e((int)$totals['total']) . "',
			last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e($order_id) . "'");

	if (function_exists('pg_audit_record') && function_exists('pg_audit_as_job')) {

		$was = pg_audit_as_job(true);
		pg_audit_record('update', 'orders', $order_id, $audit_before);
		pg_audit_as_job($was);

	}

	// The order's profit is computed again by its hourly pass.
	if (function_exists('erp_order_profit_mark')) {

		erp_order_profit_mark($order_id);

	}

	// An address whose last missing goods were dropped was delivered with its
	// last arrival.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
	pg_delivery_told_order($order_id);

	return 'dropped';

}

// A note on an imported order's package (the map row's last_error), which
// View Order and GET /orders/{id} (marketplace_notes) show. The order's
// last-change stamp moves with it, so a client walking
// GET /orders?modified_since= reads the note that asks for action.
function mp_order_note($map, $message) {

	db_q("UPDATE marketplace_order_map SET last_error = ?, updated_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
		array(mb_substr((string)$message, 0, 500), (int)$map['id']));

	if ((int)$map['order_id'] > 0) {

		db_q("UPDATE orders SET " . pg_order_touch_sql() . " WHERE id = ?", array((int)$map['order_id']));

	}

}

// Take $units of one held line off the order: the line's quantity lowered,
// or the line removed when none is left, and the stock that sale took given
// back. Only what it took (stock_taken) beyond the units that stay, recorded
// by lowering it; the orders that wait take them first. The line's
// stock_returned is left as it was, so Restore of a later cancel does not
// take the dropped units again. A line with no figure (NULL, before step
// 11.0.268) keeps none: its lowered quantity is what a later cancel gives.
//
// The row is the one the import wrote for the line, named in the record
// (order_item_id), while the order still holds it. A line recorded before
// the ids were kept takes today's match: its product and price, and $rank,
// its place among the lines sharing them (mp_line_cancel_rank()). Answers
// the units taken off a row, 0 when no row matched (mp_line_cancel_choose_row()).
function mp_order_line_drop($account, $order_id, $order_number, $line, $units, $rank = 0) {

	$items = (array) db_items("SELECT order_items.id, order_items.quantity, order_items.tax, order_items.product_id,
			order_items.price, products.inventory" . (pg_stock_taken_ready('order_items') ? ', order_items.stock_taken' : ', NULL AS stock_taken') . "
		FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id
		WHERE (order_items.order_id = '" . e((int)$order_id) . "')" . pg_order_item_active_sql() . "
		ORDER BY order_items.id ASC");

	$product_id = 0;

	if (empty($line['order_item_id'])) {

		$product = mp_order_match_product($account, $line);

		$product_id = $product ? (int)$product['id'] : 0;

	}

	$pick = mp_line_cancel_choose_row($line, $items, $product_id, $rank);

	if ($pick < 0) {

		return 0;

	}

	$item = $items[$pick];

	$item_id = (int)$item['id'];

	$units = min($units, max(0, (int)$item['quantity']));

	if ($units <= 0) {

		return 0;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

	$mark = pg_stock_put_back_mark();

	$kept = mp_order_line_returned_values($item_id);

	// Units a return of the order already said where they went stay there.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

	$settled = pg_return_stock_settled(array($order_id));

	$stock_units = min($units, max(0, (int)$item['quantity'] - (isset($settled[$item_id]) ? $settled[$item_id] : 0)));

	$left = (int)$item['quantity'] - $units;

	// Lowered before the stock moves: the line asks for the units that stay
	// alone, and the orders that wait take the dropped ones first.
	db("UPDATE order_items SET quantity = '" . e($left) . "', tax_total = '" . e(((int)$item['tax']) * $left) . "'
		WHERE id = '" . e($item_id) . "'");

	$parts = array('here' => true, 'sent' => false);

	$bundle = function_exists('pg_bundle_return_stock')
		? pg_bundle_return_stock($item_id, $stock_units, 'marketplace', '', 0, 0, $parts, array(), $left, true) : false;

	if (($bundle === false) && ((string)$item['inventory'] === '1')) {

		$back = pg_stock_dropped_put_back($item['stock_taken'], $stock_units, $left);

		if ($back > 0) {

			pg_stock_put_back_units('order_items', $item_id, (int)$item['product_id'], $back,
				pg_stock_order_item_location($item_id), 'marketplace', $order_number, '', $back + $left, true);

		}

	}

	mp_order_line_returned_restore($kept);

	// Units back at a location that is turned off: nobody sits in front of
	// this, so the log says it and the order screen shows it.
	pg_stock_put_back_log($order_id, $order_number, $mark);

	if ($left > 0) {

		return $units;

	}

	if (function_exists('pg_bundles_ready') && pg_bundles_ready()) {

		db("DELETE FROM order_item_components WHERE order_item_id = '" . e($item_id) . "'");

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');

	pg_order_made_forms_forget('id', $item_id);

	db("DELETE FROM order_items WHERE id = '" . e($item_id) . "'");

	return $units;

}

// The stock_taken and stock_returned of a line and its bundle components
// before a drop's put-back, for mp_order_line_returned_restore().
function mp_order_line_returned_values($item_id) {

	$rows = array();

	foreach (array('order_items' => 'id', 'order_item_components' => 'order_item_id') as $table => $column) {

		if (!pg_stock_returned_ready($table)) {

			continue;

		}

		foreach ((array) db_items("SELECT id, stock_taken, stock_returned FROM " . $table . "
			WHERE " . $column . " = '" . e((int)$item_id) . "'") as $row) {

			$rows[] = array('table' => $table, 'id' => (int)$row['id'],
				'taken_null' => ($row['stock_taken'] === null), 'returned' => $row['stock_returned']);

		}

	}

	return $rows;

}

// Put back what the put-back wrote beside the lowered stock_taken: the
// stock_returned a cancel's Restore reads, and NULL on a row that had no
// figure (its lowered quantity counts instead).
function mp_order_line_returned_restore($rows) {

	foreach ((array)$rows as $row) {

		db("UPDATE " . $row['table'] . "
			SET stock_returned = " . (($row['returned'] === null) ? 'NULL' : "'" . e((int)$row['returned']) . "'")
				. ($row['taken_null'] ? ', stock_taken = NULL' : '') . "
			WHERE id = '" . e((int)$row['id']) . "'");

	}

}

// A line cancelled on a shipped or invoiced order: nothing on the order
// changes. The held line records the units warned about ('warned', and
// 'warned_as' shipped or invoiced) in lines_json, which the order screen
// shows; each is recorded and logged once, however many passes see it.
// Never in last_error: a note there takes the package out of auto-accept
// and the shipment report, and a shipped order's number would then never
// reach the marketplace.
function mp_order_line_cancel_warn($map, $held_json, $provider, $held, $drops, $currency, $block, $order_number = '') {

	$warned = mp_line_cancel_warn_lines($held, $drops, $block);

	if (!$warned['added']) {

		return;

	}

	db(mp_line_cancel_record_sql((int)$map['id'], json_encode($warned['lines']), $held_json));

	if (mysqli_affected_rows(db::$con) !== 1) {

		return;

	}

	// The order itself is not changed, but its marketplace_notes are: the
	// stamp moves so GET /orders?modified_since= hands the order out again.
	db_q("UPDATE orders SET " . pg_order_touch_sql() . " WHERE id = ?", array((int)$map['order_id']));

	foreach ($warned['added'] as $drop) {

		log_activity(mp_line_cancel_warn_log_text($provider, (int)$drop['quantity'], (string)$drop['line']['name'],
			mp_line_cancel_money(mp_line_cancel_amount($drop['line'], (int)$drop['quantity']), $currency),
			$order_number, $block), 'system');

	}

}

// Whether an address of the order has a ship date.
function mp_order_ship_dated($order_id) {

	return (bool) db_value("SELECT COUNT(*) FROM ship_tos
		WHERE (order_id = '" . e((int)$order_id) . "') AND (ship_date <> '0000-00-00') AND (ship_date IS NOT NULL)");

}

// Whether a tracking number is recorded on an address of the order.
function mp_order_tracked($order_id) {

	return (bool) db_value("SELECT COUNT(*) FROM shipping_tracking_numbers
		INNER JOIN ship_tos ON ship_tos.id = shipping_tracking_numbers.ship_to_id
		WHERE (ship_tos.order_id = '" . e((int)$order_id) . "') AND (shipping_tracking_numbers.number <> '')");

}

// Whether an invoice or e-document exists for the order: a Paraşüt invoice
// kept on the order, or a sales invoice of the ERP not cancelled, its own or
// one it shares with other orders (the e-document of every provider hangs off it).
function mp_order_invoiced($order_id) {

	if (pg_schema_has('orders', 'parasut_invoice_id')
		&& ((string) db_value("SELECT parasut_invoice_id FROM orders WHERE id = '" . e((int)$order_id) . "'") !== '')) {

		return true;

	}

	if (!pg_schema_has('erp_invoices', 'order_id')) {

		return false;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

	return erp_invoice_of_order($order_id) > 0;

}

// Whether a marketplace cancellation answered $status by
// process_order_cancellation() gave the order's stock back, and is announced.
// Only 'success', the call that changed the row: the put-back runs inside it.
// 'already' is a cancel that landed in between: a webhook delivery and the
// job's pull applying the same cancelled package at once, or the shop's own
// cancel, each of which made its own put-back decision.
function mp_order_cancel_returns_stock($status) {

	return $status === 'success';

}

// The moment an imported order is dated by: its order date, paid_at and the
// day its charged rate is read for. The order's own creation time
// (ordered_at), not placed_at: placed_at is the package's last modification,
// so a package first imported after it shipped, or retried days later, would
// be dated the day it moved on. A feed without a creation time falls back to
// placed_at, then to $now. A creation time later than the last modification
// or than $now is not believed and gives way to the earlier one. Pure.
function mp_order_date($package, $now) {

	$now = (int)$now;

	$placed_at = isset($package['placed_at']) ? (int)$package['placed_at'] : 0;

	$ordered_at = isset($package['ordered_at']) ? (int)$package['ordered_at'] : 0;

	$date = ($ordered_at > 0) ? $ordered_at : $placed_at;

	if (($placed_at > 0) && ($date > $placed_at)) {

		$date = $placed_at;

	}

	if (($date <= 0) || ($date > $now)) {

		$date = $now;

	}

	return $date;

}

// The three rows, plus the stock. Answers the order id, or 0 with the reason on
// the map row.
function mp_order_write($account, $package, $map_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

	$lines = isset($package['lines']) ? (array)$package['lines'] : array();

	if (!$lines) {

		mp_order_failed($map_id, lang('The marketplace sent an order with no lines.'));

		return 0;

	}

	// Every line is matched to a product before anything is written. A line
	// nobody can identify is the one thing worth refusing the whole order over:
	// an order with a missing line understates what has to be shipped, and it
	// takes the stock off the wrong things.
	$matched = array();

	foreach ($lines as $line) {

		$product = mp_order_match_product($account, $line);

		if (!$product) {

			mp_order_failed($map_id, lang(array(
				'string' => 'No product here matches the code {var:1} ({var:2}). Match it on the Marketplaces screen, then try again.',
				'vars'   => array((string)$line['code'], (string)$line['name'])
			)));

			return 0;

		}

		$matched[] = array('line' => $line, 'product' => $product);

	}

	$customer = isset($package['customer']) ? (array)$package['customer'] : array();

	$billing = isset($package['billing']) ? (array)$package['billing'] : array();

	$contact_id = mp_order_contact($customer, $billing);

	$billing_lines = mp_order_address_lines(isset($billing['address_1']) ? $billing['address_1'] : '',
		isset($billing['address_2']) ? $billing['address_2'] : '');

	$totals = mp_order_totals(array_column($matched, 'line'),
		isset($package['shipping_cost']) ? $package['shipping_cost'] : 0);

	$subtotal = $totals['subtotal'];

	$tax = $totals['tax'];

	$discount = $totals['discount'];

	$shipping = $totals['shipping'];

	$total = $totals['total'];

	$order_date = mp_order_date($package, time());

	// The order is kept in the marketplace's currency, with the rate of its
	// day beside it (includes/fn/order_currency.php), so the sums count it in
	// base units. Left out while the columns are not there yet.
	$charged = pg_order_charged_for((string)$package['currency'], $order_date);

	$charged_sql = ($charged === null) ? '' : "
		charged_currency = '" . e($charged['currency']) . "',
		charged_rate    = '" . e($charged['rate']) . "',";

	// The marketplace showed its own terms; the store's documents were not
	// shown to this buyer.
	$legal_sql = pg_schema_has('orders', 'legal_acceptance') ? "
		legal_acceptance = '" . e(pg_order_no_document_shown_json(time())) . "'," : '';

	// A marketplace order is a sale to a customer, so it is typed as one and
	// shows up in the order list beside the web orders rather than behind a
	// filter nobody changed.
	//
	// payment_method is left alone on purpose. It is an ENUM of the gateways
	// this software can charge through, and none of them took this money - the
	// marketplace did, and settles it later. Writing the marketplace's name
	// into it would be stored as the empty string anyway, because sql_mode is
	// blank here and an out-of-range ENUM is silently blanked rather than
	// refused. Their order number goes in transaction_id, which is where the
	// order screen already looks for the reference a payment carries.
	db("INSERT INTO orders SET
		type            = 'marketplace',
		status          = 'complete',
		order_date      = '" . e($order_date) . "',
		paid_at         = '" . e($order_date) . "',
		reference_code  = '" . e(generate_order_reference_code()) . "',
		contact_id      = '" . e((int)$contact_id) . "',
		user_id         = 0,
		subtotal        = '" . e((int)$subtotal) . "',
		discount        = '" . e((int)$discount) . "',
		tax             = '" . e((int)$tax) . "',
		shipping        = '" . e((int)$shipping) . "',
		surcharge       = 0,
		total           = '" . e((int)$total) . "',
		currency_code   = '" . e(mb_substr((string)$package['currency'], 0, 3)) . "'," . $charged_sql . $legal_sql . "
		transaction_id  = '" . e(mb_substr((string)$package['remote_order_id'], 0, 50)) . "',
		billing_first_name   = '" . e(mb_substr((string)$customer['first_name'], 0, 50)) . "',
		billing_last_name    = '" . e(mb_substr((string)$customer['last_name'], 0, 50)) . "',
		billing_email_address = '" . e(mb_substr(pg_email_one_spelling($customer['email']), 0, 100)) . "',
		billing_company      = '" . e(mb_substr((string)$customer['company'], 0, pg_order_company_length())) . "',
		billing_phone_number = '" . e(mb_substr((string)$customer['phone'], 0, 50)) . "',
		billing_address_1    = '" . e($billing_lines['address_1']) . "',
		billing_address_2    = '" . e($billing_lines['address_2']) . "',
		billing_city         = '" . e(mb_substr((string)$billing['city'], 0, 50)) . "',
		billing_state        = '" . e(mb_substr((string)$billing['state'], 0, 50)) . "',
		billing_zip_code     = '" . e(mb_substr((string)$billing['zip'], 0, 50)) . "',
		billing_country      = '" . e(mb_substr((string)$billing['country'], 0, 50)) . "',
		opt_in          = 0,
		last_modified_timestamp = UNIX_TIMESTAMP()");

	$order_id = (int) mysqli_insert_id(db::$con);

	if (!$order_id) {

		mp_order_failed($map_id, lang('The order could not be written.'));

		return 0;

	}

	// The number the marketplace names the buyer by, else the contact card's.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

	pg_order_tax_write($order_id, mp_order_tax($customer, $billing));

	pg_order_tax_settle($order_id);

	pg_return_period_keep($order_id);

	// This order never passes the checkout's completion, so each line is
	// inserted with the proof mark of its product, once: a known package comes
	// back without this function. One that already left waits for nothing.
	$proof_open = (mp_order_stage($account, $package) === 'open');

	// The recipient, when the marketplace told us where it goes and this shop
	// ships at all. order_items.ship_to_id may be 0 and often is; what a
	// ship_to buys here is the address on the packing slip and the two dates
	// the order timeline reads.
	$ship_to_id = mp_order_ship_to($order_id, $package);

	$with_rate = pg_schema_has('order_items', 'tax_rate');
	$with_title = pg_order_line_title_ready();

	foreach ($matched as $index => $entry) {

		$line = $entry['line'];

		$quantity = max(1, (int)$line['quantity']);

		// The line's tax and the rate it stands for, as the checkout stores
		// them (order_items.tax_total and tax_rate).
		$line_tax = mp_order_line_tax($line);

		$line_tax_sql = $with_rate ? ",
			tax_rate     = '" . e(format_tax_rate($line_tax['tax_rate'])) . "'" : '';

		// The name the buyer saw is the listing's on the marketplace.
		$title = $with_title ? pg_order_line_title_cut(isset($line['name']) ? $line['name'] : '') : '';
		$title_sql = ($title !== '') ? ",
			product_title = '" . e($title) . "'" : '';

		db("INSERT INTO order_items SET
			order_id     = '" . e($order_id) . "',
			ship_to_id   = '" . e((int)$ship_to_id) . "',
			product_id   = '" . e((int)$entry['product']['id']) . "',
			product_name = '" . e(mb_substr((string)$entry['product']['name'], 0, 100)) . "',
			quantity     = '" . e($quantity) . "'" . ($proof_open ? pg_order_proof_line_mark_sql($entry['product']['id']) : '') . ",
			price        = '" . e((int)$line['price']) . "',
			tax          = '" . e((int)$line['tax']) . "',
			tax_total    = '" . e($line_tax['tax_total']) . "'" . $line_tax_sql . ",
			shipping     = 0" . $title_sql);

		// A bundle line keeps the contents it was sold with against its row.
		$matched[$index]['order_item_id'] = (int) mysqli_insert_id(db::$con);

	}

	// A listing sent without a name leaves the product's own.
	pg_order_line_titles_keep($order_id);

	// The record keeps each line's row, so a line cancelled later leaves
	// the row written for it, whatever the product mapping says by then.
	// The map row is still 'importing': no other pass reads it yet.
	db("UPDATE marketplace_order_map
		SET lines_json = '" . e(json_encode(mp_line_cancel_with_rows(array_column($matched, 'line'), array_column($matched, 'order_item_id')))) . "'
		WHERE id = '" . e((int)$map_id) . "'");

	// The order number last, and on its own, because allocating it takes a
	// table lock that no other query may run inside.
	$order_number = mp_order_number();

	if ($order_number) {

		db("UPDATE orders SET order_number = '" . e($order_number) . "' WHERE id = '" . e($order_id) . "'");

	}

	// A line sold while its product's pre-order runs keeps the day the goods
	// come, read before the line takes stock: without it the order is offered
	// to pick and pack as goods in the shop. A package that already left waits
	// for nothing.
	if ($proof_open) {

		$preorder_today = pg_preorder_today();

		foreach ($matched as $entry) {

			pg_preorder_line_store($entry['order_item_id'], (int)$entry['product']['id'], $preorder_today);

		}

	}

	mp_order_take_stock($matched, (string)$order_number);

	// The pages everybody sees, when the sale reached a pre-order's limit.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');

	pg_page_cache_order_sold($order_id, array_map(function ($entry) {

		return array('product_id' => (int)$entry['product']['id'], 'quantity' => max(1, (int)$entry['line']['quantity']));

	}, $matched));

	// The buyer's contact becomes a customer (first and last touch of the
	// visitor journey) when visits were tied to it on the site, at the
	// order's own date: a first connection brings months-old orders, so only
	// the visits up to that date touch. No visit is tied here.
	if (((int)$contact_id > 0) && function_exists('pg_lead_became')) {

		pg_lead_became('order', (int)$contact_id, $order_id, (int)$order_date);

	}

	// A line the stock could not cover while its product takes no back
	// orders: the same warning a web order raises.
	pg_stock_oversold_warn($order_id, 'system', (string)$order_number);

	log_activity(lang(array(
		'string' => 'Order {var:1} was imported from {var:2}.',
		'vars'   => array((string)$package['remote_order_id'], mp_provider_name($account['provider']))
	)), 'system');

	// Announced the way a web order is announced. An order that arrives without
	// a sound is an order that ships late, and this one has a marketplace's
	// dispatch clock running on it.
	if (function_exists('create_notification')) {

		create_notification(array(
			'action'      => 'new_order',
			'type'        => 'success',
			'title'       => mp_provider_name($account['provider']) . ' - ' . (string)$package['remote_order_id'],
			'order_id'    => $order_id,
			'order_total' => pg_order_complete_money_text($total, pg_order_money_symbol(array('charged_currency' => $charged['currency'] ?? $package['currency'])), defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : ''),
			'user'        => 'system'
		));

		pg_order_proof_notify_staff($order_id);

	}

	return $order_id;

}

// A line's tax as order_items keeps it: tax_total, the unit tax x the
// quantity (what mp_order_totals() adds up), and tax_rate, the rate that tax
// stands for on the line's amount less its discount. The unit tax was rounded
// a unit at a time, so the rate may miss it by up to the quantity. A
// marketplace whose price holds its tax hands a tax of 0: none on top, rate 0.
function mp_order_line_tax($line) {

	$quantity = max(1, (int)$line['quantity']);

	$tax_total = ((int)$line['tax']) * $quantity;

	$discount = isset($line['discount_total'])
		? (int)$line['discount_total']
		: ((int)$line['discount']) * $quantity;

	$base = ((int)$line['price']) * $quantity - $discount;

	return array(
		'tax_total' => $tax_total,
		'tax_rate'  => pg_tax_line_rate($base, $tax_total, $quantity)
	);

}

// What the lines add up to, in minor units: array(subtotal, discount, tax,
// shipping, total). The discount is each line's discount_total where the
// connector gave one, and its unit discount times the quantity otherwise.
function mp_order_totals($lines, $shipping = 0) {

	$subtotal = 0;

	$tax = 0;

	$discount = 0;

	foreach ((array)$lines as $line) {

		$quantity = max(1, (int)$line['quantity']);

		$subtotal += ((int)$line['price']) * $quantity;

		$tax      += ((int)$line['tax']) * $quantity;

		$discount += isset($line['discount_total'])
			? (int)$line['discount_total']
			: ((int)$line['discount']) * $quantity;

	}

	$shipping = (int) $shipping;

	return array(
		'subtotal' => $subtotal,
		'discount' => $discount,
		'tax'      => $tax,
		'shipping' => $shipping,
		'total'    => $subtotal - $discount + $tax + $shipping
	);

}

// The order's figures (subtotal, discount, tax, total) lowered by the units
// line drops took off its rows ($taken: array(line, units), the line as it
// was held before the drop), worked out as mp_order_totals() works out the
// import's. The shipping stays. Pure.
function mp_order_totals_after_taken($order, $taken) {

	$slices = array();

	foreach ((array)$taken as $entry) {

		$units = (int)$entry['units'];

		if ($units <= 0) {

			continue;

		}

		$slices[] = array('quantity' => $units, 'discount_total' => mp_line_cancel_discount_share($entry['line'], $units)) + $entry['line'];

	}

	$less = mp_order_totals($slices, 0);

	return array(
		'subtotal' => (int)$order['subtotal'] - $less['subtotal'],
		'discount' => (int)$order['discount'] - $less['discount'],
		'tax'      => (int)$order['tax'] - $less['tax'],
		'total'    => (int)$order['total'] - $less['total']
	);

}

// The one row a lookup found, or null when it found none or more than one.
function mp_order_single_match($rows) {

	return (is_array($rows) && (count($rows) === 1)) ? reset($rows) : null;

}

// Which product here is the marketplace talking about.
//
// The mapping table first, because that is the answer the operator gave and it
// is allowed to disagree with the catalogue. Then the catalogue, which is what a
// shop that lists under the same codes on both sides relies on and saves it
// from having to map every product by hand:
//
//   the product's barcode, for a marketplace that knows products by barcode
//   (Trendyol), where the line's code is a barcode;
//
//   the product's name against the line's sku, the seller's own code that
//   such a marketplace carries beside the barcode (a Trendyol listing is sent
//   with the name as its stock code);
//
//   the product's name against the code itself, which is the seller's code on
//   a marketplace that has no barcode key (n11).
function mp_order_match_product($account, $line) {

	$code = isset($line['code']) ? trim((string)$line['code']) : '';

	if ($code === '') {

		return null;

	}

	$product = db_item("SELECT products.id, products.name, products.inventory, products.inventory_quantity
		FROM marketplace_product_map
		INNER JOIN products ON products.id = marketplace_product_map.product_id
		WHERE (marketplace_product_map.account_id = '" . e((int)$account['id']) . "')
		  AND (marketplace_product_map.remote_code = '" . e($code) . "')
		LIMIT 1");

	if ($product) {

		return $product;

	}

	// remote_code compares byte for byte (utf8mb4_bin), so "abc-1" on the
	// order does not find the product mapped as "ABC-1". A marketplace that
	// sends the code in another case still finds it, but only when one
	// mapping of the account answers: two codes that differ only in case are
	// two products, and picking either would sell the other's stock.
	$product = mp_order_single_match((array) db_items("SELECT products.id, products.name, products.inventory, products.inventory_quantity
		FROM marketplace_product_map
		INNER JOIN products ON products.id = marketplace_product_map.product_id
		WHERE (marketplace_product_map.account_id = '" . e((int)$account['id']) . "')
		  AND (marketplace_product_map.remote_code COLLATE utf8mb4_unicode_ci = '" . e($code) . "')
		LIMIT 2"));

	if ($product) {

		return $product;

	}

	if (mp_provider_keys_by_barcode($account['provider'])) {

		$product = db_item("SELECT products.id, products.name, products.inventory, products.inventory_quantity
			FROM product_barcodes
			INNER JOIN products ON products.id = product_barcodes.product_id
			WHERE product_barcodes.barcode = '" . e($code) . "'
			LIMIT 1");

	}

	$sku = isset($line['sku']) ? trim((string)$line['sku']) : '';

	if (!$product && $sku !== '') {

		$product = db_item("SELECT id, name, inventory, inventory_quantity
			FROM products WHERE name = '" . e($sku) . "' LIMIT 1");

	}

	if (!$product) {

		$product = db_item("SELECT id, name, inventory, inventory_quantity
			FROM products WHERE name = '" . e($code) . "' LIMIT 1");

	}

	if (!$product) {

		return null;

	}

	// Matched on the catalogue alone, so the mapping is written now, under the
	// line's code - the marketplace's key, whichever way the product was found.
	//
	// The marketplace has just said this product is listed over there under
	// this code, which is better evidence than anything the operator could have
	// typed. Without the row nothing else would know: stock changes here are
	// queued per mapping, so a product that sells on the marketplace but was
	// never mapped would drift out of step from its very first sale - which is
	// exactly the product this shop can least afford to oversell.
	//
	// IGNORE because a product is mapped once per account: one already mapped
	// under another code (a second barcode of the same product) keeps the
	// mapping the operator gave it, where a plain INSERT would stop the job on
	// the duplicate key.
	db("INSERT IGNORE INTO marketplace_product_map
		(account_id, product_id, remote_code, status, created_timestamp)
		VALUES (
			'" . e((int)$account['id']) . "',
			'" . e((int)$product['id']) . "',
			'" . e($code) . "',
			'active',
			UNIX_TIMESTAMP())");

	return $product;

}

// The customer, found or made.
//
// Found by e-mail, which is the only thing a marketplace reliably gives that
// this shop also holds; of several contacts with the address the one the buyer's
// name is, else the oldest (pg_contact_of_person()). A corporate order may
// name only the company.
//
// A marketplace that hides the address behind a relay - most do - means every
// order from it lands on one contact. That is wrong, so an address that does
// not look like a person's own is not matched on at all and the order gets its
// own contact row.
function mp_order_contact($customer, $billing) {

	$email = isset($customer['email']) ? pg_email_one_spelling(trim((string)$customer['email'])) : '';

	$first = isset($customer['first_name']) ? trim((string)$customer['first_name']) : '';

	$last = isset($customer['last_name']) ? trim((string)$customer['last_name']) : '';

	if (($email !== '') && mp_order_email_is_personal($email)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

		$name = trim($first . ' ' . $last);

		if (($name === '') && isset($customer['company'])) {

			$name = trim((string)$customer['company']);

		}

		$found = pg_contact_of_person($email, $name);

		if ($found) {

			// The marketplace's name for the buyer, on a contact that has
			// none yet; one the contact already carries is kept.
			$nickname = mp_order_nickname($customer);

			if ($nickname !== '') {

				db("UPDATE contacts SET nickname = '" . e($nickname) . "'
					WHERE (id = '" . e((int)$found) . "') AND ((nickname IS NULL) OR (nickname = ''))");

			}

			return (int) $found;

		}

	}

	$lines = mp_order_address_lines(isset($billing['address_1']) ? $billing['address_1'] : '',
		isset($billing['address_2']) ? $billing['address_2'] : '');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');

	return pg_contact_insert("
		first_name       = '" . e(mb_substr($first, 0, 50)) . "',
		last_name        = '" . e(mb_substr($last, 0, 50)) . "',
		email_address    = '" . e(mb_substr($email, 0, 100)) . "',
		company          = '" . e(mb_substr(isset($customer['company']) ? (string)$customer['company'] : '', 0, pg_contact_company_length())) . "',
		business_address_1 = '" . e($lines['address_1']) . "',
		business_address_2 = '" . e($lines['address_2']) . "',
		business_city    = '" . e(mb_substr(isset($billing['city']) ? (string)$billing['city'] : '', 0, 50)) . "',
		business_state   = '" . e(mb_substr(isset($billing['state']) ? (string)$billing['state'] : '', 0, 50)) . "',
		business_zip_code = '" . e(mb_substr(isset($billing['zip']) ? (string)$billing['zip'] : '', 0, pg_contact_postcode_length())) . "',
		business_country = '" . e(mb_substr(isset($billing['country']) ? (string)$billing['country'] : '', 0, 50)) . "',
		business_phone   = '" . e(mb_substr(isset($customer['phone']) ? (string)$customer['phone'] : '', 0, 50)) . "',
		nickname         = '" . e(mp_order_nickname($customer)) . "',
		" . pg_contact_opt_in_sql(false, true, 0) . ",
		timestamp        = UNIX_TIMESTAMP()");

}

// The tax number and office a marketplace names the buyer by
// (customer['tax_number'], customer['tax_office']), as the order keeps them;
// none for a hidden number (one with asterisks) and for one digit repeated,
// which stands for a buyer who gave none. Pure.
function mp_order_tax($customer, $billing) {

	$read = function ($name) use ($customer) {

		return (is_array($customer) && isset($customer[$name]) && is_scalar($customer[$name])) ? trim((string)$customer[$name]) : '';

	};

	$number = $read('tax_number');

	if (($number === '') || preg_match('/^(\d)\1*$/', $number) || (strpos($number, '*') !== false)) {

		return array();

	}

	return pg_order_tax_typed($number, $read('tax_office'), (is_array($billing) && isset($billing['country'])) ? (string)$billing['country'] : '');

}

// The buyer's name on the marketplace (customer['nickname'], eBay's
// username) as the contact's nickname keeps it: trimmed, at most the
// column's 50 characters, '' when the marketplace names none. An eBay
// account deletion notice finds the buyer's orders by it. Pure.
function mp_order_nickname($customer) {

	$nickname = (is_array($customer) && isset($customer['nickname']) && is_scalar($customer['nickname'])) ? trim((string)$customer['nickname']) : '';

	return mb_substr($nickname, 0, 50);

}

// Is this a person's address, or a marketplace's forwarder?
//
// The large marketplaces hand out a per-order relay address, and matching on
// one of those would file every order they ever send under a single customer.
// The test is the domain: a relay belongs to the marketplace, and a marketplace
// domain is not where a buyer keeps their mail.
function mp_order_email_is_personal($email) {

	$at = strrpos($email, '@');

	if ($at === false) {

		return false;

	}

	$domain = strtolower(substr($email, $at + 1));

	$relays = array(
		'n11.com', 'mail.n11.com', 'pazaryeri.n11.com',
		'trendyol.com', 'mail.trendyol.com', 'trendyolmail.com',
		'hepsiburada.com', 'mail.hepsiburada.com',
		'marketplace.amazon.com', 'marketplace.amazon.com.tr',
		'members.ebay.com',
		'tiktok.com'
	);

	foreach ($relays as $relay) {

		if ($domain === $relay || substr($domain, -strlen('.' . $relay)) === '.' . $relay) {

			return false;

		}

	}

	return true;

}

// The two address lines an order, a recipient and a contact hold (50
// characters each) of the two a marketplace sends. A first line that is too
// long goes on in the second one, cut between two words where it can be, in
// front of what the marketplace put there. cut says that the end of the
// address fitted in neither. Pure.
function mp_order_address_lines($line_1, $line_2, $width = 50) {

	$line_1 = trim((string)$line_1);

	$line_2 = trim((string)$line_2);

	if (mb_strlen($line_1) > $width) {

		$head = mb_substr($line_1, 0, $width + 1);

		$space = mb_strrpos($head, ' ');

		$at = (($space !== false) && ($space > 0)) ? $space : $width;

		$rest = trim(mb_substr($line_1, $at));

		$line_1 = rtrim(mb_substr($line_1, 0, $at));

		$line_2 = ($line_2 === '') ? $rest : $rest . ', ' . $line_2;

	}

	return array(
		'address_1' => $line_1,
		'address_2' => rtrim(mb_substr($line_2, 0, $width)),
		'cut'       => mb_strlen($line_2) > $width
	);

}

// The recipient row, when there is an address worth keeping.
function mp_order_ship_to($order_id, $package) {

	$address = isset($package['shipping_address']) ? (array)$package['shipping_address'] : array();

	$name = isset($address['name']) ? trim((string)$address['name']) : '';

	if ($name === '' && empty($address['address_1'])) {

		return 0;

	}

	if ($name === '') {

		$name = lang('myself');

	}

	$whole = array(isset($address['address_1']) ? (string)$address['address_1'] : '',
		isset($address['address_2']) ? (string)$address['address_2'] : '');

	$lines = mp_order_address_lines($whole[0], $whole[1]);

	// The end of it is on no record here, so the whole address is kept where
	// the person who packs the order can find it.
	if ($lines['cut']) {

		log_activity(lang(array(
			'string' => 'The delivery address of marketplace order {var:1} is longer than the order can hold. The whole address: {var:2}',
			'vars'   => array(isset($package['remote_order_id']) ? (string)$package['remote_order_id'] : '', trim(implode(' ', $whole)))
		)), 'system');

	}

	db("INSERT INTO ship_tos SET
		order_id        = '" . e((int)$order_id) . "',
		ship_to_name    = '" . e(mb_substr($name, 0, 50)) . "',
		address_1       = '" . e($lines['address_1']) . "',
		address_2       = '" . e($lines['address_2']) . "',
		city            = '" . e(mb_substr(isset($address['city']) ? (string)$address['city'] : '', 0, 50)) . "',
		state           = '" . e(mb_substr(isset($address['state']) ? (string)$address['state'] : '', 0, 50)) . "',
		zip_code        = '" . e(mb_substr(isset($address['zip']) ? (string)$address['zip'] : '', 0, 50)) . "',
		country         = '" . e(mb_substr(isset($address['country']) ? (string)$address['country'] : '', 0, 50)) . "',
		phone_number    = '" . e(mb_substr(isset($address['phone']) ? (string)$address['phone'] : '', 0, 50)) . "'"
		. mp_order_ship_to_district_sql($address));

	return (int) mysqli_insert_id(db::$con);

}

// The district part of the recipient's INSERT: the package's district once
// ship_tos.district exists, nothing before step 11.0.134.
function mp_order_ship_to_district_sql($address, $ready = null) {

	return pg_ship_to_district_set_sql(isset($address['district']) ? $address['district'] : '', $ready);

}

// The next order number.
//
// Same four statements the checkout uses (submit_order.php), and the reason
// they are alone in this function rather than inline above: LOCK TABLES applies
// to the whole connection, so between the lock and the unlock every query
// against any other table fails with "was not locked with LOCK TABLES". Nothing
// else may happen in here.
function mp_order_number() {

	$number = 0;

	db("LOCK TABLES next_order_number WRITE");

	$row = db_item("SELECT next_order_number FROM next_order_number LIMIT 1");

	if ($row) {

		$number = (int) $row['next_order_number'];

		db("UPDATE next_order_number SET next_order_number = next_order_number + 1");

	} else {

		$number = 1;

		db("INSERT INTO next_order_number (next_order_number) VALUES (2)");

	}

	db("UNLOCK TABLES");

	return $number;

}

// The stock comes off, which is the reason for importing the order at all.
//
// Same rule the checkout follows: only a product that tracks stock, and only
// down to zero rather than through it - a marketplace can sell what this shop
// thinks it does not have, and a negative quantity would then be pushed back
// out to every other marketplace as if it meant something.
function mp_order_take_stock($matched, $order_ref = '') {

	$product_ids = array();

	foreach ($matched as $entry) {

		$product_ids[] = (int) $entry['product']['id'];

	}

	$bundle_ids = pg_bundle_ids_among($product_ids);

	foreach ($matched as $entry) {

		$product = $entry['product'];

		// A bundle takes its components' stock (includes/fn/bundles.php).
		if (isset($bundle_ids[(int) $product['id']]) && !empty($entry['order_item_id'])) {

			pg_bundle_take_stock($entry['order_item_id'], $product['id'], max(1, (int)$entry['line']['quantity']), 'marketplace');

			continue;

		}

		// An untracked product took nothing: the line records 0, so a cancel
		// after tracking is switched on puts nothing back.
		if (empty($product['inventory'])) {

			pg_stock_taken_record('order_items', (int) ($entry['order_item_id'] ?? 0), 0);

			continue;

		}

		$quantity = max(1, (int)$entry['line']['quantity']);

		$product_id = (int) $product['id'];

		// Down to 0, or with stock locations what the default location holds,
		// nothing from another one. The line keeps what the write took
		// (stock_taken), so a cancel puts back only that.
		$take = pg_stock_order_take($product_id, $quantity, 0, 'marketplace', $order_ref);

		pg_stock_taken_record('order_items', (int) ($entry['order_item_id'] ?? 0), $take['taken']);

		// The stamp lets a system syncing with GET /products?updated_since=
		// list the product; this path announces no webhook event.
		db("UPDATE products SET timestamp = UNIX_TIMESTAMP() WHERE id = '" . e($product_id) . "'");

		$left = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . e($product_id) . "'");

		if ($left <= 0) {

			db("UPDATE products SET out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()
				WHERE (id = '" . e($product_id) . "') AND (inventory_quantity <= 0) AND (out_of_stock != '1')");

			// The guard above makes the flag and the warning happen once per
			// product, as a web order's (order_completion.php): a product
			// already out of stock is not announced again by every order.
			if (mysqli_affected_rows(db::$con) > 0) {

				if (function_exists('pg_page_cache_mark_dirty')) {

					pg_page_cache_mark_dirty();

				}

				if (function_exists('create_notification')) {

					create_notification(array(
						'action'     => 'out_stock',
						'type'       => 'warning',
						'title'      => $product['name'],
						'product_id' => $product_id,
						'user'       => 'system'
					));

				}

			}

		}

		// And back out to wherever else this product is listed. This is the
		// half that makes importing worth doing: a sale on one marketplace
		// takes the item off the shelf on all of them.
		if (function_exists('pg_marketplace_product_changed')) {

			pg_marketplace_product_changed($product_id, 1);

		}

	}

}

function mp_order_failed($map_id, $message) {

	db("UPDATE marketplace_order_map
		SET status = 'failed',
			last_error = '" . e(mb_substr((string)$message, 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e((int)$map_id) . "'");

}


/* ------------------------------------------------------------------- events */

// What a marketplace.order.* event carries. id is the order's, as in every
// order.* event; then the account, its provider and the marketplace's own
// order and package ids, and the package's status as the event saw it (the map
// row may not have caught up yet, so the caller can name it). Nothing else of
// the account goes out: its credentials never leave this file. An extra field
// (the tracking link of a shipment) is added after the base fields and never
// replaces one.
function mp_order_event_payload($account, $map, $order_number, $remote_status = '', $extra = array()) {

	$payload = array(
		'id'                => (int)$map['order_id'],
		'order_number'      => (string)$order_number,
		'account_id'        => (int)$account['id'],
		'provider'          => (string)$account['provider'],
		'remote_order_id'   => (string)$map['remote_order_id'],
		'remote_package_id' => (string)$map['remote_package_id'],
		'remote_status'     => ((string)$remote_status !== '') ? (string)$remote_status : (string)$map['remote_status']
	);

	return $payload + (array)$extra;

}

// Announce a marketplace.order.* event for one map row. Queued, never sent
// here, and silent without the API (pg_announce()), so an event is never the
// reason an import, a cancellation or a shipment report fails. A row without
// an order (a package cancelled before its import) has nothing to announce.
function mp_order_announce($event, $account, $map_id, $remote_status = '', $extra = array()) {

	if (!function_exists('pg_announce')) {

		return;

	}

	$map = db_item("SELECT order_id, remote_order_id, remote_package_id, remote_status
		FROM marketplace_order_map
		WHERE id = '" . e((int)$map_id) . "'");

	if (!$map || ((int)$map['order_id'] <= 0)) {

		return;

	}

	$order_number = (string)db_value("SELECT order_number FROM orders WHERE id = '" . e((int)$map['order_id']) . "'");

	pg_announce($event, mp_order_event_payload($account, $map, $order_number, $remote_status, $extra));

}
