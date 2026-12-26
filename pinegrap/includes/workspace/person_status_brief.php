<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's own status told to the agents (includes/fn/person_status.php):
 * the "People" block of an agent's brief and of an assistant's briefing (the
 * asker and the people the message names, each with status and its end,
 * local time, quiet hours left, away today and presence), the lines the
 * agent instructions gain, and the line under an open agent question whose
 * asked people are all away. Nothing is told before the status column
 * exists, and never to a guest.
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
 * The most people the "People" block tells, one line each.
 */
define('WS_BRIEF_PEOPLE_MAX', 6);

/**
 * The kinds in the English of a brief; the panel's labels are translated and
 * a brief is not. Pure.
 *
 * @return array kind => label
 */
function ws_brief_people_kind_labels()
{
    return array(
        'available' => 'Available to talk',
        'busy'      => 'Busy',
        'meeting'   => 'In a meeting',
        'out'       => 'Out of office',
        'sleeping'  => 'Sleeping',
        'leave'     => 'On leave',
    );
}

/**
 * The end of a status or of quiet hours in the person's own zone, in a
 * brief's English: "18:00 today", "tomorrow 08:00", "Friday 18:00" within
 * the week, else "2026-12-24 18:00". '' for no end. Pure.
 *
 * @param int    $until
 * @param int    $now
 * @param string $zone
 * @return string
 */
function ws_brief_people_time_words($until, $now, $zone)
{
    $until = (int) $until;

    if ($until <= 0) {
        return '';
    }

    $zone = pg_person_status_zone($zone);
    $end = new DateTime('@' . $until);
    $end->setTimezone($zone);
    $today = new DateTime('@' . (int) $now);
    $today->setTimezone($zone);
    $today->setTime(0, 0);
    $day = clone $end;
    $day->setTime(0, 0);
    $days = (int) round(($day->getTimestamp() - $today->getTimestamp()) / 86400);
    $clock = $end->format('H:i');

    if ($days <= 0) {
        return $clock . ' today';
    }

    if ($days === 1) {
        return 'tomorrow ' . $clock;
    }

    return ($days < 7) ? $end->format('l') . ' ' . $clock : $end->format('Y-m-d') . ' ' . $clock;
}

/**
 * A length of time as "2 h 15 min", "40 min". Pure.
 *
 * @param int $seconds
 * @return string
 */
function ws_brief_people_duration($seconds)
{
    $minutes = max(1, (int) ceil(max(0, (int) $seconds) / 60));
    $hours = intdiv($minutes, 60);
    $minutes = $minutes % 60;

    if ($hours === 0) {
        return $minutes . ' min';
    }

    return $hours . ' h' . (($minutes > 0) ? ' ' . $minutes . ' min' : '');
}

/**
 * The lines of the "People" block, one per person, at most
 * WS_BRIEF_PEOPLE_MAX: the name and handle, whether they asked, the status
 * with its end and note, local time, quiet hours left, away today and
 * presence. An ended status reads as none. Pure.
 *
 * @param array[] $people each id, name, username, asker (bool), in_call
 *                        (bool), status (pg_person_status_present() or
 *                        null), zone,
 *                        quiet_left (seconds), away (string[] of today's
 *                        leaves), presence
 * @param int     $now
 * @return string[]
 */
