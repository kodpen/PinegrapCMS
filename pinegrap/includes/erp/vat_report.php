<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the tax report of a period: the tax the sales carried less what the
 * sales returns took back (calculated), the tax of the purchases less what
 * went back to suppliers and the tax on expenses that is taken back
 * (deductible), by kind of document and rate, with the second tax and the
 * VAT withholding apart.
 *
 * The accountant's pack (includes/erp/accountant.php) builds its VAT sheet
 * from the same helpers, so the screen, its workbook and the pack give the
 * same figures. Everything is in the base currency; cancelled documents and
 * drafts count for nothing; an expense whose tax is not taken back is a cost
 * and stays out of the deductible tax.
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
 * An empty collection of tax figures for erp_vat_add_document() and
 * erp_vat_add_expense().
 *
 * @return array ['vat' => array, 'withholding' => array, 'on_behalf' => array], the last the
 *               lines and expenses paid on the customer's behalf, whose tax is not deductible
 */
function erp_vat_bucket()
{
    return array('vat' => array(), 'withholding' => array(), 'on_behalf' => array());
}

/**
 * Adds one issued document's lines to the tax figures: the tax by rate, the
 * second tax by rate and the withholding by code and rate, in the base
 * currency. A cancelled document is not to be added. The return that
 * completes an invoice also adds the rounding rest it carries
 * ('return_rest', erp_vat_return_rest()).
 *
 * The tax of a purchase line paid on the customer's behalf is the
 * customer's: it is kept apart from the tax by rate. What was withheld from
 * the supplier on it stays, as the store declares that itself. Such a sales
 * line carries no tax and is no sale at 0 %, so it is kept apart as well; one
 * that was charged tax all the same stays, as that tax is declared.
 *
 * @param array  $bucket    erp_vat_bucket(), changed in place
 * @param string $key       sales | sales_return | purchase | purchase_return
 * @param array  $document  erp_accountant_documents() row (id, direction, currency, exchange_rate, return_rest)
 * @param array  $lines     erp_accountant_lines() rows of the document
 * @return array ['vat' => int, 'tax2' => int], the tax kept apart, in the base currency
 */
function erp_vat_add_document(&$bucket, $key, $document, $lines)
{
    $id = (int) $document['id'];
    $lines = array_values($lines);
    $bases = erp_vat_document_line_bases($document, $lines);
    $nets = $bases['net'];
    $taxes = $bases['vat'];
    $taxes2 = $bases['tax2'];
    $withheld = $bases['withholding'];
    $purchase = ((string) ($document['direction'] ?? '') === 'purchase');
    $paid_on = array('vat' => 0, 'tax2' => 0);

    foreach ($lines as $index => $line) {
        $part = (!empty($line['on_behalf']) && ($purchase || ((int) $line['tax_total'] === 0))) ? 'on_behalf' : 'vat';
        $net = $nets[$index];
        $tax = $taxes[$index];
        $rate = number_format((float) $line['tax_rate'], 3, '.', '');
        $vat_key = $key . '|vat|' . $rate;

        if ($part === 'on_behalf') {
            $paid_on['vat'] += $tax;
            $paid_on['tax2'] += $taxes2[$index];
        }

        if (!isset($bucket[$part][$vat_key])) {
            $bucket[$part][$vat_key] = array('key' => $key, 'tax' => 'vat', 'rate' => (float) $line['tax_rate'], 'net' => 0, 'tax_amount' => 0, 'documents' => array());
        }

        $bucket[$part][$vat_key]['net'] += $net;
        $bucket[$part][$vat_key]['tax_amount'] += $tax;
        $bucket[$part][$vat_key]['documents'][$id] = true;

        if ((float) $line['tax2_rate'] > 0) {
            $rate2 = number_format((float) $line['tax2_rate'], 3, '.', '');
            $tax2_key = $key . '|tax2|' . $rate2;

            if (!isset($bucket[$part][$tax2_key])) {
                $bucket[$part][$tax2_key] = array('key' => $key, 'tax' => 'tax2', 'rate' => (float) $line['tax2_rate'], 'net' => 0, 'tax_amount' => 0, 'documents' => array());
            }

            $bucket[$part][$tax2_key]['net'] += $net;
            $bucket[$part][$tax2_key]['tax_amount'] += $taxes2[$index];
            $bucket[$part][$tax2_key]['documents'][$id] = true;
        }

        if ((trim((string) $line['withholding_code']) !== '') && ((int) $line['withholding_amount'] !== 0)) {
            $w_key = $key . '|' . $line['withholding_code'] . '|' . number_format((float) $line['withholding_rate'], 3, '.', '');

            if (!isset($bucket['withholding'][$w_key])) {
                $bucket['withholding'][$w_key] = array('key' => $key, 'code' => (string) $line['withholding_code'], 'rate' => (float) $line['withholding_rate'], 'amount' => 0, 'net' => 0, 'tax_amount' => 0, 'documents' => array());
            }

            $bucket['withholding'][$w_key]['amount'] += $withheld[$index];
            $bucket['withholding'][$w_key]['net'] += $net;
            $bucket['withholding'][$w_key]['tax_amount'] += $tax;
            $bucket['withholding'][$w_key]['documents'][$id] = true;
        }
    }

    // A rate an earlier return gave back whole has no line here, yet its rest
    // belongs to this document: the row is then opened by the rest.
    foreach (array('vat', 'withholding', 'on_behalf') as $part) {
        foreach ($document['return_rest'][$part] ?? array() as $rest_key => $rest) {
            $row_key = $key . '|' . $rest_key;

            if (!isset($bucket[$part][$row_key])) {
                $bucket[$part][$row_key] = array('key' => $key, 'net' => 0, 'tax_amount' => 0, 'documents' => array()) + $rest;
                if ($part === 'withholding') {
                    $bucket[$part][$row_key]['amount'] = 0;
                }
            }

            foreach (erp_vat_figure_names($part) as $name) {
                $bucket[$part][$row_key][$name] += $rest[$name];
            }
            $bucket[$part][$row_key]['documents'][$id] = true;

            if ($part === 'on_behalf') {
                $paid_on[($rest['tax'] === 'tax2') ? 'tax2' : 'vat'] += $rest['tax_amount'];
            }
        }
    }

    return $paid_on;
}

