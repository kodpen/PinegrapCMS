<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the screens say about how an e-mail campaign goes out. With the
 * campaign job on, a campaign that is ready goes out by itself; with it off,
 * only "Send Campaign" on Edit Campaign sends it. Which of the two holds is
 * email_campaign_job_enabled()'s answer: every caller passes it in, and no
 * text here asks the setting itself.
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

/**
 * The notice Edit Campaign opens with after New Campaign: the campaign is
 * stored paused.
 *
 * @param bool $by_itself email_campaign_job_enabled()
 * @return string plain text
 */
function pg_email_campaign_created_text($by_itself)
{
    return $by_itself
        ? lang('The campaign was created and nothing has been sent yet. It goes out by itself once Status is set to Scheduled and saved.')
        : lang('The campaign was created and nothing has been sent yet. To send it, set Status to Ready to Send, save, then press "Send Campaign" on this screen.');
}

/**
 * The line under Status on Edit Campaign.
 *
 * @param bool $by_itself email_campaign_job_enabled()
 * @param int  $start     the stored send time, 0 for none
 * @param int  $now
 * @return string plain text
 */
function pg_email_campaign_status_help($by_itself, $start, $now)
{
    if ($by_itself) {
        return lang('A saved campaign that is Scheduled goes out by itself: at its send time or, without one, with the next run of the scheduled task.');
    }

    $text = lang('A campaign that is Ready to Send does not go out by itself: save it, then press "Send Campaign" on this screen.');

    if ((int) $start > (int) $now) {
        $text .= ' ' . lang('Its send time is ignored while the e-mail campaign job is off.');
    }

    return $text;
}

/**
 * The notice after a campaign is saved. It is shown on the campaigns list,
 * so a campaign that waits for "Send Campaign" is linked.
 *
 * @param string $status    the status as saved
 * @param int    $id
 * @param int    $start     the send time as saved, 0 for none
 * @param int    $now
 * @param bool   $by_itself email_campaign_job_enabled()
 * @return string HTML
 */
function pg_email_campaign_saved_html($status, $id, $start, $now, $by_itself)
{
    $html = h(lang('The campaign has been saved.'));

    if ((string) $status !== 'ready') {
        return $html;
    }

    if (!$by_itself) {
        return $html . ' ' . h(lang('It has not been sent: it goes out only when "Send Campaign" is pressed on its screen.'))
            . ' <a href="edit_email_campaign.php?id=' . (int) $id . '">' . h(lang('Open the campaign')) . '</a>';
    }

    return $html . ' ' . h(((int) $start > (int) $now)
        ? lang('It goes out by itself at its send time.')
        : lang('It goes out by itself with the next run of the scheduled task.'));
}

/**
 * What the calendar adds to a campaign that waits for a person:
 * '' when there is nothing to press.
 *
 * @param string $status
 * @param bool   $by_itself email_campaign_job_enabled()
 * @return string plain text
 */
function pg_email_campaign_waits_text($status, $by_itself)
{
    return (((string) $status === 'ready') && !$by_itself) ? lang('Waits for "Send Campaign"') : '';
}

/**
 * The note above the campaign profiles while the job is off: the e-mail a
 * profile makes is a campaign too, and waits like one.
 *
 * @param bool  $by_itself email_campaign_job_enabled()
 * @param array $user      validate_user(); the setting is offered to role <= 2
 * @return string HTML, '' while the job is on
 */
function pg_email_campaign_profiles_wait_note($by_itself, $user)
{
    if ($by_itself) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');

    $may_set = ((int) $user['role'] <= 2);

    return pg_messages_note(
        lang('The e-mail campaign job is off, so an e-mail made by a campaign profile does not go out by itself. It waits in the Sends list until it is opened and "Send Campaign" is pressed.'),
        $may_set ? lang('E-mail sending') : '',
        $may_set ? pg_settings_link('mail_sending', 'pgset-mail-campaign') : ''
    );
}
