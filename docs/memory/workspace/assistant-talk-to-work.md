---
name: assistant-talk-to-work
description: From a talk to work (AA6): the assistants read the decisions, mark a message, make a task of a message's checklist item and ask an approval on a task; each written by the screen's own function
---

## Which functions write?
- A mark: `ws_message_mark()`. A checklist item made a task: the function behind `workspace.messages.item_task`. An approval: the function behind `workspace.approvals.create`.
- The asker's own rights are asked again when the card is applied, not only when it is proposed.

Related: docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/channel-memory-mark.md
