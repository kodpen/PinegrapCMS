<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who hears of a leave on the plan. Somebody else entered,
 * changed or removed it: the person it is about gets a line in their inbox.
 * The person changed or removed one somebody entered for them: whoever
 * entered it does. Nobody is told of what they did themselves, and a save
 * that changes nothing tells nobody.
 *
 * The days stand beside the line (ws_scheduled_notices), as numbers and not
 * as a sentence: a removed leave has no row left to read them from.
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
 * The kinds of inbox line a leave writes.
 *
 * @return string[]
 */
function ws_leave_kinds()
{
    return array('leave_entered', 'leave_changed', 'leave_removed');
}

/**
 * A leave about named people as the lines tell it, before or after a save;
 * null for any other plan item. Pure.
 *
 * @param array $event  a ws_events row
 * @param int[] $people the people it names
 * @return array|null maker, people, start, end, title, note
 */
function ws_leave_state($event, $people)
{
    if (($event['kind'] !== 'leave') || ($event['scope'] !== 'people')) {
        return null;
    }

    return array(
        'maker'  => (int) $event['created_by'],
        'people' => array_values(array_map('intval', (array) $people)),
        'start'  => date('Y-m-d', (int) $event['starts_at']),
        'end'    => date('Y-m-d', (int) $event['ends_at']),
        'title'  => (string) $event['title'],
        'note'   => (string) $event['note'],
    );
}

/**
 * Who hears of it, and with which line. Pure.
 *
 * @param int        $actor_id who saved or removed it
 * @param array|null $before   ws_leave_state(), null when there was no leave
 * @param array|null $after    ws_leave_state(), null when there is none now
 * @return array user id => kind
 */
function ws_leave_news($actor_id, $before, $after)
{
    $actor_id = (int) $actor_id;
    $old = ($before !== null) ? $before['people'] : array();
    $new = ($after !== null) ? $after['people'] : array();
    $moved = false;
    $news = array();

    foreach (array('start', 'end', 'title', 'note') as $field) {
        $moved = $moved || (($before !== null) && ($after !== null) && ($before[$field] !== $after[$field]));
    }

    foreach ($new as $user_id) {
        if (!in_array($user_id, $old, true)) {
            $news[$user_id] = 'leave_entered';
        } elseif ($moved) {
            $news[$user_id] = 'leave_changed';
        }
    }

    foreach (array_diff($old, $new) as $user_id) {
        $news[$user_id] = 'leave_removed';
    }

    // The person changed their own leave: whoever entered it for them hears.
    if (in_array($actor_id, $old, true) && !isset($news[$before['maker']])) {
        if (!in_array($actor_id, $new, true)) {
            $news[$before['maker']] = 'leave_removed';
        } elseif ($moved) {
            $news[$before['maker']] = 'leave_changed';
        }
    }

    unset($news[$actor_id]);

    return $news;
}

/**
 * Writes the lines of ws_leave_news(). A line about the same leave still
 * unread goes first, so one stands and names the days of now; days that
 * moved before the first line was read stay "entered".
 *
 * @param array      $viewer
 * @param int        $event_id
 * @param array|null $before ws_leave_state()
 * @param array|null $after  ws_leave_state()
 */
function ws_leave_tell($viewer, $event_id, $before, $after)
{
    $news = ws_leave_news($viewer['id'], $before, $after);
    $queued = false;

    if (!function_exists('ws_notify') || !ws_meetings_ready()) {
        return;
    }

    $about = " AND event_id = '" . (int) $event_id . "' AND kind IN ('" . implode("','", ws_leave_kinds()) . "') AND read_at = 0";

    // What the actor was told of it is answered by what they did, also when
    // nobody else is to hear of it: their own leave, which somebody changed.
    if (($before !== null) && ($before !== $after)) {
        ws_inbox_delete("user_id = '" . (int) $viewer['id'] . "'" . $about);
    }

    if (empty($news)) {
        return;
    }

    foreach ($news as $user_id => $kind) {
        if (!ws_is_team_member($user_id)) {
            continue;
        }

        $unread = "user_id = '" . (int) $user_id . "'" . $about;

        if (($kind === 'leave_changed') && db_value("SELECT id FROM ws_inbox WHERE " . $unread . " AND kind = 'leave_entered' AND actor_id = '" . (int) $viewer['id'] . "' LIMIT 1")) {
            $kind = 'leave_entered';
        }

        $known = ($kind === 'leave_changed') ? ws_leave_days_known($unread) : null;
        ws_inbox_delete($unread);

        // The device waits for the words beside the line.
        $inbox_id = ws_notify($user_id, $kind, array('event_id' => (int) $event_id, 'actor_id' => (int) $viewer['id'], 'separate' => true, 'batch' => true));

        if ($inbox_id <= 0) {
            continue;
        }

        $queued = true;

        if (pg_schema_has('ws_scheduled_notices', 'inbox_id')) {
            db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
                VALUES ('" . (int) $inbox_id . "', 0, '" . e(json_encode(ws_leave_told_of($user_id, $kind, $before, $after, $known), JSON_UNESCAPED_UNICODE)) . "', '" . time() . "')");
        }
    }

    ws_push_batch_done($queued);
}

