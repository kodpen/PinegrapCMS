<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture in a proposal of a "Complete with an assistant" flow
 * box: what the job made (m1, assist_making.php) or a free photo it chose
 * (p1, kept in the job's config under photos), put among the pictures of a
 * product or a product group, in an upload field of a record, as a page's
 * share picture (change_picture.php), in a new page's picture places
 * (assist_page_new.php) or in the place of the picture a file holds
 * (assist_picture_file.php).
 *
 * The proposal keeps the job's own short id alone. It is looked up in that
 * one job and nowhere else, and never read as a file name or an address. As
 * the change is applied (ws_change_apply()) the made file is copied into a
 * public folder, with the right of who the flow runs for, and a photo is
 * fetched from its source then and not before. The change then names the file, so its Undo compares and puts back as a text field's
 * does. What cannot be put leaves the proposal pending, its reason on the
 * card; a step of a chain stops the chain, as any step refused does. How a
 * card shows them: assist_picture_card.php. Loaded where a job proposes, or a
 * change of one is checked, applied or shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What a job made is read, listed and thrown away there.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');

/** A picture id of a job as a stored change holds it, for a search in its JSON. */
define('WS_ASSIST_PICTURE_ID', '/"[mp][1-9][0-9]{0,3}"/');

/** How long one press goes on fetching photos, in seconds. */
define('WS_ASSIST_PICTURE_SECONDS', 60);

/**
 * How a field takes pictures: many (a product's, the main one first), files
 * (a record's, by upload field), page (a page's share picture), places (a new
 * page's, by their place on the template), one (the picture a file holds),
 * '' for a field that takes none. Pure.
 *
 * @param array|null $field ws_change_field()
 * @return string
 */
function ws_assist_picture_shape($field)
{
    $shapes = array('images' => 'many', 'record_files' => 'files', 'page_picture' => 'page', 'page_pictures' => 'places', 'file_picture' => 'one');

    return $shapes[(string) ($field[0] ?? '')] ?? '';
}

/**
 * The picture ids of a stored value, by its keys. Pure.
 *
 * @param mixed  $value
 * @param string $shape
 * @return array key => id
 */
function ws_assist_picture_ids($value, $shape)
{
    if ($shape === 'files') {
        $value = array_map(function ($file) {
            return is_array($file) ? ($file['id'] ?? null) : null;
        }, (array) $value);
    } elseif ($shape === 'page') {
        $value = array('file' => is_array($value) ? ($value['file'] ?? null) : null);
    }

    return array_filter((array) $value, 'ws_assist_picture_is');
}

/**
 * What an assistant gave a picture field, as its parts by key: an id, a
 * file's name or number, or a photo's {source, id}. Pure.
 *
 * @param mixed  $value a text (JSON among them), a number, a list or an object
 * @param string $shape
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
    $photo = is_array($value) && isset($value['source']);

    if (in_array($shape, array('places', 'files'), true)) {
        return (is_array($value) && !$photo && $value && !isset($value[0])) ? $value : null;
    }

    $parts = ($photo || !is_array($value)) ? array($value) : array_values($value);

    return (($shape !== 'many') && (count($parts) !== 1)) ? null : $parts;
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
 * What a job made and the photos it chose, by picture id.
 *
 * @param int $job_id
 * @return array id => the config's entry
 */
function ws_assist_picture_list($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);

    // A document it wrote is no picture.
    $made = array_filter(ws_assist_made_done($config), function ($one) {
        return (string) $one['kind'] !== 'document';
    });

    return array_column($made, null, 'id') + array_column((array) ($config['photos'] ?? array()), null, 'id');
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

    return ($job_id > 0) ? array_map('strval', array_keys(ws_assist_picture_list($job_id))) : array();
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

/** What the photo tool of a job says of putting a picture on a record. */
function ws_assist_picture_words()
{
    return ' To put a picture on a record, propose it as the value of its picture field: the id of one made in this job ("m1") or a photo as {"source": "openverse", "id": "its id from find_photos"}. '
        . 'images of a product or a product group: a JSON list, the main picture first, with the file names it keeps; files of a record: upload field name => picture; share_image of a page; picture of a file (type file): the file keeps its name and address and holds that picture; pictures of propose_page. '
        . 'Nothing is fetched or public until the change is applied. Never write an id into any other field.';
}

/** The one answer to an id that is not of this job, whatever it is. */
function ws_assist_picture_missing()
{
    return 'There is no such picture in this job. Give the id of one it made (m1), or a photo as {"source", "id"} from find_photos. Nothing was proposed.';
}

/** The one answer to a source's picture given to anything but a new record. */
function ws_assist_picture_source_only()
{
    return 'A picture taken from a source goes only on a new record of a collection (propose_record), where its source is written under it. Nothing was proposed.';
}

/**
 * The values a job gives a kind's fields, its pictures as their ids: a made
 * one given by id, by name or by address, a photo by its source and id.
 * Asked after the gate of the field's own area.
 *
 * @param array  $row    the request
 * @param array  $state  by reference: photos
 * @param array  $job
 * @param string $type
 * @param array  $fields field => value
 * @return array error, or fields
 */
function ws_assist_picture_fields($row, &$state, $job, $type, $fields)
{
    $kind = ws_change_types()[$type] ?? array();
    $made = null;

    foreach ((array) $fields as $name => $value) {
        $field = ws_change_field($kind, (string) $name);
        $shape = ws_assist_picture_shape($field);
        $alone = is_string($value) ? trim($value) : '';

        if ($shape === '') {
            // An id written into a text would be put there as the letters it is.
            if ($field && ws_assist_picture_is($alone) && isset(ws_assist_picture_list((int) $job['id'])[$alone])) {
                return array('error' => $name . ' takes no picture, so ' . $alone . ' was not put there. Nothing was proposed.');
            }

            continue;
        }

        $value = ws_assist_picture_parts($value, $shape);

        if ($value === null) {
            // Of a field another change sets too, its own check says it.
            if (in_array($shape, array('files', 'page'), true)) {
                continue;
            }

            return array('error' => $name . ': ' . (($shape === 'places') ? 'give an object of picture place => picture, with the keys propose_page gave.' : 'give one picture.') . ' Nothing was proposed.');
        }

        $most = ($shape === 'many') ? (int) $field[1][0] : (($shape === 'places') ? (int) $field[1] : count($value));

        if (count($value) > $most) {
            return array('error' => $name . ': at most ' . $most . ' pictures, and this gives ' . count($value) . '. Leave some out. Nothing was proposed.');
        }

        // What it made and the person the flow runs for may open now.
        if ($made === null) {
            $actor = ws_ai_viewer((int) $job['actor_id']);
            $list = ws_assist_picture_list((int) $job['id']);
            $made = array_column(array_filter($list, function ($one) use ($actor) {
                return $actor && isset($one['file_id']) && !ws_assist_made_closed((int) $one['file_id'], $actor);
            }), 'name', 'id');
            $photos = preg_grep('/^p/', array_keys($list));
        }

        foreach ($value as $at => $part) {
            if (is_array($part) && isset($part['source'])) {
                if ($part['source'] === 'page') {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');
                    $chosen = ($type === 'record_new') ? ws_source_picture_take($row, $state, $job, $part) : array('error' => ws_assist_picture_source_only());
                } else {
                    $chosen = ws_assist_picture_choose($row, $state, $job, $part);
                }

                if (isset($chosen['error'])) {
                    return $chosen;
                }

                $value[$at] = $chosen['id'];
                continue;
            }

            // A file's number or nothing at all, as change_picture.php takes it.
            if (in_array($shape, array('files', 'page'), true) && (!is_string($part) || is_numeric($part) || (trim($part) === ''))) {
                continue;
            }

            $part = is_scalar($part) ? trim((string) $part) : '';
            // A made file by the name or the address the job was told.
            $own = ($part !== '') ? array_search(rawurldecode(basename((string) parse_url($part, PHP_URL_PATH))), $made, true) : false;

            // The same words for an id of another job and for one of none.
            if (($part === '') || (ws_assist_picture_is($part) && !isset($made[$part]) && !in_array($part, $photos, true)) || (($own === false) && in_array($shape, array('one', 'places'), true) && !ws_assist_picture_is($part))) {
                return array('error' => ws_assist_picture_missing());
            }

            $value[$at] = ($own !== false) ? (string) $own : $part;

            if (($type !== 'record_new') && !empty($list[$value[$at]]['from'])) {
                return array('error' => ws_assist_picture_source_only());
            }
        }

        $fields[$name] = ($shape === 'many') ? array_values(array_unique($value)) : (in_array($shape, array('one', 'page'), true) ? reset($value) : $value);
    }

    return array('fields' => $fields);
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
    $apart = null;

    // The Site keeper names a photo by the number it was given.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
        $closed = ws_keeper_photo_closed($job);
        $apart = ($closed === '') ? ws_keeper_photo_found((int) $job['id'], $photo['id'] ?? null) : null;

        if (!$apart) {
            return array('error' => ($closed !== '') ? $closed . $end : ws_assist_picture_missing());
        }

        $source = 'openverse';
        $own = (string) $apart['id'];
    }

    if ($source === 'unsplash') {
        return array('error' => 'A photo of unsplash is shown only with its credit beside it, which a record has no place for; use one of openverse.' . $end);
    }

    if (($source === '') || (ws_canvas_ai_photo_fault(array('source' => $source, 'id' => $own)) !== '')) {
        return array('error' => ws_assist_picture_missing());
    }

    foreach (ws_assist_picture_list((int) $job['id']) as $id => $one) {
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

    if (!empty($record['creditRequired']) || ($apart && (ws_keeper_photo_licence($record) === ''))) {
        return array('error' => 'This photo is shown only with its credit beside it, which a record has no place for; choose another one.' . $end);
    }

    // Whoever approves it sees it first, so one that no card can show is none.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

    if (!pg_photo_route_host_allowed((string) $record['thumb'])) {
        return array('error' => 'This photo has no small copy to show to whoever approves it; choose another one.' . $end);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $title = trim((string) $record['title']);
    $alt = pg_site_photos_alt($title, '');
    $one = array('source' => $source, 'photo' => $own, 'title' => mb_substr($title, 0, 200), 'alt' => $alt, 'credit' => ws_canvas_photo_layer_credit($source, $record),
        'thumb' => (string) $record['thumb']);

    // Its title stays outside: the words the job looked for stand for it.
    if ($apart) {
        $one = array('title' => (string) $apart['q'], 'alt' => (string) $apart['q'], 'apart' => 1) + $one;
    }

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

/**
 * The arguments of propose_change with its pictures as the job's ids: of its
 * one field, of its fields together and of every step of a chain.
 *
 * @param array $row   the request
 * @param array $state by reference: photos
 * @param array $job
 * @param array $args
 * @return array the arguments, or error
 */
function ws_assist_picture_args($row, &$state, $job, $args)
{
    if (!empty($args['chain'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
        $args['chain'] = ws_ai_chain_steps($args['chain']);

        foreach ($args['chain'] as $at => $step) {
            $read = ws_assist_picture_fields($row, $state, $job, $step['type'], $step['fields']);

            if (isset($read['error'])) {
                return array('error' => 'chain[' . $at . ']: ' . $read['error']);
            }

            $args['chain'][$at]['fields'] = ws_assist_picture_sources_stay((string) $step['type'], (int) ($step['id'] ?? 0), $read['fields']);
        }

        return $args;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    $sent = ws_ai_fields_sent($args);
    $read = ws_assist_picture_fields($row, $state, $job, strtolower(trim((string) ($args['type'] ?? ''))), (array) $sent);

    if (isset($read['error'])) {
        return $read;
    }

    $read['fields'] = ws_assist_picture_sources_stay(strtolower(trim((string) ($args['type'] ?? ''))), (int) ($args['id'] ?? 0), $read['fields']);

    // Written back only where a picture was read, in the shape it came.
    if ($read['fields'] !== (array) $sent) {
        $single = (count($read['fields']) === 1) && empty($args['fields']);
        $args = ($single ? array('value' => reset($read['fields'])) : array('fields' => $read['fields'], 'field' => '', 'value' => '')) + $args;
    }

    return $args;
}

/**
 * The fields of a change with the source lines its record's texts hold
 * (assist_source_picture.php).
 *
 * @param string $type
 * @param int    $record_id
 * @param array  $fields
 * @return array
 */
function ws_assist_picture_sources_stay($type, $record_id, $fields)
{
    if (($type !== 'form') && ($type !== 'record_translation')) {
        return $fields;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');

    return ($type === 'form') ? ws_source_pictures_stay($record_id, $fields) : array_map('ws_source_pictures_translated', $fields);
}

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

/* ---------------------------------------------------------------------------
   Putting them as the change is applied
   --------------------------------------------------------------------------- */

/**
 * The pictures of a job's change made into files, before the change is
 * written: every id of its picture fields becomes a file of a public folder,
 * or the bytes a file will hold. The file put is noted in the job's list, so
 * another proposal with the same picture uses it again.
 *
 * @param array $viewer the person the change is applied for
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): record, fields, values
 * @return array|null null for a change that names none; error (why it is not
 *                    put); or fields, values, said (one line naming them)
 */
function ws_assist_pictures_lay($viewer, $change, $laid)
{
    $fields = (array) $laid['fields'];
    $values = (array) $laid['values'];
    $kind = ws_change_types()[(string) $change['record_type']] ?? array();
    $user = null;
    $until = time() + WS_ASSIST_PICTURE_SECONDS;
    $said = array();
    $again = false;
    $left = array();
    $from = array();

    foreach ($fields as $at => $item) {
        $name = (string) ($item['name'] ?? '');
        $field = ws_change_field($kind, $name);
        $shape = ws_assist_picture_shape($field);
        $put = array();

        foreach (array_unique(($shape !== '') ? ws_assist_picture_ids($values[$name] ?? null, $shape) : array()) as $id) {
            $user = $user ?? ws_assist_actor_row((int) $viewer['id']);

            if (!is_array($user)) {
                return array('error' => lang('The person the flow runs for is gone.'));
            }

            if ($shape === 'one') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_file.php');
                $one = ws_assist_picture_bytes_of((int) $change['assist_job_id'], $id, $user, (int) $change['record_id']);
            } else {
                $one = ws_assist_picture_put((int) $change['assist_job_id'], $id, $user, $until, $shape);
            }

            // A new record nobody is there to press again for is made without it.
            if (isset($one['error']) && ((string) $change['record_type'] === 'record_new') && ws_assist_applying() && !ws_assist_deciding()) {
                $left[$name][] = (string) $one['error'];
                $values[$name] = array_filter($values[$name], function ($file) use ($id) {
                    return ws_assist_picture_ids(array($file), 'files') !== array($id);
                });
                $fields[$at]['to'] = $values[$name];
                continue;
            }

            if (isset($one['error'])) {
                return $one;
            }

            $put[$id] = $one;
            $from[] = (string) ($one['from'] ?? '');
            $said[] = $one['name'] . ((($one['credit'] !== '') && empty($one['apart'])) ? ' (' . $one['credit'] . ')' : '');
        }

        if ($put) {
            $values[$name] = ws_assist_picture_laid($field, $values[$name], $put, $shape);
            $fields[$at]['to'] = $values[$name];
            // What the card says of each beside its picture.
            $fields[$at]['put'] = array_map(function ($one) {
                return array_intersect_key($one, array('id' => 0, 'name' => 0, 'alt' => 0, 'credit' => 0));
            }, array_values($put));
            $again = $again || in_array($shape, array('files', 'page'), true);
        }

        // A photo in a file's place: its credit stands in the description, an
        // earlier photo's leaves it, and the Undo takes both back.
        if ($put && ($shape === 'one')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_file.php');
            $credited = ws_assist_picture_credited($fields, $values, $laid['record'] ?? array(), (string) reset($put)['credit'], ws_assist_picture_credit_before((int) $change['record_id']));

            if (isset($credited['error'])) {
                return $credited;
            }

            list($fields, $values) = $credited;
        }
    }

    // The source of a picture taken from one is written by code.
    if (array_filter($from)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');
        $named = ((string) $change['record_type'] === 'record_new') ? ws_source_pictures_named($fields, $values, array_values(array_unique(array_filter($from)))) : array('error' => lang('A picture taken from a source goes only on a new record.'));

        if (isset($named['error'])) {
            return $named;
        }

        $fields = $named['fields'] ?? $fields;
        $values = $named['values'] ?? $values;
    }

    // A file put on a record or a page is asked of as any file is.
    $refused = ($again || $left) ? ws_change_check($viewer, (string) $change['record_type'], (string) $change['action'], $laid['record'] ?? null, $values) : '';

    if ($refused !== '') {
        return array('error' => $refused);
    }

    // The record stands without it, and the job's own sentence says so.
    if ($left) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
        $why = (string) reset($left)[0];
        ws_assist_rn_left_keep((int) $change['assist_job_id'], ws_assist_rn_left_key($values['answers'] ?? array()), array_keys($left), $why);
        $without = lang('A picture could not be added to the new record.') . ' ' . $why;

        if (!$said) {
            return array('fields' => $fields, 'values' => $values, 'said' => $without);
        }
    }

    return !$said ? null : array('fields' => $fields, 'values' => $values,
        'said' => ($left ? $without . "\n" : '') . lang(array('string' => '{var:1} picture{suffix:1} put: {var:2}', 'vars' => array(count($said), implode(', ', $said)), 'suffix' => array((count($said) === 1) ? '' : 's', ''))));
}

/**
 * A field's value with its ids as the files put for them.
 *
 * @param array  $field
 * @param mixed  $value
 * @param array  $put   id => name, file_id, url, alt, width, height, or sum
 * @param string $shape
 * @return mixed
 */
function ws_assist_picture_laid($field, $value, $put, $shape)
{
    if ($shape === 'one') {
        return (string) $put[$value]['sum'];
    }

    if ($shape === 'page') {
        return ws_cp_value($field, $put[$value['file']]['file_id']);
    }

    foreach (ws_assist_picture_ids($value, $shape) as $key => $id) {
        $file = $put[$id];
        $value[$key] = ($shape === 'many') ? $file['name'] : (($shape === 'files') ? array('id' => $file['file_id'], 'name' => $file['name'], 'new' => 1)
            : array_intersect_key($file, array('url' => 0, 'alt' => 0, 'width' => 0, 'height' => 0)));
    }

    return ($shape === 'many') ? array_values(array_unique($value)) : $value;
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
 * One picture of the job as a public file, in the folder a talk's picture
 * goes to for a product, else in "Photos".
 *
 * @param int    $job_id
 * @param string $id    m1 or p1
 * @param array  $user  pg_load_user_row() of who the flow runs for
 * @param int    $until when no further photo is fetched
 * @param string $shape ws_assist_picture_shape()
 * @return array error, or id, name, alt, credit, file_id, url, width, height
 */
function ws_assist_picture_put($job_id, $id, $user, $until, $shape = 'many')
{
    $one = ws_assist_picture_list($job_id)[$id] ?? null;
    $photo = ($id[0] === 'p');

    // The tick at its source is asked again as it is put.
    if (!empty($one['from'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');

        if (!ws_source_picture_may((array) ws_assist_job((int) $job_id), (string) $one['source_url'], (string) $one['from'], (string) ($one['feed'] ?? ''))) {
            return array('error' => lang('The pictures of this source may no longer be used.'));
        }
    }

    $source = !$one ? array('error' => lang('A picture of this change is no longer there.')) : ($photo ? array('sum' => '') : ws_assist_picture_made($one, $user));

    if (isset($source['error'])) {
        return $source;
    }

    if ($shape === 'many') {
        $folder = ws_talk_picture_folder($user);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
        $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);
    }

    if (!$folder['ok']) {
        $closed = lang(array('string' => 'You may not add files to the folder “{var:1}”, so the picture was not added.', 'vars' => (string) ($folder['name'] ?? '')));

        return array('error' => ((string) $folder['error'] !== '') ? $folder['error'] : (((int) $folder['folder'] > 0) ? $closed : lang('The folder for the pictures could not be made.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    ws_assist_pl_drew_note($job_id, $id, $source['drew'] ?? array());
    $seen = $one['put'] ?? null;
    $name = ws_assist_picture_put_before($seen, $folder['folder'], $source['sum']);

    if ($name === '') {
        $made = $photo ? ws_assist_picture_fetched($one, $folder['folder'], $user, $until) : ws_talk_picture_copied($source['file'], $folder['folder'], $user, function ($doc) use ($job_id, $folder, $user) {
            return ws_assist_pl_ground($doc, (int) $folder['folder'], $user, ws_assist_picture_list($job_id));
        });

        if (isset($made['error'])) {
            return $made;
        }

        // A made picture's alternative text stands with its public file, as a
        // photo's title does.
        if (!$photo && (trim((string) ($one['alt'] ?? '')) !== '')) {
            db_q("UPDATE files SET description = ? WHERE id = ? AND (description IS NULL OR description = '')", array(mb_substr(trim((string) $one['alt']), 0, 255), (int) $made['id']));
        }

        $name = ws_assist_picture_keep($job_id, $id, $seen, (int) $made['id'], $folder['folder'], $source['sum'], (array) ($made['beside'] ?? array()));
        ws_change_log(lang(array('string' => 'file ({var:1}) was added with a picture of a flow\'s assistant', 'vars' => array($name))));
    }

    if ($name === '') {
        return array('error' => lang('The picture could not be added.'));
    }

    $file_id = (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "'");

    // The site draws each language's picture from these.
    if (!$photo) {
        ws_assist_pl_put($file_id, (array) ($one['words_in'] ?? array()), (int) $user['id']);
    }

    $path = ($shape === 'places') ? pg_file_local_copy($file_id) : '';
    // getimagesize('') throws from PHP 8 on, which @ does not hold back.
    $size = is_file($path) ? @getimagesize($path) : false;

    return array('id' => $id, 'name' => $name, 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one), 'from' => (string) ($one['from'] ?? ''), 'apart' => !empty($one['apart']),
        'file_id' => $file_id, 'url' => PATH . encode_url_path($name), 'width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0));
}

/**
 * The line a photo is credited with, a source's picture by its site; '' for a
 * picture the job drew.
 *
 * @param array $one
 * @return string
 */
function ws_assist_picture_credit($one)
{
    if (!empty($one['from'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');

        return lang('Picture:') . ' ' . ws_source_picture_host($one['from']);
    }

    if (empty($one['credit'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

    if (!empty($one['apart'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
        $one['credit'] = ws_keeper_photo_credit($one['credit']);
    }

    return ws_canvas_ai_photo_load() ? ws_canvas_photo_credit_line($one['credit']) : '';
}

/**
 * A chosen photo read again from its source, as it is at this moment: one
 * that is gone, or whose author or licence is no longer what was approved,
 * is not fetched.
 *
 * @param array $one
 * @param int   $until when no further photo is fetched
 * @return array error, or record
 */
function ws_assist_picture_photo($one, $until)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

    if (!ws_canvas_ai_photo_load()) {
        return array('error' => lang('The photo could not be kept.'));
    }

    // The photos fetched so far are kept: the next press goes on from them.
    $found = (time() < (int) $until) ? ws_canvas_photo_find((string) $one['source'], (string) $one['photo'], '') : array('error' => 'late');

    if ($found['error'] !== '') {
        return array('error' => ($found['error'] === 'missing') ? lang('The photo is no longer offered by its source; ask for another one.') : lang('The photo source did not answer. Try again later.'));
    }

    $now = ws_canvas_photo_layer_credit((string) $one['source'], $found['record']);
    $terms = array('creator' => 0, 'license' => 0, 'licenseName' => 0);

    if (!empty($found['record']['creditRequired']) || (array_intersect_key($now, $terms) != array_intersect_key((array) $one['credit'], $terms))) {
        return array('error' => lang('The author or the licence of this photo changed at its source; ask for another one.'));
    }

    return array('record' => $found['record']);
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
    $found = ws_assist_picture_photo($one, $until);

    if (isset($found['error'])) {
        return $found;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');

    // The file is named by the title.
    if (!empty($one['apart'])) {
        $found['record']['title'] = (string) $one['alt'];
    }

    $file = ws_canvas_ai_photo_as($user, function () use ($found, $folder, $user) {
        return pg_site_photos_file($found['record'], (int) $folder, $user);
    });

    if ($file === null) {
        return array('error' => lang('The photo could not be kept.'));
    }

    // The credit is kept whole; its title gives way.
    $credit = mb_substr(ws_assist_picture_credit($one), 0, 255);
    $title = mb_substr((string) $one['alt'], 0, max(0, 252 - mb_strlen($credit)));
    db_q("UPDATE files SET description = ? WHERE id = ?", array(implode(' · ', array_filter(array($title, $credit), 'strlen')), (int) $file['id']));

    return array('id' => (int) $file['id']);
}

/**
 * A made thing's file as it is now, for the person the flow runs for: there,
 * out of the Recycle Bin, open to them wherever it was moved, and a picture
 * still. Its name is told to nobody: the card has readers who may not open
 * its folder.
 *
 * @param array $one
 * @param array $user
 * @return array error, or file (id, name, folder), sum, drew (the files of 3D
 *               drawings kept at their full size just now)
 */
function ws_assist_picture_made($one, $user)
{
    $file = db_item("SELECT id, name, folder FROM files WHERE id = '" . (int) $one['file_id'] . "' LIMIT 1");

    if (!is_array($file) || pg_folder_binned((int) $file['folder'])) {
        return array('error' => lang('A picture of this change was deleted from Files. Ask the assistant for another one.'));
    }

    if (ws_assist_made_closed((int) $file['id'], $user)) {
        return array('error' => lang('A picture of this change was moved to a folder the person the flow runs for may not open.'));
    }

    // A 3D drawing whose full size was not there in time.
    if (strpos((string) db_value("SELECT doc_json FROM file_versions WHERE file_id = '" . (int) $file['id'] . "' ORDER BY version_no DESC LIMIT 1"), '"drawing3d"') !== false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
        $drew = ws_assist_drawing_settle($file, $user);
    }

    $path = pg_file_local_copy((int) $file['id']);

    if (($path === '') || !is_file($path) || !@getimagesize($path)) {
        return array('error' => lang('A file of this change is no longer a picture that can be read.'));
    }

    return array('file' => $file, 'sum' => (string) sha1_file($path), 'drew' => $drew ?? array());
}

/**
 * The file put for a picture before, when it can be used again: still in
 * that folder, its bytes as they were put, and put from the picture as it is
 * now.
 *
 * @param array|null $put    id, folder, sum (of what it was put from), bytes
 * @param int        $folder
 * @param string     $sum    what the made file holds now, '' for a photo
 * @return string its name, '' for none
 */
function ws_assist_picture_put_before($put, $folder, $sum)
{
    if (!is_array($put) || ((int) ($put['folder'] ?? 0) !== (int) $folder) || ((string) ($put['sum'] ?? '') !== (string) $sum)) {
        return '';
    }

    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $put['id'] . "' AND folder = '" . (int) $folder . "'");

    return (($name !== '') && (ws_assist_picture_sum((int) $put['id']) === (string) ($put['bytes'] ?? ''))) ? $name : '';
}

/**
 * The public files a job put for the pictures of a new record, read before
 * the record is taken back.
 *
 * @param int   $record_id forms.id
 * @param array $beside    by reference: file id => the files under its words, as
 *                         the answer gives its own
 * @return array file id => what it held when it was put (the bytes' SHA-1)
 */
function ws_assist_pictures_of_record($record_id, &$beside = array())
{
    $on = array_map('intval', (array) db_values("SELECT DISTINCT file_id FROM form_data WHERE form_id = '" . (int) $record_id . "' AND file_id > 0"));
    $job_id = $on ? (int) db_value("SELECT assist_job_id FROM ws_ai_changes WHERE record_type = 'record_new' AND action = 'create' AND record_id = '" . (int) $record_id . "' ORDER BY id DESC LIMIT 1") : 0;
    $files = array();

    foreach (($job_id > 0) ? ws_assist_picture_list($job_id) : array() as $one) {
        if (in_array((int) ($one['put']['id'] ?? 0), $on, true)) {
            $files[(int) $one['put']['id']] = (string) ($one['put']['bytes'] ?? '');
            $beside[(int) $one['put']['id']] = (array) ($one['put']['beside'] ?? array());
        }
    }

    return $files;
}

/**
 * Moves the files put for a record that was taken back to the Recycle Bin:
 * one that still holds what was put and that nothing on the site shows.
 *
 * @param array $viewer
 * @param array $files  ws_assist_pictures_of_record()
 * @param array $beside its second answer: what goes with each
 * @return string[] the names of those moved
 */
function ws_assist_pictures_take_back($viewer, $files, $beside = array())
{
    $moved = array();

    foreach ((array) $files as $id => $bytes) {
        $file = db_item("SELECT * FROM files WHERE id = '" . (int) $id . "' LIMIT 1");

        // A picture gone already leaves the files under its words.
        if (!empty($beside[$id]) && (!$file || pg_folder_binned((int) $file['folder']))) {
            $moved = array_merge($moved, ws_assist_pictures_take_back($viewer, $beside[$id]));
        }

        if (!is_array($file) || ($bytes === '') || (ws_assist_picture_sum((int) $id) !== $bytes) || pg_folder_binned((int) $file['folder']) || ws_assist_picture_on_site($file)) {
            continue;
        }

        if (ws_change_write_file($viewer, 'delete', $file, array())['ok']) {
            $moved = array_merge($moved, array((string) $file['name']), ws_assist_pictures_take_back($viewer, $beside[$id] ?? array()));
        }
    }

    return $moved;
}

/**
 * Whether anything on the site shows a file: by its id, or by its name in the
 * texts the File Manager's "Where used" reads, the records' answers, the
 * catalog's photos and the site's settings.
 *
 * @param array $file files row
 * @return bool
 */
function ws_assist_picture_on_site($file)
{
    if (pg_record_files_named(array((int) $file['id']))) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');
    $forms = pg_explorer_file_usage_name_forms((string) $file['name']);
    $likes = array_map(function ($form) {
        return '%' . escape_like($form) . '%';
    }, $forms);
    $texts = pg_explorer_file_usage_text_columns() + array('form_data' => array('data'), 'products_images_xref' => array('file_name'), 'product_groups_images_xref' => array('file_name'));

    foreach ($texts as $table => $columns) {
        $columns = array_filter($columns, function ($column) use ($table) {
            return pg_schema_has($table, $column);
        });

        if ($columns && db_value("SELECT 1 FROM " . $table . " WHERE " . pg_explorer_file_usage_like_where($columns, $likes) . " LIMIT 1")) {
            return true;
        }
    }

    // A picture setting holds the bare name.
    return in_array((string) $file['name'], array_map('strval', (array) db_item("SELECT * FROM config LIMIT 1")), true);
}

/**
 * What a file holds now.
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
 * Notes the file put for a picture in the job's list. Two presses at once:
 * the first to note its file wins, the other's is taken away again.
 *
 * @param int        $job_id
 * @param string     $id
 * @param array|null $seen    the note this press started from
 * @param int        $file_id
 * @param int        $folder
 * @param string     $sum
 * @return string the name of the one that stays, '' for none
 */
function ws_assist_picture_keep($job_id, $id, $seen, $file_id, $folder, $sum, $beside = array())
{
    $mine = array('id' => (int) $file_id, 'folder' => (int) $folder, 'sum' => (string) $sum, 'bytes' => ws_assist_picture_sum($file_id));

    foreach ($beside as $other) {
        $mine['beside'][(int) $other] = ws_assist_picture_sum((int) $other);
    }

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

    $name = ws_assist_picture_put_before($put, $folder, $sum);

    if (($put['id'] !== $mine['id']) && ($name !== '')) {
        foreach (array_merge(array((int) $file_id), array_keys($mine['beside'] ?? array())) as $other) {
            ws_assist_made_discard($other);
        }
    }

    return $name;
}

/* ---------------------------------------------------------------------------
   The card
   --------------------------------------------------------------------------- */

/**
 * What a chosen photo is called where it has no file yet. Pure but for
 * lang().
 *
 * @param array $one
 * @return string
 */
function ws_assist_picture_photo_title($one)
{
    $title = ((string) $one['title'] !== '') ? (string) $one['title'] : (string) $one['alt'];

    return ($title !== '') ? lang(array('string' => 'Photo “{var:1}”', 'vars' => $title)) : lang('Photo');
}

/**
 * Changes with the ids of their waiting pictures as words, for what lists a
 * change's values as text: a photo by its title, the made file's name where
 * the reader may open it, else "A picture".
 *
 * @param array   $viewer
 * @param array[] $rows ws_ai_changes
 * @return array[]
 */
function ws_assist_picture_worded($viewer, $rows)
{
    $lists = array();

    foreach ($rows as $row) {
        if ((int) ($row['assist_job_id'] ?? 0) > 0 && preg_match(WS_ASSIST_PICTURE_ID, (string) $row['fields'])) {
            $lists[(int) $row['assist_job_id']] = ws_assist_picture_list((int) $row['assist_job_id']);
        }
    }

    $made = array_map(function ($list) {
        return array('made' => array_values(array_filter($list, function ($one) {
            return isset($one['file_id']);
        })));
    }, $lists);
    $seen = $made ? ws_assist_made_rows($viewer, $made) : array();

    foreach ($rows as $at => $row) {
        $job_id = (int) ($row['assist_job_id'] ?? 0);

        if (!isset($lists[$job_id])) {
            continue;
        }

        // The rows stand in the order of the list.
        $titles = array_combine(array_column($made[$job_id]['made'], 'id'), array_pad(array_column($seen[$job_id] ?? array(), 'title'), count($made[$job_id]['made']), lang('A picture')))
            + array_map('ws_assist_picture_photo_title', array_diff_key($lists[$job_id], array_column($made[$job_id]['made'], null, 'id')));
        $fields = (array) json_decode((string) $row['fields'], true);

        foreach ($fields as $n => $item) {
            if (is_array($item['to'] ?? null)) {
                $fields[$n]['to'] = array_map(function ($value) use ($titles) {
                    // An upload field's file keeps its id beside the name.
                    $id = is_array($value) ? ($value['id'] ?? null) : $value;
                    $title = ws_assist_picture_is($id) ? ($titles[$id] ?? lang('A picture')) : '';

                    return ($title === '') ? $value : (is_array($value) ? array('name' => $title) + $value : $title);
                }, $item['to']);

                // A page's share picture.
                if (ws_assist_picture_is($item['to']['file'] ?? null)) {
                    $fields[$n]['to'] = array('file' => $item['to']['file'], 'name' => $fields[$n]['to']['file']) + $item['to'];
                }
            }
        }

        $rows[$at]['fields'] = (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $rows;
}
