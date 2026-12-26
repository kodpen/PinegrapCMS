<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// n11.
//
// Their REST surface, verified against developer.n11.com on 2026-09-06. The
// older SOAP services still answer, and most of the integrations written for
// this marketplace speak them; this connector does not, because n11 has moved
// its own documentation to the REST endpoints and the product services there
// are the ones that take a batch.
//
// Two things about this provider decide the shape of everything below.
//
// It is asynchronous. A push is not a write - it is a submission. The call
// answers with a task id and the words IN_QUEUE, and whether the twelve hundred
// products in that batch actually landed is a separate question asked later, of
// a different endpoint, which answers per SKU. A connector that reported success
// on the submission would be reporting that the letter was posted.
//
// It is batched. One request carries a thousand SKUs, and the rate limit is
// counted in requests. Sending products one at a time is not a slower version of
// the same thing; it is the difference between one call and a thousand.
//
// Credentials go in headers named appKey and appSecret. Not a bearer token, not
// Basic - the header names are theirs and are case-sensitive enough that the
// documentation writes them both ways for different services. Both spellings
// are sent, which costs two headers and removes a class of bug that only shows
// up on one endpoint.
//
// A function that talks to n11 may take an optional $transport, a callable with
// the signature of api_http_request(). The connector table never passes one, so
// production traffic always goes through the address-checked client; the tests
// pass one that answers from saved responses.

if (!defined('PG_INIT_LOADED')) {

	exit;

}

function mp_n11_connector() {

	return array(
		'test_credentials' => 'mp_n11_test_credentials',
		'push_stock_price' => 'mp_n11_push_stock_price',
		'read_task'        => 'mp_n11_read_task',
		'categories'       => 'mp_n11_categories',
		'pull_orders'      => 'mp_n11_pull_orders',
		'approve_lines'    => 'mp_n11_approve_lines',
		'send_invoice_link' => 'mp_n11_send_invoice_link',
		'order_stage'      => 'mp_n11_order_stage',
		'request_collection' => 'mp_n11_request_collection',
		'category_tree'    => 'mp_n11_category_tree',
		'category_attributes' => 'mp_n11_category_attributes',
		'create_listings'  => 'mp_n11_create_listings',
		'remote_products'  => 'mp_n11_remote_products'
	);

}

function mp_n11_base() {

	return 'https://api.n11.com';

}

// The name n11 files this traffic under. Their support asks for it when a
// batch goes missing, and it is how they tell one integrator's calls from
// another's, so it is sent on every product call rather than left empty.
function mp_n11_integrator() {

	return 'Pinegrap';

}

function mp_n11_headers($account) {

	$key    = isset($account['credentials']['app_key'])    ? (string)$account['credentials']['app_key']    : '';
	$secret = isset($account['credentials']['app_secret']) ? (string)$account['credentials']['app_secret'] : '';

	// Both spellings. Their own documentation writes appKey on the product
	// services and appkey on the order services, and a header the receiver does
	// not recognise is ignored rather than refused.
	return array(
		'Content-Type: application/json',
		'Accept: application/json',
		'appKey: ' . $key,
		'appSecret: ' . $secret,
		'appkey: ' . $key,
		'appsecret: ' . $secret
	);

}

// One call, with their answer already read.
//
// n11 does not always use the status code to say no: a rejected batch can come
// back 200 with status REJECT in the body, and an expired key can come back 200
// with an error object. So the body is parsed first and the status code is only
// the fallback.
function mp_n11_call($account, $method, $path, $body = null, $max_body = 0, $transport = null) {

	if ($transport === null) {

		$transport = 'api_http_request';

	}

	$outcome = call_user_func($transport, $method, mp_n11_base() . $path, array(
		'body'     => ($body === null) ? null : json_encode($body),
		'headers'  => mp_n11_headers($account),
		'timeout'  => 30,
		'max_body' => $max_body,
		'agent'    => 'marketplace'
	));

	if ($outcome['error'] !== '') {

		// A transport failure. Their server, the network, or a certificate -
		// all three are worth trying again.
		return mp_error($outcome['error'], true);

	}

	// A refusal of the credentials themselves, before anything else is read.
	//
	// n11 answers these with an HTML page rather than their error envelope, so
	// without this the operator is told the reply was not JSON - which is true,
	// and useless. This is the one failure somebody testing a connection is
	// most likely to be looking at.
	if ($outcome['status'] === 401 || $outcome['status'] === 403) {

		return mp_error(lang('n11 did not accept the API key and secret. Check them in your n11 store panel, under API settings.'));

	}

	// Their own rate limit, which is a thousand requests a minute per store.
	if ($outcome['status'] === 429) {

		return mp_error(lang('n11 is rate limiting this store. The queue will try again shortly.'), true);

	}

	$decoded = json_decode($outcome['body'], true);

	if (!is_array($decoded)) {

		// A body as long as the limit was cut off there, and what is left is
		// never JSON. Said as what it is: "not JSON" reads like a fault on
		// their side, and asking again gets the same cut. Only a successful
		// answer is treated as cut off: a failed status (5xx, 408) keeps the
		// not-JSON error below, which names the status and keeps
		// api_http_should_retry() so the sync queue still tries it again.
		if ($outcome['ok'] && ($max_body > 0) && (strlen((string)$outcome['body']) >= $max_body)) {

			return mp_error(lang(array(
				'string' => 'n11 answered with more than the {var:1} bytes this call reads, so the answer was cut off.',
				'vars'   => array($max_body)
			)));

		}

		return mp_error(
			lang(array('string' => 'n11 answered {var:1} with something that is not JSON.', 'vars' => array($outcome['status']))),
			api_http_should_retry($outcome));

	}

	// Their error envelope. Seen as {"errors":[{"errorMessage":...}]} and as
	// {"error":{"errorMessage":...}} depending on the service.
	$message = mp_n11_error_message($decoded);

	if ($message !== '') {

		return mp_error($message, api_http_should_retry($outcome), $decoded);

	}

	if (!$outcome['ok']) {

		return mp_error(
			lang(array('string' => 'n11 answered {var:1}.', 'vars' => array($outcome['status']))),
			api_http_should_retry($outcome),
			$decoded);

	}

	return mp_ok($decoded);

}

// Their error text, wherever this particular service put it.
function mp_n11_error_message($decoded) {

	if (isset($decoded['errors']) && is_array($decoded['errors'])) {

		$parts = array();

		foreach ($decoded['errors'] as $error) {

			if (is_array($error)) {

				$parts[] = isset($error['errorMessage']) ? $error['errorMessage']
					: (isset($error['message']) ? $error['message'] : json_encode($error));

			} else {

				$parts[] = (string) $error;

			}

		}

		$joined = trim(implode('; ', array_filter($parts)));

		if ($joined !== '') {

			return $joined;

		}

	}

	if (isset($decoded['error']) && is_array($decoded['error'])) {

		if (isset($decoded['error']['errorMessage'])) {

			return (string) $decoded['error']['errorMessage'];

		}

		if (isset($decoded['error']['message'])) {

			return (string) $decoded['error']['message'];

		}

	}

	return '';

}

