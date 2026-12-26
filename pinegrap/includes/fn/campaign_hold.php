<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled message whose time has passed: a bulk campaign more than a day
 * late is held for a person's answer, a message set to go before an event is
 * closed once the event has begun. One whose scheduler may not send it is held
 * too (email_campaign_right.php); how a held one is told and asked is here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

// How late a bulk campaign may still go out by itself.
if (!defined('PG_CAMPAIGN_LATE_SECONDS')) {
    define('PG_CAMPAIGN_LATE_SECONDS', 86400);
}

/**
 * Whether a bulk campaign waits for a person instead of going out by itself:
 * its start time is more than a day ago. One that has begun is only stopped
 * when the sending stood still in between, so a long list still being sent on
 * its second day runs on. Without a start time (as soon as possible) nothing
 * is late. Pure.
 *
 * @param int  $start        the start time a person set, 0 for none
 * @param int  $now
 * @param int  $sent         recipients it has reached
 * @param bool $stood_still  whether the sending stopped before this run
 * @return bool
 */
function pg_campaign_too_late($start, $now, $sent = 0, $stood_still = true)
{
    if (((int) $start <= 0) || (((int) $now - (int) $start) <= PG_CAMPAIGN_LATE_SECONDS)) {
        return false;
    }

    return ((int) $sent < 1) || (bool) $stood_still;
}

/**
 * Whether the campaign job stopped before this run: its last finished run is
 * older than the time System Status allows it. A job that never finished a
 * run stood still; without the run table (null) nothing is known and a
 * campaign being sent runs on. Pure.
 *
 * @param array<string,int>|null $runs  pg_cron_health_last_runs()
 * @param int                    $now
 * @param int                    $stale_after  seconds
 * @return bool
 */
function pg_campaign_job_stood_still($runs, $now, $stale_after)
{
    if ($runs === null) {
        return false;
    }

    return ((int) $now - (int) ($runs['email_campaign_job'] ?? 0)) > (int) $stale_after;
}

/**
 * Whether a message about a calendar event comes too late to be sent: its
 * time was before the event's start and the event has begun. One set for the
 * start or after it is never too late, nor is one counted from the
 * reservation, which says nothing about the event being ahead, or from the
 * event's end. Pure.
 *
 * @param int    $start        the message's own time
 * @param int    $event_start  the start of the reserved occurrence, 0 unknown
 * @param int    $now
 * @param string $base         the profile's schedule_base, '' when it is gone
 * @return bool
 */
function pg_campaign_event_begun($start, $event_start, $now, $base = '')
{
    if (((int) $start <= 0) || ((int) $event_start <= 0) || in_array((string) $base, array('action', 'calendar_event_end_time'), true)) {
        return false;
    }

    return ((int) $start < (int) $event_start) && ((int) $event_start <= (int) $now);
}

/**
 * How late, in words: hours for two days, then whole days.
 *
 * @param int $seconds
 * @return string
 */
function pg_campaign_late_label($seconds)
{
    $hours = (int) floor(max(0, (int) $seconds) / 3600);

    if ($hours < 48) {
        return lang(array('string' => '{var:1} hours', 'vars' => array($hours)));
    }

    return lang(array('string' => '{var:1} days', 'vars' => array((int) floor($hours / 24))));
}

/**
 * How many recipients of an e-mail campaign got it and how many wait. One
 * given up after its last attempt is neither.
 *
 * @param int $campaign_id
 * @return array sent, waiting
 */
