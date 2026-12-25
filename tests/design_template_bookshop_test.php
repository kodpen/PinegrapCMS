<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bookshop design template (includes/design_templates/
 * pinegrap-bookshop.php) since 1.4.0: the gift cards sold in the shop (a
 * Gift Cards group of gift card products, linked from the gift card band,
 * the shop's category links and the footer), the bookshop's Google reviews
 * on the home page, the features Publish switches on and, since 1.5.0, the
 * pages placed on the Bookshop block family. Its events are tested in
 * design_template_bookshop_events_test.php.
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

// The Gift Cards group sits under the Bookshop group, after the four
// categories; each card is a gift card product whose plain-text e-mail
// carries the code, with a USD price and its picture shipped beside the
// template. No other product of the catalog is called a gift card without
// being one. The gift card band, the shop's category links and the footer link
// the group.
function test_bookshop_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	$group = $tpl['catalog']['groups']['gift_cards'];
	pg_assert_same('bookshop', $group['parent']);
	pg_assert_same(5, $group['sort_order'], 'after the four categories');
	pg_assert_true(count($group['products']) >= 1, 'gift cards on sale');
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bookshop/';
	pg_assert_true(is_file($dir . $group['image']), 'the group picture ships with the template');
	$skus = array();
	foreach ($tpl['catalog']['groups'] as $key => $g) {
		foreach (isset($g['products']) ? $g['products'] : array() as $p) {
			$skus[] = $p['sku'];
			if ($key !== 'gift_cards') {
				pg_assert_true(empty($p['gift_card']) && stripos($p['title'], lang('Gift Card')) === false, $p['sku'] . ': no gift card outside the group');
			}
		}
	}
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', isset($cols['gift_card']) ? $cols['gift_card'] : '', $p['sku'] . ': a gift card product');
		pg_assert_same('0', $cols['shippable'], $p['sku'] . ': not shipped');
		pg_assert_true(strpos($cols['gift_card_email_body'], '^^code^^') !== false, $p['sku'] . ': the e-mail carries the code');
		pg_assert_true(strpos($cols['gift_card_email_subject'] . $cols['gift_card_email_body'], '&#') === false, $p['sku'] . ': plain text, no entity');
		pg_assert_true(isset($p['price']['USD']), $p['sku'] . ': a USD price');
		pg_assert_true(is_file($dir . $p['image']), $p['sku'] . ': its picture ships with the template');
		pg_assert_same(1, count(array_keys($skus, $p['sku'], true)), $p['sku'] . ': one product of that SKU');
	}

	pg_assert_true(strpos(json_encode($tpl['shared']['gift_band']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the gift card band links the gift cards');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the footer links the gift cards');
	pg_assert_true(strpos(json_encode(_tpl_threads_page($tpl, 'shop')['tree']), '{{product_group_path:gift_cards}}') !== false, 'the shop\'s category links name the gift cards');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_bookshop_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-bookshop', 'google_reviews', 'home', lang('Google Reviews'));
}

function test_bookshop_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	pg_assert_same(array('forms', 'commerce'), pg_design_template_features($tpl), 'Publish switches on the forms and the shop');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version is raised');
}

// The theme pass: the corners come from the look, the tiles, notes and
// sample portraits from the palette, and the template's rules stay its own.
function test_bookshop_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	pg_assert_true(version_compare($tpl['version'], '1.4.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\brounded-pill\\b/', $json), 'no rounded-pill: the look gives the corner');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning|bg-success-subtle)\\b/', $json), 'no fixed-colour note or tile');
	pg_assert_same(false, strpos($json, '3f6212\/ffffff'), 'no forest-green sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'a neutral sample portrait');
	pg_assert_true(strpos($json, 'rounded-4 p-3 p-lg-4 bg-body border') !== false, 'the Cards & Gifts tile is the outlined page');
	// The family's rules come from the family file through the reader, never
	// a copy in the template's own styles.
	$styles = json_decode($tpl['assets']['css'], true);
	$block_css = pg_designer_block_css(array('bookshop-picks', 'bookshop-excerpt', 'bookshop-readalong'));
	pg_assert_true($block_css !== '' && strpos($styles[0]['content'], $block_css) === 0, 'the family\'s rules come first, from the family file');
	pg_assert_same(0, preg_match('/\.pg-bookshop-[a-z0-9-]+/', substr($styles[0]['content'], strlen($block_css))), 'no family rule copied into the template\'s own styles');
}