/* ------------------------------------------------------------ can we talk */

// The category tree is the cheapest authenticated call they have, and it is a
// GET, so a wrong key is answered without anything having been submitted. It is
// also the whole tree, so it is read with the same limit as the category sync:
// a smaller one cuts the answer and fails the test with the right key.
function mp_n11_test_credentials($account, $transport = null) {

	$result = mp_n11_call($account, 'GET', '/cdn/categories', null, mp_n11_category_tree_bytes(), $transport);

	if (!$result['ok']) {

		return $result;

	}

	$count = isset($result['data']['categories']) ? count((array)$result['data']['categories']) : 0;

	if (!$count) {

		return mp_error(lang('n11 answered, but returned no categories. The key may belong to a closed store.'));

	}

	return mp_ok(array('categories' => $count));

}

function mp_n11_categories($account) {

	// The whole tree, and it is large - the default response cap would cut it
	// in half and leave json_decode() with a fragment.
	return mp_n11_call($account, 'GET', '/cdn/categories', null, mp_n11_category_tree_bytes());

}

// How much of their category tree answer is read. Every call to /cdn/categories
// uses this one limit.
function mp_n11_category_tree_bytes() {

	return 8388608;

}

/* --------------------------------------------------------- stock and price */

// Send a batch of stock and price changes.
//
// $rows is what mp_product_row() built, one per product. Answers a task handle
// in data['task_id']; the batch is not finished until read_task() says so.
//
// What is sent per SKU is decided here (mp_n11_stock_price_skus()) rather
// than by the caller:
//
//   stockCode is the product's code on their side, and it is the only field
//   that identifies the row. A product mapped to the wrong code updates
//   somebody else's listing, which is why the mapping screen makes the operator
//   type it rather than guessing from the name.
//
//   listPrice and salePrice go together or not at all - their rule, and it is
//   enforced here because sending one alone is accepted and then rejected per
//   SKU on the task, hours later. The shop has one price, so both carry it,
//   and it already includes the tax the checkout adds (mp_product_price()):
//   n11 quotes its prices with the VAT inside.
//
//   Sending price at all is optional per account. A shop that sets its
//   marketplace prices by hand over there - most do, because the commission
//   makes them different from the shelf price - turns price off and this sends
//   quantity alone.
//
//   A product n11 ships from its own warehouse gets its price only: that
//   stock is n11's to keep.
function mp_n11_push_stock_price($account, $rows) {

	$rows = (array) $rows;

	if (!$rows) {

		return mp_error(lang('Nothing to send.'));

	}

	// Their ceiling, and the reason the caller batches at all.
	if (count($rows) > 1000) {

		$rows = array_slice($rows, 0, 1000);

	}

	if (empty($account['push_price']) && empty($account['push_stock'])) {

		return mp_error(lang('This account sends neither stock nor price.'));

	}

	$codes = array();

	foreach ($rows as $row) {

		$codes[] = trim((string)$row['remote_code']);

	}

	$built = mp_n11_stock_price_skus($account, $rows, mp_n11_warehouse_codes($account, $codes));

	$skus = $built['skus'];

	if (!$skus) {

		// Only n11 warehouse stock was left to send, which is n11's, or every
		// other product was refused: nothing to say, and nothing wrong with
		// the batch either (the refused rows fail on their own reason, the
		// rest are closed as done).
		if (($built['warehouse'] > 0) || $built['refused']) {

			return mp_ok(array('task_id' => '', 'sent' => 0, 'refused' => $built['refused']));

		}

		return mp_error(lang('None of these products has anything to send: no code, or no stock and no price.'));

	}

	$result = mp_n11_call($account, 'POST', '/ms/product/tasks/price-stock-update', array(
		'payload' => array(
			'integrator' => mp_n11_integrator(),
			'skus'       => $skus
		)
	), 8000);

	if (!$result['ok']) {

		return $result;

	}

	$handle = mp_n11_task_handle($result['data'], count($skus));

	if ($handle['ok'] && $built['refused']) {

		$handle['data']['refused'] = $built['refused'];

	}

	return $handle;

}

// The skus of one price-stock-update request, and how many products the n11
// warehouse holds the stock of. $warehouse maps a stock code to true for a
// product n11 ships from its warehouse: only the price of such a product is
// the seller's to change (developer.n11.com, n11depom), so its quantity is
// never sent, and on an account that sends stock alone it has nothing to
// send. Codes are compared byte for byte, as the catalogue keeps them.
//
// Answers skus (stockCode, and quantity and/or the prices), warehouse, and
// refused: product id => reason, for a product that has no price on an
// account that sends prices.
function mp_n11_stock_price_skus($account, $rows, $warehouse = array()) {

	$with_price = !empty($account['push_price']);
	$with_stock = !empty($account['push_stock']);

	$skus = array();
	$held = 0;
	$refused = array();

	foreach ((array) $rows as $row) {

		$code = trim((string)$row['remote_code']);

		if ($code === '') {

			continue;

		}

		$sku = array('stockCode' => $code);

		$in_warehouse = isset($warehouse[$code]);

		if ($in_warehouse && $with_stock) {

			$held++;

		}

		// A product that does not track stock has no quantity to send, and
		// sending zero is not the same as saying nothing: it takes the listing
		// off sale. A shop selling a service or a download this way would have
		// found every one of them at zero on the marketplace, permanently.
		if ($with_stock && !empty($row['tracked']) && !$in_warehouse) {

			$sku['quantity'] = (int) $row['quantity'];

		}

		if ($with_price) {

			// A product without a price would be put on sale over there for
			// 0.00. It is refused on its own instead, stock included, and fails
			// on its mapping row until a price is typed.
			if (round((float)$row['price_major'], 2) <= 0) {

				$refused[isset($row['product_id']) ? (int)$row['product_id'] : 0] = lang(array(
					'string' => '{var:1} has no price, so n11 is not sent its stock and price.',
					'vars'   => array($code)
				));

				continue;

			}

			// Two decimal places with a point, which is their format. The shop
			// keeps minor units, so this is the one place the hundred lives.
			$price = number_format((float)$row['price_major'], 2, '.', '');

			$sku['listPrice']    = $price;
			$sku['salePrice']    = $price;
			$sku['currencyType'] = mp_n11_currency();

		}

		// Nothing left to say about this one: it does not track stock (or n11
		// keeps it) and this account does not send prices.
		if (count($sku) === 1) {

			continue;

		}

		$skus[] = $sku;

	}

	return array('skus' => $skus, 'warehouse' => $held, 'refused' => $refused);

}

