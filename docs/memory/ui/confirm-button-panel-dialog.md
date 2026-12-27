---
name: confirm-button-panel-dialog
description: A control's data-confirm-content question asked in the panel's dialog via pgConfirmClick(): the three handlers, the button's label and look, the click resent after a yes, the fallback
---

## Which controls ask in the panel's dialog?
- Every control with `data-confirm-content` that one of three handlers of `assets/js/backend.src.js` serves: the click handler shared by links and buttons (after its bulk-action branch; "Delete" on Edit User, `submit_delete`), `.pg-list-table button.no-submit[data-confirm-content]` (a list row's button), and `.pg-job-btn` / `[data-pg-tool]` (the dashboard's jobs). All three call `window.pgConfirmClick(el, event)` (FU3, plan `first-use-dead-ends`).
- A list's bulk action ("Delete Selected" and its kin) keeps its own branch, which posts `document.form`. Scripts that call `confirm()` themselves are not served: a later sweep, screen by screen.
- A control whose own script asks its question and reads `data-confirm-content` for it is marked `no-submit`, or the shared handler asks first and the script asks again: the designer's design menu › Delete (`#sd-delete-style`, `edit_system_style.php`) asked twice, the first time with Delete focused, until #13119.

## What does the dialog show?
- A short first sentence ending in "?" (under 90 characters) is the title and the rest the line under it; otherwise the control's label is the title and the question the line (`pgConfirmQuestionParts()`).
- The main button reads the pressed control's own words: its text, an input's value, its aria-label or title, never "OK" (`pgConfirmButtonLabel()`). The text leaves icons out (`pgConfirmControlText()`): a Material Icons glyph is a word the font draws, and Edit Country's Delete read "deleteDelete" until #12946; an `aria-hidden` element is skipped too. "Cancel" (quiet) comes before it; before a cancellation it is "Do Not Cancel" (`cancellation-question-closing-button.md`).
- A delete is the soft rose `pg-button pg-button-danger`: `theme-danger` on the control, or a name or value with delete, remove, purge, erase or destroy (`pgConfirmButtonDeletes()`). Anything else gets `pg-button-fill`. `pgConfirm({look: 'a'})` draws these and no close button (Cancel and Esc close it, as the look says); without `look` it keeps the old `btn` buttons and the close button.
- `data-confirm-check-name`, `-label`, `-content`: a switch in the question, off (`-on`: on), and the question while it is on; a yes posts that name as 1.

## What happens after a yes or a no?
- The click is stopped while it asks. A yes waits for the dialog to close (`pgConfirm({afterClose: true})`: an open dialog keeps the page inert and `click()` on an inert control does nothing), then sends `el.click()` again, marked answered for that one click (`window.pgConfirmAnswered(el)`). So a submit button goes out with its name and value, the browser checks the form's fields after the yes as before, a link navigates and `data-confirm-action` still runs.
- A yes or Cancel pressed while the dialog is still opening waits for it to be shown, then closes it: Bootstrap ignores a `hide()` during the opening, which left the dialog open and a later Cancel read as yes.
- A no sends nothing and leaves nothing marked: a later Return or Ctrl+S asks again or posts a plain save. Ctrl+S while the question is open saves nothing behind it (`panel-save-shortcut-dialogs.md`).
- A form's own question (`data-pg-confirm`, a ticked box with `data-pg-confirm-ticked`) is asked on submit; a yes sends it again through `window.pgSubmitConfirmed()`: `requestSubmit(submitter)`, or without it (Safari before 16) `submit()` with the button's name and value in a hidden field and no `data-pg-confirmed` mark left behind (#12946).

## What if the panel's dialog is missing?
- Without `window.pgConfirm` the browser's `confirm()` answers at once and a no cancels the click, as before. `pgConfirm` without `pgUI` falls back to `confirm()` with the message, or the title when the message is empty.
