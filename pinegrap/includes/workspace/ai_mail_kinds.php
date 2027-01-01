<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the state of an e-mail conversation as a change an assistant
 * proposes (kind mail_state of ws_change_types()): its status (open,
 * waiting, closed) and who holds it, for one conversation or for a list of
 * them as one bulk card (bulk.php). The person who asked applies it under
 * the rule of the conversation's own card (ws_mail_conversation_check()),
 * and it is written the way that card writes it (ws_mail_conversation_set()).
 *
 * What each conversation had and what it was given is kept with the change
 * (undo in ws_ai_changes.snapshot), so Undo gives back the status and the
 * holder it had, and leaves alone one that was changed since. Undo is open
 * for 7 days, also when the person pressed Apply themselves.
 *
 * A mailbox that is no support box shows no status and no holder: the
 * change is refused there. No text written here for a person holds a
 * conversation's id; a subject or a sender is shown only to somebody who
 * reads the channel the conversation is kept in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_list.php');

/**
 * The most conversations one card changes: its Undo is one request.
 */
define('WS_AI_MAIL_BULK_MAX', 200);

/**
 * The permissions the kind is proposed under: those of PATCH
 * /workspace/mail/conversations/{id}. Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_mk_scopes()
{
    return array(
        'mail_state' => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
    );
}

/**
 * The kind this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * where the mailboxes are there.
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_mk_kinds()
{
    if (!function_exists('ws_mail_ready') || !ws_mail_ready() || !function_exists('ws_mail_conversation_set')) {
        return array();
    }

    return array(
        'mail_state' => array(
            'label'   => lang('E-mail conversation'),
            'area'    => 'contacts', 'hint' => 'close, take over',
            'right'   => '',
            'tag'     => '',
            'scope'   => ws_ai_mk_scopes()['mail_state']['scopes'][0],
            'table'   => 'ws_mail_conversations',
            'actions' => array('update'),
            'names'   => array('__label'),
            'fields'  => array(
                'status' => array('enum', array_keys(ws_mail_statuses()), lang('Status'), 'status'),
                'holder' => array('text', 20, lang('Held by'), '__holder'),
            ),
            'guide'   => 'The state of an e-mail conversation list_mail or read_mail_conversation gave (id). status closed also means "needs no answer"; waiting waits for the customer. holder is me (the person who asked), none (nobody) or a user id of somebody who may answer in its channel. Several conversations are one propose_bulk_change with scope ids, never one change each. Name the e-mails to the person by subject and sender, never by id. It can be undone; an answer to the customer is kind mail_reply. A mailbox that is no support box keeps no status or holder',
        ),
    );
}

/**
 * The holder as the change keeps it: a user id, or none. me is the person
 * who asked, a tag its id. Anything else is given back as it came, for the
 * check to refuse. Pure.
 *
 * @param mixed $value
 * @param int   $asker_id
 * @return string
 */
function ws_ai_mk_holder($value, $asker_id)
{
    $text = is_scalar($value) ? strtolower(trim((string) $value)) : '';

    if (preg_match('/^<?@?user:([0-9]{1,10})>?$/', $text, $match)) {
        $text = $match[1];
    }

    if ($text === 'me') {
        return ((int) $asker_id > 0) ? (string) (int) $asker_id : $text;
    }

    if (in_array($text, array('0', 'none', 'nobody'), true)) {
        return 'none';
    }

    return ctype_digit($text) ? (string) (int) $text : $text;
}

/**
 * A proposal's fields with the holder as the change keeps it. Pure.
 *
 * @param array $fields field => value as sent
 * @param int   $asker_id
 * @return array
 */
function ws_ai_mk_fields($fields, $asker_id)
{
    if (array_key_exists('holder', (array) $fields)) {
        $fields['holder'] = ws_ai_mk_holder($fields['holder'], $asker_id);
    }

    return (array) $fields;
}

/**
 * What ws_change_record() adds to a conversation: its holder as the change
 * names one, and its name, the subject and who wrote. Pure but for lang().
 *
 * @param array $row ws_mail_conversations
 * @return array
 */
function ws_ai_mk_record_of($row)
{
    $row['__holder'] = ((int) ($row['assignee_id'] ?? 0) > 0) ? (string) (int) $row['assignee_id'] : 'none';
    $row['__label'] = ws_ai_mk_label($row);

    return $row;
}

