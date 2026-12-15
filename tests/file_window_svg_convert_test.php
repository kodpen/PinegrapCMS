<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's file window doing what Edit File did alone:
 * "Convert this SVG to PNG, JPEG or WebP" (the picture the window draws and
 * sends with Save, read by pg_explorer_svg_raster_decode() and written by
 * pg_explorer_handle_file_save() as a copy or in place of the SVG), and
 * view_folders.php?file=N&window=1 opening the window on arrival.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function file_window_svg_convert_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

// A PNG, JPEG or WebP data URL is taken, a JPEG stored as .jpg; anything
// else is refused with the sentence Edit File gave.
function test_file_window_svg_raster_decode()
{
	pg_assert_true(function_exists('pg_explorer_svg_raster_decode'), 'the decoder is there');

	if (!function_exists('pg_explorer_svg_raster_decode')) {
		return;
	}

	$bytes = "\x89PNG\r\n\x1a\nrest-of-the-picture";

	$png = pg_explorer_svg_raster_decode('data:image/png;base64,' . base64_encode($bytes));
	pg_assert_same('png', $png['extension'] ?? null, 'png');
	pg_assert_same($bytes, $png['bytes'] ?? null, 'the bytes');

	$jpeg = pg_explorer_svg_raster_decode('data:image/jpeg;base64,' . base64_encode($bytes));
	pg_assert_same('jpg', $jpeg['extension'] ?? null, 'jpeg is stored as jpg');

	$webp = pg_explorer_svg_raster_decode('data:image/webp;base64,' . base64_encode($bytes));
	pg_assert_same('webp', $webp['extension'] ?? null, 'webp');

	$invalid = lang('Invalid image data. Please try again.');

	foreach (array(
		'data:image/gif;base64,' . base64_encode($bytes),
		'data:image/svg+xml;base64,' . base64_encode('<svg/>'),
		'data:image/png;base64,' . base64_encode($bytes) . "\n",
		'data:image/png;base64,ab cd',
		'',
		null,
		array('data:image/png;base64,' . base64_encode($bytes)),
	) as $refused) {
		pg_assert_same($invalid, pg_explorer_svg_raster_decode($refused)['error'] ?? null, 'refused: ' . var_export($refused, true));
	}

	pg_assert_same(lang('Failed to decode image data.'), pg_explorer_svg_raster_decode('data:image/png;base64,' . base64_encode('short'))['error'] ?? null, 'fewer than 8 bytes');
	pg_assert_same(lang('Failed to decode image data.'), pg_explorer_svg_raster_decode('data:image/png;base64,=abc')['error'] ?? null, 'not base64');
}

// The picture takes the name the window saves, with its own extension.
function test_file_window_svg_raster_name()
{
	pg_assert_true(function_exists('pg_explorer_svg_raster_name'), 'the name helper is there');

	if (!function_exists('pg_explorer_svg_raster_name')) {
		return;
	}

	pg_assert_same('logo.png', pg_explorer_svg_raster_name('logo.svg', 'png'), 'extension swapped');
	pg_assert_same('site.logo.jpg', pg_explorer_svg_raster_name('site.logo.svg', 'jpg'), 'only the last extension');
	pg_assert_same('my_logo.webp', pg_explorer_svg_raster_name('my logo.svg', 'webp'), 'prepared as any stored name');
}

