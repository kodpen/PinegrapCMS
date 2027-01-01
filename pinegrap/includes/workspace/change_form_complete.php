<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a change that completes a submitted form (ws_change_write_form(),
 * changes.php). It completes the record through pg_submitted_form_complete(),
 * as the submission screen and the list do; here is what stands around that:
 * the refusal asked when the change is proposed and again when it is applied,
 * that only a person's press applies it, and the lines of its card.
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
 * Whether a change makes a submission complete, whatever the record holds
 * now: an update that says so, and a new submission unless it is saved for
 * later. Such a change writes to people, so a person applies it, with
 * a press; so do a reply to a submission and a contact tied to it
 * (change_form_reply.php), whatever they hold. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values the change's fields, as given or as read
 * @return bool
 */
function ws_change_form_finishes($type, $action, $values)
{
    if (((string) $type === 'form') && in_array((string) $action, array('reply', 'contact'), true)) {
        return true;
    }

    if (((string) $type !== 'form') || !in_array((string) $action, array('update', 'create'), true)) {
        return false;
    }

    if (!array_key_exists('complete', (array) $values)) {
        return (string) $action === 'create';
    }

    return ws_change_value(array('bool', 0, '', ''), $values['complete']) !== false;
}

/**
 * ws_change_form_finishes() of a stored proposal. Pure.
 *
 * @param array $row ws_ai_changes (record_type, action, fields as JSON)
 * @return bool
 */
function ws_change_form_row_finishes($row)
{
    $values = array();
    $fields = json_decode((string) ($row['fields'] ?? ''), true);

    foreach (is_array($fields) ? $fields : array() as $item) {
        $values[(string) ($item['name'] ?? '')] = $item['to'] ?? null;
    }

    return ws_change_form_finishes($row['record_type'] ?? '', $row['action'] ?? 'update', $values);
}

/**
 * What an action that runs by itself is told of a change that completes a
 * submission.
 *
 * @return string
 */
function ws_change_form_job_refusal()
{
    return lang('Completing a submitted form writes to people, so a person does it: on the submission\'s own screen or with the button on a card.');
}

/**
 * Why a scheduled action that completes a submission is not saved, and what
 * one that has no channel to ask in says: the way that works.
 *
 * @return string
 */
function ws_change_form_scheduled_refusal()
{
    return lang('Completing a submitted form writes to people, so a person approves it: use a flow with a “Change a record” box and choose the channel it asks in.');
}

/**
 * Whether a job's change waits for a person, where only the names of its
 * fields are known: every change of a submission's status, and every new
 * one. Pure.
 *
 * @param string   $type
 * @param string   $action
 * @param string[] $fields
 * @return bool
 */
function ws_change_form_waits($type, $action, $fields)
{
    return ((string) $type === 'form')
        && (((string) $action === 'create') || (((string) $action === 'update') && in_array('complete', (array) $fields, true)));
}

/**
 * Whether a change completes a record that is not complete. Pure.
 *
 * @param array $record ws_change_record('form')
 * @param array $values the change's fields
 * @return bool
 */
function ws_change_form_completes($record, $values)
{
    return !empty($values['complete']) && empty($record['complete']);
}

/**
 * The answers a change gives other than the stored ones, and the files of
 * its upload fields, by the field's id. Pure but for the ids of those fields.
 *
 * @param array $record
 * @param array $values
 * @return array
 */
function ws_change_form_given($record, $values)
{
    $given = array();

    foreach ((array) ($values['answers'] ?? array()) as $name => $answer) {
        $field = $record['__answer_kinds'][$name] ?? null;

        if ($field && ((string) ($record['__answers'][$name] ?? '') !== (string) $answer)) {
            $given[(string) $field['id']] = (!empty($field['several']) && ((string) $answer !== '')) ? array_values(array_filter(explode("\n", (string) $answer), 'strlen')) : (string) $answer;
        }
    }

    return empty($values['files']) ? $given : $given + ws_cp_form_given($record['page_id'], $values['files']);
}

/**
 * The statements of a person this change completes its record without
 * (pg_submitted_form_statements()), those already ticked left out. Only an
 * assistant's change leaves one out, which "by_assistant" on its record says;
 * a flow's change and a person's typing are asked for it.
 *
 * @param array $record ws_change_record('form')
 * @param array $values
 * @return array field id => how the field is called
 */
