<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Export this view to Excel" on the panel lists: the pure core.
 *
 * A list on the list table driver (includes/fn/list_table.php) is written
 * as a one-sheet workbook holding what its screen shows: the shown columns
 * in their shown order, a bold frozen heading row, then one row per record.
 * A cell is the typed value its row function gave it (pg_list_cell_export():
 * a number, an amount, a date, a date and time or text), or else the text
 * of its HTML. A number or a date is never guessed from shown text, so a
 * code like 00123 keeps its leading zero and "1.250,00" stays as shown.
 *
 * The request's checks (pg_list_view_export_request(), the row limit, the
 * selection's condition) are pure. pg_list_view_export_rows() is the one
 * function that reads the database: the list_table_export action
 * (includes/panel/lists.php) walks a list's keyset batches through it and
 * hands the rows to pg_list_view_export_write().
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
 * The column kinds never written to the file: they hold buttons or
 * pictures, not values.
 *
 * @return array
 */
function pg_list_view_export_skipped_kinds()
{
    return array('actions', 'image');
}

/**
 * The columns of the file, in the order the browser shows them.
 *
 * The keys the browser sent are kept when the list has such a column, in
 * their order, once each; a column of kind actions or image is dropped. The
 * first column (the record's name) is always in: put in front when it was
 * not sent, unless it is of a skipped kind (a contact's picture). With no usable key, the list's columns that are not hidden, in
 * the list's order.
 *
 * @param array        $columns pg_list_table_columns()
 * @param array|string $asked   the shown column keys, a list or a comma list
 * @return array key => column
 */
function pg_list_view_export_columns(array $columns, $asked)
{
    if (is_string($asked)) {
        $asked = explode(',', $asked);
    }

    $skipped = pg_list_view_export_skipped_kinds();
    $kept = array();

    foreach ((array) $asked as $key) {
        if (!is_string($key)) {
            continue;
        }

        $key = trim($key);

        if (!isset($columns[$key]) || isset($kept[$key]) || in_array($columns[$key]['kind'], $skipped, true)) {
            continue;
        }

        $kept[$key] = $columns[$key];
    }

    if (!$kept) {
        foreach ($columns as $key => $column) {
            if (empty($column['hidden']) && !in_array($column['kind'], $skipped, true)) {
                $kept[$key] = $column;
            }
        }

        return $kept;
    }

    $first = key($columns);

    // A first column of a skipped kind (a contact's picture) is not the
    // record's name: it is neither written nor put in front.
    if (($first !== null) && !isset($kept[$first]) && !in_array($columns[$first]['kind'], $skipped, true)) {
        $kept = array($first => $columns[$first]) + $kept;
    }

    return $kept;
}

/**
 * A cell's HTML as the text of a workbook cell: scripts and styles dropped,
 * an element the screen does not show dropped (the hidden attribute or
 * d-none, e.g. a code's digits kept for the search), a break, the end of
 * a block or of an element followed straight by another (badges side by
 * side) read as a space, tags stripped, entities
 * decoded, white space collapsed. With no text left, the first aria-label
 * or title in the HTML (an icon that says Yes).
 *
 * @param string $html
 * @return string
 */
function pg_list_view_export_text($html)
{
    $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $html);
    $html = preg_replace('#<(span|div|small|p|em|strong|b|i)\b(?=[^>]*(?:\shidden(?=[\s>=/])|\sclass\s*=\s*["\'][^"\']*\bd-none\b))[^>]*>.*?</\1\s*>#is', '', $html);

    // An icon font's element holds the icon's name (task_alt), not text: it
    // reads as its label, or as nothing.
    $text = preg_replace_callback('#<(span|i)\b([^>]*\bclass\s*=\s*["\'][^"\']*\bmaterial-(?:icons|symbols)[^"\']*["\'][^>]*)>.*?</\1\s*>#is', function ($match) {
        return preg_match('#\saria-label\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $match[2], $label) ? ' ' . (isset($label[2]) ? $label[2] : $label[1]) . ' ' : '';
    }, $html);
    // An element ending straight before the next one (badges and chips side
    // by side) is a word of its own; a raised or lowered figure is not.
    $text = preg_replace('#(</(?!su[bp]\b)[a-z][a-z0-9]*\s*>)(?=<(?!/|su[bp]\b)[a-z])#i', '$1 ', $text);
    $text = preg_replace('#<br\b[^>]*>|</?(?:p|div|li|ul|ol|tr|td|th|table|h[1-6]|dt|dd|dl|pre|blockquote|section|article|header|footer)\b[^>]*>#i', ' ', $text);
    $text = pg_list_view_export_plain(strip_tags($text));

    if (($text === '') && preg_match('#\s(?:aria-label|title)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $html, $match)) {
        $text = pg_list_view_export_plain(isset($match[2]) ? $match[2] : $match[1]);
    }

    return $text;
}

/**
 * Text with its entities decoded and its white space (a no-break space
 * too) collapsed to single spaces.
 *
 * @param string $text
 * @return string
 */
function pg_list_view_export_plain($text)
{
    $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $collapsed = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);

    // Bytes that are no UTF-8 make the /u pattern fail: collapse them as bytes.
    return trim(($collapsed === null) ? preg_replace('/\s+/', ' ', $text) : $collapsed);
}

