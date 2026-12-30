<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The face of an agent in the Workspace: its own picture cut to a hexagon,
 * else its provider's mark for a model assistant, else the dashed hexagon
 * of an agent without a picture; Pinegrap AI keeps its own picture. Every
 * list, message, card and record takes the address and its kind from here,
 * and the scripts draw what they are given (avatar() of workspace.js,
 * pg_avatar_markup()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_marks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_card.php');

/** The size of the agent card's face, in CSS px: a mark with its facet. */
define('WS_AGENT_FACE_CARD', 56);

/** The size of the face on a row of Site Settings' list, in CSS px. */
define('WS_AGENT_FACE_ROW', 40);

/** The size of the face at a drawer's or a starting card's head, in CSS px. */
define('WS_AGENT_FACE_HEAD', 34);

/** The size of the mark before the model's name on a message, in CSS px. */
define('WS_MODEL_MARK_SIZE', 18);

/**
 * The address of the small mark before a model's name on a message. Pure.
 *
 * @param string $model the model's name, as the message shows it
 * @return string '' without a model and for a name nobody knows
 */
function ws_model_mark($model)
{
    $file = pg_agent_mark_file('model', $model, WS_MODEL_MARK_SIZE);

    return ($file === '') ? '' : PATH . SOFTWARE_DIRECTORY . '/' . $file;
}

/**
 * An agent's face. avatar_kind says how the picture is drawn: 'agent', a
 * picture of its own the hexagon is cut from; 'mark', a hexagon already;
 * none with 'ai', the picture shown as it is. Pure.
 *
 * @param array $agent a ws_agents row or shape: kind (app, model; ai and
 *                     claude for the site's own two), provider, avatar; an
 *                     empty one for an agent that is gone
 * @param int   $size  the size it is drawn at, in CSS px
 * @return array avatar, and avatar_kind (agent | mark) or ai
 */
function ws_agent_face($agent, $size = PG_AGENT_MARK_PLAIN_MAX)
{
    $kind = (string) ($agent['kind'] ?? '');
    $base = PATH . SOFTWARE_DIRECTORY . '/';

    if ($kind === 'ai') {
        return array('avatar' => $base . 'assets/images/pinegrap-ai-static.svg', 'ai' => true);
    }

    $own = ws_agent_card_avatar($agent['avatar'] ?? '');

    if ($own !== '') {
        return array('avatar' => $own, 'avatar_kind' => 'agent');
    }

    if ($kind === 'claude') {
        $file = pg_agent_mark_file('assistant', 'claude', $size);
    } elseif ($kind === 'model') {
        $file = pg_agent_mark_file('assistant', (string) ($agent['provider'] ?? ''), $size);
    } else {
        $file = pg_agent_mark_file('agent', '', $size);
    }

    return array('avatar' => $base . $file, 'avatar_kind' => 'mark');
}

/**
 * An agent's face as markup, for a place whose name stands beside it. Pure.
 *
 * @param array $agent ws_agent_face()'s
 * @param int   $size  WS_AGENT_FACE_ROW or WS_AGENT_FACE_HEAD
 * @return string HTML
 */
function ws_agent_face_html($agent, $size = WS_AGENT_FACE_ROW)
{
    return pg_avatar_markup(ws_agent_face($agent, $size), '', 'ws-agset-face' . (($size === WS_AGENT_FACE_HEAD) ? ' ws-agset-face-head' : ''));
}

/**
 * The face of the agent a request, a run or a talk names by its key, also
 * one paused or deleted since.
 *
 * @param string $key ai | claude | agent:<id> | model:<id>
 * @return array ws_agent_face()
 */
function ws_agent_face_of_key($key)
{
    static $rows = array();

    $key = (string) $key;

    if (($key === 'ai') || ($key === 'claude')) {
        return ws_agent_face(array('kind' => $key));
    }

    if (!preg_match('/^(?:agent|model):([1-9][0-9]{0,9})$/', $key, $match)) {
        return ws_agent_face(array());
    }

    $id = (int) $match[1];

    if (!array_key_exists($id, $rows)) {
        $rows[$id] = ws_agents_shown()[$id] ?? (function_exists('ws_agent') ? ws_agent($id) : null);
    }

    return ws_agent_face((array) $rows[$id]);
}

/**
 * The face of the agent an application writes as: the app agent its key is
 * for, else its model assistant. Model assistants with different faces on
 * one application cannot be told apart by it, so those share the dashed
 * hexagon. Pure.
 *
 * @param array[] $rows ws_agents rows of the application, active ones first
 * @return array|null ws_agent_face(), null without a row
 */
function ws_agent_face_of_app($rows)
{
    $models = array();

    foreach ((array) $rows as $row) {
        if ((string) ($row['kind'] ?? '') === 'app') {
            return ws_agent_face($row);
        }

        $face = ws_agent_face($row);
        $models[$face['avatar']] = $face;
    }

    if (!$models) {
        return null;
    }

    return (count($models) === 1) ? reset($models) : ws_agent_face(array());
}
