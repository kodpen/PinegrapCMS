<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - talking with a guest: somebody with no account on the site.
 *
 * Staff (roles 0-2) start a conversation with a guest and the guest gets a
 * room of their own: a channel of kind "guest" for that conversation alone,
 * so nothing said in the team's own channels can reach them, and everything
 * written in the room is written knowing the guest reads it. The room stays;
 * what is temporary is the guest's way in.
 *
 * The way in is a short link (short_links, the site's own mechanism): a
 * random token as the address, kept only as its SHA-256 (token_hash), either
 * for one opening (the first browser that opens it holds the room and the
 * link is spent) or until a time chosen when it is made. Nobody but staff
 * makes one, and only here, from the workspace. The router sends the token
 * on to workspace_guest.php behind a "#", so it is in no server log, and the
 * page claims it with a POST: a link preview that fetches the address does
 * not spend a one-time link.
 *
 * The claim opens a guest session (ws_guest_sessions): a cookie of its own,
 * kept only as a hash, that opens nothing of the panel. Every request of the
 * guest reads session, guest, link and room again; ending the conversation,
 * a link running out and the room being archived all close it.
 *
 * A channel of the team can be shared the same way (ws_channel_share()):
 * the guest is a ws_guests row of that channel, comes in by the same kind of
 * link and reads the channel's conversation through the same page, either
 * to read only or to read and write (ws_guests.access). Nothing else of the
 * team opens to them: not the channel's tabs, its discussions, its files
 * beyond the ones posted in the conversation, nor any other channel. The
 * channel stays the team's; ending a share closes that guest's way in and
 * leaves the channel as it is. While a share is open the assistants are not
 * asked in the channel, as in a guest's room.
 *
 * The guest reads the room as staff do: the messages drawn by the same
 * engine (tables, sums, code, titled blocks, checklists), the files and
 * pictures, polls and task cards staff put in it. They write text with bold,
 * italics and strike-through, answer a message, leave an emoji, vote in a
 * poll and tick a checklist. They add nothing else: no files, no tags, no
 * commands, no tables, polls or tasks. Tags in what staff write are read to
 * the guest as a name (a person) or a kind (a record), never as a link into
 * the panel. The assistants are never asked in a guest room.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The cookie the guest session is carried in. */
define('WS_GUEST_COOKIE', 'pg_ws_guest');

/** How long a session from a one-time link lasts without being used, in seconds. */
define('WS_GUEST_IDLE', 30 * 86400);

/** How long an ended guest session is kept, then the job deletes it. */
define('WS_GUEST_SESSION_KEEP', 30 * 86400);

/** The longest a timed link can be made for, in seconds. */
define('WS_GUEST_LONGEST', 90 * 86400);

/** The most a guest message can hold. */
define('WS_GUEST_MESSAGE_MAX', 2000);

/** The emoji a guest may leave. */
define('WS_GUEST_EMOJI', '👍,❤️,😂,😮,😢,🙏,✅,👏');

/**
 * Does the database carry guests (2026.4.5, 5.112)?
 *
 * @return bool
 */
function ws_guests_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_guests') && pg_schema_has('ws_guest_sessions')
            && pg_schema_has('short_links', 'token_hash')
            && (strpos(pg_schema_column_type('ws_channels', 'kind'), "'guest'") !== false);
    }

    return $ready;
}

/**
 * Can a channel of the team be shared with a guest (2026.4.8, 8.82)?
 *
 * @return bool
 */
function ws_shares_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_guests_ready() && function_exists('waf_table_has_column') && waf_table_has_column('ws_guests', 'access');
    }

    return $ready;
}

/**
 * Does this guest only read? A guest of a room writes; a guest a channel
 * was shared with may have been given reading only.
 *
 * @param array $guest
 * @return bool
 */
function ws_guest_reads_only($guest)
{
    return is_array($guest) && ((string) ($guest['access'] ?? 'write') === 'read');
}

/**
 * May this person talk with guests: start a conversation, give a new link,
 * end it? Staff only.
 *
 * @param array $viewer
 * @return bool
 */
function ws_can_host_guests($viewer)
{
    return ws_guests_ready() && !empty($viewer['member']) && ((int) $viewer['role'] <= 2);
}

/**
 * Is this a guest room?
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_guest($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'guest');
}

/**
 * One guest.
 *
 * @param int $guest_id
 * @return array|null
 */
function ws_guest($guest_id)
{
    if (!ws_guests_ready() || ((int) $guest_id <= 0)) {
        return null;
    }

    $row = ws_row_ahead('guest', $guest_id);

    if ($row === false) {
        $row = db_item("SELECT * FROM ws_guests WHERE id = '" . (int) $guest_id . "'");
    }

    return is_array($row) ? $row : null;
}

/**
 * The guest of a room.
 *
 * @param int $channel_id
 * @return array|null
 */
function ws_guest_for_channel($channel_id)
{
    if (!ws_guests_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_guests WHERE channel_id = '" . (int) $channel_id . "' ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * A guest as a message sender: named, marked as a guest, with letters of
 * their own.
 *
 * @param int $guest_id
 * @return array
 */
function ws_guest_sender($guest_id)
{
    static $cache = array();

    $guest_id = (int) $guest_id;

    if (!isset($cache[$guest_id])) {
        $guest = ws_guest($guest_id);
        $name = $guest ? (string) $guest['name'] : lang('Guest');

        $cache[$guest_id] = array(
            'id'       => 0,
            'guest_id' => $guest_id,
            'name'     => $name,
            'username' => '',
            'role'     => 3,
            'title'    => lang('Guest'),
            'avatar'   => function_exists('pg_initials_avatar_url') ? pg_initials_avatar_url(pg_initials($name, ''), 'contact', 'guest' . $guest_id) : '',
            'avatar_kind' => 'contact',
            'presence' => 'offline',
            'guest'    => true,
        ) + (function_exists('pg_avatar_letters') ? pg_avatar_letters(pg_initials($name, ''), 'guest' . $guest_id) : array());
    }

    return $cache[$guest_id];
}

/**
 * The address a token opens.
 *
 * @param string $token
 * @return string
 */
function ws_guest_link_url($token)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . $token;
}

/**
 * Why a guest's link cannot be made as chosen, '' when it can: a one-time
 * link always can, a timed one only for a time the forms offer and no
 * longer than WS_GUEST_LONGEST. Asked before anything is written, so a
 * wrong choice leaves no room behind and opens no ended one. Pure but for
 * lang().
 *
 * @param string $mode      once | timed
 * @param int    $duration  seconds, for a timed link
 * @param array  $durations pg_short_link_durations()
 * @return string
 */
function ws_guest_link_choice_error($mode, $duration, $durations)
{
    $duration = (int) $duration;

    if (($mode === 'timed') && (!isset($durations[$duration]) || ($duration > WS_GUEST_LONGEST))) {
        return lang('Choose how long the link is valid.');
    }

    return '';
}

/**
 * The line a room gets with a guest's link. A channel of the team says who
 * it is shared with once; another link for the same guest is a new link. Pure.
 *
 * @param int   $user_id who gives the link
 * @param array $guest
 * @param bool  $shared  a channel of the team, not a room of the guest's own
 * @param bool  $again   the channel is shared with this guest already
 * @param int   $expires when a timed link ends, 0 for a one-time link
 * @return string
 */
function ws_guest_link_line($user_id, $guest, $shared, $again, $expires)
{
    $vars = array('<@user:' . (int) $user_id . '>', (string) $guest['name']);

    if ($shared && !$again) {
        $vars[] = ws_guest_reads_only($guest) ? lang('to read only') : lang('to read and write');

        return ($expires > 0)
            ? lang(array('string' => '{var:1} shared this channel with {var:2} ({var:3}), with a link valid until {var:4}', 'vars' => array_merge($vars, array(pg_short_time_text($expires)))))
            : lang(array('string' => '{var:1} shared this channel with {var:2} ({var:3}), with a one-time link', 'vars' => $vars));
    }

    return ($expires > 0)
        ? lang(array('string' => '{var:1} gave {var:2} a new link, valid until {var:3}', 'vars' => array_merge($vars, array(pg_short_time_text($expires)))))
        : lang(array('string' => '{var:1} gave {var:2} a new one-time link', 'vars' => $vars));
}

/**
 * Gives the guest a new way in. The links given before that are still open
 * are closed: one guest, one link.
 *
 * @param array  $viewer
 * @param array  $guest
 * @param string $mode     once | timed
 * @param int    $duration seconds, for a timed link
 * @param bool   $again    the channel is shared with this guest already
 * @return array ok, error, url, link_id
 */
function ws_guest_link_issue($viewer, $guest, $mode, $duration = 0, $again = false)
{
    $fail = function ($message) {
        return array('ok' => false, 'error' => $message, 'url' => '', 'link_id' => 0);
    };

    if (!ws_can_host_guests($viewer)) {
        return $fail(lang('Only staff can talk with guests.'));
    }

    $mode = ($mode === 'timed') ? 'timed' : 'once';
    $duration = (int) $duration;
    $refusal = ws_guest_link_choice_error($mode, $duration, pg_short_link_durations());

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $now = time();
    $token = pg_short_link_new_token();
    $expires = ($mode === 'timed') ? $now + $duration : 0;

    // Links given before are closed, and so are the sessions they opened: a
    // new link is also what is given for a lost phone.
    db("UPDATE short_links SET expires_at = '" . $now . "'
        WHERE destination_type = 'workspace_guest' AND ws_guest_id = '" . (int) $guest['id'] . "'
        AND (expires_at = 0 OR expires_at > '" . $now . "')");
    db("UPDATE ws_guest_sessions SET ended_at = '" . $now . "' WHERE guest_id = '" . (int) $guest['id'] . "' AND ended_at = 0");
    ws_guest_calls_left();

    db("INSERT INTO short_links (name, destination_type, link_mode, token_hash, token_hint, expires_at, ws_guest_id,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES ('', 'workspace_guest', '" . $mode . "', '" . hash('sha256', $token) . "', '" . e(substr($token, 0, 6)) . "',
            '" . $expires . "', '" . (int) $guest['id'] . "',
            '" . (int) $viewer['id'] . "', '" . $now . "', '" . (int) $viewer['id'] . "', '" . $now . "')");

    $link_id = (int) mysqli_insert_id(db::$con);

    if ($link_id <= 0) {
        return $fail(lang('The link could not be made.'));
    }

    // In a channel of the team everybody is told who reads along from now,
    // and whether they may write.
    $room = ws_channel($guest['channel_id']);

    ws_message_system($guest['channel_id'], ws_guest_link_line($viewer['id'], $guest, $room && !ws_channel_is_guest($room), $again, $expires));

    log_activity(lang(array('string' => 'a workspace guest link was made for ({var:1})', 'vars' => (string) $guest['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'url' => ws_guest_link_url($token), 'link_id' => $link_id);
}

/**
 * Starts a conversation with a guest: a room of their own, with the person
 * who starts it (and the staff they choose) in it, and the first link.
 *
 * @param array $viewer
 * @param array $data guest_name, topic, mode (once | timed), duration, members (ids)
 * @return array ok, error, field, channel_id, url
 */
function ws_guest_start($viewer, $data)
{
    $fail = function ($message, $field = '') {
        return array('ok' => false, 'error' => $message, 'field' => $field, 'channel_id' => 0, 'url' => '');
    };

    if (!ws_can_host_guests($viewer)) {
        return $fail(lang('Only staff can talk with guests.'));
    }

    $name = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($data['guest_name'] ?? '')), 0, 60));
    $topic = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($data['topic'] ?? '')), 0, 120));

    if ($name === '') {
        return $fail(lang('Write the name of the guest.'), 'guest_name');
    }

    // The link's choice before the room is made: a refused one leaves no room.
    $refusal = ws_guest_link_choice_error((string) ($data['mode'] ?? 'once'), (int) ($data['duration'] ?? 0), pg_short_link_durations());

    if ($refusal !== '') {
        return $fail($refusal, 'duration');
    }

    // A name of its own among the open channels.
    $base = ws_channel_clean_name(lang('Guest') . ' · ' . $name . (($topic !== '') ? ' · ' . $topic : ''));
    $room = $base;

    for ($i = 2; ws_channel_name_taken($room) && ($i < 100); $i++) {
        $room = ws_channel_clean_name(mb_substr($base, 0, 74) . ' (' . $i . ')');
    }

    $created = ws_channel_create($viewer, array('name' => $room, 'kind' => 'private', 'topic' => $topic));

    if (!$created['ok']) {
        return $fail($created['error'], ($created['field'] === 'name') ? 'topic' : $created['field']);
    }

    $channel_id = (int) $created['channel_id'];

    db("UPDATE ws_channels SET kind = 'guest', claude_access = 2" . (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready() ? ', ai_access = 2' : '') . "
        WHERE id = '" . $channel_id . "'");

    // Staff only, in a guest room.
    $members = array();

    foreach ((array) ($data['members'] ?? array()) as $user_id) {
        $rights = ws_rights_for_id((int) $user_id);

        if (!empty($rights['member']) && ((int) $rights['role'] <= 2)) {
            $members[] = (int) $user_id;
        }
    }

    if (!empty($members)) {
        ws_channel_add_members($viewer, ws_channel($channel_id), $members, false);
    }

    db("INSERT INTO ws_guests (channel_id, name, created_by, created_at)
        VALUES ('" . $channel_id . "', '" . e($name) . "', '" . (int) $viewer['id'] . "', '" . time() . "')");

    $guest = ws_guest((int) mysqli_insert_id(db::$con));

    if (!$guest) {
        return $fail(lang('The conversation could not be started.'));
    }

    $link = ws_guest_link_issue($viewer, $guest, (string) ($data['mode'] ?? 'once'), (int) ($data['duration'] ?? 0));

    if (!$link['ok']) {
        return $fail($link['error'], 'duration');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'channel_id' => $channel_id, 'url' => $link['url']);
}

/**
 * Gives the guest of a room a new link; a room that was ended is opened
 * again for it.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $mode
 * @param int    $duration
 * @return array ok, error, url
 */
function ws_guest_relink($viewer, $channel, $mode, $duration)
{
    $guest = ws_channel_is_guest($channel) ? ws_guest_for_channel($channel['id']) : null;

    if (!$guest || !ws_can_host_guests($viewer) || !ws_channel_membership($channel['id'], $viewer['id'])) {
        return array('ok' => false, 'error' => lang('Only staff in this room can give its guest a link.'), 'url' => '');
    }

    // A refused choice opens no ended room.
    $refusal = ws_guest_link_choice_error((string) $mode, (int) $duration, pg_short_link_durations());

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'url' => '');
    }

    if ((int) $guest['ended_at'] > 0) {
        db("UPDATE ws_guests SET ended_at = 0, ended_by = 0 WHERE id = '" . (int) $guest['id'] . "'");
    }

    if ((int) $channel['archived_at'] > 0) {
        db("UPDATE ws_channels SET archived_at = 0 WHERE id = '" . (int) $channel['id'] . "'");
    }

    $link = ws_guest_link_issue($viewer, ws_guest($guest['id']), $mode, $duration);

    return array('ok' => $link['ok'], 'error' => $link['error'], 'url' => $link['url']);
}

/**
 * Closes a guest's way in: the share is ended, the guest's sessions with it
 * and their open links. Claimed where it is still open, so a share ended
 * already (by another member, or from a screen that missed it) stays as it
 * was: who ended it and when.
 *
 * @param array $viewer who ends it
 * @param array $guest  ws_guests row
 * @param int   $now
 * @return bool whether this call ended it
 */
