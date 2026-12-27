<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a canvas set as a post's picture in one step: an upload field
 * of a record takes "canvas:<message id>" where it takes a file's id
 * (change_picture.php). The proposal keeps the canvas alone; as the change
 * is applied the canvas is saved into Files as a PNG with its layers
 * (canvas_save.php), and the record is written with that file.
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

/* ---------------------------------------------------------------------------
   Where it goes, and whether it may
   --------------------------------------------------------------------------- */

/**
 * The folder a cover is saved in, of those the person may edit: the first
 * one visitors may open, else the first. Pure.
 *
 * @param int[]    $folders  in the order they are wanted
 * @param callable $editable folder id => bool
 * @param callable $open     folder id => bool
 * @return int 0 for none
 */
function ws_change_cover_folder_pick($folders, $editable, $open)
{
    $may = array_values(array_filter(array_map('intval', (array) $folders), function ($id) use ($editable) {
        return ($id > 0) && $editable($id);
    }));

    foreach ($may as $id) {
        if ($open($id)) {
            return $id;
        }
    }

    return $may ? $may[0] : 0;
}

/**
 * Whether visitors may open a folder's files.
 *
 * @param int $folder_id
 * @return bool
 */
function ws_change_cover_folder_open($folder_id)
{
    $tree = pg_folder_access_tree();

    return in_array((int) $folder_id, array_map('intval', pg_folder_public_ids($tree['rows'], $tree['bin'])), true);
}

/**
 * The folder a record's cover is saved in: the applications' folder, where
 * POST /files/drawings files a picture too, else the form's own.
 *
 * @param array $viewer
 * @param int   $page_id the form's page
 * @return int 0 when the person may add files to neither
 */
function ws_change_cover_folder($viewer, $page_id)
{
    return ws_change_cover_folder_pick(
        array(pg_default_upload_folder('api_upload_folder_id'), db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'")),
        function ($id) use ($viewer) {
            return !pg_folder_binned($id) && pg_folder_edit_access($id, (int) $viewer['id'], (int) $viewer['role']);
        },
        'ws_change_cover_folder_open'
    );
}

/**
 * Why a canvas may not become a record's picture, '' when it may. One whose
 * picture is not drawn yet may be proposed: it is drawn when somebody looks
 * at it, and asked again as the change is applied.
 *
 * @param array $viewer
 * @param int   $message_id
 * @param int   $page_id the form's page
 * @return string
 */
function ws_change_cover_refusal($viewer, $message_id, $page_id)
{
    $message = ws_canvas_save_message($viewer, (int) $message_id);

    if (!$message || !ws_canvas_open_doc((int) $message['file_id'])) {
        return lang('canvas is the id of a message that carries a canvas.');
    }

    return (ws_change_cover_folder($viewer, $page_id) > 0) ? '' : lang('You may not add files to the folder a new picture goes into, so the canvas cannot be saved as one.');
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
    $page_id = (int) ($laid['record']['page_id'] ?? ($values['form_id'] ?? 0));
    $folder = ws_change_cover_folder($viewer, $page_id);
    $made = array();

    foreach ((array) ($values['files'] ?? array()) as $name => $file) {
        $canvas = (int) ($file['canvas'] ?? 0);

        if ($canvas <= 0) {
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
 * @param array $viewer
 * @param int   $message_id
 * @param int   $folder_id
 * @return array error; or id, name
 */
function ws_change_cover_save($viewer, $message_id, $folder_id)
{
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

    if ((int) ($file['canvas'] ?? 0) > 0) {
        $message = ws_message((int) $file['canvas']);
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
 * @param int $message_id
 * @param int $channel_id the card's
 * @return array name, url
 */
function ws_change_cover_shown($message_id, $channel_id)
{
    $message = ws_message((int) $message_id);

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

    if ((int) ($file['canvas'] ?? 0) > 0) {
        $viewer = ws_change_viewer_for_id((int) $user_id);
        $folder = $viewer ? ws_change_cover_folder($viewer, $page_id) : 0;
        $rows[] = array('name' => 'canvas_saved', 'label' => lang('Saved in'), 'from' => '', 'to' => (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $folder . "'"), 'html' => '');

        if (($folder > 0) && !ws_change_cover_folder_open($folder)) {
            $rows[] = ws_cp_closed_row();
        }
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
                        . (((int) ($file['canvas'] ?? 0) > 0)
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
 * How a post just drafted gets its cover, for an assistant; '' for a home
 * with no picture field or a draft that has its picture. Pure.
 *
 * @param array[] $fields api_form_fields_present()
 * @param array   $values as draft_post was given them
 * @param int     $id     the draft
 * @return string
 */
function ws_change_cover_draft_told($fields, $values, $id)
{
    $name = '';

    foreach ((array) $fields as $field) {
        if (((string) $field['type'] === 'file upload') && (($name === '') || ((string) ($field['role'] ?? '') === 'cover'))) {
            $name = (string) $field['name'];
        }
    }

    if (($name === '') || !empty($values[$name])) {
        return '';
    }

    return 'The picture field "' . $name . '" is empty. Where a cover is asked for or the site\'s rules want one: draw it with draw_canvas, its words as texts (layers words, never one), so that each language of the site gets its own; '
        . 'then propose_change with type form, id ' . (int) $id . ', field files and value {"' . $name . '": "canvas:<the canvas\'s message_id>"}. That one card saves the picture and sets it.';
}