/**
 * A list cell as a cell of pg_xlsx_write_book(): its export value typed
 * (an amount with two decimals, a date as its serial), else the text of
 * its HTML as an inline string, never a formula; null for an empty cell.
 *
 * @param array $cell   pg_list_cell(), or an empty array
 * @param array $column pg_list_table_column()
 * @return array|null
 */
function pg_list_view_export_cell(array $cell, array $column)
{
    if (isset($cell['export']['type'])) {
        $value = $cell['export']['value'];

        switch ($cell['export']['type']) {
            case 'number':
                return array('t' => 'n', 'v' => pg_xlsx_number_text($value));

            case 'money':
                return array('t' => 'n', 'v' => number_format(round($value / 100, 2), 2, '.', ''), 'f' => 'money');

            case 'date':
                return array('t' => 'd', 'v' => (string) pg_xlsx_date_serial($value));

            case 'datetime':
                return array('t' => 'd', 'v' => pg_xlsx_number_text(pg_xlsx_date_serial($value)), 'f' => 'datetime');
        }

        $text = (string) $value;
    } else {
        $text = pg_list_view_export_text($cell['html'] ?? '');
    }

    $text = pg_list_excel_text($text);

    return ($text === '') ? null : array('t' => 's', 'v' => $text);
}

/**
 * The file's name: the list's key without its view_ prefix, underscores as
 * hyphens, and the day, e.g. products-2026-12-08.xlsx.
 *
 * @param string $list the list's key (view_products)
 * @param int    $time when the file is made
 * @return string
 */
function pg_list_view_export_file_name($list, $time)
{
    $name = strtolower(preg_replace('/^view_/i', '', (string) $list));
    $name = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');

    return (($name === '') ? 'list' : $name) . '-' . date('Y-m-d', (int) $time) . '.xlsx';
}

/**
 * Writes the view as a one-sheet workbook at $path: the headings in a bold
 * frozen first row, then a row per record, its cells in the columns' order.
 *
 * $rows_of() gives the rows (each array('cells' => key => pg_list_cell()))
 * as an array or a generator, read once while the sheet is written; it may
 * throw to stop the write. A failed read or write leaves nothing at $path.
 *
 * @param array    $source  pg_list_table_source(), for its list key
 * @param array    $columns pg_list_view_export_columns()
 * @param callable $rows_of see above
 * @param string   $path    where to write the .xlsx
 * @param string   $title   the sheet's name, the list's label
 * @return int|false the count of data rows written
 */
function pg_list_view_export_write(array $source, array $columns, $rows_of, $path, $title = '')
{
    if (!$columns) {
        return false;
    }

    $count = 0;
    $title = trim((string) $title);
    $sheet = array(
        'name' => ($title !== '') ? $title : preg_replace('/^view_/i', '', (string) ($source['list'] ?? '')),
        'heading' => true,
    );

    $written = pg_xlsx_write_book(array($sheet), function () use ($columns, $rows_of, &$count) {
        $headings = array();

        foreach ($columns as $column) {
            $text = pg_list_excel_text($column['heading'] ?? '');
            $headings[] = ($text === '') ? null : array('t' => 's', 'v' => $text);
        }

        yield 1 => $headings;

        foreach (call_user_func($rows_of) as $row) {
            $cells = array();

            foreach ($columns as $key => $column) {
                $cells[] = pg_list_view_export_cell(isset($row['cells'][$key]) && is_array($row['cells'][$key]) ? $row['cells'][$key] : array(), $column);
            }

            $count++;

            yield $count + 1 => $cells;
        }
    }, $path);

    return $written ? $count : false;
}

