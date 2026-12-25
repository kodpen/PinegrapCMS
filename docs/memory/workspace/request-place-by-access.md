---
name: request-place-by-access
description: What a request to an assistant shows of its place (channel, note, task, page, tagged item) is read by access at that moment; the one function, the readers, how a request ends, a new place column
---

## What does a request show of the place it was asked in?
- Architect (2026-12-25): what a request shows of its place is read with the asker's access at the moment it is read, and with the reader's too when a person reads the request; the access of the day it was asked counts for nothing. Without access neither the place's text nor the asking line is given, as with a locked note, and the request ends with the neutral reason a locked note gives, so no agent goes on working for somebody who can no longer open it.
- One function answers it: `ws_request_places()` (a list, read in sets) and `ws_request_place()` (one), `includes/workspace/request_place.php`. The file is loaded by its callers, not by `bootstrap.php`.

## Which access function is each place read through?
- Channel and the message's channel: `ws_can_read_channel()`, a talk with an assistant `ws_talk_asker_reads()`. Note: `ws_note_access()` and the lock. Task: `ws_can_see_task()`. Page: `pg_design_ai_user_may()`, and the page is there. The item a tag sat in (`ws_item_of()`): `ws_note_for()`, `ws_wtable_for()` or `ws_can_see_task()`, by the id in its `route`. Every place a row names has to be open.
- A file is its message's, a canvas its channel's or talk's.
- The asker is read as an ordinary member: a channel an administrator opened for inspection is not theirs. A public channel is open to the whole team, whoever left it. View is enough; writing the answer in keeps its own check.
- Nobody asked a wake, a flow's job or Pinegrap AI's daily digest in the channel it names (`ws_request_place_unasked()`): each reads by its own rights. Claude's daily summary is told the channel's messages, so its channel is asked.

## Who asks it?
- The agents' API: `ws_api_claude_request_present()`; every call on one open request (`ws_api_claude_request_for_caller()`, the claim, brief, answer and progress of an application agent, the design routes a request is named to) stops in `ws_api_request_place_stop()`: 409 `closed` with the reason.
- `ws_ai_briefing()`, and Pinegrap AI's and a model assistant's loop before every model call (`ws_ai_step()`) and before an answer is written (`ws_ai_deliver()`). `ws_claude_dispatch()` starts no run for closed ones.
- "The latest requests" of Site Settings › Assistants and agents (`ws_requests_as_read_by()`): where the reader may not read the place, "A channel" stands for the name and the state is said without the closing words, as on the Agents card.
- An MCP server's own agent has the same question in `ws_mcp_agent_context()`.

## How does a request end?
- `ws_request_place_end()`: status failed, the reason on the request, the eye taken off, a flow's box or job told. Nothing is written where it was asked, and nobody is told about a task they cannot see. A dry run ends nothing. A list ends nothing either: access given back before the next claim, brief or answer finds the request as it was.
- An answered request is left alone: its message, the words in a note and the run on a task stay for whoever may read the place.

## What must a new place column do?
- `tests/workspace_request_place_test.php` reads the table's columns from the upgrade steps: a new one gets its access function in `request_place.php` or a line saying what it holds. A new kind of tagged item without one ends its request.

Related: workspace-note-lock-readers.md, agent-request-closed-by-site.md, workspace-note-lock-gate.md
