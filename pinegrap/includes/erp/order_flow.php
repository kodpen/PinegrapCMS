<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an order's documents, in the order they are made.
 *
 * An order becomes four documents: the invoice, its e-document (e-Fatura or
 * e-Arşiv, decided by the buyer), the delivery note and its e-document
 * (e-İrsaliye). The order screen shows all four with where each stands, and
 * offers the next one as a single "Next" button, so an operator can walk an
 * order from invoice to delivery note without leaving it.
 *
 * Nothing here decides anything a document screen does not already decide:
 * every step calls the same function its own screen's button calls, with the
 * same gates. A step that cannot run says why - the buyer's missing fields
 * before the provider is asked, not after it refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_credit_tie.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_answer.php');

/**
 * Which e-document an invoice becomes, in the words the operator uses.
 *
 * GİB decides it by the buyer: a registered e-Fatura taxpayer gets an
 * e-Fatura, everybody else an e-Arşiv invoice. The registration is what the
 * account card learned from the taxpayer query; a card that was never asked
 * says so rather than guessing.
 *
 * @param array      $invoice  An erp_invoices row
 * @param array|null $account  Its erp_accounts row
 * @return array ['kind' => 'einvoice'|'earchive'|'unknown', 'label' => string, 'note' => string]
 */
function erp_order_flow_edoc_kind($invoice, $account)
{
    // The decision itself is the e-document layer's, so the order card and
    // the date check read the same answer.
    $kind = erp_edoc_invoice_expected_kind((array) $invoice, $account);
    $note = ((int) ($invoice['is_internet_sale'] ?? 0) === 1) ? lang('internet sale') : '';

    if ($kind === 'einvoice') {
        return array('kind' => 'einvoice', 'label' => lang('e-Invoice'), 'note' => '');
    }

    if ($kind === 'earchive') {
        return array('kind' => 'earchive', 'label' => lang('e-Archive'), 'note' => $note);
    }

    return array(
        'kind' => 'unknown',
        'label' => lang('e-Invoice or e-Archive'),
        'note' => lang('Whether this VKN is registered for e-Invoice has not been asked yet; the provider decides when the document is sent.'),
    );
}

/**
 * The account the invoice step holds against what the e-document provider
 * would refuse (erp_edoc_account_missing()): the invoice's own once it is
 * written, before that the account it will be written to.
 *
 * orders.erp_account_id is not that account: it is written when the order is
 * invoiced, put on an account at checkout or sold at the counter, so a
 * returning customer's web order names none while its invoice goes to the
 * contact's account. Checked against it, the step would offer an invoice
 * whose e-document is refused.
 *
 * @param array|null $invoice    The order's invoice (not a cancelled one), or null
 * @param int        $will_bill  erp_order_invoice_account_id() of the order
 * @return int  0 when there is no account yet: the first invoice opens it from the contact card
 */
function erp_order_flow_invoice_account_id($invoice, $will_bill)
{
    return is_array($invoice) ? (int) $invoice['account_id'] : max(0, (int) $will_bill);
}

/**
 * The buyer the invoice step holds against what the e-document provider
 * would refuse (erp_edoc_account_missing()): the account the invoice is, or
 * will be, written to (erp_order_flow_invoice_account_id()).
 *
 * A new customer's first order has no account yet: the invoice opens it
 * from the contact card, its gaps filled from the order's billing block
 * (erp_account_for_contact()). Those fields, read without writing anything,
 * are the buyer then. Without them nothing would be checked, the invoice
 * would be issued and the gap would show only when the e-document is sent.
 *
 * @param array      $order    orders row: contact_id, erp_account_id and the billing_* columns
 * @param array|null $invoice  The order's invoice (not a cancelled one), or null
 * @return array|null  An erp_accounts row; the unsaved fields of the account
 *                     the invoice would open (no id); null when there is neither
 */