// 1.5.0 (bookshop-2): the home opens on the staff picks and shows the first
// page of the book of the week, the book club reads along week by week, and
// the shop, product and events pages move where they show products and
// events; the cart and checkout stay still, every widget stays on its page.
function test_bookshop_pages_on_the_bookshop_blocks()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	pg_assert_true(version_compare($tpl['version'], '1.5.0', '>='), 'the version moved for the rebuild');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];

	foreach (array('home', 'shop', 'product', 'events', 'book_club') as $key) {
		$page = _tpl_threads_page($tpl, $key);
		$h1 = $effects = 0;
		$classes = '';
		foreach (_tpl_threads_nodes($page['tree']) as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_true($effects > 0, "$key: the page moves");
		if ($key !== 'product') pg_assert_same(1, $h1, "$key: one h1");
		preg_match_all('/(?<![\w-])pg-bookshop-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
		pg_assert_same(0, preg_match('/(?<![\w-])(rounded-pill|opacity-\d+|bg-opacity-\d+)(?![\w-])/', $classes), "$key: no pill or see-through class");
	}

	$want = array(
		'home'      => array('home_picks', 'home_bestsellers', 'home_new', 'home_stationery', 'home_events', 'google_reviews', 'home_posts'),
		'shop'      => array('shop_catalog'),
		'product'   => array('product_detail', 'product_reviews', 'product_questions'),
		'cart'      => array('cart'),
		'checkout'  => array('checkout'),
		'order'     => array('order_view'),
		'events'    => array('events_list'),
		'book_club' => array('club_form'),
	);
	foreach ($want as $key => $widgets) {
		$order = _tpl_threads_order(_tpl_threads_page($tpl, $key)['tree']);
		foreach ($widgets as $w) pg_assert_true(in_array($w, $order, true), "$key places $w");
	}
	foreach (array('cart', 'checkout', 'order') as $key) {
		foreach (_tpl_threads_nodes(_tpl_threads_page($tpl, $key)['tree']) as $n) {
			pg_assert_false(isset($n['props']['_fx']), "$key stays still");
		}
	}

	// Home: the staff picks hold the h1 and the book of the week's cover, the
	// first page has its own cover, the dropped letter and four facts, and
	// the pick's "Read the first page" opens it.
	$home = _tpl_threads_page($tpl, 'home');
	$covers = $dropcaps = $facts = 0;
	$first_page = false;
	foreach (_tpl_threads_nodes($home['tree']) as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-bookshop-cover ') !== false) {
			$covers++;
			pg_assert_contains('{{product_group_image:', $n['props']['src'], 'a cover is a shelf\'s picture');
		}
		if (strpos($cls, ' pg-bookshop-dropcap ') !== false) $dropcaps++;
		if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'dt') $facts++;
		if ((isset($n['props']['id']) ? $n['props']['id'] : '') === 'first-page') $first_page = true;
	}
	pg_assert_same(2, $covers, 'the book of the week\'s cover and the first page\'s');
	pg_assert_same(1, $dropcaps, 'the opening page drops its first letter');
	pg_assert_same(4, $facts, 'four facts of the book');
	pg_assert_true($first_page, 'the first page has its anchor');
	$json = json_encode($home['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($json, '"text":"' . lang('Read the first page') . '","href":"#first-page"') !== false, 'the pick opens the first page');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\bpg-bookshop-price\b/', $json), 'no price for a book the catalogue does not hold');

	// The three picks beside it are a listing of their own group: the
	// product's cover, name, description and address, with the shelf and who
	// picked it tied to the product by SKU.
	$groups = $tpl['catalog']['groups'];
	$picks = array();
	foreach ($groups['staff_picks']['products'] as $p) $picks[] = $p['sku'];
	pg_assert_same(3, count($picks), 'three picks');
	$w = $tpl['widgets']['home_picks'];
	pg_assert_same('{{product_group:staff_picks}}', $w['config']['product_group_id'], 'the listing shows the picks');
	pg_assert_same(3, $w['config']['max_results'], 'three cards at most');
	$bound = $words = array();
	$classes = '';
	foreach (_tpl_threads_nodes($w['tree']) as $n) {
		$props = $n['props'];
		$classes .= ' ' . ($props['cssClass'] ?? '');
		$b = $props['_bindings'] ?? array();
		foreach (array('text', 'href', 'src') as $k) {
			if (isset($b[$k])) $bound[] = $b[$k];
		}
		if (($b['show_if'] ?? '') === '__name') $words[$props['_bindParams']['show_if']['value']][] = $props['text'];
	}
	foreach (array('__short_description', '__image_url', '__description', '__detail_url') as $token) {
		pg_assert_true(in_array($token, $bound, true), "a pick shows $token");
	}
	pg_assert_same($picks, array_keys($words), 'each pick has words of its own');
	foreach (array('notebooks', 'pens', 'cards') as $i => $shelf) {
		$skus = array();
		foreach ($groups[$shelf]['products'] as $p) $skus[] = $p['sku'];
		pg_assert_true(in_array($picks[$i], $skus, true), $picks[$i] . " stands on $shelf");
		pg_assert_same(2, count($words[$picks[$i]]), $picks[$i] . ': its shelf and who picked it');
		pg_assert_same($groups[$shelf]['title'], $words[$picks[$i]][0], $picks[$i] . ' names its shelf');
	}
	preg_match_all('/(?<![\w-])pg-bookshop-[a-z0-9-]+(?![\w-])/', $classes, $m);
	foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "a pick: the rule of $c ships");
	pg_assert_contains('stretched-link', $classes, 'the whole card opens the product');
	// The words are the shop's description, not what the person named under
	// them said: no quotation, and no box when a product has none.
	foreach (_tpl_threads_nodes($w['tree']) as $n) {
		pg_assert_true(($n['props']['tag'] ?? '') !== 'blockquote', 'a pick quotes nobody');
	}
	pg_assert_true(strpos($classes, 'fst-italic') === false && strpos($classes, 'pg-bookshop-talker') === false, 'nor is it drawn as a quotation');
	pg_assert_contains('pg-hide-if-empty', $classes, 'the description\'s box goes when it is empty');

	// The book club reads along: four weeks, the numbers hidden from a
	// screen reader, one "This week"; its button opens the sign-up, and the
	// meeting names a weekday, no date.
	$club = _tpl_threads_page($tpl, 'book_club');
	$weeks = $this_week = 0;
	$join = false;
	foreach (_tpl_threads_nodes($club['tree']) as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-bookshop-week ') !== false) {
			$weeks++;
			pg_assert_same(array(array('name' => 'aria-hidden', 'value' => 'true')), $n['props']['_attrs'], 'a week\'s number is hidden from a screen reader');
		}
		if ((isset($n['props']['text']) ? $n['props']['text'] : '') === lang('This week')) $this_week++;
		if ((isset($n['props']['id']) ? $n['props']['id'] : '') === 'join') $join = true;
	}
	pg_assert_same(4, $weeks, 'four weekly readings');
	pg_assert_same(1, $this_week, 'one week is this week');
	pg_assert_true($join, 'the sign-up has its anchor');
	$json = json_encode($club['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($json, '"text":"' . lang('Join the book club') . '","href":"#join"') !== false, 'Join the book club opens the sign-up');
	pg_assert_contains(lang('We meet on Thursday evenings at 19:00; the next date is on the events page.'), $json, 'the meeting as the welcome e-mail gives it');
}
