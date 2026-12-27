<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled campaign, by e-mail or by SMS, is sent with the right of the
 * person who scheduled it. Without that right it is held: paused, with the
 * reason kept in config_text, until a person sends it or schedules it again.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');

/**
 * Who scheduled a campaign: whoever saved it last, as every save of a ready
 * campaign puts its text and its time on the schedule again; its maker while
 * nobody has saved it since. Pure.
 *
 * @param array $campaign last_modified_user_id, created_user_id
 * @return int 0 when no person did
 */
function pg_email_campaign_scheduler_id($campaign)
{
    $last = (int) ($campaign['last_modified_user_id'] ?? 0);

    return ($last > 0) ? $last : max(0, (int) ($campaign['created_user_id'] ?? 0));
}

/**
 * A person as somebody who sends campaigns: their account and the campaign
 * right, which one right gives for e-mail and SMS.
 *
 * @param int $user_id
 * @return array|string|null the user, their rights as booleans; deleted,
 *                           disabled or no_right; null when it could not be
 *                           read
 */
function pg_campaign_sender($user_id)
{
    $user_id = (int) $user_id;
    $found = pg_email_campaign_pick_rows("SELECT user_id FROM user WHERE user_id = ?", array($user_id));

    if ($found === false) {
        return null;
    }

    if (!$found) {
        return 'deleted';
    }

    if (pg_user_id_is_disabled($user_id)) {
        return 'disabled';
    }

    $user = pg_load_user_row($user_id);

    if (!is_array($user)) {
        return null;
    }

    // The row holds 'yes' or 'no'; the rights are asked of booleans.
    $user['manage_emails'] = ($user['manage_emails'] === 'yes');

    return pg_user_email_access($user) ? $user : 'no_right';
}

/**
 * Why a role 3 user may not send a campaign: it is not their own, or they
 * may not use one of its contact groups.
 *
 * @param array       $user
 * @param array       $campaign created_user_id
 * @param array|false $groups   rows id, false when they could not be read
 * @return string|null '' when they may, no_right; null when it could not be read
 */
function pg_campaign_user_role_refusal($user, $campaign, $groups)
{
    if ((int) $campaign['created_user_id'] !== (int) $user['id']) {
        return 'no_right';
    }

    if ($groups === false) {
        return null;
    }

    foreach ($groups as $group) {
        if (!validate_contact_group_access($user, $group['id'])) {
            return 'no_right';
        }
    }

    return '';
}

/**
 * Why a person may not send a bulk campaign, asked as New Campaign and Edit
 * Campaign ask it: the campaign right, for a role 3 user their own campaigns
 * only, its contact groups, the page it was made of and the campaign whose
 * people it goes to. What has been deleted since asks nothing.
 *
 * @param int   $user_id
 * @param array $campaign id, created_user_id, page_id, action, action_item_id
 * @return string|null '' when they may, deleted or disabled (the account),
 *                     no_right; null when it could not be read
 */
function pg_email_campaign_sender_refusal($user_id, $campaign)
{
    $user = pg_campaign_sender($user_id);

    if (!is_array($user)) {
        return $user;
    }

    // A manager reaches every campaign, contact group and page.
    if ((int) $user['role'] < 3) {
        return '';
    }

    $refusal = pg_campaign_user_role_refusal($user, $campaign, pg_email_campaign_pick_groups((int) $campaign['id']));

    if ($refusal !== '') {
        return $refusal;
    }

    $pages = pg_email_campaign_pick_rows("SELECT page_folder FROM page WHERE page_id = ?", array((int) $campaign['page_id']));
    $source = pg_email_campaign_pick_rows("SELECT type, created_user_id FROM email_campaigns WHERE id = ?",
        array(pg_email_campaign_got_source($campaign['action'], $campaign['action_item_id'])));

    if (($pages === false) || ($source === false)) {
        return null;
    }

    if ($pages && !pg_comment_watcher_can_view($pages[0]['page_folder'], (int) $user_id, (int) $campaign['page_id'])) {
        return 'no_right';
    }

    // Whether it may be chosen still, whatever has become of its sending.
    return ($source && !pg_email_campaign_got_allowed(array('status' => 'complete') + $source[0], $user)) ? 'no_right' : '';
}

/**
 * pg_email_campaign_sender_refusal() for an SMS campaign, which has contact
 * groups alone.
 *
 * @param int   $user_id
 * @param array $campaign id, created_user_id (the created_by column)
 * @return string|null as pg_email_campaign_sender_refusal()
 */
