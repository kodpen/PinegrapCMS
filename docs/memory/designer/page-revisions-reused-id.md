---
name: page-revisions-reused-id
description: A new page whose id was used before starts with an empty History: every page INSERT calls pg_page_revisions_forget() on the new id (#13808); delete paths still leave rows to the sweep
module: page_revisions
---

## Why could a new page show another page's revisions?
- `page_revisions` rows outlive their page on every delete path; only the daily sweep (`pg_page_revisions_sweep()`) removes them, matched by `page_id` alone.
- InnoDB on MySQL 5.7 sets AUTO_INCREMENT to `MAX(page_id)+1` at server start, so deleting the newest page and restarting hands its id out again. The new page's History listed the old revisions (Compare, Load too), its first publish was numbered after them, `pg_page_revision_seed()` was skipped, and the sweep never saw the rows as orphans. MySQL 8 and MariaDB 10.2.4+ keep the counter.

## What happens now?
- Right after reading the new id, every INSERT into `page` calls `pg_page_revisions_forget($id)` (`includes/fn/page_revisions.php`), which deletes that id's rows (no-op before the table exists or for id 0).
- Callers: `add_page.php`, `duplicate_page_f.php`, `duplicate_style.php`, `import_design.php`, `import_zip.php`, `migration.php` and `pg_designer_save_page()` (designer new page, design templates and the external API go through it).
- The delete paths still do not know the table and the sweep stays (`page-revisions-retention.md`). Architect (2026-12-06): fix on the create side.

## How is it guarded?
- `tests/page_revisions_test.php` (`test_page_revisions_new_page_forgets_reused_id`) pins the call after each insert-id line and fails when a file adds an `INSERT INTO page (` that is not in its list: a new create path must call the helper and be added there.

Related: docs/memory/designer/page-revisions.md, docs/memory/designer/page-revisions-retention.md
