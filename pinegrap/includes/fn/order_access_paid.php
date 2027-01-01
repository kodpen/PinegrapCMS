<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order line sells and opens only once the order is paid: folder
 * access with its start page, membership days and the product's contact
 * group, when the product says so with "Open when the order is paid"
 * (products.access_when_paid), and gift cards, always
 * (includes/fn/order_gift_cards_paid.php).
 *
 * A line that waits for the payment carries PG_ACCESS_WAITS_PAYMENT, a day
 * that never comes, in order_items.access_from. It is written when the order
 * is completed unpaid, so each sale keeps the rule it was made with whatever
 * the product says later. pg_order_paid_access_open() opens the lines, for
 * every way an order becomes paid: it claims each line in the database, so
 * an order paid twice opens once, and a cancelled one opens nothing.
 *
 * A further kind of line that waits for the payment has two places here:
 * pg_order_paid_access_line_hold() marks it, and
 * pg_order_paid_access_line_open() carries it out.
 *
 * Loaded by includes/fn/preorder_access.php, which holds the mark and its
 * conditions beside the readers of order_items.access_from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once __DIR__ . '/order_line_title.php';
require_once __DIR__ . '/order_gift_cards_paid.php';

/**
 * Whether the setting and the mark can both be stored: before the upgrade
 * every line opens with its order.
 *
 * @return bool
 */
function pg_order_paid_access_ready()
{
    return pg_schema_has('products', 'access_when_paid') && pg_schema_has('order_items', 'access_from');
}

/**
 * Whether a product sells something this module can hold back: membership
 * days, private access with a folder or a start page, or a contact group its
 * buyer joins. A reader that tells the buyer what waits, or asks what was
 * handed over, does not read contact_group_id: a group alone is neither. Pure.
 *
 * @param array $product membership_renewal, grant_private_access,
 *                       private_folder, send_to_page, contact_group_id
 * @return bool
 */
function pg_order_paid_access_sells(array $product)
{
    return ((int) ($product['membership_renewal'] ?? 0) > 0)
        || ((int) ($product['contact_group_id'] ?? 0) > 0)
        || (!empty($product['grant_private_access'])
            && (((int) ($product['private_folder'] ?? 0) > 0) || ((int) ($product['send_to_page'] ?? 0) > 0)));
}

/**
 * Whether a product's contact group is joined when the order is paid, not
 * with the order. A gift card line waits whatever its product says, but its
 * group only with the setting. Pure.
 *
 * @param array $product access_when_paid (absent: off), contact_group_id
 * @return bool
 */
function pg_order_paid_access_group_waits(array $product)
{
    return !empty($product['access_when_paid']) && ((int) ($product['contact_group_id'] ?? 0) > 0);
}

/**
 * Marks a line of an order being completed as waiting for the payment, when
 * its product opens only then or is a gift card. A line has one mark: the
 * access a gift card product sells besides waits with its card, whatever the
 * product says. A gift card an app connected by sign-in completes waits
 * though its order is paid.
 *
 * @param array $line   order_item_id, gift_card, access_when_paid (absent:
 *                      off) and what pg_order_paid_access_sells() reads
 * @param bool  $unpaid the order still owes something
 * @return bool true when the line waits
 */
function pg_order_paid_access_line_hold(array $line, $unpaid)
{
    $waits = !empty($line['gift_card']) || (!empty($line['access_when_paid']) && pg_order_paid_access_sells($line));

    $unpaid = $unpaid || (!empty($line['gift_card']) && pg_order_gift_cards_caller_closed());

    if (!$unpaid || !$waits || !pg_order_paid_access_ready()) {
        return false;
    }

    // A mark that could not be written would never be found again.
    return (bool) db_q("UPDATE order_items SET access_from = ? WHERE id = ?", array(PG_ACCESS_WAITS_PAYMENT, (string) $line['order_item_id']));
}

