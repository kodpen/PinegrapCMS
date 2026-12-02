---
name: bug-hunt-areas-panel-dialogs
description: Bug hunt of the panel's dialogs (2026-12-02, #12946): tall bodies and the data-confirm-content question; three faults fixed, what was opened on a sandbox and read clean, what was left
---

## What was the area?
- Every non-full-screen dialog's scrolling body (`ui/dialog-tall-content.md`) and a control's `data-confirm-content` asked in the panel's confirm dialog (`ui/confirm-button-panel-dialog.md`). Files: `assets/css/backend.src.css`, `assets/js/backend.src.js`, `assets/js/pg_ui.js`.
- Left to their hunts: Users and Edit User (#12934), the panel by keyboard (#12933).

## What was fixed?
- The question's title and main button read an icon's ligature word: Edit Country's Delete asked under "deleteSil" (`pgConfirmControlText()`).
- Ctrl+S with a question open saved the form behind the dialog and left the page (`pgShortcutFormInReach()`, `ui/panel-save-shortcut-dialogs.md`).
- A form's own question (`data-pg-confirm`, a ticked box) answered yes in a browser without `requestSubmit()` sent no button and stayed marked as answered (`window.pgSubmitConfirmed()`).
- Tests: `tests/confirm_button_dialog_test.php`.

## What read clean on a sandbox?
- Every dialog of the root screens that call `pg_page_shell()` (30 distinct), opened with a 2,400 px filler in its body at 1366×650 and 390×844: head and foot in view, exactly one box scrolling, `pg-dialog-scrolls` set.
- Site Settings at both sizes: its rail and pane scroll side by side, never nested.
- `pgConfirm()` with 120 lines, from inside the notifications drawer, light and dark: head and foot in view, the drawer still open after a yes.
- Edit Country's Delete: a no puts the focus back on Delete and a later Ctrl+S posts a plain save; System tools › Purge Cache (a link) navigates after a yes; Messages › sends' row delete (a list row's `no-submit` button) posts `sends_action=delete:<id>`.
- Workspace Preview at 1366×650: the office view (78vh) fits under the head without the body scrolling.

## What was left?
- `pgConfirm()` puts the focus on its main button, a delete included, while `ui/dialog-focus-on-open.md` keeps `focusShown()` off buttons; the browser's `confirm()` it replaced also focused OK. Not changed: a choice for the architect if it matters.
