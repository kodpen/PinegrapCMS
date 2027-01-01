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
 * The days a person's leaves cover as a whole, of their own, their
 * department's and the company's. Pure.
 *
 * @param array[] $events      ws_events_between() rows
 * @param int     $user_id
 * @param int[]   $departments the person's departments
 * @return array[] [first day, last day] of each leave, Y-m-d
 */
function ws_leave_spans($events, $user_id, $departments)
{
    $spans = array();

    foreach ((array) $events as $event) {
        if (($event['kind'] !== 'leave') || !ws_event_applies($event, $user_id, $departments)) {
            continue;
        }

        $first = date('Y-m-d', (int) $event['starts_at']);
        $last = date('Y-m-d', (int) $event['ends_at']);

        // A leave by the hour leaves the rest of its first and last day.
        if ((int) $event['all_day'] !== 1) {
            $first = ((int) $event['starts_at'] === strtotime($first . ' 00:00:00')) ? $first : ws_leave_day_beside($first, 1);
            $last = ((int) $event['ends_at'] >= strtotime($last . ' 23:59:00')) ? $last : ws_leave_day_beside($last, -1);
        }

        if ($first <= $last) {
            $spans[] = array($first, $last);
        }
    }

    return $spans;
}

/**
 * The day after or before a day, counted on UTC's clock, where no day is
 * shorter than another. Pure.
 *
 * @param string $day Y-m-d
 * @param int    $by  1 or -1
 * @return string
 */
function ws_leave_day_beside($day, $by)
{
    return gmdate('Y-m-d', strtotime($day . ' UTC') + ((int) $by * 86400));
}

/**
 * The days of these ranges that none of the others holds, whatever their
 * length. Pure.
 *
 * @param array[] $spans [first day, last day]
 * @param array[] $taken [first day, last day]
 * @return array[] [first day, last day], in the order given
 */
function ws_leave_spans_left($spans, $taken)
{
    foreach ($taken as $other) {
        $left = array();

        foreach ($spans as $span) {
            if (($other[1] < $span[0]) || ($other[0] > $span[1])) {
                $left[] = $span;
                continue;
            }

            if ($span[0] < $other[0]) {
                $left[] = array($span[0], ws_leave_day_beside($other[0], -1));
            }

            if ($span[1] > $other[1]) {
                $left[] = array(ws_leave_day_beside($other[1], 1), $span[1]);
            }
        }

        $spans = $left;
    }

    return $spans;
}

/**
 * Would this leave make nobody away on a day they are not away on already?
 * A leave made shorter, or saved with the days and people it had, gives no
 * leave and is never said to: somebody back early can say so. Pure.
 *
 * @param int[]      $people who it is for
 * @param array      $days   first and last day
 * @param array|null $before ws_leave_state() of the leave being changed
 * @param array      $others user id => ws_leave_spans() of their other leaves
 * @return bool
 */
function ws_leave_adds_nothing($people, $days, $before, $others)
{
    $given = false;

    foreach ($people as $user_id) {
        if (ws_leave_spans_left(array($days), $others[$user_id] ?? array())) {
            return false;
        }

        $had = (($before !== null) && in_array((int) $user_id, $before['people'], true)) ? array(array($before['start'], $before['end'])) : array();
        $given = $given || ws_leave_spans_left(array($days), $had);
    }

    return $given;
}

/**
 * The days these people's leaves cover.
 *
 * @param int[]  $user_ids
 * @param string $from      Y-m-d
 * @param string $to        Y-m-d
 * @param int    $except_id a plan item left out
 * @return array user id => ws_leave_spans()
 */
function ws_leave_spans_of($user_ids, $from, $to, $except_id = 0)
{
    $events = array_filter(ws_events_between($from, $to), function ($event) use ($except_id) {
        return (int) $event['id'] !== (int) $except_id;
    });
    $spans = array();

    foreach (ws_users_department_ids($user_ids) as $user_id => $departments) {
        $spans[$user_id] = ws_leave_spans($events, $user_id, $departments);
    }

    return $spans;
}

/**
 * Why a leave is not written: everybody it names is away on all its days by
 * another leave. It says no more than ws_assignment_check() tells whoever may
 * plan for these people.
 *
 * @param int[]      $people  who it is for, those on the team
 * @param string     $start   Y-m-d
 * @param string     $end     Y-m-d
 * @param array|null $current the ws_events row being changed
 * @return string a sentence for each person, '' when it is written
 */
function ws_leave_covered_refusal($people, $start, $end, $current)
{
    $people = array_values(array_map('intval', $people));
    $event_id = (int) ($current['id'] ?? 0);

    if (empty($people) || !ws_leave_adds_nothing($people, array($start, $end),
        ($current !== null) ? ws_leave_state($current, ws_event_named_ids($event_id)) : null,
        ws_leave_spans_of($people, $start, $end, $event_id))) {
        return '';
    }

    $names = ws_people($people);

    return implode(' ', array_map(function ($user_id) use ($names, $start, $end) {
        return lang(array('string' => '{var:1} is already away on {var:2}.', 'vars' => array($names[$user_id]['name'] ?? '', ws_day_range_label($start, $end))));
    }, $people));
}

