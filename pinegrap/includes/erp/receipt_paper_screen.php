<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - Print and E-mail on a receipt's own screen (erp_receipt.php): the
 * toolbar, the e-mail card with every e-mail the paper went out in, and what
 * the card's form does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_paper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

/**
 * The e-mail form was sent: "Use this address", which keeps what is typed, or
 * Send the e-mail. The answer waits in the session for the card, which the
 * page lands on.
 *
 * @param array $receipt  erp_receipt()
 * @param array $user     validate_user() row
 * @return void
 */
function erp_receipt_mail_posted(array $receipt, $user)
{
    pg_request_single_values(array('mail_to', 'mail_subject', 'mail_message', 'contact_address'));

    $id = (int) $receipt['id'];
    $draft = array(
        'to' => mb_substr((string) ($_POST['mail_to'] ?? ''), 0, 500),
        'subject' => mb_substr((string) ($_POST['mail_subject'] ?? ''), 0, 255),
        'message' => mb_substr((string) ($_POST['mail_message'] ?? ''), 0, 5000),
    );

    if (isset($_POST['contact_address'])) {
        $used = pg_erp_account_address_use((int) $receipt['account_id'], $user, $_POST['contact_address']);
        $draft['to'] = $used['success'] ? pg_erp_address_followed($draft['to'], $used['before'], $used['after']) : trim($draft['to']);
        $result = array('success' => $used['success'], 'text' => $used['text'], 'field' => '');

        // An empty recipient is left out, so the box starts with the
        // account's address as on a first visit.
        if ($draft['to'] === '') {
            unset($draft['to']);
        }
    } else {
        // Sent once more after the first answer was lost: one e-mail.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $sent = pg_form_saved_once_answer('erp_receipt_mail', function () use ($id, $draft, $user) {
            return erp_receipt_mail_send($id, $draft['to'], $draft['subject'], $draft['message'], (int) $user['id']);
        });
        $result = array('success' => $sent['success'], 'text' => $sent['success'] ? lang('The paper was e-mailed.') : $sent['error'], 'field' => $sent['field']);
        $draft = $sent['success'] ? null : $draft;
    }

    $_SESSION['software']['erp_receipt_mail'][$id] = array('result' => $result, 'draft' => $draft);
}

/**
 * Print, E-mail and the rest of the receipt's toolbar.
 *
 * @param array  $paper     erp_receipt_paper()
 * @param bool   $can_mail  the card has its form
 * @param string $more      markup of the buttons beside them
 * @return string  HTML, '' when nothing is offered
 */
