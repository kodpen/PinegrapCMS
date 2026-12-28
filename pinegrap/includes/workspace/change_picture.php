<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures a change sets on what is stored already: a submitted form's
 * upload fields (kinds form and record_new, field files) and a page's own
 * share picture (kind page, field share_image).
 *
 * - An upload field takes the id of a file on the site, one the file window
 *   offers the person (pg_picker_where_for()): never a file in the Recycle
 *   Bin, a design file or another record's upload. It is written by
 *   pg_submitted_form_set_upload(), as Edit Submitted Form and the external
 *   API write it, so the upload it replaces is deleted where they delete it.
 *   "canvas:<message id>" in its place names a canvas, and the id of a
 *   picture with layers in a conversation (one draw_picture made) is kept as
 *   one: it becomes a file as the change is applied (change_cover.php).
 * - A page's share picture is the og:image of its own custom meta tags
 *   (page.page_meta_tags). It takes a picture's id and writes the address
 *   pages give a file (pg_og_image_from_file_row()). The tags that describe
 *   the old picture (og:image:alt, og:image:width...) leave with it; every
 *   other tag stays.
 *
 * A value asked for carries `new` (an upload) or `file` (a page). One without
 * it is a value the record held before, put back by an Undo: it is not chosen
 * again, it only has to be there still. While a flow's assistant's change is
 * checked the id may be one of its job's pictures, which becomes a file as
 * the change is applied (assist_picture.php).
 *
 * Nothing here opens a folder: the card says when visitors do not see the
 * file.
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
 * The field types this file reads, compares, checks and shows.
 *
 * @return string[]
 */
function ws_cp_types()
{
    return array('record_files', 'page_picture');
}

/**
 * A value asked for, as the change keeps it: per upload field array(id,
 * name, new), with canvas (ws_cp_canvas()) and no id for a canvas; for a
 * page array(tags, file, name). An id of 0, '' or null takes the file off.
 *
 * @param array $field a field of the catalogue
 * @param mixed $value
 * @return array|null null for a value of another kind
 */
function ws_cp_value($field, $value)
{
    if ($field[0] === 'page_picture') {
        $id = ws_cp_id(is_array($value) ? ($value['file'] ?? null) : $value);

        if ($id === null) {
            return null;
        }

        $file = (is_int($id) && ($id > 0)) ? ws_cp_file($id) : null;
        $image = $file ? pg_og_image_from_file_row($file) : null;

        return array(
            'tags' => $image ? array(array('name' => 'og:image', 'content' => (string) $image['url'])) : array(),
            'file' => $id,
            'name' => $file ? (string) $file['name'] : (ws_cp_job_picture($id) ? lang('A picture') : ''),
        );
    }

    if (!is_array($value) || empty($value) || (count($value) > (int) $field[1][0])) {
        return null;
    }

    $files = array();

    foreach ($value as $name => $given) {
        $name = trim((string) $name);
        $canvas = ws_cp_canvas($given);
        $id = $canvas ? 0 : ws_cp_id(is_array($given) ? ($given['id'] ?? null) : $given);

        if (($name === '') || is_numeric($name) || (mb_strlen($name) > 100) || ($id === null)) {
            return null;
        }

        $file = (is_int($id) && ($id > 0)) ? ws_cp_file($id) : null;

        // Drawn in a conversation: a private file, set as its canvas is.
        if ($file && ((int) $file['attachment'] !== 1)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');

            if (ws_change_cover_drawn($file)) {
                $canvas = 'file:' . (int) $file['id'];
                $id = 0;
                $file = null;
            }
        }

        $files[$name] = array('id' => $id, 'name' => $file ? (string) $file['name'] : (ws_cp_job_picture($id) ? lang('A picture') : ''), 'new' => 1) + ($canvas ? array('canvas' => $canvas) : array());
    }

    return $files;
}

/**
 * What a value of these fields must be, said for one of another kind.
 *
 * @param array  $field
 * @param string $label
 * @return string
 */
