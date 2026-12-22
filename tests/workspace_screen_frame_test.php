<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the frame of the Workspace screens: every screen but the
 * channel one sits in .ws-shell-main, which pads it for all of them; sticky
 * status columns stay below the fixed panel header; the MCP servers card
 * wraps on a phone.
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

function ws_frame_css_source()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

// The body of the first rule whose selector list ends with $selector.
function ws_frame_css_rule($source, $selector)
{
	if (preg_match('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $source, $match) !== 1) {
		return '';
	}

	return $match[1];
}

// Every screen in .ws-shell-main takes its padding from the wrapper itself,
// never from a list of screens: a screen left out of such a list ran its
// cards against the edge of the page (calendar subscription, tables).
function test_ws_frame_shell_main_pads_every_screen()
{
	$source = ws_frame_css_source();

	pg_assert_true(preg_match('/body\.workspace:(?:is|not)\(\.workspace_/', $source) !== 1, 'no frame rule names a list of workspace screens');

	$main = ws_frame_css_rule($source, "\nbody.workspace .ws-shell-main");
	pg_assert_true(strpos($main, 'padding: 0 .75rem .75rem;') !== false, '.ws-shell-main is padded on every workspace screen');

	pg_assert_true(strpos($source, '.ws-shell-main > .row {' . "\n" . '  --bs-gutter-x: 0;') === false, 'a row in .ws-shell-main keeps its gutter');
	pg_assert_true(preg_match('/(^|\n)[^\n{]*#ws-root\s*\{\s*padding/', $source) !== 1, '#ws-root adds no second padding');
}

// .ws-shell-main has no top padding, so a row at its top rises by its
// vertical gutter over the breadcrumb bar, and .ws-shell-main is a flex item,
// painted after the bar: the bar is positioned so its back arrow and crumbs
// stay on top, and has no z-index, so it makes no stacking context.
function test_ws_frame_breadcrumb_stays_above_a_rising_row()
{
	$rule = ws_frame_css_rule(ws_frame_css_source(), "\n.pg-breadcrumb");

	pg_assert_contains('position: relative;', $rule);
	pg_assert_true(strpos($rule, 'z-index') === false, 'the breadcrumb bar makes no stacking context');
}

// The toolbar runs over the padding, across the whole width.
function test_ws_frame_toolbar_spans_the_padding()
{
	$source = ws_frame_css_source();

	pg_assert_true(strpos($source, 'body.workspace .ws-shell-main #ws-root > .pg-toolbar,' . "\n" . 'body.workspace .ws-shell-main > #button_bar {' . "\n" . '  max-width: none;' . "\n" . '  margin-left: -.75rem;' . "\n" . '  margin-right: -.75rem;') !== false, 'both toolbars stretch over the padding');
	pg_assert_true(preg_match('/\nbody\.workspace \.ws-shell-main > #button_bar\s*\{\s*padding: \.5rem \.75rem;\s*border-bottom/', $source) === 1, 'the server-drawn toolbar is padded and underlined');
}

// Every Workspace screen but the channel one sits in the shared wrapper.
function test_ws_frame_screens_use_the_shell()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	foreach (glob($root . 'workspace_*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		if (strpos($source, '<main id="content"') === false) {
			continue;
		}

		$name = basename($file, '.php');
		pg_assert_true(preg_match("/'extra classes'\s*=>\s*'workspace " . preg_quote($name, '/') . "'/", $source) === 1, $name . ' carries the workspace body classes');
		pg_assert_true(preg_match('/<main id="content" class="container-fluid p-0">\s*<div class="ws-shell">\s*<div class="ws-shell-main">/', $source) === 1, $name . ' draws its columns in .ws-shell-main');
	}
}

// Sticky columns stop below the 50px panel header, not under it.
function test_ws_frame_sticky_columns_below_header()
{
	$source = ws_frame_css_source();

	foreach (array('.ws-tl-side') as $selector) {
		$rule = ws_frame_css_rule($source, "\n" . $selector);
		pg_assert_true(strpos($rule, 'position: sticky;') !== false, $selector . ' is sticky');
		pg_assert_true(strpos($rule, 'top: calc(var(--pg-navbar-h) + 1rem);') !== false, $selector . ' sticks below the panel header');
	}
}

