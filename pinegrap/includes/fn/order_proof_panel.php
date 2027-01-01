<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The proofs of an order's lines on View Order: the block "Proof" under each
 * line, the windows "Send a proof" and "Approve for the buyer" and what they
 * do (order_proof.php), and the part of a shipment card that says a line
 * holds its parcel back.
 *
 * States and writes are includes/fn/order_proofs.php's, what is not shipped
 * includes/fn/order_proof_ship.php's.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

/* ---------------------------------------------------------------------------
   Reading and drawing
   --------------------------------------------------------------------------- */

/**
 * What the blocks of one order are drawn from, read once a request.
 *
 * @param int $order_id
 * @return array ready, open (proofs can be sent), email (the buyer has an
 *               address), waits, lines (pg_order_proofs_of_orders()), files
 *               (id => name, title), people (user id => name)
 */
function pg_order_proof_panel_data($order_id)
{
    static $data = array();

    $order_id = (int) $order_id;

    if (isset($data[$order_id])) {
        return $data[$order_id];
    }

    $order = db_item("SELECT status, billing_email_address FROM orders WHERE id = '" . $order_id . "'");
    $proofs = pg_order_proofs_of_orders($order_id)[$order_id] ?? array('waits' => false, 'lines' => array());
    $rows = $proofs['lines'] ? array_merge(...array_values(array_column($proofs['lines'], 'proofs'))) : array();
    $files = array();
    $people = array();
    $file_ids = implode(', ', array_unique(array_map('intval', array_column($rows, 'file_id'))));
    $user_ids = implode(', ', array_unique(array_filter(array_map('intval', array_merge(array_column($rows, 'sent_by'), array_column($rows, 'answered_by'))))));

    foreach (($file_ids !== '') ? (array) db_items("SELECT id, name, description FROM files WHERE id IN (" . $file_ids . ")") : array() as $file) {
        $files[(int) $file['id']] = array('name' => (string) $file['name'], 'title' => (trim((string) $file['description']) !== '') ? (string) $file['description'] : (string) $file['name']);
    }

    foreach (($user_ids !== '') ? (array) db_items("SELECT user.user_id, user.user_username, contacts.first_name, contacts.last_name, contacts.business_country FROM user LEFT JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id IN (" . $user_ids . ")") : array() as $person) {
        $people[(int) $person['user_id']] = pg_user_display_name($person['first_name'], $person['last_name'], $person['user_username'], $person['business_country']);
    }

    $data[$order_id] = array(
        'ready' => $order && pg_order_proofs_ready() && ((string) $order['status'] !== 'incomplete'),
        'open' => $order && pg_order_proof_order_open($order['status']),
        'email' => $order && (trim(pg_privacy_shown_address($order['billing_email_address'])) !== ''),
        'waits' => $proofs['waits'],
        'lines' => $proofs['lines'],
        'files' => $files,
        'people' => $people,
    );

    return $data[$order_id];
}

/**
 * A line's name as its block and window write it, plain text.
 *
 * @param array $item short_description, product_name
 * @return string
 */
function pg_order_proof_line_name(array $item)
{
    $name = pg_product_title_text($item['short_description'] ?? '');

    return ($name !== '') ? $name : (string) $item['product_name'];
}

/**
 * View Order's head pill of an order that waits, null for any other.
 *
 * @param int $order_id
 * @return array|null text, tone
 */
function pg_order_proof_head_pill($order_id)
{
    return pg_order_proof_panel_data($order_id)['waits'] ? array(lang('Waiting for proof approval'), 'amber') : null;
}

/**
 * The tone of a version's or a line's state. Pure.
 *
 * @param string $state
 * @param bool   $open  the order takes answers
 * @return string
 */
function pg_order_proof_tone($state, $open = true)
{
    if (!$open && in_array((string) $state, array('to_send', 'sent'), true)) {
        return 'gray';
    }

    $tones = array('to_send' => 'amber', 'sent' => 'amber', 'changes' => 'rose', 'approved' => 'teal');

    return $tones[(string) $state] ?? 'gray';
}

/**
 * The words of a version's state on its row.
 *
 * @param string $status order_item_proofs.status
 * @param bool   $open   the order takes answers
 * @return string
 */
function pg_order_proof_status_label($status, $open = true)
{
    return ((string) $status === 'replaced') ? lang('Replaced by a newer version') : pg_order_proof_state_shown($status, $open);
}