/**
 * The condition on orders that nothing is owed any more: the payment
 * arrived or there was nothing to pay, and no gift card left a part unpaid.
 * A counter sale left owed keeps no payment date: its invoice being paid
 * says it.
 *
 * @return string
 */
function pg_order_paid_access_settled_sql()
{
    $settled = "(" . pg_order_payment_settled_sql() . pg_order_gift_card_short_none_sql('orders', pg_order_gift_card_short_ready()) . ")";

    if (!pg_schema_has('orders', 'type') || !pg_schema_has('orders', 'erp_invoice_id') || !pg_schema_has('erp_settlements')) {
        return $settled;
    }

    return "(" . $settled . " OR ((orders.type = 'local') AND EXISTS (
        SELECT 1 FROM erp_invoices
        WHERE (erp_invoices.id = orders.erp_invoice_id) AND (erp_invoices.doc_type = 'invoice') AND (erp_invoices.status = 'paid'))))";
}

/**
 * Claims a line that waits for the payment: of two requests, two payments or
 * a payment and the store sending the cards first, only one changes the row.
 * A product still on pre-order goes on waiting for its own day, whose opening
 * finds a line without a day.
 *
 * @param array $line pg_order_paid_access_lines(); the claim holds only for
 *                    the mark it was read with (cards_sent)
 * @param bool  $keep the line's access goes on waiting, its cards are sent
 * @return bool false when the line waits no more, or its order is not
 *              complete
 */
function pg_order_paid_access_line_claim(array $line, $keep = false)
{
    $day = !empty($line['preorder_waits']) ? 'NULL' : "'" . e(pg_preorder_today()) . "'";

    db_q(
        "UPDATE order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        SET order_items.access_from = " . ($keep ? "'" . PG_ACCESS_WAITS_PAYMENT_CARDS_SENT . "'" : $day) . "
        WHERE (order_items.id = ?) AND " . pg_order_paid_access_waits_sql(!empty($line['cards_sent'])) . " AND (orders.status IN ('complete', 'exported'))",
        array((string) $line['order_item_id']));

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * Opens what an order sold and kept back until its payment, when nothing is
 * owed any more. Asks the order itself, so any path may call it at any time:
 * an unpaid or cancelled order opens nothing, and a line opens once.
 *
 * Inside an open ERP transaction it runs in it, and rolls back with the
 * receipt; otherwise in one of its own.
 *
 * A caller that may make no gift card (pg_order_gift_cards_caller_closed())
 * leaves the lines with cards to make waiting for a person of the store,
 * whoever let it come this far, and the staff are told.
 *
 * @param int  $order_id
 * @param bool $visit    the buyer's own visit asks: what waits for a person
 *                       of the store goes on waiting
 * @return int the lines opened
 */
function pg_order_paid_access_open($order_id, $visit = false)
{
    $order_id = (int) $order_id;
    $closed = pg_order_gift_cards_caller_closed();

    if (($order_id <= 0) || !pg_order_paid_access_ready()) {
        return 0;
    }

    $order = db_item(
        "SELECT * FROM orders
        WHERE (id = '" . $order_id . "') AND (status IN ('complete', 'exported')) AND " . pg_order_paid_access_settled_sql());

    if (!is_array($order) || empty($order['id'])) {
        return 0;
    }

    $lines = pg_order_paid_access_lines($order_id);

    if ($lines === array()) {
        return 0;
    }

    $user_id = pg_order_rights_user_id($order);
    $buyer = array(
        'user_id'           => $user_id,
        'contact_id'        => (int) $order['contact_id'],
        'member_contact_id' => pg_order_rights_contact_id($user_id, $order['contact_id']),
        'reference_code'    => (string) $order['reference_code'],
        'order'             => $order,
    );
    $own = !(function_exists('erp_tx_depth') && (erp_tx_depth() > 0));
    $opened = 0;
    $held = 0;
    $opened_lines = array();

    if ($own) {
        mysqli_begin_transaction(db::$con);
    }

    try {
        foreach ($lines as $line) {
            if ($closed && !empty($line['gift_card']) && (pg_order_gift_cards_left($line) > 0)) {
                $held += pg_order_gift_cards_line_hold($line) ? 1 : 0;
                continue;
            }

            if ($visit && !empty($line['waits_person'])) {
                continue;
            }

            if (!pg_order_paid_access_line_claim($line)) {
                continue;
            }

            $opened++;
            $opened_lines[] = $line;

            // What a return gave back before the payment is not opened.
            if ((int) $line['quantity'] > 0) {
                pg_order_paid_access_line_open($line, $buyer);
            }
        }

        // A counter sale's lines go to the account its buyer has today.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_given.php');
        pg_order_rights_given_record($order, $user_id, pg_order_paid_access_folder_lines($opened_lines));

        // The store's own folder, when it waited with one of these lines.
        if (pg_order_paid_access_store_folder_waits($opened_lines)) {
            pg_order_complete_private_access(($user_id > 0) ? $user_id : '');
        }

        if ($own) {
            mysqli_commit(db::$con);
        }
    } catch (Throwable $error) {
        if ($own) {
            mysqli_rollback(db::$con);
        }

        throw $error;
    }

    if ($opened > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'What order #{var:1} sold and kept back until its payment was opened.',
            'vars'   => array(pg_order_log_number($order)))));

        if ($user_id <= 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
            pg_order_access_notify($order_id, pg_order_log_number($order));
        }
    }

    if ($held > 0) {
        pg_order_gift_cards_held_notify($order_id, pg_order_log_number($order));
    }

    return $opened;
}

