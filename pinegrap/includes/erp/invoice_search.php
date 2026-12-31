<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the search of the invoice register.
 *
 * The register prints its newest rows only, and a row does not show the
 * document's note, its lines or the account's phone number. The search box
 * therefore asks the database over every invoice, so an old job is found by
 * the serial number in its note or by the customer's number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_date.php');

/**
 * The search box of the register as the address gives it: one value of at
 * most 200 characters, '' when there is none.
 *
 * @param mixed $value
 * @return string
 */
function erp_invoice_search_text($value)
{
    return is_string($value) ? mb_substr(trim($value), 0, 200, 'UTF-8') : '';
}

/**
 * The two days the register is read between, as the address gives them. Each
 * day is read by the reports' own reader, erp_profit_period(), one at a time:
 * it cuts a pair at two years, for reports that read every line, and a list
 * has no such limit.
 *
 * An empty day leaves its side open, two days the wrong way round are
 * swapped, and a day that does not exist is told and not used.
 *
 * @param mixed $from  ISO, or typed in the site's date format
 * @param mixed $to    the same
 * @return array ['from', 'to', 'error']; a day is Y-m-d, or '' for an open side
 */
function erp_invoice_list_period($from, $to)
{
    $period = array('from' => '', 'to' => '', 'error' => '');

    foreach (array('from' => $from, 'to' => $to) as $side => $typed) {
        if (!is_string($typed) || (trim($typed) === '')) {
            continue;
        }

        $day = pg_date_input_iso($typed);
        $read = erp_profit_period(array('range' => 'dates', 'from' => $day, 'to' => $day));

        if ($read['error'] !== '') {
            $period['error'] = $read['error'];
        } else {
            $period[$side] = $read['from'];
        }
    }

    if (($period['to'] !== '') && ($period['from'] > $period['to'])) {
        list($period['from'], $period['to']) = array($period['to'], $period['from']);
    }

    return $period;
}

/**
 * The range as SQL conditions on the issue date, both days included.
 *
 * @param array  $period  erp_invoice_list_period()
 * @param string $alias   the erp_invoices table's name in the query
 * @return array  no condition for an open side
 */
function erp_invoice_list_period_sql($period, $alias)
{
    $conditions = array();

    foreach (array('from' => '>=', 'to' => '<=') as $side => $operator) {
        if ($period[$side] !== '') {
            $conditions[] = $alias . ".issue_date " . $operator . " '" . escape($period[$side]) . "'";
        }
    }

    return $conditions;
}

/**
 * The range as a person reads it, for the line over the list.
 *
 * @param array $period  erp_invoice_list_period()
 * @return string  plain text, '' when both sides are open
 */
function erp_invoice_list_period_text($period)
{
    $from = ($period['from'] !== '') ? prepare_form_data_for_output($period['from'], 'date', false) : '';
    $to = ($period['to'] !== '') ? prepare_form_data_for_output($period['to'], 'date', false) : '';

    if (($from === '') && ($to === '')) {
        return '';
    }

    if ($to === '') {
        $days = lang(array('string' => 'from {var:1}', 'vars' => $from));
    } elseif ($from === '') {
        $days = lang(array('string' => 'until {var:1}', 'vars' => $to));
    } else {
        $days = ($from === $to) ? $from : erp_profit_period_title($period['from'], $period['to']);
    }

    return lang('Issue date') . ': ' . $days;
}

/**
 * An amount as typed ("1.860,00", "1,860.00") as the digits of the stored
 * minor units; '' for a word that is no amount.
 *
 * @param string $term
 * @return string
 */
function erp_invoice_search_amount($term)
{
    if (!preg_match('/^\d[\d.,]*$/D', (string) $term)) {
        return '';
    }

    return (string) preg_replace('/\D/', '', (string) $term);
}

/**
 * A date as typed, as the database stores it; '' for a word that is no date.
 * Read as every typed date is (pg_typed_date()).
 *
 * @param string $term
 * @return string
 */
function erp_invoice_search_date($term)
{
    return pg_typed_date($term, pg_typed_date_site_order());
}

