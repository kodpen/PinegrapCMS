<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The census of the light drawing: every blur (backdrop-filter, filter:
 * blur) and every endless animation in the panel's, the Workspace's and the
 * designer's own styles has its light twin, or is named here with the
 * reason it needs none. The stylesheets are read, and the rules written
 * inside PHP screens and scripts. A new one without a twin fails.
 *
 * A blur's twin is what stands behind the words once html.pg-light-draw *
 * has taken the blur away: the rule's surface is --pg-surface-float or lies
 * on --pg-wash-base (both turn opaque under the class), or a rule of
 * html.pg-light-draw names the same selector. An endless animation's twin
 * is such a rule with animation: none or display: none.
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

// Blurs that need no twin beyond the blur going away, by selector.
function panel_light_draw_census_plain_blurs()
{
	return array(
		'.sd-canvas-size-badge' => 'white on 72 % black',
		'.sd-note-overlay' => 'a 58 % scrim; the words are in the opaque window on it',
		'#sd-as-create-opts' => 'a 55 % scrim; the words are in the opaque window on it',
		'.sd-panel-bottom-header' => 'blur(0): nothing is blurred',
	);
}

// Endless animations that stay under the light drawing, by keyframes.
// Measured without a graphics card (docs/memory/ui/panel-light-draw-census.md).
function panel_light_draw_census_kept_animations()
{
	$spinner = 'a spinner: a few pixels, only while something runs';
	$dot = 'a dot of a few pixels';
	$bar = 'a bar of 2 or 3 px, only while something loads';
	$wait = 'a placeholder, only until its content is in; 60 frames a second measured';

	return array(
		'pg-health-cell' => 'the dial\'s twinkle: cheap once nothing is blurred over it',
		'pg-mi-run' => 'one glyph of the main menu, while a flow runs',
		'pg-menu-live' => $dot,
		'pg-live' => $dot,
		'ws-voice-rec-pulse' => $dot,
		'pgChatPulse' => $dot,
		'sd-ai-pulse' => $dot,
		'pg-health-spin' => $spinner,
		'pg-brief-spin' => $spinner,
		'pg-dash-brief-spin' => $spinner,
		'ws-tr-spin' => $spinner,
		'pgie-followspin' => $spinner,
		'pgl-spin' => $spinner,
		'sd-tpl-prep-spin' => $spinner,
		'sd-ai-turn' => $spinner,
		'sd-ai-att-spin' => $spinner,
		'sd-skd-spin' => $spinner,
		'pg-pva-r' => $spinner,
		'sd-tpl-prep-pulse' => 'one 56 px mark, only while a template is prepared',
		'pg-preloader-slide' => $bar,
		'pg-preloader-pulse' => 'three 7 px dots, only while a page loads',
		'pg-sm-slide' => $bar,
		'ws-ctl-shimmer' => $bar,
		'ws-skeleton-shine' => $wait,
		'pg-live-picture-wait' => $wait,
		'sd-cmp-shimmer' => $wait,
		'sd-proto-skel' => $wait,
		'sd-fg-wait' => $wait,
		'pgie-ants' => 'the outline of a selected area, one line',
	);
}

// Files and keyframes whose styles are a site's or a saved picture's, never
// a panel screen's: the light drawing does not reach a site.
function panel_light_draw_census_site_output()
{
	return array(
		'includes/fn/not_installed.php' => 'the error page a visitor sees',
		'assets/js/style_designer_blocks_cta.js' => 'a block\'s own CSS, written into the design',
		'includes/fn/image_editor.php' => 'an animated SVG file the image editor saves',
		'pg-marquee' => 'a component\'s own CSS, written into the design',
		'pinegrapChatPulse' => 'the chat bubble on the site',
	);
}

// The files of the census, relative to pinegrap/.
function panel_light_draw_census_files()
{
	static $files = null;

	if ($files !== null) {
		return $files;
	}

	$root = dirname(__DIR__) . '/pinegrap/';
	$files = array();

	foreach (glob($root . '*.php') as $path) {
		$files[] = substr($path, strlen($root));
	}

	foreach (array('assets/css', 'assets/js', 'includes') as $folder) {
		$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $folder, FilesystemIterator::SKIP_DOTS));

		foreach ($walk as $file) {
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));

			if (preg_match('#\.(css|js|php)$#', $path) && !preg_match('#\.min\.|^includes/(dompdf|local)/#', $path)) {
				$files[] = $path;
			}
		}
	}

	sort($files);

	return $files;
}

