---
name: agent-security-test-hunt
description: Bug hunt of an application agent's security test and of how the agent sets its own waiting (PR #22604): what was read, what was fixed, what was left
---

## What was looked at?
- The test's start, run, judge and result, the test requests in the agent's list, the door an agent sets for itself, the card that asks for a routine's token, the start texts, the drawer's part and the Site keeper's use of a result.

## What was fixed?
- A card that waited for a routine's token wrote over a door chosen since: now it ends when the door is set another way (`agent-door-ask-card.md`).
- A test whose last request ran out was dated to the moment somebody looked, and named calls made after it as made while it ran: now its own last close counts.
- A key changed while the test ran: the first look still said it was running, and "Run the test" answered that it runs already.
- An agent switched off in the middle of its test was knocked by the next look, and its card said "Waiting for the agent": now it is not knocked and the card says that it is switched off.
- Every read of the test's site is judged; a run that ends early after a failed job stores "Did not pass"; sent together is counted from the refusal itself, under one second. The test's version is 2 (`agent-security-test-engine.md`, `decisions-made-product-425.md`).

## What was read and left as it is?
- One card at a time, and no channel line after its decision (`agent-door-ask-card.md`). A reaction as the answer of a test request is refused, as of any request with no message.
- An application that answers for another agent now: the run is dropped without a word, since it is not that agent's.
- A knock of the test that fails is not repeated; `ws_agent_knocks_retry()` reads real requests alone. The run then ends as unanswered.
- A list of 50 real requests leaves the test request out until there is room.

Related: docs/memory/workspace/agent-security-test-engine.md, docs/memory/workspace/agent-security-test-card.md
