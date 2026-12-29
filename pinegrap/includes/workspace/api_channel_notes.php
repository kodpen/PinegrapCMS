<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a note written in a channel, in the external API and MCP
 * (POST /workspace/channels/{id}/notes): the note and its card in one move,
 * as "Write a note" under the composer's paperclip does. The route runs the
 * panel's own check (ws_note_channel_write_check()) before its dry run stops,
 * so both meet the same refusals. GET lists the channel's own notes, as its
 * Notes tab does (ws_note_channel_page()). POST /workspace/notes/{id}/move
 * makes a note of the owner's the channel's, as the card's "Move to this
 * channel" does (ws_note_move()). The card's other lines are here too: "Copy
 * to my notes" (ws_note_copy_mine()), "Send as Word" and "Download as Word"
 * (ws_note_card_word(), pg_note_docx_file()), the note window's "Send as
 * Word" (ws_note_channel_word()) and the owner's "posters may edit" switch
 * (ws_note_channel_edit_set()), each through the panel's own check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The route of a note written in a channel, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_channel_note_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.channels.notes.list',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/notes',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_notes_list',
            'returns'     => array('list' => 'WorkspaceNote'),
            'summary'     => 'The notes of a channel',
            'description' => 'The channel\'s Notes tab: the notes written in the channel, which belong to it (owner_channel_id), the latest changed first. search finds words in the titles; page.total counts the matches. Page with next_cursor until has_more is false. text and body are null here: GET /workspace/notes/{id}. access is edit for who may post in the channel, view otherwise. A channel the owner may not read: 404.',
            'details'     => 'A channel\'s note is on nobody\'s own notes (GET /workspace/notes): it is read and changed by the channel\'s rights. owner is the one who wrote it. Its writer and whoever manages the channel delete it with DELETE /workspace/notes/{id}. A person\'s own note shared in the channel is not listed here.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'search', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'description' => 'Words in the title.'),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page.'),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 200, 'default' => 100, 'description' => 'Notes per page.'),
            ),
        ),

        array(
            'id'          => 'workspace.channels.notes.create',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/notes',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channel_notes_create',
            'dry_run'     => true,
            'returns'     => ws_api_channel_note_written_schema(),
            'status'      => 201,
            'summary'     => 'Write a note in a channel',
            'description' => 'Writes a new note of the channel\'s and posts its card in a channel the owner may post in, in one move; who may post there changes it. The card always shows the note as it is; change it later with POST /workspace/notes/{id} and its revision (no new message). A body over 60,000 characters: 422, never cut. The answer gives the card\'s message id, the note id and its revision. A channel the owner may not post in: 403; an empty or too long note, or the channel\'s note limit: 422 validation_failed.',
            'details'     => 'The note belongs to the channel: GET /workspace/channels/{id}/notes lists it, and it is on nobody\'s own notes. As Write a note under the panel\'s paperclip does. A change to the note touches the card\'s message, so changed_since returns it. body Markdown: a heading of four or more # becomes ###, a line underlined with = or - becomes a heading. channel_edit is ignored: who may post in the channel changes the note. Who the card\'s message is written as follows POST /workspace/channels/{id}/files. The revision is the base of the next change. Send an Idempotency-Key so a retried call does not write twice.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'max_length' => 200, 'description' => 'The note\'s title. Left out, its first line names it.'),
                array('name' => 'body', 'in' => 'body', 'type' => 'string', 'required' => true, 'description' => 'The note\'s text, in Markdown, at most 60,000 characters.'),
                array('name' => 'channel_edit', 'in' => 'body', 'type' => 'bool', 'description' => 'Kept for older callers and ignored: who may post in the channel changes its notes.'),
            ),
        ),

        array(
            'id'          => 'workspace.notes.move',
            'method'      => 'POST',
            'path'        => '/workspace/notes/{id}/move',
            'also_answers' => array('423' => 'note_locked: the note is locked; it is opened with its PIN on the notes screen.'),
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_notes_move',
            'dry_run'     => true,
            'returns'     => 'WorkspaceNote',
            'summary'     => 'Move a note into a channel',
            'description' => 'Makes a note of the owner\'s own the channel\'s, as "Move to this channel" on its card does: it leaves the owner\'s notes and limit, GET /workspace/channels/{id}/notes lists it, and who may post there changes it. A card is posted when it is not shared there yet; every other share goes. Not the owner\'s own: 403; locked: 423 note_locked. A channel not read: 404; not posted in, or at its note limit: 422 on channel_id. Answers the note.',
            'details'     => 'Use it to move many notes written before into the channel they belong to, one call each. Its card in the channel stays; a card elsewhere says it is no longer shared, and it leaves its note group and the menu pin. The apps that keep notes in sync learn that it left the lists from deleted in GET /workspace/notes?updated_since=. The way back is POST /workspace/notes/{id}/copy, as "Copy to my notes" on the channel\'s note. Who a card posted for it is written as follows POST /workspace/channels/{id}/files. Send an Idempotency-Key so a retried call does not post a second card.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The channel the note moves to.'),
            ),
        ),

        array(
            'id'          => 'workspace.notes.copy_mine',
            'method'      => 'POST',
            'path'        => '/workspace/notes/{id}/copy',
            'also_answers' => array('423' => 'note_locked: the note is locked; it is opened with its PIN on the notes screen.'),
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_notes_copy_mine',
            'dry_run'     => true,
            'returns'     => 'WorkspaceNote',
            'status'      => 201,
            'summary'     => 'Copy a channel\'s note to my notes',
            'description' => 'Writes a new note of the owner\'s own with the title and text of a channel\'s note they may read, as "Copy to my notes" on its card does; the channel\'s note stays as it is. Answers the copy, which GET /workspace/notes lists. A note not readable: 404; a note that is not a channel\'s (owner_channel_id 0), or the owner\'s note limit reached: 422.',
            'details'     => 'The way back from POST /workspace/notes/{id}/move. The copy is the owner\'s alone until they share it; the files the text shows stay in the channel note\'s folder. Send an Idempotency-Key so a retried call does not write two copies.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'workspace.notes.word',
            'method'      => 'GET',
            'path'        => '/workspace/notes/{id}/word',
            'also_answers' => array('423' => 'note_locked: the note is locked; it is opened with its PIN on the notes screen.'),
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_notes_word',
            'binary'      => true,
            'mcp'         => false,
            'summary'     => 'Download a note as a Word file',
            'description' => 'A note the owner may read as a Word file (.docx), as its own bytes rather than JSON, as "Download as Word" on its card and on My Notes gives it: the title first, the text with every tag written out for the reader, its own pictures in. Content-Disposition carries the file\'s name. A note not readable: 404; behind the notes lock: 423 note_locked.',
            'details'     => 'To post the file in a channel instead, POST /workspace/notes/{id}/word.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'workspace.notes.word.send',
            'method'      => 'POST',
            'path'        => '/workspace/notes/{id}/word',
            'also_answers' => array('423' => 'note_locked: the note is locked; it is opened with its PIN on the notes screen.'),
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_notes_word_send',
            'dry_run'     => true,
            'returns'     => ws_api_note_word_sent_schema(),
            'status'      => 201,
            'summary'     => 'Send a note as Word in a channel',
            'description' => 'Posts a note the owner may read as a Word file message in a channel they may post in, as "Send as Word" on its card does; the note is only read. The file holds its newest text, read for the owner, its own pictures in. Answers the file message\'s id and the file\'s name. A note not readable, or a channel not read: 404; a channel not posted in: 403; behind the notes lock: 423 note_locked; a file the channel\'s upload checks refuse: 422.',
            'details'     => 'Who the message is written as follows POST /workspace/channels/{id}/files. GET /workspace/notes/{id}/word downloads the same file. Send an Idempotency-Key so a retried call does not post twice.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The channel the file is posted in.'),
            ),
        ),

        array(
            'id'          => 'workspace.channels.notes.word',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/notes/word',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channel_notes_word',
            'dry_run'     => true,
            'returns'     => ws_api_note_word_sent_schema(),
            'status'      => 201,
            'summary'     => 'Send a text as a Word file in a channel',
            'description' => 'Writes a title and a text as a Word file (.docx) and posts it as a file message in a channel the owner may post in, as "Send as Word" in the panel\'s note window does: no note is kept. Tags are written out for the owner; a picture stands as its name. Answers the file message\'s id and the file\'s name. A channel not read: 404; not posted in: 403; an empty title or text, a text over 60,000 characters (never cut) or a file the upload checks refuse: 422.',
            'details'     => 'To keep the text as a note of the channel, POST /workspace/channels/{id}/notes. Who the message is written as follows POST /workspace/channels/{id}/files. Send an Idempotency-Key so a retried call does not post twice.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'required' => true, 'max_length' => 200, 'description' => 'The title: the file\'s name and its first line.'),
                array('name' => 'body', 'in' => 'body', 'type' => 'string', 'required' => true, 'description' => 'The text, as a note\'s, at most 60,000 characters.'),
            ),
        ),

        array(
            'id'          => 'workspace.notes.channel_edit',
            'method'      => 'POST',
            'path'        => '/workspace/notes/{id}/channel-edit',
            'also_answers' => array('423' => 'note_locked: the note is locked; it is opened with its PIN on the notes screen.'),
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_notes_channel_edit',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => ws_api_note_channel_edit_schema(),
            'summary'     => 'Let a channel\'s posters edit my note',
            'description' => 'The owner\'s switch on the card of their own note shared in a channel: can_edit true lets whoever may post in the channel change the note, false takes it back. Only from the person\'s own team devices session (POST /auth/login): an application key or an OAuth connection gets 403, as who may change their note is theirs to say. Not the owner\'s own note, or a channel\'s note: 403; locked: 423 note_locked; not shared in that channel by the note itself (a shared note group\'s share is the group\'s): 422 on channel_id.',
            'details'     => 'channels on the note lists where it is shared. A channel\'s own note (owner_channel_id) has no switch: who may post there changes it. The card\'s message changes, so changed_since returns it.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The channel the note is shared in.'),
                array('name' => 'can_edit', 'in' => 'body', 'type' => 'bool', 'required' => true, 'description' => 'Whether the channel\'s posters may change the note.'),
            ),
        ),
    );
}

