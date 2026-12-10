---
name: bug-hunt-areas-content-changes
description: Bug hunt of the Waiting Content Changes screen (content_changes.php, content_proposals_compare.php, 2026-12-10): five faults fixed, what read clean, what was left
module: content_proposals_compare
---

## What was the area?
- The screen `content_changes.php` and `includes/fn/content_proposals_compare.php`, with their tests; `includes/fn/content_proposals.php` read only (its own hunt: `bug-hunt-areas-content-proposals.md`).

## What was fixed?
- Compare named every page setting but the title, description and keywords by its key (`pg_comments_label`, `page_noindex`). Now the page settings panel's names (`pg_content_proposals_compare_field_label()`).
- A switch read 0, 1 or "(empty)" (the editor sends false, the page keeps '0'). Now On and Off (`pg_content_proposals_compare_field_shown()`).
- The comments' e-mail page read as a bare page id, none as 0. Now the page's name, "— No e-mail —", or `#id` for a page deleted since (`pg_content_proposals_compare_page_ids()`).
- "{n} changes" counted operations: three settings read "1 changes". Now Compare's lines, "1 change" for one (`pg_content_proposals_compare_count()`).
- An editor or designer whose account was deleted left "by" and "Applied by ." blank: now "Former user" (`pg_content_proposals_compare_person()`).
- Test: `tests/content_changes_hunt_test.php`.

## What read clean?
- The gate and CSRF on every action, the actions shown per status, the take-back button only for the one who applied it, the deleted-page and stale notes, the switch-off notice and its anchor, escaping of every value and of the markup code block, the cut and the markup kinds.

## What was left?
- The time on a closed row is when the change was saved, not when it was decided.
- A picture address is read as HTML before it is shown (`&amp;` decoded, spaces collapsed); two addresses differing only so print the same. Rare.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/content-proposals-designer-side.md
