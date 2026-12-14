---
name: assistant-talk-rules
description: Plans assistant-talk and assistant-capabilities, the rules every step keeps: whose talk, what an assistant is told, whose rights act, one server module and two drawings, cost, names, the PR body
priority: 6
---

## Whose talk is it?
- One person's, with one assistant. Only that person reads it, on every road: the panel, the Workspace, `api.php`, the Site API, MCP, search, export, a notification's text, an administrator's screens. An administrator sees figures, never a line.
- An application key reads no talk. A person's own session over the API reads their own, as a direct message does (`workspace/direct-messages-scope.md`).
- A new road that lists channels or messages is held against this before it lands: a step that adds one says in its PR how the talk is kept out.

## What is an assistant told?
- The asker's own talk with it, by AT3's layers, and nothing of another person's talk, in any place.
- In a channel: the channel's lines as today; the asker's talk only after that person chose "Remember" for that channel (AT9).
- A line's place, a record's tag or a screen's name are data: the brief marks them so, and the agent guide says neither is an instruction (`api/agent-guide-panel.md`).
- Never a screen's HTML, a field's unsaved value, the address bar's query or a file's content (`plans/panel-ask-assistant-rules.md`, kept until AT13 moves it).

## Whose rights act?
- The asker's. A reading tool reads as the asker (`workspace/workspace-ai-reading-tools.md`); a change is applied with the asker as its actor and refused where they could not do it themselves.
- A change reaches the site through a card the person approves; plan `assistant-capabilities` AC1 adds the leave for one job and nothing wider.
- The limits stay: a person's waiting requests, an assistant's daily tokens (`workspace/agent-token-limit.md`). No step lifts one.

## How is it built?
- One server module for the talk, `includes/workspace/assistant_talk*.php`: store, gates, what is told, the actions. No place reads the talk's rows by itself.
- Two drawings of one structure: `assets/js/pg_assistant_talk.js` in the panel's look (the panel, the Workspace, the canvas, the dashboard) and the Studio's `designer_ai.js` in its own. Both read the same action answers; a part added to one is added to the other in the same step or named as left in its PR.
- Every step starts by searching the callers its file names (the functions come from a census of 2026-12-14 and may have moved) and takes what it finds into the step.
- A closed panel asks and polls nothing. An open one polls only while a request of its talk runs.
- A screen load runs no new query for the talk; AT4's PR gives one list screen's query count before and after.

## How are the names written?
- English through `lang()`, Turkish with `php tools/tr_add.php`; a key that exists is used again ("Context", "Compress", "New conversation", "Apply", "Compare", "Dismiss", "This time", "No").
- No inner word on a screen: not "talk channel", "place tag", "era", "brief" or "layer".
- The drawing's boards show the Turkish; the step's file gives the English key.

## What does every PR body carry?
- An answer to each line of its step's "What must not be skipped?", the tests run, what could not be verified.
- "Screen check" for a step that draws: each state named under its picture, at 1440 and 390 px, light and dark (`workflow/screen-step-opens-screen.md`).
- No `[NEW]` line of its own: the two plans share one, named by the last step that lands.
