<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the customer's order page says of the withdrawals they stated online:
 * the day of each statement, its pieces, and whether it waits for an answer,
 * was answered or was not accepted. The Order View widget lists them
 * (order.withdrawals) and the classic order view prints the block here.
 *
 * Only the order's owner signed in reads them; the caller asks who is there.
 * They are shown also while the function is off and once nothing more can be
 * withdrawn: what was stated stands.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

/**
 * The state of a statement in the customer's words. Pure but for lang().
 *
 * @param string $status received, handled or refused
 * @return string plain text
 */
function pg_withdrawal_told_label($status)
{
    $labels = array('received' => lang('Waits for an answer'), 'handled' => lang('Answered'), 'refused' => lang('Not accepted'));

    return $labels[$status] ?? (string) $status;
}

/**
 * A moment as the order page writes it: the site's long date.
 *
 * @param int $time
 * @return string plain text, '' for none
 */
function pg_withdrawal_told_date($time)
{
    return ((int) $time > 0) ? (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')) : '';
}

/**
 * The statements of an order as its page tells them, the newest first.
 *
 * Staff's note is told of a refused statement alone, as its mail does: on a
 * handled one it is written for the shop.
 *
 * @param int $order_id
 * @return array of array(id, title, stated, status, status_label, answered,
 *               reason, lines (of array(name, quantity))), plain text
 */
function pg_withdrawals_told($order_id)
{
    $told = array();
    $statements = pg_withdrawals_of_order($order_id);

    if (!$statements) {
        return $told;
    }

    $ids = array();

    foreach ($statements as $statement) {
        $ids += $statement['lines'];
    }

    $names = pg_withdrawal_line_names(array_keys($ids), true);

    foreach ($statements as $id => $statement) {
        $status = (string) $statement['status'];
        $lines = array();

        foreach ($statement['lines'] as $line_id => $quantity) {
            $lines[] = array('name' => $names[$line_id] ?? ('#' . (int) $line_id), 'quantity' => (int) $quantity);
        }

        $answered = ($status === 'received') ? '' : pg_withdrawal_told_date($statement['handled_at']);

        $told[] = array(
            'id' => (int) $id,
            'title' => !empty($statement['whole']) ? lang('The whole order') : lang('Only some items'),
            'stated' => lang(array('string' => 'Stated on {var:1}', 'vars' => array(pg_withdrawal_told_date($statement['submitted_at'])))),
            'status' => $status,
            'status_label' => pg_withdrawal_told_label($status),
            'answered' => ($answered === '') ? '' : lang(array('string' => 'Answered on {var:1}', 'vars' => array($answered))),
            'reason' => ($status === 'refused') ? trim((string) $statement['staff_note']) : '',
            'lines' => $lines,
        );
    }

    return $told;
}

/**
 * The block "Withdrawals" of the classic order view, built as its proofs are
 * (pg_order_proofs_classic_block()). Pure but for lang().
 *
 * @param array $told pg_withdrawals_told()
 * @return string HTML, '' for an order without a statement
 */
function pg_withdrawals_told_classic_block(array $told)
{
    $html = '';

    foreach ($told as $row) {
        $lines = '';

        foreach ($row['lines'] as $line) {
            $lines .= '<li>' . h($line['name']) . ' × ' . (int) $line['quantity'] . '</li>';
        }

        $html .= '<div class="pg-ov-withdrawn"><strong>' . h($row['title']) . '</strong><br>' . h($row['stated'])
            . '<br>' . h($row['status_label'])
            . (($lines !== '') ? '<ul>' . $lines . '</ul>' : '')
            . (($row['reason'] !== '') ? '<div class="pg-ov-withdrawn-line">' . h(lang('Reason')) . ': ' . nl2br(h($row['reason'])) . '</div>' : '')
            . (($row['answered'] !== '') ? '<div class="pg-ov-withdrawn-line">' . h($row['answered']) . '</div>' : '')
            . '</div>';
    }

    return ($html === '') ? '' : '<div class="withdrawals heading" style="margin-top: 15px">' . h(lang('Withdrawals')) . '</div>'
        . '<div class="withdrawals data pg-ov-withdrawals-classic" style="margin-bottom: 15px">'
        . '<style>.pg-ov-withdrawals-classic .pg-ov-withdrawn { border: 1px solid rgba(128, 128, 128, .35); border-radius: 4px; padding: 15px; margin-bottom: 15px; overflow-wrap: anywhere; } .pg-ov-withdrawals-classic ul, .pg-ov-withdrawals-classic .pg-ov-withdrawn-line { margin: 8px 0 0; }</style>'
        . $html . '</div>';
}
