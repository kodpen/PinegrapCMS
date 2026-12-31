<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the folded rows of Site Settings > Team and working hours
 * (includes/settings/fold.php): the rows' order, names and icons, and each
 * part's one line of state with its pill and whether it needs attention.
 * The ws_team_fold_<part>() lines are pure but for lang(); the
 * ws_team_fold_facts_<part>() counters are pure over what the pane has
 * already read.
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
 * The rows' keys in reading order: Departments, Team members, Labels,
 * Working week, Working calendar. A key is its card's id without pgset-. The
 * calendar and the labels have no row while their tables are not there
 * (ws_workdays_ready(), ws_labels_ready()).
 *
 * @param bool $calendar_ready
 * @param bool $labels_ready
 * @return string[]
 */
function ws_team_fold_order($calendar_ready, $labels_ready = false)
{
    $order = array('ws-departments', 'ws-people');

    if ($labels_ready) {
        $order[] = 'ws-labels';
    }

    $order[] = 'ws-defaults';

    if ($calendar_ready) {
        $order[] = 'ws-calendar';
    }

    return $order;
}

/**
 * A row's name, icon and tone. The card ws-defaults is named Working week;
 * its old heading "Defaults" stays inside the card as a search word.
 *
 * @param string $key one of ws_team_fold_order()
 * @return array name, icon, tone
 */
function ws_team_fold_face($key)
{
    switch ($key) {
        case 'ws-departments':
            return array('name' => lang('Departments'), 'icon' => 'bi-diagram-3', 'tone' => 'pg-tone-blue');
        case 'ws-people':
            return array('name' => lang('Team members'), 'icon' => 'bi-people', 'tone' => 'pg-tone-teal');
        case 'ws-labels':
            return array('name' => lang('Labels'), 'icon' => 'bi-tags', 'tone' => 'pg-tone-rose');
        case 'ws-defaults':
            return array('name' => lang('Working week'), 'icon' => 'bi-clock', 'tone' => 'pg-tone-amber');
        default:
            return array('name' => lang('Working calendar'), 'icon' => 'bi-calendar-week', 'tone' => 'pg-tone-violet');
    }
}

/**
 * A line with no pill and nothing to look at.
 *
 * @param string $line
 * @return array line, pill, attention
 */
function ws_team_fold_plain($line)
{
    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The departments' line: "5 departments · 1 in the archive", "No department
 * yet".
 *
 * @param array $facts active, archived
 * @return array line, pill, attention
 */
function ws_team_fold_departments($facts)
{
    $active = (int) ($facts['active'] ?? 0);
    $archived = (int) ($facts['archived'] ?? 0);

    if ($active === 0) {
        $line = lang('No department yet');
    } elseif ($active === 1) {
        $line = lang('1 department');
    } else {
        $line = lang(array('string' => '{var:1} departments', 'vars' => $active));
    }

    if ($archived > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => $archived));
    }

    return ws_team_fold_plain($line);
}

/**
 * The team labels' line: "8 labels · 2 in the archive", "No label yet".
 *
 * @param array $facts active, archived
 * @return array line, pill, attention
 */
function ws_team_fold_labels($facts)
{
    $active = (int) ($facts['active'] ?? 0);
    $archived = (int) ($facts['archived'] ?? 0);

    if ($active === 0) {
        $line = lang('No label yet');
    } elseif ($active === 1) {
        $line = lang('1 label');
    } else {
        $line = lang(array('string' => '{var:1} labels', 'vars' => $active));
    }

    if ($archived > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => $archived));
    }

    return ws_team_fold_plain($line);
}

/**
 * How many departments are active and how many sit in the archive.
 *
 * @param array|null $departments ws_departments(true, true)
 * @return array active, archived
 */
function ws_team_fold_facts_departments($departments)
{
    $facts = array('active' => 0, 'archived' => 0);

    foreach ((array) $departments as $department) {
        $facts[empty($department['archived']) ? 'active' : 'archived']++;
    }

    return $facts;
}

/**
 * The team members' line: "14 in the team", then "2 taken out of it" when
 * anybody is.
 *
 * @param array $facts in_team, taken_out
 * @return array line, pill, attention
 */
function ws_team_fold_people($facts)
{
    $line = lang(array('string' => '{var:1} in the team', 'vars' => (int) ($facts['in_team'] ?? 0)));
    $out = (int) ($facts['taken_out'] ?? 0);

    if ($out > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} taken out of it', 'vars' => $out));
    }

    return ws_team_fold_plain($line);
}

/**
 * How many of the candidates are in the team and how many are taken out.
 *
 * @param array|null $candidates ws_settings_candidates()
 * @return array in_team, taken_out
 */
