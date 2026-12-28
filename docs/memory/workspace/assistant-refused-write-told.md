---
name: assistant-refused-write-told
description: A refused tool that writes at once (a note, voice message, document, picture, video, memory, channel message) holds the answer back; a claim that stays gets a plain line (#22589)
---

## What happens when such a tool is refused?
- The answer written in the same turn is not sent (`ws_ai_holds_answer()`): the model reads the refusal and answers again. Arguments that are no JSON hold too, and `fill_screen` that left fields out (`not_written`).
- Before, only proposing, page and canvas tools held: "I sent the voice message" stood in the channel and nothing was sent.

## Which tools?
- Every tool of `ws_assistant_abilities()` or of a job's table (`ws_assist_trial_tool_kinds()`) that does not only read, ask or end the request: `ws_ai_tool_writes()` in `includes/workspace/ai_writes_at_once.php`. A new tool holds without being named anywhere; one that only reads has a name beginning with `read_`, `find_`, `list_`, `search_`, `look_`, `view_`, `load_` or `match_`.

## What if the model claims it all the same?
- `$state['writes']` keeps each such call as refused until one of its kind succeeds. After the refusal was read the answer goes out: where it claims the work, one plain line stands with it ("No voice message was sent."); where it says openly that it was not done, it is left as it is.
- In a job (the Site keeper too) the line comes first, as a list keeps the first two sentences of an answer.
- One of two calls refused and the other done: the answer waits once, and no line comes. A refusal mended in a later step: no line.
- Read in Turkish and English, a clause at a time; a new such tool needs its family in `ws_ai_write_acts()`, or `tests/workspace_ai_writes_at_once_test.php` fails. The line is true whenever it comes, so its words may be wide.
- Not seen: a claim in another language; a claim with no such call at all; a page or a proposal, which have their own lines (`assistant-answer-counts.md`).
- "Nothing to do" (the message is pinned already) is no refusal.

Related: workspace-ai-turn-calls.md, assistant-done-claim.md