// The text of each file that names one of $words; the plain search first
// keeps the patterns off the many files that hold none.
function panel_light_draw_census_sources(array $words)
{
	static $texts = array();
	$root = dirname(__DIR__) . '/pinegrap/';
	$out = array();

	foreach (panel_light_draw_census_files() as $path) {
		if (!array_key_exists($path, $texts)) {
			$text = (string) pg_test_read_source($root . $path);
			$texts[$path] = null;

			foreach (array('infinite', 'Infinity', 'blur(', 'backdrop-filter', 'pg-light-draw') as $word) {
				if (strpos($text, $word) !== false) {
					$texts[$path] = $text;
					break;
				}
			}
		}
		foreach ($words as $word) {
			if ($texts[$path] !== null && strpos($texts[$path], $word) !== false) {
				$out[$path] = $texts[$path];
				break;
			}
		}
	}

	return $out;
}

// Every blur and endless animation of a source, as array(kind, selector,
// body): the innermost rule around it; a style="" of markup has selector ''.
function panel_light_draw_census_effects($source)
{
	if (strpos($source, 'infinite') === false && strpos($source, 'blur(') === false && strpos($source, 'backdrop-filter') === false) {
		return array();
	}

	$source = (string) preg_replace('#/\*.*?\*/#s', ' ', $source);
	$effects = array();
	$patterns = array(
		'blur' => '/(?:(?<![-\w])(?:-webkit-)?backdrop-filter:\s*(?:url|[a-z-]+)\(|(?<![-\w])filter:[^;{}\'"]*\bblur\()/',
		'animation' => '/(?<![-\w])(?:-webkit-)?animation(?:-iteration-count)?:[^;{}]*\binfinite\b/',
	);

	foreach ($patterns as $kind => $pattern) {
		preg_match_all($pattern, $source, $found, PREG_OFFSET_CAPTURE);

		foreach ($found[0] as $match) {
			$at = $match[1];
			$before = substr($source, 0, $at);
			$open = strrpos($before, '{');
			$shut = strrpos($before, '}');

			if ($open === false || ($shut !== false && $shut > $open) || strrpos($before, 'style="') > $open) {
				$start = (int) strrpos($before, "\n");
				$effects[$kind . $start] = array($kind, '', substr($source, $start, (int) strpos($source . "\n", "\n", $at) - $start));
				continue;
			}

			$head = substr($before, 0, $open);
			$cut = max(array_map(function ($mark) use ($head) {
				return (int) strrpos($head, $mark) + (strrpos($head, $mark) === false ? 0 : 1);
			}, array('{', '}', ';', '<style>')));
			$end = strpos($source, '}', $at);
			$selector = trim((string) preg_replace('/\s+/', ' ', substr($head, $cut)), " '+\t\n");
			$effects[$kind . $open] = array($kind, $selector, substr($source, $open + 1, ($end === false ? strlen($source) : $end) - $open - 1));
		}
	}

	return array_values($effects);
}

// The keyframes a rule body runs without end; a body with only an
// iteration count gives its animation-name, or '' when it names none.
function panel_light_draw_census_keyframes($body)
{
	$names = array();

	if (preg_match_all('/(?<![-\w])animation:([^;]*)/', $body, $found)) {
		foreach ($found[1] as $value) {
			foreach (explode(',', (string) preg_replace('/\([^()]*\)/', '', $value)) as $layer) {
				if (!preg_match('/\binfinite\b/', $layer)) {
					continue;
				}
				foreach (preg_split('/\s+/', trim($layer)) as $word) {
					if (!preg_match('/^(?:[\d.]+m?s|[\d.]+|infinite|paused|running|ease|ease-in|ease-out|ease-in-out|linear|steps|cubic-bezier|alternate|alternate-reverse|reverse|normal|both|forwards|backwards|none|!important)$/', $word)) {
						$names[] = $word;
						break;
					}
				}
			}
		}
	}

	if (!$names) {
		$names[] = preg_match('/animation-name:\s*([\w-]+)/', $body, $m) ? $m[1] : '';
	}

	return $names;
}

