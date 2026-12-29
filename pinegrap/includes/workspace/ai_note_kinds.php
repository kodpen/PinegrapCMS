<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the notes writes Pinegrap AI proposes as change kinds of
 * ws_change_types(), beside a note written or changed in place: a note kept
 * in a group, moved into a channel, shared there to change, or deleted; a
 * channel's note copied into the person's own notes; a note written in a
 * channel; a note or a text posted in a channel as a Word file; a group of
 * notes made, renamed, recoloured, put in its place or deleted. Each is
 * applied by the person who asked, in their own name, through the checks of
 * the notes screen and the Site API's routes. A note or a group behind the
 * person's notes lock stays shut to the assistant whether the lock stands
 * open or not (note_lock.php): a locked note is never read whole, so never
 * marked as known, and a change that reaches one is refused.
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
 * The permissions of the application each kind is proposed under: those
 * of the Site API's routes that write the same (workspace.notes.*,
 * workspace.note_groups.*, workspace.channels.notes.*). Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_nk_scopes()
{
    $workspace = array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array());

    return array(
        'note_keep'    => $workspace,
        'note_copy'    => $workspace,
        'channel_note' => $workspace,
        'note_word'    => $workspace,
        'channel_message' => $workspace,
        'note_group'   => $workspace,
    );
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * where the notes tables were made. A note moved into a channel posts its
 * card there and stays the channel's, so that field is tier 3; a delete is
 * tier 3 by its action (ws_change_tier()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_nk_kinds()
{
    if (!function_exists('ws_notes_ready') || !ws_notes_ready()) {
        return array();
    }

    $scopes = ws_ai_nk_scopes();
    $note_max = defined('WS_NOTE_MAX') ? WS_NOTE_MAX : 60000;
    $id = array(1, 2147483647);
    $kinds = array();

    $kinds['note_keep'] = array(
        'label'   => lang('Workspace note'),
        'area'    => 'notes', 'hint' => 'group, channel, sharing, delete',
        'right'   => '',
        'tag'     => '',
        'scope'   => $scopes['note_keep']['scopes'][0],
        'table'   => 'ws_notes',
        'actions' => array('update', 'delete'),
        'names'   => array('title'),
        'fields'  => array(
            'group_id'         => array('int', array(0, 2147483647), lang('Group'), ''),
            'channel_id'       => array('int', $id, lang('Moved to channel'), ''),
            'share_channel_id' => array('int', $id, lang('Shared in channel'), ''),
            'can_edit'         => array('bool', 0, lang('Others may change it'), ''),
        ),
        'tier3'   => array('channel_id'),
        'guide'   => 'id is a note read_record type note gave. One move a change: group_id keeps it in one of the person\'s groups (0 for none, a group id read_record listed under groups); channel_id moves a note of their own into a channel, where it stays the channel\'s (asked every time); share_channel_id with can_edit lets the posters of a channel it is shared in change it, or takes that back. delete deletes the note for good (its owner only, asked every time)',
    );

    $kinds['note_copy'] = array(
        'label'    => lang('Copy of a channel\'s note'),
        'area'     => 'notes', 'hint' => 'a channel\'s note to My Notes',
        'right'    => '',
        'tag'      => '',
        'scope'    => $scopes['note_copy']['scopes'][0],
        'table'    => 'ws_notes',
        'actions'  => array('create'),
        'required' => array('note_id'),
        'names'    => array('title'),
        'fields'   => array(
            'note_id' => array('int', $id, lang('Note'), ''),
        ),
        'guide'    => 'Copies a channel\'s note (note_id, as read_record type note gave it) into the person\'s own notes; the channel\'s note stays as it is',
    );

    $kinds['channel_note'] = array(
        'label'    => lang('Channel note'),
        'area'     => 'notes', 'hint' => 'a new note in a channel',
        'right'    => '',
        'tag'      => '',
        'scope'    => $scopes['channel_note']['scopes'][0],
        'table'    => 'ws_notes',
        'actions'  => array('create'),
        'required' => array('body'),
        'names'    => array('title'),
        'fields'   => array(
            'channel_id' => array('int', $id, lang('Channel'), ''),
            'title'      => array('text', 200, lang('Title'), 'title'),
            'body'       => array('long', $note_max, lang('Text'), 'body'),
        ),
        'guide'    => 'A note of a channel, written there with its card: who may post in the channel changes it. channel_id is the channel\'s id as <#channel:ID> names it; body in Markdown',
    );

    $kinds['note_word'] = array(
        'label'    => lang('Word file in a channel'),
        'area'     => 'notes', 'hint' => 'a note sent to a channel as a Word file',
        'right'    => '',
        'tag'      => '',
        'scope'    => $scopes['note_word']['scopes'][0],
        'words'    => array('word document', 'word file', 'word dosya', 'word belge', 'word doküman'),
        'table'    => 'ws_notes',
        'actions'  => array('create'),
        'required' => array('channel_id'),
        'names'    => array(),
        'fields'   => array(
            'channel_id' => array('int', $id, lang('Channel'), ''),
            'note_id'    => array('int', $id, lang('Note'), ''),
            'title'      => array('text', 200, lang('Title'), ''),
            'body'       => array('long', $note_max, lang('Text'), ''),
        ),
        'guide'    => 'Posts a Word file in a channel as the person\'s message: a note\'s newest text (note_id, as read_record type note gave it), or a title and a text with no note kept (title and body), never both. A locked note is never sent',
    );

    // Words or a message carried to people who may not read the place it was
    // asked in: a person's press every time, at no tier at once.
    $kinds['channel_message'] = array(
        'label'       => lang('Message in a channel'),
        'area'        => 'channels', 'hint' => 'post, forward',
        'right'       => '',
        'tag'         => '',
        'scope'       => $scopes['channel_message']['scopes'][0],
        'table'       => 'ws_messages',
        'actions'     => array('create'),
        'required'    => array('channel_id'),
        'names'       => array(),
        'fields'      => array(
            'channel_id' => array('int', $id, lang('Channel'), ''),
            'message_id' => array('int', $id, lang('Forwarded message'), ''),
            'text'       => array('long', WS_MESSAGE_MAX, lang('Text'), ''),
        ),
        'person_only' => true,
        'guide'       => 'Posts a message in another channel as the person\'s own: text, a message forwarded with it (message_id, the number in <#message:ID>), or both. Only when the person asks for exactly that; asked every time',
    );

    if (function_exists('ws_note_groups_ready') && ws_note_groups_ready()) {
        $kinds['note_group'] = array(
            'label'    => lang('Note group'),
            'area'     => 'notes',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['note_group']['scopes'][0],
            'table'    => 'ws_note_groups',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'     => array('text', defined('WS_NOTE_GROUP_NAME_MAX') ? WS_NOTE_GROUP_NAME_MAX : 60, lang('Name'), 'name'),
                'color'    => array('int', array(0, 255), lang('Colour'), 'color'),
                'position' => array('int', array(1, 1000), lang('Place in the list'), ''),
            ),
            'create_reversible' => true,
            'guide'    => 'One of the person\'s own groups of notes in My Notes (an id read_record type note listed under groups). color is the place of its colour in the palette; position its place among their groups, 1 the first. delete keeps its notes, in no group (asked every time). A locked group is changed only on the notes screen',
        );
    }

    return $kinds;
}

