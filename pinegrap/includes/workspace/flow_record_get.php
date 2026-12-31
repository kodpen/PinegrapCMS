<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the box of a flow that reads one record of the site (kind
 * record_get): an order, product, contact, booking, task, submitted form,
 * cart quote or ERP invoice named by its id or by one value of the run, read with the flow
 * owner's rights as they stand when the box runs. The kind is checked as the
 * change box checks it (ws_change_allowed()), a booking by the agenda's own
 * rule, a cart quote by the ecommerce right of its screens, an ERP invoice by
 * the right to read the ERP, the accountant's read-only one too; each record
 * again as it is read. It gives the boxes after it the record's
 * id, whether it was found (1 or 0) and the record's fields as values. A
 * record that is not there, or one out of the owner's reach, is no failure:
 * the box is done, found is 0 and every field is empty, so a later
 * condition decides, and a run tells nothing of a record it may not read.
 * With a form picked (page_id) the box also gives each answer of that form's
 * submission as a value of its own, and the row a table box adds from them
 * keeps the submission's link (ws_flow_form_answers_put()). An answer that
 * points at a record, a product or a page keeps its code or id, and the title
 * of what it names is a value beside it.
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
 * The kinds of record the box reads and the fields each gives: key =>
 * array(type, column, label). Types: text, number, money (minor units,
 * given in units with two decimals), bool (1 or 0), time (a unix time,
 * given as Y-m-d H:i), day (a DATE column, the zero date as none), answers
 * (a submitted form's answers, one "name: answer" a line). A column
 * starting with "__" is one ws_change_record() or this box's reader
 * (ws_step_record_get_read()) gives beside the row. A
 * card's digits, a booking's manage link and an address of a visitor's
 * machine are never fields; nor is a cart quote's link, kept as a hash.
 * Pure but for lang().
 *
 * @return array kind => label, fields
 */
function ws_flow_record_get_fields()
{
    return array(
        'order' => array('label' => lang('Order'), 'fields' => array(
            'order_number'   => array('text', 'order_number', lang('Order number')),
            'status'         => array('text', 'status', lang('Status')),
            'order_date'     => array('time', 'order_date', lang('Order date')),
            'total'          => array('money', 'total', lang('Total')),
            'amount_due'     => array('money', '__amount_due', lang('Amount still due')),
            'subtotal'       => array('money', 'subtotal', lang('Subtotal')),
            'tax'            => array('money', 'tax', lang('Tax')),
            'shipping'       => array('money', 'shipping', lang('Shipping')),
            'discount'       => array('money', 'discount', lang('Discount')),
            'currency'       => array('text', 'currency_code', lang('Currency')),
            'payment_method' => array('text', 'payment_method', lang('Payment method')),
            'first_name'     => array('text', 'billing_first_name', lang('First name')),
            'last_name'      => array('text', 'billing_last_name', lang('Last name')),
            'email'          => array('text', 'billing_email_address', lang('E-mail')),
            'company'        => array('text', 'billing_company', lang('Company')),
            'phone'          => array('text', 'billing_phone_number', lang('Phone')),
            'city'           => array('text', 'billing_city', lang('City')),
            'country'        => array('text', 'billing_country', lang('Country')),
            'contact_id'     => array('number', 'contact_id', lang('Contact')),
            'tax_exempt'     => array('bool', 'tax_exempt', lang('Tax exempt')),
            'po_number'      => array('text', 'po_number', lang('PO Number')),
            'custom_field_1' => array('text', 'custom_field_1', lang('Custom field 1')),
            'custom_field_2' => array('text', 'custom_field_2', lang('Custom field 2')),
            'own_sale'             => array('bool', '__own_sale', lang('A sale of its own')),
            'follows_kind'         => array('text', '__follows_kind', lang('Exchange or sent again')),
            'follows_order_number' => array('text', '__follows_order_number', lang('Follows order')),
            'return_paid'          => array('money', '__return_paid', lang('Covered by a return')),
        )),
        'product' => array('label' => lang('Product'), 'fields' => array(
            'name'              => array('text', 'name', lang('Name')),
            'short_description' => array('text', 'short_description', lang('Short description')),
            'price'             => array('money', 'price', lang('Price')),
            'enabled'           => array('bool', 'enabled', lang('On sale')),
            'track_stock'       => array('bool', 'inventory', lang('Track Inventory')),
            'quantity'          => array('number', 'inventory_quantity', lang('Quantity in stock')),
            'brand'             => array('text', 'brand', lang('Brand')),
            'gtin'              => array('text', 'gtin', lang('GTIN')),
            'mpn'               => array('text', 'mpn', lang('MPN')),
            'custom_field_1'    => array('text', 'custom_field_1', lang('Custom field 1')),
            'custom_field_2'    => array('text', 'custom_field_2', lang('Custom field 2')),
            'custom_field_3'    => array('text', 'custom_field_3', lang('Custom field 3')),
            'custom_field_4'    => array('text', 'custom_field_4', lang('Custom field 4')),
        )),
        'contact' => array('label' => lang('Contact'), 'fields' => array(
            'first_name'      => array('text', 'first_name', lang('First name')),
            'last_name'       => array('text', 'last_name', lang('Last name')),
            'company'         => array('text', 'company', lang('Company')),
            'title'           => array('text', 'title', lang('Title')),
            'email'           => array('text', 'email_address', lang('E-mail')),
            'opt_in'          => array('bool', 'opt_in', lang('Opt-In')),
            'phone'           => array('text', 'mobile_phone', lang('Mobile phone')),
            'business_phone'  => array('text', 'business_phone', lang('Business Phone')),
            'city'            => array('text', 'business_city', lang('City')),
            'country'         => array('text', 'business_country', lang('Country')),
            'lead_source'     => array('text', 'lead_source', lang('Lead Source')),
            'member_id'       => array('text', 'member_id', lang('Member ID')),
            'expiration_date' => array('day', 'expiration_date', lang('Expiration Date')),
        )),
        'booking' => array('label' => lang('Booking'), 'fields' => array(
            'name'       => array('text', 'name', lang('Name')),
            'email'      => array('text', 'email', lang('E-mail')),
            'phone'      => array('text', 'phone', lang('Phone')),
            'status'     => array('text', 'status', lang('Status')),
            'service'    => array('text', '__service_name', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
            'service_id' => array('number', 'service_id', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
            'staff_id'   => array('number', 'staff_id', lang('Staff member')),
            'resources'  => array('text', 'resources', lang('Room or device')),
            'start'      => array('time', 'start_at', lang('Start')),
            'end'        => array('time', 'end_at', lang('End')),
            'source'     => array('text', 'source', lang('Source')),
            'order_id'   => array('number', 'order_id', lang('Order')),
        )),
        'task' => array('label' => lang('Task'), 'fields' => array(
            'title'       => array('text', 'title', lang('Title')),
            'description' => array('text', 'description', lang('Description')),
            'status'      => array('text', 'status', lang('Status')),
            'priority'    => array('text', 'priority', lang('Priority')),
            'start_date'  => array('day', 'start_date', lang('Start date')),
            'due_date'    => array('day', 'due_date', lang('Due date')),
            'channel_id'  => array('number', 'channel_id', lang('Channel')),
            'creator_id'  => array('number', 'creator_id', lang('Created by')),
        )),
        'form' => array('label' => lang('Form'), 'fields' => array(
            'reference_code' => array('text', 'reference_code', lang('Reference code')),
            'complete'       => array('bool', 'complete', lang('Complete')),
            'page_id'        => array('number', 'page_id', lang('Form')),
            'contact_id'     => array('number', 'contact_id', lang('Contact')),
            'submitted'      => array('time', 'submitted_timestamp', lang('Submitted')),
            'answers'        => array('answers', '__answers', lang('Answers')),
        )),
        // A cart quote's state as its list reads it now (an open quote past
        // its last day is expired), and the contact's name as its tag shows
        // it to the same right.
        'cart_quote' => array('label' => lang('Cart quote'), 'fields' => array(
            'status'      => array('text', '__state', lang('Status')),
            'ordered'     => array('bool', '__ordered', lang('Order placed')),
            'order_id'    => array('number', 'order_id', lang('Order')),
            'lines'       => array('number', '__lines', lang('Products')),
            'valid_until' => array('time', 'valid_until', lang('Valid until')),
            'created_at'  => array('time', 'created_at', lang('Created')),
            'created_by'  => array('number', 'created_by', lang('Created by')),
            'contact_id'  => array('number', 'contact_id', lang('Contact')),
            'first_name'  => array('text', '__first_name', lang('First name')),
            'last_name'   => array('text', '__last_name', lang('Last name')),
            'company'     => array('text', '__company', lang('Company')),
        )),
        // Sales and purchases, invoices and returns are kept in one table:
        // which of them it is stands beside the amounts, so a list or a sum
        // can keep them apart.
        'erp_invoice' => array('label' => lang('ERP invoice'), 'fields' => array(
            'number'      => array('text', 'full_number', lang('Invoice number')),
            'account'     => array('text', 'account_title', lang('Account')),
            'account_id'  => array('number', 'account_id', lang('Account id')),
            'direction'   => array('text', 'direction', lang('Direction')),
            'document'    => array('text', 'doc_type', lang('Document type')),
            'status'      => array('text', 'status', lang('Status')),
            'issue_date'  => array('day', 'issue_date', lang('Issue date')),
            'due_date'    => array('day', 'due_date', lang('Due date')),
            'total'       => array('money', 'grand_total', lang('Total')),
            'open_amount' => array('money', '__open', lang('Open amount')),
            'currency'    => array('text', 'currency', lang('Currency')),
        )),
    );
}

/**
 * The words of an ERP invoice's fixed fields. Pure but for lang().
 *
 * @param string $field direction, document or status
 * @return string[] stored value => label
 */
function ws_flow_record_get_invoice_words($field)
{
    if ($field === 'direction') {
        return array('sales' => lang('Sales'), 'purchase' => lang('Purchase'));
    }

    if ($field === 'document') {
        return array('invoice' => lang('Invoice'), 'return' => lang('Return'), 'proforma' => lang('Proforma'));
    }

    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

    return erp_invoice_status_labels();
}

/**
 * What is still open on an ERP invoice (alias i) today, as SQL: its total
 * less what was paid and what its live returns gave back, each dated up to
 * today, as the overdue reminder reads it (pg_erp_overdue_where_sql(),
 * erp_aging_invoices()). A cheque dated ahead leaves it open until its day.
 * Nothing is open on a draft, a cancelled invoice, a return and a proforma.
 *
 * @param string $today Y-m-d
 * @return string
 */
function ws_flow_record_get_invoice_open_sql($today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $today = pg_erp_overdue_day($today);

    return "(CASE WHEN i.doc_type <> 'invoice' OR i.status IN ('draft', 'cancelled') THEN 0 ELSE GREATEST(0, i.grand_total"
        . " - " . pg_erp_settled_sql('e.invoice_id = i.id', $today)
        . " - (SELECT COALESCE(SUM(back.grand_total), 0) FROM erp_invoices AS back WHERE back.parent_invoice_id = i.id"
        . " AND back.doc_type = 'return' AND back.status <> 'cancelled' AND back.issue_date <= '" . $today . "')) END)";
}

/**
 * The values one kind of record gives beside record_id and found, as
 * ws_step_outputs() declares them: money and yes/no are numbers, an amount
 * in the shop's own currency marked money. Pure but for lang().
 *
 * @param string  $kind
 * @param array[] $fields the picked form's, ws_flow_form_answer_fields()
 * @return array[] key, type, label, values (a stored code: code => name),
 *                 money (true, on an amount in the shop's currency only)
 */
function ws_flow_record_get_outputs($kind, $fields = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_code_names.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');
    $codes = ws_flow_code_record_fields($kind);
    $money = ws_change_currency_read_money((string) $kind);
    $out = array();

    foreach ((ws_flow_record_get_fields()[(string) $kind]['fields'] ?? array()) as $key => $field) {
        $out[] = array('key' => $key, 'type' => in_array($field[0], array('number', 'money', 'bool'), true) ? 'number' : 'text', 'label' => $field[2])
            + (isset($codes[$key]) ? array('values' => ws_flow_code_names($codes[$key])) : array())
            + (in_array((string) $key, $money, true) ? array('money' => true) : array());

        // A stored code's name, for a text.
        if (isset($codes[$key])) {
            $out[] = array('key' => $key . '_text', 'type' => 'text', 'label' => lang(array('string' => '{var:1}, in words', 'vars' => $field[2])));
        }
    }

    return array_merge($out, ws_flow_form_answer_outputs($fields));
}

/**
 * Minor units as units with two decimals and a point, as a value of a run
 * is compared and worked out ("12.50"). Pure.
 *
 * @param mixed $minor
 * @return string
 */
function ws_flow_record_get_money($minor)
{
    $minor = is_numeric($minor) ? (int) round((float) $minor) : 0;
    $sign = ($minor < 0) ? '-' : '';
    $minor = abs($minor);

    return $sign . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * What a box that reads a record gives, from the record read: its id,
 * found 1 and each field as the text it fills in; for no record, no id,
 * found 0 and every field empty. Pure.
 *
 * @param string     $kind
 * @param array|null $row    the record's row with its id, null for none; a
 *                           submission's answers of the picked form under
 *                           __form_answers (field id => list of stored values)
 *                           and the titles of what they point at under
 *                           __form_titles (field id => text)
 * @param array[]    $fields the picked form's, ws_flow_form_answer_fields()
 * @return array record_id, found, then the kind's fields, then the answers
 */
function ws_step_record_get_data($kind, $row, $fields = array())
{
    $found = is_array($row);
    $out = array('record_id' => $found ? (int) ($row['id'] ?? 0) : 0, 'found' => $found ? 1 : 0);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_code_names.php');
    $codes = ws_flow_code_record_fields($kind);

    foreach ((ws_flow_record_get_fields()[(string) $kind]['fields'] ?? array()) as $key => $field) {
        $raw = $found ? ($row[$field[1]] ?? null) : null;
        $raw = pg_privacy_is_person_token($raw) ? pg_privacy_shown_address($raw) : $raw;

        if (!$found || ($raw === null)) {
            $out += array($key => '') + (isset($codes[$key]) ? array($key . '_text' => '') : array());
            continue;
        }

        switch ($field[0]) {
            case 'money':
                $out[$key] = ws_flow_record_get_money($raw);
                break;

            case 'bool':
                $out[$key] = ((int) $raw === 1) ? '1' : '0';
                break;

            case 'number':
                $out[$key] = (string) (int) $raw;
                break;

            case 'time':
                $out[$key] = ((int) $raw > 0) ? date('Y-m-d H:i', (int) $raw) : '';
                break;

            case 'day':
                $raw = trim((string) $raw);
                $out[$key] = (($raw === '') || (strpos($raw, '0000-00-00') === 0)) ? '' : substr($raw, 0, 10);
                break;

            case 'answers':
                $lines = array();

                foreach ((array) $raw as $name => $answer) {
                    $lines[] = $name . ': ' . trim((string) preg_replace('/\s+/u', ' ', (string) $answer));
                }

                $out[$key] = implode("\n", $lines);
                break;

            default:
                $out[$key] = trim(str_replace("\r\n", "\n", (string) $raw));
        }

        if (isset($codes[$key])) {
            $out[$key . '_text'] = (string) (ws_flow_code_names($codes[$key])[$out[$key]] ?? $out[$key]);
        }
    }

    foreach ($fields as $id => $field) {
        $out['form_answer_' . $id] = ws_flow_form_answer_text($field, $found ? (array) ($row['__form_answers'][$id] ?? array()) : array());

        // Where no title may be told, the stored value stands in its place.
        if (!empty($field['reference'])) {
            $out['form_answer_' . $id . '_title'] = ($found && isset($row['__form_titles'][$id])) ? (string) $row['__form_titles'][$id] : $out['form_answer_' . $id];
        }
    }

    return $out;
}

/**
 * May this person read records of this kind at all, as the change box
 * would let them change one (ws_change_allowed() without a record), and a
 * booking where the agenda shows them one (pg_booking_agenda_user_scope())?
 *
 * @param array  $viewer
 * @param string $kind
 * @return bool
 */
function ws_step_record_get_kind_allowed($viewer, $kind)
{
    if (!is_array($viewer) || !isset(ws_flow_record_get_fields()[$kind])) {
        return false;
    }

    if ($kind === 'booking') {
        if (empty($viewer['member']) || !function_exists('pg_booking_ready') || !pg_booking_ready()) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

        return pg_booking_agenda_user_scope(array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role'])) !== false;
    }

    // No change kind: the cart quote screens' right, where e-commerce runs
    // and the tables are there.
    if ($kind === 'cart_quote') {
        return !empty($viewer['ecommerce']) && defined('ECOMMERCE') && (ECOMMERCE === true)
            && function_exists('pg_cart_quotes_ready') && pg_cart_quotes_ready();
    }

    // Reading, so the accountant's read-only right is enough, as on the
    // ERP's own screens.
    if ($kind === 'erp_invoice') {
        return !empty($viewer['erp']) && defined('ERP_ENABLED') && ERP_ENABLED;
    }

    return ws_change_allowed($viewer, $kind);
}

/**
 * Checks a box that reads a record with somebody's rights, the owner as
 * they publish and again each time the box runs: a kind they may read and
 * a record named by its id or by one value alone. A record that is not
 * there or out of reach is found as the box runs: it reads none.
 *
 * @param array $viewer the flow's owner
 * @param array $config ws_step_config_normalize('record_get')
 * @return array ok, error, paused, action (type, record, label, id, page_id)
 */
function ws_step_record_get_check($viewer, $config)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'paused' => false, 'action' => null);
    };

    $kind = (string) ($config['record'] ?? '');

    if (!ws_step_record_get_kind_allowed($viewer, $kind)) {
        return $refuse(ws_flow_list_refusal($viewer, 'reads', $kind) ?: lang('Choose a kind of record you may read.'));
    }

    $page_id = ($kind === 'form') ? (int) ($config['page_id'] ?? 0) : 0;

    if (($page_id > 0) && !ws_flow_form_answer_forms($viewer, $page_id)) {
        return $refuse(lang('Choose a form whose submissions you may read.'));
    }

    $id = (string) ($config['id'] ?? '');

    if (!ws_step_row_names_row($id)) {
        return $refuse(lang('Name the record by its id or by one value, such as {{trigger.record_id}}.'));
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => array(
        'type'   => 'record_get',
        'record' => $kind,
        'label'  => (string) ws_flow_record_get_fields()[$kind]['label'],
        'id'     => $id,
        'page_id' => $page_id,
    ));
}

/**
 * One record as the box reads it, with the owner's reach asked for this
 * record: what ws_change_allowed() lets them change (a contact of their
 * groups, a form in a folder they edit, a task they may change), a booking
 * on their agenda. Null for a record that is not there and for one out of
 * reach alike.
 *
 * @param array  $owner
 * @param string $kind
 * @param int    $id
 * @return array|null the row, its id under id
 */
function ws_step_record_get_read($owner, $kind, $id)
{
    if ((int) $id <= 0) {
        return null;
    }

    if ($kind === 'booking') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

        $row = db_item("SELECT b.*, s.name AS __service_name" . pg_booking_row_took_sql('b') . "
            FROM bookings b
            LEFT JOIN booking_services s ON s.id = b.service_id
            WHERE b.id = '" . (int) $id . "' AND b.status <> 'held'
            LIMIT 1");
        $scope = pg_booking_agenda_user_scope(array('id' => (int) $owner['id'], 'role' => (int) $owner['role']));

        return (is_array($row) && pg_booking_agenda_scope_allows($scope, (int) $row['staff_id'])) ? pg_booking_rows_took(array($row))[0] : null;
    }

    if ($kind === 'cart_quote') {
        if (!ws_step_record_get_kind_allowed($owner, $kind)) {
            return null;
        }

        // Named columns only: the link's hash and hint never leave the row.
        $row = db_item("SELECT q.id, q.contact_id, q.valid_until, q.status, q.order_id, q.created_by, q.created_at,
                c.first_name AS __first_name, c.last_name AS __last_name, c.company AS __company,
                (SELECT COUNT(*) FROM cart_quote_items AS i WHERE i.cart_quote_id = q.id) AS __lines
            FROM cart_quotes AS q
            LEFT JOIN contacts AS c ON c.id = q.contact_id" . pg_contact_since_sql('cart_quotes', null, 'q') . "
            WHERE q.id = '" . (int) $id . "'
            LIMIT 1");

        return is_array($row) ? ws_step_record_get_cart_quote_row($row, time()) : null;
    }

    if ($kind === 'erp_invoice') {
        if (!ws_step_record_get_kind_allowed($owner, $kind)) {
            return null;
        }

        $row = db_item("SELECT i.id, i.full_number, i.account_title, i.account_id, i.direction, i.doc_type, i.status, i.issue_date, i.due_date,
                i.grand_total, i.currency, " . ws_flow_record_get_invoice_open_sql(date('Y-m-d')) . " AS __open
            FROM erp_invoices AS i
            WHERE i.id = '" . (int) $id . "'
            LIMIT 1");

        return is_array($row) ? $row : null;
    }

    if (!ws_change_allowed($owner, $kind, (int) $id)) {
        return null;
    }

    $row = ws_change_record($kind, (int) $id);

    return is_array($row) ? (($kind === 'order') ? ws_step_record_get_order_row($owner, $row) : $row) : null;
}

/**
 * An order's row with what it says of the order it follows: whether it is a
 * sale of its own, else its kind, the other order's number where the owner
 * may read that order, what a return paid of it, and what its buyer still
 * has to pay.
 *
 * @param array $owner
 * @param array $row orders row
 * @return array
 */
function ws_step_record_get_order_row($owner, $row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');

    $of = (int) ($row['follows_order_id'] ?? 0);

    return $row + array(
        '__own_sale'             => pg_order_is_own_sale($row) ? 1 : 0,
        '__follows_kind'         => (string) ($row['follows_kind'] ?? ''),
        '__follows_order_number' => (($of > 0) && ws_change_allowed($owner, 'order', $of))
            ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . $of . "'") : '',
        '__return_paid'          => max(0, (int) ($row['return_paid'] ?? 0)),
        '__amount_due'           => pg_order_amount_due($row),
    );
}

/**
 * A cart quote's row as the box gives it: its state now
 * (pg_cart_quote_state(), an open quote past valid_until expired) and
 * whether it was ordered. Pure.
 *
 * @param array $row cart_quotes row
 * @param int   $now
 * @return array the row with __state and __ordered
 */
function ws_step_record_get_cart_quote_row($row, $now)
{
    $row['__state'] = pg_cart_quote_state($row, $now);
    $row['__ordered'] = ($row['__state'] === 'ordered') ? 1 : 0;

    return $row;
}

/**
 * Reads the record a box names, with the flow owner's rights checked
 * (ws_step_record_get_check()). The id text is filled in already: one that
 * names no record, no id at all or a record out of reach reads nothing,
 * and the box is done with found 0. So is a submission of another form than
 * the picked one. Answers past what a run keeps of one box fail it: one
 * left out without a word would be copied as empty.
 *
 * @param array $owner  the flow's owner, checked
 * @param array $action ws_step_record_get_check(), filled
 * @return array ok, text, record_id, data
 */
function ws_step_record_get_do($owner, $action)
{
    $kind = (string) $action['record'];
    // A value filled in as JSON text keeps its quotes.
    $id = ws_step_row_id(trim((string) $action['id'], " \""));
    $row = ws_step_record_get_read($owner, $kind, $id);
    $page_id = ($kind === 'form') ? (int) ($action['page_id'] ?? 0) : 0;
    $fields = ws_flow_form_answer_fields($page_id);

    // The change box's own list holds only the answers it may rewrite; a
    // reader gets the choices, boxes and dates too.
    if (($kind === 'form') && ($row !== null)) {
        $own = ws_flow_form_answer_fields((int) $row['page_id']);
        $stored = ws_flow_form_answer_rows($id);
        $titles = ws_flow_form_answer_titles($owner, $own, $stored);
        $row['__answers'] = ws_flow_form_answers_named($own, $stored, $titles);
    }

    if (($page_id > 0) && ($row !== null)) {
        if ((int) $row['page_id'] === $page_id) {
            $row['__form_answers'] = $stored;
            $row['__form_titles'] = $titles;
        } else {
            $row = null;
        }
    }

    $data = ws_step_record_get_data($kind, $row, $fields);

    if (($page_id > 0) && !ws_flow_form_answers_fit($data)) {
        // The one text of all answers says nothing the others do not.
        $data['answers'] = '';

        // Long titles never fail a box whose answers fit without them.
        if (!ws_flow_form_answers_fit($data) && ($row !== null)) {
            $data = array('answers' => '') + ws_step_record_get_data($kind, array('__form_titles' => array()) + $row, $fields);
        }

        if (!ws_flow_form_answers_fit($data)) {
            return array('ok' => false, 'text' => lang('The answers of the submission are too long for a flow to carry: nothing was read.'), 'record_id' => 0, 'data' => array());
        }
    }

    return array(
        'ok'        => true,
        'text'      => ($row !== null)
            ? lang(array('string' => 'Read the record {var:1} ({var:2}).', 'vars' => array($id, (string) $action['label'])))
            : lang(array('string' => 'No such record ({var:1}) was found: nothing was read.', 'vars' => (string) $action['label'])),
        'record_id' => (int) $data['record_id'],
        'data'      => $data,
    );
}

/**
 * What a box that reads a record does, in words. Pure but for lang().
 *
 * @param array $action ws_step_record_get_check()
 * @return string
 */
function ws_step_record_get_text($action)
{
    return lang(array('string' => 'Reads a record ({var:1}).', 'vars' => (string) ($action['label'] ?? '')));
}

/**
 * The kinds a person may build the box on, for the canvas: each with its
 * label and the values it gives; the submitted form also with the forms the
 * person may pick and the words of their field.
 *
 * @param array $viewer
 * @return array[] kind, label, outputs; forms, words (the submitted form's)
 */
function ws_flow_record_get_kinds($viewer)
{
    $out = array();

    foreach (ws_flow_record_get_fields() as $kind => $info) {
        if (ws_step_record_get_kind_allowed($viewer, $kind)) {
            $out[] = array('kind' => $kind, 'label' => (string) $info['label'], 'outputs' => ws_flow_record_get_outputs($kind))
                + (($kind === 'form') ? array('forms' => ws_flow_form_answer_forms($viewer), 'words' => ws_flow_form_answer_words()) : array());
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The answers of a picked form, each a value of its own
   --------------------------------------------------------------------------- */

/**
 * The fields of a form whose answers a box gives, in the form's order:
 * every type but a file, a signature and an information block, and but a
 * collection's child rows, which are records of their own.
 *
 * @param int $page_id the form's page, 0 for none
 * @return array[] field id => ws_flow_form_answer_field()
 */
function ws_flow_form_answer_fields($page_id)
{
    static $read = array();

    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return array();
    }

    if (!isset($read[$page_id])) {
        $read[$page_id] = ws_flow_form_answer_fields_of(array($page_id))[$page_id] ?? array();
    }

    return $read[$page_id];
}

/**
 * ws_flow_form_answer_fields() of several forms, read at once.
 *
 * @param int[] $page_ids
 * @return array page id => field id => ws_flow_form_answer_field()
 */
function ws_flow_form_answer_fields_of($page_ids)
{
    $page_ids = array_filter(array_map('intval', (array) $page_ids));
    $rows = array();

    if (empty($page_ids)) {
        return array();
    }

    foreach ((array) db_items("SELECT * FROM form_fields WHERE page_id IN (" . implode(',', $page_ids) . ") ORDER BY sort_order, id") as $row) {
        $rows[(int) $row['page_id']][] = $row;
    }

    return array_map('ws_flow_form_answer_fields_pick', $rows);
}

/**
 * The fields of one form a box gives, each under a name of its own: the
 * field's label, its name without one; a label met before gets the field's
 * name, or a number, behind it. Pure.
 *
 * @param array[] $rows form_fields rows in the form's order
 * @return array[] field id => id, name, label, type, kind (number for a number), several, html,
 *                 reference (what it points at, pg_submitted_form_reference_kinds(), null for nothing),
 *                 earlier (the values its options had before), other (the texts of its "Other" option)
 */
function ws_flow_form_answer_fields_pick($rows)
{
    $out = array();
    $seen = array();

    foreach ($rows as $row) {
        $kind = (string) ($row['collection_kind'] ?? '');

        if (in_array((string) $row['type'], array('information', 'file upload', 'signature'), true) || in_array($kind, array('image', 'rows'), true)) {
            continue;
        }

        $name = trim((string) $row['name']);
        $label = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $row['label']), ENT_QUOTES, 'UTF-8')));
        // "First name:" of a drawn form is First name in a list.
        $label = rtrim($label, ': ');
        $label = ($label !== '') ? $label : (($name !== '') ? $name : '#' . (int) $row['id']);
        $shown = $label;

        if (isset($seen[$shown]) && ($name !== '') && (mb_strtolower($name) !== mb_strtolower($label))) {
            $shown = $label . ' (' . $name . ')';
        }

        for ($n = 2; isset($seen[$shown]); $n++) {
            $shown = $label . ' (' . $n . ')';
        }

        $seen[$shown] = true;
        $other = pg_cf_field_other($row);
        $design = function_exists('pg_cf_field_kind') ? (string) (pg_cf_field_kind($row)['is'] ?? '') : '';

        $out[(int) $row['id']] = array(
            'id'      => (int) $row['id'],
            'name'    => $name,
            'label'   => $shown,
            'type'    => (string) $row['type'],
            'kind'    => (($kind === 'number') || in_array($design, array('rating', 'scale'), true)) ? 'number' : '',
            'several' => ((string) $row['type'] === 'check box') || (((string) $row['type'] === 'pick list') && ((int) ($row['multiple'] ?? 0) === 1)),
            'html'    => ((string) $row['type'] === 'text area') && ((int) ($row['wysiwyg'] ?? 0) === 1),
            'reference' => (in_array($kind, array('reference', 'product', 'page'), true) && (pg_coll_field_kind($kind, (string) $row['type']) !== ''))
                ? array('kind' => $kind, 'reference_page_id' => (int) ($row['reference_page_id'] ?? 0)) : null,
            'earlier' => array_map('strval', array_keys(pg_cf_option_earlier($row))),
            'other'   => ($other !== null) ? pg_cf_other_labels($other) : array(),
        );
    }

    return $out;
}

/**
 * The values the fields give: form_answer_<field id>, so a renamed field
 * keeps its value and two of one name are two; beside one that points at a
 * record, a product or a page, form_answer_<field id>_title, the title of
 * what it names. Pure but for lang().
 *
 * @param array[] $fields ws_flow_form_answer_fields()
 * @return array[] key, type, label
 */
function ws_flow_form_answer_outputs($fields)
{
    $out = array();

    foreach ((array) $fields as $id => $field) {
        $out[] = array('key' => 'form_answer_' . (int) $id, 'type' => ($field['kind'] === 'number') ? 'number' : 'text', 'label' => (string) $field['label']);

        if (!empty($field['reference'])) {
            $out[] = array('key' => 'form_answer_' . (int) $id . '_title', 'type' => 'text', 'label' => lang(array('string' => '{var:1} (title)', 'vars' => (string) $field['label'])));
        }
    }

    return $out;
}

/**
 * The stored values of a submission by field.
 *
 * @param int $form_id
 * @return array field id => list of stored values, in the order kept
 */
function ws_flow_form_answer_rows($form_id)
{
    $out = array();

    foreach ((array) db_items("SELECT form_field_id, data FROM form_data WHERE form_id = '" . (int) $form_id . "' ORDER BY id") as $row) {
        $out[(int) $row['form_field_id']][] = (string) $row['data'];
    }

    return $out;
}

/**
 * An answer as the text it fills in: a date as Y-m-d, a date and time as
 * Y-m-d H:i, a time as H:i, a formatted text as plain text with the whole
 * address of each link, several choices as "A, B". Words given before the
 * field became a date or a time stay as they are.
 *
 * @param array    $field  ws_flow_form_answer_fields()
 * @param string[] $values its stored values
 * @return string
 */
function ws_flow_form_answer_text($field, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $out = array();

    foreach ($values as $value) {
        $value = trim(str_replace("\r\n", "\n", (string) $value));

        if (in_array($field['type'], array('date', 'date and time'), true)) {
            $value = (strpos($value, '0000-00-00') === 0) ? '' : $value;

            if (preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}(?::\d{2})?)?$/D', $value)) {
                $value = substr($value, 0, ($field['type'] === 'date') ? 10 : 16);
            }
        } elseif ($field['type'] === 'time') {
            $value = preg_match('/^\d{2}:\d{2}:\d{2}$/D', $value) ? substr($value, 0, 5) : $value;
        } elseif (!empty($field['html'])) {
            $value = pg_form_rich_answer_text($value);
        }

        if ($value !== '') {
            $out[] = $value;
        }
    }

    return implode(', ', $out);
}

