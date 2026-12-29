<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Working the marketplace queue.
//
// Two jobs in one pass, and they are separate because the marketplaces are
// asynchronous:
//
//   push   waiting rows are gathered per account, sent as one batch, and
//          marked 'sent' with the task id the marketplace answered with.
//
//   poll   'sent' rows are looked up by that task id. The answer is per SKU, so
//          one batch can come back with nine hundred rows done and a hundred
//          refused, and each row is closed on its own verdict.
//
// A row is never closed on the strength of the push alone. "Accepted" is not
// "applied", and a queue that treated them as the same would tell the operator
// their catalogue is in step while the marketplace is refusing half of it.
//
// Nothing here runs inside a web request. The screens write rows; this reads
// them, from cron.

if (!defined('PG_INIT_LOADED')) {

	exit;

}

require_once(dirname(__FILE__) . '/connectors/base.php');
require_once(dirname(__FILE__) . '/orders.php');
require_once(dirname(__FILE__) . '/listings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_repricer.php');

// One pass. Answers what it did, for the cron's output and the panel.
function mp_sync_run($seconds = 25) {

	$summary = array('pushed' => 0, 'batches' => 0, 'done' => 0, 'failed' => 0, 'waiting' => 0,
		'orders' => 0, 'order_errors' => 0, 'listed' => 0, 'listings_checked' => 0, 'buybox_read' => 0, 'repriced' => 0);

	if (!defined('DB_CONNECTED')) {

		return $summary;

	}

	$deadline = microtime(true) + $seconds;

	mp_sync_revive();

	mp_import_settle_left();

	// Two rounds: the accounts whose marketplace answered the last time, then
	// the ones it did not. One call that is not answered can use up the whole
	// run, and asked first on every run it would keep the others on old stock
	// and their orders out for as long as it lasts.
	$silent = mp_sync_silent_accounts();

	foreach (array(false, true) as $of_silent) {

		if ($of_silent && !$silent) {

			break;

		}

		$only = mp_sync_accounts_sql($silent, $of_silent);

		// Poll first. A batch that finished while the last run was asleep frees
		// its rows before this run decides what else to send, which keeps a slow
		// marketplace from being handed a second batch of the same products.
		mp_sync_poll($deadline, $summary, $only);

		mp_sync_push($deadline, $summary, $only);

		// Orders last. Importing one takes stock off, which queues a push - and
		// a push queued now goes out on the next pass rather than being sent
		// inside the same run, which keeps a busy morning of orders from turning
		// into one request per order.
		mp_sync_orders($deadline, $summary, $silent, $of_silent);

	}

	// Where the listings stand comes after both, as the least urgent: a slow
	// product read then cannot use up the time the stock and the orders need.
	// A mapping set back to active here, its listing approved, has its stock
	// and price queued again, and they go out on the next pass.
	mp_sync_listing_states($deadline, $summary);

	// The buybox read last: it changes no price and nothing waits on it, and
	// a listing missed now is read on the next pass.
	mp_sync_buybox($deadline, $summary);

	mp_sync_sweep();

	db("UPDATE config SET marketplace_sync_last_run = UNIX_TIMESTAMP()");

	$summary['waiting'] = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue WHERE status = 'waiting'");

	return $summary;

}