function ws_team_fold_facts_people($candidates)
{
    $facts = array('in_team' => 0, 'taken_out' => 0);

    foreach ((array) $candidates as $person) {
        $facts[empty($person['excluded']) ? 'in_team' : 'taken_out']++;
    }

    return $facts;
}

/**
 * A team member's line in the Team members list: the job title (or "No job
 * title"), then the hours and days when either differs from the company's
 * working week, else "the company's working week". A stored 0 is the
 * default, so it follows the week.
 *
 * @param array  $person  title, day_minutes, workdays (ws_settings_candidates())
 * @param array  $week    day_minutes, workdays (a mask)
 * @param string $decimal the decimal separator
 * @return string
 */
function ws_team_fold_person_line($person, $week, $decimal = '.')
{
    $title = trim((string) ($person['title'] ?? ''));
    $week_minutes = (int) ($week['day_minutes'] ?? 0);
    $week_days = (int) ($week['workdays'] ?? 0);
    $minutes = ((int) ($person['day_minutes'] ?? 0) > 0) ? (int) $person['day_minutes'] : $week_minutes;
    $days = ((int) ($person['workdays'] ?? 0) > 0) ? (int) $person['workdays'] : $week_days;
    $hours = (($minutes === $week_minutes) && ($days === $week_days))
        ? lang('the company\'s working week')
        : ws_team_fold_week(array('day_minutes' => $minutes, 'workdays' => $days), $decimal)['line'];

    return (($title !== '') ? $title : lang('No job title')) . ' · ' . $hours;
}

/**
 * The team members the opened row shows: the first five in the list's
 * order; the rest wait in the drawer "Show all N" opens. Pure.
 *
 * @param int[] $ids   the members' ids in the list's order
 * @param int   $limit
 * @return int[]
 */
function ws_team_fold_people_cut($ids, $limit = 5)
{
    return array_slice(array_values((array) $ids), 0, (int) $limit);
}

/**
 * Minutes as hours with no trailing zeros: "8", "7.5", "7.25".
 *
 * @param int    $minutes
 * @param string $decimal the decimal separator
 * @return string
 */
function ws_team_fold_hours($minutes, $decimal = '.')
{
    $text = rtrim(rtrim(number_format(round(((int) $minutes) / 60, 2), 2, '.', ''), '0'), '.');

    return str_replace('.', (string) $decimal, $text);
}

/**
 * A working week in words: "Monday to Friday" for three or more days side by
 * side, the days one by one otherwise ("Saturday, Sunday"), "Every day" for
 * all seven. No day at all reads as Monday to Friday, as ws_workweek() does.
 *
 * @param int $mask bit 0 is Monday
 * @return string
 */
function ws_team_fold_days_text($mask)
{
    $mask = ((int) $mask & 127) ?: 31;

    if ($mask === 127) {
        return lang('Every day');
    }

    $names = array(1 => lang('Monday'), 2 => lang('Tuesday'), 3 => lang('Wednesday'), 4 => lang('Thursday'), 5 => lang('Friday'), 6 => lang('Saturday'), 7 => lang('Sunday'));
    $parts = array();
    $day = 1;

    while ($day <= 7) {
        if (!($mask & (1 << ($day - 1)))) {
            $day++;
            continue;
        }

        $last = $day;

        while (($last < 7) && ($mask & (1 << $last))) {
            $last++;
        }

        if ($last - $day >= 2) {
            $parts[] = lang(array('string' => '{var:1} to {var:2}', 'vars' => array($names[$day], $names[$last])));
        } else {
            for ($each = $day; $each <= $last; $each++) {
                $parts[] = $names[$each];
            }
        }

        $day = $last + 1;
    }

    return implode(', ', $parts);
}

/**
 * The working week's line: "8 hours a day · Monday to Friday".
 *
 * @param array  $facts   day_minutes, workdays (a mask)
 * @param string $decimal the decimal separator
 * @return array line, pill, attention
 */
function ws_team_fold_week($facts, $decimal = '.')
{
    $minutes = (int) ($facts['day_minutes'] ?? 0);
    $hours = ($minutes === 60) ? lang('1 hour a day') : lang(array('string' => '{var:1} hours a day', 'vars' => ws_team_fold_hours($minutes, $decimal)));

    return ws_team_fold_plain($hours . ' · ' . ws_team_fold_days_text((int) ($facts['workdays'] ?? 0)));
}

/**
 * The working calendar's line: "11 days off this year · 1 calendar address
 * read", "No day off this year · 1 leave", "No day off entered". A calendar address whose last reading failed
 * gives the pill "Cannot be read" and asks for attention: its days are
 * missing from the calendar until it reads again.
 *
 * @param array $facts ws_team_fold_facts_calendar()
 * @return array line, pill, attention
 */
