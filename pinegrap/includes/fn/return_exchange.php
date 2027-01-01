<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a buyer wants for a returned line: their money back, or another
 * variant of the same product ("Another size or colour").
 * order_return_items.exchange_product_id keeps the wished product, 0 is
 * money back. The wish binds nobody: it changes nothing in the order, its
 * invoice, points or stock, and reserves nothing.
 *
 * The variants of a product are the products of its variant set, the
 * products group of display type "select" with the lowest id
 * (pg_pb_variant_group_id()). Only what can be bought now is offered, and
 * pg_return_exchange_check() asks the same again of what was sent.
 *
 * Read by the return screens alone: includes/fn/returns.php and its callers
 * load this file where they need it.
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
 * Whether the database keeps the wish of a returned line.
 *
 * @return bool
 */
function pg_return_exchange_ready()
{
    return pg_schema_has('order_return_items', 'exchange_product_id');
}

/**
 * Whether the lines of an order can be exchanged: a wish asked for on its
 * return, an exchange order made from it. A marketplace runs the exchanges of
 * its own orders, and no exchange order is made for a counter sale. Every
 * form, call and card asks this and has no condition of its own.
 *
 * @param int $order_id
 * @return bool
 */
function pg_return_exchange_open($order_id)
{
    static $open = array();

    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_return_exchange_ready()) {
        return false;
    }

    if (!isset($open[$order_id])) {
        $closed = array();

        if (pg_schema_has('orders', 'type')) {
            $closed[] = "EXISTS (SELECT 1 FROM orders WHERE (id = '" . $order_id . "') AND (type IN ('local', 'marketplace')))";
        }

        if (pg_schema_has('marketplace_order_map', 'order_id')) {
            $closed[] = "EXISTS (SELECT 1 FROM marketplace_order_map WHERE order_id = '" . $order_id . "')";
        }

        $open[$order_id] = !$closed || !db_value("SELECT (" . implode(' OR ', $closed) . ")");
    }

    return $open[$order_id];
}

/**
 * The products of the variant sets some products belong to, in two queries
 * however many are asked about.
 *
 * @param int[] $product_ids
 * @return array product id => the set's rows by product id, the product's
 *               own among them; a product in no set, or alone in it, is left
 *               out
 */
