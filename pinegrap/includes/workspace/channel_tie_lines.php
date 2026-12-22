<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the lines a channel gets when something is tied to it or taken
 * away from it (a mailbox, a workflow table, a GitHub repository, a flow's
 * home), the line a mailbox's own room gets when its readers change, and the
 * line a guest's channel gets when the guest's link runs out by itself.
 *
 * Each line is a system line (ws_message_system()): it rings nobody, is not
 * counted as unread (the count leaves sender_kind 'system' out) and wakes no
 * agent. It is written by the function that makes the change, so the screen
 * and the API write the same line. An archived channel gets none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** cron_runs row whose time is the end of the stretch the last look for links that ran out covered. */
define('WS_GUEST_LINK_RAN_OUT_MARK', 'workspace_guest_links_ran_out');

/** How often the Workspace's tick looks for guest links that ran out, in seconds. */
define('WS_GUEST_LINK_RAN_OUT_EVERY', 300);

/** How far back a late look still writes, in seconds: a job stopped for a week does not fill channels with old news. */
define('WS_GUEST_LINK_RAN_OUT_LOOKBACK', 172800);

/** How many links one look reads at most. */
define('WS_GUEST_LINK_RAN_OUT_BATCH', 200);

/**
 * Which channels a tie's change writes into, and which way: the one it left
 * gets the "taken away" line, the one it came to the "tied" line; a move
 * writes in both, and a home kept as it was writes nothing. Pure.
 *
 * @param int $from the channel it was tied to, 0 for none
 * @param int $to   the channel it is tied to now, 0 for none
 * @return array[] each: channel_id, way (away | tied), away first
 */
function ws_channel_tie_plan($from, $to)
{
    $from = max(0, (int) $from);
    $to = max(0, (int) $to);

    if ($from === $to) {
        return array();
    }

    $plan = array();

    if ($from > 0) {
        $plan[] = array('channel_id' => $from, 'way' => 'away');
    }

    if ($to > 0) {
        $plan[] = array('channel_id' => $to, 'way' => 'tied');
    }

    return $plan;
}

/**
 * The sentence of a tie's line, with its Turkish. The thing's name is a
 * table's or a flow's name, in quotes; a mailbox's address and a
 * repository's owner/name stand as they are.
 *
 * @param string $kind     mailbox | table | repository | flow
 * @param string $way      tied | away
 * @param int    $actor_id who made the change
 * @param string $name
 * @return string '' for a kind or way it does not know
 */
function ws_channel_tie_sentence($kind, $way, $actor_id, $name)
{
    $vars = array('<@user:' . (int) $actor_id . '>', ws_channel_tie_name($name));
    $tied = ($way === 'tied');

    if (!$tied && ($way !== 'away')) {
        return '';
    }

    switch ((string) $kind) {
        case 'mailbox':
            return $tied
                ? lang(array('string' => '{var:1} tied the mailbox {var:2} to this channel.', 'vars' => $vars))
                : lang(array('string' => '{var:1} took the mailbox {var:2} away from this channel.', 'vars' => $vars));

        case 'table':
            return $tied
                ? lang(array('string' => '{var:1} tied the table “{var:2}” to this channel.', 'vars' => $vars))
                : lang(array('string' => '{var:1} took the table “{var:2}” away from this channel.', 'vars' => $vars));

        case 'repository':
            return $tied
                ? lang(array('string' => '{var:1} tied the GitHub repository {var:2} to this channel.', 'vars' => $vars))
                : lang(array('string' => '{var:1} took the GitHub repository {var:2} away from this channel.', 'vars' => $vars));

        case 'flow':
            return $tied
                ? lang(array('string' => '{var:1} tied the flow “{var:2}” to this channel.', 'vars' => $vars))
                : lang(array('string' => '{var:1} took the flow “{var:2}” away from this channel.', 'vars' => $vars));
    }

    return '';
}

/**
 * A thing's name as a line carries it: one line, no mention tag, an @ that
 * starts a word kept from pinging anybody (an address keeps its own), at
 * most $length characters. Pure.
 *
 * @param string $name
 * @param int    $length
 * @return string
 */
