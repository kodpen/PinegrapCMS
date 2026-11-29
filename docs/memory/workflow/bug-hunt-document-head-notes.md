---
name: bug-hunt-document-head-notes
description: Hunt screen-document-head-notes (#12404): My Notes' card, a channel note's Edit window, a Data table's page against the document head drawing; fixed and read clean
---

## What did the hunt see on the sandbox?
- 1440 and 390 px, light and dark: My Notes empty, a new note, a note with a 100-character title; a channel note's Edit window opened, typed, saved, a refused save, Escape while unsaved; a Data table with no column, with no row, with a column of every type but status and formula and two rows (one with long values), its "⋯" menu.
- No PHP warning in the HTML and no console error on any of them.

## What did it fix?
- The head's meta had no tooltip: My Notes cuts "Last changed by … · time" first, so a long title left "Son d…" with no way to read it. `setMeta()` in `pg_doc_head.js` now sets the whole text as its title.
- A table's rows card drew the old empty state (3rem icon, `h4`, `pg_empty_state()`) beside the head's look, and "No column yet" told a writer to add columns with no button for it. `ws_wtable_screen_rows_empty()` (`wtable_screen_bar.php`) draws the Workspace empty screen in teal; with no column a writer gets "New column", which opens the Columns drawer at its name field.
- On a phone the table's slot moves into "⋯", and its Filter row showed a funnel with no word: the label carried `.ws-bar-filter-label`, which the Workspace bar hides under 576 px. The table's label is a plain span now.

## What became an issue?
- #12408: a table's page has two Back arrows, the shell's in the breadcrumb strip and the head's; `back-arrow-no-copies.md` and `ui/document-head.md` point different ways.

## What was read clean?
- A channel note's Edit window matches `workspace/note-document-head.md`: dim Save until a change, "Saved · Just now", "Could not save" with the reason, the confirm on Escape.
- My Notes' head matches the drawing; the meta gives way first by its own rule.

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/document-head.md, docs/memory/workspace/workflow-tables-screen-bar.md
