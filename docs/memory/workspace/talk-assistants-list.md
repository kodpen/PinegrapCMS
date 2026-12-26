---
name: talk-assistants-list
description: ws_talk_assistants(), the one list of the assistants a person can talk with: Pinegrap AI, Claude, each model assistant that passed its test; what stays a pair, what closes a talk
module: assistant_panel
---

## Which assistants can a person talk with?
- `ws_talk_assistants()` (`includes/workspace/access.php`): `ai`, `claude`, then `model:<id>` of every active model assistant with an application whose test holds, by handle. `ws_talk_assistant_on()` says whether one can be asked now; `ws_talk_assistant_known()` only that a talk may carry the tag (#21236).
- It is read by the Assistant column and its picker, the Workspace's group "Assistants", a note's question (`@`), the daily digest's "Written by", the Artifact Canvas's and the Studio's Assistant tab, the dashboard's Assistant card, the card that starts a flow (#21330, `model-assistant-canvases.md`). A new place that lists or checks a talk's assistants reads it too.
- `ws_talk_assistants_own()` is Pinegrap AI and Claude alone: the click features, a channel's "Remember" card.

## Who says a test was passed?
- `ws_model_test_passed($assistant, $part = '')` (`includes/workspace/model_test.php`), the one function asked. It reads the kept result of the ability test (`model-assistant-test.md`) and says no for one never tested.
- An empty `$assistant` asks "has any passed?". It is asked first on every panel page, so it must be cheap and must never run the test. Part `pictures`: whether it is shown pictures and the screen.

## What holds for a model assistant's talk?
- What holds for Claude's: its one person reads it, "May use assistants", the person's rights, the assistant's own application, asked anew at each step (`ws_request_talk_closed()`, `ws_talk_asker_reads()`). It needs no row on the channel's assistants; it is let into no other assistant's talk.
- An application that is not active answers for nobody: `ws_model_agent_missing()` says so.
- Two assistants of one provider have two talks; the limit of waiting questions is counted for each.
- What is meant for a model assistant never goes to another one: `pg_assistant_panel_pick()` gives its tag back, and the ask is refused.

## What happens when it can be asked no more?
- Removed, switched off or its test lost: the old talk stays in the list and opens to read, a sentence in the writing box's place says why (`ws_talk_closed_reason()`), no line, edit, reply or card's decision is taken. The talk names its assistant once, in the writing box's place (`ui/assistant-talk-drawing.md`). With no line yet the talk is not listed.

## What does it cost a panel page?
- The top bar's button asks `ws_talk_model_rows()` only while neither Pinegrap AI nor Claude is on (`pg_assistant_panel_models()`): one query once a test was passed.
- Counted on a sandbox with 0, 1 and 10 model assistants: the panel's frame asks no query more, passed or not; the Workspace and the column's opening ask one more once one has passed, the same for 1 and 10 (confirmed 2, 2026-12-26).

Related: docs/memory/workspace/assistant-that-answers.md, docs/memory/workspace/model-assistants.md, docs/memory/workspace/assistant-talk-overview.md
