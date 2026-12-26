<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture in a proposal of a "Complete with an assistant" flow
 * box: what the job made (m1, assist_making.php) or a free photo it chose,
 * put into a picture field of a record.
 *
 * The proposal keeps the job's own short id alone: m1 for a made thing, p1
 * for a chosen photo, whose source, credit and alternative text the job's
 * config keeps (photos). An id is looked up in that one job and nowhere
 * else, and never read as a file name or an address. As the change is
 * applied (ws_change_apply()) each id becomes a file, with the right of who
 * the flow runs for: a made file is copied into a public folder, a photo is
 * fetched from its source then and not before. The change then names those
 * files, so its Undo compares and puts back what a text field's does. What
 * cannot be put leaves the proposal pending, its reason on the card.
 *
 * Only a job sets these fields: ws_change_types() lists those no other
 * change takes under `job`. How a card shows them: assist_picture_card.php.
 * Loaded where a job proposes, or a change of one is checked or applied.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How long one press goes on fetching photos, in seconds. */
define('WS_ASSIST_PICTURE_SECONDS', 60);

/** The kinds of file a job may put another picture into, by extension. */
define('WS_ASSIST_PICTURE_TYPES', 'jpg,jpeg,jpe,png,webp');

/* ---------------------------------------------------------------------------
   What a field takes
   --------------------------------------------------------------------------- */

/**
 * How a field takes pictures: many (a product's pictures, the main one
 * first), places (a new page's pictures by their place on the template), one
 * (the picture a file holds), '' for a field that takes none. Pure.
 *
 * @param array|null $field ws_change_field()
 * @return string
 */
function ws_assist_picture_shape($field)
{
    $shapes = array('images' => 'many', 'page_pictures' => 'places', 'file_picture' => 'one');

    return $shapes[(string) ($field[0] ?? '')] ?? '';
}

/**
 * Whether a value is written as one of a job's picture ids. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function ws_assist_picture_is($value)
{
    return is_string($value) && (preg_match('/^[mp][1-9][0-9]{0,3}$/D', $value) === 1);
}

/**
 * The picture ids of a stored value, each once, in order. Pure.
 *
 * @param mixed $value
 * @return string[]
 */
function ws_assist_picture_ids($value)
{
    return array_values(array_unique(array_filter(is_array($value) ? array_values($value) : array($value), 'ws_assist_picture_is')));
}

/**
 * What an assistant gave a picture field, as a list of its parts by key: an
 * id, a file's name or a photo's {source, id}. Pure.
 *
 * @param mixed  $value a text (JSON among them), a list or an object
 * @param string $shape ws_assist_picture_shape()
 * @return array|null null for a value of another kind
 */
function ws_assist_picture_parts($value, $shape)
{
    if (is_string($value)) {
        $text = trim($value);
        $read = (($text !== '') && in_array($text[0], array('[', '{'), true)) ? json_decode($text, true) : null;
        $value = is_array($read) ? $read : (($shape === 'many') ? preg_split('/\s*[\r\n,]\s*/', $text, -1, PREG_SPLIT_NO_EMPTY) : $text);
    }

    // One photo, given without a list round it.
    $photo = is_array($value) && array_key_exists('source', $value) && array_key_exists('id', $value);

    if ($shape === 'places') {
        return (is_array($value) && !$photo && $value && (array_values($value) !== $value)) ? $value : null;
    }

    $parts = ($photo || !is_array($value)) ? array($value) : array_values($value);

    return (($shape === 'one') && (count($parts) !== 1)) ? null : $parts;
}

/* ---------------------------------------------------------------------------
   The job's pictures
   --------------------------------------------------------------------------- */

/**
 * The things of a job by their picture id: what it made and the photos it
 * chose. Pure.
 *
 * @param array $config the job's config, decoded
 * @return array id => entry
 */
function ws_assist_picture_list($config)
{
    $out = array();

    foreach (ws_assist_made_done($config) as $one) {
        $out[(string) $one['id']] = $one;
    }

    foreach ((array) (is_array($config) ? ($config['photos'] ?? array()) : array()) as $one) {
        if (is_array($one) && ws_assist_picture_is($one['id'] ?? null)) {
            $out[(string) $one['id']] = $one;
        }
    }

    return $out;
}

/**
 * The config of a job as it stands now.
 *
 * @param int $job_id
 * @return array
 */
function ws_assist_picture_config($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);

    return is_array($config) ? $config : array();
}

/**
 * The job whose change is being checked, 0 for none. Set round one check and
 * taken back after it (ws_assist_picture_within()), so that no other change
 * of the same run of PHP is read with its pictures.
 *
 * @param int|null $job_id
 * @return int
 */
function ws_assist_picture_job($job_id = null)
{
    static $at = 0;

    if ($job_id !== null) {
        $at = (int) $job_id;
    }

    return $at;
}

/**
 * The picture ids the change being checked may name: those of its own job.
 *
 * @return string[]
 */
