<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a record's fields changed by a person, right away, with no
 * assistant in between. The record drawer (and the chip menu) offer the
 * fields of the catalogue in changes.php; a save goes through the same
 * typing, rights, per-kind rules and writers a proposed change goes through
 * when it is applied, is written in the person's own name, and - when it
 * was made from a channel - may be kept there as a locked decision, like
 * every other change to a record the workspace makes.
 *
 * What is written is also kept in ws_ai_changes as an applied row with no
 * request (request_id 0), so the record's history reads the same whoever
 * made the change: an assistant's proposal that was applied, or a person.
 *
 * A person also makes a new product or product group here
 * (ws_quick_create_*): the drawer's new mode, opened from the search box or
 * a /product card, and the /product command. Off sale unless ticked, it is
 * written and kept the same way, as an applied create.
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
 * The kinds of record a person edits from the drawer: the catalogue's kinds
 * that have a screen of their own outside the workspace. The workspace's own
 * things (a channel's summary, a task, a note) are edited where they live,
 * a user's role on the user screen, and a page's or a file's words in the
 * file manager.
 *
 * @return string[]
 */
function ws_quick_edit_types()
{
    return array('product', 'product_group', 'order', 'contact', 'erp_account', 'offer', 'calendar_event');
}

/**
 * The stock of a product is its own kind of change (the stock writer turns
 * tracking on with it); the drawer shows it as one more field of the product.
 */
define('WS_QUICK_EDIT_STOCK_FIELD', 'quantity');

/**
 * A field of the catalogue as the drawer draws it: its kind, label, limits
 * and, for an enum, the values with their labels. Nothing here reads the
 * database.
 *
 * @param string $type  the kind of record
 * @param string $name  the field's name
 * @param array  $field the catalogue's [kind, limit, label, column]
 * @param string $currency the currency a money field is in, '' for the shop's own
 * @return array name, kind, label, limit, values, labels, column; a money
 *               field also has decimal (the site's decimal mark) and, counted
 *               in thousandths, thousandths (that mark and the sentence that
 *               tells the limit)
 */
function ws_quick_edit_field_meta($type, $name, $field, $currency = '')
{
    $kind = (string) $field[0];
    $limit = null;
    $values = array();
    $labels = array();

    if (in_array($kind, array('enum', 'role'), true)) {
        $values = array_values((array) $field[1]);

        foreach ($values as $value) {
            $labels[$value] = ws_change_enum_label($type, $value);
        }
    } elseif ($kind === 'int') {
        $limit = array('min' => (int) $field[1][0], 'max' => (int) $field[1][1]);
    } elseif ($kind === 'decimal') {
        $limit = array('min' => $field[1][0], 'max' => $field[1][1], 'decimals' => (int) $field[1][2], 'may_be_empty' => !empty($field[1][3]));
    } elseif ($kind === 'lines') {
        $limit = array('max_items' => (int) $field[1][0], 'max_length' => (int) $field[1][1]);
    } elseif ($kind === 'bool') {
        // The switch's own words, so the drawer's choice reads as the card.
        $words = ws_change_bool_words($type, $name);
        $labels = array('1' => $words[0], '0' => $words[1]);
    } elseif ($kind === 'money') {
        $limit = ((int) $field[1] > 0) ? array('max' => (int) $field[1]) : null;
    } elseif (is_numeric($field[1]) && ((int) $field[1] > 0)) {
        $limit = array('max_length' => (int) $field[1]);
    }

    $meta = array(
        'name'   => (string) $name,
        'kind'   => $kind,
        // A weight or size with the unit its box takes.
        'label'  => ws_change_measure_label($field),
        'limit'  => $limit,
        'values' => $values,
        'labels' => $labels,
        // A field with no column goes with another (an order's reason for
        // cancelling); the drawer shows it only when that one asks for it.
        'column' => ((string) $field[3] !== ''),
    );

    // Tells "1.250" from a thousand and more in the box.
    if ($kind === 'money') {
        $meta['decimal'] = pg_number_separators()['decimal'];
    }

    if (($kind === 'money') && pg_currency_thousandths(($currency !== '') ? $currency : pg_shop_currency_code())) {
        $meta['thousandths'] = array('decimal' => pg_number_separators()['decimal'], 'note' => pg_currency_thousandths_note());
    }

    return $meta;
}

/**
 * Has the record moved since the drawer read it? The drawer sends back the
 * values it was given; one that no longer matches what the record holds now
 * means somebody else wrote meanwhile, and their change is not written over.
 *
 * @param array $field    the catalogue's field
 * @param mixed $sent     the value the drawer was given, as it came back
 * @param mixed $current  what the record holds now, in the field's shape
 * @return bool true when they differ
 */
function ws_quick_edit_moved($field, $sent, $current)
{
    // A weight or size as its box shows it: the box holds fewer places in
    // kilograms and centimetres than the record does in pounds and inches.
    if (ws_change_measure($field) !== '') {
        return (string) ws_change_measure_box($field, $sent) !== (string) ws_change_measure_box($field, $current);
    }

    $sent = ws_change_value($field, $sent);

    // A value the field cannot hold at all did not come from this record.
    if ($sent === null) {
        return $current !== null;
    }

    // Both in the field's own shape: what the record holds may carry more
    // than the field keeps (the seconds of a time).
    $held = ws_change_value($field, $current);

    return $sent !== (($held === null) ? $current : $held);
}

/**
 * The fields the drawer shows first for a kind of record: the ones changed
 * most often. The rest wait behind "More fields". A kind not named here
 * shows every field.
 *
 * @param string $type
 * @return string[]
 */
function ws_quick_edit_short_list($type)
{
    $lists = array(
        'product'        => array('short_description', 'price', 'enabled', WS_QUICK_EDIT_STOCK_FIELD, 'minimum_quantity', 'maximum_quantity', 'brand', 'keywords'),
        'product_group'  => array('name', 'enabled', 'title'),
        'order'          => array('status', 'cancellation_reason', 'cancel_booking', 'restock', 'restock_sent', 'notes', 'staff_note', 'tracking_numbers'),
        'contact'        => array('first_name', 'last_name', 'company', 'email', 'phone'),
        'erp_account'    => array('title', 'email', 'phone', 'payment_days', 'credit_limit', 'status'),
        'offer'          => array('status', 'start_date', 'end_date', 'description'),
        'calendar_event' => array('name', 'start_time', 'end_time', 'all_day', 'location', 'published'),
    );

    return $lists[$type] ?? array();
}

/**
 * The words the drawer's fields section uses (ws_js_strings()).
 *
 * @return array
 */
function ws_quick_edit_js_strings()
{
    return array(
        'qe_title'       => lang('Fields'),
        'qe_edit'        => lang('Edit fields'),
        'qe_more'        => lang('More fields'),
        'qe_fewer'       => lang('Fewer fields'),
        'qe_save'        => lang('Save'),
        'qe_saved'       => lang('Saved.'),
        'qe_nothing'     => lang('Nothing changed.'),
        'qe_unread'      => ws_js_template('{var:1} cannot be read as it is typed.', 1),
        'qe_decimals'    => ws_js_template('{var:1}: {var:2} has more than two decimals.', 2),
        'qe_stale'       => lang('The record changed meanwhile, so nothing was written.'),
        'qe_reload'      => lang('Load it again'),
        'qe_decision'    => lang('Keep it in this channel as a decision'),
        'qe_stock_off'   => lang('Stock is not tracked for this product; saving a quantity turns tracking on.'),
        'qe_lines_help'  => lang('One per line'),
        'qe_keywords_help' => lang('Separated by commas'),
        'qe_decimal_help'  => lang('A number, like 0.5'),
        // The card /price and /stock answer with (commands.php).
        'qe_command_title' => lang('The change that will be written'),
        'qe_record'        => lang('Record'),
        // The drawer's new mode and the card /product and /create answer with.
        'qc_new_product'   => lang('New product'),
        'qc_new_group'     => lang('New product group'),
        'qc_create'        => lang('Create'),
        'qc_created'       => lang('Created.'),
        'qc_command_title' => lang('The product that will be created'),
        'qc_command_title_group' => lang('The product group that will be created'),
        'qc_command_title_contact' => lang('The contact that will be created'),
        'qc_command_title_account' => lang('The account that will be created'),
        'qc_command_title_event' => lang('The event that will be created'),
        // The /create row card.
        'qc_command_title_row' => lang('The row that will be added'),
        'qc_row_table'     => lang('Table'),
        'qc_row_choose'    => lang('Choose the table.'),
        'qc_row_none'      => lang('(none)'),
        'qc_new_contact'   => lang('New contact'),
        'qc_all_fields'    => lang('All fields'),
        'qc_unticked'      => lang('Left unticked, nobody sees it in the store yet.'),
        'qc_name_help'     => lang('The product\'s own code (SKU): no two products share one.'),
        // A quantity turns tracking on; so does "Inventory Tracking" under More
        // fields with no quantity, which tracks the stock from 0.
        'qc_quantity_help' => lang(array('string' => 'Left empty, the stock is not tracked, unless {var:1} is set to Yes: then it is tracked from 0.', 'vars' => array(lang('Inventory Tracking')))),
    );
}

/**
 * Why this person cannot edit this record from the drawer, or '' when they
 * can, with the record when they can.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return array ok, error, code (rights, gone, rule, request), record
 */
function ws_quick_edit_check($viewer, $type, $id)
{
    $fail = function ($error, $code = 'request') {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'record' => null);
    };

    if (!function_exists('ws_changes_ready') || !ws_changes_ready()) {
        return $fail(lang('This site cannot take proposed changes yet: its database has to be upgraded.'));
    }

    if (!in_array($type, ws_quick_edit_types(), true) || ((int) $id <= 0)) {
        return $fail(lang('Invalid request.'));
    }

    if (!ws_change_allowed($viewer, $type, (int) $id)) {
        $readonly = ws_change_erp_readonly_refusal($viewer, $type);

        return $fail(($readonly !== '') ? $readonly : lang('You may not change this record.'), 'rights');
    }

    $record = ws_change_record($type, (int) $id);

    if ($record === null) {
        return $fail(lang('The record is gone.'), 'gone');
    }

    // A record the kind's own rules refuse to write (one in the Recycle Bin).
    $check = ws_change_check($viewer, $type, 'update', $record, array());

    if ($check !== '') {
        return $fail($check, 'rule');
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'record' => $record);
}

