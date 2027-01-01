<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An account whose contact is another account's too gets a contact of its
 * own: Edit User's "Give this account its own contact" and
 * POST /users/{id}/own-contact. The contact it leaves, with its membership
 * and the counter sales made to it, stays with the other accounts.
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
 * What an account shares its contact with.
 *
 * @param int $user_id
 * @return array|null username, email, contact_id, others (usernames of the
 *                    contact's other accounts) and erp (whether an ERP account
 *                    is tied to the contact); null for a contact of its own,
 *                    a contact that is gone, or none
 */
function pg_user_shared_contact($user_id)
{
    $user_id = (int) $user_id;
    $row = db_item("SELECT user.user_username, user.user_email, contacts.id AS contact_id
        FROM user INNER JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . $user_id . "'");

    if (!is_array($row) || ((int) $row['contact_id'] < 1)) {
        return null;
    }

    $contact_id = (int) $row['contact_id'];
    $others = db_values("SELECT user_username FROM user WHERE user_contact = '" . $contact_id . "' AND user_id <> '" . $user_id . "' ORDER BY user_id");

    if (!is_array($others) || !$others) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    return array(
        'username'   => (string) $row['user_username'],
        'email'      => (string) $row['user_email'],
        'contact_id' => $contact_id,
        'others'     => array_map('strval', $others),
        'erp'        => pg_schema_has('erp_accounts')
            && (pg_contact_account($contact_id)['state'] !== 'none'),
    );
}

/**
 * The question asked before the account gets its own contact. Pure but for
 * lang().
 *
 * @param array $shared pg_user_shared_contact()
 * @return string plain text
 */
function pg_user_own_contact_question(array $shared)
{
    return lang(array(
            'string' => 'Give {var:1} a contact of its own? The current contact stays with {var:2}, with its membership (member ID and end date) and every counter sale made to it.',
            'vars'   => array($shared['username'], implode(', ', $shared['others']))))
        . ($shared['erp'] ? ' ' . lang('The new contact starts without an ERP account.') : '');
}

/**
 * The part of Edit User's contact card for a contact that is another
 * account's too: whose it is, and the button. The button submits the form, as
 * Create Contact does. Pure but for lang().
 *
 * @param array|null $shared pg_user_shared_contact()
 * @return string HTML, '' for a contact of its own
 */
function pg_user_own_contact_html($shared)
{
    if (!is_array($shared)) {
        return '';
    }

    return '<div class="d-flex flex-column align-items-start gap-2">
                    <span class="pg-text-meta text-break">' . h(lang(array('string' => 'This is also the contact of {var:1}.', 'vars' => array(implode(', ', $shared['others']))))) . '</span>
                    <button type="submit" id="submit_own_contact" name="submit_own_contact" value="1" class="pg-button pg-button-ghost pg-button-sm" data-confirm-content="' . h(pg_user_own_contact_question($shared)) . '"><i class="bi bi-person-plus" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Give this account its own contact')) . '</span></button>
                </div>';
}

/**
 * Gives the account a contact of its own (pg_user_contact_make()). No order,
 * no access and no mail is written.
 *
 * @param int $user_id
 * @param int $editor_id who does it
 * @return array contact_id (0 when the account shares no contact, or the
 *               write failed), left_contact_id, username
 */
function pg_user_own_contact_give($user_id, $editor_id)
{
    $user_id = (int) $user_id;
    $refused = array('contact_id' => 0, 'left_contact_id' => 0, 'username' => '');
    $shared = pg_user_shared_contact($user_id);

    if ($shared === null) {
        return $refused;
    }

    // Two accounts leaving one contact at the same moment would leave it with
    // none: the second waits and then finds the contact its own.
    $lock = "CONCAT('pg_own_contact_" . $shared['contact_id'] . "_', MD5(DATABASE()))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 5)") !== 1) {
        return $refused;
    }

    $shared = pg_user_shared_contact($user_id);
    $contact_id = ($shared !== null) ? pg_user_contact_make($user_id, $shared['email'], $editor_id) : 0;

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return ($contact_id > 0)
        ? array('contact_id' => $contact_id, 'left_contact_id' => $shared['contact_id'], 'username' => $shared['username'])
        : $refused;
}

/**
 * Makes a contact with an account's e-mail address and links the account to
 * it: Create Contact on Edit User and pg_user_own_contact_give(). Nobody is
 * asked for an opt-in here, so it starts opted out and marked unasked; where
 * the address refused, that refusal reaches the new contact and every other
 * contact of the address (pg_email_keep_opt_out()).
 *
 * @param int    $user_id
 * @param string $email     the account's address as stored
 * @param int    $editor_id
 * @return int the new contact, 0 when it was not made
 */
function pg_user_contact_make($user_id, $email, $editor_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');

    $address_refused = pg_contact_form_address_refused($email);
    $columns = array('email_address' => $email, 'user' => (string) (int) $editor_id)
        + pg_contact_form_new_opt_in_columns('', $address_refused);

    $contact_id = pg_contact_insert(implode(' = ?, ', array_keys($columns)) . " = ?, timestamp = UNIX_TIMESTAMP()",
        array_map('strval', array_values($columns)));

    if ($contact_id === 0) {
        return 0;
    }

    $before = pg_audit_fetch('user', $user_id);

    if (!db_q("UPDATE user SET user_contact = ?, user_user = ?, user_timestamp = UNIX_TIMESTAMP() WHERE user_id = ?",
        array((string) $contact_id, (string) (int) $editor_id, (string) $user_id))) {
        return 0;
    }

    pg_audit_record('create', 'contacts', $contact_id);
    pg_audit_record('update', 'user', $user_id, $before);

    $kept = pg_contact_form_new_opt_in_keep($contact_id, $email, '');
    pg_announce_contact_created($contact_id);
    pg_contact_form_new_opt_in_pass_on($contact_id, $email, '', $address_refused, $kept);

    return $contact_id;
}
