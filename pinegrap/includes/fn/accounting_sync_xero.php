<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Xero's driver for the accounting sync (pg_accounting_sync_dispatch()):
 * each queued row of the table accounting_sync becomes what Xero keeps for
 * it in the organisation the site books into.
 *
 * - A sale is an AUTHORISED sales invoice (ACCREC) on the buyer's contact,
 *   its lines on the income account with the tax rate matched on Xero's
 *   Connections page and the site's own tax amount.
 * - A payment is a Xero payment of that invoice into the clearing account
 *   (online payments) or the bank account (offline, transfer, cash). Without
 *   the ERP module the part gift cards paid is a second payment, into the
 *   Gift cards account, and a gift card product's line is booked there too.
 * - A line paid on the customer's behalf is booked to the account chosen for
 *   such lines, never to income; a document with one waits for the account.
 * - A refund is an AUTHORISED credit note (ACCRECCREDIT). Without the ERP
 *   module it is paid out at once, unless the refund was store credit or a
 *   gift card; with it, the receipt that pays the return pays it out.
 * - A cancelled ERP invoice, return or receipt voids what was sent: the
 *   invoice or credit note VOIDED, the payment DELETED.
 *
 * The buyer is a Xero contact found by its pairing, else by e-mail, else
 * made; a product is an item not tracked as stock, found by its pairing,
 * else by its code (the product's SKU), else made. Both pairings are kept.
 * A line that goes as one instead of its quantity is on a second item of the
 * product that tracks no stock (pg_accounting_sync_xero_one_piece()).
 *
 * Every create and update carries the row's Idempotency-Key
 * (pg_accounting_sync_key()), so a retried call does not make a second
 * record. A call answered with few requests left in the minute holds the
 * next ones (pg_accounting_sync_xero_pause()).
 *
 * The pure parts are tested in tests/accounting_sync_xero_test.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_one_piece.php');

// How long a row waits that is not ready yet (its sale not sent, a rate not
// matched, an account not chosen), in seconds.
define('PG_ACCOUNTING_SYNC_XERO_NOT_READY', 900);

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * An amount in minor units as Xero takes it: a decimal with two places.
 * Pure.
 *
 * @param int $minor
 * @return float
 */
function pg_accounting_sync_xero_amount($minor)
{
    return round(((int) $minor) / 100, 2);
}

/**
 * A quantity as Xero takes it, up to four places. Pure.
 *
 * @param mixed $quantity
 * @return float|int
 */
function pg_accounting_sync_xero_quantity($quantity)
{
    $quantity = round((float) $quantity, 4);

    return (floor($quantity) == $quantity) ? (int) $quantity : $quantity;
}

/**
 * Which chosen account a payment goes to: the bank account for money that
 * comes in by transfer, in cash or on delivery, the clearing account for a
 * payment service or a card, which pays out later. Pure.
 *
 * @param string $method orders.payment_method or erp_cash_transactions.payment_method
 * @return string bank or clearing
 */
function pg_accounting_sync_xero_payment_role($method)
{
    return in_array((string) $method, array('Offline Payment', 'cash', 'transfer'), true) ? 'bank' : 'clearing';
}

/**
 * How an order's sale was paid: the part gift cards gave (what the cards
 * really gave, SUM(applied_gift_cards.amount), never more than the sale)
 * and the part the payment service took (orders.total, never more than the
 * sale leaves). A card that fell short leaves the rest owing. Pure.
 *
 * @param int $grand_total the sale, minor units
 * @param int $paid        orders.total
 * @param int $cards       what the gift cards gave
 * @return array cards, service (minor units)
 */
function pg_accounting_sync_gift_card_split($grand_total, $paid, $cards)
{
    $grand_total = max(0, (int) $grand_total);
    $cards = min(max(0, (int) $cards), $grand_total);

    return array('cards' => $cards, 'service' => min(max(0, (int) $paid), $grand_total - $cards));
}

/**
 * The currency an order's sale and refunds are sent in: the one it was
 * charged in, as its amounts are kept in it (a marketplace order in euros),
 * the base currency for a home order. Needs includes/erp/order_bridge.php.
 * Pure.
 *
 * @param array  $order orders row: charged_currency (optional)
 * @param string $base  erp_base_currency()
 * @return string
 */
function pg_accounting_sync_order_currency(array $order, $base)
{
    return erp_order_invoice_currency($order, $base)['currency'];
}

/**
 * Why an order with a gift card waits: the Gift cards account is not
 * chosen. Pure but for lang().
 *
 * @param string $service Xero or QuickBooks
 * @return string
 */
function pg_accounting_sync_gift_card_account_missing($service)
{
    return lang(array(
        'string' => 'This order has a gift card: it waits until the Gift cards account is chosen on the Connections page of {var:1}.',
        'vars'   => (string) $service,
    ));
}

/**
 * Whether an order's sale needs the Gift cards account: it sells a gift
 * card product or gift cards paid part of it. Only such an order waits
 * while the account is not chosen. Pure.
 *
 * @param array $sale pg_accounting_sync_xero_order()
 * @return bool
 */
function pg_accounting_sync_gift_card_account_needed(array $sale)
{
    return ((int) ($sale['paid']['cards'] ?? 0) > 0)
        || pg_accounting_sync_sells_gift_card((array) ($sale['lines'] ?? array()), (array) ($sale['gift_card_products'] ?? array()));
}

/**
 * Whether any line sells a gift card product. Pure.
 *
 * @param array $lines              product_id
 * @param array $gift_card_products product ids of gift card products
 * @return bool
 */
function pg_accounting_sync_sells_gift_card(array $lines, array $gift_card_products)
{
    foreach ($lines as $line) {
        if (in_array((int) ($line['product_id'] ?? 0), $gift_card_products, true)) {
            return true;
        }
    }

    return false;
}

/**
 * The role of the account a line is booked to: gift_card for a gift card
 * product (a card sold is owed, not earned), on_behalf for a line paid on
 * the customer's behalf (passed on, not earned), income for the rest. Pure.
 *
 * @param array $line               product_id, on_behalf
 * @param array $gift_card_products product ids of gift card products
 * @return string
 */
function pg_accounting_sync_line_role(array $line, array $gift_card_products)
{
    if (in_array((int) ($line['product_id'] ?? 0), $gift_card_products, true)) {
        return 'gift_card';
    }

    return !empty($line['on_behalf']) ? 'on_behalf' : 'income';
}

/**
 * The wait of a document that holds a line paid on the customer's behalf
 * while no account is chosen for such lines, null for any other document.
 * Pure but for lang().
 *
 * @param array  $lines
 * @param array  $gift_card_products product ids of gift card products
 * @param array  $accounts           role => id, ...
 * @param string $service            Xero or QuickBooks
 * @return array|null the driver's answer
 */
function pg_accounting_sync_on_behalf_waits(array $lines, array $gift_card_products, array $accounts, $service)
{
    if ((string) ($accounts['on_behalf']['id'] ?? '') !== '') {
        return null;
    }

    foreach ($lines as $line) {
        if (pg_accounting_sync_line_role($line, $gift_card_products) === 'on_behalf') {
            return pg_accounting_sync_xero_not_ready(lang(array(
                'string' => 'A line is paid on the customer\'s behalf: the document waits until the account for such lines is chosen on the Connections page of {var:1}.',
                'vars'   => (string) $service,
            )));
        }
    }

    return null;
}

/**
 * The account a document's line is booked to (pg_accounting_sync_line_role()).
 * Pure.
 *
 * @param array $line               product_id, on_behalf
 * @param array $gift_card_products product ids of gift card products
 * @param array $accounts           role => id, ...
 * @return string
 */
function pg_accounting_sync_line_account(array $line, array $gift_card_products, array $accounts)
{
    return (string) ($accounts[pg_accounting_sync_line_role($line, $gift_card_products)]['id'] ?? '');
}

/**
 * Whether a refund recorded without the ERP module is money paid back. A
 * refund given as store credit or onto a gift card stays as credit on the
 * buyer's contact. Pure.
 *
 * @param string $refund_type order_refunds.refund_type
 * @return bool
 */
function pg_accounting_sync_xero_refund_paid_out($refund_type)
{
    $type = (string) $refund_type;

    return (strpos($type, 'credit') === false) && (strpos($type, 'gift_card') === false);
}

/**
 * A buyer as a Xero contact. The name is the company, else the person, else
 * the e-mail; ContactNumber names the site's record, for the books' own
 * search. Pure.
 *
 * @param array $buyer number, company, first_name, last_name, email
 * @return array a Contact
 */
function pg_accounting_sync_xero_contact($buyer)
{
    $first = trim((string) ($buyer['first_name'] ?? ''));
    $last = trim((string) ($buyer['last_name'] ?? ''));
    $email = trim((string) ($buyer['email'] ?? ''));
    $email = (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) ? $email : '';
    $name = trim((string) ($buyer['company'] ?? ''));

    if ($name === '') {
        $name = trim($first . ' ' . $last);
    }

    if ($name === '') {
        $name = ($email !== '') ? $email : 'Customer';
    }

    $contact = array('Name' => mb_substr($name, 0, 255));

    foreach (array('FirstName' => $first, 'LastName' => $last) as $key => $value) {
        if ($value !== '') {
            $contact[$key] = mb_substr($value, 0, 255);
        }
    }

    if ($email !== '') {
        $contact['EmailAddress'] = mb_substr($email, 0, 255);
    }

    if ((string) ($buyer['number'] ?? '') !== '') {
        $contact['ContactNumber'] = mb_substr((string) $buyer['number'], 0, 50);
    }

    return $contact;
}

/**
 * The where filter that finds a contact by e-mail, '' when the address
 * cannot be put into one. Pure.
 *
 * @param string $email
 * @return string
 */
function pg_accounting_sync_xero_email_where($email)
{
    $email = trim((string) $email);

    if ((filter_var($email, FILTER_VALIDATE_EMAIL) === false) || (strpbrk($email, '"\\') !== false)) {
        return '';
    }

    return 'EmailAddress=="' . $email . '"';
}

/**
 * A product's item code in Xero: its SKU when it fits Xero's 30 characters,
 * else one made from its id. Pure.
 *
 * @param string $sku        products.name
 * @param int    $product_id
 * @return string
 */
function pg_accounting_sync_xero_item_code($sku, $product_id)
{
    $sku = trim((string) $sku);

    if (($sku !== '') && (mb_strlen($sku) <= 30) && (strpbrk($sku, '"\\') === false)) {
        return $sku;
    }

    return 'pg-' . (int) $product_id;
}

/**
 * The code of a product's second item, the one of its lines that go as one,
 * within Xero's 30 characters (pg_accounting_one_piece_names()). Pure.
 *
 * @param string $sku        products.name
 * @param int    $product_id
 * @param bool   $again      the first is held by an item that is not to be used
 * @return string
 */
function pg_accounting_sync_xero_one_piece_code($sku, $product_id, $again = false)
{
    $sku = trim((string) $sku);
    $sku = (($sku !== '') && (strpbrk($sku, '"\\') === false)) ? $sku : 'pg-' . (int) $product_id;

    return pg_accounting_one_piece_names($sku, $product_id, 30)[$again ? 1 : 0];
}

/**
 * A product as a Xero item: sold, not tracked as stock (no inventory
 * account), as the site keeps its stock. Pure.
 *
 * @param string $code
 * @param string $name
 * @return array an Item
 */
function pg_accounting_sync_xero_item($code, $name)
{
    $name = trim((string) $name);

    return array(
        'Code'        => (string) $code,
        'Name'        => mb_substr(($name !== '') ? $name : (string) $code, 0, 50),
        'IsSold'      => true,
        'IsPurchased' => false,
    );
}

/**
 * The tax rates a document's lines need matched that are not:
 * pg_accounting_sync_tax_local_id() ids, smallest first. Pure.
 *
 * @param array $lines      tax_rate
 * @param array $tax_types  tax rate id => Xero TaxType
 * @return int[]
 */
function pg_accounting_sync_xero_unmatched(array $lines, array $tax_types)
{
    $missing = array();

    foreach ($lines as $line) {
        $id = pg_accounting_sync_tax_local_id($line['tax_rate'] ?? 0);

        if (!isset($tax_types[$id]) || ((string) $tax_types[$id] === '')) {
            $missing[$id] = $id;
        }
    }

    sort($missing);

    return array_values($missing);
}

/**
 * What a document's line goes as: the quantity, unit price, discount and
 * text that come to its amount. Pure.
 *
 * Xero works a line out as Quantity × UnitAmount − DiscountAmount, and takes
 * a DiscountAmount on a sales invoice only. A credit note's discounted line,
 * and a line whose total is not its quantity times its price (a part of a
 * line returned, rounded on its own), go at the amount the site has: the
 * quantity at the price after the discount when it divides, else one at the
 * line's amount with the quantity named in the description.
 *
 * A price finer than a hundredth goes as it is, with four decimals at most
 * (pg_accounting_sync_xero_places()), where it comes to the line's total;
 * else the line is one at its total, the quantity and price named.
 *
 * @param array $line      as for pg_accounting_sync_xero_line()
 * @param bool  $discounts the document takes a DiscountAmount (ACCREC)
 * @return array description, quantity, unit_price and discount (minor units),
 *               price (an exact price, else null), and one_piece: it goes as
 *               one though its quantity is another
 */
function pg_accounting_sync_xero_split(array $line, $discounts)
{
    $description = trim((string) ($line['description'] ?? ''));
    $description = ($description !== '') ? $description : '-';
    $quantity = pg_accounting_sync_xero_quantity($line['quantity'] ?? 1);
    $sold = $quantity;
    $unit_price = (int) ($line['unit_price'] ?? 0);
    $discount = (int) ($line['discount_amount'] ?? 0);
    $product = (int) round((float) $quantity * $unit_price);
    $gross = isset($line['line_total']) ? (int) $line['line_total'] : $product;
    $price = null;

    if (!empty($line['unit_price_fine']) && (erp_price_fine_of($line, 'unit_price') !== array())) {
        $price = erp_price_exact($line, 'unit_price');
        // Xero does not say which way it rounds a half, so a product near
        // one is not left to it; a bound alone, no amount comes from it.
        $half = abs(abs(fmod((float) $price * (float) $quantity * 100, 1)) - 0.5) < 0.001;

        if ($half || (erp_price_decimal($price) === null) || (($discount !== 0) && !$discounts) || ((int) erp_price_line_total($price, $quantity) !== $gross)) {
            $description = erp_line_sent_text(array('description' => $description, 'one_piece' => array('quantity' => $quantity, 'unit_code' => $line['unit_code'] ?? '', 'price' => $price)), 4000);
            $unit_price = $gross - ($discounts ? 0 : $discount);
            $discount = $discounts ? $discount : 0;
            $quantity = 1;
            $price = null;
        }
    } elseif ((($discount !== 0) && !$discounts) || ($gross !== $product)) {
        $net = $gross - $discount;
        $divides = is_int($quantity) && ($quantity > 0) && (($net % $quantity) === 0);
        $unit_price = $divides ? intdiv($net, $quantity) : $net;
        $description = $divides ? $description : $quantity . ' × ' . $description;
        $quantity = $divides ? $quantity : 1;
        $discount = 0;
    }

    return array('description' => $description, 'quantity' => $quantity, 'unit_price' => $unit_price, 'discount' => $discount, 'price' => $price,
        'one_piece' => ($quantity === 1) && ($sold !== 1));
}

/**
 * Whether a line is on its product's second item
 * (pg_accounting_one_piece_line()). Pure.
 *
 * @param array $line      product_id, sale_line (the sold line, when known), and
 *                         as for pg_accounting_sync_xero_line()
 * @param bool  $discounts the document takes a DiscountAmount (ACCREC)
 * @return bool
 */
function pg_accounting_sync_xero_one_piece(array $line, $discounts)
{
    // What was sold went on a sales invoice, which takes a discount.
    return pg_accounting_one_piece_line($line, function (array $line, $sold) use ($discounts) {
        return pg_accounting_sync_xero_split($line, $sold || $discounts);
    });
}

/**
 * A credit note's line as the lines it is sent as. One that gives back whole
 * units of a line sold on the product's own item must give their count back
 * there, and a credit note takes no discount: an amount the units do not
 * divide goes as two lines a hundredth apart (3 for 14.00: 2 at 4.67 and 1
 * at 4.66). Any other line stays one. Pure.
 *
 * @param array $line sale_line (the sold line, when known), and as for
 *                    pg_accounting_sync_xero_line()
 * @return array[]
 */
function pg_accounting_sync_xero_credit_lines(array $line)
{
    $quantity = pg_accounting_sync_xero_quantity($line['quantity'] ?? 1);
    $net = (int) ($line['line_total'] ?? 0) - (int) ($line['discount_amount'] ?? 0);

    if (!isset($line['sale_line']) || !is_int($quantity) || ($net <= 0) || ((int) ($line['product_id'] ?? 0) <= 0)
        || pg_accounting_sync_xero_one_piece($line, false) || !pg_accounting_sync_xero_split($line, false)['one_piece']) {
        return array($line);
    }

    $price = intdiv($net, $quantity);
    $dearer = $net % $quantity;
    $tax = (int) ($line['tax_total'] ?? 0);
    $dearer_tax = (int) round($tax * $dearer * ($price + 1) / $net);
    $lines = array();

    foreach (array(array($dearer, $price + 1, $dearer_tax), array($quantity - $dearer, $price, $tax - $dearer_tax)) as $part) {
        if ($part[0] > 0) {
            $lines[] = array('quantity' => $part[0], 'unit_price' => $part[1], 'unit_price_fine' => 0, 'line_total' => $part[0] * $part[1],
                'discount_amount' => 0, 'tax_total' => $part[2]) + $line;
        }
    }

    return $lines;
}

/**
 * A document's line as Xero takes it (pg_accounting_sync_xero_split()),
 * amounts without tax, the tax the site charged given as it is. Pure.
 *
 * @param array  $line       description, quantity, unit_price, discount_amount, tax_rate,
 *                           tax_total (erp_order_lines() or erp_invoice_items shape)
 * @param array  $tax_types  tax rate id => Xero TaxType
 * @param string $account_id the income account
 * @param string $item_code  the item, '' for a line without a product
 * @param bool   $discounts  the document takes a DiscountAmount (ACCREC)
 * @return array a LineItem
 */
function pg_accounting_sync_xero_line(array $line, array $tax_types, $account_id, $item_code, $discounts = true)
{
    $split = pg_accounting_sync_xero_split($line, $discounts);

    $item = array(
        'Description' => mb_substr($split['description'], 0, 4000),
        'Quantity'    => $split['quantity'],
        'UnitAmount'  => ($split['price'] !== null) ? (float) $split['price'] : pg_accounting_sync_xero_amount($split['unit_price']),
        'AccountID'   => (string) $account_id,
        'TaxType'     => (string) ($tax_types[pg_accounting_sync_tax_local_id($line['tax_rate'] ?? 0)] ?? ''),
        'TaxAmount'   => pg_accounting_sync_xero_amount($line['tax_total'] ?? 0),
    );

    if ($split['discount'] > 0) {
        $item['DiscountAmount'] = pg_accounting_sync_xero_amount($split['discount']);
    }

    if ((string) $item_code !== '') {
        $item['ItemCode'] = (string) $item_code;
    }

    return $item;
}

/**
 * A refund recorded without lines (order_refunds) shared over the sale's
 * tax rates in proportion to what each rate came to, largest remainder
 * first, so the shares add up to the refund. Pure.
 *
 * @param int   $amount refund, minor units, tax included
 * @param array $lines  the sale's lines: line_total, discount_amount, tax_total, tax_rate
 * @return array tax rate id => amount, tax included
 */
function pg_accounting_sync_xero_refund_shares($amount, array $lines)
{
    $totals = array();

    foreach ($lines as $line) {
        $id = pg_accounting_sync_tax_local_id($line['tax_rate'] ?? 0);
        $totals[$id] = ($totals[$id] ?? 0) + pg_accounting_sync_line_gross($line);
    }

    return pg_accounting_sync_share_out($amount, $totals);
}

/**
 * What a sale's line came to, tax included, never below 0. Pure.
 *
 * @param array $line line_total, discount_amount, tax_total
 * @return int
 */
function pg_accounting_sync_line_gross(array $line)
{
    return max(0, (int) ($line['line_total'] ?? 0) - (int) ($line['discount_amount'] ?? 0) + (int) ($line['tax_total'] ?? 0));
}

/**
 * An amount shared over parts in proportion to what each came to, largest
 * remainder first, so the shares add up to the amount; with nothing to share
 * by, the first part takes it all. Parts left with 0 are dropped. Pure.
 *
 * @param int   $amount minor units
 * @param array $totals key => what the part came to
 * @return array key => share
 */
function pg_accounting_sync_share_out($amount, array $totals)
{
    $amount = max(0, (int) $amount);
    $sum = array_sum($totals);

    if (($sum <= 0) || ($amount === 0)) {
        reset($totals);

        return ($amount > 0) ? array((key($totals) ?? 0) => $amount) : array();
    }

    $shares = array();
    $remainders = array();

    foreach ($totals as $key => $total) {
        $exact = $amount * $total / $sum;
        $shares[$key] = (int) floor($exact);
        $remainders[$key] = $exact - $shares[$key];
    }

    arsort($remainders);

    foreach (array_keys($remainders) as $key) {
        if (array_sum($shares) >= $amount) {
            break;
        }

        $shares[$key]++;
    }

    return array_filter($shares);
}

/**
 * The part of a sale a line belongs to when money given back is shared over
 * it: its tax rate and the account it was booked to. Pure.
 *
 * @param array $line               product_id, on_behalf, tax_rate
 * @param array $gift_card_products product ids of gift card products
 * @return string "rate id|role"
 */
function pg_accounting_sync_part_key(array $line, array $gift_card_products)
{
    return pg_accounting_sync_tax_local_id($line['tax_rate'] ?? 0) . '|' . pg_accounting_sync_line_role($line, $gift_card_products);
}

/**
 * What a part's key says, with its amount. Pure.
 *
 * @param string $key    pg_accounting_sync_part_key()
 * @param int    $amount
 * @return array tax_rate_id, role, amount
 */
function pg_accounting_sync_part($key, $amount)
{
    list($rate_id, $role) = explode('|', (string) $key);

    return array('tax_rate_id' => (int) $rate_id, 'role' => $role, 'amount' => (int) $amount);
}

/**
 * A refund recorded without lines (order_refunds) shared over the sale's
 * tax rates and, within a rate, over the account each line was booked to:
 * a gift card product's part goes back off the Gift cards account it was
 * sold onto, a part paid on the customer's behalf off that account, the
 * rest off income. Before, the whole refund came off income while the
 * card's sale stayed owed on the Gift cards account. Pure.
 *
 * @param int   $amount             refund, minor units, tax included
 * @param array $lines              the sale's lines: product_id, on_behalf, line_total,
 *                                  discount_amount, tax_total, tax_rate
 * @param array $gift_card_products product ids of gift card products
 * @return array[] tax_rate_id, role, amount; in the order the parts first come
 */
function pg_accounting_sync_refund_parts($amount, array $lines, array $gift_card_products)
{
    $totals = array();

    foreach ($lines as $line) {
        $key = pg_accounting_sync_part_key($line, $gift_card_products);
        $totals[$key] = ($totals[$key] ?? 0) + pg_accounting_sync_line_gross($line);
    }

    if (!$totals) {
        $totals['0|income'] = 0;
    }

    $parts = array();

    foreach (pg_accounting_sync_share_out($amount, $totals) as $key => $share) {
        $parts[] = pg_accounting_sync_part($key, $share);
    }

    return $parts;
}

/**
 * The tax inside an amount that includes it, at a rate. Pure.
 *
 * @param int $gross    minor units
 * @param int $local_id the rate in thousandths of a percent
 * @return int
 */
function pg_accounting_sync_xero_tax_inside($gross, $local_id)
{
    $local_id = max(0, (int) $local_id);

    if ($local_id === 0) {
        return 0;
    }

    return (int) round(((int) $gross) * $local_id / (100000 + $local_id));
}

/**
 * A sales invoice or credit note. Pure.
 *
 * @param array $document type (ACCREC or ACCRECCREDIT), contact_id, date, due_date,
 *                        currency, reference, number, lines, inclusive
 * @return array an Invoice or a CreditNote
 */
function pg_accounting_sync_xero_document(array $document)
{
    $body = array(
        'Type'            => (string) $document['type'],
        'Contact'         => array('ContactID' => (string) $document['contact_id']),
        'Date'            => (string) $document['date'],
        'LineAmountTypes' => !empty($document['inclusive']) ? 'Inclusive' : 'Exclusive',
        'LineItems'       => array_values($document['lines']),
        'Status'          => 'AUTHORISED',
    );

    if ((string) ($document['currency'] ?? '') !== '') {
        $body['CurrencyCode'] = (string) $document['currency'];
    }

    if ($document['type'] === 'ACCREC') {
        $body['DueDate'] = (string) (($document['due_date'] ?? '') !== '' ? $document['due_date'] : $document['date']);
    }

    if ((string) ($document['number'] ?? '') !== '') {
        $body[($document['type'] === 'ACCREC') ? 'InvoiceNumber' : 'CreditNoteNumber'] = mb_substr((string) $document['number'], 0, 255);
    }

    if ((string) ($document['reference'] ?? '') !== '') {
        $body['Reference'] = mb_substr((string) $document['reference'], 0, 255);
    }

    return $body;
}

/**
 * A payment of an invoice or a paid out credit note. Pure.
 *
 * @param string $kind       Invoice or CreditNote
 * @param string $remote_id  the InvoiceID or CreditNoteID
 * @param string $account_id
 * @param string $date       Y-m-d
 * @param int    $amount     minor units
 * @param string $reference
 * @return array a Payment
 */
function pg_accounting_sync_xero_payment($kind, $remote_id, $account_id, $date, $amount, $reference)
{
    $key = ($kind === 'CreditNote') ? 'CreditNoteID' : 'InvoiceID';
    $payment = array(
        $kind     => array($key => (string) $remote_id),
        'Account' => array('AccountID' => (string) $account_id),
        'Date'    => (string) $date,
        'Amount'  => pg_accounting_sync_xero_amount($amount),
    );

    if ((string) $reference !== '') {
        $payment['Reference'] = mb_substr((string) $reference, 0, 255);
    }

    return $payment;
}

/**
 * The statement that reads every settlement an ERP receipt made, oldest
 * first: one row per invoice or return it settled. Money on a line of an
 * opening balance is not among them, as the other side has no such document.
 * Pure.
 *
 * @param int $receipt_id erp_cash_transactions.id
 * @return string
 */
function pg_accounting_sync_receipt_settlements_sql($receipt_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    return "SELECT s.id, s.invoice_id, s.amount FROM " . pg_erp_settlements_sql("e.account_txn_id IN (SELECT t.id FROM erp_account_transactions t
            WHERE t.doc_type IN ('collection', 'payment') AND t.doc_id = '" . (int) $receipt_id . "')") . " s
        WHERE s.invoice_id > 0
        ORDER BY s.id";
}

/**
 * A receipt's settlements as the drivers send them: those of an amount,
 * as whole numbers, in the order of their ids. Pure.
 *
 * @param array $rows pg_accounting_sync_receipt_settlements_sql() rows
 * @return array id, invoice_id, amount (minor units)
 */
function pg_accounting_sync_receipt_settlement_rows(array $rows)
{
    $settlements = array();

    foreach ($rows as $row) {
        if (!is_array($row) || ((int) ($row['amount'] ?? 0) <= 0)) {
            continue;
        }

        $settlements[(int) ($row['id'] ?? 0)] = array('id' => (int) ($row['id'] ?? 0), 'invoice_id' => (int) ($row['invoice_id'] ?? 0),
            'amount' => (int) $row['amount']);
    }

    ksort($settlements);

    return array_values($settlements);
}

/**
 * Every settlement of an ERP receipt (pg_accounting_sync_receipt_settlement_rows()).
 *
 * @param int $receipt_id
 * @return array
 */
function pg_accounting_sync_receipt_settlements($receipt_id)
{
    return pg_accounting_sync_receipt_settlement_rows(db_items(pg_accounting_sync_receipt_settlements_sql($receipt_id)));
}

/**
 * The payments an ERP receipt still makes in Xero, one per settlement,
 * which Xero takes per invoice. The first settlement's keeps the row's own
 * `create` key, as a receipt of one invoice always had; each other's is
 * keyed by its settlement, so a retry sends none twice. A settlement whose
 * payment was made on an earlier try (paid) is left out. Pure.
 *
 * @param array $settlements id, kind (Invoice, CreditNote), remote_id, amount, paid (PaymentID or ''),
 *                           before (what was kept of an earlier payment, pg_accounting_sync_operation())
 * @return array settlement, first, operation, kind, remote_id, amount
 */
function pg_accounting_sync_xero_receipt_payments(array $settlements)
{
    $payments = array();
    $first = true;

    foreach ($settlements as $settlement) {
        $id = (int) $settlement['id'];

        if ((string) $settlement['paid'] === '') {
            $payments[] = array('settlement' => $id, 'first' => $first, 'operation' => pg_accounting_sync_operation($first ? 'create' : 'create-' . $id, $settlement['before'] ?? ''),
                'kind' => (string) $settlement['kind'], 'remote_id' => (string) $settlement['remote_id'], 'amount' => (int) $settlement['amount']);
        }

        $first = false;
    }

    return $payments;
}

/**
 * The payments a cancelled ERP receipt deletes in Xero: each other
 * settlement's, then the row's own (the first settlement's, the only one
 * of a receipt of one invoice), whose answer ends the row. Pure.
 *
 * @param string $own   the row's PaymentID, '' when none was made
 * @param array  $pairs local_id (the settlement), remote_id (its PaymentID, '' once deleted)
 * @return array id, settlement (0 for the row's own), operation
 */
function pg_accounting_sync_xero_receipt_voids($own, array $pairs)
{
    $voids = array();
    $own = xero_uuid_valid($own) ? strtolower((string) $own) : '';

    foreach ($pairs as $pair) {
        $id = strtolower((string) ($pair['remote_id'] ?? ''));

        if (xero_uuid_valid($id) && ($id !== $own)) {
            $voids[] = array('id' => $id, 'settlement' => (int) $pair['local_id'], 'operation' => 'void-' . (int) $pair['local_id']);
        }
    }

    if ($own !== '') {
        $voids[] = array('id' => $own, 'settlement' => 0, 'operation' => 'void');
    }

    return $voids;
}

/**
 * The id of the first record of an answer, '' when it has none or the
 * record carries validation errors. Pure.
 *
 * @param mixed  $data       the decoded answer
 * @param string $collection Invoices, CreditNotes, Payments, Contacts, Items
 * @param string $id_key     InvoiceID and the like
 * @return string
 */
function pg_accounting_sync_xero_first_id($data, $collection, $id_key)
{
    $record = (is_array($data) && isset($data[$collection][0]) && is_array($data[$collection][0])) ? $data[$collection][0] : null;

    if (($record === null) || !empty($record['HasErrors']) || !empty($record['ValidationErrors'])) {
        return '';
    }

    $id = isset($record[$id_key]) && is_string($record[$id_key]) ? strtolower($record[$id_key]) : '';

    return xero_uuid_valid($id) ? $id : '';
}

/**
 * Seconds to hold the next call after an answer's limit headers: a minute
 * when the organisation or the app has two calls left in the minute, an
 * hour when the organisation has ten left in the day, 0 otherwise. Pure.
 *
 * @param array $headers lower-case name => value
 * @return int
 */
function pg_accounting_sync_xero_pause(array $headers)
{
    $left = function ($name) use ($headers) {
        return (isset($headers[$name]) && is_numeric($headers[$name])) ? (int) $headers[$name] : null;
    };

    $day = $left('x-daylimit-remaining');

    if (($day !== null) && ($day <= 10)) {
        return 3600;
    }

    foreach (array('x-minlimit-remaining', 'x-appminlimit-remaining') as $name) {
        $minute = $left($name);

        if (($minute !== null) && ($minute <= 2)) {
            return 60;
        }
    }

    return 0;
}

/**
 * A failed call as the driver's answer (pg_accounting_sync_after_attempt()):
 * its status and Xero's words, and on a 429 the Retry-After. Pure.
 *
 * @param array $call status, error, headers
 * @return array
 */
function pg_accounting_sync_xero_failure(array $call)
{
    $status = (int) ($call['status'] ?? 0);
    $outcome = array('ok' => false, 'status' => $status, 'error' => (string) ($call['error'] ?? ''));

    if ($status === 429) {
        $after = $call['headers']['retry-after'] ?? '';
        $outcome['retry_after'] = is_numeric($after) ? max(60, (int) $after) : 60;
    }

    return $outcome;
}

/**
 * A row that is not ready yet, with the reason. Pure.
 *
 * @param string $reason
 * @return array
 */
function pg_accounting_sync_xero_not_ready($reason)
{
    return array('ok' => false, 'wait' => PG_ACCOUNTING_SYNC_XERO_NOT_READY, 'error' => (string) $reason);
}

/**
 * Whether an order's refund or payment waits for the order's sale: until
 * the service has the sale. A refund sent without it took
 * money out of a sale the books never had. Pure but for lang().
 *
 * @param array|null $sale     the order's sale row
 * @param callable   $id_valid whether a remote id is the service's
 * @param string     $name     the service's name
 * @return array|null the answer to give, null when the refund may go
 */
function pg_accounting_sync_refund_waits_for_sale($sale, $id_valid, $name)
{
    if (is_array($sale) && call_user_func($id_valid, (string) ($sale['remote_id'] ?? ''))) {
        return null;
    }

    // A sale that failed waits for Try again on its own row; said here, the
    // refund or payment held behind it is not taken for one on its way.
    if (is_array($sale) && ((string) ($sale['status'] ?? '') === 'failed')) {
        return pg_accounting_sync_xero_not_ready(lang(array(
            'string' => 'The sale was not sent to {var:1}: choose Try again on its row, and this follows it.',
            'vars'   => (string) $name,
        )));
    }

    return pg_accounting_sync_xero_not_ready(lang(array('string' => 'The sale is not in {var:1} yet.', 'vars' => (string) $name)));
}

/**
 * A refusal no try will change. Pure.
 *
 * @param string $reason
 * @return array
 */
function pg_accounting_sync_xero_refused($reason)
{
    return array('ok' => false, 'status' => 422, 'final' => true, 'error' => (string) $reason);
}

/**
 * A unix time or a date as Xero's date, today for none. Pure.
 *
 * @param mixed $value
 * @return string Y-m-d
 */
function pg_accounting_sync_xero_date($value)
{
    if (is_numeric($value) && ((int) $value > 0)) {
        return date('Y-m-d', (int) $value);
    }

    $value = substr(trim((string) $value), 0, 10);

    return ((preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) && ($value !== '0000-00-00')) ? $value : date('Y-m-d');
}

/* ---------------------------------------------------------------------------
   Calls
   --------------------------------------------------------------------------- */

/**
 * The time before which no call is made, after an answer with few calls
 * left; read and moved within one run of the general job.
 *
 * @param int|null $until a new time, null to read
 * @return int
 */
function pg_accounting_sync_xero_hold($until = null)
{
    static $held = 0;

    if ($until !== null) {
        $held = max($held, (int) $until);
    }

    return $held;
}

/**
 * One accounting call for the organisation, with a JSON body and the
 * Idempotency-Key on a write. Reads the limit headers of the answer.
 *
 * @param array       $context connection_id, tenant_id
 * @param string      $method
 * @param string      $path    after /api.xro/2.0
 * @param array|null  $body
 * @param string      $key     Idempotency-Key, '' for none
 * @return array ok, status, data, error, headers
 */
function pg_accounting_sync_xero_call(array $context, $method, $path, $body = null, $key = '')
{
    $held = pg_accounting_sync_xero_hold() - time();

    if ($held > 0) {
        return array('ok' => false, 'status' => 429, 'data' => null, 'error' => lang('Xero\'s call limit is nearly reached.'),
            'headers' => array('retry-after' => (string) $held));
    }

    $options = array(
        'headers'          => array('Accept: application/json', 'xero-tenant-id: ' . $context['tenant_id']),
        'timeout'          => 30,
        'max_body'         => 4194304,
        'response_headers' => true,
    );

    if ($body !== null) {
        $options['headers'][] = 'Content-Type: application/json';
        $options['body'] = json_encode($body);
    }

    if ($key !== '') {
        $options['headers'][] = 'Idempotency-Key: ' . $key;
    }

    $result = pg_connect_api((int) $context['connection_id'], $method, PG_XERO_API . $path, $options);
    $headers = (isset($result['headers']) && is_array($result['headers'])) ? $result['headers'] : array();
    $pause = pg_accounting_sync_xero_pause($headers);

    if ($pause > 0) {
        pg_accounting_sync_xero_hold(time() + $pause);
    }

    return array(
        'ok'      => !empty($result['ok']),
        'status'  => (int) $result['status'],
        'data'    => $result['data'],
        'error'   => !empty($result['ok']) ? '' : xero_error_message((int) $result['status'], $result['data'], (string) $result['error']),
        'headers' => $headers,
    );
}

/**
 * What a request with these lines adds to its address: Xero rounds a unit
 * price to two decimals unless unitdp asks for four. '' when no line has
 * more than two. Pure.
 *
 * @param array $lines  Xero LineItems
 * @return string
 */
function pg_accounting_sync_xero_places(array $lines)
{
    foreach ($lines as $line) {
        $amount = (float) ($line['UnitAmount'] ?? 0);

        if (abs($amount - round($amount, 2)) > 0.00001) {
            return '?unitdp=4';
        }
    }

    return '';
}

/**
 * Makes one record and answers its id.
 *
 * @param array  $context
 * @param string $collection Invoices, CreditNotes, Payments, Contacts, Items
 * @param string $id_key
 * @param array  $record     its LineItems, when it has them, say the unit price's decimals
 * @param string $key        Idempotency-Key
 * @return array ok, id, outcome (the failure)
 */
function pg_accounting_sync_xero_create(array $context, $collection, $id_key, array $record, $key)
{
    $call = pg_accounting_sync_xero_call($context, 'PUT', '/' . $collection . pg_accounting_sync_xero_places($record['LineItems'] ?? array()), array($collection => array($record)), $key);

    if (!$call['ok']) {
        return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_failure($call));
    }

    $id = pg_accounting_sync_xero_first_id($call['data'], $collection, $id_key);

    if ($id === '') {
        return array('ok' => false, 'id' => '', 'outcome' => array('ok' => false, 'status' => 400,
            'error' => xero_error_message(400, array('Elements' => $call['data'][$collection] ?? array()), lang('Xero gave no id.'))));
    }

    return array('ok' => true, 'id' => $id, 'outcome' => array());
}

