<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a mailbox kept in no channel. Such a box keeps its mail in a
 * room of its own, a ws_channels row of kind "mailbox" named after the box.
 * The room is no place among the channels: no channel list, picker or
 * search shows it, nothing is posted into it (ws_can_post_channel()) and
 * nothing about it is changed by a channel's actions
 * (ws_can_manage_channel()). Its members are the people chosen on the box,
 * one by one or by department, put in step whenever the box or one of those
 * departments is saved. Whoever is in it reads and answers its mail on the
 * E-mails screen, the room's only face.
 *
 * The box keeps the choice in its settings JSON: kept_in ("mailbox"; absent
 * for a box kept in a channel), room_id (the room, kept when the box moves
 * to a channel so that it gets the same room back), room_people and
 * room_departments.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most people a mailbox names one by one. */
define('WS_MAIL_ROOM_PEOPLE_MAX', 200);

/** The most departments a mailbox names. */
define('WS_MAIL_ROOM_DEPARTMENTS_MAX', 50);

/**
 * Can a mailbox be kept in no channel on this site: the mail tables are
 * there and ws_channels.kind knows "mailbox" (step 11.0.188)?
 *
 * @return bool
 */
function ws_mail_room_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_mail_ready() && (strpos(pg_schema_column_type('ws_channels', 'kind'), "'mailbox'") !== false);
    }

    return $ready;
}

/**
 * Is this channel row the room of a mailbox kept in no channel? Pure.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_mailbox($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'mailbox');
}

/**
 * Where a box keeps its mail: "mailbox" (a room of its own) or "channel".
 * Pure.
 *
 * @param array|null $box ws_mail_boxes row
 * @return string
 */
function ws_mail_box_kept_in($box)
{
    return ((string) (ws_mail_box_settings($box)['kept_in'] ?? '') === 'mailbox') ? 'mailbox' : 'channel';
}

/**
 * Is a box kept in the mailbox itself with no other choice? With the
 * Workspace off a new box, or one already kept in no channel, has no channel
 * to pick: its people read it in Incoming e-mail. A box kept in a channel
 * goes on writing its cards there. Pure.
 *
 * @param array|null $box
 * @param bool       $workspace_on ws_enabled()
 * @return bool
 */
function ws_mail_box_rooms_only($box, $workspace_on)
{
    return !$workspace_on && (!$box || (ws_mail_box_kept_in($box) === 'mailbox'));
}

/**
 * May this person answer, send and change the mail kept in this channel? In
 * a channel, whoever may post in it; in a mailbox's own room, where nobody
 * posts, its members. Team accounts only.
 *
 * @param array      $viewer
 * @param array|null $channel
 * @return bool
 */
function ws_mail_can_answer($viewer, $channel)
{
    if (!ws_channel_is_mailbox($channel)) {
        return is_array($channel) && ws_can_post_channel($viewer, $channel);
    }

    return !empty($viewer['member']) && ((int) $channel['archived_at'] === 0) && (bool) ws_channel_membership($channel['id'], $viewer['id']);
}

/**
 * The "Kept in" half of a mailbox's form as posted: where its mail is kept
 * and, for a box kept in no channel, who reads it. Only ids that can be
 * chosen are taken. Pure.
 *
 * @param array $input          kept_in, room_people[], room_departments[]
 * @param int[] $team_ids       the team's accounts
 * @param int[] $department_ids the departments in use
 * @return array ok, error, field, kept_in, people, departments
 */
function ws_mail_room_input($input, $team_ids, $department_ids)
{
    $chosen = function ($value, $known, $most) {
        $known = array_map('intval', (array) $known);
        $out = array();

        foreach (is_array($value) ? $value : array() as $id) {
            if (is_scalar($id) && ctype_digit((string) $id) && in_array((int) $id, $known, true)) {
                $out[(int) $id] = (int) $id;
            }
        }

        sort($out);

        return array_slice($out, 0, $most);
    };

    $out = array(
        'ok'          => true,
        'error'       => '',
        'field'       => '',
        'kept_in'     => (($input['kept_in'] ?? '') === 'mailbox') ? 'mailbox' : 'channel',
        'people'      => $chosen($input['room_people'] ?? array(), $team_ids, WS_MAIL_ROOM_PEOPLE_MAX),
        'departments' => $chosen($input['room_departments'] ?? array(), $department_ids, WS_MAIL_ROOM_DEPARTMENTS_MAX),
    );

    // A room nobody is in is mail nobody reads.
    if (($out['kept_in'] === 'mailbox') && !$out['people'] && !$out['departments']) {
        return array_merge($out, array('ok' => false, 'error' => lang('Choose the people or the departments who read this mailbox.'), 'field' => 'room_people'));
    }

    return $out;
}

