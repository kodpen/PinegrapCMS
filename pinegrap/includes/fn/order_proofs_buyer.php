<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The buyer's side of the proofs of order lines (includes/fn/order_proofs.php
 * holds the versions and their states): the page proof.php, the block
 * "Proofs" of the order's page, and who opens a proof's file.
 *
 *   pg_order_proof_buyer_rows()       a line's or an order's versions, as told
 *                                     to the buyer
 *   pg_order_proof_page_html()        what proof.php draws
 *   pg_order_proofs_classic_block()   the block of the classic order view
 *   pg_order_proof_file_verdict()     asked by pg_file_open()
 *
 * The mails are in includes/fn/order_proofs_mail.php.
 *
 * Loaded by its callers with require_once. get_file.php, which never loads
 * functions.php, calls pg_order_proof_file_rows() and
 * pg_order_proof_file_verdict(): the two use nothing of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');

// How many lines' links one session keeps, for the files they open.
define('PG_ORDER_PROOF_SESSION_LINKS', 20);

/* ---------------------------------------------------------------------------
   The address
   --------------------------------------------------------------------------- */

/**
 * The address of a line's proof page, without the host, in the language held.
 *
 * @param array $line    pg_order_proof_line()
 * @param bool  $signed  with the mark that opens it to whoever holds it; else
 *                       the page asks for the order's own account
 * @param int   $version the version the reader is told of, so the page can say
 *                       that there is a newer one; 0 for none
 * @return string '' when a signed one is asked for and the site has no key of
 *                its own
 */
function pg_order_proof_page_url(array $line, $signed, $version = 0)
{
    $query = $signed ? pg_order_proof_link_query($line, pg_encryption_key_own()) : 'line=' . (int) $line['id'];

    if ($query === '') {
        return '';
    }

    return pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/proof.php?' . $query . (((int) $version > 0) ? '&version=' . (int) $version : ''));
}

/**
 * How a request may open a line's proofs. Pure.
 *
 *   link       by the signed link: may answer
 *   owner      signed in as the order's own account: may answer while the
 *              order is not cancelled
 *   cancelled  a right link of a cancelled order
 *   sign_in    no link, nobody signed in; said of a line that is not there
 *              too, so it tells nothing
 *   ''         not at all
 *
 * @param array|null $line     pg_order_proof_line()
 * @param mixed      $token    the link's mark, '' for none
 * @param string     $key      pg_encryption_key_own()
 * @param int        $user_id  who is signed in, 0 for nobody
 * @param int        $owner_id pg_order_rights_user_id() of the order
 * @return string
 */
function pg_order_proof_opened_by($line, $token, $key, $user_id, $owner_id)
{
    if (pg_order_proof_link_opens($line, $token, $key)) {
        return 'link';
    }

    if (is_array($line) && ((string) $line['order_status'] !== 'incomplete') && ((int) $user_id > 0) && ((int) $user_id === (int) $owner_id)) {
        return 'owner';
    }

    // The mark itself is right: only the order's end closed the link.
    if (is_array($line) && pg_order_proof_link_opens(array('order_status' => 'complete') + $line, $token, $key)) {
        return 'cancelled';
    }

    return (($token === '') && ((int) $user_id <= 0)) ? 'sign_in' : '';
}

/* ---------------------------------------------------------------------------
   The file
   --------------------------------------------------------------------------- */

/**
 * Keeps a line's link in the visitor's session, so the files of its proofs
 * open for them. The mark is kept, not a yes: it is checked again at each
 * file, and ends with the link.
 *
 * @param int    $order_item_id
 * @param string $token
 * @return void
 */
function pg_order_proof_session_keep($order_item_id, $token)
{
    $links = $_SESSION['software']['order_proof_links'] ?? array();
    $links = is_array($links) ? $links : array();
    unset($links[(int) $order_item_id]);
    $links[(int) $order_item_id] = (string) $token;
    $_SESSION['software']['order_proof_links'] = array_slice($links, -PG_ORDER_PROOF_SESSION_LINKS, null, true);
}

