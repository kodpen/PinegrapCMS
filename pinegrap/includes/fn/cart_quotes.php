<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cart quotes: a list of products and quantities staff prepare for a
 * customer and send as a link (cart_quote.php). The link puts the lines into
 * the visitor's cart at the catalogue's prices of that moment: no price is
 * kept with a quote, so the cart, the offers and the checkout price it as
 * any other cart.
 *
 * The link's token is the credential, kept only as its SHA-256
 * (cart_quotes.token_hash) with its first characters (token_hint) for the
 * panel, as the approval links of the Workspace keep theirs. Opening the
 * link changes nothing (a mail scanner or a preview spends nothing); the
 * visitor's POST fills the cart. A quote is open until valid_until passes,
 * staff cancel it or the order it went into completes (status ordered,
 * order_id that order). The link shows products and quantities only, never
 * whom the quote was made for.
 *
 * The cart quote screens and the external API (includes/api/resources/
 * cart_quotes.php) meet one set of refusals: pg_cart_quote_create_check() and
 * pg_cart_quote_open_check(), which the writers call first. Each change is
 * announced as a cart_quote.* webhook event (pg_cart_quote_announce()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

/** The most lines one cart quote holds. */
define('PG_CART_QUOTE_MAX_LINES', 100);

/** The largest quantity of one line. */
define('PG_CART_QUOTE_MAX_QUANTITY', 100000);

/**
 * Are the tables there (2026.11.0, 11.0.124)?
 *
 * @return bool
 */
function pg_cart_quotes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('cart_quotes', 'token_hash') && pg_schema_has('cart_quote_items', 'quantity');
    }

    return $ready;
}

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * The statuses a quote is stored with.
 *
 * @return string[]
 */
function pg_cart_quote_statuses()
{
    return array('open', 'ordered', 'expired', 'cancelled');
}

/**
 * Is this the shape of a link's token (pg_short_link_new_token(): 43
 * characters of base64url)? Pure.
 *
 * @param mixed $token
 * @return bool
 */
function pg_cart_quote_token_shape($token)
{
    return is_string($token) && (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) === 1);
}

/**
 * What is kept of a token: its SHA-256 and its first six characters. Pure.
 *
 * @param string $token
 * @return array hash, hint
 */
function pg_cart_quote_token_parts($token)
{
    return array('hash' => hash('sha256', (string) $token), 'hint' => substr((string) $token, 0, 6));
}

/**
 * Where a quote stands now: its stored status, except that an open quote
 * past valid_until is expired (0 never expires). Pure.
 *
 * @param array $quote cart_quotes row
 * @param int   $now
 * @return string open | ordered | expired | cancelled
 */
function pg_cart_quote_state(array $quote, $now)
{
    $status = (string) ($quote['status'] ?? '');

    if (!in_array($status, pg_cart_quote_statuses(), true)) {
        return 'cancelled';
    }

    $until = (int) ($quote['valid_until'] ?? 0);

    if (($status === 'open') && ($until > 0) && ($until < (int) $now)) {
        return 'expired';
    }

    return $status;
}

/**
 * Is this a quantity one line may hold: a whole number from 1 to
 * PG_CART_QUOTE_MAX_QUANTITY, given as an int or a string of digits. Pure.
 *
 * @param mixed $quantity
 * @return bool
 */
function pg_cart_quote_quantity_valid($quantity)
{
    if (!is_int($quantity) && !(is_string($quantity) && preg_match('/^\d{1,9}$/', $quantity))) {
        return false;
    }

    return ((int) $quantity >= 1) && ((int) $quantity <= PG_CART_QUOTE_MAX_QUANTITY);
}

/**
 * The lines a form or the API sends, made fit to keep: a product id and a
 * whole quantity from 1 to PG_CART_QUOTE_MAX_QUANTITY, each product once
 * (quantities of a repeated product added up; a sum past the largest
 * quantity is refused like a single quantity past it, never cut down), at
 * most PG_CART_QUOTE_MAX_LINES lines. Pure.
 *
 * @param mixed $given list of [product_id, quantity]
 * @return array lines (list of product_id, quantity), problem: '' | empty | quantity | many
 */
function pg_cart_quote_lines_clean($given)
{
    $lines = array();

    foreach (is_array($given) ? $given : array() as $row) {
        if (!is_array($row)) {
            return array('lines' => array(), 'problem' => 'quantity');
        }

        $product = $row['product_id'] ?? '';
        $quantity = $row['quantity'] ?? '';

        if ((!is_int($product) && !(is_string($product) && preg_match('/^\d+$/', $product))) || ((int) $product <= 0)) {
            return array('lines' => array(), 'problem' => 'quantity');
        }

        if (!pg_cart_quote_quantity_valid($quantity)) {
            return array('lines' => array(), 'problem' => 'quantity');
        }

        $product = (int) $product;
        $sum = (isset($lines[$product]) ? $lines[$product] : 0) + (int) $quantity;

        if ($sum > PG_CART_QUOTE_MAX_QUANTITY) {
            return array('lines' => array(), 'problem' => 'quantity');
        }

        $lines[$product] = $sum;
    }

    if (!$lines) {
        return array('lines' => array(), 'problem' => 'empty');
    }

    if (count($lines) > PG_CART_QUOTE_MAX_LINES) {
        return array('lines' => array(), 'problem' => 'many');
    }

    $out = array();

    foreach ($lines as $product => $quantity) {
        $out[] = array('product_id' => $product, 'quantity' => $quantity);
    }

    return array('lines' => $out, 'problem' => '');
}

/**
 * What the link puts into the cart: each line of the quote held against its
 * product as the catalogue has it now. A product that is gone or disabled,
 * a donation (its amount is the visitor's to give) and a product out of
 * stock without backorder are left out; a quantity is brought within the
 * product's minimum and maximum, a gift card's within the cards one line
 * issues (pg_order_gift_card_count()), a limited pre-order's within what is
 * left of it and, without backorder, within the stock. Pure.
 *
 * @param array $lines    list of product_id, quantity (cart_quote_items)
 * @param array $products product id => products row (enabled, selection_type,
 *                        gift_card, inventory, inventory_quantity, backorder,
 *                        minimum_quantity, maximum_quantity, set_most,
 *                        preorder_most)
 * @return array add (list of product_id, quantity), skipped (list of
 *               product_id, reason: missing | unavailable | date | stock),
 *               cut (product id => the quantity asked for, of a line added
 *               with fewer)
 */
