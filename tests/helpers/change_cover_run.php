<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs ws_change_covers_lay() in a process of its own, with the database,
 * the canvas and the file writer stood in for: message 12 carries a drawn
 * canvas, message 13 one whose picture nobody has drawn, message 14 one with
 * a text in its drawing. Files 71 and 73 are pictures drawn in a conversation
 * without a message, 73 not drawn yet; 75 is in a closed one, 76 a site's
 * file. Prints as JSON what was laid, saved and taken away, for tests/workspace_change_cover_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$cover_open = array(4, 7);
$cover_edits = array(4, 7);
$cover_drawn = 0;
$cover_saved = array();
$cover_forgotten = array();

function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function pg_folder_access_tree() { return array('rows' => array(), 'bin' => 0); }
function pg_folder_public_ids($rows, $bin) { return $GLOBALS['cover_open']; }
function pg_default_upload_folder($setting) { return 4; }
function pg_folder_binned($id) { return false; }
function pg_folder_edit_access($id, $user_id, $role) { return in_array($id, $GLOBALS['cover_edits'], true); }
function pg_picture_load() {}
function pg_image_editor_export_formats() { return array('jpeg', 'png'); }
function ws_cp_canvas($value) { $canvas = is_array($value) ? ($value['canvas'] ?? 0) : 0; return (strpos((string) $canvas, 'file:') === 0) ? $canvas : (int) $canvas; }
function ws_cp_file($id) { return array('id' => $id, 'name' => 'Drawn.png', 'folder' => 30, 'attachment' => 0); }
function ws_cp_thumb($name) { return ''; }
function ws_file_rows($ids) { return array(array('id' => $ids[0], 'name' => 'Drawn.png', 'folder' => ($ids[0] === 76) ? 4 : 30, 'attachment' => 0)); }
function ws_files_opened($viewer, $rows) { return ($rows[0]['id'] === 75) ? array() : array($rows[0]['id'] => true); }
function pg_files_places($rows) { return ($rows[0]['folder'] === 30) ? array($rows[0]['id'] => array('channel' => 2, 'note' => 0)) : array(); }
function ws_talk_picture_copied($file, $folder, $user) { $GLOBALS['cover_copied'][] = array($file['id'], $folder); return array('id' => 91, 'name' => 'Drawn-1.png'); }
function ws_message($id) { return array('id' => $id, 'file_id' => $id, 'channel_id' => 2, 'file_name' => 'Cover.png', 'deleted_at' => 0); }
function ws_channel($id) { return array('id' => $id); }
function ws_can_read_channel($viewer, $channel) { return true; }
function ws_canvas_open_doc($file_id)
{
	return (object) array('layers' => ($file_id === 14) ? array((object) array('type' => 'svg', 'markup' => '<g><text>Sale</text></g>')) : array());
}
function ws_canvas_message_state($file_id) { return array('pending' => ($file_id === 13) || ($file_id === 73)); }
function ws_canvas_draw_now($message) { $GLOBALS['cover_drawn']++; return false; }
function ws_change_log($text) {}
function pg_drawing_3d_wanted($doc) { return false; }
function pg_file_local_copy($id) { return '/canvas.png'; }
function pg_image_editor_canvas_keep() { return true; }
function pg_image_editor_canvas_export($source, $name, $folder, $format, $user_id)
{
	$GLOBALS['cover_saved'] = array('format' => $format, 'folder' => $folder);

	return array('ok' => true, 'error' => '', 'id' => 90, 'name' => $name);
}
function db_value($sql) { return (strpos($sql, 'SELECT name FROM files') === 0) ? 'Cover.png' : cover_db_folder($sql); }

// Forms 3 and 290 lie in folder 7; a page that is not there has no folder.
function cover_db_folder($sql)
{
	if (strpos($sql, 'page_folder') !== false) {
		return preg_match("/page_id = '(3|290)'/", $sql) ? 7 : null;
	}

	return preg_match("/folder_name FROM folder WHERE folder_id = '([0-9]+)'/", $sql, $at) ? array(4 => 'Uploads', 7 => 'Blog')[(int) $at[1]] ?? null : 4;
}
function ws_change_viewer_for_id($id) { return array('id' => $id, 'role' => 2); }

// Which form a change is about, as the card and the save read it.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
preg_match('/^function ws_cp_form_page\(.*?^}/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php'), $cover_form_page);
eval($cover_form_page[0]);

