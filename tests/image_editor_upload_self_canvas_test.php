<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a video or sound from this computer added to a video project
 * opened as its own canvas: the editor names the project's MP4 or WebM as
 * its file, which is no picture, so the upload takes that file's folder as
 * Save animation does, instead of refusing it as a file the Artifact
 * Canvas cannot open.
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

// Where an upload lands for a named file: the project's own row when it
// is an animation saved as its own canvas (ERP documents refused), the
// picture check otherwise; the folder's bin and edit right after both.
function test_image_editor_upload_self_canvas_folder()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
	$at = strpos($php, 'function pg_image_editor_upload_place(');
	$place = ($at === false) ? '' : substr($php, $at, strpos($php, "\n}\n", $at) - $at);
	$at = strpos($php, 'function pg_image_editor_upload_folder(');
	$folder = ($at === false) ? '' : substr($php, $at, strpos($php, "\n}\n", $at) - $at);

	pg_assert_true($folder !== '', 'the folder of a named file is read in one place');
	pg_assert_true(strpos($place, 'pg_image_editor_upload_folder($file_id, $user)') !== false, 'a video or sound upload asks it');
	pg_assert_false(strpos($place, 'pg_image_editor_file($file_id, $user)') !== false, 'and no longer the picture check alone');

	$self = strpos($folder, 'pg_image_editor_animation_file($file_id)');
	$canvas = strpos($folder, 'pg_image_editor_canvas_is_doc($self[\'doc\'])');
	$picture = strpos($folder, 'pg_image_editor_file($file_id, $user)');

	pg_assert_true(($self !== false) && ($canvas !== false) && ($picture !== false) && ($self < $picture), 'a project saved as its own canvas first, then a picture');
	pg_assert_true(strpos($folder, 'pg_files_include_erp_document(array($file_id))') !== false, 'an ERP document stays read-only');
	pg_assert_true(strpos($place, '!check_edit_access($folder) || pg_folder_binned($folder)') !== false, 'the folder\'s edit right and the bin still checked');
}
