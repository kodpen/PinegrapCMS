<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What tools/check_look.php counts in a panel stylesheet, apart so the tests
 * can load it: declarations outside the look's recipes that set a font size
 * or weight off the type scale, or a colour that is not a token.
 *
 * Not counted: custom property declarations (they define tokens), the
 * look's own blocks (each opened by a banner comment naming "Look A:" and
 * running to the next banner or the end of the file), relative sizes (em,
 * %, keywords) and values read from var().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER') && (PHP_SAPI !== 'cli')) {
	http_response_code(403);
	exit('Forbidden');
}

/**
 * The panel stylesheets the check reads, relative to pinegrap/: every source
 * of backend.min.css as its list file names them
 * (includes/asset_lists/css/backend.txt, read as pg_asset_list_parse() does,
 * without loading functions.php), then the others.
 *
 * @return array
 */
function pg_look_stylesheets()
{
	$backend = array();
	$list = @file_get_contents(dirname(__DIR__) . '/pinegrap/includes/asset_lists/css/backend.txt');

	foreach (preg_split('/\r\n|\r|\n/', (string) $list) as $line) {
		$line = trim($line);

		if (($line !== '') && ($line[0] !== '#')) {
			$backend[] = $line;
		}
	}

	return array_merge($backend ? $backend : array('assets/css/backend.src.css'), array(
		'assets/css/pg_dash.src.css',
		'assets/css/pg_visitors.src.css',
		'assets/css/ws_today.src.css',
		'assets/css/pg_image_editor.src.css',
		'assets/css/pg_tour.css',
		'assets/css/pg_datetime.css',
	));
}

/**
 * The font sizes of the type scale in px (look A: 11, 12, 13, 14, 15, 17,
 * 24); a rem value is read at 16 px.
 *
 * @return array
 */
function pg_look_font_sizes()
{
	return array(11, 12, 13, 14, 15, 17, 24);
}

/**
 * The font weights of the type scale.
 *
 * @return array
 */
function pg_look_font_weights()
{
	return array('400', '500', '550', '650', 'normal');
}

/**
 * The stylesheet without its comments and without the look's own blocks.
 *
 * @param string $css
 * @return string
 */
function pg_look_strip($css)
{
	$css = (string) $css;
	// A banner is a comment opening with a row of "=". A look block runs from
	// its banner to the next banner or the end of the file.
	$parts = preg_split('#(/\*\s*={10,}.*?\*/)#s', $css, -1, PREG_SPLIT_DELIM_CAPTURE);
	$kept = '';
	$in_look = false;

	foreach ($parts as $i => $part) {
		if ($i % 2 === 1) {
			$in_look = (strpos($part, 'Look A:') !== false);
			continue;
		}
		if (!$in_look) {
			$kept .= $part;
		}
	}

	return (string) preg_replace('#/\*.*?\*/#s', ' ', $kept);
}

/**
 * Declarations of a stylesheet as property => value pairs, in order;
 * custom properties left out.
 *
 * @param string $css comments already removed
 * @return array list of array(property, value)
 */
function pg_look_declarations($css)
{
	preg_match_all('/(?<=[{;])\s*(-?[a-zA-Z][a-zA-Z-]*)\s*:\s*([^;{}]*?)\s*(?=[;}])/', (string) $css, $m, PREG_SET_ORDER);
	$out = array();

	foreach ($m as $d) {
		$out[] = array(strtolower($d[1]), $d[2]);
	}

	return $out;
}

/**
 * Whether a font-size value is off the scale: a px, rem or pt length that
 * is not one of the scale's sizes. Relative sizes, keywords and var() pass.
 *
 * @param string $value
 * @return bool
 */
function pg_look_size_off_scale($value)
{
	$value = trim(preg_replace('/\s*!important\s*$/i', '', (string) $value));

	if (!preg_match('/^(\d*\.?\d+)(px|rem|pt)$/i', $value, $m)) {
		return false;
	}
	$px = (float) $m[1] * ((strtolower($m[2]) === 'rem') ? 16 : ((strtolower($m[2]) === 'pt') ? 4 / 3 : 1));

	foreach (pg_look_font_sizes() as $size) {
		if (abs($px - $size) < 0.01) {
			return false;
		}
	}

	return true;
}

/**
 * Whether a font-weight value is off the scale.
 *
 * @param string $value
 * @return bool
 */
function pg_look_weight_off_scale($value)
{
	$value = strtolower(trim(preg_replace('/\s*!important\s*$/i', '', (string) $value)));

	if ($value === '' || strpos($value, 'var(') === 0 || in_array($value, array('inherit', 'initial', 'unset', 'revert'), true)) {
		return false;
	}

	return !in_array($value, pg_look_font_weights(), true);
}

