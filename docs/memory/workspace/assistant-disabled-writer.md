---
name: assistant-disabled-writer
description: An assistant's answer, digest, suggestion or work card is not written in the name of a disabled account, and no assistant reads through one: who stands in instead, what says why nothing was written
---

## Who writes an assistant's words where an account is disabled?
- Nothing is written in the name of a disabled account. `ws_assistant_writer()` (messages.php) asks `pg_user_id_is_disabled()` of both people it is handed: a disabled owner of the application gives way to the person who asked, a disabled asker is passed over, and with both disabled it answers null.
- It asks itself because Claude's and the agents' routes hand it accounts read with `ws_change_viewer_for_id()`, which returns a disabled account with `member` true.
- `ws_ai_viewer()` (ai.php) is null for a disabled account, as for one that left the team, so every caller treats the two alike: `ws_ai_owner()`, the asker of a request, the actor of a flow's assistant job, the person of an MCP agent's answer.
- A flow job's card by Claude or by an application's agent goes through the person the flow runs for when the owner is disabled or gone; before, a missing owner left the job with no card (`ws_assist_claude_card_writer()`, `ws_assist_agents_card_writer()`). `add_task_note` falls back to the person who asked in the same way.

## Through whom does an assistant read where an account is disabled?
- A disabled account stands for nobody when an assistant reads, as when it writes. `ws_claude_channel_asker()` (claude.php) passes over it and tries the asker of the next open request; with none left it answers null. The task of a run (`ws_api_claude_task_present()`), the kinds of change and the records of a request (`ws_api_claude_asker()`, a 404) an agent's brief (`ws_agent_brief()`) and the discussion an agent concludes (`ws_thread_close_for_agent()`) read as nobody for it.
- A new caller that reads for an assistant through `ws_change_viewer_for_id()` asks `pg_user_id_is_disabled()` too, or takes the person from `ws_ai_viewer()`, which asks it.

## What says why nothing was written?
- A request whose asker is disabled ends as failed: "The person who asked is no longer a member of the workspace.", under the message and on the request.
- Pinegrap AI's daily digest: the digest's row in Site Settings says the person who switched it on is no longer a member (`ws_digest_problem()`), and a request already open ends as failed with its reason.
- Claude: its application's key is refused by the API while the owner is disabled (`includes/api/auth.php`), so nothing could come back. `ws_claude_missing()` lists "The account that owns the application chosen for Claude is disabled."; Claude is then not ready, and who asks gets the "Claude is not connected yet." line at once instead of a request that times out.
- The suggestion on a new e-mail conversation is asked by nobody: `ws_mail_triage_run()` leaves one Site Log line when neither the owner nor the person who added the mailbox can write in the channel.

## And an application that is not an assistant?
- Nothing changed for it: its key already answers 401 while its owner is disabled.

Tests: `tests/workspace_assistant_disabled_writer_test.php`, `tests/workspace_assistant_disabled_reader_test.php`. Issue #18296.