function pg_cart_quote_plan(array $lines, array $products)
{
    $add = array();
    $skipped = array();
    $cut = array();

    foreach ($lines as $line) {
        $id = (int) ($line['product_id'] ?? 0);
        $quantity = max(1, (int) ($line['quantity'] ?? 1));
        $asked = $quantity;
        $product = isset($products[$id]) ? $products[$id] : null;

        if (!is_array($product)) {
            $skipped[] = array('product_id' => $id, 'reason' => 'missing');
            continue;
        }

        if (((string) ($product['enabled'] ?? '0') !== '1') || ((string) ($product['selection_type'] ?? '') === 'donation')) {
            $skipped[] = array('product_id' => $id, 'reason' => 'unavailable');
            continue;
        }

        // A ticket of an event is sold with its date alone.
        if (!empty($product['needs_date'])) {
            $skipped[] = array('product_id' => $id, 'reason' => 'date');
            continue;
        }

        $minimum = (int) ($product['minimum_quantity'] ?? 0);
        $maximum = (int) ($product['maximum_quantity'] ?? 0);

        if ($minimum > 0) {
            $quantity = max($quantity, $minimum);
        }

        if ($maximum > 0) {
            $quantity = min($quantity, $maximum);
        }

        // add_order_item() refuses a gift card line over the cards one line
        // issues, which would lose the whole line in the cart.
        if ((string) ($product['gift_card'] ?? '0') === '1') {
            $quantity = min($quantity, pg_order_gift_card_count($quantity));
        }

        // The same for the pieces one line has product forms for.
        if (!pg_product_form_line_quantity_allowed($product['form'] ?? 0, $product['form_quantity_type'] ?? '', $quantity)) {
            $quantity = pg_product_form_pieces($product['form_quantity_type'], $quantity, 0);
        }

        // And for the pieces of a part of a set, none when one set has more.
        if (isset($product['set_most'])) {
            $quantity = min($quantity, (int) $product['set_most']);
        }

        if ($quantity < 1) {
            $skipped[] = array('product_id' => $id, 'reason' => 'unavailable');
            continue;
        }

        if (((int) ($product['inventory'] ?? 0) === 1) && ((int) ($product['backorder'] ?? 0) !== 1)) {
            $stock = (int) ($product['inventory_quantity'] ?? 0);

            if (($stock <= 0) || ($stock < $minimum)) {
                $skipped[] = array('product_id' => $id, 'reason' => 'stock');
                continue;
            }

            $quantity = min($quantity, $stock);
        }

        // The cart cuts a limited pre-order to the pieces left of it.
        if (isset($product['preorder_most'])) {
            $left = (int) $product['preorder_most'];

            if (($left <= 0) || ($left < $minimum)) {
                $skipped[] = array('product_id' => $id, 'reason' => 'stock');
                continue;
            }

            $quantity = min($quantity, $left);
        }

        $add[] = array('product_id' => $id, 'quantity' => $quantity);

        if ($quantity < $asked) {
            $cut[$id] = $asked;
        }
    }

    return array('add' => $add, 'skipped' => $skipped, 'cut' => $cut);
}

/**
 * What the link's page says of the products a plan left out because they are
 * tickets of an event: a paragraph each, with the link to the event's page.
 *
 * @param array $skipped pg_cart_quote_plan()['skipped']
 * @return string HTML, '' for none
 */
function pg_cart_quote_dates_html(array $skipped)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    $html = '';

    foreach ($skipped as $line) {
        if ($line['reason'] === 'date') {
            $html .= '<p>' . pg_event_ticket_only_html(pg_event_ticket_only_refusal($line['product_id'])) . '</p>';
        }
    }

    return $html;
}

/**
 * A product's name as the store shows it, else its product ID. Pure.
 *
 * @param array $product products row (name, short_description)
 * @return string
 */
function pg_cart_quote_product_name(array $product)
{
    $name = trim((string) ($product['short_description'] ?? ''));

    return ($name !== '') ? $name : (string) ($product['name'] ?? '');
}

/**
 * What is said of a line the link puts into the cart with fewer pieces than
 * the quote asks for, as the stock or a limit of the product allows no more.
 * Pure but for lang().
 *
 * @param int    $quantity what the cart gets
 * @param int    $asked    what the quote holds
 * @param string $name     the product, '' where it stands beside the text
 * @return string
 */
function pg_cart_quote_cut_text($quantity, $asked, $name = '')
{
    $numbers = array(pg_format_number((int) $quantity, 0), pg_format_number((int) $asked, 0));

    return ((string) $name !== '')
        ? lang(array('string' => '{var:3}: only {var:1} of {var:2} pieces can be ordered now.', 'vars' => array_merge($numbers, array($name))))
        : lang(array('string' => 'Only {var:1} of {var:2} pieces can be ordered now.', 'vars' => $numbers));
}

/**
 * What the list says under an open quote whose products can no longer all be
 * ordered as asked: its link leaves them out, puts fewer pieces of them or
 * nothing in the cart. '' while each can be. Pure.
 *
 * @param array $lines    product_id, quantity
 * @param array $products pg_cart_quote_products() of these lines
 * @return string
 */
function pg_cart_quote_unorderable_text(array $lines, array $products)
{
    $plan = pg_cart_quote_plan($lines, $products);

    if ($plan['skipped'] && !$plan['add']) {
        return lang('None of the products of this cart quote can be ordered now.');
    }

    $texts = array();

    if ($plan['skipped']) {
        $texts[] = lang(array('string' => '{var:1} of {var:2} products cannot be ordered now.', 'vars' => array(count($plan['skipped']), count($lines))));
    }

    foreach ($plan['add'] as $line) {
        if (isset($plan['cut'][$line['product_id']])) {
            $texts[] = pg_cart_quote_cut_text($line['quantity'], $plan['cut'][$line['product_id']], pg_cart_quote_product_name($products[$line['product_id']]));
        }
    }

    return implode(' ', $texts);
}