/**
 * How many colours a value writes as a literal: hex, rgb(), rgba(), hsl(),
 * hsla(), white or black.
 *
 * @param string $value
 * @return int
 */
function pg_look_colour_literals($value)
{
	return (int) preg_match_all('/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\(|\b(?:white|black)\b/i', (string) $value);
}

/**
 * The counts of one stylesheet.
 *
 * @param string $css
 * @return array 'size', 'weight', 'colour' => int
 */
function pg_look_counts($css)
{
	$counts = array('size' => 0, 'weight' => 0, 'colour' => 0);

	foreach (pg_look_declarations(pg_look_strip($css)) as $d) {
		list($property, $value) = $d;

		if ($property === 'font-size' && pg_look_size_off_scale($value)) {
			$counts['size']++;
		} elseif ($property === 'font-weight' && pg_look_weight_off_scale($value)) {
			$counts['weight']++;
		}
		$counts['colour'] += pg_look_colour_literals($value);
	}

	return $counts;
}

/**
 * Whether a file (relative to pinegrap/) is panel markup whose old button
 * and tab classes are counted: a panel PHP screen or script source by
 * bs6_scope_kind(). Site output (Bootstrap 5.3.8), files shared with the
 * site, the visual designer (style_designer*), bundles (.min.js) and
 * assets/lib are left out.
 *
 * @param string $path
 * @param string $kind bs6_scope_kind() of the path
 * @return bool
 */
function pg_look_markup_file($path, $kind)
{
	$path = str_replace('\\', '/', (string) $path);
	$base = basename($path);
	$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

	return $kind === 'panel'
		&& ($ext === 'php' || $ext === 'js')
		&& strpos($base, 'style_designer') !== 0
		&& !preg_match('/\.min\.js$/', $base)
		&& strpos($path, 'assets/lib/') !== 0;
}

/**
 * The source with its comments blanked out, offsets kept: PHP comments by
 * the tokenizer, JavaScript block comments and line comments that start a
 * line. A comment that names an old class is not markup.
 *
 * @param string $source
 * @param string $ext 'php' or 'js'
 * @return string
 */
function pg_look_blank_comments($source, $ext)
{
	$source = (string) $source;
	$blank = function ($m) {
		return preg_replace('/[^\n]/', ' ', $m[0]);
	};

	if ($ext === 'php') {
		$out = '';
		foreach (token_get_all($source) as $token) {
			if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
				$out .= preg_replace('/[^\n]/', ' ', $token[1]);
			} else {
				$out .= is_array($token) ? $token[1] : $token;
			}
		}
		return $out;
	}

	$source = (string) preg_replace_callback('#/\*.*?\*/#s', $blank, $source);

	return (string) preg_replace_callback('#^[ \t]*//[^\n]*#m', $blank, $source);
}

/**
 * How many old Bootstrap buttons and tab strips a panel source draws:
 * 'button' counts `btn btn-`, 'tabs' the classes nav-tabs, nav-pills and
 * nav-underline. A Workspace file (a path holding `workspace`) also gets
 * 'field': each form-control, form-label or form-text class, the old
 * fields the kit's form parts replace (formRow() is built from them).
 * Comments and the given site-output ranges are left out.
 *
 * @param string $source
 * @param string $ext 'php' or 'js'
 * @param array $skip list of array(start, end) byte ranges not counted
 * @param string $path file path relative to pinegrap/, '' when unknown
 * @return array 'button', 'tabs' (and 'field' for a Workspace file) => int
 */
function pg_look_markup_counts($source, $ext, array $skip = array(), $path = '')
{
	$source = pg_look_blank_comments($source, strtolower((string) $ext));

	foreach ($skip as $range) {
		$start = max(0, (int) $range[0]);
		$end = min(strlen($source), (int) $range[1]);
		if ($end > $start) {
			$source = substr_replace($source, str_repeat(' ', $end - $start), $start, $end - $start);
		}
	}

	$counts = array(
		'button' => (int) preg_match_all('/(?<![\w-])btn btn-/', $source),
		'tabs' => (int) preg_match_all('/(?<![\w-])nav-(?:tabs|pills|underline)(?![\w-])/', $source),
	);

	if (strpos(str_replace('\\', '/', (string) $path), 'workspace') !== false) {
		$counts['field'] = (int) preg_match_all('/(?<![\w-])form-(?:control|label|text)(?![\w-])/', $source);
	}

	return $counts;
}

