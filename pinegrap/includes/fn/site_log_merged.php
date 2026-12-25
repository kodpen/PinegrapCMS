<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site Log with the error_log files mixed in ("Show Error Logs",
 * administrators only): the entries of the files and the rows of the log
 * table as one list, sorted, searched and filtered by type together, and
 * handed out one batch at a time like the plain Site Log.
 *
 * pg_site_log_merged_page() stands in for the list table driver's own query
 * (a source's 'page', includes/fn/list_table.php). In time order without
 * search words the table is asked for one batch only; another sort or a
 * search reads the range, but only a batch of rows is drawn and sent.
 *
 * Loaded by includes/fn/site_log_list.php when the view needs it.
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
 * The error log files the screen knows: place => path. The files need not
 * exist.
 *
 * @return array
 */
function pg_site_log_error_files()
{
    $files = array(
        'software_directory' => PG_FUNCTIONS_DIR . '/error_log',
        'main_directory' => PG_FUNCTIONS_DIR . '/../error_log',
        'installation_directory' => PG_FUNCTIONS_DIR . '/install/error_log',
        // Written by the handlers in includes/fn/errors.php, with its rotated copies.
        'php_errors' => pg_error_log_path(),
        'php_errors_1' => pg_error_log_path() . '.1',
        'php_errors_2' => pg_error_log_path() . '.2',
    );

    // The error log php.ini points at, when it is a file of its own. Read only:
    // it can sit outside the site and be shared with other sites on the host, so
    // the screen's delete action leaves it alone. Checked with @ because outside
    // open_basedir every file call on it warns.
    $ini_file = (string) ini_get('error_log');

    if (($ini_file !== '') && preg_match('#^(/|[A-Za-z]:[\\\\/]|\\\\\\\\)#', $ini_file)
        && @is_file($ini_file) && @is_readable($ini_file)) {
        $ini_real = @realpath($ini_file) ?: $ini_file;

        foreach ($files as $path) {
            if ((@realpath($path) ?: $path) === $ini_real) {
                return $files;
            }
        }

        $files['php_ini'] = $ini_file;
    }

    return $files;
}

/**
 * What the list calls the place of an error log file.
 *
 * @param string $place a key of pg_site_log_error_files()
 * @return string plain text
 */
function pg_site_log_error_place($place)
{
    switch ($place) {
        case 'software_directory':
            return lang('Software Directory');
        case 'main_directory':
            return lang('Main Directory');
        case 'installation_directory':
            return lang('Installation Directory');
        case 'php_errors':
            return lang('Software error log');
        case 'php_errors_1':
        case 'php_errors_2':
            return lang('Rotated software error log');
        case 'php_ini':
            return lang('PHP error log (php.ini)');
    }

    return (string) $place;
}

/**
 * The first id of a place's entries. An entry's id is a whole number, so a
 * selection can name it (pg_list_table_ids()), and above every log_id (an
 * unsigned INT), so in the same second the files' entries follow the table's
 * rows going up.
 *
 * @param string $place a key of pg_site_log_error_files()
 * @return int
 */
function pg_site_log_error_first_id($place)
{
    $order = array('installation_directory', 'main_directory', 'php_errors', 'php_errors_1', 'php_errors_2', 'php_ini', 'software_directory');

    return 5000000000 + (int) array_search($place, $order, true) * 100000000;
}

/**
 * The lines of an error log file. The php.ini log is not rotated by the
 * software and on a shared host it can run to gigabytes: only its last part
 * is read.
 *
 * @param string $path
 * @param int    $tail_bytes the most bytes read, 0 for the whole file
 * @return array
 */
function pg_site_log_error_lines($path, $tail_bytes = 0)
{
    $path = @realpath($path) ?: $path;

    if (!@is_file($path) || !@is_readable($path)) {
        return array();
    }

    if (($tail_bytes > 0) && (@filesize($path) > $tail_bytes)) {
        $handle = @fopen($path, 'rb');

        if ($handle) {
            @fseek($handle, -$tail_bytes, SEEK_END);
            $tail = (string) @fread($handle, $tail_bytes);
            fclose($handle);

            // The first line is cut in the middle.
            return array_slice(explode("\n", str_replace("\r\n", "\n", $tail)), 1);
        }
    }

    return @file($path, FILE_IGNORE_NEW_LINES) ?: array();
}

/**
 * How much of a file the list reads from its end, 0 for the whole file.
 *
 * @param string $place a key of pg_site_log_error_files()
 * @return int bytes
 */
function pg_site_log_error_tail($place)
{
    return ($place === 'php_ini') ? 10 * 1024 * 1024 : 0;
}

/**
 * The time of the oldest entry of the files, read from the start of each: a
 * log is written in the order of time.
 *
 * @param array    $files      pg_site_log_error_files()
 * @param int|null $tail_bytes the part read of the php.ini log; null for
 *                             pg_site_log_error_tail()
 * @return int|null Unix time, or null when no file has an entry
 */
function pg_site_log_error_oldest(array $files, $tail_bytes = null)
{
    $oldest = null;

    foreach ($files as $place => $path) {
        $path = @realpath($path) ?: $path;
        $handle = (@is_file($path) && @is_readable($path)) ? @fopen($path, 'rb') : false;

        if (!$handle) {
            continue;
        }

        $tail = (($place === 'php_ini') && ($tail_bytes !== null)) ? (int) $tail_bytes : pg_site_log_error_tail($place);

        if (($tail > 0) && (@filesize($path) > $tail)) {
            fseek($handle, -$tail, SEEK_END);
            // The first line is cut in the middle.
            fgets($handle);
        }

        $time = null;

        // The lines before the first date are the end of an older entry.
        for ($number = 0; ($number < 1000) && (($line = fgets($handle)) !== false); $number++) {
            if (trim($line) === '') {
                continue;
            }

            $time = pg_site_log_list_entry_time($line)['timestamp'] ?? null;

            if ($time !== null) {
                break;
            }

            $time = @filemtime($path) ?: null;
        }

        fclose($handle);

        if (($time !== null) && (($oldest === null) || ($time < $oldest))) {
            $oldest = $time;
        }
    }

    return $oldest;
}

/**
 * The entries of an error log's lines within a range. A line that starts
 * with a date starts an entry, the lines after it continue it.
 *
 * @param array  $lines
 * @param array  $range      pg_site_log_list_range()'s answer
 * @param string $place      a key of pg_site_log_error_files()
 * @param int    $file_time  the time of an entry whose date cannot be read
 * @return array list of entries as pg_site_log_list_row() takes them;
 *               log_description is the text as the file holds it, in valid
 *               UTF-8 (pg_site_log_error_text())
 */
function pg_site_log_error_entries(array $lines, array $range, $place, $file_time)
{
    $entries = array();
    $first_id = pg_site_log_error_first_id($place);
    $location = h(pg_site_log_error_place($place));
    $user = '[' . lang('SYSTEM') . ']';
    $open = null;
    $time = null;

    $close = function () use (&$entries, &$open, &$time, $range, $file_time, $first_id, $location, $user) {
        $timestamp = ($time === null) ? (int) $file_time : (int) $time;

        if (($open !== null) && ($timestamp >= $range['start']) && ($timestamp <= $range['stop'])) {
            $entries[] = array(
                'log_id' => (string) ($first_id + count($entries)),
                'log_type' => 'Error Log',
                // A log holds whatever was logged. One byte that is not
                // UTF-8 would empty the message on screen, take it out of
                // every search and leave the batch without a cursor.
                'log_description' => pg_json_utf8_substitute(implode("\n", $open)),
                'log_ip' => '',
                'log_user' => $user,
                'log_location' => $location,
                'log_timestamp' => $timestamp,
            );
        }
    };

    foreach ($lines as $line) {
        $line = rtrim($line);
        // The time is read with the zone PHP wrote beside it.
        $entry_time = ($line === '') ? null : pg_site_log_list_entry_time($line);

        if ($entry_time !== null) {
            $close();
            $open = array($line);
            $time = $entry_time['timestamp'];
        } elseif ($open !== null) {
            $open[] = $line;
        } elseif ($line !== '') {
            $open = array($line);
            $time = null;
        }
    }

    $close();

    return $entries;
}

/**
 * An entry with its text as the list shows it: a line from
 * includes/fn/errors.php is one JSON object, shown the way the other
 * entries read.
 *
 * @param array $entry pg_site_log_error_entries()
 * @return array
 */
function pg_site_log_error_text(array $entry)
{
    $described = pg_error_describe_line(trim($entry['log_description']));

    if ($described !== null) {
        $entry['log_description'] = $described;
    }

    return $entry;
}

/**
 * Every error log entry of a range, read once per request (the export asks
 * for one batch after another).
 *
 * @param array $range pg_site_log_list_range()'s answer
 * @return array
 */
function pg_site_log_error_all(array $range)
{
    static $read = array();

    $key = $range['start'] . '-' . $range['stop'];

    if (!isset($read[$key])) {
        $read[$key] = array();

        foreach (pg_site_log_error_files() as $place => $path) {
            $lines = pg_site_log_error_lines($path, pg_site_log_error_tail($place));

            if ($lines) {
                $read[$key] = array_merge($read[$key], pg_site_log_error_entries($lines, $range, $place, @filemtime($path) ?: time()));
            }
        }
    }

    return $read[$key];
}

/**
 * The comparison of two entries in the list's order. The files' entries are
 * not in the database, so text is compared here, in the panel language's
 * order without regard to case. Entries that tie on every level keep the
 * order they were logged in, in the first level's direction.
 *
 * @param array $levels list of array('sort', 'order')
 * @return callable
 */
function pg_site_log_merged_compare(array $levels)
{
    $keys = pg_site_log_list_sort_keys();
    $tie = (($levels[0]['order'] ?? 'desc') === 'desc') ? -1 : 1;

    return function ($a, $b) use ($levels, $keys, $tie) {
        foreach ($levels as $level) {
            $key = $keys[$level['sort']];

            if ($key === 'log_timestamp') {
                $result = ((int) $a[$key]) <=> ((int) $b[$key]);
            } else {
                $x = (string) ($a[$key] ?? '');
                $y = (string) ($b[$key] ?? '');
                $result = ($x === $y) ? 0 : pg_geo_label_compare($x, $y);
            }

            if ($result !== 0) {
                return ($level['order'] === 'desc') ? -$result : $result;
            }
        }

        return $tie * ($a['log_id'] <=> $b['log_id']);
    };
}

/**
 * The text of an entry's row a search word is matched against: what the row
 * shows, cell by cell, its buttons included, as the browser searches a list
 * printed whole (searchText(), assets/js/pg_list_table.js).
 *
 * @param array $entry
 * @return string
 */
function pg_site_log_merged_text(array $entry)
{
    static $badges = null;

    if ($badges === null) {
        $badges = array('site' => lang('Site Log'), 'warn' => lang('Warning'), 'error' => lang('Error Log'));
    }

    $type = pg_site_log_list_type($entry);
    $ip = (string) ($entry['log_ip'] ?? '');
    $text = (string) $entry['log_description'];

    return get_relative_time(array('timestamp' => $entry['log_timestamp'], 'format' => 'plain_text'))
        . "\n" . $badges[$type]
        . "\n" . pg_log_actor($entry['log_user'] ?? '', $ip)
        . "\n" . $text . (pg_site_log_list_is_long($text) ? lang('Show More') : '') . (($type !== 'site') ? lang('Copy') : '')
        . "\n" . (($ip !== '') ? $ip : '—');
}

/**
 * Whether a text holds every search word, and none of the words written
 * with a leading !, by the rule of pgListTurkishMatch()
 * (assets/js/backend.src.js): without regard to case and marks, or folded
 * the Turkish way.
 *
 * @param array  $terms pg_list_search_terms()
 * @param string $text
 * @return bool
 */
function pg_site_log_merged_match(array $terms, $text)
{
    $text = (string) $text;
    $ascii = !preg_match('/[\x80-\xff]/', $text);
    $bare = $ascii ? $text : pg_list_search_bare($text);
    $folded = $ascii ? strtolower($text) : pg_list_search_bare(pg_list_search_fold($text));

    foreach ($terms as $term) {
        $term = (string) $term;
        $negative = (substr($term, 0, 1) === '!');

        if ($negative) {
            $term = str_replace('"', '', substr($term, 1));

            if (mb_strlen($term, 'UTF-8') < 2) {
                continue;
            }
        }

        $found = (strpos($folded, pg_list_search_bare(pg_list_search_fold($term))) !== false)
            || (mb_stripos($bare, pg_list_search_bare($term), 0, 'UTF-8') !== false);

        if ($found === $negative) {
            return false;
        }
    }

    return true;
}

/**
 * Whether an entry is kept by a selection (the export of picked rows), the
 * type filter and the search words.
 *
 * @param array      $entry
 * @param string     $type      site, error, warn, or '' for every type
 * @param array      $terms     pg_list_search_terms()
 * @param array|null $selection pg_list_table_selection_parse()
 * @return bool
 */
function pg_site_log_merged_keeps(array $entry, $type, array $terms, $selection = null)
{
    if ($selection !== null) {
        $picked = ($selection['mode'] === 'ids');

        if (in_array((int) $entry['log_id'], $selection[$picked ? 'ids' : 'except'], true) !== $picked) {
            return false;
        }

        // "Select all" stands for the rows there were when it was pressed.
        if (!$picked && ((int) $entry['log_timestamp'] > (int) $selection['as_of'])) {
            return false;
        }
    }

    if (($type !== '') && (pg_site_log_list_type($entry) !== $type)) {
        return false;
    }

    return !$terms || pg_site_log_merged_match($terms, pg_site_log_merged_text($entry));
}

/**
 * The query for the rows of the log table one batch needs.
 *
 * @param array      $source pg_list_table_source()
 * @param array|null $after  in time order, the entry the batch starts after
 * @param int|null   $need   in time order, the rows needed; null reads
 *                           every row, in no order
 * @param bool       $limits whether the database may stop at $need rows
 * @return array array('sql', 'params')
 */
function pg_site_log_merged_query(array $source, $after, $need, $limits)
{
    $sql = 'SELECT log_id, log_description, log_ip, log_user, log_timestamp FROM log WHERE (' . $source['where'] . ')';
    $params = $source['params'];

    if ($need !== null) {
        $descending = ($source['levels'][0]['order'] === 'desc');

        if ($after !== null) {
            $sign = $descending ? '<' : '>';
            $sql .= ' AND (log_timestamp ' . $sign . '= ?) AND ((log_timestamp ' . $sign . ' ?) OR (log_id ' . $sign . ' ?))';
            $params = array_merge($params, array((string) $after['log_timestamp'], (string) $after['log_timestamp'], (string) $after['log_id']));
        }

        $sql .= $descending ? ' ORDER BY log_timestamp DESC, log_id DESC' : ' ORDER BY log_timestamp ASC, log_id ASC';
        $sql .= $limits ? ' LIMIT ' . (int) $need : '';
    }

    return array('sql' => $sql, 'params' => $params);
}

/**
 * The rows of the log table for one batch.
 *
 * @param array      $source    pg_list_table_source()
 * @param array      $terms     pg_list_search_terms()
 * @param array|null $selection pg_list_table_selection_parse()
 * @param array|null $after     pg_site_log_merged_query()
 * @param int|null   $need      pg_site_log_merged_query()
 * @param bool       $counts    whether 'total' is asked for
 * @return array|false array('entries', 'total' => int or null), or false
 *                     when a query failed
 */
function pg_site_log_merged_rows(array $source, array $terms, $selection, $after, $need, $counts)
{
    $narrowed = ($terms || ($selection !== null));
    $total = null;

    if ($counts && ($need !== null) && !$narrowed) {
        $result = db_q('SELECT COUNT(*) FROM log WHERE (' . $source['where'] . ')', $source['params']);

        if (!$result) {
            return false;
        }

        $total = (int) mysqli_fetch_row($result)[0];
    }

    $query = pg_site_log_merged_query($source, $after, $need, !$narrowed);
    $result = db_q($query['sql'], $query['params']);

    if (!$result) {
        return false;
    }

    $entries = array();
    $found = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        if ($narrowed && !pg_site_log_merged_keeps($row, '', $terms, $selection)) {
            continue;
        }

        $found++;

        if (($need === null) || (count($entries) < $need)) {
            $entries[] = $row;
        } elseif (!$counts) {
            break;
        }
    }

    mysqli_free_result($result);

    return array('entries' => $entries, 'total' => $counts ? (($total === null) ? $found : $total) : null);
}

