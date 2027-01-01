<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account an order that sells private folder access needs: whether the
 * lines grant a folder and so open an account whatever the checkout page's
 * auto-registration switch says, the line a visitor who is not signed in
 * reads about it before paying, and, for an order that ended without an
 * account, the bell row and the order screen's notice that the folder access
 * or the membership days wait.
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

require_once __DIR__ . '/order_line_title.php';

/**
 * The folders the lines grant private access to, each once. A product that
 * grants private access without a folder only sets the buyer's start page and
 * counts for nothing; so does a line with no units left. Pure.
 *
 * @param array $lines rows: grant_private_access, private_folder, quantity
 *                     (optional: absent counts as held)
 * @return int[]
 */
function pg_order_access_folders(array $lines)
{
    $folders = array();

    foreach ($lines as $line) {
        $folder = (int) ($line['private_folder'] ?? 0);

        if (!empty($line['grant_private_access']) && ($folder > 0) && ((int) ($line['quantity'] ?? 1) > 0)) {
            $folders[$folder] = $folder;
        }
    }

    return array_values($folders);
}

/**
 * Whether an order opens an account (pg_order_auto_register()): the checkout
 * page's switch is on, or a line grants private access to a folder, which
 * nobody could open without one. Pure.
 *
 * @param mixed $switch the page's auto_registration
 * @param array $lines  the order's lines (pg_order_lines_sql())
 * @return bool
 */
function pg_order_access_opens_account($switch, array $lines)
{
    return !empty($switch) || (pg_order_access_folders($lines) !== array());
}

/**
 * The units of the lines that sell membership days, a line with no units left
 * counting for nothing. Pure.
 *
 * @param array $lines rows: membership_renewal (days), quantity (optional:
 *                     absent counts as held)
 * @return int
 */
function pg_order_access_membership_units(array $lines)
{
    $units = 0;

    foreach ($lines as $line) {
        if ((int) ($line['membership_renewal'] ?? 0) > 0) {
            $units += max(0, (int) ($line['quantity'] ?? 1));
        }
    }

    return $units;
}

/**
 * Whether a completed order may have sold something nobody was given: a line
 * grants a folder or sells membership days and the order has no account.
 * pg_order_access_waiting() then says what waits. Pure.
 *
 * @param int|string $user_id the order's account, 0 or '' for none
 * @param array      $lines   the order's lines (pg_order_lines_sql())
 * @return bool
 */
function pg_order_access_waits($user_id, array $lines)
{
    return ((int) $user_id <= 0)
        && ((pg_order_access_folders($lines) !== array()) || (pg_order_access_membership_units($lines) > 0));
}

/**
 * The line the checkout shows before payment, as an alert of the site's
 * page: to a visitor who is not signed in, while the cart holds a line that
 * grants a folder or sells membership days; to a customer who is signed in,
 * while it sells them what they already have without an end; and to both what
 * a quantity of timed access gives (pg_order_access_quantity_line()). ''
 * otherwise.
 *
 * @param int  $order_id  the cart's order
 * @param bool $signed_in
 * @return string
 */
function pg_order_access_checkout_line($order_id, $signed_in)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
    $quantity_line = pg_order_access_quantity_line($order_id);

    if ($signed_in) {
        // Staff order for somebody else, so what they hold says nothing.
        return $quantity_line . ((defined('USER_ID') && defined('USER_ROLE') && (USER_ROLE == 3))
            ? pg_order_access_checkout_line_html(false, false, '', pg_order_access_held_lines($order_id, (int) USER_ID))
            : '');
    }

    $lines = pg_order_access_cart_lines($order_id);

    return $quantity_line . pg_order_access_checkout_line_html(
        pg_order_access_folders($lines) !== array(),
        pg_order_access_membership_units($lines) > 0,
        ($lines !== array()) ? pg_order_access_sign_in_url() : '');
}

/**
 * The cart's lines that grant a folder or sell membership days.
 *
 * @param int $order_id
 * @return array rows: product_id, quantity, short_description,
 *               grant_private_access, private_folder, membership_renewal
 */
