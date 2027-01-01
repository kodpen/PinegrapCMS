<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Looking after the database's tables: the catalog of every table with its
 * engine, size and free space, the facts of the database server, OPTIMIZE /
 * CHECK / REPAIR TABLE on one table, and the findings the Database Engine
 * screen (database_engine.php) lists from all of them.
 *
 * db() is not used for the maintenance statements and for information_schema.
 * It answers a failed query with output_error() and ends the request; here a
 * failure is one of the answers - a table the server cannot open, a variable
 * an older server does not know, a lock that could not be had - and the
 * screen has to go on and say so. The plain mysqli calls return false
 * instead, as in includes/fn/innodb.php.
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
 * Every base table of this database, largest first, from one
 * information_schema query.
 *
 * A table whose ENGINE comes back NULL is one whose definition the server
 * could not read; it stays in the list with engine '' (a finding of its own,
 * see pg_db_table_findings()). Its TABLE_COMMENT then holds the server's
 * error, which tells a crashed MyISAM table apart (pg_db_table_marked_crashed()).
 *
 * MySQL 8 serves these statistics from a cache refreshed once a day by
 * default; the session asks for fresh ones first, as pg_innodb_table_status()
 * does. The variable is unknown to MySQL 5.7 and MariaDB and the failed SET
 * is ignored.
 *
 * @return array table => array('engine' => lower case, 'rows' => int,
 *               'data' => float, 'index' => float, 'bytes' => float (data +
 *               index), 'free' => float, 'collation' => string,
 *               'row_format' => string, 'auto_increment' => int|null,
 *               'updated' => string|null, 'comment' => string)
 */
function pg_db_table_catalog()
{
    static $fresh_statistics = false;

    if (!class_exists('db') || empty(db::$con)) {
        return array();
    }

    if (!$fresh_statistics) {
        $fresh_statistics = true;
        @mysqli_query(db::$con, "SET SESSION information_schema_stats_expiry = 0");
    }

    $result = @mysqli_query(db::$con,
        "SELECT
            TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, DATA_FREE,
            TABLE_COLLATION, ROW_FORMAT, AUTO_INCREMENT, UPDATE_TIME, TABLE_COMMENT
        FROM information_schema.TABLES
        WHERE
            (TABLE_SCHEMA = DATABASE())
            AND (TABLE_TYPE = 'BASE TABLE')");

    if (!$result) {
        return array();
    }

    $catalog = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $data = (float) $row['DATA_LENGTH'];
        $index = (float) $row['INDEX_LENGTH'];

        $catalog[(string) $row['TABLE_NAME']] = array(
            'engine' => ($row['ENGINE'] !== null) ? strtolower((string) $row['ENGINE']) : '',
            'rows' => (int) $row['TABLE_ROWS'],
            'data' => $data,
            'index' => $index,
            'bytes' => $data + $index,
            'free' => (float) $row['DATA_FREE'],
            'collation' => (string) $row['TABLE_COLLATION'],
            'row_format' => (string) $row['ROW_FORMAT'],
            'auto_increment' => ($row['AUTO_INCREMENT'] !== null) ? (int) $row['AUTO_INCREMENT'] : null,
            'updated' => ($row['UPDATE_TIME'] !== null) ? (string) $row['UPDATE_TIME'] : null,
            'comment' => (string) $row['TABLE_COMMENT'],
        );
    }

    uasort($catalog, function ($a, $b) {
        if ($a['bytes'] == $b['bytes']) {
            return 0;
        }
        return ($a['bytes'] > $b['bytes']) ? -1 : 1;
    });

    return $catalog;
}

/**
 * The product and version of a database server, from its version string.
 *
 * MariaDB before 11 introduces itself to the client with the replication
 * prefix '5.5.5-', which is not its version. No database access.
 *
 * @param string $version_string SELECT VERSION() or mysqli_get_server_info(),
 *                               e.g. '5.7.44-log', '5.5.5-10.3.39-MariaDB'
 * @return array('product' => 'MySQL' or 'MariaDB', 'version' => '5.7.44',
 *               or '' when no version can be read, 'label' => 'MySQL 5.7.44')
 */
function pg_db_server_version($version_string)
{
    $version_string = (string) $version_string;

    $product = (stripos($version_string, 'mariadb') !== false) ? 'MariaDB' : 'MySQL';

    $version = '';

    if (preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', preg_replace('/^5\.5\.5-/', '', trim($version_string)), $match)) {
        $version = $match[1] . '.' . $match[2] . '.' . ((isset($match[3]) && ($match[3] !== '')) ? $match[3] : '0');
    }

    return array(
        'product' => $product,
        'version' => $version,
        'label' => trim($product . ' ' . $version),
    );
}

/**
 * Whether the schema can be built on this server: MySQL 5.7 or later, or
 * MariaDB 10.2 or later.
 *
 * The schema puts UNIQUE keys and indexes on VARCHAR(255) columns, 1020
 * bytes in utf8mb4. MySQL 5.6 and MariaDB 10.1 allow 767 bytes per key
 * unless innodb_large_prefix is on and each table is created with
 * ROW_FORMAT=DYNAMIC; neither is their default and a shared host cannot
 * change it, so the upgrade stopped at 2026.1.21 with error 1071. A
 * version that cannot be read is not refused. No database access.
 *
 * @param array $server pg_db_server_version()
 * @return bool
 */
function pg_db_server_supported($server)
{
    if ((!is_array($server)) || (empty($server['version']))) {
        return true;
    }

    $minimum = ($server['product'] == 'MariaDB') ? '10.2.0' : '5.7.0';

    return version_compare($server['version'], $minimum, '>=');
}

/**
 * What the database server is and how it is set up, for the screen to show.
 *
 * Each value is asked on its own: a variable that one server or version does
 * not have (tx_isolation is gone from MySQL 8, transaction_isolation is new
 * in MariaDB 11.1) leaves that value null and nothing else.
 *
 * @return array('version', 'database', 'charset', 'collation',
 *               'connection_charset', 'page_size', 'buffer_pool',
 *               'file_per_table', 'row_format', 'strict_mode',
 *               'max_allowed_packet', 'default_engine', 'sql_mode',
 *               'isolation', 'wait_timeout', 'max_connections', 'uptime',
 *               'threads_connected'), every value a string or null
 */
