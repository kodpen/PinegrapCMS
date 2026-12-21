---
name: shared-component-edit-warning
description: The toast a selection inside a shared component or system widget shows: once per component a session, the widget wording, none for a widget placed only on this page (#17230)
---

## When does the designer warn about editing a shared row?
- `_sdTrackSharedEditing()` asks `_sdSharedWarnKind(isWidget, others)` when the selection enters a component (`_editingSharedSid` changes) that has not been warned about (`_sharedWarned[sid]`).
- A shared component proper: "You are editing a shared component — saving affects every style that uses it.", once per component a session, as before.
- A system widget other pages of the design or other designs also place (`_swOtherPlacements(sid)` not empty): "You are editing this widget's design — saving changes it wherever the widget is used.", once per widget a session.
- A system widget placed only on the open page: no toast, and `_sharedWarned` is not set, so the first selection after another page places it warns.
- The selection still marks the widget dirty and snapshots it in every case: its layout is one `shared_components` row, and Save writes it even when only this page shows it.

## Why?
- Bug #17230: the toast read as noise on a widget placed on one page. Architect (2026-12-21): no warning where Save changes only this placement, widget wording where it changes a site-wide widget, a shared component proper unchanged.
- The cause looked for first: the flag is kept per row id for the session and every part of a widget resolves to the widget's own id (`_resolveSharedSid()`). On a sandbox, parts of a login, catalog and data widget selected from the tree and the canvas showed one toast per widget, not per part; what reads as "again" is a second widget, a shared component holding it (a header), or a reload starting a new session.

Tests: `tests/designer_shared_warning_test.php`.