/**
 * The proofs that hold these files, with their orders and the account each
 * order belongs to.
 *
 * @param int[]    $file_ids files marked as attachments, as every proof's is
 * @param callable $read     runs a query that may name a table this database
 *                           does not have yet (pg_file_open_rows())
 * @return array file id => rows: id, order_id, reference_code, order_status,
 *               order_user_id
 */
function pg_order_proof_file_rows($file_ids, $read)
{
    $ids = array_filter(array_map('intval', (array) $file_ids), function ($id) { return $id > 0; });
    $rows = $ids ? $read(
        "SELECT
            order_item_proofs.file_id,
            order_item_proofs.order_item_id AS id,
            order_item_proofs.order_id,
            orders.reference_code,
            orders.billing_email_address,
            orders.billing_first_name,
            orders.status AS order_status,
            orders.user_id,
            orders.contact_id,
            orders.type
        FROM order_item_proofs
        INNER JOIN orders ON orders.id = order_item_proofs.order_id
        WHERE order_item_proofs.file_id IN (" . implode(',', $ids) . ")") : array();

    if (!$rows) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

    $held = array();
    $accounts = array();

    foreach ($rows as $row) {
        $order_id = (int) $row['order_id'];
        $accounts[$order_id] = $accounts[$order_id] ?? pg_order_rights_user_id($row);
        $held[(int) $row['file_id']][] = $row + array('order_user_id' => $accounts[$order_id]);
    }

    return $held;
}

/**
 * Who opens a proof's file, whatever its folder allows: who may open the
 * order (staff who manage orders, its own account, the visitor who has just
 * placed it) and the holder of the line's link. Pure.
 *
 * @param array  $rows   pg_order_proof_file_rows() of the file
 * @param array  $viewer pg_pfu_viewer()
 * @param mixed  $links  the session's links: line => mark
 * @param string $key    pg_encryption_key_own()
 * @return bool
 */
function pg_order_proof_file_verdict($rows, $viewer, $links, $key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    if (pg_pfu_access_verdict($rows, $viewer)) {
        return true;
    }

    foreach ((array) $rows as $row) {
        if (pg_order_proof_link_opens($row, is_array($links) ? ($links[(int) $row['id']] ?? null) : null, $key)) {
            return true;
        }
    }

    return false;
}

/**
 * How a proof's file is shown on the page: a picture as a picture, a PDF in
 * the browser's viewer, anything else as a download. Pure.
 *
 * @param string $name files.name
 * @return string picture, pdf, download, or '' for no file
 */
function pg_order_proof_file_kind($name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    if ((string) $name === '') {
        return '';
    }

    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    if ($extension === 'pdf') {
        return 'pdf';
    }

    return in_array($extension, pg_pfu_image_extensions(), true) ? 'picture' : 'download';
}

/* ---------------------------------------------------------------------------
   What the buyer reads of a version
   --------------------------------------------------------------------------- */

/**
 * A moment as the buyer's pages and mails write it: the site's long date.
 *
 * @param int $time
 * @return string '' for none
 */
function pg_order_proof_date($time)
{
    return ((int) $time > 0) ? (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')) : '';
}

/**
 * Who answered a version and when, '' while nobody did. A version that came
 * back is 'replaced' once the next one is sent, and keeps its answer. Pure
 * but for lang().
 *
 * @param array  $proof order_item_proofs row
 * @param string $date  pg_order_proof_date() of answered_at
 * @return string
 */
function pg_order_proof_answer_text(array $proof, $date)
{
    if ((int) $proof['answered_at'] <= 0) {
        return '';
    }

    if ((string) $proof['status'] !== 'approved') {
        return lang(array('string' => '{var:1} asked for changes on {var:2}', 'vars' => array((string) $proof['answer_name'], (string) $date)));
    }

    return ((int) $proof['answered_by'] > 0)
        ? lang(array('string' => 'The shop approved it for you on {var:1}', 'vars' => array((string) $date)))
        : lang(array('string' => '{var:1} approved it on {var:2}', 'vars' => array((string) $proof['answer_name'], (string) $date)));
}

/**
 * The versions of an order's lines as its buyer reads them: line by line, the
 * newest version first. A line that is to get a proof and has none is one row
 * without a version.
 *
 * @param int  $order_id
 * @param bool $owner   the reader is signed in as the order's account and the
 *                      shop is on: the newest version leads to its page
 * @param int  $line_id one line alone, 0 for all
 * @return array rows: line_id, proof_id, product, version (0 for none sent),
 *               newest, state, label, open (the line takes answers), closed
 *               (why not while its order is open:
 *               pg_order_proof_line_closed()), sent, file_name, file_url,
 *               note, answer,
 *               answer_note, page_url; waits (the line's), sent_at and
 *               answered_at (Unix seconds), answered_by
 *               (pg_order_proof_answered_by()), answer_name (the buyer's
 *               alone, never a member of staff's) and file_id
 */
function pg_order_proof_buyer_rows($order_id, $owner, $line_id = 0)
{
    $lines = pg_order_proofs_of_orders($order_id)[(int) $order_id]['lines'] ?? array();
    $lines = ((int) $line_id > 0) ? array_intersect_key($lines, array((int) $line_id => true)) : $lines;

    if (!$lines) {
        return array();
    }

    $order_open = pg_order_proof_order_open((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $order_id . "'"));
    $products = array();
    // Each line has a proof, a mail and a page of its own: several shirts of
    // one order read the same without their size and the name on them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    $apart = pg_order_line_apart_told(array_keys($lines));

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.product_name, " . pg_order_line_title_sql() . " AS short_description
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(',', array_map('intval', array_keys($lines))) . ")") as $row) {
        $products[(int) $row['id']] = pg_order_line_apart_name(pg_tr_data_text(pg_product_store_name($row['short_description'], $row['product_name'])), $apart[(int) $row['id']] ?? '');
    }

    $files = array();
    $file_ids = array();

    foreach ($lines as $line) {
        $file_ids = array_merge($file_ids, array_map('intval', array_column($line['proofs'], 'file_id')));
    }

    if ($file_ids) {
        foreach ((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', array_unique($file_ids)) . ")") as $row) {
            $files[(int) $row['id']] = (string) $row['name'];
        }
    }

    $rows = array();

    foreach ($lines as $id => $line) {
        $closed = pg_order_proof_line_closed($line);
        $open = $order_open && ($closed === '');
        $base = array(
            'line_id' => (int) $id, 'proof_id' => 0, 'product' => $products[$id] ?? '', 'version' => 0, 'newest' => true,
            'state' => $line['state'], 'label' => pg_order_proof_state_shown($line['state'], $open), 'open' => $open, 'closed' => $closed, 'sent' => '', 'file_name' => '', 'file_url' => '',
            'note' => '', 'answer' => '', 'answer_note' => '', 'page_url' => '',
            'waits' => $line['waits'], 'sent_at' => 0, 'answered_at' => 0, 'answered_by' => '', 'answer_name' => '', 'file_id' => 0,
        );

        if (!$line['proofs']) {
            // Goods that left without one wait for no proof.
            $rows[] = array('label' => pg_order_proof_state_shown($line['state'], $open && $line['waits'])) + $base;
        }

        foreach (array_values($line['proofs']) as $at => $proof) {
            $name = $files[(int) $proof['file_id']] ?? '';
            $state = (string) $proof['status'];
            $by = pg_order_proof_answered_by($proof);
            $rows[] = array(
                'proof_id' => (int) $proof['id'],
                'version' => (int) $proof['version'],
                'newest' => ($at === 0),
                'state' => $state,
                'label' => ($state === 'replaced') ? lang('Replaced by a newer version') : pg_order_proof_state_shown($state, $open),
                'sent' => pg_order_proof_date($proof['sent_at']),
                'file_name' => $name,
                'file_url' => ($name !== '') ? PATH . encode_url_path($name) : '',
                'note' => (string) $proof['note'],
                'answer' => pg_order_proof_answer_text($proof, pg_order_proof_date($proof['answered_at'])),
                'answer_note' => (string) $proof['answer_note'],
                'page_url' => ($owner && ($at === 0)) ? pg_order_proof_page_url(array('id' => $id), false) : '',
                'sent_at' => (int) $proof['sent_at'],
                'answered_at' => (int) $proof['answered_at'],
                'answered_by' => $by,
                'answer_name' => ($by === 'buyer') ? (string) $proof['answer_name'] : '',
                'file_id' => (int) $proof['file_id'],
            ) + $base;
        }
    }

    return $rows;
}

/* ---------------------------------------------------------------------------
   The page proof.php
   --------------------------------------------------------------------------- */

/**
 * The rows of one line for its page. A newest version whose file has gone
 * (its record, or the bytes behind it) has no file_name.
 *
 * @param array $line pg_order_proof_line()
 * @return array pg_order_proof_buyer_rows()
 */
function pg_order_proof_page_rows(array $line)
{
    $rows = pg_order_proof_buyer_rows($line['order_id'], false, $line['id']);

    if ($rows && ($rows[0]['file_name'] !== '') && (pg_file_reader_path($rows[0]['file_name']) === '')) {
        $rows[0]['file_name'] = '';
    }

    return $rows;
}

/**
 * Whether the buyer's answer would be taken now; nothing is written. Only the
 * version the page shows now can be answered, and not while its file is gone:
 * nobody approves what they cannot see. The same answer given before is no
 * fault: ok, with repeat.
 *
 * @param array  $rows     pg_order_proof_page_rows()
 * @param int    $proof_id the version the form was drawn for
 * @param string $answer   approved or changes
 * @param string $name
 * @param string $note
 * @return array pg_order_proof_answer(), repeat when it was given before
 */
function pg_order_proof_buyer_check(array $rows, $proof_id, $answer, $name, $note)
{
    if (!in_array((int) $proof_id, array_column($rows, 'proof_id'), true) || ((int) $proof_id <= 0)) {
        return pg_order_proof_refused('gone');
    }

    if ((int) $proof_id !== $rows[0]['proof_id']) {
        return pg_order_proof_refused('newer');
    }

    if ($rows[0]['file_name'] === '') {
        return array('error' => pg_order_proof_file_gone_text()) + pg_order_proof_refused('gone');
    }

    $result = pg_order_proof_answer_check($proof_id, $answer, $name, $note, 0, time());

    if ($result['code'] === 'answered') {
        $stored = db_item("SELECT status, answered_by, answer_name, answer_note FROM order_item_proofs WHERE id = '" . (int) $proof_id . "'");

        if ($stored && ((string) $stored['status'] === (string) $answer) && ((int) $stored['answered_by'] === 0)
            && ((string) $stored['answer_name'] === mb_substr(trim((string) $name), 0, PG_ORDER_PROOF_NAME_MAX, 'UTF-8'))
            && ((string) $stored['answer_note'] === trim((string) $note))) {
            $result = array('ok' => true, 'code' => '', 'error' => '', 'repeat' => true) + $result;
        }
    }

    return $result;
}

/**
 * Takes the buyer's answer and tells the shop. The same answer sent twice, by
 * a double click or a second tab, is told once.
 *
 * @param array  $rows     pg_order_proof_page_rows()
 * @param int    $proof_id
 * @param string $answer
 * @param string $name
 * @param string $note
 * @return array pg_order_proof_buyer_check()
 */
function pg_order_proof_buyer_answer(array $rows, $proof_id, $answer, $name, $note)
{
    $checked = pg_order_proof_buyer_check($rows, $proof_id, $answer, $name, $note);

    if (!$checked['ok'] || !empty($checked['repeat'])) {
        return $checked;
    }

    $result = pg_order_proof_answer($proof_id, $answer, $name, $note);

    if ($result['ok']) {
        pg_order_proof_notify_answer($result['proof']);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_mail.php');
        pg_order_proof_mail_answer($proof_id);

    } elseif ($result['code'] === 'answered') {
        // The other of two clicks was written since the check.
        return pg_order_proof_buyer_check($rows, $proof_id, $answer, $name, $note);
    }

    return $result;
}

/**
 * What stands in the place of a file that is gone.
 *
 * @return string
 */
function pg_order_proof_file_gone_text()
{
    return lang('The file of this proof is no longer there. Ask the shop to send it again.');
}

/**
 * A row's file on the page. $large draws it, else it is a link. Pure but for
 * lang().
 *
 * @param array $row   pg_order_proof_buyer_rows()
 * @param bool  $large
 * @return string HTML
 */
function pg_order_proof_file_html(array $row, $large)
{
    $kind = pg_order_proof_file_kind($row['file_name']);

    if ($kind === '') {
        return '<p class="pg-proof-note">' . h(pg_order_proof_file_gone_text()) . '</p>';
    }

    $url = h($row['file_url']);
    $name = h($row['file_name']);
    $download = '<p><a href="' . $url . '" download>' . h(lang('Download')) . ': ' . $name . '</a></p>';

    if (!$large) {
        return ($kind === 'download') ? $download : '<p><a href="' . $url . '" target="_blank" rel="noopener">' . $name . '</a></p>';
    }

    if ($kind === 'picture') {
        return '<p><a href="' . $url . '" target="_blank" rel="noopener"><img class="pg-proof-picture" src="' . $url . '" alt="' . h(lang(array('string' => 'The proof of {var:1}', 'vars' => array($row['product'])))) . '"></a></p>';
    }

    // A phone draws no PDF inside a page: there the link under it stands alone.
    return (($kind === 'pdf') ? '<iframe class="pg-proof-pdf" src="' . $url . '" title="' . $name . '"></iframe>'
        . '<p><a href="' . $url . '" target="_blank" rel="noopener">' . h(lang('Open the file')) . '</a></p>' : $download);
}

/**
 * The words that go with a version: the shop's note, the answer and what came
 * with it. Pure but for lang().
 *
 * @param array $row pg_order_proof_buyer_rows()
 * @return string HTML
 */
function pg_order_proof_words_html(array $row)
{
    $html = ($row['note'] !== '') ? '<p><strong>' . h(lang('Note from the shop')) . '</strong><br>' . nl2br(h($row['note'])) . '</p>' : '';

    if ($row['answer'] !== '') {
        $html .= '<p><strong>' . h($row['answer']) . '</strong>' . (($row['answer_note'] !== '') ? '<br>' . nl2br(h($row['answer_note'])) : '') . '</p>';
    }

    return $html;
}

/**
 * The form of the answer. The first, unseen button takes the Enter key of the
 * name box, so nobody approves by it. Pure but for lang() and the token.
 *
 * @param array  $row    the newest version
 * @param string $action
 * @param array  $typed  name, note
 * @return string HTML
 */
function pg_order_proof_form_html(array $row, $action, array $typed)
{
    return '<form method="post" action="' . h($action) . '">
' . get_token_field() . '
<input type="hidden" name="proof" value="' . (int) $row['proof_id'] . '">
<button type="submit" name="answer" value="" hidden tabindex="-1"></button>
<label for="answer_name">' . h(lang('Your name')) . '</label>
<input type="text" id="answer_name" name="answer_name" value="' . h($typed['name'] ?? '') . '" autocomplete="name" required maxlength="' . PG_ORDER_PROOF_NAME_MAX . '">
<label for="answer_note">' . h(lang('What should be changed?')) . '</label>
<textarea id="answer_note" name="answer_note" rows="4" maxlength="' . PG_ORDER_PROOF_TEXT_MAX . '" aria-describedby="answer_note_help">' . h($typed['note'] ?? '') . '</textarea>
<p class="pg-proof-help" id="answer_note_help">' . h(lang('Needed when you ask for changes.')) . '</p>
<div class="pg-proof-buttons">
<button type="submit" name="answer" value="approved">' . h(lang('Approve')) . '</button>
<button type="submit" name="answer" value="changes" class="pg-proof-second">' . h(lang('Ask for changes')) . '</button>
</div>
</form>';
}

/**
 * What the page says of a line: the newest version, then the form while it
 * waits for its answer, or the earlier versions once it has one. Pure but for
 * lang() and the token.
 *
 * @param array  $rows   pg_order_proof_buyer_rows() of the line
 * @param array  $page   order_number, open (the order takes answers), asked
 *                       (the version the link was sent for, 0 for none),
 *                       action, typed (name, note), error
 * @return string HTML
 */
function pg_order_proof_body_html(array $rows, array $page)
{
    $row = $rows[0];
    $html = '<p class="pg-proof-of">' . h(lang('Order Number')) . ': <strong>' . h($page['order_number']) . '</strong><br><strong>' . h($row['product']) . '</strong></p>';

    $open = $page['open'] && $row['open'];
    $closed = $open ? '' : pg_order_proof_refusal($page['open'] ? $row['closed'] : 'cancelled');

    // An answer refused because the proof is closed says no more than the note.
    if (!in_array((string) ($page['error'] ?? ''), array('', $closed), true)) {
        $html .= '<p class="pg-proof-note pg-proof-error" role="alert">' . h($page['error']) . '</p>';
    }

    if (!$open) {
        $html .= '<p class="pg-proof-note">' . h($closed) . '</p>';
    }

    if ($row['version'] <= 0) {
        return !$open ? $html : $html . '<p class="pg-proof-note">' . h(lang('The shop has not sent a proof yet. You get an e-mail when it is ready.')) . '</p>';
    }

    if (((int) $page['asked'] > 0) && ((int) $page['asked'] < $row['version'])) {
        $html .= '<p class="pg-proof-note" role="status">' . h(lang('Your link was for an earlier version. There is a newer version of this proof: it is shown here.')) . '</p>';
    }

    $answered = ($row['state'] !== 'sent');

    // What the shop does next is said while it does.
    if ($answered && $open) {
        $html .= '<p class="pg-proof-note ' . (($row['state'] === 'approved') ? 'pg-proof-done' : 'pg-proof-back') . '" role="status">'
            . h(($row['state'] === 'approved') ? lang('This proof is approved. Your piece is made as it is shown here.') : lang('You asked for changes. The shop sends you a new version by e-mail.')) . '</p>';
    }

    $html .= '<h2>' . h(lang(array('string' => 'Version {var:1}', 'vars' => array($row['version'])))) . (($row['sent'] !== '') ? ' <small>' . h($row['sent']) . '</small>' : '') . '</h2>'
        . pg_order_proof_file_html($row, true) . pg_order_proof_words_html($row);

    // Nobody approves what they cannot see.
    if (!$answered) {
        return $html . (($open && ($row['file_name'] !== '')) ? pg_order_proof_form_html($row, $page['action'], $page['typed']) : '');
    }

    $earlier = '';

    foreach (array_slice($rows, 1) as $old) {
        $earlier .= '<li><strong>' . h(lang(array('string' => 'Version {var:1}', 'vars' => array($old['version'])))) . '</strong> <small>' . h($old['sent']) . '</small>'
            . pg_order_proof_file_html($old, false) . pg_order_proof_words_html($old) . '</li>';
    }

    return $html . (($earlier !== '') ? '<h2>' . h(lang('Earlier versions')) . '</h2><ul class="pg-proof-list">' . $earlier . '</ul>' : '');
}

/**
 * The whole page around its body, standalone as the parcel page is
 * (pg_shipment_lookup_page_html()), so it works whatever the site's design
 * holds; light or dark as the visitor's device is.
 *
 * @param string $body HTML
 * @param array  $home pg_shipment_lookup_home()
 * @return string HTML
 */
function pg_order_proof_page_html($body, $home)
{
    $title = lang('Your proof');

    return '<!DOCTYPE html>
<html' . pg_guest_page_html_attrs() . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>' . h($title) . ' - ' . h($home['name']) . '</title>
<style>
:root { color-scheme: light dark; --ink: #212529; --soft: #495057; --paper: #fff; --line: #ced4da; --act: #0a58ca; --act-ink: #fff; --bad: #842029; --bad-bg: #f8d7da; --good: #0a3622; --good-bg: #d1e7dd; --back: #664d03; --back-bg: #fff3cd; }
@media (prefers-color-scheme: dark) { :root { --ink: #dee2e6; --soft: #adb5bd; --paper: #1a1d20; --line: #495057; --act: #6ea8fe; --act-ink: #052c65; --bad: #ea868f; --bad-bg: #2c0b0e; --good: #a3cfbb; --good-bg: #051b11; --back: #ffda6a; --back-bg: #332701; } }
body { margin: 0; padding: 1.5rem 1rem 3rem; background: var(--paper); color: var(--ink); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; overflow-wrap: anywhere; }
main { max-width: 44rem; margin: 0 auto; }
h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
h2 { font-size: 1.1rem; margin: 1.5rem 0 .75rem; }
small, .pg-proof-help { color: var(--soft); font-size: .875rem; font-weight: 400; }
a { color: var(--act); }
.pg-proof-home { display: inline-block; margin: 0 0 1rem; color: inherit; font-weight: 600; }
.pg-proof-picture { box-sizing: border-box; display: block; max-width: 100%; height: auto; margin: 0 auto; border: 1px solid var(--line); background: #fff; }
.pg-proof-pdf { box-sizing: border-box; display: block; width: 100%; height: 70vh; border: 1px solid var(--line); background: #fff; }
@media (max-width: 40rem) { .pg-proof-pdf { display: none; } }
.pg-proof-note, .pg-proof-list li { padding: 1rem; border: 1px solid var(--line); border-radius: .375rem; margin: 0 0 1rem; }
.pg-proof-error { color: var(--bad); background: var(--bad-bg); }
.pg-proof-done { color: var(--good); background: var(--good-bg); }
.pg-proof-back { color: var(--back); background: var(--back-bg); }
.pg-proof-list { list-style: none; margin: 0; padding: 0; }
.pg-proof-list p { margin: .5rem 0 0; }
.pg-proof-help { margin: .25rem 0 0; }
label { display: block; font-weight: 600; margin: 1rem 0 .25rem; }
input[type=text], textarea { box-sizing: border-box; width: 100%; padding: .5rem .75rem; font: inherit; color: inherit; background: transparent; border: 1px solid var(--line); border-radius: .375rem; }
.pg-proof-buttons { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; }
.pg-proof-buttons button { flex: 1 1 12rem; min-height: 2.75rem; padding: .5rem 1.25rem; font: inherit; font-weight: 600; color: var(--act-ink); background: var(--act); border: 1px solid var(--act); border-radius: .375rem; cursor: pointer; }
.pg-proof-buttons .pg-proof-second { color: var(--act); background: transparent; }
</style>
</head>
<body>
<main>
<a class="pg-proof-home" href="' . h($home['url']) . '">' . h($home['name']) . '</a>
<h1>' . h($title) . '</h1>
' . $body . '
</main>
</body>
</html>';
}

/* ---------------------------------------------------------------------------
   The order's page
   --------------------------------------------------------------------------- */

/**
 * The words of the link from an order's page to the proof's.
 *
 * @param string $state the newest version's
 * @param bool   $open  the order takes answers
 * @return string
 */
function pg_order_proof_open_label($state, $open = true)
{
    return ($open && ($state === 'sent')) ? lang('Look at the proof and answer') : lang('See the proof');
}

/**
 * The block "Proofs" of the classic order view, as its returns block is built
 * (pg_return_classic_block_html()): no card, one rule of its own.
 *
 * @param array $rows pg_order_proof_buyer_rows()
 * @return string HTML, '' for an order without proofs
 */
function pg_order_proofs_classic_block(array $rows)
{
    $html = '';

    foreach ($rows as $row) {
        $html .= '<div class="pg-ov-proof"><strong>' . h($row['product']) . '</strong>'
            . (($row['version'] > 0) ? '<br>' . h(lang(array('string' => 'Version {var:1}', 'vars' => array($row['version'])))) . ' · ' . h($row['sent']) : '')
            . '<br>' . h($row['label'])
            . (($row['version'] > 0) ? pg_order_proof_file_html($row, false) : '')
            . pg_order_proof_words_html($row)
            . (($row['page_url'] !== '') ? '<p><a href="' . h($row['page_url']) . '">' . h(pg_order_proof_open_label($row['state'], $row['open'])) . '</a></p>' : '')
            . '</div>';
    }

    return ($html === '') ? '' : '<div class="proofs heading" style="margin-top: 15px">' . h(lang('Proofs')) . '</div>'
        . '<div class="proofs data pg-ov-proofs-classic" style="margin-bottom: 15px">'
        . '<style>.pg-ov-proofs-classic .pg-ov-proof { border: 1px solid rgba(128, 128, 128, .35); border-radius: 4px; padding: 15px; margin-bottom: 15px; overflow-wrap: anywhere; } .pg-ov-proofs-classic p { margin: 8px 0 0; }</style>'
        . $html . '</div>';
}
