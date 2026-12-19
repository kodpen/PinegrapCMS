---
name: api-conditional-discovery-hunt
description: Bug hunt of the Site API's conditional requests (ETag, 304, If-Match, Range, no-store, CORS) and the discovery document (2026-12-19): two fixes, what read clean, what was left
---

## What was fixed?
- `api_current_etag()` put back method, input and route only. A header the GET handler added rode on the update's answer, and the capture was switched off instead of restored. Now body keys, `api_extra_headers()` and the capture's earlier state are put back too, also when the handler throws. No core GET twin adds a header today, so no client saw it yet.
- `api_update_get_twin()` took a `'binary' => true` GET as a twin. Its handler sends the file through `api_send_file()`, which no capture stops, so the update would have answered with the file. A file download is no twin now (no such pair exists today). The OpenAPI document follows, as it reads the same function.
- Tests: `tests/api_if_match_test.php` (binary twin, restored headers and capture), through `tests/helpers/api_if_match_run.php`.

## What read clean?
- The tag: `api_etag_of_json()` of the bytes sent, after `fields=` trimming; the same record twice gives the same tag. Of the 37 core GET twins and the other GET handlers, no answer holds a per-read value except `server_time` in `GET /meta` and `GET /auth/me`, which is a clock on purpose. Cursors are deterministic. The language is the site's (`api_text_language()`), not Accept-Language.
- 304: ETag sent, no body, no Content-Length (HEAD's Content-Length only on 200). `If-None-Match` with a list, `*`, `W/` on either side; a tag without quotes matches nothing (200), as RFC 9110 wants.
- If-Match: checked after idempotency replay and dry-run offer; a 412 gives the key back (`api_idempotency_finish()` forgets any 4xx). X-HTTP-Method-Override reaches the same route. `/batch` takes no writes. No twin GET has a required query parameter. The inner read checks no scope: store updates need `store:write` while their GET needs `orders:read`; a caller without the read scope never holds a tag, so it only gets 412 (or `*`).
- Range (`includes/http_range.php`, `api_send_file()`): one range, suffix ranges, 416 with `bytes */size`, If-Range strong only, If-None-Match first. Cache-Control: `no-store` on JSON, `private, no-store` on files.
- CORS: the preflight allows If-Match, If-None-Match, If-Range, Range; ETag, Content-Range, Content-Disposition and Accept-Ranges are exposed (`api_exposed_headers()`).
- OpenAPI: If-Match and 412 only on updates with a twin; 304 on every GET; 206/416 on binary GETs.
- Discovery (`api-discovery-document.md` matches the code): version major line only; no user, key, scope or firewall detail; title and logo through `pg_json_encode_answer()` (TITLE is stored raw); `api_base` from the configured scheme and host, not the request.
- Discovery's switches: `device_signin` false when the Team devices switch leaves no usable device application; with the API off `.well-known` answers and `integration.php/discovery` answers 503 `api_disabled`. Both send `private, max-age=300` and `Access-Control-Allow-Origin: *`; through integration.php the route is outside `api_current_route()`, so `fields=` leaves it whole, and it gets ETag and 304.

## What was left?
- Architect (2026-12-19, agent channel note 39): a GET twin that answers 5xx no longer makes the update answer 412; the update answers that 5xx and its error object (`api-if-match.md`).
- `.well-known/pinegrap.json` carries no ETag; at 300 s caching it needs none.
