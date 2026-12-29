---
name: outgoing-host-name
description: "The host name of an outgoing request: a name in letters of its own language is turned into its xn-- form once, and that form is checked and called; what a new caller does"
---

## Which form of a host name does an outgoing request use?
- One: the form `api_http_check_url()` checked, which it answers as `url`. `api_http_request()`, `api_http_request_many()` and `pg_curl_run()` with `check_address` call that one.
- A name in letters of its own language (çiçek.com.tr) is turned into its xn-- form by `api_http_ascii_host()` / `api_http_ascii_url()` (`includes/api/outbound/http.php`). It is the only conversion for outgoing requests: the link preview (`ws_link_preview_ascii_url()`) and the outside pages of a flow (`ws_assist_outside_address()`) use it too.
- A plain ASCII name goes as it is written.

## When is a name refused?
- When it has no xn-- form (not UTF-8, a label too long), when the server has no intl extension to make one, or when it holds a character no host name has. The reason is said where the person sees the call fail: "The name in this address cannot be used here as it is written. Write its xn-- form."

## What does a new caller do?
- It sends through a shared sender. One that connects by itself takes the address from `$check['url']`, never the one it was given, and does so at every redirect.
- `tests/http_host_name_test.php` counts the callers (42 files, 54 calls): a new one is added there after it was looked at.

Related: docs/memory/platform/curl-run-wrapper.md, docs/memory/platform/curl-run-callers.md