function ws_brief_people_lines($people, $now)
{
    $labels = ws_brief_people_kind_labels();
    $lines = array();

    foreach (array_slice(array_values((array) $people), 0, WS_BRIEF_PEOPLE_MAX) as $person) {
        $zone = (string) ($person['zone'] ?? 'UTC');
        $status = is_array($person['status'] ?? null) ? $person['status'] : null;
        $until = $status ? (int) ($status['until'] ?? 0) : 0;

        // An ended status reads as none.
        if ($status && ($until > 0) && ($until <= (int) $now)) {
            $status = null;
        }

        $head = (string) ($person['name'] ?? '');
        $head .= ((string) ($person['username'] ?? '') !== '') ? ' (@' . (string) $person['username'] . ')' : '';
        $head .= !empty($person['asker']) ? ', who asked' : '';
        $parts = array();

        // Live in a call comes before the status the person set.
        if (!empty($person['in_call'])) {
            $parts[] = 'in a call now';
        }

        if ($status) {
            $kind = (string) ($status['kind'] ?? '');
            $words = 'status ' . ($labels[$kind] ?? $kind);
            $end = ws_brief_people_time_words($until, $now, $zone);
            $words .= ($end !== '') ? ' until ' . $end : ', no end set';
            $note = trim(preg_replace('/\s+/u', ' ', (string) ($status['note'] ?? '')));
            $words .= ($note !== '') ? ', note "' . $note . '"' : '';
            $parts[] = $words;
        } else {
            $parts[] = 'no status';
        }

        $local = new DateTime('@' . (int) $now);
        $local->setTimezone(pg_person_status_zone($zone));
        $parts[] = 'local time ' . $local->format('H:i') . ' ' . $local->getTimezone()->getName();

        $quiet = (int) ($person['quiet_left'] ?? 0);

        if ($quiet > 0) {
            $parts[] = 'in quiet hours for ' . ws_brief_people_duration($quiet) . ' more, until ' . ws_brief_people_time_words((int) $now + $quiet, $now, $zone);
        }

        $away = array_values(array_filter(array_map('strval', (array) ($person['away'] ?? array())), 'strlen'));

        if (!empty($person['away'])) {
            $parts[] = 'away today' . ($away ? ' (' . implode(', ', $away) . ')' : '');
        }

        $parts[] = 'presence ' . (string) ($person['presence'] ?? 'offline');
        $lines[] = '- ' . $head . ': ' . implode('; ', $parts) . '.';
    }

    return $lines;
}

/**
 * Who the "People" block tells: the asker first, then the people the
 * message names with @, each once, at most WS_BRIEF_PEOPLE_MAX. Pure.
 *
 * @param int     $asker_id 0 when no person asked (a wake, an application)
 * @param array[] $tokens   ws_tokens() of the message, or none
 * @return int[]
 */
function ws_brief_people_ids($asker_id, $tokens)
{
    $ids = array();

    if ((int) $asker_id > 0) {
        $ids[(int) $asker_id] = (int) $asker_id;
    }

    foreach ((array) $tokens as $token) {
        if ((($token['sigil'] ?? '@') === '@') && (($token['type'] ?? '') === 'user') && ((int) ($token['id'] ?? 0) > 0)) {
            $ids[(int) $token['id']] = (int) $token['id'];
        }
    }

    return array_slice(array_values($ids), 0, WS_BRIEF_PEOPLE_MAX);
}

/**
 * The lines the agent instructions gain: read a person's line before naming
 * them, ask someone away once, ask where their note says, and say why an
 * answer did not come. Pure.
 *
 * @return string[]
 */
function ws_brief_people_rules()
{
    return array(
        'Before you name a person, read their line under "People" in your brief. Someone out, sleeping, on leave or in quiet hours is asked once: say when an answer can be expected and do not ask again before then.',
        'When a person\'s note says where they read (a channel), ask there.',
        'When an answer did not come, say why from the person\'s status, and go on with work that does not hang on it.',
    );
}

/**
 * The facts of each team member among $ids for the "People" block, in the
 * order given; a former member, a guest or an application is left out.
 *
 * @param int[] $ids
 * @param int   $asker_id
 * @param int   $now
 * @return array[] the entries ws_brief_people_lines() reads
 */
