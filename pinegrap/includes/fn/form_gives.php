<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a sent custom form gives: the offer's key code, the contact with its
 * answers, membership, consent, volunteer application and groups, and the
 * private folder. custom_form.php calls pg_form_gives() for a form sent in
 * one go, pg_form_finish() (includes/fn/form_finish.php) for one saved for
 * later that its sender finishes.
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
 * Everything a completed form of this sender gives, in the order the parts
 * need each other: an offer for new contacts is asked before the contact is
 * written. What a form with a fee gives, it gives when the payment is
 * recorded (pg_form_gives_paid()): until then the contact gets its answers.
 *
 * @param array $form    pg_form_contact_part()'s, with offer, offer_id,
 *                       offer_days, offer_eligibility, quiz_need, private,
 *                       private_folder_id, private_days,
 *                       private_start_page_id, fee_owed
 * @param array $sender  pg_form_contact_part()'s, with email
 * @param array $answers pg_form_contact_part()'s
 * @return array contact_id ('' for none), key_code ('' for none)
 */
function pg_form_gives(array $form, array $sender, array $answers)
{
    if (!empty($form['fee_owed'])) {
        return pg_form_gives_later($form, $sender, $answers);
    }

    $key_code = pg_form_offer_open($form, (string) $sender['email']) ? pg_form_give_key_code($form) : '';
    $contact_id = pg_form_contact_part($form, $sender, $answers);
    pg_form_give_private($form, $sender['user_id']);

    return array('contact_id' => $contact_id, 'key_code' => $key_code);
}

/**
 * A form whose fee is owed: the contact is written with its answers and its
 * consent, and what the form gives is kept for the payment.
 *
 * @param array $form    pg_form_gives()'s
 * @param array $sender
 * @param array $answers
 * @return array pg_form_gives()'s, without a key code
 */
function pg_form_gives_later(array $form, array $sender, array $answers)
{
    $wait = pg_form_gives_waiting($form, $sender, $answers,
        pg_form_offer_open($form, (string) $sender['email']),
        !empty($form['complete']) ? pg_volunteer_open_programme_ids($form['page_id']) : array());
    $contact_id = pg_form_contact_part(
        array('contact_group_id' => 0, 'double_opt_in' => 0, 'membership' => 0, 'volunteer_programmes' => array()) + $form,
        array('contact_groups' => array()) + $sender,
        $answers);

    if ($wait && $contact_id && !$sender['contact_id']) {
        $wait['new_contact'] = 1;
    }

    pg_form_gives_keep((int) $form['form_id'], (string) $form['reference_code'], $wait);

    return array('contact_id' => $contact_id, 'key_code' => '');
}

/**
 * What a form gives once its fee is paid, as it stands at the send: the quiz
 * rule and the offer's eligibility are decided by then. Pure.
 *
 * @param array $form    pg_form_gives()'s
 * @param array $sender
 * @param array $answers
 * @param bool  $offer   pg_form_offer_open()
 * @param array $programmes pg_volunteer_open_programme_ids() of a completed form
 * @return array empty when nothing waits
 */
function pg_form_gives_waiting(array $form, array $sender, array $answers, $offer, array $programmes)
{
    $member = ((int) $form['membership'] === 1) && ((int) $form['membership_days'] > 0) && !empty($sender['connect']);
    $folder = !empty($form['private']) ? (int) $form['private_folder_id'] : 0;
    $groups = array_filter(array_map('intval', (array) $sender['contact_groups']));
    $yes_alone = pg_fs_ask_yes_alone($form['double_opt_in'], $form['contact_group_id'], !empty($answers['opt_in_waits']), !empty($sender['address_over']), true);
    $wait = array_filter(array(
        'member_days'   => $member ? (int) $form['membership_days'] : 0,
        'member_page'   => $member ? (int) $form['membership_start_page_id'] : 0,
        'group'         => (int) $form['contact_group_id'],
        'more_groups'   => implode(',', $groups),
        'folder'        => $folder,
        'folder_days'   => $folder ? (int) $form['private_days'] : 0,
        'folder_page'   => $folder ? (int) $form['private_start_page_id'] : 0,
        'offer'         => $offer ? (int) $form['offer_id'] : 0,
        'offer_days'    => $offer ? (int) $form['offer_days'] : 0,
        'offer_new'     => ($offer && ($form['offer_eligibility'] === 'new_contacts')) ? 1 : 0,
        'volunteer'     => implode(',', array_map('intval', $programmes)),
        // Kept when nothing else waits: the link of a yes without a group.
        'yes_alone'     => $yes_alone ? 1 : 0,
    ));

    if (!$wait) {
        return array();
    }

    return $wait + array_filter(array(
        'double_opt_in' => (int) $form['double_opt_in'],
        'known_address' => !empty($sender['existing_user_found']) ? 1 : 0,
        'account'       => (int) ($sender['gives_account'] ?? 0),
        'someone_else'  => !empty($sender['for_someone_else']) ? 1 : 0,
        'own_contact'   => !empty($sender['own_contact']) ? 1 : 0,
        'opt_in_asked'  => !empty($answers['opt_in_asked']) ? 1 : 0,
        // Without a group it asks for a link of its own.
        'opt_in_waits'  => (!empty($answers['opt_in_waits']) && ($yes_alone || (int) $form['contact_group_id'])) ? 1 : 0,
    ));
}