function ws_assist_picture_known()
{
    $job_id = ws_assist_picture_job();

    return ($job_id > 0) ? array_map('strval', array_keys(ws_assist_picture_list(ws_assist_picture_config($job_id)))) : array();
}

/**
 * Calls $check while the pictures of a job may be named.
 *
 * @param int      $job_id
 * @param callable $check
 * @return mixed what $check returns
 */
function ws_assist_picture_within($job_id, $check)
{
    $before = ws_assist_picture_job();
    ws_assist_picture_job((int) $job_id);

    try {
        return call_user_func($check);
    } finally {
        ws_assist_picture_job($before);
    }
}

/* ---------------------------------------------------------------------------
   Proposing
   --------------------------------------------------------------------------- */

/** What the tools that make and find pictures say of putting one on a record. */
function ws_assist_picture_words()
{
    return ' To put a picture on a record, propose it as the value of its picture field: the id of one made in this job ("m1"), or a photo as {"source": "openverse", "id": "its id from find_photos"}. '
        . 'images of a product or a product group takes a JSON list, the main picture first, with the file names it keeps; field picture of a file (type file) puts the picture in that file\'s place, its address stays; '
        . 'propose_page takes pictures. Until the change is applied nothing is fetched or public. Never write an id into any other field.';
}

/** The one answer to an id that is not of this job, whatever it is. */
function ws_assist_picture_missing()
{
    return 'There is no such picture in this job. Give the id of one it made (m1), or a photo as {"source", "id"} from find_photos. Nothing was proposed.';
}

/**
 * The arguments of propose_change with the pictures of a picture field as
 * the job's ids: a made thing by its id, its name or its address, a photo
 * read once from its source for its title and credit. Asked after the gate
 * of the field's own area.
 *
 * @param array $row   the request
 * @param array $state by reference: photos
 * @param array $job
 * @param array $args  type, field, value, ...
 * @return array the arguments, or error
 */
function ws_assist_picture_args($row, &$state, $job, $args)
{
    $type = strtolower(trim((string) ($args['type'] ?? '')));
    $name = strtolower(trim((string) ($args['field'] ?? '')));
    $name = (strpos($name, '.') !== false) ? substr($name, strrpos($name, '.') + 1) : $name;
    $kind = ws_change_types()[$type] ?? null;
    $field = $kind ? ws_change_field($kind, $name) : null;
    $shape = ws_assist_picture_shape($field);
    $value = $args['value'] ?? '';

    // An id written into a text would be put there as the letters it is.
    $alone = ($field && is_string($value)) ? trim($value) : '';

    if (!$field || (($shape === '') && !ws_assist_picture_is($alone))) {
        return $args;
    }

    $config = ws_assist_picture_config((int) $job['id']);
    $list = ws_assist_picture_list($config);

    if ($shape === '') {
        return isset($list[$alone]) ? array('error' => $name . ' takes no picture, so ' . $alone . ' was not put there. Nothing was proposed.') : $args;
    }

    $parts = ws_assist_picture_parts($value, $shape);

    if ($parts === null) {
        return array('error' => $name . ': ' . (($shape === 'places') ? 'give an object of picture place => picture, with the keys propose_page gave.' : 'give one picture: the id of one made in this job (m1), or a photo as {"source", "id"}.') . ' Nothing was proposed.');
    }

    $most = ($shape === 'many') ? (int) $field[1][0] : (int) $field[1];

    if (($shape !== 'one') && (count($parts) > $most)) {
        return array('error' => $name . ': at most ' . $most . ' pictures, and this gives ' . count($parts) . '. Leave some out. Nothing was proposed.');
    }

    $actor = ws_ai_viewer((int) $job['actor_id']);
    $made = array();

    foreach (ws_assist_made_done($config) as $one) {
        if ($actor && !pg_file_refused((int) $one['file_id'], $actor)) {
            $made[(string) $one['id']] = (string) ($one['name'] ?? '');
        }
    }

    $out = array();

    foreach ($parts as $key => $part) {
        $part = (is_array($part) && isset($part['made'])) ? $part['made'] : $part;

        if (is_array($part)) {
            $chosen = ws_assist_picture_choose($row, $state, $job, $part);

            if (isset($chosen['error'])) {
                return $chosen;
            }

            $out[$key] = $chosen['id'];
            continue;
        }

        $part = is_scalar($part) ? trim((string) $part) : '';

        if (ws_assist_picture_is($part)) {
            // The same words for an id of another job and for one of none.
            if (!isset($list[$part]) || (($part[0] === 'm') && !isset($made[$part]))) {
                return array('error' => ws_assist_picture_missing());
            }

            $out[$key] = $part;
            continue;
        }

        // A made file by the name or the address the job was told.
        $own = ($part !== '') ? array_search(rawurldecode(basename((string) parse_url($part, PHP_URL_PATH))), $made, true) : false;

        if ($own !== false) {
            $out[$key] = (string) $own;
        } elseif ($shape === 'many') {
            // A file already on the site, as the field takes it.
            $out[$key] = $part;
        } else {
            return array('error' => ws_assist_picture_missing());
        }
    }

    $args['value'] = ($shape === 'one') ? (string) reset($out) : (($shape === 'many') ? array_values(array_unique($out)) : $out);

    return $args;
}

