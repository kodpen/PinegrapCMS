<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site Log list (view_log.php) on the list table driver
 * (includes/fn/list_table.php), shared by the screen and the driver's rows
 * action (list_table_rows, includes/panel/lists.php).
 *
 * The log keeps six months of events, so a busy site printed thousands of
 * rows on one screen. The list is read one batch at a time, also when it
 * mixes in the error_log files (administrators, "Show Error Logs";
 * includes/fn/site_log_merged.php).
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The date range the action is asked for: two whole numbers of seconds, the
 * start not after the stop. The screen sends the range it shows.
 *
 * @param mixed $start
 * @param mixed $stop
 * @return array|null array('start' => int, 'stop' => int), or null when
 *                    either is not a whole number
 */
function pg_site_log_list_range($start, $stop)
{
    foreach (array($start, $stop) as $value) {
        if (!is_scalar($value) || !preg_match('/^[0-9]{1,11}$/', (string) $value)) {
            return null;
        }
    }

    return array('start' => (int) $start, 'stop' => max((int) $start, (int) $stop));
}

/**
 * The period the screen shows, read from its address. The days are kept as
 * ISO dates and the seconds are those of whole days in the site's time zone,
 * so the End day is included.
 *
 * from and to come from the date fields (the site's date order) or from the
 * screen's own links (ISO). An address saved before the fields carries six
 * numbers instead, start_month to stop_year, and still opens the same days.
 * With neither, or with both fields emptied, the period is the last 30 days.
 * One empty side is open: from the oldest entry, or to today. A date that
 * cannot be read bounds nothing and is handed back for its field.
 *
 * @param array    $request the address's values
 * @param int|null $oldest  when the oldest entry was logged, null when it
 *                          could not be read
 * @param int      $now     the current time
 * @return array array('from', 'to' => ISO dates, from is '' when the period
 *               starts at an oldest entry that was not read,
 *               'start', 'stop' => Unix seconds,
 *               'bad' => array('from'|'to' => the text typed))
 */
function pg_site_log_list_period(array $request, $oldest, $now)
{
    // The seconds pg_site_log_list_range() takes: never negative, at most
    // eleven digits. A day outside is moved to the nearest one inside.
    $first = '1970-01-02';
    $last = '5000-12-31';
    $keep = function ($day) use ($first, $last) {
        return min(max($day, $first), $last);
    };

    $today = date('Y-m-d', $now);
    $midnight = strtotime($today . ' 00:00:00');
    $oldest_day = ($oldest === null) ? '' : $keep(date('Y-m-d', (int) $oldest));
    $days = array('from' => '', 'to' => '');
    $bad = array();
    $all = (($request['view'] ?? '') === 'all');

    if (!$all) {
        $asked = false;

        foreach ($days as $key => $day) {
            $text = is_string($request[$key] ?? null) ? trim($request[$key]) : '';

            if ($text === '') {
                continue;
            }

            $asked = true;
            $day = pg_date_input_iso($text);

            if ($day === '') {
                $bad[$key] = mb_substr($text, 0, 40, 'UTF-8');
            } else {
                $days[$key] = $keep($day);
            }
        }

        if (!$asked && !empty($request['start_month'])) {
            $days = pg_site_log_list_period_parts($request, $midnight, $first, $last);
        }

        if (($days['from'] === '') && ($days['to'] === '')) {
            $days = array('from' => date('Y-m-d', strtotime('-29 days', $midnight)), 'to' => $today);
        }
    }

    // An End before the Start is turned round; an open side never passes the
    // day that was given.
    if (($days['from'] !== '') && ($days['to'] !== '')) {
        $days = array('from' => min($days), 'to' => max($days));
    } elseif ($days['from'] !== '') {
        $days['to'] = max($days['from'], $today);
    } else {
        $days['to'] = ($days['to'] !== '') ? $days['to'] : $today;
        $days['from'] = min($oldest_day, $days['to']);
    }

    return array(
        'from'  => $days['from'],
        'to'    => $days['to'],
        'start' => ($days['from'] === '') ? 0 : strtotime($days['from'] . ' 00:00:00'),
        'stop'  => strtotime($days['to'] . ' 23:59:59'),
        'bad'   => $bad,
    );
}

/**
 * The Site Log's address with the period on screen: its forms post there and
 * the redirect after them leads back there, so the switch and the delete
 * buttons keep the days. Without a period asked for it is the bare address,
 * which rolls with the day. Pure.
 *
 * @param array  $request the address's values (from, to, view, or the parts
 *                        of an older link)
 * @param array  $period  pg_site_log_list_period() of the same values
 * @param string $focus   id of the control the redirect gives focus back to
 * @return string
 */