/**
 * Who is in a mailbox's room: the people named one by one and everybody of
 * the departments named, as long as they are in the team. Pure.
 *
 * @param int[]   $people
 * @param int[][] $department_members the members of each department named
 * @param int[]   $team_ids
 * @return int[] sorted
 */
function ws_mail_room_members($people, $department_members, $team_ids)
{
    $wanted = array_map('intval', (array) $people);

    foreach ((array) $department_members as $members) {
        $wanted = array_merge($wanted, array_map('intval', (array) $members));
    }

    $wanted = array_values(array_unique(array_intersect($wanted, array_map('intval', (array) $team_ids))));
    sort($wanted);

    return $wanted;
}

/**
 * What brings a room's members in step with the choice. Pure.
 *
 * @param int[] $wanted  ws_mail_room_members()
 * @param int[] $current the room's members now
 * @return array add, remove (int[] each)
 */
function ws_mail_room_plan($wanted, $current)
{
    $wanted = array_map('intval', (array) $wanted);
    $current = array_map('intval', (array) $current);

    return array(
        'add'    => array_values(array_diff($wanted, $current)),
        'remove' => array_values(array_diff($current, $wanted)),
    );
}

/**
 * The departments a box may name as its readers: the ones in use, and one
 * moved to the archive while the box names it. An archived department keeps
 * what it had, as with its tasks: its people go on reading the mailbox until
 * somebody takes it off the box.
 *
 * @param array|null $box
 * @return array id => name, an archived one marked
 */
function ws_mail_room_departments($box)
{
    $chosen = array_map('intval', (array) (ws_mail_box_settings($box)['room_departments'] ?? array()));
    $out = array();

    foreach (ws_departments(false, true) as $department) {
        if (!$department['archived']) {
            $out[(int) $department['id']] = (string) $department['name'];
        } elseif (in_array((int) $department['id'], $chosen, true)) {
            $out[(int) $department['id']] = (string) $department['name'] . ' ' . lang('(archived)');
        }
    }

    return $out;
}

/**
 * The people a box's settings put in its room now: the ones named and the
 * people of the departments named, archived ones included.
 *
 * @param array      $settings ws_mail_box_settings()
 * @param int[]|null $team_ids the team, when the caller knows it better than
 *                             ws_team_ids() (cached for the request)
 * @return int[]
 */
function ws_mail_room_wanted($settings, $team_ids = null)
{
    $departments = ws_departments(true, true);
    $members = array();

    foreach ((array) ($settings['room_departments'] ?? array()) as $department_id) {
        if (isset($departments[(int) $department_id])) {
            $members[] = $departments[(int) $department_id]['members'];
        }
    }

    return ws_mail_room_members((array) ($settings['room_people'] ?? array()), $members, ($team_ids === null) ? ws_team_ids() : $team_ids);
}

/**
 * The room of a box kept in no channel: the one its settings name, renamed
 * with the box and opened again if it was archived, else a new one. It has
 * no owner: nobody manages it as a channel.
 *
 * @param array  $viewer
 * @param array  $settings the box's settings (room_id)
 * @param string $name     the box's name
 * @return int the room's id, 0 when it could not be made
 */
