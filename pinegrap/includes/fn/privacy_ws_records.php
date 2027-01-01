<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Workspace holds of an erased contact, and of the ERP accounts of
 * that person the erasure empties. The changes proposed to such a record
 * (ws_ai_changes) are copies of it: each keeps who asked, who decided, when,
 * what was done and which fields, without a value, and so does the line the
 * system posted under its card when it was applied or undone. A card of many
 * records loses the person's rows alone. A record an assistant's job worked
 * on (ws_assist_items, the job's log) keeps its number and its state. The
 * conversation stays: the messages, tasks, notes and table rows that tag the
 * contact are listed for whoever runs the erasure, each only where they may
 * open it. A tag holds the contact's number and no word, so it stays as well
 * and reads as a deleted record.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * How many cards of many records are read at a time.
 */
define('PG_PRIVACY_WS_PIECE', 50);

/**
 * How long a card being applied is waited for, in seconds.
 */
define('PG_PRIVACY_WS_BULK_WAIT', 10);

/**
 * The mark an emptied change keeps in place of the record's old values
 * (ws_change_erased()).
 *
 * @return string
 */
function pg_privacy_ws_mark()
{
    return '{"erased":true}';
}

/**
 * The person's records a change or a job may be about, by its record_type:
 * the contacts, the ERP accounts the erasure empties (an account it keeps is
 * not among them), the submissions, orders, returns, bookings and accounts it
 * deletes or takes the person's fields out of. Pure.
 *
 * @param array $scope
 * @return array  record_type => ids, without the empty ones
 */
function pg_privacy_ws_records(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $ids = function (array $keys) use ($scope) {
        $all = array();

        foreach ($keys as $key) {
            $all = array_merge($all, array_map('intval', (array) ($scope[$key] ?? array())));
        }

        return array_values(array_unique(array_filter($all)));
    };

    return array_filter(array(
        'contact'     => pg_privacy_scope_contact_numbers($scope),
        'erp_account' => $ids(array('account_ids')),
        'form'        => $ids(array('form_ids')),
        // A record an assistant made has its own number once it is made.
        'record_new'  => $ids(array('form_ids')),
        'order'       => $ids(array('order_ids')),
        'return'      => $ids(array('return_ids')),
        'booking'     => $ids(array('booking_ids', 'waiting_bookings_ids')),
        'user'        => $ids(array('user_ids')),
    ));
}

/**
 * Whether a change that waits is still needed once the person is erased: an
 * order and a return stay, and so does what is to be done with them. One that
 * writes a field the erasure empties is not: it would bring the words back.
 * Pure.
 *
 * @param array $row  ws_ai_changes: record_type, action, status, fields
 * @return bool
 */
function pg_privacy_ws_goes_on(array $row)
{
    $emptied = array(
        'order'  => array('notes', 'staff_note', 'cancellation_reason', 'po_number', 'custom_field_1', 'custom_field_2'),
        'return' => array('note'),
    );
    $type = (string) ($row['record_type'] ?? '');

    if (!isset($emptied[$type]) || ((string) ($row['status'] ?? '') !== 'pending')) {
        return false;
    }

    $items = json_decode((string) ($row['fields'] ?? ''), true);

    return !array_intersect($emptied[$type], array_column(array_filter(is_array($items) ? $items : array(), 'is_array'), 'name'));
}

/**
 * The rows about these records, as SQL.
 *
 * @param array $records  pg_privacy_ws_records(), not empty
 * @return string
 */
function _pg_privacy_ws_records_where(array $records)
{
    $any = array();

    foreach ($records as $type => $ids) {
        $any[] = "(record_type = '" . e($type) . "' AND record_id IN (" . implode(',', $ids) . "))";
    }

    return '(' . implode(' OR ', $any) . ')';
}

/**
 * A change's items with nothing but the fields' names. Pure.
 *
 * @param string $fields  ws_ai_changes.fields
 * @return string
 */
function pg_privacy_ws_fields_emptied($fields)
{
    $items = json_decode((string) $fields, true);
    $names = array();

    foreach (is_array($items) ? $items : array() as $item) {
        if (is_array($item) && is_string($item['name'] ?? null) && ($item['name'] !== '')) {
            $names[] = array('name' => $item['name'], 'from' => '', 'to' => '');
        }
    }

    return json_encode($names, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Whether a contact somebody proposed to add is the erased person for
 * certain: it carries an e-mail address or a phone number only they have,
 * and no name but theirs. People who share an address are told apart by
 * their names, as everywhere in an erasure (privacy_people.php), so a
 * proposal with a name is nobody's for certain while theirs is not known.
 * Pure.
 *
 * @param mixed $fields  ws_ai_changes.fields
 * @param array $own     emails (every spelling), phones (pg_sms_number()), names (folded)
 * @return bool
 */
function pg_privacy_ws_new_is_persons($fields, array $own)
{
    $items = json_decode((string) $fields, true);
    $values = array();

    foreach (is_array($items) ? $items : array() as $item) {
        if (is_array($item) && is_string($item['name'] ?? null) && is_scalar($item['to'] ?? null)) {
            $values[$item['name']] = trim((string) $item['to']);
        }
    }

    $name = pg_privacy_name_fold(pg_privacy_contact_name($values));

    if (($name !== '') && !in_array($name, $own['names'], true)) {
        return false;
    }

    if (in_array(mb_strtolower($values['email'] ?? ''), array_diff($own['emails'], array('')), true)) {
        return true;
    }

    // The columns pg_privacy_export_phones() reads, by the names of a change.
    $phones = pg_privacy_export_phones(array(array(
        'mobile_phone'     => $values['phone'] ?? '',
        'home_phone'       => $values['home_phone'] ?? '',
        'business_phone'   => $values['business_phone'] ?? '',
        'home_country'     => $values['home_country'] ?? '',
        'business_country' => $values['country'] ?? '',
    )));

    return (bool) array_intersect($phones, $own['phones']);
}

/**
 * The proposals of a new contact that are the person's for certain and made
 * no record: one that waits, was set aside or failed, or was undone.
 *
 * @param array $scope  pg_privacy_erase_scope()
 * @return int[]
 */
function _pg_privacy_ws_new_ids(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $own = array(
        'emails' => pg_email_spellings((array) ($scope['own']['emails'] ?? ($scope['emails'] ?? array()))),
        'phones' => (array) ($scope['number_meant']['own'] ?? ($scope['phones'] ?? array())),
        'names'  => array(),
    );

    if (!$own['emails'] && !$own['phones']) {
        return array();
    }

    $contacts = _pg_privacy_export_ids(array_merge(pg_privacy_ws_records($scope)['contact'] ?? array(), (array) ($scope['contact_ids'] ?? array())));

    foreach ($contacts ? (array) db_items("SELECT first_name, last_name FROM contacts WHERE id IN (" . implode(', ', $contacts) . ")") : array() as $contact) {
        $own['names'][] = pg_privacy_name_fold(pg_privacy_contact_name($contact));
    }

    $own['names'] = array_values(array_filter($own['names'], 'strlen'));
    $ids = array();

    _pg_privacy_ws_pieces("SELECT id, fields FROM ws_ai_changes
        WHERE record_type = 'contact' AND action = 'create' AND (record_id = 0 OR status = 'undone')
            AND (snapshot IS NULL OR snapshot <> '" . e(pg_privacy_ws_mark()) . "')", function ($row) use (&$ids, $own) {
        if (pg_privacy_ws_new_is_persons($row['fields'], $own)) {
            $ids[] = (int) $row['id'];
        }
    });

    return $ids;
}

/**
 * A line of errors ('#12: why · #15: why') without the records' own. Pure.
 *
 * @param string $error
 * @param int[]  $ids
 * @return string
 */
function pg_privacy_ws_error_without($error, array $ids)
{
    $kept = array_filter(preg_split('/ · (?=#\d+: )/u', (string) $error) ?: array(), function ($part) use ($ids) {
        return !((preg_match('/^#(\d+): /', $part, $at) === 1) && in_array((int) $at[1], $ids, true));
    });

    return implode(' · ', $kept);
}

/**
 * The records of a card of numbered rows (bulk_work.php), whose other lists
 * hold the rows' numbers: only its rows name a record. Pure.
 *
 * @param array $spec
 * @return int[]|null  row number => record id, 0 for a new one; null for a
 *                     card of another kind
 */
function pg_privacy_ws_bulk_numbered(array $spec)
{
    return ((string) ($spec['scope'] ?? '') === 'work') ? array_map(function ($one) {
        return (int) ($one['id'] ?? 0);
    }, array_filter((array) ($spec['rows'] ?? array()), 'is_array')) : null;
}

/**
 * A card of many records without the erased ones. Their numbers stay in its
 * lists, which count the records done; one that reached nobody else is
 * emptied whole. Pure.
 *
 * @param array  $row   record_type, fields, snapshot, reason, error
 * @param int[]  $ids   the erased records of that type
 * @param string $name  what stands where the name was
 * @return array|null  the columns that change, whole (whether it is emptied
 *                     whole); null when it holds nothing of theirs
 */
function pg_privacy_ws_bulk_emptied(array $row, array $ids, $name)
{
    $spec = json_decode((string) $row['fields'], true);
    $state = json_decode((string) $row['snapshot'], true);

    if (!is_array($spec) || !is_array($state) || !empty($state['erased']) || !$ids) {
        return null;
    }

    $sample = array_values(array_filter((array) ($state['sample'] ?? array()), 'is_array'));
    $numbered = pg_privacy_ws_bulk_numbered($spec);

    foreach (($numbered !== null) ? $sample : array() as $at => $line) {
        $sample[$at]['id'] = (int) ($numbered[(int) ($line['row'] ?? 0)] ?? ($line['about'] ?? 0));
    }

    $reached = ($numbered !== null) ? array_merge($numbered, array_column($sample, 'id')) : (isset($state['ids']) ? (array) $state['ids'] : ((count($sample) >= (int) ($state['matched'] ?? 0)) ? array_column($sample, 'id') : array()));
    $reached = array_map('intval', $reached);

    if ($reached && !array_diff($reached, $ids)) {
        foreach (array('value', 'search', 'instruction') as $key) {
            if (isset($spec[$key])) {
                $spec[$key] = '';
            }
        }

        foreach (array('values', 'rows') as $key) {
            if (isset($spec[$key])) {
                $spec[$key] = array();
            }
        }

        return array('fields' => json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'snapshot' => pg_privacy_ws_mark(), 'reason' => '', 'error' => '', 'whole' => true);
    }

    $changed = false;

    foreach ($sample as $at => $line) {
        if (in_array((int) ($line['id'] ?? 0), $ids, true) && (((string) ($line['label'] ?? '') !== (string) $name) || (($line['from'] ?? '') !== '') || (($line['to'] ?? '') !== ''))) {
            $sample[$at] = array('id' => (int) $line['id'], 'label' => (string) $name, 'from' => '', 'to' => '') + array_intersect_key($line, array('row' => 1, 'state' => 1, 'count' => 1));
            $changed = true;
        }
    }

    if ($changed) {
        $state['sample'] = $sample;
    }

    foreach (array_intersect((array) $numbered, $ids) as $key => $id) {
        if (!empty($spec['rows'][$key]['fields']) || ((string) ($state['rows'][$key][1] ?? '') !== '')) {
            $spec['rows'][$key]['fields'] = array();
            $changed = true;

            if (isset($state['rows'][$key])) {
                $state['rows'][$key] = array($state['rows'][$key][0], '');
            }
        }
    }

    foreach ($ids as $id) {
        if (is_array($spec['values'] ?? null) && array_key_exists($id, $spec['values'])) {
            unset($spec['values'][$id]);
            $changed = true;
        }
    }

    // What was said of a record starts with its number or its tag.
    $said = '/^(?:#|<#' . preg_quote((string) $row['record_type'], '/') . ':)(\d+)>?: /';

    foreach (array('errors', 'said') as $key) {
        $kept = array_values(array_filter((array) ($state[$key] ?? array()), function ($line) use ($ids, $said) {
            // What applying it said is kept with the kinds it names (change_said.php).
            return !((preg_match($said, (string) (is_array($line) ? ($line['text'] ?? '') : $line), $at) === 1) && in_array((int) $at[1], $ids, true));
        }));

        if (count($kept) !== count((array) ($state[$key] ?? array()))) {
            $state[$key] = $kept;
            $changed = true;
        }
    }

    $error = pg_privacy_ws_error_without((string) $row['error'], $ids);

    if (!$changed && ($error === (string) $row['error'])) {
        return null;
    }

    return array(
        'fields'   => json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'snapshot' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'reason'   => (string) $row['reason'],
        'error'    => $error,
        'whole'    => false,
    );
}

/**
 * A bulk change's decision without the lines said of these records: each
 * starts with its record's tag (ws_bulk_finish()). Pure.
 *
 * @param string $body
 * @param string $type  contact or erp_account
 * @param int[]  $ids
 * @return string
 */
function pg_privacy_ws_decision_without($body, $type, array $ids)
{
    $said = '/^<#' . preg_quote((string) $type, '/') . ':(\d+)>: /';

    return implode("\n", array_filter(explode("\n", (string) $body), function ($line) use ($ids, $said) {
        return !((preg_match($said, $line, $at) === 1) && in_array((int) $at[1], $ids, true));
    }));
}

/**
 * A job's log without the words these records left in it: each line of
 * theirs keeps what was done, when, and the record's number. Pure.
 *
 * @param string $log      ws_assist_jobs.log, a line of JSON each
 * @param array  $records  pg_privacy_ws_records()
 * @return array  line as it is kept => as it is to be, only those that change
 */
function pg_privacy_ws_log_lines($log, array $records)
{
    $out = array();

    foreach (explode("\n", (string) $log) as $text) {
        $line = json_decode($text, true);
        $values = is_array($line) ? (array) ($line['values'] ?? array()) : array();

        if (!in_array((int) ($values['record_id'] ?? 0), $records[(string) ($values['record_type'] ?? '')] ?? array(), true)) {
            continue;
        }

        $kept = array_diff_key($values, array('title' => 1, 'text' => 1, 'error' => 1));

        if ($kept !== $values) {
            $line['values'] = $kept;
            $out[$text] = json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }

    return $out;
}

/**
 * What stands in place of a record's title on the job that worked on it, in
 * the words a tag of a deleted record has. Pure but for lang().
 *
 * @param string $type
 * @param int    $id
 * @return string
 */
function pg_privacy_ws_item_title($type, $id)
{
    // These stay, without the person.
    $stay = array('erp_account' => lang('Current account'), 'order' => lang('Order'), 'return' => lang('Return request'), 'booking' => lang('Booking'));
    $gone = array('form' => lang('Submitted form'), 'record_new' => lang('Submitted form'), 'user' => lang('User account'));

    return isset($stay[(string) $type])
        ? $stay[(string) $type] . ' #' . (int) $id
        : lang('Deleted record') . ' (' . ($gone[(string) $type] ?? lang('Contact')) . ' #' . (int) $id . ')';
}

/**
 * What the Workspace holds as a copy of the person's records: the changes
 * proposed to them, the records an assistant's job worked on, and the jobs
 * whose log names them.
 *
 * @param array $scope
 * @param int   $operator_id  whoever runs the erasure
 * @return array  the scope with ws_change_ids, ws_item_ids, ws_job_ids and
 *                ws_operator_id
 */
function pg_privacy_ws_scope(array $scope, $operator_id)
{
    $scope['ws_change_ids'] = array();
    $scope['ws_item_ids'] = array();
    $scope['ws_job_ids'] = array();
    $scope['ws_operator_id'] = (int) $operator_id;
    $records = pg_privacy_ws_records($scope);

    if ($records && pg_schema_has('ws_ai_changes', 'snapshot')) {
        _pg_privacy_ws_pieces("SELECT id, record_type, status, reason, fields FROM ws_ai_changes
            WHERE action <> 'bulk' AND " . _pg_privacy_ws_records_where($records) . "
                AND (snapshot IS NULL OR snapshot <> '" . e(pg_privacy_ws_mark()) . "')", function ($row) use (&$scope) {
            if (((string) $row['reason'] !== '') || !pg_privacy_ws_goes_on($row)) {
                $scope['ws_change_ids'][] = (int) $row['id'];
            }
        });

        _pg_privacy_ws_pieces("SELECT id, record_type, fields, snapshot, reason, error FROM ws_ai_changes
            WHERE record_type IN ('" . implode("', '", array_keys($records)) . "') AND action = 'bulk' AND record_id = 0", function ($row) use (&$scope, $records) {
            if (pg_privacy_ws_bulk_emptied($row, $records[(string) $row['record_type']], lang('Deleted customer')) !== null) {
                $scope['ws_change_ids'][] = (int) $row['id'];
            }
        });
    }

    if (pg_schema_has('ws_ai_changes', 'snapshot')) {
        $scope['ws_change_ids'] = array_values(array_unique(array_merge($scope['ws_change_ids'], _pg_privacy_ws_new_ids($scope))));
    }

    if ($records && pg_schema_has('ws_assist_items', 'question') && pg_schema_has('ws_assist_jobs', 'log')) {
        foreach ((array) db_items("SELECT id, record_type, record_id, title, question, answer, note FROM ws_assist_items
            WHERE " . _pg_privacy_ws_records_where($records) . " ORDER BY id") as $row) {
            if (((string) $row['question'] . $row['answer'] . $row['note'] !== '') || ((string) $row['title'] !== pg_privacy_ws_item_title($row['record_type'], $row['record_id']))) {
                $scope['ws_item_ids'][] = (int) $row['id'];
            }
        }

        $named = array();

        foreach ($records as $type => $ids) {
            // Of many records the type alone: pg_privacy_ws_log_lines() reads on.
            if (count($ids) > PG_PRIVACY_WS_PIECE) {
                $named[] = "log LIKE '%\"record_type\":\"" . $type . "\",%'";
                continue;
            }

            foreach ($ids as $id) {
                $named[] = "log LIKE '%\"record_type\":\"" . $type . "\",%\"record_id\":" . $id . ",%'";
            }
        }

        _pg_privacy_ws_pieces("SELECT id, log FROM ws_assist_jobs WHERE (" . implode(' OR ', $named) . ")", function ($row) use (&$scope, $records) {
            if (pg_privacy_ws_log_lines($row['log'], $records)) {
                $scope['ws_job_ids'][] = (int) $row['id'];
            }
        });
    }

    return $scope;
}

/**
 * Reads the rows of a query some at a time, as each may hold a long text.
 *
 * @param string   $sql   up to its WHERE, with the id among the columns
 * @param callable $each  given a row
 */
function _pg_privacy_ws_pieces($sql, $each)
{
    $last = 0;

    do {
        $rows = (array) db_items($sql . " AND id > " . $last . " ORDER BY id LIMIT " . PG_PRIVACY_WS_PIECE);

        foreach ($rows as $row) {
            $last = (int) $row['id'];
            $each($row);
        }
    } while (count($rows) === PG_PRIVACY_WS_PIECE);
}

/**
 * The erasure's step for the entry ws_assist_items, before the changes: a
 * change set aside may end its job, whose report names each record. The row
 * keeps the record's number, its state, when and what it cost. A question
 * still open is closed in the operator's name and its job goes on; a record
 * the assistant is at work on is waited for: the section is finished later.
 */
function _pg_privacy_erase_apply_ws_assist_items($where, array $fields, array $scope, $name)
{
    $rows = (array) db_items("SELECT * FROM ws_assist_items WHERE " . $where . " ORDER BY id");

    if (!$rows) {
        return;
    }

    $workspace = pg_privacy_ws_load();
    $left = false;
    $jobs = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $job = (int) $row['job_id'];

        // Its own request, or one of the job that is no record's (a job over
        // all its records at once, a reply to it) and may have read this one.
        // On a site that turned the Workspace off no request goes on.
        if ($workspace && ws_enabled() && (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE assist_job_id = '" . $job . "' AND status IN ('queued', 'sent', 'running')
            AND (id = '" . (int) $row['request_id'] . "' OR id NOT IN (SELECT request_id FROM ws_assist_items WHERE job_id = '" . $job . "'))") > 0) {
            $left = true;
            continue;
        }

        db("UPDATE ws_assist_items SET title = '" . e(pg_privacy_ws_item_title($row['record_type'], $row['record_id'])) . "', question = '', answer = '', note = '' WHERE id = '" . $id . "'");
        // The request an answer made carries its words.
        db("UPDATE ws_ai_requests SET note_text = '' WHERE id = '" . (int) $row['request_id'] . "' AND assist_job_id = '" . $job . "' AND message_id > 0");

        if ((string) $row['status'] === 'question') {
            db("UPDATE ws_assist_items SET status = 'nothing' WHERE id = '" . $id . "' AND status = 'question'
                AND job_id IN (SELECT id FROM ws_assist_jobs WHERE status IN ('running', 'waiting'))");

            if ((mysqli_affected_rows(db::$con) > 0) && $workspace) {
                ws_assist_log($job, 'answered', array('record_type' => (string) $row['record_type'], 'record_id' => (int) $row['record_id'], 'by' => (int) ($scope['ws_operator_id'] ?? 0), 'leave' => true, 'erased' => true), $id);
            }
        }

        $jobs[$job] = $job;
    }

    // Once every title is written: a job that ends tells them all.
    foreach ($workspace ? $jobs : array() as $job) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        ws_assist_card_touch($job);
        ws_assist_job_settle($job);
    }

    if ($left) {
        throw new \RuntimeException('an assistant is at work on the record');
    }
}

/**
 * The erasure's step for the entry ws_assist_jobs. Each line is replaced
 * where it stands: one the job adds meanwhile is kept.
 */
function _pg_privacy_erase_apply_ws_assist_jobs($where, array $fields, array $scope, $name)
{
    $records = pg_privacy_ws_records($scope);

    _pg_privacy_ws_pieces("SELECT id, log FROM ws_assist_jobs WHERE (" . $where . ")", function ($row) use ($records) {
        foreach (pg_privacy_ws_log_lines($row['log'], $records) as $old => $new) {
            db("UPDATE ws_assist_jobs SET log = REPLACE(log, '" . e($old) . "', '" . e($new) . "') WHERE id = '" . (int) $row['id'] . "'");
        }
    });
}

/**
 * The erasure's step for the entry ws_ai_changes. A change that waits is set
 * aside in the operator's name: nothing is left of it to apply.
 */
function _pg_privacy_erase_apply_ws_ai_changes($where, array $fields, array $scope, $name)
{
    $records = pg_privacy_ws_records($scope);
    $rows = (array) db_items("SELECT * FROM ws_ai_changes WHERE " . $where . " ORDER BY id");
    $workspace = $rows && pg_privacy_ws_load();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $ids = $records[(string) $row['record_type']] ?? array();

        if (((string) $row['action'] !== 'bulk') && pg_privacy_ws_goes_on($row)) {
            db("UPDATE ws_ai_changes SET reason = '' WHERE id = '" . $id . "'");

            if ($workspace) {
                ws_message_touch((int) $row['message_id']);
            }

            continue;
        }

        if ((string) $row['action'] !== 'bulk') {
            _pg_privacy_ws_change_write($row, array('fields' => pg_privacy_ws_fields_emptied($row['fields']), 'snapshot' => pg_privacy_ws_mark(), 'reason' => '', 'error' => '', 'whole' => true), $ids, $scope, $workspace);
            continue;
        }

        // The step that applies such a card writes its state back whole, under
        // this lock (ws_bulk_step()).
        $lock = 'pg_ws_bulk_' . $id;

        if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', " . PG_PRIVACY_WS_BULK_WAIT . ")") !== 1) {
            throw new \RuntimeException('a bulk change is being applied');
        }

        try {
            $now = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . $id . "'");
            $new = is_array($now) ? pg_privacy_ws_bulk_emptied($now, $ids, $name) : null;

            if ($new !== null) {
                _pg_privacy_ws_change_write($now, $new, $ids, $scope, $workspace);
            }
        } finally {
            db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
        }
    }
}