/**
 * The accounts a word names: by the title, the tax number, the e-mail address
 * or the phone number, however that is written. Invoices and quotes ask it.
 *
 * @param string      $term
 * @param string|null $turkish as pg_list_search_where() takes it
 * @return array array('sql' => a SELECT of account ids, 'params')
 */
function erp_document_search_account_where($term, $turkish = null)
{
    $where = pg_list_search_where(array($term), array(
        'sa.title',
        'sa.tax_number',
        'sa.email',
        'sa.phone',
        pg_phone_search_column('sa.phone'),
    ), array(), $turkish);

    return array('sql' => 'SELECT sa.id FROM erp_accounts sa WHERE ' . $where['sql'], 'params' => $where['params']);
}

/**
 * The words of a document list's search box as one condition. Every word has
 * to be found; a word starting with ! has to be missing, as in the panel's
 * other lists (pg_list_table_search_where()). A phone number typed with
 * spaces is one word. Invoices and quotes ask it.
 *
 * @param string   $search     erp_invoice_search_text()
 * @param callable $term_where the condition of one word: array('sql', 'params')
 * @return array array('sql' => '' without a word, 'params')
 */
function erp_document_search_where($search, $term_where)
{
    $parts = array();
    $params = array();

    foreach (pg_list_search_terms($search, true) as $term) {
        $missing = (substr($term, 0, 1) === '!');

        if ($missing) {
            $term = str_replace('"', '', substr($term, 1));

            if (mb_strlen($term, 'UTF-8') < 2) {
                continue;
            }
        }

        $where = call_user_func($term_where, $term);
        // An empty column makes the comparison NULL; the row stays in.
        $parts[] = $missing ? ('NOT COALESCE(' . $where['sql'] . ', 0)') : $where['sql'];
        $params = array_merge($params, $where['params']);
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}

/**
 * The condition of one word: in the invoice itself, in one of its lines, in
 * its account or in one of its orders.
 *
 * @param string $term
 * @param array  $labels list of array('expr', 'labels') for
 *                       pg_list_search_where(): the words the row shows for
 *                       a stored value
 * @return array array('sql', 'params')
 */
function erp_invoice_search_term_where($term, array $labels)
{
    $own = pg_list_search_where(array($term), array(
        'i.full_number',
        'i.gib_number',
        'i.supplier_invoice_no',
        'i.account_title',
        'i.account_tax_number',
        'i.account_email',
        'i.notes',
        array('expr' => 'i.grand_total', 'term' => 'erp_invoice_search_amount'),
        array('expr' => 'i.grand_total_base', 'term' => 'erp_invoice_search_amount'),
        array('expr' => 'i.tax_total', 'term' => 'erp_invoice_search_amount'),
        array('expr' => 'i.issue_date', 'term' => 'erp_invoice_search_date'),
        array('expr' => 'i.due_date', 'term' => 'erp_invoice_search_date'),
    ), $labels);
    $line = pg_list_search_where(array($term), array('sl.description'));
    $account = erp_document_search_account_where($term);
    $order = pg_list_search_where(array($term), array('so.order_number'));

    $orders_sql = 'SELECT so.id FROM orders so WHERE ' . $order['sql'];

    return array(
        'sql' => '(' . $own['sql']
            . ' OR i.id IN (SELECT sl.invoice_id FROM erp_invoice_items sl WHERE ' . $line['sql'] . ')'
            . ' OR i.account_id IN (' . $account['sql'] . ')'
            . ' OR ' . erp_invoice_orders_in_sql('i', $orders_sql) . ')',
        'params' => array_merge($own['params'], $line['params'], $account['params'],
            ...array_fill(0, erp_invoice_orders_in_times(), $order['params'])),
    );
}

/**
 * The condition of the register's search box over every invoice (alias i),
 * its words read by erp_document_search_where().
 *
 * @param string $search erp_invoice_search_text()
 * @param array  $labels as erp_invoice_search_term_where() takes them
 * @return array array('sql' => '' without a word, 'params')
 */
function erp_invoice_search_where($search, array $labels = array())
{
    return erp_document_search_where($search, function ($term) use ($labels) {
        return erp_invoice_search_term_where($term, $labels);
    });
}
