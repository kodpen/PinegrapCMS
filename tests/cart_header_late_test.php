<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the header's cart figures (includes/fn/cart_header_late.php):
 * the classic cart region and the Cart Link widget are drawn once the page
 * has priced the cart, so a changed product price shows in the header on the
 * page that shows it in the cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_header_late.php');

function test_cart_header_region_waits_for_the_system_region()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$held = strpos($page, 'pg_cart_region_hold($content)');
	$drawn = strpos($page, '$content = pg_system_region_fill(');
	$filled = strpos($page, 'pg_cart_region_html()');

	pg_assert_true($held !== false && $drawn !== false && $filled !== false, 'the three steps are there');
	pg_assert_true($held < $drawn && $drawn < $filled, 'the region is filled after the System Regions');
	pg_assert_contains('$content = pg_cart_link_expand_last($content, $mode, $email, $page_type);', $page, 'the widget pass leaves the Cart Link for last');
}

function test_cart_header_region_placeholder_stands_for_each_tag()
{
	pg_assert_same(array('<p>no cart</p>', ''), pg_cart_region_hold('<p>no cart</p>'), 'no tag, nothing to fill');

	list($html, $placeholder) = pg_cart_region_hold('<i><cart></cart></i><b><CART></CART></b>');
	pg_assert_same('<i>' . $placeholder . '</i><b>' . $placeholder . '</b>', $html, 'both menus');

	list(, $other) = pg_cart_region_hold('<cart></cart>');
	pg_assert_true($other !== $placeholder, 'a placeholder cannot be written beforehand');
}

function test_cart_header_link_is_held_and_put_back()
{
	$page = '<header><!--pg-placement:eyJhIjoxfQ--><!--pg-system-widget:7--></header>'
		. '<main><!--pg-system-widget:70--></main><footer><!--pg-system-widget:7--></footer>';

	list($html, $held) = pg_cart_link_hold($page, array(7, 9));
	pg_assert_same(1, count($held), 'only the widgets the page carries');
	pg_assert_same(false, strpos($html, '<!--pg-system-widget:7-->'), 'both places wait');
	pg_assert_contains('<!--pg-system-widget:70-->', $html, 'the cart does not');
	pg_assert_same($page, strtr($html, $held), 'each back in its place, with its placement');

	pg_assert_same(array($page, array()), pg_cart_link_hold($page, array()), 'nothing to hold');
}

function test_cart_header_link_waits_only_on_a_visit_with_a_cart()
{
	$session = $_SESSION ?? null;
	$get = $_GET;
	$_GET = array();
	$_SESSION = array();
	pg_assert_same(false, pg_cart_link_waits(false), 'no cart, no query');

	$_SESSION['ecommerce']['order_id'] = 5;
	pg_assert_same(defined('ECOMMERCE') && (ECOMMERCE == true), pg_cart_link_waits(false), 'a cart, where the shop is on');
	pg_assert_same(false, pg_cart_link_waits(true), 'an e-mail');

	$before = pg_seo_rendering();
	pg_seo_rendering(true);
	$waits = pg_cart_link_waits(false);
	pg_seo_rendering($before);
	pg_assert_same(false, $waits, 'a Preview or the SEO pass writes nothing');

	$_GET = $get;
	$_SESSION = $session;
}

function test_cart_header_link_knows_the_page_that_draws_a_classic_cart()
{
	pg_assert_same(true, pg_cart_region_page_drawn('<main><system></system></main>', 'shopping cart'));
	pg_assert_same(true, pg_cart_region_page_drawn('<main><system></system></main>', 'express order'));
	pg_assert_same(false, pg_cart_region_page_drawn('<main><system></system></main>', 'standard'), 'an ordinary page prices nothing');
	pg_assert_same(false, pg_cart_region_page_drawn('<main></main>', 'shopping cart'), 'no region drawn');
}
