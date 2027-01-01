<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - canvases drawn, read and edited by the built-in assistant and
 * the model assistants, as tools of ws_ai_step() (ai.php). The same
 * document, version and picture rules as the API routes of api_canvas.php:
 * the SVG is built into the image editor's document (canvas_svg.php), the
 * server draws its picture at once where it can (canvas_draw.php) and a
 * member's browser draws it otherwise, and an edit is a new version made by
 * the assistant (canvas_edit.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

/**
 * The names of the canvas tools.
 *
 * @return string[]
 */
function ws_canvas_ai_tool_names()
{
    return array('draw_canvas', 'read_canvas', 'edit_canvas');
}

/**
 * The longest svg layer markup a read gives the model: the tool answer is
 * held to 12,000 characters as a whole (ai_answer_shapes.php).
 *
 * @return int
 */
function ws_canvas_ai_markup_max()
{
    return 3000;
}

/**
 * Who an assistant's canvas version names as its maker (the document's by):
 * the maker the caller names (Claude's routes), else the model assistant
 * running the request, else Pinegrap AI. Pure.
 *
 * @param array|null $model ws_model_running()
 * @param array|null $given id, kind, handle, as the caller names it
 * @return array id, kind, handle
 */
function ws_canvas_ai_by($model, $given = null)
{
    if (is_array($given) && isset($given['kind'], $given['handle'])) {
        return array('id' => (int) ($given['id'] ?? 0), 'kind' => (string) $given['kind'], 'handle' => (string) $given['handle'])
            + (((string) ($given['flow'] ?? '') !== '') ? array('flow' => (string) $given['flow']) : array());
    }

    // An outside assistant in its job (assist_tools_api.php).
    if (function_exists('ws_ai_tool_caller') && isset(ws_ai_tool_caller()['by'])) {
        return ws_ai_tool_caller()['by'];
    }

    if (is_array($model) && ((int) ($model['id'] ?? 0) > 0)) {
        return array('id' => (int) $model['id'], 'kind' => 'model', 'handle' => (string) ($model['handle'] ?? ''));
    }

    return array('id' => 0, 'kind' => 'ai', 'handle' => 'ai');
}

/**
 * The operations of edit_canvas, written by the model as a JSON list (its
 * arguments are flat); one object alone is taken as a list of one. Pure.
 *
 * @param mixed $value
 * @return array|null null when it is no list of objects
 */
function ws_canvas_ai_operations($value)
{
    if (is_string($value)) {
        $value = json_decode(trim($value), true);
    }

    if (is_array($value) && isset($value['op'])) {
        $value = array($value);
    }

    if (!is_array($value) || ($value === array()) || (array_values($value) !== $value)) {
        return null;
    }

    foreach ($value as $operation) {
        if (!is_array($operation)) {
            return null;
        }
    }

    return $value;
}

/**
 * A canvas read (ws_canvas_read()) as the model is given it: the message,
 * long svg markup cut, the versions' times as dates. Pure.
 *
 * @param array $read
 * @param int   $message_id
 * @param int   $file_id what make_video takes
 * @return array
 */
function ws_canvas_ai_present($read, $message_id, $file_id)
{
    $max = ws_canvas_ai_markup_max();

    foreach ($read['layers'] as $i => $layer) {
        if (is_string($layer['markup']) && (mb_strlen($layer['markup']) > $max)) {
            $read['layers'][$i]['markup'] = mb_substr($layer['markup'], 0, $max) . ' …[cut: replace the whole layer to change it]';
        }

        // The model reads only what a layer has.
        $read['layers'][$i] = array_filter($read['layers'][$i], function ($value) {
            return $value !== null;
        });
    }

    foreach ($read['versions'] as $i => $version) {
        $read['versions'][$i] = array_filter($version, function ($value) {
            return $value !== null;
        });
        $read['versions'][$i]['created_at'] = gmdate('Y-m-d H:i', (int) $version['created_at']) . ' UTC';
    }

    return array('message_id' => (int) $message_id, 'file' => (int) $file_id) + $read;
}

/**
 * What a drawn or edited canvas is answered with: the message it stands in,
 * its file (what make_video takes) and its newest version. Pure.
 *
 * @param array $message
 * @param int   $version
 * @return array
 */
function ws_canvas_ai_told($message, $version)
{
    return array('ok' => true, 'message_id' => (int) $message['id'], 'file' => (int) $message['file_id'], 'version' => (int) $version);
}

/**
 * Are the canvas tools offered for this request? A request asked in a
 * channel (not a note, a task, a page or an MCP server's alias) whose
 * channel the assistant may write in, on a site with the versions table.
 *
 * @param array      $row
 * @param array|null $asker
 * @param array|null $app the application that writes; Pinegrap AI's when null
 * @return bool
 */
function ws_canvas_ai_offered($row, $asker, $app = null)
{
    if (!$asker || ((int) ($row['note_id'] ?? 0) > 0) || ((int) ($row['page_id'] ?? 0) > 0) || ((int) ($row['mcp_server_id'] ?? 0) > 0)) {
        return false;
    }

    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return false;
    }

    $app = is_array($app) ? $app : ws_ai_app();

    // On a task the tool runs and says why, where the person who asked may
    // add no file (assistant_task_cards.php).
    if ((int) ($row['task_id'] ?? 0) > 0) {
        return (bool) $app;
    }

    $channel = ws_ai_request_channel($row, $asker);

    return $channel && $app && ws_assistant_writer(ws_canvas_ai_owner($app), $asker, $channel);
}

