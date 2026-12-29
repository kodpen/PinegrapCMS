<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - notes brought in from other note apps, in three steps:
 *
 *   1. The upload (one .zip, Markdown and text files, or Evernote exports,
 *      which notes_enex.php lays out as such files, as notes_keep.php does
 *      the notes of a Google Keep Takeout zip and notes_html.php one web
 *      page) is staged under
 *      data/temp and read through: what every file would become is shown to
 *      the person before anything is written (ws_note_import_plan()).
 *   2. The files they keep ticked are written a batch at a time: a new note
 *      keeps the dates its file carries, and the files its text links to go
 *      to the note's own folder (ws_note_import_batch()).
 *   3. Links between the notes ([[Name]], a link to another .md) are pointed
 *      at the notes they became, and the stage is removed
 *      (ws_note_import_finish()).
 *
 * A file exported from here (pinegrap_note in its front matter, see
 * notes_io.php) knows the note it came from. Unchanged, it is left alone;
 * changed, it brings that note up to date when the person may edit it, and
 * every line it did not change stays as the note had it, tags included. The
 * text conversions are in notes_io.php; the screen's endpoint is
 * workspace_notes_import.php.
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
 * The largest upload in bytes, before the server's own limit.
 */
define('WS_NOTE_IMPORT_UPLOAD_MAX', 104857600);

/**
 * How many note files one upload is read for, and how many entries a zip may
 * hold at all.
 */
define('WS_NOTE_IMPORT_NOTES_MAX', 5000);
define('WS_NOTE_IMPORT_ENTRIES_MAX', 50000);

/**
 * How many bytes of linked files one import may put in the file manager.
 */
define('WS_NOTE_IMPORT_FILES_BYTES', 536870912);

/**
 * How many bytes of a note file are read to know whose export it is from.
 */
define('WS_NOTE_IMPORT_HEAD_BYTES', 4096);

/**
 * How long a stage nobody came back for is kept, and how long one batch
 * writes before it answers (seconds).
 */
define('WS_NOTE_IMPORT_STAGE_AGE', 86400);
define('WS_NOTE_IMPORT_SECONDS', 8);

/**
 * The largest upload: WS_NOTE_IMPORT_UPLOAD_MAX, or what the server takes
 * when that is less. Loose files travel in one request, so post_max_size
 * less the multipart envelope (request_max) bounds the total just as
 * upload_max_filesize bounds one file.
 *
 * @param array|null $limits pg_upload_limits(); null reads it
 * @return int bytes
 */
function ws_note_import_upload_max($limits = null)
{
    $max = WS_NOTE_IMPORT_UPLOAD_MAX;

    if (($limits === null) && function_exists('pg_upload_limits')) {
        $limits = pg_upload_limits();
    }

    foreach (array('file_max', 'request_max') as $key) {
        $server = (int) ($limits[$key] ?? 0);

        if (($server > 0) && ($server < $max)) {
            $max = $server;
        }
    }

    return $max;
}

/**
 * The kinds of file one upload may carry, by extension. The stage refuses
 * any other; the screen gets the list with its config and leaves such a
 * file out before anything is sent.
 *
 * @return string[]
 */
function ws_note_import_extensions()
{
    return array('md', 'markdown', 'txt', 'zip', 'enex', 'html', 'htm');
}

/**
 * How many loose files one upload may carry: what the server takes in one
 * request (max_file_uploads drops the rest without a word), at most 500.
 *
 * @return int
 */
function ws_note_import_files_max()
{
    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
    $max = (int) ($limits['max_files'] ?? 0);

    return ($max > 0) ? min($max, 500) : 500;
}

/* ---------------------------------------------------------------------------
   The stage: data/temp/ws_notes_import_<token>/ holds source.zip (or files/,
   the Markdown and text files uploaded on their own) and stage.json, which
   lists what the upload holds, what each note file would become, and how far
   the import has got.
   --------------------------------------------------------------------------- */

/**
 * @param string|null $directory null: data/temp
 * @return string the folder, made when missing; '' when it is not there and
 *                cannot be made
 */
function ws_note_import_temp_dir($directory = null)
{
    if ($directory === null) {
        $directory = PG_FUNCTIONS_DIR . '/data/temp';
    }

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    // is_writable() is not asked: on Windows it reads the folder's read-only
    // attribute, which Explorer and OneDrive set freely and which says
    // nothing about whether PHP may write in it. The writes that follow are
    // the answer, and each one that fails is logged with what PHP said.
    return is_dir($directory) ? $directory : '';
}

/**
 * The folder of a stage. The token is checked against its shape before it
 * goes anywhere near a path.
 *
 * @param string $token
 * @return string '' for a token that is not one of ours
 */
function ws_note_import_stage_dir($token)
{
    if (preg_match('/^[a-f0-9]{32}$/', (string) $token) !== 1) {
        return '';
    }

    $directory = ws_note_import_temp_dir();

    return ($directory !== '') ? $directory . '/ws_notes_import_' . $token : '';
}

/**
 * The zip of a stage, opened once a request; closed (to be removed) with
 * $close.
 *
 * @param string $path
 * @param bool   $close
 * @return ZipArchive|false
 */
function ws_note_import_zip($path, $close = false)
{
    static $open = array();

    if ($close) {
        if (!empty($open[$path])) {
            $open[$path]->close();
        }

        unset($open[$path]);

        return false;
    }

    if (!isset($open[$path])) {
        $archive = class_exists('ZipArchive') ? new ZipArchive() : null;
        $open[$path] = ($archive && ($archive->open($path) === true)) ? $archive : false;
    }

    return $open[$path];
}

/**
 * Removes a stage and everything in it.
 *
 * @param string $dir
 */
function ws_note_import_remove($dir)
{
    if (($dir === '') || !is_dir($dir)) {
        return;
    }

    ws_note_import_zip($dir . '/source.zip', true);

    foreach ((array) glob($dir . '/files/*') as $file) {
        @unlink($file);
    }

    @rmdir($dir . '/files');

    foreach ((array) glob($dir . '/*') as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }

    @rmdir($dir);
}

/**
 * Removes the stages nobody came back for.
 */
function ws_note_import_sweep()
{
    $directory = ws_note_import_temp_dir();

    if ($directory === '') {
        return;
    }

    foreach ((array) glob($directory . '/ws_notes_import_*', GLOB_ONLYDIR) as $dir) {
        $time = @filemtime($dir . '/stage.json');

        if ($time === false) {
            $time = @filemtime($dir);
        }

        if ((time() - (int) $time) > WS_NOTE_IMPORT_STAGE_AGE) {
            ws_note_import_remove($dir);
        }
    }
}