function pg_sms_campaign_sender_refusal($user_id, $campaign)
{
    $user = pg_campaign_sender($user_id);

    if (!is_array($user)) {
        return $user;
    }

    if ((int) $user['role'] < 3) {
        return '';
    }

    return pg_campaign_user_role_refusal($user, $campaign, pg_email_campaign_pick_rows(
        "SELECT DISTINCT contact_groups.id
        FROM contact_groups_sms_campaigns_xref
        INNER JOIN contact_groups ON contact_groups.id = contact_groups_sms_campaigns_xref.contact_group_id
        WHERE contact_groups_sms_campaigns_xref.sms_campaign_id = ?",
        array((int) $campaign['id'])));
}

/**
 * Holds the bulk campaigns that are due and whose scheduler may not send
 * them (pg_email_campaign_sender_refusal()). Asked by the campaign job at
 * each run, so the rest of a campaign sent in part is held as well.
 *
 * @param string $log_user
 * @return bool false when a right could not be read or a campaign could not
 *              be held: the run sends nothing then
 */
function pg_email_campaigns_hold_without_right($log_user)
{
    return pg_campaigns_hold_refused('email', pg_email_campaign_pick_rows(
        "SELECT id, subject, created_user_id, last_modified_user_id, page_id, action, action_item_id
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (type = 'manual')
            AND (start_time <= NOW())
            AND EXISTS (SELECT 1 FROM email_recipients WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND (email_recipients.complete = '0'))
        ORDER BY id"), $log_user);
}

/**
 * Holds the SMS campaigns that are due and whose scheduler may not send them
 * (pg_sms_campaign_sender_refusal()). Asked by the general job before it
 * queues any.
 *
 * @param int    $now
 * @param string $log_user
 * @return bool as pg_email_campaigns_hold_without_right()
 */
function pg_sms_campaigns_hold_without_right($now, $log_user)
{
    return pg_campaigns_hold_refused('sms', pg_email_campaign_pick_rows(
        "SELECT id, name AS subject, created_by AS created_user_id, updated_by AS last_modified_user_id
        FROM sms_campaigns
        WHERE (status = 'ready') AND (start_at <= ?)
        ORDER BY id",
        array((int) $now)), $log_user);
}

/**
 * Holds those of the due campaigns whose scheduler may not send them, each
 * with one bell and one Site Log line. The change of status is conditional:
 * of two runs one tells it. A campaign no person scheduled is not asked.
 *
 * @param string      $channel   'email' or 'sms'
 * @param array|false $campaigns rows id, subject, created_user_id,
 *                               last_modified_user_id and what the channel's
 *                               refusal asks; false when they could not be read
 * @param string      $log_user
 * @return bool false when something could not be read or written
 */
function pg_campaigns_hold_refused($channel, $campaigns, $log_user)
{
    if ($campaigns === false) {
        return false;
    }

    $sms = ($channel === 'sms');

    foreach ($campaigns as $campaign) {
        $id = (int) $campaign['id'];
        $scheduler = pg_email_campaign_scheduler_id($campaign);
        $reason = '';

        if ($scheduler > 0) {
            $reason = $sms ? pg_sms_campaign_sender_refusal($scheduler, $campaign) : pg_email_campaign_sender_refusal($scheduler, $campaign);
        }

        if ($reason === null) {
            return false;
        }

        if ($reason === '') {
            continue;
        }

        // Not one somebody else has scheduled meanwhile.
        $changed = pg_email_campaign_right_write($sms
            ? "UPDATE sms_campaigns SET status = 'paused' WHERE (id = ?) AND (status = 'ready') AND (updated_by = ?)"
            : "UPDATE email_campaigns SET status = 'paused' WHERE (id = ?) AND (status = 'ready') AND (last_modified_user_id = ?)",
            array($id, (int) $campaign['last_modified_user_id']));

        if ($changed < 0) {
            return false;
        }

        if ($changed === 0) {
            continue;
        }

        pg_config_text_save(pg_campaign_held_name($channel, $id), $reason);
        pg_campaign_held_tell($channel, $id, (string) $campaign['subject'], (int) $campaign['created_user_id'], 0,
            $sms ? pg_sms_campaign_hold_counts($id) : pg_email_campaign_hold_counts($id), $log_user, $reason, $scheduler);
    }

    return true;
}

/**
 * Runs an UPDATE.
 *
 * @param string $sql
 * @param array  $params
 * @return int rows changed, -1 when it failed
 */
function pg_email_campaign_right_write($sql, array $params)
{
    return (db_q($sql, $params) === false) ? -1 : max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * The config_text name that keeps why a campaign is held. The channels number
 * their campaigns apart, so each has names of its own. Pure.
 *
 * @param string $channel 'email' or 'sms'
 * @param int    $campaign_id
 * @return string
 */
function pg_campaign_held_name($channel, $campaign_id)
{
    return (($channel === 'sms') ? 'sms_campaign_held_' : 'campaign_held_') . (int) $campaign_id;
}

/**
 * Why a campaign is held for its scheduler's right, '' when it is not. Only
 * a paused campaign is held.
 *
 * @param string $channel
 * @param int    $campaign_id
 * @param string $status
 * @return string deleted, disabled, no_right or ''
 */
function pg_campaign_held_reason($channel, $campaign_id, $status)
{
    $reason = ((string) $status === 'paused') ? (string) pg_config_text(pg_campaign_held_name($channel, $campaign_id)) : '';

    return in_array($reason, array('deleted', 'disabled', 'no_right'), true) ? $reason : '';
}

/**
 * pg_campaign_held_reason() of an e-mail campaign.
 *
 * @param int    $campaign_id
 * @param string $status
 * @return string
 */
function pg_email_campaign_held_reason($campaign_id, $status)
{
    return pg_campaign_held_reason('email', $campaign_id, $status);
}

/**
 * A held campaign was answered: its bell lines and its reason go.
 *
 * @param string $channel
 * @param int    $campaign_id
 * @return void
 */
function pg_campaign_held_clear($channel, $campaign_id)
{
    $name = pg_campaign_held_name($channel, $campaign_id);
    pg_campaign_held_bell_clear($channel, (int) $campaign_id);

    if (pg_config_text($name) !== '') {
        pg_config_text_save($name, '');
    }
}

/**
 * pg_campaign_held_clear() of an e-mail campaign.
 *
 * @param int $campaign_id
 * @return void
 */
function pg_email_campaign_held_clear($campaign_id)
{
    pg_campaign_held_clear('email', $campaign_id);
}

/**
 * Removes the reasons of campaigns that are no longer paused or are gone:
 * one deleted from a list, say. Asked by the job that sends the channel.
 *
 * @param string $channel
 * @return void
 */
function pg_campaign_held_reasons_prune($channel)
{
    $prefix = substr(pg_campaign_held_name($channel, 0), 0, -1);

    foreach ((array) pg_email_campaign_pick_rows("SELECT name FROM config_text WHERE name LIKE ? ESCAPE '!'", array(str_replace('_', '!_', $prefix) . '%')) as $row) {
        $id = (int) substr((string) ($row['name'] ?? ''), strlen($prefix));
        $campaign = pg_email_campaign_pick_rows(($channel === 'sms') ? "SELECT status FROM sms_campaigns WHERE id = ?" : "SELECT status FROM email_campaigns WHERE id = ?", array($id));

        if (is_array($campaign) && (!$campaign || ($campaign[0]['status'] !== 'paused'))) {
            pg_config_text_save(pg_campaign_held_name($channel, $id), '');
        }
    }
}

/**
 * Why a campaign is held, in words.
 *
 * @param string $reason
 * @return string plain text
 */
function pg_email_campaign_held_text($reason)
{
    if ($reason === 'deleted') {
        return lang('The account of the person who scheduled it has been deleted.');
    }

    if ($reason === 'disabled') {
        return lang('The account of the person who scheduled it is disabled.');
    }

    return lang('The person who scheduled it no longer has the right to send it.');
}

/**
 * The status cell of a held campaign on the campaigns list: the reason short,
 * as the column cuts a long line, and whole in its title.
 *
 * @param string $reason
 * @return string HTML
 */
function pg_email_campaign_held_cell($reason)
{
    $short = array(
        'deleted'  => lang('Scheduler\'s account deleted'),
        'disabled' => lang('Scheduler\'s account disabled'),
    );

    return h(lang('On hold')) . '<div class="pg-text-meta" title="' . h(pg_email_campaign_held_text($reason)) . '">'
        . h($short[$reason] ?? lang('Scheduler may not send it')) . '</div>';
}

/**
 * What somebody who may not send a campaign is told when they try.
 *
 * @param string $channel 'email' or 'sms', which has no page
 * @return string plain text
 */
function pg_email_campaign_sender_refused_text($channel = 'email')
{
    return ($channel === 'sms')
        ? lang('You do not have the right to send this campaign. Somebody who may use its contact groups has to send it.')
        : lang('You do not have the right to send this campaign. Somebody who may use its contact groups and its page has to send it.');
}

/**
 * What the person who has just saved a scheduled campaign they may not send
 * is told, so that they do not learn it at its send time. Pure.
 *
 * @param string|null $refusal   the channel's sender refusal of that person
 * @param string      $status    the status as saved
 * @param string      $channel
 * @param bool        $by_itself whether it goes out by itself: one sent from
 *                               the Send Campaign window is refused there
 * @return string plain text, '' when there is nothing to say
 */
function pg_campaign_save_refused_text($refusal, $status, $channel = 'email', $by_itself = true)
{
    if (((string) $refusal === '') || ((string) $status !== 'ready')) {
        return '';
    }

    return ($by_itself ? lang('This campaign will not be sent at its send time: it will be put on hold.') . ' ' : '')
        . pg_email_campaign_sender_refused_text($channel);
}
