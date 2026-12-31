<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a stored submission answered by e-mail, and tied to the contact
 * it is from, as proposed changes (kind form, actions reply and contact of
 * changes.php). The reply goes out through pg_form_reply_send(), as the Reply
 * card of the submission's screen sends it; the contact is tied through
 * pg_submission_customer_tie(), as the box "For the customer" ties one. Both
 * wait for a person's press, whatever proposed them.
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
 * The customer a change ties a stored submission to, under the rule of the
 * box "For the customer": a contact the person may open, with the address the
 * submission holds. A contact merged since goes on as the one that stayed.
 *
 * @param array $viewer
 * @param array $record ws_change_record('form')
 * @param array $values contact: one id
 * @return array customer (pg_submission_customer_tie()), error ('' when it
 *               stands), others (ids of the other contacts of that address the
 *               person may open)
 */
function ws_change_form_contact_named($viewer, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    ws_ai_agenda_form_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

    $refuse = function ($error) {
        return array('customer' => null, 'error' => $error, 'others' => array());
    };
    $ids = array_values((array) ($values['contact'] ?? array()));

    if (count($ids) !== 1) {
        return $refuse(lang('Name one contact.'));
    }

    if (empty($viewer['contacts'])) {
        return $refuse(lang('Access denied.'));
    }

    $fields = (array) pg_submitted_form_fields((int) $record['page_id']);
    $field = pg_submission_customer_field($fields);
    $answers = array();

    if ($field !== null) {
        $answers[(string) $field['name']] = (string) db_value("SELECT data FROM form_data
            WHERE form_id = '" . (int) $record['id'] . "' AND form_field_id = '" . (int) $field['id'] . "' ORDER BY id LIMIT 1");
    }

    $named = ws_ai_agenda_form_customer($viewer, array('contact_id' => (int) $ids[0], 'answers' => $answers), $fields);

    if ($named['error'] !== '') {
        return $refuse($named['error']);
    }

    $user = array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role'], 'manage_contacts' => true);
    $offered = array_map('intval', array_column(pg_submission_customer_contacts($user, $named['customer']['address']), 'id'));

    return $named + array('others' => array_values(array_diff($offered, array((int) $named['customer']['contact_id']))));
}

/**
 * The contact a stored submission is tied to, 0 for none or one that is gone.
 *
 * @param array $record ws_change_record('form')
 * @return int
 */
function ws_change_form_contact_now($record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
    $id = (int) ($record['contact_id'] ?? 0);
    $id = ($id > 0) ? (int) pg_contact_merged_into($id, (int) ($record['submitted_timestamp'] ?? 0)) : 0;

    return ($id > 0) ? (int) db_value("SELECT id FROM contacts WHERE id = '" . $id . "'") : 0;
}

/**
 * ws_change_check() of the two changes: asked when one is proposed and again
 * when it is applied.
 *
 * @param array      $viewer
 * @param string     $action reply or contact
 * @param array|null $record ws_change_record('form')
 * @param array      $values
 * @return string why not, or ''
 */
function ws_change_form_reply_check($viewer, $action, $record, $values)
{
    if (!is_array($record)) {
        return lang('Record not found.');
    }

    if ((string) $action === 'reply') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

        return pg_form_reply_check((int) $record['id'], (string) ($values['message'] ?? ''))['text'];
    }

    $named = ws_change_form_contact_named($viewer, $record, $values);

    if ($named['error'] !== '') {
        return $named['error'];
    }

    $now = ws_change_form_contact_now($record);

    if ($now === 0) {
        return '';
    }

    return ($now === (int) $named['customer']['contact_id'])
        ? lang('The submission is tied to this contact already.')
        : lang('The submission is tied to another contact already.');
}

/**
 * What a proposal keeps beside the values it was given. A reply keeps the
 * address it goes to and the newest answer there was, so that a press after
 * either changed is refused, and holds no tag of the Workspace. A contact that is not the only one of its
 * address is refused until the person chose it.
 *
 * @param array   $viewer the person who asked
 * @param string  $action
 * @param array   $record
 * @param array[] $list   name, from, to
 * @param bool    $by_app proposed by an application: no contact's id is said
 * @return array list, error; asks, the field the person's choice comes in
 *               where that alone is missing (change_asked.php)
 */
