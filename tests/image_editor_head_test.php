<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Artifact Canvas's top bar drawn by the document head
 * (pgDocHead.build() in assets/js/pg_doc_head.js): the head rides in the
 * canvas's bundle with its words in the canvas's config, every icon the
 * canvas's head asks for has the canvas's own drawing, and the head's look
 * is in the canvas's stylesheet for pages without the panel's.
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

// The head's script runs before the modal, and its words come with the
// canvas's config, so a site page needs neither the panel nor
// pg_doc_head_includes().
function test_image_editor_head_bundle_and_words()
{
	$editor = pg_js_bundles()['assets/js/pg_image_editor.min.js'];
	$head = array_search('assets/js/pg_doc_head.js', $editor, true);
	$modal = array_search('assets/js/pg_image_editor.js', $editor, true);

	pg_assert_true($head !== false && $modal !== false && $head < $modal, 'the head before the modal');

	$config = pg_image_editor_config();

	pg_assert_same(pg_doc_head_words(), $config['docHead'] ?? null, 'the head\'s words in the config');
}

// Each Bootstrap Icons name the head draws for the canvas's options maps to
// a drawing of the canvas: a site page may have no icon font.
function test_image_editor_head_icons_are_the_canvas_own()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	$head = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_true(preg_match('/var HEAD_ICONS = \{(.*?)\};/s', $core, $m) === 1, 'the map');
	preg_match_all("/'(bi-[a-z0-9-]+)': '([a-z]+)'/", $m[1], $pairs, PREG_SET_ORDER);

	$map = array();

	foreach ($pairs as $pair) {
		$map[$pair[1]] = $pair[2];
		pg_assert_true(preg_match('/^\s+' . $pair[2] . ": '/m", $core) === 1, $pair[2] . ' is drawn');
	}

	// Back (the phone's Close), Undo, Redo, the menu, grow, Close, Help.
	foreach (array('bi-arrow-left', 'bi-arrow-counterclockwise', 'bi-arrow-clockwise', 'bi-three-dots', 'bi-x-lg', 'bi-question-circle') as $name) {
		pg_assert_true(strpos($head, "'" . $name . "'") !== false, $name . ' is the head\'s');
		pg_assert_true(isset($map[$name]), $name . ' has the canvas\'s drawing');
	}

	pg_assert_true(strpos($head, 'function icon(name, own)') !== false, 'the head takes an icon hook');
	pg_assert_true(strpos($core, 'icon: headIcon,') !== false, 'the canvas gives it');
}

// The canvas's head: the split button as the main node, the parts' top
// items in the slot, Help as the one menu row.
function test_image_editor_head_options()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	$at = strpos($core, 'Editor.prototype.buildHead = function');

	pg_assert_true($at !== false, 'buildHead()');

	$build = substr($core, (int) $at, 2400);

	pg_assert_true(strpos($build, 'main: { node: this.saveBox }') !== false, 'Save split button as it is');
	pg_assert_true(strpos($build, 'Editor.topItems.map(') !== false, 'the top items in the slot');
	pg_assert_true(strpos($build, "help: { label: t('help')") !== false, 'Help');
	pg_assert_true(strpos($build, "kind: { icon: 'canvas', tone: 'rose'") !== false, 'the rose tile');
	pg_assert_true(strpos($core, "this.head.setState(this.saving ? 'saving' : (this.dirty ? 'unsaved' : null));") !== false, 'the state');
}

// The head's look without the panel's stylesheet.
function test_image_editor_head_styles()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');

	foreach (array('.pgie .pg-doc-head-tile {', '.pgie .pg-doc-head .pg-icon-button {', '.pgie .pg-doc-head-menu {', '.pgie .pg-doc-head-state.is-unsaved .pg-doc-head-dot {') as $rule) {
		pg_assert_true(strpos($css, $rule) !== false, $rule);
	}

	pg_assert_true(strpos($css, "@media (max-width: 639.98px) {\n  .pgie .pg-doc-head .pg-doc-head-phone-only {") !== false, 'the phone\'s shape at the head\'s width');
}