function pg_email_campaign_hold_counts($campaign_id)
{
    $row = db_item(
        "SELECT
            SUM(complete = '1'" . (pg_email_retry_ready() ? " AND failed = '0'" : "") . ") AS sent,
            SUM(complete = '0') AS waiting
        FROM email_recipients
        WHERE email_campaign_id = '" . (int) $campaign_id . "'");

    return array('sent' => (int) ($row['sent'] ?? 0), 'waiting' => (int) ($row['waiting'] ?? 0));
}

/**
 * Pauses the bulk e-mail campaigns that are too late to go out by themselves
 * (pg_campaign_too_late()), each with one bell line and one Site Log line.
 * Asked by the campaign job before it picks recipients. The change of status
 * is conditional, so of two runs one tells it.
 *
 * @param int    $now
 * @param string $log_user
 * @return int how many were held
 */
function pg_email_campaigns_hold_late($now, $log_user)
{
    // The column holds the site's local time, as date() writes it.
    $campaigns = db_items(
        "SELECT id, subject, start_time, created_user_id
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (type = 'manual')
            AND (start_time < '" . e(date('Y-m-d H:i:s', (int) $now - PG_CAMPAIGN_LATE_SECONDS)) . "')
        ORDER BY id");

    if (!$campaigns) {
        return 0;
    }

    $jobs = pg_cron_jobs();
    $stood_still = pg_campaign_job_stood_still(pg_cron_health_last_runs(), $now, $jobs['email_campaign_job']['stale_after']);
    $held = 0;

    foreach ($campaigns as $campaign) {
        $start = pg_messages_campaign_start_time($campaign['start_time']);

        if (!pg_campaign_too_late($start, $now)) {
            continue;
        }

        $counts = pg_email_campaign_hold_counts($campaign['id']);

        if (($counts['waiting'] < 1) || !pg_campaign_too_late($start, $now, $counts['sent'], $stood_still)) {
            continue;
        }

        $result = db_q(
            "UPDATE email_campaigns SET status = 'paused' WHERE (id = ?) AND (status = 'ready') AND (start_time = ?)",
            array((string) $campaign['id'], (string) $campaign['start_time']));

        if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
            continue;
        }

        $held++;
        pg_campaign_held_tell('email', (int) $campaign['id'], (string) $campaign['subject'], (int) $campaign['created_user_id'], (int) $now - $start, $counts, $log_user);
    }

    return $held;
}

/**
 * The bell and Site Log lines of a campaign just held. The bell goes to every
 * manager, and to the campaign's maker when they have the user role, who
 * opens only their own campaigns. An earlier line of the same campaign goes.
 *
 * @param string $channel  'email' or 'sms'
 * @param int    $id
 * @param string $name     the subject or the campaign's name
 * @param int    $maker    created_user_id
 * @param int    $late     seconds
 * @param array  $counts   sent, waiting
 * @param string $log_user
 * @param string $reason    why its scheduler may not send it, '' when it is late
 * @param int    $scheduler
 * @return void
 */
function pg_campaign_held_tell($channel, $id, $name, $maker, $late, $counts, $log_user, $reason = '', $scheduler = 0)
{
    if ($reason !== '') {
        $username = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $scheduler . "'");

        log_activity(lang(array('string' => 'Campaign "{var:1}" is on hold and was not sent.', 'vars' => array($name)))
            . ' ' . pg_email_campaign_held_text($reason)
            . (($username !== '') ? ' ' . lang(array('string' => 'Scheduled by: {var:1}.', 'vars' => array($username))) : '')
            . ' ' . pg_campaign_held_progress($counts['sent'], $counts['waiting']), $log_user);
    } else {
        log_activity(lang(array(
            'string' => 'Campaign "{var:1}" was not sent by itself: its start time was {var:2} ago. {var:3} sent, {var:4} waiting for "Send now" or "Cancel".',
            'vars'   => array($name, pg_campaign_late_label($late), (int) $counts['sent'], (int) $counts['waiting']),
        )), $log_user);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    pg_campaign_held_bell_clear($channel, $id);

    $targets = array(0);

    if (($maker > 0) && ((int) db_value("SELECT COUNT(*) FROM user WHERE user_id = '" . (int) $maker . "' AND user_role = '3' AND user_manage_emails = 'yes'") > 0) && !pg_user_id_is_disabled($maker)) {
        $targets[] = (int) $maker;
    }

    foreach ($targets as $target) {
        db_q("INSERT INTO notifications (action, type, title, order_total, target_user_id, reference_id, user, readed, timestamp)
            VALUES ('campaign_held', 'warning', ?, ?, ?, ?, '', '0', UNIX_TIMESTAMP())",
            array(mb_substr($name, 0, 250), implode(':', array_merge(array($channel, (int) $late, (int) $counts['sent'], (int) $counts['waiting']), ($reason !== '') ? array($reason) : array())), (string) $target, (string) (int) $id));
    }
}

/**
 * Removes the bell lines of a held campaign: it was answered, or is held
 * again.
 *
 * @param string $channel
 * @param int    $id
 * @return void
 */
function pg_campaign_held_bell_clear($channel, $id)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    $rows = db_values(
        "SELECT id FROM notifications
        WHERE (action = 'campaign_held') AND (reference_id = '" . (int) $id . "') AND (order_total LIKE '" . e($channel) . ":%')");

    if ($rows) {
        pg_notification_delete(array_map('intval', $rows));
    }
}

/**
 * The sentence about how much of a held campaign has gone.
 *
 * @param int $sent
 * @param int $waiting
 * @return string plain text
 */
function pg_campaign_held_progress($sent, $waiting)
{
    if ((int) $sent < 1) {
        return lang(array('string' => 'Recipients waiting: {var:1}.', 'vars' => array(pg_format_number((int) $waiting, 0))));
    }

    return lang(array('string' => 'Already sent: {var:1}. Recipients waiting: {var:2}.', 'vars' => array(pg_format_number((int) $sent, 0), pg_format_number((int) $waiting, 0))));
}

/**
 * A held campaign's bell line in the reader's language.
 *
 * @param array $notification  title, order_total, reference_id
 * @return array title, description, url: plain text
 */
function pg_campaign_held_bell_display($notification)
{
    $parts = explode(':', (string) ($notification['order_total'] ?? '')) + array('email', 0, 0, 0, '');

    // The automatic e-mails that wait for the job have one line together.
    if ($parts[0] === 'auto') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/automatic_mail_wait.php');

        return pg_automatic_mail_bell_display($parts);
    }

    return array(
        'title'       => lang(array('string' => 'Campaign "{var:1}" waits for your answer', 'vars' => array((string) ($notification['title'] ?? '')))),
        // The numbers first: the drawer cuts the text after two lines.
        'description' => pg_campaign_held_progress((int) $parts[2], (int) $parts[3])
            . ' ' . (($parts[4] !== '')
                ? pg_email_campaign_held_text($parts[4]) . ' ' . lang('Send it now, schedule it again or cancel it.')
                : lang(array('string' => 'Its start time was {var:1} ago, so it was not sent by itself. Send it now or cancel it.', 'vars' => array(pg_campaign_late_label((int) $parts[1]))))),
        'url'         => (($parts[0] === 'sms') ? 'edit_sms_campaign.php?id=' : 'edit_email_campaign.php?id=') . (int) ($notification['reference_id'] ?? 0),
    );
}

