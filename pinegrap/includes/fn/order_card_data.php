<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * With a payment gateway chosen an order keeps the card's last four digits.
 * The orders staff can bring to that: one condition, read by the count of
 * System Status and the bell, by the Orders list's filter and by its Remove
 * Card Data for Selected. Staff decide; nothing here changes an order.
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

/** The value of the Orders list's filter card_data while it is on. */
const PG_ORDER_CARD_DATA_FILTER = 'kept';

/** The config_text row that keeps the last count, and whether the bell told it. */
const PG_ORDER_CARD_DATA_LEFT = 'order_card_data_left';

/**
 * The payment gateway chosen, '' for none or with commerce off.
 *
 * @return string
 */
function pg_order_card_data_gateway(): string
{
    return (defined('ECOMMERCE') && (ECOMMERCE === true) && defined('ECOMMERCE_PAYMENT_GATEWAY'))
        ? (string) ECOMMERCE_PAYMENT_GATEWAY
        : '';
}

/**
 * The orders the count, the filter and the action are about. Without a
 * gateway it names none, as the number is what staff charge from; an order
 * with an amount to charge is left out for the same reason. The orders that
 * left complete are pg_order_card_data_sweep_where()'s.
 *
 * @param string|null $gateway the gateway chosen; read when null
 * @return string SQL condition on orders
 */
function pg_order_card_data_kept_where($gateway = null): string
{
    $gateway = ($gateway === null) ? pg_order_card_data_gateway() : (string) $gateway;

    if ($gateway === '') {
        return '(1 = 0)';
    }

    return "((orders.status = 'complete') AND (orders.total = 0) AND (TRIM(COALESCE(orders.transaction_id, '')) = '')"
        . " AND (orders.card_number <> '') AND (orders.card_number NOT LIKE '*%'))";
}

/**
 * Whether a person may see card data, asked of pg_card_number_for_user()
 * itself so there is one rule. Pure.
 *
 * @param array|null $user Row with 'role' and 'view_card_data'
 * @return bool
 */
function pg_order_card_data_open_to($user): bool
{
    return is_array($user) && isset($user['role']) && (pg_card_number_for_user('00000', $user) === '00000');
}

/**
 * The card number as the person is shown it, for a filter or an order over
 * the orders: the column itself for somebody who may see card data, for
 * anybody else its masked form (protect_credit_card_number()). An encrypted
 * number cannot be read in SQL: masked, it says that there is one.
 *
 * @param array|null $user        Row with 'role' and 'view_card_data'; null
 *                                reads as somebody who may not
 * @param bool       $keep_sealed answers an encrypted number as stored, for a
 *                                reader that passes each value through
 *                                pg_order_card_number_shown()
 * @return string SQL
 */
function pg_order_card_number_sql($user, $keep_sealed = false): string
{
    if (pg_order_card_data_open_to($user)) {
        return 'orders.card_number';
    }

    return "(CASE WHEN (orders.card_number = '') OR (orders.card_number LIKE '*%') THEN orders.card_number"
        . ' WHEN CHAR_LENGTH(orders.card_number) > 16 THEN ' . ($keep_sealed ? 'orders.card_number' : "'" . str_repeat('*', 12) . "'")
        . " ELSE CONCAT(REPEAT('*', CHAR_LENGTH(orders.card_number) - 4), RIGHT(orders.card_number, 4)) END)";
}

/**
 * A stored card number as the person is shown it: masked by
 * pg_card_number_for_user(), an encrypted one read first, "[decryption
 * error]" for one that cannot be read. An answer given back in is kept.
 *
 * @param string|null $stored orders.card_number, or an answer of this function
 * @param array|null  $user   Row with 'role' and 'view_card_data'
 * @return string '' for no number
 */
function pg_order_card_number_shown($stored, $user): string
{
    $number = (string) $stored;

    if (($number === '') || in_array(mb_substr($number, 0, 1), array('*', '['), true)) {
        return $number;
    }

    if (mb_strlen($number) > 16) {
        $number = (defined('ENCRYPTION_KEY') && extension_loaded('openssl')) ? (string) decrypt_credit_card_number($number, ENCRYPTION_KEY) : '';

        if (!is_numeric($number)) {
            return '[' . lang('decryption error') . ']';
        }
    }

    return pg_order_card_data_open_to($user) ? $number : protect_credit_card_number($number);
}

/**
 * Whether the Orders list is narrowed to these orders: its filter set, by
 * somebody who may see card data. Pure.
 *
 * @param array      $state the list's filters
 * @param array|null $user
 * @return bool
 */
function pg_order_card_data_filter_on(array $state, $user): bool
{
    return (($state['card_data'] ?? '') === PG_ORDER_CARD_DATA_FILTER) && pg_order_card_data_open_to($user);
}

