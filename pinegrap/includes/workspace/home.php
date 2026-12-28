<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the overview: the page a person lands on when they have not
 * pinned a channel, and whenever they come back to it from the sidebar. It
 * greets them by the hour and tells them what waits for them (replies,
 * mentions, approvals, read receipts), their tasks due today or before,
 * today's calendar, what happened in their channels, the latest decisions,
 * the channels they could join, and what this place is for.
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
 * How far back replies are looked for, in messages: the overview is about
 * what is recent, and a reply is found by joining a message to the one it
 * answers.
 */
define('WS_HOME_REPLY_WINDOW', 20000);

/**
 * Everything the overview shows.
 *
 * @param array $viewer
 * @param mixed $table_ids the Data tables the person opened last, as the
 *                         browser kept them (ws_home_table_ids())
 * @return array
 */
function ws_home($viewer, $table_ids = array())
{
    $me = (int) $viewer['id'];
    $person = ws_people(array($me));
    $today = date('Y-m-d');

    // The tasks read the person's own day, as My Tasks does, and so do the
    // greeting and the date beside it; the calendar keeps the site's.
    $tasks_day = ws_task_reader_today();
    $counts = ws_tasks_due_counts($me, $tasks_day);

    $timeline = ws_timeline($viewer, ws_timeline_filters(array()), null, 5);

    // Somebody who has never written anything is shown what this place is
    // for; the others see it folded.
    $written = (int) db_value("SELECT id FROM ws_messages WHERE sender_kind = 'user' AND sender_id = '" . $me . "' LIMIT 1");

    // Coming up, the pressing first: urgent and high tasks due within a week
    // (or overdue) lead, the rest follow by their due date, the undated last.
    $coming = ws_home_coming_filters($tasks_day);
    $hot = ws_tasks_list($viewer, $coming[0]);
    $tasks = array();
    $shown = array();

    foreach (array_merge($hot, ws_tasks_list($viewer, $coming[1]), ws_tasks_list($viewer, $coming[2])) as $task) {
        if ((count($tasks) < 5) && !isset($shown[(int) $task['id']])) {
            $tasks[] = $task;
            $shown[(int) $task['id']] = true;
        }
    }

    // Due today or before, as the my-day route reads them (api_day.php):
    // the ones due today always among the six shown, the card tells how
    // many more there are.
    $due_filters = ws_home_due_filters($tasks_day, 6);
    $due = ws_home_due_pick(array_merge(ws_tasks_list($viewer, $due_filters['today']), ws_tasks_list($viewer, $due_filters['overdue'])), $tasks_day, 6);

    // The pressing ones as the urgent list of My Tasks counts them (urgent
    // and high, due within a week or overdue), not only the five shown.
    $hot_count = (int) db_value("SELECT COUNT(DISTINCT t.id) FROM ws_tasks t
        INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . $me . "'
        WHERE t.status IN ('todo', 'doing', 'waiting') AND t.priority IN ('urgent', 'high') AND " . ws_task_live_sql('t') . "
        AND t.due_date IS NOT NULL AND t.due_date > '0000-00-00'
        AND t.due_date <= '" . e(ws_tasks_soon_last_day(7, $tasks_day)) . "'");

    // The unread messages and mentions of the joined channels, as the
    // sidebar counts them.
    $channels = ws_channels_for($viewer);
    $unread = 0;
    $mentions = 0;

    foreach ($channels as $channel) {
        if ($channel['joined']) {
            $unread += (int) $channel['unread'];
            $mentions += (int) $channel['mentions'];
        }
    }

    // Approval requests and read receipts waiting for the person
    // (approvals.php, acks.php): all of them counted, five of each shown.
    $approvals = function_exists('ws_approvals_waiting') ? ws_approvals_waiting($viewer, 50) : array();
    $acks = function_exists('ws_acks_waiting') ? ws_acks_waiting($viewer, 20) : array();
    // Agent questions asked of the person and not answered yet (agent_question.php).
    $questions = function_exists('ws_agent_questions_for') ? ws_agent_questions_for($viewer, 20) : array();

    return array(
        'name'          => (string) ($person[$me]['name'] ?? ''),
        'date'          => ws_home_date_label($tasks_day),
        'greeting'      => ws_home_greeting(ws_task_reader_hour()),
        'lead'          => ws_home_lead(array(
            'messages'  => $unread,
            'mentions'  => $mentions,
            'approvals' => count($approvals),
            'acks'      => count($acks),
            'questions' => count($questions),
            'due'       => $counts['due'],
        )),
        'due'           => $due,
        'tasks_due'     => $counts['due'],
        'calendar'      => ws_home_calendar($viewer, $today),
        // The calendar's day when it is not the reader's, for the card to name.
        'calendar_date' => ($today !== $tasks_day) ? ws_home_date_label($today) : '',
        'digest'        => ws_home_digest($viewer, $channels, 5),
        'tasks'         => $tasks,
        'tasks_hot'     => max($hot_count, count($hot)),
        'tasks_open'    => $counts['open'],
        'tasks_overdue' => $counts['overdue'],
        'talk'          => ws_home_talk($viewer, 5),
        'approvals'     => array_slice($approvals, 0, 5),
        'acks'          => array_slice($acks, 0, 5),
        'questions'     => array_slice($questions, 0, 5),
        // Waiting for you's badge counts every one asked, as the lead does,
        // not the five of each the card lists.
        'waiting_asked' => count($approvals) + count($acks) + count($questions),
        'decisions'     => ws_timeline_items($viewer, $timeline['rows'], $timeline['channels']),
        'join'          => ws_home_joinable($viewer, 5),
        'tables'        => ws_home_tables($viewer, ws_home_table_ids($table_ids)),
        'newcomer'      => ($written === 0),
        'claude'        => function_exists('ws_claude_ready') && ws_claude_ready(),
        'ai'            => function_exists('ws_ai_ready') && ws_ai_ready(),
    );
}

/**
 * What Coming up (the Today card with nothing due) asks ws_tasks_list()
 * for, in order: the pressing ones, the dated ones by their day, then any.
 * An undated task stored as 0000-00-00 sorts before every date, so the
 * dated read starts at the first day, or such tasks took the five places.
 *
 * @param string $today Y-m-d, the reader's day; '' is the site's
 * @return array[] ws_tasks_list() filters
 */
function ws_home_coming_filters($today = '')
{
    $base = array('scope' => 'mine', 'status' => 'open', 'today' => (string) $today);

    return array(
        $base + array('priority' => 'hot', 'soon' => 7, 'limit' => 5),
        $base + array('from' => '0001-01-01', 'limit' => 10),
        $base + array('limit' => 10),
    );
}

/**
 * What the Today card asks ws_tasks_list() for: the ones due today and the
 * overdue ones in two reads, each as many as the card shows. One read up to
 * today is ordered by the due date, so a long overdue list (or undated tasks
 * stored as 0000-00-00, which sort before every date) filled its places and
 * left the ones due today out; the first day keeps those undated ones out.
 *
 * @param string $today Y-m-d
 * @param int    $max   how many the card shows
 * @return array today, overdue: ws_tasks_list() filters
 */
function ws_home_due_filters($today, $max)
{
    $base = array('scope' => 'mine', 'status' => 'open', 'today' => (string) $today);
    $limit = max(1, (int) $max);
    // Noon UTC keeps the day arithmetic off any daylight saving change.
    $yesterday = gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC') - 86400);

    return array(
        'today'   => $base + array('from' => $today, 'to' => $today, 'limit' => $limit),
        'overdue' => $base + array('from' => '0001-01-01', 'to' => $yesterday, 'limit' => $limit),
    );
}

/**
 * The tasks the Today card lists out of the ones due today or before: the
 * ones due today first, so overdue ones never push today's work out, then
 * the earliest overdue; shown by their due date. Undated rows are left out.
 *
 * @param array  $rows  task briefs with due_date (Y-m-d or null)
 * @param string $today Y-m-d
 * @param int    $max   how many fit
 * @return array
 */
function ws_home_due_pick($rows, $today, $max)
{
    $today_rows = array();
    $overdue = array();

    foreach ((array) $rows as $row) {
        $due = (string) ($row['due_date'] ?? '');

        if (($due === '') || ($due === '0000-00-00') || ($due > $today)) {
            continue;
        }

        if ($due === $today) {
            $today_rows[] = $row;
        } else {
            $overdue[] = $row;
        }
    }

    $by_due = function ($a, $b) {
        return strcmp((string) $a['due_date'], (string) $b['due_date']);
    };

    // usort() is not stable before PHP 8: keep the given order on ties.
    $stable = function ($list) use ($by_due) {
        $keyed = array();

        foreach (array_values($list) as $index => $row) {
            $keyed[] = array($row, $index);
        }

        usort($keyed, function ($a, $b) use ($by_due) {
            $order = $by_due($a[0], $b[0]);

            return ($order !== 0) ? $order : ($a[1] - $b[1]);
        });

        return array_map(function ($pair) { return $pair[0]; }, $keyed);
    };

    $picked = array_slice($today_rows, 0, max(0, (int) $max));
    $picked = array_merge(array_slice($stable($overdue), 0, max(0, (int) $max - count($picked))), $picked);

    return $stable($picked);
}

/**
 * The words the overview greets with, by the hour: the plain ones of the
 * channel's greeting (ws_channel_briefing()).
 *
 * @param int $hour 0-23
 * @return string
 */
function ws_home_greeting($hour)
{
    $hour = (int) $hour;

    if (($hour < 5) || ($hour >= 23)) {
        return lang('Good night');
    }

    if ($hour < 12) {
        return lang('Good morning');
    }

    return ($hour < 18) ? lang('Good afternoon') : lang('Good evening');
}

/**
 * The line under the greeting: what is new and what waits, each count a part
 * the page joins with dots ("3 new messages · 1 mention · 1 approval
 * request"), or the one sentence that nothing does.
 *
 * @param array $counts messages, mentions, approvals, acks, questions, due
 * @return string[]
 */
function ws_home_lead($counts)
{
    $count = function ($key) use ($counts) {
        return max(0, (int) ($counts[$key] ?? 0));
    };
    $messages = $count('messages');
    $mentions = $count('mentions');
    $approvals = $count('approvals');
    $acks = $count('acks');
    $questions = $count('questions');
    $due = $count('due');
    $parts = array();

    if ($messages > 0) {
        $parts[] = lang(array('string' => '{var:1} new message{suffix:1}', 'vars' => $messages, 'suffix' => array(($messages === 1) ? '' : 's')));
    }

    if ($mentions > 0) {
        $parts[] = lang(array('string' => '{var:1} mention{suffix:1}', 'vars' => $mentions, 'suffix' => array(($mentions === 1) ? '' : 's')));
    }

    if ($approvals > 0) {
        $parts[] = lang(array('string' => '{var:1} approval request{suffix:1}', 'vars' => $approvals, 'suffix' => array(($approvals === 1) ? '' : 's')));
    }

    if ($acks > 0) {
        $parts[] = lang(array('string' => '{var:1} read receipt{suffix:1} asked of you', 'vars' => $acks, 'suffix' => array(($acks === 1) ? '' : 's')));
    }

    if ($questions > 0) {
        $parts[] = lang(array('string' => '{var:1} agent question{suffix:1} for you', 'vars' => $questions, 'suffix' => array(($questions === 1) ? '' : 's')));
    }

    if ($due > 0) {
        $parts[] = lang(array('string' => '{var:1} task{suffix:1} due today or overdue', 'vars' => $due, 'suffix' => array(($due === 1) ? '' : 's')));
    }

    return ws_home_lead_capitalised($parts ? $parts : array(lang('Everything is read and nothing is due today.')));
}

/**
 * The lead's parts with the first letter of the line upper-cased: a part
 * whose translation starts with a word ("bugüne kadar …") is lower-case in
 * the middle of the line but opens it when the counts before it are zero.
 *
 * @param string[] $parts
 * @return string[]
 */
function ws_home_lead_capitalised($parts)
{
    $parts = array_values($parts);

    if (!$parts || !preg_match('/^(\pL)(.*)$/su', (string) $parts[0], $match)) {
        return $parts;
    }

    $parts[0] = (function_exists('pg_initials_upper') ? pg_initials_upper($match[1]) : mb_strtoupper($match[1], 'UTF-8')) . $match[2];

    return $parts;
}

/**
 * The panel heading of the channels screen (workspace.php) for each of its
 * views; workspace.js swaps it as the view changes without a page load.
 *
 * @return array view => array('heading' => …, 'description' => …)
 */
function ws_channels_screen_headings()
{
    return array(
        'channel'            => array(
            'heading'     => lang('Channels'),
            'description' => lang('Conversations about customers and work, with the tasks that come out of them.'),
        ),
        'home'               => array(
            'heading'     => lang('Today'),
            'description' => lang('What waits for you today: new messages, mentions, approvals and the tasks due.'),
        ),
        'scheduled_actions'  => array(
            'heading'     => lang('Scheduled actions'),
            'description' => lang('Actions and messages set to run later, on their own.'),
        ),
        'scheduled_messages' => array(
            'heading'     => lang('Scheduled messages'),
            'description' => lang('Messages set to be sent later, on their own.'),
        ),
    );
}

/**
 * Today's plan items that are about the person (schedule.php) and the events
 * of their own calendars (personal_ical.php), as the calendar card lists them.
 *
 * @param array  $viewer
 * @param string $today Y-m-d
 * @return array[] ws_home_calendar_rows()
 */
function ws_home_calendar($viewer, $today)
{
    $me = (int) $viewer['id'];
    $start = strtotime($today . ' 00:00:00');
    $end = strtotime($today . ' 23:59:59');
    $departments = ws_user_department_ids($me);
    $items = array();

    foreach (ws_events_between($today, $today) as $event) {
        if (ws_event_applies($event, $me, $departments)) {
            $items[] = $event;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php');

    foreach (ws_personal_ical_layer($me) as $event) {
        if (ws_personal_ical_touches($event, $start, $end + 1)) {
            $items[] = $event;
        }
    }

    // The person's own confirmed bookings, read from the bookings table.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

    foreach (ws_booking_calendar_events(pg_booking_calendar_items($me, $start, $end + 1)) as $event) {
        $items[] = $event;
    }

    // The person's own plans (personal_plans.php), through their gate.
    if (function_exists('ws_personal_plans_between')) {
        $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

        foreach (ws_personal_plans_between($me, $start, $end + 1) as $plan) {
            $items[] = array(
                'id'        => (int) $plan['id'],
                'title'     => (string) $plan['title'],
                'kind'      => 'personal',
                'all_day'   => (int) $plan['all_day'],
                'starts_at' => (int) $plan['starts_at'],
                'ends_at'   => (int) $plan['ends_at'],
                'layer'     => ((int) $plan['user_id'] === (int) $me) ? lang('My plan') : lang(array('string' => 'Plan of {var:1}', 'vars' => (string) (ws_people(array((int) $plan['user_id']))[(int) $plan['user_id']]['name'] ?? ''))),
                'url'       => $base . 'workspace_my_calendar.php?view=list&plan=' . (int) $plan['id'] . (empty($plan['time_day']) ? '' : '&day=' . $plan['time_day']),
            );
        }
    }

    return ws_home_calendar_rows($items, $start, $end, time());
}


/**
 * The calendar card's rows: the all-day items first, then by the hour, at
 * most eight; the one going on now and the ones already over marked.
 *
 * @param array[] $items ws_events rows or personal calendar events
 * @param int     $start today's first second
 * @param int     $end   today's last second
 * @param int     $now
 * @return array[] id, title, kind, all_day, time, until, time_zone, until_zone, now, past, meeting_url, layer, url
 */
function ws_home_calendar_rows($items, $start, $end, $now)
{
    $rows = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

    foreach ($items as $event) {
        $starts = (int) $event['starts_at'];
        $ends = (int) $event['ends_at'];

        // The plan's own read takes what ends at today's first second (an
        // item over at midnight); it is yesterday's, not one at 00:00 today.
        if (($starts > (int) $end) || (($starts < (int) $start) && ($ends <= (int) $start))) {
            continue;
        }

        $all_day = !empty($event['all_day']);
        $from = max((int) $start, (int) $event['starts_at']);
        $to = min((int) $end + 1, (int) $event['ends_at']);
        $zones = ((string) ($event['kind'] ?? '') === 'booking') ? ws_booking_calendar_zones($event, $start, (int) $end + 1) : array('', '');

        $rows[] = array(
            'id'          => (int) ($event['id'] ?? 0),
            'title'       => (string) ($event['title'] ?? ''),
            'kind'        => (string) ($event['kind'] ?? ''),
            'all_day'     => $all_day,
            'time'        => $all_day ? '' : date('H:i', $from),
            // "24:00" when it runs on past the day, as the calendars say.
            'until'       => ws_calendar_until($event, (int) $end + 1),
            'time_zone'   => $zones[0],
            'until_zone'  => $zones[1],
            'now'         => !$all_day && ($from <= $now) && ($now < $to),
            'past'        => !$all_day && ($to <= $now),
            'meeting_url' => (string) ($event['meeting_url'] ?? ''),
            'layer'       => (string) ($event['layer'] ?? ''),
            'url'         => (string) ($event['url'] ?? ''),
            'at'          => $all_day ? 0 : $from,
        );
    }

    usort($rows, function ($a, $b) {
        return ($a['at'] - $b['at']) ?: ($a['id'] - $b['id']);
    });

    return array_map(function ($row) {
        unset($row['at']);

        return $row;
    }, array_slice($rows, 0, 8));
}

/**
 * What happened in the person's channels: the joined ones with messages they
 * have not read, each with its unread count and its last message, who wrote
 * it and its first words; the channel whose last message is the latest
 * first. System lines are not counted as unread, so they neither show nor
 * order the list.
 *
 * @param array   $viewer
 * @param array[] $channels ws_channels_for() of the person
 * @param int     $limit
 * @return array[] id, name, kind, unread, mentions, message_id, sender, text, time
 */
function ws_home_digest($viewer, $channels, $limit = 5)
{
    $unread = array();

    foreach ($channels as $channel) {
        if ($channel['joined'] && ($channel['unread'] > 0)) {
            $unread[(int) $channel['id']] = $channel;
        }
    }

    if (empty($unread)) {
        return array();
    }

    // Each channel's last message, in one grouped read.
    $last = array();

    foreach ((array) db_items("SELECT channel_id, MAX(id) AS id FROM ws_messages
        WHERE channel_id IN (" . implode(',', array_keys($unread)) . ") AND deleted_at = 0 AND sender_kind <> 'system'"
        // A group of files reads as its head, the one carrying the words.
        // One the person deleted for themselves is not quoted back to them.
        . ws_file_group_counted_sql() . ws_unread_hidden_sql($viewer['id']) . "
        GROUP BY channel_id") as $row) {
        $last[(int) $row['channel_id']] = (int) $row['id'];
    }

    $ids = array_keys($unread);

    usort($ids, function ($a, $b) use ($last) {
        return (($last[$b] ?? 0) - ($last[$a] ?? 0)) ?: ($b - $a);
    });

    $ids = array_slice($ids, 0, (int) $limit);
    $messages = array();
    $wanted = array();

    foreach ($ids as $id) {
        if (!empty($last[$id])) {
            $wanted[] = (int) $last[$id];
        }
    }

    if ($wanted) {
        foreach ((array) db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $wanted) . ")") as $row) {
            $messages[(int) $row['channel_id']] = $row;
        }
    }

    list($people, $mail) = ws_message_rows_senders(array_values($messages));
    $out = array();

    foreach ($ids as $id) {
        $channel = $unread[$id];
        $row = $messages[$id] ?? null;
        $sender = null;
        $text = '';

        if (is_array($row)) {
            $sender = ws_message_row_sender($row, $people, $mail);
            $text = ws_plain_line($viewer, ws_rows_as_read($viewer, array($row))[0]['body']);

            if (mb_strlen($text) > 120) {
                $text = rtrim(mb_substr($text, 0, 119)) . '…';
            }
        }

        $out[] = array(
            'id'         => (int) $channel['id'],
            'name'       => (string) $channel['name'],
            'kind'       => (string) $channel['kind'],
            'unread'     => (int) $channel['unread'],
            'mentions'   => (int) $channel['mentions'],
            'message_id' => is_array($row) ? (int) $row['id'] : 0,
            'sender'     => is_array($sender) ? (string) ($sender['name'] ?? '') : '',
            'text'       => $text,
            'time'       => is_array($row) ? ws_time_label((int) $row['created_at']) : '',
        );
    }

    return $out;
}

/**
 * Today as the overview heads it: "24 September, Thursday".
 *
 * @param string $date Y-m-d
 * @return string
 */
function ws_home_date_label($date)
{
    return ws_written_day_label(strtotime($date . ' 12:00:00'), false);
}

/**
 * What was written to the person lately: replies to their messages (Claude's
 * answers to their requests among them) and messages that mention them,
 * newest first, from the channels they may still read.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[]
 */
function ws_home_talk($viewer, $limit = 5)
{
    $me = (int) $viewer['id'];
    $found = array();

    // Replies: messages whose parent the person wrote, among the latest ones.
    $floor = max(0, (int) db_value("SELECT MAX(id) FROM ws_messages") - WS_HOME_REPLY_WINDOW);

    foreach ((array) db_items("SELECT m.id FROM ws_messages m
        INNER JOIN ws_messages p ON p.id = m.parent_id
        WHERE m.id > '" . $floor . "' AND m.parent_id > 0 AND m.deleted_at = 0
        AND p.sender_kind = 'user' AND p.sender_id = '" . $me . "'
        AND NOT (m.sender_kind = 'user' AND m.sender_id = '" . $me . "')
        ORDER BY m.id DESC LIMIT 20") as $row) {
        $found[(int) $row['id']] = array('kind' => 'reply', 'unread' => null);
    }

    // Mentions: the inbox keeps them per person, read or not. A reply that
    // also mentions the person stays a reply, with the inbox's read mark.
    foreach ((array) db_items("SELECT message_id, read_at FROM ws_inbox
        WHERE user_id = '" . $me . "' AND kind = 'mention' AND message_id > 0
        ORDER BY id DESC LIMIT 20") as $row) {
        $id = (int) $row['message_id'];
        $unread = ((int) $row['read_at'] === 0);

        if (isset($found[$id])) {
            $found[$id]['unread'] = $unread;
        } else {
            $found[$id] = array('kind' => 'mention', 'unread' => $unread);
        }
    }

    if (empty($found)) {
        return array();
    }

    krsort($found);

    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_messages
        WHERE id IN (" . implode(',', array_keys($found)) . ") AND deleted_at = 0" . ws_unread_hidden_sql($me) . "
        ORDER BY id DESC") as $row) {
        $rows[] = $row;
    }

    $channels = array();
    $places = array();
    $tokens = array();
    $kept = array();

    foreach ($rows as $row) {
        $channel_id = (int) $row['channel_id'];

        if (!array_key_exists($channel_id, $channels)) {
            $channel = ws_channel($channel_id);
            // A direct message's lines are told as mentions but stay out of
            // Today: they are read in the talk itself. So are a talk with an
            // assistant's.
            $channels[$channel_id] = ($channel && !ws_channel_is_direct($channel) && !ws_channel_is_assistant_talk($channel) && ws_can_read_channel($viewer, $channel)) ? $channel : null;

            if ($channels[$channel_id] !== null) {
                $places[$channel_id] = ws_home_talk_channel($channel, function_exists('ws_thread_parent_channel') ? ws_thread_parent_channel($channel) : null);
            }
        }

        if ($channels[$channel_id] === null) {
            continue;
        }

        $kept[] = $row;
        $tokens = array_merge($tokens, ws_tokens($row['body']));

        if (count($kept) >= $limit) {
            break;
        }
    }

    $kept = ws_rows_as_read($viewer, $kept);
    $refs = ws_refs_resolve($viewer, $tokens);
    list($people, $mail) = ws_message_rows_senders($kept);
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php';
    $out = array();

    foreach ($kept as $row) {
        $id = (int) $row['id'];
        $channel = $channels[(int) $row['channel_id']];
        $unread = $found[$id]['unread'];

        // A reply is new when the person has not read that far in the channel.
        if ($unread === null) {
            $membership = ws_channel_membership($channel['id'], $me);
            $unread = $membership ? ($id > (int) $membership['last_read_id']) : false;
        }

        $sender = ws_message_row_sender($row, $people, $mail);

        $text = ws_plain_text($viewer, $row['body'], $refs);

        if (mb_strlen($text) > 160) {
            $text = rtrim(mb_substr($text, 0, 159)) . '…';
        }

        $out[] = array(
            'id'      => $id,
            'kind'    => $found[$id]['kind'],
            'unread'  => (bool) $unread,
            'sender'  => $sender,
            'text'    => $text,
            'time'    => ws_time_label($row['created_at']),
            'channel' => $places[(int) $channel['id']],
            'url'     => $base . '?channel=' . (int) $channel['id'] . '&message=' . $id,
        );
    }

    return $out;
}

/**
 * The place a waiting row names: its channel, or for a discussion the
 * channel the discussion is in (its own title is no channel name), with the
 * lock unless that channel is open to all. The id stays the row's own: the
 * channel screen opens a discussion beside its channel.
 *
 * @param array      $channel the message's channel
 * @param array|null $parent  ws_thread_parent_channel() of a discussion
 * @return array id, name, private
 */
function ws_home_talk_channel($channel, $parent)
{
    $place = ((string) ($channel['kind'] ?? '') === 'thread' && is_array($parent)) ? $parent : $channel;

    return array(
        'id'      => (int) $channel['id'],
        'name'    => (string) ($place['name'] ?? ''),
        'private' => ((string) ($place['kind'] ?? '') !== 'public'),
    );
}

/**
 * Public channels the person is not in yet, the busiest first.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[]
 */
function ws_home_joinable($viewer, $limit = 5)
{
    $out = array();

    foreach ((array) db_items("SELECT c.id, c.name, c.topic,
            (SELECT COUNT(*) FROM ws_channel_members m2 WHERE m2.channel_id = c.id) AS member_count
        FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.kind = 'public' AND c.archived_at = 0 AND m.user_id IS NULL
        ORDER BY c.last_message_at DESC
        LIMIT " . max(1, (int) $limit)) as $row) {

        $out[] = array(
            'id'      => (int) $row['id'],
            'name'    => (string) $row['name'],
            'topic'   => (string) $row['topic'],
            'members' => (int) $row['member_count'],
        );
    }

    return $out;
}

/**
 * The ids of the Data tables a person opened last, as their browser sent
 * them (assets/js/pg_wtable_head.js keeps them): whole numbers above zero,
 * each once, in the order sent, six at most. Pure.
 *
 * @param mixed $raw
 * @return int[]
 */
function ws_home_table_ids($raw)
{
    $ids = array();

    if (!is_array($raw)) {
        return $ids;
    }

    foreach ($raw as $value) {
        if (is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,10}$/', $value))) {
            $id = (int) $value;

            if (($id > 0) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        if (count($ids) === 6) {
            break;
        }
    }

    return $ids;
}

/**
 * The tables of "My tables": of the ids kept, only those the person still
 * reaches (a table deleted, unshared or of a channel they left is left
 * out), in the order kept.
 *
 * @param array $viewer
 * @param int[] $ids ws_home_table_ids()
 * @return array[] ws_home_table_present()
 */
function ws_home_tables($viewer, $ids)
{
    $out = array();

    if (empty($ids) || !function_exists('ws_wtables_ready') || !ws_wtables_ready()) {
        return $out;
    }

    foreach ($ids as $id) {
        $table = ws_wtable_for($viewer, $id, 'view');

        if ($table !== null) {
            $out[] = ws_home_table_present($table);
        }
    }

    return $out;
}

/**
 * A table's tile on Today: its id, name and row count. Pure.
 *
 * @param array $table a ws_wtables row
 * @return array
 */
function ws_home_table_present($table)
{
    return array(
        'id'   => (int) $table['id'],
        'name' => (string) $table['name'],
        'rows' => (int) $table['row_count'],
    );
}

/**
 * The texts of the overview.
 *
 * @return array key => text
 */
function ws_home_js_strings()
{
    return array(
        // The page is called Today; its address stays ?view=home.
        'home'                => lang('Today'),
        'home_greeting'       => ws_js_template('{var:1}, {var:2}', 2),
        'home_waiting'        => lang('Waiting for you'),
        'home_waiting_empty'  => lang('Nothing waits for you. Approvals, read receipts, replies to your messages and mentions of you show here.'),
        'home_due'            => lang('Today and overdue'),
        'home_calendar'       => lang('Calendar · today'),
        'home_calendar_more'  => lang('Work Calendar'),
        'home_calendar_empty' => lang('Nothing is planned for you today.'),
        'home_calendar_day'   => lang(array('string' => 'Calendar · {var:1}', 'vars' => '{date}')),
        'home_calendar_day_empty' => lang('Nothing is planned for you on this day.'),
        'home_all_day'        => lang('All day'),
        'home_now'            => lang('Now'),
        'home_digest'         => lang('What happened in the channels'),
        'home_digest_empty'   => lang('You have read everything in your channels.'),
        'home_digest_new'     => ws_js_template('{var:1} new', 1),
        'density'             => lang('Density'),
        'density_comfortable' => lang('Comfortable'),
        'density_compact'     => lang('Compact'),
        'home_tasks'          => lang('Coming up'),
        'home_tasks_count'    => ws_js_template('{var:1} open task(s)', 1),
        'home_tasks_overdue'  => ws_js_template('{var:1} overdue', 1),
        'home_tasks_more'     => ws_js_template('{var:1} more task(s) · My Tasks', 1),
        'home_tasks_empty'    => lang('No open task is yours. Tasks handed to you show here, the nearest due date first.'),
        'home_reply'          => lang('replied'),
        'home_mention'        => lang('mentioned you'),
        'home_question'       => lang('asks you'),
        'home_question_title' => lang('An agent question waiting for your answer'),
        'home_decisions'      => lang('Latest decisions'),
        'home_decisions_empty' => lang('No decision yet. A message marked as a decision shows here.'),
        'home_join'           => lang('Channels you could join'),
        'home_members'        => ws_js_template('{var:1} member(s)', 1),
        'home_tables'         => lang('My tables'),
        'home_tables_all'     => lang('Data'),
        'home_tables_rows'    => ws_js_template('{var:1} row{suffix:1}', 1),
        'home_about'          => lang('What is the Workspace?'),
        'home_about_text'     => lang('The team\'s conversations, decisions and work in one place. Open a channel for a customer or a piece of work, turn what is agreed into tasks and mark the decisions, so nothing is lost in notebooks and other apps.'),
        'home_about_channels' => lang('A public channel is open to the whole team, a private one only to the people invited. Mention people with @ and tag orders, products or customers with #.'),
        'home_about_tasks'    => lang('Turn a message into a task with /gorev. The Planning Board shows who does what on which day and warns about clashes.'),
        'home_about_decisions' => lang('Mark a message as a decision; every decision of every channel you can read gathers in the Decision Timeline.'),
        'home_about_claude'   => lang('Write @Claude in a channel: it reads the conversation, answers, and proposes tasks and record changes that you approve.'),
        'home_new_channel'    => lang('New channel'),
        'home_new_private'    => lang('New private channel'),
        'home_start'          => lang('Shortcuts'),
        'nav_work'            => lang('Work and planning'),
        'nav_records'         => lang('Decisions and archive'),
        'nav_timeline'        => lang('Decision Timeline'),
        'nav_open'            => lang('Open the menu'),
    );
}

/**
 * The card face Today draws in: the person's new-dashboard look (style and
 * calm), so both pages match. The backdrop and the dense switch are left
 * out: the Workspace keeps its own background and density button. Any of
 * the dashboard's eight styles (pg_dashboard_v2_styles()) is kept; an
 * unknown style falls back to flat.
 *
 * @param array|null $look pg_dashboard_v2_look()'s answer
 * @return array style, calm (0 or 1)
 */
function ws_today_look($look)
{
    $styles = pg_dashboard_v2_styles();
    $style = (is_array($look) && isset($look['style']) && is_string($look['style'])) ? $look['style'] : '';

    return array(
        'style' => isset($styles[$style]) ? $style : 'flat',
        'calm'  => (is_array($look) && !empty($look['calm'])) ? 1 : 0,
    );
}

/**
 * The person's look for Today, read the way the new dashboard reads it:
 * their own stored look over the site's Appearance values.
 *
 * @param array $user
 * @return array ws_today_look()'s answer
 */
function ws_today_look_for($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');

    $site = null;
    $result = @mysqli_query(db::$con, "SELECT * FROM dashboard");

    if ($result) {
        $site = mysqli_fetch_assoc($result);
    }

    $row = pg_dashboard_v2_row_for($user);

    return ws_today_look(pg_dashboard_v2_look(is_array($row) && isset($row['look']) ? $row['look'] : '', is_array($site) ? $site : null));
}

/**
 * The stylesheets Today draws with: the new dashboard's (palette, card
 * frame, grid) and its own (assets/css/ws_today.src.css), minified unless
 * the environment asks for the sources.
 *
 * @return string HTML link tags
 */
function ws_today_stylesheets()
{
    return pg_css_bundle_tags('assets/css/pg_dash.min.css') . pg_css_bundle_tags('assets/css/ws_today.min.css');
}