/**
 * The owner of the application a canvas is written through, as a reader.
 *
 * @param array $app ws_ai_app() or ws_claude_app()
 * @return array|null
 */
function ws_canvas_ai_owner($app)
{
    return ((int) ($app['owner_user_id'] ?? 0) > 0) ? ws_ai_viewer((int) $app['owner_user_id']) : null;
}

/**
 * The canvas tools, in the chat API's function format.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array[]
 */
function ws_canvas_ai_tools($tool)
{
    return array(
        $tool('draw_canvas', 'Post a picture into the channel, drawn as SVG, only when the request asks for a drawing, a diagram, a chart or another picture. It is posted under the request as a canvas people open in the image editor with its layers. Still call answer at the end. Draw it by this guide:' . "\n\n" . ws_canvas_guide_text(), array(
            'chart'      => array('type' => 'string', 'description' => 'Instead of svg, for a chart: a JSON object as the chart operation of edit_canvas takes it, without op; the server draws it by the guide.'),
            'svg'        => array('type' => 'string', 'description' => 'A whole <svg> element with xmlns="http://www.w3.org/2000/svg", width and height (16 to 8000 pixels) or a viewBox. No scripts, no outside addresses, no pictures as data. At most 1 MB.'),
            'background' => array('type' => 'string', 'description' => 'The artboard\'s colour as #rrggbb, or transparent; white when left out.'),
            'text'       => array('type' => 'string', 'description' => 'Words beside the canvas, optional.'),
            'name'       => array('type' => 'string', 'description' => 'The canvas\'s name, optional.'),
            'layers'     => array('type' => 'string', 'enum' => array('words', 'split', 'one'), 'description' => 'words: the art as one layer, its texts and the pictures of files of this channel, at any depth, apart as text and picture layers (the art is cut only where something drawn later covers one); the answer counts them in texts and names in texts_left and pictures_left what stayed in the art and why, to write again with edit_canvas; split: a layer per top-level element, each named by its id, so one part can be changed later; a text becomes a text layer, a picture of a file of this channel (its address as the message gives it) a picture layer; one (the default): the drawing as one layer. The cover of a post or a page is always drawn with words: only text layers are translated with the site.'),
        ), array()),
        $tool('read_canvas', 'Read a canvas of this channel, an assistant\'s or a person\'s: its artboard, its newest version, its layers (id, type, kind, box, name, grp: the groups it is in, a text layer\'s text, an svg layer\'s markup, a data layer\'s description, keys: its animation keys), groups (their layers and own keys), motion (duration: the open scene\'s length in ms, changed with the scene action duration), attached (what a layer moves with), clip (a video\'s timing and sound), sounds and, for a presentation, its scenes (the layers are the open scene\'s). Read it before edit_canvas.', array(
            'message_id' => array('type' => 'integer', 'description' => 'The message the canvas is in.'),
        ), array('message_id')),
        $tool('edit_canvas', 'Change a canvas of this channel in place, only when the request asks to change it. The operations are applied in order, all or none, to the newest version: add (svg; x, y, w, h, rot optional: a new layer on top; layers split for a layer per element, words for its texts and pictures apart from the art), replace (layer, svg: an svg layer\'s drawing, its box kept), remove (layer), text (layer, text; color #rrggbb optional), box (layer; any of x, y, w, h, rot: move, resize, turn), svg (svg; background, layers optional: the whole canvas anew, or on a canvas of several scenes the open scene alone, fitted to its board), style (layer and look: a text\'s font, size, weight, italic, align, color, bg; a shape\'s color, fill none, solid or soft, stroke, dash, radius; an icon\'s color; opacity), order (layer, to front, back, above or below, target), name (layer, name), lock (layer, locked true or false), size (preset square, portrait, story, share or banner, or width and height: the board keeps its middle), background (background #rrggbb or transparent: the open scene\'s), scene (action add with copy, name, duration optional; choose, remove with scene; the rest on scene, the open one when left out: transition with kind none, fade, slide, zoom or wipe and ms 100 to 2000; duration with 1000 to 60000 ms, the animation\'s length, on a canvas of one scene too: {"op":"scene","action":"duration","duration":10000}; rename with name; move with position from 1; at most 30 scenes, the layer operations work on the open one), group (members: two layers or more, by id or name: one group on the place of the topmost), ungroup (group: a group id from grp) and ' . ws_canvas_chart_op_text() . ' add also takes type text (text, font sans, serif, hand, display, mono or g:<Google family>, size, weight, color, align), picture (file_id of a file of this channel), photo (source and id of a free photo from find_photos, with its credit; at most ' . WS_CANVAS_AI_PHOTOS . ' photos an answer), shape (shape rectangle or ellipse with x, y, w, h, or line with x1, y1, x2, y2; color, fill, stroke) or icon (icon, a Bootstrap Icons name, or a Tabler icon as tabler:<name>; color; a Tabler icon also stroke 0.5 to 3, and a style changes its color and stroke), name, and for one layer the fields of style and Looks of the drawing guide (gradient, shadow, glass, texture, blend and the rest, as style takes them too; a shape\'s outline is black unless color says otherwise, stroke 0 takes it away); a field it does not know is refused; a text may take preset heading, subheading or body, the Text panel\'s styles sized to the board. A data layer shows a Workspace table as a chart or a table and follows its rows: data (layer, data: the fields of its description to change, such as kind, label, values, group, sort, title, colours) changes it, and add with type data (data: table and the label and values column ids, as a data layer\'s description) adds one; prefer it to a drawn chart when the numbers live in a table. Animation keys, as the Animate tool keeps them, on a layer (layer) or a group (group: its id from grp, moving its layers as one): key (t in ms within motion.duration; any of x and y, how far it has moved from where it rests, scale 0.05 to 10, rot -3600 to 3600 degrees, opacity 0 to 1, ease linear (when left out), out, in, in-out, back or bounce) sets the key at t, key_move (t, new_t) moves it, key_remove (t, or every key without it) takes it away. In, Loop and Out motions and the repeats are set only in the image editor. attach (layer, to: a layer, or group:<id>) makes a layer move with another as the Attach to menu does, detach (layer) lets it go where it stands; follow (layer, video, points: 2 to 1800 of {t, x, y}, t the ms rising from where the video shows, x and y the tracked centre in the video\'s own pixels) writes the keys Follow would; detach_sound (layer: a video with sound at 1x) makes its sound a sound of its own and mutes the clip. A layer is named by its id or its name. A locked layer is not changed. Still call answer at the end.', array(
            'message_id' => array('type' => 'integer', 'description' => 'The message the canvas is in.'),
            'version'    => array('type' => 'integer', 'description' => 'The newest version, as read_canvas gave it.'),
            'operations' => array('type' => 'string', 'description' => 'A JSON list of at most 20 objects such as [{"op": "text", "layer": "l2", "text": "Q4"}, {"op": "box", "layer": "l0", "x": 40}].'),
        ), array('message_id', 'version', 'operations')),
    );
}

