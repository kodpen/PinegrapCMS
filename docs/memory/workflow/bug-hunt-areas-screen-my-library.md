---
name: bug-hunt-areas-screen-my-library
description: Screen hunt of the designer's My library (2026-11-29): its group in Blocks, the save window, "Manage library", the file's toasts; opened, fixed, read clean, gaps left in the core
---

## Which area was it?
- `screen-my-library` of `bug-hunt-areas-13.md`, held against `designer/designer-my-library-drawing.md`, `designer-my-library-save-and-group.md` and `designer-my-library-manage.md`.
- Opened on the sandbox (`add_system_style.php?framework=bootstrap5`, admin, Turkish panel) at 1440 and 390 px, light and dark: an empty library, six items in three groups and two loose, fourteen items in eight groups, a 60-character name and a 43-character group, a name in use, the group offers with six matches, a copy added, a search with and without a match, rename, Move to group, Alt+Arrow up, every item deleted.

## What was fixed? (PR #12573)
- During a search of the Blocks list the last group's name stayed under "My library" when none of its items matched: `_searchHeads()` counted the hidden "Manage library" row as an item. It now counts item rows only.
- The group drawn again while a search was typed (a save, a change in "Manage library", an import) showed every item: `_redraw()` now runs the list's own search on the new rows.
- "Manage library" with every item deleted showed a bare search field over nothing: the search hides and the library's first-use line takes its place.
- Export and import failures passed the toast type `danger`, which `sdToast()` does not know: they showed as a blue info line that vanished in 4.5 s. Now `error`, red and kept.
- "1 items exported to …" and "1 items added" (an import closed while it ran): singular lines ("1 item exported to {var}." is a new key).

## What was read clean?
- The save window: name in use, empty name keeps Save off, group offers (nearest first, "New group …"), the offers list overflows the window without being cut, the saved line and "Show". The hover card, the copy added by double-click, the row menu, Delete's question, the phone layout of "Manage library" (full screen, Done full width). No PHP notice or console error on any state.
- The server's manage calls (`pg_library_manage_changes()`) and their tests: `php tools/test.php library` green.

## What is left as a gap?
- In `style_designer.src.js` (left alone): a palette search opens every folded group and clearing it leaves them open, the folded state stored for "My library" no longer matching what shows.
- Taste, not a fault: the hover card says "öğe" where the rows say "eleman" for an element in Turkish.

Related: docs/memory/workflow/bug-hunt-areas-13.md, docs/memory/designer/designer-my-library-manage.md, docs/memory/designer/designer-my-library-save-and-group.md