/**
 * Which one move a note_keep update makes: the group it is kept in, the
 * channel it moves to, or the edit switch of a channel it is shared in.
 * Pure.
 *
 * @param array $values group_id, channel_id, share_channel_id, can_edit
 * @return string group | channel | share, '' when it is none or more than one
 */
function ws_ai_nk_keep_move($values)
{
    $values = (array) $values;
    $moves = array();

    if (array_key_exists('group_id', $values)) {
        $moves[] = 'group';
    }

    if (array_key_exists('channel_id', $values)) {
        $moves[] = 'channel';
    }

    if (array_key_exists('share_channel_id', $values) || array_key_exists('can_edit', $values)) {
        $moves[] = (array_key_exists('share_channel_id', $values) && array_key_exists('can_edit', $values)) ? 'share' : '';
    }

    return (count($moves) === 1) ? $moves[0] : '';
}

/**
 * The person's groups in order with one of them put at a place (1 the
 * first; past the end the last). Pure.
 *
 * @param int[] $ids      the groups' ids in their order now
 * @param int   $group_id the group moved
 * @param int   $position its new place
 * @return int[]
 */
function ws_ai_nk_group_order($ids, $group_id, $position)
{
    $rest = array();

    foreach ((array) $ids as $id) {
        if ((int) $id !== (int) $group_id) {
            $rest[] = (int) $id;
        }
    }

    $at = min(max((int) $position, 1), count($rest) + 1) - 1;
    array_splice($rest, $at, 0, array((int) $group_id));

    return $rest;
}