/**
 * The titles of what a submission's answers point at, as the flow's owner
 * may read them: what everyone may open, a record they may edit and a page
 * they may view. A code or an id stands where there is none to tell.
 *
 * @param array   $owner  the flow's owner
 * @param array[] $fields ws_flow_form_answer_fields()
 * @param array   $values ws_flow_form_answer_rows()
 * @return string[] field id => titles, for the answered fields that point at something
 */
function ws_flow_form_answer_titles($owner, $fields, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');

    $may_read = function ($what, $id) use ($owner) {
        return ($what === 'record') ? ws_change_allowed($owner, 'form', $id)
            : pg_folder_view_access($id, array('signed_in' => true, 'id' => (int) $owner['id'], 'role' => (int) $owner['role']));
    };
    $out = array();

    foreach ($fields as $id => $field) {
        if (!empty($field['reference']) && !empty($values[$id])) {
            $out[$id] = pg_form_reference_titles($field['reference'], $values[$id], $may_read);
        }
    }

    return $out;
}

/**
 * A submission's answers under their fields' names, for the one text of all
 * answers: an unanswered field is there and empty, a field without a name is
 * left out, the first of two of one name counts. An answer that points at a
 * record reads "code (title)". Pure.
 *
 * @param array[]  $fields ws_flow_form_answer_fields()
 * @param array    $values ws_flow_form_answer_rows()
 * @param string[] $titles ws_flow_form_answer_titles()
 * @return string[] field name => text
 */
