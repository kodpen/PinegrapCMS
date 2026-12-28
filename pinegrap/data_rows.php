<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rows of a Data table that a site page reads, under the table's site
 * access (includes/fn/data_site.php). POST only, a JSON body of 64 KB at
 * most; a request from a page of another site is refused before the body is
 * read.
 *
 *   {"do": "start", "table": id}
 *        -> {"ok": true, "token": "…", "expires_at": unix,
 *            "may": {"view", "add", "update", "delete"}, "columns": [{id, name, type}],
 *            "person": the name the page is kept under (pg_page_person())}; it is
 *           sent back as "person" by a later start, which is refused with
 *           "person" 403 when another account is signed in by then
 *   {"do": "who"} -> {"ok": true, "person"}, for a page that starts no table as it loads
 *   {"do": "list", "table": id, "token": "…", "where"?: [{column, op, value}],
 *    "join"?: "all"|"any", "sort"?: column id, "dir"?: "asc"|"desc", "from"?: offset}
 *        -> {"ok": true, "rows": [{column id: value}], "next": offset|null}
 *   {"do": "mine", … as list}
 *        -> {"ok": true, "rows": [{"id", "revision", "cells": {column id: value}}], "next"}
 *   {"do": "add", "table": id, "token": "…", "cells": {column id: value}, "captcha"?: …,
 *    "key"?: 16-64 of A-Z a-z 0-9 _ -}
 *        -> 201 {"ok": true, "id", "revision"}; the same key from the same
 *           visitor for the same table within a token's life (two hours)
 *           writes nothing and answers the first row with "repeat": true
 *   {"do": "update", "table": id, "token": "…", "id": row id, "revision": n, "cells": {…}}
 *        -> {"ok": true, "id", "revision"}
 *   {"do": "delete", "table": id, "token": "…", "id": row id, "revision"?: n}
 *        -> {"ok": true, "id"}
 *
 * The token is bound to the table, the account and this browser (the
 * member's session, or a visitor cookie start sets) and is good for two
 * hours; another one is refused with "token" and the page asks start again.
 * Only the columns the table's rules open are read, compared or sorted by,
 * and only those it opens for writing are written; an update or a delete
 * reaches only the rows of its scope (a member's own, or every row for the
 * people named). Refusals are {"ok": false, "error": code, "message",
 * "column"?}: method 405, request 400, too_large 413, closed 403, token
 * 403, sign_in 401, not_found 404, invalid 422, captcha 422,
 * changed_meanwhile 409 (with the row's revision), limit 409, rate 429
 * with Retry-After.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

pg_error_throws(true);

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function data_rows_answer($data, $status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
    }

    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    data_rows_answer(array('ok' => false, 'error' => 'method', 'message' => lang('Method not allowed.')), 405);
}

// The token proves the request came from a page of this site; a page of
// another site is refused before anything of its body is read.
if (pg_request_cross_site($_SERVER)) {
    data_rows_answer(array('ok' => false, 'error' => 'request', 'message' => lang('Invalid request.')), 403);
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > PG_DATA_ROWS_BODY_MAX) {
    data_rows_answer(array('ok' => false, 'error' => 'too_large', 'message' => lang('The request is too large.')), 413);
}

$body = (string) file_get_contents('php://input', false, null, 0, PG_DATA_ROWS_BODY_MAX + 1);

if (strlen($body) > PG_DATA_ROWS_BODY_MAX) {
    data_rows_answer(array('ok' => false, 'error' => 'too_large', 'message' => lang('The request is too large.')), 413);
}

$request = json_decode($body, true);
$do = (is_array($request) && isset($request['do']) && is_string($request['do'])) ? $request['do'] : '';
$kind = pg_data_rows_kind($do);

if ($kind === '') {
    data_rows_answer(array('ok' => false, 'error' => 'request', 'message' => lang('Invalid request.')), 400);
}

// An add sent again under a key already seen answers the first add's row
// before the address is counted: it writes nothing and counts against no
// limit. When the store cannot be read the add goes on as any other.
try {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $repeat = pg_data_rows_add_repeat($do, $request, time());
} catch (Throwable $error) {
    $repeat = null;
}

if ($repeat !== null) {
    data_rows_answer($repeat['body'], $repeat['status']);
}

$throttled = pg_data_rows_throttled($kind);

if ($throttled) {
    header('Retry-After: ' . $throttled);
    data_rows_answer(array('ok' => false, 'error' => 'rate', 'message' => lang('Too many requests from your address. Please wait a moment and try again.')), 429);
}

try {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $answer = pg_data_rows_answer($do, $request, time());

    if (($do === 'start') && (($answer['body']['error'] ?? '') !== 'person')) {
        $answer['body']['person'] = pg_page_person(pg_data_rows_user_id());
    }

    data_rows_answer($answer['body'], $answer['status']);
} catch (Throwable $error) {
    data_rows_answer(array('ok' => false, 'error' => 'failed', 'message' => lang('Something went wrong. Please try again.')), 500);
}
