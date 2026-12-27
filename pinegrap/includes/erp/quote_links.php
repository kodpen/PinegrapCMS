<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - guest links of sales quotes (erp_quote_links, 2026.11.0 step
 * 11.0.64).
 *
 * A customer without an account opens a quote by link (erp_quote.php), reads
 * it and accepts it with a drawn signature, declines it or asks for a change
 * (includes/erp/quote_answers.php). Only the SHA-256 of the link's
 * token is kept, with its first six characters as a hint; the token itself
 * is shown once, on the quote screen or in the e-mail it goes out in.
 *
 * One live link per quote: issuing a new one revokes the earlier ones. A
 * link runs to the end of the quote's valid_until day as it stands, and every
 * open of the page asks the quote again (erp_quote_state(),
 * erp_quote_status_refusal()), so an expired, invoiced, cancelled or
 * rejected quote is never accepted through an old link. Acceptance keeps
 * the signature evidence in erp_signatures and moves the status with the
 * panel's writer (erp_quote_set_status()); never a bare status flip. Rows
 * are never deleted: who issued which link, and when, stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the 11.0.64 table is there.
 *
 * @return bool
 */
function erp_quote_links_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_quote_links', 'revoked_at')
            && erp_quotes_ready();
    }

    return $ready;
}

/**
 * Whether a string has the shape of a link token (pg_short_link_new_token():
 * 43 URL-safe base64 characters). Pure.
 *
 * @param mixed $token
 * @return bool
 */
function erp_quote_link_token_shape($token)
{
    return is_string($token) && (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) === 1);
}

/**
 * What is kept of a token: its SHA-256 and its first six characters. Pure.
 *
 * @param string $token
 * @return array hash, hint
 */
function erp_quote_link_token_parts($token)
{
    return array('hash' => hash('sha256', (string) $token), 'hint' => substr((string) $token, 0, 6));
}

/**
 * The last second of the day a quote's valid_until names, in the site's
 * zone; 0 when the quote has no date. Pure but for the zone.
 *
 * @param string $valid_until Y-m-d
 * @return int
 */