/**
 * A photo an assistant names by its source and id, kept in the job's list:
 * read from its source for its title and credit, not fetched. One chosen
 * before in this job keeps its id and is not read again.
 *
 * @param array $row
 * @param array $state by reference: photos
 * @param array $job
 * @param array $photo source, id
 * @return array error, or id (p1)
 */
function ws_assist_picture_choose($row, &$state, $job, $photo)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');
    $source = is_string($photo['source'] ?? null) ? $photo['source'] : '';
    $own = is_string($photo['id'] ?? null) ? trim($photo['id']) : '';
    $end = ' Nothing was proposed.';

    if ($source === 'unsplash') {
        return array('error' => 'A photo of unsplash is shown only with its credit beside it, which a record has no place for; use one of openverse.' . $end);
    }

    if (($source === '') || (ws_canvas_ai_photo_fault(array('source' => $source, 'id' => $own)) !== '')) {
        return array('error' => ws_assist_picture_missing());
    }

    foreach (ws_assist_picture_list(ws_assist_picture_config((int) $job['id'])) as $id => $one) {
        if (($id[0] === 'p') && ((string) $one['source'] === $source) && ((string) $one['photo'] === $own)) {
            return array('id' => $id);
        }
    }

    $room = ws_canvas_ai_photo_room(ws_canvas_ai_photo_had($row, $state), 1);

    if ($room !== '') {
        return array('error' => str_replace(' Nothing was changed.', $end, $room));
    }

    if (!ws_canvas_ai_photo_load()) {
        return array('error' => 'Free photos cannot be read here.' . $end);
    }

    $found = ws_canvas_photo_find($source, $own, '');

    if ($found['error'] !== '') {
        return array('error' => (($found['error'] === 'missing') ? ws_assist_picture_missing() : 'The photo source did not answer; try again later.' . $end));
    }

    $record = $found['record'];

    if (!empty($record['creditRequired'])) {
        return array('error' => 'This photo is shown only with its credit beside it, which a record has no place for; choose another one.' . $end);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $title = trim((string) $record['title']);
    $alt = pg_site_photos_alt($title, '');
    $one = array('source' => $source, 'photo' => $own, 'title' => mb_substr($title, 0, 200), 'alt' => $alt, 'credit' => ws_canvas_photo_layer_credit($source, $record),
        'thumb' => (string) $record['thumb'], 'width' => (int) $record['width'], 'height' => (int) $record['height']);
    $id = '';
    $kept = ws_assist_config_change((int) $job['id'], function ($config) use ($one, &$id) {
        $photos = array_values((array) ($config['photos'] ?? array()));
        $number = 0;

        foreach ($photos as $had) {
            $number = max($number, (int) substr((string) $had['id'], 1));
        }

        $id = 'p' . ($number + 1);
        $photos[] = array('id' => $id) + $one;
        $config['photos'] = $photos;

        return $config;
    });

    if (!$kept) {
        return array('error' => 'The job is busy. Call propose_change again.');
    }

    ws_canvas_ai_photo_added($row, $state, 1);

    return array('id' => $id);
}

/* ---------------------------------------------------------------------------
   Checking a value
   --------------------------------------------------------------------------- */

/**
 * A value of a file's picture or of a new page's pictures in the shape the
 * change keeps: the id of one of the job's pictures (for a page, by place).
 * null for anything else, so that no change but a job's holds one.
 *
 * @param array $field
 * @param mixed $value
 * @return mixed
 */
function ws_assist_picture_value($field, $value)
{
    $known = ws_assist_picture_known();

    if ($field[0] === 'file_picture') {
        return (ws_assist_picture_is($value) && in_array($value, $known, true)) ? $value : null;
    }

    if (!is_array($value) || !$value || (count($value) > (int) $field[1])) {
        return null;
    }

    foreach ($value as $place => $id) {
        if (!is_string($place) || !ws_assist_picture_is($id) || !in_array($id, $known, true)) {
            return null;
        }
    }

    return $value;
}

/**
 * What a file holds now, as the change of its picture compares it.
 *
 * @param int $file_id
 * @return string the bytes' SHA-1, '' when they cannot be read
 */
function ws_assist_picture_sum($file_id)
{
    $path = ((int) $file_id > 0) ? pg_file_local_copy((int) $file_id) : '';

    return (($path !== '') && is_file($path)) ? (string) sha1_file($path) : '';
}

/**
 * The file whose picture a change puts another in, as its person may change
 * it now: one of Files they may edit and open, a still JPG, PNG or WebP
 * whose earlier picture can be kept as a version.
 *
 * @param array $viewer id, role
 * @param int   $file_id
 * @return array error, or row, path (where its bytes are read), local (where
 *               they are written)
 */
