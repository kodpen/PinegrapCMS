---
name: scheduled-message-cut-off
description: A scheduled message whose Send now (or posting) died: let go after 600 s so Edit, Delete and Send now work, looked for in the channel so it is never posted twice (#17815)
---

## What was wrong?
- "It is being posted right now." answered Edit, Delete and Send now until the message's planned time, a day or a year later: `running_at` stayed on the row and only the run at its time read it.

## What happens now?
- For `WS_SCHEDULED_LOCK` (600 s) after the claim the answer stays: a real send may be at work.
- After that `ws_scheduled_message_let_go()` (`scheduled_messages.php`) closes it as soon as its writer lists it or touches it: `ws_scheduled_messages_list()` and `ws_scheduled_message_mine()`, which the panel and the API both read. A dry run does this too: it is what the general job would do, not the asked change.
  - Nothing begun: the claim is dropped, it waits for its time as before.
  - Posted: the row is closed as posted; Edit, Delete and Send now say it could not be found (the API 404).
  - Begun and not found in the channel: failed, "The action stopped half way and may have done its work, so it was not tried again.", with the inbox line. It can then be edited (waits again), deleted or sent.
- Send now on a row that was closed as failed in the same request says that once and posts on the next press (`stopped` on the row). In a list opened after the 600 s the card already shows it, so the first press posts.

## How is it known that it was posted?
- `ws_scheduled_message_found()`: a message of its writer in its channel with exactly the same words, written within 600 s of the run's start. `ws_scheduled_settle()` asks it, so a message met at its own time is closed as posted too, not told as failed.
- One edited or deleted in between is not known again; it is told as failed, and only a person sends it again.
- The assistants a message names are asked after the posting: one cut off in between is posted and does not ask them.

## How is it tested?
- `tests/workspace_scheduled_start_once_test.php`. On a sandbox: a trigger that sleeps before the INSERT of `ws_scheduled_runs`, the INSERT of `ws_messages`, the UPDATE of `ws_scheduled_runs` or the DELETE of `ws_scheduled_actions`, `kill -9`, KILL the query, move `running_at`, `started_at` and the message's `created_at` back 700 s, then edit, delete, send or list, and let its time come.