/**
 * What the edit screen asks about a paused bulk campaign that is held for its
 * scheduler's right, or whose start time is more than a day ago; null when
 * there is nothing to ask.
 *
 * @param array $campaign  id, type, status, start_time
 * @param int   $now
 * @return array|null late (seconds), sent, waiting; reason in place of late
 *                    for one held for the right
 */
function pg_email_campaign_held($campaign, $now)
{
    $reason = pg_email_campaign_held_reason($campaign['id'] ?? 0, $campaign['status'] ?? '');

    if ($reason !== '') {
        return array('reason' => $reason) + pg_email_campaign_hold_counts((int) $campaign['id']);
    }

    $start = pg_messages_campaign_start_time($campaign['start_time'] ?? '');

    if ((($campaign['type'] ?? '') !== 'manual') || (($campaign['status'] ?? '') !== 'paused') || !pg_campaign_too_late($start, $now)) {
        return null;
    }

    $counts = pg_email_campaign_hold_counts((int) $campaign['id']);

    return ($counts['waiting'] > 0) ? array('late' => (int) $now - $start) + $counts : null;
}

/**
 * The start time of a campaign a person makes ready again. One more than a
 * day old becomes now: their answer is to send it, and the job would hold it
 * again for the old time.
 *
 * @param string $start_time  the column value
 * @param string $was         the stored status
 * @param string $becomes     the new status
 * @param int    $now
 * @return string the column value
 */
