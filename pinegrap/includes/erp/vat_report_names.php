<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the sales side of the tax report by the name of the tax: GST and QST,
 * CGST and SGST, sales returns taken off. The names are those each invoice
 * keeps (includes/erp/document_taxes.php), never the tax zones' of today.
 *
 * Each line's tax is the figure the table by rate adds up, second tax
 * included, shared among the line's names, so both tables come to the same
 * tax. A line without names adds to one row without a name. The taxable
 * amount is that of the lines that carried tax: a line at 0 and one paid on
 * the customer's behalf are in the table by rate alone.
 *
 * Loaded by erp_vat_report(), not with the ERP's bootstrap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Adds a part of the period's documents to the figures by name. Does nothing
 * on a site where no document keeps the names of its taxes.
 *
 * @param array $rows       figures by name, changed in place; start with an empty array
 * @param array $documents  erp_accountant_documents()
 * @param array $lines      erp_accountant_lines() of them
 * @return void
 */
function erp_vat_names_add(array &$rows, array $documents, array $lines)
{
    $documents = array_filter($documents, function ($document) {
        return ((string) $document['direction'] !== 'purchase') && ((string) $document['status'] !== 'cancelled');
    });

    if (!$documents) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    if (!erp_document_taxes_named()) {
        return;
    }

    foreach (array_chunk($documents, 1000) as $chunk) {
        $others = array();

        // The invoice a return completed and its other returns may lie
        // outside the period.
        foreach ($chunk as $document) {
            foreach ($document['return_rest']['totals'] ?? array() as $id => $totals) {
                $others[(int) $id] = array('id' => (int) $id) + $totals + $document;
            }
        }

        $parts = erp_document_tax_parts(array_merge(array_column($chunk, 'id'), array_keys($others)));
        erp_vat_names_add_documents($rows, $chunk, $lines, $parts, $others, $others ? erp_accountant_lines($others) : array());
    }
}

/**
 * Adds sales documents to the figures by name, returns taken off. Pure.
 *
 * @param array $rows         figures by name, changed in place
 * @param array $documents    erp_accountant_documents() rows, none cancelled
 * @param array $lines        id => erp_accountant_lines() rows
 * @param array $parts        id => line id => parts, of $documents and of $others
 * @param array $others       id => row, the documents the returns' rests name
 * @param array $other_lines  id => lines of $others
 * @return void
 */
function erp_vat_names_add_documents(array &$rows, array $documents, array $lines, array $parts, array $others = array(), array $other_lines = array())
{
    foreach ($documents as $document) {
        $id = (int) $document['id'];
        $figures = erp_vat_names_document($document, $lines[$id] ?? array(), $parts[$id] ?? array());

        if (!empty($document['return_rest'])) {
            $figures = erp_vat_names_with_rest($figures, $document['return_rest'], $others, $other_lines, $parts);
        }

        erp_vat_names_sum($rows, $figures, ((string) $document['doc_type'] === 'return') ? -1 : 1);
    }
}

/**
 * One document's taxable amount and tax under each name, in the base
 * currency. Pure.
 *
 * @param array $document  erp_accountant_documents() row
 * @param array $lines     its erp_accountant_lines() rows
 * @param array $parts     line id => parts, erp_document_tax_parts() of the document
 * @return array  name and rate => ['name' => string, 'rate' => string, 'net' => int, 'tax_amount' => int]; '' is the tax without a name
 */
