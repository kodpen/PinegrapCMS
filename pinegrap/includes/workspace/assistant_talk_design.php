<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a design an assistant draws in a person's talk with it, and
 * Download of what a talk made.
 *
 * - draw_canvas, read_canvas and edit_canvas (canvas_ai.php) are offered in
 *   a talk's request as in a channel: the canvas is a line of the talk
 *   under the request, its file in the talk's own folder. The line is left
 *   out of the talk's view (ws_talk_line_left_out()): its card stands under
 *   the answer instead. ws_talk_design_kept() names it in the request's
 *   work file as `designs` and leaves a picture the server could not draw
 *   to the person's open panel tab (assistant_talk_pieces.php).
 * - The card: the first scene's picture, the name, the board's size and
 *   the pages; "Open" (the Artifact Canvas), "Download" (a menu of what the
 *   canvas itself saves: ws_talk_design_rows()) and "Send to channel".
 *   A later edit is named in its own request's work file as `redrawn`: its
 *   answer brings the design's card as it is now, and the talk puts it on
 *   the line where the card stands (designsNow(), pg_assistant_talk.js).
 * - Action assistant_talk_download: a design's document for the person's
 *   tab to draw a file from, a presentation's slides written as a .pptx,
 *   a document of an answer written as a PDF with dompdf. Each reaches only
 *   a talk the person reads; nothing is written on the site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most designs one answer carries. */
if (!defined('WS_TALK_DESIGNS')) {
    define('WS_TALK_DESIGNS', 4);
}

/* ---------------------------------------------------------------------------
   Drawn in a talk
   ------------------------------------------------------------------------ */

/**
 * A canvas drawn by draw_canvas for a request of a talk: named in the
 * request's work file for the answer's card, and its picture left to the
 * person's open panel tab when the server did not draw it; on a task the
 * same, under the run. Nothing for a request of a channel.
 *
 * @param array $row     the request (ws_ai_requests)
 * @param array $message the canvas's message
 * @param int   $user_id the person who asked
 * @return void
 */
function ws_talk_design_kept($row, $message, $user_id)
{
    if ((int) ($row['task_id'] ?? 0) > 0) {
        ws_ai_cards_load();
        ws_ai_task_made_kept($row, $message, 'designs');
        ws_talk_design_pending($row, $message, $user_id);

        return;
    }

    $channel = ws_channel((int) $message['channel_id']);

    if (!ws_channel_is_assistant_talk($channel)) {
        return;
    }

    $design = array('file_id' => (int) $message['file_id'], 'message_id' => (int) $message['id']);

    ws_talk_work_file_change((int) $row['id'], function ($data) use ($design) {
        $designs = array_values(array_filter((array) ($data['designs'] ?? array()), function ($d) use ($design) {
            return (int) ($d['file_id'] ?? 0) !== $design['file_id'];
        }));
        $designs[] = $design;
        $data['designs'] = array_slice($designs, -WS_TALK_DESIGNS);

        return $data;
    });

    ws_talk_design_pending($row, $message, $user_id);
}

/**
 * A talk's canvas whose newest version still waits for its picture after
 * the server's try: left to the person's open panel tab, as a talk's
 * picture is (ws_talk_piece_picture()).
 *
 * @param array $row
 * @param array $message
 * @param int   $user_id
 * @return void
 */
function ws_talk_design_pending($row, $message, $user_id)
{
    if (((int) ($row['task_id'] ?? 0) <= 0) && !ws_channel_is_assistant_talk(ws_channel((int) $message['channel_id']))) {
        return;
    }

    pg_picture_load();

    $newest = pg_file_versions_newest((int) $message['file_id']);
    $doc = $newest ? json_decode((string) $newest['doc_json'], true) : null;

    if ($newest && function_exists('ws_canvas_doc_pending') && ws_canvas_doc_pending($doc, $newest['source'])) {
        ws_talk_piece_picture((int) $user_id, $row, (int) $message['file_id']);
    }
}

