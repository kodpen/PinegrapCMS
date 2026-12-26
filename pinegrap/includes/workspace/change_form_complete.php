<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a change that completes a submitted form (ws_change_write_form(),
 * changes.php). It completes the record through pg_submitted_form_complete(),
 * as the submission screen and the list do; here is what stands around that:
 * the refusal asked when the change is proposed and again when it is applied,
 * the line of its card, and what an Undo says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

/**
 * Whether a change completes a record that is not complete. An Undo that puts
 * a record back to complete does not: it was completed, and sent, before.
 * Pure.
 *
 * @param array $record ws_change_record('form')
 * @param array $values the change's fields; __back: written by an Undo
 * @return bool
 */
function ws_change_form_completes($record, $values)
{
    return !empty($values['complete']) && empty($values['__back']) && empty($record['complete']);
}

/**
 * The answers a change gives other than the stored ones, by the field's id.
 * Pure.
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
            $given[(string) $field['id']] = (string) $answer;
        }
    }

    return $given;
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
    return (is_array($record) && ws_change_form_completes($record, $values))
        ? pg_submitted_form_complete_missing($record['id'], $record['page_id'], ws_change_form_given($record, $values))
        : '';
}

/**
 * The line of a waiting card whose change completes the record: applying it
 * sends the form's e-mails, when the form has any to send.
 *
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_change_form_complete_warning($record, $values)
{
    if (!is_array($record) || !ws_change_form_completes($record, $values)
        || !pg_submitted_form_completing_sends($record['page_id'], $record['id'], $record['contact_id'], ws_change_form_given($record, $values))) {
        return '';
    }

    return lang('Completing it sends the form\'s e-mails.');
}

/**
 * What an Undo says of a completion it takes back.
 *
 * @param array $record the record as it was before the Undo
 * @param array $values
 * @return string
 */
function ws_change_form_undo_notice($record, $values)
{
    if (empty($values['__back']) || !array_key_exists('complete', $values) || !empty($values['complete'])
        || !pg_submitted_form_completing_sends($record['page_id'], $record['id'], $record['contact_id'])) {
        return '';
    }

    return lang('What was sent when it was completed is not called back.');
}
