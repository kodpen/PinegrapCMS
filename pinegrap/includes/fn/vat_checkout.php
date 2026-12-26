<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The EU VAT check at checkout: the billing information page and the express
 * order check the VAT id typed in the tax number box against VIES when the
 * billing country is a member state other than the site's. A confirmed id
 * sets the order's tax_exempt flag (reverse charge) and writes the id, the
 * time of the check and the VIES consultation number on the order; a refused
 * id stops the form; VIES not answering leaves the order taxed with a note.
 * No totals code changes: the reverse charge rides the existing flag.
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
 * Does the typed tax number go to VIES? Only when one is typed and both the
 * billing country and the site's are member states and differ. Pure.
 *
 * @param string $tax_number      as typed
 * @param string $billing_country ISO code
 * @param string $site_country    ISO code of the seller
 * @return bool
 */
function pg_vat_checkout_applies($tax_number, $billing_country, $site_country)
{
    if (trim((string) $tax_number) === '') {
        return false;
    }

    $billing = strtoupper(trim((string) $billing_country));
    $site = strtoupper(trim((string) $site_country));

    return pg_vat_eu_member($billing) && pg_vat_eu_member($site) && ($billing !== $site);
}

/**
 * The order's three VAT columns when no confirmed id stands behind the order.
 * Pure.
 *
 * @return array{vat_id:string,vat_checked_at:int,vat_request_id:string}
 */
function pg_vat_order_fields_empty()
{
    return array('vat_id' => '', 'vat_checked_at' => 0, 'vat_request_id' => '');
}

/**
 * What a check means for the order and the customer. tax_exempt is 1 when
 * the reverse charge applies and null when the posted tax-exempt box decides
 * as before; fields are the order's vat_id, vat_checked_at and vat_request_id,
 * cut to their column widths; error stops the form on the tax number box;
 * notice is shown on the next screen. Pure.
 *
 * @param array $check    an answer of pg_vat_check(), array() for none
 * @param array $decision pg_vat_exempt_decision()'s answer
 * @return array{tax_exempt:int|null,fields:array,error:string,notice:string}
 */
function pg_vat_checkout_outcome(array $check, array $decision)
{
    $outcome = array(
        'tax_exempt' => null,
        'fields'     => pg_vat_order_fields_empty(),
        'error'      => '',
        'notice'     => '',
    );

    $reason = (string) ($decision['reason'] ?? '');

    if (!empty($decision['exempt'])) {
        $outcome['tax_exempt'] = 1;
        $outcome['fields'] = array(
            'vat_id'         => substr((string) ($check['id'] ?? ''), 0, 20),
            'vat_checked_at' => (int) ($check['checked_at'] ?? 0),
            'vat_request_id' => substr((string) ($check['request_id'] ?? ''), 0, 32),
        );
        $outcome['notice'] = lang('VAT id verified: the order is invoiced without VAT under the reverse charge, except goods delivered in the country of the seller, which are charged VAT.');

        return $outcome;
    }

    if ($reason === 'unavailable') {
        $outcome['notice'] = lang('The EU VAT service (VIES) could not confirm the VAT id right now, so VAT is charged on this order.');
    } elseif ($reason === 'withdrawn') {
        $outcome['notice'] = lang('The EU VAT service (VIES) no longer confirms the VAT id, so VAT is charged on this order.');
    } elseif ($reason === 'other_country') {
        $outcome['error'] = lang('The VAT id belongs to a member state other than the billing country.');
    } elseif ($reason === 'invalid') {
        $outcome['error'] = (($check['status'] ?? '') === 'malformed')
            ? lang('This is not a valid VAT id for the billing country. Correct it, or clear the box to order with VAT.')
            : lang('The EU VAT service (VIES) does not know this VAT id. Correct it, or clear the box to order with VAT.');
    }

    return $outcome;
}

/**
 * Every notice pg_vat_checkout_outcome() can give, as stored on a form.
 *
 * @return array
 */
function pg_vat_checkout_notices()
{
    $notices = array();

    foreach (array(
        array('exempt' => true, 'reason' => 'exempt'),
        array('exempt' => false, 'reason' => 'unavailable'),
        array('exempt' => false, 'reason' => 'withdrawn'),
    ) as $decision) {
        $notices[] = h(pg_vat_checkout_outcome(array(), $decision)['notice']);
    }

    return $notices;
}

