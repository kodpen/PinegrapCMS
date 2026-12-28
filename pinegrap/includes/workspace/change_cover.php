<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a canvas set as a post's picture in one step: an upload field
 * of a record takes "canvas:<message id>" where it takes a file's id
 * (change_picture.php). The proposal keeps the canvas alone; as the change
 * is applied the canvas is saved into Files as a PNG with its layers
 * (canvas_save.php), and the record is written with that file. A picture
 * drawn into a conversation without a message (draw_picture) is a canvas
 * too, named by its file: "file:<file id>".
 *
 * What the card and the assistant are told of a picture's own words: how
 * many texts are part of a drawing, which no translation reaches. Letters
 * inside a photo cannot be read here.
 *
 * Loaded with require_once where a change names a canvas or a post is
 * drafted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

/* ---------------------------------------------------------------------------
   Where it goes, and whether it may
   --------------------------------------------------------------------------- */

/**
 * The folder a record's cover is saved in: the first one whose files every
 * visitor opens and the person may add to, of the applications' folder,
 * where POST /files/drawings files a picture too, and the form's own.
 *
 * @param array $viewer
 * @param int   $page_id the form's page
 * @return int 0 for none
 */
function ws_change_cover_folder($viewer, $page_id)
{
    $tree = pg_folder_access_tree();
    $open = array_map('intval', pg_folder_public_ids($tree['rows'], $tree['bin']));

    foreach (array(pg_default_upload_folder('api_upload_folder_id'), db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'")) as $id) {
        if (in_array((int) $id, $open, true) && !pg_folder_binned((int) $id) && pg_folder_edit_access((int) $id, (int) $viewer['id'], (int) $viewer['role'])) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * The file a canvas is named by when no message carries it. Pure.
 *
 * @param int|string $canvas ws_cp_canvas()
 * @return int 0 for a message's canvas
 */
function ws_change_cover_file($canvas)
{
    return (is_string($canvas) && (strpos($canvas, 'file:') === 0)) ? (int) substr($canvas, 5) : 0;
}

/**
 * Whether a file is a picture with layers that lies in a conversation: one
 * an assistant drew there. Who may use it is not asked here
 * (ws_change_cover_refusal()).
 *
 * @param array $file files row: id, name, folder, attachment
 * @return bool
 */
function ws_change_cover_drawn($file)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
    $place = pg_files_places(array($file))[(int) $file['id']] ?? null;

    return $place && ($place['channel'] > 0) && is_object(ws_canvas_open_doc((int) $file['id']));
}

/**
 * The row of a picture drawn in a conversation, for a person who may open
 * it; null for any other file, the same for one they may not open.
 *
 * @param array $viewer
 * @param int   $file_id
 * @return array|null id, name, folder, attachment
 */
function ws_change_cover_drawn_for($viewer, $file_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');
    $file = ws_file_rows(array($file_id))[0] ?? null;

    return ($file && !pg_folder_binned((int) $file['folder']) && !empty(ws_files_opened($viewer, array($file))[(int) $file['id']]) && ws_change_cover_drawn($file)) ? $file : null;
}

/**
 * Why a canvas may not become a record's picture, '' when it may. One whose
 * picture is not drawn yet may be proposed: it is drawn when somebody looks
 * at it, and asked again as the change is applied.
 *
 * @param array      $viewer
 * @param int|string $canvas  ws_cp_canvas()
 * @param int        $page_id the form's page
 * @return string
 */
function ws_change_cover_refusal($viewer, $canvas, $page_id)
{
    $file_id = ws_change_cover_file($canvas);

    if ($file_id > 0) {
        // The sentence of any file a person may not use (ws_cp_file_refusal()).
        if (!ws_change_cover_drawn_for($viewer, $file_id)) {
            return lang(array('string' => '{var:1} is not a file you may use here: it must be on the site, not in the Recycle Bin, and not another record\'s upload.', 'vars' => (string) $file_id));
        }
    } else {
        $message = ws_canvas_save_message($viewer, (int) $canvas);

        if (!$message || !ws_canvas_open_doc((int) $message['file_id'])) {
            return lang('canvas is the id of a message that carries a canvas.');
        }
    }

    return (ws_change_cover_folder($viewer, $page_id) > 0) ? '' : lang('There is no folder open to visitors that you may add files to, so the canvas cannot be saved as a picture for this record.');
}

/* ---------------------------------------------------------------------------
   As the change is applied
   --------------------------------------------------------------------------- */

/**
 * The canvases of a change saved as files, before the change is written:
 * each upload field that named one holds the new file.
 *
 * @param array $viewer the person who applies it
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): record, fields, values
 * @return array error; or fields, values, said (one line naming the files),
 *               covers (id => name)
 */
function ws_change_covers_lay($viewer, $change, $laid)
{
    $fields = (array) $laid['fields'];
    $values = (array) $laid['values'];
    $page_id = (int) ($laid['record']['page_id'] ?? ws_change_form_id_of($change, $values));
    $folder = ws_change_cover_folder($viewer, $page_id);
    $made = array();

    foreach ((array) ($values['files'] ?? array()) as $name => $file) {
        $canvas = ws_cp_canvas((array) $file);

        if (!$canvas) {
            continue;
        }

        if (!isset($made[$canvas])) {
            $saved = ($folder > 0) ? ws_change_cover_save($viewer, $canvas, $folder) : array('error' => ws_change_cover_refusal($viewer, $canvas, $page_id));

            if (isset($saved['error'])) {
                ws_change_covers_forget(array_column($made, 'name', 'id'));

                return array('error' => $saved['error']);
            }

            $made[$canvas] = $saved;
        }

        $values['files'][$name] = array('id' => $made[$canvas]['id'], 'name' => $made[$canvas]['name'], 'new' => 1);
    }

    foreach ($fields as $at => $item) {
        if (($item['name'] ?? '') === 'files') {
            $fields[$at]['to'] = $values['files'];
        }
    }

    $covers = array_column($made, 'name', 'id');

    return array('fields' => $fields, 'values' => $values, 'covers' => $covers,
        'said' => lang(array('string' => 'The canvas was saved into Files: {var:1}', 'vars' => implode(', ', $covers))));
}

/**
 * One canvas as a PNG with its layers. A canvas nobody has looked at yet is
 * drawn by the server where it can.
 *
 * @param array      $viewer
 * @param int|string $message_id ws_cp_canvas()
 * @param int        $folder_id
 * @return array error; or id, name
 */
function ws_change_cover_save($viewer, $message_id, $folder_id)
{
    if (ws_change_cover_file($message_id) > 0) {
        return ws_change_cover_copy($viewer, ws_change_cover_file($message_id), $folder_id);
    }

    $values = array('canvas' => (int) $message_id, 'folder_id' => (int) $folder_id, 'format' => 'png');
    $message = ws_canvas_save_message($viewer, (int) $message_id);

    if ($message && !empty(ws_canvas_message_state((int) $message['file_id'])['pending'])) {
        ws_canvas_draw_now($message);
    }

    $refusal = ws_canvas_save_check($viewer, $values);
    $saved = ($refusal === '') ? ws_canvas_save_write($viewer, $values) : array('ok' => false, 'error' => $refusal);

    if (!$saved['ok']) {
        return array('error' => (string) $saved['error']);
    }

    return array('id' => (int) $saved['id'], 'name' => (string) db_value("SELECT name FROM files WHERE id = '" . (int) $saved['id'] . "'"));
}

/**
 * A picture drawn in a conversation, copied with its layers. One still left
 * to a browser is a blank: it is drawn here where the server can.
 *
 * @param array $viewer
 * @param int   $file_id
 * @param int   $folder_id
 * @return array error; or id, name
 */
function ws_change_cover_copy($viewer, $file_id, $folder_id)
{
    $file = ws_change_cover_drawn_for($viewer, $file_id);

    if (!$file) {
        return array('error' => lang('The picture could not be added.'));
    }

    if (!empty(ws_canvas_message_state($file_id)['pending'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
        $place = pg_files_places(array($file))[$file_id];

        if (!ws_canvas_draw_now(array('id' => 0, 'channel_id' => $place['channel'], 'file_id' => $file_id))) {
            return array('error' => lang('The picture is not drawn yet. Open it in the Artifact Canvas, then apply this again.'));
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_picture.php');
    $made = ws_talk_picture_copied($file, $folder_id, $viewer);

    if (!isset($made['error'])) {
        ws_change_log(lang(array('string' => 'File ({var:1}) was saved from a canvas in the Workspace.', 'vars' => $made['name'])));
    }

    return $made;
}

/**
 * The files of a change that was not written after all, taken away again.
 *
 * @param array $covers id => name
 */
function ws_change_covers_forget($covers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');

    foreach ((array) $covers as $id => $name) {
        pg_picture_drawing_forget((int) $id, (string) $name);
    }
}

/* ---------------------------------------------------------------------------
   The words inside a picture
   --------------------------------------------------------------------------- */

/**
 * How many texts stand inside a canvas's drawings, where no translation and
 * no person's edit reaches them. A text layer is none of them. Pure.
 *
 * @param mixed $doc decoded as arrays or objects
 * @return int
 */
function ws_change_cover_words_inside($doc)
{
    $doc = json_decode((string) json_encode($doc), true);
    $count = 0;

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        if ((($layer['type'] ?? '') !== 'svg') || !empty($layer['hidden']) || !is_string($layer['markup'] ?? null)) {
            continue;
        }

        preg_match_all('~<(?:\w+:)?text\b[^>]*>(.*?)</(?:\w+:)?text\s*>~is', $layer['markup'], $texts);

        foreach ($texts[1] as $text) {
            $count += preg_match('/[\p{L}\p{N}]/u', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) ? 1 : 0;
        }
    }

    return $count;
}

/**
 * The same of a file a change gives a record: its canvas, or the canvas a
 * picture of Files was drawn from.
 *
 * @param array $file id, canvas
 * @return int
 */
function ws_change_cover_words($file)
{
    $file_id = (int) ($file['id'] ?? 0);

    $canvas = ws_cp_canvas((array) $file);

    if ($canvas) {
        $message = is_int($canvas) ? ws_message($canvas) : array('file_id' => ws_change_cover_file($canvas));
        $file_id = $message ? (int) $message['file_id'] : 0;
    }

    $doc = ($file_id > 0) ? ws_canvas_open_doc($file_id) : null;

    return $doc ? ws_change_cover_words_inside($doc) : 0;
}

/* ---------------------------------------------------------------------------
   What the card and the assistant are told
   --------------------------------------------------------------------------- */

/**
 * A canvas on a card: its picture for a card of the place the canvas is in,
 * elsewhere no name, as the card may have other readers.
 *
 * @param int|string $message_id ws_cp_canvas()
 * @param int        $channel_id the card's
 * @return array name, url
 */
function ws_change_cover_shown($message_id, $channel_id)
{
    $message = ws_message((int) $message_id);

    // As a message of the conversation the picture lies in.
    if (ws_change_cover_file($message_id) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
        $file = ws_cp_file(ws_change_cover_file($message_id));
        $place = $file ? (pg_files_places(array($file))[(int) $file['id']] ?? null) : null;
        $message = $place ? array('channel_id' => $place['channel'], 'file_id' => (int) $file['id'], 'file_name' => $file['name']) : null;
    }

    if (!$message || !empty($message['deleted_at']) || ((int) $message['channel_id'] !== (int) $channel_id)) {
        return array('name' => lang('A canvas'), 'url' => '');
    }

    // The message keeps the name as it was given, the file its own. One that
    // is not drawn yet is a blank, which would read as its picture.
    $file = empty(ws_canvas_message_state((int) $message['file_id'])['pending']) ? ws_cp_file((int) $message['file_id']) : null;

    return array('name' => (string) $message['file_name'], 'url' => $file ? ws_cp_thumb((string) $file['name']) : '');
}

/**
 * A canvas in words, with the texts inside its drawing: read by whoever
 * proposed it, an application too, so it is not named.
 *
 * @param array $file canvas
 * @return string
 */
function ws_change_cover_said($file)
{
    $words = ws_change_cover_words($file);

    return lang('A canvas') . (($words > 0) ? '. ' . ws_change_cover_words_text($words) : '');
}

/**
 * What the press does with a canvas, and the texts inside a picture.
 *
 * @param array $file    id, canvas
 * @param int   $user_id who applies it
 * @param int   $page_id the form's page
 * @return array card rows
 */
function ws_change_cover_notes($file, $user_id, $page_id)
{
    $rows = array();
    $words = ws_change_cover_words($file);

    if (!empty($file['canvas'])) {
        $viewer = ws_change_viewer_for_id((int) $user_id);
        $folder = $viewer ? ws_change_cover_folder($viewer, $page_id) : 0;
        $rows[] = array('name' => 'canvas_saved', 'label' => lang('Saved in'), 'from' => '', 'to' => (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $folder . "'"), 'html' => '');

    }

    if ($words > 0) {
        $rows[] = array('name' => 'words_inside', 'label' => lang('Words in the picture'), 'from' => '', 'to' => ws_change_cover_words_text($words), 'html' => '');
    }

    return $rows;
}

/**
 * The person's sentence on texts inside a picture. Pure but for lang().
 *
 * @param int $words
 * @return string
 */
function ws_change_cover_words_text($words)
{
    return lang(array('string' => '{var:1} text{suffix:1} part of the drawing: not translated into the site\'s other languages. Ask the assistant to make them text layers.',
        'vars' => (int) $words, 'suffix' => ((int) $words === 1) ? ' is' : 's are'));
}

/**
 * What an assistant is told beside a proposal whose picture holds texts, ''
 * for any other.
 *
 * @param array[] $rows ws_changes_input() rows
 * @return string with a space before it
 */
function ws_change_cover_told($rows)
{
    foreach ((array) $rows as $row) {
        foreach ((array) ($row['fields'] ?? array()) as $item) {
            foreach ((($item['name'] ?? '') === 'files') ? (array) ($item['to'] ?? array()) : array() as $file) {
                $words = is_array($file) ? ws_change_cover_words($file) : 0;

                if ($words > 0) {
                    return ' ' . $words . ' text(s) of this picture are part of its drawing, so the site\'s other languages cannot translate them. '
                        . (is_int(ws_cp_canvas($file)) && ws_cp_canvas($file)
                            ? 'Unless the person wanted that, write the canvas anew now with edit_canvas, operation svg with layers words; the proposal follows the canvas. '
                            : '')
                        . 'Otherwise say it in your answer and offer to make them text layers.';
                }
            }
        }
    }

    return '';
}

/**
 * The upload field a post's cover goes in: the one whose role is cover, else
 * the last one; '' for a home with none. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @return string
 */
function ws_change_cover_field($fields)
{
    $name = '';
    $cover = false;

    foreach ((array) $fields as $field) {
        if (((string) $field['type'] === 'file upload') && !$cover) {
            $name = (string) $field['name'];
            $cover = ((string) ($field['role'] ?? '') === 'cover');
        }
    }

    return $name;
}

/**
 * The road to a cover, told with the homes before anything is drafted; ''
 * where no home has an upload field. Pure.
 *
 * @param array[] $homes ws_ai_posts_all_homes() homes, with kind and __fields
 * @return string
 */
function ws_change_cover_homes_told($homes)
{
    foreach ((array) $homes as $home) {
        if (($home['kind'] !== 'page') && (ws_change_cover_field($home['__fields'] ?? array()) !== '')) {
            return 'You can give a post a cover you draw, so never say that you cannot. Write the draft first, without it: its answer gives the call that sets the cover, drawn with draw_canvas or draw_picture. '
                . 'A picture drawn before the draft goes in the draft\'s picture field by its file id: it is then proposed for the draft, on a card the person presses.';
        }
    }

    return '';
}

/**
 * A draft's values without the pictures its form does not take: the form
 * takes a file uploaded for the field and no other, and a draft is not left
 * unwritten for its cover.
 *
 * @param array $asker
 * @param array $caller ws_ai_posts_caller()
 * @param array $home   ws_ai_posts_all_homes() home, a form
 * @param mixed $values name => value as draft_post was given them
 * @return array values; pictures (upload field => a file id or "canvas:12"),
 *               lost (the upload fields whose value is no picture of this
 *               site the person may open)
 */
function ws_change_cover_apart($asker, $caller, $home, $values)
{
    $out = array('values' => $values, 'pictures' => array(), 'lost' => array());

    if (!is_array($values) || (ws_change_cover_field($home['__fields']) === '')) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $kinds = array_column($home['__fields'], 'kind', 'name');
    $kept = array();

    foreach ((array) pg_submitted_form_fields((int) $home['home']) as $field) {
        $name = (string) $field['name'];
        $field['kind'] = (string) ($kinds[$name] ?? '');

        if (((string) $field['type'] !== 'file upload') || !isset($values[$name])) {
            continue;
        }

        $given = is_array($values[$name]) ? reset($values[$name]) : $values[$name];
        $given = is_scalar($given) ? trim((string) $given) : '';

        if (in_array($given, array('', '0'), true)) {
            unset($out['values'][$name]);
            continue;
        }

        $id = preg_match('/^[1-9][0-9]{0,9}$/D', $given) ? (int) $given : 0;

        // One upload answers one field (api_form_upload_files_check()).
        if (($id > 0) && !isset($kept[$id]) && (api_form_upload_file_refusal(api_form_upload_file($id), $field, $caller['owner'], 0) === '')) {
            $kept[$id] = true;
            continue;
        }

        unset($out['values'][$name]);
        $id = $id ?: ws_change_cover_by_name($asker, $given);
        $picture = ws_cp_canvas($given) ? $given : $id;

        if ($picture) {
            $out['pictures'][$name] = $picture;
        } else {
            $out['lost'][] = $name;
        }
    }

    return $out;
}

/**
 * The file a name or an address of this site leads to, where the person may
 * open it.
 *
 * @param array  $asker
 * @param string $given
 * @return int 0 for none, the same for one they may not open
 */
function ws_change_cover_by_name($asker, $given)
{
    $name = ws_cp_address_file_name(array('name' => 'og:image', 'content' => $given));
    $id = ($name !== '') ? (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1") : 0;

    if ($id <= 0) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

    return ws_file_ids_opened($asker, array($id)) ? $id : 0;
}

/**
 * Proposes the pictures a draft was given for its upload fields, as
 * propose_change would: one card, nothing set before it is pressed.
 *
 * @param array $row      the request
 * @param array $state    by reference
 * @param int   $id       the draft
 * @param array $pictures ws_change_cover_apart(): upload field => picture
 * @return array told (for the assistant), ok
 */
function ws_change_cover_propose($row, &$state, $id, $pictures)
{
    // The rules of the kind are for a call the assistant writes itself.
    $kinds = $state['change_kinds'] ?? null;
    unset($state['change_kinds']);

    $done = ws_ai_propose_change($row, $state, array('type' => 'form', 'action' => 'update', 'id' => (int) $id, 'fields' => array('files' => $pictures)));

    if ($kinds !== null) {
        $state['change_kinds'] = $kinds;
    }

    return !empty($done['ok'])
        ? array('ok' => true, 'told' => 'The draft was saved without the picture, and the picture is proposed for its field ' . implode(', ', array_keys($pictures)) . '. ' . $done['note'])
        : array('ok' => false, 'told' => 'The draft was saved without the picture you gave: ' . (string) ($done['error'] ?? $done['note'] ?? ''));
}

/**
 * How a post just drafted gets its cover, for an assistant: proposed here
 * where the draft was given a picture its form does not take, else the call
 * that proposes one.
 *
 * @param array   $row    the request
 * @param array   $state  by reference
 * @param array[] $fields api_form_fields_present()
 * @param array   $apart  ws_change_cover_apart()
 * @param int     $id     the draft
 * @return string '' for a home with no picture field or a draft that has one
 */
function ws_change_cover_drafted($row, &$state, $fields, $apart, $id)
{
    $told = $apart['lost'] ? 'The draft was saved without the picture you gave for ' . implode(', ', $apart['lost']) . ': it is no picture of this site the person may use. ' : '';

    if ($apart['pictures']) {
        $done = ws_change_cover_propose($row, $state, $id, $apart['pictures']);

        if ($done['ok']) {
            return $told . $done['told'];
        }

        $told .= $done['told'] . ' ';
    }

    // The newest picture this request drew that has a file.
    $drawn = $apart['pictures'] ? array() : array_filter(array_map('intval', array_column(ws_talk_pictures_of((int) ($row['id'] ?? 0)), 'file_id')));

    return $told . ws_change_cover_draft_told($fields, (array) $apart['values'], $id, $drawn ? end($drawn) : 0);
}

/**
 * The call that gives a draft its cover; '' for a home with no picture field
 * or a draft that has its picture. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @param array   $values as the draft was written
 * @param int     $id     the draft
 * @param int     $drawn  the file of a picture this request drew, 0 for none
 * @return string
 */
function ws_change_cover_draft_told($fields, $values, $id, $drawn = 0)
{
    $name = ws_change_cover_field($fields);

    if (($name === '') || !empty($values[$name])) {
        return '';
    }

    $call = 'propose_change with type form, id ' . (int) $id . ', field files and value {"' . $name . '": ';

    return 'The picture field "' . $name . '" is empty. '
        . (($drawn > 0) ? 'If the picture you drew (file ' . (int) $drawn . ') is its cover, call ' . $call . (int) $drawn . '} now. Else, where' : 'Where')
        . ' a cover is asked for or the site\'s rules want one, make it now, never answer that you cannot: draw it with draw_canvas, its words as texts (layers words, never one), so that each language of the site gets its own; '
        . 'then ' . $call . '"canvas:<the canvas\'s message_id>"}. That one card saves the picture and sets it.';
}
