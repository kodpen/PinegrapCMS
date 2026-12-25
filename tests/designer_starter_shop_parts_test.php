<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two shop starters of the designer (_buildStarterTree(), "Load
 * Default Layout", also what the design templates' 'starter' widgets get):
 * the catalog listing's product card kept its three buttons on one line, so
 * between 576 and 991px Add to Cart stuck out of every card and scrolled the
 * page sideways at 768px; the cart link's count badge sat on the button's
 * top corner, half above it, and was cut by the top of the page; the product
 * page and the product card placed no reference price line, which the
 * gallery's product page starters draw under the price.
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

// The text of one `case '<kind>':` block of _buildStarterTree().
function _test_starter_case($kind)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, "            case '" . $kind . "': {");
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n            case '", $start + 10);
	return substr($source, $start, ($end === false) ? 4000 : $end - $start);
}

// The product card's action row wraps, and Add to Cart keeps its label on
// one line.
function test_catalog_listing_starter_buttons_wrap()
{
	$case = _test_starter_case('catalog_listing');

	pg_assert_contains("cssClass: 'd-flex flex-wrap gap-2 mt-2', customName: _sdT('Action buttons')", $case, 'action row wraps');
	pg_assert_true((bool) preg_match("/cssClass: 'text-nowrap',\\s*text: _sdT\\('Add to Cart'\\)/", $case), 'Add to Cart label on one line');
}

// The cart link's count sits inside the button, not on its top corner.
function test_cart_link_starter_badge_inside_button()
{
	$case = _test_starter_case('cart_link');

	pg_assert_true($case !== '', 'cart_link starter found');
	pg_assert_true(strpos($case, "'position-absolute top-0 start-100 translate-middle badge") === false, 'no corner badge');
	pg_assert_contains("cssClass: 'badge rounded-pill text-bg-danger',\n                            _bindings: { text: '__cart_count'", $case, 'count badge in the button');
}

// The product page and the listing's card draw the reference price line right
// under the price: the label, then the amount, small and muted, in an element
// that goes when both are empty. One box holds the price and the line and
// carries the space below, so a product without a line keeps its gap.
function test_default_layouts_draw_reference_price_line()
{
	$boxes = array('catalog_item_view' => 'mb-3', 'catalog_listing' => 'mb-auto');

	foreach ($boxes as $kind => $space) {
		$case = _test_starter_case($kind);
		$line = "/createNode\\('semantic', \\{ tag: 'div', cssClass: '" . $space . "', customName: _sdT\\('Price'\\) \\}, \\[\\s*"
			. "createNode\\('content', \\{ contentType: 'paragraph',\\s*text: _sdMoney\\(0\\), cssClass: '[^']* mb-0',\\s*_bindings: \\{ text: '__price_formatted' \\} \\}\\),\\s*"
			. "createNode\\('semantic', \\{ tag: 'div', cssClass: 'pg-hide-if-empty small text-body-secondary',\\s*customName: _sdT\\('Reference Price'\\) \\}, \\[\\s*"
			. "createNode\\('semantic', \\{ tag: 'span', cssClass: 'me-1', customName: _sdT\\('Label'\\),\\s*text: _sdT\\('Lowest price of the last 30 days'\\),\\s*_bindings: \\{ text: '__reference_label' \\} \\}\\),\\s*"
			. "createNode\\('semantic', \\{ tag: 'span', cssClass: '', customName: _sdT\\('Price'\\),\\s*text: _sdMoney\\(0\\),\\s*_bindings: \\{ text: '__reference_price' \\} \\}\\)\\s*\\]\\)" . (($kind === 'catalog_listing') ? ',\s*\/\/ A sold-out' : '\s*\]\)') . '/';
		pg_assert_same(1, preg_match($line, $case), $kind . ': the line under the price, in one box with it');
		pg_assert_same(1, substr_count($case, "'__reference_price'"), $kind . ': one line');
	}
}
