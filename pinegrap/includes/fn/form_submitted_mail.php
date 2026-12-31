<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The commercial "custom form submitted" mail of a form with double opt-in:
 * the sender's marketing e-mail is still off at the send, so the mail waits
 * for the press on the confirmation link (pg_fs_confirm()).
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
 * The forms whose mail a press may make, each with its newest submission that
 * counts. A link with a group is of every form that asks for that group; one
 * without is of a form whose quiz was not passed and whose e-mail question got
 * a yes. A submission counts when it was sent within the link's lifetime, is
 * complete, was not held back at the send, holds no "no" to the form's own
 * question, is not one staff typed in or asked the confirmation for and owes no
 * fee: an unpaid one's campaigns start at its payment, which is when a paid
 * one counts as sent. Pure.
 *
 * @param array $submissions pg_form_submitted_mail_submissions()
 * @param int   $group_id    the link's group, 0 for a link without one
 * @param int   $now
 * @return array form page id => when that submission was sent
 */
function pg_form_submitted_mail_due(array $submissions, $group_id, $now)
{
    $due = array();

    foreach ($submissions as $sent) {
        $own_link = ((int) $group_id > 0)
            ? ((int) $sent['group_id'] === (int) $group_id)
            : (((int) $sent['group_id'] > 0) && !$sent['quiz_passed'] && ($sent['answer'] === 'yes') && !$sent['group_left']);

        if (!$own_link || !$sent['double_opt_in'] || !$sent['complete'] || $sent['held'] || $sent['by_staff'] || !empty($sent['unpaid'])
            || ($sent['answer'] === 'no') || ((int) $sent['sent_at'] < ((int) $now - pg_fs_ttl()))) {
            continue;
        }

        $due[(int) $sent['page_id']] = max((int) $sent['sent_at'], $due[(int) $sent['page_id']] ?? 0);
    }

    return $due;
}

/**
 * The sender's own answer to a form's question about marketing e-mail, from
 * the stored answers.
 *
 * @param int $page_id
 * @param int $form_id
 * @return string yes, no, or '' when the form did not ask
 */