/**
 * Voids a sales invoice or credit note, or deletes a payment.
 *
 * @param array  $context
 * @param string $collection Invoices, CreditNotes, Payments
 * @param string $remote_id
 * @param string $key
 * @return array the driver's answer
 */
function pg_accounting_sync_xero_void(array $context, $collection, $remote_id, $key)
{
    if ($collection === 'Payments') {
        $body = array('Status' => 'DELETED');
    } else {
        $id_key = ($collection === 'Invoices') ? 'InvoiceID' : 'CreditNoteID';
        $body = array($collection => array(array($id_key => (string) $remote_id, 'Status' => 'VOIDED')));
    }

    $call = pg_accounting_sync_xero_call($context, 'POST', '/' . $collection . '/' . rawurlencode((string) $remote_id), $body, $key);

    return $call['ok'] ? array('ok' => true, 'remote_id' => (string) $remote_id) : pg_accounting_sync_xero_failure($call);
}

/* ---------------------------------------------------------------------------
   What an earlier try made
   --------------------------------------------------------------------------- */

/**
 * Whether a row may have been sent before: an attempt was counted, or the
 * row was changed since it was written (Try again and a cancellation clear
 * the attempts). Xero keeps an Idempotency-Key for minutes only, so such a
 * row's record is looked for before it is made. Pure.
 *
 * @param array $row attempts as read before this try, created_at, updated_at
 * @return bool
 */
