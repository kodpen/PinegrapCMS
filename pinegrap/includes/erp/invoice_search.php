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
 * A date as typed in the panel's format, as the database stores it; '' for a
 * word that is no date.
 *
 * @param string $term
 * @return string
 */
function erp_invoice_search_date($term)
{
    if (!preg_match('/^\d{1,4}[.\/-]\d{1,2}[.\/-]\d{1,4}$/D', (string) $term)) {
        return '';
    }

    $date = (string) prepare_form_data_for_input((string) $term, 'date');

    return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) ? $date : '';
}

/**
 * The condition of one word: in the invoice itself, in one of its lines, in
 * its account or in its order.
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
    $account = pg_list_search_where(array($term), array(
        'sa.title',
        'sa.tax_number',
        'sa.email',
        'sa.phone',
        pg_phone_search_column('sa.phone'),
    ));
    $order = pg_list_search_where(array($term), array('so.order_number'));

    return array(
        'sql' => '(' . $own['sql']
            . ' OR i.id IN (SELECT sl.invoice_id FROM erp_invoice_items sl WHERE ' . $line['sql'] . ')'
            . ' OR i.account_id IN (SELECT sa.id FROM erp_accounts sa WHERE ' . $account['sql'] . ')'
            . ' OR i.order_id IN (SELECT so.id FROM orders so WHERE ' . $order['sql'] . '))',
        'params' => array_merge($own['params'], $line['params'], $account['params'], $order['params']),
    );
}

/**
 * The condition of the register's search box over every invoice (alias i).
 * Every word has to be found; a word starting with ! has to be missing, as in
 * the panel's other lists (pg_list_table_search_where()). A phone number
 * typed with spaces is one word.
 *
 * @param string $search erp_invoice_search_text()
 * @param array  $labels as erp_invoice_search_term_where() takes them
 * @return array array('sql' => '' without a word, 'params')
 */
function erp_invoice_search_where($search, array $labels = array())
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

        $where = erp_invoice_search_term_where($term, $labels);
        // An empty column makes the comparison NULL; the row stays in.
        $parts[] = $missing ? ('NOT COALESCE(' . $where['sql'] . ', 0)') : $where['sql'];
        $params = array_merge($params, $where['params']);
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}
