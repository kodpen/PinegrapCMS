<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the channels of a person who is gone. A deleted account leaves
 * every channel it was in, as by leaving: a line naming it in words, and a
 * channel it owned passes to the member of the team who has been in it
 * longest. A disabled account and one taken out of the team stay members, so
 * their channels are in place when they come back; only the channels they
 * own pass on, with one line. The new owner is told (inbox kind 'owner').
 * The upgrade pass ws_channels_owner_gone_pass() does the same once for the
 * channels whose owner was already gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * Does a channel of this kind and state take a gone person's lines? A direct
 * conversation, a talk with an assistant, a mailbox's own room and an
 * archived channel do not. Pure.
 *
 * @param array $channel
 * @return bool
 */
function ws_channel_gone_has_lines($channel)
{
    return !in_array((string) ($channel['kind'] ?? ''), array('direct', 'assistant', 'mailbox'), true)
        && ((int) ($channel['archived_at'] ?? 0) === 0);
}

/**
 * A gone person's name as plain words: a line names them by their name,
 * never by a mention, and no mark in the name is read as one. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_channel_gone_name($name)
{
    return trim(str_replace(array('<', '>'), '', (string) $name));
}

/**
 * The line a deleted person leaves in a channel they were in. Pure.
 *
 * @param array  $channel the channel as it was
 * @param string $name    their name, read before the account went
 * @return string the line, '' for none
 */
function ws_channel_gone_deleted_line($channel, $name)
{
    if (!ws_channel_gone_has_lines($channel)) {
        return '';
    }

    $name = ws_channel_gone_name($name);

    return ((string) $channel['kind'] === 'thread')
        ? lang(array('string' => '{var:1} left the discussion: the account was deleted.', 'vars' => $name))
        : lang(array('string' => '{var:1} left the channel: the account was deleted.', 'vars' => $name));
}

/**
 * The line a channel gets when its owner was disabled or taken out of the
 * team and it passed on: no leave line, they stay a member. Pure.
 *
 * @param array  $channel the channel as it was
 * @param string $name    the owner who is gone
 * @param int    $next    the new owner
 * @return string the line, '' for none
 */
function ws_channel_gone_owner_line($channel, $name, $next)
{
    if (!ws_channel_gone_has_lines($channel) || ((int) $next <= 0)) {
        return '';
    }

    $vars = array(ws_channel_gone_name($name), '<@user:' . (int) $next . '>');

    return ((string) $channel['kind'] === 'thread')
        ? lang(array('string' => '{var:1} is no longer on the team. {var:2} is now the owner of this discussion.', 'vars' => $vars))
        : lang(array('string' => '{var:1} is no longer on the team. {var:2} is now the owner of this channel.', 'vars' => $vars));
}

/**
 * The line of a discussion concluded because its deleted last person left
 * it; it names nobody. Pure.
 *
 * @param int $purge when it is deleted
 * @return string
 */
function ws_channel_gone_conclude_line($purge)
{
    return lang(array('string' => 'Nobody is left in this discussion, so it was concluded. It is kept until {var:1}, then deleted; its decisions and tasks stay in the channel.', 'vars' => pg_short_time_text((int) $purge, 'date')));
}

/**
 * What follows a gone person in a channel: where they owned it, it passes to
 * the member of the team in it longest ('owner'); a deleted owner leaving
 * nobody at all archives a channel other than a public one or a discussion
 * ('archive'). A disabled owner with nobody to take over keeps it for their
 * return, and members outside the team are never archived over. Pure.
 *
 * @param array $channel the channel as it was
 * @param int   $gone_id who is gone
 * @param int   $next    the member of the team in it longest, 0 for none
 * @param int   $left    how many members are left beside the gone one
 * @param bool  $deleted the account was deleted
 * @return string owner | archive | ''
 */
function ws_channel_gone_outcome($channel, $gone_id, $next, $left, $deleted)
{
    if ((int) ($channel['owner_user_id'] ?? 0) !== (int) $gone_id) {
        return '';
    }

    if ((int) $next > 0) {
        return 'owner';
    }

    $kind = (string) ($channel['kind'] ?? '');

    return ($deleted && ((int) $left === 0) && !in_array($kind, array('public', 'thread'), true)) ? 'archive' : '';
}

/**
 * Is this account in the team now, read from the database each time (the
 * team lists keep what they read for the request)?
 *
 * @param int $user_id
 * @return bool
 */
function ws_user_in_team_now($user_id)
{
    if (!pg_schema_has('ws_profiles')) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM user u LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_id = '" . (int) $user_id . "' AND " . ws_team_condition()) > 0;
}

/**
 * The member of the team who has been in a channel longest, the gone person
 * left out.
 *
 * @param int $channel_id
 * @param int $gone_id
 * @return int 0 for nobody
 */