/**
 * The most rows one export of a server list holds.
 *
 * @return int
 */
function pg_list_view_export_max_rows()
{
    return 100000;
}

/**
 * The rows one batch of the export reads; the screen's batches stay at
 * pg_list_table_batch().
 *
 * @return int
 */
function pg_list_view_export_batch()
{
    return 1000;
}

/**
 * The refusal of a view above the row limit, or null when it fits. Asked
 * with the first batch's count, before anything is written.
 *
 * @param int $total the rows of the view
 * @param int $max   pg_list_view_export_max_rows()
 * @return string|null
 */
function pg_list_view_export_too_many($total, $max)
{
    if ((int) $total <= (int) $max) {
        return null;
    }

    return lang(array(
        'string' => 'This view has {var:1} rows; at most {var:2} can be exported at once. Narrow the list with a filter or the search.',
        'vars' => array(number_format((int) $total), number_format((int) $max)),
    ));
}

/**
 * A value posted by the export's form: the form sends JSON text, a JSON
 * body the value itself.
 *
 * @param mixed $value
 * @return mixed the decoded value, or null when it is no JSON
 */
function pg_list_view_export_posted($value)
{
    if (!is_string($value)) {
        return $value;
    }

    return ($value === '') ? null : json_decode($value, true);
}

/**
 * The export's request, checked: the list's name, its parameters, sort,
 * search, the shown columns, the selection and the sheet's title.
 *
 * A selection of the whole list carries the parameters and the search it
 * was made with: the list is built from those, and the search box is not
 * read again. Rows picked one by one are those rows, whatever the search.
 *
 * @param array $request the action's request
 * @param int   $now     the current Unix time
 * @return array|null array('list', 'params', 'sort', 'search', 'columns',
 *                    'selection' => pg_list_table_selection_parse() or
 *                    null, 'title'), or null when it cannot be read
 */
function pg_list_view_export_request(array $request, $now)
{
    $list = $request['list'] ?? '';
    $params = pg_list_view_export_posted($request['params'] ?? array());
    $columns = $request['columns'] ?? array();
    $selection = null;

    if (!is_string($list) || ($list === '') || (($params !== null) && !is_array($params))) {
        return null;
    }

    if (is_string($columns) && (substr(ltrim($columns), 0, 1) === '[')) {
        $columns = json_decode($columns, true);
    }

    if (isset($request['selection']) && ($request['selection'] !== '')) {
        $selection = pg_list_table_selection_parse(pg_list_view_export_posted($request['selection']), $now);

        if ($selection === null) {
            return null;
        }
    }

    $search = $request['search'] ?? '';
    $sort = $request['sort'] ?? '';
    $title = $request['title'] ?? '';

    if (($selection !== null) && ($selection['mode'] === 'condition')) {
        $params = $selection['params'];
        $search = $selection['search'];
    }

    return array(
        'list' => $list,
        'params' => is_array($params) ? $params : array(),
        'sort' => is_string($sort) ? $sort : '',
        'search' => is_scalar($search) ? (string) $search : '',
        'columns' => (is_array($columns) || is_string($columns)) ? $columns : array(),
        'selection' => $selection,
        'title' => is_string($title) ? mb_substr(pg_list_view_export_plain($title), 0, 100) : '',
    );
}

/**
 * A source narrowed to the selection, and the search words left to apply.
 * The selection's condition joins the list's own WHERE (the user's rights
 * stay first), so the count of the first batch is the count of the file.
 *
 * @param array      $source    pg_list_table_source()
 * @param array|null $selection pg_list_table_selection_parse(), or null
 * @param string     $search    the search box
 * @return array array('source', 'terms')
 */
function pg_list_view_export_scope(array $source, $selection, $search)
{
    if (!is_array($selection)) {
        return array('source' => $source, 'terms' => pg_list_search_terms($search));
    }

    // A list that reads its own batches narrows them itself.
    if (!empty($source['page'])) {
        $source['selection'] = $selection;

        return array('source' => $source, 'terms' => ($selection['mode'] === 'condition') ? pg_list_search_terms($selection['search']) : array());
    }

    $where = pg_list_table_selection_where($source, $selection);
    $source['where'] = '(' . $source['where'] . ') AND ' . $where['sql'];
    $source['params'] = array_merge($source['params'], $where['params']);

    return array('source' => $source, 'terms' => array());
}

