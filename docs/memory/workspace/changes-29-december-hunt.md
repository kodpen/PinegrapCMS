---
name: changes-29-december-hunt
description: The Workspace, panel and designer changes of 29 December 2026 walked together - which pairs were tried in the browser, what was fixed, read clean and left
---

## What does this hunt cover?
- The Workspace, panel screen and visual designer changes that landed after 2026-12-28 20:00 UTC or stood ready to land, two at a time, where they share a screen, a rule, a text or a record (PR #23274). The sandbox carried the open merge trains.

## Which pairs had a fault, and what is the rule now?
- Label picker × two people on one task: ticking a label sends the change alone, so a label a colleague gave meanwhile stays.
- Canvas picture × board card and "Files": a card asked for the picture before the canvas was drawn and kept the white answer; the address now changes once the picture is there (`platform/panel-picture-change-stamp.md`, #23258).
- Undo of a new task × handing over and repeating: a task handed over or made to repeat since is kept (`undo-new-task-note-event.md`).
- Fields that follow their row × Shipping Method: the Base Rate box stood outside a grid row and kept its own width (`ui/look-field-row-width.md`).
- Button names × Turkish texts that quote them: seven sentences named a button by another word than the screen; `tests/turkish_quoted_buttons_test.php` compares them (`core/panel-turkish-terms-2.md`).

## Which faults were left as issues?
- #23292: a pasted table's window × the button that waits for a change. `workspace_editor.js` was held by another PR; the mend named there was tried on the sandbox.
- #23290: the drawer of a new product or product group draws its fields with no space between them. `workspace.js` was held.

## Which pairs were tried in the browser and are clean?
- About 160 panel and Workspace screens with the Assistant column open, for overflow and console errors.
- The writing box's lists, quotes and pastes; the task form with two people; a Data table's drawer with two people at once.
- A 38-page design template made the site's design × links to the sign-in page: all pages as a guest at 1440 light and 390 dark, no overflow, no unfilled word, no script error.
- A designed page's comment form × the designed sign-in page: wrong and right password, the way back to the form, posting, "stop notifying".
- Names in the order of the reader's country × people pickers, the @ list and six screens.

## Which were only read in the code?
- A flow variable's private mark × words that come from outside; a list read once × its paging; a channel's settings saved by two people; undo of a calendar event. All consistent.

## Which were not walked?
- The palette's lists × a loop area hidden while empty; a renamed Data table question × the assistant that fills check boxes; the code editor's completion × the other editors.
