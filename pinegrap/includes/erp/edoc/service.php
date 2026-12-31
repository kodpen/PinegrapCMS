<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the e-document service: what the screens call when an invoice is to
 * go to the tax authority through the active provider, and what they read
 * back. The driver layer (registry.php) speaks to the provider; this file
 * owns the invoice row - edoc_provider, edoc_external_id, edoc_status,
 * gib_number, gib_uuid, edoc_error, edoc_sent_at - and the rules of when a
 * document may go.
 *
 * A document, once carried by a provider, stays with that provider: every
 * later question (status, PDF, XML) goes to erp_invoices.edoc_provider, not
 * to whichever provider is active today.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// erp_edoc_fix_fields(), erp_edoc_fix_summary(): the bell words them too.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/order_facts.php');

/**
 * The words the screens print for erp_invoices.edoc_status.
 *
 * @return array  status => [label, bootstrap tone]
 */
function erp_edoc_status_labels()
{
    return array(
        'none' => array(lang('Not sent'), 'secondary'),
        'queued' => array(lang('Queued'), 'info'),
        'sending' => array(lang('Sending'), 'info'),
        'created' => array(lang('Draft at the provider'), 'warning'),
        'sent' => array(lang('Sent, awaiting GİB'), 'primary'),
        'accepted' => array(lang('Accepted by GİB'), 'success'),
        'rejected' => array(lang('Rejected'), 'danger'),
        'error' => array(lang('Error'), 'danger'),
        'cancelled' => array(lang('Cancelled at the provider'), 'secondary'),
    );
}

/**
 * The e-document views the invoice register filters on and the dashboard
 * counts, one place for both so a count on the dashboard is the length of
 * the list it opens.
 *
 * Only documents a provider would carry are in any of them: issued sales
 * documents that are not cancelled. 'unsent' is therefore not "every
 * invoice without a status" - a purchase bill never had one to begin with.
 *
 * @return array  key => ['label', 'statuses' => [...], 'tone', 'icon']
 */
function erp_edoc_filters()
{
    return array(
        'failed' => array('label' => lang('Failed or rejected'), 'statuses' => array('error', 'rejected'), 'tone' => 'danger', 'icon' => 'bi-x-octagon'),
        'created' => array('label' => lang('Draft at the provider'), 'statuses' => array('created'), 'tone' => 'warning', 'icon' => 'bi-hourglass'),
        'pending' => array('label' => lang('Awaiting GİB'), 'statuses' => array('queued', 'sending', 'sent'), 'tone' => 'primary', 'icon' => 'bi-send'),
        'unsent' => array('label' => lang('Not sent'), 'statuses' => array('none'), 'tone' => 'secondary', 'icon' => 'bi-dash-circle'),
        'accepted' => array('label' => lang('Accepted by GİB'), 'statuses' => array('accepted'), 'tone' => 'success', 'icon' => 'bi-check2-circle'),
    );
}

/**
 * The WHERE condition of one e-document view, or '' for a key it does not know.
 *
 * @param string $key    A key of erp_edoc_filters()
 * @param string $alias  The erp_invoices alias in the query
 * @return string  Without a leading AND
 */
function erp_edoc_filter_sql($key, $alias = 'i')
{
    $filters = erp_edoc_filters();

    if (!erp_edoc_installed() || !isset($filters[$key])) {
        return '';
    }

    $statuses = array();
    foreach ($filters[$key]['statuses'] as $status) {
        $statuses[] = "'" . escape($status) . "'";
    }

    return $alias . ".direction = 'sales' AND " . $alias . ".status NOT IN ('draft', 'cancelled') AND " . $alias . ".edoc_status IN (" . implode(', ', $statuses) . ")";
}

/**
 * How many documents stand in each e-document view, for the dashboard and
 * the invoice list.
 *
 * @param array $conditions  further SQL conditions on erp_invoices, such as
 *                           the list's date range
 * @return array  key => int, every key of erp_edoc_filters() present
 */
