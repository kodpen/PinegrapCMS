<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the names of a document's taxes (erp_invoice_tax_parts): GST and QST,
 * CGST and SGST. This module alone reads and writes the table.
 *
 *   erp_order_invoice_taxes()    the parts of an order's invoice lines, by the order's names
 *   erp_typed_tax_parts()        the parts of lines typed by hand, by the zone's names
 *   erp_typed_tax_parts_save()   the same, written with the lines of a typed document
 *   erp_return_line_taxes()      the parts of a returned line, out of its parent line's
 *   erp_document_tax_parts()     the stored parts of documents, line by line
 *   erp_document_tax_parts_save(), erp_document_tax_parts_delete()
 *   erp_document_taxes()         a document's taxes by name, as its papers print them
 *
 * And of the mark of an invoice whose shop charges no tax at all
 * (erp_invoices.no_tax_charged): erp_no_tax_charged_at_issue() decides it,
 * erp_no_tax_charged() reads it.
 *
 * The figures stay where they are: a line's tax_total is the tax and its parts
 * add up to it. On an order's invoice that has parts every taxed line has them,
 * one taxed without a name carrying one with an empty name; a typed line
 * without names has none. A document without rows is one tax without a name. Nothing here asks for an order behind the document.
 * What goes to an accounting service or an e-document is never read from here.
 *
 * Loaded where it is asked, not with the ERP's bootstrap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');

/**
 * The parts of the lines an order's invoice is written with. A line of goods
 * takes the names its order line was sold under; a charge has no order line
 * and takes those of the goods at its rate, by what they come to, as the
 * order's own charges do (pg_order_charge_tax_parts()). Pure.
 *
 * @param array $order_parts  pg_order_tax_parts()
 * @param array $lines        the lines of erp_order_lines()
 * @param int   $step         the currency's smallest unit in hundredths
 * @return array  key in $lines => parts, the taxed lines alone; empty for an order whose tax has no names
 */
function erp_order_invoice_taxes(array $order_parts, array $lines, $step = 1)
{
    $named = array();

    foreach ($order_parts as $part) {
        if ($part['order_item_id'] !== null) {
            $named[(int) $part['order_item_id']][] = $part;
        }
    }

    if (!$named) {
        return array();
    }

    $taxes = array();
    $goods = array();
    $before = array();
    $charges = array();

    foreach ($lines as $index => $line) {
        $tax = (int) $line['tax_total'];
        $rate = number_format(max(0, (float) $line['tax_rate']), 3, '.', '');

        if (!isset($line['order_item_id'])) {
            if ($tax !== 0) {
                $charges[$rate][$index] = $tax;
            }

            continue;
        }

        $parts = $named[(int) $line['order_item_id']] ?? array();
        $goods[] = array('amount' => (int) $line['line_total'] - (int) $line['discount_amount'], 'rate' => $rate, 'parts' => $parts);
        $before[] = (int) $line['line_total'];

        if ($tax !== 0) {
            $taxes[$index] = pg_tax_parts_share($parts ?: array(array('name' => '', 'rate' => $rate, 'amount' => $tax)), $tax, $step);
        }
    }

    // Goods the discount took whole are weighed by their amounts before it.
    foreach (pg_order_charge_whole_weights($before) as $key => $whole) {
        $goods[$key]['whole'] = $whole;
    }

    foreach ($charges as $rate => $of_rate) {
        // Named once for the rate, so that the charges together carry what the
        // order kept for them.
        $left = pg_order_charge_tax_parts(array($rate => array_sum($of_rate)), $goods, $step)
            ?: array(array('name' => '', 'rate' => $rate, 'amount' => array_sum($of_rate)));
        $left = erp_tax_parts_less($left, array());

        foreach ($of_rate as $index => $tax) {
            $taxes[$index] = pg_tax_parts_share($left, $tax, $step);
            $left = erp_tax_parts_less($left, $taxes[$index]);
        }
    }

    ksort($taxes);

    return $taxes;
}

/**
 * The parts of lines typed by hand, split over the names of the zone their
 * rate was offered from as an order's line is. A line has none when its rate
 * is neither what the names come to nor the one it was offered (somebody
 * changed it), when it carries a second tax, and when it has no tax. Pure.
 *
 * @param array $lines    erp_manual_lines_build() lines
 * @param array $names    pg_zone_taxes() of the zone
 * @param array $offered  product id => the rate its line starts with; 0 => the zone's rate
 * @param int   $step     the currency's smallest unit in hundredths
 * @return array  key in $lines => parts, the named lines alone
 */