function ws_cp_value_refusal($field, $label)
{
    return ($field[0] === 'page_picture')
        ? lang(array('string' => '{var:1} takes the id of a picture already on the site, not an address or a name.', 'vars' => $label))
        : lang(array('string' => '{var:1} takes the name of each upload field with the id of a file already on the site, not an address or a name.', 'vars' => $label));
}

/**
 * Whether an id is a picture of the assistant's job whose change this is, one
 * that has no file yet. Pure.
 *
 * @param mixed $id
 * @return bool
 */
function ws_cp_job_picture($id)
{
    return is_string($id) && (preg_match('/^[mp][1-9][0-9]{0,3}$/D', $id) === 1);
}

/**
 * A file id as it is given: a whole number, or nothing for none; the id of
 * a job's picture while a change of that job is checked, and at no other
 * time.
 *
 * @param mixed $value
 * @return int|string|null null for anything else, a file name among it
 */
function ws_cp_id($value)
{
    if (ws_cp_job_picture($value) && function_exists('ws_assist_picture_known') && in_array($value, ws_assist_picture_known(), true)) {
        return $value;
    }

    if (($value === null) || ($value === '')) {
        return 0;
    }

    return (is_int($value) || is_string($value)) && preg_match('/^\s*[0-9]{1,10}\s*$/D', (string) $value) ? (int) $value : null;
}

/**
 * The canvas a value names, "canvas:12" or array(canvas): the message that
 * carries it, or "file:71" for one kept as a conversation's file alone; 0
 * for any other value. Pure.
 *
 * @param mixed $value
 * @return int|string
 */
function ws_cp_canvas($value)
{
    if (is_array($value)) {
        $value = is_scalar($value['canvas'] ?? null) ? 'canvas:' . $value['canvas'] : '';
    }

    if (!is_string($value) || !preg_match('/^\s*canvas:(file:)?([1-9][0-9]{0,9})\s*$/D', $value, $match)) {
        return 0;
    }

    return ($match[1] === '') ? (int) $match[2] : 'file:' . $match[2];
}

/**
 * A files row.
 *
 * @param int $id
 * @return array|null
 */
function ws_cp_file($id)
{
    $file = db_item("SELECT id, name, folder, attachment FROM files WHERE id = '" . (int) $id . "' LIMIT 1");

    return is_array($file) && !empty($file['id']) ? $file : null;
}

/**
 * The upload fields of a form with the file a record holds in each, by field
 * name, as the change is laid against it.
 *
 * @param int $record_id forms.id
 * @param int $page_id   the form's page
 * @return array field name => array(id, name)
 */
