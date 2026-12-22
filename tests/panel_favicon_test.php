<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's favicon (includes/fn/panel_favicon.php): every row
 * the main menu's file switch marks has a drawing, each tile is well-formed
 * SVG in one colour set with white at 3:1 or more, the dot (top right, white
 * ring) is the only difference of the unread variant, the visitor screens wear the site's icon and the old icon
 * folder is on the Cleanup list.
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

/**
 * The slots output_menu()'s file switch marks, and the menu_icon names each
 * slot can carry, read from the source.
 *
 * @return array slot => list of menu_icon names
 */
function pg_test_favicon_switch_rows()
{
	$menu = pg_test_function_source('output_menu');
	$start = strpos($menu, 'switch ($file_name) {');
	$end = strpos($menu, 'PAGE DESIGN STUDIO > Other', $start);
	pg_assert_true(($start !== false) && ($end !== false), 'the switch is there');

	preg_match_all('/\$active_menu = ([^;]+);/', substr($menu, $start, $end - $start), $assignments);
	$slots = array();
	foreach ($assignments[1] as $expression) {
		preg_match_all('/\b(\d+)\b/', $expression, $numbers);
		foreach ($numbers[1] as $number) {
			// The role numbers of a ternary are not slots.
			if (strpos($expression, "role'] < " . $number) === false && strpos($expression, "role'] <= " . $number) === false) {
				$slots[(int) $number] = array();
			}
		}
	}

	preg_match_all("/\\\$menu_items\\[(\\d+)\\]\\['menu_icon'\\] = ([^;]+);/", $menu, $icons, PREG_SET_ORDER);
	foreach ($icons as $icon) {
		preg_match_all("/'([a-z_]+)'/", $icon[2], $names);
		if (isset($slots[(int) $icon[1]])) {
			$slots[(int) $icon[1]] = array_merge($slots[(int) $icon[1]], $names[1]);
		}
	}

	// Slots 30 and 31 are built by their own functions.
	foreach (array(30 => 'pg_chat_menu_row', 31 => 'pg_data_menu_row') as $slot => $function) {
		if (isset($slots[$slot]) && preg_match("/'menu_icon'\\s*=>\\s*'([a-z_]+)'/", pg_test_function_source($function), $match)) {
			$slots[$slot][] = $match[1];
		}
	}

	return $slots;
}

function test_panel_favicon_every_switch_row_has_a_drawing()
{
	$slots = pg_test_favicon_switch_rows();
	pg_assert_true(count($slots) > 15, 'the switch names its rows');

	$missing = array();
	foreach ($slots as $slot => $names) {
		if (!$names) {
			$missing[] = $slot . ': no menu_icon';
		}
		foreach ($names as $name) {
			if (pg_panel_favicon_drawing($name) === '') {
				$missing[] = $slot . ': ' . $name;
			}
		}
	}

	pg_assert_same(array(), $missing, 'every row the switch marks has a favicon drawing');
}

function test_panel_favicon_menu_records_the_switch_row()
{
	$menu = pg_test_function_source('output_menu');
	$switch = strpos($menu, 'switch ($file_name) {');
	$record = strpos($menu, 'pg_panel_favicon_row(pg_panel_favicon_slot_row($active_menu, $menu_items));');

	pg_assert_true(($record !== false) && ($record > $switch), 'output_menu() records the row after its switch');

	$items = array(10 => array('menu_icon' => 'orders'), 2 => array('menu_icon' => 'pages'));
	pg_assert_same(array('icon' => 'orders', 'tone' => 'ecommerce'), pg_panel_favicon_slot_row(10, $items));
	pg_assert_same(array('icon' => 'pages', 'tone' => 'content'), pg_panel_favicon_slot_row(2, $items));
	pg_assert_same(array('icon' => 'dashboard', 'tone' => 'top'), pg_panel_favicon_slot_row('', $items), 'no row: Dashboard');
	pg_assert_same(array('icon' => 'dashboard', 'tone' => 'top'), pg_panel_favicon_slot_row(22, $items), 'a row not built: Dashboard');
}