/**
 * Puts a file step of an import that failed in the error log, with what PHP
 * said about it: the screen only says that the file could not be saved.
 *
 * @param string      $step
 * @param string|null $detail what PHP said, when the step gathered it itself;
 *                            null reads error_get_last()
 * @return void
 */
function ws_note_import_log_failure($step, $detail = null)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    if ($detail === null) {
        $last = error_get_last();
        $detail = is_array($last) ? (string) $last['message'] : '';
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        'Notes import: ' . $step . ' failed' . (($detail !== '') ? ': ' . $detail : '.'),
        __FILE__,
        __LINE__,
        array()));
}

/**
 * Writes stage.json whole or not at all.
 *
 * @param array $stage
 * @return bool
 */
function ws_note_import_save($stage)
{
    $dir = (string) ($stage['dir'] ?? '');
    unset($stage['dir']);

    $json = json_encode($stage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($dir === '') {
        return false;
    }

    if (!is_string($json)) {
        ws_note_import_log_failure('encoding stage.json', json_last_error_msg());

        return false;
    }

    $temp = $dir . '/stage.json.' . bin2hex(random_bytes(4));

    if (@file_put_contents($temp, $json) === false) {
        ws_note_import_log_failure('writing stage.json');
        @unlink($temp);

        return false;
    }

    $why = '';

    if (!ws_note_import_replace($temp, $dir . '/stage.json', $json, $why)) {
        ws_note_import_log_failure('putting stage.json in place', $why);
        @unlink($temp);

        return false;
    }

    return true;
}

/**
 * Puts $temp, written beside $path with $bytes in it, in the place of $path.
 *
 * rename() comes first: a reader then never finds half a file. On Windows a
 * file only just written can be held for a moment by another program - a
 * sync client such as OneDrive, a virus scanner - and renaming or replacing
 * it is refused while it is held. The upload writes stage.json twice within
 * a second, so the second write meets the first one still held. The bytes
 * are then written into $path itself, the way data/config.php is written
 * when rename() fails (update.php), and on Windows both ways are tried again
 * for about three seconds.
 *
 * @param string     $temp
 * @param string     $path
 * @param string     $bytes what $temp holds
 * @param string     $why   set to what PHP said about the last try that failed
 * @param int[]|null $waits milliseconds to wait before each try after the
 *                          first; null: about three seconds of them on
 *                          Windows, none elsewhere
 * @return bool whether $path holds $bytes
 */
function ws_note_import_replace($temp, $path, $bytes, &$why = '', $waits = null)
{
    if ($waits === null) {
        $waits = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') ? array(100, 250, 500, 1000, 1500) : array();
    }

    $bytes = (string) $bytes;
    $said = function ($way) {
        $last = error_get_last();

        return $way . ': ' . (is_array($last) ? (string) $last['message'] : 'no message');
    };

    foreach (array_merge(array(0), array_map('intval', (array) $waits)) as $wait) {
        if ($wait > 0) {
            usleep($wait * 1000);
        }

        error_clear_last();

        if (@rename($temp, $path)) {
            $why = '';

            return true;
        }

        $why = $said('rename');
        error_clear_last();

        if (@file_put_contents($path, $bytes) === strlen($bytes)) {
            @unlink($temp);
            $why = '';

            return true;
        }

        $why .= '; ' . $said('writing it in place');
    }

    return false;
}

/**
 * A stage of the person's own.
 *
 * @param array  $viewer
 * @param string $token
 * @return array|null
 */
function ws_note_import_load($viewer, $token)
{
    $dir = ws_note_import_stage_dir($token);

    if (($dir === '') || !is_file($dir . '/stage.json')) {
        return null;
    }

    $stage = json_decode((string) @file_get_contents($dir . '/stage.json'), true);

    if (!is_array($stage) || ((int) ($stage['user'] ?? 0) !== (int) $viewer['id']) || !is_array($stage['entries'] ?? null)) {
        return null;
    }

    $stage['dir'] = $dir;

    return $stage;
}

/**
 * What to tell the person about a file PHP did not take in whole: the
 * sentences the library upload says for the same codes, naming the file.
 *
 * @param string $name     the file's name as it was sent
 * @param int    $error    PHP's upload error code
 * @param int    $file_max bytes, the largest single file the server takes
 * @return string '' for UPLOAD_ERR_OK
 */
function ws_note_import_upload_error($name, $error, $file_max)
{
    $error = (int) $error;

    if ($error === UPLOAD_ERR_OK) {
        return '';
    }

    if (in_array($error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
        return lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
            'vars'   => array($name, convert_bytes_to_string($file_max, 1))));
    }

    if ($error === UPLOAD_ERR_PARTIAL) {
        return lang(array(
            'string' => '{var:1} only arrived in part, so it was not saved. Please try again.',
            'vars'   => array($name)));
    }

    return lang(array(
        'string' => 'The server could not accept {var:1}. Please try again.',
        'vars'   => array($name)));
}

/**
 * Stages an upload: one .zip, Markdown and text files, Evernote exports or
 * one web page, moved under data/temp with the list of what they hold. An
 * Evernote export, a zip of Google Keep notes and a web page are laid out as
 * note and attachment files right away (notes_enex.php, notes_keep.php,
 * notes_html.php); nothing is written as a note yet.
 *
 * @param array  $viewer
 * @param array  $files the upload, one entry a file: name, tmp_name, size, error
 * @param string $token the stage's name when the caller made it already
 *                      (the endpoint keeps it in the session before the
 *                      files are read); '' makes one
 * @param string $encoding the character set a person picked for the text files
 *                         that are not UTF-8 (ws_note_import_text()), '' for none
 * @return array ok, error, token
 */