/**
 * The tax number box's width: a Turkish store keeps the 11 digits of the
 * identity number, elsewhere an EU VAT id with its prefix fits
 * (contacts.tax_number is VARCHAR(20)). Pure.
 *
 * @param string $store_country ISO code
 * @return int
 */
function pg_vat_tax_number_width($store_country)
{
    return (strtoupper((string) $store_country) === 'TR') ? 11 : 20;
}

/**
 * Takes the VAT check's notices off a form and answers them; its other
 * notices stay. submit_order.php sends an order back while its form holds a
 * notice, and these say what the tax is, not that something is wrong: left
 * there, an express order with a confirmed VAT id could never be placed.
 *
 * @param liveform $form
 * @return array the notices taken, as stored on the form
 */
function pg_vat_checkout_notices_take($form)
{
    $notices = $form->get_notices();
    $taken = array_values(array_intersect($notices, pg_vat_checkout_notices()));

    if ($taken) {
        $form->clear_notices();

        foreach (array_diff($notices, $taken) as $notice) {
            $form->add_notice($notice);
        }
    }

    return $taken;
}

/**
 * What the tax number box and row are called: VKN / TCKN in a Turkish store,
 * a tax number elsewhere, as View Order and the ERP name it. Pure.
 *
 * @param string|null $store_country ISO code; null: the store's own
 * @return string plain text, not escaped
 */
function pg_vat_tax_number_label($store_country = null)
{
    if ($store_country === null) {
        $store_country = pg_erp_store_country();
    }

    return (strtoupper((string) $store_country) === 'TR') ? lang('VKN / TCKN') : lang('Tax number');
}

/**
 * Whether the starter site's checkout asks the buyer's tax number: a Turkish
 * store writes it on the invoice, and in an EU member state it is the VAT id
 * the reverse charge rests on. Elsewhere it decides nothing at the checkout.
 *
 * @param string|null $store_country ISO code; null: the store's own
 * @return bool
 */
function pg_vat_tax_boxes_offered($store_country = null)
{
    if ($store_country === null) {
        $store_country = pg_erp_store_country();
    }

    $store_country = strtoupper((string) $store_country);

    return ($store_country === 'TR') || pg_vat_eu_member($store_country);
}

/**
 * Does orders carry the VAT columns yet? They arrive with a 2026.11.0
 * migration step, and files land before the upgrade runs.
 *
 * @return bool
 */
function pg_vat_order_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('orders', 'vat_id') && pg_schema_has('orders', 'vat_request_id');
    }

    return $ready;
}

/**
 * The tax-exempt box as the order takes it: 1 only when it was ticked and the
 * store offers it (tax on and tax exemption on, the settings that draw the
 * box). The field is posted by the browser, so a value sent while the box is
 * not offered would otherwise place the order without tax.
 *
 * @param mixed $posted     the posted tax_exempt value
 * @param bool  $tax_on     ECOMMERCE_TAX
 * @param bool  $exempt_on  ECOMMERCE_TAX_EXEMPT
 * @return int
 */
function pg_tax_exempt_box($posted, $tax_on, $exempt_on)
{
    return ($tax_on && $exempt_on && !empty($posted)) ? 1 : 0;
}

/**
 * The tax-exempt box as a checkout form draws it from the order: ticked only
 * when the order is exempt by the box. An exemption a VIES-confirmed VAT id
 * set (orders.vat_id) is the reverse charge, not the box: drawn ticked from
 * it, the box would keep the order untaxed after the customer changes the
 * billing country or clears the id, since the posted box decides then. Pure.
 *
 * @param array|null $order a row of orders (tax_exempt, vat_id when present)
 * @return string '1' or ''
 */
function pg_tax_exempt_box_start($order)
{
    if (!is_array($order) || ((string) ($order['tax_exempt'] ?? '') !== '1')) {
        return '';
    }

    return (trim((string) ($order['vat_id'] ?? '')) === '') ? '1' : '';
}

