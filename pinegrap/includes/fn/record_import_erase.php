<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files an import of corrected records keeps
 * (includes/fn/record_import.php) and an erasure of a person's data: the
 * person's records leave every plan and restore file, by record id, and the
 * others in them can still be put back.
 *
 * What a file holds of a person without a record's id (the new lines and the
 * lines left out) is not searched for: it goes whole. So a preview made
 * before an erasure can no longer be confirmed, and a run that was cut in
 * between adds no more of its new lines.
 *
 * Called by pg_privacy_erase_run() for its entry 'record_imports', so by
 * the erasure of a person and by the retention rules that delete records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');

/**
 * Takes records out of every file the imports keep, or counts the runs that
 * hold one of them.
 *
 * @param array $form_ids forms.id of the records erased or blanked
 * @param bool  $apply    false only counts
 * @return int runs that hold one of the records
 */
function pg_record_import_erase(array $form_ids, $apply)
{
    $ids = array_fill_keys(array_filter(array_map('intval', $form_ids)), true);
    $tokens = pg_record_import_tokens();
    $held = 0;

    // Before the first file is touched: a preview being made at this moment
    // sees it when it ends, and a write in progress stops at its next record.
    if ($apply && is_dir(PG_FUNCTIONS_DIR . '/data/record_imports')) {
        pg_file_write_whole(PG_FUNCTIONS_DIR . '/data/record_imports/erased', (string) time());
    }

    foreach ($tokens as $token) {
        $holds = $ids && array_intersect_key(pg_record_import_plan_ids($token), $ids);
        $held += $holds ? 1 : 0;

        if ($apply) {
            pg_record_import_erase_run($token, $ids);
        }
    }

    return $held;
}

/**
 * The records a run's plan changes, as id => true. Read once for a file that
 * stays as it is: a retention rule asks again for each record it deletes.
 *
 * @param string $token
 * @return array
 */
function pg_record_import_plan_ids($token)
{
    static $read = array();

    $path = pg_record_import_path($token, 'plan');
    clearstatcache();
    $stamp = is_file($path) ? fileinode($path) . ':' . filemtime($path) . ':' . filesize($path) : '';

    if (($stamp === '') || (($read[$token][0] ?? '') !== $stamp)) {
        $ids = array();
        $handle = ($stamp !== '') ? @fopen($path, 'rb') : false;

        while ($handle && (($text = fgets($handle)) !== false)) {
            if (preg_match('/^\{"kind":"change","line":\d+,"key":"(?:[^"\\\\]|\\\\.)*+","id":(\d+)/', $text, $match) === 1) {
                $ids[(int) $match[1]] = true;
            }
        }

        if ($handle) {
            fclose($handle);
        }

        $read[$token] = array($stamp, $ids);
    }

    return $read[$token][1];
}

/**
 * One run of pg_record_import_erase(). What cannot be rewritten is removed:
 * a full disk must not keep a person's data.
 *
 * @param string $token
 * @param array  $ids forms.id => true
 * @return void
 */
function pg_record_import_erase_run($token, array $ids)
{
    $lock = 'pg_record_import_' . $token;
    $locked = ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 45)") === 1);
    $state = pg_record_import_state_read($token);

    if ($state && ($state['status'] === 'preview')) {
        // Its state stays, so that the screen can say why it is gone.
        foreach (array('plan', 'csv', 'csv.new', 'skipped') as $part) {
            pg_record_import_part_delete($token, $part);
        }
    } elseif (!$locked || !$state || !pg_record_import_erase_files($token, $state, $ids)) {
        pg_record_import_delete($token);
    }

    if ($locked) {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Rewrites the plan, the skipped list and the state of a confirmed run
 * without the records and without the lines that name no record. The restore
 * file is removed when it held one of them and made again when somebody asks
 * for it; one downloaded before is still known by its content and puts back
 * what the plan has left.
 *
 * @param string $token
 * @param array  $state
 * @param array  $ids forms.id => true
 * @return bool false when a file could not be written
 */
function pg_record_import_erase_files($token, array $state, array $ids)
{
    $path = pg_record_import_path($token, 'plan');

    // A run whose records were all erased has no plan left.
    if (!is_file($path)) {
        return !empty($state['erased']);
    }

    $skipped = pg_record_import_skipped_ids($token);
    $plan = @fopen($path, 'rb');
    $file = $plan ? @fopen($path . '.new', 'wb') : false;
    $written = (bool) $file;
    $size = 0;
    $offset = 0;
    $gone = 0;
    $left = 0;

    while ($written && (($text = fgets($plan)) !== false)) {
        $reached = (ftell($plan) <= $state['offset']);
        $entry = json_decode($text, true);
        $kind = is_array($entry) ? $entry['kind'] : '';

        if (($kind === 'change') && isset($ids[(int) $entry['id']])) {
            $gone++;
            $state['counts']['change']--;

            if ($reached) {
                $state['done'][isset($skipped[$entry['id']]) ? 'skipped' : 'changed']--;
            }

            $text = '';
        } elseif ($kind === 'change') {
            $left++;
        } elseif (($kind === 'new') && !$reached && $state['add_new']) {
            // Its place is kept: the write names the line it did not add.
            $text = json_encode(array('kind' => 'new', 'line' => $entry['line'], 'key' => '', 'erased' => true)) . "\n";
        } else {
            $text = '';
        }

        $written = ($text === '') || pg_stream_write_all($file, $text);
        $size += strlen($text);
        $offset = $reached ? $size : $offset;
    }

    if ($plan) {
        fclose($plan);
    }

    $written = $file && @fclose($file) && $written;

    if (!$written || !pg_record_import_erase_skipped($token, $ids) || !@rename($path . '.new', $path)) {
        @unlink($path . '.new');

        return false;
    }

    $state['offset'] = $offset;
    $state['counts']['left'] = 0;

    if ($gone > 0) {
        pg_record_import_part_delete($token, 'csv');
        pg_record_import_part_delete($token, 'csv.new');
    }

    // Nothing to put back: the state alone stays for its days, so that a
    // copy downloaded before is still known and adds nobody as a new record.
    if (($left === 0) && ($gone > 0) && ($state['status'] === 'done')) {
        $state['erased'] = true;
        pg_record_import_part_delete($token, 'plan');
        pg_record_import_part_delete($token, 'skipped');
    }

    return pg_record_import_state_write($token, $state);
}

/**
 * The list of skipped lines without the records erased and without the lines
 * that were to add one.
 *
 * @param string $token
 * @param array  $ids forms.id => true
 * @return bool
 */
function pg_record_import_erase_skipped($token, array $ids)
{
    $path = pg_record_import_path($token, 'skipped');
    $kept = '';

    foreach (is_file($path) ? (array) file($path) : array() as $text) {
        $entry = json_decode($text, true);
        $id = (int) ($entry['id'] ?? 0);

        if (($id > 0) && !isset($ids[$id])) {
            $kept .= $text;
        }
    }

    return !is_file($path) || pg_file_write_whole($path, $kept);
}

/**
 * How many runs keep files now, for the personal data inventory.
 *
 * @return int
 */
function pg_record_import_files_kept()
{
    return count(array_filter(pg_record_import_tokens(), function ($token) {
        return is_file(pg_record_import_path($token, 'plan'));
    }));
}
