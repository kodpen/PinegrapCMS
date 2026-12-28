---
name: assistant-task-made-cards
description: What an assistant draws on a task (picture, canvas, free photos, video, document, live page): the file joins the task's Files, whose right it needs, the cards under the run, what ends without a file
---

## What can be drawn on a task, and where does the file lie?
- A picture, a canvas (with free photos), a video, a document and a live page, by Pinegrap AI and by Claude (Claude makes no video anywhere, `../api/api-makes-media.md`).
- Architect (2026-12-25): a task's files go to the task's own attachments. Each joins as one a person adds (`ws_task_file_add()`, `workspace-task-files-adding.md`): posted in the task's channel as the assistant's with the task's tag, tagged at the end of the description, so "Files", the cover, the API, search and notices take it as any other.
- A document is no file: it stays in the request's work file and stands as a card.
- What is asked for in a note stands in the asker's own talk: `assistant-note-made-cards.md`.

## Whose right is it?
- The asker's: they may change the task and post in its channel, the assistant is allowed there, and the tag fits the description (`ws_ai_task_add_refusal()`). Asked when it is requested and again when the file is kept.
- A task in no channel takes no file, as from a person; a document can still be written there.
- A canvas or a live page already in the channel is read and changed by an asker who may post there (`ws_ai_task_drawing_place()`).

## What if the right is lost, or the task is closed or deleted, while it is drawn?
- What an open tab still has to draw is no file yet: only a piece on the asker's list with its document (`assistant-background-pieces.md`, member `task`). A right lost, an archived channel, a deleted task or a stopped run ends it, and the run says "The video was not attached to the task: ..." with the reason. Nothing is left behind.
- A task marked done meanwhile still takes the file, as it takes a person's.
- Two tabs that finish one piece attach one file (`ws_ai_task_piece_claim()`); two files that arrive together keep both tags (`ws_task_file_tag()` waits on a lock).

## What stands under the run, and who sees it?
- The Assistant's own cards (`ws_ai_made_of()`, `pgAssistantCards.made()`), for whoever may see the task: "Edit in Artifact Canvas" and a canvas's "Open" follow the reader's right on the file, "Draw again" is the asker's (a new run, by a run's own checks, on an open task).
- A live page is the channel's page card and runs for whoever reads the channel. Somebody on the task who does not read its channel gets no card of a file and reads a sentence.
- A guest of a shared channel reads the assistant's post there as any other: the file, and "Task" with no title.
- The drawer asks again while something is drawn (`drawing` of the runs), changes only the cards that changed, and draws the page anew when a file joined; the instruction and the words being written stay.

## Which routes does Claude use?
- `POST /workspace/claude/requests/{id}/picture`, `/canvas`, `/document`, `/page` (make, read, edit; also for a note) and `GET .../canvas-photos`. The channel's own routes refuse a task's request: Claude's key writes there only under a request's message.

## Which faults were met on the way?
- "Files" named a channel's file "File" to a basic member who reads the channel and opens it by its address: every tag asks the file's own gate ([[workspace-file-by-number]]); the description's tags follow.
- The part "Assistant" was hidden on a task nobody handed over: an answer asked for in a note, or after "Take back", now shows.

Code: `includes/workspace/assistant_task_cards.php`; it and `assistant_channel_cards.php` do not come with `bootstrap.php`: a caller runs `ws_ai_cards_load()` first (`tests/assistant_cards_load_test.php` finds one that does not). Tests: `tests/assistant_task_cards_test.php`.

## Does the next request hear of a document written before?
- Yes: the brief gives the newest two written on the task (`ws_ai_earlier_documents()`), the newest up to 4,000 characters, the older by its start. A document stands on its card alone, so "make it shorter" had no text to work from.

Related: assistant-channel-made-cards.md, assistant-task-note-proposals.md, agent-tasks.md, ../plans/assistant-windows-same-tools.md