/**
 * The lines among these that a completed order keeps until its payment. Pure.
 *
 * @param array $lines pg_order_lines_sql()
 * @param int[] $ids   access_waits of pg_order_complete_lines()
 * @return array
 */
function pg_order_paid_access_held_lines(array $lines, array $ids)
{
    return array_values(array_filter($lines, function ($line) use ($ids) {
        return in_array((int) $line['order_item_id'], $ids, true);
    }));
}

/**
 * The lines among these whose folder opens with the payment: one still on
 * pre-order opens on its own day. Pure.
 *
 * @param array $lines pg_order_paid_access_lines()
 * @return int[] order item ids
 */
function pg_order_paid_access_folder_lines(array $lines)
{
    return array_map('intval', array_column(array_filter($lines, function ($line) {
        return !empty($line['grant_private_access']) && empty($line['preorder_waits']);
    }), 'order_item_id'));
}

/**
 * Whether the store's own private folder, given for ever with any order,
 * waits with these lines: it is the folder one of them sells or one above it,
 * so whoever may read it could read what still waits.
 *
 * @param array $lines lines that wait for the payment: grant_private_access,
 *                     private_folder
 * @return bool
 */
function pg_order_paid_access_store_folder_waits(array $lines)
{
    if (!ECOMMERCE_PRIVATE_FOLDER_ID) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    foreach ($lines as $line) {
        if (!empty($line['grant_private_access'])
            && in_array((int) ECOMMERCE_PRIVATE_FOLDER_ID, pg_order_access_folder_and_above($line['private_folder']), true)) {
            return true;
        }
    }

    return false;
}

/**
 * Carries out one line of a paid order: every kind of thing a line may hold
 * back until the payment is done here, and only here.
 *
 * @param array $line  pg_order_paid_access_lines()
 * @param array $buyer user_id, contact_id, member_contact_id,
 *                     reference_code, order (the orders row)
 * @return void
 */