function ws_mail_room_ensure($viewer, $settings, $name)
{
    $name = mb_substr(trim((string) $name), 0, 80);
    $room = ((int) ($settings['room_id'] ?? 0) > 0) ? ws_channel((int) $settings['room_id']) : null;

    if (ws_channel_is_mailbox($room)) {
        if (((string) $room['name'] !== $name) || ((int) $room['archived_at'] > 0)) {
            db("UPDATE ws_channels SET name = '" . e($name) . "', archived_at = 0 WHERE id = '" . (int) $room['id'] . "'");
            ws_channel_folder_rename($room, $name);
        }

        return (int) $room['id'];
    }

    $now = time();

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at)
        VALUES ('" . e($name) . "', 'mailbox', '', 0, 0, 0, '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Puts a room's members in step with the choice on its box: whoever is
 * missing comes in, the others go out, with the room's folder and what
 * their inbox says about its mail following them.
 *
 * @param array $room   ws_channels row of kind mailbox
 * @param int[] $wanted ws_mail_room_wanted()
 * @return array add, remove (ws_mail_room_plan())
 */
function ws_mail_room_sync($room, $wanted)
{
    $room_id = (int) $room['id'];
    $plan = ws_mail_room_plan($wanted, (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $room_id . "'"));
    $now = time();

    foreach ($plan['add'] as $user_id) {
        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, joined_at)
            VALUES ('" . $room_id . "', '" . (int) $user_id . "', 'member', '" . (int) $room['last_message_id'] . "', '" . $now . "')");
    }

    if ($plan['remove']) {
        db("DELETE FROM ws_channel_members WHERE channel_id = '" . $room_id . "' AND user_id IN (" . implode(',', array_map('intval', $plan['remove'])) . ")");
    }

    if ($plan['add'] || $plan['remove']) {
        ws_channel_membership_forget();
    }

    if ($plan['add']) {
        ws_channel_folder_access($room, $plan['add'], true);
        ws_inbox_reach_regained($room, $plan['add']);
    }

    if ($plan['remove']) {
        ws_channel_folder_access($room, $plan['remove'], false);
        ws_inbox_reach_lost($room, $plan['remove']);
        ws_highlights_reach_lost($room, $plan['remove']);
    }

    // The room says who reads it now, from the box's form, a department's
    // or the team's save alike.
    if (function_exists('ws_mail_room_reader_lines')) {
        ws_mail_room_reader_lines($room, $plan);
    }

    return $plan;
}

/**
 * What a mailbox's save does about its room, once its form passed
 * (ws_mail_box_save_check()): a box kept in no channel gets its room, made
 * or found again, as its channel; any box that has a room keeps the room's
 * people in step with the choice, so mail it kept there earlier is read by
 * the people chosen now.
 *
 * @param array $viewer
 * @param array $values   the form's values (name, channel_id)
 * @param array $settings what the save stores (kept_in, room_id, room_people, room_departments)
 * @return array channel_id (what the box writes into), settings
 */
function ws_mail_room_save($viewer, $values, $settings)
{
    $channel_id = (int) $values['channel_id'];

    if ((string) ($settings['kept_in'] ?? '') === 'mailbox') {
        $settings['room_id'] = ws_mail_room_ensure($viewer, $settings, (string) $values['name']);
        $channel_id = (int) $settings['room_id'];
    }

    $room = ((int) ($settings['room_id'] ?? 0) > 0) ? ws_channel((int) $settings['room_id']) : null;

    if (ws_channel_is_mailbox($room)) {
        ws_mail_room_sync($room, ws_mail_room_wanted($settings));
    }

    return array('channel_id' => $channel_id, 'settings' => $settings);
}

/**
 * A department's people changed: the rooms of the mailboxes that name it
 * follow.
 *
 * @param int $department_id
 * @return int rooms looked at
 */
function ws_mail_rooms_follow_department($department_id)
{
    return ws_mail_rooms_follow((int) $department_id, null);
}

/**
 * Somebody left the team or came back into it: every room follows, so
 * whoever a box or a department names reads its mail again on their return.
 *
 * @param int[] $team_ids the team after the change
 * @return int rooms looked at
 */
function ws_mail_rooms_follow_team($team_ids)
{
    return ws_mail_rooms_follow(0, array_map('intval', (array) $team_ids));
}

/**
 * Puts the rooms of the mailboxes in step with their choice: the ones that
 * name a department, or all of them for 0.
 *
 * @param int        $department_id 0 for every room
 * @param int[]|null $team_ids      null for ws_team_ids()
 * @return int rooms looked at
 */