/**
 * A conversation's name for a person: its subject and its sender. Pure but
 * for lang().
 *
 * @param array $row ws_mail_conversations
 * @return string
 */
function ws_ai_mk_label($row)
{
    $line = function ($text, $most) {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return (mb_strlen($text) > $most) ? rtrim(mb_substr($text, 0, $most - 1)) . '…' : $text;
    };

    $subject = $line($row['subject'] ?? '', 75);
    $sender = $line($row['customer_name'] ?? '', 40);
    $sender = ($sender !== '') ? $sender : $line($row['customer_email'] ?? '', 40);
    $sender = ($sender !== '') ? $sender : $line($row['customer_phone'] ?? '', 40);

    return (($subject !== '') ? $subject : lang('(no subject)')) . (($sender !== '') ? ' · ' . $sender : '');
}

/**
 * What a proposal is laid against beside the field it changes: the newest
 * mail that came in. A conversation the customer wrote to again is not
 * closed or handed on by an earlier proposal. Pure.
 *
 * @param array $record ws_mail_conversations
 * @return string
 */
function ws_ai_mk_state($record)
{
    return (string) (int) ($record['last_in_at'] ?? 0);
}

/**
 * A field's value as the change compares it. Pure.
 *
 * @param array  $record ws_change_record()
 * @param string $field  status | holder
 * @return string
 */
function ws_ai_mk_value($record, $field)
{
    return ((string) $field === 'holder') ? (string) $record['__holder'] : (string) $record['status'];
}

/**
 * A value as the card and the decision print it; null for another kind.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_mk_show($type, $name, $value)
{
    if ((string) $type !== 'mail_state') {
        return null;
    }

    if ((string) $name === 'status') {
        return ws_mail_statuses()[(string) $value] ?? (string) $value;
    }

    // An application may name the person it asks for as me.
    if ((string) $value === 'me') {
        return lang('Me');
    }

    return ((int) $value > 0) ? ws_person_name((int) $value) : lang('Nobody');
}

/**
 * Whether a person may change a conversation: they read the channel it is
 * kept in and may answer there. Without an id, whether they may change any:
 * a member of the team.
 *
 * @param array $viewer
 * @param int   $record_id
 * @return bool
 */
function ws_ai_mk_allowed($viewer, $record_id)
{
    if (empty($viewer['member'])) {
        return false;
    }

    if ((int) $record_id <= 0) {
        return true;
    }

    $channel = ws_ai_mk_channel((int) $record_id);

    return $channel && ws_can_read_channel($viewer, $channel) && ws_mail_can_answer($viewer, $channel);
}

/**
 * The channel a conversation is kept in.
 *
 * @param int $conversation_id
 * @return array|null
 */