/**
 * The figures a row of erp_vat_bucket() adds up.
 *
 * @param string $part  vat | withholding | on_behalf
 * @return array
 */
function erp_vat_figure_names($part)
{
    return ($part === 'withholding') ? array('net', 'tax_amount', 'amount') : array('net', 'tax_amount');
}

/**
 * What the returns of an invoice leave of it, row by row of erp_vat_bucket()
 * and in the documents' own figures. Zero rows are kept. Pure.
 *
 * @param array $invoice  erp_invoices row
 * @param array $returns  The returns to take off
 * @param array $lines    document id => erp_accountant_lines() rows
 * @param bool  $in_base  In the base currency; otherwise as the documents say
 * @return array ['vat' => rows, 'withholding' => rows, 'on_behalf' => rows, 'figures' => net_base, vat_base, tax2_base, withholding_base]
 */
function erp_vat_left_of_invoice($invoice, $returns, $lines, $in_base)
{
    $left = erp_vat_bucket() + array('figures' => array('net_base' => 0, 'vat_base' => 0, 'tax2_base' => 0, 'withholding_base' => 0));

    foreach (array_merge(array($invoice), array_values($returns)) as $index => $document) {
        $sign = ($index === 0) ? 1 : -1;
        $document_lines = $lines[(int) $document['id']] ?? array();
        // Its own conversion alone, whatever it was given before.
        unset($document['return_rest']);

        if (!$in_base) {
            $document['currency'] = erp_base_currency();
            $document['exchange_rate'] = 1;
        }

        $bucket = erp_vat_bucket();
        erp_vat_add_document($bucket, '', $document, $document_lines);
        $figures = erp_accountant_document_figures($document, $document_lines);

        foreach ($left['figures'] as $name => $amount) {
            $left['figures'][$name] = $amount + $sign * (int) $figures[$name];
        }

        foreach (array('vat', 'withholding', 'on_behalf') as $part) {
            foreach ($bucket[$part] as $row_key => $row) {
                $row_key = substr($row_key, 1);
                $names = erp_vat_figure_names($part);

                if (!isset($left[$part][$row_key])) {
                    unset($row['key'], $row['documents']);
                    $left[$part][$row_key] = array_merge($row, array_fill_keys($names, 0));
                }
                foreach ($names as $name) {
                    $left[$part][$row_key][$name] += $sign * (int) $bucket[$part]['|' . $row_key][$name];
                }
            }
        }
    }

    return $left;
}

/**
 * The net, tax and second tax of a document's lines in its own currency. Pure.
 *
 * @param array $lines  erp_accountant_lines() rows
 * @return array  net, vat, tax2
 */
function erp_vat_own_sums($lines)
{
    $sums = array('net' => 0, 'vat' => 0, 'tax2' => 0);

    foreach ($lines as $line) {
        $sums['net'] += (int) $line['line_total'] - (int) $line['discount_amount'];
        $sums['vat'] += (int) $line['tax_total'] - (int) $line['tax2_amount'];
        $sums['tax2'] += (int) $line['tax2_amount'];
    }

    return $sums;
}

/**
 * The rounding rest of a foreign invoice given back in parts, and the return
 * that takes it: the one after which nothing is left of the invoice in its
 * own currency. Each return's net and tax are converted on their own and
 * drift from the invoice's; with the rest they cancel it to the kurus at
 * every rate, as the returns' totals do (erp_return_grand_total_base()).
 *
 * The returns are read in the order they were written, so a return written
 * later never moves the figures of an earlier one. Nothing is given for the
 * base currency, or when a return has another rate than its invoice: that
 * difference is not rounding. Pure.
 *
 * @param array $invoice  erp_invoices row (id, direction, currency, exchange_rate, withholding_total, grand_total)
 * @param array $returns  Its returns, cancelled ones left out, in the order of their ids
 * @param array $lines    document id => erp_accountant_lines() rows
 * @return array  Empty, or ['id' => the return, 'documents' => the ids the rest was worked out from
 *                (the invoice, then its returns up to this one), 'totals' => those documents'
 *                grand_total, grand_total_base and withholding_total by id, 'vat' => rows, 'withholding' => rows, 'on_behalf' => rows,
 *                'figures' => net_base, vat_base, tax2_base, withholding_base], the figures to add to its own
 */