function ws_cp_record_files($record_id, $page_id)
{
    $files = array();

    foreach ((array) db_items("SELECT ff.name, fd.file_id, files.name AS file_name
        FROM form_fields ff
        LEFT JOIN form_data fd ON fd.form_field_id = ff.id AND fd.form_id = '" . (int) $record_id . "'
        LEFT JOIN files ON files.id = fd.file_id
        WHERE ff.page_id = '" . (int) $page_id . "' AND ff.type = 'file upload' AND ff.name <> ''
        ORDER BY ff.sort_order, ff.id, fd.id") as $row) {
        if (!isset($files[$row['name']])) {
            $files[$row['name']] = array('id' => (int) $row['file_id'], 'name' => (string) $row['file_name']);
        }
    }

    return $files;
}

/**
 * Whether a custom meta tag is the page's share picture or describes it.
 * Pure.
 *
 * @param string $name
 * @return bool
 */
function ws_cp_is_picture_tag($name)
{
    return (bool) preg_match('/^og:image(:|$)/i', trim((string) $name));
}

/**
 * A page's own share picture: the og:image rows of its meta tags. Pure.
 *
 * @param mixed $stored page.page_meta_tags
 * @return array tags
 */
function ws_cp_page_picture($stored)
{
    $tags = array();

    foreach (pg_meta_tags_normalize($stored) as $tag) {
        if (ws_cp_is_picture_tag($tag['name'])) {
            $tags[] = $tag;
        }
    }

    return array('tags' => $tags);
}

/**
 * The meta tags with the share picture replaced: the new rows stand where
 * the first old one stood, or last. Pure.
 *
 * @param mixed $stored page.page_meta_tags
 * @param array $tags   the picture's rows, none to take it off
 * @return array list of array(name, content)
 */
function ws_cp_page_tags($stored, $tags)
{
    $out = array();
    $placed = false;

    foreach (pg_meta_tags_normalize($stored) as $tag) {
        if (!ws_cp_is_picture_tag($tag['name'])) {
            $out[] = $tag;
        } elseif (!$placed) {
            $out = array_merge($out, array_values((array) $tags));
            $placed = true;
        }
    }

    return $placed ? $out : array_merge($out, array_values((array) $tags));
}

/**
 * What a change of these fields names: the upload fields whose file differs,
 * as they are and as they will be; a page's picture as it is when nothing
 * changes. Pure.
 *
 * @param array $field
 * @param mixed $from the record's value
 * @param mixed $to   the value asked for
 * @return array from, to
 */
function ws_cp_pair($field, $from, $to)
{
    if ($field[0] === 'page_picture') {
        // The picture itself is compared: the tags that describe the one that
        // stays are not taken off.
        $address = function ($value) {
            return array_values(array_column(array_filter((array) ($value['tags'] ?? array()), function ($tag) {
                return strtolower($tag['name']) === 'og:image';
            }), 'content'));
        };

        $same = empty($to['tags']) ? (empty($from['tags']) && empty($to['file'])) : ($address($from) === $address($to));

        return array('from' => $from, 'to' => $same ? $from : $to);
    }

    $pair = array('from' => array(), 'to' => array());

    foreach ((array) $to as $name => $file) {
        // A name the form does not have stays, for the check to refuse it.
        if (!isset($from[$name]) || !empty($file['canvas']) || ((string) (int) $from[$name]['id'] !== (string) $file['id'])) {
            $pair['from'][$name] = $from[$name] ?? array('id' => 0, 'name' => '');
            $pair['to'][$name] = $file;
        }
    }

    return $pair;
}

/**
 * The record's value now as the change was made against it: the same value
 * when the files it named are the same. Pure.
 *
 * @param array $field
 * @param mixed $now
 * @param mixed $was
 * @return mixed
 */
function ws_cp_now($field, $now, $was)
{
    if ($field[0] === 'page_picture') {
        return (($now['tags'] ?? array()) === ($was['tags'] ?? array())) ? $was : $now;
    }

    $named = array();
    $moved = false;

    foreach ((array) $was as $name => $file) {
        $named[$name] = $now[$name] ?? null;
        $moved = $moved || ((int) ($named[$name]['id'] ?? 0) !== (int) ($file['id'] ?? 0));
    }

    return $moved ? $named : $was;
}

/**
 * Why a person may not put a file on a record or a page, '' when they may:
 * the file window must offer it to them. One sentence for every reason, with
 * the number that was given and no name: it tells nobody of a file they may
 * not see.
 *
 * @param array  $viewer
 * @param int    $id
 * @param string $kind a kind of pg_picker_kinds()
 * @param array  $types file name endings, none for any
 * @return string
 */
function ws_cp_file_refusal($viewer, $id, $kind, $types = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $picker = pg_picker_kinds()[$kind];
    $picker['types'] = $types ? $types : $picker['types'];

    $file = db_item("SELECT id, name, size, folder, folder AS folder_id, attachment FROM files
        WHERE id = '" . (int) $id . "' AND design = '0' AND " . pg_picker_where_for($picker, $viewer) . " LIMIT 1");

    if (!is_array($file) || empty($file['id']) || pg_files_beyond_folder(array($file))) {
        return $types
            ? lang(array('string' => '{var:1} is not a picture you may use here: it must be a {var:2} file on the site, not in the Recycle Bin, and not another record\'s upload.', 'vars' => array((string) (int) $id, implode(', ', $types))))
            : lang(array('string' => '{var:1} is not a file you may use here: it must be on the site, not in the Recycle Bin, and not another record\'s upload.', 'vars' => (string) (int) $id));
    }

    // Its bytes may be in the object storage (pg_file_kept()).
    return (pg_file_kept($file['name']) && ((int) $file['size'] > 0)) ? '' : lang(array('string' => '{var:1} is empty, so it cannot be used.', 'vars' => (string) $file['name']));
}

/**
 * Whether a file an Undo puts back is there still: on the site, out of the
 * Recycle Bin, and an upload only while no other record took it.
 *
 * @param int $id
 * @param int $record_id forms.id, 0 for a page
 * @return bool
 */
function ws_cp_file_stands($id, $record_id = 0)
{
    $file = ws_cp_file($id);

    if (($file === null) || in_array((int) $file['folder'], array_map('intval', pg_recycle_bin_folder_ids()), true)) {
        return false;
    }

    return ((int) $file['attachment'] !== 1)
        || !db_value("SELECT id FROM form_data WHERE file_id = '" . (int) $id . "' AND form_id <> '" . (int) $record_id . "' LIMIT 1");
}

/**
 * The sentence of an Undo whose file is gone.
 *
 * @param string $name
 * @return string
 */
function ws_cp_gone_text($name)
{
    return lang(array('string' => 'The file {var:1} is no longer on the site, so it cannot be put back.', 'vars' => (string) $name));
}

/**
 * Why the files of a record's upload fields may not be set, '' when they
 * may: each named field is an upload field of the form, a picture field gets
 * a picture, a required one is not emptied, a file is one the person may use.
 *
 * @param array $viewer
 * @param int   $page_id  the form's page
 * @param array $files    field name => array(id, name[, new])
 * @param array|null $record the forms row, null for a new record
 * @return string
 */
function ws_cp_files_refusal($viewer, $page_id, $files, $record = null)
{
    if (empty($files)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $fields = array();

    foreach ((array) pg_submitted_form_fields($page_id) as $field) {
        if (($field['type'] === 'file upload') && ((string) $field['name'] !== '') && !isset($fields[$field['name']])) {
            $fields[$field['name']] = $field;
        }
    }

    $kinds = pg_coll_field_kinds($page_id);

    foreach ((array) $files as $name => $file) {
        $field = $fields[$name] ?? null;

        if ($field === null) {
            return $fields
                ? lang(array('string' => '{var:1} is no upload field of this form. Its upload fields are: {var:2}.', 'vars' => array((string) $name, implode(', ', array_keys($fields)))))
                : lang(array('string' => '{var:1} is no upload field of this form: it has none.', 'vars' => (string) $name));
        }

        // Always a picture; asked of again once it is a file.
        if (ws_cp_job_picture($file['id'] ?? null) && function_exists('ws_assist_picture_known') && in_array($file['id'], ws_assist_picture_known(), true)) {
            continue;
        }

        $id = (int) ($file['id'] ?? 0);
        $asked = !empty($file['new']);

        if (!empty($file['canvas'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
            $refusal = ws_change_cover_refusal($viewer, ws_cp_canvas($file), $page_id);

            if ($refusal !== '') {
                return $refusal;
            }

            continue;
        }

        if ($id <= 0) {
            // An Undo may empty the field of a record saved for later: it
            // was empty before.
            if (!empty($field['required']) && ($record !== null) && ($asked || !empty($record['complete']))) {
                return lang(array('string' => '{var:1} is required, so its file can be replaced but not taken off.', 'vars' => (string) $name));
            }

            continue;
        }

        if (!$asked) {
            if (!ws_cp_file_stands($id, (int) ($record['id'] ?? 0))) {
                return ws_cp_gone_text((string) ($file['name'] ?? ''));
            }

            continue;
        }

        $refusal = ws_cp_file_refusal($viewer, $id, 'file');

        if ($refusal !== '') {
            return $refusal;
        }

        if ((($kinds[(int) $field['id']]['kind'] ?? '') === 'image') && !pg_coll_image_name_ok((string) (ws_cp_file($id)['name'] ?? ''))) {
            return lang(array('string' => '{var:1} takes a picture (JPG, PNG, GIF or WebP); {var:2} is not one.', 'vars' => array((string) $name, (string) $file['name'])));
        }
    }

    return '';
}

/**
 * Why a page's share picture may not be set, '' when it may.
 *
 * @param array $viewer
 * @param array $record the page row
 * @param array $value  array(tags[, file, name])
 * @return string
 */
function ws_cp_page_refusal($viewer, $record, $value)
{
    if (!pg_meta_tags_ready()) {
        return lang('This site has no custom meta tags yet: update its database first.');
    }

    if (array_key_exists('file', (array) $value)) {
        if ((int) $value['file'] > 0) {
            $refusal = ws_cp_file_refusal($viewer, (int) $value['file'], 'image', pg_og_image_extensions());

            // Renamed since it was asked for: the address no longer leads
            // to it.
            if (($refusal === '') && ((string) (ws_cp_file((int) $value['file'])['name'] ?? '') !== (string) $value['name'])) {
                $refusal = ws_cp_gone_text((string) $value['name']);
            }

            if ($refusal !== '') {
                return $refusal;
            }
        }
    } else {
        foreach ((array) ($value['tags'] ?? array()) as $tag) {
            $name = ws_cp_address_file_name($tag);

            if (($name !== '') && !ws_cp_file_stands((int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1"))) {
                return ws_cp_gone_text($name);
            }
        }
    }

    $tags = ws_cp_page_tags($record['page_meta_tags'] ?? '', $value['tags'] ?? array());
    $limits = pg_meta_tags_limits();

    if ((count($tags) > $limits['tags']) || (strlen(pg_meta_tags_encode($tags)) > $limits['bytes'])) {
        return lang('This page has no room for one more meta tag. Remove one on the page\'s screen first.');
    }

    return '';
}

/**
 * The name of the site file an og:image row leads to, '' for an address of
 * another site, one below a folder, or a tag that is no address.
 *
 * @param array $tag name, content
 * @return string
 */
function ws_cp_address_file_name($tag)
{
    if (!in_array(strtolower((string) ($tag['name'] ?? '')), array('og:image', 'og:image:url', 'og:image:secure_url'), true)) {
        return '';
    }

    $address = preg_replace('/[?#].*$/s', '', pg_absolutize_site_url((string) $tag['content']));
    $base = '//' . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/');
    $address = preg_replace('#^https?:#i', '', $address);

    if (stripos($address, $base) !== 0) {
        return '';
    }

    $name = rawurldecode(substr($address, strlen($base)));

    return (strpos($name, '/') === false) ? $name : '';
}

/**
 * The columns of the page's UPDATE for its share picture, as SQL.
 *
 * @param array $record the page row
 * @param array $value  array(tags)
 * @return string[]
 */
function ws_cp_page_sql($record, $value)
{
    // Read again: the row was read before the press waited for its turn.
    $stored = (string) db_value("SELECT page_meta_tags FROM page WHERE page_id = '" . (int) $record['page_id'] . "'");

    return array("page_meta_tags = '" . e(pg_meta_tags_encode(ws_cp_page_tags($stored, $value['tags'] ?? array()))) . "'");
}

/**
 * Writes the files of a record's upload fields, with a line of the activity
 * log for an upload that is deleted. The revision is the caller's.
 *
 * @param array $record the forms row
 * @param array $files  field name => array(id)
 */
function ws_cp_form_write($record, $files)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $id = (int) $record['id'];
    $written = array();

    foreach ((array) pg_submitted_form_fields((int) $record['page_id']) as $field) {
        $name = (string) $field['name'];

        if (($field['type'] !== 'file upload') || !isset($files[$name]) || isset($written[$name])) {
            continue;
        }

        $written[$name] = true;
        $deleted = pg_submitted_form_set_upload($id, $field, (int) $files[$name]['id']);

        if ($deleted !== '') {
            ws_change_log(lang(array('string' => 'The file ({var:1}) was deleted in the Workspace: the submitted form ({var:2}) no longer holds it.', 'vars' => array($deleted, (string) $record['reference_code']))));
        }
    }
}

/**
 * The files a change gives, by the id of their upload field, as a check of
 * the form's required fields reads them.
 *
 * @param int   $page_id the form's page
 * @param array $files   field name => array(id)
 * @return array field id => file id, '' for a file taken off, canvas for a
 *               canvas that becomes one
 */
function ws_cp_form_given($page_id, $files)
{
    $given = array();
    $seen = array();

    foreach ((array) db_items("SELECT id, name FROM form_fields
        WHERE page_id = '" . (int) $page_id . "' AND type = 'file upload' AND name <> ''
        ORDER BY sort_order, id") as $field) {
        $name = (string) $field['name'];

        if (isset($files[$name]) && !isset($seen[$name])) {
            $id = $files[$name]['id'];
            $given[(string) $field['id']] = (((int) $id > 0) || ws_cp_job_picture($id)) ? (string) $id : (empty($files[$name]['canvas']) ? '' : 'canvas');
        }

        $seen[$name] = true;
    }

    return $given;
}

/**
 * Whether taking these files off a record deletes one of them for good: an
 * upload made for it that nothing else holds.
 *
 * @param int   $record_id forms.id
 * @param array $files     field name => array(id), as the record holds them
 * @return bool
 */
function ws_cp_deletes_upload($record_id, $files)
{
    $ids = array_filter(array_map('intval', array_column((array) $files, 'id')));

    return ($record_id > 0) && $ids && (bool) pg_record_files_owned($ids, "(form_id = '" . (int) $record_id . "')");
}

/**
 * The files as the shared writers of a new record take uploads
 * (pg_submitted_form_create()).
 *
 * @param array $fields the form's fields: id, name, type
 * @param array $files  field name => array(id, name)
 * @return array field id => array(name, file_id)
 */
function ws_cp_new_files($fields, $files)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $file = ($field['type'] === 'file upload') ? ($files[(string) $field['name']] ?? null) : null;

        if (is_array($file) && ((int) $file['id'] > 0)) {
            $out[(int) $field['id']] = array('name' => (string) $file['name'], 'file_id' => (int) $file['id']);
        }
    }

    return $out;
}

/**
 * The files of a value in words, by upload field or for the page.
 *
 * @param array $field
 * @param mixed $value
 * @return string
 */
function ws_cp_show($field, $value)
{
    if ($field[0] === 'page_picture') {
        return ws_cp_page_shown((array) $value)['name'];
    }

    $files = array();

    foreach ((array) $value as $name => $file) {
        $held = (((int) ($file['id'] ?? 0) > 0) || ws_cp_job_picture($file['id'] ?? null)) ? (((string) $file['name'] !== '') ? $file['name'] : '#' . (int) $file['id']) : '—';

        if (!empty($file['canvas'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
            $held = ws_change_cover_said($file);
        }

        $files[] = $name . ': ' . $held;
    }

    return $files ? implode(' · ', $files) : lang('(empty)');
}

/**
 * A page's share picture as the card shows it: its name and, for a picture
 * of this site, the address its thumbnail is read from.
 *
 * @param array $value array(tags[, file, name])
 * @return array name, url
 */
function ws_cp_page_shown($value)
{
    if (ws_cp_job_picture($value['file'] ?? null)) {
        return array('name' => (string) $value['name'], 'url' => ws_cp_thumb((string) $value['name']));
    }

    foreach ((array) ($value['tags'] ?? array()) as $tag) {
        $name = ws_cp_address_file_name($tag);

        if ($name !== '') {
            return array('name' => $name, 'url' => ws_cp_thumb($name));
        }

        // A picture of another site is named, never loaded in the panel.
        if (in_array(strtolower((string) $tag['name']), array('og:image', 'og:image:url', 'og:image:secure_url'), true)) {
            return array('name' => (string) $tag['content'], 'url' => '');
        }
    }

    return array('name' => lang('No picture of its own'), 'url' => '');
}

/**
 * The address of a site picture's thumbnail, '' for any other file.
 *
 * @param string $name
 * @return string
 */
function ws_cp_thumb($name)
{
    return preg_match('/\.(jpe?g|png|gif|webp|avif|svg)$/i', (string) $name) ? ws_file_thumb_url(PATH . encode_url_path((string) $name)) : '';
}

/**
 * The card rows of these fields, one per upload field under its label, with
 * the pictures side by side (key pictures: from and to, each array(name, url) or null);
 * while the change waits, what the press does to the old file and who does
 * not see the new one. Null for any other field.
 *
 * @param array  $row    ws_ai_changes
 * @param array  $field
 * @param array  $item   name, from, to
 * @param string $action
 * @return array|null
 */
function ws_cp_rows($row, $field, $item, $action)
{
    // The texts of a product's pictures stand beside them.
    if ($field[0] === 'image_alts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

        return ws_pt_rows($item, $action);
    }

    if (!in_array($field[0], ws_cp_types(), true)) {
        return null;
    }

    $waits = ((string) $row['status'] === 'pending') && ($action !== 'delete');
    $rows = array();

    if ($field[0] === 'page_picture') {
        $from = ($action === 'update') ? ws_cp_page_shown((array) ($item['from'] ?? array())) : null;
        $to = ws_cp_page_shown((array) ($item['to'] ?? array()));
        $rows[] = ws_cp_row((string) $item['name'], $field[2], $from, $to);

        return $waits ? array_merge($rows, ws_cp_page_notes((array) ($item['from'] ?? array()), (array) ($item['to'] ?? array()))) : $rows;
    }

    $named = (array) (($action === 'delete') ? ($item['from'] ?? array()) : ($item['to'] ?? array()));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $asked = ws_change_form_known(ws_change_form_id_of($row, array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name')))['fields'];

    foreach ($named as $name => $file) {
        $old = ws_cp_file_shown(($action === 'create') ? null : ($item['from'][$name] ?? null));
        $new = ($action === 'delete') ? null : ws_cp_file_shown($file);
        // A canvas that becomes the file, or a file drawn from one.
        $cover = ($action !== 'delete') && (!empty($file['canvas']) || ($waits && ((int) ($file['id'] ?? 0) > 0)));

        if ($cover) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
            $new = !empty($file['canvas']) ? ws_change_cover_shown(ws_cp_canvas($file), (int) ($row['channel_id'] ?? 0)) : $new;
        }

        // A deleted record's empty field has nothing to tell.
        if (($action === 'delete') && ($old === null)) {
            continue;
        }

        $rows[] = ws_cp_row((string) $item['name'], ws_change_answer_label($asked[$name]['label'] ?? '', $name), $old, ($action === 'delete') ? null : ($new ?? array('name' => lang('No file'), 'url' => '')));

        if ($waits) {
            $rows = array_merge($rows, ws_cp_file_notes((int) $row['record_id'], (array) ($item['from'][$name] ?? array()), (array) $file),
                $cover ? ws_change_cover_notes((array) $file, (int) ($row['requested_by'] ?? 0), ws_cp_form_page($row)) : array());
        }
    }

    return $rows;
}

/**
 * The form's page a waiting change of a record or of a new one is about.
 *
 * @param array $row ws_ai_changes
 * @return int
 */
function ws_cp_form_page($row)
{
    if ((int) ($row['record_id'] ?? 0) > 0) {
        return (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $row['record_id'] . "'");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

    return ws_change_form_id_of($row, array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name'));
}

/**
 * One file of a value as the card shows it.
 *
 * @param array|null $file id, name
 * @return array|null name, url; null for none
 */
function ws_cp_file_shown($file)
{
    if (!is_array($file) || (((int) ($file['id'] ?? 0) <= 0) && !ws_cp_job_picture($file['id'] ?? null))) {
        return null;
    }

    $name = (string) ($file['name'] ?? '');

    return array('name' => ($name !== '') ? $name : '#' . (int) $file['id'], 'url' => ws_cp_thumb($name));
}

/**
 * A card row that shows its two files. Pure.
 *
 * @param string     $name
 * @param string     $label
 * @param array|null $from name, url
 * @param array|null $to
 * @return array
 */
function ws_cp_row($name, $label, $from, $to)
{
    return array(
        'name'     => $name,
        'label'    => $label,
        'from'     => (string) ($from['name'] ?? ''),
        'to'       => (string) ($to['name'] ?? ''),
        'html'     => '',
        'pictures' => array('from' => $from, 'to' => $to),
    );
}

/**
 * What a card's rows say the press does beside setting a file, for a place
 * that shows the pictures without those rows (assist_card.php). Pure.
 *
 * @param array|null $entry ws_changes_map()'s entry
 * @return string[]
 */
function ws_cp_told($entry)
{
    $told = array();

    foreach ((array) ($entry['fields'] ?? array()) as $field) {
        if (in_array($field['name'] ?? '', array('old_file', 'old_tags', 'share_after', 'file_closed'), true)) {
            $told[] = (string) $field['to'];
        }
    }

    return $told;
}

/**
 * What the press does beside setting an upload field's file: the upload it
 * replaces is deleted or stays, and visitors who do not see the new one.
 *
 * @param int   $record_id forms.id, 0 for a new record
 * @param array $from      id, name
 * @param array $to        id, name
 * @return array card rows
 */
function ws_cp_file_notes($record_id, $from, $to)
{
    $rows = array();
    $old = (int) ($from['id'] ?? 0);

    if (($record_id > 0) && ($old > 0)) {
        $goes = ws_cp_deletes_upload($record_id, array($from));
        $rows[] = array('name' => 'old_file', 'label' => lang('Old file'), 'from' => '', 'to' => $goes
            ? lang(array('string' => '{var:1} was uploaded for this record: it is deleted, and cannot be put back.', 'vars' => (string) $from['name']))
            : lang(array('string' => '{var:1} stays on the site.', 'vars' => (string) $from['name'])), 'html' => '');
    }

    return array_merge($rows, ws_cp_closed_rows((int) ($to['id'] ?? 0)));
}

/**
 * What the press does beside setting a page's share picture: the tags that
 * described the old one leave with it, and who does not see the new one.
 *
 * @param array $from tags
 * @param array $to   tags, file
 * @return array card rows
 */
function ws_cp_page_notes($from, $to)
{
    $left = array();
    $kept = array_column((array) ($to['tags'] ?? array()), 'name');

    foreach ((array) ($from['tags'] ?? array()) as $tag) {
        if ((strtolower($tag['name']) !== 'og:image') && !in_array($tag['name'], $kept, true)) {
            $left[] = $tag['name'];
        }
    }

    $rows = $left ? array(array('name' => 'old_tags', 'label' => lang('Meta Tags'), 'from' => '', 'to' => lang(array(
        'string' => 'The tags that describe the old picture are removed: {var:1}.', 'vars' => implode(', ', array_unique($left)))), 'html' => '')) : array();

    if (empty($to['tags']) && !ws_cp_job_picture($to['file'] ?? null)) {
        $rows[] = array('name' => 'share_after', 'label' => lang('When shared'), 'from' => '', 'to' => lang('The page is shared with its design\'s picture or its share card.'), 'html' => '');
    }

    return array_merge($rows, ws_cp_closed_rows((int) ($to['file'] ?? 0)));
}

/**
 * The card row of a file visitors may not open; none for an open one.
 *
 * @param int $file_id
 * @return array card rows
 */
function ws_cp_closed_rows($file_id)
{
    if (($file_id <= 0) || pg_file_open_to_everyone($file_id)) {
        return array();
    }

    return array(array('name' => 'file_closed', 'label' => lang('Visitors'), 'from' => '',
        'to' => lang('This file is in a folder that is closed to visitors: they will not see it. The folder stays closed.'), 'html' => ''));
}