/**
 * The days that became free when a leave was removed or its days moved, where
 * another leave still covers some of those it lost. Pure.
 *
 * @param array      $had    first and last day before
 * @param array|null $has    first and last day now, null when it is gone
 * @param array[]    $others ws_leave_spans() as they are now
 * @return array[]|null [first day, last day] of each run, empty when none
 *                      became free; null when no other leave covers any
 */
function ws_leave_freed($had, $has, $others)
{
    $lost = ws_leave_spans_left(array($had), ($has !== null) ? array($has) : array());
    $free = ws_leave_spans_left($lost, $others);

    return ($free === $lost) ? null : $free;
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

        $known = ($kind !== 'leave_entered') ? ws_leave_days_known($unread) : null;
        $free = ($kind !== 'leave_entered') ? ws_leave_freed_for($user_id, (int) $viewer['id'], $kind, $before, $after, $known) : null;

        // Away on every day as before: nothing to tell, and a line that said
        // otherwise goes.
        if (ws_leave_untold($kind, $before, $after, $known, $free)) {
            ws_inbox_delete($unread . (($kind === 'leave_changed') ? " AND kind = 'leave_changed'" : ''));
            continue;
        }

        ws_inbox_delete($unread);

        // The device waits for the words beside the line.
        $inbox_id = ws_notify($user_id, $kind, array('event_id' => (int) $event_id, 'actor_id' => (int) $viewer['id'], 'separate' => true, 'batch' => true));

        if ($inbox_id <= 0) {
            continue;
        }

        $queued = true;

        if (pg_schema_has('ws_scheduled_notices', 'inbox_id')) {
            db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
                VALUES ('" . (int) $inbox_id . "', 0, '" . e(json_encode(ws_leave_told_of($user_id, $kind, $before, $after, $known, $free), JSON_UNESCAPED_UNICODE)) . "', '" . time() . "')");
        }
    }

    ws_push_batch_done($queued);
}

/**
 * ws_leave_freed() for the reader of a line: of their own days, or for
 * whoever entered the leave, of the person who changed it. One who may not
 * plan for that person any more is not told of another leave of theirs.
 *
 * @param int        $user_id  the reader
 * @param int        $actor_id who did it
 * @param string     $kind     leave_changed or leave_removed
 * @param array      $before
 * @param array|null $after
 * @param array|null $known    ws_leave_days_known()
 * @return array[]|null
 */
function ws_leave_freed_for($user_id, $actor_id, $kind, $before, $after, $known)
{
    $about = in_array((int) $user_id, $before['people'], true) ? (int) $user_id : $actor_id;

    if (($about !== (int) $user_id) && !ws_can_assign_to(ws_rights_for_id($user_id), array($about))) {
        return null;
    }

    $had = $known ?? array($before['start'], $before['end']);
    $spans = ws_leave_spans_of(array($about), $had[0], $had[1]);

    return ws_leave_freed($had, ($kind === 'leave_removed') ? null : array($after['start'], $after['end']), $spans[$about] ?? array());
}

/**
 * Is a line left unwritten: no day became free, none was added and the words
 * are the same? Pure.
 *
 * @param string       $kind
 * @param array|null   $before
 * @param array|null   $after
 * @param array|null   $known ws_leave_days_known()
 * @param array[]|null $free  ws_leave_freed()
 * @return bool
 */
function ws_leave_untold($kind, $before, $after, $known, $free)
{
    if ($free !== array()) {
        return false;
    }

    return ($kind === 'leave_removed')
        || (($before['title'] === $after['title']) && ($before['note'] === $after['note'])
            && !ws_leave_spans_left(array(array($after['start'], $after['end'])), array($known ?? array($before['start'], $before['end']))));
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
 * @param array[]|null $free ws_leave_freed()
 * @return array days, title, own, was (only when the days moved), free (only
 *               when another leave covers some of the days lost)
 */
function ws_leave_told_of($user_id, $kind, $before, $after, $known = null, $free = null)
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

    if ($kind === 'leave_removed') {
        $told['days'] = $known;
    }

    if ($free !== null) {
        $told['free'] = $free;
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

        // Another leave covers some of the days lost: only those that became
        // free stand here, beside the days a moved leave brought.
        if (isset($told['free'])) {
            $free = implode(', ', array_map(function ($span) {
                return ws_day_range_label($span[0], $span[1]);
            }, $told['free']));

            if ($kind === 'leave_removed') {
                $body = $free;
            } elseif ($free !== '') {
                $free = lang(array('string' => 'No longer away: {var:1}', 'vars' => $free));
                $body = ws_leave_spans_left(array($told['days']), array($told['was'] ?? $told['days'])) ? $body . ' · ' . $free : $free;
            }
        } elseif (isset($told['was'])) {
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