function ws_change_form_reply_fill($viewer, $action, $record, $list, $by_app = false)
{
    $values = array_column($list, 'to', 'name');

    if ((string) $action === 'contact') {
        // An answer about the person's choice, not a value of the record.
        $list = array_values(array_filter($list, function ($item) {
            return $item['name'] !== 'chosen';
        }));

        // One made by an earlier step is checked as it is applied.
        if (empty($values['contact']) || !empty($values['chosen'])) {
            return array('list' => $list, 'error' => '');
        }

        $named = ws_change_form_contact_named($viewer, $record, $values);

        if (($named['error'] !== '') || !$named['others']) {
            return array('list' => $list, 'error' => '');
        }

        $error = lang(array('string' => '{var:1} contacts have the e-mail address of this submission. Ask the person which one it is, then propose it again with chosen true.', 'vars' => count($named['others']) + 1));

        return array('list' => $list, 'error' => $error . ($by_app ? '' : ' ' . lang(array('string' => 'The others: {var:1}.', 'vars' => implode(', ', $named['others'])))), 'asks' => 'chosen');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
    $id = (int) $record['id'];
    $rows = array_map('intval', array_column(pg_form_reply_rows($id), 'id'));
    $request = pg_form_reply_request($id);

    foreach ($list as $i => $item) {
        if ($item['name'] === 'message') {
            // A tag would be mailed as it is written, and the name of the
            // record it stands for is not for a customer to read.
            if (preg_match('/<[@#][a-z][a-z_]{1,40}:[0-9]{1,10}>/', (string) $item['to'])) {
                return array('list' => $list, 'error' => lang('The customer reads this text: write it without tags of people or records.'));
            }

            $list[$i]['to'] = pg_form_reply_message((string) $item['to']);
            $list[$i]['seen'] = array(
                'to'      => pg_form_reply_check($id, $list[$i]['to'])['to'],
                'reply'   => $rows ? max($rows) : 0,
                'request' => is_array($request) ? (int) $request['answered_at'] : 0,
            );
        }
    }

    return array('list' => $list, 'error' => '');
}

/**
 * Why a reply proposed earlier no longer goes out: it would go to another
 * address than the card showed, or somebody answered meanwhile.
 *
 * @param array   $viewer
 * @param array   $record
 * @param array[] $fields the proposal's items
 * @return string '' when it stands
 */
function ws_change_form_reply_moved($viewer, $record, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
    $id = (int) $record['id'];
    $seen = (array) (array_column($fields, 'seen', 'name')['message'] ?? array());

    if (!isset($seen['to'], $seen['reply'], $seen['request'])) {
        return lang('Invalid request.');
    }

    if ((string) get_submitter_email_address($id) !== (string) $seen['to']) {
        return lang('The e-mail address of this submission changed after the reply was proposed, so it was not sent.');
    }

    $newer = pg_form_reply_newer(pg_form_reply_rows($id), $seen['reply'], (int) $viewer['id']);

    if ($newer !== null) {
        return lang(array('string' => '{var:1} answered this submission after the reply was proposed, so it was not sent.', 'vars' => pg_form_reply_who($newer)));
    }

    return pg_form_reply_request_newer(pg_form_reply_request($id), $seen['request'])
        ? lang('The support request of this submission was answered after the reply was proposed, so it was not sent.') : '';
}

/**
 * The card's rows of a reply: who gets it, and the whole text with its lines,
 * as it will be read.
 *
 * @param array[] $fields the proposal's items
 * @return array[] name, label, from, to, html
 */
function ws_change_form_reply_rows($fields)
{
    $rows = array();

    foreach ($fields as $item) {
        if (($item['name'] ?? '') !== 'message') {
            continue;
        }

        $to = (string) ($item['seen']['to'] ?? '');
        $text = (string) ($item['to'] ?? '');
        $rows[] = array('name' => 'reply_to', 'label' => lang('To'), 'from' => '', 'to' => $to, 'html' => '');
        $rows[] = array('name' => 'message', 'label' => lang('Message'), 'from' => '', 'to' => $text, 'html' => str_replace("\n", '<br>', h($text)));
    }

    return $rows;
}

/**
 * The line of a waiting card: that a reply mails the customer and who
 * answered before it, or that the contact is not the only one of its address.
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $id     forms.id
 * @param array  $values
 * @return string
 */
function ws_change_form_reply_warning($viewer, $action, $id, $values)
{
    if ((string) $action === 'reply') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
        $rows = pg_form_reply_rows((int) $id);
        $before = $rows[0] ?? null;

        return lang('E-mails the customer') . '.'
            . (is_array($before) ? ' ' . lang(array('string' => '{var:1} has answered this submission before.', 'vars' => pg_form_reply_who($before))) : '');
    }

    $record = ws_change_record('form', (int) $id);
    $others = is_array($record) ? count(ws_change_form_contact_named($viewer, $record, $values)['others']) : 0;

    return ($others > 0) ? lang(array('string' => '{var:1} contacts have the e-mail address of this submission.', 'vars' => $others + 1)) : '';
}

/**
 * Writes either change.
 *
 * @param array  $viewer who pressed
 * @param string $action
 * @param array  $record
 * @param array  $values
 * @return array ok, error, id, notice
 */
function ws_change_form_reply_write($viewer, $action, $record, $values)
{
    $id = (int) $record['id'];
    $out = array('ok' => false, 'error' => '', 'id' => $id, 'notice' => '');

    if ((string) $action === 'contact') {
        $refusal = ws_change_form_reply_check($viewer, 'contact', $record, $values);

        if ($refusal !== '') {
            return array('error' => $refusal) + $out;
        }

        $named = ws_change_form_contact_named($viewer, $record, $values);
        $contact_id = pg_submission_customer_tie((int) $record['page_id'], $id, (string) $record['reference_code'], !empty($record['complete']), (int) $viewer['id'], $named['customer']);

        if ($contact_id < 1) {
            return array('error' => lang('The submission could not be saved.')) + $out;
        }

        ws_change_log(lang(array('string' => 'The submitted form ({var:1}) was tied to a contact in the Workspace.', 'vars' => (string) $record['reference_code'])));

        return array('ok' => true) + $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
    $error = pg_form_reply_send($id, (int) $viewer['id'], (string) ($values['message'] ?? ''), $outcome);

    // The mail left though its line was not kept: a failed change would be
    // tried again and mail the customer twice.
    if (($error !== '') && ($outcome['code'] !== 'not_kept')) {
        return array('error' => $error) + $out;
    }

    ws_change_log(lang(array('string' => 'A reply to the submitted form ({var:1}) was sent in the Workspace.', 'vars' => (string) $record['reference_code'])));

    return array('ok' => true, 'notice' => $error, 'kinds' => ws_change_said_kinds($error, array('form' => $id))) + $out;
}
