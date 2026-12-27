<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture in a proposal of a "Complete with an assistant" flow
 * box: what the job made (m1, assist_making.php), put among the pictures of
 * a product or a product group.
 *
 * The proposal keeps the job's own short id alone. It is looked up in that
 * one job and nowhere else, and never read as a file name or an address. As
 * the change is applied (ws_change_apply()) the made file is copied into a
 * public folder, with the right of who the flow runs for, and the change
 * then names the copy, so its Undo compares and puts back as a text field's
 * does. What cannot be put leaves the proposal pending, its reason on the
 * card; a step of a chain stops the chain, as any step refused does. Loaded
 * where a job proposes, or a change of one is checked, applied or shown.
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
define('WS_ASSIST_PICTURE_ID', '/"m[1-9][0-9]{0,3}"/');

/**
 * Whether a value is written as one of a job's picture ids. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function ws_assist_picture_is($value)
{
    return is_string($value) && (preg_match('/^m[1-9][0-9]{0,3}$/D', $value) === 1);
}

/**
 * What a job made, by picture id.
 *
 * @param int $job_id
 * @return array id => the config's entry
 */
function ws_assist_picture_list($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);

    return array_column(ws_assist_made_done($config), null, 'id');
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

/** What the tools that make a picture say of putting one on a record. */
function ws_assist_picture_words()
{
    return ' To put a picture made in this job on a product or a product group, propose field images: a JSON list, the main picture first, with its id ("m1") and the file names it keeps. It becomes public only when the change is applied. A free photo cannot be put on a record yet.';
}

/** The one answer to an id that is not of this job, whatever it is. */
function ws_assist_picture_missing()
{
    return 'There is no such picture in this job. Give the id of one it made (m1). Nothing was proposed.';
}

/**
 * The values a job gives a kind's fields, its made pictures as their ids:
 * given by id, by name or by address. Asked after the gate of the field's
 * own area.
 *
 * @param array  $job
 * @param string $type
 * @param array  $fields field => value
 * @return array error, or fields
 */
function ws_assist_picture_fields($job, $type, $fields)
{
    $kind = ws_change_types()[$type] ?? array();
    $made = null;

    foreach ((array) $fields as $name => $value) {
        $field = ws_change_field($kind, (string) $name);
        $alone = is_string($value) ? trim($value) : '';

        if (($field[0] ?? '') !== 'images') {
            // An id written into a text would be put there as the letters it is.
            if ($field && ws_assist_picture_is($alone) && isset(ws_assist_picture_list((int) $job['id'])[$alone])) {
                return array('error' => $name . ' takes no picture, so ' . $alone . ' was not put there. Nothing was proposed.');
            }

            continue;
        }

        if (is_string($value)) {
            $read = (($alone !== '') && in_array($alone[0], array('[', '{'), true)) ? json_decode($alone, true) : null;
            $value = is_array($read) ? $read : preg_split('/\s*[\r\n,]\s*/', $alone, -1, PREG_SPLIT_NO_EMPTY);
        }

        $value = is_array($value) ? (isset($value['source']) ? array($value) : array_values($value)) : array($value);

        if (count($value) > (int) $field[1][0]) {
            return array('error' => $name . ': at most ' . (int) $field[1][0] . ' pictures, and this gives ' . count($value) . '. Leave some out. Nothing was proposed.');
        }

        // What it made and the person the flow runs for may open now.
        if ($made === null) {
            $actor = ws_ai_viewer((int) $job['actor_id']);
            $made = array_column(array_filter(ws_assist_picture_list((int) $job['id']), function ($one) use ($actor) {
                return $actor && !pg_file_refused((int) $one['file_id'], $actor);
            }), 'name', 'id');
        }

        foreach ($value as $at => $part) {
            if (is_array($part) && isset($part['source'])) {
                return array('error' => 'A photo is not a picture of the file manager you may use: a free photo cannot be put on a record yet. Nothing was proposed.');
            }

            $part = is_scalar($part) ? trim((string) $part) : '';
            // A made file by the name or the address the job was told.
            $own = ($part !== '') ? array_search(rawurldecode(basename((string) parse_url($part, PHP_URL_PATH))), $made, true) : false;

            // The same words for an id of another job and for one of none.
            if (($part === '') || (ws_assist_picture_is($part) && !isset($made[$part]))) {
                return array('error' => ws_assist_picture_missing());
            }

            $value[$at] = ($own !== false) ? (string) $own : $part;
        }

        $fields[$name] = array_values(array_unique($value));
    }

    return array('fields' => $fields);
}

