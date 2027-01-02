<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - canvases drawn in the image editor: "New canvas" in a channel's
 * Insert menu and in a note's toolbar. The editor opens an empty artboard,
 * draws it to a PNG on save and posts the PNG with its document to
 * workspace_file_save.php; the PNG becomes the message's file (or the note's),
 * and the document is kept beside it in file_versions, so a later "Edit the
 * picture" opens the layers again, texts still editable.
 *
 * A document that may not be kept (a pasted picture inside it, over 1 MB:
 * pg_file_versions_doc_storable()) leaves the picture only; it then opens as
 * any picture does.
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
 * Is this the document of a canvas: version 1, an artboard with its size, no
 * source picture? Works on the array and the object decode alike. Pure.
 *
 * @param mixed $doc
 * @return bool
 */
function ws_canvas_is_doc($doc)
{
    pg_picture_load();

    return pg_image_editor_canvas_is_doc($doc);
}

/**
 * The canvas document as kept in a version row: JSON, or '' when it is no
 * canvas or may not be kept (pg_file_versions_doc_storable()). The object
 * decode keeps an empty {} an object. Pure.
 *
 * @param mixed $doc the editor's document, decoded as objects
 * @return string
 */
function ws_canvas_doc_json($doc)
{
    pg_picture_load();

    return pg_image_editor_canvas_doc_json($doc);
}

/**
 * The name a new canvas's file goes by: what the editor sent, without an
 * extension, else "Canvas"; always a PNG. Pure but for lang().
 *
 * @param mixed $name
 * @return string
 */
function ws_canvas_file_name($name)
{
    $base = trim(preg_replace('/\.[a-z0-9]{2,5}$/i', '', is_string($name) ? $name : ''));
    $base = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', ' ', $base));

    if ($base === '') {
        $base = lang('Canvas');
    }

    return mb_substr($base, 0, 120) . '.png';
}

/**
 * The PNG of a canvas the editor drew (request picture), checked against its
 * document's artboard size. The request is the editor's save body decoded as
 * arrays.
 *
 * @param array $request
 * @return array error: '' or why not; data: the PNG's bytes
 */
function ws_canvas_picture($request)
{
    $refused = array('error' => lang('Invalid request.'), 'data' => '');
    $doc = $request['doc'] ?? null;

    if (!ws_canvas_is_doc($doc)) {
        return $refused;
    }

    pg_picture_load();

    $check = pg_image_edit_validate($doc);

    if (($check['error'] !== '') || !$check['artboard']) {
        return $refused;
    }

    $directory = PG_FUNCTIONS_DIR . '/data';
    $temporary = $directory . '/ws_canvas_' . bin2hex(random_bytes(8)) . '.png';

    if (!pg_image_editor_take_png($request['picture'] ?? '', $temporary, $check['artboard']['width'], $check['artboard']['height'])) {
        return $refused;
    }

    // The browser's PNG is recompressed when that makes it smaller, as a
    // new picture of the File Manager is.
    pg_process_image_file($temporary);

    $data = @file_get_contents($temporary);
    @unlink($temporary);

    if (!is_string($data) || ($data === '')) {
        return array('error' => lang('The file could not be saved.'), 'data' => '');
    }

    return array('error' => '', 'data' => $data);
}

/**
 * The file name a picture from this computer is kept under beside a
 * canvas: the name it came with, else "Picture", in the type of its bytes.
 * Pure but for lang().
 *
 * @param mixed  $name
 * @param string $type png or jpg
 * @return string
 */
function ws_canvas_picture_name($name, $type)
{
    $base = is_string($name) ? pg_basename(str_replace('\\', '/', $name)) : '';
    $base = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', ' ', preg_replace('/\.[a-z0-9]{2,5}$/i', '', $base)));

    if ($base === '') {
        $base = lang('Picture');
    }

    return mb_substr($base, 0, 120) . '.' . $type;
}

/**
 * Points the image layers of a canvas document at the files their pictures
 * were kept as ($saved: layer id => {id, url}) and counts the pictures left
 * in it as data: URLs, which keep the document from being stored. Pure.
 *
 * @param mixed $doc   decoded as objects; changed
 * @param array $saved
 * @return int
 */
