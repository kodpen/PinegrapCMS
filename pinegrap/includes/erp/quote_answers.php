<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what a customer answers on a sales quote's guest page beside signing
 * it: declining the quote, or asking for a change of it.
 *
 * Both take the quote's row lock as the acceptance does
 * (erp_quote_link_accept()), so two tabs or one request sent twice wait for
 * each other. A decline moves the quote to rejected and uses the link up; a
 * request for a change leaves the quote open and the link alive.
 *
 * The customer's note is kept in the quote's trail (erp_audit_log, the
 * detail of its event), which nothing deletes; never in erp_quotes.notes,
 * which is printed on the quote.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// The most letters of a note, and the most requests for a change that may
// wait on one link.
define('ERP_QUOTE_NOTE_MAX', 2000);
define('ERP_QUOTE_CHANGE_LIMIT', 3);

/**
 * A typed note as it is kept: plain text, one kind of line end, no control
 * characters; '' for anything that is no text. Pure.
 *
 * @param mixed $note
 * @return string
 */
function erp_quote_note_clean($note)
{
    if (!is_string($note) || !mb_check_encoding($note, 'UTF-8')) {
        return '';
    }

    $note = str_replace(array("\r\n", "\r"), "\n", $note);

    return trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $note));
}

/**
 * Why a note is not taken, or ''. A long one is refused, never cut.
 *
 * @param string $act   decline | change
 * @param string $note  From erp_quote_note_clean()
 * @return string
 */
function erp_quote_note_refusal($act, $note)
{
    if (($act === 'change') && ($note === '')) {
        return lang('Write what should be changed.');
    }

    if (mb_strlen($note) > ERP_QUOTE_NOTE_MAX) {
        return lang(array('string' => 'The note can have at most {var:1} characters.', 'vars' => (string) ERP_QUOTE_NOTE_MAX));
    }

    return '';
}

/**
 * The customer's answers among a quote's trail lines. One waits until
 * something else happened to the quote after it: a save, a status, an
 * invoice. Pure.
 *
 * @param array $rows  erp_audit_log rows of one quote, newest first: event, detail, created_at
 * @return array[]  kind (decline | change), note, at, waiting; newest first
 */
function erp_quote_answers_of(array $rows)
{
    $answers = array();
    $waiting = true;

    foreach ($rows as $row) {
        $event = (string) $row['event'];
        $detail = json_decode((string) ($row['detail'] ?? ''), true);
        $detail = is_array($detail) ? $detail : array();
        $declined = ($event === 'erp.quote.rejected') && (($detail['answered_by'] ?? '') === 'customer');

        if (!$declined && ($event !== 'erp.quote.change_requested')) {
            $waiting = false;
            continue;
        }

        $answers[] = array(
            'kind' => $declined ? 'decline' : 'change',
            'note' => (string) ($detail['note'] ?? ''),
            'at' => (int) $row['created_at'],
            'waiting' => $waiting,
        );
    }

    return $answers;
}

/**
 * The customers' answers of some quotes, read in one query.
 *
 * @param array $quote_ids
 * @return array  quote id => erp_quote_answers_of(), only for quotes with an answer
 */
