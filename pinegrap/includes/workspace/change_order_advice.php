<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What is true of an order's documents beside the step that writes them, for
 * whoever proposes one and for the card: what becomes possible once the order
 * is cancelled, what stands beside a step and what refuses it, what the shop
 * itself is missing, and what a site without an e-document provider has.
 *
 * Loaded with require_once where one of these is asked.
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
 * How the invoice of an open order is taken back once the order is cancelled.
 * Pure.
 *
 * @param array $facts ws_order_document_facts() of unbill
 * @return array propose (unbill or return_inv) with a note, or why_not; empty
 *               where no issued invoice is left to take back
 */
function ws_order_after_cancel($facts)
{
    $row = $facts['row'];

    if (!is_array($row) || in_array((string) $row['status'], array('draft', 'cancelled'), true) || $facts['returned']) {
        return array();
    }

    if ($facts['kept'] !== '') {
        return array('propose' => 'return_inv', 'note' => (string) $facts['kept']);
    }

    if ($facts['cash'] !== '') {
        return array('why_not' => (string) $facts['cash']);
    }

    return array('propose' => 'unbill', 'note' => lang('Cancelling the order leaves its invoice standing: unbill as the next step of the same chain cancels it.'));
}

/**
 * Why a chain that cancels an order takes no return invoice for it, or '':
 * an invoice that can be cancelled then is cancelled. A return invoice is a
 * second document that cannot be taken back. Pure.
 *
 * @param array $facts ws_order_document_facts() of unbill
 * @return string
 */
function ws_order_return_after_cancel_refusal($facts)
{
    $after = ws_order_after_cancel($facts);

    if (!$after || (($after['propose'] ?? '') === 'return_inv')) {
        return '';
    }

    return $after['why_not'] ?? lang('Once the order is cancelled its invoice can be cancelled too, so it takes no return invoice: put unbill in place of return_inv. If the customer already holds the printed invoice, propose the return invoice by itself after the order is cancelled.');
}

/**
 * ws_order_return_after_cancel_refusal() of an order as it is now; '' for
 * whoever may not write its documents, which is refused on its own.
 *
 * @param array $viewer
 * @param int   $order_id
 * @return string
 */
function ws_order_chain_return_refusal($viewer, $order_id)
{
    if (ws_order_documents_refused($viewer, 'order', 'return_inv') !== '') {
        return '';
    }

    $read = ws_order_document_read($viewer, 'unbill', (int) $order_id, array());

    return ($read['state'] === null) ? '' : ws_order_return_after_cancel_refusal($read['facts']);
}

/**
 * What a step of the documents card says, by what it means: why_not refuses
 * it, warning is to be looked at before the press, note is only told. Pure.
 *
 * @param string $key  the step's key in erp_order_flow_state()
 * @param array  $step
 * @return array one of why_not, warning, note; or empty
 */
function ws_order_step_words($key, $step)
{
    $state = (string) $step['state'];
    $reason = trim((string) $step['reason']);
    $as = in_array($state, array('blocked', 'later', 'unavailable'), true) ? 'why_not' : (!empty($step['warn']) ? 'warning' : 'note');

    if ($state === 'done') {
        // The number is not told: the answer may be read by a whole channel.
        $there = in_array($key, array('invoice', 'waybill'), true)
            ? (((string) ($step['title'] ?? '') === lang('Draft')) ? lang('Its draft is there already: no second one is made.') : lang('It is issued already: no second one is made.'))
            : (($key === 'reverse') ? (string) ($step['title'] ?? '') : '');
        $reason = trim($there . ' ' . $reason);
    }

    return ($reason !== '') ? array($as => $reason) : array();
}

/**
 * What the shop's own details lack on the invoice an order would get, or ''.
 *
 * @param array $state erp_order_flow_state()
 * @return string
 */
function ws_order_seller_gap($state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    return pg_invoice_seller_gaps_text(pg_invoice_seller_gaps(pg_organization_address(), defined('ERP_SELLER_VKN') ? (string) ERP_SELLER_VKN : '', (int) ($state['order']['tax'] ?? 0)));
}

/**
 * Whether the order's screen has Paraşüt's own invoice and e-shipment
 * buttons, which need no e-document provider of the ERP.
 *
 * @return bool
 */
function ws_order_parasut_buttons()
{
    if (!defined('ENABLE_PARASUT') || !ENABLE_PARASUT) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

    return parasut_order_buttons_on() && !parasut_order_documents_in_erp();
}

/**
 * What a site without an e-document provider has, and where one is chosen.
 *
 * @return string
 */
function ws_order_no_provider_text()
{
    return lang('No e-document provider is selected, so the invoice stays a PDF: it is sent neither from here nor from the order\'s own screen. A provider is selected on Site Settings › Accounting › E-Invoice.');
}

/**
 * The words of the e-Delivery Note's step: the Workspace issues paper alone.
 * Pure.
 *
 * @param array|null $step    the step, null where the card draws none
 * @param array      $waybill the paper note's step
 * @return string
 */
function ws_order_ewaybill_text($step, $waybill)
{
    // Only where a provider takes it does the order's screen have a button.
    $text = (is_array($step) && ((string) $step['action'] !== ''))
        ? lang('The e-Delivery Note is sent on the order\'s own screen, not from here.')
        : lang('No e-Delivery Note is sent, neither from here nor from the order\'s own screen: the delivery note is a paper one.');

    if ((string) ($waybill['state'] ?? '') === 'done') {
        return $text . ' ' . lang('The paper delivery note is issued already.');
    }

    return ((string) ($waybill['action'] ?? '') !== '') ? $text . ' ' . lang('The paper delivery note can be issued.') : $text;
}