/**
 * The VIES-confirmed VAT id an order carries, '' for none or before the
 * migration step adds the column.
 *
 * @param string|int $order_id
 * @return string
 */
function pg_vat_order_id($order_id)
{
    if (((int) $order_id <= 0) || !pg_vat_order_ready()) {
        return '';
    }

    return (string) db_value("SELECT vat_id FROM orders WHERE id = '" . (int) $order_id . "'");
}

/**
 * A VAT id as a person reads it: "Erased" where an erasure took the number.
 * Pure but for lang().
 *
 * @param string $vat_id orders.vat_id
 * @return string
 */
function pg_vat_id_shown($vat_id)
{
    return pg_vat_id_erased($vat_id) ? lang('Erased') : (string) $vat_id;
}

/**
 * Runs the check for a checkout form and writes the order's VAT columns.
 * Called after the form's own checks, before its orders UPDATE; answers the
 * tax_exempt value that UPDATE writes. A refusal marks the tax number box;
 * a notice goes to $notice_form (the screen the customer sees next).
 *
 * @param liveform      $form        the billing or express order form
 * @param int           $tax_exempt  the posted tax-exempt box (0 or 1); counts only
 *                                   where the store offers it (pg_checkout_exempt_posted())
 * @param string|int    $order_id
 * @param liveform|null $notice_form where the notice is shown; null: $form
 * @return int
 */
function pg_vat_checkout_apply($form, $tax_exempt, $order_id, $notice_form = null)
{
    $tax_exempt = pg_checkout_exempt_posted($tax_exempt, $order_id);

    if (!defined('ECOMMERCE_TAX') || !ECOMMERCE_TAX || !pg_vat_order_ready() || !$form->field_in_session('tax_number')) {
        // No check stands behind this submit: a reverse charge confirmed on
        // an earlier one (another form, the tax then on) no longer applies.
        pg_vat_order_write($order_id, pg_vat_order_fields_empty());

        return $tax_exempt;
    }

    $tax_number = (string) $form->get_field_value('tax_number');
    $billing_country = strtoupper(trim((string) $form->get_field_value('billing_country')));
    $site_country = function_exists('pg_erp_store_country') ? (string) pg_erp_store_country() : '';

    $check = array();

    if (pg_vat_checkout_applies($tax_number, $billing_country, $site_country) && !$form->check_field_error('tax_number')) {
        $check = pg_vat_check($tax_number, array('country' => $billing_country));
    }

    $outcome = pg_vat_checkout_outcome($check, pg_vat_exempt_decision($check, $billing_country, $site_country));

    if ($outcome['error'] !== '') {
        $form->mark_error('tax_number', $outcome['error']);
    }

    $target = ($notice_form !== null) ? $notice_form : $form;

    // The next screen keeps its notices until the order is placed: a notice
    // of an earlier try (another id, another country) is dropped first.
    pg_vat_checkout_notices_take($target);

    if ($outcome['notice'] !== '') {
        $target->add_notice(h($outcome['notice']));
    }

    pg_vat_order_write($order_id, $outcome['fields']);

    return ($outcome['tax_exempt'] !== null) ? (int) $outcome['tax_exempt'] : $tax_exempt;
}

/**
 * Whether the answer an open order's reverse charge rests on is older than
 * the day an answer is kept (PG_VAT_CACHE_TTL). Pure.
 *
 * @param array|null $order a row of orders (tax_exempt, vat_id, vat_checked_at)
 * @param int        $now
 * @return bool
 */
function pg_vat_order_stale($order, $now)
{
    return is_array($order)
        && (pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? '')) === 'reverse_charge')
        && ((int) $now - (int) ($order['vat_checked_at'] ?? 0) >= PG_VAT_CACHE_TTL);
}

/**
 * Asks VIES again about the VAT id of an open order whose answer is no longer
 * of the day: the billing page checks the id once, and a cart left on the
 * preview page for weeks would otherwise be sold without VAT on an id given
 * up since. An id VIES still confirms gets its new time; for any other answer
 * the order is taxed and the notice says why. Called before the order's tax
 * is taken; a placed order is never asked about, nor one somebody else is
 * paying: it keeps the billing details its payment was started with.
 *
 * @param string|int $order_id
 * @param array      $options pg_vat_check()'s
 * @return string the notice for the customer, '' for none; plain text
 */
