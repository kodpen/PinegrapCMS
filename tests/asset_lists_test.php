<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list files of the minified scripts and stylesheets
 * (includes/fn/asset_lists.php, includes/asset_lists/).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_asset_list_parse_reads_one_source_a_line()
{
	$text = "# assets/js/x.min.js\r\n# Why the order.\n\n  assets/js/a.js  \nassets/js/b.js\r\n\n# a note between\nassets/js/c.js";

	pg_assert_same(array('assets/js/a.js', 'assets/js/b.js', 'assets/js/c.js'), pg_asset_list_parse($text));
	pg_assert_same(array(), pg_asset_list_parse(''), 'an empty file');
	pg_assert_same(array(), pg_asset_list_parse("# only a comment\n"), 'only comments');
}

function test_asset_lists_files_name_their_bundles()
{
	foreach (array('js', 'css') as $kind) {
		$files = glob(PG_FUNCTIONS_DIR . '/includes/asset_lists/' . $kind . '/*');
		pg_assert_true(count($files) > 0, "$kind lists exist");

		foreach ($files as $path) {
			$name = basename($path);
			pg_assert_true((bool) preg_match('/^[a-z0-9_]+\.txt$/', $name), "$kind/$name is read (lower case, .txt)");
			pg_assert_true(count(pg_asset_list_parse(file_get_contents($path))) > 0, "$kind/$name names a source");
		}
	}

	foreach (array_keys(pg_asset_lists('js')) as $name) {
		pg_assert_true(strpos($name, 'style_designer') !== 0, "$name: the designer's bundles are worked out in pg_js_bundles(), not listed");
	}

	// backend.min.css and style_designer.min.css may be built from several
	// sources; the others are printed as one address by their screens, so
	// they keep one source.
	foreach (pg_asset_lists('css') as $name => $sources) {
		if (!in_array($name, array('backend', 'style_designer'), true)) {
			pg_assert_same(1, count($sources), "css/$name.txt: one source a stylesheet");
		}
	}
}

function test_asset_lists_build_the_bundles()
{
	$js = pg_js_bundles();
	pg_assert_same(pg_asset_lists('js')['workspace'], $js['assets/js/workspace.min.js'], 'a list file is its bundle');
	pg_assert_same('assets/js/workspace.js', end($js['assets/js/workspace.min.js']), 'in its order');
	pg_assert_same(array('assets/js/pg_token_retry.js', 'assets/js/workspace_dates.js', 'assets/js/pg_typed_amount.js', 'assets/js/backend.src.js', 'assets/js/pg_search_window.js', 'assets/js/pg_panel_search.js', 'assets/js/pg_form_keeper.js', 'assets/js/pg_record_follow.js', 'assets/js/pg_print_light.js', 'assets/js/pg_call_ring.js', 'assets/js/pg_launch_summary.js', 'assets/js/workspace_ref_drag.js'), $js['assets/js/backend.min.js'], 'the renewal of a stale form token, the dates, the reader of typed amounts, the panel script, the search window and the search box of the panel, the keeper of typed work, the listener that keeps an open screen up with an assistant, the light scheme on paper, the call card, the agency summary drawer and the drag of a list row into the Assistant, on every panel screen');
	pg_assert_true(isset($js['assets/js/style_designer.min.js']), 'the designer is added');

	$css = pg_css_bundles();
	pg_assert_same(pg_asset_lists('css')['backend'], $css['assets/css/backend.min.css'], 'a stylesheet is built from its list');
	pg_assert_same('assets/css/backend.src.css', $css['assets/css/backend.min.css'][0], 'backend.src.css first');
}

function test_css_bundle_join_keeps_each_source_apart()
{
	pg_assert_same('', pg_css_bundle_join(array()), 'nothing');
	pg_assert_same(".a { }\n", pg_css_bundle_join(array(".a { }\n")), 'one source is itself');
	pg_assert_same(".a { }\n.b { }\n", pg_css_bundle_join(array(".a { }\n", ".b { }\n")), 'in order, as they are');
	pg_assert_same(".a { }\n.b { }", pg_css_bundle_join(array('.a { }', '.b { }')), 'a line break after a source that has none');
	pg_assert_same(".a { }\n.b { }", pg_css_bundle_join(array('.a { }', '', '.b { }')), 'an empty source adds nothing');
}

function test_css_bundle_text_is_the_joined_sources()
{
	$bundle = 'assets/css/backend.min.css';
	$texts = array();

	foreach (pg_css_bundles()[$bundle] as $source) {
		$texts[] = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $source);
	}

	pg_assert_same(pg_css_bundle_join($texts), pg_css_bundle_text($bundle));
	pg_assert_contains('.pg-toolbar', pg_css_bundle_text($bundle), 'the panel rules are read');
	pg_assert_same('', pg_css_bundle_text('assets/css/no_such.min.css'), 'an unknown stylesheet');
}

// In src mode each source is its own <link>, so none may leave a block open
// for the next one: braces balance in every source, outside comments and
// quoted strings.
function test_css_bundle_sources_are_whole()
{
	foreach (pg_css_bundles() as $bundle => $sources) {
		foreach ($sources as $source) {
			$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $source);
			$css = (string) preg_replace('~/\*.*?\*/|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'~s', '', $css);
			pg_assert_same(substr_count($css, '{'), substr_count($css, '}'), $bundle . ': ' . $source . ' closes every block it opens');
		}
	}
}