function erp_order_flow_invoice_buyer($order, $invoice)
{
    $account_id = erp_order_flow_invoice_account_id($invoice, erp_order_invoice_account_id($order));

    if ($account_id > 0) {
        $account = db_item("SELECT * FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

        return is_array($account) ? $account : null;
    }

    $contact_id = (int) ($order['contact_id'] ?? 0);

    return ($contact_id > 0) ? erp_account_data_for_contact($contact_id, $order) : null;
}

/**
 * The card the buyer's gaps are put right on: the account card, or, while
 * the account is still to be opened, the new account form filled in from
 * the contact card and the order's billing block, as the invoice would open
 * it (add_erp_account.php).
 *
 * Not the contact card: it has no district box, its street brings the whole
 * address with it (erp_account_data_with_order()), so a field typed there
 * can stay missing, and it is behind the contacts right rather than the
 * ERP's.
 *
 * @param array $buyer     erp_order_flow_invoice_buyer() output
 * @param int   $order_id  The order being invoiced, 0 for none
 * @return array ['card' => 'account' | 'new_account' | '', 'url' => string]
 */
function erp_order_flow_buyer_card($buyer, $order_id)
{
    if ((int) ($buyer['id'] ?? 0) > 0) {
        return array('card' => 'account', 'url' => 'edit_erp_account.php?id=' . (int) $buyer['id']);
    }

    if ((int) ($buyer['contact_id'] ?? 0) > 0) {
        return array(
            'card' => 'new_account',
            'url' => 'add_erp_account.php?contact_id=' . (int) $buyer['contact_id'] . (((int) $order_id > 0) ? '&order_id=' . (int) $order_id : ''),
        );
    }

    return array('card' => '', 'url' => '');
}

/**
 * Where an order's four documents stand, and what can be done next.
 *
 * @param int $order_id
 * @return array|null  null for an order that is not there; otherwise
 *                     ['order', 'account', 'invoice', 'shared' (the invoice stands for
 *                      other orders too), 'waybill', 'provider',
 *                      'steps' => key => [label, state, title, facts, action, reason, links,
 *                                         warn (optional: offered, but read as held),
 *                                         rows (optional: a delivery step's addresses),
 *                                         choices (optional: [action, label, confirm] buttons
 *                                         under the step)],
 *                      'next' => step key or '']
 *                     state: done | ready | waiting | blocked | unavailable | later
 */
function erp_order_flow_state($order_id)
{
    $order_id = (int) $order_id;
    $order = db_item("SELECT id, order_number, order_date, status, contact_id, erp_invoice_id, erp_account_id,
            " . (erp_invoiced_outside_ready() ? 'erp_invoiced_outside' : '0 AS erp_invoiced_outside') . ",
            " . (pg_schema_has('orders', 'follows_kind') ? 'follows_kind' : "'' AS follows_kind") . ",
            payment_method, transaction_id, refunded_amount, refund_status, tax,
            " . erp_order_flow_gift_refunded_sql(pg_schema_has('order_refunds', 'refund_type')) . " AS refunded_gift_card,
            billing_company, billing_first_name, billing_last_name, billing_address_1, billing_address_2,
            billing_city, billing_state, billing_zip_code, billing_country, billing_email_address, billing_phone_number
        FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return null;
    }

    $invoice_row = erp_order_flow_invoice_row($order);

    // A cancelled invoice leaves the order to be invoiced again. The row is
    // kept aside: a cancelled order's card still says its invoice was
    // cancelled, and what came in for it still has to go back.
    $invoice = $invoice_row;
    if (is_array($invoice) && ((string) $invoice['status'] === 'cancelled')) {
        $invoice = null;
    }

    // Nor is one returned in full an invoice of an order restored since.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');
    $let_go = ((string) $order['status'] === 'cancelled') ? array() : erp_order_invoices_let_go($order_id);
    if (is_array($invoice) && in_array((int) $invoice['id'], array_map('intval', array_column($let_go, 'id')), true)) {
        $invoice = null;
    }

    // What of the invoice is this order's, where it stands for others too.
    $share = is_array($invoice) ? erp_invoice_order_share($invoice, $order_id) : null;

    $account_id = is_array($invoice) ? (int) $invoice['account_id'] : (int) $order['erp_account_id'];
    $account = ($account_id > 0) ? db_item("SELECT * FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1") : null;

    // The order's one note, or - its goods going to several addresses - the
    // notes of each: null here then, and the two delivery steps list them.
    $addresses = erp_waybill_addresses_read($order_id);
    $waybill = $addresses['waybill'];

    $provider = erp_edoc_installed() ? erp_edoc_active() : '';
    $provider_label = ($provider !== '') ? (string) erp_edoc_info($provider)['label'] : '';

    // A finished sale is 'complete' or 'exported' (see
    // erp_order_billable_statuses()); an incomplete order is a checkout that
    // never finished and a cancelled one is not a sale any more.
    $complete = in_array((string) $order['status'], erp_order_billable_statuses(), true);
    $cancelled = ((string) $order['status'] === 'cancelled');
    $billable = ((int) $order['contact_id'] > 0) || ((int) $order['erp_account_id'] > 0);

    $steps = array();

    // ------------------------------------------------------------ invoice
    $step = array('label' => lang('Invoice'), 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());

    if (is_array($invoice)) {
        $step['state'] = 'done';
        $step['title'] = ((string) $invoice['status'] === 'draft') ? lang('Draft') : (string) $invoice['full_number'];
        $step['facts'][] = erp_money_out_currency((int) $invoice['grand_total'], strtoupper(trim((string) $invoice['currency'])));

        if ($share !== null) {
            $step['facts'][] = array('text' => erp_order_flow_shared_text($invoice, $order_id, $share));
        }

        $step['links'][] = array('label' => lang('View'), 'url' => (((string) $invoice['status'] === 'draft') ? 'edit_erp_invoice_draft.php?id=' : 'edit_erp_invoice.php?id=') . (int) $invoice['id']);
        if ((string) $invoice['status'] !== 'draft') {
            $step['links'][] = array('label' => lang('PDF'), 'url' => 'get_erp_invoice_pdf.php?id=' . (int) $invoice['id'], 'blank' => true);

            // Without a provider the store's own PDF is the document to hand
            // over; with one, the print that counts is the e-document's.
            if ($provider === '') {
                $step['print'] = array('label' => lang('Print the Invoice'), 'url' => 'get_erp_invoice_pdf.php?id=' . (int) $invoice['id']);
            }

            // Another ship date than the order's: while the invoice can take
            // it, the step warns and opens the invoice at the button that
            // does. An invoice without a date (paid and invoiced before it
            // shipped) is said on the invoice alone.
            $ship_date = erp_invoice_ship_date_difference($invoice);

            if (($ship_date !== null) && !in_array((string) $invoice['shipment_date'], array('', '0000-00-00'), true)) {
                if ($ship_date['open']) {
                    $step['warn'] = true;
                    $step['reason'] = $ship_date['text'];
                    $step['links'][] = array('label' => lang('Fix the shipment date'), 'url' => 'edit_erp_invoice.php?id=' . (int) $invoice['id'] . '#ship_date');
                } else {
                    $step['facts'][] = array('text' => $ship_date['text']);
                }
            }
        }
    } elseif (!$complete) {
        $step['state'] = 'later';
        $step['disabled_action'] = 'invoice';
        $step['reason_key'] = erp_notice_key($cancelled ? 'order_cancelled' : 'order_unfinished');
        $step['reason'] = erp_notice_text($step['reason_key']);
    } elseif (!$billable) {
        $step['state'] = 'blocked';
        $step['disabled_action'] = 'invoice';
        $step['reason_key'] = erp_notice_key('no_walk_in_account');
        $step['reason'] = erp_notice_text($step['reason_key']);
    } else {
        $step['action'] = 'invoice';
        $step['reason'] = lang('The invoice takes its figures from the order, with a number from the sales series.');

        // Placed before the day the books start: no list waits for it and
        // nothing invoices it on its own, but it can be invoiced here.
        if (erp_order_kept_out($order, erp_books_start_time(erp_books_start_date())) === 'before_books') {
            $step['facts'][] = array('text' => lang(array(
                'string' => 'Placed before {var:1}, the day the books start, so it is not waiting for an invoice.',
                'vars' => array(prepare_form_data_for_output(erp_books_start_date(), 'date', false)),
            )));
        }

        // Goods sent again: the order can be invoiced here, by hand.
        if (erp_order_kept_out($order, 0) === 'sent_again') {
            $step['facts'][] = array('text' => lang('Goods sent again at no price, so the order is not waiting for an invoice; its parcel goes with a delivery note.'));
        }

        // The buyer's gaps, said before the number is spent: issuing checks
        // the same list when a provider is active and refuses. The buyer is
        // the account the invoice is written to, or the one it would open;
        // the other steps keep the account above.
        $buyer = ($provider !== '') ? erp_order_flow_invoice_buyer($order, $invoice) : null;

        if (is_array($buyer)) {
            $gaps = erp_edoc_account_missing($buyer);
            if (!empty($gaps['fields'])) {
                $card = erp_order_flow_buyer_card($buyer, $order_id);
                $vars = array($gaps['label'], array_keys($gaps['fields']));
                $step['state'] = 'blocked';
                $step['action'] = '';
                $step['disabled_action'] = 'invoice';

                $step['reason_key'] = erp_notice_key(($card['card'] === 'new_account') ? 'new_account_fields' : 'account_fields', $vars);
                $step['reason'] = erp_notice_text($step['reason_key']);

                if ($card['card'] === 'new_account') {
                    $step['links'][] = array('label' => lang('Open an Account'), 'url' => $card['url']);
                } else {
                    $step['links'][] = array('label' => lang('Complete the account card'), 'url' => $card['url']);
                }
            }
        }

        // An order whose tax number is not the account's holds the
        // automatic invoice (erp_auto_invoice_decision()); the step says so
        // with both numbers and stays offered: issuing by hand is the
        // operator's call. The contact is offered for editing only when the
        // number is its card's and the account is its own: an order's own
        // number does not follow the card.
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_other_person.php');
        $difference = erp_order_tax_number_difference($order);

        // Read in the background (a Workspace assistant) there is no viewer,
        // and asking who is signed in would end the run.
        $contact_opens = function ($contact_id) {
            return !empty($_SESSION['sessionuserid']) && pg_can_open_contact(null, (int) $contact_id);
        };

        if (!empty($difference)) {
            $text = erp_order_tax_number_difference_text($difference,
                defined('ERP_AUTO_INVOICE_ON') && in_array((string) ERP_AUTO_INVOICE_ON, array('order_paid', 'order_shipped'), true));

            $step = erp_order_step_warned($step, $text, 'tax_number_differs');

            $account_url = 'edit_erp_account.php?id=' . (int) $difference['account_id'];

            if (!in_array($account_url, array_column($step['links'], 'url'), true)) {
                $step['links'][] = array('label' => lang('Edit the account'), 'url' => $account_url);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');

            if (pg_order_tax_edit_refusal((string) $order['status'], pg_order_tax_edit_document($order)) === '') {
                $step['links'][] = array('label' => lang('Correct the tax number'), 'url' => pg_order_tax_edit_url((int) $order['id']));
            }

            if (!empty($difference['own']) && empty($difference['on_order']) && $contact_opens($difference['contact_id'])) {
                $step['links'][] = array('label' => lang('Edit Contact'), 'url' => 'edit_contact.php?id=' . (int) $difference['contact_id']);
            }
        }

        // Another person named on the order than on its customer's card holds
        // the automatic invoice too, and is said the same way.
        $other = erp_order_other_person($order);
        $step = erp_order_other_person_step($step, $other,
            defined('ERP_AUTO_INVOICE_ON') && in_array((string) ERP_AUTO_INVOICE_ON, array('order_paid', 'order_shipped'), true),
            !empty($other) && $contact_opens($other['contact_id']));

        // The seller's own gaps: the issued PDF is kept as it was, so they
        // are said while the button is still there.
        $seller = pg_invoice_seller_gaps_text(pg_invoice_seller_gaps(pg_organization_address(),
            defined('ERP_SELLER_VKN') ? (string) ERP_SELLER_VKN : '', (int) $order['tax']));

        // Site Settings open from the manager role up. Who is below reads who
        // can fill them in; in the background there is no reader.
        $settings_open = defined('USER_ROLE') && is_numeric(USER_ROLE) && ((int) USER_ROLE < 3);

        if (($seller !== '') && !$settings_open && !empty($_SESSION['sessionuserid'])) {
            $seller .= ' ' . lang('A manager can fix this.');
        }

        if (($step['action'] === 'invoice') && ($seller !== '')) {
            if (!empty($step['warn'])) {
                $step['facts'][] = array('text' => $seller);
            } else {
                $step['warn'] = true;
                $step['reason'] = $seller;
            }

            if ($settings_open) {
                $step['links'][] = array('label' => lang('Organization'), 'url' => pg_settings_link('general', 'pgset-organization'));
            }
        }
    }

    if (!is_array($invoice) && $complete && erp_invoiced_outside_ready()) {
        $step = erp_order_flow_outside_step($step, (int) $order['erp_invoiced_outside'] === 1);
    }

    // A web order opens the buyer's own account even where another active
    // one holds the number; the step names the other.
    $shared = $complete ? erp_order_shared_number_note($order, $invoice) : null;

    if ($shared !== null) {
        $step['facts'][] = array('text' => $shared['text']);
        $step['links'] = array_merge($step['links'], $shared['links']);
    }
    $let_go_card = erp_order_let_go_card($let_go);
    $step['facts'] = array_merge($step['facts'], $let_go_card['facts']);
    $step['links'] = array_merge($step['links'], $let_go_card['links']);
    $steps['invoice'] = $step;

    // ------------------------------------------------------- e-document
    $kind = is_array($invoice) ? erp_order_flow_edoc_kind($invoice, $account) : array('kind' => 'unknown', 'label' => lang('e-Invoice or e-Archive'), 'note' => '');
    $step = array('label' => $kind['label'] . (($kind['note'] !== '' && $kind['kind'] === 'earchive') ? ' (' . $kind['note'] . ')' : ''), 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());

    if ($provider === '' && (!is_array($invoice) || ((string) ($invoice['edoc_status'] ?? 'none') === 'none'))) {
        $step['state'] = 'unavailable';
        $step['reason'] = lang('No e-document provider is selected on the E-Invoice card of the accounting settings; the invoice stays a PDF.');
    } elseif ((!is_array($invoice) || ((string) $invoice['status'] === 'draft')) && ((string) $order['status'] === 'cancelled')) {
        // A cancelled order is not invoiced (the invoice step says so), so
        // nothing is waiting to be made official either.
        $step['state'] = 'unavailable';
        $step['reason'] = lang('The order was cancelled; this document is not made for it.');
    } elseif (!is_array($invoice) && $complete && ((int) $order['erp_invoiced_outside'] === 1)) {
        $step['state'] = 'unavailable';
        $step['reason'] = lang('The order was invoiced outside Pinegrap; this document is not made for it.');
    } elseif (!is_array($invoice) || ((string) $invoice['status'] === 'draft')) {
        $step['reason'] = lang('Made official once the invoice is issued.');
    } else {
        $labels = erp_edoc_status_labels();
        $status = (string) ($invoice['edoc_status'] ?? 'none');
        $step['title'] = ((string) ($invoice['gib_number'] ?? '') !== '') ? (string) $invoice['gib_number'] : '';
        $step['facts'][] = array('badge' => $labels[$status] ?? array($status, 'secondary'));
        if ($kind['kind'] === 'unknown') {
            $step['reason'] = $kind['note'];
        }
        $step['links'][] = array('label' => lang('View'), 'url' => 'edit_erp_invoice.php?id=' . (int) $invoice['id']);

        // The official copy is the provider's: it carries the GİB number and
        // the QR code, which the store's own PDF does not. Offered once the
        // document has gone to GİB, never for a draft still at the provider.
        if (in_array($status, array('sent', 'accepted'), true) && erp_edoc_supports('fetch_document', (string) $invoice['edoc_provider'])) {
            $step['print'] = array(
                'label' => lang(array('string' => 'Print the {var:1}', 'vars' => $kind['label'])),
                'url' => 'get_erp_edoc_document.php?id=' . (int) $invoice['id'] . '&format=pdf',
            );
        }

        if ($status === 'accepted') {
            $step['state'] = 'done';
        } elseif (($status === 'created') && erp_edoc_invoice_hand_over_unclear($invoice)) {
            // The question is asked, and answered, on the invoice.
            $step['state'] = 'blocked';
            $step['reason'] = erp_edoc_invoice_unclear_text('hand_over', (string) $invoice['edoc_provider']);
        } elseif ($status === 'created') {
            $step['state'] = 'ready';
            $step['action'] = 'edoc_submit';
            $step['reason'] = lang(array('string' => 'The document is waiting as a draft at {var:1}; hand it to GİB to make it official.', 'vars' => $provider_label));
        } elseif (in_array($status, array('queued', 'sending', 'sent'), true) && !erp_edoc_invoice_send_stalled($invoice)) {
            $step['state'] = 'waiting';
            $step['action'] = 'edoc_poll';
            $step['reason'] = lang('Sent; GİB has not answered yet. Ask again in a little while.');
        } else {
            $gate = erp_edoc_invoice_can_send($invoice);
            $party = erp_edoc_invoice_party_missing($invoice);
            $document = erp_edoc_invoice_document_missing($invoice);
            $fields = array_merge((array) $party['fields'], (array) $document['fields']);

            if (!empty($fields)) {
                // The summary names the boxes; why each one is wanted is said
                // on the invoice, next to the box.
                $step['state'] = 'blocked';
                $step['reason'] = lang(array('string' => '{var:1} will not take the document until these are filled in: {var:2}.', 'vars' => array($provider_label, erp_edoc_fix_summary($fields))));
                $step['links'][0]['label'] = lang('Complete the missing fields');
                $step['links'][0]['url'] .= '#edoc_fix';
            } elseif (!$gate['ok']) {
                $step['state'] = 'blocked';
                $step['reason'] = $gate['reason'];
            } elseif (($date_latest = erp_edoc_invoice_date_behind($invoice)) !== '') {
                // GİB's date order: fixed on the invoice, where the one
                // repair (moving it to today) is offered.
                $step['state'] = 'blocked';
                $step['reason'] = lang(array('string' => 'The invoice is dated {var:1}, but {var:2} already has documents dated {var:3}. GİB takes documents of one type only in date order, so it will refuse this one.', 'vars' => array(prepare_form_data_for_output((string) $invoice['issue_date'], 'date', false), $provider_label, prepare_form_data_for_output($date_latest, 'date', false))));
                $step['links'][0]['label'] = lang('Fix the date');
                $step['links'][0]['url'] .= '#edoc_date';
            } elseif (erp_edoc_invoice_send_unclear($invoice)) {
                $step['state'] = 'blocked';
                $step['reason'] = erp_edoc_invoice_unclear_text('send', $gate['provider']);
            } else {
                $step['state'] = 'ready';
                $step['action'] = 'edoc_send';
                $step['action_label'] = ($kind['kind'] === 'unknown')
                    ? lang('Issue the e-Document')
                    : lang(array('string' => 'Issue the {var:1}', 'vars' => $kind['label']));
                $step['reason'] = erp_edoc_autosend()
                    ? lang(array('string' => 'Sent to {var:1} and handed to GİB in one step.', 'vars' => $provider_label))
                    : lang(array('string' => 'Sent to {var:1} as a draft; handing it to GİB is the next step.', 'vars' => $provider_label));
            }

            // The provider's last word, unless the gaps above already say it:
            // a refusal for a missing field is the same sentence twice.
            if ((($status === 'error') && empty($fields)) || ($status === 'rejected')) {
                $message = trim((string) ($invoice['edoc_error'] ?? ''));
                if ($message !== '') {
                    $step['facts'][] = array('text' => lang(array('string' => 'Last answer: {var:1}', 'vars' => $message)));
                }
            }
        }
    }
    $steps['edoc'] = $step;

    // --------------------------------------------------- delivery note
    $step = array('label' => lang('Delivery Note'), 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());

    if (is_array($waybill)) {
        $step['state'] = 'done';
        $step['title'] = (string) $waybill['full_number'];
        if (trim((string) $waybill['carrier_title']) !== '') {
            $step['facts'][] = (string) $waybill['carrier_title'];
        }
        $step['links'][] = array('label' => lang('View'), 'url' => 'edit_erp_waybill.php?id=' . (int) $waybill['id']);
        $step['print'] = array('label' => lang('Print the Delivery Note'), 'url' => 'get_erp_waybill_pdf.php?id=' . (int) $waybill['id']);
    } elseif (!$complete) {
        $step['disabled_action'] = 'waybill';
        $step['reason'] = $cancelled
            ? lang('A cancelled order gets no delivery note.')
            : lang('The order has not been completed yet; the delivery note is written once it is.');
    } elseif (!$billable) {
        $step['state'] = 'blocked';
        $step['disabled_action'] = 'waybill';
        $step['reason'] = lang('This order is not linked to a contact, so there is no account to bill.');
    } elseif (($delivery = erp_waybill_order_address($order_id))['code'] === 'no_goods') {
        $step['state'] = 'unavailable';
        $step['reason'] = $delivery['error'];
    } elseif (in_array($delivery['code'], array('proof_waits', 'goods_wait'), true)) {
        $step['state'] = 'blocked';
        $step['disabled_action'] = 'waybill';
        $step['reason'] = $delivery['error'];
    } else {
        $step['state'] = 'ready';
        $step['action'] = 'waybill';
        $step['reason'] = lang('The note takes the order\'s items, its first recipient and the carrier recorded on the order.')
            . ((is_array($delivery['units']) && ($delivery['units']['waits'] || $delivery['units']['absent'])) ? ' ' . erp_waybill_units_waits_text($delivery['units']) : '')
            . ((is_array($delivery['units']) && !$delivery['units']['waits'] && !$delivery['units']['absent'] && ($delivery['units']['offered'] < $delivery['units']['left']))
                ? ' ' . lang(array('string' => 'Recorded as sent: {var:1} of {var:2}. The note lists those.', 'vars' => array(erp_quantity_text($delivery['units']['offered']), erp_quantity_text($delivery['units']['left'])))) : '');
        $step['links'][] = array('label' => lang('Write it on the form'), 'url' => (is_array($invoice) && ($share === null)) ? ('add_erp_waybill.php?invoice_id=' . (int) $invoice['id']) : ('add_erp_waybill.php?order_id=' . $order_id));
    }
    $steps['waybill'] = erp_waybill_addresses_step($step, $addresses, $complete);

    // ------------------------------------------------ e-delivery note
    $step = array('label' => lang('e-Delivery Note'), 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());

    if (is_array($waybill) && ((string) ($waybill['edoc_external_id'] ?? '') !== '')) {
        $step['state'] = 'done';
        $step['title'] = (string) $waybill['edoc_external_id'];
    } elseif (($provider === '') || !erp_edoc_supports('send_waybill', $provider)) {
        $step['state'] = 'unavailable';
        $step['reason'] = ($provider === '')
            ? lang('No e-document provider is selected; the delivery note stays a paper document.')
            : lang(array('string' => '{var:1} does not send e-Delivery Notes through its API; the delivery note stays a paper document. Only a store registered for e-İrsaliye is required to send one.', 'vars' => $provider_label));
    } elseif (!is_array($waybill)) {
        $step['reason'] = lang('Sent once the delivery note is written.');
    } else {
        $step['state'] = 'ready';
        $step['action'] = 'ewaybill';
        $step['reason'] = lang(array('string' => 'The delivery note is sent to {var:1} as an e-Delivery Note.', 'vars' => $provider_label));
    }
    $steps['ewaybill'] = erp_waybill_addresses_send_step($step, $addresses, $complete, $provider_label);

    // ---------------------------------------------- cancellation, refunds
    // Cancelling an order or refunding a card touches none of the ERP by
    // itself: the invoice stays issued and the customer stays in debt. When
    // either has happened, the card adds the two steps that put the books
    // right - the document, then the money - each a click, prefilled.
    $cancelled = ((string) $order['status'] === 'cancelled');
    $refunded = erp_order_flow_refunded($order);

    $reversed = ($cancelled || ($refunded > 0));

    // So does a return closed with no refund, of an order nothing was paid on
    // yet: its return invoice is the customer's credit.
    if (is_array($invoice_row) && ((string) $invoice_row['status'] !== 'draft') && ($reversed || erp_order_flow_returned_unpaid($order_id))) {
        foreach (erp_order_flow_reverse_steps($order, $invoice_row, $account, $provider_label) as $key => $reverse_step) {
            $steps[$key] = $reverse_step;
        }

        // A cancelled order is not made official, and nothing more is
        // written for it: the steps that would are set aside, so "next"
        // lands on putting the books right. A document already with GİB
        // keeps its step - its answer is still worth asking for.
        if ($cancelled) {
            foreach (array('edoc', 'waybill', 'ewaybill') as $key) {
                if (!in_array($steps[$key]['state'], array('done', 'waiting'), true)) {
                    $steps[$key]['state'] = 'unavailable';
                    $steps[$key]['action'] = '';
                    $steps[$key]['disabled_action'] = '';
                    $steps[$key]['reason'] = lang('The order was cancelled; this document is not made for it.');
                    // Nothing is left to write or complete on it: only the
                    // links that open what exists stay, as plain "View".
                    $kept = array();
                    foreach ($steps[$key]['links'] as $link) {
                        $url = (string) $link['url'];
                        if (strpos($url, '#edoc_') !== false) {
                            $link = array('label' => lang('View'), 'url' => strtok($url, '#'));
                            $url = $link['url'];
                        }
                        if ((strpos($url, 'edit_') === 0) || (strpos($url, 'get_') === 0)) {
                            $kept[] = $link;
                        }
                    }
                    $steps[$key]['links'] = $kept;
                }
            }
            if ($steps['invoice']['state'] !== 'done') {
                $steps['invoice']['state'] = 'unavailable';
                $steps['invoice']['disabled_action'] = '';
            }
        }
    }

    // Store credit given for a cancelled order leaves the account in credit
    // when no receipt is tied to the order. The money step reads as settled
    // then, or is not there without an invoice; it asks for the receipt.
    if ($cancelled && in_array((string) ($steps['money']['state'] ?? 'done'), array('done', 'unavailable'), true)) {
        $untied = erp_order_credit_untied($order_id);

        if ($untied !== null) {
            $steps['money'] = array_merge(erp_order_credit_step($untied, erp_order_flow_can_cash()), array('facts' => $steps['money']['facts'] ?? array()));
        }
    }

    // Without an e-document provider there is no e-Invoice and no
    // e-Delivery Note to make: those steps are not drawn, unless this
    // order's documents went through a provider before.
    if ($provider === '') {
        if (!is_array($invoice) || ((string) ($invoice['edoc_status'] ?? 'none') === 'none')) {
            unset($steps['edoc']);
        }

        if (($addresses['sent'] === 0) && (!is_array($waybill) || ((string) ($waybill['edoc_external_id'] ?? '') === ''))) {
            unset($steps['ewaybill']);
        }
    }

    // The next step is the first one that is not finished, as long as it
    // can run; a blocked step stops the chain where it is. A document that
    // is waiting for GİB's answer does not hold the next one back - the
    // answer can take hours, and in a test environment it may never come -
    // so the delivery note is offered and the question stays on its own
    // button. Nothing runs by itself: every step is a click.
    $next = '';
    $waiting = '';
    foreach ($steps as $key => $candidate) {
        if (in_array($candidate['state'], array('done', 'unavailable'), true)) {
            continue;
        }
        if ($candidate['state'] === 'waiting') {
            $waiting = ($waiting === '') ? $key : $waiting;
            continue;
        }
        if (($candidate['state'] === 'ready') && (($candidate['action'] !== '') || !empty($candidate['goto']) || !empty($candidate['choices']))) {
            $next = $key;
        }
        break;
    }
    if ($next === '') {
        $next = $waiting;
    }

    return array(
        'order' => $order,
        'account' => $account,
        'invoice' => $invoice,
        'shared' => ($share !== null),
        'waybill' => $waybill,
        'provider' => $provider,
        'steps' => $steps,
        'next' => $next,
    );
}

/**
 * The order's sales invoice, its own or one it shares: the one it points at,
 * or - once that has been cancelled, which unlinks it so the order can be
 * invoiced again - the last one written for it.
 *
 * @param array $order  id, erp_invoice_id
 * @return array|null
 */
function erp_order_flow_invoice_row($order)
{
    if ((int) $order['erp_invoice_id'] > 0) {
        return db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $order['erp_invoice_id'] . "' LIMIT 1");
    }

    $invoice_id = erp_invoice_last_of_order((int) $order['id']);

    return ($invoice_id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1") : null;
}

/**
 * What the invoice step says of an invoice the order shares.
 *
 * @param array $invoice
 * @param int   $order_id
 * @param array $share  From erp_invoice_order_share()
 * @return string
 */
function erp_order_flow_shared_text($invoice, $order_id, $share)
{
    return lang(array('string' => 'It also stands for {var:1}; this order\'s part is {var:2}.', 'vars' => array(
        erp_order_flow_shared_with($invoice, $order_id),
        erp_money_out_currency($share['total'], strtoupper(trim((string) $invoice['currency']))),
    )));
}

/**
 * The numbers of the other orders on an invoice.
 *
 * @param array $invoice
 * @param int   $order_id
 * @return string
 */
function erp_order_flow_shared_with($invoice, $order_id)
{
    return erp_invoice_orders_text(array_filter(erp_invoice_orders_named($invoice), function ($order) use ($order_id) {
        return $order['id'] !== (int) $order_id;
    }));
}

/**
 * Why an invoice an order shares is not cancelled for that order.
 *
 * @param array $invoice
 * @param int   $order_id
 * @param array $share  erp_invoice_order_share()
 * @return string
 */
function erp_order_flow_shared_kept($invoice, $order_id, $share)
{
    return lang(array('string' => 'The invoice also stands for {var:1}, so it is not cancelled from here; a return invoice takes this order\'s lines back ({var:2} left).', 'vars' => array(
        erp_order_flow_shared_with($invoice, $order_id),
        erp_money_out_currency($share['total'] - $share['returned'], strtoupper(trim((string) $invoice['currency']))),
    )));
}

/**
 * The returns of a shared invoice that gave back lines of one order.
 *
 * @param array $returns  erp_invoice_returns()
 * @param int   $order_id
 * @return array
 */
function erp_order_flow_own_returns($returns, $order_id)
{
    return array_values(array_filter($returns, function ($return) use ($order_id) {
        return in_array((int) $order_id, erp_invoice_orders(array('id' => $return['id'], 'order_id' => 0)), true);
    }));
}

/**
 * What returns gave back of the part a gift card or store credit paid, in
 * minor units. orders.refunded_amount holds payment money alone.
 *
 * @param bool $ready order_refunds.refund_type exists
 * @return string SQL expression over the orders row
 */
function erp_order_flow_gift_refunded_sql($ready)
{
    return $ready
        ? "(SELECT COALESCE(SUM(order_refunds.amount_cents), 0) FROM order_refunds WHERE order_refunds.order_id = orders.id AND order_refunds.refund_type = 'return_gift_card')"
        : '0';
}

/**
 * Everything given back of an order: the payment money and the gift card
 * part. The invoice carries both, so its return invoices are measured
 * against both. Pure.
 *
 * @param array $order refunded_amount, refunded_gift_card
 * @return int minor units
 */
function erp_order_flow_refunded($order)
{
    return max(0, (int) ($order['refunded_amount'] ?? 0)) + max(0, (int) ($order['refunded_gift_card'] ?? 0));
}

/**
 * Whether the returns raised against an invoice have taken all of it back.
 *
 * Measured in money: the returns that stand give back the invoice's total.
 * An invoice of 0.00 (a free order) gives no money back, so for it a return
 * has to stand at all; without one nothing has been taken back, and a
 * cancelled order's invoice is still to be cancelled or returned.
 *
 * @param int $grand    The invoice's grand total
 * @param int $returned What its returns give back (erp_invoice_returned_total())
 * @param int $returns  How many returns stand against it (erp_invoice_returns())
 * @return bool
 */
function erp_order_flow_returned_in_full($grand, $returned, $returns)
{
    return ((int) $returned >= (int) $grand) && (((int) $grand !== 0) || ((int) $returns > 0));
}

/**
 * The two steps a cancelled or refunded order adds: the document that takes
 * the sale back, and the money that goes back to the customer.
 *
 * The document: an invoice the provider does not have yet is not official,
 * so it is cancelled; one that has gone is taken back with a return invoice,
 * written on the return form with the quantities prefilled. The money: read
 * from the customer's account, not guessed - once the sale is taken back,
 * a credit on the account is what the store owes, and paying it out is a
 * payment from the till or bank the money leaves.
 *
 * @param array      $order
 * @param array      $invoice        The invoice row, cancelled or not
 * @param array|null $account
 * @param string     $provider_label
 * @return array  key => step
 */
function erp_order_flow_reverse_steps($order, $invoice, $account, $provider_label)
{
    $invoice_id = (int) $invoice['id'];
    $order_id = (int) $order['id'];
    $cancelled_order = ((string) $order['status'] === 'cancelled');
    $currency = strtoupper(trim((string) $invoice['currency']));
    $returned = erp_invoice_returned_total($invoice_id);
    $grand = (int) $invoice['grand_total'];
    $refunded = erp_order_flow_refunded($order);
    $steps = array();

    // On an invoice it shares, the order is measured by its own lines.
    $share = erp_invoice_order_share($invoice, $order_id);

    if ($share !== null) {
        $returned = $share['returned'];
        $grand = $share['total'];
    }

    // ------------------------------------------------------ the document
    $step = array('label' => lang('Return or cancellation'), 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());

    $returns = erp_invoice_returns($invoice_id);

    if ($share !== null) {
        $returns = erp_order_flow_own_returns($returns, $order_id);
    }

    foreach ($returns as $return) {
        $step['links'][] = array('label' => (string) $return['full_number'], 'url' => 'edit_erp_invoice.php?id=' . (int) $return['id']);
    }

    $return_url = 'add_erp_return.php?invoice_id=' . $invoice_id . '&back_order=' . $order_id;

    // Whether the provider can take the document back is the driver's to
    // say (erp_edoc_invoice_cancellable()): a draft is deleted, an e-Archive
    // invoice may be cancelled through the API or on the provider's own
    // screen, an e-Invoice is answered with a return. The card only follows
    // the answer, so a provider that learns to cancel changes nothing here.
    $has_edoc = (trim((string) ($invoice['edoc_external_id'] ?? '')) !== '')
        || !in_array((string) ($invoice['edoc_status'] ?? 'none'), array('none', 'error', 'rejected'), true);
    $cancellable = $has_edoc ? erp_edoc_invoice_cancellable($invoice) : array('ok' => true, 'manual' => false, 'reason' => '', 'url' => '');

    // A document dated inside the locked period cannot be cancelled: the
    // step offers the return instead, before the provider or the
    // allocations are touched.
    $locked = ((string) $invoice['status'] !== 'cancelled') && (erp_lock_refusal((string) $invoice['issue_date']) !== '');

    if ((string) $invoice['status'] === 'cancelled') {
        $step['state'] = 'done';
        $step['title'] = lang('The invoice was cancelled');
        $step['facts'][] = (string) $invoice['full_number'];
        $step['links'][] = array('label' => lang('View'), 'url' => 'edit_erp_invoice.php?id=' . $invoice_id);
    } elseif (erp_order_flow_returned_in_full($grand, $returned, count($returns))) {
        $step['state'] = 'done';
        $step['title'] = lang('Returned in full');
    } elseif ($cancelled_order && ($share !== null)) {
        // Cancelling the invoice would take the other orders' sale back too.
        $step['goto'] = array('label' => lang('Issue the return invoice'), 'url' => $return_url, 'icon' => 'bi-arrow-counterclockwise');
        $step['reason'] = erp_order_flow_shared_kept($invoice, $order_id, $share);
    } elseif ($cancelled_order && !$locked && !empty($cancellable['ok']) && empty($returns)
        && (erp_order_flow_cancel_refusal(erp_invoice_receipt_count($invoice_id), erp_order_flow_can_cash()) !== '')) {
        // Cancelling takes the invoice's allocations off first, which moves
        // money about on paper: the same cash right the invoice screen's
        // "remove allocation" asks for.
        $step['state'] = 'blocked';
        $step['reason'] = erp_order_flow_cancel_refusal(erp_invoice_receipt_count($invoice_id), false);
        $step['links'][] = array('label' => lang('View'), 'url' => 'edit_erp_invoice.php?id=' . $invoice_id);
    } elseif ($cancelled_order && !$locked && !empty($cancellable['ok']) && empty($returns)) {
        $step['action'] = 'invoice_cancel';
        // Cancelling cannot be undone, so the button asks first, the way the
        // invoice screen's cancel button does.
        $step['confirm'] = erp_order_flow_cancel_confirm((string) $invoice['full_number'], !empty($cancellable['manual']), $has_edoc ? $provider_label : '');
        if (!$has_edoc && ($provider_label === '')) {
            // Without an e-document provider the invoice is paper: whether
            // it is official depends on whether the customer has it.
            $step['reason'] = lang('If the printed invoice has not reached the customer, cancel it; if it has, issue a return invoice instead.');
            $step['links'][] = array('label' => lang('Issue the return invoice'), 'url' => $return_url);
        } elseif (!$has_edoc) {
            $step['reason'] = lang('The invoice has not been made official, so it is cancelled; its number stays in the register as cancelled.');
        } else {
            $step['reason'] = trim(lang('The invoice is cancelled here once the provider has let it go; its number stays in the register as cancelled.') . ' ' . (string) $cancellable['reason']);
            if (!empty($cancellable['manual'])) {
                // The operator acts on the provider's screen; the click
                // asks the provider before anything changes here.
                $step['action_label'] = lang('Cancelled there: cancel it here too');
                if ((string) ($cancellable['url'] ?? '') !== '') {
                    $step['links'][] = array('label' => lang('Open it at the provider'), 'url' => (string) $cancellable['url'], 'blank' => true);
                }
                $step['links'][] = array('label' => lang('Issue the return invoice'), 'url' => $return_url);
            }
        }
        if (erp_invoice_receipt_count($invoice_id) > 0) {
            $step['reason'] .= ' ' . lang('The money allocated to it stays on the account; the next step records it going back.');
        }
    } elseif ($cancelled_order) {
        $step['goto'] = array('label' => lang('Issue the return invoice'), 'url' => $return_url, 'icon' => 'bi-arrow-counterclockwise');
        if ($returned > 0) {
            $step['reason'] = lang(array('string' => 'Part of the invoice has been returned ({var:1} of {var:2}); the return form comes up with what is left.', 'vars' => array(erp_money_out_currency($returned, $currency), erp_money_out_currency($grand, $currency))));
        } elseif ($locked) {
            $step['reason'] = lang(array('string' => 'The invoice is dated inside the books locked up to {var:1}, so it cannot be cancelled; a return invoice takes it back.', 'vars' => prepare_form_data_for_output(erp_lock_date(), 'date', false))) . ' ' . lang('The form comes up with every line.');
        } else {
            $step['reason'] = trim((($has_edoc && ((string) $cancellable['reason'] !== '')) ? (string) $cancellable['reason'] . ' ' : '') . lang('The form comes up with every line.'));
        }
    } elseif (($refunded > $returned) && (erp_order_flow_refund_uncovered($order_id, $refunded, $returned) > 0)) {
        $step['goto'] = array('label' => lang('Issue the return invoice'), 'url' => $return_url, 'icon' => 'bi-arrow-counterclockwise');
        $step['reason'] = erp_order_flow_refund_cover_reason($refunded, $returned, $currency);
    } elseif (($refunded === 0) && erp_order_flow_credit_open($order_id, $returned)) {
        $step['goto'] = array('label' => lang('Issue the return invoice'), 'url' => $return_url, 'icon' => 'bi-arrow-counterclockwise');
        $step['reason'] = erp_order_taken_off_unpaid($order_id)
            ? lang('Goods were taken off this order with no refund, and no return invoice takes them off the customer\'s account yet. The return form comes up with them.')
            : lang('Goods came back with no refund, and no return invoice takes them off the customer\'s account yet. The return form comes up with them.');
    } else {
        $step['state'] = 'done';
        $step['title'] = lang('The refunds are covered by return invoices');
    }
    $steps['reverse'] = $step;

    // --------------------------------------------------------- the money
    // What this sale still owes the customer: the money that came in for it,
    // less what the sale is still worth, less what has gone back already.
    // Worked out for the order, not read off the account - a walk-in
    // account is shared by every counter sale.
    $step = array('label' => lang('Refund of the money'), 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());
    $money = erp_order_flow_money($order, $invoice);

    foreach ($money['refunds'] as $refund) {
        $step['facts'][] = lang(array('string' => '{var:1} paid back on {var:2}', 'vars' => array(erp_money_out_currency((int) ($refund['cash'] ?? $refund['amount']), (string) $refund['currency']), prepare_form_data_for_output($refund['doc_date'], 'date'))));
    }

    // Goods that came back unpaid are credited on the account alone, unless
    // money came in for the order since.
    $unpaid = !$cancelled_order && ($refunded === 0) && ($money['in'] === 0) && empty($money['refunds']);

    if (($steps['reverse']['state'] !== 'done') && !$unpaid) {
        $step['reason'] = empty($money['refunds'])
            ? lang('Recorded once the sale has been taken back.')
            : lang('This payment is in the till already. The step is finished once the sale has been taken back.');
    } elseif (($money['owed'] > 0) && (erp_order_flow_refund_refusal(erp_order_flow_can_cash()) !== '')) {
        // The payment form takes the cash right: without it the card says
        // so here rather than sending the clerk to a refusal.
        $step['state'] = 'blocked';
        $step['reason'] = lang(array('string' => '{var:1} came in for this order and the store owes it back.', 'vars' => erp_money_out_currency($money['owed'], $money['currency']))) . ' ' . erp_order_flow_refund_refusal(false);
        $step['reason'] = rtrim($step['reason'] . ' ' . erp_order_flow_refund_marked($order));
    } elseif ($money['owed'] > 0) {
        $step['state'] = 'ready';
        $step['goto'] = array(
            'label' => lang('Record the refund'),
            'icon' => 'bi-box-arrow-up',
            'url' => 'add_erp_receipt.php?direction=payment&account_id=' . (int) $invoice['account_id'] . '&amount=' . $money['owed'] . '&currency=' . rawurlencode($money['currency'])
                . '&method=' . rawurlencode(erp_order_flow_refund_method($money['receipts'], $money['refunds'], $order)) . '&back_order=' . $order_id
                . '&description=' . rawurlencode(lang(array('string' => 'Refund for order {var:1}', 'vars' => (string) $order['order_number'])))
        );
        $step['reason'] = lang(array('string' => '{var:1} came in for this order and the store owes it back. Once the money has gone, record which till or bank it left.', 'vars' => erp_money_out_currency($money['owed'], $money['currency'])));
        if ($money['guessed']) {
            $step['reason'] .= ' ' . lang('The figure is the account\'s credit; if part of it belongs to another sale, change it on the form.');
        }
        $step['reason'] = rtrim($step['reason'] . ' ' . erp_order_flow_refund_marked($order));
    } elseif (($money['in'] === 0) && empty($money['refunds'])) {
        $step['state'] = 'unavailable';
        $step['reason'] = (($money['return_paid'] ?? 0) > 0)
            ? lang('A return paid this order, so there is no money to record going back here: the first order gives it back, once that return is refunded.')
            : lang('No receipt was recorded for this order, so there is no money to record going back. A card payment that reached the bank without a receipt in the ERP is not in the tills either.');
    } else {
        $step['state'] = 'done';
        $step['title'] = lang('Nothing is owed to the customer');
    }
    $steps['money'] = $step;

    return $steps;
}

/**
 * What the money step adds once the order says its refund was made: only the
 * till's record is missing, and the money must not go back again.
 *
 * @param array $order
 * @return string '' while the refund is not recorded
 */
function erp_order_flow_refund_marked($order)
{
    if ((string) ($order['refund_status'] ?? '') !== 'refunded') {
        return '';
    }

    return erp_order_flow_paid_by_card($order)
        ? lang('The card payment has already been refunded through the payment provider.')
        : lang('On the order the refund is marked as processed.');
}

/**
 * erp_order_refund_uncovered(), its file read only when it is asked.
 *
 * @param int $order_id
 * @param int $refunded
 * @param int $returned
 * @return int
 */
function erp_order_flow_refund_uncovered($order_id, $refunded, $returned)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');

    return erp_order_refund_uncovered($order_id, $refunded, $returned);
}

/**
 * erp_order_returned_unpaid(), its file read only when it is asked.
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_flow_returned_unpaid($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');

    return erp_order_returned_unpaid($order_id);
}

/**
 * erp_order_credit_open(), its file read only when it is asked.
 *
 * @param int $order_id
 * @param int $returned
 * @return bool
 */
function erp_order_flow_credit_open($order_id, $returned)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');

    return erp_order_credit_open($order_id, $returned);
}

