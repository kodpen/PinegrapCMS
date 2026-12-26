<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how an application's tag (<@app:N>) is drawn.
 *
 * The application linked as Claude reads "@Claude" and Pinegrap AI's reads
 * "@ai"; any other application reads as a handle made from its own name
 * (api_apps.name), with that name beside it. A handle has the shape of an MCP
 * server's alias (ws_mcp_alias_shape_problem()) and never takes one of the
 * Workspace's own words or an alias a server already holds, so "@" means one
 * thing; where the name gives none, the handle is app-<id>. No history of
 * the links is kept, so an application Claude used before reads as itself.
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
 * The handle an application's name gives, without the @.
 *
 * @param string   $name   the application's name
 * @param int      $app_id its id, for the fallback app-<id>
 * @param string[] $taken  handles held already (MCP servers' aliases)
 * @return string
 */
function ws_app_handle($name, $app_id, $taken = array())
{
    // Accented Latin letters are folded so a Turkish name keeps its words;
    // anything else outside a-z, 0-9, _ and - becomes one dash.
    $fold = array(
        'ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g',
        'ü' => 'u', 'Ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c',
        'â' => 'a', 'Â' => 'a', 'î' => 'i', 'Î' => 'i', 'û' => 'u', 'Û' => 'u',
        'ä' => 'a', 'Ä' => 'a', 'é' => 'e', 'É' => 'e', 'è' => 'e', 'È' => 'e',
        'ß' => 'ss',
    );

    $handle = strtolower(strtr(trim((string) $name), $fold));
    $handle = preg_replace('/[^a-z0-9_-]+/', '-', $handle);
    $handle = preg_replace('/-{2,}/', '-', $handle);
    $handle = preg_replace('/^[^a-z]+/', '', $handle);
    $handle = rtrim(substr($handle, 0, 32), '-_');

    $taken = array_map('ws_mcp_alias_clean', (array) $taken);

    if (!preg_match('/^[a-z][a-z0-9_-]{1,31}$/', $handle)
        || in_array($handle, ws_mcp_reserved_aliases(), true)
        || in_array($handle, $taken, true)) {
        return 'app-' . (int) $app_id;
    }

    return $handle;
}

/**
 * How one application's tag is drawn.
 *
 * @param int        $app_id        the tag's id
 * @param array|null $app           its api_apps row (id, name), null when it is gone
 * @param int        $claude_app_id the application linked as Claude (0 for none)
 * @param int        $ai_app_id     Pinegrap AI's application (0 for none)
 * @param string[]   $taken         handles held already (MCP servers' aliases)
 * @param array      $agents        registry agents by their application: handle, name (ws_agent_tags())
 * @return array label, meta, icon, known, gone
 */
function ws_app_tag($app_id, $app, $claude_app_id, $ai_app_id, $taken = array(), $agents = array())
{
    $app_id = (int) $app_id;

    // The linked assistants keep their names while the link points at them,
    // also when the link is switched off or its application was deleted.
    if (($app_id > 0) && ($app_id === (int) $ai_app_id)) {
        return array('label' => '@ai', 'meta' => lang('Pinegrap AI'), 'icon' => 'bi-cpu', 'known' => true, 'gone' => false);
    }

    if (($app_id > 0) && ($app_id === (int) $claude_app_id)) {
        return array('label' => '@Claude', 'meta' => lang('AI assistant'), 'icon' => 'bi-stars', 'known' => true, 'gone' => false);
    }

    // A registry agent's application reads as the agent (agent_shown.php).
    if (isset($agents[$app_id]) && ((string) ($agents[$app_id]['handle'] ?? '') !== '')) {
        $name = trim((string) ($agents[$app_id]['name'] ?? ''));

        return array('label' => '@' . $agents[$app_id]['handle'], 'meta' => ($name !== '') ? $name : lang('The agent'), 'icon' => 'bi-robot', 'known' => true, 'gone' => false);
    }

    if (!is_array($app)) {
        return array('label' => '@app-' . $app_id, 'meta' => lang('Deleted record'), 'icon' => 'bi-x-circle', 'known' => false, 'gone' => true);
    }

    $name = trim((string) ($app['name'] ?? ''));

    return array(
        'label' => '@' . ws_app_handle($name, $app_id, $taken),
        'meta'  => ($name !== '') ? $name : lang('Application'),
        'icon'  => 'bi-plug',
        'known' => true,
        'gone'  => false,
    );
}

/**
 * The @ picker's entries for the applications a mention reaches
 * (ws_app_mention_reached()). Claude's and Pinegrap AI's are left out: the
 * picker offers them as themselves. Each entry is drawn with ws_app_tag(),
 * so the picked text is the tag as it will read: a registry agent's
 * application as the agent. Pure.
 *
 * @param array    $apps          api_apps rows (id, name) by id
 * @param int      $claude_app_id the application linked as Claude (0 for none)
 * @param int      $ai_app_id     Pinegrap AI's application (0 for none)
 * @param string[] $taken         handles held already (MCP servers' aliases)
 * @param array    $agents        registry agents by their application: handle, name (ws_agent_tags())
 * @return array[] label, meta, icon, token, shown; by label
 */
function ws_app_picker_entries($apps, $claude_app_id, $ai_app_id, $taken, $agents = array())
{
    $entries = array();

    foreach ((array) $apps as $app_id => $app) {
        $app_id = (int) $app_id;

        if (($app_id <= 0) || ($app_id === (int) $claude_app_id) || ($app_id === (int) $ai_app_id)) {
            continue;
        }

        $tag = ws_app_tag($app_id, $app, $claude_app_id, $ai_app_id, $taken, $agents);

        $entries[] = array(
            'label' => $tag['label'],
            'meta'  => $tag['meta'],
            'icon'  => $tag['icon'],
            'token' => '<@app:' . $app_id . '>',
            'shown' => $tag['label'],
        );
    }

    usort($entries, function ($a, $b) {
        return pg_geo_label_compare($a['label'], $b['label']);
    });

    return $entries;
}

/**
 * The applications the @ picker offers in a channel: the registry agents it
 * allows (ws_agent_picker_entries()), then the applications a mention
 * reaches through their subscription (ws_app_mention_reached()).
 *
 * @param array        $channel the channel or discussion
 * @param array[]|null $rows    ws_agent_reach_rows() of it, read when not given
 * @return array[]
 */
function ws_channel_app_picker($channel, $rows = null)
{
    // The registry agents the channel allows (agent_shown.php; in a
    // discussion also those of the channel it is about) come first;
    // an application that is one is not offered twice.
    // Each with its role, state and usage mark (ws_agent_picker_briefs()).
    $rows = is_array($rows) ? $rows : (function_exists('ws_agent_reach_rows') ? ws_agent_reach_rows($channel) : array());
    $agents = function_exists('ws_agent_picker_entries')
        ? ws_agent_picker_entries($rows, function_exists('ws_agent_picker_briefs') ? ws_agent_picker_briefs($rows, time()) : array())
        : array();
    $tokens = array_column($agents, 'token');

    return array_merge($agents, array_values(array_filter(ws_channel_app_hook_picker($channel), function ($entry) use ($tokens) {
        return !in_array($entry['token'], $tokens, true);
    })));
}

/**
 * The applications a mention reaches through their subscription
 * (ws_app_mention_reached()), as the picker offers them.
 *
 * @param array $channel the channel or discussion
 * @return array[]
 */
function ws_channel_app_hook_picker($channel)
{
    $reached = ws_app_mention_reached($channel);

    if (empty($reached)) {
        return array();
    }

    $linked = ws_app_assistant_ids();
    // The tag of a registry agent's application reads as the agent
    // (ws_refs_resolve()), so its entry is named the same way.
    $agents = function_exists('ws_agent_tags') ? ws_agent_tags() : array();

    return ws_app_picker_entries($reached, $linked['claude'], $linked['ai'], ws_app_handles_taken(), $agents);
}

/**
 * The applications Claude and Pinegrap AI write through, 0 for one not set
 * up.
 *
 * @return int[] claude, ai
 */
function ws_app_assistant_ids()
{
    return array(
        'claude' => (function_exists('ws_claude_schema_ready') && ws_claude_schema_ready()) ? (int) ws_claude_config()['app_id'] : 0,
        'ai'     => (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()) ? (int) ws_ai_config()['app_id'] : 0,
    );
}

/**
 * The handles no application's name may take: the MCP servers' aliases.
 *
 * @return string[]
 */
function ws_app_handles_taken()
{
    return function_exists('ws_mcp_servers') ? array_column(ws_mcp_servers(), 'alias') : array();
}

/**
 * The applications a mention in a channel is sent to now, asked before
 * anything is written. The two halves are those of the sending:
 * ws_message_tell_apps() announces a mention to an application that hears
 * mentions and whose owner reads the channel, and the queue then takes it
 * for a subscription api_webhook_hook_refusal() does not refuse. A direct
 * message is announced to nobody (ws_direct_event_quiet()).
 *
 * One query for the subscriptions; an application is settled once however
 * many it has, and an owner is read once however many applications they own.
 *
 * @param array $channel the channel or discussion
 * @return array api_apps rows (id, name) by id
 */
function ws_app_mention_reached($channel)
{
    $event = 'workspace.app.mentioned';

    // Where the event happens, as its payload says it (ws_app_mention_payload()).
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;
    $place = array(
        'channel_id' => (int) $channel['id'],
        'thread'     => is_array($thread) ? array('channel_id' => (int) $thread['parent_channel_id']) : null,
    );

    if (function_exists('ws_direct_event_quiet') && ws_direct_event_quiet($event, $place)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

    $hooks = db_items("SELECT api_webhooks.app_id, api_webhooks.events"
        . (api_webhook_channel_groups_ready() ? ", api_webhooks.channel_group_id" : "") . ",
        api_apps.name AS app_name, api_apps.scopes AS app_scopes, api_apps.owner_user_id AS app_owner_user_id, " . api_app_state_columns('app_') . "
        FROM api_webhooks
        INNER JOIN api_apps ON api_apps.id = api_webhooks.app_id" . api_app_state_join() . "
        WHERE api_webhooks.status IN ('active', 'failing') AND api_apps.status = 'active'
        AND api_webhooks.events LIKE '%workspace.app.mentioned%'");

    if (!is_array($hooks) || empty($hooks)) {
        return array();
    }

    $scopes = api_webhook_event_scopes();
    $chain = null;
    $groups = function () use (&$chain, $event, $place) {
        if ($chain === null) {
            $chain = api_webhook_event_channel_groups($event, $place);
        }

        return $chain;
    };

    $now = time();
    $reads = array();
    $reached = array();

    foreach ($hooks as $hook) {
        $app_id = (int) $hook['app_id'];

        if (isset($reached[$app_id])
            || !ws_app_hears_mentions(array('scopes' => $hook['app_scopes']) + api_app_state_row($hook, 'app_'), $now)
            || (api_webhook_hook_refusal($hook, $event, $scopes, $now, $groups)['why'] !== '')) {
            continue;
        }

        $owner_id = (int) $hook['app_owner_user_id'];

        if (!isset($reads[$owner_id])) {
            $owner = pg_load_user_row($owner_id);
            $reads[$owner_id] = ws_app_reads_channel(is_array($owner) ? ws_viewer($owner) : null, $channel);
        }

        if ($reads[$owner_id]) {
            $reached[$app_id] = array('id' => $app_id, 'name' => $hook['app_name']);
        }
    }

    return $reached;
}

/**
 * The applications a typed @handle may name in a channel, whether a mention
 * reaches them or not: the tag then tells the application, or its writer
 * that it was not told (ws_message_tell_apps()). Only one with a
 * subscription to mentions, whatever state either is in now: the handle of
 * any other stays text without a word, so a guess tells nobody which
 * integrations the site has. Left out are the
 * assistants and the registry agents, which are read by their own rules,
 * and a handle two applications share, which names neither. None in a
 * guest's room, a direct message and a talk with an assistant, where the
 * picker offers no application.
 *
 * @param array $channel
 * @return array[] ws_app_picker_entries()
 */
function ws_app_typed_entries($channel)
{
    if (!is_array($channel) || in_array((string) ($channel['kind'] ?? ''), array('guest', 'direct', 'assistant'), true)) {
        return array();
    }

    $agents = function_exists('ws_agent_tags') ? ws_agent_tags() : array();
    $apps = array();

    foreach ((array) db_items("SELECT DISTINCT api_apps.id, api_apps.name
        FROM api_apps INNER JOIN api_webhooks ON api_webhooks.app_id = api_apps.id
        WHERE api_webhooks.events LIKE '%\"workspace.app.mentioned\"%'") as $app) {
        if (!isset($agents[(int) $app['id']])) {
            $apps[(int) $app['id']] = $app;
        }
    }

    $linked = ws_app_assistant_ids();
    $entries = ws_app_picker_entries($apps, $linked['claude'], $linked['ai'], ws_app_handles_taken());
    $held = array_count_values(array_column($entries, 'label'));

    return array_values(array_filter($entries, function ($entry) use ($held) {
        return $held[$entry['label']] === 1;
    }));
}
