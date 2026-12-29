<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/*
 * The counter sale. The page is drawn once; after that every action (a scan,
 * a quantity, the customer, completing the sale) is a POST to this same file
 * that answers in JSON with the parts of the screen it changed - no page is
 * reloaded between two scans. A POST without the X-Requested-With header
 * still works the old way (redirect back), so a form left over from an
 * earlier screen does not break.
 *
 * The actions and the HTML they return live in includes/local_sale.php.
 */

include('init.php');
include_once('liveform.class.php');

$request = (isset($_GET['request']) && is_string($_GET['request'])) ? $_GET['request'] : '';
$ajax = ($request !== '') || (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

/**
 * Send one JSON answer and stop.
 *
 * @param array $data
 * @param int   $status
 */
function add_order_json($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}

// A script waiting for JSON gets its refusal in JSON, not the login page.
if ($ajax) {
    // The screen still names its cart, which a reload would start without.
    if (!USER_LOGGED_IN) {
        add_order_json(array('ok' => false, 'code' => 'session', 'message' => lang('You are signed out, so nothing was saved. What you wrote stays on this page. Sign in again in a new tab, come back here and save again.')), 401);
    }
    // Same gate as the screen (validate_ecommerce_access): roles above user
    // pass, a user needs the manage e-commerce right.
    if (!USER_MANAGE_ECOMMERCE) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername'] ?? '');
        add_order_json(array('ok' => false, 'code' => 'denied', 'message' => lang('Access denied.')), 403);
    }
}

$liveform = new liveform('add_order');
$user = validate_user();
validate_ecommerce_access($user);

// The counter sells while the shop is on, and while it is off on a site that
// keeps its books here (the ERP). The product search answers either way: the
// Bundle card of the product screen asks it.
if (!pg_shop_part_open('counter') && ($request !== 'search_products')) {
    if ($ajax) {
        add_order_json(array('ok' => false, 'code' => 'shop_off', 'message' => lang('E-commerce is not enabled on this site.')), 403);
    }

    pg_shop_off_refuse();
}

require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

/* ---------------------------------------------------------
   GET: product search  (?request=search_products&q=...)
   short_description is the product's name; name is the SKU. Both are
   searched, and the MPN, GTIN and barcodes (pg_product_search_sql()); the
   product a code names comes first, then the name people know orders the list.
   --------------------------------------------------------- */
if ($request === 'search_products') {
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    if ($q === '') {
        add_order_json(array('results' => array()));
    }
    // The columns pg_bundle_component_problem() reads too: the Bundle card
    // of the product screen searches here and shows why a product cannot go
    // in a bundle, rather than a save refused on an error page.
    $rows = db_items(
        "SELECT id, name, short_description, inventory, inventory_quantity, backorder, price, taxable, tax_rate, gift_card,
            selection_type, recurring" . pg_shop_tax_class_sql()
            . pg_product_gift_select_sql('products')
            . (pg_bundles_ready() ? ', bundle' : '')
            . (pg_schema_has('products', 'recycled') ? ', recycled' : '') . "
         FROM products
         WHERE enabled = '1'
           AND " . pg_product_search_sql($q) . "
         ORDER BY " . pg_product_search_order_sql($q) . "short_description, name
         LIMIT 10"
    );
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    pg_event_ticket_only(array_column((array) $rows, 'id'));
    $results = array();
    $exempt = local_sale_tax_exempt();
    $include = pg_prices_include_tax();
    $stocks = local_sale_products_stock(array_filter((array) $rows, function ($row) {
        return (int) $row['inventory'] === 1;
    }));
    foreach ((array) $rows as $key => $row) {
        $rate = $exempt ? 0.0 : local_sale_line_rate($row);
        $price = pg_price_without_tax(pg_local_order_round($row['price']), pg_local_order_untaxed_rate($row, $exempt, $include), pg_local_order_step());
        $results[] = array(
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'short_description' => (string) $row['short_description'],
            'inventory' => (int) $row['inventory'],
            // What the till may sell: the default location's units on a
            // site with stock locations (local_sale_products_stock()).
            'inventory_quantity' => $stocks[$key] ?? 0,
            // Sold past its stock (local_sale_stock_error()).
            'backorder' => (int) $row['backorder'],
            'price_text' => local_sale_money_text(pg_local_order_unit_shown($price, $rate, $include, local_sale_prices_net())),
            // Shown under the name instead of being added (a gift card).
            'refusal' => pg_counter_event_refusal($row),
            // Why the Bundle card cannot add it, '' when it can.
            'component_refusal' => (($component = pg_bundle_component_problem($row)) !== '') ? lang($component) : '',
            // What the Bundle card says of a ticket it can add.
            'component_note' => pg_event_ticket_part_note($row['id']),
        );
    }
    add_order_json(array('results' => $results));
}

