<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a Workspace canvas's save into Files (ws_canvas_save_write()) in a
 * process of its own, with the database, the file writer and the version
 * store stood in for: argv[1] is the format. Prints as JSON what was
 * written, what was kept beside it and what the answer says of the layers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$format = isset($argv[1]) ? (string) $argv[1] : 'png';
$versions = array(5 => json_decode('{"v":1,"artboard":{"width":100,"height":50},"layers":[{"id":"t","type":"text","text":"Summer sale"}],"picture":"server","by":{"handle":"painter"}}'));
$kept = array();

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function db($sql) { return true; }
function ws_message($id) { return array('id' => $id, 'file_id' => 5, 'channel_id' => 2, 'file_name' => 'Canvas.png', 'deleted_at' => 0); }
function ws_channel($id) { return array('id' => $id); }
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['reads']); }
function ws_change_log($text) {}
function pg_picture_load() {}
function pg_file_local_copy($id) { return '/canvas.png'; }

function ws_canvas_open_doc($file_id)
{
	global $versions;

	return isset($versions[$file_id]) ? json_decode(json_encode($versions[$file_id])) : null;
}

function pg_image_editor_canvas_export($source, $name, $folder_id, $format, $user_id)
{
	return array('ok' => true, 'error' => '', 'id' => 9, 'name' => $name);
}

function pg_image_editor_canvas_keep($file_id, $doc, $user_id, $source = 'new', $words = false, $after = 0)
{
	global $kept, $versions;

	$kept[] = array('file' => $file_id, 'doc' => $doc, 'user' => $user_id, 'source' => $source, 'words' => $words);
	$versions[$file_id] = $doc;

	return true;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');

$values = array('canvas' => 3, 'folder_id' => 4, 'name' => 'Poster', 'format' => $format);
$refused = ws_canvas_save_write(array('id' => 7, 'role' => 3, 'reads' => false), $values);
$refused_kept = count($kept);
$saved = ws_canvas_save_write(array('id' => 7, 'role' => 3, 'reads' => true), $values);

echo json_encode(array(
	'refused'      => !$refused['ok'] && ($refused_kept === 0),
	'saved'        => $saved,
	'kept'         => $kept,
	'layers_kept'  => ws_canvas_save_layers_kept((int) $saved['id']),
	'canvas_marks' => isset($versions[5]->picture, $versions[5]->by),
));
