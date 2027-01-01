<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reading the audit trail back: the filters of the audit screen
 * (view_audit_log.php) and its CSV export, the WHERE clause they become, and
 * how a stored side of a change is shown.
 *
 * A side (before_json, after_json) holds only the fields that changed, each
 * as a string, null, '***' for a secret, an object or list (JSON text
 * decoded and masked), or a compacted long text (truncated, length, sha1,
 * start). A side too large as a whole keeps only the names of its fields
 * (truncated, fields). See includes/fn/audit.php for how they are written.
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
 * The most lines one CSV export holds.
 *
 * @return array  export
 */
function pg_audit_view_limits()
{
    return array('export' => 50000);
}

/**
 * The filters as the screen and the export read them, each checked: a value
 * that does not fit its field is dropped, never passed on. Dates are ISO
 * (YYYY-MM-DD); the screen turns the picker's text into ISO first.
 *
 * @param array $input  from, to, source, user, action, type, id, q, request, page
 * @return array  the same keys, '' (0 for id, 1 for page) when not set
 */
function pg_audit_view_filters(array $input)
{
    $text = function ($key, $max) use ($input) {
        $value = (isset($input[$key]) && is_scalar($input[$key])) ? trim((string) $input[$key]) : '';

        return (mb_strlen($value, 'UTF-8') <= $max) ? $value : '';
    };

    $date = function ($key) use ($text) {
        $value = $text($key, 10);

        return ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) ? $value : '';
    };

    $word = function ($key, $max) use ($text) {
        $value = $text($key, $max);

        return (preg_match('/^[a-z][a-z0-9_]*$/', $value) === 1) ? $value : '';
    };

    $source = $text('source', 8);
    $request = $text('request', 32);
    $id = $text('id', 10);
    $page = $text('page', 6);

    $filters = array(
        'from'    => $date('from'),
        'to'      => $date('to'),
        'source'  => in_array($source, pg_audit_sources(), true) ? $source : '',
        'user'    => $text('user', 100),
        'action'  => $word('action', 64),
        'type'    => $word('type', 32),
        'id'      => (ctype_digit($id) && ((int) $id > 0)) ? (int) $id : 0,
        'q'       => $text('q', 255),
        'request' => (preg_match('/^[A-Za-z0-9._:-]+$/', $request) === 1) ? $request : '',
        'page'    => (ctype_digit($page) && ((int) $page > 0)) ? (int) $page : 1,
    );

    // A range given the wrong way round is read the right way round.
    if (($filters['from'] !== '') && ($filters['to'] !== '') && ($filters['from'] > $filters['to'])) {
        list($filters['from'], $filters['to']) = array($filters['to'], $filters['from']);
    }

    return $filters;
}

/**
 * The filters that are set, for a link or a form that keeps them (the page
 * number left out).
 *
 * @param array $filters  from pg_audit_view_filters()
 * @return array
 */
function pg_audit_view_query(array $filters)
{
    $query = array();

    foreach ($filters as $key => $value) {
        if (($key !== 'page') && ($value !== '') && ($value !== 0)) {
            $query[$key] = $value;
        }
    }

    return $query;
}

/**
 * The condition of the filters with its values as ? placeholders, for
 * db_q(). The dates are whole days in the site's time zone; the user is a
 * user id when it is a number, otherwise part of the name the line was
 * written under (an API line carries the app's name); the text search looks
 * in the record's name as stored and, for a settings line, in the
 * category name the screen shows (pg_audit_view_record_name()). Every value
 * is bound as a string.
 *
 * @param array      $filters  from pg_audit_view_filters()
 * @param array|null $names    settings key => name; pg_audit_view_settings_names() when null
 * @return array  sql ('1' when nothing is filtered), params
 */