/* ---------------------------------------------------------
   GET: customer search  (?request=search_customers&q=...)
   Contacts by name, company, e-mail or phone and, with the ERP on, by tax
   number and by the ERP account they are linked to, which the row names; and,
   with the ERP on, accounts that have no contact of their own. The sale is
   billed to whichever is picked. The contacts are those a sale of this
   operator may be made to (pg_local_order_contact_scope_sql()).
   --------------------------------------------------------- */
if ($request === 'search_customers') {
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    if ($q === '') {
        add_order_json(array('results' => array()));
    }
    $like = escape(escape_like(mb_substr($q, 0, 100)));
    $erp_tables = local_sale_erp_on();
    $results = array();

    $contacts = db_items(
        "SELECT c.id, c.first_name, c.last_name, c.company, c.email_address, c.mobile_phone, c.business_phone, c.home_phone, c.business_state, c.business_country, c.member_id"
        . ($erp_tables ? ", (SELECT a.id FROM erp_accounts a WHERE a.contact_id = c.id ORDER BY a.id ASC LIMIT 1) AS account_id" : ", 0 AS account_id") . "
         FROM contacts c
         WHERE (c.first_name LIKE '%" . $like . "%'
            OR c.last_name LIKE '%" . $like . "%'
            OR CONCAT(c.first_name, ' ', c.last_name) LIKE '%" . $like . "%'
            OR c.company LIKE '%" . $like . "%'
            OR c.email_address LIKE '%" . $like . "%'"
        . pg_email_search_or_sql(array('c.email_address'), $q) . pg_phone_search_or_sql(array('c.mobile_phone', 'c.business_phone', 'c.home_phone'), $q)
        . ($erp_tables ? erp_tax_number_search_or_sql('c.tax_number', $q) . local_sale_account_or_sql('c.id', $q) : '') . ")" . pg_local_order_contact_scope_sql($user, 'c.id') . "
         ORDER BY c.last_name, c.first_name, c.id
         LIMIT 10"
    );
    $titles = array();
    $account_ids = array_filter(array_map('intval', array_column((array) $contacts, 'account_id')));
    if ($account_ids) {
        $titles = array_column((array) db_items("SELECT id, title FROM erp_accounts WHERE id IN (" . implode(', ', $account_ids) . ")"), 'title', 'id');
    }
    foreach ((array) $contacts as $row) {
        $name = pg_contact_heading_name($row);
        $results[] = array(
            'kind' => 'contact',
            'contact_id' => (int) $row['id'],
            'account_id' => (int) $row['account_id'],
            'label' => ($name !== '') ? $name : ('#' . (int) $row['id']),
            'sub' => local_sale_contact_row_sub($row, $name, $titles[(int) $row['account_id']] ?? '', $q),
            'member' => trim((string) $row['member_id']),
        );
    }
    $results = pg_local_order_customer_rows_told($results);

    if ($erp_tables) {
        $accounts = db_items(
            "SELECT id, title, email, phone, city, tax_number
             FROM erp_accounts
             WHERE contact_id = 0 AND status = 'active' AND kind IN ('customer', 'both')
               AND (title LIKE '%" . $like . "%' OR email LIKE '%" . $like . "%' OR tax_number LIKE '%" . $like . "%'" . erp_tax_number_search_or_sql('tax_number', $q) . pg_email_search_or_sql(array('email'), $q) . pg_phone_search_or_sql(array('phone'), $q) . ")
             ORDER BY title
             LIMIT 10"
        );
        foreach ((array) $accounts as $row) {
            $results[] = array(
                'kind' => 'account',
                'contact_id' => 0,
                'account_id' => (int) $row['id'],
                'label' => (string) $row['title'],
                'sub' => trim(implode(' · ', array_filter(array(lang('Ledger account'), trim((string) $row['city']), trim((string) $row['email']), trim((string) $row['phone']))))),
            );
        }
    }

    add_order_json(array('results' => $results, 'number' => local_sale_number_held($user, $q)));
}

// Before the customer is drawn or billed: may the sale still be made to them.
if (($request === '') || ($request === 'state')) {
    local_sale_check_customer($user);
}

/* ---------------------------------------------------------
   GET: the whole screen state, and the recent sales drawer
   --------------------------------------------------------- */
if ($request === 'state') {
    // A screen whose cart was completed while its line was down is shown the
    // sale, not an empty cart.
    $finished = local_sale_finished(is_scalar($_GET['cart_id'] ?? null) ? (int) $_GET['cart_id'] : 0);
    add_order_json(local_sale_payload($user, local_sale_ok('', ($finished !== null) ? array('result' => $finished) : array()), true));
}

// The dates a ticket's line can have.
if ($request === 'event_dates') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
    add_order_json(pg_counter_event_window(is_scalar($_GET['item_id'] ?? null) ? (int) $_GET['item_id'] : 0, $_GET['from'] ?? '', $_GET['limit'] ?? ''));
}

