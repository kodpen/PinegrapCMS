<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the time spent on a task. The estimate says how long a task
 * should take; these rows say how long it did: a timer started and stopped
 * in the task drawer, or minutes written in by hand, each against a person,
 * a day and an optional note.
 *
 * A running timer is a row with started_at set and no minutes yet. A person
 * has one running timer at most: starting another stops and keeps the first.
 * Stopping counts the minutes from started_at on the server, so a closed tab
 * or a sleeping laptop does not lose or invent time; anything shorter than a
 * minute is kept as a minute. A timer that ran far past the person's
 * working day (ws_task_time_limit()) was forgotten: Stop in the drawer asks how long was worked, and
 * where nobody can be asked the row is kept as not billable
 * (WS_TASK_TIME_KEPT) and the person is told, with a link to correct it.
 *
 * The channel's Summary tab adds up the time on the channel's tasks, per
 * person, this month and unbilled. Where the channel's customer is an ERP
 * current account, someone with the ERP's invoice right turns the unbilled
 * billable rows into a draft invoice - one line per task, or per task and
 * person where their rates differ (task_time_rates.php), the hours as the
 * quantity - and the rows remember the draft (invoice_id), so the same hour
 * is not billed twice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What an invoice line's source_line names; needed without the ERP's bootstrap.
require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');

/** The most minutes one row may hold, as for an estimate. */
if (!defined('WS_TASK_TIME_MAX')) {
    define('WS_TASK_TIME_MAX', 100000);
}

/** The working day, in minutes, of a person whose schedule names none. */
if (!defined('WS_TASK_TIME_DAY')) {
    define('WS_TASK_TIME_DAY', 480);
}

/**
 * ws_task_time.billable of a row a forgotten timer left: not billable, and
 * waiting for its person to say how long they worked. Every reader that
 * bills asks for billable = 1.
 */
if (!defined('WS_TASK_TIME_KEPT')) {
    define('WS_TASK_TIME_KEPT', 2);
}

/**
 * Has the database the time rows (2026.4.8, 8.86)?
 *
 * @return bool
 */
function ws_task_time_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_task_time', 'invoice_id')
            && waf_table_has_column('ws_task_time', 'started_at');
    }

    return $ready;
}

// ─── Pure helpers ───────────────────────────────────────────────────────

/**
 * Minutes written by hand: "90" (minutes), "1:30", "1s 30d", "1sa 30dk",
 * "1h 30m", "2s", "45dk", "1,5s", "2 hours", "45 mins", with or without a
 * leading ~. The unit words are the estimate's (ws_parse_estimate() and
 * ws_parse_estimate_words()), except that here "d" is minutes: time spent
 * is not written in days. The words of the other panel languages are read as
 * well, with the dot of an abbreviation ("1 Std. 30 Min."), so that a label
 * of ws_minutes_label() can be typed back; "1h30" is an hour and a half.
 *
 * @param string $text
 * @return int 0 when it cannot be read
 */
function ws_task_time_parse($text)
{
    // The no-break spaces of ws_minutes_label() are blanks here.
    $text = trim(mb_strtolower(str_replace("\xC2\xA0", ' ', (string) $text), 'UTF-8'));
    $text = ltrim($text, '~ ');

    if ($text === '') {
        return 0;
    }

    if (preg_match('/^[0-9]+$/', $text)) {
        return (int) $text;
    }

    if (preg_match('/^([0-9]+):([0-5][0-9])$/', $text, $match)) {
        return ((int) $match[1] * 60) + (int) $match[2];
    }

    if (preg_match('/^([0-9]+)\s*h\s*([0-5]?[0-9])$/u', $text, $match)) {
        return ((int) $match[1] * 60) + (int) $match[2];
    }

    $units = array(
        'dk' => 1, 'dakika' => 1, 'd' => 1, 'm' => 1, 'min' => 1, 'mins' => 1, 'minute' => 1, 'minutes' => 1,
        'minuten' => 1, 'minuto' => 1, 'minutos' => 1,
        'std' => 60, 'stunde' => 60, 'stunden' => 60, 'heure' => 60, 'heures' => 60, 'hora' => 60, 'horas' => 60,
        'sa' => 60, 'saat' => 60, 's' => 60, 'h' => 60, 'hr' => 60, 'hrs' => 60, 'hour' => 60, 'hours' => 60,
    );

    if (!preg_match_all('/([0-9]+(?:[.,][0-9]+)?)\s*([a-zçğıöşü]+)\.?/u', $text, $parts, PREG_SET_ORDER)) {
        return 0;
    }

    // Every character has to belong to a part: "1s abc" is not 60 minutes.
    $rest = trim(preg_replace('/([0-9]+(?:[.,][0-9]+)?)\s*([a-zçğıöşü]+)\.?/u', '', $text));

    if ($rest !== '') {
        return 0;
    }

    $minutes = 0.0;

    foreach ($parts as $part) {
        if (!isset($units[$part[2]])) {
            return 0;
        }

        $minutes += ((float) str_replace(',', '.', $part[1])) * $units[$part[2]];
    }

    return (int) round($minutes);
}

/**
 * The minutes a timer counted, a minute at the least.
 *
 * @param int $started_at
 * @param int $now
 * @return int
 */
function ws_task_time_elapsed($started_at, $now)
{
    return max(1, min(WS_TASK_TIME_MAX, (int) round(max(0, (int) $now - (int) $started_at) / 60)));
}

/**
 * A person's working day: the hours a day of their work schedule. Pure when
 * the schedule is given.
 *
 * @param int        $user_id
 * @param array|null $capacity ws_capacity(), read when null
 * @return int minutes
 */
function ws_task_time_day($user_id, $capacity = null)
{
    $capacity = is_array($capacity) ? $capacity : ws_capacity($user_id);
    $day = (int) ($capacity['day_minutes'] ?? 0);

    return ($day > 0) ? $day : WS_TASK_TIME_DAY;
}

/**
 * How long a timer may run before it counts as forgotten: half as long again
 * as the person's working day (12 hours for a day of 8), so breaks and an
 * evening at work pass. It is shorter than the shortest calendar day there is
 * (23 hours, when the clocks go forward), so a timer that ran through a whole
 * day of leave, a holiday or a day off is always past it. Pure.
 *
 * @param int $day ws_task_time_day()
 * @return int minutes
 */
function ws_task_time_limit($day)
{
    return min((23 * 60) - 1, intdiv((int) $day * 3, 2));
}

/**
 * Was a timer forgotten (ws_task_time_limit())? Counted in elapsed
 * minutes, so neither midnight nor a clock change matters. Pure.
 *
 * @param int $started_at
 * @param int $now
 * @param int $day        ws_task_time_day()
 * @return bool
 */
function ws_task_time_forgotten($started_at, $now, $day)
{
    return ws_task_time_elapsed($started_at, $now) > ws_task_time_limit($day);
}

/**
 * How long a timer ran, as the question and the notes say it: whole days from
 * two days on, hours and minutes below.
 *
 * @param int $minutes
 * @return string
 */
function ws_task_time_ran_label($minutes)
{
    $days = intdiv(max(0, (int) $minutes), 1440);

    return ($days >= 2) ? lang(array('string' => '{var:1} days', 'vars' => $days)) : ws_task_time_label($minutes);
}

/**
 * What to offer as the time worked: until the person was last seen at work,
 * or, where that is not known, what their working day has left beside the
 * time already written for that day. As h:mm, which ws_task_time_parse()
 * reads in every language. Pure.
 *
 * @param int $day     ws_task_time_day()
 * @param int $written minutes already written for the day
 * @param int $seen    minutes from the start until last seen, 0 for unknown
 * @return string '' when the day is full
 */
function ws_task_time_suggestion($day, $written, $seen = 0)
{
    $left = ((int) $seen > 0) ? (int) $seen : (int) $day - max(0, (int) $written);

    return ($left > 0) ? sprintf('%d:%02d', intdiv($left, 60), $left % 60) : '';
}

/**
 * When the person was last seen at work while a timer ran: their latest line
 * in the Site Log, message in the Workspace or note on the task within one
 * working day of the start. The first minutes are left out: a start itself
 * can write a line. The moment they were last online says nothing here, as
 * it is moved on by the page the question is asked on.
 *
 * @param array $row ws_task_time row
 * @param int   $day ws_task_time_day()
 * @return int 0 for unknown
 */
function ws_task_time_last_seen($row, $day)
{
    $from = (int) $row['started_at'] + 300;
    $to = min(time(), (int) $row['started_at'] + ((int) $day * 60));
    $between = function ($column) use ($from, $to) {
        return $column . " >= '" . $from . "' AND " . $column . " <= '" . $to . "'";
    };
    $username = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $row['user_id'] . "'");

    return max(
        ($username === '') ? 0 : (int) db_value("SELECT MAX(log_timestamp) FROM log WHERE " . $between('log_timestamp') . " AND log_user = '" . e($username) . "'"),
        (int) db_value("SELECT MAX(created_at) FROM ws_messages WHERE sender_kind = 'user' AND sender_id = '" . (int) $row['user_id'] . "' AND " . $between('created_at')),
        (int) db_value("SELECT MAX(created_at) FROM ws_task_notes WHERE task_id = '" . (int) $row['task_id'] . "' AND sender_kind = 'user' AND sender_id = '" . (int) $row['user_id'] . "'" . (ws_task_note_via_ready() ? ' AND via_client_id = 0' : '') . " AND " . $between('created_at'))
    );
}

/**
 * ws_task_time_suggestion() for a stored row, with the moment it stands on.
 *
 * @param array $row ws_task_time row
 * @return array suggest, seen_at (0 when it is the working day's hours)
 */