/**
 * One version's row: its number, file and state, who sent it when with which
 * words, and the answer under them.
 *
 * @param array $proof order_item_proofs row
 * @param array $data  files, people and open of pg_order_proof_panel_data()
 * @return string HTML
 */
function pg_order_proof_version_html(array $proof, array $data)
{
    $file = $data['files'][(int) $proof['file_id']] ?? null;
    $sent = array(pg_return_time_text($proof['sent_at']), $data['people'][(int) $proof['sent_by']] ?? '');
    $answer = '';

    if ((int) $proof['answered_at'] > 0) {
        $by_staff = ((int) $proof['answered_by'] > 0);
        // Erasing the person empties the name; the answer stays.
        $name = ((string) $proof['answer_name'] !== '') ? (string) $proof['answer_name']
            : ($by_staff ? ($data['people'][(int) $proof['answered_by']] ?? lang('Staff')) : lang('Buyer'));
        $changes = ((string) $proof['answer_note'] !== '') && !$by_staff;
        $answer = '<div class="pg-text-2 mt-2">' . h($by_staff
                ? lang(array('string' => '{var:1} approved it for the buyer, {var:2}', 'vars' => array($name, pg_return_time_text($proof['answered_at']))))
                : lang(array('string' => '{var:1} answered, {var:2}', 'vars' => array($name, pg_return_time_text($proof['answered_at']))))) . '</div>'
            . (((string) $proof['answer_note'] !== '') ? '<div class="pg-text-2 text-break' . ($changes ? ' fw-bold' : '') . '" dir="auto">' . nl2br(h($proof['answer_note'])) . '</div>' : '');
    }

    return '<li class="py-3 border-bottom">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <strong class="pg-text-2 text-nowrap">' . h(lang(array('string' => 'Version {var:1}', 'vars' => array((int) $proof['version'])))) . '</strong>
            ' . pg_pill(pg_order_proof_status_label($proof['status'], $data['open'] ?? true), pg_order_proof_tone($proof['status'], $data['open'] ?? true)) . '
        </div>
        <div class="text-break">' . ($file
            ? '<a class="pg-link-secondary" href="' . h(pg_file_page_address($file['name'])) . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark me-1" aria-hidden="true"></i>' . h($file['title']) . '</a>'
            : '<span class="pg-text-meta">' . h(lang('The file is no longer in Files.')) . '</span>') . '</div>
        <div class="pg-text-meta">' . h(implode(' · ', array_filter($sent, 'strlen'))) . '</div>'
        . (((string) $proof['note'] !== '') ? '<div class="pg-text-2 text-break" dir="auto">' . nl2br(h($proof['note'])) . '</div>' : '')
        . $answer . '
    </li>';
}

/**
 * The block "Proof" under a line of View Order: folded while the line has no
 * proof and was sold without the mark, else open with a row a version. It
 * sits in the screen's own form, so its buttons only open the windows of
 * pg_order_proof_dialogs().
 *
 * @param int    $order_id
 * @param int    $order_item_id
 * @param string $name the line's name, plain text
 * @return string HTML, '' for a cart, before the upgrade, and for a closed line
 *                or one of a cancelled order that never had a proof
 */
