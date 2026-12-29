---
name: panel-js-errors
description: Panel JavaScript errors: backend.src.js listeners, js_error_report.php (refusals, ten a session), folded signatures in data/temp/js_errors.json, the Site Log card, the problem report section
module: js_errors
---

## What records a panel script error?
- `assets/js/backend.src.js`, at its top: listeners for `error` and `unhandledrejection` post `{token, kind, message, file, line, column, stack, screen}` to `js_error_report.php` with `fetch` (`keepalive`). Only where `software_backend_user` is true.
- A body that would pass 4,000 bytes (three-byte letters, repeated in Chrome's stack) keeps the stack's frame lines only, then no stack, then 120 characters of the message: the collector's 413 would lose it.
- Not sent: "Script error." with no file (a script of another origin), a browser extension's script, the same message, file and line twice on one page, more than ten a browser session (`sessionStorage` key `pg_js_error_sends`), the browser's resize notice (`panel-js-errors-resize-notice.md`).

## What does the collector refuse?
- GET (405); an empty body (400); a body over 4 KB (413, nothing past 4,097 bytes is read).
- A cross-site request (`pg_request_cross_site()`, 403); no session or an account without panel work (`waf_user_is_staff()`, 401); a token that is not the session's (403); the eleventh report of a session (`$_SESSION['software']['js_error_sends']`, 429). Every refusal is a bare status; the listener never reads it.
- Unlike `csp_report.php` it loads `init.php`: it needs the session. Staff are exempt from the firewall's sensitive allowance, so ten posts never cost an operator a 429 elsewhere.

## What is kept, and what never is?
- `pg_js_error_record()` (`includes/fn/js_errors.php`): kind, folded message, script, function of the first stack frame, line:column, the screen's script name.
- The fold (`pg_js_error_fold_message()`): drops "Uncaught "; URLs, query strings, e-mail addresses, IPv4 and IPv6 addresses (holding a digit) become `<url>`, `?<query>`, `<email>`, `<ip>`; quoted values `'?'`; server paths `<path>`; licence keys `<key>`; hex runs of 12+, letter-digit runs of 16+ and runs of 20+ joined by `_` or `-` holding four digits (API keys, JWT parts, UUIDs) `X`; `name=value` outside a query string `name=?`; numbers `N`; one line, 300 characters.
- The script (`pg_js_error_source()`): a path under the software directory without query (`assets/js/backend.min.js`, `view_log.php` for an inline script); another host as its host; elsewhere on the site `(site)`.
- Never: a query string, a user, an IP address, a full path, the stack itself.

## How is it counted?
- Signature `sha1(kind|message|script|function)` (`pg_js_error_signature()`); the line and screen are kept beside it as the latest seen, so a rebuilt bundle counts the same fault once.
- `data/temp/js_errors.json` under a lock, like `csp_reports.json`: 200 signatures, 30 days; past 200 `pg_js_error_merge()` keeps what `pg_js_error_pick()` keeps, so two new faults in a row in a full store both stay (`panel-js-errors-pick.md`). `pg_js_error_read()` reads under a shared lock, so a write never reads as no reports.
- The script's host is compared without the port: on a site served on one (`localhost:8080`, HTTP_HOST keeps it) its own scripts keep their path. No table. The Cleanup tool keeps the file (`pg_clean_up_temp_keep()`).

## Where is it shown?
- Site Log (`view_log.php`), administrators only (role 0), under the list whatever the range: card "Panel JavaScript Errors" with Message, Script (function below), Screen, Count, Last seen; 50 picked by `pg_js_error_pick()` (`panel-js-errors-pick.md`). Its Clear button deletes the file and writes a Site Log line; it leaves the "Show Error Logs" switch as it is.

## Does the problem report carry them?
- Yes: the `js_errors` section of the site problem report (`platform/problem-report-js-errors.md`) reads `pg_js_error_read()`, keeps the signatures last seen in its period and folds every field again.
- Tests: `tests/js_errors_test.php`; the report's side in `tests/problem_report_test.php`.