function ws_flow_form_answers_named($fields, $values, $titles = array())
{
    $out = array();

    foreach ($fields as $id => $field) {
        $name = (string) $field['name'];

        if (($name !== '') && !isset($out[$name])) {
            $out[$name] = ws_flow_form_answer_text($field, (array) ($values[$id] ?? array()));

            if (($out[$name] !== '') && isset($titles[$id]) && ($titles[$id] !== $out[$name])) {
                $out[$name] .= ' (' . $titles[$id] . ')';
            }
        }
    }

    return $out;
}

/**
 * Do the values of a box fit what a run keeps of it? ws_flow_result_pack()
 * would leave the longest out. Room is left for the box's sentence. Pure.
 *
 * @param array $data
 * @return bool
 */
function ws_flow_form_answers_fit($data)
{
    return strlen((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)) <= WS_FLOW_RESULT_BYTES - 2000;
}

/**
 * The forms a person may pick, by name: those on a page whose folder they
 * may edit, as each submission is asked (ws_change_allowed()). Of two forms
 * of one name each carries its page's name.
 *
 * @param array $viewer
 * @param int   $page_id only this one, 0 for all
 * @return array[] id (the page), name, outputs (ws_flow_form_answer_outputs(); none when one form is asked for)
 */
function ws_flow_form_answer_forms($viewer, $page_id = 0)
{
    $rows = array();
    $times = array();

    foreach ((array) db_items("SELECT c.page_id, c.form_name, p.page_name, p.page_folder
        FROM custom_form_pages c
        INNER JOIN page p ON p.page_id = c.page_id
        " . (((int) $page_id > 0) ? "WHERE c.page_id = '" . (int) $page_id . "'" : '') . "
        ORDER BY c.form_name, p.page_name") as $row) {
        if (pg_page_person_edit_access($row['page_id'], $row['page_folder'], $viewer['id'], $viewer['role'])) {
            $row['own'] = pg_row_own_name((string) $row['page_name'], $row['page_id']);
            $row['name'] = (trim((string) $row['form_name']) !== '') ? trim((string) $row['form_name']) : $row['own'];
            $times[$row['name']] = ($times[$row['name']] ?? 0) + 1;
            $rows[] = $row;
        }
    }

    $fields = ((int) $page_id > 0) ? array() : ws_flow_form_answer_fields_of(array_column($rows, 'page_id'));
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'id'      => (int) $row['page_id'],
            'name'    => $row['name'] . ((($times[$row['name']] > 1) && ($row['own'] !== $row['name'])) ? ' (' . $row['own'] . ')' : ''),
            'outputs' => ws_flow_form_answer_outputs($fields[(int) $row['page_id']] ?? array()),
        );
    }

    return $out;
}