// Stock and price rows that used up their tries get one more as soon as the
// marketplace has answered anything since, and else every hour.
//
// The marketplace still offers the figure it had before the outage, and
// nothing else would send the product again until it changes. Only a row no
// later one of its product has replaced, on an account and a listing that
// still send (a match in error sends falling stock alone, and its row is
// closed when it has none); a refusal closes a row before its tries are used
// up, so it stays closed.
function mp_sync_revive() {

	$ids = array_map('intval', (array) db_values("SELECT MAX(marketplace_sync_queue.id) AS last_id
		FROM marketplace_sync_queue
		INNER JOIN marketplace_accounts ON marketplace_accounts.id = marketplace_sync_queue.account_id
		INNER JOIN marketplace_product_map
			ON  (marketplace_product_map.account_id = marketplace_sync_queue.account_id)
			AND (marketplace_product_map.product_id = marketplace_sync_queue.product_id)
		WHERE (marketplace_sync_queue.operation = 'stock_price')
		  AND (marketplace_accounts.status = 'active')
		  AND (marketplace_product_map.status IN ('active', 'error'))
		GROUP BY marketplace_sync_queue.account_id, marketplace_sync_queue.product_id
		HAVING last_id = MAX(CASE WHEN (marketplace_sync_queue.status = 'failed')
			AND (marketplace_sync_queue.attempts >= '" . (int)mp_max_attempts() . "')
			AND (marketplace_sync_queue.run_after <= UNIX_TIMESTAMP())
			AND ((marketplace_accounts.last_success > marketplace_sync_queue.updated_timestamp)
				OR (marketplace_sync_queue.updated_timestamp <= UNIX_TIMESTAMP() - 3600)) THEN marketplace_sync_queue.id ELSE 0 END)
		LIMIT 500"));

	if (!$ids) {

		return;

	}

	db("UPDATE marketplace_sync_queue
		SET status = 'waiting', attempts = '" . (mp_max_attempts() - 1) . "', run_after = 0,
			remote_task_id = '', updated_timestamp = UNIX_TIMESTAMP()
		WHERE id IN (" . implode(',', $ids) . ")
		  AND (status = 'failed')
		  AND (attempts >= '" . (int)mp_max_attempts() . "')");

}

// The accounts whose marketplace did not answer the last time it was asked:
// the last call that writes the account's outcome failed, or a queue row
// waits to be tried again.
function mp_sync_silent_accounts() {

	return array_map('intval', (array) db_values("SELECT id FROM marketplace_accounts
		WHERE ((last_error <> '') AND (last_failure > last_success))
		   OR id IN (SELECT account_id FROM marketplace_sync_queue
			WHERE (status IN ('waiting', 'sent')) AND (attempts > 0) AND (last_error <> ''))"));

}

// The WHERE fragment that keeps a queue query to the silent accounts, or to
// all the others. Pure.
function mp_sync_accounts_sql($silent, $of_silent) {

	if (!$silent) {

		return $of_silent ? ' AND (1 = 0)' : '';

	}

	return ' AND (account_id ' . ($of_silent ? 'IN' : 'NOT IN') . ' (' . implode(',', array_map('intval', $silent)) . '))';

}

/* --------------------------------------------------------------- sending */

// $only is mp_sync_accounts_sql(): the accounts of this round.
function mp_sync_push($deadline, &$summary, $only = '') {

	// While the shop moves to another base currency the queue waits: a price
	// may still be the old base's figure. Also until the accounting records
	// are through, as the price floor reads the product costs.
	if (pg_base_move_waits('erp')) {

		return;

	}

	// While the shop is switched off nothing is offered: no listing, stock or
	// price goes out. The rows wait and go out once it is on again.
	if (pg_shop_off()) {

		return;

	}

	mp_sync_close_spent($summary, $only);

	while (microtime(true) < $deadline) {

		// Which account has the most urgent work. Priority first, then age, so
		// a "send now" from the product screen overtakes an hour of ordinary
		// stock changes without starving them.
		$next = db_item("SELECT account_id
			FROM marketplace_sync_queue
			WHERE (status = 'waiting') AND (run_after <= UNIX_TIMESTAMP())" . $only . "
			ORDER BY priority ASC, id ASC
			LIMIT 1");

		if (!$next) {

			return;

		}

		$account = mp_account((int)$next['account_id']);

		if (!$account || $account['status'] !== 'active') {

			// The account is gone or switched off. Its rows are closed rather
			// than left to be selected again for ever on every pass.
			mp_sync_close_account_rows((int)$next['account_id'],
				lang('The marketplace account is not active.'), $summary);

			continue;

		}

		// Listings first for this account. A product that is not on the
		// marketplace yet cannot have its stock updated there, so sending the
		// stock before the listing exists is a call that can only be refused.
		mp_sync_send_listings($account, $summary);

		// Then changes to listings already approved, which carry no stock or
		// price and do not wait on anything.
		mp_sync_send_listing_updates($account, $summary);

		// Nothing (more) to send for this account; its rows that cannot go are
		// closed. The others may still have theirs, so the look goes on without
		// it. Sold out products whose match is in error go first: they are few,
		// and still on sale over there.
		if (!mp_sync_send_batch($account, $summary, true) && !mp_sync_send_batch($account, $summary)) {

			$only .= ' AND (account_id <> ' . (int)$account['id'] . ')';

		}

	}

}

// One batch for one account: its active matches, or with $falling the ones in
// error whose product sold out (mp_falling_stock_sql()). Those go without a
// price, and whatever the marketplace answers, their match is left as it is.
// Answers false when there was nothing to send.
function mp_sync_send_batch($account, &$summary, $falling = false) {

	$account_id = (int) $account['id'];

	if ($falling) {

		$account['push_price'] = 0;

	}

	$join = "FROM marketplace_sync_queue
		INNER JOIN marketplace_product_map
			ON  (marketplace_product_map.account_id = marketplace_sync_queue.account_id)
			AND (marketplace_product_map.product_id = marketplace_sync_queue.product_id)
		WHERE (marketplace_sync_queue.account_id = '" . e($account_id) . "')
		  AND (marketplace_sync_queue.status = 'waiting')
		  AND (marketplace_sync_queue.operation = 'stock_price')
		  AND " . ($falling ? mp_falling_stock_sql($account) : "(marketplace_product_map.status = 'active')");

	// The provider's ceiling is a thousand; this stays under it and under the
	// weight of a single request the marketplace has to parse.
	$due = array_map('intval', (array) db_values("SELECT marketplace_sync_queue.id " . $join . "
		  AND (marketplace_sync_queue.run_after <= UNIX_TIMESTAMP())
		ORDER BY marketplace_sync_queue.priority ASC, marketplace_sync_queue.id ASC
		LIMIT 500"));

	if (!$due && $falling) {

		return false;

	}

	if (!$due) {

		// Either nothing is due, or what is due has no mapping any more. The
		// second case has to be closed or the account is picked again on every
		// pass and the loop never ends.
		mp_sync_close_unmapped($account_id, $summary);

		return false;

	}

	// Leased before the products are read and before the network call. The
	// update is the claim: a second cron overlapping this one finds run_after
	// moved and leases none of these rows, so they are not sent twice. The
	// rows stay 'waiting' (if this process dies the lease simply expires) and
	// carry this pass's token, which tells mp_enqueue() that a change from now
	// on is not in this batch and needs a row of its own.
	$token = mp_sync_lease($due);

	$rows = (array) db_items("SELECT marketplace_sync_queue.id, marketplace_sync_queue.product_id,
			marketplace_sync_queue.attempts,
			marketplace_product_map.remote_code, marketplace_product_map.remote_id
		" . $join . "
		  AND (marketplace_sync_queue.remote_task_id = '" . e($token) . "')
		ORDER BY marketplace_sync_queue.priority ASC, marketplace_sync_queue.id ASC");

	if (!$rows) {

		// Another pass leased them first.
		return true;

	}

	$ids = array();

	$payload = array();

	$first = mp_sync_first_per_product($rows);

	foreach ($rows as $row) {

		$ids[] = (int) $row['id'];

		// A second row of the same product (one left by a pass that died, one
		// written for a later change) closes with the first; the product is
		// read once, now, and sent once.
		if (empty($first[(int)$row['id']])) {

			continue;

		}

		$product = mp_product_row($account, $row);

		if ($product === null) {

			// The product was deleted between the change and this pass.
			mp_sync_lease_back(array((int)$row['id']));
			mp_sync_finish_row((int)$row['id'], 'failed', lang('The product no longer exists.'));

			$summary['failed']++;

			continue;

		}

		// In stock again since it was queued, or never sold out: a match in
		// error is not told, and the row has nothing left to do.
		if ($falling && !mp_stock_has_fallen($product)) {

			mp_sync_finish_row((int)$row['id'], 'done', '');

			$summary['done']++;

			// Closed here, whatever becomes of the batch.
			array_pop($ids);

			continue;

		}

		$payload[] = $product;

	}

	if (!$payload) {

		// Nothing goes out: a second row of a closed product waits on.
		mp_sync_lease_back($ids);

		return true;

	}

	$result = mp_call($account['provider'], 'push_stock_price', array($account, $payload));

	$summary['batches']++;

	if (!$result['ok']) {

		mp_sync_batch_failed($ids, $result, $summary);

		mp_log($account_id, 'stock_price', false, $result['error'], count($payload));

		return true;

	}

	$task_id = isset($result['data']['task_id']) ? (string)$result['data']['task_id'] : '';

	// Products the connector left out of the request because the marketplace
	// would refuse them (a barcode against its rules, no price). Each fails
	// now on its own reason, which also goes on its mapping row, where the
	// operator looks. The mapping stays active: the next change to the product
	// queues it again, and is sent once the cause is fixed.
	$refused = (isset($result['data']['refused']) && is_array($result['data']['refused']))
		? $result['data']['refused'] : array();

	foreach ($rows as $row) {

		$product_id = (int) $row['product_id'];

		if (!isset($refused[$product_id])) {

			continue;

		}

		mp_sync_lease_back(array((int)$row['id']));
		mp_sync_finish_row((int)$row['id'], 'failed', (string)$refused[$product_id]);

		if (!$falling) {

			db("UPDATE marketplace_product_map
				SET last_error = '" . e(mb_substr((string)$refused[$product_id], 0, 500)) . "'
				WHERE (account_id = '" . e($account_id) . "') AND (product_id = '" . e($product_id) . "')");

		}

		$summary['failed']++;

	}

	$deferred = (isset($result['data']['deferred']) && is_array($result['data']['deferred']))
		? array_map('intval', $result['data']['deferred']) : array();

	// data['failed'] names the products whose own call got no answer or an
	// error of the marketplace, product id => error, while others were sent:
	// each counts its attempt and waits longer, as a failed batch does.
	$failed = (isset($result['data']['failed']) && is_array($result['data']['failed']))
		? $result['data']['failed'] : array();

	mp_sync_record_channel_prices($account, $payload, $refused, array_merge($deferred, array_keys($failed)));

	// A connector that sends product by product (Merchant Center) answers at
	// once instead of with a task: data['deferred'] names the products it did
	// not get to (a rate limit, its time budget), which wait again without an
	// attempt counted; data['pushed'] the ones that went through, whose
	// mapping records the push.

	$answered = (!$failed || $refused || !empty($result['data']['pushed']));

	$last_failure = $failed ? (string) end($failed) : '';

	if ($failed) {

		foreach ($rows as $row) {

			if (isset($failed[(int)$row['product_id']])) {

				mp_sync_batch_failed(array((int)$row['id']), mp_error((string)$failed[(int)$row['product_id']], true), $summary);

				$ids = array_values(array_diff($ids, array((int)$row['id'])));

			}

		}

		mp_log($account_id, 'stock_price', false, $last_failure, count($failed));

		if (!$ids) {

			mp_account_outcome($account_id, $answered, $last_failure);

			return true;

		}

	}

	if ($deferred) {

		$delay = isset($result['data']['retry_after']) && is_numeric($result['data']['retry_after'])
			? max(0, min(3600, (int)$result['data']['retry_after'])) : 0;

		db("UPDATE marketplace_sync_queue
			SET run_after = UNIX_TIMESTAMP() + " . (int)$delay . ", remote_task_id = '',
				attempts = " . mp_sync_attempt_back_sql() . ",
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE id IN (" . implode(',', $ids) . ") AND status = 'waiting'
			  AND product_id IN (" . implode(',', $deferred) . ")");

		$ids = array_values(array_map('intval', (array) db_values("SELECT id FROM marketplace_sync_queue
			WHERE id IN (" . implode(',', $ids) . ") AND NOT (status = 'waiting'
			  AND product_id IN (" . implode(',', $deferred) . "))")));

		if (!$ids) {

			mp_account_outcome($account_id, $answered, $last_failure);

			return true;

		}

	}

	$pushed = (isset($result['data']['pushed']) && is_array($result['data']['pushed']))
		? array_map('intval', $result['data']['pushed']) : array();

	if ($task_id === '' && $pushed) {

		if (!$falling) {

			db("UPDATE marketplace_product_map
				SET last_pushed = UNIX_TIMESTAMP(), last_error = ''
				WHERE (account_id = '" . e($account_id) . "') AND (product_id IN (" . implode(',', $pushed) . "))");

		}

		$summary['pushed'] += count($pushed);

	}

	// Nothing was sent: whatever is left had nothing to say (a product that
	// does not track stock, on an account that does not send prices). There
	// is no task to ask about, so those rows are done here.
	if ($task_id === '') {

		$done = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue
			WHERE id IN (" . implode(',', $ids) . ") AND status = 'waiting'");

		db("UPDATE marketplace_sync_queue
			SET status = 'done', last_error = '', remote_task_id = '', updated_timestamp = UNIX_TIMESTAMP()
			WHERE id IN (" . implode(',', $ids) . ") AND status = 'waiting'");

		$summary['done'] += $done;

		mp_account_outcome($account_id, $answered, $last_failure);

		return true;

	}

	$summary['pushed'] += isset($result['data']['sent']) ? (int)$result['data']['sent'] : count($payload);

	db("UPDATE marketplace_sync_queue
		SET status = 'sent',
			attempts = 0,
			remote_task_id = '" . e($task_id) . "',
			last_error = '',
			run_after = UNIX_TIMESTAMP() + 30,
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id IN (" . implode(',', $ids) . ") AND status = 'waiting'");

	mp_account_outcome($account_id, true);

	return true;

}

// The channel prices a batch handed to the marketplace go into the price
// history on the account's channel (marketplace:<account id>), source 'rule',
// 'panel' for a price typed on the listing or 'repricer' for the robot's, so what the account sold at
// is kept beside the shop's own price. Only for an account that sends prices
// and has price rules or typed prices: otherwise the channel price is the
// shop's, already kept on the web channel. A product the connector refused
// or did not get to is left out; it is recorded when it goes.
function mp_sync_record_channel_prices($account, $payload, $refused, $deferred) {

	$account_id = (int) $account['id'];

	if (empty($account['push_price'])
		|| (!mp_pricing_account_rules($account_id) && !mp_pricing_account_own_prices($account_id))) {

		return 0;

	}

	$prices = array('rule' => array(), 'panel' => array(), 'repricer' => array());

	foreach ((array)$payload as $product) {

		$product_id = (int) $product['product_id'];

		if (isset($refused[$product_id]) || in_array($product_id, $deferred, true)) {

			continue;

		}

		$source = !empty($product['price_own']) ? 'panel' : (!empty($product['price_robot']) ? 'repricer' : 'rule');

		$prices[$source][$product_id] = (int) $product['price'];

	}

	return mp_pricing_history_record($account_id, $prices['rule'])
		+ mp_pricing_history_record($account_id, $prices['panel'], 'panel')
		+ mp_pricing_history_record($account_id, $prices['repricer'], 'repricer');

}

// A lease token for one pass's rows, kept in remote_task_id while they are
// 'waiting'. The prefix keeps it apart from a marketplace's task id, which
// the column holds once the rows are 'sent'.
function mp_sync_lease_token() {

	return 'lease:' . bin2hex(random_bytes(8));

}

// Leases due rows for this pass before anything is sent, and counts the
// attempt with it: a process that ends during the call leaves the rows
// counted, so the batch is sent mp_max_attempts() times and no more
// (mp_sync_close_spent()). A row another pass leased since it was read is
// left to it. Answers the pass's token, by which it knows its rows.
function mp_sync_lease($ids) {

	$token = mp_sync_lease_token();

	db("UPDATE marketplace_sync_queue
		SET run_after = UNIX_TIMESTAMP() + 300, remote_task_id = '" . e($token) . "',
			attempts = attempts + 1, updated_timestamp = UNIX_TIMESTAMP()
		WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")
		  AND (status = 'waiting') AND (run_after <= UNIX_TIMESTAMP())");

	return $token;

}

// mp_sync_lease() for rows that go together or not at all: false when
// another pass holds some of them, and those this one took are given back.
function mp_sync_lease_all($ids) {

	$token = mp_sync_lease($ids);

	$leased = array_map('intval', (array) db_values("SELECT id FROM marketplace_sync_queue
		WHERE (status = 'waiting') AND (remote_task_id = '" . e($token) . "')"));

	if (count($leased) === count(array_unique(array_map('intval', $ids)))) {

		return true;

	}

	mp_sync_lease_back($leased);

	return false;

}

// Gives back the attempt a lease counted, for rows nothing was sent of or
// that were refused: only rows that ran out of attempts are tried again by
// mp_sync_revive(), and a refusal on the last one must not look like that.
function mp_sync_lease_back($ids) {

	if (!$ids) {

		return;

	}

	db("UPDATE marketplace_sync_queue SET attempts = " . mp_sync_attempt_back_sql() . "
		WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") AND (status = 'waiting')");

}

function mp_sync_attempt_back_sql() {

	return '(CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END)';

}

// Closes, without sending them, the rows whose leases alone have used up the
// attempts: the process ended during their last call. They are shown with the
// other failed ones, where they can be tried again.
function mp_sync_close_spent(&$summary, $only = '') {

	$spent = "(status = 'waiting') AND (run_after <= UNIX_TIMESTAMP()) AND (attempts >= '" . (int)mp_max_attempts() . "')" . $only;

	$groups = (array) db_items("SELECT account_id, operation, COUNT(*) AS spent_rows
		FROM marketplace_sync_queue WHERE " . $spent . " GROUP BY account_id, operation");

	if (!$groups) {

		return;

	}

	$error = lang('The job ended before the answer of the marketplace was recorded.');

	db("UPDATE marketplace_sync_queue
		SET status = 'failed', remote_task_id = '',
			last_error = (CASE WHEN last_error = '' THEN '" . e($error) . "' ELSE last_error END),
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE " . $spent);

	foreach ($groups as $group) {

		$summary['failed'] += (int) $group['spent_rows'];

		mp_log((int)$group['account_id'], (string)$group['operation'], false, $error, (int)$group['spent_rows']);

	}

}

function mp_sync_is_lease($value) {

	return strpos((string)$value, 'lease:') === 0;

}

// Which rows of a batch read and send their product: the first row of each
// product. Answers row id => true for those, false for the rest.
function mp_sync_first_per_product($rows) {

	$seen = array();

	$first = array();

	foreach ((array)$rows as $row) {

		$product_id = (int) $row['product_id'];

		$first[(int)$row['id']] = !isset($seen[$product_id]);

		$seen[$product_id] = true;

	}

	return $first;

}

// A batch the marketplace would not take.
//
// Retryable means their side had a moment - a timeout, a 500, a rate limit -
// and the rows go back to waiting with a longer delay. Anything else is a
// refusal that will be refused again, so the rows are closed and the operator
// is told once rather than every few minutes for a day. The lease has counted
// the attempt; a refusal gives it back (mp_sync_lease_back()).
function mp_sync_batch_failed($ids, $result, &$summary) {

	if (!$ids) {

		return;

	}

	$list = implode(',', array_map('intval', $ids));

	$error = e(mb_substr((string)$result['error'], 0, 500));

	if (!empty($result['retry'])) {

		// A connector that knows how long the marketplace will keep refusing
		// (a repeat window) says so; waiting less only spends attempts.
		$delay = (int)mp_backoff_seconds(1);

		if (isset($result['data']['retry_after']) && is_numeric($result['data']['retry_after'])) {

			$delay = max($delay, min(3600, (int)$result['data']['retry_after']));

		}

		// The lease is let go with the rows: they wait to be read again, so
		// a change from now on can be folded into them (mp_enqueue_absorbs()).
		db("UPDATE marketplace_sync_queue
			SET remote_task_id = '',
				last_error = '" . $error . "',
				run_after = UNIX_TIMESTAMP() + " . $delay . ",
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE id IN (" . $list . ")");

		// Rows that have used up their attempts stop here, whatever the reason;
		// a stock and price row is tried again by mp_sync_revive().
		db("UPDATE marketplace_sync_queue
			SET status = 'failed', updated_timestamp = UNIX_TIMESTAMP()
			WHERE id IN (" . $list . ") AND attempts >= '" . (int)mp_max_attempts() . "'");

		$summary['failed'] += (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue
			WHERE id IN (" . $list . ") AND status = 'failed'");

		return;

	}

	mp_sync_lease_back($ids);

	db("UPDATE marketplace_sync_queue
		SET status = 'failed', last_error = '" . $error . "', updated_timestamp = UNIX_TIMESTAMP()
		WHERE id IN (" . $list . ")");

	$summary['failed'] += count($ids);

}


/* ------------------------------------------------------------- new listings */

// Open whatever listings are waiting on this account.
//
// One call per article rather than per product: the marketplace groups the
// variants by the article code they all carry, and sending them in separate
// calls would produce separate listings that happen to share a name.
//
// A batch that cannot be assembled is refused here rather than sent. A missing
// category or an unanswered mandatory attribute is something this shop can see,
// and finding out from the marketplace hours later - per SKU, in their words -
// is a worse way to learn it.
function mp_sync_send_listings($account, &$summary) {

	$account_id = (int) $account['id'];

	if (!mp_can($account['provider'], 'create_listings')) {

		return;

	}

	foreach (mp_listing_pending_groups($account_id) as $row) {

		$group_id = (int) $row['group_id'];

		// The bin filter is part of the second join, not of WHERE: a line whose
		// product was binned after it was queued still has to be read, so it
		// can be closed below instead of waiting for ever.
		$lines = (array) db_items("SELECT marketplace_sync_queue.id,
				products.id AS found_id, products.name AS product_name, live.id AS live_id
			FROM marketplace_sync_queue
			INNER JOIN products_groups_xref ON products_groups_xref.product = marketplace_sync_queue.product_id
			LEFT JOIN products ON (products.id = marketplace_sync_queue.product_id)
			LEFT JOIN products AS live ON (live.id = marketplace_sync_queue.product_id)" . pg_catalog_bin_live_sql('live') . "
			WHERE (marketplace_sync_queue.account_id = '" . e($account_id) . "')
			  AND (marketplace_sync_queue.operation = 'create')
			  AND (marketplace_sync_queue.status = 'waiting')
			  AND (marketplace_sync_queue.run_after <= UNIX_TIMESTAMP())
			  AND (products_groups_xref.product_group = '" . e($group_id) . "')");

		$split = mp_listing_split_live($lines);

		// The listing leaves these products out, so their lines are closed
		// here, before the lease, with the reason. Sent with the batch they
		// would close as done with nothing listed. The article's row is left
		// alone: the article is fine, the product is not for sale.
		foreach ($split['binned'] as $queue_id => $product_name) {

			mp_sync_finish_row($queue_id, 'failed', lang(array(
				'string' => '{var:1} is in the Recycle Bin, so it was not listed.',
				'vars'   => array($product_name)
			)));

			$summary['failed']++;

		}

		foreach ($split['missing'] as $queue_id) {

			mp_sync_finish_row($queue_id, 'failed', lang('The product no longer exists.'));

			$summary['failed']++;

		}

		$queue_ids = $split['send'];

		if (!$queue_ids) {

			continue;

		}

		// Leased before the call, the same as the stock batch. An article goes
		// whole: one another pass is sending is left to it.
		if (!mp_sync_lease_all($queue_ids)) {

			continue;

		}

		$assembled = mp_listing_items($account, $group_id);

		if (!$assembled['ok']) {

			// A momentary failure while assembling (the category's attributes
			// could not be read) is tried again; everything else is about the
			// article and waits for the operator.
			mp_sync_batch_failed($queue_ids, mp_error($assembled['error'], !empty($assembled['retry'])), $summary);

			db("UPDATE marketplace_category_map
				SET last_error = '" . e(mb_substr((string)$assembled['error'], 0, 500)) . "',
					updated_timestamp = UNIX_TIMESTAMP()
				WHERE (account_id = '" . e($account_id) . "') AND (group_id = '" . e($group_id) . "')");

			continue;

		}

		$result = mp_call($account['provider'], 'create_listings', array($account, $assembled['items']));

		$summary['batches']++;

		if (!$result['ok']) {

			mp_sync_batch_failed($queue_ids, $result, $summary);

			mp_log($account_id, 'create', false, $result['error'], count($assembled['items']));

			// A refusal the connector made before sending (a barcode their rules
			// reject, a brand they do not have) is about the article, so it is
			// shown on the article's row, where the operator fixes it. A
			// momentary failure is not: the row would blame the article for
			// their outage.
			if (empty($result['retry'])) {

				db("UPDATE marketplace_category_map
					SET last_error = '" . e(mb_substr((string)$result['error'], 0, 500)) . "',
						updated_timestamp = UNIX_TIMESTAMP()
					WHERE (account_id = '" . e($account_id) . "') AND (group_id = '" . e($group_id) . "')");

			}

			continue;

		}

		$task_id = isset($result['data']['task_id']) ? (string)$result['data']['task_id'] : '';

		// A marketplace that answers each listing at once (eBay) hands back
		// its verdicts with no task to read: the lines get a task id of this
		// shop's own and are closed below, once the mappings exist.
		$verdicts = (isset($result['data']['results']) && is_array($result['data']['results']) && ($task_id === ''))
			? $result['data']['results'] : null;

		if ($verdicts !== null) {

			$task_id = 'now:' . bin2hex(random_bytes(8));

		}

		$summary['listed'] += count($assembled['items']);

		db("UPDATE marketplace_sync_queue
			SET status = 'sent',
				attempts = 0,
				remote_task_id = '" . e($task_id) . "',
				last_error = '',
				run_after = UNIX_TIMESTAMP() + 30,
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE id IN (" . implode(',', $queue_ids) . ") AND status = 'waiting'");

		db("UPDATE marketplace_category_map SET last_error = '', updated_timestamp = UNIX_TIMESTAMP()
			WHERE (account_id = '" . e($account_id) . "') AND (group_id = '" . e($group_id) . "')");

		// A listing that lands makes the product mappable, and the mapping is
		// what carries every stock change from here on. Written now rather than
		// when the task finishes, because the code is ours either way and a
		// mapping that points at a listing still being created costs nothing.
		foreach ($assembled['items'] as $item) {

			$exists = db_value("SELECT id FROM marketplace_product_map
				WHERE (account_id = '" . e($account_id) . "') AND (product_id = '" . e((int)$item['product_id']) . "')");

			if ($exists) {

				continue;

			}

			db("INSERT INTO marketplace_product_map
				(account_id, product_id, remote_code, status, created_timestamp)
				VALUES ('" . e($account_id) . "', '" . e((int)$item['product_id']) . "',
					'" . e((string)$item['code']) . "', 'active', UNIX_TIMESTAMP())");

		}

		if ($verdicts !== null) {

			mp_sync_apply_results($account, $task_id, $verdicts, $summary);

		}

		mp_account_outcome($account_id, true);

	}

}

/* -------------------------------------------------------- listing updates */

// Send the title, description and pictures of approved listings the operator
// asked to update (operation listing_update, queued from the account screen).
//
// Every due line is either leased with the call or closed here, so nothing is
// left for mp_sync_close_unmapped(), which would close it as no longer
// matched. A line whose mapping lost its content id (matched again under
// another code) or whose product is gone is closed with the reason. The
// result is read like any batch, by content id, and never writes the mapping
// row: a refused update leaves the listing as it was over there, and its
// stock still goes.
function mp_sync_send_listing_updates($account, &$summary) {

	$account_id = (int) $account['id'];

	$rows = (array) db_items("SELECT marketplace_sync_queue.id, marketplace_sync_queue.product_id,
			marketplace_product_map.remote_id,
			products.id AS found_id, products.name, products.title, products.short_description,
			products.full_description, products.image_name,
			product_groups.title AS group_title, product_groups.full_description AS group_description
		FROM marketplace_sync_queue
		LEFT JOIN marketplace_product_map
			ON  (marketplace_product_map.account_id = marketplace_sync_queue.account_id)
			AND (marketplace_product_map.product_id = marketplace_sync_queue.product_id)
		LEFT JOIN products ON products.id = marketplace_sync_queue.product_id
		LEFT JOIN product_groups ON product_groups.id = (SELECT MIN(products_groups_xref.product_group)
			FROM products_groups_xref WHERE products_groups_xref.product = marketplace_sync_queue.product_id)
		WHERE (marketplace_sync_queue.account_id = '" . e($account_id) . "')
		  AND (marketplace_sync_queue.operation = 'listing_update')
		  AND (marketplace_sync_queue.status = 'waiting')
		  AND (marketplace_sync_queue.run_after <= UNIX_TIMESTAMP())
		ORDER BY marketplace_sync_queue.priority ASC, marketplace_sync_queue.id ASC
		LIMIT " . (int)mp_listing_update_batch_size());

	if (!$rows) {

		return;

	}

	if (!mp_can($account['provider'], 'update_listings')) {

		foreach ($rows as $row) {

			mp_sync_finish_row((int)$row['id'], 'failed', lang(array(
				'string' => '{var:1} cannot do this.',
				'vars'   => array(mp_provider_name($account['provider']))
			)));

			$summary['failed']++;

		}

		return;

	}

	$items = array();

	$by_content = array();

	foreach ($rows as $row) {

		$content_id = (string) $row['remote_id'];

		if (empty($row['found_id'])) {

			mp_sync_finish_row((int)$row['id'], 'failed', lang('The product no longer exists.'));

			$summary['failed']++;

			continue;

		}

		if ($content_id === '') {

			mp_sync_finish_row((int)$row['id'], 'failed', lang(array(
				'string' => '{var:1} is not approved on {var:2} yet, so there is no listing to update.',
				'vars'   => array((string)$row['name'], mp_provider_name($account['provider']))
			)));

			$summary['failed']++;

			continue;

		}

		$by_content[$content_id][] = (int) $row['id'];

		$items[] = mp_listing_update_item($row, mp_listing_images((int)$row['product_id'], $row['image_name']));

	}

	if (!$items) {

		return;

	}

	$ids = array();

	foreach ($by_content as $queue_ids) {

		$ids = array_merge($ids, $queue_ids);

	}

	// Leased before the call, the same as the stock batch.
	if (!mp_sync_lease_all($ids)) {

		return;

	}

	$result = mp_call($account['provider'], 'update_listings', array($account, $items));

	$summary['batches']++;

	if (!$result['ok']) {

		mp_sync_batch_failed($ids, $result, $summary);

		mp_log($account_id, 'listing_update', false, $result['error'], count($items));

		return;

	}

	// Listings the connector left out (no title, a picture on http) fail on
	// their own reason; the rest went.
	$refused = (isset($result['data']['refused']) && is_array($result['data']['refused']))
		? $result['data']['refused'] : array();

	$sent = array();

	foreach ($by_content as $content_id => $queue_ids) {

		if (isset($refused[(string)$content_id])) {

			foreach ($queue_ids as $queue_id) {

				mp_sync_lease_back(array($queue_id));
				mp_sync_finish_row($queue_id, 'failed', (string)$refused[(string)$content_id]);

				$summary['failed']++;

			}

			continue;

		}

		$sent = array_merge($sent, $queue_ids);

	}

	$task_id = isset($result['data']['task_id']) ? (string)$result['data']['task_id'] : '';

	if (!$sent || $task_id === '') {

		return;

	}

	$summary['pushed'] += isset($result['data']['sent']) ? (int)$result['data']['sent'] : count($sent);

	db("UPDATE marketplace_sync_queue
		SET status = 'sent',
			attempts = 0,
			remote_task_id = '" . e($task_id) . "',
			last_error = '',
			run_after = UNIX_TIMESTAMP() + 30,
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id IN (" . implode(',', $sent) . ") AND status = 'waiting'");

	mp_account_outcome($account_id, true);

}

// How many update lines one pass reads for an account: the content update's
// own ceiling is a thousand listings.
function mp_listing_update_batch_size() {

	return 1000;

}

/* --------------------------------------------------------------- polling */

function mp_sync_poll($deadline, &$summary, $only = '') {

	while (microtime(true) < $deadline) {

		$next = db_item("SELECT account_id, remote_task_id
			FROM marketplace_sync_queue
			WHERE (status = 'sent') AND (remote_task_id != '') AND (run_after <= UNIX_TIMESTAMP())" . $only . "
			ORDER BY run_after ASC, id ASC
			LIMIT 1");

		if (!$next) {

			return;

		}

		$account = mp_account((int)$next['account_id']);

		$task_id = (string) $next['remote_task_id'];

		if (!$account) {

			mp_sync_close_task($task_id, 'failed', lang('The marketplace account is not active.'), $summary);

			continue;

		}

		// Leased, same reason as the push.
		db("UPDATE marketplace_sync_queue
			SET run_after = UNIX_TIMESTAMP() + 300
			WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')");

		$result = mp_call($account['provider'], 'read_task', array($account, $task_id));

		if (!$result['ok']) {

			mp_sync_task_unreadable($task_id, $result, $summary);

			continue;

		}

		if (empty($result['data']['finished'])) {

			// Still running over there. Asked again shortly; the wait grows with
			// the number of times it has been asked, because a batch of a
			// thousand takes minutes rather than seconds.
			db("UPDATE marketplace_sync_queue
				SET attempts = attempts + 1,
					last_error = '',
					run_after = UNIX_TIMESTAMP() + " . (int)mp_sync_poll_delay($task_id) . ",
					updated_timestamp = UNIX_TIMESTAMP()
				WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')");

			mp_sync_give_up_stale($task_id, $summary);

			continue;

		}

		mp_sync_apply_results($account, $task_id, (array)$result['data']['results'], $summary);

	}

}

// How long to wait before asking about this task again.
function mp_sync_poll_delay($task_id) {

	$attempts = (int) db_value("SELECT MAX(attempts) FROM marketplace_sync_queue
		WHERE remote_task_id = '" . e($task_id) . "'");

	return min(900, 30 * max(1, $attempts));

}

// A task that has been asked about too many times is closed.
//
// Their side has either lost it or is never going to finish it, and a row that
// polls for ever is a row the operator can never clear.
function mp_sync_give_up_stale($task_id, &$summary) {

	$count = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue
		WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')
		  AND (attempts >= '" . (int)mp_max_attempts() . "')");

	if (!$count) {

		return;

	}

	db("UPDATE marketplace_sync_queue
		SET status = 'failed',
			last_error = '" . e(lang('The marketplace never finished this batch.')) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')
		  AND (attempts >= '" . (int)mp_max_attempts() . "')");

	$summary['failed'] += $count;

}

function mp_sync_task_unreadable($task_id, $result, &$summary) {

	if (!empty($result['retry'])) {

		db("UPDATE marketplace_sync_queue
			SET attempts = attempts + 1,
				last_error = '" . e(mb_substr((string)$result['error'], 0, 500)) . "',
				run_after = UNIX_TIMESTAMP() + " . (int)mp_sync_poll_delay($task_id) . ",
				updated_timestamp = UNIX_TIMESTAMP()
			WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')");

		mp_sync_give_up_stale($task_id, $summary);

		return;

	}

	mp_sync_close_task($task_id, 'failed', $result['error'], $summary);

}

// The status of the product's last stock and price row written after this
// one on the account, or '' when there is none.
function mp_sync_later_status($account_id, $product_id, $row_id) {

	return (string) db_value("SELECT status FROM marketplace_sync_queue
		WHERE (account_id = '" . e((int)$account_id) . "')
		  AND (product_id = '" . e((int)$product_id) . "')
		  AND (operation = 'stock_price')
		  AND (id > '" . e((int)$row_id) . "')
		ORDER BY id DESC
		LIMIT 1");

}

// A batch reported done after a later one of the same product was: the
// marketplace may have written the older figure over the newer one, so the
// product is sent once more. A minute between the two answers tells this from
// two batches read as done in the same run.
function mp_sync_send_over_older($account_id, $product_id, $row_id) {

	$later = db_item("SELECT status, updated_timestamp, UNIX_TIMESTAMP() AS now FROM marketplace_sync_queue
		WHERE (account_id = '" . e((int)$account_id) . "')
		  AND (product_id = '" . e((int)$product_id) . "')
		  AND (operation = 'stock_price')
		  AND (id > '" . e((int)$row_id) . "')
		ORDER BY id DESC
		LIMIT 1");

	if (!$later || ((string)$later['status'] !== 'done') || ((int)$later['now'] - (int)$later['updated_timestamp'] < 60)) {

		return;

	}

	db("INSERT INTO marketplace_sync_queue
		(account_id, product_id, operation, priority, status, run_after, created_timestamp, updated_timestamp)
		VALUES ('" . e((int)$account_id) . "', '" . e((int)$product_id) . "', 'stock_price', 1, 'waiting', 0,
			UNIX_TIMESTAMP(), UNIX_TIMESTAMP())");

}

// Whether a row's verdict is written on its mapping, given the status of the
// product's later row. A refusal is not while a later row went through or is
// still to be answered: that one speaks for the listing, and an error written
// here would stop its stock for good. An acceptance is not when the later row
// was refused: it would clear the reason. Pure.
function mp_sync_verdict_is_current($ok, $later_status) {

	return $ok ? ($later_status !== 'failed') : in_array($later_status, array('', 'failed'), true);

}

// The per-SKU verdict, written back onto the rows and onto the mapping.
//
// A code the marketplace did not mention is treated as done. They answer per
// SKU for what they processed, and a line that was accepted without comment is
// the ordinary case; failing it here would report an error the marketplace
// never raised.
function mp_sync_apply_results($account, $task_id, $results, &$summary) {

	$rows = (array) db_items("SELECT marketplace_sync_queue.id, marketplace_sync_queue.product_id,
			marketplace_sync_queue.operation,
			marketplace_product_map.id AS map_id, marketplace_product_map.remote_code,
			marketplace_product_map.remote_id, marketplace_product_map.status AS map_status
		FROM marketplace_sync_queue
		LEFT JOIN marketplace_product_map
			ON  (marketplace_product_map.account_id = marketplace_sync_queue.account_id)
			AND (marketplace_product_map.product_id = marketplace_sync_queue.product_id)
		WHERE (marketplace_sync_queue.remote_task_id = '" . e($task_id) . "')
		  AND (marketplace_sync_queue.status = 'sent')");

	foreach ($rows as $row) {

		// A listing update is named by the listing's content id, and its
		// verdict is about the listing's text and pictures, not about whether
		// the product can be sold there: it closes the line and leaves the
		// mapping alone.
		$is_update = ((string)$row['operation'] === 'listing_update');

		$code = $is_update ? (string) $row['remote_id'] : (string) $row['remote_code'];

		$verdict = isset($results[$code]) ? $results[$code] : array('ok' => true, 'error' => '');

		if ($is_update) {

			mp_sync_finish_row((int)$row['id'], !empty($verdict['ok']) ? 'done' : 'failed',
				!empty($verdict['ok']) ? '' : (isset($verdict['error']) ? (string)$verdict['error'] : ''));

			$summary[!empty($verdict['ok']) ? 'done' : 'failed']++;

			continue;

		}

		// A marketplace that names its listing in the verdict (Etsy, which
		// has no listing by SKU) has it kept on the mapping, refused or not:
		// the next send of the article updates that listing instead of making
		// a second one.
		$content_id = isset($verdict['content_id']) ? mb_substr(trim((string)$verdict['content_id']), 0, 64) : '';

		if (($content_id !== '') && $row['map_id'] && ($content_id !== (string)$row['remote_id'])) {

			db("UPDATE marketplace_product_map SET remote_id = '" . e($content_id) . "'
				WHERE id = '" . e((int)$row['map_id']) . "'");

		}

		// Whether this answer still speaks for the listing: a stock and price
		// batch can be answered after a later one of the same product.
		$current = ((string)$row['operation'] !== 'stock_price')
			|| mp_sync_verdict_is_current(!empty($verdict['ok']),
				mp_sync_later_status((int)$account['id'], (int)$row['product_id'], (int)$row['id']));

		// A match in error keeps its error: what was sent for it since is
		// falling stock alone (mp_falling_stock_sql()), and an answer to that
		// says nothing about the line that was refused.
		$keeps_error = ((string)$row['operation'] === 'stock_price') && ((string)$row['map_status'] === 'error');

		if (!empty($verdict['ok'])) {

			mp_sync_finish_row((int)$row['id'], 'done', '');

			$summary['done']++;

			if ($row['map_id'] && $current) {

				if (!$keeps_error) {

					db("UPDATE marketplace_product_map
						SET last_pushed = UNIX_TIMESTAMP(), last_error = '', status = 'active'
						WHERE id = '" . e((int)$row['map_id']) . "'");

				}

				if ((string)$row['operation'] === 'stock_price') {

					mp_sync_send_over_older((int)$account['id'], (int)$row['product_id'], (int)$row['id']);

				}

			}

			continue;

		}

		$error = isset($verdict['error']) ? (string)$verdict['error'] : '';

		mp_sync_finish_row((int)$row['id'], 'failed', $error);

		$summary['failed']++;

		// The mapping is flagged, not the product. A code the marketplace
		// refuses is a mapping problem - a stock code that is not theirs, a
		// listing that was closed - and the operator fixes it on the mapping
		// screen, where the row now says why.
		if ($row['map_id'] && $current && !$keeps_error) {

			db("UPDATE marketplace_product_map
				SET last_error = '" . e(mb_substr($error, 0, 500)) . "', status = 'error'
				WHERE id = '" . e((int)$row['map_id']) . "'");

			// The refused line may be the one that said the product sold out,
			// refused for its price: the stock goes once more without it. A
			// refusal of that one finds the match in error and ends here.
			if (((string)$row['operation'] === 'stock_price') && !empty($account['push_price'])) {

				mp_enqueue((int)$row['product_id'], 'stock_price', 1, (int)$account['id']);

			}

		}

	}

	mp_account_outcome((int)$account['id'], true);

}


/* ------------------------------------------------------- listing states */

// Where the listings stand on the marketplace, onto their mapping rows.
//
// A listing created from here goes to the marketplace's approval first, and a
// stock line sent for it meanwhile can be refused, which puts its mapping in
// error and stops it. So the rows whose listing has not been seen approved
// (remote_id still empty) are asked about. That includes the ones written as
// rejected: a rejection is mostly fixed in the marketplace's own seller panel
// (a document, the images), and the approval that follows has to set the row
// back to active. A rejection read again unchanged writes nothing. What each
// answer writes is mp_sync_listing_row_update().
//
// At most a hundred rows an account a pass, fifty to a call and two calls to
// each fifty (approved and unapproved), far below the marketplace's limits.
// Rows leave the set as they are approved. Rows the marketplace answers for
// with neither (never listed there, deleted there) stay, and the hundred asked
// about start at a random place in the set every pass
// (mp_sync_listing_window()), so they cannot hide the rest.
function mp_sync_listing_states($deadline, &$summary) {

	foreach (mp_accounts('', 'active') as $account) {

		if (microtime(true) >= $deadline) {

			return;

		}

		if (!mp_can($account['provider'], 'listing_status')) {

			continue;

		}

		mp_sync_listing_states_account($account, $deadline, $summary);

	}

}

function mp_sync_listing_states_account($account, $deadline, &$summary) {

	$account_id = (int) $account['id'];

	$provider_name = mp_provider_name($account['provider']);

	// A row with a line still out at the marketplace is left for a later
	// pass: the verdict the next poll applies would write over what is read
	// now, and a refusal landing on a row already seen approved would stop it
	// for good, since approved rows are not asked about again.
	$ids = array_map('intval', (array) db_values("SELECT id FROM marketplace_product_map
		WHERE (account_id = '" . e($account_id) . "')
		  AND (remote_code <> '')
		  AND (remote_id = '')
		  AND NOT EXISTS (SELECT 1 FROM marketplace_sync_queue
			WHERE (marketplace_sync_queue.account_id = marketplace_product_map.account_id)
			  AND (marketplace_sync_queue.product_id = marketplace_product_map.product_id)
			  AND (marketplace_sync_queue.status = 'sent'))
		ORDER BY id ASC"));

	// A start drawn every pass rather than one read from the clock: a job that
	// runs every ten or fifteen minutes would otherwise land on the same
	// windows every time and never reach the rest.
	$ids = mp_sync_listing_window($ids, mt_rand(), 100);

	if (!$ids) {

		return;

	}

	// The commission column is read, and so written, only once the database
	// has it (mp_sync_listing_row_update() writes what the row carries).
	$rows = (array) db_items("SELECT id, product_id, remote_code, remote_id, status, last_error"
			. (mp_commission_ready() ? ', commission' : '') . "
		FROM marketplace_product_map
		WHERE id IN (" . implode(',', $ids) . ")
		ORDER BY id ASC");

	foreach (array_chunk($rows, 50) as $chunk) {

		// Each chunk is two calls, so the time left is looked at before each.
		if (microtime(true) >= $deadline) {

			return;

		}

		$result = mp_call($account['provider'], 'listing_status', array($account, array_column($chunk, 'remote_code')));

		if (!$result['ok']) {

			mp_account_outcome($account_id, false, $result['error']);

			return;

		}

		$listings = isset($result['data']['listings']) ? (array)$result['data']['listings'] : array();

		foreach ($chunk as $row) {

			$code = (string) $row['remote_code'];

			$summary['listings_checked']++;

			$update = mp_sync_listing_row_update($row, isset($listings[$code]) ? $listings[$code] : null, $provider_name);

			if ($update === null) {

				continue;

			}

			$set = array();

			foreach ($update as $column => $value) {

				$set[] = $column . " = '" . e($value) . "'";

			}

			// Only onto the row as it was read: matched again under another
			// code meanwhile, the answer belongs to the old code.
			db("UPDATE marketplace_product_map SET " . implode(', ', $set) . "
				WHERE (id = '" . e((int)$row['id']) . "')
				  AND (remote_code = '" . e($code) . "')
				  AND (remote_id = '')");

			if (mysqli_affected_rows(db::$con) < 1) {

				continue;

			}

			// Its stock and price were not sent while it was stopped, and
			// nothing would send them again until the product changed.
			if (isset($update['status']) && $update['status'] === 'active') {

				mp_enqueue((int)$row['product_id']);

			}

		}

	}

}

// The columns a listing's state changes on its mapping row, or null when
// nothing changes.
//
// $row is the mapping (remote_id, status, last_error); $state what the
// connector's listing_status answered for its code, or null.
//
//   approved: remote_id becomes the marketplace's content id. A row in error
//   goes back to active - its stock line was refused while the listing
//   waited - while a paused row stays paused. last_error is cleared, or
//   carries a note when the listing is blacklisted, locked or archived over
//   there (information: the status is not changed for it). The commission
//   rate is written when the row was read with that column.
//
//   rejected: the row goes to error with the reasons, under a prefix
//   (mp_listing_rejected_prefix()) the screen knows it by.
//
//   pending: nothing, unless a document is needed, which is noted without
//   touching the status, and taken off a row that still sends once it is no
//   longer asked for. A row written as rejected goes back to active: the
//   listing was fixed and is in their review again.
//
//   unknown, or no answer: nothing. The listing may still be on its way
//   through their batch, and a row written as missing would stop a product
//   that is about to appear.
//
// An approval or a document note only replaces last_error on a row in error,
// or when it holds nothing or one of these texts
// (mp_sync_listing_text_is_ours()). On a row that still sends it may hold a
// push refusal (no price, a second product under the barcode) that the
// listing's state does not fix, and the next successful push clears it;
// wiping it would leave the row silent while its stock is not sent.
function mp_sync_listing_row_update($row, $state, $provider_name) {

	$kind = (is_array($state) && isset($state['state'])) ? (string)$state['state'] : 'unknown';

	$want = array();

	// Whether a push refusal already on the row outranks the text written
	// here (see above).
	$keep_refusal = false;

	if ($kind === 'approved') {

		$content_id = isset($state['content_id']) ? (string)$state['content_id'] : '';

		if ($content_id === '') {

			return null;

		}

		$note = '';

		if (!empty($state['blacklisted'])) {

			$note = lang(array('string' => 'Blacklisted on {var:1}.', 'vars' => array($provider_name)));

		} elseif (!empty($state['locked'])) {

			$reason = isset($state['lock_reason']) ? trim((string)$state['lock_reason']) : '';

			$note = ($reason !== '')
				? lang(array('string' => 'Locked on {var:1}: {var:2}', 'vars' => array($provider_name, $reason)))
				: lang(array('string' => 'Locked on {var:1}.', 'vars' => array($provider_name)));

		} elseif (!empty($state['archived'])) {

			$note = lang(array('string' => 'Archived on {var:1}.', 'vars' => array($provider_name)));

		}

		$want['remote_id'] = mb_substr($content_id, 0, 64);

		// The rate the marketplace takes on it, shown beside the listing. Only
		// a figure the column can hold (DECIMAL(6,2)), and only on a row read
		// with the column.
		$commission = isset($state['commission']) && is_numeric($state['commission']) ? (float)$state['commission'] : null;

		if (array_key_exists('commission', $row) && $commission !== null && $commission >= 0 && $commission < 10000) {

			$want['commission'] = number_format($commission, 2, '.', '');

		}

		if ((string)$row['status'] === 'error') {

			$want['status'] = 'active';

		}

		$want['last_error'] = mb_substr($note, 0, 500);

		$keep_refusal = true;

	} elseif ($kind === 'rejected') {

		$reasons = (isset($state['reasons']) && is_array($state['reasons'])) ? $state['reasons'] : array();

		$want['status'] = 'error';

		$want['last_error'] = mb_substr(mp_listing_rejected_text($provider_name,
			$reasons ? implode('; ', $reasons) : lang('no reason given')), 0, 500);

	} elseif ($kind === 'pending' && (string)$row['status'] === 'error'
		&& strpos((string)$row['last_error'], mp_listing_rejected_prefix($provider_name)) === 0) {

		// Rejected before and back in their review after a fix in the seller
		// panel: the row waits again as a new listing does.
		$want['status'] = 'active';

		$want['last_error'] = !empty($state['doc_needed']) ? mp_sync_listing_document_note($provider_name) : '';

	} elseif ($kind === 'pending' && !empty($state['doc_needed'])) {

		$want['last_error'] = mp_sync_listing_document_note($provider_name);

		$keep_refusal = true;

	} elseif ($kind === 'pending' && (string)$row['status'] !== 'error'
		&& (string)$row['last_error'] === mp_sync_listing_document_note($provider_name)) {

		// The document is in. A stopped row keeps the note, so it is not left
		// without a reason, until the approval read replaces it.
		$want['last_error'] = '';

	} else {

		return null;

	}

	if ($keep_refusal && ((string)$row['status'] !== 'error')
		&& !mp_sync_listing_text_is_ours((string)$row['last_error'], $provider_name)) {

		unset($want['last_error']);

	}

	// Only what changes is written.
	foreach ($want as $column => $value) {

		if ((string)(isset($row[$column]) ? $row[$column] : '') === (string)$value) {

			unset($want[$column]);

		}

	}

	return $want ? $want : null;

}

// What a pending listing that waits for a document says on its mapping.
function mp_sync_listing_document_note($provider_name) {

	return lang(array(
		'string' => '{var:1} needs a document for this listing; upload it in the seller panel.',
		'vars'   => array($provider_name)
	));

}

// Whether a mapping's last_error is empty or a text the listing read wrote
// (a rejection or the document note), so a new answer may replace it.
function mp_sync_listing_text_is_ours($text, $provider_name) {

	return $text === ''
		|| strpos($text, mp_listing_rejected_prefix($provider_name)) === 0
		|| $text === mp_sync_listing_document_note($provider_name);

}

// The $size ids asked about from position $start (any number, counted round
// the set): $size ids in a row that wrap round, so every id of a set larger
// than one window is in the window of some start.
function mp_sync_listing_window($ids, $start, $size) {

	$ids = array_values((array)$ids);

	$count = count($ids);

	if ($count <= $size) {

		return $ids;

	}

	$start = abs((int)$start) % $count;

	$window = array_slice($ids, $start, $size);

	if (count($window) < $size) {

		$window = array_merge($window, array_slice($ids, 0, $size - count($window)));

	}

	return $window;

}

/* --------------------------------------------------------------- orders in */

// Bring in whatever the marketplaces have sold since the last look.
//
// The cursor is per account and only moves when a pull finished cleanly. A poll
// that failed halfway through leaves it where it was, so the next pass asks for
// the same window again - which is safe, because the importer refuses a package
// it has already seen.
//
// $silent and $of_silent name the round (mp_sync_run()). Several silent
// accounts take turns, the one that failed longest ago first.
function mp_sync_orders($deadline, &$summary, $silent = array(), $of_silent = false) {

	$accounts = mp_accounts('', 'active');

	if ($of_silent) {

		usort($accounts, function ($a, $b) {

			return ((int)$a['last_failure'] - (int)$b['last_failure']) ?: ((int)$a['id'] - (int)$b['id']);

		});

	}

	foreach ($accounts as $account) {

		if (in_array((int)$account['id'], $silent, true) !== $of_silent) {

			continue;

		}

		if (microtime(true) >= $deadline) {

			return;

		}

		if (empty($account['pull_orders']) || !mp_can($account['provider'], 'pull_orders')) {

			continue;

		}

		mp_sync_orders_account($account, $summary);

	}

}

function mp_sync_orders_account($account, &$summary) {

	$account_id = (int) $account['id'];

	$since = (int) $account['last_order_pull'];

	$result = mp_call($account['provider'], 'pull_orders', array($account, $since));

	// A failed pull can still have read some pages. They are imported, and the
	// cursor stays put so the rest is asked for again.
	$packages = isset($result['data']['packages']) ? (array)$result['data']['packages'] : array();

	$complete = !empty($result['data']['complete']);

	// The packages are accepted on the account as it is now, read once after
	// the pages were walked: $account was loaded before the job's first pull,
	// and a pull walks pages for minutes, so auto-accept switched off or the
	// account paused in between would otherwise still accept them on the
	// marketplace. Null (gone, not active, not accepting) accepts nothing.
	$accepting = $packages ? mp_sync_approve_account(mp_account($account_id)) : null;

	$stopped = array();

	foreach (mp_order_cancellations_first($account, $packages) as $package) {

		$outcome = mp_import_order_caught($account, $package);

		if (!empty($outcome['skipped'])) {

			continue;

		}

		if ($outcome['ok']) {

			$summary['orders']++;

			if ($accepting !== null) {

				mp_sync_approve($accepting, $package, (int)$outcome['order_id']);

			}

			continue;

		}

		$summary['order_errors']++;

		// A half-written order is not taken again, so waiting helps it nothing.
		if (!empty($outcome['thrown']) && !(int)$outcome['order_id']) {

			$stopped[] = array($package, $outcome['error']);

		}

	}

	if (!$result['ok']) {

		mp_account_outcome($account_id, false, $result['error']);

		return;

	}

	// An error may have been a lock somebody held: the cursor waits a while, so
	// the next runs are handed the same packages again. Not for ever: a feed
	// read from an old cursor would end before the newest orders one day.
	$held = $complete && mp_sync_orders_held($stopped, $since, time());

	if ($stopped && !$held) {

		foreach ($stopped as $entry) {

			log_activity(lang(array(
				'string' => 'Marketplace order {var:1} could not be read: {var:2}',
				'vars'   => array((string)$entry[0]['remote_order_id'], (string)$entry[1])
			)), 'system');

		}

	}

	if ($complete && !$held) {

		// Only as far as the feed was actually read. Using "now" would skip
		// anything written while the pages were being walked.
		$read_to = isset($result['data']['read_to']) ? (int)$result['data']['read_to'] : time();

		// Compare-and-set on the cursor this pull started from: if "Try again"
		// moved the cursor back while the pages were being walked, nothing is
		// changed and the next run reads from the rolled-back cursor.
		db("UPDATE marketplace_accounts
			SET last_order_pull = '" . e($read_to) . "', updated_timestamp = UNIX_TIMESTAMP()
			WHERE (id = '" . e($account_id) . "') AND (last_order_pull = '" . e($since) . "')");

	}

	// Packages the webhook receiver imported are accepted here: a request
	// never calls the marketplace back, so they wait for this pass.
	mp_sync_approve_pending($account);

	// Parcels the shop sent with its own carrier are reported after that.
	mp_sync_ship_pending($account);

	mp_account_outcome($account_id, true);

}

// Whether the orders cursor stays where it is because packages were stopped by
// an error: for half an hour after the last pull that was read to its end.
function mp_sync_orders_held($stopped, $since, $now) {

	return $stopped && ((int)$since > 0) && ((int)$now - (int)$since < 1800);

}

// Accept the open packages that were imported but not accepted.
//
// The webhook receiver imports a package while the marketplace waits for its
// answer, and calls nobody back; a pull that later meets the same package
// skips it as already imported. So nothing else would ever accept it. Every
// row of the last day that is imported with an order, not accepted, still
// Created and without an error is a candidate; a refused acceptance writes
// last_error, so it is not asked again on every pass.
//
// Only while the account accepts orders by itself. Switching that on also
// accepts what came in during the last day and is still Created, whichever
// way it came in.
//
// The account is read again first (mp_sync_approve_account()): the job loads
// every account before its first pull, and a pull walks pages for minutes, so
// auto-accept switched off or the account paused in between would otherwise
// still accept up to fifty packages on the marketplace.
function mp_sync_approve_pending($account) {

	$account = mp_sync_approve_account(isset($account['id']) ? mp_account((int)$account['id']) : null);

	if (($account === null) || !mp_can($account['provider'], 'approve_lines')) {

		return;

	}

	// remote_status in the query, not only in mp_sync_approvable(): fifty
	// packages that moved on (accepted by hand, shipped) would otherwise fill
	// the page on every pass and hide the Created ones behind them.
	$rows = (array) db_items("SELECT order_id, remote_order_id, remote_package_id, remote_status, lines_json
		FROM marketplace_order_map
		WHERE (account_id = '" . e((int)$account['id']) . "')
		  AND (status = 'imported')
		  AND (order_id > 0)
		  AND (approved = 0)
		  AND (last_error = '')
		  AND (remote_status = 'Created')
		  AND (imported_timestamp >= UNIX_TIMESTAMP() - 86400)
		ORDER BY id ASC
		LIMIT 50");

	foreach ($rows as $row) {

		// mp_sync_approve() asks mp_sync_approvable() itself.
		mp_sync_approve($account, mp_sync_package_from_row($row), (int)$row['order_id']);

	}

}

// The account row the acceptance pass may accept for, as it is now, or null:
// gone, not switched on, or not accepting orders by itself. Pure.
function mp_sync_approve_account($current) {

	if (!is_array($current)
		|| ((isset($current['status']) ? (string)$current['status'] : '') !== 'active')
		|| empty($current['auto_approve'])) {

		return null;

	}

	return $current;

}

// The package a map row was imported from, as far as accepting it needs: its
// ids, the status it was last seen in, and its lines as they were stored.
// A line a marketplace cancel took off the order after the import keeps
// quantity 0 in the record (mp_line_cancel_compare()) and is left out here:
// the order holds none of it, so no marketplace call names it.
function mp_sync_package_from_row($row) {

	$lines = json_decode(isset($row['lines_json']) ? (string)$row['lines_json'] : '', true);

	$lines = is_array($lines) ? array_values(array_filter($lines, function ($line) {

		return is_array($line) && (!isset($line['quantity']) || ((int)$line['quantity'] > 0));

	})) : array();

	return array(
		'remote_order_id'   => isset($row['remote_order_id']) ? (string)$row['remote_order_id'] : '',
		'remote_package_id' => isset($row['remote_package_id']) ? (string)$row['remote_package_id'] : '',
		'remote_status'     => isset($row['remote_status']) ? (string)$row['remote_status'] : '',
		'lines'             => is_array($lines) ? $lines : array()
	);

}

// Report the packages the shop shipped with its own carrier.
//
// Only for an account that says it ships itself (mp_account_ships_itself());
// otherwise the marketplace's carrier collects the parcel and its number comes
// in with the package. A candidate is a package imported in the last thirty
// days, with an order, that the marketplace still has as not shipped and that
// carries no error. It is reported once the order has a parcel this shop
// recorded (order screen, API, carrier, CSV) whose tracking link somebody
// named (mp_sync_shipment_link()) - the link the order screen shows. A package
// with no such parcel yet makes no call; the next pass looks again.
//
// A package still Created that nobody accepted yet is accepted (Picking)
// first, whatever the account's auto-accept says: shipping it is the stronger
// promise, and their status page has Picking come before the later statuses.
//
// A refusal is written on the map row, which takes the package out of this
// pass for good and shows the reason on the Imported orders card; the
// operator ships it in the marketplace's panel. A failure worth repeating
// (their outage, a rate limit) writes nothing, so the next pass tries again.
//
// Only packages imported since the account began shipping itself are
// reported (mp_account_delivery_stamp()), from a minute after the stamp so a
// write racing the save, or a database clock a little behind this one, does
// not count; an older one is shipped in the marketplace's panel, and so is one
// refused before the switch and brought in after it (its import time is the
// first one). Only packages whose order has a parcel the shop
// recorded are read, oldest first, two hundred at a time and up to five
// pages, so packages still waiting for their parcel do not hide the ones
// already shipped; at most fifty calls are made in a pass.
function mp_sync_ship_pending($account) {

	// The account as it is now, not as the job loaded it before the pull: an
	// account switched back to the marketplace's carrier during the pass gets
	// that carrier's name in the method code of packages it imports, and a
	// stale copy would then still report their page with the shop's number.
	$current = isset($account['id']) ? mp_account((int)$account['id']) : null;

	if (is_array($current)) {

		$account = $current;

	}

	if (!mp_can($account['provider'], 'ship_package') || !mp_account_ships_itself($account)) {

		return;

	}

	// Before the parcel rows carry their source, a number the marketplace
	// handed over cannot be told from one the shop recorded, and theirs must
	// never be sent back as the shop's carrier.
	if (!function_exists('pg_shipment_rows_ready') || !pg_shipment_rows_ready()) {

		return;

	}

	$since = isset($account['credentials']['delivery_since']) ? (int) $account['credentials']['delivery_since'] : 0;

	// A provider with no carrier of its own (eBay) never named one in a
	// method code, so every package it imported is the shop's to report.
	$always = mp_provider_ships_itself((string)$account['provider']);

	if (($since <= 0) && !$always) {

		return;

	}

	$open = array();

	foreach (mp_ship_open_statuses((string)$account['provider']) as $status) {

		$open[] = "'" . e((string)$status) . "'";

	}

	$default = pg_shipping_default_carrier();

	// Without a site default, a parcel with no page, no carrier and no method
	// code has only its number's shape to go by and is never sent
	// (mp_sync_shipment_link()), so it is not read either.
	$named = ($default !== '') ? '' : "
			  AND ((shipping_tracking_numbers.tracking_url <> '') OR (shipping_tracking_numbers.carrier <> '')
				OR (ship_tos.shipping_method_code <> ''))";

	$calls = 50;

	$after = 0;

	for ($page = 0; $page < 5; $page++) {

		$rows = (array) db_items("SELECT id, order_id, remote_order_id, remote_package_id, remote_status, approved, lines_json
			FROM marketplace_order_map
			WHERE (account_id = '" . e((int)$account['id']) . "')
			  AND (status = 'imported')
			  AND (order_id > 0)
			  AND (remote_status IN (" . implode(', ', $open) . "))
			  AND (last_error = '')
			  AND (imported_timestamp >= UNIX_TIMESTAMP() - 2592000)" . ($always ? '' : "
			  AND (imported_timestamp >= '" . e($since + 60) . "')") . "
			  AND (id > '" . e($after) . "')
			  AND EXISTS (
				SELECT 1
				FROM ship_tos
				INNER JOIN shipping_tracking_numbers ON shipping_tracking_numbers.ship_to_id = ship_tos.id
				WHERE (ship_tos.order_id = marketplace_order_map.order_id)
				  AND (shipping_tracking_numbers.source <> 'marketplace')
				  AND (shipping_tracking_numbers.number <> '')" . $named . "
			  )
			ORDER BY id ASC
			LIMIT 200");

		foreach ($rows as $row) {

			$after = (int) $row['id'];

			if ($calls <= 0) {

				return;

			}

			$link = null;

			foreach ((array) db_items("SELECT id, shipping_method_code FROM ship_tos
				WHERE order_id = '" . e((int)$row['order_id']) . "' ORDER BY id ASC") as $ship_to) {

				$link = mp_sync_shipment_link(pg_shipment_rows((int)$ship_to['id']), (string)$ship_to['shipping_method_code'], $default);

				if ($link !== null) {

					break;

				}

			}

			if ($link === null) {

				continue;

			}

			$map_id = (int) $row['id'];

			$package = mp_sync_package_from_row($row);

			// A package the acceptance pass took already is Picking over there
			// although the row still reads Created; Picking sent again would be
			// refused, and the refusal would stop the shipment.
			if (($package['remote_status'] === 'Created') && empty($row['approved'])) {

				// Accepting and shipping are two calls; both fit in this pass or
				// neither is made, and the package waits for the next one.
				if ($calls < 2) {

					continue;

				}

				$line_ids = array();

				foreach ($package['lines'] as $line) {

					if (isset($line['remote_line_id']) && (string)$line['remote_line_id'] !== '') {

						$line_ids[] = (string)$line['remote_line_id'];

					}

				}

				$calls--;

				$accepted = mp_call($account['provider'], 'approve_lines', array($account, $line_ids, $package));

				if (!$accepted['ok']) {

					if (empty($accepted['retry'])) {

						db("UPDATE marketplace_order_map
							SET last_error = '" . e(mb_substr((string)$accepted['error'], 0, 500)) . "',
								updated_timestamp = UNIX_TIMESTAMP()
							WHERE id = '" . e($map_id) . "'");

					}

					continue;

				}

				// Written at once: if the shipment below has to wait for the next
				// pass, that pass must not send Picking for a package that is
				// Picking already - they refuse it, and the refusal would stop
				// the shipment.
				db(mp_sync_accepted_sql($map_id));

				$package['remote_status'] = 'Picking';

			}

			$calls--;

			// The parcel itself too, for a marketplace that takes the carrier
			// and the number rather than the tracking page (eBay).
			$package['parcel'] = $link;

			$shipped = mp_call($account['provider'], 'ship_package', array($account, $package, $link['url']));

			if ($shipped['ok']) {

				// Shipped here at once, because the marketplace turns the package
				// Shipped as it accepts the link; the next pull confirms it and
				// brings the cargo number the marketplace gives it, which is
				// recorded as a parcel of its own (source marketplace). The
				// connector may name its own word for shipped (eBay FULFILLED).
				$shipped_status = (isset($shipped['data']['remote_status']) && is_string($shipped['data']['remote_status'])
					&& ($shipped['data']['remote_status'] !== '')) ? $shipped['data']['remote_status'] : 'Shipped';

				db("UPDATE marketplace_order_map
					SET remote_status = '" . e(mb_substr($shipped_status, 0, 40)) . "', approved = 1, last_error = '', updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($map_id) . "'");

				log_activity(lang(array(
					'string' => 'Order {var:1} was marked shipped on {var:2} with tracking link {var:3}.',
					'vars'   => array((string)$row['remote_order_id'], mp_provider_name($account['provider']), $link['url'])
				)), 'system');

				mp_order_announce('marketplace.order.shipped', $account, $map_id, $shipped_status, array('tracking_url' => (string)$link['url']));

				continue;

			}

			if (empty($shipped['retry'])) {

				db("UPDATE marketplace_order_map
					SET last_error = '" . e(mb_substr((string)$shipped['error'], 0, 500)) . "',
						updated_timestamp = UNIX_TIMESTAMP()
					WHERE id = '" . e($map_id) . "'");

			}

		}

		if (count($rows) < 200) {

			return;

		}

	}

}

// The parcel whose tracking link reports a package shipped, or null.
//
// $rows are an address's parcels (pg_shipment_rows()), $method its shipping
// method code, $default the site's default carrier. The first parcel with a
// number and a link is taken (pg_shipment_view()). A parcel the marketplace handed over (source
// marketplace) is never taken: that number is theirs, and sending it back
// would report their carrier as the shop's.
//
// The link is sent only when somebody named where it points: the row's own
// tracking page, a carrier stored on the row, the carrier the method code
// names, or - only while the method code is empty - the site's default
// carrier. Never the number's shape alone, which reads a plain Turkish number
// as UPS or FedEx, and never the default in place of a carrier the method code
// names that the carrier list does not know (Sendeo, HepsiJET): that would
// report another company's page. A shipment once reported cannot be taken
// back, so such a parcel waits until its carrier is chosen on the order
// screen. For the same reason $method is the code alone and not
// pg_shipment_methods(), which every screen reads: a carrier chosen on the
// shipping method after the parcel was saved names the carrier of the
// parcels to come, nobody said it of this one.
//
// The method code and a carrier the row took from it are the shop's: the job
// reads only packages imported since the account began shipping itself, and
// those imports leave the marketplace's carrier out of the method code
// (mp_order_apply_tracking()); only the shop or its integration writes it
// (POST /orders/{id}/shipment).
//
// Answers array(number, url, carrier, carrier_name): carrier is the key of
// the shop's carrier list, '' for a carrier typed on the row, whose name is
// carrier_name.
function mp_sync_shipment_link($rows, $method, $default) {

	$default = pg_shipping_carrier_text($default);

	if (!pg_shipping_carrier_exists($default)) {

		$default = '';

	}

	$by_method = pg_shipping_method_carrier((string)$method);

	foreach ((array)$rows as $row) {

		if (!is_array($row) || (isset($row['source']) && (string)$row['source'] === 'marketplace')) {

			continue;

		}

		$view = pg_shipment_view($row, $method, $default);

		if ($view['number'] === '' || $view['url'] === '') {

			continue;

		}

		$own_page = isset($row['tracking_url']) && (pg_shipment_tracking_url_clean($row['tracking_url']) !== '');

		// Without a carrier on the row, pg_shipment_view() took the method
		// code's, else the default, else the number's shape.
		if (!$own_page && !$view['named']
			&& ((trim((string)$method) !== '') ? ($by_method === '') : ($default === ''))) {

			continue;

		}

		return array('number' => $view['number'], 'url' => $view['url'],
			'carrier' => $view['carrier'], 'carrier_name' => $view['carrier_name']);

	}

	return null;

}

// Tell the marketplace the order is being prepared, when the operator asked for
// that to happen by itself.
//
// Off by default. Accepting an order is a promise to ship it, and a promise
// made by a cron on an operator's behalf is a promise nobody read.
function mp_sync_approve($account, $package, $order_id) {

	if (empty($account['auto_approve']) || !$order_id) {

		return;

	}

	if (!mp_can($account['provider'], 'approve_lines')) {

		return;

	}

	if (!mp_sync_approvable($account, $package)) {

		return;

	}

	$line_ids = array();

	foreach ((array)$package['lines'] as $line) {

		if (isset($line['remote_line_id']) && $line['remote_line_id'] !== '') {

			$line_ids[] = $line['remote_line_id'];

		}

	}

	if (!$line_ids) {

		return;

	}

	// The package goes along: a marketplace whose status service names the
	// package and each line's quantity (Trendyol) needs more than the ids.
	$result = mp_call($account['provider'], 'approve_lines', array($account, $line_ids, $package));

	$map_id = (int) db_value("SELECT id FROM marketplace_order_map
		WHERE (account_id = '" . e((int)$account['id']) . "')
		  AND (remote_package_id = '" . e((string)$package['remote_package_id']) . "')");

	if (!$map_id) {

		return;

	}

	if ($result['ok']) {

		db(mp_sync_accepted_sql($map_id));

		return;

	}

	// A failure worth repeating (their outage, a rate limit) writes nothing:
	// the acceptance pass asks again next time. last_error would take the
	// package out of that pass and out of the own-carrier shipment report for
	// good, for a refusal nobody made.
	if (!mp_sync_refusal_kept($result)) {

		return;

	}

	// The order is here either way; only the acceptance failed, and that is a
	// thing the operator can do by hand on the marketplace.
	db("UPDATE marketplace_order_map
		SET last_error = '" . e(mb_substr((string)$result['error'], 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e($map_id) . "'");

}

// The map row of a package the marketplace accepted: approved, and Picking
// (the word n11 and Trendyol both use for an accepted package) while the row
// still reads Created, so the Imported orders card, the shipment report and
// the invoice push (mp_invoice_push_plan() asks for Picking) read it as
// accepted before the next pull brings the status. A status the row moved to
// meanwhile is kept.
function mp_sync_accepted_sql($map_id) {

	return "UPDATE marketplace_order_map
		SET remote_status = IF(remote_status = 'Created', 'Picking', remote_status),
			approved = 1, last_error = '', updated_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e((int)$map_id) . "'";

}

// Whether a failed call to the marketplace about a package is written on its
// map row (last_error): a refusal is, one the connector marks worth
// repeating (retry) is not. Pure.
function mp_sync_refusal_kept($result) {

	return is_array($result) && empty($result['ok']) && empty($result['retry']);

}

// Whether a package may be accepted.
//
// Only an open package whose status is still exactly Created, the word both
// n11 and Trendyol use for the one state acceptance moves on from. One that
// arrived shipped, delivered or cancelled is past that step; one already
// Picking or Invoiced was accepted by hand in their panel, and sending Picking
// again is refused and would fill the map row's error as if something had
// gone wrong.
function mp_sync_approvable($account, $package) {

	if (mp_order_stage($account, $package) !== 'open') {

		return false;

	}

	return isset($package['remote_status']) && ((string)$package['remote_status'] === 'Created');

}

/* ---------------------------------------------------------------- closing */

function mp_sync_finish_row($id, $status, $error) {

	db("UPDATE marketplace_sync_queue
		SET status = '" . e($status) . "',
			last_error = '" . e(mb_substr((string)$error, 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . e((int)$id) . "'");

}

function mp_sync_close_task($task_id, $status, $error, &$summary) {

	$count = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue
		WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')");

	db("UPDATE marketplace_sync_queue
		SET status = '" . e($status) . "',
			last_error = '" . e(mb_substr((string)$error, 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE (remote_task_id = '" . e($task_id) . "') AND (status = 'sent')");

	$summary['failed'] += $count;

}

function mp_sync_close_account_rows($account_id, $error, &$summary) {

	$count = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue
		WHERE (account_id = '" . e((int)$account_id) . "') AND (status = 'waiting')");

	db("UPDATE marketplace_sync_queue
		SET status = 'failed',
			last_error = '" . e(mb_substr((string)$error, 0, 500)) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		WHERE (account_id = '" . e((int)$account_id) . "') AND (status = 'waiting')");

	$summary['failed'] += $count;

}

// Rows whose mapping was removed while they waited. A stock and price row whose
// mapping sends is left: it was written by a sale since the look for due rows,
// and closing it would keep that sale from the marketplace. So is one of a
// match in error that still gets falling stock.
function mp_sync_close_unmapped($account_id, &$summary) {

	$account = mp_account((int)$account_id);

	$where = "WHERE (account_id = '" . e((int)$account_id) . "')
		  AND (status = 'waiting')
		  AND (run_after <= UNIX_TIMESTAMP())
		  AND ((operation <> 'stock_price') OR NOT EXISTS (SELECT 1 FROM marketplace_product_map
			WHERE (marketplace_product_map.account_id = marketplace_sync_queue.account_id)
			  AND (marketplace_product_map.product_id = marketplace_sync_queue.product_id)
			  AND ((marketplace_product_map.status = 'active')" . ($account ? ' OR ' . mp_falling_stock_sql($account) : '') . ")))";

	$count = (int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue " . $where);

	if (!$count) {

		return;

	}

	db("UPDATE marketplace_sync_queue
		SET status = 'failed',
			last_error = '" . e(lang('This product is no longer matched to the marketplace.')) . "',
			updated_timestamp = UNIX_TIMESTAMP()
		" . $where);

	$summary['failed'] += $count;

}

// Finished rows are kept long enough to be looked at, then swept.
//
// Done rows go after a day - nobody reads a successful send - and failures stay
// a week, because a failure is the thing somebody comes back to on Monday.
function mp_sync_sweep() {

	db("DELETE FROM marketplace_sync_queue
		WHERE (status = 'done') AND (updated_timestamp < '" . (time() - 86400) . "') LIMIT 5000");

	db("DELETE FROM marketplace_sync_queue
		WHERE (status = 'failed') AND (updated_timestamp < '" . (time() - 604800) . "') LIMIT 5000");

	// The repricer's log is kept 90 days.
	if (pg_schema_has('marketplace_price_log', 'at')) {

		db("DELETE FROM marketplace_price_log
			WHERE at < '" . (time() - MP_REPRICER_LOG_DAYS * 86400) . "' LIMIT 5000");

	}

}

/* ---------------------------------------------------------------- buybox */

// marketplace_price_state.buybox_ours: the bit set when other sellers sell
// the listing; the seven bits under it hold our place in the buybox order
// (1 is the buybox, capped at 127; 0 is no read).
define('MP_BUYBOX_OTHERS', 128);

// Seconds between two reads of one listing: hourly.
function mp_sync_buybox_interval() {

	return 3600;

}

// Calls per account in one pass. The job runs every five minutes, so this
// stays far under the service's 1000 calls a minute and reads up to 6000
// listings an account an hour.
function mp_sync_buybox_calls() {

	return 50;

}

// Barcodes per call: ten, the most Trendyol's service takes, or fewer for a
// connector that takes fewer.
function mp_sync_buybox_chunk($connector_size = 10) {

	return max(1, min(10, (int)$connector_size));

}

// buybox_ours for a rank and whether other sellers sell the listing.
function mp_buybox_ours_value($rank, $others) {

	$rank = (int)$rank;

	if ($rank < 1) {

		return 0;

	}

	return min($rank, MP_BUYBOX_OTHERS - 1) + (($others || $rank > 1) ? MP_BUYBOX_OTHERS : 0);

}

// The rank and other sellers kept in buybox_ours.
function mp_buybox_ours_read($value) {

	$value = (int)$value;

	return array(
		'rank'   => $value & (MP_BUYBOX_OTHERS - 1),
		'others' => ($value & MP_BUYBOX_OTHERS) !== 0
	);

}

// The listings of an account whose buybox is due: approved there (remote_id),
// sending (active), with a barcode, and on sale with stock here - what
// mp_product_row() sends a quantity over zero for. Read an hour ago or more,
// or never, the oldest first.
function mp_sync_buybox_due_sql($account_id, $now, $limit) {

	return "SELECT map.product_id, map.remote_code
		FROM marketplace_product_map AS map
		INNER JOIN products ON products.id = map.product_id
		LEFT JOIN marketplace_price_state AS state
			ON (state.account_id = map.account_id) AND (state.product_id = map.product_id)
		WHERE (map.account_id = '" . e((int)$account_id) . "')
		  AND (map.status = 'active')
		  AND (map.remote_id <> '')
		  AND (map.remote_code <> '')
		  AND (products.enabled = 1)
		  AND (products.out_of_stock = 0)
		  AND (products.inventory = 1)
		  AND (" . pg_stock_web_sql('products', 'channel') . " > 0)
		  AND (COALESCE(state.buybox_at, 0) <= '" . e((int)$now - mp_sync_buybox_interval()) . "')
		ORDER BY COALESCE(state.buybox_at, 0) ASC, map.id ASC
		LIMIT " . (int)$limit;

}

// The state columns of each listing asked about, product id => columns. A
// listing the marketplace did not answer, or whose barcode it refuses, keeps
// the read time with no rank and no price, so it waits an hour like the rest
// instead of being asked again on every pass.
function mp_sync_buybox_values($rows, $answer, $now) {

	$read = array();

	foreach ((isset($answer['buybox']) ? (array)$answer['buybox'] : array()) as $barcode => $row) {

		$read[mb_strtolower(trim((string)$barcode))] = $row;

	}

	$values = array();

	foreach ($rows as $row) {

		$key = mb_strtolower(trim((string)$row['remote_code']));

		$found = isset($read[$key]) ? $read[$key] : null;

		$values[(int)$row['product_id']] = array(
			'buybox_price' => $found ? max(0, (int)$found['price']) : 0,
			'buybox_ours'  => $found ? mp_buybox_ours_value($found['rank'], !empty($found['others'])) : 0,
			'buybox_at'    => (int)$now
		);

	}

	return $values;

}

// One statement writing the reads, or '' for none. Only the buybox columns:
// the strategy, the typed price and floor and the robot's columns stay as
// they are, and a listing with no row gets one with their defaults.
function mp_sync_buybox_state_sql($account_id, $values, $now) {

	if (!$values) {

		return '';

	}

	$rows = array();

	foreach ($values as $product_id => $columns) {

		$rows[] = "('" . e((int)$account_id) . "', '" . e((int)$product_id) . "', '"
			. e((int)$columns['buybox_price']) . "', '" . e((int)$columns['buybox_ours']) . "', '"
			. e((int)$columns['buybox_at']) . "', '" . e((int)$now) . "')";

	}

	return "INSERT INTO marketplace_price_state (account_id, product_id, buybox_price, buybox_ours, buybox_at, updated_at)
		VALUES " . implode(",\n\t\t", $rows) . "
		ON DUPLICATE KEY UPDATE buybox_price = VALUES(buybox_price), buybox_ours = VALUES(buybox_ours),
			buybox_at = VALUES(buybox_at), updated_at = VALUES(updated_at)";

}

// The hourly buybox read of every active account whose connector has one.
function mp_sync_buybox($deadline, &$summary) {

	// The robot would work a price out from half-converted figures.
	if (!pg_schema_has('marketplace_price_state', 'buybox_at') || pg_base_move_waits('erp')) {

		return;

	}

	foreach (mp_accounts('', 'active') as $account) {

		if (microtime(true) >= $deadline) {

			return;

		}

		if (!mp_can($account['provider'], 'buybox')) {

			continue;

		}

		mp_sync_buybox_account($account, $deadline, $summary);

	}

}

function mp_sync_buybox_account($account, $deadline, &$summary) {

	$account_id = (int)$account['id'];

	$chunk = mp_sync_buybox_chunk();

	$now = time();

	$rows = (array) db_items(mp_sync_buybox_due_sql($account_id, $now, $chunk * mp_sync_buybox_calls()));

	// The robot's figures over the whole pass, for its alert; $ok stays null
	// when no call was made, which neither counts nor clears a failure.
	$robot = array('changed' => 0, 'win' => 0, 'win_lost' => 0);

	$ok = null;

	foreach (array_chunk($rows, $chunk) as $batch) {

		if (microtime(true) >= $deadline) {

			break;

		}

		$result = mp_call($account['provider'], 'buybox', array($account, array_column($batch, 'remote_code')));

		if (!$result['ok']) {

			// Read again on a later pass; the listings keep their last read.
			mp_account_outcome($account_id, false, $result['error']);

			$ok = false;

			break;

		}

		$ok = true;

		$values = mp_sync_buybox_values($batch, $result['data'], time());

		$sql = mp_sync_buybox_state_sql($account_id, $values, time());

		if ($sql !== '' && db($sql) !== false) {

			$summary['buybox_read'] += count($batch);

			// The robot works right after the read, on what it just read.
			foreach (mp_repricer_run($account, $values, time()) as $key => $count) {

				$robot[$key] += $count;

			}

		}

	}

	$summary['repriced'] += $robot['changed'];

	mp_repricer_alerts($account, $ok, $robot);

}