function pg_db_server_facts()
{
    $facts = array(
        'version' => null,
        'database' => null,
        'charset' => null,
        'collation' => null,
        'connection_charset' => null,
        'page_size' => null,
        'buffer_pool' => null,
        'file_per_table' => null,
        'row_format' => null,
        'strict_mode' => null,
        'max_allowed_packet' => null,
        'default_engine' => null,
        'sql_mode' => null,
        'isolation' => null,
        'wait_timeout' => null,
        'max_connections' => null,
        'uptime' => null,
        'threads_connected' => null,
    );

    if (!class_exists('db') || empty(db::$con)) {
        return $facts;
    }

    // The first column of the first row, or null.
    $value = function ($sql, $column = 0) {
        $result = @mysqli_query(db::$con, $sql);
        if (!$result) {
            return null;
        }
        $row = mysqli_fetch_row($result);
        return (is_array($row) && isset($row[$column])) ? (string) $row[$column] : null;
    };

    $facts['version'] = $value("SELECT VERSION()");
    $facts['database'] = $value("SELECT DATABASE()");
    $facts['charset'] = $value("SELECT @@character_set_database");
    $facts['collation'] = $value("SELECT @@collation_database");
    $facts['page_size'] = $value("SELECT @@innodb_page_size");
    $facts['buffer_pool'] = $value("SELECT @@innodb_buffer_pool_size");
    $facts['file_per_table'] = $value("SELECT @@innodb_file_per_table");
    $facts['row_format'] = $value("SELECT @@innodb_default_row_format");
    $facts['strict_mode'] = $value("SELECT @@innodb_strict_mode");
    $facts['max_allowed_packet'] = $value("SELECT @@max_allowed_packet");
    $facts['default_engine'] = $value("SELECT @@default_storage_engine");
    $facts['sql_mode'] = $value("SELECT @@sql_mode");
    $facts['isolation'] = $value("SELECT @@transaction_isolation");

    if ($facts['isolation'] === null) {
        $facts['isolation'] = $value("SELECT @@tx_isolation");
    }

    $facts['wait_timeout'] = $value("SELECT @@wait_timeout");
    $facts['max_connections'] = $value("SELECT @@max_connections");
    $facts['uptime'] = $value("SHOW STATUS LIKE 'Uptime'", 1);
    $facts['threads_connected'] = $value("SHOW STATUS LIKE 'Threads_connected'", 1);

    $connection_charset = @mysqli_character_set_name(db::$con);
    $facts['connection_charset'] = ($connection_charset !== false && $connection_charset !== null) ? (string) $connection_charset : null;

    return $facts;
}

/**
 * The middle of a list of read times: the mean of the middle two for an
 * even count. One slow read among twenty does not move it. No database
 * access.
 *
 * @param array $values milliseconds
 * @return float|null null for an empty list
 */
function pg_db_answer_median($values)
{
    $values = array_map('floatval', array_values((array) $values));

    $count = count($values);

    if ($count == 0) {
        return null;
    }

    sort($values);

    $middle = (int) floor($count / 2);

    if ($count % 2) {
        return $values[$middle];
    }

    return ($values[$middle - 1] + $values[$middle]) / 2;
}

/**
 * The median read time from which the database server counts as slow: a
 * server on the same machine answers a read by key in well under 1 ms.
 *
 * @return float milliseconds
 */
function pg_db_answer_slow_ms()
{
    return 5.0;
}

/**
 * Whether a median read time is slow (pg_db_answer_slow_ms()).
 *
 * @param float|null $median_ms null when nothing could be measured
 * @return bool
 */
function pg_db_answer_slow($median_ms)
{
    return ($median_ms !== null) && ((float) $median_ms >= pg_db_answer_slow_ms());
}

/**
 * The figure of a measure from its read times.
 *
 * @param array $times milliseconds, one per read
 * @return array|null array('median' => float, 'slowest' => float, 'reads'
 *                    => int), or null when nothing was read
 */
function pg_db_answer_time_summary($times)
{
    $times = array_map('floatval', array_values((array) $times));

    if (count($times) == 0) {
        return null;
    }

    return array(
        'median' => pg_db_answer_median($times),
        'slowest' => max($times),
        'reads' => count($times),
    );
}

/**
 * The table and key column the answer time is measured on: the largest
 * InnoDB table whose primary key is one whole-number column. The largest
 * table is the one least likely to sit in the server's memory whole, so it
 * shows what a page's reads cost. No database access.
 *
 * @param array $catalog      pg_db_table_catalog(), largest first
 * @param array $primary_keys table => list of array('column', 'type'), the
 *                            primary key's columns in order
 * @return array|null array('table', 'column'), or null when no table fits
 */
function pg_db_answer_time_pick($catalog, $primary_keys)
{
    $whole_number = array('tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint');

    foreach ((array) $catalog as $table => $row) {
        if (!isset($row['engine']) || ($row['engine'] !== 'innodb')) {
            continue;
        }

        $key = isset($primary_keys[$table]) ? (array) $primary_keys[$table] : array();

        if (count($key) != 1) {
            continue;
        }

        $column = reset($key);

        if (in_array(strtolower((string) $column['type']), $whole_number, true)) {
            return array('table' => (string) $table, 'column' => (string) $column['column']);
        }
    }

    return null;
}

/**
 * The key values of the reads, spread evenly over a table's id range with
 * both ends included. A range shorter than the count is read round again,
 * so a small table still gets every read; a value with no row is still a
 * read by key. No database access.
 *
 * @param int $min   the smallest id
 * @param int $max   the largest id
 * @param int $count how many reads
 * @return array of int, $count of them; empty when the range is (an empty
 *               table)
 */
function pg_db_answer_time_ids($min, $max, $count)
{
    $min = (int) $min;
    $max = (int) $max;
    $count = max(1, (int) $count);

    if ($max < $min) {
        return array();
    }

    $span = $max - $min;

    $ids = array();

    if ($span + 1 <= $count) {
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $min + ($i % ($span + 1));
        }
        return $ids;
    }

    for ($i = 0; $i < $count; $i++) {
        $ids[] = (int) round($min + $span * $i / max(1, $count - 1));
    }

    return $ids;
}

/**
 * How long this database server takes to answer a read by key: twenty
 * single-row reads by primary key spread over the id range of the largest
 * InnoDB table (pg_db_answer_time_pick()), each timed on its own. Nothing is
 * written. SQL_NO_CACHE keeps an old server's query cache out of the
 * figure; a server that refuses the word is read without it.
 *
 * @param array         $catalog pg_db_table_catalog()
 * @param callable|null $read    function ($sql) returning false on failure;
 *                               the screen check passes a slow one
 * @return array|null pg_db_answer_time_summary(), or null when no table fits
 *                    or the reads fail
 */