function ws_note_import_stage($viewer, $files, $token = '', $encoding = '')
{
    // A failed step below is logged with error_get_last(); nothing from
    // before the upload may stand in for it.
    error_clear_last();

    $fail = function ($error, $dir = '') {
        ws_note_import_remove($dir);

        return array('ok' => false, 'error' => $error, 'token' => '');
    };

    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
    $file_max = (int) ($limits['file_max'] ?? 0);
    $max = ws_note_import_upload_max($limits);
    $too_large = lang(array('string' => 'The upload is larger than {var:1} MB.', 'vars' => max(1, (int) floor($max / 1048576))));
    $choose = lang('Choose Markdown (.md) or text (.txt) files, one .zip of them, Evernote exports (.enex) or one web page (.html).');
    $total = 0;
    $zips = 0;
    $exports = 0;
    $pages = 0;

    // The app the notes come from, for the place each note is remembered
    // under (ws_note_sources).
    $provider = 'markdown';
    $warnings = array();

    if (empty($files)) {
        return $fail($choose);
    }

    if (pg_csv_picked_set($encoding) === null) {
        return $fail(pg_csv_open_message('set'));
    }

    // What a web page, laid out here, was read as.
    $set = null;

    foreach ($files as $file) {
        $name = (string) ($file['name'] ?? '');
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        // A part with no file in it (only a hand-made request sends one)
        // is no file at all: the answer to an empty upload, and nothing
        // for the error log.
        if ($error === UPLOAD_ERR_NO_FILE) {
            return $fail($choose);
        }

        // A temporary file that is not an upload of this request is a
        // server fault: logged, and answered as a file the server could not
        // accept.
        if (($error === UPLOAD_ERR_OK) && !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            ws_note_import_log_failure('receiving an uploaded file', 'its temporary file is not an upload of this request');

            return $fail(ws_note_import_upload_error($name, UPLOAD_ERR_CANT_WRITE, $file_max));
        }

        // A part PHP could not store is the server's fault: the error log
        // gets its code. A file over the limit or cut short (a cancelled
        // upload ends that way) is the person's to fix, and the answer
        // names it.
        if (!in_array($error, array(UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_PARTIAL), true)) {
            ws_note_import_log_failure('receiving an uploaded file', 'PHP upload error ' . $error);
        }

        if ($error !== UPLOAD_ERR_OK) {
            return $fail(ws_note_import_upload_error($name, $error, $file_max));
        }

        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($extension, ws_note_import_extensions(), true)) {
            return $fail($choose);
        }

        $zips += ($extension === 'zip') ? 1 : 0;
        $exports += ($extension === 'enex') ? 1 : 0;
        $pages += in_array($extension, array('html', 'htm'), true) ? 1 : 0;
        $total += (int) $file['size'];
    }

    if ($total > $max) {
        return $fail($too_large);
    }

    if (($zips > 0) && (count($files) > 1)) {
        return $fail(lang('Upload a .zip on its own, without other files.'));
    }

    if (($exports > 0) && ($exports < count($files))) {
        return $fail(lang('Upload Evernote exports (.enex) on their own, without other files.'));
    }

    if (($pages > 0) && (count($files) > 1)) {
        return $fail(lang('Upload one web page (.html) on its own, without other files.'));
    }

    if (($pages > 0) && !class_exists('DOMDocument')) {
        return $fail(lang('This server cannot read web pages (the PHP dom extension is missing).'));
    }

    if (($exports > 0) && !function_exists('xml_parser_create')) {
        return $fail(lang('This server cannot read Evernote exports (the PHP xml extension is missing).'));
    }

    if (($zips > 0) && !class_exists('ZipArchive')) {
        return $fail(lang('This server cannot open zip files (the PHP zip extension is missing). Upload the Markdown files themselves instead.'));
    }

    if ($token === '') {
        $token = bin2hex(random_bytes(16));
    }

    $dir = ws_note_import_stage_dir($token);

    if (($dir === '') || !@mkdir($dir, 0755)) {
        ws_note_import_log_failure('creating the stage folder');

        return $fail(lang('The file could not be saved.'));
    }

    $entries = array();
    $files = array_values($files);

    // Whether the stage reads its entries out of source.zip, or out of
    // files/ (loose files, and exports laid out as such files).
    $read_zip = ($zips > 0);

    if ($pages > 0) {
        $source = $dir . '/source.html';

        if (!@move_uploaded_file($files[0]['tmp_name'], $source)) {
            ws_note_import_log_failure('moving an uploaded web page into the stage');

            return $fail(lang('The file could not be saved.'), $dir);
        }

        $read = ws_note_html_stage($dir, $source, (string) $files[0]['name'], $encoding, $set);
        $provider = 'html';

        if (!$read['ok']) {
            return $fail($read['error'], $dir);
        }

        $entries = $read['entries'];
    } elseif ($exports > 0) {
        $sources = array();

        foreach ($files as $number => $file) {
            $source = $dir . '/source-' . (int) $number . '.enex';

            if (!@move_uploaded_file($file['tmp_name'], $source)) {
                ws_note_import_log_failure('moving an uploaded Evernote export into the stage');

                return $fail(lang('The file could not be saved.'), $dir);
            }

            $sources[] = $source;
        }

        $read = ws_note_enex_stage($dir, $sources);
        $provider = 'enex';

        if (!$read['ok']) {
            return $fail($read['error'], $dir);
        }

        $entries = $read['entries'];
    } elseif ($zips > 0) {
        $path = $dir . '/source.zip';

        if (!@move_uploaded_file($files[0]['tmp_name'], $path)) {
            ws_note_import_log_failure('moving the uploaded zip into the stage');

            return $fail(lang('The file could not be saved.'), $dir);
        }

        $archive = new ZipArchive();

        if ($archive->open($path) !== true) {
            return $fail(lang('The zip file could not be opened.'), $dir);
        }

        if ($archive->numFiles > WS_NOTE_IMPORT_ENTRIES_MAX) {
            $archive->close();

            return $fail(lang(array('string' => 'The zip holds more than {var:1} files.', 'vars' => WS_NOTE_IMPORT_ENTRIES_MAX)), $dir);
        }

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $stat = $archive->statIndex($index);

            if (!is_array($stat) || (substr((string) $stat['name'], -1) === '/')) {
                continue;
            }

            // The name as the zip holds it, not libzip's guess: a zip from
            // a Turkish Windows names its entries in CP857 without the
            // UTF-8 flag, and the guess (CP437) garbles ı, ş and İ.
            $name = ws_note_import_entry_name(ws_note_import_zip_name($archive->getNameIndex($index, ZipArchive::FL_ENC_RAW), $stat['name']));

            if ($name !== '') {
                $entries[] = array($name, (int) $stat['size'], (int) $stat['mtime'], $index);
            }
        }

        // A Google Takeout of Keep notes is laid out as an upload of
        // Markdown files (notes_keep.php); any other zip is read as it is.
        $keep = ws_note_keep_stage($dir, $archive, $entries);
        $entries = ws_note_import_mark_files($entries, function ($entry) use ($archive) {
            return (string) $archive->getFromIndex((int) $entry[3], WS_NOTE_IMPORT_HEAD_BYTES);
        });
        $archive->close();

        if ($keep['keep']) {
            if (!$keep['ok']) {
                return $fail($keep['error'], $dir);
            }

            $entries = $keep['entries'];
            $warnings = $keep['warnings'];
            $read_zip = false;
            $provider = 'keep';
            @unlink($path);
        }
    } else {
        if (!@mkdir($dir . '/files', 0755)) {
            ws_note_import_log_failure('creating the files folder of the stage');

            return $fail(lang('The file could not be saved.'), $dir);
        }

        foreach ($files as $number => $file) {
            if (!@move_uploaded_file($file['tmp_name'], $dir . '/files/' . (int) $number . '.txt')) {
                ws_note_import_log_failure('moving an uploaded file into the stage');

                return $fail(lang('The file could not be saved.'), $dir);
            }

            $entries[] = array(ws_note_import_entry_name(pg_basename(str_replace('\\', '/', (string) $file['name']))), (int) $file['size'], 0, (int) $number);
        }
    }

    $stage = array(
        'dir'      => $dir,
        'user'     => (int) $viewer['id'],
        'created'  => time(),
        'zip'      => $read_zip,
        'provider' => $provider,
        'name'     => mb_substr(ws_note_import_entry_name(pg_basename(str_replace('\\', '/', (string) $files[0]['name']))), 0, 120),
        'entries'  => $entries,
        'encoding' => (string) $encoding,
        'set'      => $set,
    );

    if (!ws_note_import_save($stage)) {
        return $fail(lang('The file could not be saved.'), $dir);
    }

    return array('ok' => true, 'error' => '', 'token' => $token, 'warnings' => $warnings);
}