function pg_order_paid_access_line_open(array $line, array $buyer)
{
    // Membership days; they do not wait for a pre-order's day.
    if (empty($line['membership_ended'])
        && pg_order_complete_line_membership($line, $buyer['member_contact_id'], $buyer['reference_code'])) {
        $groups = pg_order_membership_group_join($buyer['member_contact_id'], $buyer['contact_id'], array());
        pg_order_complete_contact_groups($buyer['contact_id'], $groups);
        pg_order_membership_others_join($buyer['member_contact_id']);
    }

    // The product's contact group; a contact already in it is left as it is.
    pg_order_complete_contact_groups($buyer['contact_id'], array((int) ($line['contact_group_id'] ?? 0)));

    // The folder and the start page.
    if (empty($line['preorder_waits']) && empty($line['access_ended'])) {
        pg_order_complete_line_folder_access($line, $buyer['user_id']);
    }

    // The gift cards and their e-mails; the store may have sent them already.
    pg_order_gift_cards_make($line, $buyer['order']);
}

/**
 * The lines of an order that wait for its payment, with the units its
 * refunded returns left. A line whose product was deleted since is here too:
 * the recipients kept with it say that it sold gift cards.
 *
 * @param int $order_id
 * @return array rows: order_item_id, quantity, price, the product's access
 *               and gift card fields, cards_sent (by the store, before the
 *               payment), waits_person (PG_ACCESS_WAITS_PERSON),
 *               preorder_waits, membership_ended and access_ended
 *               (the line's recurring profile ended and took them back, or
 *               its access ended with its subscription)
 */
function pg_order_paid_access_lines($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

    $ended = "((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.%s = '1'))";

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            order_items.price,
            products.membership_renewal,
            products.contact_group_id,
            products.grant_private_access,
            products.private_folder,
            products.private_days,
            products.send_to_page,
            " . pg_order_gift_card_line_sql() . " AS gift_card,
            " . pg_order_paid_access_waits_sql(true) . " AS cards_sent,
            (IFNULL(order_items.access_from, '') = '" . PG_ACCESS_WAITS_PERSON . "') AS waits_person,
            products.gift_card_email_subject,
            products.gift_card_email_format,
            products.gift_card_email_body,
            products.gift_card_email_page_id,
            " . (pg_preorder_access_ready() ? pg_preorder_line_waits_sql(pg_preorder_today()) : '0') . " AS preorder_waits,
            " . sprintf($ended, 'recurring_profile_disabled_expire_membership') . " AS membership_ended,
            " . sprintf($ended, 'recurring_profile_disabled_revoke_private_access') . " AS access_ended
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND " . pg_order_paid_access_waits_sql() . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    foreach (is_array($lines) ? pg_subscription_folder_access_ended_lines($lines, $order_id) : array() as $item_id => $ended) {
        $lines[array_search($item_id, array_map('intval', array_column($lines, 'order_item_id')), true)]['access_ended'] = '1';
    }

    return (is_array($lines) && ($lines !== array()))
        ? pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned'])
        : array();
}

/**
 * Opens what paid orders still hold when their buyer looks at them, should
 * the request that recorded the payment have ended before it could. Cards
 * that wait for a person of the store are left to them, and an app connected
 * by sign-in that reads the order opens nothing.
 *
 * @param string $where condition on orders
 * @return void
 */
function pg_order_paid_access_visit_open($where)
{
    if (!pg_order_paid_access_ready() || pg_order_gift_cards_caller_closed()) {
        return;
    }

    $ids = db_values(
        "SELECT DISTINCT orders.id
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        WHERE " . $where . "
            AND (orders.status IN ('complete', 'exported'))
            AND " . pg_order_paid_access_waits_sql() . "
            AND " . pg_order_paid_access_settled_sql() . pg_order_item_active_sql());

    foreach (is_array($ids) ? $ids : array() as $order_id) {
        pg_order_paid_access_open((int) $order_id, true);
    }
}

/**
 * The lines of an order a receipt names as waiting for the payment. The
 * receipt e-mail is drawn before the order's lines are completed, so there
 * the product's setting and what the order owes decide.
 *
 * @param int $order_id
 * @return array rows: order_item_id, product_id, name, quantity (the units
 *               still held)
 */
function pg_order_paid_access_waiting_lines($order_id)
{
    if (!pg_order_paid_access_ready()) {
        return array();
    }

    $order_id = (int) $order_id;
    $placing = (pg_order_receipt_audience() !== 'screen');

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.product_id,
            order_items.quantity,
            " . pg_order_line_title_sql() . " AS name,
            products.membership_renewal,
            products.grant_private_access,
            products.private_folder,
            products.send_to_page
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (orders.status <> 'cancelled')
            AND (" . pg_order_paid_access_waits_sql() . ($placing ? "
                OR ((order_items.access_from IS NULL) AND ((products.access_when_paid = 1) OR (products.gift_card = 1)) AND NOT " . pg_order_paid_access_settled_sql() . ")" : '') . ")" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    $lines = array_values(array_filter(is_array($lines) ? $lines : array(), function ($line) {
        return pg_order_paid_access_sells($line);
    }));

    return ($lines !== array())
        ? pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned'])
        : array();
}

