<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - applies a chain of changes (change_chain_steps.php), one step
 * a request, in order, by the person who asked for it and by nobody else:
 * no tier, leave, job, flow or application applies a step.
 *
 * - The chain is locked for the press; a second one, from another window,
 *   is told so and runs nothing. Each step is taken by its own row as any
 *   proposal is (ws_change_apply()), so none is written twice.
 * - A step is checked with the person's rights as they are now. One done
 *   already counts as done and gives the record it found.
 * - A step that fails, or whose record changed, stops the chain. What was
 *   applied stays; "again" checks that step anew and goes on, "leave" closes
 *   what was not applied.
 * - A step that needs a tick, or an earlier one that was not applied, waits.
 *
 * What the chain shows is change_chain_card.php.
 *
 * Loaded with require_once where a chain is pressed or a step undone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_relaid.php');

/**
 * Writes what the chain keeps of a step into its row, beside whatever else
 * the snapshot holds by now. An erased row is left as it is.
 *
 * @param int   $change_id
 * @param array $meta      ws_change_chain_meta()
 */
function ws_change_chain_meta_keep($change_id, $meta)
{
    $row = db_item("SELECT record_type, snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");

    if (!is_array($row) || ws_change_erased($row)) {
        return;
    }

    $snapshot = json_decode((string) $row['snapshot'], true);
    $snapshot = array('chain' => $meta) + (is_array($snapshot) ? $snapshot : array());
    db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), (int) $change_id));
}

/**
 * Moves a step from one of the states given to another; false when it is in
 * none of them any more.
 *
 * @param array    $step   ws_ai_changes
 * @param string[] $from
 * @param string   $to
 * @param int      $person decided_by
 * @param string   $error
 * @param int      $record_id its record, 0 to leave it
 * @return bool
 */
