<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * New cart quote: up to ten products with their quantities, optionally for a
 * contact, with the last day its link works (includes/fn/cart_quotes.php).
 * After saving, the link is shown once on the cart quote list: only its hash
 * is kept.
 *
 *   GET ?request=products&q=...   products for the product boxes
 *   GET ?request=contacts&q=...   contacts for the customer box, found with
 *                                 the ERP on by their linked account too
 *   GET ?contact_id=N             the customer box filled in
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');

/** The product rows the form shows. */
define('ADD_CART_QUOTE_ROWS', 10);

// With the ERP on a contact is read with the title of its account, the one
// Create Order bills to.
$erp_tables = local_sale_erp_on();

$request = is_string($_GET['request'] ?? null) ? $_GET['request'] : '';

// The boxes' searches answer in JSON, a refusal too.
if ($request !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');

    if (!USER_LOGGED_IN || !defined('USER_MANAGE_ECOMMERCE') || (USER_MANAGE_ECOMMERCE !== true)) {
        http_response_code(403);
        echo json_encode(array('results' => array()));
        exit();
    }

    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $results = array();

    if ($q !== '') {
        $like = e(escape_like(mb_substr($q, 0, 100)));

        if ($request === 'products') {
            foreach ((array) db_items("SELECT id, name, short_description FROM products
                WHERE enabled = '1' AND selection_type != 'donation'
                    AND " . pg_product_search_sql($q) . "
                ORDER BY " . pg_product_search_order_sql($q) . "short_description, name LIMIT 20") as $row) {
                $results[] = array('id' => (int) $row['id'], 'text' => pg_product_pair_name($row['name'], $row['short_description']));
            }
        } elseif ($request === 'contacts') {
            // A person with the user role finds only the contacts of their
            // contact groups: each hit shows a name, an e-mail address and a phone.
            $scope = pg_cart_quote_contact_scope_sql(defined('USER_ROLE') ? (int) USER_ROLE : 3, defined('USER_ID') ? (int) USER_ID : 0, 'contacts.id');

            $rows = (array) db_items("SELECT id, first_name, last_name, company, email_address, mobile_phone, business_phone, home_phone, business_country FROM contacts
                WHERE (first_name LIKE '%" . $like . "%' OR last_name LIKE '%" . $like . "%'
                    OR CONCAT(first_name, ' ', last_name) LIKE '%" . $like . "%'
                    OR company LIKE '%" . $like . "%' OR email_address LIKE '%" . $like . "%'" . pg_email_search_or_sql(array('email_address'), $q) . pg_phone_search_or_sql(array('mobile_phone', 'business_phone', 'home_phone'), $q)
                    . ($erp_tables ? erp_tax_number_search_or_sql('contacts.tax_number', $q) . local_sale_account_or_sql('contacts.id', $q) : '') . ")" . $scope . "
                ORDER BY last_name, first_name LIMIT 20");
            $accounts = $erp_tables ? array_column(pg_contact_account_titles(array_column($rows, 'id'), true), 'title', 'contact_id') : array();

            foreach ($rows as $row) {
                $row['account_title'] = $accounts[(int) $row['id']] ?? '';
                $results[] = array('id' => (int) $row['id'], 'text' => add_cart_quote_contact_text($row, $q));
            }
        }
    }

    echo json_encode(array('results' => $results), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}

$user = validate_user();
validate_ecommerce_access($user);

if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
    output_error(lang('E-commerce is not enabled on this site.'));
}

if (!pg_cart_quotes_ready()) {
    output_error(lang('Cart quotes are not installed yet: the database has to be updated first.'));
}

/**
 * A contact as the customer box names it: its name (pg_contact_heading_name())
 * the e-mail address, unless that is the name already, the phone number of a
 * contact without an address or one found by its number, and the ERP account
 * it is linked to, unless that is its name or company.
 *
 * @param array  $row   contacts row, with account_title when the ERP is on
 * @param string $typed the search box
 * @return string
 */
function add_cart_quote_contact_text($row, $typed = '')
{
    $name = pg_contact_heading_name($row);
    $email = trim((string) $row['email_address']);

    $phone = (($email === '') || (pg_phone_search_digits($typed) !== ''))
        ? pg_phone_search_shown($row, array('mobile_phone', 'business_phone', 'home_phone'), $typed)
        : '';
    $account = local_sale_contact_account_text($row['account_title'] ?? '', array($name, trim((string) $row['company'])));

    return (($name !== '') ? $name : '#' . (int) $row['id'])
        . ((($email !== '') && ($email !== $name)) ? ' · ' . $email : '')
        . (($phone !== '') ? ' · ' . $phone : '')
        . (($account !== '') ? ' · ' . $account : '');
}

/**
 * One Summary row of the status column: a label and the value the script
 * keeps up to date.
 *
 * @param string $label  The label, plain text
 * @param string $id     The id of the value
 * @param string $value  The value, plain text
 * @param bool   $last   False draws the line under the row
 * @return string
 */
function add_cart_quote_summary_row($label, $id, $value, $last)
{
    return '
                                <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                    <dt class="fw-normal">' . h($label) . '</dt>
                                    <dd class="mb-0 fw-bold text-end text-break" id="' . h($id) . '">' . h($value) . '</dd>
                                </div>';
}

$liveform = new liveform('add_cart_quote');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();
    pg_request_refuse_lists($liveform, 'add_cart_quote.php');

    // Sent again because the answer was lost: the first quote opens. Its link
    // is shown once, and whoever never saw it is told how to get another.
    if (pg_form_saved_once_find($_SESSION['software']['forms_saved_once'] ?? null, 'add_cart_quote', $_POST) !== null) {
        (new liveform('view_cart_quotes'))->add_notice(h(lang('If you did not copy the link of this cart quote, press New link: it makes a link that works in place of the first one.')));
    }

    pg_form_saved_once_open('add_cart_quote');
    $liveform->add_fields_to_session();

    $lines = array();

    for ($row = 1; $row <= ADD_CART_QUOTE_ROWS; $row++) {
        $product = $liveform->get_field_value('product_' . $row);

        // A row left empty is no line; a chosen product's quantity is
        // checked on its own box, so the row with the wrong one is marked.
        if ((string) $product !== '') {
            $quantity = trim((string) $liveform->get_field_value('quantity_' . $row));

            if (!pg_cart_quote_quantity_valid($quantity)) {
                $liveform->mark_error('quantity_' . $row, h(lang(array(
                    'string' => 'Product {var:1}: enter a whole quantity from 1 to {var:2}.',
                    'vars'   => array($row, PG_CART_QUOTE_MAX_QUANTITY)))));
            }

            $lines[] = array('product_id' => (string) $product, 'quantity' => $quantity);
        }
    }

    $until = pg_cart_quote_until(prepare_form_data_for_input((string) $liveform->get_field_value('valid_until'), 'date'));
    $contact = is_scalar($liveform->get_field_value('contact_id')) ? (int) $liveform->get_field_value('contact_id') : 0;

    if ($until === null) {
        $liveform->mark_error('valid_until', h(lang('Enter a valid date.')));
    }

    // The contact, the last day and the products meet the checks the API's
    // POST /cart-quotes meets too (pg_cart_quote_create_check()).
    if (!$liveform->check_form_errors()) {
        $result = pg_cart_quote_create($contact, $lines, (int) $until, (int) $user['id'], $user);

        if ($result['ok']) {
            log_activity(lang(array('string' => 'cart quote {var:1} was created', 'vars' => '#' . $result['id'])));
            $liveform->remove_form();

            $list = new liveform('view_cart_quotes');
            $list->add_notice(h(lang('The cart quote was saved. Copy its link now: it is not shown again.'))
                . pg_cart_quote_link_html(pg_cart_quote_url($result['token'])));

            pg_form_saved_once_remember('add_cart_quote', PATH . SOFTWARE_DIRECTORY . '/view_cart_quotes.php?id=' . (int) $result['id'], 'view_cart_quotes');

            go(PATH . SOFTWARE_DIRECTORY . '/view_cart_quotes.php' . (($contact > 0) ? '?contact_id=' . $contact : ''));
        }

        $liveform->mark_error(in_array($result['field'], array('contact_id', 'valid_until'), true) ? $result['field'] : '_error', h($result['error']));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/add_cart_quote.php');
}

// The first visit: the contact the screen was opened for, and the default
// last day.
if (!$liveform->field_in_session('valid_until')) {
    $liveform->set('valid_until', prepare_form_data_for_output(date('Y-m-d', strtotime('+' . PG_CART_QUOTE_DEFAULT_DAYS . ' days')), 'date'));

    // Each quantity starts at one; after a refusal the boxes show what was
    // sent, an emptied one included.
    for ($row = 1; $row <= ADD_CART_QUOTE_ROWS; $row++) {
        $liveform->set('quantity_' . $row, '1');
    }

    $given = is_scalar($_GET['contact_id'] ?? null) ? (int) $_GET['contact_id'] : 0;

    if ($given > 0) {
        $liveform->set('contact_id', $given);
    }
}

// A chosen contact or product is drawn as the box's selected option.
$selected = function ($value, $text) {
    return ((string) $value !== '') ? '<option value="' . h((string) $value) . '" selected>' . h($text) . '</option>' : '';
};

$contact_value = (int) $liveform->get_field_value('contact_id');
$contact_row = ($contact_value > 0) ? db_item("SELECT id, first_name, last_name, company, email_address, mobile_phone, business_phone, home_phone, business_country" . $account_column . " FROM contacts WHERE contacts.id = '" . $contact_value . "'" . pg_cart_quote_contact_scope_sql($user['role'], $user['id'], 'contacts.id')) : null;

// The back arrow, Cancel and the breadcrumb go where Save goes: the list of
// the chosen contact's quotes.
$back = 'view_cart_quotes.php' . (is_array($contact_row) ? '?contact_id=' . (int) $contact_row['id'] : '');

$output_rows = '';
$chosen_products = 0;
$chosen_quantity = 0;

for ($row = 1; $row <= ADD_CART_QUOTE_ROWS; $row++) {
    $product_value = (int) $liveform->get_field_value('product_' . $row);
    $product_row = ($product_value > 0) ? db_item("SELECT id, name, short_description FROM products WHERE id = '" . $product_value . "'") : null;
    $quantity = (string) $liveform->get_field_value('quantity_' . $row);

    if (is_array($product_row)) {
        $chosen_products++;
        $chosen_quantity += max(0, (int) $quantity);
    }

    $output_rows .= '
                    <div class="row g-5 mb-5">
                        <div class="col-8 md:col-6">
                            <select class="form-control" id="product_' . $row . '" name="product_' . $row . '" aria-label="' . h(lang(array('string' => 'Product {var:1}', 'vars' => $row))) . '" data-pg-combobox data-pg-source="add_cart_quote.php?request=products" data-pg-min-length="2" data-placeholder="' . h(lang('Search for a product')) . '">
                                <option value=""></option>
                                ' . (is_array($product_row) ? $selected($product_row['id'], pg_product_pair_name($product_row['name'], $product_row['short_description'])) : '') . '
                            </select>
                        </div>
                        <div class="col-4 md:col-3">
                            <input class="form-control' . ($liveform->check_field_error('quantity_' . $row) ? ' is-invalid' : '') . '" type="number" min="1" max="' . PG_CART_QUOTE_MAX_QUANTITY . '" step="1" id="quantity_' . $row . '" name="quantity_' . $row . '" value="' . h($quantity) . '" aria-label="' . h(lang(array('string' => 'Quantity {var:1}', 'vars' => $row))) . '">
                        </div>
                    </div>';
}

echo
    pg_page_shell(array(
        'title'               => lang('New cart quote'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('New cart quote'),
        'heading_description' => lang('The link puts these products into the customer\'s cart at the store\'s prices on the day it is used.'),
        'cancel'              => array('enable' => 'true', 'url' => $back, 'title' => lang('Cart quotes')),
        'breadcrumb'          => array(
            array('label' => lang('Cart quotes'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $back),
            array('label' => lang('New cart quote')),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <form action="add_cart_quote.php" method="post" id="cart_quote_form">
        ' . get_token_field() . pg_form_saved_once_field() . '
        <div class="row mt-7">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Customer')) . '</h2>
                    <div class="card-body pt-0">
                        <div class="row">
                        <div class="col-12 pg-field-span-6">
                        <label class="form-label visually-hidden" for="contact_id">' . h(lang('Customer')) . '</label>
                        <select class="form-control' . ($liveform->check_field_error('contact_id') ? ' is-invalid' : '') . '" id="contact_id" name="contact_id" aria-describedby="contact_id_help" data-pg-combobox data-pg-source="add_cart_quote.php?request=contacts" data-pg-min-length="2" data-placeholder="' . h(lang('Search for a contact')) . '">
                            <option value=""></option>
                            ' . (is_array($contact_row) ? $selected($contact_row['id'], add_cart_quote_contact_text($contact_row)) : '') . '
                        </select>
                        <div id="contact_id_help" class="form-text">' . h(lang('Optional. The link never shows whom the quote was made for.')) . '</div>
                        </div>
                        </div>
                    </div>
                </div>
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Products and quantities')) . '</h2>
                    <div class="card-body pt-0">
                        <!-- Each box has its own aria-label; the captions are for the eye. -->
                        <div class="row g-5 mb-3" aria-hidden="true">
                            <div class="col-8 md:col-6 form-label mb-0">' . h(lang('Product')) . '</div>
                            <div class="col-4 md:col-3 form-label mb-0">' . h(lang('Quantity')) . '</div>
                        </div>
                        ' . $output_rows . '
                        <div class="form-text">' . h(lang('A product that is disabled, out of stock or outside its minimum and maximum when the link is used is left out or adjusted in the cart.')) . '</div>
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Validity')) . '</h2>
                        <div class="card-body pt-0">
                            <label class="form-label" for="valid_until">' . h(lang('Valid until')) . '</label>
                            ' . $liveform->output_field(array('type' => 'text', 'id' => 'valid_until', 'name' => 'valid_until', 'class' => 'form-control', 'size' => '10', 'maxlength' => '10', 'aria-describedby' => 'valid_until_help', 'data-pg-date' => '')) . '
                            <div id="valid_until_help" class="form-text">' . h(lang('The link works through this day. Leave it empty for a link without an end.')) . '</div>
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Summary')) . '</h2>
                        <div class="card-body pt-0">
                            <dl class="mb-0">'
                                . add_cart_quote_summary_row(lang('Customer'), 'cart_quote_summary_customer', is_array($contact_row) ? add_cart_quote_contact_text($contact_row) : lang('Not chosen'), false)
                                . add_cart_quote_summary_row(lang('Products'), 'cart_quote_summary_products', (string) $chosen_products, false)
                                . add_cart_quote_summary_row(lang('Total quantity'), 'cart_quote_summary_quantity', (string) $chosen_quantity, false)
                                . add_cart_quote_summary_row(lang('Valid until'), 'cart_quote_summary_until', ((string) $liveform->get_field_value('valid_until') !== '') ? (string) $liveform->get_field_value('valid_until') : lang('No end'), true) . '
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <a class="btn my-1 btn-outline theme-secondary" href="' . h($back) . '"><span class="pg-btn-label">' . h(lang('Cancel')) . '</span></a>
                            <button type="submit" data-pg-save-shortcut class="btn my-1 btn-solid theme-primary"><span class="bi bi-link-45deg me-3" aria-hidden="true"></span><span class="pg-btn-label">' . h(lang('Save and make the link')) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
    <script>
        // The Summary follows the boxes: the chosen customer, how many
        // product boxes hold a product and their quantities, the last day.
        // jQuery hears both native changes and a pick of the date picker.
        (function () {
            var form = document.getElementById("cart_quote_form");
            var rows = ' . ADD_CART_QUOTE_ROWS . ';
            var texts = ' . json_encode(array('none' => lang('Not chosen'), 'no_end' => lang('No end')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';
            function text(id, value) { document.getElementById(id).textContent = value; }
            function update() {
                var contact = document.getElementById("contact_id");
                var option = contact.options[contact.selectedIndex];
                text("cart_quote_summary_customer", (contact.value !== "" && option) ? option.text.trim() : texts.none);
                var products = 0, quantity = 0;
                for (var n = 1; n <= rows; n++) {
                    if (document.getElementById("product_" + n).value !== "") {
                        products++;
                        var amount = parseInt(document.getElementById("quantity_" + n).value, 10);
                        quantity += (amount > 0) ? amount : 0;
                    }
                }
                text("cart_quote_summary_products", String(products));
                text("cart_quote_summary_quantity", String(quantity));
                var until = document.getElementById("valid_until").value.trim();
                text("cart_quote_summary_until", (until !== "") ? until : texts.no_end);
            }
            jQuery(form).on("change input", update);
        })();
    </script>
</main>
' . get_date_picker_format() . pg_fields_script() . output_footer();

$liveform->remove_form();
