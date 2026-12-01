---
name: first-use-dead-ends-steps-2
description: Plan first-use-dead-ends, step FU3: a button's data-confirm-content question is asked in the panel's own confirm dialog, not the browser's; which handlers, the delete's look, what stays for later
---

## Where is the plan?
- `first-use-dead-ends.md`. The dialog: `ui/look-sheet-dialogs.md` ("What does a confirm look like?"), drawn by `window.pgConfirm` (`backend.src.js`).

## FU3: what is wrong today?
- A list's bulk action ("Delete Selected" and its kin) asks in the panel's own dialog. A single record's button asks in the browser's: "Delete" on Edit User (`data-confirm-content`, name `submit_delete`) and every button like it open a grey system box with "OK", in the browser's language, outside the look; where the browser shows no such box (an embedded view) the button does nothing.

## FU3: what does the step do?
- The three places of `backend.src.js` that answer `data-confirm-content` with `confirm()` ask through `pgConfirm` instead: the click handler shared by links and buttons (after its bulk-action branch), `.pg-list-table button.no-submit[data-confirm-content]`, and `.pg-job-btn` / `[data-pg-tool]`.
- The question is the dialog's title or its line as the look says; the main button names the act with the pressed button's own label, never "OK"; a delete (`theme-danger`, or a name or value that deletes) is the soft rose button, anything else the filled one. "Cancel" comes before it.
- After a yes the form goes out as if the button had been pressed: its name and value are sent (`requestSubmit(button)`, a hidden field where that is missing), `data-confirm-action` and the link case keep what they do. After a no nothing is sent and nothing stays armed for a later Return or Ctrl+S.
- When the question is asked stays as today: on click, before the browser checks the form's fields (`pgConfirmForm` keeps its own order).
- Without `pgConfirm` on the page the browser's box stays as the fallback.

## FU3: what is not in it?
- The scripts that call `confirm()` themselves (about 140 lines in screens and modules): a later sweep, screen by screen, each with its own screen check.
- The texts of the questions.

## FU3: tests and screen check
- Pure parts where the handler has any (the variant by button, the main button's label); `php tools/build_js.php` to try, the bundles checked out again.
- Sandbox: Edit User "Delete" (yes and no, then Return in a field after a no), one list row's button, one job button, a link with `data-confirm-content`; a form with a required field left empty; 1,440 and 390 px, light and dark. Memory: a file under `ui/` naming the three handlers and the fallback.

Related: docs/memory/plans/first-use-dead-ends.md, docs/memory/ui/look-sheet-dialogs.md
