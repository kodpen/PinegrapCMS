<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The dark windows of the Page Design Studio (style_designer.css): a window
 * that carries sd-settings-modal-dark and sd-modal-content on one <dialog>
 * takes its dark ground, line and text from the stylesheet in both panel
 * schemes, and the colours it is drawn in reach 4.5:1.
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

// The class lists of every studio window drawn with sd-settings-modal-dark.
function designer_dark_windows_found()
{
	$dir = dirname(__DIR__) . '/pinegrap/assets/js/';
	$found = array();

	foreach (glob($dir . 'style_designer*.js') as $path) {
		if (substr($path, -7) === '.min.js') {
			continue;
		}

		$js = (string) pg_test_read_source($path);
		preg_match_all('/(?:className\s*=\s*|class=\\\\?["\'])[\'"]?([^\'"\\\\]*\bsd-settings-modal-dark\b[^\'"\\\\]*)/', $js, $m);

		foreach ($m[1] as $classes) {
			$found[] = array('file' => basename($path), 'classes' => preg_split('/\s+/', trim($classes)));
		}

		// Each mention of the class is one of the windows read above.
		pg_assert_same(substr_count($js, 'sd-settings-modal-dark'), count($m[1]), basename($path) . ': every use of sd-settings-modal-dark is read as a class list');
	}

	return $found;
}

// The declarations of the rules whose selector list holds exactly $selector.
function designer_dark_windows_rule($css, $selector)
{
	$css = preg_replace('~/\*.*?\*/~s', '', $css);
	$out = array();
	preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);

	foreach ($rules as $rule) {
		if (!in_array($selector, array_map('trim', explode(',', $rule[1])), true)) {
			continue;
		}

		foreach (explode(';', $rule[2]) as $line) {
			$pair = explode(':', $line, 2);

			if (count($pair) === 2) {
				$out[trim($pair[0])] = trim($pair[1]);
			}
		}
	}

	return $out;
}

function designer_dark_windows_ratio($a, $b)
{
	$lum = function ($hex) {
		$sum = 0;

		foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
			$v = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
			$sum += $weight * (($v <= 0.03928) ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4));
		}

		return $sum;
	};
	$la = $lum($a);
	$lb = $lum($b);

	return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

function test_designer_dark_windows_take_the_dark_ground()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$windows = designer_dark_windows_found();
	$both = designer_dark_windows_rule($css, '.sd-settings-modal-dark.sd-modal-content');

	pg_assert_true(count($windows) >= 5, 'the studio\'s dark windows are found');

	foreach ($windows as $window) {
		$name = $window['file'] . ' "' . implode(' ', $window['classes']) . '"';

		if (!in_array('sd-modal-content', $window['classes'], true)) {
			continue;
		}

		foreach (array('background', 'border', 'color', 'color-scheme') as $property) {
			pg_assert_true(isset($both[$property]), $name . ': the rule for both classes on one element sets ' . $property);
		}
	}

	pg_assert_same('dark', isset($both['color-scheme']) ? $both['color-scheme'] : '', 'the controls inside take their dark side on a light panel');
}

function test_designer_dark_windows_contrast()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$both = designer_dark_windows_rule($css, '.sd-settings-modal-dark.sd-modal-content');
	preg_match_all('/^\s*(--sd-[a-z0-9-]+):\s*(#[0-9a-f]{6});/m', $css, $m);
	$tokens = array_combine($m[1], $m[2]);
	$colour = function ($value) use ($tokens) {
		return (preg_match('/^var\((--sd-[a-z0-9-]+)\)$/', (string) $value, $v) && isset($tokens[$v[1]])) ? $tokens[$v[1]] : '';
	};
	$get = function ($property) use ($both, $colour) {
		return $colour(isset($both[$property]) ? $both[$property] : '');
	};
	$pairs = array(
		'text' => array($get('color'), $get('background')),
		'hints and other tabs' => array($tokens['--sd-text-muted'], $get('background')),
		'an outlined accent button' => array($get('--pg-primary-ink'), $get('background')),
		'an outlined quiet button' => array($get('--pg-secondary-ink'), $get('--pg-bg-body')),
		'a filled button' => array($get('--pg-on-accent'), $get('--pg-primary')),
	);

	foreach ($pairs as $what => $pair) {
		$known = $pair[0] !== '' && $pair[1] !== '';
		pg_assert_true($known, $what . ': both colours are tokens of the studio');
		pg_assert_true($known && designer_dark_windows_ratio($pair[0], $pair[1]) >= 4.5, $what . ' reads 4.5:1');
	}

	$quiet = designer_dark_windows_rule($css, '.sd-settings-modal-dark.sd-modal-content .btn-outline.theme-secondary');

	foreach (array('hover', 'active') as $state) {
		$bg = $colour(isset($quiet['--bs-btn-' . $state . '-bg']) ? $quiet['--bs-btn-' . $state . '-bg'] : '');
		$fg = $colour(isset($quiet['--bs-btn-' . $state . '-color']) ? $quiet['--bs-btn-' . $state . '-color'] : '');
		pg_assert_true($bg !== '' && $fg !== '' && designer_dark_windows_ratio($fg, $bg) >= 4.5, 'an outlined quiet button reads 4.5:1 in its ' . $state . ' state');
	}

	$place = designer_dark_windows_rule($css, '.sd-settings-modal-dark.sd-modal-content .sd-move-place-on');
	pg_assert_same('var(--sd-accent-strong)', isset($place['--sd-accent']) ? $place['--sd-accent'] : '', 'the picked place is white on the strong accent');
}