/**
 * What stands in place of a product's own receipt message ("Download now")
 * while its access waits for the payment; nothing at all for a line returned
 * before it.
 *
 * @param int $order_id
 * @return array product id => HTML
 */
function pg_order_paid_access_receipt_messages($order_id)
{
    if (pg_order_receipt_audience() === 'screen') {
        pg_order_paid_access_visit_open("(orders.id = '" . (int) $order_id . "')");
    }

    $texts = array();

    foreach (pg_order_paid_access_waiting_lines($order_id) as $line) {
        if ((int) $line['quantity'] <= 0) {
            $texts += array((int) $line['product_id'] => '');
        } else {
            $texts[(int) $line['product_id']] = '<p>' . h((string) pg_tr_data_text((string) $line['name'])) . ': ' . h(lang('Opens when your payment arrives')) . '</p>';
        }
    }

    // A site's own receipt layout prints no note on a line, but these.
    foreach (pg_order_gift_card_waiting_messages($order_id) as $product_id => $html) {
        $texts[$product_id] = ($texts[$product_id] ?? '') . $html;
    }

    return $texts;
}

/**
 * The account page's rows of what an account ordered and has not paid yet,
 * in the shape of pg_order_access_bought_rows() with the sentence in 'opens'
 * and the folder it opens, 0 for a membership alone.
 *
 * @param int $user_id
 * @return array rows: name, until, ended, opens, folder, membership (whether
 *               it gives membership days)
 */
function pg_order_paid_access_bought_rows($user_id)
{
    if (!pg_order_paid_access_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT
            orders.id AS order_id,
            order_items.id AS order_item_id,
            order_items.quantity,
            products.id,
            CASE WHEN products.grant_private_access = '1' THEN products.private_folder ELSE 0 END AS private_folder,
            products.membership_renewal,
            " . pg_order_line_title_sql() . " AS name
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            " . pg_order_rights_orders_sql($user_id) . "
            AND (orders.status IN ('complete', 'exported'))
            AND " . pg_order_paid_access_waits_sql() . "
            AND ((products.membership_renewal > 0) OR ((products.grant_private_access = '1') AND (products.private_folder > 0)))" . pg_order_item_active_sql() . "
        ORDER BY name ASC, products.id ASC");

    $list = array();
    $returned = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $order_id = (int) $row['order_id'];

        if (!isset($returned[$order_id])) {
            $returned[$order_id] = pg_credit_points_order_refunded($order_id)['returned'];
        }

        // One row for a product, and none for what was returned meanwhile.
        if (isset($list[(int) $row['id']]) || (pg_order_folder_access_held(array($row), $returned[$order_id])[0]['quantity'] <= 0)) {
            continue;
        }

        $list[(int) $row['id']] = array('name' => (string) $row['name'], 'until' => '', 'ended' => false, 'opens' => (string) lang('Opens when your payment arrives'), 'folder' => (int) $row['private_folder'], 'membership' => (int) $row['membership_renewal'] > 0);
    }

    return array_values($list);
}