/**
 * Marks the attachments of our own export (attachments/<note id>/, see
 * ws_note_export_vault()) as files, so a .txt or .md kept with a note comes
 * back as its file and not as a note. Only for an id the upload holds the
 * note of: another app's attachments/2024/ stays what it is. Pure but for
 * the reads.
 *
 * @param array[]  $entries name, size, time, index in the zip
 * @param callable $read    the start of an entry
 * @return array[] with a fifth value, true, on those files
 */
function ws_note_import_mark_files($entries, $read)
{
    $pattern = '~(?:^|/)attachments/([0-9]{1,10})/[^/]+$~';
    $wanted = array();

    foreach ($entries as $key => $entry) {
        if (ws_note_import_is_note($entry[0]) && preg_match($pattern, $entry[0], $match)) {
            $wanted[(int) $match[1]][] = $key;
        }
    }

    foreach ($entries as $entry) {
        if (empty($wanted)) {
            break;
        }

        if (!preg_match('/\.md$/i', $entry[0]) || !ws_note_import_is_note($entry[0]) || preg_match($pattern, $entry[0])) {
            continue;
        }

        $head = ws_note_import_front_matter(str_replace("\r\n", "\n", $read($entry)));
        $id = (int) ($head['meta']['pinegrap_note'] ?? 0);

        foreach ($wanted[$id] ?? array() as $key) {
            $entries[$key][4] = true;
        }

        unset($wanted[$id]);
    }

    return $entries;
}

/**
 * The bytes of one entry of the upload, or false when it cannot be read or
 * is larger than $max. A zip says how big an entry is, but what it unpacks
 * to is read no further than $max either way.
 *
 * @param array $stage
 * @param int   $entry index in $stage['entries']
 * @param int   $max   bytes
 * @return string|false
 */
function ws_note_import_read($stage, $entry, $max)
{
    $row = $stage['entries'][$entry] ?? null;

    if (!is_array($row) || ((int) $row[1] > $max)) {
        return false;
    }

    if (!empty($stage['zip'])) {
        $archive = ws_note_import_zip($stage['dir'] . '/source.zip');
        $bytes = $archive ? $archive->getFromIndex((int) $row[3], $max + 1) : false;
    } else {
        $bytes = @file_get_contents($stage['dir'] . '/files/' . (int) $row[3] . '.txt', false, null, 0, $max + 1);
    }

    return (is_string($bytes) && (strlen($bytes) <= $max)) ? $bytes : false;
}

/**
 * What the upload holds, looked up the ways a link names a file.
 *
 * @param array $stage
 * @return array notes (entries read as notes), path (path => entry), lower
 *               (lower-cased path => entry), name (lower-cased file name =>
 *               entries)
 */
function ws_note_import_index($stage)
{
    $index = array('notes' => array(), 'path' => array(), 'lower' => array(), 'name' => array());

    foreach ($stage['entries'] as $entry => $row) {
        $path = (string) $row[0];

        if (!ws_note_import_visible($path)) {
            continue;
        }

        if (!isset($index['path'][$path])) {
            $index['path'][$path] = $entry;
        }

        $lower = mb_strtolower($path);

        if (!isset($index['lower'][$lower])) {
            $index['lower'][$lower] = $entry;
        }

        $index['name'][mb_strtolower(pg_basename($path))][] = $entry;

        // An attachment of an Evernote note (a fifth value) is a file, even
        // one named like a note.
        if (ws_note_import_is_note($path) && empty($row[4])) {
            $index['notes'][] = $entry;
        }
    }

    return $index;
}

/**
 * @param string $path
 * @return string the folder a path sits in, '' at the top
 */
function ws_note_import_dir_of($path)
{
    $dir = dirname((string) $path);

    return (($dir === '.') || ($dir === '/')) ? '' : $dir;
}

/**
 * The entry a path or a name stands for: the path as written, then in any
 * case, then a file of that name anywhere (the one beside the file that
 * links to it first, as Obsidian finds a file).
 *
 * @param array  $stage
 * @param array  $index ws_note_import_index()
 * @param int    $from  the entry the link is written in
 * @param string $path
 * @return int -1 when the upload has none
 */
function ws_note_import_lookup($stage, $index, $from, $path)
{
    $path = ws_note_import_path('', $path);

    if ($path === '') {
        return -1;
    }

    if (isset($index['path'][$path])) {
        return $index['path'][$path];
    }

    if (isset($index['lower'][mb_strtolower($path)])) {
        return $index['lower'][mb_strtolower($path)];
    }

    $candidates = $index['name'][mb_strtolower(pg_basename($path))] ?? array();

    if (empty($candidates)) {
        return -1;
    }

    $dir = ws_note_import_dir_of($stage['entries'][$from][0] ?? '');

    foreach ($candidates as $candidate) {
        if (ws_note_import_dir_of($stage['entries'][$candidate][0]) === $dir) {
            return $candidate;
        }
    }

    return $candidates[0];
}

