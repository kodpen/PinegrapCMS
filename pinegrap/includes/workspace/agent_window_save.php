<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which agents a save of Site Settings › Assistants and agents
 * writes: the one whose own Save was pressed, and every other one something
 * was changed in before its drawer was shut. Each form carries a mark of what
 * it was drawn with, so an agent nobody touched is not written and what
 * somebody else changed meanwhile is kept. The checks and the write are the
 * drawer's own (agents_settings.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');

/**
 * What ws_agents_settings_form() draws in an agent's fields, by field, as a
 * browser posts it. Its secrets are never drawn (ws_agent_window_secrets()).
 *
 * @param array|null $agent ws_agent_shape(), null for a new agent
 * @return string[]
 */
function ws_agent_window_drawn($agent)
{
    $kind = $agent ? (string) $agent['kind'] : '';
    $drawn = array(
        'handle'     => $agent ? (string) $agent['handle'] : '',
        'name'       => $agent ? (string) $agent['name'] : '',
        'role'       => $agent ? (string) $agent['role'] : '',
        'duty'       => $agent ? (string) $agent['duty'] : '',
        'status'     => $agent ? (string) $agent['status'] : 'active',
        'wake_every' => $agent ? (string) $agent['wake_every'] : '0',
        'wake_note'  => $agent ? (string) $agent['wake_note'] : '',
        'hourly_max' => (string) ws_agent_hourly_max($agent),
    );

    if (!$agent) {
        $drawn['kind'] = 'app';
        $drawn['app_make'] = '1';
    }

    if (!$agent || ($kind === 'app')) {
        $size = $agent ? (int) $agent['context_size'] : 0;
        $drawn['app_id'] = $agent ? (string) $agent['app_id'] : '0';
        $drawn['context_size'] = ($size > 0) ? (string) $size : '';
        $drawn['door_kind'] = $agent ? (string) $agent['door_kind'] : 'poll';
        $drawn['door_url'] = $agent ? (string) $agent['door_url'] : '';
    }

    if (!$agent || ($kind === 'model')) {
        $providers = array_keys(ws_model_providers());
        $provider = $agent ? (string) $agent['provider'] : 'openai';
        // A service no longer offered leaves the list on its first choice.
        $drawn['provider'] = in_array($provider, $providers, true) ? $provider : (string) ($providers[0] ?? '');
        $drawn['base'] = $agent ? (string) $agent['door_url'] : '';
        $drawn['model'] = $agent ? (string) $agent['model'] : '';
        $drawn['token_limit'] = (string) ($agent ? ($agent['month']['limit'] ?? ws_agent_token_limit((int) $agent['id'])) : 0);
    }

    return $drawn;
}

/**
 * The sealed secrets of the agents, for their marks alone: a token somebody
 * else replaced meanwhile is seen by its cipher.
 *
 * @param int $id one agent's, 0 for every agent's
 * @return array[] key and door_secret by the agent's id
 */
function ws_agent_window_secrets($id = 0)
{
    $secrets = array();

    if (!ws_agents_ready()) {
        return $secrets;
    }

    foreach ((array) db_items("SELECT id, key_sealed, door_secret_sealed FROM ws_agents" . (((int) $id > 0) ? " WHERE id = '" . (int) $id . "'" : '')) as $row) {
        $secrets[(int) $row['id']] = array('key' => (string) $row['key_sealed'], 'door_secret' => (string) $row['door_secret_sealed']);
    }

    return $secrets;
}

/**
 * A field's value as the marks compare it: a short hash, so the page says
 * nothing it does not show already. Pure.
 *
 * @param string $field
 * @param mixed  $value
 * @return string
 */
function ws_agent_window_hash($field, $value)
{
    $text = ws_agent_duty_clean(is_scalar($value) ? (string) $value : '');

    if ($field === 'handle') {
        $text = mb_strtolower(ltrim($text, '@'));
    }

    return substr(sha1($text), 0, 12);
}

/**
 * The mark of a form: each field's hash. Pure.
 *
 * @param string[] $drawn ws_agent_window_drawn(), with the sealed secrets
 * @return string JSON
 */
