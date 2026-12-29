---
name: download-assistant-download-and-unpack
description: Root download_assistant.php: folder and entries checked before unpacking, https-only download capped at 300 MB, own headers, one-card screen without script (#12681)
---

## What is checked before anything is written?
- First the folder itself (`da_dir_writable()`, the assistant's copy of `pg_dir_writable()`): a folder the web server cannot write is named before the package is downloaded, not reported as "Could not download … from kodpen.com".
- Then every archive entry against the folder (`da_extract_blocked()`): an existing file must be writable and not a directory, an existing directory must be one, a new path needs its nearest existing parent to be a writable directory. Any refusal names up to five paths and nothing is unpacked.
- Why: `extractTo()` stops at the first entry it cannot write, so one read-only file left a site half old, half new.
- Unlike `pg_extract_archive()` it does not chmod or delete a refusing file: the assistant is the manual rescue path and only names what to fix.

- The ZipArchive extension is asked for before the download too.

## What follows the unpacking? (#22707)
- `da_clear_opcache()`, the twin of `pg_update_clear_opcache()`: without it the upgrade screen ran the previous version's code, for good where `opcache.validate_timestamps` is off.
- On an installed site with a verified release `pg_vendor_update_record_build()`, as from the panel (`update-beta-builds.md`).

## How is the package downloaded?
- In parts of 10 s, or in one request by `da_download()` when the server gives no parts: `download-assistant-parts.md`.
- cURL speaks https only, redirects included (`CURLOPT_PROTOCOLS`, `CURLOPT_REDIR_PROTOCOLS`, three redirects at most). The stream fallback runs only when `curl_init` is missing, never after a cURL failure (a refused certificate is not retried against PHP's own store), follows no redirect and verifies against the same file as cURL (`da_ca_file()`).
- Over the stream a body shorter than its Content-Length, or timed out, is no answer (`da_stream_whole()`, #22707): before, a cut signature read as one that does not verify.
- More than `DA_PACKAGE_MAX_BYTES` (300 MB) is refused while it arrives.
- The api2 update check and its fixed key are unchanged (`workflow/decisions-made-product-5.md`). The signature check before the download: `download-assistant-signature.md`.

## What does the page send and show?
- Before an install (no `init.php` loaded) it sends `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: no-referrer` and a CSP of `default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'`. Always `Cache-Control: no-store`.
- No script and no other host: styles are inline, light and dark by `prefers-color-scheme`, no side scroll at 390 px.
- A redirect after a POST goes to the script's own path (`da_self_path()`), never the request line.
- States: no folder → Install, confirmed by a required checkbox (and `confirm=1` on the server) instead of a browser `confirm()`; folder but no install → only Complete Install; installed → Check for updates, or, with an update found, a line that the update takes no backup (the panel's Settings › Software does) and Update, confirmed by a checkbox.
- Texts go through `da_t()`: `lang()` on an installed site, English before an install.

## What keeps it?
- `tests/download_assistant_test.php`: the entry pre-check on a mode-table stream wrapper (read-only stays read-only for root), entry names, the redirect path, the page states, and the source checks for the limits, headers and package removal. `tests/download_assistant_session_test.php` keeps the session order (`download-assistant-session.md`).
- The unit tests load the file with `DA_FUNCTIONS_ONLY` defined, which returns before the assistant runs.

Related: docs/memory/platform/download-assistant-parts.md, docs/memory/platform/download-assistant-session.md, docs/memory/platform/windows-folder-is-writable.md, docs/memory/platform/update-tls-verification.md
