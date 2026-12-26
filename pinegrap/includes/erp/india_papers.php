<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the invoice of a seller in India carries beside everybody else's: the
 * HS code under a line, and the place of supply, the state the goods go to,
 * which says whether CGST with SGST or IGST is due.
 *
 * The code is kept on the document's line when it is written
 * (erp_invoice_items.gtip), so a paper drawn again says what it said then; a
 * line written before the code was kept has none. The place is read from the
 * order's own addresses. For a seller anywhere else nothing is written and
 * nothing is printed.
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
 * Whether the store sells from India.
 *
 * @return bool
 */
function erp_seller_in_india()
{
    return erp_account_country('') === 'IN';
}

/**
 * The assignment that keeps a line's HS code, for the writers of
 * erp_invoice_items. A line that already names one (a returned line takes the
 * sold line's, an empty one too) keeps it; else it is the product's.
 *
 * @param array $line  product_id, gtip (optional)
 * @return string  "gtip = '…', ", '' for a seller outside India
 */
function erp_india_line_hs_code_sql($line)
{
    if (!erp_seller_in_india()) {
        return '';
    }

    $code = $line['gtip'] ?? null;

    if (($code === null) && ((int) ($line['product_id'] ?? 0) > 0) && waf_table_has_column('products', 'hs_code')) {
        $code = db_value("SELECT hs_code FROM products WHERE id = '" . (int) $line['product_id'] . "'");
    }

    return "gtip = '" . escape(trim((string) $code)) . "', ";
}

/**
 * The places an order's lines were supplied in, each once: the recipient's
 * address, for a line without one the billing address, and for a counter sale
 * the seller's own state. They are the addresses the tax was taken at. Pure.
 *
 * @param array  $order         type, billing_country, billing_state
 * @param array  $lines         of ['ship_to_id', 'country', 'state'], the recipient's
 * @param string $seller_state
 * @return array  of ['country' => ISO code, 'state' => string]
 */
function erp_india_supply_places($order, $lines, $seller_state)
{
    $places = array();

    foreach ($lines as $line) {
        $shipped = ((int) ($line['ship_to_id'] ?? 0) > 0);

        if ((string) ($order['type'] ?? '') === 'local') {
            $place = array('country' => 'IN', 'state' => (string) $seller_state);
        } else {
            $place = array(
                'country' => (string) ($shipped ? ($line['country'] ?? '') : ($order['billing_country'] ?? '')),
                'state' => (string) ($shipped ? ($line['state'] ?? '') : ($order['billing_state'] ?? '')),
            );
        }

        if (!in_array($place, $places, true)) {
            $places[] = $place;
        }
    }

    return $places;
}

/**
 * The place of supply as the paper prints it: the state, or the country of a
 * delivery outside India. A place without a state is left out rather than
 * guessed.
 *
 * @param array $places  erp_india_supply_places()
 * @return string  plain text, '' when none is known
 */
function erp_india_supply_text($places)
{
    $names = array();

    foreach ($places as $place) {
        $country = strtoupper(trim((string) $place['country']));
        $names[] = (($country === '') || ($country === 'IN'))
            ? trim((string) $place['state'])
            : (string) pg_geo_country_label_site($country);
    }

    return implode(', ', array_unique(array_filter($names, 'strlen')));
}

/**
 * The place of supply of a sales document: its order's, else the state of the
 * account it is written to.
 *
 * @param array $invoice  a row of erp_invoices
 * @param array $account  state, country, as the document prints them
 * @param array $seller   state
 * @return string  plain text; '' for a purchase and for a seller outside India
 */
function erp_india_place_of_supply($invoice, $account, $seller)
{
    if (((string) ($invoice['direction'] ?? '') === 'purchase') || !erp_seller_in_india()) {
        return '';
    }

    $order_id = (int) ($invoice['order_id'] ?? 0);
    $order = ($order_id > 0)
        ? db_item("SELECT billing_country, billing_state, " . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . " FROM orders WHERE id = '" . $order_id . "'")
        : null;

    if (!is_array($order)) {
        return erp_india_supply_text(array(array('country' => (string) ($account['country'] ?? ''), 'state' => (string) ($account['state'] ?? ''))));
    }

    return erp_india_supply_text(erp_india_supply_places($order, (array) db_items("SELECT order_items.ship_to_id, ship_tos.country, ship_tos.state
        FROM order_items
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id"), (string) ($seller['state'] ?? '')));
}