function pg_accounting_sync_xero_tried(array $row)
{
    return ((int) ($row['attempts'] ?? 0) > 0) || ((int) ($row['updated_at'] ?? 0) > (int) ($row['created_at'] ?? 0));
}

/**
 * The numbers of an invoice's orders as one text: whole numbers only, and how
 * many were left out where they do not all fit. Pure.
 *
 * @param string[] $numbers
 * @param int      $limit   characters
 * @return string "N1, N2, N3", "N1, N2 +48"; one number as it is
 */
function pg_accounting_sync_order_numbers(array $numbers, $limit)
{
    $numbers = array_values($numbers);
    $text = implode(', ', $numbers);

    for ($kept = count($numbers) - 1; ($kept > 0) && (mb_strlen($text) > (int) $limit); $kept--) {
        $text = implode(', ', array_slice($numbers, 0, $kept)) . ' +' . (count($numbers) - $kept);
    }

    return $text;
}

/**
 * A credit note's Reference: the order's number, for whoever reads the
 * books, and the start of the call's key, which no other record carries. Pure.
 *
 * @param string $reference
 * @param string $key       pg_accounting_sync_key()
 * @return string
 */
function pg_accounting_sync_xero_mark($reference, $key)
{
    return trim(mb_substr(str_replace(array('"', '\\'), '', (string) $reference), 0, 200) . ' ' . substr((string) $key, 0, 15));
}