// The canvas's drawing and its board are not what is run here.
foreach (array('canvas_save', 'change_cover') as $cover_file) {
	$cover_source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $cover_file . '.php');
	$cover_source = preg_replace('/^\s*require_once\(.*\n/m', '', $cover_source);
	eval('?>' . str_replace('function ws_change_covers_forget(', 'function cover_forget_real(', $cover_source));
}

function ws_change_covers_forget($covers) { $GLOBALS['cover_forgotten'] = array_keys($covers); }

$cover_run = function ($files) {
	return ws_change_covers_lay(array('id' => 7, 'role' => 2), array(), array('record' => array('page_id' => 3),
		'fields' => array(array('name' => 'files', 'from' => array(), 'to' => $files)), 'values' => array('files' => $files)));
};
$cover_canvas = function ($id) {
	return array('id' => 0, 'name' => '', 'new' => 1, 'canvas' => $id);
};

$cover_laid = $cover_run(array('cover' => $cover_canvas(12), 'second' => $cover_canvas(12), 'pdf' => array('id' => 3, 'name' => 'a.pdf', 'new' => 1)));
$cover_out = array('laid' => $cover_laid, 'saved' => $cover_saved);
$cover_out['pending'] = $cover_run(array('cover' => $cover_canvas(12), 'second' => $cover_canvas(13)));
$cover_out['said'] = array(ws_change_cover_said($cover_canvas(12)), substr(ws_change_cover_said($cover_canvas(14)), 0, 16));

// Folder 4 is the applications', 7 the form's.
foreach (array(array(array(4, 7), array(4, 7)), array(array(7), array(4, 7)), array(array(4), array(7)), array(array(), array(4, 7))) as $cover_case) {
	list($cover_open, $cover_edits) = $cover_case;
	$cover_out['folders'][] = ws_change_cover_folder(array('id' => 7, 'role' => 3), 3);
}

$cover_open = $cover_edits = array(4, 7);
$cover_copied = array();
$cover_forgotten_first = $cover_forgotten;
$cover_drawn_first = $cover_drawn;
$cover_viewer = array('id' => 7, 'role' => 2);
$cover_out['drawn_file'] = array(
	'laid'    => $cover_run(array('cover' => $cover_canvas('file:71'))),
	'copied'  => $cover_copied,
	'pending' => $cover_run(array('cover' => $cover_canvas('file:73'))),
	'closed'  => $cover_run(array('cover' => $cover_canvas('file:75'))),
	'copies'  => count($cover_copied),
	'tried'   => $cover_drawn - $cover_drawn_first,
	'refused' => array_map(function ($id) use ($cover_viewer) { return ws_change_cover_refusal($cover_viewer, 'file:' . $id, 3); }, array(71, 75, 76)),
	'shown'   => array(ws_change_cover_shown('file:71', 2)['name'], ws_change_cover_shown('file:71', 9)['name']),
);
$cover_forgotten = $cover_forgotten_first;
$cover_drawn = $cover_drawn_first;

// A new record of form 290, by the kind that names it in form_id and by the
// one that names it in form: the check, the card's row and the save.
$cover_new = function ($name, $folders) use ($cover_canvas, $cover_viewer) {
	$GLOBALS['cover_open'] = $GLOBALS['cover_edits'] = $folders;
	$GLOBALS['cover_saved'] = array();
	$files = array('cover' => $cover_canvas(12));
	$fields = array(array('name' => $name, 'from' => null, 'to' => 290), array('name' => 'files', 'from' => null, 'to' => $files));
	$change = array('record_id' => 0, 'requested_by' => 7, 'fields' => json_encode($fields));
	$laid = ws_change_covers_lay($cover_viewer, $change, array('record' => null, 'fields' => $fields, 'values' => array($name => 290, 'files' => $files)));

	return array(
		'check' => ws_change_cover_refusal($cover_viewer, 12, 290),
		'card'  => array_column(ws_change_cover_notes($files['cover'], 7, ws_cp_form_page($change)), 'to', 'name')['canvas_saved'],
		'save'  => $laid['error'] ?? '',
		'saved' => $GLOBALS['cover_saved']['folder'] ?? 0,
	);
};

foreach (array('form_id', 'form') as $cover_name) {
	foreach (array('both' => array(4, 7), 'uploads' => array(4), 'own' => array(7), 'none' => array()) as $cover_key => $cover_folders) {
		$cover_out['new'][$cover_name][$cover_key] = $cover_new($cover_name, $cover_folders);
	}
}

$cover_forgotten = $cover_forgotten_first;

echo json_encode($cover_out + array('drawn' => $cover_drawn, 'forgotten' => $cover_forgotten));