function pg_audit_view_condition(array $filters, $names = null)
{
    $where = array();
    $params = array();

    if ($filters['from'] !== '') {
        $where[] = 'created_at >= ?';
        $params[] = (string) (int) strtotime($filters['from'] . ' 00:00:00');
    }

    if ($filters['to'] !== '') {
        $where[] = 'created_at < ?';
        $params[] = (string) (int) strtotime($filters['to'] . ' 00:00:00 +1 day');
    }

    foreach (array('source' => 'source', 'action' => 'action', 'type' => 'entity_type', 'request' => 'request_id') as $key => $column) {
        if ($filters[$key] !== '') {
            $where[] = $column . ' = ?';
            $params[] = (string) $filters[$key];
        }
    }

    if ($filters['id'] > 0) {
        $where[] = 'entity_id = ?';
        $params[] = (string) (int) $filters['id'];
    }

    // A number is a user's id, or the whole of a username made of digits:
    // a line's "who" link passes the name, and nothing forbids such a name.
    if ($filters['user'] !== '') {
        if (ctype_digit($filters['user'])) {
            $where[] = 'user_id = ? OR username = ?';
            $params[] = (string) (int) $filters['user'];
            $params[] = $filters['user'];
        } else {
            $where[] = 'username LIKE ?';
            $params[] = '%' . pg_audit_view_like($filters['user']) . '%';
        }
    }

    if ($filters['q'] !== '') {
        $sql = 'label LIKE ?';
        $params[] = '%' . pg_audit_view_like($filters['q']) . '%';

        // A settings line stores the category key and shows its name, so a
        // name typed as seen is matched to its keys.
        if (in_array($filters['type'], array('', 'settings'), true)) {
            $keys = pg_audit_view_settings_keys_named($filters['q'], is_array($names) ? $names : pg_audit_view_settings_names());

            if ($keys) {
                $sql .= " OR (entity_type = 'settings' AND label IN (" . implode(', ', array_fill(0, count($keys), '?')) . '))';

                foreach ($keys as $key) {
                    $params[] = (string) $key;
                }
            }
        }

        $where[] = $sql;
    }

    return array('sql' => $where ? '(' . implode(') AND (', $where) . ')' : '1', 'params' => $params);
}

/**
 * The WHERE clause of the filters (pg_audit_view_condition()) with its
 * values written in, for a query built as text.
 *
 * @param array    $filters  from pg_audit_view_filters()
 * @param callable   $escape   escapes a value for a quoted SQL string
 * @param array|null $names    settings key => name, as pg_audit_view_condition() takes them
 * @return string  '1' when nothing is filtered
 */
function pg_audit_view_where(array $filters, $escape = 'e', $names = null)
{
    $condition = pg_audit_view_condition($filters, $names);

    return (string) pg_db_bind($condition['sql'], $condition['params'], $escape);
}

/**
 * A text searched for as it is inside LIKE: its wildcards and the escape
 * character taken literally.
 *
 * @param string $text
 * @return string
 */
function pg_audit_view_like($text)
{
    return addcslashes((string) $text, '\\%_');
}

/**
 * A stored side, decoded: the changed fields with their values, and whether
 * the side was too large and kept only the names. The mark of a line brought in
 * from outside (PG_AUDIT_BROUGHT) stands before the names and keeps its value.
 *
 * @param mixed $json  before_json or after_json as stored
 * @return array  fields (name => value), names_only (bool)
 */
function pg_audit_view_side($json)
{
    $values = (is_string($json) && ($json !== '')) ? json_decode($json, true) : null;

    if (!is_array($values)) {
        return array('fields' => array(), 'names_only' => false);
    }

    $mark = array_intersect_key($values, array('brought_in' => true));

    if ((count($values) === 2 + count($mark)) && (($values['truncated'] ?? null) === true) && is_array($values['fields'] ?? null)) {
        return array('fields' => $mark + array_fill_keys(array_map('strval', $values['fields']), null), 'names_only' => true);
    }

    return array('fields' => $values, 'names_only' => false);
}

/**
 * One stored value as it is shown: its kind and its text.
 *
 * none:    the field had no value on this side (null)
 * secret:  a secret's value, never kept ('***')
 * cut:     a long text kept compacted; text is its opening, with length and sha1
 * json:    an object or list, as indented JSON
 * text:    anything else, as it is
 *
 * @param mixed $value
 * @return array  kind, text, length, sha1
 */