function pg_site_log_list_address(array $request, array $period, $focus = '')
{
    $query = array();

    if (($request['view'] ?? '') === 'all') {
        $query['view'] = 'all';
    } elseif (!empty($request['from']) || !empty($request['to']) || !empty($request['start_month'])) {
        $query = array_filter(array('from' => $period['from'], 'to' => $period['to']), 'strlen');
    }

    if ($focus !== '') {
        $query['focus'] = $focus;
    }

    return 'view_log.php' . ($query ? '?' . http_build_query($query, '', '&') : '');
}

/**
 * The two days of an address that carries the six numbers. mktime() throws a
 * TypeError for a missing, non-numeric or oversized value, so such a part
 * keeps its default, the last 30 days'.
 *
 * @param array  $request  the address's values
 * @param int    $midnight the start of today
 * @param string $first    the first day the list takes
 * @param string $last     the last day the list takes
 * @return array array('from', 'to' => ISO dates)
 */
function pg_site_log_list_period_parts(array $request, $midnight, $first, $last)
{
    $days = array();

    foreach (array('from' => array('start', strtotime('-29 days', $midnight)), 'to' => array('stop', $midnight)) as $key => $side) {
        $parts = array();

        foreach (array('month' => 'n', 'day' => 'j', 'year' => 'Y') as $part => $letter) {
            $value = $request[$side[0] . '_' . $part] ?? null;
            $parts[$part] = (int) ((is_string($value) && preg_match('/^\d{1,4}$/', $value)) ? $value : date($letter, $side[1]));
        }

        $time = mktime(0, 0, 0, $parts['month'], $parts['day'], $parts['year']);
        $days[$key] = date('Y-m-d', min(max($time, strtotime($first)), strtotime($last)));
    }

    return $days;
}

/**
 * The key of an entry each sort code orders by.
 *
 * @return array
 */
function pg_site_log_list_sort_keys()
{
    return array(
        'time'        => 'log_timestamp',
        'user'        => 'log_user',
        'description' => 'log_description',
        'ip_address'  => 'log_ip',
    );
}

/**
 * The list's sort columns, the kept sort, the key each sorts by and the
 * ORDER BY. Rows that tie on every level keep the order they were logged
 * in, in the first level's direction.
 *
 * @return array array('sort_columns', 'sort_default', 'sort_levels',
 *               'sort_keys', 'tie_direction', 'order_by')
 */
function pg_site_log_list_sort()
{
    $sort_columns = array(
        'time'        => lang('Time'),
        'user'        => lang('User'),
        'description' => lang('Description'),
        'ip_address'  => lang('IP Address'),
    );
    $sort_default = array('sort' => 'time', 'order' => 'desc');

    // pg_list_state() reads a sort from the request only on the screen; the
    // action's JSON body never fills $_REQUEST.
    $sort_levels = pg_list_state('view_log', $sort_columns, $sort_default)['sorts'];

    // Only codes pg_list_state() let through reach pg_list_order_by(), and it
    // writes nothing but these.
    $sort_keys = pg_site_log_list_sort_keys();
    $tie_direction = ($sort_levels[0]['order'] === 'desc') ? 'desc' : 'asc';

    return array(
        'sort_columns' => $sort_columns,
        'sort_default' => $sort_default,
        'sort_levels' => $sort_levels,
        'sort_keys' => $sort_keys,
        'tie_direction' => $tie_direction,
        'order_by' => pg_list_order_by($sort_levels, $sort_keys) . ', log_id ' . $tie_direction,
    );
}

/**
 * Whether a message is clipped to a few lines.
 *
 * @param string $text
 * @return bool
 */
function pg_site_log_list_is_long($text)
{
    return (substr_count((string) $text, "\n") > 2) || (strlen((string) $text) > 300);
}

/**
 * The description cell. error_log entries are often multi-line stack traces
 * that push every other row off the screen, so a long message is clipped to
 * a few lines and can be expanded; an error message gets a copy button.
 *
 * @param string $text     the message, not escaped
 * @param bool   $is_error whether it comes from an error_log file
 * @param string $key      unique on the screen, for the element id
 * @return string
 */
