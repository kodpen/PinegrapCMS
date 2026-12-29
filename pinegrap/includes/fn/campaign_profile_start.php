<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a new campaign profile starts with, by its action. A notice tells a
 * person of something that happened to their own order, visit or payment: it
 * goes at once and to every customer (Transactional). A follow-up goes one
 * day after its action and to opted-in contacts only (Commercial). Every way
 * of making a profile asks here for what nobody said; a value that is given
 * is kept, and a stored profile is sent as it is stored.
 *
 * Also how a stored profile's timing and readers are said on Settings ›
 * Bookings, and the Site health hint of notices stored with a follow-up's
 * values.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many profiles the Site health hint names; the rest are counted.
const PG_CAMPAIGN_PROFILE_LATE_NAMED = 20;

/**
 * Every action of pg_email_campaign_profile_actions() as a 'notice' or a
 * 'follow_up'. A new action gets its line here; the test over the form's
 * list is red until it has one. Pure.
 *
 * @return string[] action => 'notice' or 'follow_up'
 */
function pg_campaign_profile_kinds()
{
    return array(
        // The person's own visit.
        'calendar_event_reserved'    => 'notice',
        'booking_confirmed'          => 'notice',
        'booking_reminder'           => 'notice',
        'booking_rescheduled'        => 'notice',
        'booking_cancelled'          => 'notice',
        // Their own order, on its way.
        'order_shipped'              => 'notice',
        'order_delivered'            => 'notice',
        // Their own payments, credit and bought access.
        'subscription_renewed'       => 'notice',
        'subscription_failed'        => 'notice',
        'subscription_cancelled'     => 'notice',
        'subscription_price_changed' => 'notice',
        'subscription_updated'       => 'notice',
        'credit_issued'              => 'notice',
        'credit_expiring'            => 'notice',
        'access_ending'              => 'notice',
        // The checkout and the form mail their own confirmation at once, so
        // a profile on these comes after it.
        'order_completed'            => 'follow_up',
        'product_ordered'            => 'follow_up',
        'custom_form_submitted'      => 'follow_up',
        // Invitations to come back, to review, to read on.
        'order_abandoned'            => 'follow_up',
        'order_review_request'       => 'follow_up',
        'email_campaign_sent'        => 'follow_up',
        'contact_group_joined'       => 'follow_up',
    );
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_schedule.php');

/**
 * What a new profile of an action starts with. "At once" is said of the
 * action itself: a notice whose length is counted from another moment (the
 * last day of an access, the start or end of a calendar event) starts at one day,
 * or it would arrive as that moment does. No action yet: a follow-up. Pure.
 *
 * @param string $action
 * @param string $period schedule_period, a calendar event reservation's
 * @param string $base   schedule_base, a calendar event reservation's
 * @return string[] schedule_length, schedule_unit, purpose
 */
function pg_campaign_profile_start($action, $period = '', $base = '')
{
    $kinds = pg_campaign_profile_kinds();
    $notice = (($kinds[(string) $action] ?? '') === 'notice');

    $elsewhere = ($action === 'access_ending')
        || (($action === 'calendar_event_reserved') && (($period === 'before') || pg_email_campaign_profile_base_of_event($base)));

    return array(
        'schedule_length' => ($notice && !$elsewhere) ? '0' : '1',
        'schedule_unit'   => 'days',
        'purpose'         => $notice ? 'transactional' : 'commercial',
    );
}

/**
 * The starts as the Create form's script reads them
 * (pg_campaign_profile_starts() in backend.src.js): every action, '' for none
 * yet, with the length once a reservation is counted from its event. Pure.
 *
 * @return array[] action => length, event_length, unit, purpose
 */
function pg_campaign_profile_starts()
{
    $starts = array();

    foreach (array_merge(array(''), array_keys(pg_campaign_profile_kinds())) as $action) {
        $start = pg_campaign_profile_start($action);

        $starts[$action] = array(
            'length'       => $start['schedule_length'],
            'event_length' => pg_campaign_profile_start($action, 'before', 'calendar_event_start_time')['schedule_length'],
            'unit'         => $start['schedule_unit'],
            'purpose'      => $start['purpose'],
        );
    }

    return $starts;
}

/**
 * Whether a profile sends as soon as its action happens: no length and no
 * time of day to wait for. Pure.
 *
 * @param array $profile schedule_length, schedule_time
 * @return bool
 */
function pg_campaign_profile_at_once(array $profile)
{
    return ((int) ($profile['schedule_length'] ?? 0) === 0)
        && in_array((string) ($profile['schedule_time'] ?? ''), array('', '00:00:00'), true);
}

/**
 * When a profile counted from its action goes and to whom, in plain words:
 * "1 day later, at 09:00 · opted-in contacts only".
 *
 * @param array $profile schedule_length, schedule_unit, schedule_time, purpose
 * @return string
 */
function pg_campaign_profile_when_and_whom(array $profile)
{
    $length = (int) $profile['schedule_length'];
    $time = in_array((string) $profile['schedule_time'], array('', '00:00:00'), true)
        ? '' : date(pg_time_format_code(), strtotime('2026-01-15 ' . $profile['schedule_time']));

    if ($length > 0) {
        $unit = ((string) $profile['schedule_unit'] === 'hours')
            ? (($length === 1) ? lang('hour') : lang('hours'))
            : (($length === 1) ? lang('day') : lang('days'));
        $when = lang(array('string' => '{var:1} {var:2} later', 'vars' => array($length, $unit)));

        if ($time !== '') {
            $when = lang(array('string' => '{var:1}, at {var:2}', 'vars' => array($when, $time)));
        }
    } else {
        $when = ($time === '') ? lang('immediately') : lang(array('string' => 'when it is next {var:1}', 'vars' => array($time)));
    }

    return $when . ' · ' . (((string) $profile['purpose'] === 'transactional') ? lang('every customer') : lang('opted-in contacts only'));
}

/**
 * The reminder hours at which a reminder profile's delay is spent only as
 * the visit starts or later: a reminder is made that many hours before the
 * start and then waits the profile's length. Pure.
 *
 * @param array $profile        schedule_length, schedule_unit
 * @param int[] $reminder_hours the booking policy's reminder_hours
 * @return int[]
 */
function pg_campaign_profile_reminders_late(array $profile, $reminder_hours)
{
    $wait = (int) $profile['schedule_length'] * (((string) $profile['schedule_unit'] === 'hours') ? 1 : 24);

    return array_values(array_filter(array_map('intval', (array) $reminder_hours), function ($hours) use ($wait) {
        return ($wait > 0) && ($wait >= $hours);
    }));
}

/**
 * Whether a stored profile is a notice with the values the form offered for
 * every action: one day after the action, to opted-in contacts only. Pure.
 *
 * @param array $profile action, schedule_length, schedule_unit,
 *                       schedule_period, schedule_base, purpose
 * @return bool
 */
function pg_campaign_profile_late_notice(array $profile)
{
    $start = pg_campaign_profile_start($profile['action'], $profile['schedule_period'], $profile['schedule_base']);

    return ($start['schedule_length'] === '0')
        && ((int) $profile['schedule_length'] === 1)
        && ((string) $profile['schedule_unit'] === 'days')
        && ((string) $profile['purpose'] === 'commercial');
}

/**
 * The rows of the Site health hint: each profile by its name and action,
 * linked to Edit Campaign Profile, and one row that counts those not named.
 *
 * @param array[]  $profiles id, name, action
 * @param string[] $names    pg_profile_flow_action_names()
 * @param string   $base     the panel's address, with a slash at its end
 * @return array[]
 */
function pg_campaign_profile_late_rows(array $profiles, array $names, $base)
{
    $rows = array();

    foreach (array_slice($profiles, 0, PG_CAMPAIGN_PROFILE_LATE_NAMED) as $profile) {
        $action = $names[$profile['action']] ?? '';
        $name = (string) $profile['name'];

        $rows[] = array(
            'label' => (($action === '') || ($action === $name)) ? $name : $name . ' (' . $action . ')',
            'state' => 'info',
            'when'  => '',
            'href'  => $base . 'edit_email_campaign_profile.php?id=' . (int) $profile['id'],
        );
    }

    if (count($profiles) > count($rows)) {
        $rows[] = array(
            'label' => lang(array('string' => '{var:1} more', 'vars' => pg_format_number(count($profiles) - count($rows), 0))),
            'state' => 'info',
            'when'  => '',
        );
    }

    return $rows;
}

/**
 * The switched-on notices stored with a follow-up's values, for Site health.
 * A profile a flow was made of is off and is not asked for.
 *
 * @return array|null count and rows (pg_campaign_profile_late_rows()), null
 *                    when there is none
 */
function pg_campaign_profile_late_status()
{
    $profiles = array_values(array_filter(
        (array) db_items(
            "SELECT id, name, action, schedule_length, schedule_unit, schedule_period, schedule_base, purpose
            FROM email_campaign_profiles
            WHERE (enabled = '1') AND (purpose = 'commercial') AND (schedule_length = '1') AND (schedule_unit = 'days')
            ORDER BY name, id"),
        'pg_campaign_profile_late_notice'));

    if (!$profiles) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

    return array(
        'count' => count($profiles),
        'rows'  => pg_campaign_profile_late_rows($profiles, pg_profile_flow_action_names(), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/'),
    );
}