/**
 * Writes one emptied change and has its card drawn again.
 *
 * @param array $row        ws_ai_changes
 * @param array $new        fields, snapshot, reason, error, whole
 * @param int[] $ids        the erased records of its type
 * @param array $scope
 * @param bool  $workspace  whether the module is loaded
 */
function _pg_privacy_ws_change_write(array $row, array $new, array $ids, array $scope, $workspace)
{
    $id = (int) $row['id'];
    $aside = false;

    // First: a change with its mark is not looked for again.
    if ($workspace) {
        _pg_privacy_ws_decisions_write($row, $ids, $new['whole']);
    }

    if ($new['whole']) {
        db("UPDATE ws_ai_changes SET status = 'dismissed', decided_by = '" . (int) ($scope['ws_operator_id'] ?? 0) . "', decided_at = '" . time() . "' WHERE id = '" . $id . "' AND status = 'pending'");
        $aside = (mysqli_affected_rows(db::$con) > 0);
    }

    db("UPDATE ws_ai_changes SET fields = '" . e($new['fields']) . "', snapshot = '" . e($new['snapshot']) . "', reason = '" . e($new['reason']) . "', error = '" . e($new['error']) . "' WHERE id = '" . $id . "'");

    if (!$workspace) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    ws_message_touch((int) $row['message_id']);

    if ($aside) {
        ws_change_told_job($row);
        ws_change_new_decided('change:' . $id, (int) $row['message_id']);
    }
}

