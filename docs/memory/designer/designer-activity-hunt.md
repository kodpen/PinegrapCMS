---
name: designer-activity-hunt
description: Bug hunt of the designer's History "Activity" tab (includes/fn/designer_activity.php, the part activity, #16952): the faults fixed, what read clean, what was left
module: designer_activity
---

## What did the hunt fix? (#16952)
- A design file sent to the Recycle Bin or brought back, and a shared component the design clean-up bins, showed no row: the reader knew only create, update and delete. Now `file_recycle`, `file_restore`, `component_recycle` with their sentences and marks.
- A page in the Recycle Bin was named by its parked row name ("published pgbin_12_Home") on its versions, answers, comments and a link's start page: `pg_designer_activity_page_name()` takes the prefix off.
- Once a page was deleted for good, its earlier bin and on/off-the-site lines left the list (read by live page ids only): the ids of the design's delete lines are read too.
- The trail's queries read every action of a file, design or component line and dropped the unknown ones after the read, so a page of them could end the list early: `pg_designer_activity_audit_queries()` names the actions read.

## What read clean?
- The cursor and its SQL (equal times, store order, ids), the merge and the fill over a content editor's hidden rows; the three choosers on every store and on the next page (`params()` with `before`); escaping (the tab escapes `who`, `sentence`, `editor`; `lang()` adds no markup); who sees which row (content editor: versions and page lines of pages they may edit only, no share, file, design or component line); translations of every sentence and tab text.

## What was left?
- A page deleted for good while in the bin: its delete line's folder is the bin, so a content editor does not see it. A deleted draft page's folder resolves to the site's root folder. Both edge cases, no issue.
- The person chooser finds a content change by the designer who applied it, not by its editor (`change by …`): behaviour, not a fault.

Related: docs/memory/designer/designer-activity-reader.md, docs/memory/designer/designer-activity-audit-lines.md
