<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the audit trail.
 *
 * Who did what in the books, kept in erp_audit_log (4.90) for as long as the
 * store keeps its books: the site's own log is emptied after six months,
 * which is shorter than any period an accountant or a tax audit looks back
 * over. Two things are written here, and nothing else writes the table:
 *
 *   - every event the module announces (erp_event()), with the record's
 *     number and amount as they were at that moment; written on the same
 *     connection as the document, so a document that rolls back leaves no
 *     line behind;
 *   - every line an ERP screen, the ERP API or an ERP job writes to the site
 *     log (log_activity()), in the words it was written in.
 *
 * Lines written by the same request share a request_id, which is how the
 * screen shows one action as one entry. Nothing here may stop the action it
 * records: a line that cannot be written is left out.
 *
 * Nothing deletes a line, and one thing changes one: the erasure of a person
 * (includes/fn/privacy.php) takes their name out of the lines of their
 * current account (erp_audit_erase_changes()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the 4.90 table is there.
 *
 * @return bool
 */
function erp_audit_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_audit_log', 'request_id');
    }

    return $ready;
}

/**
 * One id for every line this request writes.
 *
 * @return string  16 hex characters
 */
function erp_audit_request_id()
{
    static $id = null;

    if ($id === null) {
        try {
            $id = bin2hex(random_bytes(8));
        } catch (Exception $e) {
            $id = substr(md5(uniqid('', true) . mt_rand()), 0, 16);
        }
    }

    return $id;
}

/**
 * Who is acting: an operator in the panel, an application through the API,
 * or a scheduled job.
 *
 * @return array  source, user_id, username
 */
function erp_audit_actor()
{
    if (defined('PG_API_ENTRY') && function_exists('api_current_app')) {
        $app = api_current_app();

        if (is_array($app)) {
            return array(
                'source' => 'api',
                'user_id' => (int) ($app['owner']['id'] ?? ($app['owner_user_id'] ?? 0)),
                'username' => mb_substr((string) ($app['name'] ?? ''), 0, 100),
            );
        }
    }

    $user_id = defined('USER_ID') ? (int) USER_ID : 0;
    $username = defined('USER_USERNAME') ? (string) USER_USERNAME : '';

    if (($username === '') && !empty($_SESSION['sessionusername'])) {
        $username = (string) $_SESSION['sessionusername'];
    }

    $background = function_exists('pg_cron_is_background_run') ? pg_cron_is_background_run() : (PHP_SAPI === 'cli');

    if ($background) {
        return array('source' => 'job', 'user_id' => 0, 'username' => '');
    }

    // A web request with nobody signed in came through a link (an accountant
    // downloading a pack, a customer signing a quote): no user, no name, and
    // erp_audit_actor_kind() reads it as such instead of as a scheduled job.
    if (($user_id <= 0) && ($username === '')) {
        return array('source' => 'panel', 'user_id' => 0, 'username' => '');
    }

    return array('source' => 'panel', 'user_id' => $user_id, 'username' => mb_substr($username, 0, 100));
}

/**
 * Who wrote a stored line: a scheduled job, an application through the API,
 * someone through a link without a login, or a signed-in user.
 *
 * @param array $row  source, user_id, username
 * @return string  job | api | link | panel
 */
function erp_audit_actor_kind($row)
{
    $source = (string) ($row['source'] ?? '');

    if (($source === 'job') || ($source === 'api')) {
        return $source;
    }

    if (((int) ($row['user_id'] ?? 0) <= 0) && ((string) ($row['username'] ?? '') === '')) {
        return 'link';
    }

    return 'panel';
}

/**
 * Write one line.
 *
 * @param array $line  event, object_type, object_id, label, amount, currency, description, detail, username
 * @return bool
 */
