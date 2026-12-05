<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the News Portal design template since 1.3.0: the paid
 * subscription (the Subscriptions group of recurring plans and the
 * Subscribe page, includes/design_templates/pinegrap-news/subscription.php),
 * the Listen block in the article, the Notify Me block on the newsletter
 * page, their links and the features Publish switches on. The rest of the
 * template is tested in design_template_news_test.php.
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

// The first node of a tree whose _attrs carry the attribute $name.
function _test_news_sub_marked($tree, $name)
{
	foreach (_tpl_threads_nodes($tree) as $n) {
		foreach ((isset($n['props']['_attrs']) && is_array($n['props']['_attrs'])) ? $n['props']['_attrs'] : array() as $a) {
			if (isset($a['name']) && $a['name'] === $name) {
				return $n;
			}
		}
	}
	return null;
}

function _test_news_sub_has_attr($node, $name)
{
	return _test_news_sub_marked(array('type' => 'semantic', 'props' => isset($node['props']) ? $node['props'] : array(), 'children' => array()), $name) !== null;
}

// A subscription product's columns: recurring until cancelled, the period
// asked for (Monthly for an unknown one), not shipped; nothing for any
// other product.
function test_news_recurring_columns()
{
	$cols = _pg_tpl_recurring_columns(array('sku' => 'X', 'subscription' => array('period' => 'Yearly')));
	pg_assert_same('1', $cols['recurring']);
	pg_assert_same('Yearly', $cols['payment_period']);
	pg_assert_same(0, $cols['number_of_payments'], 'until cancelled');
	pg_assert_same('0', $cols['recurring_schedule_editable_by_customer']);
	pg_assert_same('0', $cols['shippable']);
	pg_assert_true(in_array($cols['payment_period'], array_values(get_payment_period_options()), true), 'a period the product screen offers');

	$cols = _pg_tpl_recurring_columns(array('subscription' => array('period' => 'Daily')));
	pg_assert_same('Monthly', $cols['payment_period'], 'an unknown period falls back to Monthly');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('sku' => 'X')), 'a plain product');
	pg_assert_same(array(), _pg_tpl_recurring_columns('x'), 'not a product');
}

// The Subscriptions group: a monthly and a yearly recurring plan, each with
// a USD and a TRY price, granting no folder (every article stays free).
function test_news_subscription_catalog()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	$group = $tpl['catalog']['groups']['subscriptions'];
	pg_assert_same('root', $group['parent']);
	$periods = array();
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_recurring_columns($p);
		pg_assert_same('1', isset($cols['recurring']) ? $cols['recurring'] : '', $p['sku'] . ': a subscription');
		$periods[] = $cols['payment_period'];
		pg_assert_true(isset($p['price']['USD'], $p['price']['TRY']), $p['sku'] . ': USD and TRY prices');
		pg_assert_false(isset($p['private_folder']) || isset($p['membership_days']), $p['sku'] . ': no access granted');
		pg_assert_same(array(), _pg_tpl_gift_card_columns($p), $p['sku'] . ': not a gift card');
	}
	sort($periods);
	pg_assert_same(array('Monthly', 'Yearly'), $periods, 'a monthly and a yearly plan');
}

// The Subscribe page sells the plans through the group's listing, whose
// add leads to the cart; the cart, checkout, order and receipt follow. Its
// cards move in as they come into view.
function test_news_subscribe_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	$page = _tpl_threads_page($tpl, 'subscribe');
	pg_assert_true(is_array($page), 'the Subscribe page');
	pg_assert_same('ecommerce', $page['requires'], 'only with the shop');
	pg_assert_same('public', $page['folder']);
	$json = json_encode($page['tree']);
	pg_assert_contains('"templateWidget":"subscription_plans"', $json, 'the plans');
	pg_assert_contains('{{page:newsletter}}', $json, 'the free newsletter');

	$w = $tpl['widgets']['subscription_plans'];
	pg_assert_same('catalog_listing', $w['config']['regionType']);
	pg_assert_same('{{product_group:subscriptions}}', $w['config']['product_group_id']);
	pg_assert_same('{{tab:cart}}', $w['config']['add_to_cart_next_page_id']);
	pg_assert_contains('catalog_add_to_cart', json_encode($w['tree']), 'Subscribe adds the plan');

	$fx = 0;
	foreach (array_merge(_tpl_threads_nodes($page['tree']), _tpl_threads_nodes($w['tree'])) as $n) {
		if (!empty($n['props']['_fx'])) {
			pg_assert_true(in_array($n['props']['_fx']['effect'], pg_fx_effects(), true), 'a known effect: ' . $n['props']['_fx']['effect']);
			$fx++;
		}
	}
	pg_assert_true($fx >= 2, 'the page has motion');

	foreach (array('product', 'cart', 'checkout', 'order', 'email_order') as $key) {
		$p = _tpl_threads_page($tpl, $key);
		pg_assert_true(is_array($p), $key . ' page');
		pg_assert_same('ecommerce', $p['requires'], $key . ' only with the shop');
	}
	pg_assert_same('{{tab:email_order}}', $tpl['widgets']['checkout']['config']['order_receipt_email_page_id'], 'the receipt');
}

