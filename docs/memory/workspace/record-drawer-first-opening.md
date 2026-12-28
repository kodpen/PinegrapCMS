---
name: record-drawer-first-opening
description: The Workspace button's drawer on record screens is read at its first opening (workspace_record_drawer.php): what the page keeps, rights asked, loading rows, Try again
---

## What does a record's page carry for the Workspace button?
- The button with its count and `ws_record_loader()` (`includes/workspace/screen.php`): the script `workspace_record.min.js` and its words (`#ws-record-words`), once a page and without a query. The visual designer's "Workspace tasks" (`ws_record_drawer_assets()`) carries the same.
- The queries left are the button's own: the reader's `ws_profiles` row and the badge's count (`ws_record_ref_count()`).
- Code on these screens cannot assume `#ws-config`, `workspace.js`, the picture viewer or `pg_voice_text.js` is there at page open.

## What happens at the first click?
- `workspace_record.js` opens the drawer (`#ws-record`, the one `openRecord()` of `workspace.js` finds by its id and fills) with the loading rows and reads `workspace_record_drawer.php?type=…&id=…`.
- The answer (`ws_record_drawer_parts()`) holds `config` (put in the page as `#ws-config`), then tags in run order: the picture viewer and an assistant's cards, the date control when the screen has none, `pg_voice_text`, `workspace.min.js`. A file the page has already is not fetched twice.
- Later clicks are answered by `workspace.js` (`PGWsRecordReady`): the settings and scripts are never read again. The record's fields and mentions (`ws_record_fields`, `ws_record_refs`) are asked at each opening, as before: that is how a record changed meanwhile shows.
- A drawer closed while it loads stays closed; the next click opens it.

## Which rights does the read ask again?
- `ws_record_drawer_viewer()`: signed in, the Workspace on, in the team, the right on the kind (`ws_ref_types()`), and the right on the record as `ws_refs_resolve()` gives it (a contact's groups, a form's folder, a booking's agenda). One missing: 403, one sentence, no settings.
- A deleted record is not refused: its drawer lists where it was talked about, as before. A page is asked by its kind alone, as the designer offers it.

## What when something fails?
- The read, a script file or the Workspace's start-up request (`ws_bootstrap`): one sentence in the drawer and "Try again", which goes on from where it stopped. The start-up tells the drawer through `window.PGWsRecordFailed` (`boot()` in `workspace.js`). Before, a failed start-up left the button dead until the page was loaded again.

## What did it save?
- Sandbox, queries and page KB before → after: Edit Contact 134 → 109, 622 → 241; Edit Product 131 → 109, 781 → 400; Edit Offer 86 → 61, 604 → 222; Edit User 192 → 167, 653 → 271; product group 102 → 78, 704 → 322.
- The read itself: 47 queries, 378 KB, once a page and only when the drawer is opened. A request of its own signs in and loads the site's settings again, so it asks more than the 25 the page saves.

Tests: `tests/workspace_record_drawer_test.php` (every right taken away in turn).

Related: docs/memory/core/js-bundles.md, docs/memory/ui/settings-pane-later-parts.md, docs/memory/designer/designer-page-workspace-tasks.md