/**
 * draw_canvas's chart argument, a JSON object in a string: null when none
 * was given, the checked chart, or the refusal. Pure.
 *
 * @param mixed $value
 * @return array|null
 */
function ws_canvas_ai_chart($value)
{
    if (($value === null) || ($value === '')) {
        return null;
    }

    $op = is_string($value) ? json_decode(trim($value), true) : $value;
    $checked = is_array($op) ? ws_canvas_chart_check($op) : array('error' => 'chart_kind');

    return ($checked['error'] !== '') ? array('error' => ws_canvas_edit_error_text($checked['error'])) : $checked['chart'];
}

/**
 * A canvas message of the request's channel, or the refusal.
 *
 * @param array $channel
 * @param int   $id
 * @return array message, doc (decoded as arrays), version; or error
 */
function ws_canvas_ai_target($channel, $id)
{
    $message = ((int) $id > 0) ? ws_message((int) $id) : null;

    if (!$message || ((int) $message['deleted_at'] > 0) || ((int) $message['channel_id'] !== (int) $channel['id']) || (function_exists('ws_message_in_past') && ws_message_in_past($message))) {
        return array('error' => 'There is no such message in this channel.');
    }

    $file_id = (int) $message['file_id'];
    $doc = ($file_id > 0) ? ws_canvas_open_doc($file_id) : null;

    pg_picture_load();

    $newest = $doc ? pg_file_versions_newest($file_id) : null;

    if (!$doc || !$newest) {
        return array('error' => 'That message carries no canvas.');
    }

    return array('message' => $message, 'doc' => json_decode(json_encode($doc), true), 'version' => (int) $newest['version_no']);
}

