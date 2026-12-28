<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - money paid on the customer's behalf.
 *
 * A fee, a duty or a charge the store pays for its customer and passes on
 * without earning on it. It stands on the invoice like any other line and is
 * owed like any other line, but it is neither a sale nor a cost of the store.
 *
 * The mark (on_behalf) stands on the line. A product carries the default a
 * new line takes and an expense category the default a new expense takes;
 * once made, the line and the expense keep their own, so changing the product
 * or the category later changes nothing that is already written. A quote and
 * a quote template carry it inside their lines' JSON.
 *
 * A marked line the store sells carries no tax: erp_manual_lines_build()
 * takes the taxes off it, whoever writes the line. The tax on the original
 * charge is the customer's, not the store's to charge again. A marked line
 * the store buys, and a marked expense, keep the tax the supplier charged, as
 * the paper has to equal the supplier's; that tax is never deductible.
 *
 * A caller that does not know the field sends no key. erp_on_behalf_fill()
 * then keeps the mark the stored line has, or gives a new line its product's.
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
 * Whether a table carries the mark (2026.11.0). Off until the update ran:
 * the code reads and writes as it did before.
 *
 * @param string $table erp_invoice_items, products, erp_expenses or erp_expense_categories
 * @return bool
 */
function erp_on_behalf_ready($table = 'erp_invoice_items')
{
    return function_exists('waf_table_has_column') && waf_table_has_column($table, 'on_behalf');
}

/**
 * Whether a line, a product or an expense is marked. Pure.
 *
 * @param mixed $row
 * @return bool
 */
function erp_on_behalf_marked($row)
{
    return is_array($row) && !empty($row['on_behalf']);
}

/**
 * A line with its taxes taken off when it is marked and sold, as it came
 * otherwise: a purchase line keeps the tax its supplier charged. Pure.
 *
 * @param array  $line
 * @param string $direction sales | purchase
 * @return array
 */
function erp_on_behalf_line($line, $direction = 'sales')
{
    if (($direction === 'purchase') || !erp_on_behalf_marked($line)) {
        return $line;
    }

    $line['tax_rate'] = 0;
    $line['tax2_rate'] = 0;
    $line['withholding_code'] = '';
    $line['withholding_rate'] = 0;

    return $line;
}

/**
 * What an API answer says about the rates typed on the lines that turned out
 * marked and sold, one sentence a line: erp_on_behalf_line() takes them off
 * whether the line said the mark or its product or stored line gave it. Pure.
 *
 * @param mixed  $typed     The lines as sent, under the sender's own numbers
 * @param array  $lines     The same lines, in the same order, with their marks
 * @param string $direction sales | purchase
 * @param string $where     What stands before lines[0] in the sender's request
 * @return string[]
 */
function erp_on_behalf_dropped($typed, $lines, $direction = 'sales', $where = '')
{
    $notes = array();

    if (($direction === 'purchase') || !is_array($typed)) {
        return $notes;
    }

    $lines = array_values((array) $lines);
    $at = 0;

    foreach ($typed as $index => $line) {
        if (!erp_on_behalf_marked($lines[$at++] ?? null) || !is_array($line)) {
            continue;
        }

        $dropped = array();

        foreach (array('tax_rate', 'tax2_rate', 'withholding_code', 'withholding_rate') as $name) {
            $value = is_scalar($line[$name] ?? null) ? trim((string) $line[$name]) : '';

            if (($name === 'withholding_code') ? ($value !== '') : ((float) $value > 0)) {
                $dropped[] = $name . ' ' . $value;
            }
        }

        if (!empty($dropped)) {
            $notes[] = lang(array(
                'string' => '{var:1} is paid on the customer\'s behalf and carries no tax, so this was left out: {var:2}.',
                'vars' => array($where . 'lines[' . $index . ']', implode(', ', $dropped)),
            ));
        }
    }

    return $notes;
}

/**
 * What the marked lines of a document come to, and the others: each line's
 * total less its discount, without tax. Pure.
 *
 * @param array $lines Built or stored lines (line_total, discount_amount, on_behalf)
 * @return array ['count' => marked lines, 'on_behalf' => minor units, 'own' => minor units]
 */
function erp_on_behalf_sums($lines)
{
    $sums = array('count' => 0, 'on_behalf' => 0, 'own' => 0);

    foreach ((array) $lines as $line) {
        $net = (int) ($line['line_total'] ?? 0) - (int) ($line['discount_amount'] ?? 0);

        if (erp_on_behalf_marked($line)) {
            $sums['count']++;
            $sums['on_behalf'] += $net;
        } else {
            $sums['own'] += $net;
        }
    }

    return $sums;
}

/**
 * The stored line a sent one stands for, or null: the same source line key,
 * then the same product and description, then the same product (a line without
 * a product: the same place and the same price). A stored line answers once.
 * Pure.
 *
 * @param array $lines  The sent lines
 * @param array $stored The lines the document has now, in order
 * @return array sent index => stored index, only the ones found
 */