/**
 * The fields of a record as the drawer draws them, with what the record
 * holds now in each.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return array ok, error, code, name, tag, label, fields (list of meta +
 *               value + shown), short (the names shown first), stock (the
 *               product's quantity, when it may be set), picture (the
 *               line of a product on sale without one, or null)
 */
function ws_quick_edit_fields($viewer, $type, $id)
{
    $check = ws_quick_edit_check($viewer, $type, $id);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'code' => $check['code']);
    }

    $types = ws_change_types();
    $record = $check['record'];
    $fields = array();

    foreach (ws_change_fields_off_card($types[$type], 'update') as $name => $field) {
        // A product's pictures, options, prices by market and zones are lists
        // the drawer has no input for: the product screen and a change set
        // them, as they set the fields of product_reach_fields.php.
        if (in_array((string) $field[0], array('images', 'image_alts', 'options', 'market_prices', 'zones', 'record_files', 'page_picture'), true)
            || (($type === 'product') && in_array($name, ws_pf_all_names(), true))) {
            continue;
        }

        $meta = ws_quick_edit_field_meta($type, $name, $field, ($name === 'credit_limit') ? (string) ($record['currency'] ?? '') : '');
        $meta['value'] = ((string) $field[3] !== '') ? ws_change_current_value($field, $record) : null;
        $meta['shown'] = ((string) $field[3] !== '') ? (string) ws_change_show($type, $name, $meta['value'], 120) : '';
        $meta['value'] = ws_change_measure_box($field, $meta['value']);

        // Drawn, on, only where a booking still to come would go with the
        // order, which its label names.
        if (($type === 'order') && ($name === 'cancel_booking')) {
            $booking = ws_order_booking_offer($viewer, $record);

            if ($booking === null) {
                continue;
            }

            $meta['label'] .= ': ' . pg_booking_deposit_name($booking['facts']);
            $meta['value'] = true;
        }

        // The two switches of the Cancel window, drawn and set as it does.
        if (($type === 'order') && isset(ws_order_restock_fields()[$name])) {
            $stock = $stock ?? ws_order_restock_offer((int) $record['id'], (string) $record['status']);
            $part = ws_order_restock_fields()[$name];

            if ((int) $stock[$part] <= 0) {
                continue;
            }

            $meta['label'] .= ' (' . (int) $stock[$part] . ')';
            $meta['value'] = ($part === 'here');
        }

        $fields[] = $meta;
    }

    $out = array(
        'ok'     => true,
        'error'  => '',
        'code'   => '',
        'name'   => ws_change_record_name($type, $record),
        'tag'    => '<#' . $types[$type]['tag'] . ':' . (int) $id . '>',
        'label'  => (string) $types[$type]['label'],
        'fields' => $fields,
        'short'  => ws_quick_edit_short_list($type),
        'stock'  => null,
        // On sale without a picture: said over the fields.
        'picture' => ($type === 'product') ? ws_picture_line_product($record) : null,
        'notices' => array(),
    );

    // Units of the order that went back to a stock location where they are
    // not for sale: read here, so the drawer says it when it opens again
    // after a cancel as well as later.
    if ($type === 'order') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

        foreach (pg_stock_put_back_notes((int) $id) as $note) {
            $out['notices'][] = array(
                'text' => pg_stock_put_back_note_text($note),
                'url'  => PATH . SOFTWARE_DIRECTORY . '/' . pg_stock_put_back_note_address($note),
                'link' => lang('Transfer its units'),
            );
        }
    }

    // The product's stock, one more field the drawer draws after the others.
    if (($type === 'product') && isset($types['stock']) && ws_change_allowed($viewer, 'stock', (int) $id)) {
        $field = $types['stock']['fields'][WS_QUICK_EDIT_STOCK_FIELD];
        $meta = ws_quick_edit_field_meta('stock', WS_QUICK_EDIT_STOCK_FIELD, $field);
        $meta['value'] = ws_change_current_value($field, $record);
        $meta['shown'] = (string) ws_change_show('stock', WS_QUICK_EDIT_STOCK_FIELD, $meta['value'], 120);
        $meta['tracked'] = ((int) ($record['inventory'] ?? 0) === 1);
        $out['stock'] = $meta;
    }

    return $out;
}

