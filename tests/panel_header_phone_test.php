<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel top bar at phone width (#header in
 * output_header() in includes/fn/output.php, and assets/css/backend.src.css):
 * below 768px, where the full logo no longer fits, the mascot stays as the
 * square logo and the wordmark and the page heading are hidden, and the
 * account button is the avatar itself, 34px in a 44px place, with no chevron
 * and no ground at rest, so the mascot keeps its place down to 320px; from 768px up nothing hides them. Below
 * 768px a screen names itself in one line under the breadcrumb strip instead
 * (pg_header_phone_name()), and a back arrow sits on that line, before the
 * name, instead of on a row of its own (#13284). "Ask the assistant" stays
 * on the bar from 360px up (#17370).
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

// The body of every @media block whose query is exactly $query.
function panel_header_phone_test_media_bodies($css, $query)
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

function test_panel_header_phone_keeps_the_mascot()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$narrow = false;
	$account = false;
	$chevron = false;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match('/#header \.pinegrap-logo-word,\s*#header \.pg-navhead\s*\{\s*display: none;\s*\}/', $body)) {
			$narrow = true;
		}

		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-acctbtn\s*\{([^}]*)\}/', $body, $match)
			&& (strpos($match[1], 'width: var(--pg-tap);') !== false)
			&& (strpos($match[1], 'height: var(--pg-tap);') !== false)
			&& (strpos($match[1], 'padding: 0;') !== false)) {
			$account = true;
		}

		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-acctbtn \.pg-chev\s*\{\s*display: none;\s*\}/', $body)) {
			$chevron = true;
		}
	}

	pg_assert_true($narrow, 'below md the wordmark and the page heading are hidden, the mascot stays');
	pg_assert_true($account, 'below md the account button is a square of the tap size');
	pg_assert_true($chevron, 'below md the account button has no chevron');
	pg_assert_same(array(), panel_header_phone_test_media_bodies($css, '(max-width: 389.98px)'), 'no block below 390px hides the mascot any more (#13273)');
	pg_assert_false((bool) preg_match('/\.pg-brand-item[^{]*\{[^}]*display:\s*none/', $css), 'nothing hides the logo item at any width');

	$outside = preg_replace('/@media \(max-width: 767\.98px\) \{.*?\n\}/s', '', $css);
	pg_assert_false((bool) preg_match('/\.pinegrap-logo-(mark|word)[^{]*\{[^}]*display:\s*none/', $outside), 'nothing hides the mascot or the wordmark from md up');
	pg_assert_false((bool) preg_match('/pgLogoGradientIcon/', $css), 'the icon-only crop of the old logo is gone');
}

// Below md the avatar is the button (#21788): 34px in the 44px place, no
// ground at rest, the neighbours' ground in hover, focus and while the menu
// is open. The drawer's full button is left out of every rule.
function test_panel_header_phone_account_button_is_the_avatar()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$button = '';
	$focus = false;
	$avatar = false;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-acctbtn\s*\{([^}]*)\}/', $body, $match)) {
			$button = $match[1];
		}

		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-acctbtn:focus-visible\s*\{\s*background(?:-color)?: var\(--pg-tint-hover\);\s*\}/', $body)) {
			$focus = true;
		}

		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-acctbtn \.pg-avatar\s*\{\s*--bs-avatar-size: 34px;\s*\}/', $body)) {
			$avatar = true;
		}
	}

	pg_assert_true(strpos($button, '--bs-btn-bg: transparent;') !== false, 'no disc behind the avatar at rest');
	pg_assert_true(strpos($button, '--bs-btn-hover-bg: var(--pg-tint-hover);') !== false, 'the ground in hover is the neighbours\'');
	pg_assert_true(strpos($button, '--bs-btn-active-bg: var(--pg-tint-hover);') !== false, 'the ground while the menu is open is the same');
	pg_assert_true($focus, 'the ground shows in keyboard focus');
	pg_assert_true($avatar, 'the avatar is 34px, not the bar\'s 28px');
}

