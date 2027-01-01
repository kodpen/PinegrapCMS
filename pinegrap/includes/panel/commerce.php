<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the store: storefront endpoints, orders, product status,
 * barcodes and offers.
 *
 *   get_installment_options      the checkout's installment table (Iyzipay)
 *   eo_get_installments          the express order widget's installment
 *                                table (Iyzipay)
 *   eo_default_tree              the express order widget's default layout,
 *                                for the designer
 *   eo_required_sections         the express order widget's required
 *                                sections, for the designer
 *   add_to_cart                  adds a product to the visitor's cart
 *   delete_order                 deletes an order
 *   erp_refund_preview           what a card refund chosen by line comes to,
 *                                for the order screen's refund dialog
 *   get_attributes_for_product   a catalog detail widget's attribute list
 *                                drawn for one variant
 *   get_cross_sell_items         products ordered together with the given
 *                                ones
 *   get_cross_sell_for_product   cross-sell items for one product,
 *                                same-group fallback
 *   get_quantity_prices_for_product  a catalog detail widget's "Quantity
 *                                prices" box drawn for one variant
 *   get_delivery_date            the delivery date of a shipping method
 *   get_product                  one product, for the storefront
 *   get_shipping_methods         the shipping methods and their rates for an
 *                                address
 *   update_order                 updates an order
 *   update_product_status        enables or disables products
 *   update_product_group_status  enables or disables product groups
 *   getproductlist               the product groups and their products
 *   get_unselected_products      the products a product group does not hold
 *                                yet
 *   product_insights             the figures of Edit Product's Performance
 *                                card for one period, kept ten minutes
 *   get_product_barcodes         the barcodes of a product
 *   generate_product_barcode     a unique barcode for a product (not saved)
 *   save_product_barcode         adds a barcode to a product
 *   delete_product_barcode       deletes one barcode
 *   bulk_assign_barcodes         assigns barcodes to the chosen products
 *   save_barcode_template        the barcode label template
 *   product_name_check           the product that already holds a product
 *                                code, for the product screen's code field
 *   offer_editor                 the offer editor (edit_offer_f.php)
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

/**
 * What get_installment_options answers the installment boxes of a
 * custom checkout layout: for 2, 3, 6, 9 and 12 installments the monthly and
 * total amount, whether the card has that count, and what it adds to the
 * price. Every value is '0' for a count past $limit or without both amounts
 * in iyzico's reply.
 *
 * @param array|null       $detail pg_payment_iyzico_installment_detail()
 * @param string|int|float $price  the total to pay, numeric
 * @param int|string       $limit  the most installments the store allows
 * @param string           $symbol put beside each amount (pg_money_placed())
 * @return array monthly<word>, total<word>, <word>_supported, <word>_inst_increase
 */
function pg_panel_installment_options_answer($detail, $price, $limit, $symbol)
{
    $options = array();

    foreach (array(2 => 'two', 3 => 'three', 6 => 'six', 9 => 'nine', 12 => 'twelve') as $number => $word) {
        $amounts = $detail['prices'][$number] ?? array(null, null);
        $supported = ($number <= (int) $limit) && is_numeric($amounts[0]) && is_numeric($amounts[1]) && ($amounts[0] > 0);

        $options['monthly' . $word] = $supported ? pg_money_placed($amounts[0], $symbol) : '0';
        $options['total' . $word] = $supported ? pg_money_placed($amounts[1], $symbol) : '0';
        $options[$word . '_supported'] = $supported ? '1' : '0';
        $options[$word . '_inst_increase'] = $supported ? pg_money_placed($amounts[1] - $price, $symbol) : '0';
    }

    return $options;
}

function pg_panel_get_installment_options($request, $action)
{
    //This options for only for Credit/debit Cart and to get installment table,
    // if supported installment, we output a table with all supported cards and banks installment prices.
    switch (ECOMMERCE_PAYMENT_GATEWAY) {
        case 'Iyzipay':
            // Card number and total price; a request without them gets an
            // error instead of a gateway call with an empty BIN.
            $card_number_request = $request['card'] ?? '';
            $price = $request['price'] ?? '';
            $card_number_without_spaces = is_scalar($card_number_request) ? str_replace(' ', '', (string) $card_number_request) : '';

            if ((strlen($card_number_without_spaces) < 6) || !is_scalar($price) || !is_numeric($price)) {
                echo encode_json(array('status' => 'error', 'message' => lang('Card number and price are required.')));
                exit();
            }

            //if installment option not activated from site settings than pass to installment check.
            if (ECOMMERCE_IYZIPAY_INSTALLMENT >= 2) {
                require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
                $settings = pg_payment_iyzico_settings();
                $options = pg_payment_iyzico_options($settings);
                $info_request = new \Iyzipay\Request\RetrieveInstallmentInfoRequest();
                $info_request->setLocale($settings['locale']);
                $info_request->setConversationId(pg_payment_iyzico_conversation_id());
                $info_request->setBinNumber(substr($card_number_without_spaces, 0, 6));
                $info_request->setPrice($price);
                $detail = pg_payment_iyzico_installment_detail(\Iyzipay\Model\InstallmentInfo::retrieve($info_request, $options)->getRawResult());
                $response = pg_panel_installment_options_answer($detail, $price, ECOMMERCE_IYZIPAY_INSTALLMENT, BASE_CURRENCY_SYMBOL);
                //return json output
                echo encode_json($response);

            } else {
                //return error json output
                $response = array(
                    'status' => 'error',
                    'message' => 'No Installment Supported'
                );
                echo encode_json($response);
            }
            break;
    }
    exit();
}