/**
 * Is a kind named by its tag alone in the decision a drawer save leaves? The
 * tag shows the record only to who may see its kind, while the lines would
 * show its values to every member of the channel: a contact's e-mail and
 * addresses, a current account's tax number, phone and credit limit. Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_quick_edit_private($type)
{
    return in_array((string) $type, array('contact', 'erp_account'), true);
}

/**
 * The decision a drawer edit leaves in the channel. A contact and a current
 * account are named by their tag alone (ws_quick_edit_private()), as new ones
 * are (ws_quick_create_save()). Pure.
 *
 * @param string   $type
 * @param string   $tag   the record's tag
 * @param string[] $lines what changed, in words
 * @return string
 */
function ws_quick_edit_decision_body($type, $tag, $lines)
{
    if (ws_quick_edit_private($type)) {
        return lang(array('string' => '{var:1} was changed.', 'vars' => array($tag)));
    }

    return trim(lang(array('string' => '{var:1} was changed. {var:2}', 'vars' => array($tag, implode(' · ', $lines)))));
}

/**
 * Writes the fields a person changed in the drawer.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @param array  $fields     name => new value
 * @param array  $from       name => the value the drawer was given, for the
 *                           fields it sends back; a field left out is not
 *                           checked against the record
 * @param int    $channel_id the channel the drawer was opened from, or 0
 * @param bool   $decision   keep the change in that channel as a decision
 * @return array ok, error, stale, lines (what changed, in words), warnings
 *               (what the writer has to say beside it), decision_id,
 *               off_sale (where a product switched off goes on, or null)
 */
