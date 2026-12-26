<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the numbers of the records an assistant's reading names. An
 * order, an invoice, a quote or a receipt is known by its number, on the
 * screens and in the e-mails; many answers name it by the database id alone,
 * which is another order's number. What search_records, read_record,
 * read_site and read_module answer gets the number beside such an id, where
 * the person who asked may see that record.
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
 * The names an id of a numbered record has in what is read. Pure.
 *
 * @return array[] the id's name => the number's name, the record
 */
function ws_ai_record_number_names()
{
    return array(
        'order_id'              => array('order_number', 'order'),
        'invoice_id'            => array('invoice_number', 'invoice'),
        'parent_invoice_id'     => array('parent_invoice_number', 'invoice'),
        'quote_id'              => array('quote_number', 'erp_quote'),
        'purchase_order_id'     => array('purchase_order_number', 'purchase_order'),
        'gives_back_receipt_id' => array('gives_back_receipt_number', 'receipt'),
    );
}

/**
 * The id a named value of an answer gives: its own, or that of an order's
 * tag. 0 where its number is told already, or it names none. Pure.
 *
 * @param string $name
 * @param mixed  $value
 * @param array  $node what it stands in
 * @return array the number's name, the record, the id
 */
function ws_ai_record_number_asked($name, $value, $node)
{
    // <#order:7> alone: the row carries no order_id.
    if (($name === 'order') && !isset($node['order_id']) && is_string($value) && preg_match('/^<#order:(\d+)>$/D', $value, $tag)) {
        $name = 'order_id';
        $value = (int) $tag[1];
    }

    $of = is_string($name) ? (ws_ai_record_number_names()[$name] ?? null) : null;

    if (($of === null) || array_key_exists($of[0], $node) || !is_numeric($value) || ((int) $value <= 0)) {
        return array('', '', 0);
    }

    return array($of[0], $of[1], (int) $value);
}

/**
 * Every id of an answer whose number is not told. Pure.
 *
 * @param array $node
 * @param array $ids record => id => id, filled by reference
 * @return void
 */
function ws_ai_record_number_ids($node, &$ids)
{
    foreach ($node as $name => $value) {
        if (is_array($value)) {
            ws_ai_record_number_ids($value, $ids);
            continue;
        }

        list(, $record, $id) = ws_ai_record_number_asked($name, $value, $node);

        if ($id > 0) {
            $ids[$record][$id] = $id;
        }
    }
}

/**
 * The answer with each number after its id; null where the record has none
 * or is gone. A record not in $numbers is left as it is. Pure.
 *
 * @param array $node
 * @param array $numbers record => id => number
 * @return array
 */
function ws_ai_record_numbers_put($node, $numbers)
{
    $out = array();

    foreach ($node as $name => $value) {
        $out[$name] = is_array($value) ? ws_ai_record_numbers_put($value, $numbers) : $value;
        list($as, $record, $id) = is_array($value) ? array('', '', 0) : ws_ai_record_number_asked($name, $value, $node);

        if (($id > 0) && isset($numbers[$record])) {
            $number = (string) ($numbers[$record][$id] ?? '');
            $out[$as] = ($number !== '') ? $number : null;
        }
    }

    return $out;
}

/**
 * The numbers of some records of one kind, in one query.
 *
 * @param string $record
 * @param int[]  $ids
 * @return array id => number
 */
function ws_ai_record_numbers_read($record, $ids)
{
    $tables = array(
        'order'          => array('orders', 'order_number'),
        'invoice'        => array('erp_invoices', 'full_number'),
        'erp_quote'      => array('erp_quotes', 'full_number'),
        'purchase_order' => array('erp_purchase_orders', 'full_number'),
    );
    $in = implode(', ', array_map('intval', $ids));

    if ($record === 'receipt') {
        return array_column((array) db_items("SELECT c.id, " . ws_erp_receipt_number_sql() . " AS number FROM erp_cash_transactions c WHERE c.id IN (" . $in . ")"), 'number', 'id');
    }

    list($table, $column) = $tables[$record];

    return pg_schema_has($table, $column) ? array_column((array) db_items("SELECT id, " . $column . " AS number FROM " . $table . " WHERE id IN (" . $in . ")"), 'number', 'id') : array();
}

/**
 * A reading tool's answer with the numbers of the records it names. The
 * number of a kind the person, or the application, may not read is not told.
 *
 * @param array         $answer
 * @param array         $readable ws_ai_readable_types()
 * @param callable|null $read     function ($record, $ids): id => number
 * @return array
 */
function ws_ai_record_numbered($answer, $readable, $read = 'ws_ai_record_numbers_read')
{
    if (!is_array($answer) || isset($answer['error'])) {
        return $answer;
    }

    $ids = array();
    $numbers = array();
    ws_ai_record_number_ids($answer, $ids);

    foreach ($ids as $record => $of) {
        // A purchase order has no tag: whoever reads an invoice reads it.
        if (isset($readable[($record === 'purchase_order') ? 'invoice' : $record])) {
            $numbers[$record] = call_user_func($read, $record, array_values($of));
        }
    }

    return $numbers ? ws_ai_record_numbers_put($answer, $numbers) : $answer;
}