/**
 * What the reverse step says of a refund the return invoices do not cover
 * yet. Both amounts are in the order's currency, which is its invoice's
 * (erp_order_invoice_currency()): printed with the home currency's symbol, a
 * refund of 25.00 EUR read as 25.00 in the home currency.
 *
 * @param int    $refunded  erp_order_flow_refunded()
 * @param int    $returned  What the invoice's returns give back (erp_invoice_returned_total())
 * @param string $currency  The invoice's currency
 * @return string
 */
function erp_order_flow_refund_cover_reason($refunded, $returned, $currency)
{
    $currency = strtoupper(trim((string) $currency));

    return lang(array('string' => '{var:1} was refunded, and return invoices cover {var:2}. Choose the lines that came back.', 'vars' => array(erp_money_out_currency((int) $refunded, $currency), erp_money_out_currency((int) $returned, $currency))));
}

/**
 * The method the payment form opens with for an order's refund: the one its
 * money came in with. The form takes one, so of several receipts it is the
 * method with the most money still to give back, what was paid back by it
 * taken off; of two alike the later receipt's. Only an order no receipt is
 * tied to goes by its own payment method. Pure.
 *
 * @param array $receipts erp_order_flow_money()'s
 * @param array $refunds  erp_order_flow_money()'s
 * @param array $order    transaction_id, payment_method
 * @return string one of erp_cash_payment_methods()
 */