function ws_brief_people_rows($ids, $asker_id, $now)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids), function ($id) {
        return ($id > 0) && ws_is_team_member($id);
    }));

    if (!$ids) {
        return array();
    }

    $people = ws_people($ids);
    $zones = array();

    foreach ((array) db_items("SELECT user_id, timezone FROM user WHERE user_id IN ('" . implode("','", $ids) . "')") as $row) {
        $zones[(int) $row['user_id']] = ws_person_status_zone_name((string) $row['timezone']);
    }

    $today = date('Y-m-d', (int) $now);
    $events = function_exists('ws_events_between') ? ws_events_between($today, $today) : array();
    $out = array();

    foreach ($ids as $id) {
        $person = $people[$id] ?? null;

        if (!is_array($person) || !empty($person['gone'])) {
            continue;
        }

        $mail_away = function_exists('ws_mail_away') ? ws_mail_away($id) : null;
        $away = array();

        foreach (ws_person_card_away($events, $id, ws_user_department_ids($id), $today, $mail_away) as $range) {
            if (!empty($range['now'])) {
                $away[] = ($range['source'] === 'mail') ? 'mail away reply on' : (((string) $range['title'] !== '') ? (string) $range['title'] : 'leave');
            }
        }

        $out[] = array(
            'id'         => $id,
            'name'       => (string) $person['name'],
            'username'   => (string) $person['username'],
            'asker'      => ($id === (int) $asker_id),
            'status'     => $person['status'] ?? null,
            'zone'       => $zones[$id] ?? (string) date_default_timezone_get(),
            'quiet_left' => ws_quiet_hours_delay($id, $now),
            'away'       => $away ? $away : array(),
            'presence'   => (string) ($person['presence'] ?? 'offline'),
            'in_call'    => !empty($person['in_call']),
        );
    }

    return $out;
}

/**
 * The "People" block of a brief: a heading and the lines inside a data
 * block (a note is a person's own text). None before the status column,
 * for a guest who asked, or with nobody to tell.
 *
 * @param array   $asker  the person who asked (id; guest_id for a guest), or array() for none
 * @param array[] $tokens ws_tokens() of the message, or none
 * @param int     $now
 * @return string[]
 */
function ws_brief_people_parts($asker, $tokens, $now)
{
    if (!ws_person_status_ready() || ((int) ($asker['guest_id'] ?? 0) > 0)) {
        return array();
    }

    $asker_id = (int) ($asker['id'] ?? 0);
    $lines = ws_brief_people_lines(ws_brief_people_rows(ws_brief_people_ids($asker_id, $tokens), $asker_id, $now), $now);

    if (!$lines) {
        return array();
    }

    return array('People (the asker and the people the message names: their own status, local time, quiet hours, leave and presence):', pg_ai_data_block('people now', implode("\n", $lines)), '');
}

/**
 * The quiet line under an open agent question whose asked people all carry
 * a status other than Available or are in their quiet hours: "Erdal Güral
 * is sleeping; an answer is expected after 08:00.", "… is out." with no
 * known end. At most two people, then "and N more". '' when one of them
 * can answer now. Pure but for lang().
 *
 * @param array[] $asked each name, status (pg_person_status_present() or null), quiet_left (seconds)
 * @param int     $now
 * @param string  $zone the reader's time zone
 * @return string
 */
function ws_agent_question_away_line($asked, $now, $zone)
{
    $sentences = array();

    foreach ((array) $asked as $person) {
        $status = is_array($person['status'] ?? null) ? $person['status'] : null;
        $until = $status ? (int) ($status['until'] ?? 0) : 0;
        $kind = $status ? (string) ($status['kind'] ?? '') : '';
        $kind = (($kind === 'available') || (($until > 0) && ($until <= (int) $now))) ? '' : $kind;
        $quiet = (int) ($person['quiet_left'] ?? 0);

        if (($kind === '') && ($quiet <= 0)) {
            return '';
        }

        // The later of the status's end and the end of quiet hours; a
        // status with no end leaves the time unknown.
        $end = ($kind !== '') ? (($until > 0) ? max($until, ($quiet > 0) ? (int) $now + $quiet : 0) : 0) : (int) $now + $quiet;
        $sentences[] = ws_agent_question_away_sentence(($kind !== '') ? $kind : 'quiet', (string) ($person['name'] ?? ''), ($end > 0) ? ws_agent_question_away_time($end, $now, $zone) : '');
    }

    if (!$sentences) {
        return '';
    }

    $line = implode(' ', array_slice($sentences, 0, 2));

    if (count($sentences) > 2) {
        $line .= ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array(count($sentences) - 2)));
    }

    return $line;
}

/**
 * One person's sentence of the agent question's line.
 *
 * @param string $kind a status kind other than available, or quiet
 * @param string $name
 * @param string $time ws_agent_question_away_time(), '' when not known
 * @return string
 */
