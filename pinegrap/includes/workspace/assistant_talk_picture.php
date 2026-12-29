<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a picture an assistant draws in a person's talk with it. The
 * same canvas picture the Studio's draw_picture makes (a file or a colour,
 * with text and shapes over it, includes/fn/designer_ai_picture.php),
 * kept in the talk's own folder ("Assistant <id>"), which only its person
 * opens, as an agent's canvas version so the Artifact Canvas opens it with
 * its layers. Pinegrap AI draws it with draw_picture, Claude with POST
 * /workspace/claude/requests/{id}/picture; either way the request's work
 * file keeps it, and the answer carries its card (ws_talk_extras()).
 *
 * Nothing a visitor can open is made here. A record's change that carries
 * the picture (a product's pictures) copies it into a public folder when it
 * is applied, with the applying person's rights (ws_talk_picture_publish()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The side of a talk's picture when none is asked, in pixels. */
if (!defined('WS_TALK_PICTURE_SIDE')) {
    define('WS_TALK_PICTURE_SIDE', 1200);
}

/** The most pictures one answer carries. */
if (!defined('WS_TALK_PICTURES')) {
    define('WS_TALK_PICTURES', 4);
}

/**
 * Loads what the Studio's picture drawing is built from.
 *
 * @return bool loaded
 */
function ws_talk_picture_load()
{
    foreach (array('/includes/fn/designer_ai_attach.php', '/includes/fn/designer_ai_picture.php', '/includes/workspace/canvas_layer_write.php',
        '/includes/workspace/canvas_svg.php', '/includes/workspace/canvas_split_parts.php', '/includes/fn/image_draw.php', '/includes/fn/image_editor.php') as $file) {
        if (!is_file(PG_FUNCTIONS_DIR . $file)) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . $file);
    }

    return function_exists('pg_design_ai_picture_doc');
}

/**
 * Loads the cards of what an answer in a channel, a run on a task and a
 * request asked in a note made. No file of them comes with the module (bootstrap.php): whoever draws, attaches
 * or reads a card calls this first, so a job and a call that touch none do
 * not carry them (tests/assistant_cards_load_test.php).
 */
function ws_ai_cards_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_cards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_task_cards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_note_cards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_page_proposals.php');
}

/**
 * The arguments of a talk's draw_picture: the Studio tool's, without the
 * page and its element. Pure.
 *
 * @param array $properties pg_design_ai_picture_tool()'s properties
 * @return array
 */
function ws_talk_picture_properties($properties)
{
    $out = (array) $properties;
    unset($out['page_id'], $out['node']);
    $out['width'] = array('type' => 'integer', 'description' => 'Pixels, ' . WS_TALK_PICTURE_SIDE . ' when left out.');
    $out['height'] = array('type' => 'integer', 'description' => 'Pixels, ' . WS_TALK_PICTURE_SIDE . ' when left out.');

    return $out;
}

/**
 * Pinegrap AI's draw_picture in a talk, a channel or on a task, in the chat
 * API's function format.
 *
 * @param callable $tool   ws_ai_tools()'s maker
 * @param string   $window talk | channel | task: where the picture is saved
 * @return array|null null where pictures are not drawn
 */
function ws_talk_picture_tool($tool, $window = 'talk')
{
    if (!ws_talk_picture_load()) {
        return null;
    }

    $studio = pg_design_ai_picture_tool();

    $places = array(
        'channel' => 'in this channel\'s own folder, with the person\'s right to add files here,',
        'task'    => 'as a file of this task, with the person\'s right to add files here,',
    );
    $where = $places[$window] ?? 'in the person\'s own files of this talk';

    // A job has no answer a person sits before (assist_making.php).
    $kept = ($window === 'job') ? 'It is saved as a file under this job\'s card; its id (m1, m2) names it afterwards. file also takes the id of a picture made in this job.'
        : 'It is saved ' . $where . ' and shown under your answer, where they open, send or draw it again. To give it to a record, name the file in the record\'s pictures (images) when you propose the change; it is copied to a public folder only when the change is applied.';

    return $tool('draw_picture', 'Draw a picture in the Artifact Canvas: a file (attached or chosen) or a background colour, with text and shapes over it. ' . $kept,
        ws_talk_picture_properties($studio['function']['parameters']['properties']), array());
}