function ws_assist_picture_target($viewer, $file_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

    $row = db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . (int) $file_id . "' LIMIT 1");

    if (!is_array($row) || pg_folder_binned((int) $row['folder'])) {
        return array('error' => lang('Sorry, we could not find the file.'));
    }

    if (pg_files_include_erp_document(array($row['id']))) {
        return array('error' => lang('ERP documents are read-only in the file manager.'));
    }

    if (!pg_folder_edit_access((int) $row['folder'], (int) $viewer['id'], (int) $viewer['role']) || (((int) $row['design'] === 1) && ((int) $viewer['role'] > 1)) || pg_file_refused((int) $row['id'], $viewer)) {
        return array('error' => lang('Access denied'));
    }

    $path = pg_file_local_copy((int) $row['id']);
    $size = (($path !== '') && is_file($path)) ? @getimagesize($path) : false;

    if (!$size || !in_array(strtolower((string) pathinfo((string) $row['name'], PATHINFO_EXTENSION)), explode(',', WS_ASSIST_PICTURE_TYPES), true) || pg_image_is_animated($path)) {
        return array('error' => lang('Only a still JPG, PNG or WebP picture can be given another picture.'));
    }

    if (!pg_file_versions_ready()) {
        return array('error' => lang('Sorry, the file could not be saved.'));
    }

    $local = FILE_DIRECTORY_PATH . '/' . $row['name'];

    return array('row' => $row, 'path' => $path, 'local' => $local);
}

/* ---------------------------------------------------------------------------
   Putting them as the change is applied
   --------------------------------------------------------------------------- */

/**
 * The pictures of a job's change made into files, before the change is
 * written: every id of its picture fields becomes the name (a product), the
 * address (a page) or the bytes (a file) of a picture. The files put are
 * kept in the job's list, so a second press, or another proposal with the
 * same picture, uses them again.
 *
 * @param array $viewer the person the change is applied for
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): fields, values
 * @return array|null null for a change that names none; error (why it waits
 *                    on); or fields, values, said (one line naming them)
 */
function ws_assist_pictures_lay($viewer, $change, $laid)
{
    $kind = ws_change_types()[(string) $change['record_type']] ?? array();
    $named = array();

    foreach ((array) $laid['values'] as $name => $value) {
        $shape = ws_assist_picture_shape(ws_change_field($kind, (string) $name));

        if (($shape !== '') && ws_assist_picture_ids($value)) {
            $named[(string) $name] = $shape;
        }
    }

    if (!$named) {
        return null;
    }

    $user = pg_load_user_row((int) $viewer['id']);

    if (!is_array($user)) {
        return array('error' => lang('The person the flow runs for is gone.'));
    }

    $fields = (array) $laid['fields'];
    $values = (array) $laid['values'];
    $until = time() + WS_ASSIST_PICTURE_SECONDS;
    $said = array();

    foreach ($named as $name => $shape) {
        $put = array();

        foreach (ws_assist_picture_ids($values[$name]) as $id) {
            $one = ($shape === 'one') ? ws_assist_picture_bytes_of((int) $change['assist_job_id'], $id, $user, (int) $change['record_id'])
                : ws_assist_picture_put((int) $change['assist_job_id'], $id, $user, $shape, $until);

            if (isset($one['error'])) {
                return array('error' => $one['error']);
            }

            $put[$id] = $one;
            $said[] = $one['name'] . (($one['credit'] !== '') ? ' (' . $one['credit'] . ')' : '');
        }

        $values[$name] = ws_assist_picture_laid($values[$name], $put, $shape);

        foreach ($fields as $at => $item) {
            if ((string) ($item['name'] ?? '') === $name) {
                $fields[$at]['to'] = $values[$name];
                // What the card says of each beside its picture.
                $fields[$at]['put'] = array_values(array_map(function ($one) {
                    return array_intersect_key($one, array('id' => 0, 'name' => 0, 'alt' => 0, 'credit' => 0));
                }, $put));
            }
        }
    }

    return array('fields' => $fields, 'values' => $values,
        'said' => lang(array('string' => '{var:1} picture{suffix:1} put: {var:2}', 'vars' => array(count($said), implode(', ', $said)), 'suffix' => array((count($said) === 1) ? '' : 's', ''))));
}

/**
 * A change whose picture could not be put: its reason in the job's log, and
 * the approvals it had are asked for again, or whoever gave one could not
 * press a second time (ws_assist_approvals_of()).
 *
 * @param array  $change
 * @param string $error
 */
function ws_assist_pictures_wait($change, $error)
{
    // A job applying its own change logs the refusal itself.
    if (!ws_assist_applying() || ws_assist_deciding()) {
        ws_assist_log((int) $change['assist_job_id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'],
            'record_id' => (int) $change['record_id'], 'error' => mb_substr((string) $error, 0, 255), 'waits' => 1));
    }

    ws_message_touch((int) $change['message_id']);
}

