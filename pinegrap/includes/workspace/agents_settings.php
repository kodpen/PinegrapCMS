<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the agents card of the Workspace settings: the agents of the
 * registry (includes/workspace/agents.php) with their door and schedule,
 * added, changed, paused and deleted by an administrator. Claude's row is
 * listed here too; its routine is written on the Claude card.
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
 * The applications an agent may work through: every one not revoked.
 *
 * @return array[] id, name, status
 */
function ws_agents_settings_apps()
{
    return (array) db_items("SELECT id, name, status FROM api_apps WHERE status <> 'revoked' ORDER BY name LIMIT 200");
}

/**
 * The applications an agent's form offers: those not revoked and, for an
 * application agent, its own one even when it was revoked or deleted since,
 * so its drawer shows what it has and a save that leaves it (a pause, a new
 * name) is not refused. Pure but for lang().
 *
 * @param array[]    $apps        ws_agents_settings_apps()
 * @param array|null $agent       ws_agent_shape(), null for a new agent
 * @param string     $stored_name the agent's application's name, '' once deleted
 * @return array id => label, 0 first
 */
function ws_agents_settings_app_options($apps, $agent, $stored_name = '')
{
    $options = array(0 => lang('Choose an application'));

    foreach ((array) $apps as $app) {
        $options[(int) $app['id']] = $app['name'] . (($app['status'] !== 'active') ? ' (' . lang('not active') . ')' : '');
    }

    $own = ($agent && ((string) ($agent['kind'] ?? '') === 'app')) ? (int) ($agent['app_id'] ?? 0) : 0;

    if (($own > 0) && !isset($options[$own])) {
        $options[$own] = (((string) $stored_name !== '') ? (string) $stored_name : '#' . $own) . ' (' . lang('not active') . ')';
    }

    return $options;
}

/**
 * The application ids an agent may be saved with: the offered ones and the
 * agent's own, kept though revoked. Pure.
 *
 * @param array[]    $apps    ws_agents_settings_apps()
 * @param array|null $current ws_agent_shape(), null for a new agent
 * @return int[]
 */
function ws_agents_settings_app_ids($apps, $current)
{
    $ids = array_map('intval', array_column((array) $apps, 'id'));
    $own = ($current && ((string) ($current['kind'] ?? '') === 'app')) ? (int) ($current['app_id'] ?? 0) : 0;

    if (($own > 0) && !in_array($own, $ids, true)) {
        $ids[] = $own;
    }

    return $ids;
}

/**
 * An agent form's values, each a scalar string: the Workspace Settings form
 * posts them as agent_<field>, the Site Settings dialog as
 * ws_agent[<id>][<field>]; each caller hands the fields over by their bare
 * name.
 *
 * @param array $source field => value
 * @return array kind, handle, name, role, app_id, provider, model, status,
 *               door_kind, door_url, base, wake_every, wake_note, key,
 *               key_clear, door_secret, door_secret_clear, token_limit,
 *               context_size
 */
function ws_agents_settings_input($source)
{
    $input = array();

    foreach (array('kind', 'handle', 'name', 'role', 'duty', 'app_id', 'provider', 'model', 'status', 'door_kind', 'door_url', 'base', 'wake_every', 'wake_note',
        'key', 'key_clear', 'door_secret', 'door_secret_clear', 'token_limit', 'context_size') as $field) {
        $value = is_array($source) ? ($source[$field] ?? null) : null;
        $input[$field] = is_scalar($value) ? (string) $value : '';
    }

    return $input;
}

/**
 * The Workspace Settings form's agent_<field> names, read as bare names.
 *
 * @param array $post $_POST
 * @return array ws_agents_settings_input()
 */
function ws_agents_settings_old_input($post)
{
    $source = array();

    foreach ((array) $post as $name => $value) {
        if (strpos((string) $name, 'agent_') === 0) {
            $source[substr((string) $name, 6)] = $value;
        }
    }

    return ws_agents_settings_input($source);
}

/**
 * Checks an agent's form before anything is written: the registry's rules
 * (ws_agent_save_check()), the secrets sealed, a model's key and its
 * monthly token limit, an application agent's context window size.
 * Administrators only.
 *
 * @param array $viewer
 * @param int   $id    0 for a new agent
 * @param array $input ws_agents_settings_input()
 * @return array ok, error (a sentence), field (the form's field), and what
 *               ws_agents_settings_write() needs: current, values, key, door, token_limit,
 *               context_size
 */
function ws_agents_settings_check($viewer, $id, $input)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };

    if (!ws_agents_ready() || ((int) $viewer['role'] !== 0)) {
        return $fail(lang('Only an administrator can change the agents.'));
    }

    $id = (int) $id;
    $current = ($id > 0) ? ws_agent($id) : null;

    if (($id > 0) && !$current) {
        return $fail(lang('That agent could not be found.'));
    }

    $taken = ws_agent_handles($id);

    foreach (ws_mcp_servers() as $server) {
        $taken[] = mb_strtolower((string) $server['alias']);
    }

    $user_names = array();

    foreach ((array) db_items("SELECT user_username FROM user") as $row) {
        $user_names[] = (string) $row['user_username'];
    }

    $fields = $input;

    // A model agent's address has its own field, apart from a push door's.
    if ((string) ($current ? $current['kind'] : $input['kind']) === 'model') {
        $fields['door_url'] = $input['base'];
    }

    $agent_apps = (array) db_items("SELECT id, kind, app_id FROM ws_agents WHERE kind = 'app'");
    $check = ws_agent_save_check($fields, $current, $taken, $user_names, ws_agents_settings_app_ids(ws_agents_settings_apps(), $current), ws_agent_apps_taken($agent_apps, $id));

    if (!$check['ok']) {
        $field = (string) $check['field'];

        return $fail($check['error'], (($field === 'door_url') && ($check['values']['kind'] === 'model')) ? 'base' : $field);
    }

    // Secrets are written, never shown: left empty, the stored one stays.
    $secret = function ($field) use ($input) {
        $plain = trim($input[$field]);

        if ($plain === '') {
            return ($input[$field . '_clear'] === '' || $input[$field . '_clear'] === '0') ? null : '';
        }

        $sealed = ws_agent_seal($plain);

        return ($sealed === '') ? false : $sealed;
    };
    $key = ($check['values']['kind'] === 'model') ? $secret('key') : null;
    $door = (($check['values']['kind'] === 'app') && ($check['values']['door_kind'] === 'push')) ? $secret('door_secret') : null;

    if (($key === false) || ($door === false)) {
        return $fail(lang('The token cannot be stored: encryption is not available on this site.'), ($key === false) ? 'key' : 'door_secret');
    }

    $providers = ws_model_providers();

    // A provider with a connection takes no key on the form: a typed one is
    // not stored, only the box that gives up the assistant's own key counts.
    // A key kept for another provider is dropped with a provider change.
    $connected = ($check['values']['kind'] === 'model') && function_exists('pg_ai_connection_known') && pg_ai_connection_known($check['values']['provider']);

    if (($check['values']['kind'] === 'model') && function_exists('pg_ai_connection_agent_key')) {
        $key = pg_ai_connection_agent_key($current, $check['values']['provider'], $key);
    }

    // Without a key of its own an assistant uses its provider's connection.
    if (($check['values']['kind'] === 'model') && $providers[$check['values']['provider']]['key']
        && (($key === '') || (($key === null) && !($current && $current['key_set'])))
        && !($connected && pg_ai_connection_ready($check['values']['provider']))) {
        return $connected
            ? $fail(lang(array('string' => 'Connect {var:1} in Connections first.', 'vars' => ws_model_provider_name($check['values']['provider']))), 'provider')
            : $fail(lang('Paste the service\'s API key.'), 'key');
    }

    // The monthly token limit belongs to a model assistant alone.
    $token_limit = ($check['values']['kind'] === 'model') ? ws_agent_token_limit_check($input['token_limit']) : null;

    if ($token_limit && !$token_limit['ok']) {
        return $fail($token_limit['error'], 'token_limit');
    }

    // The context window's size belongs to an application agent alone.
    $context_size = ($check['values']['kind'] === 'app') ? ws_agent_context_size_check($input['context_size']) : null;

    if ($context_size && !$context_size['ok']) {
        return $fail($context_size['error'], 'context_size');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'current' => $current, 'values' => $check['values'], 'key' => $key, 'door' => $door, 'token_limit' => $token_limit, 'context_size' => $context_size);
}

