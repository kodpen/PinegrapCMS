<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant's look at the canvas it has just drawn or changed: the check
 * of the drawing (canvas_check.php) as text for every assistant, and the
 * picture the server drew for one that sees, on its next call; it mends
 * what they show within the request's rounds (ai_look_rounds.php). Loaded
 * by canvas_ai.php when a canvas was kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');

/**
 * Looks at a canvas a request drew or changed.
 *
 * @param array       $row     the request
 * @param array       $state   by reference: images_asked, drawn_now, look_turns, looked
 * @param array       $message the canvas's message
 * @param mixed       $doc     its document as kept
 * @param int         $version its version now
 * @param bool        $drawn   the server drew its picture
 * @param array       $asker
 * @param bool        $sees    whoever drew it can be shown a picture
 * @param object|null $before  the document before the change
 * @return array what the tool's answer adds: look, faults, mend, shown, looked
 */
function ws_canvas_look($row, &$state, $message, $doc, $version, $drawn, $asker, $sees, $before = null)
{
    $picture = array('message_id' => (int) $message['id'], 'file_id' => (int) $message['file_id'], 'name' => '', 'drawn' => (int) $version);
    // A picture shown before is of an older version from here on, whether
    // this one is shown or not.
    $state['drawn_now'][(int) $message['file_id']] = (int) $version;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

    // Its words go to the model as text of this request: the asker's right
    // to the message is asked now, and again when the picture is read.
    $can = $drawn && $sees && ws_ai_image_can_open($asker, $picture, (int) (ws_report_ai_request_channel($row)['id'] ?? 0));
    $look = ws_look_take($row, $state, 'canvas:' . (int) $message['file_id'], 'canvas', (int) $version, ws_canvas_check($doc, 'ws_canvas_check_server_measure'), $can,
        $before ? function () use ($before) {
            return ws_canvas_check($before, 'ws_canvas_check_server_measure');
        } : null);

    if ($look['shown']) {
        $picture['name'] = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'");
        $state['images_asked'][] = $picture;
    }

    return ws_canvas_look_told($look, $drawn, $sees);
}

/**
 * What the assistant is told of a look. Pure but for lang().
 *
 * @param array $look  ws_look_take()
 * @param bool  $drawn the server drew the picture
 * @param bool  $sees
 * @return array look, faults (with their layers' ids), mend, shown, looked
 */
function ws_canvas_look_told($look, $drawn, $sees)
{
    $told = array();

    if ($look['shown']) {
        $told[] = 'The canvas is shown to you with the next turn as it was drawn: look whether it is what was asked and everything on it can be read; answer after that.';
    } elseif (!$drawn) {
        $told[] = 'The server could not draw this canvas, so its picture was not looked at: only its layers were checked.';
    } elseif (!$sees) {
        $told[] = 'You cannot see this canvas: its layers were checked for you.';
    }

    if ($look['mend']) {
        $told[] = 'The check found what "faults" lists. Mend it now with edit_canvas on this version, leave what was asked to be so, then answer.';
    } elseif ($look['over'] && $look['found']) {
        $told[] = 'Both rounds of looking and mending are used up: change it no further on your own, and say in your answer, in the person\'s words, what "faults" says is left.';
    } elseif (!$look['found']) {
        $told[] = 'The check of its layers found no fault.';
    }

    return array('look' => implode(' ', $told))
        + ($look['found'] ? array('faults' => ws_canvas_check_lines($look['found'], true)) : array())
        + ($look['mend'] ? array('mend' => true) : array()) + ($look['shown'] ? array('shown' => true) : array())
        + array('looked' => 1);
}
