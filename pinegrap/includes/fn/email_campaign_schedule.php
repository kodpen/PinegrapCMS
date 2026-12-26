<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the schedule of an e-mail campaign profile counts from: the one list
 * of its bases, the moment each is for a calendar event, and which base goes
 * with which period.
 *
 * And the schedule label of a profile on My Campaign Profiles
 * ("1 day after from action, at 10:00"). The column heading already says
 * Schedule, so the cell carries no prefix. Each translation is one whole
 * key, so a language moves the pieces with its word order and the time
 * always stays at the end.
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
 * What a campaign profile's schedule may count from: the one list the form,
 * the import and the API check. The column is plain text and stores what it
 * is given, so a new base is added here and needs no migration step. Pure
 * but for the language.
 *
 * @return string[] schedule_base => its words on the form and the list
 */
function pg_email_campaign_profile_schedule_bases()
{
    return array(
        'action'                    => lang('from action'),
        'calendar_event_start_time' => lang('from calendar event start time'),
        'calendar_event_end_time'   => lang('from calendar event end time'),
    );
}

/**
 * Whether a schedule_base column of this type stores the event's end: a list
 * from before 2026.11.0 stores it as '', plain text takes it. Pure.
 *
 * @param string $type Type of SHOW COLUMNS
 * @return bool
 */
function pg_email_campaign_profile_end_base_stored($type)
{
    return preg_match("/^varchar\\(|'calendar_event_end_time'/i", (string) $type) === 1;
}

/**
 * pg_email_campaign_profile_end_base_stored() of this database, read once per
 * request. The panel sends everybody to the upgrade while the database is
 * behind; the external API answers, so it asks this.
 *
 * @return bool
 */
function pg_email_campaign_profile_end_base_ready()
{
    static $ready = null;

    if ($ready === null) {
        $column = db_item("SHOW COLUMNS FROM email_campaign_profiles WHERE Field = 'schedule_base'");
        $ready = is_array($column) && pg_email_campaign_profile_end_base_stored($column['Type'] ?? '');
    }

    return $ready;
}

/**
 * Whether a base is a moment of the calendar event itself. Pure.
 *
 * @param string $base
 * @return bool
 */
function pg_email_campaign_profile_base_of_event($base)
{
    return in_array((string) $base, array('calendar_event_start_time', 'calendar_event_end_time'), true);
}

/**
 * Why a period does not go with a base: only the event's start has a time
 * before it to send at. Pure but for the language.
 *
 * @param string $period schedule_period
 * @param string $base   schedule_base
 * @return string '' when it does
 */
function pg_email_campaign_profile_period_problem($period, $base)
{
    if ((string) $period !== 'before') {
        return '';
    }

    if ((string) $base === 'action') {
        return lang('Sorry, you may not select \'before action\'.  Try setting \'after action\'.');
    }

    if ((string) $base === 'calendar_event_end_time') {
        return lang('A message counted from the end of the event goes after it. Select “after”, or count from the start.');
    }

    return '';
}

/**
 * The moment of a calendar event a base stands for. An all-day event ends
 * with its last day, a date of a series at its own end, and an event stored
 * with no end, or with one before its start, as it starts. Pure but for the
 * site's zone.
 *
 * @param array|false|null $event get_calendar_event() of the reserved date
 * @param string           $base  schedule_base
 * @return int unix time, 0 when the event is gone
 */
function pg_calendar_event_base_time($event, $base)
{
    if (!is_array($event)) {
        return 0;
    }

    $start = (int) strtotime((string) ($event['start_date_and_time'] ?? ''));

    if ((string) $base !== 'calendar_event_end_time') {
        return $start;
    }

    $stored = (string) ($event['end_date_and_time'] ?? '');
    $end = (strpos($stored, '0000-00-00') === 0) ? 0 : (int) strtotime($stored);
    $end = max($start, $end);

    return ((int) ($event['all_day'] ?? 0) === 1) ? (int) strtotime(date('Y-m-d', $end) . ' 23:59:59') : $end;
}

/**
 * The plain-text schedule label of a campaign profile; the caller escapes it.
 *
 * @param int    $length      schedule_length; 0 sends immediately
 * @param string $unit        schedule_unit: 'days' or 'hours'
 * @param string $period      schedule_period: 'before' or 'after'
 * @param string $base        schedule_base (pg_email_campaign_profile_schedule_bases())
 * @param string $time_label  the formatted send time, '' when none is set
 * @param string $action      the profile's action: access_ending counts back
 *                            from the last day of the access
 * @return string
 */
function pg_email_campaign_profile_schedule_label($length, $unit, $period, $base, $time_label, $action = '')
{
    $length = (int) $length;

    if ($action === 'access_ending') {
        $amount = ($unit === 'days') ? (($length === 1) ? lang('day') : lang('days')) : (($length === 1) ? lang('hour') : lang('hours'));
        $label = ($length === 0) ? lang('on the last day') : $length . ' ' . $amount . ' ' . lang('before the last day');

        return ((string) $time_label === '') ? $label : lang(array('string' => '{var:1}, at {var:2}', 'vars' => array($label, (string) $time_label)));
    }

    if ($length === 0) {
        $amount = lang('immediately');
    } elseif ($unit === 'days') {
        $amount = $length . ' ' . ($length === 1 ? lang('day') : lang('days'));
    } else {
        $amount = $length . ' ' . ($length === 1 ? lang('hour') : lang('hours'));
    }

    $bases = pg_email_campaign_profile_schedule_bases();
    $from = $bases[(string) $base] ?? $bases['calendar_event_start_time'];

    $vars = array($amount, lang((string) $period), $from);

    if ((string) $time_label === '') {
        return lang(array('string' => '{var:1} {var:2} {var:3}', 'vars' => $vars));
    }

    $vars[] = (string) $time_label;

    return lang(array('string' => '{var:1} {var:2} {var:3}, at {var:4}', 'vars' => $vars));
}