/**
 * The lines of a plan whose product has no line in the cart yet: what a link
 * pressed again adds to the cart it already filled, e.g. a product that was
 * out of stock the first time. Pure.
 *
 * @param array $add      pg_cart_quote_plan()['add'] (product_id, quantity)
 * @param array $in_cart  ids of the products the cart has a line of
 * @return array
 */
function pg_cart_quote_plan_missing(array $add, array $in_cart)
{
    $in_cart = array_map('intval', $in_cart);

    return array_values(array_filter($add, function ($line) use ($in_cart) {
        return !in_array((int) $line['product_id'], $in_cart, true);
    }));
}

/**
 * The contacts the new cart quote screen's customer box may offer, as a
 * condition to append: every contact from the manager role up, only those
 * filed in a contact group given to the person for the user role (3), the
 * rule of Edit Contact and the panel search (pg_contact_owner_sql()). The box
 * prints each contact's name and e-mail address. Pure.
 *
 * @param int    $role    the signed-in person's role
 * @param int    $user_id user.user_id of that person
 * @param string $column  the contact id column of the search
 * @return string '' or " AND (...)"
 */
function pg_cart_quote_contact_scope_sql($role, $user_id, $column)
{
    if ((int) $role < 3) {
        return '';
    }

    return ' AND (' . pg_contact_owner_sql((int) $user_id, $column) . ')';
}

/**
 * Why a new quote is refused, or null: the rules the new cart quote screen
 * and the external API share (pg_cart_quote_create_check()). In order: the
 * contact named is there, the link's last day is not over, the lines are
 * lines (pg_cart_quote_lines_clean()), and each product is one the screen's
 * product box offers: in the catalogue and out of the Recycle Bin, switched
 * on, no donation. Pure.
 *
 * @param int   $contact_id    0 for nobody named
 * @param bool  $contact_found the contact is there
 * @param array $clean         pg_cart_quote_lines_clean()
 * @param array $products      product id => products row (enabled,
 *                             selection_type) of the lines' products that
 *                             are in the catalogue
 * @param int   $valid_until   unix seconds, 0 for no end
 * @param int   $now
 * @return array|null code (contact_missing | valid_until_past | lines_too_many
 *                    | lines_invalid | product_unavailable | quantity_too_many), field (contact_id
 *                    | valid_until | lines), error
 */
function pg_cart_quote_create_refusal($contact_id, $contact_found, array $clean, array $products, $valid_until, $now)
{
    if (((int) $contact_id > 0) && !$contact_found) {
        return array('code' => 'contact_missing', 'field' => 'contact_id', 'error' => lang('The contact could not be found.'));
    }

    if (((int) $valid_until > 0) && ((int) $valid_until < (int) $now)) {
        return array('code' => 'valid_until_past', 'field' => 'valid_until', 'error' => lang('The last day of the link cannot be in the past.'));
    }

    if ($clean['problem'] === 'many') {
        return array('code' => 'lines_too_many', 'field' => 'lines', 'error' => lang(array('string' => 'A cart quote holds at most {var:1} products.', 'vars' => PG_CART_QUOTE_MAX_LINES)));
    }

    if ($clean['problem'] === 'empty') {
        return array('code' => 'lines_invalid', 'field' => 'lines', 'error' => lang('Add at least one product.'));
    }

    if ($clean['problem'] !== '') {
        return array('code' => 'lines_invalid', 'field' => 'lines', 'error' => lang(array(
            'string' => 'Each product needs a whole quantity from 1 to {var:1}.',
            'vars'   => PG_CART_QUOTE_MAX_QUANTITY)));
    }

    foreach ($clean['lines'] as $line) {
        $product = isset($products[$line['product_id']]) ? $products[$line['product_id']] : null;

        if (!is_array($product) || ((string) ($product['enabled'] ?? '0') !== '1') || ((string) ($product['selection_type'] ?? '') === 'donation')) {
            return array('code' => 'product_unavailable', 'field' => 'lines', 'error' => lang(array(
                'string' => 'Product {var:1} cannot go into a cart quote: it is not in the catalogue, is switched off or is a donation.',
                'vars'   => (int) $line['product_id'])));
        }

        // A ticket of an event is sold with its date alone.
        if ((string) ($product['date_refusal'] ?? '') !== '') {
            return array('code' => 'product_unavailable', 'field' => 'lines', 'error' => $product['date_refusal']);
        }

        // A smaller limit of the product cuts the line in the cart, which
        // says so (pg_cart_quote_plan()).
        $quantity_refusal = pg_line_quantity_refusal_text($product, (int) $line['quantity'], 'quote');

        if ($quantity_refusal !== '') {
            return array('code' => 'quantity_too_many', 'field' => 'lines', 'error' => $quantity_refusal);
        }
    }

    return null;
}

/**
 * Why cancelling a quote or giving it a new link is refused, or null: the
 * quote is not there, or it is no longer open (ordered, cancelled, or past
 * its last day: pg_cart_quote_state()). Pure.
 *
 * @param array|null $quote  cart_quotes row
 * @param int        $now
 * @param string     $action cancel | link
 * @return array|null code (not_found | not_open), error
 */
function pg_cart_quote_open_refusal($quote, $now, $action)
{
    if (!is_array($quote)) {
        return array('code' => 'not_found', 'error' => lang('The cart quote could not be found.'));
    }

    if (pg_cart_quote_state($quote, $now) !== 'open') {
        return array('code' => 'not_open', 'error' => ($action === 'link')
            ? lang('Only an open cart quote can be given a new link.')
            : lang('Only an open cart quote can be cancelled.'));
    }

    return null;
}

