<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The price of a subscription's product for the customer who has it, before
 * any offer: the one the cart charges them, which is not always
 * products.price. An ERP account may have agreed its own price or a
 * discount, and the first order's market a fixed price or a rounding. A
 * price change is told, and a renewal charged, by this price
 * (pg_subscription_price_today(), includes/fn/subscription_renewal.php).
 *
 * And the words the panel says of a changed price: beside the price on the
 * product screen, on the Subscriptions list and in the Site Log.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   The price
   --------------------------------------------------------------------------- */

/**
 * A product's price for one customer as the cart takes it: the agreed one,
 * else the market's fixed one, else the shop's, rounded by the market's
 * rule. Pure.
 *
 * @param array|null $state      pg_market_cart_state_for() of the first order
 * @param int|string $base_minor products.price
 * @param int|null   $fixed      pg_market_fixed_price()
 * @param int|null   $agreed     pg_subscription_agreed_price()
 * @return int minor units
 */
function pg_subscription_customer_price_for($state, $base_minor, $fixed, $agreed)
{
    return (int) pg_market_product_price_for($state, $base_minor, $fixed, array(),
        ($agreed === null) ? null : array('price' => (int) $agreed, 'list' => (int) $base_minor))['price'];
}

/**
 * The price an ERP account has agreed for a product, while the shop charges
 * agreed prices: the conditions of pg_erp_member_prices(), for a customer
 * who is not signed in while the job runs.
 *
 * @param int        $contact_id the customer's contact
 * @param int        $product_id
 * @param int|string $base_minor products.price
 * @return int|null minor units of the base currency, null for none
 */
function pg_subscription_agreed_price($contact_id, $product_id, $base_minor)
{
    if (((int) $contact_id <= 0) || !defined('ERP_ENABLED') || !ERP_ENABLED
        || !defined('ERP_STOREFRONT_ACCOUNT_PRICES') || !ERP_STOREFRONT_ACCOUNT_PRICES) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $account = db_item("SELECT id, kind, status FROM erp_accounts WHERE id = '" . pg_contact_account_id($contact_id) . "'");

    if (!$account || ((string) $account['status'] !== 'active') || !in_array((string) $account['kind'], array('customer', 'both'), true)) {
        return null;
    }

    // A gift card is sold at its face value and a donation names its own.
    if (!db_value("SELECT id FROM products WHERE (id = '" . (int) $product_id . "') AND (gift_card = 0) AND (selection_type <> 'donation')")) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $pick = erp_storefront_price((int) $base_minor, erp_account_price_terms((int) $account['id'], (int) $product_id));

    return ($pick['source'] === 'account') ? (int) $pick['price'] : null;
}

/**
 * pg_subscription_customer_price_for() of an order in the shop's base
 * currency.
 *
 * @param int        $order_id   the first order, or the cart
 * @param int        $contact_id
 * @param int        $product_id
 * @param int|string $base_minor products.price
 * @return int minor units
 */
function pg_subscription_customer_price($order_id, $contact_id, $product_id, $base_minor)
{
    $state = pg_market_cart((int) $order_id);

    return pg_subscription_customer_price_for($state, $base_minor,
        ($state === null) ? null : pg_market_fixed_price($state['market_id'], (int) $product_id),
        pg_subscription_agreed_price($contact_id, $product_id, $base_minor));
}

/**
 * The contact of a subscription's customer: the account's, else the first
 * order's.
 *
 * @param int $id the subscription
 * @return int 0 for none
 */