function ws_change_chain_move($step, $from, $to, $person, $error = '', $record_id = 0)
{
    db_q("UPDATE ws_ai_changes SET status = ?, error = ?, decided_by = ?, decided_at = ?" . (($record_id > 0) ? ", record_id = '" . (int) $record_id . "'" : '') . "
        WHERE id = ? AND status IN ('" . implode("','", array_map('e', $from)) . "')", array($to, mb_substr((string) $error, 0, 250), (int) $person, ($to === 'pending') ? 0 : time(), (int) $step['id']));

    return (mysqli_affected_rows(db::$con) === 1);
}

/**
 * Whether what a step does is done already, whoever did it: every value an
 * update sets is there, the parcel was marked as shipped, the quote has its
 * invoice, the order has the document. What cannot be read from the record is never taken for done.
 *
 * @param array $row ws_ai_changes
 * @return array|null type and id of the record it found, or null
 */
function ws_change_chain_already($row)
{
    $type = (string) $row['record_type'];
    $action = (string) $row['action'];
    $kind = ws_change_types()[$type] ?? null;

    // A return this very step opened before it died.
    if (($type === 'return') && ($action === 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        return ws_return_open_already(array_column((array) json_decode((string) $row['fields'], true), 'to', 'name'), (int) $row['requested_by'], (int) (ws_change_chain_meta($row)['began'] ?? 0));
    }

    $record = ($kind && ($action !== 'create') && ((int) $row['record_id'] > 0)) ? ws_change_record($type, (int) $row['record_id']) : null;
    $fields = json_decode((string) $row['fields'], true);

    if (!is_array($record) || !is_array($fields)) {
        return null;
    }

    $same = array('type' => $type, 'id' => (int) $row['record_id']);

    if (($type === 'order') && ($action === 'ship')) {
        ws_order_ship_load();
        $address = ws_order_ship_address_id(array_column($fields, 'to', 'name'), ws_order_ship_addresses((int) $record['id']));

        return (($address > 0) && pg_order_ship_mark_has_told((int) $record['id'], $address)) ? $same : null;
    }

    // Tied to that very contact by now. A reply is never taken for sent.
    if (($type === 'form') && ($action === 'contact')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');
        $contact_id = (int) (((array) (array_column($fields, 'to', 'name')['contact'] ?? array()))[0] ?? 0);
        $now = ws_change_form_contact_now($record);

        return (($now > 0) && ($now === (int) pg_contact_merged_into($contact_id))) ? $same : null;
    }

    if (($type === 'return') && ($action === 'label')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        return ws_return_label_read($record)['made'];
    }

    if (($type === 'return') && ($action === 'return_inv')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');

        return ws_return_invoice_read(ws_change_viewer_for_id((int) $row['requested_by']), $record)['made'];
    }

    if (ws_order_document_is($type, $action)) {
        return ws_order_documents_already(ws_change_viewer_for_id((int) $row['requested_by']), $action, (int) $record['id'], array_column($fields, 'to', 'name'));
    }

    // The mail this very step made before it died.
    if (($type === 'booking') && ($action === 'email')) {
        $began = (int) (ws_change_chain_meta($row)['began'] ?? 0);

        // The function looks five minutes further back.
        return (($began > 0) && pg_booking_message_mailed((int) $record['id'], 'confirmed', $began + 300)) ? $same : null;
    }

    if ($type === 'erp_invoice') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');

        return (ws_erp_invoice_read($action, (int) $record['id'])['key'] === 'already') ? $same : null;
    }

    if (($type === 'erp_account') && ($action === 'remind')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');

        return (ws_erp_reminder_read((int) $record['id'])['key'] === 'already') ? $same : null;
    }

    if (($type === 'erp_quote') && ($action === 'invoice')) {
        return ((int) ($record['invoice_id'] ?? 0) > 0) ? array('type' => 'invoice', 'id' => (int) $record['invoice_id']) : null;
    }

    if (($type === 'erp_quote') && ($action !== 'update')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');

        return ws_quote_already($row, $record) ? $same : null;
    }

    if (($action !== 'update') || !$fields) {
        return null;
    }

    if (($type === 'return') && ws_change_chain_return_stands($record, array_column($fields, 'to', 'name'))) {
        return $same;
    }

    foreach ($fields as $item) {
        $field = ws_change_field($kind, (string) $item['name']);

        // Why an order was cancelled, and what became of its stock, is asked
        // for beside its status alone.
        if (($type === 'order') && in_array($item['name'], array('cancellation_reason', 'restock', 'restock_sent'), true)) {
            continue;
        }

        // As why a booking was, which goes to its notes.
        if (($type === 'booking') && ($item['name'] === 'reason')) {
            continue;
        }

        if (!$field || !empty($item['new']) || (($field[3] === '') && !empty($item['to']))) {
            return null;
        }

        // Of a map or a list only what the change itself alters counts.
        $laid = ($field[3] !== '') ? ws_change_relaid($field, $item, $record) : null;

        if ($laid && ($laid['gone'] || ($laid['item']['from'] !== $laid['item']['to']))) {
            return null;
        }
    }

    return $same;
}

/**
 * The step laid on the record as it is now, once its record changed under
 * it: the card shows the values, and only then may the person try again. Of
 * a map or a list only what the change alters is laid (change_relaid.php).
 * Where that is gone from the record the step stays as it was, and stopped.
 *
 * @param array  $row ws_ai_changes
 * @param string $why what the refusal said
 * @return string what the card says of it
 */
function ws_change_chain_relay($row, $why = '')
{
    $kind = ws_change_types()[(string) $row['record_type']] ?? null;
    $record = $kind ? ws_change_record((string) $row['record_type'], (int) $row['record_id']) : null;
    $fields = json_decode((string) $row['fields'], true);

    $says = lang('The record changed after this was proposed. Look at the values as they are now and try again.');

    // An invoice's refusal names what changed, and what to check first.
    if (is_array($record) && is_array($fields) && ((string) $row['record_type'] === 'erp_invoice') && in_array((string) $row['action'], array('issue', 'payment', 'email'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $laid = ws_erp_invoice_relaid((string) $row['action'], $record, $fields);
        $fields = $laid['fields'];
        $says = ($laid['error'] !== '') ? $laid['error'] : $why;
    } elseif (((string) $row['record_type'] === 'form') && ((string) $row['action'] === 'reply') && ($why !== '')) {
        // Somebody else answered, or the address is another one: only the
        // refusal says which. An address this chain itself corrected is shown.
        $fields = ws_change_chain_reply_address($row, (array) $fields);

        if (!$fields) {
            return $why;
        }
    } elseif (!is_array($record) || !is_array($fields) || ((string) $row['action'] !== 'update')) {
        return $says;
    }

    foreach (((string) $row['action'] === 'update') ? $fields : array() as $index => $item) {
        $field = ws_change_field($kind, (string) $item['name']);

        if (!$field || ($field[3] === '')) {
            continue;
        }

        $laid = ws_change_relaid($field, $item, $record);

        // Laid without it, the next press would write the rest and call the
        // whole step done.
        if ($laid['gone']) {
            return ($field[0] === 'answers')
                ? lang(array('string' => 'The form has no field named {var:1} that is filled here. The fields are: {var:2}.', 'vars' => array(implode(', ', $laid['gone']), implode(', ', array_keys(ws_change_current_value($field, $record))))))
                : lang('A text of this change is no longer on the page. Ask the assistant again.');
        }

        $fields[$index] = $laid['item'];
    }

    db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array(json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $row['id']));

    return $says;
}

/**
 * A reply's fields with the address it goes to now, where an earlier step of
 * its own chain corrected the submission's answers. What it knows of other
 * answers stays, so one given meanwhile still stops it.
 *
 * @param array   $row    ws_ai_changes
 * @param array[] $fields its items
 * @return array[] none where the refusal is about something else
 */
function ws_change_chain_reply_address($row, $fields)
{
    if ((int) ($row['chain_id'] ?? 0) <= 0) {
        return array();
    }

    $address = (string) get_submitter_email_address((int) $row['record_id']);
    $moved = false;

    foreach ($fields as $index => $item) {
        if (isset($item['seen']['to']) && ((string) $item['seen']['to'] !== $address) && ($address !== '')) {
            $fields[$index]['seen']['to'] = $address;
            $moved = true;
        }
    }

    if (!$moved) {
        return array();
    }

    $before = db_values("SELECT fields FROM ws_ai_changes WHERE chain_id = '" . (int) $row['chain_id'] . "' AND chain_position < '" . (int) $row['chain_position'] . "'
        AND record_type = 'form' AND action = 'update' AND record_id = '" . (int) $row['record_id'] . "' AND status = 'applied'");

    foreach ((array) $before as $kept) {
        if (in_array('answers', array_column((array) json_decode((string) $kept, true), 'name'), true)) {
            return $fields;
        }
    }

    return array();
}

/**
 * Why a step waits for an earlier one, or ''.
 *
 * @param array   $step  ws_ai_changes
 * @param array[] $steps the chain's
 * @return string
 */
function ws_change_chain_waits($step, $steps)
{
    $states = array_column($steps, 'status', 'chain_position');

    foreach ((array) (ws_change_chain_meta($step)['after'] ?? array()) as $position) {
        if (($states[$position] ?? '') !== 'applied') {
            return lang(array('string' => 'Step {var:1} was not applied, and this one needs it. Leave the rest.', 'vars' => (int) $position));
        }
    }

    return '';
}

/**
 * A step made on the record of an earlier one, laid on that record now it is
 * there: checked whole, with the rights of the person who asked, and its row
 * written as any other proposal's.
 *
 * @param array   $step  ws_ai_changes
 * @param array[] $steps the chain's
 * @param array   $viewer
 * @return array ok, error, same (nothing in it differs any more), step
 */
function ws_change_chain_ready($step, $steps, $viewer)
{
    $meta = ws_change_chain_meta($step);

    if (empty($meta['on']) || !is_array($meta['raw'] ?? null)) {
        return array('ok' => true, 'error' => '', 'same' => false, 'step' => $step);
    }

    $made = array();

    foreach ($steps as $other) {
        $record = ws_change_chain_made($other);

        if ($record) {
            $made['new:step' . (int) $other['chain_position']] = $record['id'];
        }
    }

    $one = function ($value) use ($made) {
        return is_string($value) ? ($made[trim($value)] ?? $value) : $value;
    };

    $item = $meta['raw'];
    $kind = ws_change_types()[(string) $step['record_type']] ?? array('fields' => array());

    foreach ((array) $item['fields'] as $name => $value) {
        if ((string) (ws_change_field($kind, (string) $name)[0] ?? '') === 'ids') {
            $item['fields'][$name] = is_array($value) ? array_map($one, $value)
                : (is_string($value) ? implode(', ', array_map($one, array_map('trim', explode(',', $value)))) : $value);
        }
    }

    $item['id'] = (int) ($made['new:step' . (int) $meta['on']] ?? 0);
    $ask = function () use ($item, $viewer, $step) {
        return ws_changes_input(array($item), (int) $viewer['id'], (int) $step['channel_id'], (int) ($step['task_id'] ?? 0), true, false, array(), array());
    };

    // A job's step may name the pictures of that job.
    if ((int) ($step['assist_job_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $checked = ws_assist_picture_within((int) $step['assist_job_id'], $ask);
    } else {
        $checked = $ask();
    }

    if (!$checked['ok']) {
        $step = array('record_id' => $item['id']) + $step;
        // Refused because the label or the return invoice it makes is there: the step is done.
        $same = !empty($checked['same']) || (in_array((string) $step['action'], array('label', 'return_inv'), true) && ws_change_chain_already($step));

        return array('ok' => false, 'error' => preg_replace('/^changes\[0\]: /', '', (string) $checked['error']), 'same' => $same, 'step' => $step);
    }

    $row = $checked['rows'][0];
    $before = $step;
    $step['record_id'] = (int) $row['record_id'];
    $step['fields'] = json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    db_q("UPDATE ws_ai_changes SET record_id = ?, fields = ? WHERE id = ? AND status = 'pending'", array($step['record_id'], $step['fields'], (int) $step['id']));

    if ((string) $step['record_type'] === 'erp_invoice') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $why = ws_erp_invoice_step_moved($before, (array) (ws_change_chain_meta((array) (array_column($steps, null, 'chain_position')[(int) $meta['on']] ?? array()))['made'] ?? array()), $row['fields']);
    }

    return array('ok' => (($why ?? '') === ''), 'error' => $why ?? '', 'same' => false, 'step' => $step);
}

/**
 * Whether a step whose write died before it answered may be run again: only
 * a plain update, which sets the same values once more and does nothing
 * beside.
 *
 * @param array $step ws_ai_changes
 * @return bool
 */
function ws_change_chain_repeats($step)
{
    return ((string) $step['action'] === 'update') && (ws_change_row_tier($step) !== WS_TIER_IRREVERSIBLE);
}

/**
 * Runs the step a chain stands at.
 *
 * @param array    $viewer  the person who asked
 * @param array    $step    ws_ai_changes, pending
 * @param array[]  $steps   the chain's
 * @param string[] $choices what the person set for this step at the press
 * @return array ok, error, warnings
 */
function ws_change_chain_run($viewer, $step, $steps, $choices)
{
    $answer = function ($error, $warnings = array()) {
        return array('ok' => ($error === ''), 'error' => $error, 'warnings' => $warnings);
    };

    $waits = ws_change_chain_waits($step, $steps);

    if ($waits !== '') {
        return $answer($waits);
    }

    $ready = ws_change_chain_ready($step, $steps, $viewer);
    $step = $ready['step'];
    $meta = ws_change_chain_meta($step);
    $check = $ready['ok'] ? ws_change_apply_check($viewer, (int) $step['id'], $choices, (int) $step['chain_id'])
        : array('ok' => $ready['same'], 'error' => $ready['error']);

    // Done before: the row says so and nothing is written. Asked before the
    // tick, which there is nothing left to give for.
    $found = ($check['ok'] || !empty($check['tick'])) ? ws_change_chain_already($step) : null;

    if ($ready['same'] && !$found) {
        $found = array('type' => (string) $step['record_type'], 'id' => (int) $step['record_id']);
    }

    $close = function ($found, $from) use ($meta, $step, $steps, $viewer, $answer) {
        unset($meta['raw'], $meta['began']);
        ws_change_chain_meta_keep((int) $step['id'], array('already' => true, 'made' => $found) + $meta);

        if (!ws_change_chain_move($step, array($from), 'applied', (int) $viewer['id'], '', (int) $step['record_id'])) {
            return $answer(lang('Somebody has already decided about this proposal.'));
        }

        ws_change_told_job($step);
        ws_change_chain_logged($step, count($steps), lang('already done'));

        return $answer('');
    };

    if ($found) {
        return $close($found, 'pending');
    }

    if (!$check['ok']) {
        // Without its tick the step waits where it is.
        if (empty($check['tick'])) {
            ws_change_chain_move($step, array('pending'), 'failed', (int) $viewer['id'], $check['error']);
            ws_change_chain_logged($step, count($steps), lang('not applied'));
        }

        return $answer($check['error']);
    }

    ws_change_chain_meta_keep((int) $step['id'], array('began' => time()) + $meta);
    $done = ws_change_apply($viewer, (int) $step['id'], false, $choices, (int) $step['chain_id']);
    unset($meta['began']);

    // A document, or a return's label, somebody else made in the same moment
    // is there.
    if (!$done['ok'] && (ws_change_document_is($step['record_type'], $step['action']) || ((string) $step['action'] === 'label')) && ($found = ws_change_chain_already($step))) {
        return $close($found, 'failed');
    }

    if ($done['ok']) {
        unset($meta['raw']);
        $row = (array) db_item("SELECT record_type, action, record_id FROM ws_ai_changes WHERE id = '" . (int) $step['id'] . "'");

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php');
        $made = ws_change_made_by((string) $step['record_type'], (string) $step['action'], (array) ($done['done'] ?? array()));

        if ($made) {
            $meta['made'] = $made;
        } elseif (ws_change_chain_makes((string) $step['record_type'], (string) $step['action']) !== '') {
            $meta['made'] = array('type' => (string) $step['record_type'], 'id' => (int) ($row['record_id'] ?? 0));
        }
    } elseif (!empty($done['stale'])) {
        // The card says why and shows the record as it is now.
        $done['error'] = ws_change_chain_relay($step, (string) $done['error']);
        db_q("UPDATE ws_ai_changes SET error = ? WHERE id = ? AND status = 'stale'", array(mb_substr($done['error'], 0, 250), (int) $step['id']));
        $meta['moved'] = true;
    }

    ws_change_chain_meta_keep((int) $step['id'], $meta);
    ws_change_chain_logged($step, count($steps), $done['ok'] ? lang('applied') : lang('not applied'));

    return $answer((string) $done['error'], (array) ($done['warnings'] ?? array()));
}

/**
 * A step's end in the activity log, in the name of the person who pressed:
 * the kind and its place in the chain, no value and no name.
 *
 * @param array  $step  ws_ai_changes
 * @param int    $total
 * @param string $end
 */
function ws_change_chain_logged($step, $total, $end)
{
    $kind = ws_change_types()[(string) $step['record_type']]['label'] ?? (string) $step['record_type'];
    log_activity(lang(array('string' => 'Workspace: step {var:1} of {var:2} of proposed changes #{var:3} ({var:4}): {var:5}',
        'vars' => array((int) $step['chain_position'], (int) $total, (int) $step['chain_id'], $kind, $end))));
}

/**
 * The person's press on a chain.
 *
 * @param array    $viewer
 * @param int      $chain_id
 * @param string   $do       step: runs the step it stands at; again: runs
 *                           the one that stopped it once more; skip: leaves
 *                           one waiting step out; leave: closes what was not
 *                           applied, the whole chain when nothing was
 * @param int      $position the step the person saw it stand at, of a skip
 *                           the one left out; a chain that moved on meanwhile
 *                           runs nothing
 * @param string[] $choices  what the person set for that step
 * @param bool|null $files   whether the documents go into the channel, null
 *                           to leave it as it was
 * @return array ok, error, warnings, chain (ws_change_chain_card())
 */
function ws_change_chain_act($viewer, $chain_id, $do, $position = 0, $choices = array(), $files = null)
{
    $chain_id = (int) $chain_id;

    $answer = function ($error, $warnings = array()) use ($viewer, $chain_id) {
        return array('ok' => ($error === ''), 'error' => $error, 'warnings' => $warnings, 'chain' => ws_change_chain_card($viewer, $chain_id));
    };

    if (!ws_changes_ready() || !ws_change_chain_read($chain_id, (int) ($viewer['id'] ?? 0))) {
        return array('ok' => false, 'error' => lang('Only the person who asked can apply these steps.'), 'warnings' => array(), 'chain' => null);
    }

    if (!in_array($do, array('step', 'again', 'skip', 'leave'), true)) {
        return $answer(lang('Invalid request.'));
    }

    // Lock names belong to the whole database server.
    $lock = 'pg_ws_chain_' . md5((defined('DB_DATABASE') ? DB_DATABASE . '@' . DB_HOST : (string) db_value("SELECT DATABASE()")) . '|' . $chain_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return $answer(lang('These steps are being applied in another window. Look again in a moment.'));
    }

    try {
        if ($files !== null) {
            ws_change_chain_files_keep(ws_change_chain_read($chain_id, (int) $viewer['id'])[0], $files);
        }

        $steps = ws_change_chain_read($chain_id, (int) $viewer['id']);
        $chain = ws_change_chain_state($steps);
        $step = $chain['step'];
        $wanted = array('step' => array('waiting'), 'skip' => array('waiting'), 'again' => array('stopped'), 'leave' => array('waiting', 'stopped'));

        if ($chain['state'] === 'running') {
            return $answer(lang('A step is being applied. Look again in a moment.'));
        }

        // Any waiting step may be left out, not only the one it stands at:
        // the ones that wait on it go first.
        if ($do === 'skip') {
            foreach ($steps as $one) {
                $step = (((int) $one['chain_position'] === (int) $position) && ($one['status'] === 'pending')) ? $one : $step;
            }
        }

        if (!in_array($chain['state'], $wanted[$do], true) || ((int) $step['chain_position'] !== (int) $position)) {
            return $answer(lang('These steps have moved on since you looked: see where they stand now.'));
        }

        if ($do === 'leave') {
            $error = ws_change_chain_leave($viewer, $steps, $chain['applied']);
            $result = array('error' => $error, 'warnings' => array());
        } elseif ($do === 'skip') {
            $result = array('error' => ws_change_chain_skip($viewer, $step, $steps), 'warnings' => array());
        } else {
            if ($do === 'again') {
                $refusal = ws_change_chain_again($viewer, $step);

                if ($refusal !== '') {
                    return $answer($refusal);
                }

                $steps = ws_change_chain_read($chain_id, (int) $viewer['id']);
                $step = ws_change_chain_state($steps)['step'];
            }

            $result = ws_change_chain_run($viewer, $step, $steps, $choices);
        }

        $steps = ws_change_chain_read($chain_id, (int) $viewer['id']);
        $chain = ws_change_chain_state($steps);

        if (($chain['state'] === 'done') && ($chain['applied'] > 0)) {
            ws_change_chain_told($viewer, $steps);
            $result['warnings'] = array_merge($result['warnings'], ws_change_chain_files_post($viewer, $steps));
        }

        ws_message_touch($steps[0]['message_id']);
    } finally {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    return $answer((string) $result['error'], $result['warnings']);
}

/**
 * Puts the step that stopped the chain back to be run once more; the reason
 * when it may not be.
 *
 * @param array $viewer
 * @param array $step   ws_ai_changes, failed or stale
 * @return string
 */
function ws_change_chain_again($viewer, $step)
{
    // A write that died may have done its work: it is run once more only
    // where that is plain to see, or where it does no harm.
    if (!empty(ws_change_chain_meta($step)['began']) && !ws_change_chain_repeats($step) && (ws_change_chain_already($step) === null)) {
        return lang('This step stopped in the middle, so it is not run a second time. Check the record and leave the rest.');
    }

    return ws_change_chain_move($step, array('failed', 'stale'), 'pending', 0) ? '' : lang('Somebody has already decided about this proposal.');
}

/**
 * Leaves the step the chain stands at out; the reason when a later one needs
 * it.
 *
 * @param array   $viewer
 * @param array   $step
 * @param array[] $steps
 * @return string
 */
function ws_change_chain_skip($viewer, $step, $steps)
{
    $needed = ws_change_chain_later_rest($step, $steps);

    if ($needed > 0) {
        return lang(array('string' => 'Step {var:1} needs this one, so it cannot be left out alone.', 'vars' => $needed));
    }

    if (!ws_change_chain_move($step, array('pending'), 'dismissed', (int) $viewer['id'])) {
        return lang('Somebody has already decided about this proposal.');
    }

    ws_change_told_job($step);

    return '';
}

/**
 * Closes the steps that were not applied. The one that failed keeps its
 * reason.
 *
 * @param array   $viewer
 * @param array[] $steps
 * @param int     $applied
 * @return string the error, '' when they are closed
 */
function ws_change_chain_leave($viewer, $steps, $applied)
{
    foreach ($steps as $step) {
        if (!in_array((string) $step['status'], array('pending', 'failed', 'stale'), true)
            || !ws_change_chain_move($step, array((string) $step['status']), 'dismissed', (int) $viewer['id'], (string) $step['error'])) {
            continue;
        }

        $meta = ws_change_chain_meta($step);
        unset($meta['raw']);
        ws_change_chain_meta_keep((int) $step['id'], $meta);
        ws_change_told_job($step);
        ws_change_chain_logged($step, count($steps), lang('left'));
    }

    return '';
}

/**
 * Why an applied step may not be undone: a later one stands on it. '' when
 * nothing does.
 *
 * @param array $change ws_ai_changes
 * @return string
 */
function ws_change_chain_undo_refusal($change)
{
    $rests = ws_change_chain_later_rest($change, ws_change_chain_read((int) $change['chain_id'], (int) $change['requested_by']));

    return ($rests > 0) ? lang(array('string' => 'Step {var:1} stands on this one, so it cannot be undone.', 'vars' => $rests)) : '';
}

/**
 * Posts what became of the chain as one locked line under the answer. A
 * chain on a task leaves it on the task's card.
 *
 * @param array   $viewer
 * @param array[] $steps
 */
function ws_change_chain_told($viewer, $steps)
{
    $first = $steps[0];
    $channel = ((int) $first['channel_id'] > 0) ? ws_channel($first['channel_id']) : null;

    if (!$channel || array_filter(array_column($steps, 'decision_message_id'))) {
        return;
    }

    $body = ws_change_chain_result_text($viewer, $steps, $channel);
    // The one word of all these steps: never held back by how much the
    // person wrote in the last minute.
    $sent = ws_message_send($viewer, $channel, mb_substr(ws_ai_voice($body, $first), 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'parent_id' => (int) $first['message_id'], 'unattended' => true));

    if (!$sent['ok']) {
        return;
    }

    $decision_id = (int) $sent['message_id'];
    db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");
    ws_thread_copy_sync($decision_id);
    db("UPDATE ws_ai_changes SET decision_message_id = '" . $decision_id . "' WHERE chain_id = '" . (int) $first['chain_id'] . "' AND requested_by = '" . (int) $viewer['id'] . "'");
}