function erp_receipt_toolbar(array $paper, $can_mail, $more)
{
    if (erp_receipt_paper_refusal($paper) !== '') {
        return pg_screen_toolbar(array('secondary' => $more));
    }

    $url = 'get_erp_receipt_pdf.php?id=' . (int) $paper['receipt']['id'];

    return pg_screen_toolbar(array(
        'primary' => '<a class="pg-button pg-button-fill" href="' . h($url . '&html=1&print=1') . '" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i>' . lang('Print') . '</a>',
        'secondary' => ($can_mail ? '<a class="pg-button pg-button-ghost" href="#erp-mail"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('E-mail') . '</a>' : '')
            . '<a class="pg-button pg-button-ghost" href="' . h($url) . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>' . lang('PDF') . '</a>'
            . $more,
    ));
}

/**
 * The e-mail card: the form, the answer of the last press and the e-mails the
 * paper already went out in.
 *
 * @param array  $paper     erp_receipt_paper()
 * @param array  $user      validate_user() row
 * @param bool   $readonly  the accountant's right: the list without the form
 * @param string $hidden    markup of the hidden fields the screen's forms carry
 * @param array  $letters   erp_receipt_paper_letters()
 * @return array  html: '' when there is nothing to show; can_mail: bool
 */
function erp_receipt_mail_card(array $paper, $user, $readonly, $hidden, array $letters)
{
    $id = (int) $paper['receipt']['id'];
    $kept = $_SESSION['software']['erp_receipt_mail'][$id] ?? array();
    unset($_SESSION['software']['erp_receipt_mail'][$id]);

    if (!erp_mail_ready() || (erp_receipt_paper_refusal($paper) !== '')) {
        return array('html' => '', 'can_mail' => false);
    }

    $statuses = erp_mail_statuses();
    $output_rows = '';

    foreach (erp_mail_history('receipt', $id) as $mail) {
        $status = $statuses[(string) $mail['status']] ?? array((string) $mail['status'], 'secondary');
        $output_rows .= '
                            <tr>
                                <td class="text-nowrap" data-sort="' . (int) $mail['created_at'] . '">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $mail['created_at']), 'date and time')) . '</td>
                                <td class="text-break" style="min-width:14rem">' . h(pg_privacy_shown_address($mail['to_address'], 'words'))
                                    . (((string) $mail['attachments'] !== '') ? '<div class="small fg-secondary"><i class="bi bi-paperclip" aria-hidden="true"></i> ' . h((string) $mail['attachments']) . '</div>' : '')
                                    . (((string) $mail['error'] !== '') ? '<div class="small fg-danger">' . h((string) $mail['error']) . '</div>' : '') . '</td>
                                <td>' . h(((string) $mail['created_by_name'] !== '') ? (string) $mail['created_by_name'] : '—') . '</td>
                                <td><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span></td>
                            </tr>';
    }

    $refusal = erp_receipt_mail_refusal($paper);
    $can_mail = ($refusal === '') && !$readonly;
    $result = $kept['result'] ?? null;
    $output_result = '';
    $output_form = '';

    if (is_array($result)) {
        $output_result = '<div id="erp-mail-result" class="alert theme-' . ($result['success'] ? 'success' : 'danger') . ' d-flex align-items-start gap-3" role="' . ($result['success'] ? 'status' : 'alert') . '">'
            . '<i class="bi ' . ($result['success'] ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill') . '" aria-hidden="true"></i><div class="flex-grow-1 min-w-0">' . h((string) $result['text']) . '</div></div>';
    }

    if ($can_mail) {
        $values = (array) ($kept['draft'] ?? array()) + erp_receipt_mail_defaults($paper);
        $invalid = is_array($result) && ($result['field'] === 'mail_to');
        // The button of the notice stands before Send the e-mail, and Enter in
        // a box presses the first one: a hidden plain submit takes that place.
        $address = pg_erp_account_address_html(pg_erp_account_address((int) $paper['receipt']['account_id']), pg_erp_account_address_may_use($user));
        $address = ($address === '') ? '' : '<div class="col-12"><button type="submit" class="d-none" tabindex="-1" aria-hidden="true"></button>' . $address . '</div>';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $output_form = '
                    <form name="mail_form" action="erp_receipt.php" method="post" class="row g-3" data-erp-send-once>
                        ' . $hidden . pg_form_saved_once_field() . '
                        <input type="hidden" name="erp_action" value="mail" />
                        ' . $address . '
                        <div class="col-12 md:col-6">
                            <label class="form-label" for="mail_to">' . lang('Recipient e-mail') . '</label>
                            <input type="text" class="form-control' . ($invalid ? ' is-invalid' : '') . '" id="mail_to" name="mail_to" value="' . h((string) $values['to']) . '" maxlength="500" inputmode="email" spellcheck="false" autocapitalize="off" autocomplete="off" required' . ($invalid ? ' aria-invalid="true" aria-describedby="erp-mail-result"' : '') . ' />
                            <div class="form-text">' . (((string) $values['to'] === '') ? lang('The account has no e-mail address. Type one, or add it to the account.') : lang('More than one address: separate them with commas.')) . '</div>
                        </div>
                        <div class="col-12 md:col-6">
                            <label class="form-label" for="mail_subject">' . lang('Subject') . '</label>
                            <input type="text" class="form-control" id="mail_subject" name="mail_subject" value="' . h((string) $values['subject']) . '" maxlength="255" />
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="mail_message">' . lang('Message') . '</label>
                            <textarea class="form-control" id="mail_message" name="mail_message" rows="3" maxlength="5000">' . h((string) $values['message']) . '</textarea>
                            <div class="form-text"><i class="bi bi-paperclip" aria-hidden="true"></i> ' . lang('The paper is attached as a PDF, as it stands when it is sent.') . '</div>
                            ' . erp_pdf_letters_send_note($letters, 'get_erp_receipt_pdf.php?id=' . $id) . '
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
                            <button type="submit" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('Send the e-mail') . '</button>
                            <span class="small fg-secondary" role="status" aria-live="polite" data-erp-send-once-status></span>
                        </div>
                    </form>' . erp_receipt_mail_script();
    } elseif ($refusal !== '') {
        $output_form = '<p class="fg-secondary mb-0">' . h($refusal) . '</p>';
    }

    if (($output_form === '') && ($output_rows === '') && ($output_result === '')) {
        return array('html' => '', 'can_mail' => false);
    }

    return array('can_mail' => $can_mail, 'html' => '
            <div class="card my-7" id="erp-mail">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('E-mail the paper') . '</h2>
                ' . ((($output_form !== '') || ($output_result !== '')) ? '<div class="card-body">' . $output_result . $output_form . '</div>' : '')
                . (($output_rows !== '') ? '
                <div class="card-body p-0 border-top table-responsive">
                    <table class="table table-sm mb-0" data-pg-sort>
                        <thead><tr><th>' . lang('Date') . '</th><th>' . lang('Recipient') . '</th><th>' . lang('Sent by') . '</th><th>' . lang('Status') . '</th></tr></thead>
                        <tbody>' . $output_rows . '
                        </tbody>
                    </table>
                </div>' : '') . '
            </div>');
}

/**
 * The form is sent once a press: the PDF and the mail are made inside the
 * request, which can outlast the window's own guard (ui/send-once-screens).
 *
 * @return string  HTML
 */
function erp_receipt_mail_script()
{
    return '
<script>
(function () {
    var sent = false;
    var tell = function (form, text) {
        var status = form.querySelector("[data-erp-send-once-status]");
        if (status) { status.textContent = text; }
    };
    window.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || !form.hasAttribute || !form.hasAttribute("data-erp-send-once")) { return; }
        if (sent) { event.preventDefault(); return; }
        if (event.defaultPrevented) { return; }
        sent = form;
        form.setAttribute("aria-busy", "true");
        tell(form, "' . escape_javascript(lang('Working on it. Wait for the answer before leaving this page.')) . '");
    });
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted || !sent) { return; }
        sent.removeAttribute("aria-busy");
        tell(sent, "");
        sent = false;
    });
})();
</script>';
}