/**
 * Writes an agent ws_agents_settings_check() passed, with its Site Log line.
 *
 * @param array $viewer
 * @param array $checked ws_agents_settings_check(), ok
 * @return int the agent's id
 */
function ws_agents_settings_write($viewer, $checked)
{
    $saved_id = (int) ws_agent_save($viewer, $checked['values'], $checked['current'], $checked['key'], $checked['door']);

    if ($checked['token_limit'] && ($saved_id > 0)) {
        ws_agent_token_limit_save($saved_id, $checked['token_limit']['value']);
    }

    if (!empty($checked['context_size']) && ($saved_id > 0)) {
        ws_agent_context_size_save($saved_id, $checked['context_size']['value']);
    }

    log_activity(lang(array('string' => 'the agent @{var:1} was saved', 'vars' => $checked['values']['handle'])), $_SESSION['sessionusername'] ?? '');

    return $saved_id;
}

/**
 * Deletes or tries an agent: a model agent's Try asks its model for one
 * short answer (model_agents.php).
 *
 * @param array    $viewer
 * @param string   $action   agent_delete | agent_test
 * @param int      $id
 * @param liveform $liveform
 * @param callable $refuse   takes a refusal's sentence
 */
function ws_agents_settings_act($viewer, $action, $id, $liveform, $refuse)
{
    if (!ws_agents_ready() || ((int) $viewer['role'] !== 0)) {
        $refuse(lang('Only an administrator can change the agents.'));
        return;
    }

    $current = ((int) $id > 0) ? ws_agent((int) $id) : null;

    if (!$current) {
        $refuse(lang('That agent could not be found.'));
        return;
    }

    if ($action === 'agent_delete') {
        // Claude's row is never deleted here: its card switches it off.
        if ($current['kind'] === 'claude') {
            $refuse(lang('Claude is switched off on its own card, not deleted.'));
            return;
        }

        ws_agents_settings_close_requests($current);

        if (ws_agent_delete($current)) {
            log_activity(lang(array('string' => 'the agent @{var:1} was deleted', 'vars' => $current['handle'])), $_SESSION['sessionusername'] ?? '');
            $liveform->add_notice(lang('The agent was deleted.'));
        }

        return;
    }

    if ($current['kind'] === 'model') {
        $result = ws_model_agent_test($current['id']);
        $result['ok'] ? $liveform->add_notice(h($result['message'])) : $refuse(h($result['message']));
    }
}

/**
 * Cancels a deleted agent's open requests: nobody would take them, and
 * until the daily sweep they stood "waiting" under their messages and held
 * a flow's agent box waiting on them.
 *
 * @param array $agent ws_agent_shape()
 * @return int how many were cancelled
 */
function ws_agents_settings_close_requests($agent)
{
    $keys = function_exists('ws_agent_activity_keys') ? ws_agent_activity_keys($agent) : array();

    if (empty($keys)) {
        return 0;
    }

    $count = 0;
    $rows = db_items("SELECT id, message_id FROM ws_ai_requests WHERE agent IN ('" . implode("', '", array_map('e', $keys)) . "')
        AND status IN ('queued', 'sent', 'running') LIMIT 500");

    foreach ((array) $rows as $row) {
        if (!ws_agent_request_cancel((int) $row['id'], lang('The agent was deleted.'))) {
            continue;
        }

        $count++;

        // The line under the message is drawn again without the request.
        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }
    }

    return $count;
}

/**
 * Saves, deletes or tries an agent from the Workspace Settings card.
 * Administrators only.
 *
 * @param array    $viewer
 * @param string   $action agent_save | agent_delete | agent_test
 * @param liveform $liveform
 */
function ws_agents_settings_post($viewer, $action, $liveform)
{
    $id = (int) ($_POST['agent_id'] ?? 0);

    if ($action !== 'agent_save') {
        // A new agent's form has nothing to delete or try.
        if ($id > 0) {
            ws_agents_settings_act($viewer, $action, $id, $liveform, function ($sentence) use ($liveform) {
                $liveform->add_error($sentence);
            });
        }

        return;
    }

    $checked = ws_agents_settings_check($viewer, $id, ws_agents_settings_old_input($_POST));

    if (!$checked['ok']) {
        $liveform->add_error(h($checked['error']));
        return;
    }

    ws_agents_settings_write($viewer, $checked);
    $liveform->add_notice(lang('The agent was saved.'));
}

