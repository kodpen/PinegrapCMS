<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order cancelled before the site's update to 2026.11.0. That release's
 * cancellation ended the order's gift cards and took nothing else back: no
 * folder access and no membership days. So a restore has neither to give
 * again. The note it wrote on a card does not say the card's earlier last day,
 * so the card stays ended until somebody sets one.
 *
 * Loaded by includes/fn/order_restore_said.php, which every restore loads,
 * not by functions.php.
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
 * Whether an order was cancelled before the update. An early test version of
 * 2026.11.0 took access back before it kept the time of the update, so the
 * first row of the audit trail, which began with that version, is asked too.
 * Pure.
 *
 * @param mixed $cancelled_at orders.cancelled_at; 0 or null for an order the
 *                            older release cancelled with its full refund,
 *                            which wrote no time
 * @param mixed $since        the config_text row session_install_since, the
 *                            time of the update or of the installation
 * @param mixed $trail        when the first row of the audit trail was
 *                            written, 0 for an empty trail
 * @return bool false where the time of the update is not kept
 */
function pg_order_cancelled_before_is($cancelled_at, $since, $trail)
{
    return ((int) $since > 0) && ((int) $cancelled_at < (int) $since)
        && (((int) $trail === 0) || ((int) $cancelled_at < (int) $trail));
}

/**
 * pg_order_cancelled_before_is() for a cancelled order.
 *
 * @param mixed $cancelled_at orders.cancelled_at
 * @return bool
 */
function pg_order_cancelled_before($cancelled_at)
{
    $since = (int) pg_config_text('session_install_since');

    // The trail is asked only for an order the time alone calls old.
    return pg_order_cancelled_before_is($cancelled_at, $since, 0)
        && pg_order_cancelled_before_is($cancelled_at, $since,
            pg_schema_has('audit_log') ? db_value("SELECT created_at FROM audit_log ORDER BY id LIMIT 1") : 0);
}

/**
 * What the restore of a cancelled order has to know of a cancellation made
 * before the update.
 *
 * @param int $order_id
 * @return array old (the order was cancelled before the update), access (it
 *               sold folder access or membership days, which its buyer kept),
 *               cards (its gift cards with money on them that stay ended)
 */
function pg_order_cancelled_before_read($order_id)
{
    $order = db_item("SELECT id, user_id, cancelled_at FROM orders WHERE id = '" . (int) $order_id . "' AND status = 'cancelled'");

    if (!is_array($order) || !pg_order_cancelled_before($order['cancelled_at'])) {
        return array('old' => false, 'access' => false, 'cards' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

    $folders = (pg_order_rights_user_id($order) > 0)
        ? array_filter(pg_order_folder_access_lines($order['id']), function ($line) {
            return ((int) $line['quantity'] > 0) && ((int) $line['private_folder'] > 0);
        })
        : array();

    return array(
        'old'    => true,
        'access' => $folders || (pg_order_membership_sold($order['id']) !== null),
        'cards'  => pg_order_cancelled_before_cards_count(
            (array) db_items("SELECT expiration_date, notes FROM gift_cards WHERE (order_id = '" . (int) $order['id'] . "') AND (balance > 0)"),
            $order['cancelled_at'], pg_order_cancelled_before_card_notes()),
    );
}

/**
 * The line the older release wrote on a card it ended, in the languages it
 * may have been written in.
 *
 * @return string[]
 */
function pg_order_cancelled_before_card_notes()
{
    $notes = array('This gift card was automatically expired because the associated order was cancelled.');

    foreach (array('tr', (string) lang(array('info' => true))) as $language) {
        $notes[] = (string) lang(array('string' => 'This gift card was automatically expired because the associated order was cancelled.', 'language' => $language, 'if_known' => true));
    }

    return array_values(array_unique(array_filter($notes, 'strlen')));
}

/**
 * How many cards still have the end that cancellation gave them: the day
 * before it, with its line in the notes. One that got another day since is
 * somebody's own choice. Pure.
 *
 * @param array[]  $cards        expiration_date, notes
 * @param mixed    $cancelled_at orders.cancelled_at
 * @param string[] $notes        pg_order_cancelled_before_card_notes()
 * @return int
 */
function pg_order_cancelled_before_cards_count(array $cards, $cancelled_at, array $notes)
{
    if ((int) $cancelled_at <= 0) {
        return 0;
    }

    $ended = date('Y-m-d', strtotime('-1 day', (int) $cancelled_at));

    return count(array_filter($cards, function ($card) use ($ended, $notes) {
        return ((string) $card['expiration_date'] === $ended)
            && array_intersect(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $card['notes'])), $notes);
    }));
}

/**
 * What staff read of those cards. Pure but for lang().
 *
 * @param array $before pg_order_cancelled_before_read()
 * @return string plain text, '' when there is nothing to say
 */
function pg_order_cancelled_before_cards_text(array $before)
{
    $cards = (int) ($before['cards'] ?? 0);

    if ($cards <= 0) {
        return '';
    }

    return ($cards === 1)
        ? lang('The gift card this order sold stays expired: its earlier expiration date was not kept. Set one on the card in Gift Cards.')
        : lang(array('string' => 'The {var:1} gift cards this order sold stay expired: their earlier expiration dates were not kept. Set one on each card in Gift Cards.', 'vars' => array($cards)));
}

/**
 * What staff read of the access such an order sold. Pure but for lang().
 *
 * @param array $before pg_order_cancelled_before_read()
 * @return string plain text, '' when there is nothing to say
 */
function pg_order_cancelled_before_access_text(array $before)
{
    return empty($before['access']) ? ''
        : lang('This order was cancelled before the site was updated, and the customer kept the access and the membership days it sold. They are not given a second time. If you took them back by hand, give them by hand.');
}