function ws_mail_rooms_follow($department_id, $team_ids)
{
    if (!ws_mail_room_ready()) {
        return 0;
    }

    $rooms = 0;

    foreach ((array) db_items("SELECT id, settings FROM ws_mail_boxes ORDER BY id") as $box) {
        $settings = ws_mail_box_settings($box);

        if (((int) $department_id > 0) && !in_array((int) $department_id, array_map('intval', (array) ($settings['room_departments'] ?? array())), true)) {
            continue;
        }

        $room = ((int) ($settings['room_id'] ?? 0) > 0) ? ws_channel((int) $settings['room_id']) : null;

        if (ws_channel_is_mailbox($room)) {
            ws_mail_room_sync($room, ws_mail_room_wanted($settings, $team_ids));
            $rooms++;
        }
    }

    return $rooms;
}

/**
 * The team once the Team members rows are written, and whether anybody left
 * it or came back. The candidates are everybody who could be in the team
 * (ws_settings_candidates()), each with whether they were taken out before
 * the save. Pure.
 *
 * @param array $candidates person id => ['excluded' => bool]
 * @param array $writes     person id => ['excluded' => bool]
 *                          (ws_settings_people_check())
 * @return array team (int[], sorted), changed (bool)
 */
function ws_mail_room_team_after($candidates, $writes)
{
    $team = array();
    $changed = false;

    foreach ((array) $candidates as $id => $candidate) {
        $before = !empty($candidate['excluded']);
        $after = isset($writes[$id]['excluded']) ? !empty($writes[$id]['excluded']) : $before;
        $changed = $changed || ($before !== $after);

        if (!$after) {
            $team[] = (int) $id;
        }
    }

    sort($team);

    return array('team' => $team, 'changed' => $changed);
}

/**
 * The E-mails screen for mail kept in a room: one conversation open, or the
 * list of one mailbox, or the whole list. Pure.
 *
 * @param string $base            the panel's address, ending in /
 * @param int    $conversation_id 0 for none
 * @param int    $box_id          0 for none
 * @return string
 */
function ws_mail_room_url($base, $conversation_id = 0, $box_id = 0)
{
    return $base . ws_mail_list_page_url(ws_mail_list_filters(array('view' => 'all', 'box' => (string) max(0, (int) $box_id))), (int) $conversation_id);
}

/**
 * Where an inbox line about a mail leads: the card in its channel, or, for
 * mail kept in a mailbox's own room and for any mail while the Workspace is
 * off (no channel opens then), its conversation in Incoming e-mail.
 *
 * @param string     $base       the panel's address, ending in /
 * @param int        $channel_id the line's channel
 * @param int        $message_id the card or the mail's message
 * @param array|null $channel    the channel's row, when the caller has it
 * @param bool       $channels   the Workspace is on (ws_enabled())
 * @return string
 */
function ws_mail_notice_url($base, $channel_id, $message_id, $channel = null, $channels = true)
{
    if ($channels && !ws_channel_is_mailbox($channel)) {
        return $base . 'workspace.php?channel=' . (int) $channel_id . '&message=' . (int) $message_id;
    }

    return ws_mail_room_url($base, ws_mail_room_conversation_id((int) $channel_id, (int) $message_id));
}

/**
 * The conversation a message of a room belongs to: the mail it is, else the
 * conversation whose card it is.
 *
 * @param int $room_id
 * @param int $message_id
 * @return int 0 when it is no mail of the room
 */
function ws_mail_room_conversation_id($room_id, $message_id)
{
    if ((int) $message_id <= 0) {
        return 0;
    }

    $rooms = ws_row_ahead('mail_rooms', $message_id);
    $rooms = ($rooms !== false) ? $rooms : (ws_mail_message_rooms(array($message_id))[(int) $message_id] ?? array());

    return (int) ($rooms[(int) $room_id] ?? 0);
}

