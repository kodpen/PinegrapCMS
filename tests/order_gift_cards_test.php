<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The gift cards of an open order for a checkout without a page
 * (includes/fn/order_gift_cards.php): the balance they have now, and the
 * cards that can not pay any more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_gift_cards.php');

function test_order_gift_cards_plan_reads_every_card_again()
{
	$applied = array();

	foreach (array(1 => 10, 2 => 10, 3 => 11, 4 => 12, 5 => 13, 6 => 14, 7 => 15, 8 => 16, 9 => 99) as $id => $card) {
		$applied[] = array('id' => $id, 'gift_card_id' => $card, 'code' => 'C' . $card, 'old_balance' => 1000, 'givex' => 0);
	}

	$applied[] = array('id' => 10, 'gift_card_id' => 0, 'code' => 'G', 'old_balance' => 1000, 'givex' => 1);
	$card = function ($id, $balance, $expires = '0000-00-00', $user_id = 0) {
		return array('id' => $id, 'balance' => $balance, 'expiration_date' => $expires, 'user_id' => $user_id);
	};
	$cards = array($card(10, 300), $card(11, 1000), $card(12, 0), $card(13, 1000, '2026-12-27'), $card(14, 1000, '2026-12-28'), $card(15, 1000, '', 5), $card(16, 700, '', 6));

	pg_assert_same(array(
		'remove'  => array(2 => '', 4 => 'empty', 5 => 'expired', 7 => 'gone', 9 => 'gone'),
		'refresh' => array(1 => 300, 8 => 700),
	), pg_order_gift_cards_plan($applied, $cards, 6, '2026-12-28'), 'a card valid today stays, a Givex card is its service\'s, a repeat goes unsaid');
}

function _order_gift_cards_run($on, $rate)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("ECOMMERCE_GIFT_CARD", ' . var_export($on, true) . ');
		require $pg_dir . "/../tests/helpers/sqlite.php";
		$pdo = pg_test_sqlite();
		$pdo->exec("CREATE TABLE applied_gift_cards (id INT, order_id INT, gift_card_id INT, code TEXT, old_balance INT, givex INT)");
		$pdo->exec("CREATE TABLE gift_cards (id INT, balance INT, expiration_date TEXT, user_id INT)");
		$pdo->exec("INSERT INTO applied_gift_cards VALUES (1, 5, 10, \'AAAA1111\', 1000, 0), (2, 5, 11, \'BBBB2222\', 1000, 0), (3, 6, 10, \'AAAA1111\', 1000, 0)");
		$pdo->exec("INSERT INTO gift_cards VALUES (10, 400, \'0000-00-00\', 0), (11, 0, \'0000-00-00\', 0)");
		function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_q($sql, $params) { global $pdo; return $pdo->prepare($sql)->execute($params); }
		function pg_db_not_keeping($work) { return $work(); }
		function pg_order_card_rate_for($order_id) { return ' . var_export($rate, true) . '; }
		function pg_credit_owner_select_sql() { return ", user_id"; }
		function pg_credit_checkout_user() { return 0; }
		function pg_credit_card_usable_by($owner, $customer) { return (int) $owner === 0; }
		function pg_gift_card_applied_repeats($rows) { return array(); }
		function protect_gift_card_code($code) { return "***" . substr($code, -4); }
		function h($text) { return $text; }
		function lang($text) { return is_array($text) ? $text["vars"][0] : "rate"; }
		require $pg_dir . "/includes/fn/order_gift_cards.php";
		echo json_encode(array(pg_order_gift_cards_refresh(5), array_map("intval", array_column(db_items("SELECT id, old_balance FROM applied_gift_cards"), "old_balance", "id"))));');
}

function test_order_gift_cards_refresh_writes_what_the_cards_hold_now()
{
	pg_assert_same(array(array('***2222'), array(1 => 400, 3 => 1000)), _order_gift_cards_run(true, 1.0), 'another order\'s row is its own');
	pg_assert_same(array(array('rate'), array(3 => 1000)), _order_gift_cards_run(true, null), 'no rate, no card');
	pg_assert_same(array(array(), array(3 => 1000)), _order_gift_cards_run(false, 1.0), 'a shop that takes none');
}

function test_storefront_checkout_reads_the_cards_before_its_totals()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php');
	$state = substr($source, (int) strpos($source, 'function api_storefront_checkout_state('));
	$cards = strpos($state, 'pg_order_gift_cards_refresh($order_id)');

	pg_assert_true($cards !== false, 'the cards are read again');
	pg_assert_true($cards > strpos($state, 'pg_credit_checkout_sync('), 'after the store credit was put on');
	pg_assert_true($cards < strpos($state, 'api_storefront_checkout_totals_present('), 'before the total');
}