function pg_vat_order_recheck($order_id, array $options = array())
{
    if (((int) $order_id <= 0) || !pg_vat_order_ready()) {
        return '';
    }

    $order = db_item("SELECT tax_exempt, vat_id, vat_checked_at, billing_country
        FROM orders
        WHERE id = '" . (int) $order_id . "' AND status = 'incomplete'");

    if (!pg_vat_order_stale($order, time())) {
        return '';
    }

    $check = pg_vat_check($order['vat_id'], array('country' => $order['billing_country']) + $options);
    $decision = pg_vat_exempt_decision($check, $order['billing_country'], (string) pg_erp_store_country());

    if (empty($decision['exempt']) && ($decision['reason'] !== 'unavailable')) {
        $decision['reason'] = 'withdrawn';
    }

    $outcome = pg_vat_checkout_outcome($check, $decision);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
    $written = pg_order_under_payment_bill((int) $order_id, function () use ($order_id, $outcome) {
        pg_vat_order_write($order_id, $outcome['fields']);

        if ($outcome['tax_exempt'] !== 1) {
            db_q("UPDATE orders SET tax_exempt = 0 WHERE id = ?", array((int) $order_id));
        }
    });

    return ($written && ($outcome['tax_exempt'] !== 1)) ? $outcome['notice'] : '';
}

/**
 * Writes the order's VAT columns.
 *
 * @param string|int $order_id
 * @param array      $fields pg_vat_checkout_outcome()'s fields
 * @return bool
 */
function pg_vat_order_write($order_id, array $fields)
{
    if (((int) $order_id <= 0) || !pg_vat_order_ready()) {
        return false;
    }

    return (bool) db_q(
        "UPDATE orders SET vat_id = ?, vat_checked_at = ?, vat_request_id = ? WHERE id = ?",
        array((string) $fields['vat_id'], (int) $fields['vat_checked_at'], (string) $fields['vat_request_id'], (int) $order_id)
    );
}

/**
 * The line an order with a VIES-confirmed VAT id carries on its screen and
 * printout: the reverse charge, the id, when VIES confirmed it and, when VIES
 * gave one, the consultation number. '' for an order without a confirmed id,
 * one that is not tax-exempt, or one whose every line is taxed as delivered
 * in the seller's country; a mixed order's note says which part is taxed.
 *
 * @param array $order a row of orders (vat_id, vat_checked_at, vat_request_id),
 *                     and vat_lines (pg_vat_order_lines()) when read; without
 *                     it every line is taken as reverse-charged
 * @return string plain text, not escaped
 */
function pg_vat_order_note(array $order)
{
    $vat_id = trim((string) ($order['vat_id'] ?? ''));

    // An order charged VAT carries no reverse charge, whatever id it kept.
    if (($vat_id === '') || (array_key_exists('tax_exempt', $order) && ((string) $order['tax_exempt'] !== '1'))) {
        return '';
    }

    // Nor does one whose every line was delivered in the seller's country.
    $lines = isset($order['vat_lines']) && is_array($order['vat_lines']) ? $order['vat_lines'] : null;

    if (($lines !== null) && ((int) ($lines['exempt'] ?? 0) === 0)) {
        return '';
    }

    $checked_at = (int) ($order['vat_checked_at'] ?? 0);
    $day = ($checked_at > 0) ? date('Y-m-d H:i', $checked_at) : '';

    if (pg_vat_id_erased($vat_id)) {
        $note = ($checked_at > 0)
            ? lang(array('string' => 'Reverse charge: the VAT id (erased) was confirmed by VIES on {var:1}.', 'vars' => array($day)))
            : lang('Reverse charge: the VAT id (erased) was confirmed by VIES.');
    } else {
        $note = ($checked_at > 0)
            ? lang(array('string' => 'Reverse charge: VAT id {var:1} confirmed by VIES on {var:2}.', 'vars' => array($vat_id, $day)))
            : lang(array('string' => 'Reverse charge: VAT id {var:1} confirmed by VIES.', 'vars' => array($vat_id)));
    }

    $request_id = trim((string) ($order['vat_request_id'] ?? ''));

    if ($request_id !== '') {
        $note .= ' ' . lang(array('string' => 'VIES consultation number: {var:1}.', 'vars' => array($request_id)));
    }

    if (($lines !== null) && ((int) ($lines['taxed'] ?? 0) > 0)) {
        $note .= ' ' . lang('Goods delivered in the country of the seller are charged VAT.');
    }

    return $note;
}

/**
 * The foreign countries an order's lines went to without tax because no tax
 * zone of the shop covers the address, each named once in the order of the
 * lines. A line counts when tax was worked out for it and came to nothing,
 * the product is taxed and has no rate of 0 of its own, and $in_area says the
 * address is in no zone. A line collected at the shop, a line that costs
 * nothing, and a product deleted since say nothing. Pure.
 *
 * @param array    $lines        rows: price, taxable, product_rate, tax_class,
 *                               tax_rate and tax_total (as stored on the
 *                               line), tax_country, pickup, ship_to_id,
 *                               ship_country, ship_state
 * @param array    $billing      country, state: a line without a recipient
 *                               is taxed on this address
 * @param string   $site_country ISO code of the seller
 * @param callable $in_area      (country, state) => bool, a rate stands for it
 * @return array ISO codes
 */
function pg_tax_outside_countries(array $lines, array $billing, $site_country, callable $in_area)
{
    $site_country = strtoupper(trim((string) $site_country));
    $countries = array();

    if ($site_country === '') {
        return array();
    }

    foreach ($lines as $line) {
        // No stored rate: the tax was off, or the line is older than the
        // column. A zero-rate product in the EU may owe its 0 to its class.
        if (!isset($line['tax_rate']) || ((float) $line['tax_rate'] != 0) || ((int) $line['tax_total'] !== 0)
            || ((int) $line['price'] <= 0) || empty($line['taxable']) || !empty($line['pickup'])
            || ((string) ($line['product_rate'] ?? '') !== '' && ((float) $line['product_rate'] == 0))
            || (((string) ($line['tax_class'] ?? '') === 'zero') && (trim((string) ($line['tax_country'] ?? '')) !== ''))) {
            continue;
        }

        $shipped = ((int) $line['ship_to_id'] > 0);
        $country = strtoupper(trim((string) ($shipped ? $line['ship_country'] : ($billing['country'] ?? ''))));
        $state = (string) ($shipped ? $line['ship_state'] : ($billing['state'] ?? ''));

        if (($country === '') || ($country === $site_country) || in_array($country, $countries, true) || $in_area($country, $state)) {
            continue;
        }

        $countries[] = $country;
    }

    return $countries;
}

/**
 * pg_tax_outside_countries() of an order on the site. The zones are those of
 * now, and an order does not keep the zone it was in: one placed before a
 * zone last lost a place (pg_store_tax_area_shrunk()) may have been taxed at
 * a zone's 0 and answers nothing. A counter sale and a marketplace order are
 * not taxed on the buyer's address, an exempt one has its own reason.
 *
 * @param int $order_id
 * @return array ISO code => the country's name as the site stores it
 */
function pg_vat_order_outside_countries($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id < 1) || !pg_schema_has('order_items', 'tax_rate') || !pg_schema_has('config_text')) {
        return array();
    }

    $order = db_item("SELECT status, tax_exempt, order_date, billing_country, billing_state, " . (pg_schema_has('orders', 'type') ? 'type' : "'online' AS type") . "
        FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order) || !empty($order['tax_exempt']) || ((string) $order['type'] !== 'online')) {
        return array();
    }

    // An open order was taxed for the page being drawn.
    if (((string) $order['status'] === 'incomplete')
        ? !pg_tax_switched_on()
        : ((int) $order['order_date'] <= (int) pg_config_text(PG_TAX_AREA_SHRUNK))) {
        return array();
    }

    $pickup = pg_schema_has('shipping_methods', 'stock_location_id');
    $lines = (array) db_items(
        "SELECT order_items.price, order_items.tax_rate, order_items.tax_total, order_items.ship_to_id,
            " . (pg_schema_has('order_items', 'tax_country') ? 'order_items.tax_country' : "'' AS tax_country") . ",
            products.taxable, products.tax_rate AS product_rate,
            " . (pg_schema_has('products', 'tax_class') ? 'products.tax_class' : "'' AS tax_class") . ",
            ship_tos.country AS ship_country, ship_tos.state AS ship_state,
            " . ($pickup ? 'shipping_methods.stock_location_id' : '0') . " AS pickup
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id" . ($pickup ? "
        LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id" : '') . "
        WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id");

    $names = array();

    foreach (pg_tax_outside_countries(
        $lines,
        array('country' => $order['billing_country'], 'state' => $order['billing_state']),
        (string) pg_erp_store_country(),
        function ($country, $state) {
            return pg_tax_rate_for_buyer_address($country, $state, date('Y-m-d')) !== false;
        }
    ) as $code) {
        $names[$code] = (string) db_value("SELECT name FROM countries WHERE code = '" . e($code) . "'");
    }

    return $names;
}