function pg_audit_view_value($value)
{
    $shown = array('kind' => 'text', 'text' => '', 'length' => 0, 'sha1' => '');

    if ($value === null) {
        $shown['kind'] = 'none';
    } elseif ($value === '***') {
        $shown['kind'] = 'secret';
        $shown['text'] = '***';
    } elseif (is_array($value) && (($value['truncated'] ?? null) === true) && isset($value['length'], $value['start'])) {
        $shown['kind'] = 'cut';
        $shown['text'] = (string) $value['start'];
        $shown['length'] = (int) $value['length'];
        $shown['sha1'] = (string) ($value['sha1'] ?? '');
    } elseif (is_array($value)) {
        $text = json_encode($value, pg_audit_json_flags() | JSON_PRETTY_PRINT);
        $shown['kind'] = 'json';
        $shown['text'] = is_string($text) ? $text : '';
    } elseif (is_bool($value)) {
        $shown['text'] = $value ? '1' : '0';
    } else {
        $shown['text'] = (string) $value;
    }

    return $shown;
}

/**
 * The changes of one line, field by field, in the order the fields were
 * written (the after side first, then fields only the before side has).
 *
 * @param mixed $before_json
 * @param mixed $after_json
 * @return array  list of field, before, after (pg_audit_view_value()),
 *                before_names_only / after_names_only when that side kept
 *                only the names, and names_only when either side did
 */
function pg_audit_view_changes($before_json, $after_json)
{
    $before = pg_audit_view_side($before_json);
    $after = pg_audit_view_side($after_json);

    $fields = array_keys($after['fields'] + $before['fields']);
    $changes = array();

    foreach ($fields as $field) {
        // The mark is no value that was cut, on either side.
        $before_cut = $before['names_only'] && ($field !== 'brought_in');
        $after_cut = $after['names_only'] && ($field !== 'brought_in');

        $changes[] = array(
            'field'      => (string) $field,
            'before'     => pg_audit_view_value(array_key_exists($field, $before['fields']) ? $before['fields'][$field] : null),
            'after'      => pg_audit_view_value(array_key_exists($field, $after['fields']) ? $after['fields'][$field] : null),
            'before_names_only' => $before_cut,
            'after_names_only'  => $after_cut,
            'names_only' => $before_cut || $after_cut,
        );
    }

    return $changes;
}

/**
 * The columns of the CSV export, in order.
 *
 * @return array  key => heading
 */
function pg_audit_view_csv_columns()
{
    return array(
        'id'          => 'ID',
        'time'        => lang('Date'),
        'source'      => lang('Source'),
        'user_id'     => lang('User ID'),
        'username'    => lang('Username'),
        'ip'          => lang('IP Address'),
        'action'      => lang('Action'),
        'entity_type' => lang('Type'),
        'entity_id'   => lang('Record ID'),
        'label'       => lang('Name'),
        'request_id'  => lang('Request ID'),
        'fields'      => lang('Fields changed'),
        'before_json' => lang('Before'),
        'after_json'  => lang('After'),
    );
}

/**
 * One audit_log row as a CSV line: the time in the site's time zone, the
 * names of the changed fields, and both sides as they are stored (secrets
 * masked when they were written). A value that would start a formula in a
 * spreadsheet carries a leading apostrophe.
 *
 * @param array $row  an audit_log row
 * @return array  values in the order of pg_audit_view_csv_columns()
 */
function pg_audit_view_csv_line(array $row)
{
    $fields = array();

    foreach (pg_audit_view_changes($row['before_json'] ?? null, $row['after_json'] ?? null) as $change) {
        $fields[] = $change['field'];
    }

    $line = array();

    foreach (array_keys(pg_audit_view_csv_columns()) as $key) {
        if ($key === 'time') {
            $line[] = date('Y-m-d H:i:s', (int) ($row['created_at'] ?? 0));
        } elseif ($key === 'fields') {
            $line[] = implode(', ', $fields);
        } else {
            $line[] = (string) ($row[$key] ?? '');
        }
    }

    // A value spreadsheet software would run as a formula (a name or label
    // starting with =, +, -, @) is shown as text.
    foreach ($line as $index => $value) {
        $line[$index] = pg_csv_formula_guard($value);
    }

    return $line;
}

