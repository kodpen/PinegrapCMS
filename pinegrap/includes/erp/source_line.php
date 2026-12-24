<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what an invoice line was made from (erp_invoice_items.source_line).
 * The column names either a purchase order's line, by the key the order gave
 * it (includes/erp/purchase_orders.php), or a workspace task whose hours the
 * line bills, as task<id>. Whatever reads the column asks here which it is.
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
 * The task whose hours a line bills, 0 for any other line. An order's own
 * keys are hexadecimal, so none of them reads as a task. Pure.
 *
 * @param mixed $source_line erp_invoice_items.source_line
 * @return int
 */
function erp_source_line_task($source_line)
{
    return (preg_match('/^task([1-9][0-9]*)$/D', (string) $source_line, $found) === 1) ? (int) $found[1] : 0;
}