/**
 * A note the person reaches, not behind their notes lock, or why not.
 *
 * @param array $viewer
 * @param int   $note_id
 * @return array note (with access, ws_note_for()), error
 */
function ws_ai_nk_note($viewer, $note_id)
{
    $note = ((int) $note_id > 0) ? ws_note_for($viewer, (int) $note_id, 'view') : null;

    if (!$note) {
        return array('note' => null, 'error' => lang('That note could not be found.'));
    }

    // Shut to the assistant even while the person's lock stands open.
    if (function_exists('ws_note_behind_lock') && ws_note_behind_lock((int) $viewer['id'], $note)) {
        return array('note' => null, 'error' => lang('This note is locked. Change it on the notes screen with your PIN.'));
    }

    return array('note' => $note, 'error' => '');
}

/**
 * One of the person's own groups that is not locked, or why not.
 *
 * @param array $viewer
 * @param int   $group_id
 * @return array group (the row), error
 */
function ws_ai_nk_group($viewer, $group_id)
{
    $group = ws_note_group_for($viewer, (int) $group_id);

    if (!$group) {
        return array('group' => null, 'error' => lang('That group could not be found.'));
    }

    if (!empty($group['locked'])) {
        return array('group' => null, 'error' => lang('This group is locked. Change it on the notes screen with your PIN.'));
    }

    return array('group' => $group, 'error' => '');
}

/**
 * A channel the person may post in, or null.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return array|null
 */
function ws_ai_nk_channel($viewer, $channel_id)
{
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;

    return (is_array($channel) && ws_can_post_channel($viewer, $channel)) ? $channel : null;
}

/**
 * Whether a Word file names one source: a note, or a title and a text. With
 * both the note would be posted while the card shows the other text. Pure
 * but for lang().
 *
 * @param array $values note_id, title, body
 * @return string why not, or ''
 */
function ws_ai_nk_word_refusal($values)
{
    $own = trim((string) ($values['title'] ?? '') . (string) ($values['body'] ?? '')) !== '';

    return (((int) ($values['note_id'] ?? 0) > 0) && $own) ? lang('Send a note as Word or a text of its own, not both in one change.') : '';
}