function ws_ai_mk_channel($conversation_id)
{
    $channel_id = (int) db_value("SELECT channel_id FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    return is_array($channel) ? $channel : null;
}

/**
 * Whether a reader of a card sees what it says of a conversation: they read
 * the channel it is kept in.
 *
 * @param array $viewer
 * @param int   $conversation_id
 * @return bool
 */
function ws_ai_mk_sees($viewer, $conversation_id)
{
    $channel = ws_ai_mk_channel($conversation_id);

    return $channel && ws_can_read_channel($viewer, $channel);
}

/**
 * Why a mailbox's conversations take no status and no holder; '' for a
 * support box. Pure but for lang().
 *
 * @param array|null $box ws_mail_boxes
 * @return string
 */
function ws_ai_mk_box_refusal($box)
{
    if (is_array($box) && ws_mail_box_is_support($box)) {
        return '';
    }

    return lang(array('string' => 'The mailbox “{var:1}” is not a support box, so its conversations have no status and nobody holds them. Switch on “Support box” in the mailbox\'s settings first.', 'vars' => (string) ($box['name'] ?? '')));
}

/**
 * A change's values as ws_mail_conversation_check() takes them. Pure.
 *
 * @param array $values status, holder
 * @param int   $viewer_id who applies it, the person me stands for
 * @return array status, assign
 */
function ws_ai_mk_changes($values, $viewer_id = 0)
{
    $out = array();

    if (array_key_exists('status', (array) $values)) {
        $out['status'] = (string) $values['status'];
    }

    if (array_key_exists('holder', (array) $values)) {
        $out['assign'] = ws_ai_mk_holder($values['holder'], $viewer_id);
    }

    return $out;
}

/**
 * Why this change cannot be made for this person, asked when it is proposed
 * and again when it is applied.
 *
 * @param array      $viewer
 * @param array|null $record ws_change_record()
 * @param array      $values status, holder
 * @return string why not, or ''
 */
function ws_ai_mk_check($viewer, $record, $values)
{
    if (!is_array($record) || !ws_ai_mk_allowed($viewer, (int) $record['id'])) {
        return ws_mail_conversation_error_text('no_access');
    }

    $refusal = ws_ai_mk_box_refusal(ws_mail_box((int) $record['box_id']));

    if ($refusal !== '') {
        return $refusal;
    }

    $changes = ws_ai_mk_changes($values, (int) $viewer['id']);

    if (isset($changes['assign']) && ($changes['assign'] !== 'none') && !ctype_digit($changes['assign'])) {
        return ws_mail_conversation_error_text('assignee');
    }

    $checked = ws_mail_conversation_check($viewer, (int) $record['id'], $changes);

    return $checked['ok'] ? '' : ws_mail_conversation_error_text((string) $checked['error']);
}

/**
 * What a conversation had before a change and what the change gives it, as
 * Undo reads it back: the holder may be another person than the one named
 * (a stand-in, or nobody once the holder left). Pure.
 *
 * @param array $conversation the row before the change
 * @param array $fields       ws_mail_conversation_check() fields
 * @return array status, holder, status after, holder after
 */
function ws_ai_mk_journal($conversation, $fields)
{
    return array(
        (string) $conversation['status'],
        (int) $conversation['assignee_id'],
        (string) ($fields['status'] ?? $conversation['status']),
        (int) ($fields['assignee_id'] ?? $conversation['assignee_id']),
    );
}

/**
 * Writes one conversation's status and holder, and keeps what it had with
 * the change before anything is written.
 *
 * @param array    $viewer
 * @param int      $id     the conversation
 * @param array    $values status, holder
 * @param callable $keep   given the journal entry
 * @return array ok, error
 */
function ws_ai_mk_write($viewer, $id, $values, $keep)
{
    $changes = ws_ai_mk_changes($values, (int) $viewer['id']);
    $checked = ws_mail_conversation_check($viewer, (int) $id, $changes);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => ws_mail_conversation_error_text((string) $checked['error']));
    }

    $keep(ws_ai_mk_journal($checked['conversation'], $checked['fields']));

    $done = ws_mail_conversation_set($viewer, (int) $id, $changes);

    return array('ok' => $done['ok'], 'error' => $done['ok'] ? '' : ws_mail_conversation_error_text((string) $done['error']));
}

/**
 * One conversation's change applied (ws_change_write()).
 *
 * @return array ok, error, id (the conversation)
 */
function ws_change_write_mail_state($viewer, $action, $record, $values)
{
    $id = (int) ($record['id'] ?? 0);
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $ours = ((string) ($change['record_type'] ?? '') === 'mail_state') && ((int) ($change['record_id'] ?? 0) === $id);

    $done = ws_ai_mk_write($viewer, $id, $values, function ($journal) use ($change, $ours, $id) {
        if ($ours) {
            db("UPDATE ws_ai_changes SET snapshot = '" . e(json_encode(array('undo' => array($id => $journal)))) . "' WHERE id = '" . (int) $change['id'] . "'");
        }
    });

    return array('ok' => $done['ok'], 'error' => $done['error'], 'id' => $done['ok'] ? $id : 0);
}

/* ---------------------------------------------------------------------------
   Many conversations on one card (bulk.php)
   --------------------------------------------------------------------------- */

/**
 * Why Pinegrap AI may not propose this bulk change: its application lacks a
 * permission, or a conversation of the list was not read. '' for another
 * kind. Pure but for the hint.
 *
 * @param array    $bulk
 * @param string[] $seen   the conversation's read records (ws_ai_seen_record())
 * @param string[] $scopes the application's permissions
 * @return string
 */
function ws_ai_mk_bulk_refusal($bulk, $seen, $scopes)
{
    if (!ws_ai_mk_is($bulk)) {
        return '';
    }

    $lacks = ws_ai_wk_scope_refusal('mail_state', '', '', $scopes);

    if ($lacks !== '') {
        return $lacks;
    }

    foreach (ws_ai_mk_ids($bulk['ids'] ?? '') as $id) {
        if (!in_array('mail_state:' . $id, (array) $seen, true)) {
            return 'Do not guess ids. Call list_mail first, then call propose_bulk_change again with the ids it gives.';
        }
    }

    return '';
}