function ws_quick_edit_save($viewer, $type, $id, $fields, $from = array(), $channel_id = 0, $decision = false)
{
    $fail = function ($error, $stale = false) {
        return array('ok' => false, 'error' => $error, 'stale' => $stale, 'lines' => array(), 'warnings' => array(), 'decision_id' => 0, 'off_sale' => null);
    };

    $check = ws_quick_edit_check($viewer, $type, $id);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    // The drawer's boxes are in the site's Units.
    $kind = ws_change_types()[$type] ?? null;
    $fields = ws_change_measures_typed($kind, is_array($fields) ? $fields : array());
    $from = ws_change_measures_typed($kind, is_array($from) ? $from : array());

    if (empty($fields)) {
        return $fail(lang('Nothing in it differs from what the record holds now.'));
    }

    // The stock of a product goes to its own writer.
    $changes = array();
    $stock = null;

    if (($type === 'product') && array_key_exists(WS_QUICK_EDIT_STOCK_FIELD, $fields)) {
        $stock = $fields[WS_QUICK_EDIT_STOCK_FIELD];
        unset($fields[WS_QUICK_EDIT_STOCK_FIELD]);
    }

    if (!empty($fields)) {
        $changes[] = array('type' => $type, 'action' => 'update', 'id' => (int) $id, 'fields' => $fields);
    }

    if ($stock !== null) {
        if (!ws_change_allowed($viewer, 'stock', (int) $id)) {
            return $fail(lang('You may not change this record.'));
        }

        $changes[] = array('type' => 'stock', 'action' => 'update', 'id' => (int) $id, 'fields' => array(WS_QUICK_EDIT_STOCK_FIELD => $stock));
    }

    // Typed, bounded, checked by the kind's rules and laid against the record
    // as it is now; a field that already holds the value is left out, so a
    // save that changes nothing is refused here.
    $input = ws_changes_input($changes, (int) $viewer['id'], (int) $channel_id, 0, false, false, array(), null, array(), true);

    if (!$input['ok'] || empty($input['rows'])) {
        return $fail(preg_replace('/^changes\[[0-9]+\]: /', '', (string) $input['error']));
    }

    $types = ws_change_types();

    // What the drawer was given must still be what the record holds.
    foreach ($input['rows'] as $row) {
        foreach ($row['fields'] as $item) {
            $field = ws_change_field($types[$row['type']], (string) $item['name']);

            if (($field === null) || ((string) $field[3] === '') || !array_key_exists($item['name'], $from)) {
                continue;
            }

            if (ws_quick_edit_moved($field, $from[$item['name']], $item['from'])) {
                return $fail(lang('The record changed meanwhile, so nothing was written. Open it again to see what it holds now.'), true);
            }
        }
    }

    $lines = array();
    // What the channel is told of them.
    $told = array();
    $all_named = true;
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;
    $own = ws_ai_pk_own_talk($channel, (int) $viewer['id']);
    $warnings = array();
    $off_sale = array();
    $person = ws_person_name($viewer['id']);
    $now = time();

    foreach ($input['rows'] as $row) {
        $values = array();

        foreach ($row['fields'] as $item) {
            $values[$item['name']] = $item['to'];
        }

        // The writers' log lines and sentences name whoever made the change;
        // this one logs its own line below.
        $GLOBALS['ws_change_log_quiet'] = true;
        ws_change_source(array('kind' => 'person', 'name' => $person));
        ws_change_open_load();
        $site = ws_change_site_before($row['type'], 'update', (int) $id);
        $done = ws_change_write($viewer, $row['type'], 'update', $check['record'], $values, false);
        ws_change_source(false);
        $GLOBALS['ws_change_log_quiet'] = false;

        if (!$done['ok']) {
            return $fail($done['error']);
        }

        if (ws_off_sale_switches($row['type'], 'update', $values)) {
            $off_sale = ws_off_sale_facts_after($row['type'], 'update', $check['record'], $values, $done);
        }

        // What the write has to say, to the person who saves it, by the right
        // of the record each sentence names (change_said.php).
        $warnings = array_merge($warnings, ws_change_said_own($viewer, ws_change_notice_lines($done), (array) ($done['kinds'] ?? array())));

        $named = ws_change_decision_named($viewer, $row['type'], $check['record'], $channel, array('action' => 'update', 'id' => (int) $id, 'values' => $values));
        $all_named = $all_named && $named;
        // What every visitor reads of it, for who may not open the record.
        $site = ws_change_site_after($row['type'], 'update', (int) $id, $site);
        $shown = $named ? array() : $site;
        $told = array_merge($told, $shown ? ws_change_site_said($types[$row['type']], $row['type'], 'update', $row['fields'], $shown) : array());

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

        foreach ($row['fields'] as $item) {
            $field = ws_change_field($types[$row['type']], (string) $item['name']);

            if ($field !== null) {
                $lines[] = ((string) $field[3] === '')
                    ? $field[2] . ': “' . ws_change_show($row['type'], $item['name'], $item['to'], 120) . '”'
                    : $field[2] . ': “' . implode('” → “', ws_change_pair_said($row['type'], $field, $item, 120)) . '”';

                $says = ws_change_decision_says($row['type'], (string) $item['name'], 'update', $named, $own);

                if (($says !== '') && !$shown) {
                    $told[] = ($says === 'label') ? ws_change_decision_label_line($field, $item['to'], $check['record']) : end($lines);
                }
            }
        }

        // Kept with the proposals that were applied, as a change with no
        // request behind it.
        db("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, reason, status, decided_by, decided_at, created_at)
            VALUES ('0', '" . (int) $channel_id . "', '0', '" . (int) $viewer['id'] . "', '" . e($row['type']) . "', 'update', '" . (int) $id . "',
                '" . e(json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "', '', 'applied',
                '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");
        ws_change_site_keep($site ? (int) mysqli_insert_id(db::$con) : 0, $site);
    }

    $name = ws_change_record_name($type, $check['record']);
    $tag = '<#' . $types[$type]['tag'] . ':' . (int) $id . '>';

    log_activity(lang(array('string' => '{var:1} ({var:2}) was changed in the Workspace: {var:3}', 'vars' => array($types[$type]['label'], $name, implode(', ', $lines)))), ws_quick_edit_log_name($viewer));

    // Kept in the channel the drawer was opened from, as a locked decision.
    $decision_id = 0;

    if ($decision && $channel && ws_can_post_channel($viewer, $channel)) {
        $body = ws_quick_edit_decision_body($type, $tag, $told);
        $goes_on = $all_named ? ws_off_sale_said($off_sale) : '';
        $body .= ($goes_on !== '') ? "\n" . $goes_on : '';
        $sent = ws_message_send($viewer, $channel, mb_substr($body, 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'unattended' => true));

        if ($sent['ok']) {
            $decision_id = (int) $sent['message_id'];
            db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");

            if (function_exists('ws_thread_copy_sync')) {
                ws_thread_copy_sync($decision_id);
            }
        }
    }

    return array('ok' => true, 'error' => '', 'stale' => false, 'lines' => $lines, 'warnings' => $warnings, 'decision_id' => $decision_id, 'off_sale' => ws_off_sale_line($off_sale));
}

/**
 * The name the activity log files a quick edit under: the session's
 * username, or the person's name when there is no session (the API).
 *
 * @param array $viewer
 * @return string
 */
function ws_quick_edit_log_name($viewer)
{
    $user = (string) ($_SESSION['sessionusername'] ?? '');

    return ($user !== '') ? $user : ws_person_name($viewer['id']);
}

/* ---------------------------------------------------------------------------
   A new record, made by a person: the drawer's new mode (opened from the
   search box or a /product card) and the /product command (commands.php).
   It goes through changes.php as an assistant's create does when it is
   applied - typed, bounded, checked (a name already taken), written by the
   kind's writer through ws_change_write() - in the person's name, and is
   kept in ws_ai_changes as an applied create with no request.
   --------------------------------------------------------------------------- */

/**
 * The kinds of record a person makes from the Workspace: the catalogue's
 * creates. A product starts off sale (a group switched off) unless the
 * person ticks it; a contact has no such switch.
 *
 * @return string[]
 */
function ws_quick_create_types()
{
    return array('product', 'product_group', 'contact', 'erp_account', 'calendar_event');
}

/**
 * Does a kind start switched off, with the "Enabled" tick that
 * puts it on? A product and a product group do; a contact does not.
 *
 * @param string $type
 * @return bool
 */
function ws_quick_create_has_switch($type)
{
    return in_array((string) $type, array('product', 'product_group'), true);
}

/**
 * A kind's required list as the catalogue reads it (ws_change_create_check()):
 * at least one of its fields filled - a product or a group its name, a
 * contact one of its names, its company, its e-mail address and its phone
 * numbers (ws_change_contact_required()). Nothing when
 * one is filled; else the whole list, in the catalogue's order. The /create
 * card and the save both ask it. Pure.
 *
 * @param string[] $required the kind's required list (ws_change_types())
 * @param array    $fields   name => value
 * @return string[]
 */
function ws_quick_create_missing($required, $fields)
{
    foreach ((array) $required as $name) {
        if (isset($fields[$name]) && is_scalar($fields[$name]) && (trim((string) $fields[$name]) !== '')) {
            return array();
        }
    }

    return array_values(array_map('strval', (array) $required));
}

/**
 * The fields the drawer's new mode marks with a star: each one that must be
 * filled on its own, which is a required list of one (a product's name).
 * A list read as "one of these" (a contact's) marks none. Pure.
 *
 * @param string[] $required
 * @return string[]
 */
function ws_quick_create_starred($required)
{
    $required = array_values((array) $required);

    return (count($required) === 1) ? $required : array();
}

/**
 * What a create with none of its required list filled is refused with: the
 * catalogue's own sentence (ws_change_create_check()).
 *
 * @param string $type
 * @param string $label the first required field's label
 * @return string
 */
function ws_quick_create_missing_error($type, $label)
{
    return ($type === 'contact')
        ? pg_contact_identity_message()
        : lang(array('string' => '{var:1} is required', 'vars' => array($label)));
}

/**
 * The fields of a kind's create the drawer does not draw: a group's
 * products are put in from each product (its groups) or with a proposal,
 * not picked one by one in an empty group's form; a product's pictures are
 * a list the drawer has no input for, and so are its options and its prices
 * by market; its compare-at price and catalog name are set on its own page.
 *
 * @param string $type
 * @return string[]
 */
function ws_quick_create_left_out($type)
{
    if ($type === 'product') {
        return array_merge(ws_pr_field_names(), ws_pf_all_names());
    }

    return ($type === 'product_group') ? array('product_ids') : array();
}

/**
 * The fields the drawer's new mode shows first; the rest wait behind "More
 * fields".
 *
 * @param string $type
 * @return string[]
 */
function ws_quick_create_short_list($type)
{
    $lists = array(
        'product'       => array('name', 'short_description', 'price', 'enabled', WS_QUICK_EDIT_STOCK_FIELD, 'group_ids'),
        'product_group' => array('name', 'short_description', 'enabled', 'parent_id'),
        'contact'       => array('first_name', 'last_name', 'company', 'email', 'phone'),
        'erp_account'    => array('title', 'kind', 'is_person', 'tax_number', 'email', 'phone'),
        'calendar_event' => array('name', 'start_time', 'end_time', 'all_day', 'calendar_ids', 'location'),
    );

    return $lists[$type] ?? array();
}

/**
 * What a field of a new record holds when the person leaves it alone: what
 * the kind's writer starts the row with. ws_change_write_product() makes a
 * product taxable and shippable and leaves the rest off; a group is
 * switched off unless the values say otherwise (ws_change_group_create_data());
 * a text, an amount or a number is empty, a list of records holds none. The
 * drawer sends only what differs from it.
 *
 * @param string $type
 * @param string $name
 * @param array  $field the catalogue's [kind, limit, label, column]
 * @return mixed
 */
function ws_quick_create_default($type, $name, $field)
{
    if ((string) $field[0] === 'bool') {
        if ($type !== 'product') {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');

        return !empty(pg_new_product_defaults()[(string) $name]);
    }

    return ((string) $field[0] === 'ids') ? array() : '';
}

/**
 * The create form of a kind as the drawer's new mode draws it: each field as
 * ws_quick_edit_field_meta() describes it, with the value it starts with
 * (ws_quick_create_default()) and, for a list of records, the tag its picker
 * searches. Reads no database.
 *
 * @param string $type
 * @param array  $kind the kind of the catalogue (ws_change_types()[$type])
 * @return array[]
 */
function ws_quick_create_form($type, $kind)
{
    $out = array();

    foreach (ws_change_fields_off_card($kind, 'create') as $name => $field) {
        if (in_array($name, ws_quick_create_left_out($type), true)) {
            continue;
        }

        $meta = ws_quick_edit_field_meta($type, $name, $field);
        $meta['value'] = ws_quick_create_default($type, $name, $field);

        if ((string) $field[0] === 'ids') {
            $meta['tag'] = (string) $field[1];
        }

        $out[] = $meta;
    }

    return $out;
}

/**
 * The change a save hands changes.php: a create of the kind, off sale
 * (switched off) unless the person ticked it. A field left empty is no
 * field, as a new record has nothing to empty.
 *
 * @param string $type
 * @param mixed  $fields name => value
 * @return array type, action, id, fields
 */
function ws_quick_create_change($type, $fields)
{
    $out = array();

    foreach ((is_array($fields) ? $fields : array()) as $name => $value) {
        if (($value === null) || ($value === '') || ($value === array())) {
            continue;
        }

        $out[(string) $name] = $value;
    }

    if (ws_quick_create_has_switch($type) && !array_key_exists('enabled', $out)) {
        $out['enabled'] = false;
    }

    return array('type' => (string) $type, 'action' => 'create', 'id' => 0, 'fields' => $out);
}

/**
 * The drawer's title for a new record of a kind.
 *
 * @param string $type
 * @return string
 */
function ws_quick_create_title($type)
{
    if ($type === 'contact') {
        return lang('New contact');
    }

    if ($type === 'erp_account') {
        return lang('New account');
    }

    if ($type === 'calendar_event') {
        return lang('New event');
    }

    return ($type === 'product_group') ? lang('New product group') : lang('New product');
}

/**
 * Why this person cannot make a record of this kind, or ok.
 *
 * @param array  $viewer
 * @param string $type
 * @return array ok, error, code (rights, request)
 */
function ws_quick_create_check($viewer, $type)
{
    if (!function_exists('ws_changes_ready') || !ws_changes_ready()) {
        return array('ok' => false, 'error' => lang('This site cannot take proposed changes yet: its database has to be upgraded.'), 'code' => 'request');
    }

    $types = ws_change_types();

    if (!in_array($type, ws_quick_create_types(), true) || !isset($types[$type]) || !in_array('create', $types[$type]['actions'], true)) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'code' => 'request');
    }

    // The e-commerce right, as add_product.php asks it.
    if (!ws_change_allowed($viewer, $type, 0)) {
        return array('ok' => false, 'error' => lang('You may not create this kind of record.'), 'code' => 'rights');
    }

    return array('ok' => true, 'error' => '', 'code' => '');
}

/**
 * The calendars this person may put an event on (ws_change_calendar_access(),
 * the event screens' rule), by name.
 *
 * @param array $viewer
 * @return array[] id, name
 */
function ws_quick_create_calendars($viewer)
{
    if (!is_array($viewer) || !function_exists('ws_change_calendar_access')) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT id, name FROM calendars ORDER BY name, id") as $calendar) {
        if (ws_change_calendar_access($viewer, (int) $calendar['id'])) {
            $out[] = array('id' => (int) $calendar['id'], 'name' => (string) $calendar['name']);
        }
    }

    return $out;
}

