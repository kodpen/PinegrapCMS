<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where an erased person's name may still stand: the records an erasure
 * leaves on purpose (the bank's own lines, what a person typed, documents
 * already sent) and those only the name points at, which may mean somebody
 * else. One list for the erasure's screens and for its line in the audit
 * trail, so that whoever runs it can finish it by hand. The texts the
 * erasure replaces by itself: includes/fn/privacy_copied_texts.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_workspace_names.php');

// Rows read of one kind at most, and the records of a kind that are linked.
define('PG_PRIVACY_NAMES_LEFT_ROWS', 2000);
define('PG_PRIVACY_NAMES_LEFT_LINKS', 100);

// How long log_activity() keeps a line of the site log, in seconds.
define('PG_PRIVACY_SITE_LOG_KEEP', 15552000);

// How long an import's file stays by itself, in seconds: after its end
// (PG_IMPORT_UNDO_DAYS), and after an upload that was never started
// (PG_IMPORT_UNSTARTED_DAYS).
define('PG_PRIVACY_IMPORT_FILE_KEEP', 2592000);
define('PG_PRIVACY_IMPORT_WAIT_KEEP', 604800);

/**
 * The kinds of records a name may still stand in.
 *
 * table, texts: where it is looked for; JSON is read by its values.
 * tied:  the condition of the person's own records. There one word of the
 *        name is enough, as a bank cuts and turns names; elsewhere the whole
 *        name counts. With 'all' every tied record is listed, unread; with
 *        'exact' the text has to be the name and nothing else.
 * skip:  the ids the erasure replaces by itself, or that are about them.
 * also:  the person's addresses and user names, looked for in the texts and,
 *        whole, in the column user names; numbers, where given, however
 *        they are written. A row the erasure cleans is read
 *        for them as it will stand.
 * piece: the rows one read brings, where a row is a whole file.
 * goes:  the column of the row's time and how long it is kept by itself; a
 *        third value is the earliest time to count from.
 * said:  what is said of that day instead of the common sentence.
 * by:    what the software does with them and what is left to do by hand.
 * ref:   the id the link opens; none for a list that opens no record.
 * people: the ref is a person: they are named, counted by themselves, and
 *        nothing is said of the records.
 * url:   its screen, the id at the end. area: who may open it.
 *
 * @param array $scope  see pg_privacy_erase_scope(), pg_privacy_copied_scope()
 * @return array  kind => what is said above, id and label
 */