/**
 * Writes the trail as CSV into an open file: the byte order mark, the
 * heading and the lines, read in slices of 1,000 so a long trail is never
 * held in memory at once. The file is whole only when a number comes back:
 * a slice that was not read is not the end of the trail.
 *
 * @param resource $handle
 * @param callable $read   function (int $last, int $count): the next $count
 *                         audit_log rows below id $last (0 for the first
 *                         slice), newest first; false when they were not read
 * @param int      $limit  the most lines the file holds
 * @return int|false  lines written; false when a read or a write failed
 */
function pg_audit_view_csv_write($handle, $read, $limit)
{
    // The mark makes Excel open the file as UTF-8.
    if ((fwrite($handle, "\xEF\xBB\xBF") !== 3) || (fputcsv($handle, array_values(pg_audit_view_csv_columns()), ',', '"', pg_csv_escape_char()) === false)) {
        return false;
    }

    $written = 0;
    $last = 0;

    while ($written < $limit) {
        $count = min(1000, $limit - $written);
        $rows = call_user_func($read, $last, $count);

        if ($rows === false) {
            return false;
        }

        foreach ($rows as $row) {
            if (fputcsv($handle, pg_audit_view_csv_line($row), ',', '"', pg_csv_escape_char()) === false) {
                return false;
            }

            $last = (int) $row['id'];
            $written++;
        }

        // Fewer rows than asked for: the end of the trail.
        if (count($rows) < $count) {
            break;
        }
    }

    return $written;
}

/**
 * The screen that opens a record of a type, for a link from its lines; ''
 * for a type without one.
 *
 * @param string $type
 * @param int    $id
 * @return string  a path relative to the panel
 */
function pg_audit_view_record_url($type, $id)
{
    $id = (int) $id;

    $screens = array(
        'product' => 'edit_product.php?id=',
        'page'    => 'edit_page.php?id=',
        'user'    => 'edit_user.php?id=',
        'order'   => 'view_order.php?id=',
        'offer'   => 'edit_offer.php?id=',
        'contact' => 'edit_contact.php?id=',
        // view_return.php asks for commerce access; every role that opens
        // the audit trail (Manager and above) has it.
        'order_return' => 'view_return.php?id=',
        'order_withdrawal' => 'view_withdrawal.php?id=',
        'store_credit' => 'edit_gift_card.php?id=',
        'booking'      => 'edit_booking.php?id=',
    );

    if (isset($screens[$type]) && ($id > 0)) {
        return $screens[$type] . $id;
    }

    // A file opens in the File Manager, its window open on arrival.
    if (($type === 'file') && ($id > 0)) {
        return 'view_folders.php?file=' . $id . '&window=1';
    }

    return in_array($type, array('api_app', 'api_key', 'api_device', 'oauth_client'), true) ? 'api_settings.php' : '';
}

/**
 * The table and key column each record type with an edit screen is read
 * from, to tell whether the record still exists.
 *
 * @return array type => array(table, id column)
 */
function pg_audit_view_record_tables()
{
    return array(
        'product' => array('products', 'id'),
        'page'    => array('page', 'page_id'),
        'file'    => array('files', 'id'),
        'user'    => array('user', 'user_id'),
        'order'   => array('orders', 'id'),
        'offer'   => array('offers', 'id'),
        'contact' => array('contacts', 'id'),
        'order_return' => array('order_returns', 'id'),
        'order_withdrawal' => array('order_withdrawals', 'id'),
        'store_credit' => array('gift_cards', 'id'),
        'booking'      => array('bookings', 'id'),
    );
}

/**
 * The choices of the type or action filter: the stored words, plus the one
 * already chosen when the trail no longer holds it, ordered by the name
 * shown in the panel language (pg_geo_label_compare()).
 *
 * @param string $kind   type | action
 * @param array  $words  the stored words
 * @param string $chosen the word the filter holds, '' for none
 * @return array word => name
 */
function pg_audit_view_filter_options($kind, array $words, $chosen)
{
    $words = array_map('strval', $words);
    $chosen = (string) $chosen;

    if (($chosen !== '') && !in_array($chosen, $words, true)) {
        $words[] = $chosen;
    }

    $rows = array();

    foreach (array_unique($words) as $word) {
        if ($word !== '') {
            $rows[] = array('word' => $word, 'label' => pg_audit_view_label($kind, $word));
        }
    }

    $options = array();

    foreach (pg_geo_sort_by_label($rows) as $row) {
        $options[$row['word']] = $row['label'];
    }

    return $options;
}

