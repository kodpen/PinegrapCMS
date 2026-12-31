<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The commercial "joined a contact group" mail of an account or a membership
 * that a form with double opt-in gave: the contact joins the group at the
 * send, while its marketing e-mail is still off, so the mail waits for the
 * press on the confirmation link (pg_fs_confirm()).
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
 * The groups a contact joined through the form its confirmation link is of,
 * at the send or at the payment: the registration group when the form opened
 * the account, the membership group when it made the member. Only a form sent
 * or paid within the link's lifetime counts.
 *
 * @param int $contact_id
 * @param int $group_id  the link's group, 0 for a link without one
 * @return int[] in the order their mail is made up for
 */
function pg_form_join_mail_groups($contact_id, $group_id)
{
    $since = time() - pg_fs_ttl();
    $from = "FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id";
    $where = "WHERE (forms.contact_id = '" . (int) $contact_id . "')" . pg_contact_since_sql('forms', $contact_id) . "
            AND (custom_form_pages.double_opt_in = 1)"
            . (((int) $group_id > 0) ? " AND (custom_form_pages.contact_group_id = '" . (int) $group_id . "')" : '') . "
            AND ((forms.submitted_timestamp >= '" . $since . "')" . (pg_form_payment_ready() ? " OR (forms.paid_at >= '" . $since . "')" : '') . ")";
    $groups = array();

    if ((int) REGISTRATION_CONTACT_GROUP_ID && pg_schema_has('user', 'user_created') && ((int) db_value(
        "SELECT COUNT(*) " . $from . "
        INNER JOIN user ON user.user_id = forms.user_id
        " . $where . " AND (custom_form_pages.auto_registration = 1) AND (user.user_created >= forms.submitted_timestamp)") > 0)) {
        $groups[] = (int) REGISTRATION_CONTACT_GROUP_ID;
    }

    if ((int) MEMBERSHIP_CONTACT_GROUP_ID && ((int) db_value(
        "SELECT COUNT(*) " . $from . "
        INNER JOIN contacts ON contacts.id = forms.contact_id
        " . $where . " AND (custom_form_pages.membership = 1) AND (contacts.member_id = forms.reference_code)") > 0)) {
        $groups[] = (int) MEMBERSHIP_CONTACT_GROUP_ID;
    }

    return array_values(array_unique($groups));
}

/**
 * Whether a "joined a contact group" mail of a group was made for a contact.
 *
 * @param int  $contact_id
 * @param int  $group_id
 * @param bool $commercial only the commercial ones
 * @return bool
 */
function pg_form_join_mail_made($contact_id, $group_id, $commercial)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM email_recipients
        INNER JOIN email_campaigns ON email_campaigns.id = email_recipients.email_campaign_id
        WHERE (email_recipients.contact_id = '" . (int) $contact_id . "')
            AND (email_campaigns.action = 'contact_group_joined')
            AND (email_campaigns.action_item_id = '" . (int) $group_id . "')"
            . ($commercial ? " AND (email_campaigns.purpose = 'commercial')" : '')) > 0;
}

/**
 * Makes the commercial "joined a contact group" mail that was left out at the
 * send, once the press has switched the contact's marketing e-mail on. One
 * press brings the mail of one group: none when joining the link's own group
 * just brought one, and none that was made before. The join itself is not
 * announced again: webhooks, flows and transactional mails heard it at the
 * send.
 *
 * @param int  $contact_id
 * @param int  $group_id the link's group, 0 for a link without one
 * @param bool $joined   the press put the contact into that group
 * @return int the group whose mail was made, 0 for none
 */
function pg_form_join_mail_make_up($contact_id, $group_id, $joined)
{
    if ($joined && pg_form_join_mail_made($contact_id, $group_id, false)) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_group_joined_once.php');

    foreach (pg_form_join_mail_groups($contact_id, $group_id) as $given_id) {
        $member = (int) db_value("SELECT COUNT(*) FROM contacts_contact_groups_xref WHERE (contact_id = '" . (int) $contact_id . "') AND (contact_group_id = '" . $given_id . "')") > 0;

        if (!$member || pg_form_join_mail_made($contact_id, $given_id, true)) {
            continue;
        }

        $event = 'contact_group.members_changed';

        foreach (pg_contact_group_joined_campaign_calls($event, pg_contact_group_joins_once($event, array('id' => $given_id, 'added' => array((int) $contact_id)))) as $call) {
            create_auto_email_campaigns($call + array('purpose' => 'commercial'));
        }

        if (pg_form_join_mail_made($contact_id, $given_id, true)) {
            return $given_id;
        }
    }

    return 0;
}
