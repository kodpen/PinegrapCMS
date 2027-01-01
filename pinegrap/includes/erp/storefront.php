<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what the storefront shows a signed-in customer of their own account.
 *
 * The customer's issued sales invoices and returns, what is still owed on
 * each and the account's balance, for the "My Invoices" widget
 * (_render_system_widget_account_invoices()) and its PDF endpoint
 * (get_account_document.php). Nothing here writes: the customer reads the
 * books, the operator keeps them.
 *
 * What is open and how late it is comes from the aging module, the same
 * figures the receivables screens show; the balance is the ledger's, as the
 * statement letter states it.
 *
 * And the prices the account has agreed (price_lists.php), as the store shows
 * and charges them to that customer when config.erp_storefront_account_prices
 * is on: erp_storefront_price() is the one rule, pg_erp_member_prices()
 * (includes/fn/ecommerce.php) applies it to the catalogue and the cart, and
 * erp_storefront_line_product() to the product an ERP sales line is given.
 *
 * And whether an order may go on the account at checkout
 * (config.erp_open_account_payment): erp_storefront_on_account() weighs it
 * against the credit limit, pg_erp_open_account() reads the figures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * How a document reads to the customer. Pure.
 *
 * An invoice nothing is owed on any more reads as returned only when its
 * returns alone closed it. With anything settled on it, it reads as paid: a
 * payment, and just as well a credit the customer had from elsewhere (a
 * return of another invoice, money paid in advance), which they spent on it.
 *
 * @param string $doc_type  'invoice' | 'return'
 * @param int    $open      Still owed on it (kurus), from the aging module
 * @param int    $days      Days past due (positive when late)
 * @param int    $paid      What has been settled on it (kurus)
 * @param int    $returned  What its own returns took off it (kurus)
 * @return string  'return' | 'returned' | 'paid' | 'overdue' | 'partial' | 'open'
 */
function erp_storefront_document_state($doc_type, $open, $days, $paid, $returned = 0)
{
    if ((string) $doc_type === 'return') {
        return 'return';
    }
    if ((int) $open <= 0) {
        return (((int) $paid <= 0) && ((int) $returned > 0)) ? 'returned' : 'paid';
    }
    if ((int) $days > 0) {
        return 'overdue';
    }

    return ((int) $paid > 0) ? 'partial' : 'open';
}

/**
 * An account's own price for a product as the shop charges it: whole
 * hundredths, the nearest one where the price is finer (0.085 is 0.09), which
 * is what the price column holds (erp_price_pair()). Never 0 for a price that
 * is not: 0.004 is charged as 0.01, and is not "no price". The ERP's lines
 * keep the exact price. Pure.
 *
 * @param array $terms  price and, where the site has it, price_fine
 * @return int|null  Kurus, or null for no own price
 */
function erp_storefront_own_price($terms)
{
    return erp_account_terms_own_price($terms) ? max(1, (int) $terms['price']) : null;
}

/**
 * The price an account's terms put on a product: its own price for the
 * product (erp_storefront_own_price()), or the list price less the account's
 * discount (the per-product discount, else the account-wide one, as
 * erp_account_price_terms() gives it). An own price wins over a discount on the same row, as in the line
 * editor.
 *
 * @param int|float  $list_price  products.price (kurus)
 * @param array|null $terms       erp_account_price_terms() for the product
 * @return int|null  Kurus, or null when the terms set nothing
 */
function erp_storefront_account_price($list_price, $terms)
{
    if (!is_array($terms)) {
        return null;
    }

    $own = erp_storefront_own_price($terms);

    if ($own !== null) {
        return $own;
    }

    $rate = min(100.0, (float) ($terms['discount_rate'] ?? 0));

    if ($rate <= 0) {
        return null;
    }

    $list = (int) round((float) $list_price);

    return max(0, $list - erp_apply_rate($list, $rate));
}

/**
 * What a signed-in customer pays for a product in the store.
 *
 * The account's terms do not stack on the store's campaign: whichever of the
 * two is lower is the price, the storefront form of the line editor's rule
 * that agreed terms stand in for the campaign. A tie leaves the campaign. A
 * price the terms would put at or above what the customer pays anyway is no
 * price at all: the list price, or the campaign's, stands.
 *
 * With no terms the answer is the list price or the campaign's price exactly
 * as given, so a store with the setting off prices bit for bit as before.
 *
 * @param int|float      $list_price   products.price (kurus)
 * @param array|null     $terms        erp_account_price_terms() for the product
 * @param int|float|null $offer_price  What the campaign makes it, null for none
 * @return array  ['price' => int|float, 'source' => 'list' | 'offer' | 'account']
 */