/**
 * A where filter on one text field, '' for a text the filter cannot hold. Pure.
 *
 * @param string $field
 * @param string $value
 * @return string
 */
function pg_accounting_sync_xero_where($field, $value)
{
    return (((string) $value === '') || (strpbrk((string) $value, '"\\') !== false)) ? '' : $field . '=="' . $value . '"';
}

/**
 * The ids of the records in Xero's list that can be the one looked for: the
 * field says the same, the record stands, and its total is the one sent. Pure.
 *
 * @param array    $records
 * @param string   $id_key
 * @param string   $field
 * @param string   $value
 * @param int|null $total  minor units, null when the field alone tells
 * @param int      $room   what Xero's rounding of the lines may add or take
 * @return string[]
 */
function pg_accounting_sync_xero_same(array $records, $id_key, $field, $value, $total = null, $room = 0)
{
    $ids = array();

    foreach ($records as $record) {
        $id = strtolower((string) ($record[$id_key] ?? ''));

        if (xero_uuid_valid($id) && (trim((string) ($record[$field] ?? '')) === trim((string) $value))
            && !in_array((string) ($record['Status'] ?? ''), array('VOIDED', 'DELETED'), true)
            && (($total === null) || (abs((int) round((float) ($record['Total'] ?? 0) * 100) - (int) $total) <= (int) $room))) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * Those of some ids that no row of the company holds.
 *
 * @param array    $target service, company
 * @param string[] $ids
 * @return string[]
 */
function pg_accounting_sync_xero_untaken(array $target, array $ids)
{
    $free = array();

    foreach ($ids as $id) {
        $result = db_q("SELECT id FROM accounting_sync WHERE service = ? AND company = ? AND (remote_id = ? OR sync_token = ?) LIMIT 1",
            array((string) $target['service'], (string) $target['company'], $id, $id));

        if ($result && !mysqli_fetch_assoc($result)) {
            $free[] = $id;
        }
    }

    return $free;
}

/**
 * The invoice or credit note an earlier try of this row made, when its
 * answer was lost. Invoices are asked for among those this app made, so one
 * typed at Xero by hand is never taken; of two that an order's sale can be,
 * neither is.
 *
 * @param array    $context
 * @param string   $collection Invoices or CreditNotes
 * @param string   $field      InvoiceNumber or Reference
 * @param string   $value
 * @param int|null $total      minor units, null when the field alone tells
 * @param int      $room
 * @return array ok, id ('' for none), outcome; a failure has 'unread': it says
 *               nothing of the record
 */
function pg_accounting_sync_xero_find(array $context, $collection, $field, $value, $total = null, $room = 0)
{
    $where = pg_accounting_sync_xero_where($field, $value);

    if ($where === '') {
        return array('ok' => true, 'id' => '', 'outcome' => array());
    }

    $call = pg_accounting_sync_xero_call($context, 'GET', '/' . $collection . '?where=' . rawurlencode($where)
        . (($collection === 'Invoices') ? '&createdByMyApp=true' : ''));

    if (!$call['ok']) {
        return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_failure($call) + array('unread' => true));
    }

    $ids = pg_accounting_sync_xero_same((array) ($call['data'][$collection] ?? array()), ($collection === 'Invoices') ? 'InvoiceID' : 'CreditNoteID',
        $field, $value, $total, $room);
    $ids = pg_accounting_sync_xero_untaken($context['target'], $ids);

    if (($total !== null) && (count($ids) > 1)) {
        return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_refused(
            lang('Xero has more than one invoice of this order: void the extra one there, then choose Try again.')));
    }

    return array('ok' => true, 'id' => $ids[0] ?? '', 'outcome' => array());
}

/**
 * The payment an earlier try of this row made of an invoice or a credit
 * note, read from the document itself: the same amount and reference, and
 * held by no row.
 *
 * @param array  $context
 * @param string $kind      Invoice or CreditNote
 * @param string $remote_id
 * @param int    $amount    minor units
 * @param string $reference
 * @return array ok, id ('' for none), outcome
 */
function pg_accounting_sync_xero_find_payment(array $context, $kind, $remote_id, $amount, $reference)
{
    $call = pg_accounting_sync_xero_call($context, 'GET', '/' . $kind . 's/' . rawurlencode((string) $remote_id));

    if (!$call['ok']) {
        return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_failure($call) + array('unread' => true));
    }

    $payments = array();

    foreach ((array) ($call['data'][$kind . 's'][0]['Payments'] ?? array()) as $payment) {
        $payments[] = array('Total' => $payment['Amount'] ?? 0) + $payment;
    }

    $ids = pg_accounting_sync_xero_same($payments, 'PaymentID', 'Reference', mb_substr((string) $reference, 0, 255), (int) $amount);

    return array('ok' => true, 'id' => pg_accounting_sync_xero_untaken($context['target'], $ids)[0] ?? '', 'outcome' => array());
}

/* ---------------------------------------------------------------------------
   Contacts, items, tax rates
   --------------------------------------------------------------------------- */