/**
 * What a cart_quote.* webhook event carries: the quote as it stands, whom it
 * is for, the cart or order it filled, and its lines as product ids and
 * quantities. Never the link: only its hash is kept. Pure.
 *
 * @param array $quote cart_quotes row, and its order's order_number
 * @param array $lines list of product_id, quantity (pg_cart_quote_lines())
 * @param int   $now
 * @return array id, status, state, contact_id, order_id, order_number (null
 *               while it is a cart), valid_until (UTC, null for no end), items
 */
function pg_cart_quote_event_payload(array $quote, array $lines, $now)
{
    $items = array();

    foreach ($lines as $line) {
        $items[] = array('product_id' => (int) $line['product_id'], 'quantity' => (int) $line['quantity']);
    }

    $until = (int) ($quote['valid_until'] ?? 0);

    return array(
        'id'           => (int) $quote['id'],
        'status'       => (string) $quote['status'],
        'state'        => pg_cart_quote_state($quote, $now),
        'contact_id'   => (int) ($quote['contact_id'] ?? 0),
        'order_id'     => (int) ($quote['order_id'] ?? 0),
        'order_number' => pg_event_number($quote['order_number'] ?? ''),
        'valid_until'  => ($until > 0) ? gmdate('Y-m-d\TH:i:s\Z', $until) : null,
        'items'        => $items,
    );
}

/* ---------------------------------------------------------------------------
   Rows
   --------------------------------------------------------------------------- */

/**
 * The checks a new quote meets before anything is written, the same for the
 * new cart quote screen and the external API (POST /cart-quotes and its
 * rehearsal): the tables are there, then pg_cart_quote_create_refusal() on
 * the contact and the products as they are now.
 *
 * @param int   $contact_id  0 for nobody named
 * @param mixed $lines       list of product_id, quantity, as a form or the
 *                           API sends them
 * @param int   $valid_until unix seconds, 0 for no end
 * @param int   $now         null for now
 * @param array $owner       who makes it (role, id): a person with the user
 *                           role names only a contact of their contact
 *                           groups (pg_cart_quote_contact_scope_sql()); null
 *                           for no such limit
 * @return array ok, error, field, code (not_installed or a refusal's code),
 *               contact_id, valid_until, lines (pg_cart_quote_lines_clean()'s)
 */
function pg_cart_quote_create_check($contact_id, $lines, $valid_until, $now = null, $owner = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $result = array('ok' => false, 'error' => '', 'field' => '', 'code' => '', 'contact_id' => max(0, (int) $contact_id), 'valid_until' => max(0, (int) $valid_until), 'lines' => array());

    if (!pg_cart_quotes_ready()) {
        return array_merge($result, array('error' => lang('Cart quotes are not installed yet: the database has to be updated first.'), 'code' => 'not_installed'));
    }

    $clean = pg_cart_quote_lines_clean($lines);
    // A contact out of the maker's reach is refused as one that is not
    // there: the quote list and the API name the contact a quote is for.
    $scope = is_array($owner) ? pg_cart_quote_contact_scope_sql($owner['role'] ?? 3, $owner['id'] ?? 0, 'contacts.id') : '';
    $found = ($result['contact_id'] > 0) && ((int) db_value("SELECT COUNT(*) FROM contacts WHERE contacts.id = '" . $result['contact_id'] . "'" . $scope) > 0);
    $products = array();

    if ($clean['problem'] === '') {
        $ids = array();

        foreach ($clean['lines'] as $line) {
            $ids[] = (int) $line['product_id'];
        }

        foreach ((array) db_items("SELECT id, name, short_description, enabled, selection_type, gift_card, form, form_quantity_type, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder, maximum_quantity FROM products WHERE id IN (" . implode(',', $ids) . ")" . pg_catalog_bin_live_sql('products')) as $row) {
            $products[(int) $row['id']] = $row;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

        foreach (array_keys(pg_event_ticket_only(array_keys($products))) as $id) {
            $products[$id]['date_refusal'] = pg_event_ticket_only_refusal($id);
        }
    }

    $refusal = pg_cart_quote_create_refusal($result['contact_id'], $found, $clean, $products, $result['valid_until'], $now);

    if ($refusal !== null) {
        return array_merge($result, $refusal);
    }

    $result['ok'] = true;
    $result['lines'] = $clean['lines'];

    return $result;
}

/**
 * Makes a quote, once pg_cart_quote_create_check() lets it, with a new link,
 * and announces cart_quote.created. The token is returned once and never
 * kept. The caller writes the Site Log line.
 *
 * @param int   $contact_id  whom it is for (0 for nobody named)
 * @param array $lines       list of product_id, quantity
 * @param int   $valid_until unix seconds, 0 for no end
 * @param int   $user_id     who made it
 * @param array $owner       pg_cart_quote_create_check()'s
 * @return array ok, error, field and code (pg_cart_quote_create_check()'s
 *               when it refused), id, token
 */
function pg_cart_quote_create($contact_id, $lines, $valid_until, $user_id, $owner = null)
{
    $checked = pg_cart_quote_create_check($contact_id, $lines, $valid_until, null, $owner);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'field' => $checked['field'], 'code' => $checked['code'], 'id' => 0, 'token' => '');
    }

    $now = time();
    $token = pg_short_link_new_token();
    $parts = pg_cart_quote_token_parts($token);

    db_q("INSERT INTO cart_quotes (token_hash, token_hint, contact_id, valid_until, status, order_id, created_by, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'open', 0, ?, ?, ?)",
        array($parts['hash'], $parts['hint'], (string) $checked['contact_id'], (string) $checked['valid_until'], (string) (int) $user_id, (string) $now, (string) $now))
        or output_error(lang('Query failed.'));

    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The cart quote could not be saved.'), 'field' => '', 'code' => 'not_saved', 'id' => 0, 'token' => '');
    }

    foreach ($checked['lines'] as $line) {
        db_q("INSERT INTO cart_quote_items (cart_quote_id, product_id, quantity) VALUES (?, ?, ?)",
            array((string) $id, (string) $line['product_id'], (string) $line['quantity'])) or output_error(lang('Query failed.'));
    }

    pg_cart_quote_announce('cart_quote.created', $id);

    return array('ok' => true, 'error' => '', 'field' => '', 'code' => '', 'id' => $id, 'token' => $token);
}