function ws_team_fold_calendar($facts)
{
    $days = (int) ($facts['days_off'] ?? 0);
    $read = (int) ($facts['feeds_read'] ?? 0);
    $leaves = (int) ($facts['leaves'] ?? 0);

    if ($days === 0) {
        // Never "none entered" over a list that holds one of another year.
        $line = ((int) ($facts['kept'] ?? 0) > 0) ? lang('No day off this year') : (($leaves > 0) ? '' : lang('No day off entered'));
    } elseif ($days === 1) {
        $line = lang('1 day off this year');
    } else {
        $line = lang(array('string' => '{var:1} days off this year', 'vars' => $days));
    }

    if ($leaves > 0) {
        $line .= (($line !== '') ? ' · ' : '') . (($leaves === 1) ? lang('1 leave') : lang(array('string' => '{var:1} leaves', 'vars' => $leaves)));
    }

    if ($read === 1) {
        $line .= ' · ' . lang('1 calendar address read');
    } elseif ($read > 1) {
        $line .= ' · ' . lang(array('string' => '{var:1} calendar addresses read', 'vars' => $read));
    }

    if ((int) ($facts['feeds_failed'] ?? 0) > 0) {
        return array('line' => $line, 'pill' => array(lang('Cannot be read'), 'pg-tone-amber'), 'attention' => true);
    }

    return ws_team_fold_plain($line);
}

/**
 * The days off of the year counted once a date, and the calendar addresses
 * read (synced with no error) and failed (an error kept).
 *
 * @param array|null $year_days ws_holiday_year(): date => list of days off
 * @param array|null $feeds     ws_holiday_feeds()
 * @param int        $kept      the days off on the card's list, of any year
 * @param int        $leaves    the people's leaves on it
 * @return array days_off, kept, leaves, feeds_read, feeds_failed
 */
function ws_team_fold_facts_calendar($year_days, $feeds, $kept = 0, $leaves = 0)
{
    $facts = array('days_off' => count((array) $year_days), 'kept' => (int) $kept, 'leaves' => (int) $leaves, 'feeds_read' => 0, 'feeds_failed' => 0);

    foreach ((array) $feeds as $feed) {
        if ((string) ($feed['sync_error'] ?? '') !== '') {
            $facts['feeds_failed']++;
        } elseif ((int) ($feed['synced_at'] ?? 0) > 0) {
            $facts['feeds_read']++;
        }
    }

    return $facts;
}

/**
 * A day off's dates as a row shows them: "01.05.2026" or
 * "01.05.2026–03.05.2026", without the year for one kept every year
 * ("01.05", "01.05–03.05"), in the site's date order.
 *
 * @param int  $starts_at
 * @param int  $ends_at
 * @param bool $yearly
 * @return string
 */
function ws_team_fold_holiday_when($starts_at, $ends_at, $yearly)
{
    $parts = $yearly ? 'day' : 'date';
    $first = pg_short_time_text($starts_at, $parts);
    $last = pg_short_time_text($ends_at, $parts);

    return $first . (($first !== $last) ? '–' . $last : '');
}

/**
 * A calendar address's line: its host, then its days off, the days left out
 * and when it was read, or the error of its last reading in their place.
 *
 * @param array $feed     url, sync_error, events, synced_at (ws_holiday_feeds())
 * @param int   $left_out days of it not counted
 * @return string
 */
function ws_team_fold_feed_line($feed, $left_out)
{
    $line = (string) parse_url((string) ($feed['url'] ?? ''), PHP_URL_HOST) . ' · ';

    if ((string) ($feed['sync_error'] ?? '') !== '') {
        return $line . (string) $feed['sync_error'];
    }

    $events = (int) ($feed['events'] ?? 0);
    $line .= ($events === 1) ? lang('1 day off') : lang(array('string' => '{var:1} days off', 'vars' => $events));

    if ((int) $left_out > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} not counted', 'vars' => (int) $left_out));
    }

    if ((int) ($feed['synced_at'] ?? 0) > 0) {
        $line .= ' · ' . lang(array('string' => 'read {var:1}', 'vars' => pg_short_time_text((int) $feed['synced_at'])));
    }

    return $line;
}

/**
 * How many people a department's list row names: "1 person", "3 people".
 *
 * @param int $count
 * @return string
 */
function ws_team_fold_department_people($count)
{
    return ((int) $count === 1) ? lang('1 person') : lang(array('string' => '{var:1} people', 'vars' => (int) $count));
}
