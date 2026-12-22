---
name: dialog-escape-asked-again
description: Escape on a panel window is taken by pg_ui.js escapeKey() and asks each time; one the browser closed still gives hidden; Cancel in the file chooser never closes it
---

## What does Escape do on a dialog or drawer?
- `escapeKey()` in `assets/js/pg_ui.js` listens for `keydown` on the window, after every screen's own listener, prevents the key's default and sends the top window a cancelable `cancel` event. Bootstrap's own listener answers it: it hides the window, or only nudges one with `keyboard: false`; a `hide` handler that asks about unsaved changes asks each time.
- While the window is still opening the request waits for `shown`, then is made once; while it is hiding nothing happens.
- Left alone: an Escape a screen prevented, one during text composition, a search field with words in it (the browser empties it), an open popover, a page where a modal `<dialog>` Bootstrap does not know is open (the image editor, a picker), Bootstrap 5.

## Why is the key not left to the browser?
- Chromium lets a page refuse a dialog's close request once between two clicks. The next Escape closes the `<dialog>` without a cancelable `cancel` event, past Bootstrap: no `hide`, no `hidden`.

## What was the symptom?
- Site Settings with an unsaved change: Escape (the question), Escape (back), Escape: Settings closed under its own question and the change was gone.
- A window that only its buttons close (`backdrop: 'static', keyboard: false`) closed on the third Escape with what was typed in it.
- Escape twice while a window opened: `pgConfirm()` never answered, and the page kept `pg-page-covered` until a reload.

## And a close with no key, such as a phone's Back?
- It can still close the window past Bootstrap. `closedByBrowser()` hears the native `close` (capture phase), drops the page's covered mark and gives the missing `hidden.bs.dialog` / `hidden.bs.drawer`, after `shown` when the window was still opening. A `hide` handler is not asked: the window is already gone.
- `pgUI.dispose()` of an open window drops the mark and gives no event.

## Why does Cancel in the file chooser not close the window?
- A file input's `cancel` event bubbles, a dialog's own does not; Bootstrap's listener on the `<dialog>` takes any `cancel` for Escape. `foreignCancel()` in `pg_ui.js` hears it in the capture phase and stops it one step below the nearest `<dialog>`: listeners on the input and between still hear it, one on the dialog or the document does not.
- It holds for every `<dialog>` of a page with `pg_ui.js`, one Bootstrap does not know included. The image editor listens for `cancel` itself and puts its file inputs inside its dialog: on a site page in edit mode, where `pg_ui.js` is not loaded, Cancel there still counts as Escape.
- Symptom (#17590): "Add" beside "Files" on a task page, Cancel in the chooser: the task page closed with what was being written.

## How is it tested?
- `tests/pg_ui_dialog_escape_test.php`: Node, stand-ins with Chromium's one refusal, DialogBase's rules and a bubbling `cancel`. Sandbox (2026-12-22), Chromium: Settings with a change and a static window, six Escapes each; `pgConfirm()` and the bell, Escape twice while opening.

Related: docs/memory/ui/dialog-hide-while-showing.md, docs/memory/ui/panel-covered-page-still.md, docs/memory/ui/pg-ui-adapter.md, docs/memory/ui/image-editor-keys.md, docs/memory/ui/code-editor-escape-in-dialogs.md
