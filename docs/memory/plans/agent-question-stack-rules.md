---
name: agent-question-stack-rules
description: Plan agent-question-stack, what holds for every step: the head band and a person's poll unchanged, the answer's line, no schema or API change, shared poll code, bundled sources
---

## What holds for every step?
- The head band of the channel is not changed. Neither are a person's poll, an approval, a checklist, Today's "Waiting for you" card and the bell.
- Only a poll with `agent_question` goes to the stack (`workspace/agent-questions.md`). Its box in the conversation stays as drawn today (`workspace/poll-agent-question-box.md`): the stack is a second place to give the same answer, by the same call (`ws_poll_vote`), under the same rules.
- One rule changes, by the owner's word: an answer writes a line into the question's conversation, "<name> answered" with the question and the answer. Architect's reading: wherever the answer is given, a system line and not a second decision; its id goes into `ws_polls.result_message_id`. It wakes nobody.
- No schema, no new right, no setting, no change to the Site API: the bar reads what the channel already gets (`briefing.catchup`, `open_items`, the pin, the open link).
- The dock's rows are the box's: `pollShape()`, `pollOptionText()`, `pollPictures()` are shared, never copied.
- Texts through `lang()`, Turkish by `tools/tr_add.php`. `assets/js/workspace.js` and `backend.src.css` are bundled sources: no `.min` file in a PR. Each step reads the held functions and rule blocks of the two files before it starts (`workflow/held-file-bundled-sources.md`).

Related: docs/memory/plans/agent-question-stack.md, docs/memory/workspace/agent-questions.md, docs/memory/workflow/held-file-bundled-sources.md