/**
 * The stylesheets whose side bars are counted, relative to pinegrap/: the
 * panel stylesheets, the Workspace's guest and approval pages and the
 * visual designer's own screens. Only the bar is counted in the last ones.
 *
 * @return array
 */
function pg_look_bar_stylesheets()
{
	return array_merge(pg_look_stylesheets(), array(
		'assets/css/workspace_guest.css',
		'assets/css/workspace_approval.css',
		'assets/css/style_designer.css',
		'assets/css/style_designer_theme_drawer.css',
		'assets/css/style_designer_console.css',
	));
}

/**
 * The rules of a stylesheet as selector and body, comments removed; a rule
 * inside @media or another rule is listed with its own selector, and the
 * declarations of an outer rule before a nested one stay with the outer.
 *
 * @param string $css
 * @return array list of array(selector, body)
 */
function pg_look_css_rules($css)
{
	$css = (string) preg_replace('#/\*.*?\*/#s', ' ', (string) $css);
	$stack = array();
	$rules = array();
	$buf = '';
	$len = strlen($css);

	for ($i = 0; $i < $len; $i++) {
		$c = $css[$i];

		if ($c === '{') {
			// Text before the last ";" belongs to the enclosing rule.
			$cut = strrpos($buf, ';');
			if (($cut !== false) && $stack) {
				$stack[count($stack) - 1][1] .= substr($buf, 0, $cut + 1);
				$buf = substr($buf, $cut + 1);
			}
			$stack[] = array(trim($buf), '');
			$buf = '';
		} elseif ($c === '}') {
			if ($stack) {
				$frame = array_pop($stack);
				$rules[] = array($frame[0], $frame[1] . $buf);
			}
			$buf = '';
		} else {
			$buf .= $c;
		}
	}

	return $rules;
}

/**
 * What a colour of a side edge is: 'none' (transparent), 'line' (a border
 * or rule token: a quotation's line, a divider), 'surface' (a surface
 * token: the gap between two segments), 'token' (any other token, an
 * accent or a state) or 'other' (a literal, currentColor). The first var()
 * names the colour, so color-mix() of a line token is a line.
 *
 * @param string $colour
 * @return string
 */
function pg_look_bar_colour_kind($colour)
{
	$colour = strtolower(trim((string) $colour));

	if ($colour === 'transparent') {
		return 'none';
	}
	if (!preg_match('/var\(\s*(--[a-z0-9-]+)/', $colour, $m)) {
		return 'other';
	}
	// The designer's own line tokens (--sd-panel-border, --sd-border-strong,
	// --sd-input-border) are lines too: a reply thread's or a nested list's guide.
	if (preg_match('/^--(?:pg|bs)-border-color|^--pg-rule$|-line$|^--sd-(?:panel-|input-)?border/', $m[1])) {
		return 'line';
	}
	if (preg_match('/^--(?:pg-bg-|pg-surface|bs-body-bg$|pgie-surface$)/', $m[1])) {
		return 'surface';
	}

	return 'token';
}

/**
 * The width of a border or a shadow offset in px, or null when it is not a
 * length the check can read (a var(), a percentage).
 *
 * @param string $value
 * @return float|null
 */
function pg_look_bar_length($value)
{
	$value = strtolower(trim((string) $value));
	$keywords = array('thin' => 1, 'medium' => 3, 'thick' => 5, '0' => 0);

	if (isset($keywords[$value])) {
		return (float) $keywords[$value];
	}
	if (preg_match('/^(-?\d*\.?\d+)(px|rem|em)$/', $value, $m)) {
		return (float) $m[1] * (($m[2] === 'px') ? 1 : 16);
	}

	return null;
}

/**
 * A value split on spaces or commas outside parentheses.
 *
 * @param string $value
 * @param string $sep ' ' or ','
 * @return array
 */
function pg_look_bar_split($value, $sep)
{
	$parts = array();
	$depth = 0;
	$cur = '';

	foreach (str_split((string) $value) as $c) {
		if ($c === '(') {
			$depth++;
		} elseif ($c === ')') {
			$depth--;
		}
		$split = ($depth === 0) && (($sep === ',') ? ($c === ',') : ctype_space($c));
		if ($split) {
			if (trim($cur) !== '') {
				$parts[] = trim($cur);
			}
			$cur = '';
		} else {
			$cur .= $c;
		}
	}
	if (trim($cur) !== '') {
		$parts[] = trim($cur);
	}

	return $parts;
}

/**
 * Whether one box-shadow value draws a side bar: an inset shadow offset 2 px
 * or more to the right with no vertical offset, blur or spread, in a colour
 * that is not transparent, a line or a surface.
 *
 * @param string $value
 * @return bool
 */