// Which of $codes the account's catalogue, as last read on the marketplace
// products screen, lists as shipped from the n11 warehouse: code => true. A
// store whose catalogue was never read, or a site without the table, gets an
// empty list and every quantity is sent, as before.
function mp_n11_warehouse_codes($account, $codes) {

	$list = array();

	foreach ((array) $codes as $code) {

		$code = (string) $code;

		if ($code !== '') {

			$list[$code] = "'" . e($code) . "'";

		}

	}

	if (!$list) {

		return array();

	}

	$rows = db_items("SELECT remote_code FROM marketplace_remote_products
		WHERE (account_id = '" . e((int) $account['id']) . "')
		  AND (remote_code IN (" . implode(',', $list) . "))
		  AND (CONCAT('/', remote_status, '/') LIKE '%/N11\\_Warehouse/%')");

	$held = array();

	foreach (is_array($rows) ? $rows : array() as $row) {

		$held[(string) $row['remote_code']] = true;

	}

	return $held;

}

// What came back from a submission.
//
// IN_QUEUE with an id is the only answer that means "ask again later". REJECT
// is the whole batch refused before it was looked at, and the reasons are the
// only explanation there will be - there is no task to query afterwards.
function mp_n11_task_handle($data, $sent) {

	$status = isset($data['status']) ? (string)$data['status'] : '';

	$task_id = isset($data['id']) ? (string)$data['id'] : '';

	// REJECT is the batch refused before it was looked at, and it is the only
	// answer that is final. Anything else without an id is an answer that could
	// not be read, which is a different thing and is worth asking again - the
	// two were folded together here at first, and that turned a momentary
	// oddity in their reply into a batch permanently marked as failed.
	if ($status === 'REJECT') {

		$reasons = isset($data['reasons']) ? mp_n11_reason_text($data['reasons']) : '';

		return mp_error(($reasons !== '')
			? $reasons
			: lang('n11 refused the batch without saying why.'));

	}

	if ($task_id === '') {

		return mp_error(lang('n11 accepted the batch but did not return a task id.'), true);

	}

	return mp_ok(array('task_id' => $task_id, 'sent' => (int)$sent));

}

// The result of an earlier batch, per SKU.
//
// Answers data['finished'] false while it is still running, and otherwise a
// results map keyed by stockCode. n11 reports the task as PROCESSED even when
// every line in it failed, so "finished" and "worked" are two different
// questions and the caller is given both.
function mp_n11_read_task($account, $task_id, $transport = null) {

	$task_id = trim((string)$task_id);

	if ($task_id === '') {

		return mp_error(lang('No task to ask about.'));

	}

	$result = mp_n11_call($account, 'POST', '/ms/product/task-details/page-query', array(
		'taskId'   => (int)$task_id,
		'pageable' => array('page' => 0, 'size' => 1000)
	), 4194304, $transport);

	if (!$result['ok']) {

		return $result;

	}

	$data = $result['data'];

	$status = isset($data['status']) ? (string)$data['status'] : '';

	if ($status === 'IN_QUEUE') {

		return mp_ok(array('finished' => false, 'status' => $status, 'results' => array()));

	}

	if ($status === 'REJECT') {

		$reasons = isset($data['reasons']) ? mp_n11_reason_text($data['reasons']) : '';

		return mp_error(($reasons !== '') ? $reasons : lang('n11 rejected the batch.'));

	}

	$results = array();

	$content = array();

	if (isset($data['skus']['content']) && is_array($data['skus']['content'])) {

		$content = $data['skus']['content'];

	}

	foreach ($content as $line) {

		if (!is_array($line)) {

			continue;

		}

		// itemCode is the stockCode that was sent. It is how a line in their
		// answer is matched back to a product here; there is no other key.
		$code = isset($line['itemCode']) ? (string)$line['itemCode'] : '';

		if ($code === '') {

			continue;

		}

		$line_status = isset($line['status']) ? (string)$line['status'] : '';

		$reasons = array();

		if (isset($line['reasons'])) {

			$reasons = (array) $line['reasons'];

		} elseif (isset($line['sku']['reasons'])) {

			$reasons = (array) $line['sku']['reasons'];

		}

		$results[$code] = array(
			'ok'     => ($line_status === 'SUCCESS'),
			'status' => $line_status,
			'error'  => mp_n11_reason_text($reasons)
		);

	}

	return mp_ok(array(
		'finished' => true,
		'status'   => ($status !== '') ? $status : 'PROCESSED',
		'results'  => $results
	));

}

// Their reasons come as strings on some services and as objects on others.
function mp_n11_reason_text($reasons) {

	$parts = array();

	foreach ((array)$reasons as $reason) {

		if (is_array($reason)) {

			$parts[] = isset($reason['message']) ? $reason['message']
				: (isset($reason['errorMessage']) ? $reason['errorMessage'] : json_encode($reason));

		} else {

			$parts[] = (string) $reason;

		}

	}

	return mb_substr(trim(implode('; ', array_filter($parts))), 0, 500);

}


/* ------------------------------------------------------------------ orders */

// Their orders since a moment, as packages.
//
// The package, not the order, is the unit. n11 splits a customer order into
// shipment packages and it is the package that carries a status, a courier and
// a tracking number; two packages of one order arrive here as two entries and
// are imported as two orders, because that is how they will be shipped.
//
// Time is milliseconds and their clock is GMT+3, not UTC. Sending a UTC
// timestamp reads as three hours earlier over there, which quietly re-imports
// three hours of orders on every poll - or, going the other way, skips them.
//
// The window is closed at both ends, and it starts a little before $since. A
// feed that is queried right up to "now" loses whatever was written in the
// second the query was made; the overlap costs nothing because the importer is
// keyed on the package id and refuses a repeat.
//
// Answers data['read_to'], the moment the cursor may move to. When the feed
// ran out that is now, held to the end of the window asked for
// (mp_n11_read_to()). When the page cap ran out first it is the modification
// time of the last package read: the feed is asked in ascending order of that
// time, so everything not yet read was modified at or after it, and the next
// pass starts there and reads on.
function mp_n11_pull_orders($account, $since, $transport = null) {

	$since = (int) $since;

	if ($since <= 0) {

		// A first pull. A week is long enough to catch what is still unshipped
		// without walking the whole history of the store.
		$since = time() - 604800;

	}

	$start = ($since - 300) * 1000;

	$end = (time() + 60) * 1000;

	$packages = array();

	// Their ceiling is a hundred a page. The cap on pages is what stops a first
	// pull on a busy store from running until the cron is killed; whatever is
	// left is picked up on the next pass, because the cursor only moves as far
	// as what was actually read.
	$pages = 20;

	// Twenty full pages that all sit inside the five-minute overlap would hand
	// the next pass the same start, and it would read the same twenty pages for
	// ever. Only then does the pull read on past the cap, up to this ceiling,
	// until the last package read is newer than where it started. The ceiling is
	// a hundred pages' worth of entries new to this pass: a window started again
	// reads the entries of its last moment a second time, so the new entries are
	// counted, not the requests, which are held to three times as many.
	$ceiling = 100;

	// The modification time of the last package read that carried one.
	$reached = 0;

	$more = false;

	// After a full page the window starts again just before the last moment read
	// (mp_feed_next_page()), so the page asked for is mostly 0.
	$page = 0;

	$seen = array();

	// Entries new to this pass, which the ceiling counts.
	$fresh = 0;

	for ($request = 0; ($request < 3 * $ceiling) && ($page < $ceiling) && ($fresh < $ceiling * 100); $request++) {

		$path = '/rest/delivery/v1/shipmentPackages'
			. '?startDate=' . $start
			. '&endDate=' . $end
			. '&page=' . $page
			. '&size=100'
			. '&orderByField=true'
			. '&orderByDirection=ASC';

		$result = mp_n11_call($account, 'GET', $path, null, 4194304, $transport);

		if (!$result['ok']) {

			// Whatever was read before the failure is still worth importing, and
			// the caller is told not to move the cursor past it.
			return mp_error($result['error'], !empty($result['retry']),
				array('packages' => $packages, 'complete' => false));

		}

		$content = mp_n11_order_content($result['data']);

		$first = 0;

		$last = 0;

		foreach (array_values($content) as $index => $entry) {

			$moment = (is_array($entry) && isset($entry['lastModifiedDate']))
				? mp_feed_moment($entry['lastModifiedDate']) : 0;

			if ($index === 0) {

				$first = $moment;

			}

			$last = $moment;

			$package = mp_n11_package($entry);

			if (($package !== null) && ($package['placed_at'] > 0)) {

				$reached = (int) $package['placed_at'];

			}

			// An entry read again at the same moment is not new, whether or not
			// it is one to import.
			$id = (is_array($entry) && isset($entry['id'])) ? (string) $entry['id'] : '';

			if (($id !== '') && !mp_feed_first_time($seen, $id, $moment)) {

				continue;

			}

			$fresh++;

			if ($package !== null) {

				$packages[] = $package;

			}

		}

		$more = (count($content) >= 100);

		if (!$more) {

			break;

		}

		if (($request + 1 >= $pages) && ($reached > $since)) {

			break;

		}

		list($start, $page) = mp_feed_next_page($start, $page, $first, $last);

	}

	if (!$more) {

		return mp_ok(array('packages' => $packages, 'complete' => true, 'read_to' => mp_n11_read_to($end, time())));

	}

	if ($reached > $since) {

		return mp_ok(array('packages' => $packages, 'complete' => true, 'read_to' => $reached, 'more' => true));

	}

	// Even the ceiling did not get past the start. The packages are imported
	// and the cursor stays where it was rather than jumping over the rest.
	return mp_ok(array('packages' => $packages, 'complete' => false, 'more' => true));

}

// How far a pull that read its feed to the end may move the cursor: now, but
// never past the end of the window it asked for ($end, milliseconds). That
// end is fixed when the pull starts; a pass that took longer than the window's
// minute and the next pass's five-minute overlap would otherwise step over
// every package modified after the window closed, and never import them.
// Pure.
function mp_n11_read_to($end, $now) {

	return min((int)$now, (int)floor($end / 1000));

}

// Their listing wraps the rows differently depending on the service and the
// day: content, shipmentPackages, or the bare array.
function mp_n11_order_content($data) {

	foreach (array('content', 'shipmentPackages', 'packages') as $key) {

		if (isset($data[$key]) && is_array($data[$key])) {

			return $data[$key];

		}

	}

	// A bare list, which is what an empty page sometimes answers with.
	if (isset($data[0]) && is_array($data[0])) {

		return $data;

	}

	return array();

}

// One of their packages in the shape the importer reads.
//
// Money is the reason this is not a straight copy. n11 quotes prices as decimal
// major units - 199.90 - and this shop stores minor units, so every amount is
// multiplied here rather than in the importer, once, where the marketplace's
// own convention is known.
//
// The discounts are the fiddly part: sellerDiscount and sellerCouponDiscount
// come off the seller, mallDiscount is n11's own money and the seller is paid
// as if it had not happened. So only the seller's two are a discount on this
// order; counting the mall's would understate what was earned.
function mp_n11_package($entry) {

	if (!is_array($entry)) {

		return null;

	}

	$package_id = isset($entry['id']) ? (string)$entry['id'] : '';

	if ($package_id === '') {

		return null;

	}

	$lines = array();

	$raw_lines = isset($entry['lines']) && is_array($entry['lines']) ? $entry['lines'] : array();

	foreach ($raw_lines as $line) {

		if (!is_array($line)) {

			continue;

		}

		$quantity = isset($line['quantity']) ? max(1, (int)$line['quantity']) : 1;

		$discount = mp_n11_minor($line, 'sellerDiscount') + mp_n11_minor($line, 'sellerCouponDiscount');

		$lines[] = array(
			'remote_line_id' => isset($line['orderLineId']) ? (string)$line['orderLineId'] : '',
			// stockCode is the seller's own product code - the one the mapping
			// screen matches on. productId is n11's and means nothing here.
			'code'           => isset($line['stockCode']) ? trim((string)$line['stockCode']) : '',
			'name'           => isset($line['productName']) ? (string)$line['productName'] : '',
			'quantity'       => $quantity,
			'price'          => mp_n11_minor($line, 'price'),
			// They quote tax inside the price rather than beside it, so there is
			// nothing to add here. The shop works the same way for a value added
			// tax, which is what this marketplace trades under.
			'tax'            => 0,
			// Per unit, like everything else the importer is handed. n11 gives
			// the discount for the whole line, and a line amount that does not
			// divide by the quantity has no exact unit value (10.00 over three
			// is 3.33 three times), so the line's own amount travels beside it
			// and the order's discount is summed from that.
			'discount'       => ($quantity > 0) ? (int) round($discount / $quantity) : $discount,
			'discount_total' => $discount,
			'status'         => isset($line['orderItemLineItemStatusName'])
				? (string)$line['orderItemLineItemStatusName'] : ''
		);

	}

	$name = isset($entry['customerfullName']) ? trim((string)$entry['customerfullName']) : '';

	$space = ($name !== '') ? strrpos($name, ' ') : false;

	return array(
		'remote_order_id'   => isset($entry['orderNumber']) ? (string)$entry['orderNumber'] : $package_id,
		'remote_package_id' => $package_id,
		'remote_status'     => isset($entry['shipmentPackageStatus']) ? (string)$entry['shipmentPackageStatus'] : '',
		// The modification time, on the scale the feed is asked on: "Try
		// again" moves the pull cursor back to it. The order is dated by the
		// creation time.
		'placed_at'         => mp_n11_seconds($entry, 'lastModifiedDate'),
		'ordered_at'        => mp_n11_seconds($entry, 'createDate'),
		'currency'          => 'TRY',
		'customer' => array(
			// One field, and the surname is the last word of it. Wrong for a
			// double-barrelled surname and right for everything else; there is
			// no second field to read.
			'first_name' => ($space === false) ? $name : trim(substr($name, 0, $space)),
			'last_name'  => ($space === false) ? ''    : trim(substr($name, $space + 1)),
			'email'      => isset($entry['customerEmail']) ? (string)$entry['customerEmail'] : '',
			'phone'      => mp_n11_address_field($entry, 'shippingAddress', 'phone'),
			'company'    => ''
		) + mp_n11_tax($entry),
		'billing'          => mp_n11_address($entry, 'billingAddress'),
		'shipping_address' => mp_n11_address($entry, 'shippingAddress'),
		'shipping_cost'    => 0,
		// n11 assigns the courier and the number - a seller on this marketplace
		// ships through their contracted carriers, so the tracking travels this
		// way rather than being pushed back.
		'tracking' => array(
			'number'   => isset($entry['cargoTrackingNumber']) ? (string)$entry['cargoTrackingNumber'] : '',
			'carrier'  => isset($entry['cargoProviderName']) ? (string)$entry['cargoProviderName'] : '',
			'link'     => isset($entry['cargoTrackingLink']) ? (string)$entry['cargoTrackingLink'] : ''
		),
		'lines'            => $lines
	);

}

// The number the package's invoice is made out to: a company's tax number and
// tax office, else the person's identity number. Read on the package, then on
// its billing address, which names the office taxHouse. Pure.
function mp_n11_tax($entry) {

	$billing = (isset($entry['billingAddress']) && is_array($entry['billingAddress'])) ? $entry['billingAddress'] : array();

	$read = function ($name, $billing_name) use ($entry, $billing) {

		foreach (array(array($entry, $name), array($billing, $billing_name)) as $place) {

			list($row, $key) = $place;

			if (isset($row[$key]) && is_scalar($row[$key]) && (trim((string)$row[$key]) !== '')) {

				return trim((string)$row[$key]);

			}

		}

		return '';

	};

	$company = $read('taxId', 'taxId');

	if ($company !== '') {

		return array('tax_number' => $company, 'tax_office' => $read('taxOffice', 'taxHouse'));

	}

	return array('tax_number' => $read('tcIdentityNumber', 'tcId'), 'tax_office' => '');

}

// One of their addresses in the importer's shape.
//
// Their city is the province and their district the town within it; the
// store keeps the town as the city and the province as the state, the way a
// Turkish address is entered at checkout; the town also goes to
// ship_tos.district. Only an order being created reads
// this (mp_order_ship_to() inserts the address once), so orders imported
// earlier keep the two the other way round.
function mp_n11_address($entry, $key) {

	$address = (isset($entry[$key]) && is_array($entry[$key])) ? $entry[$key] : array();

	if (!$address) {

		return array();

	}

	$read = function ($names) use ($address) {

		foreach ($names as $name) {

			if (isset($address[$name]) && trim((string)$address[$name]) !== '') {

				return trim((string)$address[$name]);

			}

		}

		return '';

	};

	return array(
		'name'      => $read(array('fullName', 'firstName')),
		'address_1' => $read(array('address', 'addressText', 'fullAddress')),
		'address_2' => $read(array('neighborhood', 'address2')),
		'city'      => $read(array('district', 'districtName', 'town')),
		'district'  => $read(array('district', 'districtName', 'town')),
		'state'     => $read(array('city', 'cityName')),
		'zip'       => $read(array('postalCode', 'zipCode')),
		// n11 sells and delivers in Turkey only and names no country; an
		// empty one left the label without the province's code.
		'country'   => ($read(array('country', 'countryName')) !== '') ? $read(array('country', 'countryName')) : 'TR',
		'phone'     => $read(array('gsm', 'phone', 'mobilePhone'))
	);

}

// One field of one of their addresses, named by the importer's key (the shape
// mp_n11_address() answers with), not by theirs.
function mp_n11_address_field($entry, $key, $field) {

	$address = mp_n11_address($entry, $key);

	return isset($address[$field]) ? $address[$field] : '';

}

// A decimal amount of theirs as minor units.
function mp_n11_minor($row, $key) {

	if (!isset($row[$key])) {

		return 0;

	}

	$value = mp_n11_decimal($row[$key]);

	if (!is_numeric($value)) {

		return 0;

	}

	return (int) round(((float)$value) * 100);

}

// One of their decimal amounts with a point for the decimals and no
// thousands mark. A comma is a decimal separator in their locale and would
// truncate the number to its whole part if it reached (float) unchanged; with
// both marks present the last one is the decimal one ("1.234,56",
// "1,234.56"), and one mark written more than once is a thousands mark
// ("1.234.567"). Without this a thousands mark left a string that is not
// numeric, and the amount was read as 0. Pure.
function mp_n11_decimal($value) {

	$value = trim((string)$value);

	$point = strrpos($value, '.');
	$comma = strrpos($value, ',');

	if (($point !== false) && ($comma !== false)) {

		$thousands = ($point > $comma) ? ',' : '.';

		$value = str_replace($thousands, '', $value);

	} else {

		foreach (array('.', ',') as $mark) {

			if (substr_count($value, $mark) > 1) {

				$value = str_replace($mark, '', $value);

			}

		}

	}

	return str_replace(',', '.', $value);

}

// Their millisecond timestamp as seconds.
function mp_n11_seconds($row, $key) {

	if (!isset($row[$key])) {

		return 0;

	}

	$value = $row[$key];

	if (is_numeric($value)) {

		$value = (float) $value;

		// Milliseconds if it is far too large to be seconds.
		return (int) (($value > 100000000000) ? round($value / 1000) : $value);

	}

	$parsed = strtotime((string)$value);

	return ($parsed === false) ? 0 : (int) $parsed;

}


// What their status means here.
//
// Seven of theirs against four of ours, so this is a narrowing rather than a
// translation. Only three answers matter to the shop: it has gone, it has
// arrived, or it is not going to happen.
function mp_n11_order_stage($remote_status) {

	switch ((string)$remote_status) {

		case 'Shipped':
			return 'shipped';

		case 'Delivered':
			return 'delivered';

		case 'Cancelled':
		case 'UnSupplied':
			return 'cancelled';

	}

	// Created, Picking, Unpacked - still ours to deal with.
	return 'open';

}

// Ask n11 to collect the package.
//
// This is what "ship it" means on this marketplace: the seller does not enter a
// tracking number, they ask one of n11's contracted carriers to come and get
// it, and n11 assigns the number afterwards. HLZ is Horoz, CEVA is Ceva, BL is
// Borusan; the account has to have an agreement with whichever is asked for.
//
// Deliberately not called from the scheduled job. A collection request brings a
// courier to an address, and nothing on a timer should be able to do that.
function mp_n11_request_collection($account, $requests) {

	$details = array();

	foreach ((array)$requests as $request) {

		$details[] = array(
			'id'              => (string)$request['package_id'],
			'orderLineId'     => (int)$request['line_id'],
			'boxQuantity'     => max(1, (int)$request['boxes']),
			'desi'            => max(1, (int)$request['desi']),
			'shipmentCompany' => (string)$request['carrier']
		);

	}

	if (!$details) {

		return mp_error(lang('Nothing to collect.'));

	}

	return mp_n11_call($account, 'PUT', '/rest/delivery/v1/collectionRequest',
		array('collectionRequestDetails' => $details), 4000);

}

// Accept the lines of an order: Created becomes Picking.
//
// The only status change their update service performs today, and it is a
// commitment - it tells n11 the seller is preparing the goods, and their
// dispatch clock is running from it. So the caller decides whether to do it;
// this only carries it out. The line ids are all n11 needs; $package is the
// contract's, for a marketplace that names the package too.
function mp_n11_approve_lines($account, $line_ids, $package = array()) {

	$lines = array();

	foreach ((array)$line_ids as $line_id) {

		$line_id = trim((string)$line_id);

		if ($line_id !== '') {

			$lines[] = array('lineId' => (int)$line_id);

		}

	}

	if (!$lines) {

		return mp_error(lang('That order has no lines to accept.'));

	}

	$result = mp_n11_call($account, 'PUT', '/rest/order/v1/update', array(
		'lines'  => $lines,
		'status' => 'Picking'
	), 8000);

	if (!$result['ok']) {

		return $result;

	}

	$refused = array();

	$content = isset($result['data']['content']) ? (array)$result['data']['content'] : array();

	foreach ($content as $line) {

		if (!is_array($line)) {

			continue;

		}

		if (isset($line['status']) && (string)$line['status'] !== 'SUCCESS') {

			$refused[] = (isset($line['lineId']) ? $line['lineId'] . ': ' : '')
				. (isset($line['reasons']) ? mp_n11_reason_text((array)$line['reasons']) : '');

		}

	}

	if ($refused) {

		return mp_error(implode('; ', $refused));

	}

	return mp_ok(array('accepted' => count($lines)));

}


/* ---------------------------------------------------------------- invoices */

// Their seller invoice service, the one order call that has no REST form: a
// SOAP 1.1 service, SaveLinkSellerInvoice, at the address its WSDL
// (https://api.n11.com/ws/SellerInvoiceService.wsdl, read 2026-10-30) names.
function mp_n11_invoice_service() {

	return mp_n11_base() . '/ws/sellerInvoiceService/';

}

// What is wrong with an invoice link before n11 sees it, or ''. Their rules:
// https, at most 2048 characters, and a file named as a PDF, PNG or JPEG.
function mp_n11_invoice_link_problem($url) {

	$url = is_scalar($url) ? trim((string)$url) : '';

	if ($url === '') {

		return lang('Type the address of the invoice (the e-Archive or e-Invoice PDF) first.');

	}

	if (strlen($url) > 2048 || preg_match('#^https://[^\s/?\#@]+(?:[/?\#]\S*)?$#i', $url) !== 1) {

		return lang('n11 takes only an invoice link that starts with https:// and has no spaces.');

	}

	if (preg_match('#\.(pdf|png|jpe?g)$#i', preg_replace('/\#.*$/', '', $url)) !== 1) {

		return lang('n11 takes only an invoice link that ends in .pdf, .png or .jpeg.');

	}

	return '';

}

// Whether an invoice number has the shape n11 checks: three letters or
// digits, a year from 2020 to 2099, nine digits. Pure.
function mp_n11_invoice_number_fits($number) {

	return is_string($number) && (preg_match('/^[A-Za-z0-9]{3}20[2-9][0-9][0-9]{9}$/D', $number) === 1);

}

// The SOAP envelope of SaveLinkSellerInvoice. The number and its day go only
// when the number has their shape: they are optional for a domestic order,
// and a number they refuse would refuse the link with it. The day is
// milliseconds at the start of the invoice day in GMT+3, as they ask.
function mp_n11_invoice_link_envelope($account, $order_number, $url, $invoice_number = '', $invoice_date = '') {

	$x = function ($value) {

		return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

	};

	$extra = '';

	if (mp_n11_invoice_number_fits((string)$invoice_number)
		&& preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$invoice_date) && ((string)$invoice_date !== '0000-00-00')) {

		$day = new DateTime($invoice_date . ' 00:00:00', new DateTimeZone('Europe/Istanbul'));

		$extra = '<invoiceNumber>' . $x($invoice_number) . '</invoiceNumber>'
			. '<invoiceDateTime>' . ($day->getTimestamp() * 1000) . '</invoiceDateTime>';

	}

	return '<?xml version="1.0" encoding="UTF-8"?>'
		. '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:sch="http://www.n11.com/ws/schemas">'
		. '<soapenv:Header/><soapenv:Body><sch:SaveLinkSellerInvoiceRequest>'
		. '<auth><appKey>' . $x($account['credentials']['app_key'] ?? '') . '</appKey>'
		. '<appSecret>' . $x($account['credentials']['app_secret'] ?? '') . '</appSecret></auth>'
		. '<url>' . $x(trim((string)$url)) . '</url>'
		. '<orderNumber>' . $x($order_number) . '</orderNumber>'
		. $extra
		. '</sch:SaveLinkSellerInvoiceRequest></soapenv:Body></soapenv:Envelope>';

}