/**
 * The conversations of these messages, whether the message is the card of one
 * or a mail in it, by the channel each is in; the oldest of a channel's. A
 * mail's message names its item (ws_mail_message_write()), so all are found
 * by an index; ws_mail_items has none on message_id.
 *
 * @param int[] $message_ids
 * @return array message id => array(channel id => conversation id)
 */
function ws_mail_message_rooms($message_ids)
{
    $message_ids = ws_rows_ahead_ids($message_ids);
    $out = array();

    if (!$message_ids) {
        return $out;
    }

    $in = implode(',', $message_ids);

    foreach ((array) db_items("(SELECT c.message_id, c.channel_id, c.id FROM ws_mail_conversations c WHERE c.message_id IN (" . $in . "))
        UNION ALL
        (SELECT m.id AS message_id, c.channel_id, c.id FROM ws_messages m
            INNER JOIN ws_mail_items i ON i.id = m.sender_id AND i.message_id = m.id
            INNER JOIN ws_mail_conversations c ON c.id = i.conversation_id
            WHERE m.id IN (" . $in . ") AND m.sender_kind = 'mail')") as $row) {
        $known = $out[(int) $row['message_id']][(int) $row['channel_id']] ?? 0;
        $out[(int) $row['message_id']][(int) $row['channel_id']] = ($known > 0) ? min($known, (int) $row['id']) : (int) $row['id'];
    }

    return $out;
}

/**
 * The address the channels screen was asked for, when it names a mailbox's
 * room: the E-mails screen, with the conversation of the message asked for
 * or the room's mailbox. '' for anything else, a room the person is not in
 * included.
 *
 * @param array  $viewer
 * @param array  $query the address's words (channel, message)
 * @param string $base  the panel's address, ending in /
 * @return string
 */
function ws_mail_room_redirect($viewer, $query, $base)
{
    $channel_id = (is_scalar($query['channel'] ?? null) && ctype_digit((string) $query['channel'])) ? (int) $query['channel'] : 0;
    $room = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!ws_channel_is_mailbox($room) || !ws_can_read_channel($viewer, $room)) {
        return '';
    }

    $message_id = (is_scalar($query['message'] ?? null) && ctype_digit((string) $query['message'])) ? (int) $query['message'] : 0;

    return ws_mail_room_url($base, ws_mail_room_conversation_id($channel_id, $message_id), ws_mail_room_box_id($channel_id));
}

/**
 * The mailbox a room belongs to: the box that writes into it, else, for a
 * box that moved to a channel since, the box of the conversations kept in it.
 *
 * @param int $room_id
 * @return int 0 when none
 */
function ws_mail_room_box_id($room_id)
{
    $box_id = (int) db_value("SELECT id FROM ws_mail_boxes WHERE channel_id = '" . (int) $room_id . "' ORDER BY id LIMIT 1");

    if ($box_id > 0) {
        return $box_id;
    }

    return (int) db_value("SELECT box_id FROM ws_mail_conversations WHERE channel_id = '" . (int) $room_id . "' ORDER BY id DESC LIMIT 1");
}

/**
 * The "Kept in" half of a mailbox's form: a channel, or the mailbox itself
 * with the people and the departments who read it. Where the site cannot
 * keep a box in no channel yet, only the channel, as before.
 *
 * @param string     $prefix
 * @param array|null $box
 * @param string     $options the channel select's options, HTML
 * @return string HTML
 */
function ws_mail_room_fields($prefix, $box, $options, $rooms_only = false)
{
    if (!ws_mail_room_ready()) {
        return ws_mail_room_fields_html($prefix, $box, $options, false, array(), array());
    }

    $people = array();

    foreach (ws_team_members() as $person) {
        $people[(int) $person['id']] = (string) $person['name'];
    }

    return ws_mail_room_fields_html($prefix, $box, $options, true, $people, ws_mail_room_departments($box), $rooms_only);
}