/**
 * The rows of a view, batch after batch on the keyset until the last:
 * the first batch as read, then the rest. A failed query, a cursor that
 * could not be read or more rows than $max throws, so the file is not
 * written short. $read counts the rows handed out.
 *
 * @param array $source pg_list_view_export_scope()'s source, sorted
 * @param array $terms  pg_list_search_terms()
 * @param array $first  pg_list_table_page() of the first batch
 * @param int   $batch  pg_list_view_export_batch()
 * @param int   $max    pg_list_view_export_max_rows()
 * @param int   $read   set to the count of rows handed out
 * @return Generator
 * @throws RuntimeException
 */
function pg_list_view_export_rows(array $source, array $terms, array $first, $batch, $max, &$read)
{
    $read = 0;
    $page = $first;

    while (true) {
        foreach ($page['rows'] as $row) {
            if (++$read > $max) {
                throw new RuntimeException('The view grew past the row limit.');
            }

            yield $row;
        }

        if (($page['next'] ?? null) === null) {
            return;
        }

        $page = pg_list_table_page($source, $terms, $page['next'], $batch);

        if (($page === false) || !empty($page['restarted'])) {
            throw new RuntimeException('A batch of the view could not be read.');
        }
    }
}

/**
 * The most ids one export of a list printed whole holds.
 *
 * @return int
 */
function pg_list_view_export_max_ids()
{
    return 20000;
}

/**
 * How long a ticket of a list printed whole is valid, in seconds.
 *
 * @return int
 */
function pg_list_view_export_ticket_seconds()
{
    return 120;
}

/**
 * The ids the browser sent for a list printed whole, in their order, once
 * each. An id is the row's data-pg-id: a whole number or a short key (a
 * file name, a DNS record).
 *
 * @param mixed $value a list, or its JSON text
 * @return array|null the ids as strings, or null when it is no list
 */
function pg_list_view_export_ids($value)
{
    $value = pg_list_view_export_posted($value);

    if (!is_array($value)) {
        return null;
    }

    $ids = array();

    foreach ($value as $id) {
        if ((!is_string($id) && !is_int($id)) || ((string) $id === '') || (strlen((string) $id) > 190)) {
            return null;
        }

        $ids[(string) $id] = true;
    }

    return array_map('strval', array_keys($ids));
}

/**
 * The list_table_export_ticket action's request, checked: the list's name,
 * the shown columns, the ids of the rows to write and the sheet's title.
 *
 * @param array $request the action's request
 * @return array|null array('list', 'columns', 'ids', 'title'), or null when
 *                    it cannot be read
 */
function pg_list_view_export_ticket_request(array $request)
{
    $list = $request['list'] ?? '';
    $columns = pg_list_view_export_posted($request['columns'] ?? array());
    $ids = pg_list_view_export_ids($request['ids'] ?? null);
    $title = $request['title'] ?? '';

    if (!is_string($list) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $list) || ($ids === null)) {
        return null;
    }

    $keys = array();

    foreach (is_array($columns) ? $columns : array() as $key) {
        if (is_string($key) && preg_match('/^[a-z0-9_]{1,64}$/i', $key)) {
            $keys[] = $key;
        }
    }

    return array(
        'list' => $list,
        'columns' => array_slice($keys, 0, 100),
        'ids' => $ids,
        'title' => is_string($title) ? mb_substr(pg_list_view_export_plain($title), 0, 100) : '',
    );
}

/**
 * The session's ticket for an export of a list printed whole: what the
 * screen's second GET writes. One per session; a new one replaces it.
 *
 * @param array  $asked  pg_list_view_export_ticket_request()
 * @param string $ticket a random ticket
 * @param int    $now    the current Unix time
 * @return array
 */
function pg_list_view_export_ticket_make(array $asked, $ticket, $now)
{
    return array(
        'ticket' => (string) $ticket,
        'list' => $asked['list'],
        'columns' => $asked['columns'],
        'ids' => $asked['ids'],
        'title' => $asked['title'],
        'expires' => (int) $now + pg_list_view_export_ticket_seconds(),
    );
}

/**
 * Whether the address's ticket is the session's, still valid and of this
 * list. A ticket of another list is left for that list (a page with
 * several lists builds them one after the other).
 *
 * @param mixed  $kept   the session's ticket entry
 * @param mixed  $ticket the address's pg_list_view_export value
 * @param string $list   the list being built
 * @param int    $now    the current Unix time
 * @return bool
 */