if ($request === 'recent') {
    add_order_json(array('ok' => true, 'html' => local_sale_render_recent($user)));
}

/* ---------------------------------------------------------
   POST: the actions
   --------------------------------------------------------- */
// Every posted field of an action is one value, the quick account's
// included. One posted as an array counts as not given: (int) read an array
// id as 1 (the first item, product, contact or order), (string) wrote
// "Array" with a notice.
pg_request_single_values(array('action', 'cart_id', 'cart_contact_id', 'cart_account_id', 'cart_tax_exempt', 'cart_separate', 'tax_exempt', 'separate', 'credit_seen', 'limit_seen', 'item_id', 'event_date', 'barcode', 'product_id', 'quantity', 'list', 'list_key', 'contact_id', 'account_id', 'title', 'is_person', 'tax_number', 'email', 'phone', 'pay_method', 'pay_till', 'received', 'pay_parts', 'shown_total', 'order_id'));

$action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

if ($action !== '') {
    // Every action changes the cart or completes an order, so the token is
    // checked once, before the dispatch. validate_token_field() answers
    // with an HTML page, so the JSON caller gets the same check by hand.
    if ($ajax) {
        $session_token = (string) ($_SESSION['software']['token'] ?? '');
        $post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
        if (($session_token === '') || !hash_equals($session_token, $post_token)) {
            add_order_json(array('ok' => false, 'code' => 'token', 'message' => lang('Your session has expired. Reload the page and sign in again.')), 403);
        }
    } else {
        validate_token_field();
    }

    // The script names the cart and the customer it shows.
    if ($ajax) {
        local_sale_resume($user, (int) ($_POST['cart_id'] ?? 0), (int) ($_POST['cart_contact_id'] ?? 0), (int) ($_POST['cart_account_id'] ?? 0), (string) ($_POST['cart_tax_exempt'] ?? '') === '1', (string) ($_POST['cart_separate'] ?? '') === '1');
    }

    $item_id = (int) ($_POST['item_id'] ?? 0);

    switch ($action) {
        case 'add_item':
        case 'add_to_cart':
            $res = local_sale_add_item((string) ($_POST['barcode'] ?? ''), (int) ($_POST['product_id'] ?? 0), $_POST['quantity'] ?? '1');
            break;

        // The pasted list: read back alone, or put on the cart.
        case 'read_list':
        case 'add_list':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_list.php');

            if ($action === 'read_list') {
                add_order_json(pg_counter_list_check($_POST['list'] ?? ''));
            }

            $res = pg_counter_list_add($_POST['list'] ?? '', (string) ($_POST['list_key'] ?? ''));
            break;

        case 'set_date':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
            $res = pg_counter_event_set($item_id, (string) ($_POST['event_date'] ?? ''));
            break;

        case 'set_qty':
            $res = local_sale_set_qty($item_id, (string) ($_POST['quantity'] ?? ''));
            break;

        // The screen before this one sent +1 / -1; turned into the absolute
        // figure set_qty takes.
        case 'increase_qty':
        case 'decrease_qty':
            $current = (int) db_value("SELECT quantity FROM order_items WHERE id = '" . $item_id . "' AND order_id = '" . local_sale_order_id() . "' LIMIT 1");
            $res = local_sale_set_qty($item_id, (string) max(0, $current + (($action === 'increase_qty') ? 1 : -1)));
            break;

        case 'remove_item':
            $res = local_sale_set_qty($item_id, '0');
            break;

        case 'clear_cart':
            $res = local_sale_clear_cart();
            break;

        case 'set_customer':
            $res = local_sale_set_customer($user, (int) ($_POST['contact_id'] ?? 0), (int) ($_POST['account_id'] ?? 0));
            break;

        case 'set_separate':
            $res = local_sale_set_separate($user, (string) ($_POST['separate'] ?? '') === '1');
            break;

        case 'clear_customer':
            $res = local_sale_clear_customer();
            break;

        case 'set_tax_exempt':
            $res = local_sale_set_tax_exempt($user, (string) ($_POST['tax_exempt'] ?? '') === '1');
            break;

        case 'quick_account':
            $res = local_sale_quick_account($user, $_POST);
            break;

        case 'complete':
        case 'complete_order':
            $res = local_sale_complete($user, array(
                'cart_id' => (int) ($_POST['cart_id'] ?? 0),
                'pay_method' => (string) ($_POST['pay_method'] ?? ''),
                'pay_till' => (int) ($_POST['pay_till'] ?? 0),
                'received' => (int) ($_POST['received'] ?? 0),
                'pay_parts' => (string) ($_POST['pay_parts'] ?? ''),
                'shown_total' => (string) ($_POST['shown_total'] ?? ''),
                // A form without the script has no second press to ask for.
                'credit_seen' => $ajax ? (string) ($_POST['credit_seen'] ?? '') : true,
                'limit_seen' => $ajax ? (string) ($_POST['limit_seen'] ?? '') : true,
            ));
            break;

        case 'issue_invoice':
            $res = local_sale_issue_invoice($user, (int) ($_POST['order_id'] ?? 0));
            break;

        default:
            $res = local_sale_fail(lang('Invalid action.'));
    }

    // The screen still shows the customer the cart lost.
    if (local_sale_customer_left()) {
        $res['customer_changed'] = true;
    }

    if ($ajax) {
        $payload = local_sale_payload($user, $res, in_array($action, array('set_customer', 'clear_customer', 'quick_account', 'complete', 'complete_order'), true));
        if (isset($res['list'])) {
            $payload['list'] = $res['list'];
        }
        if ($action === 'issue_invoice') {
            $payload['recent'] = local_sale_render_recent($user);
        }
        add_order_json($payload);
    }

    // Without the script: back to the screen, or to the order once it is done.
    if (!$res['ok'] && ($res['message'] !== '')) {
        $liveform->mark_error('error', h($res['message']));
    }

    if (!empty($res['result'])) {
        $liveform_order = new liveform('view_order');
        if (!empty($res['result']['invoice'])) {
            $liveform_order->add_notice(lang(array('string' => 'Invoice {var:1} created.', 'vars' => array(h($res['result']['invoice']['number'])))));
        }
        foreach ($res['result']['warnings'] as $warning) {
            $liveform_order->mark_error('_error', h($warning));
        }
        header('Location: ' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $res['result']['order_id']);
        exit();
    }

    header('Location: ' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_order.php');
    exit();
}

/* ---------------------------------------------------------
   GET: the page
   --------------------------------------------------------- */
$order_id = local_sale_order_id();
$tax_exempt = local_sale_tax_exempt();
$lines = local_sale_lines($order_id, local_sale_price_account(), $tax_exempt);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_event.php');
$agreed_text = local_sale_agreed_text($lines, $user);
$totals = local_sale_totals($lines);
$erp_on = local_sale_erp_on();
$can_erp = local_sale_can_erp($user);
$page_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_order.php';

// The operator who holds the ERP right starts in the document view; everyone
// else only has the till view. The choice is remembered in the browser.
$default_mode = $can_erp ? 'belge' : 'kasa';

$can_record = local_sale_can_record($user);
$methods = local_sale_method_labels($can_record || !$erp_on);
$config = array(
    'url' => $page_url,
    'symbol' => html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    'sign' => pg_money_sign_pattern(),
    // How local_sale_money() writes amounts, for the change and the quick
    // amounts the script formats itself.
    'decimal' => local_sale_number_separators()['decimal'],
    'thousands' => local_sale_number_separators()['thousands'],
    // The currency's smallest unit in hundredths: 100 where it has no
    // decimals, and an amount typed with a fraction is then a whole one.
    'step' => pg_local_order_step(),
    'decimals' => pg_currency_written_decimals(BASE_CURRENCY_CODE),
    'erp' => $erp_on,
    'canErp' => $can_erp,
    'defaultMode' => $default_mode,
    'cartId' => $order_id,
    'customer' => local_sale_customer(),
    'taxExempt' => $tax_exempt,
    'credit' => local_sale_credit_note($user, $totals),
    'limit' => local_sale_limit_note($order_id),
    'total' => (int) $totals['gross'],
    'drawerUrl' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/get_erp_drawer.php',
    'methods' => $methods,
    'rounding' => pg_cash_rounding_here(BASE_CURRENCY_CODE),
    'i18n' => array(
        'thousandths' => pg_currency_thousandths_note(),
        'cashToTake' => lang('Cash to take: {var:1} (rounded)'),
        'ready' => lang('Scanner ready — scan wherever the cursor is'),
        'working' => lang('Working…'),
        'noProducts' => lang('No products found.'),
        'typeMore' => lang('Type one more letter'),
        'noProductsEnter' => lang('No product found. Enter reads the text as a barcode.'),
        'inStock' => lang('In stock: {var:1}'),
        'outOfStock' => lang('Out of stock'),
        'qtyInvalid' => lang('The quantity must be a whole number from 1 to 9999.'),
        'vatIncluded' => local_sale_till_price_label($tax_exempt),
        'noCustomers' => lang('No customers found.'),
        'customerPlaceholder' => $erp_on ? lang('Name, company, e-mail, phone or account') : lang('Name, company, e-mail or phone'),
        'newAccount' => lang('Open a new account: “{var:1}”'),
        'newAccountEmpty' => lang('Open a new account'),
        'cancel' => lang('Cancel'),
        'change' => lang('Change due'),
        'short' => lang('Short'),
        'cashShort' => pg_local_order_cash_short_text('{var:1}', $can_record),
        'walkinOwes' => lang('No customer is picked: what is left unpaid is written to the walk-in account and names nobody. Pick a customer to record who owes it.'),
        'exact' => lang('Exact'),
        'complete' => lang('Complete the sale'),
        'completing' => lang('Completing…'),
        'cartTotal' => lang('Cart total: {var:1}'),
        'badAnswer' => lang('The server sent an answer the screen cannot read. The cart was reloaded; check it and try again.'),
        'behind' => lang('The connection dropped, so the last entry may already be in the cart. Scan nothing more: the cart is loaded again as soon as the site answers.'),
        'offline' => lang('The connection dropped. The cart was reloaded; check it and try again.'),
        'session' => lang('Your session has expired. Reload the page and sign in again.'),
        'reload' => lang('Reload'),
        'searchFailed' => lang('The search did not answer. Try again.'),
        'loadFailed' => lang('The details could not be loaded.'),
        'loading' => lang('Loading...'),
        'splitRest' => lang('{var:1} left on the account'),
        'splitPaid' => lang('The parts cover the total.'),
        'splitOver' => lang('The parts add up to more than the total.'),
        'splitEmpty' => lang('Enter the amount of at least one part.'),
    ),
);

// The ERP card is on the commerce settings screen, which admits role < 3 only.
$output_can_settings = $can_erp && ((int) $user['role'] < 3);

// The account drawer of the ERP lists, reused for "Account summary".
if ($can_erp) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
}