function pg_email_campaign_released_start($start_time, $was, $becomes, $now)
{
    if (($becomes !== 'ready') || ($was === 'ready') || !pg_campaign_too_late(pg_messages_campaign_start_time($start_time), $now)) {
        return (string) $start_time;
    }

    return date('Y-m-d H:i:s', (int) $now);
}

/**
 * A person's answer to a held e-mail campaign: send it now, however late, or
 * cancel it.
 *
 * @param int    $id
 * @param string $answer   'send' or 'cancel'
 * @param int    $user_id
 * @param int    $now
 * @return bool false for another answer or a campaign no longer paused
 */
function pg_email_campaign_held_answer($id, $answer, $user_id, $now)
{
    if (!in_array($answer, array('send', 'cancel'), true)) {
        return false;
    }

    $set = ($answer === 'send') ? "status = 'ready', start_time = '" . e(date('Y-m-d H:i:s', (int) $now)) . "'" : "status = 'cancelled'";

    $result = db_q(
        "UPDATE email_campaigns SET " . $set . ", last_modified_user_id = ? WHERE (id = ?) AND (type = 'manual') AND (status = 'paused')",
        array((string) (int) $user_id, (string) (int) $id));

    if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    pg_email_campaign_held_clear($id);

    return true;
}

/**
 * Holds the SMS campaigns that are too late to go out by themselves, as
 * pg_email_campaigns_hold_late() does. A campaign is queued whole and its
 * messages expire after six hours, so one that has begun needs no hold.
 *
 * @param int    $now
 * @param string $log_user
 * @return int how many were held
 */
function pg_sms_campaigns_hold_late($now, $log_user)
{
    $held = 0;

    foreach ((array) db_items(
        "SELECT id, name, start_at, created_by
        FROM sms_campaigns
        WHERE (status = 'ready') AND (start_at < '" . ((int) $now - PG_CAMPAIGN_LATE_SECONDS) . "')
        ORDER BY id") as $campaign) {

        if (!pg_campaign_too_late((int) $campaign['start_at'], $now)) {
            continue;
        }

        $result = db_q(
            "UPDATE sms_campaigns SET status = 'paused' WHERE (id = ?) AND (status = 'ready') AND (start_at = ?)",
            array((string) (int) $campaign['id'], (string) (int) $campaign['start_at']));

        if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
            continue;
        }

        $held++;
        pg_campaign_held_tell('sms', (int) $campaign['id'], (string) $campaign['name'], (int) $campaign['created_by'], (int) $now - (int) $campaign['start_at'], pg_sms_campaign_hold_counts($campaign['id']), $log_user);
    }

    return $held;
}

/**
 * How many numbers a held SMS campaign waits to go to. It is queued whole, so
 * none has got it.
 *
 * @param int $campaign_id
 * @return array sent, waiting
 */
function pg_sms_campaign_hold_counts($campaign_id)
{
    return array('sent' => 0, 'waiting' => count(pg_sms_campaign_audience((int) $campaign_id)));
}

/**
 * What the SMS campaign's screen asks about a held one; null when there is
 * nothing to ask.
 *
 * @param array $campaign  id, status, start_at
 * @param int   $now
 * @return array|null late (seconds), sent, waiting; reason in place of late
 *                    for one held for its scheduler's right
 */
