---
name: content-proposals-dismiss-take-back
description: Waiting content changes: Dismiss with a reason, Take back by the designer who applied it, and the change's lock that Apply and Dismiss hold so a double press decides it once (#13592)
module: content_proposals
---

## Which lock do Apply and Dismiss hold?
- Apply and Dismiss hold the change's `GET_LOCK` (`pg_content_proposals_lock_sql()`, 10 s) and read the row under it (#13592): Apply pressed twice on the list's plain form ran twice, and the second kept the applied page as `before_tree`, so Take back wrote nothing back. Busy: "Somebody else is deciding this change. Try again in a moment." Dismiss of a change its editor withdrew meanwhile (no affected row) tells nobody.
- The editor's own save and Withdraw take no lock: their updates stay on `status = 'pending'`. An editor's save that replaces a change while a designer applies it is not covered: the apply writes the operations it read.

## What do Dismiss and Take back do?
- Dismiss: a waiting or stale change, a reason of at most 300 characters (`pg_content_proposals_reason()`, characters not bytes), kept as `steps.reason`; no column.
- Take back (`pg_content_proposals_revert()`): only by the designer who applied it, while nobody saved the page since (`pg_content_proposals_revert_check()`): the tree is still `after_hash` and each setting the change wrote holds the value the apply left, else "saved again" (PR #10231: a Mass Edit title was lost).
- The save tidies some settings (a trimmed comment label or address, normalized meta tags), so Apply keeps them as written in `steps.after_fields` (`pg_content_proposals_steps_after()`); a change applied before #13592 compares with its own values.
- One save writes `before_tree` and the settings' `was` back, then `reverted`.

## Which test guards it?
- `tests/content_proposals_revert_test.php`, `tests/content_proposals_hunt_test.php` (the lock on a fake database, the settings as the apply left them).

Related: docs/memory/designer/content-proposals-designer-side.md
