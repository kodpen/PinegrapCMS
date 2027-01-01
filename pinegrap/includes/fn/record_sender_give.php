<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Gives a form record that belongs to no account to one: staff choose the
 * account on Edit Submitted Form, an application names it over the external
 * API. The account then has what a record it sent has. Nobody is told, and a
 * record that has an account is never taken from it here
 * (record_sender_leave.php does that). Each caller has checked that the
 * person manages the form's records; whether they may open the account is
 * checked here.
 *
 * Loaded where it is needed, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');

/**
 * The condition true for a record without an account: none was stored, or the
 * stored one is deleted. Pure.
 *
 * @return string a parenthesised SQL condition over forms
 */
function pg_record_give_free_sql()
{
    return '((forms.user_id = 0) OR NOT EXISTS (SELECT 1 FROM user WHERE user.user_id = forms.user_id))';
}

/**
 * The account a person may give a record to: an enabled one they may open.
 *
 * @param mixed $user_id
 * @param array $giver   validate_user() row, or the owner of an application
 * @param bool  $hold    keep the row as it is until the transaction ends
 * @return array|null user_id, user_username, user_role, user_contact,
 *                    first_name, last_name, business_country
 */
function pg_record_give_account($user_id, array $giver, $hold = false)
{
    $user_id = is_scalar($user_id) ? (int) $user_id : 0;

    if ($user_id <= 0) {
        return null;
    }

    $row = db_item(
        "SELECT user.user_id, user.user_username, user.user_role, user.user_contact, contacts.first_name, contacts.last_name, contacts.business_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE (user.user_id = '" . $user_id . "')" . pg_user_enabled_sql('user') . ($hold ? ' FOR UPDATE' : ''));

    return (is_array($row) && !empty($row['user_id']) && pg_can_open_user($giver, $row['user_role'])) ? $row : null;
}

/**
 * Why a record cannot be given to an account.
 *
 * A paid form that keeps a membership or a folder for the account of its
 * address is given with them by the link in the payer's e-mail
 * (form_paid_link.php), which works only while the record has no account.
 *
 * @param int   $form_id forms.id
 * @param mixed $user_id
 * @param array $giver
 * @return string '' when it can; 'gone' no such record, 'taken' it has an
 *                account, 'account' none this person may open, 'waits'
 */
function pg_record_give_refused($form_id, $user_id, array $giver)
{
    $free = db_value("SELECT " . pg_record_give_free_sql() . " FROM forms WHERE forms.id = '" . (int) $form_id . "'");

    if (($free === null) || ($free === false) || ($free === '')) {
        return 'gone';
    }

    if ((int) $free !== 1) {
        return 'taken';
    }

    if (pg_record_give_account($user_id, $giver) === null) {
        return 'account';
    }

    return (pg_form_account_fee_waits($form_id) !== '') ? 'waits' : '';
}

/**
 * Gives a record without an account to one. The record takes the account in
 * one UPDATE that only one request can win, and goes under the account's
 * contact as pg_record_give_contact() says. The support request made from the record goes along when
 * its address is one the account has proven.
 *
 * @param int    $form_id forms.id
 * @param mixed  $user_id the account chosen
 * @param array  $giver   validate_user() row, or the owner of an application
 * @param string $actor   user name for the log
 * @return array state ('given', 'failed', or a word of
 *               pg_record_give_refused()), name (the account, for the giver)
 */
