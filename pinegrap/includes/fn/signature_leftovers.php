<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The signature drawings no record points at: found on the click from the
 * Tools row of Site Settings, Maintenance scan, and moved to the Recycle Bin
 * there. Nothing here runs by itself.
 *
 * Only a file the site itself wrote for a signature on a form is looked at,
 * told by the name pg_signature_file_name() gives it. It counts as left
 * behind when its submitted form is gone and nothing in the database or in
 * the site's own layouts and design files holds its id or its name. In
 * doubt it is not offered: a table that cannot be read offers nothing.
 *
 * Pure: pg_signature_left_record(), pg_signature_left_names(),
 * pg_signature_left_columns(), pg_signature_left_filter(),
 * pg_signature_left_key(), pg_signature_left_answer() but for lang().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Shown and moved in one press.
if (!defined('PG_SIGNATURE_LEFT_BATCH')) {
    define('PG_SIGNATURE_LEFT_BATCH', 100);
}

// A drawing is written before the rows that name it, so a new one is no
// leftover yet.
if (!defined('PG_SIGNATURE_LEFT_KEEP_SECONDS')) {
    define('PG_SIGNATURE_LEFT_KEEP_SECONDS', 86400);
}

/**
 * The submitted form a drawing was written for, read from the name the site
 * gave it; 0 for any other file name.
 *
 * @param string $name
 * @return int
 */
function pg_signature_left_record($name)
{
    return (preg_match('/^signature_(\d+)_\d+_[0-9a-f]{16}\.png$/D', (string) $name, $match) === 1) ? (int) $match[1] : 0;
}

/**
 * The drawings' names a text writes, each once.
 *
 * @param string $text
 * @return string[] lower case
 */
function pg_signature_left_names($text)
{
    preg_match_all('/signature_\d+_\d+_[0-9a-f]{16}\.png/i', (string) $text, $match);

    return array_values(array_unique(array_map('strtolower', $match[0])));
}

/**
 * The tables whose rows are no use of a file: the file's own row and earlier
 * versions, and the logs, which tell what happened to it.
 *
 * @return string[]
 */
function pg_signature_left_no_use_tables()
{
    return array('files', 'file_versions', 'log', 'audit_log', 'perf_log', 'api_request_log', 'not_found_log', 'waf_log', 'visitors',
        'visitor_content_hourly', 'visitor_stats_hourly', 'visitor_stats_daily', 'visitor_texts');
}

/**
 * Where a file's id or name can stand, from the database's own column list,
 * so a table added later is asked without being named here.
 *
 * @param array $rows table_name, column_name, data_type, length
 * @return array ids (table => columns holding one id), lists (table =>
 *               columns holding a comma list), texts (table => column =>
 *               whether REGEXP reads it, false for a binary column)
 */
function pg_signature_left_columns(array $rows)
{
    $out = array('ids' => array(), 'lists' => array(), 'texts' => array());
    $no_use = pg_signature_left_no_use_tables();

    foreach ($rows as $row) {
        $table = (string) $row['table_name'];
        $column = (string) $row['column_name'];
        $type = strtolower((string) $row['data_type']);

        if (in_array($table, $no_use, true)) {
            continue;
        }

        if (preg_match('/(^|_)file_id$/i', $column) === 1) {
            $out['ids'][$table][] = $column;
        } elseif (preg_match('/(^|_)file_ids$/i', $column) === 1) {
            $out['lists'][$table][] = $column;
        }

        // The shortest name a drawing can have is 34 characters.
        if (($type === 'json') || ((int) $row['length'] >= 34)) {
            $out['texts'][$table][$column] = (strpos($type, 'blob') === false) && (strpos($type, 'binary') === false);
        }
    }

    return $out;
}

/**
 * The drawings nothing points at, of the ones looked at.
 *
 * @param array    $files   files rows: id, name
 * @param int[]    $records the submitted forms that are there
 * @param int[]    $ids     file ids something holds
 * @param string[] $names   file names something writes
 * @return array the rows left behind
 */
function pg_signature_left_filter(array $files, array $records, array $ids, array $names)
{
    $records = array_flip(array_map('intval', $records));
    $ids = array_flip(array_map('intval', $ids));
    $names = array_flip(array_map('strtolower', $names));
    $left = array();

    foreach ($files as $file) {
        $record = pg_signature_left_record($file['name']);

        if (($record > 0) && !isset($records[$record]) && !isset($ids[(int) $file['id']]) && !isset($names[strtolower((string) $file['name'])])) {
            $left[] = $file;
        }
    }

    return $left;
}