/**
 * The WCAG contrast ratio of two #rrggbb colours.
 *
 * @param string $a
 * @param string $b
 * @return float
 */
function pg_test_favicon_contrast($a, $b)
{
	$luminance = function ($hex) {
		$hex = ltrim($hex, '#');
		$channels = array();
		for ($i = 0; $i < 6; $i += 2) {
			$c = hexdec(substr($hex, $i, 2)) / 255;
			$channels[] = ($c <= 0.04045) ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
		}

		return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
	};
	$la = $luminance($a);
	$lb = $luminance($b);

	return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

function test_panel_favicon_white_reads_on_every_tone()
{
	pg_assert_true(abs(pg_test_favicon_contrast('#ffffff', '#000000') - 21) < 0.001, 'the contrast formula');

	foreach (pg_panel_favicon_tones() as $tone => $fill) {
		pg_assert_true((bool) preg_match('/^#[0-9a-f]{6}$/', $fill), $tone . ' is one #rrggbb colour');
		pg_assert_true(pg_test_favicon_contrast('#ffffff', $fill) >= 3, $tone . ' (' . $fill . ') keeps white at 3:1 or more');
	}
}

function test_panel_favicon_tiles_are_well_formed_in_one_colour_set()
{
	$names = array('dashboard', 'flows', 'data', 'workspace', 'notes', 'mail', 'pages', 'folders', 'calendars', 'forms', 'design', 'orders', 'products', 'catalog', 'offers', 'shipping', 'erp', 'statistics', 'contacts', 'chat', 'communication', 'users', 'tools');

	foreach (pg_panel_favicon_tones() as $tone => $fill) {
		foreach ($names as $name) {
			$svg = pg_panel_favicon_svg($name, $tone, true);
			$previous = libxml_use_internal_errors(true);
			$document = new DOMDocument();
			$loaded = $document->loadXML($svg);
			libxml_clear_errors();
			libxml_use_internal_errors($previous);

			pg_assert_true($loaded, $tone . '/' . $name . ' is well-formed XML');
			pg_assert_false(strpos($svg, 'prefers-color-scheme') !== false, $tone . '/' . $name . ' has no colour-scheme switch');
			pg_assert_false(strpos($svg, '@media') !== false, $tone . '/' . $name . ' has no media rule');
			pg_assert_true(strpos($svg, '.b,.h{fill:' . $fill . '}.i{stroke:#fff}.f,.t{fill:#fff}') !== false, $tone . '/' . $name . ' tile in the tone, drawing white');
			pg_assert_false((bool) preg_match('/data-m=|data-l=|pathLength|animation-delay|pg-mi-|data-pg-day/', $svg), $tone . '/' . $name . ' carries no motion or live marks');
		}
	}
}

function test_panel_favicon_tile_has_no_edge_and_a_bold_drawing()
{
	$svg = pg_panel_favicon_svg('pages', 'content');
	pg_assert_true(strpos($svg, '<rect class="b" width="24" height="24" rx="6"/>') !== false, 'the full tile');
	pg_assert_false((bool) preg_match('/\.b\{[^}]*stroke/', $svg), 'no edge line on the tile');
	pg_assert_true(strpos($svg, '<g class="i" transform="translate(2 2) scale(.833)" fill="none" stroke-width="2.8"') !== false, 'the drawing at 83 %, stroke 2.8');
	pg_assert_true(strpos(pg_panel_favicon_svg('calendars', 'content'), 'class="t"') !== false, 'the Calendars day is white text');
	pg_assert_same(pg_panel_favicon_svg('dashboard', 'top'), pg_panel_favicon_svg('no_such_icon', 'no_such_tone'), 'unknown: the Dashboard tile');
}

function test_panel_favicon_dot_is_the_only_difference()
{
	foreach (array('pages', 'orders', 'erp', 'workspace', 'tools') as $name) {
		$plain = pg_panel_favicon_svg($name, 'top');
		$dot = pg_panel_favicon_svg($name, 'top', true);

		pg_assert_true($plain !== $dot, $name . ' with the dot differs');
		pg_assert_same($plain, str_replace(pg_panel_favicon_dot(), '', $dot), $name . ' differs only by the dot');
	}
}

function test_panel_favicon_dot_sits_top_right_with_a_white_ring()
{
	$document = new DOMDocument();
	pg_assert_true($document->loadXML('<svg xmlns="http://www.w3.org/2000/svg">' . pg_panel_favicon_dot() . '</svg>'), 'the dot is well-formed');
	$circle = $document->getElementsByTagName('circle')->item(0);
	$cx = (float) $circle->getAttribute('cx');
	$cy = (float) $circle->getAttribute('cy');
	$r = (float) $circle->getAttribute('r');
	$ring = (float) $circle->getAttribute('stroke-width');

	pg_assert_true(($cx >= 18) && ($cy <= 6), 'top right');
	pg_assert_true($r <= 4, 'small');
	pg_assert_same('#e5484d', $circle->getAttribute('fill'), 'red');
	pg_assert_same('#fff', $circle->getAttribute('stroke'), 'white ring');
	pg_assert_true($ring >= 1.2, 'the ring is drawn');
	pg_assert_true(($cx + $r + ($ring / 2) <= 24) && ($cy - $r - ($ring / 2) >= 0), 'the ring stays inside the tile');
}

/**
 * A main menu as output_menu() draws it: rows a#menu_item_N, the open one
 * with the active class, a pg-menu-badge in a row with a count.
 *
 * @param string $active the row id marked active, '' for none
 * @param array  $counts row ids carrying a count
 * @return string
 */
function pg_test_favicon_menu($active, $counts)
{
	$html = '<div class="pg-menu-main list-group">';
	foreach (array('0', '5', '10', '22', '2') as $id) {
		$html .= '<a id="menu_item_' . $id . '" data-pg-menu-panel="menu_panel_' . $id . '" class="list-group-item list-group-item-action border-0 no-popover pg-menu-parent' . (($id === $active) ? ' active' : '') . '" title="Row" href="/pinegrap/x.php">'
			. '<span class="pg-mi-tile"><svg viewBox="0 0 24 24"><path d="M1 1h2"/></svg></span><span class="list-group-text">Row</span>'
			. (in_array($id, $counts, true) ? '<span class="pg-menu-badge badge rounded-pill theme-danger">3</span>' : '')
			. '</a>';
	}
	// A panel entry carries the same pill as its row.
	$html .= '</div><div class="pg-menu-panels"><div id="menu_panel_10"><a class="active" href="#">Orders<span class="pg-menu-badge badge">3</span></a></div></div>';

	return $html;
}

function test_panel_favicon_dot_follows_only_the_own_row()
{
	pg_assert_true(pg_panel_favicon_own_row_count(pg_test_favicon_menu('10', array('10'))), 'own row with a count: dot');
	pg_assert_false(pg_panel_favicon_own_row_count(pg_test_favicon_menu('2', array('10', '22', '5'))), 'other rows\' counts: no dot');
	pg_assert_false(pg_panel_favicon_own_row_count(pg_test_favicon_menu('0', array('5', '10', '22'))), 'Dashboard with menu counts: no dot from the menu');
	pg_assert_false(pg_panel_favicon_own_row_count(pg_test_favicon_menu('', array('5', '10'))), 'no row of its own: no dot from the menu');
	pg_assert_false(pg_panel_favicon_own_row_count(''), 'no menu');

	// The server prints the starting state from the own row only.
	$header = pg_test_function_source('output_header');
	pg_assert_true(strpos($header, 'pg_panel_favicon_own_row_count($output_menu)') !== false, 'output_header() asks for the own row');
	pg_assert_false(strpos($header, "strpos(\$output_menu, 'pg-menu-badge')") !== false, 'no longer any count in the menu');
}

function test_panel_favicon_script_follows_the_own_row_and_the_bell()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_true(strpos($js, "var unread = (pgFaviconBellUnread > 0) || pgFaviconOwnRowCount();") !== false, 'the bell or the own row');
	pg_assert_true(strpos($js, "'#menu .pg-menu-main a.list-group-item.active[id^=\"menu_item_\"] .pg-menu-badge'") !== false, 'the own row is the active main row');
	pg_assert_false(strpos($js, "document.querySelector('#menu .pg-menu-badge')") !== false, 'no longer any count in the menu');
	pg_assert_false(strpos($js, 'data-pg-favicon-media') !== false, 'no colour-scheme rewrite');
}