/**
 * The words of the form's field and of the link a new row keeps, for the
 * canvas. Pure but for lang().
 *
 * @return string[]
 */
function ws_flow_form_answer_words()
{
    return array(
        'form'    => lang('Form'),
        'none'    => lang('No form picked'),
        'help'    => lang('With a form picked, each of its answers is a value of its own for the boxes after this one. Only that form\'s submissions are then read.'),
        'link'    => lang(array('string' => 'The column “{var:1}” keeps the link to the submission the answers come from. Each answer goes in as written there: 12.50 is an amount, not minor units.', 'vars' => '%s')),
        'no_link' => lang('A row made from a form\'s answers keeps the link to the submission: the table needs an empty record link column that takes submitted forms.'),
    );
}

/* ---------------------------------------------------------------------------
   The answers in a table's row
   --------------------------------------------------------------------------- */

/**
 * The boxes whose answers a text reads, straight or through derived value
 * boxes: {{node.<box>.form_answer_<field id>}}, and the one text of all
 * answers of a box with a form picked. Without the graph's boxes only the
 * first is known. Pure.
 *
 * @param string  $text
 * @param array[] $nodes node id => box
 * @param array   $seen  value boxes looked at already
 * @return string[] box ids
 */
function ws_flow_form_answer_boxes($text, $nodes = array(), $seen = array())
{
    $out = array();

    preg_match_all(WS_STEP_VALUE_PATTERN, (string) $text, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $box = (string) ($match[1] ?? '');
        $node = $nodes[$box] ?? null;

        if ($box === '') {
            continue;
        }

        if ($node && ($node['kind'] === 'value')) {
            if (!isset($seen[$box])) {
                $config = (array) $node['config'];
                $inner = implode(' ', array_map('strval', array($config['a'] ?? '', $config['b'] ?? '', $config['c'] ?? '')));
                $out = array_merge($out, ws_flow_form_answer_boxes($inner, $nodes, $seen + array($box => true)));
            }
        } elseif ($node && (($node['kind'] !== 'record_get') || empty($node['config']['page_id']))) {
            continue;
        } elseif ((strpos($match[2], 'form_answer_') === 0) || ($node && ($match[2] === 'answers'))) {
            $out[] = $box;
        }
    }

    return array_values(array_unique($out));
}

