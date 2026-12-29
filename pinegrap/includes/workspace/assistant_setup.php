<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the assistants a person can name that are not set up on this
 * site, for the row "Not set up" of an @ list and its card
 * (assets/js/pg_assistant_setup.js, api.php assistant_setup): Claude,
 * Pinegrap AI, a model assistant that lacks something, and every provider
 * ws_model_providers() knows a name of that no assistant of the site uses.
 *
 * The list is read when an @ list first opens, and nothing is written. What
 * is missing is named by kind alone (the key, the application), never by a
 * value, and only an administrator's answer carries the address of the
 * settings.
 *
 * Loaded where it is used: includes/panel/assistant.php, agent_queue.php,
 * assistant_talk_ask.php and notes.php.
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
 * Are assistants that are not set up named in this channel? Not where a
 * manager closed it to the assistant (ai_access or claude_access 2), in a
 * guest's own room or in a direct message; a discussion follows its
 * channel. A channel nobody decided for is open: the card sends nothing.
 * Pure.
 *
 * @param array|null $channel the channel; for a discussion, the channel it belongs to
 * @param string     $column  ai_access | claude_access
 * @return bool
 */
function ws_setup_channel_verdict($channel, $column)
{
    if (!is_array($channel) || in_array((string) ($channel['kind'] ?? ''), array('guest', 'direct', 'assistant'), true)) {
        return false;
    }

    return (int) ($channel[$column] ?? 0) !== 2;
}

/**
 * The words of what is missing, in the card's order. Pure but for lang().
 *
 * @param string[] $parts
 * @return string
 */
function ws_setup_missing_words($parts)
{
    $words = array(
        'provider'    => lang('the provider'),
        'address'     => lang('the address'),
        'key'         => lang('the key'),
        'model'       => lang('the model'),
        'test'        => lang('the test'),
        'app'         => lang('the application'),
        'app_off'     => lang('an active application'),
        'permissions' => lang('the application\'s permissions'),
        'routine'     => lang('the routine\'s address'),
        'token'       => lang('the routine\'s token'),
    );

    return implode(', ', array_values(array_intersect_key($words, array_flip($parts))));
}

/**
 * What a provider no assistant of the site uses still needs. Pure.
 *
 * @param array $provider  a row of ws_model_providers()
 * @param bool  $connected its key is on the site already (Connections)
 * @return string[]
 */
function ws_setup_provider_parts($provider, $connected)
{
    $parts = ($provider['base'] === '') ? array('address') : array();

    if ($provider['key'] && !$connected) {
        $parts[] = 'key';
    }

    return array_merge($parts, array('model', 'test'));
}

/**
 * What Claude or Pinegrap AI lacks. Pure.
 *
 * @param array|null $app      its application, as ws_claude_app() reads it
 * @param bool       $owner_ok the application's owner has a working account
 * @param string[]   $scopes   the permissions it needs
 * @param array|null $routine  Claude's: address (bool), token (bool)
 * @return string[]
 */
function ws_setup_house_parts($app, $owner_ok, $scopes, $routine = null)
{
    $parts = array();

    if (!$app) {
        $parts[] = 'app';
    } elseif (((string) $app['status'] !== 'active') || !$owner_ok) {
        $parts[] = 'app_off';
    } elseif (array_diff($scopes, $app['scopes'])) {
        $parts[] = 'permissions';
    }

    if ($routine && !$routine['address']) {
        $parts[] = 'routine';
    }

    if ($routine && !$routine['token']) {
        $parts[] = 'token';
    }

    return $parts;
}

/**
 * Whose key a provider is set up with and where the words go.
 *
 * @param string $id a provider id
 * @return string
 */
function ws_setup_provider_does($id)
{
    $providers = ws_model_providers();

    if (empty($providers[$id]['key'])) {
        return lang('It is set up with an address the site gives. What you write goes to that address.');
    }

    return str_replace('{provider}', ws_model_provider_name($id), lang('It is set up with the site\'s own {provider} key. What you write goes to {provider}.'));
}

/**
 * The model assistants that lack something, then the providers none of the
 * site's assistants uses. A provider whose assistant is only paused is left
 * out: it was set up and switched off on purpose.
 *
 * @param array[] $agents ws_model_agents()
 * @return array[]
 */
function ws_setup_model_entries($agents)
{
    $entries = array();
    $used = array();
    $read = ws_model_agents_read($agents);

    foreach ($agents as $agent) {
        $id = (string) $agent['provider'];
        $lack = ws_model_agent_lack($agent, $read);
        $used[$id] = true;

        if (($lack === '') || ($lack === 'paused')) {
            continue;
        }

        $entries[] = array(
            'key'      => 'agent-' . (int) $agent['id'],
            'names'    => array((string) $agent['name'], (string) $agent['handle']),
            'name'     => (string) $agent['name'],
            'token'    => ((int) $agent['app_id'] > 0) ? '<@app:' . (int) $agent['app_id'] . '>' : '',
            'icon'     => 'bi-stars',
            'face'     => ws_agent_face($agent),
            'provider' => ($lack === 'provider') ? '' : ws_model_provider_name($id),
            'does'     => ($lack === 'provider') ? '' : ws_setup_provider_does($id),
            'missing'  => ws_setup_missing_words(array($lack)),
            'card'     => 'pgset-ws-agent-' . (int) $agent['id'],
        );
    }

    foreach (ws_model_providers() as $id => $provider) {
        if (isset($used[$id])) {
            continue;
        }

        $notes = array();

        foreach ($provider['names'] as $name) {
            $note = ws_model_provider_named($name)['note'];

            if ($note !== '') {
                $notes[$name] = lang($note);
            }
        }

        $entries[] = array(
            'key'      => 'provider-' . $id,
            'names'    => $provider['names'],
            'name'     => '',
            'notes'    => (object) $notes,
            'icon'     => 'bi-stars',
            'face'     => ws_agent_face(array('kind' => 'model', 'provider' => $id)),
            'provider' => ws_model_provider_name($id),
            'does'     => ws_setup_provider_does($id),
            'missing'  => ws_setup_missing_words(ws_setup_provider_parts($provider, pg_ai_connection_ready($id))),
            'card'     => 'pgset-ws-agent-0-' . $id,
        );
    }

    return $entries;
}

