<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Long-Read Magazine design template (includes/
 * design_templates/pinegrap-magazine.php) since 1.3.0: the Listen block in
 * the story, the Notify Me block on the newsletter page, the paid
 * subscription (its page, plans, buy boxes, shop pages, catalog and My
 * Account section), the links to them and the features Publish switches on;
 * and the catalog maker's subscription columns (_pg_tpl_recurring_columns()).
 * The rest of the template is tested in design_template_magazine_test.php.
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

// A node's attribute from its _attrs, null when it has none.
function _test_magr_attr($node, $name)
{
	foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
		if (isset($a['name']) && $a['name'] === $name) {
			return (string) $a['value'];
		}
	}
	return null;
}

// The first node of a tree carrying an attribute, null without one.
function _test_magr_marked($tree, $name)
{
	foreach (_tpl_threads_nodes($tree) as $n) {
		if (_test_magr_attr($n, $name) !== null) {
			return $n;
		}
	}
	return null;
}

// Every href in a tree.
function _test_magr_hrefs($tree)
{
	$out = array();
	foreach (_tpl_threads_nodes($tree) as $n) {
		if (isset($n['props']['href'])) {
			$out[] = (string) $n['props']['href'];
		}
	}
	return $out;
}

// Publish switches on the forms, the shop, visitor notifications and the ads, every
// name one the platform knows (the version is checked by
// design_template_magazine_motion_test.php).
function test_magazine_refresh_version_and_features()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	pg_assert_same(array('forms', 'commerce', 'site_push', 'ads'), $tpl['features'], 'features');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'known feature names');
}

// The Listen block sits inside the story's article, so the script reads the
// story: a hidden root with the mark, its group name, and the three buttons
// with their labels, Pause and Stop hidden. No display utility on the root
// (it would beat [hidden]); its row is the block's pg-listen rule, shipped
// in the User Styles.
function test_magazine_refresh_listen_in_the_story()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	$article = null;
	foreach (_tpl_threads_nodes($tpl['widgets']['blog_post']['tree']) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'article') {
			$article = $n;
			break;
		}
	}
	pg_assert_true(is_array($article), 'the story is an article');
	$root = _test_magr_marked($article, 'data-pg-listen');
	pg_assert_true(is_array($root), 'the Listen block is inside the article');
	pg_assert_same('', _test_magr_attr($root, 'hidden'), 'the root is hidden');
	pg_assert_same('group', _test_magr_attr($root, 'role'), 'a group');
	pg_assert_same(lang('Read this article aloud'), _test_magr_attr($root, 'aria-label'), 'its name');
	$classes = preg_split('/\s+/', $root['props']['cssClass']);
	pg_assert_true(in_array('pg-listen', $classes, true), 'the block rule class');
	pg_assert_same(array(), preg_grep('/^d-(flex|block|inline|grid)/', $classes), 'no display utility');
	foreach (array('play' => null, 'pause' => '', 'stop' => '') as $name => $hidden) {
		$button = _test_magr_marked($root, 'data-pg-listen-' . $name);
		pg_assert_true(is_array($button), $name . ' button');
		pg_assert_same('button', $button['props']['tag'], $name . ' is a button');
		pg_assert_same('button', _test_magr_attr($button, 'type'), $name . ' type');
		pg_assert_same($hidden, _test_magr_attr($button, 'hidden'), $name . ' hidden');
		pg_assert_true(is_array(_test_magr_marked($button, 'data-pg-listen-text')), $name . ' label');
	}
	pg_assert_same('false', _test_magr_attr(_test_magr_marked($root, 'data-pg-listen-pause'), 'aria-pressed'), 'Pause is a toggle');
	$css = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-listen:not([hidden])', $css[0]['content'], 'the block rule ships');
}

// The Notify Me block closes the newsletter page: a hidden section with the
// mark and its anchor, the ask part with its button, and the done, blocked
// and failed parts hidden, the last three spoken when they show.
function test_magazine_refresh_notify_on_the_newsletter_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	$page = _tpl_threads_page($tpl, 'newsletter');
	$root = _test_magr_marked($page['tree'], 'data-pg-push');
	pg_assert_true(is_array($root), 'the Notify Me block');
	pg_assert_same('section', $root['props']['tag'], 'a section');
	pg_assert_same('notify', $root['props']['id'], 'its anchor');
	pg_assert_same('', _test_magr_attr($root, 'hidden'), 'the root is hidden');
	$ask = _test_magr_marked($root, 'data-pg-push-ask');
	pg_assert_true(is_array($ask), 'the ask part');
	pg_assert_same(null, _test_magr_attr($ask, 'hidden'), 'the ask part shows');
	pg_assert_true(is_array(_test_magr_marked($ask, 'data-pg-push-on')), 'the button');
	$done = _test_magr_marked($root, 'data-pg-push-done');
	pg_assert_true(is_array(_test_magr_marked($done, 'data-pg-push-stop')), 'Stop');
	foreach (array('data-pg-push-done', 'data-pg-push-blocked', 'data-pg-push-failed') as $mark) {
		pg_assert_same('', _test_magr_attr(_test_magr_marked($root, $mark), 'hidden'), $mark . ' hidden');
	}
	foreach (array('data-pg-push-blocked', 'data-pg-push-failed') as $mark) {
		pg_assert_same('status', _test_magr_attr(_test_magr_marked($root, $mark), 'role'), $mark . ' spoken');
	}
}