// The Subscribe page is linked from the masthead, the menus and the footer
// while the site has the shop, and from nowhere without it.
function test_news_subscribe_links()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	$shop = defined('ECOMMERCE') && ECOMMERCE;
	foreach (array('masthead', 'sections_nav', 'footer') as $key) {
		$json = json_encode($tpl['shared'][$key]['tree']);
		pg_assert_same($shop, strpos($json, '{{page:subscribe}}') !== false, $key . ' links Subscribe with the shop only');
	}
}

// The Listen block sits inside the article, under the byline, hidden until
// the script finds a voice: the block's marks, its three buttons, and its
// rule in User Styles.
function test_news_listen_in_article()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	$article = null;
	foreach (_tpl_threads_nodes($tpl['widgets']['blog_post']['tree']) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'article') {
			$article = $n;
			break;
		}
	}
	pg_assert_true($article !== null, 'the article');
	$root = _test_news_sub_marked($article, 'data-pg-listen');
	pg_assert_true($root !== null, 'the Listen block is in the article');
	pg_assert_true(_test_news_sub_has_attr($root, 'hidden'), 'hidden until the script shows it');
	pg_assert_contains('pg-listen', $root['props']['cssClass']);
	pg_assert_false(strpos(' ' . $root['props']['cssClass'] . ' ', ' d-flex ') !== false, 'no display utility on the hidden root');
	foreach (array('play', 'pause', 'stop') as $b) {
		$button = _test_news_sub_marked($root, 'data-pg-listen-' . $b);
		pg_assert_true($button !== null, $b . ' button');
		pg_assert_true(_test_news_sub_marked($button, 'data-pg-listen-text') !== null, $b . ' label');
		pg_assert_same($b !== 'play', _test_news_sub_has_attr($button, 'hidden'), $b . ' hidden at first');
	}
	pg_assert_contains('.pg-listen:not([hidden])', $tpl['assets']['css'], 'the block rule ships');
}

// The Notify Me block on the newsletter page, at #notify, which the footer
// and the front page link.
function test_news_notify_me()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	$page = _tpl_threads_page($tpl, 'newsletter');
	$root = _test_news_sub_marked($page['tree'], 'data-pg-push');
	pg_assert_true($root !== null, 'the Notify Me block');
	pg_assert_same('notify', $root['props']['id']);
	pg_assert_true(_test_news_sub_has_attr($root, 'hidden'), 'hidden until the script shows it');
	foreach (array('data-pg-push-ask', 'data-pg-push-on', 'data-pg-push-done', 'data-pg-push-stop', 'data-pg-push-blocked', 'data-pg-push-failed') as $mark) {
		pg_assert_true(_test_news_sub_marked($root, $mark) !== null, $mark);
	}
	pg_assert_contains('{{page:newsletter}}#notify', json_encode($tpl['shared']['footer']['tree']), 'the footer links it');
	pg_assert_contains('{{page:newsletter}}#notify', json_encode(_tpl_threads_page($tpl, 'home')['tree']), 'the front page links it');
}

function test_news_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-news');
	pg_assert_same(array('forms', 'commerce', 'site_push'), pg_design_template_features($tpl), 'Publish switches on the forms, the shop and the notifications');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version is raised');
}