/**
 * Why a person may not have a picture drawn, '' when they may: a basic
 * user with no edit right anywhere adds no file, as on the File Manager.
 * Pure but for lang().
 *
 * @param int  $role
 * @param bool $may_edit no_acl_check() of a basic user
 * @return string
 */
function ws_talk_picture_refusal($role, $may_edit)
{
    return (((int) $role === 3) && !$may_edit) ? lang('You may not add files, so no picture was drawn.') : '';
}

/**
 * A picture drawn from draw_picture's arguments and kept nowhere yet: the
 * document of its layers and its PNG, or a blank marked pending where this
 * server cannot draw every part.
 *
 * @param array      $user pg_load_user_row() of who it is drawn for
 * @param array      $args file, background, width, height, layers, name
 * @param array|null|false $base the picture under the layers when the caller
 *                         has found it (pg_design_ai_picture_base()), false
 *                         when file may not be used; null to look for file
 *                         with $user's rights
 * @return array error; or name, doc, png, pending, width, height, texts
 */
function ws_talk_picture_made($user, $args, $base = null)
{
    $args = is_array($args) ? $args : array();
    $bw = pg_design_ai_picture_side($args['width'] ?? null, null, WS_TALK_PICTURE_SIDE);
    $bh = pg_design_ai_picture_side($args['height'] ?? null, null, WS_TALK_PICTURE_SIDE);

    if (($bw === null) || ($bh === null)) {
        return array('error' => 'width and height are ' . PG_DESIGN_AI_PICTURE_SIDE_MIN . ' to ' . PG_DESIGN_AI_PICTURE_SIDE_MAX . ' pixels. Nothing was drawn.');
    }

    if (trim((string) ($args['file'] ?? '')) !== '') {
        $base = ($base === null) ? pg_design_ai_picture_base($user, $args['file']) : $base;

        if (!$base) {
            return array('error' => 'file is not a picture of the site that can be used here; give the id or address of an attached or chosen picture. Nothing was drawn.');
        }
    }

    $background = trim((string) ($args['background'] ?? ''));
    $made = pg_design_ai_picture_doc($bw, $bh, ($background !== '') ? $background : '#ffffff', $base, $args['layers'] ?? null, ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts());

    if ($made['error'] !== '') {
        return array('error' => $made['error']);
    }

    // Drawn here where this server draws every part, a font file its words
    // lack fetched first; else a blank of its size, marked pending for a
    // browser to draw.
    $drawn = pg_picture_drawing_canvas(json_decode(json_encode($made['doc'])), function ($src) use ($base) {
        return ($base && ((string) $src === (string) $base['url'])) ? pg_file_local_copy($base['id']) : '';
    });
    $doc = $drawn['doc'];
    $png = $drawn['data'];
    $pending = $drawn['pending'];

    if ($pending) {
        $doc->picture = 'pending';
    }

    $name = pg_image_editor_canvas_file_name(mb_substr(trim((string) ($args['name'] ?? '')), 0, 80), 'png', lang('Picture'));

    return array('name' => $name, 'doc' => $doc, 'png' => $png, 'pending' => $pending, 'width' => $bw, 'height' => $bh, 'texts' => (int) $made['texts']);
}

/**
 * Draws a picture for a request of a talk and keeps it in the talk's
 * folder, the request's work file naming it for the answer's card.
 *
 * @param array $asker ws_ai_viewer() of the person who asked
 * @param array $row   the request (ws_ai_requests)
 * @param array $args  file, background, width, height, layers, alt, name
 * @return array error, or ok: file_id, name, url, width, height, pending
 */
