<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - 3D drawings of a "Complete with an assistant" flow box: the
 * tools a talk's design is drawn with (canvas_ai_design3d.php), on the
 * designs the job made itself. A draft is ordered with draw_3d, looked at,
 * and laid on a design with draw_canvas (drawing) or edit_canvas; the design
 * is the made thing (assist_making.php) and its gate, limits, folder and
 * place in the list are those of any other.
 *
 * Nobody opens the design to have it finished: the full size is waited for
 * longer than in a talk, and asked for once more as the picture is put on a
 * record (ws_assist_drawing_settle()). A loop and an object that turns are
 * made over minutes for a page or a canvas somebody has open: a job is
 * offered neither.
 *
 * Loaded where 3D is offered to a job or a design of it holds a drawing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');

/** How long a job waits for the full sizes of a design, in seconds. */
define('WS_ASSIST_DRAWING_WAIT', 40);

/**
 * A text of the windows' 3D tools said for a job, whose designs have an id
 * and stand in no message. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_drawing_said($text)
{
    return strtr((string) $text, array(
        'read_3d_guide with message_id and layer, draw_3d with message_id, from that layer' => 'read_3d_guide with made (m1) and layer, draw_3d with made, from that layer',
        'draw_3d: message_id, from' => 'draw_3d: made, from',
        'with message_id' => 'with made',
    ));
}

/**
 * The making tools of a job with 3D: the two tools, and drawing and
 * operations on draw_canvas; as they were while 3D cannot be drawn.
 *
 * @param array[]    $tools   ws_assist_making_tools()'s
 * @param callable   $tool    its maker
 * @param array|null $drawing ws_canvas_ai_drawing_tools()'s
 * @return array[]
 */
function ws_assist_drawing_tools($tools, $tool, $drawing = null)
{
    $tools = ws_canvas_design3d_tools($tools, $tool, $drawing);

    foreach ($tools as $at => $one) {
        $name = $one['function']['name'];

        if (!in_array($name, ws_canvas_ai_drawing_tool_names(), true)) {
            continue;
        }

        $about = array('draw_3d' => 'The design the drawing goes on or is changed in, by its id in this job (m1). Left out for a new one.', 'read_3d_guide' => 'With layer: the design the layer is in, by its id in this job (m1).');
        $properties = array_diff_key((array) $one['function']['parameters']['properties'], array('message_id' => 1, 'seconds' => 1, 'turning' => 1));
        $tools[$at]['function']['parameters']['properties'] = (object) ($properties + array('made' => array('type' => 'string', 'description' => $about[$name])));
        $tools[$at]['function']['description'] = ws_assist_drawing_said($one['function']['description']);
    }

    return $tools;
}

/**
 * read_3d_guide and draw_3d of a job.
 *
 * @param array  $row     the request
 * @param array  $state   by reference: images_asked, tools_loaded
 * @param array  $config  the job's config, decoded
 * @param array  $actor
 * @param string $name
 * @param array  $args    made, and the tool's own
 * @param array  $context pg_drawing_3d_call()'s
 * @return array|string what the model is told
 */
function ws_assist_drawing_run($row, &$state, $config, $actor, $name, $args, array $context = array())
{
    $made = is_scalar($args['made'] ?? null) ? trim((string) $args['made']) : '';
    $target = ($made !== '') ? ws_assist_making_target($config, $actor, $made) : array();

    if (isset($target['error'])) {
        return $target;
    }

    $args = array_diff_key($args, array('made' => 1, 'message_id' => 1, 'seconds' => 1, 'turning' => 1));
    // The windows name a design by its message: here the number of its id.
    $args += ($made !== '') ? array('message_id' => (int) substr($made, 1)) : array();
    $told = ws_canvas_ai_drawing_answer($row, $state, $name, $args, array('design' => function () use ($target) {
        return $target;
    }) + $context);
    // What lays the draft on a design comes with it.
    $state['tools_loaded'] = array_values(array_unique(array_merge((array) ($state['tools_loaded'] ?? array()), array('make', 'drawing3d'))));

    if (!is_array($told)) {
        return $told;
    }

    array_walk_recursive($told, function (&$value) {
        $value = is_string($value) ? ws_assist_drawing_said(ws_canvas_design3d_said($value)) : $value;
    });

    return array_diff_key($told, array('code' => 1, 'field' => 1, 'wait' => 1));
}

/**
 * The files a document's 3D drawings stand on. Pure.
 *
 * @param object $doc decoded as objects
 * @return int[] file id => file id
 */
function ws_assist_drawing_files($doc)
{
    $files = array();

    foreach (ws_canvas_design3d_layers($doc) as $layer) {
        if (is_string($layer->drawing3d->scene ?? null) && ((int) ($layer->fileId ?? 0) > 0)) {
            $files[(int) $layer->fileId] = (int) $layer->fileId;
        }
    }

    return $files;
}

/**
 * The drawings an edit placed, with their pixels kept as files beside the
 * design; what was kept is told, for a design that is not kept in the end
 * (ws_assist_drawing_undo()).
 *
 * @param array  $row
 * @param object $doc     decoded as objects; its layers are changed
 * @param int    $placing how many it places
 * @param int    $folder
 * @param array  $user    who the flow runs for
 * @param array  $context pg_drawing_3d_call()'s
 * @return array error, or beside (file ids) and placing
 */