/**
 * The arguments of propose_change with its pictures as the job's ids: of its
 * one field, of its fields together and of every step of a chain.
 *
 * @param array $job
 * @param array $args
 * @return array the arguments, or error
 */
function ws_assist_picture_args($job, $args)
{
    if (!empty($args['chain'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
        $args['chain'] = ws_ai_chain_steps($args['chain']);

        foreach ($args['chain'] as $at => $step) {
            $read = ws_assist_picture_fields($job, $step['type'], $step['fields']);

            if (isset($read['error'])) {
                return array('error' => 'chain[' . $at . ']: ' . $read['error']);
            }

            $args['chain'][$at]['fields'] = $read['fields'];
        }

        return $args;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    $sent = ws_ai_fields_sent($args);
    $read = ws_assist_picture_fields($job, strtolower(trim((string) ($args['type'] ?? ''))), (array) $sent);

    if (isset($read['error'])) {
        return $read;
    }

    // Written back only where a picture was read, in the shape it came.
    if ($read['fields'] !== (array) $sent) {
        $single = (count($read['fields']) === 1) && empty($args['fields']);
        $args = ($single ? array('value' => reset($read['fields'])) : array('fields' => $read['fields'], 'field' => '', 'value' => '')) + $args;
    }

    return $args;
}

/* ---------------------------------------------------------------------------
   Putting them as the change is applied
   --------------------------------------------------------------------------- */

/**
 * The made pictures of a job's change put into a public folder, before the
 * change is written: every id among its pictures becomes a file's name. The
 * file put is noted in the job's list, so another proposal with the same
 * picture uses it again.
 *
 * @param array $viewer the person the change is applied for
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): fields, values
 * @return array|null null for a change that names none; error (why it is not
 *                    put); or fields, values, said (one line naming them)
 */
function ws_assist_pictures_lay($viewer, $change, $laid)
{
    $fields = (array) $laid['fields'];
    $values = (array) $laid['values'];
    $kind = ws_change_types()[(string) $change['record_type']] ?? array();
    $user = null;
    $said = array();

    foreach ($fields as $at => $item) {
        $name = (string) ($item['name'] ?? '');
        $ids = ((ws_change_field($kind, $name)[0] ?? '') === 'images') ? array_filter((array) ($values[$name] ?? array()), 'ws_assist_picture_is') : array();
        $put = array();

        foreach ($ids as $id) {
            $user = $user ?? pg_load_user_row((int) $viewer['id']);
            $one = is_array($user) ? ws_assist_picture_put((int) $change['assist_job_id'], $id, $user) : array('error' => lang('The person the flow runs for is gone.'));

            if (isset($one['error'])) {
                return $one;
            }

            $put[$id] = $one['name'];
            $said[] = $one['name'];
        }

        if ($put) {
            $values[$name] = array_values(array_unique(array_map(function ($value) use ($put) {
                return $put[$value] ?? $value;
            }, (array) $values[$name])));
            $fields[$at]['to'] = $values[$name];
        }
    }

    return !$said ? null : array('fields' => $fields, 'values' => $values,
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
 * One made picture as a public file, in the folder a talk's picture goes to.
 *
 * @param int    $job_id
 * @param string $id   m1
 * @param array  $user pg_load_user_row() of who the flow runs for
 * @return array error, or name
 */
function ws_assist_picture_put($job_id, $id, $user)
{
    $one = ws_assist_picture_list($job_id)[$id] ?? null;
    $source = $one ? ws_assist_picture_made($one, $user) : array('error' => lang('A picture of this change is no longer there.'));

    if (isset($source['error'])) {
        return $source;
    }

    $folder = ws_talk_picture_folder($user);

    if (!$folder['ok']) {
        return array('error' => $folder['error']);
    }

    $seen = $one['put'] ?? null;
    $name = ws_assist_picture_put_before($seen, $folder['folder'], $source['sum']);

    if ($name === '') {
        $made = ws_talk_picture_copied($source['file'], $folder['folder'], $user);

        if (isset($made['error'])) {
            return $made;
        }

        $name = ws_assist_picture_keep($job_id, $id, $seen, (int) $made['id'], $folder['folder'], $source['sum']);
        ws_change_log(lang(array('string' => 'file ({var:1}) was added with a picture of a flow\'s assistant', 'vars' => array($name))));
    }

    return ($name !== '') ? array('name' => $name) : array('error' => lang('The picture could not be added.'));
}

/**
 * A made thing's file as it is now, for the person the flow runs for: there,
 * out of the Recycle Bin, open to them wherever it was moved, and a picture
 * still. Its name is told to nobody: the card has readers who may not open
 * its folder.
 *
 * @param array $one
 * @param array $user
 * @return array error, or file (id, name, folder), sum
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

    return array('file' => $file, 'sum' => (string) sha1_file($path));
}

/**
 * The file put for a picture before, when it can be used again: still in
 * that folder, its bytes as they were put, and put from the picture as it is
 * now.
 *
 * @param array|null $put    id, folder, sum (of what it was put from), bytes
 * @param int        $folder
 * @param string     $sum    what the made file holds now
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
function ws_assist_picture_keep($job_id, $id, $seen, $file_id, $folder, $sum)
{
    $mine = array('id' => (int) $file_id, 'folder' => (int) $folder, 'sum' => (string) $sum, 'bytes' => ws_assist_picture_sum($file_id));
    $put = $mine;

    ws_assist_config_change((int) $job_id, function ($config) use ($id, $seen, $mine, &$put) {
        $put = $mine;

        foreach ((array) ($config['made'] ?? array()) as $at => $one) {
            if ((string) ($one['id'] ?? '') === $id) {
                $other = $one['put'] ?? null;
                $put = (is_array($other) && ($other !== $seen) && ($other['folder'] === $mine['folder']) && ($other['sum'] === $mine['sum'])) ? $other : $mine;
                $config['made'][$at]['put'] = $put;
            }
        }

        return $config;
    });

    $name = ws_assist_picture_put_before($put, $folder, $sum);

    if (($put['id'] !== $mine['id']) && ($name !== '')) {
        ws_assist_made_discard($file_id);
    }

    return $name;
}

/* ---------------------------------------------------------------------------
   The card
   --------------------------------------------------------------------------- */

/**
 * Changes with the ids of their waiting pictures as words, for what lists a
 * change's values as text: the made file's name where the reader may open
 * it, else "A picture".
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
            $lists[(int) $row['assist_job_id']] = array('made' => array_values(ws_assist_picture_list((int) $row['assist_job_id'])));
        }
    }

    $seen = $lists ? ws_assist_made_rows($viewer, $lists) : array();

    foreach ($rows as $at => $row) {
        $job_id = (int) ($row['assist_job_id'] ?? 0);

        if (!isset($lists[$job_id])) {
            continue;
        }

        // The rows stand in the order of the list.
        $titles = array_combine(array_column($lists[$job_id]['made'], 'id'), array_pad(array_column($seen[$job_id] ?? array(), 'title'), count($lists[$job_id]['made']), lang('A picture')));
        $fields = (array) json_decode((string) $row['fields'], true);

        foreach ($fields as $n => $item) {
            if (is_array($item['to'] ?? null)) {
                $fields[$n]['to'] = array_map(function ($value) use ($titles) {
                    return ws_assist_picture_is($value) ? ($titles[$value] ?? lang('A picture')) : $value;
                }, $item['to']);
            }
        }

        $rows[$at]['fields'] = (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $rows;
}