function ws_talk_picture_draw($asker, $row, $args)
{
    ws_ai_cards_load();
    pg_picture_load();
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;
    $window = ws_ai_made_window($row, $channel);

    if ($window === '') {
        return array('error' => 'A picture is drawn here only in a channel, on a task or in the person\'s talk with you. Nothing was drawn.');
    }

    $user = function_exists('pg_load_user_row') ? pg_load_user_row((int) $asker['id']) : null;

    if (!is_array($user) || !ws_talk_picture_load()) {
        return array('error' => 'Pictures cannot be drawn on this site. Nothing was drawn.');
    }

    // In a channel, whoever may post there may add a file there.
    if (($window === 'channel') && !ws_can_post_channel($asker, $channel)) {
        return array('error' => ws_ai_made_refused(lang('You cannot post in that channel.')));
    }

    if ($window === 'task') {
        $refused = ws_ai_task_add_refusal($asker, $row, ws_ai_task_pieces_waiting((int) $asker['id'], (int) $row['task_id']));

        if ($refused !== '') {
            return array('error' => ws_ai_task_refused($refused));
        }
    }

    $refused = ($window !== 'talk') ? '' : ws_talk_picture_refusal((int) $user['role'], ((int) $user['role'] !== 3) || no_acl_check((int) $user['id']));

    if ($refused !== '') {
        return array('error' => $refused . ' Tell the person so in your answer.');
    }

    $base = null;

    if (trim((string) ($args['file'] ?? '')) !== '') {
        $base = pg_design_ai_picture_base($user, $args['file']);
        $base = ($base && ws_ai_made_from_open($asker, $row, $base['id'])) ? $base : false;
    }

    $made = ws_talk_picture_made($user, $args, $base);

    if (isset($made['error'])) {
        return $made;
    }

    $name = $made['name'];
    $doc = $made['doc'];
    $png = $made['png'];
    $pending = $made['pending'];
    $bw = $made['width'];
    $bh = $made['height'];

    if ($window === 'task') {
        return ws_ai_task_picture_keep($asker, $row, array('name' => $name, 'doc' => $doc, 'png' => $png, 'pending' => $pending,
            'width' => $bw, 'height' => $bh, 'texts' => (int) $made['texts']));
    }

    $checked = ws_upload_check($asker, $channel, $name, $png);

    if (!$checked['ok']) {
        return array('error' => $checked['error'] . ' Nothing was drawn.');
    }

    $stored = ws_store_file_bytes($channel, $checked['name'], $checked['extension'], $png, (int) $asker['id']);

    if (!$stored['ok']) {
        return array('error' => 'The picture could not be saved.');
    }

    $file_id = (int) $stored['file_id'];
    $file = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");

    // Kept as an agent's version: the Artifact Canvas opens it with its layers.
    $layers = pg_image_editor_canvas_keep($file_id, json_decode(json_encode($doc)), (int) $asker['id'], 'agent', true);

    // A picture left to a browser is a blank that nothing draws without its
    // document: it is taken away again.
    if (!$layers && $pending) {
        ws_upload_discard($file_id);

        return array('error' => 'The picture could not be saved.');
    }

    // Left to an open panel tab of the person (assistant_talk_pieces.php).
    if ($pending) {
        ws_talk_piece_picture((int) $asker['id'], $row, $file_id);
    }

    $picture = array('file_id' => $file_id, 'name' => $file, 'width' => $bw, 'height' => $bh, 'texts' => (int) $made['texts'], 'pending' => $pending);

    $left = array();

    ws_talk_work_file_change((int) $row['id'], function ($data) use ($picture, &$left) {
        $had = (array) ($data['pictures'] ?? array());
        $data['pictures'] = ws_talk_picture_append($had, $picture);
        $left = ws_talk_pictures_left($had);

        return $data;
    });

    return array(
        'ok'      => true,
        'file_id' => $file_id,
        'name'    => $file,
        'url'     => PATH . encode_url_path($file),
        'width'   => $bw,
        'height'  => $bh,
        'pending' => $pending,
        'note'    => 'Shown under your answer.' . ws_talk_pictures_left_told($left) . (($window === 'channel') ? ws_ai_made_told($channel) : '') . ' For a record, give ' . $file . ' in its pictures (images).'
            . ($layers ? ' For a post\'s cover: draft_post with ' . $file_id . ' in its picture field, or for a post or draft that is there propose_change type form, field files, value {"<its picture field>": ' . $file_id . '}.' : '')
            . ($layers ? '' : ' Its layers could not be kept: it opens as one flat picture. Tell the person so.'),
    );
}