/**
 * What a link of a note file points at: another note, or a file to keep with
 * the note. [[Name]] is a file when the upload has a file of that very name,
 * a note otherwise; [words](path) is a note when the path ends in .md.
 *
 * @param array $stage
 * @param array $index
 * @param int   $from
 * @param array $link ws_note_import_relink() link
 * @return array kind (note | file), entry (-1 when not in the upload)
 */
function ws_note_import_target($stage, $index, $from, $link)
{
    if ($link['kind'] === 'link') {
        $found = ws_note_import_lookup($stage, $index, $from, $link['path']);

        if (($found >= 0) && !empty($stage['entries'][$found][4])) {
            return array('kind' => 'file', 'entry' => $found);
        }

        $note = (bool) preg_match('/\.(md|markdown|txt)$/i', $link['path']);

        return array('kind' => $note ? 'note' : 'file', 'entry' => ($found >= 0 && ($note === ws_note_import_is_note($stage['entries'][$found][0]))) ? $found : -1);
    }

    $found = ws_note_import_lookup($stage, $index, $from, $link['name']);

    if ($found >= 0) {
        return array('kind' => (ws_note_import_is_note($stage['entries'][$found][0]) && empty($stage['entries'][$found][4])) ? 'note' : 'file', 'entry' => $found);
    }

    foreach (array('.md', '.markdown', '.txt') as $extension) {
        $found = ws_note_import_lookup($stage, $index, $from, $link['name'] . $extension);

        if ($found >= 0) {
            return array('kind' => 'note', 'entry' => $found);
        }
    }

    return array('kind' => 'note', 'entry' => -1);
}

/* ---------------------------------------------------------------------------
   One note file, as it would be written.
   --------------------------------------------------------------------------- */

/**
 * @return string scheme and host, as the export puts before a site link
 */
