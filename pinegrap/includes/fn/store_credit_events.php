<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Store credit webhook events: credit.issued, credit.used and credit.expired,
 * announced through pg_announce() by the writers of includes/fn/store_credit.php,
 * the order completion's redemption and the expiry pass, and credit.expiring,
 * which starts flows alone. The card's code is
 * never in a payload: it can still pay at a checkout.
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
 * The payload of a store credit event (pure): the card, its account and that
 * account's customer record, money in minor units, moments in ISO-8601 UTC,
 * and what the event adds (order_id, order_number and amount_used, expired_amount). The
 * values a store credit mail fills ride along as single values: source (the
 * kind's name) and name (the customer's, '' when unknown). The flows read the
 * name as it is; an application without customers:read is sent it empty
 * (api_webhook_event_field_scopes()).
 *
 * @param array $card   gift_cards row: id, user_id, kind, reason, amount,
 *                      balance, expires_at, and customer_id (user.user_contact);
 *                      first_name, last_name (the account's contact) if read
 * @param array $extra  event fields laid over the card's
 * @return array
 */
function pg_credit_event_data(array $card, array $extra = array())
{
    $expires = (int) ($card['expires_at'] ?? 0);
    $customer = (int) ($card['customer_id'] ?? 0);

    $data = array(
        'id'          => (int) ($card['id'] ?? 0),
        'account_id'  => (int) ($card['user_id'] ?? 0),
        'customer_id' => ($customer > 0) ? $customer : null,
        'kind'        => (string) ($card['kind'] ?? ''),
        'reason'      => (string) ($card['reason'] ?? ''),
        'amount'      => (int) ($card['amount'] ?? 0),
        'balance'     => (int) ($card['balance'] ?? 0),
        'expires_at'  => ($expires > 0) ? gmdate('Y-m-d\TH:i:s\Z', $expires) : null,
        'source'      => (string) ((function_exists('pg_credit_kinds') ? pg_credit_kinds() : array())[(string) ($card['kind'] ?? '')] ?? ''),
        'name'        => pg_person_name($card['first_name'] ?? '', $card['last_name'] ?? ''),
    );

    foreach ($extra as $name => $value) {
        // A number people know an order by is a text, as in every event.
        $data[$name] = (is_int($value) || ($name === 'order_number') || !is_numeric($value)) ? $value : (int) $value;
    }

    return $data;
}

/**
 * A card bound to a customer as its events tell it, null for a gone one and
 * for a plain gift card (user_id 0), which is not store credit.
 *
 * @param int $card_id
 * @return array|null  pg_credit_event_data()'s row
 */
function pg_credit_event_card($card_id)
{
    $card = db_item(
        "SELECT gift_cards.id, gift_cards.user_id, gift_cards.kind, gift_cards.reason, gift_cards.amount,
            gift_cards.balance, gift_cards.expires_at, COALESCE(user.user_contact, 0) AS customer_id,
            contacts.first_name, contacts.last_name
        FROM gift_cards
        LEFT JOIN user ON user.user_id = gift_cards.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE gift_cards.id = '" . (int) $card_id . "'");

    return (is_array($card) && ((int) $card['user_id'] > 0)) ? $card : null;
}

/**
 * Announce a store credit event for a card bound to a customer.
 *
 * @param string $event  credit.issued | credit.used | credit.expired
 * @param int    $card_id
 * @param array  $extra  see pg_credit_event_data()
 */
function pg_credit_announce($event, $card_id, array $extra = array())
{
    if (((int) $card_id <= 0) || !function_exists('pg_announce') || !pg_credit_ready()) {
        return;
    }

    $card = pg_credit_event_card($card_id);

    if ($card === null) {
        return;
    }

    pg_announce((string) $event, pg_credit_event_data($card, $extra));
}

/**
 * Tells the flows that a card is about to end (credit.expiring), with the
 * values of credit.issued. The key is the card and its end: one whose end
 * was moved on is told again before the new one.
 *
 * @param int $card_id
 * @return void
 */
function pg_credit_expiring_announce($card_id)
{
    $card = pg_credit_event_card($card_id);

    if ($card !== null) {
        pg_event_record('credit.expiring', pg_credit_event_data($card) + array('_key' => (int) $card['id'] . ':' . (int) $card['expires_at']));
    }
}