/**
 * The days of a leave as the reader of an unread "changed" line last knew
 * them: those it says the leave had, its own when only the words changed.
 *
 * @param string $unread the condition of the reader's unread lines of the leave
 * @return array|null first and last day; null without such a line
 */
function ws_leave_days_known($unread)
{
    if (!pg_schema_has('ws_scheduled_notices', 'inbox_id')) {
        return null;
    }

    $notice = db_item("SELECT text FROM ws_scheduled_notices
        WHERE inbox_id = (SELECT MAX(id) FROM ws_inbox WHERE " . $unread . " AND kind = 'leave_changed')");
    $told = is_array($notice) ? json_decode((string) $notice['text'], true) : null;

    return is_array($told) ? ($told['was'] ?? $told['days'] ?? null) : null;
}

/**
 * What stands beside a line: the days and the title, the days before when
 * they moved, and whether the reader is who the leave is about. Pure.
 *
 * @param int        $user_id the reader
 * @param string     $kind
 * @param array|null $before
 * @param array|null $after
 * @param array|null $known  ws_leave_days_known(), null when the days before are those
 * @return array days, title, own, was (only when the days moved)
 */
function ws_leave_told_of($user_id, $kind, $before, $after, $known = null)
{
    $state = (($kind === 'leave_removed') || ($after === null)) ? $before : $after;
    $told = array(
        'days'  => array($state['start'], $state['end']),
        'title' => mb_substr($state['title'], 0, 255),
        'own'   => in_array((int) $user_id, $state['people'], true),
    );

    $known = ($known !== null) ? $known : ($before ? array($before['start'], $before['end']) : $told['days']);

    if (($kind === 'leave_changed') && ($known !== $told['days'])) {
        $told['was'] = $known;
    }

    return $told;
}

/**
 * The words of a line. Pure but for the language.
 *
 * @param string $kind
 * @param string $actor the name of who did it
 * @param array  $told  ws_leave_told_of(), empty when nothing stands beside it
 * @return array title, body
 */
function ws_leave_line($kind, $actor, $told)
{
    $own = !isset($told['own']) || $told['own'];

    if ($kind === 'leave_entered') {
        $title = lang(array('string' => '{var:1} entered a leave for you', 'vars' => $actor));
    } elseif ($kind === 'leave_removed') {
        $title = $own
            ? lang(array('string' => '{var:1} removed your leave', 'vars' => $actor))
            : lang(array('string' => '{var:1} removed the leave you entered for them', 'vars' => $actor));
    } else {
        $title = $own
            ? lang(array('string' => '{var:1} changed your leave', 'vars' => $actor))
            : lang(array('string' => '{var:1} changed the leave you entered for them', 'vars' => $actor));
    }

    $body = '';

    if (isset($told['days'])) {
        $body = ws_day_range_label($told['days'][0], $told['days'][1]);

        if (isset($told['was'])) {
            $body = lang(array('string' => '{var:1} (was {var:2})', 'vars' => array($body, ws_day_range_label($told['was'][0], $told['was'][1]))));
        }

        $body .= ((string) ($told['title'] ?? '') !== '') ? ' · ' . $told['title'] : '';
    }

    return array('title' => $title, 'body' => $body);
}

/**
 * A leave's inbox line (ws_inbox_describe()): it opens the leave on the Work
 * Calendar, or the calendar once the leave is gone.
 *
 * @param array  $row   ws_inbox row
 * @param string $actor the name of who did it
 * @param string $base  the panel's address
 * @return array title, body, url, icon
 */
function ws_leave_inbox_describe($row, $actor, $base)
{
    // Read ahead with the other lines of a list (rows_ahead.php), or here.
    $notice = ws_row_ahead('notice', (int) ($row['id'] ?? 0));
    $event = ws_row_ahead('event', (int) ($row['event_id'] ?? 0));

    if ($notice === false) {
        $notice = pg_schema_has('ws_scheduled_notices', 'inbox_id')
            ? db_item("SELECT text FROM ws_scheduled_notices WHERE inbox_id = '" . (int) ($row['id'] ?? 0) . "'") : null;
    }

    if ($event === false) {
        $event = db_item("SELECT starts_at FROM ws_events WHERE id = '" . (int) ($row['event_id'] ?? 0) . "'");
    }

    $told = is_array($notice) ? json_decode((string) $notice['text'], true) : null;
    $starts_at = is_array($event) ? (int) $event['starts_at'] : 0;

    return ws_leave_line((string) $row['kind'], $actor, is_array($told) ? $told : array()) + array(
        'url'  => $base . 'workspace_calendar.php' . (($starts_at > 0) ? '?month=' . date('Y-m', $starts_at) . '&event=' . (int) $row['event_id'] : ''),
        'icon' => 'bi-calendar-week',
    );
}