// The subscription: a page with the two plans, each card with its buy box
// and motion; each buy box lists its plan's group and adds to the cart; the
// shop's pages and the receipt need the shop; the catalog's plans are
// subscription products charged monthly and yearly, not shipped.
function test_magazine_refresh_subscription()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	$page = _tpl_threads_page($tpl, 'subscribe');
	pg_assert_true(is_array($page), 'the subscribe page');
	pg_assert_false(isset($page['requires']), 'it stands without the shop');
	$order = _tpl_threads_order($page['tree']);
	pg_assert_true(in_array('subscribe_monthly', $order, true) && in_array('subscribe_yearly', $order, true), 'both buy boxes');
	$moving = 0;
	foreach (_tpl_threads_nodes($page['tree']) as $n) {
		if (isset($n['props']['_fx'])) {
			$moving++;
		}
	}
	pg_assert_true($moving >= 2, 'the plan cards carry motion');

	$periods = array('monthly' => 'Monthly', 'yearly' => 'Yearly');
	foreach ($periods as $key => $period) {
		$w = $tpl['widgets']['subscribe_' . $key];
		pg_assert_same('subscribe', $w['page'], $key . ' page');
		pg_assert_same('ecommerce', $w['requires'], $key . ' needs the shop');
		pg_assert_same('{{product_group:subscription_' . $key . '}}', $w['config']['product_group_id'], $key . ' group');
		pg_assert_same('{{tab:cart}}', $w['config']['add_to_cart_next_page_id'], $key . ' opens the cart');
		pg_assert_contains('catalog_add_to_cart', json_encode($w['tree']), $key . ' adds to the cart');
		$group = $tpl['catalog']['groups']['subscription_' . $key];
		pg_assert_same('subscriptions', $group['parent'], $key . ' under Subscriptions');
		pg_assert_same(1, count($group['products']), $key . ' one product');
		$p = $group['products'][0];
		pg_assert_same(array('period' => $period), $p['recurring'], $key . ' recurring');
		pg_assert_false($p['shippable'], $key . ' not shipped');
		pg_assert_true(isset($p['price']['USD']) && isset($p['price']['TRY']), $key . ' prices');
		$cols = _pg_tpl_recurring_columns($p);
		pg_assert_same($period, $cols['payment_period'], $key . ' period column');
	}
	foreach (array('product', 'cart', 'checkout', 'order', 'email_order') as $key) {
		pg_assert_same('ecommerce', _tpl_threads_page($tpl, $key)['requires'], $key . ' needs the shop');
	}
	pg_assert_same('{{tab:email_order}}', $tpl['widgets']['checkout']['config']['order_receipt_email_page_id'], 'the receipt');

	// My Account shows the subscriptions to manage them.
	$sections = array();
	foreach (_tpl_threads_nodes($tpl['widgets']['my_account']['tree']) as $n) {
		$s = _tpl_threads_binding($n, 'section');
		if ($s !== '') {
			$sections[] = $s;
		}
	}
	pg_assert_true(in_array('subscriptions', $sections, true), 'My Account lists the subscriptions');
}

// The masthead's Subscribe and the drawer open the subscribe page; the
// footer links it and the Notify Me block.
function test_magazine_refresh_links()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	$masthead = _test_magr_hrefs($tpl['shared']['masthead']['tree']);
	pg_assert_true(in_array('{{page:subscribe}}', $masthead, true), 'the masthead links the subscribe page');
	$footer = _test_magr_hrefs($tpl['shared']['footer']['tree']);
	pg_assert_true(in_array('{{page:subscribe}}', $footer, true), 'the footer links the subscribe page');
	pg_assert_true(in_array('{{page:newsletter}}#notify', $footer, true), 'the footer links the notifications');
}

// The catalog maker's subscription columns: a known period makes a
// subscription product, not shipped, running until cancelled unless
// 'payments' says how many charges; anything else adds nothing.
function test_tpl_recurring_columns()
{
	pg_assert_same(array(
		'recurring'          => '1',
		'payment_period'     => 'Monthly',
		'number_of_payments' => 0,
		'start'              => 0,
		'shippable'          => '0',
	), _pg_tpl_recurring_columns(array('sku' => 'X', 'recurring' => array('period' => 'Monthly'))), 'monthly until cancelled');
	$cols = _pg_tpl_recurring_columns(array('recurring' => array('period' => 'Yearly', 'payments' => '3')));
	pg_assert_same('Yearly', $cols['payment_period'], 'yearly');
	pg_assert_same(3, $cols['number_of_payments'], 'three charges');
	pg_assert_same(0, _pg_tpl_recurring_columns(array('recurring' => array('period' => 'Monthly', 'payments' => -2)))['number_of_payments'], 'no negative count');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('recurring' => array('period' => 'monthly'))), 'an unknown period');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('recurring' => 'Monthly')), 'not a list');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('sku' => 'X')), 'a plain product');
	pg_assert_same(array(), _pg_tpl_recurring_columns(null), 'nothing');
}