function ws_canvas_pictures_point($doc, $saved)
{
    if (!is_object($doc) || !isset($doc->layers) || !is_array($doc->layers)) {
        return 0;
    }

    $left = 0;

    foreach ($doc->layers as $layer) {
        if (!is_object($layer) || !isset($layer->id) || !is_string($layer->id)) {
            continue;
        }

        if (isset($saved[$layer->id])) {
            $layer->src = (string) $saved[$layer->id]['url'];
            $layer->fileId = (int) $saved[$layer->id]['id'];
        } elseif (isset($layer->src) && is_string($layer->src) && (strncmp($layer->src, 'data:', 5) === 0)) {
            $left++;
        }
    }

    return $left;
}

/**
 * Keeps each picture from this computer (the save's pictures, as
 * pg_image_editor_picture_list() reads them) as a file in the folder of the
 * canvas's file, so it is read by whoever may read the canvas, and points
 * its layer at it; equal bytes in two layers are one file. A picture over
 * the Workspace's file size, of a blocked name or that cannot be written
 * stays in the document as it came; the document is then not kept and the
 * canvas opens as a flat picture.
 *
 * @param int   $file_id the canvas's file
 * @param mixed $doc     decoded as objects; changed
 * @param mixed $pictures
 * @param int   $user_id
 * @return array layer id => {id, url}
 */
function ws_canvas_pictures_keep($file_id, $doc, $pictures, $user_id)
{
    pg_picture_load();

    $list = pg_image_editor_picture_list($pictures);
    $folder = $list ? (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $file_id . "'") : 0;

    // A canvas outside a folder (the schema not updated yet) has no access
    // of its own to share.
    if (!$list || ($folder <= 0) || !is_object($doc)) {
        return array();
    }

    $settings = pg_image_settings();
    $saved = array();
    $kept = array();

    foreach ($list as $picture) {
        // The same picture in two layers is one file.
        $same = sha1($picture['data']);

        if (isset($kept[$same])) {
            $saved[$picture['id']] = $kept[$same];
            continue;
        }

        $type = (strncmp($picture['data'], 'data:image/png', 14) === 0) ? 'png' : 'jpg';
        $name = get_unique_name(array('name' => prepare_file_name(ws_canvas_picture_name($picture['name'], $type)), 'type' => 'file'));

        if (pg_upload_name_blocked($name)) {
            continue;
        }

        $path = FILE_DIRECTORY_PATH . '/' . $name;
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (!pg_image_editor_take_picture($picture['data'], $temporary)) {
            continue;
        }

        // The site's upload cap, as an upload has it.
        if (!pg_image_upload_cap_apply($temporary, $settings['upload_max_dimension'], $settings['resize_quality'])) {
            pg_process_image_file($temporary);
        }

        if (!pg_photo_location_clean_file($temporary) || ((int) @filesize($temporary) > ws_upload_max_bytes()) || file_exists($path) || !@rename($temporary, $path)) {
            @unlink($temporary);
            continue;
        }

        // The database may have closed the connection while the picture was
        // worked on.
        pg_db_guard_wait_back(20);

        $id = pg_file_record_new($path, $name, $type, array(
            'folder'    => $folder,
            'size'      => (int) filesize($path),
            'user'      => (int) $user_id,
            'design'    => '0',
            'optimized' => '0'));

        if (!$id) {
            continue;
        }

        $saved[$picture['id']] = $kept[$same] = array('id' => $id, 'url' => PATH . encode_url_path($name));
    }

    ws_canvas_pictures_point($doc, $saved);

    return $saved;
}

/**
 * Why a photo sent to a channel as a canvas (the Artifact Canvas's "Send to
 * a channel as a canvas...") cannot go: its picture, the layer $photo of
 * the pictures the save carries, larger than a Workspace file may be. ''
 * when it may go, or when no photo is named. Pure.
 *
 * @param mixed  $pictures  the save's pictures [{id, data, name}]
 * @param string $photo     the layer id the photo became
 * @param int    $max_bytes ws_upload_max_bytes()
 * @return string
 */
function ws_canvas_photo_refusal($pictures, $photo, $max_bytes)
{
    $photo = (string) $photo;

    if ($photo === '') {
        return '';
    }

    foreach ((array) $pictures as $picture) {
        if (!is_array($picture) || ((string) ($picture['id'] ?? '') !== $photo)) {
            continue;
        }

        $data = (string) ($picture['data'] ?? '');
        $comma = strpos($data, ',');
        $bytes = ($comma === false) ? 0 : (int) floor((strlen($data) - $comma - 1) * 3 / 4);

        if (($comma === false) || ($bytes <= 0)) {
            break;
        }

        if (((int) $max_bytes > 0) && ($bytes > (int) $max_bytes)) {
            return lang(array('string' => 'The photo is larger than {var:1} MB, the most a Workspace file may be, so it cannot be sent as a canvas.', 'vars' => (int) floor($max_bytes / 1048576)));
        }

        return '';
    }

    return lang('The photo could not be sent as a canvas.');
}

