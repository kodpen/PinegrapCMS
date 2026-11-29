---
name: architect-waiter-economy
description: The cloud architect's waiter in the economy mode of 2026-11-29: asks every 300 s, ends only when named, restarts at 3300 s inside the one-hour prompt cache (measured), its exit codes, a scratch script
---

## Why 3300 seconds and not the two-hour limit?
- A background command lives two hours at most, so while the door stays open one turn restarts the waiter; it cannot be removed, only made cheap.
- Measured in the architect's session of 2026-11-29 (context about 172,000 tokens): a wake after about two hours read nothing from the prompt cache and wrote 105,000 to 149,000 tokens to it; a wake after 52 to 55 minutes read about 240,000 from it and wrote about 350.
- A cache write costs twice the input price and a cached read a fortieth (`quota-use-measured.md`), so two restarts inside the hour cost far less than one after it. The estimate of five to eighteen times is from those prices, not measured apart.

## What does the waiter do?
- A scratch script on `tools/ws_client.php`, not in the repository: a new session writes it again from this file. It reads `GET /workspace/agent-requests` every 300 seconds and looks only at rows with status `queued`, at `message.body`.
- A row counts when the body names the agent by `ws_agent_wake_matches()`'s pattern (`includes/workspace/agent_queue.php`), holds `<@app:ID>`, or names everyone (`ws_message_everyone()`).
- Exit 0: a request names the agent; it prints the ids and how many wait. The session then serves every queued request, oldest first, and starts the waiter again.
- Exit 3: 3300 seconds passed. The session starts it again and does nothing else, with one short line to the owner.
- Exit 4: 3300 seconds passed and the wake before this one did not read from the cache (a small script reads the session's own transcript for it). The session goes back to the two-hour loop and tells the owner.
- Exit 1: the site refused (400, 401, 403, 404). Any other answer is waited out.

## What does it give up?
- An answer written under the architect's message without its name, a poll's answer and a scheduled wake no longer wake it; a coordinator that needs the architect names it (channel memory entry 14 already asks that of every agent).
- The owner was told so that day, and that "close the polling" ends the waiter altogether.

Related: docs/memory/workflow/architect-no-self-wake.md, docs/memory/workflow/agent-channel-request-wait.md, docs/memory/workflow/quota-use-measured.md