function ws_agent_window_mark($drawn)
{
    $mark = array();

    foreach ($drawn as $field => $value) {
        $mark[$field] = ws_agent_window_hash($field, $value);
    }

    return (string) json_encode($mark);
}

/**
 * The mark as the form's hidden field. data-pg-mark: a refused save puts it
 * back with what was typed (pgSettingsRestore()).
 *
 * @param array|null $agent ws_agent_shape(), null for a new agent
 * @param string     $form  the settings form's id
 * @return string HTML
 */
function ws_agent_window_mark_html($agent, $form)
{
    static $secrets = null;

    if ($agent && ($secrets === null)) {
        $secrets = ws_agent_window_secrets();
    }

    $id = $agent ? (int) $agent['id'] : 0;
    $mark = ws_agent_window_mark(ws_agent_window_drawn($agent) + ($agent ? ($secrets[$id] ?? array()) : array()));

    return '<input type="hidden" name="ws_agent_was[' . $id . ']" value="' . h($mark) . '" form="' . h($form) . '" data-pg-mark>';
}

/**
 * A posted form laid over the agent as it is stored now: a field changed on
 * the form is taken as typed, every other one as stored. A door (its kind,
 * address and token) and a model (its service, address, key and name) mean
 * something only together: changed on both sides they clash, as one field
 * does. Pure.
 *
 * @param array    $source the agent's posted fields
 * @param string[] $was    its mark, field => hash; empty when none came
 * @param string[] $now    ws_agent_window_drawn() with the sealed secrets;
 *                         the mark's own fields count when the agent is gone
 * @return array own (the fields changed here), clash ('' or the field both
 *               changed), source (the fields to check and write)
 */
function ws_agent_window_merge($source, $was, $now)
{
    $source = is_array($source) ? $source : array();
    $units = array('door_kind' => 'door', 'door_url' => 'door', 'door_secret' => 'door', 'provider' => 'model', 'base' => 'model', 'model' => 'model', 'key' => 'model');
    $own = array();
    $moved = array();

    foreach ($now as $field => $stored) {
        $stored_hash = ws_agent_window_hash($field, $stored);

        if (isset($was[$field]) && ($was[$field] !== $stored_hash)) {
            $moved[$units[$field] ?? $field] = true;
        }

        if (($field === 'key') || ($field === 'door_secret')) {
            continue;
        }

        $posted_hash = (isset($source[$field]) && is_scalar($source[$field])) ? ws_agent_window_hash($field, $source[$field]) : null;

        if (($posted_hash === null) || (isset($was[$field]) && ($posted_hash === $was[$field]))) {
            $source[$field] = $stored;
        } elseif ($posted_hash !== $stored_hash) {
            $own[] = $field;
        }
    }

    $own = array_merge($own, ws_agent_window_typed_secrets($source));
    $clash = '';

    foreach ($own as $field) {
        if (isset($moved[$units[$field] ?? $field])) {
            $clash = $field;
            break;
        }
    }

    return array('own' => $own, 'clash' => $clash, 'source' => $source);
}

/**
 * The secrets a form gives anew or takes away. Pure.
 *
 * @param array $source
 * @return string[] key, door_secret
 */
function ws_agent_window_typed_secrets($source)
{
    $typed = array();

    foreach (array('key', 'door_secret') as $field) {
        $value = $source[$field] ?? '';

        if ((is_scalar($value) && (trim((string) $value) !== '')) || !empty($source[$field . '_clear'])) {
            $typed[] = $field;
        }
    }

    return $typed;
}

/**
 * The mark that came with an agent's form. Pure.
 *
 * @param array $post
 * @param int   $id
 * @return string[] field => hash, empty when none came or it cannot be read
 */
function ws_agent_window_was($post, $id)
{
    $was = is_array($post['ws_agent_was'] ?? null) ? ($post['ws_agent_was'][$id] ?? null) : null;
    $was = is_string($was) ? json_decode($was, true) : null;

    return is_array($was) ? array_filter($was, 'is_string') : array();
}

