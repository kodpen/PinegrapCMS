<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what read_record says about the part of a record it leaves
 * out. Its answer holds the fields a change card can set, or only the
 * record's name and state, so an assistant took a figure that was missing
 * for one the record does not keep. The sentence names the tool that reads
 * the rest where the request has it (ai_reads.php, ai_module_reads.php).
 * The answers that are put together from the parts of a record (the text a
 * turn of an assistant job starts from, the record route Claude reads) take
 * an order's number and amounts from here too, by the same functions.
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

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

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
 * read_record's answer with the sentence beside it, and an order's with its
 * ship-by day while something of it waits to be sent; a refusal, and an answer
 * that carries a note of its own, as they are. Pure but for an order.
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

    if ((string) $type === 'order') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_orders.php');
        $present += array_filter(array('ship_by' => ws_watch_order_ship_by($id)));
    }

    return $present + array('note' => ws_ai_record_note($type, $id, isset($present['fields']), $reads));
}

/**
 * What read_record tells of an order beside its fields: the number its
 * screens and e-mails show, and the amounts of its Payment card. Nothing for
 * another record.
 *
 * @param array      $present a record read for the person who asks
 *                            (ws_ai_record_present()), so its number may be told
 * @param array|null $told ws_ai_money_record() of it, when read already
 * @return array order_number (null for a cart) and amounts; an empty list for no order
 */
function ws_ai_record_order_told($present, $told = null)
{
    $tag = (string) ($present['tag'] ?? '');

    if (isset($present['error']) || !preg_match('/^<#order:\d+>$/D', $tag)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_numbers.php');
    $numbered = ws_ai_record_numbered(array('order' => $tag), array('order' => true));

    return array(
        'order_number' => $numbered['order_number'] ?? null,
        'amounts'      => array_diff_key($told ?? ws_ai_money_record('order', $present), $present),
    );
}

/**
 * A record's fields as the text of a job's turn holds them, one a line: the
 * amounts written with their currency, an order's number first and its
 * amounts last. The minor units beside an amount are left out: a turn's text
 * holds what the record's screen shows. An invoice whose order waits for its
 * payment says so last, for a turn that changes no other record.
 *
 * @param string $type    the kind asked for, or its tag
 * @param array  $present ws_ai_record_present()
 * @return string
 */
function ws_ai_record_text($type, $present)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    $told = ws_ai_money_record($type, $present);
    $order = ws_ai_record_order_told($present, $told);
    $number = $order ? array('order_number' => $order['order_number'] ?? 'none, it is a cart') : array();

    $waiting = array();

    if (isset($present['order_waiting'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $named = is_string($present['order_waiting']);
        $waiting = array('order_waiting' => $named ? $present['order_waiting'] : 'true', 'order_waiting_note' => ws_erp_payment_waiting_note($named, 'turn'));
    }

    return ws_assist_fields_text($number + ($told['fields'] ?? array()) + array_filter($order['amounts'] ?? array(), 'is_string') + $waiting);
}