/**
 * A field's value with its ids as the files put for them. Pure.
 *
 * @param mixed  $value
 * @param array  $put   id => name, url, alt, width, height, sum
 * @param string $shape
 * @return mixed
 */
function ws_assist_picture_laid($value, $put, $shape)
{
    if ($shape === 'one') {
        return (string) $put[$value]['sum'];
    }

    $out = array();

    foreach ((array) $value as $key => $one) {
        $file = ws_assist_picture_is($one) ? ($put[$one] ?? null) : null;
        $out[$key] = ($shape === 'places') ? array_intersect_key((array) $file, array('url' => 0, 'alt' => 0, 'width' => 0, 'height' => 0)) : ($file ? (string) $file['name'] : $one);
    }

    return ($shape === 'many') ? array_values(array_unique($out)) : $out;
}

/**
 * One picture of the job as a public file.
 *
 * @param int    $job_id
 * @param string $id    m1 or p1
 * @param array  $user  pg_load_user_row() of who the flow runs for
 * @param string $shape many (the products' folder) or places (Photos)
 * @param int    $until when no further photo is fetched
 * @return array error, or id, name, url, alt, credit, width, height
 */
function ws_assist_picture_put($job_id, $id, $user, $shape, $until)
{
    $one = ws_assist_picture_list(ws_assist_picture_config($job_id))[$id] ?? null;

    if ($one === null) {
        return array('error' => lang('A picture of this change is no longer there.'));
    }

    $source = ($id[0] === 'm') ? ws_assist_picture_made($one, $user) : array('sum' => '');

    if (isset($source['error'])) {
        return $source;
    }

    $folder = ws_assist_picture_folder($user, $shape);

    if (isset($folder['error'])) {
        return $folder;
    }

    $file = ws_assist_picture_put_before($one['put'] ?? null, $folder['folder'], $source['sum']);

    if ($file === null) {
        $made = ($id[0] === 'm') ? ws_talk_picture_copied($source['file'], $folder['folder'], $user) : ws_assist_picture_fetched($one, $folder['folder'], $user, $until);

        if (isset($made['error'])) {
            return $made;
        }

        $file = ws_assist_picture_keep($job_id, $id, $one['put'] ?? null, (int) $made['id'], $folder['folder'], $source['sum']);

        if ($file === null) {
            return array('error' => lang('The picture could not be added.'));
        }

        ws_change_log(lang(array('string' => 'file ({var:1}) was added with a picture of a flow\'s assistant', 'vars' => array($file['name']))));
    }

    return array('id' => $id, 'name' => (string) $file['name'], 'url' => PATH . encode_url_path((string) $file['name']), 'alt' => (string) ($one['alt'] ?? ''),
        'credit' => ws_assist_picture_credit($one), 'width' => (int) $file['width'], 'height' => (int) $file['height']);
}

/**
 * The line a photo is credited with, '' for a made picture.
 *
 * @param array $one
 * @return string
 */