function ws_task_time_suggest($row)
{
    $day = ws_task_time_day($row['user_id']);
    $seen_at = ws_task_time_last_seen($row, $day);
    $written = (int) db_value("SELECT COALESCE(SUM(minutes), 0) FROM ws_task_time
        WHERE user_id = '" . (int) $row['user_id'] . "' AND worked_on = '" . e((string) $row['worked_on']) . "'
        AND id <> '" . (int) $row['id'] . "' AND billable <> " . WS_TASK_TIME_KEPT);

    return array(
        'suggest' => ws_task_time_suggestion($day, $written, ($seen_at > 0) ? ws_task_time_elapsed($row['started_at'], $seen_at) : 0),
        'seen_at' => $seen_at,
    );
}

/**
 * Is this a row a forgotten timer left, not corrected yet? Pure.
 *
 * @param array $row ws_task_time row
 * @return bool
 */
function ws_task_time_is_kept($row)
{
    return ((int) $row['billable'] === WS_TASK_TIME_KEPT) && ((int) $row['minutes'] > 0);
}

/**
 * Minutes as hours for an invoice line, at the four places the line stores
 * its quantity with (erp_quantity_round()): at two, twenty minutes were 0.33
 * and an hour split over three tasks was billed as 0.99.
 *
 * @param int $minutes
 * @return float
 */
function ws_task_time_hours($minutes)
{
    return round(max(0, (int) $minutes) / 60, 4);
}

/**
 * How the time spent stands against the estimate.
 *
 * @param int $logged
 * @param int $estimate
 * @return array|null percent (of the estimate, capped at 100 for the bar),
 *                    over (more than estimated); null without an estimate
 */
function ws_task_time_share($logged, $estimate)
{
    $logged = max(0, (int) $logged);
    $estimate = (int) $estimate;

    if ($estimate <= 0) {
        return null;
    }

    return array(
        'percent' => min(100, (int) floor(($logged * 100) / $estimate)),
        'over'    => ($logged > $estimate),
    );
}

/**
 * May this person write time on the task, for themselves or (a member of
 * staff only) for somebody else? Whoever is on the task or created it may
 * write their own; staff may write anybody's. Seeing the task is asked
 * before (ws_can_see_task()).
 *
 * @param array $viewer
 * @param array $task
 * @param int[] $assignees
 * @param int   $user_id whose time; 0 for the viewer's own
 * @return bool
 */
function ws_task_time_may_log($viewer, $task, $assignees, $user_id = 0)
{
    if (empty($viewer['member']) || !is_array($task)) {
        return false;
    }

    $me = (int) $viewer['id'];
    $user_id = ((int) $user_id > 0) ? (int) $user_id : $me;
    $staff = ((int) $viewer['role'] < 3);

    if ($user_id !== $me) {
        return $staff;
    }

    return $staff || ((int) $task['creator_id'] === $me) || in_array($me, array_map('intval', (array) $assignees), true);
}

// ─── Reading ────────────────────────────────────────────────────────────

/**
 * Staff, who write time for others, delete anybody's row and undo any
 * invoice tie.
 *
 * @param array $viewer
 * @return bool
 */
function ws_task_time_is_manager($viewer)
{
    return !empty($viewer['member']) && ((int) $viewer['role'] < 3);
}

/**
 * One time row. One that is on an invoice carries invoice_hold
 * (ws_task_time_hold()).
 *
 * @param int $id
 * @return array|null
 */
function ws_task_time_entry($id)
{
    $row = db_item("SELECT * FROM ws_task_time WHERE id = '" . (int) $id . "'");

    return is_array($row) ? ws_task_time_with_holds(array($row))[0] : null;
}

/**
 * What the invoice a time row is on does with it. Pure.
 *
 * @param array      $row      ws_task_time row
 * @param array|null $invoice  erp_invoices row (status)
 * @param array      $lineless one invoice of ws_task_time_lineless_of()
 * @return string draft, issued, gone (cancelled, or a deleted draft) or
 *                unbilled (issued, the row's line taken off or given back)
 */
function ws_task_time_hold($row, $invoice, $lineless = array())
{
    $status = is_array($invoice) ? (string) $invoice['status'] : '';

    if (($status === '') || ($status === 'cancelled')) {
        return 'gone';
    }

    if ($status === 'draft') {
        return 'draft';
    }

    return in_array((int) $row['user_id'], array_map('intval', $lineless[(int) $row['task_id']]['people'] ?? array()), true) ? 'unbilled' : 'issued';
}

/**
 * Time rows of one task with invoice_hold on those that are on an invoice.
 *
 * @param array $rows ws_task_time rows
 * @return array
 */
function ws_task_time_with_holds($rows)
{
    $ids = array_unique(array_filter(array_map('intval', array_column($rows, 'invoice_id'))));

    if (empty($ids)) {
        return $rows;
    }

    $invoices = array_column((array) db_items("SELECT id, status FROM erp_invoices WHERE id IN (" . implode(',', $ids) . ")"), null, 'id');
    $issued = array_keys(array_filter($invoices, function ($invoice) {
        return !ws_task_time_unlinkable($invoice);
    }));
    $lineless_of = empty($issued) ? array() : ws_task_time_lineless_of(
        (int) db_value("SELECT channel_id FROM ws_tasks WHERE id = '" . (int) reset($rows)['task_id'] . "'"),
        $issued
    );

    foreach ($rows as $key => $row) {
        $id = (int) $row['invoice_id'];

        if ($id > 0) {
            $rows[$key]['invoice_hold'] = ws_task_time_hold($row, $invoices[$id] ?? null, $lineless_of[$id] ?? array());
        }
    }

    return $rows;
}

/**
 * Why time on an invoice cannot be changed or deleted, and what can be done
 * instead: only an issued invoice that bills it keeps it for good. Pure.
 *
 * @param array $entry ws_task_time_entry()
 * @return string
 */
function ws_task_time_hold_error($entry)
{
    $hold = (string) ($entry['invoice_hold'] ?? 'draft');

    if ($hold === 'draft') {
        return lang('This time is on an invoice draft. Undo the tie on the channel\'s Summary tab first.');
    }

    return ws_task_time_hold_note($hold);
}

/**
 * ws_task_time_hold_error() for a list of time, where one sentence stands
 * for every row held the same way. Pure.
 *
 * @param string $hold ws_task_time_hold()
 * @return string
 */
function ws_task_time_hold_note($hold)
{
    if ($hold === 'issued') {
        return lang('Time on an invoice that has been issued stays as it is. Write extra time as a new entry; take time off with a return invoice.');
    }

    return ($hold === 'draft')
        ? lang('Time on an invoice draft can be corrected once staff, or whoever made the draft, undo its tie on the channel\'s Summary tab.')
        : lang('Time on an invoice that does not bill it can be corrected once its tie is undone. Undo the tie on the channel\'s Summary tab first.');
}

/**
 * The timer a person has running, wherever it is.
 *
 * @param int $user_id
 * @return array|null
 */
function ws_task_time_running($user_id)
{
    $row = db_item("SELECT * FROM ws_task_time WHERE user_id = '" . (int) $user_id . "' AND minutes = 0 AND started_at > 0 ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The minutes spent on a set of tasks, in one query.
 *
 * @param int[] $task_ids
 * @return array task id => minutes
 */
function ws_task_time_totals($task_ids)
{
    $ids = array();

    foreach ((array) $task_ids as $task_id) {
        if ((int) $task_id > 0) {
            $ids[(int) $task_id] = (int) $task_id;
        }
    }

    $out = array();

    if (empty($ids) || !ws_task_time_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT task_id, SUM(minutes) AS minutes FROM ws_task_time
        WHERE task_id IN (" . implode(',', $ids) . ") GROUP BY task_id") as $row) {
        $out[(int) $row['task_id']] = (int) $row['minutes'];
    }

    return $out;
}

/**
 * Minutes as people read them on the planning screens ("1 h 30 min").
 *
 * @param int $minutes
 * @return string
 */
function ws_task_time_label($minutes)
{
    return ws_minutes_label($minutes);
}

/**
 * One row for the drawer and the API.
 *
 * @param array $viewer
 * @param array $row
 * @param array $people id => person (ws_people())
 * @return array
 */
function ws_task_time_present($viewer, $row, $people = array())
{
    $person = $people[(int) $row['user_id']] ?? (ws_people(array($row['user_id']))[(int) $row['user_id']] ?? null);
    $running = ((int) $row['minutes'] === 0) && ((int) $row['started_at'] > 0);
    $mine = ((int) $row['user_id'] === (int) $viewer['id']);
    $can_change = ((int) $row['invoice_id'] === 0) && ($mine || ws_task_time_is_manager($viewer));
    $kept = ws_task_time_is_kept($row);

    return array(
        'id'         => (int) $row['id'],
        'task_id'    => (int) $row['task_id'],
        'user_id'    => (int) $row['user_id'],
        'person'     => $person,
        'minutes'    => (int) $row['minutes'],
        'label'      => $running ? lang('Running') : ws_task_time_label($row['minutes']),
        'worked_on'  => (string) $row['worked_on'],
        'day_label'  => ws_mail_invitation_day((string) $row['worked_on'], date('Y')),
        'note'       => (string) $row['note'],
        'billable'   => ((int) $row['billable'] === 1),
        'invoice_id' => (int) $row['invoice_id'],
        'on_draft'   => (($row['invoice_hold'] ?? '') === 'draft'),
        'running'    => $running,
        'started_at' => (int) $row['started_at'],
        'can_delete' => $can_change,
        // The same gates as ws_task_time_update_check(): who may delete it,
        // and not while the timer runs.
        'can_edit'   => !$running && $can_change,
        // A forgotten timer's row, and what its form opens with.
        'kept'       => $kept,
    ) + (($kept && $can_change) ? ws_task_time_suggest($row) : array());
}

/**
 * The Time part of the task drawer.
 *
 * @param array $viewer
 * @param array $task
 * @param int[] $assignees
 * @return array|null null when the schema is not there
 */
function ws_task_time_detail($viewer, $task, $assignees)
{
    if (!ws_task_time_ready()) {
        return null;
    }

    $rows = (array) db_items("SELECT * FROM ws_task_time WHERE task_id = '" . (int) $task['id'] . "' ORDER BY worked_on DESC, id DESC LIMIT 200");
    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['user_id'];
    }

    $people = ws_people($ids);
    $entries = array();
    $held_notes = array();
    $manager = ws_task_time_is_manager($viewer);

    foreach (ws_task_time_with_holds($rows) as $row) {
        $entries[] = ws_task_time_present($viewer, $row, $people);

        // For who could change the row otherwise: why its pencil is missing.
        if (!empty($row['invoice_hold']) && ($manager || ((int) $row['user_id'] === (int) $viewer['id']))) {
            $held_notes[$row['invoice_hold']] = ws_task_time_hold_note($row['invoice_hold']);
        }
    }

    // The whole task's time, as its card and the lists count it
    // (ws_task_time_totals()): the list above stops at 200 rows.
    $total = (int) (ws_task_time_totals(array($task['id']))[(int) $task['id']] ?? 0);

    $running = ws_task_time_running($viewer['id']);
    $can_log = ws_task_time_may_log($viewer, $task, $assignees);
    $here = $running ? array('here' => ((int) $running['task_id'] === (int) $task['id'])) : null;

    return array(
        'entries'     => $entries,
        'held_notes'  => array_values(array_unique($held_notes)),
        'total'       => $total,
        'total_label' => ws_task_time_label($total),
        'estimate'    => (int) $task['estimate_minutes'],
        'compare'     => ((int) $task['estimate_minutes'] > 0)
            ? lang(array('string' => '{var:1} spent of {var:2}', 'vars' => array(ws_task_time_label($total), ws_task_time_label($task['estimate_minutes']))))
            : ws_task_time_label($total),
        'share'       => ws_task_time_share($total, $task['estimate_minutes']),
        'can_log'     => $can_log,
        // The timer row's button (ws_task_time_timer_offer()).
        'timer_offer' => ws_task_time_timer_offer($can_log, $here),
        'for_others'  => $manager,
        // The timer of the reader: running here, or on another task.
        'timer'       => $running ? array(
            'id'         => (int) $running['id'],
            'task_id'    => (int) $running['task_id'],
            'here'       => ((int) $running['task_id'] === (int) $task['id']),
            'started_at' => (int) $running['started_at'],
            'number'     => ws_task_number($running['task_id']),
        ) : null,
        // The reader's forgotten timers, for the notice after a start that
        // stopped one.
        'kept'        => ws_task_time_kept_list($viewer),
        'now'         => time(),
        // Where the reader is, and the last day time may be written for.
        'today'       => ws_task_reader_today(),
        'last_day'    => ws_task_time_last_day(),
    );
}

/**
 * The last day time may be written for: today, on the site or where the
 * reader is, whichever is later. A person ahead of the site is already on
 * the next day, and one behind it still has their timer's rows and a
 * colleague's to change. Pure when both days are given.
 *
 * @param string|null $site   Y-m-d, the site's today when null
 * @param string|null $reader Y-m-d, the reader's when null (ws_task_reader_today())
 * @return string Y-m-d
 */
function ws_task_time_last_day($site = null, $reader = null)
{
    return max(
        ($site === null) ? date('Y-m-d') : (string) $site,
        ($reader === null) ? ws_task_reader_today() : (string) $reader
    );
}

/**
 * The button of the drawer's timer row: Stop while the reader's timer runs
 * on this task, even once they may no longer write time on it (taken off the
 * task while it ran, the Stop being theirs to press), Start for one who may
 * write time, nothing otherwise. Pure.
 *
 * @param bool       $can_log ws_task_time_may_log() for the reader
 * @param array|null $timer   the reader's running timer: here (on this task)
 * @return string stop, start or ''
 */
function ws_task_time_timer_offer($can_log, $timer)
{
    if (is_array($timer) && !empty($timer['here'])) {
        return 'stop';
    }

    return $can_log ? 'start' : '';
}

// ─── Writing ────────────────────────────────────────────────────────────

/**
 * Stops a running timer and keeps what it counted, or what its person says
 * they worked. One forgotten (ws_task_time_forgotten()), with nobody
 * to ask, is kept as not billable and its person told.
 *
 * @param array    $row
 * @param int|null $worked the person's answer in minutes, null when not asked
 * @param bool     $tell   false where the person is told later (a task that
 *                         goes to the bin: ws_task_time_tell_restored())
 * @return array minutes, kept (a forgotten timer, not billable)
 */
function ws_task_time_close($row, $worked = null, $tell = true)
{
    $now = time();
    $minutes = ws_task_time_elapsed($row['started_at'], $now);
    $kept = ($worked === null) && ws_task_time_forgotten($row['started_at'], $now, ws_task_time_day($row['user_id']));

    if ($worked !== null) {
        $minutes = max(1, min($minutes, (int) $worked));
    }

    db("UPDATE ws_task_time SET minutes = '" . $minutes . "'" . ($kept ? ', billable = ' . WS_TASK_TIME_KEPT : '') . "
        WHERE id = '" . (int) $row['id'] . "' AND minutes = 0");

    if (mysqli_affected_rows(db::$con) > 0) {
        $task = ws_task($row['task_id']);

        if ($task) {
            ws_task_time_announce($task, ws_task_time_entry($row['id']));

            if ($kept && $tell) {
                ws_task_time_tell($row['user_id'], $row['task_id']);
            }
        }
    }

    return array('minutes' => $minutes, 'kept' => $kept);
}

/**
 * Tells a person in their inbox that a forgotten timer of theirs was kept as
 * not billable; the line opens the task, where the time is corrected.
 *
 * @param int $user_id
 * @param int $task_id
 */
function ws_task_time_tell($user_id, $task_id)
{
    if (function_exists('ws_notify')) {
        ws_notify($user_id, 'timer_kept', array('task_id' => (int) $task_id, 'actor_id' => 0));
    }
}

/**
 * A task came back from the bin: the people whose forgotten timers its
 * delete stopped are told now, as nothing could be corrected there before.
 *
 * @param int $task_id
 */
function ws_task_time_tell_restored($task_id)
{
    if (!ws_task_time_ready()) {
        return;
    }

    foreach ((array) db_values("SELECT DISTINCT user_id FROM ws_task_time
        WHERE task_id = '" . (int) $task_id . "' AND minutes > 0 AND billable = " . WS_TASK_TIME_KEPT) as $user_id) {
        ws_task_time_tell($user_id, $task_id);
    }
}

/**
 * A forgotten timer's row was corrected or deleted: its line in the person's
 * inbox is read once none of theirs is left on the task.
 *
 * @param array $entry the row as it was
 */
function ws_task_time_settle($entry)
{
    if (!ws_task_time_is_kept($entry) || !function_exists('ws_inbox_settled')) {
        return;
    }

    if (!db_value("SELECT id FROM ws_task_time WHERE task_id = '" . (int) $entry['task_id'] . "' AND user_id = '" . (int) $entry['user_id'] . "'
        AND minutes > 0 AND billable = " . WS_TASK_TIME_KEPT . " LIMIT 1")) {
        ws_inbox_settled(array('timer_kept'), 'task_id', $entry['task_id'], array($entry['user_id']));
    }
}

/**
 * What the inbox line of a forgotten timer says and opens
 * (ws_inbox_describe(), kind timer_kept).
 *
 * @param array      $row  ws_inbox row
 * @param array|null $task
 * @param string     $base the panel's address
 * @return array title, body, url, icon
 */
function ws_task_time_inbox_describe($row, $task, $base)
{
    $number = is_array($task) ? ws_task_number($task['id']) : '';
    $entry = ws_task_time_ready() ? ws_row_ahead('task_timer', (int) ($row['id'] ?? 0)) : null;
    $entry = ($entry === false) ? db_item("SELECT minutes FROM ws_task_time
        WHERE task_id = '" . (int) $row['task_id'] . "' AND user_id = '" . (int) $row['user_id'] . "' AND minutes > 0 AND billable = " . WS_TASK_TIME_KEPT . "
        ORDER BY id DESC LIMIT 1") : $entry;

    return array(
        'title' => is_array($entry)
            ? lang(array('string' => 'Your timer on {var:1} ran for {var:2}', 'vars' => array($number, ws_task_time_ran_label($entry['minutes']))))
            : lang(array('string' => 'Your timer on {var:1} was left running; nothing is left to correct', 'vars' => $number)),
        'body'  => (is_array($entry) ? lang('The time is kept as not billable. Write how long you worked.') . ' — ' : '') . (is_array($task) ? (string) $task['title'] : ''),
        'url'   => $base . 'workspace_tasks.php?task=' . (int) $row['task_id'],
        'icon'  => 'bi-stopwatch',
    );
}

/**
 * The reader's rows left by forgotten timers and not corrected yet, on tasks
 * they still see, the newest first.
 *
 * @param array $viewer
 * @return array[] task_id, number, title, line
 */
function ws_task_time_kept_list($viewer)
{
    $out = array();

    foreach ((array) db_items("SELECT task_id, minutes FROM ws_task_time
        WHERE user_id = '" . (int) $viewer['id'] . "' AND minutes > 0 AND billable = " . WS_TASK_TIME_KEPT . " AND invoice_id = 0
        ORDER BY id DESC LIMIT 20") as $row) {
        $task = ws_task_time_seen_task($viewer, $row['task_id']);

        if ($task) {
            $number = ws_task_number($row['task_id']);

            $out[] = array(
                'task_id' => (int) $row['task_id'],
                'number'  => $number,
                'title'   => (string) $task['title'],
                'line'    => lang(array('string' => 'The timer on {var:1} ran for {var:2}. Its time is kept as not billable until you correct it.', 'vars' => array($number, ws_task_time_ran_label($row['minutes'])))),
            );
        }
    }

    return $out;
}

/**
 * The question Stop asks of a forgotten timer.
 *
 * @param array $running ws_task_time_running()
 * @param int   $now
 * @return array|null text, entry_id, suggest, seen_at; null when there is nothing to ask
 */
function ws_task_time_question($running, $now)
{
    if (!ws_task_time_forgotten($running['started_at'], $now, ws_task_time_day($running['user_id']))) {
        return null;
    }

    return array(
        'entry_id' => (int) $running['id'],
        'text'     => lang(array('string' => 'It ran for {var:1}. How long did you work?', 'vars' => ws_task_time_ran_label(round(((int) $now - (int) $running['started_at']) / 60)))),
    ) + ws_task_time_suggest($running);
}

/**
 * The minutes of a typed answer to ws_task_time_question(). Pure.
 *
 * @param string $text
 * @param int    $ran  the minutes the timer ran
 * @return array ok, error, minutes
 */
function ws_task_time_answer($text, $ran)
{
    $minutes = ws_task_time_parse($text);
    $error = '';

    if ($minutes < 1) {
        $error = lang('Write the time as minutes or as 1h 30m.');
    } elseif ($minutes > (int) $ran) {
        $error = lang('That is longer than the timer ran.');
    }

    return array('ok' => ($error === ''), 'error' => $error, 'minutes' => $minutes);
}

/**
 * Starts the person's timer on a task. One that runs elsewhere is stopped
 * and kept first.
 *
 * @param array $viewer
 * @param array $task
 * @return array ok, error, id, stopped (the task number of the timer stopped, or ''),
 *               kept (it was a forgotten one, kept as not billable)
 */
function ws_task_time_start($viewer, $task)
{
    if (!ws_task_time_ready() || !ws_task_time_may_log($viewer, $task, ws_task_assignee_ids($task['id']))) {
        return array('ok' => false, 'error' => lang('Only the people on a task, the one who created it and staff can write time on it.'), 'id' => 0, 'stopped' => '', 'kept' => false);
    }

    $running = ws_task_time_running($viewer['id']);
    $stopped = '';
    $kept = false;

    if ($running) {
        if ((int) $running['task_id'] === (int) $task['id']) {
            return array('ok' => true, 'error' => '', 'id' => (int) $running['id'], 'stopped' => '', 'kept' => false);
        }

        $kept = ws_task_time_close($running)['kept'];
        $stopped = ws_task_number($running['task_id']);
    }

    $now = time();

    db("INSERT INTO ws_task_time (task_id, user_id, started_at, minutes, worked_on, note, billable, invoice_id, created_at)
        VALUES ('" . (int) $task['id'] . "', '" . (int) $viewer['id'] . "', '" . $now . "', 0, '" . e(ws_task_reader_today()) . "', '', 1, 0, '" . $now . "')");

    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The time could not be saved.'), 'id' => 0, 'stopped' => $stopped, 'kept' => $kept);
    }

    // Two tabs that start at the same moment both read no running timer and
    // both insert one: the older ones are stopped and kept, so one runs.
    $others = (array) db_items("SELECT * FROM ws_task_time WHERE user_id = '" . (int) $viewer['id'] . "' AND minutes = 0 AND started_at > 0 AND id <> '" . $id . "'");

    foreach (ws_task_time_extra_running($others, $id) as $row) {
        ws_task_time_close($row);
    }

    return array('ok' => true, 'error' => '', 'id' => $id, 'stopped' => $stopped, 'kept' => $kept);
}

/**
 * The running rows of a person to stop once a new timer runs: every one
 * but the new one. Pure.
 *
 * @param array $rows    ws_task_time rows
 * @param int   $keep_id the timer just started
 * @return array
 */
function ws_task_time_extra_running($rows, $keep_id)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (((int) $row['id'] !== (int) $keep_id) && ((int) $row['minutes'] === 0) && ((int) $row['started_at'] > 0)) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * May a Stop sent from a task's drawer stop the running timer? Only while it
 * runs on that task: a tab drawn before the timer moved to another task
 * would otherwise stop that one. No task named (the /timer command) stops it
 * wherever it runs. Pure.
 *
 * @param array|null $running ws_task_time_running()
 * @param int        $task_id the task the Stop was pressed on, 0 for any
 * @return bool
 */
function ws_task_time_stops_here($running, $task_id)
{
    return is_array($running) && (((int) $task_id <= 0) || ((int) $running['task_id'] === (int) $task_id));
}

/**
 * Stops the person's running timer, wherever it runs, or only on the task
 * named (ws_task_time_stops_here()).
 *
 * @param array       $viewer
 * @param int         $task_id the task the Stop was pressed on, 0 for any
 * @param string|null $answer  how long the person says they worked, '' when
 *                             they can be asked and were not yet; null where
 *                             nobody can be asked (the API, a command)
 * @return array ok, error, field, minutes, task_id, kept, ask
 *               (ws_task_time_question(): nothing was stopped)
 */
function ws_task_time_stop($viewer, $task_id = 0, $answer = null)
{
    $out = array('ok' => false, 'error' => '', 'field' => '', 'minutes' => 0, 'task_id' => 0, 'kept' => false, 'ask' => null);
    $running = ws_task_time_ready() ? ws_task_time_running($viewer['id']) : null;

    if (!$running) {
        return array('error' => lang('No timer of yours is running.')) + $out;
    }

    $out['task_id'] = (int) $running['task_id'];

    if (!ws_task_time_stops_here($running, $task_id)) {
        return array('error' => lang('Your timer runs on another task now.')) + $out;
    }

    $worked = null;

    if ((string) $answer !== '') {
        $read = ws_task_time_answer($answer, ws_task_time_elapsed($running['started_at'], time()));

        if (!$read['ok']) {
            return array('error' => $read['error'], 'field' => 'minutes') + $out;
        }

        $worked = $read['minutes'];
    } elseif ($answer !== null) {
        $ask = ws_task_time_question($running, time());

        if ($ask !== null) {
            return array('ok' => true, 'ask' => $ask) + $out;
        }
    }

    return array('ok' => true) + ws_task_time_close($running, $worked) + $out;
}

/**
 * Whether the person may write this time by hand: the checks of
 * ws_task_time_add(), made on their own so that a proposal meets the same
 * refusals.
 *
 * @param array $viewer
 * @param array $task
 * @param array $data see ws_task_time_add()
 * @return array ok, error, field, data (user_id, minutes, worked_on, note, billable)
 */
function ws_task_time_add_check($viewer, $task, $data)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'data' => array());
    };

    if (!ws_task_time_ready()) {
        return $fail(lang('The database has to be updated first.'));
    }

    $user_id = ((int) ($data['user_id'] ?? 0) > 0) ? (int) $data['user_id'] : (int) $viewer['id'];

    if (!ws_task_time_may_log($viewer, $task, ws_task_assignee_ids($task['id']), $user_id)) {
        return $fail(($user_id === (int) $viewer['id'])
            ? lang('Only the people on a task, the one who created it and staff can write time on it.')
            : lang('Only staff can write time for somebody else.'), 'user_id');
    }

    if (($user_id !== (int) $viewer['id']) && !ws_is_team_member($user_id)) {
        return $fail(lang('Time can only be written for members of the team.'), 'user_id');
    }

    // A number of minutes (the API), or what was typed ("1s 30d").
    $minutes = (isset($data['minutes']) && preg_match('/^[0-9]+$/', (string) $data['minutes']))
        ? (int) $data['minutes']
        : ws_task_time_parse((string) ($data['text'] ?? ($data['minutes'] ?? '')));

    if ($minutes < 1) {
        return $fail(lang('Write the time as minutes or as 1h 30m.'), 'minutes');
    }

    if ($minutes > WS_TASK_TIME_MAX) {
        return $fail(lang('That is more time than one entry can hold.'), 'minutes');
    }

    $day = ws_date_or_null($data['worked_on'] ?? '');

    if ($day === false) {
        return $fail(lang('Write the date as day.month.year.'), 'worked_on');
    }

    $day = $day ?: ws_task_reader_today();

    if ($day > ws_task_time_last_day()) {
        return $fail(lang('Time cannot be written for a day that has not come yet.'), 'worked_on');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'data' => array(
        'user_id'   => $user_id,
        'minutes'   => $minutes,
        'worked_on' => $day,
        'note'      => ws_task_time_note($data['note'] ?? ''),
        'billable'  => array_key_exists('billable', $data) ? (!empty($data['billable']) ? 1 : 0) : 1,
    ));
}

/**
 * Writes time spent by hand.
 *
 * @param array $viewer
 * @param array $task
 * @param array $data minutes (int) or text ("1s 30d"), worked_on, note, billable, user_id
 * @return array ok, error, field, id
 */
function ws_task_time_add($viewer, $task, $data)
{
    $check = ws_task_time_add_check($viewer, $task, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'id' => 0);
    }

    $entry = $check['data'];

    db("INSERT INTO ws_task_time (task_id, user_id, started_at, minutes, worked_on, note, billable, invoice_id, created_at)
        VALUES ('" . (int) $task['id'] . "', '" . (int) $entry['user_id'] . "', 0, '" . (int) $entry['minutes'] . "', '" . e($entry['worked_on']) . "', '" . e($entry['note']) . "', '" . (int) $entry['billable'] . "', 0, '" . time() . "')");

    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The time could not be saved.'), 'field' => '', 'id' => 0);
    }

    ws_task_time_announce($task, ws_task_time_entry($id));

    return array('ok' => true, 'error' => '', 'field' => '', 'id' => $id);
}

/**
 * Whether the person may delete a time row: their own, or anybody's for
 * staff. A row on an invoice stays until the tie is undone. Pure.
 *
 * @param array $viewer
 * @param array $entry
 * @return array ok, error
 */
function ws_task_time_delete_check($viewer, $entry)
{
    if (((int) $entry['user_id'] !== (int) $viewer['id']) && !ws_task_time_is_manager($viewer)) {
        return array('ok' => false, 'error' => lang('Only the one who wrote the time, or staff, can delete it.'));
    }

    if ((int) $entry['invoice_id'] > 0) {
        return array('ok' => false, 'error' => ws_task_time_hold_error($entry));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Deletes a time row after ws_task_time_delete_check().
 *
 * @param array $viewer
 * @param array $entry
 * @return array ok, error
 */
function ws_task_time_delete($viewer, $entry)
{
    $check = ws_task_time_delete_check($viewer, $entry);

    if (!$check['ok']) {
        return $check;
    }

    db("DELETE FROM ws_task_time WHERE id = '" . (int) $entry['id'] . "' AND invoice_id = 0");

    ws_task_time_settle($entry);

    return array('ok' => true, 'error' => '');
}

/**
 * A time row's note as it is kept: one line, 255 characters at most.
 *
 * @param string $text
 * @return string
 */
function ws_task_time_note($text)
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $text)), 0, 255);
}

/**
 * May this person change a time row, and to what? Whoever may delete it may
 * change it: their own row, or anybody's for staff. A row on an invoice
 * draft and a running timer stay as they are. Only the fields in $changes
 * change; the others are the row's own. A forgotten timer's row
 * (WS_TASK_TIME_KEPT) whose time is corrected is billable again, unless the
 * change says otherwise.
 *
 * @param array       $viewer
 * @param array       $entry   ws_task_time row
 * @param array       $changes any of minutes, worked_on, note, billable
 * @param string|null $today   Y-m-d, ws_task_time_last_day() when null
 * @return array ok, error, field, status (403 or 422), data (minutes, worked_on, note, billable)
 */
function ws_task_time_update_check($viewer, $entry, $changes, $today = null)
{
    $fail = function ($error, $field = '', $status = 422) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'status' => $status, 'data' => array());
    };

    $today = ($today === null) ? ws_task_time_last_day() : (string) $today;

    if (((int) $entry['user_id'] !== (int) $viewer['id']) && !ws_task_time_is_manager($viewer)) {
        return $fail(lang('Only the one who wrote the time, or staff, can change it.'), '', 403);
    }

    if ((int) $entry['invoice_id'] > 0) {
        return $fail(ws_task_time_hold_error($entry), 'entry_id');
    }

    if (((int) $entry['minutes'] === 0) && ((int) $entry['started_at'] > 0)) {
        return $fail(lang('A running timer cannot be changed. Stop it first.'), 'entry_id');
    }

    $data = array(
        'minutes'   => (int) $entry['minutes'],
        'worked_on' => (string) $entry['worked_on'],
        'note'      => (string) $entry['note'],
        'billable'  => ws_task_time_is_kept($entry) ? WS_TASK_TIME_KEPT : (((int) $entry['billable'] === 1) ? 1 : 0),
    );

    if (array_key_exists('minutes', $changes)) {
        $minutes = (int) $changes['minutes'];

        if ($minutes < 1) {
            return $fail(lang('Write the time as minutes or as 1h 30m.'), 'minutes');
        }

        if ($minutes > WS_TASK_TIME_MAX) {
            return $fail(lang('That is more time than one entry can hold.'), 'minutes');
        }

        $data['minutes'] = $minutes;
        $data['billable'] = ws_task_time_is_kept($entry) ? 1 : $data['billable'];
    }

    if (array_key_exists('worked_on', $changes)) {
        $day = ws_date_or_null($changes['worked_on']);

        if (!$day) {
            return $fail(lang('Write the date as day.month.year.'), 'worked_on');
        }

        if ($day > $today) {
            return $fail(lang('Time cannot be written for a day that has not come yet.'), 'worked_on');
        }

        $data['worked_on'] = $day;
    }

    if (array_key_exists('note', $changes)) {
        $data['note'] = ws_task_time_note($changes['note']);
    }

    if (array_key_exists('billable', $changes)) {
        $data['billable'] = !empty($changes['billable']) ? 1 : 0;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'data' => $data);
}

