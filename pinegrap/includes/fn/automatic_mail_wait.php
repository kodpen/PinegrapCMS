<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Automatic e-mails (order shipped, a booking, a form's answer) that wait
 * because the campaign job is switched off or does not run: what the setting
 * asks before it is switched on, the System Status line and the managers'
 * one bell line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

// How long the job may go without a finished run before its mails are said to
// wait, and how long that is seen before the bell rings: the first tick after
// an outage meets an old run and starts the job moments later.
const PG_AUTOMATIC_MAIL_STALLED_SECONDS = 86400;
const PG_AUTOMATIC_MAIL_BELL_AFTER = 3600;

// config_text rows: when a person switched the job on, and the bell's marker
// "state:first seen:rung".
const PG_AUTOMATIC_MAIL_ON_AT = 'automatic_mail_job_on_at';
const PG_AUTOMATIC_MAIL_BELL = 'automatic_mail_bell';

/**
 * Why nothing sends the automatic e-mails: 'off' (the job's setting),
 * 'stalled' (on, but no finished run for over a day) or '' when they are
 * sent. A job switched on a moment ago has its day. One that neither ran nor
 * was switched on by the setting is judged by the oldest mail that waits.
 * Pure.
 *
 * @param bool     $on        email_campaign_job_enabled()
 * @param int|null $last_run  0 for none, null when runs are not recorded
 * @param int      $on_at     when the setting was switched on, 0 unknown
 * @param int      $oldest    start time of the oldest waiting mail, 0 none
 * @param int      $now
 * @return string
 */
function pg_automatic_mail_wait_state($on, $last_run, $on_at, $oldest, $now)
{
    if (!$on) {
        return 'off';
    }

    if ($last_run === null) {
        return '';
    }

    $since = max((int) $last_run, (int) $on_at);

    if ($since <= 0) {
        $since = (int) $oldest;
    }

    return (($since > 0) && ((int) $now - $since > PG_AUTOMATIC_MAIL_STALLED_SECONDS)) ? 'stalled' : '';
}

/**
 * The start time before which a mail is late: PG_CAMPAIGN_LATE_SECONDS, as
 * for a bulk campaign. The column holds the site's local time. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_automatic_mail_late_before($now)
{
    return date('Y-m-d H:i:s', (int) $now - PG_CAMPAIGN_LATE_SECONDS);
}

/**
 * The WHERE of the automatic e-mails that are due and still have somebody to
 * reach. One scheduled for later does not wait. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_automatic_mail_waiting_sql($now)
{
    return "(email_campaigns.type = 'automatic')
        AND (email_campaigns.status = 'ready')
        AND (email_campaigns.start_time <= '" . date('Y-m-d H:i:s', (int) $now) . "')
        AND EXISTS (
            SELECT 1 FROM email_recipients
            WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND (email_recipients.complete = '0'))";
}

/**
 * The WHERE of the late ones among them. A mail with no start time (the
 * 1000-01-01 marker) is never late, as pg_campaign_too_late() has it. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_automatic_mail_late_sql($now)
{
    return "(email_campaigns.start_time < '" . pg_automatic_mail_late_before($now) . "')
        AND (email_campaigns.start_time > '1970-01-02 00:00:00')";
}

/**
 * The one statement that pauses the late automatic e-mails. Its conditions
 * are read as it runs, so one sent or cancelled meanwhile is left. Pure.
 *
 * @param int $now
 * @param int $user_id
 * @return string
 */
function pg_automatic_mail_pause_sql($now, $user_id = 0)
{
    return "UPDATE email_campaigns
        SET
            status = 'paused',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = '" . (int) $now . "'
        WHERE " . pg_automatic_mail_waiting_sql($now) . "
        AND " . pg_automatic_mail_late_sql($now);
}

/**
 * How many automatic e-mails wait, from when the oldest is, and how many are
 * late.
 *
 * @param int $now
 * @return array count, oldest (0 when unknown), late
 */
function pg_automatic_mail_waiting($now)
{
    $row = db_item(
        "SELECT
            COUNT(*) AS waiting,
            MIN(IF(email_campaigns.start_time > '1970-01-02 00:00:00', email_campaigns.start_time, NULL)) AS oldest,
            SUM(" . pg_automatic_mail_late_sql($now) . ") AS late
        FROM email_campaigns
        WHERE " . pg_automatic_mail_waiting_sql($now));

    return array(
        'count'  => (int) ($row['waiting'] ?? 0),
        'oldest' => pg_messages_campaign_start_time($row['oldest'] ?? ''),
        'late'   => (int) ($row['late'] ?? 0),
    );
}

/**
 * pg_automatic_mail_wait_state() for this site now. While the job waits for
 * maintenance to end it is not said to have stopped.
 *
 * @param int $now
 * @param int $oldest
 * @return string
 */
function pg_automatic_mail_state($now, $oldest)
{
    $on = email_campaign_job_enabled();

    if ($on && pg_cron_waits('email_campaign_job')) {
        return '';
    }

    $runs = pg_cron_health_last_runs();

    return pg_automatic_mail_wait_state(
        $on,
        ($runs === null) ? null : (int) ($runs['email_campaign_job'] ?? 0),
        (int) pg_config_text(PG_AUTOMATIC_MAIL_ON_AT),
        $oldest,
        $now);
}

/**
 * Whether a save of E-mail sending switches the job on. Pure.
 *
 * @param bool  $was    whether it was on before the save
 * @param array $saved  what pg_mail_settings_save() saved
 * @return bool
 */
function pg_automatic_mail_switched_on($was, $saved)
{
    return !$was && (($saved['email_campaign_job'] ?? '') === 'true');
}

/**
 * Whether the person ticked that the late ones go too. Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_automatic_mail_send_late($post)
{
    return ($post['automatic_mail_send_late'] ?? '') === 'true';
}

/**
 * What switching the job on does beside the setting: the late automatic
 * e-mails are paused unless the person wants them sent, then the general job
 * gets the campaign job in its list, and the bell goes. A second run by the
 * site's own cron line is harmless: the job locks its recipients.
 *
 * @param bool $send_late
 * @param int  $now
 * @param int  $user_id
 * @return int|null how many were paused, null when they could not be
 */
function pg_automatic_mail_job_switched_on($send_late, $now, $user_id)
{
    $paused = 0;

    if (!$send_late) {
        $paused = (db_q(pg_automatic_mail_pause_sql($now, $user_id)) === false) ? null : (int) mysqli_affected_rows(db::$con);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_audits.php');

    pg_search_audits_switch('email_campaign_job', true);
    pg_config_text_save(PG_AUTOMATIC_MAIL_ON_AT, (string) (int) $now);
    pg_automatic_mail_bell_clear();

    return $paused;
}

/**
 * The line that says how many were paused at the switch, for the screen and
 * the Site Log.
 *
 * @param int $paused
 * @return string plain text
 */
function pg_automatic_mail_paused_text($paused)
{
    if ((int) $paused === 1) {
        return lang('1 automatic e-mail more than 24 hours late was paused, not sent. It is listed under Campaigns; set its Status to Scheduled to send it.');
    }

    return lang(array('string' => '{var:1} automatic e-mails more than 24 hours late were paused, not sent. They are listed under Campaigns; set the Status of one to Scheduled to send it.', 'vars' => array(pg_format_number((int) $paused, 0))));
}

/**
 * How many wait and from when: "214 automatic e-mails are waiting, the
 * oldest from 3 May." in the reader's language, the year only when it is
 * another one.
 *
 * @param int $count
 * @param int $oldest  0 when unknown
 * @param int $now
 * @return string plain text
 */
function pg_automatic_mail_wait_text($count, $oldest, $now)
{
    $date = ((int) $oldest > 0) ? pg_date_day_month((int) $oldest, date('Y', (int) $oldest) !== date('Y', (int) $now)) : '';

    if ((int) $count === 1) {
        return ($date === '')
            ? lang('1 automatic e-mail is waiting.')
            : lang(array('string' => '1 automatic e-mail is waiting, from {var:1}.', 'vars' => array($date)));
    }

    $number = pg_format_number((int) $count, 0);

    return ($date === '')
        ? lang(array('string' => '{var:1} automatic e-mails are waiting.', 'vars' => array($number)))
        : lang(array('string' => '{var:1} automatic e-mails are waiting, the oldest from {var:2}.', 'vars' => array($number, $date)));
}

/**
 * Why they wait and what to do, for System Status and the bell.
 *
 * @param string $state  'off' or 'stalled'
 * @return string plain text
 */
function pg_automatic_mail_reason($state)
{
    if ($state === 'stalled') {
        return lang('The e-mail campaign job is on but has not run for more than a day. Check the scheduled jobs.');
    }

    return lang(array('string' => 'Switch on "{var:1}" under E-mail sending to send them.', 'vars' => array(lang('Enable Email Campaign Job'))));
}

/**
 * The note under the job's switch while it is off and mails wait; '' when
 * none does.
 *
 * @param array $waiting  pg_automatic_mail_waiting()
 * @param int   $now
 * @return string
 */
function pg_automatic_mail_wait_note($waiting, $now)
{
    if ($waiting['count'] < 1) {
        return '';
    }

    $then = ($waiting['late'] > 0)
        ? lang('They are sent once this job is on; those more than 24 hours late are paused unless you choose to send them.')
        : lang('They are sent once this job is on.');

    return '<div class="alert theme-warning mt-3 mb-0 py-3 small" id="automatic_mail_wait_note">' . h(pg_automatic_mail_wait_text($waiting['count'], $waiting['oldest'], $now) . ' ' . $then) . '</div>';
}

/**
 * The question about the late ones, shown when the switch is turned on; ''
 * when none is late.
 *
 * @param array $waiting  pg_automatic_mail_waiting()
 * @return string
 */
function pg_automatic_mail_late_field($waiting)
{
    if ($waiting['late'] < 1) {
        return '';
    }

    $label = lang(array('string' => 'Send those more than 24 hours late too ({var:1})', 'vars' => array(pg_format_number($waiting['late'], 0))));

    return '
                                        <div class="row mt-3">
                                            <div class="col-12">
                                                <div class="form-field">
                                                    <div class="switch"><input type="checkbox" name="automatic_mail_send_late" id="automatic_mail_send_late" value="true" aria-describedby="automatic_mail_send_late_help"></div>
                                                    <label for="automatic_mail_send_late">' . h($label) . '</label>
                                                </div>
                                                <div class="form-text" id="automatic_mail_send_late_help">' . h(lang('Left off, they are paused when you save and stay listed under Campaigns.')) . '</div>
                                            </div>
                                        </div>';
}

/**
 * The names of the kinds of automatic e-mail, each once.
 *
 * @param string[] $actions  email_campaign_profiles.action
 * @return string[]
 */
function pg_automatic_mail_kind_names($actions)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

    $names = pg_profile_flow_action_names();
    $kinds = array();

    foreach ((array) $actions as $action) {
        $kinds[(string) $action] = $names[(string) $action] ?? (string) $action;
    }

    return array_values($kinds);
}

/**
 * System Status's sentence.
 *
 * @param string   $state
 * @param string[] $kinds
 * @return string plain text
 */
function pg_automatic_mail_status_text($state, $kinds)
{
    return lang(array('string' => 'These automatic e-mails are switched on, but nothing sends them: {var:1}.', 'vars' => array(implode(', ', $kinds))))
        . ' ' . pg_automatic_mail_reason($state);
}

/**
 * What System Status shows while an automatic e-mail profile is on and
 * nothing sends its mails; null otherwise.
 *
 * @param int $now
 * @return array|null state, kinds
 */
function pg_automatic_mail_status($now)
{
    $actions = db_values("SELECT DISTINCT action FROM email_campaign_profiles WHERE (enabled = '1') AND (action != '') ORDER BY action");

    if (!$actions) {
        return null;
    }

    $state = pg_automatic_mail_state($now, email_campaign_job_enabled() ? pg_automatic_mail_waiting($now)['oldest'] : 0);

    return ($state === '') ? null : array('state' => $state, 'kinds' => pg_automatic_mail_kind_names($actions));
}

/**
 * What the general job does with the bell on this tick, and the marker it
 * leaves. One bell a state, never one a mail: a rung one only has its number
 * changed, also when a manager removed it. Pure.
 *
 * @param string $marker  "state:first seen:rung", '' for none
 * @param string $state   pg_automatic_mail_wait_state()
 * @param int    $count   how many wait
 * @param int    $now
 * @return array do ('none', 'mark', 'ring', 'count', 'clear'), marker
 */
function pg_automatic_mail_bell_step($marker, $state, $count, $now)
{
    if (((string) $state === '') || ((int) $count < 1)) {
        return array('do' => ((string) $marker === '') ? 'none' : 'clear', 'marker' => '');
    }

    $parts = explode(':', (string) $marker) + array('', '0', '0');

    if ($parts[0] !== $state) {
        $ring = ($state === 'off');

        return array('do' => $ring ? 'ring' : 'mark', 'marker' => $state . ':' . (int) $now . ':' . ($ring ? '1' : '0'));
    }

    if ($parts[2] === '1') {
        return array('do' => 'count', 'marker' => (string) $marker);
    }

    if ((int) $now - (int) $parts[1] < PG_AUTOMATIC_MAIL_BELL_AFTER) {
        return array('do' => 'none', 'marker' => (string) $marker);
    }

    return array('do' => 'ring', 'marker' => $state . ':' . (int) $parts[1] . ':1');
}

/**
 * The bell line's order_total. Pure.
 *
 * @param string $state
 * @param int    $count
 * @param int    $oldest
 * @return string
 */
function pg_automatic_mail_bell_value($state, $count, $oldest)
{
    return implode(':', array('auto', (string) $state, (int) $count, (int) $oldest));
}

/**
 * The bell line in the reader's language.
 *
 * @param string[] $parts  order_total cut at its colons
 * @return array title, description, url: plain text
 */
function pg_automatic_mail_bell_display($parts)
{
    $parts += array('auto', 'off', 0, 0);
    $count = (int) $parts[2];
    $oldest = (int) $parts[3];

    $title = ($count === 1)
        ? lang('1 automatic e-mail is waiting; nothing sends it')
        : lang(array('string' => '{var:1} automatic e-mails are waiting; nothing sends them', 'vars' => array(pg_format_number($count, 0))));

    $since = ($oldest > 0)
        ? lang(array('string' => 'Oldest: {var:1}.', 'vars' => array(pg_date_day_month($oldest, date('Y', $oldest) !== date('Y'))))) . ' '
        : '';

    return array(
        'title'       => $title,
        'description' => $since . pg_automatic_mail_reason((string) $parts[1]),
        'url'         => pg_settings_link('mail_sending', 'pgset-mail-campaign'),
    );
}

/**
 * Removes the bell line and its marker: the job ran, was switched on, or
 * nothing waits any more.
 *
 * @return void
 */
function pg_automatic_mail_bell_clear()
{
    if (pg_config_text(PG_AUTOMATIC_MAIL_BELL) === '') {
        return;
    }

    pg_config_text_save(PG_AUTOMATIC_MAIL_BELL, '');
    pg_campaign_held_bell_clear('auto', 0);
}

/**
 * The general job's look at the waiting automatic e-mails
 * (pg_automatic_mail_bell_step()). The marker is claimed before the bell
 * rings, so of two runs one rings.
 *
 * @param int $now
 * @return void
 */
function pg_automatic_mail_bell_run($now)
{
    // During maintenance nothing is sent on purpose: the bell stays as it is.
    if (pg_cron_waits('email_campaign_job') || !pg_schema_has('config_text')) {
        return;
    }

    $marker = pg_config_text(PG_AUTOMATIC_MAIL_BELL);
    $waiting = pg_automatic_mail_waiting($now);
    $state = pg_automatic_mail_state($now, $waiting['oldest']);
    $step = pg_automatic_mail_bell_step($marker, $state, $waiting['count'], $now);

    if ($step['do'] === 'none') {
        return;
    }

    if ($step['do'] === 'clear') {
        pg_automatic_mail_bell_clear();
        return;
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    $value = pg_automatic_mail_bell_value($state, $waiting['count'], $waiting['oldest']);

    if ($step['do'] === 'count') {
        db_q("UPDATE notifications SET order_total = ? WHERE (action = 'campaign_held') AND (reference_id = '0') AND (order_total LIKE 'auto:%') AND (order_total != ?)", array($value, $value));
        return;
    }

    if (!pg_config_text_claim(PG_AUTOMATIC_MAIL_BELL, $marker, $step['marker'])) {
        return;
    }

    pg_campaign_held_bell_clear('auto', 0);

    if ($step['do'] === 'ring') {
        db_q("INSERT INTO notifications (action, type, title, order_total, target_user_id, reference_id, user, readed, timestamp)
            VALUES ('campaign_held', 'warning', '', ?, '0', '0', '', '0', UNIX_TIMESTAMP())", array($value));
    }
}
