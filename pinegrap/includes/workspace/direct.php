<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: direct messages. A talk between two people of the team is a
 * ws_channels row of kind "direct" whose two members are its people. It has
 * no name, topic, owner, department or contact; the pair is found through
 * ws_channel_members, whose rows also keep each side's read cursor and
 * notify choice.
 *
 * Only its two people read it, it is never opened for inspection, and it
 * takes messages only: nothing that makes an item (a task, a poll, a note,
 * a discussion, a flow) and nothing that manages a channel. Every action
 * that takes a channel is classed in ws_direct_action_classes().
 *
 * Direct messages are on while the chat is on (pg_chat_enabled()), whatever
 * the Workspace's switch; the team is ws_rights()['member'].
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
 * Is this channel row a direct message? Pure.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_direct($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'direct');
}

/**
 * May these two accounts talk in a direct message: two different accounts,
 * both of the team? Pure.
 *
 * @param array $a ws_rights() of one side
 * @param array $b ws_rights() of the other
 * @return bool
 */
function ws_direct_can_pair($a, $b)
{
    $a_id = (int) ($a['id'] ?? 0);
    $b_id = (int) ($b['id'] ?? 0);

    return ($a_id > 0) && ($b_id > 0) && ($a_id !== $b_id) && !empty($a['member']) && !empty($b['member']);
}