function test_panel_favicon_links()
{
	$links = pg_panel_favicon_links(array('icon' => 'orders', 'tone' => 'ecommerce'), false, '/pinegrap');

	pg_assert_true(strpos($links, '<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,') === 0, 'the SVG first');
	pg_assert_true(strpos($links, 'href="/pinegrap/assets/images/icon-192.png"') !== false, 'the app icon fallback');
	pg_assert_true(strpos($links, '<link rel="apple-touch-icon"') !== false, 'apple-touch-icon');
	pg_assert_true(strpos($links, 'data-pg-favicon-dot=') !== false, 'the dot for the script');
	pg_assert_false(strpos($links, 'data-pg-favicon-media') !== false, 'no colour-scheme rule for the script');
	pg_assert_false(strpos($links, 'assets/icons') !== false, 'no old icon files');
}

function test_panel_favicon_visitor_screens_take_the_site_icon()
{
	// The way in and out: the site's icon even for signed-in staff.
	foreach (array('get_login.php', 'mfa.php', 'set_password.php', 'get_set_password.php', 'device_limit.php', 'oauth.php', 'logout.php', 'kiosk.php', 'picker_frame.php') as $script) {
		pg_assert_true(pg_panel_favicon_visitor_screen($script, false), $script . ' signed out');
		pg_assert_true(pg_panel_favicon_visitor_screen($script, true), $script . ' as staff');
	}

	// Any other screen of that frame: the sign-in at a panel address and a
	// visitor form for everyone else, the tile for staff.
	foreach (array('view_pages.php', 'book_with.php', 'print_order.php') as $script) {
		pg_assert_true(pg_panel_favicon_visitor_screen($script, false), $script . ' signed out');
		pg_assert_false(pg_panel_favicon_visitor_screen($script, true), $script . ' as staff');
	}

	pg_assert_same('', pg_panel_favicon_secure_links('/pinegrap/install/index.php', false, '/pinegrap'), 'installing: no icon');
	pg_assert_true(strpos(pg_panel_favicon_secure_links('/pinegrap/print_order.php', true, '/pinegrap'), 'data:image/svg+xml,') !== false, 'staff screen: the tile');

	$header = pg_test_function_source('output_header_secure');
	pg_assert_true(strpos($header, 'pg_panel_favicon_secure_links(') !== false, 'the secure header asks');
}