/**
 * A request's pictures with one more, the oldest dropped past
 * WS_TALK_PICTURES. Pure.
 *
 * @param array[] $pictures
 * @param array   $picture
 * @return array[]
 */
function ws_talk_picture_append($pictures, $picture)
{
    $pictures = array_values((array) $pictures);
    $pictures[] = $picture;

    return array_slice($pictures, -WS_TALK_PICTURES);
}

/**
 * The names of the pictures an answer no longer shows once one more is drawn.
 * Pure.
 *
 * @param array[] $pictures those before the new one
 * @return string[]
 */
function ws_talk_pictures_left($pictures)
{
    return array_map('strval', array_column(array_slice(array_values((array) $pictures), 0, max(0, count((array) $pictures) + 1 - WS_TALK_PICTURES)), 'name'));
}

/**
 * What the assistant is told of them, '' for none: the file is kept. Pure.
 *
 * @param string[] $left ws_talk_pictures_left()
 * @return string
 */
function ws_talk_pictures_left_told($left)
{
    return $left ? ' An answer shows at most ' . WS_TALK_PICTURES . ' pictures, so "' . implode('", "', $left) . '" is no longer shown under it; its file is kept. Say so in your answer, with its name.' : '';
}

/**
 * The pictures a request drew, as its work file keeps them.
 *
 * @param int $request_id
 * @return array[] file_id, name, width, height, texts, pending
 */
function ws_talk_pictures_of($request_id)
{
    $data = ws_talk_work_file((int) $request_id);

    return isset($data['pictures']) && is_array($data['pictures']) ? array_values($data['pictures']) : array();
}

/**
 * A picture's card under an answer: the picture, its name and size, and
 * the addresses of its buttons: "Edit in Artifact Canvas" and "Send to
 * channel" open the File Manager on the file (its own window, the
 * Workspace's send); "Draw again" is the talk's own. A file no longer
 * there gives none. Pure but for lang().
 *
 * @param array  $picture ws_talk_pictures_of() entry
 * @param string $name    the file's stored name now, '' when it is gone
 * @param string $base    the panel's address, ending in /
 * @param string $site    the site's path for files (PATH)
 * @return array|null file_id, name, url, width, height, size, pending, edit, send
 */
function ws_talk_picture_card($picture, $name, $base, $site)
{
    $file_id = (int) ($picture['file_id'] ?? 0);

    if (($file_id <= 0) || ((string) $name === '')) {
        return null;
    }

    $width = (int) ($picture['width'] ?? 0);
    $height = (int) ($picture['height'] ?? 0);

    return array(
        'file_id' => $file_id,
        'name'    => pg_row_own_name((string) $name, $file_id),
        // A picture still to be drawn has an address of its own: the browser
        // that kept its blank asks again once it is drawn.
        'url'     => $site . (function_exists('encode_url_path') ? encode_url_path((string) $name) : rawurlencode((string) $name)) . (!empty($picture['pending']) ? '?v=p' : ''),
        'width'   => $width,
        'height'  => $height,
        'size'    => lang(array('string' => '{var:1} × {var:2}, saved to Files', 'vars' => array($width, $height))),
        'pending' => !empty($picture['pending']),
        'edit'    => $base . 'view_folders.php?file=' . $file_id . '&canvas=1',
        'send'    => $base . 'view_folders.php?file=' . $file_id . '&send=1',
    );
}

/**
 * The cards of the pictures each request drew, by request: one query for
 * the files still there.
 *
 * @param int[] $request_ids
 * @return array request id => ws_talk_picture_card()[]
 */