// What the two "Send as Word" routes answer.
function ws_api_note_word_sent_schema()
{
    return array('message_id' => 'integer', 'name' => 'string');
}

// What POST /workspace/notes/{id}/channel-edit answers.
function ws_api_note_channel_edit_schema()
{
    return array('note_id' => 'integer', 'channel_id' => 'integer', 'can_edit' => 'boolean', 'message_id' => 'integer');
}

// What POST /workspace/channels/{id}/notes answers.
function ws_api_channel_note_written_schema()
{
    return array('message_id' => 'integer', 'note_id' => 'integer', 'revision' => 'integer');
}

/**
 * A channel's own notes, a page at a time (ws_note_channel_page()).
 */
function ws_api_channel_notes_list($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);
    $after = null;

    if (isset($params['cursor']) && ($params['cursor'] !== '')) {
        $cursor = api_cursor_decode($params['cursor']);
        $after = ($cursor === null) ? null : ws_notes_position_unpack($cursor['v'], $cursor['i']);

        if (($after === null) || ((int) $after['group'] !== 0)) {
            api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
        }
    }

    $limit = (int) ($params['limit'] ?? 100);
    $page = ws_note_channel_page($viewer, $channel, array(
        'search' => (string) ($params['search'] ?? ''),
        'after'  => $after,
        'limit'  => $limit,
    ));
    $out = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    foreach ($page['rows'] as $note) {
        $out[] = ws_api_note_present($viewer, $note);
    }

    $next = ($page['next'] !== null)
        ? api_cursor_encode(ws_notes_position_pack(0, $page['next']['updated_at']), $page['next']['id'])
        : null;

    api_ok_list($out, $limit, $next, $page['total']);
}

