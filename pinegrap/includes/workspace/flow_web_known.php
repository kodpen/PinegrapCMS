<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow's web address after the flow was taken over
 * (flow_takeover.php). The address carries a secret its owner before could
 * read (flow_web_start.php), so it is neither left in use nor renewed
 * without a word of the new owner: before a version with a web start goes
 * live, they answer once whether the address is renewed or kept. The outside
 * addresses its "Call a webhook" and "Check a web address" boxes call are
 * ones the owner before could read too: only the outside service can renew
 * them, so those boxes carry a line until the new owner publishes.
 *
 * One mark a flow says where that stands, a config_text row of words
 * (ws_flow_known_<flow id>): "owed" from the take-over on, "kept" once the
 * answer was to keep the web address, neither once it was renewed; "boxes"
 * from the take-over to the first publish. Never an address. The row goes
 * with the flow's deletion.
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
 * The mark's words with one part written anew: the web address's (owed |
 * kept | '') and whether the boxes still carry their line. Pure.
 *
 * @param string    $mark  the row as it is
 * @param string    $web   owed | kept | ''
 * @param bool|null $boxes null leaves it as it is
 * @return string
 */
function ws_flow_web_known_words($mark, $web, $boxes = null)
{
    $boxes = ($boxes === null) ? in_array('boxes', explode(' ', (string) $mark), true) : $boxes;

    return trim($web . ($boxes ? ' boxes' : ''));
}

/**
 * The web address's word of the mark. Pure.
 *
 * @param string $mark
 * @return string owed | kept | ''
 */
function ws_flow_web_known_web($mark)
{
    $web = array_intersect(array('owed', 'kept'), explode(' ', (string) $mark));

    return (string) reset($web);
}

/**
 * Writes the mark, '' to remove it, and lets go of the values this request
 * read before.
 *
 * @param int    $flow_id
 * @param string $mark ws_flow_web_known_words()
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
 * The flow was taken over: the addresses it has are ones its owner before
 * could read. A flow with none owes no answer and shows no line.
 *
 * @param int        $flow_id
 * @param array|null $graph the version published last
 */
function ws_flow_web_known_taken($flow_id, $graph = null)
{
    $mark = ws_flow_web_known_words('', (pg_config_text(ws_flow_web_secret_name($flow_id)) !== '') ? 'owed' : '', ws_flow_outside_addresses($graph) > 0);

    if ($mark !== '') {
        ws_flow_web_known_save($flow_id, $mark);
    }
}

/**
 * How many boxes of a graph call an address outside the site that a person
 * typed. Pure.
 *
 * @param array|null $graph
 * @return int
 */
function ws_flow_outside_addresses($graph)
{
    return count(array_filter((array) ($graph['nodes'] ?? array()), function ($node) {
        return in_array((string) $node['kind'], array('webhook', 'web_check'), true) && ((string) ($node['config']['url'] ?? '') !== '');
    }));
}

/**
 * Do the flow's boxes call outside addresses its owner before knew, and has
 * nobody published it since?
 *
 * @param int $flow_id
 * @return bool
 */
function ws_flow_outside_known($flow_id)
{
    return in_array('boxes', explode(' ', pg_config_text(ws_flow_web_known_name($flow_id))), true);
}

/**
 * The flow was published by whoever owns it now: its boxes carry no line
 * any more. What becomes of the web address stays as it was answered.
 *
 * @param int $flow_id
 */
function ws_flow_outside_known_published($flow_id)
{
    if (ws_flow_outside_known($flow_id)) {
        ws_flow_web_known_save($flow_id, ws_flow_web_known_web(pg_config_text(ws_flow_web_known_name($flow_id))));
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
    $web = ws_flow_web_known_web(pg_config_text(ws_flow_web_known_name((int) $flow['id'])));

    return (($web !== '') && (ws_flow_web_secret((int) $flow['id']) !== '')) ? $web : '';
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
    $mark = pg_config_text(ws_flow_web_known_name($flow_id));
    $taken = pg_config_text_claim(ws_flow_web_known_name($flow_id), $mark, ws_flow_web_known_words($mark, 'kept'));

    ws_flow_web_known_forget($flow_id);

    if (!$taken) {
        return ws_flow_refusal(lang('This flow was changed meanwhile, on another screen or device. Load it again.'), 409, 'web_address');
    }

    if ($answer === 'renew') {
        $renewed = ws_flow_web_renew_write($flow_id);

        if (!$renewed['ok']) {
            ws_flow_web_known_save($flow_id, $mark);

            return $renewed;
        }
    }

    log_activity(($answer === 'renew')
        ? lang(array('string' => 'workspace flow ({var:1}): the web address its owner before knew was renewed', 'vars' => $flow['name']))
        : lang(array('string' => 'workspace flow ({var:1}): the web address its owner before knew was kept', 'vars' => $flow['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '');
}
