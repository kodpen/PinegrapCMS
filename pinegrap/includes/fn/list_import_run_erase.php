<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An erasure of personal data in the files that Import Contacts and Import
 * Users keep of a run that was cut off (list_import_run.php): a run that goes
 * on must not bring the person back. The entry list_imports of
 * pg_privacy_erase_tables().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');

/**
 * Takes a person's rows out of every run, or counts the runs that hold one.
 *
 * @param array $emails the person's addresses
 * @param bool  $apply  false only counts
 * @return int runs that hold one of the addresses
 */
function pg_list_run_erase(array $emails, $apply)
{
    $emails = array_values(array_filter(array_map(function ($email) {
        return mb_strtolower(trim((string) $email), 'UTF-8');
    }, $emails), 'strlen'));
    $held = 0;

    // Before the first file is touched: a run in progress stops at its next
    // row and lets go of its files. And before they are listed: one that
    // begins meanwhile has read the mark before it took its place.
    if ($apply && is_dir(PG_FUNCTIONS_DIR . '/data/list_imports')) {
        pg_file_write_whole(PG_FUNCTIONS_DIR . '/data/list_imports/erased', bin2hex(random_bytes(8)));
    }

    foreach (pg_list_run_tokens() as $token) {
        foreach (pg_list_run_kept_rows($token) as $cells) {
            if (pg_list_run_row_of((array) $cells, $emails)) {
                $held++;
                break;
            }
        }

        if ($apply) {
            pg_list_run_erase_run($token, $emails);
        }
    }

    return $held;
}

/**
 * Whether a row names one of the addresses, in whichever cell. Pure.
 *
 * @param array $cells
 * @param array $emails in lower case
 * @return bool
 */
function pg_list_run_row_of(array $cells, array $emails)
{
    $text = mb_strtolower(implode("\n", $cells), 'UTF-8');

    foreach ($emails as $email) {
        // The whole address, not the end or the start of a longer one.
        if (preg_match('/(?<![\p{L}\p{N}._%+-])' . preg_quote($email, '/') . '(?![\p{L}\p{N}-]|\.[\p{L}\p{N}])/u', $text) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * The texts of an entry of the log, however deep. Pure.
 *
 * @param array $entry
 * @return array
 */
function pg_list_run_texts(array $entry)
{
    $texts = array();
    array_walk_recursive($entry, function ($value) use (&$texts) {
        $texts[] = (string) $value;
    });

    return $texts;
}

/**
 * One run of pg_list_run_erase(). A run that cannot be had in 45 seconds or
 * rewritten is removed: its files must not keep the person's data.
 *
 * @param string $token
 * @param array  $emails
 * @return void
 */
function pg_list_run_erase_run($token, array $emails)
{
    $until = time() + 45;

    while (!($lock = pg_list_run_lock($token)) && (time() < $until)) {
        usleep(250000);
    }

    if (!$lock || (pg_list_run_unfinished($token) === null) || !pg_list_run_erase_files($token, $emails)) {
        pg_list_run_delete($token);
    }

    if ($lock) {
        fclose($lock);
    }
}

/**
 * Empties the person's rows, whose places stay, and takes the texts about
 * them out of the log. A row still to come that names no address at all is
 * emptied too: it may be the person's, and nothing in it tells.
 *
 * @param string $token
 * @param array  $emails
 * @return bool false when a file could not be written
 */
function pg_list_run_erase_files($token, array $emails)
{
    $rows_path = pg_list_run_path($token, 'rows');
    $log_path = pg_list_run_path($token, 'log');
    $done = pg_list_run_read($log_path)['done'];
    // Codes and products are about nobody: only a row that names the address
    // goes.
    $people = !in_array(pg_list_run_head($token)['kind'] ?? '', array('key_codes', 'products'), true);
    $rows = @fopen($rows_path . '.new', 'wb');
    $log = @fopen($log_path . '.new', 'wb');
    $written = $rows && $log;
    $gone = array();
    $place = 0;

    foreach ($written ? pg_list_run_kept_rows($token) : array() as $line => $cells) {
        $place++;

        if (($cells !== null) && (pg_list_run_row_of($cells, $emails) || ($people && ($place > $done) && (strpos(implode('', $cells), '@') === false)))) {
            $cells = null;
        }

        if ($cells === null) {
            $gone[$line] = true;
        }

        $written = $written && pg_stream_write_all($rows, pg_list_run_line(array($line, ($cells === null) ? null : (object) $cells)) . "\n");
    }

    $old = $written ? @fopen($log_path, 'rb') : false;

    while ($old && (($text = fgets($old)) !== false)) {
        $entry = json_decode($text, true);

        // What a row was about to change holds the contact as it was.
        if (!is_array($entry)
            || (($entry[0] === '>') && ($entry[1] === 'problems') && (isset($gone[$entry[2][0]]) || pg_list_run_row_of(array($entry[2][1]), $emails)))
            || (($entry[0] === '=') && ($entry[1] === 'doing') && pg_list_run_row_of(pg_list_run_texts($entry), $emails))) {
            continue;
        }

        // What a done row added to the result, less the texts that name them.
        if (isset($entry[1]) && ($entry[0] === 'd') && pg_list_run_row_of(pg_list_run_texts($entry[1]), $emails)) {
            $text = pg_list_run_line(array('d', array_values(array_filter($entry[1], function ($change) use ($emails) {
                return !pg_list_run_row_of(pg_list_run_texts($change), $emails);
            })))) . "\n";
        }

        $written = $written && pg_stream_write_all($log, $text);
    }

    foreach (array($rows, $log, $old) as $handle) {
        $written = $handle && fclose($handle) && $written;
    }

    // The log keeps its own time: the run is as old as its last row.
    $time = (int) @filemtime($log_path);
    $written = $written && @rename($rows_path . '.new', $rows_path) && @rename($log_path . '.new', $log_path);

    // Rows kept for Begin Again: the file is asked for once more.
    @unlink(pg_list_run_path($token, 'again'));

    return $written && (@touch($log_path, $time) || true);
}

/**
 * How many runs keep files now, for the personal data inventory.
 *
 * @return int
 */
function pg_list_run_files_kept()
{
    return count(array_filter(pg_list_run_tokens(), 'pg_list_run_head'));
}