function erp_storefront_price($list_price, $terms, $offer_price = null)
{
    $best = ($offer_price !== null)
        ? array('price' => $offer_price, 'source' => 'offer')
        : array('price' => $list_price, 'source' => 'list');

    $account = erp_storefront_account_price($list_price, $terms);

    if (($account !== null) && ($account < $best['price'])) {
        return array('price' => $account, 'source' => 'account');
    }

    return $best;
}

/**
 * A product for an ERP sales line (erp_product_for_line()) with only the
 * terms or the campaign that set its price in the store, by
 * erp_storefront_price(): the line then starts at the price the shop charges
 * the same account. Terms that do not win are taken off, so an own price
 * left above a lowered list price is not written on the line; when they win,
 * the campaign is, as the two never stack. A product without terms comes
 * back as it is. Weighed in the main currency, which all three figures are
 * in. A purchase line reads neither.
 *
 * An own price finer than a hundredth is weighed and written as it is, not as
 * the shop rounds it: 0.085 is lower than a list price of 0.09. The line
 * editor fills the box with price_exact, its text.
 *
 * A line's unit price is without tax. In a shop whose prices include their tax
 * (price_tax_rate, erp_product_price_tax_rate()) the two prices are weighed as
 * the shop holds them and then written without it, so the line comes to what
 * the shop charges. Pure.
 *
 * @param array $product  price (kurus), account_terms, offer (its rate, or
 *                        null) and, where the prices hold tax, price_tax_rate
 * @return array  The same product
 */
function erp_storefront_line_product($product)
{
    $terms = $product['account_terms'] ?? null;

    if (!is_array($terms)) {
        return erp_storefront_line_without_tax($product);
    }

    $list = (int) $product['price'];
    $offer = is_array($product['offer'] ?? null)
        ? ($list - erp_apply_rate($list, (float) $product['offer']['rate']))
        : null;

    $exact = erp_price_exact($terms, 'price');
    $wins = erp_price_is_fine($exact)
        ? (((float) $exact * 100) < (($offer === null) ? $list : $offer))
        : (erp_storefront_price($list, $terms, $offer)['source'] === 'account');

    if ($wins) {
        $product['offer'] = null;

        if (erp_price_is_fine($exact)) {
            $product['account_terms']['price_exact'] = $exact;
        }
    } else {
        $product['account_terms'] = null;
    }

    return erp_storefront_line_without_tax($product);
}

/**
 * The same product with the tax its prices hold taken out: the list price and
 * the account's own price, to the hundredth (the smallest unit of the main
 * currency), an own price finer than that to four decimals, what a unit price
 * box takes. A discount and a campaign are shares and stay. A product without
 * price_tax_rate comes back as it is. Pure.
 *
 * @param array $product
 * @return array
 */