/**
 * Keeps a canvas's document beside the file just written from it, as the
 * file's newest version (source 'new'), after its pictures from this
 * computer became files beside it (ws_canvas_pictures_keep()). Nothing when
 * the versions table is not installed yet or the document may not be kept.
 *
 * @param int    $file_id
 * @param mixed  $doc      decoded as objects; its picture layers are changed
 * @param int    $user_id
 * @param mixed  $pictures the save's pictures
 * @param mixed  $turns    the save's sets of views (ws_canvas_turns_keep())
 * @param int    $from     the newest version of the file it took the place
 *                         of in its message: the versions are counted on
 * @return array ws_canvas_kept_answer(), with turns when there were any
 */
function ws_canvas_keep($file_id, $doc, $user_id, $pictures = null, $turns = null, $from = 0)
{
    $saved = ws_canvas_pictures_keep($file_id, $doc, $pictures, $user_id);
    $views = ($turns !== null) ? array('turns' => (object) ws_canvas_turns_keep($file_id, $doc, $turns, $user_id)) : array();
    $why = '';

    pg_picture_load();

    pg_image_editor_canvas_keep($file_id, $doc, $user_id, 'new', false, 0, $why, $from);

    return ws_canvas_kept_answer($saved, $why) + $views;
}

/**
 * The turning objects of a canvas's 3D drawings, kept as files in the
 * canvas's folder as its pictures are, each as it came.
 *
 * @param int   $file_id the canvas's file
 * @param mixed $doc     decoded as objects; changed
 * @param mixed $turns   the save's sets of views
 * @param int   $user_id
 * @return array drawing id => {id, url}
 */
function ws_canvas_turns_keep($file_id, $doc, $turns, $user_id)
{
    $folder = is_object($doc) ? (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $file_id . "'") : 0;

    if ($folder <= 0) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_turning.php');

    return pg_drawing_3d_turns_keep($doc, $turns, function ($bytes, $name, $frames) use ($folder, $user_id) {
        return pg_drawing_3d_turn_store($bytes, $name, $frames, $folder, array('id' => (int) $user_id), ws_upload_max_bytes());
    });
}

/**
 * What a save answers about the canvas's document: whether it was kept, the
 * code of the reason when not and its sentence, and the pictures kept
 * beside it. An empty reason says kept, also for a photo's edit, which has
 * no layers to keep. Pure but for lang().
 *
 * @param array  $pictures ws_canvas_pictures_keep()'s answer
 * @param string $why      pg_image_editor_canvas_keep()'s reason
 * @return array kept, why, why_text, pictures
 */
function ws_canvas_kept_answer($pictures, $why)
{
    pg_picture_load();

    return array(
        'kept'     => ((string) $why === ''),
        'why'      => (string) $why,
        'why_text' => pg_image_editor_canvas_sent_why_text($why),
        'pictures' => (object) $pictures,
    );
}

/**
 * The canvas document a file was drawn from, while the file still holds
 * those pixels (not changed outside since); null for any other picture.
 *
 * @param int         $file_id
 * @param string|null $stored  the file's name as stored, '' when it is gone; null reads it
 * @return object|null decoded as objects
 */
function ws_canvas_open_doc($file_id, $stored = null)
{
    pg_picture_load();

    return pg_image_editor_canvas_open_doc($file_id, $stored);
}

/**
 * The newest version number of a canvas's file, 0 without one.
 *
 * @param int $file_id
 * @return int
 */
function ws_canvas_version($file_id)
{
    pg_picture_load();

    return pg_file_versions_ready() ? (int) pg_file_versions_newest_no((int) $file_id) : 0;
}

/**
 * The texts of the canvas in the channel and the notes screens.
 *
 * @return array key => text
 */