/**
 * Why an order, or a part of it, went out without tax: its address is in no
 * tax zone. Neutral: the sentence a country's law asks for is the shop's own.
 *
 * Pure.
 *
 * @param array $countries pg_vat_order_outside_countries()
 * @return string plain text, not escaped; '' for none
 */
function pg_vat_outside_note(array $countries)
{
    if (!$countries) {
        return '';
    }

    return lang(array(
        'string' => 'No tax: delivered to {var:1}, outside the shop\'s tax area.',
        'vars' => array(implode(', ', array_map('pg_geo_country_label', $countries, array_keys($countries)))),
    ));
}

/**
 * The tax-exempt line and the note on the tax the customer's order
 * preview, receipt and receipt e-mail print in the billing block: the
 * reverse charge, or that the order left the shop's tax area. The
 * "Tax-Exempt" line follows the tax-exempt box only where the store offers
 * it ($exempt_offered), but a VIES-confirmed VAT id makes the order
 * tax-exempt whatever that setting is, so its note and the line always show:
 * without them the customer sees a total without VAT and no reason. Pure.
 *
 * @param array $order          tax_exempt, and vat_id, vat_checked_at,
 *                              vat_request_id when the columns exist,
 *                              outside_countries and exempt_in_part when read
 * @param bool  $exempt_offered the store offers the tax-exempt box
 * @return array ('tax_exempt' => bool, 'note' => string)
 */