/**
 * Whether the site holds any drawing a form's signature was written to: the
 * tool's line is drawn only then. One look by the start of the name, for a
 * screen that is only being opened.
 *
 * @return bool
 */
function pg_signature_left_any()
{
    return (int) db_value("SELECT 1 FROM files WHERE (name LIKE 'signature\\_%') AND (attachment = '1') AND (design = '0') LIMIT 1") === 1;
}

/**
 * The rows of a query, or null when it failed: a failed read must never look
 * like a file nobody names.
 *
 * @param string $sql
 * @return array|null
 */
function _pg_signature_left_rows($sql)
{
    $result = db_q($sql);

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * Every drawing left behind now, read afresh.
 *
 * @return array files (id, name, size), error (the place that could not be
 *               read, '' for none: then no file is given)
 */
function pg_signature_left_read()
{
    $fail = function ($place) {
        return array('files' => array(), 'error' => (string) $place);
    };

    $rows = _pg_signature_left_rows("SELECT id, name, size, folder FROM files
        WHERE (name LIKE 'signature\\_%') AND (type = 'png') AND (attachment = '1') AND (design = '0')
            AND (timestamp < '" . (time() - PG_SIGNATURE_LEFT_KEEP_SECONDS) . "')
        ORDER BY id");

    if ($rows === null) {
        return $fail('files');
    }

    $files = array();
    $records = array();
    $binned = array_map('intval', pg_recycle_bin_folder_ids());

    foreach ($rows as $row) {
        $record = pg_signature_left_record($row['name']);

        // A folder in the bin keeps its files' names: they are deleted already.
        if (($record > 0) && !in_array((int) $row['folder'], $binned, true)) {
            $files[] = $row;
            $records[$record] = $record;
        }
    }

    if (!$files) {
        return array('files' => array(), 'error' => '');
    }

    $there = array();

    foreach (array_chunk($records, 500) as $chunk) {
        $found = _pg_signature_left_rows("SELECT id FROM forms WHERE id IN (" . implode(',', $chunk) . ")");

        if ($found === null) {
            return $fail('forms');
        }

        $there = array_merge($there, array_column($found, 'id'));
    }

    // The columns are read whole only for what is still in question.
    $files = pg_signature_left_filter($files, $there, array(), array());

    if (!$files) {
        return array('files' => array(), 'error' => '');
    }

    // Two reads, not a join of the two: for a join, MariaDB opens the tables of
    // every database the account can see.
    $base_tables = _pg_signature_left_rows("SELECT TABLE_NAME AS table_name FROM information_schema.TABLES
        WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_TYPE = 'BASE TABLE')");
    $schema = _pg_signature_left_rows("SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, DATA_TYPE AS data_type, CHARACTER_MAXIMUM_LENGTH AS length
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        ORDER BY TABLE_NAME, ORDINAL_POSITION");

    if (!$base_tables || !$schema) {
        return $fail('information_schema');
    }

    $base_tables = array_column($base_tables, 'table_name', 'table_name');
    $schema = array_filter($schema, function ($row) use ($base_tables) {
        return isset($base_tables[$row['table_name']]);
    });

    $columns = pg_signature_left_columns($schema);
    $ids = array();

    foreach (array_chunk(array_map('intval', array_column($files, 'id')), 500) as $chunk) {
        // Quoted: a VARCHAR column is compared as the string it holds.
        $in = "'" . implode("','", $chunk) . "'";

        foreach ($columns['ids'] as $table => $names) {
            foreach ($names as $column) {
                $found = _pg_signature_left_rows("SELECT DISTINCT `" . $column . "` AS id FROM `" . $table . "` WHERE `" . $column . "` IN (" . $in . ")");

                if ($found === null) {
                    return $fail($table);
                }

                $ids = array_merge($ids, array_column($found, 'id'));
            }
        }

        // The comma lists, and a record's History, which writes the id into
        // a text ({"file_id":12}).
        $regexp = pg_record_file_id_list_regexp($chunk);

        foreach (array_merge_recursive($columns['lists'], pg_record_file_id_list_uses()) as $table => $names) {
            foreach (array_unique($names) as $column) {
                if (!pg_schema_has($table, $column)) {
                    continue;
                }

                $found = _pg_signature_left_rows("SELECT `" . $column . "` AS list FROM `" . $table . "` WHERE `" . $column . "` REGEXP '" . $regexp . "'");

                if ($found === null) {
                    return $fail($table);
                }

                foreach ($found as $row) {
                    $ids = array_merge($ids, pg_record_file_id_list_ids($row['list']));
                }
            }
        }

        if (pg_schema_has('record_revisions', 'values_json')) {
            $found = _pg_signature_left_rows("SELECT values_json FROM record_revisions WHERE values_json REGEXP '\"file_id\":(" . implode('|', $chunk) . ")[^0-9]'");

            if ($found === null) {
                return $fail('record_revisions');
            }

            $ids = array_merge($ids, pg_record_revision_file_ids(array_column($found, 'values_json')));
        }
    }

    $files = pg_signature_left_filter($files, array(), $ids, array());

    if (!$files) {
        return array('files' => array(), 'error' => '');
    }

    $written = array();

    foreach ($columns['texts'] as $table => $names) {
        $where = array();

        foreach ($names as $column => $regexp) {
            $where[] = "(`" . $column . "` LIKE '%signature\\_%'" . ($regexp ? " AND `" . $column . "` REGEXP 'signature_[0-9]+_[0-9]+_[0-9a-fA-F]{16}'" : '') . ")";
        }

        $found = _pg_signature_left_rows("SELECT `" . implode('`, `', array_keys($names)) . "` FROM `" . $table . "` WHERE " . implode(' OR ', $where));

        if ($found === null) {
            return $fail($table);
        }

        foreach ($found as $row) {
            $written = array_merge($written, pg_signature_left_names(implode("\n", $row)));
        }
    }

    foreach (pg_signature_left_site_files() as $path) {
        $text = @file_get_contents($path);

        if ($text === false) {
            return $fail(basename($path));
        }

        $written = array_merge($written, pg_signature_left_names($text));
    }

    return array('files' => pg_signature_left_filter($files, array(), array(), $written), 'error' => '');
}

/**
 * The files on disk that can write a drawing's name: the pages' written
 * layouts and the design's text files.
 *
 * @return string[] paths
 */
function pg_signature_left_site_files()
{
    $paths = array();

    if (defined('LAYOUT_DIRECTORY_PATH')) {
        foreach ((array) glob(LAYOUT_DIRECTORY_PATH . '/*.php') as $path) {
            $paths[] = $path;
        }
    }

    foreach (db_values("SELECT name FROM files WHERE (design = '1') AND (type IN ('css', 'js', 'html', 'htm', 'svg', 'json', 'xml', 'txt'))") as $name) {
        $path = pg_file_reader_path($name);

        if (($path !== '') && is_file($path)) {
            $paths[] = $path;
        }
    }

    return $paths;
}

/**
 * The key of a list: the drawings in it. The button sends the key of the
 * list the person saw, and another list moves nothing.
 *
 * @param array $files
 * @return string
 */
function pg_signature_left_key(array $files)
{
    $names = array_column($files, 'name');
    sort($names, SORT_STRING);

    return sha1(implode("\n", $names));
}

// "1 signature drawing", "12 signature drawings".
function pg_signature_left_count_text($count)
{
    return ((int) $count === 1) ? lang('1 signature drawing') : lang(array('string' => '{var:1} signature drawings', 'vars' => pg_format_number((int) $count, 0)));
}

/**
 * The answer of api.php signature_left_list: the number and the list opened
 * under the tool's line, in Clean Up's shape (pg_clean_up_list_html()): the
 * first batch with one button that asks first.
 *
 * @param array $read pg_signature_left_read()
 * @return array status, count, html
 */
function pg_signature_left_answer(array $read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

    $files = ($read['error'] === '') ? $read['files'] : array();
    $count = count($files);
    $said = '
                    <div class="pg-card-inner-row d-block pg-text-2" data-pg-clean-up-said role="status" hidden></div>';

    if ($count === 0) {
        $line = ($read['error'] !== '')
            ? lang(array('string' => 'Not everything could be read ({var:1}), so no drawing is offered. Try again, and repair the table under Database table scan if it stays.', 'vars' => array($read['error'])))
            : lang('No signature drawing is left behind.');

        return array('status' => 'success', 'count' => 0, 'html' => '
                <div class="pg-card-inner mt-3" data-pg-clean-up-list>
                    <div class="pg-card-inner-row pg-text-2">' . h($line) . '</div>' . $said . '
                </div>');
    }

    $batch = array_slice($files, 0, PG_SIGNATURE_LEFT_BATCH);
    $rows = '';

    foreach ($batch as $file) {
        $rows .= pg_clean_up_list_row('draw', (string) $file['name']);
    }

    $shown = count($batch);
    $foot = ($count > $shown)
        ? lang(array('string' => 'The first {var:1} of {var:2}: press again for the next ones.', 'vars' => array(pg_format_number($shown, 0), pg_format_number($count, 0))))
        : lang('They go to the Recycle Bin.');
    $label = ($shown === 1) ? lang('Delete 1 item') : lang(array('string' => 'Delete {var:1} items', 'vars' => pg_format_number($shown, 0)));
    $confirm = lang(array('string' => 'Move what is listed ({var:1}) to the Recycle Bin? You can restore it there until the bin is emptied.', 'vars' => array(pg_signature_left_count_text($shown))));

    return array('status' => 'success', 'count' => $count, 'html' => '
                <div class="pg-card-inner mt-3" data-pg-clean-up-list>
                    <div class="pg-card-inner-row justify-content-between"><span class="pg-field-label">' . h(lang('Left behind')) . '</span><span class="pg-text-meta">' . h(pg_signature_left_count_text($count)) . '</span></div>
                    <div class="pg-card-inner-row d-block">
                        <div class="pg-clean-up-box">
                            <ul class="list-group bg-reset font-monospace text-break mb-0">' . $rows . '
                            </ul>
                        </div>
                    </div>
                    <div class="pg-card-inner-row flex-wrap justify-content-between">
                        <span class="pg-text-meta">' . h($foot) . '</span>
                        <button type="button" class="pg-button pg-button-danger pg-button-sm no-submit" data-pg-clean-up-run data-pg-run-action="signature_left_run" data-pg-clean-up-key="' . h(pg_signature_left_key($files)) . '" data-confirm-content="' . h($confirm) . '"><i class="bi bi-trash3" aria-hidden="true"></i><span class="pg-btn-label">' . h($label) . '</span></button>
                    </div>' . $said . '
                </div>');
}

/**
 * Moves the list's first batch to the Recycle Bin. Everything is read again
 * first: a drawing something points at by now is no longer in the list, and
 * a list other than the one shown moves nothing.
 *
 * @param string $key  pg_signature_left_key() of the list shown
 * @param array  $user the user who pressed
 * @return array moved (int), failed (names), changed (bool)
 */
function pg_signature_left_delete($key, array $user)
{
    $result = array('moved' => 0, 'failed' => array(), 'changed' => false);
    $read = pg_signature_left_read();

    if (($read['error'] !== '') || !hash_equals(pg_signature_left_key($read['files']), (string) $key)) {
        $result['changed'] = true;

        return $result;
    }

    // The File Manager's own delete, whole: the first file ever binned makes
    // the bin's folder.
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    foreach (array_slice($read['files'], 0, PG_SIGNATURE_LEFT_BATCH) as $file) {
        $binned = pg_recycle_file((int) $file['id'], $user);

        if ($binned['status'] === 'binned') {
            $result['moved']++;
        } else {
            $result['failed'][] = (string) $file['name'];
        }
    }

    if ($result['moved'] > 0) {
        log_activity(lang(array('string' => '{var:1} no record pointed at moved to the Recycle Bin', 'vars' => array(pg_signature_left_count_text($result['moved'])))), $_SESSION['sessionusername'] ?? '');
    }

    return $result;
}

/**
 * What a delete says, under the list.
 *
 * @param array $result pg_signature_left_delete()
 * @return array ok, message, warning ('' for none)
 */
function pg_signature_left_said(array $result)
{
    if ($result['changed']) {
        return array('ok' => false, 'message' => lang('The list changed since it was shown, so nothing was deleted. Check the list below and delete again.'), 'warning' => '');
    }

    return array(
        'ok'      => !$result['failed'],
        'message' => ($result['moved'] > 0) ? lang(array('string' => 'Moved to the Recycle Bin: {var:1}.', 'vars' => array(pg_signature_left_count_text($result['moved'])))) : '',
        'warning' => $result['failed'] ? lang(array('string' => 'These could not be moved: {var:1}', 'vars' => array(implode(', ', $result['failed'])))) : '',
    );
}