/**
 * Whether the records have the column that keeps what waits for their payment.
 *
 * @return bool
 */
function pg_form_gives_ready()
{
    return pg_schema_has('forms', 'gives_waiting');
}

/**
 * Keeps what waits for a record's payment in forms.gives_waiting; nothing
 * waits is NULL. The one place that writes it.
 *
 * @param int    $form_id
 * @param string $reference_code named in the Site Log when it cannot be kept
 * @param array  $wait           pg_form_gives_waiting()
 * @return void
 */
function pg_form_gives_keep($form_id, $reference_code, array $wait)
{
    // A refusal of marketing e-mail after this moment is kept at the payment.
    $kept = $wait ? json_encode($wait + array('at' => time())) : null;
    $sql = ($kept === null)
        ? "UPDATE forms SET gives_waiting = NULL WHERE (id = ?) AND (gives_waiting IS NOT NULL)"
        : "UPDATE forms SET gives_waiting = ? WHERE id = ?";

    if (!(pg_form_gives_ready() && db_q($sql, ($kept === null) ? array((string) (int) $form_id) : array($kept, (string) (int) $form_id))) && $wait) {
        log_activity(pg_log_lang(array(
            'string' => 'What the submitted form {var:1} gives could not be kept for its payment, so the payment will not give it.',
            'vars'   => array($reference_code))));
    }
}

/**
 * What forms.gives_waiting holds (pg_form_gives_keep()). The one place that
 * reads it.
 *
 * @param int $form_id
 * @return array waits (empty when nothing waits), not_given (what the giving
 *               had to leave out: offer_off, the offer's id; folder_left, the
 *               folder's id)
 */
function pg_form_gives_column($form_id)
{
    $kept = pg_form_gives_ready()
        ? json_decode((string) db_value("SELECT gives_waiting FROM forms WHERE id = '" . (int) $form_id . "'"), true)
        : null;
    $kept = is_array($kept) ? $kept : array();
    $marks = array('offer_off' => 1, 'folder_left' => 1);
    $waits = array_diff_key($kept, $marks);

    return array(
        'waits'     => array_diff_key($waits, array('at' => 1)) ? $waits : array(),
        'not_given' => array_intersect_key($kept, $marks),
    );
}

/**
 * What waits for a record's payment.
 *
 * @param int $form_id
 * @return array empty when nothing waits
 */
function pg_form_gives_kept($form_id)
{
    return pg_form_gives_column($form_id)['waits'];
}

/**
 * Gives what a record's form gives, now that its payment is recorded, to the
 * account and the contact the record holds; whoever is signed in is not
 * asked. Called by pg_form_payment_mark_paid() alone, for the one call that
 * set the record's paid mark, so it runs once. A record nothing is kept for
 * gives nothing: it gave at its send, or has nothing to give. What only an
 * account can get stays kept when the form was sent signed out with the
 * address of one (pg_form_gives_for_account()). The rest of what is kept is
 * emptied last, so a giving that broke off can still be read
 * (pg_form_account_gift_missing()); an offer switched off or over and a
 * folder left behind leave a mark for staff (pg_form_account_not_given_line()).
 *
 * @param array $record forms row: id, page_id, reference_code, user_id, contact_id
 * @return int the record's contact, 0 for none
 */