/**
 * A list field of records the workspace does not tag (an event's calendars)
 * cannot be searched for in the drawer: it gets the person's choices
 * instead, which the drawer draws as a select.
 *
 * @param array[] $form   ws_quick_create_form()'s fields
 * @param array   $viewer
 * @return array[]
 */
function ws_quick_create_choices($form, $viewer)
{
    foreach ($form as $index => $meta) {
        if (($meta['kind'] === 'ids') && (($meta['tag'] ?? '') === 'calendar')) {
            $form[$index]['choices'] = array_map(function ($calendar) {
                return array('id' => $calendar['id'], 'label' => $calendar['name']);
            }, ws_quick_create_calendars($viewer));
        }
    }

    return $form;
}

/**
 * The empty form of a new record, as the drawer's new mode draws it.
 *
 * @param array  $viewer
 * @param string $type
 * @return array ok, error, code, title, label, tag, fields, short, required,
 *               picture (what the "Enabled" tick says of a product, '' of
 *               another kind)
 */
function ws_quick_create_fields($viewer, $type)
{
    $check = ws_quick_create_check($viewer, $type);

    if (!$check['ok']) {
        return $check;
    }

    $types = ws_change_types();

    return array(
        'ok'       => true,
        'error'    => '',
        'code'     => '',
        'title'    => ws_quick_create_title($type),
        'label'    => (string) $types[$type]['label'],
        'tag'      => (string) $types[$type]['tag'],
        'fields'   => ws_quick_create_choices(ws_quick_create_form($type, $types[$type]), $viewer),
        'short'    => ws_quick_create_short_list($type),
        'required' => ws_quick_create_starred((array) ($types[$type]['required'] ?? array())),
        'picture'  => ($type === 'product') ? ws_picture_line_new_text() : '',
    );
}

