<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the wait before unpaid bank transfer orders are cancelled after
 * the general job stood still (includes/fn/transfer_cancel_wait.php): when a
 * run may cancel, what is kept between runs, the sentence and the link the
 * team gets, and where job.php and System Status ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_transfer_cancel_wait_short_gap_cancels_at_once()
{
	$now = 1800000000;

	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now - 300, $now, 0), 'five minutes');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now - 23 * 3600, $now, 0), '23 hours');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now - 86400, $now, 0), 'a job run once a day');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide(0, $now, 0), 'no run is known');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now + 500, $now, 0), 'a clock that was ahead');
}

function test_transfer_cancel_wait_long_gap_waits_a_day()
{
	$now = 1800000000;
	$until = $now + 86400;

	pg_assert_same(array('cancel' => false, 'until' => $until), pg_transfer_cancel_decide($now - 25 * 3600, $now, 0), '25 hours');
	pg_assert_same(array('cancel' => false, 'until' => $until), pg_transfer_cancel_decide($now, $now + 300, $until), 'the next run skips');
	pg_assert_same(array('cancel' => false, 'until' => $until), pg_transfer_cancel_decide($until - 300, $until - 1, $until), 'the last second of the wait');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($until - 300, $until, $until), 'the wait is over');
}

// A job run once a day starts some seconds late or early. Late, it must not
// open a wait every day, or no order would ever be cancelled; early, it must
// not leave a wait that is all but over to the day after.
function test_transfer_cancel_wait_job_run_once_a_day()
{
	$now = 1800000000;

	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now - 86400 - 40, $now, 0), 'some seconds late');
	pg_assert_same(array('cancel' => true, 'until' => 0), pg_transfer_cancel_decide($now - 86400 - 1800, $now, 0), 'half an hour late');
	pg_assert_same(array('cancel' => false, 'until' => $now + 86400), pg_transfer_cancel_decide($now - 86400 - 1801, $now, 0), 'later than that is a gap');

	$opened = pg_transfer_cancel_step(array(), $now - 3 * 86400, $now);
	pg_assert_same(false, $opened['cancel']);

	// The run that opened the wait reached its end a minute later.
	$next = $now + 86400 - 20;
	$step = pg_transfer_cancel_step($opened['state'], $now + 60, $next);
	pg_assert_same(true, $step['cancel'], 'the next daily run, some seconds early');
	pg_assert_same(0, $step['state']['until']);

	// A job that runs every few minutes keeps to the time the team was told.
	pg_assert_same(false, pg_transfer_cancel_decide($next - 300, $next, $now + 86400)['cancel'], 'every five minutes');
	pg_assert_same(false, pg_transfer_cancel_decide($now + 60, $now + 86400 - 1801, $now + 86400)['cancel'], 'more than half an hour early');
}

function test_transfer_cancel_wait_second_gap_starts_again()
{
	$now = 1800000000;
	$until = $now + 86400;

	// The job ran an hour into the wait and then stood still for 30 hours.
	$back = $now + 31 * 3600;
	pg_assert_same(array('cancel' => false, 'until' => $back + 86400), pg_transfer_cancel_decide($now + 3600, $back, $until), 'past the first wait');

	// A wait kept longer than a day away, and a new gap inside it.
	pg_assert_same(array('cancel' => false, 'until' => $back + 86400), pg_transfer_cancel_decide($now + 3600, $back, $back + 100), 'within the wait');
}

// A job that never reaches its end leaves the old completed run in place;
// the run that opened the wait is remembered, or every tick would open it
// anew and no order would be cancelled again.
function test_transfer_cancel_wait_job_that_never_finishes()
{
	$now = 1800000000;
	$finished = $now - 90000;

	$first = pg_transfer_cancel_step(array(), $finished, $now);
	pg_assert_same(false, $first['cancel']);
	pg_assert_same(array('until' => $now + 86400, 'seen' => $now, 'told' => 0), $first['state']);

	$state = $first['state'];

	for ($at = $now + 3600; $at < $now + 86400; $at += 3600) {
		$step = pg_transfer_cancel_step($state, $finished, $at);
		pg_assert_same(false, $step['cancel']);
		pg_assert_same($now + 86400, $step['state']['until'], 'the end does not move');
		$state = $step['state'];
	}

	pg_assert_true(pg_transfer_cancel_step($state, $finished, $now + 86400)['cancel'], 'the wait ends all the same');
}

