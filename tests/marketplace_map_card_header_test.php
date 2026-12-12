<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Matched products card's header on the Marketplaces screen
 * (marketplace_settings.php): the links to Marketplace Products come from
 * one list, drawn as quiet buttons from 576 px and as the "More actions"
 * menu under it, so the header keeps one row on a phone; Send all now posts
 * the same names as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');

if (!function_exists('lang')) {
	function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
}

function marketplace_map_card_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
	$at = strpos($source, '$map_links = pg_marketplace_map_links(');
	pg_assert_true($at !== false, 'the Matched products card is there');

	return substr($source, $at, strpos($source, '/* ------------------------------------------------------------ webhook */', $at) - $at);
}

function test_marketplace_map_links_all_four_in_order()
{
	$links = pg_marketplace_map_links(7, true, true, true);
	pg_assert_same(
		array(
			'marketplace_products.php?account=7&mode=shop',
			'marketplace_products.php?account=7',
			'marketplace_products.php?account=7&mode=listings',
			'marketplace_products.php?account=7&mode=repricing',
		),
		array_column($links, 'href')
	);
	pg_assert_same(array('bi-shop', 'bi-boxes', 'bi-tags', 'bi-graph-down-arrow'), array_column($links, 'icon'));
	pg_assert_same(array('Products in this shop', 'Match in bulk with pictures', 'Listings', 'Repricing'), array_column($links, 'label'));
}

function test_marketplace_map_links_only_what_the_marketplace_can()
{
	pg_assert_same(
		array('marketplace_products.php?account=3&mode=shop'),
		array_column(pg_marketplace_map_links('3', false, false, false), 'href')
	);
	pg_assert_same(
		array('marketplace_products.php?account=3&mode=shop', 'marketplace_products.php?account=3&mode=listings'),
		array_column(pg_marketplace_map_links(3, false, true, false), 'href')
	);
}

function test_marketplace_map_card_send_all_posts_the_same_names()
{
	preg_match_all('/name="([a-z_]+)"/', marketplace_map_card_source(), $found);
	$names = array_values(array_unique($found[1]));
	sort($names);
	pg_assert_same(array('account_id', 'mp_action'), $names);
	pg_assert_true(strpos(marketplace_map_card_source(), 'value="push_all"') !== false, 'Send all now still posts push_all');
}

function test_marketplace_map_card_header_folds_links_into_a_menu_on_a_phone()
{
	$card = marketplace_map_card_source();
	pg_assert_same(1, substr_count($card, 'class="pg-button pg-button-quiet pg-button-sm" href='), 'one link button, drawn for each link');
	pg_assert_true(strpos($card, 'class="d-none sm:d-contents"') !== false, 'the link buttons show from 576 px, in the same row as Send all now');
	pg_assert_true(strpos($card, 'class="pg-menu-wrap sm:d-none"') !== false, 'the menu shows under 576 px');
	pg_assert_true(strpos($card, 'mode=listings') === false && strpos($card, 'mode=repricing') === false, 'no link is written by hand beside the list');
}