function pg_vat_customer_billing(array $order, $exempt_offered)
{
    $note = pg_vat_order_note($order);
    // The flag a confirmed id set is the reverse charge, shown by its note.
    $flag = pg_vat_order_tax_mode($order['tax_exempt'] ?? '', $order['vat_id'] ?? '') === 'exempt';

    if ($flag && !empty($order['exempt_in_part'])) {
        return array('tax_exempt' => true, 'note' => pg_order_exempt_in_part_note());
    }

    return array(
        'tax_exempt' => ($note !== '') || ($exempt_offered && $flag),
        'note' => ($note !== '') ? $note : pg_vat_outside_note($order['outside_countries'] ?? array()),
    );
}

/**
 * What pg_vat_customer_billing() reads beside the exemption: the order's VAT
 * check columns (vat_id, vat_checked_at, vat_request_id), where the orders
 * table has them, the countries outside the shop's tax area it went to, and
 * whether an exempt order has taxed lines too.
 *
 * @param int $order_id
 * @return array
 */
function pg_vat_order_columns($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id < 1) {
        return array();
    }

    $outside = array('outside_countries' => pg_vat_order_outside_countries($order_id), 'exempt_in_part' => pg_order_exempt_in_part($order_id));

    if (!pg_vat_order_ready()) {
        return $outside;
    }

    $columns = $outside + (array) db_item(
        "SELECT vat_id, vat_checked_at, vat_request_id
        FROM orders
        WHERE id = '" . $order_id . "'");

    if (trim((string) ($columns['vat_id'] ?? '')) !== '') {
        $columns['vat_lines'] = pg_vat_order_lines($order_id);
    }

    return $columns;
}