/**
 * The buyer's contact: its pairing, else the contact with its e-mail, else
 * one made. A found or made contact is paired when the buyer is a record.
 *
 * @param array $context target, connection_id, tenant_id
 * @param array $buyer   local_table, local_id (0 for a guest), and
 *                       pg_accounting_sync_xero_contact()'s fields
 * @param array $row     the queued row, for the key
 * @return array ok, id, outcome
 */
function pg_accounting_sync_xero_contact_for(array $context, array $buyer, array $row)
{
    $local_id = (int) ($buyer['local_id'] ?? 0);

    if ($local_id > 0) {
        $pair = pg_accounting_sync_pair($context['target'], 'customer', $buyer['local_table'], $local_id);

        if (is_array($pair) && xero_uuid_valid($pair['remote_id'])) {
            return array('ok' => true, 'id' => $pair['remote_id'], 'outcome' => array());
        }
    }

    $id = '';
    $where = pg_accounting_sync_xero_email_where($buyer['email'] ?? '');

    if ($where !== '') {
        $call = pg_accounting_sync_xero_call($context, 'GET', '/Contacts?summaryOnly=true&where=' . rawurlencode($where));

        if (!$call['ok']) {
            return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_failure($call));
        }

        $id = pg_accounting_sync_xero_first_id($call['data'], 'Contacts', 'ContactID');
    }

    $contact = pg_accounting_sync_xero_contact($buyer);

    // Without an e-mail, one an earlier try made is known by its number; the
    // name keeps out another site's contact of the same number.
    if (($id === '') && ($where === '') && ($local_id > 0) && pg_accounting_sync_xero_tried($row)) {
        $where = pg_accounting_sync_xero_where('ContactNumber', $contact['ContactNumber'] ?? '');
        $call = ($where !== '') ? pg_accounting_sync_xero_call($context, 'GET', '/Contacts?summaryOnly=true&where=' . rawurlencode($where)) : null;

        if (is_array($call) && !$call['ok']) {
            return array('ok' => false, 'id' => '', 'outcome' => pg_accounting_sync_xero_failure($call));
        }

        $id = is_array($call) ? (string) (pg_accounting_sync_xero_same((array) ($call['data']['Contacts'] ?? array()), 'ContactID', 'Name', $contact['Name'])[0] ?? '') : '';
    }

    if ($id === '') {
        $made = pg_accounting_sync_xero_create($context, 'Contacts', 'ContactID', $contact,
            pg_accounting_sync_key($row, 'contact'));

        if (!$made['ok']) {
            return $made;
        }

        $id = $made['id'];
    }

    if ($local_id > 0) {
        pg_accounting_sync_pair_save($context['target'], 'customer', $buyer['local_table'], $local_id, $id);
    }

    return array('ok' => true, 'id' => $id, 'outcome' => array());
}

/**
 * The item a product's lines that go as one are on, by its code, else made
 * under it, and paired. An item tracked as inventory is not taken, and one
 * Xero does not make (an inactive item holds its code) is not asked for
 * twice: the second code is then tried in the same way.
 *
 * @param array  $context
 * @param int    $product_id
 * @param string $sku  products.name
 * @param string $name
 * @param array  $row
 * @return array ok, code, outcome
 */
function pg_accounting_sync_xero_one_piece_item(array $context, $product_id, $sku, $name, array $row)
{
    $outcome = array();

    foreach (array('-sum', '-sum-2') as $index => $operation) {
        $code = pg_accounting_sync_xero_one_piece_code($sku, $product_id, $index === 1);
        $call = pg_accounting_sync_xero_call($context, 'GET', '/Items?where=' . rawurlencode('Code=="' . $code . '"'));

        if (!$call['ok']) {
            return array('ok' => false, 'code' => '', 'outcome' => pg_accounting_sync_xero_failure($call));
        }

        $id = pg_accounting_sync_xero_first_id($call['data'], 'Items', 'ItemID');

        if (($id !== '') && !empty($call['data']['Items'][0]['IsTrackedAsInventory'])) {
            $outcome = array('ok' => false, 'status' => 400, 'error' => lang(array(
                'string' => 'Xero tracks the item {var:1} as stock, so a line sent as one cannot go on it.', 'vars' => $code)));
            continue;
        }

        if ($id === '') {
            $made = pg_accounting_sync_xero_create($context, 'Items', 'ItemID', pg_accounting_sync_xero_item($code, $name),
                pg_accounting_sync_key($row, 'item-' . (int) $product_id . $operation));

            if (!$made['ok']) {
                $outcome = $made['outcome'];

                if ((int) $outcome['status'] === 400) {
                    continue;
                }

                break;
            }

            $id = $made['id'];
        }

        pg_accounting_sync_pair_save($context['target'], 'item', PG_ACCOUNTING_ONE_PIECE, (int) $product_id, $id, $code);

        return array('ok' => true, 'code' => $code, 'outcome' => array());
    }

    return array('ok' => false, 'code' => '', 'outcome' => $outcome);
}

/**
 * Whether a refused document names a second item that is no longer what its
 * pairing says: deleted at Xero or tracked as inventory since (the pairing is
 * forgotten, so the next try looks for it by its code and makes it if need
 * be), or given another code (the pairing takes it).
 *
 * @param array $context
 * @param array $lines     product_id, and the line's figures
 * @param bool  $discounts the document takes a DiscountAmount (ACCREC)
 * @return bool the document can be sent again
 */
function pg_accounting_sync_xero_one_piece_changed(array $context, array $lines, $discounts)
{
    $changed = false;
    $read = array();

    foreach ($lines as $line) {
        $product_id = (int) ($line['product_id'] ?? 0);

        if (isset($read[$product_id]) || !pg_accounting_sync_xero_one_piece($line, $discounts)) {
            continue;
        }

        $read[$product_id] = true;
        $pair = pg_accounting_sync_pair($context['target'], 'item', PG_ACCOUNTING_ONE_PIECE, $product_id);

        if (!is_array($pair) || !xero_uuid_valid($pair['remote_id'])) {
            continue;
        }

        $call = pg_accounting_sync_xero_call($context, 'GET', '/Items/' . rawurlencode($pair['remote_id']));
        $item = ($call['ok'] && is_array($call['data']['Items'][0] ?? null)) ? $call['data']['Items'][0] : array();
        $code = (string) ($item['Code'] ?? '');

        if (($call['status'] === 404) || !empty($item['IsTrackedAsInventory'])) {
            pg_accounting_sync_pair_drop($context['target'], 'item', PG_ACCOUNTING_ONE_PIECE, $product_id);
            $changed = true;
        } elseif (($code !== '') && ($code !== (string) $pair['sync_token'])) {
            pg_accounting_sync_pair_save($context['target'], 'item', PG_ACCOUNTING_ONE_PIECE, $product_id, $pair['remote_id'], $code);
            $changed = true;
        }
    }

    return $changed;
}

/**
 * The item codes of a document's lines (product id => code): each product
 * by its pairing, else the item with its code, else one made, and paired. A
 * product's second item (pg_accounting_sync_xero_one_piece()) is keyed
 * "<product id>-sum".
 *
 * @param array $context
 * @param array $lines     product_id, description, and the line's figures
 * @param array $row
 * @param bool  $discounts the document takes a DiscountAmount (ACCREC)
 * @return array ok, codes, outcome
 */
function pg_accounting_sync_xero_items_for(array $context, array $lines, array $row, $discounts = true)
{
    $codes = array();

    foreach ($lines as $line) {
        $product_id = (int) ($line['product_id'] ?? 0);

        $one_piece = pg_accounting_sync_xero_one_piece($line, $discounts);
        $which = $product_id . ($one_piece ? '-sum' : '');

        if (($product_id <= 0) || isset($codes[$which])) {
            continue;
        }

        $pair = pg_accounting_sync_pair($context['target'], 'item', $one_piece ? PG_ACCOUNTING_ONE_PIECE : 'products', $product_id);

        if (is_array($pair) && ((string) $pair['sync_token'] !== '')) {
            $codes[$which] = (string) $pair['sync_token'];
            continue;
        }

        $product = db_item("SELECT name, short_description FROM products WHERE id = '" . $product_id . "' LIMIT 1");

        if (!is_array($product)) {
            // A product deleted since: the line goes without an item.
            $codes[$which] = '';
            continue;
        }

        if ($one_piece) {
            $name = (trim((string) $product['short_description']) !== '') ? $product['short_description'] : ($line['description'] ?? '');
            $item = pg_accounting_sync_xero_one_piece_item($context, $product_id, $product['name'], $name, $row);

            if (!$item['ok']) {
                return array('ok' => false, 'codes' => array(), 'outcome' => $item['outcome']);
            }

            $codes[$which] = $item['code'];
            continue;
        }

        $code = pg_accounting_sync_xero_item_code($product['name'], $product_id);
        $call = pg_accounting_sync_xero_call($context, 'GET', '/Items?where=' . rawurlencode('Code=="' . $code . '"'));

        if (!$call['ok']) {
            return array('ok' => false, 'codes' => array(), 'outcome' => pg_accounting_sync_xero_failure($call));
        }

        $id = pg_accounting_sync_xero_first_id($call['data'], 'Items', 'ItemID');

        if ($id === '') {
            $name = trim((string) $product['short_description']) !== '' ? $product['short_description'] : ($line['description'] ?? $code);
            $made = pg_accounting_sync_xero_create($context, 'Items', 'ItemID', pg_accounting_sync_xero_item($code, $name),
                pg_accounting_sync_key($row, 'item-' . $product_id));

            if (!$made['ok']) {
                return array('ok' => false, 'codes' => array(), 'outcome' => $made['outcome']);
            }

            $id = $made['id'];
        }

        // The pairing keeps the item's id and, as its token, the code the
        // lines name it by.
        pg_accounting_sync_pair_save($context['target'], 'item', 'products', $product_id, $id, $code);
        $codes[$which] = $code;
    }

    return array('ok' => true, 'codes' => $codes, 'outcome' => array());
}

/**
 * The TaxType matched to each rate of a document's lines.
 *
 * @param array $target
 * @param array $lines tax_rate
 * @return array tax rate id => TaxType, matched ones only
 */
function pg_accounting_sync_xero_tax_types(array $target, array $lines)
{
    $types = array();

    foreach ($lines as $line) {
        $id = pg_accounting_sync_tax_local_id($line['tax_rate'] ?? 0);

        if (!isset($types[$id])) {
            $pair = pg_accounting_sync_pair($target, 'tax', 'tax_rate', $id);
            $types[$id] = is_array($pair) ? (string) $pair['remote_id'] : '';
        }
    }

    return array_filter($types, 'strlen');
}

/* ---------------------------------------------------------------------------
   Reading the site's records
   --------------------------------------------------------------------------- */

/**
 * An order and its lines as its invoice carries them (erp_order_lines(),
 * as Paraşüt's order invoice), null when the order is gone.
 *
 * @param int $order_id
 * @return array|null order, lines, totals, expected, gift_card_products
 *                    (ids), paid (pg_accounting_sync_gift_card_split())
 */
