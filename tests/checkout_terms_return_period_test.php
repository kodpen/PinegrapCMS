<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the return sentence of the checkout's default order terms
 * (pg_return_terms_text()): the number of each shop, no number for a shop
 * that takes nothing back, the page's language, and the places that draw it:
 * the starter tree and its JavaScript twin, the window drawn for a page
 * without one, the token and the designer's binding list and canvas.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The sentence of a shop in one language: own period, legal period, country.
function checkout_terms_return_period_test_text($own, $legal, $country, $language = 'en')
{
	return pg_tr_hold_language($language, function () use ($own, $legal, $country) {
		return pg_return_terms_text(pg_return_period_from($own, $legal, $country));
	});
}

// Every node of a tree bound to the sentence.
function checkout_terms_return_period_test_nodes($node, array &$found)
{
	if (($node['props']['_bindings']['text'] ?? '') === '__return_terms') {
		$found[] = $node;
	}

	foreach ((array) ($node['children'] ?? array()) as $child) {
		checkout_terms_return_period_test_nodes($child, $found);
	}
}

// 7, 14, 100, one day and none: the longer period, and the word "right" only
// where a listed law gives exactly that number.
function test_checkout_terms_name_the_period_a_buyer_has()
{
	$first = 'Digital products cannot be returned once downloaded. ';
	$cases = array(
		array('', '', 'DE', 'For physical products you have the right to withdraw within 14 days of delivery.'),
		array('-1', '', 'BR', 'For physical products you have the right to withdraw within 7 days of delivery.'),
		array('0', '', 'TR', 'For physical products you have the right to withdraw within 14 days of delivery.'),
		array('100', '', 'DE', 'You can return physical products within 100 days of delivery.'),
		array('14', '', 'BR', 'You can return physical products within 14 days of delivery.'),
		array('7', '0', 'US', 'You can return physical products within 7 days of delivery.'),
		array('1', '0', 'US', 'You can return physical products within 1 day of delivery.'),
		array('', '', 'US', 'You can return physical products within 14 days of delivery.'),
	);

	foreach ($cases as $case) {
		pg_assert_same($first . $case[3], checkout_terms_return_period_test_text($case[0], $case[1], $case[2]), json_encode($case));
	}

	foreach (array('0', '-1') as $own) {
		$text = checkout_terms_return_period_test_text($own, '0', 'US');
		pg_assert_same($first . 'For physical products the rights the law gives you apply.', $text, 'own period ' . $own);
	}
}

// Turkish puts the number elsewhere and has no plural after a number.
function test_checkout_terms_period_in_another_language()
{
	$first = 'Dijital ürünler indirildikten sonra iade edilemez. ';

	pg_assert_same($first . 'Fiziksel ürünler için teslimat tarihinden itibaren 7 gün içinde cayma hakkınız bulunmaktadır.', checkout_terms_return_period_test_text('0', '', 'BR', 'tr'), '7');
	pg_assert_same($first . 'Fiziksel ürünler için teslimat tarihinden itibaren 14 gün içinde cayma hakkınız bulunmaktadır.', checkout_terms_return_period_test_text('', '', 'TR', 'tr'), '14');
	pg_assert_same($first . 'Fiziksel ürünleri teslimat tarihinden itibaren 100 gün içinde iade edebilirsiniz.', checkout_terms_return_period_test_text('100', '', 'TR', 'tr'), '100');
	pg_assert_same($first . 'Fiziksel ürünler için yasaların size tanıdığı haklar geçerlidir.', checkout_terms_return_period_test_text('-1', '0', 'US', 'tr'), 'none');

	foreach (array('de', 'es', 'fr') as $language) {
		foreach (array('0' => 14, '100' => 100) as $own => $days) {
			$text = checkout_terms_return_period_test_text((string) $own, '', 'DE', $language);
			pg_assert_same(1, preg_match_all('/\d+/', $text, $numbers), $language . ' one number');
			pg_assert_same((string) $days, $numbers[0][0], $language);
			pg_assert_false(strpos($text, '{') !== false, $language . ' no marker left');
			pg_assert_false(strpos($text, 'Digital products') === 0, $language . ' translated');
		}
		pg_assert_same(0, preg_match('/\d/', checkout_terms_return_period_test_text('0', '0', 'US', $language)), $language . ' none');
	}
}

// The starter paragraph holds the binding, not a number, and is filled at the
// draw; a saved tree with a text of its own is printed as it is.
function test_checkout_terms_starter_is_filled_at_the_draw()
{
	$found = array();
	checkout_terms_return_period_test_nodes(_eo_default_designer_tree(), $found);
	pg_assert_same(1, count($found), 'one paragraph');
	pg_assert_same(0, preg_match('/\d/', $found[0]['props']['text']), 'the text left without the binding names no number');

	// The whole static set needs a cart and a site's constants, so its one
	// line is read in the source and the replacement is run here.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(1, preg_match("/'\\^\\^__return_terms\\^\\^'\\s*=> h\\(pg_return_terms_text\\(\\)\\),/", $source), 'the token');
	$tokens = array('^^__return_terms^^' => h(pg_return_terms_text()));
	$html = _eo_replace_tokens((string) _render_tree_node($found[0], 0, 0), $tokens);
	pg_assert_contains(h(pg_return_terms_text()), $html, 'drawn');
	pg_assert_false(strpos($html, '^^') !== false, 'no raw name');

	$own = _eo_sem('p', 'small', 'Send it back within 21 days.');
	pg_assert_contains('Send it back within 21 days.', _eo_replace_tokens((string) _render_tree_node($own, 0, 0), $tokens), 'the shop\'s own text');

	pg_assert_contains('<p class="small">' . h(pg_return_terms_text()) . '</p>', _eo_default_terms_html(), 'the window of a page without one');
}

// The JavaScript twin, the binding list, and the canvas's own sentence.
function test_checkout_terms_designer_shows_the_sentence()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$found = array();
	checkout_terms_return_period_test_nodes(_eo_default_designer_tree(), $found);
	$none = 'Digital products cannot be returned once downloaded. For physical products the rights the law gives you apply.';

	pg_assert_same(1, preg_match("/_sdT\('" . preg_quote($none, '/') . "'\),\s*\{ bindings: \{ text: '__return_terms' \} \}/", $js), 'the starter twin');
	pg_assert_same(lang($none), $found[0]['props']['text'], 'the same text in both');
	pg_assert_contains("['__return_terms', ", $js, 'the binding list');
	pg_assert_contains("__return_terms: _sdSiteWord('return_terms') ||", $js, 'the canvas');
	pg_assert_contains("'return_terms'    => pg_return_terms_text(),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'), 'the shop\'s sentence');
	pg_assert_false(strpos($js, 'right to withdraw within 14 days') !== false, 'no fixed number');
}