/**
 * How an order's tax is taken: 'exempt' for the tax-exempt box (every line
 * without VAT), 'reverse_charge' for a VAT id VIES confirmed (orders.vat_id
 * set with the flag: decided per line, pg_vat_line_reverse_charged()),
 * 'taxed' otherwise. Pure.
 *
 * @param mixed  $tax_exempt orders.tax_exempt
 * @param string $vat_id     orders.vat_id, '' without the column
 * @return string
 */
function pg_vat_order_tax_mode($tax_exempt, $vat_id)
{
    if (empty($tax_exempt)) {
        return 'taxed';
    }

    return (trim((string) $vat_id) === '') ? 'exempt' : 'reverse_charge';
}

/**
 * The lines of an order as their taxes are taken (update_order_item_taxes()):
 * with the box every line is charged no tax and taxed in no member state;
 * with the reverse charge only the lines pg_vat_line_reverse_charged() names;
 * an ordinary order is left as it is. Pure.
 *
 * @param array  $lines        id => amount, rate, country (ISO code the line
 *                             is taxed on), ship_to_id, alone
 * @param string $mode         pg_vat_order_tax_mode()
 * @param string $site_country ISO code of the seller
 * @return array the lines
 */
function pg_vat_reverse_charge_lines(array $lines, $mode, $site_country)
{
    if (($mode !== 'exempt') && ($mode !== 'reverse_charge')) {
        return $lines;
    }

    foreach ($lines as $id => $line) {
        if (($mode === 'exempt')
            || pg_vat_line_reverse_charged((int) ($line['ship_to_id'] ?? 0), (string) ($line['country'] ?? ''), $site_country)) {
            $lines[$id]['rate'] = 0;
            $lines[$id]['country'] = '';
        }
    }

    return $lines;
}

/**
 * How many lines of a placed order the reverse charge left without VAT and
 * how many were taxed as delivered in the seller's country. With
 * order_items.tax_country a line taxed in a member state is taxed and one
 * with '' or NULL (taxed before the column, or before the rule was per line)
 * is not; without the column the recipient decides. Pure.
 *
 * @param array  $lines           rows: ship_to_id, ship_country, tax_country
 * @param string $site_country    ISO code of the seller
 * @param bool   $with_country    the rows carry tax_country
 * @param string $billing_country ISO code, for a line without a recipient
 * @return array{exempt:int,taxed:int}
 */
function pg_vat_line_split(array $lines, $site_country, $with_country, $billing_country = '')
{
    $split = array('exempt' => 0, 'taxed' => 0);

    foreach ($lines as $line) {
        if ($with_country) {
            $taxed = trim((string) ($line['tax_country'] ?? '')) !== '';
        } else {
            $ship_to_id = (int) ($line['ship_to_id'] ?? 0);
            $country = ($ship_to_id > 0) ? (string) ($line['ship_country'] ?? '') : (string) $billing_country;
            $taxed = !pg_vat_line_reverse_charged($ship_to_id, $country, $site_country);
        }

        $split[$taxed ? 'taxed' : 'exempt']++;
    }

    return $split;
}

/**
 * pg_vat_line_split() of an order's active lines, read from the database.
 *
 * @param int $order_id
 * @return array{exempt:int,taxed:int}
 */
function pg_vat_order_lines($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id < 1) {
        return array('exempt' => 0, 'taxed' => 0);
    }

    $with_country = pg_schema_has('order_items', 'tax_country');
    $rows = (array) db_items(
        "SELECT order_items.ship_to_id, ship_tos.country AS ship_country" . ($with_country ? ", order_items.tax_country" : "") . "
        FROM order_items
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql());

    return pg_vat_line_split(
        $rows,
        function_exists('pg_erp_store_country') ? (string) pg_erp_store_country() : '',
        $with_country,
        (string) db_value("SELECT billing_country FROM orders WHERE id = '" . $order_id . "'")
    );
}

/**
 * Whether an order's screen and printout show it as tax-exempt: the box, or
 * the reverse charge when at least one line is without VAT by it
 * (pg_vat_order_note() not empty).
 *
 * @param array $order tax_exempt, vat_id and vat_lines when read
 * @return bool
 */
