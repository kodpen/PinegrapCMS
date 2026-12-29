---
name: request-fails-second-half-hunt
description: Bug hunt of background requests that fail or answer late in the Workspace's scripts, the image editor, the assistant, Day close and the classic checkout: what was mended, read clean and left
---

## What does the hunt cover?
- What the browser shows and keeps when a request of these scripts gets no answer, an error page, a refusal, or an answer that comes after the person moved on (2026-12-29, PR #23505). The first half, the site and the panel: docs/memory/ui/request-fails-silent-hunt.md.

## What was mended?
- Task drawer (`open()`): a task that came late was drawn over the task or the New task form opened after it; the typed words were gone. `self.asked` counts, only the last one is drawn.
- Task drawer (`save()`): the late answer of a new task closed the next New task form with its words. The drawer closes only while `self.fields` is the form that was saved.
- Discussion beside the channel: a late one took the open one's place, or opened over the channel gone to. `view.load()` counts; `close()` and `drop()` advance the count, `open()` calls `drop()`.
- A setting of the channel's menu: the answer opened the old channel again. In-channel callers use `reloadHere(id)`; `reloadChannels(id)` is only for going to a channel. The summary's save and Leave draw the centre only while their channel is open.
- Versions of a note and of a channel note: a late one was drawn as the picked one, and a failed one left the earlier one to be put back. The put back button waits until the picked one is read.
- Order of the sidebar's channels: a failed save left the new order on the screen. The last kept order goes back.
- The assistant's "Send as a document": a failed channel list was told as having no channel.
- Classic checkout, custom layouts (`check_installment()`): the last card's installments stayed after a failed or late answer. The rows go and the single payment is picked.

## What did it try and find clean?
- A task's status changed while another opens; channels opened in quick order.

## What did it only read, and find clean?
- `workspace.js`: `api()`, sync, channel tasks, My Tasks, planner, calendar, timeline, notes, record pickers, event form, scheduled message send and edit, agent questions, board moves.
- `workspace_*.js`: highlights, task time, labels, fields, cover and approval, page card, approvals, channel agents, note lock, groups and shares, status, memory, my calendar, calls, agent door, templates, flow quick, palette, acks.
- `pg_day_close.js`; the assistant's conversations, plans, questions, feedback, permission, post, note and draft windows, send, edit and command.
- Image editor: `post()`, `send()`, `sent()`, SVG save, versions (read, restore, delete, conflict), sizes, folders, export estimate, pages of a design, SVG import, fonts, colours, free photos, site files of pictures, stickers, sounds and videos: each counts its requests or says the failure, and the document stays.

## What was left, read but not tried?
- A failure leaves the grey lines or an empty place: hand a meeting over (`meetingTransfer()`), `openInbox()`, `showArchived()`, `showAudit()`, `scheduledMessagesList()`.
- No count of the requests: message search, the scheduled list, `refresh()` of `workspace_mail.js`.
- Says nothing: a variable of a flow (`ws_flow_variable_set`), `newFieldsLoad()`, `showEarlier()` of `pg_assistant_talk.js`, "Save as template" of the image editor, a data layer's rows (`dataLoad()`).
- Callers of `workspace_replies.js`, `workspace_assist.js` and `workspace_wtable_grid.js`; the image editor's language pictures, 3D drawings, clips and sounds on the canvas, uploads.

Tests: `moved_on_answer_test.php`.

Related: docs/memory/ui/panel-slow-connection-hunt.md, docs/memory/workspace/workspace-channel-sync-late-answer.md
