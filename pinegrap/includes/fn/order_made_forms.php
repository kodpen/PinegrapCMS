<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order line and the form records it made
 * (pg_order_complete_line_form_create()) name each other:
 * forms.made_by_order_item_id. View Order names the records at their line,
 * Edit Submitted Form names the order, GET /orders/{id} and the submission's
 * answer carry the ids; each only for who may open the other. A record whose
 * column is 0 (every record there was before it) is named nowhere.
 *
 * forms.order_id is another thing: the order that pays the form's own fee
 * (form_payments.php).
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
 * Whether the column is there: orders complete and screens open before the
 * upgrade has run.
 *
 * @return bool
 */
function pg_order_made_forms_ready()
{
    return pg_schema_has('forms', 'made_by_order_item_id');
}

/**
 * How many records one line made.
 *
 * @param int $order_item_id
 * @return int
 */
function pg_order_made_forms_count($order_item_id)
{
    return pg_order_made_forms_ready()
        ? (int) db_value("SELECT COUNT(*) FROM forms WHERE made_by_order_item_id = '" . (int) $order_item_id . "'") : 0;
}

/**
 * The records the lines of one order made, in one read, that a person may
 * open: every one from the manager role up; below it, with the right to
 * manage forms, those of a form in a folder the person may edit, as Edit
 * Submitted Form opens them. A viewer without a role is shown none.
 *
 * @param int   $order_id
 * @param array $viewer id, role, manage_forms
 * @return array order item id => list of array(id, page_id, reference_code)
 */
function pg_order_made_forms($order_id, array $viewer)
{
    $all = is_numeric($viewer['role'] ?? null) && ((int) $viewer['role'] < 3);

    if ((!$all && empty($viewer['manage_forms'])) || !pg_order_made_forms_ready()) {
        return array();
    }

    $rows = (array) db_items(
        "SELECT forms.id, forms.page_id, forms.reference_code, forms.made_by_order_item_id AS line, page.page_folder
        FROM order_items
        INNER JOIN forms ON forms.made_by_order_item_id = order_items.id
        LEFT JOIN page ON page.page_id = forms.page_id
        WHERE order_items.order_id = '" . (int) $order_id . "'
        ORDER BY forms.id");

    $folders = ($all || !$rows || empty($viewer['id'])) ? array() : array_map('intval', (array) get_folders_that_user_has_access_to($viewer['id']));
    $lines = array();

    foreach ($rows as $row) {
        if ($all || in_array(pg_page_judged_folder($row['page_id'], $row['page_folder']), $folders, true)) {
            $lines[(int) $row['line']][] = array(
                'id'             => (int) $row['id'],
                'page_id'        => (int) $row['page_id'],
                'reference_code' => (string) $row['reference_code'],
            );
        }
    }

    return $lines;
}

/**
 * The part of a line's grey line on View Order that names its records, a
 * link each, the first ten of a line that made more. The order is read once,
 * whatever the number of its lines.
 *
 * @param int   $order_id
 * @param int   $order_item_id
 * @param array $viewer        pg_order_made_forms()
 * @return string '' when the line made none the person may open
 */
function pg_order_made_forms_line($order_id, $order_item_id, array $viewer)
{
    static $orders = array();

    $key = (int) $order_id . ' ' . (int) $viewer['id'];

    if (!isset($orders[$key])) {
        $orders[$key] = pg_order_made_forms($order_id, $viewer);
    }

    $links = array();

    foreach ($orders[$key][(int) $order_item_id] ?? array() as $form) {
        $links[] = '<a class="pg-link-secondary" href="edit_submitted_form.php?id=' . $form['id'] . '">' . h($form['reference_code']) . '</a>';
    }

    $more = count($links) - 10;

    return pg_order_view_line_meta_part(
        h((count($links) === 1) ? lang('Submitted form') : lang('Submitted forms')),
        implode(', ', array_slice($links, 0, 10)) . (($more > 0) ? ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($more)))) : ''));
}

/**
 * The link from a record to the order whose line made it, for a person who
 * may open orders. Where the buyer answered a form on that line, a sentence
 * says that the record is a copy: a name corrected here stays as it was on
 * the ticket and at the door.
 *
 * @param int   $form_id
 * @param array $viewer  role, manage_ecommerce
 * @return string '' when no order made the record, the order is gone or the
 *                person may not open it
 */
