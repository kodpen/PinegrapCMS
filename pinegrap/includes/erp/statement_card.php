<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the statement on an account's card (edit_erp_account.php). An
 * account of few movements shows them all; one with more shows its latest
 * and one line with the balance carried forward, and the older ones when
 * they are asked for (assets/js/erp_account_statement.js). What is printed is
 * whole: the script reads the rest before the sheet is made. The PDF, the
 * mails and the reconciliation letter do not come through here.
 *
 * Loaded by its screen, not by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/** Movements a card opens with; an account of no more shows them all. */
const ERP_STATEMENT_CARD_ROWS = 200;

/** Each "Show older" shows this many times what was shown. */
const ERP_STATEMENT_CARD_STEP = 5;

/**
 * How many movements a card shows. Pure.
 *
 * @param mixed $asked  the address's movements=: a number, or 'all'
 * @param int   $count  how many the account has
 * @return int  0 for all of them
 */
function erp_statement_card_shown($asked, $count)
{
    $shown = (is_string($asked) && preg_match('/^[0-9]{1,9}$/', $asked)) ? max(ERP_STATEMENT_CARD_ROWS, (int) $asked) : ERP_STATEMENT_CARD_ROWS;

    return (($asked === 'all') || ((int) $count <= $shown)) ? 0 : $shown;
}

/**
 * The statement a card shows: the whole one, or its end. Every row has the
 * running balance it has in the whole statement.
 *
 * The ledger is read from the day the oldest of these movements was made on,
 * so a day is never read in part; the rows past the number are cut after
 * their balances are known.
 *
 * @param int $account_id
 * @param int $shown  erp_statement_card_shown()
 * @return array  erp_held_deposit_statement(), and carried: the balance before
 *                the first row, null when the statement is whole
 */
function erp_statement_card($account_id, $shown)
{
    $account_id = (int) $account_id;
    $from = ((int) $shown < 1) ? '' : (string) db_value("SELECT doc_date FROM erp_account_transactions
        WHERE account_id = '" . $account_id . "'
        ORDER BY doc_date DESC, id DESC LIMIT 1 OFFSET " . ((int) $shown - 1));

    // A movement without a day has no day before it to carry a balance from.
    if ($from <= '0000-00-00') {
        return erp_held_deposit_statement(erp_account_statement($account_id), $account_id) + array('carried' => null);
    }

    return erp_statement_card_cut(erp_held_deposit_statement(erp_account_statement($account_id, $from), $account_id, $from), (int) $shown);
}

/**
 * The statement of a period without its oldest rows. The deposits, which
 * stand after the total owed, all stay. Pure.
 *
 * @param array $statement  erp_held_deposit_statement() of a period
 * @param int   $shown      the movements to keep before the total owed
 * @return array  the same, with carried
 */
function erp_statement_card_cut(array $statement, $shown)
{
    $rows = array_values($statement['rows']);
    $end = count($rows);

    foreach ($rows as $index => $row) {
        if (!empty($row['heading'])) {
            $end = $index;
            break;
        }
    }

    $cut = max(0, $end - max(1, (int) $shown));

    return array(
        'carried' => (int) (($cut > 0) ? $rows[$cut - 1]['running_balance'] : $statement['opening']),
        'rows' => array_slice($rows, $cut),
    ) + $statement;
}

/**
 * The line above the rows of a statement that is not whole. It stays first
 * when the table is sorted.
 *
 * @param array $statement  erp_statement_card()
 * @return string  HTML, '' for a whole one
 */
function erp_statement_card_carried_html(array $statement)
{
    return ($statement['carried'] === null) ? '' : '
            <tr class="fw-bold" data-pg-sort-fixed="top">
                <td class="align-middle" colspan="4">' . h(lang('Balance carried forward')) . '</td>
                <td class="align-middle text-end">' . h(erp_money_out((int) $statement['carried'])) . '</td>
            </tr>';
}

/**
 * What stands over a statement that is not whole: how many movements there
 * are, and the way to the older ones. Each is a link to the card itself, so
 * it works without the script too. Not printed.
 *
 * @param int    $count  the account's movements
 * @param int    $shown  erp_statement_card_shown()
 * @param string $url    the card's address with its id
 * @return string  HTML, '' for a whole one
 */
function erp_statement_card_tools_html($count, $shown, $url)
{
    if ((int) $shown < 1) {
        return '';
    }

    $script = PG_FUNCTIONS_DIR . '/assets/js/erp_account_statement.js';
    $older = (int) $shown * ERP_STATEMENT_CARD_STEP;
    $link = function ($movements, $label) use ($url) {
        return '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url . '&movements=' . $movements) . '#erp_statement_older" data-erp-statement-more="' . h($movements) . '">' . h($label) . '</a>';
    };
    $written = pg_format_number((int) $count, 0);

    return '
                <div class="erp-paper-off d-flex flex-wrap align-items-center gap-5 px-6 pb-5" id="erp_statement_older">
                    <span class="pg-text-meta" role="status" data-failed="' . h(lang('The older movements could not be loaded. Try again.')) . '">' . h(lang(array('string' => '{var:1} movements in all; the older ones are in the balance carried forward.', 'vars' => $written))) . '</span>
                    ' . (($older < (int) $count) ? $link((string) $older, lang('Show older')) : '') . '
                    ' . $link('all', lang(array('string' => 'Show all ({var:1})', 'vars' => $written))) . '
                </div>
                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_account_statement.js?v=' . @filemtime($script) . '" defer></script>';
}
