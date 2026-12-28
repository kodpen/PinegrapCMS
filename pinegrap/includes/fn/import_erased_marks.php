<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mark an erasure of personal data leaves beside the file of an import
 * that waits or runs: <file>.erased, one line each, a digest of an erased
 * address keyed with the site's secret. The importer leaves out the rows
 * that name such an address. The mark goes with the import's own files.
 *
 * An importer holds the mark (shared) while it reads it and writes a row;
 * the erasure adds its lines and then takes the mark alone for a moment, so
 * a row begun before is written whole and found by the erasure, and every
 * row after it sees the mark.
 *
 * The erasure's side is in includes/fn/privacy_waiting_imports.php. Loaded
 * where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');

// What the name of a mark adds to the name of the import's file.
const PG_IMPORT_MARK_ENDING = '.erased';

// How long a file waits between two steps of the ERP accounts import and of
// a Data table's import, in seconds.
const PG_IMPORT_WAITING_KEEP = 86400;

/**
 * An address as a mark holds it. Letter case and the spelling of the domain
 * do not count. Pure but for the key.
 *
 * @param string      $email
 * @param string|null $secret ENCRYPTION_KEY when null
 * @return string '' for no address, or without a secret
 */
function pg_import_mark_digest($email, $secret = null)
{
    $email = pg_email_fold(pg_email_one_spelling(trim((string) $email)));

    if ($secret === null) {
        $secret = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }

    return ((strpos($email, '@') === false) || ((string) $secret === '')) ? '' : hash_hmac('sha256', 'import-address:' . $email, (string) $secret);
}

/**
 * The digests of the addresses that stand in a row, in whichever cell and
 * however deep.
 *
 * @param array $values
 * @param bool  $alone only of the cells that are an address and nothing else
 * @return string[]
 */
function pg_import_mark_digests(array $values, $alone = false)
{
    $digests = array();

    array_walk_recursive($values, function ($value) use (&$digests, $alone) {
        $text = is_scalar($value) ? pg_full_width_plain((string) $value) : '';

        if (strpos($text, '@') === false) {
            return;
        }

        $found = array(pg_email_address_pasted($text));

        if (!$alone && preg_match_all('/[^\s<>()\[\]{},;:"|\/\\\\]+@[^\s<>()\[\]{},;:"|\/\\\\@]+/u', $text, $parts)) {
            foreach ($parts[0] as $part) {
                $found[] = trim($part, ".'!?");
            }
        }

        foreach ($found as $email) {
            if (preg_match('/^[^\s@]+@[^\s@]+$/D', $email) === 1) {
                $digests[pg_import_mark_digest($email)] = true;
            }
        }
    });

    unset($digests['']);

    return array_map('strval', array_keys($digests));
}

/**
 * Whether a row names an erased address.
 *
 * @param string[] $marks   digests
 * @param array    $values
 * @param bool     $alone   see pg_import_mark_digests()
 * @return bool
 */
function pg_import_marked(array $marks, array $values, $alone = false)
{
    return $marks && array_intersect(pg_import_mark_digests($values, $alone), $marks);
}

/**
 * The digests of marks.
 *
 * @param string|string[] $paths of marks; one that is not there has none
 * @return string[]
 */
function pg_import_marks_read($paths)
{
    $marks = array();

    foreach ((array) $paths as $path) {
        clearstatcache(true, $path);

        if (is_file($path) && (preg_match_all('/^[0-9a-f]{64}$/m', (string) @file_get_contents($path), $found) > 0)) {
            $marks += array_flip($found[0]);
        }
    }

    return array_map('strval', array_keys($marks));
}

/**
 * Takes a mark while a row is written, or alone.
 *
 * @param string $path
 * @param bool   $alone
 * @param int    $wait  seconds
 * @return resource|false false when it cannot be had
 */
