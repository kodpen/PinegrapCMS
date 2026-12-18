---
name: guided-tours-hunt
description: Bug hunt of the panel's guided tours (includes/fn/tour.php, assets/js/pg_tour.js, pg_tour.css): what was fixed, what read clean, what was left
---

## What was hunted?
- The frame tour (`includes/fn/tour.php`), the list `user.tours_seen`, the first-time start and the Interface tour row, the engine `assets/js/pg_tour.js` / `pg_tour.css`; walked on a sandbox at 1440, 834 and 390px, light and dark: the frame tour on the dashboard, the File Manager tour, the Workspace tour.

## What was fixed (2026-12-18)?
- The frame tour opening behind the dashboard's first "What is this site for?" dialog (`tour-auto-start-first-click.md`).
- Focus lost to the page body when Escape came within 300ms of a step change (`tour-ring-and-sheet.md`).
- The ring outside the screen around the top bar and the left menu (`tour-ring-and-sheet.md`).
- The phone sheet covering a control in the lower half (`tour-ring-and-sheet.md`).
- A watched key lost when two tabs wrote at once (`tour-watched-list.md`).

## What read clean?
- Every frame tour target exists in the header (`#menu`, `#header`, `.pg-searchbar-field`/`#EnableSearch`, `#notification_toggle`, `#pg_settings_open`, `#menu_item_30`, `.pg-acctbtn`, `#menu_mode_toggle`, `#tour_link`); the count reads 7 steps on the sandbox (chat off). Bubble texts and buttons are `lang()` and read Turkish. No console error at any width. Keys after closing go back to the page (`onKey` removed in `finish()`).
- `tours_seen` is TEXT, so the list cannot overflow; keys cannot carry a comma.
- A role 3 user has no panel and so no frame tour.

## What was left?
- Nothing. The Workspace tour under 768px shows every step centred with its drawing and no ring (at 1440px the steps ring their controls): by design, `narrow()` in `workspace_tour.js`, because a phone draws the screen differently enough that ringing its parts explains little. Architect (2026-12-18, agent channel message 3490): not a fault.