function pg_return_exchange_sets(array $product_ids)
{
    $ids = array_unique(array_filter(array_map('intval', $product_ids)));
    $sets = array();

    if (!$ids) {
        return $sets;
    }

    foreach ((array) db_items(
        "SELECT
            own.product AS own_id,
            products.id,
            products.name,
            products.short_description,
            products.price,
            products.enabled,
            products.selection_type,
            products.gift_card,
            products.recurring,
            products.inventory,
            products.backorder,
            " . (pg_catalog_bin_ready() ? "products.recycled" : "0 AS recycled") . ",
            " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity"
            . pg_preorder_select_sql('products', pg_product_preorder_ready()) . "
        FROM (
            SELECT products_groups_xref.product, MIN(product_groups.id) AS set_id
            FROM products_groups_xref
            INNER JOIN product_groups ON (product_groups.id = products_groups_xref.product_group) AND (product_groups.display_type = 'select')
            WHERE products_groups_xref.product IN (" . implode(',', $ids) . ")
            GROUP BY products_groups_xref.product
        ) AS own
        INNER JOIN products_groups_xref AS variant ON variant.product_group = own.set_id
        INNER JOIN products ON products.id = variant.product
        ORDER BY own.product, variant.sort_order, products.id") as $row) {
        $sets[(int) $row['own_id']][(int) $row['id']] = $row;
    }

    return array_filter($sets, function ($rows) { return count($rows) > 1; });
}

/**
 * Whether a variant can be bought now, by the rules of the shop's own pages.
 *
 * @param array $row a row of pg_return_exchange_sets()
 * @return bool
 */
function pg_return_exchange_buyable(array $row)
{
    if (empty($row['enabled']) || !empty($row['recycled']) || ((string) $row['selection_type'] === 'donation') || !empty($row['gift_card'])) {
        return false;
    }

    return (pg_return_exchange_left($row) !== 0) && !pg_preorder_full($row, pg_preorder_today());
}

/**
 * Whether a variant can take the place of the returned product: it can be
 * bought now, and it is no subscription in place of goods sold once, whose
 * price is for goods that come again and whose exchange starts none.
 *
 * @param array $own the returned product's row of pg_return_exchange_sets()
 * @param array $row the variant's
 * @return bool
 */
function pg_return_exchange_offered(array $own, array $row)
{
    return pg_return_exchange_buyable($row) && (empty($row['recurring']) || !empty($own['recurring']));
}

/**
 * How many of a variant can be sent, or null when its stock does not limit
 * it. Pure.
 *
 * @param array $row inventory, inventory_quantity, backorder
 * @return int|null
 */
function pg_return_exchange_left(array $row)
{
    return (!empty($row['inventory']) && empty($row['backorder'])) ? max(0, (int) $row['inventory_quantity']) : null;
}

/**
 * What the variants are called: their options ("Size: L, Colour: Red"), or
 * the product's title for one without options. Two of one name carry their
 * product codes.
 *
 * @param array $rows product id => name, short_description
 * @return array product id => plain text
 */
function pg_return_exchange_labels(array $rows)
{
    $options = pg_product_several_rows(array_keys($rows));
    $labels = array();

    foreach ($rows as $id => $row) {
        // Translated before they are joined: "Color: Green" is no stored text.
        $label = implode(', ', pg_product_option_texts(array_map(function ($option) {
            return array(
                'label'        => (string) pg_tr_data_text(pg_product_attribute_title($option['label'], $option['name']), 'text', 'option'),
                'option_label' => (string) pg_tr_data_text((string) $option['option_label'], 'text', 'option'),
            ) + $option;
        }, $options[$id] ?? array())));

        if ($label === '') {
            $label = trim((string) pg_tr_data_text((string) $row['short_description']));
        }

        $labels[$id] = ($label !== '') ? $label : (string) $row['name'];
    }

    $times = array_count_values($labels);

    foreach ($labels as $id => $label) {
        if (($times[$label] > 1) && ((string) $rows[$id]['name'] !== $label)) {
            $labels[$id] = $label . ' (' . $rows[$id]['name'] . ')';
        }
    }

    return $labels;
}

/**
 * The prices the ERP account of an order's customer has agreed, by the rules
 * of pg_erp_member_prices(): that one asks who is signed in, while a return
 * is also read by staff and by the API. The account is the one the order
 * names, else the contact's of an order placed by a member; a guest bought at
 * the shop's prices.
 *
 * @param array $rows     product id => price, selection_type, gift_card
 * @param int   $order_id
 * @return array product id => price, list, terms; only the products the
 *               terms make cheaper than the list price
 */
function pg_return_exchange_agreed(array $rows, $order_id)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !defined('ERP_STOREFRONT_ACCOUNT_PRICES') || !ERP_STOREFRONT_ACCOUNT_PRICES) {
        return array();
    }

    $order = (array) db_item("SELECT erp_account_id, user_id, contact_id, order_date FROM orders WHERE id = '" . (int) $order_id . "'");
    $account_id = (int) ($order['erp_account_id'] ?? 0);

    if (($account_id <= 0) && ((int) ($order['user_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

        $account_id = pg_contact_account_of_order($order)['id'];
    }

    $account = ($account_id > 0) ? db_item("SELECT id, kind, status FROM erp_accounts WHERE id = '" . $account_id . "'") : null;

    if (!is_array($account) || ((string) $account['status'] !== 'active') || !in_array((string) $account['kind'], array('customer', 'both'), true)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    if (!erp_price_lists_ready()) {
        return array();
    }

    $agreed = array();

    foreach ($rows as $id => $row) {
        // A gift card is sold at its face value and a donation names its own.
        if (((int) $row['price'] <= 0) || !empty($row['gift_card']) || ((string) $row['selection_type'] === 'donation')) {
            continue;
        }

        $terms = erp_account_price_terms((int) $account['id'], (int) $id);
        $pick = erp_storefront_price((int) $row['price'], $terms);

        if ($pick['source'] === 'account') {
            $agreed[$id] = array('price' => (int) $pick['price'], 'list' => (int) $row['price'], 'terms' => $terms);
        }
    }

    return $agreed;
}

/**
 * The offers on each product for an order's customer: everybody's, or where
 * an offer of today names a contact group they are in, the ones they see
 * signed in. Staff, the API and the buyer's own page ask alike, so neither the
 * account nor the cart of whoever is at the screen counts. A guest is in no
 * group.
 *
 * @param int $order_id
 * @return array pg_market_visitor_offers()
 */
function pg_return_exchange_offers($order_id)
{
    $today = date('Y-m-d');
    $buyer = pg_schema_has('offer_conditions') ? db_item(
        "SELECT user.user_id AS id, user.user_contact AS contact_id
        FROM orders
        INNER JOIN user ON user.user_id = orders.user_id
        INNER JOIN contacts_contact_groups_xref AS in_group ON in_group.contact_id = user.user_contact
        INNER JOIN offer_conditions ON (offer_conditions.type = 'contact group') AND (offer_conditions.int_value = in_group.contact_group_id)
        INNER JOIN offers ON offers.id = offer_conditions.offer_id
        WHERE (orders.id = '" . (int) $order_id . "') AND (orders.user_id > 0) AND (user.user_contact > 0)
            AND (offers.status = 'enabled') AND (offers.start_date <= '" . $today . "') AND (offers.end_date >= '" . $today . "')
        LIMIT 1") : null;

    if (!is_array($buyer) || !$buyer) {
        return pg_market_visitor_offers(false);
    }

    // The offers read last are kept for the page: its visitor gets theirs back.
    $shown = pg_market_visitor_offers(true);
    $before = pg_buyer();
    $cart = $_SESSION['ecommerce'] ?? null;
    unset($_SESSION['ecommerce']);
    pg_buyer($buyer);

    try {
        get_discounted_product_prices(true);

        return pg_market_visitor_offers(true);
    } finally {
        pg_buyer($before['named'] ? $before : false);
        pg_market_visitor_offers(true, $shown);

        if ($cart !== null) {
            $_SESSION['ecommerce'] = $cart;
        }
    }
}

/**
 * What one piece of each product costs today on the order's terms: the
 * market's price and currency, the offers its customer gets
 * (pg_return_exchange_offers()), and the price the order's customer has agreed
 * (pg_return_exchange_agreed()).
 *
 * @param array $rows     product id => price, selection_type, gift_card
 * @param int   $order_id
 * @return array product id => minor units of the order's currency; empty
 *               when the order's currency has no price to work out
 */
function pg_return_exchange_prices(array $rows, $order_id)
{
    $state = pg_market_cart((int) $order_id);

    if (($state === null) && (pg_market_cart_codes((int) $order_id) !== '')) {
        return array();
    }

    $fixed = ($state !== null) ? pg_market_fixed_prices($state['market_id'], array_keys($rows)) : array();
    $offers = pg_return_exchange_offers($order_id);
    $agreed = pg_return_exchange_agreed($rows, $order_id);
    $prices = array();

    foreach ($rows as $id => $row) {
        $prices[$id] = (int) pg_market_product_price_for($state, $row['price'], $fixed[$id] ?? null, $offers[$id] ?? array(), $agreed[$id] ?? null)['price'];
    }

    return $prices;
}

/**
 * A price difference in words: "+ $5.00", "− $5.00", '' for none or one
 * that is not known.
 *
 * @param int|null $difference minor units of the order's currency
 * @param array    $order      charged_currency
 * @return string plain text
 */
function pg_return_exchange_difference_text($difference, $order)
{
    if (empty($difference)) {
        return '';
    }

    return (($difference > 0) ? '+ ' : '− ') . pg_order_money($order, abs((int) $difference));
}

/**
 * Lines with what each can be exchanged for: exchanges, a list of product_id,
 * label, difference (minor units of the order's currency for one piece, null
 * when not known) and difference_text. Only a line that can still be
 * returned and has a variant to offer gets it; every other line, and every
 * line of an order pg_return_exchange_open() refuses, stays as it was.
 *
 * @param array $lines    each product_id, returnable, gift_card
 * @param int   $order_id
 * @return array the same lines
 */
function pg_return_exchange_lines(array $lines, $order_id)
{
    $products = array();

    foreach ($lines as $key => $line) {
        if (((int) $line['returnable'] > 0) && empty($line['gift_card']) && ((int) $line['product_id'] > 0)) {
            $products[$key] = (int) $line['product_id'];
        }
    }

    $sets = ($products && pg_return_exchange_open($order_id)) ? pg_return_exchange_sets($products) : array();
    $offered = array();
    $rows = array();

    foreach ($sets as $own_id => $set) {
        foreach ($set as $id => $row) {
            if (($id !== $own_id) && pg_return_exchange_offered($set[$own_id] ?? array(), $row)) {
                $offered[$own_id][$id] = $id;
                $rows[$id] = $row;
            }
        }

        if (isset($offered[$own_id], $set[$own_id])) {
            $rows[$own_id] = $set[$own_id];
        }
    }

    if (!$offered) {
        return $lines;
    }

    $order = array('charged_currency' => (string) db_value("SELECT charged_currency FROM orders WHERE id = '" . (int) $order_id . "'"));
    $labels = pg_return_exchange_labels($rows);
    $prices = pg_return_exchange_prices($rows, $order_id);

    foreach ($products as $key => $own_id) {
        foreach ($offered[$own_id] ?? array() as $id) {
            $difference = isset($prices[$id], $prices[$own_id]) ? $prices[$id] - $prices[$own_id] : null;
            $lines[$key]['exchanges'][] = array(
                'product_id'      => $id,
                'label'           => $labels[$id],
                'difference'      => $difference,
                'difference_text' => pg_return_exchange_difference_text($difference, $order),
            );
        }
    }

    return $lines;
}

/**
 * The wishes a form or a call sent, as one list. Pure.
 *
 * @param mixed $choices order item id => '1' for another variant; null when
 *                       the products alone say it
 * @param mixed $wanted  order item id => product id
 * @return array order item id => product id; 0 for money back, -1 for
 *               another variant that was not named
 */
function pg_return_exchange_list($choices, $wanted)
{
    $list = array();
    $wanted = is_array($wanted) ? $wanted : array();

    foreach (($choices === null) ? $wanted : (is_array($choices) ? $choices : array()) as $id => $choice) {
        $product = $wanted[$id] ?? 0;
        $product = (is_scalar($product) && (preg_match('/^[1-9]\d{0,9}$/D', (string) $product) === 1)) ? (int) $product : 0;

        if ((int) $id > 0) {
            $list[(int) $id] = ($choices === null) ? $product
                : ((is_scalar($choice) && ((string) $choice === '1')) ? ($product ?: -1) : 0);
        }
    }

    return $list;
}

/**
 * The wishes posted by the panel's request form, whose fields are named
 * exchange_<line> and exchange_to_<line>. Pure.
 *
 * @param array $lines  each id
 * @param mixed $posted the posted fields
 * @return array pg_return_exchange_list()'s
 */
function pg_return_exchange_posted(array $lines, $posted)
{
    $choices = array();
    $wanted = array();

    foreach ($lines as $line) {
        $id = (int) $line['id'];
        $choices[$id] = $posted['exchange_' . $id] ?? '';
        $wanted[$id] = $posted['exchange_to_' . $id] ?? '';
    }

    return pg_return_exchange_list($choices, $wanted);
}

/**
 * The wish a refused panel form sent, from its liveform.
 *
 * @param array    $line     id
 * @param liveform $liveform
 * @return int a product id, 0 or -1 (pg_return_exchange_list())
 */
function pg_return_exchange_kept(array $line, $liveform)
{
    $id = (int) $line['id'];

    return $liveform->field_in_session('exchange_' . $id)
        ? pg_return_exchange_list(array($id => $liveform->get_field_value('exchange_' . $id)), array($id => $liveform->get_field_value('exchange_to_' . $id)))[$id]
        : 0;
}

/**
 * pg_return_pieces_check()'s answer with the wish of each line, checked: a
 * variant of the line's own product that can be bought now, as many as come
 * back. The variants are read only when a wish was sent.
 *
 * @param array $checked  ok, error, lines (order item id => quantity), pieces
 * @param array $lines    order item id => name, product_id, gift_card
 * @param mixed $sent     order item id => product id, as
 *                        pg_return_exchange_list() gives it
 * @param int   $order_id
 * @return array $checked with exchange (order item id => product id)
 */
function pg_return_exchange_check(array $checked, array $lines, $sent, $order_id)
{
    $checked['exchange'] = array();
    $wishes = $checked['ok'] ? array_intersect_key(array_filter(is_array($sent) ? $sent : array()), $lines) : array();

    if (!$wishes) {
        return $checked;
    }

    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'lines' => array(), 'pieces' => array(), 'exchange' => array());
    };

    if (!pg_return_exchange_open($order_id)) {
        return $refuse(lang('The lines of this order cannot be exchanged here: choose "Money back".'));
    }

    $sets = pg_return_exchange_sets(array_column(array_intersect_key($lines, $wishes), 'product_id'));
    $asked = array();

    foreach ($wishes as $id => $wish) {
        $name = (string) $lines[$id]['name'];
        $own_id = (int) $lines[$id]['product_id'];
        $quantity = (int) ($checked['lines'][$id] ?? 0);

        if ($wish < 0) {
            return $refuse(lang(array('string' => '{var:1}: choose which size or colour you want instead.', 'vars' => array($name))));
        }

        if ($quantity < 1) {
            return $refuse(lang(array('string' => '{var:1}: enter how many you return, or choose "Money back".', 'vars' => array($name))));
        }

        $row = $sets[$own_id][$wish] ?? null;

        if (($row === null) || ($wish === $own_id) || !empty($lines[$id]['gift_card']) || !pg_return_exchange_offered($sets[$own_id][$own_id] ?? array(), $row)) {
            return $refuse(lang(array('string' => '{var:1}: the size or colour you chose cannot be bought now. Choose another one or "Money back".', 'vars' => array($name))));
        }

        // Two lines may wish for the same variant.
        $asked[$wish] = ($asked[$wish] ?? 0) + $quantity;
        $left = pg_return_exchange_left($row);

        if (($left !== null) && ($asked[$wish] > $left)) {
            return $refuse(lang(array('string' => '{var:1}: only {var:2} of the size or colour you chose are left. Choose another one or "Money back".', 'vars' => array($name, $left))));
        }

        if (pg_preorder_wanted_refusal($wish, $asked[$wish]) !== '') {
            return $refuse(lang(array('string' => '{var:1}: the size or colour you chose cannot be bought now. Choose another one or "Money back".', 'vars' => array($name))));
        }

        $checked['exchange'][$id] = $wish;
    }

    return $checked;
}

/**
 * Whether a request wishes for something else than one recorded a moment
 * ago: that is another request, not the same one sent twice. Pure.
 *
 * @param array $items the recorded lines: order_item_id, exchange_product_id
 * @param mixed $sent  order item id => product id, as sent
 * @return bool
 */
function pg_return_exchange_differ($items, $sent)
{
    foreach ((array) $items as $item) {
        if ((int) ($item['exchange_product_id'] ?? 0) !== (int) ($sent[(int) $item['order_item_id']] ?? 0)) {
            return true;
        }
    }

    return false;
}

/**
 * What the wished products are called on a return's screens and mails. One
 * that was deleted since is said to be gone.
 *
 * @param int[] $product_ids
 * @return array product id => plain text
 */
function pg_return_exchange_names(array $product_ids)
{
    $ids = array_unique(array_filter(array_map('intval', $product_ids)));
    $rows = array();

    foreach ($ids ? (array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $rows[(int) $row['id']] = $row;
    }

    $names = $rows ? pg_return_exchange_labels($rows) : array();

    foreach ($ids as $id) {
        $names[$id] = $names[$id] ?? lang('a product that was deleted');
    }

    return $names;
}

/**
 * The classes of the choice on the site; the panel's are its own.
 *
 * @return array{row:string, input:string, label:string, select:string}
 */
function pg_return_exchange_site_classes()
{
    return array(
        'row'    => 'form-check mt-1',
        'input'  => 'form-check-input',
        'label'  => 'form-check-label small',
        'select' => 'form-select form-select-sm mt-1',
    );
}

/**
 * The choice under a line's quantity box: "Money back", chosen first, or
 * "Another size or colour" with a select of what is offered. '' for a line
 * with nothing to offer. The select waits hidden until its row is chosen, by
 * a rule the first choice of a form brings along; a browser that does not
 * know :has() drops the rule and shows it at once.
 *
 * @param array    $line  id, name, exchanges (pg_return_exchange_lines())
 * @param int|null $sent  what a refused form sent: a product id, 0, -1
 * @param bool     $panel the panel's markup and flat field names
 * @param bool     $rule  whether the rule goes with it: once a form
 * @return string HTML
 */
function pg_return_exchange_form_html(array $line, $sent = null, $panel = false, $rule = true)
{
    if (empty($line['exchanges'])) {
        return '';
    }

    $id = (int) $line['id'];
    $sent = (int) $sent;
    $field = $panel ? 'exchange_' . $id : 'pg-ov-return-exchange-' . $id;
    $names = $panel ? array('exchange_' . $id, 'exchange_to_' . $id) : array('exchange[' . $id . ']', 'exchange_to[' . $id . ']');
    $class = $panel ? array('row' => 'form-field mt-2', 'input' => 'radio', 'label' => 'small', 'select' => 'form-control form-control-sm mt-2') : pg_return_exchange_site_classes();
    $options = '<option value="">' . h(lang('Choose a size or colour')) . '</option>';

    foreach ($line['exchanges'] as $offer) {
        $options .= '<option value="' . (int) $offer['product_id'] . '"' . (((int) $offer['product_id'] === $sent) ? ' selected' : '') . '>'
            . h($offer['label'] . (($offer['difference_text'] !== '') ? ' (' . $offer['difference_text'] . ')' : '')) . '</option>';
    }

    $html = '';

    foreach (array(0 => lang('Money back'), 1 => lang('Another size or colour')) as $value => $label) {
        $html .= '<div class="' . $class['row'] . '"><input type="radio" class="' . $class['input'] . '" id="' . $field . '-' . $value . '" name="' . $names[0] . '" value="' . $value . '"'
            . ((($sent !== 0) === ($value === 1)) ? ' checked' : '') . '> <label class="' . $class['label'] . '" for="' . $field . '-' . $value . '">' . h($label) . '</label></div>';
    }

    return ($rule ? '<style>.pg-return-exchange:not(:has([value="1"]:checked)) select{display:none}</style>' : '')
        . '<div class="pg-return-exchange text-start mt-2" role="radiogroup" aria-label="' . h(lang(array('string' => 'What you want for: {var:1}', 'vars' => array((string) $line['name'])))) . '">'
        . $html . '<select class="' . $class['select'] . '" name="' . $names[1] . '" aria-label="' . h(lang(array('string' => 'The size or colour you want instead of: {var:1}', 'vars' => array((string) $line['name'])))) . '">' . $options . '</select></div>';
}