// Their answer: array('ok' => bool, 'error' => string). result.status is
// "success" or "failure", with errorMessage beside it; a SOAP fault carries
// faultstring. Pure.
function mp_n11_invoice_link_answer($body) {

	$read = function ($name) use ($body) {

		return (preg_match('#<(?:[A-Za-z0-9_]+:)?' . $name . '>([^<]*)</#', (string)$body, $match) === 1)
			? trim(html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8')) : '';

	};

	if (strtolower($read('status')) === 'success') {

		return array('ok' => true, 'error' => '');

	}

	$message = $read('errorMessage');

	if ($message === '') {

		$message = $read('faultstring');

	}

	return array('ok' => false, 'error' => mb_substr($message, 0, 500));

}

// Save the link of an order's invoice on n11, which then shows it to the
// buyer. Keyed by their order number, not the package: one active link per
// order, and a second call replaces the first. $package may carry
// invoice_number and invoice_date (mp_invoice_push_package()).
function mp_n11_send_invoice_link($account, $package, $url, $transport = null) {

	$order_number = isset($package['remote_order_id']) ? trim((string)$package['remote_order_id']) : '';

	if ($order_number === '') {

		return mp_error(lang('That order has no order number to send an invoice for.'));

	}

	$problem = mp_n11_invoice_link_problem($url);

	if ($problem !== '') {

		return mp_error($problem);

	}

	$outcome = call_user_func(($transport === null) ? 'api_http_request' : $transport, 'POST', mp_n11_invoice_service(), array(
		'body'     => mp_n11_invoice_link_envelope($account, $order_number, $url,
			isset($package['invoice_number']) ? (string)$package['invoice_number'] : '',
			isset($package['invoice_date']) ? (string)$package['invoice_date'] : ''),
		'headers'  => array('Content-Type: text/xml; charset=utf-8', 'Accept: text/xml', 'SOAPAction: ""'),
		'timeout'  => 30,
		'max_body' => 65536,
		'agent'    => 'marketplace'
	));

	if ($outcome['error'] !== '') {

		return mp_error($outcome['error'], true);

	}

	$answer = mp_n11_invoice_link_answer($outcome['body']);

	if ($answer['ok']) {

		return mp_ok(array('sent' => true));

	}

	return mp_error(($answer['error'] !== '') ? $answer['error']
		: lang(array('string' => 'n11 answered {var:1}.', 'vars' => array($outcome['status']))),
		api_http_should_retry($outcome));

}


/* -------------------------------------------------------------- listings */

// Their whole category tree, flattened.
//
// Answers rows of array(remote_id, parent_id, name, path, is_leaf). The tree
// arrives nested and is walked here rather than in the caller, because the one
// thing a caller has to know - is this a leaf - is expressed by n11 as
// subCategories coming back null, and that is a detail of their JSON rather
// than a fact about categories.
//
// Only a leaf can carry a product. A listing filed against a branch is refused.
function mp_n11_category_tree($account, $transport = null) {

	$result = mp_n11_call($account, 'GET', '/cdn/categories', null, mp_n11_category_tree_bytes(), $transport);

	if (!$result['ok']) {

		return $result;

	}

	$rows = array();

	$roots = isset($result['data']['categories']) ? (array)$result['data']['categories'] : array();

	mp_n11_category_walk($roots, '', '', $rows);

	if (!$rows) {

		return mp_error(lang('n11 returned no categories.'));

	}

	return mp_ok(array('categories' => $rows));

}

function mp_n11_category_walk($nodes, $parent_id, $parent_path, &$rows) {

	foreach ((array)$nodes as $node) {

		if (!is_array($node) || !isset($node['id'])) {

			continue;

		}

		$id = (string) $node['id'];

		$name = isset($node['name']) ? (string)$node['name'] : '';

		$path = ($parent_path === '') ? $name : ($parent_path . ' > ' . $name);

		$children = (isset($node['subCategories']) && is_array($node['subCategories']))
			? $node['subCategories'] : array();

		$rows[] = array(
			'remote_id' => $id,
			'parent_id' => $parent_id,
			'name'      => $name,
			'path'      => $path,
			'is_leaf'   => $children ? 0 : 1
		);

		if ($children) {

			mp_n11_category_walk($children, $id, $path, $rows);

		}

	}

}

// What one category demands.
//
// Answers rows of array(attribute_id, name, mandatory, is_variant,
// custom_allowed, sort_order, values). isVariant is the one that decides how a
// set of products is listed: an attribute marked that way is what makes two
// rows two options of one article rather than two articles.
function mp_n11_category_attributes($account, $category_id) {

	$category_id = (int) $category_id;

	if (!$category_id) {

		return mp_error(lang('No category to ask about.'));

	}

	$result = mp_n11_call($account, 'GET', '/cdn/category/' . $category_id . '/attribute', null, 2097152);

	if (!$result['ok']) {

		return $result;

	}

	$rows = array();

	$attributes = isset($result['data']['categoryAttributes'])
		? (array)$result['data']['categoryAttributes'] : array();

	foreach ($attributes as $attribute) {

		if (!is_array($attribute) || !isset($attribute['attributeId'])) {

			continue;

		}

		$values = array();

		foreach ((array)(isset($attribute['attributeValues']) ? $attribute['attributeValues'] : array()) as $value) {

			if (is_array($value) && isset($value['id'])) {

				$values[] = array(
					'id'    => (string)$value['id'],
					'value' => isset($value['value']) ? (string)$value['value'] : ''
				);

			}

		}

		$rows[] = array(
			'attribute_id'   => (string)$attribute['attributeId'],
			'name'           => isset($attribute['attributeName']) ? (string)$attribute['attributeName'] : '',
			'mandatory'      => !empty($attribute['isMandatory']) ? 1 : 0,
			'is_variant'     => !empty($attribute['isVariant']) ? 1 : 0,
			'custom_allowed' => !empty($attribute['isCustomValue']) ? 1 : 0,
			'sort_order'     => isset($attribute['attributeOrder']) ? (int)$attribute['attributeOrder'] : 0,
			'values'         => $values
		);

	}

	return mp_ok(array('attributes' => $rows));

}

// Open listings for a set of products.
//
// $items is what the caller assembled: one entry per product, each carrying the
// article it belongs to and the values that article's category demands.
// Answers a task handle, the same asynchronous shape as a stock push - and for
// the same reason, it is not finished until read_task() says so.
//
// productMainId is what groups the variants. Every product of one article sends
// the same value, and n11 then shows them as one listing with options rather
// than as a page each. Sending a different one per product is the difference
// between a shirt with four sizes and four shirts.
function mp_n11_create_listings($account, $items) {

	$items = (array) $items;

	if (!$items) {

		return mp_error(lang('Nothing to list.'));

	}

	if (count($items) > 1000) {

		$items = array_slice($items, 0, 1000);

	}

	$template = trim((string)$account['shipment_template']);

	if ($template === '') {

		return mp_error(lang('This account has no cargo template. n11 refuses a listing without one; copy the name from your n11 store settings.'));

	}

	$skus = array();

	foreach ($items as $item) {

		$images = array();

		$order = 1;

		foreach ((array)$item['images'] as $url) {

			$images[] = array('url' => (string)$url, 'order' => $order);

			$order++;

		}

		if (!$images) {

			return mp_error(lang(array(
				'string' => '{var:1} has no picture. n11 will not list a product without one.',
				'vars'   => array((string)$item['code'])
			)));

		}

		$attributes = array();

		foreach ((array)$item['attributes'] as $attribute) {

			$entry = array('id' => (int)$attribute['id']);

			// A value from their list, or free text where the category allows
			// it. Sending both, or neither, is refused per SKU on the task.
			if (isset($attribute['value_id']) && (string)$attribute['value_id'] !== '') {

				$entry['valueId'] = (int) $attribute['value_id'];

			} else {

				$entry['customValue'] = (string) $attribute['custom_value'];

			}

			$attributes[] = $entry;

		}

		$price = number_format((float)$item['price_major'], 2, '.', '');

		$skus[] = array(
			'integrator'       => mp_n11_integrator(),
			'title'            => mb_substr((string)$item['title'], 0, 250),
			'description'      => (string)$item['description'],
			'categoryId'       => (int)$item['category_id'],
			'currencyType'     => mp_n11_currency(),
			'productMainId'    => (string)$item['group_code'],
			'preparingDay'     => max(1, (int)$account['preparing_day']),
			'shipmentTemplate' => $template,
			'stockCode'        => (string)$item['code'],
			'quantity'         => max(0, (int)$item['quantity']),
			'salePrice'        => $price,
			'listPrice'        => $price,
			'vatRate'          => mp_n11_vat_rate($item),
			'images'           => $images,
			'attributes'       => $attributes
		);

	}

	$result = mp_n11_call($account, 'POST', '/ms/product/tasks/product-create', array(
		'payload' => array(
			'integrator' => mp_n11_integrator(),
			'skus'       => $skus
		)
	), 8000);

	if (!$result['ok']) {

		return $result;

	}

	return mp_n11_task_handle($result['data'], count($skus));

}

// n11 accepts four rates and nothing else.
//
// A product with no rate of its own follows the shop's tax zone, and that
// number can be anything; a product with 8.5 per cent has to be sent as
// something from their list or the SKU is refused. The nearest of the four is
// the honest answer, and it is rounded down rather than up - overstating the
// rate on a marketplace listing overcharges the buyer.
//
// The rate is the one inside the price that is sent (vat_rate,
// mp_applied_vat_rate()): 0 for a product the shop does not tax or a country
// in no tax zone, because n11 works the VAT back out of the sale price and a
// rate the price does not carry would come out of the seller's net. Without
// one (tax off: the stored price is final, VAT inside) the product's own
// rate, else the shop's (pg_shop_own_rate()).
function mp_n11_vat_rate($item) {

	if (isset($item['vat_rate']) && $item['vat_rate'] !== null) {

		$rate = (float) $item['vat_rate'];

	} else {

		$rate = isset($item['tax_rate']) && $item['tax_rate'] !== null
			? (float) $item['tax_rate']
			: (function_exists('pg_shop_own_rate') ? (float) pg_shop_own_rate((string) ($item['tax_class'] ?? 'standard')) : 20.0);

	}

	$allowed = array(0, 1, 10, 20);

	$best = 0;

	foreach ($allowed as $candidate) {

		if ($rate >= $candidate) {

			$best = $candidate;

		}

	}

	return $best;

}

// n11 sells in Turkish lira and accepts USD and EUR for the price fields.
//
// The shop's own currency decides, and anything else is sent as TL: a marketplace
// that only trades in three currencies cannot be told about a fourth, and being
// refused per SKU on a task hours later is a worse answer than being priced in
// the currency the marketplace actually settles in.
function mp_n11_currency() {

	$code = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'TRY';

	if ($code === 'USD' || $code === 'EUR') {

		return $code;

	}

	return 'TL';

}

/* ------------------------------------------------------- their catalogue */

// One page of the products the store sells on n11, for matching them to the
// shop's (includes/api/outbound/remote_products.php).
//
// GET /ms/product-query with no filter lists the seller's products a page at
// a time, pages counted from 0, at most 250 a page. A hundred are asked for:
// every product comes with its whole description, and 250 long descriptions
// run to megabytes. sender=ALL: the default (SELLER) leaves out what n11
// ships from its own warehouse, and those are the store's products too. Each
// one comes with its sender; a warehouse product is marked N11_Warehouse in
// its status, which the stock push reads (mp_n11_warehouse_codes()).
//
// A product without a stock code is left out: the stock code is what a match
// is written with and what stock is sent to.
//
// Answers data: products (remote_code, remote_id, group_code, barcode, title,
// image_url, price in minor units as sold there, quantity, status), page,
// pages, total, last.
function mp_n11_remote_products($account, $page, $transport = null) {

	$page = max(0, (int) $page);

	$result = mp_n11_call($account, 'GET',
		'/ms/product-query?page=' . $page . '&size=' . mp_n11_remote_page_size() . '&sender=ALL',
		null, 8388608, $transport);

	if (!$result['ok']) {

		return $result;

	}

	$data = $result['data'];

	$content = (isset($data['content']) && is_array($data['content'])) ? $data['content'] : array();

	$products = array();

	foreach ($content as $entry) {

		if (!is_array($entry)) {

			continue;

		}

		$code = isset($entry['stockCode']) ? trim((string) $entry['stockCode']) : '';

		if ($code === '') {

			continue;

		}

		$image = '';

		foreach ((isset($entry['imageUrls']) && is_array($entry['imageUrls'])) ? $entry['imageUrls'] : array() as $url) {

			// Shown on a panel served over https, so only an https address of
			// theirs is kept.
			if (is_string($url) && preg_match('#^https://[^\s"<>]+$#i', $url)) {

				$image = $url;

				break;

			}

		}

		$status = array();

		foreach (array('status', 'saleStatus') as $field) {

			if (isset($entry[$field]) && is_scalar($entry[$field]) && (string) $entry[$field] !== '') {

				$status[] = (string) $entry[$field];

			}

		}

		if (isset($entry['sender']) && ((string) $entry['sender'] === 'N11')) {

			$status[] = 'N11_Warehouse';

		}

		$products[] = array(
			'remote_code' => $code,
			'remote_id'   => isset($entry['n11ProductId']) && is_scalar($entry['n11ProductId']) ? (string) $entry['n11ProductId'] : '',
			'group_code'  => isset($entry['productMainId']) && is_scalar($entry['productMainId']) ? trim((string) $entry['productMainId']) : '',
			'barcode'     => isset($entry['barcode']) && is_scalar($entry['barcode']) ? trim((string) $entry['barcode']) : '',
			'title'       => isset($entry['title']) && is_scalar($entry['title']) ? trim((string) $entry['title']) : '',
			'image_url'   => $image,
			'price'       => mp_n11_minor($entry, 'salePrice'),
			'quantity'    => isset($entry['quantity']) ? (int) $entry['quantity'] : 0,
			'status'      => implode('/', $status)
		);

	}

	$pages = isset($data['totalPages']) ? (int) $data['totalPages'] : 0;

	// Their own flag, an empty page, or the page count, whichever says so
	// first: the documentation names the empty page as the end.
	$last = !empty($data['last']) || !$content || (($pages > 0) && ($page + 1 >= $pages));

	return mp_ok(array(
		'products' => $products,
		'page'     => $page,
		'pages'    => $pages,
		'total'    => isset($data['totalElements']) ? (int) $data['totalElements'] : count($products),
		'last'     => $last
	));

}

function mp_n11_remote_page_size() {

	return 100;

}