// The licence gem sits on the avatar's rim, clear of the initials (#21788):
// from the middle of the avatar, the gem's middle is at least its radius and
// its ring (10px) away from the box of two wide letters ("MW", measured in
// Chromium: half its width and its top, 13 and 5.8px on the 34px avatar, 10.7
// and 5.6px on the 28px one).
function test_panel_header_licence_gem_clear_of_the_initials()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$rule = '/\.software-container:not\(\.pg-bar-in-drawer\) #header (?:\.pg-acctbtn )?\.pg-lic-badge\s*\{\s*top: (-?\d+)px;\s*right: (-?\d+)px;\s*\}/';
	$phone = null;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match($rule, $body, $match)) {
			$phone = $match;
		}
	}

	$outside = preg_replace('/@media \(max-width: 767\.98px\) \{.*?\n\}/s', '', $css);
	$wide = preg_match($rule, $outside, $match) ? $match : null;

	foreach (array('below md' => array($phone, 34, 13, 5.8), 'from md up' => array($wide, 28, 10.7, 5.6)) as $where => $case) {
		list($place, $size, $half, $top) = $case;
		pg_assert_true($place !== null, $where . ' the gem has a place of its own');

		if ($place === null) {
			continue;
		}

		$x = $size / 2 - (int) $place[2] - 8;
		$y = $size / 2 - (int) $place[1] - 8;
		$gap = sqrt(pow(max(0, $x - $half), 2) + pow(max(0, $y - $top), 2));
		pg_assert_true($gap >= 10, $where . ' the gem and its ring are clear of the letters');
		pg_assert_true(sqrt($x * $x + $y * $y) < $size / 2 + 8, $where . ' the gem still sits on the rim');
	}
}

// The drawer of a drawer-only screen (Page Design Studio) holds the 28px
// avatar: on a phone its gem takes the place the 28px one has on the bar.
function test_panel_header_licence_gem_in_the_phone_drawer()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$place = null;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match('/\.pg-bar-in-drawer #header \.pg-lic-badge\s*\{([^}]*)\}/', $body, $match)) {
			$place = preg_replace('/\s+/', ' ', trim($match[1]));
		}
	}

	pg_assert_same('top: -10px; right: -6px;', $place, 'the gem is clear of the initials in the drawer too');
}

function test_panel_header_phone_brand_item_markup()
{
	$php = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

	pg_assert_true((bool) preg_match('/<li class="nav-item pg-brand-item">\s*<a href="[^"]*welcome\.php"/', $php), 'the logo link sits in li.pg-brand-item');
}

function test_panel_header_nothing_over_the_logo()
{
	$php = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_false(strpos($php, 'pinegrap-version') !== false, 'no version pill in the header');
	pg_assert_false(strpos($css, '.pinegrap-version') !== false, 'no rule left for it');
}

// The quick note gave way below sm, or its 44px pushed the mascot off a
// phone's bar (#11187).
function test_panel_header_phone_quick_note_gives_way()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$notes = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/workspace/frame.php');
	$hidden = false;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 575.98px)') as $body) {
		if (preg_match('/#header \.pg-quick-note-nav\s*\{\s*display: none;\s*\}/', $body)) {
			$hidden = true;
		}
	}

	pg_assert_true($hidden, 'below sm the quick note is hidden');
	pg_assert_true(strpos($notes, '<ul class="navbar-nav pg-quick-note-nav">') !== false, 'the quick note list carries the class');
}

// "Ask the assistant" keeps its place on a phone from 360px up (owner,
// 2026-12-21, #17370): the site link's extra margin gives the room. Below
// 360px the row is full and the button gives way; the account menu's item
// opens the Assistant column there (includes/fn/assistant_panel.php).
function test_panel_header_phone_ask_button_from_360()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$hidden = false;
	$room = false;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 359.98px)') as $body) {
		if (preg_match('/#header \.pg-assistant-nav\s*\{\s*display: none;\s*\}/', $body)) {
			$hidden = true;
		}
	}
	foreach (panel_header_phone_test_media_bodies($css, '(min-width: 360px) and (max-width: 575.98px)') as $body) {
		if (preg_match('/\.software-container:not\(\.pg-bar-in-drawer\) #header \.pg-rightcluster \.pg-siteout\s*\{\s*margin-left: 0;\s*\}/', $body)) {
			$room = true;
		}
	}

	pg_assert_true($hidden, 'below 360px the button is hidden');
	pg_assert_true($room, 'from 360px to sm the site link gives up its extra margin');
	pg_assert_false((bool) preg_match('/\.pg-assistant-nav\s*\{\s*display: none;/', preg_replace('/@media \(max-width: 359\.98px\) \{.*?\n\}/s', '', $css)), 'nothing else hides the button');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
	pg_assert_contains('<ul class="navbar-nav pg-assistant-nav">', pg_assistant_panel_button(), 'the button\'s list carries the class');
	pg_assert_contains('pg-assistant-menu-row', pg_assistant_panel_menu_row(), 'the account menu keeps its item');
}