/**
 * A canvas as the model reads it.
 *
 * @param array $message
 * @param array $doc decoded as arrays
 * @return array
 */
function ws_canvas_ai_read($message, $doc)
{
    // ws_canvas_read() lives with the API's routes.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

    $file_id = (int) $message['file_id'];

    pg_picture_load();

    $versions = pg_file_versions_rows($file_id);
    $agents = array();

    foreach ((array) db_items("SELECT version_no, doc_json FROM file_versions WHERE file_id = '" . $file_id . "' AND source = 'agent'") as $row) {
        $agents[(int) $row['version_no']] = json_decode((string) $row['doc_json'], true);
    }

    foreach ($versions as $i => $row) {
        $versions[$i]['doc'] = $agents[(int) $row['version_no']] ?? null;
    }

    return ws_canvas_ai_present(ws_canvas_read($doc, $versions), (int) $message['id'], $file_id);
}

/**
 * Whether an edit has to do with a 3D drawing: an operation names one, or
 * the answer has drawn one, whose things its texts then keep off.
 *
 * @param int   $request_id
 * @param array $operations
 * @return bool
 */
function ws_canvas_ai_drawing_near($request_id, $operations)
{
    foreach ($operations as $op) {
        if ((($op['op'] ?? '') === 'redraw') || (($op['type'] ?? '') === 'drawing3d') || array_key_exists('on', $op)) {
            return true;
        }
    }

    return function_exists('ws_talk_work_file') && !empty(ws_talk_work_file($request_id)['drawings3d']);
}