function pg_record_give($form_id, $user_id, array $giver, $actor)
{
    $form_id = (int) $form_id;
    $refused = pg_record_give_refused($form_id, $user_id, $giver);

    if ($refused !== '') {
        return array('state' => $refused, 'name' => '');
    }

    $user_id = (int) $user_id;
    $record = db_item("SELECT id, page_id, user_id, contact_id, reference_code FROM forms WHERE id = '" . $form_id . "'");
    $gift = pg_form_account_fee_gift($form_id);
    $account = null;
    $state = 'failed';

    try {
        if (db_q('START TRANSACTION') !== false) {
            // Deleted, disabled or given more rights since the check above.
            $account = pg_record_give_account($user_id, $giver, true);
            $state = ($account === null) ? 'account' : pg_record_give_write($record, $account);
        }

        if (($state === 'given') && (db_q('COMMIT') === false)) {
            $state = 'failed';
        }
    } catch (\Throwable $thrown) {
        error_log('Pinegrap: a record could not be given to an account: ' . $thrown->getMessage());
        $state = 'failed';
    } finally {
        if ($state !== 'given') {
            db_q('ROLLBACK');
        }
    }

    // A table that is still MyISAM keeps what was written.
    if (($state === 'failed') && ($account !== null) && ((int) db_value("SELECT user_id FROM forms WHERE id = '" . $form_id . "'") === $user_id)) {
        $state = 'given';
    }

    if ($state !== 'given') {
        return array('state' => $state, 'name' => '');
    }

    // The account got by hand what a payment kept for it, so nothing is left
    // that the payer's link would still have to give.
    if ($gift && $gift['kept'] && $gift['had'] && ($gift['user_id'] === $user_id)) {
        pg_form_gives_keep($form_id, (string) $record['reference_code'], $gift['not_given']);
    }

    pg_audit('given', 'submitted_form', $form_id, array('user_id' => (int) $record['user_id']), array('user_id' => $user_id), (string) $record['reference_code']);

    log_activity(lang(array(
        'string' => 'the submitted form (form name: {var:1}, reference code: {var:2}) that belonged to no account was given to the account {var:3}',
        'vars'   => array(
            (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $record['page_id'] . "'"),
            (string) $record['reference_code'],
            (string) $account['user_username'],
        ),
    )), (string) $actor);

    return array('state' => 'given', 'name' => pg_user_picker_text($account['first_name'], $account['last_name'], $account['user_username'], $account['business_country']));
}

/**
 * The contact a given record is filed under: the account's own, when the
 * record has none or one that is the same person's, as a guest's order makes
 * it: with an address the account has proven, and no account's contact. Any
 * other names the person the record is about and stays.
 *
 * @param int      $contact_id forms.contact_id
 * @param array    $account    pg_record_give_account()
 * @param string[] $addresses  pg_support_request_account_addresses()
 * @return int
 */
function pg_record_give_contact($contact_id, array $account, $addresses)
{
    $contact_id = (int) $contact_id;
    $own = (int) $account['user_contact'];

    if (($own <= 0) || ($contact_id <= 0)) {
        return max($own, $contact_id);
    }

    $address = db_value("SELECT email_address FROM contacts WHERE (id = '" . $contact_id . "') AND NOT EXISTS (SELECT 1 FROM user WHERE user.user_contact = contacts.id)");

    return pg_support_request_address_proven(array('customer_email' => $address), $addresses) ? $own : $contact_id;
}

/**
 * The writes of pg_record_give(), inside its transaction.
 *
 * @param array $record  forms row: id, page_id, contact_id
 * @param array $account pg_record_give_account()
 * @return string 'given', 'taken' or 'failed'
 */
function pg_record_give_write(array $record, array $account)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');
    $form_id = (int) $record['id'];
    $user_id = (int) $account['user_id'];
    $contact_id = (int) $account['user_contact'];
    $addresses = pg_support_request_account_addresses($user_id);

    if (!db_q('UPDATE forms SET user_id = ?, contact_id = CASE WHEN contact_id = ? THEN ? ELSE contact_id END WHERE (id = ?) AND ' . pg_record_give_free_sql(),
        array($user_id, (int) $record['contact_id'], pg_record_give_contact($record['contact_id'], $account, $addresses), $form_id))) {
        return 'failed';
    }

    if (mysqli_affected_rows(db::$con) !== 1) {
        return 'taken';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

    if (!pg_record_rich_text_given($form_id)) {
        return 'failed';
    }

    if (pg_schema_has('ws_mail_conversations', 'source')) {
        foreach ((array) db_items("SELECT id, customer_email FROM ws_mail_conversations WHERE (source = 'form') AND (source_id = '" . $form_id . "') AND (user_id = 0)") as $request) {
            if (pg_support_request_address_proven($request, $addresses)
                && !db_q('UPDATE ws_mail_conversations SET user_id = ?, contact_id = CASE WHEN contact_id = 0 THEN ? ELSE contact_id END WHERE (id = ?) AND (user_id = 0)', array($user_id, $contact_id, (int) $request['id']))) {
                return 'failed';
            }
        }
    }

    // Its public threads were seen to at the send, when it had no account.
    return (pg_record_likes_forget_own($form_id) && pg_record_sender_follow($form_id, (int) $record['page_id'])) ? 'given' : 'failed';
}

/**
 * What giving a record does, said before it is done.
 *
 * @return string plain text
 */