function pg_site_log_list_description($text, $is_error, $key)
{
    $text = (string) $text;

    // convert_text_to_html() already runs nl2br() internally, so it must not be wrapped again.
    $message_html = convert_text_to_html($text);
    $is_long = pg_site_log_list_is_long($text);
    $message_id = 'pg_log_msg_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $key);

    $tools = '';

    if ($is_long) {
        $tools .= '<button type="button" class="btn btn-link btn-sm p-0 text-decoration-none pg-log-toggle"'
            . ' data-target="' . $message_id . '"'
            . ' data-more="' . h(lang('Show More')) . '"'
            . ' data-less="' . h(lang('Show Less')) . '">'
            . '<i class="bi bi-chevron-down me-1" aria-hidden="true"></i><span class="pg-log-toggle-label">' . lang('Show More') . '</span></button>';
    }

    if ($is_error) {
        $tools .= '<button type="button" class="btn btn-link btn-sm p-0 ms-5 text-decoration-none pg-log-copy"'
            . ' data-target="' . $message_id . '"'
            . '>'
            . '<i class="bi bi-clipboard me-1" aria-hidden="true"></i><span class="pg-log-copy-label">' . lang('Copy') . '</span></button>'
            . '<span class="visually-hidden" role="status" aria-live="polite" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></span>';
    }

    $classes = 'pg-log-msg text-break' . ($is_error ? ' pg-log-msg-code' : '') . ($is_long ? ' pg-log-clip' : '');
    $output = '<div id="' . $message_id . '" class="' . $classes . '">' . $message_html . '</div>';

    // The fold stays on paper, where nobody can press Show More. The words
    // stand in an attribute: the list's search reads the text of the row.
    if ($is_long) {
        $output .= '<div class="pg-paper-note" data-pg-note="' . h(lang('The message goes on. Press Show More on the screen before printing to have all of it.')) . '"></div>';
    }

    if ($tools !== '') {
        $output .= '<div class="pg-log-tools">' . $tools . '</div>';
    }

    return $output;
}

/**
 * The list's columns. The keys are the sort codes pg_site_log_list_sort()
 * keeps, so the sort menu and the headings name the same sort.
 *
 * The description is ordered by its first letters. MySQL sorts a long text
 * by its first max_sort_length bytes (1,024 unless set) but compares it whole
 * in the condition of the next batch, so among messages that begin alike
 * further than that a batch edge lost rows and showed others twice. 120
 * letters stay under it at eight bytes a letter; what ties keeps the logged
 * order.
 *
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_site_log_list_columns()
{
    return array(
        'time' => array('heading' => lang('Time'), 'width' => '10rem', 'kind' => 'date', 'sort' => 'log_timestamp'),
        'type' => array('heading' => lang('Type'), 'width' => '8rem', 'kind' => 'badge'),
        'user' => array('heading' => lang('User'), 'width' => '12rem', 'sort' => 'log_user'),
        'description' => array('heading' => lang('Description'), 'sort' => 'LEFT(log_description, 120)'),
        'ip_address' => array('heading' => lang('IP Address'), 'width' => '10rem', 'sort' => 'log_ip'),
    );
}

/**
 * The type of an entry the type filter knows it by: a site log, an error
 * or a warning of an error_log file.
 *
 * @param array $entry log_type, log_description
 * @return string site, error or warn
 */
function pg_site_log_list_type($entry)
{
    if (($entry['log_type'] ?? 'Site Log') === 'Site Log') {
        return 'site';
    }

    // Only the entry's level counts: its first line after an optional
    // bracketed date, "PHP Warning:" as PHP writes it or "warning:" as
    // pg_error_describe_line() renders the software's own log. The word
    // anywhere else (a message, a file name, the request's address) does not
    // make a fatal error a warning.
    $first_line = strtok((string) ($entry['log_description'] ?? ''), "\n");
    $first_line = preg_replace('/^\[[^\]]*\]\s*/', '', ($first_line === false) ? '' : $first_line);

    return preg_match('/^(?:PHP\s+)?warning\s*:/i', $first_line) ? 'warn' : 'error';
}

/**
 * When a line of an error_log file starts an entry, and the time written at
 * its start. PHP writes "[09-Dec-2026 10:00:00 UTC]" in the zone of the
 * process that logged it, which can differ from the site's: the zone name is
 * read with the time, so the entry lands on the moment it was logged.
 *
 * @param string $line one line of the file
 * @return array|null array('timestamp' => int|null), or null when the line
 *                    continues the entry before it; timestamp is null when
 *                    the date cannot be read
 */
function pg_site_log_list_entry_time($line)
{
    $line = (string) $line;
    $date = null;

    if (preg_match('/^\[?([0-9]{1,2}-[A-Za-z]{3}-[0-9]{4}\s+[0-9:]+)(?:\s+([A-Za-z][A-Za-z0-9_\/+-]*))?/', $line, $m)) {
        $date = $m[1];
        $zone = $m[2] ?? '';

        if (($zone !== '') && pg_site_log_list_zone_known($zone)) {
            $date .= ' ' . $zone;
        }
    } elseif (preg_match('/^\[?([0-9]{4}-[0-9]{2}-[0-9]{2}\s+[0-9:]+)/', $line, $m)) {
        $date = $m[1];
    } elseif (preg_match('/^\[?([0-9]{4}\/[0-9]{2}\/[0-9]{2}\s+[0-9:]+)/', $line, $m)) {
        $date = str_replace('/', '-', $m[1]);
    } else {
        return null;
    }

    $timestamp = strtotime($date);

    return array('timestamp' => ($timestamp === false) ? null : $timestamp);
}

