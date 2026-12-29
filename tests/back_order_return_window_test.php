<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the return period of goods sold on back order and not in the shop
 * yet (pg_pack_back_order_wait(), pg_return_delivery_state()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

function test_back_order_wait_of_an_address()
{
    $here = array('units' => 2, 'waits' => 0, 'preorder' => '');
    $back = array('units' => 1, 'waits' => 1, 'preorder' => '');
    $some = array('units' => 3, 'waits' => 1, 'preorder' => '');
    $advance = array('units' => 1, 'waits' => 1, 'preorder' => '2027-02-10');

    pg_assert_same(array('waits' => false, 'all' => false), pg_pack_back_order_wait(array()), 'nothing is known: nothing waits');
    pg_assert_same(array('waits' => false, 'all' => false), pg_pack_back_order_wait(array($here)), 'goods from stock');
    pg_assert_same(array('waits' => true, 'all' => true), pg_pack_back_order_wait(array($back)), 'the one book is not in');
    pg_assert_same(array('waits' => true, 'all' => false), pg_pack_back_order_wait(array($here, $back)), 'the other book is here');
    pg_assert_same(array('waits' => true, 'all' => false), pg_pack_back_order_wait(array($some)), 'a part of the line is here');
    pg_assert_same(array('waits' => false, 'all' => false), pg_pack_back_order_wait(array($advance)), 'a pre-order has its own day');
    pg_assert_same(array('waits' => true, 'all' => true), pg_pack_back_order_wait(array($advance, $back)), 'neither is in');
}

function test_back_order_keeps_the_return_period_open()
{
    $planned = array('delivered' => '', 'ship_date' => '2026-11-14', 'delivery_date' => '2026-11-17');

    pg_assert_false(pg_return_window($planned, '2026-12-29')['open'], 'by the days planned at the sale the period is over');
    pg_assert_true(pg_return_window(pg_return_dates_part_sent($planned, '2026-12-29'), '2026-12-29')['open'], 'the book has not come: it is open');
    pg_assert_false(pg_return_goods_left(false, 0, '', '2026-12-29'), 'and nothing has left the shop');

    $source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
    $start = strpos($source, 'function pg_return_delivery_state(');
    $body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

    pg_assert_contains('pg_pack_back_order_wait(pg_pack_line_states(array($ship_to_id)))', $body, 'the delivery asks for its back orders');
    pg_assert_contains("|| \$back['waits'])", $body, 'they move the estimate');
    pg_assert_contains("\$not_out['all'] || \$back['all'];", $body, 'and an address with nothing else has sent nothing');
}