// On Page Design Studio the bar's controls stand in the main menu's drawer
// (pg_menu_drawer_bar()): the phone rules that make room in the bar do not
// reach them there.
function test_panel_header_phone_rules_skip_the_drawer()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$php = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

	pg_assert_true((bool) preg_match('/\.pg-bar-in-drawer #header \.pg-quick-note-nav,\s*\.pg-bar-in-drawer #header \.pinegrap-logo-word\s*\{[^}]*display: flex;/', $css), 'the quick note and the wordmark show in the drawer at every width');
	pg_assert_contains("\$help_nav_class = \$bar_in_drawer ? 'navbar-nav' : 'navbar-nav d-none sm:d-flex';", $php, 'help is not hidden on a phone in the drawer');
	pg_assert_true((bool) preg_match('/<li class="nav-item pg-brand-item">\s*<a href="[^"]*welcome\.php"/', $php), 'the bar keeps its logo item');
}

// Below 768px a screen that passes a heading names itself in one line under
// the breadcrumb strip: the name alone as plain text, a rank-1 heading, as
// the bar's h1 is not drawn there; no line when the trail already ends in
// the same words or the screen has no top bar.
function test_panel_header_phone_name_markup()
{
	pg_assert_same('<h1 class="pg-phone-name pg-print-none">Orders</h1>', pg_header_phone_name('Orders', array()), 'the name alone');
	pg_assert_same('<h1 class="pg-phone-name pg-print-none">Tom &amp; Jerry &lt;b&gt;</h1>', pg_header_phone_name('<span class="bi bi-box"></span> Tom &amp; Jerry &lt;b&gt;', array()), 'markup and icons dropped, the text escaped once');
	pg_assert_same('', pg_header_phone_name('', array()), 'no heading, no line');
	pg_assert_same('', pg_header_phone_name('<span class="bi bi-box"></span>  ', array()), 'a heading with no words, no line');
	pg_assert_same('', pg_header_phone_name('Orders', array(), true), 'no top bar (Page Design Studio), no line');
}

function test_panel_header_phone_name_trail()
{
	$trail = array(array('label' => 'Products', 'url' => 'view_products.php'), array('label' => 'Edit Product'));

	pg_assert_same('', pg_header_phone_name('Edit Product', $trail), 'the trail ends in the same words: no second line');
	pg_assert_same('', pg_header_phone_name(' Edit  Product ', $trail), 'white space does not count');
	pg_assert_same('<h1 class="pg-phone-name pg-print-none">Blue shirt</h1>', pg_header_phone_name('Blue shirt', $trail), 'other words: the line');
	pg_assert_same('', pg_header_phone_name('Edit Product', array(array('label' => 'Products'), array('label' => 'Edit Product'), 'junk')), 'the last real crumb is compared');
	pg_assert_same('<h1 class="pg-phone-name pg-print-none">Edit product</h1>', pg_header_phone_name('Edit product', $trail), 'a plain text compare: other letters, other words');

	$php = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	pg_assert_true((bool) preg_match('/\. \$output_breadcrumb \. \'\s*\' \. \$output_phone_name \. \'/', $php), 'the line follows the breadcrumb strip');
}

function test_panel_header_phone_name_media_rules()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$shown = false;

	pg_assert_true((bool) preg_match('/(?:^|[}\/])\s*\.pg-phone-name\s*\{\s*display: none;\s*\}/', $css), 'from 768px the line is not drawn');

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match('/\.pg-phone-name\s*\{([^}]*)\}/', $body, $match)
			&& (strpos($match[1], 'display: block;') !== false)
			&& (strpos($match[1], 'text-overflow: ellipsis;') !== false)
			&& (strpos($match[1], 'white-space: nowrap;') !== false)) {
			$shown = true;
		}
	}

	pg_assert_true($shown, 'below 768px one line, cut with an ellipsis');
}

