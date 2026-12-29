<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Content moves card
 * (includes/dashboard/v2/cards/moves.php, its renderer in
 * assets/js/pg_dash_cards_visitors.js): the rule of a move and its edges,
 * "New", the order of the two lists, the query's days and hours, the row
 * and the card's entry. The reads need the database and are not run here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/gallery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_periods.php');

function test_content_move_needs_a_quarter_and_ten_views()
{
	pg_assert_same(array('kind' => 'rising', 'percent' => 25), pg_content_move(50, 40), 'exactly 25 % and 10 views');
	pg_assert_same(null, pg_content_move(49, 40), '9 views');
	pg_assert_same(array('kind' => 'falling', 'percent' => 25), pg_content_move(30, 40), 'the same down');
	pg_assert_same(null, pg_content_move(1249, 1000), '24.9 %, though it reads 25');
	pg_assert_same(null, pg_content_move(751, 1000), '24.9 % down');
	pg_assert_same(array('kind' => 'rising', 'percent' => 48), pg_content_move(1257, 849));
	pg_assert_same(array('kind' => 'falling', 'percent' => 100), pg_content_move(0, 20), 'nobody any more');
}

function test_content_move_leaves_out_few_earlier_views()
{
	pg_assert_same(null, pg_content_move(500, 19), 'under 20 before');
	pg_assert_same(array('kind' => 'rising', 'percent' => 50), pg_content_move(30, 20), '20 before');
	pg_assert_same(null, pg_content_move(0, 19), 'nor does it fall');
	pg_assert_same(null, pg_content_move(0, 0));
}

function test_content_move_new_record()
{
	pg_assert_same(array('kind' => 'new', 'percent' => 0), pg_content_move(10, 0, true), 'new with ten views');
	pg_assert_same(null, pg_content_move(9, 0, true), 'a new one needs ten views too');
	pg_assert_same(array('kind' => 'new', 'percent' => 0), pg_content_move(500, 19, true));
	pg_assert_same('falling', pg_content_move(5, 40, true)['kind'], 'a new one can only fall as any other');

	pg_assert_true(pg_content_move_is_new(1000, 1000, 2000), 'the first moment');
	pg_assert_false(pg_content_move_is_new(999, 1000, 2000), 'before');
	pg_assert_false(pg_content_move_is_new(2000, 1000, 2000), 'not published yet');
	pg_assert_false(pg_content_move_is_new(0, 0, 2000), 'a date not known');
}

function test_content_moves_pick_order_and_limit()
{
	$row = function ($type, $id, $now, $before, $is_new = false) {
		return array('type' => $type, 'id' => $id, 'now' => $now, 'before' => $before, 'is_new' => $is_new);
	};
	$rows = array(
		$row('form', 1, 900, 0, true),
		$row('form', 2, 130, 100),
		$row('product', 3, 200, 100),
		$row('form', 4, 2000, 1000),
		$row('form', 5, 101, 100),
		$row('product', 6, 10, 100),
		$row('form', 7, 50, 100),
		$row('form', 8, 950, 0, true),
	);

	$ids = function ($list) {
		return array_column($list, 'id');
	};
	$lists = pg_content_moves_pick($rows);
	pg_assert_same(array(4, 3, 2, 8, 1), $ids($lists['rising']), 'share, then views, the new ones last');
	pg_assert_same(array(6, 7), $ids($lists['falling']));

	$lists = pg_content_moves_pick($rows, 3);
	pg_assert_same(array(4, 3, 2), $ids($lists['rising']), 'three');
	pg_assert_same(array('rising' => array(), 'falling' => array()), pg_content_moves_pick(array()));
}

function test_content_moves_views_sql_window()
{
	$period = pg_visitor_period(array('p' => '30d'), mktime(14, 30, 0, 12, 29, 2026));
	$sql = pg_content_moves_views_sql($period, array('form', 'product', 'page'));

	pg_assert_true(strpos($sql, "stat_date >= '2026-11-30' THEN") !== false, 'the last 30 days with today');
	pg_assert_true(strpos($sql, "WHERE stat_date >= '2026-10-31'") !== false, 'and the 30 before');
	pg_assert_true(strpos($sql, "stat_date <= '2026-12-29'") !== false, 'to today');
	pg_assert_true(strpos($sql, "stat_date < '2026-11-29' OR (stat_date = '2026-11-29' AND stat_hour <= 14)") !== false, 'the earlier period stops at this hour');
	pg_assert_true(strpos($sql, "IN ('form', 'product')") !== false, 'no pages');
	pg_assert_true(strpos($sql, "CONCAT(item_type, '')") !== false, 'the read stays on the days\' index');
	pg_assert_contains('GROUP BY is_product, item_id', $sql, 'grouped by numbers, never by the text of the type');
	pg_assert_true(strpos(pg_content_moves_views_sql($period, array('form')), "IN ('form')") !== false, 'articles alone');
}

function test_dashboard_v2_moves_row_names_its_kind()
{
	$article = pg_dashboard_v2_moves_row(array('type' => 'form', 'name' => 'A <b>', 'group' => 'Blog', 'now' => 1257, 'before' => 849, 'kind' => 'rising', 'percent' => 48));
	pg_assert_same('A <b>', $article['text'], 'written as text by the renderer');
	pg_assert_true(strpos($article['note'], 'Blog') !== false, 'with its form');
	pg_assert_same('rising', $article['move']);
	pg_assert_true(strpos($article['change'], '48') !== false);

	$product = pg_dashboard_v2_moves_row(array('type' => 'product', 'name' => 'Bag', 'group' => '', 'now' => 30, 'before' => 0, 'kind' => 'new', 'percent' => 0));
	pg_assert_same(lang('Product'), $product['note']);
	pg_assert_same(lang('New'), $product['change'], 'no share for a new one');
}

function test_dashboard_v2_moves_card_entry_and_gate()
{
	$cards = pg_dashboard_v2_cards();
	pg_assert_true(!empty($cards['moves']['built']));
	pg_assert_same('visitors', $cards['moves']['category']);
	pg_assert_same('visitors', $cards['moves']['gate'], 'the Visitors screen\'s right');
	pg_assert_same('S', $cards['moves']['width']);
	pg_assert_same(null, $cards['moves']['period'], 'always the last 30 days');
	pg_assert_true(isset(pg_dashboard_v2_gallery_cards()['moves']));
	pg_assert_same('denied', pg_dashboard_v2_card_moves(array('id' => 9, 'role' => 3, 'manage_visitors' => 0), 0, 0)['status']);

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_visitors.js');
	pg_assert_true(strpos($js, 'pgDash.renderers.moves = ') !== false);
	pg_assert_false(strpos($js, 'innerHTML'), 'a record\'s name is never markup');
}

// "content" is the id of every panel screen's <main>, so the section has an
// anchor of its own.
function test_dashboard_v2_moves_link_opens_the_content_section()
{
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

	pg_assert_same('visitors.php?tab=content&p=30d#content_section', pg_visitors_section_url('content', 'p=30d'));
	pg_assert_contains("pg_visitors_section_url('content', 'p=30d')", $card);
}
