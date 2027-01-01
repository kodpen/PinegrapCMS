<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subscriptions named before a product is bought again
 * (pg_subscription_running_names()): one changed to another product still
 * counts for the product it was sold or charged with, as that order would
 * start a second subscription beside it.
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

// Customer 7: subscription 1 sold as product 1, charged as 2, now 3. Customer
// 8: one of product 1 that ended and one of 4, which is sold once by now.
function test_subscription_running_names_follow_a_change()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = pg_test_php_run('
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (array(
	"CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, recurring INTEGER)",
	"CREATE TABLE subscriptions (id INTEGER, user_id INTEGER, product_id INTEGER, order_item_id INTEGER, status TEXT)",
	"CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER)",
	"CREATE TABLE subscription_events (subscription_id INTEGER, kind TEXT, order_id INTEGER)",
	"INSERT INTO products VALUES (1, \'P1\', \'Basic\', 1), (2, \'P2\', \'Full\', 1), (3, \'P3\', \'\', 1), (4, \'P4\', \'Once\', 0), (5, \'P5\', \'Other\', 1)",
	"INSERT INTO order_items VALUES (11, 1, 1), (12, 1, 5), (21, 2, 2), (31, 3, 4)",
	"INSERT INTO subscriptions VALUES (1, 7, 3, 11, \'paused\'), (2, 8, 1, 11, \'ended\'), (3, 8, 4, 31, \'active\')",
	"INSERT INTO subscription_events VALUES (1, \'created\', 1), (1, \'renewed\', 2), (1, \'renewed\', 0)",
) as $sql) {
	$pdo->exec($sql);
}
function pg_subscriptions_ready() { return true; }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
' . pg_test_function_source('pg_subscription_running_names') . '
echo json_encode(array_map(function ($asked) { return pg_subscription_running_names($asked[0], $asked[1]); }, array(
	"now" => array(7, array(3)), "sold" => array(7, array(1)), "charged" => array(7, array(2)), "all" => array(7, array(1, 2, 3)),
	"beside" => array(7, array(5)), "other" => array(9, array(1)), "ended" => array(8, array(1)), "once" => array(8, array(4)),
)));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'now'     => array('P3'),
		'sold'    => array('P3'),
		'charged' => array('P3'),
		'all'     => array('P3'),
		'beside'  => array(),
		'other'   => array(),
		'ended'   => array(),
		'once'    => array(),
	), $run);
}