function ws_canvas_js_strings()
{
    return array(
        'canvas_new'     => lang('New canvas'),
        'canvas_new_presentation' => lang('New presentation'),
        'canvas_send'    => lang('Send the canvas'),
        // Its words on a narrow phone (under 576 px).
        'canvas_send_short' => lang('Send'),
        'canvas_sent'    => lang('The canvas was sent.'),
        'canvas_to_note' => lang('Add to the note'),
        'canvas_edited_by' => ws_js_template('Edited by @{var:1}', 1),
        'canvas_edited_app' => ws_js_template('Edited through {var:1}', 1),
        'canvas_edited_through' => lang('Edited by a connected application'),
        'canvas_undo'      => lang('Undo'),
        'canvas_undo_ask'  => lang(array('string' => 'Put back the canvas as it was before this edit? The edit stays among its versions: {var:1} › {var:2} in the message\'s menu.', 'vars' => array(lang('More'), lang('Versions')))),
        'canvas_undone'    => lang('The canvas is back as it was.'),
    );
}

/**
 * Whether a canvas version's picture is still to be drawn by a member's
 * browser: an agent's version (an agent cannot draw) whose document says
 * picture: pending. A person's save may carry the mark along from the
 * document it opened, but the browser drew that picture. Pure.
 *
 * @param mixed  $doc    decoded as arrays or objects
 * @param string $source the version row's source
 * @return bool
 */
function ws_canvas_doc_pending($doc, $source)
{
    return ws_canvas_doc_mark($doc, $source) === 'pending';
}

/**
 * The mark of an agent's canvas version: pending (its picture is blank
 * until a browser draws it), server (the server drew it,
 * includes/workspace/canvas_draw.php; a browser that shows it draws it
 * again and its picture replaces the server's) or '' (a browser drew it,
 * or the version is a person's). Pure.
 *
 * @param mixed  $doc    decoded as arrays or objects
 * @param string $source the version row's source
 * @return string
 */
function ws_canvas_doc_mark($doc, $source)
{
    if (is_object($doc)) {
        $doc = json_decode(json_encode($doc), true);
    }

    $mark = (is_array($doc) && isset($doc['picture'])) ? $doc['picture'] : '';

    return (((string) $source === 'agent') && in_array($mark, array('pending', 'server'), true)) ? $mark : '';
}

/**
 * The address a canvas's picture is shown under in the conversation: the
 * file's address with its version, so a browser that kept the blank picture
 * (or an older one, or the server's) asks again once the picture is drawn.
 * Pure.
 *
 * @param string     $url     the file's address
 * @param array|null $newest  version_no, pending and server of the newest
 *                            version, or null
 * @return string
 */
function ws_canvas_picture_url($url, $newest)
{
    if (!is_array($newest) || ((int) ($newest['version_no'] ?? 0) <= 0)) {
        return (string) $url;
    }

    $mark = !empty($newest['pending']) ? 'p' : (!empty($newest['server']) ? 's' : '');

    return $url . ((strpos((string) $url, '?') === false) ? '?' : '&') . 'v=' . (int) $newest['version_no'] . $mark;
}

/**
 * The newest version of a message's canvas as the conversation needs it:
 * its number, whether its picture waits for a browser (pending) and
 * whether the server drew it (server: a browser draws it again). One
 * query; null for a picture with no kept document.
 *
 * @param int $file_id
 * @return array|null version_no, pending, server, data, edited_by, edited_through, edited_app
 */
function ws_canvas_message_state($file_id)
{
    return ws_canvas_card_states(array($file_id))[(int) $file_id] ?? null;
}

/**
 * ws_canvas_message_state() for a page of messages, in one query.
 *
 * @param int[] $file_ids
 * @return array file_id => state; a picture with no kept document is left out
 */
