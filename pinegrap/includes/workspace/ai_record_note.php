<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what read_record says about the part of a record it leaves
 * out. Its answer holds the fields a change card can set, or only the
 * record's name and state, so an assistant took a figure that was missing
 * for one the record does not keep. The sentence names the tool that reads
 * the rest where the request has it (ai_reads.php, ai_module_reads.php).
 * Nothing is read or written here.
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
 * The tool, and its kind, that reads a record whole by the id read_record
 * takes. A gift card has none: an assistant's key is made without the
 * permission its codes are read with (api_assistant_scopes_left_out()). Pure.
 *
 * @return array[] a record's kind => tool, kind
 */
function ws_ai_record_read_elsewhere()
{
    return array(
        'order'          => array('read_site', 'orders'),
        'product'        => array('read_site', 'products'),
        'product_group'  => array('read_site', 'product_groups'),
        'offer'          => array('read_site', 'offers'),
        'commission'     => array('read_site', 'commissions'),
        'cart_quote'     => array('read_site', 'cart_quotes'),
        'page'           => array('read_site', 'pages'),
        'file'           => array('read_site', 'files'),
        'erp_account'    => array('read_module', 'accounts'),
        'invoice'        => array('read_module', 'invoices'),
        'waybill'        => array('read_module', 'waybills'),
        'erp_quote'      => array('read_module', 'quotes'),
        'receipt'        => array('read_module', 'receipts'),
        'calendar_event' => array('read_module', 'calendar_events'),
        'booking'        => array('read_module', 'bookings'),
    );
}

/**
 * The kinds the two reading tools have in a request, for the person who
 * asked. The daily digest has neither tool.
 *
 * @param array      $row   ws_ai_requests row
 * @param array|null $asker ws_ai_viewer()
 * @return array tool => kinds
 */
function ws_ai_record_reads($row, $asker)
{
    if (ws_digest_ai_is_request($row)) {
        return array();
    }

    return array('read_site' => ws_ai_reads_offered($row, $asker), 'read_module' => ws_ai_module_reads_offered($row, $asker));
}

/**
 * The sentence itself. Pure.
 *
 * @param string $type   the record's kind
 * @param int    $id
 * @param bool   $fields the answer holds the fields a change card can set
 * @param array  $reads  ws_ai_record_reads()
 * @return string
 */
function ws_ai_record_note($type, $id, $fields, $reads)
{
    list($tool, $kind) = ws_ai_record_read_elsewhere()[(string) $type] ?? array('', '');
    $there = in_array($kind, (array) ($reads[$tool] ?? array()), true);

    return ($fields ? 'fields holds the fields a change card can set, not all this record keeps.' : 'This is not all this record keeps.')
        . ($there ? ' Read a figure or detail that is missing here with ' . $tool . ' (kind ' . $kind . ', id ' . (int) $id . ') before you answer.' : '')
        . ' Tell what you did not read as not read, never as something the record does not keep.';
}

/**
 * read_record's answer with the sentence beside it; a refusal, and an answer
 * that carries a note of its own, as they are. Pure.
 *
 * @param array  $present
 * @param string $type
 * @param int    $id
 * @param array  $reads ws_ai_record_reads()
 * @return array
 */
function ws_ai_record_noted($present, $type, $id, $reads)
{
    if (isset($present['error']) || isset($present['note'])) {
        return $present;
    }

    return $present + array('note' => ws_ai_record_note($type, $id, isset($present['fields']), $reads));
}