function erp_quote_answers(array $quote_ids)
{
    $ids = array_filter(array_unique(array_map('intval', $quote_ids)));

    if (empty($ids) || !erp_audit_ready()) {
        return array();
    }

    $rows = array();

    foreach ((array) db_items("SELECT object_id, event, detail, created_at FROM erp_audit_log
        WHERE object_type = 'quote' AND object_id IN (" . implode(',', $ids) . ") AND event LIKE 'erp.quote.%'
        ORDER BY id DESC") as $row) {
        $rows[(int) $row['object_id']][] = $row;
    }

    return array_filter(array_map('erp_quote_answers_of', $rows));
}

/**
 * The requests for a change that wait, made since a link was. Pure.
 *
 * @param array $answers  From erp_quote_answers_of()
 * @param int   $since    The link's created_at
 * @return array[]
 */
function erp_quote_changes_waiting(array $answers, $since)
{
    return array_values(array_filter($answers, function ($answer) use ($since) {
        return ($answer['kind'] === 'change') && $answer['waiting'] && ($answer['at'] >= (int) $since);
    }));
}

/**
 * Whether this request's answer stands in the trail. A line that cannot be
 * written is left out without an error (erp_audit_write()); here the line
 * is the only copy of the note.
 *
 * @param int    $quote_id
 * @param string $event
 * @return bool
 */
function erp_quote_answer_kept($quote_id, $event)
{
    return (int) db_value("SELECT COUNT(*) FROM erp_audit_log
        WHERE request_id = '" . escape(erp_audit_request_id()) . "' AND object_type = 'quote'
            AND object_id = '" . (int) $quote_id . "' AND event = '" . escape($event) . "' AND detail IS NOT NULL") > 0;
}

/**
 * The customer declines the quote or asks for a change of it through a link.
 *
 * @param string $token
 * @param string $act         decline | change
 * @param mixed  $note        As posted
 * @param string $shown_hash  erp_quote_shown_hash() of the quote the page printed
 * @return array ['success' => bool, 'error' => string]
 */
function erp_quote_link_answer($token, $act, $note, $shown_hash)
{
    $refuse = function ($message) {
        return array('success' => false, 'error' => $message);
    };

    $closed = lang('This quote can no longer be answered through this link.');
    $note = erp_quote_note_clean($note);
    $refusal = erp_quote_note_refusal($act, $note);
    $found = erp_quote_link_for_token($token);

    if ($refusal !== '') {
        return $refuse($refusal);
    }

    if (($found === null) || !in_array($act, array('decline', 'change'), true)) {
        return $refuse($closed);
    }

    $quote_id = (int) $found['quote_id'];
    $claimed_id = 0;

    // The lock is the transaction's first statement, as in
    // erp_quote_link_accept(): a plain read before it fixes the snapshot.
    if (!erp_tx_begin()) {
        return $refuse(erp_tx_error());
    }

    $fail = function ($message) use ($refuse, &$claimed_id) {
        erp_tx_rollback();

        // Again by hand for a table that is still MyISAM.
        if ($claimed_id > 0) {
            db("UPDATE erp_quote_links SET used_at = 0 WHERE id = '" . $claimed_id . "'");
        }

        return $refuse($message);
    };

    db("SELECT id FROM erp_quotes WHERE id = '" . $quote_id . "' LIMIT 1 FOR UPDATE");

    $link = erp_quote_link_for_token($token);
    $quote = erp_quote_link_quote($quote_id);

    if (($link === null) || ($quote === null) || (erp_quote_link_state($link, $quote, time()) !== 'open')) {
        return $fail($closed);
    }

    if (!erp_quote_link_shown_matches($shown_hash, $quote)) {
        return $fail(lang('The quote was changed after this page was opened. Read it again before answering.'));
    }

    if ($act === 'decline') {
        $event = 'erp.quote.rejected';
        $claimed = db("UPDATE erp_quote_links SET used_at = UNIX_TIMESTAMP()
            WHERE id = '" . (int) $link['id'] . "' AND used_at = 0 AND revoked_at = 0");

        if (($claimed === false) || (mysqli_affected_rows(db::$con) !== 1)) {
            return $fail($closed);
        }

        $claimed_id = (int) $link['id'];
        $moved = erp_quote_set_status($quote_id, 'rejected', 0, $note);

        if (!$moved['success']) {
            return $fail($closed);
        }
    } else {
        $event = 'erp.quote.change_requested';
        $answers = erp_quote_answers(array($quote_id));
        $waiting = erp_quote_changes_waiting($answers[$quote_id] ?? array(), (int) $link['created_at']);

        // The same request sent twice is kept, and told, once.
        if (in_array($note, array_column($waiting, 'note'), true)) {
            erp_tx_rollback();

            return array('success' => true, 'error' => '');
        }

        if (count($waiting) >= ERP_QUOTE_CHANGE_LIMIT) {
            return $fail(erp_quote_change_limit_text());
        }

        // The API's updated_since finds a quote that was answered.
        db("UPDATE erp_quotes SET updated_at = UNIX_TIMESTAMP() WHERE id = '" . $quote_id . "'");
        erp_event_quote($quote_id, 'erp.quote.change_requested', array('note' => $note));
    }

    if (!erp_quote_answer_kept($quote_id, $event) || !erp_tx_commit()) {
        return $fail(lang('Your answer could not be saved. Please try again.'));
    }

    erp_quote_answer_tell($quote, $link, $act, $note);

    return array('success' => true, 'error' => '');
}

/**
 * Who reads the e-mail of an answer: the first of the people named whose
 * account may use the ERP and has an address, else the shop. Pure.
 *
 * @param int[]  $ids     The quote's maker, then whoever made the link
 * @param array  $people  id => id, email, may
 * @param string $shop    The shop's own address
 * @return string
 */
function erp_quote_answer_reader(array $ids, array $people, $shop)
{
    foreach ($ids as $id) {
        $person = $people[(int) $id] ?? null;

        if (is_array($person) && $person['may'] && filter_var($person['email'], FILTER_VALIDATE_EMAIL)) {
            return (string) $person['email'];
        }
    }

    return (string) $shop;
}

/**
 * The e-mail of an answer, in the language held by the caller.
 *
 * @param string $act    decline | change
 * @param array  $quote  From erp_quote()
 * @param string $total  Its total as it is written
 * @param string $note
 * @param string $url    The quote on the panel
 * @return array  subject, body (plain text)
 */
function erp_quote_answer_mail($act, array $quote, $total, $note, $url)
{
    $number = (string) $quote['full_number'];
    $vars = array((string) $quote['account_title'], $number, (string) $total);
    $declined = ($act === 'decline');

    return array(
        'subject' => $declined
            ? lang(array('string' => 'Quote {var:1} was declined', 'vars' => $number))
            : lang(array('string' => 'A change of quote {var:1} is asked for', 'vars' => $number)),
        'body' => ($declined
                ? lang(array('string' => '{var:1} declined quote {var:2} ({var:3}) through its link.', 'vars' => $vars))
                : lang(array('string' => '{var:1} asks for a change of quote {var:2} ({var:3}) through its link.', 'vars' => $vars)))
            . (($note !== '') ? "\n\n" . lang('What the customer wrote:') . "\n" . $note : '')
            . "\n\n" . lang(array('string' => 'Open the quote: {var:1}', 'vars' => $url)) . "\n",
    );
}

/**
 * Tell the shop of an answer: the bell, the Site Log and an e-mail to the
 * quote's maker. Nobody of the shop is there when the customer answers.
 *
 * @param array  $quote  From erp_quote_link_quote(), as it was answered
 * @param array  $link   erp_quote_links row
 * @param string $act    decline | change
 * @param string $note
 * @return void
 */
function erp_quote_answer_tell(array $quote, array $link, $act, $note)
{
    $quote_id = (int) $quote['id'];
    $declined = ($act === 'decline');

    pg_staff_lang(function () use ($quote_id, $declined) {
        return erp_alert_quote_answered($quote_id, $declined ? 'erp_quote_declined' : 'erp_quote_change', $declined ? 'warning' : 'info');
    });

    log_activity(pg_log_lang(array(
        'string' => $declined ? 'erp quote ({var:1}) was declined through its guest link' : 'a change of erp quote ({var:1}) was asked for through its guest link',
        'vars' => (string) $quote['full_number'],
    )), 'ERP');

    $ids = array((int) $quote['created_by'], (int) $link['created_by']);
    $people = array();

    foreach (array_filter(array_unique($ids)) as $id) {
        $row = db_item("SELECT user_email, user_role, manage_erp FROM user WHERE user_id = '" . $id . "' LIMIT 1");

        if (is_array($row)) {
            $people[$id] = array(
                'id' => $id,
                'email' => trim((string) $row['user_email']),
                'may' => (((int) $row['user_role'] < 3) || ((int) $row['manage_erp'] === 1)) && !pg_user_id_is_disabled($id),
            );
        }
    }

    $sender = erp_reconciliation_sender();
    $to = erp_quote_answer_reader($ids, $people, $sender);

    if (($sender === '') || ($to === '')) {
        return;
    }

    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/edit_erp_quote.php?id=' . $quote_id;
    $mail = pg_staff_lang(function () use ($act, $quote, $note, $url) {
        return erp_quote_answer_mail($act, $quote, erp_money_out_currency((int) $quote['grand_total'], (string) $quote['currency']), $note, $url);
    });

    email(array(
        'to' => $to,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'subject' => $mail['subject'],
        'format' => 'plain_text',
        'body' => $mail['body'],
        'type' => 'system',
        'queue' => true,
    ));
}

/**
 * What the page says once a link's requests for a change are used up.
 *
 * @return string
 */
function erp_quote_change_limit_text()
{
    return lang('We already have your requests for a change. We will come back to you.');
}

/**
 * The line that says how to reach the shop, '' with neither an address nor a
 * phone number.
 *
 * @param string $email
 * @param string $number  The quote's number, the subject of the message
 * @param string $phone   The organization's phone number
 * @return string HTML
 */
function erp_quote_contact_html($email, $number, $phone = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $ways = array();

    if ((string) $email !== '') {
        $ways['{address}'] = '<a href="mailto:' . h(str_replace('%40', '@', rawurlencode($email)) . '?subject=' . rawurlencode($number)) . '"><bdi dir="ltr">' . h($email) . '</bdi></a>';
    }

    if ((string) $phone !== '') {
        $ways['{phone}'] = pg_organization_phone_html($phone);
    }

    if (!$ways) {
        return '';
    }

    if (count($ways) === 2) {
        $text = lang(array('string' => 'Do you have a question about this quote? Write to {var:1} or call {var:2}.', 'vars' => array_keys($ways)));
    } elseif (isset($ways['{phone}'])) {
        $text = lang(array('string' => 'Do you have a question about this quote? Call {var:1}.', 'vars' => '{phone}'));
    } else {
        $text = lang(array('string' => 'Do you have a question about this quote? Write to {var:1}.', 'vars' => '{address}'));
    }

    return '<p class="pg-cart-quote-meta mt-5 mb-0">' . strtr(h($text), $ways) . '</p>';
}

/**
 * "Ask for a change" and "Decline the quote" on the guest page, each closed
 * until it is wanted.
 *
 * @param string $action   The page's address
 * @param string $token    The link's token
 * @param array  $quote    From erp_quote()
 * @param string $act      The act just refused, '' for none: it stays open with its note
 * @param string $note     What was typed in it
 * @param int    $waiting  Requests for a change that wait on this link
 * @param string $token_field  get_token_field()
 * @return string HTML
 */
function erp_quote_answer_forms_html($action, $token, array $quote, $act, $note, $waiting, $token_field)
{
    $section = function ($name, $icon, $title, $body) use ($act) {
        return '<details class="accordion-item"' . (($act === $name) ? ' open' : '') . '>'
            . '<summary class="accordion-header"><i class="bi ' . $icon . ' me-3" aria-hidden="true"></i>' . h($title) . '<i class="bi bi-chevron-down accordion-icon lh-1" aria-hidden="true"></i></summary>'
            . '<div class="accordion-body">' . $body . '</div></details>';
    };
    $form = function ($name, $label, $hint, $button, $theme) use ($action, $token, $quote, $act, $note, $token_field) {
        return '<form method="post" action="' . h($action) . '" autocomplete="off">' . $token_field
            . '<input type="hidden" name="t" value="' . h($token) . '">'
            . '<input type="hidden" name="d" value="' . h(erp_quote_shown_hash($quote)) . '">'
            . '<input type="hidden" name="act" value="' . $name . '">'
            . '<label class="form-label" for="note_' . $name . '">' . h($label) . '</label>'
            . '<textarea class="form-control" id="note_' . $name . '" name="note" rows="4" maxlength="' . ERP_QUOTE_NOTE_MAX . '" dir="auto"' . (($name === 'change') ? ' required' : '') . '>' . "\n" . h(($act === $name) ? $note : '') . '</textarea>'
            . '<p class="pg-cart-quote-fine mt-3">' . h($hint) . '</p>'
            . '<button type="submit" class="btn ' . $theme . ' mt-5">' . h($button) . '</button></form>';
    };

    $change = ((int) $waiting >= ERP_QUOTE_CHANGE_LIMIT)
        ? '<p class="mb-0">' . h(erp_quote_change_limit_text()) . '</p>'
        : $form('change', lang('What should be changed?'), lang('The quote stays open: you can still accept it as it stands.'), lang('Send the request'), 'btn-solid theme-primary');

    return '<div class="accordion pg-cart-quote-answers mt-7">'
        . $section('change', 'bi-chat-left-text', lang('Ask for a change'), $change)
        . $section('decline', 'bi-x-circle', lang('Decline the quote'), $form('decline', lang('Why do you decline it? (optional)'), lang('After that the quote can no longer be accepted through this link.'), lang('Decline the quote'), 'btn-outline theme-danger'))
        . '</div>';
}

/**
 * The customer's answers on Edit Sales Quote: those that wait for staff, or
 * the earlier ones.
 *
 * @param array $answers  From erp_quote_answers_of()
 * @param bool  $waiting
 * @return string HTML, '' for none
 */
function erp_quote_answers_panel_html(array $answers, $waiting)
{
    $rows = array();

    foreach ($answers as $answer) {
        if ($answer['waiting'] !== (bool) $waiting) {
            continue;
        }

        $day = prepare_form_data_for_output(date('Y-m-d H:i:s', $answer['at']), 'date and time', false);
        $text = ($answer['kind'] === 'decline')
            ? lang(array('string' => 'The customer declined this quote on {var:1}.', 'vars' => $day))
            : lang(array('string' => 'The customer asked for a change of this quote on {var:1}.', 'vars' => $day));
        $rows[] = '<div class="' . ($waiting ? 'fw-semibold' : 'small fg-secondary') . '">' . h($text) . '</div>'
            . (($answer['note'] !== '') ? '<div class="text-break" dir="auto">' . nl2br(h($answer['note'])) . '</div>' : '');
    }

    if (empty($rows)) {
        return '';
    }

    if ($waiting) {
        return '<div class="alert theme-warning d-flex gap-5" id="erp-customer-answer"><i class="bi bi-chat-left-text" aria-hidden="true"></i><div class="d-flex flex-column gap-5" style="min-width:0">'
            . '<div>' . implode('</div><div>', $rows) . '</div></div></div>';
    }

    return '
            <div class="card my-7" id="erp-customer-answers">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Earlier answers of the customer') . '</h2>
                <div class="card-body d-flex flex-column gap-5"><div>' . implode('</div><div>', $rows) . '</div></div>
            </div>';
}
