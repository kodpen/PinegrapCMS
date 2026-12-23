<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for text a palette block's own rule puts on a fill of the theme's
 * colour (the Museum family's round numbers, the App Studio family's chosen
 * tab, the Campsite marker, the Construction stages, the Courses play
 * button): the text reads --pg-on-primary, so it passes 4.5:1 in every colour
 * palette and without one, in light and in dark mode.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/designer_family_run.php');

// The text colours a family's rules set on a --bs-primary fill:
// rule name => value of `color`.
function pg_test_on_primary_colors($family)
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file($family));
	$found = array();
	foreach ($part['rules'] as $name => $css) {
		preg_match_all('/\{([^{}]*)\}/', $css, $blocks);
		foreach ($blocks[1] as $block) {
			if (!preg_match('/(?<![\w-])background(?:-color)?:\s*var\(--bs-primary\)/', $block)) continue;
			if (preg_match('/(?<![\w-])color:\s*([^;]+)/', $block, $m)) $found[$name] = trim($m[1]);
		}
	}
	return $found;
}

// A `#hex` or `var(--name, fallback)` value as a hex colour, '' when a
// variable has neither a value nor a fallback.
function pg_test_on_primary_resolve($value, $vars)
{
	if (!preg_match('/^var\((--[\w-]+)(?:,\s*(.+))?\)$/', $value, $m)) return $value;
	if (isset($vars[$m[1]])) return $vars[$m[1]];
	return isset($m[2]) ? pg_test_on_primary_resolve($m[2], $vars) : '';
}

function pg_test_on_primary_luminance($hex)
{
	$hex = ltrim($hex, '#');
	if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	$sum = 0;
	foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
		$c = hexdec(substr($hex, $i * 2, 2)) / 255;
		$sum += $weight * ($c <= 0.04045 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4));
	}
	return $sum;
}

function pg_test_on_primary_contrast($a, $b)
{
	$a = pg_test_on_primary_luminance($a);
	$b = pg_test_on_primary_luminance($b);
	return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
}

// The variables each palette gives in light and in dark mode, over
// Bootstrap's own; 'none' is a design without a palette.
function pg_test_on_primary_palettes()
{
	$light = array('--bs-primary' => '#0d6efd', '--bs-body-bg' => '#ffffff', '--bs-white' => '#ffffff');
	$dark = array('--bs-body-bg' => '#212529');
	$out = array('none' => array('light' => $light, 'dark' => array_merge($light, $dark)));
	foreach (glob(dirname(__DIR__) . '/pinegrap/assets/css/themes/palettes/*.css') as $file) {
		$parts = explode('[data-bs-theme=dark]', file_get_contents($file), 2);
		$own = array();
		foreach ($parts as $i => $css) {
			preg_match_all('/(--(?:bs-primary|bs-body-bg|pg-on-primary)):\s*(#[0-9a-f]{3,6})\s*;/i', $css, $m);
			$own[$i] = $m[1] ? array_combine($m[1], $m[2]) : array();
		}
		$in_light = array_merge($light, $own[0]);
		$out[basename($file, '.css')] = array(
			'light' => $in_light,
			'dark'  => array_merge($in_light, $dark, isset($own[1]) ? $own[1] : array()),
		);
	}
	return $out;
}

function test_designer_blocks_on_primary_text_reads_in_every_palette()
{
	$palettes = pg_test_on_primary_palettes();
	foreach (array('plum', 'ink-sand', 'burgundy', 'silver') as $name) {
		pg_assert_true(isset($palettes[$name]['light']['--pg-on-primary']), $name . ' gives the text colour on its primary');
	}
	$rules = array(
		'museum' => 'pg-museum-no',
		'appstudio' => 'pg-appstudio-switch',
		'campsite' => 'pg-campsite-marker',
		'construction' => 'pg-cn-stages',
		'courses' => 'pg-courses-play',
	);
	foreach ($rules as $family => $rule) {
		$colors = pg_test_on_primary_colors($family);
		pg_assert_true(isset($colors[$rule]), $rule . ' sets text on the primary fill');
		$low = array();
		foreach ($palettes as $name => $modes) {
			foreach ($modes as $mode => $vars) {
				$text = pg_test_on_primary_resolve($colors[$rule], $vars);
				$ratio = pg_test_on_primary_contrast($text, $vars['--bs-primary']);
				if ($ratio < 4.5) $low[] = $name . ' ' . $mode . ' ' . round($ratio, 2);
			}
		}
		pg_assert_same(array(), $low, $rule . ' passes 4.5:1 everywhere');
	}
}