function pg_db_answer_time($catalog, $read = null)
{
    if (!class_exists('db') || empty(db::$con)) {
        return null;
    }

    if (!is_callable($read)) {
        $read = function ($sql) {
            $result = @mysqli_query(db::$con, $sql);
            if ($result instanceof mysqli_result) {
                mysqli_free_result($result);
            }
            return $result;
        };
    }

    // Two reads, not a join of the two: for a join, MariaDB opens the tables of
    // every database the account can see.
    $result = @mysqli_query(db::$con,
        "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE
        FROM information_schema.COLUMNS
        WHERE (TABLE_SCHEMA = DATABASE()) AND (COLUMN_KEY = 'PRI')");

    if (!$result) {
        return null;
    }

    $types = array();

    while ($row = mysqli_fetch_row($result)) {
        $types[$row[0]][$row[1]] = (string) $row[2];
    }

    $result = @mysqli_query(db::$con,
        "SELECT TABLE_NAME, COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE (TABLE_SCHEMA = DATABASE()) AND (CONSTRAINT_NAME = 'PRIMARY')
        ORDER BY TABLE_NAME, ORDINAL_POSITION");

    if (!$result) {
        return null;
    }

    $primary_keys = array();

    while ($row = mysqli_fetch_row($result)) {
        if (isset($types[$row[0]][$row[1]])) {
            $primary_keys[(string) $row[0]][] = array('column' => (string) $row[1], 'type' => $types[$row[0]][$row[1]]);
        }
    }

    $pick = pg_db_answer_time_pick($catalog, $primary_keys);

    if ($pick === null) {
        return null;
    }

    $table = '`' . str_replace('`', '``', $pick['table']) . '`';
    $column = '`' . str_replace('`', '``', $pick['column']) . '`';

    $result = @mysqli_query(db::$con, "SELECT MIN($column), MAX($column) FROM $table");
    $range = $result ? mysqli_fetch_row($result) : null;

    if (!is_array($range) || ($range[0] === null)) {
        return null;
    }

    $no_cache = 'SQL_NO_CACHE ';
    $times = array();

    foreach (pg_db_answer_time_ids($range[0], $range[1], 20) as $id) {
        $sql = "SELECT " . $no_cache . "$column FROM $table WHERE $column = " . (int) $id;

        $start = microtime(true);
        $answer = $read($sql);
        $took = (microtime(true) - $start) * 1000;

        if (($answer === false) && ($no_cache !== '')) {
            $no_cache = '';
            $sql = "SELECT $column FROM $table WHERE $column = " . (int) $id;
            $start = microtime(true);
            $answer = $read($sql);
            $took = (microtime(true) - $start) * 1000;
        }

        if ($answer === false) {
            return null;
        }

        $times[] = $took;
    }

    return pg_db_answer_time_summary($times);
}

/**
 * The answer time as the Database Engine screen prints it: "6.2 ms (slowest
 * 41 ms)", with pg_db_answer_ms(). No database access.
 *
 * @param array|null $summary pg_db_answer_time()
 * @return string '—' without a figure
 */
function pg_db_answer_time_label($summary)
{
    if (!is_array($summary) || !isset($summary['median'])) {
        return '—';
    }

    return lang(array(
        'string' => '{var:1} ms (slowest {var:2} ms)',
        'vars' => array(pg_db_answer_ms($summary['median']), pg_db_answer_ms($summary['slowest'])),
    ));
}

/**
 * A read time as the screen and its findings print it: two decimals under
 * 1 ms (a local server answers in a few hundredths), one under 10 ms, none
 * from there on, judged on the rounded figure. No database access.
 *
 * @param float $ms
 * @return string e.g. '0.04', '6.2', '41'
 */
function pg_db_answer_ms($ms)
{
    $ms = (float) $ms;

    // The decimals follow the figure as printed: 9.97 rounds to 10 and is
    // printed as "10", 0.998 as "1.0".
    if (round($ms, 2) < 1) {
        return pg_format_number($ms, 2);
    }

    return pg_format_number($ms, (round($ms, 1) < 10) ? 1 : 0);
}

/**
 * How many hourly medians the record keeps: two days, so the last day's
 * range is always whole.
 *
 * @return int
 */
function pg_db_answer_record_keep()
{
    return 48;
}

/**
 * The file the hourly run keeps its medians in. A cache file, not a table:
 * it is rebuilt by the next run if it is lost.
 *
 * @return string
 */
function pg_db_answer_record_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/db_answer_time.json';
}

/**
 * A record in its one shape, whatever the file held. No database access.
 *
 * @param mixed $record a decoded record file
 * @return array array('checked_at' => unix time of the last run, 0 if none,
 *               'medians' => list of array('at' => unix time, 'ms' => float),
 *               oldest first)
 */
function pg_db_answer_record_clean($record)
{
    $clean = array('checked_at' => 0, 'medians' => array());

    if (!is_array($record)) {
        return $clean;
    }

    $clean['checked_at'] = isset($record['checked_at']) ? max(0, (int) $record['checked_at']) : 0;

    foreach ((isset($record['medians']) && is_array($record['medians'])) ? $record['medians'] : array() as $row) {
        if (is_array($row) && isset($row['at'], $row['ms']) && is_numeric($row['ms'])) {
            $clean['medians'][] = array('at' => (int) $row['at'], 'ms' => (float) $row['ms']);
        }
    }

    return $clean;
}

/**
 * The record with one more run: stamped, its median (if it gave one) added,
 * the oldest past pg_db_answer_record_keep() dropped. No database access.
 *
 * @param array      $record pg_db_answer_record_clean()
 * @param int        $at     unix time of the run
 * @param float|null $median_ms null when nothing could be measured
 * @return array
 */
function pg_db_answer_record_add($record, $at, $median_ms)
{
    $record = pg_db_answer_record_clean($record);
    $record['checked_at'] = (int) $at;

    if ($median_ms !== null) {
        $record['medians'][] = array('at' => (int) $at, 'ms' => (float) $median_ms);
    }

    $record['medians'] = array_slice($record['medians'], -pg_db_answer_record_keep());

    return $record;
}

/**
 * Whether the hourly run is due: an hour since the last one, none yet, or a
 * last one stamped ahead of the clock.
 * No database access.
 *
 * @param array $record pg_db_answer_record_clean()
 * @param int   $now    unix time
 * @return bool
 */
function pg_db_answer_record_due($record, $now)
{
    $record = pg_db_answer_record_clean($record);

    // A stamp ahead of the clock (the server's time was set back) would hold
    // the run off until that hour came round again.
    if ($record['checked_at'] > (int) $now) {
        return true;
    }

    return ((int) $now - $record['checked_at']) >= 3600;
}

/**
 * The medians of the record taken in the last $seconds. No database access.
 *
 * @param array $record  pg_db_answer_record_clean()
 * @param int   $now     unix time
 * @param int   $seconds the window
 * @return array of float
 */
function pg_db_answer_recent($record, $now, $seconds)
{
    $record = pg_db_answer_record_clean($record);
    $from = (int) $now - (int) $seconds;
    $values = array();

    foreach ($record['medians'] as $row) {
        if (($row['at'] > $from) && ($row['at'] <= (int) $now)) {
            $values[] = $row['ms'];
        }
    }

    return $values;
}

/**
 * The median of the last six hours' medians when it is slow
 * (pg_db_answer_slow()): System Status draws its warning row only then. One
 * slow hour among six does not raise it. No database access.
 *
 * @param array $record pg_db_answer_record_clean()
 * @param int   $now    unix time
 * @return float|null null for a healthy server or no record
 */
function pg_db_answer_slow_row($record, $now)
{
    $median = pg_db_answer_median(pg_db_answer_recent($record, $now, 6 * 3600));

    return pg_db_answer_slow($median) ? $median : null;
}

/**
 * The lowest and highest hourly median of the last 24 hours. No database
 * access.
 *
 * @param array $record pg_db_answer_record_clean()
 * @param int   $now    unix time
 * @return array|null array('low' => float, 'high' => float, 'runs' => int),
 *                    or null when the record holds none
 */
function pg_db_answer_day_range($record, $now)
{
    $values = pg_db_answer_recent($record, $now, 24 * 3600);

    if (count($values) == 0) {
        return null;
    }

    return array('low' => min($values), 'high' => max($values), 'runs' => count($values));
}

/**
 * The day's range as the Database Engine screen prints it beside the measure
 * of the moment: "last 24 hours 4.1–22 ms", or "last 24 hours 6.2 ms" when
 * the lowest and highest print alike. No database access.
 *
 * @param array|null $range pg_db_answer_day_range()
 * @return string '' without a range
 */
function pg_db_answer_day_label($range)
{
    if (!is_array($range) || !isset($range['low'], $range['high'])) {
        return '';
    }

    $low = pg_db_answer_ms($range['low']);
    $high = pg_db_answer_ms($range['high']);

    // One run, or runs that print alike, is one figure: "6.2–6.2 ms" reads
    // as a mistake.
    if ($low === $high) {
        return lang(array(
            'string' => 'last 24 hours {var:1} ms',
            'vars' => array($low),
        ));
    }

    return lang(array(
        'string' => 'last 24 hours {var:1}–{var:2} ms',
        'vars' => array($low, $high),
    ));
}

/**
 * The record as the file holds it.
 *
 * @return array pg_db_answer_record_clean()
 */
function pg_db_answer_record_read()
{
    $path = pg_db_answer_record_path();

    if (!is_file($path)) {
        return pg_db_answer_record_clean(null);
    }

    return pg_db_answer_record_clean(@json_decode((string) @file_get_contents($path), true));
}

/**
 * The general job's hourly pass: DA1's measure (pg_db_answer_time(), twenty
 * reads by key) once an hour, its median kept in the record file. The file
 * is stamped before the reads, so a run that stops halfway is not retried on
 * every tick. Between runs this is one small file read.
 *
 * @param callable|null $read stands in for the reads (pg_db_answer_time())
 * @return array|null the measure, or null when not due or nothing measured
 */
function pg_db_answer_hourly_run($read = null)
{
    $now = time();
    $record = pg_db_answer_record_read();

    if (!pg_db_answer_record_due($record, $now)) {
        return null;
    }

    $path = pg_db_answer_record_path();

    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }

    // The general job is not locked against itself: two ticks side by side
    // both found the run due and each added a median for the same hour. The
    // one that does not get the lock leaves the run to the other, and the
    // holder reads the record again under it.
    $lock = @fopen($path . '.lock', 'c');

    if (($lock === false) || !@flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock !== false) {
            fclose($lock);
        }
        return null;
    }

    $record = pg_db_answer_record_read();
    $summary = null;

    if (pg_db_answer_record_due($record, $now)) {
        $stamped = pg_db_answer_record_add($record, $now, null);

        if (@file_put_contents($path, json_encode($stamped), LOCK_EX) !== false) {
            $summary = pg_db_answer_time(pg_db_table_catalog(), $read);

            if (is_array($summary) && isset($summary['median'])) {
                @file_put_contents($path, json_encode(pg_db_answer_record_add($record, $now, $summary['median'])), LOCK_EX);
            }
        }
    }

    flock($lock, LOCK_UN);
    fclose($lock);

    return $summary;
}

