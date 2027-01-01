<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The signed link in the payer's e-mail (pg_form_account_paid_mail()). A paid
 * form sent signed out with the address of an account gives nothing to that
 * account by itself; the link gives it once, to that account, signed in with
 * a proof. The link carries the form record and an HMAC over it, its payment
 * and the address under ENCRYPTION_KEY, so nothing is stored for it, and it
 * is checked against the record as it is when the link is opened.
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
 * The signature of a link. Its own prefix keeps it apart from any other HMAC
 * made with the same key.
 *
 * @param mixed  $form_id
 * @param mixed  $paid_at the payment the link belongs to
 * @param mixed  $address the record's address, normalised here
 * @param string $key
 * @return string 64 hex characters, '' when any part is missing
 */
function pg_form_paid_link_token($form_id, $paid_at, $address, $key)
{
    $form_id = (int) $form_id;
    $paid_at = (int) $paid_at;
    $address = pg_privacy_normalize_email($address);
    $key = (string) $key;

    if (($form_id <= 0) || ($paid_at <= 0) || ($address === '') || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'paid-form:' . $form_id . ':' . $paid_at . ':' . $address, $key);
}

/**
 * The link for an e-mail, in the language being written.
 *
 * @param int    $form_id
 * @param int    $paid_at
 * @param string $address
 * @return string '' on a site without a key of its own
 */