function ws_assist_picture_credit($one)
{
    if (empty($one['credit'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

    return ws_canvas_ai_photo_load() ? ws_canvas_photo_credit_line($one['credit']) : '';
}

/**
 * The public folder a picture is put in: the one a talk's picture goes to
 * for a product, "Photos" for a page.
 *
 * @param array  $user
 * @param string $shape
 * @return array error, or folder
 */
function ws_assist_picture_folder($user, $shape)
{
    if ($shape === 'many') {
        $folder = ws_talk_picture_folder($user);

        return $folder['ok'] ? array('folder' => (int) $folder['folder']) : array('error' => $folder['error']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
    $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);

    if ($folder['ok']) {
        return array('folder' => (int) $folder['folder']);
    }

    return array('error' => ((int) $folder['folder'] > 0)
        ? lang(array('string' => 'You may not add files to the folder “{var:1}”, so the picture was not added.', 'vars' => $folder['name']))
        : lang('The folder for the pictures could not be made.'));
}

/**
 * A made thing's file as it is now, for the person the flow runs for: there,
 * out of the Recycle Bin, open to them wherever it was moved, and a picture
 * still. Its name is told to nobody: the card has readers who may not open
 * its folder.
 *
 * @param array $one
 * @param array $user
 * @return array error, or file (id, name, folder), path, sum
 */
function ws_assist_picture_made($one, $user)
{
    $file = db_item("SELECT id, name, folder FROM files WHERE id = '" . (int) $one['file_id'] . "' LIMIT 1");

    if (!is_array($file) || pg_folder_binned((int) $file['folder'])) {
        return array('error' => lang('A picture of this change was deleted from Files. Ask the assistant for another one.'));
    }

    if (pg_file_refused((int) $file['id'], $user)) {
        return array('error' => lang('A picture of this change was moved to a folder the person the flow runs for may not open.'));
    }

    $path = pg_file_local_copy((int) $file['id']);

    if (($path === '') || !is_file($path) || !@getimagesize($path)) {
        return array('error' => lang('A file of this change is no longer a picture that can be read.'));
    }

    return array('file' => $file, 'path' => $path, 'sum' => (string) sha1_file($path));
}

/**
 * The file put for a picture before, when it can be used again: still in
 * that folder, its bytes as they were put, and put from the picture as it is
 * now.
 *
 * @param array|null $put    id, folder, sum (of what it was put from), bytes
 * @param int        $folder
 * @param string     $sum    what the made file holds now, '' for a photo
 * @return array|null name, width, height
 */
function ws_assist_picture_put_before($put, $folder, $sum)
{
    if (!is_array($put) || ((int) ($put['folder'] ?? 0) !== (int) $folder) || ((string) ($put['sum'] ?? '') !== (string) $sum)) {
        return null;
    }

    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $put['id'] . "' AND folder = '" . (int) $folder . "'");

    if (($name === '') || (ws_assist_picture_sum((int) $put['id']) !== (string) ($put['bytes'] ?? ''))) {
        return null;
    }

    $size = @getimagesize(pg_file_local_copy((int) $put['id']));

    return $size ? array('name' => $name, 'width' => (int) $size[0], 'height' => (int) $size[1]) : null;
}

/**
 * Notes the file put for a picture in the job's list. Two presses at once:
 * the first to note its file wins, the other's is taken away again.
 *
 * @param int        $job_id
 * @param string     $id
 * @param array|null $seen    the note this press started from
 * @param int        $file_id
 * @param int        $folder
 * @param string     $sum
 * @return array|null name, width, height
 */
function ws_assist_picture_keep($job_id, $id, $seen, $file_id, $folder, $sum)
{
    $mine = array('id' => (int) $file_id, 'folder' => (int) $folder, 'sum' => (string) $sum, 'bytes' => ws_assist_picture_sum($file_id));
    $put = $mine;

    ws_assist_config_change((int) $job_id, function ($config) use ($id, $seen, $mine, &$put) {
        $list = ($id[0] === 'm') ? 'made' : 'photos';
        $put = $mine;

        foreach ((array) ($config[$list] ?? array()) as $at => $one) {
            if ((string) ($one['id'] ?? '') === $id) {
                $other = $one['put'] ?? null;
                $put = (is_array($other) && ($other !== $seen) && ($other['folder'] === $mine['folder']) && ($other['sum'] === $mine['sum'])) ? $other : $mine;
                $config[$list][$at]['put'] = $put;
            }
        }

        return $config;
    });

    $file = ws_assist_picture_put_before($put, $folder, $sum);

    if (($put['id'] !== $mine['id']) && ($file !== null)) {
        ws_assist_made_discard($file_id);

        return $file;
    }

    return ($put['id'] !== $mine['id']) ? ws_assist_picture_put_before($mine, $folder, $sum) : $file;
}

/**
 * A chosen photo read again from its source, as it is at this moment.
 *
 * @param array $one
 * @return array error, or record
 */
function ws_assist_picture_photo($one)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

    if (!ws_canvas_ai_photo_load()) {
        return array('error' => lang('The photo could not be kept.'));
    }

    $found = ws_canvas_photo_find((string) $one['source'], (string) $one['photo'], '');

    if ($found['error'] !== '') {
        return array('error' => ($found['error'] === 'missing') ? lang('The photo is no longer offered by its source; ask for another one.') : lang('The photo source did not answer. Try again later.'));
    }

    return empty($found['record']['creditRequired']) ? array('record' => $found['record'])
        : array('error' => lang('This photo may be shown only with its credit beside it, which a page has no place for. Choose another one.'));
}

/**
 * A chosen photo fetched through the photo sources' own guards and kept as a
 * file of $folder, its title and credit as the file's description.
 *
 * @param array $one
 * @param int   $folder
 * @param array $user
 * @param int   $until
 * @return array error, or id
 */
function ws_assist_picture_fetched($one, $folder, $user, $until)
{
    // The photos fetched so far are kept: the next press goes on from them.
    if (time() >= (int) $until) {
        return array('error' => lang('The photo source did not answer. Try again later.'));
    }

    $found = ws_assist_picture_photo($one);

    if (isset($found['error'])) {
        return $found;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $file = ws_canvas_ai_photo_as($user, function () use ($found, $folder, $user) {
        return pg_site_photos_file($found['record'], (int) $folder, $user);
    });

    if ($file === null) {
        return array('error' => lang('The photo could not be kept.'));
    }

    $words = implode(' · ', array_filter(array((string) $one['alt'], ws_assist_picture_credit($one)), 'strlen'));
    db_q("UPDATE files SET description = ? WHERE id = ?", array(mb_substr($words, 0, 255), (int) $file['id']));

    return array('id' => (int) $file['id']);
}

/* ---------------------------------------------------------------------------
   A file's picture
   --------------------------------------------------------------------------- */

/**
 * The bytes made ready for a file's picture, from the check of a change to
 * its writer, by their SHA-1.
 *
 * @param array|null $set sum, bytes, doc; an empty array lets them go
 * @return array
 */
function ws_assist_picture_ready($set = null)
{
    static $ready = array();

    if ($set !== null) {
        $ready = $set;
    }

    return $ready;
}

/**
 * One picture of the job as the bytes a file will hold, in the file's own
 * format, held for its writer.
 *
 * @param int    $job_id
 * @param string $id
 * @param array  $user
 * @param int    $file_id the file it is put in
 * @return array error, or id, name, alt, credit, sum
 */
function ws_assist_picture_bytes_of($job_id, $id, $user, $file_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

    $one = ws_assist_picture_list(ws_assist_picture_config($job_id))[$id] ?? null;

    if ($one === null) {
        return array('error' => lang('A picture of this change is no longer there.'));
    }

    $target = ws_assist_picture_target($user, $file_id);

    if (isset($target['error'])) {
        return $target;
    }

    $doc = null;

    if ($id[0] === 'm') {
        $source = ws_assist_picture_made($one, $user);

        if (isset($source['error'])) {
            return $source;
        }

        $bytes = (string) @file_get_contents($source['path']);
        $doc = pg_image_editor_canvas_open_doc((int) $source['file']['id']);
        // Its name is a private file's: the change is told in words.
        $name = ((string) ($one['alt'] ?? '') !== '') ? (string) $one['alt'] : lang('A picture');
    } else {
        $found = ws_assist_picture_photo($one);
        $picture = isset($found['error']) ? null : ws_canvas_photo_bytes($found['record'], ws_canvas_photo_cap());

        if ($picture === null) {
            return array('error' => $found['error'] ?? lang('The photo could not be kept.'));
        }

        $bytes = (string) $picture[0];
        $name = ((string) $one['alt'] !== '') ? (string) $one['alt'] : lang('Photo');
    }

    $type = strtolower((string) pathinfo((string) $target['row']['name'], PATHINFO_EXTENSION));
    $made = ws_assist_picture_as($bytes, $type);

    if ($made === '') {
        return array('error' => lang('The picture could not be saved in the format of this file.'));
    }

    // Layers open again only over the very picture they draw.
    ws_assist_picture_ready(array('sum' => sha1($made), 'bytes' => $made, 'doc' => ($doc && ($made === $bytes)) ? $doc : null));

    return array('id' => $id, 'name' => $name, 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one), 'sum' => sha1($made));
}

/**
 * A picture's bytes in a file's format: as they are when they already have
 * it, else drawn again, upright; what a JPG cannot hold, a see-through part,
 * becomes white. The size stays within what a site photo has.
 *
 * @param string $bytes
 * @param string $type the file's extension
 * @return string '' when it cannot be done
 */
function ws_assist_picture_as($bytes, $type)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $path = tempnam(sys_get_temp_dir(), 'pgp');

    if (($path === false) || (@file_put_contents($path, $bytes) !== strlen($bytes))) {
        return '';
    }

    $format = ($type === 'png') ? 'png' : (($type === 'webp') ? 'webp' : 'jpg');
    $quality = (int) pg_image_settings()['resize_quality'];
    $size = @getimagesize($path);
    $kinds = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp');
    $out = '';

    if ($size && (max((int) $size[0], (int) $size[1]) > PG_SITE_PHOTOS_EDGE)) {
        pg_site_photos_fit($path, $quality);
        clearstatcache(true, $path);
    }

    if ($size && (($kinds[(int) $size[2]] ?? '') === $format)) {
        $out = pg_photo_location_clean_file($path) ? (string) @file_get_contents($path) : '';
    } elseif ($size && function_exists('imagecreatefromstring') && (($format !== 'webp') || function_exists('imagewebp'))) {
        $image = @imagecreatefromstring((string) @file_get_contents($path));

        if ($image) {
            $image = pg_image_apply_gd_orientation($image, $path);
            $width = imagesx($image);
            $height = imagesy($image);
            $drawn = imagecreatetruecolor($width, $height);

            if ($format === 'jpg') {
                imagefill($drawn, 0, 0, imagecolorallocate($drawn, 255, 255, 255));
            } else {
                imagealphablending($drawn, false);
                imagesavealpha($drawn, true);
                imagefill($drawn, 0, 0, imagecolorallocatealpha($drawn, 0, 0, 0, 127));
            }

            imagecopy($drawn, $image, 0, 0, 0, 0, $width, $height);
            ob_start();
            $written = ($format === 'jpg') ? imagejpeg($drawn, null, $quality) : (($format === 'png') ? imagepng($drawn) : imagewebp($drawn, null, $quality));
            $out = $written ? (string) ob_get_contents() : '';
            ob_end_clean();
            pg_image_destroy($image);
            pg_image_destroy($drawn);
        }
    }

    @unlink($path);

    return $out;
}

/**
 * Writes the picture a file holds, its id, name and address staying: the
 * bytes made ready for it, or, for an Undo, those of the version that holds
 * the sum. What the file held is kept as a version first.
 *
 * @param array  $viewer
 * @param array  $record files row
 * @param string $sum
 * @return string why it was not written, '' when it was
 */
function ws_assist_picture_file_write($viewer, $record, $sum)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor_unkept.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $id = (int) $record['id'];
    $target = ws_assist_picture_target($viewer, $id);

    if (isset($target['error'])) {
        return $target['error'];
    }

    $ready = ws_assist_picture_ready();
    ws_assist_picture_ready(array());
    $back = null;

    if ((string) ($ready['sum'] ?? '') !== (string) $sum) {
        foreach (array_reverse(pg_file_versions_rows($id)) as $row) {
            $path = pg_file_versions_path($row);

            if (is_file($path) && (sha1_file($path) === (string) $sum)) {
                $back = pg_file_versions_row($id, (int) $row['version_id']);
                $ready = array('bytes' => (string) @file_get_contents($path), 'doc' => null);
                break;
            }
        }

        if ($back === null) {
            return lang('The picture this file had before is no longer kept, so it cannot be put back.');
        }
    }

    if (($ready['bytes'] === '') || !pg_file_versions_keep_current($id, $target['path'], (int) $viewer['id']) || !pg_image_editor_put($target['local'], $ready['bytes'])) {
        return lang('Sorry, the file could not be saved.');
    }

    // The row's audit line and log line are ws_change_write()'s own.
    clearstatcache(true, $target['local']);
    $size = @getimagesize($target['local']);
    db_q("UPDATE files SET size = ?, optimized = 0, user = ?, timestamp = UNIX_TIMESTAMP()"
        . (pg_schema_has('files', 'image_width') ? ", image_width = '" . (int) ($size[0] ?? 0) . "', image_height = '" . (int) ($size[1] ?? 0) . "'" : '') . " WHERE id = ?",
        array(strlen($ready['bytes']), (int) $viewer['id'], $id));
    pg_image_editor_versions_drop((string) $target['row']['name']);

    if ($back !== null) {
        $restore = pg_file_versions_restore_row($back);
        pg_file_versions_add($id, $target['local'], $restore['doc_json'], $restore['source'], (int) $viewer['id'], (int) $back['redacted'] === 1, $restore['format']);
        pg_picture_tr_saved($id, pg_picture_tr_row_doc($back), (int) $viewer['id']);
    } elseif (($ready['doc'] === null) || !pg_image_editor_canvas_keep($id, $ready['doc'], (int) $viewer['id'], 'saved', true)) {
        pg_file_versions_add($id, $target['local'], '', 'save', (int) $viewer['id']);
        pg_picture_tr_saved($id, null, (int) $viewer['id']);
    }

    pg_file_versions_prune($id);

    return '';
}