/**
 * A statement on this table that another connection is running right now,
 * of the kinds given: typically the ALTER or OPTIMIZE a timed-out request
 * started, which the server carries on with after the web server has given
 * up on the request. Starting another one would only queue behind its
 * metadata lock, and everything else that touches the table would queue
 * behind both.
 *
 * With $table '' any table will do: the screen asks whether anything of the
 * kind is running at all, in one read of the list instead of one per table.
 *
 * Without the PROCESS privilege information_schema.PROCESSLIST still lists
 * the threads of the same database user, and those are the ones that matter
 * here: the software's own requests.
 *
 * @param string $table
 * @param array  $verbs statement beginnings, e.g. 'OPTIMIZE TABLE'
 * @return array|null the PROCESSLIST row (ID, TIME, STATE, INFO), or null when
 *                    there is none or the list cannot be read
 */
function pg_db_running_statement($table, $verbs = array('ALTER TABLE', 'OPTIMIZE TABLE', 'REPAIR TABLE', 'CHECK TABLE'))
{
    if (!class_exists('db') || empty(db::$con)) {
        return null;
    }

    $likes = array();
    $like_values = array();

    foreach ((array) $verbs as $verb) {
        $verb = trim((string) $verb);
        if ($verb === '') {
            continue;
        }
        $likes[] = "(INFO LIKE ?)";
        $like_values[] = $verb . '%';
    }

    if (count($likes) == 0) {
        return null;
    }

    // DB is the thread's default database; the statements here name their
    // table without a database, so it is the database the table is in.
    $result = db_q(
        "SELECT ID, TIME, STATE, INFO, DB, DATABASE() AS CURRENT_DB
        FROM information_schema.PROCESSLIST
        WHERE
            (ID <> CONNECTION_ID())
            AND (INFO IS NOT NULL)
            AND (" . implode(' OR ', $likes) . ")", $like_values);

    if (!$result) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return pg_db_running_statement_pick($rows, $table, $verbs);
}

/**
 * The first process list row of pg_db_running_statement() that runs one of
 * the statements on the table ('' for any table) in this database.
 *
 * The list holds the threads of every database the user can see, and every
 * one on the server with the PROCESS privilege: another site's ALTER on its
 * own `orders`, or a host's nightly CHECK of all databases, is not a
 * statement on this site's table.
 *
 * No database access.
 *
 * @param array  $rows  rows with ID, TIME, STATE, INFO, DB (the thread's
 *                      database) and CURRENT_DB (this connection's)
 * @param string $table
 * @param array  $verbs
 * @return array|null
 */
function pg_db_running_statement_pick($rows, $table, $verbs)
{
    $verb_patterns = array();

    foreach ((array) $verbs as $verb) {
        $verb = trim((string) $verb);
        if ($verb !== '') {
            $verb_patterns[] = preg_replace('/\s+/', '\s+', preg_quote($verb, '/'));
        }
    }

    if (count($verb_patterns) == 0) {
        return null;
    }

    // The table is the first name after the verb, or any name of the list
    // OPTIMIZE, CHECK and REPAIR accept ("CHECK TABLE a, b").
    if ((string) $table === '') {
        $pattern = '/^\s*(?:' . implode('|', $verb_patterns) . ')\s/i';
    } else {
        $pattern = '/(?:' . implode('|', $verb_patterns) . ')\s+(?:`?[A-Za-z0-9_$]+`?\s*,\s*)*`?'
            . preg_quote((string) $table, '/') . '`?(?![A-Za-z0-9_$])/i';
    }

    foreach ((array) $rows as $row) {
        if (!isset($row['DB'], $row['CURRENT_DB']) || ((string) $row['DB'] !== (string) $row['CURRENT_DB'])) {
            continue;
        }
        if (preg_match($pattern, (string) $row['INFO'])) {
            return $row;
        }
    }

    return null;
}

/**
 * The file that says an OPTIMIZE TABLE has started and not yet ended:
 * {"table": ..., "started": unix time, "pid": ...}. Separate from the
 * conversion marker (pg_innodb_temp_marker()): an OPTIMIZE that died would
 * otherwise read as an aborted conversion of the same table.
 *
 * @return string
 */
function pg_db_optimize_marker()
{
    return PG_FUNCTIONS_DIR . '/data/temp/db_optimize.json';
}

/**
 * Whether a result row of OPTIMIZE, CHECK or REPAIR TABLE says the statement
 * did not do its work.
 *
 * Besides an 'error' row, the server answers a failed operation with a
 * 'status' row alone ("Operation failed", "Invalid argument", "Operation need
 * committed state", "Unknown - internal error N during operation"), and an
 * engine that has no such operation with the note "The storage engine for
 * the table doesn't support repair". InnoDB's note "Table does not support
 * optimize, doing recreate + analyze instead" is not one: the rebuild follows
 * and ends with status OK. No database access.
 *
 * @param array $message a 'messages' row (Msg_type, Msg_text)
 * @return bool
 */
function pg_db_admin_message_failed($message)
{
    $type = strtolower(trim(isset($message['Msg_type']) ? (string) $message['Msg_type'] : ''));
    $text = strtolower(trim(isset($message['Msg_text']) ? (string) $message['Msg_text'] : ''));

    if ($type === 'error') {
        return true;
    }

    if ($type === 'status') {
        foreach (array('operation failed', 'invalid argument', 'operation need committed state', 'unknown - internal error') as $failed) {
            if (strpos($text, $failed) === 0) {
                return true;
            }
        }
    }

    return (strpos($text, 'storage engine for the table doesn\'t support') !== false);
}

/**
 * Runs one table maintenance statement (OPTIMIZE, CHECK or REPAIR TABLE, and
 * the online rebuild of pg_visitor_shrink_run()) the way all of them are
 * run: the name is checked against the database's own list,
 * nothing starts while another maintenance statement on the table is running,
 * the wait for the metadata lock is bounded, and the rows the server answers
 * with come back as 'messages'.
 *
 * These statements report most failures as result rows (Msg_type 'error')
 * rather than as a failed query; both end up in the answer.
 *
 * @param string $table
 * @param string $statement the statement, with {table} where the quoted name
 *                          goes
 * @param array  $result    the answer to fill in
 * @param string $marker    a marker file to hold for the statement's duration,
 *                          or ''
 * @param int    $lock_wait_seconds how long the statement may wait for the
 *                          table's metadata lock, at its start and, for a
 *                          rebuild, at its end
 * @return array $result with 'state' 'missing', 'running', 'busy', 'failed'
 *               or 'ran', and 'catalog' => the table's catalog row before
 */
function pg_db_run_table_statement($table, $statement, $result, $marker = '', $lock_wait_seconds = 20)
{
    // The name goes into the statement between backticks: it must look like
    // one of the software's names and be a table this database has.
    if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
        $result['error'] = lang('invalid table name');
        return $result;
    }

    if (!class_exists('db') || empty(db::$con)) {
        $result['error'] = lang('no database connection');
        return $result;
    }

    $catalog = pg_db_table_catalog();

    if (!isset($catalog[$table])) {
        $result['state'] = 'missing';
        return $result;
    }

    $result['catalog'] = $catalog[$table];

    $running = pg_db_running_statement($table);

    if ($running !== null) {
        $result['state'] = 'running';
        $result['running_seconds'] = (int) $running['TIME'];
        return $result;
    }

    if ($marker !== '') {
        $marker_directory = dirname($marker);

        if (!is_dir($marker_directory)) {
            @mkdir($marker_directory, 0755, true);
        }

        @file_put_contents($marker, json_encode(array(
            'table' => $table,
            'started' => time(),
            'pid' => (function_exists('getmypid') ? getmypid() : 0),
        )), LOCK_EX);
    }

    // A bounded wait for the metadata lock, put back afterwards: the same
    // connection carries on with the rest of the request. Without it the
    // statement waits as long as the server's default (a year), and every
    // query on the table queues behind the waiting statement.
    $previous_wait = null;

    $previous_result = @mysqli_query(db::$con, "SELECT @@SESSION.lock_wait_timeout");

    if ($previous_result) {
        $previous_row = mysqli_fetch_row($previous_result);
        if (isset($previous_row[0])) {
            $previous_wait = (int) $previous_row[0];
        }
    }

    db_q("SET SESSION lock_wait_timeout = ?", array(max(1, (int) $lock_wait_seconds)));

    $started = microtime(true);

    $done = @mysqli_query(db::$con, str_replace('{table}', '`' . $table . '`', $statement));

    $result['seconds'] = round(microtime(true) - $started, 1);

    $errors = array();

    if (!$done) {
        $result['errno'] = (int) mysqli_errno(db::$con);
        $result['error'] = (string) mysqli_error(db::$con);
    } elseif ($done instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($done)) {
            $message = array(
                'Table' => isset($row['Table']) ? (string) $row['Table'] : '',
                'Op' => isset($row['Op']) ? (string) $row['Op'] : '',
                'Msg_type' => isset($row['Msg_type']) ? (string) $row['Msg_type'] : '',
                'Msg_text' => isset($row['Msg_text']) ? (string) $row['Msg_text'] : '',
            );
            $result['messages'][] = $message;
            if (pg_db_admin_message_failed($message)) {
                $errors[] = $message['Msg_text'];
            }
        }
    }

    if ($previous_wait !== null) {
        db_q("SET SESSION lock_wait_timeout = ?", array((int) $previous_wait));
    }

    if ($marker !== '') {
        @unlink($marker);
    }

    $lock_wait = ($result['errno'] == 1205);

    foreach ($errors as $error) {
        if (stripos($error, 'lock wait timeout') !== false) {
            $lock_wait = true;
        }
    }

    if ($lock_wait) {
        $result['state'] = 'busy';
    } elseif (!$done) {
        $result['state'] = 'failed';
    } elseif (count($errors) > 0) {
        $result['state'] = 'failed';
        $result['error'] = implode('; ', array_unique($errors));
    } else {
        $result['state'] = 'ran';
    }

    return $result;
}