function pg_sms_campaign_held($campaign, $now)
{
    if (($campaign['status'] ?? '') !== 'paused') {
        return null;
    }

    $reason = pg_campaign_held_reason('sms', $campaign['id'], $campaign['status']);

    return (($reason !== '') ? array('reason' => $reason) : array('late' => max(0, (int) $now - (int) $campaign['start_at'])))
        + pg_sms_campaign_hold_counts($campaign['id']);
}

/**
 * A person's answer to a held SMS campaign: send it now, however late, or
 * cancel it.
 *
 * @param int    $id
 * @param string $answer   'send' or 'cancel'
 * @param int    $user_id
 * @param int    $now
 * @return bool false for another answer or a campaign no longer paused
 */
function pg_sms_campaign_held_answer($id, $answer, $user_id, $now)
{
    if (!in_array($answer, array('send', 'cancel'), true)) {
        return false;
    }

    $set = ($answer === 'send') ? "status = 'ready', start_at = '" . (int) $now . "'" : "status = 'cancelled'";

    $result = db_q(
        "UPDATE sms_campaigns SET " . $set . ", updated_at = ?, updated_by = ? WHERE (id = ?) AND (status = 'paused')",
        array((string) (int) $now, (string) (int) $user_id, (string) (int) $id));

    if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    pg_campaign_held_clear('sms', $id);

    return true;
}

/**
 * Removes the bell lines of e-mail campaigns that are no longer paused: one
 * released, cancelled or deleted from the list or through the API. Asked by
 * the campaign job.
 *
 * @return void
 */
function pg_email_campaign_held_bells_prune()
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    $rows = db_values(
        "SELECT notifications.id
        FROM notifications
        LEFT JOIN email_campaigns ON email_campaigns.id = notifications.reference_id
        WHERE
            (notifications.action = 'campaign_held')
            AND (notifications.order_total LIKE 'email:%')
            AND ((email_campaigns.id IS NULL) OR (email_campaigns.status != 'paused'))");

    if ($rows) {
        pg_notification_delete(array_map('intval', $rows));
    }
}

/**
 * The question at the top of a held campaign's edit screen with its two
 * answers, posted as held_answer.
 *
 * @param string $action  the screen's address
 * @param int    $id
 * @param array  $held    late or reason, sent, waiting
 * @param bool   $may_send whether the reader may send it
 * @param string $channel  'email' or 'sms'
 * @param string $fields   hidden fields posted with the answer
 *                         (pg_campaign_unfilled_field())
 * @return string
 */
function pg_campaign_held_card($action, $id, $held, $may_send = true, $channel = 'email', $fields = '')
{
    $text = isset($held['reason'])
        ? lang('This campaign is on hold and does not go out by itself.') . ' ' . pg_email_campaign_held_text($held['reason'])
        : lang(array('string' => 'This campaign is paused: its start time was {var:1} ago, and a campaign more than 24 hours late is not sent by itself.', 'vars' => array(pg_campaign_late_label($held['late']))));
    $text .= ' ' . pg_campaign_held_progress($held['sent'], $held['waiting']);

    return '<form class="alert theme-warning d-flex gap-3 align-items-start my-5 disable_shortcut" action="' . h($action) . '" method="post">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . (int) $id . '">' . $fields . '
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <p>' . h($text) . '</p>' . ($may_send ? '' : '
                <p>' . h(pg_email_campaign_sender_refused_text($channel)) . '</p>') . '
                <div class="d-flex flex-wrap gap-2">' . ($may_send ? '
                    <button type="submit" name="held_answer" value="send" class="pg-button pg-button-fill"><i class="bi bi-send me-1" aria-hidden="true"></i>' . h(lang('Send now')) . '</button>' : '') . '
                    <button type="submit" name="held_answer" value="cancel" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>
                </div>
            </div>
        </form>';
}

/**
 * Closes an event message that comes too late (pg_campaign_event_begun()) as
 * a sent one is closed, without sending it: it is never tried again, and the
 * profiles that follow it go on. campaign.sent is not announced and the
 * recipient stays uncounted, as nothing went.
 *
 * @param array  $campaign  id, action, action_item_id,
 *                          calendar_event_recurrence_number, start_time,
 *                          email_campaign_profile_id
 * @param int    $now
 * @param string $log_user
 * @return bool whether it was closed
 */