function pg_accounting_sync_xero_order($order_id)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $items = (array) db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description,
            products.tax_rate AS product_tax_rate, products.start AS product_start, products.selection_type AS product_selection_type,
            products.gift_card AS product_gift_card
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . (int) $order['id'] . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    // What the cards really gave, as pg_order_gift_card_redeemed_sql()
    // counts it: orders.gift_card_discount keeps what was asked of a card
    // that fell short.
    $order['gift_card_redeemed'] = (int) db_value("SELECT COALESCE(SUM(amount), 0) FROM applied_gift_cards WHERE order_id = '" . (int) $order['id'] . "'");

    $charged = erp_order_items_with_events($order, erp_order_charged_items($order, $items));
    $built = $charged ? erp_order_lines($order, $charged, null, true)
        : array('lines' => array(), 'totals' => array('grand_total' => 0, 'charges_left' => 0, 'gift_card_total' => 0));

    // The mark an order's line gets on its invoice, which the site makes the
    // same way (erp_invoice_from_order()).
    $built['lines'] = erp_on_behalf_order_lines($built['lines'], erp_on_behalf_products(array_column($items, 'product_id')));

    $gift_card_products = array();

    foreach ($items as $item) {
        if (!empty($item['product_gift_card']) && ((int) $item['product_id'] > 0)) {
            $gift_card_products[] = (int) $item['product_id'];
        }
    }

    return array(
        'order'              => $order,
        'lines'              => $built['lines'],
        'totals'             => $built['totals'],
        'expected'           => (int) ($order['total'] ?? 0) + (int) ($order['gift_card_discount'] ?? 0) - (int) $built['totals']['charges_left'],
        'gift_card_products' => array_values(array_unique($gift_card_products)),
        'paid'               => pg_accounting_sync_gift_card_split($built['totals']['grand_total'], (int) ($order['total'] ?? 0),
            (int) ($built['totals']['gift_card_total'] ?? 0)),
    );
}

/**
 * The lines of an order kept as booked to the account for money paid on the
 * customer's behalf, when its sale was sent.
 *
 * @param array $target service, company
 * @param array $lines  order_item_id
 * @return array order line id => true
 */
function pg_accounting_sync_on_behalf_kept(array $target, array $lines)
{
    $ids = array_unique(array_filter(array_map('intval', array_column($lines, 'order_item_id'))));

    if (!$ids) {
        return array();
    }

    $kept = array();
    $result = db_q("SELECT local_id FROM accounting_sync
        WHERE service = ? AND company = ? AND kind = 'item' AND local_table = 'order_items_on_behalf' AND local_id IN (" . implode(',', $ids) . ")",
        array((string) $target['service'], (string) $target['company']));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $kept[(int) $row['local_id']] = true;
    }

    return $kept;
}

/**
 * Keeps which lines of an order go to the account for money paid on the
 * customer's behalf, just before its sale is sent. An order's line has no
 * mark of its own, only its product's, which may change before a refund.
 *
 * @param array $target service, company
 * @param array $lines  order_item_id, on_behalf
 */
function pg_accounting_sync_on_behalf_keep(array $target, array $lines)
{
    $kept = pg_accounting_sync_on_behalf_kept($target, $lines);
    $marked = array();

    foreach ($lines as $line) {
        if (!empty($line['on_behalf']) && ((int) ($line['order_item_id'] ?? 0) > 0)) {
            $marked[(int) $line['order_item_id']] = true;
        }
    }

    foreach (array_diff_key($marked, $kept) as $id => $yes) {
        pg_accounting_sync_pair_save($target, 'item', 'order_items_on_behalf', $id, 'on_behalf');
    }

    foreach (array_diff_key($kept, $marked) as $id => $yes) {
        pg_accounting_sync_pair_drop($target, 'item', 'order_items_on_behalf', $id);
    }
}

/**
 * An order whose lines carry the marks its sale was sent with, so what is
 * given back leaves the accounts it was booked to. A sale sent before such
 * lines had an account went to income whole and comes back from there.
 *
 * @param array $target service, company
 * @param array $order  pg_accounting_sync_xero_order()
 * @return array
 */
function pg_accounting_sync_order_as_booked(array $target, array $order)
{
    $kept = pg_accounting_sync_on_behalf_kept($target, $order['lines']);

    foreach ($order['lines'] as $index => $line) {
        $order['lines'][$index]['on_behalf'] = isset($kept[(int) ($line['order_item_id'] ?? 0)]) ? 1 : 0;
    }

    return $order;
}

/**
 * The buyer of an order: the site's contact when it has one, else a guest
 * found by e-mail.
 *
 * @param array $order
 * @return array
 */
function pg_accounting_sync_xero_order_buyer(array $order)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);

    return array(
        'local_table' => 'contacts',
        'local_id'    => $contact_id,
        'number'      => ($contact_id > 0) ? 'pg-contact-' . $contact_id : '',
        'company'     => (string) ($order['billing_company'] ?? ''),
        'first_name'  => (string) ($order['billing_first_name'] ?? ''),
        'last_name'   => (string) ($order['billing_last_name'] ?? ''),
        'email'       => pg_privacy_shown_address($order['billing_email_address'] ?? ''),
    );
}

/**
 * An ERP invoice and its lines, null when it is gone.
 *
 * @param int $invoice_id
 * @return array|null invoice, lines
 */
function pg_accounting_sync_xero_erp_invoice($invoice_id)
{
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return null;
    }

    $lines = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice_id . "' ORDER BY line_no, id");

    return array('invoice' => $invoice, 'lines' => $lines);
}

/**
 * The buyer of an ERP invoice: its account, by the details the invoice was
 * issued with.
 *
 * @param array $invoice
 * @return array
 */
function pg_accounting_sync_xero_erp_buyer(array $invoice)
{
    $account_id = (int) ($invoice['account_id'] ?? 0);
    $account = ($account_id > 0) ? db_item("SELECT title, email FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1") : null;
    $title = trim((string) ($invoice['account_title'] ?? ''));
    $email = trim((string) ($invoice['account_email'] ?? ''));

    return array(
        'local_table' => 'erp_accounts',
        'local_id'    => $account_id,
        'number'      => ($account_id > 0) ? 'pg-account-' . $account_id : '',
        'company'     => ($title !== '') ? $title : (is_array($account) ? (string) $account['title'] : ''),
        'email'       => ($email !== '') ? $email : (is_array($account) ? (string) $account['email'] : ''),
    );
}

/* ---------------------------------------------------------------------------
   The records sent
   --------------------------------------------------------------------------- */

/**
 * pg_accounting_sync_xero_find() of a document: an invoice by its number, one
 * numbered by Xero by the order's number and its total, a credit note by its
 * mark.
 *
 * @param array  $context
 * @param string $type     ACCREC or ACCRECCREDIT
 * @param array  $document number, reference
 * @param array  $lines
 * @return array ok, id, outcome
 */
function pg_accounting_sync_xero_find_document(array $context, $type, array $document, array $lines)
{
    if ($type !== 'ACCREC') {
        return pg_accounting_sync_xero_find($context, 'CreditNotes', 'Reference', $document['reference']);
    }

    if ((string) ($document['number'] ?? '') !== '') {
        return pg_accounting_sync_xero_find($context, 'Invoices', 'InvoiceNumber', $document['number']);
    }

    return pg_accounting_sync_xero_find($context, 'Invoices', 'Reference', $document['reference'] ?? '',
        array_sum(array_map('pg_accounting_sync_line_gross', $lines)), count($lines));
}

/**
 * Sends a sales invoice or a credit note built from lines.
 *
 * @param array  $context
 * @param array  $row
 * @param string $type     ACCREC or ACCRECCREDIT
 * @param array  $buyer
 * @param array  $lines    erp_order_lines() or erp_invoice_items rows
 * @param array  $document date, due_date, currency, reference, number,
 *                         gift_card_products (lines booked to the Gift cards account)
 * @return array the driver's answer
 */
function pg_accounting_sync_xero_send_document(array $context, array $row, $type, array $buyer, array $lines, array $document)
{
    if (!$lines) {
        return pg_accounting_sync_xero_refused(lang('The record has no lines to send.'));
    }

    $collection = ($type === 'ACCREC') ? 'Invoices' : 'CreditNotes';
    $key = pg_accounting_sync_key($row, (string) ($document['operation'] ?? 'create'));

    if ($type !== 'ACCREC') {
        $document['reference'] = pg_accounting_sync_xero_mark($document['reference'] ?? '', $key);
    }

    if (pg_accounting_sync_xero_tried($row)) {
        $found = pg_accounting_sync_xero_find_document($context, $type, $document, $lines);

        if (!$found['ok'] || ($found['id'] !== '')) {
            return $found['ok'] ? array('ok' => true, 'remote_id' => $found['id']) : $found['outcome'];
        }
    }

    $gift_card_products = (array) ($document['gift_card_products'] ?? array());
    $waits = pg_accounting_sync_on_behalf_waits($lines, $gift_card_products, $context['accounts'], 'Xero');

    if ($waits !== null) {
        return $waits;
    }

    $tax_types = pg_accounting_sync_xero_tax_types($context['target'], $lines);
    $missing = pg_accounting_sync_xero_unmatched($lines, $tax_types);

    if ($missing) {
        return pg_accounting_sync_xero_not_ready(lang(array(
            'string' => 'Not matched to a Xero tax rate on the Connections page: {var:1}',
            'vars'   => implode(', ', array_map('pg_accounting_sync_tax_label', $missing)),
        )));
    }

    $contact = pg_accounting_sync_xero_contact_for($context, $buyer, $row);

    if (!$contact['ok']) {
        return $contact['outcome'];
    }

    $discounts = ($type === 'ACCREC');
    $items = pg_accounting_sync_xero_items_for($context, $lines, $row, $discounts);

    if (!$items['ok']) {
        return $items['outcome'];
    }

    $xero_lines = array();

    foreach ($lines as $line) {
        $which = (int) ($line['product_id'] ?? 0) . (pg_accounting_sync_xero_one_piece($line, $discounts) ? '-sum' : '');
        $xero_lines[] = pg_accounting_sync_xero_line($line, $tax_types, pg_accounting_sync_line_account($line, $gift_card_products, $context['accounts']),
            $items['codes'][$which] ?? '', $discounts);
    }

    $made = pg_accounting_sync_xero_create($context, $collection, ($type === 'ACCREC') ? 'InvoiceID' : 'CreditNoteID',
        pg_accounting_sync_xero_document($document + array('type' => $type, 'contact_id' => $contact['id'], 'lines' => $xero_lines)), $key);

    // Sent again on a later pass, not at once: Xero answers the row's key
    // with this refusal for six minutes.
    if (!$made['ok'] && ((int) $made['outcome']['status'] === 400) && pg_accounting_sync_xero_one_piece_changed($context, $lines, $discounts)) {
        return pg_accounting_sync_xero_not_ready(lang('An item this record uses was changed or deleted at Xero: the record is sent again with the item as it is now.'));
    }

    return $made['ok'] ? array('ok' => true, 'remote_id' => $made['id']) : $made['outcome'];
}

/**
 * A sale: an order's (ERP off) or an ERP sales invoice's; a cancelled ERP
 * invoice voids the one sent.
 *
 * @param array $context
 * @param array $row
 * @return array
 */
function pg_accounting_sync_xero_sale(array $context, array $row)
{
    if ($row['local_table'] === 'orders') {
        $sale = pg_accounting_sync_xero_order($row['local_id']);

        if (($sale !== null) && pg_accounting_sync_order_unpaid($sale['order'])) {
            return pg_accounting_sync_sale_taken_back($context, $row, $sale['order'], 'xero');
        }

        if (xero_uuid_valid($row['remote_id'])) {
            return array('ok' => true);
        }

        if ($sale === null) {
            return pg_accounting_sync_xero_refused(lang('The order is gone.'));
        }

        if ($sale['totals']['grand_total'] !== $sale['expected']) {
            return pg_accounting_sync_xero_refused(erp_order_invoice_total_mismatch($sale['totals']['grand_total'], $sale['expected'], $sale['order']));
        }

        $order = $sale['order'];

        if (pg_accounting_sync_sells_gift_card($sale['lines'], $sale['gift_card_products']) && ($context['accounts']['gift_card']['id'] === '')) {
            return pg_accounting_sync_xero_not_ready(pg_accounting_sync_gift_card_account_missing('Xero'));
        }

        pg_accounting_sync_on_behalf_keep($context['target'], $sale['lines']);

        return pg_accounting_sync_xero_send_document($context, $row, 'ACCREC', pg_accounting_sync_xero_order_buyer($order), $sale['lines'], array(
            'date'               => pg_accounting_sync_xero_date(!empty($order['paid_at']) ? $order['paid_at'] : ($order['order_date'] ?? 0)),
            'due_date'           => '',
            'currency'           => pg_accounting_sync_order_currency($order, erp_base_currency()),
            'reference'          => (string) $order['order_number'],
            'number'             => '',
            'gift_card_products' => $sale['gift_card_products'],
            'operation'          => pg_accounting_sync_operation('create', $row['sync_token']),
        ));
    }

    return pg_accounting_sync_xero_erp_document($context, $row, 'ACCREC');
}