function erp_on_behalf_match($lines, $stored)
{
    $stored = array_values((array) $stored);
    $places = array_flip(array_keys((array) $lines));
    $found = array();
    $used = array();

    $product = function ($line) {
        return (int) ($line['product_id'] ?? 0);
    };
    $source = function ($line) {
        $key = trim((string) ($line['source_line'] ?? ''));
        return ($key === '0') ? '' : $key;
    };
    $text = function ($line) {
        return mb_substr(trim((string) ($line['description'] ?? '')), 0, 255);
    };

    $rounds = array(
        function ($line, $kept) use ($product, $source) {
            return ($source($line) !== '') && ($source($line) === $source($kept)) && ($product($line) === $product($kept));
        },
        function ($line, $kept) use ($product, $text) {
            return ($text($line) !== '') && ($text($line) === $text($kept)) && ($product($line) === $product($kept));
        },
        function ($line, $kept, $same_place) use ($product) {
            if ($product($line) !== $product($kept)) {
                return false;
            }
            return ($product($line) > 0)
                || ($same_place && ((int) round((float) ($line['unit_price'] ?? 0)) === (int) ($kept['unit_price'] ?? 0)));
        },
    );

    foreach ($rounds as $matches) {
        foreach ((array) $lines as $index => $line) {
            if (isset($found[$index])) {
                continue;
            }
            foreach ($stored as $at => $kept) {
                if (!isset($used[$at]) && $matches((array) $line, (array) $kept, $places[$index] === $at)) {
                    $found[$index] = $at;
                    $used[$at] = true;
                    break;
                }
            }
        }
    }

    return $found;
}

/**
 * Give every line that came without the mark the one it should have: the
 * stored line's, or its product's for a line that is new. A line that came
 * with it keeps what it says. Pure.
 *
 * @param array $lines    The sent lines
 * @param array $stored   The lines the document has now
 * @param array $products product id => marked or not
 * @return array
 */
function erp_on_behalf_fill($lines, $stored, $products)
{
    $lines = (array) $lines;
    $found = null;

    foreach ($lines as $index => $line) {
        if (!is_array($line)) {
            continue;
        }

        if (array_key_exists('on_behalf', $line)) {
            $lines[$index]['on_behalf'] = empty($line['on_behalf']) ? 0 : 1;
            continue;
        }

        if ($found === null) {
            $found = erp_on_behalf_match($lines, $stored);
        }

        if (isset($found[$index])) {
            $kept = array_values((array) $stored)[$found[$index]];
            $lines[$index]['on_behalf'] = erp_on_behalf_marked($kept) ? 1 : 0;
        } else {
            $lines[$index]['on_behalf'] = empty($products[(int) ($line['product_id'] ?? 0)]) ? 0 : 1;
        }
    }

    return $lines;
}

/**
 * The stored mark given to the lines that came without one, and nothing to
 * the others: for a list that keeps "not said" apart from "not marked"
 * (a quote template). Pure.
 *
 * @param array $lines  The sent lines
 * @param array $stored The lines kept now
 * @return array
 */
function erp_on_behalf_keep($lines, $stored)
{
    $stored = array_values((array) $stored);

    foreach (erp_on_behalf_match($lines, $stored) as $index => $at) {
        if (is_array($lines[$index]) && !array_key_exists('on_behalf', $lines[$index]) && array_key_exists('on_behalf', $stored[$at])) {
            $lines[$index]['on_behalf'] = $stored[$at]['on_behalf'];
        }
    }

    return $lines;
}

/**
 * The products among the given ones that are paid on the customer's behalf.
 *
 * @param array $ids
 * @return array product id => true, marked products only
 */
function erp_on_behalf_products($ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $ids), function ($id) {
        return $id > 0;
    }));

    if (empty($ids) || !erp_on_behalf_ready('products')) {
        return array();
    }

    $marked = array();

    foreach ((array) db_items("SELECT id FROM products WHERE on_behalf = 1 AND id IN (" . implode(',', $ids) . ")") as $row) {
        $marked[(int) $row['id']] = true;
    }

    return $marked;
}

/**
 * erp_on_behalf_fill() with the products read. Every document save calls it
 * before it builds the lines. While the line has no column for the mark no
 * line is marked: its tax would come off and nothing would say why.
 *
 * @param mixed $lines
 * @param array $stored The lines the document has now, empty for a new one
 * @return mixed
 */
function erp_on_behalf_fill_lines($lines, $stored = array())
{
    if (!is_array($lines)) {
        return $lines;
    }

    $ids = array();

    foreach ($lines as $index => $line) {
        if (!is_array($line)) {
            continue;
        }
        if (!erp_on_behalf_ready()) {
            $lines[$index]['on_behalf'] = 0;
        } elseif (!array_key_exists('on_behalf', $line)) {
            $ids[] = (int) ($line['product_id'] ?? 0);
        }
    }

    return erp_on_behalf_fill($lines, $stored, erp_on_behalf_products($ids));
}

/**
 * The lines a draft invoice has now, for erp_on_behalf_fill_lines().
 *
 * @param int $invoice_id
 * @return array
 */
