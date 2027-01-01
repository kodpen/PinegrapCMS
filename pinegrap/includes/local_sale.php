<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counter sale behind add_order.php.
 *
 * Every action the screen takes (add a product, change a quantity, pick the
 * customer, complete the sale) is a function here that returns a result
 * array, and every part of the screen that changes (cart rows, summary,
 * customer box, the card shown once the sale is done) is a function here
 * that returns HTML. The first render and the JSON answers call the same
 * functions, so the page drawn on load and the page redrawn after a scan
 * cannot drift apart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// The order a completed sale writes (shared with the external API).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_required.php');

/* ---------------------------------------------------------------------
   Who may do what
   --------------------------------------------------------------------- */

/**
 * Whether the ERP takes part in the sale: switched on and its columns in
 * place. Loads the module the first time it answers yes.
 *
 * @return bool
 */
function local_sale_erp_on()
{
    static $on = null;

    if ($on === null) {
        $on = defined('ERP_ENABLED') && ERP_ENABLED
            && waf_table_has_column('erp_accounts', 'contact_id')
            && waf_table_has_column('orders', 'erp_invoice_id');

        if ($on) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        }
    }

    return $on;
}

/**
 * Whether this operator sees the ERP side of the sale: accounts, balances,
 * links to the documents, the quick account form.
 *
 * Invoicing itself does not depend on it. Every counter sale is invoiced
 * while the ERP is on, whoever rings it up; how the buyer's details are
 * completed afterwards is the ERP manager's business, not the cashier's.
 *
 * @param array $user
 * @return bool
 */
function local_sale_can_erp($user)
{
    // The ERP's read-only right (the accountant's) raises no invoice at the till.
    return local_sale_erp_on() && (((int) $user['role'] < 3) || (!empty($user['manage_erp']) && empty($user['manage_erp_readonly'])));
}

/**
 * Whether this operator may record the money: the ERP right and the cash
 * right under it, the same pair validate_erp_access($user, 'cash') asks for.
 *
 * @param array $user
 * @return bool
 */
function local_sale_can_cash($user)
{
    return local_sale_can_erp($user) && (((int) $user['role'] < 3) || !empty($user['manage_erp_cash']));
}

/**
 * Whether this operator's payments are recorded: the cash right and a till
 * or bank account for the money to go to.
 *
 * @param array $user
 * @return bool
 */
function local_sale_can_record($user)
{
    return local_sale_can_cash($user) && (local_sale_tills() !== array());
}

/* ---------------------------------------------------------------------
   Result arrays
   --------------------------------------------------------------------- */

function local_sale_ok($message = '', $extra = array())
{
    return array_merge(array(
        'ok' => true,
        'code' => '',
        'message' => (string) $message,
        'level' => 'success',
        'field' => '',
        'line_id' => 0,
        'line_errors' => array(),
        'customer_changed' => false,
        'result' => null,
    ), $extra);
}

function local_sale_fail($message, $extra = array())
{
    return array_merge(local_sale_ok($message, array('ok' => false, 'level' => 'danger')), $extra);
}

/* ---------------------------------------------------------------------
   The cart
   --------------------------------------------------------------------- */

/**
 * The order the cart lives in, while it is still a cart. An order that was
 * completed (in another tab, say) is dropped from the session.
 *
 * The counter's cart has its own session key, apart from the site's shopping
 * cart (order_id): an operator who also shops on the site in the same
 * browser keeps the two orders apart.
 *
 * @return int
 */
function local_sale_order_id()
{
    $order_id = (int) ($_SESSION['ecommerce']['local_sale_order_id'] ?? 0);

    if ($order_id <= 0) {
        return 0;
    }

    if ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "' LIMIT 1") !== 'incomplete') {
        unset($_SESSION['ecommerce']['local_sale_order_id']);
        return 0;
    }

    return $order_id;
}

/**
 * Go on with the cart a screen still shows after its session ended and the
 * operator signed in again: the new session knows neither the cart nor the
 * customer, and the next scan would open a second cart without a word. Only
 * the operator's own unfinished counter cart is taken up, and only by a
 * session that has none.
 *
 * @param array $user
 * @param int   $order_id    the cart the screen shows, 0 when it is empty
 * @param int   $contact_id  the customer the screen shows
 * @param int   $account_id
 * @param bool  $tax_exempt  the screen shows the sale as tax-exempt
 * @param bool  $separate    the screen shows a separate account chosen
 */
function local_sale_resume($user, $order_id, $contact_id, $account_id, $tax_exempt = false, $separate = false)
{
    if (local_sale_order_id() > 0) {
        return;
    }

    if ($order_id > 0) {
        $own = pg_schema_has('orders', 'type')
            ? (int) db_value("SELECT id FROM orders WHERE id = '" . (int) $order_id . "' AND type = 'local' AND status = 'incomplete' AND user_id = '" . (int) $user['id'] . "' LIMIT 1")
            : 0;

        // Completed meanwhile, or not this operator's: nothing to go on with.
        if ($own <= 0) {
            return;
        }

        $_SESSION['ecommerce']['local_sale_order_id'] = $own;
    }

    if ((($contact_id > 0) || ($account_id > 0)) && !local_sale_customer()) {
        // Not to be found any more: said as the sale completes, not billed
        // as a walk-in sale without a word (local_sale_account_stands()).
        if (!local_sale_set_customer($user, (int) $contact_id, (int) $account_id, $separate && local_sale_can_erp($user))['ok']) {
            $_SESSION['ecommerce']['local_sale_customer_left'] = true;
            return;
        }
    }

    // Only a session that never heard about it: one that did is right.
    if ($tax_exempt && !isset($_SESSION['ecommerce']['local_sale_tax_exempt'])) {
        local_sale_set_tax_exempt($user, true);
    }
}

/**
 * Run the site's cart writers (initialize_order(), add_order_item()), which
 * work on $_SESSION['ecommerce']['order_id'], against the counter's cart:
 * the site's cart id is put aside and given back afterwards, whatever the
 * writer did. A cart the writer creates is marked a local order at once, so
 * it never shows as an online cart (reminders, the order list), and says no
 * to marketing mail, as nobody is asked at a till.
 *
 * @param callable $writer
 * @return mixed what the writer returned
 */
function local_sale_with_cart($writer)
{
    $site_order_id = $_SESSION['ecommerce']['order_id'] ?? null;
    $cart_id = local_sale_order_id();

    if ($cart_id > 0) {
        $_SESSION['ecommerce']['order_id'] = $cart_id;
    } else {
        unset($_SESSION['ecommerce']['order_id']);
    }

    try {
        $result = $writer();
    } finally {
        $written_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

        if ($site_order_id === null) {
            unset($_SESSION['ecommerce']['order_id']);
        } else {
            $_SESSION['ecommerce']['order_id'] = $site_order_id;
        }
    }

    if ($written_id > 0) {
        $_SESSION['ecommerce']['local_sale_order_id'] = $written_id;

        if (($written_id !== $cart_id) && pg_schema_has('orders', 'type')) {
            db("UPDATE orders SET type = 'local', opt_in = 0 WHERE id = '" . $written_id . "' AND status = 'incomplete'");
        }
    }

    return $result;
}

/**
 * A caption that names the tax, in the word the ERP settings give it
 * (erp_tax_label()); the sale screen's own VAT captions when no name is set
 * or the ERP is off.
 *
 * @param string $which  tax | amount | included | excluding | subtotal_excl | added
 * @return string
 */
function local_sale_tax_label($which = 'tax')
{
    if (local_sale_erp_on() && function_exists('erp_tax_name') && (erp_tax_name() !== '')) {
        return erp_tax_label($which);
    }

    switch ($which) {
        case 'amount':
            return lang('VAT amount');
        case 'included':
            return lang('VAT included');
        case 'excluding':
            return lang('Excluding VAT');
        case 'subtotal_excl':
            return lang('Subtotal (excl. VAT)');
        case 'added':
            return lang('VAT added at the total');
    }

    return lang('VAT');
}

/**
 * Whether the till shows prices without tax, adding it at the total - the
 * way a register reads where sales tax is charged on top (config
 * local_sale_prices = 'net'). By default it shows them with VAT included,
 * the way shelf prices are written where VAT applies. The sale itself is the
 * same either way: the tax is worked out on the line, on top of the product's
 * price or, in a shop whose prices hold their tax, out of it; only what the
 * till view shows changes.
 *
 * @return bool
 */
function local_sale_prices_net()
{
    static $net = null;

    if ($net === null) {
        $net = function_exists('waf_table_has_column') && waf_table_has_column('config', 'local_sale_prices')
            && ((string) db_value("SELECT local_sale_prices FROM config LIMIT 1") === 'net');
    }

    return $net;
}

/**
 * The label beside the till view's prices: tax included, or not included;
 * "Tax-Exempt" on a sale without tax.
 *
 * @param bool $exempt local_sale_tax_exempt()
 * @return string
 */
function local_sale_till_price_label($exempt = false)
{
    if ($exempt) {
        return lang('Tax-Exempt');
    }

    return local_sale_tax_label(local_sale_prices_net() ? 'excluding' : 'included');
}

/**
 * A line's rate the way the panel writes percentages.
 *
 * @param float $rate
 * @return string
 */
function local_sale_percent($rate)
{
    if (local_sale_erp_on() && function_exists('erp_percent_text')) {
        return erp_percent_text($rate);
    }

    return '%' . local_sale_rate_text($rate);
}

/**
 * The rate of the store's own tax zone, where every counter sale is taxed.
 *
 * @return mixed the zone's rate, false when the store is in no tax zone
 */
function local_sale_zone_rate()
{
    static $zone_rate = null;

    if ($zone_rate === null) {
        // The store's zone, its state included where the zones are drawn by
        // state, whether the ERP is on or off.
        $zone_rate = get_default_tax_rate();
    }

    return $zone_rate;
}

/**
 * The VAT rate of one cart line, the way the checkout works it out for a
 * buyer standing in the store's own tax zone (pg_order_line_tax_rate()): the
 * product's rate when it has one, the zone's otherwise. 0 while the site
 * charges no tax (the price is then what the buyer pays, as on the site), for
 * a product that is not taxable, or when the store is in no tax zone.
 *
 * @param array $item  keys: taxable, tax_rate
 * @return float
 */
function local_sale_line_rate($item)
{
    $zone_rate = local_sale_zone_rate();

    return pg_order_line_tax_rate(pg_tax_switched_on(), $item['taxable'] ?? 0, $item['tax_rate'] ?? null, $zone_rate);
}

/**
 * The VAT on one cart line taken alone, on the whole line (not per unit),
 * rounded once. A sale's lines take their VAT per rate together instead
 * (local_sale_lines(), pg_tax_by_rate()), as the checkout and the order's
 * invoice do; a line's share there is within a kurus of this.
 *
 * @param array $item  keys: price, quantity, taxable, tax_rate
 * @return int  kuruş
 */
function local_sale_line_tax($item)
{
    return pg_local_order_round(pg_tax_apply_rate(pg_local_order_round($item['price']) * (int) $item['quantity'], local_sale_line_rate($item)));
}

/**
 * The cart's lines with their figures worked out.
 *
 * The figures are pg_local_order_lines()'s, by the shop's rule of now. agreed
 * says the account's terms set the line's price; unit_list and unit_list_till
 * are then what it costs everybody else, without tax and as the till view
 * shows it.
 *
 * @param int $order_id
 * @param int $account_id  local_sale_price_account(), 0 for the list prices
 * @param bool $exempt     the sale is without tax (local_sale_tax_exempt())
 * @return array
 */
function local_sale_lines($order_id, $account_id = 0, $exempt = false)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $include = pg_prices_include_tax() ? 1 : 0;
    $agreed = local_sale_reprice($order_id, $account_id, $exempt, $include);

    $rows = db_items(
        "SELECT oi.id, oi.product_id, oi.product_name, oi.quantity, oi.price, oi.added_by_offer, oi.calendar_event_id, oi.recurrence_number,
                p.name, " . pg_order_line_title_sql('oi', 'p') . " AS short_description, p.image_name, p.enabled,
                p.inventory, p.inventory_quantity, p.backorder, p.taxable, p.tax_rate, p.gift_card, p.selection_type, p.form, p.price AS list_price,
                p.grant_private_access, p.private_folder, p.private_days, p.membership_renewal" . (pg_bundles_ready() ? ', p.bundle' : '') . "
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = '" . $order_id . "' AND oi.saved_for_later = '0'
         ORDER BY oi.id"
    );

    $lines = pg_local_order_lines((array) $rows, $exempt, $include);

    foreach ($lines as $index => $line) {
        $list = $agreed[(int) $line['id']] ?? $line['price'];

        $lines[$index]['agreed'] = isset($agreed[(int) $line['id']]);
        $lines[$index]['unit_list'] = pg_local_order_unit_shown($list, $line['rate'], $include, true);
        $lines[$index]['unit_list_till'] = pg_local_order_unit_shown($list, $line['rate'], $include, local_sale_prices_net());
    }

    return pg_counter_required_marks($lines, pg_counter_requirements(array_column($lines, 'product_id')));
}

/**
 * Bring the counter cart's lines to what they cost now: the product's price,
 * or the agreed price of the account the sale is made to when it is lower
 * (local_sale_line_price()). A line is written with the price of the moment
 * it was scanned, and a cart can stay open a long time; the site's cart
 * reprices its lines on every view (update_order_item_prices()) and POST
 * /orders writes the price of the call, so the till charges the same. The
 * price is the base one: a counter sale is in the store's base currency. A
 * donation with a price is sold at it; one without keeps its amount. Only
 * while the order is still a cart.
 *
 * @param int $order_id
 * @param int $account_id  local_sale_price_account(), 0 for the list prices
 * @param bool  $exempt    the sale is without tax (local_sale_tax_exempt())
 * @param mixed $include   whether the prices hold their tax
 * @return array  id => what the line would cost at the list price, for the
 *                lines at an agreed one
 */