/**
 * An ERP sales invoice (ACCREC) or return invoice (ACCRECCREDIT); a
 * cancelled one voids the one sent, or ends with nothing sent.
 *
 * @param array  $context
 * @param array  $row
 * @param string $type
 * @return array
 */
function pg_accounting_sync_xero_erp_document(array $context, array $row, $type)
{
    $collection = ($type === 'ACCREC') ? 'Invoices' : 'CreditNotes';
    $document = pg_accounting_sync_xero_erp_invoice($row['local_id']);

    if ($document === null) {
        return pg_accounting_sync_xero_refused(lang('The invoice is gone.'));
    }

    $invoice = $document['invoice'];
    // 200 characters is what pg_accounting_sync_xero_mark() keeps of it.
    $reference = pg_accounting_sync_order_numbers(erp_invoice_order_numbers($invoice, $document['lines']), 200);

    if ((string) $invoice['status'] === 'cancelled') {
        $remote_id = xero_uuid_valid($row['remote_id']) ? (string) $row['remote_id'] : '';

        // The answer to an earlier try may have been lost: what it made is voided.
        if (($remote_id === '') && pg_accounting_sync_xero_tried($row)) {
            $found = pg_accounting_sync_xero_find_document($context, $type, array('number' => (string) $invoice['full_number'],
                'reference' => ($type === 'ACCREC') ? '' : pg_accounting_sync_xero_mark($reference, pg_accounting_sync_key($row, 'create'))), $document['lines']);

            if (!$found['ok']) {
                return $found['outcome'];
            }

            $remote_id = $found['id'];
        }

        $waits = ($remote_id !== '') ? pg_accounting_sync_xero_payments_first($context, $collection, $remote_id) : null;

        if ($waits !== null) {
            return $waits;
        }

        return ($remote_id !== '')
            ? pg_accounting_sync_xero_void($context, $collection, $remote_id, pg_accounting_sync_key($row, 'void'))
            : array('ok' => true);
    }

    if (xero_uuid_valid($row['remote_id'])) {
        return array('ok' => true);
    }

    if (((int) ($invoice['withholding_total'] ?? 0) !== 0) || ((int) ($invoice['tax2_total'] ?? 0) !== 0)) {
        return pg_accounting_sync_xero_refused(lang('Xero takes no withheld tax and no second tax on a line, so this invoice was not sent.'));
    }

    // A line given back is on the item it was sold on, whatever its quantity.
    if ($type !== 'ACCREC') {
        $lines = array();

        foreach (pg_accounting_one_piece_sold($document['lines']) as $line) {
            $lines = array_merge($lines, pg_accounting_sync_xero_credit_lines($line));
        }

        $document['lines'] = $lines;
    }

    return pg_accounting_sync_xero_send_document($context, $row, $type, pg_accounting_sync_xero_erp_buyer($invoice), $document['lines'], array(
        'date'      => pg_accounting_sync_xero_date($invoice['issue_date']),
        'due_date'  => ((string) $invoice['due_date'] !== '0000-00-00') ? pg_accounting_sync_xero_date($invoice['due_date']) : '',
        'currency'  => (string) $invoice['currency'],
        'reference' => $reference,
        'number'    => (string) $invoice['full_number'],
    ));
}

/**
 * A payment: an order's whole sale paid (ERP off), or an ERP receipt of an
 * invoice or a return, or money paid back on an order; a cancelled receipt
 * deletes the one sent.
 *
 * @param array $context
 * @param array $row
 * @return array
 */
