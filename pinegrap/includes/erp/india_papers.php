<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the invoice of a seller in India carries beside everybody else's: the
 * HS code under a line, the place of supply, the state the goods go to, which
 * says whether CGST with SGST or IGST is due, and a title that follows why the
 * goods were sold without tax (erp_india_invoice_titles()).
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

/**
 * Whether a buyer's tax number is a GSTIN: fifteen characters, the first two
 * the state's digits. A buyer who gave another number (a PAN has ten) is not
 * registered. Pure.
 *
 * @param string $number
 * @return bool
 */
function erp_india_is_gstin($number)
{
    return preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', strtoupper((string) preg_replace('/[\s.\/-]+/', '', (string) $number))) === 1;
}

/**
 * Which paper an order's goods ask of a registered seller in India: a bill of
 * supply for exempt or nil-rated goods alone (CGST Act, s. 31(3)(c)), an
 * invoice-cum-bill of supply for taxed and exempt goods sold together to a
 * buyer without a GSTIN (CGST Rules, rule 46A), the invoice for anything else.
 *
 * It stays the invoice where one line is not told: an order from before the
 * reasons were kept, an address in no tax zone, a zone of 0 %. So it does for
 * an order sold as Tax-Exempt, since a bill of supply is for exempt goods and
 * not for a buyer who pays no tax, and for one that leaves India, since an
 * export is zero-rated whatever the goods are. A tax charged on the shipping
 * makes a paper of exempt goods a taxed one too. Pure.
 *
 * @param array  $order  type, tax_exempt, billing_country
 * @param array  $lines  the lines on the paper, of pg_orders_tax_reason_lines()
 * @param int    $tax    the paper's tax, minor units
 * @param string $buyer_number
 * @return string '' | bill | invoice_and_bill
 */
function erp_india_title_of_goods($order, $lines, $tax, $buyer_number)
{
    if (!$lines || !empty($order['tax_exempt'])) {
        return '';
    }

    $taxed = ((int) $tax !== 0);
    $exempt = false;

    foreach ($lines as $line) {
        // Collected at the shop, or sold at its counter, the goods stay here.
        if (((string) ($order['type'] ?? '') !== 'local') && empty($line['pickup'])) {
            $country = strtoupper(trim((string) (((int) $line['ship_to_id'] > 0) ? $line['ship_country'] : ($order['billing_country'] ?? ''))));

            if (($country !== '') && ($country !== 'IN')) {
                return '';
            }
        }

        if (pg_order_tax_reason_is_goods($line['tax_reason'] ?? '')) {
            $exempt = true;
        } elseif ((float) ($line['tax_rate'] ?? 0) > 0) {
            $taxed = true;
        } else {
            return '';
        }
    }

    if (!$exempt) {
        return '';
    }

    if (!$taxed) {
        return 'bill';
    }

    return erp_india_is_gstin($buyer_number) ? '' : 'invoice_and_bill';
}

/**
 * erp_india_title_of_goods() of the sales invoices made from orders. A seller
 * elsewhere, one without a tax number, a return, a purchase and an invoice no
 * order made have none. The same few queries for one invoice and for a list.
 *
 * @param array $invoice_ids
 * @return array invoice id => bill | invoice_and_bill, those that have one alone
 */
function erp_india_invoice_titles($invoice_ids)
{
    $invoice_ids = array_values(array_unique(array_filter(array_map('intval', (array) $invoice_ids))));

    if (!$invoice_ids || !erp_seller_in_india()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

    if (!pg_order_tax_reason_ready()) {
        return array();
    }

    $invoices = (array) db_items("SELECT i.id, i.direction, i.status, i.issue_date, i.order_id, i.tax_total, i.account_title, i.account_tax_number,
            a.title AS live_title, a.tax_number AS live_tax_number,
            o.order_date, o.tax_exempt, o.billing_country, " . (pg_schema_has('orders', 'type') ? 'o.type' : "'online' AS type") . "
        FROM erp_invoices i
        INNER JOIN orders o ON o.id = i.order_id
        LEFT JOIN erp_accounts a ON a.id = i.account_id
        WHERE i.id IN (" . implode(', ', $invoice_ids) . ") AND i.direction = 'sales' AND i.doc_type = 'invoice'");
    $lines = pg_orders_tax_reason_lines(array_column($invoices, 'order_id'));
    $titles = array();

    foreach ($invoices as $invoice) {
        // A recurring line that had not started is not on the invoice.
        $title = erp_india_title_of_goods(
            $invoice,
            erp_order_charged_items($invoice, $lines[(int) $invoice['order_id']] ?? array()),
            (int) $invoice['tax_total'],
            (string) (erp_invoice_reads_live_account($invoice) ? $invoice['live_tax_number'] : $invoice['account_tax_number'])
        );

        if ($title === '') {
            continue;
        }

        $seller = erp_invoice_seller_kept($invoice) ?? array('vkn' => defined('ERP_SELLER_VKN') ? ERP_SELLER_VKN : '');

        if (trim((string) $seller['vkn']) !== '') {
            $titles[(int) $invoice['id']] = $title;
        }
    }

    return $titles;
}

/**
 * What such a paper is called in a sentence, a subject or a list; the
 * document's own title is in capitals.
 *
 * @param string $title  erp_india_invoice_titles()
 * @return string
 */
function erp_india_title_name($title)
{
    return ($title === 'bill') ? lang('Bill of Supply') : lang('Invoice-cum-Bill of Supply');
}
