<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the design templates' sections at a large browser text size:
 * columns open at px breakpoints while gutters, pictures and words grow in
 * rem. Every template carries the shared rules
 * (pg_design_template_large_text_css()), no gutter is wider than the
 * container leaves room for, and the rules change nothing at 16 px.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// Every class list of a template's pages and shared parts.
function _test_tpl_large_classes($tpl)
{
	$trees = array();
	foreach ($tpl['pages'] as $page) $trees[] = $page['tree'];
	foreach (isset($tpl['shared']) ? $tpl['shared'] : array() as $part) $trees[] = $part['tree'];
	foreach (isset($tpl['widgets']) ? $tpl['widgets'] : array() as $widget) {
		if (!empty($widget['tree'])) $trees[] = $widget['tree'];
	}
	$out = array();
	foreach ($trees as $tree) {
		foreach (_tpl_threads_nodes($tree) as $node) {
			if (isset($node['props']['cssClass']) && $node['props']['cssClass'] !== '') $out[(string)$node['props']['cssClass']] = true;
		}
	}
	return array_keys($out);
}

function _test_tpl_large_ids()
{
	return array_map(function ($file) {
		return basename($file, '.php');
	}, glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php'));
}

function test_design_template_large_text_rules_leave_the_usual_size()
{
	$css = pg_design_template_large_text_css();
	pg_assert_same(1, preg_match('/@media ((?:\(min-width:\d+px\) and \(max-width:[\d.]+rem\),?)+)\{body/', $css, $list), 'the bands');
	preg_match_all('/\(min-width:(\d+)px\) and \(max-width:([\d.]+)rem\)/', $list[1], $bands, PREG_SET_ORDER);
	$holds = function ($px, $font) use ($bands) {
		foreach ($bands as $band) {
			if ($px >= (int)$band[1] && $px <= (float)$band[2] * $font) return true;
		}
		return false;
	};
	$usual = array();
	$missed = array();
	for ($px = 320; $px <= 2560; $px++) {
		if ($holds($px, 16)) $usual[] = $px;
		foreach (array(18, 20, 24, 32) as $font) {
			if (!$holds($px, $font)) $missed[] = "$px at $font";
		}
	}
	pg_assert_same(array(), $usual, 'no window at 16 px');
	pg_assert_same(array(), $missed, 'every window at 18 px and more');
	pg_assert_contains('--bs-gutter-x:min(3rem,48px)', $css, 'the wide gutter is the same 48 px at 16 px');
}

function test_design_template_large_text_every_template_carries_the_rules()
{
	$seen = 0;
	foreach (_test_tpl_large_ids() as $id) {
		$tpl = _tpl_threads_tpl($id);
		$list = json_decode(isset($tpl['assets']['css']) ? (string)$tpl['assets']['css'] : '', true);
		$css = '';
		foreach (is_array($list) ? $list : array() as $entry) $css .= $entry['content'];
		pg_assert_true(strpos($css, pg_design_template_large_text_css()) !== false, "$id: the shared rules are in its User Styles");
		$seen++;
	}
	pg_assert_true($seen >= 50, "the templates were found ($seen)");
}

// A row pulls out half its gutter on each side; the container leaves its
// own padding (.75rem) and the margin beside its fixed width. Bootstrap's
// container widths and gutter steps, at 24 px text.
function test_design_template_large_text_no_gutter_is_wider_than_its_container_leaves()
{
	$font = 24;
	$steps = array(0 => 0, 1 => .25, 2 => .5, 3 => 1, 4 => 1.5, 5 => 3);
	$from = array('' => 0, 'sm' => 576, 'md' => 768, 'lg' => 992, 'xl' => 1200, 'xxl' => 1400);
	$container = array(1400 => 1320, 1200 => 1140, 992 => 960, 768 => 720, 576 => 540);
	$capped = strpos(pg_design_template_large_text_css(), '(min-width:992px) and (max-width:1199.98px){.g-lg-5,.gx-lg-5{--bs-gutter-x:min(3rem,48px)}}') !== false;
	$seen = 0;
	foreach (_test_tpl_large_ids() as $id) {
		$wide = array();
		foreach (_test_tpl_large_classes(_tpl_threads_tpl($id)) as $class) {
			if (!preg_match('/(?:^| )row(?: |$)/', $class) || !preg_match_all('/(?:^| )gx?-(?:(sm|md|lg|xl|xxl)-)?([0-5])(?= |$)/', $class, $m, PREG_SET_ORDER)) continue;
			$seen++;
			foreach (array(390, 576, 768, 992, 1200, 1400) as $px) {
				$at = -1;
				$name = '';
				$gutter = 1.5 * $font;
				foreach ($m as $g) {
					if ($from[$g[1]] > $px || $from[$g[1]] < $at) continue;
					$at = $from[$g[1]];
					$name = ($g[1] === '' ? '' : $g[1] . '-') . $g[2];
					$gutter = $steps[(int)$g[2]] * $font;
				}
				if ($capped && $px === 992 && $name === 'lg-5') $gutter = min($gutter, 48);
				$margin = 0;
				foreach ($container as $start => $width) {
					if ($px >= $start) {
						$margin = ($px - $width) / 2;
						break;
					}
				}
				if ($gutter / 2 > $margin + .75 * $font) $wide["$class at $px px"] = true;
			}
		}
		pg_assert_same(array(), array_keys($wide), "$id: every row stays in the window");
	}
	pg_assert_true($seen >= 100, "the rows were found ($seen)");
}

// A price in the running text of a card holds a whole sentence ("from …"):
// where its rule keeps it on one line, .text-nowrap is what lets it wrap.
function test_design_template_large_text_rows_that_ran_over_give_way()
{
	$wanted = array(
		'pinegrap-brewery' => array('/py-3 border-bottom tpl-large-wrap$/'),
		'pinegrap-clinic' => array('/card-body .*tpl-large-wrap$/'),
		'pinegrap-ferry' => array('/^flex-shrink-0 tpl-large-fit/'),
		'pinegrap-florist' => array('/pfl-price text-nowrap .*mt-auto/'),
		'pinegrap-hotel' => array('/^tpl-large-wrap$/'),
		'pinegrap-law' => array('/^plw-matter$/'),
		'pinegrap-magazine' => array('/pm-meta tpl-large-wrap$/'),
		'pinegrap-marina' => array('/mb-3 tpl-large-wrap$/'),
		'pinegrap-recruitment' => array('/gap-2 tpl-large-wrap$/'),
		'pinegrap-sportsclub' => array('/py-4 tpl-large-wrap$/', '/mb-3 tpl-large-wrap$/'),
		'pinegrap-store' => array('/pg-store-offer-pic tpl-large-fit/', '/gap-3 tpl-large-wrap$/'),
		'pinegrap-veterinary' => array('/pvt-price text-nowrap .*mb-4/'),
		'pinegrap-zoo' => array('/^tpl-large-fit$/'),
	);
	foreach ($wanted as $id => $patterns) {
		$classes = _test_tpl_large_classes(_tpl_threads_tpl($id));
		foreach ($patterns as $pattern) {
			pg_assert_true(count(preg_grep($pattern, $classes)) > 0, "$id: $pattern");
		}
	}
	$css = (string)_tpl_threads_tpl('pinegrap-law')['assets']['css'];
	pg_assert_contains('(min-width:768px) and (max-width:47.99rem){.plw-matter.plw-matter{', $css, 'law: the matters open their columns by the text size too');
}

// The rows of the inner pages that ran over at 24 px text: the class that
// lets each give way, and the two narrow-window rules of a template's own.
function test_design_template_large_text_inner_rows_that_ran_over_give_way()
{
	$wanted = array(
		'pinegrap-appstudio' => '/^tpl-large-fit$/',
		'pinegrap-bikeshop' => '/border-4 border-dark tpl-large-wrap$/',
		'pinegrap-bookshop' => '/^tpl-large-fit$/',
		'pinegrap-boutique' => '/link-body-emphasis tpl-large-wrap$/',
		'pinegrap-charity' => '/mt-auto tpl-large-wrap$/',
		'pinegrap-cityhall' => '/^fw-semibold tpl-large-fit$/',
		'pinegrap-courses' => '/^flex-grow-1 tpl-large-fit$/',
		'pinegrap-gym' => '/ pgy-focus$/',
		'pinegrap-hotel' => '/gap-2 mb-4 tpl-large-wrap$/',
		'pinegrap-launch' => '/ plx-column-buy$/',
		'pinegrap-music' => '/^tpl-large-fit$/',
		'pinegrap-pharmacy' => '/^prx-price text-nowrap fw-semibold text-end$/',
		'pinegrap-photo' => '/flex-shrink-0 tpl-large-fit$/',
		'pinegrap-planetarium' => '/mb-2 tpl-large-wrap$/',
		'pinegrap-restaurant' => '/^prt-price text-nowrap /',
		'pinegrap-skiresort' => '/^psk-price text-nowrap /',
		'pinegrap-theatre' => '/py-2 border-bottom tpl-large-wrap$/',
		'pinegrap-travel' => '/^flex-grow-1 pt-1 tpl-large-fit$/',
		'pinegrap-zoo' => '/tpl-large-fit tpl-large-wrap/',
	);
	foreach ($wanted as $id => $pattern) {
		$tpl = _tpl_threads_tpl($id);
		$classes = array();
		foreach (_tpl_threads_trees($tpl) as $tree) {
			foreach (_tpl_threads_nodes($tree) as $node) $classes[] = isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '';
		}
		pg_assert_true(count(preg_grep($pattern, $classes)) > 0, "$id: $pattern");
	}
	// A window of the usual 16 px text is never this narrow.
	foreach (array('pinegrap-carrental' => 14.99, 'pinegrap-gym' => 14.99, 'pinegrap-launch' => 19.99) as $id => $rem) {
		pg_assert_contains('@media (max-width:' . $rem . 'rem){.p', (string)_tpl_threads_tpl($id)['assets']['css'], "$id: its rule for a narrow window");
		pg_assert_true($rem * 16 < 320, "$id: not at 320 px and 16 px text");
	}
}
