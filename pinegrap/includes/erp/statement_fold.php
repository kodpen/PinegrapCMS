<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the fold of an account's long list of movements, for every paper that
 * prints one: the statement's PDF (statement_pdf.php) and the reconciliation
 * letter (reconciliation.php). How many rows a paper has room for is its own;
 * which are left out, and what is said of them, is decided here.
 *
 * Loaded by those papers, not by the ERP's bootstrap.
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
 * The movements a paper has room for. The earliest ones are left out: those
 * before the total owed are in the opening balance, and those of the deposits
 * in a line under it, so that neither the total nor the deposits are lost. The
 * deposits take at most half of the room while the others need it. Pure but
 * for lang().
 *
 * @param array  $rows   erp_held_deposit_statement()'s, with or without headings
 * @param int    $max    how many movements are listed
 * @param string $key    the running balance's: 'running_balance', or 'running'
 *                       in the account's own currency
 * @return array  rows; folded and folded_deposits, how many were left out of
 *                each part; opening, the balance the list begins with, null
 *                when nothing was left out before the total owed
 */
function erp_statement_fold(array $rows, $max, $key = 'running_balance')
{
    $before = array();
    $headings = array();
    $deposits = array();

    foreach ($rows as $row) {
        if (!empty($row['heading'])) {
            $headings[] = $row;
        } elseif ($headings) {
            $deposits[] = $row;
        } else {
            $before[] = $row;
        }
    }

    $room = min(count($deposits), max(intdiv((int) $max, 2), (int) $max - count($before)));
    $folded = max(0, count($before) - ((int) $max - $room));
    $folded_deposits = count($deposits) - $room;

    if ($folded_deposits > 0) {
        // Takes the place of the line of the deposits held before the period.
        $headings = array($headings[0], array(
            'description' => lang('Deposits held before the movements below'),
            $key => (int) $deposits[$folded_deposits - 1][$key],
        ) + $headings[0]);
    }

    return array(
        'rows' => array_merge(array_slice($before, $folded), $headings, array_slice($deposits, $folded_deposits)),
        'folded' => $folded,
        'folded_deposits' => $folded_deposits,
        'opening' => ($folded > 0) ? (int) $before[$folded - 1][$key] : null,
    );
}

/**
 * The note under the table on the movements that were left out.
 *
 * @param array $fold  erp_statement_fold()
 * @return string  '' when every movement is listed
 */
function erp_statement_fold_sentence(array $fold)
{
    $sentences = array();

    if ($fold['folded'] > 0) {
        $sentences[] = lang(array('string' => 'The opening balance includes {var:1} earlier movement(s) in this period that are not listed.', 'vars' => $fold['folded']));
    }

    if ($fold['folded_deposits'] > 0) {
        $sentences[] = lang(array('string' => 'The line of the deposits includes {var:1} earlier movement(s) in this period that are not listed.', 'vars' => $fold['folded_deposits']));
    }

    return implode(' ', $sentences);
}