/**
 * The changes the panel's edit form sends, for ws_task_time_update(): the
 * typed time read by ws_task_time_parse() (0 when it cannot be read, which
 * the check refuses on minutes), the day, the note and billable.
 *
 * @param array $request text, worked_on, note, billable
 * @return array minutes, worked_on, note, billable
 */
function ws_task_time_panel_changes($request)
{
    return array(
        'minutes'   => ws_task_time_parse((string) ($request['text'] ?? '')),
        'worked_on' => (string) ($request['worked_on'] ?? ''),
        'note'      => trim((string) ($request['note'] ?? '')),
        'billable'  => !empty($request['billable']),
    );
}

/**
 * Changes a time row after ws_task_time_update_check(). The row is written
 * only while it is still off any invoice and not a running timer.
 *
 * @param array $viewer
 * @param array $entry
 * @param array $changes
 * @return array ok, error, field, status
 */
function ws_task_time_update($viewer, $entry, $changes)
{
    $checked = ws_task_time_update_check($viewer, $entry, $changes);

    if (!$checked['ok']) {
        return $checked;
    }

    $data = $checked['data'];

    db("UPDATE ws_task_time SET minutes = '" . (int) $data['minutes'] . "', worked_on = '" . e($data['worked_on']) . "',
        note = '" . e($data['note']) . "', billable = '" . (int) $data['billable'] . "'
        WHERE id = '" . (int) $entry['id'] . "' AND invoice_id = 0 AND minutes > 0");

    ws_task_time_settle($entry);

    return $checked;
}

/**
 * Tells the API's subscribers about time that was written.
 *
 * @param array $task
 * @param array $entry
 */
function ws_task_time_announce($task, $entry)
{
    if (!is_array($task) || !is_array($entry) || ((int) $entry['minutes'] <= 0)) {
        return;
    }

    pg_announce('workspace.task.time_logged', array(
        'id'         => (int) $entry['id'],
        'task_id'    => (int) $task['id'],
        'channel_id' => (int) $task['channel_id'],
        'user_id'    => (int) $entry['user_id'],
        'minutes'    => (int) $entry['minutes'],
        'worked_on'  => (string) $entry['worked_on'],
        'billable'   => ((int) $entry['billable'] === 1),
        'timer'      => ((int) $entry['started_at'] > 0),
    ));
}

// ─── The channel's card ─────────────────────────────────────────────────

/**
 * May this person turn the channel's time into an ERP invoice draft? The
 * ERP is on, the channel's customer is a current account, and the person
 * holds the ERP's invoice right - staff, or manage_erp without the
 * accountant's read-only right - and may write in the channel, where the
 * decision line goes.
 *
 * @param array $viewer
 * @param array $user    validate_user()
 * @param array $channel
 * @return bool
 */
function ws_task_time_can_invoice($viewer, $user, $channel)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !ws_task_time_ready() || !is_array($channel)) {
        return false;
    }

    list($type, $id) = ws_channel_customer_of($channel);

    if (($type !== 'erp_account') || ($id <= 0)) {
        return false;
    }

    $staff = ((int) $viewer['role'] < 3);

    if (!$staff && (empty($user['manage_erp']) || !empty($user['manage_erp_readonly']))) {
        return false;
    }

    return ws_can_post_channel($viewer, $channel);
}