function ws_change_form_left($record, $values)
{
    if (empty($record['by_assistant']) || !ws_change_form_completes($record, $values)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
    $left = pg_submitted_form_statements($record['page_id']);

    return $left ? array_diff_key($left, array_filter(pg_submitted_form_quick_stored_fields($record['id'], $record['page_id'])['stored'], 'strlen')) : array();
}

/**
 * Why a change may not complete its record: a required field it leaves empty.
 *
 * @param array|null $record
 * @param array      $values
 * @return string '' when it may, or completes nothing
 */
function ws_change_form_complete_refusal($record, $values)
{
    if (!is_array($record) || !ws_change_form_completes($record, $values)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

    $refusal = pg_submitted_form_complete_missing($record['id'], $record['page_id'], ws_change_form_given($record, $values), ws_change_form_left($record, $values));

    // An assistant is told how a file is given: "answers" do not take one.
    foreach ((($refusal !== '') && !empty($record['by_assistant'])) ? pg_submitted_form_quick_stored_fields($record['id'], $record['page_id'])['fields'] : array() as $field) {
        if (($field['type'] === 'file upload') && !empty($field['required']) && ($refusal === lang(array('string' => '{var:1} is required.', 'vars' => pg_submitted_form_field_caption($field))))) {
            return $refusal . ' ' . ws_change_form_file_road($field['name']);
        }
    }

    return $refusal;
}

/**
 * How a change gives an upload field its file, for whoever left it out. Pure
 * but for lang().
 *
 * @param string $name the field's name
 * @return string
 */
function ws_change_form_file_road($name)
{
    return lang(array('string' => 'Give one of the site\'s files by its id: files: {var:1}.', 'vars' => '{' . json_encode((string) $name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ': {"id": FILE_ID}}'));
}

/**
 * The line of a waiting card whose change completes a submission: what goes
 * out once it is applied, by how many and to which kind of receiver. No
 * address: the whole channel reads the card. A new submission sends none of
 * the form's notifications (ws_ai_agenda_form_write()). A record set back to
 * incomplete sends nothing, and its line says so. An assistant's change names
 * the box it leaves empty (ws_change_form_left()).
 *
 * @param string     $action
 * @param array|null $record null for a new submission
 * @param array      $values
 * @return string '' where the status stays or nothing goes out
 */
function ws_change_form_complete_warning($action, $record, $values)
{
    if ((string) $action === 'create') {
        return ws_change_form_finishes('form', 'create', $values) ? lang('It is added as complete. No notification e-mail goes out.') : '';
    }

    if (is_array($record) && !empty($record['complete']) && array_key_exists('complete', $values) && empty($values['complete'])) {
        return lang('It is set back to incomplete. Nothing is sent.');
    }

    if (!is_array($record) || !ws_change_form_completes($record, $values)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
    $sends = pg_submitted_form_completing_sends($record['page_id'], $record['id'], $record['contact_id'], ws_change_form_given($record, $values));
    $lines = array();

    if ($sends['visitor']) {
        $lines[] = lang('1 e-mail goes to the visitor.');
    }

    if ($sends['staff'] > 0) {
        $lines[] = ($sends['staff'] === 1)
            ? lang('1 e-mail goes to a staff address.')
            : lang(array('string' => '1 e-mail goes to {var:1} staff addresses.', 'vars' => $sends['staff']));
    }

    if ($sends['campaigns']) {
        $lines[] = lang('The form\'s automatic campaigns start.');
    }

    if ($sends['flow'] === 'sure') {
        $lines[] = lang('An automation flow e-mails the visitor.');
    }

    if ($sends['fee_page']) {
        $lines[] = lang('The e-mail of the fee\'s product goes to the visitor.');
    }

    if ($lines) {
        array_unshift($lines, lang('Completing it writes to people.'));
    }

    // Its boxes decide at the run, so nothing is promised.
    if ($sends['flow'] === 'maybe') {
        $lines[] = lang('An automation flow may e-mail the visitor.');
    }

    $said = implode(' ', $lines);
    $left = ws_change_form_left($record, $values);

    // The box nobody ticks for another person, before the change is applied.
    return $left ? trim($said . ' ' . lang(array('string' => 'This required box stays empty, as nobody ticks it for another person: {var:1}', 'vars' => implode(' · ', $left)))) : $said;
}
