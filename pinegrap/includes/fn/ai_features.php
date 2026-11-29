<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which assistant answers the AI features that answer inside a click: every
 * feature belongs to one group, and the site gives each group to Pinegrap AI
 * or to one of its model assistants. The choice is one JSON text in
 * config_text ('ai_feature_assistants'): the key 'all' or a group key to
 * 'ai' or 'model:<id>'; a key not stored follows 'all', which is Pinegrap AI
 * until changed.
 *
 * A call runs under the chosen model assistant by holding its row in
 * ws_model_running() for the call, the way the Workspace queue's loop does;
 * everything the loop relies on (pg_ai_state(), ws_ai_config(),
 * ws_ai_http(), ws_ai_response_problem()) then reads the assistant. A chosen
 * assistant that is gone or cannot answer fails the call with its own
 * sentence: the words never go to another service instead.
 *
 * Memory: docs/memory/workspace/ai-feature-groups.md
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
 * The groups of AI features, in the order the settings row lists them. A
 * later feature takes one of these or adds its group here.
 *
 * @return array key => array('label' => string, 'covers' => string)
 */
function pg_ai_feature_groups()
{
    return array(
        'build'     => array('label' => lang('Sites and pages from a description'), 'covers' => lang('The plan of pages of a new design, the Sketch tool and "Sort it for me".')),
        'write'     => array('label' => lang('Write with AI'), 'covers' => lang('Texts of products, pages and forms, and the rewrite of a message.')),
        'translate' => array('label' => lang('Translation'), 'covers' => lang('The AI translation of the site\'s content.')),
        'mail'      => array('label' => lang('Incoming e-mail'), 'covers' => lang('The suggestion and the reply draft on a new e-mail conversation.')),
        'workspace' => array('label' => lang('Workspace drafts and summaries'), 'covers' => lang('Status drafts, recaps, scheduled message drafts and texts written for many records.')),
        'flows'     => array('label' => lang('Flows'), 'covers' => lang('A flow from a description and the AI box of a flow.')),
    );
}

/**
 * A sent choice made fit to store: unknown keys and values are dropped, a
 * model assistant that is not one of the site's is dropped, and 'ai' under
 * 'all' is dropped, being the default. Pure.
 *
 * @param mixed $sent   key => 'ai' | 'model:<id>'
 * @param array $groups pg_ai_feature_groups() (its keys are read)
 * @param int[] $ids    the site's model assistants
 * @return array
 */
function pg_ai_feature_choice_clean($sent, $groups, $ids)
{
    $out = array();

    if (!is_array($sent)) {
        return $out;
    }

    $known = array_map('intval', (array) $ids);
    $keys = array_merge(array('all'), array_keys((array) $groups));

    foreach ($keys as $key) {
        if (!isset($sent[$key]) || !is_string($sent[$key])) {
            continue;
        }

        $value = $sent[$key];

        if ($value === 'ai') {
            if ($key !== 'all') {
                $out[$key] = 'ai';
            }

            continue;
        }

        if ((preg_match('/^model:([1-9][0-9]{0,9})$/', $value, $match) === 1) && in_array((int) $match[1], $known, true)) {
            $out[$key] = 'model:' . (int) $match[1];
        }
    }

    return $out;
}

/**
 * The value a group runs with: its own, else 'all''s, else 'ai'. Pure.
 *
 * @param mixed  $stored the decoded stored choice
 * @param string $group
 * @return string 'ai' | 'model:<id>'
 */
function pg_ai_feature_choice($stored, $group)
{
    $stored = is_array($stored) ? $stored : array();
    $valid = function ($value) {
        return is_string($value) && (($value === 'ai') || (preg_match('/^model:[1-9][0-9]{0,9}$/', $value) === 1));
    };

    if (($group !== 'all') && isset($stored[$group]) && $valid($stored[$group])) {
        return $stored[$group];
    }

    if (isset($stored['all']) && $valid($stored['all'])) {
        return $stored['all'];
    }

    return 'ai';
}

/**
 * The stored choice, decoded.
 *
 * @return array
 */
function pg_ai_feature_stored()
{
    $json = function_exists('pg_config_text') ? pg_config_text('ai_feature_assistants') : '';
    $stored = ($json !== '') ? json_decode($json, true) : null;

    return is_array($stored) ? $stored : array();
}

/**
 * Who a group is given to: Pinegrap AI, a model assistant with its row, or
 * an assistant chosen and since removed.
 *
 * @param string $group
 * @return array('kind' => 'ai'|'model'|'gone'|'off', 'id' => int, 'row' => array|null)
 */
