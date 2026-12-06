---
name: workspace-api-catch-up-rest
description: Plan workspace-api-catch-up, the chain GO1 to GO11: mail fields and reminders, a table's card, office files as cells, canvas groups, .pptx and animation, small reads
---

## GO1: mail conversations (`api_mail.php`)
- `priority`, `source` and the resolve-by time on `WorkspaceMailConversation` and its update; "Remind me later" with the time on the object; `remind_days` on reply and send; "I am away" read and set (the person's own).

## GO2: tables and the agent channel
- `workspace.tables.create` takes `starter` and `samples` and may post the table's card; a route posts "Show in the channel"; a column's `position` on its update; `agent_channel` set on a channel's create and update (`ws_agent_channel_set()`).

## GO3: office files read
- New `api_office_files.php`: a posted spreadsheet read as cells (sheet, range), a document as paragraphs, a presentation as slides, through the reader `ws_file_office` uses. Today an agent gets only base64 bytes up to 1 MB.

## GO4: office files written
- Cells and paragraphs changed (`ws_file_office_save`), a copy made, a new spreadsheet or document made in a channel; `dry_run`.

## GO5: the canvas
- Ops `group` and `ungroup` on `workspace.messages.canvas.edit`, `grp` in the read; a scene renamed and reordered; `pptx` as a format of `workspace.messages.canvas.save`. Each op in the route, `canvas_ai.php` and the read (`workspace/agent-canvas-overview.md`).

## GO6: small reads and the person's writes
- "Mark all as read"; `notices` on `WorkspaceChannel` and `tool_notices` in the sync; my highlights listed across channels; my meeting link's writes; "Remove preview" on the person's own message. The writes are the person's own: `'mcp' => false`.

## GO7: notes
- "Copy to my notes"; a note sent or downloaded as Word; the "posters may edit" switch.

## GO8: more of mail
- A reply sent later with its time, read and cancelled; a sender blocked and the block list read; the person's own signature read and set (the person's own).

## GO9: the canvas, files and ready content
- A design file (`.pptx`) opened as a canvas; the icon op takes Tabler names beside Bootstrap Icons; the site's colours and text styles are read; a stock photo placed from Unsplash or Openverse where the site is connected, with its credit line.

## GO10 and GO11: canvas animation
- GO10: keys on a layer and a group's motion as ops, and in the read. GO11: "Follow", "Attach to" and "Detach sound". Each op in the route, `canvas_ai.php` and the read.

## What was found covered?
- Channel notes, share links, general memory, person status, quiet hours, highlights on a message, link previews, file groups, polls, the Activity tab, canvas data layers, / commands, my calendar, data grid cells: routes exist, checked in the code.

Related: docs/memory/plans/workspace-api-catch-up.md, docs/memory/api/channel-api-not-built.md
