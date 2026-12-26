---
name: assistant-panel-task-card
description: A task an assistant proposes in a talk (propose_task): its card under the answer, Open the task and Dismiss through the channel's own actions (#17246, #17290)
module: assistant_panel
---

## What does the card show?
- One card per `ws_ai_drafts` row of the answer (a plain task; one with steps, labels or more is a change card: `workspace/assistant-whole-task.md`), built by `ws_talk_task_card()` (`includes/workspace/assistant_talk_cards.php`) from `ws_claude_drafts_map()`, in a change card's shape: "Task: <title>", rows People, Due date, Priority (not when normal), then its words.
- Waiting, for who may post in the talk: "Open the task" (fill, the card's open button) and Dismiss. Opened: "Opened as T-12 by Zehra · Open the task" linking `workspace_tasks.php?task=`. Dismissed: "Dismissed by Zehra". An arrow opens a decided one to read (`workspace/assistant-asking-cards.md`). Accepted with no task yet: "Being applied…".

## How is it decided?
- Its id is the string `task:<draft id>` (`WS_TALK_TASK_CARD`), so `ws_talk_bulk_takes()` never counts it: "Apply all" and "Dismiss all" leave it, and `ws_talk_decide_all()` keeps it in the answer's list (`ws_talk_answer_task_cards()`).
- `assistant_talk_decide` with that id: `ws_talk_task_decide()` refuses a proposal not made in the person's own talk, then runs the channel's `ws_ai_draft_accept` (decision `open`) or `ws_ai_draft_dismiss` through `ws_handle_action()` (`ws_talk_task_actions()`). Nothing is written by the talk itself.
- Opening posts the channel's task line under the answer; the talk does not draw it (no words), the card's line says it.

## Why?
- Before #17290 (issue #17246) `propose_task` was offered in a talk and kept its row, but no screen of the talk drew it: the task could not be opened or dismissed anywhere.

## Tests?
- `tests/assistant_talk_task_card_test.php`.

Related: docs/memory/workspace/assistant-answer-census.md, docs/memory/workspace/claude-draft-decide-once.md, docs/memory/ui/assistant-panel-flow-draft-card.md