function pg_order_access_cart_lines($order_id)
{
    $lines = db_items(
        "SELECT
            order_items.product_id,
            order_items.quantity,
            " . pg_order_line_title_sql() . " AS short_description,
            products.grant_private_access,
            products.private_folder,
            products.membership_renewal
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (
                ((products.grant_private_access = '1') AND (products.private_folder > 0))
                OR (products.membership_renewal > 0)
            )" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    return is_array($lines) ? $lines : array();
}

/**
 * The products in a cart that would give the account nothing new: access to
 * a folder it already reaches, or membership days, both without an end.
 *
 * @param int $order_id
 * @param int $user_id
 * @return string[] product names, each once
 */
function pg_order_access_held_lines($order_id, $user_id)
{
    $lines = pg_order_access_cart_lines($order_id);

    if ($lines === array()) {
        return array();
    }

    // A folder opens with the access to any folder above it.
    $above = array();

    foreach (pg_order_access_folders($lines) as $folder) {
        $above[$folder] = pg_order_access_folder_and_above($folder);
    }

    $asked = ($above === array()) ? array() : array_unique(array_merge(...array_values($above)));

    $endless = ($asked === array()) ? array() : db_values(
        "SELECT aclfolder_folder
        FROM aclfolder
        WHERE
            (aclfolder_user = '" . (int) $user_id . "')
            AND (aclfolder_folder IN (" . implode(', ', $asked) . "))
            AND (
                (aclfolder_rights = 2)
                OR ((aclfolder_rights = 1) AND (expiration_date = '0000-00-00'))
            )");

    $endless = array_map('intval', is_array($endless) ? $endless : array());

    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . pg_order_rights_contact_id($user_id, 0) . "'");

    return pg_order_access_held_names(
        $lines,
        array_keys(array_filter($above, function ($folders) use ($endless) {
            return array_intersect($folders, $endless) !== array();
        })),
        is_array($contact) && pg_order_membership_lifetime($contact['member_id'], $contact['expiration_date']));
}

/**
 * A folder and every folder above it.
 *
 * @param int $folder_id
 * @return int[]
 */
function pg_order_access_folder_and_above($folder_id)
{
    $folders = array();

    for ($id = (int) $folder_id; ($id > 0) && !isset($folders[$id]);) {
        $folders[$id] = $id;
        $id = (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . $id . "'");
    }

    return array_values($folders);
}

/**
 * Which lines give nothing new, by name. A line that both grants a folder
 * and sells membership days is named only when neither is new. Pure.
 *
 * @param array $lines    pg_order_access_cart_lines()
 * @param array $endless  ids of the folders held without an end
 * @param bool  $lifetime the account's membership never ends
 * @return string[]
 */
function pg_order_access_held_names(array $lines, array $endless, $lifetime)
{
    $endless = array_map('intval', $endless);
    $names = array();

    foreach ($lines as $line) {
        $folders = pg_order_access_folders(array($line));
        $days = pg_order_access_membership_units(array($line)) > 0;

        if ((($folders === array()) && !$days)
            || (array_diff($folders, $endless) !== array())
            || ($days && !$lifetime)) {
            continue;
        }

        $names[(int) $line['product_id']] = (string) $line['short_description'];
    }

    return array_values($names);
}

/**
 * The sign-in page that brings the buyer back to the checkout page being
 * drawn, in the page's own language and design.
 *
 * @return string
 */
function pg_order_access_sign_in_url()
{
    $back = pg_visitor_return_url();

    return pg_sw_sign_in_url($back, pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $back)));
}

/**
 * The checkout line's markup. A folder needs an account, so the order opens
 * one; whoever has an account is asked to sign in first, since an order made
 * signed out joins only an account whose address was verified. A customer
 * who is signed in reads what they already have instead. Pure but for lang().
 *
 * @param bool     $folder      the cart grants a folder
 * @param bool     $membership  the cart sells membership days
 * @param string   $sign_in_url
 * @param string[] $held        products whose access the customer already has without an end
 * @return string '' when there is nothing to say
 */
function pg_order_access_checkout_line_html($folder, $membership, $sign_in_url, array $held = array())
{
    if ($held !== array()) {
        return '<div class="alert alert-warning pg-order-access-held" role="status">'
            . h(lang(array('string' => 'You already have access with no end date to: {var:1}. Buying it again does not add to that access.', 'vars' => array(implode(', ', $held)))))
            . '</div>';
    }

    if (!$folder && !$membership) {
        return '';
    }

    $text = $folder
        ? h(lang('An account will be opened for the e-mail address you enter, so that you can reach what you buy.')) . ' '
        : '';

    return '<div class="alert alert-info pg-order-access-account" role="status">'
        . $text
        . h($membership
            ? lang('Already have an account or a membership? Sign in before you pay, so that what you buy is added to it.')
            : lang('Already have an account? Sign in before you pay, so that what you buy goes to it.'))
        . ' <a href="' . h($sign_in_url) . '">' . h(lang('Sign In')) . '</a>'
        . '</div>';
}

/**
 * Why an order's folder access waits: 'unproven' while the account with the
 * billing e-mail has not verified it, 'none' when the order simply has no
 * account. Pure.
 *
 * @param int      $found_user_id the account with the billing e-mail, 0 for none
 * @param int|null $verified_at   its user_email_verified_at, null without the column
 * @return string
 */
function pg_order_access_reason($found_user_id, $verified_at)
{
    return (((int) $found_user_id > 0) && ($verified_at !== null) && ((int) $verified_at <= 0)) ? 'unproven' : 'none';
}

/**
 * Whether membership days an order gave the contact made at checkout are
 * missing from the account they were bought for: that account's own contact
 * has no membership, or one that ends sooner. A date of zeros never ends.
 * Pure.
 *
 * @param array|null $bought the order's contact: member_id, expiration_date
 * @param array|null $held   the account's contact, the same; null for none
 * @return bool
 */
