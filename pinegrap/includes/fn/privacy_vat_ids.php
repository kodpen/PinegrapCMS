<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure and the number of the EU VAT id an order was sold
 * under (orders.vat_id). The number goes in every case; a mark that is no
 * number (PG_VAT_ID_ERASED, pg_vat_id_erased()) stands in its place, so the
 * order stays under the reverse charge with the same tax. Its copies go with
 * it: the checks of a subscription's id (subscription_events) and the notes
 * of the person's own invoices. No retention rule runs these entries.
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
 * What an erasure finds of the numbers. Read before it writes.
 *
 * @param array $scope order_ids, user_ids, account_ids, vat_check_ids (kept)
 * @return array the scope with vat_numbers, vat_check_ids, vat_note_ids and
 *               vat_unshown (order id => its number as a person reads it)
 */
function pg_privacy_vat_scope(array $scope)
{
    $scope['vat_numbers'] = array();
    // Those an earlier run of the same erasure found: their subscription may
    // name nobody by now.
    $kept = _pg_privacy_export_in('id', $scope['vat_check_ids'] ?? array());
    $scope['vat_check_ids'] = array();
    $scope['vat_note_ids'] = array();
    $scope['vat_unshown'] = array();
    $orders = _pg_privacy_export_in('id', $scope['order_ids']);

    if (($orders !== '') && pg_schema_has('orders', 'vat_id')) {
        foreach ((array) db_items("SELECT id, order_number, tax_exempt, vat_id FROM orders WHERE " . $orders . " AND (vat_id <> '')") as $row) {
            if (pg_vat_id_erased($row['vat_id'])) {
                continue;
            }

            $scope['vat_numbers'][] = (string) $row['vat_id'];

            if (!empty($row['tax_exempt'])) {
                $scope['vat_unshown'][(int) $row['id']] = ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : '#' . (int) $row['id'];
            }
        }
    }

    foreach (pg_privacy_vat_kept_orders(array_keys($scope['vat_unshown'])) as $id) {
        unset($scope['vat_unshown'][$id]);
    }

    $mine = _pg_privacy_export_any(array(_pg_privacy_export_in('user_id', $scope['user_ids']), _pg_privacy_export_in('order_id', $scope['order_ids'])));

    $checks = _pg_privacy_export_any(array(($mine !== '') ? "subscription_id IN (SELECT id FROM subscriptions WHERE " . $mine . ")" : '', $kept));

    if (($checks !== '') && pg_schema_has('subscription_events', 'detail') && pg_schema_has('subscriptions', 'order_id')) {
        foreach ((array) db_items("SELECT id, detail FROM subscription_events WHERE (kind = 'vat_check') AND " . $checks) as $row) {
            $check = pg_subscription_vat_parts($row['detail']);

            if (($check !== null) && !pg_vat_id_erased($check['id'])) {
                $scope['vat_check_ids'][] = (int) $row['id'];
                $scope['vat_numbers'][] = $check['id'];
            }
        }
    }

    $scope['vat_numbers'] = array_values(array_unique($scope['vat_numbers']));
    $pattern = pg_privacy_vat_pattern($scope['vat_numbers']);
    $accounts = _pg_privacy_export_in('account_id', $scope['account_ids']);

    if (($pattern !== '') && ($accounts !== '') && pg_schema_has('erp_invoices', 'notes')) {
        $last = 0;

        do {
            $rows = (array) db_items("SELECT id, notes FROM erp_invoices WHERE " . $accounts . " AND (notes <> '') AND id > " . $last . " ORDER BY id LIMIT 200");

            foreach ($rows as $row) {
                $last = (int) $row['id'];

                if (preg_match($pattern, (string) $row['notes']) === 1) {
                    $scope['vat_note_ids'][] = $last;
                }
            }
        } while (count($rows) === 200);
    }

    return $scope;
}

/**
 * Those of the orders whose invoice, their own or a shared one, has a kept
 * document.
 *
 * @param int[] $order_ids
 * @return int[]
 */
