<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Design Canvas's own icon: its drawing in pg_menu_icon()
 * (includes/fn/output.php), pg_design_canvas_icon() (includes/fn/
 * image_editor.php), its one-colour form and the places that show each: the
 * editor's top bar in two colours, the File Manager and Workspace's New
 * canvas in one.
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

function test_design_canvas_icon_is_two_sheets_and_a_wave()
{
	$svg = pg_design_canvas_icon();

	pg_assert_contains('class="pg-mi pg-mi-design_canvas design-color pg-dc-icon"', $svg, 'no margin class, the design colour and the outside-menu class');
	pg_assert_contains('<path d="M17 7V6.1A3.6 3.6 0 0 0 13.4 2.5H6.1A3.6 3.6 0 0 0 2.5 6.1v7.3A3.6 3.6 0 0 0 6.1 17H7"/>', $svg, 'the back sheet\'s outline stops at the front sheet');
	pg_assert_contains('<path class="pg-mi-2" fill="currentColor" fill-opacity=".3" stroke="none" d="M17 7V6.1A3.6 3.6 0 0 0 13.4 2.5H6.1A3.6 3.6 0 0 0 2.5 6.1v7.3A3.6 3.6 0 0 0 6.1 17H7v-6.4A3.6 3.6 0 0 1 10.6 7z"/>', $svg, 'the back sheet carries the module tint');
	pg_assert_contains('<rect x="7" y="7" width="14.5" height="14.5" rx="3.6"/>', $svg, 'the front sheet, outline only');
	pg_assert_same(1, substr_count($svg, '<rect'), 'one rect: the front sheet has no tint');
	pg_assert_contains('<g class="pg-mi-a pg-mi-wave"><path d="M9.9 18.7C10.8 15.2 11.8 13 13.2 13C14.6 13 14.4 14.9 15.8 14.9C17.3 14.9 18 12.4 18.7 9.8"/></g>', $svg, 'the wave in the accent hue');
	pg_assert_false(strpos($svg, 'pg-mi-pen') !== false, 'no pen curve');
	pg_assert_false(strpos($svg, 'pg-mi-at') !== false, 'no anchors');
	pg_assert_false(strpos($svg, 'M2.5 5H3.6') !== false, 'no crop marks');
	pg_assert_contains('aria-hidden="true"', $svg, 'decoration beside its name');
}

function test_design_canvas_icon_takes_a_margin_class()
{
	pg_assert_contains('class="pg-mi pg-mi-design_canvas me-1 design-color', pg_design_canvas_icon('me-1'), 'the margin given');
}

function test_menu_icons_keep_their_menu_margin()
{
	pg_assert_contains('class="pg-mi pg-mi-notes me-3 notes-color"', pg_menu_icon('notes', 'notes-color'), 'the menu rows keep me-3');
}

function test_design_canvas_icon_reaches_its_places()
{
	$config = pg_image_editor_config();

	pg_assert_same(pg_design_canvas_icon(), $config['brandIcon'], 'the editor config carries it');

	$editor = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	pg_assert_contains("brand.innerHTML = config().brandIcon;", $editor, 'the top bar shows it');

	$folders = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("'image_editor_icon' => pg_design_canvas_icon_one_colour(),", $folders, 'the File Manager gets the one-colour form');
	pg_assert_contains("menuItem(L.image_editor_icon, L.image_editor, 'image_editor', multi)", $folders, 'in the context menu');
	pg_assert_contains("data-file-tool=\"image_editor\">' +\n                menuIcon(L.image_editor_icon, '')", $folders, 'and in the file window head\'s slot');

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');
	pg_assert_contains("'canvas_icon'  => pg_design_canvas_icon_one_colour(),", $screen, 'Workspace gets the one-colour form');

	$workspace = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_same(3, preg_match_all("/'pg-design-canvas', (label: )?t\\('canvas_new'\\)/", $workspace), 'every New canvas entry uses it: Insert, the phone\'s tools sheet, a note\'s files row');
	pg_assert_false(strpos($workspace, "'bi-easel', t('canvas_new')") !== false, 'no easel glyph left on New canvas');
}

function test_design_canvas_icon_one_colour_is_the_same_drawing()
{
	$svg = pg_design_canvas_icon_one_colour();

	pg_assert_contains('class="pg-mi pg-mi-design_canvas pg-dc-icon pg-dc-mono"', $svg, 'the outside-menu size and the one-colour class');
	pg_assert_false(strpos($svg, 'design-color') !== false, 'no design colour');
	pg_assert_same(
		preg_replace('/\\sclass="[^"]*pg-mi-design_canvas[^"]*"/', '', pg_design_canvas_icon()),
		preg_replace('/\\sclass="[^"]*pg-mi-design_canvas[^"]*"/', '', $svg),
		'the same lines as the two-colour form'
	);
	pg_assert_contains('class="pg-mi pg-mi-design_canvas me-1 pg-dc-icon pg-dc-mono"', pg_design_canvas_icon_one_colour('me-1'), 'the margin given');
}

function test_design_canvas_icon_one_colour_takes_its_neighbours_colour()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains(".pg-mi.pg-dc-icon.pg-dc-mono,\n.pg-mi.pg-dc-icon.pg-dc-mono .pg-mi-a {\n  color: inherit;", $css, 'outline and wave take the text colour around it');
	pg_assert_contains(".pg-mi.pg-dc-icon.pg-dc-mono .pg-mi-2,\n.pg-mi.pg-dc-icon.pg-dc-mono .pg-mi-at {\n  fill: none;", $css, 'no tint');
	pg_assert_contains('.pg-dc-mono', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.min.css'), 'the served stylesheet has it');
	pg_assert_contains(".ws-ctx .ws-ctx-item .bi,\n.ws-ctx .ws-ctx-item .pg-dc-mono {", $css, 'the Workspace menu gives it its icons\' box');

	$folders = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains('#explorer_menu .menu-item .bi, #explorer_menu .menu-item .pg-dc-mono {', $folders, 'the File Manager menu gives it its icons\' box');
}

