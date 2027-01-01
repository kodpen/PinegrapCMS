<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an order that names another person than its customer's card: its
 * invoice would go to the customer's own account, so the store does not issue
 * it on its own, and the order's documents card says why. Loaded by its
 * callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');

/**
 * Whether an order without a company names another person than a contact
 * card. Who is another person is the billing step's own rule
 * (pg_order_billing_from_contact()): such an order takes no company from the
 * card, so one is held out to it. Pure.
 *
 * @param array $order   billing_first_name, billing_last_name, billing_company
 * @param array $contact first_name, last_name
 * @return bool
 */
function erp_order_names_other(array $order, array $contact)
{
    if (trim((string) ($order['billing_company'] ?? '')) !== '') {
        return false;
    }

    $takes = pg_order_billing_from_contact(
        array('billing_first_name' => $order['billing_first_name'] ?? '', 'billing_last_name' => $order['billing_last_name'] ?? ''),
        array('first_name' => $contact['first_name'] ?? '', 'last_name' => $contact['last_name'] ?? '', 'company' => 'x')
    );

    return !isset($takes['billing_company']);
}

/**
 * An order that names another person than its customer's card while its
 * invoice would go to the customer's own account, the one there is or the one
 * the invoice would open. An order bound to another account
 * (orders.erp_account_id) is billed as somebody chose, and one that no
 * account can be told for is refused for that.
 *
 * @param array $order  orders row: erp_account_id, contact_id, order_date and the billing_* names
 * @return array  empty when nothing waits; otherwise contact_id, order_name,
 *                customer_name, account_id (0 before it is opened), account_title
 */
function erp_order_other_person($order)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);

    // A number somebody else had when the order was placed: today's card is
    // not the card of the order's customer.
    if (($contact_id <= 0) || !pg_contact_since_holds($contact_id, (int) ($order['order_date'] ?? 0))) {
        return array();
    }

    $contact = db_item("SELECT first_name, last_name, business_country FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1");

    if (!is_array($contact) || !erp_order_names_other($order, $contact)) {
        return array();
    }

    $account_id = erp_order_invoice_account_id($order);
    $title = '';

    if ($account_id > 0) {
        $account = db_item("SELECT title, contact_id FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

        if (!is_array($account) || ((int) $account['contact_id'] !== $contact_id)) {
            return array();
        }

        $title = trim((string) $account['title']);
    } elseif (pg_contact_account_of_order($order)['state'] === 'undecided') {
        return array();
    }

    return array(
        'contact_id' => $contact_id,
        'order_name' => pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? ''),
        'customer_name' => pg_person_name($contact['first_name'], $contact['last_name'], $contact['business_country']),
        'account_id' => $account_id,
        'account_title' => $title,
    );
}

/**
 * What the order screen says of it: the name on the order and the account.
 * For the order screen only: the log and the bell, which are kept and pushed
 * to phones, take the sentence of the key other_person, which names nobody.
 * Values go in raw; the screen escapes the text.
 *
 * @param array $other      erp_order_other_person()
 * @param bool  $automatic  The store issues invoices on its own (ERP_AUTO_INVOICE_ON)
 * @return string
 */
function erp_order_other_person_text($other, $automatic = false)
{
    $text = ((int) $other['account_id'] > 0)
        ? lang(array('string' => 'The order names {var:1}, who is not the person on the customer\'s contact card. Issued now, the invoice goes to the customer\'s own account, {var:2}.', 'vars' => array($other['order_name'], $other['account_title'])))
        : lang(array('string' => 'The order names {var:1}, who is not the person on the customer\'s contact card. Issued now, the invoice opens an account for the customer, {var:2}, and goes there.', 'vars' => array($other['order_name'], $other['customer_name'])));

    if ($automatic) {
        $text .= ' ' . lang('The store does not issue it on its own: check who it is for, then issue it here.');
    }

    return $text;
}

/**
 * The invoice step with a warning. A step that warns of something else
 * already, or is blocked, keeps its own reason and has this one as a line.
 * 'told' is the warning without a name or a value, for an answer others may
 * read (ws_change_order_now()). Pure but for lang().
 *
 * @param array  $step
 * @param string $text  What the order screen says, with the values
 * @param string $key   The key of its sentence without them (erp_notice_key())
 * @return array
 */
function erp_order_step_warned($step, $text, $key)
{
    if (($step['action'] === 'invoice') && empty($step['warn'])) {
        $step['warn'] = true;
        $step['reason'] = $text;
        $step['told'] = erp_notice_text(erp_notice_key($key));
    } else {
        $step['facts'][] = array('text' => $text);
    }

    return $step;
}

/**
 * The invoice step of the documents card with that warning. The step stays
 * offered: issuing by hand is the operator's call. Pure but for lang().
 *
 * @param array $step       The invoice step of erp_order_flow_state()
 * @param array $other      erp_order_other_person()
 * @param bool  $automatic  The store issues invoices on its own
 * @param bool  $contact    The viewer may open the customer's contact card
 * @return array
 */
function erp_order_other_person_step($step, $other, $automatic, $contact)
{
    if (empty($other)) {
        return $step;
    }

    $text = erp_order_other_person_text($other, $automatic);

    $step = erp_order_step_warned($step, $text, 'other_person');
    $links = array();

    if ((int) $other['account_id'] > 0) {
        $links[] = array('label' => lang('Edit the account'), 'url' => 'edit_erp_account.php?id=' . (int) $other['account_id']);
    }

    if ($contact) {
        $links[] = array('label' => lang('Edit Contact'), 'url' => 'edit_contact.php?id=' . (int) $other['contact_id']);
    }

    foreach ($links as $link) {
        if (!in_array($link['url'], array_column($step['links'], 'url'), true)) {
            $step['links'][] = $link;
        }
    }

    return $step;
}