// The MCP servers heading and rows wrap; other .ws-dept-row lists do not.
function test_ws_frame_mcp_rows_wrap()
{
	$source = ws_frame_css_source();

	pg_assert_true(strpos(ws_frame_css_rule($source, '#ws-mcp > .card-header'), 'flex-wrap: wrap;') !== false, 'the MCP servers card header wraps');
	pg_assert_true(strpos(ws_frame_css_rule($source, '#ws-mcp > .card-body > .ws-dept-row'), 'flex-wrap: wrap;') !== false, 'an MCP server row wraps');
	pg_assert_true(strpos(ws_frame_css_rule($source, '#ws-mcp > .card-body > .ws-dept-row > .ws-grow'), 'flex-basis: 12rem;') !== false, 'an MCP server name column keeps 12rem before the buttons wrap');
	pg_assert_true(strpos(ws_frame_css_rule($source, "\n.ws-dept-row"), 'flex-wrap') === false, '.ws-dept-row itself still does not wrap');
}

// A small select keeps its longest option clear of its arrow (the panel's
// small fields are 0.5rem across; v6's three of them ended where the arrow
// began).
function test_ws_frame_small_select_keeps_its_arrow_clear()
{
	$rule = ws_frame_css_rule(ws_frame_css_source(), 'select.form-control.form-control-sm:not([multiple], [size]:not([size="1"]))');

	pg_assert_contains('--bs-control-select-bg-position: right .5rem center;', $rule);
	pg_assert_contains('padding-inline-end: 1.75rem;', $rule);
}

// The panel's foot stands at the window's bottom on a short screen: the
// content column is at least the window under the top bar and the foot takes
// the space left over. No fixed foot over the content.
function test_ws_frame_foot_at_the_window_bottom()
{
	$source = ws_frame_css_source();

	pg_assert_true(preg_match('/body:not\(\.toolbar\) \.software-content \{\s*display: flex;\s*flex-direction: column;\s*min-height: calc\(100vh - var\(--pg-navbar-h\)\);/', $source) === 1, 'the content column is at least the window under the top bar');
	pg_assert_contains('margin-top: auto;', ws_frame_css_rule($source, 'body:not(.toolbar) .software-content > #footer'));
	pg_assert_true(preg_match('/#footer\s*\{[^}]*position:\s*(fixed|sticky)/', $source) !== 1, 'the foot is never fixed over the content');
}

// The channel view of workspace.php prints no foot and fills the window;
// Today (.ws-home) keeps the foot. output_footer() itself prints the same on
// every screen, as the script switches the two views in place.
function test_ws_frame_channel_view_has_no_foot()
{
	$source = ws_frame_css_source();

	pg_assert_contains('display: none !important;', ws_frame_css_rule($source, 'body.workspace_channels .software-content:not(:has(.ws-home)) > #footer'));
	pg_assert_contains('height: calc(100vh - var(--pg-navbar-h));', ws_frame_css_rule($source, "\n.ws-app:not(:has(.ws-home))"));

	$footer = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	pg_assert_true(preg_match('/function output_footer\(\$properties = false\)\s*\{\s*\$output_software_labeling = \'\';\s*if \(PRIVATE_LABEL != true\)/', $footer) === 1, 'output_footer() decides its lines by private label alone');
}

// The top bar's search field shows no Ctrl+K on a Workspace screen, and the
// heading's description ends 16px before the centred field.
function test_ws_frame_top_bar_on_workspace_screens()
{
	$source = ws_frame_css_source();

	pg_assert_contains('display: none;', ws_frame_css_rule($source, 'body.workspace #header .pg-searchbar-kbd'));
	pg_assert_contains('max-width: min(26rem, calc(50% - (var(--pg-searchbar-w) / 2) - 15.375rem));', ws_frame_css_rule($source, '#header:has(.pg-searchbar) .pg-navhead'));
}