// The selectors a light rule names, without html.pg-light-draw: 'still' for
// those that stop or hide, 'plain' for every one.
function panel_light_draw_census_twins($source)
{
	$twins = array('still' => array(), 'plain' => array());

	if (strpos($source, 'pg-light-draw') === false) {
		return $twins;
	}

	$source = (string) preg_replace('#/\*.*?\*/#s', ' ', $source);
	preg_match_all('/(html\.pg-light-draw[^{};]*)\{([^{}]*)\}/', $source, $rules, PREG_SET_ORDER);

	foreach ($rules as $rule) {
		$still = preg_match('/(?:animation|display):\s*none/', $rule[2]) === 1;
		$plain = $still || preg_match('/(?:background(?:-color)?|--bs-bg-opacity):/', $rule[2]) === 1;

		foreach (panel_light_draw_census_split($rule[1]) as $selector) {
			$selector = trim((string) preg_replace('/^html\.pg-light-draw(?:\[[^\]]*\])?/', '', $selector));

			if ($selector === '' || $selector[0] === '*' || $selector === '[data-bs-theme]') {
				continue;
			}
			if ($still) {
				$twins['still'][] = $selector;
			}
			if ($plain) {
				$twins['plain'][] = $selector;
			}
		}
	}

	return $twins;
}

// A selector list split at the commas outside brackets.
function panel_light_draw_census_split($list)
{
	$parts = preg_split('/,(?![^(]*\))/', (string) preg_replace('/\s+/', ' ', $list));

	return array_filter(array_map('trim', $parts), 'strlen');
}

// True when each selector of the list has a twin: the same selector, or the
// same one under a theme's prefix.
function panel_light_draw_census_named($selector, array $twins)
{
	$parts = panel_light_draw_census_split($selector);

	foreach ($parts as $part) {
		$part = (string) preg_replace('/^(?:html)?\[data-bs-theme="?\w+"?\] /', '', $part);

		if (!in_array($part, $twins, true)) {
			return false;
		}
	}

	return count($parts) > 0;
}

// What of a source has neither a twin nor a reason, a line each. $seen
// gathers the reasons that were used.
function panel_light_draw_census_missing($path, $source, array $twins, array &$seen)
{
	$site = panel_light_draw_census_site_output();
	$missing = array();

	foreach (panel_light_draw_census_effects($source) as $effect) {
		list($kind, $selector, $body) = $effect;

		if (isset($site[$path])) {
			$seen[$path] = true;
			continue;
		}

		if ($kind === 'blur') {
			$plain = panel_light_draw_census_plain_blurs();

			if (isset($plain[$selector])) {
				$seen[$selector] = true;
			} elseif (!preg_match('/background(?:-color)?:[^;]*var\(--pg-(?:surface-float|wash-base)\b/', $body) && !panel_light_draw_census_named($selector, $twins['plain'])) {
				$missing[] = $path . ': blur of ' . ($selector === '' ? trim(substr($body, 0, 120)) : $selector);
			}
			continue;
		}

		if (panel_light_draw_census_named($selector, $twins['still'])) {
			continue;
		}

		$kept = panel_light_draw_census_kept_animations();

		foreach (panel_light_draw_census_keyframes($body) as $name) {
			if (isset($kept[$name]) || isset($site[$name])) {
				$seen[$name] = true;
			} else {
				$missing[] = $path . ': endless ' . $name . ' of ' . $selector;
			}
		}
	}

	return $missing;
}

function test_panel_light_draw_census()
{
	$sources = panel_light_draw_census_sources(array('infinite', 'blur(', 'backdrop-filter', 'pg-light-draw'));
	$twins = array('still' => array(), 'plain' => array());

	foreach ($sources as $source) {
		$twins = array_merge_recursive($twins, panel_light_draw_census_twins($source));
	}

	$seen = array();
	$missing = array();

	foreach ($sources as $path => $source) {
		$missing = array_merge($missing, panel_light_draw_census_missing($path, $source, $twins, $seen));
	}

	pg_assert_same('', implode("\n", $missing), 'every blur and endless animation has its light twin (html.pg-light-draw, docs/memory/ui/panel-light-draw-census.md) or a reason in this file');

	$reasons = panel_light_draw_census_plain_blurs() + panel_light_draw_census_kept_animations() + panel_light_draw_census_site_output();
	pg_assert_same('', implode(', ', array_keys(array_diff_key($reasons, $seen))), 'no reason outlives the style it was written for');
}

