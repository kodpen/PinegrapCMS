<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an applied change made beside the record it is about: an
 * order's invoice or delivery note, a quote's invoice draft, a new quote.
 * Kept with the change as it is applied (ws_change_made_keep()), read for its
 * card and for a chain's step (ws_change_made()), and shown to each reader as
 * their rights let them (ws_change_made_shown()).
 *
 * Loaded with require_once where a change with such a record is applied or
 * shown.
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
 * The document a write answered with, or null. Pure.
 *
 * @param string $type   a kind of ws_change_types()
 * @param string $action
 * @param array  $done   ws_change_write()
 * @return array|null type (invoice, waybill), id, and what else the writer said
 */
function ws_change_made_by($type, $action, $done)
{
    $made = $done['made'] ?? null;

    if (is_array($made) && ((int) ($made['id'] ?? 0) > 0)) {
        // Whatever else the writer says of it is kept: a later step may read it.
        return array('type' => (string) $made['type'], 'id' => (int) $made['id']) + $made;
    }

    // A quote turned into an invoice draft names it by its number alone.
    if (((string) $type === 'erp_quote') && ((string) $action === 'invoice') && ((int) ($done['invoice_id'] ?? 0) > 0)) {
        return array('type' => 'invoice', 'id' => (int) $done['invoice_id']);
    }

    return null;
}

/**
 * Keeps what a change made in its row, beside whatever else the snapshot
 * holds by now.
 *
 * @param int        $change_id
 * @param array|null $made      ws_change_made_by()
 */
function ws_change_made_keep($change_id, $made)
{
    if (!$made) {
        return;
    }

    $held = (string) db_value("SELECT snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $held = ($held === '') ? array() : json_decode($held, true);

    if (is_array($held)) {
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(json_encode(array('made' => $made) + $held, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), (int) $change_id));
    }
}

/**
 * The document an applied change made, or null: what was kept with it, on its
 * own or as a step of a chain, else the new quote itself. Pure.
 *
 * @param array $row ws_ai_changes
 * @return array|null type (a tag of a record), id
 */
function ws_change_made($row)
{
    if ((string) ($row['status'] ?? '') !== 'applied') {
        return null;
    }

    $held = json_decode((string) ($row['snapshot'] ?? ''), true);
    $made = is_array($held) ? ($held['made'] ?? ($held['chain']['made'] ?? null)) : null;

    if (((string) ($row['action'] ?? '') === 'create') && !$made) {
        $made = array('type' => $row['record_type'] ?? '', 'id' => $row['record_id'] ?? 0);
    }

    // A kind's name => the tag its record is named by.
    $tags = array('invoice' => 'invoice', 'erp_invoice' => 'invoice', 'waybill' => 'waybill', 'erp_quote' => 'erp_quote', 'receipt' => 'receipt');
    $tag = is_array($made) ? ($tags[(string) ($made['type'] ?? '')] ?? '') : '';

    return (($tag !== '') && ((int) ($made['id'] ?? 0) > 0)) ? array('type' => $tag, 'id' => (int) $made['id']) : null;
}

/**
 * What a card says of the document: its name and its address for a reader who
 * may open it, the kind's word alone for the others. Null for a document that
 * is gone. Pure.
 *
 * @param array $made ws_change_made()
 * @param array $refs ws_refs_resolve() of the reader
 * @return array|null text, url
 */
function ws_change_made_shown($made, $refs)
{
    $ref = $refs[$made['type'] . ':' . $made['id']] ?? null;

    if (!is_array($ref) || ((string) ($ref['label'] ?? '') === '')) {
        return null;
    }

    return array('text' => (string) $ref['label'], 'url' => !empty($ref['known']) ? (string) ($ref['url'] ?? '') : '');
}