/**
 * The ids of a page of audit lines grouped by record type, for the types
 * pg_audit_view_record_tables() knows: one lookup per type instead of one
 * per line.
 *
 * @param array $rows audit_log rows (entity_type, entity_id)
 * @return array type => list of distinct ids above 0
 */
function pg_audit_view_record_ids(array $rows)
{
    $tables = pg_audit_view_record_tables();
    $ids = array();

    foreach ($rows as $row) {
        $type = (string) ($row['entity_type'] ?? '');
        $id = (int) ($row['entity_id'] ?? 0);

        if (isset($tables[$type]) && ($id > 0)) {
            $ids[$type][$id] = $id;
        }
    }

    return array_map('array_values', $ids);
}

/**
 * The column a type's edit screen gates on, read with the live lookup so
 * the "Open" link is drawn only when that screen admits the viewer:
 * edit_user.php compares the account's role, the File Manager's file
 * window refuses a design file below Designer.
 *
 * @return array type => column of its pg_audit_view_record_tables() table
 */
function pg_audit_view_record_columns()
{
    return array(
        'user' => 'user_role',
        'file' => 'design',
    );
}

/**
 * Which records of a page of audit lines still exist, so the "Open" link
 * is drawn only for them: a deleted page or file opened its edit screen's
 * "not found" error (#2521). The record's history link stays either way.
 *
 * @param array $rows audit_log rows (entity_type, entity_id)
 * @return array type => array(id => true), or id => array(column => value)
 *               for a type of pg_audit_view_record_columns()
 */
function pg_audit_view_live_records(array $rows)
{
    $tables = pg_audit_view_record_tables();
    $columns = pg_audit_view_record_columns();
    $live = array();

    foreach (pg_audit_view_record_ids($rows) as $type => $ids) {
        list($table, $column) = $tables[$type];
        $in = implode(',', array_map('intval', $ids));

        if (isset($columns[$type])) {
            $gate = $columns[$type];

            foreach ((array) db_items("SELECT `$column` AS id, `$gate` FROM `$table` WHERE `$column` IN ($in)") as $item) {
                $live[$type][(int) $item['id']] = array($gate => $item[$gate]);
            }

            continue;
        }

        foreach ((array) db_values("SELECT `$column` FROM `$table` WHERE `$column` IN ($in)") as $id) {
            $live[$type][(int) $id] = true;
        }
    }

    return $live;
}

/**
 * Whether the edit screen of a live record admits a viewer of $role:
 * edit_user.php through pg_can_open_user(), the file window refusing a
 * design file above role 1. A user or file whose gate column is unknown
 * is refused rather than linked to "Access denied".
 *
 * @param string     $type
 * @param array|bool $record pg_audit_view_live_records()'s value for it
 * @param int        $role   the viewer's role
 * @return bool
 */
function pg_audit_view_can_open($type, $record, $role)
{
    $role = (int) $role;

    if ($type === 'user') {
        return is_array($record) && isset($record['user_role'])
            && pg_can_open_user(array('role' => $role), $record['user_role']);
    }

    if ($type === 'file') {
        return ($role <= 1) || (is_array($record) && isset($record['design']) && ((int) $record['design'] !== 1));
    }

    return true;
}

/**
 * The names record types, actions and sources are shown under, by stored
 * word.
 *
 * @param string $kind  type | action | source
 * @return array  word => name
 */