/**
 * Why the person may not apply a change of these kinds: the checks the
 * notes screen and the Site API's route make, with their rights, and the
 * notes lock kept shut. Asked again by each writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_nk_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;

    switch ((string) $type) {
        case 'note_keep':
            $found = ws_ai_nk_note($viewer, (int) ($record['id'] ?? 0));

            if (!$found['note']) {
                return $found['error'];
            }

            $note = $found['note'];

            if ($action === 'delete') {
                $checked = ws_note_delete_check($viewer, $note);

                return $checked['ok'] ? '' : (string) $checked['error'];
            }

            switch (ws_ai_nk_keep_move($values)) {
                case 'group':
                    $group_id = (int) $values['group_id'];

                    if ($group_id > 0) {
                        $group = function_exists('ws_note_group_reached') ? ws_note_group_reached($viewer, $group_id) : ws_note_group_for($viewer, $group_id);

                        if (!$group) {
                            return lang('That group could not be found.');
                        }

                        // Into a locked group goes a note only from the
                        // notes screen, which asks for the PIN's shares.
                        if (!empty($group['locked'])) {
                            return lang('This group is locked. Change it on the notes screen with your PIN.');
                        }
                    }

                    $checked = ws_note_place_check($viewer, $note, $group_id);

                    return $checked['ok'] ? '' : (string) $checked['error'];

                case 'channel':
                    $channel = ws_channel((int) $values['channel_id']);

                    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
                        return lang('That channel could not be found.');
                    }

                    $checked = ws_note_move_check($viewer, $note, $channel);

                    return $checked['ok'] ? '' : (string) $checked['error'];

                case 'share':
                    $checked = ws_note_channel_edit_check($viewer, $note, (int) $values['share_channel_id']);

                    return $checked['ok'] ? '' : (string) $checked['error'];
            }

            return lang('Keep a note in a group, move it into a channel, or say who may change it there, in one change at a time.');

        case 'note_copy':
            $found = ws_ai_nk_note($viewer, (int) ($values['note_id'] ?? 0));

            if (!$found['note']) {
                return $found['error'];
            }

            $checked = ws_note_copy_mine_check($viewer, $found['note']);

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'channel_note':
            $channel = ws_ai_nk_channel($viewer, (int) ($values['channel_id'] ?? 0));

            if (!$channel) {
                return lang('You cannot post in that channel.');
            }

            $checked = ws_note_channel_write_check($viewer, $channel, ws_ai_nk_channel_note_data($values));

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'channel_message':
            $channel = ws_ai_nk_channel($viewer, (int) ($values['channel_id'] ?? 0));

            if (!$channel || ((string) $channel['kind'] === 'assistant')) {
                return lang('You cannot post in that channel.');
            }

            $text = (string) ($values['text'] ?? '');
            $message_id = (int) ($values['message_id'] ?? 0);
            $checked = ($message_id > 0) ? ws_forward_to_channel_check($viewer, array($message_id), $channel, $text) : ws_message_send_check($viewer, $channel, $text);

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'note_word':
            $refusal = ws_ai_nk_word_refusal($values);

            if ($refusal !== '') {
                return $refusal;
            }

            $channel = ws_ai_nk_channel($viewer, (int) ($values['channel_id'] ?? 0));

            if (!$channel) {
                return lang('You cannot post in that channel.');
            }

            if ((int) ($values['note_id'] ?? 0) > 0) {
                $found = ws_ai_nk_note($viewer, (int) $values['note_id']);

                if (!$found['note']) {
                    return $found['error'];
                }

                $checked = ws_note_card_word_check($viewer, $channel, (int) $found['note']['id']);
            } else {
                $checked = ws_note_channel_word_check($viewer, $channel, array('title' => (string) ($values['title'] ?? ''), 'body' => (string) ($values['body'] ?? '')));
            }

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'note_group':
            if ($action === 'create') {
                $checked = ws_note_group_save_check($viewer, ws_ai_nk_group_data($values));

                return $checked['ok'] ? '' : (string) $checked['error'];
            }

            $found = ws_ai_nk_group($viewer, (int) ($record['id'] ?? 0));

            if (!$found['group']) {
                return $found['error'];
            }

            if ($action === 'delete') {
                return '';
            }

            $checked = ws_note_group_save_check($viewer, ws_ai_nk_group_data($values), $found['group']);

            return $checked['ok'] ? '' : (string) $checked['error'];
    }

    return '';
}

/**
 * A channel note's values as ws_note_channel_write() takes them: its text
 * in Markdown, as the Site API's route sends it. Pure.
 *
 * @param array $values title, body
 * @return array
 */
function ws_ai_nk_channel_note_data($values)
{
    return array(
        'title'    => (string) ($values['title'] ?? ''),
        'body'     => (string) ($values['body'] ?? ''),
        'markdown' => true,
    );
}

/**
 * A group change's values as ws_note_group_save() takes them: only the name
 * and the colour sent. Pure.
 *
 * @param array $values name, color, position
 * @return array
 */
function ws_ai_nk_group_data($values)
{
    $data = array();

    foreach (array('name', 'color') as $name) {
        if (array_key_exists($name, (array) $values)) {
            $data[$name] = $values[$name];
        }
    }

    return $data;
}

/**
 * Marks the note read and the person's own groups as known to
 * propose_change (ws_ai_seen_record()), and lists the groups for the model.
 * Called only for a note not behind the lock; a locked group is listed but
 * never marked.
 *
 * @param array $asker
 * @param array $state the conversation, by reference
 * @param array $note
 * @return array[] id, name, locked
 */