function erp_edoc_filter_counts($conditions = array())
{
    $counts = array_fill_keys(array_keys(erp_edoc_filters()), 0);

    if (!erp_edoc_installed()) {
        return $counts;
    }

    $rows = (array) db_items("SELECT edoc_status, COUNT(*) AS documents FROM erp_invoices
        WHERE " . implode(' AND ', array_merge(array("direction = 'sales'", "status NOT IN ('draft', 'cancelled')"), $conditions)) . "
        GROUP BY edoc_status");

    foreach (erp_edoc_filters() as $key => $filter) {
        foreach ($rows as $row) {
            if (in_array((string) $row['edoc_status'], $filter['statuses'], true)) {
                $counts[$key] += (int) $row['documents'];
            }
        }
    }

    return $counts;
}

/**
 * What the active provider would refuse this invoice's buyer for.
 *
 * Empty when there is no provider, when the driver has no opinion, or when
 * the document is not one a provider would carry anyway - a purchase
 * invoice is the supplier's to issue, and a store with no e-document
 * provider is not held to anybody's field list.
 *
 * @param array $invoice  An erp_invoices row; a draft works, and then the
 *                        live card is what gets checked
 * @return array ['provider' => string, 'label' => string,
 *                'fields' => field name => label]
 */
function erp_edoc_invoice_party_missing($invoice)
{
    $none = array('provider' => '', 'label' => '', 'fields' => array());

    if (!erp_edoc_installed()) {
        return $none;
    }

    $provider = erp_edoc_active();

    if (($provider === '') || !erp_edoc_supports('party_missing', $provider)) {
        return $none;
    }

    if (((string) ($invoice['direction'] ?? 'sales') !== 'sales')
        || ((string) ($invoice['doc_type'] ?? 'invoice') !== 'invoice')) {
        return $none;
    }

    $fields = erp_edoc_call('party_missing', array(erp_edoc_invoice_party($invoice), $invoice), $provider);

    // The one door wraps a driver's answer in its own envelope; the field
    // names are what is left once the two keys it adds are taken off.
    unset($fields['success'], $fields['error']);
    $fields = array_filter(array_map('strval', (array) $fields), 'strlen');

    if (empty($fields)) {
        return $none;
    }

    return array(
        'provider' => $provider,
        'label' => (string) erp_edoc_info($provider)['label'],
        'fields' => $fields,
    );
}

/**
 * What the active provider is missing on the document itself - the carrier
 * of an internet sale, today. Kept apart from the buyer's fields because
 * they are repaired in a different place: these belong to this one
 * document, not to the account card.
 *
 * @param array $invoice
 * @return array ['provider' => string, 'label' => string,
 *                'fields' => field name => label]
 */
function erp_edoc_invoice_document_missing($invoice)
{
    $none = array('provider' => '', 'label' => '', 'fields' => array());

    if (!erp_edoc_installed()) {
        return $none;
    }

    $provider = erp_edoc_active();

    if (($provider === '') || !erp_edoc_supports('document_missing', $provider)) {
        return $none;
    }

    if (((string) ($invoice['direction'] ?? 'sales') !== 'sales')
        || ((string) ($invoice['doc_type'] ?? 'invoice') !== 'invoice')) {
        return $none;
    }

    // The header of an invoice of several orders leaves empty what its orders
    // differ in; the document states what they come to, as the send does.
    if (((int) ($invoice['order_id'] ?? 0) === 0) && ((int) ($invoice['is_internet_sale'] ?? 0) === 1)) {
        $invoice = erp_edoc_orders_sale_facts(erp_edoc_with_orders($invoice));
    }

    $fields = erp_edoc_call('document_missing', array($invoice), $provider);
    unset($fields['success'], $fields['error']);
    $fields = array_filter(array_map('strval', (array) $fields), 'strlen');

    if (empty($fields)) {
        return $none;
    }

    return array(
        'provider' => $provider,
        'label' => (string) erp_edoc_info($provider)['label'],
        'fields' => $fields,
    );
}

/**
 * Sends a delivery note as an e-Delivery Note through the active provider,
 * where the driver can. The provider's id is written on the note; a note
 * that has one is never sent again.
 *
 * @param int $waybill_id
 * @param int $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string]
 */
function erp_edoc_waybill_send($waybill_id, $user_id = 0)
{
    $waybill_id = (int) $waybill_id;
    $waybill = db_item("SELECT * FROM erp_waybills WHERE id = '" . $waybill_id . "' LIMIT 1");

    if (!is_array($waybill) || ((string) $waybill['status'] === 'cancelled')) {
        return array('success' => false, 'message' => '', 'error' => lang('The delivery note could not be found.'));
    }

    $provider = erp_edoc_installed() ? erp_edoc_active() : '';

    if (($provider === '') || !erp_edoc_supports('send_waybill', $provider)) {
        return array('success' => false, 'message' => '', 'error' => lang('The e-document provider does not send e-Delivery Notes.'));
    }

    if ((string) ($waybill['edoc_external_id'] ?? '') !== '') {
        return array('success' => false, 'message' => '', 'error' => lang('The delivery note has already been sent.'));
    }

    $lines = (array) db_items("SELECT * FROM erp_waybill_items WHERE waybill_id = '" . $waybill_id . "' ORDER BY line_no ASC, id ASC");
    $result = erp_edoc_call('send_waybill', array($waybill, $lines, array('user_id' => (int) $user_id)), $provider);

    if (empty($result['success'])) {
        return array('success' => false, 'message' => '', 'error' => (string) ($result['error'] ?? lang('The provider refused the delivery note.')));
    }

    erp_query("UPDATE erp_waybills SET edoc_provider = '" . escape($provider) . "',
            edoc_external_id = '" . escape((string) ($result['external_id'] ?? '')) . "',
            updated_at = '" . time() . "'
        WHERE id = '" . $waybill_id . "'");

    return array('success' => true, 'error' => '', 'message' => lang(array('string' => 'Delivery note {var:1} sent as an e-Delivery Note.', 'vars' => (string) $waybill['full_number'])));
}

/**
 * Which e-document the provider will make of an invoice.
 *
 * GİB decides it by the buyer: a registered e-Fatura taxpayer gets an
 * e-Fatura, everybody else an e-Arşiv invoice. Once the provider has said
 * which it made (edoc_kind), that is the answer; before that the account
 * card's taxpayer query is: no number, a TCKN, or a number GİB said is not
 * registered is e-Arşiv, a registered one e-Fatura, a VKN nobody asked
 * about is not known yet.
 *
 * @param array      $invoice  An erp_invoices row
 * @param array|null $account  Its erp_accounts row, when the caller has it
 * @return string  'einvoice' | 'earchive' | '' (not known before it is sent)
 */
function erp_edoc_invoice_expected_kind($invoice, $account = null)
{
    $kind = (string) ($invoice['edoc_kind'] ?? '');

    if (($kind === 'einvoice') || ($kind === 'earchive')) {
        return $kind;
    }

    if (($account === null) && ((int) ($invoice['account_id'] ?? 0) > 0) && function_exists('erp_account')) {
        $account = erp_account((int) $invoice['account_id']);
    }

    if (is_array($account) && ((int) ($account['einvoice_user'] ?? 0) === 1)) {
        return 'einvoice';
    }

    $tax_number = preg_replace('/\D/', '', (string) ((($invoice['account_tax_number'] ?? '') !== '') ? $invoice['account_tax_number'] : ($account['tax_number'] ?? '')));
    $asked = is_array($account) && ((int) ($account['einvoice_checked_at'] ?? 0) > 0);

    return (($tax_number === '') || (strlen($tax_number) === 11) || $asked) ? 'earchive' : '';
}

/**
 * The latest date among the documents this provider already has. GİB takes
 * e-documents of one type only in date order, so an invoice dated before
 * this is refused. Given a kind, only documents of that kind count - an
 * e-Fatura dated today does not hold back an e-Arşiv invoice - and a sent
 * document whose kind is not known yet counts, so the warning errs on the
 * side of being shown.
 *
 * @param string $provider
 * @param int    $exclude_id
 * @param string $kind  'einvoice' | 'earchive' | '' for both
 * @return string  Y-m-d, or ''
 */
function erp_edoc_latest_sent_date($provider, $exclude_id = 0, $kind = '')
{
    if (((string) $provider === '') || !erp_edoc_installed()) {
        return '';
    }

    $where = "direction = 'sales' AND edoc_provider = '" . escape((string) $provider) . "'
          AND edoc_external_id <> '' AND edoc_status IN ('created', 'sent', 'accepted')
          AND id <> '" . (int) $exclude_id . "'";

    if ($kind === '') {
        $latest = (string) db_value("SELECT MAX(issue_date) FROM erp_invoices WHERE " . $where);

        return (($latest !== '') && ($latest !== '0000-00-00')) ? $latest : '';
    }

    // Newest first; the first of the same kind (or of a kind not known yet)
    // is the answer, so this rarely reads more than a row or two.
    foreach ((array) db_items("SELECT id, issue_date, edoc_kind, account_id, account_tax_number FROM erp_invoices
        WHERE " . $where . " ORDER BY issue_date DESC, id DESC LIMIT 50") as $row) {
        $row_kind = erp_edoc_invoice_expected_kind($row);

        if (($row_kind === $kind) || ($row_kind === '')) {
            return ((string) $row['issue_date'] !== '0000-00-00') ? (string) $row['issue_date'] : '';
        }
    }

    return '';
}

/**
 * Whether the provider's last answer refused the invoice for GİB's date
 * order, and the latest date it named. The words are the provider's, so the
 * driver reads them (erp_edoc_<code>_date_refusal()); a driver that does not
 * gets the general reading, which knows the refusal but not the date.
 *
 * @param array $invoice  An erp_invoices row
 * @return array ['refused' => bool, 'latest' => 'Y-m-d' or '', 'latest_time' => 'H:i' or '']
 */
function erp_edoc_invoice_date_refusal($invoice)
{
    $none = array('refused' => false, 'latest' => '', 'latest_time' => '');
    $message = trim((string) ($invoice['edoc_error'] ?? ''));

    if ($message === '') {
        return $none;
    }

    $provider = ((string) ($invoice['edoc_provider'] ?? '') !== '') ? (string) $invoice['edoc_provider'] : erp_edoc_active();

    if (($provider !== '') && erp_edoc_supports('date_refusal', $provider)) {
        $answer = erp_edoc_call('date_refusal', array($message), $provider);

        return array(
            'refused' => !empty($answer['refused']),
            'latest' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($answer['latest'] ?? '')) ? (string) $answer['latest'] : '',
            'latest_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($answer['latest_time'] ?? '')) ? (string) $answer['latest_time'] : '',
        );
    }

    return array('refused' => (bool) preg_match('/after the date|tarihten sonra/u', $message), 'latest' => '', 'latest_time' => '');
}

/**
 * Whether an unsent invoice is dated before what the provider already has.
 *
 * The provider's own refusal comes first: it names the latest document of
 * the same type, which the store may not know of at all (one issued on the
 * provider's screen, say). Without one, the store's own record of what it
 * sent, for the kind of document this one will become.
 *
 * @param array $invoice  An erp_invoices row
 * @return string  The provider's latest date when this one is older, else ''
 */
function erp_edoc_invoice_date_behind($invoice)
{
    // Only what the store sends is held to the provider's date order; a
    // purchase invoice carries the supplier's date.
    if (((string) ($invoice['direction'] ?? 'sales') !== 'sales')
        || !erp_edoc_invoice_party_editable($invoice) || in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        return '';
    }

    $refusal = erp_edoc_invoice_date_refusal($invoice);

    if ($refusal['refused'] && ($refusal['latest'] !== '')) {
        return ((string) $invoice['issue_date'] < $refusal['latest']) ? $refusal['latest'] : '';
    }

    $latest = erp_edoc_latest_sent_date(erp_edoc_active(), (int) $invoice['id'], erp_edoc_invoice_expected_kind($invoice));

    return (($latest !== '') && ((string) $invoice['issue_date'] < $latest)) ? $latest : '';
}

/**
 * May an issued invoice that has not gone to the provider yet be moved to
 * today? It is not an official document until the provider has it, and the
 * date is the one thing GİB's ordering rule can refuse it for.
 *
 * Not offered where moving the date would change more than the date: a
 * number that carries another year, an invoice in a foreign currency (its
 * rate belongs to its date), or one a return has been written against.
 *
 * @param array $invoice
 * @return array ['ok' => bool, 'reason' => string]
 */
function erp_edoc_invoice_redate_allowed($invoice)
{
    $today = date('Y-m-d');

    if ((string) ($invoice['direction'] ?? 'sales') !== 'sales') {
        return array('ok' => false, 'reason' => lang('A purchase invoice keeps the date the supplier gave it.'));
    }

    if (!erp_edoc_invoice_party_editable($invoice) || in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        return array('ok' => false, 'reason' => lang('Only an issued invoice that has not gone to the provider can be moved to another date.'));
    }

    if ((string) $invoice['issue_date'] >= $today) {
        return array('ok' => false, 'reason' => '');
    }

    // Moving it out of a closed period would change what was filed.
    if (function_exists('erp_lock_refusal') && (($refusal = erp_lock_refusal((string) $invoice['issue_date'])) !== '')) {
        return array('ok' => false, 'reason' => $refusal);
    }

    if (!erp_number_year_holds($invoice, $today)) {
        return array('ok' => false, 'reason' => lang('The invoice number belongs to another year, so the invoice cannot be moved into this one. Cancel it and issue it again.'));
    }

    if (strtoupper(trim((string) $invoice['currency'])) !== erp_base_currency()) {
        return array('ok' => false, 'reason' => lang('A foreign-currency invoice keeps the rate of its date; cancel it and issue it again instead.'));
    }

    if ((int) db_value("SELECT COUNT(*) FROM erp_invoices WHERE parent_invoice_id = '" . (int) $invoice['id'] . "' AND status <> 'cancelled'") > 0) {
        return array('ok' => false, 'reason' => lang('A return has been written against this invoice, so its date is not moved.'));
    }

    return array('ok' => true, 'reason' => '');
}

/**
 * Moves an unsent invoice to today: the document, its due date by the same
 * number of days, and its movement on the account, in one transaction. The
 * kept PDF carried the old date, so it is replaced.
 *
 * @param int $invoice_id
 * @param int $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string]
 */
function erp_edoc_invoice_redate($invoice_id, $user_id = 0)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'));
    }

    $gate = erp_edoc_invoice_redate_allowed($invoice);

    if (!$gate['ok']) {
        return array('success' => false, 'message' => '', 'error' => ($gate['reason'] !== '') ? $gate['reason'] : lang('The invoice is already dated today.'));
    }

    $today = date('Y-m-d');
    $old = (string) $invoice['issue_date'];
    $due = (string) $invoice['due_date'];
    $term = (($due !== '') && ($due !== '0000-00-00')) ? (int) round((strtotime($due) - strtotime($old)) / 86400) : 0;
    $new_due = date('Y-m-d', strtotime($today . ' +' . max(0, $term) . ' days'));
    // The new due date is reminded of afresh (includes/erp/notify.php).
    $restart = erp_overdue_restart_sql(erp_overdue_notify_schema_ready(), erp_overdue_notify_followups_ready());

    if (!erp_tx_begin()) {
        return array('success' => false, 'message' => '', 'error' => erp_tx_error());
    }

    $ok = erp_query("UPDATE erp_invoices SET issue_date = '" . $today . "', due_date = '" . $new_due . "',
            exchange_rate_date = '" . $today . "', updated_at = '" . time() . "'" . $restart . "
        WHERE id = '" . $invoice_id . "' AND issue_date = '" . escape($old) . "'");

    $ok = $ok && erp_query("UPDATE erp_account_transactions SET doc_date = '" . $today . "'
        WHERE doc_type = 'invoice' AND doc_id = '" . $invoice_id . "' AND kind = 'invoice'");

    if (!$ok) {
        erp_tx_rollback();
        return array('success' => false, 'message' => '', 'error' => lang('The date could not be changed.'));
    }

    erp_tx_commit();

    // The PDF kept at issue shows the old date; the next one is the document.
    erp_archive_replace_invoice($invoice_id);

    if (function_exists('log_activity')) {
        log_activity(lang(array('string' => 'erp invoice ({var:1}) was moved from {var:2} to {var:3} before it went to the provider', 'vars' => array((string) $invoice['full_number'], $old, $today))), $_SESSION['sessionusername'] ?? '');
    }

    return array('success' => true, 'error' => '', 'message' => lang(array(
        'string' => 'The invoice is now dated {var:1} (due {var:2}). It can be sent.',
        'vars' => array(prepare_form_data_for_output($today, 'date', false), prepare_form_data_for_output($new_due, 'date', false)),
    )));
}

/**
 * Carriers the store already knows, with a number that would pass: the
 * carrier set on a shipping method first, then the ones written on earlier
 * invoices and delivery notes. Offered on the repair form so the operator
 * picks "Aras Kargo - 1234567890" once instead of looking the VKN up again.
 *
 * @param int $limit
 * @return array  [['title' => string, 'vkn' => string, 'source' => string], ...]
 */
function erp_edoc_known_carriers($limit = 20)
{
    $candidates = array();

    if (function_exists('waf_table_has_column') && waf_table_has_column('shipping_methods', 'carrier_vkn')) {
        foreach ((array) db_items("SELECT carrier_title AS title, carrier_vkn AS vkn FROM shipping_methods WHERE carrier_vkn <> '' AND carrier_title <> ''") as $row) {
            $candidates[] = $row + array('source' => 'shipping');
        }
    }

    foreach ((array) db_items("SELECT carrier_title AS title, carrier_vkn AS vkn, MAX(id) AS latest FROM erp_invoices
        WHERE carrier_vkn <> '' AND carrier_title <> '' GROUP BY carrier_title, carrier_vkn ORDER BY latest DESC LIMIT 50") as $row) {
        $candidates[] = array('title' => $row['title'], 'vkn' => $row['vkn'], 'source' => 'document');
    }

    foreach ((array) db_items("SELECT carrier_title AS title, carrier_vkn AS vkn, MAX(id) AS latest FROM erp_waybills
        WHERE carrier_vkn <> '' AND carrier_title <> '' GROUP BY carrier_title, carrier_vkn ORDER BY latest DESC LIMIT 50") as $row) {
        $candidates[] = array('title' => $row['title'], 'vkn' => $row['vkn'], 'source' => 'document');
    }

    $carriers = array();

    foreach ($candidates as $candidate) {
        $title = trim((string) $candidate['title']);
        $vkn = preg_replace('/\D/', '', (string) $candidate['vkn']);
        $key = mb_strtolower($title) . '|' . $vkn;

        // Only what the provider would take: a valid number, and a person's
        // name in two parts when the number is a TCKN.
        if (isset($carriers[$key]) || !erp_edoc_tax_number_valid($vkn)
            || ((strlen($vkn) === 11) && (erp_edoc_person_name($title) === null))) {
            continue;
        }

        $carriers[$key] = array('title' => $title, 'vkn' => $vkn, 'source' => (string) $candidate['source']);

        if (count($carriers) >= (int) $limit) {
            break;
        }
    }

    return array_values($carriers);
}

/**
 * What the active provider would refuse this account card for, asked of
 * the card itself rather than of a document.
 *
 * The same rule the invoice is held to, so the list screen and the send
 * button can never disagree about what "ready" means.
 *
 * @param array $account  An erp_accounts row
 * @return array ['provider' => string, 'label' => string,
 *                'fields' => field name => label]
 */
function erp_edoc_account_missing($account)
{
    $none = array('provider' => '', 'label' => '', 'fields' => array());

    if (!erp_edoc_installed()) {
        return $none;
    }

    $provider = erp_edoc_active();

    if (($provider === '') || !erp_edoc_supports('party_missing', $provider)) {
        return $none;
    }

    // A supplier's card is not held to this: the invoice that carries their
    // details is theirs to issue, not the store's.
    if (!in_array((string) ($account['kind'] ?? 'customer'), array('customer', 'both'), true)) {
        return $none;
    }

    // The fields erp_edoc_invoice_party() gives a driver for the live card:
    // a driver reads the tax office (Paraşüt, for a VKN) and the country (the
    // postcode rule) of the party, and an absent key reads as an empty one.
    $party = array(
        'title' => (string) ($account['title'] ?? ''),
        'is_person' => ((int) ($account['is_person'] ?? 1) === 1),
        'tax_number' => (string) ($account['tax_number'] ?? ''),
        'tax_office' => (string) ($account['tax_office'] ?? ''),
        'email' => pg_privacy_shown_address($account['email'] ?? ''),
        'phone' => (string) ($account['phone'] ?? ''),
        'address' => (string) ($account['address'] ?? ''),
        'district' => (string) ($account['district'] ?? ''),
        'city' => (string) ($account['city'] ?? ''),
        'country_code' => (string) ($account['country_code'] ?? 'TR'),
        'postcode' => (string) ($account['postcode'] ?? ''),
    );

    $fields = erp_edoc_call('party_missing', array($party, array('account_id' => (int) ($account['id'] ?? 0))), $provider);
    unset($fields['success'], $fields['error']);
    $fields = array_filter(array_map('strval', (array) $fields), 'strlen');

    if (empty($fields)) {
        return $none;
    }

    return array(
        'provider' => $provider,
        'label' => (string) erp_edoc_info($provider)['label'],
        'fields' => $fields,
    );
}

/**
 * Complete the buyer on an invoice whose document has not gone anywhere.
 *
 * Writes the same values twice on purpose: to the account card, so the next
 * invoice is right, and to this invoice's own copy, so this one is. They go
 * together in one transaction - a card and a copy that disagree are worse
 * than either being wrong.
 *
 * Only while nothing has left the building: a document the provider has
 * taken is evidence, and evidence is not edited. Before that the copy is
 * the store's own record of a buyer it already knows, and completing it is
 * bookkeeping, not rewriting. Every correction is logged with what changed.
 *
 * A refusal names the field it is about in 'field' (a key of
 * erp_edoc_fix_fields(), empty when it is about none), so the form can mark
 * that box. Nothing is written when anything is refused.
 *
 * @param int   $invoice_id
 * @param array $values   field name => value, from the card's own form
 * @param int   $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string,
 *                'field' => string]
 */
function erp_edoc_invoice_party_fix($invoice_id, $values, $user_id = 0)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'));
    }

    if (!erp_edoc_invoice_party_editable($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('This document has already gone to the provider; its copy of the buyer is not edited any more.'));
    }

    $account_id = (int) $invoice['account_id'];

    if ($account_id < 1) {
        return array('success' => false, 'message' => '', 'error' => lang('Choose an account.'));
    }

    // What may be completed here, with the column it lands in and how long
    // it is allowed to be. Nothing outside this list is touched.
    $allowed = array(
        'title' => array('title', 'account_title', 255),
        'tax_number' => array('tax_number', 'account_tax_number', 32),
        'tax_office' => array('tax_office', 'account_tax_office', 100),
        'address' => array('address', 'account_address', 255),
        'postcode' => array('postcode', 'account_postcode', 20),
        'city' => array('city', 'account_city', 100),
        'district' => array('district', 'account_district', 100),
    );

    // The document's own fields: the carrier of an internet sale belongs to
    // this shipment, not to the buyer, so it is written here and nowhere
    // else. A different carrier next month does not make this one wrong.
    $document_only = array(
        'carrier_title' => array('carrier_title', 255),
        'carrier_vkn' => array('carrier_vkn', 16),
    );

    $has_copy = (trim((string) ($invoice['account_title'] ?? '')) !== '');
    $snapshot_ready = waf_table_has_column('erp_invoices', 'account_district');
    $account_set = array();
    $invoice_set = array();
    $changed = array();

    foreach ($allowed as $field => $spec) {
        if (!array_key_exists($field, (array) $values)) {
            continue;
        }

        $value = trim((string) $values[$field]);

        if ($field === 'tax_number') {
            $value = preg_replace('/\D/', '', $value);

            if (($value !== '') && (strlen($value) !== 10) && (strlen($value) !== 11)) {
                return array('success' => false, 'message' => '', 'error' => lang('A VKN is ten digits and a TCKN is eleven.'), 'field' => 'tax_number');
            }
        }

        if ($value === '') {
            continue;
        }

        $value = mb_substr($value, 0, (int) $spec[2]);
        $account_set[] = '`' . $spec[0] . "` = '" . escape($value) . "'";
        $changed[] = $field;

        // The copy is only written where there is one: a draft has none yet,
        // and it will take a fresh one when it is issued.
        if ($has_copy && (($spec[1] !== 'account_district' && $spec[1] !== 'account_postcode') || $snapshot_ready)) {
            $invoice_set[] = '`' . $spec[1] . "` = '" . escape($value) . "'";
        }
    }

    foreach ($document_only as $field => $spec) {
        if (!array_key_exists($field, (array) $values)) {
            continue;
        }

        $value = trim((string) $values[$field]);

        if ($field === 'carrier_vkn') {
            $value = preg_replace('/\D/', '', $value);

            if (($value !== '') && (strlen($value) !== 10) && (strlen($value) !== 11)) {
                return array('success' => false, 'message' => '', 'error' => lang('A VKN is ten digits and a TCKN is eleven.'), 'field' => 'carrier_vkn');
            }
        }

        if ($value === '') {
            continue;
        }

        $invoice_set[] = '`' . $spec[0] . "` = '" . escape(mb_substr($value, 0, (int) $spec[1])) . "'";
        $changed[] = $field;
    }

    $carrier_refusal = erp_edoc_fix_carrier_refusal($values, $invoice);

    if ($carrier_refusal !== null) {
        return $carrier_refusal;
    }

    if (empty($account_set) && empty($invoice_set)) {
        return array('success' => false, 'message' => '', 'error' => lang('Nothing was filled in.'));
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'message' => '', 'error' => erp_tx_error());
    }

    $ok = true;

    if (!empty($account_set)) {
        $ok = erp_query("UPDATE erp_accounts SET " . implode(', ', $account_set) . ", updated_at = '" . time() . "'
            WHERE id = '" . $account_id . "'");
    }

    if (($ok !== false) && !empty($invoice_set)) {
        $ok = erp_query("UPDATE erp_invoices SET " . implode(', ', $invoice_set) . ", updated_at = '" . time() . "'
            WHERE id = '" . $invoice_id . "'");
    }

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();

        return array('success' => false, 'message' => '', 'error' => ($error !== '') ? $error : lang('The account could not be saved.'));
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return array('success' => false, 'message' => '', 'error' => $error);
    }

    // The PDF kept at issue shows the buyer or the carrier as it was before,
    // while the provider is sent the completed one. A cancelled invoice keeps
    // the copy it was issued with.
    if (!in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        erp_archive_replace_invoice($invoice_id);
    }

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => 'erp invoice ({var:1}): the buyer was completed on the account card and on the document copy ({var:2})',
            'vars' => array((string) $invoice['full_number'], implode(', ', $changed)),
        )), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    return array(
        'success' => true,
        // The fields by the names the form showed them under, not by column.
        'message' => lang(array('string' => 'Saved on the account card and on this document: {var:1}.', 'vars' => erp_edoc_fix_summary(array_fill_keys($changed, '')))),
        'error' => '',
    );
}

