<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form or an order opens, on a site set not to say whether an
 * e-mail address has an account (account_existence.php): nobody is signed in,
 * the set password link goes by an e-mail of its own, and every address is
 * told one sentence. Loaded where an account is opened or its sentence is
 * drawn, not by functions.php.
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
 * Whether the visitor of this request is told nothing about an address's
 * account: the setting is on, and they are not staff, who see accounts in
 * the panel anyway.
 *
 * @return bool
 */
function pg_account_opening_quiet()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');

    return pg_account_existence_hidden() && !pg_user_has_panel_access();
}

/**
 * Whether a form that asked for an account answers the typed address as it
 * answers every other. The address of the visitor's own account, which they
 * are signed in to, is answered as always.
 *
 * @param string $email_address the submitter's
 * @return bool
 */
function pg_account_opening_form_quiet($email_address)
{
    return ((string) $email_address !== '')
        && pg_account_opening_quiet()
        && (!USER_LOGGED_IN || pg_cf_email_is_someone_else($email_address, array(USER_EMAIL_ADDRESS)));
}

/**
 * The same for the message a form shows in place of a next page that is only
 * for those who signed in: it opens accounts and signs nobody in.
 *
 * @param int $form_page_id
 * @return bool
 */
function pg_account_opening_form_page_quiet($form_page_id)
{
    return pg_account_opening_quiet()
        && ((int) db_value("SELECT auto_registration FROM custom_form_pages WHERE page_id = '" . (int) $form_page_id . "'") === 1);
}

/**
 * The session's note after a form or an order that asked for an account: the
 * same for every address, so it keeps none. A page tells it once, as a
 * kiosk's (pg_form_account_note()).
 *
 * @return array
 */
function pg_account_opening_note()
{
    return array('kiosk' => true, 'one_answer' => true, 'asked' => true);
}

/**
 * Whether a note is one that says the same for every address. Pure.
 *
 * @param mixed $entry pg_form_account_note(), pg_order_receipt_new_account()
 * @return bool
 */
function pg_account_opening_one_answer($entry)
{
    return is_array($entry) && !empty($entry['one_answer']);
}

/**
 * Mails the set password link of an account that was opened, once the visitor
 * has the answer.
 *
 * @param array $entry   email_address and user_id; without them nothing is sent
 * @param int[] $records the records the link gives to the account
 *                       (pg_form_record_link_keep())
 * @return array the note the session keeps
 */
function pg_account_opening_hand_over(array $entry, array $records = array())
{
    $url = !empty($entry['user_id']) ? pg_set_password_link((int) $entry['user_id']) : '';

    if ($url !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_record_account.php');
        $email_address = (string) $entry['email_address'];
        $user_id = (int) $entry['user_id'];

        pg_form_account_after_answer(function () use ($email_address, $url, $user_id, $records) {
            pg_form_record_link_keep($user_id, $email_address, $url, $records);
            pg_form_account_link_mail($email_address, $url);
        });
    }

    return pg_account_opening_note();
}

/**
 * The one sentence, for an address that has an account, one that has none, one
 * that was not proven and a blocked one. Plain text.
 *
 * @return string
 */
function pg_account_opening_sentence()
{
    return lang('If we opened an account for your e-mail address, the link to set your password is in a separate e-mail to that address.');
}

/**
 * That sentence for the page or the sender's copy of the form drawn now; a
 * page takes the note out of the session.
 *
 * @param int $form_id the submitted form (forms.id)
 * @return string plain text, '' for none
 */
function pg_account_opening_form_told($form_id)
{
    if (!pg_cf_new_account_for_submitter()) {
        return '';
    }

    return pg_account_opening_one_answer(pg_form_account_note('custom_form_auto_registration', (int) $form_id, !pg_cf_new_account_mailing()))
        ? pg_account_opening_sentence()
        : '';
}

/**
 * That sentence for the receipt drawn now, the page or the customer's copy;
 * never the store's, which names an account that was opened.
 *
 * @return string plain text, '' for none
 */
function pg_account_opening_order_told()
{
    if (pg_order_receipt_audience() === 'store') {
        return '';
    }

    $entry = pg_order_receipt_new_account();

    if (($entry === null) && (pg_order_receipt_audience() === 'screen')) {
        $entry = pg_form_account_note('auto_registration', 0, true);
    }

    return (pg_account_opening_one_answer($entry) && !empty($entry['asked'])) ? pg_account_opening_sentence() : '';
}

/**
 * The sentence in the place and the look of the "New Account" block
 * (pg_cf_new_account_html(), pg_order_new_account_block()). Pure but for
 * lang().
 *
 * @param string $told
 * @param bool   $html
 * @return string '' for no sentence
 */
function pg_account_opening_block($told, $html)
{
    if ((string) $told === '') {
        return '';
    }

    return $html
        ? '<div class="account heading" style="margin-top: 1em">' . h(lang('New Account')) . '</div>' . "\n" . '<div class="account data"><p>' . h($told) . '</p></div>'
        : "\n\n" . lang('New Account') . ':' . "\n" . '-------------------------' . "\n" . $told;
}

/**
 * The sentence above a form's record whose layout knows nothing of it, in the
 * look of the one a kiosk's page shows. Pure.
 *
 * @param string $told
 * @return string HTML, '' for no sentence
 */
function pg_account_opening_alert($told)
{
    return ((string) $told === '')
        ? ''
        : '<div class="alert alert-info pg-form-told" role="status">' . h($told) . '</div>'; /* @pg-site-output */
}