function test_transfer_cancel_wait_state_between_runs()
{
	$now = 1800000000;

	$step = pg_transfer_cancel_step(array(), $now - 300, $now);
	pg_assert_same(array('cancel' => true, 'state' => array('until' => 0, 'seen' => 0, 'told' => 0)), $step, 'a job in order keeps nothing');

	$told = array('until' => $now + 1000, 'seen' => $now - 85400, 'told' => 1);
	pg_assert_same($told, pg_transfer_cancel_step($told, $now - 300, $now)['state'], 'the wait keeps that the team was told');
	pg_assert_same(0, pg_transfer_cancel_step($told, $now - 90000, $now + 90000)['state']['told'], 'a new wait is announced again');

	pg_assert_same($told, pg_transfer_cancel_state_parse(pg_transfer_cancel_state_text($told)), 'there and back');

	foreach (array('', 'x', '[]', '{"until":"a"}', '{"until":-5}') as $text) {
		pg_assert_same(array('until' => 0, 'seen' => 0, 'told' => 0), pg_transfer_cancel_state_parse($text), $text);
	}
}

function test_transfer_cancel_wait_link_shows_the_oldest_order()
{
	$now = mktime(12, 0, 0, 12, 22, 2026);

	pg_assert_same('view_orders.php?reset=true&status=awaiting_transfer', pg_transfer_cancel_orders_url($now - 86400, $now), 'inside the default month');
	pg_assert_same('view_orders.php?reset=true&status=awaiting_transfer', pg_transfer_cancel_orders_url(0, $now), 'no order');
	pg_assert_same('view_orders.php?reset=true&status=awaiting_transfer&start_month=09&start_day=05&start_year=2026', pg_transfer_cancel_orders_url(mktime(8, 0, 0, 9, 5, 2026), $now), 'an older order starts the period');
}

function test_transfer_cancel_wait_counts_what_the_sweep_would_cancel()
{
	$sql = pg_transfer_cancel_count_sql("SELECT orders.id, orders.order_number FROM orders WHERE (paid_at = 0) LIMIT 50");

	pg_assert_contains('COUNT(*) AS n', $sql);
	pg_assert_contains('MIN(orders.order_date) AS oldest', $sql);

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, paid_at INTEGER, order_date INTEGER)");
	$pdo->exec("INSERT INTO orders VALUES (1, 1001, 0, 3000), (2, 1002, 0, 2000), (3, 1003, 9, 1000)");
	$row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);

	pg_assert_same(2, (int) $row['n']);
	pg_assert_same(2000, (int) $row['oldest']);
}

function test_transfer_cancel_wait_is_asked_before_the_sweep()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$start = (int) strpos($job, "pg_job_part('offline_payment_cancel')");
	$part = substr($job, $start, (int) strpos($job, "pg_job_part('unpublish_events')") - $start);
	$asked = strpos($part, 'pg_transfer_cancel_may_run(');

	pg_assert_true($asked !== false, 'the part asks');
	pg_assert_true($asked < strpos($part, 'pg_offline_payment_cancel_sql('), 'before it reads the orders');
	pg_assert_true($asked > strpos($part, 'ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS > 0'), 'only with the setting on');
	pg_assert_true(strpos($job, "pg_cron_ran('job')") > $start, 'the completed run is stamped after the part');
	pg_assert_contains("'job'", pg_test_function_source('pg_transfer_cancel_may_run'), 'the general job\'s own completed run');
}