function ws_talk_picture_cards($request_ids)
{
    $by = array();
    $ids = array();

    foreach (array_unique(array_map('intval', (array) $request_ids)) as $request_id) {
        if ($request_id > 0) {
            $by[$request_id] = ws_talk_pictures_of($request_id);

            foreach ($by[$request_id] as $picture) {
                $ids[] = (int) ($picture['file_id'] ?? 0);
            }
        }
    }

    $ids = array_values(array_filter(array_unique($ids)));
    $names = array();

    foreach ($ids ? (array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', $ids) . ")") : array() as $file) {
        $names[(int) $file['id']] = (string) $file['name'];
    }

    $out = array();
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    foreach ($by as $request_id => $pictures) {
        foreach ($pictures as $picture) {
            $card = ws_talk_picture_card($picture, $names[(int) ($picture['file_id'] ?? 0)] ?? '', $base, PATH);

            if ($card) {
                $out[$request_id][] = $card;
            }
        }
    }

    return $out;
}

/**
 * The talk's pictures among a record's picture names: name => the file's
 * row, for the names whose file is in a talk's folder of $person (their
 * own talk only). Every other name is left to the field's own check.
 *
 * @param string[] $names
 * @param int      $person the person whose talks count
 * @return array name => id, name, folder
 */
function ws_talk_picture_named($names, $person)
{
    $names = array_values(array_filter(array_map('strval', (array) $names), 'strlen'));

    if (empty($names) || ((int) $person <= 0)) {
        return array();
    }

    $folders = array_map('intval', (array) db_values("SELECT folder_id FROM ws_channels
        WHERE kind = 'assistant' AND created_by = '" . (int) $person . "' AND folder_id > 0"));

    if (empty($folders)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT id, name, folder FROM files WHERE folder IN (" . implode(',', $folders) . ")
        AND name IN ('" . implode("', '", array_map('e', $names)) . "')") as $file) {
        $out[(string) $file['name']] = $file;
    }

    return $out;
}

/**
 * The public folder a record's picture is copied into: the folder the
 * product screen's Pictures card uploads into when one is set
 * (config.product_upload_folder_id), else "Products" under the top folder,
 * found by name outside the Recycle Bin or made, as the Studio makes the
 * design's folder.
 *
 * @param array $user the applying person
 * @return array ok, error, folder, name
 */
function ws_talk_picture_folder($user)
{
    $fail = array('ok' => false, 'error' => lang('The folder for the pictures could not be made.'), 'folder' => 0, 'name' => '');
    $id = (function_exists('pg_schema_has') && pg_schema_has('config', 'product_upload_folder_id')) ? (int) db_value("SELECT product_upload_folder_id FROM config") : 0;
    $bin_ids = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', pg_recycle_bin_folder_ids()) : array();

    if (($id > 0) && (((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . $id . "'") === 0) || in_array($id, $bin_ids, true))) {
        $id = 0;
    }

    if ($id <= 0) {
        $id = pg_top_folder_named('Products', (int) $user['id']);

        if ($id <= 0) {
            return $fail;
        }
    }

    $name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $id . "'");

    if (!pg_folder_edit_access($id, (int) $user['id'], (int) $user['role'])) {
        return array('ok' => false, 'error' => lang(array('string' => 'You may not add files to the folder “{var:1}”, so the picture was not added.', 'vars' => pg_folder_shown_name($id))), 'folder' => $id, 'name' => $name);
    }

    return array('ok' => true, 'error' => '', 'folder' => $id, 'name' => $name);
}

/**
 * Where a copy of a talk's picture is remembered, so a second apply finds
 * it and makes none. Pure.
 *
 * @param int $file_id the talk's file
 * @return string
 */
function ws_talk_picture_copy_path($file_id)
{
    return PG_FUNCTIONS_DIR . '/data/assistant_talk/copy-' . (int) $file_id . '.json';
}

/**
 * The names a record's change should carry once the talk's pictures among
 * them are copied into a public folder: each such name swapped for its
 * copy's, every other name as it is. Copied with the applying person's
 * rights; nothing is copied when any copy is refused, and the change is
 * then not written. A copy made before is used again.
 *
 * @param array    $viewer ws_viewer() of the applying person
 * @param string[] $names  the field's names
 * @return array ok, error, names
 */
function ws_talk_picture_publish($viewer, $names)
{
    $names = array_values(array_map('strval', (array) $names));
    $found = ws_talk_picture_named($names, (int) $viewer['id']);

    if (empty($found)) {
        return array('ok' => true, 'error' => '', 'names' => $names);
    }

    $user = function_exists('pg_load_user_row') ? pg_load_user_row((int) $viewer['id']) : null;

    if (!is_array($user)) {
        return array('ok' => false, 'error' => lang('The picture could not be added.'), 'names' => $names);
    }

    $folder = ws_talk_picture_folder($user);

    if (!$folder['ok']) {
        return array('ok' => false, 'error' => $folder['error'], 'names' => $names);
    }

    $copies = array();

    foreach ($found as $name => $file) {
        $made = ws_talk_picture_copy($file, $folder['folder'], $user);

        if ($made === '') {
            return array('ok' => false, 'error' => lang('The picture could not be added.'), 'names' => $names);
        }

        $copies[$name] = $made;
    }

    return array('ok' => true, 'error' => '', 'names' => array_map(function ($name) use ($copies) {
        return $copies[$name] ?? $name;
    }, $names));
}

/**
 * A copy of a talk's file in a public folder: the one made before when it
 * is still there, else a new file with the same bytes and its canvas
 * document, so the Artifact Canvas opens the copy with its layers too.
 *
 * @param array $file   id, name, folder
 * @param int   $folder the public folder
 * @param array $user   the applying person
 * @return string the copy's name, '' when it could not be made
 */
function ws_talk_picture_copy($file, $folder, $user)
{
    $memo = ws_talk_picture_copy_path((int) $file['id']);
    $kept = is_file($memo) ? json_decode((string) @file_get_contents($memo), true) : null;

    if (is_array($kept) && ((int) ($kept['id'] ?? 0) > 0)) {
        $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $kept['id'] . "' AND folder = '" . (int) $folder . "'");

        if ($name !== '') {
            return $name;
        }
    }

    $made = ws_talk_picture_copied($file, $folder, $user);

    if (isset($made['error'])) {
        return '';
    }

    if (!is_dir(dirname($memo))) {
        @mkdir(dirname($memo), 0755, true);
    }

    @file_put_contents($memo, json_encode(array('id' => $made['id'])));
    log_activity(lang(array('string' => 'file ({var:1}) was copied from the assistant\'s talk', 'vars' => array($made['name']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return $made['name'];
}

/**
 * A new file of a folder with the bytes and the layers of a private picture:
 * a talk's, or one a flow's assistant made (assist_picture.php).
 *
 * @param array $file   id, name
 * @param int   $folder
 * @param array $user
 * @return array error, or id, name
 */
function ws_talk_picture_copied($file, $folder, $user, $ground = null)
{
    $refused = array('error' => lang('The picture could not be added.'));

    // Through the local copy: a file kept in object storage is fetched.
    $source = function_exists('pg_file_local_copy') ? pg_file_local_copy((int) $file['id']) : '';
    $bytes = (($source !== '') && is_file($source)) ? @file_get_contents($source) : false;

    pg_picture_load();

    if ($bytes === false) {
        return $refused;
    }

    $extension = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $added = pg_image_editor_canvas_file_add($bytes, (string) $file['name'], (int) $folder, ($extension === 'jpg') ? 'jpeg' : $extension, (int) $user['id']);

    if (!$added['ok']) {
        return $refused;
    }

    $id = (int) $added['id'];

    // The layers go with it: the copy opens in the Artifact Canvas as the
    // original does.
    $doc = pg_image_editor_canvas_open_doc((int) $file['id']);

    $beside = ($doc && $ground) ? (array) $ground($doc) : array();

    if ($doc) {
        pg_image_editor_canvas_keep($id, $doc, (int) $user['id'], 'agent', true);
    }

    return array('id' => $id, 'name' => (string) $added['name']) + ($beside ? array('beside' => $beside) : array());
}
