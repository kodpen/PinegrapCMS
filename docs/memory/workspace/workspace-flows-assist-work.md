---
name: workspace-flows-assist-work
description: Tasks with their parts, task notes, scheduled actions and drafted posts of a flow's assistant job: which level each asks, how several new tasks keep apart, "Open as a flow" on the work card
---

## What does it give beside changes, pictures and pages?
- `propose_task` (a whole task, its checklist, dates and labels), `add_task_note`, `propose_scheduled_action`, `draft_post`: the windows' own tools, in `includes/workspace/assist_work.php`, tests `tests/workspace_assist_work_test.php`. A document is a made file: `workspace-flows-assist-made.md`.
- They come by the instruction's words or `load_tools` (`-reading.md`), the groups `task`, `schedule`, `post`.

## Which level does each ask?
- A task and a note are the changes `task` and `task_note` create of the area "Workspace": a row on the work card at "Proposes", written at once at "Applies". The task stands in the report channel; without assignees it is the person's the flow runs for. One written at "Applies" has no Undo, as every new task of a channel.
- A scheduled action asks the area "Workspace" to propose and the person's right to build flows. Whatever the level, it waits on the card as a flow draft: only the person the flow runs for sees "Open as a flow" and publishes it on the canvas. "Approve all", the deciders and the end of the time never open it, and the second pair of eyes is not asked about it.
- A post's draft is written into the site at once, so only where "Blog and collection records" (a folder of article pages: "New page") is at "Applies", inside the box's hours, and with no second pair of eyes. Elsewhere the tool names `propose_record` or `propose_page`, whose post waits as a proposal.

## How is each counted?
- A task, a note and a scheduled action count in the box's most changes, a scheduled action from the moment it is asked for. A drafted post counts in "Made things a run".
- `config.posts` holds the drafted posts with their key: a step repeated or "Try again" writes none twice. The part "Made" shows them, to who may change the record with its name and "Open it", to others "A post".

## How do several new tasks of one job keep apart?
- A job proposes one new thing of a kind in one answer; tasks and their notes may be several, each by its name (`new`), as in a window, and records of a collection with `another` (`job-post-with-cover.md`).
- They have no record id yet, so a reply that corrects one replaces only the one of the same title, a note only the one on the same task (`ws_assist_work_name()`); a trial tells them apart the same way.
- Once made, a new record has an id while its item keeps 0: `ws_assist_change_item()` keeps the change under its item, so its row stays with its title, "Applied" and "Undo". It holds for every new record of a job (a product, a calendar event).

## What does a trial do?
- A task and a note are kept as trial proposals; the other tools do nothing and say so.

## How do the boxes after it read what it made?
- In items, titles and report: new records and bulk changes share an item of record 0: `ws_assist_work_items_each()` gives a row each, named, with the record made (one not made: its kind alone).

Related: docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/workspace-scheduled-draft-ai.md, docs/memory/workspace/workspace-ai-post-tools.md
