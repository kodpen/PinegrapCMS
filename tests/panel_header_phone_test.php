<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel top bar at phone width (#header in
 * output_header() in includes/fn/output.php, and assets/css/backend.src.css):
 * below 768px, where the full logo no longer fits, the mascot stays as the
 * square logo and the wordmark and the page heading are hidden, and the
 * account button is the avatar alone, 44px, with no chevron, so the mascot
 * keeps its place down to 320px; from 768px up nothing hides them. Below
 * 768px a screen names itself in one line under the breadcrumb strip instead
 * (pg_header_phone_name()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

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
	$css = pg_css_bundle_text('assets/css/backend.min.css');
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

function test_panel_header_phone_brand_item_markup()
{
	$php = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

	pg_assert_true((bool) preg_match('/<li class="nav-item pg-brand-item">\s*<a href="[^"]*welcome\.php"/', $php), 'the logo link sits in li.pg-brand-item');
}

function test_panel_header_nothing_over_the_logo()
{
	$php = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	$css = pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_false(strpos($php, 'pinegrap-version') !== false, 'no version pill in the header');
	pg_assert_false(strpos($css, '.pinegrap-version') !== false, 'no rule left for it');
}

// The quick note gave way below sm, or its 44px pushed the mascot off a
// phone's bar (#11187).
function test_panel_header_phone_quick_note_gives_way()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');
	$notes = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/workspace/frame.php');
	$hidden = false;

	foreach (panel_header_phone_test_media_bodies($css, '(max-width: 575.98px)') as $body) {
		if (preg_match('/#header \.pg-quick-note-nav\s*\{\s*display: none;\s*\}/', $body)) {
			$hidden = true;
		}
	}

	pg_assert_true($hidden, 'below sm the quick note is hidden');
	pg_assert_true(strpos($notes, '<ul class="navbar-nav pg-quick-note-nav">') !== false, 'the quick note list carries the class');
}

// On Page Design Studio the bar's controls stand in the main menu's drawer
// (pg_menu_drawer_bar()): the phone rules that make room in the bar do not
// reach them there.
function test_panel_header_phone_rules_skip_the_drawer()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');
	$php = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');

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

	$php = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	pg_assert_true((bool) preg_match('/\. \$output_breadcrumb \. \'\s*\' \. \$output_phone_name \. \'/', $php), 'the line follows the breadcrumb strip');
}

function test_panel_header_phone_name_media_rules()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');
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