// Blurs and loops made by a script never reach a stylesheet: only the dial's
// canvases blur themselves, and no animation is started without an end.
function test_panel_light_draw_census_scripts()
{
	$blur = array();
	$endless = array();

	foreach (panel_light_draw_census_sources(array('blur(', 'Infinity')) as $path => $source) {
		if (substr($path, -3) !== '.js') {
			continue;
		}

		if (preg_match('/\.style\.(?:filter|backdropFilter|webkitBackdropFilter)\s*=\s*["\'`][^;]*blur\(/', $source)) {
			$blur[] = $path;
		}
		if (preg_match('/\biterations\s*:\s*Infinity/', $source)) {
			$endless[] = $path;
		}
	}

	pg_assert_same(array('assets/js/pg_health_flow.js'), $blur, 'glow and bloom are hidden by the light drawing; the halo is a 2 px blur on a canvas');
	pg_assert_same(array(), $endless, 'no script starts an endless animation');
}

function test_panel_light_draw_census_catches_a_new_one()
{
	$twins = panel_light_draw_census_twins('html.pg-light-draw .a .b, html.pg-light-draw[data-bs-theme="dark"] .c { animation: none; } html.pg-light-draw .d { background: red; } html.pg-light-draw .e { color: red; } html.pg-light-draw * { backdrop-filter: none; }');
	$check = function ($css) use ($twins) {
		$seen = array();

		return panel_light_draw_census_missing('assets/css/x.css', $css, $twins, $seen);
	};

	pg_assert_same(1, count($check('.new { background: rgba(0,0,0,.1); backdrop-filter: blur(4px); }')), 'a blur on a see-through ground');
	pg_assert_same(1, count($check('@media (min-width: 1px) { .new { -webkit-backdrop-filter: saturate(2) blur(4px); backdrop-filter: saturate(2) blur(4px); } }')), 'counted once with its -webkit- twin, inside a media query');
	pg_assert_same(1, count($check('.new::before { filter: brightness(1) blur(4px); }')), 'a blurred element');
	pg_assert_same(1, count($check('.e { backdrop-filter: blur(4px); }')), 'a light rule that gives no ground is no twin');
	pg_assert_same(1, count($check('.new, .d { backdrop-filter: blur(4px); }')), 'each selector of the list needs one');
	pg_assert_same(0, count($check('.new { background: var(--pg-surface-float); backdrop-filter: blur(4px); }')), 'the floating surface');
	pg_assert_same(0, count($check('.new { background: color-mix(in srgb, red 10%, var(--pg-wash-base, transparent)); backdrop-filter: blur(4px); }')), 'a wash on its base');
	pg_assert_same(0, count($check('[data-bs-theme="dark"] .d { backdrop-filter: blur(4px); } .x { backdrop-filter: none; } /* backdrop-filter: blur(1px) */')), 'a theme\'s variant, none and a comment');
	pg_assert_same(array('assets/css/x.css: endless new-spin of .new'), $check('.new { animation: fade .2s ease-out, new-spin 1s cubic-bezier(.4, 0, .2, 1) infinite; }'), 'the endless one of two animations is named');
	pg_assert_same(1, count($check('.new { animation-name: other; animation-iteration-count: infinite; }')), 'the long form');
	pg_assert_same(0, count($check('.a .b { animation: new-spin 1s infinite; } .c { animation: new-spin 1s infinite; }')), 'stopped by a light rule');
	pg_assert_same(1, count($check('.d { animation: new-spin 1s infinite; }')), 'a ground does not stop an animation');
	pg_assert_same(1, count($check('$x = \'<div style="inset: 0;backdrop-filter: blur(4px);">\';')), 'a style of the markup');
}
