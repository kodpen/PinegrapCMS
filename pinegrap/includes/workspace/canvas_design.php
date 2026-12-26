<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a design file (.pptx made in Canva or PowerPoint) opened as an
 * agent's canvas: a .pptx a message of the channel carries is read into
 * pages by the Artifact Canvas's own reader (pg_image_editor_design_read(),
 * image_editor_design.php), the pages asked for become the scenes of one
 * canvas as the New image dialog's "Open a design file" makes them
 * (designScenes(), pg_image_editor_design.js), and their pictures are kept
 * as files beside the canvas's file (pg_image_editor_design_keep_pages()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');

/**
 * The pages a canvas is made from: those asked for, sorted, once each
 * (pg_image_editor_design_pages()), or every page when none are named;
 * false for a list that is not one of the file's pages. Pure.
 *
 * @param mixed $asked
 * @param int   $count the file's pages
 * @return int[]|false
 */
function ws_canvas_design_pages($asked, $count)
{
    pg_picture_load();

    $pages = pg_image_editor_design_pages($asked, $count);

    if ($pages === null) {
        return ((int) $count > 0) ? range(1, (int) $count) : false;
    }

    return $pages;
}

/**
 * Why the pages cannot be one canvas: 'scenes' when there are more than a
 * canvas holds scenes, else ''. Pure.
 *
 * @param int[] $pages
 * @return string
 */
function ws_canvas_design_pages_refusal($pages)
{
    return (count($pages) > ws_canvas_board_scene_max()) ? 'scenes' : '';
}

/**
 * Pages ([{n, doc}], the reader's documents as arrays) as one canvas with
 * a scene a page, the first one open; one page is a canvas without scenes
 * (designScenes()). Pure.
 *
 * @param array[] $pages
 * @return array
 */
function ws_canvas_design_doc($pages)
{
    $pages = array_values($pages);
    $doc = $pages[0]['doc'];

    foreach (array_slice($pages, 1) as $page) {
        $doc = ws_canvas_board_scene_add($doc, false);
        $doc['layers'] = (array) ($page['doc']['layers'] ?? array());
        $background = $page['doc']['artboard']['background'] ?? null;
        $doc['artboard']['background'] = (is_string($background) && ($background !== '')) ? $background : '#ffffff';
    }

    if (ws_canvas_board_scene_count($doc) > 1) {
        $doc = ws_canvas_board_scene_open($doc, $doc['scenes'][0]['id']);
    }

    return $doc;
}

/**
 * The design file a message of the channel carries: its name and the path
 * the reader opens (a local copy when the file is in the object store);
 * null for a message of another channel, deleted, or whose file is no
 * .pptx.
 *
 * @param array $channel
 * @param int   $message_id
 * @return array|null name, path
 */
function ws_canvas_design_source($channel, $message_id)
{
    $message = ((int) $message_id > 0) ? ws_message((int) $message_id) : null;

    pg_picture_load();

    if (!$message || ((int) $message['channel_id'] !== (int) $channel['id']) || ((int) $message['deleted_at'] > 0) || ((int) $message['file_id'] <= 0)
        || (pg_image_editor_canvas_kind_of((string) $message['file_name']) !== 'pptx')) {
        return null;
    }

    $path = pg_file_reader_path((string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'"));

    return ($path !== '') ? array('name' => (string) $message['file_name'], 'path' => $path) : null;
}

/**
 * A design file read for a canvas: its pages checked and read, their
 * pictures still parts of the package. Writes nothing.
 *
 * @param string $path
 * @param mixed  $asked the pages asked for
 * @return array error ('' read; 'pages' or 'scenes' for the pages, else the
 *               reader's sentence), read (pg_image_editor_design_read())
 */
function ws_canvas_design_read($path, $asked)
{
    pg_picture_load();

    $count = pg_image_editor_design_read_count($path);
    $pages = ($count > 0) ? ws_canvas_design_pages($asked, $count) : null;

    if ($pages === false) {
        return array('error' => 'pages', 'read' => null);
    }

    if (($pages !== null) && (ws_canvas_design_pages_refusal($pages) !== '')) {
        return array('error' => 'scenes', 'read' => null);
    }

    pg_time_limit(300);
    $read = pg_image_editor_design_read($path, $pages);

    if (($read['error'] === '') && !$read['pages']) {
        $read['error'] = lang('The file could not be read.');
    }

    return array('error' => $read['error'], 'read' => $read);
}

/**
 * A read's pages as one canvas document (decoded as objects, pending for a
 * browser to draw), after their pictures are kept beside the canvas's file
 * when $file_id is given; without it (a dry run) the pictures are still
 * parts of the package.
 *
 * @param array  $read    ws_canvas_design_read()'s read; its report changed
 * @param string $path
 * @param string $name    the design file's name
 * @param int    $file_id the canvas's file, 0 before it is posted
 * @param array  $user    the person the pictures are kept for
 * @return object
 */
function ws_canvas_design_canvas(&$read, $path, $name, $file_id, $user)
{
    $folder = ((int) $file_id > 0) ? (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $file_id . "'") : 0;

    pg_picture_load();

    if ($folder > 0) {
        pg_office_load();
        $zip = pg_office_open($path, $error);

        if ($zip !== null) {
            pg_image_editor_design_keep_pages($zip, $read, $folder, $user, $name);
            $zip->close();
        }
    }

    $doc = json_decode(json_encode(ws_canvas_design_doc($read['pages'])));
    $doc->picture = 'pending';

    return $doc;
}

/**
 * The report of a design file opened as a canvas, as the route answers
 * it: the pages, what came in and what was left out. Pure.
 *
 * @param array $read
 * @return array
 */
function ws_canvas_design_report($read)
{
    $report = (array) ($read['report'] ?? array());
    $fonts = array();

    foreach ((array) ($report['fonts'] ?? array()) as $family => $stand_in) {
        $fonts[] = array('family' => (string) $family, 'stand_in' => (string) $stand_in);
    }

    return array(
        'pages'      => array_map('intval', array_column((array) ($read['pages'] ?? array()), 'n')),
        'count'      => (int) ($read['count'] ?? 0),
        'truncated'  => !empty($read['truncated']),
        'texts'      => (int) ($report['texts'] ?? 0),
        'pictures'   => (int) ($report['pictures'] ?? 0),
        'shapes'     => (int) ($report['shapes'] ?? 0),
        'fonts'      => $fonts,
        'left'       => (object) ($report['left'] ?? array()),
    );
}