/**
 * A new record's fields checked as a save checks them, nothing written: the
 * person's right, the kind's required list (ws_quick_create_missing()), then changes.php's
 * typing, bounds and rules (ws_changes_input(): a name already taken, a
 * group that is gone or in the Recycle Bin). The /product card asks it
 * before it is drawn.
 *
 * @param array  $viewer
 * @param string $type
 * @param mixed  $fields     name => value
 * @param int    $channel_id the channel it is made from, or 0
 * @return array ok, error, row (ws_changes_input()'s), values (name => value)
 */
function ws_quick_create_input($viewer, $type, $fields, $channel_id = 0)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'row' => null, 'values' => array());
    };

    $check = ws_quick_create_check($viewer, $type);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    $types = ws_change_types();
    // What the person typed is in the site's Units.
    $change = ws_quick_create_change($type, ws_change_measures_typed($types[$type] ?? null, $fields));

    foreach (ws_quick_create_missing((array) ($types[$type]['required'] ?? array()), $change['fields']) as $name) {
        $field = ws_change_field($types[$type], $name);

        return $fail(ws_quick_create_missing_error($type, ($field !== null) ? (string) $field[2] : $name));
    }

    $input = ws_changes_input(array($change), (int) $viewer['id'], (int) $channel_id, 0, false, false, array(), null, array(), true);

    if (!$input['ok'] || empty($input['rows'])) {
        return $fail(preg_replace('/^changes\[[0-9]+\]: /', '', (string) $input['error']));
    }

    $row = $input['rows'][0];
    $values = array();

    foreach ($row['fields'] as $item) {
        $values[$item['name']] = $item['to'];
    }

    return array('ok' => true, 'error' => '', 'row' => $row, 'values' => $values);
}

