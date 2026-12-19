---
name: content-proposals-hunt
description: Bug hunt of waiting content changes (#16958): the lock on save, Withdraw and Take back, a deleted page on Take back and in the bell; what read clean, what was left
module: content_proposals
---

## What did the hunt of #16958 fix?
- Apply during the editor's own save marked the editor's newer save applied without writing it; a Withdraw during Apply was marked applied over. The editor's save of a page with a waiting change, Withdraw and Take back now hold the change's lock (`content-proposals-dismiss-take-back.md`).
- Take back pressed twice wrote the page back twice (two History revisions): it holds the lock.
- The editor's "Change can no longer be applied" line for a deleted page asked to open the page and save it again; it now says the page was deleted (`content-proposals-bell.md`).
- Take back of a change whose page was deleted said "saved again, use History"; in the Recycle Bin, "Only an applied change can be taken back". Each now names the page's state; the list draws no Take back on a "Deleted page" row.

## What read clean?
- The gate on Apply: `pg_designer_merge_restricted_tree()` runs again on the applied tree; settings outside `pg_content_proposals_field_keys()` make the change `bad`; the save is the designer's (one revision).
- One change per page and editor: `pg_content_proposals_waiting()`, Withdraw and the Studio's state read only the person's own rows; the Workspace answer reads the closer's role at that moment.
- Rights: the screen is `validate_area_access($user, 'designer')`, each action checks roles 0/1 again, POST forms carry the CSRF token; the Studio's sub-actions sit behind `validate_token()`.
- Compare: `content_proposals_compare.php` (markup, cut, settings' names and switches, the e-mail page by name, the count of lines); stale on a changed node, setting, area or tree.
- Counts: the page list's count is waiting changes of existing pages (a deleted page's change is listed, not counted, as #10219 decided).

## What was left?
- A change whose page moved to a classic design reads "The page could not be read." and can only be dismissed.
- A Compare line whose two sides differ only in runs of spaces prints the same on both sides (the HTML code block collapses spaces); the page shows them alike too.