/**
 * The record link columns a new row may keep a submission's link in: empty
 * in the box's cells and taking submitted forms, those that take nothing
 * else first. Pure.
 *
 * @param array $columns column id => column, ws_wtable_columns()
 * @param array $cells   the box's cells
 * @return string[] column ids
 */
function ws_flow_form_answer_link_columns($columns, $cells)
{
    $own = array();
    $any = array();

    foreach ($columns as $id => $column) {
        $kinds = (array) ($column['options']['kinds'] ?? array());

        if (((string) $column['type'] !== 'link') || isset($cells[(string) $id]) || (!empty($kinds) && !in_array('form', $kinds, true))) {
            continue;
        }

        if (count($kinds) === 1) {
            $own[] = (string) $id;
        } else {
            $any[] = (string) $id;
        }
    }

    return array_merge($own, $any);
}

/**
 * Why a new row made from a form's answers has nowhere to keep the link to
 * their submission, '' when it has: a cell of the box that links a
 * submitted form, or a free column. What is known as the box is published;
 * the run looks at the submission itself (ws_flow_form_answers_put()).
 * Pure but for lang().
 *
 * @param array $columns
 * @param array $cells ws_step_row_cells(), not filled in
 * @return array error, column (the free column that takes the link, '' for none)
 */
function ws_flow_form_answer_link_check($columns, $cells)
{
    if (!ws_flow_form_answer_boxes((string) json_encode($cells, JSON_UNESCAPED_SLASHES))) {
        return array('error' => '', 'column' => '');
    }

    foreach ($cells as $value) {
        if (is_array($value) && (($value['kind'] ?? '') === 'form')) {
            return array('error' => '', 'column' => '');
        }
    }

    $free = ws_flow_form_answer_link_columns($columns, $cells);

    return array('error' => $free ? '' : ws_flow_form_answer_words()['no_link'], 'column' => $free[0] ?? '');
}

