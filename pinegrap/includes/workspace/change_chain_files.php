<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The documents a chain of changes made, as files: the link of each on the
 * chain's card, which is the document's own screen, and the tick that puts
 * them in the channel the chain was asked for in.
 *
 * Whether they are wanted there, and which were posted, stands with the
 * chain's first step (ws_change_chain_meta(), files: put, sent), so a chain
 * continued after a break knows it and no document is posted twice.
 *
 * Loaded with require_once where a chain's card is read or a chain is pressed.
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
 * The documents the applied steps of a chain made or found there, each once,
 * at the first step that names it.
 *
 * @param array[] $rows  ws_ai_changes
 * @param array   $refs  ws_refs_resolve() of the reader, over those records
 * @param array   $types ws_change_types()
 * @return array position => type (invoice, waybill, label), id, known (the
 *               reader may open it), url ('' where there is no file), word
 *               (what the file is), note (why there is none), row
 */
function ws_change_chain_papers($rows, $refs, $types)
{
    $papers = array();
    $seen = array();
    $screens = array('invoice' => 'get_erp_invoice_pdf.php', 'waybill' => 'get_erp_waybill_pdf.php', 'label' => 'shipment_label.php');

    foreach ($rows as $row) {
        $record = ws_change_chain_made($row);
        $action = (string) $row['action'];

        // A document that was cancelled is none the chain made.
        if (!$record || ($action === 'unbill')) {
            continue;
        }

        $tag = isset($types[$record['type']]) ? (string) $types[$record['type']]['tag'] : $record['type'];
        $key = $tag . ':' . $record['id'];
        $paper = array('type' => $tag, 'id' => $record['id'], 'known' => !empty($refs[$key]['known']), 'url' => '', 'word' => 'PDF', 'note' => '', 'row' => null);

        if (($tag === 'order') && ws_order_document_is($row['record_type'], $action) && (ws_order_document_road($action) === 'parasut')) {
            $papers[(int) $row['chain_position']] = array('note' => lang('The PDF is in Paraşüt.')) + $paper;
            continue;
        }

        if (!isset($screens[$tag]) || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;

        if ($paper['known']) {
            $paper = ws_change_chain_paper_read($paper);
            $paper['url'] = ($paper['note'] === '') ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $screens[$tag] . '?id=' . (int) $record['id'] : '';
        }

        $papers[(int) $row['chain_position']] = $paper;
    }

    return $papers;
}

/**
 * A document with its row, what its file is and, where it has none, why.
 *
 * @param array $paper of ws_change_chain_papers()
 * @return array
 */
function ws_change_chain_paper_read($paper)
{
    $id = (int) $paper['id'];

    if ($paper['type'] !== 'label') {
        $paper['row'] = ($paper['type'] === 'invoice')
            ? db_item("SELECT id, full_number, status, direction FROM erp_invoices WHERE id = '" . $id . "'")
            : db_item("SELECT id, full_number, status FROM erp_waybills WHERE id = '" . $id . "'");

        // A draft is no document yet. A purchase invoice has none of the
        // store's own (erp_archive_keeps_rendering()).
        if ((string) ($paper['row']['status'] ?? '') === 'draft') {
            $paper['note'] = lang('Still a draft, no PDF yet');
        } elseif (($paper['type'] === 'invoice') && ((string) ($paper['row']['direction'] ?? '') !== 'sales')) {
            $paper['note'] = lang('No PDF of its own');
        }

        return $paper;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
    $row = db_item("SELECT * FROM shipment_labels WHERE id = '" . $id . "'");
    $paper['row'] = $row;

    if (!is_array($row) || in_array((string) $row['state'], array('asked', 'failed'), true)) {
        $paper['note'] = lang('No label to print yet');

        return $paper;
    }

    // The carrier takes no parcel with it any more.
    if ((string) $row['state'] === 'cancelled') {
        $paper['note'] = lang('This label was cancelled');

        return $paper;
    }

    $path = ((int) $row['label_removed_at'] === 0) ? pg_shipment_label_path((string) $row['label_file']) : '';
    $driver = (string) $row['driver'];

    // Its file is gone and the service that made it cannot be asked again.
    if ((($path === '') || !is_file($path)) && (pg_label_driver($driver) !== null) && (!pg_label_can($driver, 'label') || !pg_label_ready($driver))) {
        $paper['note'] = lang('The label is no longer kept');
    }

    if (in_array((string) $row['label_format'], array('zpl', 'svg'), true)) {
        $paper['word'] = strtoupper((string) $row['label_format']);
    }

    return $paper;
}

/**
 * A step's document as the chain's card shows it, or null.
 *
 * @param array|null $paper of ws_change_chain_papers()
 * @return array|null url, word, note
 */
function ws_change_chain_paper_shown($paper)
{
    return !empty($paper['known']) ? array_intersect_key($paper, array('url' => 1, 'word' => 1, 'note' => 1)) : null;
}

/**
 * The tick that puts the documents in the channel, for who asked while the
 * chain is open: null where there is no channel of others, no step that
 * makes a document, or no right to open one.
 *
 * @param array      $viewer
 * @param array[]    $rows    ws_ai_changes
 * @param array|null $channel the chain's, which the person may post in
 * @return array|null label, text (who will be able to open them), chosen
 */
function ws_change_chain_files_offer($viewer, $rows, $channel)
{
    if (!$channel || ws_channel_is_assistant_talk($channel)) {
        return null;
    }

    // Which roads make a document of the site's own that the person may open.
    $roads = array_keys(array_filter(array('erp' => !empty($viewer['erp']), 'label' => !empty($viewer['ecommerce']))));
    $makes = array_filter($rows, function ($row) use ($roads) {
        return (ws_order_document_is($row['record_type'], $row['action']) || in_array($row['record_type'] . '.' . $row['action'], array('return.return_inv', 'return.label', 'erp_invoice.issue', 'erp_invoice.edocument'), true)) && ((string) $row['action'] !== 'unbill')
            && ((string) $row['status'] !== 'dismissed') && in_array(ws_order_document_road($row['action']), $roads, true);
    });

    if (!$makes) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
    $read_in = ws_change_told_channel($channel) ?: $channel;
    $text = ((string) ($read_in['kind'] ?? '') === 'public')
        ? lang('This channel is open to the whole team: everybody in it will be able to open them.')
        : lang('Every member of the channel will be able to open them.');

    return array(
        'label'  => lang('Put the PDFs in this channel'),
        'text'   => $text . (ws_change_channel_outsider($read_in) ? ' ' . lang('The guests of the channel will be able to open them too.') : ''),
        'chosen' => !empty(ws_change_chain_meta(reset($rows))['files']['put']),
    );
}

/**
 * Keeps whether the documents are wanted in the channel, before the steps of
 * the press are read.
 *
 * @param array $first the chain's first step, ws_ai_changes
 * @param bool  $put
 */
function ws_change_chain_files_keep($first, $put)
{
    $meta = ws_change_chain_meta($first);

    if (!empty($meta['files']['put']) !== (bool) $put) {
        $meta['files'] = array('put' => (bool) $put) + (array) ($meta['files'] ?? array());
        ws_change_chain_meta_keep((int) $first['id'], $meta);
    }
}

/**
 * A document's file as it goes into a channel. Only its number is in the
 * name.
 *
 * @param array $viewer
 * @param array $paper  of ws_change_chain_papers()
 * @return array error ('' for none), name, bytes
 */
function ws_change_chain_paper_file($viewer, $paper)
{
    $row = $paper['row'];
    $no = function ($error) {
        return array('error' => $error, 'name' => '', 'bytes' => '');
    };

    if (!$paper['known'] || !is_array($row)) {
        return $no(lang('You may not open this document.'));
    }

    if ($paper['note'] !== '') {
        return $no($paper['note']);
    }

    if ($paper['word'] === 'ZPL') {
        return $no(lang('The carrier gave the label as ZPL, for a label printer.'));
    }

    try {
        if ($paper['type'] === 'label') {
            $document = pg_shipment_label_document($row);
            $bytes = $document['ok'] ? $document['document'] : '';
            $bytes = ($document['ok'] && ($document['format'] === 'svg')) ? pg_shipment_label_svg_pdf($bytes) : $bytes;
            $name = 'label-' . (preg_replace('/[^A-Za-z0-9-]+/', '', (string) $row['number']) ?: (int) $row['id']);
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            $bytes = erp_archive_pdf($paper['type'], (int) $row['id'], (string) $row['status'], (int) $viewer['id']);
            $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $row['full_number']), '_') ?: $paper['type'] . '_' . (int) $row['id'];
        }
    } catch (\Throwable $exception) {
        $bytes = '';
        $name = '';
    }

    return (is_string($bytes) && ($bytes !== '')) ? array('error' => '', 'name' => $name . '.pdf', 'bytes' => $bytes) : $no(lang('The file could not be made.'));
}