function pg_record_give_sentence()
{
    return lang('The account\'s owner will see this record, with its answers and files, in their own pages.');
}

/**
 * What a person reads when a record was not given.
 *
 * @param string $state pg_record_give()
 * @return string plain text
 */
function pg_record_give_refusal($state)
{
    switch ($state) {
        case 'gone':
            return lang('Record not found.');
        case 'taken':
            return lang('This record belongs to an account already, so it was not given to another one.');
        case 'account':
            return lang('Choose an account that is enabled and that you may open.');
        case 'waits':
            return lang('What this paid form gives still waits for the account of its e-mail address. The link in the payer\'s e-mail gives it together with the record.');
    }

    return lang('The record could not be given. Nothing was changed.');
}

/**
 * "No account", said of a record. The two words alone are the accounting
 * module's in some languages, so a language may have its own for a record.
 *
 * @return string plain text
 */
function pg_record_give_none()
{
    return lang(array('string' => 'No account (of a record)', 'if_known' => true)) ?? lang('No account');
}

/**
 * The Account card of Edit Submitted Form for a record without an account:
 * that it has none and, for somebody who may open accounts, the choice of
 * one with a button of its own. The card posts a form of its own, so Save
 * never gives a record.
 *
 * @param int    $form_id
 * @param array  $viewer validate_user() row
 * @param string $error  plain text, '' for none
 * @return array card and form, HTML; '' both for a record that has an account
 */
function pg_record_give_card($form_id, array $viewer, $error = '')
{
    $form_id = (int) $form_id;

    if ((int) db_value("SELECT " . pg_record_give_free_sql() . " FROM forms WHERE forms.id = '" . $form_id . "'") !== 1) {
        return array('card' => '', 'form' => '');
    }

    $body = '<p class="pg-text-2 mb-0">' . h(pg_record_give_none()) . '</p>';

    if (!pg_user_picker_may_search($viewer['role'])) {
        return array('card' => pg_submitted_form_status_card(lang('Account'), $body
            . '<p class="pg-field-help mt-2 mb-0">' . h(lang('Somebody who may open user accounts can give this record to one.')) . '</p>'), 'form' => '');
    }

    $body .= '<div class="mt-4"><label class="pg-field-label" for="give_to_user">' . h(lang('Give this record to an account')) . '</label>'
        . '<select class="pg-input' . (($error !== '') ? ' is-invalid' : '') . '" id="give_to_user" name="give_to_user" form="pg_record_give" autocomplete="off" aria-describedby="give_to_user_help" data-pg-combobox data-pg-source="user_search_action.php" data-pg-min-length="2" data-placeholder="' . h(lang('Search for a user')) . '"><option value=""></option></select>'
        . '<p class="pg-field-help mt-2 mb-0" id="give_to_user_help">' . h(pg_record_give_sentence() . ' ' . lang('Nobody is told.')) . '</p>'
        . '<button type="submit" form="pg_record_give" name="give_record" value="1" class="pg-button pg-button-quiet pg-button-sm mt-3" data-confirm-content="' . h(lang('Give this record to the chosen account?') . ' ' . pg_record_give_sentence()) . '">' . h(lang('Give the record')) . '</button></div>' . pg_fields_script();

    return array(
        'card' => pg_submitted_form_status_card(lang('Account'), $body),
        'form' => '<form id="pg_record_give" action="edit_submitted_form.php?id=' . $form_id . '" method="post">' . get_token_field() . '<input type="hidden" name="id" value="' . $form_id . '"></form>',
    );
}

/**
 * When a record was given to the account it has now, and by whom, for the
 * Summary of Edit Submitted Form.
 *
 * @param int $form_id
 * @param int $user_id forms.user_id
 * @return array|null at (Unix time), by (user name)
 */
function pg_record_given($form_id, $user_id)
{
    if (((int) $user_id <= 0) || !pg_audit_ready()) {
        return null;
    }

    $row = db_item("SELECT created_at, username, after_json FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . (int) $form_id . "') AND (action = 'given')
        ORDER BY id DESC LIMIT 1");
    $after = is_array($row) ? json_decode((string) $row['after_json'], true) : null;

    return (is_array($after) && ((int) ($after['user_id'] ?? 0) === (int) $user_id))
        ? array('at' => (int) $row['created_at'], 'by' => (string) $row['username'])
        : null;
}
