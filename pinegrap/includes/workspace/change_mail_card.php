<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the card of a proposed e-mail answer or of a conversation's
 * status and holder says beside its fields (kinds mail_reply and mail_state of
 * changes.php): which conversation in which mailbox, whom the answer goes to
 * and who of the customer's copies it leaves out, who holds it for somebody
 * away; and why an answer proposed earlier is no longer sent.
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
 * A proposed answer's items with what it was proposed on: the conversation's
 * name and mailbox, the address it goes to, the copies it leaves out and the
 * newest mail there was. A conversation with no address (WhatsApp, SMS) is
 * refused, a draft too: it could never be sent.
 *
 * @param array   $viewer the person who asked
 * @param array[] $list   name, from, to
 * @return array list, error
 */
function ws_change_mail_reply_fill($viewer, $list)
{
    foreach ($list as $i => $item) {
        if ($item['name'] !== 'conversation_id') {
            continue;
        }

        $form = ws_mail_answer_form($viewer, (int) $item['to']);

        // The other reasons are the kind's own check's: a mailbox that cannot
        // send yet still keeps a draft.
        if (!$form['ok']) {
            return array('list' => $list, 'error' => ($form['error'] === 'no_customer') ? ws_ai_wk_answer_refusal('no_customer') : '');
        }

        $record = ws_change_record('mail_state', (int) $item['to']);
        $list[$i]['seen'] = array(
            'to'     => (string) $form['to'],
            'mail'   => (int) $form['seen'],
            'label'  => (string) ($record['__label'] ?? ''),
            'box'    => (string) $form['box']['name'],
            'others' => array_values((array) $form['others']),
        );
    }

    return array('list' => $list, 'error' => '');
}

/**
 * Why an answer proposed earlier is not sent: it would go to another address
 * than the card showed, the customer wrote again, or somebody answered. A
 * draft is kept all the same, since its writer reads the conversation before
 * sending it, and one proposed without what it was proposed on is not asked.
 *
 * @param array   $viewer
 * @param array[] $fields the proposal's items
 * @return string '' when it stands
 */
