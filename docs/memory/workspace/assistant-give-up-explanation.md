---
name: assistant-give-up-explanation
description: An assistant's explanation of why it gave a request up (fail) reaches the person whole; only the column ws_ai_requests.error is cut, at a word's end (#21929)
---

## How long may an assistant's explanation of a fail be?
- 3,900 characters (`WS_FAIL_WORDS_MAX`), an ordinary answer's length with room for a mention. The `reason` of the Site API's, Claude's and MCP's fail takes as much; anything longer ends at a word with "…".
- It was cut at 250, mid-word, in `ws_ai_step()` and again in `ws_ai_finish_fail()`: the person was told that it did not work and not what to do (PR #21934).

## Where is the whole explanation kept?
- In the message, where the fail writes one (talk, channel, task note, reminder, mail).
- `ws_ai_requests.error` (`varchar(255)`) holds at most 250 characters, cut at a word. When that is not all of it, `note_reply` of the failed request holds the whole. No column was added.
- `note_reply` of a failed request can also be an answer that could not be written ("note is full"): `ws_fail_said()` takes it for the reason only when `error` is its shortened copy.

## Which function does a new screen or a new way to fail use?
- All in `includes/workspace/fail_words.php`, required inside the function that calls it, never in the general load.
- Writing: `ws_fail_reason_said($row, $reason)` for a model's words (text calls, tool names and ids out, links as in an answer), then `ws_fail_columns($whole)` for the two columns.
- Showing: `ws_fail_said($row)` for a request, `ws_fail_job_said($job)` for a job. A screen never prints `error` itself; it escapes the text like an answer.
- Short on purpose: `ws_fail_short()`.

## Does anything compare or count by `error`?
- No text of a model is compared: `instructions_outdated` is a marker on open requests, statistics group by status. Do not add a comparison with `error`: it may be a shortened copy.

## Which places still show the short copy?
- The status label under a channel message (the message itself carries the whole), the agent's activity list, and `assistant_talk_told.php` when no answer line exists.
- Fixed sentences the site writes itself are not a model's words and stay as they are.

## What happens on a task or a note?
- A task's note holds 4,000 characters with the assistant's name before it: `ws_ai_note_said_fit()` shortens the explanation to fit. A longer line was refused and nobody was told.
- The note screen's notice stays 5 to 60 seconds by the text's length and scrolls past 320 px.

## Are old messages repaired?
- No. The end of a message cut before PR #21934 was never kept.
