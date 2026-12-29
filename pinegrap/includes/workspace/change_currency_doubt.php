<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the line "You wrote 400 TL; this sets ₺4.00" on the card of a
 * proposed change. ws_change_currency_slip() refuses an amount that misses
 * the person's sum by its unit, but gives up where the sentence may ask for
 * just that: one or 99 per cent, a hundred things, a sum in words it cannot
 * read. There nothing is refused: the card and the assistant's own tool say
 * both sums, so a person sees that they differ. No line where the amount is
 * one the person wrote.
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
 * The sums a person wrote that amounts miss by exactly a hundred times,
 * where the check could not tell whether they are meant.
 *
 * @param array[] $amounts    ws_change_currency_amounts()
 * @param string  $request    the person's line
 * @param array   $currencies ws_change_currencies()
 * @return string[] sentences, each once
 */
function ws_change_currency_doubts($amounts, $request, $currencies)
{
    if (!$amounts || !$currencies) {
        return array();
    }

    $named = ws_change_currency_named($request, $currencies);
    $plain = ws_change_currency_plain($named['rest']);

    if (!$plain['shares'] && !$plain['spelled'] && !$plain['hundred']) {
        return array();
    }

    $sure = array('shares' => false, 'spelled' => false, 'hundred' => false) + $plain;
    $out = array();

    foreach ($amounts as $amount) {
        $code = ($amount['said'] !== '') ? $amount['said'] : $amount['own'];

        // What the check itself finds is refused already.
        if (ws_change_currency_slip($amount, $amounts, $code, $named, $plain) !== null) {
            continue;
        }

        $slip = ws_change_currency_slip($amount, $amounts, $code, $named, $sure);

        if (($slip !== null) && ($slip['by'] !== 'converted')) {
            $out[] = lang(array('string' => 'You wrote {var:1}; this sets {var:2}.', 'vars' => array($slip['text'], ws_change_currency_text($amount['minor'], $code))));
        }
    }

    return array_values(array_unique($out));
}

/**
 * The amounts of a change as it is kept for its card: what was converted, in
 * the currency it was named in, and the rest as they are set.
 *
 * @param array $row    ws_ai_changes
 * @param array $fields its fields (name, to, named), or a bulk change's rule
 * @return array[] ws_change_currency_amounts()
 */
function ws_change_currency_kept_amounts($row, $fields)
{
    $type = (string) $row['record_type'];
    $out = array();
    $pairs = function ($named, $field) use (&$out) {
        foreach ((array) ($named['amounts'] ?? array()) as $pair) {
            $out[] = array('minor' => abs((int) $pair[0]), 'own' => pg_shop_currency_code(), 'said' => (string) $named['code'], 'converts' => true, 'field' => $field);
        }
    };

    if ((string) $row['action'] === 'bulk') {
        foreach ((array) ($fields['named'] ?? array()) as $named) {
            $pairs($named, (string) ($fields['field'] ?? ''));
        }

        return $out ?: ws_change_currency_amounts(array(array('type' => $type, 'action' => 'bulk', 'bulk' => array_diff_key((array) $fields, array('named' => 1, 'currency' => 1)))));
    }

    $sets = array();

    foreach ((array) $fields as $item) {
        if (!empty($item['named'])) {
            $pairs($item['named'], (string) $item['name']);
        } elseif (isset($item['name'], $item['to'])) {
            $sets[(string) $item['name']] = $item['to'];
        }
    }

    return $sets ? array_merge($out, ws_change_currency_amounts(array(array('type' => $type, 'action' => (string) $row['action'], 'id' => (int) $row['record_id'], 'fields' => $sets)))) : $out;
}

/**
 * The words a request was asked with, as ws_change_currency_held() reads
 * them: a job's instruction and the answer it goes on from, or the message,
 * note or task line. Each request is read once.
 *
 * @param int $request_id
 * @return string
 */
function ws_change_currency_request_words($request_id)
{
    static $read = array();

    $request_id = (int) $request_id;

    if (($request_id > 0) && !isset($read[$request_id])) {
        $request = db_item("SELECT assist_job_id, message_id, note_text FROM ws_ai_requests WHERE id = '" . $request_id . "'");
        $request = is_array($request) ? $request : array();
        $words = (string) ($request['note_text'] ?? '');

        if ((int) ($request['assist_job_id'] ?? 0) > 0) {
            $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $request['assist_job_id'] . "'"), true);
            $words = (string) ($config['instruction'] ?? '') . (((int) ($request['message_id'] ?? 0) > 0) ? "\n" . $words : '');
        } elseif ((int) ($request['message_id'] ?? 0) > 0) {
            $message = ws_message((int) $request['message_id']);
            $words = is_array($message) ? (string) $message['body'] : $words;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');
        $read[$request_id] = ws_talk_person_words($words);
    }

    return $read[$request_id] ?? '';
}

/**
 * The line of a change's card, '' for none. Its reader sees the card's
 * values; the caller asks that.
 *
 * @param array $row    ws_ai_changes
 * @param array $fields ws_change_currency_kept_amounts()
 * @return string
 */
function ws_change_currency_doubt_line($row, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');

    if (((int) ($row['request_id'] ?? 0) <= 0) || !ws_change_currency_kind((string) $row['record_type']) || !ws_change_currencies()) {
        return '';
    }

    $amounts = ws_change_currency_kept_amounts($row, $fields);

    return $amounts ? implode(' ', ws_change_currency_doubts($amounts, ws_change_currency_request_words($row['request_id']), ws_change_currencies())) : '';
}

/**
 * The same for a draft, whose amounts are at hand as it is made: notes for
 * its card.
 *
 * @param array   $row     ws_ai_requests
 * @param string  $request the person's line, as the request keeps it
 * @param array[] $amounts
 * @return string[]
 */
function ws_change_currency_draft_doubts($row, $request, $amounts)
{
    if (!$amounts || !ws_change_currencies()) {
        return array();
    }

    if (((int) ($row['assist_job_id'] ?? 0) > 0) && ((int) ($row['message_id'] ?? 0) > 0)) {
        $request .= "\n" . ($row['note_text'] ?? '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');

    return ws_change_currency_doubts($amounts, ws_talk_person_words($request), ws_change_currencies());
}
