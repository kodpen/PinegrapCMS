<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the e-document of an invoice through the external API: sent, handed
 * to the tax authority and asked after with the functions the invoice screen
 * calls (includes/erp/edoc/service.php). What the screen keeps the operator
 * from sending (a buyer with fields missing, a date the provider refuses) is
 * refused here before the provider is asked.
 *
 * An answer that settles nothing is 409 edocument_unclear, never a success
 * and never a plain refusal: the document may exist at the provider.
 *
 * Loaded only by the calls that use it: the route rows name this file
 * (api_route_load()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The invoice of a call, or the answer that there is none or that the store
 * has not run the update e-documents came with.
 *
 * @param int $invoice_id
 * @return array  An erp_invoices row
 */
function erp_api_edocument_invoice($invoice_id)
{
    $invoice = erp_api_invoice_for_write((int) $invoice_id);

    if (!erp_edoc_installed()) {
        api_fail(503, 'service_unavailable', lang('E-documents come with the software update; run the update to use them.'));
    }

    return $invoice;
}

/**
 * Whether the invoice has gone, or is going, to the provider.
 *
 * @param array $invoice  An erp_invoices row
 * @return bool
 */
function erp_api_edocument_gone($invoice)
{
    return in_array((string) $invoice['edoc_status'], array('queued', 'sending', 'sent', 'accepted'), true)
        && !erp_edoc_invoice_send_stalled($invoice);
}

/**
 * Why the invoice is not sent now. No provider is asked and nothing is
 * written.
 *
 * @param array $invoice    An erp_invoices row
 * @param bool  $confirmed  a person looked at the provider: the document of
 *                          an unanswered send is not there
 * @return array ['code' => string, 'message' => string], code '' for nothing
 */
function erp_api_edocument_send_refusal($invoice, $confirmed)
{
    $gate = erp_edoc_invoice_can_send($invoice);

    if (!$gate['ok']) {
        $code = 'edocument_not_sendable';

        if (((string) $invoice['direction'] === 'sales') && !in_array((string) $invoice['status'], array('draft', 'cancelled'), true) && ($gate['provider'] !== '')) {
            if (erp_api_edocument_gone($invoice)) {
                $code = 'edocument_already_sent';
            } elseif (erp_edoc_invoice_held_refusal($invoice) !== '') {
                $code = 'edocument_held';
            }
        }

        return array('code' => $code, 'message' => (string) $gate['reason']);
    }

    if (!$confirmed && erp_edoc_invoice_send_unclear($invoice)) {
        return array('code' => 'edocument_unclear', 'message' => lang('The last send of this invoice ended without an answer, so the document may already be at the e-document provider. Look there first; send confirm_unclear true only when it is not there.'));
    }

    if (erp_edoc_invoice_party_editable($invoice)) {
        $missing = array_merge((array) erp_edoc_invoice_party_missing($invoice)['fields'], (array) erp_edoc_invoice_document_missing($invoice)['fields']);

        if (!empty($missing)) {
            return array('code' => 'edocument_incomplete', 'message' => lang(array(
                'string' => 'The e-document needs these fields, which are empty: {var:1}. Complete them on the account or on the invoice screen, then send it again.',
                'vars' => implode(', ', $missing),
            )));
        }
    }

    $refused = erp_edoc_invoice_date_refusal($invoice);

    if ($refused['refused'] && ($refused['latest'] !== '') && (erp_edoc_invoice_date_behind($invoice) !== '')) {
        return array('code' => 'edocument_date_refused', 'message' => lang(array(
            'string' => 'The e-document provider refused the invoice date: a document dated {var:1} has already gone. Move the date on the invoice screen, then send it again.',
            'vars' => $refused['latest'],
        )));
    }

    $lines = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice['id'] . "' ORDER BY line_no ASC, id ASC");

    foreach ($lines as $index => $line) {
        $lines[$index]['vat_exemption_code'] = erp_vat_line_exemption_code($line);
    }

    $exemption = erp_vat_exemption_missing_refusal($lines);

    return array('code' => ($exemption !== '') ? 'edocument_incomplete' : '', 'message' => $exemption);
}