/**
 * Reads the statistics of one InnoDB table anew, after a statement that
 * copied it.
 *
 * On MariaDB an ALTER TABLE that copies a table leaves it without any, and
 * the server counts again only after a tenth of its rows changed or after a
 * restart: until then a query may read the table whole although an index
 * fits. ANALYZE reads a few pages of each index, whatever the table's size.
 * A table on another engine is left alone: there ANALYZE reads every key.
 *
 * A refusal stops nothing and is no failure of what the caller did; it goes
 * to the server's error log.
 *
 * @param string $table
 * @return bool whether the statistics were read
 */
function pg_db_refresh_statistics($table)
{
    if (!class_exists('db') || empty(db::$con)) {
        return false;
    }

    $table = (string) $table;

    $row = db_q(
        "SELECT ENGINE, @@SESSION.lock_wait_timeout
        FROM information_schema.TABLES
        WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_NAME = ?)", array($table));
    $row = $row ? mysqli_fetch_row($row) : null;

    if (!is_array($row) || (strtolower((string) $row[0]) !== 'innodb')) {
        return false;
    }

    // Not worth a wait behind a statement that holds the table.
    @mysqli_query(db::$con, "SET SESSION lock_wait_timeout = 2");

    $answer = @mysqli_query(db::$con, 'ANALYZE TABLE `' . str_replace('`', '``', $table) . '`');
    $error = $answer ? '' : (string) mysqli_error(db::$con);

    while (($answer instanceof mysqli_result) && ($message = mysqli_fetch_assoc($answer))) {
        if (pg_db_admin_message_failed($message)) {
            $error = (string) $message['Msg_text'];
        }
    }

    db_q("SET SESSION lock_wait_timeout = ?", array((int) $row[1]));

    if ($error !== '') {
        error_log('Pinegrap: the statistics of the table ' . $table . ': ' . $error);
    }

    return ($error === '');
}

