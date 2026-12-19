---
name: import-design-summary
description: What Import My Site's final Import says about the items it left out (name, download, size, write, disk, save, packet) and where the message shows
---

## What does the final Import say about skipped items?
- Each left-out item is recorded with its reason: `name` (`pg_upload_name_blocked()`), `download` (no answer, refused address, status outside 200-399), `size` (over the upload limit, "larger than the upload limit"; `import-design-fetch.md`) `write`, `disk` ("not enough free disk space": `pg_explorer_disk_has_room()` refused it; every file after it is skipped unfetched).
- Or `save` ("could not be saved": a style, page or files INSERT failed; `import-my-site-hunt.md`) or `packet` ("could not be saved: too large for the database": the row was over `max_allowed_packet`; `import-design-packet-reconnect.md`).
- The scan does not fetch images, fonts, PDFs or media, so their broken links only show here.
- `import_design_import_summary()` builds the end: notice "Items imported: N." on view_pages, or an error "No items could be imported." when none was created; a warning lists up to five `h()`-escaped addresses with their reason, then "and N more". The command-line run echoes the count and every skipped address before `Complete`.
- Before, it always said "All scanned items have been imported successfully." even with pages, stylesheets or pictures missing. Tests: `tests/import_design_summary_test.php`.

Related: docs/memory/platform/import-design-fetch.md
