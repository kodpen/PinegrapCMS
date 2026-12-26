---
name: curl-run-wrapper
description: pg_curl_run() for fixed vendor hosts: what it sets, its answer, the opt-in address rule and allow_http, where its callers are listed.
---

## What does pg_curl_run() do?
- `pg_curl_run($method, $url, $options)` (`includes/fn/update.php`, beside `pg_curl_tls()`) makes one request to a fixed vendor host: `pinegrap_user_agent()`, timeouts (default 10 s, connect at most 10 s), https only, no redirect unless `follow` asks (then https only), `PROXY_ADDRESS` when set, and `pg_curl_tls()` applied last, so no option can undo `CURL_CA_BUNDLE` or `ALLOW_INSECURE_UPDATE_TLS`. Freed with `unset()`, not `curl_close()`.
- Options: `body`, `headers`, `timeout`, `connect_timeout`, `stall`, `follow`, `max_size`, `encoding`, `forbid_reuse`, `user_agent`, `userpwd` (basic auth), `http_version`, `response_headers`, `check_address`, `allow_http`, `cap`, `sink`, `accept`.
- They are built by the pure `pg_curl_run_options()` by constant name (`tests/curl_run_test.php`). A POST without `body` goes out bare (`CURLOPT_CUSTOMREQUEST`, no Content-Length): `CURLOPT_POST` alone sent an empty chunked body (#1921).

## What does it answer?
- Like `api_http_request()`: `ok` (2xx), `status`, `body`, `errno`, `error`, plus `content_type` (the answer's Content-Type as sent, '' without one; the Kodpen API client tells a problem object by it, #3255), `connect` (a proxy's answer to the tunnel) and `request_size` (request header bytes written), which tell SMS whether a failed send can have reached the provider. `errno` is not 0 when cURL failed; the caller appends `pg_curl_tls_hint($errno)` to its own message. Without cURL it answers `ok` false with an error and errno 0.
- `redirect` is the full address a 3xx answer sends to when it was not followed: `import-media.md` asks it as a new address, so it is checked like the first.
- With `response_headers` (`CURLOPT_HEADER`) it also answers `headers`, the raw header block, and `body` is only the body: the raw answer is cut at `CURLINFO_HEADER_SIZE` by the pure `pg_curl_run_split()`.

## What are cap and sink for?
- `cap` (bytes) and `sink` (an open file) read the body through a write callback, `pg_curl_run_take()` (#3255): a piece that would take the body past `cap` ends the transfer, whatever Content-Length says (`max_size` is libcurl's own limit, which trusts it); with `sink` the body goes to the file, not `body`.
- The answer adds `received`, `capped` and `write_failed` (a full disk); either stop is cURL error 23 with `ok` false. The caller opens the sink, closes and deletes it. A sink that is not an open file calls nothing.
- `response_headers` is not read with either: `CURLOPT_HEADER` would put the header block into the callback.
- `accept` (with either): `function ($status, $headers)` asked once before the first body byte; false takes nothing (`declined`, error 23). The answer adds `headers` (the last block) and `answer_status`, told also when the transfer was ended (`update-download-in-parts.md`).

## Why is the address rule opt-in?
- `check_address` runs `api_http_check_url()` and pins cURL to the checked address with `CURLOPT_RESOLVE`. A site behind `PROXY_ADDRESS` may not resolve the host itself, and a fixed vendor host gains nothing from the check, so the calls moved so far leave it off. An address an operator types belongs in `api_http_request()`, unless it may be on the same host or LAN (below).

## What is allow_http for?
- `allow_http` admits http for that request only (`CURLOPT_PROTOCOLS` http|https; redirects stay https only). With `check_address` off: `migration.php`'s source site, which may be on the same host or LAN, so `api_http_request()` would refuse it (#2022). With `check_address` on, the check is `api_http_check_url($url, true)`: a public service on plain http whose address is still checked and pinned (the time stamp authority, `designer/signature-timestamp-rfc3161.md`).

## Which calls use it?
- The list, what changed for each and which wait: `curl-run-callers.md`.
