<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled campaign is sent with the right of the person who scheduled
 * it. Without that right it is held: paused, with the reason kept in
 * config_text, until a person sends it or schedules it again.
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

    if (!pg_user_email_access($user)) {
        return 'no_right';
    }

    // A manager reaches every campaign, contact group and page.
    if ((int) $user['role'] < 3) {
        return '';
    }

    if ((int) $campaign['created_user_id'] !== $user_id) {
        return 'no_right';
    }

    $groups = pg_email_campaign_pick_groups((int) $campaign['id']);
    $pages = pg_email_campaign_pick_rows("SELECT page_folder FROM page WHERE page_id = ?", array((int) $campaign['page_id']));
    $source = pg_email_campaign_pick_rows("SELECT type, created_user_id FROM email_campaigns WHERE id = ?",
        array(pg_email_campaign_got_source($campaign['action'], $campaign['action_item_id'])));

    if (($groups === false) || ($pages === false) || ($source === false)) {
        return null;
    }

    foreach ($groups as $group) {
        if (!validate_contact_group_access($user, $group['id'])) {
            return 'no_right';
        }
    }

    if ($pages && !pg_comment_watcher_can_view($pages[0]['page_folder'], $user_id)) {
        return 'no_right';
    }

    // Whether it may be chosen still, whatever has become of its sending.
    return ($source && !pg_email_campaign_got_allowed(array('status' => 'complete') + $source[0], $user)) ? 'no_right' : '';
}

/**
 * Holds the bulk campaigns that are due and whose scheduler may not send
 * them (pg_email_campaign_sender_refusal()), each with one bell and one Site
 * Log line. Asked by the campaign job at each run, so the rest of a campaign
 * sent in part is held as well. The change of status is conditional: of two
 * runs one tells it. A campaign no person scheduled is not asked.
 *
 * @param string $log_user
 * @return bool false when a right could not be read or a campaign could not
 *              be held: the run sends nothing then
 */
function pg_email_campaigns_hold_without_right($log_user)
{
    $campaigns = pg_email_campaign_pick_rows(
        "SELECT id, subject, created_user_id, last_modified_user_id, page_id, action, action_item_id
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (type = 'manual')
            AND (start_time <= NOW())
            AND EXISTS (SELECT 1 FROM email_recipients WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND (email_recipients.complete = '0'))
        ORDER BY id");

    if ($campaigns === false) {
        return false;
    }

    foreach ($campaigns as $campaign) {
        $scheduler = pg_email_campaign_scheduler_id($campaign);
        $reason = ($scheduler > 0) ? pg_email_campaign_sender_refusal($scheduler, $campaign) : '';

        if ($reason === null) {
            return false;
        }

        if ($reason === '') {
            continue;
        }

        // Not one somebody else has scheduled meanwhile.
        $changed = pg_email_campaign_right_write(
            "UPDATE email_campaigns SET status = 'paused' WHERE (id = ?) AND (status = 'ready') AND (last_modified_user_id = ?)",
            array((int) $campaign['id'], (int) $campaign['last_modified_user_id']));

        if ($changed < 0) {
            return false;
        }

        if ($changed === 0) {
            continue;
        }

        pg_config_text_save(pg_email_campaign_held_name($campaign['id']), $reason);
        pg_campaign_held_tell('email', (int) $campaign['id'], (string) $campaign['subject'], (int) $campaign['created_user_id'], 0,
            pg_email_campaign_hold_counts($campaign['id']), $log_user, $reason, $scheduler);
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
 * The config_text name that keeps why a campaign is held. Pure.
 *
 * @param int $campaign_id
 * @return string
 */
function pg_email_campaign_held_name($campaign_id)
{
    return 'campaign_held_' . (int) $campaign_id;
}

/**
 * Why a campaign is held for its scheduler's right, '' when it is not. Only
 * a paused campaign is held.
 *
 * @param int    $campaign_id
 * @param string $status
 * @return string deleted, disabled, no_right or ''
 */
function pg_email_campaign_held_reason($campaign_id, $status)
{
    $reason = ((string) $status === 'paused') ? (string) pg_config_text(pg_email_campaign_held_name($campaign_id)) : '';

    return in_array($reason, array('deleted', 'disabled', 'no_right'), true) ? $reason : '';
}

/**
 * A held campaign was answered: its bell lines and its reason go.
 *
 * @param int $campaign_id
 * @return void
 */
function pg_email_campaign_held_clear($campaign_id)
{
    pg_campaign_held_bell_clear('email', (int) $campaign_id);

    if (pg_config_text(pg_email_campaign_held_name($campaign_id)) !== '') {
        pg_config_text_save(pg_email_campaign_held_name($campaign_id), '');
    }
}

/**
 * Removes the reasons of campaigns that are no longer paused or are gone:
 * one deleted from a list, say. Asked by the campaign job.
 *
 * @return void
 */
function pg_email_campaign_held_reasons_prune()
{
    foreach ((array) pg_email_campaign_pick_rows("SELECT name FROM config_text WHERE name LIKE ? ESCAPE '!'", array('campaign!_held!_%')) as $row) {
        $id = (int) substr((string) ($row['name'] ?? ''), strlen('campaign_held_'));
        $campaign = pg_email_campaign_pick_rows("SELECT status FROM email_campaigns WHERE id = ?", array($id));

        if (is_array($campaign) && (!$campaign || ($campaign[0]['status'] !== 'paused'))) {
            pg_config_text_save(pg_email_campaign_held_name($id), '');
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
 * @return string plain text
 */
function pg_email_campaign_sender_refused_text()
{
    return lang('You do not have the right to send this campaign. Somebody who may use its contact groups and its page has to send it.');
}