/**
 * The health caches that a CHECK or REPAIR outdates: the hourly table sweep
 * and the System Status widget built on it.
 */
function pg_db_forget_health_caches()
{
    foreach (array('db_health_cache.json', 'system_status_cache.json') as $cache) {
        $cache_file = PG_FUNCTIONS_DIR . '/data/temp/' . $cache;
        if (file_exists($cache_file)) {
            @unlink($cache_file);
        }
    }
}

/**
 * OPTIMIZE TABLE on one table: gives the free space inside it back.
 *
 * On MyISAM it rewrites the data file without the holes deleted rows left
 * and writes wait meanwhile; on InnoDB it rebuilds the table (the server
 * answers with the note "Table does not support optimize, doing recreate +
 * analyze instead", which is not an error) while the site keeps writing.
 * Either way it may run for minutes on a large table, so the marker file
 * says it is under way: a request that dies under it leaves the marker, and
 * the screen reports the OPTIMIZE that did not finish.
 *
 * The answer's 'state':
 *   missing   the table is not in this database
 *   running   another connection is running a maintenance statement on it
 *             ('running_seconds')
 *   busy      the table's lock could not be had within 20 s (MySQL 1205)
 *   failed    the statement failed, or a row of its answer says it did not
 *             do its work (pg_db_admin_message_failed(); 'errno', 'error')
 *   done      optimized; 'bytes_after' and 'free_after' read afresh
 *
 * @param string $table
 * @return array('state', 'table', 'seconds', 'bytes_before', 'bytes_after',
 *               'free_before', 'free_after', 'messages', 'errno', 'error',
 *               'running_seconds')
 */
function pg_db_optimize_table($table)
{
    $table = (string) $table;

    $result = array(
        'state' => 'failed',
        'table' => $table,
        'seconds' => 0.0,
        'bytes_before' => 0.0,
        'bytes_after' => 0.0,
        'free_before' => 0.0,
        'free_after' => 0.0,
        'messages' => array(),
        'errno' => 0,
        'error' => '',
        'running_seconds' => 0,
    );

    $result = pg_db_run_table_statement($table, "OPTIMIZE TABLE {table}", $result, pg_db_optimize_marker());

    if (isset($result['catalog'])) {
        $result['bytes_before'] = $result['catalog']['bytes'];
        $result['free_before'] = $result['catalog']['free'];
        $result['bytes_after'] = $result['catalog']['bytes'];
        $result['free_after'] = $result['catalog']['free'];
        unset($result['catalog']);
    }

    if ($result['state'] === 'ran') {
        $result['state'] = 'done';

        $after = pg_db_table_catalog();

        if (isset($after[$table])) {
            $result['bytes_after'] = $after[$table]['bytes'];
            $result['free_after'] = $after[$table]['free'];
        }
    }

    return $result;
}

/**
 * CHECK TABLE ... MEDIUM on one table: reads every row and checks the links
 * between rows and index entries.
 *
 * The answer's 'state':
 *   missing, running, busy, failed  as for pg_db_optimize_table()
 *   ok      every row of the answer says OK, or is a status or note without
 *           "error" or "corrupt" in it
 *   issue   a row of the answer is a warning or an error, or mentions an
 *           error or corruption ('messages' says what)
 *
 * @param string $table
 * @return array('state', 'table', 'seconds', 'messages', 'errno', 'error',
 *               'running_seconds')
 */
function pg_db_check_table($table)
{
    $table = (string) $table;

    $result = array(
        'state' => 'failed',
        'table' => $table,
        'seconds' => 0.0,
        'messages' => array(),
        'errno' => 0,
        'error' => '',
        'running_seconds' => 0,
    );

    $result = pg_db_run_table_statement($table, "CHECK TABLE {table} MEDIUM", $result);

    unset($result['catalog']);

    // A failed row is a finding of the check here, not a failure of it:
    // MyISAM answers a crashed table with Msg_type 'error'.
    if (($result['state'] === 'ran') || (($result['state'] === 'failed') && ($result['errno'] == 0) && (count($result['messages']) > 0))) {

        $issue = false;

        foreach ($result['messages'] as $message) {
            $type = strtolower($message['Msg_type']);
            $text = $message['Msg_text'];

            if (in_array($type, array('error', 'warning'), true)
                || pg_db_admin_message_failed($message)
                || (stripos($text, 'error') !== false)
                || (stripos($text, 'corrupt') !== false)) {
                $issue = true;
            }
        }

        $result['state'] = $issue ? 'issue' : 'ok';
        $result['error'] = '';
    }

    if (in_array($result['state'], array('ok', 'issue', 'failed'), true)) {
        pg_db_forget_health_caches();
    }

    return $result;
}

/**
 * Whether a table the server could not read is a crashed MyISAM or Aria
 * table. MySQL 5.7 and MariaDB cannot open such a table to fill
 * information_schema.TABLES: ENGINE comes back NULL and TABLE_COMMENT holds
 * the error ("... is marked as crashed and should be repaired", or
 * "Incorrect key file for table ...; try to repair it").
 *
 * @param array $row a pg_db_table_catalog() row
 * @return bool
 */
function pg_db_table_marked_crashed($row)
{
    if (!isset($row['engine']) || ($row['engine'] !== '')) {
        return false;
    }

    $comment = isset($row['comment']) ? (string) $row['comment'] : '';

    return (stripos($comment, 'marked as crashed') !== false)
        || (stripos($comment, 'try to repair') !== false);
}

/**
 * Whether REPAIR TABLE is the tool for a table: one of the engines that have
 * one (MyISAM, Aria, MERGE), or an unreadable table marked as crashed.
 *
 * @param array $row a pg_db_table_catalog() row
 * @return bool
 */
function pg_db_table_repairable($row)
{
    $engine = isset($row['engine']) ? (string) $row['engine'] : '';

    return in_array($engine, array('myisam', 'aria', 'mrg_myisam', 'isam'), true)
        || pg_db_table_marked_crashed($row);
}

/**
 * REPAIR TABLE on one table, for the engines that have one (MyISAM, Aria,
 * MERGE). A table whose engine the server cannot read gets the statement as
 * well: a crashed MyISAM table reads that way, and REPAIR is its fix; on any
 * other table the server answers with its own refusal. InnoDB has no REPAIR: it recovers from its own log when the server
 * starts, and a damaged InnoDB table is restored from a backup.
 *
 * The answer's 'state':
 *   missing, running, busy, failed  as for pg_db_optimize_table()
 *   unsupported  the table's engine cannot be repaired ('error' says why)
 *   repaired     the server answered without an error
 *
 * @param string $table
 * @return array('state', 'table', 'engine', 'seconds', 'messages', 'errno',
 *               'error', 'running_seconds')
 */