/**
 * The text of the row that keeps the last count. Pure.
 *
 * @param array $left count, oldest and told
 * @return string
 */
function pg_order_card_data_left_text(array $left): string
{
    return (string) json_encode(array('count' => (int) $left['count'], 'oldest' => (int) $left['oldest'], 'told' => (int) $left['told']));
}

/**
 * The last count from the row's text; anything unreadable is none. Pure.
 *
 * @param string $text
 * @return array array('count' => int, 'oldest' => int order date of the
 *               oldest, 'told' => int 1 once the bell line was written)
 */
function pg_order_card_data_left_parse($text): array
{
    $data = json_decode((string) $text, true);
    $left = array('count' => 0, 'oldest' => 0, 'told' => 0);

    foreach ($left as $key => $value) {
        if (is_array($data) && isset($data[$key]) && is_int($data[$key]) && ($data[$key] > 0)) {
            $left[$key] = $data[$key];
        }
    }

    return $left;
}

/**
 * The row's text, read fresh as one request may write and read it.
 *
 * @return string
 */
function pg_order_card_data_left_read(): string
{
    return pg_schema_has('config_text')
        ? (string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_ORDER_CARD_DATA_LEFT) . "'")
        : '';
}

/**
 * The last count, for the bell: one row by its key, never the orders.
 *
 * @return array pg_order_card_data_left_parse()'s
 */
function pg_order_card_data_left(): array
{
    return pg_order_card_data_left_parse(pg_order_card_data_left_read());
}

/**
 * Whether the bell line is written now: an order is there and it was never
 * written before, so there is one in all, also when the count falls to none
 * and rises again. Pure.
 *
 * @param array $left pg_order_card_data_left_parse()'s
 * @return bool
 */
function pg_order_card_data_tells(array $left): bool
{
    return ($left['count'] > 0) && ($left['told'] === 0);
}

/**
 * Count the orders and keep the count. Asked when System Status is worked
 * out (kept ten minutes), after Remove Card Data and by the filtered list
 * found empty; without a gateway no order is read.
 *
 * @return array|null pg_order_card_data_left_parse()'s; null for a failed query
 */
function pg_order_card_data_count()
{
    $text = pg_order_card_data_left_read();
    $before = pg_order_card_data_left_parse($text);
    $left = array('count' => 0, 'oldest' => 0, 'told' => $before['told']);

    if (pg_order_card_data_gateway() !== '') {
        $result = db_q('SELECT COUNT(*) AS n, MIN(orders.order_date) AS oldest FROM orders WHERE ' . pg_order_card_data_kept_where());
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if (!$row) {
            return null;
        }

        $left['count'] = (int) $row['n'];
        $left['oldest'] = (int) $row['oldest'];
    }

    // Of two requests at once one writes, so neither takes "told" back.
    if ($left !== $before) {
        pg_config_text_claim(PG_ORDER_CARD_DATA_LEFT, $text, pg_order_card_data_left_text($left));
    }

    return $left;
}

/**
 * The count again after the orders changed; System Status is worked out anew
 * only when the count did change.
 *
 * @return void
 */
function pg_order_card_data_recount()
{
    $before = pg_order_card_data_left();
    $left = pg_order_card_data_count();

    if (($left !== null) && ($left !== $before)) {
        pg_system_status_forget();
    }
}

/**
 * What System Status shows: the count, and the first time there is one the
 * bell line written.
 *
 * @return array|null pg_order_card_data_left_parse()'s; null for no line
 */
function pg_order_card_data_status()
{
    $left = pg_order_card_data_count();

    if (($left === null) || ($left['count'] === 0)) {
        return null;
    }

    // Of two requests at once the one that writes the mark tells.
    if (pg_order_card_data_tells($left)
        && pg_config_text_claim(PG_ORDER_CARD_DATA_LEFT, pg_order_card_data_left_text($left), pg_order_card_data_left_text(array('told' => 1) + $left))) {
        create_notification(array(
            'action' => 'order_card_data',
            'type'   => 'warning',
            'title'  => (string) $left['count'],
            'user'   => 'system',
        ));
    }

    return $left;
}

/**
 * Whether a person's bell shows the line: an administrator's, while an order
 * is left and a gateway chosen; an application needs orders:read. Pure.
 *
 * @param array  $rights  pg_notification_visible()'s
 * @param int    $count   the last count
 * @param string $gateway pg_order_card_data_gateway()
 * @return bool
 */
function pg_order_card_data_bell_open(array $rights, $count, $gateway): bool
{
    return ((int) $count > 0) && ((string) $gateway !== '')
        && ((int) ($rights['role'] ?? 9) === 0)
        && (!isset($rights['orders_read']) || $rights['orders_read']);
}