function erp_order_flow_refund_method(array $receipts, array $refunds, $order)
{
    $methods = array();

    foreach ($receipts as $receipt) {
        $method = (string) ($receipt['payment_method'] ?? '');

        if (($method !== '') && ((int) $receipt['amount_base'] > 0)) {
            $sum = $methods[$method] ?? array(0, '');
            $methods[$method] = array($sum[0] + (int) $receipt['amount_base'], max($sum[1], (string) $receipt['doc_date']));
        }
    }

    foreach ($refunds as $refund) {
        $method = (string) ($refund['payment_method'] ?? '');

        if (isset($methods[$method])) {
            $methods[$method][0] -= (int) $refund['amount_base'];
        }
    }

    if ($methods) {
        arsort($methods);

        return (string) key($methods);
    }

    return erp_order_flow_paid_by_card($order) ? 'card' : 'cash';
}

/**
 * Whether an order was paid through a payment provider, by its own row: a
 * bank transfer and money taken by hand leave no transaction. Pure.
 *
 * @param array $order orders row
 * @return bool
 */
function erp_order_flow_paid_by_card($order)
{
    return ((string) ($order['transaction_id'] ?? '') !== '') || (stripos((string) ($order['payment_method'] ?? ''), 'card') !== false);
}

/**
 * The money of one order, for the refund step.
 *
 * receipts: allocated to the invoice, plus recorded from the order's card
 *      (order_id) and not allocated to it, plus what went back to the customer
 *      while it pays another invoice (pg_refund_elsewhere_gone());
 * worth: what the sale is still worth in payment money - nothing once the
 *      invoice is cancelled, otherwise the invoice less its returns and less
 *      what gift cards still pay of it (erp_order_flow_money_worth());
 * refunds: payments recorded from the order's card. Payment money a return
 *      gave back as store credit is not owed any more either.
 *
 * Counted in the currency the customer paid in, which is the invoice's: home
 * currency figures of different days differ by what the rate did in between,
 * and that is the ledger's exchange difference, not money owed.
 *
 * An invoice cancelled from the card frees its allocations first, so the
 * money that paid it is no longer tied to it. Then the account's credit is
 * the only measure left, and the figure is marked as a guess for the form.
 * An invoice of 0.00 took no money, so nothing is guessed for it, and of an
 * exchange order no more than what its buyer paid beside the return.
 *
 * @param array $order
 * @param array $invoice
 * @return array ['currency' => string, 'in' => int, 'worth' => int, 'receipts' => array, 'refunds' => array, 'owed' => int, 'guessed' => bool, 'return_paid' => int]
 *               in, worth and owed in minor units of currency; each refund in its own currency
 */