function ws_assist_drawing_keep($row, $doc, $placing, $folder, $user, array $context = array())
{
    $before = ws_assist_drawing_files($doc);
    $pixels = ws_canvas_design3d_pixels($doc, $context, WS_ASSIST_DRAWING_WAIT);
    $refused = ($pixels === null) ? ws_canvas_design3d_lost() : ws_canvas_design3d_placed((int) $row['id'], $placing);

    if ($refused !== '') {
        return array('error' => $refused);
    }

    $kept = ws_canvas_design3d_files($doc, $pixels, $folder, $user);
    $out = array('beside' => array_values(array_diff_key(ws_assist_drawing_files($doc), $before)), 'placing' => (int) $placing);

    if (!$kept) {
        ws_assist_drawing_undo($row, $out);

        return array('error' => ws_canvas_design3d_lost());
    }

    return $out;
}

/**
 * Takes back what ws_assist_drawing_keep() kept and counted.
 *
 * @param array $row
 * @param array $kept beside, placing
 */
function ws_assist_drawing_undo($row, $kept)
{
    foreach ((array) ($kept['beside'] ?? array()) as $file_id) {
        ws_assist_made_discard((int) $file_id);
    }

    if ((int) ($kept['placing'] ?? 0) > 0) {
        ws_canvas_design3d_placed((int) $row['id'], -(int) $kept['placing']);
    }
}

/**
 * The document of a new design with a drawing beneath its svg.
 *
 * @param array $row
 * @param array $job
 * @param array $args  draw_canvas's
 * @param array $files ws_assist_making_files()
 * @return array error; or doc (decoded as objects), words, beside, placing
 */
function ws_assist_drawing_design($row, $job, $args, $files)
{
    $drawings = ws_canvas_design3d_known((int) $row['id'], array(array('op' => 'redraw')));
    $made = ws_canvas_design3d_made($args, $drawings, $files['by_href'], $files['by_op']);

    if ($made['error'] !== '') {
        return array('error' => ws_assist_drawing_said($made['error']));
    }

    // Asked before the picture is kept in the folder, and again as the
    // design is written.
    $place = ws_assist_made_place($job);

    if (isset($place['error'])) {
        return $place;
    }

    $folder = ($place['folder'] > 0) ? $place['folder'] : (int) ws_channel_folder_id($place['channel'], (int) $place['actor']['id']);
    $kept = ($folder > 0) ? ws_assist_drawing_keep($row, $made['doc'], 1 + ws_canvas_design3d_count(ws_canvas_ai_operations($args['operations'] ?? null)), $folder, $place['actor'])
        : array('error' => 'The file could not be saved.');

    return isset($kept['error']) ? $kept : $kept + array('error' => '', 'doc' => $made['doc'], 'words' => $made['words'] ?? array());
}

/**
 * A made design that still stands on a draft of its 3D drawing, asked for its
 * full size once more and drawn anew, before a copy of it goes on a record.
 * As it is when that cannot be done.
 *
 * @param array $file files row: id, folder
 * @param array $user who the flow runs for
 * @return int[] the files the full sizes were kept as
 */
function ws_assist_drawing_settle($file, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');
    pg_picture_load();

    $doc = ws_canvas_open_doc((int) $file['id']);
    $newest = $doc ? pg_file_versions_newest((int) $file['id']) : null;

    $before = $doc ? ws_assist_drawing_files($doc) : array();

    if (!$newest || !ws_canvas_drawings_settle($doc, (int) $file['folder'], (int) $user['id'])) {
        return array();
    }

    // Its picture is the draft's until it is drawn again.
    $doc->picture = 'pending';
    $sources = ws_assist_making_sources(json_decode((string) json_encode($doc), true));
    $png = pg_picture_drawing_render(json_decode((string) json_encode($doc)), function ($src) use ($sources, $user) {
        $name = in_array($src, $sources, true) ? ws_canvas_split_file_name($src, defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '', PATH) : '';
        $id = ($name !== '') ? (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1") : 0;

        return (($id > 0) && !ws_assist_made_closed($id, $user)) ? pg_file_local_copy($id) : '';
    });

    if (($png !== '') && pg_image_editor_canvas_keep((int) $file['id'], $doc, (int) $user['id'], 'agent', true, (int) $newest['version_no'])) {
        ws_canvas_draw_now(array('id' => 0, 'channel_id' => 0, 'file_id' => (int) $file['id']), $png);

        return array_values(array_diff_key(ws_assist_drawing_files($doc), $before));
    }

    return array();
}

/**
 * The line of a job's first message on a site that cannot draw in 3D, for an
 * instruction that names it.
 *
 * @param array  $job
 * @param string $words
 * @return string '' for none
 */
function ws_assist_drawing_closed_line($job, $words)
{
    if (!ws_canvas_ai_drawing_named($words) || !in_array(ws_assist_gate($job, '', 'make', 0, array(), 'makes'), array('propose', 'apply'), true)) {
        return '';
    }

    return implode("\n", ws_canvas_ai_drawing_closed_told($words, ws_canvas_ai_drawing_closed()));
}
