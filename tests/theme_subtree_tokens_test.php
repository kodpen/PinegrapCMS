<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A part of a page can carry the other theme: data-bs-theme on a pane, a
 * preview or a dialog. A var() in a custom property is worked out where it is
 * declared and inherited worked out, so a token made from one that differs by
 * theme has to be declared on [data-bs-theme] too, or the part draws with the
 * page's colour. Reads Bootstrap 6 and the panel's stylesheet and names every
 * token that breaks this.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The custom properties a stylesheet sets on whole themes, in its own order:
// a list of array('on' => 'root' | 'any' | 'light' | 'dark', 'layered' =>
// bool, 'tokens' => array(name => value)). Rules inside @media are left out:
// they answer the window or the system, not the attribute.
function theme_subtree_tokens_rules($css)
{
	$css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
	$names = array(
		':root'                 => 'root',
		'[data-bs-theme]'       => 'any',
		'[data-bs-theme=light]' => 'light',
		'[data-bs-theme=dark]'  => 'dark',
	);
	$rules = array();
	$open = array();
	$text = '';

	// Quoted text stays whole: a data: address holds ; and braces.
	preg_match_all('~"[^"]*"|\'[^\']*\'|[{};]|[^"\'{};]+~', $css, $parts);

	foreach ($parts[0] as $part) {
		if ($part === '{') {
			$open[] = array('selector' => trim($text), 'tokens' => array());
			$text = '';
			continue;
		}

		if (($part !== '}') && ($part !== ';')) {
			$text .= $part;
			continue;
		}

		if ($open && preg_match('~^\s*(--[\w-]+)\s*:\s*(.*)$~s', $text, $match)) {
			$open[count($open) - 1]['tokens'][$match[1]] = trim((string) preg_replace('~\s+~', ' ', $match[2]));
		}

		$text = '';

		if ($part === ';') {
			continue;
		}

		$rule = array_pop($open);

		if (!$rule || !$rule['tokens']) {
			continue;
		}

		$around = implode(' ', array_column($open, 'selector'));

		if (strpos($around, '@media') !== false) {
			continue;
		}

		foreach (explode(',', $rule['selector']) as $selector) {
			$selector = str_replace(array('"', "'"), '', trim($selector));

			if (isset($names[$selector])) {
				$rules[] = array(
					'on'      => $names[$selector],
					'layered' => strpos($around, '@layer') !== false,
					'tokens'  => $rule['tokens'],
				);
			}
		}
	}

	return $rules;
}

// The tokens a part in the other theme inherits in the page's colours: name
// => what it reads that differs by theme. $rules in the order the
// stylesheets load.
function theme_subtree_tokens_left(array $rules)
{
	$root = array();
	$again = array('any' => array(), 'light' => array(), 'dark' => array());

	// The value :root ends with: a rule outside the layers beats one in
	// them, else the later one wins.
	foreach (array(true, false) as $layered) {
		foreach ($rules as $rule) {
			if ($rule['layered'] !== $layered) {
				continue;
			}

			if ($rule['on'] === 'root') {
				$root = array_merge($root, $rule['tokens']);
			} else {
				$again[$rule['on']] = array_merge($again[$rule['on']], $rule['tokens']);
			}
		}
	}

	$differs = array();

	foreach ($again['dark'] as $name => $value) {
		if (!isset($again['light'][$name]) || ($again['light'][$name] !== $value)) {
			$differs[$name] = 'its own two values';
		}
	}

	// What reads a token that differs differs too, through any number of
	// steps.
	do {
		$found = false;

		foreach ($root as $name => $value) {
			if (isset($differs[$name]) || !preg_match_all('~var\(\s*(--[\w-]+)~', $value, $reads)) {
				continue;
			}

			foreach ($reads[1] as $read) {
				if (isset($differs[$read])) {
					$differs[$name] = $read;
					$found = true;
					break;
				}
			}
		}
	} while ($found);

	$left = array();

	foreach ($differs as $name => $why) {
		if (!isset($again['any'][$name]) && (!isset($again['light'][$name]) || !isset($again['dark'][$name]))) {
			$left[$name] = $why;
		}
	}

	ksort($left);

	return $left;
}

