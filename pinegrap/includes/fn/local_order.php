<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A local (counter) order completed from an incomplete order: the checks, the
 * claim, the number, the figures, the stock, order.created and, with the ERP
 * on, the invoice and the money. Nothing here reads or writes the session,
 * so the counter screen (includes/local_sale.php, add_order.php) and the
 * external API's POST /orders run the same steps and meet the same
 * refusals. The cart readers and the ERP helpers it uses live in
 * includes/local_sale.php, loaded with it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

/**
 * The smallest unit a local order counts in, in stored hundredths: 100 in a
 * shop whose currency has no decimals (JPY, KRW, ...), 1 in any other. Every
 * local order is written in the store's base currency (local_sale_mark_cart(),
 * pg_local_order_open()), whatever market the operator stands in.
 *
 * @return int
 */
function pg_local_order_step()
{
    return pg_currency_minor_step(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
}

/**
 * An amount of a local order rounded half away from zero to the smallest unit
 * of its currency, as the site's cart does. As it is where the currency has
 * decimals.
 *
 * @param int $minor
 * @return int
 */
function pg_local_order_round($minor)
{
    return (int) pg_round_to_step((int) $minor, pg_local_order_step());
}

/**
 * What one piece costs with its tax, for display: a shelf label's price.
 *
 * @param int   $price  the price without tax, minor units
 * @param float $rate
 * @return int
 */
function pg_local_order_unit_gross($price, $rate)
{
    $price = pg_local_order_round($price);

    return $price + pg_local_order_round(pg_tax_apply_rate($price, $rate));
}

/**
 * A product's price as the counter shows one piece of it: with its tax, or
 * without. Where the prices hold their tax the price itself is the one with
 * it, and the one without is worked out of it for display. Pure but for the
 * store's currency.
 *
 * @param int   $price    minor units, as the line is charged it
 * @param float $rate     percent
 * @param mixed $include  whether the price holds its tax
 * @param bool  $net      the price without tax
 * @return int
 */
function pg_local_order_unit_shown($price, $rate, $include, $net)
{
    if (empty($include)) {
        return $net ? pg_local_order_round($price) : pg_local_order_unit_gross($price, $rate);
    }

    return $net ? pg_price_without_tax(pg_local_order_round($price), $rate, pg_local_order_step()) : pg_local_order_round($price);
}

/**
 * The shop's own rate that comes out of a product's price on a sale without
 * tax, 0 where the price stands as typed: the counter's
 * pg_cart_line_untaxed_rate(), for goods handed over in the shop.
 *
 * @param array $product taxable, tax_rate, tax_class, selection_type
 * @param bool  $exempt  the sale is without tax (pg_local_order_tax_exempt())
 * @param mixed $include whether the prices hold their tax
 * @return float percent
 */
function pg_local_order_untaxed_rate($product, $exempt, $include)
{
    return ($exempt && !empty($include) && pg_tax_switched_on())
        ? pg_cart_line_untaxed_rate(array('today_known' => true, 'today_rate' => 0) + $product, pg_shop_own_tax_state())
        : 0.0;
}

/**
 * Whether a sale made here now to this contact is without tax
 * (pg_contact_tax_exempt()): goods handed over at the counter are taxed where
 * the shop stands, its state included, as the sale's rate is
 * (local_sale_line_rate()).
 *
 * @param int       $contact_id the buyer's contact, 0 for a walk-in sale
 * @param bool|null $switched   what the operator or the call said, null for nothing
 * @return bool
 */
function pg_local_order_tax_exempt($contact_id, $switched)
{
    if (!pg_tax_exempt_offered()) {
        return false;
    }

    $state = pg_shop_state();

    return pg_contact_tax_exempt($contact_id, (string) pg_erp_store_country(), $state, date('Y-m-d'), $switched, true);
}

/**
 * Writes the named parts of the lines' tax beside it, by the zone the shop
 * stands in, the one the sale's rate comes from (local_sale_line_rate()).
 * Nothing is written with the Commerce tax off.
 *
 * @param int   $order_id
 * @param array $lines  pg_local_order_lines(), with their ids
 * @return void
 */
function pg_local_order_tax_parts_save($order_id, array $lines)
{
    if (!pg_tax_switched_on()) {
        return;
    }

    $place = array((string) pg_erp_store_country(), pg_shop_state());
    $taxed = array();

    foreach ($lines as $line) {
        $taxed[(int) $line['id']] = array('rate' => $line['rate'], 'place' => $place);
    }

    pg_order_line_tax_parts_save($order_id, $taxed, array_column($lines, 'tax', 'id'), pg_local_order_step());
}

/**
 * Why a sale here now to this contact cannot be without tax: the shop does
 * not offer it, or keeps it to customers with a certificate and this one has
 * none that holds here today.
 *
 * @param int $contact_id 0 for a walk-in sale
 * @return string '' when it can be
 */
function pg_local_order_exempt_refusal($contact_id)
{
    if (!pg_tax_exempt_offered()) {
        return lang('This shop does not sell without tax: Allow tax-exempt is off in Site Settings › Ecommerce › Store.');
    }

    return pg_local_order_tax_exempt($contact_id, true) ? '' : lang('This shop sells without tax only to customers with a tax exemption certificate that holds here today.');
}

/**
 * Order lines with their figures worked out: the counter's cart rows
 * (local_sale_lines()) or the rows an API call is about to write. In a
 * currency without decimals every figure is a whole unit.
 *
 * amount is the price times the quantity; net / tax / gross are the line's,
 * worked out of it by the sale's rule. unit_net and unit_gross are the price
 * without and with VAT, for display only.
 *
 * @param array $rows  id, product_id, quantity, price, and the product's
 *                     name, short_description, enabled, inventory,
 *                     inventory_quantity, taxable, tax_rate
 * @param bool  $exempt the sale is without tax (pg_local_order_tax_exempt())
 * @param mixed $include whether the prices hold their tax (pg_prices_include_tax(),
 *                      read once for the sale)
 * @return array
 */
function pg_local_order_lines($rows, $exempt = false, $include = 0)
{
    $lines = array();
    $taxed = array();

    foreach ($rows as $row) {
        $rate = $exempt ? 0.0 : local_sale_line_rate($row);
        $row['price'] = pg_local_order_round($row['price']);
        $row['rate'] = $rate;
        $row['include_tax'] = empty($include) ? 0 : 1;
        $row['amount'] = $row['price'] * (int) $row['quantity'];
        $lines[] = $row;
        $taxed[] = array('amount' => $row['amount'], 'rate' => $rate);
    }

    // The VAT per rate on the sum of the sale's lines, spread back over them,
    // as the checkout takes it (pg_tax_lines_by_rule()): the order's tax and
    // its invoice's are then the e-document provider's.
    $taxes = pg_tax_lines_by_rule($include, $taxed, pg_local_order_step());

    foreach ($lines as $index => $row) {
        $tax = (int) $taxes[$index];

        $lines[$index]['tax'] = $tax;
        $lines[$index]['net'] = pg_line_amount_without_tax($include, $row['amount'], $tax);
        $lines[$index]['gross'] = $row['amount'] + pg_order_tax_added($include, $tax);
        $lines[$index]['unit_net'] = pg_local_order_unit_shown($row['price'], $row['rate'], $include, true);
        $lines[$index]['unit_gross'] = pg_local_order_unit_shown($row['price'], $row['rate'], $include, false);
        // What the till view shows (local_sale_prices_net()).
        $lines[$index]['unit_till'] = $lines[$index][local_sale_prices_net() ? 'unit_net' : 'unit_gross'];
        $lines[$index]['amount_till'] = $lines[$index][local_sale_prices_net() ? 'net' : 'gross'];
    }

    return $lines;
}

/**
 * What one counter line costs the account the sale is made to: the agreed
 * price (its own price for the product, the product's discount or the
 * account's general one) when it is lower than the list price, else the list
 * price (erp_storefront_price()). A line an offer wrote or changed keeps the
 * offer's price, a product that is gone the price it was added at; a gift
 * card is money and sells at its face value, and so does a donation with a
 * price: one without keeps its amount. In a currency without decimals the
 * price is rounded to a whole unit, an agreed one once its discount is taken,
 * as the site's cart does. On a sale without tax of a shop whose prices hold
 * their tax the shop's own rate then comes out of it. Pure but for the
 * store's currency.
 *
 * @param array      $line   price, list_price (products.price, null when the
 *                           product is gone), selection_type, gift_card,
 *                           added_by_offer, offer_id
 * @param array|null $terms  erp_account_price_terms(), null without an account
 * @param float      $untaxed_rate  pg_local_order_untaxed_rate()
 * @return array  price (int), agreed (bool): the account's terms set it
 */
function local_sale_line_price($line, $terms, $untaxed_rate = 0.0)
{
    $donation = ((string) ($line['selection_type'] ?? '') === 'donation');

    if (!isset($line['list_price'])
        || ($donation && ((int) $line['list_price'] <= 0))
        || ((int) ($line['added_by_offer'] ?? 0) !== 0)
        || ((int) ($line['offer_id'] ?? 0) !== 0)) {
        return array('price' => pg_local_order_round($line['price']), 'agreed' => false);
    }

    $list = (int) $line['list_price'];

    if (!is_array($terms) || $donation || ((int) ($line['gift_card'] ?? 0) === 1)) {
        return array('price' => pg_price_without_tax(pg_local_order_round($list), $untaxed_rate, pg_local_order_step()), 'agreed' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $pick = erp_storefront_price($list, $terms, null);

    $price = pg_local_order_round($pick['price']);

    // An agreed price that rounds to the list price is the list price.
    return array('price' => pg_price_without_tax($price, $untaxed_rate, pg_local_order_step()), 'agreed' => (($pick['source'] === 'account') && ($price < pg_local_order_round($list))));
}

/**
 * Whether an account buys at its own prices at the counter: an active
 * account that is a customer's, other than the one walk-in sales are billed
 * to. Pure.
 *
 * @param array|null $account     id, kind, status
 * @param int        $walkin_id   the walk-in account, 0 for none
 * @return bool
 */
function local_sale_account_buys($account, $walkin_id)
{
    return is_array($account)
        && ((int) $account['id'] > 0)
        && ((int) $account['id'] !== (int) $walkin_id)
        && ((string) $account['status'] === 'active')
        && in_array((string) $account['kind'], array('customer', 'both'), true);
}

/**
 * The Customer box's contacts, those that read the same told apart: a member
 * by the member number, any other by the contact's own number. A member who
 * once ordered without signing in has two contacts of one name and address,
 * and the sale's days, points and account go to the one that is picked. Pure.
 *
 * @param array[] $rows contact_id, label, sub, member (the member number, ''
 *                      for none; taken off the rows)
 * @return array[] the rows in their order
 */
function pg_local_order_customer_rows_told(array $rows)
{
    $same = array_count_values(array_map(function ($row) {
        return $row['label'] . "\n" . $row['sub'];
    }, $rows));

    foreach ($rows as $key => $row) {
        if ($same[$row['label'] . "\n" . $row['sub']] > 1) {
            $told = ((string) $row['member'] !== '') ? lang('Member ID') . ': ' . $row['member'] : '#' . (int) $row['contact_id'];
            $rows[$key]['sub'] = pg_trim_letters($row['sub'] . ' · ' . $told, ' ·');
        }

        unset($rows[$key]['member']);
    }

    return $rows;
}

/**
 * The contacts a counter sale may be made to, as a condition to append: every
 * contact from the manager role up, those filed in a contact group given to
 * the person for the user role (pg_contact_owner_sql()).
 *
 * @param array  $user    the operator, or the owner of the API application (id, role)
 * @param string $column  the contact id column of the caller's query
 * @return string '' or " AND (...)"
 */
function pg_local_order_contact_scope_sql($user, $column)
{
    if ((int) ($user['role'] ?? 3) < 3) {
        return '';
    }

    return ' AND (' . pg_contact_owner_sql((int) ($user['id'] ?? 0), $column) . ')';
}

/**
 * Whether a counter sale of this person may be made to a contact
 * (pg_local_order_contact_scope_sql()).
 *
 * @param array $user
 * @param int   $contact_id
 * @return bool
 */
function pg_local_order_contact_open($user, $contact_id)
{
    $scope = pg_local_order_contact_scope_sql($user, 'contacts.id');

    return ($scope === '')
        || ((int) db_value("SELECT COUNT(*) FROM contacts WHERE contacts.id = '" . (int) $contact_id . "'" . $scope) > 0);
}

/**
 * Whether what an ERP account keeps (its term, limit, balance, address) is
 * shown to this person at the counter: an account linked to no contact, or to
 * one a sale of theirs may be made to (pg_local_order_contact_open()). A sale
 * billed to any other account, the one that holds the buyer's tax number,
 * shows its title only.
 *
 * @param array $user
 * @param int   $account_id
 * @return bool
 */
function pg_local_order_account_open($user, $account_id)
{
    if (((int) $account_id <= 0) || (pg_local_order_contact_scope_sql($user, 'contacts.id') === '')) {
        return true;
    }

    $contact_id = db_value("SELECT contact_id FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    // No answer opens nothing.
    return is_numeric($contact_id) && (((int) $contact_id <= 0)
        || ((pg_contact_account_holder($account_id, $contact_id) === 'theirs') && pg_local_order_contact_open($user, (int) $contact_id)));
}

/**
 * The customer a sale of this person is recorded for
 * (pg_local_order_customer_read()), null for a contact it may not be made to
 * and for an account linked to one, as for an id that is not there.
 *
 * @param array $user       the operator, or the owner of the API application
 * @param int   $contact_id
 * @param int   $account_id read only when no contact is given
 * @param bool  $separate   the sale is not to go to the account of the number
 * @return array|null
 */
function pg_local_order_customer($user, $contact_id, $account_id, $separate = false)
{
    $customer = pg_local_order_customer_read($contact_id, $account_id, $separate);

    if (($customer !== null) && ($customer['contact_id'] > 0) && !pg_local_order_contact_open($user, $customer['contact_id'])) {
        return null;
    }

    return $customer;
}

/**
 * The customer a sale is recorded for: a contact (with the ERP account it is
 * linked to) or, with the ERP on, an account. null when neither is found.
 *
 * A contact with no account of its own is sold to the one customer account
 * that holds its card's tax number (erp_account_match_for_contact()): a
 * second person of a firm buys on the firm's account. Several firms may share
 * a number (a VAT group), so staff may say no with $separate; the sale's
 * invoice then opens the contact's own account.
 *
 * @param int  $contact_id
 * @param int  $account_id  read only when no contact is given
 * @param bool $separate    the sale is not to go to the account of the number
 * @return array|null  contact_id, account_id, label (what the API answers: it
 *                     ends at the company, a key that may not read contacts
 *                     is told no address), name (what the panel shows),
 *                     match_id (the account of the number, 0 for none),
 *                     separate (staff said no to it)
 */
function pg_local_order_customer_read($contact_id, $account_id, $separate = false)
{
    $contact_id = (int) $contact_id;
    $account_id = (int) $account_id;
    $erp = local_sale_erp_on();
    $label = '';
    $name = '';
    $match_id = 0;

    if ($contact_id > 0) {
        $contact = db_item("SELECT id, first_name, last_name, company, email_address, business_country FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1");
        if ($contact) {
            $name = pg_contact_heading_name($contact);
            $label = pg_contact_heading_name(array_merge($contact, array('email_address' => '')));
            $label = ($label !== '') ? $label : ('#' . $contact_id);
            // The account the contact is linked to, when it has one; the ERP
            // opens one from the card otherwise, at invoicing.
            $account_id = $erp ? pg_contact_account_id($contact_id) : 0;

            if ($erp && ($account_id <= 0)) {
                $match = erp_account_match_for_contact($contact_id);
                $match_id = is_array($match) ? (int) $match['id'] : 0;
                $account_id = $separate ? 0 : $match_id;
            }
        } else {
            $contact_id = 0;
        }
    } elseif (($account_id > 0) && $erp) {
        $account = db_item("SELECT id, title, contact_id FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
        if ($account) {
            $label = (string) $account['title'];
            $contact_id = pg_contact_of_account($account_id);
        } else {
            $account_id = 0;
        }
    } else {
        $account_id = 0;
    }

    if (($contact_id <= 0) && ($account_id <= 0)) {
        return null;
    }

    return array('contact_id' => $contact_id, 'account_id' => $account_id, 'label' => $label, 'name' => ($name !== '') ? $name : $label,
        'match_id' => $match_id, 'separate' => $separate && ($match_id > 0));
}

/**
 * What part of a sale stays owed on the account: all of it with "Collect
 * later", what the parts leave in a split payment, nothing otherwise. Pure.
 *
 * @param string     $pay_method  pg_local_order_pay_method()
 * @param int        $total       minor units
 * @param array|null $split       local_sale_split_parts()
 * @return int  minor units
 */
function pg_local_order_owed($pay_method, $total, $split)
{
    if ($pay_method === 'later') {
        return max(0, (int) $total);
    }

    if (($pay_method === 'split') && is_array($split)) {
        return max(0, (int) $total - array_sum(array_map('intval', array_column($split['parts'], 'amount'))));
    }

    return 0;
}

/**
 * What a sale past the credit limit does in a mode: 'warn', 'refuse', or ''
 * within the limit. Reaching the limit exactly is within it, and an account
 * without a limit has none to pass. Pure.
 *
 * @param array  $account  credit_limit, and as balance what it owes (erp_credit_owed())
 * @param int    $pending  what its orders on account not invoiced yet come to
 * @param int    $owed     pg_local_order_owed()
 * @param string $mode     'warn' or 'block'
 * @return array  answer, and with one: limit, after (what the account would owe)
 */
function pg_local_order_credit_answer($account, $pending, $owed, $mode)
{
    $limit = (int) ($account['credit_limit'] ?? 0);
    $after = (int) ($account['balance'] ?? 0) + max(0, (int) $pending) + max(0, (int) $owed);

    if (($limit <= 0) || ((int) $owed <= 0) || ($after <= $limit)) {
        return array('answer' => '', 'limit' => $limit, 'after' => $after);
    }

    return array('answer' => ($mode === 'block') ? 'refuse' : 'warn', 'limit' => $limit, 'after' => $after);
}

/**
 * What a sale left owed does to the credit limit of the account it is billed
 * to (pg_local_order_credit_answer()) and the words for it. The orders put on
 * the account at checkout and not invoiced yet count, as they do there.
 *
 * @param int    $account_id  0 for an account not opened yet
 * @param int    $owed        pg_local_order_owed()
 * @param bool   $figures     the reader may see accounts: the text gives the limit and what would be owed
 * @param string $mode        erp_credit_counter_mode()
 * @return array  text ('' within the limit), block (bool), key (what the
 *                screen sends back once it showed the text)
 */
function pg_local_order_credit($account_id, $owed, $figures, $mode)
{
    $none = array('text' => '', 'block' => false, 'key' => '');

    if (((int) $account_id <= 0) || ((int) $owed <= 0) || !local_sale_erp_on() || !erp_credit_ready()) {
        return $none;
    }

    $account = db_item("SELECT id, credit_limit, balance FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");

    if (!is_array($account) || ((int) ($account['credit_limit'] ?? 0) <= 0)) {
        return $none;
    }

    $weighed = erp_credit_owed($account);
    $credit = pg_local_order_credit_answer(array('balance' => $weighed['owed']) + $account, erp_storefront_on_account_pending((int) $account_id), $owed, $mode);

    if ($credit['answer'] === '') {
        return $none;
    }

    $refused = ($credit['answer'] === 'refuse');

    if ($figures) {
        $text = lang(array(
            'string' => 'The account\'s credit limit is {var:1}; with this sale it would owe {var:2}, {var:3} over.',
            'vars' => array(erp_money_out($credit['limit']), erp_money_out($credit['after']), erp_money_out($credit['after'] - $credit['limit'])),
        )) . erp_credit_deposit_text($weighed['deposit']) . ' ' . ($refused ? lang('Take a payment first, or raise the limit on the account card.') : lang('It can still be completed.'));
    } else {
        $text = lang('What this sale leaves owed takes the account it is billed to past its credit limit.') . ' '
            . ($refused ? lang('Take the payment now, or ask the ERP manager.') : lang('It can still be completed.'));
    }

    return array('text' => $text, 'block' => $refused, 'key' => (int) $account_id . '-' . (int) $owed);
}

/**
 * The lines an API call asks for: a list of {product_id, quantity}, each a
 * whole number (quantity 1 to 9999, as a cart line's own box takes it). A
 * product named twice becomes one line of both quantities, the way the
 * counter's cart adds a second scan to the line already there, under the
 * first name given.
 *
 * @param mixed $raw
 * @return array  items (product_id => quantity), titles (product_id =>
 *                product_title, cut to the column), error ('' | shape |
 *                quantity), index (the item at fault, 0-based; -1 none)
 */
function pg_local_order_items_input($raw)
{
    $whole = function ($value) {
        if (is_int($value)) {
            return $value;
        }

        return (is_string($value) && (preg_match('/^\d{1,9}$/', $value) === 1)) ? (int) $value : null;
    };

    $items = array();
    $titles = array();

    if (!is_array($raw) || empty($raw)) {
        return array('items' => array(), 'titles' => array(), 'error' => 'shape', 'index' => -1);
    }

    foreach (array_values($raw) as $index => $item) {
        $product_id = is_array($item) ? $whole($item['product_id'] ?? null) : null;
        $quantity = is_array($item) ? $whole($item['quantity'] ?? null) : null;

        $title = is_array($item) ? ($item['product_title'] ?? '') : '';

        if (($product_id === null) || ($product_id < 1) || ($quantity === null) || !is_string($title)) {
            return array('items' => array(), 'titles' => array(), 'error' => 'shape', 'index' => $index);
        }

        $total = ($items[$product_id] ?? 0) + $quantity;

        if (($quantity < 1) || ($total > 9999)) {
            return array('items' => array(), 'titles' => array(), 'error' => 'quantity', 'index' => $index);
        }

        $items[$product_id] = $total;
        $title = pg_order_line_title_cut($title);

        if (($title !== '') && !isset($titles[$product_id])) {
            $titles[$product_id] = $title;
        }
    }

    return array('items' => $items, 'titles' => $titles, 'error' => '', 'index' => -1);
}

/**
 * Open an incomplete local order holding the given lines, the order the
 * counter's cart writers (initialize_order(), add_order_item()) build up one
 * scan at a time: the price the caller gives on each line, no recipient (a counter
 * sale is handed over at the till), the store's base currency.
 *
 * @param int   $user_id
 * @param array $items  product_id => [quantity, name (the SKU), price, title
 *                      (the line's name, '' for the product's own)]
 * @return int  the order id, 0 when it could not be written
 */
function pg_local_order_open($user_id, $items)
{
    $type = pg_schema_has('orders', 'type') ? ", type = 'local'" : '';
    // Nobody is asked at a till, so no marketing mail follows from the sale.
    $written = db("INSERT INTO orders SET
            opt_in = 0,
            order_date = UNIX_TIMESTAMP(),
            last_modified_timestamp = UNIX_TIMESTAMP(),
            user_id = '" . (int) $user_id . "',
            reference_code = '" . escape(generate_order_reference_code()) . "',
            currency_code = '" . escape(BASE_CURRENCY_CODE) . "'" . $type);

    $order_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($order_id <= 0) {
        return 0;
    }

    $title = pg_order_line_title_ready();

    foreach ($items as $product_id => $item) {
        db("INSERT INTO order_items SET
                order_id = '" . $order_id . "',
                ship_to_id = '0',
                product_id = '" . (int) $product_id . "',
                product_name = '" . escape((string) $item['name']) . "',
                quantity = '" . (int) $item['quantity'] . "',
                price = '" . (int) $item['price'] . "'"
            . (($title && ((string) ($item['title'] ?? '') !== '')) ? ", product_title = '" . escape((string) $item['title']) . "'" : ''));
    }

    return $order_id;
}

/**
 * Remove an order opened by pg_local_order_open() that was never completed:
 * the order and its lines, while it is still incomplete.
 *
 * @param int $order_id
 */
function pg_local_order_discard($order_id)
{
    $order_id = (int) $order_id;

    if ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "' LIMIT 1") !== 'incomplete') {
        return;
    }

    db("DELETE FROM order_items WHERE order_id = '" . $order_id . "'");
    pg_order_tax_parts_delete($order_id);
    db("DELETE FROM orders WHERE id = '" . $order_id . "' AND status = 'incomplete'");

    // An incomplete order has no bell row yet; asked all the same, as every
    // path that deletes an order.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('order_id', $order_id);
}

/**
 * Why a line cannot be sold as it stands, by line id: a product switched off,
 * a product the counter cannot sell (local_sale_product_refusal(): a gift
 * card), more pieces than a line has product forms for
 * (pg_product_form_quantity_refusals()), or more units of a stock-tracked product than its stock holds. The
 * units of a product on several lines are counted together, and every one of
 * those lines is named.
 *
 * A bundle line counts its components' units, as completion takes them
 * (pg_bundle_take_stock()): a component on a line of its own and inside a
 * bundle is counted once. Unless the bundle takes back orders (its cached
 * backorder), every tracked component limits it, as the site's cart does
 * (pg_bundle_cart_allowance()); a bundle with no contents cannot be sold.
 *
 * @param array      $lines    from local_sale_lines(): id, product_id, quantity,
 *                             enabled, inventory, inventory_quantity, backorder,
 *                             gift_card
 * @param array|null $contents bundle id => its components (pg_bundle_items()
 *                             rows); null reads them for the lines' products
 * @return array  line id => message
 */
function pg_local_order_line_errors($lines, $contents = null)
{
    if ($contents === null) {
        $contents = pg_local_order_bundle_contents($lines);
    }

    $line_errors = array();
    $wanted = array();
    $stock_rows = array();
    $form_refusals = pg_product_form_quantity_refusals($lines, 'staff');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    $date_errors = pg_counter_event_errors($lines, true, time());

    foreach ($lines as $key => $line) {
        $refusal = $date_errors[(int) $line['id']] ?? local_sale_product_refusal($line);

        if ($refusal === '') {
            $refusal = $form_refusals[$key] ?? '';
        }

        $product_id = (int) $line['product_id'];

        if ((int) $line['enabled'] !== 1) {
            $line_errors[(int) $line['id']] = lang('This product has been switched off; remove it from the cart.');
        } elseif ($refusal !== '') {
            $line_errors[(int) $line['id']] = $refusal;
        } elseif (isset($contents[$product_id])) {
            foreach ($contents[$product_id] as $component) {
                if ((int) $component['inventory'] === 1) {
                    $component_id = (int) $component['product_id'];
                    $wanted[$component_id] = ($wanted[$component_id] ?? 0) + max(1, (int) $component['quantity']) * (int) $line['quantity'];
                    $stock_rows[$component_id] = $component;
                }
            }
        } elseif ((int) $line['inventory'] === 1) {
            $wanted[$product_id] = ($wanted[$product_id] ?? 0) + (int) $line['quantity'];
        }
    }

    foreach ($lines as $line) {
        $product_id = (int) $line['product_id'];

        if (isset($line_errors[(int) $line['id']])) {
            continue;
        }

        if (isset($contents[$product_id])) {
            $bundle_error = pg_local_order_bundle_line_error($line, $contents[$product_id], $wanted);

            if ($bundle_error !== '') {
                $line_errors[(int) $line['id']] = $bundle_error;
            }

            continue;
        }

        if (isset($wanted[$product_id])) {
            // A product that is a component too is read with its own back
            // order choice; its units are those the bundles took as well.
            $stock_error = local_sale_stock_error($line, $wanted[$product_id], true);
            if ($stock_error !== '') {
                $line_errors[(int) $line['id']] = $stock_error;
            }
        }
    }

    // The limits of the pre-orders among them, which the lines share.
    return $line_errors + pg_preorder_line_errors($lines);
}

/**
 * Why a bundle line cannot be sold, '' when it can: no contents, or a
 * tracked component whose units on every line (the bundles' and its own)
 * are more than its stock at the till's location. A bundle that takes back
 * orders is not limited.
 *
 * @param array $line       the bundle line with backorder (its cache)
 * @param array $components the bundle's contents
 * @param array $wanted     product id => units every line asks of it
 * @return string
 */
function pg_local_order_bundle_line_error($line, $components, $wanted)
{
    if (!$components) {
        return lang('This product is out of stock.');
    }

    if ((int) ($line['backorder'] ?? 0) === 1) {
        return '';
    }

    foreach ($components as $component) {
        $component_id = (int) $component['product_id'];

        if (((int) $component['inventory'] !== 1) || !isset($wanted[$component_id])) {
            continue;
        }

        // Every tracked component limits a bundle without back orders, even
        // one that takes them on its own.
        $limit = array(
            'product_id' => $component_id,
            'inventory' => 1,
            'inventory_quantity' => (int) $component['inventory_quantity'],
            'backorder' => 0,
        );

        if (local_sale_stock_error($limit, $wanted[$component_id], true) !== '') {
            return lang(array(
                'string' => 'Not enough of {var:1} in stock for this bundle; lower the quantity.',
                'vars' => array(pg_bundle_item_label($component))));
        }
    }

    return '';
}

/**
 * The contents of the bundles among the lines' products, by bundle id;
 * empty before the bundle schema exists.
 *
 * @param array $lines
 * @return array bundle id => pg_bundle_items() rows
 */
function pg_local_order_bundle_contents($lines)
{
    if (!function_exists('pg_bundles_ready') || !pg_bundles_ready()) {
        return array();
    }

    $contents = array();

    foreach (array_keys(pg_bundle_ids_among(array_column((array) $lines, 'product_id'))) as $bundle_id) {
        $contents[$bundle_id] = pg_bundle_items($bundle_id);
    }

    return $contents;
}

/**
 * The way of paying a sale is recorded with: one of local_sale_methods(),
 * anything else 'later' (no money recorded).
 *
 * @param mixed $raw
 * @return string
 */
function pg_local_order_pay_method($raw)
{
    $method = is_string($raw) ? $raw : '';

    return isset(local_sale_methods()[$method]) ? $method : 'later';
}

/**
 * Whether a counter sale is paid in full as it completes, so that its order
 * keeps the moment in orders.paid_at. Only with the ERP on, whose reminders
 * and late fee ask for it; whether a receipt is written is not known yet and
 * makes no difference. "Collect later", a split and a sale of nothing keep
 * none. Pure.
 *
 * @param bool   $erp        local_sale_erp_on()
 * @param string $pay_method pg_local_order_pay_method()
 * @param int    $total      minor units
 * @return bool
 */
function pg_local_order_paid_now($erp, $pay_method, $total)
{
    return $erp && ((int) $total > 0) && !in_array((string) $pay_method, array('later', 'split'), true);
}

/**
 * What a completed sale says when its invoice failed: the receipts are
 * written against the invoice, so money taken now was recorded in no till,
 * and issuing the invoice later records none either. '' when no money was
 * to be recorded: "Collect later", a sale of nothing, or an operator without
 * the cash right (told so on the payment card).
 *
 * @param string $pay_method the way of paying (pg_local_order_pay_method())
 * @param bool   $can_cash   local_sale_can_cash() of the operator
 * @param int    $total      the sale's total, minor units
 * @return string
 */
function pg_local_order_payment_unrecorded_warning($pay_method, $can_cash, $total)
{
    if (((string) $pay_method === 'later') || !$can_cash || ((int) $total <= 0)) {
        return '';
    }

    return lang('The payment taken was not recorded either: once the invoice is issued, record it on the invoice.');
}

/**
 * What is said when the cash received is short of the total: to split the
 * payment only where the sale can be split, by an operator whose payments are
 * recorded in a till. The counter's screen, its check and the API's refusal
 * say it.
 *
 * @param string $amount    the shortfall as text
 * @param bool   $can_split local_sale_can_record()
 * @return string
 */
function pg_local_order_cash_short_text($amount, $can_split)
{
    return $can_split
        ? lang(array('string' => 'The amount received is {var:1} short of the total. Correct it or split the payment.', 'vars' => array($amount)))
        : lang(array('string' => 'The amount received is {var:1} short of the total. Correct it to complete the sale.', 'vars' => array($amount)));
}

/**
 * Why the money of a sale cannot go into the tills it names, or '': a till
 * kept in another currency refuses the receipt, and the sale would already be
 * complete by then. A till that is not there is told as before, and an
 * operator whose payments are not recorded names none.
 *
 * @param string     $pay_method pg_local_order_pay_method()
 * @param int        $pay_till   the till of a payment in one part
 * @param array|null $split      local_sale_split_parts()
 * @param int        $total      the sale's total, minor units
 * @return string
 */
function pg_local_order_till_refusal($pay_method, $pay_till, $split, $total)
{
    if (is_array($split)) {
        $ids = array_column($split['parts'], 'till');
    } else {
        $ids = pg_local_order_paid_now(true, $pay_method, $total) ? array($pay_till) : array();
    }

    foreach (array_filter(array_map('intval', $ids)) as $id) {
        $till = db_item("SELECT id, currency FROM erp_cash_accounts WHERE id = '" . $id . "' AND is_active = 1 LIMIT 1");
        $refusal = is_array($till) ? local_sale_till_refusal($till) : '';

        if ($refusal !== '') {
            return $refusal;
        }
    }

    return '';
}

/**
 * Everything a completion checks before it writes: an order with lines, the
 * stock (another till may have sold the last units since they were added),
 * the total the screen showed, cash received short of the total, a split
 * payment's parts and the currency of the tills. A dry run stops after it.
 *
 * @param array $user
 * @param int   $order_id  the incomplete order, 0 while the lines are not written yet
 * @param array $lines     local_sale_lines($order_id), or pg_local_order_lines() of the rows to be written
 * @param array $input     pay_method, pay_till, received (kuruş), pay_parts, shown_total (kuruş; '' when no screen showed one),
 *                         billing_account_id (the account the sale is billed to), credit_seen (the key of the
 *                         credit warning the screen showed; true where the caller hands it on itself),
 *                         credit_figures (bool: the warning may give figures; the operator's ERP right when left out)
 *                         contact_id (the buyer's), limit_seen (as credit_seen, for a customer's maximum quantity)
 * @return array  local_sale_ok() with split (the parts, or null), credit and limit (the warnings, ''), or a refusal
 */
function pg_local_order_check($user, $order_id, $lines, $input)
{
    // No sale while the shop's prices are carried over to another base
    // currency: at the counter and through the API.
    if (pg_base_move_sale_held()) {
        return local_sale_fail(pg_base_move_sale_text(), array('code' => 'prices_updating', 'level' => 'warning'));
    }

    // No order holds no lines (local_sale_lines() of 0 is empty); the API
    // checks lines it has not written yet.
    if (empty($lines)) {
        return local_sale_fail(lang('The cart is empty.'), array('level' => 'warning'));
    }

    // 1. Stock, again, and a product the counter cannot sell (a gift card
    // line a cart held before it was refused), named as such.
    $line_errors = pg_local_order_line_errors($lines);

    if (!empty($line_errors)) {
        $refusal = (string) current(array_filter(array_map('local_sale_product_refusal', $lines)));
        $switched_off = lang('This product has been switched off; remove it from the cart.');

        if (in_array($refusal, $line_errors, true)) {
            $message = $refusal;
        } elseif (array_unique(array_values($line_errors)) === array($switched_off)) {
            // Only products switched off or deleted: the stock is not what
            // stands in the way.
            $message = $switched_off;
        } elseif (!array_diff($line_errors, pg_counter_event_errors($lines, true, time()))) {
            $message = lang('The date of a ticket has to be corrected. See the marked lines and complete the sale again.');
        } else {
            $message = lang('Some lines no longer fit the stock. Correct them and complete the sale again.');
        }

        return local_sale_fail($message, array('line_errors' => $line_errors));
    }

    // The lines take the price and the tax rate of now, so a change made
    // while the cart was open moves the total: the operator asks the buyer
    // for the new one before the money is recorded. The answer draws the
    // cart again, and the next press completes it.
    $shown_total = (string) ($input['shown_total'] ?? '');
    $sums = local_sale_totals($lines);
    $total = (int) $sums['gross'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php');
    $total_refusal = pg_order_total_refusal(array((int) $sums['amount'], $total));

    if ($total_refusal !== '') {
        return local_sale_fail($total_refusal, array('level' => 'warning'));
    }

    if (($shown_total !== '') && ((int) $shown_total !== $total)) {
        return local_sale_fail(lang(array(
            'string' => 'The total was {var:1} and is {var:2} now: a price or a tax rate changed. Check the cart and complete the sale again.',
            'vars' => array(local_sale_money_text((int) $shown_total), local_sale_money_text($total)))), array('code' => 'total', 'level' => 'warning'));
    }

    // Cash received short of the total is refused before the sale is
    // claimed: the receipt is written for the whole total, so the till would
    // record money that is not in the drawer. An empty box is the whole total.
    // Cash is asked rounded to the smallest coin; the exact total is enough
    // where that is more.
    $pay_method_in = (string) ($input['pay_method'] ?? '');
    $short = local_sale_cash_short($pay_method_in, pg_local_order_round($input['received'] ?? 0), min($total, pg_cash_rounding($total)));

    if ($short > 0) {
        return local_sale_fail(pg_local_order_cash_short_text(local_sale_money_text($short), local_sale_can_record($user)), array('field' => 'received', 'level' => 'warning'));
    }

    // A split payment is checked before the sale is claimed: a part that
    // could not be recorded is put right on the screen, not after the fact.
    $split = null;

    if ((string) ($input['pay_method'] ?? '') === 'split') {
        if (!local_sale_erp_on() || !local_sale_can_cash($user)) {
            return local_sale_fail(lang('A split payment is recorded in the tills, which needs the ERP cash right.'), array('level' => 'warning'));
        }

        $split = local_sale_split_parts($input['pay_parts'] ?? '', $total);

        if ($split['error'] !== '') {
            return local_sale_fail($split['error'], array('level' => 'warning'));
        }
    }

    $till_refusal = (local_sale_erp_on() && local_sale_can_cash($user))
        ? pg_local_order_till_refusal(pg_local_order_pay_method($pay_method_in), (int) ($input['pay_till'] ?? 0), $split, $total)
        : '';

    if ($till_refusal !== '') {
        return local_sale_fail($till_refusal, array('field' => 'pay_till', 'level' => 'warning'));
    }

    // What stays owed is weighed against the credit limit before the sale is
    // claimed: refused, or said on the screen once and completed next.
    $credit = pg_local_order_credit((int) ($input['billing_account_id'] ?? 0),
        pg_local_order_owed(pg_local_order_pay_method($input['pay_method'] ?? 'cash'), $total, $split),
        (bool) ($input['credit_figures'] ?? local_sale_can_erp($user)),
        local_sale_erp_on() ? erp_credit_counter_mode() : 'warn');

    if ($credit['block']) {
        return local_sale_fail($credit['text'], array('code' => 'credit_limit', 'level' => 'warning'));
    }

    if (($credit['text'] !== '') && !in_array($input['credit_seen'] ?? '', array(true, $credit['key']), true)) {
        return local_sale_fail($credit['text'] . ' ' . lang('Complete the sale again to go on.'), array('code' => 'credit', 'level' => 'warning', 'credit_key' => $credit['key']));
    }

    // A product's maximum for one customer: staff may go past it, once they
    // have read it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    $limit = pg_customer_quantity_staff($order_id, (int) ($input['contact_id'] ?? 0));

    if (($limit['text'] !== '') && !in_array($input['limit_seen'] ?? '', array(true, $limit['key']), true)) {
        return local_sale_fail($limit['text'] . ' ' . lang('Complete the sale again to go on.'), array('code' => 'customer_quantity', 'level' => 'warning', 'limit_key' => $limit['key']));
    }

    return local_sale_ok('', array('split' => $split, 'credit' => $credit['text'], 'limit' => $limit['text']));
}

/**
 * Whether a completed counter sale gave, or would have given, an account
 * something: reward points, or the access to a folder. Pure.
 *
 * @param array $lines  the order's lines (pg_order_lines_sql())
 * @param int   $points the reward points they give
 * @return bool
 */
function pg_local_order_gives_rights(array $lines, $points)
{
    foreach ($lines as $line) {
        if (!empty($line['grant_private_access']) && ((int) ($line['private_folder'] ?? 0) > 0)) {
            return true;
        }
    }

    return (int) $points > 0;
}

/**
 * What a completed counter sale sold that nobody was given: membership days
 * need a contact, folder access the contact's account. The money is taken,
 * so the operator reads it on the sale and gives it by hand. Pure but for
 * lang().
 *
 * @param int   $contact_id the sale's contact, 0 for none
 * @param int   $buyer_id   the contact's account (pg_order_rights_user_id())
 * @param array $lines      the order's lines (pg_order_lines_sql())
 * @return string[]
 */
function pg_local_order_rights_warnings($contact_id, $buyer_id, array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    $warnings = array();

    if (((int) $contact_id <= 0) && (pg_order_access_membership_units($lines) > 0)) {
        $warnings[] = lang('The membership in this sale was given to nobody: the sale has no contact. Enter it by hand on the member\'s contact.');
    }

    if (((int) $buyer_id <= 0) && (pg_order_access_folders($lines) !== array())) {
        $warnings[] = lang('The folder access in this sale was given to nobody: the customer has no user account. Give it by hand on the customer\'s account.');
    }

    return $warnings;
}

/**
 * The lock a counter sale is checked and takes its stock under, as SQL. Two
 * sales completed at once each found the last units free, took what was left
 * and both stood, so more was sold than there was. GET_LOCK names belong to
 * the whole database server, hence the database. Pure.
 *
 * @return string
 */
function pg_local_order_stock_lock_sql()
{
    return "CONCAT('pg_local_sale_', MD5(DATABASE()))";
}

/**
 * Whether a sale may go on after GET_LOCK() answered: 1 is the lock, '0' the
 * wait that ran out. Null is a server that hands no lock out: the till sells
 * there as it did before. Pure.
 *
 * @param mixed $answer
 * @return bool
 */
function pg_local_order_stock_lock_held($answer)
{
    return ($answer === null) || ($answer === false) || ($answer === '') || ((int) $answer === 1);
}

/**
 * Why a counter sale's line is charged no tax (order_items.tax_reason): the
 * goods or the exempt buyer, else the store's own zone, where every counter
 * sale is taxed (local_sale_line_rate()).
 *
 * @param array $line       pg_local_order_lines(): rate, taxable, tax_rate
 * @param bool  $tax_exempt the sale is without tax
 * @return string
 */
function pg_local_order_tax_reason($line, $tax_exempt)
{
    if ((float) $line['rate'] > 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

    // The counter takes no rate from the EU list, so a rate class says nothing.
    return pg_order_tax_reason($line, array('tax_on' => pg_tax_switched_on(), 'rate' => $line['rate'], 'mode' => $tax_exempt ? 'exempt' : 'taxed', 'ship_to_id' => 0,
        'country' => (string) pg_erp_store_country(), 'site_country' => '', 'zone_rate' => local_sale_zone_rate(), 'list_country' => '', 'date' => date('Y-m-d')));
}

/**
 * Complete an incomplete order as a local sale.
 *
 * In order: pg_local_order_check(), the order is claimed with a conditional
 * update so a double click, a second tab or a retried API call cannot
 * complete it twice, it is numbered, each line does what it does in the
 * site's checkout (the stock, a membership, folder access, reward points, a
 * contact group...), order.created is announced, and - with the ERP on - the
 * invoice is issued and the money recorded.
 *
 * Once the order is claimed it stays completed: a failed invoice or receipt
 * comes back as a warning on a completed sale, never as a sale undone.
 *
 * @param array      $user      the operator (id, role, ERP rights)
 * @param int        $order_id  the incomplete order holding the lines
 * @param array|null $customer  contact_id, account_id, label; null for a walk-in
 * @param array      $input     pay_method, pay_till, received (kuruş, display only), pay_parts,
 *                              price_account_id (the account whose agreed
 *                              prices the lines take; none given, the list),
 *                              tax_exempt (bool: what the operator or the call
 *                              said, null for nothing)
 * @return array  local_sale_ok() with result, or a refusal; code 'completed'
 *                when the order was no longer incomplete
 */
function pg_local_order_complete($user, $order_id, $customer, $input)
{
    $order_id = (int) $order_id;
    $lock = pg_local_order_stock_lock_sql();

    // Held from the reading of the stock until the lines have taken theirs.
    if (!pg_local_order_stock_lock_held(db_value("SELECT GET_LOCK(" . $lock . ", 10)"))) {
        return local_sale_fail(lang('Another sale is being completed. Try again.'), array('code' => 'busy', 'level' => 'warning'));
    }

    // Asked again here: the setting may have been switched off meanwhile, and
    // the total then differs from the one the screen showed.
    $tax_exempt = pg_local_order_tax_exempt(is_array($customer) ? (int) ($customer['contact_id'] ?? 0) : 0, $input['tax_exempt'] ?? null);
    $lines = local_sale_lines($order_id, (int) ($input['price_account_id'] ?? 0), $tax_exempt);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    // Held until the lines have taken their places; a refusal below ends the
    // request, and the locks with it.
    $dates_held = pg_counter_event_lock($lines);

    if ($dates_held === null) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        return local_sale_fail(lang('Another sale is being completed. Try again.'), array('code' => 'busy', 'level' => 'warning'));
    }

    $input['billing_account_id'] = is_array($customer) ? (int) ($customer['account_id'] ?? 0) : 0;
    $input['contact_id'] = is_array($customer) ? (int) ($customer['contact_id'] ?? 0) : 0;
    $account_open = pg_local_order_account_open($user, $input['billing_account_id']);
    $input['credit_figures'] = $account_open && ($input['credit_figures'] ?? local_sale_can_erp($user));

    // Two sales on one account, each within its limit alone: the second waits
    // until the first is invoiced (the lock goes with the request).
    if (($input['billing_account_id'] > 0) && local_sale_erp_on() && (erp_credit_counter_mode() === 'block')
        && in_array(pg_local_order_pay_method($input['pay_method'] ?? 'cash'), array('later', 'split'), true)) {
        if (!erp_credit_lock($input['billing_account_id'])) {
            db_value("SELECT RELEASE_LOCK(" . $lock . ")");
            return local_sale_fail(lang('Another sale is being completed. Try again.'), array('code' => 'busy', 'level' => 'warning'));
        }

        register_shutdown_function('erp_credit_unlock', $input['billing_account_id']);
    }

    $checked = pg_local_order_check($user, $order_id, $lines, $input);

    if (!$checked['ok']) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        return $checked;
    }

    $split = $checked['split'];

    // 2. Claim the order. Only one request can move it out of 'incomplete'.
    $now = time();
    db("UPDATE orders SET status = 'complete', type = 'local', opt_in = 0, last_modified_timestamp = '" . $now . "'
        WHERE id = '" . $order_id . "' AND status = 'incomplete'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        return local_sale_fail(lang('This sale has already been completed.'), array('code' => 'completed', 'level' => 'warning'));
    }

    // 3. Number it.
    $order_number = local_sale_next_order_number();

    if ($order_number === false) {
        db("UPDATE orders SET status = 'incomplete' WHERE id = '" . $order_id . "'");
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        return local_sale_fail(lang('The order number could not be taken. Try again.'), array('code' => 'order_number'));
    }

    // Each line keeps the product's name of this moment, unless it was
    // written with one.
    pg_order_line_titles_keep($order_id);

    // The return period the buyer was sold under stays with the order.
    pg_return_period_keep($order_id);

    // 4. The figures. tax_total is the line's VAT; tax stays 0 (see
    // update_order_item_taxes()); tax_rate the rate it was taken at (11.0.59).
    // With the Commerce tax off the checkout takes none and never writes a
    // rate (it does not run update_order_item_taxes()): the lines' VAT is
    // then 0 (pg_order_line_tax_rate()) and tax_rate stays NULL here too.
    $totals = local_sale_totals($lines);
    $with_rate = pg_tax_switched_on() && pg_schema_has('order_items', 'tax_rate');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

    foreach ($lines as $line) {
        db("UPDATE order_items SET tax_total = '" . (int) $line['tax'] . "', tax = '0'"
            . ($with_rate ? ", tax_rate = '" . number_format((float) $line['rate'], 3, '.', '') . "'" : "")
            . pg_order_tax_reason_set_sql(pg_local_order_tax_reason($line, $tax_exempt))
            . " WHERE id = '" . (int) $line['id'] . "'");
    }

    pg_local_order_tax_parts_save($order_id, $lines);

    // Who the sale is for: the picked contact and account, or nobody (a
    // walk-in), billed to the walk-in account while the ERP is on.
    $erp = local_sale_erp_on();
    $customer = is_array($customer) ? $customer : null;
    $contact_id = $customer ? (int) ($customer['contact_id'] ?? 0) : 0;
    $account_id = $customer ? (int) ($customer['account_id'] ?? 0) : 0;

    if ($erp && ($account_id <= 0) && ($contact_id <= 0)) {
        $account_id = local_sale_walkin_account((int) $user['id']);
    }

    $sql_account = waf_table_has_column('orders', 'erp_account_id') ? "erp_account_id = '" . (int) $account_id . "'," : '';

    $sql_paid = (pg_schema_has('orders', 'paid_at') && pg_local_order_paid_now($erp, pg_local_order_pay_method($input['pay_method'] ?? 'cash'), (int) $totals['gross']))
        ? "paid_at = '" . $now . "'," : '';

    // The buyer's name on the order, so the order list, its name filter and
    // search find the sale: the picked contact's card, else the picked
    // account's title as the company. A walk-in sale keeps no name. The
    // phone is kept beside it (pg_counter_sale_phone()) for the same search,
    // the account's own only where the account is open to the operator.
    $billing = local_sale_billing_name($customer);
    $phone_of = $account_open ? $customer : array('contact_id' => $contact_id, 'account_id' => 0);

    // The rule the lines were priced by stays on the order; its subtotal is
    // the lines as they are priced, like a web order's.
    $sql_include = pg_schema_has('orders', 'prices_include_tax') ? "prices_include_tax = '" . (int) $totals['include_tax'] . "'," : '';

    // No legal document is shown at the till or by an application's call; a
    // cart the operator took to a payment service keeps what it says already.
    $sql_legal = pg_schema_has('orders', 'legal_acceptance')
        ? "legal_acceptance = COALESCE(legal_acceptance, '" . escape(pg_order_no_document_shown_json($now)) . "')," : '';

    db("UPDATE orders SET
            order_number = '" . (int) $order_number . "',
            " . $sql_include . "
            subtotal = '" . (int) $totals['amount'] . "',
            tax = '" . (int) $totals['tax'] . "',
            total = '" . (int) $totals['gross'] . "',
            tax_exempt = '" . ($tax_exempt ? 1 : 0) . "',
            contact_id = '" . (int) $contact_id . "',
            " . $sql_account . "
            user_id = '" . (int) $user['id'] . "',
            billing_first_name = '" . e($billing['first_name']) . "',
            billing_last_name = '" . e($billing['last_name']) . "',
            billing_company = '" . e($billing['company']) . "',
            billing_phone_number = '" . e(pg_counter_sale_phone($phone_of)) . "',
            order_date = '" . $now . "',
            " . $sql_paid . "
            " . $sql_legal . "
            last_modified_timestamp = '" . $now . "',
            ip_address = IFNULL(INET_ATON('" . escape(pg_auth_request_address()) . "'), 0)
        WHERE id = '" . $order_id . "'");

    // The number on the picked contact's card, before the invoice asks for it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
    pg_order_tax_settle($order_id);

    // A counter sale is handed over at the till: the recipient the cart
    // writer opened ('myself', no address) is dropped, so the order screen
    // draws no empty shipping card, date or tracking fields.
    db("UPDATE order_items SET ship_to_id = '0' WHERE order_id = '" . $order_id . "'");
    db("DELETE FROM ship_tos WHERE order_id = '" . $order_id . "'");

    // 5. What each line does, through the site checkout's own stages
    //    (pg_order_complete_lines()): the stock (on the default location
    //    when the site keeps stock per location, a till having no shipping
    //    method; the moves name local_sale), an event's spots, a membership,
    //    folder access, the reward points, the forms, comment and e-mailed
    //    page a product makes, its product_ordered campaigns and contact
    //    group. Then the store's private folder, the reward points and the
    //    contact groups, as pg_order_complete() follows them up. The rights
    //    go to the buyer, not the operator the order's user_id names: the
    //    account linked to the picked contact (pg_order_rights_user_id()),
    //    whose e-mail address stands for the billing one. A walk-in sale
    //    has no buyer to give them to.
    $order_row = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
    $buyer_id = pg_order_rights_user_id(array('type' => 'local', 'contact_id' => $contact_id));
    $buyer_email = ($contact_id > 0) ? (string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1") : '';
    $site_lines = array();
    $read = db_q(pg_order_lines_sql(), array((string) $order_id));

    while ($read && ($row = mysqli_fetch_assoc($read))) {
        $site_lines[] = $row;
    }

    $collected = pg_order_complete_lines($order_id, $site_lines, array_merge(is_array($order_row) ? $order_row : array(), array(
        'billing_email_address' => $buyer_email,
        'total' => (int) $totals['gross'],
        'order_number' => $order_number,
        'order_date' => $now,
        'access_waits_payment' => $erp && ((int) $totals['gross'] > 0) && in_array(pg_local_order_pay_method($input['pay_method'] ?? 'cash'), array('later', 'split'), true),
        'user_id' => ($buyer_id > 0) ? $buyer_id : '',
        'contact_id' => $contact_id,
        'reference_code' => (string) ($order_row['reference_code'] ?? ''),
        'created_user_id' => (int) $user['id'],
        'actor' => (string) ($user['username'] ?? ''),
        'stock_source' => 'local_sale',
    )));
    pg_counter_event_unlock($dates_held);
    db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    $contact_groups = $collected['contact_groups'];

    // Who sold past a product's maximum for one customer, on the order.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    pg_customer_quantity_passed_log($order_id, $order_number, $checked['limit']);

    // It waits when it opens what a line keeps until the invoice is paid.
    if (!pg_order_paid_access_store_folder_waits(pg_order_paid_access_held_lines($site_lines, $collected['access_waits']))) {
        pg_order_complete_private_access($buyer_id);
    }

    if (
        pg_order_complete_rewards(($buyer_id > 0) ? $buyer_id : '', $contact_id, $collected['reward_points'], $order_number, $buyer_email)
        && (MEMBERSHIP_CONTACT_GROUP_ID != 0)
        && !in_array(MEMBERSHIP_CONTACT_GROUP_ID, $contact_groups)
    ) {
        $contact_groups[] = MEMBERSHIP_CONTACT_GROUP_ID;
    }

    // Whom the sale gave its points and folders to, for its cancellation: the
    // contact may get an account, or another one, later.
    if (pg_local_order_gives_rights($site_lines, $collected['reward_points'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_given.php');
        pg_order_rights_given_record(array('id' => $order_id, 'type' => 'local', 'order_number' => $order_number), $buyer_id);
    }

    if ($contact_id > 0) {
        pg_order_complete_contact_groups($contact_id, $contact_groups);
    }

    // The picked contact becomes a customer (first and last touch of the
    // visitor journey) from the visits tied to it before, with the ERP off
    // too; the row is the order's, written before its invoice. No visit is
    // tied here: the browser at the till is staff's, not the person's.
    if (($contact_id > 0) && function_exists('pg_lead_became')) {
        pg_lead_became('order', $contact_id, $order_id);
    }

    // 6. Tell whoever is subscribed, the same event a web order raises.
    if (function_exists('pg_announce')) {
        // The till takes no note.
        $tax = pg_order_tax((int) $order_id);
        pg_announce('order.created', array('id' => $order_id, 'order_number' => (string) $order_number, 'notes' => '',
            'tax_number' => $tax['tax_number'], 'tax_office' => $tax['tax_office']));
    }

    // The purchase for the ad services with "Send counter sales" on: only
    // queued, never with the buyer's personal data.
    pg_ad_conversion_counter_sale_completed($order_id, (int) $totals['gross'], $order_number);

    $pay_method = pg_local_order_pay_method($input['pay_method'] ?? 'cash');
    $pay_till = (int) ($input['pay_till'] ?? 0);
    $cash = ($pay_method === 'cash') ? pg_cash_rounding($totals['gross']) : null;

    $result = array(
        'order_id' => $order_id,
        'order_number' => (int) $order_number,
        'total' => (int) $totals['gross'],
        // What a sale paid in cash takes, the total rounded to a coin.
        'cash' => $cash,
        'items' => (int) $totals['count'],
        'method' => $pay_method,
        'till_name' => '',
        'received' => max(0, pg_local_order_round($input['received'] ?? 0)),
        'who' => $customer ? (string) ($customer['name'] ?? $customer['label'] ?? '') : '',
        'invoice' => null,
        'receipt' => null,
        'receipts' => array(),
        'rest' => 0,
        'tax_exempt' => $tax_exempt,
        'warnings' => pg_local_order_rights_warnings($contact_id, $buyer_id, $site_lines),
        'retry_invoice' => false,
    );

    // Without the ERP no receipt says what was taken, so the site log does.
    if (!$erp && ($cash !== null) && ($cash !== (int) $totals['gross'])) {
        log_activity(pg_log_lang(array('string' => 'counter sale (#{var:1}): {var:2} was taken in cash for {var:3} (cash rounding)', 'vars' => array($order_number, local_sale_money_text($cash), local_sale_money_text((int) $totals['gross'])))), (string) ($user['username'] ?? ''));
    }

    if (!$erp) {
        return local_sale_ok('', array('result' => $result, 'level' => empty($result['warnings']) ? 'success' : 'warning'));
    }

    // The receipts of this sale are written while the buyer stands at the till.
    pg_order_paid_mail_at_till($order_id, true);

    // 7. The invoice, for every counter sale.
    $made = erp_invoice_from_order($order_id, array('created_by' => (int) $user['id']));

    if (empty($made['success'])) {
        $result['warnings'][] = lang(array('string' => 'The sale is complete, but the invoice was not issued: {var:1}', 'vars' => array((string) $made['error'])));
        // The money is recorded against the invoice, so none was recorded.
        $unrecorded = pg_local_order_payment_unrecorded_warning($pay_method, local_sale_can_cash($user), (int) $totals['gross']);
        if ($unrecorded !== '') {
            $result['warnings'][] = $unrecorded;
        }
        $result['retry_invoice'] = true;
        pg_order_paid_mail_at_till($order_id, false);
        return local_sale_ok('', array('result' => $result, 'level' => 'warning'));
    }

    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $made['invoice_id'] . "' LIMIT 1");
    $result['invoice'] = array(
        'id' => (int) $made['invoice_id'],
        'number' => (string) $made['full_number'],
        'type' => $account_open ? local_sale_doc_type_label(is_array($invoice) ? (int) $invoice['account_id'] : 0) : '',
    );

    // What the e-document still needs is the ERP manager's to put right; a
    // cashier without the ERP right is not shown a card they cannot open.
    if (is_array($invoice) && $account_open && local_sale_can_erp($user) && function_exists('erp_edoc_invoice_party_missing')) {
        $missing = erp_edoc_invoice_party_missing($invoice);
        if (!empty($missing['fields'])) {
            $result['warnings'][] = lang(array('string' => 'The invoice was issued, but it cannot go out as an e-document until the account has: {var:1}.', 'vars' => array(implode(', ', $missing['fields']))));
        }
    }

    // 8. The money, when it was taken now and this operator may record it.
    // A split payment is one receipt per part, each closing its share of the
    // invoice; what the parts leave stays open on the account. A payment that
    // has its receipt gets no second one.
    if (is_array($invoice) && erp_order_payment_has_receipt($order_id)) {
        $invoice = null;
    }

    if (($pay_method === 'split') && is_array($invoice) && is_array($split) && ((int) $invoice['grand_total'] > 0)) {
        $paid = 0;

        foreach ($split['parts'] as $number => $part) {
            $till = db_item("SELECT id, name FROM erp_cash_accounts WHERE id = '" . (int) $part['till'] . "' AND is_active = 1 LIMIT 1");
            // The cash part is rounded by itself; it closes its exact amount.
            $taken = ((string) $part['method'] === 'cash') ? pg_cash_rounding($part['amount'], (string) $invoice['currency']) : (int) $part['amount'];
            $posted = is_array($till) ? erp_post_receipt(array(
                'direction' => 'collection',
                'account_id' => (int) $invoice['account_id'],
                'cash_account_id' => (int) $till['id'],
                'amount' => $taken,
                'rounded_from' => (int) $part['amount'],
                'doc_date' => date('Y-m-d'),
                'currency' => (string) $invoice['currency'],
                'payment_method' => (string) $part['method'],
                'description' => lang(array('string' => 'Counter sale #{var:1}, part {var:2}', 'vars' => array($order_number, $number + 1))),
                'invoice_id' => (int) $invoice['id'],
                'created_by' => (int) $user['id'],
            )) : array('success' => false, 'error' => lang('Choose a till or bank account for each part.'));

            if (empty($posted['success'])) {
                $result['warnings'][] = lang(array('string' => 'Part {var:1} of the payment was not recorded: {var:2}', 'vars' => array($number + 1, (string) $posted['error'])));
                continue;
            }

            $paid += (int) $part['amount'];
            $result['receipts'][] = array(
                'id' => (int) $posted['cash_id'],
                'till' => (string) $till['name'],
                'method' => (string) $part['method'],
                'amount' => $taken,
                'cash_rounding' => (int) $part['amount'] - $taken,
            );
        }

        $result['rest'] = max(0, (int) $invoice['grand_total'] - $paid);
    } elseif (($pay_method !== 'later') && ($pay_method !== 'split') && is_array($invoice) && ((int) $invoice['grand_total'] > 0)) {
        if (!local_sale_can_cash($user)) {
            $result['warnings'][] = lang('The payment was taken but not recorded: that needs the ERP cash right. The invoice stays open until the ERP manager records it.');
        } else {
            $till = ($pay_till > 0) ? db_item("SELECT id, name FROM erp_cash_accounts WHERE id = '" . $pay_till . "' AND is_active = 1 LIMIT 1") : null;

            if (!is_array($till)) {
                $result['warnings'][] = lang('The payment was not recorded: choose a till or bank account. The invoice stays open.');
            } else {
                $posted = erp_post_receipt(array(
                    'direction' => 'collection',
                    'account_id' => (int) $invoice['account_id'],
                    'cash_account_id' => (int) $till['id'],
                    'amount' => ($pay_method === 'cash') ? pg_cash_rounding($invoice['grand_total'], (string) $invoice['currency']) : (int) $invoice['grand_total'],
                    'doc_date' => date('Y-m-d'),
                    'currency' => (string) $invoice['currency'],
                    'payment_method' => $pay_method,
                    'description' => lang(array('string' => 'Counter sale #{var:1}', 'vars' => array($order_number))),
                    'invoice_id' => (int) $invoice['id'],
                    'created_by' => (int) $user['id'],
                ));

                if (empty($posted['success'])) {
                    $result['warnings'][] = lang(array('string' => 'The payment was not recorded: {var:1}', 'vars' => array((string) $posted['error'])));
                } else {
                    $result['till_name'] = (string) $till['name'];
                    $result['receipt'] = array('id' => (int) $posted['cash_id'], 'till' => (string) $till['name']);
                }
            }
        }
    }

    pg_order_paid_mail_at_till($order_id, false);

    return local_sale_ok('', array('result' => $result, 'level' => empty($result['warnings']) ? 'success' : 'warning'));
}