// The bell row keeps figures, so each reader gets the sentence in their own
// language; it is for whoever may manage orders, below manager too.
function test_transfer_cancel_wait_bell_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$until = 1800086400;
	$row = pg_transfer_cancel_notice(array('count' => 7, 'until' => $until, 'oldest' => 1790000000));

	pg_assert_same('transfer_cancel_wait', $row['action']);
	pg_assert_same('warning', $row['type']);
	pg_assert_same(array('7', (string) $until, 1790000000), array($row['title'], $row['order_total'], $row['form_id']));

	$display = pg_notification_display($row);
	pg_assert_same(h(pg_transfer_cancel_wait_text(7, $until)), $display['description']);
	pg_assert_same('transfer_cancel_wait', $display['action']);
	pg_assert_same(pg_transfer_cancel_orders_url(1790000000, time()), $display['url']);
	pg_assert_same('shop', pg_notification_module('transfer_cancel_wait'));

	$visible = pg_test_function_source('pg_notification_visible');
	$branch = substr($visible, (int) strpos($visible, "\$action == 'transfer_cancel_wait'"));
	pg_assert_contains("\$rights['manage_ecommerce']", $branch, 'the order right, not the role');
	pg_assert_contains("\$rights['orders_read']", $branch, 'an application needs orders:read');

	$rights = array('id' => 5, 'role' => 3, 'manage_ecommerce' => true);
	pg_assert_same(false, pg_notification_visible($row, array('manage_ecommerce' => false) + $rights), 'without the order right');
	pg_assert_same(false, pg_notification_visible($row, array('orders_read' => false) + $rights), 'without orders:read');
	pg_assert_same(defined('ECOMMERCE') && (ECOMMERCE === true), pg_notification_visible($row, $rights), 'a user with the order right, while the shop is on');
}

function test_transfer_cancel_wait_team_is_told_once()
{
	$tell = pg_test_function_source('pg_transfer_cancel_tell');

	pg_assert_true(strpos($tell, 'pg_config_text_claim(') < strpos($tell, 'create_notification('), 'one of two runs claims the notice, then writes it');
	pg_assert_contains("\$state['told']", $tell);
	pg_assert_contains('pg_transfer_cancel_tell(', pg_test_function_source('pg_transfer_cancel_may_run'));
}

function test_transfer_cancel_wait_stands_in_system_status()
{
	$source = pg_test_function_source('get_system_status_checks');

	pg_assert_contains('pg_transfer_cancel_waiting(', $source);
	pg_assert_contains("'Unpaid Transfers'", $source);
}

// Orders placed before the store recorded its first payment carry paid_at 0
// for "not known": the column came with 2026.4.4 and nothing filled it. The
// job cancelled orders of 2015 that were paid and sent long ago.
function test_transfer_cancel_limit_leaves_old_orders_alone()
{
	$limit = 1770000000;

	pg_assert_same(false, pg_transfer_cancel_may_touch(1430000000, $limit), 'an order of 2015');
	pg_assert_same(false, pg_transfer_cancel_may_touch($limit - 1, $limit), 'the second before the limit');
	pg_assert_same(true, pg_transfer_cancel_may_touch($limit, $limit), 'the order whose payment was the first recorded');
	pg_assert_same(true, pg_transfer_cancel_may_touch($limit + 86400, $limit), 'a later order');
	pg_assert_same(false, pg_transfer_cancel_may_touch($limit + 86400, 0), 'no limit is known: nobody is cancelled');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = transfer_cancel_limit_test_orders();
	$ids = function ($facts) use ($pdo) {
		return array_map('intval', $pdo->query(pg_offline_payment_cancel_sql(1790000000, false, 50, false, $facts))->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(3), $ids(array('limit' => $limit)), 'unpaid of 2015: left alone; unpaid after the limit: cancelled');
	pg_assert_same(array(), $ids(array('limit' => $limit, 'order_id' => 1)), 'asked again before its cancellation');
	pg_assert_same(array(), $ids(array('limit' => 0)), 'no limit is known');
}

// Orders 1 (2015, unpaid), 2 (a marketplace order, its paid_at is its order
// date), 3 (unpaid, new), 4 (the first recorded payment), 5 and 6 (of 2016
// and 2017, cancelled by the job), 7 (of 2016, cancelled by hand),
// 8 (a counter sale paid at the till).
function transfer_cancel_limit_test_orders()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, type TEXT, payment_method TEXT, paid_at INTEGER, status TEXT, order_date INTEGER, erp_invoice_id INTEGER, total INTEGER, cancellation_reason TEXT)");
	$pdo->exec("CREATE TABLE shipping_tracking_numbers (order_id INTEGER, number TEXT)");
	$pdo->exec("CREATE TABLE order_items (order_id INTEGER, shipped_quantity INTEGER)");
	$pdo->exec("INSERT INTO orders VALUES
		(1, 101, '', 'Offline Payment', 0, 'complete', 1430000000, 0, 9900, ''),
		(2, 102, 'marketplace', '', 1700000000, 'complete', 1700000000, 0, 9900, ''),
		(3, 103, '', 'Offline Payment', 0, 'complete', 1780000000, 0, 9900, ''),
		(4, 104, NULL, 'Credit/Debit Card', 1770000000, 'complete', 1770000000, 0, 9900, ''),
		(5, 105, '', 'Offline Payment', 0, 'cancelled', 1460000000, 0, 9900, 'Cancelled automatically: bank transfer not received within 7 days.'),
		(6, 106, '', 'Offline Payment', 0, 'cancelled', 1490000000, 0, 9900, 'Otomatik iptal: havale 14 gün içinde alınmadı.'),
		(7, 107, '', 'Offline Payment', 0, 'cancelled', 1470000000, 0, 9900, 'The customer asked for it'),
		(8, 108, 'local', '', 1760000000, 'complete', 1760000000, 0, 9900, '')");

	return $pdo;
}

