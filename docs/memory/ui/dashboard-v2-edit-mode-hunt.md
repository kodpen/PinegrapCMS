---
name: dashboard-v2-edit-mode-hunt
description: New dashboard edit mode hunt (#17113): a card's own save changes only that card, the lock only where it binds, own role default first for roles 0-1, Remove default rests, focus kept
---

## Which area was it?
- `assets/js/pg_dash_edit.js` (bar, Cancel, Save, grip, drag, keys, card tools, greeting and status), the Card settings popover and phone sheet, Share with the team in `pg_dash_panel.js`, `includes/dashboard/v2/layout.php` (row, switch, `dashboard_layout_save` and its clean-up, role defaults), `presets.php`, `personal.php`, the width rules in `pg_dash.src.css`. Opened on the sandbox as admin, a manager and a role-3 user with a few rights.

## What was fixed? (#17113)
- A stale tab put an old arrangement back: tab B moved a card and saved, then tab A's period pill sent A's whole layout. The period pill, Card settings, Remove and Undo now send `card`; `pg_dashboard_v2_layout_card_save()` changes only that card in the stored layout (stored order, other cards, preset, top, shortcuts and tiles stay). Saves are sent one after another (`post()`).
- The Lock box was offered for Administrator and Designer and confirmed "locked", though the lock never binds them. It rests for them (`pg_dashboard_v2_share_lockable()`); the server stores no lock there.
- A locked Everyone default was drawn for administrators and designers over their own role's default. `pg_dashboard_v2_role_default_pick()` takes their own role's row first, unlocked.
- Remove default confirmed a removal for a role with no default; it now rests until the role has one.
- Make default, Remove default and a failed Save rested while sending and dropped the focus to the page; it goes back to the button (or Make default).
- #17124, after the architect's decision: edit mode's Save dropped the greeting's shortcuts and tiles of a module switched off for now; they now keep their places (`dashboard-v2-storage.md`).
- Tests: `tests/dashboard_v2_edit_mode_hunt_test.php`.

## What read clean?
- Cancel puts back everything edit mode changed (preset, widths, periods, compare, badge, parts, removed cards, shortcuts, tiles, System Status, the period pill pressed in edit mode): checked on the sandbox.
- Keyboard moving (focus stays on the grip, Bring forward and Move back hand it to the grip at the ends), drag's drop target, Remove with Undo, Card settings popover and phone sheet (focus trap, Escape, outside press), the grid's columns at 1440 and 390 px, light and dark, no overflow.
- `dashboard_layout_save`'s clean-up (hidden cards kept at their index, string ids, goals and pins kept), the lock refusal, `row_effective()`, `personal_base()`, presets, role default remove.

## What was left?
- Nothing open from this hunt.

Related: docs/memory/ui/dashboard-v2-edit-mode.md, docs/memory/ui/dashboard-v2-share.md, docs/memory/workflow/bug-hunt.md
