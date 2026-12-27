<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "My memory" beside an assistant: what the head of a window a
 * person asks an assistant in shows of their own memory (its link, and
 * "Paused" while assistants leave it alone), the switch "Use my memory" as
 * it is kept (ws_profiles.assistant_memory, read by ws_memory_person_on()),
 * and the address of the Memory screen on a tab or on one record.
 *
 * Loaded with require_once where one of these is asked, never by
 * bootstrap.php.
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
 * Whether this person has the switch: a memory of their own, and the column
 * that keeps it.
 *
 * @param array $viewer ws_viewer()
 * @return bool
 */
function ws_my_memory_ready($viewer)
{
    return ws_memory_person_ready() && pg_schema_has('ws_profiles', 'assistant_memory') && ws_memory_person_is($viewer, $viewer['id'] ?? 0);
}

/**
 * The address of the Memory screen (workspace.js, showMemory()): on the
 * person's own tab, the general one, or over the channel whose memory it is.
 * Pure.
 *
 * @param array $place  a record or a place: channel_id or id, user_id
 * @param int   $record the record whose drawer opens, 0 for none
 * @return string
 */
function ws_my_memory_url($place, $record = 0)
{
    $channel_id = (int) ($place['channel_id'] ?? $place['id'] ?? 0);
    $where = ((int) ($place['user_id'] ?? 0) > 0) ? 'view=home&panel=memory&tab=mine' : (($channel_id > 0) ? 'channel=' . $channel_id . '&panel=memory' : 'view=home&panel=memory');

    return PATH . SOFTWARE_DIRECTORY . '/workspace.php?' . $where . (((int) $record > 0) ? '&record=' . (int) $record : '');
}

/**
 * Does the screen that shows the memory open on this site: the Workspace,
 * or direct messages alone (ws_screen_gate())?
 *
 * @return bool
 */
function ws_my_memory_screen_on()
{
    return ws_enabled() || ws_direct_on();
}

/**
 * What a window draws in its head (pg_assistant_memory.js); null where the
 * person has no memory to open.
 *
 * @param array|null $viewer ws_viewer()
 * @return array|null on, label, paused, url
 */
function ws_my_memory_view($viewer)
{
    if (!is_array($viewer) || !ws_my_memory_ready($viewer) || !ws_my_memory_screen_on()) {
        return null;
    }

    return array(
        'on'     => ws_memory_person_on($viewer['id']),
        'label'  => lang('My memory'),
        'paused' => lang('Paused'),
        'url'    => ws_my_memory_url(ws_memory_person_place($viewer['id'])),
    );
}

/**
 * Keeps "Use my memory" for the person who asks, never for another one. No
 * record is touched: off, assistants neither read nor write them.
 *
 * @param array $viewer ws_viewer()
 * @param bool  $on
 * @return bool|null the switch as kept, null where the person has none
 */
function ws_my_memory_keep($viewer, $on)
{
    if (!ws_my_memory_ready($viewer)) {
        return null;
    }

    db("INSERT INTO ws_profiles (user_id, assistant_memory, updated_at)
        VALUES ('" . (int) $viewer['id'] . "', '" . ($on ? 1 : 0) . "', '" . time() . "')
        ON DUPLICATE KEY UPDATE assistant_memory = VALUES(assistant_memory)");

    return ws_memory_person_on($viewer['id']);
}
