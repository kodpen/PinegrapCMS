<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require('init.php');

// The scheduler (CLI or the job.php dispatcher) has no session. A web request
// must come from a signed-in manager, the same gate the scheduled jobs
// settings sit behind; without it anybody could start the job from a browser.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    validate_area_access($user, 'manager');
}

// While maintenance mode holds, the expiry warnings wait (pg_cron_waits()):
// nothing is marked or recorded, and the first run after it warns the members.
pg_cron_wait_for_maintenance('membership_job');

// One run at a time, whoever starts it: a crontab line and a manager's
// request take the job's lock in cron_runs as the general job's dispatcher
// does (it has taken it already for a dispatched run, and releases it
// itself). A member is marked as warned only after the mail is sent, so two
// runs side by side read the same members and each mailed them the warning.
if (!defined('PG_CRON_DISPATCH')) {
    if (!pg_cron_claim('membership_job')) {
        exit();
    }

    register_shutdown_function('pg_cron_release', 'membership_job');
}

// A job also when a signed-in manager opens it: its contact lines name no one.
pg_audit_as_job(true);

// Read by the render path (a custom form's send_to); a run from cron has no
// request, so init.php defined none and the warning page stopped the job.
if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', defined('PATH') ? PATH : '/');
}

// get current date
$current_date = date('Y-m-d');

// if membership expiration warning e-mail is enabled and a page is selected, then send e-mail to members
if ((MEMBERSHIP_EXPIRATION_WARNING_EMAIL == true) && (MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID != 0)) {
    // check if page exists
    $query = "SELECT page_id FROM page WHERE page_id = ?";
    $result = db_q($query, array((string) MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID)) or pg_db_failed();
    $warning_page_exists = (mysqli_num_rows($result) > 0);

    // A page in the Recycle Bin counts as no page: deleting a page in the
    // panel keeps its row in the bin folder. No member is mailed or marked
    // as warned, so those still in the window are warned once it is restored.
    $warning_page_state = pg_membership_warning_page_state(
        MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID,
        $warning_page_exists,
        $warning_page_exists && pg_recycle_page_binned(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID));

    if ($warning_page_state === 'binned') {
        log_activity(lang('The membership expiration warning e-mail page is in the Recycle Bin, so no warning was sent.'), 'UNKNOWN');
    }

    // if page was found, then continue to send e-mail to members
    if ($warning_page_state === 'ok') {
        // get current year, month, and day
        $current_year = date('Y');
        $current_month = date('m');
        $current_day = date('d');
        
        // get maximum expiration date, because we only want to warn members who's expiration expires soon
        $maximum_expiration_time = mktime(0, 0, 0, $current_month, $current_day + MEMBERSHIP_EXPIRATION_WARNING_EMAIL_DAYS_BEFORE_EXPIRATION, $current_year);
        $maximum_expiration_date = date('Y-m-d', $maximum_expiration_time);
        
        // A member whose account was disabled is not written to.
        $warning_account_sql = pg_membership_warning_account_sql(pg_schema_has('user', 'user_disabled_at'));

        // Nor one whose subscription renews the membership by itself.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
        $warning_account_sql .= pg_access_ending_membership_renewed_sql(pg_subscriptions_ready());

        // get all members that should receive expiration warning e-mail
        $query =
            "SELECT
                id,
                email_address,
                expiration_date
            FROM contacts
            WHERE
                (member_id != '')
                AND (member_id IS NOT NULL)
                AND (expiration_date >= ?)
                AND (expiration_date <= ?)
                AND (expiration_date != warning_expiration_date)
                AND (email_address != '')
                AND (email_address IS NOT NULL)" . $warning_account_sql;
        $result = db_q($query, array((string) $current_date, (string) $maximum_expiration_date)) or pg_db_failed();
        
        $contacts = array();
        
        // loop through members in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $contacts[] = $row;
        }
        
        $sent_count = 0;

        // Address and expiration date of each warning this run sent. The body
        // names nobody, so two member contacts of one address with the same
        // date (a duplicate contact) would get the very same mail twice: the
        // second is marked as warned without a mail.
        $warned = array();

        // loop through members in order to send warning e-mail
        foreach ($contacts as $contact) {
            $warned_key = mb_strtolower(trim($contact['email_address'])) . '|' . $contact['expiration_date'];

            if (!isset($warned[$warned_key])) {
                require_once(dirname(__FILE__) . '/get_page_content.php');

                require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');
                pg_auto_campaign_renderer_language();

                require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

                // In the member's language: the page, the subject and its date.
                list($subject, $body) = pg_outside_mail_lang(array('contact_id' => $contact['id'], 'email' => $contact['email_address']), function () use ($contact) {
                    return array(
                        pg_tr_text(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_SUBJECT) . ' ' . prepare_form_data_for_output($contact['expiration_date'], 'date'),
                        pg_mail_page_body(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_SUBJECT, function () {
                            return pg_tr_email(get_page_content(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true)));
                        }));
                });

                // Not marked, so the member is warned once the page is mended.
                if ($body === null) {
                    continue;
                }

                // The site hears of a failed warning only when no later run can
                // send it: a passing failure is tried again on the next run.
                $sent = email(array(
                    'to' => $contact['email_address'],
                    'bcc' => MEMBERSHIP_EMAIL_ADDRESS,
                    'from_name' => ORGANIZATION_NAME,
                    'from_email_address' => EMAIL_ADDRESS,
                    'subject' => $subject,
                    'format' => 'html',
                    'body' => $body,
                    'notify_sender' => 'permanent'));

                // A warning that did not leave is not marked, so the next run
                // sends it while the expiration date is still ahead. One that
                // can never leave (a malformed address) is marked like a sent
                // one, or it would be tried and logged again every day.
                if (!$sent && !pg_mail_last_error_permanent()) {
                    continue;
                }

                if ($sent) {
                    $sent_count++;
                }

                // The mail server took its time. A database restarted
                // meanwhile must take the mark, or the next run mails the
                // member the same warning again.
                pg_db_guard_wait_back(120);

                $warned[$warned_key] = true;
            }

            // set expiration date for warning e-mail, so that warning e-mail is not sent again for this same expiration date
            $audit_before = pg_audit_fetch('contacts', (int) $contact['id']);
            $query = "UPDATE contacts SET warning_expiration_date = ? WHERE id = ?";
            $result = db_q($query, array((string) $contact['expiration_date'], (string) $contact['id'])) or pg_db_failed();
            pg_audit_record('update', 'contacts', (int) $contact['id'], $audit_before);
        }
        
        // A membership that ended while no run finished gets no warning: it
        // would announce a date already past. The Site Log says how many.
        // The job's completion marker is read, as its plain row is also
        // stamped for a run that did not reach its end.
        $membership_runs = pg_cron_last_runs();
        $missed_dates = pg_membership_warning_missed_dates((int) ($membership_runs['membership_job_done'] ?? 0), time());

        if ($missed_dates) {
            $missed_count = (int) db_value(
                "SELECT COUNT(*)
                FROM contacts
                WHERE
                    (member_id != '')
                    AND (member_id IS NOT NULL)
                    AND (expiration_date >= '" . e($missed_dates[0]) . "')
                    AND (expiration_date <= '" . e($missed_dates[1]) . "')
                    AND (expiration_date != warning_expiration_date)
                    AND (email_address != '')
                    AND (email_address IS NOT NULL)" . $warning_account_sql);

            if ($missed_count > 0) {
                log_activity(lang(array('string' => '{var:1} membership(s) ended while the membership job was not running, so no expiration warning was sent to their members.', 'vars' => array($missed_count))), 'UNKNOWN');
            }
        }

        // if membership job e-mailed at least 1 member, then log action
        if ($sent_count > 0) {
            log_activity(lang(array('string' => 'membership job sent expiration warning e-mail(s) to {var:1} member(s)', 'vars' => array($sent_count))), 'UNKNOWN');
        }
    }
}