/**
 * Several choices, kept as "A, B", as a list again: by the field's own
 * choices, the longest first, so one with a comma in it stays whole, as does
 * the text typed beside "Other"; what is none of them ends at the next comma
 * and space. Pure.
 *
 * @param string   $text
 * @param string[] $choices the field's choices
 * @param string[] $others  the texts of its "Other" option
 * @return string[]
 */
function ws_flow_form_answer_items($text, $choices, $others = array())
{
    $out = array();
    $text = (string) $text;
    $choices = array_filter(array_map('trim', array_map('strval', $choices)), 'strlen');

    usort($choices, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    while ($text !== '') {
        $item = null;

        foreach ($choices as $choice) {
            if (($text === $choice) || (strpos($text, $choice . ', ') === 0)) {
                $item = $choice;
                break;
            }
        }

        $item = $item ?? pg_cf_other_leading($others, $text, $choices) ?? explode(', ', $text, 2)[0];
        $out[] = trim($item);
        $text = (string) substr($text, strlen($item) + 2);
    }

    return array_values(array_filter($out, 'strlen'));
}

/**
 * An answer as its column takes it: a number and an amount as typed on the
 * site, a date in the site's date order (a column without a time takes the
 * day alone), a status by its label, a ticked check box as yes, several
 * choices as a list. A text goes in as it is, and so does what the column
 * cannot read, which the cell check then refuses. Pure but for the site's
 * settings.
 *
 * @param array    $column  type, options
 * @param array    $field   ws_flow_form_answer_fields()
 * @param string   $text    ws_flow_form_answer_text()
 * @param string[] $choices the field's choices, for a list column
 * @return mixed
 */
function ws_flow_form_answer_cell($column, $field, $text, $choices = array())
{
    $type = (string) $column['type'];
    $options = (array) ($column['options'] ?? array());
    $text = (string) $text;

    if ($text === '') {
        return null;
    }

    switch ($type) {
        case 'text':
            return $text;

        case 'number':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            // A number field stores a plain decimal: 1.250 is no thousand.
            return (($field['kind'] === 'number') && is_numeric($text)) ? $text : ws_wtable_import_cell($column, $text);

        case 'money':
            if (($field['kind'] === 'number') && is_numeric($text)) {
                $minor = round((float) $text * pow(10, (int) ($options['decimals'] ?? 2)));

                return (abs($minor) >= 1e15) ? $text : (int) $minor;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            // An amount in another currency would change its worth.
            $money = ws_wtable_import_money($text);
            $currency = (string) ($options['currency'] ?? '');

            return ($money && ($money['currency'] !== '') && ($currency !== '') && ($money['currency'] !== $currency)) ? $text : ws_wtable_import_cell($column, $text);

        case 'date':
            if (validate_date($text)) {
                $text = prepare_form_data_for_input($text, 'date');
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $text) && validate_date_and_time($text)) {
                $text = substr((string) prepare_form_data_for_input($text, 'date and time'), 0, 16);
            }

            if (!preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?$/', $text)) {
                return $text;
            }

            return empty($options['time']) ? substr($text, 0, 10) : $text;

        case 'checkbox':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            $tick = ws_wtable_import_checkbox($text);

            return ($tick !== null) ? $tick : (($field['type'] === 'check box') ? true : $text);

        case 'list':
            $items = !empty($field['several']) ? ws_flow_form_answer_items($text, $choices, $field['other'] ?? array())
                : (($field['type'] === 'text area') ? array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen')) : array($text));

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            foreach ((ws_wtable_list_of($column) === 'number') ? $items : array() as $place => $item) {
                $items[$place] = ws_wtable_import_number($item) ?? $item;
            }

            return $items;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

    return ws_wtable_import_cell($column, $text);
}

/**
 * A table box's cells with a form's answers put in as their columns take
 * them, and, in a new row, the link to the submission they come from: the
 * link the row is found by when the submission is deleted. A cell that is
 * one answer alone (or an amount to add, "+" and one answer) is read for
 * its column; any other keeps the text it was filled with. The link goes
 * into the first free record link column unless a cell holds it already.
 *
 * @param array $action ws_step_row_check(), filled in
 * @param array $config the box's settings, not filled in
 * @param array $values ws_step_node_values() of the run
 * @param array $graph  the run's graph
 * @return array ok, error, action
 */
function ws_flow_form_answers_put($action, $config, $values, $graph)
{
    $written = ws_step_row_cells($config['cells'] ?? '');
    $cells = ws_step_row_cells($action['cells']);
    $nodes = array_column((array) ($graph['nodes'] ?? array()), null, 'id');
    $boxes = is_array($written) ? ws_flow_form_answer_boxes((string) json_encode($written, JSON_UNESCAPED_SLASHES), $nodes) : array();

    if (!$boxes || !is_array($cells)) {
        return array('ok' => true, 'error' => '', 'action' => $action);
    }

    $fail = function ($error) use ($action) {
        return array('ok' => false, 'error' => $error, 'action' => $action);
    };

    $columns = ws_wtable_columns((int) $action['table_id']);

    foreach ($written as $id => $value) {
        $adds = is_string($value) && (substr(ltrim($value), 0, 1) === '+') && in_array((string) $id, (array) ($action['adds'] ?? array()), true);
        $alone = is_string($value) ? trim($adds ? substr(ltrim($value), 1) : $value) : '';

        if (!isset($columns[(string) $id]) || (preg_match(WS_STEP_VALUE_PATTERN, $alone, $match) !== 1) || ($match[0] !== $alone) || (strpos($match[2], 'form_answer_') !== 0)) {
            continue;
        }

        $column = $columns[(string) $id];
        $field_id = (int) substr($match[2], strlen('form_answer_'));
        $field = ws_flow_form_answer_fields((int) ($nodes[(string) $match[1]]['config']['page_id'] ?? 0))[$field_id] ?? null;

        // A field the form no longer has gives nothing; its fallback stays.
        if (!$field) {
            continue;
        }

        $choices = (((string) $column['type'] === 'list') && !empty($field['several']))
            ? array_merge((array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . $field_id . "'"), $field['earlier']) : array();
        $cell = ws_flow_form_answer_cell($column, $field, ws_step_value_of($match, $values), $choices);
        $check = ws_wtable_cell_check($column, $cell);

        if (!$check['ok']) {
            return $fail(lang(array('string' => 'The answer to “{var:1}” does not fit the column “{var:2}”: {var:3}',
                'vars' => array((string) $field['label'], (string) $column['name'], ws_wtable_screen_error_text($check['error'])))));
        }

        $cells[(string) $id] = ($adds && ($cell !== null)) ? '+' . $cell : $cell;
    }

    foreach (((string) $action['type'] === 'row_add') ? $boxes : array() as $box) {
        $form_id = (int) ($values[$box]['record_id'] ?? 0);

        if ($form_id <= 0) {
            return $fail(lang('No submission of the form was read, so no row was added.'));
        }

        foreach ($cells as $value) {
            if (is_array($value) && (($value['kind'] ?? '') === 'form') && ((int) ($value['id'] ?? 0) === $form_id)) {
                continue 2;
            }
        }

        $free = ws_flow_form_answer_link_columns($columns, $cells);

        if (!$free) {
            return $fail(ws_flow_form_answer_words()['no_link']);
        }

        $cells[$free[0]] = array('kind' => 'form', 'id' => $form_id);
    }

    $action['cells'] = (string) json_encode((object) $cells, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return array('ok' => true, 'error' => '', 'action' => $action);
}
