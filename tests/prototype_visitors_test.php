<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Prototype view's Visitors lens, its server side
 * (includes/fn/prototype_visitors.php): the views folded a live page, a
 * page hidden from the operator left out, and who is offered the lens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_visitors.php');

// The fold a page: the rollup's rows of one page are summed, a live page
// without a row has 0, a row of a page not in the design counts for
// nothing, a negative sum is no view.
function test_prototype_visitors_fold_a_page()
{
	$pages = array(array('page_id' => 3), array('page_id' => 1), array('page_id' => 2));
	$rows = array(
		array('page_id' => 1, 'views' => '1200'),
		array('page_id' => 1, 'views' => '40'),
		array('page_id' => 3, 'views' => '-5'),
		array('page_id' => 9, 'views' => '77'),
	);

	pg_assert_same(array(1 => 1240, 2 => 0, 3 => 0), pg_proto_visitors_fold($pages, $rows, array()), 'each live page once, in id order, its rows summed');
	pg_assert_same(array(), pg_proto_visitors_fold(array(), $rows, array()), 'no live page: no figures');
}

// A page hidden from a content-level operator is left out with its views,
// so the answer does not even say it is there.
function test_prototype_visitors_hidden_page_left_out()
{
	$pages = array(array('page_id' => 1), array('page_id' => 2));
	$rows = array(array('page_id' => 1, 'views' => 10), array('page_id' => 2, 'views' => 20));

	pg_assert_same(array(1 => 10), pg_proto_visitors_fold($pages, $rows, array(2)), 'the hidden page and its views are gone');
	pg_assert_same(array(), pg_proto_visitors_fold($pages, $rows, array('1', '2')), 'every page hidden: nothing');
}

// The lens is offered to whoever may open Visitors while the rollup is
// there; the Features link goes to whoever may turn Clicks and scrolling on.
function test_prototype_visitors_config()
{
	pg_assert_same(array('features' => '/pg/settings_features.php#pgset-page-clicks'), pg_proto_visitors_config(array('role' => 2), true, '/pg'), 'a manager: the lens and the Features link');
	pg_assert_same(array('features' => ''), pg_proto_visitors_config(array('role' => 3, 'manage_visitors' => 1), true, '/pg'), 'a user with the Visitors right: the lens, no link');
	pg_assert_same(null, pg_proto_visitors_config(array('role' => 3), true, '/pg'), 'no Visitors right: no lens');
	pg_assert_same(null, pg_proto_visitors_config(array('role' => 0), false, '/pg'), 'the rollup not there: no lens');
}