function test_transfer_cancel_limit_is_the_first_recorded_payment()
{
	pg_assert_same(1770000000, pg_transfer_cancel_limit_pick('1770000000', 1800000000));
	pg_assert_same(1800000000, pg_transfer_cancel_limit_pick(null, 1800000000), 'no recorded payment: this moment');
	pg_assert_same(1800000000, pg_transfer_cancel_limit_pick('0', 1800000000));

	if (extension_loaded('pdo_sqlite')) {
		pg_assert_same(1770000000, (int) transfer_cancel_limit_test_orders()->query(pg_transfer_cancel_first_payment_sql())->fetchColumn(), 'a marketplace order, written with its own date, does not count, nor does a counter sale paid at the till');
	}
}

// A site of a new installation has recorded its payments since its first day.
// The first run of the general job may come after the first transfer was
// marked: the orders placed before that mark still wait for their money.
function test_transfer_cancel_limit_of_a_new_store_is_its_installation()
{
	$installed = 1770000000;

	pg_assert_same($installed, pg_transfer_cancel_limit_pick('1770500000', 1800000000, $installed), 'a payment recorded later leaves no order of the store out');
	pg_assert_same($installed, pg_transfer_cancel_limit_pick(null, 1800000000, $installed), 'nor does a scheduled task set up late');
	pg_assert_same($installed, pg_transfer_cancel_limit_pick('1500000000', 1800000000, $installed), 'orders brought from another shop stay left alone');
	pg_assert_same(1770500000, pg_transfer_cancel_limit_pick('1770500000', 1800000000, 0), 'a store that was upgraded keeps its first recorded payment');
	pg_assert_true(pg_transfer_cancel_may_touch(1770400000, pg_transfer_cancel_limit_pick('1770500000', 1800000000, $installed)));
	pg_assert_contains('pg_config_text(pg_session_new_installation_name())', pg_test_function_source('pg_transfer_cancel_installed'), 'the installation is read from its own row');
	pg_assert_contains('pg_transfer_cancel_installed()', pg_test_function_source('pg_transfer_cancel_limit_find'));
}

// The first run of all, ten days after the installation, cancels nobody at
// once: the transfers of those days may not have been entered yet.
function test_transfer_cancel_wait_first_run_of_a_new_store()
{
	$installed = 1770000000;
	$first = $installed + 10 * 86400;
	$state = array('until' => 0, 'seen' => 0, 'told' => 0);

	$step = pg_transfer_cancel_step($state, pg_transfer_cancel_run_before(0, $installed), $first);
	pg_assert_false($step['cancel']);
	pg_assert_same($first + PG_TRANSFER_CANCEL_WAIT, $step['state']['until']);

	pg_assert_true(pg_transfer_cancel_step($state, pg_transfer_cancel_run_before(0, $installed), $installed + 600)['cancel'], 'a scheduled task set up at once waits for nothing');
	pg_assert_true(pg_transfer_cancel_step($state, pg_transfer_cancel_run_before(0, 0), $first)['cancel'], 'an upgraded store without a known run is as before');
	pg_assert_same(1770500000, pg_transfer_cancel_run_before('1770500000', $installed));
	pg_assert_contains('pg_transfer_cancel_run_before(', pg_test_function_source('pg_transfer_cancel_may_run'));
}