function test_css_bundle_files_follow_the_mode()
{
	$bundle = 'assets/css/backend.min.css';

	pg_assert_same(pg_css_bundles()[$bundle], pg_css_bundle_files($bundle, false), 'src mode: the sources, in order');
	pg_assert_same(is_file(PG_FUNCTIONS_DIR . '/' . $bundle) ? array($bundle) : pg_css_bundles()[$bundle], pg_css_bundle_files($bundle, true), 'minified: the built copy when it is there');
	pg_assert_same(array(), pg_css_bundle_files('assets/css/no_such.min.css', false), 'an unknown stylesheet');
}

function test_control_panel_stylesheet_urls_keep_a_private_label_sheet()
{
	$defaults = array('/pinegrap/assets/css/backend.src.css?v=1', '/pinegrap/assets/css/backend_more.src.css?v=2');

	pg_assert_same($defaults, pg_control_panel_stylesheet_urls($defaults[0], $defaults), 'the default: every source in src mode');
	pg_assert_same(array('/pinegrap/assets/css/backend.min.css?v=3'), pg_control_panel_stylesheet_urls('/pinegrap/assets/css/backend.min.css?v=3', array('/pinegrap/assets/css/backend.min.css?v=3')), 'minified: one address');
	pg_assert_same(array('https://cdn.example.com/panel.css'), pg_control_panel_stylesheet_urls('https://cdn.example.com/panel.css', $defaults), 'a private-label stylesheet replaces the panel\'s own');
	pg_assert_same(array('/x.css'), pg_control_panel_stylesheet_urls('/x.css', array()), 'no default list');
}

// config.php naming the panel's own first source (the example its template
// gives, or a src-mode default saved with an older ?v=) gets the sources
// after it too: the first alone would drop every rule LF4 moved out of it.
function test_control_panel_stylesheet_urls_follow_a_configured_first_source()
{
	$minified = array('/pinegrap/assets/css/backend.min.css?v=3');
	$sources = array('/pinegrap/assets/css/backend.src.css?v=1', '/pinegrap/assets/css/backend_more.src.css?v=2');

	pg_assert_same(array('/pinegrap/assets/css/backend.src.css', '/pinegrap/assets/css/backend_more.src.css?v=2'), pg_control_panel_stylesheet_urls('/pinegrap/assets/css/backend.src.css', $minified, $sources), 'the template\'s example: its address, then the other sources');
	pg_assert_same(array('/pinegrap/assets/css/backend.src.css?v=0', '/pinegrap/assets/css/backend_more.src.css?v=2'), pg_control_panel_stylesheet_urls('/pinegrap/assets/css/backend.src.css?v=0', $sources, $sources), 'an older stamp in src mode');
	pg_assert_same(array('https://example.test/pinegrap/assets/css/backend.src.css', '/pinegrap/assets/css/backend_more.src.css?v=2'), pg_control_panel_stylesheet_urls('https://example.test/pinegrap/assets/css/backend.src.css', $minified, $sources), 'with the host');
	pg_assert_same(array('https://cdn.example.com/backend.src.css'), pg_control_panel_stylesheet_urls('https://cdn.example.com/backend.src.css', $minified, $sources), 'a private-label sheet of the same name elsewhere stays alone');
	pg_assert_same(array('/pinegrap/assets/css/backend.min.css?v=1'), pg_control_panel_stylesheet_urls('/pinegrap/assets/css/backend.min.css?v=1', $minified, $sources), 'the built copy holds every source');
}

// The visual designer's stylesheet is built from its list, style_designer.css
// first; a source added beside it is named style_designer_<topic>.css, so the
// Bootstrap 6 checks read it as the editor's. The screen prints one <link> a
// file of pg_css_bundle_files().
function test_designer_stylesheet_is_built_from_its_list()
{
	$bundle = 'assets/css/style_designer.min.css';
	$sources = pg_css_bundles()[$bundle];

	pg_assert_same(pg_asset_lists('css')['style_designer'], $sources, 'built from its list');
	pg_assert_same('assets/css/style_designer.css', $sources[0], 'style_designer.css first');

	foreach (array_slice($sources, 1) as $source) {
		pg_assert_true((bool) preg_match('~^assets/css/style_designer_[a-z0-9_]+\.css$~', $source), $source . ' is named style_designer_<topic>.css');
	}

	pg_assert_contains('.sd-', pg_css_bundle_text($bundle), 'the editor rules are read');
	pg_assert_same($sources, pg_css_bundle_files($bundle, false), 'src mode: the sources, in order');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("pg_css_bundle_files('assets/css/style_designer.min.css')", $screen, 'the screen links what the mode serves');
	pg_assert_true(strpos($screen, 'href="assets/css/style_designer.css') === false, 'no address of the source by hand');
}

// A designer part's 'styles' build style_designer_<part>.min.css; a part
// without them adds no stylesheet.
function test_designer_part_styles_are_stylesheet_bundles()
{
	$css = pg_css_bundles();

	foreach (pg_designer_part_files() as $name => $part) {
		$bundle = 'assets/css/style_designer_' . $name . '.min.css';

		if ($part['styles']) {
			pg_assert_same($part['styles'], $css[$bundle], $name . '\'s stylesheet is built from its styles');
		} else {
			pg_assert_false(isset($css[$bundle]), $name . ' has no stylesheet');
		}
	}
}