function erp_order_flow_money($order, $invoice)
{
    $invoice_id = (int) $invoice['id'];
    $order_id = (int) $order['id'];
    $currency = erp_order_flow_money_currency($invoice);

    $rows = erp_order_money_rows($invoice, $order_id);
    $receipts = $rows['receipts'];
    $refunds = $rows['refunds'];

    // Money that pays another invoice is not owed here, unless it went back
    // to the customer all the same: then it is part of this refund.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $receipts = array_merge($receipts, pg_refund_elsewhere_gone($order_id, true)['takes']);

    $store_credit = erp_store_credit_posted($order_id);
    $cancelled = ((string) $invoice['status'] === 'cancelled');
    $worth = $cancelled ? 0 : max(0, (int) $invoice['grand_total'] - erp_invoice_returned_total($invoice_id));

    // The invoice carries the whole sale, the receipts the payment money alone:
    // what gift cards and store credit still pay of it is no payment money's.
    if (($worth > 0) && ((int) ($invoice['gift_card_total'] ?? 0) > 0)) {
        $worth = erp_order_flow_money_worth($worth, (int) $invoice['gift_card_total'],
            (int) db_value('SELECT ' . pg_order_gift_card_redeemed_sql("'" . $order_id . "'")), pg_order_gift_card_owed($order_id));
    }

    $base = erp_base_currency();
    $rate = (float) $invoice['exchange_rate'];
    $rate_of = function ($code, $date) use ($currency, $rate) {
        return erp_fx_day_rate($code, $date, $currency, $rate);
    };

    // What a return paid of an exchange order is not owed back here.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
    $settled = $store_credit['amount'] + erp_order_exchange_owed_off($order_id, $invoice) + erp_order_exchange_given($order_id);

    $money = erp_order_flow_money_count($receipts, $refunds, $worth, $settled, $currency, $rate_of);
    $share = erp_invoice_order_share($invoice, $order_id);

    if ($share !== null) {
        $money = erp_order_flow_money_shared($money, $receipts, $refunds, array(
            'worth' => $worth,
            'back' => $cancelled ? $share['total'] : $share['returned'],
            'settled' => $settled,
            'over' => erp_order_flow_money_over($order_id, $share),
        ), erp_order_flow_money_beside($invoice, $order_id), $currency, $rate_of);
    }

    $money += array('receipts' => $receipts, 'refunds' => $refunds, 'guessed' => false, 'return_paid' => pg_order_return_paid(array('id' => $order_id)));

    // A cancelled invoice has no allocations left to count. If nothing tied
    // to the order says what came in, the account's credit stands in for it
    // until a refund has been recorded from here. An invoice of 0.00 took
    // no money, so a credit on the account belongs to other sales. A
    // cancelled order given back as store credit owes nothing more, and a
    // deposit to be given back is no order's money: paying
    // the account's credit out as well would refund it twice.
    if ($cancelled && ($money['in'] === 0) && empty($refunds) && ((int) $invoice['grand_total'] !== 0)
        && !(pg_schema_has('order_refunds', 'refund_type') && ((int) db_value("SELECT COUNT(*) FROM order_refunds
            WHERE order_id = '" . $order_id . "' AND refund_type = 'credit'") > 0))) {
        $owed = 0;
        $grand = ($share !== null) ? $share['total'] : (int) $invoice['grand_total'];
        $grand_base = ($share !== null) ? (int) round((int) $invoice['grand_total_base'] * $grand / (int) $invoice['grand_total']) : (int) $invoice['grand_total_base'];

        // The account's credit is the first order's as far as a return paid
        // this one, and that order offers it itself.
        $exchanged = min($grand, erp_order_exchange_guess_off($order_id));

        // The credit in the invoice's own currency; without one the money
        // came in the home currency.
        if ($currency !== $base) {
            $balance = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE -amount END), 0)
                FROM erp_account_transactions WHERE account_id = '" . (int) $invoice['account_id'] . "'
                  AND currency = '" . escape($currency) . "' AND kind <> 'fx_diff'") - erp_held_deposit_position((int) $invoice['account_id'], $currency);
            $owed = erp_order_flow_guessed_owed($balance, $grand - $store_credit['amount'] - $exchanged);
        }

        if ($owed > 0) {
            $money['currency'] = $currency;
        } else {
            $balance = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END), 0)
                FROM erp_account_transactions WHERE account_id = '" . (int) $invoice['account_id'] . "'") - erp_held_deposit_position((int) $invoice['account_id']);
            $owed = erp_order_flow_guessed_owed($balance, $grand_base - $store_credit['base']
                - (($grand !== 0) ? (int) round($grand_base * $exchanged / $grand) : 0));
            $money['currency'] = ($owed > 0) ? $base : $currency;
        }

        if ($owed > 0) {
            $money['in'] = $owed;
            $money['owed'] = $owed;
            $money['guessed'] = true;
        }
    }

    return $money;
}