/**
 * Writes a note in a channel with its card (ws_note_channel_write()).
 */
function ws_api_channel_notes_create($params)
{
    $viewer = ws_api_viewer();

    if (!ws_notes_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $writer = ws_api_message_writer();
    $data = array(
        'title'         => (string) ($params['title'] ?? ''),
        'body'          => (string) ($params['body'] ?? ''),
        'channel_edit'  => !empty($params['channel_edit']),
        'markdown'      => true,
        'app_id'        => (int) $writer['app_id'],
        'via_client_id' => (int) $writer['via_client_id'],
    );

    $checked = ws_note_channel_write_check($viewer, $channel, $data);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], ($checked['field'] !== '') ? $checked['field'] : 'body');
    }

    api_dry_run_stop('created', 'workspace_note', array(
        'channel_id'   => (int) $channel['id'],
        'title'        => (string) $checked['title'],
        'length'       => mb_strlen((string) $checked['body']),
        'channel_edit' => $data['channel_edit'],
    ));

    $result = ws_note_channel_write($viewer, $channel, $data);

    if (!$result['ok']) {
        if ($result['error'] === lang('The note could not be saved.')) {
            api_fail_server($result['error']);
        }

        api_fail_validation($result['error'], ($result['field'] !== '') ? $result['field'] : 'body');
    }

    api_ok(array('message_id' => (int) $result['message_id'], 'note_id' => (int) $result['note_id'], 'revision' => (int) $result['revision']), 201);
}