/**
 * The entries of both sources a batch is taken from, in no order.
 *
 * @param array      $source    pg_list_table_source()
 * @param array      $terms     pg_list_search_terms()
 * @param array|null $selection pg_list_table_selection_parse()
 * @param string     $type      site, error, warn, or '' for every type
 * @param array|null $after     pg_site_log_merged_rows()
 * @param int|null   $need      pg_site_log_merged_rows()
 * @param bool       $counts    pg_site_log_merged_rows()
 * @param array      $errors    pg_site_log_error_all()
 * @return array|false array('entries', 'total' => int), or false when a
 *                     query failed
 */
function pg_site_log_merged_entries(array $source, array $terms, $selection, $type, $after, $need, $counts, array $errors)
{
    $entries = array();
    $total = 0;

    // Rows picked from the files alone ask the table for nothing.
    $picks_files = ($selection !== null) && ($selection['mode'] === 'ids') && $selection['ids']
        && (min($selection['ids']) >= pg_site_log_error_first_id('installation_directory'));

    if ((($type === '') || ($type === 'site')) && !$picks_files) {
        $rows = pg_site_log_merged_rows($source, $terms, $selection, $after, $need, $counts);

        if ($rows === false) {
            return false;
        }

        $entries = $rows['entries'];
        $total = (int) $rows['total'];
    }

    if ($type !== 'site') {
        // In time order and with nothing to look for, a text is only made
        // readable for the rows that are drawn.
        $reads_text = ($need === null) || $terms || ($type !== '');

        foreach ($errors as $entry) {
            if ($reads_text) {
                $entry = pg_site_log_error_text($entry);
            }

            if (pg_site_log_merged_keeps($entry, $type, $terms, $selection)) {
                $entries[] = $entry;
                $total++;
            }
        }
    }

    return array('entries' => $entries, 'total' => $total);
}

