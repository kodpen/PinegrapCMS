<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts the News Portal design template places since 1.5.0
 * (includes/design_templates/pinegrap-news.php and
 * pinegrap-news/subscription.php): the reader's subscriptions in My
 * Account, the reference price on the plan cards, the front page's recent
 * comments and its ad zone. Pure: the trees are walked, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The position of the first node of a tree whose binding $prop is $value,
// in document order; -1 when there is none.
function _test_news_feat_at($tree, $prop, $value)
{
	foreach (array_values(_tpl_threads_nodes($tree)) as $i => $n) {
		if (_tpl_threads_binding($n, $prop) === $value) {
			return $i;
		}
	}
	return -1;
}

// How often a page's tree places the widget $key.
function _test_news_feat_placed($tree, $key)
{
	$count = 0;
	foreach (_tpl_threads_nodes($tree) as $n) {
		if (isset($n['props']['templateWidget']) && $n['props']['templateWidget'] === $key) {
			$count++;
		}
	}
	return $count;
}

// My Account lists the reader's subscriptions, under a heading that goes
// with them, above the orders.
function test_news_account_lists_the_subscriptions()
{
	$tree = _tpl_threads_tpl('pinegrap-news')['widgets']['my_account']['tree'];
	$heading = _test_news_feat_at($tree, 'eo_visible_if', 'has_subscriptions');
	$list = _test_news_feat_at($tree, 'section', 'subscriptions');
	pg_assert_true($heading >= 0, 'a heading shown with a subscription only');
	pg_assert_true($list > $heading, 'the subscriptions under their heading');
	pg_assert_true(_test_news_feat_at($tree, 'eo_visible_if', 'has_orders') > $list, 'above the orders');
}

// A plan's card prints the reference price line in the price's own box; the
// line is left out for a plan without one.
function test_news_plan_card_shows_the_reference_price()
{
	$tree = _tpl_threads_tpl('pinegrap-news')['widgets']['subscription_plans']['tree'];
	$boxes = 0;
	foreach (_tpl_threads_nodes($tree) as $box) {
		$kids = isset($box['children']) && is_array($box['children']) ? $box['children'] : array();
		if (count($kids) !== 3 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') {
			continue;
		}
		$boxes++;
		pg_assert_contains('pg-hide-if-empty', $kids[1]['props']['cssClass'], 'the line goes when empty');
		pg_assert_same(array('__reference_label', '__reference_price'), array(
			_tpl_threads_binding($kids[1]['children'][0], 'text'),
			_tpl_threads_binding($kids[1]['children'][1], 'text'),
		), 'the label, then the amount');
	}
	pg_assert_same(1, $boxes, 'the plan card carries the line');
}

// The front page lists the newest published comments of the articles, each
// opening its article at the comment.
function test_news_front_page_recent_comments()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	pg_assert_true(isset($tpl['widgets']['recent_comments']), 'the recent comments widget');
	$w = $tpl['widgets']['recent_comments'];
	pg_assert_same('home', $w['page']);
	pg_assert_same('comments_recent', pg_sw_widget_kind($w['config']), 'a list, not a thread');
	pg_assert_same(array('{{tab:blog_post}}'), $w['config']['recent_page_ids'], 'the articles\' comments');
	pg_assert_same('published', pg_comments_recent_options($w['config'])['show'], 'none that waits for approval');
	pg_assert_same(5, pg_comments_recent_options($w['config'])['limit'], 'the newest five');
	pg_assert_same(1, _test_news_feat_placed(_tpl_threads_page($tpl, 'home')['tree'], 'recent_comments'), 'placed once');

	foreach (array('__comment_name', '__comment_thread_title', '__comment_excerpt', '__comment_date') as $token) {
		pg_assert_true(_test_news_feat_at($w['tree'], 'text', $token) >= 0, $token . ' is shown');
	}
	pg_assert_true(_test_news_feat_at($w['tree'], 'href', '__comment_url') >= 0, 'a row opens the comment');
	pg_assert_true(_test_news_feat_at($w['tree'], 'eo_visible_if', 'no_comments') >= 0, 'says so while there is none');

	// Nothing a list leaves out is bound.
	$off = pg_comments_mode_off_bindings('recent');
	foreach (_tpl_threads_nodes($w['tree']) as $n) {
		pg_assert_false(in_array(_tpl_threads_binding($n, 'eo_visible_if'), $off['flags'], true), 'no flag of a thread');
	}
}

// The ad zone: one Ad Region widget on the front page, named an
// advertisement, drawn only while its region has an ad, so an unused zone
// leaves no empty band.
function test_news_front_page_ad_zone()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	pg_assert_true(isset($tpl['widgets']['ad_zone']), 'the ad zone widget');
	$w = $tpl['widgets']['ad_zone'];
	pg_assert_same('ad_region', $w['config']['regionType']);
	pg_assert_same(1, _test_news_feat_placed(_tpl_threads_page($tpl, 'home')['tree'], 'ad_zone'), 'placed once');

	pg_assert_same(1, count($w['tree']['children']), 'one box');
	$box = $w['tree']['children'][0];
	pg_assert_same('has_ads', _tpl_threads_binding($box, 'eo_visible_if'), 'nothing is drawn without an ad');
	pg_assert_contains(lang('Advertisement'), json_encode($box, JSON_UNESCAPED_UNICODE), 'marked as an advertisement');
	pg_assert_true(_test_news_feat_at($w['tree'], 'text', '__ad_content_html') >= 0, 'the ad\'s content');

	// More than one ad: the arrows show with them only, each with a name, and
	// outside the slides, where no ad's colours or width can hide them.
	$group = null;
	foreach (_tpl_threads_nodes($w['tree']) as $n) {
		if (_tpl_threads_binding($n, 'eo_visible_if') === 'has_several_ads') {
			$group = $n;
		}
		if (isset($n['props']['id']) && $n['props']['id'] === 'pn-ads') {
			pg_assert_same(false, strpos(json_encode($n), 'data-bs-slide"'), 'no arrow over an ad');
		}
	}
	pg_assert_true($group !== null && count($group['children']) === 2, 'previous and next');
	foreach ($group['children'] as $arrow) {
		pg_assert_contains('visually-hidden', json_encode($arrow), 'an arrow has a name');
	}
}

function test_news_features_name_the_ads()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	pg_assert_true(in_array('ads', pg_design_template_features($tpl), true), 'Publish switches the ads on');
	pg_assert_true(version_compare($tpl['version'], '1.5.0', '>='), 'the version is raised');
}

// A reader has no author desk: the shared parts and the account menu, which
// every visitor sees, do not send anyone to the private My Articles page. An
// author gets there from the desk card of My Account.
function test_news_author_desk_is_offered_to_authors_only()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	foreach ($tpl['shared'] as $key => $part) pg_assert_same(false, strpos(json_encode($part['tree']), '{{page:my_articles}}'), "the shared part $key");
	pg_assert_same(false, strpos(json_encode($tpl['widgets']['login_region']['tree']), '{{page:my_articles}}'), 'the account menu');
	$account = json_encode($tpl['widgets']['my_account']['tree']);
	pg_assert_contains('{{page:my_articles}}', $account, "My Account's desk card");
	pg_assert_same('{{tab:my_articles}}', $tpl['widgets']['my_account']['config']['staff_page_id'], 'shown to who may open it');
}