/**
 * What System Status and the bell say. Pure over lang().
 *
 * @param int $count
 * @return string
 */
function pg_order_card_data_text($count): string
{
    if ((int) $count === 1) {
        return lang('A payment gateway is chosen, so 1 order needs only its card\'s last four digits. Select it in the list and remove its card data.');
    }

    return lang(array(
        'string' => 'A payment gateway is chosen, so {var:1} orders need only their card\'s last four digits. Select them in the list and remove their card data.',
        'vars'   => array(pg_format_number((int) $count, 0)),
    ));
}

/**
 * The orders on View Orders afresh, the period started on the oldest one
 * when that is older than the list's default month.
 *
 * @param int $oldest order date of the oldest, 0 for none
 * @param int $now
 * @return string a URL relative to the panel's directory
 */
function pg_order_card_data_orders_url($oldest, $now): string
{
    $url = 'view_orders.php?reset=true&card_data=' . PG_ORDER_CARD_DATA_FILTER . '&status=complete';
    $default = pg_list_period_default((int) $now);

    if (((int) $oldest > 0) && (date('Y-m-d', (int) $oldest) < $default['start_year'] . '-' . $default['start_month'] . '-' . $default['start_day'])) {
        $url .= '&start_month=' . date('m', (int) $oldest) . '&start_day=' . date('d', (int) $oldest) . '&start_year=' . date('Y', (int) $oldest);
    }

    return $url;
}

/**
 * The line above the Orders table while the filter is on, with the link that
 * takes it off. Pure over lang().
 *
 * @param string $list_tab the page's key (pg_list_tab_keep())
 * @return string HTML
 */
function pg_order_card_data_note_html($list_tab = ''): string
{
    return '<p class="pg-text-meta pg-orders-hidden-note"><i class="bi bi-funnel" aria-hidden="true"></i> '
        . h(lang('Filter on: orders that need only their card\'s last four digits.'))
        . ' <a class="pg-link-secondary" href="view_orders.php?card_data=' . pg_order_list_tab_query($list_tab) . '">' . h(lang('Show every order')) . '</a></p>';
}

/**
 * The orders that hold card data: a card number that is not masked, or any
 * security code. pg_card_data_needs_clearing() in SQL.
 *
 * @return string SQL condition on orders
 */
function pg_order_card_data_held_where(): string
{
    return "(((orders.card_number <> '') AND (orders.card_number NOT LIKE '*%')) OR (orders.card_verification_number <> ''))";
}

/**
 * The selected orders as the action takes them: card data is removed from an
 * order by somebody who may view card data, so all of them or none.
 *
 * @param array      $ids
 * @param array|null $user
 * @return array array('ids' => int[], 'left' => int how many orders that hold
 *               card data are left as they are, 'refused' => bool)
 */
function pg_order_card_data_split(array $ids, $user): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (pg_order_card_data_open_to($user)) {
        return array('ids' => $ids, 'left' => 0, 'refused' => false);
    }

    $left = $ids
        ? (int) db_value('SELECT COUNT(*) FROM orders WHERE (orders.id IN (' . implode(', ', $ids) . ')) AND ' . pg_order_card_data_held_where())
        : 0;

    return array('ids' => array(), 'left' => $left, 'refused' => true);
}

/**
 * What somebody who may not view card data is told: the right by the label
 * Edit User shows for it, and how many of the selected orders hold card data.
 *
 * @param int $left
 * @return string text
 */
function pg_order_card_data_refused_text($left): string
{
    return lang(array(
        'string' => 'No card data is removed: this takes the right "{var:1}". Selected orders that hold card data: {var:2}.',
        'vars'   => array(lang('View card data'), pg_format_number((int) $left, 0)),
    ));
}

/**
 * What a subscription charged by hand needs once the number is gone.
 *
 * @return string text
 */
function pg_order_card_data_subscription_text(): string
{
    return lang('A subscription charged by hand from such a card number needs another card afterwards.');
}

/**
 * The question of Remove Card Data for Selected, for the whole selection.
 *
 * @param array $split pg_order_card_data_split()'s
 * @return array message, check (none), and refused for a dialog that offers
 *               no removal
 */
function pg_order_card_data_question(array $split): array
{
    if ($split['refused']) {
        return array('message' => pg_order_card_data_refused_text($split['left']), 'check' => null, 'refused' => true);
    }

    $message = lang(array(
        'string' => 'WARNING: The card data of the selected orders ({var:1}) will be permanently removed; only the last four digits stay.',
        'vars'   => array(pg_format_number(count($split['ids']), 0)),
    )) . ' ' . pg_order_card_data_subscription_text();

    return array('message' => $message, 'check' => null);
}