function ws_channel_tie_name($name, $length = 120)
{
    $name = (string) preg_replace('~[\x00-\x1F\x7F]+~u', ' ', (string) $name);
    $name = (string) preg_replace('~<@[a-z]+:\d+>~i', '', $name);
    $name = (string) preg_replace('~(^|\s)@~u', '$1＠', $name);
    $name = trim((string) preg_replace('~\s+~u', ' ', $name));

    return (mb_strlen($name) > $length) ? mb_substr($name, 0, $length - 1) . '…' : $name;
}

/**
 * Whether a channel takes a tie's line: a public or private channel that is
 * not archived. A mailbox's own room, a direct conversation, a guest's room
 * and a talk with an assistant get none. Pure.
 *
 * @param array|null $channel ws_channels row
 * @return bool
 */
function ws_channel_tie_takes_line($channel)
{
    return is_array($channel)
        && in_array((string) ($channel['kind'] ?? ''), array('public', 'private'), true)
        && ((int) ($channel['archived_at'] ?? 0) === 0);
}

/**
 * Writes the lines of a tie's change: the channel it left and the one it
 * came to, each where it takes a line.
 *
 * @param string $kind     mailbox | table | repository | flow
 * @param int    $from     the channel it was tied to, 0 for none
 * @param int    $to       the channel it is tied to now, 0 for none
 * @param int    $actor_id who made the change
 * @param string $name     the mailbox's address, the table's, the repository's or the flow's name
 * @return int lines written
 */
function ws_channel_tie_lines($kind, $from, $to, $actor_id, $name)
{
    $written = 0;

    // A line names who made the change; a run with nobody signed in writes none.
    if ((int) $actor_id <= 0) {
        return 0;
    }

    foreach (ws_channel_tie_plan($from, $to) as $step) {
        $channel = ws_channel((int) $step['channel_id']);

        if (!ws_channel_tie_takes_line($channel)) {
            continue;
        }

        $body = ws_channel_tie_sentence($kind, $step['way'], $actor_id, $name);

        if ($body !== '') {
            ws_message_system((int) $channel['id'], $body);
            $written++;
        }
    }

    return $written;
}

/**
 * The lines of a mailbox's own room when its readers change: one for the
 * people who now read it, one for the people who no longer do. Pure but for
 * lang().
 *
 * @param int[] $added
 * @param int[] $removed
 * @return string[]
 */
function ws_mail_room_reader_sentences($added, $removed)
{
    $people = function ($ids) {
        return implode(', ', array_map(function ($id) {
            return '<@user:' . (int) $id . '>';
        }, array_values(array_unique(array_map('intval', (array) $ids)))));
    };

    $lines = array();

    if ($added) {
        $lines[] = lang(array('string' => '{var:1} now read this mailbox.', 'vars' => $people($added)));
    }

    if ($removed) {
        $lines[] = lang(array('string' => '{var:1} no longer read this mailbox.', 'vars' => $people($removed)));
    }

    return $lines;
}

/**
 * Writes a room's reader lines, unless the room is archived.
 *
 * @param array $room ws_channels row of kind mailbox
 * @param array $plan ws_mail_room_plan(): add, remove
 * @return int lines written
 */
function ws_mail_room_reader_lines($room, $plan)
{
    if (!is_array($room) || ((int) ($room['archived_at'] ?? 0) > 0)) {
        return 0;
    }

    $lines = ws_mail_room_reader_sentences((array) ($plan['add'] ?? array()), (array) ($plan['remove'] ?? array()));

    foreach ($lines as $line) {
        ws_message_system((int) $room['id'], $line);
    }

    return count($lines);
}

/**
 * Whether a guest's link ran out by itself within a look's stretch: a timed
 * link, the guest's last one, whose time fell after the stretch began and
 * by now, of a share nobody ended. A link a person took back (a new link,
 * Stop sharing, End the conversation) was told by that person's line. Pure.
 *
 * @param array $facts mode, expires_at, newer (a later link of the guest
 *                     exists), ended_at (the guest's), from, now
 * @return bool
 */
