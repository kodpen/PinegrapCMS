---
name: agent-question-stack-server
description: agent_question_stack.php: the answer's line of an agent question (answer_line, result_message_id) and the open questions waiting for a reader (question_stack): shape, bound, stamp, cost
---

## What does an answer write?
- One system line in the question's own conversation (a discussion's in the discussion), "<name> answered: <question> — <answer>", wherever the answer is given: the box, the API's vote route, the stack all call `ws_poll_vote()`. `ws_agent_question_line_write()` runs after the votes and before the wake; its id goes into `ws_polls.result_message_id`.
- Once: only the call that settled the question (`ws_agent_question_settle()`, `closed_at = 0`) writes it; of four answers sent at the same moment one was taken. A settled answer cannot be changed.
- It is `kind = system`: no notice, push, webhook or unread count, no line on the Decisions tab, not in search, not on a guest's page. The asking agent is woken as before.
- `result_message_id` holds a poll's outcome for a person's poll and for an agent's poll from before step 11.0.214, the answer's line when `agent_question = 1`; the two never meet, as an agent question is never closed by `ws_poll_close()`.
- The question deleted: its line is deleted with it (`ws_agent_question_message_deleted()`), as the line repeats its words. Taken back: no line.

## What does a reader see?
- The stored words are in the language of who answered. `ws_message_payloads()` puts the line together again for each reader (`ws_agent_question_lines_map()`): their language, # tags by their rights. The question and the answer are each cut to 160 letters (`WS_QUESTION_LINE_TEXT`), a tag never in half; the payload has both whole.
- Payload `answer_line` (null on every other message): `poll_id`, `message_id`, `by` (id, name), `asker` (a sender, null for none), `question` (whole), `answer` (rows of `label`, `description`, `text`: the words on "Other", `picture`), `answered_at`.
- No column has an index on `result_message_id`: the map reads by `idx_open` (channel, `closed_at` within the lines' times), and only for a system line that names a person and holds a colon (`ws_agent_question_line_may_be()`): "joined" lines ask nothing.

## What is the stack?
- `ws_question_stack($viewer, $channel, $known)`: the open agent questions of the channel and of the discussions the reader is in, that ask the reader and that they may answer now, oldest first. Empty for a guest, a reader who may not write there, an archived channel, and in a discussion (its questions wait in the channel's stack).
- Shape: `stamp`, `total` (all that wait, counted to 100, `WS_QUESTION_STACK_COUNT`: the pager's figure), `more` (some are past the bound), `items` of `poll_id`, `message_id`, `channel_id`, `thread` (`id`, `title`, or null), `message` (the whole payload: `message.poll` as `ws_polls_map()` gives it, `message.sender` the asker). Bound: 20 (`WS_QUESTION_STACK_MAX`).
- `ws_channel_open` always gives it as `question_stack` (not with an earlier version open). `ws_sync` gives it only when the request carries `question_stack` = the stamp held ('' for none) and the stack moved; no key in the answer means unchanged. Asked on every look, since a discussion's question changes no message of the channel.
- Left out: answered, taken back, deleted, hidden by the reader for themselves, of an earlier version of the conversation.

## What does it cost?
- On 8,000 messages and 1,500 answered questions: the full stack 49 queries for 1 question as for 20. A look with nothing new is 4 queries where the questions name the reader, 5 where the owners are.
- `ws_question_asked_ids()` and `ws_polls_map()` share what several questions need through `$held` (places, owners, departments, who reads), one array a reading, never kept beyond it: a right changed later in the request is read again.
- Who is asked is decided for the reader alone (`ws_question_stack_asks()`), the same answer as `ws_question_asked_ids()`; `tests/workspace_agent_question_stack_test.php` lays the two side by side.