/**
 * Why the draft the provider keeps is not handed to the tax authority now.
 *
 * @param array $invoice    An erp_invoices row
 * @param bool  $confirmed  a person looked at the provider: the document of
 *                          an unanswered hand-over is still a draft there
 * @return array ['code' => string, 'message' => string], code '' for nothing
 */
function erp_api_edocument_hand_over_refusal($invoice, $confirmed)
{
    if (erp_api_edocument_gone($invoice)) {
        return array('code' => 'edocument_already_sent', 'message' => lang('The document has already gone; ask after its status instead of handing it over twice.'));
    }

    $refusal = erp_edoc_invoice_submit_refusal($invoice);

    if ($refusal !== '') {
        return array('code' => 'edocument_not_sendable', 'message' => $refusal);
    }

    if (((string) $invoice['edoc_status'] !== 'created') || !erp_edoc_supports('submit_invoice', (string) $invoice['edoc_provider'])) {
        return array('code' => 'edocument_not_sendable', 'message' => lang('Only a draft the e-document provider keeps is handed to GİB. Ask after its status first.'));
    }

    if (!$confirmed && erp_edoc_invoice_hand_over_unclear($invoice)) {
        return array('code' => 'edocument_unclear', 'message' => lang('The last hand-over of this document ended without an answer, so GİB may already have it. Refresh its state first; send confirm_unclear true only when it is still a draft at the e-document provider.'));
    }

    return array('code' => '', 'message' => '');
}

/**
 * The state of the e-document as the store keeps it, and what can be done
 * with it now. Declared by erp_api_edocument_schema().
 *
 * @param array $invoice  An erp_invoices row
 * @return array
 */
function erp_api_edocument_present($invoice)
{
    $send = erp_api_edocument_send_refusal($invoice, false);
    $carrier = ((string) $invoice['edoc_provider'] !== '') ? (string) $invoice['edoc_provider'] : erp_edoc_active();

    return array(
        'invoice_id' => (int) $invoice['id'],
        'number' => (string) $invoice['full_number'],
        'status' => (string) $invoice['edoc_status'],
        'kind' => (string) $invoice['edoc_kind'],
        'provider' => (string) $invoice['edoc_provider'],
        'external_id' => (string) $invoice['edoc_external_id'],
        'gib_number' => (string) $invoice['gib_number'],
        'gib_uuid' => (string) $invoice['gib_uuid'],
        'sent_at' => api_time((int) $invoice['edoc_sent_at']),
        // The provider's last words: a refusal, or what it says of the state.
        'message' => erp_edoc_invoice_last_message($invoice),
        'is_test' => ($carrier !== '') && !empty(erp_edoc_environment($carrier)['is_test']),
        'can_send' => ($send['code'] === ''),
        'send_refusal' => ($send['code'] !== '') ? $send['code'] : null,
        'send_refusal_message' => ($send['code'] !== '') ? $send['message'] : null,
        'can_hand_over' => (erp_api_edocument_hand_over_refusal($invoice, false)['code'] === ''),
        'can_refresh' => ((string) $invoice['edoc_provider'] !== '') && ((string) $invoice['edoc_external_id'] !== ''),
    );
}

/**
 * GET /erp/invoices/{id}/edocument. The provider is not asked.
 */
function erp_api_invoices_edocument_get($params)
{
    api_ok(erp_api_edocument_present(erp_api_edocument_invoice($params['id'])));
}

/**
 * The refusal of a send or a hand-over the provider was asked for.
 *
 * @param int   $invoice_id
 * @param array $result  erp_edoc_invoice_send() or erp_edoc_invoice_submit()
 */