function ws_canvas_card_states($file_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $file_ids), function ($id) {
        return $id > 0;
    })));
    $states = array();

    if (empty($ids)) {
        return $states;
    }

    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return $states;
    }

    // An agent's version carries the agent as the document's last member
    // ("by", api_canvas.php): only that tail is read, never the whole
    // document. Whether an earlier version is there tells an edit from
    // the version the agent made the canvas with.
    $rows = db_items("SELECT v.file_id, v.version_no, v.source, v.doc_json <> '' AS has_doc, v.doc_json LIKE '%\"picture\":\"pending\"%' AS marked,
            v.doc_json LIKE '%\"picture\":\"server\"%' AS served, v.doc_json LIKE '%\"type\":\"data\"%' AS charted,
            v.doc_json LIKE '%\"scenes\":[{%' AS scened,
            IF(v.source = 'agent', SUBSTRING(v.doc_json, LOCATE('\"by\":{', v.doc_json), 300), '') AS by_part, m.earlier
        FROM file_versions AS v
        INNER JOIN (SELECT file_id, MAX(version_no) AS newest, COUNT(*) - 1 AS earlier FROM file_versions
                WHERE file_id IN (" . implode(',', $ids) . ") GROUP BY file_id) AS m
            ON m.file_id = v.file_id AND m.newest = v.version_no");

    foreach ((array) $rows as $row) {
        $state = ws_canvas_version_state($row);

        if ($state === null) {
            continue;
        }

        $states[(int) $row['file_id']] = $state + array(
            // A data layer in it: the card draws it again from the reader's
            // rows (workspace_canvas_picture.js, follow()).
            'data'      => !empty($row['charted']),
            // A list of scenes in it: the card reads the document once in view
            // and, from two scenes on, shows the first with Present.
            'scenes'    => !empty($row['scened']),
            'edited_by' => (((string) $row['source'] === 'agent') && ((int) $row['earlier'] > 0)) ? ws_canvas_by_handle((string) $row['by_part']) : '',
            // The person's own OAuth connection edited it.
            'edited_through' => ((string) $row['source'] === 'agent') && ((int) $row['earlier'] > 0) && ws_canvas_by_person((string) $row['by_part']),
            'edited_app' => (((string) $row['source'] === 'agent') && ((int) $row['earlier'] > 0)) ? ws_canvas_by_app((string) $row['by_part']) : '',
        );
    }

    return $states;
}

/**
 * The newest version of a canvas as the conversation reads it, from its
 * row: its number, whether its picture waits for a browser (marked
 * picture: pending) and whether the server drew it (picture: server, a
 * browser draws it again), both for an agent's version only
 * (ws_canvas_doc_mark()). Null for a picture whose newest version keeps no
 * document. Pure.
 *
 * @param array|null|false $row version_no, source, has_doc, marked, served
 * @return array|null version_no, pending, server
 */
function ws_canvas_version_state($row)
{
    if (!is_array($row) || empty($row['has_doc'])) {
        return null;
    }

    $agent = ((string) $row['source'] === 'agent');

    return array(
        'version_no' => (int) $row['version_no'],
        'pending'    => !empty($row['marked']) && $agent,
        'server'     => empty($row['marked']) && !empty($row['served']) && $agent,
    );
}

/**
 * ws_canvas_message_state() for many pictures at once, without the agent's
 * handle: one query for a page of messages.
 *
 * @param int[] $file_ids
 * @return array file_id => version_no, pending, server (pictures with a
 *               kept document only)
 */
function ws_canvas_message_states($file_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $file_ids), function ($id) {
        return $id > 0;
    })));
    $states = array();

    if (empty($ids)) {
        return $states;
    }

    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return $states;
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        $rows = db_items("SELECT v.file_id, v.version_no, v.source, v.doc_json <> '' AS has_doc, v.doc_json LIKE '%\"picture\":\"pending\"%' AS marked,
                v.doc_json LIKE '%\"picture\":\"server\"%' AS served
            FROM file_versions AS v
            INNER JOIN (SELECT file_id, MAX(version_no) AS newest FROM file_versions WHERE file_id IN (" . implode(',', $chunk) . ") GROUP BY file_id) AS m
                ON m.file_id = v.file_id AND m.newest = v.version_no");

        foreach ((array) $rows as $row) {
            $state = ws_canvas_version_state($row);

            if ($state !== null) {
                $states[(int) $row['file_id']] = $state;
            }
        }
    }

    return $states;
}

/**
 * The agent's handle from the tail of a version's document that starts at
 * its "by" member; '' when there is none. Pure.
 *
 * @param string $part
 * @return string
 */
function ws_canvas_by_handle($part)
{
    if ((strpos((string) $part, '"by":{') !== 0) || !preg_match('/^"by":\{[^{}]*"handle":"([A-Za-z0-9_-]{1,64})"/', (string) $part, $match)) {
        return '';
    }

    return $match[1];
}

/**
 * Whether the tail of a version's document that starts at its "by" member
 * names the person their OAuth connection drew for
 * (ws_api_canvas_person_by()). Pure.
 *
 * @param string $part
 * @return bool
 */
function ws_canvas_by_person($part)
{
    return preg_match('/^"by":\{[^{}]*"kind":"person"/', (string) $part) === 1;
}

