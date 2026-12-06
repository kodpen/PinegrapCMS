---
name: bug-hunt-areas-guarded-frame
description: The guarded frame bug hunt (#13872): guarded_frame.php, live_page.php, workspace_mail_frame.php; what it fixed and what read clean
module: guarded_frame
---

## What was read?
- `includes/fn/guarded_frame.php` (policies, sandboxes, shell, reporter, data bridge, mail dressing), `live_page.php`, `workspace_mail_frame.php`, their tests, and the listeners of the page card and the mail pane that take the shell's messages. Rules: `platform/guarded-frame.md`, `workspace/canvas-bridge.md`.

## What did it fix?
- A mail's own picture moved to the object store was broken in the reading pane: get_file.php redirects to the store and the mail policy allowed only `'self'`. The store's origin is now in `img-src` (`pg_guarded_frame_store_origin()`).
- A `#name` link in a mail or a live page replaced the document with the browser's error page: srcdoc resolves it against the shell's address and `frame-src 'none'` blocks that load. Both now jump to `about:srcdoc#name` (`platform/guarded-frame-anchors-store.md`). Shown in Chromium by hand.

## What read clean?
- No mode lets the document reach the panel: script mode is two opaque origins; static and mail run no script of the document (inner frame without `allow-scripts`, nonce-only policy); every mode closes connect, frame, worker, object, form and base.
- The shell takes size only from its parent and height only from its own frame; the bridge takes requests only from the frame and answers only for waiting ids, with prefixed keys; the panel listeners check `event.source`.
- The routes refuse anything not framed, a non-member, a deleted message, a file not written by the page routes or over 500 KB, with one 404 line; the firewall's report-only policy is removed and every header the shell needs is replaced.

## What is left?
- A link to another address in a live page still ends in the error page: decided, a page has no navigation (`platform/guarded-frame.md`).