/**
 * One agent's form: a new agent's when $agent is null. Kind comes first and
 * the form shows only that kind's fields (an application's handle, name,
 * application and door, the push address and token only for a push door; a
 * model's handle, name, provider, model and key, the address only for a
 * provider without one of its own); status, the wake interval and note and
 * the monthly token limit sit under a closed Advanced part.
 *
 * On Workspace Settings it is a form of its own; in the Site Settings
 * dialog ($form, the settings form's id) its fields are named
 * ws_agent[<id>][<field>] and join that form by its id, with named submit
 * buttons ws_agent_save, ws_agent_test and ws_agent_delete (value: the id).
 *
 * @param string      $self_url
 * @param array|null  $agent ws_agent_shape()
 * @param array[]     $apps
 * @param bool        $admin
 * @param string|null $form
 * @return string
 */
function ws_agents_settings_form($self_url, $agent, $apps, $admin, $form = null)
{
    $id = $agent ? (int) $agent['id'] : 0;
    $p = 'ws-agent-' . $id . '-';
    $claude = $agent && ($agent['kind'] === 'claude');
    $kind = $agent ? $agent['kind'] : 'app';
    $dialog = ($form !== null);
    $disabled = ($admin ? '' : ' disabled') . ($dialog ? ' form="' . h($form) . '"' : '');
    $name = function ($field) use ($dialog, $id) {
        return $dialog ? 'ws_agent[' . $id . '][' . $field . ']' : 'agent_' . $field;
    };
    $value = function ($field, $default = '') use ($agent) {
        return h((string) ($agent ? $agent[$field] : $default));
    };
    $select = function ($field, $options, $chosen, $extra = '') use ($p, $disabled, $name) {
        $out = '<select class="pg-input pg-input-sm" name="' . h($name($field)) . '" id="' . $p . $field . '" data-ws-agent-field="' . $field . '"' . $disabled . $extra . '>';

        foreach ($options as $key => $label) {
            $out .= '<option value="' . h((string) $key) . '"' . (((string) $key === (string) $chosen) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        return $out . '</select>';
    };
    // $when: field=value[|value] of the field it hangs on; hidden while that
    // field holds another value.
    $field = function ($field, $label, $control, $help = '', $when = '', $shown = true) use ($p) {
        // The help is the field's description (the look's field recipe).
        if ($help !== '') {
            $control = preg_replace('~ id="' . preg_quote($p . $field, '~') . '"~', '$0 aria-describedby="' . $p . $field . '-help"', $control, 1);
        }

        return '<div class="md:col-6' . ($shown ? '' : ' d-none') . '"' . (($when !== '') ? ' data-ws-agent-when="' . h($when) . '"' : '') . '><label class="pg-field-label" for="' . $p . $field . '">' . h($label) . '</label>' . $control
            . (($help !== '') ? '<div class="pg-field-help" id="' . $p . $field . '-help">' . h($help) . '</div>' : '') . '</div>';
    };
    $input = function ($field, $current, $extra = '') use ($p, $disabled, $name) {
        return '<input class="pg-input pg-input-sm" name="' . h($name($field)) . '" id="' . $p . $field . '" value="' . $current . '"' . $extra . $disabled . '>';
    };
    $secret = function ($field, $set) use ($p, $disabled, $name) {
        return '<input class="pg-input pg-input-sm font-monospace" type="password" name="' . h($name($field)) . '" id="' . $p . $field . '" autocomplete="new-password" placeholder="'
            . h($set ? lang('Stored. Type a new one to replace it.') : '') . '"' . $disabled . '>'
            . ($set ? '<label class="ws-agset-check pg-text-2" for="' . $p . $field . '-clear"><input class="pg-checkbox" type="checkbox" name="' . h($name($field . '_clear')) . '" value="1" id="' . $p . $field . '-clear"' . $disabled . '><span>' . h(lang('Remove the stored one')) . '</span></label>' : '');
    };

    // The door as two described choices: what each is for, not how it works.
    $doors = function ($chosen, $when) use ($p, $disabled, $name) {
        $choices = array(
            'poll' => array(lang('Poll: it waits on its queue'), lang('For a session that stays open, a cloud session too: it reads its requests itself.')),
            'push' => array(lang('Push: the site knocks at an address'), lang('For an agent with an address the site can reach: a routine starts a new run on each knock, a receiver on the agent\'s own computer wakes its open session.')),
        );
        $out = '';

        foreach ($choices as $key => $words) {
            // A radio row with its line, as "Agents in this channel" asks its questions.
            $out .= '<label class="ws-cha-choice" for="' . $p . 'door_kind-' . $key . '"><input class="ws-cha-radio" type="radio" name="' . h($name('door_kind')) . '" value="' . $key . '" id="' . $p . 'door_kind-' . $key . '" data-ws-agent-field="door_kind"'
                . (($key === (string) $chosen) ? ' checked' : '') . $disabled . '>'
                . '<span class="ws-cha-choice-text"><span class="ws-cha-choice-title">' . h($words[0]) . '</span><span class="pg-text-meta">' . h($words[1]) . '</span></span></label>';
        }

        return '<div class="col-12"' . (($when !== '') ? ' data-ws-agent-when="' . h($when) . '"' : '') . '><fieldset class="ws-cha-choices"><legend class="pg-field-label">' . h(lang('Door')) . '</legend>' . $out . '</fieldset></div>';
    };

    $own_app = ($agent && ($agent['kind'] === 'app')) ? (int) $agent['app_id'] : 0;
    $own_missing = ($own_app > 0) && !in_array($own_app, array_map('intval', array_column((array) $apps, 'id')), true);
    $app_options = ws_agents_settings_app_options($apps, $agent, $own_missing ? (string) db_value("SELECT name FROM api_apps WHERE id = '" . $own_app . "'") : '');

    $rows = '';
    $advanced = '';

    // A new agent's kind is chosen first; an agent's kind never changes.
    $when_kind = function ($of) use ($agent) {
        return $agent ? '' : 'kind=' . $of;
    };

    if (!$agent) {
        $rows .= $field('kind', lang('Kind'), $select('kind', array('app' => lang('Works through an application'), 'model' => lang('Runs on a model')), 'app'));
    }

    $rows .= $field('handle', lang('Handle (@name)'), $input('handle', $value('handle'), ' maxlength="32" autocomplete="off"' . ($claude ? ' readonly' : '')), lang('Called with @ in the channels: 2 to 32 small letters, digits, - or _.'));
    $rows .= $field('name', lang('Name'), $input('name', $value('name'), ' maxlength="100"'));

    // Shown once the upgrade has added the column; before, nothing would keep it.
    if (pg_schema_has('ws_agents', 'role')) {
        $rows .= $field('role', lang('Role'), $select('role', array('' => lang('No role')) + ws_agent_roles(), $agent ? $agent['role'] : ''), lang('A label: it gives no right and changes no wake rule.'));
    }

    // The same for the duty. Claude's routine has instructions of its own.
    if (!$claude && pg_schema_has('ws_agents', 'duty')) {
        $rows .= '<div class="col-12"><label class="pg-field-label" for="' . $p . 'duty">' . h(lang('Duty')) . '</label>'
            . '<textarea class="pg-input" name="' . h($name('duty')) . '" id="' . $p . 'duty" rows="4" maxlength="' . WS_AGENT_DUTY_MAX . '" aria-describedby="' . $p . 'duty-help"' . $disabled . '>' . $value('duty') . '</textarea>'
            . '<div class="pg-field-help" id="' . $p . 'duty-help">' . h(lang(array('string' => 'What the agent is there for, in your words, up to {var:1} characters. The agent card shows it to the channel\'s readers; an application agent also reads it in its instructions.', 'vars' => WS_AGENT_DUTY_MAX))) . '</div></div>';
    }

    // Who it is above, how it is reached under it.
    $who = $rows;
    $rows = '';

    if (!$claude && ($kind === 'app')) {
        $push = $agent && ($agent['door_kind'] === 'push');

        $rows .= $field('app_id', lang('Application'), $select('app_id', $app_options, $agent ? $agent['app_id'] : 0), lang('The application it reads and writes through, with that application\'s permissions.'), $when_kind('app'));

        // Typed by an administrator: a session cannot read its window's
        // size; empty while not entered, then no ring is drawn.
        if (ws_agent_context_size_ready()) {
            $size = $agent ? (int) ($agent['context_size'] ?? 0) : 0;
            $rows .= $field('context_size', lang('Context window (tokens)'), $input('context_size', ($size > 0) ? (string) $size : '', ' inputmode="numeric" maxlength="12" autocomplete="off" placeholder="250000"'),
                lang('The size of the model\'s context window. The agent reports the tokens it uses; the ring on its card fills from this size. Empty: only the used tokens are shown.'), $when_kind('app'));
        }
        $rows .= $doors($agent ? $agent['door_kind'] : 'poll', $when_kind('app'));
        // Shown while the address is a routine's (the script follows the typing).
        $routine = $agent && ws_claude_url_valid(trim((string) $agent['door_url']));
        $routine_help = '<div class="pg-field-help' . ($routine ? '' : ' d-none') . '" data-ws-agent-routine-help>'
            . h(lang('A routine\'s address: every knock starts a new run of that routine and never wakes a session that is already open. An agent that keeps one session open uses the poll door.')) . '</div>';
        $rows .= $field('door_url', lang('Push address'), $input('door_url', $value('door_url'), ' type="url" maxlength="500" placeholder="https://…"') . $routine_help, lang('A push carries only ids and the site\'s address, never the brief.'), 'door_kind=push', $push);
        $rows .= $field('door_secret', lang('Push token'), $secret('door_secret', $agent && $agent['door_secret_set']), '', 'door_kind=push', $push);
    }

    if ($kind === 'model' || !$agent) {
        $providers = array();
        $hints = array();
        $own_address = array();

        foreach (ws_model_providers() as $provider_id => $provider) {
            $providers[$provider_id] = ws_model_provider_name($provider_id);
            $hints[] = $providers[$provider_id] . ': ' . (!empty($provider['hint_lang']) ? lang($provider['model_hint']) : $provider['model_hint']);

            if ((string) $provider['base'] === '') {
                $own_address[] = $provider_id;
            }
        }

        $chosen = $agent ? $agent['provider'] : 'openai';
        $terms = ($agent && ws_model_provider_terms($chosen) !== '') ? lang(ws_model_provider_terms($chosen)) : lang('For an agent that runs on a model.');
        $shown = (bool) $agent;

        $rows .= $field('provider', lang('Provider'), $select('provider', $providers, $chosen), $terms, $when_kind('model'), $shown);
        $rows .= $field('model', lang('Model'), $input('model', $value('model'), ' maxlength="100"'), implode(' · ', $hints), $when_kind('model'), $shown);
        $rows .= $field('base', lang('Address'), $input('base', ($kind === 'model') ? $value('door_url') : '', ' type="url" maxlength="500" placeholder="https://your-resource.openai.azure.com/openai/v1"'), lang('Only for Azure OpenAI and a custom address: the chat API\'s address.'),
            'provider=' . implode('|', $own_address), in_array($chosen, $own_address, true));
        // A provider with a connection shows it instead of a key field; only
        // the others (a custom address) take a key on the form.
        $own_key = array();

        foreach (array_keys(ws_model_providers()) as $provider_id) {
            if (!function_exists('pg_ai_connection_known') || !pg_ai_connection_known($provider_id)) {
                $own_key[] = $provider_id;
                continue;
            }

            $own = ($agent && ($agent['provider'] === $provider_id) && $agent['key_set'])
                ? array('name' => $name('key_clear'), 'id' => $p . 'key-use-' . $provider_id, 'attrs' => $disabled)
                : null;
            $rows .= '<div class="col-12' . (($shown && ($chosen === $provider_id)) ? '' : ' d-none') . '" data-ws-agent-when="provider=' . h($provider_id) . '">'
                . pg_ai_connection_block_html($provider_id, ws_model_provider_name($provider_id), pg_ai_connection_ready($provider_id), $own, 'pgset-ws-agents') . '</div>';
        }

        if ($own_key) {
            $rows .= $field('key', lang('Provider key'), $secret('key', $agent && $agent['key_set']), '', 'provider=' . implode('|', $own_key), $shown && in_array($chosen, $own_key, true));
        }

        if (ws_agent_token_limit_ready()) {
            $limit = $agent ? ws_agent_token_limit((int) $agent['id']) : 0;
            $advanced .= $field('token_limit', lang('Monthly token limit'), $input('token_limit', (string) $limit, ' type="number" min="0" max="4294967295" step="1"'), lang('Tokens in and out in a calendar month; once reached, its requests fail until the next month. 0: no limit.'), $when_kind('model'), $shown);
        }
    }

    $advanced = $field('status', lang('Status'), $select('status', array('active' => lang('Active'), 'paused' => lang('Paused'), 'off' => lang('Off')), $agent ? $agent['status'] : 'active'))
        . $field('wake_every', lang('Wake it every (minutes)'), $input('wake_every', $value('wake_every', '0'), ' type="number" min="0" max="1440"'), lang('0: only when it is called.'))
        . $field('wake_note', lang('Wake note'), $input('wake_note', $value('wake_note'), ' maxlength="250"'))
        . $advanced;

    // In a section of its own each: who it is, how it is reached, Advanced
    // closed. The dialog's buttons stand in the drawer's foot
    // (ws_agents_settings_buttons()); the old screen's under the form.
    $section = function ($label, $inside) {
        return '<section class="ws-agset-section"><h4 class="pg-group-label">' . h($label) . '</h4><div class="row g-4">' . $inside . '</div></section>';
    };
    $body = '
            ' . ($claude ? '<p class="pg-field-help mt-0">' . h(lang('Claude\'s routine, its address and token, is set on the Claude card.')) . '</p>' : '') . '
            ' . $section(lang('Who it is'), $who) . (($rows !== '') ? $section(lang('How it is reached'), $rows) : '') . '
            <details class="ws-agset-section ws-agset-advanced">
                <summary class="pg-group-label">' . h(lang('Advanced')) . '</summary>
                <div class="row g-4 mt-1">' . $advanced . '</div>
            </details>
            ' . (($admin && !$dialog) ? '<div class="d-flex gap-3 mt-5">' . ws_agents_settings_buttons($agent, $admin) . '</div>' : '');

    if ($dialog) {
        return '<div class="ws-agent-form">' . $body . '</div>';
    }

    return '
        <form method="post" action="' . h($self_url) . '#ws-agents" class="ws-agent-form mt-3">
            ' . get_token_field() . '
            <input type="hidden" name="agent_id" value="' . $id . '">' . $body . '
        </form>';
}