/**
 * The checks cancelling a quote or giving it a new link meets, the same for
 * the cart quote list and the external API: the tables are there, then
 * pg_cart_quote_open_refusal() on the quote as it is now.
 *
 * @param int    $quote_id
 * @param string $action   cancel | link
 * @param int    $now      null for now
 * @return array ok, error, code (not_installed, not_found or not_open), quote
 *               (the cart_quotes row, null when it is not there)
 */
function pg_cart_quote_open_check($quote_id, $action, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if (!pg_cart_quotes_ready()) {
        return array('ok' => false, 'error' => lang('Cart quotes are not installed yet: the database has to be updated first.'), 'code' => 'not_installed', 'quote' => null);
    }

    $quote = db_item("SELECT * FROM cart_quotes WHERE id = '" . (int) $quote_id . "'");
    $quote = is_array($quote) ? $quote : null;
    $refusal = pg_cart_quote_open_refusal($quote, $now, $action);

    if ($refusal !== null) {
        return array('ok' => false, 'error' => $refusal['error'], 'code' => $refusal['code'], 'quote' => $quote);
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'quote' => $quote);
}

/**
 * Announces a cart_quote.* event to the webhooks through pg_announce(),
 * which is silent without the API and never the reason a request fails. A
 * quote that cannot be read is not announced.
 *
 * @param string    $event cart_quote.created | .applied | .ordered | .cancelled
 * @param int|array $quote the quote's id, or its cart_quotes row as it is now with its order's order_number
 * @param array     $extra what the event adds to pg_cart_quote_event_payload()
 * @return void
 */
function pg_cart_quote_announce($event, $quote, $extra = array())
{
    if (!function_exists('pg_announce')) {
        return;
    }

    $row = is_array($quote) ? $quote : db_item("SELECT cart_quotes.*, (SELECT order_number FROM orders WHERE orders.id = cart_quotes.order_id) AS order_number FROM cart_quotes WHERE id = '" . (int) $quote . "'");

    if (!is_array($row)) {
        return;
    }

    pg_announce($event, pg_cart_quote_event_payload($row, pg_cart_quote_lines((int) $row['id']), time()) + (array) $extra);
}

/**
 * The quote a token opens, if any.
 *
 * @param string $token
 * @return array|null
 */