/**
 * Why the repair form's carrier would be refused, or null.
 *
 * The carrier is checked as the pair it will be sent as: a TCKN makes it a
 * person, and a person needs a first name and a surname. Said here in the
 * operator's words rather than found out from the provider. A box left
 * empty is completed from the value stored on the invoice.
 *
 * Checked only when a carrier box was filled in. The form posts both carrier
 * keys, empty, when it does not draw the carrier boxes (the provider asks
 * nothing about the carrier), so a buyer-only repair is not refused over a
 * stored carrier the form does not show and the provider does not need.
 *
 * @param array $values   field name => value, from the repair form
 * @param array $invoice  The erp_invoices row
 * @return array|null  the refusal in erp_edoc_invoice_party_fix()'s shape
 */
function erp_edoc_fix_carrier_refusal($values, $invoice)
{
    $values = (array) $values;

    if ((trim((string) ($values['carrier_title'] ?? '')) !== '') || (trim((string) ($values['carrier_vkn'] ?? '')) !== '')) {
        $carrier_title = trim((string) (($values['carrier_title'] ?? '') !== '' ? $values['carrier_title'] : ($invoice['carrier_title'] ?? '')));
        $carrier_vkn = preg_replace('/\D/', '', (string) (($values['carrier_vkn'] ?? '') !== '' ? $values['carrier_vkn'] : ($invoice['carrier_vkn'] ?? '')));

        // The final-consumer number is not mistyped, so it gets its own
        // sentence: it stands in for a buyer without an ID and names nobody
        // who could have carried the goods.
        if (($carrier_vkn !== '') && function_exists('erp_edoc_final_consumer_tckn') && ($carrier_vkn === erp_edoc_final_consumer_tckn())) {
            return array('success' => false, 'message' => '', 'error' => lang(array('string' => '{var:1} stands in for a buyer without an ID and cannot be the carrier\'s number. Enter the cargo company\'s 10-digit VKN, or the courier\'s own TCKN.', 'vars' => $carrier_vkn)), 'field' => 'carrier_vkn');
        }

        if (($carrier_vkn !== '') && function_exists('erp_edoc_tax_number_valid') && !erp_edoc_tax_number_valid($carrier_vkn)) {
            return array('success' => false, 'message' => '', 'error' => lang('The carrier\'s VKN / TCKN does not pass the check digits; it is probably mistyped.'), 'field' => 'carrier_vkn');
        }

        if ((strlen($carrier_vkn) === 11) && function_exists('erp_edoc_person_name') && (erp_edoc_person_name($carrier_title) === null)) {
            return array('success' => false, 'message' => '', 'error' => lang('An 11-digit number is a TCKN, so the carrier is a person: write their first name and surname. For a cargo company, enter its 10-digit VKN instead.'), 'field' => 'carrier_title');
        }
    }

    return null;
}