// Below 768px a screen's back arrow sits on its name line, before the name:
// one row, the arrow a 44px target (#13284). The strip's copy of the arrow
// is drawn from 768px only, so one arrow is ever reachable.
function test_panel_header_phone_name_carries_the_back_arrow()
{
	$back = '<button type="button" class="pg-backbtn no-popover" aria-label="Back"><span class="bi bi-arrow-left" aria-hidden="true"></span></button>';

	pg_assert_same('<div class="pg-phone-head pg-print-none">' . $back . '<h1 class="pg-phone-name">Orders</h1></div>', pg_header_phone_name('Orders', array(), false, $back), 'the arrow and the name in one row, the arrow first');
	pg_assert_same('<h1 class="pg-phone-name pg-print-none">Orders</h1>', pg_header_phone_name('Orders', array(), false, ''), 'no arrow: the name line as it was');
	pg_assert_same('', pg_header_phone_name('Edit Product', array(array('label' => 'Edit Product')), false, $back), 'no name line: no row, the arrow stays in the strip');
	pg_assert_same('', pg_header_phone_name('Orders', array(), true, $back), 'no top bar: no row');
}

function test_panel_header_phone_strip_gives_the_arrow_up()
{
	$php = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

	pg_assert_contains("pg_header_phone_name(\$properties['heading'] ?? '', \$properties['breadcrumb'] ?? array(), \$bar_in_drawer, \$output_cancel_button);", $php, 'the name line is handed the arrow');
	pg_assert_contains("'class=\"pg-backbtn pg-backbtn-wide no-popover\"'", $php, 'the strip\'s copy is marked for wide screens');
	pg_assert_contains("\$output_strip_class .= ' pg-breadcrumb-wide';", $php, 'a strip holding the arrow alone is marked for wide screens');
	pg_assert_true(strpos($php, "\$output_phone_name = pg_header_phone_name(") < strpos($php, "\$output_breadcrumb = '<div class=\"' . \$output_strip_class"), 'the strip is put together after the name line');
}

function test_panel_header_phone_head_media_rules()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$row = false;
	$target = false;
	$wide = false;

	pg_assert_true((bool) preg_match('/(?:^|[}\/])\s*\.pg-phone-head\s*\{\s*display: none;\s*\}/', $css), 'from 768px the row is not drawn');

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 767.98px)') as $body) {
		if (preg_match('/\n\s*\.pg-phone-head\s*\{([^}]*)\}/', $body, $match) && (strpos($match[1], 'display: flex;') !== false)) {
			$row = true;
		}

		if (preg_match('/\.pg-phone-head \.pg-backbtn\s*\{([^}]*)\}/', $body, $match)
			&& (strpos($match[1], 'width: 44px;') !== false)
			&& (strpos($match[1], 'height: 44px;') !== false)) {
			$target = true;
		}

		if (preg_match('/\.pg-breadcrumb \.pg-backbtn-wide,\s*\.pg-breadcrumb\.pg-breadcrumb-wide\s*\{\s*display: none;\s*\}/', $body)) {
			$wide = true;
		}
	}

	pg_assert_true($row, 'below 768px the arrow and the name share one row');
	pg_assert_true($target, 'below 768px the arrow is a 44px target');
	pg_assert_true($wide, 'below 768px the strip\'s copy and an emptied strip give way');
	pg_assert_true((bool) preg_match('/\.pg-phone-head \.pg-phone-name\s*\{[^}]*min-width: 0;/', $css), 'the name shrinks and keeps its ellipsis');
}

// The Workspace's own arrow (viewBack()) takes the same place below 768px.
function test_panel_header_phone_workspace_view_back_on_the_name_line()
{
	$js = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/workspace.js');

	pg_assert_contains("var VIEW_BACK_PHONE = window.matchMedia ? window.matchMedia('(max-width: 767.98px)') : null;", $js, 'the same width as the stylesheet');
	pg_assert_contains("document.querySelector('h1.pg-phone-name')", $js, 'it looks for the name line');
	pg_assert_contains("head = el('div', 'pg-phone-head pg-print-none');", $js, 'the row output_header() draws');
	pg_assert_contains('head.insertBefore(arrow, name);', $js, 'the arrow before the name');
	pg_assert_contains("VIEW_BACK_PHONE.addEventListener('change', viewBackWidth);", $js, 'it moves when the width crosses 768px');
}