function pg_privacy_names_left_kinds(array $scope)
{
    $account = _pg_privacy_export_in('account_id', $scope['account_ids']);
    $of = function ($column, $table) use ($account) {
        return ($account === '') ? '' : $column . ' IN (SELECT id FROM ' . $table . ' WHERE ' . $account . ')';
    };

    // As the entry bookings of pg_privacy_erase_tables() finds them.
    $own_bookings = _pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', $scope['user_ids'] ?? array()),
        _pg_privacy_export_in('email', $scope['emails'] ?? array()),
        _pg_privacy_export_in('id', $scope['booking_ids'] ?? array()),
    ));
    $own_bookings = (($own_bookings !== '') && pg_schema_has('bookings', 'notes'))
        ? array_diff(array_map('intval', db_values("SELECT id FROM bookings WHERE " . $own_bookings)), array_map('intval', $scope['other_booking_ids'] ?? array()))
        : array();

    // An import that goes on leaves the person's rows out
    // (includes/fn/privacy_waiting_imports.php).
    $left_out = ($scope['plain_emails'] ?? array())
        ? lang('The import leaves out the rows that hold this person\'s e-mail address. A row of theirs without it is not recognised: look for one yourself when the import is done.')
        : lang('This person has no e-mail address of their own, so the import cannot leave their rows out: look for them yourself when it is done.');

    return array(
        'bank_lines' => array('label' => lang('Bank statement lines'), 'table' => 'erp_bank_statement_lines', 'texts' => array('description'),
            'tied' => _pg_privacy_export_any(array($of('cash_id', 'erp_cash_transactions'), _pg_privacy_export_in('id', $scope['bank_line_ids']))), 'ref' => 'statement_id', 'url' => 'erp_bank_statement.php?id=', 'area' => 'erp'),
        // The same bank's lines before their columns are chosen: the file's
        // rows, which only the name ties to anybody.
        'bank_unread' => array('label' => lang('Bank statements whose columns are not chosen yet'), 'table' => 'erp_bank_statements', 'texts' => array('raw_rows'), 'piece' => 5,
            'tied' => '', 'ref' => 'id', 'url' => 'erp_bank_statement.php?id=', 'area' => 'erp'),
        // Books already handed over: a pack holds the documents and payments
        // of its period and every account that had a balance when it ended.
        'accountant_packs' => array('label' => lang('Accountant packs already made'), 'table' => 'erp_accountant_packages', 'texts' => array(), 'all' => true,
            'tied' => pg_privacy_names_left_packs($account), 'url' => 'erp_accountant.php?tab=packs', 'area' => 'erp'),
        'receipts' => array('label' => lang('Descriptions of receipts and payments'), 'table' => 'erp_cash_transactions', 'texts' => array('description'),
            'tied' => $account, 'skip' => $scope['bank_cash_ids'], 'where' => "doc_type IN ('collection', 'payment', 'cancel')",
            'ref' => "CASE WHEN doc_type = 'cancel' THEN doc_id ELSE id END", 'url' => 'erp_receipt.php?id=', 'area' => 'erp'),
        'account_movements' => array('label' => lang('Descriptions of account movements'), 'table' => 'erp_account_transactions', 'texts' => array('description'),
            'tied' => $account, 'where' => "doc_type NOT IN ('collection', 'payment', 'cancel')", 'ref' => 'account_id', 'url' => 'edit_erp_account.php?id=', 'area' => 'erp'),
        'expenses' => array('label' => lang('Expenses'), 'table' => 'erp_expenses', 'texts' => array('supplier', 'description', 'document_no', 'cancel_reason'),
            'tied' => '', 'ref' => 'id', 'url' => 'edit_erp_expense.php?id=', 'area' => 'erp'),
        // Each expense it writes carries the same words again.
        'repeating_expenses' => array('label' => lang('Repeating expenses'), 'table' => 'erp_expense_recurrences', 'texts' => array('supplier', 'description'),
            'tied' => '', 'ref' => 'source_expense_id', 'url' => 'edit_erp_expense.php?id=', 'area' => 'erp'),
        'makes' => array('label' => lang('Notes of make entries'), 'table' => 'erp_makes', 'texts' => array('note', 'cancel_reason'),
            'tied' => '', 'ref' => 'id', 'url' => 'erp_make.php?id=', 'area' => 'erp'),
        'invoice_notes' => array('label' => lang('Notes of invoices'), 'table' => 'erp_invoices', 'texts' => array('notes'),
            'tied' => $account, 'ref' => 'id', 'url' => 'edit_erp_invoice.php?id=', 'area' => 'erp'),
        'invoice_lines' => array('label' => lang('Lines of invoices'), 'table' => 'erp_invoice_items', 'texts' => array('description'),
            'tied' => $of('invoice_id', 'erp_invoices'), 'ref' => 'invoice_id', 'url' => 'edit_erp_invoice.php?id=', 'area' => 'erp'),
        'quotes' => array('label' => lang('Notes and lines of quotes'), 'table' => 'erp_quotes', 'texts' => array('notes', 'line_data'),
            'tied' => $account, 'ref' => 'id', 'url' => 'edit_erp_quote.php?id=', 'area' => 'erp'),
        'purchase_orders' => array('label' => lang('Notes and lines of purchase orders'), 'table' => 'erp_purchase_orders', 'texts' => array('notes', 'line_data'),
            'tied' => $account, 'ref' => 'id', 'url' => 'edit_erp_purchase_order.php?id=', 'area' => 'erp'),
        'waybills' => array('label' => lang('Notes of waybills'), 'table' => 'erp_waybills', 'texts' => array('notes'),
            'tied' => $account, 'ref' => 'id', 'url' => 'edit_erp_waybill.php?id=', 'area' => 'erp'),
        'waybill_lines' => array('label' => lang('Lines of waybills'), 'table' => 'erp_waybill_items', 'texts' => array('description'),
            'tied' => $of('waybill_id', 'erp_waybills'), 'ref' => 'waybill_id', 'url' => 'edit_erp_waybill.php?id=', 'area' => 'erp'),
        'cheques' => array('label' => lang('Cheques and notes'), 'table' => 'erp_cheques', 'texts' => array('drawer', 'notes'),
            'tied' => $account, 'ref' => 'id', 'url' => 'erp_cheque.php?id=', 'area' => 'erp'),
        'edocuments' => array('label' => lang('E-documents already sent'), 'table' => 'erp_invoices', 'texts' => array(), 'all' => true,
            'tied' => $account, 'where' => "gib_number <> ''", 'ref' => 'id', 'url' => 'edit_erp_invoice.php?id=', 'area' => 'erp'),
        // The PDFs kept as the documents were issued stay by law, as the
        // documents do.
        'kept_invoices' => array('label' => lang('PDFs kept with invoices; they stay by law'), 'table' => 'files', 'texts' => array(), 'all' => true,
            'tied' => pg_schema_has('files', 'erp_doc_type') ? $of('erp_doc_id', 'erp_invoices') : '', 'where' => "erp_doc_type IN ('invoice', 'edoc', 'hours', 'hours_old')", 'ref' => 'erp_doc_id', 'url' => 'edit_erp_invoice.php?id=', 'area' => 'erp'),
        'kept_waybills' => array('label' => lang('PDFs kept with waybills; they stay by law'), 'table' => 'files', 'texts' => array(), 'all' => true,
            'tied' => pg_schema_has('files', 'erp_doc_type') ? $of('erp_doc_id', 'erp_waybills') : '', 'where' => "erp_doc_type = 'waybill'", 'ref' => 'erp_doc_id', 'url' => 'edit_erp_waybill.php?id=', 'area' => 'erp'),
        'kept_letters' => array('label' => lang('Reconciliation letters kept as they were sent'), 'table' => 'files', 'texts' => array(), 'all' => true,
            'tied' => pg_schema_has('files', 'erp_doc_type') && pg_schema_has('erp_reconciliation_log', 'account_id') ? $of('erp_doc_id', 'erp_reconciliation_log') : '', 'where' => "erp_doc_type = 'reconciliation'",
            'ref' => '(SELECT account_id FROM erp_reconciliation_log WHERE id = files.erp_doc_id)', 'url' => 'edit_erp_account.php?id=', 'area' => 'erp'),
        'incoming_documents' => array('label' => lang('Incoming e-invoices'), 'table' => 'erp_edoc_inbox', 'texts' => array('supplier_title'),
            'tied' => $account, 'ref' => 'id', 'url' => 'erp_inbox_document.php?id=', 'area' => 'erp'),
        'accounts' => array('label' => lang('Other current accounts with this name'), 'table' => 'erp_accounts', 'texts' => array('title', 'notes'),
            'tied' => '', 'skip' => $scope['account_ids'], 'ref' => 'id', 'url' => 'edit_erp_account.php?id=', 'area' => 'erp'),
        // A guest leaves a name and no address: nothing ties the comment to
        // the person, waiting for approval or not. One of their account is
        // erased by itself, a Fediverse one goes with its author.
        'guest_comments' => array('label' => lang('Guest comments under this name; may be somebody else with this name'), 'table' => 'comments', 'texts' => array('name'), 'exact' => true,
            'tied' => '', 'where' => 'created_user_id = 0' . (pg_schema_has('comments', 'remote_actor') ? " AND remote_actor = ''" : ''),
            'ref' => 'id', 'url' => 'edit_comment.php?id=', 'area' => 'manager'),
        // An import leaves a comment's address out, so nobody can be told by
        // it; with no name on file the list above has nothing to look for.
        'imported_comments' => array('label' => lang('Comments brought in by an import came without an e-mail address: look for one of this person yourself'), 'table' => 'comments', 'texts' => array(), 'all' => true,
            'tied' => (!$scope['names'] && pg_schema_has('import_items')) ? "id IN (SELECT item_id FROM import_items WHERE kind = 'comment')" : '', 'where' => 'created_user_id = 0',
            'url' => 'view_comments.php', 'area' => 'manager'),
        // The person's own bookings lose their note, and their contact goes.
        'booking_notes' => array('label' => lang('Notes of other people\'s bookings'), 'table' => 'bookings', 'texts' => array('notes'),
            'tied' => '', 'skip' => $own_bookings, 'ref' => 'id', 'url' => 'edit_booking.php?id=', 'area' => 'manager'),
        'contact_notes' => array('label' => lang('Notes of other contacts'), 'table' => 'contacts', 'texts' => array('description'),
            'tied' => '', 'skip' => $scope['contact_ids'] ?? array(), 'ref' => 'id', 'url' => 'edit_contact.php?id=', 'area' => 'manager'),
        // A row stays whole where a second record lists it.
        'shared_rows' => array('label' => lang('Rows of the person\'s records that another record keeps'), 'table' => 'forms', 'texts' => array(), 'all' => true,
            'tied' => _pg_privacy_export_in('id', $scope['shared_row_ids'] ?? array()), 'ref' => 'id', 'url' => 'edit_submitted_form.php?id=', 'area' => 'manager'),
        'contracts' => array('label' => lang('Contracts accepted with an order'), 'table' => 'order_documents', 'texts' => array(), 'all' => true,
            'tied' => _pg_privacy_export_in('order_id', $scope['order_ids']), 'ref' => 'order_id', 'url' => 'view_order.php?id=', 'area' => 'commerce'),
        'products' => array('label' => lang('Custom fields, notes and texts of products'), 'table' => 'products',
            'texts' => array('custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'notes', 'name', 'short_description', 'title', 'full_description', 'details'),
            'tied' => '', 'ref' => 'id', 'url' => 'edit_product.php?id=', 'area' => 'commerce'),
        'imports' => array('label' => lang('Reports of imports'), 'table' => 'imports', 'texts' => array('report'), 'read_all' => true,
            'tied' => '', 'skip' => $scope['import_report_ids'], 'ref' => 'id', 'url' => 'import.php?id=', 'area' => 'manager'),
        // An upload in use holds every person of its file until it goes.
        'import_files_running' => array('label' => lang('Uploaded files of imports still running'), 'table' => 'imports', 'texts' => array(), 'all' => true,
            'tied' => _pg_privacy_export_in('id', $scope['import_running_ids'] ?? array()), 'goes' => array('started_at', PG_PRIVACY_IMPORT_FILE_KEEP, time()),
            'said' => lang(array('string' => 'The file of an import is deleted 30 days after the import ends: on {var:1} if it ends today.', 'vars' => array(pg_privacy_names_left_day(time() + PG_PRIVACY_IMPORT_FILE_KEEP)))), 'by' => $left_out, 'ref' => 'id', 'url' => 'import.php?id=', 'area' => 'manager'),
        'import_files_waiting' => array('label' => lang('Uploaded files of imports not started yet'), 'table' => 'imports', 'texts' => array(), 'all' => true,
            'tied' => _pg_privacy_export_in('id', $scope['import_waiting_ids'] ?? array()), 'goes' => array('created_at', PG_PRIVACY_IMPORT_WAIT_KEEP), 'by' => $left_out, 'ref' => 'id', 'url' => 'import.php?id=', 'area' => 'manager'),
        'audit_lines' => array('label' => lang('Audit trail'), 'table' => 'audit_log', 'texts' => array('label', 'before_json', 'after_json'),
            'tied' => '', 'skip' => array_merge($scope['audit_ids'], $scope['product_audit_ids']), 'url' => 'view_audit_log.php', 'area' => 'manager'),
        'erp_audit_lines' => array('label' => lang('ERP audit trail'), 'table' => 'erp_audit_log', 'texts' => array('label', 'description', 'detail'),
            'tied' => '', 'skip' => $scope['erp_audit_ids'], 'url' => 'erp_audit.php', 'area' => 'erp'),
        'site_log' => array('label' => lang('Site log'), 'table' => 'log', 'id' => 'log_id', 'texts' => array('log_description'),
            'also' => array('emails' => $scope['plain_emails'], 'usernames' => $scope['usernames'], 'column' => 'log_user', 'cleaned' => $scope['copied']['site_log'] ?? array()),
            'goes' => array('log_timestamp', PG_PRIVACY_SITE_LOG_KEEP),
            'tied' => '', 'skip' => $scope['site_log_ids'], 'url' => 'view_log.php', 'area' => 'manager'),
    ) + pg_privacy_ws_names_left_kinds($scope);
}

