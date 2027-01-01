<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a skipped delivery leaves without access, read over an in-memory
 * SQLite database: each story is a customer with a subscription of a product
 * and the rights they hold; one JSON object is printed for
 * tests/subscription_skip_ends_test.php: story => what ends by kind, and how
 * many queries one and all of them asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('BASE_CURRENCY_CODE', 'USD');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, grant_private_access INTEGER, private_folder INTEGER, private_days INTEGER, membership_renewal INTEGER)");
$pdo->exec("CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_access_control_type TEXT)");
$pdo->exec("CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)");
$pdo->exec("CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_role INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, member_id TEXT, expiration_date TEXT)");
$pdo->exec("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, user_id INTEGER, product_id INTEGER, status TEXT, next_charge_at INTEGER, order_id INTEGER DEFAULT 0, order_item_id INTEGER DEFAULT 0, quantity INTEGER, created_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INTEGER, kind TEXT, order_id INTEGER, detail TEXT DEFAULT '', created_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, type TEXT DEFAULT '', contact_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, recurring_profile_id TEXT, recurring_profile_enabled INTEGER, recurring_number_of_payments INTEGER DEFAULT 0, recurring_start_date TEXT DEFAULT '')");

$queries = 0;

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function pg_schema_has($table, $column = '') { return true; }
function db_items($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

foreach (array('membership', 'subscriptions', 'subscription_renewal', 'subscription_skip', 'subscription_skip_ends') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

// Folder 20 lies in 10; 30 is open to everybody. Product 1 gives 20 for 30
// days, 2 membership days, 3 both, 4 neither, 5 the folder without an end,
// 6 the folder above, 7 an open folder.
$pdo->exec("INSERT INTO folder VALUES (10, 0, 'private'), (20, 10, 'private'), (30, 0, 'public')");
$pdo->exec("INSERT INTO products VALUES (1, 1, 20, 30, 0), (2, 0, 0, 0, 30), (3, 1, 20, 30, 30), (4, 0, 0, 0, 0), (5, 1, 20, 0, 0), (6, 1, 10, 30, 0), (7, 1, 30, 30, 0)");

$rows = array();

/**
 * One customer: what the subscription renews, the rights and the member, the
 * other subscriptions (product, status, next charge) and the row's own.
 */
function story($name, $product, array $acl, $member = null, array $others = array(), array $over = array(), $role = 3)
{
	global $pdo, $rows;

	$user = count($rows) + 1;
	$pdo->exec("INSERT INTO user VALUES ($user, $role, $user)");
	$pdo->exec("INSERT INTO contacts VALUES ($user, '" . (($member === null) ? '' : 'M' . $user) . "', '" . (string) $member . "')");

	foreach ($acl as $right) {
		$pdo->exec("INSERT INTO aclfolder VALUES ($user, " . $right[0] . ", " . $right[1] . ", '" . $right[2] . "')");
	}

	$row = array_merge(array(
		'id' => $user, 'user_id' => (string) $user, 'product_id' => (string) $product, 'status' => 'active', 'period' => 'monthly',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 10, 2097), 'retry_count' => '0', 'created_at' => (string) mktime(10, 0, 0, 1, 10, 2097),
		'skip_ship_to_id' => '5', 'recurring_start_date' => '', 'skip_last_kind' => 'renewed', 'skip_last_detail' => '', 'skip_charge_sent' => '0',
	), $over);
	$pdo->exec("INSERT INTO subscriptions (id, user_id, product_id, status, next_charge_at) VALUES ($user, $user, $product, '" . $row['status'] . "', " . $row['next_charge_at'] . ")");

	foreach ($others as $other) {
		$pdo->exec("INSERT INTO subscriptions (user_id, product_id, status, next_charge_at) VALUES ($user, " . $other[0] . ", '" . $other[1] . "', " . $other[2] . ")");
	}

	$rows[$name] = $row;
}

$pdo->exec("INSERT INTO subscriptions (id, user_id, product_id, status, next_charge_at) VALUES (1000, 999, 4, 'ended', 0)");
$skipped = array('next_charge_at' => (string) mktime(10, 0, 0, 4, 10, 2097), 'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-03-10 customer');
$day = function ($month, $day) { return mktime(10, 0, 0, $month, $day, 2097); };
$ends = array(array(20, 1, '2097-03-12'));

story('folder', 1, $ends);
story('membership', 2, array(), '2097-03-14');
story('both', 3, $ends, '2097-03-14');
story('to_the_charge_day', 3, array(array(20, 1, '2097-04-10')), '2097-04-10');
story('day_before_the_charge', 1, array(array(20, 1, '2097-04-09')));
story('gives_nothing', 4, $ends, '2097-03-14');
story('without_an_end', 5, array(array(20, 1, '0000-00-00')));
story('open_folder', 7, array(array(30, 1, '2097-03-12')));
story('no_right', 3, array(), null);
story('closed_right', 1, array(array(20, 0, '2097-03-12')));
story('lifetime_member', 2, array(), '0000-00-00');
story('bought_longer', 1, array(array(20, 1, '2097-08-01')));
story('longer_above', 1, array_merge($ends, array(array(10, 1, '0000-00-00'))));
story('later_above_not_enough', 1, array_merge($ends, array(array(10, 1, '2097-03-20'))));
story('edit_right', 1, array_merge($ends, array(array(10, 2, '0000-00-00'))));
story('staff', 3, $ends, '2097-03-14', array(), array(), 2);
story('other_renews_in_time', 1, $ends, null, array(array(1, 'active', $day(3, 12))));
story('other_above_renews_in_time', 1, $ends, null, array(array(6, 'active', $day(3, 1))));
story('other_renews_too_late', 1, $ends, null, array(array(1, 'active', $day(4, 1))));
story('other_paused', 1, $ends, null, array(array(1, 'paused', $day(3, 1))));
story('other_gives_membership', 1, $ends, null, array(array(2, 'active', $day(3, 1))));
story('other_member_in_time', 2, array(), '2097-03-14', array(array(3, 'active', $day(3, 14))));
story('gateway_profile', 1, $ends);
story('skipped', 3, $ends, '2097-03-14', array(), $skipped);
story('skipped_past_due', 1, $ends, null, array(), array('status' => 'past_due', 'retry_count' => '1') + $skipped);
story('skipped_held', 1, $ends, null, array(), array('next_charge_at' => '0') + $skipped);
story('skipped_cancelled', 1, $ends, null, array(), array('status' => 'cancelled') + $skipped);
story('not_skippable', 1, $ends, null, array(), array('skip_ship_to_id' => '0'));

/**
 * Makes the customer's subscription one that was changed: sold by an order with
 * the first product, charged with the others since.
 */
function changed($name, array $products)
{
	global $pdo, $rows;
	static $order = 100;

	foreach ($products as $index => $product) {
		$order++;
		$pdo->exec("INSERT INTO orders (id, user_id, status) VALUES ($order, " . $rows[$name]['user_id'] . ", 'complete')");
		$pdo->exec("INSERT INTO order_items (id, order_id, product_id, recurring_profile_id, recurring_profile_enabled) VALUES ($order, $order, $product, '', 0)");
		$pdo->exec(($index === 0)
			? "UPDATE subscriptions SET order_id = $order, order_item_id = $order, quantity = 1 WHERE id = " . $rows[$name]['id']
			: "INSERT INTO subscription_events (subscription_id, kind, order_id) VALUES (" . $rows[$name]['id'] . ", 'renewed', $order)");
	}
}

// Changed, and not charged with the new product yet.
story('changed_same_folder', 1, $ends);
changed('changed_same_folder', array(1));
story('changed_to_no_end', 5, $ends);
changed('changed_to_no_end', array(1));
story('changed_from_no_end', 1, array(array(20, 1, '0000-00-00')));
changed('changed_from_no_end', array(5));
story('changed_from_nothing', 3, array(array(20, 1, '2096-11-01')), '2096-11-01');
changed('changed_from_nothing', array(4));
story('changed_membership_stays', 3, array(array(20, 1, '2096-11-01')), '2097-03-14');
changed('changed_membership_stays', array(2));
story('changed_back', 3, $ends, '2097-03-14');
changed('changed_back', array(3, 4));
// Charged with it since: its own like any other.
story('changed_and_charged', 3, $ends, '2097-03-14');
changed('changed_and_charged', array(4, 3));


// Sold and charged without days: the day left out ends it. Not a right above
// it, a shorter one by the shop's hand, or what a skip has written already.
$no_end = array(array(20, 1, '0000-00-00'));
story('no_end_sold', 5, $no_end);
changed('no_end_sold', array(5, 5));
story('no_end_sold_again', 5, $no_end);
changed('no_end_sold_again', array(5));
story('no_end_above', 5, array_merge($no_end, array(array(10, 1, '0000-00-00'))));
changed('no_end_above', array(5));
story('no_end_shortened', 5, array(array(20, 1, '2097-03-01')));
changed('no_end_shortened', array(5));
story('no_end_skipped', 5, array(array(20, 1, '2097-03-10')), null, array(), $skipped);
changed('no_end_skipped', array(5));
story('no_end_skipped_by_hand', 5, $no_end, null, array(), $skipped);
changed('no_end_skipped_by_hand', array(5));

$user = $rows['gateway_profile']['user_id'];
$pdo->exec("INSERT INTO orders (id, user_id, status) VALUES (1, $user, 'complete')");
$pdo->exec("INSERT INTO order_items (id, order_id, product_id, recurring_profile_id, recurring_profile_enabled) VALUES (1, 1, 1, 'I-1', 1)");

/**
 * The charges and the resumes written of a customer's subscription: kind and day.
 */
function moved($name, array $events)
{
	global $pdo, $rows;

	foreach ($events as $event) {
		$pdo->exec("INSERT INTO subscription_events (subscription_id, kind, order_id, created_at) VALUES (" . $rows[$name]['id'] . ", '" . $event[0] . "', 0, " . $event[1] . ")");
	}
}

// Sold on 10 January for 31 days, paused on the 20th and resumed on 20 February
// or later: the charge of 10 February is left out.
$rows_skip = $rows;
$paused = array('status' => 'paused', 'next_charge_at' => (string) $day(2, 10), 'skip_last_kind' => '');
$resumed = array('skip_last_kind' => '');
$first = array(array(20, 1, '2097-02-10'));

story('resume', 3, $first, '2097-02-10', array(), $paused);
story('resume_sends_nothing', 1, $first, null, array(), array('skip_ship_to_id' => '0') + $paused);
story('resume_still_open', 1, array(array(20, 1, '2097-02-24')), null, array(), $paused);
story('resume_lasts', 1, array(array(20, 1, '2097-03-10')), null, array(), $paused);
story('resume_without_an_end', 5, array(array(20, 1, '0000-00-00')), null, array(), $paused);
story('resume_open_folder', 7, array(array(30, 1, '2097-02-10')), null, array(), $paused);
story('resume_other_in_time', 1, $first, null, array(array(1, 'active', $day(2, 10))), $paused);
// Charged on 10 February and paused: the date is still ahead, and the product's
// own days end before it with or without a pause.
story('resume_in_time', 1, array(array(20, 1, '2097-03-01')), null, array(), array('next_charge_at' => (string) $day(3, 10)) + $paused);
moved('resume_in_time', array(array('renewed', $day(2, 10))));
// Paid on a later try of its charge day.
story('resume_paid_late', 1, array(array(20, 1, '2097-03-01')), null, array(), array('next_charge_at' => (string) $day(3, 10)) + $paused);
moved('resume_paid_late', array(array('renewed', $day(2, 13))));
story('resume_held', 1, $first, null, array(), array('next_charge_at' => '0') + $paused);
// Skipped before the pause: that gap stands through the resume.
story('resume_skipped', 1, $first, null, array(), array('next_charge_at' => (string) $day(3, 10), 'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-10 customer') + $paused);
// Its first charge was to be on 1 February.
story('resume_later_start', 1, array(array(20, 1, '2097-02-09')), null, array(), array('next_charge_at' => (string) mktime(0, 0, 0, 2, 1, 2097), 'recurring_start_date' => '2097-02-01') + $paused);
story('resumed', 3, $first, '2097-02-10', array(), $resumed);
moved('resumed', array(array('status_active', $day(2, 20))));
story('resumed_past_due', 1, $first, null, array(), array('status' => 'past_due') + $resumed);
moved('resumed_past_due', array(array('status_active', $day(2, 20))));
story('resumed_in_time', 1, array(array(20, 1, '2097-03-01')), null, array(), $resumed);
moved('resumed_in_time', array(array('status_active', $day(2, 1)), array('renewed', $day(2, 10)), array('status_active', $day(2, 20))));
story('resumed_and_charged', 1, array(array(20, 1, '2097-04-01')), null, array(), array('next_charge_at' => (string) $day(4, 10)) + $resumed);
moved('resumed_and_charged', array(array('status_active', $day(2, 20)), array('renewed', $day(3, 10))));
story('never_paused', 1, $first, null, array(), $resumed);
story('resumed_skipped', 1, $first, null, array(), $skipped);
moved('resumed_skipped', array(array('status_active', $day(2, 20))));
story('resumed_cancelled', 1, $first, null, array(), array('status' => 'cancelled') + $resumed);
moved('resumed_cancelled', array(array('status_active', $day(2, 20))));
$rows_resume = array_diff_key($rows, $rows_skip);
$rows = $rows_skip;

$now = mktime(11, 0, 0, 2, 20, 2097);
$resume = array('asked' => array());

foreach (array('one' => array($rows_resume['resume']), 'all' => array_values($rows_resume)) as $many => $of) {
	$queries = 0;
	$found = pg_subscription_resume_ends($of, $now);
	$resume['asked'][$many] = $queries;
}

foreach ($rows_resume as $name => $row) {
	$resume['stories'][$name] = $found[$row['id']] ?? array();
}

$now = mktime(9, 0, 0, 2, 20, 2097);
$queries = 0;
$one = pg_subscription_skip_ends(array($rows['both'], $rows['no_end_sold']), $now);
$asked = array('one' => $queries);
$queries = 0;
$all = pg_subscription_skip_ends(array_values($rows), $now);
$asked['all'] = $queries;
$queries = 0;
pg_subscription_skip_ends(array($rows['not_skippable']), $now);
$asked['none'] = $queries;

// Two of one customer, on the same day: one goes on renewing while only the
// other is skipped, and neither does when both are.
$rows['twice'] = array('id' => 2000) + $rows['folder'];
$pdo->exec("INSERT INTO subscriptions (id, user_id, product_id, status, next_charge_at) VALUES (2000, " . $rows['folder']['user_id'] . ", 1, 'active', " . $rows['folder']['next_charge_at'] . ")");
$two = array($rows['folder'], $rows['twice']);
$pair = array(pg_subscription_skip_ends($two, $now), pg_subscription_skip_ends($two, $now, true));
unset($rows['twice']);

$result = array();

foreach ($rows as $name => $row) {
	$result[$name] = $all[$row['id']] ?? array();
}

echo json_encode(array('stories' => $result, 'alone' => $one[$rows['both']['id']] ?? array(), 'pair' => $pair, 'asked' => $asked, 'resume' => $resume));