function pg_order_made_forms_order($form_id, array $viewer)
{
    if (((!is_numeric($viewer['role'] ?? null) || ((int) $viewer['role'] >= 3)) && empty($viewer['manage_ecommerce'])) || !pg_order_made_forms_ready()) {
        return '';
    }

    $order = db_item(
        "SELECT orders.id, orders.order_number,
            EXISTS (SELECT 1 FROM form_data WHERE form_data.order_item_id = order_items.id) AS answered
        FROM forms
        INNER JOIN order_items ON order_items.id = forms.made_by_order_item_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE forms.id = '" . (int) $form_id . "'");

    if (empty($order['id'])) {
        return '';
    }

    return '<a class="pg-link-secondary" href="view_order.php?id=' . (int) $order['id'] . '">'
        . h(lang(array('string' => 'Order #{var:1}', 'vars' => array($order['order_number'])))) . '</a>'
        . (!empty($order['answered'])
            ? '<div class="small fg-secondary">' . h(lang('The order keeps its own copy of these answers: correct it there as well.')) . '</div>'
            : '');
}

/**
 * made_submissions of the lines of GET /orders/{id}: only for a caller that
 * holds forms:read, and only records of forms its owner may open.
 *
 * @param int   $order_id
 * @param array $owner    whose rights the order is read with (api_reads_for()): id, role, manage_forms
 * @param array $scopes   the caller's scopes
 * @return array order item id => list of array(id, form_id)
 */
function pg_order_made_forms_api($order_id, array $owner, array $scopes)
{
    if (!api_has_scope($scopes, 'forms:read')) {
        return array();
    }

    return array_map(function ($forms) {
        return array_map(function ($form) {
            return array('id' => $form['id'], 'form_id' => $form['page_id']);
        }, $forms);
    }, pg_order_made_forms($order_id, $owner));
}

/**
 * The columns a submission's select adds for pg_order_made_forms_api_record(),
 * with their leading comma; '' before the upgrade.
 *
 * @return string
 */
function pg_order_made_forms_api_select()
{
    return pg_order_made_forms_ready()
        ? ", forms.made_by_order_item_id, (SELECT order_items.order_id FROM order_items WHERE order_items.id = forms.made_by_order_item_id) AS made_by_order_id,
            (SELECT orders.order_number FROM order_items INNER JOIN orders ON orders.id = order_items.order_id WHERE order_items.id = forms.made_by_order_item_id) AS made_by_order_number"
        : '';
}

/**
 * The order and the line that made a submission, for a caller that holds
 * orders:read; all null otherwise, and where the line is gone.
 *
 * @param array $row    a row of pg_order_made_forms_api_select()
 * @param array $scopes the caller's scopes
 * @return array made_by_order_id, made_by_order_number, made_by_order_item_id
 */
function pg_order_made_forms_api_record(array $row, array $scopes)
{
    $shown = ((int) ($row['made_by_order_id'] ?? 0) > 0) && api_has_scope($scopes, 'orders:read');

    return array(
        'made_by_order_id'      => $shown ? (int) $row['made_by_order_id'] : null,
        'made_by_order_number'  => ($shown && ((int) ($row['made_by_order_number'] ?? 0) > 0)) ? (string) $row['made_by_order_number'] : null,
        'made_by_order_item_id' => $shown ? (int) $row['made_by_order_item_id'] : null,
    );
}

/**
 * Takes the link off the records of lines about to be deleted; called before
 * the lines' rows go. The database may give a deleted line's id to a new
 * one, which would then name a record it never made. The records stay.
 *
 * @param string $column order_id for a whole order, id for one line
 * @param int    $id
 */
function pg_order_made_forms_forget($column, $id)
{
    if (!pg_order_made_forms_ready()) {
        return;
    }

    db("UPDATE forms INNER JOIN order_items ON order_items.id = forms.made_by_order_item_id SET forms.made_by_order_item_id = 0 WHERE order_items."
        . (($column === 'order_id') ? 'order_id' : 'id') . " = '" . (int) $id . "'");
}

/**
 * The records an order made that name no account, for the link that gives
 * them to the one it opened (form_record_account.php).
 *
 * @param int $order_id
 * @return int[] 0, keyed by forms.id
 */
function pg_order_made_forms_unnamed($order_id)
{
    if (!pg_order_made_forms_ready()) {
        return array();
    }

    $ids = (array) db_values(
        "SELECT forms.id FROM forms
        INNER JOIN order_items ON order_items.id = forms.made_by_order_item_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (forms.user_id = 0)");

    return array_fill_keys(array_map('intval', $ids), 0);
}