/**
 * The money of the other orders on an invoice an order shares: receipts of
 * theirs that are not allocated to it, what was paid back to their customers,
 * what of it was settled another way, and what each was paid for that came
 * back since.
 *
 * @param array $invoice
 * @param int   $order_id  the order it is read for, left out
 * @return array receipts, refunds, settled, over (rows of over, refunds and
 *               settled, an order each)
 */
function erp_order_flow_money_beside($invoice, $order_id)
{
    $beside = array('receipts' => array(), 'refunds' => array(), 'settled' => 0, 'over' => array());

    foreach (erp_invoice_orders($invoice) as $other_id) {
        if ($other_id === (int) $order_id) {
            continue;
        }

        $rows = erp_order_money_rows($invoice, $other_id);

        // The invoice's own receipts come with every order; the order's have an id.
        foreach ($rows['receipts'] as $receipt) {
            if (isset($receipt['id'])) {
                $beside['receipts'][] = $receipt;
            }
        }

        $beside['receipts'] = array_merge($beside['receipts'], pg_refund_elsewhere_gone($other_id, true)['takes']);
        $beside['refunds'] = array_merge($beside['refunds'], $rows['refunds']);
        $settled = erp_store_credit_posted($other_id)['amount'] + erp_order_exchange_owed_off($other_id, $invoice) + erp_order_exchange_given($other_id);
        $beside['settled'] += $settled;
        $beside['over'][] = array('over' => erp_order_flow_money_over($other_id, erp_invoice_order_share($invoice, $other_id)), 'refunds' => $rows['refunds'], 'settled' => $settled);
    }

    return $beside;
}

/**
 * What an order on a shared invoice was paid for and gave back since: what
 * came in for it (pg_order_erp_received()) beyond what it still stands for.
 * Goods credited before the payment are none of it.
 *
 * @param int   $order_id
 * @param array $share    erp_invoice_order_share()
 * @return int minor units of the invoice's currency
 */
function erp_order_flow_money_over($order_id, array $share)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');

    return max(0, pg_order_erp_received((int) $order_id) - ((int) $share['total'] - (int) $share['returned']));
}

/**
 * erp_order_flow_money_count() of an order on an invoice it shares. A receipt
 * pays the invoice and not one of its orders, so the money is counted over all
 * of them, and the order is owed no more than its own lines that came back.
 * What the others were paid for and gave back is theirs first.
 *
 * @param array    $money     counted with this order's rows alone
 * @param array    $receipts  the invoice's and this order's
 * @param array    $refunds   this order's
 * @param array    $own       worth: the whole invoice's; back: this order's lines given
 *                            back; settled: this order's; over: erp_order_flow_money_over();
 *                            invoice currency
 * @param array    $beside    erp_order_flow_money_beside()
 * @param string   $currency  the invoice's
 * @param callable $rate_of   (code, date) => home units per unit
 * @return array currency, in, worth, owed
 */
function erp_order_flow_money_shared(array $money, array $receipts, array $refunds, array $own, array $beside, $currency, $rate_of)
{
    $receipts = array_merge($receipts, $beside['receipts']);
    $in = erp_fx_money_sum($receipts, $currency, $rate_of)['amount'];
    $all = erp_order_flow_money_count($receipts, array_merge($refunds, $beside['refunds']), $own['worth'], $own['settled'] + $beside['settled'], $currency, $rate_of);
    $alone = erp_order_flow_money_count($receipts, $refunds, $in - $own['back'], $own['settled'], $currency, $rate_of);

    $owed = min($all['owed'], $alone['owed']);

    // Read in the invoice's currency, so only where the money is in it too.
    if (($all['currency'] === $currency) && !empty($beside['over'])) {
        $left = function ($row) use ($currency, $rate_of) {
            return max(0, (int) $row['over'] - (int) $row['settled'] - erp_fx_money_sum($row['refunds'], $currency, $rate_of)['amount']);
        };
        $theirs = array_sum(array_map($left, $beside['over']));
        $owed = min($owed, max($left(array('over' => $own['over'] ?? 0, 'settled' => $own['settled'], 'refunds' => $refunds)), $all['owed'] - $theirs));
    }

    return array('owed' => $owed) + $all + $money;
}

/**
 * What of an invoice still stands on payment money: the sale less the part
 * its gift cards and store credit still pay. A refund gives payment money
 * back first, so that part stays on the goods kept until the money is gone.
 * Pure.
 *
 * @param int $worth     the invoice less its returns
 * @param int $gift_card the invoice's gift card part, in its currency
 * @param int $redeemed  what the cards gave, in the order's currency
 * @param int $left      what of that no return gave back
 * @return int minor units of the invoice's currency
 */
function erp_order_flow_money_worth($worth, $gift_card, $redeemed, $left)
{
    $held = ((int) $redeemed > 0) ? (int) round(max(0, (int) $gift_card) * min(1, max(0, (int) $left) / (int) $redeemed)) : 0;

    return max(0, (int) $worth - $held);
}

/**
 * What of an order's money is still owed back, in the currency it came in.
 *
 * That is the invoice's, except when all of it came in one other currency
 * (112.00 USD taken for an invoice of 100.00 EUR): then it goes back in that
 * one, and what the sale is still worth is the same share of it. Money in a
 * third currency is counted at the rate of its own day. Pure.
 *
 * @param array    $receipts     rows with currency, amount, amount_base, doc_date
 * @param array    $refunds      the payments back, the same fields
 * @param int      $worth        what the sale is still worth, invoice currency
 * @param int      $store_credit given back as store credit, invoice currency
 * @param string   $currency     the invoice's
 * @param callable $rate_of      (code, date) => home units per unit, 0 when not known
 * @return array currency, in, worth, owed
 */
function erp_order_flow_money_count(array $receipts, array $refunds, $worth, $store_credit, $currency, $rate_of)
{
    $slack = 0;
    $received_rate = 0.0;
    $sum = function (array $rows, $code) use ($rate_of, &$slack, &$received_rate) {
        $counted = erp_fx_money_sum($rows, $code, $rate_of, $received_rate);
        $slack += $counted['slack'];

        return $counted['amount'];
    };

    $in = $sum($receipts, $currency);
    $codes = array_values(array_unique(array_map('strval', array_column($receipts, 'currency'))));

    if ((count($codes) === 1) && ($codes[0] !== $currency) && ($in > 0)) {
        $slack = 0;
        $paid = $sum($receipts, $codes[0]);
        $step = pg_currency_minor_step($codes[0]);
        $worth = (int) pg_round_to_step((int) round((int) $worth * $paid / $in), $step);
        $store_credit = (int) pg_round_to_step((int) round((int) $store_credit * $paid / $in), $step);
        $currency = $codes[0];
        $in = $paid;
        $received_rate = ($paid > 0) ? (array_sum(array_map('intval', array_column($receipts, 'amount_base'))) / $paid) : 0.0;
    }

    $owed = $in - (int) $worth - $sum($refunds, $currency) - (int) $store_credit;

    return array('currency' => $currency, 'in' => $in, 'worth' => (int) $worth, 'owed' => ($owed > $slack) ? $owed : 0);
}

/**
 * What the account's credit says the order is owed when nothing tied to the
 * order says what came in: the credit, but never more than the sale was
 * worth. A walk-in account holds the credit of every counter sale, which is
 * not this order's to pay out. Pure.
 *
 * @param int $balance  The account's balance in one currency (below 0: credit)
 * @param int $grand    The invoice's total in the same currency
 * @return int  Minor units of it, 0 for nothing
 */
function erp_order_flow_guessed_owed($balance, $grand)
{
    return max(0, min(-(int) $balance, (int) $grand));
}

/**
 * Why the card may not offer the refund: recording it is a payment from a
 * till or bank, which takes the cash right (add_erp_receipt.php). Pure.
 *
 * @param bool $can_cash
 * @return string  '' when it may
 */
function erp_order_flow_refund_refusal($can_cash)
{
    if ($can_cash) {
        return '';
    }

    return lang('Recording the money going back needs the cash right. A user who has it can record it here.');
}

/**
 * Whether the user holding this request has the ERP cash right.
 *
 * @return bool
 */
function erp_order_flow_can_cash()
{
    return defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;
}

/**
 * Why the card may not cancel an invoice: its allocations are taken off
 * first, which takes the cash right (the invoice screen's "remove
 * allocation" asks for it too).
 *
 * @param int  $allocations  Allocations on the invoice, gift cards left out
 * @param bool $can_cash
 * @return string  '' when it may
 */
function erp_order_flow_cancel_refusal($allocations, $can_cash)
{
    if (((int) $allocations <= 0) || $can_cash) {
        return '';
    }

    return lang('Money is allocated to this invoice; taking it off before the cancel needs the cash right. A user who has it can cancel the invoice here.');
}

/**
 * The question the card's cancel button asks: the invoice screen's wording.
 *
 * @param string $full_number
 * @param bool   $manual          The provider's own screen let it go
 * @param string $provider_label  The provider that holds it, '' for none
 * @return string
 */
function erp_order_flow_cancel_confirm($full_number, $manual, $provider_label)
{
    if ($manual) {
        return lang(array('string' => 'Cancel {var:1} here too? Do it only once it has been taken back at {var:2}. It keeps its number and stays in the register as cancelled; this cannot be undone.', 'vars' => array($full_number, $provider_label)));
    }

    if ($provider_label !== '') {
        return lang(array('string' => 'Cancel {var:1}? It is taken back at {var:2} first (a draft is deleted there, an e-Archive document is cancelled at the tax office), then it stays in the register here as cancelled. This cannot be undone.', 'vars' => array($full_number, $provider_label)));
    }

    return lang(array('string' => 'Cancel {var:1}? It keeps its number and stays in the register as cancelled. This cannot be undone.', 'vars' => $full_number));
}

/**
 * The notice for what a delivery note wrote onto its invoice: only what was
 * written (erp_waybill_write_back() writes the date and the carrier apart).
 *
 * @param array $written_back
 * @return string  '' when nothing went onto the invoice
 */
