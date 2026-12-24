<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the records the drawer "Do not touch" of Site Settings ›
 * Assistants and agents › Assistant jobs in flows finds as the
 * administrator types: the source of its server-search combobox
 * (data-pg-source="workspace_assist_find.php").
 *
 *   GET ?q=...   pages, forms, products and files whose name holds it
 *
 * Answers {results: [{id, text}]}: the value the field posts ("type:id")
 * and "Name · Kind", at most 10, among what the administrator may read
 * (ws_ref_search()). It reads only, so it takes no form token, and it
 * answers JSON on a refusal too: the combobox says the error in its menu.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');

$answer = function ($results, $error = '', $status = 200) {
    http_response_code($status);
    echo json_encode(($error !== '') ? array('error' => $error, 'results' => $results) : array('results' => $results), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
};

// Checked before validate_user(), which would answer an HTML login page.
if (!defined('USER_LOGGED_IN') || (USER_LOGGED_IN !== true)) {
    $answer(array(), lang('Your session has expired. Reload the page and sign in again.'), 403);
}

// The drawer is an administrator's, as the card's fields are.
if ((int) USER_ROLE !== 0) {
    $answer(array(), lang('Access denied'), 403);
}

$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';

if (pg_search_text_length($q) < 2) {
    $answer(array());
}

$results = array();

foreach (ws_ref_search(ws_viewer($user), 'all', $q, 10, array('page', 'form', 'product', 'file')) as $item) {
    $kind = (string) ($item['type'] ?? '');

    if (in_array($kind, array('page', 'form', 'product', 'file'), true) && ((int) ($item['id'] ?? 0) > 0)) {
        $results[] = array('id' => $kind . ':' . (int) $item['id'], 'text' => (string) $item['label'] . ((string) ($item['meta'] ?? '') !== '' ? ' · ' . (string) $item['meta'] : ''));
    }
}

$answer($results);