function ws_change_mail_reply_moved($viewer, $fields)
{
    $values = array_column($fields, 'to', 'name');
    $seen = (array) (array_column($fields, 'seen', 'name')['conversation_id'] ?? array());
    $target = (!empty($values['send']) && isset($seen['to'], $seen['mail'])) ? ws_mail_reply_target($viewer, (int) ($values['conversation_id'] ?? 0)) : null;

    if (!$target || !$target['ok']) {
        return '';
    }

    $newer = db_item("SELECT direction FROM ws_mail_items
        WHERE conversation_id = '" . (int) $values['conversation_id'] . "' AND id > '" . (int) $seen['mail'] . "' AND send_state <> 'failed'
            AND " . ws_mail_drafts_excluded_sql() . ' AND NOT ' . ws_mail_auto_reply_sql() . '
        ORDER BY id DESC LIMIT 1');

    return ws_change_mail_reply_moved_text($seen, (string) $target['conversation']['customer_email'], is_array($newer) ? (string) ($newer['direction'] ?? '') : '');
}

/**
 * The sentence of ws_change_mail_reply_moved(). It stands where a whole
 * channel reads it, so it names no address and no word of the mail. Pure.
 *
 * @param array  $seen  to, mail
 * @param string $to    the address it would go to now
 * @param string $newer the direction of the newest mail since, '' for none
 * @return string
 */
function ws_change_mail_reply_moved_text($seen, $to, $newer)
{
    if (strcasecmp((string) $seen['to'], (string) $to) !== 0) {
        return lang('The customer\'s address changed after this answer was proposed, so it was not sent.');
    }

    if ((string) $newer === '') {
        return '';
    }

    return ((string) $newer === 'in')
        ? lang('The customer wrote again after this answer was proposed, so it was not sent. Read the new e-mail and ask for the answer again.')
        : lang('This conversation was answered after this answer was proposed, so it was not sent.');
}

/**
 * The card's rows of an answer: the conversation by its name and mailbox in
 * place of its number, whom it goes to and who does not get it. One proposed
 * without them keeps its rows. Pure but for lang().
 *
 * @param array[] $fields the proposal's items
 * @param array[] $items  the card's rows
 * @return array[]
 */
function ws_change_mail_reply_rows($fields, $items)
{
    $seen = (array) (array_column($fields, 'seen', 'name')['conversation_id'] ?? array());
    $out = array();

    foreach ($items as $row) {
        if ((($row['name'] ?? '') !== 'conversation_id') || !isset($seen['to'])) {
            $out[] = $row;
            continue;
        }

        $out[] = array('to' => (string) $seen['label'] . (((string) $seen['box'] !== '') ? ' · ' . $seen['box'] : ''), 'html' => '') + $row;
        $out[] = array('name' => 'reply_to', 'label' => lang('To'), 'from' => '', 'to' => (string) $seen['to'], 'html' => '');

        if (!empty($seen['others'])) {
            $out[] = array('name' => 'reply_left_out', 'label' => lang('Not copied in'), 'from' => '', 'to' => implode(', ', (array) $seen['others']), 'html' => '');
        }
    }

    return $out;
}

/**
 * A conversation's proposed fields with its mailbox, on the first, and the
 * stand-in a new holder's would go to, for the card.
 *
 * @param array      $viewer the person who asked
 * @param array|null $record the conversation
 * @param array[]    $list   name, from, to
 * @return array[]
 */
function ws_change_mail_state_fill($viewer, $record, $list)
{
    foreach (is_array($record) ? $list : array() as $i => $item) {
        $goes = ($item['name'] === 'holder') ? ws_ai_mk_goes($viewer, $record, ws_ai_mk_holder($item['to'], (int) $viewer['id'])) : 0;

        if ($goes > 0) {
            $list[$i]['seen'] = array('goes' => $goes);
        }
    }

    if (is_array($record) && isset($list[0])) {
        $list[0]['seen'] = array('box' => (string) (ws_mail_box((int) $record['box_id'])['name'] ?? '')) + (array) ($list[0]['seen'] ?? array());
    }

    return $list;
}

/**
 * The stand-in kept with a proposed holder, 0 for none. Pure.
 *
 * @param array[] $fields the change's fields
 * @return int
 */
function ws_change_mail_state_goes($fields)
{
    foreach ((array) $fields as $item) {
        if (($item['name'] ?? '') === 'holder') {
            return (int) ($item['seen']['goes'] ?? 0);
        }
    }

    return 0;
}

/**
 * The card's rows: the holder names who gets the conversation, the mailbox
 * it is in comes last.
 *
 * @param array[] $fields the change's fields
 * @param array[] $items  the rows as they would be drawn
 * @return array[]
 */
function ws_change_mail_state_rows($fields, $items)
{
    $goes = ws_change_mail_state_goes($fields);

    foreach (($goes > 0) ? $items : array() as $i => $item) {
        if (($item['name'] ?? '') === 'holder') {
            $items[$i]['to'] = ws_ai_mk_goes_text((string) $item['to'], ws_person_name($goes));
        }
    }

    $box = (string) (array_values((array) $fields)[0]['seen']['box'] ?? '');

    if ($box !== '') {
        $items[] = array('name' => 'mailbox', 'label' => lang('Mailbox'), 'from' => '', 'to' => $box, 'html' => '');
    }

    return $items;
}

/**
 * Whether a conversation proposed to be closed is set to waiting by an
 * answer of the same request, applied before it: "answer it and close it" is
 * two cards, and the answer's own move does not stop the close. Pure.
 *
 * @param array   $item   the proposed field: name, from, to
 * @param array   $record the conversation now
 * @param array[] $sent   the fields of the request's applied answers
 * @return bool
 */
function ws_change_mail_state_answered_by($item, $record, $sent)
{
    if (($item['name'] !== 'status') || ($item['to'] !== 'closed') || ((string) ($record['status'] ?? '') !== 'waiting')) {
        return false;
    }

    foreach ($sent as $fields) {
        $values = array_column((array) $fields, 'to', 'name');

        if (!empty($values['send']) && ((int) ($values['conversation_id'] ?? 0) === (int) $record['id'])) {
            return true;
        }
    }

    return false;
}

/**
 * ws_change_mail_state_answered_by() with the answers applied from the
 * message this change was proposed under.
 *
 * @param array $change ws_ai_changes row
 * @param array $item
 * @param array $record
 * @return bool
 */
function ws_change_mail_state_answered_here($change, $item, $record)
{
    if (((int) ($change['message_id'] ?? 0) <= 0) || !is_array($record)) {
        return false;
    }

    $sent = array();

    foreach ((array) db_items("SELECT fields FROM ws_ai_changes WHERE message_id = '" . (int) $change['message_id'] . "'
        AND record_type = 'mail_reply' AND status = 'applied'") as $row) {
        $sent[] = json_decode((string) $row['fields'], true);
    }

    return ws_change_mail_state_answered_by($item, $record, $sent);
}

/**
 * What a proposed e-mail change's field is told as to the assistant: as its
 * card draws it. '' for a conversation's name where others, who may not open
 * its mailbox, read the answer.
 *
 * @param string $type   mail_reply, mail_state
 * @param array  $item   name, from, to, seen
 * @param string $shown  the value as the kind shows it
 * @param bool   $others others read the answer (ws_change_told_to_others())
 * @return string
 */
function ws_change_mail_told($type, $item, $shown, $others)
{
    $seen = (array) ($item['seen'] ?? array());

    if ($type === 'mail_state') {
        $rows = ws_change_mail_state_rows(array($item), array(array('name' => $item['name'], 'to' => (string) $shown)));

        return (string) $rows[0]['to'];
    }

    if (((string) $item['name'] !== 'conversation_id') || !isset($seen['label'])) {
        return (string) $shown;
    }

    $rows = ws_change_mail_reply_rows(array($item), array(array('name' => 'conversation_id', 'to' => (string) $shown)));

    return $others ? '' : (string) $rows[0]['to'];
}