function pg_db_repair_table($table)
{
    $table = (string) $table;

    $result = array(
        'state' => 'failed',
        'table' => $table,
        'engine' => '',
        'seconds' => 0.0,
        'messages' => array(),
        'errno' => 0,
        'error' => '',
        'running_seconds' => 0,
    );

    if ((preg_match('/^[a-z0-9_]+$/', $table) === 1) && class_exists('db') && !empty(db::$con)) {

        $catalog = pg_db_table_catalog();

        if (isset($catalog[$table])) {

            $result['engine'] = $catalog[$table]['engine'];

            if (($result['engine'] !== '') && !pg_db_table_repairable($catalog[$table])) {
                $result['state'] = 'unsupported';
                $result['error'] = lang('InnoDB tables cannot be repaired with REPAIR TABLE; InnoDB recovers from its own log, and a damaged InnoDB table is restored from a backup.');
                return $result;
            }
        }
    }

    $result = pg_db_run_table_statement($table, "REPAIR TABLE {table}", $result);

    unset($result['catalog']);

    if ($result['state'] === 'ran') {
        $result['state'] = 'repaired';
    }

    if (in_array($result['state'], array('repaired', 'failed'), true)) {
        pg_db_forget_health_caches();
    }

    return $result;
}

/**
 * The hourly table sweep (check_and_repair_database_tables(), the routine
 * one behind the System Status widget, not the deep one), reduced to the
 * tables that need a look.
 *
 * The routine sweep checks the MyISAM family with CHECK TABLE FAST QUICK and
 * every table for a readable definition; InnoDB tables are read through only
 * by the deep sweep ("Check all tables").
 *
 * @return array('checked_at' => unix time of the last sweep, 0 if none,
 *               'tables' => number of tables in the report,
 *               'issues' => table => list of 'error' | 'check_failed' |
 *               'repaired')
 */
function pg_db_health_report()
{
    $report = check_and_repair_database_tables();

    $cache = @json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/db_health_cache.json'), true);

    $issues = array();

    foreach ((array) $report as $table => $states) {
        $table_issues = array_values(array_unique(array_intersect((array) $states, array('error', 'check_failed', 'repaired'))));
        if (count($table_issues) > 0) {
            $issues[(string) $table] = $table_issues;
        }
    }

    return array(
        'checked_at' => (is_array($cache) && isset($cache['last_check'])) ? (int) $cache['last_check'] : 0,
        'tables' => count((array) $report),
        'issues' => $issues,
    );
}

/**
 * The counts the "Check all tables" notice gives for a
 * check_and_repair_database_tables() report: an error and a check that could
 * not run ('check_failed') are issues, as the findings list shows them; a
 * repair is a repair. No database access.
 *
 * @param array $report table => list of states
 * @return array('issues' => int, 'repaired' => int)
 */
function pg_db_check_summary($report)
{
    $summary = array('issues' => 0, 'repaired' => 0);

    foreach ((array) $report as $states) {
        foreach ((array) $states as $state) {
            if (($state === 'error') || ($state === 'check_failed')) {
                $summary['issues']++;
            } elseif ($state === 'repaired') {
                $summary['repaired']++;
            }
        }
    }

    return $summary;
}

/**
 * The bytes a table's files take, free space included, from its catalog row.
 *
 * MyISAM and Aria report the holes deleted rows left inside the data file as
 * DATA_FREE, and DATA_LENGTH is the whole data file, so the free space is
 * already counted in 'bytes'. InnoDB reports the free extents of the
 * tablespace beside the pages DATA_LENGTH and INDEX_LENGTH count. No
 * database access.
 *
 * @param array $row pg_db_table_catalog() row
 * @return float
 */
function pg_db_table_file_bytes($row)
{
    $bytes = isset($row['bytes']) ? (float) $row['bytes'] : 0.0;
    $free = isset($row['free']) ? (float) $row['free'] : 0.0;

    if (isset($row['engine']) && in_array($row['engine'], array('myisam', 'aria'), true)) {
        return max($bytes, $free);
    }

    return $bytes + $free;
}

/**
 * The tables worth an OPTIMIZE: at least 10 MB of free space inside them,
 * and that space at least a fifth of the file (pg_db_table_file_bytes()). Below 10 MB the gain is not
 * worth rewriting a table for - InnoDB keeps a few MB of free extents in
 * every tablespace by itself - and a large table with a small share of free
 * space is rewritten whole for a few per cent.
 *
 * With innodb_file_per_table off the InnoDB tables live in the shared
 * tablespace, every one of them reports that tablespace's free space as its
 * own, and OPTIMIZE does not shrink it: no InnoDB table is a candidate then.
 *
 * No database access.
 *
 * @param array $catalog pg_db_table_catalog()
 * @param array $facts   pg_db_server_facts() (only 'file_per_table' is read)
 * @return array table names, in catalog order
 */
function pg_db_optimize_candidates($catalog, $facts = array())
{
    $minimum_free = 10485760;
    $minimum_share = 0.2;

    $shared_tablespace = isset($facts['file_per_table']) && ($facts['file_per_table'] !== null)
        && in_array(strtoupper(trim((string) $facts['file_per_table'])), array('0', 'OFF'), true);

    $candidates = array();

    foreach ((array) $catalog as $table => $row) {
        if ($shared_tablespace && isset($row['engine']) && ($row['engine'] === 'innodb')) {
            continue;
        }

        $free = isset($row['free']) ? (float) $row['free'] : 0.0;

        if (($free >= $minimum_free) && ($free >= $minimum_share * pg_db_table_file_bytes($row))) {
            $candidates[] = (string) $table;
        }
    }

    return $candidates;
}

/**
 * What the Database Engine screen has to say about the database, most
 * serious first.
 *
 * No database access: everything comes in through the arguments.
 *
 * @param array $catalog pg_db_table_catalog()
 * @param array $pending pg_innodb_pending_tables(), each row with
 *                       'row_estimate' => pg_innodb_row_estimate() added
 * @param array $health  pg_db_health_report()
 * @param array $facts   pg_db_server_facts()
 * @return array list of array('kind', 'table' => '' or a table name,
 *               'level' => 'danger' | 'warning' | 'info', 'text', 'bytes')
 */