// check if membership contact group exists
$query = "SELECT id FROM contact_groups WHERE id = ?";
$result = db_q($query, array((string) MEMBERSHIP_CONTACT_GROUP_ID)) or pg_db_failed();

// if membership contact group exists
if (mysqli_num_rows($result) > 0) {
    // A membership group filled by rules is changed by its rules alone
    // (core/audiences-doors.md): its rule rows stay, or the next recompute
    // would put back those its rule still selects and announce them as
    // joining again on every run.
    $membership_not_rule = pg_audience_ready() ? " AND (contacts_contact_groups_xref.source <> 'rule')" : '';

    // get contacts in membership contact group who's membership is not valid (e.g. membership expired), so they can be removed from group
    $query =
        "SELECT contacts_contact_groups_xref.contact_id AS id
        FROM contacts_contact_groups_xref
        LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id
        WHERE
            (contacts_contact_groups_xref.contact_group_id = '" . MEMBERSHIP_CONTACT_GROUP_ID . "')" . $membership_not_rule . "
            AND
            (
                (contacts.member_id = '')
                OR (contacts.member_id IS NULL)
                OR
                (
                    (contacts.expiration_date < ?)
                    AND (contacts.expiration_date != '0000-00-00')
                    AND (contacts.expiration_date IS NOT NULL)
                )
            )";
    $result = db_q($query, array((string) $current_date)) or pg_db_failed();

    $contacts = array();

    // loop through contacts in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $contacts[] = $row;
    }

    // loop through all contacts who's membership is not valid, so they can be removed from membership contact group
    foreach ($contacts as $contact) {
        $query =
            "DELETE FROM contacts_contact_groups_xref
            WHERE
                (contact_id = ?)
                AND (contact_group_id = '" . MEMBERSHIP_CONTACT_GROUP_ID . "')" . $membership_not_rule;
        $result = db_q($query, array((string) $contact['id'])) or pg_db_failed();
    }

    // if membership job removed at least one contact, then log action
    if (count($contacts) > 0) {
        log_activity(lang(array('string' => 'membership job removed {var:1} member(s) from membership contact group because membership was no longer valid (e.g. membership expired)', 'vars' => array(count($contacts)))), 'UNKNOWN');
    }
}

// Membership activations whose links are too old go.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');
pg_membership_activation_sweep();

// Scheduled-task health: record that this job finished. See pg_cron_ran().
pg_cron_ran('membership_job');

?>