/**
 * A day as the list says it.
 *
 * @param int $timestamp
 * @return string
 */
function pg_privacy_names_left_day($timestamp)
{
    return get_absolute_time(array('timestamp' => $timestamp, 'format' => 'plain_text', 'type' => 'date'));
}

/**
 * The condition of the accountant packs a person's accounts are in. Pure.
 *
 * @param string $account  the condition on account_id, '' for no account
 * @return string
 */
function pg_privacy_names_left_packs($account)
{
    if ($account === '') {
        return '';
    }

    $in_period = " BETWEEN erp_accountant_packages.period_from AND erp_accountant_packages.period_to)";

    return "(EXISTS (SELECT 1 FROM erp_invoices WHERE " . $account . " AND status <> 'draft' AND issue_date" . $in_period
        . " OR EXISTS (SELECT 1 FROM erp_cash_transactions WHERE " . $account . " AND doc_date" . $in_period
        . " OR COALESCE((SELECT SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END) FROM erp_account_transactions
            WHERE " . $account . " AND doc_date <= erp_accountant_packages.period_to), 0) <> 0)";
}

/**
 * How the addresses and user names of a kind are looked for: the condition
 * that brings the rows and whether one of them stands in a row. Pure.
 *
 * @param array    $also   see pg_privacy_names_left_kinds()
 * @param string[] $texts  the kind's text columns
 * @return array  where: SQL, '' for nothing to look for; stands: a callable
 *                that takes a row
 */