function ws_guest_way_in_close($viewer, $guest, $now)
{
    db("UPDATE ws_guests SET ended_at = '" . $now . "', ended_by = '" . (int) $viewer['id'] . "' WHERE id = '" . (int) $guest['id'] . "' AND ended_at = 0");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    db("UPDATE ws_guest_sessions SET ended_at = '" . $now . "' WHERE guest_id = '" . (int) $guest['id'] . "' AND ended_at = 0");
    db("UPDATE short_links SET expires_at = '" . $now . "'
        WHERE destination_type = 'workspace_guest' AND ws_guest_id = '" . (int) $guest['id'] . "'
        AND (expires_at = 0 OR expires_at > '" . $now . "')");
    ws_guest_calls_left();

    return true;
}

/**
 * The conversation's line of a guest's way in that was closed
 * (ws_guest_way_in_close()), and the Site Log's for a shared channel.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $guest   ws_guests row
 */
function ws_guest_way_in_closed_line($viewer, $channel, $guest)
{
    $who = array('<@user:' . (int) $viewer['id'] . '>', (string) $guest['name']);

    if (ws_channel_is_guest($channel)) {
        ws_message_system($channel['id'], lang(array('string' => '{var:1} ended the conversation with {var:2}', 'vars' => $who)));

        return;
    }

    ws_message_system($channel['id'], lang(array('string' => '{var:1} stopped sharing this channel with {var:2}', 'vars' => $who)));

    log_activity(lang(array('string' => 'workspace channel ({var:1}) is no longer shared with a guest ({var:2})', 'vars' => array((string) $channel['name'], (string) $guest['name']))), (string) ($_SESSION['sessionusername'] ?? ''));
}

/**
 * Ends the conversation: the guest's links and sessions are closed and the
 * room is archived, kept as the record of what was said. A new link opens
 * it again.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_guest_end($viewer, $channel)
{
    $guest = ws_channel_is_guest($channel) ? ws_guest_for_channel($channel['id']) : null;

    if (!$guest || !ws_can_host_guests($viewer) || !ws_channel_membership($channel['id'], $viewer['id'])) {
        return array('ok' => false, 'error' => lang('Only staff in this room can end the conversation.'));
    }

    $now = time();

    // A room ended already gets no second line.
    if (!ws_guest_way_in_close($viewer, $guest, $now)) {
        return array('ok' => true, 'error' => '');
    }

    ws_guest_way_in_closed_line($viewer, $channel, $guest);

    db("UPDATE ws_channels SET archived_at = '" . $now . "' WHERE id = '" . (int) $channel['id'] . "'");

    log_activity(lang(array('string' => 'the workspace conversation with a guest ({var:1}) was ended', 'vars' => (string) $guest['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '');
}

/**
 * What the channel screen shows about a guest room: who the guest is, where
 * their link stands, when they were last there, and what the reader may do.
 *
 * @param array $viewer
 * @param array $channel
 * @return array|null
 */
function ws_guest_channel_state($viewer, $channel)
{
    if (!ws_channel_is_guest($channel) || !ws_guests_ready()) {
        return null;
    }

    $guest = ws_guest_for_channel($channel['id']);

    if (!$guest) {
        return null;
    }

    $now = time();
    $link = db_item("SELECT link_mode, expires_at, used_at, created_timestamp FROM short_links
        WHERE destination_type = 'workspace_guest' AND ws_guest_id = '" . (int) $guest['id'] . "'
        ORDER BY id DESC LIMIT 1");

    $status = 'none';
    $label = lang('No link has been given.');

    if (is_array($link)) {
        $expires = (int) $link['expires_at'];

        if (($expires > 0) && ($expires <= $now)) {
            $status = 'closed';
            $label = lang('The link is closed.');
        } elseif ((string) $link['link_mode'] === 'once') {
            $status = ((int) $link['used_at'] > 0) ? 'used' : 'open';
            $label = ((int) $link['used_at'] > 0)
                ? lang(array('string' => 'The one-time link was opened on {var:1}; the guest goes on in that browser.', 'vars' => pg_short_time_text((int) $link['used_at'])))
                : lang('A one-time link is waiting to be opened.');
        } else {
            $status = 'open';
            $label = lang(array('string' => 'The link is valid until {var:1}.', 'vars' => pg_short_time_text($expires)));
        }
    }

    $seen = (int) $guest['last_seen_at'];
    $host = ws_can_host_guests($viewer) && (bool) ws_channel_membership($channel['id'], $viewer['id']);

    return array(
        'name'       => (string) $guest['name'],
        'ended'      => ((int) $guest['ended_at'] > 0),
        'status'     => $status,
        'label'      => $label,
        'seen'       => ($seen > 0) ? ws_time_label($seen) : '',
        // The page asks every few seconds and the time is written once a
        // minute at most, so a minute and a half means here.
        'online'     => ($seen > ($now - 90)),
        'can_host'   => $host,
        'durations'  => $host ? ws_guest_duration_options() : array(),
    );
}

/* ---------------------------------------------------------------------------
   A channel of the team shared with a guest
   --------------------------------------------------------------------------- */

/**
 * May this person share the channel with somebody outside the team? Staff
 * who may manage it (a private one only from inside), while it is open.
 * Neither a guest's room nor a discussion is shared.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_channel_can_share($viewer, $channel)
{
    return ws_shares_ready() && ws_can_host_guests($viewer) && is_array($channel)
        && in_array((string) $channel['kind'], array('public', 'private'), true)
        && ((int) $channel['archived_at'] === 0)
        && ws_can_manage_channel($viewer, $channel);
}

/**
 * The guests a channel of the team is shared with, newest first.
 *
 * @param int  $channel_id
 * @param bool $open_only leave the ended shares out
 * @return array[]
 */
function ws_channel_share_guests($channel_id, $open_only = false)
{
    if (!ws_shares_ready()) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_guests
        WHERE channel_id = '" . (int) $channel_id . "'" . ($open_only ? " AND ended_at = 0" : '') . "
        ORDER BY ended_at = 0 DESC, id DESC LIMIT 50");
}

/**
 * Is a channel of the team open to a guest now: a share not ended whose link
 * still opens (a one-time link that was opened keeps the guest in)? The
 * assistants are asked in it as in an unshared channel, by the team alone:
 * a guest's line asks nobody; voice messages are not written out there.
 * The answer is kept for the process, which in the background may outlive a
 * share: a job, and a box that writes a job's values, forget it first.
 *
 * @param array|null $channel
 * @param bool       $again   forget the answers kept
 * @return bool
 */
function ws_channel_share_open($channel, $again = false)
{
    static $cache = array();

    if ($again) {
        $cache = array();
    }

    if (!ws_shares_ready() || !is_array($channel) || ws_channel_is_guest($channel)) {
        return false;
    }

    $channel_id = (int) $channel['id'];

    if (!isset($cache[$channel_id])) {
        $cache[$channel_id] = (int) db_value("SELECT COUNT(*) FROM ws_guests g
            INNER JOIN short_links l ON l.ws_guest_id = g.id AND l.destination_type = 'workspace_guest'
            WHERE g.channel_id = '" . $channel_id . "' AND g.ended_at = 0
            AND (l.expires_at = 0 OR l.expires_at > '" . time() . "')") > 0;
    }

    return $cache[$channel_id];
}

/**
 * Shares a channel of the team with somebody who has no account: a guest of
 * the channel, to read only or to read and write, and their first link.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data guest_name, access (read | write), mode (once | timed), duration
 * @return array ok, error, field, url
 */
function ws_channel_share($viewer, $channel, $data)
{
    $fail = function ($message, $field = '') {
        return array('ok' => false, 'error' => $message, 'field' => $field, 'url' => '');
    };

    if (!ws_channel_can_share($viewer, $channel)) {
        return $fail(lang('Only staff who may manage this channel can share it.'));
    }

    $name = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($data['guest_name'] ?? '')), 0, 60));

    if ($name === '') {
        return $fail(lang('Write the name of the guest.'), 'guest_name');
    }

    $access = ((string) ($data['access'] ?? 'read') === 'write') ? 'write' : 'read';

    db("INSERT INTO ws_guests (channel_id, name, access, created_by, created_at)
        VALUES ('" . (int) $channel['id'] . "', '" . e($name) . "', '" . $access . "', '" . (int) $viewer['id'] . "', '" . time() . "')");

    $guest = ws_guest((int) mysqli_insert_id(db::$con));

    if (!$guest) {
        return $fail(lang('The channel could not be shared.'));
    }

    $link = ws_guest_link_issue($viewer, $guest, (string) ($data['mode'] ?? 'once'), (int) ($data['duration'] ?? 0));

    if (!$link['ok']) {
        db("DELETE FROM ws_guests WHERE id = '" . (int) $guest['id'] . "'");

        return $fail($link['error'], 'duration');
    }

    log_activity(lang(array('string' => 'workspace channel ({var:1}) was shared with a guest ({var:2})', 'vars' => array((string) $channel['name'], $name))), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'field' => '', 'url' => $link['url']);
}

/**
 * One guest of a shared channel, for those who may manage the share.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $guest_id
 * @return array|null
 */
function ws_channel_share_guest($viewer, $channel, $guest_id)
{
    $guest = ws_guest((int) $guest_id);

    if (!$guest || ((int) $guest['channel_id'] !== (int) $channel['id']) || ws_channel_is_guest($channel)
        || !ws_shares_ready() || !ws_can_host_guests($viewer) || !ws_can_manage_channel($viewer, $channel)) {
        return null;
    }

    return $guest;
}

/**
 * Gives a guest of a shared channel a new link (an ended share opens again
 * with it), or ends the share: the guest's links and sessions are closed,
 * the channel stays as it is.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $guest_id
 * @param string $what     relink | end
 * @param string $mode     once | timed (relink)
 * @param int    $duration seconds (relink)
 * @return array ok, error, url
 */
function ws_channel_share_change($viewer, $channel, $guest_id, $what, $mode = 'once', $duration = 0)
{
    $guest = ws_channel_share_guest($viewer, $channel, $guest_id);

    if (!$guest) {
        return array('ok' => false, 'error' => lang('Only staff who may manage this channel can share it.'), 'url' => '');
    }

    if ($what === 'relink') {
        if ((int) $channel['archived_at'] > 0) {
            return array('ok' => false, 'error' => lang('This channel is archived. It can be read but not written in.'), 'url' => '');
        }

        // A refused choice opens no ended share.
        $refusal = ws_guest_link_choice_error((string) $mode, (int) $duration, pg_short_link_durations());

        if ($refusal !== '') {
            return array('ok' => false, 'error' => $refusal, 'url' => '');
        }

        if ((int) $guest['ended_at'] > 0) {
            db("UPDATE ws_guests SET ended_at = 0, ended_by = 0 WHERE id = '" . (int) $guest['id'] . "'");
        }

        $link = ws_guest_link_issue($viewer, ws_guest($guest['id']), $mode, $duration, (int) $guest['ended_at'] === 0);

        return array('ok' => $link['ok'], 'error' => $link['error'], 'url' => $link['url']);
    }

    // A share ended already gets no second line.
    if (ws_guest_way_in_close($viewer, $guest, time())) {
        ws_guest_way_in_closed_line($viewer, $channel, $guest);
    }

    return array('ok' => true, 'error' => '', 'url' => '');
}

/**
 * A guest's way in was closed: their place in the room's live call is
 * taken out now (ws_call_guests_barred_out() through the calls' clean-up),
 * not when they would have gone unheard long enough. Their own page reads
 * nothing more, so it never takes the place out itself.
 */
function ws_guest_calls_left()
{
    if (function_exists('ws_calls_sweep') && function_exists('ws_calls_live_somewhere') && ws_calls_live_somewhere()) {
        ws_calls_sweep(true);
    }
}

/**
 * The link a guest was given last, or null.
 *
 * @param int $guest_id
 * @return array|null link_mode, expires_at, used_at
 */
function ws_guest_last_link($guest_id)
{
    $link = db_item("SELECT link_mode, expires_at, used_at FROM short_links
        WHERE destination_type = 'workspace_guest' AND ws_guest_id = '" . (int) $guest_id . "'
        ORDER BY id DESC LIMIT 1");

    return is_array($link) ? $link : null;
}

/**
 * Is a guest's share closed: ended, without a link, or its link expired?
 * Pure.
 *
 * @param array      $guest ws_guests row: ended_at
 * @param array|null $link  ws_guest_last_link()
 * @param int        $now
 * @return bool
 */
function ws_guest_share_closed($guest, $link, $now)
{
    $expires = is_array($link) ? (int) ($link['expires_at'] ?? 0) : 0;

    return ((int) ($guest['ended_at'] ?? 0) > 0) || !is_array($link) || (($expires > 0) && ($expires <= (int) $now));
}

/**
 * One guest with an open share as Channel info lists it, under People and
 * Agents: name, face, read only or read and write, who shared and when.
 * When they were last here only a channel manager reads, as a person's
 * (ws_channel_member_seen()). Pure but for lang().
 *
 * @param array  $guest      ws_guests row: id, name, access, created_at, last_seen_at
 * @param array  $face       ws_guest_sender()
 * @param string $sharer     the name of who shared it, '' when unknown
 * @param bool   $can_manage the reader manages the channel
 * @param int    $now
 * @return array id, guest_id, name, avatar, avatar_kind, initials, tone, access, line, seen, seen_state
 */
function ws_channel_info_guest($guest, $face, $sharer, $can_manage, $now)
{
    $read = ws_guest_reads_only($guest);
    $when = ((int) ($guest['created_at'] ?? 0) > 0) ? pg_short_time_text((int) $guest['created_at'], 'date') : '';
    $by = ($sharer !== '')
        ? lang(array('string' => 'Shared by {var:1} on {var:2}', 'vars' => array($sharer, $when)))
        : lang(array('string' => 'Shared on {var:1}', 'vars' => $when));
    $seen_at = (int) ($guest['last_seen_at'] ?? 0);
    $online = ($seen_at > 0) && ($seen_at > ((int) $now - 90));

    return array(
        'id'          => (int) $guest['id'],
        'guest_id'    => (int) $guest['id'],
        'name'        => (string) $guest['name'],
        'avatar'      => (string) ($face['avatar'] ?? ''),
        'avatar_kind' => (string) ($face['avatar_kind'] ?? 'contact'),
        'initials'    => (string) ($face['initials'] ?? ''),
        'tone'        => (int) ($face['tone'] ?? 0),
        'access'      => $read ? 'read' : 'write',
        'line'        => ($read ? lang('Read only') : lang('Read and write')) . ' · ' . $by,
        'seen'        => $can_manage ? ($online ? lang('Here now') : ws_seen_ago_words($seen_at, $now)) : '',
        'seen_state'  => ($can_manage && $online) ? 'on' : '',
    );
}

/**
 * The guests with an open share of a channel, or of a guest's room, for
 * its Channel info (ws_channel_detail()); every reader of the channel sees
 * them, since everything written there is read by them.
 *
 * @param array $channel
 * @param bool  $can_manage
 * @return array[] ws_channel_info_guest()
 */
function ws_channel_info_guests($channel, $can_manage)
{
    if (!ws_guests_ready()) {
        return array();
    }

    $now = time();
    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_guests WHERE channel_id = '" . (int) $channel['id'] . "' AND ended_at = 0 ORDER BY id LIMIT 50") as $guest) {
        if (ws_guest_share_closed($guest, ws_guest_last_link($guest['id']), $now)) {
            continue;
        }

        $sharer = ((int) $guest['created_by'] > 0) ? (string) ws_person_name((int) $guest['created_by']) : '';
        $out[] = ws_channel_info_guest($guest, ws_guest_sender((int) $guest['id']), $sharer, $can_manage, $now);
    }

    return $out;
}

/**
 * What the channel screen shows about the guests a channel is shared with:
 * who, to read or to write, where their link stands, whether they are here,
 * and what the reader may do. Null when nobody outside the team reads it.
 *
 * @param array $viewer
 * @param array $channel
 * @return array|null
 */
function ws_channel_shares_state($viewer, $channel)
{
    if (!ws_shares_ready() || ws_channel_is_guest($channel)) {
        return null;
    }

    $host = ws_channel_can_share($viewer, $channel) || (ws_can_host_guests($viewer) && ws_can_manage_channel($viewer, $channel));
    $now = time();
    $guests = array();

    foreach (ws_channel_share_guests($channel['id'], !$host) as $guest) {
        $link = ws_guest_last_link($guest['id']);
        $expires = is_array($link) ? (int) $link['expires_at'] : 0;
        $closed = ws_guest_share_closed($guest, $link, $now);

        if ($closed && !$host) {
            continue;
        }

        if ((int) $guest['ended_at'] > 0) {
            $label = lang('The share has ended.');
        } elseif ($closed) {
            $label = lang('The link is closed.');
        } elseif ((string) $link['link_mode'] === 'once') {
            $label = ((int) $link['used_at'] > 0)
                ? lang(array('string' => 'The one-time link was opened on {var:1}; the guest goes on in that browser.', 'vars' => pg_short_time_text((int) $link['used_at'])))
                : lang('A one-time link is waiting to be opened.');
        } else {
            $label = lang(array('string' => 'The link is valid until {var:1}.', 'vars' => pg_short_time_text($expires)));
        }

        $seen = (int) $guest['last_seen_at'];

        $guests[] = array(
            'id'     => (int) $guest['id'],
            'name'   => (string) $guest['name'],
            'access' => ws_guest_reads_only($guest) ? 'read' : 'write',
            'open'   => !$closed,
            'label'  => $label,
            'seen'   => ($seen > 0) ? ws_time_label($seen) : '',
            'online' => !$closed && ($seen > ($now - 90)),
        );
    }

    $open = array_filter($guests, function ($guest) { return $guest['open']; });

    if (empty($open) && (!$host || empty($guests))) {
        return null;
    }

    return array(
        'guests'    => $guests,
        'open'      => count($open),
        'can_host'  => $host,
        'durations' => $host ? ws_guest_duration_options() : array(),
    );
}

/* ---------------------------------------------------------------------------
   The guest's side (workspace_guest.php)
   --------------------------------------------------------------------------- */

/**
 * The link a token opens, if it is a guest link that is still open.
 *
 * @param string $token
 * @return array|null the short link row
 */
function ws_guest_link_for_token($token)
{
    if (!ws_guests_ready() || !preg_match('/^[A-Za-z0-9_-]{43}$/', (string) $token)) {
        return null;
    }

    $link = db_item("SELECT * FROM short_links WHERE token_hash = '" . hash('sha256', (string) $token) . "' AND destination_type = 'workspace_guest' LIMIT 1");

    return is_array($link) ? $link : null;
}

/**
 * Why a link does not let the guest in, '' when it does.
 *
 * @param array|null $link
 * @param array|null $guest
 * @param array|null $channel
 * @return string
 */
function ws_guest_refusal($link, $guest, $channel)
{
    // A guest's own room, or a channel of the team shared with them.
    if (!$link || !$guest || !$channel || !in_array((string) $channel['kind'], array('guest', 'public', 'private'), true)
        || (!ws_channel_is_guest($channel) && !ws_shares_ready())) {
        return lang('This link is not valid.');
    }

    if (((int) $guest['ended_at'] > 0) || ((int) $channel['archived_at'] > 0)) {
        return lang('This conversation has ended.');
    }

    if (((int) $link['expires_at'] > 0) && ((int) $link['expires_at'] <= time())) {
        return lang('This link is no longer valid.');
    }

    return '';
}

/**
 * What a claim does in this browser. With no guest session held, the link
 * is claimed as a first visit ('claim'). With one held, the browser goes on
 * in its room ('stay') on that guest's own link and on a link that would be
 * refused (used, expired, ended, unknown); another guest's link that would
 * be taken asks first ('ask'), nothing spent, and is opened only once the
 * person chose it ('switch': the held session is ended once the new link is
 * taken). The cookie holds one session. Pure.
 *
 * @param array|null $context the held session (ws_guest_context())
 * @param array|null $link    the token's link (ws_guest_link_for_token())
 * @param string     $refusal ws_guest_refusal() of that link
 * @param bool       $switch  the person chose "Open this conversation"
 * @return string claim, stay, ask or switch
 */
function ws_guest_claim_choice($context, $link, $refusal, $switch)
{
    if (!$context) {
        return 'claim';
    }

    if (!is_array($link) || ($refusal !== '')
        || (((string) $link['link_mode'] === 'once') && ((int) $link['used_at'] > 0))
        || ((int) $link['ws_guest_id'] === (int) $context['guest']['id'])) {
        return 'stay';
    }

    return $switch ? 'switch' : 'ask';
}

/**
 * Did the page send the person's choice to open the new link ("switch": 1)?
 * Pure.
 *
 * @param array $request
 * @return bool
 */
function ws_guest_switch_asked($request)
{
    return ws_guest_request_text($request['switch'] ?? '') === '1';
}

/**
 * The token a guest arrives with, taken: a one-time link is spent here, by
 * the first to claim it; a session is opened and its cookie set.
 *
 * @param string $token
 * @return array ok, error, csrf
 */
function ws_guest_claim($token)
{
    $link = ws_guest_link_for_token($token);
    $guest = $link ? ws_guest($link['ws_guest_id']) : null;
    $channel = $guest ? ws_channel($guest['channel_id']) : null;
    $refusal = ws_guest_refusal($link, $guest, $channel);

    if ($refusal !== '') {
        ws_guest_offence();

        return array('ok' => false, 'error' => $refusal, 'csrf' => '');
    }

    $now = time();

    if ((string) $link['link_mode'] === 'once') {
        db("UPDATE short_links SET used_at = '" . $now . "', use_count = use_count + 1, last_used_at = '" . $now . "'
            WHERE id = '" . (int) $link['id'] . "' AND used_at = 0");

        if (mysqli_affected_rows(db::$con) !== 1) {
            return array('ok' => false, 'error' => lang('This link has already been used. Ask for a new one.'), 'csrf' => '');
        }
    } else {
        db("UPDATE short_links SET use_count = use_count + 1, last_used_at = '" . $now . "' WHERE id = '" . (int) $link['id'] . "'");
    }

    $secret = bin2hex(random_bytes(32));
    $csrf = bin2hex(random_bytes(16));
    $expires = ((int) $link['expires_at'] > 0) ? (int) $link['expires_at'] : 0;

    db("INSERT INTO ws_guest_sessions (guest_id, link_id, session_hash, csrf, ip, user_agent_hash, created_at, last_seen_at, expires_at)
        VALUES ('" . (int) $guest['id'] . "', '" . (int) $link['id'] . "', '" . hash('sha256', $secret) . "', '" . $csrf . "',
            '" . e(ws_guest_ip_prefix()) . "', '" . e(sha1((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) . "', '" . $now . "', '" . $now . "', '" . $expires . "')");

    db("UPDATE ws_guests SET last_seen_at = '" . $now . "' WHERE id = '" . (int) $guest['id'] . "'");

    ws_guest_cookie($secret, $expires);

    // For the rest of this request, which reads the room it just opened.
    $GLOBALS['ws_guest_claimed_secret'] = $secret;

    ws_message_system($channel['id'], pg_log_lang(array('string' => '{var:1} joined the conversation', 'vars' => (string) $guest['name'])));

    return array('ok' => true, 'error' => '', 'csrf' => $csrf);
}

/**
 * Sets (or, with an empty secret, clears) the guest's cookie.
 *
 * @param string $secret
 * @param int    $expires 0 for WS_GUEST_IDLE from now
 */
function ws_guest_cookie($secret, $expires = 0)
{
    $until = ($secret === '') ? time() - 3600 : (($expires > 0) ? $expires : time() + WS_GUEST_IDLE);
    $secure = (URL_SCHEME === 'https://');

    if (PHP_VERSION_ID >= 70300) {
        setcookie(WS_GUEST_COOKIE, $secret, array('expires' => $until, 'path' => PATH, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
    } else {
        setcookie(WS_GUEST_COOKIE, $secret, $until, PATH . '; samesite=Lax', '', $secure, true);
    }
}

/**
 * Is the cookie of this session sent again, to run WS_GUEST_IDLE from now?
 * A session from a one-time link has no end of its own and lasts while it is
 * used; its cookie, set at the claim, would end WS_GUEST_IDLE after it
 * however often the guest came back. Renewed when the session's seen time is
 * written (once a minute at most); a timed link's cookie runs to the link's
 * end. Pure.
 *
 * @param array $session ws_guest_sessions row: expires_at, last_seen_at
 * @param int   $now
 * @return bool
 */
function ws_guest_cookie_renewed($session, $now)
{
    return ((int) ($session['expires_at'] ?? 0) === 0) && ((int) ($session['last_seen_at'] ?? 0) < ((int) $now - 60));
}

/**
 * Which guest sessions are deleted now: ended WS_GUEST_SESSION_KEEP ago, by
 * hand, by their link's end or, without one, by not being used for
 * WS_GUEST_IDLE. Pure.
 *
 * @param int $now
 * @return string  SQL condition on ws_guest_sessions
 */
function ws_guest_sessions_past_sql($now)
{
    $before = (int) $now - WS_GUEST_SESSION_KEEP;

    return "((ended_at > 0 AND ended_at < '" . $before . "') OR (expires_at > 0 AND expires_at < '" . $before . "')
        OR (expires_at = 0 AND last_seen_at < '" . ($before - WS_GUEST_IDLE) . "'))";
}

/**
 * Deletes the guest sessions past their time (the Workspace recurring job).
 * The Workspace switched off keeps none of them longer.
 *
 * @param int $limit
 * @return void
 */
function ws_guest_sessions_sweep($limit = 2000)
{
    if (ws_guests_ready()) {
        db("DELETE FROM ws_guest_sessions WHERE " . ws_guest_sessions_past_sql(time()) . " LIMIT " . (int) $limit);
    }
}

/**
 * The first three parts of the guest's address (IPv4), or the first four
 * groups (IPv6): enough to tell two places apart, not a person.
 *
 * @return string
 */
function ws_guest_ip_prefix()
{
    $ip = function_exists('waf_client_ip') ? (string) waf_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if (strpos($ip, ':') !== false) {
        return implode(':', array_slice(explode(':', $ip), 0, 4)) . '::';
    }

    $parts = explode('.', $ip);

    return (count($parts) === 4) ? $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0' : '';
}

/**
 * A wrong or spent token counts against the address, the way a wrong API
 * key does: a run of them ends in the firewall's own ban.
 */
function ws_guest_offence()
{
    if (function_exists('waf_register_offence') && function_exists('waf_client_ip') && function_exists('waf_mode')) {
        waf_register_offence(waf_client_ip(), 5, (waf_mode() === 'block'));
    }
}

/**
 * A string of the guest's request (its JSON body or its cookie) as text: a
 * number reads as its digits, a list, an object, true or null as ''. The
 * page is open to anyone, so a value it never sends is read without a PHP
 * warning. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_guest_request_text($value)
{
    if (is_string($value)) {
        return $value;
    }

    return (is_int($value) || is_float($value)) ? (string) $value : '';
}

/**
 * The guest behind this request: session, guest and room, all still open.
 *
 * @param bool $fresh read again rather than from this request's first look
 * @return array|null session, guest, channel
 */
function ws_guest_context($fresh = false)
{
    static $context = false;

    if (($context !== false) && !$fresh) {
        return $context;
    }

    $context = null;
    $secret = ws_guest_request_text($_COOKIE[WS_GUEST_COOKIE] ?? '');

    if (!ws_guests_ready() || !preg_match('/^[a-f0-9]{64}$/', $secret)) {
        return null;
    }

    $now = time();
    $session = db_item("SELECT * FROM ws_guest_sessions WHERE session_hash = '" . hash('sha256', $secret) . "' LIMIT 1");

    if (!is_array($session) || ((int) $session['ended_at'] > 0)
        || (((int) $session['expires_at'] > 0) && ((int) $session['expires_at'] <= $now))
        || (((int) $session['expires_at'] === 0) && ((int) $session['last_seen_at'] < ($now - WS_GUEST_IDLE)))) {
        return null;
    }

    // The link the session came in by: spending a one-time link is what
    // opened the session; closing a link (a new one given, the conversation
    // ended, a timed one running out) is what closes it.
    $link = db_item("SELECT * FROM short_links WHERE id = '" . (int) $session['link_id'] . "'");
    $guest = ws_guest($session['guest_id']);
    $channel = $guest ? ws_channel($guest['channel_id']) : null;

    if (ws_guest_refusal(is_array($link) ? $link : null, $guest, $channel) !== '') {
        return null;
    }

    // Seen: written once a minute at most.
    if ((int) $session['last_seen_at'] < ($now - 60)) {
        db("UPDATE ws_guest_sessions SET last_seen_at = '" . $now . "' WHERE id = '" . (int) $session['id'] . "'");
        db("UPDATE ws_guests SET last_seen_at = '" . $now . "' WHERE id = '" . (int) $guest['id'] . "'");

        if (ws_guest_cookie_renewed($session, $now) && !headers_sent()) {
            ws_guest_cookie($secret, 0);
        }
    }

    return $context = array('session' => $session, 'guest' => $guest, 'channel' => $channel);
}

/**
 * A guest's words as they are kept: tags and anything that reads as markup
 * of the panel taken out, trimmed, at most WS_GUEST_MESSAGE_MAX characters.
 *
 * @param string $text
 * @return string
 */
function ws_guest_clean_text($text)
{
    $text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

    // Tags (<@user:1>, <#order:5>, <!…>) are the panel's: a guest writes none.
    $text = preg_replace('/<[@#!][a-z_]*:?\d*>/i', '', $text);
    $text = str_replace(array('<', '>'), array('‹', '›'), $text);

    // Titled blocks, code fences and commands are not a guest's either. Taken
    // until none is left: one pass left "```" of "``````" behind.
    do {
        $before = $text;
        $text = preg_replace('/^\s*(:::|```|~~~|\/)/mu', '', $text);
    } while (is_string($text) && ($text !== $before));

    $text = (string) $text;

    return trim(mb_substr($text, 0, WS_GUEST_MESSAGE_MAX));
}

/**
 * A message as the guest reads it: the words with bold, italics,
 * strike-through and highlights, line breaks and plain links; a person tagged by name, a
 * record by its kind, nothing that leads into the panel.
 *
 * @param string $body
 * @return string HTML
 */
function ws_guest_render($body)
{
    $names = array();

    if (preg_match_all('/<@user:(\d+)>/', (string) $body, $found)) {
        foreach (array_unique($found[1]) as $user_id) {
            $names[(int) $user_id] = ws_person_name((int) $user_id);
        }
    }

    $text = preg_replace_callback('/<@user:(\d+)>/', function ($match) use ($names) {
        return '@' . ($names[(int) $match[1]] ?? '');
    }, (string) $body);

    // A record is named by its kind alone (an order, a product), in the
    // words of the site: what it is, never which one or where.
    static $kinds = null;

    if ($kinds === null) {
        $kinds = array();

        if (function_exists('ws_ref_types')) {
            $every = array('calendars' => true, 'contacts' => true, 'ecommerce' => true, 'erp' => true, 'erp_cash' => true, 'forms' => true, 'users' => true);

            foreach (ws_ref_types($every) as $key => $type) {
                $kinds[$key] = (string) $type['label'];
            }
        }
    }

    $text = preg_replace_callback('/<#([a-z_]+):\d+>/', function ($match) use ($kinds) {
        return '[' . ($kinds[$match[1]] ?? str_replace('_', ' ', $match[1])) . ']';
    }, $text);

    $text = preg_replace('/<[@#!][^>]*>/', '', $text);

    // Checklists and titled blocks read as their plain lines.
    $text = preg_replace('/^\s*- \[( |x)\]\s*/mi', '• ', $text);
    $text = preg_replace('/^\s*:::.*$/m', '', $text);

    $inline = function ($words) {
        $html = htmlspecialchars($words, ENT_QUOTES, 'UTF-8');

        // Addresses are set aside first, so the marks below cannot reach into
        // them; then the marks the staff's screen reads the same way
        // (render.php): **bold**, _italics_, ~~strike-through~~, ==highlight==.
        $links = array();
        $html = preg_replace_callback('#https?://' . ws_text_address_char() . '{2,500}#i', function ($match) use (&$links) {
            list($url, $tail) = ws_text_address_split($match[0]);
            $links[] = '<a href="' . $url . '" target="_blank" rel="nofollow noopener noreferrer">' . $url . '</a>';

            return "\x01" . (count($links) - 1) . "\x01" . $tail;
        }, $html);

        $html = preg_replace('/\*\*([^*\n]{1,300})\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/~~([^~\n]{1,300})~~/', '<del>$1</del>', $html);
        $html = preg_replace('/(?<![\p{L}\p{N}_])_([^_\n]{1,300}?)_(?![\p{L}\p{N}_])/u', '<em>$1</em>', $html);
        $html = preg_replace('/(?<!=)==(?=\S)([^=\n]{1,300}?)(?<=\S)==(?!=)/u', '<mark>$1</mark>', $html);

        $html = preg_replace_callback("/\x01([0-9]+)\x01/", function ($match) use ($links) {
            return $links[(int) $match[1]] ?? '';
        }, $html);

        return nl2br($html, false);
    };

    // Lists and quotes as the staff's screen draws them (ws_text_blocks());
    // the lines of a block of code are no items.
    $text = trim($text);

    return ws_text_blocks_html($text, function ($run) use ($inline) {
        $run = trim($run, "\n");

        return (trim($run) !== '') ? $inline($run) : '';
    }, $inline, ws_code_fence_lines(preg_split('/\r\n|\r|\n/', $text)));
}

/**
 * The tags of texts as the guest reads them: a person by name, a record or
 * a task by its kind alone, none of them a link into the panel.
 *
 * @param string[] $bodies
 * @return array ws_refs_resolve()-shaped, for ws_render_body()
 */
function ws_guest_refs($bodies)
{
    static $kinds = null;

    if ($kinds === null) {
        $kinds = array();

        if (function_exists('ws_ref_types')) {
            $every = array('calendars' => true, 'contacts' => true, 'ecommerce' => true, 'erp' => true, 'erp_cash' => true, 'forms' => true, 'users' => true);

            foreach (ws_ref_types($every) as $key => $type) {
                $kinds[$key] = array('label' => (string) $type['label'], 'icon' => (string) $type['icon']);
            }
        }

        $kinds['task'] = array('label' => lang('Task'), 'icon' => 'bi-check2-square');
    }

    $refs = array();

    foreach ((array) $bodies as $body) {
        foreach (ws_tokens((string) $body) as $token) {
            $key = $token['type'] . ':' . $token['id'];

            if (isset($refs[$key])) {
                continue;
            }

            $person = ($token['type'] === 'user');
            $label = $person ? '@' . ws_person_name((int) $token['id']) : ($kinds[$token['type']]['label'] ?? str_replace('_', ' ', $token['type']));

            // An agent or an assistant by its @name, as the team reads it;
            // any other application by the word alone.
            if ($token['type'] === 'app') {
                $agent = ws_guest_agent_apps()[(int) $token['id']] ?? null;
                $label = $agent ? $agent['tag'] : '@' . lang('Application');
                $person = true;
            }

            $refs[$key] = array(
                'type'   => $token['type'],
                'id'     => (int) $token['id'],
                'label'  => $label,
                'url'    => '',
                'meta'   => '',
                'status' => '',
                'known'  => true,
                'icon'   => ($token['type'] === 'app') ? 'bi-robot' : ($person ? 'bi-person' : ($kinds[$token['type']]['icon'] ?? '')),
            );
        }
    }

    return $refs;
}

/**
 * The applications whose lines a guest reads: Claude's, Pinegrap AI's and
 * every registry agent's (ws_agents, any status, so earlier lines of a
 * paused agent stay; ws_agents_deleted, for the lines of its time). Any other
 * application (CI, an integration) is left out. Read once per request.
 *
 * @return array app_id => name, tag (@handle), badge, role, model, and eras
 *               (ws_agent_eras()) where an agent of it was deleted
 */
function ws_guest_agent_apps()
{
    static $apps = null;

    if ($apps !== null) {
        return $apps;
    }

    $apps = array();
    $live = array();
    $claude_facts = array('role' => '', 'model' => '');

    if (function_exists('ws_agents_ready') && ws_agents_ready()) {
        $roles = function_exists('ws_agent_roles') ? ws_agent_roles() : array();

        // SELECT * so a site before the profile step (no role or report
        // columns yet) reads the same: the facts are then empty.
        foreach ((array) db_items("SELECT * FROM ws_agents WHERE kind IN ('app', 'model', 'claude') ORDER BY id") as $row) {
            $facts = ws_guest_agent_facts($row, $roles);

            if ($row['kind'] === 'claude') {
                $claude_facts = $facts;
                continue;
            }

            $live[(int) $row['app_id']][] = $row;

            if (((int) $row['app_id'] > 0) && !isset($apps[(int) $row['app_id']])) {
                $name = trim((string) $row['name']);
                $apps[(int) $row['app_id']] = array('name' => ($name !== '') ? $name : '@' . $row['handle'], 'tag' => '@' . $row['handle'], 'badge' => lang('AI agent'), 'by_answer' => ($row['kind'] === 'model')) + $facts;
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

    foreach (ws_agents_deleted() as $app_id => $rows) {
        $apps[$app_id] = ($apps[$app_id] ?? ws_guest_agent_gone(end($rows))) + array('eras' => ws_agent_eras($live[$app_id] ?? array(), $rows));
    }

    $claude_app_id = (function_exists('ws_claude_schema_ready') && ws_claude_schema_ready()) ? (int) ws_claude_config()['app_id'] : 0;
    $ai_app_id = (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()) ? (int) ws_ai_config()['app_id'] : 0;

    if ($claude_app_id > 0) {
        $apps[$claude_app_id] = array('name' => 'Claude', 'tag' => '@Claude', 'badge' => lang('AI assistant')) + $claude_facts;
    }

    if ($ai_app_id > 0) {
        $apps[$ai_app_id] = array('name' => 'Pinegrap AI', 'tag' => '@ai', 'badge' => lang('AI assistant'), 'role' => '', 'model' => '');
    }

    return $apps;
}

/**
 * A deleted agent as the guest reads it: its old name and @handle, and the
 * word that it was deleted. Pure but for lang().
 *
 * @param array $row ws_agents_deleted row
 * @return array ws_guest_agent_apps()'s entry, with gone
 */
function ws_guest_agent_gone($row)
{
    return array('name' => ws_agent_deleted_name($row), 'tag' => '@' . $row['handle'], 'badge' => lang('AI agent'),
        'by_answer' => ($row['kind'] === 'model'), 'role' => '', 'model' => '', 'gone' => lang('Deleted'));
}

/**
 * When each application's lines are an agent's, for every place that asks
 * whether a guest reaches one.
 *
 * @return array app_id => array(from, until)[] (ws_agent_times())
 */
function ws_guest_agent_times()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

    return array_map(function ($app) {
        return isset($app['eras']) ? ws_agent_times($app['eras']) : array(array(0, 0));
    }, ws_guest_agent_apps());
}

/**
 * The agent a line the guest reads is by: the one its application was when
 * it was written. Pure but for lang().
 *
 * @param array $apps ws_guest_agent_apps()
 * @param array $row  sender_id, created_at
 * @return array ws_guest_agent_apps()'s entry, a deleted one's with gone
 */
function ws_guest_agent_of($apps, $row)
{
    $app = $apps[(int) $row['sender_id']];
    $era = isset($app['eras']) ? ws_agent_era_at($app['eras'], (int) $row['created_at']) : null;

    return ($era && ($era['until'] > 0)) ? ws_guest_agent_gone($era['row']) : $app;
}

/**
 * The two facts a guest reads beside an agent's badge: its role's label
 * (a key off the list reads as none) and its model: the one an application
 * agent last reported, a model assistant's from its form, none for Claude.
 * Usage, state and the report's age stay the team's. Pure.
 *
 * @param array $row   a ws_agents row
 * @param array $roles ws_agent_roles(): role key => label
 * @return array role, model ('' when unknown)
 */
function ws_guest_agent_facts($row, $roles)
{
    $key = is_string($row['role'] ?? null) ? $row['role'] : '';
    $role = ($key !== '' && isset($roles[$key])) ? trim((string) $roles[$key]) : '';
    $kind = (string) ($row['kind'] ?? '');
    $model = ($kind === 'app') ? ($row['report_model'] ?? '') : (($kind === 'model') ? ($row['model'] ?? '') : '');
    $model = is_string($model) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $model)) : '';

    return array('role' => $role, 'model' => mb_substr($model, 0, 100));
}

/**
 * Whose line a message is on the guest page, or '' when the guest does not
 * see it: a person of the team, a guest, or an agent (a registry agent, an
 * assistant, an MCP agent's answer kept in its asker's name). Lines of other
 * applications, system lines and every other kind are not the guest's. Pure.
 *
 * @param array $row        sender_kind, sender_id, kind, created_at
 * @param array $agent_times ws_guest_agent_times()
 * @param bool  $mcp_answer the message is an MCP agent's answer
 * @return string person | guest | agent | ''
 */
function ws_guest_line_sender($row, $agent_times, $mcp_answer = false)
{
    if (!in_array((string) ($row['kind'] ?? ''), array('message', 'decision', 'note', 'task'), true)) {
        return '';
    }

    switch ((string) ($row['sender_kind'] ?? '')) {
        case 'guest':
            return 'guest';

        case 'user':
            return $mcp_answer ? 'agent' : 'person';

        case 'app':
            // An agent's task card reads like a person's (title, state, due).
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

            return ws_agent_times_hold($agent_times[(int) ($row['sender_id'] ?? 0)] ?? array(), (int) ($row['created_at'] ?? 0)) ? 'agent' : '';
    }

    return '';
}

/**
 * Whether the file of a message is the guest's to open: a line the guest
 * page lists (a person's, an agent's, an MCP agent's answer, never a
 * guest's own upload or another application's line), in the guest's room,
 * after its clear floor, not deleted. A live page is never served here.
 * The page's payload and the file address both ask it. Pure.
 *
 * @param array|null|false $row        id, channel_id, deleted_at, created_at, sender_kind, sender_id, kind, file_id
 * @param int              $channel_id the guest's room
 * @param int              $floor      ws_guest_room_floor()
 * @param array            $agent_times ws_guest_agent_times()
 * @param bool             $mcp_answer the message is an MCP agent's answer
 * @param bool             $page       the file is a live page (ws_page_is_page())
 * @return bool
 */
function ws_guest_file_reached($row, $channel_id, $floor, $agent_times, $mcp_answer = false, $page = false)
{
    if (!is_array($row) || $page || ((int) ($row['file_id'] ?? 0) <= 0) || ((int) ($row['deleted_at'] ?? 0) !== 0)) {
        return false;
    }

    if (((int) $channel_id <= 0) || ((int) ($row['channel_id'] ?? 0) !== (int) $channel_id) || !ws_guest_message_in_reach((int) ($row['id'] ?? 0), $floor)) {
        return false;
    }

    return in_array(ws_guest_line_sender($row, $agent_times, $mcp_answer), array('person', 'agent'), true);
}

/**
 * Whether the message a line answers is quoted to the guest: a message,
 * decision or note the guest page lists, in the guest's room, after its
 * clear floor, not deleted. What came before a clear is the team's, so an
 * answer to it (a guest's parent_id is any id they send) quotes nothing.
 * Pure.
 *
 * @param array|null|false $row        id, channel_id, deleted_at, created_at, sender_kind, sender_id, kind
 * @param int              $channel_id the guest's room
 * @param int              $floor      ws_guest_room_floor()
 * @param array            $agent_times ws_guest_agent_times()
 * @param bool             $mcp_answer the message is an MCP agent's answer
 * @return bool
 */
function ws_guest_quote_reached($row, $channel_id, $floor, $agent_times, $mcp_answer = false)
{
    if (!is_array($row) || ((int) ($row['deleted_at'] ?? 0) !== 0) || !in_array((string) ($row['kind'] ?? ''), array('message', 'decision', 'note'), true)) {
        return false;
    }

    if (((int) $channel_id <= 0) || ((int) ($row['channel_id'] ?? 0) !== (int) $channel_id) || !ws_guest_message_in_reach((int) ($row['id'] ?? 0), $floor)) {
        return false;
    }

    return ws_guest_line_sender($row, $agent_times, $mcp_answer) !== '';
}

/**
 * The words of the message a guest's line answers, as its box shows them:
 * entities read, at most 120 characters, a longer text cut with "…" so a
 * cut sentence does not read as the whole message. Pure.
 *
 * @param string $plain the answered message's text, tags stripped
 * @return string
 */
function ws_guest_quote_excerpt($plain)
{
    $text = html_entity_decode((string) $plain, ENT_QUOTES, 'UTF-8');

    return (mb_strlen($text) > 120) ? rtrim(mb_substr($text, 0, 119)) . '…' : $text;
}

/**
 * How a guest is shown a canvas: its drawn picture only (no editor, layers,
 * versions or document), or a line saying the preview is not ready while
 * an agent's picture waits to be drawn. The version goes into the file's
 * address, so a picture drawn later is fetched again. Pure.
 *
 * @param array|null $state ws_canvas_message_states() entry (version_no, pending, server)
 * @return array canvas, pending, v ('' for a file that is no canvas)
 */
function ws_guest_canvas_view($state)
{
    if (!is_array($state) || ((int) ($state['version_no'] ?? 0) <= 0)) {
        return array('canvas' => false, 'pending' => false, 'v' => '');
    }

    $pending = !empty($state['pending']);

    return array(
        'canvas'  => true,
        'pending' => $pending,
        'v'       => (int) $state['version_no'] . ($pending ? 'p' : (!empty($state['server']) ? 's' : '')),
    );
}

/**
 * Whether a live page is the guest's to run in the guarded frame: the
 * page of an agent's line the guest page lists (an application's message,
 * never a person's, a guest's or another application's), in the guest's
 * room, after its clear floor, not deleted, its file a page the routes
 * wrote and no larger than the frame takes. Pure.
 *
 * @param array|null|false $row        id, channel_id, deleted_at, created_at, sender_kind, sender_id, kind, file_id
 * @param int              $channel_id the guest's room
 * @param int              $floor      ws_guest_room_floor()
 * @param array            $agent_times ws_guest_agent_times()
 * @param bool             $page       the file is a live page (ws_page_is_page())
 * @param int              $size       the file's size in bytes
 * @param int              $max        the frame's limit (PG_GUARDED_FRAME_MAX_BYTES)
 * @return bool
 */
function ws_guest_page_reached($row, $channel_id, $floor, $agent_times, $page, $size, $max)
{
    if (!$page || ((int) $size <= 0) || ((int) $size > (int) $max) || !is_array($row) || ((string) ($row['sender_kind'] ?? '') !== 'app')) {
        return false;
    }

    // The same reach as a file's, with the page let through.
    return ws_guest_file_reached($row, $channel_id, $floor, $agent_times, false, false)
        && (ws_guest_line_sender($row, $agent_times) === 'agent');
}

/**
 * Answers a guest's frame with an agent's live page in the guarded frame
 * (includes/fn/guarded_frame.php, script mode), as live_page.php answers a
 * member: only a frame's request, only the page of a line this guest reads.
 * Anything else is the same 404 line, nothing of the page.
 *
 * @param array|null $context ws_guest_context()
 * @param int        $message_id
 * @param array      $server  $_SERVER
 */
function ws_guest_page_send($context, $message_id, $server)
{
    $refuse = function () {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo lang('That page could not be found.');
        exit;
    };

    if (!$context || !pg_guarded_frame_request_framed($server)) {
        $refuse();
    }

    $channel_id = (int) $context['channel']['id'];
    $floor = ws_guest_room_floor($channel_id);
    $row = db_item("SELECT m.id, m.channel_id, m.deleted_at, m.created_at, m.sender_kind, m.sender_id, m.kind, m.file_id, f.name AS stored_name, f.size AS stored_size
        FROM ws_messages m
        INNER JOIN files f ON f.id = m.file_id
        WHERE m.id = '" . (int) $message_id . "' AND " . ws_guest_message_reach_sql($channel_id, $floor, 'm.') . "
        AND m.file_id > 0");

    $page = is_array($row) && pg_guarded_frame_is_page_name((string) $row['stored_name']) && ws_page_is_page((int) $row['file_id']);

    if (!ws_guest_page_reached($row, $channel_id, $floor, ws_guest_agent_times(), $page, is_array($row) ? (int) $row['stored_size'] : 0, PG_GUARDED_FRAME_MAX_BYTES)) {
        $refuse();
    }

    $path = pg_file_reader_path((string) $row['stored_name']);
    $html = ($path !== '') ? @file_get_contents($path, false, null, 0, PG_GUARDED_FRAME_MAX_BYTES + 1) : false;

    if (!is_string($html) || (strlen($html) > PG_GUARDED_FRAME_MAX_BYTES)) {
        $refuse();
    }

    // The site's own copy of each library the page names, as for a member.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_chart.php');

    $html = ws_page_with_libraries($html, ws_page_libraries_of((int) $row['file_id']), array(
        'channel_hex' => ws_canvas_chart_channel_tone($context['channel']),
    ));

    pg_guarded_frame_send($html, 'script', lang('Live page'));
    exit;
}

/**
 * The WHERE part of the senders a guest reads: people, guests and the
 * applications of ws_guest_agent_apps(). Pure.
 *
 * @param array  $agent_times ws_guest_agent_times()
 * @param string $alias table prefix with its dot, e.g. 'm.'
 * @return string
 */
function ws_guest_lines_sql($agent_times, $alias = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

    $ids = array();
    $parts = array($alias . "sender_kind IN ('user', 'guest')");

    foreach ($agent_times as $app_id => $times) {
        if (((int) $app_id <= 0) || !$times) {
            continue;
        }

        if ($times === array(array(0, 0))) {
            $ids[] = (int) $app_id;
        } else {
            $parts[] = '(' . $alias . "sender_kind = 'app' AND " . $alias . "sender_id = '" . (int) $app_id . "' AND " . ws_agent_times_sql($times, $alias . 'created_at') . ')';
        }
    }

    if ($ids) {
        $parts[] = '(' . $alias . "sender_kind = 'app' AND " . $alias . 'sender_id IN (' . implode(',', $ids) . '))';
    }

    return (count($parts) === 1) ? $parts[0] : '(' . implode(' OR ', $parts) . ')';
}

/**
 * The WHERE part of the deleted state the guest page reads: kept lines and,
 * once deleted messages leave a trace ($from, ws_message_delete_trace_from()),
 * the ones deleted since, whose trace ws_guest_row_shown() weighs. Pure.
 *
 * @param int    $from
 * @param string $alias table prefix with its dot, e.g. 'm.'
 * @return string
 */
function ws_guest_deleted_sql($from, $alias = '')
{
    if ((int) $from <= 0) {
        return $alias . "deleted_at = 0";
    }

    return '(' . $alias . "deleted_at = 0 OR " . $alias . "deleted_at >= '" . (int) $from . "')";
}

/**
 * How the guest page lists a row it read: a kept line, the bare line "This
 * message was deleted." of a message deleted for everyone after somebody
 * else wrote (ws_message_delete_traces_map()), or nothing. Pure.
 *
 * @param array  $row    id, deleted_at
 * @param bool[] $traces ws_message_delete_traces_map() of the page's rows
 * @return string line | trace | ''
 */
function ws_guest_row_shown($row, $traces)
{
    if ((int) ($row['deleted_at'] ?? 0) === 0) {
        return 'line';
    }

    return !empty($traces[(int) ($row['id'] ?? 0)]) ? 'trace' : '';
}

/**
 * The lines of a conversation a guest page may list, deleted ones among
 * them. Pure.
 *
 * @param int   $channel_id
 * @param int   $floor      ws_guest_room_floor()
 * @param array $agent_times ws_guest_agent_times()
 * @return string SQL
 */
function ws_guest_rows_sql($channel_id, $floor, $agent_times)
{
    return "channel_id = '" . (int) $channel_id . "' AND kind IN ('message', 'decision', 'note', 'task') AND " . ws_guest_lines_sql($agent_times) . "
        AND id > '" . (int) $floor . "'";
}

/**
 * Is there a line of the conversation before this one?
 *
 * @param array $context
 * @param int   $first
 * @return bool
 */
function ws_guest_has_earlier($context, $first)
{
    $channel_id = (int) $context['channel']['id'];

    return ((int) $first > 0) && ((int) db_value("SELECT id FROM ws_messages WHERE "
        . ws_guest_rows_sql($channel_id, ws_guest_room_floor($channel_id), ws_guest_agent_times()) . "
        AND " . ws_guest_deleted_sql(ws_message_delete_trace_from()) . " AND id < '" . (int) $first . "' LIMIT 1") > 0);
}

/**
 * The lines before the first one the guest's page holds, a page at a time:
 * the page opens with the newest ones alone.
 *
 * @param array $context
 * @param int   $before
 * @return array messages, first, more
 */
function ws_guest_earlier($context, $before)
{
    $first = 0;
    $messages = ((int) $before > 0) ? ws_guest_messages($context, 0, 80, array('before' => (int) $before), $first) : array();

    return array('messages' => $messages, 'first' => $first, 'more' => ws_guest_has_earlier($context, $first));
}

/**
 * What the mark a page holds (ws_guest_signature_mark()) says of its last
 * read: the newest message then, and the last change of any. Pure.
 *
 * @param string $signature
 * @return int[] last_id, changed
 */
function ws_guest_signature_read($signature)
{
    $parts = explode('.', (string) $signature);

    return array('last_id' => (int) $parts[0], 'changed' => (int) ($parts[2] ?? 0));
}

/**
 * May the earlier lines a page holds stay over the newest ones it is sent?
 * Not when the conversation was cleared after them, nor when so much was
 * written since the last read that lines between the two are missing. Pure.
 *
 * @param int $from    the first line the page holds
 * @param int $first   the first of the newest lines
 * @param int $last_id the newest message at the page's last read
 * @param int $floor   ws_guest_room_floor()
 * @return bool
 */
function ws_guest_earlier_stays($from, $first, $last_id, $floor)
{
    return ((int) $from > (int) $floor) && ((int) $first > 0) && ((int) $first <= (int) $last_id);
}

/**
 * What changed, since the page's last read, in the earlier lines it holds:
 * the ids, and the ones still shown as they read now. null when the page
 * should let its earlier lines go.
 *
 * @param array  $context
 * @param int    $from      the first line the page holds
 * @param int    $first     the first of the newest lines
 * @param string $signature the mark the page holds
 * @return array|null ids, messages
 */
function ws_guest_earlier_changed($context, $from, $first, $signature)
{
    $channel_id = (int) $context['channel']['id'];
    $floor = ws_guest_room_floor($channel_id);
    $read = ws_guest_signature_read($signature);

    if (!ws_guest_earlier_stays($from, $first, $read['last_id'], $floor)) {
        return null;
    }

    $since = max(1, $read['changed']);
    // A task card changes in ws_tasks and touches no message.
    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE " . ws_guest_rows_sql($channel_id, $floor, ws_guest_agent_times()) . "
        AND id >= '" . (int) $from . "' AND id < '" . (int) $first . "'
        AND (GREATEST(edited_at, deleted_at, touched_at, marked_at) >= '" . $since . "'
            OR (kind = 'task' AND task_id IN (SELECT id FROM ws_tasks WHERE updated_at >= '" . $since . "')))
        ORDER BY id LIMIT 201"));

    if (count($ids) > 200) {
        return null;
    }

    return array('ids' => $ids, 'messages' => empty($ids) ? array() : ws_guest_messages($context, 0, 200, array('ids' => $ids)));
}

/**
 * The messages of the guest's room as the guest reads them: drawn by the
 * same engine the staff's screen uses - formatting, tables, sums, code,
 * titled blocks, checklists - with the files and pictures, the polls and the
 * task cards staff put in the room. What the guest writes is drawn with the
 * few marks a guest may use. The room's system lines are the staff's.
 * The lines of the channel's agents and of the assistants are listed beside
 * people's, under their name and badge, without their change cards, buttons
 * or request lines; their polls and checklists are read, not answered.
 * A message deleted for everyone after somebody else wrote is the bare line
 * "This message was deleted." under its sender and time, as on the panel.
 *
 * @param array $context
 * @param int   $after  only the ones after this id
 * @param int   $limit
 * @param array $span   before: only the ones before this id; ids: only these
 * @param int   $first  set to the first id read, shown or not: what is
 *                      earlier is read before it (ws_guest_earlier())
 * @return array[]
 */
function ws_guest_messages($context, $after = 0, $limit = 80, $span = array(), &$first = 0)
{
    $channel_id = (int) $context['channel']['id'];
    $guest_id = (int) $context['guest']['id'];

    // The current conversation only: what came before a clear is an earlier
    // version the team keeps (eras.php).
    $floor = ws_guest_room_floor($channel_id);
    $agent_apps = ws_guest_agent_apps();
    $agent_times = ws_guest_agent_times();

    // Files sent together are drawn as one message (ws_file_groups.php).
    $group_column = ws_file_group_ready() ? ', file_group' : '';
    $columns = "id, channel_id, deleted_at, parent_id, sender_kind, sender_id, kind, body, task_id, file_id, file_name, edited_at, created_at" . $group_column;
    $where = ws_guest_rows_sql($channel_id, $floor, $agent_times) . " AND " . ws_guest_deleted_sql(ws_message_delete_trace_from());
    $only = ((int) ($span['before'] ?? 0) > 0) ? " AND id < '" . (int) $span['before'] . "'" : '';

    if (isset($span['ids'])) {
        $only .= " AND id IN (" . implode(',', array_merge(array(0), array_map('intval', $span['ids']))) . ")";
    }

    $rows = array_reverse((array) db_items("SELECT " . $columns . "
        FROM ws_messages
        WHERE " . $where . "
        AND id > '" . max((int) $after, $floor) . "'" . $only . "
        ORDER BY id DESC LIMIT " . max(1, min(200, (int) $limit))));

    // A group whose first files fall before the page's newest lines is read
    // whole, under the page's own filter, or its files would be drawn one by
    // one without the head that draws the grid.
    $rows = ws_file_group_whole($rows, max((int) $after, $floor), $columns, $where);
    $first = empty($rows) ? 0 : min(array_map(function ($row) { return (int) $row['id']; }, $rows));

    // A deleted message is listed only where it left its line; the line
    // carries nothing of the message, so only kept lines are read further.
    $traces = ws_message_delete_traces_map(array_filter($rows, function ($row) { return (int) $row['deleted_at'] > 0; }));
    $rows = array_values(array_filter($rows, function ($row) use ($traces) { return ws_guest_row_shown($row, $traces) !== ''; }));
    $rows = ws_titles_as_read(array('id' => 0, 'guest_id' => $guest_id), $rows, 'body');
    $kept = array_values(array_filter($rows, function ($row) { return (int) $row['deleted_at'] === 0; }));

    $all_ids = array_map(function ($row) { return (int) $row['id']; }, $rows);
    $ids = array_map(function ($row) { return (int) $row['id']; }, $kept);
    ws_ai_cards_load();
    $made = ws_ai_made_guest_map($ids, PATH . SOFTWARE_DIRECTORY . '/workspace_guest.php');
    $reactions = array();

    if (!empty($ids)) {
        foreach ((array) db_items("SELECT message_id, sender_kind, sender_id, emoji FROM ws_reactions
            WHERE message_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
            $key = (string) $row['emoji'];
            $message_id = (int) $row['message_id'];

            if (!isset($reactions[$message_id][$key])) {
                $reactions[$message_id][$key] = array('emoji' => $key, 'count' => 0, 'mine' => false);
            }

            $reactions[$message_id][$key]['count']++;

            if (($row['sender_kind'] === 'guest') && ((int) $row['sender_id'] === $guest_id)) {
                $reactions[$message_id][$key]['mine'] = true;
            }
        }
    }

    // MCP agents' answers are kept in their askers' names (mcp_agent.php).
    $mcp = function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map($all_ids) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_answer_model.php');
    $models = ws_answer_models_map(array_column(array_filter($rows, function ($row) {
        return ($row['sender_kind'] === 'app');
    }), 'id'));
    $staff_rows = array_filter($kept, function ($row) { return $row['sender_kind'] !== 'guest'; });
    $refs = ws_guest_refs(array_map(function ($row) { return (string) $row['body']; }, $staff_rows));
    $checks = function_exists('ws_checks_map') ? ws_checks_map($ids) : array();
    $polls = function_exists('ws_polls_map') ? ws_polls_map($ids, array('id' => 0, 'role' => 3, 'member' => false, 'guest_id' => $guest_id)) : array();

    // Approval requests staff made in the room, to read: a guest is never
    // asked (approvals.php).
    $approvals = function_exists('ws_approvals_map') ? ws_approvals_map($ids, array('id' => 0, 'role' => 3, 'member' => false, 'guest_id' => $guest_id,
        'ecommerce' => false, 'contacts' => false, 'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false, 'users' => false)) : array();

    // A checklist that became tasks is ticked by staff: the ticks move them.
    $listed = empty($ids) || !function_exists('ws_task_work_ready') || !ws_task_work_ready() ? array()
        : array_flip(array_map('intval', (array) db_values("SELECT DISTINCT checklist_message_id FROM ws_tasks WHERE checklist_message_id IN (" . implode(',', $ids) . ")")));

    $people = ws_people(array_map(function ($row) { return ($row['sender_kind'] === 'user') ? (int) $row['sender_id'] : 0; }, $rows));
    $forwards = function_exists('ws_forwards_ready') && ws_forwards_ready() ? ws_forward_carried($kept) : array();

    // Readers' highlights made for everyone, drawn read only; a "For me"
    // one is its maker's alone (highlights.php).
    $highlights = ws_highlights_everyone_rows($ids);
    $highlight_people = array();

    if (!empty($highlights)) {
        $highlight_people = ws_people(array_map('intval', array_column(array_merge(...array_values($highlights)), 'user_id')));
    }

    // Files of the page: which are canvases (one query) and which live pages.
    $file_ids = array_values(array_filter(array_map(function ($row) { return (int) $row['file_id']; }, $kept)));
    $canvases = (!empty($file_ids) && function_exists('ws_canvas_message_states')) ? ws_canvas_message_states($file_ids) : array();
    $pages = array();

    pg_picture_load();

    if (!empty($file_ids) && pg_file_versions_ready()) {
        $pages = array_flip(array_map('intval', (array) db_values("SELECT DISTINCT file_id FROM file_versions
            WHERE file_id IN (" . implode(',', array_map('intval', $file_ids)) . ") AND format = 'html'")));
    }

    $page_sizes = array();

    if (!empty($pages)) {
        foreach ((array) db_items("SELECT id, name, size FROM files WHERE id IN (" . implode(',', array_keys($pages)) . ")") as $file) {
            // Only a page the routes wrote: an .html name.
            if (pg_guarded_frame_is_page_name((string) $file['name'])) {
                $page_sizes[(int) $file['id']] = (int) $file['size'];
            }
        }
    }

    $endpoint = PATH . SOFTWARE_DIRECTORY . '/workspace_guest.php';
    $out = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $line = ws_guest_line_sender($row, $agent_times, isset($mcp[$id]));

        if ($line === '') {
            continue;
        }

        $agent = ($line === 'agent');
        $staff = ($line !== 'guest');
        $mine = !$staff && ((int) $row['sender_id'] === $guest_id);
        $body = (string) $row['body'];
        $badge = '';
        $facts = array('role' => '', 'model' => '');
        $gone = '';

        if ($agent && isset($mcp[$id])) {
            // Under the agent's own name, without the line naming its tool.
            $view = ws_mcp_agent_answer_view($mcp[$id], $body);
            $sender = $view['sender'];
            $body = $view['text'];
            $badge = lang('MCP agent');
        } elseif ($agent) {
            $writer = ws_guest_agent_of($agent_apps, $row);
            $sender = array('name' => $writer['name']) + ws_app_sender((int) $row['sender_id'], (int) $row['created_at']);
            $badge = $writer['badge'];
            $gone = (string) ($writer['gone'] ?? '');
            // A model assistant's answer names the model that wrote it, not
            // the one set today.
            $facts = array('role' => (string) $writer['role'], 'model' => !empty($writer['by_answer'])
                ? (string) ($models[$id] ?? '') : (string) $writer['model']);
        } else {
            $sender = $staff ? ($people[(int) $row['sender_id']] ?? null) : ws_guest_sender((int) $row['sender_id']);
        }

        // Deleted after somebody else wrote: under its sender and time, never
        // its words, files or reactions, and nothing to act on.
        if ((int) $row['deleted_at'] > 0) {
            $out[] = array(
                'id'          => $id,
                'mine'        => $mine,
                'staff'       => $staff,
                'agent'       => $agent,
                'badge'       => $badge,
                'role'        => $facts['role'],
                'model'       => $facts['model'],
                'gone'        => $gone,
                'name'        => (string) ($sender['name'] ?? ''),
                'avatar'      => (string) ($sender['avatar'] ?? ''),
                'avatar_kind' => (string) ($sender['avatar_kind'] ?? ''),
                'ai'          => !empty($sender['ai']),
                'initials'    => (string) ($sender['initials'] ?? ''),
                'tone'        => (int) ($sender['tone'] ?? 0),
                'time'        => pg_short_time_text((int) $row['created_at']),
                // A file of a group whose head is listed goes with the head,
                // as on the panel.
                'file_group'  => (int) ($row['file_group'] ?? 0),
                'deleted'     => true,
            );

            continue;
        }

        // An agent's checklist and poll ask the team: a guest reads them.
        $can_tick = ($line === 'person') && !isset($listed[$id]);
        $html = $staff ? ws_render_body($body, ws_agent_deleted_refs($refs, (int) $row['created_at']), $checks[$id] ?? array(), $can_tick) : ws_guest_render($body);

        $message = array(
            'id'        => $id,
            'mine'      => $mine,
            'staff'     => $staff,
            'agent'     => $agent,
            'badge'     => $badge,
            'role'      => $facts['role'],
            'model'     => $facts['model'],
            // The word that its agent was deleted, '' for any other line.
            'gone'      => $gone,
            'name'      => (string) ($sender['name'] ?? ''),
            'avatar'    => (string) ($sender['avatar'] ?? ''),
            'avatar_kind' => (string) ($sender['avatar_kind'] ?? ''),
            'ai'          => !empty($sender['ai']),
            'initials'  => (string) ($sender['initials'] ?? ''),
            'tone'      => (int) ($sender['tone'] ?? 0),
            'html'      => $html,
            'time'      => pg_short_time_text((int) $row['created_at']),
            'edited'    => ((int) $row['edited_at'] > 0),
            'deleted'   => false,
            'parent'    => null,
            'file'      => null,
            // Its file deleted for good: its name and the line, null else.
            'file_gone' => null,
            // The head's id for a file sent with others, 0 alone.
            'file_group' => (int) ($row['file_group'] ?? 0),
            'poll'      => null,
            'approval'  => null,
            'task'      => null,
            'page'      => null,
            'made'      => $agent ? ($made[$id] ?? null) : null,
            'reactions' => array_values($reactions[$id] ?? array()),
            'highlights' => ws_highlights_guest_list($highlights[$id] ?? array(), $html, $highlight_people),
        );

        if ((int) $row['parent_id'] > 0) {
            $quoted = db_item("SELECT id, channel_id, sender_kind, sender_id, body, deleted_at, created_at, kind FROM ws_messages
                WHERE id = '" . (int) $row['parent_id'] . "' AND channel_id = '" . $channel_id . "'");

            $quoted_mcp = is_array($quoted) && function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map(array((int) $quoted['id'])) : array();

            if (ws_guest_quote_reached($quoted, $channel_id, $floor, $agent_times, !empty($quoted_mcp))) {
                $quoted_body = (string) ws_titles_as_read(array('id' => 0, 'guest_id' => $guest_id), array($quoted), 'body')[0]['body'];

                if (!empty($quoted_mcp)) {
                    $quoted_view = ws_mcp_agent_answer_view(current($quoted_mcp), $quoted_body);
                    $quoted_sender = $quoted_view['sender'];
                    $quoted_body = $quoted_view['text'];
                } elseif ($quoted['sender_kind'] === 'app') {
                    $quoted_sender = array('name' => ws_guest_agent_of($agent_apps, $quoted)['name']);
                } else {
                    $quoted_sender = ($quoted['sender_kind'] === 'guest') ? ws_guest_sender((int) $quoted['sender_id']) : current(ws_people(array((int) $quoted['sender_id'])));
                }

                $plain = trim(preg_replace('/\s+/u', ' ', strip_tags(ws_guest_render($quoted_body))));

                $message['parent'] = array(
                    'id'   => (int) $quoted['id'],
                    'name' => (string) ($quoted_sender['name'] ?? ''),
                    'text' => ws_guest_quote_excerpt($plain),
                );
            }
        }

        // A file or a picture staff or an agent put in the room, from the
        // guest's own address: the channel's folder opens to its members
        // only. A canvas is its drawn picture; a live page is not a file here.
        $reached = ws_guest_file_reached($row, $channel_id, $floor, $agent_times, isset($mcp[$id]), isset($pages[(int) $row['file_id']]));

        if ($reached && ((string) db_value("SELECT name FROM files WHERE id = '" . (int) $row['file_id'] . "'") === '')) {
            // Deleted for good. An agent's .html may have been a live page
            // this guest was not shown, and its versions went with it: it
            // is not named.
            if (!$agent || !pg_guarded_frame_is_page_name((string) $row['file_name'])) {
                $message['file_gone'] = array('name' => (string) $row['file_name'], 'text' => lang('This file was deleted.'));
            }
        } elseif ($reached) {
            $canvas = ws_guest_canvas_view($canvases[(int) $row['file_id']] ?? null);

            $message['file'] = array(
                'name'    => (string) $row['file_name'],
                'url'     => $endpoint . '?file=' . $id . (($canvas['v'] !== '') ? '&v=' . $canvas['v'] : ''),
                'kind'    => ws_file_kind($row['file_name']),
                'ext'     => strtolower((string) pathinfo((string) $row['file_name'], PATHINFO_EXTENSION)),
                'canvas'  => $canvas['canvas'],
                'pending' => $canvas['pending'],
            );
        }

        if (isset($polls[$id])) {
            $message['poll'] = ws_guest_poll_view($polls[$id], $agent, time());
        }

        if (isset($approvals[$id])) {
            $approval = $approvals[$id];

            $message['approval'] = array(
                'title'  => (string) $approval['title'],
                'state'  => $approval['open'] ? lang('Approval pending') : ws_guest_approval_outcome($approval['outcome']),
                'open'   => !empty($approval['open']),
                'people' => array_map(function ($person) {
                    return array('name' => (string) $person['name'], 'decision' => (string) $person['decision']);
                }, (array) $approval['people']),
            );
        }

        // A task staff made in the room: what it is and where it stands, to
        // read; the task itself is the staff's.
        if (($row['kind'] === 'task') && ((int) $row['task_id'] > 0) && function_exists('ws_task')) {
            $message['task'] = ws_guest_task_card(ws_task((int) $row['task_id']), $channel_id);
        }

        // An agent's live page: its card, run in the guarded frame from the
        // guest's own address on Open. No source, versions, Undo or download.
        if (isset($pages[(int) $row['file_id']]) && ws_guest_page_reached($row, $channel_id, $floor, $agent_times, true, (int) ($page_sizes[(int) $row['file_id']] ?? 0), PG_GUARDED_FRAME_MAX_BYTES)) {
            $message['page'] = array(
                'name'    => (string) $row['file_name'],
                'by'      => ltrim((string) ws_guest_agent_of($agent_apps, $row)['tag'], '@'),
                'frame'   => $endpoint . '?page=' . $id,
                'sandbox' => pg_guarded_frame_panel_sandbox('script'),
            );
        } elseif (isset($pages[(int) $row['file_id']]) && ((string) $row['sender_kind'] === 'user') && ws_guest_file_reached($row, $channel_id, $floor, $agent_times)) {
            // A page a person made with a connected application never runs
            // for a guest: its name alone, so the line is not left empty.
            $message['page'] = array('name' => (string) $row['file_name'], 'by' => '', 'frame' => '', 'sandbox' => '');
        }

        // An agent's line with nothing a guest reads is left out, and so is a
        // forward without words: its copies are the team's (forward.php).
        if (($agent || isset($forwards[$id])) && (trim(strip_tags($html)) === '') && ($message['poll'] === null) && ($message['file'] === null) && ($message['file_gone'] === null) && ($message['approval'] === null) && ($message['task'] === null) && ($message['page'] === null) && ($message['made'] === null)) {
            continue;
        }

        $out[] = $message;
    }

    return $out;
}

/**
 * A task card as the guest page draws it: the task while it is in the guest's
 * channel, else a line that names nothing of it.
 *
 * @param array|null $task       ws_task(), null for a deleted one
 * @param int        $channel_id the guest's channel
 * @return array title, status, due, open
 */
function ws_guest_task_card($task, $channel_id)
{
    if (!is_array($task) || ((int) ($task['channel_id'] ?? 0) !== (int) $channel_id)) {
        return array('title' => lang('This task is no longer in this channel.'), 'status' => '', 'due' => '', 'open' => true);
    }

    return array(
        'title'  => (string) $task['title'],
        'status' => ws_task_status_label($task['status']),
        'due'    => ((string) ($task['due_date'] ?? '') !== '') ? ws_task_due_label($task) : '',
        'open'   => function_exists('ws_task_is_open') ? ws_task_is_open($task['status']) : true,
    );
}

/**
 * A poll as the guest page draws it (pure): voters by name only, the
 * "Other" row marked with the guest's own words, and no choice where the
 * vote would be refused: an agent's poll (the team's to answer), one taken
 * back, or one past its closing time that nothing has closed yet.
 *
 * @param array $poll  ws_polls_map() entry
 * @param bool  $agent the poll's message is an agent's
 * @param int   $now
 * @return array id, readonly, withdrawn, question, multiple, anonymous, closed, closes, voters, voted, options
 */
function ws_guest_poll_view($poll, $agent, $now)
{
    $options = array();

    foreach ((array) ($poll['options'] ?? array()) as $option) {
        $options[] = array(
            'id'      => (int) $option['id'],
            'label'   => (string) $option['label'],
            'count'   => (int) $option['count'],
            'mine'    => !empty($option['mine']),
            'leading' => !empty($option['leading']),
            'voters'  => array_map(function ($voter) { return (string) $voter['name']; }, (array) ($option['voters'] ?? array())),
            'other'   => !empty($option['other']),
            'my_text' => (string) ($option['my_text'] ?? ''),
            // The words of an anonymous poll (poll_anonymous.php).
            'words'   => array_values((array) ($option['words'] ?? array())),
        );
    }

    $withdrawn = !empty($poll['withdrawn']);
    $closes_at = (int) ($poll['closes_at'] ?? 0);
    $closed = !empty($poll['closed']) || (($closes_at > 0) && ($closes_at <= (int) $now));

    return array(
        'id'        => (int) $poll['id'],
        // An agent's question is the team's to answer (ws_guest_vote()).
        'readonly'  => (bool) $agent || $withdrawn,
        'withdrawn' => $withdrawn,
        // An agent question is called a question (ws_poll_withdrawn_text()).
        'question'  => !empty($poll['agent_question']),
        'multiple'  => !empty($poll['multiple']),
        'anonymous' => !empty($poll['anonymous']),
        'closed'    => $closed,
        'closes'    => (string) ($poll['closes'] ?? ''),
        'voters'    => (int) ($poll['voters'] ?? 0),
        // Not all of them people: the count is said without the word.
        'agents_voted' => (int) ($poll['agent_voters'] ?? 0) > 0,
        'voted'     => !empty($poll['voted']),
        'options'   => $options,
    );
}

/**
 * How a settled approval request ended, in the words of the guest's page.
 *
 * @param string $outcome
 * @return string
 */
function ws_guest_approval_outcome($outcome)
{
    $labels = array(
        'approved'  => lang('Approved'),
        'rejected'  => lang('Rejected'),
        'expired'   => lang('Expired'),
        'withdrawn' => lang('Closed without a decision'),
    );

    return $labels[$outcome] ?? '';
}

/**
 * The first message of a room's current conversation the guest may reach is
 * after this id: what came before a clear is kept for the team (eras.php)
 * and never shown on the guest page.
 *
 * @param int $channel_id
 * @return int
 */
function ws_guest_room_floor($channel_id)
{
    return function_exists('ws_channel_floor') ? (int) ws_channel_floor((int) $channel_id) : 0;
}

/**
 * The WHERE part a guest's request on one message of their room is held to:
 * the room, its current conversation (after $floor), not deleted. Pure.
 *
 * @param int    $channel_id
 * @param int    $floor      ws_guest_room_floor()
 * @param string $alias      table prefix with its dot, e.g. 'm.'
 * @return string
 */
function ws_guest_message_reach_sql($channel_id, $floor, $alias = '')
{
    return $alias . "channel_id = '" . (int) $channel_id . "' AND " . $alias . "id > '" . max(0, (int) $floor) . "' AND " . $alias . "deleted_at = 0";
}

/**
 * Is a message id inside the room's current conversation? Pure.
 *
 * @param int $message_id
 * @param int $floor ws_guest_room_floor()
 * @return bool
 */
function ws_guest_message_in_reach($message_id, $floor)
{
    return ((int) $message_id > 0) && ((int) $message_id > max(0, (int) $floor));
}

/**
 * Is a message a person's own line, not an agent's (an MCP agent's answer is
 * kept in its asker's name)? A guest votes and ticks only on those.
 *
 * @param int $message_id
 * @return bool
 */
function ws_guest_person_line($message_id)
{
    $row = db_item("SELECT sender_kind, sender_id, kind FROM ws_messages WHERE id = '" . (int) $message_id . "'");
    $mcp = function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map(array((int) $message_id)) : array();

    return is_array($row) && (ws_guest_line_sender($row, array(), !empty($mcp)) === 'person');
}

/**
 * Whether a poll takes the guest's vote: its question a message of the
 * guest's room, after its clear floor, not deleted (a deleted question takes
 * no vote, as in the panel and the API: ws_poll_vote_check()). Pure.
 *
 * @param array|null $poll       channel_id, message_id
 * @param array|null $message    the poll's message: id, channel_id, deleted_at
 * @param int        $channel_id the guest's room
 * @param int        $floor      ws_guest_room_floor()
 * @return bool
 */
function ws_guest_poll_reached($poll, $message, $channel_id, $floor)
{
    if (!is_array($poll) || !is_array($message) || ((int) $channel_id <= 0)) {
        return false;
    }

    return ((int) ($poll['channel_id'] ?? 0) === (int) $channel_id)
        && ((int) ($message['id'] ?? 0) === (int) ($poll['message_id'] ?? 0))
        && ((int) ($message['channel_id'] ?? 0) === (int) $channel_id)
        && ((int) ($message['deleted_at'] ?? 0) === 0)
        && ws_guest_message_in_reach((int) $message['id'], $floor);
}

/**
 * The guest's vote in a poll of their room, replacing the one before; an
 * empty choice takes it back.
 *
 * @param array $context
 * @param int   $poll_id
 * @param int[] $option_ids
 * @param string $other_text the words on the "Other" row
 * @param bool   $told       the page said that an anonymous poll shows them
 * @return array ok, error
 */
function ws_guest_vote($context, $poll_id, $option_ids, $other_text = '', $told = true)
{
    $poll = function_exists('ws_poll') ? ws_poll((int) $poll_id) : null;
    $message = $poll ? db_item("SELECT id, channel_id, deleted_at FROM ws_messages WHERE id = '" . (int) $poll['message_id'] . "'") : null;

    if (!ws_guest_votes_ready() || !ws_guest_poll_reached($poll, is_array($message) ? $message : null, (int) $context['channel']['id'], ws_guest_room_floor($context['channel']['id']))) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    // An agent's poll asks the team, never a guest (ws_guest_messages()); an
    // agent question is never a guest's to answer (agent_question.php).
    if (ws_agent_question_is($poll) || !ws_guest_person_line((int) $poll['message_id'])) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return array('ok' => false, 'error' => lang('The poll was taken back.'));
    }

    if (((int) $poll['closed_at'] > 0) || (((int) $poll['closes_at'] > 0) && ((int) $poll['closes_at'] <= time()))) {
        return array('ok' => false, 'error' => lang('The poll is closed.'));
    }

    // The same choice as a person's vote (interact.php): an option staff left
    // out while the page still showed it refuses the vote, rather than
    // leaving an empty choice that would take the earlier vote back.
    $valid = array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "'"));
    $choice = ws_poll_vote_choice($option_ids, $valid, (int) $poll['multiple'] === 1);

    if (!$choice['ok']) {
        return array('ok' => false, 'error' => lang('That option is no longer in the poll.'));
    }

    $chosen = $choice['chosen'];
    $guest_id = (int) $context['guest']['id'];
    // The "Other" row takes the guest's own words (poll_parts.php).
    $other_id = ws_poll_other_id((int) $poll['id']);
    $text = ws_poll_other_text($other_text);
    $worded = ws_poll_other_check($chosen, $other_id, $text);

    if (!$worded['ok']) {
        return array('ok' => false, 'error' => $worded['error']);
    }

    $untold = ws_poll_words_untold($poll, $text, $told);

    if ($untold !== '') {
        return array('ok' => false, 'error' => $untold);
    }

    require_once(dirname(__FILE__) . '/poll_vote_write.php');
    $written = ws_poll_vote_write((int) $poll['id'], 0, $guest_id, $chosen, $other_id, $text);

    if (!$written['ok']) {
        return array('ok' => false, 'error' => $written['error']);
    }

    ws_message_touch($poll['message_id']);

    return array('ok' => true, 'error' => '');
}

/**
 * The guest ticks an item of a checklist staff wrote in the room, or clears
 * it. Not one that became tasks: those ticks are the staff's.
 *
 * @param array $context
 * @param int   $message_id
 * @param int   $item
 * @param bool  $checked
 * @param string $mark  the item's words as its box carries them (ws_checklist_mark())
 * @return array ok, error
 */
function ws_guest_check($context, $message_id, $item, $checked, $mark = '')
{
    $message = db_item("SELECT * FROM ws_messages
        WHERE id = '" . (int) $message_id . "' AND " . ws_guest_message_reach_sql($context['channel']['id'], ws_guest_room_floor($context['channel']['id'])) . "
        AND sender_kind = 'user'");

    // An MCP agent's answer is kept in its asker's name: its list is the agent's.
    if (!is_array($message) || !ws_guest_votes_ready() || !function_exists('ws_checklist_items') || !ws_guest_person_line((int) $message['id'])) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (function_exists('ws_task_work_ready') && ws_task_work_ready()
        && ((int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE checklist_message_id = '" . (int) $message['id'] . "'") > 0)) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $items = ws_checklist_items($message['body']);
    $item = ws_checklist_item_now((string) $message['body'], (int) $item, (string) $mark);

    if (!isset($items[$item])) {
        return array('ok' => false, 'error' => lang('That item is no longer in the list.'));
    }

    db("INSERT INTO ws_checks (message_id, item, checked, user_id, guest_id, updated_at)
        VALUES ('" . (int) $message['id'] . "', '" . $item . "', '" . ($checked ? 1 : 0) . "', 0, '" . (int) $context['guest']['id'] . "', '" . time() . "')
        ON DUPLICATE KEY UPDATE checked = VALUES(checked), user_id = VALUES(user_id), guest_id = VALUES(guest_id), updated_at = VALUES(updated_at)"
        // A tick an application gave before is the guest's now.
        . ((function_exists('ws_checks_app_ready') && ws_checks_app_ready()) ? ", app_id = 0" : ''));

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Do polls and checklists know a guest's vote and tick (5.112)?
 *
 * @return bool
 */
function ws_guest_votes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_guests_ready()
            && pg_schema_has('ws_poll_votes', 'guest_id') && pg_schema_has('ws_checks', 'guest_id');
    }

    return $ready;
}

/**
 * Sends the guest a file staff put in their room, or one an agent's answer
 * there made (assistant_channel_cards.php), or answers 404.
 *
 * @param array|null $context
 * @param int        $message_id
 * @param int        $made_id    the made file, 0 for the message's own
 */
function ws_guest_file_send($context, $message_id, $made_id = 0)
{
    // MySQL 8 reserves STORED: the stored name is aliased stored_name.
    $channel_id = $context ? (int) $context['channel']['id'] : 0;
    $row = $context ? db_item("SELECT m.id, m.channel_id, m.deleted_at, m.created_at, m.sender_kind, m.sender_id, m.kind, m.file_id, m.file_name, f.name AS stored_name
        FROM ws_messages m
        INNER JOIN files f ON f.id = m.file_id
        WHERE m.id = '" . (int) $message_id . "' AND " . ws_guest_message_reach_sql($channel_id, ws_guest_room_floor($channel_id), 'm.') . "
        AND m.file_id > 0") : null;

    // Only the file of a line the guest page lists: a person's, an agent's
    // (never another application's), not a live page.
    if (is_array($row)) {
        $mcp = function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map(array((int) $row['id'])) : array();
        $page = ws_page_is_page((int) $row['file_id']);

        if (!ws_guest_file_reached($row, $channel_id, ws_guest_room_floor($channel_id), ws_guest_agent_times(), !empty($mcp), $page)) {
            $row = null;
        }
    }

    if ($context && ((int) $made_id > 0)) {
        ws_ai_cards_load();
        $row = db_item("SELECT id, channel_id, deleted_at, created_at, sender_kind, sender_id, kind FROM ws_messages
            WHERE id = '" . (int) $message_id . "' AND " . ws_guest_message_reach_sql($channel_id, ws_guest_room_floor($channel_id)));
        $name = (is_array($row) && ws_guest_quote_reached($row, $channel_id, ws_guest_room_floor($channel_id), ws_guest_agent_times()))
            ? ws_ai_made_guest_file((int) $row['id'], (int) $made_id) : '';
        $row = ($name !== '') ? array('stored_name' => $name, 'file_name' => $name) : null;
    }

    // The local file, or a copy of one moved to the object store: the guest
    // page streams it, the store's address is never shown to a guest.
    $path = is_array($row) ? pg_file_reader_path(basename((string) $row['stored_name'])) : '';

    if ($path === '') {
        http_response_code(404);
        exit;
    }

    // Shown in the page: pictures, sound, video and PDF. Anything else, and
    // anything a browser could run (HTML, SVG), is downloaded.
    $name = (string) $row['file_name'];
    $type = ws_file_type($name);
    $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

    header('Content-Type: ' . $type['mime']);
    header('Content-Disposition: ' . ($type['inline'] ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    pg_send_nosniff();
    header('Cache-Control: private, max-age=3600');

    // A player asks for a sound or a video in parts, and an iPhone plays
    // nothing that is not answered so (includes/http_range.php).
    $answer = pg_http_file_answer((string) ($_SERVER['HTTP_RANGE'] ?? ''), (string) ($_SERVER['HTTP_IF_RANGE'] ?? ''), array(), (int) filesize($path));

    http_response_code($answer['status']);

    foreach ($answer['headers'] as $header) {
        header($header);
    }

    // The page goes on asking for news while a long film is on its way.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    pg_http_send_file_part($path, $answer['first'], $answer['length']);
    exit;
}

/**
 * Is the guest writing too fast? A second between messages, twenty a
 * minute, three hundred a day.
 *
 * @param array $context
 * @return bool
 */
function ws_guest_rate_limited($context)
{
    $guest_id = (int) $context['guest']['id'];
    $now = time();
    $last = db_item("SELECT
            MAX(created_at) AS last_at,
            SUM(created_at > '" . ($now - 60) . "') AS minute,
            SUM(created_at > '" . ($now - 86400) . "') AS day
        FROM ws_messages WHERE sender_kind = 'guest' AND sender_id = '" . $guest_id . "' AND created_at > '" . ($now - 86400) . "'");

    return is_array($last) && (((int) $last['last_at'] >= $now) || ((int) $last['minute'] >= 20) || ((int) $last['day'] >= 300));
}

/**
 * The WHERE part of the kinds of line a guest answers ('reply') or leaves
 * an emoji on ('react'): every line the guest page offers it on. An answer
 * is quoted back only from a message, a decision or a note
 * (ws_guest_quote_reached()); an emoji goes on a task card too, as on the
 * panel. Pure.
 *
 * @param string $what  reply | react
 * @param string $alias table prefix with its dot, e.g. 'm.'
 * @return string
 */
function ws_guest_kinds_sql($what, $alias = '')
{
    $kinds = array('message', 'decision', 'note');

    if ($what === 'react') {
        $kinds[] = 'task';
    }

    return $alias . "kind IN ('" . implode("', '", $kinds) . "')";
}

/**
 * A message from the guest, into their room. Staff in the room hear about
 * it in their inbox (one notice until they have read it).
 *
 * @param array  $context
 * @param string $text
 * @param int    $parent_id
 * @return array ok, error, message_id
 */
function ws_guest_send($context, $text, $parent_id = 0)
{
    $text = ws_guest_clean_text($text);

    if ($text === '') {
        return array('ok' => false, 'error' => lang('The message is empty.'), 'message_id' => 0);
    }

    if (ws_guest_rate_limited($context)) {
        return array('ok' => false, 'error' => lang('You are sending messages too quickly. Please wait a moment.'), 'message_id' => 0);
    }

    $channel = $context['channel'];
    $guest = $context['guest'];
    $parent_id = (int) $parent_id;

    // Only a message of the current conversation: one from before a clear
    // is never quoted back to the guest.
    if (($parent_id > 0) && ((int) db_value("SELECT COUNT(*) FROM ws_messages
        WHERE id = '" . $parent_id . "' AND " . ws_guest_message_reach_sql($channel['id'], ws_guest_room_floor($channel['id'])) . " AND " . ws_guest_kinds_sql('reply') . "
        AND " . ws_guest_lines_sql(ws_guest_agent_times())) === 0)) {
        $parent_id = 0;
    }

    $now = time();

    db("INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, created_at)
        VALUES ('" . (int) $channel['id'] . "', '" . $parent_id . "', 'guest', '" . (int) $guest['id'] . "', 'message', '" . e($text) . "', '" . $now . "')");

    $message_id = (int) mysqli_insert_id(db::$con);

    if ($message_id <= 0) {
        return array('ok' => false, 'error' => lang('The message could not be saved.'), 'message_id' => 0);
    }

    db("UPDATE ws_channels SET last_message_id = '" . $message_id . "', last_message_at = '" . $now . "' WHERE id = '" . (int) $channel['id'] . "'");

    foreach ((array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "' AND notify <> 'none'") as $user_id) {
        ws_notify((int) $user_id, 'guest_message', array('channel_id' => (int) $channel['id'], 'actor_id' => 0));
    }

    // The scheduled actions waiting for a guest to write (watch.php).
    if (function_exists('ws_event')) {
        ws_event('workspace.guest.message', array(
            'id'         => $message_id,
            'message_id' => $message_id,
            'channel_id' => (int) $channel['id'],
            'guest_id'   => (int) $guest['id'],
            'guest'      => (string) $guest['name'],
            'text'       => $text,
        ));
    }

    return array('ok' => true, 'error' => '', 'message_id' => $message_id);
}

/**
 * The guest leaves an emoji on a message of their room, or takes it back.
 *
 * @param array  $context
 * @param int    $message_id
 * @param string $emoji
 * @return array ok, error
 */
function ws_guest_react($context, $message_id, $emoji)
{
    $emoji = (string) $emoji;

    if (!in_array($emoji, explode(',', WS_GUEST_EMOJI), true)) {
        return array('ok' => false, 'error' => lang('That is not an emoji.'));
    }

    $message = db_item("SELECT id FROM ws_messages
        WHERE id = '" . (int) $message_id . "' AND " . ws_guest_message_reach_sql($context['channel']['id'], ws_guest_room_floor($context['channel']['id'])) . "
        AND " . ws_guest_kinds_sql('react') . " AND " . ws_guest_lines_sql(ws_guest_agent_times()));

    if (!is_array($message)) {
        return array('ok' => false, 'error' => lang('That message could not be found.'));
    }

    $where = "message_id = '" . (int) $message['id'] . "' AND sender_kind = 'guest' AND sender_id = '" . (int) $context['guest']['id'] . "' AND emoji = '" . e($emoji) . "'";

    if ((int) db_value("SELECT COUNT(*) FROM ws_reactions WHERE " . $where) > 0) {
        db("DELETE FROM ws_reactions WHERE " . $where);
    } else {
        db("INSERT IGNORE INTO ws_reactions (message_id, sender_kind, sender_id, emoji, created_at)
            VALUES ('" . (int) $message['id'] . "', 'guest', '" . (int) $context['guest']['id'] . "', '" . e($emoji) . "', '" . time() . "')");
    }

    if (function_exists('ws_message_touch')) {
        ws_message_touch($message['id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The choices of how long a timed link is valid, for the screens.
 *
 * @return array[] v (seconds), t (label)
 */
function ws_guest_duration_options()
{
    $out = array();

    foreach (pg_short_link_durations() as $seconds => $label) {
        if ($seconds <= WS_GUEST_LONGEST) {
            $out[] = array('v' => (string) $seconds, 't' => $label);
        }
    }

    return $out;
}

/**
 * What the workspace screen needs to offer a conversation with a guest.
 *
 * @param array $viewer
 * @return array
 */
function ws_guests_js_config($viewer)
{
    if (!ws_can_host_guests($viewer)) {
        return array('can_host' => false, 'durations' => array());
    }

    return array('can_host' => true, 'durations' => ws_guest_duration_options());
}

/**
 * A mark that changes whenever anything the guest reads in the room does:
 * a message written, edited, deleted, marked or answered with an emoji. The
 * guest's page asks with the mark it has and is sent the messages only when
 * it no longer holds.
 *
 * @param array $context
 * @return string
 */
function ws_guest_signature($context)
{
    $channel_id = (int) $context['channel']['id'];
    $row = db_item("SELECT MAX(id) AS last_id, COUNT(*) AS total,
            MAX(GREATEST(edited_at, deleted_at, touched_at, marked_at)) AS changed
        FROM ws_messages WHERE channel_id = '" . $channel_id . "'");

    // A task card's state, title and due date change in ws_tasks and touch
    // no message: the sum of its tasks' times grows with every change.
    $tasks = function_exists('ws_task') ? (int) db_value("SELECT SUM(t.updated_at) FROM ws_messages m
        INNER JOIN ws_tasks t ON t.id = m.task_id
        WHERE m.channel_id = '" . $channel_id . "' AND m.kind = 'task' AND m.task_id > 0 AND m.deleted_at = 0 AND " . ws_task_live_sql('t') . "
        AND m.id > '" . ws_guest_room_floor($channel_id) . "'") : 0;

    return ws_guest_signature_mark(is_array($row) ? $row : null, $tasks);
}

/**
 * The mark ws_guest_signature() answers: the room's messages and, after a
 * dot, its task cards' times when it has any. Pure.
 *
 * @param array|null $row   last_id, total, changed
 * @param int        $tasks the sum of the task cards' updated_at
 * @return string
 */
function ws_guest_signature_mark($row, $tasks)
{
    if (!is_array($row)) {
        return '';
    }

    return (int) ($row['last_id'] ?? 0) . '.' . (int) ($row['total'] ?? 0) . '.' . (int) ($row['changed'] ?? 0) . (((int) $tasks > 0) ? '.' . (int) $tasks : '');
}

/**
 * The room as the guest's page draws it: who they are, the staff in it and,
 * when the mark it holds is out of date, the messages.
 *
 * @param array  $context
 * @param string $signature  what the page holds
 * @param int    $call_after the newest call signal id the page holds
 * @param array  $held       earlier lines the page holds: from, the first of
 *                           them, and signature, the mark of its last read
 * @return array
 */
function ws_guest_state($context, $signature = '', $call_after = 0, $held = array())
{
    $channel = $context['channel'];
    $now = ws_guest_signature($context);
    $staff = array();

    // The head draws the first four faces: a channel of the whole team
    // shared with a guest sends no more of its members than that.
    foreach (ws_people(array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY joined_at LIMIT 4"))) as $person) {
        $staff[] = array('name' => (string) $person['name'], 'avatar' => (string) $person['avatar'], 'avatar_kind' => (string) $person['avatar_kind'],
            'initials' => (string) $person['initials'], 'tone' => (int) $person['tone']);
    }

    $shared = !ws_channel_is_guest($channel);

    $state = array(
        'status'    => 'ok',
        'csrf'      => (string) $context['session']['csrf'],
        'guest'     => (string) $context['guest']['name'],
        'topic'     => (string) $channel['topic'],
        // A channel of the team: its name is the page's title. Reading only:
        // the page has no writing box and no buttons that change anything.
        'title'     => $shared ? '#' . (string) $channel['name'] : '',
        'read_only' => ws_guest_reads_only($context['guest']),
        'privacy'   => $shared ? lang('The team of the site reads what you write here.') : lang('Only the people of the site in this conversation read what you write here.'),
        'staff'     => $staff,
        'signature' => $now,
        'same'      => ($signature !== '') && ($signature === $now),
    );

    if (!$state['same']) {
        $first = 0;
        $state['messages'] = ws_guest_messages($context, 0, 80, array(), $first);
        $state['first'] = $first;
        $state['more'] = ws_guest_has_earlier($context, $first);

        if (!empty($held['from'])) {
            $state['earlier'] = ws_guest_earlier_changed($context, $held['from'], $first, $held['signature']);
        }
    }

    // The room's live call and the guest's signals in it; nothing is asked
    // while no call is live on the site (calls.php).
    $call_part = function_exists('ws_call_live_part') ? ws_call_live_part(ws_call_party_guest($context), (int) $channel['id'], (int) $call_after) : null;

    if ($call_part !== null) {
        $state['call'] = $call_part;
    }

    return $state;
}

/**
 * One request of the guest's page (workspace_guest.php).
 *
 * claim (token, switch): the token taken, a session opened; while the
 * browser is in another guest's room, status ask until switch is 1. hello: the session this
 * browser already has, if any. state (signature, call_after), earlier
 * (before): the lines before one, send (text, parent_id, send_key), react (message_id, emoji), vote (poll_id, option_ids), check
 * (message_id, item, checked), call_join (call_id), call_leave (call_id),
 * call_signal (call_id, to_member_id, kind, body), call_sync (call_after, ice_until):
 * with the session and its csrf. from: the first line of a page that holds
 * earlier lines, with its signature.
 *
 * @param string $action
 * @param array  $request
 * @return array
 */
function ws_guest_handle($action, $request)
{
    $ended = array('status' => 'ended', 'message' => lang('This conversation is not open to you any more. If you still need it, ask for a new link.'));

    if ($action === 'claim') {

        // Opening links is counted by address: a run of guesses meets the
        // firewall long before it meets a token. Per subject (the /64 for
        // IPv6, or each address of one sender has its own allowance), and
        // not for an address shared by every visitor (waf_ip_is_counted()).
        $ws_guest_ip = function_exists('waf_client_ip') ? (string) waf_client_ip() : '';

        if (($ws_guest_ip !== '') && function_exists('waf_rate_exceeded') && function_exists('waf_ip_subject') && function_exists('waf_ip_is_counted')
            && waf_ip_is_counted($ws_guest_ip) && waf_rate_exceeded(waf_ip_subject($ws_guest_ip), 'ws_guest_open', 10, 60)) {
            return array('status' => 'error', 'message' => lang('Too many attempts. Please wait a minute and try again.'));
        }

        // A browser that is already in a room goes on in it, but for another
        // guest's link that would be taken: the person is asked first, and
        // the link is spent only once they chose it (ws_guest_claim_choice()).
        $token = ws_guest_request_text($request['token'] ?? '');
        $context = ws_guest_context();
        $held = null;

        if ($context) {
            $link = ws_guest_link_for_token($token);
            $guest = $link ? ws_guest($link['ws_guest_id']) : null;
            $channel = $guest ? ws_channel($guest['channel_id']) : null;
            $choice = ws_guest_claim_choice($context, $link, ws_guest_refusal($link, $guest, $channel), ws_guest_switch_asked($request));

            if ($choice === 'ask') {
                return array('status' => 'ask', 'message' => lang('You are in another conversation in this browser. If you open this one you leave the other; to go back to it you will need a new link.'));
            }

            if ($choice === 'switch') {
                $held = $context['session'];
                $context = null;
            }
        }

        if (!$context) {
            $claimed = ws_guest_claim($token);

            if (!$claimed['ok']) {
                return array('status' => 'refused', 'message' => $claimed['error']);
            }

            // The session left behind is closed once the new link is taken,
            // so a link spent by another browser meanwhile loses no room;
            // the old cookie value opens nothing after this.
            if ($held) {
                db("UPDATE ws_guest_sessions SET ended_at = '" . time() . "' WHERE id = '" . (int) $held['id'] . "' AND ended_at = 0");
            }

            $context = ws_guest_context_fresh();
        }

        return $context ? ws_guest_state($context) : $ended;
    }

    $context = ws_guest_context();

    // A browser that was in the room and is not any more is told so; one
    // that never was is asked for its link.
    if ($action === 'hello') {
        return $context ? ws_guest_state($context) : (isset($_COOKIE[WS_GUEST_COOKIE]) ? $ended : array('status' => 'none'));
    }

    if (!$context) {
        return $ended;
    }

    if (!hash_equals((string) $context['session']['csrf'], ws_guest_request_text($request['csrf'] ?? ''))) {
        return array('status' => 'error', 'message' => lang('The page has expired. Please reload it.'));
    }

    if (in_array($action, array('send', 'react', 'vote', 'check'), true) && ws_guest_reads_only($context['guest'])) {
        return array('status' => 'error', 'message' => lang('This conversation was shared with you to read only.'));
    }

    $signature = ws_guest_request_text($request['signature'] ?? '');
    $held = array('from' => (int) ($request['from'] ?? 0), 'signature' => $signature);

    switch ($action) {

        case 'state':
            return ws_guest_state($context, $signature, (int) ($request['call_after'] ?? 0), $held);

        case 'earlier':
            return array('status' => 'ok') + ws_guest_earlier($context, (int) ($request['before'] ?? 0));

        // A guest joins the room's live call, leaves it and sends its
        // connection messages; it never starts one (calls.php).
        case 'call_join':
            $joined = ws_call_join(ws_call_party_guest($context), $context['channel'], (int) ($request['call_id'] ?? 0), !empty($request['again']));

            return $joined['ok'] ? array('status' => 'ok', 'call_id' => $joined['call_id'], 'member_id' => $joined['member_id'], 'ice' => ws_call_member_ice())
                : array('status' => 'error', 'message' => $joined['error'], 'code' => (string) ($joined['code'] ?? ''));

        // The look of a guest in the call, every second: the room's call
        // and the signals sent to the guest, nothing of the conversation.
        // A live member's relay credentials are renewed before they expire,
        // as on the panel (ws_call_sync).
        case 'call_sync':
            $part = function_exists('ws_call_live_part')
                ? ws_call_live_part(ws_call_party_guest($context), (int) $context['channel']['id'], (int) ($request['call_after'] ?? 0)) : null;
            $answer = array('status' => 'ok', 'call' => $part);

            if ($part && !empty($part['member_id']) && ws_call_ice_renew_due((int) ($request['ice_until'] ?? 0), time())) {
                $answer['ice'] = ws_call_member_ice();
            }

            return $answer;

        case 'call_leave':
            $left = ws_call_leave(ws_call_party_guest($context), (int) ($request['call_id'] ?? 0), (int) ($request['member_id'] ?? 0));

            return array('status' => 'ok', 'ended' => $left['ended']);

        case 'call_signal':
            $sent = ws_call_signal_send(ws_call_party_guest($context), (int) ($request['call_id'] ?? 0), (int) ($request['to_member_id'] ?? 0),
                ws_guest_request_text($request['kind'] ?? ''), ws_guest_request_text($request['body'] ?? ''), (int) ($request['member_id'] ?? 0));

            return $sent['ok'] ? array('status' => 'ok', 'signal_id' => $sent['signal_id']) : array('status' => 'error', 'message' => $sent['error']);

        case 'send':
            // Sent again after its answer was lost, it is the same message.
            require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

            $sent = pg_panel_sent_once('ws_guest_send', $request, (int) $context['guest']['id'], function () use ($context, $request) {
                $sent = ws_guest_send($context, ws_guest_request_text($request['text'] ?? ''), (int) ($request['parent_id'] ?? 0));

                return $sent['ok'] ? array('status' => 'success') : array('status' => 'error', 'message' => $sent['error']);
            });

            return ($sent['status'] === 'success') ? ws_guest_state($context, '', 0, $held) : array('status' => 'error', 'message' => $sent['message']);

        case 'react':
            $reacted = ws_guest_react($context, (int) ($request['message_id'] ?? 0), ws_guest_request_text($request['emoji'] ?? ''));

            return $reacted['ok'] ? ws_guest_state($context, '', 0, $held) : array('status' => 'error', 'message' => $reacted['error']);

        case 'vote':
            $voted = ws_guest_vote($context, (int) ($request['poll_id'] ?? 0), (array) ($request['option_ids'] ?? array()), ws_guest_request_text($request['other_text'] ?? ''), !empty($request['other_shown']));

            return $voted['ok'] ? ws_guest_state($context, '', 0, $held) : array('status' => 'error', 'message' => $voted['error']);

        case 'check':
            $ticked = ws_guest_check($context, (int) ($request['message_id'] ?? 0), (int) ($request['item'] ?? 0), !empty($request['checked']), (string) ($request['mark'] ?? ''));

            return $ticked['ok'] ? ws_guest_state($context, '', 0, $held) : array('status' => 'error', 'message' => $ticked['error']);
    }

    return array('status' => 'error', 'message' => lang('Invalid request.'));
}

/**
 * The guest behind this request, read again: right after a claim the cookie
 * is set for the next request, not in this one.
 *
 * @return array|null
 */
function ws_guest_context_fresh()
{
    if (!empty($GLOBALS['ws_guest_claimed_secret'])) {
        $_COOKIE[WS_GUEST_COOKIE] = $GLOBALS['ws_guest_claimed_secret'];
    }

    return ws_guest_context(true);
}

/**
 * The texts of the guest's page.
 *
 * @return array key => text
 */
function ws_guest_page_strings()
{
    return array(
        'title'        => lang('Conversation'),
        'loading'      => lang('Opening the conversation…'),
        'placeholder'  => lang('Write a message'),
        'send'         => lang('Send'),
        'reply'        => lang('Reply'),
        'react'        => lang('Add a reaction'),
        'cancel'       => lang('Cancel'),
        'bold'         => lang('Bold'),
        'italic'       => lang('Italic'),
        'strike'       => lang('Strikethrough'),
        'you'          => lang('You'),
        'edited'       => lang('edited'),
        'deleted'      => lang('This message was deleted.'),
        'empty'        => lang('No messages yet. Write the first one.'),
        'empty_read'   => lang('No messages yet.'),
        'no_link'      => lang('Open the link you were sent to join the conversation.'),
        'switch_open'  => lang('Open this conversation'),
        'switch_stay'  => lang('Stay in the previous one'),
        'error'        => lang('Something went wrong. Please try again.'),
        'no_files'     => lang('Files cannot be added here. Send the file to the team another way, for example by e-mail.'),
        'try_again'    => lang('Try again'),
        'earlier'      => lang('Earlier messages'),
        'offline'      => lang('The connection was lost. Trying again…'),
        'hint'         => lang('Enter sends, Shift+Enter starts a new line.'),
        'download'     => lang('Download'),
        'group_files'  => ws_js_template('{var:1} file{suffix:1}', 1),
        'group_more_files' => ws_js_template('{var:1} more file{suffix:1}', 1),
        'task'         => lang('Task'),
        'preview_not_ready' => lang('The preview is not ready yet.'),
        'page_team'    => lang('Live page. Only the team can open it.'),
        'page_by'      => ws_js_template('Live page by @{var:1}. It is the agent\'s work, not the site\'s.', 1),
        'page_open'    => lang('Open page'),
        'page_close'   => lang('Close'),
        'page_full_screen' => lang('Full screen'),
        'poll_voters'  => ws_js_template('{var:1} people voted', 1),
        'poll_voters_one' => lang('1 person voted'),
        'poll_voters_all' => ws_js_template('{var:1} voted', 1),
        'poll_closed'  => lang('The poll is closed.'),
        'poll_closes'  => ws_js_template('Closes {var:1}', 1),
        'poll_multiple' => lang('You can choose more than one.'),
        'poll_taken_back' => lang('The asker took this poll back.'),
        'question_taken_back' => lang('The question was taken back.'),
        'poll_other'   => lang('Write your own answer'),
        'poll_other_shown' => lang('Your words are shown to everyone without your name.'),
        'approval'     => lang('Approval request'),
        'privacy'      => lang('Only the people of the site in this conversation read what you write here.'),
        'read_only'    => lang('This conversation was shared with you to read only.'),
        'readonly_badge' => lang('Read only'),
    );
}

/**
 * The texts of the guest page's call: its bar under the head and the call
 * window's (assets/js/workspace_calls.js).
 *
 * @return array key => text
 */
function ws_guest_call_strings()
{
    return array(
        'call_on'       => lang('A call is on in this conversation.'),
        'call_on_video' => lang('A video call is on in this conversation.'),
    ) + ws_call_js_strings();
}

/**
 * The texts of the guest room's parts on the channel screen.
 *
 * @return array key => text
 */
function ws_guests_js_strings()
{
    return array(
        'guest_start'        => lang('Talk with a guest'),
        'guest_start_help'   => lang('A room of its own for a conversation with somebody who has no account: a customer, a supplier. Everything written in it is read by the guest. Only staff can be in it.'),
        'guest_name'         => lang('Name of the guest'),
        'guest_topic'        => lang('Topic (optional)'),
        'guest_mode'         => lang('Link'),
        'guest_mode_once'    => lang('One-time: the first browser that opens it holds the room'),
        'guest_mode_timed'   => lang('Timed: valid until a time you choose'),
        'guest_duration'     => lang('Valid for'),
        'guest_staff'        => lang('Staff in the room'),
        'guest_create'       => lang('Start the conversation'),
        'guest_link_help'    => lang('Send this address to the guest yourself. It is shown only now; if it is lost, give a new link.'),
        'guest_link_done'    => lang('Close'),
        'guest_copy'         => lang('Copy'),
        'guest_copied'       => lang('Copied'),
        'guest_banner'       => ws_js_template('A guest is in this room: {var:1}. Everything written here is read by them.', 1),
        'guest_ended'        => ws_js_template('The conversation with {var:1} has ended. A new link opens the room again.', 1),
        'guest_seen'         => ws_js_template('Last here: {var:1}', 1),
        'guest_online'       => lang('Here now'),
        'guest_hidden'       => lang('The guest sees what is written and put in this room as you do - files, pictures, tables, polls - and can answer, vote and tick; they cannot add any of it.'),
        'guest_relink'       => lang('New link'),
        'guest_relink_help'  => lang('A new link closes the one given before and the browsers that came in by it.'),
        'guest_relink_make'  => lang('Make the link'),
        'guest_end'          => lang('End the conversation'),
        'guest_end_confirm'  => lang('End the conversation? The guest\'s link and session are closed and the room is archived. A new link opens it again.'),
        'guest_ended_toast'  => lang('The conversation has ended.'),
        'guest_badge'        => lang('Guest'),
        'cm_guests'          => (lang(array('string' => 'Guests (invited)', 'if_known' => true)) ?? lang('Guests')),
        'share_start'        => lang('Share with a link'),
        'share_help'         => lang('Somebody without an account reads this channel\'s conversation through a link: earlier messages, files and pictures in it, polls and task cards. Nothing else of the workspace opens to them. The agents and assistants still answer the team here, and the guest reads their answers; a guest\'s message asks none of them.'),
        'share_access'       => lang('What they may do'),
        'share_read'         => lang('Read only'),
        'share_read_help'    => lang('They read the conversation as it goes on; they cannot write, react or vote.'),
        'share_write'        => lang('Read and write'),
        'share_write_help'   => lang('They also write, answer, leave an emoji, vote and tick, as a guest of a room does.'),
        'share_create'       => lang('Make the link'),
        'share_bar'          => ws_js_template('This channel is shared outside the team: {var:1}. They read everything written in the conversation.', 1),
        'share_bar_closed'   => lang('This channel was shared outside the team; no link is open now.'),
        'share_read_badge'   => lang('reads'),
        'share_write_badge'  => lang('reads and writes'),
        'share_manage'       => lang('Manage'),
        'share_end'          => lang('Stop sharing'),
        'share_end_confirm'  => ws_js_template('Stop sharing this channel with {var:1}? Their link and session are closed; the channel stays as it is.', 1),
        'share_ended_toast'  => lang('The channel is no longer shared with them.'),
        'share_add'          => lang('Share with somebody else'),
    );
}