function pg_db_table_findings($catalog, $pending, $health, $facts)
{
    // A table on every backup's critical path from this size on.
    $large_bytes = 104857600;

    // Only the largest few: on a big site every table of the list would be
    // large and the list would say nothing.
    $large_count = 5;

    $catalog = (array) $catalog;
    $pending = (array) $pending;

    $findings = array();

    $table_bytes = function ($table) use ($catalog) {
        return isset($catalog[$table]['bytes']) ? (float) $catalog[$table]['bytes'] : 0.0;
    };

    $unreadable = array();

    foreach ($catalog as $table => $row) {
        if ($row['engine'] === '') {
            $unreadable[$table] = true;
            $findings[] = array(
                'kind' => 'unreadable',
                'table' => (string) $table,
                'level' => 'danger',
                'text' => pg_db_table_marked_crashed($row)
                    ? lang(array('string' => '{var:1}: the table is marked as crashed and should be repaired', 'vars' => array($table)))
                    : lang(array('string' => '{var:1}: the server cannot read the table\'s definition', 'vars' => array($table))),
                'bytes' => $table_bytes($table),
            );
        }
    }

    $health_issues = (isset($health['issues']) && is_array($health['issues'])) ? $health['issues'] : array();

    foreach ($health_issues as $table => $states) {

        // The sweep reports an unreadable table as an error too; it is
        // already in the list above.
        if (isset($unreadable[$table])) {
            continue;
        }

        // The report is up to an hour old: a table dropped since is no
        // longer anything to look at. An empty catalog is one that could not
        // be read, and then the report is all there is.
        if ((count($catalog) > 0) && !isset($catalog[$table])) {
            continue;
        }

        $states = (array) $states;

        if (in_array('error', $states, true)) {
            $level = 'danger';
            $text = lang(array('string' => '{var:1}: the last check found an error in the table', 'vars' => array($table)));
        } elseif (in_array('check_failed', $states, true)) {
            $level = 'danger';
            $text = lang(array('string' => '{var:1}: the last check could not run on the table', 'vars' => array($table)));
        } elseif (in_array('repaired', $states, true)) {
            $level = 'warning';
            $text = lang(array('string' => '{var:1} had an error and was repaired by the last check', 'vars' => array($table)));
        } else {
            continue;
        }

        $findings[] = array(
            'kind' => 'health',
            'table' => (string) $table,
            'level' => $level,
            'text' => $text,
            'bytes' => $table_bytes($table),
        );
    }

    foreach ($pending as $table => $row) {
        if (isset($row['row_estimate']) && is_array($row['row_estimate']) && ($row['row_estimate']['fits'] === false)) {
            $findings[] = array(
                'kind' => 'too_wide',
                'table' => (string) $table,
                'level' => 'warning',
                'text' => pg_innodb_state_text(array('state' => 'too_wide', 'table' => $table, 'row_estimate' => $row['row_estimate'])),
                'bytes' => $table_bytes($table),
            );
        }
    }

    // The InnoDB tables of a shared tablespace are left out here as well
    // (see pg_db_optimize_candidates()).
    foreach (pg_db_optimize_candidates($catalog, $facts) as $table) {
        $free = (float) $catalog[$table]['free'];
        $findings[] = array(
            'kind' => 'fragmented',
            'table' => $table,
            'level' => 'warning',
            'text' => lang(array(
                'string' => '{var:1} holds {var:2} of free space ({var:3} %); OPTIMIZE TABLE gives it back',
                'vars' => array($table, pg_innodb_size_label($free), pg_format_number(100 * $free / max(1, pg_db_table_file_bytes($catalog[$table])), 0)),
            )),
            'bytes' => $free,
        );
    }

    $large = array();

    foreach ($catalog as $table => $row) {
        if ($row['bytes'] >= $large_bytes) {
            $large[$table] = $row['bytes'];
        }
    }

    arsort($large);

    foreach (array_slice($large, 0, $large_count, true) as $table => $bytes) {
        $findings[] = array(
            'kind' => 'large',
            'table' => (string) $table,
            'level' => 'info',
            'text' => lang(array(
                'string' => '{var:1} is {var:2} ({var:3} rows); every backup copies it',
                'vars' => array($table, pg_innodb_size_label($bytes), pg_format_number($catalog[$table]['rows'], 0)),
            )),
            'bytes' => (float) $bytes,
        );
    }

    if (count($pending) > 0) {
        $pending_bytes = 0.0;
        foreach ($pending as $row) {
            $pending_bytes += isset($row['bytes']) ? (float) $row['bytes'] : 0.0;
        }
        $findings[] = array(
            'kind' => 'myisam',
            'table' => '',
            'level' => 'info',
            'text' => lang(array('string' => '{var:1} table(s) are still on MyISAM', 'vars' => array(pg_format_number(count($pending), 0)))),
            'bytes' => $pending_bytes,
        );
    }

    // Server variables come back as 0/1 from SELECT @@...; OFF/ON is
    // accepted as well.
    $is_off = function ($value) {
        return ($value !== null) && in_array(strtoupper(trim((string) $value)), array('0', 'OFF'), true);
    };

    if ($is_off(isset($facts['file_per_table']) ? $facts['file_per_table'] : null)) {
        $findings[] = array(
            'kind' => 'file_per_table',
            'table' => '',
            'level' => 'info',
            'text' => lang('innodb_file_per_table is off: OPTIMIZE TABLE rewrites an InnoDB table but the shared tablespace does not shrink'),
            'bytes' => 0.0,
        );
    }

    if ($is_off(isset($facts['strict_mode']) ? $facts['strict_mode'] : null)) {
        $findings[] = array(
            'kind' => 'strict_mode',
            'table' => '',
            'level' => 'info',
            'text' => lang('innodb_strict_mode is off: a table whose row is too wide is created with a warning and fails later, on write'),
            'bytes' => 0.0,
        );
    }

    // The server's memory for InnoDB against this database's InnoDB tables.
    // Both findings say what to do: the setting is the host's, never the
    // site's.
    $innodb_bytes = 0.0;

    foreach ($catalog as $row) {
        if ($row['engine'] === 'innodb') {
            $innodb_bytes += (float) $row['data'] + (float) $row['index'];
        }
    }

    $host_sets_pool = lang('The host sets innodb_buffer_pool_size; nothing on the site changes it.');

    $answer_time = (isset($facts['answer_time']) && is_array($facts['answer_time'])) ? $facts['answer_time'] : null;

    if (($answer_time !== null) && pg_db_answer_slow($answer_time['median'])) {
        $findings[] = array(
            'kind' => 'answer_slow',
            'table' => '',
            'level' => 'warning',
            'text' => lang(array(
                'string' => 'The database server answers slowly: a read by key takes {var:1} ms; under 1 ms is usual. Every screen pays this for each of its queries.',
                'vars' => array(pg_db_answer_ms($answer_time['median'])),
            )) . ' ' . $host_sets_pool,
            'bytes' => $innodb_bytes,
        );
    }

    $buffer_pool = isset($facts['buffer_pool']) ? $facts['buffer_pool'] : null;

    if (($buffer_pool !== null) && is_numeric($buffer_pool) && ((float) $buffer_pool > 0) && ((float) $buffer_pool < $innodb_bytes)) {
        $findings[] = array(
            'kind' => 'buffer_pool_small',
            'table' => '',
            'level' => 'warning',
            'text' => lang(array(
                'string' => 'InnoDB memory ({var:1}) is smaller than this database\'s InnoDB tables ({var:2}): the server reads them from disk.',
                'vars' => array(pg_innodb_size_label($buffer_pool), pg_innodb_size_label($innodb_bytes)),
            )) . ' ' . $host_sets_pool,
            'bytes' => $innodb_bytes,
        );
    }

    // Danger first, then warning, then info; the larger first within a
    // level, and the order above where that is equal too.
    $rank = array('danger' => 0, 'warning' => 1, 'info' => 2);

    foreach ($findings as $position => $finding) {
        $findings[$position]['position'] = $position;
    }

    usort($findings, function ($a, $b) use ($rank) {
        if ($rank[$a['level']] != $rank[$b['level']]) {
            return ($rank[$a['level']] < $rank[$b['level']]) ? -1 : 1;
        }
        if ($a['bytes'] != $b['bytes']) {
            return ($a['bytes'] > $b['bytes']) ? -1 : 1;
        }
        return ($a['position'] < $b['position']) ? -1 : 1;
    });

    foreach ($findings as $position => $finding) {
        unset($findings[$position]['position']);
    }

    return $findings;
}
