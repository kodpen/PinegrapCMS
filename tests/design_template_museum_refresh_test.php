<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Museum design template's 2.1.0 features
 * (includes/design_templates/pinegrap-museum.php): the features Publish
 * switches on, admission products that give tickets, membership tiers
 * that renew the buyer's membership, the gift product with its page, the
 * museum calendar with a page per date, the accessibility statement, the
 * volunteering page with its form and e-mails, the rated exhibition
 * reviews, and the links that reach each of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// _test_mz_asm_tpl(), _test_mz_asm_tpl_nodes().
require_once __DIR__ . '/design_template_museum_assembly_test.php';

// The template's page of that key.
function _test_mzr_page($key)
{
	foreach (_test_mz_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// Whether any node of the tree carries an interaction (_fx).
function _test_mzr_moves($tree)
{
	$nodes = array();
	_test_mz_asm_tpl_nodes($tree, $nodes);
	foreach ($nodes as $n) {
		if (!empty($n['props']['_fx'])) return true;
	}
	return false;
}

function test_museum_refresh_features_and_version()
{
	$tpl = _test_mz_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '2.1.0', '>='), 'version raised');
	pg_assert_same(array('forms', 'calendars', 'commerce', 'tickets', 'maps'), pg_design_template_features($tpl), 'the features Publish switches on');
}

function test_museum_refresh_catalog_products()
{
	$groups = _test_mz_asm_tpl()['catalog']['groups'];
	foreach ($groups['admission']['products'] as $p) {
		pg_assert_true(!empty($p['gives_tickets']), $p['sku'] . ': gives a ticket');
		pg_assert_same(array(), _pg_tpl_product_access($p, array()), $p['sku'] . ': no membership');
	}
	foreach ($groups['membership']['products'] as $p) {
		pg_assert_same(array('membership_renewal' => 365), _pg_tpl_product_access($p, array()), $p['sku'] . ': a year of membership');
		pg_assert_true(empty($p['gives_tickets']), $p['sku'] . ': no ticket');
	}
	pg_assert_same(1, count($groups['gifts']['products']), 'one gift product');
	$gift = $groups['gifts']['products'][0];
	pg_assert_same('MUSEUM-GIFT', $gift['sku']);
	pg_assert_same(array('selection_type' => 'donation', 'taxable' => '0', 'shippable' => '0'), _pg_tpl_product_kind($gift), 'the visitor types the amount');
	foreach (array('USD', 'EUR', 'GBP', 'TRY') as $c) pg_assert_true(isset($gift['price'][$c]) && $gift['price'][$c] > 0, "gift: $c amount");
}

function test_museum_refresh_gift_page()
{
	$tpl = _test_mz_asm_tpl();
	$p = _test_mzr_page('donate');
	pg_assert_same('ecommerce', $p['requires'], 'the gift page needs the shop');
	pg_assert_same('donate', $tpl['widgets']['gift_catalog']['page']);
	pg_assert_same('{{product_group:gifts}}', $tpl['widgets']['gift_catalog']['config']['product_group_id']);
	pg_assert_true(_test_mzr_moves($p['tree']), 'the gift page moves');
	// Only a shop page links it: the membership page.
	pg_assert_true(strpos(json_encode(_test_mzr_page('membership')['tree']), '{{page:donate}}') !== false, 'membership links the gift');
}

function test_museum_refresh_calendar()
{
	$tpl = _test_mz_asm_tpl();
	$view = $tpl['widgets']['calendar_view'];
	pg_assert_same('calendar', $view['page']);
	pg_assert_same('calendar_view', $view['config']['regionType']);
	pg_assert_same('{{tab:calendar_event}}', $view['config']['event_page_id'], 'a date opens its page');
	pg_assert_same('calendar_event_view', $tpl['widgets']['calendar_event_view']['config']['regionType']);
	pg_assert_same('calendar_event', $tpl['widgets']['calendar_event_view']['page']);
	foreach (array('calendar', 'calendar_event') as $key) {
		$p = _test_mzr_page($key);
		pg_assert_same('public', $p['folder'], "$key is public");
		pg_assert_true(_test_mzr_moves($p['tree']), "$key moves");
	}
	pg_assert_same(false, _test_mzr_page('calendar_event')['sitemap'], 'a date is out of the sitemap');
	pg_assert_true(strpos(json_encode(_test_mzr_page('events')['tree']), '{{page:calendar}}') !== false, 'the events page links the calendar');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:calendar}}') !== false, 'the footer links the calendar');
}

function test_museum_refresh_accessibility_and_volunteer()
{
	$tpl = _test_mz_asm_tpl();
	$footer = json_encode($tpl['shared']['footer']['tree']);
	foreach (array('accessibility', 'volunteer') as $key) {
		$p = _test_mzr_page($key);
		pg_assert_same('public', $p['folder'], "$key is public");
		pg_assert_false(isset($p['requires']), "$key stands without the shop");
		pg_assert_true(strpos($footer, '{{page:' . $key . '}}') !== false, "the footer links $key");
	}
	pg_assert_true(_test_mzr_moves(_test_mzr_page('accessibility')['tree']), 'the statement moves');
	pg_assert_true(strpos(json_encode(_test_mzr_page('support')['tree']), '{{page:volunteer}}') !== false, 'the support page links volunteering');

	$form = _test_mzr_page('volunteer')['form'];
	pg_assert_same('{{site_email}}', $form['notify_email'], 'the museum is told');
	pg_assert_same('{{tab:email_volunteer_new}}', $form['notify_page_id']);
	pg_assert_same('{{tab:email_volunteer_received}}', $form['confirm_page_id']);
	$tree = json_encode($tpl['widgets']['volunteer_form']['tree']);
	foreach (array('"role"', '"days"', '"about"', '"consent"', '{{page:privacy}}', '"captcha"') as $needle) {
		pg_assert_true(strpos($tree, $needle) !== false, "volunteer form: $needle");
	}
	foreach (array('email_volunteer_admin', 'email_volunteer_sender') as $key) {
		pg_assert_same('{{tab:volunteer}}', $tpl['widgets'][$key]['config']['custom_form_page_id'], "$key reads the volunteer form");
	}
}

function test_museum_refresh_exhibition_reviews()
{
	$tpl = _test_mz_asm_tpl();
	$c = _test_mzr_page('exhibition')['comments'];
	pg_assert_true(!empty($c['rating']), 'reviews give stars');
	pg_assert_same(lang('Review'), $c['label']);
	$tree = json_encode($tpl['widgets']['exhibition_reviews']['tree']);
	pg_assert_true(strpos($tree, 'comment_rating_input') !== false, 'the form asks for the stars');
	pg_assert_true(strpos($tree, 'comment_has_rating') !== false, 'each review shows its stars');
}
