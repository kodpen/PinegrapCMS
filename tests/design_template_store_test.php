<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store template (includes/design_templates/
 * pinegrap-store.php): the features Publish switches on, the Google
 * reviews section of the home page and the affiliate sign-up page with the
 * links that lead to it.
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

function test_design_template_store_version_and_features()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved with the change');
	pg_assert_same(array('commerce', 'forms'), pg_design_template_features($tpl), 'the shop and the forms');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every name is a known switch');
}

function test_design_template_store_google_reviews()
{
	// A section of its own on the home page, inside the widget: before the
	// store's promises, after the blog.
	_tpl_threads_check_google_reviews('pinegrap-store', 'google_reviews', 'home', lang('Main Content'));
	$tpl = _tpl_threads_tpl('pinegrap-store');
	$order = _tpl_threads_order(_tpl_threads_page($tpl, 'home')['tree']);
	$posts = array_search('home_posts', $order, true);
	$reviews = array_search('google_reviews', $order, true);
	pg_assert_true($posts !== false && $reviews === $posts + 1, 'right after the blog\'s posts');
	$section = $tpl['widgets']['google_reviews']['tree']['children'][0];
	pg_assert_same('section', $section['props']['tag'], 'the whole section is the widget\'s, so it goes with it');
}

function test_design_template_store_affiliate_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	$page = _tpl_threads_page($tpl, 'affiliate');
	pg_assert_true(is_array($page), 'the affiliate page');
	pg_assert_same('registration', $page['folder'], 'signed-in members only: the handler asks a visitor to sign in first');
	pg_assert_same('ecommerce', $page['requires']);
	pg_assert_false($page['sitemap'], 'not in the sitemap');

	$w = $tpl['widgets']['affiliate_sign_up'];
	pg_assert_same('affiliate_sign_up_form', pg_sw_widget_kind($w['config']), 'the Affiliate Sign Up Form widget');
	pg_assert_same('affiliate', $w['page']);
	pg_assert_true(trim((string)$w['config']['confirmation_message']) !== '', 'a confirmation once sent');
	pg_assert_true(in_array('affiliate_sign_up', _tpl_threads_order($page['tree']), true), 'placed on its page');

	// Reached from the footer of every page and from My Account.
	$footer = json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_UNICODE);
	pg_assert_contains('{{page:affiliate}}', $footer, 'a footer link');
	pg_assert_contains('{{page:affiliate}}', json_encode(_tpl_threads_page($tpl, 'my_account')['tree'], JSON_UNESCAPED_UNICODE) . json_encode($tpl['widgets']['my_account']['tree'], JSON_UNESCAPED_UNICODE), 'a My Account card');

	// The steps beside the form slide in.
	$fx = 0;
	foreach (_tpl_threads_nodes($page['tree']) as $n) {
		$fx += isset($n['props']['_fx']['effect']) ? 1 : 0;
	}
	pg_assert_same(1, $fx, 'one moving part: the steps');
}

// The theme pass of 1.3.1: no sample colour of one palette, no fixed
// status tint for a note, primary text on the grey surfaces readable in a
// light design too, and the Online Store family's rules left to the
// family file.
function test_design_template_store_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(false, strpos($json, 'e11d48\/ffffff'), 'no Berry-red sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'a neutral sample portrait');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning)\\b/', $json), 'no fixed-colour note');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\bbtn\\b[^"]*\\brounded-pill\\b/', $json), 'no button with rounded-pill: the look gives the corner');

	$css = $tpl['assets']['css'];
	pg_assert_true(strpos($css, '.bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}') !== false, 'primary text on grey in a light design');
	pg_assert_true(strpos($css, 'color-mix(in srgb,var(--bs-primary) 85%,var(--bs-emphasis-color))') !== false, 'darkened a seventh where colours mix');
	pg_assert_true(strpos($css, '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary)') !== false, 'the dark rule stays');
	pg_assert_same(false, strpos($css, 'pg-store-'), 'the family\'s rules are not copied into the template\'s own styles');
}