function erp_vat_return_rest($invoice, $returns, $lines)
{
    if (erp_document_in_base($invoice)) {
        return array();
    }

    $same = function ($figures) {
        return count(array_filter($figures)) === 0;
    };
    $taken = array();
    $open = erp_vat_own_sums($lines[(int) $invoice['id']] ?? array());

    foreach ($returns as $return) {
        if ((strtoupper(trim((string) $return['currency'])) !== strtoupper(trim((string) $invoice['currency'])))
            || !erp_rate_same($return['exchange_rate'], $invoice['exchange_rate'])) {
            return array();
        }

        $taken[] = $return;

        foreach (erp_vat_own_sums($lines[(int) $return['id']] ?? array()) as $name => $amount) {
            $open[$name] -= $amount;
        }

        // Most returns leave a part of the invoice: its own sums say so
        // before the rows are worked out.
        if (array_filter($open)) {
            continue;
        }

        $left = erp_vat_left_of_invoice($invoice, $taken, $lines, false);
        $whole = ($left['figures']['net_base'] === 0) && ($left['figures']['vat_base'] === 0) && ($left['figures']['tax2_base'] === 0);

        foreach (array_merge(array_values($left['vat']), array_values($left['on_behalf'])) as $row) {
            $whole = $whole && ($row['net'] === 0) && ($row['tax_amount'] === 0);
        }

        if (!$whole) {
            continue;
        }

        $rest = erp_vat_left_of_invoice($invoice, $taken, $lines, true);

        // A piece too small to withhold anything has no withholding row, so
        // such a row can stay open where the invoice itself is closed: what
        // is left there is not rounding either.
        if ($left['figures']['withholding_base'] !== 0) {
            $rest['figures']['withholding_base'] = 0;
        }

        foreach (array('vat', 'withholding', 'on_behalf') as $part) {
            foreach ($rest[$part] as $row_key => $row) {
                $names = array_flip(erp_vat_figure_names($part));

                if ($same(array_intersect_key($row, $names)) || !$same(array_intersect_key($left[$part][$row_key], $names))) {
                    unset($rest[$part][$row_key]);
                }
            }
        }

        return array(
            'id' => (int) $return['id'],
            'documents' => array_map('intval', array_merge(array($invoice['id']), array_column($taken, 'id'))),
            'totals' => array_column(array_map(function ($row) {
                return array('id' => (int) $row['id'], 'totals' => array_intersect_key($row, array('grand_total' => 0, 'grand_total_base' => 0, 'withholding_total' => 0)));
            }, array_merge(array($invoice), $taken)), 'totals', 'id'),
        ) + $rest;
    }

    return array();
}

/**
 * The period's documents with the rounding rest ('return_rest') on each
 * return that completed a foreign invoice. The invoice and its other returns
 * may lie outside the period, so they are read here.
 *
 * @param array $documents  erp_invoices rows
 * @return array  The same rows
 */