function pg_import_mark_hold($path, $alone = false, $wait = 45)
{
    $handle = @fopen($path, 'c+b');
    $until = microtime(true) + $wait;

    while ($handle && !flock($handle, ($alone ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
        if (microtime(true) >= $until) {
            fclose($handle);

            return false;
        }

        usleep(2000);
    }

    return $handle;
}

/**
 * Adds addresses to an import's mark and waits for the row at hand.
 *
 * @param string   $path
 * @param string[] $digests
 * @return string[]|null the digests that were not in it; null when the mark
 *                       could not be written
 */
function pg_import_marks_add($path, array $digests)
{
    $new = array_values(array_diff($digests, pg_import_marks_read($path)));

    if ($new) {
        $text = implode("\n", $new) . "\n";
        $handle = @fopen($path, 'ab');
        $written = $handle && (fwrite($handle, $text) === strlen($text));

        if ((!$handle || !fclose($handle)) || !$written) {
            return null;
        }
    }

    $handle = pg_import_mark_hold($path, true);

    if ($handle) {
        fclose($handle);
    }

    return $new;
}

/**
 * Takes digests out of a mark again.
 *
 * @param string   $path
 * @param string[] $digests
 * @return void
 */
function pg_import_marks_take($path, array $digests)
{
    $handle = ($digests && is_file($path)) ? pg_import_mark_hold($path, true) : false;

    if ($handle) {
        $left = array_diff(pg_import_marks_read($path), $digests);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $left ? implode("\n", $left) . "\n" : '');
        fclose($handle);
    }
}

/**
 * What an erasure marked on the workbook this request imports a sheet of.
 *
 * @return string[] digests
 */
function pg_import_marks_of_workbook()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php');

    return pg_import_marks_read(array_map(function ($file) {
        return $file . PG_IMPORT_MARK_ENDING;
    }, pg_sheet_import_made()));
}

/**
 * What a report says of the rows left out.
 *
 * @param int $rows
 * @return string '' for none
 */
function pg_import_erased_count_text($rows)
{
    if ((int) $rows <= 0) {
        return '';
    }

    return ((int) $rows === 1)
        ? lang('1 row skipped: this person\'s data was erased.')
        : lang(array('string' => '{var:1} rows skipped: the data of the people in them was erased.', 'vars' => array(pg_format_number((int) $rows, 0))));
}

/**
 * Why one row was left out.
 *
 * @return string
 */
function pg_import_erased_reason()
{
    return lang('Not imported: the personal data of this row\'s person was erased on this site.');
}

/**
 * The files that wait between two steps of an import: the accounts file of
 * the ERP, the workbook whose sheet is not chosen yet, the file of a Data
 * table's import.
 *
 * @return string[]
 */
function pg_import_waiting_files()
{
    $temp = PG_FUNCTIONS_DIR . '/data/temp';
    $files = array_merge((array) glob($temp . '/erp_import_*.csv'), (array) glob($temp . '/sheet_import_*.bin'));

    // tempnam() keeps three letters of the prefix on Windows: such a file is
    // the import's when it begins as a table does.
    foreach ((array) glob(sys_get_temp_dir() . '/pg_*') as $file) {
        $name = pg_basename(str_replace('\\', '/', $file));

        if ((preg_match('/^pg_wtimport_[A-Za-z0-9]+(\.tmp)?$/D', $name) === 1)
            || ((preg_match('/^pg_[0-9a-f]{1,4}\.tmp$/iD', $name) === 1) && (@file_get_contents($file, false, null, 0, 2) === '[['))) {
            $files[] = $file;
        }
    }

    return array_values(array_filter($files, 'is_file'));
}

/**
 * How many files wait now, for the personal data inventory.
 *
 * @return int
 */
function pg_import_waiting_files_kept()
{
    return count(pg_import_waiting_files());
}

/**
 * Removes the waiting files nobody came back for and the marks whose file is
 * gone. Called by job.php.
 *
 * @param int|null $now
 * @return int files removed
 */
function pg_import_waiting_sweep($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $temp = PG_FUNCTIONS_DIR . '/data/temp';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php');
    $removed = pg_sheet_import_sweep($temp, $now);

    foreach (pg_import_waiting_files() as $file) {
        $removed += ((($now - (int) @filemtime($file)) > PG_IMPORT_WAITING_KEEP) && @unlink($file)) ? 1 : 0;
    }

    foreach (array($temp . '/erp_import_*', $temp . '/sheet_import_*', sys_get_temp_dir() . '/pg_*') as $names) {
        foreach ((array) glob($names . PG_IMPORT_MARK_ENDING) as $mark) {
            clearstatcache();

            if (!is_file(substr($mark, 0, -strlen(PG_IMPORT_MARK_ENDING)))) {
                @unlink($mark);
            }
        }
    }

    return $removed;
}
