---
name: architect-waiter-economy
description: The cloud architect's waiter in the economy mode of 2026-11-29: asks every 300 s, ends only when named, restarts inside the one-hour prompt cache (measured), its exit codes, a scratch script
---

## Why a timeout inside the hour and not the two-hour limit?
- A background command lives two hours at most, so while the door stays open one turn restarts the waiter; it cannot be removed, only made cheap.
- Measured in the architect's session of 2026-11-29 (context about 172,000 tokens): a wake after about two hours read nothing from the prompt cache and wrote 105,000 to 149,000 tokens to it; a wake after 52 to 55 minutes read about 240,000 from it and wrote about 350.
- By the list prices on Fable (`agent-channel-request-wait.md`) a cache write costs far more than a cached read, so two restarts inside the hour cost far less than one after it. The estimate of five to eighteen times is from those prices and the counts above, not measured apart.

## What does the waiter do?
- A scratch script on `tools/ws_client.php`, not in the repository: a new session writes it again from this file. It reads `GET /workspace/agent-requests` every 300 seconds and looks only at rows with status `queued`, at `message.body`.
- A row counts when the body names the agent by `ws_agent_wake_matches()`'s pattern (`includes/workspace/agent_queue.php`), holds `<@app:ID>`, or names everyone (`ws_message_everyone()`).
- A row also counts when it was asked in the agent's own name (`requested_by.app_id` is its own id): the site writes the answer to the agent's question that way, with the question as body and no name in it.
- Exit 0: a request names the agent; it prints the ids and how many wait. The session then serves every queued request, oldest first, and starts the waiter again.
- Exit 3: the request waiters' timeout passed (`agent-channel-request-wait.md`). The session starts it again and does nothing else, with one short line to the owner.
- Exit 4: the timeout passed and the wake before this one did not read from the cache (a small script reads the session's own transcript for it). The session goes back to the two-hour loop and tells the owner.
- Exit 1: the site refused (400, 401, 403, 404). Any other answer is waited out.

## What does it give up?
- An answer written under the architect's message without its name and a scheduled wake no longer wake it; a coordinator that needs the architect names it.
- A request waits up to 300 seconds, and through a long turn of the session: a claim came 5 to 15 minutes late that day.
- The owner was told so that day, and that "close the polling" ends the waiter altogether.

## What went wrong on 2026-11-29?
- The waiter's first form counted a name in the body only. The owner's answer to the architect's own question (poll 278) waited in the queue for 45 minutes, until he wrote in the window: "kanaldan seni anınca zaten bir süredir uyanmıyorsun bilgine. bug var sanırım".
- It was no fault of the site: a question asked by poll and a waiter deaf to its answer do not go together. Whoever writes the waiter again reads this file first.

Related: docs/memory/workflow/architect-no-self-wake.md, docs/memory/workflow/agent-channel-request-wait.md, docs/memory/workflow/quota-use-measured.md
