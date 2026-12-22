---
name: workspace-flows-list-form-redraw
description: Flows, List view (phone): the open box's form is drawn again in its place after a change (drawOutlineForm(), issue #17828, PR #17849); drawSettings(true) for the side card alone; what is kept
---

## Which function draws a box's form again after a change?
- `drawSettings()` (`assets/js/workspace_flow.js`), called by every field that adds, removes, shows or hides another: the card over the canvas, and in the List view the open box's form (`drawOutlineForm()`). A field never asks which view is shown.
- `drawSettings(true)` draws the card alone: beside a `drawOutline()` (`drawAll()`, `changed()`, `select()`), which draws the form itself, and for a list of runs that arrives later, which must not draw a form being written in.
- The form outside the editor (`state.form`, `workspace-flows-box-form.md`) draws itself, as before.

## What was the symptom?
- "Add an arm" of a Split box or "Set to" of a Set a variable box changed the draft and the box's line, but the open form in the List view stayed as it was until the box was closed and opened. `drawSettings()` drew the side card only.

## What does the form keep when it is drawn again?
- Its place in the list and the scroll: only the `.wsf-form` is replaced.
- The focus: the control asked for (`state.refocus`, set before `drawSettings()`), else the control it was on, found by its `data-refocus`, else by its type and label (`controlName()`), without a scroll. A control that went leaves it to the box's heading (`outline-open-<id>`).
- In a text field the letters typed and the caret; a fold (`<details>`) opened stays open.
- An open value list or help window closes, and a try's answer goes, as they told of the form before.

## When is a form not drawn again?
- A field that tells its change as it is left (a date or time typed, `change` on blur): drawn then, the control pressed next is gone and the letters typed after it are lost. The Wait box's time of day draws only the amount's field again (`amountField()` in `delayFields()`), so its calendar stays too.
- After `changed(true)` the focus is asked for just before the `drawSettings()` that follows it, or the first drawing uses it up (a Split arm or an AI class removed on the canvas dropped the focus to the page).

## Where is it tested?
- `tests/workspace_flows_list_form_redraw_test.php` (Node), and the harness scenario "the List view's open form follows a change" (`workspace-flows-canvas-harness.md`), by hand.

Related: docs/memory/workspace/workspace-flows-canvas.md, docs/memory/workspace/workspace-flows-side-panel.md, docs/memory/workspace/workspace-flows-editor-phone-bar.md