function ws_channel_gone_successor($channel_id, $gone_id)
{
    return (int) db_value("SELECT m.user_id FROM ws_channel_members m
            JOIN user u ON u.user_id = m.user_id
            LEFT JOIN ws_profiles p ON p.user_id = m.user_id
        WHERE m.channel_id = '" . (int) $channel_id . "' AND m.user_id <> '" . (int) $gone_id . "' AND " . ws_team_condition() . "
        ORDER BY m.joined_at, m.user_id LIMIT 1");
}

/**
 * Writes the new owner of a channel: the channel row and the members'
 * roles, the gone owner kept as a member where they still are one.
 *
 * @param array $channel
 * @param int   $next
 */
function ws_channel_gone_pass_on($channel, $next)
{
    $id = (int) $channel['id'];

    db("UPDATE ws_channels SET owner_user_id = '" . (int) $next . "' WHERE id = '" . $id . "'");
    db("UPDATE ws_channel_members SET role = 'member' WHERE channel_id = '" . $id . "' AND role = 'owner' AND user_id <> '" . (int) $next . "'");
    db("UPDATE ws_channel_members SET role = 'owner' WHERE channel_id = '" . $id . "' AND user_id = '" . (int) $next . "'");
    ws_channel_membership_forget();
}

/**
 * Tells the new owner, unless they did it themselves; a direct conversation
 * and a talk with an assistant have no owner to tell.
 *
 * @param array $channel
 * @param int   $next
 * @param int   $actor_id who deleted, disabled or took out the person; 0 for the upgrade
 * @param bool  $quiet    no push (the upgrade pass)
 */
function ws_channel_gone_tell_owner($channel, $next, $actor_id, $quiet = false)
{
    if (($next <= 0) || ($next === (int) $actor_id) || in_array((string) $channel['kind'], array('direct', 'assistant'), true)) {
        return;
    }

    ws_notify($next, 'owner', array('channel_id' => (int) $channel['id'], 'actor_id' => (int) $actor_id, 'quiet' => $quiet));
}

/**
 * The name a person is shown by, read before their account goes; '' for an
 * account already deleted (ws_people() names one by a stand-in).
 *
 * @param int $user_id
 * @return string
 */
function ws_channel_gone_person_name($user_id)
{
    if ((int) db_value("SELECT COUNT(*) FROM user WHERE user_id = '" . (int) $user_id . "'") === 0) {
        return '';
    }

    $person = ws_people(array((int) $user_id))[(int) $user_id] ?? null;

    return is_array($person) ? (string) $person['name'] : '';
}

/**
 * A deleted account leaves every channel it was in: out of the channel, its
 * folder and what its inbox said about it; the line naming it in words; a
 * channel it owned passes on with the line of today's leaving, or is
 * archived when nobody is left; a discussion nobody is left in is concluded.
 * Its access on channel groups goes with it. Called by pg_user_delete()
 * while the account can still be read.
 *
 * @param int         $user_id
 * @param int         $actor_id who deletes it; 0 for none
 * @param string|null $name     the name the lines carry, null for the
 *                              person's own (an erasure gives the word that
 *                              replaces it)
 * @return int channels left
 */
function ws_channels_user_deleted($user_id, $actor_id = 0, $name = null)
{
    $user_id = (int) $user_id;
    $name = ($name === null) ? ws_channel_gone_person_name($user_id) : (string) $name;
    $channels = (array) db_items("SELECT c.* FROM ws_channels c
            JOIN ws_channel_members m ON c.id = m.channel_id
        WHERE m.user_id = '" . $user_id . "' ORDER BY c.id");

    // Access left behind would reach a later account given the same id.
    if (pg_schema_has('ws_channel_group_access')) {
        db("DELETE FROM ws_channel_group_access WHERE user_id = '" . $user_id . "'");
    }

    foreach ($channels as $channel) {
        $id = (int) $channel['id'];

        db("DELETE FROM ws_channel_members WHERE channel_id = '" . $id . "' AND user_id = '" . $user_id . "'");
        ws_channel_membership_forget();
        ws_channel_folder_access($channel, array($user_id), false);
        ws_inbox_reach_lost($channel, array($user_id));

        // A concluded discussion is kept as it was: no line.
        $thread = (((string) $channel['kind'] === 'thread') && function_exists('ws_thread')) ? ws_thread($id) : null;
        $concluded = $thread && ((int) $thread['closed_at'] > 0);
        $line = $concluded ? '' : ws_channel_gone_deleted_line($channel, $name);

        if ($line !== '') {
            ws_message_system($id, $line);
        }

        $next = ((int) $channel['owner_user_id'] === $user_id) ? ws_channel_gone_successor($id, $user_id) : 0;
        $left = (int) db_value("SELECT COUNT(*) FROM ws_channel_members WHERE channel_id = '" . $id . "'");
        $outcome = ws_channel_gone_outcome($channel, $user_id, $next, $left, true);

        if ($outcome === 'owner') {
            ws_channel_gone_pass_on($channel, $next);
        } elseif ($outcome === 'archive') {
            db("UPDATE ws_channels SET archived_at = '" . time() . "' WHERE id = '" . $id . "'");
        }

        // What followed is said after the leave line, as leaving says it.
        $after = $concluded ? '' : ws_channel_leave_after_line($channel, $outcome, $next);

        if ($after !== '') {
            ws_message_system($id, $after);
        }

        if ($outcome === 'owner') {
            ws_channel_gone_tell_owner($channel, $next, $actor_id);
        }

        // A discussion nobody is left in is concluded, with a line that
        // names nobody.
        if ($thread && !$concluded && ws_thread_left_concludes($thread['closed_at'], $left)) {
            ws_thread_conclude($channel, $thread, 0, 'ws_channel_gone_conclude_line');
        }

        // The bar under the discussed message counts its people again.
        if ($thread) {
            ws_message_touch((int) $thread['message_id']);
        }
    }

    ws_gone_mail_release($user_id, true);
    ws_gone_timer_stop($user_id, true);
    ws_gone_approvals_tell($user_id, $name);

    return count($channels);
}

/**
 * A disabled account, or one taken out of the team, stays a member of its
 * channels; the channels it owns pass to the member of the team in each
 * longest, with one line. A channel nobody of the team is left in keeps its
 * owner for their return.
 *
 * @param int  $user_id
 * @param int  $actor_id who disabled or took them out; 0 for the upgrade
 * @param bool $quiet    no push (the upgrade pass)
 * @return int channels passed on
 */
function ws_channels_user_left_team($user_id, $actor_id = 0, $quiet = false)
{
    $user_id = (int) $user_id;
    $name = ws_channel_gone_person_name($user_id);
    $passed = 0;
    $channels = (array) db_items("SELECT * FROM ws_channels
        WHERE owner_user_id = '" . $user_id . "' AND archived_at = 0
            AND kind NOT IN ('mailbox', 'direct', 'assistant') ORDER BY id");

    foreach ($channels as $channel) {
        $next = ws_channel_gone_successor((int) $channel['id'], $user_id);

        if (ws_channel_gone_outcome($channel, $user_id, $next, 0, false) !== 'owner') {
            continue;
        }

        ws_channel_gone_pass_on($channel, $next);

        $line = ws_channel_gone_owner_line($channel, $name, $next);

        if ($line !== '') {
            ws_message_system((int) $channel['id'], $line);
        }

        ws_channel_gone_tell_owner($channel, $next, $actor_id, $quiet);
        $passed++;
    }

    ws_gone_mail_release($user_id, false);
    ws_gone_timer_stop($user_id, false);
    ws_gone_approvals_tell($user_id, $name, $quiet);

    return $passed;
}

/**
 * The upgrade pass, once for what happened before the lines were written:
 * memberships of accounts deleted before it, and their access on channel
 * groups, are taken away without a line, and every channel whose owner is
 * gone (deleted, disabled or out of the team) passes to the member of the
 * team in it longest, with the line. A rerun finds only the channels nobody
 * of the team could take over, and changes nothing in them.
 *
 * @return int channels passed on
 */
function ws_channels_owner_gone_pass()
{
    db("DELETE m FROM ws_channel_members m LEFT JOIN user u ON u.user_id = m.user_id WHERE u.user_id IS NULL");
    ws_channel_membership_forget();

    if (pg_schema_has('ws_channel_group_access')) {
        db("DELETE a FROM ws_channel_group_access a LEFT JOIN user u ON u.user_id = a.user_id WHERE u.user_id IS NULL");
    }

    $passed = 0;
    $owners = (array) db_values("SELECT DISTINCT c.owner_user_id FROM ws_channels c
            LEFT JOIN user u ON u.user_id = c.owner_user_id
            LEFT JOIN ws_profiles p ON p.user_id = c.owner_user_id
        WHERE c.archived_at = 0 AND c.owner_user_id > 0 AND c.kind NOT IN ('mailbox', 'direct', 'assistant')
            AND (u.user_id IS NULL OR NOT (" . ws_team_condition() . "))");

    foreach ($owners as $owner_id) {
        $owner_id = (int) $owner_id;

        if (ws_channel_gone_person_name($owner_id) !== '') {
            $passed += ws_channels_user_left_team($owner_id, 0, true);
            continue;
        }

        // An owner deleted before: no name to give, the line of today's
        // leaving says who owns it now.
        foreach ((array) db_items("SELECT * FROM ws_channels
            WHERE owner_user_id = '" . $owner_id . "' AND archived_at = 0
                AND kind NOT IN ('mailbox', 'direct', 'assistant') ORDER BY id") as $channel) {
            $next = ws_channel_gone_successor((int) $channel['id'], $owner_id);

            if ($next <= 0) {
                continue;
            }

            ws_channel_gone_pass_on($channel, $next);

            $line = ws_channel_leave_after_line($channel, 'owner', $next);

            if ($line !== '') {
                ws_message_system((int) $channel['id'], $line);
            }

            ws_channel_gone_tell_owner($channel, $next, 0, true);
            $passed++;
        }
    }

    return $passed;
}