function local_sale_reprice($order_id, $account_id = 0, $exempt = false, $include = 0)
{
    $order_id = (int) $order_id;
    $account_id = (int) $account_id;
    $agreed = array();

    if ($order_id <= 0) {
        return $agreed;
    }

    $rows = db_items(
        "SELECT oi.id, oi.product_id, oi.price, oi.added_by_offer, oi.offer_id,
                p.price AS list_price, p.selection_type, p.gift_card, p.taxable, p.tax_rate" . pg_shop_tax_class_sql('p.') . "
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id
         INNER JOIN orders o ON o.id = oi.order_id
         WHERE oi.order_id = '" . $order_id . "'
           AND o.status = 'incomplete'"
    );

    foreach ((array) $rows as $row) {
        if ($account_id > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        }

        $terms = ($account_id > 0) ? erp_account_price_terms($account_id, (int) $row['product_id']) : null;
        $untaxed_rate = pg_local_order_untaxed_rate($row, $exempt, $include);
        $pick = local_sale_line_price($row, $terms, $untaxed_rate);

        if ($pick['agreed']) {
            $agreed[(int) $row['id']] = local_sale_line_price($row, null, $untaxed_rate)['price'];
        }

        if ($pick['price'] !== (int) $row['price']) {
            db("UPDATE order_items oi
                INNER JOIN orders o ON o.id = oi.order_id
                SET oi.price = '" . $pick['price'] . "'
                WHERE oi.id = '" . (int) $row['id'] . "'
                  AND oi.order_id = '" . $order_id . "'
                  AND o.status = 'incomplete'");
        }
    }

    return $agreed;
}

/**
 * @param array $lines  from local_sale_lines()
 * @return array  count, units, amount (the lines as they are priced), net,
 *                tax, gross, rates (rate => VAT), include_tax (1: the prices
 *                hold their tax)
 */
function local_sale_totals($lines)
{
    $totals = array('count' => 0, 'units' => 0, 'amount' => 0, 'net' => 0, 'tax' => 0, 'gross' => 0, 'rates' => array(), 'include_tax' => 0);

    foreach ($lines as $line) {
        $totals['count']++;
        $totals['units'] += (int) $line['quantity'];
        $totals['amount'] += (int) $line['amount'];
        $totals['include_tax'] = (int) $line['include_tax'];
        $totals['net'] += (int) $line['net'];
        $totals['tax'] += (int) $line['tax'];
        $totals['gross'] += (int) $line['gross'];

        $key = local_sale_rate_text($line['rate']);
        $totals['rates'][$key] = ($totals['rates'][$key] ?? 0) + (int) $line['tax'];
    }

    krsort($totals['rates'], SORT_NUMERIC);

    return $totals;
}

/**
 * A rate as people write it: 20, 1, 0.5 - no trailing zeros.
 *
 * @param float $rate
 * @return string
 */
function local_sale_rate_text($rate)
{
    return rtrim(rtrim(number_format((float) $rate, 3, '.', ''), '0'), '.');
}

/**
 * Units of a product already in the cart. Lines added by an offer are left
 * out: the shop did not choose to sell those, the offer gave them.
 *
 * @param int $order_id
 * @param int $product_id
 * @param int $except_item_id  a line to leave out, the one being changed
 * @return int
 */
function local_sale_cart_qty($order_id, $product_id, $except_item_id = 0)
{
    if ((int) $order_id <= 0) {
        return 0;
    }

    return (int) db_value(
        "SELECT COALESCE(SUM(quantity), 0) FROM order_items
         WHERE order_id = '" . (int) $order_id . "'
           AND product_id = '" . (int) $product_id . "'
           AND added_by_offer = '0'
           AND id <> '" . (int) $except_item_id . "'"
    );
}

/**
 * The units a counter sale may sell: the total, or on a site with stock
 * locations what the sale's location holds (decision #5042: nothing is
 * taken from another location).
 *
 * @param int      $total        products.inventory_quantity
 * @param int|null $at_location  units at the location, null without locations
 * @return int
 */
function local_sale_stock_units($total, $at_location)
{
    return ($at_location === null) ? (int) $total : max(0, (int) $at_location);
}

/**
 * The units of a product the counter can sell. A till has no shipping
 * method, so completion takes the sale's units at the default location
 * (pg_stock_sale_take()); the limit and the line's "In stock" count there,
 * not the total of every location.
 *
 * @param array $product  a product row (id) or a cart line (product_id),
 *                        with inventory_quantity
 * @return int
 */
function local_sale_product_stock($product)
{
    return local_sale_products_stock(array($product))[0];
}

/**
 * local_sale_product_stock() of several products or cart lines, the stock
 * read once for all of them.
 *
 * @param array $products as local_sale_product_stock() takes one
 * @return int[] the same keys => units
 */
function local_sale_products_stock(array $products)
{
    $units = array();
    $ids = array();
    $totals = array();
    $maybe_bundles = array();

    foreach ($products as $key => $product) {
        $product_id = array_key_exists('product_id', $product) ? (int) $product['product_id'] : (int) ($product['id'] ?? 0);
        $units[$key] = (int) ($product['inventory_quantity'] ?? 0);

        if ($product_id > 0) {
            $ids[$key] = $product_id;
            $totals[$product_id] = $units[$key];

            // A row read without the bundle column is looked up.
            if ((int) ($product['bundle'] ?? 1) === 1) {
                $maybe_bundles[] = $product_id;
            }
        }
    }

    if (!$ids || !function_exists('pg_stock_quantities_at')) {
        return $units;
    }

    // A bundle has what its parts there allow.
    $location_id = pg_stock_default_location();
    $at_location = $maybe_bundles ? pg_bundles_quantity_at($maybe_bundles, $location_id) : array();
    $at_location += pg_stock_quantities_at(array_diff_key($totals, $at_location), $location_id);

    foreach ($ids as $key => $product_id) {
        $units[$key] = local_sale_stock_units($units[$key], $at_location[$product_id] ?? null);
    }

    return $units;
}

/**
 * Why this many units cannot be in the cart, or '' when they can.
 *
 * A product that takes back orders is sold past its stock, as the site's
 * cart sells it (pg_cart_add_stock_refusal()).
 *
 * @param array $product    keys: inventory, inventory_quantity, backorder, id or product_id
 * @param int   $wanted     units the cart would hold
 * @param bool  $completing the sale is being completed: the line is already
 *                          in the cart, so the fix is a lower quantity
 * @return string
 */
function local_sale_stock_error($product, $wanted, $completing = false)
{
    // A pre-order takes back orders, up to its limit.
    $preorder_error = pg_preorder_wanted_refusal(array_key_exists('product_id', $product) ? (int) $product['product_id'] : (int) ($product['id'] ?? 0), $wanted);

    if ($preorder_error !== '') {
        return $preorder_error;
    }

    if (((int) $product['inventory'] !== 1) || ((int) ($product['backorder'] ?? 0) === 1)) {
        return '';
    }

    $stock = local_sale_product_stock($product);

    if ($stock <= 0) {
        return lang('This product is out of stock.');
    }

    if ($wanted > $stock) {
        return $completing
            ? lang(array('string' => 'Only {var:1} in stock; lower the quantity.', 'vars' => array($stock)))
            : lang(array('string' => 'Only {var:1} in stock; no more can be added.', 'vars' => array($stock)));
    }

    return '';
}

/**
 * Why a product cannot be sold at the counter, or '' when it can. A gift
 * card is issued from the recipient form of the site's checkout (one per
 * unit, order_item_gift_cards), which the counter does not have: the scan,
 * the search, the cart and the external API's POST /orders refuse it before
 * any money is taken. A donation without a price has its amount typed by the
 * giver, and the counter has no box for it: it was sold for 0.
 *
 * @param array $product  keys: gift_card, selection_type, price (the
 *                        product's, or the line's own for a cart line)
 * @return string
 */
function local_sale_product_refusal($product)
{
    if (!empty($product['gift_card'])) {
        return lang('Gift cards cannot be sold at the counter: each card needs the recipient form of the site\'s checkout.');
    }

    if ((($product['selection_type'] ?? '') === 'donation') && ((int) ($product['price'] ?? 0) <= 0)) {
        return lang('A donation without a price cannot be sold at the counter: its amount is entered on the site.');
    }

    // A ticket of an event needs its date; a line that has one is checked by
    // pg_counter_event_errors().
    if ((int) ($product['calendar_event_id'] ?? 0) > 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

    // A cart line's id is not the product's.
    return pg_event_ticket_only_reason((int) ($product['product_id'] ?? $product['id'] ?? 0));
}

/**
 * The product a scanned or typed code stands for.
 *
 * Tried in this order: the barcode table (when barcodes are on), the stock
 * code, and last a single product whose name or code contains the text - so
 * "silikon" followed by Enter adds the one silicone the shop carries, and
 * two matches ask the operator to pick.
 *
 * A code that is a barcode of one product and the product code of another
 * adds neither, as the barcode stock screens refuse it
 * (pg_barcode_scan_product()): taking the barcode's product sold the other
 * product than the label the operator scanned.
 *
 * @param string $code
 * @return array  product => row|null, matches => int, refusal => string
 */
function local_sale_find_product($code)
{
    $code = trim((string) $code);
    $columns = "id, name, short_description, enabled, inventory, inventory_quantity, backorder, gift_card, selection_type, price";

    if ($code === '') {
        return array('product' => null, 'matches' => 0, 'refusal' => '');
    }

    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        // The GTIN and MPN are looked for below, among the products on sale.
        $scan = pg_barcode_scan_product($code, false);

        if ($scan['refusal'] !== '') {
            return array('product' => null, 'matches' => 0, 'refusal' => $scan['refusal']);
        }

        if ($scan['id'] > 0) {
            $product = db_item("SELECT " . $columns . " FROM products WHERE id = '" . (int) $scan['id'] . "' LIMIT 1");
            if ($product) {
                return array('product' => $product, 'matches' => 1, 'refusal' => '');
            }
        }
    }

    $product = db_item("SELECT " . $columns . " FROM products WHERE name = '" . escape($code) . "' AND enabled = '1' LIMIT 1");
    if ($product) {
        return array('product' => $product, 'matches' => 1, 'refusal' => '');
    }

    // The code without its signs, an MPN, a GTIN or a UPC scanned as an EAN:
    // the whole of it, never a part of another product's, as what is found
    // here goes on the sale.
    $found = db_items(
        "SELECT " . $columns . " FROM products
         WHERE enabled = '1' AND " . pg_product_search_whole_sql($code) . "
         LIMIT 2"
    );

    if (is_array($found) && $found) {
        return array('product' => (count($found) === 1) ? $found[0] : null, 'matches' => count($found), 'refusal' => '');
    }

    // Then a part of the ID / SKU or the name, when it is one product's.
    $like = escape(escape_like(mb_substr($code, 0, 100)));
    $found = db_items(
        "SELECT " . $columns . " FROM products
         WHERE enabled = '1' AND (name LIKE '%" . $like . "%' OR short_description LIKE '%" . $like . "%')
         LIMIT 2"
    );

    if (is_array($found) && (count($found) === 1)) {
        return array('product' => $found[0], 'matches' => 1, 'refusal' => '');
    }

    return array('product' => null, 'matches' => is_array($found) ? count($found) : 0, 'refusal' => '');
}

/**
 * The name people know a product by: the short description, else the code,
 * else (a cart line whose product was deleted) the code the order line was
 * written with.
 *
 * @param array $row
 * @return string
 */
function local_sale_product_label($row)
{
    foreach (array('short_description', 'name', 'product_name') as $key) {
        $label = trim((string) ($row[$key] ?? ''));

        if ($label !== '') {
            return $label;
        }
    }

    return '';
}

/* ---------------------------------------------------------------------
   Actions
   --------------------------------------------------------------------- */

/**
 * Mark the counter's cart a local order in the store's base currency.
 * initialize_order() opens it with the operator's site currency, and
 * add_order_item() would move it into the market the operator's browser
 * is in (pg_market_cart_sync()): the till then charged the market's
 * converted figures under the base currency's symbol.
 *
 * @param int $order_id
 */
function local_sale_mark_cart($order_id)
{
    if ((int) $order_id <= 0) {
        return;
    }

    db("UPDATE orders SET " . (pg_schema_has('orders', 'type') ? "type = 'local', " : "")
        . "currency_code = '" . escape(BASE_CURRENCY_CODE) . "'
        WHERE id = '" . (int) $order_id . "' AND status = 'incomplete'");
}

/**
 * Add a product by scanned/typed code or by id.
 *
 * @param string $code
 * @param int    $product_id
 * @param mixed  $quantity a whole number from 1 to 9999 (local_sale_qty_input())
 * @return array
 */
function local_sale_add_item($code, $product_id, $quantity)
{
    // Nothing is sold while the shop's prices are carried over to another
    // base currency.
    if (pg_base_move_sale_held()) {
        return local_sale_fail(pg_base_move_sale_text(), array('field' => 'product', 'level' => 'warning'));
    }

    // Read like a line's own box: 1.5, 0 or 10000 is refused, not cut.
    $quantity = local_sale_qty_input($quantity);

    if (($quantity === null) || ($quantity < 1)) {
        return local_sale_fail(lang('The quantity must be a whole number from 1 to 9999.'), array('field' => 'product', 'level' => 'warning'));
    }

    $code = trim((string) $code);
    $product = null;

    if ((int) $product_id > 0) {
        $product = db_item("SELECT id, name, short_description, enabled, inventory, inventory_quantity, backorder, gift_card, selection_type, price FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");
    } elseif ($code !== '') {
        $found = local_sale_find_product($code);
        $product = $found['product'];

        if ($found['refusal'] !== '') {
            return local_sale_fail($found['refusal'], array('field' => 'product'));
        }
        if (!$product && ($found['matches'] > 1)) {
            return local_sale_fail(lang(array('string' => 'More than one product matches “{var:1}”. Pick one from the list.', 'vars' => array($code))), array('field' => 'product', 'level' => 'warning'));
        }
        if (!$product) {
            return local_sale_fail(preg_match('/^\d{6,}$/', $code)
                ? lang(array('string' => 'No product has the barcode “{var:1}”. Check the code or search by name.', 'vars' => array($code)))
                : lang(array('string' => 'No product matches “{var:1}”. Try another name or code.', 'vars' => array($code))), array('field' => 'product'));
        }
    } else {
        return local_sale_fail(lang('Scan a barcode or type a product name.'), array('field' => 'product', 'level' => 'warning'));
    }

    if (!$product || ((int) $product['enabled'] !== 1)) {
        return local_sale_fail(lang('Product not found or is disabled.'), array('field' => 'product'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    $refusal = pg_counter_event_refusal($product);
    // Nothing but a ticket: it goes on a line that asks for its date.
    $ticket = pg_counter_event_asks($product['id']);

    if ($refusal !== '') {
        return local_sale_fail(local_sale_product_label($product) . ': ' . $refusal, array('field' => 'product'));
    }

    $order_id = local_sale_order_id();
    $in_cart = local_sale_cart_qty($order_id, $product['id']);
    list($stock_error, $names_product) = local_sale_add_quantity_error($product, $in_cart, $quantity);

    if ($stock_error !== '') {
        $line_id = ($in_cart > 0) ? (int) db_value("SELECT id FROM order_items WHERE order_id = '" . $order_id . "' AND product_id = '" . (int) $product['id'] . "' AND added_by_offer = '0' ORDER BY id LIMIT 1") : 0;

        return ($line_id > 0)
            ? local_sale_fail($stock_error, array('line_errors' => array($line_id => $stock_error), 'line_id' => $line_id))
            : local_sale_fail($names_product ? $stock_error : local_sale_product_label($product) . ': ' . $stock_error, array('field' => 'product'));
    }

    $added = local_sale_with_cart(function () use ($product, $quantity, $ticket) {
        initialize_order();
        // Before add_order_item() prices the line: its market sync leaves a
        // local order in base currency.
        local_sale_mark_cart((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        if ($ticket) {
            return pg_counter_event_add($product, $quantity);
        }

        // The amount of a donation is its price; other products ignore it.
        return add_order_item($product['id'], $quantity, (int) $product['price'], 'myself', '');
    });

    if ($added === false) {
        return local_sale_fail(lang('Product not found or is disabled.'), array('field' => 'product'));
    }

    $order_id = local_sale_order_id();
    $line_id = pg_counter_event_undated($order_id, $product['id']);

    // add_order_item() adds a second donation to the line's amount; at the
    // counter it is one more unit at the product's price.
    if (($product['selection_type'] === 'donation') && ($in_cart > 0)) {
        db("UPDATE order_items SET quantity = '" . (int) ($in_cart + $quantity) . "', price = '" . (int) $product['price'] . "'
            WHERE id = '" . $line_id . "' AND order_id = '" . (int) $order_id . "'");
    }

    // Once, as the product comes onto the cart: one more scan of it does not
    // bring back a required product that was taken off.
    $required = ($in_cart === 0) ? pg_counter_required_add($product, $line_id) : array();

    return local_sale_ok(lang(array('string' => '{var:1} added to the cart.', 'vars' => array(local_sale_product_label($product)))), array('line_id' => $line_id, 'ask_date' => $ticket ? $line_id : 0) + $required);
}

/**
 * Why this many units of a product cannot join the cart: more than a line
 * takes, than it has product forms for or than the stock allows, or '' when
 * they can.
 *
 * @param array $product  local_sale_stock_error()'s keys, with id
 * @param int   $in_cart  units of the product already in the cart
 * @param int   $quantity units being added
 * @return array the sentence, and whether it names the product itself
 */
function local_sale_add_quantity_error($product, $in_cart, $quantity)
{
    $error = local_sale_add_qty_error($in_cart, $quantity);

    if ($error !== '') {
        return array($error, false);
    }

    // More pieces than a line has product forms for; a smaller stock speaks.
    $error = pg_product_form_quantity_refusals(array(array('product_id' => $product['id'], 'quantity' => $in_cart + $quantity)), 'staff')[0] ?? '';

    return ($error !== '') ? array($error, true) : array(local_sale_stock_error($product, $in_cart + $quantity), false);
}

/**
 * Why adding this many units would take the product's line past 9999, the
 * most a line's own box accepts, or '' when it would not. add_order_item()
 * adds to the line that is already there.
 *
 * @param int $in_cart   units of the product already in the cart
 * @param int $quantity  units being added
 * @return string
 */
function local_sale_add_qty_error($in_cart, $quantity)
{
    if (((int) $in_cart + (int) $quantity) > 9999) {
        return lang('This line can hold at most 9999.');
    }

    return '';
}

/**
 * A typed line quantity: a whole number from 0 (remove the line) to 9999.
 * Anything else (empty, a letter, a minus, 12,50, 99999) is null and refused
 * rather than read as 0, which removed the line, or cut to 9999 or 12.
 *
 * @param mixed $raw
 * @return int|null
 */
function local_sale_qty_input($raw)
{
    $raw = is_scalar($raw) ? trim((string) $raw) : '';

    if ((preg_match('/^\d{1,4}$/', $raw) !== 1)) {
        return null;
    }

    return (int) $raw;
}

/**
 * Set a line to an exact quantity; 0 removes it. An absolute figure rather
 * than +1/-1, so a request that arrives twice does no harm.
 *
 * @param int $item_id
 * @param mixed $quantity a whole number from 0 to 9999 (local_sale_qty_input())
 * @return array
 */
function local_sale_set_qty($item_id, $quantity)
{
    $order_id = local_sale_order_id();

    if ($order_id <= 0) {
        return local_sale_fail(lang('The cart is empty.'));
    }

    $item = db_item(
        "SELECT oi.id, oi.product_id, oi.product_name, oi.quantity, p.name, p.short_description, p.inventory, p.inventory_quantity, p.backorder
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.id = '" . (int) $item_id . "' AND oi.order_id = '" . $order_id . "'
         LIMIT 1"
    );

    if (!$item) {
        return local_sale_fail(lang('That line is no longer in the cart.'));
    }

    $quantity = local_sale_qty_input($quantity);

    if ($quantity === null) {
        $error = lang('The quantity must be a whole number from 1 to 9999.');

        return local_sale_fail($error, array('line_errors' => array((int) $item['id'] => $error), 'line_id' => (int) $item['id']));
    }

    if ($quantity <= 0) {
        db("DELETE FROM order_items WHERE id = '" . (int) $item['id'] . "' AND order_id = '" . $order_id . "'");
        $notice = pg_counter_required_removed($order_id, (int) $item['product_id'], (string) ($_SESSION['sessionusername'] ?? ''));

        return local_sale_ok(lang(array('string' => '{var:1} removed from the cart.', 'vars' => array(local_sale_product_label($item)))), array('level' => 'info', 'notice' => $notice));
    }

    // A gift card line issues one card per unit and a product form asked per
    // piece is asked up to a limit. The counter adds no gift card
    // (local_sale_product_refusal()); a line a cart held before that is still
    // held to the limit while it is lowered or removed.
    $error = pg_order_item_quantity_refusal($item['id'], $quantity, 'staff');

    if ($error !== '') {
        return local_sale_fail($error, array('line_errors' => array((int) $item['id'] => $error), 'line_id' => (int) $item['id']));
    }

    // Only a raise is held against the stock. A line above what the shelf
    // holds now (sold elsewhere since it was added) is lowered step by step
    // with the minus button; completing the sale still refuses it while it
    // is above (pg_local_order_line_errors()).
    if ($quantity > (int) $item['quantity']) {
        $others = local_sale_cart_qty($order_id, $item['product_id'], $item['id']);
        $stock_error = local_sale_stock_error($item, $others + $quantity);

        if ($stock_error === '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
            $stock_error = pg_counter_event_quantity_error($order_id, (int) $item['id'], $quantity);
        }

        if ($stock_error !== '') {
            return local_sale_fail($stock_error, array('line_errors' => array((int) $item['id'] => $stock_error), 'line_id' => (int) $item['id']));
        }
    }

    db("UPDATE order_items SET quantity = '" . $quantity . "' WHERE id = '" . (int) $item['id'] . "' AND order_id = '" . $order_id . "'");

    return local_sale_ok('', array('line_id' => (int) $item['id']));
}

/**
 * Empty the cart. The order stays open as an empty cart; nothing has left
 * the stock yet, so nothing is put back.
 *
 * @return array
 */
function local_sale_clear_cart()
{
    $order_id = local_sale_order_id();

    if ($order_id > 0) {
        db("DELETE FROM order_items WHERE order_id = '" . $order_id . "'");
    }

    unset($_SESSION['ecommerce']['local_sale_required']);

    return local_sale_ok(lang('The cart was emptied.'), array('level' => 'info'));
}

/**
 * Who the sale is for. Kept in the session, not on the order:
 * initialize_order() rewrites orders.contact_id to the operator's own
 * contact on every cart change, so the choice is applied once, when the sale
 * is completed. Nothing chosen means a walk-in sale.
 *
 * @return array|null  contact_id, account_id, label
 */
function local_sale_customer()
{
    $customer = $_SESSION['ecommerce']['local_sale_customer'] ?? null;

    if (!is_array($customer)) {
        return null;
    }

    $customer['contact_id'] = (int) ($customer['contact_id'] ?? 0);
    $customer['account_id'] = (int) ($customer['account_id'] ?? 0);
    $customer['label'] = (string) ($customer['label'] ?? '');
    $customer['name'] = (string) ($customer['name'] ?? $customer['label']);
    $customer['match_id'] = (int) ($customer['match_id'] ?? 0);
    $customer['separate'] = !empty($customer['separate']);

    if (($customer['contact_id'] <= 0) && ($customer['account_id'] <= 0)) {
        return null;
    }

    return $customer;
}

/**
 * Let go of the picked customer once a sale of this operator may not be made
 * to them any more (pg_local_order_customer()): the contact's groups or the
 * operator's changed while the cart stood. Completing the sale says so
 * (local_sale_account_stands()).
 *
 * @param array $user
 */
function local_sale_check_customer($user)
{
    $customer = local_sale_customer();

    if (!$customer || (pg_local_order_contact_scope_sql($user, 'contacts.id') === '')) {
        return;
    }

    $contact_id = $customer['contact_id'];

    if (($contact_id > 0) ? pg_local_order_contact_open($user, $contact_id) : (!local_sale_erp_on() || pg_local_order_account_open($user, $customer['account_id']))) {
        return;
    }

    unset($_SESSION['ecommerce']['local_sale_customer']);
    local_sale_drop_tax_exempt($customer);
    $_SESSION['ecommerce']['local_sale_customer_left'] = true;
}

/**
 * Whether the cart lost its customer and the operator was not told yet.
 *
 * @return bool
 */
function local_sale_customer_left()
{
    return !empty($_SESSION['ecommerce']['local_sale_customer_left']);
}

/**
 * The ERP account the sale would be billed to, without opening one: the
 * picked account, the account of the picked contact, or the walk-in account
 * when nobody is picked. 0 when none exists yet.
 *
 * @return int
 */
function local_sale_billing_account()
{
    if (!local_sale_erp_on()) {
        return 0;
    }

    $customer = local_sale_customer();

    if ($customer && ($customer['account_id'] > 0)) {
        return $customer['account_id'];
    }

    if ($customer && ($customer['contact_id'] > 0)) {
        return pg_contact_account_id($customer['contact_id']);
    }

    $walkin = defined('ERP_WALKIN_ACCOUNT_ID') ? (int) ERP_WALKIN_ACCOUNT_ID : 0;

    return (($walkin > 0) && ((int) db_value("SELECT COUNT(*) FROM erp_accounts WHERE id = '" . $walkin . "'") > 0)) ? $walkin : 0;
}

/**
 * The account whose agreed prices the cart's lines take: the picked
 * customer's, when it is one that buys (local_sale_account_buys()). 0 for a
 * walk-in sale. The store's own switch for agreed prices
 * (config.erp_storefront_account_prices) is about the site and is not asked.
 *
 * @return int
 */
function local_sale_price_account()
{
    if (!local_sale_erp_on() || !local_sale_customer()) {
        return 0;
    }

    $account_id = local_sale_billing_account();

    if ($account_id <= 0) {
        return 0;
    }

    $account = db_item("SELECT id, kind, status FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

    return local_sale_account_buys($account, defined('ERP_WALKIN_ACCOUNT_ID') ? (int) ERP_WALKIN_ACCOUNT_ID : 0) ? $account_id : 0;
}

/**
 * The line under the customer that says whose agreed prices the cart is at,
 * '' when no line got one.
 *
 * @param array $lines  local_sale_lines()
 * @param array $user
 * @return string plain text
 */
function local_sale_agreed_text($lines, $user)
{
    if (!in_array(true, array_column($lines, 'agreed'), true)) {
        return '';
    }

    if (local_sale_on_match() && !local_sale_can_erp($user)) {
        return lang('Agreed prices of the firm\'s account apply.');
    }

    $title = (string) db_value("SELECT title FROM erp_accounts WHERE id = '" . local_sale_price_account() . "' LIMIT 1");

    return lang(array('string' => 'Agreed prices of {var:1} apply.', 'vars' => array($title)));
}

/**
 * What the operator said about tax on this sale (true: exempt), null while
 * nobody touched the switch. Kept in the session like the customer.
 *
 * @return bool|null
 */
function local_sale_tax_exempt_switched()
{
    $said = $_SESSION['ecommerce']['local_sale_tax_exempt'] ?? null;

    return is_array($said) ? !empty($said['on']) : null;
}

/**
 * Whether the sale on the till is without tax (pg_local_order_tax_exempt()).
 *
 * @return bool
 */
function local_sale_tax_exempt()
{
    $customer = local_sale_customer();

    return pg_local_order_tax_exempt($customer ? $customer['contact_id'] : 0, local_sale_tax_exempt_switched());
}

/**
 * The "Tax-Exempt" switch: every line's tax is off, or back on, at once.
 * Whoever may sell may use it; who did is kept for the sale's log line.
 *
 * @param array $user
 * @param bool  $on
 * @return array
 */
function local_sale_set_tax_exempt($user, $on)
{
    $customer = local_sale_customer();
    $refusal = $on ? pg_local_order_exempt_refusal($customer ? $customer['contact_id'] : 0) : '';

    if ($refusal !== '') {
        return local_sale_fail($refusal, array('level' => 'warning'));
    }

    $_SESSION['ecommerce']['local_sale_tax_exempt'] = array('on' => (bool) $on, 'by' => (string) ($user['username'] ?? ''));

    return local_sale_ok($on ? lang('Tax-exempt: no tax is taken on this sale.') : lang('Tax is taken on this sale again.'), array('level' => 'info'));
}

/**
 * The exemption belongs to the buyer it was switched on for: it goes when
 * that buyer is replaced or removed. The first customer picked on a walk-in
 * sale keeps it, as the switch may be turned on before the name is found.
 *
 * @param array|null $before local_sale_customer() before the change
 * @return string a sentence for the operator, '' when nothing was dropped
 */
function local_sale_drop_tax_exempt($before)
{
    $after = local_sale_customer();

    // Switched off with no customer yet says nothing of the first one's
    // certificate.
    if (!$before && (local_sale_tax_exempt_switched() === false)) {
        unset($_SESSION['ecommerce']['local_sale_tax_exempt']);
    }

    if (!$before || ($after && ($after['contact_id'] === $before['contact_id']) && ($after['account_id'] === $before['account_id']))) {
        return '';
    }

    $was_on = (local_sale_tax_exempt_switched() === true);
    unset($_SESSION['ecommerce']['local_sale_tax_exempt']);

    return $was_on ? ' ' . lang('Tax-exempt was switched off with the customer before.') : '';
}

/**
 * Whether the sale is billed to the account that holds the picked contact's
 * tax number, the contact having none of its own (pg_local_order_customer()).
 *
 * @return bool
 */
function local_sale_on_match()
{
    $customer = local_sale_customer();

    return $customer && ($customer['match_id'] > 0) && !$customer['separate'];
}

/**
 * "Open a separate account" and back: the picked contact's sale leaves the
 * account of its tax number, or returns to it. The choice is kept with the
 * customer in the session until the sale is completed.
 *
 * @param array $user
 * @param bool  $separate
 * @return array
 */
function local_sale_set_separate($user, $separate)
{
    if (!local_sale_can_erp($user)) {
        return local_sale_fail(lang('Access denied.'));
    }

    $customer = local_sale_customer();

    if (!$customer || ($customer['match_id'] <= 0)) {
        return local_sale_fail(lang('That customer could not be found.'));
    }

    $_SESSION['ecommerce']['local_sale_customer'] = pg_local_order_customer($user, $customer['contact_id'], 0, $separate);

    return local_sale_ok($separate
        ? lang('A separate account is opened when the sale is invoiced.')
        : lang('The sale is billed to the account that already has this tax number.'), array('customer_changed' => true, 'level' => 'info'));
}

/**
 * Read the picked contact's account again as the sale is completed: the
 * account of its tax number may have been closed, or a second one opened,
 * since the contact was picked. A customer the cart lost
 * (local_sale_check_customer()) is said here too, once.
 *
 * @return bool  false when the account is another one now, kept in the session
 */
function local_sale_account_stands()
{
    if (local_sale_customer_left()) {
        unset($_SESSION['ecommerce']['local_sale_customer_left']);
        return false;
    }

    $customer = local_sale_customer();

    if (!$customer || ($customer['contact_id'] <= 0) || (($customer['account_id'] > 0) && ($customer['match_id'] <= 0))) {
        return true;
    }

    $now = pg_local_order_customer_read($customer['contact_id'], 0, $customer['separate']);

    if (($now === null) || ($now['account_id'] === $customer['account_id'])) {
        return true;
    }

    $_SESSION['ecommerce']['local_sale_customer'] = $now;

    return false;
}

/**
 * @param array $user
 * @param int   $contact_id
 * @param int   $account_id
 * @param bool  $separate  not to the account that holds the contact's tax number
 * @return array
 */
function local_sale_set_customer($user, $contact_id, $account_id, $separate = false)
{
    $before = local_sale_customer();
    $customer = pg_local_order_customer($user, $contact_id, $account_id, $separate);

    if ($customer === null) {
        return local_sale_fail(lang('That customer could not be found.'));
    }

    $label = $customer['name'];
    $_SESSION['ecommerce']['local_sale_customer'] = $customer;
    unset($_SESSION['ecommerce']['local_sale_customer_left']);

    return local_sale_ok(lang(array('string' => 'Customer: {var:1}', 'vars' => array($label))) . local_sale_drop_tax_exempt($before), array('customer_changed' => true, 'level' => 'info'));
}

/**
 * The billing name a completed counter sale is written with: the picked
 * contact's first and last name and company, else the picked account's
 * title as the company; empty for a walk-in sale.
 *
 * @param array|null $customer local_sale_customer()
 * @return array first_name, last_name, company
 */
function local_sale_billing_name($customer)
{
    $name = array('first_name' => '', 'last_name' => '', 'company' => '');

    if (!is_array($customer)) {
        return $name;
    }

    if ((int) $customer['contact_id'] > 0) {
        $contact = db_item("SELECT first_name, last_name, company FROM contacts WHERE id = '" . (int) $customer['contact_id'] . "' LIMIT 1");

        if ($contact) {
            return array(
                'first_name' => (string) $contact['first_name'],
                'last_name'  => (string) $contact['last_name'],
                'company'    => (string) $contact['company'],
            );
        }
    }

    $name['company'] = trim((string) $customer['label']);

    return $name;
}

function local_sale_clear_customer()
{
    $before = local_sale_customer();
    unset($_SESSION['ecommerce']['local_sale_customer'], $_SESSION['ecommerce']['local_sale_customer_left']);

    return local_sale_ok(lang('Walk-in sale: no customer is recorded on the order.') . local_sale_drop_tax_exempt($before), array('customer_changed' => true, 'level' => 'info'));
}

/**
 * Open an account from the counter with the little a cashier can ask for -
 * a name, and a phone, e-mail or tax number if the buyer offers one - and
 * pick it for the sale. The checks and the save are the document screens'
 * (erp_account_quick_create(), includes/erp/account_quick.php).
 *
 * @param array $user
 * @param array $data  title, is_person, tax_number, phone, email
 * @return array
 */
function local_sale_quick_account($user, $data)
{
    if (!local_sale_can_erp($user) || !function_exists('erp_account_quick_create')) {
        return local_sale_fail(lang('Access denied.'));
    }

    // The counter opens customers only; whatever kind was posted is ignored.
    $data['kind'] = 'customer';
    $created = erp_account_quick_create($user, $data, true);

    if (!$created['success']) {
        return local_sale_fail($created['error'], !empty($created['field_errors']) ? array('field_errors' => $created['field_errors']) : array());
    }

    $before = local_sale_customer();
    $_SESSION['ecommerce']['local_sale_customer'] = array('contact_id' => 0, 'account_id' => (int) $created['id'], 'label' => $created['title']);
    unset($_SESSION['ecommerce']['local_sale_customer_left']);

    return local_sale_ok(lang(array('string' => 'Account “{var:1}” opened and picked for this sale.', 'vars' => array($created['title']))) . local_sale_drop_tax_exempt($before), array('customer_changed' => true));
}

/**
 * The condition, to append to a search of contacts, that finds a contact by
 * the ERP account it is linked to: by the title, e-mail address or phone
 * number of an active customer account, by the tax number of any. Its own
 * card may hold none of them. Only an account the contact's card names too:
 * the number alone does not say whose it is (includes/fn/contact_account.php).
 *
 * @param string $column  the contact id column of the caller's query
 * @param string $text    what was typed
 * @return string
 */
function local_sale_account_or_sql($column, $text)
{
    $like = escape(escape_like(mb_substr((string) $text, 0, 100)));

    return " OR " . $column . " IN (SELECT card.id FROM erp_accounts a JOIN contacts card ON (card.id = a.contact_id) AND (card.erp_account_id = a.id) WHERE ("
        . "(a.status = 'active' AND a.kind IN ('customer', 'both') AND (a.title LIKE '%" . $like . "%' OR a.email LIKE '%" . $like . "%'"
        . pg_email_search_or_sql(array('a.email'), $text) . pg_phone_search_or_sql(array('a.phone'), $text) . "))"
        . erp_tax_number_search_or_sql('a.tax_number', $text) . "))";
}

/**
 * The second line of a contact in the customer search: company, e-mail
 * address, phone and state of the card, then the account the sale is billed
 * to. What the row already says is left out. Pure.
 *
 * @param array  $row      the contact
 * @param string $name     the first line
 * @param string $account  the account's title, '' for none
 * @param string $text     what was typed
 * @return string
 */
function local_sale_contact_row_sub($row, $name, $account, $text)
{
    $parts = array_diff(array(
        trim((string) $row['company']),
        trim((string) $row['email_address']),
        pg_phone_search_shown($row, array('mobile_phone', 'business_phone', 'home_phone'), $text),
        trim((string) $row['business_state']),
    ), array($name, ''));
    $parts[] = local_sale_contact_account_text($account, array_merge($parts, array($name)));

    return implode(' · ', array_diff($parts, array('')));
}

/**
 * How a contact's row in a search names the ERP account the contact is linked
 * to; '' when the row already says that title. Pure.
 *
 * @param string $account  the account's title, '' for none
 * @param array  $said     what the row says of the contact: name, company
 * @return string
 */
function local_sale_contact_account_text($account, $said)
{
    $account = trim((string) $account);

    return (($account === '') || in_array($account, $said, true)) ? '' : lang('Ledger account') . ': ' . $account;
}

/**
 * Whether what was typed in the customer search is the tax number of an
 * account, for who may open accounts here: a second one of that number is
 * refused, so the search does not offer it. An account of a contact the sale
 * may not be made to counts as one that is not there
 * (pg_local_order_customer()).
 *
 * @param array  $user
 * @param string $text
 * @return array  held (bool), note (what to do when the search does not list
 *                the account, '' when it does)
 */
function local_sale_number_held($user, $text)
{
    $none = array('held' => false, 'note' => '');

    // A number the search does not look for (too short) is a name.
    if (!local_sale_can_erp($user) || (erp_tax_number_search_key($text) === '')) {
        return $none;
    }

    $accounts = array_values(array_filter(erp_accounts_by_tax_number($text), function ($account) use ($user) {
        return ((int) $account['contact_id'] <= 0) || pg_local_order_contact_open($user, (int) $account['contact_id']);
    }));

    if (!$accounts) {
        return $none;
    }

    foreach ($accounts as $account) {
        if (erp_account_number_unlisted($account, true) === '') {
            return array('held' => true, 'note' => '');
        }
    }

    return array('held' => true, 'note' => erp_account_number_taken_text($accounts, true));
}

/**
 * The account a walk-in sale is billed to. The one named on the ERP card
 * when it exists; otherwise one is opened ("Retail customer", or the
 * existing account of that name in any panel language) and named on the card, so a counter sale is
 * never left without an invoice because a setting was never filled in.
 *
 * @param int $user_id
 * @return int  0 when the ERP cannot hold one
 */
function local_sale_walkin_account($user_id = 0)
{
    static $opened = 0;

    if ($opened > 0) {
        return $opened;
    }

    $walkin = defined('ERP_WALKIN_ACCOUNT_ID') ? (int) ERP_WALKIN_ACCOUNT_ID : 0;

    if (($walkin > 0) && ((int) db_value("SELECT COUNT(*) FROM erp_accounts WHERE id = '" . $walkin . "'") > 0)) {
        return $walkin;
    }

    if (!local_sale_erp_on() || !waf_table_has_column('config', 'erp_walkin_account_id')) {
        return 0;
    }

    $title = lang('Retail customer');
    $account_id = (int) db_value("SELECT id FROM erp_accounts WHERE title IN ('" . implode("', '", array_map('escape', pg_lang_wordings('Retail customer'))) . "') AND kind IN ('customer', 'both') AND status = 'active' ORDER BY (title = '" . escape($title) . "') DESC, id ASC LIMIT 1");

    if ($account_id <= 0) {
        $saved = erp_account_save(array('kind' => 'customer', 'title' => $title, 'is_person' => true, 'created_by' => (int) $user_id));
        if (empty($saved['success'])) {
            return 0;
        }
        $account_id = (int) $saved['id'];
    }

    db("UPDATE config SET erp_walkin_account_id = '" . $account_id . "'");
    log_activity(lang(array('string' => 'Walk-in sales account set to “{var:1}” by the first counter sale that needed one.', 'vars' => array($title))));

    $opened = $account_id;

    return $account_id;
}

/**
 * The next order number, taken the way submit_order.php takes it.
 *
 * @return int|false
 */
function local_sale_next_order_number()
{
    if (!mysqli_query(db::$con, "LOCK TABLES next_order_number WRITE")) {
        return false;
    }

    $number = false;
    $result = mysqli_query(db::$con, "SELECT next_order_number FROM next_order_number");

    if ($result && (mysqli_num_rows($result) > 0)) {
        $row = mysqli_fetch_assoc($result);
        $number = (int) $row['next_order_number'];
    } elseif ($result && mysqli_query(db::$con, "INSERT INTO next_order_number VALUES (1)")) {
        $number = 1;
    }

    if (($number !== false) && !mysqli_query(db::$con, "UPDATE next_order_number SET next_order_number = next_order_number + 1")) {
        $number = false;
    }

    mysqli_query(db::$con, "UNLOCK TABLES");

    return $number;
}

/**
 * The payment methods the counter offers. 'later' records no money.
 *
 * @return array  code => label
 */
function local_sale_methods()
{
    return array(
        'cash' => lang('Cash'),
        'card' => lang('Card'),
        'transfer' => lang('Bank transfer'),
        'cheque' => lang('Cheque'),
        'other' => lang('Other'),
        'later' => lang('Collect later'),
        'split' => lang('Split payment'),
    );
}

/**
 * The names of the ways of paying as an operator reads them. Where no money
 * is recorded, 'cash' only says it was taken now, whichever way.
 *
 * @param bool $can_record local_sale_can_record(); true with the ERP off
 * @return array  code => label
 */
function local_sale_method_labels($can_record)
{
    return $can_record ? local_sale_methods() : array_replace(local_sale_methods(), array('cash' => lang('Paid now')));
}

/**
 * The ways of paying the payment card offers as buttons. Where no money is
 * recorded (no cash right, or no till set up) the operator says whether the
 * buyer pays now or later, which decides the credit limit, the paid access
 * and the reminders. Pure.
 *
 * @param bool $erp        local_sale_erp_on()
 * @param bool $can_record local_sale_can_record()
 * @return array  code => icon, none with the ERP off
 */
function local_sale_pay_choices($erp, $can_record)
{
    if (!$erp) {
        return array();
    }

    return $can_record
        ? array('cash' => 'bi-cash-coin', 'card' => 'bi-credit-card', 'transfer' => 'bi-bank', 'later' => 'bi-hourglass-split')
        : array('cash' => 'bi-cash-coin', 'later' => 'bi-hourglass-split');
}

/**
 * The way of paying a sale starts from: the remembered one, and cash
 * ("Paid now") where no money is recorded, as another way remembered from
 * before has no button there. Pure.
 *
 * @param string $remembered the session's local_sale_next_method()
 * @param bool   $can_record local_sale_can_record(); true with the ERP off
 * @return string
 */
function local_sale_start_method($remembered, $can_record)
{
    $method = local_sale_next_method($remembered);

    return ($can_record && isset(local_sale_methods()[$method])) ? $method : 'cash';
}

/**
 * The parts of a split payment as the screen sent them: two at most, each a
 * way of paying, a till and an amount in kurus. What is left of the total
 * stays on the account. In a currency without decimals each part counts as
 * whole units; parts that only their rounding takes past the total are held
 * to it.
 *
 * @param mixed $raw    JSON text or an array
 * @param int   $total  The sale's total, kurus
 * @return array ['parts' => [['method', 'till', 'amount']], 'error' => string]
 */
function local_sale_split_parts($raw, $total)
{
    $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
    $allowed = array('cash', 'card', 'transfer', 'cheque', 'other');
    $parts = array();
    $sum = 0;
    $sent = 0;

    foreach (is_array($decoded) ? array_slice($decoded, 0, 2) : array() as $part) {
        $given = (int) ($part['amount'] ?? 0);
        $sent += max(0, $given);
        $amount = pg_local_order_round($given);

        if ((pg_local_order_round($sent) <= (int) $total) && ($sum + $amount > (int) $total)) {
            $amount = (int) $total - $sum;
        }

        if ($amount <= 0) {
            continue;
        }

        $method = (string) ($part['method'] ?? '');
        $till = (int) ($part['till'] ?? 0);

        if (!in_array($method, $allowed, true)) {
            return array('parts' => array(), 'error' => lang('Choose how each part is paid.'));
        }

        if (($till <= 0) || ((int) db_value("SELECT COUNT(*) FROM erp_cash_accounts WHERE id = '" . $till . "' AND is_active = 1") === 0)) {
            return array('parts' => array(), 'error' => lang('Choose a till or bank account for each part.'));
        }

        $parts[] = array('method' => $method, 'till' => $till, 'amount' => $amount);
        $sum += $amount;
    }

    if (empty($parts)) {
        return array('parts' => array(), 'error' => lang('Enter the amount of at least one part.'));
    }

    // A cash part typed as the coins that are handed over stands for what the
    // other part leaves of the total.
    foreach ($parts as $index => $part) {
        $exact = (int) $total - ($sum - $part['amount']);

        if (($part['method'] === 'cash') && ($exact > 0) && ($exact !== $part['amount']) && (pg_cash_rounding($exact) === $part['amount'])) {
            $parts[$index]['amount'] = $exact;
            $sum = (int) $total;
        }
    }

    if ($sum > (int) $total) {
        return array('parts' => array(), 'error' => lang('The parts add up to more than the total.'));
    }

    return array('parts' => $parts, 'error' => '');
}

/**
 * How much a cash payment falls short of the total, in kurus, or 0: when the
 * way of paying is not cash, the Received box was left empty (no change to
 * work out, the whole total taken) or covers the total.
 *
 * @param string $method   the way of paying
 * @param int    $received the Received box, kurus
 * @param int    $total    the sale's total, kurus
 * @return int
 */
function local_sale_cash_short($method, $received, $total)
{
    if (((string) $method !== 'cash') || ((int) $received <= 0)) {
        return 0;
    }

    return max(0, (int) $total - (int) $received);
}

/**
 * Why a till cannot take the money of a counter sale, which is always in the
 * store's base currency, or '' when it can: the refusal its receipt would
 * meet once the sale is complete.
 *
 * @param array     $till  erp_cash_accounts row: id, currency
 * @param bool|null $fx_on null asks erp_fx_enabled()
 * @return string
 */
function local_sale_till_refusal($till, $fx_on = null)
{
    $fx_on = ($fx_on === null) ? erp_fx_enabled() : $fx_on;
    $base = erp_base_currency();

    return erp_receipt_till_currency_refusal(erp_till_money_currency($till, $fx_on), $base, $base, $fx_on);
}

/**
 * Tills and bank accounts the money of a sale can go to; one kept in a
 * foreign currency takes none of it.
 *
 * @return array
 */
function local_sale_tills()
{
    if (!local_sale_erp_on()) {
        return array();
    }

    $tills = (array) db_items("SELECT id, name, kind, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");

    return array_values(array_filter($tills, function ($till) {
        return local_sale_till_refusal($till) === '';
    }));
}

/**
 * The sale this session completed last, for a screen that still shows its
 * cart: the answer was lost on the way (a phone on a weak line), and an empty
 * cart alone would have the same order written a second time.
 *
 * @param int $cart_id  the cart the screen names
 * @return array|null  the result pg_local_order_complete() gave, null when
 *                     that cart is not the one or a new one was begun since
 */
function local_sale_finished($cart_id)
{
    $finished = $_SESSION['ecommerce']['local_sale_finished'] ?? null;

    if (((int) $cart_id <= 0) || !is_array($finished) || ((int) ($finished['cart_id'] ?? 0) !== (int) $cart_id) || (local_sale_order_id() > 0)) {
        return null;
    }

    return is_array($finished['result'] ?? null) ? $finished['result'] : null;
}

/**
 * Complete the sale in the counter's cart: the session's cart order and the
 * picked customer go to pg_local_order_complete() (includes/fn/local_order.php),
 * which the external API's POST /orders shares. What the session keeps is
 * settled here: the cart and the customer are let go once the order is
 * claimed, and the till and the way of paying are remembered for the next
 * sale.
 *
 * @param array $user
 * @param array $input  pay_method, pay_till, received (kuruş, display only), pay_parts, credit_seen, limit_seen
 * @return array
 */
function local_sale_complete($user, $input)
{
    // Pressed again because the answer never arrived: the sale is written.
    $finished = local_sale_finished((int) ($input['cart_id'] ?? 0));

    if ($finished !== null) {
        return local_sale_ok('', array('result' => $finished));
    }

    if (!local_sale_account_stands()) {
        return local_sale_fail(lang('The account this sale is billed to changed meanwhile. Check the customer and complete the sale again.'), array('level' => 'warning', 'customer_changed' => true));
    }

    $cart_id = local_sale_order_id();
    $input['price_account_id'] = local_sale_price_account();
    $input['tax_exempt'] = local_sale_tax_exempt_switched();
    $left_out = pg_counter_required_left_out($cart_id);
    $res = pg_local_order_complete($user, local_sale_order_id(), local_sale_customer(), $input);

    if (!$res['ok']) {
        // Completed meanwhile (a second tab, a double click): the cart is gone.
        if ($res['code'] === 'completed') {
            unset($_SESSION['ecommerce']['local_sale_order_id']);
        }

        return $res;
    }

    if (!empty($res['result']['tax_exempt'])) {
        local_sale_log_tax_exempt($res['result'], (string) ($_SESSION['ecommerce']['local_sale_tax_exempt']['by'] ?? ''));
    }

    pg_counter_required_log($res['result'], $left_out, (string) ($user['username'] ?? ''));

    unset($_SESSION['ecommerce']['local_sale_order_id']);
    unset($_SESSION['ecommerce']['local_sale_customer']);
    unset($_SESSION['ecommerce']['local_sale_tax_exempt']);
    unset($_SESSION['ecommerce']['local_sale_required']);

    $_SESSION['ecommerce']['local_sale_finished'] = array('cart_id' => $cart_id, 'result' => $res['result']);

    // What the operator picked is remembered for the next sale: the till and
    // the way people pay rarely change between two customers.
    $pay_method = (string) $res['result']['method'];
    $_SESSION['ecommerce']['local_sale_payment'] = array(
        'method' => local_sale_next_method($pay_method),
        'till' => (int) ($input['pay_till'] ?? 0),
        'switched' => (local_sale_next_method($pay_method) !== $pay_method),
    );

    return $res;
}

/**
 * A sale without tax leaves its line in the Site Log and in the audit trail,
 * with the person who switched the tax off, or the customer's certificate.
 *
 * @param array  $result pg_local_order_complete()'s result
 * @param string $by     the user name of that person, '' where nobody switched it
 */
function local_sale_log_tax_exempt($result, $by)
{
    // Nobody touched the switch: the customer's certificate had it on.
    log_activity(pg_log_lang(array(
        'string' => ($by === '')
            ? 'Order ({var:1}) was sold at the counter without tax: the customer has a tax exemption certificate.'
            : 'Order ({var:1}) was sold at the counter without tax: Tax-exempt was switched on.',
        'vars' => array((string) $result['order_number']),
    )), ($by !== '') ? $by : ($_SESSION['sessionusername'] ?? ''));

    pg_audit_record('create', 'orders', (int) $result['order_id']);
}

/**
 * The way of paying the next sale starts from. A split and "Collect later"
 * belong to this buyer (the amount left owed on their account), and the next
 * sale starts with no customer: it starts from cash instead, so a walk-in
 * buyer's money is not left unrecorded and owed by the walk-in account.
 *
 * @param string $method the way this sale was paid
 * @return string
 */
function local_sale_next_method($method)
{
    return in_array((string) $method, array('split', 'later'), true) ? 'cash' : (string) $method;
}

/**
 * The till the next sale starts on: the remembered one, unless the way of
 * paying went back to another ('split' to cash) and that till cannot hold it.
 * Else the first till of the kind, so cash is not recorded at the bank only
 * because the bank account stands first. Pure.
 *
 * @param array  $tills    local_sale_tills()
 * @param string $method   the way of paying the sale starts from
 * @param int    $wanted   the remembered till, 0 for none
 * @param bool   $switched whether the method is not the last sale's own
 * @return int  0 without a till
 */
function local_sale_start_till(array $tills, $method, $wanted, $switched)
{
    // The same table as add_order.js (tillKinds).
    $kinds = array(
        'cash' => array('cash'),
        'card' => array('pos', 'credit_card', 'bank'),
        'transfer' => array('bank'),
        'cheque' => array('cash', 'bank'),
        'other' => array('cash', 'bank', 'pos', 'credit_card'),
    );
    $kinds = $kinds[$method] ?? $kinds['other'];

    foreach ($tills as $till) {
        if (((int) $till['id'] === (int) $wanted) && (!$switched || in_array($till['kind'], $kinds, true))) {
            return (int) $till['id'];
        }
    }

    foreach ($kinds as $kind) {
        foreach ($tills as $till) {
            if ($till['kind'] === $kind) {
                return (int) $till['id'];
            }
        }
    }

    return $tills ? (int) $tills[0]['id'] : 0;
}

/**
 * Issue the invoice of a completed counter sale that has none - the retry
 * after a failed attempt, or an older sale from before every sale was
 * invoiced.
 *
 * @param array $user
 * @param int   $order_id
 * @return array
 */
function local_sale_issue_invoice($user, $order_id)
{
    if (!local_sale_erp_on()) {
        return local_sale_fail(lang('The ERP module is not switched on.'));
    }

    $order = db_item("SELECT id, type, status, order_number, contact_id, erp_account_id, erp_invoice_id FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!$order || ((string) $order['type'] !== 'local') || ((string) $order['status'] !== 'complete')) {
        return local_sale_fail(lang('Order not found.'));
    }

    if ((int) $order['erp_invoice_id'] > 0) {
        return local_sale_fail(lang('This order has already been invoiced.'), array('level' => 'info'));
    }

    if (((int) $order['erp_account_id'] <= 0) && ((int) $order['contact_id'] <= 0)) {
        $walkin = local_sale_walkin_account((int) $user['id']);
        if ($walkin > 0) {
            db("UPDATE orders SET erp_account_id = '" . $walkin . "' WHERE id = '" . (int) $order['id'] . "'");
        }
    }

    $made = erp_invoice_from_order((int) $order['id'], array('created_by' => (int) $user['id']));

    if (empty($made['success'])) {
        return local_sale_fail(lang(array('string' => 'The invoice was not issued: {var:1}', 'vars' => array((string) $made['error']))));
    }

    return local_sale_ok(lang(array('string' => 'Invoice {var:1} created.', 'vars' => array($made['full_number']))), array('invoice_id' => (int) $made['invoice_id']));
}

/* ---------------------------------------------------------------------
   HTML
   --------------------------------------------------------------------- */

/**
 * An amount for the screen, as HTML. With the ERP on the till writes it the
 * way the ERP's screens and documents do, in the panel's language
 * (erp_money_out(): 1.234,56 in Turkish, 1,234.56 in English), so the till
 * and the invoice it produces read alike; the store's e-commerce format
 * (prepare_amount()) otherwise.
 *
 * @param int $kurus
 * @return string
 */
function local_sale_money($kurus)
{
    if (local_sale_erp_on() && function_exists('erp_money_out')) {
        return h(erp_money_out((int) $kurus));
    }

    return prepare_amount(((int) $kurus) / 100);
}

/**
 * The separators local_sale_money() writes with, for the screen's script,
 * which formats the change and the quick amounts itself.
 *
 * @return array  decimal, thousands
 */
function local_sale_number_separators()
{
    if (local_sale_erp_on() && function_exists('erp_number_separators')) {
        return erp_number_separators();
    }

    // prepare_amount() writes with the site language's separators.
    return pg_number_separators();
}

/**
 * The hint of an empty amount box: 0.00, with a third decimal in a currency
 * counted in thousandths.
 *
 * @return string
 */
function local_sale_amount_hint()
{
    return '0' . local_sale_number_separators()['decimal'] . str_repeat('0', max(2, pg_currency_written_decimals(pg_shop_currency_code())));
}

/**
 * The same amount as plain text, for JSON a script puts in with
 * textContent: the currency symbol is stored as an HTML entity (&#8378;).
 *
 * @param int $kurus
 * @return string
 */
function local_sale_money_text($kurus)
{
    return html_entity_decode(local_sale_money($kurus), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * "e-Invoice" or "e-Archive" for the account the invoice goes to, or '' when
 * no e-document provider is set up and the word would promise nothing.
 *
 * @param int $account_id
 * @return string
 */
function local_sale_doc_type_label($account_id)
{
    if (!local_sale_erp_on() || !function_exists('erp_edoc_active') || (erp_edoc_active() === '')) {
        return '';
    }

    $einvoice = ((int) $account_id > 0) ? (int) db_value("SELECT einvoice_user FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1") : 0;

    return ($einvoice === 1) ? lang('e-Invoice') : lang('e-Archive');
}

/**
 * That the days of several pieces add up for the sale's one customer. Pure
 * but for lang() and the site's number format.
 *
 * @param array $row pg_order_access_quantity_rows() item
 * @return string plain text
 */
function local_sale_adds_up_text(array $row)
{
    $vars = array(pg_format_number($row['quantity'], 0), pg_format_number($row['days'], 0));

    return ($row['kind'] === 'membership')
        ? lang(array('string' => '{var:1} × {var:2} days of membership, all for this one customer', 'vars' => $vars))
        : lang(array('string' => '{var:1} × {var:2} days of access, all for this one customer', 'vars' => $vars));
}

/**
 * What a cart line says of its product under the stock: the day a pre-order
 * ships from, as nobody at the till can hand it over, that the product's form
 * (a check of the buyer's age) is theirs to ask, and that the days of several
 * pieces of a membership or an access add up for the sale's one customer, as
 * the site's cart says it (pg_order_access_quantity_line()).
 *
 * @param array $line      product_id, form (products.form), quantity and what
 *                         the product gives (pg_order_access_quantity_rows())
 * @param array $preorders pg_preorder_labels()
 * @return string HTML
 */
function local_sale_line_notes_html(array $line, array $preorders)
{
    $notes = array_filter(array(
        (string) ($preorders[(int) $line['product_id']] ?? ''),
        ((int) ($line['form'] ?? 0) === 1) ? lang('Has a product form, which is not filled in here.') : '',
    ), 'strlen');

    if ((int) ($line['quantity'] ?? 0) > 1) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');

        foreach (pg_order_access_quantity_rows(array($line)) as $row) {
            $notes[] = local_sale_adds_up_text($row);
        }
    }

    return implode('', array_map(function ($note) {
        return '<span class="pg-sale-psub">' . h($note) . '</span>';
    }, $notes));
}

/**
 * The rows of the cart table. Both views' figures are printed and the
 * stylesheet shows one set: the till view reads prices with VAT, the
 * document view without it.
 *
 * @param array $lines
 * @param array $line_errors  item id => message
 * @param int   $flash_id     the line that just changed
 * @return string
 */
function local_sale_render_rows($lines, $line_errors = array(), $flash_id = 0)
{
    if (empty($lines)) {
        return '<tr class="pg-sale-empty-row"><td colspan="9"><div class="pg-sale-empty">'
            . '<i class="bi bi-upc-scan" aria-hidden="true"></i>'
            . '<strong>' . lang('Cart is empty.') . '</strong>'
            . '<span>' . lang('Scan a barcode or type a product name. The scanner works without clicking the box first.') . '</span>'
            . '</div></td></tr>';
    }

    $output = '';
    $number = 0;

    // A picture deleted in the File Manager leaves image_name behind; the
    // row then keeps the placeholder.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $lines = pg_product_rows_pictures_shown($lines);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    $sold = pg_counter_event_sold(array_column($lines, 'product_id'));
    $preorders = pg_preorder_labels(array_column($lines, 'product_id'), false);

    $stocks = local_sale_products_stock(array_filter($lines, function ($line) {
        return (int) $line['inventory'] === 1;
    }));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
    $preorders += pg_counter_cart_labels($lines, $stocks, pg_preorder_today());

    foreach ($lines as $key => $line) {
        $number++;
        $id = (int) $line['id'];
        $tracked = ((int) $line['inventory'] === 1);
        $stock = $stocks[$key] ?? 0;
        $at_limit = $tracked && ((int) ($line['backorder'] ?? 0) !== 1) && ((int) $line['quantity'] >= $stock);
        $error = isset($line_errors[$id]) ? (string) $line_errors[$id] : '';
        $label = local_sale_product_label($line);

        $image = ((string) ($line['image_name'] ?? '') !== '')
            ? '<img class="pg-sale-thumb" src="' . h(pg_image_panel_thumb_url(pg_file_page_address($line['image_name']))) . '" alt="" loading="lazy" width="40" height="40">'
            : '<span class="pg-sale-thumb" aria-hidden="true"><i class="bi bi-box-seam"></i></span>';

        // The code under the name, unless the code is the name or the
        // product is gone.
        $code = trim((string) $line['name']);
        $sub = (($code !== '') && ($code !== $label)) ? '<span class="font-monospace">' . h($code) . '</span>' : '';
        if ($tracked) {
            $sub .= (($sub !== '') ? ' · ' : '') . h(lang(array('string' => 'In stock: {var:1}', 'vars' => array($stock))));
            if ($at_limit) {
                $sub .= ' · <span class="fg-emphasis-danger">' . lang('at the limit') . '</span>';
            }
        }

        // The list price struck through before an agreed one.
        $list = !empty($line['agreed'])
            ? '<del class="fg-secondary fw-normal me-1"><span class="pg-kasa-inline">' . local_sale_money($line['unit_list_till']) . '</span><span class="pg-belge-inline">' . local_sale_money($line['unit_list']) . '</span></del>'
            : '';

        $classes = trim((($flash_id === $id) ? 'pg-sale-flash ' : '') . (($error !== '') ? 'pg-sale-line-error' : ''));

        $output .= '<tr data-line="' . $id . '"' . (($classes !== '') ? ' class="' . $classes . '"' : '') . '>'
            . '<td class="pg-sale-c-thumb pg-kasa">' . $image . '</td>'
            . '<td class="pg-sale-c-no pg-belge">' . $number . '</td>'
            . '<td class="pg-sale-c-name"><span class="pg-sale-pname">' . h($label) . '</span><span class="pg-sale-psub">' . $sub . '</span>' . local_sale_line_notes_html($line, $preorders) . pg_counter_event_line_html($line, $sold, $label) . pg_counter_required_text($line)
                . '<span class="pg-sale-unit-inline">' . $list . '<span class="pg-kasa-inline">' . local_sale_money($line['unit_till']) . '</span><span class="pg-belge-inline">' . local_sale_money($line['unit_net']) . '</span> / ' . lang('each') . '</span></td>'
            . '<td class="pg-sale-c-qty"><span class="pg-sale-step">'
                . '<button type="button" class="no-submit" data-sale-dec="' . $id . '" aria-label="' . h(lang('Decrease')) . '"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>'
                . '<input type="text" inputmode="numeric" value="' . (int) $line['quantity'] . '" data-sale-qty="' . $id . '" aria-label="' . h(lang(array('string' => 'Quantity of {var:1}', 'vars' => array($label)))) . '">'
                . '<button type="button" class="no-submit" data-sale-inc="' . $id . '" aria-label="' . h(lang('Increase')) . '"' . ($at_limit ? ' disabled' : '') . '><i class="bi bi-plus-lg" aria-hidden="true"></i></button>'
                . '</span>' . (($error !== '') ? '<span class="pg-sale-linemsg" role="alert">' . h($error) . '</span>' : '') . '</td>'
            . '<td class="pg-sale-c-unit text-end">' . $list . '<span class="pg-kasa-inline">' . local_sale_money($line['unit_till']) . '</span><span class="pg-belge-inline">' . local_sale_money($line['unit_net']) . '</span></td>'
            . '<td class="pg-sale-c-rate text-end pg-belge">' . h(local_sale_percent($line['rate'])) . '</td>'
            . '<td class="pg-sale-c-tax text-end pg-belge">' . local_sale_money($line['tax']) . '</td>'
            . '<td class="pg-sale-c-amount text-end"><strong><span class="pg-kasa-inline">' . local_sale_money($line['amount_till']) . '</span><span class="pg-belge-inline">' . local_sale_money($line['net']) . '</span></strong></td>'
            . '<td class="pg-sale-c-rm"><button type="button" class="pg-sale-rm no-submit" data-sale-rm="' . $id . '" aria-label="' . h(lang(array('string' => 'Remove {var:1}', 'vars' => array($label)))) . '"><i class="bi bi-trash3" aria-hidden="true"></i></button></td>'
            . '</tr>';
    }

    return $output;
}

/**
 * The cart's line and unit count ("1 line · 3 units"), or '' for an empty
 * cart. Shared by the cart header, the summary card and the Ajax answer.
 *
 * @param array $totals local_sale_totals()
 * @return string plain text
 */
function local_sale_count_text($totals)
{
    if ($totals['count'] <= 0) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} line{suffix:1} · {var:2} unit{suffix:2}',
        'vars' => array(pg_format_number($totals['count'], 0), pg_format_number($totals['units'], 0)),
        'suffix' => array(($totals['count'] == 1) ? '' : 's', ($totals['units'] == 1) ? '' : 's')));
}

/**
 * The summary card's body: a large total for the till view, a VAT breakdown
 * for the document view.
 *
 * @param array $totals
 * @param bool  $exempt the sale is without tax (local_sale_tax_exempt())
 * @return string
 */
function local_sale_render_summary($totals, $exempt = false)
{
    $tax_note = $exempt ? lang('Tax-Exempt') : local_sale_tax_label(local_sale_prices_net() ? 'added' : 'included');
    $count = ($totals['count'] > 0)
        ? local_sale_count_text($totals)
        : lang('Cart is empty.');

    $output = '<div class="pg-kasa pg-sale-total">'
        . '<div class="pg-sale-total-label">' . lang('Total') . '</div>'
        . '<div class="pg-sale-total-amount">' . local_sale_money($totals['gross']) . '</div>'
        . '<div class="pg-sale-total-sub">' . h($count) . (($totals['count'] > 0) ? ' · ' . h($tax_note) : '') . '</div>'
        . '</div>'
        . '<dl class="pg-kasa pg-sale-rows">'
        . '<dt>' . h(local_sale_tax_label('excluding')) . '</dt><dd>' . local_sale_money($totals['net']) . '</dd>'
        . '<dt>' . h(local_sale_tax_label('tax')) . '</dt><dd>' . local_sale_money($totals['tax']) . '</dd>'
        . '</dl>';

    $output .= '<dl class="pg-belge pg-sale-rows pg-sale-rows-flush">'
        . '<dt>' . h(local_sale_tax_label('subtotal_excl')) . '</dt><dd>' . local_sale_money($totals['net']) . '</dd>';

    if (empty($totals['rates'])) {
        $output .= '<dt>' . h(local_sale_tax_label('tax')) . '</dt><dd>' . local_sale_money(0) . '</dd>';
    }

    foreach ($totals['rates'] as $rate => $tax) {
        // The rate the way the rest of the ERP writes it (%8,25 / 8.25%),
        // under the tax's own name when the settings give one.
        $caption = local_sale_erp_on()
            ? local_sale_tax_label('tax') . ' ' . local_sale_percent($rate)
            : lang(array('string' => 'VAT {var:1}%', 'vars' => array($rate)));
        $output .= '<dt>' . h($caption) . '</dt><dd>' . local_sale_money($tax) . '</dd>';
    }

    $output .= '<dt class="pg-sale-grand">' . lang('Grand total') . '</dt><dd class="pg-sale-grand">' . local_sale_money($totals['gross']) . '</dd></dl>';

    return $output;
}

/**
 * The line under the customer box when another account holds the picked
 * contact's tax number: which one the sale goes to and, for who may open
 * accounts, the button that says otherwise; the account's term only where
 * pg_local_order_account_open() opens it. Anybody else reads that it is the
 * firm's account, without its name or terms.
 *
 * @param array $user
 * @return string
 */
function local_sale_render_match($user)
{
    $customer = local_sale_customer();

    if (!$customer || ($customer['match_id'] <= 0)) {
        return '';
    }

    $button = '';

    if (local_sale_can_erp($user)) {
        $account = db_item("SELECT title, payment_days FROM erp_accounts WHERE id = '" . $customer['match_id'] . "' LIMIT 1");
        $title = is_array($account) ? (string) $account['title'] : '';
        $days = is_array($account) ? (int) $account['payment_days'] : 0;
        $term = ($days > 0)
            ? lang(array('string' => '{var:1} day{suffix:1}', 'vars' => array($days), 'suffix' => ($days == 1) ? '' : 's'))
            : lang('Store default');
        $text = $customer['separate']
            ? lang(array('string' => 'A separate account is opened with this sale. {var:1} has the same tax number.', 'vars' => array($title)))
            : (pg_local_order_account_open($user, $customer['match_id'])
                ? lang(array('string' => 'Billed to {var:1}, which already has this tax number. Payment term: {var:2}.', 'vars' => array($title, $term)))
                : lang(array('string' => 'Billed to {var:1}, which already has this tax number.', 'vars' => array($title))));
        $button = '<button type="button" class="pg-button pg-button-quiet pg-button-sm mt-3 no-submit" data-sale-separate="' . ($customer['separate'] ? '0' : '1') . '">'
            . ($customer['separate'] ? lang('Bill it to the existing account') : lang('Open a separate account')) . '</button>';
    } else {
        $text = $customer['separate']
            ? lang('A separate account is opened when the sale is invoiced.')
            : lang('The sale is billed to the firm\'s existing account.');
    }

    return '<div class="pg-sale-note" id="pg_sale_match"><i class="bi bi-building" aria-hidden="true"></i><div class="min-w-0 text-break">' . h($text)
        . (($button !== '') ? '<div>' . $button . '</div>' : '') . '</div></div>';
}

/**
 * The credit warning of the payment card for a sale collected later, as the
 * cart stands (pg_local_order_credit()).
 *
 * @param array $user
 * @param array $totals local_sale_totals()
 * @return array  html ('' within the limit), key
 */
function local_sale_credit_note($user, $totals)
{
    $account_id = local_sale_customer() ? local_sale_billing_account() : 0;
    $credit = ($account_id > 0)
        ? pg_local_order_credit($account_id, pg_local_order_owed('later', $totals['gross'], null), local_sale_can_erp($user) && pg_local_order_account_open($user, $account_id), local_sale_erp_on() ? erp_credit_counter_mode() : 'warn')
        : array('text' => '', 'key' => '');

    return array(
        'html' => ($credit['text'] === '') ? '' : '<div class="alert theme-warning d-flex gap-3 mt-5 mb-0 small"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>' . h($credit['text']) . '</span></div>',
        'key' => $credit['key'],
    );
}

/**
 * The warning of a sale past a product's maximum for one customer, as the
 * cart stands (pg_customer_quantity_staff()).
 *
 * @param int $order_id the cart
 * @return array  html ('' within it), key
 */
function local_sale_limit_note($order_id)
{
    $customer = local_sale_customer();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    $limit = pg_customer_quantity_staff($order_id, $customer ? (int) $customer['contact_id'] : 0);

    return array(
        'html' => ($limit['text'] === '') ? '' : '<div class="alert theme-warning d-flex gap-3 mt-5 mb-0 small"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>' . h($limit['text']) . '</span></div>',
        'key' => $limit['key'],
    );
}

/**
 * The customer box, closed (the search opens in place of it, in the script).
 *
 * @param array $user
 * @return string
 */
function local_sale_render_customer($user)
{
    $customer = local_sale_customer();

    if (!$customer) {
        return '<div class="pg-sale-cust">'
            . '<span class="pg-sale-av" aria-hidden="true"><i class="bi bi-shop"></i></span>'
            . '<span class="pg-sale-who"><b>' . lang('Walk-in sale') . '</b><small>' . lang('No customer is recorded on the order') . '</small></span>'
            . '<button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-cust="change">' . lang('Pick') . ' <kbd>F4</kbd></button>'
            . '</div>';
    }

    $sub = array();

    if ($customer['contact_id'] > 0) {
        $contact = db_item("SELECT company, email_address, business_city FROM contacts WHERE id = '" . $customer['contact_id'] . "' LIMIT 1");
        if ($contact) {
            $sub = array(trim((string) $contact['company']), trim((string) $contact['email_address']), trim((string) $contact['business_city']));
        }
    } elseif (local_sale_erp_on()) {
        $account = db_item("SELECT city, phone, email FROM erp_accounts WHERE id = '" . $customer['account_id'] . "' LIMIT 1");
        $sub = array(lang('Ledger account'));
        if ($account) {
            $sub[] = trim((string) $account['city']);
            $sub[] = trim((string) (($account['phone'] !== '') ? $account['phone'] : pg_privacy_shown_address($account['email'], 'words')));
        }
    }

    $icon = ($customer['contact_id'] > 0) ? 'bi-person' : 'bi-journal-text';

    return '<div class="pg-sale-cust">'
        . '<span class="pg-sale-av is-picked" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
        . '<span class="pg-sale-who"><b>' . h($customer['name']) . '</b><small>' . h(implode(' · ', array_filter(array_diff($sub, array($customer['name'])), 'strlen'))) . '</small></span>'
        . '<button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-cust="change">' . lang('Change') . '</button>'
        . '<button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-cust="clear" aria-label="' . h(lang('Remove the customer')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>'
        . '</div>' . local_sale_render_match($user);
}

/**
 * The "Tax-Exempt" switch under the customer, '' while the shop does not
 * offer it. On by itself for a customer whose certificate holds here today;
 * a line in its place where only such a customer is sold to without tax.
 *
 * @return string
 */
function local_sale_render_tax_exempt()
{
    if (!pg_tax_exempt_offered()) {
        return '';
    }

    $customer = local_sale_customer();
    $contact_id = $customer ? (int) $customer['contact_id'] : 0;

    if (pg_local_order_exempt_refusal($contact_id) !== '') {
        return '<p class="pg-field-help mt-4 mb-0">' . lang('Tax-exempt sales are for customers with a tax exemption certificate that holds here today.') . '</p>';
    }

    $help = pg_local_order_tax_exempt($contact_id, null)
        ? lang('This customer has a tax exemption certificate that holds here today.')
        : lang('Sells without tax to a buyer who is exempt. Off again for the next sale.');

    return '<div class="d-flex align-items-start gap-3 mt-4">'
        . '<input type="checkbox" class="pg-switch" role="switch" id="pg_sale_tax_exempt_switch" data-sale-exempt="1" aria-describedby="pg_sale_tax_exempt_help"' . (local_sale_tax_exempt() ? ' checked' : '') . '>'
        . '<div><label class="pg-text-2" for="pg_sale_tax_exempt_switch">' . lang('Tax-Exempt') . '</label>'
        . '<p class="pg-field-help mb-0" id="pg_sale_tax_exempt_help">' . $help . '</p></div></div>';
}

/**
 * The invoice line of the payment card: who the invoice goes to and, for a
 * sale collected later, when it falls due.
 *
 * @param array $user
 * @return string
 */
function local_sale_render_invoice_note($user)
{
    if (!local_sale_erp_on()) {
        return '';
    }

    $customer = local_sale_customer();
    $account_id = local_sale_billing_account();
    $account = ($account_id > 0) ? db_item("SELECT id, title FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1") : null;

    // The firm's account is named to who may see accounts.
    $unnamed = local_sale_on_match() && !local_sale_can_erp($user);

    if ($unnamed) {
        $party = lang('The firm\'s existing account');
    } elseif ($customer && !local_sale_on_match()) {
        $party = $customer['label'];
    } elseif ($account) {
        $party = (string) $account['title'];
    } else {
        $party = lang('Retail customer');
    }

    // Its kind of document and its term, to who may read them.
    $open = pg_local_order_account_open($user, $account_id);
    $type = $open ? local_sale_doc_type_label($account_id) : '';
    $due = erp_account_due_date($account_id, date('Y-m-d'));
    $due_text = ($unnamed || !$open) ? lang('The amount is owed on the account.') : (($due === date('Y-m-d'))
        ? lang('Due today; the amount is owed on the account.')
        : lang(array('string' => 'Due {var:1}; the amount is owed on the account.', 'vars' => array(get_absolute_time(array('timestamp' => strtotime($due), 'type' => 'date', 'format' => 'plain_text'))))));

    return '<div class="pg-sale-inv"><i class="bi bi-receipt" aria-hidden="true"></i><span><b>' . lang('The invoice is issued') . '</b><small>' . h(pg_trim_letters($type . ' · ' . $party, ' ·')) . '</small></span></div>'
        . '<div class="pg-sale-note" data-sale-when="later"><i class="bi bi-calendar3" aria-hidden="true"></i><span>' . h($due_text) . '</span></div>';
}

/**
 * The account card of the document view: balance, identity, e-document
 * readiness. Shown to operators who hold the ERP right, for an account that
 * is open to them (pg_local_order_account_open()).
 *
 * @param array $user
 * @return string
 */
function local_sale_render_ledger($user)
{
    if (!local_sale_can_erp($user)) {
        return '';
    }

    $customer = local_sale_customer();

    if (!$customer) {
        return '';
    }

    $account_id = local_sale_billing_account();
    $header = '<div class="card-header"><h2 class="pg-sale-ch pg-title-status">' . lang('Ledger account') . '</h2>';

    if ($account_id <= 0) {
        return '<div class="card pg-card pg-belge-block">' . $header . '</div><div class="card-body"><div class="pg-sale-note"><i class="bi bi-info-circle" aria-hidden="true"></i><span>'
            . lang('This contact has no account yet; one is opened from the contact card when the sale is invoiced.') . '</span></div></div></div>';
    }

    $account = pg_local_order_account_open($user, $account_id) ? db_item("SELECT * FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1") : null;

    if (!$account) {
        return '';
    }

    $statement = erp_account_statement($account_id);
    $balance = (int) $statement['closing'];
    $balance_class = ($balance > 0) ? 'fg-success' : (($balance < 0) ? 'fg-danger' : 'fg-secondary');
    $balance_side = ($balance > 0) ? lang('owes you') : (($balance < 0) ? lang('you owe') : lang('No balance'));
    $deposit = erp_held_deposit_beside(array($account_id => $balance))[$account_id] ?? '';

    $term = (int) $account['payment_days'];
    $facts = '<dt>' . h(function_exists('erp_tax_id_label') ? erp_tax_id_label((string) ($account['country_code'] ?? '')) : lang('VKN / TCKN')) . '</dt><dd>' . ((trim((string) $account['tax_number']) !== '') ? h($account['tax_number']) : '<span class="fg-secondary">—</span>') . '</dd>';

    $type = local_sale_doc_type_label($account_id);
    if ($type !== '') {
        $facts .= '<dt>' . lang('e-Document') . '</dt><dd>' . (((int) $account['einvoice_user'] === 1)
            ? '<span class="badge theme-success">' . lang('e-Invoice taxpayer') . '</span>'
            : '<span class="badge theme-secondary">' . lang('e-Archive') . '</span>') . '</dd>';
    }

    $facts .= '<dt>' . lang('Payment term') . '</dt><dd>' . (($term > 0) ? h(lang(array('string' => '{var:1} day{suffix:1}', 'vars' => array($term), 'suffix' => ($term == 1) ? '' : 's'))) : lang('Store default')) . '</dd>';

    $warning = '';
    if (function_exists('erp_edoc_invoice_party_missing')) {
        $missing = erp_edoc_invoice_party_missing(array('direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'draft', 'account_id' => $account_id));
        if (!empty($missing['fields'])) {
            $warning = '<div class="alert theme-warning d-flex gap-3 mt-5 mb-0 small"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>'
                . h(lang(array('string' => 'For e-documents this account is missing: {var:1}. The invoice is issued, but it cannot go out until the card is completed.', 'vars' => array(implode(', ', $missing['fields'])))))
                . ' <a href="edit_erp_account.php?id=' . $account_id . '" class="alert-link">' . lang('Edit the account') . '</a></span></div>';
        }
    }

    return '<div class="card pg-card pg-belge-block">' . $header
        . '<button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-ledger="' . $account_id . '"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . lang('Account summary') . '</button></div>'
        . '<div class="card-body">'
        . '<div class="pg-sale-balance"><b class="' . $balance_class . '">' . h(erp_money_out(abs($balance))) . '</b><span class="fg-secondary">' . h($balance_side) . '</span></div>'
        . (($deposit !== '') ? '<p class="small mb-4">' . h($deposit) . '</p>' : '')
        . '<dl class="pg-sale-facts">' . $facts . '</dl>' . $warning
        . '</div></div>';
}

/**
 * The payment card, drawn once with the page. The method, till and amount
 * received are the operator's and stay in the page between requests; only
 * the invoice line inside it is redrawn when the customer changes.
 *
 * @param array $user
 * @return string
 */
function local_sale_render_pay($user)
{
    $erp = local_sale_erp_on();
    $can_cash = local_sale_can_cash($user);
    $tills = $can_cash ? local_sale_tills() : array();
    $remembered = (isset($_SESSION['ecommerce']['local_sale_payment']) && is_array($_SESSION['ecommerce']['local_sale_payment']))
        ? $_SESSION['ecommerce']['local_sale_payment']
        : array('method' => 'cash', 'till' => 0);
    $can_record = local_sale_can_record($user);
    $methods = local_sale_method_labels($can_record || !$erp);
    $method = local_sale_start_method((string) ($remembered['method'] ?? ''), $can_record || !$erp);
    $choices = local_sale_pay_choices($erp, $can_record);
    $output = '';

    if ($choices) {
        $output .= '<div class="pg-sale-methods" role="group" aria-label="' . h(lang('Payment Method')) . '">';
        foreach ($choices as $code => $icon) {
            $output .= '<button type="button" class="pg-sale-method no-submit" data-sale-method="' . $code . '" aria-pressed="' . (($method === $code) ? 'true' : 'false') . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($methods[$code]) . '</button>';
        }
        $output .= '</div>';
    }

    if ($can_record) {
        $extra = in_array($method, array('cheque', 'other'), true);
        $output .= '<button type="button" class="pg-sale-link no-submit" data-sale-extra-show' . ($extra ? ' hidden' : '') . '>' . lang('Cheque or another method') . '</button>'
            . '<select class="form-control form-control-sm" id="pg_sale_extra" aria-label="' . h(lang('Other payment method')) . '"' . ($extra ? '' : ' hidden') . '>'
            . '<option value="">' . lang('Cheque or another method') . '</option>'
            . '<option value="cheque"' . (($method === 'cheque') ? ' selected' : '') . '>' . h($methods['cheque']) . '</option>'
            . '<option value="other"' . (($method === 'other') ? ' selected' : '') . '>' . h($methods['other']) . '</option>'
            . '</select>';

        $default_till = (int) ($remembered['till'] ?? 0);
        if (($default_till <= 0) && defined('ERP_DEFAULT_CASH_ACCOUNT_ID')) {
            $default_till = (int) ERP_DEFAULT_CASH_ACCOUNT_ID;
        }
        $default_till = local_sale_start_till($tills, $method, $default_till, !empty($remembered['switched']));
        $options = '';
        foreach ($tills as $till) {
            $options .= '<option value="' . (int) $till['id'] . '" data-kind="' . h($till['kind']) . '"' . (((int) $till['id'] === $default_till) ? ' selected' : '') . '>' . h($till['name']) . '</option>';
        }
        $output .= '<div class="pg-sale-till" data-sale-when-not="later split"><label class="form-label" for="pg_sale_till">' . lang('Till or bank account') . '</label>'
            . '<select class="form-control" id="pg_sale_till">' . $options . '</select></div>';

        // Two ways of paying one sale - part in cash, part by card - with
        // what the parts leave kept open on the account.
        $part_methods = '';
        foreach (array('cash', 'card', 'transfer', 'cheque', 'other') as $code) {
            $part_methods .= '<option value="' . $code . '">' . h($methods[$code]) . '</option>';
        }
        $part_tills = '';
        foreach ($tills as $till) {
            $part_tills .= '<option value="' . (int) $till['id'] . '" data-kind="' . h($till['kind']) . '">' . h($till['name']) . '</option>';
        }
        $parts = '';
        foreach (array(1, 2) as $part) {
            $parts .= '<div class="row g-1 mb-1" data-sale-part="' . $part . '">'
                . '<div class="col-6"><select class="form-control form-control-sm" data-part-method aria-label="' . h(lang(array('string' => 'Part {var:1}: how it is paid', 'vars' => $part))) . '">' . $part_methods . '</select></div>'
                . '<div class="col-6"><input type="text" class="form-control form-control-sm text-end fw-semibold" data-part-amount inputmode="decimal" autocomplete="off" placeholder="' . h(local_sale_amount_hint()) . '" aria-label="' . h(lang(array('string' => 'Part {var:1}: amount', 'vars' => $part))) . '"></div>'
                . '<div class="col-12"><select class="form-control form-control-sm" data-part-till aria-label="' . h(lang(array('string' => 'Part {var:1}: till or bank account', 'vars' => $part))) . '">' . $part_tills . '</select></div>'
                . '</div>';
        }
        $output .= '<button type="button" class="pg-sale-link no-submit" data-sale-method="split" data-sale-when-not="split">' . lang('Split between two ways of paying') . '</button>'
            . '<div class="pg-sale-split" data-sale-when="split"><div class="d-flex flex-column gap-1">'
            . '<div class="form-label mb-0">' . lang('Split payment') . '</div>' . $parts
            . '<div class="small fg-secondary" id="pg_sale_split_rest" aria-live="polite"></div>'
            . '<button type="button" class="pg-sale-link no-submit align-self-start" data-sale-method="cash">' . lang('One way of paying') . '</button>'
            . '</div></div>';
    } elseif ($erp && $can_cash) {
        $no_till = ((int) db_value("SELECT COUNT(*) FROM erp_cash_accounts WHERE is_active = 1") === 0)
            ? lang('No till or bank account is set up, so the money is not recorded; the invoice stays open.')
            : lang(array('string' => 'No till or bank account is kept in {var:1}, so the money is not recorded; the invoice stays open.', 'vars' => erp_base_currency()));
        $output .= '<div class="pg-sale-note" data-sale-when="cash"' . (($method === 'cash') ? '' : ' hidden') . '><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . h($no_till) . '</span></div>';
    } elseif ($erp) {
        // What stays owed is said by the invoice's own note
        // (local_sale_render_invoice_note()).
        $output .= '<div class="pg-sale-note" data-sale-when="cash"' . (($method === 'cash') ? '' : ' hidden') . '><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . lang('You take the payment; the invoice stays open until the ERP manager records it.') . '</span></div>';
    }

    // What cash is asked for when no coin pays the amount; the script fills it.
    $output .= '<div data-sale-when="cash split"><div class="pg-sale-note fw-semibold" id="pg_sale_cash" aria-live="polite" hidden><i class="bi bi-coin" aria-hidden="true"></i><span></span></div></div>';

    // The amount handed over and the change, for the till view. Nothing of
    // it is stored.
    $output .= '<div class="pg-kasa pg-sale-recv" data-sale-when="cash"><label class="form-label" for="pg_sale_received">' . lang('Received') . '</label>'
        . '<label class="form-control form-control-lg form-adorn"><span class="form-adorn-text" aria-hidden="true">' . h(html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</span>'
        . '<input type="text" class="form-ghost fw-semibold" id="pg_sale_received" inputmode="decimal" autocomplete="off" placeholder="' . h(local_sale_amount_hint()) . '"></label>'
        . '<div class="pg-sale-quick" id="pg_sale_quick"></div>'
        . '<div class="pg-sale-change" id="pg_sale_change" hidden><span></span><b></b></div>'
        . (!$erp ? '<div class="pg-sale-note mt-3"><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . lang('This amount is not stored; it only works out the change.') . '</span></div>' : '')
        . '</div>';

    // Under the invoice's note, who owes what a sale without a customer
    // leaves unpaid; the script fills it (refreshWalkin()).
    $invoice = '<div id="pg_sale_invoice">' . local_sale_render_invoice_note($user) . '</div>';
    $output .= ($erp ? '<div>' . $invoice . '<div aria-live="polite"><div class="pg-sale-note" id="pg_sale_walkin" hidden><i class="bi bi-person-x" aria-hidden="true"></i><span></span></div></div></div>' : $invoice)
        . '<div id="pg_sale_credit" data-sale-when="later"></div>'
        . '<div id="pg_sale_limit" aria-live="polite"></div>';

    $output .= '<button type="button" class="btn btn-solid theme-success pg-sale-go no-submit" id="pg_sale_complete" disabled>'
        . '<i class="bi bi-check2-circle" aria-hidden="true"></i><span>' . lang('Complete the sale') . '</span><kbd>F9</kbd></button>';

    return '<div class="card pg-card pg-sale-pay-card" id="pg_sale_pay"><div class="card-header"><h2 class="pg-sale-ch pg-title-status">' . ($erp ? lang('Payment') : lang('Change due')) . '</h2></div>'
        . '<div class="card-body pg-sale-pay" data-method="' . h($method) . '">' . $output . '</div></div>';
}

/**
 * The card shown in place of the summary once the sale is done.
 *
 * @param array $r     local_sale_complete()'s result
 * @param array $user
 * @return string
 */
function local_sale_render_done($r, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    $methods = local_sale_method_labels(local_sale_can_record($user) || !local_sale_erp_on());
    $can_erp = local_sale_can_erp($user);
    $how = ($r['method'] === 'later') ? $methods['later'] : ($methods[$r['method']] ?? '');
    if ($r['till_name'] !== '') {
        $how .= ' · ' . $r['till_name'];
    }
    if (!empty($r['rest'])) {
        $how .= ' · ' . lang(array('string' => '{var:1} left on the account', 'vars' => local_sale_money_text((int) $r['rest'])));
    }

    $output = '<div class="card pg-card pg-sale-done" id="pg_sale_done_card">'
        . '<div class="pg-sale-done-head"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div><b>' . lang('Sale complete') . '</b><small>'
        . h(lang(array('string' => 'Order #{var:1} · {var:2}', 'vars' => array($r['order_number'], ($r['who'] !== '') ? $r['who'] : lang('Walk-in sale'))))) . '</small></div></div>'
        . '<div class="pg-sale-total pb-3"><div class="pg-sale-total-label">' . lang('Total') . '</div><div class="pg-sale-total-amount pg-sale-total-sm">' . local_sale_money($r['total']) . '</div><div class="pg-sale-total-sub">' . h($how) . '</div></div>';

    // Without the ERP nothing keeps the way of paying: the print is told here.
    $cash = isset($r['cash']) ? (int) $r['cash'] : (int) $r['total'];
    $rounded = ($cash !== (int) $r['total']);

    if ($rounded) {
        $output .= '<div class="px-5 pb-5 text-center">' . h(lang(array('string' => 'Paid in cash: {var:1} (rounded)', 'vars' => local_sale_money_text($cash)))) . '</div>';
    }

    if (($r['method'] === 'cash') && ($r['received'] > $cash)) {
        $output .= '<div class="px-5 pb-5"><div class="pg-sale-change"><span>' . lang('Change due') . '</span><b>' . local_sale_money($r['received'] - $cash) . '</b></div></div>';
    }

    if (!empty($r['invoice']) || !empty($r['receipt']) || !empty($r['receipts'])) {
        $output .= '<ul class="pg-sale-done-list">';
        if (!empty($r['invoice'])) {
            $text = h(lang(array('string' => 'Invoice {var:1}', 'vars' => array($r['invoice']['number']))));
            $output .= '<li><i class="bi bi-receipt" aria-hidden="true"></i>'
                . ($can_erp ? '<a href="edit_erp_invoice.php?id=' . (int) $r['invoice']['id'] . '">' . $text . '</a>' : '<span>' . $text . '</span>')
                . (($r['invoice']['type'] !== '') ? '<span class="badge theme-info ms-auto">' . h($r['invoice']['type']) . '</span>' : '') . '</li>';
        }
        if (!empty($r['receipt'])) {
            $text = h(lang(array('string' => 'Receipt #{var:1}', 'vars' => array($r['receipt']['id']))));
            $output .= '<li><i class="bi bi-cash-coin" aria-hidden="true"></i>'
                . ($can_erp ? '<a href="erp_receipt.php?id=' . (int) $r['receipt']['id'] . '">' . $text . '</a>' : '<span>' . $text . '</span>')
                . '<span class="badge theme-success ms-auto">' . lang('invoice paid') . '</span></li>';
        }
        foreach ((array) ($r['receipts'] ?? array()) as $receipt) {
            $text = h(lang(array('string' => 'Receipt #{var:1}', 'vars' => array($receipt['id']))));
            $output .= '<li><i class="bi ' . (($receipt['method'] === 'card') ? 'bi-credit-card' : 'bi-cash-coin') . '" aria-hidden="true"></i>'
                . ($can_erp ? '<a href="erp_receipt.php?id=' . (int) $receipt['id'] . '">' . $text . '</a>' : '<span>' . $text . '</span>')
                . '<span class="small fg-secondary">' . h(($methods[$receipt['method']] ?? '') . ' · ' . $receipt['till']) . '</span>'
                . '<span class="badge theme-success ms-auto">' . local_sale_money($receipt['amount']) . '</span></li>';
        }
        $output .= '</ul>';
    }

    foreach ($r['warnings'] as $warning) {
        $output .= '<div class="px-5 pb-3"><div class="alert theme-warning d-flex gap-3 mb-0 small"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>' . h($warning) . '</span></div></div>';
    }

    $output .= '<div class="pg-sale-done-actions">'
        . '<a class="pg-button pg-button-quiet pg-button-sm" href="print_order.php?id=' . (int) $r['order_id'] . ($rounded ? '&amp;cash=1' : '') . '" target="_blank" rel="noopener" data-sale-print><i class="bi bi-printer" aria-hidden="true"></i>' . lang('Print') . '</a>'
        . '<a class="pg-button pg-button-quiet pg-button-sm" href="view_order.php?id=' . (int) $r['order_id'] . '"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . lang('Open the order') . '</a>'
        . pg_counter_event_tickets_link((int) $r['order_id'])
        . ($r['retry_invoice'] ? '<button type="button" class="btn btn-sm btn-outline theme-success no-submit" data-sale-invoice="' . (int) $r['order_id'] . '"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . lang('Try the invoice again') . '</button>' : '')
        . '</div>'
        . '<div class="pg-sale-next"><span>' . lang('Scanning the next product starts a new sale.') . '</span>'
        . '<button type="button" class="pg-button pg-button-fill no-submit" data-sale-new>' . lang('New sale') . ' <kbd>Enter</kbd></button></div>'
        . '</div>';

    return $output;
}

/**
 * The drawer of recent counter sales.
 *
 * @param array $user
 * @return string
 */
function local_sale_render_recent($user)
{
    $erp = local_sale_erp_on();
    $can_erp = local_sale_can_erp($user);

    $rows = db_items(
        "SELECT o.id, o.order_number, o.order_date, o.total, o.contact_id,
                c.first_name, c.last_name, c.company, c.email_address, c.business_country,
                (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count"
        . ($erp ? ", o.erp_invoice_id, o.erp_account_id, " . (pg_schema_has('orders', 'erp_invoiced_outside') ? 'o.erp_invoiced_outside' : '0') . " AS erp_invoiced_outside, i.full_number AS invoice_number, a.title AS account_title" : "") . "
         FROM orders o
         LEFT JOIN contacts c ON c.id = o.contact_id" . pg_contact_since_sql('orders', null, 'o')
        . ($erp ? "
         LEFT JOIN erp_invoices i ON i.id = o.erp_invoice_id
         LEFT JOIN erp_accounts a ON a.id = o.erp_account_id" : "") . "
         WHERE o.type = 'local' AND o.status = 'complete'
         ORDER BY o.order_date DESC, o.id DESC
         LIMIT 10"
    );

    if (empty($rows)) {
        return '<div class="p-7 text-center fg-secondary">' . lang('No local orders yet.') . '</div>';
    }

    $output = '';

    foreach ($rows as $row) {
        $who = pg_contact_heading_name($row);
        if (($who === '') && $erp) {
            $who = trim((string) $row['account_title']);
        }
        if ($who === '') {
            $who = lang('Walk-in sale');
        }

        $invoice = '';
        if ($erp) {
            if ((int) $row['erp_invoice_id'] > 0) {
                $number = '<i class="bi bi-receipt me-1" aria-hidden="true"></i>' . h((string) $row['invoice_number']);
                $invoice = $can_erp
                    ? '<a class="badge theme-success text-decoration-none" href="edit_erp_invoice.php?id=' . (int) $row['erp_invoice_id'] . '">' . $number . '</a>'
                    : '<span class="badge theme-success">' . $number . '</span>';
            } elseif ((int) $row['erp_invoiced_outside'] === 1) {
                // Its order screen issues an invoice all the same, asked first.
                $invoice = pg_pill(lang('Invoiced outside Pinegrap'));
            } else {
                $invoice = '<button type="button" class="btn btn-sm btn-outline theme-success no-submit" data-sale-invoice="' . (int) $row['id'] . '"><i class="bi bi-receipt me-1" aria-hidden="true"></i>' . lang('Issue the Invoice') . '</button>';
            }
        }

        $output .= '<div class="pg-sale-rs">'
            . '<div><b>#' . h($row['order_number']) . '</b> <small class="fg-secondary">· ' . get_relative_time(array('timestamp' => $row['order_date'])) . '</small>'
            . '<br><small class="fg-secondary">' . h(lang(array('string' => '{var:1} · {var:2} line{suffix:1}', 'vars' => array($who, (int) $row['item_count']), 'suffix' => ((int) $row['item_count'] == 1) ? '' : 's'))) . '</small></div>'
            . '<div class="text-end fw-semibold">' . local_sale_money($row['total']) . '</div>'
            . '<div class="pg-sale-rs-acts">' . $invoice
            . '<a class="btn btn-sm btn-text theme-secondary ms-auto" href="view_order.php?id=' . (int) $row['id'] . '" title="' . h(lang('View')) . '" aria-label="' . h(lang('View')) . '"><i class="bi bi-eye" aria-hidden="true"></i></a></div>'
            . '</div>';
    }

    return $output;
}

/**
 * Everything the screen redraws after an action, as one JSON-ready array.
 *
 * @param array $user
 * @param array $res            the action's result
 * @param bool  $with_customer  also the customer box, invoice line and account card
 * @return array
 */
function local_sale_payload($user, $res, $with_customer)
{
    $order_id = local_sale_order_id();
    $exempt = local_sale_tax_exempt();
    $lines = local_sale_lines($order_id, local_sale_price_account(), $exempt);
    $totals = local_sale_totals($lines);

    $payload = array(
        'ok' => (bool) $res['ok'],
        'code' => (string) $res['code'],
        'message' => (string) $res['message'],
        'level' => (string) $res['level'],
        'field' => (string) $res['field'],
        'line_id' => (int) $res['line_id'],
        'notice' => (string) ($res['notice'] ?? ''),
        // The line whose date the screen asks for at once.
        'ask_date' => (int) ($res['ask_date'] ?? 0),
        'field_errors' => isset($res['field_errors']) ? $res['field_errors'] : new stdClass(),
        'cart' => array(
            'id' => $order_id,
            'count' => $totals['count'],
            'units' => $totals['units'],
            'total_cents' => $totals['gross'],
            'total_text' => local_sale_money_text($totals['gross']),
            'count_text' => local_sale_count_text($totals),
            'rows' => local_sale_render_rows($lines, (array) $res['line_errors'], (int) $res['line_id']),
            'summary' => local_sale_render_summary($totals, $exempt),
            'agreed' => local_sale_agreed_text($lines, $user),
            'credit' => local_sale_credit_note($user, $totals),
            'limit' => local_sale_limit_note($order_id),
        ),
        'credit_key' => (string) ($res['credit_key'] ?? ''),
        'limit_key' => (string) ($res['limit_key'] ?? ''),
        'tax_exempt' => array('on' => $exempt, 'price_label' => local_sale_till_price_label($exempt), 'html' => local_sale_render_tax_exempt()),
    );

    if ($with_customer || !empty($res['customer_changed'])) {
        $customer = local_sale_customer();
        $payload['customer'] = array(
            'contact_id' => $customer ? $customer['contact_id'] : 0,
            'account_id' => $customer ? $customer['account_id'] : 0,
            'separate' => $customer ? $customer['separate'] : false,
            'html' => local_sale_render_customer($user),
            'invoice' => local_sale_render_invoice_note($user),
            'ledger' => local_sale_render_ledger($user),
        );
    }

    if (!empty($res['result'])) {
        $payload['result'] = array(
            'html' => local_sale_render_done($res['result'], $user),
            'order_id' => (int) $res['result']['order_id'],
        );
    }

    return $payload;
}
