<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether the key Claude works through works for Claude's
 * requests alone. It does from the moment an application is chosen; a site
 * that had one chosen when it was updated keeps its key as it was until an
 * administrator presses the button on Claude's card. Kept in the config_text
 * row ws_claude_key_before: the application whose key is as before, 0 once
 * one was chosen or the button pressed.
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
 * The state of the key. A chosen application with no row is one the update
 * has not written down yet: as before, as a new choice always writes its own.
 * Pure.
 *
 * @param string $stored the row's value, '' for none
 * @param int    $app_id the application Claude works through, 0 for none
 * @return string '' without an application, before | narrow
 */
function ws_claude_key_state_of($stored, $app_id)
{
    if ((int) $app_id <= 0) {
        return '';
    }

    return (((string) $stored === '') || ((string) $stored === (string) (int) $app_id)) ? 'before' : 'narrow';
}

/**
 * The state of the site's key, read now.
 *
 * @return string|null null when the database did not answer
 */
function ws_claude_key_state()
{
    $app_id = ws_claude_schema_ready() ? (int) ws_claude_config()['app_id'] : 0;

    if (($app_id <= 0) || !pg_schema_has('config_text')) {
        return ws_claude_key_state_of('', $app_id);
    }

    $result = db_q("SELECT value FROM config_text WHERE name = 'ws_claude_key_before'");

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_assoc($result);

    return ws_claude_key_state_of((string) ($row['value'] ?? ''), $app_id);
}

/**
 * Whether this call of Claude's key is one that works for its requests
 * alone. Neither answer is guessed: without the database the call ends.
 *
 * @return bool
 */
function ws_api_claude_key_narrow()
{
    static $narrow = null;

    if ($narrow === null) {
        $state = ws_claude_key_state();

        if ($state === null) {
            api_fail(503, 'service_unavailable', lang('No database connection.'));
        }

        $narrow = ($state !== 'before');
    }

    return $narrow;
}

/**
 * Written before a new choice is stored, and by the button: the key works
 * for Claude's requests alone.
 *
 * @return bool false: nothing was written, so the choice is not stored either
 */
function ws_claude_key_narrow_write()
{
    return !pg_schema_has('config_text') || pg_config_text_save('ws_claude_key_before', '0');
}

/**
 * What stops for a key made narrow, on the card, in the button's question
 * and in the release notes.
 *
 * @return string
 */
function ws_claude_key_narrow_text()
{
    return lang('A script that uses this key outside Claude\'s requests then stops reaching what is not open to everyone, and changes no record of the site. Use another application for your scripts.');
}

/**
 * The line of Claude's card while the key is as before, null else.
 *
 * @return array|null a notice of ws_claude_drawer_html()
 */
function ws_claude_key_notice()
{
    if (ws_claude_key_state() !== 'before') {
        return null;
    }

    return array(
        'tone'   => 'info',
        'text'   => lang('Claude\'s key still reaches everything its permissions allow, also outside Claude\'s requests, as before the update.') . ' ' . lang('One press sets it to work for Claude\'s requests alone.') . ' ' . ws_claude_key_narrow_text(),
        'prompt' => false,
        'press'  => array(
            'action'  => 'claude_key_narrow',
            'label'   => lang('For Claude\'s requests alone'),
            'confirm' => ws_claude_key_narrow_text() . ' ' . lang('This cannot be undone.'),
        ),
    );
}

/**
 * The button of that line. It works one way.
 *
 * @param liveform $liveform
 * @param string   $username
 * @param callable $refuse takes a refusal's sentence
 */
function ws_claude_key_narrow_post($liveform, $username, $refuse)
{
    if (ws_claude_key_state() !== 'before') {
        return;
    }

    if (!ws_claude_key_narrow_write()) {
        $refuse(lang('The setting could not be saved. Please try again.'));

        return;
    }

    log_activity(lang('Claude\'s key was set to work for Claude\'s requests alone'), $username);
    $liveform->add_notice(lang('Claude\'s key now works for Claude\'s requests alone.'));
}

/**
 * The application agents that still reach everything their permissions allow
 * (api_agent_asked.php), by handle.
 *
 * @return array[] ws_agent_shape()
 */
function ws_agents_not_asked_only()
{
    if (!ws_agents_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
    $agents = array_values(array_filter(ws_agents_list(), function ($agent) {
        return ((string) $agent['kind'] === 'app') && ((int) $agent['app_id'] > 0);
    }));

    pg_config_text_ahead(array_map(function ($agent) {
        return 'ws_agent_asked_only_' . (int) $agent['id'];
    }, $agents));

    return array_values(array_filter($agents, function ($agent) {
        return !ws_agent_asked_only($agent['id']);
    }));
}
