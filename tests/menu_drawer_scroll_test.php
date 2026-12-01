<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the main menu's list scrolls and lays out its entries
 * (assets/css/backend.src.css): the phone drawer keeps a scroll to itself,
 * and a panel entry with a long name wraps instead of being cut off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function menu_drawer_scroll_test_css()
{
	return file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');
}

// The body of every @media block whose query is exactly $query.
function menu_drawer_scroll_test_media_bodies($css, $query)
{
	$bodies = array();
	$offset = 0;
	$needle = '@media ' . $query . ' {';

	while (($start = strpos($css, $needle, $offset)) !== false) {
		$open = $start + strlen($needle);
		$depth = 1;
		$i = $open;
		$length = strlen($css);
		while ($i < $length && $depth > 0) {
			if ($css[$i] === '{') {
				$depth++;
			} elseif ($css[$i] === '}') {
				$depth--;
			}
			$i++;
		}
		$bodies[] = substr($css, $open, $i - $open - 1);
		$offset = $i;
	}

	return $bodies;
}

// Scrolled past the end of its list, the open drawer used to hand the scroll
// on to the page under the scrim, which moved behind it.
function test_menu_drawer_keeps_its_scroll()
{
	$css = menu_drawer_scroll_test_css();
	$below_lg = false;

	foreach (menu_drawer_scroll_test_media_bodies($css, 'only screen and (max-width: 1023.98px)') as $body) {
		if (preg_match('/(^|\}|\*\/)\s*#menu \.menu-body\s*\{[^}]*overscroll-behavior:\s*contain;/', $body)) {
			$below_lg = true;
		}
	}

	pg_assert_true($below_lg, 'below lg the drawer\'s list contains its overscroll');
	pg_assert_true((bool) preg_match('/(^|\})\s*\.menu-drawer-only #menu \.menu-body\s*\{[^}]*overscroll-behavior:\s*contain;/m', $css), 'a drawer-only screen\'s drawer contains its overscroll too');
}

// Panel entries carry Bootstrap's button classes, whose white-space is
// nowrap: a long name ("Öne Çıkan ve Yeni Öğeleri Düzenle") ran past the
// panel's edge and was cut off mid-word instead of wrapping beside its icon.
function test_menu_panel_entry_wraps_a_long_name()
{
	$css = menu_drawer_scroll_test_css();

	pg_assert_true((bool) preg_match('/(^|\})\s*#menu \.menu-body \.pg-menu-panel-body > a\s*\{[^}]*white-space:\s*normal;/m', $css), 'a panel entry wraps its name');
	pg_assert_true((bool) preg_match('/\.pg-menu-panel-body > a \.pg-menu-entry-label\s*\{[^}]*white-space:\s*nowrap;/', $css), 'a System tools entry\'s label still ends in an ellipsis');
}