function pg_audit_view_labels($kind)
{
    $labels = array(
        'type' => array(
            'settings'     => lang('Settings'),
            'user'         => lang('User'),
            'product'      => lang('Product'),
            'page'         => lang('Page'),
            'order'        => lang('Order'),
            'order_return' => lang('Return request'),
            'order_withdrawal' => lang('Withdrawal'),
            'store_credit' => lang('Store credit'),
            'booking'      => lang('Booking'),
            'application_program' => lang('Application programme'),
            'application_entry'   => (lang(array('string' => 'Application (to a programme)', 'if_known' => true)) ?? lang('Application')),
            'file'         => lang('File'),
            'offer'        => lang('Offer'),
            'contact'      => lang('Contact'),
            'erp_account'  => lang('Current account'),
            'api_app'      => lang('API application'),
            'api_key'      => lang('API key'),
            'api_device'   => lang('Device'),
            'oauth_client' => lang('OAuth client'),
            'person'       => lang('Person'),
            'privacy_rule' => lang('Retention rule'),
            'privacy_request' => lang('Privacy request'),
            'shipment_problem' => lang('Delivery problem'),
            'order_pack'   => lang('Pack'),
            'ws_channel'   => lang('Workspace channel'),
            'style'        => lang('Design'),
            'release_bundle' => lang('Release bundle'),
            'shared_component' => lang('Shared component'),
            'product_group' => lang('Product Group'),
            'product_attribute' => lang('Product Attribute'),
            'calendar_event' => lang('Calendar Event'),
            'folder'       => lang('Folder'),
            'menu'         => lang('Menu'),
            'menu_item'    => lang('Menu Item'),
            'short_link'   => lang('Short Link'),
            'audit'        => lang('Audit trail'),
            'submitted_form' => lang('Submitted form'),
            // A list imported into them (includes/fn/form_app_saves.php).
            'form_records' => lang('Records of a form'),
            'ticked_consent' => lang('Ticked consent box'),
        ),
        'action' => array(
            'create'  => lang('Record created'),
            'update'  => lang('Updated'),
            'delete'  => lang('Deleted'),
            'recycle' => lang('Moved to the Recycle Bin'),
            'restore' => lang('Restored'),
            'rotate'  => lang('Rotated'),
            'revoke'  => lang('Revoked'),
            'cancel'  => lang('Record cancelled'),
            'refund'  => lang('Record refunded'),
            'export'  => lang('Record exported'),
            'erase'   => lang('Erased'),
            'leave'   => lang('Marked as shared'),
            'merge'   => lang('Records merged'),
            'approve' => lang('Approved'),
            'run'     => lang('Rule run'),
            'answer'  => lang('Answered'),
            'refuse'  => lang('Refused'),
            'close'   => lang('Closed'),
            'link'    => lang('Download link sent'),
            'contact_link' => lang('Contact linked'),
            'contact_unlink' => lang('Contact unlinked'),
            'mail_held' => lang('Automatic e-mails held back'),
            // A form saved for later (includes/fn/form_finish.php).
            'saved_for_later' => lang('Form saved for later'),
            // Over the API or by an assistant (includes/fn/form_app_saves.php).
            'import'    => lang('Imported'),
            'saved_by_app' => lang('Saved by an application'),
            'finished'  => lang('Finished by its sender'),
            // A fee order that stayed (includes/fn/form_fee_delete.php).
            'record_deleted' => lang('Submitted form is gone'),
            // Its sender left it (includes/fn/record_sender_leave.php).
            'fee_order_ended' => lang('Unpaid fee order ended'),
            'given'     => lang('Given to an account'),
            'download' => lang('Downloaded'),
            'pack'     => lang('Packed'),
            // The application review desk (includes/fn/application_*.php).
            'decision'        => lang('Decision changed'),
            'waitlist_call'   => lang('Called from the waitlist'),
            'mail'            => lang('Decision mail sent'),
            'score'           => lang('Review sent'),
            'conflict'        => lang('Conflict of interest declared'),
            'shortlist'       => lang('Shortlist drawn'),
            'consensus'       => lang('Consensus settled'),
            'next_round'      => lang('Next round started'),
            'reviewer_add'    => lang('Reviewer added'),
            'reviewer_remove' => lang('Reviewer removed'),
            // People who ticked a lone consent box (includes/fn/lone_box_people.php).
            'subscribe'       => lang('Subscribed by staff'),
            'ask_by_mail'     => lang('Confirmation e-mail sent'),
            'set_aside'       => lang('Taken off the list'),
            'put_back'        => lang('Put back on the list'),
            'assign'          => lang('Reviews given out'),
            'juror_link'      => lang('Juror link sent'),
            'fix_link'        => lang('Correction link sent'),
            'fix'             => lang('Entry corrected'),
            // A booking (includes/fn/booking_link_again.php).
            'booking_link'    => lang('Booking link sent'),
            // A release bundle (includes/fn/page_bundles_again.php).
            'carried_over'    => lang('Changes carried over'),
            'try_again'       => lang('Tried again'),
            // An event place that came back (includes/fn/reservation_spots.php).
            'place_covered'   => lang('Event place received'),
            'place_passed'    => lang('Event place passed on'),
            // Whose points and folder a counter sale gave (includes/fn/order_rights_given.php).
            'rights_given'    => lang('Points and access given'),
        ),
        'source' => array(
            'panel' => lang('Panel'),
            'api'   => lang('API'),
            'job'   => lang('Scheduled job'),
            'site'  => lang('Site visitor'),
        ),
    );

    return $labels[$kind] ?? array();
}

