<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The gift cards of an open order for a checkout that has no page of its own:
 * their balances as they are now, and the cards that can not pay any more
 * taken off. submit_order() does the same between its button and the payment.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * What an order's applied cards need: the rows to take off with why (''
 * for one nobody has to be told of), and the balances that changed. A Givex
 * card's balance is kept by its service and is left as it is. Pure.
 *
 * @param array  $applied  applied_gift_cards rows: id, gift_card_id, code, old_balance, givex
 * @param array  $cards    the gift_cards rows: id, balance, expiration_date, user_id
 * @param int    $customer pg_credit_checkout_user()
 * @param string $today    Y-m-d
 * @return array remove: row id => 'gone', 'expired', 'empty' or ''; refresh: row id => balance
 */
function pg_order_gift_cards_plan(array $applied, array $cards, $customer, $today)
{
    $plan = array('remove' => array(), 'refresh' => array());
    $by_id = array();

    foreach ($cards as $card) {
        $by_id[(int) $card['id']] = $card;
    }

    // A card counts once, however often it was applied.
    foreach (pg_gift_card_applied_repeats($applied) as $key) {
        $plan['remove'][(int) $applied[$key]['id']] = '';
        unset($applied[$key]);
    }

    foreach ($applied as $row) {
        if ((int) $row['givex'] !== 0) {
            continue;
        }

        $id = (int) $row['id'];
        $card = $by_id[(int) $row['gift_card_id']] ?? null;

        // A customer's store credit is no card at all to anybody else.
        if (($card === null) || !pg_credit_card_usable_by($card['user_id'], $customer)) {
            $plan['remove'][$id] = 'gone';
        } elseif (!in_array((string) $card['expiration_date'], array('', '0000-00-00'), true) && ((string) $card['expiration_date'] < $today)) {
            $plan['remove'][$id] = 'expired';
        } elseif ((int) $card['balance'] <= 0) {
            $plan['remove'][$id] = 'empty';
        } elseif ((int) $card['balance'] !== (int) $row['old_balance']) {
            $plan['refresh'][$id] = (int) $card['balance'];
        }
    }

    return $plan;
}

/**
 * The rows of an order's applied cards.
 *
 * @param int $order_id
 * @return array
 */
function pg_order_gift_cards_applied($order_id)
{
    $rows = db_items("SELECT id, gift_card_id, code, old_balance, givex FROM applied_gift_cards WHERE order_id = '" . (int) $order_id . "' ORDER BY id");

    return is_array($rows) ? $rows : array();
}

/**
 * Brings an open order's applied gift cards up to date, before its total is
 * read: balances spent elsewhere since, cards deleted, expired or empty, and
 * all of them where the shop takes none any more or the order's exchange rate
 * is not known.
 *
 * @param int $order_id
 * @return array sentences for the shopper, HTML
 */
function pg_order_gift_cards_refresh($order_id)
{
    return pg_db_not_keeping(function () use ($order_id) {
        $order_id = (int) $order_id;
        $applied = ($order_id > 0) ? pg_order_gift_cards_applied($order_id) : array();

        if (!$applied) {
            return array();
        }

        if (ECOMMERCE_GIFT_CARD != true) {
            db_q("DELETE FROM applied_gift_cards WHERE order_id = ?", array($order_id));

            return array();
        }

        if (pg_order_card_rate_for($order_id) === null) {
            db_q("DELETE FROM applied_gift_cards WHERE order_id = ?", array($order_id));

            return array(lang('Gift cards and store credit cannot pay this order, because the exchange rate of its currency is not known. They have been removed from your order.'));
        }

        $cards = db_items("SELECT id, balance, expiration_date" . pg_credit_owner_select_sql() . "
            FROM gift_cards
            WHERE id IN (" . implode(',', array_map('intval', array_column($applied, 'gift_card_id'))) . ")");

        $plan = pg_order_gift_cards_plan($applied, (array) $cards, pg_credit_checkout_user(), date('Y-m-d'));
        $codes = array_column($applied, 'code', 'id');
        $told = array();

        foreach ($plan['refresh'] as $id => $balance) {
            db_q("UPDATE applied_gift_cards SET old_balance = ? WHERE id = ?", array($balance, $id));
        }

        foreach ($plan['remove'] as $id => $why) {
            db_q("DELETE FROM applied_gift_cards WHERE id = ?", array($id));
            $code = array(h(protect_gift_card_code($codes[$id])));

            if ($why === 'gone') {
                $told[] = lang(array('string' => 'Sorry, we could not find a gift card for that code ({var:1}).  Therefore, the gift card has been removed from your order. You may try using a different gift card.', 'vars' => $code));
            } elseif ($why === 'expired') {
                $told[] = lang(array('string' => 'Sorry, we cannot accept the gift card ({var:1}) because it has expired. Therefore, the gift card has been removed from your order. You may try using a different gift card.', 'vars' => $code));
            } elseif ($why === 'empty') {
                $told[] = lang(array('string' => 'Sorry, we cannot accept the gift card ({var:1}) because there is no remaining balance. Therefore, the gift card has been removed from your order. You may try using a different gift card.', 'vars' => $code));
            }
        }

        return $told;
    });
}