function pg_ai_feature_assistant($group)
{
    $value = pg_ai_feature_choice(pg_ai_feature_stored(), (string) $group);

    if ($value === 'ai') {
        return array('kind' => 'ai', 'id' => 0, 'row' => null);
    }

    $id = (int) substr($value, 6);

    if (function_exists('pg_ai_write_boot')) {
        pg_ai_write_boot();
    }

    // Without the Workspace module no assistant is read: pg_ai_state()
    // refuses every group then, so 'off' only keeps the choice from reading
    // as removed.
    if (!function_exists('ws_model_agent_row')) {
        return array('kind' => 'off', 'id' => $id, 'row' => null);
    }

    $row = ws_model_agent_row($id);

    return $row ? array('kind' => 'model', 'id' => $id, 'row' => $row) : array('kind' => 'gone', 'id' => $id, 'row' => null);
}

/**
 * The sentence of a chosen assistant that no longer exists.
 *
 * @return string
 */
function pg_ai_feature_gone_sentence()
{
    return lang('The assistant chosen for these features no longer exists.');
}

/**
 * Holds the group's model assistant for a call. Inside an assistant's own
 * request (ws_model_running() already set) nothing changes: the call stays
 * that assistant's.
 *
 * @param string     $group
 * @param array|null $assistant pg_ai_feature_assistant()'s answer; read when null
 * @return array('set' => bool, 'error' => string) the token for pg_ai_feature_leave()
 */
function pg_ai_feature_enter($group, $assistant = null)
{
    $token = array('set' => false, 'error' => '');

    if (function_exists('ws_model_running') && ws_model_running()) {
        return $token;
    }

    $assistant = is_array($assistant) ? $assistant : pg_ai_feature_assistant($group);

    if ($assistant['kind'] === 'gone') {
        $token['error'] = pg_ai_feature_gone_sentence();
    } elseif (($assistant['kind'] === 'model') && function_exists('ws_model_running')) {
        ws_model_running($assistant['row']);
        $token['set'] = true;
    }

    return $token;
}

/**
 * Lets go of what pg_ai_feature_enter() held.
 *
 * @param array $token
 */
function pg_ai_feature_leave($token)
{
    if (!empty($token['set']) && function_exists('ws_model_running')) {
        ws_model_running(null);
    }
}

/**
 * Runs $call under the group's assistant and lets go after, also when it
 * throws. A gone assistant answers ok false with its sentence and $call is
 * not run.
 *
 * @param string     $group
 * @param callable   $call      () => array('ok', 'text', 'error')
 * @param array|null $assistant pg_ai_feature_assistant()'s answer; read when null
 * @return array
 */
function pg_ai_feature_run($group, $call, $assistant = null)
{
    $token = pg_ai_feature_enter($group, $assistant);

    if ($token['error'] !== '') {
        return array('ok' => false, 'text' => '', 'error' => $token['error']);
    }

    try {
        return $call();
    } finally {
        pg_ai_feature_leave($token);
    }
}

/**
 * Why the group cannot be asked now, '' when it can. Pinegrap AI: what
 * pg_ai_state() says. A model assistant: "{name} cannot answer right now."
 * with what it lacks, or its month's token limit. It reads no cached
 * readiness (ws_ai_ready()'s static).
 *
 * @param string $group
 * @return string
 */
function pg_ai_feature_problem($group)
{
    if (function_exists('pg_ai_write_boot')) {
        pg_ai_write_boot();
    }

    if (!function_exists('pg_ai_state')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
    }

    $running = function_exists('ws_model_running') ? ws_model_running() : null;
    $assistant = $running ? array('kind' => 'model', 'id' => (int) $running['id'], 'row' => $running) : pg_ai_feature_assistant($group);

    if ($assistant['kind'] === 'gone') {
        return pg_ai_feature_gone_sentence();
    }

    $token = pg_ai_feature_enter($group, $assistant);

    try {
        $state = pg_ai_state();
    } finally {
        pg_ai_feature_leave($token);
    }

    if (!$state['ready']) {
        $missing = (($assistant['kind'] === 'model') && function_exists('ws_model_agent_missing')) ? ws_model_agent_missing($assistant['row']) : '';

        return trim($state['reason'] . ' ' . $missing);
    }

    if (($assistant['kind'] === 'model') && function_exists('ws_agent_token_refusal')) {
        return ws_agent_token_refusal($assistant['row']);
    }

    return '';
}

/**
 * The name of who answers the group: "Pinegrap AI" or the assistant's name;
 * "The assistant" when it is gone or cannot be read.
 *
 * @param string $group
 * @return string
 */
function pg_ai_feature_name($group)
{
    $assistant = pg_ai_feature_assistant($group);

    if ($assistant['kind'] === 'model') {
        return (string) $assistant['row']['name'];
    }

    return ($assistant['kind'] === 'ai') ? 'Pinegrap AI' : lang('The assistant');
}