/**
 * One batch of the merged list, in the shape of pg_list_table_page().
 *
 * @param array       $source pg_list_table_source(); 'selection' may hold a
 *                            pg_list_table_selection_parse() the list is
 *                            narrowed to
 * @param array       $terms  pg_list_search_terms()
 * @param string|null $cursor the cursor the browser sent back, or null
 * @param int         $batch
 * @param array       $range  pg_site_log_list_range()'s answer
 * @param string      $type   site, error, warn, or '' for every type
 * @param array|null  $errors the files' entries; null reads them
 * @return array|false
 */
function pg_site_log_merged_page(array $source, array $terms, $cursor, $batch, array $range, $type, $errors = null)
{
    // An export in another order than time asks batch after batch: the range
    // is read and sorted once.
    static $kept = array('key' => '', 'entries' => array());

    // The files are read whole, and so is the range for another sort: the
    // rows request gets the memory the screen has.
    $memory = pg_ini_bytes(@ini_get('memory_limit'));

    if (($memory > 0) && ($memory < 512 * 1024 * 1024)) {
        @pg_ini_set('memory_limit', '512M');
    }

    $keys = pg_site_log_list_sort_keys();
    $selection = (isset($source['selection']) && is_array($source['selection'])) ? $source['selection'] : null;

    // Rows picked one by one stay selected when a type button is pressed:
    // they are the rows asked for, whatever type the list shows.
    if (($selection !== null) && ($selection['mode'] === 'ids')) {
        $type = '';
    }

    $data = ($cursor === null) ? null : pg_list_table_cursor_decode($source, $cursor);
    $compare = pg_site_log_merged_compare($source['levels']);
    $by_time = (count($source['levels']) === 1) && ($source['levels'][0]['sort'] === 'time');
    $counts = ($data === null);
    $after = null;

    if ($data !== null) {
        $after = array('log_id' => $data['id']);

        foreach ($source['levels'] as $number => $level) {
            $after[$keys[$level['sort']]] = $data['values'][$number];
        }
    }

    $total = 0;
    $key = $by_time ? '' : md5(serialize(array($range, $type, $terms, $selection, $source['levels'], $source['where'], $source['params'])));

    if (!$counts && ($key !== '') && ($kept['key'] === $key)) {
        $entries = $kept['entries'];
    } else {
        $read = pg_site_log_merged_entries($source, $terms, $selection, $type, $after, $by_time ? $batch + 1 : null, $counts,
            ($type === 'site') ? array() : (($errors === null) ? pg_site_log_error_all($range) : $errors));

        if ($read === false) {
            return false;
        }

        $entries = $read['entries'];
        $total = $read['total'];

        if (!$by_time) {
            usort($entries, $compare);
            $kept = array('key' => $key, 'entries' => $entries);
        }
    }

    if ($after !== null) {
        $entries = array_values(array_filter($entries, function ($entry) use ($compare, $after) {
            return $compare($entry, $after) > 0;
        }));
    }

    if ($by_time) {
        usort($entries, $compare);
    }

    $more = (count($entries) > $batch);
    $entries = array_slice($entries, 0, $batch);
    $next = null;

    if ($more) {
        $last = end($entries);
        $values = array();

        foreach ($source['levels'] as $level) {
            $values[] = $last[$keys[$level['sort']]];
        }

        $next = pg_list_table_cursor_encode($source, $values, $last['log_id']);
    }

    return array(
        'rows' => array_map(function ($entry) {
            return pg_site_log_list_row(isset($entry['log_type']) ? pg_site_log_error_text($entry) : $entry);
        }, $entries),
        'next' => $next,
        'total' => $counts ? $total : null,
        'restarted' => ($cursor !== null) && ($data === null),
    );
}