/**
 * May this invoice's copy of the buyer still be corrected? Only while no
 * provider has taken the document.
 *
 * @param array $invoice
 * @return bool
 */
function erp_edoc_invoice_party_editable($invoice)
{
    return in_array((string) ($invoice['edoc_status'] ?? 'none'), array('none', 'error'), true)
        && (trim((string) ($invoice['edoc_external_id'] ?? '')) === '');
}

/**
 * Why a new send would duplicate a record the provider already holds, or ''.
 *
 * A document that exists at the provider is never created again: the repeat
 * would leave a second record behind that nobody is watching. A draft there
 * ('created') is handed over with its own button; a record a later step
 * failed on ('error' with the provider's id still on the row: a conversion
 * that failed, a document GİB did not take) is asked after, and what it is
 * there decides what comes next. A send that failed before the provider
 * wrote anything leaves no id and may go again; a rejected document is the
 * buyer's answer to one that was issued, and is answered with a new one.
 *
 * @param array $invoice  An erp_invoices row
 * @return string
 */
function erp_edoc_invoice_held_refusal($invoice)
{
    $status = (string) ($invoice['edoc_status'] ?? 'none');
    $external_id = trim((string) ($invoice['edoc_external_id'] ?? ''));

    if ($status === 'created') {
        return lang('The document is already at the provider as a draft; hand that one to GİB instead of creating a second.');
    }

    if (($status === 'error') && ($external_id !== '')) {
        return lang(array(
            'string' => 'The provider still holds the document (id {var:1}); sending it again would create a second one there. Ask after its status: a record that is still a draft there is handed to GİB from here.',
            'vars' => $external_id,
        ));
    }

    return '';
}

/**
 * Whether a send stopped before the provider's answer was written: the row
 * is still 'sending', carries no provider id, and was last written more than
 * fifteen minutes ago, far longer than any send takes. The request ended
 * inside the driver call (a time limit, a killed process, a fatal error), and
 * nothing else ever moves the row on. Such a row may go again like an
 * 'error' row without an id; the driver's own check for a record the stopped
 * try may have written (Paraşüt's unsure mark) then runs. A fresh 'sending'
 * row is a send still in flight.
 *
 * @param array    $invoice  An erp_invoices row
 * @param int|null $now      The time to judge by; now when omitted
 * @return bool
 */
function erp_edoc_invoice_send_stalled($invoice, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    return ((string) ($invoice['edoc_status'] ?? 'none') === 'sending')
        && (trim((string) ($invoice['edoc_external_id'] ?? '')) === '')
        && ((int) ($invoice['updated_at'] ?? 0) < ($now - 900));
}

/**
 * The condition that claims an invoice row for a send: its id, and the
 * status, provider id and last write the send gate judged. Once one send has
 * marked the row 'sending' (and moved updated_at), a second send that read
 * the same row matches nothing. Pure but for escape().
 *
 * @param array $invoice  The erp_invoices row the gate read
 * @return string  A WHERE condition without the keyword
 */
function erp_edoc_invoice_send_claim_where($invoice)
{
    return "id = '" . (int) ($invoice['id'] ?? 0) . "'
        AND edoc_status = '" . escape((string) ($invoice['edoc_status'] ?? 'none')) . "'
        AND edoc_external_id = '" . escape((string) ($invoice['edoc_external_id'] ?? '')) . "'
        AND updated_at = '" . (int) ($invoice['updated_at'] ?? 0) . "'";
}

/**
 * Whether the last send of the invoice ended without an answer, so that its
 * document may already be at the active provider: the send stopped in the
 * middle, or the driver knows of a create that was never answered
 * (send_lost, see the registry). No provider is asked.
 *
 * @param array $invoice  An erp_invoices row
 * @return bool
 */
function erp_edoc_invoice_send_unclear($invoice)
{
    if (erp_edoc_invoice_send_stalled($invoice)) {
        return true;
    }

    $provider = erp_edoc_active();

    return ($provider !== '') && erp_edoc_supports('send_lost', $provider)
        && !empty(erp_edoc_call('send_lost', array($invoice), $provider)['lost']);
}

/**
 * What stands at the head of erp_invoices.edoc_error from the moment a draft
 * is handed to GİB until the provider answers. It stays there when no answer
 * comes, or when the process ends in between, with whatever the provider
 * said behind it; the status is still 'created' then.
 */
const ERP_EDOC_HAND_OVER_MARK = '[?]';

/**
 * Whether the last hand-over to GİB ended without an answer, so that GİB may
 * already have the document. True too while one is under way. Pure.
 *
 * @param array $invoice  An erp_invoices row
 * @return bool
 */
function erp_edoc_invoice_hand_over_unclear($invoice)
{
    return strpos((string) ($invoice['edoc_error'] ?? ''), ERP_EDOC_HAND_OVER_MARK) === 0;
}

/**
 * The provider's last words on the invoice as they are shown: edoc_error
 * without the mark of a hand-over that got no answer.
 *
 * @param array $invoice  An erp_invoices row
 * @return string
 */
function erp_edoc_invoice_last_message($invoice)
{
    $message = trim((string) ($invoice['edoc_error'] ?? ''));

    if (!erp_edoc_invoice_hand_over_unclear($invoice)) {
        return $message;
    }

    $message = trim(substr($message, strlen(ERP_EDOC_HAND_OVER_MARK)));

    return ($message !== '') ? $message : lang('The hand-over to GİB ended without an answer.');
}