/**
 * Moves a note of the owner's into a channel (ws_note_move()).
 */
function ws_api_notes_move($params)
{
    $viewer = ws_api_viewer();

    if (!ws_notes_ready() || !ws_note_channel_owner_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $note = ws_api_note_or_404($viewer, $params['id']);
    ws_api_note_locked_stop($viewer, $note);

    $channel = ws_api_channel_or_404($viewer, $params['channel_id']);
    $checked = ws_note_move_check($viewer, $note, $channel);

    if (!$checked['ok']) {
        if ($checked['field'] === 'note_id') {
            api_fail(403, 'forbidden', $checked['error']);
        }

        api_fail_validation($checked['error'], 'channel_id');
    }

    api_dry_run_stop('updated', 'workspace_note', array(
        'id'         => (int) $note['id'],
        'channel_id' => (int) $channel['id'],
        'card'       => ($checked['card'] !== null) ? 'kept' : 'posted',
    ));

    $writer = ws_api_message_writer();
    $result = ws_note_move($viewer, $note, $channel, array(
        'app_id'        => (int) $writer['app_id'],
        'via_client_id' => (int) $writer['via_client_id'],
    ));

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'channel_id');
    }

    api_ok(ws_api_note_present($viewer, ws_note_present($viewer, ws_note_for($viewer, (int) $note['id'], 'view'))));
}

/**
 * Copies a channel's note into the owner's own notes (ws_note_copy_mine()).
 */
function ws_api_notes_copy_mine($params)
{
    $viewer = ws_api_viewer();

    if (!ws_notes_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $note = ws_api_note_or_404($viewer, $params['id']);
    ws_api_note_locked_stop($viewer, $note);

    $checked = ws_note_copy_mine_check($viewer, $note);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'id');
    }

    api_dry_run_stop('created', 'workspace_note', array(
        'from_note_id' => (int) $note['id'],
        'title'        => (string) $checked['data']['title'],
    ));

    $result = ws_note_copy_mine($viewer, $note, array('app_id' => (int) ws_api_message_writer()['app_id']));

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'id');
    }

    api_ok(ws_api_note_present($viewer, ws_note_present($viewer, ws_note_for($viewer, $result['note_id'], 'view'))), 201);
}

/**
 * A note as a Word file, streamed from the disk as the panel's download is
 * (pg_note_docx_file()), so its large pictures are never held in memory.
 */