function ws_agent_question_away_sentence($kind, $name, $time)
{
    $with = array(
        'busy'     => '{var:1} is busy; an answer is expected after {var:2}.',
        'meeting'  => '{var:1} is in a meeting; an answer is expected after {var:2}.',
        'out'      => '{var:1} is out; an answer is expected after {var:2}.',
        'sleeping' => '{var:1} is sleeping; an answer is expected after {var:2}.',
        'leave'    => '{var:1} is on leave; an answer is expected after {var:2}.',
        'quiet'    => '{var:1} is in quiet hours; an answer is expected after {var:2}.',
    );
    $without = array(
        'busy'     => '{var:1} is busy.',
        'meeting'  => '{var:1} is in a meeting.',
        'out'      => '{var:1} is out.',
        'sleeping' => '{var:1} is sleeping.',
        'leave'    => '{var:1} is on leave.',
    );

    if (($time !== '') && isset($with[$kind])) {
        return lang(array('string' => $with[$kind], 'vars' => array($name, $time)));
    }

    return lang(array('string' => $without[$kind] ?? $without['busy'], 'vars' => array($name)));
}

/**
 * When an answer is expected, in the reader's zone: "08:00" today,
 * "tomorrow 08:00", a weekday within the week, else the date.
 *
 * @param int    $time
 * @param int    $now
 * @param string $zone
 * @return string
 */
function ws_agent_question_away_time($time, $now, $zone)
{
    $zone = pg_person_status_zone($zone);
    $end = new DateTime('@' . (int) $time);
    $end->setTimezone($zone);
    $today = new DateTime('@' . (int) $now);
    $today->setTimezone($zone);
    $today->setTime(0, 0);
    $day = clone $end;
    $day->setTime(0, 0);
    $days = (int) round(($day->getTimestamp() - $today->getTimestamp()) / 86400);
    $clock = $end->format(pg_time_format_code());

    if ($days <= 0) {
        return $clock;
    }

    if ($days === 1) {
        return lang(array('string' => 'tomorrow {var:1}', 'vars' => array($clock)));
    }

    if ($days < 7) {
        $names = array(lang('Monday'), lang('Tuesday'), lang('Wednesday'), lang('Thursday'), lang('Friday'), lang('Saturday'), lang('Sunday'));

        return $names[(int) $end->format('N') - 1] . ' ' . $clock;
    }

    return $end->format('Y-m-d') . ' ' . $clock;
}

/**
 * The line under an open agent question for this reader: '' for a guest,
 * before the status column, or while one of the asked people can answer.
 *
 * @param int[] $asked_ids ws_agent_question_asked()
 * @param array $viewer
 * @param int   $now
 * @param array $held      kept by the caller for one page of questions: each
 *                         person's quiet hours and the reader's zone are read
 *                         once for it, and all its lines speak of one moment
 * @return string
 */
function ws_agent_question_away_for($asked_ids, $viewer, $now, &$held = array())
{
    if (!$asked_ids || ((int) ($viewer['guest_id'] ?? 0) > 0) || !ws_person_status_ready()) {
        return '';
    }

    $now = $held['away_now'] ?? ($held['away_now'] = $now);
    $people = ws_people($asked_ids);
    $asked = array();

    foreach ($asked_ids as $id) {
        if (!isset($held['quiet_left'][$id])) {
            $held['quiet_left'][$id] = ws_quiet_hours_delay($id, $now);
        }

        $asked[] = array(
            'name'       => (string) ($people[$id]['name'] ?? ws_person_name($id)),
            'status'     => $people[$id]['status'] ?? null,
            'quiet_left' => $held['quiet_left'][$id],
        );
    }

    // The times are the reader's: their own zone (user.timezone), else the
    // site's.
    $viewer_id = (int) ($viewer['id'] ?? 0);

    if (!isset($held['away_zone'][$viewer_id])) {
        $held['away_zone'][$viewer_id] = ws_person_status_zone_name(($viewer_id > 0) ? (string) db_value("SELECT timezone FROM user WHERE user_id = '" . $viewer_id . "'") : '');
    }

    return ws_agent_question_away_line($asked, $now, $held['away_zone'][$viewer_id]);
}