/**
 * An agent form's buttons: Save (Add for a new agent), Try for a model
 * agent, Delete at the end. The old screen's form posts ws_action; in the
 * dialog ($form, the settings form's id) each is a named submit button of
 * the settings form carrying the agent's id (ws_agent_save, ws_agent_test,
 * ws_agent_delete), drawn in the drawer's foot.
 *
 * @param array|null  $agent ws_agent_shape()
 * @param bool        $admin
 * @param string|null $form
 * @return string HTML, empty for a viewer who cannot change agents
 */
function ws_agents_settings_buttons($agent, $admin, $form = null)
{
    if (!$admin) {
        return '';
    }

    $id = $agent ? (int) $agent['id'] : 0;
    $dialog = ($form !== null);
    $button = function ($action, $class, $label, $confirm = '') use ($dialog, $form, $id) {
        $ask = ($confirm !== '') ? ' onclick="return confirm(' . h(json_encode($confirm)) . ');"' : '';

        return $dialog
            ? '<button type="submit" name="ws_' . $action . '" value="' . $id . '" form="' . h($form) . '" class="' . $class . '"' . $ask . '>' . h($label) . '</button>'
            : '<button type="submit" name="ws_action" value="' . $action . '" class="' . $class . '"' . $ask . '>' . h($label) . '</button>';
    };

    return $button('agent_save', 'pg-button pg-button-fill pg-button-sm', $agent ? lang('Save') : lang('Add'))
        . (($agent && ($agent['kind'] === 'model')) ? $button('agent_test', 'pg-button pg-button-quiet pg-button-sm', lang('Try')) : '')
        . (($agent && ($agent['kind'] !== 'claude')) ? $button('agent_delete', 'pg-button pg-button-danger pg-button-sm ws-agset-delete', lang('Delete'), lang('Delete this agent? It leaves every channel it is in.')) : '');
}