/**
 * Makes a new product, product group or contact from what a person filled
 * in: the drawer's new mode or a confirmed /product or /create card.
 *
 * Off sale (switched off) unless "Enabled" was ticked. Written
 * by the kind's writer through ws_change_write() - a product by
 * ws_change_write_product() (scored for SEO, product.created), a group by
 * pg_catalog_group_create() (scored, product_group.created) - with the
 * sentences in the person's name and one activity log line of its own. Kept
 * in ws_ai_changes as an applied create with no request (request_id 0,
 * message_id 0), as a drawer edit is kept. With $decision and a channel the
 * person may post in, a locked decision "{tag} was added. …" goes there. It
 * is not linked as the row's decision_message_id: the decision timeline
 * would show it as an assistant's proposal.
 *
 * @param array  $viewer
 * @param string $type       product | product_group
 * @param array  $fields     name => value; what is left out keeps the
 *                           writer's starting value
 * @param int    $channel_id the channel it was made from, or 0
 * @param bool   $decision   keep it in that channel as a decision
 * @return array ok, error, id, name, tag, lines (what it holds, in words),
 *               decision_id, picture (the line of a product on sale without
 *               one, or null), warnings (what the shop's lists do with it, a
 *               part of that line: the drawer draws the product's own lines
 *               itself and is handed this one)
 */
