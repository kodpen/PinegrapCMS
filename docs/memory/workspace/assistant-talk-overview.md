---
name: assistant-talk-overview
description: Start file of the assistant talk: one private talk between a person and an assistant in every place that has one; the decisions, which file holds each part, what was left out
---

## What is it?
- A person has one private talk with each assistant (Pinegrap AI, Claude). The panel's docked Assistant column, the Studio's and the Artifact Canvas's Assistant tab, the Workspace's group "Assistants" and the dashboard's Assistant card show that same talk.
- In it the assistant reads and proposes with the asker's rights, applies a job's steps under a leave, knows the screen it is asked on, changes the open canvas, and makes pictures, designs, videos and documents to open, download, save or send. Built in 2026.11.0 (#15467 to #15939).

## Which decisions bind it?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): one talk, private to its person; a docked column in the panel; no conversation for each page in the Studio; New conversation resets the memory and deletes nothing; a channel asks once before it remembers.
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): leave for one job, what cannot be undone always asks; steps go straight onto the open canvas as undo steps; the right "May use assistants"; "Use by person" shows figures only; the server draws a piece where it can, else an open panel tab.
- Owner (2026-12-14, `workflow/decisions-made-schema-67.md`; 2026-12-15, `-72.md`): kept in the Workspace's tables, a channel of kind `assistant`.
- Architect (2026-12-14): the first assistants are Pinegrap AI and Claude; one assistant does the whole job itself.
- The rules every change keeps: `assistant-talk-rules.md`.

## Which file holds what?
- The store, gates and readers that leave it out: `assistant-talk-server.md`. Asking, the answer, a line's place: `assistant-talk-ask.md`. What is told, Compress, New conversation, Context: `assistant-talk-told.md`; the screen: `assistant-screen-block.md`.
- A line's bar, reactions, Reply: `assistant-talk-line-bar.md`; Edit: `assistant-talk-line-edit.md`.
- The Workspace's group and screen: `assistant-talk-workspace-screen.md`. A channel's "Remember" card: `assistant-talk-channel-consent.md`.
- The panel's column: `ui/assistant-panel.md` (states and actions `-talk.md`, Context row and commands `-context.md`, cards and picker `-cards.md`, "Apply all" `-cards-all.md`, what a screen names `-screen.md`); the writing box: `ui/assistant-writing-box.md`; the dashboard's field: `ui/dashboard-v2-ai-card-ask.md`.
- The Studio's tab: `designer/assistant-page-conversation.md`; a page's design asked in a talk: `designer/assistant-talk-page-design.md`.
- The Artifact Canvas's tab: `ui/image-editor-assistant.md`, its steps `ui/image-editor-assistant-steps.md`; the outline and `change_canvas`: `assistant-talk-canvas.md`.
- Leave for a job: `assistant-job-leave.md`. What it makes: a picture `assistant-picture-card.md`, a video and a document `assistant-result-cards.md`, a design and Download `assistant-design-card.md`; drawn in the background: `assistant-background-pieces.md`. In a channel: `assistant-channel-made-cards.md`; on a task: `assistant-task-made-cards.md`; from a note: `assistant-note-made-cards.md`.
- On Design examples: `ui/look-design-examples-talk.md`.
- The right: `core/assistant-right.md`; "Use by person": `assistant-use-by-person.md`. The drawing: `ui/assistant-talk-drawing.md`.

## What was left out?
- An application or model assistant, a talk of three, a delete of the history; for Claude, a video.
- Link buttons in the Studio's tab; a question's options as buttons; an API route that opens a person's own talk to their session; a sweep of the request files under `data/assistant_talk/`.

## How is a part added?
- Server: a file `includes/workspace/assistant_talk_<part>.php`, a tool offered only in a talk, what it makes named in the request's work file and given to the answer by `ws_talk_extras()`.
- Screen: a card drawn by `assets/js/pg_assistant_cards.js` in every holder; a test `tests/assistant_<part>_test.php`; its memory file in this list.
