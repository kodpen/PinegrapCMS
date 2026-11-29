---
name: document-head-back
description: When the document head draws Back: only where the screen gives no other way back (My Notes under 1024 px, a window's Close on the phone); never beside the shell's back arrow, as on a Data table's page
---

## When does the document head draw Back?
- Only where nothing else on the screen leads back. On My Notes while the list is not beside the note: `notes_back`, hidden from 1024 px (`workspace/note-document-head.md`); Workspace screens print no shell arrow. Under 640 px in place of a window's Close (`document-head-part.md`).
- A window that opens over its screen (the file window, a channel note's Edit, Quick Look, a channel's Preview, the Artifact Canvas) gives the part no `back`: it has Close.

## When does it never draw one?
- On a page the panel's shell frames: there the shell's back arrow (`pg_page_shell()` `'cancel'`) and the breadcrumb strip are the only way back, at every width (`back-arrow-no-copies.md`; owner 2026-10-30, `workflow/decisions-made-product-14.md`).
- Of the family that is a Data table's page, `workspace_wtables.php`: the arrow "All tables" and the breadcrumb "Data › <name>" lead back, the head opens with the teal tile.
- Architect (2026-11-29): where the head's Back and the shell's arrow meet, the head gives way. The owner's decision of 2026-11-28 (`workflow/decisions-made-product-120.md`) asks for one shared head, not for a Back in it; the Back on the table's board was the drawing's own, and the sheet no longer draws it.

## Which fault led here?
- #12408: a Data table's page showed two back arrows, both to "All tables": the shell's in the breadcrumb strip and the head's under it. #12300 gave the head a `back` (`ws_wtable_screen_head_options()`, `includes/workspace/wtable_screen_bar.php`) and so brought back the copy #3933 had removed.
- The fix of #12408 gives the table's head no `back`; the shell's `cancel` and breadcrumb stay as `tests/back_arrow_targets_test.php` pins them.

## What does a new window of the family do?
- A page inside `pg_page_shell()` with a `'cancel'`: no `back`.
- A page with no shell arrow whose list leaves the screen at some width: `back`, hidden while the list stands beside it.
- A window with Close: no `back`; the part turns Close into Back on the phone by itself.

Related: docs/memory/ui/document-head.md, docs/memory/ui/back-arrow-no-copies.md, docs/memory/ui/back-arrow-targets.md
