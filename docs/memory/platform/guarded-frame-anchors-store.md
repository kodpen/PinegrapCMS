---
name: guarded-frame-anchors-store
description: The guarded frame's mail pictures in the object store (the store origin in img-src) and anchor links (#name written as about:srcdoc#name), both #13872
module: guarded_frame
---

## Which pictures does a mail frame load?
- Without Show pictures: `img-src 'self' data:`, plus the object store's origin when the site's files may be there (`pg_guarded_frame_store_origin()`, passed by `workspace_mail_frame.php` as `stores` when the mail has kept files).
- Why: get_file.php answers a file moved to the store with a redirect to a presigned address there, and a policy of `'self'` alone blocked it, so the mail's own pictures were broken once files were moved (#13872).
- Only a plain origin is written (`pg_guarded_frame_origin()`); never in the `script` or `static` mode. With Show pictures: `'self' data: https: http:`.

## Why does an anchor link become about:srcdoc#name?
- A srcdoc document resolves `#name` against its parent's address, the shell's. Following it loads that address in the document's frame, which `frame-src 'none'` blocks: the browser's error page took the place of the mail or the page (#13872).
- Mail: `dress()` rewrites `#name` to `about:srcdoc#name` with target `_self`, a jump within the mail; the reading pane scrolls with it.
- Live page: the reporter (`pg_guarded_frame_reporter()`) listens for clicks; a `#` link with no other target, whose click the page did not prevent, goes to `about:srcdoc#name`. The panel does not scroll across the page's opaque origin, so the jump moves only inside the frame.
- A link to any other address in a live page still ends in the error page: a page has no navigation (`guarded-frame.md`).