/**
 * The name a record type or an action is shown under; the stored word for
 * one written later than pg_audit_view_labels().
 *
 * @param string $kind  type | action | source
 * @param string $word
 * @return string
 */
function pg_audit_view_label($kind, $word)
{
    return pg_audit_view_labels($kind)[$word] ?? (string) $word;
}

/**
 * The settings categories' names in the panel language, by key, read from
 * the settings registry once per request.
 *
 * @return array  key => name
 */
function pg_audit_view_settings_names()
{
    static $names = null;

    if ($names === null) {
        if (!defined('PG_SETTINGS_MENU')) {
            define('PG_SETTINGS_MENU', true);
        }

        include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

        $names = array();

        foreach (pg_settings_categories() as $key => $category) {
            $names[(string) $key] = (string) ($category['label'] ?? '');
        }

        // A category that became a tab of another keeps the lines written
        // under its old key, named by that category and the tab.
        foreach (pg_settings_moved_categories() as $key => $target) {
            if (isset($names[$target[0]])) {
                $names[(string) $key] = $names[$target[0]] . ' › ' . (string) (pg_settings_category($target[0])['tabs'][$target[1]]['label'] ?? $target[1]);
            }
        }
    }

    return $names;
}

/**
 * The settings categories whose shown name contains the text, in any case;
 * the Turkish dotted and dotless i fold to one letter, so "BAKIM" finds
 * "Bakım". The stored key is not compared here: the label search finds it.
 *
 * @param string $text
 * @param array  $names  key => name, as pg_audit_view_settings_names() gives them
 * @return array  keys, in the order of $names
 */
function pg_audit_view_settings_keys_named($text, array $names)
{
    $needle = pg_audit_view_fold(trim((string) $text));

    if ($needle === '') {
        return array();
    }

    $keys = array();

    foreach ($names as $key => $name) {
        $name = (string) $name;

        if (($name !== (string) $key) && (strpos(pg_audit_view_fold($name), $needle) !== false)) {
            $keys[] = (string) $key;
        }
    }

    return $keys;
}

/**
 * A text lowered for a case-insensitive search: İ, I and ı become i first,
 * because mb_strtolower() turns İ into i plus a combining dot and never
 * gives ı for I.
 *
 * @param string $text
 * @return string
 */
function pg_audit_view_fold($text)
{
    $text = str_replace(array('İ', 'I', 'ı'), 'i', (string) $text);

    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

/**
 * The name a line's record is shown under. A settings line stores the key
 * of the category its save wrote ('seo', 'api'), which stays the same when
 * the category is renamed; it is shown under the category's name in the
 * panel language. Any other label is shown as stored.
 *
 * @param string     $type   entity_type
 * @param string     $label  the stored label
 * @param array|null $names  key => name; pg_audit_view_settings_names() when null
 * @return string
 */
function pg_audit_view_record_name($type, $label, $names = null)
{
    $label = (string) $label;

    if (((string) $type !== 'settings') || (preg_match('/^[a-z_]+$/', $label) !== 1)) {
        return $label;
    }

    if (!is_array($names)) {
        $names = pg_audit_view_settings_names();
    }

    return ((string) ($names[$label] ?? '') !== '') ? (string) $names[$label] : $label;
}