function pg_form_paid_link_url($form_id, $paid_at, $address)
{
    $token = pg_form_paid_link_token($form_id, $paid_at, $address, pg_encryption_key_own());

    if ($token === '') {
        return '';
    }

    return pg_tr_script_url(URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/open_paid_form.php?f=' . (int) $form_id . '&s=' . $token);
}

/**
 * Reads a link's values from the request. The record is a plain positive
 * whole number, the signature 64 lower-case hex characters; anything else is
 * no link.
 *
 * @param mixed $source $_GET or $_POST
 * @return array|null f (int), s (string)
 */
function pg_form_paid_link_parse($source)
{
    $form_id = is_array($source) ? ($source['f'] ?? null) : null;
    $signature = is_array($source) ? ($source['s'] ?? null) : null;

    if (!is_string($form_id) || (preg_match('/^[1-9][0-9]{0,9}$/D', $form_id) !== 1) || ((string) (int) $form_id !== $form_id)
        || !is_string($signature) || (preg_match('/^[0-9a-f]{64}$/D', $signature) !== 1)) {
        return null;
    }

    return array('f' => (int) $form_id, 's' => $signature);
}

/**
 * Who opens the link. A session only a form opened, or one staff opened with
 * "log in as", is no proof that this is the account's owner. Pure.
 *
 * @param mixed $session   $_SESSION
 * @param bool  $signed_in
 * @param int   $user_id
 * @return array user_id (0 signed out), proven
 */
function pg_form_paid_link_viewer($session, $signed_in, $user_id)
{
    $user_id = $signed_in ? (int) $user_id : 0;

    return array(
        'user_id' => $user_id,
        'proven'  => ($user_id > 0) && !pg_form_account_opened_session($session) && empty($session['software']['logged_in_as_different_user']),
    );
}

/**
 * What a link does now. Whoever is not signed in is told nothing about the
 * record, and every refusal is the same one. Pure.
 *
 * refused:  no link, or nothing for this account
 * sign_in:  signed out
 * sign_out: signed in without a proof
 * give:     the button may give
 * given:    the account has it already
 * broken:   the giving began and did not end, or its folder was left behind
 *
 * @param array|null $link   pg_form_paid_link_parse()
 * @param array      $gift   pg_form_account_fee_gift()
 * @param array      $viewer pg_form_paid_link_viewer()
 * @param string     $key
 * @return string
 */
function pg_form_paid_link_state($link, array $gift, array $viewer, $key)
{
    if ($link === null) {
        return 'refused';
    }

    if ($viewer['user_id'] <= 0) {
        return 'sign_in';
    }

    if (!$viewer['proven']) {
        return 'sign_out';
    }

    $expected = $gift ? pg_form_paid_link_token($link['f'], $gift['paid_at'], $gift['address'], $key) : '';

    if (($expected === '') || !hash_equals($expected, $link['s']) || !$gift['paid'] || ($gift['user_id'] !== $viewer['user_id'])
        || (($gift['owner_id'] > 0) && ($gift['owner_id'] !== $viewer['user_id']))) {
        return 'refused';
    }

    if ($gift['owner_id'] > 0) {
        return ($gift['kept'] || isset($gift['not_given']['folder_left'])) ? 'broken' : 'given';
    }

    if (!$gift['kept']) {
        return 'refused';
    }

    return $gift['waits'] ? 'give' : 'given';
}

/**
 * Gives what waits to the account of the record's address. The record takes
 * the account in one UPDATE that only one request can win, while it is still
 * paid; what is kept is emptied last, so a giving that broke off can be read
 * (pg_form_account_gift_missing()).
 *
 * @param array $gift pg_form_account_fee_gift(), in the state 'give'
 * @return string 'done'; 'broken' when the folder is one left behind, so it
 *                was not given; '' when another request gave it, or the
 *                payment went back
 */
function pg_form_paid_link_give(array $gift)
{
    $record = $gift['record'];
    $form_id = (int) $record['id'];
    $user_id = (int) $gift['user_id'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

    $claim = function () use ($user_id, $form_id) {
        return db_q(
            "UPDATE forms SET user_id = ?
            WHERE (id = ?) AND (user_id = 0) AND (paid_at > 0) AND (gives_waiting IS NOT NULL) AND (" . pg_form_payment_ended_sql('forms') . " = '') AND NOT " . pg_form_payment_taken_back_sql('forms'),
            array((string) $user_id, (string) $form_id))
            && (mysqli_affected_rows(db::$con) === 1);
    };

    if (!pg_record_give_claimed($form_id, $claim)) {
        return '';
    }

    pg_record_likes_forget_own($form_id);

    $not_given = pg_form_gives_column($form_id)['not_given'];
    $form = pg_form_gives_paid_form(array('group' => 0, 'offer' => 0, 'double_opt_in' => 0) + $gift['wait'], $record);

    if ($form['membership']) {
        $contact_id = pg_form_paid_link_contact($user_id, pg_contact_since_of('forms', $form_id, (int) $record['contact_id']), (string) $gift['address']);

        // The payment made the volunteer application, for the record's contact.
        pg_form_contact_part(array('volunteer_programmes' => array()) + $form, array(
            'user_id'             => $user_id,
            'contact_id'          => ($contact_id > 0) ? $contact_id : '',
            'connect'             => true,
            'for_someone_else'    => false,
            'existing_user_found' => false,
            'contact_groups'      => array(),
        ), array(
            'sql'              => ($contact_id > 0) ? '' : "email_address = '" . e($gift['address']) . "', ",
            'opt_in_asked'     => false,
            'sms_opt_in_asked' => false,
            'sms_opt_in'       => '',
        ));
    }

    // A folder deleted since is not written on the account.
    if ($form['private'] && ((int) db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $form['private_folder_id'] . "'") > 0)
        && !pg_form_give_private($form, $user_id)) {
        $not_given['folder_left'] = $form['private_folder_id'];
    }

    pg_form_gives_keep($form_id, (string) $record['reference_code'], $not_given);

    log_activity(pg_log_lang(array(
        'string' => 'The submitted form {var:1} gave what it gives through the link in the payer\'s e-mail.',
        'vars'   => array((string) $record['reference_code']))));

    return isset($not_given['folder_left']) ? 'broken' : 'done';
}

/**
 * The contact a membership is written to: the account's own. An account
 * without one takes the contact the form made, when it has the same address
 * and belongs to no other account.
 *
 * @param int    $user_id
 * @param int    $form_contact_id
 * @param string $address
 * @return int 0 when a new one is needed
 */
function pg_form_paid_link_contact($user_id, $form_contact_id, $address)
{
    $contact_id = (int) db_value(
        "SELECT contacts.id FROM user
        INNER JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . (int) $user_id . "'");

    if ($contact_id > 0) {
        return $contact_id;
    }

    $contact_id = (int) db_value(
        "SELECT contacts.id FROM contacts
        WHERE (contacts.id = '" . (int) $form_contact_id . "') AND " . pg_email_address_sql('contacts.email_address', $address) . "
            AND NOT EXISTS (SELECT 1 FROM user WHERE user.user_contact = contacts.id)");

    if ($contact_id > 0) {
        db_q("UPDATE user SET user_contact = ? WHERE user_id = ?", array((string) $contact_id, (string) (int) $user_id));
    }

    return $contact_id;
}