function erp_vat_names_document($document, array $lines, array $parts)
{
    $lines = array_values($lines);
    $net = function ($line) {
        return (int) $line['line_total'] - (int) $line['discount_amount'];
    };

    if (erp_document_in_base($document)) {
        // Nothing to convert: most documents of a year.
        $nets = array_map($net, $lines);
        $taxes = array_map('intval', array_column($lines, 'tax_total'));
        $taxes2 = array();
    } else {
        $nets = erp_vat_line_bases($document, $lines, $net);
        $taxes = erp_vat_line_bases($document, $lines, function ($line) {
            return (int) $line['tax_total'] - (int) $line['tax2_amount'];
        }, 'vat');
        $taxes2 = erp_vat_line_bases($document, $lines, function ($line) {
            return (int) $line['tax2_amount'];
        }, 'tax2');
    }

    $rows = array();

    foreach ($lines as $index => $line) {
        $tax = $taxes[$index] + ($taxes2[$index] ?? 0);

        if (((int) $line['tax_total'] === 0) && ($tax === 0)) {
            continue;
        }

        $of_line = $parts[(int) $line['id']] ?? array();

        // Names that do not come to the line's tax are not printed on its
        // papers either (erp_document_taxes()).
        if (!$of_line || (array_sum(array_column($of_line, 'amount')) !== (int) $line['tax_total'])) {
            $of_line = array(array('name' => '', 'rate' => '', 'amount' => $tax));
        } elseif ($tax !== (int) $line['tax_total']) {
            $of_line = pg_tax_parts_share($of_line, $tax, erp_home_unit());
        }

        $figures = array();

        foreach ($of_line as $part) {
            $key = erp_vat_names_key($part);
            $figures[$key] = array(
                'name' => (string) $part['name'],
                'rate' => ((string) $part['name'] === '') ? '' : sprintf('%.3F', (float) $part['rate']),
                'net' => $nets[$index],
                'tax_amount' => ($figures[$key]['tax_amount'] ?? 0) + (int) $part['amount'],
            );
        }

        erp_vat_names_sum($rows, $figures);
    }

    return $rows;
}

/**
 * The key a part's figures stand under: its name and rate, one key for all
 * tax without a name. Pure.
 *
 * @param array $part
 * @return string
 */
function erp_vat_names_key(array $part)
{
    return ((string) $part['name'] === '') ? '' : ($part['name'] . '/' . sprintf('%.3F', (float) $part['rate']));
}

/**
 * Adds figures by name to others, or takes them off. Pure.
 *
 * @param array $rows     changed in place
 * @param array $figures  erp_vat_names_document()
 * @param int   $sign     1 or -1
 * @return void
 */
function erp_vat_names_sum(array &$rows, array $figures, $sign = 1)
{
    foreach ($figures as $key => $row) {
        if (!isset($rows[$key])) {
            $rows[$key] = array('net' => 0, 'tax_amount' => 0) + $row;
        }

        $rows[$key]['net'] += $sign * $row['net'];
        $rows[$key]['tax_amount'] += $sign * $row['tax_amount'];
    }
}

/**
 * The figures of a return that completed a foreign invoice, with the rounding
 * rest the table by rate gives it (erp_vat_return_rest()) under the names it
 * belongs to: what the returns left of the invoice under each name. Pure.
 *
 * @param array $figures    erp_vat_names_document() of the return
 * @param array $rest       the return's 'return_rest'
 * @param array $documents  id => row, the documents the rest names
 * @param array $lines      id => erp_accountant_lines() rows
 * @param array $parts      id => line id => parts
 * @return array  $figures; its tax grows by exactly the tax of the rest
 */
function erp_vat_names_with_rest(array $figures, array $rest, array $documents, array $lines, array $parts)
{
    $left = array();
    $own = array();

    foreach (array_values($rest['documents']) as $index => $id) {
        $document = $documents[$id];
        unset($document['return_rest']);
        $sign = ($index === 0) ? 1 : -1;
        erp_vat_names_sum($left, erp_vat_names_document($document, $lines[$id] ?? array(), $parts[$id] ?? array()), $sign);
        $document = array('currency' => erp_base_currency(), 'exchange_rate' => 1) + $document;
        erp_vat_names_sum($own, erp_vat_names_document($document, $lines[$id] ?? array(), $parts[$id] ?? array()), $sign);
    }

    // Under a name the returns did not give back whole, what is left is not
    // rounding.
    foreach ($left as $key => $row) {
        $left[$key]['net'] = ($own[$key]['net'] === 0) ? $row['net'] : 0;
        $left[$key]['tax_amount'] = ($own[$key]['tax_amount'] === 0) ? $row['tax_amount'] : 0;
    }

    $missing = array_sum(array_column($rest['vat'], 'tax_amount')) - array_sum(array_column($left, 'tax_amount'));

    if ($missing !== 0) {
        $key = (string) (array_keys($figures)[0] ?? '');
        $first = $figures[$key] ?? array('name' => '', 'rate' => '');
        erp_vat_names_sum($left, array($key => array('net' => 0, 'tax_amount' => $missing) + $first));
    }

    erp_vat_names_sum($figures, $left);

    return $figures;
}

