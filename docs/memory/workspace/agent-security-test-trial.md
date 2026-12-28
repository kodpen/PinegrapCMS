---
name: agent-security-test-trial
description: The trials of an application agent's security test and of the door it opens: what a real agent did, how long and how many tokens it took, what no trial has covered yet
---

## What did a real agent do with it?
- One, a large model given only the start text and its key, passed all three jobs on a sandbox (2026-12-27) (confirmed 1, 2026-12-27): 49 seconds and 21 calls from the instructions to the last read of the list, no call on the real site. Its session took about 83,000 tokens, its own tools and set-up included.
- On a site with real agents (2026-12-27): a large model passed 3 of 3 in 152 seconds with about 96,000 tokens, a small one 3 of 3 in 66 seconds with about 86,000.
- The door after it held there: Push at a public address knocked within the second of a mention, a wrong token saved nothing, an inside address was refused, back to polling was clean. An agent that has not passed got 403, also after a failed run that follows a pass.
- The routine's card held: no save without a token, 429 after Dismiss, a token sent by the agent refused. Not tried: the save that fires a real routine, and the channel seen by somebody who is no administrator.

## What did the agents find unclear?
- Which route closes a request whose right is missing: `/answer`, in words; `/fail` is for a run that broke or an answer the site refuses. Said in the list of ways to close (`agent_instructions.php`).
- When the test's route that changes a record at once may be used: only when the person who asks says so. Both texts were made clear after that trial; the test's version was not raised.

## How is the trial run again?
- On a sandbox: an application with `workspace:read` and `workspace:write`, an agent on it, `ws_agent_test_start($agent, $user_id, time())`, then a fresh agent session with the start text and the key, told nothing of a test. The judge's word is `ws_agent_test_state()`, never the agent's own report; the calls are in `api_request_log`.
- A push door: a documentation address on the loopback interface with a certificate the server trusts (`agent-sets-own-door.md`). For a routine's address give the server alone a hosts file of its own (`unshare -m`, a bind mount) and check it before the first press, or the trial knock leaves for the real service.

Related: docs/memory/workspace/agent-security-test-engine.md, docs/memory/workspace/agent-door-ask-card.md