/**
 * Claude and Pinegrap AI where they lack something. One switched off with
 * nothing missing is left out, as a paused assistant is; so is a Pinegrap AI
 * whose licence alone keeps it from answering.
 *
 * @param string[] $wanted claude, ai
 * @return array[]
 */
function ws_setup_house_entries($wanted)
{
    $entries = array();
    $owner_ok = function ($app) {
        return !$app || !pg_user_id_is_disabled((int) $app['owner_user_id']);
    };

    if (in_array('claude', $wanted, true) && ws_claude_schema_ready()) {
        $config = ws_claude_config();
        $app = ws_claude_app();
        $parts = ws_setup_house_parts($app, $owner_ok($app), ws_claude_required_scopes(), array(
            'address' => ws_claude_url_valid($config['routine_url']),
            'token'   => !empty($config['token_set']),
        ));

        if ($parts) {
            $entries[] = array('key' => 'claude', 'names' => array('Claude'), 'name' => 'Claude', 'icon' => 'bi-stars', 'face' => ws_agent_face(array('kind' => 'claude')), 'provider' => 'Anthropic',
                'does'    => lang('It is set up with the site\'s own Claude routine. What you write goes to Anthropic.'),
                'missing' => ws_setup_missing_words($parts), 'card' => 'pgset-ws-claude');
        }
    }

    if (in_array('ai', $wanted, true) && ws_ai_schema_ready()) {
        $app = ws_ai_app();
        $parts = ws_setup_house_parts($app, $owner_ok($app), ws_ai_required_scopes());

        // The application chosen is Claude's: it needs one of its own.
        if (!$parts && ((int) $app['id'] === (int) ws_claude_config()['app_id'])) {
            $parts = array('app');
        }

        if ($parts) {
            $entries[] = array('key' => 'ai', 'names' => array('Pinegrap AI', 'AI'), 'name' => 'Pinegrap AI', 'icon' => 'bi-cpu', 'face' => ws_agent_face(array('kind' => 'ai')), 'provider' => 'Pinegrap',
                'does'    => lang('It is set up with an application of the site\'s own. What you write goes to ai.pinegrap.com.'),
                'missing' => ws_setup_missing_words($parts), 'card' => 'pgset-ws-ai');
        }
    }

    return $entries;
}

/**
 * The answer of api.php assistant_setup: the assistants this person can name
 * here that are not set up, and the card's words. Nobody without the right
 * to use assistants gets a row, nor a channel the person cannot read.
 *
 * @param array    $viewer     ws_viewer()
 * @param int|null $channel_id the channel written in; 0 for a note, a task or a talk
 * @return array items, words
 */
function ws_setup_payload($viewer, $channel_id = 0)
{
    $admin = ((int) $viewer['role'] === 0);
    $models = $claude = $ai = ws_user_may_use_assistants((int) $viewer['id']);

    if ($models && ((int) $channel_id > 0)) {
        $channel = ws_channel((int) $channel_id);
        $place = ($channel && ws_can_read_channel($viewer, $channel)) ? $channel : null;

        if ($place && ws_channel_is_thread($place)) {
            $place = ws_thread_parent_channel($place);
        }

        $models = $ai = ws_setup_channel_verdict($place, 'ai_access');
        $claude = ws_setup_channel_verdict($place, 'claude_access');
    }

    $entries = ws_setup_house_entries(array_keys(array_filter(array('claude' => $claude, 'ai' => $ai))));

    if ($models && ws_agents_ready() && ws_ai_schema_ready()) {
        $entries = array_merge($entries, ws_setup_model_entries(ws_model_agents()));
    }

    foreach ($entries as $at => $entry) {
        if ($admin) {
            $entries[$at]['href'] = pg_settings_link('workspace_assistants', $entry['card']);
        }

        unset($entries[$at]['card']);
    }

    return array('items' => $entries, 'words' => ws_setup_words());
}

/**
 * The words of the row and the card.
 *
 * @return array
 */
function ws_setup_words()
{
    return array(
        'mark'     => lang('Not set up'),
        'title'    => lang('{name} is not set up on this site'),
        'provider' => lang('Provider'),
        'missing'  => lang('Missing'),
        'set_up'   => lang('Set it up'),
        'close'    => lang('Close'),
        'admin'    => lang('An administrator can set this up.'),
    );
}

/**
 * The card's words in one line, for a model assistant asked while it lacks
 * something: said at once in place of an answer that cannot come. '' when it
 * lacks nothing.
 *
 * @param array $agent the raw row
 * @return string
 */
function ws_setup_sentence($agent)
{
    $lack = ws_model_agent_lack($agent);

    if ($lack === '') {
        return '';
    }

    if ($lack === 'paused') {
        return lang(array('string' => '{var:1} cannot answer yet: {var:2}', 'vars' => array((string) $agent['name'], ws_model_agent_missing($agent))));
    }

    return str_replace('{name}', (string) $agent['name'], lang('{name} is not set up on this site')) . '. '
        . lang('Missing') . ': ' . ws_setup_missing_words(array($lack)) . '. '
        . lang('An administrator can set this up.');
}