echo
    pg_page_shell(
        array(
            'title'         => lang('Add Local Order'),
            'extra classes' => 'product pg-measure-edit',
            'icon'          => 'store',
            'heading'       => lang('Add Local Order'),
            'heading_description' => lang('Scan a barcode or search for a product; complete the sale in one step.'),
            'cancel' => array('enable' => 'true', 'url' => 'view_orders.php'),
            'breadcrumb' => array(
                array('label' => lang('Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
                array('label' => lang('Add Local Order')),
            ),
        )
    ) . '

    <main class="container-fluid mb-12" id="content">
        ' . $liveform->get_messages() . '

        <div class="pg-sale" id="pg_sale" data-mode="' . $default_mode . '">
            <script>
                // The view is picked before the first paint, so the page does
                // not flash the other view and then switch.
                (function () {
                    var root = document.getElementById("pg_sale");
                    try {
                        var saved = window.localStorage.getItem("pg_sale_mode");
                        if ((saved === "kasa") || ((saved === "belge") && ' . ($can_erp ? 'true' : 'false') . ')) {
                            root.setAttribute("data-mode", saved);
                        }
                    } catch (e) {}
                })();
            </script>

            <div class="pg-toolbar" id="button_bar">
                <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" id="pg_sale_recent_btn"><i class="bi bi-clock-history" aria-hidden="true"></i><span class="pg-sale-lbl">' . lang('Recent sales') . '</span></button>
                <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" id="pg_sale_clear_btn"' . (($totals['count'] > 0) ? '' : ' disabled') . '><i class="bi bi-cart-x" aria-hidden="true"></i><span class="pg-sale-lbl">' . lang('Empty the cart') . '</span></button>
                <div class="pg-toolbar-grow small fg-secondary text-truncate" id="pg_sale_info"></div>'
                . ($can_erp ? '
                <div class="pg-sale-switch" role="group" aria-label="' . h(lang('View')) . '">
                    <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-mode="kasa" title="' . h(lang('Till view: prices with VAT, change, large controls')) . '"><i class="bi bi-shop" aria-hidden="true"></i><span class="pg-sale-lbl">' . lang('Till') . '</span></button>
                    <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-mode="belge" title="' . h(lang('Document view: VAT breakdown, account and due date')) . '"><i class="bi bi-journal-text" aria-hidden="true"></i><span class="pg-sale-lbl">' . lang('Document') . '</span></button>
                </div>' : '') . '
                <div class="pg-menu-wrap">
                    <button type="button" class="pg-icon-button no-submit" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
                    <ul class="menu pg-menu-end">
                        <li><button type="button" class="menu-item pg-link-body-emphasis no-submit" data-sale-keys><i class="bi bi-keyboard me-3" aria-hidden="true"></i>' . lang('Keyboard shortcuts') . '</button></li>
                        <li><button type="button" class="menu-item pg-link-body-emphasis d-flex align-items-center no-submit" data-sale-sound><i class="bi bi-volume-up me-3" aria-hidden="true"></i>' . lang('Error sound') . '<i class="bi bi-check2 ms-auto ps-5" id="pg_sale_sound_tick" aria-hidden="true"></i></button></li>'
                        . ($output_can_settings ? '
                        <li><hr class="menu-divider"></li>
                        <li><a class="menu-item pg-link-body-emphasis" href="' . h(pg_settings_link('accounting', 'pgset-erp-sales')) . '"><i class="bi bi-gear me-3" aria-hidden="true"></i>' . lang('Sales settings') . '</a></li>' : '') . '
                    </ul>
                </div>
            </div>

            <div class="row g-5">

                <section class="col-12 lg:col-8 2xl:col-9 order-1" aria-label="' . h(lang('Sale')) . '">
                    <div class="card pg-sale-entry">
                        <div class="card-body">
                            <div class="pg-sale-field">
                                <div class="d-flex justify-content-between align-items-center">
                                    <label class="form-label" for="pg_sale_product">' . lang('Product') . '</label>
                                    <button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" style="margin-block:-6px 0" id="pg_sale_list_btn"><i class="bi bi-clipboard-check" aria-hidden="true"></i>' . lang('Paste a list') . '</button>
                                </div>
                                <div class="pg-sale-ig form-control" id="pg_sale_product_group">
                                    <span class="pg-sale-ig-icon" aria-hidden="true"><i class="bi bi-upc-scan"></i></span>
                                    <input type="text" id="pg_sale_product" autocomplete="off" spellcheck="false"
                                        role="combobox" aria-expanded="false" aria-controls="pg_sale_results" aria-autocomplete="list"
                                        aria-describedby="pg_sale_product_foot"
                                        placeholder="' . h(lang('Barcode or product')) . '">
                                    <label class="pg-sale-mult" title="' . h(lang('Quantity for the next product')) . '"><span aria-hidden="true">×</span><input type="text" inputmode="numeric" autocomplete="off" id="pg_sale_qty" value="1" aria-label="' . h(lang('Quantity for the next product')) . '"></label>
                                    <button type="button" class="btn btn-solid theme-primary no-submit" id="pg_sale_add">' . lang('Add') . '</button>
                                </div>
                                <div class="pg-sale-foot" id="pg_sale_product_foot"></div>
                                <div class="pg-sale-results" id="pg_sale_results" role="listbox" aria-label="' . h(lang('Products')) . '" hidden></div>
                            </div>
                            <div class="pg-sale-field">
                                <span class="form-label" id="pg_sale_customer_label">' . lang('Customer') . '</span>
                                <div id="pg_sale_customer" aria-labelledby="pg_sale_customer_label">' . local_sale_render_customer($user) . '</div>
                                <div class="small fg-secondary mt-1" id="pg_sale_agreed"' . (($agreed_text !== '') ? '' : ' hidden') . '>' . h($agreed_text) . '</div>
                                <div id="pg_sale_tax_exempt">' . local_sale_render_tax_exempt() . '</div>
                            </div>
                        </div>
                    </div>

                    <div class="card pg-sale-cart mt-5">
                        <div class="card-header">
                            <h2 class="pg-sale-ch pg-title-section">' . lang('Cart') . '</h2>
                            <span class="small fg-secondary" id="pg_sale_count">' . h(local_sale_count_text($totals)) . '</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table mb-0 pg-sale-table">
                                <thead id="pg_sale_head"' . (($totals['count'] > 0) ? '' : ' hidden') . '>
                                    <tr>
                                        <th class="pg-sale-c-thumb pg-kasa"><span class="visually-hidden">' . lang('Image') . '</span></th>
                                        <th class="pg-sale-c-no pg-belge">#</th>
                                        <th>' . lang('Product') . '</th>
                                        <th>' . lang('Qty') . '</th>
                                        <th class="text-end pg-sale-c-unit">' . lang('Unit price') . '<small class="pg-kasa-inline" data-sale-price-label>' . h(local_sale_till_price_label($tax_exempt)) . '</small><small class="pg-belge-inline">' . h(local_sale_tax_label('excluding')) . '</small></th>
                                        <th class="text-end pg-belge">' . h(local_sale_tax_label('tax')) . '</th>
                                        <th class="text-end pg-belge">' . h(local_sale_tax_label('amount')) . '</th>
                                        <th class="text-end">' . lang('Amount') . '<small class="pg-kasa-inline" data-sale-price-label>' . h(local_sale_till_price_label($tax_exempt)) . '</small><small class="pg-belge-inline">' . h(local_sale_tax_label('excluding')) . '</small></th>
                                        <th><span class="visually-hidden">' . lang('Remove') . '</span></th>
                                    </tr>
                                </thead>
                                <tbody id="pg_sale_rows">' . local_sale_render_rows($lines) . '</tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!--
                    The status column. It departs from the house pattern in one
                    place, on purpose: the primary button sits here, under the
                    total, not in a save bar at the foot of the page. At a till
                    the total and the button that takes it are read together and
                    have to stay in view while the operator scans; a bar at the
                    bottom would pull them apart. Below lg, where the column drops
                    under the cart, the save bar (order-3) comes back.

                    Stickiness sits on the box inside the column, not on the column.
                -->
                <aside class="col-12 lg:col-4 2xl:col-3 order-2" aria-label="' . h(lang('Summary and payment')) . '">
                    <div class="pg-sale-status" id="pg_sale_status">
                        <div id="pg_sale_done" hidden></div>
                        <div class="card pg-card" id="pg_sale_summary_card">
                            <div class="card-header pg-belge"><h2 class="pg-sale-ch pg-title-status">' . lang('Summary') . '</h2></div>
                            <div id="pg_sale_summary">' . local_sale_render_summary($totals, $tax_exempt) . '</div>
                        </div>
                        ' . local_sale_render_pay($user) . '
                        <div id="pg_sale_ledger">' . local_sale_render_ledger($user) . '</div>
                    </div>
                </aside>

                <div class="col-12 order-3 position-sticky lg:d-none pg-sale-savebar" id="pg_sale_savebar" hidden>
                    <div class="pg-sale-savebar-in">
                        <div class="pg-sale-savebar-text"><b id="pg_sale_bar_total"></b><small id="pg_sale_bar_how"></small></div>
                        <button type="button" class="btn btn-solid theme-success rounded-pill px-5 no-submit" id="pg_sale_bar_go"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>' . lang('Complete the sale') . '</button>
                    </div>
                </div>

            </div>

            <div class="visually-hidden" aria-live="polite" aria-atomic="true" id="pg_sale_live"></div>
        </div>

        <dialog class="drawer drawer-end pg-sale-recent" id="pg_sale_recent" aria-labelledby="pg_sale_recent_title">
            <div class="drawer-header border-bottom">
                <h5 class="drawer-title" id="pg_sale_recent_title">' . lang('Recent Local Sales') . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="drawer-body p-0" id="pg_sale_recent_body"></div>
            <div class="drawer-footer justify-content-start small"><a href="view_orders.php" class="pg-link-body-emphasis">' . lang('All orders') . ' <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
        </dialog>

        <dialog class="dialog pg-dialog-centered" id="pg_sale_keys" aria-labelledby="pg_sale_keys_title">
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="pg_sale_keys_title">' . lang('Keyboard shortcuts') . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <dl class="pg-sale-keys">
                            <dt><kbd>F2</kbd></dt><dd>' . lang('Go to the product box') . '</dd>
                            <dt><kbd>F4</kbd></dt><dd>' . lang('Pick the customer') . '</dd>
                            <dt><kbd>F9</kbd> <kbd>Ctrl+Enter</kbd></dt><dd>' . lang('Complete the sale') . '</dd>
                            <dt><kbd>↑</kbd> <kbd>↓</kbd> <kbd>Enter</kbd></dt><dd>' . lang('Move through the results and add') . '</dd>
                            <dt><kbd>Esc</kbd></dt><dd>' . lang('Close the results') . '</dd>
                            <dt><kbd>Enter</kbd></dt><dd>' . lang('Start a new sale once one is complete') . '</dd>
                        </dl>
                    </div>
        </dialog>

        <dialog class="dialog pg-dialog-centered" id="pg_sale_list" aria-labelledby="pg_sale_list_title">
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="pg_sale_list_title">' . lang('Add a list of products') . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <label class="form-label" for="pg_sale_list_text">' . lang('Codes and quantities') . '</label>
                        <textarea class="form-control font-monospace" id="pg_sale_list_text" rows="8" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="pg_sale_list_help"></textarea>
                        <div class="form-text" id="pg_sale_list_help">' . h(lang(array('string' => 'One line for each product: its code or barcode, then its quantity, for example: AB-1200; 3. A list copied from a sheet works too. A quantity left out is 1.'))) . '</div>
                        <div class="mt-5" id="pg_sale_list_result" role="status" tabindex="-1" style="outline:0"></div>
                    </div>
                    <div class="dialog-footer">
                        <button type="button" class="pg-button pg-button-ghost no-submit" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                        <button type="button" class="pg-button pg-button-fill no-submit" id="pg_sale_list_check">' . lang('Check the list') . '</button>
                        <button type="button" class="pg-button pg-button-fill no-submit" id="pg_sale_list_add" hidden>' . lang('Add to cart') . '</button>
                    </div>
        </dialog>

        ' . ((defined('CALENDARS') && CALENDARS) ? pg_counter_event_dialog() : '') . '
        <dialog class="dialog pg-dialog-centered dialog-sm" id="pg_sale_clear" aria-labelledby="pg_sale_clear_title" data-pg-question>
                    <div class="dialog-header"><h5 class="dialog-title" id="pg_sale_clear_title">' . lang('Empty the cart?') . '</h5></div>
                    <div class="dialog-body small">' . lang('Every line leaves the cart. Nothing has left the stock yet, so nothing is put back.') . '</div>
                    <div class="dialog-footer">
                        <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                        <button type="button" class="btn btn-sm btn-outline theme-warning no-submit" id="pg_sale_clear_go"><i class="bi bi-cart-x me-1" aria-hidden="true"></i>' . lang('Empty the cart') . '</button>
                    </div>
        </dialog>'

        . ($can_erp ? '
        <dialog class="dialog pg-dialog-centered" id="pg_sale_account_modal" aria-labelledby="pg_sale_account_title">
                <form class="d-contents disable_shortcut" id="pg_sale_account_form" data-pg-no-curtain novalidate>
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="pg_sale_account_title">' . lang('New account') . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <p class="small fg-secondary">' . lang('Only the name is needed. Whatever the buyer does not give now, the ERP manager completes on the card later.') . '</p>
                        <div class="btn-group btn-group-sm mb-5" role="group" aria-label="' . h(lang('Taxpayer type')) . '">
                            <input type="radio" class="btn-check" name="is_person" id="pg_sale_acc_person" value="1" checked>
                            <label class="btn btn-outline theme-secondary" for="pg_sale_acc_person"><i class="bi bi-person me-1" aria-hidden="true"></i>' . lang('Person') . '</label>
                            <input type="radio" class="btn-check" name="is_person" id="pg_sale_acc_company" value="0">
                            <label class="btn btn-outline theme-secondary" for="pg_sale_acc_company"><i class="bi bi-building me-1" aria-hidden="true"></i>' . lang('Company') . '</label>
                        </div>
                        <div class="mb-5">
                            <label class="form-label" for="pg_sale_acc_title">' . lang('Name and surname, or company name') . '</label>
                            <input type="text" class="form-control" id="pg_sale_acc_title" name="title" maxlength="255" required autocomplete="off">
                            <div class="invalid-feedback" data-sale-error="title"></div>
                        </div>
                        <div class="row g-3">
                            <div class="sm:col-6">
                                <label class="form-label" for="pg_sale_acc_phone">' . lang('Phone') . '</label>
                                <input type="tel" class="form-control" id="pg_sale_acc_phone" name="phone" maxlength="50" autocomplete="off">
                            </div>
                            <div class="sm:col-6">
                                <label class="form-label" for="pg_sale_acc_email">' . lang('Email') . '</label>
                                <input type="email" class="form-control" id="pg_sale_acc_email" name="email" maxlength="255" autocomplete="off">
                                <div class="invalid-feedback" data-sale-error="email"></div>
                            </div>
                        </div>
                        <div class="mt-5">
                            <label class="form-label" for="pg_sale_acc_tax">' . h((pg_erp_store_country() === 'TR') ? lang('VKN / TCKN') : lang('Tax number')) . ' <span class="fg-secondary fw-normal">(' . lang('optional') . ')</span></label>
                            <input type="text" class="form-control" id="pg_sale_acc_tax" name="tax_number"' . ((pg_erp_store_country() === 'TR') ? ' inputmode="numeric" maxlength="11"' : ' maxlength="32"') . ' autocomplete="off">
                            <div class="invalid-feedback" data-sale-error="tax_number"></div>
                        </div>
                    </div>
                    <div class="dialog-footer">
                        <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                        <button type="submit" class="pg-button pg-button-fill no-submit" id="pg_sale_account_go">' . lang('Open and pick') . '</button>
                    </div>
                </form>
        </dialog>
        ' . erp_drawer_markup('account') : '') . '

        <script type="application/json" id="pg_sale_config">' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>
    </main>

    ' . output_footer() . '

    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typed_amount.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . '"></script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/add_order.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/add_order.js') . '"></script>
';

$liveform->remove_form();
?>
