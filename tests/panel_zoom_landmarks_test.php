<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel shell for a person who zooms or reads by landmarks: the page may
 * be pinch zoomed, the surfaces with a two-finger gesture of their own keep it
 * by touch-action, and the navigation regions and the footer are named
 * landmarks (output_header(), output_footer()).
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

// The touch-action of the rule whose selector is exactly $selector, '' when
// the rule is not there or sets none.
function panel_zoom_touch_action($stylesheet, $selector)
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/' . $stylesheet);

	if (!preg_match_all('/^[ \t]*' . preg_quote($selector, '/') . '[ \t]*\{([^}]*)\}/m', $css, $rules)) {
		return '';
	}

	return preg_match('/(?<![\w-])touch-action:\s*([^;}]+)/', implode('', $rules[1]), $value) ? trim($value[1]) : '';
}

function test_panel_zoom_the_header_lets_the_page_be_zoomed()
{
	$header = pg_test_function_source('output_header');

	pg_assert_contains('<meta name="viewport" content="width=device-width,minimum-scale=1">', $header);
	pg_assert_same(0, preg_match('/user-scalable|maximum-scale/', $header), 'nothing in the header forbids zooming');
}

// A screen's script can write the tag again after the page has loaded. The
// Page Design Studio does, with a maximum-scale that also holds an iPhone back
// from zooming in on its 12px fields (initZoomBlock()); it is left out here.
function test_panel_zoom_no_other_panel_script_forbids_it_again()
{
	$scripts = glob(PG_FUNCTIONS_DIR . '/assets/js/*.js');
	$found = array();

	foreach ($scripts as $script) {
		if ((substr($script, -7) === '.min.js') || (basename($script) === 'style_designer.src.js')) {
			continue;
		}

		if (preg_match('/user-scalable|maximum-scale/', (string) file_get_contents($script))) {
			$found[] = basename($script);
		}
	}

	pg_assert_true(count($scripts) > 0, 'the scripts are found');
	pg_assert_same(array(), $found);
}

// The browser zooms the page with two fingers unless touch-action on the
// area under them leaves pinch-zoom out; the pointers then reach the script.
function test_panel_zoom_surfaces_with_their_own_two_fingers_keep_them()
{
	$surfaces = array(
		array('backend.src.css', '.pgc-viewport', 'none'),             // Flows canvas, Prototype view
		array('backend.src.css', '.ws-ctl-port', 'pan-y'),             // conversation timeline
		array('backend.src.css', '.ws-ctl-rail .ws-ctl-port', 'none'), // the same as a rail
		array('pg_image_editor.src.css', '.pgie-stage', 'none'),       // image editor
		array('pg_lightbox.css', '.pgl-overlay', 'none'),              // picture viewer
	);

	foreach ($surfaces as $surface) {
		pg_assert_same($surface[2], panel_zoom_touch_action($surface[0], $surface[1]), $surface[1]);
	}
}

function test_panel_zoom_the_two_navigation_regions_have_names()
{
	$header = pg_test_function_source('output_header');

	pg_assert_same(1, preg_match('/<nav id="menu"[^>]*? aria-label="\' \. h\(lang\(\'Main menu\'\)\) \. \'"/', $header), 'the main menu');
	pg_assert_same(1, preg_match('/<nav id="header"[^>]*? aria-label="\' \. h\(lang\(\'Top Bar\'\)\) \. \'"/', $header), 'the top bar');
}

// The foot's lines stand outside <main>. A screen without the guide's line
// prints none under a private label, and an empty landmark is not listed.
function test_panel_zoom_the_foot_is_a_landmark_when_it_says_something()
{
	$footer = pg_test_function_source('output_footer');

	pg_assert_contains("\$output_footer_role = ((\$output_agent_guide . \$output_software_labeling) !== '') ? ' role=\"contentinfo\"' : '';", $footer);
	pg_assert_contains("<div id=\"footer\"' . \$output_footer_role . ' class=\"footer ", $footer);
}