function pg_email_campaign_close_begun($campaign, $now, $log_user)
{
    static $events = array();

    if (($campaign['action'] ?? '') === 'booking_reminder') {
        return pg_email_campaign_close_begun_booking($campaign, $now, $log_user);
    }

    if (($campaign['action'] ?? '') !== 'calendar_event_reserved') {
        return false;
    }

    $key = (int) $campaign['action_item_id'] . ':' . (int) $campaign['calendar_event_recurrence_number'];

    if (!array_key_exists($key, $events)) {
        $events[$key] = pg_calendar_event_reserved((int) $campaign['action_item_id'], (int) $campaign['calendar_event_recurrence_number']);
    }

    $event = $events[$key];

    if (!is_array($event)) {
        return false;
    }

    $profile = db_item("SELECT name, schedule_base FROM email_campaign_profiles WHERE id = '" . (int) $campaign['email_campaign_profile_id'] . "'");

    if (!pg_campaign_event_begun(
        pg_messages_campaign_start_time($campaign['start_time']),
        (int) strtotime((string) $event['start_date_and_time']),
        $now,
        (string) ($profile['schedule_base'] ?? '')
    )) {
        return false;
    }

    // Of two runs, the one that changed the row goes on.
    $result = db_q("UPDATE email_campaigns SET status = 'complete' WHERE (id = ?) AND (status = 'ready')", array((string) (int) $campaign['id']));

    if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    pg_email_campaign_create_follow_ups((int) $campaign['id'], (int) $campaign['email_campaign_profile_id']);

    log_activity(lang(array(
        'string' => 'The message of campaign profile "{var:1}" was not sent: the event "{var:2}" it was to go before has begun.',
        'vars'   => array(($profile['name'] ?? '') !== '' ? $profile['name'] : lang('Deleted'), (string) $event['name']),
    )), $log_user);

    return true;
}

/**
 * pg_email_campaign_close_begun() for a booking's reminder: it says that the
 * booking is ahead, whatever time its profile sends it at.
 *
 * @param array  $campaign  id, action_item_id (the booking),
 *                          email_campaign_profile_id
 * @param int    $now
 * @param string $log_user
 * @return bool whether it was closed
 */
function pg_email_campaign_close_begun_booking($campaign, $now, $log_user)
{
    $start = pg_booking_ready() ? (int) db_value("SELECT start_at FROM bookings WHERE id = '" . (int) $campaign['action_item_id'] . "'") : 0;

    if (($start <= 0) || ($start > (int) $now)) {
        return false;
    }

    $result = db_q("UPDATE email_campaigns SET status = 'complete' WHERE (id = ?) AND (status = 'ready')", array((string) (int) $campaign['id']));

    if (($result === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    pg_email_campaign_create_follow_ups((int) $campaign['id'], (int) $campaign['email_campaign_profile_id']);

    log_activity(lang(array(
        'string' => 'The reminder of booking #{var:1} was not sent: the booking has begun.',
        'vars'   => array((int) $campaign['action_item_id']),
    )), $log_user);

    return true;
}

/**
 * pg_email_campaign_close_begun() for every event message that is due. Asked
 * by the campaign job before it picks recipients.
 *
 * @param int    $now
 * @param string $log_user
 * @return int how many were closed
 */
function pg_email_campaigns_close_begun($now, $log_user)
{
    $closed = 0;

    foreach ((array) db_items(
        "SELECT id, action, action_item_id, calendar_event_recurrence_number, start_time, email_campaign_profile_id
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (action IN ('calendar_event_reserved', 'booking_reminder'))
            AND (start_time <= NOW())
        ORDER BY id") as $campaign) {

        if (pg_email_campaign_close_begun($campaign, $now, $log_user)) {
            $closed++;
        }
    }

    return $closed;
}