/**
 * Posts the documents of a chain that is over under its answer, once each
 * and only when they were wanted there. The rights to the document and to
 * the channel are asked for again now. Called under the chain's lock.
 *
 * @param array   $viewer the person who asked
 * @param array[] $steps  ws_ai_changes
 * @return string[] a sentence for each one that was not posted
 */
function ws_change_chain_files_post($viewer, $steps)
{
    $first = reset($steps);
    $meta = ws_change_chain_meta($first);
    $channel = ((int) $first['channel_id'] > 0) ? ws_channel($first['channel_id']) : null;

    if (empty($meta['files']['put']) || !$channel || ws_channel_is_assistant_talk($channel)) {
        return array();
    }

    $types = ws_change_types();
    $tokens = array();

    foreach (array_filter(array_map('ws_change_chain_made', $steps)) as $record) {
        $tokens[] = array('type' => isset($types[$record['type']]) ? (string) $types[$record['type']]['tag'] : $record['type'], 'id' => $record['id']);
    }

    $papers = array_filter(ws_change_chain_papers($steps, ws_refs_resolve($viewer, $tokens), $types), function ($paper) {
        return $paper['type'] !== 'order';
    });

    if (!$papers) {
        return array();
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
        $shut = ((int) ($channel['archived_at'] ?? 0) > 0) || ((int) (ws_change_told_channel($channel)['archived_at'] ?? 0) > 0);

        return array(lang('The PDFs were not put in the channel.') . ' ' . ($shut ? lang('This channel is archived. It can be read but not written in.') : lang('You cannot post in that channel.')));
    }

    $sent = (array) ($meta['files']['sent'] ?? array());
    $left = array();
    $head = 0;

    foreach ($papers as $position => $paper) {
        $key = $paper['type'] . ':' . $paper['id'];

        if (in_array($key, $sent, true)) {
            continue;
        }

        $file = ws_change_chain_paper_file($viewer, $paper);

        if ($file['error'] === '') {
            // Marked first: a request that dies after the message posts no
            // second one.
            $sent[] = $key;
            $meta['files']['sent'] = $sent;
            ws_change_chain_meta_keep((int) $first['id'], $meta);
            $done = ws_message_send_file_bytes($viewer, $channel, '', $file['name'], $file['bytes'], array('parent_id' => (int) $first['message_id'], 'unattended' => true, 'file_group' => $head));
            $head = $head ?: (int) $done['message_id'];
            $file['error'] = $done['ok'] ? '' : (string) $done['error'];
        }

        if ($file['error'] !== '') {
            $left[] = lang(array('string' => 'The document of step {var:1} was not put in the channel: {var:2}', 'vars' => array($position, $file['error'])));
        }
    }

    return $left;
}