/**
 * The script that shows an agent form's fields for the chosen kind, door and
 * provider (data-ws-agent-when="field=value|value"). Delegated to the
 * document: the dialog draws its forms again with every pane.
 *
 * @return string HTML
 */
function ws_agents_settings_script()
{
    return '
        <script>
        (function () {
            if (window.pgWsAgentFormBound) {
                return;
            }

            window.pgWsAgentFormBound = true;

            // A push address that is a routine\'s shows what a knock on it does.
            document.addEventListener(\'input\', function (event) {
                var url = (event.target.id && /-door_url$/.test(event.target.id)) ? event.target : null;
                var help = (url && url.parentNode) ? url.parentNode.querySelector(\'[data-ws-agent-routine-help]\') : null;

                if (help) {
                    help.classList.toggle(\'d-none\', !/^https:\/\/api\.anthropic\.com\/v1\/claude_code\/routines\/[A-Za-z0-9_-]{4,100}\/fire$/.test(url.value.trim()));
                }
            });

            document.addEventListener(\'change\', function (event) {
                var changed = event.target.closest ? event.target.closest(\'[data-ws-agent-field]\') : null;
                var box = changed ? changed.closest(\'.ws-agent-form\') : null;

                if (!box) {
                    return;
                }

                var values = {};

                box.querySelectorAll(\'[data-ws-agent-field]\').forEach(function (field) {
                    // A radio group (the door) gives the checked one\'s value.
                    if (field.type !== \'radio\' || field.checked) {
                        values[field.getAttribute(\'data-ws-agent-field\')] = field.value;
                    }
                });

                box.querySelectorAll(\'[data-ws-agent-when]\').forEach(function (part) {
                    var rule = part.getAttribute(\'data-ws-agent-when\').split(\'=\');

                    part.classList.toggle(\'d-none\', rule[1].split(\'|\').indexOf(values[rule[0]]) === -1);
                });

                // A push door\'s fields hang on the door, which hangs on the kind.
                if (values.kind === \'model\') {
                    box.querySelectorAll(\'[data-ws-agent-when^="door_kind="]\').forEach(function (part) {
                        part.classList.add(\'d-none\');
                    });
                } else if (values.kind === \'app\') {
                    box.querySelectorAll(\'[data-ws-agent-when^="provider="]\').forEach(function (part) {
                        part.classList.add(\'d-none\');
                    });
                }
            });
        })();
        </script>' . ws_claude_copy_script();
}

/**
 * One agent's line on the card: handle, name and role, door, last knock, schedule,
 * status, and an application agent's last report of its model and usage.
 *
 * @param array $agent ws_agent_shape()
 * @return string HTML, the inside of a summary or a row
 */
function ws_agents_settings_line_html($agent)
{
    $status = array('active' => lang('Active'), 'paused' => lang('Paused'), 'off' => lang('Off'));
    // Keys of their own: "Poll" is a vote and "Handle" a user name elsewhere.
    $door = ($agent['door_kind'] === 'push') ? lang('Push door') : lang('Poll door');
    $knock = ($agent['door_last_knock'] > 0) ? lang(array('string' => 'last {var:1}', 'vars' => date('d.m.Y H:i', $agent['door_last_knock']))) : '';
    $schedule = ($agent['wake_every'] > 0) ? ' · ' . h(lang(array('string' => 'every {var:1} min', 'vars' => $agent['wake_every']))) : '';
    $seen = ws_agent_seen_words($agent, time());
    $seen_html = ($seen['label'] !== '') ? ' · ' . h($seen['label']) : '';
    $report = function_exists('ws_agent_report_words') ? ws_agent_report_words($agent, time()) : array('text' => '', 'stale' => false);
    // The agent's own words, muted once a day old.
    $report_html = ($report['text'] !== '') ? '<span class="small w-100 fg-secondary' . ($report['stale'] ? ' opacity-50' : '') . '" title="' . h(lang('As the agent reported it; the site cannot check it.')) . '">' . h($report['text']) . '</span>' : '';
    $role = ws_agent_role_label($agent['role'] ?? '');
    $role_html = ($role !== '') ? ' <span class="badge badge-subtle theme-accent">' . h($role) . '</span>' : '';
    $not_seen = $seen['not_seen'] ? '<span class="badge badge-subtle theme-warning">' . h(lang('Not seen')) . '</span>' : '';

    return '
                    <span class="fw-semibold">@' . h($agent['handle']) . '</span>
                    <span class="ws-grow">' . h($agent['name']) . $role_html . '</span>
                    <span class="small fg-secondary">' . h($door) . (($knock !== '') ? ', ' . h($knock) : '') . $schedule . $seen_html . '</span>
                    ' . $not_seen . '
                    <span class="badge badge-subtle ' . (($agent['status'] === 'active') ? 'theme-success' : 'theme-secondary') . '">' . h($status[$agent['status']] ?? $agent['status']) . '</span>
                    ' . $report_html;
}

/**
 * An agent's picture on its row and in its drawer: its own picture over the
 * robot mark in a quiet tile of its colour, as "Agents in this channel"
 * draws it (workspace.js agentFace()); never a person's round face.
 *
 * @param array $agent ws_agent_shape()
 * @return string HTML
 */
function ws_agents_settings_face_html($agent)
{
    // workspace.js AVATAR_THEMES, by the agent's id.
    $themes = array('theme-primary', 'theme-info', 'theme-warning', 'theme-accent', 'theme-danger', 'theme-secondary', 'theme-success', 'theme-inverse');
    $avatar = ws_channel_agent_avatar_url($agent['avatar'] ?? '');
    $icon = ((string) ($agent['kind'] ?? '') === 'model') ? 'bi-stars' : 'bi-robot';

    return '<span class="avatar avatar-subtle ws-agent-face ws-agset-face ' . $themes[abs((int) ($agent['id'] ?? 0)) % 8] . '" aria-hidden="true"><i class="bi ' . $icon . '"></i>'
        . (($avatar !== '') ? '<img class="ws-agset-picture" src="' . h($avatar) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</span>';
}

/**
 * The state pill of an agent's row and drawer, in the words and tones of
 * "Agents in this channel" (ws_channel_agent_panel_state()): off or paused
 * first, then working or waiting on a request, else when it was last seen.
 * Pure but for lang().
 *
 * @param array $agent  ws_agent_shape()
 * @param array $counts ws_agent_request_counts() of every agent
 * @param int   $now
 * @return array state, words, tone (a pg-tone-* class), seen (ws_channel_member_agent()'s), counts (this agent's)
 */
function ws_agents_settings_state($agent, $counts, $now)
{
    $member = ws_channel_member_agent(array('agent' => $agent, 'wake_rule' => 'mention', 'wake_prefix' => ''), $now, (array) $counts);
    $mine = ((array) $counts)[ws_agent_request_value($agent)] ?? array();
    $mine += array('queued' => 0, 'working' => 0, 'answered' => 0, 'failed' => 0);
    $state = ws_channel_agent_panel_state((string) $agent['status'] === 'active', $member['seen_state'], $member['state'] ?? '');
    $tones = array('working' => 'pg-tone-blue', 'waiting' => 'pg-tone-amber', 'late' => 'pg-tone-amber', 'paused' => 'pg-tone-gray', 'on' => 'pg-tone-teal', 'ready' => 'pg-tone-teal', 'off' => 'pg-tone-gray');

    if ((string) $agent['status'] === 'off') {
        $words = lang('Off');
    } elseif ($state === 'paused') {
        $words = lang('Paused');
    } elseif ($state === 'working') {
        $words = lang('Working on a request');
    } elseif ($state === 'waiting') {
        $words = ($mine['queued'] > 1) ? str_replace('{1}', (string) (int) $mine['queued'], lang('{1} requests are waiting')) : lang('A request is waiting');
    } else {
        $words = ws_channel_agent_state_words($agent, ws_agent_seen_words($agent, $now), $member['seen']);
    }

    return array('state' => $state, 'words' => $words, 'tone' => $tones[$state] ?? 'pg-tone-gray', 'seen' => (string) $member['seen'], 'counts' => $mine);
}

/**
 * The one summary line of an agent's row: how it is reached (a door and its
 * last knock, or the model it runs on) and its wake interval. Pure but for
 * lang() and date().
 *
 * @param array $agent ws_agent_shape()
 * @return string
 */
function ws_agents_settings_summary($agent)
{
    $parts = array();

    if ((string) $agent['kind'] === 'model') {
        // Joined, not trimmed: trim()'s list is bytes, and the second byte of
        // "·" ends other letters too (Cyrillic "з").
        $parts[] = implode(' · ', array_filter(array(trim(ws_model_provider_name((string) $agent['provider'])), trim((string) $agent['model'])), 'strlen'));
    } else {
        // Keys of their own: "Poll" is a vote and "Handle" a user name elsewhere.
        $door = ($agent['door_kind'] === 'push') ? lang('Push door') : lang('Poll door');
        $parts[] = ((int) $agent['door_last_knock'] > 0) ? $door . ', ' . lang(array('string' => 'last {var:1}', 'vars' => date('d.m.Y H:i', (int) $agent['door_last_knock']))) : $door;
    }

    if ((int) $agent['wake_every'] > 0) {
        $parts[] = lang(array('string' => 'every {var:1} min', 'vars' => (int) $agent['wake_every']));
    }

    return implode(' · ', array_filter($parts, 'strlen'));
}

/**
 * One agent's row in the Site Settings dialog, by the recipe of "Agents in
 * this channel": picture, name, handle, role pill, state pill, one summary
 * line, a door's warnings under it, and Edit always at the row's end.
 *
 * @param array  $agent    ws_agent_shape()
 * @param array  $counts   ws_agent_request_counts() of every agent
 * @param int    $now
 * @param string $warnings HTML: the door's error and the double door
 * @param bool   $anchor   false for the copy in the drawer of every agent,
 *                         whose id stays the pane row's
 * @return string HTML
 */
function ws_agents_settings_row_html($agent, $counts, $now, $warnings = '', $anchor = true)
{
    $drawer = 'pgset-ws-agent-' . (int) $agent['id'];
    $state = ws_agents_settings_state($agent, $counts, $now);
    $role = ws_agent_role_label($agent['role'] ?? '');
    $summary = ws_agents_settings_summary($agent);

    return '
            <div class="ws-agset-row"' . ($anchor ? ' id="pgset-ws-agent-row-' . (int) $agent['id'] . '"' : '') . '>
                ' . ws_agents_settings_face_html($agent) . '
                <div class="ws-agset-main">
                    <div class="ws-agset-name">
                        <strong class="pg-list-row-title">' . h(($agent['name'] !== '') ? $agent['name'] : '@' . $agent['handle']) . '</strong>
                        <span class="pg-text-meta">@' . h($agent['handle']) . '</span>
                        ' . (($role !== '') ? '<span class="pg-pill pg-tone-violet">' . h($role) . '</span>' : '') . '
                    </div>
                    ' . (($summary !== '') ? '<div class="pg-text-meta ws-agset-summary">' . h($summary) . '</div>' : '') . '
                    ' . $warnings . '
                </div>
                <span class="pg-pill ws-agset-state ' . $state['tone'] . '"' . (($state['seen'] !== '') ? ' title="' . h($state['seen']) . '"' : '') . '>' . h($state['words']) . '</span>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm ws-agset-edit" data-bs-toggle="drawer" data-bs-target="#' . $drawer . '" aria-controls="' . $drawer . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), '@' . $agent['handle'])))) . '"><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
            </div>';
}

/**
 * What an agent's drawer tells first, in the agent card's boxes (PF2): its
 * state, the requests waiting for it, when it was last seen, today's
 * answers, the model and each usage window as the agent reported them.
 *
 * @param array $agent  ws_agent_shape()
 * @param array $counts ws_agent_request_counts() of every agent
 * @param int   $now
 * @return string HTML
 */
function ws_agents_settings_facts_html($agent, $counts, $now)
{
    $state = ws_agents_settings_state($agent, $counts, $now);
    $mine = $state['counts'];
    $row = function ($key, $value_html, $class = '') {
        return '<div class="ws-agent-card-row' . $class . '"><span class="ws-agent-card-key">' . h($key) . '</span><span class="ws-agent-card-value">' . $value_html . '</span></div>';
    };
    $rows = $row(lang('State now'), '<span class="pg-pill ' . $state['tone'] . '">' . h($state['words']) . '</span>')
        . $row(lang('Waiting for it'), h(lang(array('string' => '{var:1} requests', 'vars' => (int) $mine['queued']))), ' pg-tabular');

    if ($state['seen'] !== '') {
        $rows .= $row(lang('Last seen'), h($state['seen']));
    }

    $rows .= $row(lang('Today'), h(lang(array('string' => '{var:1} answered · {var:2} failed', 'vars' => array((int) $mine['answered'], (int) $mine['failed'])))), ' pg-tabular');

    $report_at = (int) ($agent['report_at'] ?? 0);
    $reported = ((string) $agent['kind'] === 'app') && ($report_at > 0);
    $model = ((string) $agent['kind'] === 'model') ? (string) $agent['model'] : ($reported ? (string) ($agent['report_model'] ?? '') : '');

    if ($model !== '') {
        $rows .= $row(lang('Model'), h($model));
    }

    $box = '<div class="ws-agent-card-box">' . $rows . '</div>';

    if (!$reported) {
        return $box;
    }

    // The windows as the agent reported them, muted once a day old.
    $windows = '';

    foreach (ws_agent_card_windows(ws_agent_report_windows($agent['report_usage'] ?? ''), $now) as $window) {
        $percent = max(0, min(100, (int) $window['percent']));
        $windows .= '<div class="ws-agent-card-window' . ($window['high'] ? ' is-high' : '') . '"' . ($window['high'] ? ' title="' . h(lang('This window is at 90% or more of its limit.')) . '"' : '') . '>'
            . $row($window['label'], '<span class="pg-tabular">' . $percent . '%</span><span class="pg-text-meta">' . h($window['resets']) . '</span>')
            . '<div class="ws-agent-card-bar" role="progressbar" aria-label="' . h($window['label']) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '"><span style="width: ' . $percent . '%"></span></div></div>';
    }

    $stale = (($now - $report_at) >= WS_AGENT_REPORT_STALE_AFTER);

    return $box . (($windows !== '') ? '<div class="ws-agent-card-box' . ($stale ? ' is-stale' : '') . '">' . $windows . '</div>' : '')
        . '<p class="pg-field-help mb-0">' . h(lang(array('string' => 'As the agent reported it {var:1}; the site cannot check it.', 'vars' => ws_seen_ago_words($report_at, $now)))) . '</p>';
}

/**
 * The agents card.
 *
 * In the Site Settings dialog ($form, the settings form's id) each agent is
 * a line with an Edit button; its activity and its form open in a drawer
 * (ws_settings_agent_drawer()), as does Add an agent.
 *
 * @param string      $self_url
 * @param array       $viewer
 * @param string|null $form
 * @param string|null $all  set to every agent's row for the drawer "Show
 *                          all N" opens, '' while all fit
 * @return string
 */
function ws_agents_settings_card($self_url, $viewer, $form = null, &$all = null)
{
    $all = '';

    if (!ws_agents_ready()) {
        return '';
    }

    $admin = ((int) $viewer['role'] === 0);
    $apps = ws_agents_settings_apps();
    $list = '';
    $agents = ws_agents_list();
    $counts = function_exists('ws_agent_activity_read_counts') ? ws_agent_activity_read_counts($agents) : array();
    $now = time();
    // The dialog's rows tell each agent's state as the channels do (PF2).
    $requests = ($form !== null) ? ws_agent_request_counts($agents, $now) : array();
    $intro = ws_assistants_help_html('ws-agents');
    // The dialog's rows, their copies for the drawer of every agent, and
    // whether each needs something.
    $rows = array();
    $copies = array();
    $asks = array();

    foreach ($agents as $agent) {
        $door_error = ws_agent_door_error_shown($agent);
        $error = ($door_error !== '') ? '<div class="small fg-danger">' . h($door_error) . '</div>' : '';
        $error .= ws_agent_door_double($agent) ? '<div class="small fg-danger" data-ws-agent-door-double>' . h(ws_agent_door_double_words()) . '</div>' : '';

        if ($form !== null) {
            $key = (int) $agent['id'];
            $rows[$key] = ws_agents_settings_row_html($agent, $requests, $now, $error);
            $copies[$key] = ws_agents_settings_row_html($agent, $requests, $now, $error, false);
            $asks[$key] = ws_assistants_list_asks(ws_agents_settings_state($agent, $requests, $now)['tone']) || ($error !== '');
            continue;
        }

        $list .= '
            <details class="border-bottom py-3" id="ws-agent-' . (int) $agent['id'] . '">
                <summary class="d-flex flex-wrap align-items-center gap-3">' . ws_agents_settings_line_html($agent) . '
                </summary>
                ' . $error . (function_exists('ws_agent_activity_block') ? ws_agent_activity_block($self_url, $viewer, $agent, $counts) : '') . ws_agents_settings_form($self_url, $agent, $apps, $admin) . '
            </details>';
    }

    // Five agents in the pane, the ones that need something first; every
    // agent in the drawer "Show all N" opens.
    $shown = ws_assistants_list_cut($asks);

    foreach ($shown as $key) {
        $list .= $rows[$key];
    }

    if (count($shown) < count($rows)) {
        $all = '<div class="pg-card-inner ws-agset-list">' . implode('', $copies) . '</div>';
    }

    if ($list === '') {
        $list = '<p class="small fg-secondary mb-0">' . h(lang('No agent yet')) . '</p>';
    }

    // A key of its own: "Agents" is the real-estate template's estate agents,
    // worded "Danışmanlar" in Turkish.
    if ($form !== null) {
        return '
    <div id="pgset-ws-agents" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <span class="pg-title-section ws-grow">' . h(lang('Workspace agents')) . '</span>
                ' . ($admin ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-agent-0" aria-controls="pgset-ws-agent-0"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add an agent')) . '</button>' : '') . '
            </div>
            <div class="card-body">
                ' . $intro . '
                ' . (empty($agents) ? $list : '<div class="pg-card-inner ws-agset-list">' . $list . '</div>' . ws_assistants_show_all_html('ws-agents', count($rows))) . '
            </div>
        </div>
    </div>' . ws_agents_settings_script();
    }

    return '
        <div class="card mt-7" id="ws-agents">
            <div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-robot me-1" aria-hidden="true"></i>' . h(lang('Workspace agents')) . '</h2></div>
            <div class="card-body">
                ' . $intro . '
                ' . $list . '
                ' . ($admin ? '<details class="mt-5"><summary class="small fw-semibold">' . h(lang('Add an agent')) . '</summary>' . ws_agents_settings_form($self_url, null, $apps, $admin) . '</details>' : '') . '
            </div>
        </div>' . ws_agents_settings_script();
}

/**
 * A Site Settings drawer of the agents card: an agent's (its door's state
 * in one sentence and a push door's error,
 * an application agent's start text, its activity with the request rows'
 * buttons, its form) or, with $agent null, Add an agent's.
 *
 * @param array|null $agent     ws_agent_shape()
 * @param array      $viewer
 * @param array[]    $apps      ws_agents_settings_apps()
 * @param array      $counts    ws_agent_activity_read_counts()
 * @param string     $form      the settings form's id
 * @param bool       $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_settings_agent_drawer($agent, $viewer, $apps, $counts, $form, $in_dialog, $requests = null)
{
    $admin = ((int) $viewer['role'] === 0);
    $foot = ws_agents_settings_buttons($agent, $admin, $form);

    if (!$agent) {
        // Application Access makes the agent's application; its agent starting
        // point makes the agent with it.
        $start = '<div class="ws-agset-section mt-0"><a class="pg-button pg-button-quiet pg-button-sm" href="api_settings.php"><i class="bi bi-key" aria-hidden="true"></i>' . h(lang('Start from an application')) . '</a></div>';

        return pg_settings_drawer('pgset-ws-agent-0', h(lang('Add an agent')), $start . ws_agents_settings_form('', null, $apps, $admin, $form), $in_dialog, $foot);
    }

    $now = time();
    $requests = is_array($requests) ? $requests : ws_agent_request_counts(array($agent), $now);
    $state = ws_agent_door_state_words($agent, $now);
    $door_error = ws_agent_door_error_shown($agent);
    $error = ($state !== '') ? '<p class="pg-text-2 mb-0" data-ws-agent-door-state>' . h($state) . '</p>' : '';
    $error .= ($door_error !== '') ? '<div class="alert theme-danger small py-3">' . h($door_error) . '</div>' : '';
    $error .= ws_agent_door_double($agent) ? '<div class="alert theme-danger small py-3" data-ws-agent-door-double>' . h(ws_agent_door_double_words()) . '</div>' : '';
    $activity = function_exists('ws_agent_activity_block') ? ws_agent_activity_block('', $viewer, $agent, $counts, $form) : '';
    $role = ws_agent_role_label($agent['role'] ?? '');

    // Who it is at the top, then what it is doing now, its requests, how to
    // start it, and its form.
    // The title names it; the head adds its picture, role and summary.
    $head = '<div class="ws-agset-drawer-head">' . ws_agents_settings_face_html($agent) . '<div class="ws-agset-main">'
        . (($role !== '') ? '<div class="ws-agset-name"><span class="pg-pill pg-tone-violet">' . h($role) . '</span></div>' : '')
        . '<div class="pg-text-meta">' . h(ws_agents_settings_summary($agent)) . '</div></div></div>';
    $body = $head
        . '<section class="ws-agset-section"><h4 class="pg-group-label">' . h(lang('Now')) . '</h4>' . ws_agents_settings_facts_html($agent, $requests, $now) . $error . '</section>'
        . (($activity !== '') ? '<section class="ws-agset-section"><h4 class="pg-group-label">' . h(lang('Requests')) . '</h4>' . $activity . '</section>' : '')
        . ws_agent_start_box($agent)
        . ws_agent_door_box($agent)
        . ws_agents_settings_form('', $agent, $apps, $admin, $form);

    return pg_settings_drawer('pgset-ws-agent-' . (int) $agent['id'], '@' . h($agent['handle']) . ' · ' . h($agent['name']), $body, $in_dialog, $foot);
}
