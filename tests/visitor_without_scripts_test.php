<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a visitor whose browser gives the site less than it expects still
 * gets: no scripts, a content blocker that keeps the cookie notice's script
 * away, the browser inside an app that refuses the clipboard, and a form sent
 * after its session has ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

// A stylesheet with comments out and white space as the minifier leaves it.
function visitor_without_scripts_css($file)
{
	$css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	return preg_replace(array('/\s+/', '/\s*([{};])\s*/'), array(' ', '$1'), $css);
}

function test_visitor_without_scripts_classic_site()
{
	foreach (array('livesite.src.css', 'livesite.min.css', 'frontend.src.css', 'frontend.min.css') as $file) {
		$css = visitor_without_scripts_css($file);

		pg_assert_contains('@media (scripting: none){ul.software_menu, .software_catalog_detail .slides img{visibility: visible !important;}', $css, "$file: the menu");
		pg_assert_contains('.masonry, .masonryFlyIn .masonry-item{opacity: 1 !important;transform: none !important;}', $css, "$file: products and articles");
		pg_assert_contains('.masonry-item{position: static !important;}', $css, "$file: not all in one place");
		pg_assert_contains('.masonry-loader{display: none !important;}', $css, "$file: no spinner that never ends");
		pg_assert_contains('.background-image-holder > img{display: block !important;', $css, "$file: a section's picture");
		pg_assert_contains('.credit_debit_card{display: block !important;}', $css, "$file: the card fields");
		pg_assert_contains('.mobile-toggle{display: none !important;}', $css, "$file: the phone's menu stands open");
		pg_assert_same(substr_count($css, '{'), substr_count($css, '}'), "$file: every block is closed");
	}
}