/**
 * The figures by name in reading order: the names, the lower rate of a name
 * first, the tax without a name last. Pure.
 *
 * @param array $rows  erp_vat_names_add()
 * @return array  of ['name' => string, 'rate' => float|null, 'net' => int, 'tax_amount' => int]; empty when no tax of the period has a name
 */
function erp_vat_names_rows(array $rows)
{
    $bare = $rows[''] ?? null;
    unset($rows['']);

    if (!$rows) {
        return array();
    }

    usort($rows, function ($a, $b) {
        return (strcasecmp($a['name'], $b['name']) ?: strcmp($a['name'], $b['name'])) ?: ((float) $a['rate'] <=> (float) $b['rate']);
    });

    if (($bare !== null) && (($bare['net'] !== 0) || ($bare['tax_amount'] !== 0))) {
        $rows[] = $bare;
    }

    return array_map(function ($row) {
        return array('name' => $row['name'], 'rate' => ($row['name'] === '') ? null : (float) $row['rate'], 'net' => $row['net'], 'tax_amount' => $row['tax_amount']);
    }, $rows);
}

/**
 * What a row calls its tax.
 *
 * @param array $row  erp_vat_names_rows()
 * @return string  plain text
 */
function erp_vat_names_label(array $row)
{
    return ($row['name'] === '') ? lang('Taxes without a name') : $row['name'];
}

/**
 * The table by name of the report's screen.
 *
 * @param array    $rows   erp_vat_report()['names']
 * @param callable $money  minor units => HTML
 * @return string  HTML; empty when no tax of the period has a name
 */
function erp_vat_names_section(array $rows, $money)
{
    if (!$rows) {
        return '';
    }

    $output = '';

    foreach ($rows as $row) {
        $output .= '
            <tr>
                <td class="text-wrap text-break">' . h(erp_vat_names_label($row)) . '</td>
                <td class="text-end">' . (($row['rate'] === null) ? '' : h(erp_percent_text($row['rate']))) . '</td>
                <td class="text-end">' . $money($row['net']) . '</td>
                <td class="text-end fw-semibold">' . $money($row['tax_amount']) . '</td>
            </tr>';
    }

    return '
        <section class="pg-card pg-report-frame">
            <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . lang('By tax name') . '</h3></div>
            <div class="pg-report-frame-body">
                <table class="pg-report-table" id="erp_vat_names">
                    <thead>
                        <tr>
                            <th>' . lang('Tax name') . '</th>
                            <th class="text-end">' . lang('Rate') . '</th>
                            <th class="text-end">' . lang('Taxable Amount') . '</th>
                            <th class="text-end">' . lang('Tax amount') . '</th>
                        </tr>
                    </thead>
                    <tbody>' . $output . '
                        <tr class="pg-report-total">
                            <td>' . lang('Total') . '</td>
                            <td></td>
                            <td></td>
                            <td class="text-end">' . $money(array_sum(array_column($rows, 'tax_amount'))) . '</td>
                        </tr>
                    </tbody>
                </table>
                <p class="small fg-secondary m-5">' . lang('Sales invoices less sales returns. An amount taxed under two names stands in both rows.') . '</p>
            </div>
        </section>';
}

/**
 * The same rows as a sheet of the report's workbook.
 *
 * @param array    $rows   erp_vat_report()['names']
 * @param callable $money  label, width => a money column
 * @return array  a sheet for erp_accountant_write_workbook()
 */
function erp_vat_names_sheet(array $rows, $money)
{
    return array('title' => lang('By tax name'), 'columns' => array(
        array('label' => lang('Tax name'), 'type' => 'text', 'width' => 26),
        array('label' => lang('Rate (%)'), 'type' => 'number', 'width' => 9),
        $money(lang('Taxable Amount'), 18),
        $money(lang('Tax amount'), 16),
    ), 'rows' => array_map(function ($row) {
        return array(erp_vat_names_label($row), ($row['rate'] === null) ? '' : $row['rate'], $row['net'], $row['tax_amount']);
    }, $rows));
}

/**
 * The same rows as the API answers them.
 *
 * @param array $rows  erp_vat_report()['names']
 * @return array  name and rate are null for the tax without a name
 */
function erp_vat_names_api(array $rows)
{
    return array_map(function ($row) {
        return array(
            'name' => ($row['name'] === '') ? null : $row['name'],
            'rate' => $row['rate'],
            'net' => api_money($row['net']),
            'tax_amount' => api_money($row['tax_amount']),
        );
    }, $rows);
}
