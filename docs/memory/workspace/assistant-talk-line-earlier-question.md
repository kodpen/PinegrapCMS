---
name: assistant-talk-line-earlier-question
description: Two questions in one request: what was asked before a line written while the assistant works is still answered, also where the Studio sent the first answer back because it proposed nothing
module: assistant_panel
---

## Is what was asked before the line still answered?
- Yes: the message that tells the line says so, and once a line was taken the Studio's `answer` tool asks for the whole answer in place of "one or two sentences on what the proposal changes" (`ws_talk_added_answer_tool()`).
- The Studio sends an answer without a proposal back once ("Nothing was proposed"). Its words are kept in the state (`answer_held`). A line told after that makes them `answer_before`, and `answer` gets a required `before`: `keep` puts them in front of the new words, `replaced` leaves them out. In words, with no tool call, they are kept unless the text says them again.
- Words that claim a change is done are not kept, as nothing was changed. Before, the first of two questions was lost in 11 of 11 pairs (#22714).
- A request that can make no further call (the model not reached, the allowance spent) is closed with the kept words (`ws_ai_apart_answered()`, `ws_ai_quota_close()`).
- A short answer that says a change is done is replaced by the proposal's own sentence only where no line was taken.

## How is it tested?
- `tests/workspace_request_steps_test.php`, the loop itself with a scripted model: a question then a question, a question then a change, a change then a question, two lines, a line in the last step.

Related: docs/memory/workspace/assistant-talk-line-while-working.md, docs/memory/workspace/assistant-talk-short-answer.md