/**
 * Whether a proposed answer names a conversation nobody listed or read here:
 * a number made up would write to another customer. Pure.
 *
 * @param string $type
 * @param string $field the field as it was sent
 * @param mixed  $value
 * @param array  $state the conversation's state: seen (ws_ai_seen_record())
 * @return bool
 */
function ws_ai_mk_reply_guessed($type, $field, $value, $state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

    if (((string) $type !== 'mail_reply') || (ws_change_field_key('mail_reply', $field) !== 'conversation_id')) {
        return false;
    }

    return !in_array('mail_state:' . (is_scalar($value) ? (int) $value : 0), (array) ($state['seen'] ?? array()), true);
}

/**
 * A list of conversations as sent: a list, or ids separated by commas. Pure.
 *
 * @param mixed $ids
 * @return int[]
 */
function ws_ai_mk_ids($ids)
{
    $ids = is_array($ids) ? $ids : preg_split('/[\s,;]+/', is_scalar($ids) ? (string) $ids : '', -1, PREG_SPLIT_NO_EMPTY);

    return array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_scalar')), function ($id) {
        return $id > 0;
    })));
}

/**
 * Checks a bulk change of conversations for the person who will apply it:
 * a list, one field, one value. Conversations that hold the value already
 * are left out, so the card names how many it changes.
 *
 * @param array $asker
 * @param array $bulk scope (ids), ids, field (status | holder), operation (set), value
 * @return array ok, error, spec, matched, sample
 */
function ws_ai_mk_bulk_input($asker, $bulk)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };

    $field = strtolower(trim((string) ($bulk['field'] ?? '')));

    if (((string) ($bulk['action'] ?? 'update') !== 'update') || ((string) ($bulk['operation'] ?? 'set') !== 'set') || !in_array($field, array('status', 'holder'), true)) {
        return $fail(lang('E-mail conversations take action update, operation set and one field: status or holder.'));
    }

    $ids = ((string) ($bulk['scope'] ?? 'ids') === 'ids') ? ws_ai_mk_ids($bulk['ids'] ?? '') : array();

    if (empty($ids)) {
        return $fail(lang('E-mail conversations are given as a list: scope ids with their ids.'));
    }

    if (count($ids) > WS_AI_MAIL_BULK_MAX) {
        return $fail(lang(array('string' => 'One card changes at most {var:1} e-mail conversations. Propose them in parts.', 'vars' => WS_AI_MAIL_BULK_MAX)));
    }

    $value = ($field === 'holder') ? ws_ai_mk_holder($bulk['value'] ?? '', (int) $asker['id']) : strtolower(trim(is_scalar($bulk['value'] ?? null) ? (string) $bulk['value'] : ''));

    if (($field === 'status') && !isset(ws_mail_statuses()[$value])) {
        return $fail(lang('That status is not known.'));
    }

    $keep = array(1 => array(), 0 => array());
    $was = array();
    $sample = array(1 => array(), 0 => array());

    foreach ($ids as $id) {
        $record = ws_change_record('mail_state', $id);

        // One that is gone and one out of reach are refused alike.
        if (($record === null) || !ws_ai_mk_allowed($asker, $id)) {
            return $fail(lang('One of these conversations is gone, or the person may not answer it. List the e-mails again.'));
        }

        $box = ws_mail_box((int) $record['box_id']);
        $refusal = ws_ai_mk_box_refusal($box);

        if ($refusal !== '') {
            return $fail($refusal);
        }

        $from = ws_ai_mk_value($record, $field);

        if ($from === $value) {
            continue;
        }

        $refusal = ws_ai_mk_bulk_refused($record, ws_ai_mk_check($asker, $record, array($field => $value)));

        // The stand-in of whoever it is given to holds it already.
        if ($refusal === null) {
            continue;
        }

        if ($refusal !== '') {
            return $fail($refusal);
        }

        // A holder is written over, a status always is one: those stand first.
        $over = (($field === 'holder') && ((int) $from > 0)) ? 1 : 0;
        $keep[$over][] = $id;
        $was[$id] = $from . '|' . ws_ai_mk_state($record);

        $sample[$over][] = array(
            'label'      => ws_ai_mk_label_boxed($record, $box),
            'from'       => ws_ai_mk_show('mail_state', $field, $from),
            'to'         => ($field === 'holder') ? ws_ai_mk_goes_said($asker, $record, $value) : ws_ai_mk_show('mail_state', $field, $value),
            'channel_id' => (int) $record['channel_id'],
        ) + ($over ? array('over' => true) : array());
    }

    // A row of the card for each, in the order of the ids.
    $keep = array_merge($keep[1], $keep[0]);
    $sample = array_merge($sample[1], $sample[0]);

    if (empty($keep)) {
        return $fail(lang('Nothing in it differs from what the record holds now.'));
    }

    return array('ok' => true, 'error' => '', 'matched' => count($keep), 'sample' => $sample, 'spec' => array(
        'type'        => 'mail_state',
        'action'      => 'update',
        'scope'       => 'ids',
        'group_id'    => 0,
        'search'      => '',
        'ids'         => $keep,
        'only_empty'  => '',
        'field'       => $field,
        'fields'      => array($field),
        'operation'   => 'set',
        'value'       => $value,
        'instruction' => '',
        'values'      => array(),
        'round'       => '',
        // What each held when it was proposed (ws_ai_mk_unmoved()).
        'was'         => $was,
    ));
}

