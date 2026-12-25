---
name: record-drawer-first-opening
description: The Workspace button's drawer on record screens is read at its first opening (workspace_record_drawer.php): what the page keeps, rights asked, loading rows, Try again
---

## What does a record's page carry for the Workspace button?
- The button with its count and `ws_record_loader()` (`includes/workspace/screen.php`): the small script `workspace_record.min.js` and its words. The drawer's settings (`#ws-config`) are not in the page.
- The queries left are the button's own: the reader's `ws_profiles` row and the badge's count (`ws_record_ref_count()`).