function ws_guest_link_ran_out($facts)
{
    $expires = (int) ($facts['expires_at'] ?? 0);

    return ((string) ($facts['mode'] ?? '') === 'timed')
        && empty($facts['newer'])
        && ((int) ($facts['ended_at'] ?? 0) === 0)
        && ($expires > (int) ($facts['from'] ?? 0))
        && ($expires <= (int) ($facts['now'] ?? 0));
}

/**
 * The stretch's start of the last look, from cron_runs; 0 before the first
 * look, null when it cannot be read.
 *
 * @return int|null
 */
function ws_guest_links_ran_out_mark()
{
    if (!isset(db::$con) || !db::$con) {
        return null;
    }

    $result = @mysqli_query(db::$con, "SELECT last_run_at FROM cron_runs WHERE job_name = '" . WS_GUEST_LINK_RAN_OUT_MARK . "'");

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_assoc($result);

    return is_array($row) ? (int) $row['last_run_at'] : 0;
}

/**
 * The Workspace's tick: writes "The link of … ran out." into the channel of
 * each guest whose timed link ran out since the last look. The stretch is
 * claimed by a guarded update of its mark, so two ticks at once write each
 * line once. The first look only sets the mark: links that ran out before
 * it get no line.
 *
 * @param int $limit
 * @return int lines written
 */
function ws_guest_links_ran_out_run($limit = WS_GUEST_LINK_RAN_OUT_BATCH)
{
    if (!ws_enabled() || !ws_guests_ready()) {
        return 0;
    }

    $mark = ws_guest_links_ran_out_mark();
    $now = time();

    if (($mark === null) || ($mark > ($now - WS_GUEST_LINK_RAN_OUT_EVERY))) {
        return 0;
    }

    if ($mark === 0) {
        db("INSERT INTO cron_runs (job_name, last_run_at) VALUES ('" . WS_GUEST_LINK_RAN_OUT_MARK . "', '" . $now . "')
            ON DUPLICATE KEY UPDATE last_run_at = IF(last_run_at = 0, VALUES(last_run_at), last_run_at)");

        return 0;
    }

    db("UPDATE cron_runs SET last_run_at = '" . $now . "'
        WHERE job_name = '" . WS_GUEST_LINK_RAN_OUT_MARK . "' AND last_run_at = '" . (int) $mark . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return 0;
    }

    $from = max((int) $mark, $now - WS_GUEST_LINK_RAN_OUT_LOOKBACK);

    $rows = (array) db_items("SELECT l.id, l.link_mode, l.expires_at, g.id AS guest_id, g.name, g.channel_id, g.ended_at,
            (SELECT COUNT(*) FROM short_links n WHERE n.destination_type = 'workspace_guest' AND n.ws_guest_id = g.id AND n.id > l.id) AS newer
        FROM short_links l
        JOIN ws_guests g ON g.id = l.ws_guest_id
        WHERE l.destination_type = 'workspace_guest' AND l.link_mode = 'timed'
        AND l.expires_at > '" . (int) $from . "' AND l.expires_at <= '" . $now . "'
        ORDER BY l.expires_at, l.id LIMIT " . max(1, (int) $limit));

    $written = 0;

    foreach ($rows as $row) {
        $facts = array(
            'mode'       => (string) $row['link_mode'],
            'expires_at' => (int) $row['expires_at'],
            'newer'      => (int) $row['newer'] > 0,
            'ended_at'   => (int) $row['ended_at'],
            'from'       => $from,
            'now'        => $now,
        );

        if (!ws_guest_link_ran_out($facts)) {
            continue;
        }

        $channel = ws_channel((int) $row['channel_id']);

        if (!is_array($channel) || ((int) $channel['archived_at'] > 0)) {
            continue;
        }

        ws_message_system((int) $channel['id'], lang(array('string' => 'The link of {var:1} ran out.', 'vars' => ws_channel_tie_name((string) $row['name']))));
        $written++;
    }

    return $written;
}