/**
 * A conversation's name with its mailbox: one customer may write the same
 * subject to two of them. Pure.
 *
 * @param array      $record ws_change_record()
 * @param array|null $box    ws_mail_boxes
 * @return string
 */
function ws_ai_mk_label_boxed($record, $box)
{
    return implode(' · ', array_filter(array((string) $record['__label'], (string) ($box['name'] ?? '')), 'strlen'));
}

/**
 * One conversation of a list refused, by its name, so the rest can be
 * proposed without it; null for one there is nothing to change on. Pure but
 * for lang().
 *
 * @param array  $record  ws_change_record()
 * @param string $refusal ws_ai_mk_check()
 * @return string|null
 */
function ws_ai_mk_bulk_refused($record, $refusal)
{
    if ($refusal === ws_mail_conversation_error_text('nothing')) {
        return null;
    }

    return ($refusal === '') ? '' : (string) $record['__label'] . ': ' . $refusal;
}

/**
 * Who holds a conversation given to this person: 0 for themselves, the
 * stand-in's id while they are away (mail_away.php). Taking it oneself
 * stays, as ws_mail_conversation_check() has it.
 *
 * @param array $viewer who applies it
 * @param array $record the conversation
 * @param mixed $holder ws_ai_mk_holder()
 * @return int
 */
function ws_ai_mk_goes($viewer, $record, $holder)
{
    $holder = ctype_digit((string) $holder) ? (int) $holder : 0;

    if (($holder <= 0) || ($holder === (int) $viewer['id']) || !function_exists('ws_mail_away_stand_in')) {
        return 0;
    }

    $goes = (int) ws_mail_away_stand_in($holder, ws_channel((int) $record['channel_id']));

    return ($goes === $holder) ? 0 : $goes;
}

/**
 * The holder a card names: the person, or their stand-in and for whom. Pure
 * but for lang().
 *
 * @param string $name     the person it is given to
 * @param string $stand_in '' when they hold it themselves
 * @return string
 */
function ws_ai_mk_goes_text($name, $stand_in)
{
    return ($stand_in === '') ? (string) $name
        : lang(array('string' => '{var:1}, standing in for {var:2}', 'vars' => array((string) $stand_in, (string) $name)));
}

/**
 * ws_ai_mk_goes_text() for one conversation of a list.
 *
 * @param array $viewer
 * @param array $record
 * @param mixed $holder
 * @return string
 */
function ws_ai_mk_goes_said($viewer, $record, $holder)
{
    $goes = ws_ai_mk_goes($viewer, $record, $holder);

    return ws_ai_mk_goes_text(ws_ai_mk_show('mail_state', 'holder', $holder), ($goes > 0) ? ws_person_name($goes) : '');
}

/**
 * The card's title: what is done to how many conversations.
 *
 * @param array $spec
 * @param int   $count
 * @return string
 */