/**
 * Is a talk's payload a design's own line: an answer's canvas posted under
 * the request? Its card stands under the answer instead. Pure.
 *
 * @param array $payload ws_message_payloads() row
 * @return bool
 */
function ws_talk_design_line($payload)
{
    return empty($payload['mine']) && ((int) ($payload['parent_id'] ?? 0) > 0) && !empty($payload['file']['name'])
        && ((string) ($payload['sender_kind'] ?? '') === 'app');
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/**
 * Does a canvas document move: a layer's entrance, loop, exit or keys in
 * any scene, the loop of a 3D drawing, the board's own move, or two scenes
 * and their passing (Editor.animMoves()). Pure.
 *
 * @param array $doc decoded as arrays
 * @return bool
 */
function ws_talk_design_moves($doc)
{
    $scenes = (isset($doc['scenes']) && is_array($doc['scenes'])) ? $doc['scenes'] : array();

    if (count($scenes) > 1) {
        return true;
    }

    if ((string) ($doc['motion']['base'] ?? 'none') !== 'none') {
        return true;
    }

    $layers = (array) ($doc['layers'] ?? array());

    foreach ($scenes as $scene) {
        $layers = array_merge($layers, (array) ($scene['layers'] ?? array()));
    }

    foreach ($layers as $layer) {
        $anim = (array) ($layer['anim'] ?? array());

        foreach (array('in', 'loop', 'out') as $part) {
            if (!empty($anim[$part]['kind'])) {
                return true;
            }
        }

        if (!empty($layer['keys'])) {
            return true;
        }

        // The loop of a 3D drawing plays in the video.
        if (!empty($layer['loop3d']) && empty($layer['hidden'])) {
            return true;
        }
    }

    return false;
}

/**
 * The rows of a design's Download menu, as the canvas offers each: the
 * picture of the first scene, every scene as a PDF page, a presentation
 * with two scenes or more, a video while something moves. Pure but for
 * lang().
 *
 * @param int  $scenes how many scenes
 * @param bool $moves  ws_talk_design_moves()
 * @return array[] kind, label, hint
 */
function ws_talk_design_rows($scenes, $moves)
{
    $scenes = max(1, (int) $scenes);
    $rows = array(
        array('kind' => 'png', 'label' => lang('Picture (PNG)'), 'hint' => ($scenes > 1) ? lang('The first scene only.') : ''),
        array('kind' => 'pdf', 'label' => 'PDF', 'hint' => lang('Each page is a picture: its text cannot be selected.')),
    );

    if ($scenes > 1) {
        $rows[] = array('kind' => 'pptx', 'label' => lang('Presentation (.pptx)'), 'hint' => '');
    }

    if ($moves) {
        $rows[] = array('kind' => 'video', 'label' => lang('Video (MP4)'), 'hint' => '');
    }

    return $rows;
}

/**
 * A design's card under an answer. A file no longer there gives none.
 * Pure but for lang().
 *
 * @param array      $design  work file entry: file_id, message_id
 * @param string     $name    the file's stored name now, '' when it is gone
 * @param array|null $doc     its newest version's document, decoded as arrays
 * @param int        $version its newest version's number
 * @param string     $base    the panel's address, ending in /
 * @param string     $site    the site's path for files (PATH)
 * @return array|null
 */
function ws_talk_design_card($design, $name, $doc, $version, $base, $site)
{
    $file_id = (int) ($design['file_id'] ?? 0);

    if (($file_id <= 0) || ((string) $name === '') || !is_array($doc) || empty($doc['artboard'])) {
        return null;
    }

    $width = (int) ($doc['artboard']['width'] ?? 0);
    $height = (int) ($doc['artboard']['height'] ?? 0);
    $scenes = (isset($doc['scenes']) && is_array($doc['scenes'])) ? max(1, count($doc['scenes'])) : 1;
    $size = $width . ' × ' . $height;

    return array(
        'file_id' => $file_id,
        'name'    => pg_row_own_name((string) $name, $file_id),
        // The version in the address, and whether its picture is still to be
        // drawn: an edit, and the picture that comes in, are asked for anew.
        'url'     => ws_canvas_picture_url($site . (function_exists('encode_url_path') ? encode_url_path((string) $name) : rawurlencode((string) $name)), array(
            'version_no' => (int) $version,
            'pending'    => ((string) ($doc['picture'] ?? '') === 'pending'),
            'server'     => ((string) ($doc['picture'] ?? '') === 'server'),
        )),
        'size'    => ($scenes > 1) ? $size . ' · ' . lang(array('string' => '{var:1} pages', 'vars' => array($scenes))) : $size,
        'scenes'  => $scenes,
        'pending' => ((string) ($doc['picture'] ?? '') === 'pending'),
        'rows'    => ws_talk_design_rows($scenes, ws_talk_design_moves($doc)),
        'open'    => $base . 'view_folders.php?file=' . $file_id . '&canvas=1',
        'send'    => $base . 'view_folders.php?file=' . $file_id . '&send=1',
    );
}

/**
 * The designs a request's work file names, each file once: those it drew,
 * and those of earlier answers it changed (redrawn). Pure.
 *
 * @param array $file ws_talk_work_file()
 * @return array[] file_id, message_id, redrawn
 */
function ws_talk_designs_named($file)
{
    $named = array();

    foreach (array('designs', 'redrawn') as $list) {
        foreach ((array) ($file[$list] ?? array()) as $design) {
            $named += array((int) ($design['file_id'] ?? 0) => array('redrawn' => ($list === 'redrawn')) + (array) $design);
        }
    }

    return array_values($named);
}

/**
 * The design cards of the answers whose work files ws_talk_extras() has
 * read: one query for the files still there, one for their newest
 * versions.
 *
 * @param array $files answer id => ws_talk_work_file()
 * @return array answer id => card[]; redrawn: of an earlier answer's design
 */
function ws_talk_design_cards($files)
{
    $ids = array();

    foreach ((array) $files as $file) {
        foreach (ws_talk_designs_named($file) as $design) {
            $ids[] = (int) ($design['file_id'] ?? 0);
        }
    }

    $ids = array_values(array_filter(array_unique($ids)));

    if (!$ids) {
        return array();
    }

    $names = array();
    $docs = array();

    foreach ((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $names[(int) $row['id']] = (string) $row['name'];
    }

    pg_picture_load();

    foreach ($ids as $id) {
        $newest = isset($names[$id]) ? pg_file_versions_newest($id) : null;
        $docs[$id] = $newest ? array(json_decode((string) $newest['doc_json'], true), (int) $newest['version_no']) : array(null, 0);

        // A person's save carries an agent's mark along, its picture drawn.
        if (is_array($docs[$id][0])) {
            $docs[$id][0]['picture'] = ws_canvas_doc_mark($docs[$id][0], (string) $newest['source']);
        }
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $out = array();

    foreach ((array) $files as $answer_id => $file) {
        foreach (ws_talk_designs_named($file) as $design) {
            $id = (int) ($design['file_id'] ?? 0);
            $card = ws_talk_design_card((array) $design, $names[$id] ?? '', $docs[$id][0] ?? null, $docs[$id][1] ?? 0, $base, PATH);

            if ($card) {
                // What the assistant's own look left open.
                $card['left'] = '';
                $card['redrawn'] = $design['redrawn'];

                if (!empty($file['looks'])) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');
                    $card['left'] = ws_look_left($file['looks'], 'canvas:' . $id, $docs[$id][1]);
                }

                $out[(int) $answer_id][] = $card;
            }
        }
    }

    return $out;
}

/**
 * The live pages of the answers whose work files ws_talk_extras() has read,
 * each as the frame that runs it (live_page.php): only one the reader still
 * reads the message of.
 *
 * @param array $viewer ws_viewer()
 * @param array $files  answer id => ws_talk_work_file()
 * @return array answer id => card[]: file_id, name, frame, sandbox
 */
function ws_talk_page_cards($viewer, $files)
{
    $out = array();

    foreach ((array) $files as $answer_id => $file) {
        foreach ((array) ($file['pages'] ?? array()) as $page) {
            $message = ws_message((int) ($page['message_id'] ?? 0));
            $name = $message ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'") : '';

            if (($name === '') || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel((int) $message['channel_id']))) {
                continue;
            }

            $card = ws_page_card((int) $message['id'], (int) $message['file_id'], false);

            if ($card) {
                $out[(int) $answer_id][] = array('file_id' => (int) $message['file_id'], 'name' => pg_row_own_name($name, (int) $message['file_id']))
                    + array_intersect_key($card, array('frame' => 1, 'sandbox' => 1));
            }
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   Download
   ------------------------------------------------------------------------ */

/**
 * The canvas message of a talk or a channel the viewer reads, by its file:
 * the read gate asked again. Null for a file of another person's talk, of a
 * channel's earlier conversation, or deleted.
 *
 * @param array $viewer  ws_viewer()
 * @param int   $file_id
 * @return array|null array(message, channel)
 */
function ws_talk_design_reach($viewer, $file_id)
{
    $file_id = (int) $file_id;
    $message = ($file_id > 0) ? db_item("SELECT * FROM ws_messages WHERE file_id = '" . $file_id . "' AND deleted_at = 0 ORDER BY id LIMIT 1") : null;
    $channel = $message ? ws_channel((int) $message['channel_id']) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel) || ws_message_in_past($message)) {
        return null;
    }

    return array($message, $channel);
}

/**
 * The HTML a document's PDF is written from: its title and its text as a
 * note draws it, in DejaVu Sans, the charset first for dompdf's second
 * parse (`core/dompdf-embedding.md`). Pure.
 *
 * @param string $title
 * @param string $html the text's markup (ws_render_body() in note mode)
 * @return string
 */
function ws_talk_document_pdf_html($title, $html)
{
    // A document names no language of its own: its letters tell.
    $mirror = pg_pdf_rtl_written($title . ' ' . strip_tags((string) $html)) ? pg_pdf_rtl_mirror_attr('ar') : '';

    return '<meta charset="utf-8"><html' . $mirror . '><head><title>' . h($title) . '</title><style>'
        . 'body{font-family:"DejaVu Sans",sans-serif;font-size:11pt;line-height:1.5;color:#1d2433}'
        . 'h1{font-size:18pt;margin:0 0 12pt}h2{font-size:14pt}h3{font-size:12pt}'
        . 'table{border-collapse:collapse}td,th{border:1px solid #c9ced6;padding:3pt 6pt}'
        . '</style></head><body><h1>' . h($title) . '</h1>' . preg_replace('/<!--.*?-->/s', '', (string) $html) . '</body></html>';
}

/**
 * A document's PDF, written by dompdf from its text, so its words can be
 * selected. False where the library cannot be loaded.
 *
 * @param array $document ws_talk_document_clean(): title, text
 * @return string|false
 */
function ws_talk_document_pdf($document)
{
    $autoload = PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php';

    if (!is_file($autoload)) {
        return false;
    }

    // The vendored loader checks the API entry's gate.
    if (!defined('PG_API_ENTRY')) {
        define('PG_API_ENTRY', true);
    }

    require_once($autoload);

    if (!class_exists('\Dompdf\Dompdf')) {
        return false;
    }

    $text = (string) ($document['text'] ?? '');
    $html = function_exists('ws_render_body') ? ws_render_body($text, array(), null, false, null, null, true) : nl2br(h($text));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php');

    $dompdf = new \Dompdf\Dompdf(pg_pdf_options($html, $hold));
    pg_pdf_rtl_prepare($dompdf, ws_talk_document_pdf_html((string) ($document['title'] ?? ''), $html));
    $dompdf->loadHtml(pg_pdf_drawable_text(ws_talk_document_pdf_html((string) ($document['title'] ?? ''), $html)), 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    return $dompdf->output();
}

/**
 * A file name for a download: the title's words, the extension given.
 * Pure.
 *
 * @param string $title
 * @param string $extension
 * @return string
 */
function ws_talk_download_name($title, $extension)
{
    $stem = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', ' ', (string) $title));
    $stem = trim(preg_replace('/\s+/u', ' ', $stem), ' .');

    return mb_substr(($stem !== '') ? $stem : 'document', 0, 100) . '.' . $extension;
}

/**
 * Action assistant_talk_download.
 *
 *   { file_id, kind: open }          -> { doc, name, editor }
 *   { file_id, kind: pptx, slides }  -> { name, data } (base64)
 *   { message_id or request_id (a run on a task), index, kind: document } -> { name, data } (base64)
 *
 * @param array $viewer  ws_viewer()
 * @param array $request
 * @return array status, data or message
 */
function ws_talk_download($viewer, $request)
{
    $kind = (string) ($request['kind'] ?? '');
    $refused = array('status' => 'error', 'message' => lang('Invalid request.'));

    if ($kind === 'document') {
        $request_id = (int) ($request['request_id'] ?? 0);

        if ($request_id > 0) {
            // A run's document, for whoever may see the task.
            $task_id = (int) db_value("SELECT task_id FROM ws_ai_requests WHERE id = '" . $request_id . "'");

            if (($task_id <= 0) || !ws_can_see_task($viewer, ws_task($task_id))) {
                return $refused;
            }
        } else {
            $message = ws_message((int) ($request['message_id'] ?? 0));
            $channel = $message ? ws_channel((int) $message['channel_id']) : null;

            if (!$channel || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, $channel)) {
                return $refused;
            }

            $request_id = (int) db_value("SELECT id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message['id'] . "' LIMIT 1");
        }

        $documents = ($request_id > 0) ? array_values((array) (ws_talk_work_file($request_id)['documents'] ?? array())) : array();
        $document = $documents[(int) ($request['index'] ?? -1)] ?? null;
        $pdf = is_array($document) ? ws_talk_document_pdf($document) : false;

        if (!is_string($pdf) || ($pdf === '')) {
            return is_array($document) ? array('status' => 'error', 'message' => lang('The PDF could not be written.')) : $refused;
        }

        return array('status' => 'success', 'data' => array('name' => ws_talk_download_name((string) ($document['title'] ?? ''), 'pdf'), 'data' => base64_encode($pdf)));
    }

    $reach = ws_talk_design_reach($viewer, (int) ($request['file_id'] ?? 0));

    pg_picture_load();

    $newest = $reach ? pg_file_versions_newest((int) $reach[0]['file_id']) : null;
    $doc = $newest ? json_decode((string) $newest['doc_json']) : null;

    if (!is_object($doc) || empty($doc->artboard)) {
        return $refused;
    }

    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $reach[0]['file_id'] . "'");
    $stem = preg_replace('/\.[a-z0-9]+$/i', '', $name);

    if ($kind === 'open') {
        return array('status' => 'success', 'data' => array('doc' => $doc, 'name' => $stem, 'editor' => pg_image_editor_config()));
    }

    if ($kind !== 'pptx') {
        return $refused;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');

    $board = array('width' => (int) $doc->artboard->width, 'height' => (int) $doc->artboard->height);
    $temporary = PG_FUNCTIONS_DIR . '/data/temp/talk-slides-' . bin2hex(random_bytes(6));
    $slides = pg_image_editor_take_slides($request['slides'] ?? null, $board, $temporary);

    if ($slides === false) {
        return $refused;
    }

    $written = pg_pptx_write_slides($temporary . '.pptx', $board['width'], $board['height'], $slides, $stem);
    $bytes = $written ? (string) @file_get_contents($temporary . '.pptx') : '';

    pg_image_editor_drop_slides($slides);
    @unlink($temporary . '.pptx');

    if ($bytes === '') {
        return array('status' => 'error', 'message' => lang('The presentation could not be written.'));
    }

    return array('status' => 'success', 'data' => array('name' => $stem . '.pptx', 'data' => base64_encode($bytes)));
}