/**
 * Why an unclear send or hand-over is not repeated before somebody looked,
 * and where to look.
 *
 * @param string $step      'send' or 'hand_over'
 * @param string $provider  The provider's code
 * @return string
 */
function erp_edoc_invoice_unclear_text($step, $provider)
{
    $label = (string) (erp_edoc_info($provider)['label'] ?? $provider);

    return ($step === 'hand_over')
        ? lang(array('string' => 'The last hand-over of this document to GİB ended without an answer, so GİB may already have it. Ask after its status or look on {var:1}\'s screen first; hand it over again only when it is still a draft there.', 'vars' => $label))
        : lang(array('string' => 'The last send of this invoice ended without an answer, so its document may already be at {var:1}. Look on {var:1}\'s screen first; send it again only when it is not there.', 'vars' => $label));
}

/**
 * Whether a person has said, in this request, that they looked at the
 * provider and the unclear send or hand-over of the invoice may be repeated.
 * Not kept on the row: a yes that led to nothing is asked for again.
 *
 * @param int  $invoice_id
 * @param bool $confirm  true to say it
 * @return bool
 */
function erp_edoc_invoice_unclear_confirmed($invoice_id, $confirm = false)
{
    static $confirmed = array();

    if ($confirm) {
        $confirmed[(int) $invoice_id] = true;
    }

    return isset($confirmed[(int) $invoice_id]);
}

/**
 * Says that yes, for the erp_edoc_invoice_send() or erp_edoc_invoice_submit()
 * that follows in this request.
 *
 * @param int $invoice_id
 */
function erp_edoc_invoice_unclear_confirm($invoice_id)
{
    erp_edoc_invoice_unclear_confirmed((int) $invoice_id, true);
}

/**
 * May this invoice be sent now, and if not, why not - in the operator's words.
 *
 * @param array $invoice  An erp_invoices row
 * @return array ['ok' => bool, 'reason' => string, 'provider' => string]
 */
function erp_edoc_invoice_can_send($invoice)
{
    $provider = erp_edoc_active();

    if ($provider === '') {
        return array('ok' => false, 'provider' => '', 'reason' => lang('No e-document provider is selected on the E-Invoice card of the accounting settings.'));
    }

    if (!erp_edoc_supports('send_invoice', $provider)) {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang(array('string' => 'The {var:1} driver does not send invoices yet.', 'vars' => erp_edoc_info($provider)['label'])));
    }

    if ((string) $invoice['direction'] !== 'sales') {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang('Only sales documents are sent; a purchase invoice is the supplier\'s to issue.'));
    }

    // A return goes only where the driver says it can: asked here, before
    // the provider is, so the screen explains instead of relaying a refusal.
    if (((string) $invoice['doc_type'] === 'return') && !erp_edoc_has_capability('return', $provider)) {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang(array('string' => '{var:1} does not take return invoices through its API. The return is kept here; its e-document, if one is needed, is made on the provider\'s own screen.', 'vars' => erp_edoc_info($provider)['label'])));
    }

    if (in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang('A draft or a cancelled document is not sent.'));
    }

    // A second tax of the store's naming (erp_tax2_name()) has no place on a
    // GİB document, and leaving it off would send a total that is not the
    // invoice's.
    if ((int) ($invoice['tax2_total'] ?? 0) !== 0) {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang('The invoice carries a second tax, which an e-document cannot show; it stays a PDF document.'));
    }

    $held = erp_edoc_invoice_held_refusal($invoice);

    if ($held !== '') {
        return array('ok' => false, 'provider' => $provider, 'reason' => $held);
    }

    // A send that stopped before the provider answered is not refused: no
    // poll can answer a row without an id.
    if (in_array((string) $invoice['edoc_status'], array('queued', 'sending', 'sent', 'accepted'), true) && !erp_edoc_invoice_send_stalled($invoice)) {
        return array('ok' => false, 'provider' => $provider, 'reason' => lang('The document has already gone; ask after its status instead of sending it twice.'));
    }

    return array('ok' => true, 'provider' => $provider, 'reason' => '');
}

/**
 * Whether an invoice that a provider has seen can be taken back there, and
 * how - the driver's answer (erp_edoc_<code>_cancellable(), see the
 * registry), or a general one for a driver that does not say.
 *
 * @param array $invoice  An erp_invoices row
 * @return array ['ok' => bool, 'manual' => bool, 'reason' => string, 'url' => string, 'provider' => string]
 */
function erp_edoc_invoice_cancellable($invoice)
{
    $provider = trim((string) ($invoice['edoc_provider'] ?? ''));
    $provider = ($provider !== '') ? $provider : erp_edoc_active();
    $external_id = trim((string) ($invoice['edoc_external_id'] ?? ''));
    $status = (string) ($invoice['edoc_status'] ?? 'none');

    // A send in flight has no provider id yet, so the driver would find
    // nothing to take back, and the draft it writes a moment later would
    // land on a cancelled invoice.
    if (($status === 'sending') && ($external_id === '') && !erp_edoc_invoice_send_stalled($invoice)) {
        return array('ok' => false, 'manual' => false, 'url' => '', 'provider' => $provider,
            'reason' => lang('The document is being sent right now; open the invoice again in a minute and cancel it then.'));
    }

    // Nothing was ever created there.
    if (($external_id === '') && in_array($status, array('none', 'error', 'rejected'), true)) {
        return array('ok' => true, 'manual' => false, 'reason' => '', 'url' => '', 'provider' => $provider);
    }

    if (($provider !== '') && erp_edoc_supports('cancellable', $provider)) {
        return erp_edoc_call('cancellable', array($invoice), $provider) + array('ok' => false, 'manual' => false, 'reason' => '', 'url' => '', 'provider' => $provider);
    }

    $label = ($provider !== '') ? (string) erp_edoc_info($provider)['label'] : '';

    if ($status === 'created') {
        return array('ok' => true, 'manual' => true, 'url' => '', 'provider' => $provider,
            'reason' => lang(array('string' => 'A draft of it is waiting at {var:1}: delete it there, then confirm here.', 'vars' => $label)));
    }

    return array('ok' => false, 'manual' => false, 'url' => '', 'provider' => $provider,
        'reason' => lang(array('string' => '{var:1} has the document and its driver cannot cancel it, so it is taken back with a return invoice.', 'vars' => $label)));
}

/**
 * Takes an invoice back at its provider before it is cancelled here: the
 * driver deletes a draft, cancels through the API, or checks that the
 * operator has done it on the provider's screen. Nothing changes on the row
 * unless the provider agrees.
 *
 * An invoice dated inside the locked period cannot be cancelled here
 * (erp_invoice_cancel()), so it is refused before the provider is asked:
 * otherwise the draft there is deleted or the e-Archive document cancelled
 * at the tax office while the invoice stays issued here.
 *
 * @param int    $invoice_id
 * @param string $reason
 * @param int    $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string]
 */
function erp_edoc_invoice_provider_cancel($invoice_id, $reason = '', $user_id = 0)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'));
    }

    if (function_exists('erp_lock_refusal') && (($refusal = erp_lock_refusal((string) $invoice['issue_date'])) !== '')) {
        return array('success' => false, 'message' => '', 'error' => $refusal);
    }

    $external_id = trim((string) $invoice['edoc_external_id']);

    if (($external_id === '') && in_array((string) $invoice['edoc_status'], array('none', 'error', 'rejected'), true)) {
        // A send whose answer never came ends 'error' without an id, yet the
        // provider may have written the record: the driver looks for it and
        // takes it back (a driver that keeps no trace of such a try answers
        // at once). The row names nothing there, so it is not written here.
        $provider = trim((string) ($invoice['edoc_provider'] ?? ''));
        $provider = ($provider !== '') ? $provider : erp_edoc_active();

        if (((string) $invoice['edoc_status'] === 'error') && ($provider !== '') && erp_edoc_supports('cancel_invoice', $provider)) {
            $result = erp_edoc_call('cancel_invoice', array($invoice, (string) $reason), $provider);

            return empty($result['success'])
                ? array('success' => false, 'message' => '', 'error' => (string) $result['error'])
                : array('success' => true, 'message' => (string) ($result['message'] ?? ''), 'error' => '');
        }

        return array('success' => true, 'message' => '', 'error' => '');
    }

    $check = erp_edoc_invoice_cancellable($invoice);
    $provider = (string) $check['provider'];

    if (empty($check['ok'])) {
        return array('success' => false, 'message' => '', 'error' => (string) $check['reason']);
    }

    if (($provider === '') || !erp_edoc_supports('cancel_invoice', $provider)) {
        // A driver that cannot ask: the operator's confirmation is all there is.
        return array('success' => true, 'message' => '', 'error' => '');
    }

    $result = erp_edoc_call('cancel_invoice', array($invoice, (string) $reason), $provider);

    if (empty($result['success'])) {
        return array('success' => false, 'message' => '', 'error' => (string) $result['error']);
    }

    // A deleted draft leaves nothing at the provider to point at; a
    // cancelled document keeps its numbers, now marked as cancelled there.
    $deleted = ((string) ($result['outcome'] ?? '') === 'deleted');
    erp_query("UPDATE erp_invoices SET
            edoc_status = '" . ($deleted ? 'none' : 'cancelled') . "',
            edoc_error = '" . escape(mb_substr((string) ($result['message'] ?? ''), 0, 2000)) . "',
            " . ($deleted ? "edoc_external_id = ''," : '') . "
            updated_at = '" . time() . "'
        WHERE id = '" . $invoice_id . "'");

    erp_remainder_follows_edoc($invoice_id, true, (int) $user_id);

    log_activity(pg_log_lang(array('string' => 'erp invoice ({var:1}) was taken back at {var:2}', 'vars' => array((string) $invoice['full_number'], (string) erp_edoc_info($provider)['label']))));

    if (function_exists('erp_event_invoice')) {
        erp_event_invoice($invoice_id, 'erp.invoice.edoc_changed');
    }

    return array('success' => true, 'message' => (string) ($result['message'] ?? ''), 'error' => '');
}