function erp_on_behalf_invoice_lines($invoice_id)
{
    if (((int) $invoice_id <= 0) || !erp_on_behalf_ready()) {
        return array();
    }

    return (array) db_items("SELECT product_id, description, unit_price, source_line, on_behalf
        FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice_id . "' ORDER BY line_no ASC, id ASC");
}

/**
 * Lines taken from another document, each saying its mark outright: a stored
 * line without one is not marked, whatever its product became since, so the
 * document made from it comes to the total that was agreed. Pure.
 *
 * @param array $lines
 * @return array
 */
function erp_on_behalf_as_stored($lines)
{
    foreach ((array) $lines as $index => $line) {
        if (is_array($line)) {
            $lines[$index]['on_behalf'] = erp_on_behalf_marked($line) ? 1 : 0;
        }
    }

    return $lines;
}

/**
 * Mark the lines of a shop order's invoice by their products. A line the
 * order charged tax on is a taxed sale to the customer and stays one: the
 * invoice has to come to what the customer paid. Shipping, surcharges and
 * the like have no product and are never marked. Pure.
 *
 * @param array $lines    erp_order_lines() lines (product_id, tax_total, tax2_amount)
 * @param array $products product id => marked or not
 * @return array
 */
function erp_on_behalf_order_lines($lines, $products)
{
    foreach ((array) $lines as $index => $line) {
        $marked = !empty($products[(int) ($line['product_id'] ?? 0)])
            && ((int) ($line['tax_total'] ?? 0) === 0) && ((int) ($line['tax2_amount'] ?? 0) === 0);

        $lines[$index]['on_behalf'] = $marked ? 1 : 0;

        if ($marked) {
            $lines[$index] = erp_on_behalf_line($lines[$index]);
        }
    }

    return $lines;
}

/**
 * The mark's part of an INSERT or UPDATE of a table that carries it, with a
 * comma after it; empty before the update.
 *
 * @param array  $row
 * @param string $table
 * @return string
 */
function erp_on_behalf_sql($row, $table = 'erp_invoice_items')
{
    return erp_on_behalf_ready($table) ? "
                on_behalf = '" . (erp_on_behalf_marked($row) ? 1 : 0) . "'," : '';
}

/**
 * The mark an expense is saved with: what the caller says; without a word the
 * stored expense's own, or its category's default for a new one.
 *
 * @param array      $data     As for erp_expense_save()
 * @param array|null $existing The stored expense
 * @return int 0 or 1
 */
function erp_on_behalf_expense($data, $existing)
{
    if (array_key_exists('on_behalf', $data)) {
        return empty($data['on_behalf']) ? 0 : 1;
    }

    if (is_array($existing)) {
        return erp_on_behalf_marked($existing) ? 1 : 0;
    }

    return erp_on_behalf_category((int) ($data['category_id'] ?? 0)) ? 1 : 0;
}

/**
 * An expense's mark beside its "Tax taken back": what is paid for the
 * customer is no input tax of the store, whatever the switch says. Pure.
 *
 * @param array $columns The columns to write (tax_deductible)
 * @param int   $marked  erp_on_behalf_expense()
 * @return array
 */
function erp_on_behalf_expense_columns($columns, $marked)
{
    if ($marked) {
        $columns['tax_deductible'] = 0;
    }

    $columns['on_behalf'] = $marked ? 1 : 0;

    return $columns;
}

/**
 * The mark a repeat gives the next expense: the last one it wrote, or the
 * expense it was started from. A category switched to on behalf later does
 * not reach a repeat already running.
 *
 * @param array $recurrence erp_expense_recurrences row
 * @return int 0 or 1
 */
function erp_on_behalf_recurrence($recurrence)
{
    if (!erp_on_behalf_ready('erp_expenses')) {
        return 0;
    }

    foreach (array('last_expense_id', 'source_expense_id') as $column) {
        $id = (int) ($recurrence[$column] ?? 0);
        $expense = ($id > 0) ? db_item("SELECT on_behalf FROM erp_expenses WHERE id = '" . $id . "' LIMIT 1") : null;

        if (is_array($expense)) {
            return erp_on_behalf_marked($expense) ? 1 : 0;
        }
    }

    return erp_on_behalf_category((int) ($recurrence['category_id'] ?? 0)) ? 1 : 0;
}

/**
 * Whether a new expense of a category is paid on the customer's behalf
 * unless the operator says otherwise.
 *
 * @param int $category_id
 * @return bool
 */
function erp_on_behalf_category($category_id)
{
    if (((int) $category_id <= 0) || !erp_on_behalf_ready('erp_expense_categories')) {
        return false;
    }

    return (int) db_value("SELECT on_behalf FROM erp_expense_categories WHERE id = '" . (int) $category_id . "'") === 1;
}

/**
 * Whether an expense's tax is taken back, as a workbook says it. Pure.
 *
 * @param array $expense  erp_expenses row
 * @return string
 */
function erp_on_behalf_tax_back_words($expense)
{
    if ((int) ($expense['tax_deductible'] ?? 0) === 1) {
        return lang('Yes');
    }

    return erp_on_behalf_marked($expense) ? lang('No, paid on the customer\'s behalf') : lang('No');
}
