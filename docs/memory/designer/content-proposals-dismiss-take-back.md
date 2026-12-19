---
name: content-proposals-dismiss-take-back
description: Waiting content changes: Dismiss with a reason, Take back by the designer who applied it, and the change's lock every decision and the editor's save hold (#13592, #16958)
module: content_proposals
---

## Which lock is held, and by whom?
- Apply and Dismiss hold the change's `GET_LOCK` (`pg_content_proposals_lock_sql()`, 10 s) and read the row under it (#13592): Apply pressed twice on the list's plain form ran twice, and the second kept the applied page as `before_tree`, so Take back wrote nothing back. Busy: "Somebody else is deciding this change. Try again in a moment." Dismiss of a change its editor withdrew meanwhile (no affected row) tells nobody.
- (#16958) The editor's save of a page with a waiting change (`pg_content_proposals_hold()`), Withdraw and Take back hold the same lock and read the change again under it. Before, an editor's save during Apply replaced the row's operations, Apply wrote the ones it had read and marked the row applied: the newer save was never put on the page. A withdrawal during Apply was marked applied over.
- The editor's save while a designer decides waits up to 10 s, then is refused with the busy sentence; nothing is kept. Apply marks the row applied only `WHERE status = 'pending'`, Take back reverted only while `applied`.

## What do Dismiss and Take back do?
- Dismiss: a waiting or stale change, a reason of at most 300 characters (`pg_content_proposals_reason()`, characters not bytes), kept as `steps.reason`; no column.
- Take back (`pg_content_proposals_revert()`): only by the designer who applied it, while nobody saved the page since (`pg_content_proposals_revert_check()`): the tree is still `after_hash` and each setting the change wrote holds the value the apply left, else "saved again" (PR #10231: a Mass Edit title was lost).
- The save tidies some settings (a trimmed comment label or address, normalized meta tags), so Apply keeps them as written in `steps.after_fields` (`pg_content_proposals_steps_after()`); a change applied before #13592 compares with its own values.
- One save writes `before_tree` and the settings' `was` back, then `reverted`.
- A page deleted since: "The page of this change was deleted, so it cannot be taken back."; in the Recycle Bin: "The page is in the Recycle Bin. Restore it to take this change back." (#16958; before, "saved again, use History" and "Only an applied change can be taken back"). Waiting Content Changes draws no Take back on a "Deleted page" row.

## Which test guards it?
- `tests/content_proposals_revert_test.php`, `tests/content_proposals_hunt_test.php` (the lock on a fake database, the settings as the apply left them), `tests/content_proposals_lock_test.php` (the editor's save, Withdraw and Take back under the lock; Take back of a missing page).

Related: docs/memory/designer/content-proposals-designer-side.md
