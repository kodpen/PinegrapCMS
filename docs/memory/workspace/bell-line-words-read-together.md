---
name: bell-line-words-read-together
description: What a bell line's sentence reads beside the record it names (meeting, mail, guest message, task note, timer, call) is read once a kind for the whole list; figures, how a kind joins
---

## Which reads of a bell line are not by the records it names?
- `ws_inbox_describe()` asks some kinds for more than their record: the conversation of a mail, a guest who waits, a meeting's call, a task's last note, a timer. The records themselves are in [[bell-lines-read-together]].
- Since PR #21353 `includes/workspace/bell_words_ahead.php` reads them ahead, `ws_bell_words_ahead($of)`. Only `ws_inbox_words_ahead()` loads it, so a request that draws no line does not pay for the file.
- Each single reader asks `ws_row_ahead($kind, $id)` first and keeps its own query for a line drawn alone (push, one line's answer). An answer that hangs on the reader or the line is kept under the inbox line's id, never under the record's.
- It decides nothing about access: `ws_inbox_row_visible()` is asked of every line, and every reader keeps its gate.

## How is the conversation of a mail message found?
- `ws_messages.sender_kind = 'mail'`: `sender_id` is the number of its `ws_mail_items` row, and that row's `message_id` is the message. Go by these two primary keys.
- `ws_mail_items` has no index on `message_id`. A query that starts from `i.message_id = …` with a join reads every conversation: 112 ms a line at 12,000 conversations and 60,000 items. This was most of the bell's time.

## What did it cost?
- Sandbox, MariaDB, 200,000 messages, mixed kinds, queries / ms, before → after.
- Bell, 779 lines shown: 600 / 2,178 → 269 / 560 cold, about 120 warm. 100 lines: 111 / 552 → 71 / 29.
- Workspace inbox, 144 lines: 125 / 381 → 72 / 40. `GET` inbox of the API: 519 / 2,209 → 118 / 85.
- Push (at most 3 lines, one by one): the same queries as before.
- By kind, 10 to 18 lines: assigned mail 25 → 11, held mail 27 → 9, guest message 78 → 12, call 49 → 11, task assistant 37 → 15, work handed on 22 → 5, stand-in 20 → 4, meeting 18 → 4.

## What still reads a line at a time?
- A canvas edit: its document is large.
- What a flow's change box asks its owner to approve (`ws_step_change_asked_whole()`): run, flow and record for each such line, about 10 queries. Only these lines read a run whole.
- The graph of a flow a request waits on: one read a version.

## How are approvals and failed runs read (PR #21459)?
- `ws_bell_words_approvals()`: every answer (`ws_approval_answer_rows()`), the boxes waiting on the open requests (`ws_approval_waits()`), the channels' floors, and per line who outside the team had answered when it was written.
- `ws_bell_words_runs()`: run, flow and last failed box of the failed runs. Of a run's context only `channel_id` and `erased` are kept, as contexts are long. `ws_bell_act()` asks `ws_flow_run_mend_refusal()`, the same refusals `ws_flow_step_mend_check()` begins with.
- Bell, 779 lines, queries: 387 → 286; API inbox 280 → 230; 100 lines 73 → 63. By kind: failed run 37 → 10 (18 lines), decided 23 → 12, answered 14 → 9, asked 134 → 89, reminded 109 → 90; what is left of the last two is the change boxes.

## How does a new kind join?
- Add its read to a `ws_bell_words_*` part, in lists of `WS_BELL_WORDS_PARTS` ids, and let its single reader ask `ws_row_ahead()` first: `false` is "not read ahead", `null` or none is "looked for, not there".
- Read only for kinds that occur among the lines.
- A test that loads such a reader alone defines `ws_row_ahead()` answering `false`, or loads `access.php`.

## Which test holds it?
- `tests/bell_words_ahead_test.php`, the real readers on SQLite: each line's answers alone against read together, and queries that do not grow with the lines.