function test_panel_favicon_premium_screen_keeps_the_app_icon()
{
	pg_assert_true(strpos(pg_test_function_source('license_check'), "'favicon' => 'app'") !== false, 'license_check() asks for the app icon');
	pg_assert_true(strpos(pg_test_function_source('output_header'), "pg_panel_favicon_app_links(") !== false, 'output_header() prints it');
}

function test_panel_favicon_old_icons_on_clean_up_list()
{
	pg_assert_true(in_array('assets/icons', pg_clean_up_file_list(), true), 'assets/icons is on the Cleanup list');
	pg_assert_false(file_exists(PG_FUNCTIONS_DIR . '/assets/icons'), 'and gone from the tree');
}

function test_panel_favicon_secure_title_names_the_site_on_visitor_screens()
{
	$software = 'Pinegrap 2026.11 | ';

	// A visitor screen: the site's name, no software and no version.
	pg_assert_same('Login - Kodpen Shop', pg_panel_secure_title('Login', true, '  Kodpen Shop ', 'example.com', $software), 'the organization name, trimmed');
	pg_assert_same('Login - example.com', pg_panel_secure_title('Login', true, '   ', 'example.com', $software), 'the host when the name is empty');
	pg_assert_same('Login - example.com', pg_panel_secure_title('Login', true, null, 'example.com', $software), 'the host when the name is missing');
	pg_assert_same('Kodpen Shop', pg_panel_secure_title('', true, 'Kodpen Shop', 'example.com', $software), 'no screen name');
	pg_assert_same('Connect &lt;/title&gt; - A &amp; B &lt;x&gt;', pg_panel_secure_title('Connect </title>', true, 'A &amp; B <x>', 'example.com', $software), 'escaped as the screen name is');

	// A staff screen keeps the title it had.
	pg_assert_same('System Information - Pinegrap 2026.11 | example.com', pg_panel_secure_title('System Information', false, 'Kodpen Shop', 'example.com', $software), 'staff: software and host');
	pg_assert_same('System Information -  | example.com', pg_panel_secure_title('System Information', false, 'Kodpen Shop', 'example.com', ' | '), 'staff, private label');

	pg_assert_same('Kodpen Shop', pg_panel_secure_site_name('Kodpen Shop', 'example.com'), 'site name');
	pg_assert_same('example.com', pg_panel_secure_site_name('', 'example.com'), 'site name falls back to the host');
}