// Found once and stored: a later run reads the row, whatever was paid since.
function test_transfer_cancel_limit_is_stored_once_before_the_sweep()
{
	$find = pg_test_function_source('pg_transfer_cancel_limit_find');
	$read = strpos($find, 'pg_transfer_cancel_limit()');

	pg_assert_true(($read !== false) && ($read < strpos($find, 'pg_transfer_cancel_first_payment_sql(')), 'a stored limit is not looked for again');
	pg_assert_contains("pg_config_text_claim(PG_TRANSFER_CANCEL_LIMIT, '',", $find, 'only a missing row is written');
	pg_assert_true(strpos($find, 'pg_config_text_claim(') < strpos($find, 'create_notification('), 'the run that wrote it tells the team');

	$job = file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$start = strpos($job, "pg_job_part('offline_payment_cancel')");
	$part = substr($job, $start, strpos($job, "pg_job_part('unpublish_events')") - $start);
	$found = strpos($part, 'pg_transfer_cancel_limit_find(');

	pg_assert_true(($found !== false) && ($found < strpos($part, 'pg_transfer_cancel_may_run(')), 'before the wait counts its orders');
	pg_assert_contains("'limit' =>", $part, 'the sweep keeps to it');
	pg_assert_contains("'limit' =>", pg_test_function_source('pg_transfer_cancel_waiting'), 'and so does what the team reads during a wait');
}

// The orders the job cancelled before the limit was known, by its own
// sentence in any language of the software; nothing is taken back.
function test_transfer_cancel_limit_counts_what_was_cancelled_before()
{
	$patterns = pg_transfer_cancel_reason_patterns(array(
		'Cancelled automatically: bank transfer not received within {var:1} days.',
		'Otomatik iptal: havale {var:1} gün içinde alınmadı.',
		'100%_{var:1}',
		'',
	));

	pg_assert_same(array(
		'Cancelled automatically: bank transfer not received within % days.',
		'Otomatik iptal: havale % gün içinde alınmadı.',
		'100|%|_%',
	), $patterns);
	pg_assert_same(true, in_array('Otomatik iptal: havale % gün içinde alınmadı.', pg_transfer_cancel_reason_patterns(pg_transfer_cancel_reason_texts()), true), 'the languages the software comes with');

	if (extension_loaded('pdo_sqlite')) {
		list($sql, $params) = pg_transfer_cancel_before_limit_query(1770000000, $patterns);
		$statement = transfer_cancel_limit_test_orders()->prepare($sql);
		$statement->execute($params);

		pg_assert_same(array(2, 1460000000, 1490000000), array_map('intval', $statement->fetch(PDO::FETCH_NUM)), 'how many, the oldest and the newest order date');
	}

	pg_assert_same(null, pg_transfer_cancel_before_limit_query(1770000000, array()));
}

function test_transfer_cancel_limit_bell_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = pg_transfer_cancel_old_notice(array('count' => 2, 'oldest' => 1460000000, 'newest' => 1490000000));

	pg_assert_same(array('transfer_cancel_old', 'warning', '2', 1460000000, '1490000000'), array($row['action'], $row['type'], $row['title'], $row['form_id'], $row['order_total']));

	$display = pg_notification_display($row);
	pg_assert_same(h(pg_transfer_cancel_old_text(2, 1460000000, 1490000000)), $display['description']);
	pg_assert_contains('status=cancelled', $display['url']);
	pg_assert_contains('start_year=2016', $display['url']);
	pg_assert_contains('stop_year=2017', $display['url']);
	pg_assert_same('shop', pg_notification_module('transfer_cancel_old'));

	$rights = array('id' => 5, 'role' => 3, 'manage_ecommerce' => true);
	pg_assert_same(false, pg_notification_visible($row, array('manage_ecommerce' => false) + $rights), 'without the order right');
	pg_assert_same(false, pg_notification_visible($row, array('orders_read' => false) + $rights), 'without orders:read');
}