/**
 * The agents a save is about: the one whose Save was pressed, then every
 * other one whose form differs from its mark. An Add window with its kind
 * chosen and nothing written is a look at it. Pure.
 *
 * @param array    $post
 * @param int|null $pressed the agent whose Save was pressed, 0 for a new one
 * @param int|null $deleted the one whose Delete was pressed: it is not written
 * @return int[]
 */
function ws_agent_window_sent($post, $pressed, $deleted)
{
    $ids = ($pressed === null) ? array() : array((int) $pressed);

    foreach (is_array($post['ws_agent'] ?? null) ? $post['ws_agent'] : array() as $id => $source) {
        $was = ws_agent_window_was($post, $id);

        if (!$was || !is_array($source) || in_array((int) $id, $ids, true) || (($deleted !== null) && ((int) $id === (int) $deleted))) {
            continue;
        }

        $changed = ws_agent_window_typed_secrets($source);

        foreach ($was as $field => $hash) {
            if (isset($source[$field]) && ($field !== 'kind') && ($field !== 'key') && ($field !== 'door_secret') && (ws_agent_window_hash($field, $source[$field]) !== $hash)) {
                $changed[] = $field;
            }
        }

        if ($changed) {
            $ids[] = (int) $id;
        }
    }

    return $ids;
}

/**
 * Checks every agent a save is about before anything is written, each as its
 * own Save does (ws_agents_settings_check()).
 *
 * @param array    $viewer
 * @param array    $post
 * @param int|null $pressed
 * @param int|null $deleted
 * @return array agents (id => ws_agents_settings_check(), ok), refused (null
 *               or id, field, error)
 */
function ws_agent_window_check($viewer, $post, $pressed, $deleted)
{
    $agents = array();

    foreach (ws_agent_window_sent($post, $pressed, $deleted) as $id) {
        $source = is_array($post['ws_agent'] ?? null) ? ($post['ws_agent'][$id] ?? array()) : array();
        $current = (($id > 0) && ws_agents_ready() && ((int) $viewer['role'] === 0)) ? ws_agent($id) : null;

        if ($current) {
            $merged = ws_agent_window_merge($source, ws_agent_window_was($post, $id), ws_agent_window_drawn($current) + (ws_agent_window_secrets($id)[$id] ?? array()));

            // Changed elsewhere to the same meanwhile: nothing is left to write.
            if (!$merged['own'] && ($id !== $pressed)) {
                continue;
            }

            if ($merged['clash'] !== '') {
                return array('agents' => array(), 'refused' => array('id' => $id, 'field' => $merged['clash'],
                    'error' => lang('Somebody else changed this agent after the page was opened. Open the page again to read it, then add your change.')));
            }

            $source = $merged['source'];
        }

        $checked = ws_agents_settings_check($viewer, $id, ws_agents_settings_input($source));

        if (!$checked['ok']) {
            return array('agents' => array(), 'refused' => array('id' => $id, 'field' => ($checked['field'] !== '') ? $checked['field'] : 'handle', 'error' => $checked['error']));
        }

        $agents[$id] = $checked;
    }

    $double = ws_agent_window_double($agents);

    return array('agents' => $double ? array() : $agents, 'refused' => $double);
}

/**
 * Two agents of one save given the same handle or the same application: each
 * was checked against the stored ones alone. Pure but for lang().
 *
 * @param array[] $agents id => ws_agents_settings_check(), ok
 * @return array|null id, field, error of the second one
 */
function ws_agent_window_double($agents)
{
    $handles = array();
    $apps = array();

    foreach ($agents as $id => $checked) {
        $values = $checked['values'];
        $app = ((string) $values['kind'] === 'app') ? (int) $values['app_id'] : 0;

        if (in_array($values['handle'], $handles, true)) {
            return array('id' => $id, 'field' => 'handle', 'error' => lang('Another agent already has that handle. Choose another.'));
        }

        if (($app > 0) && in_array($app, $apps, true)) {
            return array('id' => $id, 'field' => 'app_id', 'error' => lang('Another agent already works through this application: give this agent its own application under System tools › Application Access.'));
        }

        $handles[] = $values['handle'];
        $apps[] = $app;
    }

    return null;
}