function pg_look_bar_shadow($value)
{
	foreach (pg_look_bar_split(preg_replace('/\s*!important\s*$/i', '', (string) $value), ',') as $shadow) {
		$parts = pg_look_bar_split($shadow, ' ');
		if (!in_array('inset', array_map('strtolower', $parts), true)) {
			continue;
		}
		$lengths = array();
		$colour = '';
		foreach ($parts as $part) {
			if (strtolower($part) === 'inset') {
				continue;
			}
			$len = pg_look_bar_length($part);
			if ($len !== null) {
				$lengths[] = $len;
			} else {
				$colour .= ' ' . $part;
			}
		}
		if ((count($lengths) >= 2) && ($lengths[0] >= 2) && (max(array_map('abs', array_slice($lengths, 1))) == 0)
			&& !in_array(pg_look_bar_colour_kind($colour === '' ? 'currentColor' : $colour), array('none', 'line', 'surface'), true)) {
			return true;
		}
	}

	return false;
}

/**
 * How many side bars a stylesheet draws: a rule that colours the left or
 * inline-start edge alone 2 px wide or more, by border-left or
 * border-inline-start (the shorthand, or the -width with a colour in the
 * same rule) or by an inset box-shadow of <n>px 0 0. A rule that only
 * recolours that edge with a token (a state on a bar set elsewhere) counts
 * too. Not a bar: an edge in a line token (a quotation's line, a divider),
 * in a surface token (the gap between two segments), transparent (kept for
 * a hover), a width the check cannot read (a var()), a 1 px hairline, and
 * any rule whose selector names a drag or a drop (the line where a dragged
 * item lands). Comments are left out; the look's own blocks are counted.
 *
 * @param string $css
 * @return int
 */
function pg_look_bar_count($css)
{
	$count = 0;

	foreach (pg_look_css_rules($css) as $rule) {
		list($selector, $body) = $rule;

		if (($selector === '') || ($selector[0] === '@') || preg_match('/drag|drop/i', $selector)) {
			continue;
		}
		$width = null;
		$colour = null;
		$colour_only = null;

		foreach (pg_look_declarations('{' . $body . '}') as $d) {
			list($property, $value) = $d;
			$value = trim(preg_replace('/\s*!important\s*$/i', '', $value));

			if (($property === 'border-left') || ($property === 'border-inline-start')) {
				$width = 3.0;
				$colour = 'currentColor';
				$colour_only = null;
				$style_none = false;
				$rest = array();
				foreach (pg_look_bar_split($value, ' ') as $part) {
					$len = pg_look_bar_length($part);
					if ($len !== null) {
						$width = $len;
					} elseif (preg_match('/^var\(\s*--[a-z0-9-]*(?:width|size)\b/i', $part)) {
						$width = null;
					} elseif (in_array(strtolower($part), array('none', 'hidden'), true)) {
						$style_none = true;
					} elseif (!in_array(strtolower($part), array('solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset'), true)) {
						$rest[] = $part;
					}
				}
				if ($style_none) {
					$width = 0.0;
				}
				if ($rest) {
					$colour = implode(' ', $rest);
				}
			} elseif (($property === 'border-left-width') || ($property === 'border-inline-start-width')) {
				$width = pg_look_bar_length($value);
			} elseif (($property === 'border-left-color') || ($property === 'border-inline-start-color')) {
				$colour = $value;
				if ($width === null) {
					$colour_only = $value;
				}
			} elseif (($property === 'box-shadow') && pg_look_bar_shadow($value)) {
				$count++;
			}
		}

		if (($width !== null) && ($width >= 2) && ($colour !== null)
			&& !in_array(pg_look_bar_colour_kind($colour), array('none', 'line', 'surface'), true)) {
			$count++;
		} elseif (($width === null) && ($colour_only !== null) && (pg_look_bar_colour_kind($colour_only) === 'token')) {
			$count++;
		}
	}

	return $count;
}

/**
 * Every side bar of a stylesheet with its selector, for a reader looking
 * for them (php tools/check_look.php --bars <file>).
 *
 * @param string $css
 * @return array list of selectors, one entry a bar
 */
function pg_look_bar_selectors($css)
{
	$out = array();

	foreach (pg_look_css_rules($css) as $rule) {
		$n = pg_look_bar_count($rule[0] . '{' . $rule[1] . '}');
		for ($i = 0; $i < $n; $i++) {
			$out[] = preg_replace('/\s+/', ' ', $rule[0]);
		}
	}

	return $out;
}
