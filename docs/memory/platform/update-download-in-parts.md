---
name: update-download-in-parts
description: Software Updater and Repair Software fetch the package in 10 s steps with HTTP Range: what a step does, when it falls back to one request, how it goes on after a reload, what ends the part file
module: update_download
---

## Why in parts?
- One request had to bring the whole package: behind a web server that ends a request after 60 s a line under about 9 Mbit/s never finished (#21187 made the screen say so).

## How does one call work?
- `includes/fn/update_download.php`, loaded by the `download` step alone; `pg_vendor_update_download($pin, $state, $seconds)`.
- The first call checks manifest and signature as before and asks for one byte (`Range: bytes=0-0`). Each later call asks for `bytes=<file size>-` with `If-Range` and is ended by cURL's timeout after `pg_vendor_update_download_seconds()` (10 s). The file's size on disk is the place to go on from.
- The answer is `status` success, `done: false`, `run` (the 16 hex of the package's name), `part` and the line "Downloaded … of …, … left."; `window.pgUpdateGoOn` calls again.
- The state is in the session, `$_SESSION['software']['update']['download']`: mode, validator (strong ETag, else Last-Modified), what the signature and manifest checks observed.

## When is it one request, as before?
- The first byte is not answered with 206 and the pinned length, or carries neither a strong ETag nor Last-Modified; a later part is answered 200 or 416, or names another place, length or validator; the finished file is not the pinned one. The part is emptied first: nothing of it stays.
- `accept` of `pg_curl_run()` reads status and headers before the first body byte, so a whole body never lands behind a part.
- The one request holds a lock on the file. When a gateway gave up on it and PHP still runs, the screen's next calls wait for it and take its result; when PHP was killed the step ends with "cut short" and the way by hand.

## How is the package checked?
- As before and on the whole file: `pg_vendor_update_steps()` from `signature` to `zip_version`, then the replace step's recheck.

## What if the line breaks?
- A call that brought fewer than 1,024 bytes a second counts as standing still, 429 and 500 to 504 too; the third in a row ends the step. The part stays: Update pressed again, also after a reload, goes through the check step, which keeps the part while the release offered is the same.

## When does the part file go?
- When the update ends or is refused, when the disk is full, when the check step finds another release, after a day (at the next check). It is mode 0600 in `data/temp`, under a random name.

Tests: `tests/update_download_in_parts_test.php`.

Related: docs/memory/platform/update-download-slow-line.md, docs/memory/platform/vendor-api-update-download.md, docs/memory/platform/update-replace-resumable.md
