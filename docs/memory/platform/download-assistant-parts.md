---
name: download-assistant-parts
description: The download assistant fetches the package in parts of 10 s without a script, by a Refresh header; when a part is refused, what pauses a run, where the package lies and when it goes (#21352)
---

## Why in parts?
- One request for the whole package met the web server's 60 s limit: a 504 on nginx and Apache at 9 Mbit/s and slower, with a package of 69 MB, while PHP went on unseen and the assistant's page did not open in that browser.

## How does a run go?
- The form post, with its checks (token, confirmation, folder, signature), asks for one byte (`da_part_step()`), keeps the run in the session and answers a page with MB and per cent and a `Refresh` header to the assistant's own path. The one byte tells at once whether the server gives parts and how long the package is, so the post answers without a wait.
- Each GET then fetches for 10 s (`DA_PART_SECONDS`) behind what is on disk. The visitor is checked on each one as the page does (administrator on an installed site). A GET without a run a post began downloads nothing.
- No script: the page keeps its `default-src 'none'`. "Continue" is a plain link for a browser that does not follow the header.
- After a broken connection the browser shows its own page; opening the address again goes on from the size on disk.
- The session is released during a part; a second page of the run only shows the state (`flock`).

## When is a part not taken?
- Range goes with `If-Range` (strong ETag, else Last-Modified). A 200, another length or another ETag means another package: the file is emptied and it begins from zero, three times at most, then in one request. Two packages are never joined.
- No Range, no length, no validator, or no cURL: one request in the same call, `da_download()`: it ends when it stands still for 30 s or after 3,600 s, and the first two bytes must be `PK`.
- Three calls in a row under 1 KB/s, or without an answer, pause the run: the page says what was downloaded is kept, and the button goes on with it.

## When is the package judged?
- Once, whole, before it is opened: the signature is asked before the first byte and again when the file is complete, then size and SHA-256 (`download-assistant-signature.md`).

## Where does the package lie, and when does it go?
- Beside the assistant as `pinegrap_software_<32 hex>.part`, mode 0600: the web root is served, so nobody can guess the name.
- It goes when the run ends or fails, when a new run begins in the folder, and, if left, at the first visit of the assistant more than an hour after its last byte. If nobody opens the assistant again, it stays.

## What keeps it?
- `tests/download_assistant_parts_test.php`: a software server played there that gives parts, gives none, cuts, stands still or changes the package.

Related: docs/memory/platform/download-assistant-download-and-unpack.md, docs/memory/platform/download-assistant-session.md, docs/memory/platform/update-download-slow-line.md