function pg_panel_eo_get_installments($request, $action)
{
    // New express order installment endpoint. Returns a forward-compatible
    // table: every installmentNumber Iyzipay reports (typically 1, 2, 3, 6,
    // 9, 12 — but never assumed) up to the operator's ECOMMERCE_IYZIPAY_INSTALLMENT
    // cap, plus card metadata (cardAssociation, cardFamilyName, bankName) so
    // the widget can render brand-aware UI ("Bonus / Garanti — 3
    // installments at ₺X.XX/month, ₺Y.YY total"). Wraps the same SDK call the legacy
    // `get_installment_options` action uses, but doesn't lose entries when
    // Iyzipay returns additional rows (e.g. 4-installment cards).
    // Request: { action: 'eo_get_installments', card: '5528 7900 0000 0008', price: '17.64' }
    // Response on success:
    // {
    // "status": "success",
    // "binNumber": "552879",
    // "cardAssociation": "MASTER_CARD",
    // "cardFamilyName": "Bonus",
    // "bankName": "Garanti Bankası",
    // "cardType": "CREDIT_CARD",
    // "max_allowed": 6,
    // "currency_symbol": "₺",
    // "currency_code": "TRY",
    // "installments": [
    // {"number": 1, "monthly": "17.64", "total": "17.64", "increase": "0.00"},
    // {"number": 3, "monthly": "6.06", "total": "18.18", "increase": "0.54"}
    // ]
    // }
    // Errors return {"status":"error","message":"..."}.
    if (ECOMMERCE_PAYMENT_GATEWAY !== 'Iyzipay') {
        echo encode_json(array('status'=>'error','message'=>'iyzico gateway is not active.'));
        exit();
    }
    $eo_inst_card  = (isset($request['card']) && is_scalar($request['card']))   ? trim((string)$request['card'])  : '';
    $eo_inst_price = (isset($request['price']) && is_scalar($request['price'])) ? trim((string)$request['price']) : '';
    // Strip spaces/dashes so a "5528 7900 …" input still resolves to a BIN.
    $eo_inst_bin   = substr(preg_replace('/[^0-9]/', '', $eo_inst_card), 0, 6);
    if (strlen($eo_inst_bin) < 6 || !is_numeric($eo_inst_price) || (float)$eo_inst_price <= 0) {
        echo encode_json(array('status'=>'error','message'=>lang('Card number and price are required.')));
        exit();
    }
    $eo_max_inst = defined('ECOMMERCE_IYZIPAY_INSTALLMENT') ? (int)ECOMMERCE_IYZIPAY_INSTALLMENT : 1;
    if ($eo_max_inst < 2) {
        // Single-shot only; no installment offer to display.
        echo encode_json(array(
            'status'         => 'success',
            'binNumber'      => $eo_inst_bin,
            'max_allowed'    => 1,
            'currency_symbol'=> defined('BASE_CURRENCY_SYMBOL') ? html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
            'currency_code'  => defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '',
            'installments'   => array(array(
                'number' => 1,
                'monthly'=> number_format((float)$eo_inst_price, 2, '.', ''),
                'total'  => number_format((float)$eo_inst_price, 2, '.', ''),
                'increase'=> '0.00',
            )),
        ));
        exit();
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/iyzipay-php/IyzipayBootstrap.php');
    IyzipayBootstrap::init();
    $eo_inst_host = (ECOMMERCE_PAYMENT_GATEWAY_MODE === 'test')
        ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
    $eo_inst_opts = new \Iyzipay\Options();
    $eo_inst_opts->setApiKey(ECOMMERCE_IYZIPAY_API_KEY);
    $eo_inst_opts->setSecretKey(ECOMMERCE_IYZIPAY_SECRET_KEY);
    $eo_inst_opts->setBaseUrl($eo_inst_host);
    $eo_inst_req = new \Iyzipay\Request\RetrieveInstallmentInfoRequest();
    $eo_inst_req->setLocale(strtoupper(lang(array('info' => ''))));
    $eo_inst_req->setConversationId((string)rand(100000000, 999999999));
    $eo_inst_req->setBinNumber($eo_inst_bin);
    $eo_inst_req->setPrice(sprintf('%01.2lf', (float)$eo_inst_price));
    $eo_inst_resp = \Iyzipay\Model\InstallmentInfo::retrieve($eo_inst_req, $eo_inst_opts);
    $eo_inst_raw  = $eo_inst_resp->getRawResult();
    $eo_inst_data = json_decode((string)$eo_inst_raw, true);
    if (!is_array($eo_inst_data) || ($eo_inst_data['status'] ?? '') !== 'success'
        || empty($eo_inst_data['installmentDetails'][0]['installmentPrices'])) {
        echo encode_json(array(
            'status'  => 'error',
            'message' => isset($eo_inst_data['errorMessage'])
                ? (string)$eo_inst_data['errorMessage']
                : 'No installment data returned.',
        ));
        exit();
    }
    $eo_inst_detail = $eo_inst_data['installmentDetails'][0];
    $eo_inst_list   = array();
    $eo_inst_base   = (float)$eo_inst_price;
    foreach ($eo_inst_detail['installmentPrices'] as $p) {
        $eo_inst_n = (int)($p['installmentNumber'] ?? 0);
        if ($eo_inst_n < 1 || $eo_inst_n > $eo_max_inst) continue;
        $eo_inst_monthly = (float)($p['installmentPrice'] ?? 0);
        $eo_inst_total   = (float)($p['totalPrice']       ?? 0);
        $eo_inst_list[] = array(
            'number'   => $eo_inst_n,
            'monthly'  => number_format($eo_inst_monthly, 2, '.', ''),
            'total'    => number_format($eo_inst_total,   2, '.', ''),
            'increase' => number_format(max(0, $eo_inst_total - $eo_inst_base), 2, '.', ''),
        );
    }
    usort($eo_inst_list, function($a, $b) { return $a['number'] - $b['number']; });
    echo encode_json(array(
        'status'          => 'success',
        'binNumber'       => (string)($eo_inst_detail['binNumber']       ?? $eo_inst_bin),
        'cardAssociation' => (string)($eo_inst_detail['cardAssociation'] ?? ''),
        'cardFamilyName'  => (string)($eo_inst_detail['cardFamilyName']  ?? ''),
        'bankName'        => (string)($eo_inst_detail['bankName']        ?? ''),
        'cardType'        => (string)($eo_inst_detail['cardType']        ?? ''),
        'max_allowed'     => $eo_max_inst,
        // BASE_CURRENCY_SYMBOL is stored as an HTML entity (e.g. `&#8378;`)
        // so it inlines safely into legacy template HTML. The install
        // selector\'s JS uses `.textContent` to set the visible value —
        // raw entities would show LITERALLY ("&#8378;14.35"). Decode
        // here so JSON carries the actual unicode glyph (₺), and
        // textContent renders it correctly.
        'currency_symbol' => defined('BASE_CURRENCY_SYMBOL')
                                ? html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                                : '',
        'currency_code'   => defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '',
        'installments'    => $eo_inst_list,
    ));
    exit();
}

function pg_panel_eo_default_tree($request, $action)
{
    // Designer companion endpoints for the express order widget. Both are
    // dictionary-shaped JSON so the designer's JS can consume them without
    // duplicating the PHP source of truth.
    // eo_default_tree       → { status, tree:{…} }       — default layout
    // eo_required_sections  → { status, required:[…], all:[…], labels:{…} }
    pg_widget_load('express_order');
    echo encode_json(array('status' => 'success', 'tree' => _eo_default_designer_tree()));
    exit();
}

function pg_panel_eo_required_sections($request, $action)
{
    pg_widget_load('express_order');
    $eo_req = _eo_required_section_bindings();
    // Friendly labels for the designer panel checklist. Keys MUST match
    // the section dictionary built in _render_system_widget_express_order;
    // values prefixed `eo_` to avoid clashing with catalog's binding
    // namespace (e.g. catalog also has a `payment_methods` notion).
    $eo_labels = array(
        'eo_errors_notices'         => lang('Errors / notices (filled by backend)'),
        'eo_cart_items'             => lang('Cart items (filled by backend: table + quantity inputs)'),
        'eo_shipping'               => lang('Shipping address & carrier (filled by backend)'),
        'eo_billing'                => lang('Billing details, whole block (filled by backend)'),
        'eo_billing_country_select' => lang('Country list (filled by the backend)'),
        'eo_payment'                => lang('Payment block, whole block (filled by backend)'),
        'eo_payment_methods'        => lang('Payment methods (radio buttons, per site setting)'),
        'eo_installment'            => lang('Installment picker (iyzico BIN lookup)'),
        'eo_terms'                  => lang('Terms consent (legacy; the new tree uses a real checkbox + modal)'),
        'eo_saved_cart_link'        => lang('Saved cart link (the visitor can return to the cart with the order #)'),
        'eo_upsell_offers'          => lang('Upsell offers (view_offers.php alert strip)'),
        'eo_applied_offers'         => lang('Applied offers (promotions applied to the cart)'),
        'eo_store_credit'           => lang('Use my store credit (check box, shown to a customer who has credit)'),
        'eo_totals'                 => lang('Order totals (computed by backend: VAT, card surcharge, total)'),
        'eo_submit_button'          => lang('Complete Order button'),
        'eo_update_button'          => lang('Update button (for cart quantities)'),
    );
    $required_full = array();
    foreach ($eo_req as $k => $_v) $required_full[] = 'eo_' . $k;
    echo encode_json(array(
        'status'   => 'success',
        'required' => $required_full,
        'all'      => array_keys($eo_labels),
        'labels'   => $eo_labels,
    ));
    exit();
}

function pg_panel_add_to_cart($request, $action)
{
    require_once(PG_FUNCTIONS_DIR . '/add_to_cart.php');

    $response = add_to_cart($request);

    echo encode_json($response);
    exit();
}

function pg_panel_delete_order($request, $action)
{
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/delete_order.php');

    $response = delete_order(array('order' => $request['order']));

    echo encode_json($response);
    exit();
}

/**
 * What a card refund chosen by line comes to: each chosen line's amount and
 * the whole, from the function the refund and its return invoice are worked
 * out with (erp_order_refund_amount()). The order screen's refund dialog
 * asks as its quantities change: the taxes of lines given back in part are
 * taken per group of the return, so the whole is not the sum of the lines
 * priced one by one. With them what the lines take back from the buyer
 * (pg_order_refund_back_texts()) and the units that go back to the stock
 * (pg_order_refund_stock_texts()); with recordable, for a box that also records a
 * refund that went out, a used gift card is told beside them. With till, the
 * window of a counter sale's refund given by hand: also what is given and why
 * (pg_order_refund_till_texts()). Read only; open to whoever the dialog is shown to.
 */
function pg_panel_erp_refund_preview($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_ecommerce_access($user);

    if (!empty($request['till']) || !defined('ERP_ENABLED') || !ERP_ENABLED) {
        pg_panel_till_refund_preview($request, $user);
    }

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !(((int) $user['role'] < 3) || !empty($user['manage_erp']))
        || !waf_table_has_column('orders', 'erp_invoice_id')) {
        respond(array('status' => 'error', 'message' => lang('Access denied.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

    $source = erp_order_refund_lines((int) ($request['order_id'] ?? 0));

    if ($source === null) {
        respond(array('status' => 'error', 'message' => lang('Order not found.')));
    }

    $refund = erp_order_refund_amount($source, is_array($request['quantities'] ?? null) ? $request['quantities'] : array());

    if ($refund['error'] !== '') {
        respond(array('status' => 'error', 'message' => $refund['error']));
    }

    // What the chosen lines take back from the buyer besides the money.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
    $back = pg_order_refund_back_texts((int) $request['order_id'], $source, (array) $refund['quantities'], !empty($request['recordable']));

    if (($back['refusal'] !== '') && empty($request['recordable'])) {
        respond(array('status' => 'error', 'message' => $back['refusal']));
    }

    // As the refund plans them: never more than the payment has left.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
    $order = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $request['order_id'] . "'");
    $open = pg_order_refund_open($order);
    $plan = array(
        'order' => $order,
        'cents' => min((int) $refund['amount'], $open['left']),
        'paid_back' => $open['paid_back'],
        'units' => pg_credit_points_erp_quantities((int) $request['order_id'], $source, (array) $refund['quantities']),
        'by_lines' => $refund,
    );
    $plan['cancels'] = pg_order_refund_cancels($plan);
    $stock = pg_order_refund_stock_texts(pg_order_refund_stock_offer($plan), $plan['cancels']);

    respond(array('status' => 'success', 'data' => array('amount' => $refund['amount'], 'lines' => $refund['lines'], 'back' => array_merge(pg_order_refund_end_texts($plan), $back['texts']), 'stock' => $stock, 'refusal' => $back['refusal'])));
}

// pg_panel_erp_refund_preview() of money given from the till, and of every
// refund with the ERP off: the refund's own plan, which also says who may
// record it.
function pg_panel_till_refund_preview($request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');

    $order_id = (int) ($request['order_id'] ?? 0);
    $plan = pg_order_refund_plan($order_id, array(
        'till'       => !empty($request['till']),
        'quantities' => is_array($request['quantities'] ?? null) ? $request['quantities'] : array(),
        'user'       => $user,
    ));

    // Money that pays another invoice by now is asked about after the press.
    if (!$plan['ok'] && ($plan['code'] !== 'money_elsewhere')) {
        respond(array('status' => 'error', 'message' => $plan['error']));
    }

    $back = pg_order_refund_back_texts($order_id, $plan['source'], (array) $plan['by_lines']['quantities']);
    $worth = (int) $plan['by_lines']['amount'];
    $order = $plan['order'];

    respond(array('status' => 'success', 'data' => array(
        'amount'  => $worth,
        'given'   => (int) $plan['cents'],
        'given_box'  => pg_money_box((int) $plan['cents'], pg_order_amount_currency($order, BASE_CURRENCY_CODE)),
        'lines_text' => (object) array_map(function ($cents) use ($order) { return pg_order_money($order, (int) $cents); }, $plan['by_lines']['lines']),
        'notes'   => array_merge(pg_order_refund_lines_texts($plan), pg_order_refund_end_texts($plan)),
        'lines'   => $plan['by_lines']['lines'],
        'back'    => $back['texts'],
        'stock'   => pg_order_refund_stock_texts(pg_order_refund_stock_offer($plan), $plan['cancels']),
        'refusal' => $back['refusal'],
    )));
}

function pg_panel_get_cross_sell_items($request, $action)
{
    require_once(PG_FUNCTIONS_DIR . '/get_cross_sell_items.php');

    $response = get_cross_sell_items($request);

    // The script writes them into a page drawn in the visitor's language.
    if (!empty($response['items'])) {
        $response['items'] = pg_tr_shop_items($response['items']);
    }

    echo encode_json($response);
    exit();
}

function pg_panel_get_cross_sell_for_product($request, $action)
{
    // Cross-sell with same-group fallback — designer-facing variant of
    // the legacy get_cross_sell_items. Used by pg_civ_variants.js when
    // the visitor switches variants on a select-type product detail page,
    // so the cross-sell row stays populated even on fresh sites with no
    // order history. Two-tier strategy:
    // • Tier 1: ordered-together products (legacy logic)
    // • Tier 2: same-product-group siblings (excluding the source)
    // Returns the same shape regardless of which tier provided the items.
    // Request shape:
    // action          = 'get_cross_sell_for_product'
    // product[id]     = source product id
    // detail_page_id  = (optional) catalog detail page id for URL prefix
    // count           = (optional) max items, default 4
    // widget_id       = (optional) answer with the widget's part drawn
    $_x_pid    = isset($request['product']['id']) ? (int)$request['product']['id'] : 0;
    $_x_detail = isset($request['detail_page_id']) ? (int)$request['detail_page_id'] : 0;
    $_x_count  = isset($request['count']) ? max(1, min(12, (int)$request['count'])) : 4;
    if ($_x_pid <= 0) {
        echo encode_json(array('status' => 'error', 'message' => lang('Product is required.')));
        exit();
    }
    pg_widget_load('catalog');
    // widget_id: a catalog detail widget whose cross-sell part is drawn
    // for the product with the design's elements (html); the script puts
    // it in place of the part it shows.
    if (!empty($request['widget_id'])) {
        $_x_html = _civ_cross_sell_part_html((int)$request['widget_id'], $_x_pid, $_x_detail);
        echo encode_json(array('status' => 'success', 'html' => pg_tr_email(pg_version_html_answer($_x_html))));
        exit();
    }
    $_x_items = _civ_get_cross_sell_items($_x_pid, $_x_detail, $_x_count);
    echo encode_json(array('status' => 'success', 'items' => pg_tr_shop_items($_x_items)));
    exit();
}

// The "Quantity prices" box and the attribute list of a catalog detail widget
// drawn for the variant the visitor picked, for pg_civ_variants.js:
// product[id] and widget_id; html is '' when the variant has no row.
function pg_panel_get_quantity_prices_for_product($request, $action)
{
    _pg_panel_civ_list_part($request, 'product.quantity_prices');
}

function pg_panel_get_attributes_for_product($request, $action)
{
    _pg_panel_civ_list_part($request, 'product.attributes');
}

function _pg_panel_civ_list_part($request, $source)
{
    $product_id = isset($request['product']['id']) && is_scalar($request['product']['id']) ? (int)$request['product']['id'] : 0;
    $widget_id  = isset($request['widget_id']) && is_scalar($request['widget_id']) ? (int)$request['widget_id'] : 0;
    if (($product_id <= 0) || ($widget_id <= 0)) {
        echo encode_json(array('status' => 'error', 'message' => lang('Product is required.')));
        exit();
    }
    pg_widget_load('catalog');
    $html = _civ_list_part_html($widget_id, $product_id, $source);
    echo encode_json(array('status' => 'success', 'html' => pg_tr_email(pg_version_html_answer($html))));
    exit();
}

function pg_panel_get_delivery_date($request, $action)
{
    // Used to get the estimated delivery date for a recipient and method.
    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $response = get_delivery_date($request);

    echo encode_json($response);
    exit();
}

function pg_panel_get_product($request, $action)
{
    // Extended SELECT — adds price/brand/mpn/gtin/weight/shippable/taxable/
    // custom_fields/reward_points/seo_score/timestamp/backorder/address_name
    // alongside the legacy fields (id/name/short_description/full_description/
    // details/code/image_name/inventory/inventory_quantity/out_of_stock_message).
    //
    // Existing custom layouts only read the legacy keys → adding more fields
    // is backward-compatible. Designer-built (catalog_item_view) product
    // detail pages read the extended fields when the visitor picks a new
    // variant from a select-type group, refreshing the bound elements
    // (price, brand, gallery image, etc.) without a full page reload.
    $product_id = $request['product']['id'] ?? '';
    $product_id = is_scalar($product_id) ? (int) $product_id : 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');
    $product_raw = ($product_id > 0) ? db_item(
        "SELECT
                id,
                name,
                address_name,
                short_description,
                full_description,
                details,
                code,
                image_name,
                inventory,
                inventory_quantity,
                backorder,
                out_of_stock_message,
                price,
                mpn,
                gtin,
                brand,
                weight,
                length,
                width,
                height,
                shippable,
                taxable,
                reward_points,
                seo_score,
                custom_field_1,
                custom_field_2,
                custom_field_3,
                custom_field_4,
                timestamp,
                enabled" . pg_preorder_select_sql('products', pg_product_preorder_ready()) . pg_renewal_product_select_sql('products') . "
            FROM products
            WHERE id = '" . $product_id . "'"
    ) : false;

    // A missing or unknown id answers in JSON before any field is read. So
    // does a product that is switched off or in the Recycle Bin (binning
    // switches it off): it is not on the site, every variant chooser lists
    // enabled products only, and its texts, price and stock stay unread. So is
    // one that only pages closed to the visitor list.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    if (!$product_raw || ((int) ($product_raw['enabled'] ?? 0) !== 1) || pg_catalog_product_closed($product_id)) {
        echo encode_json(array('status' => 'error', 'message' => lang('Product not found.')));
        exit();
    }

    unset($product_raw['enabled']);



    // The pictures of the answer: none whose file was deleted. The first of
    // the gallery that is there stands in for the main one.
    $_pg_pictures = pg_shop_item_pictures($product_raw['image_name'], pg_shop_gallery($product_id));
    $product_raw['image_name'] = $_pg_pictures['image_name'];

    $_pg_texts = pg_shop_picture_texts(array($product_id))[$product_id] ?? array();

    // The code with its picture loop (^^image_loop_start^^ ... ^^image_url^^
    // ... ^^image_loop_end^^), once for each picture, or as it is without one.
    $_pg_addresses = array();

    foreach (array_merge(array($_pg_pictures['image_name']), $_pg_pictures['gallery']) as $_pg_picture) {
        $_pg_addresses[] = pg_file_page_address($_pg_picture);
    }

    $product_raw['code'] = pg_shop_code_with_pictures($product_raw['code'], $_pg_addresses, pg_product_store_name($product_raw['short_description'], $product_raw['name'] ?? ''), $_pg_texts);
    $product = $product_raw;

    // If a product was not found then respond with an error.
    if (!$product) {
        $response = array(
            'status' => 'error',
            'message' => 'Product could not be found.'
        );

        echo encode_json($response);
        exit();
    }

    // A request from a page drawn in another language (pg_lang, read in
    // api.php) is answered with the product's texts in that language: the
    // variant chooser writes them over the page's translated ones.
    if (function_exists('pg_tr_product_fields')) {
        $product = pg_tr_product_fields($product);
    }

    // ── Extended response: gallery + computed fields ─────────────────
    // Backward-compat: the legacy custom-layout 'code' expansion above
    // ALREADY uses products_images_xref; we just expose the same gallery
    // as a clean array on the response so designer-built (catalog_item_view)
    // detail pages can refresh the carousel without re-parsing 'code'.
    //
    // Also exposes:
    //   • price_cents / price (raw integer cents → matches DB unit)
    //   • price_decimal      (cents/100 with 2 decimals — for arithmetic)
    //   • price_formatted    (currency-symbol-prefixed display string)
    //   • price_block_html   (the strike-through block a product page shows
    //                          while an offer lowers the price, else the
    //                          plain block: _pg_format_price_with_discount())
    //   • image_url          (full URL to main image, or '' when missing)
    //   • detail_url         (full URL to the product's detail page,
    //                          when products.address_name is set)
    //   • gallery[]          (each entry: {url, alt})
    //   • out_of_stock       (bool — derived from inventory rules)
    //   • out_of_stock_notice (the unavailable copy, inline, only when
    //                          tracked stock is used up)
    $_pg_pid = (int)$product['id'];
    $_pg_gallery = array();
    $_pg_main = (string)($product['image_name'] ?? '');
    if ($_pg_main !== '') {
        $_pg_gallery[] = array(
            'url' => pg_file_page_address($_pg_main),
            'alt' => $_pg_texts[pg_product_picture_key($_pg_main)] ?? pg_product_store_name($product['short_description'], $product['name'] ?? ''),
        );
    }
    foreach ($_pg_pictures['gallery'] as $_pg_picture) {
        if ((string) $_pg_picture !== '') {
            $_pg_gallery[] = array(
                'url' => pg_file_page_address($_pg_picture),
                'alt' => $_pg_texts[pg_product_picture_key($_pg_picture)] ?? pg_product_store_name($product['short_description'], $product['name'] ?? ''),
            );
        }
    }
    // Pricing — effective vs. sticker.
    // `original_*` keeps the pre-discount price (sticker, for strike-
    // through display in the catalog_item_view variant chooser).
    // `price` / `price_formatted` reflect the EFFECTIVE price after any
    // active order-scope offer applies. `has_discount` (1/0) lets the
    // designer's "indirim" badge / strike-through hide-when-empty.
    $_pg_orig_cents  = (int)($product['price'] ?? 0);
    $_pg_disc_map    = function_exists('get_discounted_product_prices')
        ? get_discounted_product_prices() : array();
    if (!is_array($_pg_disc_map)) $_pg_disc_map = array();
    $_pg_price_cents = isset($_pg_disc_map[$_pg_pid]) ? (int)$_pg_disc_map[$_pg_pid] : $_pg_orig_cents;
    $_pg_price_dec   = $_pg_price_cents / 100;
    $_pg_orig_dec    = $_pg_orig_cents / 100;
    $_pg_has_disc    = ($_pg_price_cents < $_pg_orig_cents) ? 1 : 0;
    $_pg_save_cents  = $_pg_orig_cents - $_pg_price_cents;
    $_pg_save_pct    = ($_pg_orig_cents > 0 && $_pg_save_cents > 0)
        ? (int)round(($_pg_save_cents / $_pg_orig_cents) * 100) : 0;
    // What the visitor reads: in a market, its own prices, in its currency.
    // The figures stay the base ones, as the layouts that read them expect.
    $_pg_shown       = pg_product_price_shown($_pg_pid, $_pg_orig_cents, $_pg_price_cents);
    if ($_pg_shown['market']) {
        $_pg_has_disc = ($_pg_shown['price'] < $_pg_shown['list']) ? 1 : 0;
        $_pg_save_pct = $_pg_has_disc ? (int)round((($_pg_shown['list'] - $_pg_shown['price']) / $_pg_shown['list']) * 100) : 0;
    }
    $_pg_shown_save  = $_pg_shown['list'] - $_pg_shown['price'];
    $_pg_curr        = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
    $_pg_inv_tracked = !empty($product['inventory']) ? 1 : 0;
    $_pg_inv_qty     = (int)($product['inventory_quantity'] ?? 0);
    $_pg_backorder   = !empty($product['backorder']) ? 1 : 0;
    $_pg_oos         = ($_pg_inv_tracked && $_pg_inv_qty <= 0 && !$_pg_backorder) ? 1 : 0;

    // Detail URL — only when products.address_name is set AND there's at
    // least one catalog_detail_pages row (legacy resolver). For now we
    // emit the address_name slug; the consumer can prefix with their
    // detail page path.
    $_pg_addr = (string)($product['address_name'] ?? '');

    // The weight and the sizes in the site's Units choice, as the page's own
    // bindings print them: the variant chooser writes them over those.
    $product = array_merge($product, pg_sw_entity_variant_measures($product));

    $product['price']           = number_format($_pg_price_dec, 2, '.', '');
    $product['price_cents']     = $_pg_price_cents;
    $product['price_decimal']   = number_format($_pg_price_dec, 2, '.', '');
    $product['price_formatted'] = pg_shown_money($_pg_shown['price'], $_pg_curr);
    $product['original_price']           = number_format($_pg_orig_dec, 2, '.', '');
    $product['original_price_cents']     = $_pg_orig_cents;
    $product['original_price_formatted'] = pg_shown_money($_pg_shown['list'], $_pg_curr);
    $product['has_discount']             = (string)$_pg_has_disc;
    $product['discount_amount']          = $_pg_save_cents > 0 ? number_format($_pg_save_cents / 100, 2, '.', '') : '';
    $product['discount_amount_formatted']= $_pg_shown_save > 0 ? pg_shown_money($_pg_shown_save, $_pg_curr) : '';
    $product['discount_percent']         = $_pg_save_pct > 0 ? (string)$_pg_save_pct : '';
    // The variant chooser shows it where a page shows __price_formatted
    // during an offer; price_formatted stays the amount for the layouts
    // that read it.
    $product['price_block_html']         = pg_shown_price_block($_pg_shown['list'], $_pg_shown['price'], $_pg_curr);
    // The price per kilo, litre, metre or piece and "Tax included", which the
    // page writes after either of the two. "No right of withdrawal" goes
    // with them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $product['price_tax_note']           = pg_unit_price_html($_pg_pid, $_pg_shown['price']) . pg_tax_note_html($_pg_pid) . pg_withdrawal_exempt_note_html($_pg_pid);
    $_pg_unit_price             = pg_unit_price_tokens($_pg_pid, $_pg_shown['price']);
    $product['unit_price']      = $_pg_unit_price['__unit_price'];
    $product['content']         = $_pg_unit_price['__content'];
    $product['image_url']       = $_pg_main !== '' ? pg_file_page_address($_pg_main) : '';
    $product['address_name']    = $_pg_addr;
    $product['gallery']         = $_pg_gallery;
    $product['gallery_count']   = count($_pg_gallery);
    $product['out_of_stock']    = $_pg_oos;
    // out_of_stock_message stays the raw column for old custom layouts that
    // test the stock themselves; the notice is what a bound element shows.
    $product['out_of_stock_notice'] = pg_product_oos_notice($product);
    $product['quantity_available'] = ($_pg_inv_tracked && !$_pg_backorder) ? $_pg_inv_qty : null;
    // The variant's pre-order note as the page's tokens carry it: preorder
    // ('1' while it runs), preorder_date (as the site prints it) and
    // preorder_label, empty while it ships now (includes/fn/preorder.php).
    $product = array_merge($product, pg_preorder_variant_fields($product, pg_preorder_today()));
    // The variant's payment schedule in words, '' for a product sold once.
    $product['renewal_words'] = pg_renewal_product_words($product);

    // The page's script writes these in: their pictures get their versions
    // here, as the page's own output gives them.
    foreach (array('full_description', 'details', 'code', 'out_of_stock_message', 'out_of_stock_notice') as $_pg_html_field) {
        if (isset($product[$_pg_html_field])) {
            $product[$_pg_html_field] = pg_version_html_answer($product[$_pg_html_field]);

            // A rich text stays as wide as its place on a phone.
            if (($_pg_html_field === 'full_description') || ($_pg_html_field === 'details')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                $product[$_pg_html_field] = pg_rich_text_fit($product[$_pg_html_field]);
            }
        }
    }

    $response = array(
        'status' => 'success',
        'product' => $product
    );

    echo encode_json($response);
    exit();
}

function pg_panel_get_shipping_methods($request, $action)
{
    // Used to get the appropriate shipping methods for the shipping address and arrival date
    // that customer selected on express order
    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    // A cart in a market prints its costs as they are, in its currency:
    // they are converted already.
    $display = pg_market_cart_display_begin();
    $response = get_shipping_methods($request);
    pg_order_display_end($display);

    echo encode_json($response);
    exit();
}

function pg_panel_eo_tax_totals($request, $action)
{
    pg_widget_load('cart');
    // The express order page asks again for its tax and totals when the
    // visitor edits an address, so the page shows the tax submit_order()
    // will charge before "Complete Order". Only the session's own cart is
    // touched: the billing address and the tax-exempt box on the order and the
    // lines' taxes, never
    // ship_tos (the shipping method, `complete` and the order screens read
    // that row) and never the form's session values.
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (!defined('ECOMMERCE_TAX') || ECOMMERCE_TAX !== true || $order_id <= 0) {
        respond(array('status' => 'unchanged'));
    }

    $status = db_value("SELECT status FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if ($status !== 'incomplete') {
        respond(array('status' => 'unchanged'));
    }

    $shipping = defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING === true;

    $ship_tos = db_items(
        "SELECT id, country, state FROM ship_tos WHERE order_id = '" . $order_id . "' ORDER BY id ASC"
    );
    if (!is_array($ship_tos)) $ship_tos = array();

    $exempt = pg_express_order_live_exempt_answer($request);

    if ($exempt !== null) {
        pg_express_order_live_exempt_write($order_id, $exempt);
    }

    $posted = pg_express_order_live_tax_fields($request, array_column($ship_tos, 'id'), $shipping);
    pg_express_order_tax_pass($order_id, $ship_tos, $posted['fields'], $posted['same_as_shipping']);

    $items = pg_express_order_total_items($order_id);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');

    respond(pg_express_order_live_tax_answer(
        pg_express_order_items_totals($order_id, $items)
    ) + array(
        'card_saved' => pg_subscription_checkout_card_text($order_id, 'widget'),
        'renewals'   => array_filter(array_column($items, 'recurring')) ? pg_renewal_notice_html(pg_renewal_order_lines($order_id)) : '',
    ));
}

function pg_panel_update_order($request, $action)
{
    // Update shipping & tracking info for completed order.
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/update_order.php');

    $response = update_order(array('order' => $request['order']));

    echo encode_json($response);
    exit();
}

function pg_panel_update_product_status($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();

    $user = validate_user();
    validate_ecommerce_access($user);

    if ($request['status'] == 'enabled') {
        $enabled = 1;
    } else {
        $enabled = 0;
    }

    db(
        "UPDATE products
            SET
                enabled = '$enabled',
                user = '" . USER_ID . "',
                timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . e($request['id']) . "'"
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products($request['id']);

    $product = db_item(
        "SELECT name, short_description
            FROM products
            WHERE id = '" . e($request['id']) . "'"
    );

    log_activity(($request['status'] == 'enabled')
        ? lang(array('string' => 'product ({var:1} - {var:2}) was enabled', 'vars' => array($product['name'], $product['short_description'])))
        : lang(array('string' => 'product ({var:1} - {var:2}) was disabled', 'vars' => array($product['name'], $product['short_description']))));

    $response = array('status' => 'success');

    echo encode_json($response);
    exit();
}

function pg_panel_update_product_group_status($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();

    $user = validate_user();
    validate_ecommerce_access($user);

    require_once(PG_FUNCTIONS_DIR . '/update_product_group_status.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

    // The switch takes any other word for off, so this does too.
    $going_off = ($request['status'] != 'enabled') ? pg_product_groups_going_off(array($request['id'])) : array();

    $items = update_product_group_status(array(
        'id' => $request['id'],
        'status' => $request['status']
    ));

    // Its products that go on being sold: one sentence for the group, plain
    // and with its links, '' when there is nothing to say.
    $off_sale_facts = pg_products_switched_off_facts_named($going_off);

    $response = array(
        'status' => 'success',
        'items' => $items,
        'message' => pg_product_off_sale_sentence($off_sale_facts, false),
        'message_html' => pg_product_off_sale_sentence($off_sale_facts)
    );

    echo encode_json($response);
    exit();
}

function pg_panel_getproductlist($request, $action)
{
    $data = array();
    /* get results for just this screen*/
    $product_groups = db("SELECT 
        id,
        name,
        enabled,
        parent_id,
        short_description,
        full_description,
        details,
        code,
        keywords,
        image_name,
        address_name,
        title,
        meta_description,
        meta_keywords,
        seo_score,
        attributes,
        timestamp
        FROM product_groups 
        WHERE product_groups.display_type != 'browse'");
    $count_product_groups = db("SELECT count(*) FROM product_groups  WHERE product_groups.display_type != 'browse'");

    foreach ($product_groups as $product_group) {
        //$products = db("SELECT
        //     products.id as id,
        //     products.name as name,
        //     products.enabled,
        //     products.image_name  as image_name,
        //     products.inventory as inventory,
        //     products.inventory_quantity as inventory_quantity,
        //     products.short_description as short_description,
        //     products.price as price,
        //     products.taxable as taxable,
        //     products.form_name as form_name,
        //     products.out_of_stock as out_of_stock,
        //     products.out_of_stock_timestamp as out_of_stock_timestamp,
        //     products.timestamp as timestamp
        //FROM products_groups_xref
        //LEFT JOIN products on products.id = product
        //WHERE product_group = '" . e($product_group['id']) . "'");
        //foreach($products as $product) {}

        array_push($data, array(
            'id' => $product_group['id'],
            'name' => $product_group['name'],
            'enabled' => $product_group['enabled'],
            'short_description' => $product_group['short_description'],
            'image_name' => $product_group['image_name'],
            'timestamp' => get_relative_time(array('timestamp' => $product_group['timestamp']))
        ));


    }


    //return success json output
    $response = array(
        'status' => 'success',
        'title' => lang(array('string' => 'List of {var:1}', 'vars' => array(lang('Product(s)')))),
        'max' => $count_product_groups,
        'data' => $data
    );

    echo respond($response);
}

function pg_panel_get_unselected_products($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_ecommerce_access($user);

    $product_group_id = (int) ($request['product_group_id'] ?? 0);
    $offset = max(0, (int) ($request['offset'] ?? 0));
    $limit = 100;

    require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

    // A search names the products the picker's product kind found (ids):
    // their rows, not a page of the list.
    $ids_sql = pg_product_group_form_ids_sql($request['ids'] ?? array());
    if ($ids_sql !== '') {
        $offset = 0;
        $limit = 100;
    }

    // Edit Product Group asks the rows of members it listed without one.
    $member_ids_sql = pg_product_group_form_ids_sql($request['member_ids'] ?? array());

    // Get IDs of products already in this group.
    $selected_ids = ($member_ids_sql !== '') ? array() : db_values(
        "SELECT product FROM products_groups_xref WHERE product_group = '$product_group_id'"
    );

    $exclude_sql = '';
    if ($selected_ids) {
        $exclude_sql = "AND id NOT IN (" . implode(',', array_map('intval', $selected_ids)) . ")";
    }

    // Products in the Recycle Bin are not offered (edit_product_group.php).
    $exclude_sql .= pg_catalog_bin_live_sql('products');
    $exclude_sql .= $ids_sql;

    if ($member_ids_sql !== '') {
        $exclude_sql .= $member_ids_sql;
        $offset = 0;
    }

    $show_image = (bool) ECOMMERCE_SHOW_PRODUCT_IMAGES;

    // The same order as the first batch, so this page continues it exactly.
    $products = db_items(
        "SELECT id, name, enabled, short_description, image_name, price
             FROM products
             WHERE 1 $exclude_sql
             " . pg_product_group_form_unselected_order_sql() . "
             LIMIT $limit OFFSET $offset"
    );

    $total_unselected = (int) db_value(
        "SELECT COUNT(*) FROM products WHERE 1 $exclude_sql"
    );

    // The same rows as the first batch (pg_product_group_form_row()).
    $rows_html = pg_product_group_form_unselected_rows($products, $show_image);

    $has_more = ($offset + count($products)) < $total_unselected;

    $response = array(
        'status' => 'success',
        'rows' => $rows_html,
        'has_more' => $has_more,
        'loaded' => count($products),
        'total' => $total_unselected
    );

    echo encode_json($response);
    exit();
}

/**
 * The figures of Edit Product's Performance card for one product and one
 * period (30d, 12m, all): sales, views, returns, margin for a person who may
 * see the order's Profit card, carts and interest. A read is kept ten minutes
 * per product and period in the person's session; the session is let go
 * while the figures are read, so the screen's other requests do not wait on
 * it. Read only; open to whoever may open Edit Product.
 */
function pg_panel_product_insights($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    // Edit Product's own gate (validate_ecommerce_access()), answered in JSON.
    if (!(defined('ECOMMERCE') && ECOMMERCE) || !(((int) $user['role'] < 3) || !empty($user['manage_ecommerce']))) {
        respond(array('status' => 'error', 'message' => lang('Access denied.')));
    }

    $product_id = (int) ($request['product_id'] ?? 0);

    $sku = ($product_id > 0) ? db_value("SELECT name FROM products WHERE id = '" . $product_id . "'") : null;

    if (($sku === null) || ($sku === false)) {
        respond(array('status' => 'error', 'message' => lang('Product not found.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');

    $period = pg_product_insights_period_in($request['period'] ?? '');
    $margin = pg_product_insights_margin_shown($user);
    $key = pg_product_insights_keep_key($product_id, $period, $margin);
    $now = time();
    $kept = pg_product_insights_kept($_SESSION['software']['product_insights'] ?? array(), $key, $now);

    // The card's body is drawn here from the figures, kept or read, so the
    // screen's script only places it.
    $card = function ($data) use ($product_id, $now) {
        return $data + array('html' => pg_product_insights_card_html($data, $product_id, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '', $now));
    };

    if ($kept !== null) {
        respond(array('status' => 'success', 'data' => $card($kept)));
    }

    $session_open = (session_status() === PHP_SESSION_ACTIVE);

    if ($session_open) {
        session_write_close();
    }

    $data = pg_product_insights_read($product_id, $period, $margin, $now);

    if ($data === null) {
        respond(array('status' => 'error', 'message' => lang('The figures could not be read. Try again.')));
    }

    if ($session_open && !headers_sent() && @pg_session_install_open()) {
        $_SESSION['software']['product_insights'] = pg_product_insights_keep(
            $_SESSION['software']['product_insights'] ?? array(), $key, $data, $now);
        session_write_close();
    }

    respond(array('status' => 'success', 'data' => $card($data)));
}

function pg_panel_get_product_barcodes($request, $action)
{
    // Barcode: get all barcodes for a product

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $product_id = (int) ($request['product_id'] ?? 0);
    if (!$product_id)
        respond(array('status' => 'error', 'message' => lang('Product not found.')));

    $rows = db_items(
        "SELECT id, barcode, barcode_type, created_at
             FROM product_barcodes
             WHERE product_id = '" . e($product_id) . "'
             ORDER BY created_at DESC"
    );

    respond(array('status' => 'success', 'barcodes' => $rows ?: array()));
}

function pg_panel_generate_product_barcode($request, $action)
{
    // Barcode: generate a unique barcode for a product

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $product_id = (int) ($request['product_id'] ?? 0);
    $barcode_type = trim($request['barcode_type'] ?? 'CODE128');
    if (!$product_id)
        respond(array('status' => 'error', 'message' => lang('Product not found.')));

    // The shared generator: a code free as a barcode and as another
    // product's code.
    $barcode = pg_generate_unique_barcode($barcode_type, $product_id);

    if ($barcode === '')
        respond(array('status' => 'error', 'message' => lang('Could not generate a unique barcode. Please try again.')));

    respond(array('status' => 'success', 'barcode' => $barcode, 'barcode_type' => $barcode_type));
}

function pg_panel_save_product_barcode($request, $action)
{
    // Barcode: save a new barcode for a product (always inserts)

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $product_id = (int) ($request['product_id'] ?? 0);
    $barcode = trim($request['barcode'] ?? '');
    $barcode_type = trim($request['barcode_type'] ?? 'CODE128');

    // The product must exist and be out of the Recycle Bin: a code saved for
    // a missing product could never be given to another one.
    if (!$product_id || !db_value("SELECT id FROM products WHERE id = '" . e($product_id) . "'"))
        respond(array('status' => 'error', 'message' => lang('Product not found.')));
    if (pg_catalog_product_binned($product_id))
        respond(array('status' => 'error', 'message' => lang('The product is in the Recycle Bin. Restore it in the Catalog Manager or choose another product.')));
    if ($barcode === '')
        respond(array('status' => 'error', 'message' => lang('Barcode value is required.')));

    if ($barcode_type === 'EAN13' && (!ctype_digit($barcode) || strlen($barcode) !== 13)) {
        respond(array('status' => 'error', 'message' => lang('EAN-13 barcode must be exactly 13 digits.')));
    }
    if ($barcode_type === 'UPC' && (!ctype_digit($barcode) || strlen($barcode) !== 12)) {
        respond(array('status' => 'error', 'message' => lang('UPC-A barcode must be exactly 12 digits.')));
    }

    // Barcode must be globally unique
    $conflict = db_value("SELECT COUNT(*) FROM product_barcodes WHERE barcode = '" . e($barcode) . "'");
    if ($conflict)
        respond(array('status' => 'error', 'message' => lang('This barcode is already assigned to another product.')));

    // Nor another product's code: a scan resolves a barcode before a product
    // code, so it would move this product's stock instead of that one's. The
    // product's own code is a barcode it may carry.
    $holder = pg_product_name_holder($barcode, $product_id, false);
    if ($holder)
        respond(array('status' => 'error', 'message' => pg_barcode_code_taken_text($barcode, $holder)));

    $now = date('Y-m-d H:i:s');
    db("INSERT INTO product_barcodes (product_id, barcode, barcode_type, created_at, updated_at)
            VALUES ('" . e($product_id) . "', '" . e($barcode) . "', '" . e($barcode_type) . "', '" . e($now) . "', '" . e($now) . "')");

    $new_id = db_value("SELECT LAST_INSERT_ID()");
    $product_name = db_value("SELECT name FROM products WHERE id = '" . e($product_id) . "'");
    log_activity(lang(array('string' => 'Saved barcode {var:1} for product {var:2}.', 'vars' => array($barcode, $product_name))));
    respond(array('status' => 'success', 'message' => lang('Barcode saved.'), 'id' => (int) $new_id, 'barcode' => $barcode, 'barcode_type' => $barcode_type));
}

function pg_panel_delete_product_barcode($request, $action)
{
    // Barcode: delete a single barcode row by id

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $id = (int) ($request['id'] ?? 0);
    $product_id = (int) ($request['product_id'] ?? 0);
    if (!$id || !$product_id)
        respond(array('status' => 'error', 'message' => lang('Product not found.')));

    // The value and the product name are read first: the log line names
    // them, and the row id is gone once the row is.
    $barcode = db_item(
        "SELECT product_barcodes.barcode, products.name AS product_name
            FROM product_barcodes
            LEFT JOIN products ON products.id = product_barcodes.product_id
            WHERE product_barcodes.id = '" . e($id) . "' AND product_barcodes.product_id = '" . e($product_id) . "'");

    db("DELETE FROM product_barcodes WHERE id = '" . e($id) . "' AND product_id = '" . e($product_id) . "'");

    if (!is_array($barcode) || (mysqli_affected_rows(db::$con) < 1)) {
        respond(array('status' => 'error', 'message' => lang('Barcode not found.')));
    }

    log_activity(lang(array('string' => 'Deleted barcode {var:1} from product {var:2}.', 'vars' => array($barcode['barcode'], $barcode['product_name']))));
    respond(array('status' => 'success', 'message' => lang('Barcode deleted.')));
}

function pg_panel_bulk_assign_barcodes($request, $action)
{
    // Barcode: bulk assign barcodes to selected products

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $product_ids = isset($request['product_ids']) ? (array) $request['product_ids'] : array();
    $barcode_type = trim($request['barcode_type'] ?? BARCODE_DEFAULT_TYPE);
    if (empty($product_ids))
        respond(array('status' => 'error', 'message' => lang('No products selected.')));

    $assigned = 0;
    $skipped = 0;
    $now = date('Y-m-d H:i:s');

    foreach ($product_ids as $pid) {
        $pid = (int) $pid;
        if (!$pid)
            continue;

        // The shared generator: a code free as a barcode and as another
        // product's code.
        $barcode = pg_generate_unique_barcode($barcode_type, $pid);

        if ($barcode === '') {
            $skipped++;
            continue;
        }

        db("INSERT INTO product_barcodes (product_id, barcode, barcode_type, created_at, updated_at)
                VALUES ('" . e($pid) . "', '" . e($barcode) . "', '" . e($barcode_type) . "', '" . e($now) . "', '" . e($now) . "')");
        $assigned++;
    }

    log_activity(lang(array('string' => '{var:1} barcode(s) assigned.', 'vars' => array($assigned))));
    respond(array(
        'status' => 'success',
        'assigned' => $assigned,
        'skipped' => $skipped,
        'message' => lang(array('string' => '{var:1} barcode(s) assigned.', 'vars' => array($assigned)))
    ));
}

function pg_panel_save_barcode_template($request, $action)
{
    // Barcode: save global label template

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');

    if (!pg_product_label_template_may_save($user)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $template = isset($request['template']) ? trim($request['template']) : '';
    if ($template !== '' && json_decode($template) === null) {
        respond(array('status' => 'error', 'message' => lang('Invalid template data.')));
    }
    db("UPDATE config SET barcode_label_template = '" . e($template) . "' LIMIT 1");
    log_activity(lang('Updated barcode label template.'));
    respond(array('status' => 'success', 'message' => lang('Template saved.')));
}

function pg_panel_offer_editor($request, $action)
{
    // Offer editor (edit_offer.php): load, save, toggle, delete, cleanup.
    // The sub-actions live in their own include and respond themselves.
    require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
    pg_offer_editor_handle($request);
}

function pg_panel_product_name_check($request, $action)
{
    // The product screen's code field asks while the operator types, so a
    // code another product holds is named before the form is posted and
    // nothing typed is lost. pg_pb_validate_product_post() refuses it again
    // on save.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, answered in JSON: roles 0-2, or a
    // basic user with manage_ecommerce.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    $name = trim((string) ($request['name'] ?? ''));
    $holder = pg_product_name_holder($name, (int) ($request['product_id'] ?? 0));

    if (!$holder) {
        respond(array('status' => 'success', 'taken' => false));
    }

    respond(array(
        'status' => 'success',
        'taken' => true,
        'message' => pg_product_name_taken_text($name, $holder),
        'url' => PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . (int) $holder['id'],
        'link' => lang('Open it')));
}

function pg_panel_product_unit_price($request, $action)
{
    // The product screen's Content row asks while the operator types, so the
    // unit price it says is worked out where the shop's own is
    // (pg_content_line()). Reads only.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The product screens' own rule, as pg_panel_product_name_check().
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

    $post = array('content_enabled' => '1');

    foreach (array('price', 'content_amount', 'content_unit', 'selection_type', 'gift_card', 'bundle', 'bundle_pricing') as $name) {
        $post[$name] = is_scalar($request[$name] ?? '') ? (string) ($request[$name] ?? '') : '';
    }

    respond(array('status' => 'success') + pg_content_line_of($post, (int) ($request['product_id'] ?? 0)));
}

function pg_panel_shipment_label_choose($request, $action)
{
    // The Create Label chooser of the order screen: the ready label drivers
    // for an address whose shipping method names no carrier, in the
    // suggested order (includes/fn/shipment_label_chooser.php). It answers
    // the drivers, their figures and the province, nothing else of the
    // address.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // The order screen's own rule (validate_ecommerce_access()), in JSON.
    if (($user['role'] > 2) && ($user['manage_ecommerce'] != true)) {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied')));
    }
    validate_token();

    if (!pg_shipment_labels_ready()) {
        respond(array('status' => 'error', 'message' => lang('Run the software update first: the table for shipping labels is missing.')));
    }

    $answer = pg_shipment_label_chooser_read((int) ($request['ship_to_id'] ?? 0));

    respond(array('status' => 'success', 'due' => $answer['due'], 'html' => $answer['html']));
}

/**
 * The main menu's To ship number for a page drawn before it was counted: for
 * a person whose menu has the Orders row, and the one request a minute that
 * works it out for the whole site. The session is let go of first, so the
 * person's other pages do not wait behind the count; a site that keeps the
 * number in the session gets it written back.
 */
function pg_panel_menu_to_ship_count($request, $action)
{
    validate_token();

    if (!USER_MANAGE_ECOMMERCE || !pg_shop_part_open('orders')) {
        return array('status' => 'error', 'message' => lang('Access denied.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_to_ship.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');
    // The older line's window. The count loads these too, but only the request
    // that counts: one given the kept number has to bring its own.
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');

    $held = pg_session_release();
    $to_ship = pg_order_to_ship_menu_count(true);
    pg_session_settle($held);

    // The line is of the same count, held by the function for this request.
    return pg_menu_to_ship_answer($to_ship, ECOMMERCE_SHIPPING ? pg_older_orders_line(pg_dashboard_ops_shipping_scope()['since']) : null);
}
