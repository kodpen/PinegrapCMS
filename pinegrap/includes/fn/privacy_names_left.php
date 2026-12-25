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

// Rows read of one kind at most, and the records of a kind that are linked.
define('PG_PRIVACY_NAMES_LEFT_ROWS', 2000);
define('PG_PRIVACY_NAMES_LEFT_LINKS', 100);

/**
 * The kinds of records a name may still stand in.
 *
 * table, texts: where it is looked for; JSON is read by its values.
 * tied:  the condition of the person's own records. There one word of the
 *        name is enough, as a bank cuts and turns names; elsewhere the whole
 *        name counts. With 'all' every tied record is listed, unread; with
 *        'exact' the text has to be the name and nothing else.
 * skip:  the ids the erasure replaces by itself, or that are about them.
 * ref:   the id the link opens; none for a list that opens no record.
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

    return array(
        'bank_lines' => array('label' => lang('Bank statement lines'), 'table' => 'erp_bank_statement_lines', 'texts' => array('description'),
            'tied' => _pg_privacy_export_any(array($of('cash_id', 'erp_cash_transactions'), _pg_privacy_export_in('id', $scope['bank_line_ids']))), 'ref' => 'statement_id', 'url' => 'erp_bank_statement.php?id=', 'area' => 'erp'),
        'receipts' => array('label' => lang('Descriptions of receipts and payments'), 'table' => 'erp_cash_transactions', 'texts' => array('description'),
            'tied' => $account, 'skip' => $scope['bank_cash_ids'], 'where' => "doc_type IN ('collection', 'payment', 'cancel')",
            'ref' => "CASE WHEN doc_type = 'cancel' THEN doc_id ELSE id END", 'url' => 'erp_receipt.php?id=', 'area' => 'erp'),
        'account_movements' => array('label' => lang('Descriptions of account movements'), 'table' => 'erp_account_transactions', 'texts' => array('description'),
            'tied' => $account, 'where' => "doc_type NOT IN ('collection', 'payment', 'cancel')", 'ref' => 'account_id', 'url' => 'edit_erp_account.php?id=', 'area' => 'erp'),
        'expenses' => array('label' => lang('Expenses'), 'table' => 'erp_expenses', 'texts' => array('supplier', 'description', 'document_no', 'cancel_reason'),
            'tied' => '', 'ref' => 'id', 'url' => 'edit_erp_expense.php?id=', 'area' => 'erp'),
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
        'cheques' => array('label' => lang('Cheques and notes'), 'table' => 'erp_cheques', 'texts' => array('drawer', 'notes'),
            'tied' => $account, 'ref' => 'id', 'url' => 'erp_cheque.php?id=', 'area' => 'erp'),
        'edocuments' => array('label' => lang('E-documents already sent'), 'table' => 'erp_invoices', 'texts' => array(), 'all' => true,
            'tied' => $account, 'where' => "gib_number <> ''", 'ref' => 'id', 'url' => 'edit_erp_invoice.php?id=', 'area' => 'erp'),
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
        'contracts' => array('label' => lang('Contracts accepted with an order'), 'table' => 'order_documents', 'texts' => array(), 'all' => true,
            'tied' => _pg_privacy_export_in('order_id', $scope['order_ids']), 'ref' => 'order_id', 'url' => 'view_order.php?id=', 'area' => 'commerce'),
        'products' => array('label' => lang('Custom fields, notes and texts of products'), 'table' => 'products',
            'texts' => array('custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'notes', 'name', 'short_description', 'title', 'full_description', 'details'),
            'tied' => '', 'ref' => 'id', 'url' => 'edit_product.php?id=', 'area' => 'commerce'),
        'imports' => array('label' => lang('Reports of imports'), 'table' => 'imports', 'texts' => array('report'), 'read_all' => true,
            'tied' => '', 'skip' => $scope['import_report_ids'], 'ref' => 'id', 'url' => 'import.php?id=', 'area' => 'manager'),
        'audit_lines' => array('label' => lang('Audit trail'), 'table' => 'audit_log', 'texts' => array('label', 'before_json', 'after_json'),
            'tied' => '', 'skip' => array_merge($scope['audit_ids'], $scope['product_audit_ids']), 'url' => 'view_audit_log.php', 'area' => 'manager'),
        'erp_audit_lines' => array('label' => lang('ERP audit trail'), 'table' => 'erp_audit_log', 'texts' => array('label', 'description', 'detail'),
            'tied' => '', 'skip' => $scope['erp_audit_ids'], 'url' => 'erp_audit.php', 'area' => 'erp'),
        'site_log' => array('label' => lang('Site log'), 'table' => 'log', 'id' => 'log_id', 'texts' => array('log_description'),
            'tied' => '', 'skip' => $scope['site_log_ids'], 'url' => 'view_log.php', 'area' => 'manager'),
    );
}

/**
 * The records an erasure leaves where the name may still stand. Read before
 * the erasure writes: afterwards nothing knows the name any more.
 *
 * @param array $scope  see pg_privacy_copied_scope()
 * @return array  kind => rows, more (there are more than were read), ids
 *                (what the kind's screen opens; none for a list)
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
        $where = _pg_privacy_export_any(array($tied, ($all || (($whole === '') && !$exact)) ? '' : $some(false)));

        if ($where === '') {
            continue;
        }

        $where .= isset($spec['where']) ? ' AND ' . $spec['where'] : '';
        $skip = array_flip($spec['skip'] ?? array());
        $columns = $key . ' AS row_key, ' . ($spec['ref'] ?? '0') . ' AS ref, ' . (($spec['tied'] !== '') ? 'CASE WHEN ' . $spec['tied'] . ' THEN 1 ELSE 0 END' : '0') . ' AS tied'
            . ($texts ? ', ' . implode(', ', $texts) : '');
        $found = array('rows' => 0, 'more' => false, 'ids' => array());
        $read = 0;
        $last = 0;

        do {
            $rows = db_items("SELECT " . $columns . " FROM " . $spec['table'] . " WHERE " . $where . " AND " . $key . " > " . $last . " ORDER BY " . $key . " LIMIT " . PG_PRIVACY_COPIED_PIECE);

            foreach ($rows as $row) {
                $last = (int) $row['row_key'];
                $pattern = ((int) $row['tied'] === 1) ? $one : ($exact ? pg_privacy_names_pattern($names, true) : $whole);

                if (!isset($skip[$last]) && ($all || pg_privacy_name_stands(array_intersect_key($row, array_flip($texts)), $pattern, $exact))) {
                    $found['rows']++;
                    $found['ids'][(int) $row['ref']] = (int) $row['ref'];
                }
            }

            $read += count($rows);
        } while ((count($rows) === PG_PRIVACY_COPIED_PIECE) && ($read < PG_PRIVACY_NAMES_LEFT_ROWS));

        $found['more'] = (count($rows) === PG_PRIVACY_COPIED_PIECE);

        if ($found['rows'] > 0) {
            $found['ids'] = array_values(array_filter($found['ids']));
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
 * and which records. Numbers only, never the name. Pure.
 *
 * @param array $left  pg_privacy_names_left()
 * @return array
 */
function pg_privacy_names_left_entry(array $left)
{
    return array_map(function ($found) {
        return array('rows' => (int) $found['rows']) + ($found['ids'] ? array('ids' => implode(',', array_slice($found['ids'], 0, PG_PRIVACY_NAMES_LEFT_LINKS))) : array());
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

    if ($scope['names'] && (pg_privacy_names_pattern($scope['names']) === '')) {
        $said[] = lang('The name is a single word, so it was looked for only in the person\'s own records and as the name of guest comments.');
    }

    $said = array_merge($said, $notes);

    if (!$said) {
        return '';
    }

    return ($rows === '' ? '' : '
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
