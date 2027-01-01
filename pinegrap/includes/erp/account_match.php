<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the account that already holds a buyer's tax number.
 *
 * A firm often buys through more than one person. The contacts are several,
 * the firm's customer account is one: where staff pick the customer of a sale
 * (Create Order, POST /orders), a contact with no account of its own is sold
 * to the account that holds the tax number of its card. Nothing is linked:
 * the order keeps its contact and names the account (orders.erp_account_id),
 * which the invoice, the delivery note and the receipt read first.
 *
 * A web order is never matched, since a visitor may type another firm's
 * number. Its documents card and the account's screen only point out that two
 * active accounts carry one number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

/**
 * The tax number a sale to a contact goes by. The one place the number is
 * read for the account a sale is billed to and for the notes on two accounts
 * of one number: the order's own, else the contact card's (pg_order_tax()).
 *
 * @param int        $contact_id
 * @param array|null $order  The orders row, when the sale is one already
 * @return string  as stored, '' for none
 */
function erp_sale_tax_number($contact_id, $order = null)
{
    return pg_order_tax(is_array($order) ? $order : 0, (int) $contact_id)['tax_number'];
}

/**
 * The active accounts that hold a tax number, compared as the other doors
 * compare it (erp_account_by_tax_number(): letters and digits only, upper
 * case). No number and the final consumer's 11111111111 name nobody.
 *
 * @param string $number
 * @param int    $exclude_id  An account to leave out, 0 for none
 * @return array  erp_accounts rows: id, title, kind, status, tax_number, payment_days
 */
function erp_accounts_of_tax_number($number, $exclude_id = 0)
{
    $key = erp_edoc_account_norm('tax_number', $number);

    if ($key === '') {
        return array();
    }

    $rows = db_items("SELECT id, title, kind, status, tax_number, payment_days FROM erp_accounts
        WHERE " . erp_account_tax_key_sql('tax_number') . " = '" . escape($key) . "'
          AND status = 'active' AND id <> '" . (int) $exclude_id . "'
        ORDER BY id ASC");

    return array_values(array_filter((array) $rows, function ($row) use ($key) {
        return erp_edoc_account_norm('tax_number', $row['tax_number']) === $key;
    }));
}

/**
 * The one account a sale is billed to among those of a tax number: the
 * customer account when there is exactly one. The account walk-in sales go to
 * is nobody's firm, and between two accounts nothing says which. Pure.
 *
 * @param array $accounts   erp_accounts_of_tax_number()
 * @param int   $walkin_id  the walk-in account, 0 for none
 * @return array|null
 */
function erp_account_match_pick($accounts, $walkin_id)
{
    $buyers = array_values(array_filter((array) $accounts, function ($account) use ($walkin_id) {
        return ((int) $account['id'] !== (int) $walkin_id)
            && ((string) $account['status'] === 'active')
            && in_array((string) $account['kind'], array('customer', 'both'), true);
    }));

    return (count($buyers) === 1) ? $buyers[0] : null;
}

/**
 * The account a sale staff make to a contact with no account of its own goes
 * to, null when the sale opens one.
 *
 * @param int $contact_id
 * @return array|null  erp_accounts row, as erp_accounts_of_tax_number() reads it
 */
function erp_account_match_for_contact($contact_id)
{
    return erp_account_match_pick(
        erp_accounts_of_tax_number(erp_sale_tax_number($contact_id)),
        defined('ERP_WALKIN_ACCOUNT_ID') ? (int) ERP_WALKIN_ACCOUNT_ID : 0
    );
}

/**
 * What the documents card of a web order says when the buyer's own account
 * shares its tax number with another active account, or would once the
 * invoice opens it. A counter sale says nothing here: staff were shown the
 * account while they sold.
 *
 * @param array      $order    orders row: id, contact_id, erp_account_id
 * @param array|null $invoice  the order's invoice, null for none
 * @return array|null  text (plain), links (label, url), null for nothing to say
 */
function erp_order_shared_number_note($order, $invoice)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);

    if ($contact_id <= 0) {
        return null;
    }

    $account_id = is_array($invoice) ? (int) $invoice['account_id'] : erp_order_invoice_account_id($order);
    $title = '';

    if ($account_id > 0) {
        $account = db_item("SELECT title, tax_number, contact_id FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

        // Billed to an account that is not the buyer's own: someone chose it.
        if (!is_array($account) || ((int) $account['contact_id'] !== $contact_id)) {
            return null;
        }

        $title = (string) $account['title'];
        $number = (string) $account['tax_number'];
    } else {
        // The account the invoice opens is the customer's own, with the card's
        // number also where the order names another person and goes by none.
        $number = pg_order_tax_pair(pg_order_tax_own($order), pg_order_tax_card((int) $order['id'], $contact_id))['tax_number'];
    }

    $others = erp_accounts_of_tax_number($number, $account_id);

    if (empty($others)
        || (pg_schema_has('orders', 'type') && ((string) db_value("SELECT type FROM orders WHERE id = '" . (int) $order['id'] . "' LIMIT 1") === 'local'))) {
        return null;
    }

    return erp_shared_number_note($others, $title);
}

/**
 * The words and the links of erp_order_shared_number_note(). Pure but for
 * lang().
 *
 * @param array  $others  the other accounts of the number, one at least
 * @param string $title   the account the order is billed to, '' before it is opened
 * @return array  text (plain), links (label, url)
 */
function erp_shared_number_note($others, $title)
{
    $names = implode(', ', array_column($others, 'title'));
    $links = array();

    foreach (array_slice($others, 0, 3) as $other) {
        // A button never wraps its label.
        $links[] = array(
            'label' => mb_strimwidth((string) $other['title'], 0, 28, '…', 'UTF-8'),
            'url' => 'edit_erp_account.php?id=' . (int) $other['id'],
        );
    }

    return array(
        'text' => ($title !== '')
            ? lang(array('string' => 'The order is billed to {var:1}, and another active account has the same tax number: {var:2}. The two stay apart; nothing is merged by itself.', 'vars' => array($title, $names)))
            : lang(array('string' => 'An active account already has this buyer\'s tax number: {var:1}. The invoice opens another account for the buyer; nothing is merged by itself.', 'vars' => array($names))),
        'links' => $links,
    );
}

/**
 * The line on an account's screen that names the other active accounts of its
 * tax number, each a link; '' when there is none or the account is not active.
 *
 * @param array $account  erp_accounts row
 * @return string HTML
 */
function erp_account_shared_number_html($account)
{
    $others = ((string) $account['status'] === 'active')
        ? erp_accounts_of_tax_number((string) $account['tax_number'], (int) $account['id'])
        : array();

    if (empty($others)) {
        return '';
    }

    $links = array();

    foreach ($others as $other) {
        $links[] = '<a href="edit_erp_account.php?id=' . (int) $other['id'] . '" class="alert-link">' . h($other['title']) . '</a>';
    }

    return '<div class="alert theme-info text-break my-7" id="erp_shared_number">'
        . h(lang('Another active account has the same tax number:')) . ' ' . implode(', ', $links) . '. '
        . h(lang('The two stay apart; nothing is merged by itself.')) . '</div>';
}