function pg_form_submitted_mail_answer($page_id, $form_id)
{
    $fields = (array) db_items(
        "SELECT id, type, multiple, contact_field, office_use_only FROM form_fields
        WHERE (page_id = '" . (int) $page_id . "') AND (contact_field = 'opt_in')
        ORDER BY sort_order");

    if (!$fields) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

    $ids = implode(', ', array_map('intval', array_column($fields, 'id')));
    $options = array();

    foreach ((array) db_items("SELECT form_field_id, COUNT(*) AS number FROM form_field_options WHERE form_field_id IN (" . $ids . ") GROUP BY form_field_id") as $row) {
        $options[(int) $row['form_field_id']] = (int) $row['number'];
    }

    $answers = pg_form_finish_answers($fields,
        (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE (form_id = '" . (int) $form_id . "') AND (form_field_id IN (" . $ids . ")) ORDER BY id"),
        pg_submitted_form_rule_hidden($page_id, $form_id), $options, false, false);

    if (!$answers['opt_in_asked']) {
        return '';
    }

    return ((int) $answers['columns']['opt_in'] === 1) ? 'yes' : 'no';
}

/**
 * A contact's submissions of the link's lifetime to forms with double opt-in,
 * as pg_form_submitted_mail_due() reads them.
 *
 * @param int $contact_id
 * @return array[]
 */
function pg_form_submitted_mail_submissions($contact_id)
{
    $contact_id = (int) $contact_id;
    $submissions = array();
    $fee = pg_form_payment_ready();
    // A record paid since counts from its payment.
    $counts_from = $fee ? 'GREATEST(forms.submitted_timestamp, forms.paid_at)' : 'forms.submitted_timestamp';

    foreach ((array) db_items(
        "SELECT " . $counts_from . " AS counts_from, " . ($fee ? '((forms.order_id > 0) AND (forms.paid_at = 0))' : '0') . " AS unpaid,
            forms.id, forms.page_id, forms.reference_code, forms.submitted_timestamp, forms.complete, forms.quiz_score,
            forms.ip_address, forms.user_id, user.user_contact,
            custom_form_pages.double_opt_in, custom_form_pages.contact_group_id, custom_form_pages.quiz, custom_form_pages.quiz_pass_percentage
        FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        LEFT JOIN user ON user.user_id = forms.user_id
        WHERE (forms.contact_id = '" . $contact_id . "')" . pg_contact_since_sql('forms', $contact_id) . "
            AND (" . $counts_from . " >= '" . (time() - pg_fs_ttl()) . "')
            AND (custom_form_pages.double_opt_in = 1)
            AND (custom_form_pages.contact_group_id > 0)
        ORDER BY counts_from DESC, forms.id DESC") as $row) {
        $id = (int) $row['id'];
        $kept = pg_audit_ready() ? (array) db_values(
            "SELECT action FROM audit_log
            WHERE (entity_type IN ('submitted_form', 'ticked_consent')) AND (entity_id = '" . $id . "')
                AND (((entity_type = 'submitted_form') AND (action = 'mail_held') AND (label = '" . e($row['reference_code']) . "'))
                    OR ((entity_type = 'ticked_consent') AND (action = 'ask_by_mail') AND (created_at >= '" . (int) $row['submitted_timestamp'] . "')))") : array();

        $submissions[] = array(
            'page_id'       => (int) $row['page_id'],
            'sent_at'       => (int) $row['counts_from'],
            'unpaid'        => ((int) $row['unpaid'] === 1),
            'complete'      => ((int) $row['complete'] === 1),
            'double_opt_in' => ((int) $row['double_opt_in'] === 1),
            'group_id'      => (int) $row['contact_group_id'],
            'group_left'    => pg_fs_group_opt_in($contact_id, (int) $row['contact_group_id']) === '0',
            'quiz_passed'   => pg_cf_quiz_passed((int) $row['quiz_score'], ((int) $row['quiz'] === 1) ? (int) $row['quiz_pass_percentage'] : 0),
            'held'          => in_array('mail_held', $kept, true),
            // A record typed in for somebody else keeps no address of a sender.
            'by_staff'      => in_array('ask_by_mail', $kept, true)
                || (((int) $row['ip_address'] === 0) && ((int) $row['user_id'] > 0) && ((int) $row['user_contact'] !== $contact_id)),
            'answer'        => pg_form_submitted_mail_answer($row['page_id'], $id),
        );
    }

    return $submissions;
}

/**
 * Whether a profile made a campaign to an address since a moment.
 *
 * @param int    $profile_id
 * @param string $email
 * @param int    $since Unix time
 * @return bool
 */
function pg_form_submitted_mail_made($profile_id, $email, $since)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM email_campaigns
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
        WHERE (email_campaigns.email_campaign_profile_id = '" . (int) $profile_id . "')
            AND (email_campaigns.created_timestamp >= '" . (int) $since . "')
            AND " . pg_email_address_sql('email_recipients.email_address', $email)) > 0;
}

/**
 * Makes the commercial "custom form submitted" mails of the forms a pressed
 * link is of. A profile that made its mail to the address since the
 * submission, at the send or at a press, makes none; two presses at once wait
 * for each other. The profile's delay counts from now.
 *
 * @param int $contact_id
 * @param int $group_id the link's group, 0 for a link without one
 * @return void
 */
function pg_form_submitted_mail_make_up($contact_id, $group_id)
{
    $contact_id = (int) $contact_id;
    $email = pg_fs_contact_email($contact_id);
    $profiles = ($email === '') ? array() : (array) db_items(
        "SELECT id, action_item_id FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'custom_form_submitted') AND (purpose = 'commercial')");
    $due = $profiles ? pg_form_submitted_mail_due(pg_form_submitted_mail_submissions($contact_id), $group_id, time()) : array();

    if (!$due) {
        return;
    }

    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_form_mail_', MD5(CONCAT(DATABASE(), '|" . $contact_id . "')))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") !== 1) {
        return;
    }

    foreach ($profiles as $profile) {
        $page_id = (int) $profile['action_item_id'];

        if (isset($due[$page_id]) && !pg_form_submitted_mail_made($profile['id'], $email, $due[$page_id])) {
            create_auto_email_campaigns(array(
                'action'         => 'custom_form_submitted',
                'action_item_id' => $page_id,
                'contact_id'     => $contact_id,
                'purpose'        => 'commercial',
                'profile_id'     => (int) $profile['id']));
        }
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");
}

/**
 * Leaves pg_form_submitted_mail_make_up() to the end of the request, when the
 * press has its answer: a mail that takes long or fails changes nothing on
 * the person's screen.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return void
 */
function pg_form_submitted_mail_later($contact_id, $group_id)
{
    register_shutdown_function(function () use ($contact_id, $group_id) {
        // Drops whatever an error page would print, also when it ends the request.
        ob_start(function () {
            return '';
        });

        try {
            pg_form_submitted_mail_make_up($contact_id, $group_id);
        } catch (Throwable $error) {
            error_log('Pinegrap: the form mail of a confirmed subscription failed: ' . $error->getMessage());
        }

        ob_end_clean();
    });
}