/**
 * The lines of an invoice about to be sent, each with the exemption code it
 * is written with now, and the refusal when a line at 0% VAT still has none
 * (erp_vat_exemption_missing_refusal()). One check for every driver, asked
 * by the send before any request.
 *
 * The code is resolved as the issue resolves it (erp_vat_line_exemption_code():
 * the line's own, its product's, the store's default), so a code set since
 * the invoice was issued is taken now. It is written onto a line stored
 * without one, as the issue would have written it: the stored line then
 * says what the e-document says, and a driver that reads the lines again at
 * the hand-over to GİB finds it. A refusal writes nothing, so the invoice is
 * sent again once a code is set.
 *
 * @param array $lines  erp_invoice_items rows of the invoice
 * @return array ['lines' => array, 'refusal' => string]
 */
function erp_edoc_invoice_lines_exemption($lines)
{
    $resolved = array();
    $filled = array();

    foreach ((array) $lines as $index => $line) {
        $code = erp_vat_line_exemption_code($line);

        if (($code !== '') && (trim((string) ($line['vat_exemption_code'] ?? '')) === '') && ((int) ($line['id'] ?? 0) > 0)) {
            $filled[(int) $line['id']] = $code;
        }

        $line['vat_exemption_code'] = $code;
        $resolved[$index] = $line;
    }

    $refusal = erp_vat_exemption_missing_refusal($resolved);

    if ($refusal !== '') {
        return array('lines' => $lines, 'refusal' => $refusal);
    }

    foreach ($filled as $id => $code) {
        if (erp_query("UPDATE erp_invoice_items SET vat_exemption_code = '" . escape($code) . "'
                WHERE id = '" . (int) $id . "' AND vat_exemption_code = ''") === false) {
            $error = erp_db_error();

            return array('lines' => $lines, 'refusal' => ($error !== '') ? $error : lang('That could not be saved.'));
        }
    }

    return array('lines' => $resolved, 'refusal' => '');
}

/**
 * Sends an invoice through the active provider and writes the outcome on
 * the row. The operator sees the provider's own message on failure. After a
 * send without an answer it is refused until erp_edoc_invoice_unclear_confirm().
 *
 * @param int $invoice_id
 * @param int $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string,
 *                'unclear' => bool, with a failure: the provider did not say
 *                whether it did the work]
 */
function erp_edoc_invoice_send($invoice_id, $user_id = 0)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'));
    }

    $gate = erp_edoc_invoice_can_send($invoice);

    if (!$gate['ok']) {
        return array('success' => false, 'message' => '', 'error' => $gate['reason']);
    }

    $provider = $gate['provider'];

    if (!erp_edoc_invoice_unclear_confirmed($invoice_id) && erp_edoc_invoice_send_unclear($invoice)) {
        return array('success' => false, 'message' => '', 'error' => erp_edoc_invoice_unclear_text('send', $provider), 'unclear' => true);
    }

    $lines = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "' ORDER BY line_no ASC, id ASC");

    // A line at 0% VAT has to name its exemption code on the e-document, and
    // GİB's schema refuses one without it. Asked here, for every driver,
    // before the row is claimed or the provider is called: a refusal leaves
    // nothing at the provider and the row as it was.
    $exemption = erp_edoc_invoice_lines_exemption($lines);

    if ($exemption['refusal'] !== '') {
        return array('success' => false, 'message' => '', 'error' => $exemption['refusal']);
    }

    // Marked before the call, and only where the row still stands as the
    // gate read it: a second send that passed the gate in the same moment
    // (a double click, a bulk send beside the invoice screen) matches no row
    // here and stops instead of creating a second record at the provider. A
    // later one finds the row "sending" and stops at the gate.
    $claimed = erp_query("UPDATE erp_invoices SET edoc_status = 'sending', edoc_error = '', updated_at = '" . time() . "'
        WHERE " . erp_edoc_invoice_send_claim_where($invoice));

    if (($claimed === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        return array('success' => false, 'message' => '', 'error' => lang('The document has already gone; ask after its status instead of sending it twice.'));
    }

    // The card the account is linked to at the provider, when the link is
    // beyond doubt: the provider then puts the invoice on it instead of
    // looking one up by name and number.
    $party = erp_edoc_invoice_party($invoice);
    $party['provider_code'] = function_exists('erp_edoc_account_link_code')
        ? erp_edoc_account_link_code($provider, (int) $invoice['account_id'], (string) ($party['tax_number'] ?? ''), (string) ($party['country_code'] ?? ''))
        : '';

    $result = erp_edoc_call('send_invoice', array($invoice, $exemption['lines'], array('party' => $party)), $provider);

    if (empty($result['success'])) {
        // A driver that wrote a record and could not take it back names it:
        // the row keeps it, so nothing is created over it and cancelling the
        // invoice takes it back there.
        $kept = trim((string) ($result['external_id'] ?? ''));
        $keep = ($kept !== '')
            ? "edoc_provider = '" . escape($provider) . "', edoc_external_id = '" . escape(mb_substr($kept, 0, 64)) . "',"
            : '';

        erp_query("UPDATE erp_invoices
            SET edoc_status = 'error', " . $keep . " edoc_error = '" . escape(mb_substr((string) $result['error'], 0, 2000)) . "', updated_at = '" . time() . "'
            WHERE id = '" . $invoice_id . "'");

        return array('success' => false, 'message' => '', 'error' => (string) $result['error'], 'unclear' => !empty($result['unclear']));
    }

    // What the driver calls the new state. İşbaşı answers 'created': the
    // record exists there, as a draft, until it is handed to GİB.
    $known = array_keys(erp_edoc_status_labels());
    $created_status = (string) ($result['status'] ?? 'sent');
    $created_status = in_array($created_status, $known, true) ? $created_status : 'sent';

    // A provider that already knows the document's GİB number and ETTN says
    // so in its answer (İşbaşı does), and then nothing has to be asked for.
    $set = array(
        "edoc_provider = '" . escape($provider) . "'",
        "edoc_external_id = '" . escape(mb_substr((string) ($result['external_id'] ?? ''), 0, 64)) . "'",
        "edoc_status = '" . escape($created_status) . "'",
        "edoc_error = ''",
        "edoc_sent_at = '" . time() . "'",
        "updated_at = '" . time() . "'",
    );

    if (trim((string) ($result['gib_uuid'] ?? '')) !== '') {
        $set[] = "gib_uuid = '" . escape(mb_substr(trim((string) $result['gib_uuid']), 0, 36)) . "'";
    }

    if (trim((string) ($result['gib_number'] ?? '')) !== '') {
        $set[] = "gib_number = '" . escape(mb_substr(trim((string) $result['gib_number']), 0, 20)) . "'";
    }

    erp_query("UPDATE erp_invoices SET " . implode(', ', $set) . " WHERE id = '" . $invoice_id . "'");

    if (function_exists('log_activity')) {
        log_activity(pg_log_lang(array('string' => 'erp invoice ({var:1}) was sent to {var:2} as an e-document', 'vars' => array((string) $invoice['full_number'], erp_edoc_info($provider)['label']))),
            (string) ($_SESSION['sessionusername'] ?? ''));
    }

    if (function_exists('erp_event_invoice')) {
        erp_event_invoice($invoice_id, 'erp.invoice.edoc_changed');
    }

    $environment = erp_edoc_environment($provider);
    $message = lang(array('string' => '{var:1} took the invoice (id {var:2}).', 'vars' => array(erp_edoc_info($provider)['label'], (string) ($result['external_id'] ?? ''))));

    // What the driver says beside the outcome: an id it kept for a record
    // the provider no longer held, forgotten before it sent again, say. It
    // goes with a failed hand-over too: the id stays forgotten either way.
    $told = trim((string) ($result['message'] ?? ''));

    if ($told !== '') {
        $message .= ' ' . $told;
    }

    // The second step. A draft the provider is keeping is not a document
    // yet, so unless the store asked to look its drafts over first, the one
    // button finishes the job. A failure here leaves the row at 'created'
    // with the provider's own words on it; the screen then offers the
    // hand-over by itself and no second draft is ever created.
    if ($created_status === 'created') {
        if (!erp_edoc_supports('submit_invoice', $provider)) {
            $message .= ' ' . lang('It stays a draft there until it is handed to GİB.');
        } elseif (!erp_edoc_autosend()) {
            $message .= ' ' . lang('It is a draft there; hand it to GİB when you have looked it over.');
        } else {
            $submitted = erp_edoc_invoice_submit($invoice_id, $user_id);

            if (empty($submitted['success'])) {
                return array(
                    'success' => false,
                    'message' => '',
                    'unclear' => !empty($submitted['unclear']),
                    'error' => lang(array(
                        'string' => '{var:1} saved the invoice as a draft (id {var:2}) but would not hand it to GİB: {var:3}',
                        'vars' => array(erp_edoc_info($provider)['label'], (string) ($result['external_id'] ?? ''), (string) $submitted['error']),
                    )) . (($told !== '') ? ' ' . $told : ''),
                );
            }

            $message .= ' ' . $submitted['message'];
        }
    } else {
        $message .= ' ' . lang('Ask after its status in a minute for the GİB number.');
    }

    return array(
        'success' => true,
        'message' => $message . (!empty($environment['is_test']) ? ' — ' . $environment['label'] : ''),
        'error' => '',
    );
}

/**
 * Whether the hand-over to the tax authority follows the creation on its
 * own. The store decides on the E-Invoice card of the commerce settings; a
 * database that has not run the 4.63 step yet answers yes, because a button
 * that says "send" is expected to finish the job.
 *
 * @return bool
 */
function erp_edoc_autosend()
{
    return !defined('ERP_EDOC_AUTOSEND') || ((int) ERP_EDOC_AUTOSEND === 1);
}

/**
 * Why a draft at the provider may not be handed to GİB, from the row alone,
 * or ''. The screen, the bulk action and the order card ask the same gate
 * the hand-over does. Pure.
 *
 * An invoice cancelled or still a draft here is never made a legal
 * document there: a send that answered after the invoice was cancelled
 * leaves its draft on the cancelled row.
 *
 * @param array $invoice  An erp_invoices row
 * @return string
 */
function erp_edoc_invoice_submit_refusal($invoice)
{
    if ((trim((string) ($invoice['edoc_provider'] ?? '')) === '') || (trim((string) ($invoice['edoc_external_id'] ?? '')) === '')) {
        return lang('The document has not been sent to a provider.');
    }

    if (in_array((string) ($invoice['status'] ?? ''), array('draft', 'cancelled'), true)) {
        return lang('The invoice is not issued or has been cancelled here, so its draft at the provider is not handed to GİB; delete that draft on the provider\'s screen.');
    }

    if (in_array((string) ($invoice['edoc_status'] ?? 'none'), array('sent', 'accepted'), true)) {
        return lang('The document has already gone; ask after its status instead of handing it over twice.');
    }

    return '';
}

/**
 * Hands a document the provider is holding as a draft to the tax authority.
 * This is the step that makes it a legal document; until it runs, the
 * record exists at the provider and nowhere else.
 *
 * It never creates anything: a document that is not a draft any more is
 * refused here rather than sent twice.
 *
 * @param int $invoice_id
 * @param int $user_id
 * @return array ['success' => bool, 'message' => string, 'error' => string,
 *                'unclear' => bool, as erp_edoc_invoice_send()]
 */
function erp_edoc_invoice_submit($invoice_id, $user_id = 0)
{
    // The row says "sent" only once the provider has answered, so a second
    // hand-over in those seconds (a double press, a bulk action or an
    // application beside the screen) would still read a draft and send it
    // too. It is refused at once instead of waiting. The lock goes with the
    // connection: a process that dies holding it leaves nothing behind.
    if (!erp_start_lock('edoc_submit', (int) $invoice_id, 0)) {
        return array('success' => false, 'message' => '', 'error' => lang('This document is being handed to GİB right now by another request. Ask after its status in a moment.'));
    }

    try {
        return erp_edoc_invoice_submit_now((int) $invoice_id, (int) $user_id);
    } finally {
        erp_start_unlock('edoc_submit', (int) $invoice_id);
    }
}

/**
 * erp_edoc_invoice_submit() under its lock. The row is read here, after the
 * lock was taken, so a hand-over that has just ended is seen.
 *
 * @param int $invoice_id
 * @param int $user_id
 * @return array  as erp_edoc_invoice_submit()
 */
function erp_edoc_invoice_submit_now($invoice_id, $user_id = 0)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'));
    }

    $provider = (string) $invoice['edoc_provider'];
    $refusal = erp_edoc_invoice_submit_refusal($invoice);

    if ($refusal !== '') {
        return array('success' => false, 'message' => '', 'error' => $refusal);
    }

    if (!erp_edoc_supports('submit_invoice', $provider)) {
        return array('success' => false, 'message' => '', 'error' => lang(array('string' => 'The {var:1} driver cannot hand a document to GİB yet.', 'vars' => erp_edoc_info($provider)['label'])));
    }

    if (erp_edoc_invoice_hand_over_unclear($invoice) && !erp_edoc_invoice_unclear_confirmed($invoice_id)) {
        return array('success' => false, 'message' => '', 'error' => erp_edoc_invoice_unclear_text('hand_over', $provider), 'unclear' => true);
    }

    // Marked before the call: a process that ends inside it writes nothing
    // more, and the next press then still knows that GİB may have the
    // document. A row that cannot be marked is not handed over.
    if (erp_query("UPDATE erp_invoices SET edoc_error = '" . escape(ERP_EDOC_HAND_OVER_MARK) . "', updated_at = '" . time() . "'
            WHERE id = '" . $invoice_id . "'") === false) {
        return array('success' => false, 'message' => '', 'error' => lang('That could not be saved.'));
    }

    $result = erp_edoc_call('submit_invoice', array($invoice, (string) $invoice['edoc_external_id']), $provider);

    if (empty($result['success'])) {
        $said = (!empty($result['unclear']) ? ERP_EDOC_HAND_OVER_MARK . ' ' : '') . (string) $result['error'];

        erp_query("UPDATE erp_invoices
            SET edoc_error = '" . escape(mb_substr($said, 0, 2000)) . "', updated_at = '" . time() . "'
            WHERE id = '" . $invoice_id . "'");

        return array('success' => false, 'message' => '', 'error' => (string) $result['error'], 'unclear' => !empty($result['unclear']));
    }

    erp_query("UPDATE erp_invoices
        SET edoc_status = 'sent',
            edoc_error = '" . escape(mb_substr((string) ($result['message'] ?? ''), 0, 2000)) . "',
            updated_at = '" . time() . "'
        WHERE id = '" . $invoice_id . "'");

    if (function_exists('log_activity')) {
        log_activity(pg_log_lang(array('string' => 'erp invoice ({var:1}) was handed to GİB through {var:2}', 'vars' => array((string) $invoice['full_number'], erp_edoc_info($provider)['label']))),
            (string) ($_SESSION['sessionusername'] ?? ''));
    }

    if (function_exists('erp_event_invoice')) {
        erp_event_invoice($invoice_id, 'erp.invoice.edoc_changed');
    }

    return array(
        'success' => true,
        'message' => (trim((string) ($result['message'] ?? '')) !== '')
            ? (string) $result['message']
            : lang(array('string' => '{var:1} handed the document to GİB.', 'vars' => erp_edoc_info($provider)['label'])),
        'error' => '',
    );
}

/**
 * What a status question writes besides the status when the driver says the
 * provider no longer holds the record ('gone' => true: it was deleted on the
 * provider's screen, or another company is connected now): the row names
 * nothing there any more, so the invoice can be sent again, the kind is
 * decided again on the next hand-over, and no send time is shown for it.
 * Only an answer that frees the row ('none', or 'error' without an id while
 * a driver's own trace of an unanswered send stays) changes it; an answer
 * with a document's status never does.
 *
 * @param array $result  The driver's poll answer
 * @return string[]  SET fragments, or none
 */
function erp_edoc_invoice_poll_gone_set($result)
{
    if (empty($result['gone']) || !in_array((string) ($result['status'] ?? ''), array('none', 'error'), true)) {
        return array();
    }

    return array("edoc_external_id = ''", "edoc_kind = 'none'", "gib_number = ''", "gib_uuid = ''", "edoc_sent_at = 0");
}

/**
 * Asks the carrying provider where a sent invoice stands and writes what
 * it hears: GİB number, ETTN, status.
 *
 * @param int $invoice_id
 * @return array ['success' => bool, 'message' => string, 'error' => string, 'status' => string]
 */
function erp_edoc_invoice_poll($invoice_id)
{
    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('success' => false, 'message' => '', 'error' => lang('The invoice could not be found.'), 'status' => '');
    }

    $provider = (string) $invoice['edoc_provider'];

    if (($provider === '') || ((string) $invoice['edoc_external_id'] === '')) {
        return array('success' => false, 'message' => '', 'error' => lang('The document has not been sent to a provider.'), 'status' => (string) $invoice['edoc_status']);
    }

    if (!erp_edoc_supports('poll', $provider)) {
        return array('success' => false, 'message' => '', 'error' => lang(array('string' => 'The {var:1} driver cannot ask after a document yet.', 'vars' => erp_edoc_info($provider)['label'])), 'status' => (string) $invoice['edoc_status']);
    }

    $result = erp_edoc_call('poll', array($invoice, (string) $invoice['edoc_external_id']), $provider);

    if (empty($result['success'])) {
        return array('success' => false, 'message' => '', 'error' => (string) $result['error'], 'status' => (string) $invoice['edoc_status']);
    }

    $status = (string) ($result['status'] ?? 'sent');
    $known = array_keys(erp_edoc_status_labels());
    $status = in_array($status, $known, true) ? $status : 'sent';
    $before = (string) $invoice['edoc_status'];

    $set = array(
        "edoc_status = '" . escape($status) . "'",
        "edoc_error = '" . escape(mb_substr((string) ($result['message'] ?? ''), 0, 2000)) . "'",
        "updated_at = '" . time() . "'",
    );

    if (trim((string) ($result['gib_number'] ?? '')) !== '') {
        $set[] = "gib_number = '" . escape(mb_substr(trim((string) $result['gib_number']), 0, 20)) . "'";
    }

    if (trim((string) ($result['gib_uuid'] ?? '')) !== '') {
        $set[] = "gib_uuid = '" . escape(mb_substr(trim((string) $result['gib_uuid']), 0, 36)) . "'";
    }

    // Which document GİB made of it, when the driver can tell: the provider
    // decides from the buyer's registration, so the store only learns it
    // after the fact.
    if (in_array((string) ($result['kind'] ?? ''), array('einvoice', 'earchive'), true)) {
        $set[] = "edoc_kind = '" . escape((string) $result['kind']) . "'";
    }

    $gone = erp_edoc_invoice_poll_gone_set($result);
    $set = array_merge($set, $gone);

    erp_query("UPDATE erp_invoices SET " . implode(', ', $set) . " WHERE id = '" . $invoice_id . "'");

    erp_remainder_follows_edoc($invoice_id, ($status !== $before) || ($gone !== array()));

    // The card the provider put the invoice on, when the account has none yet.
    if (!empty($result['party']) && is_array($result['party']) && function_exists('erp_edoc_account_link_from_invoice')) {
        erp_edoc_account_link_from_invoice($provider, $invoice, $result['party']);
    }

    // A record the provider no longer holds changes the document even when
    // the status stays 'error' (the unsure mark of an unanswered send).
    if ((($status !== $before) || ($gone !== array())) && function_exists('erp_event_invoice')) {
        erp_event_invoice($invoice_id, 'erp.invoice.edoc_changed');
    }

    $labels = erp_edoc_status_labels();
    $message = $labels[$status][0];

    if (trim((string) ($result['gib_number'] ?? '')) !== '') {
        $message .= ' · ' . trim((string) $result['gib_number']);
    }

    if (trim((string) ($result['message'] ?? '')) !== '') {
        $message .= ' — ' . trim((string) $result['message']);
    }

    return array('success' => true, 'message' => $message, 'error' => '', 'status' => $status);
}

/**
 * Asks the active provider whether a tax number is registered at GİB for
 * e-Invoice. Nothing is kept: a number typed on a form that has not been
 * saved yet is asked about this way (the account card's own question,
 * erp_edoc_account_check_taxpayer(), keeps the answer).
 *
 * @param string $tax_number
 * @return array ['success' => bool, 'error' => string, 'number' => string,
 *                'is_einvoice_user' => bool, 'aliases' => string[],
 *                'is_edispatch_user' => bool, 'title' => string, 'message' => string]
 */
function erp_edoc_taxpayer_lookup($tax_number)
{
    $number = preg_replace('/\D/', '', (string) $tax_number);
    $out = array(
        'success' => false, 'error' => '', 'number' => $number,
        'is_einvoice_user' => false, 'aliases' => array(), 'is_edispatch_user' => false,
        'title' => '', 'message' => '',
    );

    if ((strlen($number) !== 10) && (strlen($number) !== 11)) {
        $out['error'] = lang('A VKN has 10 digits and a TCKN 11.');
        return $out;
    }

    // A mistyped number is told here rather than asked: the request costs a
    // read at the provider (İşbaşı counts them) and its "not registered,
    // goes as an e-Archive" would send the number on as a valid buyer. The
    // final consumer number goes on as before.
    if (!erp_edoc_tax_number_valid($number, true)) {
        $out['error'] = lang('The check digits of this number do not match; it is probably mistyped. GİB refuses a document that carries it.');
        return $out;
    }

    $provider = erp_edoc_active();

    if ($provider === '') {
        $out['error'] = lang('No e-document provider is selected on the E-Invoice card of the accounting settings.');
        return $out;
    }

    if (!erp_edoc_supports('check_taxpayer', $provider)) {
        $out['error'] = lang(array('string' => 'The {var:1} driver cannot ask GİB about a tax number yet.', 'vars' => erp_edoc_info($provider)['label']));
        return $out;
    }

    $result = erp_edoc_call('check_taxpayer', array($number), $provider);

    if (empty($result['success'])) {
        $out['error'] = (string) ($result['error'] ?? '');
        return $out;
    }

    $out['success'] = true;
    $out['is_einvoice_user'] = !empty($result['is_einvoice_user']);
    $out['aliases'] = array_values(array_filter(array_map('strval', (array) ($result['aliases'] ?? array())), 'strlen'));
    $out['is_edispatch_user'] = !empty($result['is_edispatch_user']);
    $out['title'] = trim((string) ($result['title'] ?? ''));
    $out['message'] = erp_edoc_taxpayer_message($number, $out);

    return $out;
}

/**
 * Asks the active provider whether a tax number is registered at GİB for
 * e-Invoice, and keeps the answer on the account card.
 *
 * erp_accounts has carried einvoice_user / einvoice_alias / einvoice_aliases
 * / einvoice_checked_at since 4.43 and nothing has ever written to them; this
 * is what fills them. The number asked about is the one on screen, which may
 * not be the one on file yet - then the answer is reported and not stored,
 * because a stored answer has to belong to a stored number. The registered
 * name is handed back for the screen to offer; it is never written here.
 *
 * @param int         $account_id
 * @param string|null $tax_number  The number to ask about; the stored one when null
 * @return array ['success' => bool, 'message' => string, 'error' => string, 'stored' => bool, 'title' => string]
 */
function erp_edoc_account_check_taxpayer($account_id, $tax_number = null)
{
    $account_id = (int) $account_id;
    $account = db_item("SELECT * FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
    $out = array('success' => false, 'message' => '', 'error' => '', 'stored' => false, 'title' => '');

    if (!is_array($account)) {
        $out['error'] = lang('The account could not be found.');
        return $out;
    }

    $stored_number = preg_replace('/\D/', '', (string) $account['tax_number']);
    $lookup = erp_edoc_taxpayer_lookup(($tax_number === null) ? $stored_number : (string) $tax_number);

    if (!$lookup['success']) {
        $out['error'] = $lookup['error'];
        return $out;
    }

    $number = $lookup['number'];
    $aliases = $lookup['aliases'];

    // Only an answer about the number the card actually holds may be kept.
    if ($number === $stored_number) {
        erp_query("UPDATE erp_accounts
            SET einvoice_user = '" . ($lookup['is_einvoice_user'] ? 1 : 0) . "',
                einvoice_alias = '" . escape(mb_substr((string) ($aliases[0] ?? ''), 0, 100)) . "',
                einvoice_aliases = '" . escape(json_encode($aliases, JSON_UNESCAPED_UNICODE)) . "',
                einvoice_checked_at = '" . time() . "',
                updated_at = '" . time() . "'
            WHERE id = '" . $account_id . "'");

        $out['stored'] = true;
    }

    $out['success'] = true;
    $out['title'] = $lookup['title'];
    $out['message'] = $lookup['message']
        . ($out['stored'] ? '' : ' ' . lang('Not kept on the card: the number on the card is a different one. Save the account first.'));

    return $out;
}

/**
 * The provider's copy of a sent document.
 *
 * @param int    $invoice_id
 * @param string $format  'pdf' | 'xml'
 * @return array ['success' => bool, 'content' => string, 'filename' => string, 'mime' => string, 'error' => string]
 */
function erp_edoc_invoice_document($invoice_id, $format = 'pdf')
{
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
    $none = array('success' => false, 'content' => '', 'filename' => '', 'mime' => '', 'error' => '');

    if (!is_array($invoice)) {
        return array_merge($none, array('error' => lang('The invoice could not be found.')));
    }

    $provider = (string) $invoice['edoc_provider'];

    if ($provider === '') {
        return array_merge($none, array('error' => lang('The document has not been sent to a provider.')));
    }

    if (!erp_edoc_supports('fetch_document', $provider)) {
        return array_merge($none, array('error' => lang(array('string' => 'The {var:1} driver does not hand documents back yet.', 'vars' => erp_edoc_info($provider)['label']))));
    }

    return array_merge($none, erp_edoc_call('fetch_document', array($invoice, $format), $provider));
}

/**
 * The headers the provider's copy of a document is sent with.
 *
 * What comes back is the provider's bytes: İşbaşı answers the PDF address
 * with an HTML page of its own, which the browser shows inline. Served as it
 * came, that page ran on the panel's origin with the operator's session and
 * form token. The sandbox gives it an opaque origin; its own scripts (the QR
 * code of the GİB layout) and printing still run. The caller adds nosniff
 * (pg_send_nosniff()), so a mislabelled file is not promoted to a page. Pure.
 *
 * @param string $mime      The type the driver named
 * @param string $filename  A name already reduced to safe characters
 * @param bool   $download
 * @return string[]
 */
function erp_edoc_document_headers($mime, $filename, $download)
{
    $mime = trim((string) $mime);

    return array(
        'Content-Type: ' . (($mime !== '') ? $mime : 'application/octet-stream'),
        'Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . (string) $filename . '"',
        'Content-Security-Policy: sandbox allow-scripts allow-modals',
        'X-Robots-Tag: noindex',
        'Cache-Control: private, no-store',
    );
}

/**
 * One e-document action on many selected invoices. $check answers null for a
 * document the action takes, else why it does not ('' when there is no more
 * to say); such a document is skipped without using a place of the $limit
 * calls, so the documents behind it are reached and a second press goes on
 * where the first one stopped. Pure.
 *
 * @param array    $ids   invoice ids
 * @param int      $limit provider calls a press
 * @param callable $check function ($id): string|null
 * @param callable $call  function ($id): array success, error
 * @return array done, asked (ids called), skipped (reason => ids),
 *               failed (id => error), left (ids)
 */
function erp_edoc_bulk_run(array $ids, $limit, $check, $call)
{
    $out = array('done' => 0, 'asked' => array(), 'skipped' => array(), 'failed' => array(), 'left' => array());

    foreach ($ids as $id) {
        $refusal = $check($id);

        if ($refusal !== null) {
            $out['skipped'][(string) $refusal][] = $id;
            continue;
        }

        if (count($out['asked']) >= (int) $limit) {
            $out['left'][] = $id;
            continue;
        }

        $out['asked'][] = $id;
        $result = $call($id);

        if (!empty($result['success'])) {
            $out['done']++;
        } else {
            $out['failed'][$id] = (string) ($result['error'] ?? '');
        }
    }

    return $out;
}

/**
 * The documents to ask after, those not asked yet in this session first,
 * then the ones asked longest ago: a status question applies to a document
 * every time, so the same first ones would be asked at each press. Pure.
 *
 * @param array $ids
 * @param array $asked id => Unix time
 * @return array ids
 */
function erp_edoc_bulk_poll_order(array $ids, array $asked)
{
    $places = array_flip(array_values($ids));

    usort($ids, function ($a, $b) use ($asked, $places) {
        $times = (int) ($asked[$a] ?? 0) - (int) ($asked[$b] ?? 0);

        return ($times !== 0) ? $times : ($places[$a] - $places[$b]);
    });

    return $ids;
}
