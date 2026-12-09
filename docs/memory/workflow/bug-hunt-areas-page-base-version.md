---
name: bug-hunt-areas-page-base-version
description: Bug hunt of the Page Design Studio's stale-save check (page_base_version.php, the save path, page_load): what was read, the binned/deleted page and the withdraw base fixed, what was left
---

## What did the hunt read?
- `includes/fn/page_base_version.php` and its tests; the check in `pg_designer_screen_post()` (`includes/designer_screen.php`), the base each tab gets (editor load, `designer/page_load` in `includes/panel/designer.php`), the reply's `base_hash`, the editor's use of `baseHash` (`style_designer.src.js`, `style_designer_versions.js`).
- Cases: the same tree written twice, note props (`pg_collab_note_save()` re-encodes the tree), a converted classic page, another tab or user saving since, a page deleted or binned since, a multi-page save with held, locked and unchanged tabs, the message shown.

## What was fixed?
- A page sent to the Recycle Bin while a tab had it open went back to the tab's folder on that tab's next save: the tree hash was unchanged, and `pg_designer_save_page()` writes `page_folder`. A deleted page was answered as saved. Now skipped with their own messages (`pg_page_base_refusal()`, `designer/designer-collab-base-version.md`).
- Withdrawing a waiting change re-laid the stored page on the tab without its base hash, so a page written meanwhile refused the tab's next save; `_pgContentLay()` now adopts `baseHash` from the `page_load` answer.

## What was read clean?
- Hash normalisation: `[]`/`{}`, escaping, `1.0`, floats re-encoded by `pg_designer_tree_encode()` and a `serialize_precision` of 17 all decode to the same values; note props are stripped at any depth; `page_load` and the save read the tree with the same `pg_page_tree_sql_expr()`.
- The reply's base is computed after every write of the request; held, locked and unchanged tabs keep theirs.

## What was left, and why?
- The hash covers the layout tree only: page settings (title, SEO, schedule) written by somebody else since are still overwritten by the tab's values. Widening the base is a behaviour question, not a hunt fix.
- A page picked in from another design carries no base (`_pgTabsAttachLoaded()`), as the memory file describes.
- A content editor's waiting change applied by a designer changes the stored tree; that editor's next save is refused as written by somebody else. It is the check working; whether an applied change should hand its base back is a product question.
- A node stored without `props` gets an empty `props` from a note write and hashes differently; no writer stores such nodes (editor, templates), so it was not changed.