function test_design_canvas_icon_on_the_buttons_that_open_the_canvas()
{
	$mono = 'pg_design_canvas_icon_one_colour(';

	// The panel's "Edit in Artifact Canvas" buttons.
	foreach (array('includes/fn/design_file_list_edit.php', 'includes/dashboard/widgets/widget_18.php') as $file) {
		$code = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strpos($code, 'data-pg-image-edit=');

		pg_assert_true($at !== false, $file . ' has its edit button');
		pg_assert_contains($mono, substr($code, $at, 300), $file . ' draws the canvas icon on it');
		pg_assert_false(strpos($code, 'bi-flower2') !== false, $file . ' has no flower glyph left');
		pg_assert_false(strpos($code, 'bi-brush') !== false, $file . ' has no brush glyph left');
	}

	// Workspace: the joined canvas card's head.
	$card = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');
	pg_assert_contains("head.appendChild(h.icon('pg-design-canvas'));", $card, 'the canvas card head uses it');
	pg_assert_false(strpos($card, 'bi-easel2') !== false, 'no easel glyph left on the canvas card');

	// A guest's waiting canvas, from the guest page's own config.
	$guest_page = pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_guest.php');
	pg_assert_contains("'canvas_icon' => pg_design_canvas_icon_one_colour(),", $guest_page, 'the guest config carries the one-colour form');

	$guest = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	pg_assert_contains("waiting.appendChild(icon('pg-design-canvas'));", $guest, 'the waiting canvas uses it');
	pg_assert_contains('holder.innerHTML = CONF.canvas_icon;', $guest, 'drawn from the config');
	pg_assert_false(strpos($guest, "icon('bi-easel')") !== false, 'no easel glyph left on the waiting canvas');

	$guest_css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/workspace_guest.css');
	pg_assert_contains(".pg-guest-canvas-wait .pg-dc-mono .pg-mi-2,\n.pg-guest-canvas-wait .pg-dc-mono .pg-mi-at {\n  fill: none;", $guest_css, 'the guest page drops the tint itself');
}

function test_design_canvas_icon_on_the_remaining_buttons()
{
	$config = pg_image_editor_config();
	pg_assert_same(pg_design_canvas_icon_one_colour(''), $config['canvasIcon'], 'the canvas config carries the one-colour form beside brandIcon');

	// File Manager: New image in the New menu and the context menu.
	$folders = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("id=\"new_image_button\"><?php echo pg_design_canvas_icon_one_colour('me-3') . lang('New Image'); ?>", $folders, 'the New menu draws it on New Image');
	pg_assert_contains("menuItem(L.image_editor_icon, L.new_image, 'new_image_link', !actions.image)", $folders, 'the context menu draws it on New image');
	pg_assert_false(strpos($folders, 'bi-easel') !== false, 'no easel glyph left in the File Manager');

	// Translations: the queue row's Edit in Artifact Canvas; the picture chip keeps bi-image.
	$translations = pg_test_read_source(PG_FUNCTIONS_DIR . '/translations.php');
	pg_assert_contains("'\">' . pg_design_canvas_icon_one_colour('') . lang('Edit in Artifact Canvas')", $translations, 'the queue row draws it');
	pg_assert_contains('<i class="bi bi-image me-1" aria-hidden="true"></i>', $translations, 'the picture chip keeps its picture glyph');

	// Channels: Edit in Artifact Canvas on a message's picture (channel and thread menus) and on a note's canvas.
	$workspace = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_same(3, substr_count($workspace, "items.push({ icon: 'pg-design-canvas', label: t('file_edit_image')"), 'both message menus and a grouped file\'s menu use it');
	pg_assert_contains("return doc ? { icon: icon('pg-design-canvas'), label: t('file_edit_image'), run: function () { editNoteCanvas(media); } } : null;", $workspace, 'a note\'s canvas picture uses it');
	pg_assert_contains('go.appendChild(offered.icon);', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_editor.js'), 'the note\'s media action takes a drawn icon');

	// Page Design Studio: two buttons and two menu entries, from the canvas's config
	// (a background picture is a layer of the background list, with the file picker only).
	$designer = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("return (cfg && cfg.canvasIcon) || '<i class=\"bi bi-brush\" aria-hidden=\"true\"></i>';", $designer, 'the designer reads it from the canvas config');
	pg_assert_same(2, substr_count($designer, "title=\"' + esc(_sdT('Edit in Artifact Canvas')) + '\" aria-label=\"' + esc(_sdT('Edit in Artifact Canvas')) + '\"") , 'two buttons say where they open');
	pg_assert_same(2, substr_count($designer, "\">' + _sdCanvasIcon() + '</button>'"), 'the two buttons draw it');
	pg_assert_same(2, substr_count($designer, "iconHtml: _sdCanvasIcon(), label: _sdT('Edit in Artifact Canvas')"), 'both edit entries');
	pg_assert_false(strpos($designer, "icon: 'bi-brush', label: _sdT('Edit") !== false, 'no brush glyph left on an edit entry');
	pg_assert_contains('.pg-mi.pg-dc-mono .pg-mi-at { fill: none; }', pg_test_css_bundle_text('assets/css/style_designer.min.css'), 'the designer sizes it and drops the tint itself');
}
