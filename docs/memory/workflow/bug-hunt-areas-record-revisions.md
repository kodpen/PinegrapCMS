---
name: bug-hunt-areas-record-revisions
description: The bug hunt of collection record revisions (2026-12-02): writers, History and restore, trim and sweep, erasure
module: record_revisions
---

## Which area was hunted?
- `record-revisions`: `includes/fn/record_revisions.php`, its writers (`edit_submitted_form.php`, `pg_rec_edit_write()`, `ws_change_write_form()`, the record rows and list-edit paths), the History section and its restore, the trim after each write, the daily sweep in `job.php`, the erasure entry.

Related: docs/memory/designer/collection-revisions.md, docs/memory/designer/collection-history.md
