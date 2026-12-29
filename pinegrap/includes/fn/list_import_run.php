<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An import of a list (Import Contacts, Import Users, Import Key Codes,
 * Import Submitted Forms, Import Products) that can be cut off at any place and goes on from
 * the row it reached, writing no row twice.
 *
 * A run keeps its files in data/list_imports, which the server never hands
 * out, under a name made of the screen, the person and the file's content:
 *
 *   json  what the run is: screen, person, file name, headings, choices
 *   rows  the file's rows, one JSON line each: the line number and the cells
 *         of the columns the import reads; no other column is kept
 *   log   what was written so far, one JSON line each, added as it happens
 *   again json and rows of the same file sent again with other choices, until
 *         the person has said whether to go on or begin again
 *
 * The log's lines are ["b", line] as a row begins, ["d"] as it is done, and
 * between them what the row changed in the result (pg_list_run_apply()). A
 * row that is written whole or not at all (product_import_run.php) has its
 * changes in the line that ends it: ["d", [change, …]].
 * Reading it again gives the totals of the whole file; a row begun and not
 * done is the one the run was cut off in, which the screen finishes with
 * what pg_list_run_was(), list_import_run_rows.php (contacts, users),
 * list_import_run_records.php (key codes, submitted forms) and
 * product_import_run.php tell it.
 *
 * The files go when the run is done or given up, else a week after its last
 * row (pg_list_run_sweep()); an import of products pays what its rows are
 * owed first. An erasure of personal data reaches them
 * (list_import_run_erase.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');

// How long a run that was cut off is kept after its last row.
define('PG_LIST_RUN_KEEP', 7 * 86400);

// A row that cut the run off this many times is left out.
define('PG_LIST_RUN_TRIES', 2);

/**
 * The folder of the runs, '' when it cannot be written.
 *
 * @return string
 */
function pg_list_run_directory()
{
    $directory = PG_FUNCTIONS_DIR . '/data/list_imports';

    if (!is_dir($directory)) {
        @mkdir($directory, 0700, true);
    }

    if (!is_dir($directory) || !is_writable($directory)) {
        return '';
    }

    // A second lock, for a server that serves data/ after all.
    if (!is_file($directory . '/.htaccess')) {
        @file_put_contents($directory . '/.htaccess', "Require all denied\n");
    }

    return $directory;
}

/**
 * One file of a run: json, rows, log or lock.
 *
 * @param mixed  $token 32 hex characters, checked before it nears a path
 * @param string $part
 * @return string '' for a token of another shape
 */
function pg_list_run_path($token, $part)
{
    if (!is_string($token) || (preg_match('/^[a-f0-9]{32}$/D', $token) !== 1)) {
        return '';
    }

    return PG_FUNCTIONS_DIR . '/data/list_imports/' . $token . '.' . $part;
}

/**
 * The name of a file's run: the same person sending the same content to the
 * same screen finds the run they left. A file changed in between is another.
 *
 * @param string $kind    one of pg_list_run_screens()
 * @param int    $user_id
 * @param string $path    the CSV file as the screen reads it
 * @param string $escape  how its backslashes are read
 * @return string
 */
function pg_list_run_token($kind, $user_id, $path, $escape = '\\')
{
    return substr(hash('sha256', $kind . '|' . (int) $user_id . '|' . $escape . '|' . hash_file('sha256', $path)), 0, 32);
}

/**
 * Takes a run for this request. The system lets go of it when the process
 * ends, however it ends.
 *
 * @param string $token
 * @return resource|false false while another request has it
 */
function pg_list_run_lock($token)
{
    $path = pg_list_run_path($token, 'lock');

    for ($try = 0; $try < 5; $try++) {
        $handle = @fopen($path, 'c');

        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            return false;
        }

        // The request before may have removed the file it was opened from.
        clearstatcache(true, $path);
        $opened = fstat($handle);
        $stored = @stat($path);

        if ($stored && ($opened['ino'] === $stored['ino'])) {
            return $handle;
        }

        fclose($handle);
    }

    return false;
}

/**
 * @param mixed $token
 * @return array|null
 */
function pg_list_run_head($token)
{
    $path = pg_list_run_path($token, 'json');
    $head = (($path !== '') && is_file($path)) ? json_decode((string) @file_get_contents($path), true) : null;

    return (is_array($head) && isset($head['kind'], $head['user_id'], $head['total'])) ? $head : null;
}