/**
 * What the system posted when the change was applied and when it was undone
 * says who, when and what kind of change, by the record's tag, without a
 * name or a value (ws_change_unnamed_text()). Words people wrote under the
 * card are not the system's and stay.
 *
 * @param array $row    ws_ai_changes, as it was
 * @param int[] $ids    the erased records of its type
 * @param bool  $whole  whether the change is of them alone
 */
function _pg_privacy_ws_decisions_write(array $row, array $ids, $whole)
{
    $messages = (array) db_items("SELECT * FROM ws_messages
        WHERE (id = '" . (int) $row['decision_message_id'] . "' OR (parent_id > 0 AND parent_id = '" . (int) $row['message_id'] . "'))
            AND kind = 'decision' AND locked = 1 AND deleted_at = 0
        ORDER BY id");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    // A kind the site turned off since is still named.
    $types = ws_change_types() + array('erp_account' => array('label' => lang('Current account'), 'tag' => 'erp_account', 'fields' => array()));

    foreach ($messages as $message) {
        $told = ws_change_told_by($message);

        if (($told === null) || ((int) $told['change']['id'] !== (int) $row['id'])) {
            continue;
        }

        $body = $whole
            ? ws_change_unnamed_text($types, $row, $told['undone'], (string) $message['body'])
            : pg_privacy_ws_decision_without($message['body'], $row['record_type'], $ids);

        if ($body === (string) $message['body']) {
            continue;
        }

        _pg_privacy_ws_message_write($message, $body);

        // A discussion's decision has a copy in its channel.
        $copy = ws_threads_ready() ? (int) db_value("SELECT channel_message_id FROM ws_thread_copies WHERE thread_message_id = '" . (int) $message['id'] . "'") : 0;
        $copy = ($copy > 0) ? ws_message($copy) : null;

        if (is_array($copy) && ((int) $copy['deleted_at'] === 0)) {
            _pg_privacy_ws_message_write($copy, $body, (int) $message['created_at']);
        }
    }
}

/**
 * Writes a system message's new words, with what is kept of the old ones by
 * its number: a forwarded copy and a reader's highlight.
 *
 * @param array    $message ws_messages
 * @param string   $body
 * @param int|null $at      when the words were written, for a channel's copy
 *                          made later; null for the message's own day
 */
function _pg_privacy_ws_message_write(array $message, $body, $at = null)
{
    $id = (int) $message['id'];

    db("UPDATE ws_messages SET body = '" . e($body) . "' WHERE id = '" . $id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    ws_refs_store('message', $id, (int) $message['channel_id'], ws_tokens($body), (int) ($at ?? $message['created_at']));
    ws_highlights_remap(array('id' => 0), $message, (string) $message['body'], $body);
    ws_message_touch($id);

    if (ws_forwards_ready()) {
        foreach ((array) db_values("SELECT DISTINCT message_id FROM ws_message_forwards WHERE source_message_id = '" . $id . "'") as $forward) {
            db("UPDATE ws_message_forwards SET body = '" . e($body) . "' WHERE source_message_id = '" . $id . "' AND message_id = '" . (int) $forward . "'");
            ws_message_touch((int) $forward);
        }
    }
}

/**
 * Loads the Workspace when the site has it.
 *
 * @return bool
 */
function pg_privacy_ws_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    return pg_user_ws_load();
}

/**
 * Whether a listed message is the line the system posted when a change to
 * one of these contacts was applied or undone: the erasure takes the words
 * out of it (_pg_privacy_ws_decisions_write()), so nothing is left to read.
 *
 * @param array $message  id, kind
 * @param int[] $ids      the erased contacts
 * @return bool
 */
function _pg_privacy_ws_message_emptied(array $message, array $ids)
{
    if ((string) $message['kind'] !== 'decision') {
        return false;
    }

    $row = (array) ws_message((int) $message['id']);
    $told = !empty($row['locked']) ? ws_change_told_by($row) : null;

    return ($told !== null) && ((string) $told['change']['record_type'] === 'contact')
        && (((string) $told['change']['action'] === 'bulk') || in_array((int) $told['change']['record_id'], $ids, true));
}

/**
 * What else of the Workspace may still hold the person's name or words, and
 * cannot be told from other people's: a kind is said only where the site has
 * such a record. E-mails already sent are always said.
 *
 * @param array $scope  with ws_change_ids, flow_run_ids, user_ids and, where
 *                      the person's own conversations were counted,
 *                      ws_conversations
 * @return string[]  keys of pg_privacy_ws_left_texts()
 */
function pg_privacy_ws_left(array $scope)
{
    $left = array();
    $not = function ($ids) {
        $ids = array_filter(array_map('intval', (array) $ids));

        return $ids ? ' AND id NOT IN (' . implode(', ', $ids) . ')' : '';
    };

    if (pg_schema_has('ws_ai_changes', 'snapshot')) {
        if (db_value("SELECT id FROM ws_ai_changes WHERE record_type = 'contact' AND action = 'create' AND status = 'pending'" . $not($scope['ws_change_ids'] ?? array()) . " LIMIT 1")) {
            $left[] = 'new';
        }

        $records = pg_privacy_ws_records($scope);
        $shared = false;

        if ($records) {
            _pg_privacy_ws_pieces("SELECT id, record_type, fields, snapshot, reason, error FROM ws_ai_changes
                WHERE record_type IN ('" . implode("', '", array_keys($records)) . "') AND action = 'bulk' AND record_id = 0", function ($row) use (&$shared, $records) {
                $shared = $shared || pg_privacy_ws_bulk_words_stay($row, $records[(string) $row['record_type']]);
            });
        }

        if ($shared) {
            $left[] = 'bulk';
        }
    }

    if (pg_schema_has('ws_flow_run_steps', 'result')
        && db_value("SELECT id FROM ws_flow_runs WHERE status IN ('done', 'failed', 'cancelled', 'left')" . $not($scope['flow_run_ids'] ?? array()) . " LIMIT 1")) {
        $left[] = 'runs';
    }

    if (pg_schema_has('ws_assist_jobs', 'log') && db_value("SELECT id FROM ws_assist_jobs WHERE log <> '' OR summary <> '' LIMIT 1")) {
        $left[] = 'jobs';
    }

    // Conversations found as the person's are named under "Where the name
    // may still stand"; here the site's others.
    if (empty($scope['ws_conversations']) && pg_schema_has('ws_mail_conversations') && db_value("SELECT id FROM ws_mail_conversations LIMIT 1")) {
        $left[] = 'talks';
    }

    if (_pg_privacy_ws_notes_or_board((array) ($scope['user_ids'] ?? array()))) {
        $left[] = 'notes';
    }

    if (_pg_privacy_ws_typed_rows((array) ($scope['user_ids'] ?? array()))) {
        $left[] = 'tables';
    }

    $left[] = 'mail';

    return $left;
}

