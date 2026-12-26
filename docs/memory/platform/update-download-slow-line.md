---
name: update-download-slow-line
description: The updater's package download on a slow line: ends when it stands still 30 s, not after 120 s; one hour at most; the session is free meanwhile; the screen's sentences and the way by hand
module: update
---

## How long may the package take in one request (no parts given)?
- As long as it moves: `pg_vendor_update_download()` ends it when fewer than `PG_UPDATE_DOWNLOAD_STALL_BYTES` (1,024) bytes a second arrive for `PG_UPDATE_DOWNLOAD_STALL_SECONDS` (30), or after `PG_UPDATE_DOWNLOAD_SECONDS` (3,600) in all.
- Before, the whole transfer had 120 s: a 62 MB package never finished on a line slower than about 4.3 Mbit/s, however often it was tried.
- `pg_curl_run()` option `stall` (seconds, with `stall_bytes`) sets `CURLOPT_LOW_SPEED_TIME` and `_LIMIT`; `pg_vendor_api_options()` passes it on. Only the package uses it; every other call keeps its `timeout`.

## Why is the session let go during the download?
- A request holds the session lock, so for up to an hour every other panel page of that person would wait. The `download` step (`includes/panel/software.php`) closes the session with `pg_session_release()` and opens it again after the transfer.
- If the session then holds another run's pin (Update pressed again after a gateway gave up), or none, the step deletes its own package and answers "The update was not checked in this session. Start the update again." It never writes its pin over the newer one.

## What does the screen say?
- A transfer that broke off names the bytes received and the whole size; one that brought nothing keeps "Error while get files from the update server."
- After 20 s without an answer the line says that a slow connection takes several minutes and the page should stay open.
- A web server that gives up first (nginx: 504 after 60 s) or a lost connection is named by `pgUpdateFailureText()`; for the download step the sentence with the way by hand follows (`pg_update_by_hand_text()`): the package from the GitHub releases page, unpacked over the site by FTP, then `install/`.
- A refused package (signature, size, version) never names the way by hand.

## And behind a web server that gives up after 60 s?
- The package comes in parts, a request each: `update-download-in-parts.md`. The limits above hold for the one request that is left where the update server gives no parts.
- The root `download_assistant.php` still fetches it in one request, with the same transfer limits.
