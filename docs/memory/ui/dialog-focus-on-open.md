---
name: dialog-focus-on-open
description: Dialogs and drawers take focus when shown (pg_ui.js focusShown()): [autofocus], else the first field, else the dialog; never a button; pgConfirm() focuses Cancel when danger
---

## Where does focus go when a dialog or drawer opens?
- `focusShown()` in `assets/js/pg_ui.js`, a document listener on `shown.bs.dialog` and `shown.bs.drawer`, for every panel screen, also dialogs opened by a `data-bs-toggle` button with no code of their own.
- Only Bootstrap 6, only a modal `<dialog>` (`:modal`), only when focus is not already inside it.
- Order: the first focusable `[autofocus]` element; else the first field (`input` but hidden, `select`, `textarea`) that is enabled, drawn, in the tab order, not inert and not inside a closed `<details>` (`checkVisibility()`: Chromium keeps boxes there, so a data table's Columns drawer left focus on `<body>`, PR #15339); else the dialog itself with `tabindex="-1"`. Never a button: Enter must not answer a confirmation (Cancel order) by accident. `focus({preventScroll: true})`.
- A first field that opens a calendar on focus (`pg_fields.js`: a `pg-date-box` / `pg-time-box` / `pg-datetime-box`, or a `data-pg-date` / `-datetime` / `-time` field) leaves focus to the dialog itself: the calendar opened over the Request Pickup dialog's fields and buttons (carrier pickup bug hunt, 2026-12-02).
- On a touch-only screen (`(hover: none) and (pointer: coarse)`) the dialog itself takes it, so the on-screen keyboard does not cover the dialog as it opens.
- A screen's own focus on `shown` (Ctrl+K search, quick note, notifications drawer) runs first, its listener sits on the dialog, and is left alone. A screen that wants another first control marks it `autofocus`.
- Closing gives focus back to the button that opened it (Bootstrap's own focus restoration). Opened from a menu's item, the menu's button takes it (`focusMenuButton()`): the item is out of sight by then and focus fell to `<body>` (Orders, row menu, Cancel Order).

## Which button does the panel's confirm focus? [decision: decisions-made-product-149.md]
- `pgConfirm()` (`assets/js/backend.src.js`) focuses a button itself on `shown`, before `focusShown()`: `pgConfirmFocusAction(variant)` names it.
- The `danger` variant (the rose button, and the default when none is given) opens with the focus on Cancel: Return closes it and nothing is deleted; a click on the delete button, or Tab and then Return, deletes. Owner (2026-12-02): Return held a moment too long on a list's Delete answered the confirm as it opened.
- `primary`, `warning` and `success` keep the focus on their confirm button, Return confirms.
- A caller whose step can be undone asks in `warning`, not `danger`: the security scan's quarantine (Restore puts the file back), the designer's Load revision (Ctrl+Z).
- Not pgConfirm(), not changed: the File Manager's delete window (`view_folders.php`, `needsWord()`; `decisions-made-product-135.md`); the Workspace's `ask()` (`workspace.js`) focuses no button, `focusShown()` takes it to the dialog.
- Test: `tests/confirm_danger_focus_test.php`.

## Why?
- #9095 (fixed in #9114): Bootstrap 6 calls `showModal()` while the dialog is still `visibility: hidden` (start of its opening transition), so the browser's dialog focusing finds nothing and leaves focus on `<body>` behind the inert page. A screen reader was not taken into the dialog and the first Tab landed on Close (New Application, content permissions drawer, Cancel order, changelog, Sessions, new holiday drawer, product attribute dialog).

## How is it tested?
- `tests/pg_ui_dialog_focus_test.php` (Node, fake document), with the calendar-field cases. Checked by hand in Chromium with Bootstrap 6: a dialog with fields, one without, a drawer, a phone.

Related: `pg-ui-adapter.md`, `dialog-result-after-close.md`.
