---
name: bug-hunt-areas-content-proposals
description: The bug hunt of waiting content changes (includes/fn/content_proposals.php, 2026-12-05, #13592): the four faults fixed, what was read clean, what was left and why
module: content_proposals
---

## What was the area?
- Content changes that wait for approval: a content editor's (roles 2, 3) save of a live visual-design page kept as a waiting change for a designer. File `includes/fn/content_proposals.php`; the hunt of 2026-11-17 (`bug-hunt-areas-2.md`, #10215 to #10219) was not repeated.

## Which faults did #13592 fix?
- A placed shared component's "This place" values, which the gate lets a content editor change (`_pg_dm_take_place()`), were never kept: `_pg_cp_walk()` skipped every `shared_ref`, the save answered nothing, the values were lost. Now the `place` operation, applied and compared (`designer/content-proposals.md`).
- Compare drew a small image from another host for an address spelled `/\host`, `\\host` or with a tab or line break, which a browser reads as `//host` (`pg_content_proposals_local_picture()`).
- Take back answered "saved again" after an apply whose save tidied a setting (a trimmed comment label, normalized meta tags): it compared with the untidied value. Apply keeps `steps.after_fields` (`designer/content-proposals-dismiss-take-back.md`).
- Apply pressed twice ran twice; the second kept the applied page as `before_tree`, so Take back wrote nothing back. Apply and Dismiss now hold the change's lock; a Dismiss of a change withdrawn meanwhile tells nobody.

## What was read clean?
- The switch and who sets it, the held-save conditions, the plan (insert, replace, withdraw), a failed write failing the save, the per-node operations against the gate, stale on a changed or missing node, a setting or a tree, the gate run again on Apply, the 30 days, the order, the bell lines and the hour, the count joining `page`, the Workspace ask, take back of a request and the settle plan, the Studio's rows, Withdraw and the answer seen.

## What was left, and why?
- An editor's save that replaces a change while a designer is applying it: the apply writes the operations it read and marks the replaced row applied. Holding the lock in the editor's save means touching `pg_designer_save_page()`'s held path in `includes/fn/designer.php`; a narrow window, not worth the risk in this PR.
- A blank meta tag row the editor adds and leaves makes a waiting change of `page_meta_tags` that writes nothing; noise, not a loss.
- Take back pressed twice: the second answers "saved again"; nothing is lost.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-2.md, docs/memory/designer/content-proposals-overview.md
