---
name: bug-hunt-areas-notes-export
description: Bug hunt in the Workspace notes export (2026-12-01, PR #12613): zip file names, the print page's last editor, time for a large vault, shared_by in a single download; fixed
---

## What did the hunt find and fix?
- "Export all": a title reading like a collision's name ("Plan (8)") took the name a later same-titled note got, and the zip kept one of the two files. `ws_note_export_name()` now counts on until the name is free.
- A note titled `CON`, `NUL`, `COM1` and the like, or cut at 80 characters right after a dot, could not be unpacked on Windows. Such a name gets the id; the cut drops a trailing dot or dash.
- The print page named the person behind an application's key as last editor (or nobody) after Claude or an application saved. Now `ws_note_export_print_meta()`.
- "Export all" ran under the default time limit while it fetched and recompressed every attachment. Now 600 seconds, attachments stored.
- A shared note downloaded alone had no `shared_by` line; the zip had one (`ws_note_export_extra()`).

## What was read and found clean?
- The route's gates (`ws_screen_gate()`, `ws_note_for(…, 'view')` 404, the lock's 403), the empty-vault refusal, the lock's left-out count, channel notes kept out of the vault, the YAML quoting, tags written out, attachment links pointed into the zip, the download headers.

## What was left?
- A note shared in a channel the reader is in is not in "Export all", as it is not in the screen's shared list.
