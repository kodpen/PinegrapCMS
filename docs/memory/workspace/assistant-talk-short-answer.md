---
name: assistant-talk-short-answer
description: The short answer of one or two sentences under a line written while the assistant works: a small call of the model with no tools, its limits, where it is kept, how it is drawn
module: assistant_panel
---

## What does a person read at once under a line written while the assistant works?
- One or two sentences of the assistant: what will be done with the line, or the answer to a plain question. It applies and proposes nothing; the work itself takes the line in at its next step (`assistant-talk-line-while-working.md`). #22070. Before, the line had its mark alone until the whole answer came.

## What is the call given?
- `includes/workspace/assistant_talk_short.php`, loaded by its callers alone: the panel's actions `assistant_talk_short` and `ws_added_short` (a channel) and the Studio's `ai_short`.
- The first question, the work list so far (its last 20 rows), the line, the line's own language (`ai-answer-language.md`), a small system text of its own ending with the assistant's rules (`core/ai-prompt-rules.md`); the line is the `request` block, the rest is data. No tools in the payload, 700 tokens, 20 seconds (`WS_TALK_SHORT_WAIT`). Pinegrap AI's long system text is not in it.
- The lines the request holds before this one, read as the work reads them (`ws_talk_short_before()`): the last two, 500 characters each (`WS_TALK_SHORT_BEFORE`), told as said later than the question, a later line over an earlier one; the answer speaks of the new line alone. Before, the answer after a correction repeated the corrected wording (#22235). In a channel it may repeat a contact value those lines were typed with, never one a tag in them stands for.
- An answer cut in its middle, one that writes a tool's name, or one that says a change was made is dropped: the mark stands alone.

## Which lines get the mark alone?
- The fourth line of a request and those after it (`WS_TALK_SHORT_MOST` 3): the first three lines are answered, by their place, whether or not their call worked.
- Any line once the day's allowance is spent or the provider is held; a line with no words (a picture, a file); a call that failed or was too slow. Nothing is said of it in the talk; what a waiting question says of a spent allowance is `ws_talk_waits_line()` (#21794).
- A line that joins Claude's request (`claude-talk-added-lines.md`): Claude works outside the site, so there is no model to ask and none is due.

## Why does it hold nothing up?
- The window asks for it in a request of its own, outside the lock a step holds (`ws_ai_kick()`). The step goes on beside it.
- Its tokens count on the request the line joined, and so on the person's allowance. A model assistant answers with its own model, key and token limit.

## Why is there one answer a line with two tabs open?
- A mark carries `due`; each window that sees it sends the action, and `ws_talk_short_claim()` lets one through under the work file's lock (`short`: the time of the claim). The others read the words (`said`) with the marks. A claim is never given back, so a failed call is not asked twice.
- The words are kept only while the request is open and holds the line. The next step is told what was answered, so the final answer neither repeats nor denies it.

## How is it drawn?
- `.pg-assistant-short` (every window of the talk's script) and `.sd-ai-short` (the Studio's tab): the frame and size of the work list, under the mark, with no bar. The sample stands on Design examples, "Assistant talk".

## How is it tested?
- `tests/workspace_assistant_talk_short_test.php` (no tools, the limits, the spent allowance, a failed call, the claim), `tests/workspace_request_steps_test.php` (the language).

Related: docs/memory/workspace/assistant-talk-line-while-working.md
