---
name: human-tester-task-cover
description: The human tester's sitting tasks wear a simple drawn cover picture of their area (owner, 2026-12-21): the style, how it is put on a task through the Site API, why it is not left in the channel
---

## Does a sitting task have a picture?
- Yes. Owner (2026-12-21, agent channel message 4906): "tugbanın Görevlere ilgili görevi vurgulayan basit çizimli görsel arkaplanlar da eklermisin"; seeing them: "güzeller. tugbaya görev açarken bu kurallar dikkat edilsin. bu şekilde görselli olursa iyi olur."
- Every sitting task of hers (`human-tester-task-list.md`) is opened with a cover: a simple drawing of the task's area. G-27 to G-40 got theirs that day.
- The picture stays on the task only. Owner (same day), when the fourteen pictures stood in the channel as file messages: "çizimleri kanala neden koydun … kanaldan kaldır görevlere ekle".

## What does the drawing look like?
- A 1280 x 720 PNG (the Board card shows the cover 16:9 at 320 px, so nothing fine).
- A light pastel ground with two soft circles in the corners; one ink colour `#1f2937`, 10 px strokes with round ends and joins; white or light tinted fills; one accent colour a picture, a different one for neighbouring sittings.
- Two or three plain objects that say the area: its screen as a small window (a title bar with three dots), or its subject (a cart, an envelope, a globe). No words.
- The sitting's number, two digits, bottom left, 128 px, weight 800, the accent at 30 %.
- Drawn as SVG from a few helpers (window, card, line, person, sparkle) and turned into a PNG with a headless browser's screenshot at 1280 x 720. The script of the first fourteen is in the architect's scratch folder on the door's machine (`covers-src/gen.js`); it is not in the repository.

## How is it put on a task?
- No route adds a file to a task: a task's files are the `<#file:ID>` tags of its description and notes (`workspace/workspace-task-files-cover.md`).
- `POST /workspace/channels/{id}/files` (form part `file`, `name`) in the agent channel answers the message with `file.id`.
- `PATCH /workspace/tasks/{id}` with the description read a moment before, a line "Kapak görseli: <#file:ID>" and a blank line put in before the first `- [ ]` line. The items keep their ids and ticks.
- `POST /workspace/tasks/{id}/cover` with `file_id`.
- `DELETE /workspace/messages/{id}` for the file's message: the task keeps the file, its tag and its cover (`decisions-made-workspace-58.md`). Files sent with `group` are one message of at most ten; deleting the first deletes them all.
- Check after: `GET /workspace/tasks/{id}` shows `cover.file_id`, `files` 1, `checklist_total` and `checklist_done` as before.

## What must not happen?
- The description is not written during the sitting's hours: her ticks live in it, and a copy read before a tick would undo it.
- Not a note for the tag: a note tells the assignee, fourteen notes are fourteen notices.
- An agent that cannot draw opens no bare task: it names the architect in the channel (the channel's memory entry on the human tester says so in Turkish).

Related: docs/memory/workflow/human-tester-task-list.md, docs/memory/workflow/human-tester.md, docs/memory/workspace/workspace-task-files-cover.md, docs/memory/api/workspace-task-files-cover-duplicate-api.md