/**
 * The sentence among the messages a receipt's own layout prints. Pure.
 *
 * @param string $told
 * @return array HTML by key, empty for no sentence
 */
function pg_account_opening_messages($told)
{
    return ((string) $told === '') ? array() : array('new_account' => '<p>' . h($told) . '</p>');
}

/**
 * A form's record as the visitor who has just sent it signed out sees it: no
 * account is named as its submitter.
 *
 * @param array $row the record's row, after its access was checked
 * @return array
 */
function pg_account_opening_record_shown(array $row)
{
    $codes = $_SESSION['software']['submitted_form_reference_codes'] ?? null;

    // The administrator's copy is drawn in the sender's request too.
    if (USER_LOGGED_IN || pg_tr_suspend() || !is_array($codes) || !in_array((string) ($row['reference_code'] ?? ''), array_map('strval', $codes), true) || !pg_account_opening_quiet()) {
        return $row;
    }

    foreach (array('submitter', 'submitter_badge', 'submitter_badge_label', 'user_id') as $name) {
        if (array_key_exists($name, $row)) {
            $row[$name] = '';
        }
    }

    return $row;
}

/**
 * Whether the receipt drawn now reads the same whatever account the billing
 * address has: the customer's copy of a guest's order, and the page unless
 * the order's own account is signed in. What the order gave then stands in an
 * e-mail of its own (pg_account_opening_order_mail()).
 *
 * @param int $order_id
 * @return bool
 */
function pg_account_opening_same_receipt($order_id)
{
    if (pg_order_receipt_audience() !== 'screen') {
        return (pg_order_receipt_audience() === 'customer') && pg_account_opening_one_answer(pg_order_receipt_new_account());
    }

    if (!pg_account_opening_quiet()) {
        return false;
    }

    if (!USER_LOGGED_IN) {
        return true;
    }

    $order = db_item(
        "SELECT id, user_id, contact_id" . (pg_schema_has('orders', 'type') ? ", type" : ", '' AS type") . "
        FROM orders
        WHERE id = '" . (int) $order_id . "'");

    return !is_array($order) || (pg_order_rights_user_id($order) !== (int) USER_ID);
}

/**
 * What a completion is told of a guest's order on such a site
 * (pg_order_complete()'s new_account).
 *
 * @param array $account pg_order_auto_register()'s account, array() for none
 * @param bool  $asked   the order asked for an account
 * @return array
 */
function pg_account_opening_order_entry(array $account, $asked)
{
    return array('one_answer' => true, 'asked' => (bool) $asked) + $account;
}

/**
 * The e-mail of what the receipt leaves out: the new account's link, the
 * member number and where the membership opens, or that what was bought is not
 * open yet. Sent to the billing address alone, once the visitor has the
 * answer; none when there is nothing of it, or when the order holds no
 * billing e-mail address.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @param string     $email_address the billing e-mail
 * @param array      $entry         pg_account_opening_order_entry()
 * @return void
 */
function pg_account_opening_order_mail($order_id, $order_number, $email_address, array $entry)
{
    if (trim((string) $email_address) === '') {
        return;
    }

    $order_id = (int) $order_id;
    $url = !empty($entry['user_id']) ? pg_set_password_link((int) $entry['user_id']) : '';
    $audience = pg_order_receipt_audience();
    pg_order_receipt_audience('customer');

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
        // The lines gave their days before this e-mail is drawn.
        pg_order_receipt_before_lines(true);
        $notes = pg_order_receipt_notes($order_id);
        $waits = pg_order_access_waiting($order_id)['reason'] !== '';
    } finally {
        pg_order_receipt_before_lines(false);
        pg_order_receipt_audience($audience);
    }

    // The buyer reads it: the language they ordered in, else the site's.
    list($subject, $parts, $number) = pg_site_lang(function () use ($url, $entry, $notes, $waits) {
        return array(
            ($url !== '') ? lang('New Account') : lang('What you bought'),
            pg_account_opening_order_mail_parts(
                ($url !== '') ? trim(pg_cf_new_account_plain_text($entry['email_address'], $url, true)) : '',
                // Every line of an order carries the same number and place.
                ($notes['members'] !== array()) ? trim(pg_order_receipt_member_text($notes, key($notes['members']))) : '',
                $waits),
            lang('Order Number'));
    }, true);

    if ($parts === array()) {
        return;
    }

    $mail = array(
        'to' => $email_address,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject . ' - ' . $number . ' ' . $order_number,
        'format' => 'plain_text',
        'body' => $number . ': ' . $order_number . "\n\n" . implode("\n\n", $parts),
        // Kept out of the failure log and the delivery-failed notice.
        'secret' => ($url !== ''),
        'source' => 'order:' . $order_id,
        'queue' => true);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_record_account.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');
    $user_id = (int) ($entry['user_id'] ?? 0);

    pg_form_account_after_answer(function () use ($mail, $order_id, $user_id, $url) {
        if ($url !== '') {
            pg_form_record_link_keep($user_id, $mail['to'], $url, pg_order_made_forms_unnamed($order_id));
        }

        email($mail);
    });
}

/**
 * The paragraphs of that e-mail. Pure but for lang().
 *
 * @param string $account the new account and its link, '' for none
 * @param string $member  the membership's line, '' for none
 * @param bool   $waits   what was bought is not open yet
 * @return string[]
 */
function pg_account_opening_order_mail_parts($account, $member, $waits)
{
    return array_values(array_filter(array(
        (string) $account,
        (string) $member,
        $waits ? lang('What you bought is not open yet. The shop has been told; write to them with your order number if it takes long.') : '',
    ), 'strlen'));
}
