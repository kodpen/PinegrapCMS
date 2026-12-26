<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the rows of the big list screens, one page at a time.
 *
 *   audit_log_changes          the changed fields of one audit trail line
 *   order_report_orders        the next orders of a group of the Order Report
 *                              (includes/fn/order_report_rows.php)
 *   list_table_rows            a batch of rows of a list drawn by the list
 *                              table driver (includes/fn/list_table.php):
 *                              the pages, users, contacts, submitted
 *                              forms and products lists, the Site Log, the
 *                              audit trail, the firewall log, the commission
 *                              lists and the mail queue
 *                              (pg_list_table_definitions()); with 'ids',
 *                              only the cells of the lazy columns named in
 *                              'shown', for rows already on screen; with
 *                              'ids' and 'whole', those rows read again
 *   list_table_sort            keeps the sort of a list the driver prints
 *                              whole (browser mode), set by a heading click
 *   list_table_export          "Export this view to Excel": a server list's
 *                              view (shown columns, filter, search, sort,
 *                              selection) as an .xlsx download, posted by
 *                              a hidden form (assets/js/pg_list_table.js)
 *   list_table_export_ticket   the same for a list printed whole: keeps the
 *                              shown columns and the ids of the rows in
 *                              their shown order under a ticket in the
 *                              session; the screen's second GET writes the
 *                              file (pg_list_view_export_printed())
 *
 * Each action answers behind the gate of the screen it pages.
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