function erp_storefront_line_without_tax($product)
{
    $rate = (float) ($product['price_tax_rate'] ?? 0);

    if ($rate <= 0) {
        return $product;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php');

    $step = max(1, (int) ($product['price_step'] ?? 1));
    $product['price'] = pg_price_without_tax((int) $product['price'], $rate, $step);

    if (is_array($product['account_terms'] ?? null) && erp_account_terms_own_price($product['account_terms'])) {
        $terms = $product['account_terms'];
        $pair = erp_price_pair(erp_price_exact($terms, 'price'));

        if ((int) $pair['fine'] !== 0) {
            $exact = erp_price_from_units(max(100, pg_price_without_tax((int) $pair['fine'], $rate, 100)), 6);
            $pair = erp_price_pair($exact);
            unset($terms['price_exact']);

            if (erp_price_is_fine($exact)) {
                $terms['price_exact'] = $exact;
            }
        } else {
            $pair['price'] = max($step, pg_price_without_tax((int) $pair['price'], $rate, $step));
        }

        $terms['price'] = (int) $pair['price'];

        if (array_key_exists('price_fine', $terms)) {
            $terms['price_fine'] = (int) $pair['fine'];
        }

        $product['account_terms'] = $terms;
    }

    return $product;
}

/**
 * The price, discount and campaign a sales line is written with for a product
 * settled by erp_storefront_line_product(), where no line editor fills them:
 * the server's side of pickFigures() (assets/js/erp_invoice_editor.js), for a
 * document in the main currency. Pure.
 *
 * @param array|null $product  null for a line without a product
 * @return array  unit_price (kurus), discount_rate, offer_id,
 *                offer_discount_rate and, for an own price finer than a
 *                hundredth, unit_price_fine (erp_price_pair())
 */
function erp_storefront_line_figures($product)
{
    $terms = is_array($product['account_terms'] ?? null) ? $product['account_terms'] : null;
    $offer = (($terms === null) && is_array($product['offer'] ?? null)) ? $product['offer'] : null;
    $own = ($terms !== null) && erp_account_terms_own_price($terms);
    $pair = $own ? erp_price_pair(erp_price_exact($terms, 'price')) : array('price' => (int) ($product['price'] ?? 0), 'fine' => 0);

    return array(
        'unit_price' => (int) $pair['price'],
        'discount_rate' => (($terms !== null) && !$own) ? (float) $terms['discount_rate'] : 0.0,
        'offer_id' => ($offer !== null) ? (int) $offer['id'] : 0,
        'offer_discount_rate' => ($offer !== null) ? (float) $offer['rate'] : 0.0,
    ) + (((int) $pair['fine'] !== 0) ? array('unit_price_fine' => (int) $pair['fine']) : array());
}

/**
 * Whether an order may be put on the customer's account at checkout
 * (config.erp_open_account_payment), weighed against the account's credit
 * limit the way erp_credit_state() weighs an invoice: what the ledger says
 * the account owes, plus the orders already put on it that have no invoice
 * yet (the ledger holds an order only once it is invoiced), plus this order,
 * may not pass the limit. Reaching it exactly is allowed. An account without
 * a limit takes nothing on account: the limit is what the store agreed to
 * carry.
 *
 * Unlike an invoice typed in the ERP, the store asks this whatever the credit
 * limit mode (config.erp_credit_limit_mode) says: nobody at checkout reads a
 * warning.
 *
 * @param int $limit    erp_accounts.credit_limit (kurus, base currency), 0 for none
 * @param int $balance  erp_credit_owed(): what the account owes today, below
 *                      zero when the store owes the customer
 * @param int $pending  The account's orders on account not invoiced yet (kurus)
 * @param int $total    This order's total (kurus)
 * @return array  allowed (bool); available: what the limit leaves before this
 *                order, never below zero; after: what the account would owe
 */
function erp_storefront_on_account($limit, $balance, $pending, $total)
{
    $limit = (int) $limit;
    $owed = (int) $balance + max(0, (int) $pending);
    $after = $owed + max(0, (int) $total);

    return array(
        'allowed' => ($limit > 0) && ($after <= $limit),
        'available' => max(0, $limit - $owed),
        'after' => $after,
    );
}

/**
 * What the account's orders put on it at checkout and not invoiced yet hold
 * of its credit limit (kurus, base currency): the ledger holds an order only
 * once it is invoiced. An order charged in a market's currency counts at its
 * own rate, since the limit and the balance are kept in the base currency.
 *
 * A paid order holds nothing: it is money the customer no longer owes. Its
 * receipt, once somebody enters it, has lowered the balance, so the order
 * counts for that much and the payment frees the limit once
 * (erp_storefront_paid_orders_held()).
 *
 * An order invoiced outside Pinegrap is left out: no invoice of it will ever
 * come here, so it would hold the limit for good. One placed before the day
 * the books start is left out once the account's opening balance is struck on
 * or after its day: the balance holds that debt then, and it would count
 * twice.
 *
 * @param int $account_id
 * @return int
 */
function erp_storefront_on_account_pending($account_id)
{
    return erp_storefront_on_account_waiting($account_id)['total'];
}

/**
 * The orders erp_storefront_on_account_pending() adds up, counted too: what a
 * typed invoice's credit warning says of them (erp_credit_invoice_warning()).
 *
 * The paid ones are counted when a receipt of theirs may be in the balance,
 * for the part of them it comes to. A receipt that may be the left out
 * order's is that order's first.
 *
 * @param int $account_id
 * @param int $except_order_id  an order to leave out, the one an invoice is made from; 0 for none
 * @return array  count, total (kurus, base currency), paid (the paid orders' part of total)
 */
function erp_storefront_on_account_waiting($account_id, $except_order_id = 0)
{
    $rows = (array) db_items("SELECT " . (pg_order_charged_ready() ? 'orders.charged_currency' : "''") . " AS currency, (orders.paid_at > 0) AS paid,
            (orders.id = '" . (int) $except_order_id . "') AS excepted, COUNT(*) AS waiting,
            COALESCE(SUM(orders.total), 0) AS amount, COALESCE(SUM(" . pg_order_base_sql('orders.total') . "), 0) AS base
        FROM orders WHERE " . erp_storefront_on_account_waiting_sql($account_id) . "
        GROUP BY 1, 2, 3");

    $sum = array('count' => 0, 'total' => 0, 'paid' => 0);
    $paid = array();
    $excepted = array();
    $paid_count = 0;

    foreach ($rows as $row) {
        if ((int) $row['paid'] === 1) {
            $paid[] = $row;

            if ((int) $row['excepted'] === 1) {
                $excepted[] = $row;
            } else {
                $paid_count += (int) $row['waiting'];
            }
        } elseif ((int) $row['excepted'] !== 1) {
            $sum['count'] += (int) $row['waiting'];
            $sum['total'] += (int) $row['base'];
        }
    }

    if ($paid_count > 0) {
        $held = erp_credit_unallocated($account_id);
        $sum['paid'] = max(0, erp_storefront_paid_orders_held($paid, $held) - erp_storefront_paid_orders_held($excepted, $held));
    }

    if ($sum['paid'] > 0) {
        $sum['count'] += $paid_count;
        $sum['total'] += $sum['paid'];
    }

    return $sum;
}

/**
 * How much of the credit limit the paid orders without an invoice hold: the
 * money that stands on the account beside what its documents ask for, as it
 * may be their receipts and is in the balance already, up to what the orders
 * come to. The balance itself does not say it: an open invoice hides a
 * receipt in it, and a deposit to be given back looks like one.
 *
 * An order is set against money in its own currency first, at the rate that
 * money was booked at, then against what is left in the others. Pure.
 *
 * @param array $paid  rows of currency ('' for the base), amount (minor units
 *                     of it) and base (kurus, base currency)
 * @param array $held  erp_storefront_unallocated()
 * @return int  kurus, base currency
 */
function erp_storefront_paid_orders_held($paid, $held)
{
    $orders = array();

    foreach ($paid as $row) {
        $code = strtoupper(trim((string) $row['currency']));
        $code = ($code === '') ? erp_base_currency() : $code;
        $orders[$code]['amount'] = ($orders[$code]['amount'] ?? 0) + (int) $row['amount'];
        $orders[$code]['base'] = ($orders[$code]['base'] ?? 0) + (int) $row['base'];
    }

    $holds = 0;
    $orders_left = 0;

    foreach ($orders as $code => $order) {
        $money = $held[$code] ?? array('amount' => 0, 'amount_base' => 0);
        $met = min($order['amount'], (int) $money['amount']);

        if ($met <= 0) {
            $orders_left += $order['base'];
            continue;
        }

        $holds += (int) round((int) $money['amount_base'] * ($met / (int) $money['amount']));
        $orders_left += $order['base'] - (int) round($order['base'] * ($met / $order['amount']));
    }

    $money_left = array_sum(array_column($held, 'amount_base')) - $holds;

    return $holds + max(0, min($orders_left, $money_left));
}

/**
 * The money a customer account holds that no document has taken, by currency
 * (erp_aging_unallocated_fold()). Every entry counts whatever day it carries,
 * as it does in the account's balance, and the account need not have an open
 * invoice.
 *
 * @param int $account_id
 * @return array  currency => amount (minor units of it), amount_base
 */
function erp_storefront_unallocated($account_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    $account_id = (int) $account_id;
    $day = '9999-12-31';
    $open = erp_opening_lines_joined(erp_aging_invoices('', $day, array('account_id' => $account_id)), $day, array($account_id));
    $moves = (array) db_items(erp_aging_unallocated_sql(array($account_id), 'sales', $day));

    return erp_aging_unallocated_fold($open, 'sales', $moves, erp_base_currency(), erp_fx_enabled())[$account_id] ?? array();
}

/**
 * The numbers of the first orders of erp_storefront_on_account_waiting().
 *
 * @param int  $account_id
 * @param int  $except_order_id
 * @param int  $limit
 * @param bool $paid  the paid ones among them: its paid is not 0
 * @return string[]
 */
function erp_storefront_on_account_waiting_numbers($account_id, $except_order_id, $limit, $paid)
{
    return array_map('strval', (array) db_values("SELECT orders.order_number FROM orders
        WHERE " . erp_storefront_on_account_waiting_sql($account_id, $except_order_id) . ($paid ? '' : ' AND orders.paid_at = 0') . "
        ORDER BY orders.id LIMIT " . max(1, (int) $limit)));
}

/**
 * The condition of the orders on the account that no invoice was written for
 * yet, paid or not, as erp_storefront_on_account_pending() describes them.
 *
 * @param int $account_id
 * @param int $except_order_id
 * @return string  SQL over orders
 */
function erp_storefront_on_account_waiting_sql($account_id, $except_order_id = 0)
{
    return "erp_on_account = 1
          AND erp_account_id = '" . (int) $account_id . "'
          AND erp_invoice_id = 0
          AND status IN ('complete', 'exported')
          AND NOT " . erp_order_outside_sql('orders') . erp_storefront_opened_sql($account_id)
        . (((int) $except_order_id > 0) ? " AND orders.id <> '" . (int) $except_order_id . "'" : '');
}

/**
 * Leaves out the orders placed before the books start that the account's
 * opening balance already holds: those of its day and before
 * (erp_opening_covers_order()).
 *
 * @param int $account_id
 * @return string  SQL, '' when no day is set or the account opened with nothing
 */
function erp_storefront_opened_sql($account_id)
{
    if (erp_books_start_date() === '') {
        return '';
    }

    $opened = (string) db_value("SELECT MAX(doc_date) FROM erp_account_transactions
        WHERE account_id = '" . (int) $account_id . "' AND kind = 'opening' AND amount <> 0");

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $opened)) {
        return '';
    }

    return ' AND NOT (' . erp_order_before_books_sql('orders') . ' AND orders.order_date < ' . (int) strtotime($opened . ' +1 day') . ')';
}

/**
 * Weighs an order about to go on the account (erp_storefront_on_account())
 * under the account's credit lock (erp_credit_lock()), with the limit, the
 * balance and the pending orders read after the lock: figures read earlier
 * miss an order another checkout put on the account meanwhile, and two
 * orders that each fit alone would both pass. When the order is allowed the
 * lock is kept, so the next checkout of the account waits until this order
 * is written; the caller gives it back (erp_credit_unlock()) once it is,
 * else the end of the request does.
 *
 * @param int $account_id
 * @param int $total  This order's total (kurus)
 * @return array  erp_storefront_on_account()'s answer, deposit
 *                (erp_credit_owed()) and busy (bool): the lock was not got in
 *                time and nothing was weighed
 */
function erp_storefront_on_account_hold($account_id, $total)
{
    $account_id = (int) $account_id;

    if (!erp_credit_lock($account_id)) {
        return array('allowed' => false, 'available' => 0, 'after' => 0, 'busy' => true);
    }

    $row = db_item("SELECT id, credit_limit, balance FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
    $row = is_array($row) ? $row : array('credit_limit' => 0, 'balance' => 0);
    $owed = erp_credit_owed($row);

    $check = erp_storefront_on_account((int) $row['credit_limit'], $owed['owed'], erp_storefront_on_account_pending($account_id), (int) $total);
    $check['deposit'] = $owed['deposit'];
    $check['busy'] = false;

    if (!$check['allowed']) {
        erp_credit_unlock($account_id);
    }

    return $check;
}

/**
 * The condition on erp_invoices that makes a document one of the customer's
 * own: an issued sales invoice or return of the account.
 *
 * @param int $account_id
 * @return string  SQL over erp_invoices AS i
 */
function erp_storefront_documents_sql($account_id)
{
    return "i.account_id = '" . (int) $account_id . "'
          AND i.direction = 'sales'
          AND i.doc_type IN ('invoice', 'return')
          AND i.status NOT IN ('draft', 'cancelled')
          AND i.full_number <> ''";
}

/**
 * How many documents the account has in all, in every currency, listed or
 * not. A list that is not full holds them all, so only a full one asks.
 *
 * @param int $account_id
 * @param int $listed  How many erp_storefront_documents() gave
 * @param int $limit   The most it was asked for
 * @return int
 */
function erp_storefront_document_count($account_id, $listed, $limit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');

    $lines = ((int) $listed < (int) $limit) ? 0 : count(erp_storefront_opening_documents($account_id));

    return pg_acct_newest_total($listed, $limit, "SELECT COUNT(*)" . (($lines > 0) ? ' + ' . $lines : '') . " FROM erp_invoices i WHERE " . erp_storefront_documents_sql($account_id));
}

/**
 * The open lines of the account's opening balance the customer owes, as rows
 * of erp_storefront_documents(): the old documents behind them are in no
 * invoice, and the overdue total counts them. The id is the line's below zero
 * and opening is true: there is no invoice to open.
 *
 * @param int $account_id
 * @return array
 */
function erp_storefront_opening_documents($account_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    $rows = array();

    foreach (erp_opening_lines_joined(array(), date('Y-m-d'), array((int) $account_id)) as $line) {
        if ((string) $line['direction'] !== 'sales') {
            continue;
        }

        $line['id'] = -(int) $line['opening_txn_id'];
        $line['doc_type'] = 'invoice';
        $line['opening'] = true;
        $line['order_number'] = '';
        $line['paid_total'] = (int) $line['grand_total'] - (int) $line['open'];
        $line['state'] = erp_storefront_document_state('invoice', $line['open'], $line['days'], $line['paid_total']);
        $rows[] = $line;
    }

    return $rows;
}

/**
 * What a list that holds only the newest documents says of the rest.
 *
 * @param int $listed
 * @param int $total  erp_storefront_document_count()
 * @return string  '' when everything is listed
 */
function erp_storefront_documents_note($listed, $total)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');

    return pg_acct_newest_note('documents', $listed, $total);
}

/**
 * The account's issued sales invoices and returns, newest first, the open
 * lines of its opening balance among them (erp_storefront_opening_documents()).
 *
 * Drafts and cancelled documents are never shown; a document without a
 * number has not been issued. Each row carries the invoice columns and:
 * open (kurus, document currency), open_base, days (past due, 0 when nothing
 * is owed) and state (erp_storefront_document_state()).
 *
 * @param int $account_id
 * @param int $limit  At most this many documents
 * @return array
 */
function erp_storefront_documents($account_id, $limit = 50)
{
    $account_id = (int) $account_id;
    $limit = max(1, min(500, (int) $limit));

    if ($account_id <= 0) {
        return array();
    }

    $today = date('Y-m-d');
    $open = array();

    foreach (erp_aging_invoices('sales', $today, array('account_id' => $account_id)) as $aged) {
        $open[(int) $aged['id']] = $aged;
    }

    $rows = (array) db_items("SELECT i.id, i.doc_type, i.full_number, i.issue_date, i.due_date, i.currency,
            i.grand_total, i.grand_total_base, i.paid_total, i.status, i.order_id,
            " . erp_aging_due_sql('i') . " AS effective_due
        FROM erp_invoices i
        WHERE " . erp_storefront_documents_sql($account_id) . "
        ORDER BY i.issue_date DESC, i.id DESC
        LIMIT " . $limit);
    $rows = erp_invoices_order_numbers($rows);

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
    $orders = erp_overdue_orders($rows);
    $returned = array();

    foreach ($rows as $row) {
        // Its returns are asked for only where they tell something: on a
        // future-dated invoice, and on one that is closed with nothing settled.
        $asked = !isset($open[(int) $row['id']]) && ((string) $row['doc_type'] === 'invoice')
            && (((string) $row['issue_date'] > $today) || ((int) $row['paid_total'] <= 0));
        $returned[(int) $row['id']] = $asked ? erp_invoice_returned_total((int) $row['id']) : 0;
    }

    // At most what the reminders ask for: of an invoice of several orders the
    // unpaid ones alone, nothing (no entry) once its orders are paid.
    $owed = array_column(erp_overdue_unpaid_documents(array_map(function ($row) use ($open, $returned) {
        $id = (int) $row['id'];

        return array('open' => (int) ($open[$id]['open'] ?? max(0, (int) $row['grand_total'] - (int) $row['paid_total'] - $returned[$id]))) + $row;
    }, $rows), $orders), 'open', 'id');
    $exchange = erp_exchange_orders_asked($orders);

    foreach ($rows as $index => $row) {
        $aged = $open[(int) $row['id']] ?? null;
        $rows[$index] = erp_storefront_document_figures($row, $aged, $today, $returned[(int) $row['id']], !isset($owed[$row['id']]),
            $exchange[(int) $row['order_id']] ?? $owed[$row['id']] ?? null) + $row;
    }

    $lines = erp_storefront_opening_documents($account_id);

    if (!$lines) {
        return $rows;
    }

    $rows = array_merge($rows, $lines);

    usort($rows, function ($a, $b) {
        return strcmp((string) $b['issue_date'], (string) $a['issue_date']) ?: ((int) $b['id'] - (int) $a['id']);
    });

    return array_slice($rows, 0, $limit);
}

/**
 * Which of these documents belong to an order that is paid, though the ledger
 * may still wait for the receipt: the reminders' own rule
 * (erp_overdue_unpaid_documents()).
 *
 * @param array      $rows    documents with id and order_id
 * @param array|null $orders  erp_overdue_orders() of them when already read
 * @return array  document id => true
 */
function erp_storefront_paid_ids($rows, $orders = null)
{
    if (!$rows) {
        return array();
    }

    $unpaid = array_column(erp_overdue_unpaid_documents($rows, ($orders === null) ? erp_overdue_orders($rows) : $orders), 'id');

    return array_fill_keys(array_map('intval', array_diff(array_column($rows, 'id'), $unpaid)), true);
}

/**
 * The ledger's position without what the invoices of paid orders still ask
 * for: the customer has paid that, only its receipt is not written yet. Money
 * the account holds unallocated may be that very receipt and is in the
 * position already, so in each currency it is set against them first. The base
 * currency part is the ledger's (open_ledger), as the position is. Pure.
 *
 * @param array $position  From erp_reconciliation_balance()
 * @param array $paid      erp_aging_invoices() rows of paid orders
 * @param array $held      erp_aging_unallocated() of the account: currency => amount
 * @return array  the position
 */
function erp_storefront_paid_orders_off($position, $paid, $held)
{
    $open = array();

    foreach ($paid as $row) {
        $code = erp_fx_money_currency($row);
        $open[$code]['amount'] = ($open[$code]['amount'] ?? 0) + (int) $row['open'];
        $open[$code]['base'] = ($open[$code]['base'] ?? 0) + (int) ($row['open_ledger'] ?? $row['open_base']);
    }

    foreach ($open as $code => $sum) {
        $amount = max(0, $sum['amount'] - (int) ($held[$code]['amount'] ?? 0));
        $base = (int) round($sum['base'] * ($amount / $sum['amount']));
        $position['base'] -= $base;

        if (((string) $position['currency'] === (string) $code)) {
            $position['fc'] -= $amount;
        } else {
            $position['other'] -= $base;
        }
    }

    return $position;
}

/**
 * What one document of the "My Invoices" widget is owed and how it reads.
 * Pure.
 *
 * The aging row gives the figures when there is one. The aging scan stops
 * at today, so an invoice dated after today has none: it is owed all the
 * same, so what it asks for less what was collected and returned on it is
 * open, and it is not late. Anything else without an aging row owes nothing.
 *
 * @param array      $row       erp_invoices row: doc_type, issue_date,
 *                              grand_total, grand_total_base, paid_total
 * @param array|null $aged      Its erp_aging_invoices() row, null for none
 * @param string     $today     Y-m-d
 * @param int        $returned  erp_invoice_returned_total() of an invoice
 *                              without an aging row
 * @param bool       $order_paid  its orders are paid (erp_overdue_unpaid_documents()):
 *                              the customer owes nothing on it, though the
 *                              ledger waits for the receipt
 * @param int|null   $at_most   what the buyer still owes of it: of an exchange
 *                              order erp_exchange_orders_asked(), of an invoice
 *                              of several orders the unpaid ones; null for no limit
 * @return array  open, open_base, days, state (erp_storefront_document_state())
 */
function erp_storefront_document_figures($row, $aged, $today, $returned = 0, $order_paid = false, $at_most = null)
{
    $open = 0;
    $open_base = 0;
    $days = 0;

    if ($aged !== null) {
        $open = (int) $aged['open'];
        $open_base = (int) $aged['open_base'];
        $days = (int) $aged['days'];
    } elseif (((string) $row['doc_type'] === 'invoice') && ((string) $row['issue_date'] > (string) $today)) {
        $total = (int) $row['grand_total'];
        $open = max(0, $total - (int) $row['paid_total'] - (int) $returned);
        $open_base = ($total > 0) ? (int) round((int) ($row['grand_total_base'] ?? $total) * ($open / $total)) : 0;
    }

    if ($order_paid && ($open > 0)) {
        return array('open' => 0, 'open_base' => 0, 'days' => 0, 'state' => 'paid');
    }

    if (($at_most !== null) && ($open > $at_most)) {
        $open_base = (int) round($open_base * ($at_most / $open));
        $open = (int) $at_most;
    }

    return array(
        'open' => $open,
        'open_base' => $open_base,
        'days' => $days,
        'state' => erp_storefront_document_state($row['doc_type'], $open, $days, (int) $row['paid_total'], $returned),
    );
}

/**
 * The balance the customer reads, and its currency. Pure.
 *
 * An account kept in another currency reads in it only while that figure is
 * the whole of what is owed: it counts the movements made in that currency
 * alone, so a customer of a euro account who paid in dollars read that they
 * still owed the euros, beside a statement that said nothing was owed. With
 * money of another currency on the account, or foreign currencies switched
 * off (new invoices are then in the base currency), it is the ledger's base
 * balance, the figure the statement states first.
 *
 * @param array  $position  From erp_reconciliation_balance()
 * @param string $base      erp_base_currency()
 * @param bool   $fx_on     erp_fx_enabled()
 * @return array  balance (kurus, signed: positive = the customer owes), currency
 */
function erp_storefront_balance($position, $base, $fx_on)
{
    $currency = (string) $position['currency'];

    if (!$fx_on || ($currency === '') || ($currency === $base) || ((int) $position['other'] !== 0)) {
        return array('balance' => (int) $position['base'], 'currency' => $base);
    }

    return array('balance' => (int) $position['fc'], 'currency' => $currency);
}

/**
 * The account's figures for the top of the widget.
 *
 * The balance is the ledger's as of today, in the currency
 * erp_storefront_balance() picks; the overdue total is what the aging module
 * counts late, in the base currency, the open lines of the opening balance
 * among it. The invoice of an order that is paid is in
 * neither (erp_storefront_paid_ids()), and of an exchange order's invoice the
 * unpaid difference alone is in them. Money the account holds that no invoice
 * has taken is named beside them and taken off neither; what the invoices of
 * paid orders still ask for is set against it first, as it may be their
 * receipt.
 *
 * @param int $account_id
 * @return array  balance (kurus, signed: positive = the customer owes),
 *                currency, overdue (kurus, base currency), overdue_count,
 *                held (erp_held_money()), deposits (erp_held_deposit_amounts())
 */
function erp_storefront_account_figures($account_id)
{
    $account_id = (int) $account_id;
    $today = date('Y-m-d');
    $position = erp_reconciliation_balance($account_id, $today);

    $overdue = 0;
    $count = 0;

    // Both directions: the money the account holds is measured against all of
    // its open documents (erp_aging_unallocated()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $open_rows = erp_opening_lines_joined(erp_aging_invoices('', $today, array('account_id' => $account_id)), $today, array($account_id));
    $sales = array_values(array_filter($open_rows, function ($row) {
        return (string) $row['direction'] === 'sales';
    }));
    // What the customer is asked for, by the reminders' rule; the rest of each
    // document is paid as far as they are concerned.
    $orders = erp_overdue_orders($sales);
    $asked = erp_overdue_unpaid_documents($sales, $orders);
    $asked = array_combine(array_map('erp_overdue_row_key', $asked), $asked);
    $paid = array();

    foreach ($sales as $aged) {
        $row = $asked[erp_overdue_row_key($aged)] ?? array('open' => 0, 'open_base' => 0);
        $off = (int) $aged['open'] - (int) $row['open'];

        if ($off > 0) {
            $paid[] = array(
                'open' => $off,
                'open_base' => (int) $aged['open_base'] - (int) $row['open_base'],
                'open_ledger' => (int) round((int) ($aged['open_ledger'] ?? $aged['open_base']) * ($off / (int) $aged['open'])),
            ) + $aged;
        }

        if (((int) $row['open'] > 0) && ((int) $aged['days'] > 0)) {
            $overdue += (int) $row['open_base'];
            $count++;
        }
    }

    if ($paid) {
        $position = erp_storefront_paid_orders_off($position, $paid, erp_aging_unallocated($open_rows, 'sales', $today)[$account_id] ?? array());
    }

    return erp_storefront_balance($position, erp_base_currency(), erp_fx_enabled()) + array(
        'overdue' => $overdue,
        'overdue_count' => $count,
        'held' => erp_held_money($account_id, $today, 'sales', erp_overdue_unpaid_documents($open_rows, $orders)),
        'deposits' => erp_held_deposit_amounts($account_id, 'sales', $today),
    );
}

/**
 * One issued sales invoice or return of the account, or null when the
 * document is not the account's, not issued, cancelled or not a sales
 * document. The storefront answers every null the same way, so a guessed
 * number says nothing about whether it exists.
 *
 * @param int $account_id
 * @param int $invoice_id
 * @return array|null  id, full_number, doc_type
 */
function erp_storefront_document($account_id, $invoice_id)
{
    $account_id = (int) $account_id;
    $invoice_id = (int) $invoice_id;

    if (($account_id <= 0) || ($invoice_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT id, full_number, doc_type FROM erp_invoices
        WHERE id = '" . $invoice_id . "'
          AND account_id = '" . $account_id . "'
          AND direction = 'sales'
          AND doc_type IN ('invoice', 'return')
          AND status NOT IN ('draft', 'cancelled')
          AND full_number <> ''
        LIMIT 1");

    return is_array($row) ? $row : null;
}
