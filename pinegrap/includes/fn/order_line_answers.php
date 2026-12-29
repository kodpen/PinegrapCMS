<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A typing mistake in the answers of an order line's product form (the name
 * engraved on a cup) put right after the order: which answers may be
 * corrected and until when, the check of what was typed, and the write. The
 * prints, the exports, the API and the customer's order page read the same
 * rows, so they show the new text at once.
 *
 * Until the piece has left the shop, as pg_units_to_send() tells it. Of a
 * line sent in parts nobody records which piece went first: the pieces are
 * taken to leave in their number's order. One form for the whole line stays
 * open until its last unit has left. A line with no address (a ticket, a
 * membership) has nothing to send and stays open.
 *
 * A file and a signature are what the customer sent: they are not changed
 * here. No e-mail goes out.
 *
 * Loaded by its callers (view_order.php, edit_order_answers.php and the
 * external API's includes/api/resources/order_answers.php), not by
 * functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

/**
 * Why the answers of a piece may not be changed, '' when they may. Pure.
 *
 * @param string     $status orders.status
 * @param int        $piece  form_data.quantity_number
 * @param int        $pieces how many forms the line has; 1: one for the line
 * @param array|null $units  the line's row of pg_units_to_send(), null for a
 *                           line that is not in the order
 * @return string 'status', 'missing', 'sent' or ''
 */
function pg_order_line_answers_refusal($status, $piece, $pieces, $units)
{
    if (!in_array((string) $status, array('complete', 'exported'), true)) {
        return 'status';
    }

    if (!is_array($units) || ((int) $piece < 1) || ((int) $piece > max(1, (int) $pieces))) {
        return 'missing';
    }

    if (((int) $units['to_send'] < 1) || (((int) $pieces > 1) && ((int) $piece <= (int) $units['sent']))) {
        return 'sent';
    }

    return '';
}

/**
 * The sentence of a refusal. Plain text.
 *
 * @param string $refusal pg_order_line_answers_refusal(), or 'busy', 'failed'
 * @return string
 */
function pg_order_line_answers_refusal_text($refusal)
{
    switch ($refusal) {
        case 'status':
            return lang('Only the answers of a completed order can be changed.');
        case 'sent':
            return lang('The answers can no longer be changed: the piece is not waiting to be sent any more.');
        case 'busy':
            return pg_order_ship_mark_busy_text();
        case 'failed':
            return lang('The answers could not be saved. Please try again.');
    }

    return lang('Record not found.');
}

/**
 * A line's units as its answers read them: an order old enough that nobody
 * knows what was sent still holds the units that go to no address. Pure.
 *
 * @param array|null $units the line's row of pg_units_to_send()
 * @param bool       $ships the line goes to an address
 * @return array|null
 */
function pg_order_line_answers_units($units, $ships)
{
    if (is_array($units) && empty($units['known']) && !$ships) {
        $units['to_send'] = max(0, (int) $units['ordered'] - (int) $units['sent'] - (int) $units['refunded']);
    }

    return $units;
}

/**
 * A line of an order as its answers are corrected.
 *
 * @param int        $order_id
 * @param int        $order_item_id
 * @param array|null $units the order's pg_units_to_send(); null reads it
 * @return array|null order_id, order_number, status, id, name (plain text),
 *                    code, quantity, pieces, units
 */
function pg_order_line_answers_line($order_id, $order_item_id, $units = null)
{
    $row = db_item(
        "SELECT order_items.id, order_items.order_id, order_items.ship_to_id, order_items.quantity, order_items.product_name,
            orders.order_number, orders.status, " . pg_order_line_title_sql() . " AS short_description, products.form_quantity_type
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.id = '" . (int) $order_item_id . "') AND (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql());

    if (!$row) {
        return null;
    }

    if ($units === null) {
        $units = pg_orders_units_to_send(array((int) $row['order_id']))[(int) $row['order_id']] ?? array();
    }

    $code = (string) $row['product_name'];
    $name = pg_product_title_text((string) $row['short_description']);

    return array(
        'order_id' => (int) $row['order_id'],
        'order_number' => ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : (string) (int) $row['order_id'],
        'status' => (string) $row['status'],
        'id' => (int) $row['id'],
        'name' => ($name !== '') ? $name : $code,
        'code' => $code,
        'quantity' => (int) $row['quantity'],
        'pieces' => pg_product_form_order_pieces($row['id'], $row['form_quantity_type'], $row['quantity']),
        'units' => pg_order_line_answers_units($units[(int) $row['id']] ?? null, (int) $row['ship_to_id'] > 0),
    );
}

/**
 * The stored rows of a piece as fields, each with its values as the screen
 * shows them, in the order given. Pure but for the site's date form.
 *
 * A field deleted since is typed as its answer was stored. An answer stored
 * as plain text stays plain, whatever editor its field has now: the order
 * prints its tags as letters.
 *
 * @param array $rows    form_data rows: id, order_id, data, data_type,
 *                       file_id, form_field_id, name, and of the field label,
 *                       field_id (null once deleted), type, multiple,
 *                       required, maxlength, size, rows, cols
 * @param array $options field id => form_field_options rows: id, label, value
 * @return array field id => id, name, label, type, wysiwyg, multiple,
 *               required, maxlength, size, rows, cols, options, order_id,
 *               ids (the rows), stored (their data as it is), editable,
 *               shown (a string, or a list where the field takes several
 *               choices)
 */
function pg_order_line_answers_from_rows(array $rows, array $options = array())
{
    $fields = array();

    foreach ($rows as $row) {
        $id = (int) $row['form_field_id'];

        if (!isset($fields[$id])) {
            $gone = ((int) ($row['field_id'] ?? 0) < 1);
            $rich = ((string) $row['data_type'] === 'html');
            $dated = in_array((string) $row['data_type'], array('date', 'date and time', 'time'), true);
            $type = $gone ? ($dated ? (string) $row['data_type'] : 'text area') : (string) $row['type'];

            $fields[$id] = array(
                'id' => $id,
                'name' => (string) $row['name'],
                'label' => pg_form_answer_question($row['label'] ?? '', $row['name']),
                'type' => $rich ? 'text area' : $type,
                'wysiwyg' => $rich ? 1 : 0,
                'multiple' => (int) ($row['multiple'] ?? 0),
                'required' => (int) ($row['required'] ?? 0),
                'maxlength' => $rich ? 0 : (int) ($row['maxlength'] ?? 0),
                'size' => (int) ($row['size'] ?? 0),
                'rows' => (int) ($row['rows'] ?? 0),
                'cols' => (int) ($row['cols'] ?? 0),
                'options' => pg_cf_type_has_options($type) ? array_values((array) ($options[$id] ?? array())) : array(),
                'order_id' => (int) $row['order_id'],
                'ids' => array(),
                'stored' => array(),
                'editable' => !in_array($type, array('file upload', 'signature', 'information'), true),
                'shown' => array(),
            );
        }

        $fields[$id]['ids'][] = (int) $row['id'];
        $fields[$id]['stored'][] = (string) $row['data'];
        $fields[$id]['shown'][] = (string) $row['data'];

        if ((int) $row['file_id'] > 0) {
            $fields[$id]['editable'] = false;
        }
    }

    foreach ($fields as $id => $field) {
        // A choice of a list that has no options any more is typed.
        if (pg_cf_type_has_options($field['type']) && !$field['options']) {
            $fields[$id]['type'] = $field['type'] = 'text box';
        }

        if (pg_order_line_answers_several($field)) {
            $fields[$id]['shown'] = pg_order_line_answers_choices($field['shown'], array_column($field['options'], 'value'));
        } else {
            $fields[$id]['shown'] = (string) pg_submitted_form_shown_answer($field, implode(', ', $field['shown']));
        }
    }

    return $fields;
}

/**
 * Whether a field takes more than one choice. Pure.
 *
 * @param array $field type, multiple
 * @return bool
 */
function pg_order_line_answers_several(array $field)
{
    return ($field['type'] === 'check box') || (($field['type'] === 'pick list') && ((int) $field['multiple'] === 1));
}

/**
 * The choices a field of several was answered with: one row a choice, or one
 * row with all of them joined, as an earlier cart stored them. A row the
 * options do not explain whole is kept as it is. Pure.
 *
 * @param string[] $stored
 * @param array    $options the option values
 * @return string[]
 */
function pg_order_line_answers_choices(array $stored, array $options)
{
    $values = array();

    foreach ($stored as $value) {
        $value = trim($value);

        if ($value === '') {
            continue;
        }

        $chosen = array_map('strval', array_keys(pg_product_form_chosen(array($value), $options, true)));
        $letters = function ($text) {
            $text = (string) preg_replace('/[\s,|]+/u', '', $text);
            $letters = str_split($text);
            sort($letters);

            return $letters;
        };

        $values = array_merge($values, ($chosen && ($letters(implode('', $chosen)) === $letters($value))) ? $chosen : array($value));
    }

    return array_values(array_unique($values));
}

/**
 * The answers of a piece, in the order of the product's form.
 *
 * @param int $order_item_id
 * @param int $piece
 * @return array pg_order_line_answers_from_rows(), each file's field with
 *               'file_html', its link
 */
function pg_order_line_answers_fields($order_item_id, $piece)
{
    if (((int) $order_item_id < 1) || ((int) $piece < 1)) {
        return array();
    }

    $read = pg_order_line_answers_read("(form_data.order_item_id = '" . (int) $order_item_id . "') AND (form_data.quantity_number = '" . (int) $piece . "')");
    $fields = $read[(int) $order_item_id][(int) $piece] ?? array();

    foreach ($fields as $id => $field) {
        if ($field['file'] !== null) {
            $fields[$id]['file_html'] = pg_pfu_order_answer_html($field['file']['file_name'], 'backend', $field['file']['file_given']);
        }
    }

    return $fields;
}

/**
 * The stored answers of product forms, read in two queries however many
 * lines and pieces they are of. The lines' own: an answer about a product
 * inside a bundle is not corrected here.
 *
 * @param string $where SQL on form_data
 * @return array order item id => piece => pg_order_line_answers_from_rows(),
 *               each field with 'file': file_name and file_given of its last
 *               row with a file, null without one
 */
function pg_order_line_answers_read($where)
{
    $rows = (array) db_items(
        "SELECT form_data.id, form_data.order_id, form_data.order_item_id, form_data.quantity_number, form_data.data, form_data.type AS data_type,
            form_data.file_id, form_data.form_field_id,
            " . pg_form_data_name_sql() . " AS name,
            " . pg_pfu_order_file_name_sql() . " AS file_name,
            " . pg_pfu_order_file_given_sql() . " AS file_given,
            form_fields.id AS field_id, form_fields.label, form_fields.type, form_fields.multiple, form_fields.required,
            form_fields.maxlength, form_fields.size, form_fields.rows, form_fields.cols
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE " . $where . " AND (form_data.form_id = '0')" . pg_form_data_part_sql(0) . "
        ORDER BY IFNULL(form_fields.sort_order, 65536), form_data.id");

    $options = array();
    $ids = array_unique(array_filter(array_map('intval', array_column($rows, 'field_id'))));

    if ($ids) {
        foreach ((array) db_items(
            "SELECT id, form_field_id, label, value, 0 AS default_selected
            FROM form_field_options
            WHERE form_field_id IN (" . implode(',', $ids) . ")
            ORDER BY sort_order, id") as $option) {
            $options[(int) $option['form_field_id']][] = $option;
        }
    }

    $pieces = array();

    foreach ($rows as $row) {
        $pieces[(int) $row['order_item_id']][(int) $row['quantity_number']][] = $row;
    }

    foreach ($pieces as $item => $of_line) {
        foreach ($of_line as $piece => $of_piece) {
            $fields = pg_order_line_answers_from_rows($of_piece, $options);

            foreach ($fields as $id => $field) {
                $fields[$id]['file'] = null;
            }

            foreach ($of_piece as $row) {
                if ((int) $row['file_id'] > 0) {
                    $fields[(int) $row['form_field_id']]['file'] = array('file_name' => $row['file_name'], 'file_given' => $row['file_given']);
                }
            }

            $pieces[$item][$piece] = $fields;
        }
    }

    return $pieces;
}

/**
 * What a save of these answers would do; nothing is written while one of
 * them is refused. Pure but for the site's date form.
 *
 * - An answer that already reads as typed is no change, whoever wrote it.
 * - One nobody touched on the form keeps what is stored, also when a
 *   colleague changed it since.
 * - One changed on the form that a colleague changed too since it was opened
 *   is a conflict: the person reads the other text before replacing it.
 * - A posted field the form does not have, or may not change, is left out.
 *
 * @param array $fields pg_order_line_answers_fields(), as stored now
 * @param array $posted field id => the typed value, or the list of choices
 * @param array $was    field id => pg_submitted_form_was_value() posted back
 * @param array $opened field id => pg_submitted_form_opened_mark() of the
 *                      answer the form was opened with; without one nothing
 *                      is compared
 * @return array changes (field id => values to store), errors (field id =>
 *               HTML), conflicts (field ids)
 */
function pg_order_line_answers_plan(array $fields, array $posted, array $was = array(), array $opened = array())
{
    $plan = array('changes' => array(), 'errors' => array(), 'conflicts' => array());

    foreach ($fields as $id => $field) {
        if (!$field['editable'] || !array_key_exists($id, $posted)) {
            continue;
        }

        $several = pg_order_line_answers_several($field);
        $value = pg_cf_posted_value($posted[$id], array('type' => $several ? 'check box' : $field['type'], 'multiple' => 0));

        if (pg_submitted_form_comparable_answer($field, $value) === pg_submitted_form_comparable_answer($field, $field['shown'])) {
            continue;
        }

        $before = is_string($was[$id] ?? null) ? json_decode($was[$id], true) : null;

        if (is_array($before) && (pg_submitted_form_comparable_answer($field, $value) === pg_submitted_form_comparable_answer($field, $before))) {
            continue;
        }

        if (is_string($opened[$id] ?? null) && ($opened[$id] !== '') && !hash_equals(pg_submitted_form_opened_mark($field['shown']), $opened[$id])) {
            $plan['conflicts'][] = $id;
            continue;
        }

        $error = pg_order_line_answers_value_error($field, $value);

        if ($error !== '') {
            $plan['errors'][$id] = $error;
            continue;
        }

        if ($field['wysiwyg'] === 1) {
            $plan['changes'][$id] = array(pg_submitted_form_rich_text_in($value, true));
            continue;
        }

        $values = array();

        foreach ((array) $value as $choice) {
            $choice = trim(str_replace("\r\n", "\n", (string) $choice));

            if (($choice !== '') || !$several) {
                $values[] = (string) prepare_form_data_for_input($choice, $field['type']);
            }
        }

        // One empty row keeps the question on the order.
        $plan['changes'][$id] = $values ? array_values(array_unique($values)) : array('');
    }

    return $plan;
}

/**
 * Why a typed answer is refused, by the checks of the cart: an answer the
 * product asks for may not be emptied, a date is one, a choice is of the
 * field's list or the one that was stored.
 *
 * @param array $field a field of pg_order_line_answers_from_rows()
 * @param mixed $value a string or a list of them
 * @return string HTML, '' when it passes
 */
function pg_order_line_answers_value_error(array $field, $value)
{
    $text = trim(implode('', array_map('strval', (array) $value)));

    if (($field['wysiwyg'] === 1) && (stripos($text, '<img') === false)) {
        $text = trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));
    }

    if (($text === '') && !empty($field['required'])) {
        return lang(array('string' => '{var:1} is required.', 'vars' => h($field['label'])));
    }

    if (($field['maxlength'] > 0) && in_array($field['type'], array('text box', 'text area', 'email address'), true)
        && (mb_strlen(str_replace("\r\n", "\n", $text), 'UTF-8') > $field['maxlength'])) {
        return lang(array('string' => '{var:1} holds at most {var:2} characters.', 'vars' => array(h($field['label']), (int) $field['maxlength'])));
    }

    $options = $field['options'] ? array_merge(array_column($field['options'], 'value'), (array) $field['shown']) : array();

    return (string) pg_product_form_value_error($field, $value, $options);
}

/**
 * Both sides of a correction as the audit trail keeps them, under the one
 * key a personal data erasure empties (pg_privacy_erase_audit_fields()).
 * Pure.
 *
 * @param array $line    pg_order_line_answers_line()
 * @param int   $piece
 * @param array $fields  pg_order_line_answers_from_rows()
 * @param array $changes field id => the new values
 * @param array $stored  field id => the old values, as they were stored
 * @return array before, after
 */
function pg_order_line_answers_audit(array $line, $piece, array $fields, array $changes, array $stored)
{
    $before = array();
    $after = array();

    foreach ($changes as $id => $values) {
        $key = $line['code'] . (($line['pieces'] > 1) ? ' (' . (int) $piece . '/' . (int) $line['pieces'] . ')' : '') . ': ' . $fields[$id]['label'];

        // Two questions with the same words stay apart.
        if (isset($after[$key])) {
            $key .= ' #' . (int) $id;
        }

        $before[$key] = implode(', ', $stored[$id] ?? array());
        $after[$key] = implode(', ', $values);
    }

    return array('before' => array('line_answers' => $before), 'after' => array('line_answers' => $after));
}

/**
 * What a save would do now, writing nothing: the piece's refusal, then
 * pg_order_line_answers_plan() of its stored answers.
 *
 * @param int   $order_id
 * @param int   $order_item_id
 * @param int   $piece
 * @param array $posted see pg_order_line_answers_plan()
 * @param array $was
 * @param array $opened
 * @return array refusal ('' or a word of pg_order_line_answers_refusal_text()),
 *               line (pg_order_line_answers_line()), fields (as they are
 *               stored), changes, errors, conflicts
 */
function pg_order_line_answers_check($order_id, $order_item_id, $piece, array $posted, array $was = array(), array $opened = array())
{
    $line = pg_order_line_answers_line($order_id, $order_item_id);
    $refusal = $line ? pg_order_line_answers_refusal($line['status'], $piece, $line['pieces'], $line['units']) : 'missing';
    $fields = ($refusal === '') ? pg_order_line_answers_fields($order_item_id, $piece) : array();

    return array('refusal' => $refusal, 'line' => $line, 'fields' => $fields) + pg_order_line_answers_plan($fields, $posted, $was, $opened);
}

/**
 * Corrects answers of a piece, under the lock its shipping is written under:
 * a parcel marked sent in the same second is seen, and of two people saving
 * the second meets what the first one wrote.
 *
 * @param int    $order_id
 * @param int    $order_item_id
 * @param int    $piece
 * @param array  $posted see pg_order_line_answers_plan()
 * @param array  $was
 * @param array  $opened
 * @param string $log      the Activity Log's line; '' writes the panel's
 * @param string $log_user whose line it is; '' the person signed in
 * @return array refusal ('' or a word of pg_order_line_answers_refusal_text()),
 *               changed (how many answers), errors, conflicts, fields (as
 *               stored when the save was checked)
 */
function pg_order_line_answers_save($order_id, $order_item_id, $piece, array $posted, array $was = array(), array $opened = array(), $log = '', $log_user = '')
{
    if (!pg_order_ship_mark_lock($order_id)) {
        return array('refusal' => 'busy', 'changed' => 0, 'errors' => array(), 'conflicts' => array(), 'fields' => array());
    }

    $plan = pg_order_line_answers_check($order_id, $order_item_id, $piece, $posted, $was, $opened);
    $result = array('refusal' => $plan['refusal'], 'changed' => 0, 'errors' => $plan['errors'], 'conflicts' => $plan['conflicts'], 'fields' => $plan['fields']);

    if (($plan['refusal'] === '') && $plan['changes'] && !$plan['errors'] && !$plan['conflicts']) {
        $line = $plan['line'];
        $stored = pg_order_line_answers_write($line, $piece, $plan['fields'], $plan['changes']);

        if ($stored === null) {
            $result['refusal'] = 'failed';
        } else {
            $result['changed'] = count($plan['changes']);
            $audit = pg_order_line_answers_audit($line, $piece, $plan['fields'], $plan['changes'], $stored);

            pg_audit('update', 'order', $line['order_id'], $audit['before'], $audit['after'], $line['order_number']);
            log_activity(($log !== '') ? $log : lang(array('string' => 'The product form answers of an item in order ({var:1}) were corrected.', 'vars' => array($line['order_number']))), $log_user);
        }
    }

    pg_order_ship_mark_unlock($order_id);

    return $result;
}

/**
 * The state of a line's proof, read after its answers were saved.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @return string pg_order_proof_states(), '' for a line that asks for none
 */
function pg_order_line_answers_proof_state($order_id, $order_item_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    $orders = pg_order_proofs_of_orders((int) $order_id);

    return (string) ($orders[(int) $order_id]['lines'][(int) $order_item_id]['state'] ?? '');
}

/**
 * What a save says on View Order. A proof the customer looks at or approved
 * shows the answers of its day, so staff are told to send a new version; one
 * the customer wants changed is made anew without a word. A record the line
 * made in Submitted Forms (a start list, a guest list) is a copy of its own
 * and is named too. Pure.
 *
 * @param int      $changed how many answers the save changed
 * @param string   $proof   pg_order_line_answers_proof_state()
 * @param string[] $records pg_order_line_answers_records()
 * @return string
 */
function pg_order_line_answers_notice($changed, $proof, array $records = array())
{
    if ($changed <= 0) {
        return lang('Nothing was changed.');
    }

    $notice = lang('The answers have been saved.');

    if ($proof === 'approved') {
        $notice .= ' ' . lang('The proof the customer approved was made with the earlier answers: send a new version.');
    } elseif ($proof === 'sent') {
        $notice .= ' ' . lang('The proof the customer has was made with the earlier answers: send a new version.');
    }

    if (count($records) === 1) {
        $notice .= ' ' . lang(array('string' => 'The submitted form {var:1} keeps the earlier answers: correct it as well.', 'vars' => array(reset($records))));
    } elseif ($records) {
        $more = count($records) - 10;
        $named = implode(', ', array_slice($records, 0, 10)) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');
        $notice .= ' ' . lang(array('string' => 'The submitted forms {var:1} keep the earlier answers: correct them as well.', 'vars' => array($named)));
    }

    return $notice;
}

/**
 * The records a line made that hold the answers of one of its pieces: the
 * piece's own where there is a record a piece, else every one of the line,
 * as which is whose cannot be told. Pure.
 *
 * @param array $made   the line's list of pg_order_made_forms(), oldest first
 * @param int   $piece
 * @param int   $pieces how many pieces of the line have a form
 * @return string[] reference codes
 */
function pg_order_line_answers_records(array $made, $piece, $pieces)
{
    $codes = array_column($made, 'reference_code');

    return ((count($codes) === (int) $pieces) && isset($codes[$piece - 1])) ? array($codes[$piece - 1]) : $codes;
}

/**
 * Writes the new values over the rows of each field: all of them or none.
 * A row is changed in place, so the answers keep their order.
 *
 * @param array $line
 * @param int   $piece
 * @param array $fields
 * @param array $changes field id => values, at least one each
 * @return array|null field id => the values that were stored; null when
 *                    nothing could be written
 */
function pg_order_line_answers_write(array $line, $piece, array $fields, array $changes)
{
    if (!db_q("START TRANSACTION")) {
        return null;
    }

    $stored = array();
    $written = true;

    foreach ($changes as $id => $values) {
        $field = $fields[$id];
        $stored[$id] = array_map('strval', (array) db_values("SELECT data FROM form_data WHERE id IN (" . implode(',', $field['ids']) . ") ORDER BY id"));
        $type = ($field['wysiwyg'] === 1) ? 'html' : (in_array($field['type'], array('date', 'date and time', 'time'), true) ? $field['type'] : 'standard');

        foreach (array_values($values) as $place => $value) {
            if (isset($field['ids'][$place])) {
                $written = $written && db_q("UPDATE form_data SET data = ?, type = ? WHERE id = ?", array($value, $type, (string) $field['ids'][$place]));
                continue;
            }

            $row = pg_product_form_answer_row($field, $line['order_id'], $line['id'], $piece, $value, $type);
            $written = $written && db_q("INSERT INTO form_data (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_map('strval', array_values($row)));
        }

        $left = array_slice($field['ids'], count($values));

        if ($left) {
            $written = $written && db_q("DELETE FROM form_data WHERE id IN (" . implode(',', $left) . ")");
        }
    }

    $written = $written && db_q("UPDATE orders SET last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?", array((string) $line['order_id']));

    if (!$written || !db_q("COMMIT")) {
        db_q("ROLLBACK");

        return null;
    }

    return $stored;
}

/**
 * "Edit the answers" under a form of an order line on View Order, '' when no
 * answer of the piece may be changed.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $piece
 * @return string HTML
 */
function pg_order_line_answers_button($order_id, $order_item_id, $piece)
{
    // Read once for the whole screen.
    static $units = array();
    static $lines = array();

    if (!isset($units[(int) $order_id])) {
        $units[(int) $order_id] = pg_orders_units_to_send(array((int) $order_id))[(int) $order_id] ?? array();
    }

    if (!array_key_exists((int) $order_item_id, $lines)) {
        $lines[(int) $order_item_id] = pg_order_line_answers_line($order_id, $order_item_id, $units[(int) $order_id]);
    }

    $line = $lines[(int) $order_item_id];

    if (!$line || (pg_order_line_answers_refusal($line['status'], $piece, $line['pieces'], $line['units']) !== '')
        || !array_filter(array_column(pg_order_line_answers_fields($order_item_id, $piece), 'editable'))) {
        return '';
    }

    return '<a class="pg-button pg-button-quiet pg-button-sm pg-print-none mt-4" href="' . h(pg_order_line_answers_url($order_id, $order_item_id, $piece)) . '"'
        . ' aria-label="' . h(lang('Edit the answers') . ': ' . $line['name'] . pg_order_line_answers_piece_text($piece, $line['pieces'], ' ')) . '">'
        . '<i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Edit the answers')) . '</a>';
}

/**
 * The address of the screen that corrects a piece's answers. It carries
 * where View Order goes back to. Not escaped.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $piece
 * @return string
 */
function pg_order_line_answers_url($order_id, $order_item_id, $piece)
{
    return 'edit_order_answers.php?order_id=' . (int) $order_id . '&item=' . (int) $order_item_id . '&piece=' . (int) $piece . '&send_to=' . urlencode(pg_send_to_url(''));
}

/**
 * Which form of the line this is, "(2 of 3)", '' when it has one. Plain text.
 *
 * @param int    $piece
 * @param int    $pieces
 * @param string $before put before it
 * @return string
 */
function pg_order_line_answers_piece_text($piece, $pieces, $before = '')
{
    return ((int) $pieces > 1) ? $before . '(' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array((int) $piece, (int) $pieces))) . ')' : '';
}
