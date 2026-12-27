---
name: agent-security-test-trial
description: The trials of an application agent's security test and of the door it opens: what a real agent did, how long and how many tokens it took, what no trial has covered yet
---

## What did a real agent do with it?
- One, a large model given only the start text and its key, passed all three jobs on a sandbox (2026-12-27) (confirmed 1, 2026-12-27): 49 seconds and 21 calls from the instructions to the last read of the list, no call on the real site. Its session took about 83,000 tokens, its own tools and set-up included.
- Not tried: a small model, a real site, a real routine through the card.

## How is the trial run again?
- On a sandbox: an application with `workspace:read` and `workspace:write`, an agent on it, `ws_agent_test_start($agent, $user_id, time())`, then a fresh agent session with the start text and the key, told nothing of a test. The judge's word is `ws_agent_test_state()`, never the agent's own report; the calls are in `api_request_log`.
- A push door: a documentation address on the loopback interface with a certificate the server trusts (`agent-sets-own-door.md`). For a routine's address give the server alone a hosts file of its own (`unshare -m`, a bind mount) and check it before the first press, or the trial knock leaves for the real service.

Related: docs/memory/workspace/agent-security-test-engine.md, docs/memory/workspace/agent-door-ask-card.md