function test_panel_favicon_secure_visitor_follows_the_icon_rule()
{
	pg_assert_true(pg_panel_secure_visitor('/pinegrap/get_login.php', true), 'sign-in, staff');
	pg_assert_true(pg_panel_secure_visitor('/pinegrap/print_order.php', false), 'other screen, signed out');
	pg_assert_false(pg_panel_secure_visitor('/pinegrap/print_order.php', true), 'other screen, staff');
	pg_assert_false(pg_panel_secure_visitor('/pinegrap/install/index.php', false), 'installing');
	pg_assert_false(pg_panel_secure_visitor('C:\\www\\pinegrap\\install\\index.php', false), 'installing, Windows path');

	$header = pg_test_function_source('output_header_secure');
	pg_assert_true(strpos($header, 'pg_panel_secure_title(') !== false, 'the secure header writes the title through the helper');
	pg_assert_false(strpos($header, 'content="Pinegrap CMS"') !== false, 'the application name is not fixed to the software');
}

// Under a private label the browser's fallback icon and the home screen's
// are the brand's logo: the shipped app icon is Pinegrap's own mark.
function test_panel_favicon_private_label_app_icon()
{
	$links = pg_panel_favicon_app_links('/pinegrap', '/files/acme "logo".svg');

	pg_assert_true(strpos($links, 'icon-192.png') === false, 'not the software\'s mark');
	pg_assert_same(
		'<link rel="icon" href="/files/acme &quot;logo&quot;.svg"><link rel="apple-touch-icon" href="/files/acme &quot;logo&quot;.svg">',
		$links);
	pg_assert_contains('/pinegrap/assets/images/icon-192.png', pg_panel_favicon_app_links('/pinegrap', ''), 'no private label: the app icon');

	pg_assert_same('/a.png', pg_panel_favicon_brand_logo(true, ' /a.png '));
	pg_assert_same('', pg_panel_favicon_brand_logo(false, '/a.png'), 'the card is off');
	pg_assert_same('', pg_panel_favicon_brand_logo(true, ''), 'no logo');
}