function erp_vat_with_return_rests($documents)
{
    $parents = array();

    foreach ($documents as $document) {
        if (((string) $document['doc_type'] === 'return') && ((string) $document['status'] !== 'cancelled')
            && ((int) $document['parent_invoice_id'] > 0) && !erp_document_in_base($document)) {
            $parents[(int) $document['parent_invoice_id']] = (int) $document['parent_invoice_id'];
        }
    }

    $rests = array();

    foreach (array_chunk(array_values($parents), 500) as $chunk) {
        $columns = 'id, direction, parent_invoice_id, currency, exchange_rate, withholding_total, grand_total, grand_total_base';
        $invoices = (array) db_items("SELECT " . $columns . " FROM erp_invoices WHERE id IN (" . implode(',', $chunk) . ")");
        $returns = (array) db_items("SELECT " . $columns . " FROM erp_invoices
            WHERE parent_invoice_id IN (" . implode(',', $chunk) . ")
              AND doc_type = 'return' AND status NOT IN ('draft', 'cancelled')
            ORDER BY id ASC");
        $lines = erp_accountant_lines(array_merge($invoices, $returns));
        $by_parent = array();

        foreach ($returns as $return) {
            $by_parent[(int) $return['parent_invoice_id']][] = $return;
        }

        foreach ($invoices as $invoice) {
            $rest = erp_vat_return_rest($invoice, $by_parent[(int) $invoice['id']] ?? array(), $lines);

            if (!empty($rest)) {
                $rests[$rest['id']] = $rest;
            }
        }
    }

    foreach ($documents as $index => $document) {
        if (isset($rests[(int) $document['id']])) {
            $documents[$index]['return_rest'] = $rests[(int) $document['id']];
        }
    }

    return $documents;
}

/**
 * One figure of each line of a document in the base currency, rounded so
 * that together they make the document's own figure (the one the summary
 * and the documents table print): each line rounded on its own drifted from
 * it by up to half a kurus a line, and the By rate table no longer added up
 * to the summary. The difference goes to the last line that carries the
 * figure. Where the base currency has no decimals the lines of a rate make
 * that rate's figure (erp_home_figures()).
 *
 * @param array    $document  erp_invoices row (currency, exchange_rate, grand_total, grand_total_base)
 * @param array    $lines     Lines, keyed 0..n-1
 * @param callable $figure    line => kurus in the document's currency
 * @param string   $name      the figure's name: net | vat | tax2 | withholding
 * @return array  index => base kurus
 */
function erp_vat_line_bases($document, $lines, $figure, $name = 'net')
{
    $home = erp_home_figures($document, $lines);

    if ($home !== null) {
        return $home['lines'][$name];
    }

    return erp_vat_amounts_in_base($document, array_map($figure, $lines));
}

/**
 * The four figures of each line of a document in the base currency, as
 * erp_vat_line_bases() gives them one by one. A document in the base
 * currency, most of a year, has nothing to convert. Pure.
 *
 * @param array $document  erp_invoices row
 * @param array $lines     Lines, keyed 0..n-1
 * @return array  net, vat, tax2, withholding => (index => base kurus)
 */
function erp_vat_document_line_bases($document, $lines)
{
    $home = erp_home_figures($document, $lines);

    if ($home !== null) {
        return $home['lines'];
    }

    $own = array('net' => array(), 'vat' => array(), 'tax2' => array(), 'withholding' => array());

    foreach ($lines as $index => $line) {
        $own['net'][$index] = (int) $line['line_total'] - (int) $line['discount_amount'];
        $own['vat'][$index] = (int) $line['tax_total'] - (int) $line['tax2_amount'];
        $own['tax2'][$index] = (int) $line['tax2_amount'];
        $own['withholding'][$index] = (int) $line['withholding_amount'];
    }

    if (erp_document_in_base($document)) {
        return $own;
    }

    foreach ($own as $name => $amounts) {
        $own[$name] = erp_vat_amounts_in_base($document, $amounts);
    }

    return $own;
}

/**
 * Amounts of a document converted one by one, the last that is not zero
 * taking what they miss of their converted sum. Pure.
 *
 * @param array $document  erp_invoices row
 * @param array $amounts   index => kurus in the document's currency
 * @return array  index => base kurus
 */
function erp_vat_amounts_in_base($document, $amounts)
{
    $bases = array();
    $sum = 0;
    $last = null;

    foreach ($amounts as $index => $amount) {
        $amount = (int) $amount;
        $sum += $amount;
        $bases[$index] = erp_accountant_base($amount, $document);

        if ($amount !== 0) {
            $last = $index;
        }
    }

    if ($last !== null) {
        $bases[$last] += erp_accountant_base($sum, $document) - array_sum($bases);
    }

    return $bases;
}

/**
 * Adds an expense's tax to the deductible tax when it is taken back. One that
 * is all tax, paid at customs, goes on a line of its own beside the rate's
 * expenses ('import'): most returns ask for it in a box of its own. One paid
 * on the customer's behalf is kept apart with such purchase lines.
 *
 * @param array $bucket   erp_vat_bucket(), changed in place
 * @param array $expense  erp_expenses row (id, status, tax_deductible, on_behalf,
 *                        tax_rate, net_amount, tax_amount, net_base, tax_base)
 * @return int  The tax added, in the base currency (0 when none)
 */
function erp_vat_add_expense(&$bucket, $expense)
{
    $part = empty($expense['on_behalf']) ? 'vat' : 'on_behalf';

    if (((string) $expense['status'] === 'cancelled')
        || (($part === 'vat') && (((int) $expense['tax_deductible'] !== 1) || ((int) $expense['tax_base'] === 0)))) {
        return 0;
    }

    $rate = number_format((float) $expense['tax_rate'], 3, '.', '');
    $import = erp_expense_tax_only($expense);
    $vat_key = 'expense|' . ($import ? 'import' : 'vat') . '|' . $rate;

    if (!isset($bucket[$part][$vat_key])) {
        $bucket[$part][$vat_key] = array('key' => 'expense', 'tax' => 'vat', 'rate' => (float) $expense['tax_rate'], 'net' => 0, 'tax_amount' => 0, 'documents' => array(), 'import' => $import);
    }

    $bucket[$part][$vat_key]['net'] += (int) $expense['net_base'];
    $bucket[$part][$vat_key]['tax_amount'] += (int) $expense['tax_base'];
    $bucket[$part][$vat_key]['documents']['e' . (int) $expense['id']] = true;

    return ($part === 'vat') ? (int) $expense['tax_base'] : 0;
}

/**
 * The tax by rate in reading order: sales, sales returns, purchases, returns
 * to suppliers, expenses; within each the tax before the second tax, the
 * lower rate first, and the tax paid at import after its rate's expenses.
 *
 * @param array $vat  erp_vat_bucket()['vat'] or ['on_behalf']
 * @return array
 */
function erp_vat_sorted($vat)
{
    ksort($vat);
    $order = array_flip(array('sales', 'sales_return', 'purchase', 'purchase_return', 'expense'));

    uasort($vat, function ($a, $b) use ($order) {
        if ($order[$a['key']] !== $order[$b['key']]) {
            return $order[$a['key']] - $order[$b['key']];
        }
        if ($a['tax'] !== $b['tax']) {
            return strcmp($a['tax'], $b['tax']);
        }
        if ((float) $a['rate'] !== (float) $b['rate']) {
            return ($a['rate'] < $b['rate']) ? -1 : 1;
        }
        return (int) !empty($a['import']) - (int) !empty($b['import']);
    });

    return $vat;
}

/**
 * The tax a line of erp_vat_sorted() is about: the store's tax, that tax paid
 * at import, or the second tax.
 *
 * @param array $item
 * @return string
 */
function erp_vat_tax_name($item)
{
    if ($item['tax'] === 'tax2') {
        return erp_vat_tax2_label();
    }

    return empty($item['import']) ? erp_tax_label('tax') : erp_vat_import_label();
}

/**
 * The words for the tax of an expense that is all tax, paid at customs.
 *
 * @return string
 */
function erp_vat_import_label()
{
    return lang(array('string' => '{var:1} paid at import', 'vars' => erp_tax_label('tax')));
}

/**
 * The words for the kinds of documents the report groups by.
 *
 * @return array
 */
function erp_vat_kind_labels()
{
    return array(
        'sales' => lang('Sales invoices'),
        'sales_return' => lang('Sales returns'),
        'purchase' => lang('Purchase invoices'),
        'purchase_return' => lang('Returns to suppliers'),
        'expense' => lang('Expenses'),
    );
}

/**
 * The name the report gives the second tax.
 *
 * @return string
 */
function erp_vat_tax2_label()
{
    return (erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax');
}

/**
 * A period cut at the ends of its months, in order; the first and the last
 * part keep the period's own days. A period that names no months stays whole.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  [from, to] pairs, Y-m-d
 */
function erp_vat_month_parts($from, $to)
{
    $parts = array();

    foreach (erp_profit_months($from, $to) as $month) {
        $parts[] = array(
            max((string) $from, $month . '-01'),
            min((string) $to, date('Y-m-t', strtotime($month . '-01'))),
        );
    }

    return $parts ? $parts : array(array((string) $from, (string) $to));
}

/**
 * How many documents the tax report holds at once, with their lines. A month
 * that has more is read alone, and whole.
 */
const ERP_VAT_BLOCK_DOCUMENTS = 1000;

/**
 * The months of a period put together while they hold at most so many
 * documents, so that a small shop's year is asked for in few reads. Pure.
 *
 * @param array $parts   erp_vat_month_parts()
 * @param array $counts  Y-m => documents
 * @param int   $limit
 * @return array  [from, to] pairs, Y-m-d, in order
 */
function erp_vat_blocks($parts, $counts, $limit = ERP_VAT_BLOCK_DOCUMENTS)
{
    $blocks = array();
    $held = 0;

    foreach ($parts as $part) {
        $count = (int) ($counts[substr((string) $part[0], 0, 7)] ?? 0);

        if ($blocks && ($held + $count <= $limit)) {
            $blocks[count($blocks) - 1][1] = $part[1];
            $held += $count;
        } else {
            $blocks[] = $part;
            $held = $count;
        }
    }

    return $blocks;
}

/**
 * How many documents each month of a period has.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  Y-m => count
 */
function erp_vat_month_counts($from, $to)
{
    return array_column((array) db_items("SELECT SUBSTR(i.issue_date, 1, 7) AS month, COUNT(*) AS count
        FROM erp_invoices i
        WHERE " . erp_accountant_documents_where($from, $to) . "
        GROUP BY SUBSTR(i.issue_date, 1, 7)"), 'count', 'month');
}

/**
 * The tax report of a period.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array [
 *     'from', 'to',
 *     'kinds'       => kind => [count, net, vat, tax2, on_behalf_tax, withholding, total],
 *                       on_behalf_tax the tax of purchase lines paid on the customer's
 *                       behalf, not deductible and so in neither vat nor tax2,
 *     'rates'       => erp_vat_sorted() rows (documents is a count),
 *     'names'       => erp_vat_names_rows(), sales less returns by the tax's name,
 *     'withholding' => rows by kind, code and rate (net, tax_amount, amount, documents),
 *     'on_behalf'   => rows as rates, of what was paid on the customer's behalf,
 *     'totals'      => [calculated, deductible_purchases, deductible_expenses,
 *                       deductible, difference, withheld_sales, withheld_purchases,
 *                       tax2_calculated, tax2_deductible, expense_not_deductible],
 *                       difference by erp_vat_difference(),
 *     'months'      => Y-m => [calculated, withheld_sales, deductible_purchases,
 *                       deductible_expenses, difference],
 *     'net_withholding' => bool, erp_vat_net_withholding(),
 *     'documents'   => the period's documents and expenses, oldest first,
 *     'cancelled'   => count, 'has_tax2' => bool,
 *     'orders'      => [count, tax] completed orders without an invoice,
 * ]
 */
function erp_vat_report($from, $to)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/vat_report_names.php');
    $names = array();
    $bucket = erp_vat_bucket();
    $blank = array('count' => 0, 'net' => 0, 'vat' => 0, 'tax2' => 0, 'on_behalf_tax' => 0, 'withholding' => 0, 'total' => 0);
    $kinds = array('sales' => $blank, 'sales_return' => $blank, 'purchase' => $blank, 'purchase_return' => $blank, 'expense' => $blank);
    $month_blank = array('calculated' => 0, 'withheld_sales' => 0, 'deductible_purchases' => 0, 'deductible_expenses' => 0, 'difference' => 0);
    $months = array();
    $list = array();
    $cancelled_count = 0;
    $not_deductible = 0;
    $has_tax2 = function_exists('erp_tax2_enabled') && erp_tax2_enabled();

    // Every month of the period, so an empty one shows as nothing rather than
    // as missing.
    foreach (erp_profit_months($from, $to) as $month) {
        $months[$month] = $month_blank;
    }

    // A block of months at a time: a document carries every column and its
    // lines, and a year of them at once took more memory than a request has.
    $parts = erp_vat_month_parts($from, $to);

    foreach ((count($parts) > 1) ? erp_vat_blocks($parts, erp_vat_month_counts($from, $to)) : $parts as $part) {
        $documents = erp_accountant_documents($part[0], $part[1]);
        $lines = erp_accountant_lines($documents);

        foreach ($documents as $document) {
            $id = (int) $document['id'];
            $document_lines = $lines[$id] ?? array();
            $figures = erp_accountant_document_figures($document, $document_lines);
            $cancelled = ((string) $document['status'] === 'cancelled');
            $is_return = ((string) $document['doc_type'] === 'return');
            $direction = ((string) $document['direction'] === 'purchase') ? 'purchase' : 'sales';
            $key = $direction . ($is_return ? '_return' : '');
            $month = substr((string) $document['issue_date'], 0, 7);

            if ((int) $figures['tax2'] !== 0) {
                $has_tax2 = true;
            }

            $rates = array();
            foreach ($document_lines as $line) {
                $rates[number_format((float) $line['tax_rate'], 3, '.', '')] = (float) $line['tax_rate'];
            }
            ksort($rates);

            $titled = (trim((string) $document['account_title']) !== '');
            $list[] = array(
                'type' => 'invoice',
                'id' => $id,
                'kind' => $key,
                'date' => (string) $document['issue_date'],
                'number' => (string) $document['full_number'],
                'currency' => strtoupper((string) $document['currency']),
                'account' => $titled ? (string) $document['account_title'] : (string) $document['live_title'],
                'tax_number' => $titled ? (string) $document['account_tax_number'] : (string) $document['live_tax_number'],
                'rates' => array_values($rates),
                'net' => $figures['net_base'],
                'vat' => $figures['vat_base'],
                'tax2' => $figures['tax2_base'],
                'withholding' => $figures['withholding_base'],
                'total' => $figures['total_base'],
                'deductible' => true,
                'on_behalf' => in_array(true, array_map('erp_on_behalf_marked', $document_lines), true),
                'cancelled' => $cancelled,
            );

            if ($cancelled) {
                $cancelled_count++;
                continue;
            }

            $kinds[$key]['count']++;
            $kinds[$key]['net'] += $figures['net_base'];
            $paid_on = erp_vat_add_document($bucket, $key, $document, $document_lines);
            $figures['vat_base'] -= $paid_on['vat'];
            $kinds[$key]['vat'] += $figures['vat_base'];
            $kinds[$key]['tax2'] += $figures['tax2_base'] - $paid_on['tax2'];
            $kinds[$key]['on_behalf_tax'] += $paid_on['vat'] + $paid_on['tax2'];
            $kinds[$key]['withholding'] += $figures['withholding_base'];
            $kinds[$key]['total'] += $figures['total_base'];

            if (isset($months[$month])) {
                $sign = $is_return ? -1 : 1;

                if ($direction === 'sales') {
                    $months[$month]['calculated'] += $sign * $figures['vat_base'];
                    $months[$month]['withheld_sales'] += $sign * $figures['withholding_base'];
                } else {
                    $months[$month]['deductible_purchases'] += $sign * $figures['vat_base'];
                }
            }
        }

        erp_vat_names_add($names, $documents, $lines);
        unset($documents, $lines);
    }

    if (function_exists('erp_expenses_ready') && erp_expenses_ready()) {
        foreach (erp_expenses_period($from, $to) as $expense) {
            $cancelled = ((string) $expense['status'] === 'cancelled');
            $deductible = ((int) $expense['tax_deductible'] === 1);
            $paid_on = !empty($expense['on_behalf']);
            $month = substr((string) $expense['expense_date'], 0, 7);

            $list[] = array(
                'type' => 'expense',
                'id' => (int) $expense['id'],
                'kind' => 'expense',
                'date' => (string) $expense['expense_date'],
                'number' => (string) $expense['document_no'],
                'currency' => strtoupper((string) $expense['currency']),
                'account' => ((string) $expense['supplier'] !== '') ? (string) $expense['supplier'] : (string) $expense['category_name'],
                'tax_number' => (string) $expense['supplier_tax_number'],
                'rates' => array((float) $expense['tax_rate']),
                'net' => (int) $expense['net_base'],
                'vat' => (int) $expense['tax_base'],
                'tax2' => 0,
                'withholding' => 0,
                'total' => (int) $expense['total_base'],
                'deductible' => $deductible,
                'on_behalf' => $paid_on,
                'import' => erp_expense_tax_only($expense),
                'cancelled' => $cancelled,
            );

            if ($cancelled) {
                $cancelled_count++;
                continue;
            }

            $kinds['expense']['count']++;
            $kinds['expense']['net'] += (int) $expense['net_base'];
            $kinds['expense'][$paid_on ? 'on_behalf_tax' : 'vat'] += (int) $expense['tax_base'];
            $kinds['expense']['total'] += (int) $expense['total_base'];

            $added = erp_vat_add_expense($bucket, $expense);

            if (!$deductible && !$paid_on) {
                $not_deductible += (int) $expense['tax_base'];
            }

            if (isset($months[$month])) {
                $months[$month]['deductible_expenses'] += $added;
            }
        }
    }

    // Expenses and documents of one day, in the order they were written.
    usort($list, function ($a, $b) {
        if ($a['date'] !== $b['date']) {
            return strcmp($a['date'], $b['date']);
        }
        if ($a['type'] !== $b['type']) {
            return strcmp($a['type'], $b['type']);
        }
        return $a['id'] - $b['id'];
    });

    foreach ($months as $month => $figures) {
        $months[$month]['difference'] = erp_vat_difference($figures['calculated'], $figures['deductible_purchases'] + $figures['deductible_expenses'], $figures['withheld_sales']);
    }

    $rates = array();
    foreach (erp_vat_sorted($bucket['vat']) as $item) {
        $item['documents'] = count($item['documents']);
        $rates[] = $item;
    }

    $on_behalf = array();
    foreach (erp_vat_sorted($bucket['on_behalf']) as $item) {
        $item['documents'] = count($item['documents']);
        $on_behalf[] = $item;
    }

    $withholding = array();
    foreach ($bucket['withholding'] as $item) {
        $item['documents'] = count($item['documents']);
        $withholding[] = $item;
    }

    $order = array_flip(array('sales', 'sales_return', 'purchase', 'purchase_return'));
    usort($withholding, function ($a, $b) use ($order) {
        if ($order[$a['key']] !== $order[$b['key']]) {
            return $order[$a['key']] - $order[$b['key']];
        }
        if ($a['code'] !== $b['code']) {
            return strcmp($a['code'], $b['code']);
        }
        return ($a['rate'] < $b['rate']) ? -1 : (($a['rate'] > $b['rate']) ? 1 : 0);
    });

    $expense_tax = 0;
    foreach ($months as $figures) {
        $expense_tax += $figures['deductible_expenses'];
    }

    $calculated = $kinds['sales']['vat'] - $kinds['sales_return']['vat'];
    $deductible_purchases = $kinds['purchase']['vat'] - $kinds['purchase_return']['vat'];
    $withheld_sales = $kinds['sales']['withholding'] - $kinds['sales_return']['withholding'];

    return array(
        'from' => $from,
        'to' => $to,
        'kinds' => $kinds,
        'rates' => $rates,
        'names' => erp_vat_names_rows($names),
        'withholding' => $withholding,
        'on_behalf' => $on_behalf,
        'totals' => array(
            'calculated' => $calculated,
            'deductible_purchases' => $deductible_purchases,
            'deductible_expenses' => $expense_tax,
            'deductible' => $deductible_purchases + $expense_tax,
            'difference' => erp_vat_difference($calculated, $deductible_purchases + $expense_tax, $withheld_sales),
            'withheld_sales' => $withheld_sales,
            'withheld_purchases' => $kinds['purchase']['withholding'] - $kinds['purchase_return']['withholding'],
            'tax2_calculated' => $kinds['sales']['tax2'] - $kinds['sales_return']['tax2'],
            'tax2_deductible' => $kinds['purchase']['tax2'] - $kinds['purchase_return']['tax2'],
            'expense_not_deductible' => $not_deductible,
        ),
        'months' => $months,
        'documents' => $list,
        'cancelled' => $cancelled_count,
        'has_tax2' => $has_tax2,
        'net_withholding' => erp_vat_net_withholding(),
        'orders' => erp_vat_uninvoiced_orders($from, $to),
    );
}

/**
 * The completed orders of a period no invoice has been raised for, and the
 * tax they carry in the home currency, less what was refunded on them: a
 * sale the report cannot see. The orders kept out of the invoice list are
 * counted apart: nobody will raise an invoice for them here, and the tax of
 * one invoiced outside Pinegrap is on that invoice.
 *
 * @param string $from
 * @param string $to
 * @return array ['count', 'tax', 'outside_count', 'outside_tax', 'before_count', 'before_tax']
 */
function erp_vat_uninvoiced_orders($from, $to)
{
    if (!function_exists('waf_table_has_column') || !waf_table_has_column('orders', 'erp_invoice_id')) {
        return array('count' => 0, 'tax' => 0, 'outside_count' => 0, 'outside_tax' => 0, 'before_count' => 0, 'before_tax' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    // A market's order keeps its tax in the currency it was charged in; a
    // refund gave its share of the tax back, and so did goods exchanged for
    // those of another order, which holds a tax of its own.
    $tax = erp_profit_order_left_sql('COALESCE(orders.tax, 0)', pg_schema_has('orders', 'refunded_amount'),
        implode(' + ', array_filter(array(erp_profit_cards_back_sql(), pg_order_return_paid_ready() ? pg_order_exchanged_away_sql() : ''))));
    $row = db_item("SELECT COUNT(*) AS count, COALESCE(SUM(" . pg_order_base_sql($tax) . "), 0) AS tax
        FROM orders WHERE " . erp_profit_orders_where($from, $to) . " AND NOT " . erp_order_outside_sql('orders')
        . ' AND NOT ' . erp_order_sent_again_sql('orders'));
    $outside = erp_orders_kept_out_period('outside', $from, $to, $tax);
    $before = erp_orders_kept_out_period('before', $from, $to, $tax);

    return array(
        'count' => is_array($row) ? (int) $row['count'] : 0,
        'tax' => is_array($row) ? (int) $row['tax'] : 0,
        'outside_count' => $outside['count'],
        'outside_tax' => $outside['amount'],
        'before_count' => $before['count'],
        'before_tax' => $before['amount'],
    );
}

/**
 * The report as a workbook: the summary, the tax by rate, the withholding,
 * the months and the documents.
 *
 * @param array  $report  erp_vat_report()
 * @param string $path    Where to write the .xlsx
 * @return bool
 */
function erp_vat_workbook($report, $path)
{
    $base = erp_base_currency();
    $money = function ($label, $width = 16) use ($base) {
        return array('label' => $label . ' (' . $base . ')', 'type' => 'money', 'width' => $width);
    };
    $labels = erp_vat_kind_labels();
    $tax_label = erp_tax_label('tax');
    $tax2_label = erp_vat_tax2_label();
    $totals = $report['totals'];

    $summary_rows = array(
        array(lang('Period'), array('t' => 'date', 'v' => (string) $report['from'])),
        array('', array('t' => 'date', 'v' => (string) $report['to'])),
        array(lang('Calculated VAT (sales less sales returns)'), $totals['calculated']),
        array(lang('Deductible VAT (purchases less returns to suppliers)'), $totals['deductible_purchases']),
        array(lang('Deductible VAT on expenses'), $totals['deductible_expenses']),
    );

    if ($report['net_withholding'] && ($totals['withheld_sales'] !== 0)) {
        $summary_rows[] = array(lang('VAT withheld on sales, declared by the buyer'), -$totals['withheld_sales']);
    }

    $summary_rows[] = array(erp_vat_difference_label($report['net_withholding']), array('t' => 'money_bold', 'v' => $totals['difference']));

    if (($totals['withheld_sales'] !== 0) || ($totals['withheld_purchases'] !== 0)) {
        $summary_rows[] = array(lang('VAT withheld on sales'), $totals['withheld_sales']);
        $summary_rows[] = array(lang('VAT withheld on purchases'), $totals['withheld_purchases']);
    }

    if ($report['has_tax2']) {
        $summary_rows[] = array(lang(array('string' => '{var:1} on sales (less returns)', 'vars' => $tax2_label)), $totals['tax2_calculated']);
        $summary_rows[] = array(lang(array('string' => '{var:1} on purchases (less returns)', 'vars' => $tax2_label)), $totals['tax2_deductible']);
    }

    if ($totals['expense_not_deductible'] !== 0) {
        $summary_rows[] = array(lang('Tax on expenses that is not deductible (a cost)'), $totals['expense_not_deductible']);
    }

    $summary_rows[] = array(lang('Cancelled documents (listed, not counted)'), array('v' => (int) $report['cancelled'], 't' => 'int'));

    $sheets = array();

    $sheets['summary'] = array('title' => lang('Summary'), 'columns' => array(
        array('label' => lang('Line item'), 'type' => 'text', 'width' => 56),
        $money(lang('Amount'), 20),
    ), 'rows' => $summary_rows, 'filter' => false);

    $rate_rows = function ($items) use ($labels) {
        $rows = array();
        foreach ($items as $item) {
            $rows[] = array(
                $labels[$item['key']],
                erp_vat_tax_name($item),
                $item['rate'],
                (int) $item['documents'],
                $item['net'],
                $item['tax_amount'],
            );
        }
        return $rows;
    };

    $sheets['rates'] = array('title' => lang('By rate'), 'columns' => array(
        array('label' => lang('Document type'), 'type' => 'text', 'width' => 26),
        array('label' => lang('Tax'), 'type' => 'text', 'width' => 24),
        array('label' => lang('Rate (%)'), 'type' => 'number', 'width' => 9),
        array('label' => lang('Number of documents'), 'type' => 'int', 'width' => 12),
        $money(lang('Taxable Amount'), 18),
        $money(lang('Tax amount'), 16),
    ), 'rows' => $rate_rows($report['rates']));

    if (!empty($report['on_behalf'])) {
        $sheets['on_behalf'] = array('title' => lang('Paid on the customer\'s behalf'), 'rows' => $rate_rows($report['on_behalf'])) + $sheets['rates'];
    }

    if (!empty($report['withholding'])) {
        $withholding_rows = array();
        foreach ($report['withholding'] as $item) {
            $withholding_rows[] = array($labels[$item['key']], $item['code'], $item['rate'], (int) $item['documents'], $item['net'], $item['tax_amount'], $item['amount']);
        }

        $sheets['withholding'] = array('title' => lang('Withholding'), 'columns' => array(
            array('label' => lang('Document type'), 'type' => 'text', 'width' => 26),
            array('label' => lang('Code'), 'type' => 'text', 'width' => 8),
            array('label' => lang('Rate (%)'), 'type' => 'number', 'width' => 9),
            array('label' => lang('Number of documents'), 'type' => 'int', 'width' => 12),
            $money(lang('Taxable Amount'), 18),
            $money($tax_label, 16),
            $money(lang('Withheld'), 16),
        ), 'rows' => $withholding_rows);
    }

    if (count($report['months']) > 1) {
        $month_rows = array();
        foreach ($report['months'] as $month => $figures) {
            $row = array($month, $figures['calculated']);

            if ($report['net_withholding']) {
                $row[] = -$figures['withheld_sales'];
            }

            $month_rows[] = array_merge($row, array($figures['deductible_purchases'], $figures['deductible_expenses'], $figures['difference']));
        }

        $month_columns = array(
            array('label' => lang('Month'), 'type' => 'text', 'width' => 10),
            $money(erp_tax_label('calculated'), 18),
        );

        if ($report['net_withholding']) {
            $month_columns[] = $money(lang('Withheld on sales'), 18);
        }

        $sheets['months'] = array('title' => lang('By month'), 'columns' => array_merge($month_columns, array(
            $money(lang('Deductible, purchases'), 18),
            $money(lang('Deductible, expenses'), 18),
            $money(lang('Difference'), 18),
        )), 'rows' => $month_rows);
    }

    $document_rows = array();
    $rate_texts = array();
    foreach ($report['documents'] as $item) {
        $rates = array();
        foreach ($item['rates'] as $rate) {
            $rates[] = $rate_texts[(string) $rate] ?? ($rate_texts[(string) $rate] = erp_percent_text($rate));
        }

        $row = array(
            array('t' => 'date', 'v' => $item['date']),
            $item['number'],
            $labels[$item['kind']],
            $item['account'],
            $item['tax_number'],
            implode(', ', $rates),
            $item['net'],
            $item['vat'],
        );

        if ($report['has_tax2']) {
            $row[] = $item['tax2'];
        }

        $row[] = $item['withholding'];
        $row[] = $item['total'];
        $row[] = $item['currency'];
        $notes = empty($item['import']) ? array() : array(erp_vat_import_label());

        if ($item['cancelled']) {
            $notes[] = lang('Cancelled');
        } elseif (!empty($item['on_behalf'])) {
            $notes[] = ($item['type'] === 'expense') ? lang('Paid on the customer\'s behalf') : lang('Has lines paid on the customer\'s behalf');
        } elseif (($item['type'] === 'expense') && !$item['deductible']) {
            $notes[] = lang('Not deductible');
        }

        $row[] = implode(', ', $notes);
        $document_rows[] = $row;
    }

    $document_columns = array(
        array('label' => lang('Date'), 'type' => 'date', 'width' => 11),
        array('label' => lang('Document Number'), 'type' => 'text', 'width' => 20),
        array('label' => lang('Document type'), 'type' => 'text', 'width' => 20),
        array('label' => lang('Account'), 'type' => 'text', 'width' => 32),
        array('label' => erp_tax_id_label(), 'type' => 'text', 'width' => 14),
        array('label' => lang('Rate'), 'type' => 'text', 'width' => 10),
        $money(lang('Taxable Amount'), 16),
        $money($tax_label, 14),
    );

    if ($report['has_tax2']) {
        $document_columns[] = $money($tax2_label, 14);
    }

    $document_columns[] = $money(lang('Withholding'), 14);
    $document_columns[] = $money(lang('Total'), 16);
    $document_columns[] = array('label' => lang('Currency'), 'type' => 'text', 'width' => 8);
    $document_columns[] = array('label' => lang('Note'), 'type' => 'text', 'width' => 24);

    $sheets['documents'] = array('title' => lang('Documents of the period'), 'columns' => $document_columns, 'rows' => $document_rows);

    // Last, so every sheet read by its place keeps it.
    if (!empty($report['names'])) {
        $sheets['names'] = erp_vat_names_sheet($report['names'], $money);
    }

    return erp_accountant_write_workbook($sheets, $path);
}