/**
 * The refusal of a picture the edit cannot take: in a talk the asker's
 * Files are the pictures, elsewhere the channel's rule. Pure but for lang().
 *
 * @param bool $talk
 * @return string
 */
function ws_canvas_ai_picture_refusal($talk)
{
    return $talk ? 'The picture is a file of Files the person who asked may open, named by file_id or its address.' : ws_canvas_edit_error_text('picture');
}

/**
 * Runs a canvas tool: for Pinegrap AI and the model assistants in
 * ws_ai_step(), and for Claude through POST /workspace/claude/requests/{id}/canvas,
 * which names its own application and maker.
 *
 * @param array      $row
 * @param array      $state
 * @param string     $name
 * @param array      $args
 * @param array      $asker
 * @param array|null $app the application that writes; Pinegrap AI's when null
 * @param array|null $by  the document's maker (ws_canvas_ai_by())
 * @return array what the model is told
 */
function ws_canvas_ai_tool_run($row, &$state, $name, $args, $asker, $app = null, $by = null)
{
    $app = is_array($app) ? $app : ws_ai_app();

    if (!ws_canvas_ai_offered($row, $asker, $app)) {
        return array('error' => 'A canvas cannot be drawn or changed for this request.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');

    // From an open canvas a file of its own is made only when asked for.
    $beside = ($name === 'draw_canvas') && ws_talk_canvas_asked((int) ($row['id'] ?? 0));

    if ($beside) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_own_file.php');
        $refused = ws_canvas_own_refusal($state);

        if ($refused !== '') {
            return array('error' => $refused);
        }
    }

    $task = ((int) ($row['task_id'] ?? 0) > 0);
    // Claude's own turns are not made here: no picture reaches them.
    $made_here = ($by === null);
    $sees = $made_here && ws_ai_vision();
    ws_ai_cards_load();

    if ($task) {
        $place = ws_ai_task_drawing_place($row, $asker, $name === 'draw_canvas');

        if ($place['error'] !== '') {
            return array('error' => $place['error']);
        }
    }

    // On a task the person who asked writes, by their own right there.
    $channel = $task ? $place['channel'] : ws_ai_request_channel($row, $asker);
    $writer = $task ? $asker : ws_assistant_writer(ws_canvas_ai_owner($app), $asker, $channel);
    $by = ws_canvas_ai_by(ws_model_running(), $by);

    // What it has to do with 3D drawings: nothing of them is loaded for a
    // canvas without one (canvas_ai_design3d.php).
    $three = null;
    $placing = 0;

    pg_picture_load();

    if ($name === 'draw_canvas') {
        $chart = ws_canvas_ai_chart($args['chart'] ?? null);

        if (isset($chart['error'])) {
            return $chart;
        }

        if (($args['drawing'] ?? '') !== '') {
            $three = ws_canvas_design3d_known((int) $row['id'], array(array('op' => 'redraw')));
            $made = ws_canvas_design3d_made($args, $three, ws_canvas_split_resolver((int) $channel['id'], false), ws_canvas_write_file_resolver((int) $channel['id'], false));

            if ($made['error'] !== '') {
                return array('error' => $made['error']);
            }

            $placing = 1 + ws_canvas_design3d_count(ws_canvas_ai_operations($args['operations'] ?? null));
        } else {
            $mode = ($chart !== null) ? 'split' : ws_canvas_split_mode($args['layers'] ?? null);
            $drawn = ($chart !== null) ? ws_canvas_chart_svg($chart, ws_canvas_chart_channel_tone($channel)) : array('svg' => (string) ($args['svg'] ?? ''), 'background' => (string) ($args['background'] ?? ''));
            $made = ($mode === null) ? array('error' => 'layers') : ws_canvas_from_svg($drawn['svg'], $drawn['background'], ($mode === 'words') ? 'words' : ($mode === 'split'), ws_canvas_split_resolver((int) $channel['id'], false));

            if ($made['error'] !== '') {
                return array('error' => ws_canvas_from_svg_error_text($made['error']));
            }
        }

        $doc = $made['doc'];
        $doc->by = (object) $by;

        if (ws_canvas_doc_json($doc) === '') {
            return array('error' => pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)));
        }

        // Read before anything is posted: without them there is no canvas.
        $pixels = ($three !== null) ? ws_canvas_design3d_pixels($doc) : array();
        $refused = ($pixels === null) ? ws_canvas_design3d_lost() : (($placing > 0) ? ws_canvas_design3d_placed((int) $row['id'], $placing) : '');

        if ($refused !== '') {
            return array('error' => $refused);
        }

        $loops = array('ids' => array(), 'told' => '');

        if ($placing > 0) {
            $loops = ws_canvas_loop3d_order($doc);
        }

        $png = ws_canvas_blank_png($doc->artboard->width, $doc->artboard->height, $doc->artboard->background);
        $text = trim(mb_substr((string) ($args['text'] ?? ''), 0, 4000));
        $sent = $task
            ? ws_ai_task_file_add($asker, $row, array('name' => ws_canvas_file_name($args['name'] ?? ''), 'bytes' => $png), ws_tokens_normalise($text))
            : ws_message_send_file_bytes($writer, $channel, ws_tokens_normalise($text), ws_canvas_file_name($args['name'] ?? ''), $png, array(
                'app_id'    => (int) $app['id'],
                'parent_id' => (int) $row['message_id'],
            ));

        if (empty($sent['ok']) && ((int) $sent['message_id'] <= 0)) {
            if ($loops['ids']) {
                ws_canvas_loop3d_stop($loops['ids']);
            }

            return array('error' => (string) $sent['error']);
        }

        $message = ws_message($sent['message_id']);
        $why = 'failed';

        if ($pixels && $message && !ws_canvas_design3d_files($doc, $pixels, (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $message['file_id'] . "'"), $writer)) {
            if ($loops['ids']) {
                ws_canvas_loop3d_stop($loops['ids']);
            }

            return array('error' => 'The canvas was posted as an empty picture (message ' . (int) $message['id'] . '): the drawing\'s picture could not be kept. Say so in your answer and do not draw it again.');
        }

        if (!$message || !pg_image_editor_canvas_keep((int) $message['file_id'], $doc, (int) $writer['id'], 'agent', false, 0, $why)) {
            if ($loops['ids']) {
                ws_canvas_loop3d_stop($loops['ids']);
            }

            return array('error' => 'The canvas was posted as an empty picture. ' . pg_image_editor_canvas_layers_why_text($why));
        }

        $drawn = ws_canvas_draw_now($message);

        // A talk's design: its card under the answer (assistant_talk_design.php).
        if (function_exists('ws_talk_design_kept')) {
            ws_talk_design_kept($row, $message, (int) $asker['id']);
        }

        if ($loops['ids']) {
            ws_canvas_loop3d_wait($row, $message, (int) $asker['id'], $loops['ids']);
        }

        $state['canvas_done'] = 1;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look.php');

        if (empty($sent['ok'])) {
            return array('error' => 'The canvas stands in the task\'s channel (message ' . (int) $message['id'] . '), but it was not attached to the task: ' . $sent['error'] . ' Say so in your answer and do not draw it again.');
        }

        return ws_canvas_ai_told($message, 1) + array('note' => ($task ? 'The canvas is attached to this task and shown under your answer: say so.' : 'The canvas is posted under the request; the server or members\' browsers draw its picture.')
                . ($beside ? ' It is a file of its own: the open canvas was not changed by it, so never say that it was.' : '') . (($loops['told'] !== '') ? ' ' . $loops['told'] : '') . ' Do not draw it again.')
            + ws_canvas_look($row, $state, $message, $doc, 1, $drawn, $asker, $sees) + ($made['words'] ?? array());
    }

    $target = ws_canvas_ai_target($channel, (int) ($args['message_id'] ?? 0));

    if (isset($target['error'])) {
        return $target;
    }

    if ($name === 'read_canvas') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
        $read = ws_canvas_ai_read($target['message'], $target['doc']);
        // Read over the Site API its times stay in UTC.
        $read = $made_here ? ws_ai_times_versions($read) : $read;

        // "Make the cup green" named no 3D drawing: its tools come now.
        if (array_filter(array_column($read['layers'], 'drawing3d'))) {
            $state['tools_loaded'] = array_values(array_unique(array_merge((array) ($state['tools_loaded'] ?? array()), array('drawing3d'))));
        }

        return $read;
    }

    if ((int) ($args['version'] ?? 0) !== $target['version']) {
        return array('error' => 'The canvas changed since: its newest version is ' . $target['version'] . '. Read it again with read_canvas.');
    }

    $operations = ws_canvas_ai_operations($args['operations'] ?? null);

    if ($operations === null) {
        return array('error' => 'Write operations as a JSON list of objects, each with its op.');
    }

    // A free photo: read again from its source, placed as the photo route
    // places one (canvas_ai_photos.php).
    $photos = ws_canvas_ai_photo_edit_ops($operations, ws_canvas_ai_photo_had($row, $state));

    if ($photos['error'] !== '') {
        return array('error' => $photos['error']);
    }

    if (ws_canvas_ai_drawing_near((int) $row['id'], $operations)) {
        $three = ws_canvas_design3d_known((int) $row['id'], $operations);
        $placing = ws_canvas_design3d_count($operations);
    }

    // In a talk a design takes the asker's Files, as the open canvas's steps
    // do; a channel keeps its own files.
    $talk = function_exists('ws_channel_is_assistant_talk') && ws_channel_is_assistant_talk($channel) && function_exists('ws_talk_canvas_design_files');
    $files = ws_canvas_write_file_resolver((int) $target['message']['channel_id'], false);

    if ($talk) {
        $mine = ws_talk_canvas_design_files(ws_talk_canvas_file_reader($asker), function ($name) {
            return (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1");
        });
        $talk_files = $files;
        // The asker's Files, then a file the talk's own lines carry.
        $files = function ($op) use ($mine, $talk_files) {
            $found = $mine($op);

            return is_array($found) ? $found : $talk_files($op);
        };
    }
    $apply = function ($pictures) use ($target, $photos, $files, $channel, $asker, $three) {
        return ws_canvas_edit_apply($target['doc'], $photos['operations'], ws_canvas_split_resolver((int) $target['message']['channel_id'], false), ws_canvas_ai_photo_resolver($pictures, $files), ws_canvas_chart_channel_tone($channel), ws_canvas_data_table_resolver($asker), $three);
    };

    // Checked on the photos' own sizes before anything is downloaded.
    $edited = $apply(ws_canvas_ai_photo_pictures($photos['found'], false));

    if (($edited['error'] === '') && $photos['found']) {
        $folder = (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $target['message']['file_id'] . "'");
        $pictures = ws_canvas_ai_photo_pictures($photos['found'], true, $folder, $writer);

        if ($pictures === null) {
            return array('error' => 'A photo could not be downloaded and kept; try again later. Nothing was changed.');
        }

        $edited = $apply($pictures);
    }

    if ($edited['error'] !== '') {
        $why = ($edited['error'] === 'picture') ? ws_canvas_ai_picture_refusal($talk) : ws_canvas_edit_error_text($edited['error']);

        return array('error' => (($edited['index'] >= 0) ? 'Operation ' . $edited['index'] . ': ' : '') . $why);
    }

    $doc = ws_canvas_edit_doc_object($edited['doc']);

    if ($doc === null) {
        return array('error' => pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)));
    }

    $doc->by = (object) $by;

    if (ws_canvas_doc_json($doc) === '') {
        return array('error' => pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)));
    }

    $message = $target['message'];
    $loops = array('ids' => array(), 'told' => '');

    if ($placing > 0) {
        $pixels = ws_canvas_design3d_pixels($doc);
        $newest = pg_file_versions_newest((int) $message['file_id']);

        // Asked again before a file is made: the full size took its time.
        if ($newest && ((int) $newest['version_no'] !== $target['version'])) {
            return array('error' => 'The canvas changed since: its newest version is ' . (int) $newest['version_no'] . '. Read it again with read_canvas.');
        }

        $refused = ($pixels === null) ? ws_canvas_design3d_lost() : ws_canvas_design3d_placed((int) $row['id'], $placing);

        if (($refused === '') && !ws_canvas_design3d_files($doc, $pixels, (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $message['file_id'] . "'"), $writer)) {
            ws_canvas_design3d_placed((int) $row['id'], -$placing);
            $refused = ws_canvas_design3d_lost();
        }

        if ($refused !== '') {
            return array('error' => $refused);
        }

        $loops = ws_canvas_loop3d_order($doc, array(), $target['doc']);
    }

    // Kept only over the version the edit was made against: a save made
    // meanwhile (a person in the Artifact Canvas) is never buried under it.
    $why = '';

    if (!pg_image_editor_canvas_keep((int) $message['file_id'], $doc, (int) $writer['id'], 'agent', false, $target['version'], $why)) {
        $newest = pg_file_versions_newest((int) $message['file_id']);

        if ($placing > 0) {
            ws_canvas_design3d_placed((int) $row['id'], -$placing);
            ws_canvas_loop3d_stop($loops['ids']);
        }

        return ($newest && ((int) $newest['version_no'] !== $target['version']))
            ? array('error' => 'The canvas changed since: its newest version is ' . (int) $newest['version_no'] . '. Read it again with read_canvas.')
            : array('error' => 'The canvas was not changed. ' . pg_image_editor_canvas_layers_why_text($why));
    }

    pg_file_versions_prune((int) $message['file_id']);
    $drawn = ws_canvas_draw_now($message);

    if ($loops['ids']) {
        ws_canvas_loop3d_wait($row, $message, (int) $asker['id'], $loops['ids']);
    }

    if ($photos['found']) {
        ws_canvas_ai_photo_added($row, $state, count($photos['found']));
    }

    // On a task the run's design; in a talk the answer brings its card as it
    // is now (ws_talk_designs_named()). Nothing in a channel.
    ws_ai_task_made_kept($row, $message, $task ? 'designs' : 'redrawn');

    // A talk's design drawn again: its picture, where the server left it.
    if (function_exists('ws_talk_design_pending')) {
        ws_talk_design_pending($row, $message, (int) $asker['id']);
    }

    // The answer says how many picture frames the canvas still shows empty.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');
    $edited['words'] = ws_canvas_empty_frames_told(count(ws_canvas_empty_frames($doc))) + ($edited['words'] ?? array());

    // A person's canvas: its author hears that an assistant changed it.
    if (($message['sender_kind'] === 'user') && ((int) $message['sender_id'] !== (int) $writer['id'])) {
        ws_notify_reader((int) $message['sender_id'], 'canvas_edited', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => 0));
    }

    if (function_exists('ws_message_touch')) {
        ws_message_touch((int) $message['id']);
    }

    $state['canvas_done'] = 1;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look.php');

    return ws_canvas_ai_told($message, $target['version'] + 1) + (($loops['told'] !== '') ? array('note' => $loops['told']) : array())
        + ws_canvas_look($row, $state, $message, $doc, $target['version'] + 1, $drawn, $asker, $sees, $target['doc']) + ($edited['words'] ?? array());
}