/**
 * ws_task_time_can_invoice() for a reader built by ws_viewer(), which holds
 * the ERP right as the user row does.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_task_time_viewer_can_invoice($viewer, $channel)
{
    return ws_task_time_can_invoice($viewer, array(
        'manage_erp'          => !empty($viewer['erp']),
        'manage_erp_readonly' => !empty($viewer['erp_readonly']),
    ), $channel);
}

/**
 * May this person undo the tie of time to an invoice? Staff any; a person
 * who may invoice the channel's time the ones they made themselves. The maker
 * counts and not who wrote the time down: a draft takes everybody's unbilled
 * time in the channel. Pure.
 *
 * @param array $viewer
 * @param bool  $can_invoice ws_task_time_can_invoice()
 * @param int   $maker_id    who made the invoice, 0 when not known
 * @return bool
 */
function ws_task_time_may_unlink($viewer, $can_invoice, $maker_id)
{
    if (ws_task_time_is_manager($viewer)) {
        return true;
    }

    return $can_invoice && ((int) $maker_id > 0) && ((int) $maker_id === (int) $viewer['id']);
}

/**
 * One line of the ERP's audit trail about an invoice and the time on it.
 * Without the ERP there is no trail and nothing is written.
 *
 * @param int    $invoice_id
 * @param string $description
 * @param array  $detail
 * @return void
 */