function pg_form_gives_paid(array $record)
{
    $form_id = (int) $record['id'];
    $reference_code = (string) $record['reference_code'];
    // A record from before its number was today's holder's is one whose contact
    // was deleted: the holder gets nothing of it, and no contact is made in
    // its place, which would take the account's own from it.
    $contact_id = pg_contact_since_of('forms', $form_id, (int) $record['contact_id']);
    $contact_gone = ($contact_id <= 0) && ((int) $record['contact_id'] > 0);
    $wait = pg_form_gives_kept($form_id);

    if (!$wait) {
        return $contact_id;
    }

    // An account or a contact deleted since is not written again. What the
    // form opened an account for is that account's, also while the record does
    // not name it (form_record_account.php).
    $user = db_item("SELECT user_id, user_contact FROM user WHERE user_id = '" . (((int) ($wait['account'] ?? 0) > 0) ? (int) $wait['account'] : (int) $record['user_id']) . "'");
    $user_id = $user ? (int) $user['user_id'] : 0;

    if (($contact_id <= 0) && !$contact_gone && $user && empty($wait['someone_else'])) {
        $contact_id = (int) $user['user_contact'];
    }

    $contact_id = (int) db_value("SELECT id FROM contacts WHERE id = '" . $contact_id . "'");

    $form = pg_form_gives_paid_form($wait, $record);

    // The account of a typed address gets its part through the payer's link
    // (includes/fn/form_paid_link.php), not the contact the form made.
    $for_account = pg_form_gives_for_account($wait, (int) $record['user_id']);

    if ($for_account) {
        $form['membership'] = 0;
        $form['private'] = 0;
    }

    // An offer for new contacts is one a contact, however many of its unpaid
    // submissions are paid.
    if (!empty($wait['offer_new']) && ($contact_id > 0) && ((int) db_value(
        "SELECT COUNT(*) FROM forms
        INNER JOIN key_codes ON key_codes.code = forms.reference_code
        WHERE (forms.contact_id = '" . $contact_id . "')" . pg_contact_since_sql('forms', $contact_id) . " AND (forms.page_id = '" . (int) $record['page_id'] . "') AND (forms.id != '" . $form_id . "')") > 0)) {
        $form['offer'] = 0;
    }

    $not_given = array('offer_off' => ($form['offer'] && (pg_form_give_key_code($form) === '')) ? $form['offer_id'] : 0);

    if (!$contact_gone && (($contact_id > 0) || ($user_id > 0))) {
        // Marketing e-mail refused since the send stays refused, on another
        // contact of the address too when the address was proven.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
        $refused = ($contact_id > 0) && pg_email_refused_since($contact_id, pg_fs_contact_email($contact_id), (int) ($wait['at'] ?? 0));

        $contact_id = (int) pg_form_contact_part($form, array(
            'user_id'             => $user_id,
            'contact_id'          => ($contact_id > 0) ? $contact_id : '',
            'connect'             => true,
            'for_someone_else'    => !empty($wait['someone_else']),
            'existing_user_found' => !empty($wait['known_address']),
            'contact_groups'      => array_filter(explode(',', (string) ($wait['more_groups'] ?? ''))),
            'address_over'        => false,
            'own_contact'         => !empty($wait['own_contact']) && !$refused,
            'new_contact'         => !empty($wait['new_contact']) && !$refused,
        ), array('sql' => '', 'opt_in_asked' => !empty($wait['opt_in_asked']), 'opt_in_waits' => !empty($wait['opt_in_waits']) && !$refused, 'sms_opt_in_asked' => false, 'sms_opt_in' => ''));
    }

    // A folder deleted since is not written on the account.
    if (($form['private_folder_id'] > 0) && ((int) db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $form['private_folder_id'] . "'") <= 0)) {
        $form['private'] = 0;
    }

    $not_given['folder_left'] = pg_form_give_private($form, $user_id) ? 0 : $form['private_folder_id'];
    pg_form_gives_keep($form_id, $reference_code, $for_account + array_filter($not_given));

    return $contact_id;
}

/**
 * Whether something of what waits lasts a number of days. Pure.
 *
 * @param array $wait pg_form_gives_kept()
 * @return bool
 */
function pg_form_gives_has_days(array $wait)
{
    return !empty($wait['member_days']) || (!empty($wait['folder']) && !empty($wait['folder_days']));
}

/**
 * What stays kept for the account of a typed address after the payment: the
 * membership and the folder of a form sent signed out. Pure.
 *
 * @param array $wait    pg_form_gives_waiting()
 * @param int   $user_id the record's account, 0 for none
 * @return array empty when nothing waits for an account
 */
function pg_form_gives_for_account(array $wait, $user_id)
{
    if (((int) $user_id > 0) || empty($wait['known_address']) || (empty($wait['member_days']) && empty($wait['folder']))) {
        return array();
    }

    return array_intersect_key($wait, array('member_days' => 1, 'member_page' => 1, 'folder' => 1, 'folder_days' => 1, 'folder_page' => 1))
        + array('for_account' => 1);
}

/**
 * The form of pg_form_gives_paid(), from what waited. Pure.
 *
 * @param array $wait   pg_form_gives_waiting()
 * @param array $record page_id, id, reference_code
 * @return array pg_form_gives()'s
 */
function pg_form_gives_paid_form(array $wait, array $record)
{
    $wait += array('member_days' => 0, 'member_page' => 0, 'group' => 0, 'double_opt_in' => 0, 'folder' => 0,
        'folder_days' => 0, 'folder_page' => 0, 'offer' => 0, 'offer_days' => 0, 'volunteer' => '');

    return array(
        'page_id'                  => (int) $record['page_id'],
        'form_id'                  => (int) $record['id'],
        'reference_code'           => (string) $record['reference_code'],
        'complete'                 => true,
        'after_payment'            => true,
        'contact_group_id'         => (int) $wait['group'],
        'double_opt_in'            => (int) $wait['double_opt_in'],
        'membership'               => ((int) $wait['member_days'] > 0) ? 1 : 0,
        'membership_days'          => (int) $wait['member_days'],
        'membership_start_page_id' => (int) $wait['member_page'],
        'offer'                    => ((int) $wait['offer'] > 0) ? 1 : 0,
        'offer_id'                 => (int) $wait['offer'],
        'offer_days'               => (int) $wait['offer_days'],
        'private'                  => ((int) $wait['folder'] > 0) ? 1 : 0,
        'private_folder_id'        => (int) $wait['folder'],
        'private_days'             => (int) $wait['folder_days'],
        'private_start_page_id'    => (int) $wait['folder_page'],
        'volunteer_programmes'     => array_filter(array_map('intval', explode(',', (string) $wait['volunteer']))),
    );
}

/**
 * The membership a payment writes to a contact that may have become a member
 * since the form was sent: their number stays, and so does a later end. Pure.
 *
 * @param array  $has   member_id, expiration_date of the contact
 * @param string $code  the form's own number, its reference code
 * @param string $until Y-m-d
 * @return array member_id, expiration_date
 */
function pg_form_membership_after_payment(array $has, $code, $until)
{
    $number = (string) ($has['member_id'] ?? '');
    $end = (string) ($has['expiration_date'] ?? '');

    if ($number === '') {
        return array('member_id' => $code, 'expiration_date' => $until);
    }

    if (($end === '') || ($end === '0000-00-00')) {
        $until = '0000-00-00';
    }

    return array('member_id' => $number, 'expiration_date' => ($end > $until) ? $end : $until);
}

/**
 * Whether the offer a form grants is for this address.
 *
 * @param array  $form pg_form_gives()'s
 * @param string $email_address the sender's
 * @return bool
 */
function pg_form_offer_open(array $form, $email_address)
{
    if (!$form['offer'] || ((int) $form['offer_id'] <= 0)) {
        return false;
    }

    if ($form['offer_eligibility'] === 'everyone') {
        return true;
    }

    if (($email_address === '') || !in_array($form['offer_eligibility'], array('new_contacts', 'existing_contacts'), true)) {
        return false;
    }

    return pg_cf_quiz_address_known($email_address, (int) $form['page_id'], (int) $form['quiz_need']) === ($form['offer_eligibility'] === 'existing_contacts');
}

/**
 * The key code of the offer a form grants, for a sender it is for
 * (pg_form_offer_open()).
 *
 * @param array $form pg_form_gives()'s
 * @return string '' for a form without an offer, or one that is gone
 */
function pg_form_give_key_code(array $form)
{
    $reference_code = (string) $form['reference_code'];
    $offer = $form['offer'];
    $offer_id = (int) $form['offer_id'];
    $offer_days = $form['offer_days'];

    $key_code = '';

    // If this form grants an offer, then deal with that.
    if ($offer && $offer_id) {
        $offer_code = db_value("SELECT code FROM offers WHERE id = '$offer_id'");

        // A code of an offer that is switched off or over opens nothing, so
        // none is made and mailed. One that starts later is given ahead.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_offer.php');

        if (($offer_code != '') && !pg_whatsapp_offer_enabled($offer_code)) {
            log_activity(pg_log_lang(array('string' => 'no key code was created for the custom form submission ({var:1}), because the offer ({var:2}) of the form is switched off or over', 'vars' => array($reference_code, $offer_code))), $_SESSION['sessionusername'] ?? '');

        // If an offer was found, then continue.
        } elseif ($offer_code != '') {
            $key_code = $reference_code;

            // A code with no end date keeps the zero date, as the panel writes it.
            $expiration_date = '0000-00-00';

            // If a number of validity days has been defined, then calculate expiration date.
            if ($offer_days) {
                $expiration_date = date('Y-m-d', strtotime('+' . $offer_days . ' day'));
            }

            db(
                "INSERT INTO key_codes (
                    code,
                    offer_code,
                    enabled,
                    expiration_date,
                    single_use,
                    report,
                    notes,
                    user,
                    timestamp)
                VALUES (
                    '$key_code',
                    '" . e($offer_code) . "',
                    '1',
                    '" . $expiration_date . "',
                    '1',
                    'offer_code',
                    '',
                    '" . (defined('USER_ID') ? (int) USER_ID : 0) . "',
                    UNIX_TIMESTAMP())");

            log_activity(pg_log_lang(array('string'=>'key code ({var:1}) was created because a custom form, that grants an offer, was submitted','vars'=>$reference_code)), $_SESSION['sessionusername'] ?? '');
        }
    }

    return $key_code;
}

/**
 * The private folder a form grants its sender's account, and its start page.
 *
 * @param array $form    pg_form_gives()'s
 * @param mixed $user_id
 * @return bool false when the folder is one left behind, so no right was
 *              written
 */
function pg_form_give_private(array $form, $user_id)
{
    $private = $form['private'];
    $private_folder_id = (int) $form['private_folder_id'];
    $private_days = $form['private_days'];
    $private_start_page_id = (int) $form['private_start_page_id'];
    $left_behind = false;

    // If this form grants private access and there is a user,
    // then give user access to private folder, and set start page, if necessary.
    // There should almost always be a user here, however there are very rare situations
    // where, for example, if auto-registration was enabled, but there is no email address field,
    // there might be no user at this point.  The admin should resolve that themselves.
    if ($private && $private_folder_id && $user_id) {
        // Nobody who may open the files of a folder left behind gives this
        // right, so the rights there stay as they are.
        $left_behind = pg_folders_right_refused_ids(array($private_folder_id), array('id' => 0)) !== array();

        // Get access control values for this user and folder.
        $row = db_item(
            "SELECT 
                aclfolder_rights AS rights,
                expiration_date
            FROM aclfolder
            WHERE
                (aclfolder_user = '" . $user_id . "')
                AND (aclfolder_folder = '$private_folder_id')");

        $rights = $row['rights'] ?? null;
        $expiration_date = $row['expiration_date'] ?? null;

        // If the user does not have edit rights and does not have infinite private rights already,
        // then continue to give user private access or extend it.
        if (
            !$left_behind
            && ($rights != 2)
            && 
            (
                ($rights != 1)
                || ($expiration_date != '0000-00-00')
            )
        ) {
            $new_expiration_date = '';

            // If the private access is limited in length, then prepare new expiration date.
            if ($private_days) {
                // The expiration date is the number of calendar days from today.
                $calculated_expiration_date = pg_cf_private_expiry_date(date('Y-m-d'), $private_days);

                // If the calculated expiration is greater than the previous expiration date,
                // then use the calculated expiration date.
                if ($calculated_expiration_date > $expiration_date) {
                    $new_expiration_date = $calculated_expiration_date;

                // Otherwise just use the old expiration date (we don't want to reduce the expiration date).
                } else {
                    $new_expiration_date = $expiration_date;
                }
            }

            // The right the user has is changed where it stands: taken off and
            // written anew, a refused write would leave the user with none.
            if ($row) {
                db(
                    "UPDATE aclfolder
                    SET
                        aclfolder_rights = '1',
                        expiration_date = '$new_expiration_date'
                    WHERE
                        (aclfolder_user = '" . $user_id . "')
                        AND (aclfolder_folder = '$private_folder_id')");
            } else {
                db(
                    "INSERT INTO aclfolder (
                        aclfolder_user,
                        aclfolder_folder,
                        aclfolder_rights,
                        expiration_date)
                    VALUES (
                        '" . $user_id . "',
                        '$private_folder_id',
                        '1',
                        '$new_expiration_date')");
            }
        }

        // If a start page is set, then set start page for user.
        if ($private_start_page_id) {
            db("UPDATE user SET user_home = '$private_start_page_id' WHERE user_id = '" . $user_id . "'");
        }
    }

    return !$left_behind;
}

/**
 * Writes the contact part of a sent form.
 *
 * @param array $form    page_id, form_id, reference_code, complete and the
 *                       form's own settings: contact_group_id, double_opt_in,
 *                       membership, membership_days, membership_start_page_id
 *                       (0 for what this submission is not given);
 *                       after_payment (the contact was written at the send,
 *                       only what the form gives is added);
 *                       volunteer_programmes (the programmes that get the
 *                       application, none while a fee is owed; without it
 *                       those open now)
 * @param array $sender  user_id; contact_id (theirs, '' for none or for a
 *                       form filled in for somebody else); connect (false for
 *                       ?connect_to_contact=false); for_someone_else;
 *                       existing_user_found (the typed address has an account
 *                       the sender did not sign in to); contact_groups
 *                       (joined beside the form's own); address_over (the
 *                       address is over its limit for the day); by_staff
 *                       (staff typed it in for the contact: the trail names
 *                       them and it is no act of the contact's own);
 *                       own_contact (sent signed in, for themselves);
 *                       new_contact (after a payment: the send made the
 *                       contact)
 * @param array $answers sql ("column = value, " clauses, escaped),
 *                       opt_in_asked, sms_opt_in_asked, sms_opt_in;
 *                       opt_in_waits (the visitor said yes, which is not in
 *                       sql: the press on the mailed link writes it)
 * @return int|string the submission's contact, '' for none
 */
function pg_form_contact_part(array $form, array $sender, array $answers)
{
    $page_id = (int) $form['page_id'];
    $form_id = (int) $form['form_id'];
    $reference_code = (string) $form['reference_code'];
    $complete = !empty($form['complete']);
    $contact_group_id = $form['contact_group_id'];
    $double_opt_in = (int) $form['double_opt_in'];
    $membership = $form['membership'];
    $membership_days = $form['membership_days'];
    $membership_start_page_id = $form['membership_start_page_id'];

    $user_id = $sender['user_id'];
    $contact_id = $sender['contact_id'];
    $connect = !empty($sender['connect']);
    $contact_for_someone_else = !empty($sender['for_someone_else']);
    $auto_registration_existing_user_found = !empty($sender['existing_user_found']);
    $contact_groups = (array) $sender['contact_groups'];
    $address_over = !empty($sender['address_over']);
    $by_staff = !empty($sender['by_staff']);
    $own_contact = !empty($sender['own_contact']);
    $after_payment = !empty($form['after_payment']);

    // Sending the form is a yes to its mailing list's e-mail; with double
    // opt-in the press on the mailed link is (pg_fs_confirm()), so a contact
    // made here starts as that of a form without a list.
    $sign_up_group_id = ($double_opt_in === 1) ? 0 : (int) $contact_group_id;

    $sql_update_contact = (string) $answers['sql'];
    $contact_opt_in_asked = !empty($answers['opt_in_asked']);
    $contact_opt_in_waits = $contact_opt_in_asked && !empty($answers['opt_in_waits']);
    $contact_sms_opt_in_asked = !empty($answers['sms_opt_in_asked']);
    $contact_sms_opt_in = $answers['sms_opt_in'];

    // If the custom form grants membership access, and if connect to contact is on, then update the contact's member id (i.e. reference code) and expiration date and set user's start page if necessary
    if (($membership == 1) && ($membership_days > 0) && $connect) {
        // Create expiration date based on membership_days value, in calendar
        // days: a clock change is no part of the count.
        $expiration_date = date('Y-m-d', pg_calendar_days_later($membership_days));
        
        $member = array('member_id' => $reference_code, 'expiration_date' => $expiration_date);

        if ($after_payment && $contact_id) {
            $member = pg_form_membership_after_payment(
                (array) db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $contact_id . "'"),
                $reference_code, $expiration_date);
        }

        // Add member_id and expiration_date to query.
        $sql_update_contact .= 
            "member_id = '" . e($member['member_id']) . "', 
            expiration_date = '" . e($member['expiration_date']) . "', ";
        
        // if there is a membership start page selected for this custom form, then check if page still exists and set user's start page if necessary
        if ($membership_start_page_id != 0) {
            // check if membership start page still exists
            $query = "SELECT page_id FROM page WHERE page_id = ?";
            $result = db_q($query, array((string) $membership_start_page_id)) or output_error('Query failed.');
            
            // if the membership start page still exists, then continue to set user's start page
            if (mysqli_num_rows($result) > 0) {
                $query = "UPDATE user SET user_home = ? WHERE user_id = ?";
                $result = db_q($query, array((string) $membership_start_page_id, (string) $user_id)) or output_error('Query failed.');
            }
        }
    }
    
    // if contact needs to be updated, create contact if necessary and then update contact
    if ($sql_update_contact) {
        // if contact does not exist, create new contact
        if (!$contact_id) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
            $contact_id = pg_contact_insert(
                "description = '',
                " . pg_cf_new_contact_opt_in_sql($sign_up_group_id) . ",
                user = ?,
                timestamp = UNIX_TIMESTAMP()",
                array((int) $user_id)) or output_error('Query failed.');
            $new_contact_id = $contact_id;

            // If there is a user for this submitted form,
            // and it is not an existing user that was found via auto-registation
            // then connect contact record to user record.
            // We don't want to connect the contact to the user record
            // if the user was found via auto-registation,
            // because this visitor did not login as that user,
            // so we don't want the visitor to be allowed to destroy
            // and existing connection to some other contact. A form filled
            // in for somebody else is not connected to the signed-in user
            // either: the contact is that other person's.
            if (($user_id) && ($auto_registration_existing_user_found == false) && !$contact_for_someone_else) {
                $query = "UPDATE user SET user_contact = ? WHERE user_id = ?";
                $result = db_q($query, array((string) $contact_id, (string) $user_id)) or output_error('Query failed.');
            }
        }
        
        // a contact made above is traced once it is filled in, as a create
        $audit_before = empty($new_contact_id) ? pg_audit_fetch('contacts', (int) $contact_id) : array();
        $query = "UPDATE contacts
                 SET
                    $sql_update_contact
                    user = '" . (int) $user_id . "',
                    timestamp = UNIX_TIMESTAMP()
                 WHERE id = '$contact_id'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        if (empty($new_contact_id)) {
            pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);
        } else {
            // A new contact of an address that turned off all e-mail keeps
            // that, unless an answer was written or the sending signs up to a
            // mailing list.
            pg_cf_new_contact_keep_opt_out((int) $contact_id, $contact_opt_in_asked && !$contact_opt_in_waits, $sign_up_group_id);
        }

        // The visitor's answers go to the consent log as stored: the opt_in
        // column keeps the posted value cast to an integer; the SMS answer
        // counts only while SMS is ready and the contact has a mobile number
        // after the save (pg_cf_sms_answers()). A contact filled in for
        // somebody else holds that person's values, not the visitor's answer.
        // A repeated answer writes nothing (pg_consent_log_answers()).
        // After a payment they are there since the send. A yes that waits for
        // the mailed link is logged by its press.
        if ((($contact_opt_in_asked && !$contact_opt_in_waits) || $contact_sms_opt_in_asked) && !$contact_for_someone_else && !$after_payment) {
            $consent_contact = db_item("SELECT email_address, opt_in, mobile_phone, home_country, business_country FROM contacts WHERE id = '" . (int) $contact_id . "'");

            if ($consent_contact) {
                $consent_answers = pg_cf_sms_answers($contact_sms_opt_in_asked, $consent_contact['mobile_phone'], $contact_sms_opt_in, pg_sms_contact_countries($consent_contact));

                if ($contact_opt_in_asked && !$contact_opt_in_waits) {
                    $consent_answers['email:marketing'] = ((int) $consent_contact['opt_in'] === 1);
                }

                pg_consent_log_answers(
                    array(
                        'email' => $consent_contact['email_address'],
                        'user_id' => (int) $user_id,
                        'contact_id' => (int) $contact_id),
                    $consent_answers,
                    'form');
            }
        }
    }

    // Announced only now: the row above was created empty and has just been
    // filled in from the submitted form.
    if (!empty($new_contact_id)) {
        $by_staff ? pg_audit_record('create', 'contacts', (int) $new_contact_id) : pg_audit_site_record('create', 'contacts', (int) $new_contact_id);
        pg_announce_contact_created($new_contact_id, null, $address_over);
    }
    
    // A completed entry on a volunteer programme's form becomes an
    // application of that contact (includes/fn/volunteer_programmes.php).
    if ($contact_id && $complete) {
        pg_volunteer_application_record($page_id, $form_id, (int) $contact_id, $form['volunteer_programmes'] ?? null);
    }

    // if there is a contact, then add contact to contact groups and connect contact to submitted form
    if ($contact_id) {
        // The form's own group. With double opt-in the contact joins it only
        // through the confirmation link (includes/fn/form_subscription.php).
        // Kept apart because the loop below reuses $contact_group_id.
        $form_contact_group_id = (int) $contact_group_id;
        $form_contact_group_held = ($double_opt_in === 1)
            && ($form_contact_group_id > 0)
            && pg_fs_hold_group($double_opt_in, $form_contact_group_id, pg_fs_is_member($contact_id, $form_contact_group_id))
            && (pg_fs_group($form_contact_group_id) !== null);

        // if contact group is set for custom form, add it to array
        if (($contact_group_id != 0) && !$form_contact_group_held) {
            $contact_groups[] = $contact_group_id;
        }
        
        // if the custom form grants membership access,
        // and the membership contact group is set,
        // and the membership contact group has not already been added to the contact groups array
        // then add membership contact group to contact groups array
        if (($membership == 1) && ($membership_days > 0) && (MEMBERSHIP_CONTACT_GROUP_ID != 0) && (in_array(MEMBERSHIP_CONTACT_GROUP_ID, $contact_groups) == false)) {
            $contact_groups[] = MEMBERSHIP_CONTACT_GROUP_ID;
        }

        // The registration or membership group may be the form's group too;
        // the contact joins it through that, and the group waits for no link.
        // The yes to a mailing list's e-mail does, and a ticked question's,
        // while it is not there yet.
        $form_contact_group_asks = $form_contact_group_held;

        if ($form_contact_group_held && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)) {
            $form_contact_group_held = false;
            $form_contact_group_asks = pg_fs_global_opt_out($contact_id)
                && ($contact_opt_in_waits || pg_cf_group_is_list($form_contact_group_id));
        }
        
        // A signed-in visitor who left the form's list on the e-mail
        // preferences screen and signs up again through a single opt-in form
        // is subscribed again: the group's opt_in row 0 would otherwise keep
        // every mail of the list away (pg_fs_resubscribe()). A form that asked
        // the opt-in question and got no yes leaves the list left.
        // This and the yes below are written before the groups are joined: a
        // commercial "joined a group" mail reads both when the join is
        // announced, which happens once.
        if (!$form_contact_group_held
            && !($contact_opt_in_asked && pg_fs_global_opt_out($contact_id))
            && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)
            && pg_fs_resubscribe(
                $double_opt_in,
                $form_contact_group_id,
                $own_contact,
                pg_fs_group_opt_in($contact_id, $form_contact_group_id))
            && (pg_fs_group($form_contact_group_id) !== null)) {
            pg_fs_resubscribe_write($contact_id, $form_contact_group_id);
        }

        // A member's sign-up to a mailing list, or that of the contact the
        // form made, is their yes to marketing e-mail; with double opt-in the
        // press on the mailed link is.
        if (!$form_contact_group_held && ($double_opt_in !== 1)
            && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)
            && ($form_contact_group = pg_fs_group($form_contact_group_id))
            && pg_fs_sign_up_opts_in(
                (int) $form_contact_group['email_subscription'] === 1,
                $own_contact || !empty($sender['new_contact']),
                $contact_opt_in_asked)) {
            pg_fs_opt_in_write($contact_id, (int) $user_id);
        }

        // loop through contact groups that contact should be added to
        foreach ($contact_groups as $contact_group_id) {
            // check if contact group exists
            // a group filled by rules is never written by a form
            $query = "SELECT id FROM contact_groups WHERE (id = ?) AND " . pg_audience_hand_sql();
            $result = db_q($query, array((string) $contact_group_id)) or output_error('Query failed.');
            
            // if contact group exists
            if (mysqli_num_rows($result) > 0) {
                // check if contact is already in contact group
                $query =
                    "SELECT contact_id
                    FROM contacts_contact_groups_xref
                    WHERE
                        (contact_id = ?)
                        AND (contact_group_id = ?)";
                $result = db_q($query, array((string) $contact_id, (string) $contact_group_id)) or output_error('Query failed.');
                
                // if contact is not already in contact group, then add contact to contact group
                if (mysqli_num_rows($result) == 0) {
                    $query =
                        "INSERT INTO contacts_contact_groups_xref (
                            contact_id,
                            contact_group_id)
                        VALUES (?, ?)";
                    $result = db_q($query, array((string) $contact_id, (string) $contact_group_id)) or output_error('Query failed.');

                    // The same seam every other door announces through, so a
                    // "joined a group" profile, flow and the members_changed
                    // webhook start for a form sign-up too.
                    $joined = pg_fs_confirm_joined($contact_id, mysqli_affected_rows(db::$con));

                    if ($joined && function_exists('pg_announce_contact_group_members')) {
                        pg_announce_contact_group_members($contact_group_id, $joined);
                    }
                }
            }
        }

        // connect contact to submitted form
        $query =
            "UPDATE forms
            SET contact_id = ?
            WHERE id = ?";
        $result = db_q($query, array((string) $contact_id, (string) $form_id)) or output_error('Query failed.');

        // The browser of the payment, or of staff, is not the sender's.
        if (!$by_staff && !$after_payment) {
            pg_lead_tie('form', (int) $contact_id, (int) $form_id); // visitor journey: the form sent (and its group yes) ties the consenting browser
            pg_lead_became('form', (int) $contact_id, (int) $form_id); // the contact's first form: its first and last touch
        }

        // Mail the confirmation link to the contact's own address. The yes to
        // marketing e-mail does not hang on the group, so it has its link
        // without one too.
        if (pg_fs_ask_by_mail($form_contact_group_asks, $contact_opt_in_asked, $contact_opt_in_waits || !pg_fs_global_opt_out($contact_id))) {
            pg_fs_hold_submission($form_id, $contact_id, $form_contact_group_id);
        } elseif (pg_fs_ask_yes_alone($double_opt_in, $form_contact_group_id, $contact_opt_in_waits, $address_over, pg_fs_global_opt_out($contact_id))) {
            pg_fs_hold_submission($form_id, $contact_id, 0);
        }
    }

    return $contact_id;
}
