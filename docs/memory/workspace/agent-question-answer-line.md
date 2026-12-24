---
name: agent-question-answer-line
description: An answered agent question writes one quiet system line "<name> answered" at the end of its conversation: when, once, its words, its data, what it does not wake or count
---

## What does an answer write into the conversation?
- One system line at the end of the question's conversation, wherever the answer was given: who answered, the question and the answer. Its id is `ws_polls.result_message_id`.
- It rings nobody, wakes no agent and is not counted as unread. A person's poll writes what it wrote before.

Related: docs/memory/workspace/poll-agent-question.md, docs/memory/workspace/poll-agent-question-box.md