function ws_note_import_base()
{
    return (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : '';
}

/**
 * The address of a note, as a link in another note's text.
 *
 * @param int $note_id
 * @return string
 */
function ws_note_import_note_url($note_id)
{
    return ws_note_import_base() . PATH . SOFTWARE_DIRECTORY . '/workspace_notes.php?note=' . (int) $note_id;
}

/**
 * The note a file was exported from, when the person may still read it: the
 * id in its front matter, and the moment that note was made, which a note of
 * the same number on another site does not share.
 *
 * @param array $viewer
 * @param array $parsed ws_note_import_parse()
 * @return array|null the row, with access
 */
function ws_note_import_match($viewer, $parsed)
{
    if (((int) $parsed['origin'] <= 0) || ((int) $parsed['origin_created'] <= 0)) {
        return null;
    }

    $note = ws_note_for($viewer, (int) $parsed['origin'], 'view');

    return ($note && ((int) $note['created_at'] === (int) $parsed['origin_created'])) ? $note : null;
}

/**
 * Where an export put a note's files, from the folder the note's file sits
 * in: beside it (a note of one's own) or a folder up (one under Shared/).
 *
 * @param array  $note
 * @param string $dir
 * @return array[] absolute url => path in the upload, one map a place
 */
function ws_note_import_note_files($note, $dir)
{
    $maps = array();

    foreach (array_unique(array($dir, ws_note_import_dir_of($dir))) as $root) {
        $map = array();

        foreach (ws_note_export_attachments($note) as $file) {
            $map[$file['url']] = ws_note_import_path($root, $file['zip']);
        }

        $maps[] = $map;
    }

    return $maps;
}

/**
 * One note file of the upload as it would be written for this person: its
 * title, its text with links pointed from the top of the upload, its dates,
 * and, for a file exported from a note they may read or one they brought in
 * before (ws_note_sources), that note, the file laid over it, and whether
 * anything changed.
 *
 * @param array $viewer
 * @param array $stage
 * @param int   $entry
 * @return array ok, error, title, body, merged, created, updated, note, same,
 *               source (provider, external, hash: where it is remembered),
 *               set (what the file was read as, pg_csv_read_state())
 */
function ws_note_import_entry($viewer, $stage, $entry)
{
    $path = (string) $stage['entries'][$entry][0];
    $out = array('ok' => false, 'error' => '', 'title' => ws_note_import_name_title($path), 'body' => '', 'merged' => '', 'created' => 0, 'updated' => 0, 'note' => null, 'same' => false, 'source' => null, 'set' => null);

    if ((int) $stage['entries'][$entry][1] > WS_NOTE_IMPORT_TEXT_MAX) {
        $out['error'] = lang('The file is too long to be a note.');

        return $out;
    }

    $bytes = ws_note_import_read($stage, $entry, WS_NOTE_IMPORT_TEXT_MAX);

    if ($bytes === false) {
        $out['error'] = lang('The file could not be read.');

        return $out;
    }

    $text = ws_note_import_text($bytes, (string) ($stage['encoding'] ?? ''), $out['set']);

    if ($text === null) {
        $out['error'] = pg_csv_open_message($out['set']['error'], $out['set']);

        return $out;
    }

    $parsed = ws_note_import_parse($text, $path, (int) $stage['entries'][$entry][2]);
    $dir = ws_note_import_dir_of($path);

    $out['title'] = $parsed['title'];
    $out['body'] = ws_note_import_root_links($parsed['body'], $dir);
    $out['created'] = $parsed['created'];
    $out['updated'] = $parsed['updated'];

    // Evernote and Keep notes and web pages are laid out as Markdown files
    // whose front matter carries the id they are known by; a Markdown file
    // carries its own, else is known by its path in the upload.
    $out['source'] = array(
        'provider' => (string) ($stage['provider'] ?? 'markdown'),
        'external' => ws_note_source_id('markdown', array('id' => $parsed['source'], 'path' => $path)),
        'hash'     => ws_note_source_hash($parsed['title'], $parsed['body']),
    );

    $note = ws_note_import_match($viewer, $parsed);
    $files = $note ? ws_note_import_note_files($note, $dir) : array();
    $kind = '';

    // A file brought in before: the note it became, while the person may
    // still read it.
    if (!$note) {
        $known = ws_note_source_find((int) $viewer['id'], $out['source']['provider'], $out['source']['external']);
        $note = $known ? ws_note_for($viewer, $known['note_id'], 'view') : null;
        $kind = $note ? ws_note_import_source_kind($known['hash'], $out['source']['hash'], (string) $note['access']) : '';
    }

    // A note behind the reader's closed notes lock is neither compared with
    // the file nor named by its first line: the file waits for the lock to
    // be opened (note_lock.php), as a save into the note would.
    if ($note && function_exists('ws_note_lock_closed') && ws_note_lock_closed($viewer, $note)) {
        $out['error'] = lang('This note is locked. Open it with your PIN.');

        return $out;
    }

    if ($note) {
        $refs = ws_refs_resolve($viewer, ws_tokens((string) $note['body']));
        $merged = ws_note_import_merge($out['body'], (string) $note['body'], $refs, ws_note_import_base(), $files);

        $out['note'] = $note;
        $out['merged'] = $merged;
        $out['same'] = ($kind === 'same') || (($merged === rtrim(str_replace("\r\n", "\n", (string) $note['body'])))
            && ($parsed['title'] === ws_note_title($viewer, $note)));
    }

    // A file with nothing in it but its name (Obsidian makes one for every
    // link clicked before its note was written) is not a note.
    if ((trim($out['body']) === '') && ($parsed['named'] || ($out['title'] === ''))) {
        $out['error'] = lang('The file is empty.');

        return $out;
    }

    $out['ok'] = true;

    return $out;
}

/**
 * How many files a text links to that the upload holds, and how many it
 * links to that it does not (or that a note cannot keep: a refused type, a
 * file too large).
 *
 * @param array  $stage
 * @param array  $index
 * @param int    $entry
 * @param string $body
 * @return array found, missing
 */
function ws_note_import_count_files($stage, $index, $entry, $body)
{
    $found = array();
    $missing = 0;
    $file_max = ws_upload_max_bytes();

    ws_note_import_relink($body, function ($link) use ($stage, $index, $entry, $file_max, &$found, &$missing) {
        $target = ws_note_import_target($stage, $index, $entry, $link);

        if ($target['kind'] !== 'file') {
            return null;
        }

        $file = ($target['entry'] >= 0) ? $stage['entries'][$target['entry']] : null;

        if (!$file || ws_upload_refused($file[0]) || ((int) $file[1] > $file_max)) {
            $missing++;
        } else {
            $found[$target['entry']] = true;
        }

        return null;
    });

    return array('found' => count($found), 'missing' => $missing);
}

/**
 * @param int $count links of one note whose file does not come in
 * @return string
 */
function ws_note_import_files_left_text($count)
{
    return lang(array('string' => '{var:1} linked file(s) are not in the upload or cannot be kept here.', 'vars' => (int) $count));
}

/**
 * What every note file of a staged upload would become, for the screen to
 * show before anything is written. The rows stay in the stage for the
 * batches, which work them out again from the files: a row says what was
 * shown, not what is written.
 *
 * @param array $viewer
 * @param array $stage
 * @return array the stage with rows, capacity (notes the person may still
 *               add), more (note files past WS_NOTE_IMPORT_NOTES_MAX), read_as
 *               (the sentences saying which character sets were read), refused
 *               (why the picked one cannot be, naming the first such file; '')
 */
function ws_note_import_plan($viewer, $stage)
{
    $index = ws_note_import_index($stage);
    $rows = array();
    $stage['read_as'] = array_filter(array(pg_csv_read_text($stage['set'] ?? null)));
    $stage['refused'] = '';

    foreach (array_slice($index['notes'], 0, WS_NOTE_IMPORT_NOTES_MAX) as $entry) {
        $item = ws_note_import_entry($viewer, $stage, $entry);
        $row = array('i' => $entry, 'path' => (string) $stage['entries'][$entry][0], 'title' => $item['title'], 'kind' => 'error', 'note' => 0, 'name' => '', 'error' => $item['error'], 'warnings' => array(), 'files' => 0, 'missing' => 0);

        if (($item['set']['error'] ?? '') !== '') {
            $stage['refused'] = $row['path'] . ': ' . $item['error'];
            break;
        }

        $stage['read_as'][] = pg_csv_read_text($item['set']);

        if (!$item['ok']) {
            $rows[] = $row;
            continue;
        }

        $access = $item['note'] ? (string) $item['note']['access'] : '';
        $body = $item['body'];

        if ($item['note']) {
            $row['note'] = (int) $item['note']['id'];
            $row['name'] = ws_note_title($viewer, $item['note']);
        }

        if ($item['same']) {
            $row['kind'] = 'same';
        } elseif (in_array($access, array('owner', 'edit'), true)) {
            $row['kind'] = 'update';
            $body = $item['merged'];
        } else {
            $row['kind'] = 'new';

            if ($access === 'view') {
                $row['warnings'][] = lang('A note shared with you: it is added as a note of your own.');
            }
        }

        if (mb_strlen($body) > WS_NOTE_MAX) {
            $row['kind'] = 'error';
            $row['error'] = lang(array('string' => 'A note can be at most {var:1} characters long.', 'vars' => WS_NOTE_MAX));
            $rows[] = $row;
            continue;
        }

        $files = ws_note_import_count_files($stage, $index, $entry, $body);
        $row['files'] = $files['found'];

        if ($files['missing'] > 0) {
            $row['missing'] = $files['missing'];
            $row['warnings'][] = ws_note_import_files_left_text($files['missing']);
        }

        $rows[] = $row;
    }

    $stage['read_as'] = array_values(array_unique(array_filter($stage['read_as'])));
    $stage['rows'] = $rows;
    $stage['capacity'] = max(0, WS_NOTE_LIMIT - (int) db_value("SELECT COUNT(*) FROM ws_notes WHERE user_id = '" . (int) $viewer['id'] . "'" . ws_note_own_sql('')));
    $stage['more'] = max(0, count($index['notes']) - WS_NOTE_IMPORT_NOTES_MAX);

    return $stage;
}

/* ---------------------------------------------------------------------------
   Writing.
   --------------------------------------------------------------------------- */

/**
 * The files a note's text links to, kept in the note's folder, and the links
 * pointed at them. For the note a file was exported from, a file its folder
 * holds already is linked again rather than kept twice.
 *
 * @param array  $viewer
 * @param array  $stage  bytes (written so far) grows
 * @param array  $index
 * @param int    $entry
 * @param array  $note   one the person may change, with id
 * @param string $body
 * @param bool   $known  the note was there before the import
 * @param int    $left   set to how many links kept no file
 * @return string
 */
function ws_note_import_attach($viewer, &$stage, $index, $entry, $note, $body, $known, &$left = 0)
{
    $left = 0;
    $have = array();
    $kept = array();

    if ($known) {
        foreach (ws_note_export_attachments($note) as $file) {
            $have[mb_strtolower(pg_basename($file['path']))] = $file['url'];
        }
    }

    return ws_note_import_relink($body, function ($link) use ($viewer, &$stage, $index, $entry, $note, $have, &$kept, &$left) {
        $target = ws_note_import_target($stage, $index, $entry, $link);

        if ($target['kind'] !== 'file') {
            return null;
        }

        $found = $target['entry'];
        $name = ($found >= 0) ? pg_basename((string) $stage['entries'][$found][0]) : pg_basename(($link['kind'] === 'wiki') ? $link['name'] : $link['path']);
        $label = (trim($link['label']) !== '') ? $link['label'] : $name;

        // A file that is not in the upload, or that a note cannot keep, is
        // named; a path to nowhere would only show as written.
        if ($found < 0) {
            $left++;

            return $label;
        }

        if (!isset($kept[$found]) && isset($have[mb_strtolower($name)])) {
            $kept[$found] = $have[mb_strtolower($name)];
        }

        if (!isset($kept[$found])) {
            if (((int) ($stage['bytes'] ?? 0) + (int) $stage['entries'][$found][1]) > WS_NOTE_IMPORT_FILES_BYTES) {
                $left++;

                return $label;
            }

            $bytes = ws_note_import_read($stage, $found, ws_upload_max_bytes());

            if ($bytes === false) {
                $left++;

                return $label;
            }

            $stored = ws_note_file_store_bytes($viewer, $note, $name, $bytes);

            if (!$stored['ok']) {
                $left++;

                return $label;
            }

            $stage['bytes'] = (int) ($stage['bytes'] ?? 0) + strlen($bytes);
            $kept[$found] = $stored['url'];
        }

        return '[' . $label . '](' . $kept[$found] . ')';
    });
}

/**
 * Does a text link to other notes ([[Name]], a link to an .md)?
 *
 * @param array  $stage
 * @param array  $index
 * @param int    $entry
 * @param string $body
 * @return bool
 */
function ws_note_import_links_notes($stage, $index, $entry, $body)
{
    $any = false;

    ws_note_import_relink($body, function ($link) use ($stage, $index, $entry, &$any) {
        if (ws_note_import_target($stage, $index, $entry, $link)['kind'] === 'note') {
            $any = true;
        }

        return null;
    });

    return $any;
}

/**
 * Writes one row of the plan: a new note of the person's own with the dates
 * its file carries, or the note the file was exported from brought up to
 * date (a version of it kept, as with any change). The files the text links
 * to go to the note's folder.
 *
 * @param array  $viewer
 * @param array  $stage
 * @param array  $index
 * @param array  $row
 * @param string $mode update | new (a file exported from here makes a new note)
 * @return array state (added | updated | same | failed), note_id, written
 *               (the note's updated_at after the write), links, left (links
 *               whose file was not kept), error
 */
function ws_note_import_write($viewer, &$stage, $index, $row, $mode)
{
    $entry = (int) $row['i'];
    $item = ws_note_import_entry($viewer, $stage, $entry);
    $failed = function ($error) {
        return array('state' => 'failed', 'note_id' => 0, 'written' => 0, 'links' => false, 'error' => $error);
    };

    if (!$item['ok']) {
        return $failed($item['error']);
    }

    $access = $item['note'] ? (string) $item['note']['access'] : '';

    $remember = function ($note_id) use ($viewer, $item) {
        ws_note_source_save((int) $viewer['id'], $item['source']['provider'], $item['source']['external'], $item['source']['hash'], $note_id);
    };

    if ($item['note'] && $item['same'] && ($mode !== 'new')) {
        $remember((int) $item['note']['id']);

        return array('state' => 'same', 'note_id' => (int) $item['note']['id'], 'written' => 0, 'links' => false, 'error' => '');
    }

    // The note it was exported from, brought up to date.
    if (($mode !== 'new') && in_array($access, array('owner', 'edit'), true)) {
        $note = $item['note'];
        $body = ws_note_import_attach($viewer, $stage, $index, $entry, $note, $item['merged'], true, $left);
        $data = array('note_id' => (int) $note['id'], 'body' => $body);

        if ($item['title'] !== ws_note_title($viewer, $note)) {
            $data['title'] = $item['title'];
        }

        $result = ws_note_save($viewer, $data);

        if (!$result['ok']) {
            return $failed($result['error']);
        }

        $remember((int) $note['id']);

        return array(
            'state'   => 'updated',
            'note_id' => (int) $note['id'],
            'written' => (int) db_value("SELECT updated_at FROM ws_notes WHERE id = '" . (int) $note['id'] . "'"),
            'links'   => ws_note_import_links_notes($stage, $index, $entry, $body),
            'left'    => $left,
            'error'   => '',
        );
    }

    // A new note of the person's own: the checks of any new note, the limit
    // among them.
    $check = ws_note_save_check($viewer, array('note_id' => 0, 'title' => $item['title'], 'body' => $item['body']));

    if (!$check['ok']) {
        return $failed($check['error']);
    }

    $created = ($item['created'] > 0) ? (int) $item['created'] : time();
    $updated = max($created, (int) $item['updated']);
    $title = (string) $check['sets']['title'];
    $body = (string) $check['sets']['body'];

    db("INSERT INTO ws_notes (user_id, title, body, pinned, updated_by, created_at, updated_at)
        VALUES ('" . (int) $viewer['id'] . "', '" . e($title) . "', '" . e($body) . "',
            '0', '" . (int) $viewer['id'] . "', '" . $created . "', '" . $updated . "')");

    $note_id = (int) mysqli_insert_id(db::$con);

    if ($note_id <= 0) {
        return $failed(lang('The note could not be saved.'));
    }

    $remember($note_id);

    $note = ws_note($note_id);
    $linked = ws_note_import_attach($viewer, $stage, $index, $entry, $note, $body, false, $left);

    // Addresses are longer than the names they replace: a note at its limit
    // keeps the names.
    if (($linked !== $body) && (mb_strlen($linked) <= WS_NOTE_MAX)) {
        db("UPDATE ws_notes SET body = '" . e($linked) . "'" . ws_note_revision_sql() . " WHERE id = '" . $note_id . "'");
        $body = $linked;
    }

    if (function_exists('ws_blocks_index')) {
        ws_blocks_index('note', $note_id, $body, (int) $viewer['id']);
    }

    ws_ref_source_write('note', array($note_id => ws_note_ref_tokens($body)));

    return array('state' => 'added', 'note_id' => $note_id, 'written' => $updated, 'links' => ws_note_import_links_notes($stage, $index, $entry, $body), 'left' => $left, 'error' => '');
}

/**
 * Writes the next rows of the plan, for as long as one request should take.
 * The first batch fixes what the person chose (mode, the files left out);
 * a row already written is never written twice. A note written without a
 * file the plan had not named as missing is told among the failed.
 *
 * @param array  $viewer
 * @param array  $stage
 * @param string $mode
 * @param int[]  $skip entries left out
 * @return array done, next, total, counts, failed (this batch's: title, path, error)
 */
function ws_note_import_batch($viewer, &$stage, $mode, $skip)
{
    if (!isset($stage['mode'])) {
        $stage['mode'] = ($mode === 'new') ? 'new' : 'update';
        $stage['skip'] = array_values(array_unique(array_map('intval', (array) $skip)));
        $stage['next'] = 0;
        $stage['results'] = array();
        $stage['counts'] = array('added' => 0, 'updated' => 0, 'same' => 0, 'skipped' => 0, 'failed' => 0);
        $stage['bytes'] = 0;
    }

    $index = ws_note_import_index($stage);
    $skipped = array_flip($stage['skip']);
    $rows = (array) ($stage['rows'] ?? array());
    $total = count($rows);
    $next = (int) $stage['next'];
    $started = microtime(true);
    $failed = array();

    while ($next < $total) {
        if (($next > (int) $stage['next']) && ((microtime(true) - $started) > WS_NOTE_IMPORT_SECONDS)) {
            break;
        }

        $row = $rows[$next];
        $next++;

        if (isset($stage['results'][$row['i']])) {
            continue;
        }

        if (($row['kind'] === 'error') || isset($skipped[(int) $row['i']])) {
            $stage['results'][$row['i']] = array('state' => 'skipped', 'note_id' => 0, 'written' => 0, 'links' => false);
            $stage['counts']['skipped']++;
            continue;
        }

        $result = ws_note_import_write($viewer, $stage, $index, $row, $stage['mode']);

        $stage['results'][$row['i']] = array('state' => $result['state'], 'note_id' => $result['note_id'], 'written' => $result['written'], 'links' => $result['links']);
        $stage['counts'][$result['state']]++;

        if ($result['state'] === 'failed') {
            $failed[] = array('title' => $row['title'], 'path' => $row['path'], 'error' => $result['error']);
        } elseif ((int) ($result['left'] ?? 0) > (int) ($row['missing'] ?? 0)) {
            $failed[] = array('title' => $row['title'], 'path' => $row['path'], 'error' => ws_note_import_files_left_text($result['left']));
        }
    }

    $stage['next'] = $next;

    return array('done' => ($next >= $total), 'next' => $next, 'total' => $total, 'counts' => $stage['counts'], 'failed' => $failed);
}

/**
 * Points the links between the notes just written at the notes they became:
 * [[Name]] and [words](Other.md) to a note of this import, or else to a note
 * of the person's own with that title; one that finds no note reads as its
 * words. A note changed by somebody since the import wrote it is left alone.
 *
 * @param array $viewer
 * @param array $stage
 * @return array done, counts, first (the first note written, to open)
 */
function ws_note_import_finish($viewer, &$stage)
{
    $index = ws_note_import_index($stage);
    $results = (array) ($stage['results'] ?? array());
    $titles = array();
    $first = 0;

    foreach ((array) ($stage['rows'] ?? array()) as $row) {
        $note_id = (int) ($results[$row['i']]['note_id'] ?? 0);

        if ($note_id <= 0) {
            continue;
        }

        if (($first === 0) && in_array($results[$row['i']]['state'], array('added', 'updated'), true)) {
            $first = $note_id;
        }

        foreach (array($row['title'], ws_note_import_name_title($row['path'])) as $name) {
            $key = mb_strtolower(trim((string) $name));

            if (($key !== '') && !isset($titles[$key])) {
                $titles[$key] = $note_id;
            }
        }
    }

    foreach ((array) db_items("SELECT id, title FROM ws_notes WHERE user_id = '" . (int) $viewer['id'] . "'" . ws_note_own_sql('') . " AND title <> '' ORDER BY id") as $own) {
        $key = mb_strtolower(trim((string) $own['title']));

        if (!isset($titles[$key])) {
            $titles[$key] = (int) $own['id'];
        }
    }

    $started = microtime(true);
    $stage['linked'] = (array) ($stage['linked'] ?? array());

    foreach ($results as $entry => $result) {
        if (empty($result['links']) || ((int) $result['note_id'] <= 0) || isset($stage['linked'][$entry])) {
            continue;
        }

        if ((microtime(true) - $started) > WS_NOTE_IMPORT_SECONDS) {
            return array('done' => false, 'counts' => $stage['counts'] ?? array(), 'first' => $first);
        }

        $stage['linked'][$entry] = true;
        $note = db_item("SELECT id, body, updated_at FROM ws_notes WHERE id = '" . (int) $result['note_id'] . "'");

        if (!is_array($note) || ((int) $note['updated_at'] !== (int) $result['written'])) {
            continue;
        }

        $body = ws_note_import_relink((string) $note['body'], function ($link) use ($stage, $index, $entry, $results, $titles) {
            $target = ws_note_import_target($stage, $index, (int) $entry, $link);

            if ($target['kind'] !== 'note') {
                return null;
            }

            $name = ($link['kind'] === 'wiki') ? $link['name'] : $link['path'];
            $note_id = ($target['entry'] >= 0) ? (int) ($results[$target['entry']]['note_id'] ?? 0) : 0;

            if ($note_id <= 0) {
                $note_id = (int) ($titles[mb_strtolower(ws_note_import_name_title($name))] ?? 0);
            }

            $label = (trim($link['label']) !== '') ? $link['label'] : ws_note_import_name_title($name);

            return ($note_id > 0) ? '[' . $label . '](' . ws_note_import_note_url($note_id) . ')' : $label;
        });

        if (($body !== (string) $note['body']) && (mb_strlen($body) <= WS_NOTE_MAX)) {
            db("UPDATE ws_notes SET body = '" . e($body) . "'" . ws_note_revision_sql() . "
                WHERE id = '" . (int) $note['id'] . "' AND updated_at = '" . (int) $note['updated_at'] . "'");
        }
    }

    return array('done' => true, 'counts' => $stage['counts'] ?? array(), 'first' => $first);
}