function erp_typed_tax_parts(array $lines, array $names, array $offered, $step = 1)
{
    $parts = array();
    $sum = pg_tax_parts_units(pg_zone_taxes_rate($names));

    foreach ($names ? $lines : array() as $key => $line) {
        $tax = (int) $line['tax_total'];
        $rate = pg_tax_parts_units($line['tax_rate']);

        if (($tax === 0) || ((float) ($line['tax2_rate'] ?? 0) > 0)) {
            continue;
        }

        if (($rate === $sum) || ($rate === pg_tax_parts_units($offered[(int) $line['product_id']] ?? $offered[0] ?? 0))) {
            $parts[$key] = pg_tax_parts_split($tax, $names, $line['tax_rate'], $step);
        }
    }

    return $parts;
}

/**
 * Writes the parts of a typed document's lines, inside the transaction that
 * writes the lines. A purchase has none: its taxes are the supplier's, and no
 * zone of the shop says which they are.
 *
 * @param int    $invoice_id
 * @param string $direction   sales | purchase
 * @param int    $account_id
 * @param string $currency
 * @param array  $lines       line id => erp_manual_lines_build() line
 * @return bool  false when the query failed
 */
function erp_typed_tax_parts_save($invoice_id, $direction, $account_id, $currency, array $lines)
{
    $zones = (((string) $direction === 'sales') && pg_schema_has('erp_invoice_tax_parts')) ? pg_zone_taxes_by_zone() : array();
    $place = $zones ? erp_account_tax_place($account_id) : null;

    if ($place === null) {
        return true;
    }

    // The zone get_tax_rate_for_address() takes the rate of.
    $names = $zones[(int) (pg_zone_address_zone_ids('tax', $place[0], $place[1])[0] ?? 0)] ?? array();

    if (!$names) {
        return true;
    }

    $offered = array(0 => erp_account_zone_rate($account_id));

    foreach (erp_product_rate_rows(array_column($lines, 'product_id')) as $product_id => $row) {
        $offered[$product_id] = erp_product_line_rate($row, $account_id)['rate'];
    }

    return erp_document_tax_parts_save($invoice_id, erp_typed_tax_parts($lines, $names, $offered, pg_currency_minor_step((string) $currency)));
}

/**
 * Each name's share of the tax a returned line gives back: out of what its
 * parent line's names still hold after the returns before it, so that parts
 * given back one by one add up to the line, whatever was cancelled between.
 * Pure.
 *
 * @param array $parts    the parent line's parts
 * @param array $earlier  the parts of the same line's returns that stand
 * @param int   $tax      the returned line's tax
 * @param int   $step
 * @return array  parts; empty where the parent has none or the line gives back no tax
 */
function erp_return_line_taxes(array $parts, array $earlier, $tax, $step = 1)
{
    if (!$parts || ((int) $tax === 0)) {
        return array();
    }

    $left = erp_tax_parts_less($parts, $earlier);

    // More than is left by name: by what the line was charged.
    $enough = abs((int) $tax) <= array_sum(array_map('abs', array_column($left, 'amount')));

    return pg_tax_parts_share($enough ? $left : $parts, $tax, $step);
}

/**
 * Parts less others of the same position, none below nothing. Pure.
 *
 * @param array $parts
 * @param array $others  their 'position' is the place in $parts
 * @return array
 */
function erp_tax_parts_less(array $parts, array $others)
{
    $parts = array_values($parts);
    $taken = array();

    foreach ($others as $key => $other) {
        $position = (int) ($other['position'] ?? $key);
        $taken[$position] = ($taken[$position] ?? 0) + abs((int) $other['amount']);
    }

    foreach ($parts as $position => $part) {
        $amount = (int) $part['amount'];
        $parts[$position]['position'] = $position;
        $parts[$position]['amount'] = (($amount < 0) ? -1 : 1) * max(0, abs($amount) - ($taken[$position] ?? 0));
    }

    return $parts;
}

/**
 * The parts of documents, line by line in the order they print.
 *
 * @param int|int[] $invoice_ids
 * @return array  invoice id => line id => of ['name', 'rate' => string, 'amount' => int, 'position' => int]; the documents and lines with parts alone
 */