function pg_list_view_export_ticket_valid($kept, $ticket, $list, $now)
{
    return is_array($kept) && is_string($ticket) && ($ticket !== '')
        && is_string($kept['ticket'] ?? null) && hash_equals($kept['ticket'], $ticket)
        && (($kept['list'] ?? null) === (string) $list)
        && ((int) ($kept['expires'] ?? 0) >= (int) $now)
        && is_array($kept['ids'] ?? null);
}

/**
 * The rows of a list printed whole whose ids the ticket names, in the
 * ticket's order (the browser's search and sort). An id the screen no
 * longer prints is left out.
 *
 * @param array $rows the list's rows, each array('id', 'cells')
 * @param array $ids  the ticket's ids
 * @return array
 */
function pg_list_view_export_rows_by_ids(array $rows, array $ids)
{
    $by_id = array();
    $kept = array();

    foreach ($rows as $row) {
        if (is_array($row) && isset($row['id']) && is_scalar($row['id'])) {
            $by_id[(string) $row['id']] = $row;
        }
    }

    foreach ($ids as $id) {
        if (isset($by_id[(string) $id])) {
            $kept[] = $by_id[(string) $id];
        }
    }

    return $kept;
}

/**
 * A temporary file for a workbook under data/temp, or false.
 *
 * @return string|false
 */
function pg_list_view_export_temp_path()
{
    $directory = PG_FUNCTIONS_DIR . '/data/temp';

    return (is_dir($directory) || @mkdir($directory, 0755, true)) ? @tempnam($directory, 'view_') : false;
}

/**
 * Ends the request with a refusal in JSON: the export's frame reads its
 * message and the list shows it.
 *
 * @param int    $status  the HTTP status
 * @param string $message the refusal
 * @param string $code    a code for the browser, or ''
 */
function pg_list_view_export_refuse($status, $message, $code = '')
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code((int) $status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    echo json_encode(array('status' => 'error') + (($code !== '') ? array('code' => $code) : array()) + array('message' => (string) $message));
    exit;
}

/**
 * Logs the export, sends the workbook at $path as the list's file, deletes
 * it and ends the request.
 *
 * @param string $path  the written workbook
 * @param string $list  the list's key
 * @param int    $count the rows written
 */
function pg_list_view_export_send($path, $list, $count)
{
    log_activity(lang(array('string' => 'exported the {var:1} list to Excel ({var:2} rows)', 'vars' => array($list, (int) $count))));

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . pg_list_view_export_file_name($list, time()) . '"');
    header('Content-Length: ' . (int) filesize($path));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    @unlink($path);
    exit;
}

/**
 * The export of a list printed whole, from pg_list_table_printed() on the
 * screen's second GET: when the address's pg_list_view_export ticket is the
 * session's and names this list, the rows of its ids are written in its
 * order and sent, and the request ends. Any other ticket is ignored and the
 * screen prints as usual; an old one is dropped.
 *
 * @param array $source pg_list_table_printed()'s source
 * @param array $rows   the list's rows
 */
function pg_list_view_export_printed(array $source, array $rows)
{
    $now = time();
    $kept = $_SESSION['software']['list_view_export'] ?? null;

    if (is_array($kept) && ((int) ($kept['expires'] ?? 0) < $now)) {
        unset($_SESSION['software']['list_view_export']);
        return;
    }

    if (!pg_list_view_export_ticket_valid($kept, $_GET['pg_list_view_export'] ?? null, $source['list'] ?? '', $now)
        || !pg_list_table_exports($source) || headers_sent()) {
        return;
    }

    // Used once.
    unset($_SESSION['software']['list_view_export']);

    @set_time_limit(0);

    $columns = pg_list_view_export_columns($source['columns'], $kept['columns'] ?? array());
    $kept_rows = pg_list_view_export_rows_by_ids($rows, $kept['ids']);

    // Never a short file: a row deleted, or no longer printed for this
    // user, since the browser showed it.
    if (count($kept_rows) !== count($kept['ids'])) {
        pg_list_view_export_refuse(409, lang('The list has changed since it was shown. Reload the page and export again.'), 'changed');
    }

    $path = pg_list_view_export_temp_path();
    $written = ($path === false) ? false : pg_list_view_export_write($source, $columns, function () use ($kept_rows) {
        return $kept_rows;
    }, $path, (string) ($kept['title'] ?? ''));

    if (($written === false) || ($written !== count($kept_rows))) {
        if ($path !== false) {
            @unlink($path);
        }

        pg_list_view_export_refuse(500, lang('The Excel file could not be written.'));
    }

    pg_list_view_export_send($path, $source['list'], $written);
}