function ws_quick_create_save($viewer, $type, $fields, $channel_id = 0, $decision = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0, 'name' => '', 'tag' => '', 'lines' => array(), 'decision_id' => 0, 'picture' => null, 'warnings' => array());
    };

    $input = ws_quick_create_input($viewer, $type, $fields, $channel_id);

    if (!$input['ok']) {
        return $fail($input['error']);
    }

    $types = ws_change_types();
    $values = $input['values'];
    $person = ws_person_name($viewer['id']);

    // The writer's log line and sentences would name an assistant; this
    // logs its own line below.
    $GLOBALS['ws_change_log_quiet'] = true;
    ws_change_source(array('kind' => 'person', 'name' => $person));
    $done = ws_change_write($viewer, $type, 'create', null, $values, false);
    ws_change_source(false);
    $GLOBALS['ws_change_log_quiet'] = false;

    $id = (int) ($done['id'] ?? 0);

    if (empty($done['ok']) || ($id <= 0)) {
        return $fail(!empty($done['error']) ? (string) $done['error'] : lang('Invalid request.'));
    }

    // What it holds, in words: the decision tags the records a list names
    // (drawn as chips), the activity log gives their numbers.
    $lines = array();
    $logged = array();
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;
    $own = ws_ai_pk_own_talk($channel, (int) $viewer['id']);
    $told = array();
    $named = ws_change_decision_named($viewer, $type, $values, $channel, array('action' => 'create', 'id' => $id, 'values' => $values));

    foreach ($input['row']['fields'] as $item) {
        $field = ws_change_field($types[$type], (string) $item['name']);

        if ($field === null) {
            continue;
        }

        $shown = $field[2] . ': “' . ws_change_show($type, $item['name'], $item['to'], 120) . '”';
        // Records the workspace tags as their tags; calendars by name.
        $lines[] = (((string) $field[0] === 'ids') && isset($types[(string) $field[1]])) ? $field[2] . ': ' . ws_change_ids_tokens($field, $item['to']) : $shown;
        $logged[] = $shown;
        $says = ws_change_decision_says($type, (string) $item['name'], 'create', $named, $own);

        if ($says !== '') {
            $told[] = ($says === 'label') ? ws_change_decision_label_line($field, $item['to'], null) : end($lines);
        }
    }

    // What every visitor reads of it, for who may not open the record.
    ws_change_open_load();
    $site = ws_change_site_after($type, 'create', $id, null);
    $told = ($named || !$site) ? $told : ws_change_site_said($types[$type], $type, 'create', array(), $site);

    $now = time();

    // Kept with the proposals that were applied, as a create with no request
    // behind it.
    db("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, reason, status, decided_by, decided_at, created_at)
        VALUES ('0', '" . (int) $channel_id . "', '0', '" . (int) $viewer['id'] . "', '" . e($type) . "', 'create', '" . $id . "',
            '" . e(json_encode($input['row']['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "', '', 'applied',
            '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");
    ws_change_site_keep($site ? (int) mysqli_insert_id(db::$con) : 0, $site);

    // A contact may have only an address or a phone number, whose fields are
    // not named as their columns are.
    $name = ($type === 'contact')
        ? ws_contact_ref_text(array('email_address' => $values['email'] ?? '', 'mobile_phone' => $values['phone'] ?? '', 'business_country' => $values['country'] ?? '') + $values)['label']
        : ws_change_record_name($type, $values);
    $tag = '<#' . $types[$type]['tag'] . ':' . $id . '>';

    log_activity(lang(array('string' => '{var:1} ({var:2}) was added in the Workspace: {var:3}', 'vars' => array($types[$type]['label'], $name, implode(', ', $logged)))), ws_quick_edit_log_name($viewer));

    $decision_id = 0;

    if ($decision && $channel && ws_can_post_channel($viewer, $channel)) {
        // A contact's and a current account's decision names it by its tag
        // alone (ws_quick_edit_private()).
        $body = ws_quick_edit_private($type)
            ? lang(array('string' => '{var:1} was added.', 'vars' => array($tag)))
            : trim(lang(array('string' => '{var:1} was added. {var:2}', 'vars' => array($tag, implode(' · ', $told)))));
        $sent = ws_message_send($viewer, $channel, mb_substr($body, 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'unattended' => true));

        if ($sent['ok']) {
            $decision_id = (int) $sent['message_id'];
            db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");

            if (function_exists('ws_thread_copy_sync')) {
                ws_thread_copy_sync($decision_id);
            }
        }
    }

    $taken = ($type === 'product') ? pg_new_item_text($id) : '';

    return array('ok' => true, 'error' => '', 'id' => $id, 'name' => $name, 'tag' => $tag, 'lines' => $lines, 'decision_id' => $decision_id,
        'picture' => ($type === 'product') ? ws_picture_line_and(ws_picture_line_product(ws_change_record('product', $id)), $taken) : null,
        'warnings' => ($taken !== '') ? array($taken) : array());
}