/**
 * ws_mail_room_fields() drawn. Pure but for the words. "Kept in" is the
 * segmented control of two radios (the Design examples' Segmented control);
 * the first keeps the id <prefix>kept_in. The channel shows
 * only for a box kept in one and the readers only for a box kept in none
 * (data-ws-mail-when, the card's script); without the choice a hidden
 * kept_in says "channel", so the fields that follow it still show.
 *
 * @param string     $prefix
 * @param array|null $box
 * @param string     $options     the channel select's options, HTML
 * @param bool       $ready       ws_mail_room_ready()
 * @param array      $people      id => name, the team
 * @param array      $departments ws_mail_room_departments()
 * @param bool       $rooms_only  ws_mail_box_rooms_only(): no Kept in choice
 *                                and no channel, the readers always shown
 * @return string HTML
 */
function ws_mail_room_fields_html($prefix, $box, $options, $ready, $people, $departments, $rooms_only = false)
{
    $rooms_only = $rooms_only && $ready;
    $room = $ready && ($rooms_only || (ws_mail_box_kept_in($box) === 'mailbox'));
    $channel = '
                <div class="md:col-6' . ($room ? ' d-none' : '') . '" data-ws-mail-when="kept_in=channel">
                    <label class="pg-field-label" for="' . $prefix . 'channel">' . h(lang('Channel')) . '</label>
                    <select class="pg-input" name="channel_id" id="' . $prefix . 'channel"' . ($room ? '' : ' required') . '>' . $options . '</select>
                    <div class="pg-field-help">' . h(lang('Each new conversation becomes a card here; its answers go under the card.')) . '</div>
                </div>';

    if (!$ready) {
        return '<input type="hidden" name="kept_in" value="channel">' . $channel;
    }

    $settings = ws_mail_box_settings($box);
    $html = $rooms_only ? '
                <div class="md:col-12">
                    <input type="hidden" name="kept_in" value="mailbox">
                    <div class="pg-field-help">' . h(lang('With the Workspace off a mailbox keeps its mail itself: the people chosen here read and answer it in Incoming e-mail.')) . '</div>
                </div>' : '
                <div class="md:col-12">
                    <fieldset>
                        <legend class="pg-field-label">' . h(lang('Kept in')) . '</legend>
                        <span class="pg-seg">'
                            . '<label class="pg-seg-item" for="' . $prefix . 'kept_in"><input class="visually-hidden" type="radio" name="kept_in" value="channel" id="' . $prefix . 'kept_in"' . ($room ? '' : ' checked') . '>' . h(lang('A channel')) . '</label>'
                            . '<label class="pg-seg-item" for="' . $prefix . 'kept_in_mailbox"><input class="visually-hidden" type="radio" name="kept_in" value="mailbox" id="' . $prefix . 'kept_in_mailbox"' . ($room ? ' checked' : '') . '>' . h(lang('The mailbox itself')) . '</label>'
                        . '</span>
                        <div class="pg-field-help">' . h(lang('Kept in the mailbox itself, the people chosen here read it on the Incoming e-mail screen.')) . '</div>
                    </fieldset>
                </div>' . $channel;

    foreach (array('room_people' => array(lang('People'), $people), 'room_departments' => array(lang('Departments'), $departments)) as $name => $list) {
        $chosen = array_map('intval', (array) ($settings[$name] ?? array()));
        $rows = '';

        foreach ((array) $list[1] as $id => $label) {
            $rows .= '
                        <div class="d-flex align-items-center gap-3">
                            <input class="pg-checkbox" type="checkbox" data-pg-feedback-in="' . $prefix . $name . '_said" name="' . $name . '[]" value="' . (int) $id . '" id="' . $prefix . $name . '_' . (int) $id . '"' . (in_array((int) $id, $chosen, true) ? ' checked' : '') . '>
                            <label for="' . $prefix . $name . '_' . (int) $id . '">' . h($label) . '</label>
                        </div>';
        }

        // A refusal stands under the name, not in the first row.
        $html .= '
                <div class="md:col-6' . ($room ? '' : ' d-none') . '" data-ws-mail-when="kept_in=mailbox">
                    <fieldset>
                        <legend class="pg-field-label">' . h($list[0]) . '</legend>
                        <div id="' . $prefix . $name . '_said"></div>
                        <div class="ws-dept-people">' . (($rows !== '') ? $rows : '<div class="pg-field-help">' . h(lang('None yet')) . '</div>') . '</div>
                    </fieldset>
                </div>';
    }

    return $html;
}