function pg_subscription_contact_id($id)
{
    $row = db_item("SELECT u.user_contact, o.contact_id, o.order_date
        FROM subscriptions AS s
        LEFT JOIN user AS u ON u.user_id = s.user_id
        LEFT JOIN orders AS o ON o.id = s.order_id
        WHERE s.id = '" . (int) $id . "'");

    if (!$row || ((int) $row['user_contact'] > 0)) {
        return $row ? (int) $row['user_contact'] : 0;
    }

    return (int) pg_contact_since_rows('orders', array($row))[0]['contact_id'];
}

/**
 * What a subscription is charged until the day its latest notice names: the
 * amount the row holds, or a decrease told before that comes first. Pure but
 * for the default base.
 *
 * @param array       $row     the subscriptions row (amount, currency)
 * @param array       $notices pg_subscription_price_notices(), latest first
 * @param string|null $base    BASE_CURRENCY_CODE when omitted
 * @param string|null $today   Y-m-d, today when omitted
 * @return int minor units
 */
function pg_subscription_price_before($row, array $notices, $base = null, $today = null)
{
    $charged = (int) ($row['amount'] ?? 0);
    $notices = pg_subscription_own_notices($row, $notices, $base);
    $date = $notices ? pg_subscription_notice_parts($notices[0]['detail'] ?? '')['date'] : '';

    if ($date === '') {
        return $charged;
    }

    return pg_subscription_price_on($charged,
        pg_subscription_price_open_notices($charged, $notices, ($today === null) ? date('Y-m-d') : (string) $today),
        date('Y-m-d', strtotime($date . ' -1 day')));
}

/* ---------------------------------------------------------------------------
   The words
   --------------------------------------------------------------------------- */

/**
 * Whether an e-mail tells the customers of a changed price: a campaign
 * profile with that action is on, or a live flow mails each of them.
 *
 * @return bool
 */
function pg_subscription_price_mail_on()
{
    return pg_subscription_told_by_mail('subscription_price_changed', 'subscription.price_changed');
}

/**
 * Whether a campaign profile of an action is on, or a live flow that starts
 * on its event mails the customer at every run (pg_event_flow_mails()). One
 * that may mail them does not count: a rise is told by the price mail then.
 *
 * @param string $action email_campaign_profiles.action
 * @param string $event  the start of a flow
 * @return bool
 */
function pg_subscription_told_by_mail($action, $event)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    return ((int) db_value("SELECT COUNT(*) FROM email_campaign_profiles
        WHERE (enabled = 1) AND (action = '" . e($action) . "') AND (action_item_id = 0)") > 0) || pg_event_flow_mails($event, true);
}

/**
 * The Site Log's line of a run that found changed prices. Pure.
 *
 * @param int  $noticed how many subscriptions
 * @param bool $mailed  pg_subscription_price_mail_on()
 * @return array string, vars (pg_log_lang())
 */
function pg_subscription_price_notices_log($noticed, $mailed)
{
    return array(
        'string' => $mailed
            ? 'Subscription price changes: {var:1} customers were told of a new amount.'
            : 'Subscription price changes: {var:1} subscriptions get a new amount, and no e-mail told the customers: no campaign profile with the action Subscription Price Changed is on.',
        'vars'   => array((int) $noticed),
    );
}

/**
 * Where the warning about the price e-mail leads whoever reads it.
 *
 * @param array $user
 * @return string pg_mail_setup_door(), '' without the right to e-mail
 */
function pg_subscription_price_mail_door($user)
{
    if (!pg_user_email_access($user)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_setup_door.php');

    return pg_mail_setup_door('subscription_price_changed', $user);
}

/**
 * That nobody is mailed a changed price, with the way to set the e-mail up:
 * the campaign profiles, or the e-mail's recipe on a site that has none.
 * Pure but for the language.
 *
 * @param string $door pg_subscription_price_mail_door()
 * @return string HTML
 */
function pg_subscription_price_unmailed_html($door)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $recipe = strpos((string) $door, 'workspace_flows.php') === 0;

    return h($recipe ? lang('No e-mail tells the customers of a changed price.')
            : lang('No e-mail tells the customers of a changed price: no campaign profile with the action Subscription Price Changed is on.'))
        . (((string) $door !== '') ? ' <a href="' . h(pg_product_picture_panel_url() . $door) . '">' . h($recipe ? lang('Set it up') : lang('My Campaign Profiles')) . '</a>' : '');
}

/**
 * What stands beside the price of a product that running subscriptions
 * renew. Pure but for the language.
 *
 * @param int  $product_id
 * @param int  $count  pg_subscription_operator_renewing_counts()
 * @param bool $mailed pg_subscription_price_mail_on()
 * @param string $door pg_subscription_price_mail_door()
 * @return string HTML, '' for a product no subscription renews
 */
function pg_subscription_price_hint_html($product_id, $count, $mailed, $door)
{
    if ((int) $count <= 0) {
        return '';
    }

    return '<div class="form-text" data-pg-subscription-price>'
        . pg_product_off_sale_sentence(array('products' => 1, 'subscriptions' => array((int) $product_id => (int) $count)))
        . '<br>' . h(lang(array('string' => 'A changed price is charged from the first renewal that is at least {var:1} days away.', 'vars' => array(pg_subscription_price_notice_days()))))
        . ' ' . ($mailed ? h(lang('The customers are e-mailed before.')) : pg_subscription_price_unmailed_html($door))
        . '</div>';
}

/**
 * pg_subscription_price_hint_html() of a stored product. A donation's amount
 * is the giver's: no price moves it.
 *
 * @param int    $product_id
 * @param string $selection_type
 * @param array  $user           who reads it
 * @return string HTML
 */
function pg_subscription_price_hint($product_id, $selection_type, $user)
{
    $count = ((string) $selection_type === 'donation') ? 0 : (pg_subscription_operator_renewing_counts(array((int) $product_id))[(int) $product_id] ?? 0);

    if ($count <= 0) {
        return '';
    }

    $mailed = pg_subscription_price_mail_on();

    return pg_subscription_price_hint_html($product_id, $count, $mailed, $mailed ? '' : pg_subscription_price_mail_door($user));
}