function theme_subtree_tokens_bootstrap()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/css/bootstrap.css');
}

function test_theme_subtree_tokens_are_set_again_on_a_part()
{
	$rules = array_merge(
		theme_subtree_tokens_rules(theme_subtree_tokens_bootstrap()),
		theme_subtree_tokens_rules((string) pg_css_bundle_text('assets/css/backend.min.css'))
	);

	pg_assert_true(count($rules) > 10, 'the theme blocks are found');
	pg_assert_same(array(), theme_subtree_tokens_left($rules),
		'tokens to declare on [data-bs-theme] as well as :root (name => what it reads)');
}

// The reader finds the fault: straight, through another token, and in one
// direction only; light-dark() alone is inherited as written and is no fault.
function test_theme_subtree_tokens_reader()
{
	$css = ':root { --a: var(--ground); --b: var(--a); --c: light-dark(#fff, #000); --d: url("x;{}"); }'
		. ' :root, [data-bs-theme="light"] { --ground: #fff; --same: 1px; }'
		. ' [data-bs-theme=dark] { --ground: #000; --same: 1px; }';

	pg_assert_same(array('--a' => '--ground', '--b' => '--a'), theme_subtree_tokens_left(theme_subtree_tokens_rules($css)));
	pg_assert_same(array(), theme_subtree_tokens_left(theme_subtree_tokens_rules($css . ' @layer x { [data-bs-theme] { --a: var(--ground); --b: var(--a); } }')));
	pg_assert_same(array('--only' => 'its own two values'), theme_subtree_tokens_left(theme_subtree_tokens_rules('[data-bs-theme="dark"] { --only: 1; }')),
		'a dark value with no light one stays on a light part of a dark page');
}

// What the panel writes again of Bootstrap's stays Bootstrap's value.
function test_theme_subtree_tokens_copies_match_bootstrap()
{
	$copied = array('--bs-btn-input-bg', '--bs-border-bg', '--bs-fg-bg', '--bs-accent-focus-ring', '--bs-inverse-focus-ring',
		'--bs-box-shadow', '--bs-box-shadow-xs', '--bs-box-shadow-sm', '--bs-box-shadow-lg', '--bs-box-shadow-xl');
	$bootstrap = array();
	$panel = array();

	foreach (theme_subtree_tokens_rules(theme_subtree_tokens_bootstrap()) as $rule) {
		if ($rule['on'] === 'root') {
			$bootstrap = array_merge($bootstrap, $rule['tokens']);
		}
	}

	foreach (theme_subtree_tokens_rules((string) pg_css_bundle_text('assets/css/backend.min.css')) as $rule) {
		if (($rule['on'] === 'any') && !$rule['layered']) {
			$panel = array_merge($panel, $rule['tokens']);
		}
	}

	foreach ($copied as $name) {
		pg_assert_true(isset($bootstrap[$name]), $name . ' is still a token of Bootstrap');
		pg_assert_same($bootstrap[$name], $panel[$name] ?? null, $name);
	}
}

// Rules that ask for a dark element anywhere around them also match in a
// light part of a dark page: a select's chevron, the Workspace menu's icons
// and a flow box's colour read the nearest theme instead.
function test_theme_subtree_tokens_rules_read_the_nearest_theme()
{
	$css = (string) pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_same(0, preg_match_all('~\[data-bs-theme="dark"\] (?:select\.pg-input|\.wsf-group-|\.ws-channel-link\[data-ws-nav)~', $css), 'no rule by a dark ancestor');
	pg_assert_same(2, preg_match_all('~\n  --pg-select-chevron: url\(~', $css), 'one chevron a theme');
	pg_assert_same(1, preg_match('~\nselect\.pg-input \{[^}]*\n  background-image: var\(--pg-select-chevron\);~', $css), 'the field reads it');
	pg_assert_same(1, preg_match('~\n\.form-control \{\n  --bs-control-select-bg: var\(--pg-select-chevron\);\n  --bs-control-select-bg-dark: var\(--pg-select-chevron\);\n\}~', $css), "Bootstrap's own select too");
}
