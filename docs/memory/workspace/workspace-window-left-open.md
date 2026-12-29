---
name: workspace-window-left-open
description: A Workspace task, plan item or channel window left open while a colleague changes the same thing: its save writes only what was changed in it; a task finished by two at once is told once (#22971)
---

## What does the save of a Workspace window left open write?
- What the person changed in it. A colleague's new due date, person, checklist line or topic stays.
- The open task page: every chip saves the whole hidden form, so it sends the values it opened with as `was`, and `ws_task_form_request()` keeps the changed fields alone.
- "Add to the plan" on an existing item: `was` too; `ws_event_form_request()` lays the changed fields over the stored item. The two days, the hours with "All day", and the scope with its department each go together.
- Channel settings: `changedValues()` in `workspace.js` sends only the changed fields, because `ws_channel_update()` takes a part. The customer's type and number go together.
- A new window that saves a stored thing whole takes one of these ways.

## And lists?
- People and tagged records are laid over the stored list (`ws_form_list()`, pure): what was added goes in, what was taken out goes, the rest stays.
- A plan item given another scope starts its list of people anew.

## What if both changed the same field?
- The last save wins. Nobody is asked.

## What of the API and the assistants?
- They send no `was`: a request is taken as it is written.
- A repeat goes along with a changed date, because the date moves its series.

## Why was a task told finished twice?
- Two people pressing Done in the same moment each wrote "completed", rang the flows and sent the webhook.
- `ws_task_set_status()` moves the task only out of the status it was read in; the one who comes second writes nothing (`ws_task_status_moved()`). A task moved elsewhere meanwhile is moved on from there.

Tests: `workspace_form_left_open_test.php`, `workspace_plan_form_left_open_test.php`, `workspace_channel_settings_left_open_test.php`, `workspace_task_finished_once_test.php`.

Related: docs/memory/core/form-left-open-hunt.md, docs/memory/workspace/workspace-task-read-saves.md, docs/memory/workspace/workspace-plan-drawers-look.md
