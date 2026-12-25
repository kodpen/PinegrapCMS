<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The design template's request of a new installation
 * (includes/install_design_template.php), when the server kills it or a
 * proxy cuts it: whether it still runs, whether it had written the template,
 * and what the request that asks again goes on with. Loads without init.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_DESIGN_TEMPLATE') && !defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Takes the lock of the template's request. The operating system lets it go
 * with the process, however that ends.
 *
 * @param string $path the note's path
 * @return resource|bool the handle to keep; false while another request holds
 *                       it; true where the folder takes no lock
 */
function pg_install_design_lock($path)
{
    $handle = @fopen($path . '.lock', 'c');

    if (!$handle) {
        return true;
    }

    if (@flock($handle, LOCK_EX | LOCK_NB, $would_block)) {
        return $handle;
    }

    fclose($handle);

    return $would_block ? false : true;
}

/**
 * The note a request with this key works from: the waiting one, the one of a
 * run that took it, or what a finished run left for a screen its answer never
 * reached.
 *
 * @param string $path
 * @param string $key
 * @return array 'file' the one the key opens, '' for none; 'note' its content;
 *               'known' whether any note is there
 */
function pg_install_design_note($path, $key)
{
    $answer = array('file' => '', 'note' => null, 'known' => false);

    foreach (array($path, $path . '.running', $path . '.done') as $file) {
        $note = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

        if (!is_array($note) || !isset($note['key'])) {
            continue;
        }

        $answer['known'] = true;

        if (hash_equals((string) $note['key'], hash('sha256', $key))) {
            return array('file' => $file, 'note' => $note, 'known' => true);
        }
    }

    return $answer;
}

/**
 * Whether the design template's note still waits for a request: written and
 * not taken, or taken by a run that was killed.
 *
 * @param string $path
 * @return bool
 */
function pg_install_design_waits($path)
{
    if (is_file($path)) {
        return true;
    }

    if (!is_file($path . '.running')) {
        return false;
    }

    $lock = pg_install_design_lock($path);

    if (is_resource($lock)) {
        fclose($lock);

        // a run that ended meanwhile took its note with it
        clearstatcache();

        return is_file($path . '.running');
    }

    return false;
}

/**
 * Writes what a run has made into its note ($file), just before it is committed: a
 * later request finds that design in the database only if it was.
 *
 * @param string $file
 * @param array  $note
 * @param array  $written style_id, style_name, pages, home_page_id, mail, warnings
 * @return bool
 */
function pg_install_design_written($file, array $note, array $written)
{
    $note['written'] = $written;

    return @file_put_contents($file, json_encode($note, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}