function erp_document_tax_parts($invoice_ids)
{
    $ids = array_filter(array_map('intval', (array) $invoice_ids));
    $parts = array();

    if (!$ids || !pg_schema_has('erp_invoice_tax_parts')) {
        return $parts;
    }

    foreach ((array) db_items("SELECT p.invoice_id, p.invoice_item_id, p.name, p.rate, p.amount, p.position
        FROM erp_invoice_tax_parts p
        LEFT JOIN erp_invoice_items l ON l.id = p.invoice_item_id
        WHERE p.invoice_id IN (" . implode(', ', $ids) . ")
        ORDER BY p.invoice_id, l.line_no, p.invoice_item_id, p.position, p.id") as $row) {
        $parts[(int) $row['invoice_id']][(int) $row['invoice_item_id']][] = array(
            'name'     => (string) $row['name'],
            'rate'     => (string) $row['rate'],
            'amount'   => (int) $row['amount'],
            'position' => (int) $row['position'],
        );
    }

    return $parts;
}

/**
 * Whether any document keeps the names of its taxes.
 *
 * @return bool
 */
function erp_document_taxes_named()
{
    return pg_schema_has('erp_invoice_tax_parts') && ((int) db_value("SELECT id FROM erp_invoice_tax_parts LIMIT 1") > 0);
}

/**
 * What the returns that stand gave back of a document's lines by name.
 *
 * @param int $invoice_id  the document the returns were made from
 * @return array  its line id => parts
 */
function erp_document_tax_parts_returned($invoice_id)
{
    $returned = array();

    if (!pg_schema_has('erp_invoice_tax_parts')) {
        return $returned;
    }

    foreach ((array) db_items("SELECT l.parent_line_id, p.position, p.amount
        FROM erp_invoices d
        INNER JOIN erp_invoice_items l ON l.invoice_id = d.id
        INNER JOIN erp_invoice_tax_parts p ON p.invoice_item_id = l.id
        WHERE d.parent_invoice_id = '" . (int) $invoice_id . "' AND d.doc_type = 'return' AND d.status <> 'cancelled'") as $row) {
        $returned[(int) $row['parent_line_id']][] = array('position' => (int) $row['position'], 'amount' => (int) $row['amount']);
    }

    return $returned;
}

/**
 * Writes the parts of a new document's lines, inside the transaction that
 * writes the document.
 *
 * @param int   $invoice_id
 * @param array $lines  line id => parts
 * @return bool  false when the query failed
 */
function erp_document_tax_parts_save($invoice_id, array $lines)
{
    $rows = array();

    foreach ($lines as $line_id => $parts) {
        foreach (array_values($parts) as $position => $part) {
            $rows[] = "('" . (int) $invoice_id . "', '" . (int) $line_id . "', '" . escape((string) $part['name']) . "', '"
                . escape((string) $part['rate']) . "', '" . (int) $part['amount'] . "', '" . $position . "')";
        }
    }

    if (!$rows || !pg_schema_has('erp_invoice_tax_parts')) {
        return true;
    }

    foreach (array_chunk($rows, 200) as $chunk) {
        if (erp_query("INSERT INTO erp_invoice_tax_parts (invoice_id, invoice_item_id, name, rate, amount, position) VALUES " . implode(', ', $chunk)) === false) {
            return false;
        }
    }

    return true;
}

/**
 * Removes a document's parts with its lines: a draft deleted, or saved again
 * with new lines. A cancelled document keeps them, as it keeps its lines.
 *
 * @param int $invoice_id
 * @return bool  false when the query failed
 */
function erp_document_tax_parts_delete($invoice_id)
{
    return !pg_schema_has('erp_invoice_tax_parts')
        || (erp_query("DELETE FROM erp_invoice_tax_parts WHERE invoice_id = '" . (int) $invoice_id . "'") !== false);
}

/**
 * A document's taxes by name and rate, in the order its lines first carry
 * them, the tax without a name last, as an order prints them
 * (pg_tax_lines_sum()). Parts that do not come to the document's tax are not printed: the
 * paper then has its one tax line. Pure.
 *
 * @param array $lines      line id => parts, one document of erp_document_tax_parts()
 * @param int   $tax_total  the document's tax
 * @return array  of ['name', 'rate' => string, 'amount' => int]
 */
function erp_document_taxes(array $lines, $tax_total)
{
    $taxes = array();

    foreach ($lines as $parts) {
        foreach ($parts as $part) {
            $key = $part['name'] . '/' . $part['rate'];
            $taxes[$key] = array('name' => $part['name'], 'rate' => $part['rate'], 'amount' => ($taxes[$key]['amount'] ?? 0) + (int) $part['amount']);
        }
    }

    if (array_sum(array_column($taxes, 'amount')) !== (int) $tax_total) {
        return array();
    }

    // A zone's tax at 0 % that took nothing says nothing.
    $taxes = array_filter($taxes, function ($tax) {
        return ($tax['amount'] !== 0) || ((float) $tax['rate'] > 0);
    });
    $bare = array_filter($taxes, function ($tax) {
        return (string) $tax['name'] === '';
    });

    return array_values(array_diff_key($taxes, $bare) + $bare);
}

/**
 * The rows of a document's totals that stand where its one tax row stood: a
 * row a name, and the whole tax under them when there are two or more.
 *
 * @param array $invoice  'id' and 'tax_total' of its row
 * @return array  of ['label' => string, 'amount' => int]; empty for a document without names
 */
function erp_document_tax_rows(array $invoice)
{
    $rows = array();

    foreach (erp_document_taxes(erp_document_tax_parts((int) $invoice['id'])[(int) $invoice['id']] ?? array(), (int) $invoice['tax_total']) as $tax) {
        $rows[] = array('label' => pg_tax_line_name($tax), 'amount' => $tax['amount']);
    }

    if (count($rows) > 1) {
        $rows[] = array('label' => erp_tax_label('tax'), 'amount' => (int) $invoice['tax_total']);
    }

    return $rows;
}

/**
 * Whether an invoice being issued is one of a shop that charges no tax at
 * all: Tax is off and no line has a tax, a rate or a reason to be without
 * one. A line at 0 % of a shop that charges VAT, exempt goods and a reverse
 * charge are sales under VAT and their papers say so. Never where Turkish
 * documents are written: theirs state VAT on every line. Pure.
 *
 * @param bool   $tax_on  pg_tax_switched_on()
 * @param bool   $turkish erp_turkish_features()
 * @param array  $lines   tax_rate, tax_total, tax2_rate, vat_exemption_code; tax_reason of an order's line
 * @param string $note    the note that says why no tax was charged, '' for none
 * @return bool
 */
function erp_no_tax_charged_at_issue($tax_on, $turkish, array $lines, $note = '')
{
    if ($tax_on || $turkish || !$lines || (trim((string) $note) !== '')) {
        return false;
    }

    foreach ($lines as $line) {
        if (((float) ($line['tax_rate'] ?? 0) != 0) || ((int) ($line['tax_total'] ?? 0) !== 0) || ((float) ($line['tax2_rate'] ?? 0) != 0)
            || (trim((string) ($line['vat_exemption_code'] ?? '')) !== '') || (trim((string) ($line['tax_reason'] ?? '')) !== '')) {
            return false;
        }
    }

    return true;
}

/**
 * Whether an invoice was issued by a shop that charged no tax. The row
 * answers, never today's setting: one without the mark keeps its tax rows.
 *
 * @param array $invoice an erp_invoices row
 * @return bool
 */
function erp_no_tax_charged(array $invoice)
{
    return (int) ($invoice['no_tax_charged'] ?? 0) === 1;
}

/**
 * The SET pair that stores the mark, or '' before the upgrade.
 *
 * @param bool $charged_none
 * @return string  SQL ending in a comma, or ''
 */
function erp_no_tax_charged_sql($charged_none)
{
    return pg_schema_has('erp_invoices', 'no_tax_charged') ? "
            no_tax_charged = '" . ($charged_none ? 1 : 0) . "'," : '';
}

/**
 * A document's data with nothing in it that names a tax or a rate, for an
 * invoice of a shop that charged none. The built-in template leaves the
 * columns out (invoice.no_tax_charged); one a shop saved knows no such mark,
 * so what its tax columns and row print is empty: they keep their places and
 * a block shown for a tax is not shown. Pure but for lang().
 *
 * @param array $data erp_invoice_document_data()
 * @return array
 */
function erp_document_data_without_tax(array $data)
{
    $data['invoice']['no_tax_charged'] = true;

    foreach ($data['lines'] as $index => $line) {
        $data['lines'][$index] = array('tax_rate' => '', 'tax' => '') + $line;
    }

    if (!empty($data['on_behalf'])) {
        $data['on_behalf']['tax'] = '';
    }

    // has_one_tax is what a template asks before its row of the whole tax.
    $data['totals'] = array('taxes' => array(), 'has_one_tax' => true, 'tax_total' => '') + $data['totals'];
    // Nothing between the two sums: one of them is enough.
    $data['totals']['is_subtotal_total'] = (($data['totals']['subtotal'] ?? '') === ($data['totals']['grand_total'] ?? ''));
    $data['label'] = array('taxable_amount' => lang('Amount'), 'vat' => '', 'vat_amount' => '', 'vat_total' => '') + $data['label'];

    return $data;
}

/**
 * Parts as the API answers them, as an order's (api_order_tax_lines_present()):
 * name is null for the tax of a zone without names.
 *
 * @param array $parts
 * @return array  of ['name' => string|null, 'rate' => float, 'amount' => int]
 */
function erp_document_taxes_api(array $parts)
{
    return array_map(function ($part) {
        return array('name' => ((string) $part['name'] !== '') ? (string) $part['name'] : null, 'rate' => (float) $part['rate'], 'amount' => api_money($part['amount']));
    }, array_values($parts));
}