function pg_order_access_membership_missing($bought, $held)
{
    if (!is_array($bought) || ((string) ($bought['member_id'] ?? '') === '')) {
        return false;
    }

    if (!is_array($held) || ((string) ($held['member_id'] ?? '') === '')) {
        return true;
    }

    $end = function ($date) {
        $date = (string) $date;

        return (($date === '') || ($date === '0000-00-00')) ? '9999-12-31' : $date;
    };

    return $end($held['expiration_date'] ?? '') < $end($bought['expiration_date'] ?? '');
}

/**
 * Whether an order's membership days went to a contact that is not the one of
 * the account with the billing e-mail, and that account still lacks them.
 * Staff who write the end date on the account's contact end it.
 *
 * @param int $order_id
 * @param int $contact_id the order's contact
 * @param int $user_id    the account with the billing e-mail
 * @return bool
 */
function pg_order_access_membership_waits($order_id, $contact_id, $user_id)
{
    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            products.membership_renewal
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (products.membership_renewal > 0)" . pg_order_paid_access_open_sql() . pg_order_item_active_sql());

    // Days that wait for the payment were given to nobody yet.
    $unpaid = array_column(pg_order_paid_access_waiting_lines($order_id), 'order_item_id');
    $lines = array_values(array_filter(is_array($lines) ? $lines : array(), function ($line) use ($unpaid) {
        return !in_array($line['order_item_id'], $unpaid);
    }));

    if ($lines === array()) {
        return false;
    }

    $lines = pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned']);

    if (pg_order_access_membership_units($lines) === 0) {
        return false;
    }

    $held_contact_id = pg_order_rights_contact_id($user_id, 0);

    if ($held_contact_id === (int) $contact_id) {
        return false;
    }

    $bought = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . pg_contact_since_of('orders', $order_id, (int) $contact_id) . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

    // The receipt e-mail is drawn before the lines give the contact its days.
    if (pg_order_receipt_before_lines()) {
        $bought = pg_order_receipt_member_after($bought, $lines, (string) db_value("SELECT reference_code FROM orders WHERE id = '" . (int) $order_id . "'"), date('Y-m-d'));
    }

    return pg_order_access_membership_missing(
        $bought,
        db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . $held_contact_id . "'"));
}

/**
 * The last day of what an order's lines sell on each folder, counted from
 * the day of the order: the days of several lines add up, and a line that
 * sells the folder without an end makes it 9999-12-31. Pure.
 *
 * @param array  $lines      pg_order_folder_access_lines()
 * @param string $order_date Y-m-d
 * @return string[] Y-m-d by folder id
 */
function pg_order_access_sold_until(array $lines, $order_date)
{
    $days = array();
    $endless = array();

    foreach ($lines as $line) {
        foreach (pg_order_access_folders(array($line)) as $folder) {
            $given = (int) ($line['private_days'] ?? 0);
            $days[$folder] = ($days[$folder] ?? 0) + $given * (int) ($line['quantity'] ?? 1);

            if ($given <= 0) {
                $endless[$folder] = true;
            }
        }
    }

    foreach ($days as $folder => $count) {
        $days[$folder] = isset($endless[$folder]) ? '9999-12-31' : pg_order_extended_until('', $count, 1, $order_date);
    }

    return $days;
}

/**
 * Whether an account's rights on a folder, or on one above it, reach the
 * last day an order sold: an edit right, a view right without an end, or one
 * that ends no sooner. A right that ended before the order was placed gives
 * nothing of it. Pure.
 *
 * @param array  $rows  aclfolder rows: aclfolder_rights, expiration_date
 * @param string $until pg_order_access_sold_until()'s day
 * @return bool
 */
function pg_order_access_folder_given(array $rows, $until)
{
    foreach ($rows as $row) {
        $rights = (int) $row['aclfolder_rights'];
        $end = (string) $row['expiration_date'];

        if (($rights === 2) || (($rights === 1) && (in_array($end, array('', '0000-00-00'), true) || ($end >= (string) $until)))) {
            return true;
        }
    }

    return false;
}

/**
 * What an order sold and gave to no account, and why. Read from the order as
 * it stands: a cancelled or incomplete order, a counter sale, goods sent
 * again and lines refunded in full wait for nothing, and a folder the account
 * with the billing e-mail opens as long as the order sold it is left out
 * (pg_order_access_folder_given()). Membership days wait only for an
 * account that exists: without one they are the contact's, who becomes a
 * member by registering.
 *
 * @param int $order_id
 * @return array folders (names by folder id), membership (bool), reason (''
 *               when nothing waits), user_id (the account with the billing
 *               e-mail, 0 for none), order_id
 */
