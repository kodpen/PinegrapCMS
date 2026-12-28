---
name: assistant-windows-list
description: The one list of the windows a person asks an assistant in and the tool groups each offers, for Pinegrap AI and for Claude; a missing group is a row with its reason; what the test finds
---

## Where can a person ask an assistant, and what can it do there?
- Owner (2026-12-24, `plans/flow-draft-in-assistant.md`): "asistan penceresi aslında tek tip sadece kanaldaki direkt mesaj alanı farklı o da ekranı görmesi vs. gereksiz olacağı için ancak asistanın diğer kabiliyetleri genel olarak ortak olmalı"
- So the assistant is one: a tool group is offered in every window, and a window that lacks one has a row with the reason in the list.
- The list is code, `includes/workspace/assistant_windows.php`, and `tests/assistant_windows_test.php` holds it against what each window is really given.

## Which windows are there?
- `ws_assistant_windows()`: the Assistant column of the panel, the dashboard's box, the column on the Workspace, the Artifact Canvas's Assistant tab, the Studio's Assistant tab, a channel (a discussion and a direct message too), a task, a note.
- They start six kinds of request (`ws_assistant_window_kinds()`): `talk` (the first three), `canvas`, `studio`, `channel`, `task`, `note`. Windows of one kind have the same tools.
- `ws_assistant_window_starters()` names every function that writes a request, with its kinds or why nobody asks it in a window (a flow's job, the digest, an agent's wake).
- A seventh kind, `job`, is a flow's assistant box: no window, but held to the same list (`workspace-flows-assist-reading.md`); `ws_assist_job_begin()` starts it.

## How is a missing ability written?
- `ws_assistant_abilities()` sorts every tool into an ability. A kind lists only what it lacks: `left_out: <reason>` where the window has nothing for it, `owed: <reason>` where a person misses it.
- Left out: the look at the screen (the panel, the Workspace and the Studio have it; filling fields the panel and Workspace alone) and the open canvas where none is behind the window; the person's own plans (but in the Studio, whose tab shows that talk), a message to Kodpen and the talk's earlier lines outside their own talk, because others read the answer there (`assistant-answer-readers.md`).
- The Studio: the person's own plans `assistant-studio-own-plans.md`; what it reads and proposes: `assistant-studio-records.md`; what it makes: `assistant-studio-made-cards.md`. `ask_page_design` is left out where the page tools themselves are given: a channel, a task and a note (`assistant-page-proposal-place.md`). What a task draws: `assistant-task-made-cards.md`; what a note's request draws: `assistant-note-made-cards.md`; what both propose: `assistant-task-note-proposals.md`.

## What does the test find?
- A new place of `ws_talk_place_origins()`, a new function that writes into `ws_ai_requests`, a new tool, and a window that is given more or less than its lines say.
- Claude's half goes through the Site API, the same from every window; the routes that serve some windows alone are `ws_assistant_claude_routes()`, checked against their handlers.

## How do I close an owed line?
- The list is the last gate of `ws_ai_request_tools()` (a step's tools and what `load_tools` brings), and `ws_ai_tool_run()` refuses what the window lacks (`ws_assistant_window_refuses()`), so a tool called by name without being offered does not run.
- Open the gate in `ws_ai_tools()`, see that the tool's own branch of `ws_ai_tool_run()` takes such a request, and delete the line: the test is red until the first and the last agree.

Related: assistant-permission-card.md, assistant-talk-overview.md, workspace-ai-step-size.md, pinegrap-ai-parity-register.md