function ws_ai_mk_summary($spec, $count)
{
    $count = (int) $count;
    $one = ($count === 1);

    if ((string) ($spec['field'] ?? '') === 'holder') {
        if ((int) $spec['value'] <= 0) {
            return $one ? lang('Leave 1 conversation with nobody') : lang(array('string' => 'Leave {var:1} conversations with nobody', 'vars' => $count));
        }

        $name = ws_person_name((int) $spec['value']);

        return $one
            ? lang(array('string' => 'Give 1 conversation to {var:1}', 'vars' => $name))
            : lang(array('string' => 'Give {var:1} conversations to {var:2}', 'vars' => array($count, $name)));
    }

    switch ((string) ($spec['value'] ?? '')) {
        case 'closed':
            return $one ? lang('Close 1 conversation') : lang(array('string' => 'Close {var:1} conversations', 'vars' => $count));

        case 'waiting':
            return $one ? lang('Set 1 conversation to waiting for the customer') : lang(array('string' => 'Set {var:1} conversations to waiting for the customer', 'vars' => $count));
    }

    return $one ? lang('Open 1 conversation again') : lang(array('string' => 'Open {var:1} conversations again', 'vars' => $count));
}

/**
 * The sample rows a reader of the card may see: those of conversations kept
 * in a channel they read.
 *
 * @param array   $viewer
 * @param array[] $sample
 * @return array[]
 */
