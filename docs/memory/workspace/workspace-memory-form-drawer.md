---
name: workspace-memory-form-drawer
description: The Memory screen's record drawer beside the list (MF1): head, fields, foot, refusals, the ask before closing, the saved row lit, /memory, mount()'s start
---

## What does the drawer hold?
- New record and a row open the look's form drawer (`ws-memory-form`, from the right, `min(46rem, 100vw)`) built in MF1; the list, its search words and its folds stay behind it. Owner (2026-11-28): the form in the list's place made the memory look reset.
- Head: New record or Memory record, under it the tab's first line. Body from the kit's form parts (`h.form`), in order: Title, Project (a datalist of the tab's projects), Text (8 rows, grows with what is typed), Tags, Expires on, the Pinned switch, who wrote and changed it. Foot: on a stored record Delete (`part.remove()`, asks once) left, Cancel quiet and Save right. Reading without writing, and a record changed meanwhile: `memory-screen.md`.
- Expires on holds a day, saved as its 23:59:59. Left as the drawer opened it, Save sends `expires_kept=1` and `ws_memory_panel_expiry()` keeps the stored moment (#16631: an expiry an agent set to 10:00 moved to the day's end on every edit, and an expired entry could not be saved without clearing the day).
- A refusal with a `field` is said under that field, any other over the fields; the drawer stays open with what was typed. Esc, the cross or Cancel with changed fields asks (Changes not saved / Discard the changes).
- After Save the drawer closes, the list is read again, the saved row (`data-ws-memory-id`) is scrolled into view and lit (`.ws-memory-row-saved`, 2.4 s).
- A general record is written with `general=1`, the person's own with `mine=1`. In the Memory drawer the record's drawer opens over it.
- `/memory` without a text draws the list and opens the drawer over it. `mount()`'s third parameter is `start`: named `fill`, the list's hoisted `fill()` hid it and the tab always opened on the form (fixed in MF1).

## How is it tested?
- `tests/workspace_channel_look_test.php` (`test_workspace_channel_panes_memory_form_is_a_drawer_beside_the_list`): the form clears nothing of the list, opens `ws-memory-form`, asks before closing, names `start`.

Related: docs/memory/workspace/workspace-memory-tab.md, docs/memory/ui/screen-composition-rules.md, docs/memory/workspace/workspace-drawer-form-parts.md