/**
 * Whether the site has a note that stays, which is any but the notes the
 * erasure deletes with the person's accounts, or a card on a channel's board.
 *
 * @param int[] $user_ids  the erased accounts
 * @return bool
 */
function _pg_privacy_ws_notes_or_board(array $user_ids)
{
    if (pg_schema_has('ws_tasks', 'channel_id') && db_value("SELECT id FROM ws_tasks WHERE channel_id > 0 LIMIT 1")) {
        return true;
    }

    if (!pg_schema_has('ws_notes')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');
    $own = _pg_privacy_own_notes_here($user_ids);

    return (bool) db_value("SELECT id FROM ws_notes" . (($own === '') ? '' : " WHERE NOT (" . $own . ")") . " LIMIT 1");
}

/**
 * Whether the site has a row, one in the bin too, of a Data table that
 * stays, which is any but the tables the erasure deletes with the person's
 * accounts. What was typed into a cell names the person to nobody but a
 * reader (pg_privacy_wtable_cell_hits() goes by links).
 *
 * @param int[] $user_ids  the erased accounts
 * @return bool
 */
function _pg_privacy_ws_typed_rows(array $user_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_tables.php');
    $own = null;

    foreach (array('ws_wtable_rows', 'ws_wtable_row_bin') as $rows) {
        if (!pg_schema_has($rows)) {
            continue;
        }

        $own = ($own === null) ? _pg_privacy_own_tables_here($user_ids) : $own;

        if (db_value("SELECT " . $rows . ".id FROM " . $rows . " INNER JOIN ws_wtables ON ws_wtables.id = " . $rows . ".table_id"
            . (($own === '') ? '' : " WHERE NOT (" . $own . ")") . " LIMIT 1")) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a card of many records reached one of these and others as well,
 * and says words to all of them: they stay for the others. Pure.
 *
 * @param array $row  record_type, fields, snapshot, reason, error
 * @param int[] $ids
 * @return bool
 */
function pg_privacy_ws_bulk_words_stay(array $row, array $ids)
{
    $spec = json_decode((string) $row['fields'], true);
    $state = json_decode((string) $row['snapshot'], true);

    if (!is_array($spec) || !is_array($state) || !empty($state['erased'])) {
        return false;
    }

    $reached = pg_privacy_ws_bulk_numbered($spec) ?? array_merge((array) ($state['ids'] ?? array()), (array) ($spec['ids'] ?? array()), array_column(array_filter((array) ($state['sample'] ?? array()), 'is_array'), 'id'));

    if (!array_intersect(array_map('intval', $reached), $ids)) {
        return false;
    }

    $emptied = pg_privacy_ws_bulk_emptied($row, $ids, '');

    if (($emptied !== null) && $emptied['whole']) {
        return false;
    }

    foreach (array($row['reason'], $spec['value'] ?? '', $spec['search'] ?? '', $spec['instruction'] ?? '') as $words) {
        if (is_string($words) && ($words !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * What the screen says of each kind of pg_privacy_ws_left().
 *
 * @return string[]
 */
function pg_privacy_ws_left_texts()
{
    $days = defined('WS_FLOW_RUNS_KEEP') ? (int) (WS_FLOW_RUNS_KEEP / 86400) : 30;

    return array(
        'new'  => lang('Proposals for a new contact still wait for a decision. Check whether one of them is about this person.'),
        'bulk' => lang('A bulk change that also reached other records keeps its reason and the value it gave to all of them.'),
        'runs' => lang(array('string' => 'The results of ended flow runs may still hold the name. They are deleted {var:1} days after the run ends.', 'vars' => array($days))),
        'jobs' => lang('The notes assistants kept while they worked may still hold the name.'),
        'talks' => lang('E-mail, SMS and WhatsApp conversations stay in the Workspace as they are, with the name, the address or number and what was written.'),
        'notes' => lang('Customer notes and other notes staff keep in the Workspace, and the cards on the boards of its channels, stay as they are, imported ones too. They are not searched for the name or the address: look through My Notes and the boards by hand.'),
        'tables' => lang('Data tables keep what staff typed or imported into them: only the cells that link to the person are emptied. A row with the full name in one cell, the e-mail address or the phone number is listed under "Where the name may still stand"; look through Data by hand for the rest.'),
        'mail' => lang('E-mails that were already sent stay with their recipients.'),
    );
}

/**
 * The places in the Workspace that tag the person's contacts, as whoever
 * runs the erasure may open them (ws_record_refs()): what they may not open
 * is neither listed nor counted, nor is a line of the system the erasure
 * empties. Read before the contact goes.
 *
 * @param array $scope
 * @param int   $operator_id
 * @return array|null  messages, tasks, notes, rows, channels, each a list of
 *                     label, url; null on a site without the Workspace
 */
function pg_privacy_ws_places(array $scope, $operator_id)
{
    if (!pg_privacy_ws_load() || !ws_enabled()) {
        return null;
    }

    $places = array('messages' => array(), 'tasks' => array(), 'notes' => array(), 'rows' => array(), 'channels' => array(), 'left' => pg_privacy_ws_left($scope));
    $operator = pg_load_user_row((int) $operator_id);

    if (!is_array($operator)) {
        return $places;
    }

    $viewer = ws_viewer($operator);
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    $ids = pg_privacy_ws_records($scope)['contact'] ?? array();

    foreach ($ids as $id) {
        $refs = ws_record_refs($viewer, 'contact', $id, 200);

        foreach ($refs['messages'] as $message) {
            if (_pg_privacy_ws_message_emptied($message, $ids)) {
                continue;
            }

            $places['messages'][$message['url']] = array('label' => pg_trim_letters($message['channel'] . ' · ' . $message['time'], ' ·'), 'url' => $message['url']);
        }

        foreach ($refs['tasks'] as $task) {
            $url = $base . 'workspace_tasks.php?task=' . (int) $task['id'];
            $places['tasks'][$url] = array('label' => $task['number'] . ' ' . $task['title'], 'url' => $url);
        }

        foreach ($refs['notes'] as $note) {
            $places['notes'][$note['url']] = array('label' => $note['name'], 'url' => $note['url']);
        }

        foreach ($refs['rows'] as $row) {
            $places['rows'][$row['url']] = array('label' => pg_trim_letters($row['table'] . ' · ' . $row['title'], ' ·'), 'url' => $row['url']);
        }

        foreach ($refs['channels'] as $channel) {
            $places['channels'][$channel['url']] = array('label' => $channel['name'], 'url' => $channel['url']);
        }
    }

    return array_map('array_values', $places);
}

/**
 * How many places are listed, for the erasure's line in the audit trail:
 * a number, never a word. Pure.
 *
 * @param array|null $places  pg_privacy_ws_places()
 * @return array
 */
function pg_privacy_ws_places_entry($places)
{
    $rows = array_sum(array_map('count', array_diff_key((array) $places, array('left' => 1))));

    return ($rows > 0) ? array('workspace' => array('rows' => $rows)) : array();
}

/**
 * The places as markup, with what stays said under them. Pure but for
 * lang().
 *
 * @param array|null $places  pg_privacy_ws_places()
 * @return string '' on a site without the Workspace
 */
function pg_privacy_ws_places_html($places)
{
    if (!is_array($places)) {
        return '';
    }

    $labels = array(
        'channels' => lang('Channels'),
        'messages' => lang('Messages'),
        'tasks'    => lang('Tasks'),
        'notes'    => lang('Notes'),
        'rows'     => lang('Table rows'),
    );
    $rows = '';

    foreach ($labels as $kind => $label) {
        if (empty($places[$kind])) {
            continue;
        }

        $links = array_map(function ($place) {
            return '<a class="text-break" href="' . h($place['url']) . '">' . h($place['label']) . '</a>';
        }, $places[$kind]);

        $rows .= '
                        <tr>
                            <td>' . h($label) . '<div class="pg-text-meta d-flex flex-wrap gap-3">' . implode(' ', $links) . '</div></td>
                            <td class="text-end">' . pg_format_number(count($links), 0) . '</td>
                        </tr>';
    }

    $said = array();

    if ($rows !== '') {
        $said[] = lang('These places tag the contact. Only those you may open are listed.');
    }

    $said[] = lang('The conversation in the Workspace is kept. Tasks, comments and answers of Pinegrap AI may still hold the person\'s words.');

    $left = pg_privacy_ws_left_texts();

    foreach ((array) ($places['left'] ?? array()) as $kind) {
        $said[] = $left[$kind];
    }

    return ($rows === '' ? '' : '
                <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Section')) . '</th>
                                <th class="text-end">' . h(lang('Records')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>') . '
                <div class="card-body pg-text-meta">' . implode('<br>', array_map('h', $said)) . '</div>';
}

/**
 * The same as a card of the erasure screen.
 *
 * @param array|null $places  pg_privacy_ws_places()
 * @return string '' on a site without the Workspace
 */
function pg_privacy_ws_places_card($places)
{
    $html = pg_privacy_ws_places_html($places);

    return ($html === '') ? '' : '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('What stays in the Workspace')) . '</span>
                </div>
                <div class="card-body p-0">' . $html . '
                </div>
            </div>';
}