function erp_audit_write($line)
{
    if (!erp_audit_ready() || !class_exists('db') || !db::$con) {
        return false;
    }

    $actor = erp_audit_actor();
    $username = (isset($line['username']) && ((string) $line['username'] !== '')) ? mb_substr((string) $line['username'], 0, 100) : $actor['username'];
    $ip = mb_substr(pg_auth_request_address(), 0, 45);
    $detail = isset($line['detail']) ? json_encode($line['detail'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

    $query = "INSERT INTO erp_audit_log
            (created_at, request_id, source, user_id, username, ip, event, object_type, object_id, label, amount, currency, description, detail)
        VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    // Every value quoted as before; an empty description and a missing
    // detail are written as NULL.
    return (bool) db_q($query, array(
        (string) erp_audit_request_id(),
        (string) $actor['source'],
        (string) (int) $actor['user_id'],
        (string) $username,
        (string) $ip,
        (string) mb_substr((string) ($line['event'] ?? ''), 0, 64),
        (string) mb_substr((string) ($line['object_type'] ?? ''), 0, 20),
        (string) max(0, (int) ($line['object_id'] ?? 0)),
        (string) mb_substr((string) ($line['label'] ?? ''), 0, 255),
        (string) (int) ($line['amount'] ?? 0),
        (string) mb_substr(strtoupper((string) ($line['currency'] ?? '')), 0, 3),
        (isset($line['description']) && ((string) $line['description'] !== '')) ? (string) mb_substr((string) $line['description'], 0, 5000) : null,
        is_string($detail) ? $detail : null,
    ));
}

/**
 * The line for an announced event, from its payload.
 *
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function erp_audit_event($event, $payload)
{
    $event = (string) $event;
    $payload = (array) $payload;
    $parts = explode('.', $event);
    $type = $parts[1] ?? '';

    $label = '';
    $amount = 0;

    if (($type === 'invoice') || ($type === 'waybill') || ($type === 'quote') || ($type === 'purchase_order')) {
        $label = (string) ($payload['number'] ?? '');
        $amount = (int) ($payload['grand_total'] ?? 0);
    } elseif ($type === 'receipt') {
        $label = '#' . (int) ($payload['id'] ?? 0);
        $amount = (int) ($payload['amount'] ?? 0);
    } elseif (($type === 'account') || ($type === 'stock_count')) {
        $label = (string) ($payload['title'] ?? '');
    } elseif ($type === 'edoc') {
        $label = pg_trim_letters((string) ($payload['supplier_title'] ?? '') . ' · ' . (string) ($payload['gib_number'] ?? ''), ' ·');
        $amount = (int) ($payload['total'] ?? 0);
    } elseif ($type === 'quote_template') {
        $label = (string) ($payload['name'] ?? '');
    } elseif ($type === 'make') {
        $label = '#' . (int) ($payload['id'] ?? 0);
        $amount = (int) ($payload['cost_total'] ?? 0);
    } elseif ($type === 'expense') {
        $label = trim((string) ($payload['supplier'] ?? '') . ((trim((string) ($payload['document_no'] ?? '')) !== '') ? ' · ' . $payload['document_no'] : ''));
        $amount = (int) ($payload['total_amount'] ?? 0);
    }

    return erp_audit_write(array(
        'event' => $event,
        'object_type' => $type,
        'object_id' => (int) ($payload['id'] ?? 0),
        'label' => $label,
        'amount' => $amount,
        'currency' => (string) ($payload['currency'] ?? ''),
        'detail' => $payload,
    ));
}

/**
 * The site log's hook: keep the line when the ERP wrote it.
 *
 * Whether it did is read from the file that called log_activity(): an ERP
 * screen (erp_*.php, add_erp_*.php, edit_erp_*.php and the like) or a file
 * under includes/erp/.
 *
 * @param string $description  The line, in the words it was written in
 * @param string $username
 * @return bool
 */
function erp_audit_log_line($description, $username = '')
{
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
    $file = str_replace('\\', '/', (string) ($trace[1]['file'] ?? ''));

    if (($file === '') || !erp_audit_is_erp_file($file)) {
        return false;
    }

    return erp_audit_write(array(
        'event' => 'log',
        'description' => (string) $description,
        'username' => (string) $username,
    ));
}

/**
 * @param string $file  A path with forward slashes
 * @return bool
 */
function erp_audit_is_erp_file($file)
{
    if (strpos($file, '/includes/erp/') !== false) {
        return true;
    }

    return (bool) preg_match('~(^|_)erp(_|\.)~', basename($file));
}

/**
 * The kinds of record the trail names, for the filter and the links.
 *
 * @return array  object_type => [label, url prefix]
 */
function erp_audit_object_types()
{
    return array(
        'invoice' => array(lang('Invoices'), 'edit_erp_invoice.php?id='),
        'receipt' => array(lang('Receipts and payments'), 'erp_receipt.php?id='),
        'account' => array(lang('Accounts'), 'edit_erp_account.php?id='),
        'waybill' => array(lang('Delivery Notes'), 'edit_erp_waybill.php?id='),
        'expense' => array(lang('Expenses'), 'edit_erp_expense.php?id='),
        'quote' => array(lang('Quotes'), 'edit_erp_quote.php?id='),
        'purchase_order' => array(lang('Purchase orders'), 'edit_erp_purchase_order.php?id='),
        'stock_count' => array(lang('Stock counts'), 'erp_stock_count.php?id='),
        'make' => array(lang('Make entries'), 'erp_make.php?id='),
        // Announced too (erp.edoc.received, erp.quote_template.*): without a
        // row the Record filter could not pick them and the CSV's Record
        // column read the bare "edoc" and "quote_template". A quote template
        // has no screen of its own, so its name is not a link.
        'edoc' => array(lang('Incoming e-invoices'), 'erp_inbox_document.php?id='),
        'quote_template' => array(lang('Quote templates'), ''),
    );
}

/**
 * What an event line says, in the panel's language.
 *
 * @param array $row  An erp_audit_log row
 * @return string
 */
function erp_audit_event_text($row)
{
    $event = (string) $row['event'];

    if ($event === 'erp.receipt.created') {
        $detail = json_decode((string) $row['detail'], true);

        return ((string) ($detail['direction'] ?? '') === 'payment') ? lang('Payment recorded') : lang('Collection recorded');
    }

    if ($event === 'erp.receipt.cancelled') {
        $detail = json_decode((string) $row['detail'], true);
        $direction = (string) ($detail['direction'] ?? '');

        if ($direction === 'payment') {
            return lang('Payment cancelled');
        }

        // A line without a direction keeps the label that covers both kinds.
        return ($direction === 'collection') ? lang('Collection cancelled') : lang('Receipt cancelled');
    }

    if ($event === 'erp.quote.changed') {
        $detail = json_decode((string) ($row['detail'] ?? ''), true);
        $before = array((int) ($detail['previous_grand_total'] ?? 0), (string) ($detail['previous_currency'] ?? ''));

        // The line's own amount is the new total; the old one is named only
        // when the change moved it.
        if (($before[1] !== '') && ($before !== array((int) ($detail['grand_total'] ?? 0), (string) ($detail['currency'] ?? '')))) {
            return lang(array('string' => 'Quote changed, total was {var:1}', 'vars' => erp_money_out_currency($before[0], $before[1])));
        }

        return lang('Quote changed');
    }

    if (($event === 'erp.quote.rejected') && ((json_decode((string) ($row['detail'] ?? ''), true)['answered_by'] ?? '') === 'customer')) {
        return lang('Quote declined by the customer');
    }

    $texts = array(
        'erp.invoice.created' => lang('Invoice issued'),
        'erp.invoice.paid' => lang('Invoice paid in full'),
        'erp.invoice.cancelled' => lang('Invoice cancelled'),
        'erp.invoice.edoc_changed' => lang('E-document status changed'),
        'erp.invoice.note_changed' => lang('Invoice note changed'),
        'erp.invoice.overdue' => lang('Invoice overdue'),
        'erp.edoc.received' => lang('E-document received'),
        'erp.account.created' => lang('Account opened'),
        'erp.account.erased' => lang('Personal data erased'),
        'erp.account.address_told' => lang('Named in the overdue digest: its contact has another e-mail address'),
        'erp.waybill.created' => lang('Delivery note issued'),
        'erp.waybill.cancelled' => lang('Delivery note cancelled'),
        'erp.expense.created' => lang('Expense recorded'),
        'erp.expense.paid' => lang('Expense paid'),
        'erp.expense.cancelled' => lang('Expense cancelled'),
        'erp.quote.created' => lang('Quote written'),
        'erp.quote.accepted' => lang('Quote accepted'),
        'erp.quote.rejected' => lang('Quote rejected'),
        'erp.quote.cancelled' => lang('Quote cancelled'),
        'erp.quote.reopened' => lang('Quote opened again'),
        'erp.quote.invoiced' => lang('Quote turned into an invoice draft'),
        'erp.quote.signed' => lang('Quote signed'),
        'erp.quote.change_requested' => lang('Change of the quote asked for'),
        'erp.purchase_order.created' => lang('Purchase order written'),
        'erp.purchase_order.changed' => lang('Purchase order changed'),
        'erp.purchase_order.sent' => lang('Purchase order sent to the supplier'),
        'erp.purchase_order.received' => lang('Purchase order received in full'),
        'erp.purchase_order.cancelled' => lang('Purchase order cancelled'),
        'erp.purchase_order.reopened' => lang('Purchase order opened again'),
        'erp.purchase_order.invoiced' => lang('Purchase order turned into a purchase invoice draft'),
        'erp.stock_count.applied' => lang('Stock count applied'),
        'erp.make.created' => lang('Make recorded'),
        'erp.make.cancelled' => lang('Make undone'),
        'erp.quote_template.saved' => lang('Sales quote template saved'),
        'erp.quote_template.deleted' => lang('Sales quote template deleted'),
    );

    return $texts[$event] ?? $event;
}

/**
 * What the customer wrote with a quote's event line, '' for nothing. Pure.
 *
 * @param array $row  An erp_audit_log row
 * @return string
 */
function erp_audit_event_note($row)
{
    if (strpos((string) $row['event'], 'erp.quote.') !== 0) {
        return '';
    }

    $detail = json_decode((string) ($row['detail'] ?? ''), true);

    return is_array($detail) ? (string) ($detail['note'] ?? '') : '';
}

/**
 * The moments a day range covers, in the site's time zone: the start of the
 * first day and the start of the day after the last. Worked out here and not
 * with MySQL's UNIX_TIMESTAMP(): the connection's time_zone is the offset of
 * the moment of the request, so across a daylight saving change the range
 * was an hour off and dropped or took in the lines of its first hour.
 *
 * @param string $from  Y-m-d or ''
 * @param string $to    Y-m-d or ''
 * @return array ['from' => int, 'to' => int]  0 for a side not given
 */
function erp_audit_day_bounds($from, $to)
{
    $day = function ($ymd, $shift) {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return 0;
        }

        return (int) mktime(0, 0, 0, (int) $part[2], (int) $part[3] + $shift, (int) $part[1]);
    };

    return array('from' => $day($from, 0), 'to' => $day($to, 1));
}

/**
 * The screen's filters from its address.
 *
 * Every filter is one value; one sent as an array (?from[]=x) counts as not
 * given: it wrote "Array to string conversion" into the log, and a record
 * number (?id[]=x) cast to 1 narrowed the trail to the first record. The
 * filter form sends the kind the followed id belongs to (id_type): once the
 * Record filter names another kind, the id is dropped. Without it, invoice
 * #5 followed from its screen and Record set to Accounts showed account #5's
 * lines under "Only the entries for this record", and All records carried
 * the id on to the next search.
 *
 * @param array $get  The request's query values
 * @return array  from, to (Y-m-d or ''), user, type, id (int), search
 */
function erp_audit_filters($get)
{
    $get = (array) $get;
    $text = function ($key) use ($get) {
        return (isset($get[$key]) && is_string($get[$key])) ? trim($get[$key]) : '';
    };
    $date = function ($key) use ($text) {
        $value = $text($key);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    };

    $types = erp_audit_object_types();
    $type = $text('type');
    $type = (isset($types[$type]) || ($type === 'log')) ? $type : '';
    $id = (isset($get['id']) && is_scalar($get['id'])) ? max(0, (int) $get['id']) : 0;

    if (isset($get['id_type']) && (!is_string($get['id_type']) || ($get['id_type'] !== $type))) {
        $id = 0;
    }

    $filters = array(
        'from' => $date('from'),
        'to' => $date('to'),
        'user' => mb_substr($text('user'), 0, 100),
        'type' => $type,
        'id' => isset($types[$type]) ? $id : 0,
        'search' => mb_substr($text('search'), 0, 100),
    );

    // A range given the wrong way round is read the right way round.
    if (($filters['from'] !== '') && ($filters['to'] !== '') && ($filters['from'] > $filters['to'])) {
        list($filters['from'], $filters['to']) = array($filters['to'], $filters['from']);
    }

    return $filters;
}

/**
 * The WHERE clause for the screen's filters.
 *
 * @param array $filters  from, to (Y-m-d), user, type, id, search
 * @return string
 */
function erp_audit_where($filters)
{
    $where = array('1 = 1');

    $bounds = erp_audit_day_bounds((string) ($filters['from'] ?? ''), (string) ($filters['to'] ?? ''));

    if ($bounds['from'] > 0) {
        $where[] = "created_at >= '" . (int) $bounds['from'] . "'";
    }

    if ($bounds['to'] > 0) {
        $where[] = "created_at < '" . (int) $bounds['to'] . "'";
    }

    if ((string) ($filters['user'] ?? '') !== '') {
        if ($filters['user'] === '@job') {
            $where[] = "source = 'job'";
        } elseif ($filters['user'] === '@link') {
            $where[] = "source = 'panel' AND user_id = 0 AND username = ''";
        } else {
            $where[] = "username = '" . escape((string) $filters['user']) . "'";
        }
    }

    $types = erp_audit_object_types();
    $type = (string) ($filters['type'] ?? '');

    if (isset($types[$type])) {
        $where[] = "object_type = '" . escape($type) . "'";

        if ((int) ($filters['id'] ?? 0) > 0) {
            $where[] = "object_id = '" . (int) $filters['id'] . "'";
        }
    } elseif ($type === 'log') {
        $where[] = "event = 'log'";
    }

    $search = trim((string) ($filters['search'] ?? ''));

    if ($search !== '') {
        $like = erp_audit_like($search);
        $where[] = "(label LIKE " . $like . " OR description LIKE " . $like . " OR username LIKE " . $like . " OR ip LIKE " . $like . ")";
    }

    return implode(' AND ', $where);
}

/**
 * The screen's search as a LIKE value.
 *
 * @param string $search
 * @return string
 */
function erp_audit_like($search)
{
    return "'%" . escape(addcslashes(trim((string) $search), '%_\\')) . "%'";
}

/**
 * Which part of a line a search found it by, as columns of the row
 * (erp_audit_found_by_shown()).
 *
 * @param string $search
 * @return string
 */
function erp_audit_found_sql($search)
{
    $like = erp_audit_like($search);

    return "(username LIKE " . $like . " OR ip LIKE " . $like . ") AS found_who, (label LIKE " . $like . ") AS found_label, (COALESCE(description, '') LIKE " . $like . ") AS found_text";
}

/**
 * One page of the trail, one entry per request, newest first.
 *
 * A filter picks the requests that have a matching line; each is then shown
 * with all of its lines, so an invoice found by its number still shows the
 * log line its screen wrote. Every line is given as its reader may see it
 * (includes/erp/audit_reader.php), and a search finds none by the rest.
 *
 * @param array $filters
 * @param int   $before  Show requests whose last line is older than this id
 * @param int   $limit
 * @return array ['entries' => [['request_id', 'rows']], 'next' => int]
 */
function erp_audit_entries($filters, $before = 0, $limit = 100)
{
    if (!erp_audit_ready()) {
        return array('entries' => array(), 'next' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');

    $limit = max(1, min(500, (int) $limit));
    $groups = (!erp_can_open_receipt() && (trim((string) ($filters['search'] ?? '')) !== '')) ? erp_audit_found_groups($filters, $before, $limit + 1) : db_items(
        "SELECT request_id, MAX(id) AS last_id
        FROM erp_audit_log
        WHERE " . erp_audit_where($filters) . "
        GROUP BY request_id
        " . (($before > 0) ? "HAVING last_id < '" . (int) $before . "'" : "") . "
        ORDER BY last_id DESC
        LIMIT " . ($limit + 1)
    );

    $next = 0;

    if (count($groups) > $limit) {
        $groups = array_slice($groups, 0, $limit);
        $next = (int) $groups[$limit - 1]['last_id'];
    }

    if (empty($groups)) {
        return array('entries' => array(), 'next' => 0);
    }

    $ids = array();
    foreach ($groups as $group) {
        $ids[] = "'" . escape((string) $group['request_id']) . "'";
    }

    $by_request = array();
    foreach ((array) db_items("SELECT * FROM erp_audit_log WHERE request_id IN (" . implode(', ', $ids) . ") ORDER BY id ASC") as $row) {
        $by_request[(string) $row['request_id']][] = erp_audit_row_for_reader($row);
    }

    $entries = array();
    foreach ($groups as $group) {
        if (!empty($by_request[(string) $group['request_id']])) {
            $entries[] = array('request_id' => (string) $group['request_id'], 'rows' => $by_request[(string) $group['request_id']]);
        }
    }

    return array('entries' => $entries, 'next' => $next);
}

/**
 * The people and applications the trail names, for the filter.
 *
 * @return array  username => source
 */
function erp_audit_people()
{
    if (!erp_audit_ready()) {
        return array();
    }

    $people = array();
    foreach ((array) db_items("SELECT username, MAX(source) AS source FROM erp_audit_log WHERE username <> '' GROUP BY username ORDER BY username ASC LIMIT 300") as $row) {
        $people[(string) $row['username']] = (string) $row['source'];
    }

    return $people;
}

/**
 * Every line a filter matches, newest first, read in slices so a long trail
 * is not held in memory at once.
 *
 * @param callable $read   fn($last, $count): the next $count rows older than
 *                         line $last, 0 for the newest
 * @param int      $slice
 * @return Generator  the rows
 */
function erp_audit_lines($read, $slice = 1000)
{
    $last = 0;

    do {
        $rows = $read($last, $slice);

        foreach ($rows as $row) {
            $last = (int) $row['id'];
            yield $row;
        }
    } while (count($rows) === $slice);
}

/**
 * The trail as CSV, line by line: every line of the filters given, however
 * many. The Excel form of it is one sheet; a trail with more rows than a
 * sheet holds is sent as this CSV (pg_list_excel_fits()).
 * A slice that cannot be read ends in output_error(), so the caller holds the
 * output back until this returns (includes/fn/export_hold.php).
 *
 * @param array $filters
 * @return void
 */
function erp_audit_csv($filters)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');

    $out = fopen('php://output', 'w');
    $delimiter = erp_csv_delimiter();
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array(
        lang('Date'), lang('Source'), lang('User'), lang('IP address'), lang('Action'),
        lang('Record'), lang('Record ID'), lang('Number or name'), lang('Amount'), lang('Currency'), lang('Details'),
    ), $delimiter, '"', pg_csv_escape_char());

    $sources = erp_audit_sources();
    $types = erp_audit_object_types();
    $where = erp_audit_where($filters);
    $searched = (trim((string) ($filters['search'] ?? '')) !== '');
    $columns = '*' . ($searched ? ', ' . erp_audit_found_sql((string) $filters['search']) : '');
    $read = function ($last, $count) use ($where, $columns) {
        return db_items("SELECT " . $columns . " FROM erp_audit_log WHERE " . $where . (($last > 0) ? " AND id < '" . (int) $last . "'" : "") . " ORDER BY id DESC LIMIT " . (int) $count);
    };

    // A trail of many years takes longer than a page may.
    pg_time_limit(0);

    // Text a customer or user typed (an account title from a web order's
    // billing name, a log line) is guarded against formula injection;
    // the date, ids and the amount stay as they are.
    foreach (erp_audit_lines($read) as $row) {
        $stored = $row;
        $row = erp_audit_row_for_reader($row);

        if ($searched && !erp_audit_found_by_shown($stored, $row)) {
            continue;
        }

        $is_log = ((string) $row['event'] === 'log');
        fputcsv($out, array(
            date('Y-m-d H:i:s', (int) $row['created_at']),
            $sources[erp_audit_actor_kind($row)] ?? (string) $row['source'],
            pg_csv_formula_guard((string) $row['username']),
            (string) $row['ip'],
            $is_log ? pg_csv_formula_guard((string) $row['description']) : pg_csv_formula_guard(erp_audit_event_text($row)),
            $is_log ? '' : ($types[(string) $row['object_type']][0] ?? (string) $row['object_type']),
            $is_log ? '' : (int) $row['object_id'],
            pg_csv_formula_guard((string) $row['label']),
            ($is_log || ($row['amount'] === null)) ? '' : number_format(((int) $row['amount']) / 100, 2, '.', ''),
            (string) $row['currency'],
            $is_log ? '' : pg_csv_formula_guard((string) $row['detail']),
        ), $delimiter, '"', pg_csv_escape_char());
    }

    fclose($out);
}

/**
 * @return array  source => label
 */
function erp_audit_sources()
{
    return array(
        'panel' => lang('Panel'),
        'api' => lang('API'),
        'job' => lang('Scheduled job'),
        'link' => lang('Without a login (link or outside service)'),
    );
}

/**
 * What an erasure changes in one event line of the person's account or of
 * its documents: an account's label is its title, and the payload keys that
 * name the person take the values the erasure writes to the account. Every
 * other key stays, and so does a document's number. Pure.
 *
 * @param array    $row     object_type, label, detail
 * @param array    $fields  object_type => payload key => value
 *                          (pg_privacy_erase_erp_audit_fields())
 * @param string   $name    what '{name}' becomes
 * @param callable $token   what '{token}' becomes, from the value there
 * @return array  column => new value, empty when nothing changes
 */
function erp_audit_erase_event_row(array $row, array $fields, $name, $token)
{
    $type = (string) ($row['object_type'] ?? '');
    $changes = array();

    if (($type === 'account') && ((string) ($row['label'] ?? '') !== (string) $name)) {
        $changes['label'] = (string) $name;
    }

    $detail = json_decode((string) ($row['detail'] ?? ''), true);

    if (!is_array($detail)) {
        return $changes;
    }

    $changed = false;

    foreach ((array) ($fields[$type] ?? array()) as $key => $value) {
        if (!array_key_exists($key, $detail) || is_array($detail[$key])) {
            continue;
        }

        if ($value === '{name}') {
            $value = (string) $name;
        } elseif ($value === '{token}') {
            $value = (string) call_user_func($token, (string) $detail[$key]);
        }

        if ((string) $detail[$key] !== (string) $value) {
            $detail[$key] = $value;
            $changed = true;
        }
    }

    if ($changed) {
        $changes['detail'] = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $changes;
}

/**
 * A log line with an account's title replaced. The ERP's lines write a title
 * in brackets, so only a whole title is matched: "Ali" inside "(Ali Veli)"
 * is another account's. Pure.
 *
 * @param string   $line
 * @param string[] $titles
 * @param string   $name
 * @return string
 */
function erp_audit_erase_title_in_line($line, array $titles, $name)
{
    foreach ($titles as $title) {
        if ((string) $title !== '') {
            $line = str_replace('(' . $title . ')', '(' . $name . ')', (string) $line);
        }
    }

    return (string) $line;
}

/**
 * A quote's signature line with the signer's name replaced: it stands in the
 * sentence without brackets, so it is matched as whole words. Pure.
 *
 * @param string   $line
 * @param string[] $signers
 * @param string   $name
 * @return string
 */
function erp_audit_erase_signer_in_line($line, array $signers, $name)
{
    foreach ($signers as $signer) {
        if ((string) $signer === '') {
            continue;
        }

        $changed = preg_replace_callback('/(?<![\p{L}\p{N}])' . preg_quote((string) $signer, '/') . '(?![\p{L}\p{N}])/u', function () use ($name) {
            return (string) $name;
        }, (string) $line);

        $line = is_string($changed) ? $changed : $line;
    }

    return (string) $line;
}

/**
 * The log lines that name an account by its title, and the place of the
 * title in each.
 *
 * @return array  English sentence => number of its {var:N}
 */
function erp_audit_account_sentence_keys()
{
    return array(
        'erp account ({var:1}): an exchange difference written while a deposit was held was taken back ({var:2})' => 1,
        'erp account ({var:1}): the exchange difference left at a zero balance was written ({var:2})' => 1,
        'erp account ({var:1}) was aligned with {var:2}: {var:3}' => 1,
        'erp account ({var:1}) was changed' => 1,
        'erp account ({var:1}) was created' => 1,
        'erp account ({var:1}) was opened from a document form' => 1,
        'erp account ({var:1}) was opened under the name GİB registers for its tax number instead of {var:2}' => 1,
        'erp account ({var:1}) was sent to {var:2}' => 1,
        'erp account ({var:1}) was taken in from {var:2}' => 1,
        'erp price list of account ({var:1}) was changed' => 1,
        'erp price of product ({var:1}) for account ({var:2}) was changed: {var:3} from "{var:4}" to "{var:5}"' => 2,
        'erp product ({var:1}) was taken off the price list of account ({var:2})' => 2,
        'erp reconciliation letter for account ({var:1}) was e-mailed to {var:2}' => 1,
    );
}

/**
 * The log lines that carry the address something was e-mailed to, and what
 * they name beside it: a document by its number, an account by its title.
 *
 * @return array  English sentence => array('type', 'name' and 'address': the
 *                numbers of their {var:N})
 */
function erp_audit_mail_sentence_keys()
{
    return array(
        'erp reconciliation letter for account ({var:1}) was e-mailed to {var:2}' => array('type' => 'account', 'name' => 1, 'address' => 2),
        'erp invoice {var:1} was e-mailed to {var:2}' => array('type' => 'invoice', 'name' => 1, 'address' => 2),
        'ERP invoice {var:1} was e-mailed to {var:2} through the API.' => array('type' => 'invoice', 'name' => 1, 'address' => 2),
        'erp quote {var:1} was e-mailed to {var:2}' => array('type' => 'quote', 'name' => 1, 'address' => 2),
        'ERP quote {var:1} was e-mailed to {var:2} through the API.' => array('type' => 'quote', 'name' => 1, 'address' => 2),
        'erp receipt {var:1} was e-mailed to {var:2}' => array('type' => 'receipt', 'name' => 1, 'address' => 2),
        'erp payment {var:1} was e-mailed to {var:2}' => array('type' => 'receipt', 'name' => 1, 'address' => 2),
        'ERP receipt {var:1} was e-mailed to {var:2} through the API.' => array('type' => 'receipt', 'name' => 1, 'address' => 2),
        'erp purchase order {var:1} was e-mailed to {var:2}' => array('type' => 'purchase_order', 'name' => 1, 'address' => 2),
        'ERP purchase order {var:1} was e-mailed to {var:2} through the API.' => array('type' => 'purchase_order', 'name' => 1, 'address' => 2),
    );
}

/**
 * The log lines that name an account by its id beside its title: whose they
 * are is certain, whatever title the account had that day.
 *
 * @return array  English sentence => array('id', 'title': the numbers of
 *                their {var:N})
 */
function erp_audit_numbered_account_sentence_keys()
{
    return array(
        'ERP account #{var:1} ({var:2}) was opened through the API.' => array('id' => 1, 'title' => 2),
        'ERP account #{var:1} ({var:2}) was changed through the API: {var:3}.' => array('id' => 1, 'title' => 2),
        'erp opening balance of account #{var:1} ({var:2}) was changed from {var:3} to {var:4}' => array('id' => 1, 'title' => 2),
        'erp opening balance of account #{var:1} ({var:2}) was entered in {var:3} line(s): {var:4}, dated {var:5}' => array('id' => 1, 'title' => 2),
        'erp opening balance of account #{var:1} ({var:2}) in {var:3} line(s) was moved from {var:4} to {var:5}' => array('id' => 1, 'title' => 2),
    );
}

/**
 * The sentences that name an account (erp_audit_account_sentence_keys()) as
 * one language writes them.
 *
 * @param string $language
 * @return array  sentence => number of the title's {var:N}
 */
function erp_audit_account_sentences($language)
{
    return erp_audit_sentences(erp_audit_account_sentence_keys(), $language);
}

/**
 * Log sentences as one language writes them.
 *
 * @param array  $keys      English sentence => what is known of it
 * @param string $language
 * @return array  sentence => the same
 */
function erp_audit_sentences(array $keys, $language)
{
    $sentences = array();

    foreach ($keys as $key => $known) {
        $text = lang(array('string' => $key, 'language' => (string) $language, 'if_known' => true));

        if (is_string($text) && ($text !== '')) {
            $sentences[$text] = $known;
        } elseif ($language === 'en') {
            $sentences[$key] = $known;
        }
    }

    return $sentences;
}

/**
 * What a log line holds in the places of a sentence. Pure.
 *
 * @param string $line
 * @param string $sentence  with its {var:N}
 * @param array  $shapes    N => the pattern of its value, without groups of
 *                          its own; any text when not given
 * @return array  N => array(value, its offset in bytes); empty when the line
 *                is not this sentence
 */
function erp_audit_erase_line_values($line, $sentence, array $shapes)
{
    $pattern = '';
    $places = array();

    foreach (preg_split('/\{var:(\d+)\}/', (string) $sentence, -1, PREG_SPLIT_DELIM_CAPTURE) as $index => $part) {
        if ($index % 2) {
            $places[] = (int) $part;
            $pattern .= '(' . ($shapes[(int) $part] ?? '.*') . ')';
        } else {
            $pattern .= preg_quote($part, '/');
        }
    }

    // The API adds the application's name to the sentence.
    if (!preg_match('/^' . $pattern . '(?: \(.*\))?$/su', (string) $line, $match, PREG_OFFSET_CAPTURE)) {
        return array();
    }

    $values = array();

    foreach ($places as $index => $place) {
        $values[$place] = $match[$index + 1];
    }

    return $values;
}

/**
 * A log line with the addresses something was e-mailed to replaced. Where
 * the line names one of the given titles or documents, every address goes,
 * one another living record has too, as in the record of a document's own
 * e-mails; in any other line only the person's own, and an address another
 * living record has stays. Pure.
 *
 * @param string   $line
 * @param array    $names      type => the titles or numbers of that type
 * @param callable $token      what an address becomes
 * @param array    $sentences  erp_audit_mail_sentence_keys() in a language
 * @param string[] $emails     the person's addresses, in lower case
 * @param string[] $shared     those of them another living record has
 * @return array  line, left (bool: it keeps a shared address)
 */
function erp_audit_erase_mail_sentence($line, array $names, $token, array $sentences, array $emails = array(), array $shared = array())
{
    // The name is read as short as it can be: a sentence may put a comma
    // between it and the first address, as there is between two addresses.
    // An address an earlier erasure replaced stands as a person token.
    $address = '(?:[^\s,]+@[^\s,]+|[0-9a-f]{64})';

    foreach ($sentences as $sentence => $place) {
        $values = erp_audit_erase_line_values($line, $sentence, array(
            $place['name'] => '.*?',
            $place['address'] => $address . '(?:, ' . $address . ')*',
        ));

        if (!$values) {
            continue;
        }

        $own = in_array($values[$place['name']][0], $names[$place['type']] ?? array(), true);
        $left = false;
        $out = array();
        list($addresses, $offset) = $values[$place['address']];

        foreach (explode(', ', $addresses) as $one) {
            $email = mb_strtolower(trim($one), 'UTF-8');

            if (!$own && in_array($email, $shared, true)) {
                $left = true;
            } elseif ((strpos($one, '@') !== false) && ($own || in_array($email, $emails, true))) {
                $one = (string) call_user_func($token, $one);
            }

            $out[] = $one;
        }

        return array('line' => substr_replace((string) $line, implode(', ', $out), $offset, strlen($addresses)), 'left' => $left);
    }

    return array('line' => (string) $line, 'left' => false);
}

/**
 * The title a log line gives one of these accounts beside its id. Pure.
 *
 * @param string $line
 * @param int[]  $account_ids
 * @param array  $sentences    erp_audit_numbered_account_sentence_keys() in a
 *                             language
 * @return array  title, its offset in bytes; empty when the line names none
 */
function erp_audit_erase_numbered_title($line, array $account_ids, array $sentences)
{
    foreach ($sentences as $sentence => $place) {
        $values = erp_audit_erase_line_values($line, $sentence, array($place['id'] => '\d+'));

        if ($values && in_array((int) $values[$place['id']][0], $account_ids, true)) {
            return $values[$place['title']];
        }
    }

    return array();
}

/**
 * A log line with the account's title replaced, when the line is one of the
 * sentences that name an account and the title stands in the account's
 * place; a till or a product of the same name is left. Pure.
 *
 * @param string   $line
 * @param string[] $titles
 * @param string   $name
 * @param array    $sentences  see erp_audit_account_sentences()
 * @return string
 */
function erp_audit_erase_account_sentence($line, array $titles, $name, array $sentences)
{
    foreach ($titles as $title) {
        if (((string) $title === '') || (strpos((string) $line, '(' . $title . ')') === false)) {
            continue;
        }

        foreach ($sentences as $sentence => $place) {
            $parts = explode('{var:' . (int) $place . '}', (string) $sentence, 2);

            if (count($parts) !== 2) {
                continue;
            }

            foreach ($parts as $index => $part) {
                $parts[$index] = preg_replace('/\\\\\{var\\\\?:\d\\\\\}/', '.*', preg_quote($part, '/'));
            }

            // The API adds the application's name to the sentence.
            if (preg_match('/^(' . $parts[0] . ')' . preg_quote((string) $title, '/') . '(' . $parts[1] . '(?: \(.*\))?)$/su', (string) $line, $match)) {
                return $match[1] . $name . $match[2];
            }
        }
    }

    return (string) $line;
}

/**
 * The lines an erasure changes for a person's current accounts, and how:
 * the event lines of the accounts and of their documents, and the log lines
 * that name an account by a title it has or had, or carry the address its
 * letter or document was e-mailed to. Read before the accounts lose their
 * titles.
 *
 * The titles it had are those its own rows carry: the one it was opened
 * with, and those the API logged a change under beside the account's id. A
 * change on the screen is logged under the new title alone, with no id, so
 * a title only the screen gave it is not known here.
 *
 * A log line holds no record id. In a request that also announced an event
 * of the accounts, every whole title is replaced; in any other request only
 * a sentence that names an account is taken. Where another account has the
 * same title, or another account's document the same number, a line that
 * could be its own is left.
 *
 * Every address leaves the accounts' own letters and documents. The person's
 * own addresses leave every other line that says something was e-mailed,
 * whatever title or number it names, unless another living record has the
 * address too.
 *
 * @param int[]    $account_ids  none for a person without an account
 * @param array    $fields  see erp_audit_erase_event_row()
 * @param string   $name    the accounts' title after the erasure
 * @param callable $token   see erp_audit_erase_event_row()
 * @param string[] $emails  the person's addresses, in lower case
 * @param string[] $shared  those of them another living record has
 * @return array  changes: line id => column => new value; left: how many
 *                lines keep a shared address; titles: those the accounts have
 *                and had
 */
function erp_audit_erase_changes(array $account_ids, array $fields, $name, $token, array $emails = array(), array $shared = array())
{
    $account_ids = array_values(array_filter(array_map('intval', $account_ids)));

    if (!$account_ids) {
        $mails = erp_audit_erase_mail_lines(array(), array(), $token, $emails, $shared);

        return array('changes' => array_map(function ($line) {
            return array('description' => $line);
        }, $mails['lines']), 'left' => $mails['left'], 'titles' => array());
    }

    $in = implode(', ', $account_ids);
    $own = array("(object_type = 'account' AND object_id IN (" . $in . "))");

    foreach (array(
        'invoice' => 'erp_invoices',
        'receipt' => 'erp_cash_transactions',
        'waybill' => 'erp_waybills',
        'quote' => 'erp_quotes',
        'purchase_order' => 'erp_purchase_orders',
    ) as $type => $table) {
        if (pg_schema_has($table, 'account_id')) {
            $own[] = "(object_type = '" . $type . "' AND object_id IN (SELECT id FROM " . $table . " WHERE account_id IN (" . $in . ")))";
        }
    }

    $changes = array();
    $requests = array();
    $signers = array();
    $own_lines = array();
    $titles = (array) db_values("SELECT title FROM erp_accounts WHERE id IN (" . $in . ")");

    foreach ((array) db_items("SELECT id, request_id, object_type, label, detail FROM erp_audit_log WHERE " . implode(' OR ', $own)) as $row) {
        $request_id = (string) $row['request_id'];
        $detail = json_decode((string) $row['detail'], true);
        $own_lines[(int) $row['id']] = true;
        $requests[$request_id] = "'" . escape($request_id) . "'";

        if ($row['object_type'] === 'account') {
            $titles[] = (string) $row['label'];
            $titles[] = is_array($detail) ? (string) ($detail['title'] ?? '') : '';
        } elseif (is_array($detail) && isset($detail['signer_name'])) {
            $signers[$request_id][] = (string) $detail['signer_name'];
        }

        $change = erp_audit_erase_event_row($row, $fields, $name, $token);

        if ($change) {
            $changes[(int) $row['id']] = $change;
        }
    }

    // The lines that name the accounts by id, and the titles they carry.
    $numbered = erp_audit_erase_numbered_lines($account_ids, $name);
    $titles = array_merge($titles, $numbered['titles']);
    $lines = $numbered['lines'];

    $titles = array_values(array_diff(array_unique(array_filter(array_map('strval', $titles), 'strlen')), array((string) $name)));

    // The titles no other account bears.
    $only = array();

    foreach ($titles as $title) {
        if ((int) db_value("SELECT COUNT(*) FROM erp_accounts WHERE title = '" . escape($title) . "' AND id NOT IN (" . $in . ")") === 0) {
            $only[] = $title;
        }
    }

    // The lines with the address a letter or a document was e-mailed to.
    $mails = erp_audit_erase_mail_lines($account_ids, $only, $token, $emails, $shared);
    $lines += $mails['lines'];

    foreach ($lines as $id => $line) {
        $changes[$id] = array('description' => $line);
    }

    // The log lines of the requests that announced something of the accounts.
    $rows = $requests
        ? (array) db_items("SELECT id, request_id, event, description FROM erp_audit_log WHERE request_id IN (" . implode(', ', $requests) . ")")
        : array();
    $shared = array();

    foreach ($rows as $row) {
        if (($row['event'] !== 'log') && !isset($own_lines[(int) $row['id']])) {
            $shared[(string) $row['request_id']] = true;
        }
    }

    foreach ($rows as $row) {
        if ($row['event'] !== 'log') {
            continue;
        }

        $request_id = (string) $row['request_id'];
        $line = erp_audit_erase_title_in_line($lines[(int) $row['id']] ?? $row['description'], isset($shared[$request_id]) ? $only : $titles, $name);
        $line = erp_audit_erase_signer_in_line($line, $signers[$request_id] ?? array(), $name);

        if ($line !== (string) $row['description']) {
            $changes[(int) $row['id']] = array('description' => $line);
        }
    }

    if (!$only) {
        return array('changes' => $changes, 'left' => $mails['left'], 'titles' => $titles);
    }

    // The log lines of the other requests.
    $likes = array();

    foreach ($only as $title) {
        $likes[] = "description LIKE '%" . escape(addcslashes('(' . $title . ')', '%_\\')) . "%'";
    }

    $rows = (array) db_items("SELECT id, description FROM erp_audit_log WHERE event = 'log' AND (" . implode(' OR ', $likes) . ")"
        . ($requests ? " AND request_id NOT IN (" . implode(', ', $requests) . ")" : ''));

    foreach ($rows as $index => $row) {
        $rows[$index]['description'] = $lines[(int) $row['id']] ?? $row['description'];
    }

    $named = erp_audit_erase_read_lines($rows, erp_audit_account_sentence_keys(), function ($line, $sentences) use ($only, $name) {
        return erp_audit_erase_account_sentence($line, $only, $name, $sentences);
    });

    foreach ($named as $id => $line) {
        $changes[$id] = array('description' => $line);
    }

    return array('changes' => $changes, 'left' => $mails['left'], 'titles' => $titles);
}

/**
 * Log lines rewritten by the sentence each is. A line is in the language the
 * software spoke when it was written: a language is read only while a line
 * is left to recognise.
 *
 * @param array[]  $rows    id, description
 * @param array    $keys    English sentence => what is known of it
 * @param callable $change  (line, the sentences in a language, line id) =>
 *                          new line
 * @return string[]  line id => new line, the changed ones only
 */
function erp_audit_erase_read_lines(array $rows, array $keys, $change)
{
    $lines = array();
    $languages = $rows
        ? array_unique(array_merge(array((string) lang(array('info' => true)), 'en'), erp_audit_languages()))
        : array();

    foreach ($languages as $language) {
        if (!$rows) {
            break;
        }

        $sentences = erp_audit_sentences($keys, $language);

        foreach ($rows as $index => $row) {
            $line = call_user_func($change, (string) $row['description'], $sentences, (int) $row['id']);

            if ($line !== (string) $row['description']) {
                $lines[(int) $row['id']] = $line;
                unset($rows[$index]);
            }
        }
    }

    return $lines;
}

/**
 * The log lines that name the accounts by id, without their titles, and the
 * titles they carried.
 *
 * @param int[]  $account_ids
 * @param string $name
 * @return array  lines: line id => new line; titles: string[]
 */
function erp_audit_erase_numbered_lines(array $account_ids, $name)
{
    $titles = array();
    // Every language writes the id apart from other digits.
    $ids = implode('|', array_map('intval', $account_ids));

    $lines = erp_audit_erase_read_lines(
        (array) db_items("SELECT id, description FROM erp_audit_log WHERE event = 'log' AND description LIKE '%API%' AND description REGEXP '(^|[^0-9])(" . $ids . ")([^0-9]|$)'"),
        erp_audit_numbered_account_sentence_keys(),
        function ($line, $sentences) use ($account_ids, $name, &$titles) {
            $title = erp_audit_erase_numbered_title($line, $account_ids, $sentences);

            if (!$title) {
                return $line;
            }

            $titles[] = (string) $title[0];

            return substr_replace($line, (string) $name, $title[1], strlen($title[0]));
        }
    );

    return array('lines' => $lines, 'titles' => $titles);
}

/**
 * The log lines with the address a letter or a document was e-mailed to,
 * without the address: those of the accounts, and those that carry one of
 * the person's own addresses. A document is the account's by its number,
 * which must be no other account's.
 *
 * @param int[]    $account_ids
 * @param string[] $titles       the titles no other account bears
 * @param callable $token        see erp_audit_erase_event_row()
 * @param string[] $emails       see erp_audit_erase_changes()
 * @param string[] $shared       see erp_audit_erase_changes()
 * @return array  lines: line id => new line; left: how many lines keep a
 *                shared address
 */
function erp_audit_erase_mail_lines(array $account_ids, array $titles, $token, array $emails, array $shared)
{
    $in = implode(', ', array_map('intval', $account_ids));
    $names = array('account' => $titles);
    $searched = array_values($emails);

    foreach ($titles as $title) {
        $searched[] = '(' . $title . ')';
    }

    // The erasure loads this file alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_numbers.php');

    // A purchase invoice carries the supplier's own number and is never
    // e-mailed. A receipt from before the numbers is named by its id.
    foreach (array(
        'invoice' => array('erp_invoices', " AND direction = 'sales'"),
        'quote' => array('erp_quotes', ''),
        'purchase_order' => array('erp_purchase_orders', ''),
        'receipt' => array('erp_cash_transactions', " AND doc_type IN ('collection', 'payment')"),
    ) as $type => $source) {
        if (($in === '') || !pg_schema_has($source[0], 'account_id')) {
            continue;
        }

        $number = ($type !== 'receipt') ? 'full_number' : (erp_receipt_numbers_ready() ? "IF(full_number = '', CONCAT('#', id), full_number)" : "CONCAT('#', id)");
        $numbers = array_values(array_unique(array_filter(array_map('strval', (array) db_values("SELECT " . $number . " FROM " . $source[0] . " WHERE account_id IN (" . $in . ")" . $source[1])), 'strlen')));
        $others = array();

        foreach (array_chunk($numbers, 200) as $chunk) {
            $others = array_merge($others, (array) db_values("SELECT " . $number . " FROM " . $source[0] . " WHERE " . $number . " IN ('" . implode("', '", array_map('escape', $chunk)) . "') AND COALESCE(account_id, 0) NOT IN (" . $in . ")" . $source[1]));
        }

        $others = array_map('mb_strtolower', array_map('strval', $others));
        $names[$type] = array_values(array_filter($numbers, function ($number) use ($others) {
            return !in_array(mb_strtolower($number), $others, true);
        }));
        $searched = array_merge($searched, $names[$type]);
    }

    $lines = array();
    $left = array();

    foreach (array_chunk($searched, 200) as $chunk) {
        $likes = array();

        foreach ($chunk as $text) {
            $likes[] = "description LIKE '%" . escape(addcslashes($text, '%_\\')) . "%'";
        }

        $lines += erp_audit_erase_read_lines(
            (array) db_items("SELECT id, description FROM erp_audit_log WHERE event = 'log' AND description LIKE '%@%' AND (" . implode(' OR ', $likes) . ")"),
            erp_audit_mail_sentence_keys(),
            function ($line, $sentences, $id) use ($names, $token, $emails, $shared, &$left) {
                $read = erp_audit_erase_mail_sentence($line, $names, $token, $sentences, $emails, $shared);

                if ($read['left']) {
                    $left[$id] = true;
                }

                return $read['line'];
            }
        );
    }

    return array('lines' => $lines, 'left' => count($left));
}

/**
 * The languages the software ships its wording in.
 *
 * @return string[]
 */
function erp_audit_languages()
{
    $languages = array();

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/local/*') as $path) {
        $languages[] = basename((string) $path, '.json');
    }

    return array_values(array_unique($languages));
}

/**
 * Write what an erasure changes (erp_audit_erase_changes()): the text of a
 * line only. Who acted, when, from where, on which record and for how much
 * stay as they were written.
 *
 * @param array $changes  line id => column => new value
 * @return void
 */
function erp_audit_erase_write(array $changes)
{
    $columns = array('label', 'description', 'detail');

    foreach ($changes as $id => $change) {
        $set = array();

        foreach ($columns as $column) {
            if (isset($change[$column])) {
                $set[] = $column . " = '" . escape((string) $change[$column]) . "'";
            }
        }

        if ($set) {
            db("UPDATE erp_audit_log SET " . implode(', ', $set) . " WHERE id = '" . (int) $id . "'");
        }
    }
}