function pg_cart_quote_for_token($token)
{
    if (!pg_cart_quotes_ready() || !pg_cart_quote_token_shape($token)) {
        return null;
    }

    $parts = pg_cart_quote_token_parts($token);
    $row = db_item("SELECT * FROM cart_quotes WHERE token_hash = '" . e($parts['hash']) . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * A quote's lines, in the order they were made.
 *
 * @param int $quote_id
 * @return array list of product_id, quantity
 */
function pg_cart_quote_lines($quote_id)
{
    return (array) db_items("SELECT product_id, quantity FROM cart_quote_items WHERE cart_quote_id = '" . (int) $quote_id . "' ORDER BY id");
}

/**
 * The catalogue rows of a quote's products, by id.
 *
 * @param array $lines list of product_id, quantity
 * @return array product id => products row
 */
function pg_cart_quote_products(array $lines)
{
    $ids = array();

    foreach ($lines as $line) {
        $ids[] = (int) $line['product_id'];
    }

    $ids = array_values(array_unique(array_filter($ids)));

    if (!$ids) {
        return array();
    }

    $products = array();

    foreach ((array) db_items("SELECT id, name, short_description, enabled, selection_type, gift_card, form, form_quantity_type, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder, minimum_quantity, maximum_quantity
        FROM products WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $products[(int) $row['id']] = $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

    foreach (array_keys(pg_event_ticket_only(array_keys($products))) as $id) {
        $products[$id]['needs_date'] = true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_piece_limit.php');

    foreach (pg_bundle_piece_limits(array_keys($products)) as $id => $limit) {
        $products[$id]['set_most'] = pg_bundle_piece_most($limit);
    }

    $draws = pg_preorder_draws(array_keys($products));
    $left = pg_preorder_draws_left($draws, 0);

    foreach ($draws as $id => $units) {
        $products[$id]['preorder_most'] = pg_preorder_most($units, $left);
    }

    return $products;
}

/**
 * The products a cart has a line of, saved for later included.
 *
 * @param int $order_id
 * @return array product ids
 */
function pg_cart_quote_cart_products($order_id)
{
    return (array) db_values("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . (int) $order_id . "'");
}

/**
 * What the link's page shows: where the quote stands and, while it is open,
 * the products and quantities the cart will get. Nothing about whom the
 * quote was made for. Reads only.
 *
 * @param string $token
 * @return array state (open | ordered | expired | cancelled | invalid),
 *               lines (list of name, quantity, asked), skipped (count), valid_until,
 *               dates of an open one (pg_cart_quote_dates_html()),
 *               order_cancelled of an ordered one
 */
function pg_cart_quote_view($token)
{
    $quote = pg_cart_quote_for_token($token);

    if ($quote === null) {
        return array('state' => 'invalid', 'lines' => array(), 'skipped' => 0, 'valid_until' => 0);
    }

    $state = pg_cart_quote_state($quote, time());
    $view = array('state' => $state, 'lines' => array(), 'skipped' => 0, 'valid_until' => (int) $quote['valid_until']);

    if ($state === 'ordered') {
        $view['order_cancelled'] = ((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $quote['order_id'] . "'") === 'cancelled');
    }

    if ($state !== 'open') {
        return $view;
    }

    $lines = pg_cart_quote_lines((int) $quote['id']);
    $products = pg_cart_quote_products($lines);
    $plan = pg_cart_quote_plan($lines, $products);

    foreach ($plan['add'] as $line) {
        $view['lines'][] = array(
            'name'     => pg_tr_data_text(pg_cart_quote_product_name($products[$line['product_id']])),
            'quantity' => (int) $line['quantity'],
            'asked'    => (int) ($plan['cut'][$line['product_id']] ?? $line['quantity']),
        );
    }

    $view['skipped'] = count($plan['skipped']);
    $view['dates'] = pg_cart_quote_dates_html($plan['skipped']);

    return $view;
}

/**
 * What the link's page says of a quote that ran out or was cancelled. Pure.
 *
 * @param array  $view pg_cart_quote_view() (state, valid_until)
 * @param string $date the last day as the page writes it
 * @return string
 */
function pg_cart_quote_ended_text(array $view, $date)
{
    return ((($view['state'] ?? '') === 'expired') && ((int) ($view['valid_until'] ?? 0) > 0))
        ? lang(array('string' => 'This link worked until {var:1}. Ask for a new one, or choose the products in the shop.', 'vars' => (string) $date))
        : lang('This cart quote can no longer be used.');
}

/**
 * What the link's page says of a quote that was ordered. Pure but for lang().
 *
 * @param array $view pg_cart_quote_view() (order_cancelled)
 * @return string
 */
function pg_cart_quote_ordered_text(array $view)
{
    return empty($view['order_cancelled'])
        ? lang('This cart quote has already been ordered.')
        : lang('The order placed from this cart quote was cancelled. Ask for a new link, or choose the products in the shop.');
}

/**
 * What the list says of the order placed from a quote when it no longer
 * stands, '' while it does. Pure but for lang().
 *
 * @param string|null $status orders.status, null for an order that is gone
 * @return string
 */
function pg_cart_quote_order_gone_text($status)
{
    if ($status === null) {
        return lang('The order was deleted.');
    }

    return ($status === 'cancelled') ? lang('The order was cancelled.') : '';
}

/**
 * Whether the link's page shows a refused press as a warning: only while the
 * card lists products to add. A quote no longer open, a link not valid and a
 * quote of which nothing can be ordered say why in the card already, so the
 * warning would repeat the same sentence. Pure.
 *
 * @param string $error what pg_cart_quote_apply() refused with, '' for none
 * @param array  $view  pg_cart_quote_view() (state, lines)
 * @return bool
 */
function pg_cart_quote_error_shown($error, array $view)
{
    return ((string) $error !== '') && (($view['state'] ?? '') === 'open') && !empty($view['lines']);
}

/**
 * Whether a quote's link filled this cart already: the quote remembers it, or
 * this visit does. A quote remembers one cart alone, the last it filled, so a
 * link opened in a second browser takes it away from the first. Pure.
 *
 * @param array $quote cart_quotes row
 * @param int   $cart  the visit's cart, 0 for none
 * @param array $kept  pg_cart_quote_visit_ids() of that cart
 * @return bool
 */
function pg_cart_quote_filled_cart(array $quote, $cart, array $kept)
{
    return ((int) $cart > 0)
        && (((int) ($quote['order_id'] ?? 0) === (int) $cart) || in_array((int) ($quote['id'] ?? 0), $kept, true));
}

/**
 * The quotes whose links this visit put into a cart
 * ($_SESSION['ecommerce']['cart_quotes']: order id => quote ids).
 *
 * @param int $order_id
 * @return int[]
 */
function pg_cart_quote_visit_ids($order_id)
{
    $kept = $_SESSION['ecommerce']['cart_quotes'][(int) $order_id] ?? array();

    return is_array($kept) ? array_values(array_map('intval', $kept)) : array();
}

/**
 * Keeps in the visit that a quote's link filled a cart.
 *
 * @param int $order_id
 * @param int $quote_id
 * @return void
 */
function pg_cart_quote_visit_keep($order_id, $quote_id)
{
    if (((int) $order_id > 0) && ((int) $quote_id > 0)) {
        $_SESSION['ecommerce']['cart_quotes'][(int) $order_id] = array_values(array_unique(array_merge(pg_cart_quote_visit_ids($order_id), array((int) $quote_id))));
    }
}

/**
 * The visit's cart turned out to be ordered: a payment service's message
 * completed it, with no visit to read. The quotes the visit put into it are
 * marked now. Called by init.php as the cart leaves the visit.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_quote_visit_ordered($order_id)
{
    if (pg_cart_quote_visit_ids($order_id)) {
        pg_cart_quote_order_completed($order_id);
    }
}

/**
 * Puts an open quote's lines into the visitor's cart through
 * add_order_item(), then prices the cart and applies the offers as any
 * addition does. The quote remembers the cart (order_id) so its completion
 * marks the quote ordered, and announces cart_quote.applied; a second POST
 * into the same cart adds only the products it has no line of (one that was
 * out of stock the first time) and announces nothing. A cart that took none
 * of the lines is refused and not remembered.
 *
 * @param string $token
 * @return array ok, error, added (lines added), again (the cart already had them)
 */
function pg_cart_quote_apply($token)
{
    $fail = array('ok' => false, 'error' => lang('This link is not valid.'), 'added' => 0, 'again' => false);
    $quote = pg_cart_quote_for_token($token);

    if ($quote === null) {
        return $fail;
    }

    if (pg_cart_quote_state($quote, time()) !== 'open') {
        $fail['error'] = lang('This cart quote can no longer be used.');

        return $fail;
    }

    if (pg_base_move_sale_held()) {
        $fail['error'] = pg_base_move_sale_text();

        return $fail;
    }

    // The cart the visitor left counts too, or its products came in twice.
    pg_cart_saved_before_write();
    $cart = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    $again = pg_cart_quote_filled_cart($quote, $cart, pg_cart_quote_visit_ids($cart));
    $lines = pg_cart_quote_lines((int) $quote['id']);
    $plan = pg_cart_quote_plan($lines, pg_cart_quote_products($lines));

    if ($again) {
        $plan['add'] = pg_cart_quote_plan_missing($plan['add'], pg_cart_quote_cart_products($cart));

        if (!$plan['add']) {
            return array('ok' => true, 'error' => '', 'added' => 0, 'again' => true);
        }
    }

    if (!$plan['add']) {
        $fail['error'] = lang('None of the products of this cart quote can be ordered now.');

        return $fail;
    }

    initialize_order();

    $added = 0;

    foreach ($plan['add'] as $line) {
        if (add_order_item($line['product_id'], $line['quantity'], 0, 'myself', '')) {
            $added++;
        }
    }

    // A cart that took no line is not remembered: the next press would read
    // it as the same cart again and add nothing.
    if ($added === 0) {
        $quantity_refusal = pg_line_quantity_refusal_take();
        $fail['error'] = ($quantity_refusal !== '')
            ? $quantity_refusal
            : lang('None of the products of this cart quote can be ordered now.');

        return $fail;
    }

    update_order_item_prices();
    apply_offers_to_cart();

    db_q("UPDATE cart_quotes SET order_id = ?, updated_at = ? WHERE id = ? AND status = 'open'",
        array((string) (int) ($_SESSION['ecommerce']['order_id'] ?? 0), (string) time(), (string) (int) $quote['id'])) or output_error(lang('Query failed.'));

    pg_cart_quote_visit_keep((int) ($_SESSION['ecommerce']['order_id'] ?? 0), (int) $quote['id']);

    // Only a quote still open remembers the cart (one cancelled meanwhile
    // does not), and a cart is announced once, when it first takes a line.
    $remembered = (mysqli_affected_rows(db::$con) > 0);

    log_activity(pg_log_lang(array('string' => 'cart quote {var:1} was added to a cart ({var:2} products)', 'vars' => array('#' . (int) $quote['id'], $added))));

    if ($remembered && !$again) {
        pg_cart_quote_announce('cart_quote.applied', (int) $quote['id'], array('added' => $added));
    }

    return array('ok' => true, 'error' => '', 'added' => $added, 'again' => $again);
}

/**
 * Whether an order holds a product of a quote. Pure.
 *
 * @param array $lines  pg_cart_quote_lines()
 * @param array $bought ids of the products the order holds
 * @return bool
 */
function pg_cart_quote_bought(array $lines, array $bought)
{
    return (bool) array_intersect(array_map('intval', array_column($lines, 'product_id')), array_map('intval', $bought));
}

/**
 * Marks the open quote that filled this order's cart as ordered, and
 * announces cart_quote.ordered with the order's number. An order that holds
 * none of the quote's products (the customer took them out and bought
 * something else) leaves the quote open, tied to no cart. Called by
 * pg_order_complete() once the order is complete and numbered, from the
 * visitor's checkout and from a payment service's message alike.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_quote_order_completed($order_id)
{
    if (((int) $order_id <= 0) || !pg_cart_quotes_ready()) {
        return;
    }

    // The order is complete by now: a failed write leaves the quote open
    // rather than stopping the rest of the completion. Each quote moves on
    // its own, so only one that moved is announced.
    // A quote whose link was opened in another browser since remembers that
    // cart; the visit still knows which quotes it put into this one.
    $recorded = array_map('intval', (array) db_values("SELECT id FROM cart_quotes WHERE order_id = '" . (int) $order_id . "' AND status = 'open'"));

    $quote_ids = array_unique(array_merge($recorded, pg_cart_quote_visit_ids($order_id)));
    $bought = $quote_ids ? (array) db_values("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . (int) $order_id . "' AND added_by_offer = '0'") : array();

    foreach ($quote_ids as $quote_id) {
        if (!pg_cart_quote_bought(pg_cart_quote_lines($quote_id), $bought)) {
            db_q("UPDATE cart_quotes SET order_id = 0, updated_at = ? WHERE id = ? AND order_id = ? AND status = 'open'",
                array((string) time(), (string) (int) $quote_id, (string) (int) $order_id));
            continue;
        }

        $moved = db_q("UPDATE cart_quotes SET status = 'ordered', order_id = ?, updated_at = ? WHERE id = ? AND status = 'open'",
            array((string) (int) $order_id, (string) time(), (string) (int) $quote_id));

        if (!$moved || (mysqli_affected_rows(db::$con) < 1)) {
            continue;
        }

        pg_cart_quote_announce('cart_quote.ordered', (int) $quote_id);
    }

    unset($_SESSION['ecommerce']['cart_quotes'][(int) $order_id]);
}

/* ---------------------------------------------------------------------------
   The panel
   --------------------------------------------------------------------------- */

/** The most quotes the panel list shows. */
define('PG_CART_QUOTE_PANEL_LIMIT', 200);

/** How long a new quote's link works by default, in days. */
define('PG_CART_QUOTE_DEFAULT_DAYS', 30);

/**
 * The address a token opens.
 *
 * @param string $token
 * @return string
 */
function pg_cart_quote_url($token)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/cart_quote.php?t=' . $token;
}

/**
 * A quote's link as the notice shows it, the one time it can: the address
 * with its copy button. The box alone holds the address, marked as a secret.
 *
 * @param string $url pg_cart_quote_url()
 * @return string HTML
 */
function pg_cart_quote_link_html($url)
{
    return '<div class="mt-5 d-flex align-items-center gap-2"><input data-pg-secret type="text" class="form-control" id="cart_quote_link" readonly value="' . h($url) . '" aria-label="' . h(lang('Cart quote link')) . '">'
        . '<span class="pg-copy">' . pg_copy_button('', lang('Copy the link'), 'cart_quote_link', true) . '</span></div>';
}

/**
 * The end of the day a "valid until" date names, in the site's zone: the link
 * works through that whole day. Pure but for the zone.
 *
 * @param string $day Y-m-d, '' for no end
 * @return int|null unix seconds, 0 for no end, null for a day that is not one
 */
function pg_cart_quote_until($day)
{
    $day = trim((string) $day);

    if ($day === '') {
        return 0;
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return null;
    }

    return (int) mktime(23, 59, 59, (int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

/**
 * The name of where a quote stands (pg_cart_quote_state()).
 *
 * @param string $state
 * @return string
 */
function pg_cart_quote_state_label($state)
{
    $labels = array(
        'open'      => lang('Open'),
        'ordered'   => lang('Order placed'),
        'expired'   => lang('Expired'),
        'cancelled' => lang('Cancelled'),
    );

    return isset($labels[$state]) ? $labels[$state] : (string) $state;
}

/**
 * A quote's products for the list: the first $shown as "name × quantity",
 * then how many more, so one long quote keeps the list's other columns on
 * the screen. Pure.
 *
 * @param array $lines  list of name, quantity (pg_cart_quote_panel_rows())
 * @param int   $shown
 * @return string
 */
function pg_cart_quote_lines_summary(array $lines, $shown = 3)
{
    $names = array();

    foreach (array_slice($lines, 0, max(1, (int) $shown)) as $line) {
        $names[] = $line['name'] . ' × ' . (int) $line['quantity'];
    }

    $text = implode(', ', $names);
    $more = count($lines) - count($names);

    return ($more > 0) ? $text . ' ' . lang(array('string' => 'and {var:1} more', 'vars' => $more)) : $text;
}

/**
 * Whom a quote is for, in the list: "name · company", as an order's address
 * names both, or the one of them the contact has. The e-mail address is never
 * read: the list opens with the store's right alone. Pure.
 *
 * @param array $contact first_name, last_name, company, business_country
 * @return string unescaped, '' when the contact has neither
 */
function pg_cart_quote_contact_text(array $contact)
{
    $company = trim((string) ($contact['company'] ?? ''));
    $name = pg_contact_heading_name(array(
        'first_name' => $contact['first_name'] ?? '',
        'last_name'  => $contact['last_name'] ?? '',
        'company'    => $company,
        'business_country' => $contact['business_country'] ?? '',
    ));

    return (($company === '') || ($name === $company)) ? $name : $name . ' · ' . $company;
}

/**
 * The newest quotes for the panel, with whom each is for, who made it and its
 * lines (product name and quantity).
 *
 * @param int $contact_id only this contact's (0 for every quote)
 * @param int $limit
 * @param int $quote_id   only this quote (0 for every quote)
 * @return array[] cart_quotes row + contact_name, contact_found, creator, lines
 */
function pg_cart_quote_panel_rows($contact_id = 0, $limit = PG_CART_QUOTE_PANEL_LIMIT, $quote_id = 0)
{
    if (!pg_cart_quotes_ready()) {
        return array();
    }

    $where = array();

    if ((int) $contact_id > 0) {
        $where[] = "q.contact_id = '" . (int) $contact_id . "'" . pg_contact_since_sql('cart_quotes', $contact_id, 'q');
    }

    if ((int) $quote_id > 0) {
        $where[] = "q.id = '" . (int) $quote_id . "'";
    }

    $rows = pg_contact_since_rows('cart_quotes', (array) db_items("SELECT q.*, c.id AS contact_found, c.first_name, c.last_name, c.company, c.business_country, u.user_username AS creator, o.status AS order_status
        FROM cart_quotes AS q
        LEFT JOIN contacts AS c ON c.id = q.contact_id
        LEFT JOIN user AS u ON u.user_id = q.created_by
        LEFT JOIN orders AS o ON o.id = q.order_id
        " . ($where ? "WHERE " . implode(" AND ", $where) : "") . "
        ORDER BY q.id DESC
        LIMIT " . max(1, (int) $limit)));

    if (!$rows) {
        return array();
    }

    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $lines = array();

    foreach ((array) db_items("SELECT i.cart_quote_id, i.product_id, i.quantity, p.name, p.short_description
        FROM cart_quote_items AS i
        LEFT JOIN products AS p ON p.id = i.product_id
        WHERE i.cart_quote_id IN (" . implode(',', $ids) . ")
        ORDER BY i.id") as $line) {
        $name = trim((string) $line['short_description']);

        $lines[(int) $line['cart_quote_id']][] = array(
            'product_id' => (int) $line['product_id'],
            'name' => ($name !== '') ? $name : (((string) $line['name'] !== '') ? (string) $line['name'] : lang('Deleted product')),
            'quantity' => (int) $line['quantity'],
        );
    }

    foreach ($rows as $index => $row) {
        // The row holds no e-mail address: the list opens with the store's
        // right alone, and a contact with nothing else goes by its number.
        $rows[$index]['contact_name'] = pg_cart_quote_contact_text($row);
        // A deleted contact leaves its id on the quote: the list names it so
        // and links nowhere.
        $rows[$index]['contact_found'] = ((int) $row['contact_found'] > 0);
        $rows[$index]['lines'] = isset($lines[(int) $row['id']]) ? $lines[(int) $row['id']] : array();
    }

    return $rows;
}

/**
 * Cancels an open quote, once pg_cart_quote_open_check() lets it: its link
 * opens nothing more. Announces cart_quote.cancelled; the caller writes the
 * Site Log line.
 *
 * @param int $quote_id
 * @return bool whether an open quote was cancelled
 */
function pg_cart_quote_cancel($quote_id)
{
    if (!pg_cart_quote_open_check($quote_id, 'cancel')['ok']) {
        return false;
    }

    db_q("UPDATE cart_quotes SET status = 'cancelled', updated_at = ? WHERE id = ? AND status = 'open'",
        array((string) time(), (string) (int) $quote_id)) or output_error(lang('Query failed.'));

    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    pg_cart_quote_announce('cart_quote.cancelled', (int) $quote_id);

    return true;
}

/**
 * Gives an open quote a new link, once pg_cart_quote_open_check() lets it,
 * which replaces the old one: the token is kept only as its hash, so a lost
 * link is made again rather than shown. The caller writes the Site Log line.
 *
 * @param int $quote_id
 * @return string the new token, '' when the quote is not open
 */
function pg_cart_quote_new_link($quote_id)
{
    if (!pg_cart_quote_open_check($quote_id, 'link')['ok']) {
        return '';
    }

    $token = pg_short_link_new_token();
    $parts = pg_cart_quote_token_parts($token);

    db_q("UPDATE cart_quotes SET token_hash = ?, token_hint = ?, updated_at = ? WHERE id = ? AND status = 'open'",
        array($parts['hash'], $parts['hint'], (string) time(), (string) (int) $quote_id)) or output_error(lang('Query failed.'));

    if (mysqli_affected_rows(db::$con) < 1) {
        return '';
    }

    return $token;
}