// The audit trail's gate: validate_area_access($user, 'manager') and the
// trail's table, answered in JSON. Each action checks the form token itself.
function pg_panel_audit_log_gate()
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = validate_user();

    if ((int) $user['role'] > 2) {
        http_response_code(403);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (!pg_audit_ready()) {
        http_response_code(409);
        respond(array('status' => 'error', 'message' => lang('The database has not been upgraded yet. Run the software update first.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_list.php');
}

function pg_panel_audit_log_changes($request, $action)
{
    pg_panel_audit_log_gate();
    validate_token();

    $id = $request['id'] ?? '';
    $html = (is_scalar($id) && ctype_digit((string) $id)) ? pg_audit_list_line_changes((int) $id) : null;

    if ($html === false) {
        http_response_code(500);
        respond(array('status' => 'error', 'message' => lang('Query failed.')));
    }

    if ($html === null) {
        http_response_code(404);
        respond(array('status' => 'error', 'message' => lang('Not found')));
    }

    return array('status' => 'success', 'html' => $html);
}

function pg_panel_order_report_orders($request, $action)
{
    validate_user();
    validate_token();

    // The report's own gate (validate_ecommerce_report_access()), in JSON.
    // It shows every order of the shop, so no order is refused by itself.
    if (!USER_LOGGED_IN || ((USER_ROLE == 3) && !USER_MANAGE_ECOMMERCE_REPORTS)) {
        http_response_code(403);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report_rows.php');

    $ids = pg_list_table_ids($request['ids'] ?? null, pg_order_report_batch());

    if ($ids === null) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    $view = pg_order_report_rows_view($request);
    $orders = pg_order_report_read_orders($ids);
    $html = '';

    foreach ($ids as $id) {
        if (isset($orders[(int) $id])) {
            $html .= pg_order_report_order_row($orders[(int) $id], $view, pg_order_report_back($view['report']));
        }
    }

    return array('status' => 'success', 'html' => $html);
}

function pg_panel_list_table_rows($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // The general gate has checked the session (any_role). Each list's
    // source function is its screen's gate: it answers null for a user who
    // may not open the list.
    $user = validate_user();

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $definition = pg_list_table_definition($request['list'] ?? '');

    if ($definition === null) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/' . $definition['file']);

    $params = (isset($request['params']) && is_array($request['params'])) ? $request['params'] : array();
    $source = call_user_func($definition['source'], $user, $params);

    if (!is_array($source)) {
        http_response_code(403);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $source = pg_list_table_show($source, $request['shown'] ?? array());

    // Rows already on screen: after a column was shown their cells of it
    // alone, after their records changed the whole rows.
    if (isset($request['ids'])) {
        $ids = pg_list_table_ids($request['ids'], pg_list_table_lazy_max());

        if ($ids === null) {
            http_response_code(400);
            respond(array('status' => 'error', 'message' => lang('Invalid action.')));
        }

        // whole: the rows themselves, after their records changed.
        $answer = empty($request['whole']) ? pg_list_table_lazy_answer($source, $ids) : pg_list_table_again_answer($source, $ids);

        if ($answer === false) {
            http_response_code(500);
            respond(array('status' => 'error', 'message' => lang('Query failed.')));
        }

        return $answer;
    }

    $source = pg_list_table_apply_sort($source, $request['sort'] ?? '');
    pg_list_table_keep_sort($source);

    $after = (isset($request['after']) && is_string($request['after']) && ($request['after'] !== '')) ? $request['after'] : null;
    $page = pg_list_table_page($source, pg_list_table_search_terms($source, $request['search'] ?? ''), $after);

    if ($page === false) {
        http_response_code(500);
        respond(array('status' => 'error', 'message' => lang('Query failed.')));
    }

    return pg_list_table_answer($page, $source['columns']);
}

function pg_panel_list_table_sort($request, $action)
{
    // The general gate has checked the session (any_role). Nothing is read
    // here: the sort is only kept in the session, and the list's screen
    // checks it against its own columns when it reads it (pg_list_state()).
    validate_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    if (!pg_list_table_printed_sort($request['list'] ?? '', $request['sort'] ?? '')) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    return array('status' => 'success');
}

function pg_panel_list_table_export($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Built as list_table_rows: the general gate has checked the session
    // (any_role), the list's source function is its screen's gate.
    $user = validate_user();

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

    $asked = pg_list_view_export_request(is_array($request) ? $request : array(), time());
    $definition = ($asked === null) ? null : pg_list_table_definition($asked['list']);

    if ($definition === null) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/' . $definition['file']);

    $source = call_user_func($definition['source'], $user, $asked['params']);

    if (!is_array($source)) {
        http_response_code(403);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (!pg_list_table_exports($source)) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    // The sort is applied, not kept: the export changes nothing on the screen.
    $source = pg_list_table_show(pg_list_table_apply_sort($source, $asked['sort']), $asked['columns']);
    $scope = pg_list_view_export_scope($source, $asked['selection'], $asked['search']);
    $batch = pg_list_view_export_batch();
    $max = pg_list_view_export_max_rows();

    pg_time_limit(0);

    $first = pg_list_table_page($scope['source'], $scope['terms'], null, $batch);

    if ($first === false) {
        http_response_code(500);
        respond(array('status' => 'error', 'message' => lang('Query failed.')));
    }

    $too_many = pg_list_view_export_too_many((int) $first['total'], $max);

    if ($too_many !== null) {
        http_response_code(413);
        respond(array('status' => 'error', 'code' => 'too_many', 'message' => $too_many));
    }

    $columns = pg_list_view_export_columns($source['columns'], $asked['columns']);
    $path = pg_list_view_export_temp_path();
    $read = 0;
    $written = false;

    if ($path !== false) {
        $written = pg_list_view_export_write($scope['source'], $columns, function () use ($scope, $first, $batch, $max, &$read) {
            return pg_list_view_export_rows($scope['source'], $scope['terms'], $first, $batch, $max, $read);
        }, $path, $asked['title']);
    }

    // Never a short file: a failed walk or write, or a count that is not
    // the count read, sends the refusal instead.
    if (($written === false) || ($written !== $read)) {
        if ($path !== false) {
            @unlink($path);
        }

        http_response_code(500);
        respond(array('status' => 'error', 'message' => lang('The Excel file could not be written.')));
    }

    // A list that records its exports elsewhere too (the audit trail writes
    // its own line) is told once the file is whole.
    if (isset($source['exported']) && is_callable($source['exported'])) {
        call_user_func($source['exported'], $written, $asked['search']);
    }

    pg_list_view_export_send($path, $source['list'], $written);
}

function pg_panel_list_table_export_ticket($request, $action)
{
    // The general gate has checked the session (any_role). Nothing is read
    // here: the ticket only keeps what the browser shows, and the list's
    // screen, run again by a GET with its own gate and rights, writes the
    // rows it prints (pg_list_view_export_printed()).
    validate_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

    $asked = pg_list_view_export_ticket_request(is_array($request) ? $request : array());

    if (($asked === null) || !class_exists('ZipArchive')) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    $too_many = pg_list_view_export_too_many(count($asked['ids']), pg_list_view_export_max_ids());

    if ($too_many !== null) {
        http_response_code(413);
        respond(array('status' => 'error', 'code' => 'too_many', 'message' => $too_many));
    }

    if (!$asked['ids']) {
        http_response_code(400);
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    $ticket = bin2hex(random_bytes(16));
    $_SESSION['software']['list_view_export'] = pg_list_view_export_ticket_make($asked, $ticket, time());

    return array('status' => 'success', 'ticket' => $ticket);
}