/**
 * The application connected by sign-in the tail of a version's document
 * that starts at its "by" member names (version_client.php); '' when it
 * names none, as a version kept before the application was written.
 *
 * @param string $part
 * @return string
 */
function ws_canvas_by_app($part)
{
    // The name is the application's own words: read as JSON, never cut at a
    // quote or a brace in it.
    if (!ws_canvas_by_person($part) || !preg_match('/^"by":(\{(?:[^{}"\\\\]|"(?:[^"\\\\]|\\\\.)*")*\})/u', (string) $part, $match)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/version_client.php');

    return ws_version_client_name(json_decode($match[1], true));
}

/**
 * The mark a person's canvas carries in the conversation while its newest
 * version is an agent's edit, or one of their own OAuth connection ('' as
 * the handle): the agent's handle, the version it made and whether this reader may put back the version before (Undo: whoever may
 * edit the message, ws_canvas_undo()). Null otherwise. Pure.
 *
 * @param array|null $state       ws_canvas_message_state()
 * @param string     $sender_kind the message's sender kind
 * @param bool       $may_edit    may the reader edit the message
 * @return array|null handle, app, version, can_undo
 */
function ws_canvas_edit_mark($state, $sender_kind, $may_edit)
{
    if (!is_array($state) || (((string) ($state['edited_by'] ?? '') === '') && empty($state['edited_through'])) || ((string) $sender_kind !== 'user')) {
        return null;
    }

    return array(
        'handle'   => (string) $state['edited_by'],
        'app'      => (string) ($state['edited_app'] ?? ''),
        'version'  => (int) $state['version_no'],
        'can_undo' => (bool) $may_edit,
    );
}

/**
 * Undo of an agent's edit on a person's canvas: the version before the
 * agent's becomes the newest one again, as a new version (source restore)
 * with its document and its pixels, so the agent's edit stays among the
 * versions. Only for whoever may edit the message (its author, while they
 * may write in the channel), only while the newest version is still the
 * agent's edit the screen showed ($version; 409 otherwise), and not when
 * the version before is itself an agent's picture no browser drew yet.
 *
 * @param array $viewer
 * @param array $message    ws_messages row
 * @param int   $version    the version_no of the agent's edit
 * @param bool  $check_only make every check and write nothing (the API's dry run)
 * @return array ok, status (HTTP), error
 */
function ws_canvas_undo($viewer, $message, $version, $check_only = false)
{
    $refuse = function ($error, $status) {
        return array('ok' => false, 'status' => $status, 'error' => $error);
    };

    $checked = ws_message_edit_check($viewer, $message, (string) $message['body']);

    if (!$checked['ok'] || ((string) $message['sender_kind'] !== 'user')) {
        return $refuse($checked['ok'] ? lang('You can only change your own messages.') : $checked['error'], 403);
    }

    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return $refuse(lang('The database has to be updated first.'), 503);
    }

    $file_id = (int) $message['file_id'];
    $stored = ($file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'") : '';
    $newest = ($stored !== '') ? pg_file_versions_newest($file_id) : null;

    if (!$newest || ((string) $newest['source'] !== 'agent') || ((int) $newest['version_no'] !== (int) $version)) {
        return $refuse(lang('The canvas changed since. Look at it again.'), 409);
    }

    $before = db_item("SELECT * FROM file_versions WHERE file_id = '" . $file_id . "' AND version_no < '" . (int) $newest['version_no'] . "'
        ORDER BY version_no DESC LIMIT 1");

    if (!$before || ((string) $before['doc_json'] === '') || !is_file(pg_file_versions_path($before))) {
        return $refuse(lang('There is no version before this edit.'), 409);
    }

    if (ws_canvas_doc_pending(json_decode((string) $before['doc_json'], true), $before['source'])) {
        return $refuse(lang('The version before this edit has no picture yet. Try again in a moment.'), 409);
    }

    if ($check_only) {
        return array('ok' => true, 'status' => 200, 'error' => '');
    }

    $data = @file_get_contents(pg_file_versions_path($before));
    // Written in the file directory, as the picture's take writes it.
    $name = basename($stored);
    $path = FILE_DIRECTORY_PATH . '/' . $name;

    if (!is_string($data) || !pg_image_editor_put($path, $data)
        || !pg_file_versions_add($file_id, $path, (string) $before['doc_json'], 'restore', (int) $viewer['id'], (int) $before['redacted'] === 1)) {
        return $refuse(lang('The file could not be saved.'), 500);
    }

    pg_file_versions_prune($file_id);

    // Every write goes to the file directory, which the general job takes
    // as the file's bytes (pg_file_storage_reconcile_run()).
    db_q("UPDATE files SET size = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array(strlen($data), $file_id));

    if (function_exists('pg_file_cache_forget')) {
        pg_file_cache_forget($file_id);
    }

    ws_message_touch((int) $message['id']);

    return array('ok' => true, 'status' => 200, 'error' => '');
}

/**
 * The picture a member's browser drew of a pending canvas (action
 * canvas_picture of workspace_file_save.php), taken once: only while the
 * newest version is the one drawn ($version), is an agent's and is still
 * pending or drawn by the server, the file still the picture of that
 * version, and only from a member who may write in the channel. The PNG
 * must be the artboard's size (ws_canvas_picture()). It is written over the
 * message's file in place (same file, same address) and over the version's
 * copy, and the version's document loses the mark, so the canvas opens with
 * its layers as before and the read says drawn. The first browser wins the
 * conditional UPDATE; any other is answered 409.
 *
 * @param array  $viewer
 * @param array  $message ws_messages row
 * @param array  $channel
 * @param int    $version the version_no the browser drew
 * @param mixed  $picture data: URL of the PNG
 * @return array ok, status (HTTP), error, url
 */
function ws_canvas_picture_take($viewer, $message, $channel, $version, $picture)
{
    $refuse = function ($error, $status) {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'url' => '');
    };

    if (!ws_can_post_channel($viewer, $channel)) {
        return $refuse(lang('You cannot post in that channel.'), 403);
    }

    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return $refuse(lang('The database has to be updated first.'), 503);
    }

    $file_id = (int) $message['file_id'];
    $stored = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");
    $name = basename($stored);
    // Written in the file directory; read through the object store's copy
    // when the file was moved there.
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $newest = ($stored !== '') ? pg_file_versions_newest($file_id) : null;
    $doc = $newest ? json_decode((string) $newest['doc_json'], true) : null;

    if (!$newest || ((int) $newest['version_no'] !== (int) $version) || (ws_canvas_doc_mark($doc, $newest['source']) === '')
        || !pg_file_versions_matches_file($newest, pg_file_local_copy($file_id))) {
        return $refuse(lang('Invalid request.'), 409);
    }

    $png = ws_canvas_picture(array('doc' => $doc, 'picture' => $picture));

    if ($png['error'] !== '') {
        return $refuse($png['error'], 422);
    }

    $object = json_decode((string) $newest['doc_json']);
    unset($object->picture);
    $json = ws_canvas_doc_json($object);

    if ($json === '') {
        return $refuse(lang('Invalid request.'), 422);
    }

    // The claim: only the browser whose UPDATE finds the marked document
    // writes the picture.
    $claimed = db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ? AND doc_hash = ?", array(
        $json, sha1($json), strlen($png['data']), (int) $newest['version_id'], (string) $newest['doc_hash']));

    if (!$claimed || (mysqli_affected_rows(db::$con) !== 1)) {
        return $refuse(lang('Invalid request.'), 409);
    }

    if (!pg_image_editor_put(pg_file_versions_path($newest), $png['data']) || !pg_image_editor_put($path, $png['data'])) {
        // Marked again, so another browser may try; the picture before is
        // put back where it was already written over.
        db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ?", array(
            (string) $newest['doc_json'], (string) $newest['doc_hash'], (int) $newest['size'], (int) $newest['version_id']));

        return $refuse(lang('The file could not be saved.'), 500);
    }

    // Every write goes to the file directory, which the general job takes
    // as the file's bytes (pg_file_storage_reconcile_run()).
    db_q("UPDATE files SET size = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array(strlen($png['data']), $file_id));

    if (function_exists('pg_file_cache_forget')) {
        pg_file_cache_forget($file_id);
    }

    // The others' conversations fetch the message again with the drawn address,
    // the open Boards the cards of the tasks that tag the file.
    ws_message_touch((int) $message['id']);
    ws_task_files_drawn($file_id);

    return array(
        'ok'     => true,
        'status' => 200,
        'error'  => '',
        'url'    => ws_canvas_picture_url(PATH . encode_url_path($stored), array('version_no' => (int) $newest['version_no'], 'pending' => false)),
    );
}