function ws_ai_nk_seen($asker, &$state, $note)
{
    ws_ai_seen_record($state, 'note_keep', (int) $note['id']);

    $out = array();

    if (!function_exists('ws_note_groups_ready') || !ws_note_groups_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT id, name, locked FROM ws_note_groups WHERE user_id = '" . (int) $asker['id'] . "' ORDER BY sort, id") as $group) {
        $out[] = array('id' => (int) $group['id'], 'name' => (string) $group['name'], 'locked' => !empty($group['locked']));

        if (empty($group['locked'])) {
            ws_ai_seen_record($state, 'note_group', (int) $group['id']);
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * A note kept in a group, moved into a channel, its edit switch there set,
 * or deleted, as the person who applies it.
 *
 * @return array ok, error, id (the note)
 */
function ws_change_write_note_keep($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'note_keep', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $note = ws_note_for($viewer, (int) $record['id'], 'view');

    if ($action === 'delete') {
        $done = ws_note_delete($viewer, $note);
    } else {
        switch (ws_ai_nk_keep_move($values)) {
            case 'group':
                // A locked group was refused: no share is taken back here.
                $done = ws_note_place($viewer, $note, (int) $values['group_id']);
                break;

            case 'channel':
                $done = ws_note_move($viewer, $note, ws_channel((int) $values['channel_id']));
                break;

            default:
                $done = ws_note_channel_edit_set($viewer, $note, (int) $values['share_channel_id'], !empty($values['can_edit']));
        }
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) ($done['error'] ?? lang('That could not be saved.')), 'id' => 0);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $note['id']);
}

/**
 * A channel's note copied into the own notes of the person who applies it.
 *
 * @return array ok, error, id (the copy)
 */
function ws_change_write_note_copy($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'note_copy', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ws_note_copy_mine($viewer, ws_note_for($viewer, (int) $values['note_id'], 'view'));

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $done['note_id']);
}

/**
 * A note written in a channel with its card, by the person who applies it.
 *
 * @return array ok, error, id (the note)
 */
function ws_change_write_channel_note($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'channel_note', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ws_note_channel_write($viewer, ws_channel((int) $values['channel_id']), ws_ai_nk_channel_note_data($values));

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $done['note_id']);
}

/**
 * A note's newest text, or a title and a text, posted in a channel as a
 * Word file in the name of the person who applies it.
 *
 * @return array ok, error, id (the note, 0 for a text)
 */
function ws_change_write_note_word($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'note_word', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $channel = ws_channel((int) $values['channel_id']);
    $note_id = (int) ($values['note_id'] ?? 0);
    $done = ($note_id > 0)
        ? ws_note_card_word($viewer, $channel, $note_id)
        : ws_note_channel_word($viewer, $channel, array('title' => (string) ($values['title'] ?? ''), 'body' => (string) ($values['body'] ?? '')));

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => $note_id);
}

/**
 * A group of the person's notes made, renamed, recoloured, put in its place
 * among their groups, or deleted (its notes kept, in no group).
 *
 * @return array ok, error, id (the group)
 */
function ws_change_write_note_group($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'note_group', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $group = ($action === 'create') ? null : ws_note_group_for($viewer, (int) $record['id']);

    if ($action === 'delete') {
        $done = ws_note_group_delete($viewer, $group);

        return empty($done['ok'])
            ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
            : array('ok' => true, 'error' => '', 'id' => (int) $group['id']);
    }

    $id = $group ? (int) $group['id'] : 0;
    $data = ws_ai_nk_group_data($values);

    if (!empty($data) || !$group) {
        $done = ws_note_group_save($viewer, $data, $group);

        if (empty($done['ok'])) {
            return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
        }

        $id = (int) $done['group_id'];
    }

    if (array_key_exists('position', (array) $values)) {
        $ids = array();

        foreach ((array) db_items("SELECT id FROM ws_note_groups WHERE user_id = '" . (int) $viewer['id'] . "' ORDER BY sort, id") as $row) {
            $ids[] = (int) $row['id'];
        }

        ws_note_groups_order($viewer, ws_ai_nk_group_order($ids, $id, (int) $values['position']));
    }

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * Writes an approved message in a channel, as the person who pressed.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values channel_id, message_id, text
 * @return array ok, error, id (the message)
 */
function ws_change_write_channel_message($viewer, $action, $record, $values)
{
    $refusal = ws_ai_nk_check($viewer, 'channel_message', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $channel = ws_channel((int) $values['channel_id']);
    $text = (string) ($values['text'] ?? '');
    $message_id = (int) ($values['message_id'] ?? 0);
    $done = ($message_id > 0) ? ws_forward_to_channel($viewer, array($message_id), $channel, $text) : ws_message_send($viewer, $channel, $text);

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $done['message_id']);
}

/**
 * Who will read the message of a waiting card, said on the card.
 *
 * @param string $type
 * @param array  $values field => new value
 * @return string '' for a card of another kind
 */
function ws_ai_nk_message_warning($type, $values)
{
    if ($type !== 'channel_message') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
    $told = ws_change_told_channel(ws_channel((int) ($values['channel_id'] ?? 0)));

    return ($told && ws_change_channel_outsider($told))
        ? lang('Somebody outside the team reads that channel and will see this.')
        : lang('Everybody who reads that channel will see this, also those who cannot read this place.');
}
