<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the records connected to an account: the contact behind it, the
 * users that sign in as that contact and the contact's other accounts. The
 * account form and the side drawer draw them from here, on the read and in
 * the look every other screen of a person uses (includes/fn/person_records.php).
 *
 * How much of the contact a viewer reads is erp_contact_search_scope()'s
 * answer: a linked contact in full, one not linked yet by its name and
 * company alone for a viewer who may not open it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_records.php');

/**
 * The records behind an account, as the viewer may read them. The contact is
 * named by the caller and not read from the account: a form carries one that
 * was picked and is not saved yet.
 *
 * @param int        $account_id  0 on the create screen
 * @param int        $contact_id
 * @param array|null $user  validate_user() row, or null for the viewer
 * @return array|null  records (pg_person_records()), linked (the account is
 *                     saved with this contact), lines (what else is read of
 *                     the contact), orders (their count, null when not read);
 *                     null without a contact, for a deleted one, and when the
 *                     viewer may not read it
 */
function erp_connected_records($account_id, $contact_id, $user = null)
{
    $account_id = (int) $account_id;
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return null;
    }

    if ($user === null) {
        $user = validate_user();
    }

    $scope = erp_contact_search_scope($user, $contact_id);

    if ($scope === 'none') {
        return null;
    }

    // Read from the account when it is the contact's: it is then among the
    // rows as the open one, however many accounts the contact has.
    $linked = ($account_id > 0) && (pg_person_contact_id('erp_account', $account_id) === $contact_id);
    $rows = $linked ? pg_person_rows('erp_account', $account_id) : pg_person_rows('contact', $contact_id);

    if (!is_array($rows) || !is_array($rows['contact'])) {
        return null;
    }

    if (!$linked) {
        $rows['accounts'] = array();
        $rows['more_accounts'] = false;
    }

    if ($scope !== 'all') {
        $rows['users'] = array();
        $rows['more_users'] = false;
    }

    $records = pg_person_records('erp_account', $account_id, array('linked_contact' => $scope) + pg_person_viewer($user), $rows);
    $company = $records['contact']['company'];
    $lines = (($company !== '') && ($company !== $records['contact']['name'])) ? array($company) : array();
    $orders = null;

    if ($scope === 'all') {
        $contact = db_item("SELECT business_phone, mobile_phone, business_city, business_state, business_country FROM contacts WHERE id = '" . $contact_id . "'");
        $phone = trim((string) $contact['business_phone']);
        $place = erp_address_from_checkout((string) $contact['business_city'], (string) $contact['business_state'], (string) $contact['business_country']);

        $lines[] = ($phone !== '') ? $phone : trim((string) $contact['mobile_phone']);
        $lines[] = pg_address_order_differs(array('country' => erp_account_country((string) $contact['business_country'])) + $place)
            ? erp_address_locality($place, (string) $contact['business_country'], false)
            : trim(implode(' ', array_filter(array($place['district'], $place['city'], $place['state']), 'strlen')));

        if (defined('ECOMMERCE') && ECOMMERCE) {
            $orders = (int) db_value("SELECT COUNT(*) FROM orders WHERE contact_id = '" . $contact_id . "' AND status <> 'incomplete'");
        }
    }

    return array('records' => $records, 'linked' => $linked, 'lines' => array_values(array_filter($lines, 'strlen')), 'orders' => $orders);
}

/**
 * The connected records without a card around them, for the form's card and
 * the drawer's section. A link is drawn only when its screen admits the
 * viewer; the text stands without it.
 *
 * @param array|null $found  erp_connected_records()
 * @return string  HTML, '' for none
 */
function erp_connected_records_html($found)
{
    if (!is_array($found)) {
        return '';
    }

    $records = $found['records'];
    $contact = $records['contact'];
    $lines = $found['lines'];
    $more = '';

    if ($found['orders'] !== null) {
        $label = lang(array('string' => '{var:1} order(s)', 'vars' => $found['orders']));

        if ($contact['url'] !== '') {
            $more .= '<a class="pg-button pg-button-ghost pg-button-sm" href="view_orders_for_contact.php?id=' . (int) $contact['id'] . '"><i class="bi bi-bag" aria-hidden="true"></i><span>' . h($label) . '</span></a>';
        } else {
            $lines[] = $label;
        }
    }

    $output = pg_person_rows_html(array_merge(array($contact), $records['users']), array('contact_lines' => $lines))
        . (!empty($records['more_users']) ? pg_person_more_html() : '');
    $more .= pg_person_ledger_html($records, false);

    if ($more !== '') {
        $output .= '<div class="d-flex flex-wrap align-items-center gap-3">' . $more . '</div>';
    }

    if (!$found['linked']) {
        $output .= '<div class="small fg-emphasis-warning"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(lang('Linked when the account is saved.')) . '</div>';
    }

    return '<div class="d-flex flex-column gap-3">' . $output . '</div>';
}