function erp_api_edocument_fail($invoice_id, $result)
{
    $invoice = erp_api_invoice_for_write($invoice_id);
    $error = (string) $result['error'];

    if (!empty($result['unclear'])) {
        api_fail(409, 'edocument_unclear', lang('The e-document provider did not say whether it took the document; do not send it again before its state is known.') . ' ' . $error);
    }

    // Another request sent it meanwhile.
    if (erp_api_edocument_gone($invoice)) {
        api_fail(409, 'edocument_already_sent', $error);
    }

    api_fail(409, ((string) $invoice['edoc_status'] === 'created') ? 'edocument_not_handed_over' : 'edocument_refused', $error);
}

/**
 * POST /erp/invoices/{id}/edocument: Send to the provider, or with hand_over
 * Hand to GİB, of the invoice screen.
 */
function erp_api_invoices_edocument_send($params)
{
    $invoice = erp_api_edocument_invoice($params['id']);
    $hand_over = !empty($params['hand_over']);
    $confirmed = !empty($params['confirm_unclear']);
    $refusal = $hand_over
        ? erp_api_edocument_hand_over_refusal($invoice, $confirmed)
        : erp_api_edocument_send_refusal($invoice, $confirmed);

    if ($refusal['code'] !== '') {
        api_fail(409, $refusal['code'], $refusal['message']);
    }

    $provider = $hand_over ? (string) $invoice['edoc_provider'] : erp_edoc_active();

    api_dry_run_stop($hand_over ? 'handed_over' : 'sent', 'erp_invoice_edocument', array(
        'invoice_id' => (int) $invoice['id'],
        'number' => (string) $invoice['full_number'],
        'provider' => $provider,
        'is_test' => !empty(erp_edoc_environment($provider)['is_test']),
        // Whether the call goes as far as the tax authority or leaves a draft.
        'reaches_gib' => $hand_over || erp_edoc_autosend() || !erp_edoc_supports('submit_invoice', $provider),
    ));

    if ($confirmed) {
        erp_edoc_invoice_unclear_confirm((int) $invoice['id']);
    }

    $user_id = (int) erp_api_owner()['id'];
    $result = $hand_over ? erp_edoc_invoice_submit((int) $invoice['id'], $user_id) : erp_edoc_invoice_send((int) $invoice['id'], $user_id);

    if (empty($result['success'])) {
        erp_api_edocument_fail((int) $invoice['id'], $result);
    }

    erp_api_log($hand_over
        ? lang(array('string' => 'The e-document of ERP invoice {var:1} was handed to GİB through the API.', 'vars' => (string) $invoice['full_number']))
        : lang(array('string' => 'The e-document of ERP invoice {var:1} was sent through the API.', 'vars' => (string) $invoice['full_number'])));

    api_ok(erp_api_edocument_present(erp_api_invoice_for_write((int) $invoice['id'])));
}

/**
 * POST /erp/invoices/{id}/edocument/refresh: Ask After the Status.
 */
function erp_api_invoices_edocument_refresh($params)
{
    $invoice = erp_api_edocument_invoice($params['id']);

    if (((string) $invoice['edoc_provider'] === '') || ((string) $invoice['edoc_external_id'] === '')) {
        api_fail(409, 'edocument_not_sent', lang('The document has not been sent to a provider.'));
    }

    // An answer that the document was issued lower than the invoice gives the
    // difference up, which can be the last of what the invoice asks for.
    if (($given = erp_remainder_edoc_may_give($invoice)) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_allocations.php');
        erp_api_invoice_cards_gate((int) $invoice['id'], $given, 0, 'id');
    }

    api_dry_run_stop('refreshed', 'erp_invoice_edocument', array('invoice_id' => (int) $invoice['id'], 'provider' => (string) $invoice['edoc_provider']));

    $result = erp_edoc_invoice_poll((int) $invoice['id']);

    if (empty($result['success'])) {
        api_fail(503, 'service_unavailable', (string) $result['error']);
    }

    api_ok(erp_api_edocument_present(erp_api_invoice_for_write((int) $invoice['id'])));
}