function erp_order_flow_written_back_message($written_back)
{
    $date = isset($written_back['invoice_shipment_date']);
    $carrier = isset($written_back['invoice_carrier']);

    if ($date && $carrier) {
        return lang('The shipment date and the carrier were written onto the invoice, which had none.');
    }
    if ($date) {
        return lang('The shipment date was written onto the invoice, which had none.');
    }
    if ($carrier) {
        return lang('The carrier was written onto the invoice, which had none.');
    }

    return '';
}

/**
 * The invoice step of a finished order with no invoice here, with its
 * "Invoiced outside Pinegrap" mark. Unmarked, it offers the mark. Marked, it
 * is no longer the next thing to do: the mark can be taken back, and the
 * invoice can still be issued, asked first and under an action of its own, so
 * a page drawn before the mark cannot issue it unasked. Pure.
 *
 * @param array $step     The invoice step of erp_order_flow_state()
 * @param bool  $outside  The order carries the mark
 * @return array
 */
function erp_order_flow_outside_step($step, $outside)
{
    if (!$outside) {
        $step['choices'] = array(array(
            'action' => 'invoice_outside',
            'label' => lang('Invoiced outside Pinegrap'),
            'confirm' => lang('Mark this order as invoiced outside Pinegrap? No invoice is issued here: the order leaves the Invoice an Order list and is not invoiced on its own. The mark can be taken back.'),
        ));

        return $step;
    }

    if ($step['action'] === 'invoice') {
        $step['action'] = 'invoice:outside';
        $step['confirm'] = lang('This order was marked as invoiced outside Pinegrap. Issue an invoice for it here as well? The mark is then taken off.');
    }

    $step['state'] = 'unavailable';
    $step['title'] = lang('Invoiced outside Pinegrap');
    $step['reason'] = lang('Its invoice was written outside Pinegrap, so it is not waiting for one here.');
    unset($step['warn'], $step['told']);
    $step['choices'] = array(array(
        'action' => 'invoice_outside_undo',
        'label' => lang('Take the mark back'),
        'confirm' => '',
    ));

    return $step;
}

/**
 * The words of the button that runs a step.
 *
 * @return array  action => [label, icon]
 */
function erp_order_flow_actions()
{
    return array(
        'invoice' => array(lang('Issue the Invoice'), 'bi-receipt'),
        'edoc_send' => array(lang('Make it official'), 'bi-send'),
        'edoc_submit' => array(lang('Hand to GİB'), 'bi-bank'),
        'edoc_poll' => array(lang('Ask status'), 'bi-arrow-repeat'),
        'waybill' => array(lang('Issue the Delivery Note'), 'bi-truck'),
        'ewaybill' => array(lang('Issue the e-Delivery Note'), 'bi-send'),
        'invoice_cancel' => array(lang('Cancel the invoice'), 'bi-x-circle'),
        'invoice_outside' => array(lang('Invoiced outside Pinegrap'), 'bi-box-arrow-up-right'),
        'invoice_outside_undo' => array(lang('Take the mark back'), 'bi-arrow-counterclockwise'),
    );
}

/**
 * Runs one step for an order. Every step is the function its own document
 * screen calls; this only picks it and reports back in one shape.
 *
 * @param int    $order_id
 * @param string $action   A key of erp_order_flow_actions(), with the record
 *                         it is about after a colon when the card named one
 * @param int    $user_id
 * @return array ['success' => bool, 'messages' => string[], 'error' => string],
 *               and of a document written or changed 'made' => its type
 *               (invoice, waybill) and id
 */
function erp_order_flow_run($order_id, $action, $user_id = 0)
{
    $state = erp_order_flow_state($order_id);

    if ($state === null) {
        return array('success' => false, 'messages' => array(), 'error' => lang('Order not found.'), 'error_key' => erp_notice_key('order_missing'));
    }

    // The return invoice of everything still left, which the card leaves to
    // the return form: offered where the card names that form.
    if ($action === 'invoice_return') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');

        return erp_order_flow_return_rest($state, (int) $user_id);
    }

    // Cancelling an invoice takes every order's sale on it back.
    if (($action === 'invoice_cancel') && !empty($state['shared']) && ((string) $state['invoice']['status'] !== 'cancelled')) {
        return array('success' => false, 'messages' => array(), 'error' => erp_order_flow_shared_kept($state['invoice'], (int) $order_id, erp_invoice_order_share($state['invoice'], (int) $order_id)));
    }

    // Only what the screen offered: a stale page cannot run a step that has
    // since been done or has become impossible.
    $offered = false;
    foreach ($state['steps'] as $step) {
        if (($step['action'] === $action) || in_array($action, array_column((array) ($step['choices'] ?? array()), 'action'), true)) {
            $offered = true;
        }
    }

    if (!$offered) {
        return array('success' => false, 'messages' => array(), 'error' => lang('This step is not available for the order any more; the screen has been refreshed.'), 'error_key' => erp_notice_key('step_gone'));
    }

    // The receipt a person picked as the order's payment.
    if (strpos($action, 'receipt_tie:') === 0) {
        $result = erp_order_credit_tie((int) $order_id, (int) substr($action, strlen('receipt_tie:')), (int) $user_id);

        return array('success' => $result['success'], 'error' => $result['error'], 'messages' => $result['success'] ? array($result['message']) : array());
    }

    $invoice_id = is_array($state['invoice']) ? (int) $state['invoice']['id'] : 0;

    // The delivery steps of an order of several addresses name the address
    // they write for (waybill:ID) or the note they send (ewaybill:ID).
    list($action, $target_id) = array_pad(explode(':', $action, 2), 2, 0);

    switch ($action) {
        case 'invoice':
            $result = erp_invoice_from_order((int) $order_id, array('created_by' => (int) $user_id, 'invoiced_outside' => ($target_id === 'outside')));
            if (!$result['success']) {
                return array('success' => false, 'messages' => array(), 'error' => $result['error'], 'error_key' => (string) ($result['error_key'] ?? ''));
            }
            log_activity(pg_log_lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => $result['full_number'])));
            $messages = array(lang(array('string' => 'Invoice {var:1} created.', 'vars' => $result['full_number'])));

            // A delivery note written before the invoice was tied to it by
            // the writer (erp_order_invoice_take_waybill()); say what the
            // note put onto the invoice.
            $written = erp_order_flow_written_back_message((array) ($result['written_back'] ?? array()));
            if ($written !== '') {
                $messages[] = $written;
            }

            return array('success' => true, 'error' => '', 'messages' => $messages, 'made' => array('type' => 'invoice', 'id' => (int) $result['invoice_id']));

        case 'invoice_outside':
        case 'invoice_outside_undo':
            $result = erp_orders_mark_outside(array((int) $order_id), $action === 'invoice_outside');
            if (!$result['success']) {
                return array('success' => false, 'messages' => array(), 'error' => $result['error']);
            }

            return array('success' => true, 'error' => '', 'messages' => array(($action === 'invoice_outside')
                ? lang('The order is marked as invoiced outside Pinegrap.')
                : lang('The mark was taken back.')));

        case 'edoc_send':
            $result = erp_edoc_invoice_send($invoice_id, (int) $user_id);
            break;

        case 'edoc_submit':
            $result = erp_edoc_invoice_submit($invoice_id, (int) $user_id);
            break;

        case 'edoc_poll':
            $result = erp_edoc_invoice_poll($invoice_id);
            break;

        case 'waybill':
            $read = (($invoice_id > 0) && !$state['shared']) ? erp_waybill_data_from_invoice($invoice_id, (int) $user_id, true, (int) $target_id) : erp_waybill_data_from_order((int) $order_id, (int) $user_id, true, (int) $target_id);
            if (!$read['success']) {
                return array('success' => false, 'messages' => array(), 'error' => $read['error']);
            }
            $data = $read['data'];
            $data['created_by'] = (int) $user_id;
            $result = erp_waybill_create($data);
            if (!$result['success']) {
                return array('success' => false, 'messages' => array(), 'error' => $result['error']);
            }
            log_activity(pg_log_lang(array('string' => 'erp delivery note ({var:1}) was created', 'vars' => $result['full_number'])));
            $messages = array(lang(array('string' => 'Delivery note {var:1} created.', 'vars' => $result['full_number'])));
            $written = erp_order_flow_written_back_message((array) ($result['written_back'] ?? array()));
            if ($written !== '') {
                $messages[] = $written;
            }
            return array('success' => true, 'error' => '', 'messages' => $messages, 'made' => array('type' => 'waybill', 'id' => (int) $result['waybill_id']));

        case 'ewaybill':
            $target_id = ((int) $target_id > 0) ? (int) $target_id : (int) $state['waybill']['id'];
            $result = erp_waybill_addresses_send($target_id, (int) $user_id);
            break;

        case 'invoice_cancel':
            // The allocations go first: the money they paired stays on the
            // account as a credit, which the refund step then pays out. A
            // receipt spent wholly on this invoice is tied to the order
            // instead, so the refund step still knows it came in for it.
            $cancel_id = $invoice_id;

            $refusal = erp_order_flow_cancel_refusal(erp_invoice_receipt_count($cancel_id), erp_order_flow_can_cash());
            if ($refusal !== '') {
                return array('success' => false, 'messages' => array(), 'error' => $refusal);
            }

            // The provider first: a draft there is deleted, a document there
            // must have been let go. If it will not, nothing changes here.
            // It refuses a document in the locked period before asking the
            // provider, so the allocations below stay as they are too.
            $provider_cancel = erp_edoc_invoice_provider_cancel($cancel_id, lang('The order was cancelled.'), (int) $user_id);
            if (!$provider_cancel['success']) {
                return array('success' => false, 'messages' => array(), 'error' => (string) $provider_cancel['error']);
            }
            $settlements = (array) db_items("SELECT s.id, s.amount_base, t.doc_type AS source_type, t.doc_id AS cash_id
                FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $cancel_id . "'") . " s
                LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
                WHERE (t.id IS NULL OR t.doc_type NOT IN ('gift_card', 'cash_rounding'))");
            if (erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
                foreach ($settlements as $settlement) {
                    if ((string) $settlement['source_type'] !== 'collection') {
                        continue;
                    }
                    $cash = db_item("SELECT c.id, c.amount_base, c.order_id,
                            " . pg_erp_settled_sql(pg_erp_settled_receipt_sql('c.id'), '', 'amount_base') . " AS allocated
                        FROM erp_cash_transactions c WHERE c.id = '" . (int) $settlement['cash_id'] . "' LIMIT 1");
                    // Cash rounded up pays the invoice with all but the rounding.
                    $rounded_up = min(0, pg_cash_rounding_of(array((int) $settlement['cash_id']))[(int) $settlement['cash_id']]['amount_base'] ?? 0);
                    if (is_array($cash) && ((int) $cash['order_id'] === 0)
                        && ((int) $cash['allocated'] === (int) $settlement['amount_base'])
                        && ((int) $cash['amount_base'] + $rounded_up === (int) $settlement['amount_base'])) {
                        erp_query("UPDATE erp_cash_transactions SET order_id = '" . (int) $state['order']['id'] . "' WHERE id = '" . (int) $cash['id'] . "'");
                    }
                }
            }
            foreach ($settlements as $settlement) {
                $freed = erp_settlement_remove((int) $settlement['id'], (int) $user_id);
                if (!$freed['success']) {
                    return array('success' => false, 'messages' => array(), 'error' => (string) $freed['error']);
                }
                // The invoice screen's line for the same removal, so the
                // audit trail shows the money freed before the cancel.
                log_activity(pg_log_lang(array('string' => 'erp allocation was removed from invoice ({var:1})', 'vars' => (string) $state['invoice']['full_number'])));
            }
            $result = erp_invoice_cancel($cancel_id, (int) $user_id);
            if (!$result['success']) {
                return array('success' => false, 'messages' => array(), 'error' => (string) $result['error']);
            }
            log_activity(pg_log_lang(array('string' => 'erp invoice for cancelled order ({var:1}) was cancelled', 'vars' => (string) $state['order']['order_number'])));
            return array('success' => true, 'error' => '', 'messages' => array_values(array_filter(array((string) $provider_cancel['message'], lang('The invoice has been cancelled.')))), 'made' => array('type' => 'invoice', 'id' => $cancel_id));

        default:
            return array('success' => false, 'messages' => array(), 'error' => lang('This step is not available for the order any more; the screen has been refreshed.'));
    }

    if (!$result['success']) {
        return array('success' => false, 'messages' => array(), 'error' => (string) $result['error']);
    }

    return array('success' => true, 'error' => '', 'messages' => array_filter(array((string) ($result['message'] ?? ''))),
        'made' => ($action === 'ewaybill') ? array('type' => 'waybill', 'id' => (int) $target_id) : array('type' => 'invoice', 'id' => $invoice_id));
}

