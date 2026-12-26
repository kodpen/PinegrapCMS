<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what an invoice line was made from (erp_invoice_items.source_line).
 * The column names either a purchase order's line, by the key the order gave
 * it (includes/erp/purchase_orders.php), or a workspace task whose hours the
 * line bills, as task<id>. Whatever reads the column asks here which it is.
 *
 * A line that delivers another product than the order asked for carries the
 * answer to "a replacement or a wrong delivery?" as one letter behind the
 * key: r or w. An order's keys are hexadecimal, so neither is part of one.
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
 * The task whose hours a line bills, 0 for any other line: "task12", or
 * "t0000000u0000000" with the task and the person in base 36 for a line of
 * one person's hours. An order's own keys are hexadecimal, so none of them
 * reads as a task. Pure.
 *
 * @param mixed $source_line erp_invoice_items.source_line
 * @return int
 */
function erp_source_line_task($source_line)
{
    if (preg_match('/^t([0-9a-z]{7})u[0-9a-z]{7}$/Di', (string) $source_line, $found) === 1) {
        return (int) base_convert($found[1], 36, 10);
    }

    return (preg_match('/^task([1-9][0-9]*)$/D', (string) $source_line, $found) === 1) ? (int) $found[1] : 0;
}

/**
 * The person whose hours alone a line bills, 0 for a line of everybody's and
 * for any other line. Pure.
 *
 * @param mixed $source_line erp_invoice_items.source_line
 * @return int
 */
function erp_source_line_person($source_line)
{
    return (preg_match('/^t[0-9a-z]{7}u([0-9a-z]{7})$/Di', (string) $source_line, $found) === 1) ? (int) base_convert($found[1], 36, 10) : 0;
}

/**
 * A stored source_line taken apart: the order line's key, and what was
 * answered about another product on the line. Pure.
 *
 * @param mixed $source_line erp_invoice_items.source_line
 * @return array ['key' => string, 'answer' => 'replacement' | 'wrong' | '' (not asked)]
 */
function erp_source_line_read($source_line)
{
    $source_line = (string) $source_line;

    if (preg_match('/^([0-9a-f]+)([rw])$/Di', $source_line, $found) === 1) {
        return array('key' => $found[1], 'answer' => (strtolower($found[2]) === 'r') ? 'replacement' : 'wrong');
    }

    return array('key' => $source_line, 'answer' => '');
}

/**
 * The source_line to store for an order line's key and an answer; one
 * already behind the key is replaced. Pure.
 *
 * @param mixed  $source_line
 * @param string $answer replacement | wrong | ''
 * @return string
 */
function erp_source_line_write($source_line, $answer)
{
    $key = erp_source_line_read($source_line)['key'];
    $letters = array('replacement' => 'r', 'wrong' => 'w');

    return ($key === '') ? '' : ($key . ($letters[(string) $answer] ?? ''));
}

/**
 * Whether an order line and an invoice line tied to it name two different
 * products. A line typed without a product on either side does not. Pure.
 *
 * @param int $ordered_id
 * @param int $product_id
 * @return bool
 */
function erp_source_line_other_product($ordered_id, $product_id)
{
    return ((int) $ordered_id > 0) && ((int) $product_id > 0) && ((int) $ordered_id !== (int) $product_id);
}

/**
 * Whether an invoice line counts for the order line it is tied to.
 *
 * Another product counts as a replacement only. One nobody was asked about
 * does not, but on an issued invoice it does: an issue empties such a tie
 * (erp_purchase_order_settle_lines()), so the invoice is older than the
 * question, and an order closed by it stays closed. Pure.
 *
 * @param int    $ordered_id The order line's product, 0 for none
 * @param int    $product_id The invoice line's product, 0 for none
 * @param string $answer     From erp_source_line_read()
 * @param bool   $issued     Whether the invoice is issued
 * @return bool
 */
function erp_source_line_counts($ordered_id, $product_id, $answer, $issued)
{
    if (!erp_source_line_other_product($ordered_id, $product_id) || ($answer === 'replacement')) {
        return true;
    }

    return ($answer === '') && $issued;
}
