<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What is said when the VAT id of a reverse-charge subscription is no longer
 * confirmed and its first order names another person than the customer's
 * card, without a company: a number on the card or in the account's profile
 * changes nothing there (pg_subscription_vat_card_number()), so no sentence
 * may name it as the way on without VAT. Loaded by whoever reads it, not by
 * functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Not a page: reached only through a loader.
if (!defined('PG_FUNCTIONS_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * The columns and the joins of who a subscription's first order (o) names,
 * and of the number and the name on the account's contact (account_) and on
 * the order's (contact_).
 *
 * @return array columns, joins
 */
function pg_subscription_vat_cards_sql()
{
    return array(
        'columns' => "o.billing_first_name, o.billing_last_name, o.billing_company,
            uc.id AS account_card, uc.tax_number AS account_tax_number, uc.first_name AS account_first_name, uc.last_name AS account_last_name,
            oc.id AS contact_card, oc.tax_number AS contact_tax_number, oc.first_name AS contact_first_name, oc.last_name AS contact_last_name",
        'joins' => "LEFT JOIN user AS u ON (u.user_id = s.user_id) AND (s.user_id > 0)
        LEFT JOIN contacts AS uc ON (uc.id = u.user_contact) AND (u.user_contact > 0)
        LEFT JOIN contacts AS oc ON (oc.id = o.contact_id) AND (o.contact_id > 0)" . pg_contact_since_sql('orders', null, 'o'),
    );
}

/**
 * Which numbers of the customer a subscription does not go by, because its
 * order names another person (pg_order_tax_names_other()). Pure.
 *
 * @param array $row the columns of pg_subscription_vat_cards_sql()
 * @return array profile (the one in the account's profile; the order's card
 *               for an account without one), cards (none of the cards')
 */
function pg_subscription_vat_idle_numbers(array $row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

    $others = array();

    foreach (array('account_', 'contact_') as $card) {
        if ((int) ($row[$card . 'card'] ?? 0) > 0) {
            $others[] = pg_order_tax_names_other($row, array('first_name' => $row[$card . 'first_name'] ?? '', 'last_name' => $row[$card . 'last_name'] ?? ''));
        }
    }

    return array('profile' => $others && $others[0], 'cards' => $others && !in_array(false, $others, true));
}

/**
 * pg_subscription_vat_idle_numbers() of subscriptions, in one query.
 *
 * @param int[] $ids
 * @return array id => profile, cards
 */
function pg_subscription_vat_idle_read(array $ids)
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids) {
        return array();
    }

    $cards = pg_subscription_vat_cards_sql();
    $idle = array();

    foreach ((array) db_items("SELECT s.id, " . $cards['columns'] . "
        FROM subscriptions AS s
        INNER JOIN orders AS o ON o.id = s.order_id
        " . $cards['joins'] . "
        WHERE s.id IN (" . implode(', ', $ids) . ")") as $row) {
        $idle[(int) $row['id']] = pg_subscription_vat_idle_numbers($row);
    }

    return $idle;
}

/**
 * pg_subscription_notice_reason_text() for a subscription: an ended VAT id
 * whose subscription does not go by the number in the profile is told
 * without a way on without VAT.
 *
 * @param array  $row    id, vat_id; vat_profile_idle when it is read already
 * @param string $reason pg_subscription_notice_parts()
 * @return string plain text, '' for no reason to name
 */
function pg_subscription_notice_reason_of($row, $reason)
{
    $vat_id = (string) ($row['vat_id'] ?? '');

    if ((string) $reason === 'vat_ended') {
        $id = (int) ($row['id'] ?? 0);

        if ($row['vat_profile_idle'] ?? (pg_subscription_vat_idle_read(array($id))[$id]['profile'] ?? false)) {
            return lang(array(
                'string' => 'The EU VAT service (VIES) no longer confirms the VAT id {var:1}, so VAT is charged from that date on. If you have any questions, please write to us.',
                'vars'   => array($vat_id),
            ));
        }
    }

    return pg_subscription_notice_reason_text($reason, $vat_id);
}

/**
 * What the shop can do when the tax of such a subscription came with its
 * ended VAT id. Pure but for the words.
 *
 * @param string $correct the label of the first order's link to its tax
 *                        number, '' while it is closed
 * @return string plain text
 */
function pg_subscription_vat_ways_text($correct)
{
    return lang('The order names another person than the contact card, so a number on the card or in the account\'s profile does not count.')
        . ' ' . lang('The tax ends by itself once VIES confirms the VAT id again.')
        . (($correct === '') ? '' : ' ' . lang(array(
            'string' => 'Until a document is issued from the first order, a valid VAT id can also be entered there with "{var:1}".',
            'vars'   => array($correct),
        )))
        . ' ' . lang('Otherwise, cancel this subscription and sell a new one.');
}

/**
 * pg_subscription_vat_ways_text() of a subscription, for its "Tax" row.
 *
 * @param array $row the subscriptions row (id, order_id)
 * @return string plain text, '' while its VAT id holds or a card's number counts
 */
function pg_subscription_vat_ways_of($row)
{
    $id = (int) $row['id'];
    $state = pg_subscription_vat_parts(pg_subscription_vat_last($id));

    if (($state === null) || ($state['status'] !== 'ended') || empty(pg_subscription_vat_idle_read(array($id))[$id]['cards'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');

    $order = pg_order_tax_ready()
        ? db_item("SELECT id, status, tax_number, parasut_invoice_id, parasut_shipment_id FROM orders WHERE id = '" . (int) $row['order_id'] . "'")
        : null;
    $correct = '';

    if ($order && (pg_order_tax_edit_refusal((string) $order['status'], pg_order_tax_edit_document($order)) === '')) {
        $correct = (trim((string) $order['tax_number']) === '') ? lang('Add a tax number') : lang('Correct the tax number');
    }

    return pg_subscription_vat_ways_text($correct);
}