function erp_quote_link_expires_at($valid_until)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $valid_until, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return 0;
    }

    return (int) mktime(23, 59, 59, (int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

/**
 * The last second a quote's guest links accept it: the end of its valid
 * until day as it stands now, 0 for a quote without a date. A date moved on
 * after a link was made (an edit, or Open again, which gives an expired
 * quote a new run) moves the link with it; the row's expires_at keeps the
 * date at issue as a record. Pure but for the zone.
 *
 * @param array $quote  From erp_quote()
 * @return int
 */
function erp_quote_link_runs_until(array $quote)
{
    return erp_quote_link_expires_at((string) ($quote['valid_until'] ?? ''));
}

/**
 * What the page says of a quote past its valid until day.
 *
 * @param string $date the day as the page writes it, '' when there is none
 * @return string
 */
function erp_quote_link_expired_text($date)
{
    return ((string) $date !== '')
        ? lang(array('string' => 'This quote was valid until {var:1}. Please ask us for a new one.', 'vars' => (string) $date))
        : lang('This quote can no longer be accepted through this link.');
}

/**
 * Where a link stands now, against the quote as it is now.
 *
 *   revoked   a newer link replaced it, or staff took it back
 *   used      the customer accepted through it, and the quote still
 *             stands accepted or invoiced
 *   declined  the customer declined the quote through it, and it still
 *             stands rejected
 *   expired   past the end of the quote's valid until day
 *   accepted  the quote was accepted another way
 *   closed    the quote was changed after the customer signed it, or is
 *             expired, invoiced, cancelled or rejected, or
 *             it was signed once and opened again (one signature per
 *             document, so a second one would be refused)
 *   open      the customer may accept
 *
 * Pure but for erp_quote_state()'s today.
 *
 * @param array $link   erp_quote_links row
 * @param array $quote  From erp_quote()
 * @param int   $now
 * @return string
 */
function erp_quote_link_state(array $link, array $quote, $now)
{
    if ((int) ($link['revoked_at'] ?? 0) > 0) {
        return 'revoked';
    }

    // Signed, then changed on the panel: the customer never accepted what the
    // quote says now, whatever staff marked it, and is not thanked for it.
    if (!empty($quote['signed_changed'])) {
        return 'closed';
    }

    // A used link says "accepted" only while the quote stands accepted, or
    // went on to an invoice from there; a quote cancelled or rejected since
    // reads as closed, as the page would otherwise thank the customer for an
    // acceptance the quote no longer carries. An acceptance leaves a
    // signature: a used link without one was used to decline.
    if ((int) ($link['used_at'] ?? 0) > 0) {
        $now_state = erp_quote_state($quote);

        if (($now_state === 'rejected') && empty($quote['signed'])) {
            return 'declined';
        }

        return in_array($now_state, array('accepted', 'invoiced'), true) ? 'used' : 'closed';
    }

    $expires = erp_quote_link_runs_until($quote);

    if (($expires > 0) && ((int) $now > $expires)) {
        return 'expired';
    }

    $state = erp_quote_state($quote);

    if ($state === 'accepted') {
        return 'accepted';
    }

    if (($state !== 'open') || !empty($quote['signed']) || (erp_quote_status_refusal($quote, 'accepted') !== '')) {
        return 'closed';
    }

    return 'open';
}

/**
 * The quote a link works on, with 'signed' set when it already carries the
 * customer's signature and 'signed_changed' when it was changed after that,
 * as erp_quote_link_state() asks.
 *
 * @param int $quote_id
 * @return array|null
 */
function erp_quote_link_quote($quote_id)
{
    $quote = erp_quote($quote_id);

    if ($quote !== null) {
        $signature = function_exists('erp_signature') ? erp_signature('quote', (int) $quote['id']) : null;
        $quote['signed'] = ($signature !== null) ? 1 : 0;
        $quote['signed_changed'] = (($signature !== null) && (erp_signature_document_matches($signature, $quote) === false)) ? 1 : 0;
    }

    return $quote;
}

/**
 * The address a token opens.
 *
 * @param string $token
 * @return string
 */
function erp_quote_link_url($token)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/erp_quote.php?t=' . $token;
}

/**
 * A guest link that opens in the account's document language, as the quote's
 * e-mail and PDF are written; in the site's own language it stays as it is.
 *
 * @param string $url         erp_quote_link_url()
 * @param int    $account_id
 * @return string
 */
function erp_quote_link_for_account($url, $account_id)
{
    return pg_tr_script_url($url, pg_tr_request_language(erp_account_language($account_id)));
}

/**
 * A day on the quote's page, in the form of the page's language: the quote's
 * e-mail and PDF write it the same way (erp_document_date()).
 *
 * @param string $date  Y-m-d
 * @return string
 */
function erp_quote_page_date($date)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');
    $worded = pg_paper_date((string) $date);

    return ($worded !== '') ? $worded : (string) prepare_form_data_for_output((string) $date, 'date', false, pg_sw_default_date_format('date'));
}

/**
 * The link row a token names, or null: a wrong shape, an unknown hash or a
 * stored hash that differs all read the same.
 *
 * @param mixed $token
 * @return array|null
 */
function erp_quote_link_for_token($token)
{
    if (!erp_quote_links_ready() || !erp_quote_link_token_shape($token)) {
        return null;
    }

    $parts = erp_quote_link_token_parts($token);
    $row = db_item("SELECT * FROM erp_quote_links WHERE token_hash = '" . escape($parts['hash']) . "' LIMIT 1");

    if (!is_array($row) || !hash_equals((string) $row['token_hash'], $parts['hash'])) {
        return null;
    }

    return $row;
}

/**
 * The quote's live link (neither revoked nor used), newest first, or null.
 *
 * @param int $quote_id
 * @return array|null
 */
