---
name: pinegrap-ai-claude-parity-steps-2
description: Steps PP4-PP8 of plans/pinegrap-ai-claude-parity.md: writing in the store and content, writing in the Workspace, channel tools, model and gateway, the parity trial
---

## What does PP4 change?
- A write tool for each store and content family of the census, or a field of an existing one; `propose_change` stays for what the asker may not write.
- Each write passes the leave card (`workflow/decisions-made-product-234.md`). A delete, a campaign send or a refund asks every time.
- The design routes Claude has are checked against the Studio tools; a missing one gets a tool.

## What does PP5 change?
- Tasks: create, change status and assignee, close. Notes: write and change in place. Tables: a row. Flows: switch on or off, run. Plan items. Memory.
- Mail: a reply is drafted; sending asks every time.

## What does PP5c change?
- PP5a (#17272) and PP5b (#17286) landed, and `ws_ai_parity()` still names PP5 on four families: files, tasks, notes, plans. The register is the measure (PP1), so PP5 is not finished while it does.
- For each of the four: list the family's write routes Claude has beside Pinegrap AI's tools. Where every write has its tool the line is cleared, with the test. A write that is missing is added through the leave card, or named with the step that owes it.
- About 300 lines; more than that is split and said in the PR. After PP5b.

## What does PP5d change?
- Owner (2026-12-21, to the architect), after covers were put on the tester's tasks by hand: "pinegrap ai ve claude assistanı da bu şekilde görevlere arkaplan ekleme, görevi düzenleme gibi yeteneklere sahip olmalı. eksiği varsa ekleyelim".
- Pinegrap AI's `task` change kind writes title, description, status, priority, start and due date and assignees only (`workspace/pinegrap-ai-workspace-writes.md`). Added to it, each checked as its own route checks it: due time, estimate, labels, the board column, a checklist item added or ticked, the cover (a picture the task tags, 0 or -1).
- A file on a task has no route: an application posts it into a channel, writes the tag into the description by hand and calls the cover route (`workflow/human-tester-task-cover.md`). New: `POST /workspace/tasks/{id}/files` (a form part, `content_base64` up to 1 MB as a tool, or `file_id` of a file the owner may open), written as the drawer's "Add a file" writes it, with `cover` to choose it in the same call.
- Claude gets the route as a tool; Pinegrap AI a change kind `task_file` for a picture the conversation already holds (an attachment, a canvas it saved).
- Not here: drawing the picture (`change_canvas`); a task's file still shows in its channel as the drawer's does.
- The register's tasks line names no step after it; its writes join PP5c's test. About 600 lines. After PP5c.

## What does PP6 change?
- Messages: post in a channel the asker may post in, edit or delete its own, react, schedule.
- Pins (#17192): `pin_message` / `unpin_message` through `ws_channel_pin_message()`, only when the asking message asks and the asker may pin; the line names Pinegrap AI and the asker. The API's routes take a person's own session only, so the @Claude routine gets the same rule as a route of its key.
- The channel summary and topic through the channel's own save.
- Polls: given when the owner lifts `not_for.assistants`.

## What does PP7 change?
- Haiku 5.5 for every job for now (owner 2026-12-20). The site names the job as now; file parts reach the gateway (platform work).

## What does PP8 change?
- The same 20 requests to @Claude and @ai on dev before each release that changes either side: reading, writing, an image, a PDF, voice, a canvas, a live page, a pin, a permission it lacks. A failure of Pinegrap AI where Claude succeeds becomes an issue.
- Architect (2026-12-21): each request is asked twice, in the panel's Assistant column and in a Workspace channel, and passes only when the person can finish the work from the answer where it stands (a card that cannot be opened fails, #17206).