function pg_order_access_waiting($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $order_id = (int) $order_id;
    $nothing = array('folders' => array(), 'membership' => false, 'reason' => '', 'user_id' => 0, 'order_id' => $order_id);

    $order = db_item(
        "SELECT status, user_id, contact_id, order_date, billing_email_address" . (pg_schema_has('orders', 'type') ? ", type" : ", '' AS type")
            . (pg_schema_has('orders', 'follows_kind') ? ", follows_kind" : '') . "
        FROM orders
        WHERE id = '$order_id'");

    if (!is_array($order)
        || ((int) $order['user_id'] > 0)
        || ((string) $order['type'] === 'local')
        || !pg_order_gave($order)
        || !in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return $nothing;
    }

    $account = null;

    if ((string) $order['billing_email_address'] !== '') {
        $account = db_item(
            "SELECT user_id" . (pg_user_email_verified_at_column() ? ", user_email_verified_at" : ", NULL AS user_email_verified_at") . "
            FROM user
            WHERE " . pg_email_address_sql('user_email', $order['billing_email_address']) . "
            LIMIT 1");
    }

    $user_id = is_array($account) ? (int) $account['user_id'] : 0;

    $reason = pg_order_access_reason($user_id, is_array($account) ? $account['user_email_verified_at'] : null);
    $sold = pg_order_access_sold_until(pg_order_folder_access_lines($order_id), date('Y-m-d', (int) $order['order_date']));
    $folders = array_keys($sold);

    $rows = ($folders === array()) ? array() : db_items(
        "SELECT folder_id, folder_name
        FROM folder
        WHERE folder_id IN (" . implode(', ', $folders) . ")
        ORDER BY folder_name ASC");

    $names = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $held = ($user_id <= 0) ? array() : db_items(
            "SELECT aclfolder_rights, expiration_date
            FROM aclfolder
            WHERE
                (aclfolder_user = '$user_id')
                AND (aclfolder_folder IN (" . implode(', ', pg_order_access_folder_and_above($row['folder_id'])) . "))");

        if (!pg_order_access_folder_given(is_array($held) ? $held : array(), $sold[(int) $row['folder_id']])) {
            $names[(int) $row['folder_id']] = (string) $row['folder_name'];
        }
    }

    $membership = ($reason === 'unproven') && pg_order_access_membership_waits($order_id, (int) $order['contact_id'], $user_id);

    if (($names === array()) && !$membership) {
        return $nothing;
    }

    return array(
        'folders' => $names,
        'membership' => $membership,
        'reason' => $reason,
        'user_id' => $user_id,
        'order_id' => $order_id,
    );
}

/**
 * What the receipt page, the receipt e-mail in both its halves and My
 * Account's order print in place of the products' own receipt messages: one
 * sentence while what the order sold is not open yet, the last day once it
 * has ended, or that it was refunded or the order cancelled. A product's message is written
 * for a purchase that is open ("Download now"), so it must not be shown
 * before or after that.
 *
 * @param int $order_id
 * @return array product id => HTML, pg_order_access_receipt_texts()
 */
function pg_order_access_receipt_messages($order_id)
{
    $order_id = (int) $order_id;

    // What waits for the payment, then what was sold on pre-order and is not
    // out, says when it opens.
    return pg_order_paid_access_receipt_messages($order_id) + pg_preorder_receipt_messages($order_id) + pg_order_access_line_messages($order_id);
}

/**
 * Those messages for the lines that wait for no pre-order day.
 *
 * @param int $order_id
 * @return array product id => HTML, pg_order_access_receipt_texts()
 */
function pg_order_access_line_messages($order_id)
{
    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            order_items.product_id,
            products.grant_private_access,
            products.private_folder,
            products.membership_renewal,
            IF((order_items.id > 0)" . pg_order_item_active_sql() . ", products.order_receipt_message, '') AS order_receipt_message
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '$order_id'
        ORDER BY order_items.id ASC");

    $lines = is_array($lines) ? $lines : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
    $same = pg_account_opening_same_receipt($order_id);

    // Where the receipt reads the same for every address, an e-mail of its
    // own says what waits (pg_account_opening_order_mail()).
    return pg_order_access_receipt_texts(
        $lines,
        $same ? array() : pg_order_access_waiting($order_id),
        (string) db_value("SELECT status FROM orders WHERE id = '$order_id'") === 'cancelled',
        $same ? array() : pg_order_access_ended_folders($order_id, $lines),
        pg_order_access_refunded_products(pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned'])));
}

/**
 * The products that sell access and have no unit left on any line, once the
 * refunds are counted. Pure.
 *
 * @param array $lines pg_order_folder_access_held() rows: product_id,
 *                     quantity (the units held), grant_private_access,
 *                     private_folder, membership_renewal
 * @return array product id => true
 */
function pg_order_access_refunded_products(array $lines)
{
    $held = array();

    foreach ($lines as $line) {
        if ((!empty($line['grant_private_access']) && ((int) $line['private_folder'] > 0)) || ((int) $line['membership_renewal'] > 0)) {
            $held[(int) $line['product_id']] = ($held[(int) $line['product_id']] ?? 0) + (int) $line['quantity'];
        }
    }

    return array_fill_keys(array_keys($held, 0, true), true);
}

/**
 * The folders an order sold that its account can no longer open because the
 * time it bought has ended, or because the subscription or the recurring
 * profile that gave it did.
 *
 * @param int   $order_id
 * @param array $lines    rows with grant_private_access and private_folder
 * @return array folder id => last day, Y-m-d; '' for one that closed with its
 *               subscription, which keeps no day
 */
function pg_order_access_ended_folders($order_id, array $lines)
{
    $folders = array();

    foreach ($lines as $line) {
        if (!empty($line['grant_private_access']) && ((int) $line['private_folder'] > 0)) {
            $folders[(int) $line['private_folder']] = '';
        }
    }

    $order = ($folders === array()) ? null : db_item(
        "SELECT id, order_date, user_id, contact_id" . (pg_schema_has('orders', 'type') ? ", type" : ", '' AS type") . "
        FROM orders
        WHERE
            (id = '" . (int) $order_id . "')
            AND (status IN ('complete', 'exported'))");

    // The buyer's account: the user_id of a counter sale is the cashier.
    $user_id = is_array($order) ? pg_order_rights_user_id($order) : 0;
    $account = ($user_id > 0) ? db_item("SELECT user_id, user_role FROM user WHERE user_id = '" . $user_id . "'") : null;

    if (empty($account['user_id'])) {
        return array();
    }

    $over = null;

    foreach (array_keys($folders) as $folder_id) {
        $held = pg_folder_private_access($folder_id, $user_id, $account['user_role']);

        if ($held['expired']) {
            $folders[$folder_id] = pg_order_access_ended_until($folder_id, $user_id);
        } elseif (!$held['access']) {
            $over = $over ?? pg_order_access_over_folders($order_id);

            if (in_array($folder_id, $over, true)) {
                continue;
            }
        }

        if (!pg_order_access_ended_since($folders[$folder_id], $order['order_date'])) {
            unset($folders[$folder_id]);
        }
    }

    return $folders;
}

/**
 * The folders whose every line of an order gave its access up when the line's
 * subscription or recurring profile ended.
 *
 * @param int $order_id
 * @return int[]
 */
function pg_order_access_over_folders($order_id)
{
    $lines = array_filter(pg_order_folder_access_lines($order_id), function ($line) {
        return (int) $line['quantity'] > 0;
    });
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');
    $ended = pg_subscription_folder_access_ended_lines($lines, $order_id);
    $over = array();

    foreach ($lines as $line) {
        $folder = (int) $line['private_folder'];
        $over[$folder] = ($over[$folder] ?? true) && (!empty($line['profile_ended']) || isset($ended[(int) $line['order_item_id']]));
    }

    return array_keys(array_filter($over));
}

/**
 * Whether access that ended is the one an order gave. The receipt e-mail is
 * made before the order gives its access, so a day before the order's own is
 * the end of an earlier purchase. Pure but for the site's time zone.
 *
 * @param mixed      $until      last day, Y-m-d; anything else is no day
 * @param int|string $order_date
 * @return bool
 */
function pg_order_access_ended_since($until, $order_date)
{
    return (preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/', (string) $until) === 1)
        && ((string) $until >= date('Y-m-d', (int) $order_date));
}

/**
 * The products whose own receipt message is not shown, with what stands in
 * its place: each sentence once, at the first of them, '' at the others. The
 * reason something waits is for the staff only, so the sentence is the same
 * for each. Pure.
 *
 * @param array $lines     rows with product_id, grant_private_access,
 *                         private_folder and membership_renewal; with
 *                         order_receipt_message, a message an earlier product
 *                         already prints is left out too
 * @param array $waiting   pg_order_access_waiting()
 * @param bool  $cancelled the order is cancelled
 * @param array $ended     pg_order_access_ended_folders()
 * @param array $refunded  pg_order_access_refunded_products()
 * @return array product id => HTML
 */
function pg_order_access_receipt_texts(array $lines, array $waiting, $cancelled, array $ended = array(), array $refunded = array())
{
    $text = $cancelled
        ? lang('This order was cancelled.')
        : lang('What you bought is not open yet. The shop has been told; write to them with your order number if it takes long.');

    $texts = array();

    // The products' own messages the page prints, by the first that has it.
    $printed = array();

    foreach ($lines as $line) {
        $product_id = (int) ($line['product_id'] ?? 0);

        $folder_id = !empty($line['grant_private_access']) ? (int) ($line['private_folder'] ?? 0) : 0;

        $waits = isset($waiting['folders'][$folder_id])
            || (!empty($waiting['membership']) && ((int) ($line['membership_renewal'] ?? 0) > 0));

        if (isset($texts[$product_id])) {
            continue;
        }

        if ($cancelled || $waits) {
            $sentence = $text;
        } elseif (isset($refunded[$product_id])) {
            $sentence = lang('The access you bought was refunded.');
        } elseif (isset($ended[$folder_id])) {
            $sentence = ($ended[$folder_id] === '') ? lang('Your access to what you bought has ended.') : lang(array('string' => 'Your access to what you bought ended on {var:1}.', 'vars' => array(prepare_form_data_for_output($ended[$folder_id], 'date', false))));
        } else {
            $message = trim((string) ($line['order_receipt_message'] ?? ''));

            if (($message !== '') && (($printed[$message] ?? $product_id) !== $product_id)) {
                $texts[$product_id] = '';
            } else {
                $printed[$message] = $product_id;
            }

            continue;
        }

        $html = '<p>' . h($sentence) . '</p>';
        $texts[$product_id] = in_array($html, $texts, true) ? '' : $html;
    }

    return $texts;
}

/**
 * The order screen's notice of access that waits: the folders and the
 * membership, the reason and what staff do about it; and, for the order it
 * names, that its subscription will not renew.
 *
 * @param array $waiting pg_order_access_waiting()
 * @return string '' when nothing waits
 */
function pg_order_access_waiting_html(array $waiting)
{
    $out = '';

    if (!empty($waiting['folders'])) {
        $out .= pg_order_access_waiting_alert(
            'bi-folder-x',
            lang('Folder access waits'),
            implode(', ', $waiting['folders']),
            ($waiting['reason'] === 'unproven')
                ? lang('The account with the buyer\'s e-mail address has not verified it, so the order was not joined to it. Give the access by hand on the user\'s screen once you know the account is the buyer\'s.')
                : lang('The order has no account. Give the access by hand to the buyer\'s account.'));
    }

    if (!empty($waiting['membership'])) {
        $out .= pg_order_access_waiting_alert(
            'bi-person-x',
            lang('Membership waits'),
            '',
            lang('The account with the buyer\'s e-mail address has not verified it, so the days went to the contact made with this order and the account does not have them. Set the end date on the account\'s own contact by hand once you know the account is the buyer\'s.'));
    }

    if (!empty($waiting['order_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');
        $out .= pg_order_receipt_no_renewal_notice($waiting['order_id']);
    }

    return $out;
}

/**
 * One alert of that notice.
 *
 * @param string $icon  a Bootstrap icon class
 * @param string $title
 * @param string $what  what waits, '' when the title says it
 * @param string $why
 * @return string
 */
function pg_order_access_waiting_alert($icon, $title, $what, $why)
{
    return '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi ' . $icon . '" aria-hidden="true"></i>
                <div class="flex-grow-1 text-break">
                    <strong>' . h($title) . '</strong>' . (($what !== '') ? ' · ' . h($what) : '') . '
                    <div class="small">' . h($why) . '</div>
                </div>
            </div>';
}

/**
 * The bell row of an order whose access waits, written by the request
 * that completed the order. None when the order screen would show no notice:
 * the account with the billing e-mail may already hold the folders.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return int|false the notification id, false for none
 */
function pg_order_access_notify($order_id, $order_number)
{
    if (pg_order_access_waiting($order_id)['reason'] === '') {
        return false;
    }

    return create_notification(array(
        'action'   => 'access_waits',
        'type'     => 'warning',
        'title'    => (string) $order_number,
        'order_id' => (int) $order_id,
        'user'     => 'system',
    ));
}

/**
 * What a signed-in visitor reads on a page of a private folder their access
 * to which has ended: the last day, and the order that sold it.
 *
 * @param int $folder_id the page's folder
 * @param int $user_id
 * @return string HTML
 */
function pg_order_access_ended_message($folder_id, $user_id)
{
    // The folder and those above it: a row on any of them opened the page.
    $folders = pg_order_access_folder_and_above($folder_id);

    if ($folders === array()) {
        return pg_order_access_ended_html('', '', '');
    }

    return pg_order_access_ended_html(pg_order_access_ended_until($folder_id, $user_id), ...pg_order_access_last_order(
        $user_id,
        "(products.grant_private_access = '1') AND (products.private_folder IN (" . implode(', ', $folders) . "))"));
}

/**
 * The last day an account's rows on a folder and those above it gave.
 *
 * @param int $folder_id
 * @param int $user_id
 * @return string Y-m-d, '' for no row
 */
function pg_order_access_ended_until($folder_id, $user_id)
{
    $folders = pg_order_access_folder_and_above($folder_id);

    return ($folders === array()) ? '' : (string) db_value(
        "SELECT MAX(expiration_date)
        FROM aclfolder
        WHERE
            (aclfolder_user = '" . (int) $user_id . "')
            AND (aclfolder_folder IN (" . implode(', ', $folders) . "))
            AND (aclfolder_rights = 1)");
}

/**
 * Where the account buys again what an order sold it: the newest order
 * holding a product of a kind, when the site's order page can put it into the
 * cart again (pg_order_access_page_reorders()), else the page of the newest
 * bought product that is still on sale.
 *
 * @param int    $user_id
 * @param string $product_sql condition on products
 * @return array order number and address; '' as the number for a product's
 *               page, both '' when there is neither
 */
function pg_order_access_last_order($user_id, $product_sql)
{
    // Account 0 is every guest order's.
    if ((int) $user_id <= 0) {
        return array('', '');
    }

    // A file request (get_file.php) does not load it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $page = (string) get_page_type_url('view order');

    $sold = "
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            " . pg_order_rights_orders_sql($user_id) . "
            AND (orders.status IN ('complete', 'exported'))
            AND (" . $product_sql . ")" . pg_order_gave_sql();

    if (($page !== '') && pg_order_access_page_reorders($page)) {
        $order = db_item("SELECT orders.id, orders.order_number" . $sold . "
            ORDER BY orders.order_date DESC, orders.id DESC
            LIMIT 1");

        return empty($order['id'])
            ? array('', '')
            : array((string) $order['order_number'], $page . '?id=' . (int) $order['id']);
    }

    if (!defined('ECOMMERCE') || !ECOMMERCE) {
        return array('', '');
    }

    $product = db_item("SELECT products.address_name" . $sold . "
            AND (products.enabled = '1')
            AND (products.address_name <> '')
        ORDER BY orders.order_date DESC, orders.id DESC, order_items.id ASC
        LIMIT 1");
    $detail_page = is_array($product) ? (string) pg_sw_catalog_detail_page_name() : '';

    return ($detail_page === '')
        ? array('', '')
        : array('', PATH . encode_url_path($detail_page) . '/' . encode_url_path((string) $product['address_name']));
}

/**
 * Whether the site's order page offers to buy the order again. The classic
 * page has its Reorder button; a designed one only where its order widget
 * places the reorder link, which the shipped designs do not.
 *
 * @param string $url the order page's address (get_page_type_url())
 * @return bool
 */
function pg_order_access_page_reorders($url)
{
    if (pg_page_type_live_row('view order')) {
        return true;
    }

    foreach (pg_sw_widget_pages('order_view') as $page) {
        if (PATH . encode_url_path((string) $page['page_name']) !== (string) $url) {
            continue;
        }

        $widget = pg_sw_page_widget($page['page_id'], 'order_view');

        return is_array($widget) && (strpos(
            (string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int) $widget['id'] . "'"),
            '__reorder_url') !== false);
    }

    return false;
}

/**
 * The message itself. Pure but for lang() and the site's date format.
 *
 * @param mixed  $until        Y-m-d; a date that is no date is left out
 * @param string $order_number
 * @param string $order_url    '' for no order
 * @return string HTML
 */
function pg_order_access_ended_html($until, $order_number, $order_url)
{
    $date = preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/', (string) $until)
        ? prepare_form_data_for_output((string) $until, 'date', false)
        : '';

    $text = ($date !== '')
        ? lang(array('string' => 'Your access to this page ended on {var:1}.', 'vars' => array($date)))
        : lang('Your access to this page has ended.');

    return h($text) . (($order_url !== '') ? ' ' . pg_order_access_order_link_html($order_number, $order_url) : '');
}

/**
 * The link from an ended access to the order that sold it, or to the
 * product's page (pg_order_access_last_order()), marked as the one a designed
 * error page keeps (pg_sw_error_message_html()). Pure but for lang().
 *
 * @param string $order_number '' for a product's page
 * @param string $order_url
 * @return string HTML
 */
function pg_order_access_order_link_html($order_number, $order_url)
{
    return '<a class="pg-error-link" href="' . h($order_url) . '">'
        . h(((string) $order_number !== '')
            ? lang(array('string' => 'See order #{var:1}, where you can buy it again', 'vars' => array($order_number)))
            : lang('Buy it again')) . '</a>.';
}

/**
 * What the account page lists of the access an account bought: the products
 * of its orders not refunded whose folder it holds, with the last day it opens
 * the folder (pg_order_access_open_until()), then what waits
 * for its payment, and what it bought on pre-order that is not out, with the
 * day it opens.
 *
 * @param int    $user_id
 * @param string $today the site's date, Y-m-d
 * @return array pg_order_access_bought_rows()
 */
function pg_order_access_bought($user_id, $today)
{
    pg_order_paid_access_visit_open(pg_order_rights_orders_sql($user_id));
    pg_preorder_visit_open(pg_order_rights_orders_sql($user_id), $today);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $rows = db_items(
        "SELECT
            products.id,
            " . pg_order_line_title_sql() . " AS name,
            aclfolder.expiration_date,
            products.private_folder,
            order_items.id AS line_id,
            order_items.order_id,
            order_items.id AS order_item_id,
            order_items.quantity
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN aclfolder ON (aclfolder.aclfolder_folder = products.private_folder) AND (aclfolder.aclfolder_user = '" . (int) $user_id . "')
        WHERE
            " . pg_order_rights_orders_sql($user_id) . "
            AND (orders.status IN ('complete', 'exported'))
            AND (products.grant_private_access = '1')
            AND (products.private_folder > 0)
            AND (aclfolder.aclfolder_rights = 1)" . pg_order_gave_sql() . pg_preorder_access_open_sql() . "
        ORDER BY name ASC, products.id ASC");
    $rows = is_array($rows) ? $rows : array();
    $returned = array();

    foreach ($rows as $row) {
        $order_id = (int) $row['order_id'];

        if (!isset($returned[$order_id])) {
            $returned[$order_id] = pg_credit_points_order_refunded($order_id)['returned'];
        }
    }

    $rows = pg_order_access_newest_names(pg_order_access_lines_kept($rows, $returned));

    foreach ($rows as $index => $row) {
        $rows[$index]['expiration_date'] = pg_order_access_open_until((int) $row['private_folder'], $user_id, (string) $row['expiration_date']);
    }

    return array_merge(
        pg_order_access_bought_rows($rows, $today),
        pg_order_paid_access_bought_rows($user_id),
        pg_preorder_bought_rows($user_id, $today));
}

/**
 * The last day an account opens a folder it bought: its own row's, or a later
 * one of a folder above, which opens what is inside it.
 *
 * @param int    $folder_id
 * @param int    $user_id
 * @param string $own_day   the last day of the folder's own row
 * @return string Y-m-d, 0000-00-00 without an end
 */
function pg_order_access_open_until($folder_id, $user_id, $own_day)
{
    $above = in_array($own_day, array('', '0000-00-00'), true) ? array() : array_diff(pg_order_access_folder_and_above($folder_id), array((int) $folder_id));

    if ($above === array()) {
        return $own_day;
    }

    $rights = db_items(
        "SELECT aclfolder_rights, expiration_date
        FROM aclfolder
        WHERE
            (aclfolder_user = '" . (int) $user_id . "')
            AND (aclfolder_folder IN (" . implode(', ', $above) . "))
            AND (aclfolder_rights IN (1, 2))");

    foreach (is_array($rights) ? $rights : array() as $right) {
        if (((int) $right['aclfolder_rights'] === 2) || in_array((string) $right['expiration_date'], array('', '0000-00-00'), true)) {
            return '0000-00-00';
        }

        $own_day = max($own_day, (string) $right['expiration_date']);
    }

    return $own_day;
}

/**
 * The lines that still hold a unit once their orders' refunds are counted.
 * Pure.
 *
 * @param array $lines    rows with order_id, order_item_id and quantity
 * @param array $returned order id => (order item id => quantity refunded)
 * @return array
 */
function pg_order_access_lines_kept(array $lines, array $returned)
{
    return array_values(array_filter($lines, function ($line) use ($returned) {
        return (int) pg_order_folder_access_held(array($line), $returned[(int) $line['order_id']] ?? array())[0]['quantity'] > 0;
    }));
}

/**
 * One row for each product: bought again after it was renamed, it is named as
 * on the newest line. Pure.
 *
 * @param array $rows id, name, line_id
 * @return array the rows kept, in their order
 */
function pg_order_access_newest_names(array $rows)
{
    $newest = array();

    foreach ($rows as $row) {
        $newest[(int) $row['id']] = max($newest[(int) $row['id']] ?? 0, (int) $row['line_id']);
    }

    return array_values(array_filter($rows, function ($row) use ($newest) {
        return (int) $row['line_id'] === $newest[(int) $row['id']];
    }));
}

/**
 * The rows as the page prints them. The end date is the last day of access.
 * Pure but for the site's date format.
 *
 * @param array  $rows  name, expiration_date
 * @param string $today Y-m-d
 * @return array rows: name, until ('' for access without an end), ended
 */
function pg_order_access_bought_rows(array $rows, $today)
{
    $list = array();

    foreach ($rows as $row) {
        $dated = preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/', (string) $row['expiration_date']) === 1;

        $list[] = array(
            'name' => (string) $row['name'],
            'until' => $dated ? prepare_form_data_for_output((string) $row['expiration_date'], 'date', false) : '',
            'ended' => $dated && ((string) $row['expiration_date'] < (string) $today));
    }

    return $list;
}

/**
 * A row's last day in words. Pure but for lang().
 *
 * @param array $row one of pg_order_access_bought()
 * @return string
 */
function pg_order_access_bought_until(array $row)
{
    if ((string) ($row['opens'] ?? '') !== '') {
        return $row['opens'];
    }

    if ($row['until'] === '') {
        return lang('No end date');
    }

    return $row['ended']
        ? lang(array('string' => 'Ended on {var:1}', 'vars' => array($row['until'])))
        : lang(array('string' => 'Open until {var:1}', 'vars' => array($row['until'])));
}
