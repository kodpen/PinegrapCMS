<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for two names on the new dashboard: the work line card's "…"
 * follows the title the card draws (pg_dash_cards_work.js), and the Sales
 * Map's shapes are no nameless links to a screen reader: the map names each
 * place as the arrows step through them (pg_dash_cards_shop.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_dashboard_v2_pipeline_menu_is_named_by_the_drawn_title()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_work.js');
	$menu = strpos($source, 'more.setAttribute("aria-label", more.getAttribute("aria-label").replace(title.textContent');
	$title = strpos($source, 'title.textContent = data.title;');

	pg_assert_true(($menu !== false) && ($title !== false) && ($menu < $title), 'renamed while the old title is still there');
}

function test_dashboard_v2_sales_map_shapes_are_no_nameless_links()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_shop.js');

	pg_assert_same(1, preg_match('/link\.setAttribute\("tabindex", "-1"\);(\s*\/\/[^\n]*)*\s*link\.setAttribute\("aria-hidden", "true"\);/', $source));
}