/* ---------------------------------------------------------------------------
   A new page's pictures
   --------------------------------------------------------------------------- */

/**
 * The picture places of a template: its pictures by their node, each with
 * its alternative text. One that shows a record's own picture is none. Pure.
 *
 * @param array $tree pg_design_ai_tree()
 * @return array node id => alternative text
 */
function ws_assist_picture_places($tree)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    $nodes = array();
    $out = array();
    _pg_dai_collect($tree, $nodes);

    foreach ($nodes as $id => $node) {
        if (_pg_dai_owns_attr($node, 'src') && empty($node['props']['_bindings']['src'])) {
            $alt = $node['props']['alt'] ?? '';
            $out[(string) $id] = is_scalar($alt) ? trim((string) $alt) : '';
        }
    }

    return $out;
}

/**
 * The tree of a new page with its pictures in their places: the address, the
 * alternative text and, where the place names a size, the picture's own.
 * Pure but for the designer's tree functions.
 *
 * @param array $tree
 * @param array $pictures node id => url, alt, width, height
 * @param array $words    "<node id>:<field>" => the words the change gives
 * @return array|null null when a place is no longer on the template
 */
function ws_assist_picture_placed($tree, $pictures, $words = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    $index = pg_design_ai_index($tree);
    $places = ws_assist_picture_places($tree);

    foreach ((array) $pictures as $id => $picture) {
        if (!isset($index[$id], $places[$id]) || !is_array($picture) || ((string) ($picture['url'] ?? '') === '')) {
            return null;
        }

        $slot = &_pg_dai_at($tree, $index[$id]);
        $slot['props']['src'] = (string) $picture['url'];
        // Words the change gives for the place stay.
        $slot['props']['alt'] = isset($words[$id . ':alt']) ? (string) $words[$id . ':alt'] : (string) ($picture['alt'] ?? '');
        unset($slot['props']['srcset'], $slot['props']['sizes']);

        foreach (array('width', 'height') as $side) {
            if (is_numeric($slot['props'][$side] ?? null) && ((int) ($picture[$side] ?? 0) > 0)) {
                $slot['props'][$side] = (string) (int) $picture[$side];
            }
        }

        unset($slot);
    }

    return $tree;
}
