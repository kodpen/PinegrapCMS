<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail address of an ERP account beside the one of the contact it is
 * linked to. An account keeps an address of its own, so a contact whose
 * address changes goes on being written to at the old one. Nothing is
 * changed by itself: every place that shows or sends to the account asks
 * pg_erp_address_offered() here whether the two differ, says so, and offers
 * the contact's address with one press.
 *
 * erp_accounts.contact_id says who is linked, never the contact's mirror
 * column. The account's separate invoice address is not read or written.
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
 * The contact's address when the account does not have it, '' when there is
 * nothing to offer: the same address in other letter case or in the other
 * spelling of its domain, and a contact whose address is empty, erased or
 * not an address. Pure.
 *
 * @param mixed $account_email  erp_accounts.email
 * @param mixed $contact_email  contacts.email_address
 * @return string  as it would be written on the account
 */
function pg_erp_address_offered($account_email, $contact_email)
{
    $offered = pg_email_one_spelling(trim((string) $contact_email));

    if (($offered === '') || !filter_var($offered, FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    return (pg_email_fold(pg_email_one_spelling(trim((string) $account_email))) === pg_email_fold($offered)) ? '' : $offered;
}

/**
 * An account's address beside its contact's.
 *
 * @param int $account_id
 * @return array|null  title, own (the account's address), invoice (its
 *                     separate invoice address), offered
 *                     (pg_erp_address_offered()); null when nothing is offered
 */
function pg_erp_account_address($account_id)
{
    $row = db_item("SELECT a.*, c.email_address AS contact_email
        FROM erp_accounts a
        INNER JOIN contacts c ON (c.id = a.contact_id) AND (c.erp_account_id = a.id)
        WHERE a.id = '" . (int) $account_id . "' AND a.contact_id > 0 LIMIT 1");
    $offered = is_array($row) ? pg_erp_address_offered($row['email'], $row['contact_email']) : '';

    return ($offered === '') ? null : array(
        'title' => (string) $row['title'],
        'own' => trim(pg_privacy_shown_address($row['email'])),
        'invoice' => trim((string) ($row['invoice_email'] ?? '')),
        'offered' => $offered,
    );
}

/**
 * Every account whose address is not its contact's, in one query, or those
 * of them among $among. The query leaves out the equal ones;
 * pg_erp_address_offered() decides about the rest, as everywhere else.
 *
 * @param int[]|null $among
 * @return array  account id => ['title', 'own', 'offered']
 */
function pg_erp_account_addresses($among = null)
{
    $among = ($among === null) ? null : array_filter(array_unique(array_map('intval', $among)));

    if ($among === array()) {
        return array();
    }

    // Compared byte for byte: the columns' collation takes é for e.
    $rows = db_items("SELECT a.id, a.title, a.email, c.email_address AS contact_email
        FROM erp_accounts a
        INNER JOIN contacts c ON (c.id = a.contact_id) AND (c.erp_account_id = a.id)
        WHERE a.contact_id > 0 AND c.email_address <> ''
            AND CAST(LOWER(TRIM(COALESCE(a.email, ''))) AS BINARY) <> CAST(LOWER(TRIM(c.email_address)) AS BINARY)"
            . (($among === null) ? '' : " AND a.id IN (" . implode(',', $among) . ")") . "
        ORDER BY a.id");
    $accounts = array();

    foreach ($rows as $row) {
        $offered = pg_erp_address_offered($row['email'], $row['contact_email']);

        if ($offered !== '') {
            $accounts[(int) $row['id']] = array('title' => (string) $row['title'], 'own' => trim(pg_privacy_shown_address($row['email'])), 'offered' => $offered);
        }
    }

    return $accounts;
}

/**
 * Whether the user may change an account: the ERP right without the
 * accountant's read-only one, as validate_erp_access() lets a form through.
 *
 * @param mixed $user  validate_user() row
 * @return bool
 */
function pg_erp_account_address_may_use($user)
{
    return is_array($user) && (((int) ($user['role'] ?? 9) < 3) || (!empty($user['manage_erp']) && empty($user['manage_erp_readonly'])));
}

/**
 * What the notice says. Pure.
 *
 * @param array $address  pg_erp_account_address()
 * @param bool  $invoice  beside an invoice's e-mail: where the account has a
 *                        separate invoice address, only the other mails go to
 *                        the account's own
 * @return string  plain text
 */
function pg_erp_account_address_text(array $address, $invoice = false)
{
    if ($invoice && ($address['invoice'] !== '')) {
        return ($address['own'] === '')
            ? lang(array('string' => 'The account has an invoice address only, and payment reminders are not sent there. The contact\'s address is {var:1}.', 'vars' => $address['offered']))
            : lang(array('string' => 'Invoices go to the account\'s invoice address. Its payment reminders and reconciliation letters go to {var:1}; the contact\'s address is now {var:2}.', 'vars' => array($address['own'], $address['offered'])));
    }

    return ($address['own'] === '')
        ? lang(array('string' => 'The account has no e-mail address. The contact\'s address is {var:1}.', 'vars' => $address['offered']))
        : lang(array('string' => 'The contact\'s address is now {var:1}.', 'vars' => $address['offered']));
}

/**
 * The notice with its button. The button sends the address it shows, so a
 * contact changed in the meantime is not taken over unseen.
 *
 * @param array|null $address  pg_erp_account_address()
 * @param bool       $may_use  pg_erp_account_address_may_use(); without it
 *                             the notice stands without the button
 * @param bool       $invoice  see pg_erp_account_address_text()
 * @param string     $form     id of the form the button sends, '' for the
 *                             one it stands in
 * @return string  HTML, '' when there is nothing to say
 */
function pg_erp_account_address_html($address, $may_use, $invoice = false, $form = '')
{
    if (!is_array($address)) {
        return '';
    }

    return '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-0" data-erp-contact-address>'
        . '<div class="d-flex align-items-start gap-3 min-w-0"><i class="bi bi-envelope-exclamation" aria-hidden="true"></i><span class="min-w-0 text-break">' . h(pg_erp_account_address_text($address, $invoice)) . '</span></div>'
        . ($may_use ? '<button type="submit"' . (($form !== '') ? ' form="' . h($form) . '"' : '') . ' name="contact_address" value="' . h($address['offered']) . '" formnovalidate class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Use this address')) . '</button>' : '')
        . '</div>';
}

/**
 * The button's press: writes the contact's address on the account and
 * nothing else, with the line an edit of the account leaves.
 *
 * @param int   $account_id
 * @param array $user     validate_user() row
 * @param mixed $pressed  the address the button showed
 * @return array  success, text (what to tell), before and after (the
 *                account's address, both '' on a refusal)
 */
function pg_erp_account_address_use($account_id, $user, $pressed)
{
    $refuse = function ($text) {
        return array('success' => false, 'text' => $text, 'before' => '', 'after' => '');
    };

    if (!pg_erp_account_address_may_use($user)) {
        return $refuse(lang('Access denied'));
    }

    $address = pg_erp_account_address($account_id);

    if (($address === null) || !is_string($pressed) || (pg_email_fold(trim($pressed)) !== pg_email_fold($address['offered']))) {
        return $refuse(lang('The address was not changed: the contact or the account has changed in the meantime.'));
    }

    if (db("UPDATE erp_accounts SET email = '" . e($address['offered']) . "', updated_at = '" . time() . "' WHERE id = '" . (int) $account_id . "'") === false) {
        return $refuse(lang('The change could not be saved.'));
    }

    log_activity(pg_log_lang(array('string' => 'erp account ({var:1}) was changed', 'vars' => $address['title'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array(
        'success' => true,
        'text' => lang(array('string' => 'The account\'s e-mail address is now {var:1}.', 'vars' => $address['offered'])),
        'before' => $address['own'],
        'after' => $address['offered'],
    );
}

/**
 * The recipients typed in an e-mail form once the account's address has
 * changed: the old address gives way to the new one and any other stays.
 * Pure.
 *
 * @param string $to      as typed, with commas, semicolons or spaces between
 * @param string $before
 * @param string $after
 * @return string
 */
function pg_erp_address_followed($to, $before, $after)
{
    $kept = array();

    foreach (preg_split('/[\s,;]+/', trim((string) $to), -1, PREG_SPLIT_NO_EMPTY) as $address) {
        $address = (($before !== '') && (pg_email_fold(pg_email_one_spelling($address)) === pg_email_fold(pg_email_one_spelling($before)))) ? $after : $address;
        $kept[pg_email_fold($address)] = $address;
    }

    return implode(', ', $kept);
}

/**
 * Which address an account was told of, short enough to say nothing about
 * it: the audit trail keeps its lines for good, and an address has no place
 * there. Pure.
 *
 * @param string $address
 * @param string $key  the site's key
 * @return string  4 hex digits
 */
function pg_erp_address_mark($address, $key)
{
    return substr(hash_hmac('sha256', 'erp_account_address:' . pg_email_fold(trim((string) $address)), (string) $key), 0, 4);
}

/**
 * The accounts the overdue digest names: those behind its documents whose
 * address is not the contact's and that it has not named with this address
 * before. What was named is read from the audit trail, which keeps its lines
 * for good; without the trail none is named, rather than all of them on
 * every run.
 *
 * @param array $rows  the documents the digest lists
 * @return array  pg_erp_account_addresses()
 */
function pg_erp_account_addresses_untold($rows)
{
    $accounts = erp_audit_ready() ? pg_erp_account_addresses(array_column($rows, 'account_id')) : array();

    if (!$accounts) {
        return array();
    }

    $told = db_items("SELECT object_id, detail FROM erp_audit_log WHERE id IN (
        SELECT MAX(id) FROM erp_audit_log
        WHERE object_type = 'account' AND object_id IN (" . implode(',', array_keys($accounts)) . ") AND event = 'erp.account.address_told'
        GROUP BY object_id)");

    // An unread trail answers no rows too, and would have all of them named again.
    return (mysqli_errno(db::$con) === 0) ? pg_erp_account_addresses_new($accounts, $told, (string) ENCRYPTION_KEY) : array();
}

/**
 * The accounts without those last told of with the same address. Pure.
 *
 * @param array  $accounts  pg_erp_account_addresses()
 * @param array  $told      rows with object_id and detail
 * @param string $key
 * @return array
 */
function pg_erp_account_addresses_new(array $accounts, array $told, $key)
{
    foreach ($told as $row) {
        $id = (int) $row['object_id'];
        $detail = json_decode((string) $row['detail'], true);

        if (isset($accounts[$id]) && is_array($detail) && (($detail['mark'] ?? '') === pg_erp_address_mark($accounts[$id]['offered'], $key))) {
            unset($accounts[$id]);
        }
    }

    return $accounts;
}

/**
 * Keeps on the audit trail that the digest named these accounts.
 *
 * @param array $accounts  pg_erp_account_addresses_untold()
 * @return void
 */
function pg_erp_account_addresses_told(array $accounts)
{
    foreach ($accounts as $id => $account) {
        erp_audit_write(array(
            'event' => 'erp.account.address_told',
            'object_type' => 'account',
            'object_id' => $id,
            'label' => $account['title'],
            'detail' => array('mark' => pg_erp_address_mark($account['offered'], (string) ENCRYPTION_KEY)),
        ));
    }
}

/**
 * The digest's part about them. The addresses stay in the panel: the digest
 * goes to whoever is on its list.
 *
 * @param array $accounts  pg_erp_account_addresses_untold()
 * @return string  HTML of the mail, '' for none
 */
function pg_erp_account_addresses_digest_html(array $accounts)
{
    $lines = '';

    foreach ($accounts as $id => $account) {
        $lines .= '
        <p style="font-size: 14px; margin: 0 0 4px 0;"><a href="' . h(URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . (int) $id) . '">' . h($account['title']) . '</a>'
            . (($account['own'] === '') ? ' (' . h(lang('no e-mail address')) . ')' : '') . '</p>';
    }

    return ($lines === '') ? '' : '
        <p style="font-size: 14px; color: #555555;">' . h(lang('The e-mail address of these accounts is not the one their contact has now. Reminders go to the account\'s address; open the account to use the contact\'s. Each is named here once.')) . '</p>' . $lines;
}