/**
 * A step as the read-only ERP accountant sees it: the state, the facts and
 * the links that only read (the document, its PDF, its print), without the
 * step's action, its "go to the form" button and the links into forms that
 * write (add_*.php). erp_order_flow.php refuses every post of such a user,
 * so a button would only lead to the refusal page.
 *
 * @param array $step  One of erp_order_flow_state()['steps']
 * @return array
 */
function erp_order_flow_readonly_step($step)
{
    $step['action'] = '';
    $step['disabled_action'] = '';
    unset($step['goto'], $step['choices']);

    $links = array();
    foreach ((array) ($step['links'] ?? array()) as $link) {
        if (strpos((string) ($link['url'] ?? ''), 'add_') === 0) {
            continue;
        }
        $links[] = $link;
    }
    $step['links'] = $links;

    return $step;
}

/**
 * The order screen's documents card.
 *
 * @param int        $order_id
 * @param array|null $state  From erp_order_flow_state(), when the caller has it
 * @return string  '' for an order that is not there
 */
function erp_order_flow_card($order_id, $state = null)
{
    if ($state === null) {
        $state = erp_order_flow_state($order_id);
    }

    if ($state === null) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');

    $actions = erp_order_flow_actions();
    $tones = array(
        'done' => array('bi-check-circle-fill', 'fg-success'),
        'ready' => array('bi-circle', 'fg-primary'),
        'waiting' => array('bi-hourglass-split', 'fg-primary'),
        'blocked' => array('bi-exclamation-triangle-fill', 'fg-warning'),
        'unavailable' => array('bi-dash-circle', 'fg-secondary'),
        'later' => array('bi-circle', 'fg-secondary'),
    );

    $form_id = 'erp_order_flow_form';
    $button = function ($action, $primary, $label = '', $confirm = '') use ($actions, $form_id) {
        // An action may name its record after a colon (waybill:12).
        $words = $actions[strtok($action, ':')] ?? array('', 'bi-receipt');
        if ($label !== '') {
            $words[0] = $label;
        }
        return '<button type="submit" form="' . $form_id . '" name="erp_step" value="' . h($action) . '"' . (($confirm !== '') ? ' data-confirm-content="' . h($confirm) . '"' : '') . ((strtok($action, ':') === 'invoice_cancel') ? ' data-confirm-cancels' : '') . ' class="btn btn-sm ' . ($primary ? 'btn-solid theme-primary rounded-pill px-5' : 'btn-outline theme-secondary') . '"><i class="bi ' . $words[1] . ' me-1" aria-hidden="true"></i>' . h($words[0]) . '</button>';
    };

    // The read-only accountant sees where each document stands, never a
    // button that writes.
    $readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

    $output_steps = '';
    $number = 0;

    foreach ($state['steps'] as $key => $step) {
        $number++;
        if ($readonly) {
            $step = erp_order_flow_readonly_step($step);
        }
        // A step that warns (a tax number difference) still offers its action
        // but reads like a held one.
        $warn = !empty($step['warn']);
        $tone = $warn ? $tones['blocked'] : ($tones[$step['state']] ?? $tones['later']);
        $is_next = ($key === $state['next']);

        $facts = '';
        foreach ($step['facts'] as $fact) {
            if (is_array($fact) && isset($fact['badge'])) {
                $facts .= ' <span class="badge theme-' . h($fact['badge'][1]) . '">' . h($fact['badge'][0]) . '</span>';
            } elseif (is_array($fact) && isset($fact['text'])) {
                $facts .= '<div class="small fg-secondary text-break">' . h($fact['text']) . '</div>';
            } else {
                $facts .= ' <span class="fg-secondary">' . h((string) $fact) . '</span>';
            }
        }

        // The document's own buttons: open it, its PDF, the form or card that
        // completes it. Buttons rather than links so they read as things to
        // do, the way the step's action does.
        $links = '';
        foreach ($step['links'] as $link) {
            $links .= '<a href="' . h($link['url']) . '" class="btn btn-sm btn-outline theme-secondary"' . (!empty($link['blank']) ? ' target="_blank" rel="noopener"' : '') . '>' . h($link['label']) . '</a>';
        }

        // A step that asks which record it is about has a button for each.
        $choices = '';
        foreach ((array) ($step['choices'] ?? array()) as $choice) {
            $choices .= $button($choice['action'], false, $choice['label'], $choice['confirm']);
        }

        // A step that cannot run yet still shows its button, greyed, with the
        // reason on it - so the operator sees where the invoice and the
        // delivery note are made and why not now.
        $disabled = '';
        if (!empty($step['disabled_action']) && ($step['action'] === '') && isset($actions[$step['disabled_action']])) {
            $words = $actions[$step['disabled_action']];
            $disabled = '<div class="text-nowrap"><span class="d-inline-block" tabindex="0" title="' . h($step['reason']) . '"><button type="button" class="btn btn-sm btn-outline theme-secondary" disabled><i class="bi ' . $words[1] . ' me-1" aria-hidden="true"></i>' . h($words[0]) . '</button></span></div>';
        }

        // A Bootstrap 6 .btn never wraps its label: the row wraps and the
        // buttons share one box, so on a phone they drop under the text
        // instead of squeezing it to nothing.
        $output_step_buttons = ''
            . (!empty($step['print']) ? '<div class="text-nowrap"><a class="btn btn-sm btn-outline theme-primary" href="' . h($step['print']['url']) . '" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>' . h($step['print']['label']) . '</a></div>' : '')
            . ((($step['action'] !== '') && !$is_next) ? '<div class="text-nowrap">' . $button($step['action'], false, (string) ($step['action_label'] ?? ''), (string) ($step['confirm'] ?? '')) . '</div>' : '')
            . (($is_next && ($step['action'] !== '')) ? '<div class="text-nowrap">' . $button($step['action'], true, (string) ($step['action_label'] ?? ''), (string) ($step['confirm'] ?? '')) . '</div>' : '')
            . (!empty($step['goto']) ? '<div class="text-nowrap"><a href="' . h($step['goto']['url']) . '" class="btn btn-sm ' . ($is_next ? 'btn-solid theme-primary rounded-pill px-5' : 'btn-outline theme-secondary') . '"><i class="bi ' . h($step['goto']['icon']) . ' me-1" aria-hidden="true"></i>' . h($step['goto']['label']) . '</a></div>' : '')
            . $disabled;

        $output_steps .= '
                <li class="list-group-item d-flex flex-wrap gap-5 align-items-start' . ($is_next ? ' bg-1' : '') . '">
                    <i class="bi ' . $tone[0] . ' ' . $tone[1] . ' fs-lg mt-1" aria-hidden="true"></i>
                    <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                        <div class="d-flex flex-wrap align-items-baseline gap-3">
                            <span class="fw-semibold">' . $number . '. ' . h($step['label']) . '</span>
                            ' . (($step['title'] !== '') ? '<span' . ((strpos($step['title'], ' ') === false) ? ' class="text-nowrap"' : '') . '>' . h($step['title']) . '</span>' : '') . $facts . '
                        </div>
                        ' . (($step['reason'] !== '') ? '<div class="small ' . ((($step['state'] === 'blocked') || $warn) ? 'fg-emphasis-warning' : 'fg-secondary') . '">' . h($step['reason']) . '</div>' : '') . '
                        ' . erp_waybill_addresses_rows((array) ($step['rows'] ?? array())) . '
                        ' . (($choices !== '') ? '<div class="d-flex flex-wrap gap-3 mt-3">' . $choices . '</div>' : '') . '
                        ' . (($links !== '') ? '<div class="d-flex flex-wrap gap-3 mt-3">' . $links . '</div>' : '') . '
                        ' . (($key === 'invoice') ? erp_order_flow_returns_rows(erp_order_flow_returns($state['invoice'] ?? null, $order_id)) : '') . '
                    </div>
                    ' . (($output_step_buttons !== '') ? '<div class="d-flex flex-wrap gap-3">' . $output_step_buttons . '</div>' : '') . '
                </li>';
    }

    $all_done = true;
    foreach ($state['steps'] as $step) {
        if (!in_array($step['state'], array('done', 'unavailable'), true)) {
            $all_done = false;
        }
    }

    return '
<div class="card pg-card mb-7 pg-print-none" id="erp_order_documents">
    <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
        <h2 class="pg-title-section mb-0">' . lang('Invoice and delivery documents') . '</h2>
        ' . ($all_done ? '<span class="small fg-success"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>' . lang('Every document is done.') . '</span>' : '') . '
    </div>' . erp_order_flow_answer_take($order_id) . erp_auto_receipt_card_note($order_id) . '
    <ul class="list-group list-group-flush">' . $output_steps . '
    </ul>
</div>
<form id="' . $form_id . '" method="post" action="erp_order_flow.php" class="d-none">
    ' . get_token_field() . '
    <input type="hidden" name="order_id" value="' . (int) $order_id . '" />
</form>';
}

/**
 * Who bought, plain text: an order that carries no billing name is known by
 * its contact, else by the account named on it, else by the e-mail address;
 * '' with none of them.
 *
 * @param array $order order_number, billing_company, billing_first_name,
 *                     billing_last_name, billing_country, billing_email_address,
 *                     contact_company, contact_first_name,
 *                     contact_last_name, contact_country, account_title
 * @return string
 */
function erp_order_buyer_name($order)
{
    $person = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
    $contact = pg_person_name($order['contact_first_name'] ?? '', $order['contact_last_name'] ?? '', $order['contact_country'] ?? '');

    foreach (array($order['billing_company'] ?? '', $person, $order['contact_company'] ?? '', $contact, $order['account_title'] ?? '', pg_privacy_shown_address($order['billing_email_address'] ?? '')) as $name) {
        if (trim((string) $name) !== '') {
            return trim((string) $name);
        }
    }

    return '';
}

/**
 * An order as a picker lists it: its number and who bought; without a buyer
 * the number stands alone. Plain text.
 *
 * @param array $order order_number and what erp_order_buyer_name() reads
 * @return string
 */
function erp_order_picker_label($order)
{
    $who = erp_order_buyer_name($order);

    return '#' . $order['order_number'] . (($who !== '') ? ' - ' . $who : '');
}