function pg_vat_order_tax_exempt_shown(array $order)
{
    $mode = pg_vat_order_tax_mode($order['tax_exempt'] ?? '', $order['vat_id'] ?? '');

    return ($mode === 'exempt') || (($mode === 'reverse_charge') && (pg_vat_order_note($order) !== ''));
}

/**
 * The tax number box's attributes on a designed checkout form, fitted to the
 * store's country: a Turkish store keeps them (10 or 11 digits); elsewhere
 * the digits-only pattern goes and the box takes an EU VAT id with its
 * prefix, as wide as contacts.tax_number. Pure.
 *
 * @param array  $attrs         list of array('name' => …, 'value' => …)
 * @param string $store_country ISO code
 * @return array the fitted list
 */
function pg_vat_tax_number_attrs_fit(array $attrs, $store_country)
{
    $width = pg_vat_tax_number_width($store_country);

    if ($width === 11) {
        return $attrs;
    }

    $fitted = array();

    foreach ($attrs as $attr) {
        $name = strtolower((string) ($attr['name'] ?? ''));

        if ($name === 'pattern') {
            continue;
        }

        if ($name === 'maxlength') {
            $attr['value'] = (string) $width;
        } elseif ($name === 'inputmode') {
            $attr['value'] = 'text';
        }

        $fitted[] = $attr;
    }

    return $fitted;
}

/**
 * The hint under the tax number box for a store outside Turkey, '' for a
 * Turkish store (its box keeps the digits hint).
 *
 * @param string $store_country ISO code
 * @return string
 */
function pg_vat_tax_number_hint($store_country)
{
    return (pg_vat_tax_number_width($store_country) === 11)
        ? ''
        : lang('Your tax number; an EU VAT id with its country prefix, for example DE123456789.');
}

/**
 * The hint a designed checkout shows under its tax number box: '' for a
 * Turkish store (the box keeps the digits hint), the VAT id hint in the EU;
 * a VAT id says nothing to a buyer of a store elsewhere.
 *
 * @param string $store_country ISO code
 * @return string
 */
function pg_vat_tax_number_box_hint($store_country)
{
    $hint = pg_vat_tax_number_hint($store_country);

    return (($hint === '') || pg_vat_tax_boxes_offered($store_country)) ? $hint : lang('Your tax number, printed on the invoice.');
}

/**
 * What the empty tax boxes of the checkout are filled with: the contact's
 * own number and office. Pure.
 *
 * @param mixed $contact   the number and office the boxes start with
 *                         (pg_order_tax_pair()), null for none
 * @param array $in_session the boxes that hold a typed value already
 * @return array box name => value
 */
function pg_vat_tax_boxes_values($contact, $in_session)
{
    $values = array();

    foreach (array('tax_number', 'tax_office') as $name) {
        if (!in_array($name, $in_session, true) && is_array($contact) && isset($contact[$name]) && (trim((string) $contact[$name]) !== '')) {
            $values[$name] = trim((string) $contact[$name]);
        }
    }

    return $values;
}

/**
 * Prepares the tax boxes of the classic express order layout before they are
 * drawn: their widths, and the number and office typed for this order, else a
 * signed-in customer's own. No card is read for a guest, nor for staff seeing
 * the page as a customer.
 *
 * @param liveform $form
 * @return void
 */
function pg_vat_tax_boxes_prepare($form)
{
    $contact = null;
    $ghost = !empty($_SESSION['software']['ghost']);

    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN && !$ghost && defined('USER_CONTACT_ID') && ((int) USER_CONTACT_ID > 0)) {
        $contact = db_item("SELECT tax_number, tax_office FROM contacts WHERE id = '" . (int) USER_CONTACT_ID . "'");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
    $contact = pg_order_tax_pair(pg_order_tax_own((int) ($_SESSION['ecommerce']['order_id'] ?? 0)), $contact);

    $in_session = array_values(array_filter(array('tax_number', 'tax_office'), function ($name) use ($form) {
        return $form->field_in_session($name);
    }));

    foreach (pg_vat_tax_boxes_values($contact, $in_session) as $name => $value) {
        $form->assign_field_value($name, $value);
    }

    $form->set('tax_number', 'maxlength', pg_vat_tax_number_width(pg_erp_store_country()));
    $form->set('tax_office', 'maxlength', 100);
}