function ws_task_time_audit($invoice_id, $description, $detail)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return;
    }

    if (!function_exists('erp_audit_write')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    erp_audit_write(array(
        'event'       => 'log',
        'object_type' => 'invoice',
        'object_id'   => (int) $invoice_id,
        'description' => $description,
        'detail'      => $detail,
    ));
}

/**
 * Who made each draft, from the audit lines ws_task_time_invoice() wrote,
 * oldest first. Pure.
 *
 * @param array $rows object_id, detail
 * @return array invoice id => user id
 */
function ws_task_time_makers_from($rows)
{
    $makers = array();

    foreach ($rows as $row) {
        $detail = json_decode((string) $row['detail'], true);

        if (is_array($detail) && !empty($detail['hours_draft_by'])) {
            $makers[(int) $row['object_id']] = (int) $detail['hours_draft_by'];
        }
    }

    return $makers;
}

/**
 * Who made the drafts that were deleted since: their rows are gone, the
 * audit trail's lines stay. A draft made before those lines were written has
 * no maker here, and its tie is left to staff.
 *
 * @param int[] $invoice_ids
 * @return array invoice id => user id
 */
function ws_task_time_deleted_makers($invoice_ids)
{
    $ids = implode(',', array_map('intval', $invoice_ids));

    if (($ids === '') || !waf_table_has_column('erp_audit_log', 'request_id')) {
        return array();
    }

    return ws_task_time_makers_from((array) db_items("SELECT object_id, detail FROM erp_audit_log
        WHERE object_type = 'invoice' AND object_id IN (" . $ids . ") AND event = 'log' ORDER BY id"));
}

/**
 * What the channel's Summary tab shows about the time spent on its tasks.
 *
 * @param array $viewer
 * @param array $user    validate_user()
 * @param array $channel
 * @return array|null null when the schema is not there
 */
function ws_task_time_channel($viewer, $user, $channel)
{
    if (!ws_task_time_ready()) {
        return null;
    }

    $channel_id = (int) $channel['id'];
    $from = "FROM ws_task_time tt INNER JOIN ws_tasks t ON t.id = tt.task_id AND t.channel_id = '" . $channel_id . "' AND " . ws_task_live_sql('t') . " WHERE tt.minutes > 0";

    $sums = db_item("SELECT COALESCE(SUM(tt.minutes), 0) AS total,
            COALESCE(SUM(IF(tt.worked_on >= '" . e(date('Y-m-01')) . "', tt.minutes, 0)), 0) AS month,
            COALESCE(SUM(IF(tt.billable = 1 AND tt.invoice_id = 0, tt.minutes, 0)), 0) AS unbilled,
            MIN(IF(tt.billable = 1 AND tt.invoice_id = 0, tt.worked_on, NULL)) AS unbilled_from,
            COUNT(*) AS entries " . $from);

    $by_person = array();
    $rows = (array) db_items("SELECT tt.user_id, SUM(tt.minutes) AS minutes " . $from . " GROUP BY tt.user_id ORDER BY minutes DESC");
    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['user_id'];
    }

    $people = ws_people($ids);

    foreach ($rows as $row) {
        $by_person[] = array(
            'person'  => $people[(int) $row['user_id']] ?? null,
            'minutes' => (int) $row['minutes'],
            'label'   => ws_task_time_label($row['minutes']),
        );
    }

    // The drafts the rows went on, for the tie to be undone.
    $invoices = array();
    $tied = array();
    $stored = array();
    $held_entries = 0;
    $held_minutes = 0;

    foreach ((array) db_items("SELECT tt.invoice_id, COUNT(*) AS entries, SUM(tt.minutes) AS minutes " . $from . " AND tt.invoice_id > 0 GROUP BY tt.invoice_id ORDER BY tt.invoice_id DESC") as $row) {
        $tied[(int) $row['invoice_id']] = $row;
    }

    if (!empty($tied)) {
        foreach ((array) db_items("SELECT id, status, full_number, created_by FROM erp_invoices WHERE id IN (" . implode(',', array_keys($tied)) . ")") as $row) {
            $stored[(int) $row['id']] = $row;
        }
    }

    $live = array_filter($stored, function ($invoice) {
        return (string) $invoice['status'] !== 'cancelled';
    });
    $lineless_of = ws_task_time_lineless_of($channel_id, array_keys($live));
    $can_invoice = ws_task_time_can_invoice($viewer, $user, $channel);
    $deleted_makers = $can_invoice ? ws_task_time_deleted_makers(array_keys(array_diff_key($tied, $stored))) : array();

    foreach ($tied as $invoice_id => $row) {
        $invoice = $stored[$invoice_id] ?? null;
        $lineless = $lineless_of[$invoice_id] ?? array();
        $held = ws_task_time_held($row, $invoice, $lineless);
        $held_entries += $held['entries'];
        $held_minutes += $held['minutes'];

        // The latest twenty, and any older one that holds unbilled time.
        if ((count($invoices) >= 20) && ($held['entries'] === 0)) {
            continue;
        }

        $can_unlink = ws_task_time_unlinkable($invoice);
        $page = ws_task_time_invoice_page($invoice_id, $invoice);
        $maker_id = is_array($invoice) ? (int) $invoice['created_by'] : ($deleted_makers[$invoice_id] ?? 0);
        $state = ws_task_time_invoice_state($invoice, array_map(function ($task) {
            return $task['minutes'];
        }, $lineless), array_keys(array_filter($lineless, function ($task) {
            return !empty($task['returned']);
        })));

        $invoices[] = array(
            'id'         => (int) $row['invoice_id'],
            'label'      => lang(array('string' => 'Invoice #{var:1} · {var:2}', 'vars' => array((int) $row['invoice_id'], $state['label']))),
            'note'       => $state['note'],
            'confirm'    => $state['confirm'],
            'entries'    => (int) $row['entries'],
            'minutes'    => (int) $row['minutes'],
            'time_label' => ws_task_time_label($row['minutes']),
            'url'        => (($page !== '') && !empty($viewer['erp'])) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $page : '',
            'can_unlink' => ws_task_time_may_unlink($viewer, $can_invoice, $maker_id) && ($can_unlink || !empty($lineless)),
        );
    }

    $total = (int) ($sums['total'] ?? 0);

    return array(
        'total'          => $total,
        'total_label'    => ws_task_time_label($total),
        'month'          => (int) ($sums['month'] ?? 0),
        'month_label'    => ws_task_time_label($sums['month'] ?? 0),
        'unbilled'       => (int) ($sums['unbilled'] ?? 0),
        'unbilled_label' => ws_task_time_label($sums['unbilled'] ?? 0),
        'entries'        => (int) ($sums['entries'] ?? 0),
        'people'         => $by_person,
        'invoices'       => $invoices,
        'held_note'      => ws_task_time_held_note($held_entries, $held_minutes),
        'can_invoice'    => $can_invoice,
        // Whether the card types the channel's hourly rates (time_rates.php).
        'can_rate'       => ws_task_time_can_rate($user),
        // The home currency, which the draft and its rate are in.
        'currency'       => defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : '',
        'tax'            => $can_invoice ? ws_task_time_channel_tax($channel) : null,
        'today'          => ws_task_time_last_day(),
        // The first day the draft form opens with.
        'from'           => ws_task_time_form_from(date('Y-m-01'), $sums['unbilled_from'] ?? null),
    );
}

/**
 * May this person read and write the stored hourly rates? As
 * ws_time_rates_may(), which is loaded only then.
 *
 * @param array $user validate_user()
 * @return bool
 */
function ws_task_time_can_rate($user)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('ws_time_rates')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates.php');

    return ws_time_rates_may($user);
}

/**
 * The tax the draft form opens with for a channel's current account: the
 * rate the invoice editor and the checkout would charge it, under the name
 * the store gives its tax.
 *
 * @param array $channel ws_task_time_can_invoice() was asked
 * @return array label, rate
 */
function ws_task_time_channel_tax($channel)
{
    if (!function_exists('erp_account_zone_rate')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    list(, $account_id) = ws_channel_customer_of($channel);

    return ws_task_time_invoice_tax(erp_account_zone_rate((int) $account_id), erp_tax_label('percent'));
}

/**
 * The draft form's tax box: its caption and the rate as it is typed. Pure.
 *
 * @param float  $rate
 * @param string $label
 * @return array label, rate
 */
function ws_task_time_invoice_tax($rate, $label)
{
    return array('label' => (string) $label, 'rate' => erp_quantity_text((float) $rate));
}

/**
 * The mark an invoice line of a task's hours carries in
 * erp_invoice_items.source_line, which the invoice editor keeps with the
 * line. A purchase order line's key there is hexadecimal, so the two are
 * never mixed up. Pure.
 *
 * @param int $task_id
 * @param int $user_id whose hours alone the line bills, 0 for everybody's
 * @return string 16 characters at most, what the column holds
 */
function ws_task_time_line_key($task_id, $user_id = 0)
{
    if ((int) $user_id <= 0) {
        return 'task' . (int) $task_id;
    }

    $packed = function ($id) {
        return str_pad(base_convert((string) (int) $id, 10, 36), 7, '0', STR_PAD_LEFT);
    };

    return 't' . $packed($task_id) . 'u' . $packed($user_id);
}

/**
 * The tasks whose time is on an invoice that has no line of theirs any more.
 * An invoice none of whose lines names a task says nothing: its draft was
 * made before lines did, or was written again over the API. A line given
 * back whole with a return bills nobody either, so its task counts as one
 * without a line. A line for one person bills that person's time alone. Pure.
 *
 * @param array $minutes  task id, or "task id:user id" => its time on the invoice
 * @param array $keys     source_line of the invoice's lines
 * @param array $returned source_line of those given back whole
 * @return array those of $minutes without a line
 */
function ws_task_time_lineless($minutes, $keys, $returned = array())
{
    $read = function ($sources) {
        $named = array();

        foreach ($sources as $source_line) {
            if (($task_id = erp_source_line_task($source_line)) > 0) {
                $named[] = $task_id . ':' . erp_source_line_person($source_line);
            }
        }

        return $named;
    };
    $named = $read($keys);

    if (empty($named)) {
        return array();
    }

    $billed = array_diff($named, $read($returned));

    return array_filter($minutes, function ($whose) use ($billed) {
        list($task_id, $user_id) = array_map('intval', explode(':', $whose . ':0'));

        return !in_array($task_id . ':0', $billed, true) && !in_array($task_id . ':' . $user_id, $billed, true);
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * Whether nothing is left on an invoice line after its returns. Pure.
 *
 * @param array $line erp_invoice_items row (quantity, returned_qty)
 * @return bool
 */
function ws_task_time_line_returned($line)
{
    $quantity = (float) ($line['quantity'] ?? 0);

    // Half of the last of the four stored places.
    return ($quantity > 0) && (($quantity - (float) ($line['returned_qty'] ?? 0)) < 0.00005);
}

/**
 * ws_task_time_lineless() for a channel's time on stored invoices.
 *
 * @param int   $channel_id
 * @param int[] $invoice_ids
 * @return array invoice id => task id => entries, minutes, people (whose
 *               time it is), returned (its line stands on the invoice and
 *               was given back)
 */
function ws_task_time_lineless_of($channel_id, $invoice_ids)
{
    $ids = implode(',', array_map('intval', $invoice_ids));

    if (($ids === '') || !waf_table_has_column('erp_invoice_items', 'source_line')) {
        return array();
    }

    $times = array();
    $tasks = array();
    $keys = array();
    $returned = array();

    foreach ((array) db_items("SELECT tt.invoice_id, tt.task_id, tt.user_id, COUNT(*) AS entries, SUM(tt.minutes) AS minutes FROM ws_task_time tt
        INNER JOIN ws_tasks t ON t.id = tt.task_id AND t.channel_id = '" . (int) $channel_id . "'
        WHERE tt.invoice_id IN (" . $ids . ") GROUP BY tt.invoice_id, tt.task_id, tt.user_id ORDER BY tt.task_id, tt.user_id") as $row) {
        $times[(int) $row['invoice_id']][(int) $row['task_id'] . ':' . (int) $row['user_id']] = array('entries' => (int) $row['entries'], 'minutes' => (int) $row['minutes']);
    }

    foreach ((array) db_items("SELECT invoice_id, source_line, quantity, returned_qty FROM erp_invoice_items WHERE invoice_id IN (" . $ids . ") AND source_line <> ''") as $row) {
        $keys[(int) $row['invoice_id']][] = (string) $row['source_line'];

        if (ws_task_time_line_returned($row)) {
            $returned[(int) $row['invoice_id']][] = (string) $row['source_line'];
        }
    }

    foreach ($times as $invoice_id => $rows) {
        $lines = $keys[$invoice_id] ?? array();
        $given_back = $returned[$invoice_id] ?? array();

        foreach (ws_task_time_lineless($rows, $lines, $given_back) as $whose => $time) {
            list($task_id, $user_id) = array_map('intval', explode(':', $whose));
            $task = $tasks[$invoice_id][$task_id] ?? array('entries' => 0, 'minutes' => 0, 'people' => array(), 'returned' => false);

            $task['entries'] += $time['entries'];
            $task['minutes'] += $time['minutes'];
            $task['people'][] = $user_id;
            $task['returned'] = $task['returned'] || !empty(array_intersect(array(ws_task_time_line_key($task_id), ws_task_time_line_key($task_id, $user_id)), $given_back));
            $tasks[$invoice_id][$task_id] = $task;
        }
    }

    return $tasks;
}

/**
 * The time an invoice holds and bills to nobody: all of it once the invoice
 * was cancelled or its draft deleted, else that whose line was taken off or
 * given back. Pure.
 *
 * @param array      $row      entries, minutes tied to the invoice
 * @param array|null $invoice  erp_invoices row
 * @param array      $lineless one invoice of ws_task_time_lineless_of()
 * @return array entries, minutes
 */
function ws_task_time_held($row, $invoice, $lineless = array())
{
    $gone = !is_array($invoice) || ((string) $invoice['status'] === 'cancelled');

    return array(
        'entries' => $gone ? (int) $row['entries'] : array_sum(array_column($lineless, 'entries')),
        'minutes' => $gone ? (int) $row['minutes'] : array_sum(array_column($lineless, 'minutes')),
    );
}

/**
 * What the draft form says of the time it cannot offer. Pure.
 *
 * @param int $entries
 * @param int $minutes
 * @return string '' when there is none
 */
function ws_task_time_held_note($entries, $minutes)
{
    return ($entries > 0) ? (((int) $entries === 1) ? lang(array('string' => 'Not offered here, as an invoice still holds it without billing it: 1 time entry, {var:1}. Undo its tie to the invoice first.', 'vars' => ws_task_time_label($minutes))) : lang(array(
        'string' => 'Not offered here, as an invoice still holds it without billing it: {var:1} time entries, {var:2}. Undo its tie to the invoice first.',
        'vars'   => array((int) $entries, ws_task_time_label($minutes)),
    ))) : '';
}

/**
 * The first day the draft form opens with: the month's first, or the day of
 * the oldest unbilled time when that is earlier, so that time written late
 * for a month already billed is not left behind unseen. Pure.
 *
 * @param string      $month_start Y-m-d
 * @param string|null $oldest      Y-m-d, null when nothing is unbilled
 * @return string Y-m-d
 */
function ws_task_time_form_from($month_start, $oldest)
{
    $oldest = (string) $oldest;

    return (($oldest > '0000-00-00') && ($oldest < (string) $month_start)) ? $oldest : (string) $month_start;
}

/**
 * What the card says of an invoice time went on: its state, a note where
 * the time waits for the tie to be undone (the invoice was cancelled or its
 * draft deleted, so nobody is billed for it and "Unbilled" does not count
 * it), and the question asked before the tie is undone. Where lines were
 * taken off a standing invoice, or given back with a return, note and
 * question are about their time. Pure.
 *
 * @param array|null $invoice  erp_invoices row (status, full_number)
 * @param array      $lineless task id => minutes without a line
 * @param int[]      $returned the tasks of $lineless whose line was given back
 * @return array label, note, confirm
 */
function ws_task_time_invoice_state($invoice, $lineless = array(), $returned = array())
{
    $status = is_array($invoice) ? (string) $invoice['status'] : '';

    if (!empty($lineless) && ($status !== '') && ($status !== 'cancelled')) {
        $told = function ($tasks) {
            return array(ws_task_time_label(array_sum($tasks)), implode(', ', array_map('ws_task_number', array_keys($tasks))));
        };
        $given_back = array_intersect_key($lineless, array_flip($returned));
        $taken_off = array_diff_key($lineless, $given_back);
        $notes = array();

        if (!empty($taken_off)) {
            $notes[] = lang(array('string' => '{var:1} has no line on the invoice: {var:2}', 'vars' => $told($taken_off)));
        }

        if (!empty($given_back)) {
            $notes[] = lang(array('string' => '{var:1} was given back with a return invoice: {var:2}', 'vars' => $told($given_back)));
        }

        return array(
            'label'   => ($status === 'draft') ? lang('Draft') : (string) $invoice['full_number'],
            'note'    => implode(' · ', $notes),
            'confirm' => empty($given_back)
                ? lang(array('string' => 'Undo the tie of the time without a line ({var:1}: {var:2})? It can be invoiced again; the rest stays on the invoice.', 'vars' => $told($lineless)))
                : lang(array('string' => 'Undo the tie of the time the invoice no longer bills ({var:1}: {var:2})? It can be invoiced again.', 'vars' => $told($lineless))),
        );
    }

    if ($status === 'draft') {
        return array(
            'label'   => lang('Draft'),
            'note'    => '',
            'confirm' => lang('Undo the tie of this time to the draft? The draft keeps its lines: delete it, or the same time can be billed twice.'),
        );
    }

    $gone = ($status === '') || ($status === 'cancelled');

    if ($status === '') {
        $label = lang('Deleted');
    } elseif ($status === 'cancelled') {
        $label = lang(array('string' => '{var:1} cancelled', 'vars' => (string) $invoice['full_number']));
    } else {
        $label = (string) $invoice['full_number'];
    }

    return array(
        'label'   => $label,
        'note'    => $gone ? lang('This time is not billed. Undo the tie to invoice it again.') : '',
        'confirm' => lang('Undo the tie of this time to the invoice? The time can be invoiced again.'),
    );
}

/**
 * May the tie of the rows to this invoice be undone? While it is a draft,
 * or gone, or cancelled; an issued invoice keeps its hours, or they would be
 * billed again.
 *
 * @param array|null $invoice erp_invoices row
 * @return bool
 */
function ws_task_time_unlinkable($invoice)
{
    return !is_array($invoice) || in_array((string) $invoice['status'], array('draft', 'cancelled'), true);
}

/**
 * The panel page an invoice opens on. Pure.
 *
 * @param int        $invoice_id
 * @param array|null $invoice erp_invoices row
 * @return string '' for a deleted draft
 */
function ws_task_time_invoice_page($invoice_id, $invoice)
{
    if (!is_array($invoice)) {
        return '';
    }

    return (((string) $invoice['status'] === 'draft') ? 'edit_erp_invoice_draft.php' : 'edit_erp_invoice.php') . '?id=' . (int) $invoice_id;
}

/**
 * The days work was done in, as an ERP document writes a day. Pure.
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @return string '' when a day is not known
 */
function ws_task_time_period_text($first, $last)
{
    $from = erp_document_date($first);
    $to = erp_document_date($last);

    if (($from === '') || ($to === '')) {
        return '';
    }

    return ($from === $to) ? $from : $from . ' - ' . $to;
}

/**
 * What the customer reads on an invoice draft made from time: that it is
 * time spent, and its days. The channel's and the tasks' names are the
 * team's own and are never written here. In lang()'s language, the one the
 * invoice is drawn in. Pure.
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @return array line, note
 */
function ws_task_time_bill_texts($first, $last)
{
    $period = ws_task_time_period_text($first, $last);

    // Both texts are in every language pack: a text not translated yet would
    // reach the customer in English.
    return array(
        'line' => lang('Time spent') . (($period !== '') ? ', ' . $period : ''),
        'note' => ($period !== '') ? lang('Period') . ': ' . $period : '',
    );
}

/**
 * ws_task_time_bill_texts() in the language the account is written to in: the
 * draft is made in the panel, whose language may be another. Pure.
 *
 * @param string $first     Y-m-d
 * @param string $last      Y-m-d
 * @param string $language  erp_account_language(); '' for the site's
 * @return array line, note
 */
function ws_task_time_account_texts($first, $last, $language)
{
    return erp_outsider_lang($language, function () use ($first, $last) {
        return ws_task_time_bill_texts($first, $last);
    });
}

/**
 * A channel's unbilled billable time between two days, from the FROM clause on.
 *
 * @param int    $channel_id
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return string SQL; the time is tt
 */
function ws_task_time_unbilled_sql($channel_id, $from, $to)
{
    return "FROM ws_task_time tt
        INNER JOIN ws_tasks t ON t.id = tt.task_id AND t.channel_id = '" . (int) $channel_id . "' AND " . ws_task_live_sql('t') . "
        WHERE tt.minutes > 0 AND tt.billable = 1 AND tt.invoice_id = 0
        AND tt.worked_on >= '" . e($from) . "' AND tt.worked_on <= '" . e($to) . "'";
}

/**
 * Turns the channel's unbilled billable time between two days into an ERP
 * invoice draft: one line per task, or per task and person where the rates
 * typed in differ (ws_task_time_bill_lines()), with the days worked, the hours
 * rounded to four decimals, the rate and the VAT rate typed in. The rows
 * are locked while it is written and take the draft's id in the same
 * transaction; a refused draft leaves them as they were. The channel gets a
 * locked decision line, the audit trail who made the draft.
 *
 * @param array $viewer
 * @param array $user    validate_user()
 * @param array $channel
 * @param array $data    from, to (Y-m-d), rate (typed money), rates (user id
 *                       => typed money, that person's own; an empty one for
 *                       everybody else the form showed), tax_rate
 * @return array ok, error, field, invoice_id, entries, minutes
 */
function ws_task_time_invoice($viewer, $user, $channel, $data)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'invoice_id' => 0, 'entries' => 0, 'minutes' => 0);
    };

    if (!ws_task_time_can_invoice($viewer, $user, $channel)) {
        return $fail(lang('An invoice draft needs the ERP, a current account as the channel\'s customer and the right to write invoices.'));
    }

    if (!function_exists('erp_invoice_draft_save')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time_rates.php');

    list(, $account_id) = ws_channel_customer_of($channel);

    $from = ws_date_or_null($data['from'] ?? '');
    $to = ws_date_or_null($data['to'] ?? '');

    if (($from === false) || ($to === false)) {
        return $fail(lang('Write the date as day.month.year.'), ($from === false) ? 'from' : 'to');
    }

    $from = $from ?: '0000-00-00';
    $to = $to ?: date('Y-m-d');

    if ($from > $to) {
        return $fail(lang('The first day cannot be after the last.'), 'from');
    }

    $rates = ws_task_time_rates_read((string) ($data['rate'] ?? ''), $data['rates'] ?? array(), erp_base_currency());

    if (!$rates['ok']) {
        return $fail($rates['error'], $rates['field']);
    }

    $typed_tax_rate = $data['tax_rate'] ?? '0';

    if (pg_tax_rate_problem($typed_tax_rate) !== '') {
        return $fail(lang('Enter a tax rate between 0 and 100.'), 'tax_rate');
    }

    $tax_rate = (float) parse_tax_rate($typed_tax_rate);

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Locked until the draft's id is on them: a second request for the same
    // rows waits here, then finds them taken.
    $rows = (array) db_items("SELECT tt.id, tt.task_id, tt.user_id, tt.minutes, tt.worked_on " . ws_task_time_unbilled_sql($channel['id'], $from, $to) . "
        ORDER BY tt.task_id, tt.id
        FOR UPDATE");

    if (empty($rows)) {
        erp_tx_rollback();

        return $fail(lang('There is no unbilled billable time on the channel\'s tasks in those days.'), 'from');
    }

    $shown = array_keys(is_array($data['rates'] ?? null) ? $data['rates'] : array());
    $rates['rates'] = ws_task_time_rates_unshown($rates['rates'], $shown,
        $shown ? ws_time_rates_for(array_column($rows, 'user_id'), $account_id, $channel['id'], erp_base_currency()) : array());

    if (ws_task_time_rates_missing($rows, $rates['rates']) > 0) {
        erp_tx_rollback();

        return $fail(lang('Write the hourly rate.'), 'rate');
    }

    $entry_ids = array_map('intval', array_column($rows, 'id'));
    $minutes = array_sum(array_map('intval', array_column($rows, 'minutes')));
    $days = array_column($rows, 'worked_on');
    $lines = array();
    $language = erp_account_language((int) $account_id);

    foreach (ws_task_time_bill_lines($rows, $rates['rates']) as $line) {
        $lines[] = array(
            'description' => mb_substr(ws_task_time_account_texts($line['first'], $line['last'], $language)['line'], 0, 255),
            'quantity'    => ws_task_time_hours($line['minutes']),
            'unit_code'   => 'HUR',
            'unit_price'  => $line['rate'],
            'tax_rate'    => $tax_rate,
            'source_line' => ws_task_time_line_key($line['task_id'], $line['user_id']),
        );
    }

    $saved = erp_invoice_draft_save(array(
        'direction'  => 'sales',
        'account_id' => (int) $account_id,
        'issue_date' => date('Y-m-d'),
        'due_date'   => '',
        'series'     => defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF',
        'notes'      => ws_task_time_account_texts(min($days), max($days), $language)['note'],
        'lines'      => $lines,
        'created_by' => (int) $viewer['id'],
    ), 0);

    if (empty($saved['success'])) {
        erp_tx_rollback();

        return $fail((string) $saved['error'], ($saved['field'] ?? '') === 'lines[0][tax_rate]' ? 'tax_rate' : '');
    }

    $invoice_id = (int) $saved['invoice_id'];

    // erp_query() answers a failure with false instead of ending the
    // request, so the draft above is rolled back with the rows.
    $tied = erp_query("UPDATE ws_task_time SET invoice_id = '" . $invoice_id . "' WHERE invoice_id = 0 AND id IN (" . implode(',', $entry_ids) . ")");

    if (($tied === false) || (mysqli_affected_rows(db::$con) !== count($entry_ids))) {
        erp_tx_rollback();

        return $fail(($tied === false) ? lang('The invoice draft could not be saved.') : lang('The time was being invoiced by somebody else at the same moment. Try again.'));
    }

    // In the same transaction: ws_task_time_deleted_makers() reads the maker
    // from here once the draft is deleted.
    ws_task_time_audit($invoice_id, ((count($entry_ids) === 1) ? lang(array('string' => 'Invoice draft #{var:1} was made from 1 time entry, {var:2}', 'vars' => array($invoice_id, ws_task_time_label($minutes)))) : lang(array('string' => 'Invoice draft #{var:1} was made from {var:2} time entries, {var:3}', 'vars' => array(
        $invoice_id, count($entry_ids), ws_task_time_label($minutes),
    )))), array('hours_draft_by' => (int) $viewer['id'], 'entries' => count($entry_ids), 'minutes' => $minutes));

    if (!erp_tx_commit()) {
        erp_tx_rollback();

        return $fail(lang('The invoice draft could not be saved.'));
    }

    log_activity(lang(array('string' => 'erp invoice draft ({var:1}) was saved', 'vars' => $invoice_id)), $_SESSION['sessionusername'] ?? '');

    $body = ((count($entry_ids) === 1) ? lang(array('string' => '1 time entry, {var:1} hours → invoice draft {var:2}', 'vars' => array(
        function_exists('erp_quantity_text') ? erp_quantity_text(round($minutes / 60, 2)) : (string) round($minutes / 60, 2),
        '<#invoice:' . $invoice_id . '>',
    ))) : lang(array('string' => '{var:1} time entries, {var:2} hours → invoice draft {var:3}', 'vars' => array(
        count($entry_ids),
        // Two places here: a line for people to read, not the bill's quantity.
        function_exists('erp_quantity_text') ? erp_quantity_text(round($minutes / 60, 2)) : (string) round($minutes / 60, 2),
        '<#invoice:' . $invoice_id . '>',
    ))));

    $sent = ws_message_send($viewer, $channel, $body, array('kind' => 'decision', 'unattended' => true));

    if ($sent['ok']) {
        db("UPDATE ws_messages SET locked = 1 WHERE id = '" . (int) $sent['message_id'] . "'");
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'invoice_id' => $invoice_id, 'entries' => count($entry_ids), 'minutes' => $minutes);
}

/**
 * Undoes the tie of a channel's time rows to an invoice (staff, and the
 * person who made the invoice): after the draft was deleted, or to make it
 * again. The audit trail keeps who undid it. Where lines were taken off a
 * standing invoice, or given back, only their time is freed; an issued
 * invoice keeps the rest.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $invoice_id
 * @return array ok, error, entries
 */
function ws_task_time_unlink($viewer, $channel, $invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $refused = array('ok' => false, 'error' => lang('Only staff and the person who made the invoice can undo the tie of time to it.'), 'entries' => 0);

    if (!ws_task_time_ready() || ($invoice_id <= 0)) {
        return $refused;
    }

    $invoice = db_item("SELECT id, status, created_by FROM erp_invoices WHERE id = '" . $invoice_id . "'");
    $can_invoice = ws_task_time_viewer_can_invoice($viewer, $channel);
    $maker_id = is_array($invoice) ? (int) $invoice['created_by'] : ($can_invoice ? (ws_task_time_deleted_makers(array($invoice_id))[$invoice_id] ?? 0) : 0);

    if (!ws_task_time_may_unlink($viewer, $can_invoice, $maker_id)) {
        return $refused;
    }

    $live = is_array($invoice) && ((string) $invoice['status'] !== 'cancelled');
    $lineless = $live ? (ws_task_time_lineless_of($channel['id'], array($invoice_id))[$invoice_id] ?? array()) : array();

    if (empty($lineless) && !ws_task_time_unlinkable(is_array($invoice) ? $invoice : null)) {
        return array('ok' => false, 'error' => lang('The invoice has been issued; its time stays on it.'), 'entries' => 0);
    }

    $rows = "ws_task_time tt INNER JOIN ws_tasks t ON t.id = tt.task_id AND t.channel_id = '" . (int) $channel['id'] . "'";
    $where = " WHERE tt.invoice_id = '" . $invoice_id . "'"
        . ($lineless ? ' AND (' . implode(' OR ', array_map(function ($task_id, $task) {
            return "(tt.task_id = '" . (int) $task_id . "' AND tt.user_id IN (" . implode(',', array_map('intval', $task['people'])) . '))';
        }, array_keys($lineless), $lineless)) . ')' : '');
    $minutes = (int) db_value("SELECT COALESCE(SUM(tt.minutes), 0) FROM " . $rows . $where);

    db("UPDATE " . $rows . " SET tt.invoice_id = 0" . $where);

    $entries = (int) mysqli_affected_rows(db::$con);

    if ($entries > 0) {
        ws_task_time_audit($invoice_id, (($entries === 1) ? lang(array('string' => 'The tie of 1 time entry, {var:1}, to invoice #{var:2} was undone', 'vars' => array(ws_task_time_label($minutes), $invoice_id))) : lang(array('string' => 'The tie of {var:1} time entries, {var:2}, to invoice #{var:3} was undone', 'vars' => array(
            $entries, ws_task_time_label($minutes), $invoice_id,
        )))), array('hours_untied' => $entries, 'minutes' => $minutes));
    }

    return array('ok' => true, 'error' => '', 'entries' => $entries);
}

// ─── A person's own time, the board, the counts ─────────────────────────

/**
 * The reader's own time, week by week and task by task (My time on the
 * tasks screen).
 *
 * @param array $viewer
 * @param int   $weeks how many weeks back, this one included
 * @return array weeks (start, label, total, total_label, tasks), total, running
 */
function ws_task_time_mine($viewer, $weeks = 8)
{
    $weeks = max(1, min(52, (int) $weeks));
    $monday = date('Y-m-d', strtotime('monday this week'));
    $since = date('Y-m-d', strtotime($monday . ' 12:00:00 -' . ($weeks - 1) . ' weeks'));
    $out = array('weeks' => array(), 'total' => 0, 'total_label' => '', 'since' => $since, 'kept' => array());

    if (!ws_task_time_ready()) {
        return $out;
    }

    $rows = (array) db_items("SELECT task_id, worked_on, SUM(minutes) AS minutes FROM ws_task_time
        WHERE user_id = '" . (int) $viewer['id'] . "' AND minutes > 0 AND worked_on >= '" . e($since) . "'
        GROUP BY task_id, worked_on ORDER BY worked_on DESC");

    $tasks = array();
    $weeks_out = array();

    foreach ($rows as $row) {
        $start = date('Y-m-d', strtotime('monday this week', strtotime($row['worked_on'] . ' 12:00:00')));
        $task_id = (int) $row['task_id'];

        if (!array_key_exists($task_id, $tasks)) {
            $tasks[$task_id] = ws_task_time_seen_task($viewer, $task_id);
        }

        if (!isset($weeks_out[$start])) {
            $weeks_out[$start] = array('start' => $start, 'label' => lang(array('string' => 'Week of {var:1}', 'vars' => ws_day_label($start))), 'total' => 0, 'tasks' => array());
        }

        $weeks_out[$start]['total'] += (int) $row['minutes'];

        if (!isset($weeks_out[$start]['tasks'][$task_id])) {
            $weeks_out[$start]['tasks'][$task_id] = array(
                'id'      => $task_id,
                'number'  => ws_task_number($task_id),
                'title'   => $tasks[$task_id] ? (string) $tasks[$task_id]['title'] : '',
                'visible' => (bool) $tasks[$task_id],
                'minutes' => 0,
            );
        }

        $weeks_out[$start]['tasks'][$task_id]['minutes'] += (int) $row['minutes'];
        $out['total'] += (int) $row['minutes'];
    }

    foreach ($weeks_out as $week) {
        $week['total_label'] = ws_task_time_label($week['total']);
        $list = array_values($week['tasks']);

        usort($list, function ($a, $b) {
            return $b['minutes'] - $a['minutes'];
        });

        foreach ($list as $index => $task) {
            $list[$index]['label'] = ws_task_time_label($task['minutes']);
        }

        $week['tasks'] = $list;
        $out['weeks'][] = $week;
    }

    $out['total_label'] = ws_task_time_label($out['total']);
    $running = ws_task_time_running($viewer['id']);
    $out['running'] = $running ? array('task_id' => (int) $running['task_id'], 'number' => ws_task_number($running['task_id']), 'started_at' => (int) $running['started_at']) : null;
    $out['now'] = time();
    $out['kept'] = ws_task_time_kept_list($viewer);

    return $out;
}

/**
 * The task of a time row as the reader may see it, or null for one they can
 * no longer see (My time and GET /workspace/time show it without a title).
 *
 * @param array $viewer
 * @param int   $task_id
 * @return array|null
 */
function ws_task_time_seen_task($viewer, $task_id)
{
    $task = ws_task($task_id);

    return ($task && ws_can_see_task($viewer, $task)) ? $task : null;
}

/**
 * The task a time row names: its title only while the reader sees it.
 *
 * @param int        $task_id
 * @param array|null $task ws_task_time_seen_task()
 * @return array id, title, visible
 */
function ws_task_time_task_ref($task_id, $task)
{
    return array(
        'id'      => (int) $task_id,
        'title'   => is_array($task) ? (string) $task['title'] : '',
        'visible' => is_array($task),
    );
}

/**
 * The days of a time range: site days as Y-m-d, both included, at most 92
 * days as the plan items. Left out, to is today and from the Monday of the
 * week of to.
 *
 * @param string      $from
 * @param string      $to
 * @param string|null $today Y-m-d, the site's today when null
 * @return array ok, error, field, from, to
 */
function ws_task_time_range_check($from, $to, $today = null)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'from' => '', 'to' => '');
    };

    $today = ($today === null) ? date('Y-m-d') : (string) $today;
    $to_day = ws_date_or_null($to);

    if ($to_day === false) {
        return $fail(lang('Write the date as day.month.year.'), 'to');
    }

    $from_day = ws_date_or_null($from);

    if ($from_day === false) {
        return $fail(lang('Write the date as day.month.year.'), 'from');
    }

    $to_day = $to_day ?: $today;
    $from_day = $from_day ?: date('Y-m-d', strtotime('monday this week', strtotime($to_day . ' 12:00:00')));

    if ($from_day > $to_day) {
        return $fail(lang('The last day cannot be before the first.'), 'to');
    }

    $days = (int) round((strtotime($to_day . ' 12:00:00') - strtotime($from_day . ' 12:00:00')) / 86400) + 1;

    if ($days > 92) {
        return $fail(lang('Choose 92 days at most.'), 'to');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'from' => $from_day, 'to' => $to_day);
}

/**
 * A page position of a time range as one number: the day as Ymd.
 *
 * @param string $day Y-m-d
 * @return int
 */
function ws_task_time_position_pack($day)
{
    return (int) str_replace('-', '', (string) $day);
}

/**
 * The day back from ws_task_time_position_pack(), or null for no day.
 *
 * @param int $value
 * @return string|null
 */
function ws_task_time_position_unpack($value)
{
    $value = (int) $value;
    $day = sprintf('%04d-%02d-%02d', intdiv($value, 10000), intdiv($value, 100) % 100, $value % 100);

    return (($value > 0) && (ws_date_or_null($day) === $day)) ? $day : null;
}

/**
 * The WHERE of a person's time rows between two days, after a page
 * position: stopped entries and the running timer alike.
 *
 * @param int        $user_id
 * @param string     $from
 * @param string     $to
 * @param array|null $after day, id
 * @return string
 */
function ws_task_time_range_where($user_id, $from, $to, $after)
{
    // Only a real day reaches the query, so nothing needs escaping.
    $day = function ($value) {
        return ws_date_or_null($value) ?: '0000-00-00';
    };

    $where = "user_id = '" . (int) $user_id . "' AND worked_on >= '" . $day($from) . "' AND worked_on <= '" . $day($to) . "'";

    if (is_array($after)) {
        $where .= " AND (worked_on < '" . $day($after['day']) . "' OR (worked_on = '" . $day($after['day']) . "' AND id < '" . (int) $after['id'] . "'))";
    }

    return $where;
}

/**
 * The reader's own time rows between two days, newest day first, each with
 * its task (ws_task_time_task_ref()).
 *
 * @param array      $viewer
 * @param string     $from  Y-m-d (ws_task_time_range_check())
 * @param string     $to    Y-m-d
 * @param array|null $after day, id: the last row of the page before
 * @param int        $limit
 * @return array rows (each with task), next (day, id, or null), total_minutes
 */
function ws_task_time_range($viewer, $from, $to, $after, $limit)
{
    $limit = max(1, min(250, (int) $limit));
    $out = array('rows' => array(), 'next' => null, 'total_minutes' => 0);

    if (!ws_task_time_ready()) {
        return $out;
    }

    // In an answer others read, the time on the tasks it may tell of.
    $told = '';

    if (ws_viewer_answers_others($viewer)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

        $channel_ids = array_filter(array_keys(ws_timeline_channels($viewer)), function ($channel_id) use ($viewer) {
            return ws_answer_tells_of($viewer, (int) $channel_id);
        });
        $told = " AND task_id IN (SELECT id FROM ws_tasks WHERE " . ws_task_live_sql() . " AND (id = '" . (int) $viewer['answers_in']['task'] . "'"
            . ($channel_ids ? " OR channel_id IN (" . implode(',', array_map('intval', $channel_ids)) . ")" : '') . "))";
    }

    $rows = (array) db_items("SELECT * FROM ws_task_time WHERE " . ws_task_time_range_where($viewer['id'], $from, $to, $after) . $told
        . " ORDER BY worked_on DESC, id DESC LIMIT " . ($limit + 1));

    if (count($rows) > $limit) {
        $rows = array_slice($rows, 0, $limit);
        $last = end($rows);
        $out['next'] = array('day' => (string) $last['worked_on'], 'id' => (int) $last['id']);
    }

    $tasks = array();

    foreach ($rows as $row) {
        $task_id = (int) $row['task_id'];

        if (!array_key_exists($task_id, $tasks)) {
            $tasks[$task_id] = ws_task_time_task_ref($task_id, ws_task_time_seen_task($viewer, $task_id));
        }

        $row['task'] = $tasks[$task_id];
        $out['rows'][] = $row;
    }

    $out['total_minutes'] = (int) db_value("SELECT COALESCE(SUM(minutes), 0) FROM ws_task_time WHERE "
        . ws_task_time_range_where($viewer['id'], $from, $to, null) . $told);

    return $out;
}

/**
 * The minutes each person wrote between two days, for the board's rows.
 *
 * @param int[]  $user_ids
 * @param string $from
 * @param string $to
 * @return array user id => minutes
 */
function ws_task_time_people($user_ids, $from, $to)
{
    $ids = array_filter(array_map('intval', (array) $user_ids));
    $out = array();

    if (empty($ids) || !ws_task_time_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT user_id, SUM(minutes) AS minutes FROM ws_task_time
        WHERE user_id IN (" . implode(',', $ids) . ") AND worked_on >= '" . e($from) . "' AND worked_on <= '" . e($to) . "'
        GROUP BY user_id") as $row) {
        $out[(int) $row['user_id']] = (int) $row['minutes'];
    }

    return $out;
}

/**
 * The minutes written this week (from Monday), on a channel's tasks or on
 * all of them: the time_logged_week count of the scheduled actions.
 *
 * @param int    $channel_id 0 for every task
 * @param string $tasks_sql  with no channel, a condition on the task t
 * @return int
 */
function ws_task_time_week_minutes($channel_id = 0, $tasks_sql = '')
{
    if (!ws_task_time_ready()) {
        return 0;
    }

    $narrow = ws_task_time_week_narrow($channel_id, $tasks_sql);

    return (int) db_value("SELECT COALESCE(SUM(tt.minutes), 0) FROM ws_task_time tt" . $narrow['join']
        . " WHERE tt.worked_on >= '" . e(date('Y-m-d', strtotime('monday this week'))) . "'" . $narrow['where']);
}

/**
 * How the week's minutes are narrowed to their tasks: the one channel, or,
 * with none named, the tasks the condition keeps (the scheduled count leaves
 * agent channels out with ws_tasks_agent_out_sql()); minutes whose task is
 * gone still count then. Pure.
 *
 * @param int    $channel_id 0 for every channel
 * @param string $tasks_sql  a condition on t, used when no channel is named
 * @return array join, where (each '' when nothing narrows them)
 */
function ws_task_time_week_narrow($channel_id, $tasks_sql = '')
{
    if ((int) $channel_id > 0) {
        return array('join' => " INNER JOIN ws_tasks t ON t.id = tt.task_id AND t.channel_id = '" . (int) $channel_id . "' AND " . ws_task_live_sql('t'), 'where' => '');
    }

    if ((string) $tasks_sql === '') {
        return array('join' => '', 'where' => '');
    }

    return array('join' => ' LEFT JOIN ws_tasks t ON t.id = tt.task_id', 'where' => ' AND (t.id IS NULL OR (' . ws_task_live_sql('t') . ' AND ' . $tasks_sql . '))');
}

/**
 * Every text assets/js/workspace_task_time.js shows.
 *
 * @return array
 */
function ws_task_time_js_strings()
{
    return array(
        'tt_title'           => lang('Time spent'),
        'tt_start'           => lang('Start the timer'),
        'tt_stop'            => lang('Stop the timer'),
        'tt_running_here'    => lang('The timer is running'),
        'tt_running_other'   => ws_js_template('Your timer is running on {var:1}. Starting it here stops that one.', 1),
        'tt_running_on'      => ws_js_template('Your timer is running on {var:1}.', 1),
        'tt_stopped_other'   => ws_js_template('The timer on {var:1} was stopped and kept.', 1),
        'tt_saved'           => lang('The time was saved.'),
        'tt_add'             => lang('Add time'),
        'tt_time'            => lang('Duration'),
        'tt_placeholder'     => lang('1h 30m, 90, 1:30'),
        'tt_day'             => lang('Date'),
        'tt_note'            => lang('Note'),
        'tt_billable'        => lang('Billable'),
        'tt_person'          => lang('Whose time'),
        'tt_none'            => lang('No time written yet.'),
        'tt_delete_confirm'  => lang('Delete this time entry?'),
        'tt_on_invoice'      => lang('On an invoice'),
        'tt_on_draft'        => lang('On an invoice draft'),
        'tt_not_billable'    => lang('Not billable'),
        'tt_throw_away'      => lang('Throw the entry away'),
        'tt_kept'            => lang('The timer ran much longer than a working day. Write how long was worked and the time is billable again.'),
        'tt_correct'         => lang('Correct the time'),
        'tt_seen'            => ws_js_template('Until last seen at work: {var:1}', 1),
        'tt_day_hours'       => lang('The hours of a working day'),
        'tt_total'           => ws_js_template('Total {var:1}', 1),
        'tt_over'            => lang('More than estimated'),
        'tt_card'            => lang('Time spent'),
        'tt_month'           => lang('This month'),
        'tt_all'             => lang('In total'),
        'tt_unbilled'        => lang('Unbilled'),
        'tt_by_person'       => lang('By person'),
        'tt_invoices'        => lang('On invoices'),
        'tt_unlink'          => lang('Undo the tie'),
        'tt_unlinked'        => lang('The tie was undone.'),
        'tt_invoice'         => lang('Create an invoice draft'),
        'tt_invoice_help'    => lang('The unbilled billable time between the two days, the hours as the quantity. The draft is not issued.'),
        'tt_lines_task'      => lang('One line for each task.'),
        'tt_lines_person'    => lang('One line for each task and person, as the rates differ.'),
        'tt_person_rates'    => lang('A rate of their own'),
        'tt_person_rates_help' => lang('Used on this draft alone. An empty box takes the hourly rate above.'),
        'tt_rates'           => lang('Hourly rates'),
        'tt_rates_help'      => lang('Fills an invoice draft made from this channel\'s hours. 0 is work that is not charged, an empty box is no rate.'),
        'tt_rate_everyone'   => ws_js_template('Everyone ({var:1})', 1),
        'tt_rate_add'        => lang('A rate for one person'),
        'tt_rate_pick'       => lang('Choose a person'),
        'tt_rates_save'      => lang('Save the rates'),
        'tt_rates_other_delete' => lang('Delete these rates'),
        'tt_rates_other_ask' => lang('Delete the rates kept in another currency?'),
        'tt_rates_other_gone' => lang('The rates in another currency were deleted.'),
        'tt_rates_saved'     => lang('The hourly rates were saved.'),
        'tt_from'            => lang('First day'),
        'tt_to'              => lang('Last day'),
        'tt_rate'            => ws_js_template('Hourly rate ({var:1})', 1),
        'tt_invoiced'        => ws_js_template('Invoice draft #{var:1} was created: {var:2} time entries.', 2),
        'tt_invoiced_one' => ws_js_template('Invoice draft #{var:1} was created: 1 time entry.', 1),
        'tt_open_draft'      => lang('Open the draft'),
        'tt_my_time'         => lang('My time'),
        'tt_my_time_empty'   => lang('You have not written any time in these weeks.'),
        'tt_board'           => ws_js_template('Planned {var:1} · spent {var:2}', 2),
    );
}