function pg_accounting_sync_xero_payment_row(array $context, array $row)
{
    if ($row['local_table'] === 'orders') {
        if (xero_uuid_valid($row['remote_id'])) {
            return array('ok' => true);
        }

        $sale = pg_accounting_sync_pair($context['target'], 'sale', 'orders', $row['local_id']);
        $order = pg_accounting_sync_xero_order($row['local_id']);

        if (($order !== null) && pg_accounting_sync_order_unpaid($order['order'])) {
            return array('ok' => true);
        }

        $waits = pg_accounting_sync_refund_waits_for_sale($sale, 'xero_uuid_valid', 'Xero');

        if ($waits !== null) {
            return $waits;
        }

        if ($order === null) {
            return pg_accounting_sync_xero_refused(lang('The order is gone.'));
        }

        return pg_accounting_sync_xero_order_payments($context, $row, $sale['remote_id'], $order, (string) $sale['sync_token']);
    }

    $receipt = db_item("SELECT * FROM erp_cash_transactions WHERE id = '" . (int) $row['local_id'] . "' LIMIT 1");

    if (!is_array($receipt)) {
        return pg_accounting_sync_xero_refused(lang('The receipt is gone.'));
    }

    $cancelled = (int) db_value("SELECT COUNT(*) FROM erp_cash_transactions WHERE doc_type = 'cancel' AND doc_id = '" . (int) $receipt['id'] . "'") > 0;

    if ($cancelled) {
        return pg_accounting_sync_xero_receipt_void($context, $row);
    }

    $sent = xero_uuid_valid($row['remote_id']);

    // Money paid out is back in the queue once its credit note was cancelled
    // (pg_accounting_sync_xero_payments_first()): it is taken off that one,
    // and goes on the return written instead.
    if ($sent && ($receipt['direction'] === 'out')) {
        $undone = pg_accounting_sync_xero_receipt_void($context, $row, true);

        if (empty($undone['ok'])) {
            return $undone;
        }

        $row = pg_accounting_sync_taken_back($row, $row['remote_id']);
        $sent = false;
    }

    // Every invoice or return the receipt settled, and how much of each: all
    // must be in Xero before any is paid. One issued before the connection has
    // no row and never will be.
    $settlements = array();

    foreach (pg_accounting_sync_receipt_settlements((int) $receipt['id']) as $settled) {
        if (pg_accounting_sync_invoice_row($context['target'], $settled['invoice_id']) === null) {
            continue;
        }

        $kind = 'Invoice';
        $paired = pg_accounting_sync_pair($context['target'], 'sale', 'erp_invoices', $settled['invoice_id']);

        if (!is_array($paired)) {
            $kind = 'CreditNote';
            $paired = pg_accounting_sync_pair($context['target'], 'refund', 'erp_invoices', $settled['invoice_id']);
        }

        if (!is_array($paired) || !xero_uuid_valid($paired['remote_id'])) {
            return pg_accounting_sync_xero_not_ready(lang('The invoice is not in Xero yet.'));
        }

        $settlements[] = array('id' => $settled['id'], 'kind' => $kind, 'remote_id' => (string) $paired['remote_id'], 'paid' => '',
            'amount' => $settled['amount']);
    }

    // Money paid back on an order names no document: it pays the credit note.
    if (($settlements === array()) && ($receipt['direction'] === 'out') && ((int) $receipt['order_id'] > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_payout.php');

        $note = pg_accounting_sync_payout_note($context['target'], $receipt, 'xero_uuid_valid', 'Xero');

        if ($note['remote_id'] === '') {
            return $note['outcome'];
        }

        $settlements[] = array('id' => 0, 'kind' => 'CreditNote', 'remote_id' => $note['remote_id'], 'paid' => '', 'amount' => (int) $receipt['amount']);
    }

    // A receipt that is sent is back in the queue only when its allocations
    // changed (pg_accounting_sync_receipt_changed()).
    if ($sent) {
        $undone = pg_accounting_sync_xero_receipt_void($context, $row, true);

        if (empty($undone['ok'])) {
            return $undone;
        }

        $row = pg_accounting_sync_taken_back($row, $row['remote_id']);
    }

    if ($settlements === array()) {
        return ($receipt['direction'] === 'in') ? array('ok' => true)
            : pg_accounting_sync_xero_refused(lang('The receipt settles no invoice.'));
    }

    $role = pg_accounting_sync_xero_payment_role($receipt['payment_method']);

    if ($context['accounts'][$role]['id'] === '') {
        return pg_accounting_sync_xero_not_ready(lang('The accounts are not chosen on Xero\'s Connections page.'));
    }

    // Payments made on an earlier try: the first settlement's is kept on the
    // row (sync_token), each other's on its settlement's pairing.
    foreach ($settlements as $index => $settlement) {
        if ($index === 0) {
            $paid = (string) $row['sync_token'];
        } else {
            $pair = pg_accounting_sync_pair($context['target'], 'payment', 'erp_settlements', $settlement['id']);
            $paid = is_array($pair) ? (string) $pair['remote_id'] : '';
        }

        $settlements[$index]['paid'] = xero_uuid_valid($paid) ? $paid : '';
        $settlements[$index]['before'] = $paid;
    }

    $own = $settlements[0]['paid'];
    $date = pg_accounting_sync_xero_date($receipt['doc_date']);

    foreach (pg_accounting_sync_xero_receipt_payments($settlements) as $payment) {
        $made = pg_accounting_sync_xero_pay($context, $row, $payment['kind'], $payment['remote_id'], $context['accounts'][$role]['id'],
            $date, $payment['amount'], (string) $receipt['description'], $payment['operation']);

        if (empty($made['ok'])) {
            return $made;
        }

        $made_id = (string) ($made['remote_id'] ?? '');

        // Kept as soon as it is made, so a retry or a cancellation finds it.
        // A settlement's pairing carries its receipt in sync_token: the
        // settlement row is gone once the receipt is cancelled.
        if ($payment['first']) {
            $own = $made_id;
            pg_accounting_sync_update((int) $row['id'], array('sync_token' => $own));
        } else {
            pg_accounting_sync_pair_save($context['target'], 'payment', 'erp_settlements', $payment['settlement'], $made_id, (string) (int) $receipt['id']);
        }
    }

    return array('ok' => true, 'remote_id' => $own, 'sync_token' => $own);
}

/**
 * A cancelled ERP receipt: every payment it made in Xero deleted, each
 * other settlement's (found by its pairing, which names the receipt) before
 * the row's own. A deleted settlement's pairing loses its id, so a retry
 * deletes only what is left. A receipt cancelled before anything was sent
 * ends with no call.
 *
 * @param array $context
 * @param array $row
 * @param bool  $again   the receipt stands and is paid again as it settles
 *                       now: each pairing keeps the id it lost
 * @return array the driver's answer
 */
function pg_accounting_sync_xero_receipt_void(array $context, array $row, $again = false)
{
    $target = $context['target'];
    $pairs = array();
    $result = db_q("SELECT local_id, remote_id FROM accounting_sync
        WHERE service = ? AND company = ? AND kind = 'payment' AND local_table = 'erp_settlements' AND sync_token = ? AND remote_id <> ''
        ORDER BY local_id", array((string) $target['service'], (string) $target['company'], (string) (int) $row['local_id']));

    while ($result && ($pair = mysqli_fetch_assoc($result))) {
        $pairs[] = $pair;
    }

    $own = xero_uuid_valid($row['remote_id']) ? (string) $row['remote_id'] : (string) $row['sync_token'];
    $answer = array('ok' => true);

    foreach (pg_accounting_sync_xero_receipt_voids($own, $pairs) as $void) {
        $answer = pg_accounting_sync_xero_void($context, 'Payments', $void['id'], pg_accounting_sync_key($row, $again ? 'void-' . $void['id'] : $void['operation']));

        if (empty($answer['ok'])) {
            return $answer;
        }

        if ($void['settlement'] > 0) {
            pg_accounting_sync_pair_save($target, 'payment', 'erp_settlements', $void['settlement'], $again ? pg_accounting_sync_voided($void['id']) : '', (string) (int) $row['local_id']);
        }
    }

    return $answer;
}

/**
 * An order's payments (ERP off): the part gift cards gave paid into the
 * Gift cards account, the payment service's part into the clearing (or
 * bank) account, so the clearing account receives only what the service
 * pays out. An order paid wholly by gift card has the first alone.
 *
 * The gift card payment's id is kept on the row (sync_token) as soon as it
 * is made, and the service payment's as remote_id, so a retry pays neither
 * twice.
 *
 * @param array  $context
 * @param array  $row
 * @param string $invoice_id the sale's InvoiceID
 * @param array  $order      pg_accounting_sync_xero_order()
 * @param string $sale_token the sale row's sync_token: of an invoice made
 *                           after one was voided, the payments have new keys
 * @return array the driver's answer
 */
function pg_accounting_sync_xero_order_payments(array $context, array $row, $invoice_id, array $order, $sale_token = '')
{
    $plan = pg_accounting_sync_xero_payment_plan($order['paid'], $context['accounts'],
        pg_accounting_sync_xero_payment_role($order['order']['payment_method'] ?? ''), xero_uuid_valid($row['sync_token']));

    if ($plan['wait'] === 'gift_card') {
        return pg_accounting_sync_xero_not_ready(pg_accounting_sync_gift_card_account_missing('Xero'));
    }

    if ($plan['wait'] === 'accounts') {
        return pg_accounting_sync_xero_not_ready(lang('The accounts are not chosen on Xero\'s Connections page.'));
    }

    $date = pg_accounting_sync_xero_date(!empty($order['order']['paid_at']) ? $order['order']['paid_at'] : 0);
    $reference = (string) $order['order']['order_number'];
    $card_payment = xero_uuid_valid($row['sync_token']) ? (string) $row['sync_token'] : '';
    $service_payment = '';

    foreach ($plan['payments'] as $payment) {
        $made = pg_accounting_sync_xero_pay($context, $row, 'Invoice', $invoice_id, $payment['account'], $date,
            $payment['amount'], $reference, pg_accounting_sync_operation($payment['operation'], $sale_token));

        if (empty($made['ok'])) {
            return $made;
        }

        if ($payment['operation'] === 'gift-card') {
            $card_payment = (string) ($made['remote_id'] ?? '');
            pg_accounting_sync_update((int) $row['id'], array('sync_token' => $card_payment));
        } else {
            $service_payment = (string) ($made['remote_id'] ?? '');
        }
    }

    return array('ok' => true, 'remote_id' => ($service_payment !== '') ? $service_payment : $card_payment, 'sync_token' => $card_payment);
}

/**
 * The payments an order's sale takes (ERP off), in the order they are
 * made: the gift card part into the Gift cards account (unless made on an
 * earlier try), then the payment service's part into its account. Nothing
 * is paid while an account a part needs is not chosen. Pure.
 *
 * @param array  $paid       pg_accounting_sync_gift_card_split()
 * @param array  $accounts   role => id, ...
 * @param string $role       clearing or bank (pg_accounting_sync_xero_payment_role())
 * @param bool   $cards_paid the gift card payment was made before
 * @return array wait ('' to pay, gift_card, accounts), payments (operation, account, amount)
 */
function pg_accounting_sync_xero_payment_plan(array $paid, array $accounts, $role, $cards_paid)
{
    $cards = (int) ($paid['cards'] ?? 0);
    $service = (int) ($paid['service'] ?? 0);
    $gift_card_account = (string) ($accounts['gift_card']['id'] ?? '');
    $service_account = (string) ($accounts[$role]['id'] ?? '');

    if (($cards > 0) && ($gift_card_account === '')) {
        return array('wait' => 'gift_card', 'payments' => array());
    }

    if (($service > 0) && ($service_account === '')) {
        return array('wait' => 'accounts', 'payments' => array());
    }

    $payments = array();

    if (($cards > 0) && !$cards_paid) {
        $payments[] = array('operation' => 'gift-card', 'account' => $gift_card_account, 'amount' => $cards);
    }

    if ($service > 0) {
        $payments[] = array('operation' => 'create', 'account' => $service_account, 'amount' => $service);
    }

    return array('wait' => '', 'payments' => $payments);
}

/**
 * Makes a payment and answers with its id.
 *
 * @return array the driver's answer
 */
function pg_accounting_sync_xero_pay(array $context, array $row, $kind, $remote_id, $account_id, $date, $amount, $reference, $operation)
{
    if ((int) $amount <= 0) {
        return array('ok' => true);
    }

    if (pg_accounting_sync_xero_tried($row)) {
        $found = pg_accounting_sync_xero_find_payment($context, $kind, $remote_id, $amount, $reference);

        if (!$found['ok'] || ($found['id'] !== '')) {
            return $found['ok'] ? array('ok' => true, 'remote_id' => $found['id']) : $found['outcome'];
        }
    }

    $made = pg_accounting_sync_xero_create($context, 'Payments', 'PaymentID',
        pg_accounting_sync_xero_payment($kind, $remote_id, $account_id, $date, $amount, $reference),
        pg_accounting_sync_key($row, $operation));

    return $made['ok'] ? array('ok' => true, 'remote_id' => $made['id']) : $made['outcome'];
}

/**
 * A refund: a refund of an order (ERP off) as a credit note shared over the
 * sale's tax rates and paid out; an ERP return invoice as a credit note,
 * voided when cancelled.
 *
 * The credit note's id is kept on the row as soon as it is made, and the
 * payout's id as its token, so a retry after a failed payout does not make
 * a second credit note.
 *
 * @param array $context
 * @param array $row
 * @return array
 */
function pg_accounting_sync_xero_refund(array $context, array $row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_exchange.php');

    if ($row['local_table'] === 'orders') {
        return pg_accounting_sync_exchange_send($context, $row, 'xero');
    }

    if ($row['local_table'] === 'erp_invoices') {
        return pg_accounting_sync_xero_erp_document($context, $row, 'ACCRECCREDIT');
    }

    $refund = pg_accounting_sync_refund_of($row);

    if ($refund === null) {
        return pg_accounting_sync_xero_refused(lang('The refund is gone.'));
    }

    $undone = pg_accounting_sync_refund_taken_back($context, $row, $refund, 'xero');

    if ($undone !== null) {
        return $undone;
    }

    $order = pg_accounting_sync_xero_order($refund['order_id']);

    if ($order === null) {
        return pg_accounting_sync_xero_refused(lang('The order is gone.'));
    }

    $date = pg_accounting_sync_xero_date($refund['created_at']);
    $credit_note = xero_uuid_valid($row['remote_id']) ? (string) $row['remote_id'] : '';

    if ($credit_note === '') {
        $waits = pg_accounting_sync_refund_waits_for_sale(pg_accounting_sync_pair($context['target'], 'sale', 'orders', (int) $refund['order_id']),
            'xero_uuid_valid', 'Xero');

        if ($waits !== null) {
            return $waits;
        }

        $lines = array();
        $order = pg_accounting_sync_order_as_booked($context['target'], $order);
        $parts = pg_accounting_sync_refund_shares($refund, $order);

        if (in_array('gift_card', array_column($parts, 'role'), true) && ($context['accounts']['gift_card']['id'] === '')) {
            return pg_accounting_sync_xero_not_ready(pg_accounting_sync_gift_card_account_missing('Xero'));
        }

        foreach ($parts as $part) {
            $lines[] = array(
                // A gift card product's part goes back off the Gift cards account.
                'product_id'  => ($part['role'] === 'gift_card') ? (int) $order['gift_card_products'][0] : 0,
                'on_behalf'   => ($part['role'] === 'on_behalf') ? 1 : 0,
                'sale_line'   => ($part['role'] === 'gift_card') ? pg_accounting_one_piece_first($order['lines'], $order['gift_card_products'][0]) : null,
                'description' => lang(array('string' => 'Refund of order {var:1}', 'vars' => (string) $order['order']['order_number'])),
                'quantity'    => 1,
                'unit_price'  => $part['amount'],
                'tax_rate'    => $part['tax_rate_id'] / 1000,
                'tax_total'   => $part['tax'],
            );
        }

        $sent = pg_accounting_sync_xero_send_document($context, $row, 'ACCRECCREDIT', pg_accounting_sync_xero_order_buyer($order['order']), $lines, array(
            'date'               => $date,
            'currency'           => pg_accounting_sync_order_currency($order['order'], erp_base_currency()),
            'reference'          => (string) $order['order']['order_number'],
            'inclusive'          => true,
            'gift_card_products' => $order['gift_card_products'],
            'operation'          => pg_accounting_sync_operation('create', $row['sync_token']),
        ));

        if (empty($sent['ok'])) {
            return $sent;
        }

        $credit_note = (string) $sent['remote_id'];
        pg_accounting_sync_update((int) $row['id'], array('remote_id' => $credit_note));
    }

    if (!pg_accounting_sync_xero_refund_paid_out($refund['refund_type']) || xero_uuid_valid($row['sync_token'])) {
        return array('ok' => true, 'remote_id' => $credit_note);
    }

    $role = pg_accounting_sync_xero_payment_role($order['order']['payment_method'] ?? '');

    if ($context['accounts'][$role]['id'] === '') {
        return pg_accounting_sync_xero_not_ready(lang('The accounts are not chosen on Xero\'s Connections page.'));
    }

    $paid = pg_accounting_sync_xero_pay($context, $row, 'CreditNote', $credit_note, $context['accounts'][$role]['id'], $date,
        (int) $refund['amount_cents'], (string) $order['order']['order_number'], pg_accounting_sync_operation('payout', $row['sync_token']));

    if (empty($paid['ok'])) {
        return $paid;
    }

    return array('ok' => true, 'remote_id' => $credit_note, 'sync_token' => (string) ($paid['remote_id'] ?? ''));
}

/**
 * The driver: one queued row to Xero (pg_accounting_sync_dispatch()).
 *
 * @param array $row    an accounting_sync row
 * @param array $target service, company
 * @return array the answer pg_accounting_sync_after_attempt() reads
 */
function pg_accounting_sync_send_xero(array $row, array $target)
{
    $state = xero_state();
    $connection = xero_connection($state);

    if (!is_array($connection) || ($state['tenant_id'] !== (string) $target['company'])) {
        return array('ok' => false, 'status' => 401, 'error' => lang('Xero is not connected to this organisation.'));
    }

    if ($state['accounts']['income']['id'] === '') {
        return pg_accounting_sync_xero_not_ready(lang('The accounts are not chosen on Xero\'s Connections page.'));
    }

    $context = array(
        'target'        => $target,
        'connection_id' => (int) $connection['id'],
        'tenant_id'     => $state['tenant_id'],
        'accounts'      => $state['accounts'],
    );

    $row['remote_id'] = (string) ($row['remote_id'] ?? '');
    $row['sync_token'] = (string) ($row['sync_token'] ?? '');
    $row['local_id'] = (int) ($row['local_id'] ?? 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    switch ((string) $row['kind']) {
        case 'sale':
            return pg_accounting_sync_xero_sale($context, $row);
        case 'payment':
            return pg_accounting_sync_xero_payment_row($context, $row);
        case 'refund':
            return pg_accounting_sync_xero_refund($context, $row);
    }

    return pg_accounting_sync_xero_refused(lang('Xero takes no record of this kind.'));
}