function pg_privacy_names_left_also(array $also, array $texts)
{
    $users = array_values(array_filter($also['usernames'], function ($name) {
        return mb_strlen($name, 'UTF-8') >= 3;
    }));
    $patterns = array_filter(array(
        pg_privacy_addresses_pattern($also['emails']),
        $users ? '/(?<![\p{L}\p{N}._%+@-])(?:' . implode('|', array_map(function ($name) {
            return preg_quote($name, '/');
        }, $users)) . ')(?![\p{L}\p{N}@-]|\.[\p{L}\p{N}])/u' : '',
    ), 'strlen');
    $where = array();

    if (!empty($also['numbers'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');

        // In parts: PHP refuses one pattern of some 17 numbers and the database
        // one of 268, and a buyer of gifts has a number for each recipient.
        foreach (array_chunk($also['numbers'], 10) as $numbers) {
            $patterns = array_merge($patterns, array_filter(array(pg_privacy_number_text_pattern($numbers)['pattern']), 'strlen'));
        }

        foreach (array_chunk($also['numbers'], 100) as $numbers) {
            $sql = pg_privacy_number_text_pattern($numbers)['sql'];

            foreach (($sql !== '') ? $texts : array() as $column) {
                $where[] = $column . " REGEXP '" . e($sql) . "'";
            }
        }
    }

    foreach (array_merge($also['emails'], $users) as $value) {
        foreach ($texts as $column) {
            $where[] = $column . " LIKE '%" . e($value) . "%'";
        }
    }

    foreach ($also['usernames'] as $name) {
        $where[] = $also['column'] . " = '" . e($name) . "'";
    }

    return array('where' => _pg_privacy_export_any($where), 'stands' => function ($row) use ($also, $texts, $patterns) {
        if (in_array((string) $row[$also['column']], $also['usernames'], true)) {
            return true;
        }

        foreach ($patterns as $pattern) {
            if (pg_privacy_name_stands(array_intersect_key($row, array_flip($texts)), $pattern)) {
                return true;
            }
        }

        return false;
    });
}

/**
 * The records an erasure leaves where the name may still stand. Read before
 * the erasure writes: afterwards nothing knows the name any more.
 *
 * @param array $scope  see pg_privacy_copied_scope()
 * @return array  kind => rows, more (there are more than were read), ids
 *                (what the kind's screen opens; none for a list), goes (the
 *                time the last of them is gone by itself, where they go)
 */
function pg_privacy_names_left(array $scope)
{
    $names = $scope['names'];
    $whole = pg_privacy_names_pattern($names);
    $words = implode('|', array_map('pg_privacy_name_word_pattern', pg_privacy_name_long_words($names)));
    $one = ($words !== '') ? '/(?<![\p{L}\p{N}])(?:' . $words . ')(?![\p{L}\p{N}])/iu' : '';
    $left = array();

    foreach (pg_privacy_names_left_kinds($scope) as $kind => $spec) {
        $key = $spec['id'] ?? 'id';
        $all = !empty($spec['all']);
        $texts = array_values(array_filter($spec['texts'], function ($column) use ($spec) {
            return pg_schema_has($spec['table'], $column);
        }));

        if (!pg_schema_has($spec['table'], $key) || (!$all && !$texts)) {
            continue;
        }

        $exact = !empty($spec['exact']);
        $some = function ($any_word) use ($texts, $names, $spec, $exact) {
            return !empty($spec['read_all']) ? ($names ? '1 = 1' : '') : _pg_privacy_export_any(array_map(function ($column) use ($names, $any_word, $exact) {
                return pg_privacy_names_like($column, $names, $any_word, $exact);
            }, $texts));
        };
        $tied = ($spec['tied'] !== '') ? ($all ? $spec['tied'] : (($some(true) !== '') ? '(' . $spec['tied'] . ' AND ' . $some(true) . ')' : '')) : '';
        $also = isset($spec['also']) ? pg_privacy_names_left_also($spec['also'], $texts) : array('where' => '');
        $where = _pg_privacy_export_any(array($tied, ($all || (($whole === '') && !$exact)) ? '' : $some(false), $also['where']));

        if ($where === '') {
            continue;
        }

        $where .= isset($spec['where']) ? ' AND ' . $spec['where'] : '';
        $skip = array_flip($spec['skip'] ?? array());
        $columns = $key . ' AS row_key, ' . ($spec['ref'] ?? '0') . ' AS ref, ' . (($spec['tied'] !== '') ? 'CASE WHEN ' . $spec['tied'] . ' THEN 1 ELSE 0 END' : '0') . ' AS tied'
            . implode('', array_map(function ($column) {
                return ', ' . $column;
            }, array_merge($texts, isset($spec['also']) ? array($spec['also']['column']) : array(), isset($spec['goes']) ? array($spec['goes'][0]) : array())));
        $piece = $spec['piece'] ?? PG_PRIVACY_COPIED_PIECE;
        $newest = 0;
        $found = array('rows' => 0, 'more' => false, 'ids' => array());
        $read = 0;
        $last = 0;

        do {
            $rows = db_items("SELECT " . $columns . " FROM " . $spec['table'] . " WHERE " . $where . " AND " . $key . " > " . $last . " ORDER BY " . $key . " LIMIT " . $piece);

            foreach ($rows as $row) {
                $last = (int) $row['row_key'];
                $pattern = ((int) $row['tied'] === 1) ? $one : ($exact ? pg_privacy_names_pattern($names, true) : $whole);

                if ((!isset($skip[$last]) && ($all || pg_privacy_name_stands(array_intersect_key($row, array_flip($texts)), $pattern, $exact)))
                    || (($also['where'] !== '') && $also['stands'](array_merge($row, $spec['also']['cleaned'][$last] ?? array())))) {
                    $newest = isset($spec['goes']) ? max($newest, (int) $row[$spec['goes'][0]], $spec['goes'][2] ?? 0) : 0;
                    $found['rows']++;
                    $found['ids'][(int) $row['ref']] = (int) $row['ref'];
                }
            }

            $read += count($rows);
        } while ((count($rows) === $piece) && ($read < PG_PRIVACY_NAMES_LEFT_ROWS));

        $found['more'] = (count($rows) === $piece);

        if (isset($spec['goes'])) {
            $found['goes'] = ($found['more'] ? time() : $newest) + $spec['goes'][1];
        }

        if ($found['rows'] > 0) {
            $found['ids'] = array_values(array_filter($found['ids']));
            $found['rows'] = empty($spec['people']) ? $found['rows'] : count($found['ids']);
            $left[$kind] = $found;
        }
    }

    return $left;
}

/**
 * Whether a name stands in one of the texts; JSON is read by its values. Pure.
 *
 * @param array  $texts
 * @param string $pattern  '' finds nothing
 * @param bool   $exact    the text is the name and nothing else
 * @return bool
 */
function pg_privacy_name_stands(array $texts, $pattern, $exact = false)
{
    foreach (($pattern === '') ? array() : $texts as $text) {
        $values = array((string) $text);

        if (in_array(substr((string) $text, 0, 1), array('{', '['), true) && is_array($json = json_decode((string) $text, true))) {
            $values = $json;
        }

        $stands = false;
        array_walk_recursive($values, function ($value) use ($pattern, $exact, &$stands) {
            $stands = $stands || (is_string($value) && (preg_match($pattern, $value) === 1) && (!$exact || (preg_replace('/[\s\p{Z}]+/u', '', preg_replace($pattern, '', $value, 1)) === '')));
        });

        if ($stands) {
            return true;
        }
    }

    return false;
}

/**
 * The list for the erasure's line in the audit trail: the kinds, how many
 * and which records. Numbers only, never the name; of people's own memory
 * only how many people. Pure.
 *
 * @param array $left  pg_privacy_names_left()
 * @return array
 */
function pg_privacy_names_left_entry(array $left)
{
    if (isset($left['ws_own_memory'])) {
        $left['ws_own_memory']['ids'] = array();
    }

    return array_map(function ($found) {
        return array('rows' => (int) $found['rows']) + (isset($found['goes']) ? array('goes' => date('Y-m-d', $found['goes'])) : array()) + ($found['ids'] ? array('ids' => implode(',', array_slice($found['ids'], 0, PG_PRIVACY_NAMES_LEFT_LINKS))) : array());
    }, $left);
}

/**
 * Whether a screen of this area opens for whoever runs the erasure: a
 * manager or above, so only a module that is switched off stays shut.
 *
 * @param string $area  manager | commerce | erp
 * @param int    $role
 * @return bool
 */
function pg_privacy_names_left_opens($area, $role)
{
    return ((int) $role < 3) && (($area !== 'erp') || (defined('ERP_ENABLED') && ERP_ENABLED));
}

/**
 * The list as markup: each kind, how many, and a link to each record.
 *
 * @param array    $left   pg_privacy_names_left()
 * @param array    $scope  names and ids it was read with
 * @param int      $role   of whoever runs the erasure
 * @param string[] $notes  sentences said below (pg_privacy_erase_left_notes())
 * @param bool     $done   the erasure has run
 * @return string '' for none
 */
function pg_privacy_names_left_html(array $left, array $scope, $role, array $notes, $done)
{
    $rows = '';

    foreach (array_intersect_key(pg_privacy_names_left_kinds($scope), $left) as $kind => $spec) {
        $found = $left[$kind];
        $links = array();

        if (!pg_privacy_names_left_opens($spec['area'], $role)) {
            $links[] = h(lang('You cannot open these records.'));
        } elseif (!empty($spec['people'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
            $links[] = h(implode(', ', pg_privacy_own_memory_people($found['ids'])) . '.');
        } elseif (!isset($spec['ref'])) {
            $links[] = '<a href="' . h($spec['url']) . '">' . h(lang('Open the list')) . '</a>';
        } else {
            foreach (array_slice($found['ids'], 0, PG_PRIVACY_NAMES_LEFT_LINKS) as $id) {
                $links[] = '<a href="' . h($spec['url'] . $id) . '">#' . (int) $id . '</a>';
            }

            if (count($found['ids']) > PG_PRIVACY_NAMES_LEFT_LINKS) {
                $links[] = h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number(count($found['ids']) - PG_PRIVACY_NAMES_LEFT_LINKS, 0)))));
            }
        }

        if (isset($spec['by'])) {
            $links[] = h($spec['by']);
        }

        if (isset($found['goes'])) {
            $links[] = h($spec['said'] ?? lang(array('string' => 'All of them are gone by themselves by {var:1}.', 'vars' => array(pg_privacy_names_left_day($found['goes'])))));
        }

        $rows .= '
                        <tr>
                            <td>' . h($spec['label']) . '<div class="pg-text-meta d-flex flex-wrap gap-3">' . implode(' ', $links) . '</div></td>
                            <td class="text-end">' . pg_format_number((int) $found['rows'], 0) . ($found['more'] ? '+' : '') . '</td>
                        </tr>';
    }

    $said = array();

    if ($rows !== '') {
        $said[] = $done
            ? lang('The erasure is not finished until you have looked at these records: the name is still in them, or may be. Another person of the same name may be meant.')
            : lang('These records are not changed by the erasure. Look at them yourself afterwards; another person of the same name may be meant.');
    }

    if (!$done && ($rows . implode('', $notes) !== '') && pg_schema_has('ws_channel_memory', 'user_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
        $said[] = pg_privacy_own_memory_ahead_line();
    }

    if ($scope['names'] && (pg_privacy_names_pattern($scope['names']) === '')) {
        $said[] = lang('The name is a single word, so it was looked for only in the person\'s own records and as the name of guest comments.');
    }

    if (!empty($scope['ws_conversations'])) {
        $said[] = pg_privacy_ws_conversations_line();
    }

    $said = array_merge($said, $notes);

    // Before it runs also what cannot be shown any more afterwards.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_vat_ids.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_open_books.php');
    $unshown = $done ? '' : pg_privacy_vat_unshown_html($scope) . pg_privacy_open_books_html($scope);

    if (!$said) {
        return $unshown;
    }

    return $unshown . ($rows === '' ? '' : '
                <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Section')) . '</th>
                                <th class="text-end">' . h(lang('Records')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>') . '
                <div class="card-body pg-text-meta">' . implode('<br>', array_map('h', $said)) . '</div>';
}

/**
 * The same as a card of the erasure screen.
 *
 * @param array $result  see pg_privacy_erase()
 * @param int   $role
 * @param bool  $done
 * @return string '' for none
 */
function pg_privacy_names_left_card(array $result, $role, $done)
{
    $html = pg_privacy_names_left_html($result['names_left'], $result['scope'], $role, pg_privacy_erase_left_notes($result['tables'], $result['erp_audit_left']), $done);

    return ($html === '') ? '' : '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Where the name may still stand')) . '</span>
                </div>
                <div class="card-body p-0">' . $html . '
                </div>
            </div>';
}
