<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A drawing asked from an open Artifact Canvas: it goes on that canvas
 * (change_canvas), so draw_canvas, which makes a file of its own, is held
 * back there until it is asked for by name, and an answer that left the open
 * canvas as it was says so. The same for every assistant. Loaded only for a
 * request asked from an open canvas.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * ws_ai_tool_groups() for an open canvas: draw_canvas stands in a group no
 * word calls for, so only load_tools brings it. Pure.
 *
 * @param array $groups
 * @return array
 */
function ws_canvas_own_groups($groups)
{
    foreach ($groups as $key => $group) {
        $groups[$key]['tools'] = array_values(array_diff($group['tools'], array('draw_canvas')));
    }

    $groups['own_file'] = array(
        'tools' => array('draw_canvas'),
        'about' => 'draw a file of its own, only when the person asks for a new file or picture beside the open canvas',
        'words' => array(),
    );

    return $groups;
}

/**
 * The tools with the drawing guide on change_canvas, for a request that
 * draws while draw_canvas, which carries the guide, is held back. Pure.
 *
 * @param array[]  $tools  ws_ai_tools(), every gate asked
 * @param string[] $called ws_ai_tool_groups_called()
 * @return array[]
 */
function ws_canvas_own_tools($tools, $called)
{
    if (!in_array('canvas', $called, true) || in_array('own_file', $called, true)) {
        return $tools;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');

    foreach ($tools as $i => $tool) {
        if (($tool['function']['name'] ?? '') === 'change_canvas') {
            $tools[$i] = ws_ai_tool_told($tool, 'What you draw on it follows this guide, made with the operations above:' . "\n\n" . ws_canvas_guide_text());
        }
    }

    return $tools;
}

/**
 * Why a drawing of its own is not made from an open canvas, '' when it is:
 * the call was asked for as a file of its own. Pure.
 *
 * @param array $state      the conversation: tools_loaded
 * @param int   $request_id the request whose routes are named, 0 for the tools
 * @return string
 */
function ws_canvas_own_refusal($state, $request_id = 0)
{
    if (in_array('own_file', (array) ($state['tools_loaded'] ?? array()), true)) {
        return '';
    }

    return 'The person has a canvas open and nothing was drawn: this makes a file of its own. Draw on the open canvas with '
        . (($request_id > 0) ? 'POST /workspace/claude/requests/' . (int) $request_id . '/canvas-steps' : 'change_canvas')
        . ' (an add of type svg for a drawing). Only when the person asks for a new file or picture beside it, '
        . (($request_id > 0) ? 'send this again with new_file true.' : 'load draw_canvas with load_tools and call it again.');
}

/**
 * Whether an answer made a drawing in a file and nothing reached the open
 * canvas: no operation ran there and none goes with the answer. Pure.
 *
 * @param array $file ws_talk_work_file()
 * @return bool
 */
function ws_canvas_own_only($file)
{
    $made = array_filter(array_merge((array) ($file['designs'] ?? array()), (array) ($file['pictures'] ?? array())), function ($piece) {
        return empty($piece['failed']);
    });

    if (empty($file['canvas_asked']) || !$made) {
        return false;
    }

    return ((int) ($file['canvas_ran']['n'] ?? 0) === 0) && !ws_talk_canvas_line_ops($file);
}

/**
 * An answer's words, with a line under them where its drawing is a file and
 * the open canvas was left as it was.
 *
 * @param int    $request_id
 * @param string $text
 * @return string
 */
function ws_canvas_own_worded($request_id, $text)
{
    return ws_canvas_own_only(ws_talk_work_file((int) $request_id))
        ? ws_ai_new_worded($text, lang('Nothing was changed on the open canvas: the drawing is in the file under this answer.'))
        : $text;
}