// The save checks the picture before it writes anything, writes the copy
// whole before its row, and removes the SVG only after the picture is whole.
function test_file_window_svg_convert_save_order()
{
	$source = file_window_svg_convert_test_source('includes/explorer/handle_file_window.php');

	$start = strpos($source, 'function pg_explorer_handle_file_save(');
	pg_assert_true($start !== false, 'the save handler');
	$save = (string) substr($source, (int) $start);

	$decode = strpos($save, '$svg_raster = pg_explorer_svg_raster_decode($request[\'svg_convert_data\']);');
	$first_write = strpos($save, 'pg_file_write_whole(');
	pg_assert_true(($decode !== false) && ($first_write !== false) && ($decode < $first_write), 'the picture is checked before any write');
	pg_assert_contains("if ((pg_explorer_file_type(\$file) !== 'svg') || pg_file_withheld(\$file['name'])) {", $save, 'only an SVG converts');
	pg_assert_contains("'{var:1} already exists. Please choose a different file name.'", $save, 'a replace refuses a name in use');

	$copy_write = strpos($save, 'if (!pg_file_write_whole($copy_path, $svg_raster[\'bytes\'])) {');
	$copy_insert = strpos($save, 'INSERT INTO files (name, folder, description, type, size, design, user, timestamp)');
	pg_assert_true(($copy_write !== false) && ($copy_insert !== false) && ($copy_write < $copy_insert), 'the copy row only after a whole write');

	$replace_write = strpos($save, 'if (!pg_file_write_whole($raster_path, $svg_raster[\'bytes\'])) {');
	$unlink = strpos($save, '@unlink($old_path);');
	$update = strpos($save, 'UPDATE files SET');
	pg_assert_true(($replace_write !== false) && ($unlink !== false) && ($replace_write < $unlink), 'the SVG goes only after the picture is whole');
	pg_assert_true(($unlink !== false) && ($update !== false) && ($unlink < $update), 'the row takes the picture\'s name after');

	pg_assert_contains("lang('SVG was converted and saved as a new file.')", $save, 'the copy\'s sentence');
	pg_assert_contains("lang('SVG was converted successfully.')", $save, 'the replace\'s sentence');
	pg_assert_contains("'created' => \$created,", $save, 'the copy is answered for the window to open');
}

// The window draws the switch under the Design File switch with Edit File's
// labels, and Save sends the drawn picture with the copy choice.
function test_file_window_svg_convert_window()
{
	$source = file_window_svg_convert_test_source('view_folders.php');

	$design = strpos($source, 'id="file_edit_design_wrap"');
	$switch = strpos($source, 'id="file_edit_svg_convert_wrap"');
	pg_assert_true(($design !== false) && ($switch !== false) && ($design < $switch), 'under the Design File switch');

	pg_assert_contains("<?php echo lang('Convert this SVG to PNG, JPEG or WebP'); ?>", $source, 'the switch\'s label');
	pg_assert_contains("<?php echo lang('Create a copy instead of replacing the original'); ?>", $source, 'the copy switch\'s label');
	pg_assert_contains('<option value="jpeg">JPEG</option>', $source, 'the formats');
	pg_assert_contains("document.getElementById('file_edit_svg_convert_wrap').classList.toggle('d-none', !((file.type === 'svg') && file.on_disk));", $source, 'an SVG on the disk only');

	pg_assert_contains('payload.svg_convert_data = data;', $source, 'Save sends the picture');
	pg_assert_contains("payload.svg_convert_create_copy = convert.copy ? '1' : '';", $source, 'and the copy choice');
	pg_assert_contains('failed(L.svg_convert_failed);', $source, 'a drawing that does not render is said in the window');
	pg_assert_contains('svg_convert: svgConvertChoice(fileEdit.file)', $source, 'the switch makes the window unsaved');
}

// ?file=N&window=1 opens the window once the listing is in; without a
// folder the listing opens on the file's own, where the person may edit.
function test_file_window_opens_on_arrival()
{
	$source = file_window_svg_convert_test_source('view_folders.php');

	pg_assert_contains("} elseif ((\$initial_file_id > 0) && isset(\$_GET['window']) && (\$_GET['window'] == '1')) {", $source, 'window=1 is read');
	pg_assert_contains("\$initial_action = 'file_window';", $source, 'as an arrival action');
	pg_assert_contains("if ((\$initial_file_folder > 0) && check_edit_access(\$initial_file_folder)) {", $source, 'the file\'s folder, where the person may edit');

	$boot = strpos($source, "if ((initialAction === 'file_window') && (initialFileId > 0)) {");
	pg_assert_true($boot !== false, 'the boot opens it');
	pg_assert_contains("fetchFileEditor(initialFileId, findItem('file', initialFileId));", $source, 'through the server\'s read, which refuses');

	$fetch = strpos($source, '    function fetchFileEditor(id, item) {');
	pg_assert_true($fetch !== false, 'one read for a click and an arrival');
	pg_assert_contains('fetchFileEditor(item.id, item);', $source, 'a click reads through it');
	pg_assert_contains("if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }", (string) substr($source, (int) $fetch, 600), 'a refusal is the toast');
}

// An SVG opens as a picture with no text box: Save sends no text for it,
// which would write the empty box over the drawing.
function test_file_window_picture_sends_no_text()
{
	$source = file_window_svg_convert_test_source('view_folders.php');

	pg_assert_contains("if ((fileEdit.kind === 'text') && file.editable && file.on_disk && !file.content_too_large && !file.content_not_utf8) {", $source, 'text only from a text window');
}