function pg_order_proof_block($order_id, $order_item_id, $name)
{
    $data = pg_order_proof_panel_data($order_id);
    $line = $data['lines'][(int) $order_item_id] ?? array('state' => '', 'waits' => false, 'given_back' => false, 'booking_over' => false, 'proofs' => array());
    $data['open'] = $data['open'] && (pg_order_proof_line_closed($line) === '');

    if (!$data['ready'] || (!$data['open'] && !$line['proofs'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

    $newest = pg_order_proof_newest($line['proofs']);
    $rows = '';

    foreach ($line['proofs'] as $proof) {
        $rows .= pg_order_proof_version_html($proof, $data);
    }

    $body = ($rows !== '') ? '<ul class="list-unstyled mb-0">' . $rows . '</ul>'
        : '<p class="pg-text-2 mb-0">' . h(($line['state'] === 'to_send')
            ? lang('The buyer has to approve a proof before this is made. Send the first one.')
            : lang('Show the buyer a proof before it is made: the line then waits until it is approved.')) . '</p>';

    if ($data['open']) {
        $attributes = ' data-proof-item="' . (int) $order_item_id . '" data-proof-name="' . h($name) . '" data-proof-newest="' . (int) ($newest['id'] ?? 0) . '"';
        $answerable = $newest && ((string) $newest['status'] === 'sent');

        if (!$data['email'] && ($line['state'] !== '')) {
            $body .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang('The order has no e-mail address, so the buyer gets no mail: show the proof another way and approve it for them here.')) . '</p>';
        }

        $body .= '<div class="d-flex flex-wrap gap-2 mt-3 pg-print-none">
            <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="dialog" data-bs-target="#order_proof_send"' . $attributes . ' aria-label="' . h(lang('Send a proof') . ': ' . $name) . '"><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send a proof')) . '</button>
            ' . ($answerable ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="dialog" data-bs-target="#order_proof_approve"' . $attributes . ' aria-label="' . h(lang('Approve for the buyer') . ': ' . $name) . '"><i class="bi bi-check2-circle" aria-hidden="true"></i>' . h(lang('Approve for the buyer')) . '</button>' : '') . '
        </div>';
    }

    return '<div class="mt-4">' . pg_sub_fold(lang('Proof'), ($line['state'] !== '') ? pg_order_proof_state_shown($line['state'], $data['open']) : lang('Not asked for'), $body, 'order_proof_' . (int) $order_item_id, $line['state'] !== '') . '</div>';
}

/**
 * The two windows the blocks' buttons open, outside View Order's own form.
 * After a refusal the window opens again with what was typed.
 *
 * @param int $order_id
 * @return string HTML, '' when no proof can be sent
 */
function pg_order_proof_dialogs($order_id)
{
    $data = pg_order_proof_panel_data($order_id);

    if (!$data['ready'] || !$data['open']) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $kept = $_SESSION['software']['order_proof_form'] ?? array();
    unset($_SESSION['software']['order_proof_form']);
    $kept = (is_array($kept) && ((int) ($kept['order_id'] ?? 0) === (int) $order_id)) ? $kept : array();
    $note = function ($request) use ($kept) {
        return (($kept['request'] ?? '') === $request) ? (string) $kept['note'] : '';
    };
    $dialog = function ($id, $request, $title, $body, $button) use ($order_id) {
        return '
        <dialog class="dialog" id="' . $id . '" aria-labelledby="' . $id . '_title">
            <form method="post" action="order_proof.php" enctype="multipart/form-data" class="d-contents disable_shortcut" data-order-proof-form>
                ' . get_token_field() . '
                <input type="hidden" name="request" value="' . $request . '">
                <input type="hidden" name="order_id" value="' . (int) $order_id . '">
                <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
                <input type="hidden" name="item" value="">
                <input type="hidden" name="newest" value="">
                <div class="dialog-header">
                    <h5 class="dialog-title" id="' . $id . '_title">' . h($title) . '</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                </div>
                <div class="dialog-body">
                    <p class="pg-title-section text-break mb-4" data-order-proof-name></p>
                    ' . $body . '
                </div>
                <div class="dialog-footer">
                    <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                    <button type="submit" class="pg-button pg-button-fill">' . h($button) . '</button>
                </div>
            </form>
        </dialog>';
    };

    return $dialog('order_proof_send', 'send', lang('Send a proof'),
            '<div class="mb-4">
                <label class="pg-field-label" for="order_proof_file">' . h(lang('A file from this computer')) . '</label>
                <input type="file" class="form-control" id="order_proof_file" name="proof_file" aria-describedby="order_proof_file_help">
                <div class="form-text" id="order_proof_file_help">' . h(lang(array('string' => 'Up to {var:1}', 'vars' => array(pg_file_box_size(pg_upload_limits()['file_max']))))) . '</div>
            </div>
            <div class="mb-4">
                <label class="pg-field-label" for="order_proof_file_id">' . h(lang('or a file from Files')) . '</label>
                ' . pg_picker_field('file', 'proof_file_id', '', array('id' => 'order_proof_file_id', 'title' => lang('Choose a file'), 'describedby' => 'order_proof_file_id_help')) . '
                <div class="form-text" id="order_proof_file_id_help">' . h(lang('The proof keeps a copy of its own, so changing the file later does not change what was approved.')) . '</div>
            </div>
            <div>
                <label class="pg-field-label" for="order_proof_send_note">' . h(lang('A note to the buyer')) . '</label>
                <textarea class="form-control" id="order_proof_send_note" name="note" rows="3" maxlength="' . PG_ORDER_PROOF_TEXT_MAX . '">' . h($note('send')) . '</textarea>
            </div>', lang('Send a proof'))
        . $dialog('order_proof_approve', 'approve', lang('Approve for the buyer'),
            '<p class="pg-text-2">' . h(lang('The approval is kept as given by you for the buyer. It cannot be taken back; a new version asks again.')) . '</p>
            <div>
                <label class="pg-field-label" for="order_proof_approve_note">' . h(lang('How did the buyer approve it?')) . '</label>
                <textarea class="form-control" id="order_proof_approve_note" name="note" rows="3" maxlength="' . PG_ORDER_PROOF_TEXT_MAX . '" placeholder="' . h(lang('By phone, today at 14:20')) . '" required>' . h($note('approve')) . '</textarea>
            </div>', lang('Approve'))
        . pg_picker_script()
        . pg_order_proof_script($kept ? array('window' => 'order_proof_' . $kept['request'], 'item' => (int) $kept['item']) : null);
}

/**
 * What the windows and the shipment cards need of the browser: a window is
 * filled from the button that opened it and sent once; a reason typed on a
 * shipment card goes along with its Create Label, which is a form of its own.
 *
 * @param array|null $reopen window, item: opened again after a refusal
 * @return string HTML
 */
function pg_order_proof_script($reopen = null)
{
    return '
        <script>
        (function () {
            document.addEventListener("click", function (event) {
                var button = event.target.closest("[data-proof-item]");
                if (!button) { return; }
                var dialog = document.querySelector(button.getAttribute("data-bs-target"));
                if (!dialog) { return; }
                dialog.querySelector("[name=item]").value = button.getAttribute("data-proof-item");
                dialog.querySelector("[name=newest]").value = button.getAttribute("data-proof-newest");
                dialog.querySelector("[data-order-proof-name]").textContent = button.getAttribute("data-proof-name");
            }, true);
            document.addEventListener("submit", function (event) {
                var form = event.target;
                if (form.hasAttribute("data-order-proof-form")) {
                    if (form.getAttribute("data-sent")) { event.preventDefault(); return; }
                    form.setAttribute("data-sent", "1");
                    return;
                }
                if (form.id !== "shipment-label-form") { return; }
                var asked = /^(?:create|marketplace)-(\d+)$/.exec(event.submitter ? event.submitter.value : "");
                var typed = asked ? document.getElementById("proof_reason_" + asked[1]) : null;
                var field = form.querySelector("[name=proof_reason]");
                if (!field) {
                    field = document.createElement("input");
                    field.type = "hidden";
                    field.name = "proof_reason";
                    form.appendChild(field);
                }
                field.value = typed ? typed.value : "";
            }, true);
            window.addEventListener("pageshow", function () {
                document.querySelectorAll("[data-order-proof-form]").forEach(function (form) { form.removeAttribute("data-sent"); });
            });' . ($reopen ? '
            window.addEventListener("load", function () {
                var button = document.querySelector("[data-bs-target=\"#' . h($reopen['window']) . '\"][data-proof-item=\"' . (int) $reopen['item'] . '\"]");
                if (button) { button.click(); }
            });' : '') . '
        })();
        </script>';
}

/**
 * The part of a shipment card that says which of its lines hold the parcel
 * back, with the reason for shipping it all the same folded under it. Save,
 * "Mark as shipped" and Create Label read the reason.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return string HTML, '' when no line of the address waits
 */
function pg_order_proof_hold_html($order_id, $ship_to_id)
{
    $lines = pg_order_proof_ship_lines($order_id, $ship_to_id);

    if (!$lines || ((int) $ship_to_id <= 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

    $name = 'proof_reason_' . (int) $ship_to_id;
    $form = new liveform('view_order');
    $typed = $form->get($name);
    $typed = is_scalar($typed) ? (string) $typed : '';

    return '<section class="pg-kind-card pg-tone-amber pg-print-none my-4" aria-labelledby="' . $name . '_title">
            <div class="pg-kind-head">
                <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-hourglass-split"></span></span>
                <h3 class="pg-kind-label mb-0" id="' . $name . '_title">' . h(lang('Waiting for proof approval')) . '</h3>
            </div>
            <div class="pg-kind-body">
                <p class="pg-text-2 mb-3 text-break">' . h(lang(array('string' => 'Not to be shipped yet: the buyer has not approved the proof of {var:1}. To send the other goods of this address first, set the shipped quantity of what waits to 0.', 'vars' => array(pg_order_proof_ship_names($lines))))) . '</p>
                ' . pg_sub_fold(lang('Ship it all the same'), '', '<label class="pg-field-label" for="' . $name . '">' . h(lang('Reason')) . '</label>
                <input type="text" class="form-control" id="' . $name . '" name="' . $name . '" value="' . h($typed) . '" maxlength="' . PG_ORDER_PROOF_REASON_MAX . '" autocomplete="off" aria-describedby="' . $name . '_help">
                <div class="form-text" id="' . $name . '_help">' . h(lang('With a reason written here, Save, Mark as shipped and Create Label go through. The reason is written to the activity log with your name.')) . '</div>', '', $typed !== '') . '
            </div>
        </section>';
}

/**
 * Releases the addresses of a posted View Order for which a reason was typed.
 * The caller has checked that the person manages commerce.
 *
 * @param array $post $_POST
 */
function pg_order_proof_release_posted(array $post)
{
    foreach ($post as $name => $value) {
        if (is_string($value) && (preg_match('/^proof_reason_([1-9][0-9]*)$/D', (string) $name, $part) === 1)) {
            pg_order_proof_ship_release((int) $part[1], $value);
        }
    }
}

/* ---------------------------------------------------------------------------
   What the windows do (order_proof.php)
   --------------------------------------------------------------------------- */

/**
 * Whether the block a person pressed a button in still shows the line as it
 * is: somebody else may have sent a version since. Read under the order's
 * lock.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $newest the newest version's id the person saw, 0 for none
 * @return string '' to go on, else a code of pg_order_proof_refusal()
 */
function pg_order_proof_panel_changed($order_id, $order_item_id, $newest)
{
    $line = pg_order_proof_line($order_item_id);

    if (!$line || ((int) $line['order_id'] !== (int) $order_id)) {
        return 'gone';
    }

    $now = (int) db_value("SELECT id FROM order_item_proofs WHERE order_item_id = '" . (int) $order_item_id . "' ORDER BY version DESC LIMIT 1");

    return ($now === (int) $newest) ? '' : 'meanwhile';
}

/**
 * Whether a file was uploaded with the form, or tried to be.
 *
 * @param mixed $upload $_FILES entry
 * @return bool
 */
function pg_order_proof_panel_uploaded($upload)
{
    return is_array($upload) && isset($upload['error']) && !is_array($upload['error']) && ((int) $upload['error'] !== UPLOAD_ERR_NO_FILE);
}

/**
 * A phone's HEIC photo, under its own name or as "image.jpg": most browsers
 * show nothing of it, and nobody approves what they cannot see.
 *
 * @param string $name
 * @param string $path the bytes, '' for none
 * @return string a sentence for the person, '' for any other file
 */
function pg_order_proof_panel_heic_refusal($name, $path)
{
    $named = in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), array('heic', 'heif'), true);

    return ($named || (($path !== '') && pg_image_file_heic($path))) ? pg_image_heic_refusal($name) : '';
}

/**
 * Why the file given cannot be a proof's, '' for nothing. Writes nothing.
 *
 * @param mixed $upload  as pg_order_proof_panel_file()
 * @param int   $file_id
 * @param array $user
 * @return string a sentence for the person
 */
function pg_order_proof_panel_file_refusal($upload, $file_id, array $user)
{
    if (pg_order_proof_panel_uploaded($upload)) {
        $refusal = pg_pfu_file_refusal($upload, pg_pfu_rule_clean(array()), pg_upload_limits()['file_max']);

        return ($refusal === '') ? pg_order_proof_panel_heic_refusal((string) ($upload['name'] ?? ''), (string) ($upload['tmp_name'] ?? '')) : $refusal;
    }

    if ((int) $file_id <= 0) {
        return pg_order_proof_refusal('file');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");

    if ($name === '') {
        return lang('This file is no longer in Files; choose another.');
    }

    if (pg_file_refused((int) $file_id, $user)) {
        return lang('You may not open this file, so it cannot be sent.');
    }

    return pg_upload_name_blocked($name) ? lang(array('string' => '{var:1} cannot be uploaded: this type of file is not accepted.', 'vars' => array($name)))
        : pg_order_proof_panel_heic_refusal($name, pg_file_reader_path($name));
}

/**
 * The proof's own file: the one uploaded, else a copy of the one picked from
 * Files, in the private folder "Order proofs".
 *
 * @param mixed $upload  $_FILES entry
 * @param int   $file_id a file of Files, 0 for none
 * @param array $user    id, role, as validate_user() gives it
 * @return array error ('' for none), file (id, name, size; null on an error)
 */
function pg_order_proof_panel_file($upload, $file_id, array $user)
{
    $refused = function ($error) {
        return array('error' => $error, 'file' => null);
    };
    $failed = lang('The file could not be saved. Try again.');
    $error = pg_order_proof_panel_file_refusal($upload, $file_id, $user);

    if ($error !== '') {
        return $refused($error);
    }

    $folder_id = pg_cf_private_folder(pg_log_lang(array('string' => 'Order proofs')));

    if ($folder_id <= 0) {
        return $refused($failed);
    }

    $given = pg_order_proof_panel_uploaded($upload);
    $file = $given ? pg_pfu_place($upload, $folder_id, (int) $user['id']) : pg_pfu_copy_file((int) $file_id, $folder_id, (int) $user['id']);

    return $file ? array('error' => '', 'file' => $file) : $refused($failed);
}

/**
 * "Send a proof": the next version of a line's proof with its file.
 *
 * @param int   $order_id
 * @param int   $order_item_id
 * @param int   $newest  as pg_order_proof_panel_changed()
 * @param mixed $upload  $_FILES entry
 * @param int   $file_id a file of Files, 0 for none
 * @param string $note
 * @param array $user    id, role; log_user: the username for the activity log
 *                       where nobody is signed in (the API)
 * @return array ok, code (file for a file refused), error, proof
 */
function pg_order_proof_panel_send($order_id, $order_item_id, $newest, $upload, $file_id, $note, array $user)
{
    // What would refuse the version is asked before a file is written.
    $problem = pg_order_proof_panel_changed($order_id, $order_item_id, $newest);
    $problem = ($problem === '') ? pg_order_proof_send_problem(pg_order_proof_line($order_item_id), 1, trim((string) $note)) : $problem;

    if ($problem !== '') {
        return pg_order_proof_refused($problem);
    }

    $kept = pg_order_proof_panel_file($upload, $file_id, $user);

    if ($kept['file'] === null) {
        return array('error' => $kept['error']) + pg_order_proof_refused('file');
    }

    $sent = pg_order_proof_send($order_item_id, $kept['file']['id'], $note, (int) $user['id']);

    if (!$sent['ok']) {
        pg_pfu_take_back($kept['file']);

        return $sent;
    }

    log_activity(lang(array(
        'string' => 'Version {var:1} of a proof was sent for order ({var:2}).',
        'vars' => array((int) $sent['proof']['version'], db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'")),
    )), (string) ($user['log_user'] ?? ''));

    return $sent;
}

/**
 * "Approve for the buyer": staff write down that the buyer approved the
 * newest version, and how.
 *
 * @param int    $order_id
 * @param int    $order_item_id
 * @param int    $newest the version the person saw and approves
 * @param string $note
 * @param array  $user   id; log_user as pg_order_proof_panel_send()
 * @return array ok, code, error, proof
 */
function pg_order_proof_panel_approve($order_id, $order_item_id, $newest, $note, array $user)
{
    $changed = pg_order_proof_panel_changed($order_id, $order_item_id, $newest);

    if ($changed !== '') {
        return pg_order_proof_refused($changed);
    }

    $person = db_item("SELECT user.user_username, contacts.first_name, contacts.last_name, contacts.business_country FROM user LEFT JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . (int) $user['id'] . "'");
    $name = $person ? pg_user_display_name($person['first_name'], $person['last_name'], $person['user_username'], $person['business_country']) : '';
    $answer = pg_order_proof_answer($newest, 'approved', $name, $note, (int) $user['id']);

    if ($answer['ok']) {
        log_activity(lang(array(
            'string' => 'Version {var:1} of a proof of order ({var:2}) was approved for the buyer: {var:3}',
            'vars' => array((int) $answer['proof']['version'], db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'"), (string) $answer['proof']['answer_note']),
        )), (string) ($user['log_user'] ?? ''));
    }

    return $answer;
}

/**
 * The one place where the buyer is told of a version that was sent, or that
 * staff approved one for them.
 *
 * @param array $proof the order_item_proofs row after the write
 * @return string '' when a mail went out, else why none did, for the person
 */
function pg_order_proof_tell_buyer(array $proof)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_mail.php');

    $told = ((string) $proof['status'] === 'approved') ? pg_order_proof_mail_approved($proof['id']) : pg_order_proof_mail_sent($proof['id']);

    if ($told) {
        return '';
    }

    $reasons = array(
        'address' => lang('No e-mail went to the buyer, as the order has no e-mail address: tell them yourself.'),
        'page' => lang('No e-mail went to the buyer, as they have no way to the proof\'s page: the site has no encryption key of its own and the order no account. Tell them yourself.'),
    );

    return $reasons[pg_order_proof_mail_problem($proof['id'])] ?? lang('No e-mail went to the buyer: tell them yourself.');
}