function pg_privacy_vat_kept_orders(array $order_ids)
{
    if (!$order_ids || !pg_schema_has('files', 'erp_doc_type') || !pg_schema_has('erp_invoices', 'order_id')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $invoices = (array) db_items("SELECT id, order_id FROM erp_invoices WHERE " . erp_invoice_of_orders_sql($order_ids, 'erp_invoices') . "
        AND EXISTS (SELECT 1 FROM files WHERE files.erp_doc_type IN ('invoice', 'edoc') AND files.erp_doc_id = erp_invoices.id)");
    $kept = array_merge(array(), ...array_values(erp_invoices_orders($invoices)));

    return array_values(array_intersect(array_unique(array_map('intval', $order_ids)), $kept));
}

/**
 * The pattern of the numbers in a note: with or without the country's
 * letters, with a space, a point or a hyphen between its characters, and
 * never a part of a longer one. Pure.
 *
 * @param string[] $numbers with their letters, as orders.vat_id holds them
 * @return string '' for none
 */
function pg_privacy_vat_pattern(array $numbers)
{
    $any = array();

    foreach ($numbers as $number) {
        if (preg_match('/^([A-Z]{2})([A-Z0-9+*]{2,18})$/D', strtoupper(trim((string) $number)), $match) === 1) {
            $body = implode('[ .\-]?', array_map(function ($letter) {
                return preg_quote($letter, '/');
            }, str_split($match[2])));
            $any[] = '(?:' . $match[1] . '[ .\-]?)?' . $body;
        }
    }

    return $any ? '/(?<![\p{L}\p{N}])(?:' . implode('|', $any) . ')(?![\p{L}\p{N}])/iu' : '';
}

/**
 * The word that stands in a note where the number stood, in the language of
 * the software's own sentence the note holds; a note without it gets the
 * panel's language.
 *
 * @param string $note
 * @return string
 */
function pg_privacy_vat_note_word($note)
{
    foreach (array_keys(pg_software_languages()) as $code) {
        $sentence = pg_lang_wording('Reverse charge: VAT id {var:1} confirmed by VIES.', $code);

        if (mb_stripos((string) $note, trim((string) strstr($sentence, '{var:1}', true)), 0, 'UTF-8') !== false) {
            return pg_lang_wording('(erased)', $code);
        }
    }

    return lang('(erased)');
}

/**
 * What the erasure says before it runs: the orders sold under the reverse
 * charge that have no kept invoice document, each linked, so that the
 * invoice can be drawn first.
 *
 * @param array $scope vat_unshown
 * @return string '' for none
 */
function pg_privacy_vat_unshown_html(array $scope)
{
    $orders = (array) ($scope['vat_unshown'] ?? array());

    if (!$orders) {
        return '';
    }

    $links = array();

    foreach (array_slice($orders, 0, 100, true) as $id => $number) {
        $links[] = '<a href="view_order.php?id=' . (int) $id . '">' . h($number) . '</a>';
    }

    if (count($orders) > 100) {
        $links[] = h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number(count($orders) - 100, 0)))));
    }

    return '
                <div class="card-body">
                    <div>' . h(lang('Sold under the reverse charge, no invoice document kept: after the erasure the VAT number cannot be shown.')) . '</div>
                    <div class="pg-text-meta d-flex flex-wrap gap-3">' . implode(' ', $links) . '</div>
                </div>';
}

/**
 * The erasure's steps for subscription_vat_checks and invoice_vat_notes: a
 * check keeps its answer and times, a note everything but the number.
 */
function _pg_privacy_erase_apply_subscription_vat_checks($where, array $fields, array $scope, $name)
{
    foreach (array_chunk($scope['vat_check_ids'], 200) as $ids) {
        foreach ((array) db_items("SELECT id, detail FROM subscription_events WHERE " . _pg_privacy_export_in('id', $ids)) as $row) {
            $check = pg_subscription_vat_parts($row['detail']);

            if ($check !== null) {
                db("UPDATE subscription_events SET detail = '" . e(pg_subscription_vat_detail(array('id' => PG_VAT_ID_ERASED, 'request_id' => '') + $check)) . "' WHERE id = '" . (int) $row['id'] . "'");
            }
        }
    }
}

function _pg_privacy_erase_apply_invoice_vat_notes($where, array $fields, array $scope, $name)
{
    $pattern = pg_privacy_vat_pattern($scope['vat_numbers']);

    foreach (($pattern !== '') ? array_chunk($scope['vat_note_ids'], 200) : array() as $ids) {
        foreach ((array) db_items("SELECT id, notes FROM erp_invoices WHERE " . _pg_privacy_export_in('id', $ids)) as $row) {
            $notes = preg_replace($pattern, pg_privacy_vat_note_word($row['notes']), (string) $row['notes']);

            if (is_string($notes)) {
                db("UPDATE erp_invoices SET notes = '" . e($notes) . "' WHERE id = '" . (int) $row['id'] . "'");
            }
        }
    }
}
