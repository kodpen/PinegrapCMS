<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - why an issued document cannot be cancelled, in one sentence with the
 * way out, for the place where the invoice screen's Cancel button stands.
 *
 * The refusals are those of erp_invoice_cancel() and of the e-document
 * provider. What cannot be undone comes first: a document in the locked books
 * is not freed by taking its money off, so that is not what the sentence asks
 * for.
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
 * What hangs on a document, as erp_invoice_receipt_count() counts it: the gift
 * card allocation the invoice posted for itself and what its e-document was
 * issued lower for are left out.
 *
 * @param array $settlements  erp_invoice_settlements()
 * @return array  money: allocations that hold a cancel; remainder_only: all of
 *                them are a closed remainder; money_locked: one is dated inside
 *                the locked books
 */
function erp_invoice_cancel_facts($settlements)
{
    $money = 0;
    $remainders = 0;
    $locked = false;

    foreach ((array) $settlements as $settlement) {
        $source = (string) ($settlement['source_type'] ?? '');

        if (($source === 'gift_card') || (($source === 'remainder') && ((int) ($settlement['source_by'] ?? 1) === 0))) {
            continue;
        }

        $money++;
        $remainders += ($source === 'remainder') ? 1 : 0;
        $locked = $locked || (erp_lock_refusal((string) ($settlement['doc_date'] ?? '')) !== '');
    }

    return array('money' => $money, 'remainder_only' => ($money > 0) && ($remainders === $money), 'money_locked' => $locked);
}

/**
 * Why the document cannot be cancelled and what to do instead; '' when
 * nothing holds it. Pure but for lang().
 *
 * @param array $facts  erp_invoice_cancel_facts() and locked, lock_date (as
 *                      shown), provider_reason ('' when the provider allows
 *                      it), returned, returned_in_full, can_return, can_cash
 * @return string
 */
function erp_invoice_cancel_reason($facts)
{
    $can_return = !empty($facts['can_return']);
    $lock_date = (string) ($facts['lock_date'] ?? '');

    if (!empty($facts['returned_in_full'])) {
        return lang('This invoice has been returned in full, so nothing is left to cancel.');
    }

    if (!empty($facts['locked'])) {
        return $can_return
            ? lang(array('string' => 'The invoice is dated inside the books locked up to {var:1}, so it cannot be cancelled; a return invoice takes it back.', 'vars' => $lock_date))
            : lang(array('string' => 'The document is dated inside the books locked up to {var:1}, so it cannot be cancelled.', 'vars' => $lock_date));
    }

    if ((string) ($facts['provider_reason'] ?? '') !== '') {
        return (string) $facts['provider_reason'];
    }

    if (!empty($facts['returned'])) {
        return lang('Part of this invoice has been returned, so it cannot be cancelled; a return invoice takes back what is left.');
    }

    if ((int) ($facts['money'] ?? 0) <= 0) {
        return '';
    }

    if (!$can_return) {
        return lang('Money has been allocated to this document, so it cannot be cancelled: take its allocations off under Settlement first.');
    }

    if (!empty($facts['money_locked'])) {
        return lang(array('string' => 'This invoice was settled inside the books locked up to {var:1}, so it cannot be cancelled; a return invoice takes it back.', 'vars' => $lock_date));
    }

    if (!empty($facts['remainder_only'])) {
        return !empty($facts['can_cash'])
            ? lang('The remainder of this invoice has been closed, so it cannot be cancelled: take the closed remainder back under Settlement first, or make a return invoice.')
            : lang('The remainder of this invoice has been closed, so it cannot be cancelled; a return invoice takes it back.');
    }

    return !empty($facts['can_cash'])
        ? lang('Money has been allocated to this invoice, so it cannot be cancelled: take its allocations off under Settlement first, or make a return invoice.')
        : lang('Money has been allocated to this invoice, so it cannot be cancelled: make a return invoice, or ask someone with the right to the tills to take the allocations off.');
}
