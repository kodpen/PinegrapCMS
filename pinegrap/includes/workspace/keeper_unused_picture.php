<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture a run of the Site keeper made for an article which
 * was then refused, or dismissed by a person. A run that has nothing else to
 * show changed nothing, and the picture no record uses is moved to the
 * Recycle Bin, whatever became of the run's other articles. One a
 * person touched, one anything shows and one a waiting card offers stay. A
 * person's flow box keeps all it made.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');

/** Seconds between a file's own time and the moment its job noted it. */
define('WS_KEEPER_PICTURE_NOTED', 30);

/** The outcomes of a run whose dismissed articles lose their pictures. */
define('WS_KEEPER_PICTURE_OUTCOMES', array('rejected', 'changed', 'question'));

/**
 * Did a run only draw pictures for a new record that was refused? A duty
 * asked for a picture alone proposes no record, so nothing of it is refused.
 * Pure.
 *
 * @param array   $config the job's, decoded
 * @param array[] $lines  ws_assist_log_lines()
 * @param array   $counts ws_assist_counts()
 * @return bool
 */
function ws_keeper_run_unused($config, $lines, $counts)
{
    $made = ws_assist_made_done($config);

    if (!$made || ((int) $counts['proposed'] > 0) || ((int) $counts['applied'] > 0) || array_diff(array_column($made, 'kind'), array('picture'))
        || ws_assist_made_done($config, 'live_pages') || ws_assist_made_done($config, 'posts') || !empty($config['live_edits'])) {
        return false;
    }

    if (!empty($config['record_refused'])) {
        return true;
    }

    foreach ((array) $lines as $line) {
        $why = (string) ($line['values']['why'] ?? '');

        // An article on a subject the site has or without a fact, a new
        // record that rests on nothing read, a proposal that waits already or found no room.
        if ((((string) $line['kind'] === 'refused') && (in_array($why, array('twin', 'factless'), true) || in_array((string) ($line['values']['record_type'] ?? ''), array('record_new', 'product_new'), true)))
            || (((string) $line['kind'] === 'not_done') && in_array($why, array('full', 'waits'), true))) {
            return true;
        }
    }

    return false;
}

/**
 * The pictures of an ended run no record took: all of one that changed
 * nothing, else those offered by a dismissed proposal and by no other. A run
 * cut short or failed keeps its own: its next try takes them along. Pure.
 *
 * @param array   $config  the job's, decoded
 * @param array[] $changes the job's changes: status, fields
 * @param string  $outcome ws_assist_outcome()
 * @return array[] entries of the job's list
 */
function ws_keeper_pictures_unused($config, $changes, $outcome)
{
    $offered = array();
    $taken = array();

    foreach ((array) $changes as $change) {
        foreach ((array) json_decode((string) $change['fields'], true) as $field) {
            // An applied one names the public files; the job's own ids are in put.
            foreach (((string) ($field['name'] ?? '') === 'files') ? array_merge(array_values((array) ($field['to'] ?? array())), (array) ($field['put'] ?? array())) : array() as $one) {
                $id = is_array($one) ? (string) ($one['id'] ?? '') : '';
                $offered[$id] = true;

                if ((string) $change['status'] !== 'dismissed') {
                    $taken[$id] = true;
                }
            }
        }
    }

    return array_values(array_filter(ws_assist_made_done($config), function ($one) use ($outcome, $offered, $taken) {
        $id = (string) $one['id'];

        return ((string) ($one['kind'] ?? '') === 'picture') && !isset($taken[$id])
            && (($outcome === 'nothing') || (in_array($outcome, WS_KEEPER_PICTURE_OUTCOMES, true) && isset($offered[$id])));
    }));
}

/**
 * Whether a made picture is still as the run left it: its name, its folder,
 * its bytes. Pure.
 *
 * @param array      $one    an entry of the job's list
 * @param array|null $file   files row
 * @param int        $folder where the job saves
 * @return bool
 */
function ws_keeper_picture_own($one, $file, $folder)
{
    return is_array($file) && pg_user_id_is_keeper($file['user']) && ((int) $folder > 0) && ((int) $file['folder'] === (int) $folder)
        && ((string) $file['name'] === (string) $one['name']) && ((int) $file['timestamp'] <= (int) $one['time'] + WS_KEEPER_PICTURE_NOTED);
}

/**
 * Whether the Workspace or an order holds a picture: a tag, a proof, a text
 * that names it, or a change of any job that waits for a person. A row that
 * holds it by its id is asked with the site (ws_assist_picture_on_site()).
 *
 * @param array $file files row
 * @return bool
 */
function ws_keeper_picture_held($file)
{
    $id = (int) $file['id'];

    if (db_value("SELECT 1 FROM ws_refs WHERE ref_type = 'file' AND ref_id = '" . $id . "' LIMIT 1")
        || (pg_schema_has('order_item_proofs', 'file_id') && db_value("SELECT 1 FROM order_item_proofs WHERE file_id = '" . $id . "' LIMIT 1"))
        || db_value("SELECT 1 FROM ws_ai_changes WHERE status = 'pending' AND (fields LIKE '%" . e(escape_like((string) $file['name'])) . "%'
            OR fields REGEXP '\"(id|file_id)\":\"?" . $id . "[^0-9]') LIMIT 1")) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');
    $likes = array_map(function ($form) {
        return '%' . escape_like($form) . '%';
    }, pg_explorer_file_usage_name_forms((string) $file['name']));

    // A locked note and a task in the bin count too: nothing of them is
    // shown, and a restore brings the task back.
    foreach (array('ws_notes' => 'body', 'ws_tasks' => 'description', 'ws_wtable_rows' => 'cells', 'ws_messages' => 'body') as $table => $column) {
        if (pg_schema_has($table, $column) && db_value("SELECT 1 FROM " . $table . " WHERE " . pg_explorer_file_usage_like_where(array($column), $likes) . " LIMIT 1")) {
            return true;
        }
    }

    return false;
}

/**
 * Moves the pictures an ended run of the Site keeper left unused to the
 * Recycle Bin.
 *
 * @param array  $job     ws_assist_jobs
 * @param string $outcome ws_assist_outcome()
 * @return string[] the names of those moved
 */
function ws_keeper_pictures_clear($job, $outcome)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0) || (($outcome !== 'nothing') && !in_array($outcome, WS_KEEPER_PICTURE_OUTCOMES, true))) {
        return array();
    }

    $config = json_decode((string) $job['config'], true);
    $unused = ws_keeper_pictures_unused($config, (array) db_items("SELECT status, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "'"), $outcome);

    if (!$unused) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    $keeper = ws_ai_viewer((int) $job['actor_id']);
    $folder = (int) ws_assist_job_settings($job)['made_folder_id'];
    // The report channel's own folder, where the box chose none.
    $folder = ($folder > 0) ? $folder : (int) (ws_channel((int) $job['channel_id'])['folder_id'] ?? 0);
    $moved = array();

    foreach ($keeper ? $unused : array() as $one) {
        $file = db_item("SELECT * FROM files WHERE id = '" . (int) $one['file_id'] . "' LIMIT 1");

        if (!ws_keeper_picture_own($one, $file, $folder) || ws_keeper_picture_held($file) || ws_assist_picture_on_site($file)) {
            continue;
        }

        if (ws_change_write_file($keeper, 'delete', $file, array())['ok']) {
            $moved[] = (string) $file['name'];
        }
    }

    return $moved;
}
