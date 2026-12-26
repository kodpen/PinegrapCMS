<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow's web address after the flow was taken over
 * (flow_takeover.php). The address carries a secret its owner before could
 * read (flow_web_start.php), so it is neither left in use nor renewed
 * without a word of the new owner: before a version with a web start goes
 * live, they answer once whether the address is renewed or kept. A mark
 * beside the secret says where that stands, a config_text row a flow
 * (ws_flow_known_<flow id>): "owed" from the take-over on, "kept" once the
 * answer was to keep it, no row once the address was renewed.
 *
 * Loaded where it is asked (the publish and resume checks, a flow opened on
 * the canvas, the address read or renewed, the take-over): no ordinary
 * request reads it.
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
 * The config_text row the mark is kept in. Not under the name of the
 * secret's own row, whose every row is a sealed value
 * (pg_reseal_registry()). Pure.
 *
 * @param int $flow_id
 * @return string
 */
function ws_flow_web_known_name($flow_id)
{
    return 'ws_flow_known_' . (int) $flow_id;
}

/**
 * Writes the mark, '' to remove it, and lets go of the values this request
 * read before.
 *
 * @param int    $flow_id
 * @param string $mark owed | kept | ''
 * @return bool
 */
function ws_flow_web_known_save($flow_id, $mark)
{
    $saved = pg_config_text_save(ws_flow_web_known_name($flow_id), $mark);

    ws_flow_web_known_forget($flow_id);

    return $saved;
}

/**
 * Lets go of the mark and the secret read earlier in this request
 * (pg_config_text() reads each once).
 *
 * @param int $flow_id
 */
function ws_flow_web_known_forget($flow_id)
{
    $kept = &pg_config_texts_kept();

    unset($kept[ws_flow_web_known_name($flow_id)], $kept[ws_flow_web_secret_name($flow_id)]);
}

/**
 * The flow was taken over: the address it has is one its owner before could
 * read. A flow with no address owes no answer.
 *
 * @param int $flow_id
 */
function ws_flow_web_known_taken($flow_id)
{
    if (pg_config_text(ws_flow_web_secret_name($flow_id)) !== '') {
        ws_flow_web_known_save($flow_id, 'owed');
    }
}

/**
 * Does an owner before know the address the flow has now?
 *
 * @param array $flow
 * @return string '' no | owed (the answer is still to be given) | kept
 */
function ws_flow_web_known($flow)
{
    $mark = pg_config_text(ws_flow_web_known_name((int) $flow['id']));

    return (in_array($mark, array('owed', 'kept'), true) && (ws_flow_web_secret((int) $flow['id']) !== '')) ? $mark : '';
}

/**
 * Is the answer asked before this graph goes live? Only while it is owed,
 * and only where the graph starts by the address. Pure.
 *
 * @param string     $known ws_flow_web_known()
 * @param array|null $graph
 * @return bool
 */
function ws_flow_web_asks($known, $graph)
{
    $trigger = (($known === 'owed') && is_array($graph)) ? ws_flow_trigger_node($graph) : null;

    return is_array($trigger) && ((string) $trigger['kind'] === 'web');
}

/**
 * Whether the graph may go live with the answer given. An answer nobody
 * asks for is passed over, so that a publish sent twice does not renew the
 * address twice.
 *
 * @param array $flow
 * @param array $graph
 * @param mixed $answer renew | keep
 * @return array ok, error, status, field
 */
function ws_flow_web_answer_check($flow, $graph, $answer)
{
    if (!ws_flow_web_asks(ws_flow_web_known($flow), $graph)) {
        return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
    }

    if (!in_array($answer, array('renew', 'keep'), true)) {
        return ws_flow_refusal(lang('The owner before knew this flow\'s web address. Say whether it is renewed or kept, and the flow goes live.'), 422, 'web_address');
    }

    return ($answer === 'renew') ? ws_flow_web_renew_check() : array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}

/**
 * Carries the answer out, before the flow goes live: the old address never
 * starts the new owner's flow when it is to be renewed. One request takes
 * the question, so two sent together do not renew twice. One Site Log line.
 *
 * @param array $viewer
 * @param array $flow
 * @param array $graph
 * @param mixed $answer renew | keep, checked by ws_flow_web_answer_check()
 * @return array ok, error, status, field
 */
function ws_flow_web_answer_write($viewer, $flow, $graph, $answer)
{
    if (!ws_flow_web_asks(ws_flow_web_known($flow), $graph)) {
        return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
    }

    $flow_id = (int) $flow['id'];
    $taken = pg_config_text_claim(ws_flow_web_known_name($flow_id), 'owed', 'kept');

    ws_flow_web_known_forget($flow_id);

    if (!$taken) {
        return ws_flow_refusal(lang('This flow was changed meanwhile, on another screen or device. Load it again.'), 409, 'web_address');
    }

    if ($answer === 'renew') {
        $renewed = ws_flow_web_renew_write($flow_id);

        if (!$renewed['ok']) {
            ws_flow_web_known_save($flow_id, 'owed');

            return $renewed;
        }
    }

    log_activity(($answer === 'renew')
        ? lang(array('string' => 'workspace flow ({var:1}): the web address its owner before knew was renewed', 'vars' => $flow['name']))
        : lang(array('string' => 'workspace flow ({var:1}): the web address its owner before knew was kept', 'vars' => $flow['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}