function ws_api_notes_word($params)
{
    $viewer = ws_api_viewer();

    if (!ws_notes_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $note = ws_api_note_or_404($viewer, $params['id']);
    ws_api_note_locked_stop($viewer, $note);

    $reserved = tempnam(sys_get_temp_dir(), 'pg_note_docx_');
    // Beside the reserved name, which goes once the file is there: on
    // Windows tempnam() can hand out a name just deleted.
    $path = ($reserved !== false) ? $reserved . '.docx' : '';
    $written = ($path !== '') && pg_note_docx_file($viewer, $note, null, $path);

    if ($reserved !== false) {
        @unlink($reserved);
    }

    if (!$written) {
        @unlink($path);
        api_fail_server(lang('The Word file could not be made.'));
    }

    // api_send_file() ends the request; the file goes after it is sent.
    register_shutdown_function(function () use ($path) {
        @unlink($path);
    });

    $taken = array();
    api_send_file($path, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', pg_note_docx_name(ws_note_title($viewer, $note), (int) $note['id'], $taken));
}

/**
 * Posts a note as a Word file message in a channel (ws_note_card_word()).
 */
function ws_api_notes_word_send($params)
{
    $viewer = ws_api_viewer();

    if (!ws_notes_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $note = ws_api_note_or_404($viewer, $params['id']);
    ws_api_note_locked_stop($viewer, $note);
    $channel = ws_api_channel_or_404($viewer, $params['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $writer = ws_api_message_writer();
    $options = array('app_id' => (int) $writer['app_id'], 'via_client_id' => (int) $writer['via_client_id']);
    $checked = ws_note_card_word_check($viewer, $channel, (int) $note['id'], $options);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'channel_id');
    }

    api_dry_run_stop('created', 'workspace_message', array(
        'channel_id' => (int) $channel['id'],
        'note_id'    => (int) $note['id'],
        'name'       => (string) $checked['name'],
    ));

    $result = ws_note_card_word($viewer, $channel, (int) $note['id'], $options);

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'channel_id');
    }

    api_ok(array('message_id' => (int) $result['message_id'], 'name' => (string) $checked['name']), 201);
}

/**
 * Posts a title and a text as a Word file message in a channel, no note
 * kept (ws_note_channel_word()).
 */
function ws_api_channel_notes_word($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $writer = ws_api_message_writer();
    $options = array('app_id' => (int) $writer['app_id'], 'via_client_id' => (int) $writer['via_client_id']);
    $data = array('title' => (string) ($params['title'] ?? ''), 'body' => (string) ($params['body'] ?? ''));
    $checked = ws_note_channel_word_check($viewer, $channel, $data, $options);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], ($checked['field'] !== '') ? $checked['field'] : 'body');
    }

    api_dry_run_stop('created', 'workspace_message', array(
        'channel_id' => (int) $channel['id'],
        'name'       => (string) $checked['name'],
    ));

    $result = ws_note_channel_word($viewer, $channel, $data, $options);

    if (!$result['ok']) {
        api_fail_validation($result['error'], ($result['field'] !== '') ? $result['field'] : 'body');
    }

    api_ok(array('message_id' => (int) $result['message_id'], 'name' => (string) $checked['name']), 201);
}

/**
 * The owner's "posters may edit" switch of their note shared in a channel
 * (ws_note_channel_edit_set()); the person's own word only.
 */
function ws_api_notes_channel_edit($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can say who may change their note; an application key or an OAuth connection cannot do it for them.'));
    $viewer = ws_api_viewer();

    if (!ws_notes_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $note = ws_api_note_or_404($viewer, $params['id']);

    if (((int) $note['user_id'] !== (int) $viewer['id']) || (ws_note_channel_of($note) > 0)) {
        api_fail(403, 'forbidden', lang('Only the one who wrote a note can share it.'));
    }

    ws_api_note_locked_stop($viewer, $note);

    $channel_id = (int) $params['channel_id'];
    $can_edit = !empty($params['can_edit']);
    $checked = ws_note_channel_edit_check($viewer, $note, $channel_id);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'channel_id');
    }

    api_dry_run_stop('updated', 'workspace_note', array(
        'id'         => (int) $note['id'],
        'channel_id' => $channel_id,
        'can_edit'   => $can_edit,
    ));

    $result = ws_note_channel_edit_set($viewer, $note, $channel_id, $can_edit);

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'channel_id');
    }

    api_ok(array('note_id' => (int) $note['id'], 'channel_id' => $channel_id, 'can_edit' => $can_edit, 'message_id' => (int) $result['message_id']));
}
