<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Ski Resort design template (includes/design_templates/
 * pinegrap-skiresort.php) since 1.1.0: guests' reviews with stars under
 * every pass and rental product, the resort's Google reviews on the home
 * page and the features Publish switches on.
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

// The product page takes reviews with stars from signed-in buyers, tells
// the resort and names no comment e-mail page; the reviews sit right under
// the product in a section that fades in, newest first, one answer deep.
function test_skiresort_reviews_product_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-skiresort');
	$product = _tpl_threads_page($tpl, 'product');
	$c = $product['comments'];
	pg_assert_same(lang('Review'), $c['label'], 'labelled Review');
	pg_assert_true($c['rating'] && $c['login'] && $c['allow_new'] && $c['auto_publish'], 'stars, signed in, open, published at once');
	pg_assert_false(isset($c['email_page']), 'no comment e-mail page: a product page shows a product');
	pg_assert_same('{{site_email}}', $c['notify_email'], 'the resort is told');

	pg_assert_same(array('product_detail', 'product_reviews'), _tpl_threads_order($product['tree']), 'the reviews right under the product');
	$section = null;
	foreach (_tpl_threads_nodes($product['tree']) as $n) {
		if (($n['props']['id'] ?? '') === 'skr-reviews') $section = $n;
	}
	pg_assert_true($section !== null, 'their section is #skr-reviews');
	pg_assert_same(array('product_reviews'), _tpl_threads_order($section), 'holding the reviews');
	pg_assert_same('fade', $section['props']['_fx']['effect'], 'and fades in');

	$w = $tpl['widgets']['product_reviews'];
	pg_assert_same('product', $w['page']);
	pg_assert_same('ecommerce', $w['requires'], 'only with the shop');
	pg_assert_same(array('order' => 'newest', 'featured' => 'none', 'layout' => 'threaded', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false),
		pg_comments_widget_options($w['config']), 'newest first, one answer deep');
	$json = json_encode($w['tree'], JSON_UNESCAPED_UNICODE);
	foreach (array('Guest reviews', 'Review this product', 'Submit review', 'Stop new reviews') as $words) {
		pg_assert_contains(json_encode(lang($words), JSON_UNESCAPED_UNICODE), $json, "says '$words'");
	}
	pg_assert_contains('"comment_rating_input"', $json, 'the stars to give');
	pg_assert_contains('"comment_has_rating"', $json, 'and the stars given');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_skiresort_reviews_google()
{
	_tpl_threads_check_google_reviews('pinegrap-skiresort', 'google_reviews', 'home', lang('Google Reviews'));
	$tpl = _tpl_threads_tpl('pinegrap-skiresort');
	pg_assert_true(empty($tpl['widgets']['google_reviews']['requires']), 'also without the shop');
}

function test_skiresort_reviews_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-skiresort');
	pg_assert_same(array('forms', 'commerce', 'maps'), pg_design_template_features($tpl), 'Publish switches on the forms, the shop and the map');
	pg_assert_true(version_compare($tpl['version'], '1.1.0', '>='), 'the version is raised');
}