/**
 * One line of a run's file.
 *
 * @param mixed $value
 * @return string without its line end; '' when it cannot be written so
 */
function pg_list_run_line($value)
{
    return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Puts one change into a run's totals. Pure.
 *
 *   ['+', name]              one more
 *   ['+', name, key]         one more of a key
 *   ['=', name, key, value]  a key's value
 *   ['-', name, key]         a key gone
 *   ['>', name, value]       one more in a list
 *   ['0', name]              an emptied list
 *
 * 'doing' and 'refusing' are what a row is about to change, for the row
 * alone: they are in no total.
 *
 * @param array $totals
 * @param array $change
 * @return void
 */
function pg_list_run_apply(array &$totals, array $change)
{
    list($kind, $name) = $change;

    if (($name === 'doing') || ($name === 'refusing')) {
        return;
    }

    if (($kind === '+') && isset($change[2])) {
        $totals[$name][$change[2]] = ($totals[$name][$change[2]] ?? 0) + 1;
    } elseif ($kind === '+') {
        $totals[$name] = ($totals[$name] ?? 0) + 1;
    } elseif ($kind === '=') {
        $totals[$name][$change[2]] = $change[3];
    } elseif ($kind === '-') {
        unset($totals[$name][$change[2]]);
    } elseif ($kind === '>') {
        $totals[$name][] = $change[2];
    } elseif ($kind === '0') {
        $totals[$name] = array();
    }
}

/**
 * What a log says. A last line cut short is left out.
 *
 * @param string $path
 * @param array  $totals the totals of a run with nothing done
 * @return array 'done' rows, 'open' the line of the row begun and not done
 *               (0 for none), 'tries' how often it was begun, 'was' its
 *               changes, 'size' the bytes read, 'totals'
 */
function pg_list_run_read($path, array $totals = array())
{
    $read = array('done' => 0, 'open' => 0, 'tries' => 0, 'was' => array(), 'size' => 0, 'totals' => $totals);
    $handle = is_file($path) ? @fopen($path, 'rb') : false;

    while ($handle && (($text = fgets($handle)) !== false)) {
        $entry = (substr($text, -1) === "\n") ? json_decode($text, true) : null;

        if (!is_array($entry)) {
            break;
        }

        $read['size'] += strlen($text);

        if ($entry[0] === 'b') {
            $read['tries'] = ($read['open'] === $entry[1]) ? $read['tries'] + 1 : 1;
            $read['open'] = $entry[1];
        } elseif ($entry[0] === 'd') {
            foreach ($entry[1] ?? array() as $change) {
                pg_list_run_apply($read['totals'], $change);
            }

            $read['done']++;
            $read['open'] = 0;
            $read['tries'] = 0;
            $read['was'] = array();
        } else {
            pg_list_run_apply($read['totals'], $entry);

            if ($read['open'] > 0) {
                $read['was'][] = $entry;
            }
        }
    }

    if ($handle) {
        fclose($handle);
    }

    return $read;
}

/**
 * Whether a run wrote something and is not finished: its files stay only
 * until then.
 *
 * @param string $token
 * @return array|null its head with 'done' and 'time' (of the last row)
 */
function pg_list_run_unfinished($token)
{
    $head = pg_list_run_head($token);

    if (!$head) {
        return null;
    }

    $path = pg_list_run_path($token, 'log');
    $read = pg_list_run_read($path);

    if (($read['done'] === 0) && ($read['open'] === 0)) {
        return null;
    }

    return array('token' => $token, 'done' => $read['done'], 'time' => (int) @filemtime($path)) + $head;
}

/**
 * The runs kept now.
 *
 * @return array of tokens
 */
function pg_list_run_tokens()
{
    $directory = PG_FUNCTIONS_DIR . '/data/list_imports';
    $tokens = array();

    foreach (is_dir($directory) ? (array) scandir($directory) : array() as $name) {
        if (preg_match('/^([a-f0-9]{32})\./', (string) $name, $match) === 1) {
            $tokens[$match[1]] = $match[1];
        }
    }

    return array_values($tokens);
}

/**
 * A person's own runs of a screen that were cut off.
 *
 * @param string $kind
 * @param int    $user_id
 * @return array of pg_list_run_unfinished()
 */
function pg_list_run_own($kind, $user_id)
{
    $list = array();

    foreach (pg_list_run_tokens() as $token) {
        $head = pg_list_run_head($token);

        if ($head && ($head['kind'] === $kind) && ((int) $head['user_id'] === (int) $user_id) && ($run = pg_list_run_unfinished($token))) {
            $list[] = $run;
        }
    }

    return $list;
}

/**
 * Removes a run's files. The caller has its lock.
 *
 * @param string $token
 * @return void
 */
function pg_list_run_delete($token)
{
    if ((pg_list_run_head($token)['kind'] ?? '') === 'products') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');
        pg_product_run_forget($token);
    }

    foreach (array('json', 'rows', 'log', 'again', 'rows.new', 'log.new', 'lock') as $part) {
        $path = pg_list_run_path($token, $part);

        if (($path !== '') && is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Removes the runs whose last row is PG_LIST_RUN_KEEP old, and what an
 * upload cut off before its first row left. Called by each import and by
 * job.php.
 *
 * @param int|null $now
 * @return int runs removed
 */
function pg_list_run_sweep($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $removed = 0;

    foreach (pg_list_run_tokens() as $token) {
        $last = 0;

        foreach (array('json', 'rows', 'log', 'lock') as $part) {
            $last = max($last, (int) @filemtime(pg_list_run_path($token, $part)));
        }

        if (($last + PG_LIST_RUN_KEEP) > $now) {
            continue;
        }

        $lock = pg_list_run_lock($token);

        if ($lock) {
            $head = pg_list_run_head($token);

            // The bundles and marketplaces must not stay behind the products.
            if ($head && ($head['kind'] === 'products')) {
                pg_list_run_leave(array('token' => $token, 'lock' => $lock, 'head' => $head));
            }

            pg_list_run_delete($token);
            fclose($lock);
            $removed++;
        }
    }

    return $removed;
}

/**
 * The time an erasure of personal data last began, as its mark: a run stops
 * at its next row when it changes.
 *
 * @return string
 */
function pg_list_run_erased_mark()
{
    $path = PG_FUNCTIONS_DIR . '/data/list_imports/erased';

    return is_file($path) ? (string) @file_get_contents($path) : '';
}

/**
 * The rows of an open CSV file that hold anything, by the line they start on.
 *
 * @param resource $handle    past its headings
 * @param string   $separator
 * @param string   $escape    the backslash for a file whose rows are written in
 *                            either of the two ways (pg_csv_row_read())
 * @param int      $line      the line of the first row
 * @return Generator line => cells
 */
function pg_list_run_csv_rows($handle, $separator, $escape, $line)
{
    while ($row = ($escape === '\\') ? pg_csv_row_read($handle, $separator) : fgetcsv($handle, 0, $separator, '"', $escape)) {
        $next = $line + pg_csv_row_lines($row);

        if (!pg_csv_row_blank($row)) {
            yield $line => $row;
        }

        $line = $next;
    }

    fclose($handle);
}

/**
 * The rows a run keeps.
 *
 * @param string $token
 * @return Generator line => cells, null for a row an erasure took out
 */
function pg_list_run_kept_rows($token)
{
    $handle = @fopen(pg_list_run_path($token, 'rows'), 'rb');

    while ($handle && (($text = fgets($handle)) !== false)) {
        list($line, $cells) = json_decode($text, true);
        yield $line => $cells;
    }

    if ($handle) {
        fclose($handle);
    }
}

/**
 * Writes a file's rows, only the cells of the columns that are read. A row
 * an erasure marked on the workbook it comes from keeps its place alone.
 *
 * @param resource $handle
 * @param iterable $rows line => cells
 * @param array    $keys the columns' places in the file
 * @return int|false how many rows, false when they did not fit
 */
function pg_list_run_keep_rows($handle, $rows, array $keys)
{
    $keys = array_flip($keys);
    $total = 0;
    $marks = pg_import_marks_of_workbook();

    foreach ($rows as $line => $row) {
        $text = pg_list_run_line(array($line, pg_import_marked($marks, $row) ? null : (object) array_intersect_key($row, $keys)));

        if ($text === '') {
            // Bytes that are no UTF-8, which JSON does not take.
            $text = pg_list_run_line(array($line, (object) array_map(function ($cell) {
                return mb_convert_encoding((string) $cell, 'UTF-8', 'UTF-8');
            }, array_intersect_key($row, $keys))));
        }

        if (($text === '') || !pg_stream_write_all($handle, $text . "\n")) {
            return false;
        }

        $total++;
    }

    return fflush($handle) ? $total : false;
}

/**
 * Begins, goes on with or begins again a run that pg_list_run_take()
 * (list_import_run_screen.php) gave. The session is let go of meanwhile, so
 * the person's other tabs are answered and are told of the run.
 *
 * @param array         $run    'token' ('' to keep nothing), 'lock',
 *                              'answer': new, go or again, 'head',
 *                              'erased': pg_list_run_erased_mark() as it was
 *                              before the lock was taken
 * @param iterable|null $rows   line => cells, for a new run
 * @param array         $keys   the columns that are read
 * @param array         $totals the totals with nothing done
 * @return string the refusal, plain text; '' when the first row can be read
 */
function pg_list_run_begin(array &$run, $rows, array $keys, array $totals)
{
    $token = $run['token'];
    $full = pg_csv_open_message('write');
    $run += array('open' => 0, 'tries' => 0, 'was' => array(), 'left' => array(), 'done' => 0, 'working' => false, 'totals' => $totals, 'log' => null);
    $run['resumed'] = ($run['answer'] === 'go');
    $run['erased'] = $run['erased'] ?? pg_list_run_erased_mark();

    if ($run['answer'] === 'new') {
        $run['rows'] = @fopen(($token === '') ? 'php://temp' : pg_list_run_path($token, 'rows'), 'w+b');
        $total = $run['rows'] ? pg_list_run_keep_rows($run['rows'], $rows, $keys) : false;

        if ($total === false) {
            if ($token !== '') {
                pg_list_run_delete($token);
            }

            return $full;
        }

        $run['head']['total'] = $total;
        rewind($run['rows']);
    } else {
        $run['rows'] = @fopen(pg_list_run_path($token, 'rows'), 'rb');
    }

    if ($run['answer'] === 'again') {
        pg_list_run_leave($run);

        if (!pg_list_run_take_again($token)) {
            return $full;
        }
    } elseif ($run['resumed']) {
        @unlink(pg_list_run_path($token, 'again'));
    }

    if ($run['resumed']) {
        $read = pg_list_run_read(pg_list_run_path($token, 'log'), $totals);
        $run = array_intersect_key($read, array('open' => 1, 'tries' => 1, 'was' => 1, 'done' => 1, 'totals' => 1)) + $run;

        for ($i = 0; $i < $run['done']; $i++) {
            fgets($run['rows']);
        }
    }

    if ($token !== '') {
        // The log is emptied before the run is described: described with an
        // old log, a new run would go on from the old one's row.
        $run['log'] = @fopen(pg_list_run_path($token, 'log'), 'c+b');
        $kept = $run['log'] && $run['rows'] && ftruncate($run['log'], $run['resumed'] ? $read['size'] : 0) && (fseek($run['log'], 0, SEEK_END) === 0);

        if (!$run['resumed']) {
            $text = pg_list_run_line($run['head']);
            $kept = $kept && ($text !== '') && pg_file_write_whole(pg_list_run_path($token, 'json'), $text);
        }

        if (!$kept) {
            return $full;
        }
    }

    pg_ignore_user_abort(true);
    $run['session'] = pg_session_release();
    pg_list_run_note($run, array('=', 'requests', pg_audit_request_id(), 1));

    return '';
}

/**
 * Keeps the rows of a file whose import was cut off and which is sent again,
 * as this time's choices read them: another character set or another form
 * reads other cells than the ones the run keeps.
 *
 * @param array    $run  'token', 'head'
 * @param iterable $rows line => cells
 * @param array    $keys the columns that are read
 * @return bool
 */
function pg_list_run_keep_again(array $run, $rows, array $keys)
{
    $path = pg_list_run_path($run['token'], 'again');
    $handle = @fopen($path, 'wb');
    $text = pg_list_run_line($run['head']);
    $kept = $handle && ($text !== '') && pg_stream_write_all($handle, $text . "\n") && (pg_list_run_keep_rows($handle, $rows, $keys) !== false);

    if ($handle) {
        fclose($handle);
    }

    if (!$kept) {
        @unlink($path);
    }

    return $kept;
}

/**
 * What the file sent again was read as (pg_list_run_keep_again()).
 *
 * @param string $token
 * @return array|null its head, 'total' counted
 */
function pg_list_run_again_head($token)
{
    $handle = @fopen(pg_list_run_path($token, 'again'), 'rb');
    $head = $handle ? json_decode((string) fgets($handle), true) : null;

    if (is_array($head)) {
        while (fgets($handle) !== false) {
            $head['total']++;
        }
    }

    if ($handle) {
        fclose($handle);
    }

    return is_array($head) ? $head : null;
}

/**
 * Puts the rows of the file sent again in the place of the ones kept. The log
 * is emptied first: cut off in here, nothing is left to go on with, and the
 * file sent once more begins anew.
 *
 * @param string $token
 * @return bool true too where the kept rows serve again
 */
function pg_list_run_take_again($token)
{
    $from = @fopen(pg_list_run_path($token, 'again'), 'rb');

    if (!$from) {
        return true;
    }

    fgets($from);
    $to = pg_file_write_whole(pg_list_run_path($token, 'log'), '') ? @fopen(pg_list_run_path($token, 'rows'), 'wb') : false;
    $taken = (bool) $to;

    while ($taken && (($text = fgets($from)) !== false)) {
        $taken = pg_stream_write_all($to, $text);
    }

    fclose($from);

    if ($to) {
        $taken = fclose($to) && $taken;
    }

    return $taken && @unlink(pg_list_run_path($token, 'again'));
}

/**
 * Ends what a run that was cut off has written, before its rows are given up
 * or begun again (pg_list_run_pay()).
 *
 * @param array $run 'token', 'lock' and 'head'
 * @return void
 */
function pg_list_run_leave(array $run)
{
    if ($run['head']['kind'] === 'products') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');
        pg_product_run_leave($run);

        return;
    }

    // Key codes and submitted forms owe their rows nothing.
    if (!in_array($run['head']['kind'], array('contacts', 'users'), true)) {
        return;
    }

    $path = pg_list_run_path($run['token'], 'log');
    $read = pg_list_run_read($path, array('contacts' => array(), 'audit' => array(), 'joins' => array(), 'announced' => array()));
    $log = @fopen($path, 'r+b');

    if ($log && ftruncate($log, $read['size']) && (fseek($log, 0, SEEK_END) === 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_rows.php');
        $left = array('log' => $log, 'resumed' => true, 'left' => array(), 'totals' => $read['totals']) + $run;
        pg_list_run_pay($left);
        fclose($log);
    }
}

/**
 * Adds a line to a run's log. A run whose log takes no more stops: what it
 * wrote after it would be written again.
 *
 * @param array  $run
 * @param string $text
 * @return void
 */
function pg_list_run_write(array &$run, $text)
{
    if ($run['log'] && (($text === '') || !pg_stream_write_all($run['log'], $text . "\n"))) {
        pg_list_run_stop($run, lang('The server could not keep the state of the import, so it stopped. Free some disk space and continue.'));
    }
}

/**
 * Ends the request with the run left as one that was cut off.
 *
 * @param array  $run
 * @param string $message plain text
 * @return void
 */
function pg_list_run_stop(array &$run, $message)
{
    if ($run['lock']) {
        fclose($run['lock']);
    }

    output_error(h($message) . ' <a href="' . h(pg_list_run_url($run['head']['kind'])) . '">' . h(lang('Continue')) . '</a>');
}

/**
 * Whether an import has to stop before the server ends its request: three
 * tenths of the limit are kept for what follows the last row and the answer.
 * A server that lets the import raise the limit gives it hours. Pure.
 *
 * @param float $elapsed seconds since the request began
 * @param int   $limit   max_execution_time in force, 0 for none
 * @return bool
 */
function pg_list_run_time_over($elapsed, $limit)
{
    return ($limit > 0) && ($elapsed >= ($limit * 0.7));
}

/**
 * The imports that go on: each kind's form, and the screen that shows its
 * result with the liveform that carries it there.
 *
 * @return array kind => form, list, liveform
 */
function pg_list_run_screens()
{
    return array(
        'contacts'        => array('form' => 'import_contacts.php', 'list' => 'view_contacts.php', 'liveform' => 'view_contacts'),
        'users'           => array('form' => 'import_users.php', 'list' => 'view_users.php', 'liveform' => 'view_users'),
        'key_codes'       => array('form' => 'import_key_codes.php', 'list' => 'view_key_codes.php', 'liveform' => 'view_key_codes'),
        'submitted_forms' => array('form' => 'import_submitted_forms.php', 'list' => 'import_submitted_forms.php', 'liveform' => 'import_submitted_forms'),
        'products'        => array('form' => 'import_products.php', 'list' => 'view_products.php', 'liveform' => 'view_products'),
    );
}

/**
 * The form of a kind of import.
 *
 * @param string $kind
 * @return string
 */
function pg_list_run_url($kind)
{
    return pg_list_run_screens()[$kind]['form'];
}

/**
 * Notes a change of the result, in the totals and in the log. A row that is
 * done over notes again what its earlier try noted: that counts once.
 *
 * @param array $run
 * @param array $change see pg_list_run_apply()
 * @return void
 */
function pg_list_run_note(array &$run, array $change)
{
    $text = pg_list_run_line($change);

    if ($run['left'] && (($key = array_search($text, $run['left'], true)) !== false)) {
        unset($run['left'][$key]);

        return;
    }

    pg_list_run_apply($run['totals'], $change);
    pg_list_run_write($run, $text);
}

/**
 * Whether an earlier try of the row at hand noted a change that begins so.
 *
 * @param array $run
 * @param array $start the change's first parts
 * @return array|null the change
 */
function pg_list_run_was(array $run, array $start)
{
    foreach ($run['was'] as $change) {
        if (array_slice($change, 0, count($start)) === $start) {
            return $change;
        }
    }

    return null;
}

/**
 * Ends the row at hand and gives the next one to write. The row a run was
 * cut off in comes again; when it did so PG_LIST_RUN_TRIES times it is left
 * and named, so that it cannot hold the rest up.
 *
 * @param array $run
 * @return array|null 'line' and 'cells'
 */
function pg_list_run_next(array &$run)
{
    $limit = 0;

    // Asked only after a row of this request, so each Continue gets further.
    if ($run['working']) {
        pg_list_run_row_done($run);
        $limit = ($run['token'] !== '') ? (int) ini_get('max_execution_time') : 0;
    }

    while (true) {
        if (pg_list_run_erased_mark() !== $run['erased']) {
            pg_list_run_stop($run, lang('Personal data was erased on this site while the import ran, so it stopped at the row it had reached. Go on with it from the import screen.'));
        }

        $text = fgets($run['rows']);

        if ($text === false) {
            return null;
        }

        if (pg_list_run_time_over(microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)), $limit)) {
            pg_list_run_stop($run, lang(array(
                'string' => 'This server ends a request after {var:1} seconds, so the import stopped between two rows: {var:2} rows are done. Go on with it from the import screen. To import a long file in one go, ask your host to raise max_execution_time.',
                'vars' => array($limit, pg_format_number($run['done'], 0)))));
        }

        list($line, $cells) = json_decode($text, true);
        $tries = ($run['open'] === $line) ? $run['tries'] : 0;
        $run['open'] = $line;

        if ($cells === null) {
            pg_list_run_note($run, array('>', 'problems', array($line, lang('Personal data was erased on this site after the import began, so this row was not imported.'), true)));
        } elseif ($tries >= PG_LIST_RUN_TRIES) {
            pg_list_run_note($run, array('>', 'problems', array($line, lang('The import was cut off at this row more than once, so the row was left out or only partly imported. Check it by hand.'), true)));
        } else {
            $run['left'] = array_map('pg_list_run_line', $run['was']);
            $run['working'] = true;
            pg_list_run_write($run, pg_list_run_line(array('b', $line)));

            return array('line' => $line, 'cells' => $cells);
        }

        pg_list_run_row_done($run);
    }
}

/**
 * @param array $run
 * @return void
 */
function pg_list_run_row_done(array &$run)
{
    pg_list_run_write($run, pg_list_run_line(empty($run['row']) ? array('d') : array('d', $run['row'])));
    $run['row'] = array();
    $run['done']++;
    $run['open'] = 0;
    $run['was'] = array();
    $run['left'] = array();
    $run['working'] = false;
}

/**
 * Ends a run whose result the screen has put into the session: the session
 * is written and the files go. The session remembers whose result it holds:
 * see pg_list_run_unseen().
 *
 * @param array $run
 * @return void
 */
function pg_list_run_finish(array &$run)
{
    $_SESSION['software']['list_run_done'][$run['head']['kind']] = $run['token'];
    pg_session_settle($run['session']);
    fclose($run['rows']);

    if ($run['token'] !== '') {
        fclose($run['log']);
        pg_list_run_delete($run['token']);
        fclose($run['lock']);
    }
}