function erp_quote_link_live($quote_id)
{
    if (!erp_quote_links_ready()) {
        return null;
    }

    $row = db_item("SELECT l.*, u.user_username AS created_by_name
        FROM erp_quote_links l
        LEFT JOIN user u ON u.user_id = l.created_by
        WHERE l.quote_id = '" . (int) $quote_id . "' AND l.revoked_at = 0 AND l.used_at = 0
        ORDER BY l.id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Takes back every live link of a quote but the one kept. The rows stay.
 *
 * @param int $quote_id
 * @param int $keep_id  a link left live (the one an e-mail has just carried), 0 for none
 * @return bool
 */
function erp_quote_link_revoke($quote_id, $keep_id = 0)
{
    if (!erp_quote_links_ready()) {
        return false;
    }

    return db("UPDATE erp_quote_links SET revoked_at = UNIX_TIMESTAMP()
        WHERE quote_id = '" . (int) $quote_id . "' AND revoked_at = 0 AND used_at = 0"
        . (((int) $keep_id > 0) ? " AND id <> '" . (int) $keep_id . "'" : '')) !== false;
}

/**
 * Takes back one link of a quote, the one an e-mail that was not sent
 * would have carried. The row stays.
 *
 * @param int $quote_id
 * @param int $link_id
 * @return bool
 */
function erp_quote_link_drop($quote_id, $link_id)
{
    if (!erp_quote_links_ready() || ((int) $link_id <= 0)) {
        return false;
    }

    return db("UPDATE erp_quote_links SET revoked_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $link_id . "' AND quote_id = '" . (int) $quote_id . "' AND revoked_at = 0") !== false;
}

/**
 * The Site Log line of a new guest link.
 *
 * @param string $full_number
 * @return void
 */
function erp_quote_link_log_issued($full_number)
{
    log_activity(lang(array('string' => 'erp quote ({var:1}) got a new guest link', 'vars' => (string) $full_number)), (string) ($_SESSION['sessionusername'] ?? 'ERP'));
}

/**
 * Issues a new link for an open quote; the earlier live links are revoked
 * first. The token is returned once and never kept.
 *
 * With $replace false the earlier links stay live: the caller revokes them
 * once the new link has reached the customer (erp_quote_link_revoke() with
 * the new id kept), or drops the new one when it has not
 * (erp_quote_link_drop()), so a failed e-mail never kills the link the
 * customer holds.
 *
 * @param int  $quote_id
 * @param int  $user_id
 * @param bool $replace
 * @return array ['success' => bool, 'error' => string, 'token' => string, 'id' => int]
 */
function erp_quote_link_issue($quote_id, $user_id, $replace = true)
{
    $fail = function ($message) {
        return array('success' => false, 'error' => $message, 'token' => '', 'id' => 0);
    };

    if (!erp_quote_links_ready()) {
        return $fail(lang('Guest links of quotes come with the software update; run the update to use them.'));
    }

    $quote = erp_quote_link_quote($quote_id);

    if ($quote === null) {
        return $fail(lang('The quote could not be found.'));
    }

    if (!empty($quote['signed'])) {
        return $fail(lang('The quote is signed already, so it cannot be sent as a guest link.'));
    }

    if ((erp_quote_state($quote) !== 'open') || (erp_quote_status_refusal($quote, 'accepted') !== '')) {
        return $fail(lang('Only an open quote can be sent as a guest link.'));
    }

    $token = pg_short_link_new_token();
    $parts = erp_quote_link_token_parts($token);

    if ($replace) {
        erp_quote_link_revoke((int) $quote['id']);
    }

    $written = db("INSERT INTO erp_quote_links SET
            quote_id = '" . (int) $quote['id'] . "',
            token_hash = '" . escape($parts['hash']) . "',
            token_hint = '" . escape($parts['hint']) . "',
            expires_at = '" . erp_quote_link_expires_at((string) $quote['valid_until']) . "',
            created_at = UNIX_TIMESTAMP(),
            created_by = '" . (int) $user_id . "'");

    if ($written === false) {
        return $fail(lang('The guest link could not be made.'));
    }

    $link_id = (int) mysqli_insert_id(db::$con);

    // A link that waits for its e-mail is logged by the caller once it has gone.
    if ($replace) {
        erp_quote_link_log_issued((string) $quote['full_number']);
    }

    return array('success' => true, 'error' => '', 'token' => $token, 'id' => $link_id);
}

/**
 * What a signing form posts back of the quote it showed, as one hash: what
 * the signature binds, the notes printed above the form included.
 *
 * @param array $quote  From erp_quote()
 * @return string  64 hex characters
 */
function erp_quote_shown_hash(array $quote)
{
    return erp_signature_document_hash_quote($quote);
}

/**
 * Whether the quote the page showed is the quote as it stands now: the page
 * posts back the hash of what it printed (erp_quote_shown_hash()), and a
 * line, a price, a date or the notes changed on the panel since then make
 * them differ.
 *
 * @param mixed $shown_hash  The posted hash
 * @param array $quote       From erp_quote()
 * @return bool
 */
function erp_quote_link_shown_matches($shown_hash, array $quote)
{
    if (!is_string($shown_hash) || (preg_match('/^[0-9a-f]{64}$/', $shown_hash) !== 1)) {
        return false;
    }

    return hash_equals(erp_quote_shown_hash($quote), $shown_hash);
}

/**
 * Roll back a quote signature's transaction, and the signature with it.
 *
 * The drawing's path is read before the rollback takes its files row away.
 * The rows and the drawing are then deleted again by hand for a table that
 * is still MyISAM, which a rollback leaves standing; on InnoDB these find
 * nothing to change.
 *
 * @param array|null $stored  erp_signature_store()'s answer, or null when nothing was kept
 * @return void
 */
function erp_quote_signature_undo($stored)
{
    $file_id = is_array($stored) ? (int) $stored['record']['file_id'] : 0;
    $file = is_array($stored) ? erp_archive_file('quote_signature', (int) $stored['record']['doc_id']) : null;
    $file_path = (is_array($file) && ((int) $file['id'] === $file_id)) ? (string) $file['path'] : '';

    erp_tx_rollback();

    if (is_array($stored)) {
        db("DELETE FROM erp_signatures WHERE id = '" . (int) $stored['record']['id'] . "'");
        db("DELETE FROM files WHERE id = '" . $file_id . "'");

        if ($file_path !== '') {
            @unlink($file_path);
        }
    }
}

/**
 * Keep the signature the customer drew on Edit Sales Quote and accept the
 * quote, as erp_quote_link_accept() does for the guest link: one
 * transaction under the quote's row lock, so a Cancel or an invoice pressed
 * in the same instant waits, or is waited for, and the state is read after
 * it. A refused move rolls the signature back: none stays on a quote that
 * did not become accepted.
 *
 * @param int    $quote_id
 * @param string $png          From pg_signature_png_from_data_url()
 * @param string $signer_name
 * @param string $shown_hash   erp_quote_shown_hash() of the quote the screen showed
 * @param int    $user_id
 * @return array ['success' => bool, 'error' => string, 'record' => array|null]
 */
function erp_quote_panel_sign($quote_id, $png, $signer_name, $shown_hash, $user_id)
{
    if (!is_string($png) || ($png === '')) {
        return array('success' => false, 'error' => lang('The signature could not be read. Sign again.'), 'record' => null);
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error(), 'record' => null);
    }

    $stored = null;

    $fail = function ($message) use (&$stored) {
        erp_quote_signature_undo($stored);

        return array('success' => false, 'error' => $message, 'record' => null);
    };

    db("SELECT id FROM erp_quotes WHERE id = '" . (int) $quote_id . "' LIMIT 1 FOR UPDATE");

    $quote = erp_quote((int) $quote_id);

    if ($quote === null) {
        return $fail(lang('The quote could not be found.'));
    }

    $state = erp_quote_state($quote);

    if (!in_array($state, array('open', 'expired', 'accepted'), true)) {
        return $fail(lang('Only an open or accepted quote can be signed.'));
    }

    if (!erp_quote_link_shown_matches($shown_hash, $quote)) {
        return $fail(lang('The quote was changed after this page was opened. Read it again before signing.'));
    }

    $signature = erp_signature_store('quote', (int) $quote['id'], $png, array(
        'signer_name' => $signer_name,
        'document_hash' => erp_signature_document_hash_quote($quote),
        'label' => (string) $quote['full_number'],
        'user_id' => (int) $user_id,
    ));

    if (!$signature['success']) {
        return $fail($signature['error']);
    }

    $stored = $signature;

    // An accepted quote is only signed; any other is accepted with it, and
    // a move refused under the lock takes the signature back out.
    if ($state !== 'accepted') {
        $moved = erp_quote_set_status((int) $quote['id'], 'accepted', (int) $user_id);

        if (!$moved['success']) {
            return $fail($moved['error']);
        }
    }

    if (!erp_tx_commit()) {
        return $fail(lang('The signature could not be saved.'));
    }

    return array('success' => true, 'error' => '', 'record' => $stored['record']);
}

/**
 * The customer accepts through a link: the link is claimed (used_at) so a
 * second submit does nothing, the drawing is kept with its evidence, and the
 * quote is accepted by the panel's writer, all in one transaction under the
 * quote's row lock. A refused step, the status move included, rolls back
 * the claim and the signature.
 *
 * The signature binds the quote the page showed: when it was changed on the
 * panel after the page was opened, the customer is sent back to read it
 * again instead of signing figures they never saw.
 *
 * @param string $token
 * @param string $png          From pg_signature_png_from_data_url()
 * @param string $signer_name
 * @param string $shown_hash   erp_quote_shown_hash() of the quote the page printed
 * @return array ['success' => bool, 'error' => string]
 */
function erp_quote_link_accept($token, $png, $signer_name, $shown_hash)
{
    $refuse = function ($message) {
        return array('success' => false, 'error' => $message);
    };

    $found = erp_quote_link_for_token($token);

    if ($found === null) {
        return $refuse(lang('This quote can no longer be accepted through this link.'));
    }

    if (!is_string($png) || ($png === '')) {
        return $refuse(lang('The signature could not be read. Sign again.'));
    }

    // The claim, the signature row and the status move are one transaction
    // under the quote's row lock, as erp_quote_to_invoice() takes it: a
    // cancel or an invoice pressed in the same instant waits, or is waited
    // for, and the state below is read after it. A move refused all the
    // same rolls everything back, so no signature stays on a quote the
    // customer was told is closed. The lock is the transaction's first
    // statement: a plain read before it would fix the snapshot, and a quote
    // saved while this request waits would be signed by its old lines.
    if (!erp_tx_begin()) {
        return $refuse(erp_tx_error());
    }

    $stored = null;
    $link_id = 0;

    $fail = function ($message) use (&$stored, &$link_id) {
        erp_quote_signature_undo($stored);

        if ($link_id > 0) {
            db("UPDATE erp_quote_links SET used_at = 0 WHERE id = '" . (int) $link_id . "'");
        }

        return array('success' => false, 'error' => $message);
    };

    $quote_id = (int) $found['quote_id'];

    db("SELECT id FROM erp_quotes WHERE id = '" . $quote_id . "' LIMIT 1 FOR UPDATE");

    $link = erp_quote_link_for_token($token);
    $quote = ($quote_id > 0) ? erp_quote_link_quote($quote_id) : null;

    if (($link === null) || ($quote === null) || (erp_quote_link_state($link, $quote, time()) !== 'open')) {
        return $fail(lang('This quote can no longer be accepted through this link.'));
    }

    $refusal = erp_quote_status_refusal($quote, 'accepted');

    if ($refusal !== '') {
        return $fail($refusal);
    }

    if (!erp_quote_link_shown_matches($shown_hash, $quote)) {
        return $fail(lang('The quote was changed after this page was opened. Read it again before signing.'));
    }

    $claimed = db("UPDATE erp_quote_links SET used_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $link['id'] . "' AND used_at = 0 AND revoked_at = 0");

    if (($claimed === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return $fail(lang('This quote can no longer be accepted through this link.'));
    }

    $link_id = (int) $link['id'];

    $signature = erp_signature_store('quote', (int) $quote['id'], $png, array(
        'signer_name' => $signer_name,
        'document_hash' => erp_signature_document_hash_quote($quote),
        'label' => (string) $quote['full_number'],
        'user_id' => 0,
    ));

    if (!$signature['success']) {
        return $fail($signature['error']);
    }

    $stored = $signature;

    $moved = erp_quote_set_status((int) $quote['id'], 'accepted', 0);

    if (!$moved['success']) {
        // The panel's refusal speaks to staff; the customer is told the link
        // no longer accepts, as the page then shows it.
        return $fail(lang('This quote can no longer be accepted through this link.'));
    }

    if (!erp_tx_commit()) {
        return $fail(lang('The signature could not be saved.'));
    }

    erp_event_quote((int) $quote['id'], 'erp.quote.signed');
    // The bell keeps the amount as text: written as the panel writes figures,
    // while the customer's page is in the site's language.
    pg_staff_lang(function () use ($quote) {
        return erp_alert_quote_signed((int) $quote['id']);
    });

    log_activity(pg_log_lang(array(
        'string' => 'erp quote ({var:1}) was signed by {var:2} through its guest link',
        'vars' => array((string) $quote['full_number'], (string) $stored['record']['signer_name']),
    )), 'ERP');

    return array('success' => true, 'error' => '');
}

/**
 * E-mail the quote, with a new guest link in it when one is asked for. The
 * new link replaces the live one only once the e-mail has gone: a refused
 * address or a failed send drops it and leaves the customer's earlier link
 * working. The quote's screen and a change made in the Workspace send it here.
 *
 * @param int    $quote_id
 * @param string $to
 * @param string $subject    '' for the usual one
 * @param string $message    '' for the usual one
 * @param int    $user_id
 * @param bool   $with_link
 * @return array success, error, linked (it went with a link), had_link (one
 *               worked before it), link_dropped (it did not go, nor the link)
 */
function erp_quote_mail_send_linked($quote_id, $to, $subject, $message, $user_id, $with_link)
{
    $answer = array('success' => false, 'error' => '', 'linked' => false, 'had_link' => false, 'link_dropped' => false);
    $link_url = '';
    $link_id = 0;

    if ($with_link) {
        $answer['had_link'] = (erp_quote_link_live($quote_id) !== null);
        $issued = erp_quote_link_issue($quote_id, $user_id, false);

        if (!$issued['success']) {
            return array('error' => (string) $issued['error']) + $answer;
        }

        $link_url = erp_quote_link_url($issued['token']);
        $link_id = (int) $issued['id'];
    }

    $sent = erp_quote_mail_send($quote_id, $to, $subject, $message, $user_id, $link_url);

    if (!$sent['success']) {
        if ($link_id > 0) {
            erp_quote_link_drop($quote_id, $link_id);
        }

        return array('error' => (string) $sent['error'], 'link_dropped' => ($link_id > 0)) + $answer;
    }

    if ($link_id > 0) {
        erp_quote_link_revoke($quote_id, $link_id);
        erp_quote_link_log_issued((string) (erp_quote($quote_id)['full_number'] ?? ''));
    }

    return array('success' => true, 'linked' => ($link_id > 0)) + $answer;
}