function ws_ai_mk_sample_for($viewer, $sample)
{
    $reads = array();
    $out = array();

    foreach ((array) $sample as $row) {
        $channel_id = (int) ($row['channel_id'] ?? 0);

        if (!isset($reads[$channel_id])) {
            $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
            $reads[$channel_id] = is_array($channel) && ws_can_read_channel($viewer, $channel);
        }

        if ($reads[$channel_id]) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Whether a conversation of a bulk change is still as it was proposed: the
 * field it changes, and no new mail. Pure.
 *
 * @param array $spec
 * @param int   $id
 * @param array $record
 * @return bool
 */
function ws_ai_mk_unmoved($spec, $id, $record)
{
    $was = $spec['was'][(int) $id] ?? null;

    return is_string($was) && ($was === ws_ai_mk_value($record, (string) $spec['field']) . '|' . ws_ai_mk_state($record));
}

/**
 * Changes one conversation of a bulk change (ws_bulk_step(), under its
 * lock), checked again for the person who applied it. One that moved since
 * it was proposed is left as it is and counted; a refusal is told once, by
 * its reason alone.
 *
 * @param array $viewer
 * @param int   $change_id
 * @param array $spec
 * @param array $state carried on: done, skipped, failed, moved, errors, undo
 * @param int   $id    the conversation
 */
function ws_ai_mk_bulk_write($viewer, $change_id, $spec, &$state, $id)
{
    $id = (int) $id;
    $record = ws_change_record('mail_state', $id);

    if ($record === null) {
        $state['skipped']++;

        return;
    }

    $values = array((string) $spec['field'] => $spec['value']);
    $allowed = ws_ai_mk_allowed($viewer, $id);

    if ($allowed && !ws_ai_mk_unmoved($spec, $id, $record)) {
        $state['skipped']++;
        $state['moved'] = (int) ($state['moved'] ?? 0) + 1;

        return;
    }

    $refusal = $allowed ? ws_ai_mk_check($viewer, $record, $values) : ws_mail_conversation_error_text('no_access');

    if ($refusal === '') {
        $done = ws_ai_mk_write($viewer, $id, $values, function ($journal) use ($change_id, $id, &$state) {
            $state['undo'][$id] = $journal;
            // Named, so a request that dies here has it told on resume.
            ws_bulk_save_state($change_id, $state + array('writing' => lang('E-mail conversation')));
        });

        if ($done['ok']) {
            $state['done']++;

            return;
        }

        unset($state['undo'][$id]);
        $refusal = $done['error'];
    }

    // It holds what the change gives by now: the stand-in took it.
    if ($refusal === ws_mail_conversation_error_text('nothing')) {
        $state['skipped']++;

        return;
    }

    $state['failed']++;

    if (!in_array($refusal, (array) $state['errors'], true)) {
        $state['errors'][] = $refusal;
    }
}

/**
 * What the card and the decision say of the conversations that changed
 * after they were proposed; '' for none. Pure but for lang().
 *
 * @param array $state
 * @return string
 */
function ws_ai_mk_moved_text($state)
{
    $moved = (int) ($state['moved'] ?? 0);

    if ($moved <= 0) {
        return '';
    }

    return ($moved === 1)
        ? lang('1 conversation changed after this was proposed and was left as it is.')
        : lang(array('string' => '{var:1} conversations changed after this was proposed and were left as they are.', 'vars' => $moved));
}

/* ---------------------------------------------------------------------------
   Undo
   --------------------------------------------------------------------------- */

/**
 * What the conversations of an applied change had and were given. Pure.
 *
 * @param array $change ws_ai_changes
 * @return array conversation id => ws_ai_mk_journal()
 */
function ws_ai_mk_undo_of($change)
{
    $state = json_decode((string) ($change['snapshot'] ?? ''), true);
    $out = array();

    foreach (is_array($state) ? (array) ($state['undo'] ?? array()) : array() as $id => $journal) {
        if (((int) $id > 0) && is_array($journal) && (count($journal) === 4)) {
            $out[(int) $id] = array((string) $journal[0], (int) $journal[1], (string) $journal[2], (int) $journal[3]);
        }
    }

    return $out;
}

/**
 * What puts a conversation back; null when what the change gave it was
 * changed since, by a person or by a new mail that opened it again. A field
 * the change did not touch is not asked and stays. Pure.
 *
 * @param array $journal ws_ai_mk_journal()
 * @param array $record  the conversation now
 * @return array|null ws_mail_conversation_set() changes
 */
function ws_ai_mk_back($journal, $record)
{
    $status = ($journal[0] !== $journal[2]);
    $holder = ($journal[1] !== $journal[3]);

    if (($status && ((string) $record['status'] !== $journal[2])) || ($holder && ((int) $record['assignee_id'] !== $journal[3]))) {
        return null;
    }

    $out = array('as_it_was' => true);

    if ($status) {
        $out['status'] = $journal[0];
    }

    if ($holder) {
        $out['assign'] = ($journal[1] > 0) ? (string) $journal[1] : 'none';
    }

    return $out;
}

/**
 * Whether the person may undo the change: a conversation of it is one they
 * may answer.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @return bool
 */
function ws_ai_mk_undo_allowed($viewer, $change)
{
    foreach (array_keys(ws_ai_mk_undo_of($change)) as $id) {
        if (ws_ai_mk_allowed($viewer, $id)) {
            return true;
        }
    }

    return false;
}

/**
 * Gives the conversations of a change back the status and the holder they
 * had, as the person who undoes it. One that was changed since, or that
 * cannot be put back, stays as it is and is counted.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes, already taken
 * @return array ok, error, done, left
 */
function ws_ai_mk_undo($viewer, $change)
{
    $done = 0;
    $left = 0;
    $error = '';

    if (function_exists('set_time_limit')) {
        pg_time_limit(120);
    }

    foreach (ws_ai_mk_undo_of($change) as $id => $journal) {
        $record = ws_change_record('mail_state', $id);
        $back = ($record !== null) ? ws_ai_mk_back($journal, $record) : null;
        $set = ($back !== null) ? (ws_ai_mk_allowed($viewer, $id) ? ws_mail_conversation_set($viewer, $id, $back) : array('ok' => false, 'error' => 'no_access')) : null;

        if (($set !== null) && $set['ok']) {
            $done++;
            continue;
        }

        $left++;
        $error = ($set !== null) ? ws_mail_conversation_error_text((string) $set['error']) : $error;
    }

    if ($done === 0) {
        return array('ok' => false, 'error' => ($error !== '') ? $error : lang('The record changed after this change, so it cannot be undone.'), 'done' => 0, 'left' => $left);
    }

    $state = (array) json_decode((string) $change['snapshot'], true);
    $state['undone'] = array('done' => $done, 'left' => $left);
    ws_bulk_save_state((int) $change['id'], $state);

    return array('ok' => true, 'error' => '', 'done' => $done, 'left' => $left);
}

/**
 * How an Undo went, for the card and the decision: how many conversations
 * have their status and holder back, and how many stayed. Pure but for
 * lang().
 *
 * @param int $done
 * @param int $left
 * @return string
 */
function ws_ai_mk_undone_text($done, $left)
{
    $text = ((int) $done === 1)
        ? lang('1 conversation has its status and holder back.')
        : lang(array('string' => '{var:1} conversations have their status and holder back.', 'vars' => (int) $done));

    if ((int) $left > 0) {
        $text .= ' ' . (((int) $left === 1)
            ? lang('1 was changed since or cannot be put back, and stays as it is.')
            : lang(array('string' => '{var:1} were changed since or cannot be put back, and stay as they are.', 'vars' => (int) $left)));
    }

    return $text;
}