/**
 * Whether a word after an error_log date is a time zone strtotime() reads:
 * an identifier (Europe/Istanbul) or an abbreviation (UTC, CET).
 *
 * @param string $zone
 * @return bool
 */
function pg_site_log_list_zone_known($zone)
{
    try {
        new DateTimeZone($zone);

        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * One row of the list: a site log row from the database, or an error_log
 * entry (log_type 'Error Log', log_location already escaped). The type cell
 * carries the type for the driver's type filter and the time cell the Unix
 * time, so a list printed whole sorts by it in the browser.
 *
 * @param array $entry log_id, log_description, log_ip, log_user,
 *                     log_timestamp[, log_type, log_location]
 * @return array array('id', 'class', 'cells' => column key => cell)
 */
function pg_site_log_list_row($entry)
{
    $ip = (string) ($entry['log_ip'] ?? '');
    // A row without a user is named like the dashboard's Activity card names it.
    $user = pg_log_actor($entry['log_user'] ?? '', $ip);
    $type = pg_site_log_list_type($entry);
    $location = $entry['log_location'] ?? h(lang('Database'));
    $class = 'unselectable';

    // The type is the state badge: its word says the kind of entry, a
    // warning apart from an error, the same words as the type filter.
    $pills = array(
        'site' => array('pg-tone-teal', lang('Site Log')),
        'warn' => array('pg-tone-amber', lang('Warning')),
        'error' => array('pg-tone-rose', lang('Error Log')),
    );
    $badge = '<span title="' . $location . '" class="pg-pill ' . $pills[$type][0] . ' me-1">' . h($pills[$type][1]) . '</span>';

    return array('id' => (string) $entry['log_id'], 'class' => $class, 'cells' => array(
        'time' => pg_list_cell_export(pg_list_cell(get_relative_time(array('timestamp' => $entry['log_timestamp'])), '', array('data-pg-sort-value' => (string) (int) $entry['log_timestamp'])), 'datetime', pg_list_export_time($entry['log_timestamp'] ?? null)),
        'type' => pg_list_cell($badge, '', array('data-pg-filter' => $type)),
        'user' => pg_list_cell(h($user), ''),
        'description' => pg_list_cell(pg_site_log_list_description($entry['log_description'], $type !== 'site', $entry['log_id']), ''),
        'ip_address' => pg_list_cell(($ip !== '') ? h($ip) : '<span class="fg-secondary">&mdash;</span>', ''),
    ));
}

/**
 * The list as the list table driver reads it: the log rows of the range the
 * screen shows, searched by every word in the user, the description or the
 * IP address. The screen's gate is the source's: an account above Manager
 * gets null. With error_logs the entries of the error_log files are in it;
 * only an administrator is given them, whatever the parameters say.
 *
 * @param array $user   the signed-in user
 * @param array $params start_time, stop_time: the range in Unix seconds;
 *                      error_logs: '1' mixes in the error_log files; type:
 *                      their type filter, site, error or warn
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list or the range is not whole numbers
 */
function pg_site_log_list_source($user, $params)
{
    if (!isset($user['role']) || !is_numeric($user['role']) || ((int) $user['role'] > 2)) {
        return null;
    }

    $params = is_array($params) ? $params : array();
    $range = pg_site_log_list_range($params['start_time'] ?? null, $params['stop_time'] ?? null);

    if ($range === null) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $error_logs = (($params['error_logs'] ?? '') === '1') && ((int) $user['role'] < 1);
    $page = null;

    if ($error_logs) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_merged.php');

        $type = in_array($params['type'] ?? '', array('site', 'error', 'warn'), true) ? $params['type'] : '';
        $page = function ($source, $terms, $cursor, $batch) use ($range, $type) {
            return pg_site_log_merged_page($source, $terms, $cursor, $batch, $range, $type);
        };
    }

    return pg_list_table_source(array(
        'list' => 'view_log',
        'columns' => pg_site_log_list_columns(),
        'from' => 'log',
        'where' => '(log_timestamp >= ?) AND (log_timestamp <= ?)',
        'params' => array((string) $range['start'], (string) $range['stop']),
        'id' => 'log_id',
        'select' => 'log_id, log_description, log_ip, log_user, log_timestamp',
        'search' => array('columns' => array('log_user', 'log_description', 'log_ip')),
        'levels' => pg_site_log_list_sort()['sort_levels'],
        'created' => 'log_timestamp',
        'rows' => function ($records) {
            return array_map('pg_site_log_list_row', $records);
        },
        'params_out' => array('start_time' => (string) $range['start'], 'stop_time' => (string) $range['stop']) + ($error_logs ? array('error_logs' => '1') : array()),
        'page' => $page,
    ));
}
